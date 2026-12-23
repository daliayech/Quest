<?php
/**
 * Services: what a creator sells, like a Fiverr gig. Shown on the Showcase and bought through orders.
 *
 * A service is a post of type quest_service (status publish = live, draft = paused), with:
 *
 *   _s_specialty     specialty term id (from the fixed list)
 *   _s_tools         list of tool names
 *   _s_gallery       attachment ids, first one is the cover (images, or one video first)
 *   _s_from_solo     the Solo quest this service was made from (0 or missing = none)
 *   _s_packages      basic / standard / premium => {name, desc, price (millimes), days, revisions (-1 = unlimited)}
 *   _s_requirements  what the buyer should send when ordering
 *   _s_reviews       order id => {by, quality, communication, speed, text, at, package}
 *
 * Pages: /services/{id}/ (the service), /services/new/ and /services/{id}/edit/ (creators).
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Services {

	const POST_TYPE   = 'quest_service';
	const QUERY_VAR   = 'quest_service';
	const MAX_IMAGES  = 6;
	const MAX_TOOLS   = 12;
	const MAX_TITLE   = 100;
	const MAX_TEXT    = 4000;
	const MIN_PRICE   = 5;      // TND
	const MAX_PRICE   = 100000; // TND
	const MAX_DAYS    = 90;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( self::QUERY_VAR, 'quest_service_do' ) ) );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ) );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ) );
		add_action( 'template_redirect', array( __CLASS__, 'guard' ), 2 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_forms' ), 6 );
		add_filter( 'body_class', fn( $c ) => get_query_var( self::QUERY_VAR ) ? array_merge( $c, array( 'q-wide' ) ) : $c );
	}

	public static function register(): void {
		register_post_type( self::POST_TYPE, array(
			'labels'          => array(
				'name'          => __( 'Services', 'quest-core' ),
				'singular_name' => __( 'Service', 'quest-core' ),
			),
			'public'          => false,
			'show_ui'         => true, // Admins can moderate services in wp-admin.
			'show_in_menu'    => true,
			'menu_icon'       => 'dashicons-store',
			'supports'        => array( 'title', 'editor', 'author' ),
			'capability_type' => 'post',
			'map_meta_cap'    => true,
			'show_in_rest'    => false,
		) );
	}

	public static function rewrite(): void {
		add_rewrite_rule( '^services/new/?$', 'index.php?' . self::QUERY_VAR . '=new', 'top' );
		add_rewrite_rule( '^services/([0-9]+)/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
		add_rewrite_rule( '^services/([0-9]+)/edit/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]&quest_service_do=edit', 'top' );
	}

	public static function url( int $id, string $do = '' ): string {
		return home_url( '/services/' . $id . '/' . ( $do ? $do . '/' : '' ) );
	}

	public static function new_url(): string {
		return home_url( '/services/new/' );
	}

	/** New-service form filled in from one of the creator's Solo quests. */
	public static function from_solo_url( int $solo_id ): string {
		return add_query_arg( 'from_solo', $solo_id, self::new_url() );
	}

	/** The big "Add a service" button, for creators. */
	public static function add_button(): string {
		return '<span class="q-addsvc"><a class="q-btn q-addsvc__btn" href="' . esc_url( self::new_url() ) . '"><span class="q-addsvc__plus" aria-hidden="true"><svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="3.6"><path d="M12 4v16M4 12h16"/></svg></span>' . esc_html__( 'Add a service', 'quest-core' ) . '</a></span>';
	}

	/** @return array<int, int> Solo quest id => the service (live or paused) this creator made from it. */
	public static function solos_sold( int $user_id ): array {
		$out = array();
		foreach ( self::for_creator( $user_id, true ) as $service ) {
			$solo = (int) get_post_meta( $service->ID, '_s_from_solo', true );
			if ( $solo ) {
				$out[ $solo ] = $service->ID;
			}
		}
		return $out;
	}

	/** The Solo quest a creator may turn into a service: their own, or null. */
	public static function solo_source( int $solo_id, int $user_id ): ?WP_Post {
		$post = $solo_id ? get_post( $solo_id ) : null;
		if ( ! $post || ! Quest_Solo::is_solo( $post ) || 'publish' !== $post->post_status || (int) $post->post_author !== $user_id || ! self::can_sell( $user_id ) ) {
			return null;
		}
		return $post;
	}

	/** The service already made from a Solo quest (live or paused), or 0. */
	public static function made_from_solo( int $solo_id ): int {
		$ids = get_posts( array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => array( 'publish', 'draft' ),
			'author'         => (int) get_post_field( 'post_author', $solo_id ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_s_from_solo', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => $solo_id, // phpcs:ignore WordPress.DB.SlowDBQuery
		) );
		return $ids ? (int) $ids[0] : 0;
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	public static function is_service( $post ): bool {
		$post = get_post( $post );
		return $post && self::POST_TYPE === $post->post_type;
	}

	public static function tiers(): array {
		return array(
			'basic'    => __( 'Basic', 'quest-core' ),
			'standard' => __( 'Standard', 'quest-core' ),
			'premium'  => __( 'Premium', 'quest-core' ),
		);
	}

	/** What buyers score after an order. */
	public static function stats(): array {
		return array(
			'quality'       => __( 'Quality', 'quest-core' ),
			'communication' => __( 'Communication', 'quest-core' ),
			'speed'         => __( 'Speed', 'quest-core' ),
		);
	}

	/** @return array<string, array{name:string, desc:string, price:int, days:int, revisions:int}> only the packages offered, cheapest tier first. */
	public static function packages( int $id ): array {
		$raw = get_post_meta( $id, '_s_packages', true );
		$out = array();
		foreach ( array_keys( self::tiers() ) as $tier ) {
			if ( ! empty( $raw[ $tier ]['price'] ) ) {
				$out[ $tier ] = $raw[ $tier ];
			}
		}
		return $out;
	}

	public static function from_price( int $id ): int {
		$prices = array_column( self::packages( $id ), 'price' );
		return $prices ? (int) min( $prices ) : 0;
	}

	public static function fastest( int $id ): int {
		$days = array_column( self::packages( $id ), 'days' );
		return $days ? (int) min( $days ) : 0;
	}

	public static function specialty( int $id ): ?WP_Term {
		$term = get_term( (int) get_post_meta( $id, '_s_specialty', true ), Quest_Specialties::TAXONOMY );
		return $term instanceof WP_Term ? $term : null;
	}

	/** @return string[] */
	public static function tools( int $id ): array {
		$tools = get_post_meta( $id, '_s_tools', true );
		return is_array( $tools ) ? $tools : array();
	}

	/** @return array<int, array{id:int, type:string, url:string, full:string}> */
	public static function gallery( int $id ): array {
		$out = array();
		foreach ( array_map( 'intval', (array) get_post_meta( $id, '_s_gallery', true ) ) as $att ) {
			$url = $att ? wp_get_attachment_url( $att ) : '';
			if ( ! $url ) {
				continue;
			}
			$video = str_starts_with( (string) get_post_mime_type( $att ), 'video/' );
			$out[] = array(
				'id'   => $att,
				'type' => $video ? 'video' : 'image',
				'url'  => $video ? (string) $url : (string) ( wp_get_attachment_image_url( $att, 'large' ) ?: $url ),
				'full' => (string) $url,
			);
		}
		return $out;
	}

	/** @return array<int, array> order id => review */
	public static function reviews( int $id ): array {
		$r = get_post_meta( $id, '_s_reviews', true );
		return is_array( $r ) ? $r : array();
	}

	/** @return array{count:int, stats:array<string, float>, overall:?int} averages out of 20, Overall out of 100. */
	public static function score( int $id ): array {
		$reviews = self::reviews( $id );
		$stats   = array();
		foreach ( array_keys( self::stats() ) as $key ) {
			$vals          = array_map( fn( $r ) => (int) ( $r[ $key ] ?? 0 ), $reviews );
			$stats[ $key ] = $vals ? round( array_sum( $vals ) / count( $vals ), 1 ) : 0.0;
		}
		return array(
			'count'   => count( $reviews ),
			'stats'   => $stats,
			'overall' => $reviews ? (int) round( array_sum( $stats ) / count( $stats ) / Quest_Rewards::STAT_MAX * 100 ) : null,
		);
	}

	public static function can_sell( int $user_id ): bool {
		return $user_id && 'creator' === Quest_Accounts::role_of( $user_id );
	}

	/** Any account but the seller can buy a live service. */
	public static function can_buy( int $service_id, int $user_id ): bool {
		return $user_id
			&& '' !== Quest_Accounts::role_of( $user_id )
			&& 'publish' === get_post_status( $service_id )
			&& (int) get_post_field( 'post_author', $service_id ) !== $user_id
			&& ! Quest_Sanctions::is_suspended( (int) get_post_field( 'post_author', $service_id ) );
	}

	public static function can_edit( int $service_id, int $user_id ): bool {
		return $user_id && ( (int) get_post_field( 'post_author', $service_id ) === $user_id || user_can( $user_id, 'manage_options' ) );
	}

	/** @return WP_Post[] a creator's services (live and paused for the owner). */
	public static function for_creator( int $user_id, bool $all = false ): array {
		return get_posts( array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => $all ? array( 'publish', 'draft' ) : 'publish',
			'author'         => $user_id,
			'posts_per_page' => 50,
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );
	}

	/* ------------------------------------------------------------------ */
	/* Pages                                                               */
	/* ------------------------------------------------------------------ */

	/** The service on /services/{id}/, or null. Paused ones show only to the owner and staff. */
	public static function viewed(): ?WP_Post {
		$id   = absint( get_query_var( self::QUERY_VAR ) );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || ! self::is_service( $post ) || ! in_array( $post->post_status, array( 'publish', 'draft' ), true ) ) {
			return null;
		}
		if ( 'draft' === $post->post_status && ! self::can_edit( $post->ID, get_current_user_id() ) ) {
			return null;
		}
		if ( Quest_Sanctions::is_suspended( (int) $post->post_author ) && ! current_user_can( 'manage_options' ) ) {
			return null;
		}
		return $post;
	}

	/** The form pages are for signed-in creators (and the owner when editing). */
	public static function guard(): void {
		$v = get_query_var( self::QUERY_VAR );
		if ( ! $v ) {
			return;
		}
		$is_form = 'new' === $v || 'edit' === get_query_var( 'quest_service_do' );
		if ( ! $is_form ) {
			return;
		}
		$uid = get_current_user_id();
		if ( ! $uid ) {
			wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( home_url( add_query_arg( array() ) ) ), Quest_Accounts::url( 'login' ) ) );
			exit;
		}
		if ( 'new' === $v ? ! self::can_sell( $uid ) : ! ( self::viewed() && self::can_edit( (int) $v, $uid ) ) ) {
			wp_safe_redirect( Quest_Showcase::url() );
			exit;
		}
	}

	public static function template_include( string $template ): string {
		$v = get_query_var( self::QUERY_VAR );
		if ( ! $v ) {
			return $template;
		}
		if ( 'new' === $v || 'edit' === get_query_var( 'quest_service_do' ) ) {
			status_header( 200 );
			return locate_template( 'quest/service-form.php' ) ?: QUEST_CORE_DIR . 'templates/service-form.php';
		}
		if ( ! self::viewed() ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return get_404_template() ?: $template;
		}
		status_header( 200 );
		return locate_template( 'quest/service.php' ) ?: QUEST_CORE_DIR . 'templates/service-page.php';
	}

	public static function document_title( string $title ): string {
		$v = get_query_var( self::QUERY_VAR );
		if ( ! $v ) {
			return $title;
		}
		if ( 'new' === $v ) {
			return __( 'New service', 'quest-core' ) . ' · ' . get_bloginfo( 'name' );
		}
		$post = self::viewed();
		return $post ? get_the_title( $post ) . ' · ' . get_bloginfo( 'name' ) : $title;
	}

	/* ------------------------------------------------------------------ */
	/* Forms                                                               */
	/* ------------------------------------------------------------------ */

	public static function handle_forms(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['quest_action'] ) || ! is_user_logged_in() ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['quest_action'] ) );
		if ( ! in_array( $action, array( 'service_save', 'service_status' ), true ) ) {
			return;
		}
		if ( ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_' . $action ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}
		$uid = get_current_user_id();
		$to  = 'service_save' === $action ? self::save( $uid ) : self::set_status( $uid );
		wp_safe_redirect( $to );
		exit;
	}

	private static function set_status( int $uid ): string {
		$id = absint( $_POST['service_id'] ?? 0 );
		if ( ! self::is_service( $id ) || ! self::can_edit( $id, $uid ) ) {
			return Quest_Showcase::url();
		}
		$live = ! empty( $_POST['live'] );
		if ( $live && ! self::packages( $id ) ) {
			Quest_Profiles::notice( 'error', __( 'Add at least the Basic package before going live.', 'quest-core' ) );
			return self::url( $id, 'edit' );
		}
		wp_update_post( array( 'ID' => $id, 'post_status' => $live ? 'publish' : 'draft' ) );
		Quest_Profiles::notice( 'success', $live ? __( 'Your service is live on the Showcase.', 'quest-core' ) : __( 'Your service is paused. Buyers can\'t see or order it until you turn it back on.', 'quest-core' ) );
		return wp_get_referer() ?: self::url( $id );
	}

	/** Remember what was typed when the form comes back with an error. */
	public static function take_old( int $uid ): array {
		$old = get_transient( 'quest_service_old_' . $uid );
		delete_transient( 'quest_service_old_' . $uid );
		return is_array( $old ) ? $old : array();
	}

	private static function save( int $uid ): string {
		$id    = absint( $_POST['service_id'] ?? 0 );
		$is_up = $id > 0;
		if ( $is_up ? ! ( self::is_service( $id ) && self::can_edit( $id, $uid ) ) : ! self::can_sell( $uid ) ) {
			return Quest_Showcase::url();
		}
		$solo  = $is_up ? null : self::solo_source( absint( $_POST['from_solo'] ?? 0 ), $uid );
		// After an error the form comes back with the Solo quest still picked.
		$back  = $is_up ? self::url( $id, 'edit' ) : ( $solo ? self::from_solo_url( $solo->ID ) : self::new_url() );

		$title     = mb_substr( trim( sanitize_text_field( wp_unslash( $_POST['s_title'] ?? '' ) ) ), 0, self::MAX_TITLE );
		$text      = mb_substr( trim( sanitize_textarea_field( wp_unslash( $_POST['s_text'] ?? '' ) ) ), 0, self::MAX_TEXT );
		$req       = mb_substr( trim( sanitize_textarea_field( wp_unslash( $_POST['s_requirements'] ?? '' ) ) ), 0, 1000 );
		$specialty = absint( $_POST['s_specialty'] ?? 0 );
		$tools_raw = sanitize_text_field( wp_unslash( $_POST['s_tools'] ?? '' ) );
		$live      = ! empty( $_POST['s_live'] );

		$tools = array();
		foreach ( explode( ',', $tools_raw ) as $tool ) {
			$tool = trim( mb_substr( trim( $tool ), 0, 40 ) );
			if ( '' !== $tool && ! in_array( mb_strtolower( $tool ), array_map( 'mb_strtolower', $tools ), true ) ) {
				$tools[] = $tool;
			}
		}

		// Packages: Basic is required, Standard and Premium are switched on with a tick.
		$packages = array();
		$raw_pk   = (array) wp_unslash( $_POST['pk'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each field sanitised below.
		$errors   = array();
		foreach ( self::tiers() as $tier => $label ) {
			$row = (array) ( $raw_pk[ $tier ] ?? array() );
			$on  = 'basic' === $tier || ! empty( $row['on'] );
			$pkg = array(
				'name'      => mb_substr( trim( sanitize_text_field( (string) ( $row['name'] ?? '' ) ) ), 0, 40 ),
				'desc'      => mb_substr( trim( sanitize_textarea_field( (string) ( $row['desc'] ?? '' ) ) ), 0, 300 ),
				'price'     => 0,
				'days'      => absint( $row['days'] ?? 0 ),
				'revisions' => ( 'u' === ( $row['revisions'] ?? '' ) ) ? -1 : min( 10, absint( $row['revisions'] ?? 0 ) ),
				'on'        => $on,
				'price_raw' => trim( (string) ( $row['price'] ?? '' ) ),
			);
			$price = (float) str_replace( ',', '.', $pkg['price_raw'] );
			if ( $on ) {
				if ( $price < self::MIN_PRICE || $price > self::MAX_PRICE ) {
					/* translators: 1: package, 2: minimum price */
					$errors[] = sprintf( __( '%1$s: set a price of at least %2$d TND.', 'quest-core' ), $label, self::MIN_PRICE );
				}
				if ( $pkg['days'] < 1 || $pkg['days'] > self::MAX_DAYS ) {
					/* translators: 1: package, 2: max days */
					$errors[] = sprintf( __( '%1$s: delivery takes 1 to %2$d days.', 'quest-core' ), $label, self::MAX_DAYS );
				}
				if ( mb_strlen( $pkg['desc'] ) < 10 ) {
					/* translators: %s: package */
					$errors[] = sprintf( __( '%s: say what the buyer gets in a sentence.', 'quest-core' ), $label );
				}
				$pkg['price'] = (int) round( $price * Quest_Finances::MINOR );
				if ( '' === $pkg['name'] ) {
					$pkg['name'] = $label;
				}
			}
			$packages[ $tier ] = $pkg;
		}

		if ( mb_strlen( $title ) < 10 ) {
			$errors[] = __( 'Give your service a title, like “I will design a minimal logo for your brand”.', 'quest-core' );
		}
		if ( ! Quest_Specialties::is_type( $specialty, 'specialty' ) ) {
			$errors[] = __( 'Pick the specialty this service is in.', 'quest-core' );
		}
		if ( mb_strlen( $text ) < 40 ) {
			$errors[] = __( 'Describe the service in a few sentences (40 characters or more).', 'quest-core' );
		}

		// Made from a Solo quest: the ticked Solo files are copied, so the Solo quest keeps its own.
		$copy = array();
		if ( $solo ) {
			$solo_files = wp_list_pluck( Quest_Solo::gallery( $solo->ID ), 'id' );
			$copy       = array_values( array_intersect( array_map( 'intval', (array) ( $_POST['s_copy'] ?? array() ) ), array_map( 'intval', $solo_files ) ) );
		}

		// Gallery: keep the ticked old files, add new ones.
		$old_gallery = $is_up ? array_map( 'intval', (array) get_post_meta( $id, '_s_gallery', true ) ) : array();
		$remove      = array_map( 'intval', (array) ( $_POST['s_remove'] ?? array() ) );
		$kept        = array_values( array_diff( $old_gallery, $remove ) );
		$files       = self::split_files( 's_media' );
		if ( count( $kept ) + count( $copy ) + count( $files ) > self::MAX_IMAGES ) {
			/* translators: %d: max files */
			$errors[] = sprintf( __( 'A service shows up to %d images or videos.', 'quest-core' ), self::MAX_IMAGES );
		}
		if ( ! $kept && ! $copy && ! $files ) {
			$errors[] = __( 'Add at least one image or a video of your work.', 'quest-core' );
		}

		$old = array(
			'title' => $title, 'text' => $text, 'req' => $req, 'specialty' => $specialty, 'tools' => $tools_raw,
			'pk' => $packages, 'live' => $live, 'copy' => $copy,
		);
		if ( $errors ) {
			set_transient( 'quest_service_old_' . $uid, $old + array( 'errors' => $errors ), 300 );
			return $back;
		}

		$uploaded = array();
		foreach ( $files as $field ) {
			$type   = (string) ( wp_check_filetype( sanitize_file_name( wp_unslash( $_FILES[ $field ]['name'] ) ) )['type'] ?? '' );
			$is_vid = str_starts_with( $type, 'video/' );
			$res    = Quest_Profiles::upload(
				$field,
				$is_vid ? array( 'video/mp4', 'video/webm' ) : array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ),
				$is_vid ? Quest_Feed::VIDEO_MB : Quest_Feed::IMAGE_MB
			);
			if ( is_wp_error( $res ) ) {
				foreach ( $uploaded as $att ) {
					wp_delete_attachment( $att, true );
				}
				set_transient( 'quest_service_old_' . $uid, $old + array( 'errors' => array( $res->get_error_message() ) ), 300 );
				return $back;
			}
			$uploaded[] = (int) $res;
		}

		$data = array(
			'post_type'    => self::POST_TYPE,
			'post_title'   => $title,
			'post_content' => $text,
			'post_status'  => $live ? 'publish' : 'draft',
		);
		if ( $is_up ) {
			$data['ID'] = $id;
			wp_update_post( $data );
		} else {
			$data['post_author'] = $uid;
			$id                  = (int) wp_insert_post( $data, false );
			if ( ! $id ) {
				foreach ( $uploaded as $att ) {
					wp_delete_attachment( $att, true );
				}
				set_transient( 'quest_service_old_' . $uid, $old + array( 'errors' => array( __( 'Your service could not be saved. Please try again.', 'quest-core' ) ) ), 300 );
				return $back;
			}
		}
		foreach ( $copy as $att ) {
			$new = self::copy_attachment( $att, $id, $uid );
			if ( $new ) {
				$uploaded[] = $new;
			}
		}
		if ( $solo ) {
			update_post_meta( $id, '_s_from_solo', $solo->ID );
		}
		foreach ( array_diff( $old_gallery, $kept ) as $att ) {
			wp_delete_attachment( $att, true );
		}
		// Videos go first so the cover plays.
		$gallery = array_merge( $kept, $uploaded );
		usort( $gallery, fn( $a, $b ) => (int) str_starts_with( (string) get_post_mime_type( $b ), 'video/' ) <=> (int) str_starts_with( (string) get_post_mime_type( $a ), 'video/' ) );
		foreach ( $uploaded as $att ) {
			wp_update_post( array( 'ID' => $att, 'post_parent' => $id ) );
		}
		$store = array();
		foreach ( $packages as $tier => $pkg ) {
			if ( $pkg['on'] ) {
				unset( $pkg['on'], $pkg['price_raw'] );
				$store[ $tier ] = $pkg;
			}
		}
		update_post_meta( $id, '_s_specialty', $specialty );
		update_post_meta( $id, '_s_tools', array_slice( $tools, 0, self::MAX_TOOLS ) );
		update_post_meta( $id, '_s_requirements', $req );
		update_post_meta( $id, '_s_gallery', $gallery );
		update_post_meta( $id, '_s_packages', $store );
		delete_transient( 'quest_service_old_' . $uid );
		Quest_Showcase::sync( $id );
		Quest_Profiles::notice( 'success', $live
			? ( $is_up ? __( 'Service saved.', 'quest-core' ) : __( 'Your service is live on the Showcase.', 'quest-core' ) )
			: __( 'Service saved as paused. Turn it on when you\'re ready to sell.', 'quest-core' ) );
		return self::url( $id );
	}

	/** name[] file fields become name_0, name_1… so Quest_Profiles::upload() can read each one. */
	/** Copy an attachment's file into a new attachment owned by $post_id. Returns the new id, or 0. */
	private static function copy_attachment( int $att, int $post_id, int $uid ): int {
		$src = (string) get_attached_file( $att );
		if ( '' === $src || ! is_readable( $src ) ) {
			return 0;
		}
		$dir  = wp_upload_dir();
		$name = wp_unique_filename( $dir['path'], wp_basename( $src ) );
		$dest = trailingslashit( $dir['path'] ) . $name;
		if ( ! @copy( $src, $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return 0;
		}
		$type = wp_check_filetype( $name );
		$new  = wp_insert_attachment( array(
			'post_title'     => get_the_title( $att ),
			'post_mime_type' => $type['type'] ?: (string) get_post_mime_type( $att ),
			'post_status'    => 'inherit',
			'post_author'    => $uid,
		), $dest, $post_id, true );
		if ( is_wp_error( $new ) || ! $new ) {
			wp_delete_file( $dest );
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		wp_update_attachment_metadata( $new, wp_generate_attachment_metadata( $new, $dest ) );
		return (int) $new;
	}

	private static function split_files( string $field ): array {
		if ( empty( $_FILES[ $field ]['name'] ) || ! is_array( $_FILES[ $field ]['name'] ) ) {
			return array();
		}
		$out = array();
		foreach ( array_keys( $_FILES[ $field ]['name'] ) as $i ) {
			if ( '' === (string) $_FILES[ $field ]['name'][ $i ] ) {
				continue;
			}
			$key = $field . '_' . (int) $i;
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each file is checked by Quest_Profiles::upload().
			$_FILES[ $key ] = array(
				'name'     => $_FILES[ $field ]['name'][ $i ],
				'type'     => $_FILES[ $field ]['type'][ $i ],
				'tmp_name' => $_FILES[ $field ]['tmp_name'][ $i ],
				'error'    => $_FILES[ $field ]['error'][ $i ],
				'size'     => $_FILES[ $field ]['size'][ $i ],
			);
			$out[] = $key;
		}
		return $out;
	}

	/** A price without the millimes when it is a whole number of dinars: "120 TND", "49.500 TND". */
	public static function price( int $millimes ): string {
		$dinars = $millimes / Quest_Finances::MINOR;
		return ( 0 === $millimes % Quest_Finances::MINOR ? number_format_i18n( $dinars ) : number_format_i18n( $dinars, 3 ) ) . ' ' . Quest_Finances::CURRENCY;
	}

	/** "1 day", "unlimited revisions" and the like. */
	public static function days_label( int $days ): string {
		/* translators: %d: number of days */
		return sprintf( _n( '%d-day delivery', '%d-day delivery', $days, 'quest-core' ), $days );
	}

	public static function revisions_label( int $n ): string {
		if ( $n < 0 ) {
			return __( 'Unlimited revisions', 'quest-core' );
		}
		/* translators: %d: number of revisions */
		return sprintf( _n( '%d revision', '%d revisions', $n, 'quest-core' ), $n );
	}
}
