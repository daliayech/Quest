<?php
/**
 * Profiles: public profile pages (/u/{name}) and the edit-profile page (/profile).
 *
 * Holds the profile data helpers (level border, title, layout, colours),
 * the custom avatar and banner, the CV, and the form handlers.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Profiles {

	const QUERY_VAR = 'quest_member';
	const EDIT_VAR  = 'quest_edit_profile';

	const LAYOUTS = array( 'classic', 'showcase', 'minimal' );

	/** Accent colours members can pick from (they can also pick any colour). */
	const SWATCHES = array( '#7c5cff', '#f5c542', '#ff5c8a', '#2ec4b6', '#3a86ff', '#ff7a00', '#8ac926', '#e0e0e0' );

	const MAX_CV_ROWS = 10;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( self::QUERY_VAR, self::EDIT_VAR ) ) );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ) );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ) );
		add_filter( 'pre_get_avatar_data', array( __CLASS__, 'avatar_data' ), 10, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_forms' ), 5 );
		add_shortcode( 'quest_profile_edit', array( __CLASS__, 'render_edit' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Routing                                                             */
	/* ------------------------------------------------------------------ */

	public static function rewrite(): void {
		add_rewrite_rule( '^u/([^/]+)/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
		// Edit profile has its own address, so it works without a WordPress page.
		add_rewrite_rule( '^profile/edit/?$', 'index.php?' . self::EDIT_VAR . '=1', 'top' );
	}

	public static function profile_url( int $user_id ): string {
		$user = get_userdata( $user_id );
		return $user ? home_url( '/u/' . rawurlencode( $user->user_nicename ) . '/' ) : home_url( '/' );
	}

	/** The member whose profile is being viewed, or null. */
	public static function viewed_member(): ?WP_User {
		$slug = get_query_var( self::QUERY_VAR );
		if ( ! $slug ) {
			return null;
		}
		$user = get_user_by( 'slug', sanitize_title( $slug ) );
		if ( ! $user ) {
			return null;
		}
		// Members are public. Anyone else (such as the site admin) can still see their own page.
		$is_member = '' !== Quest_Accounts::role_of( $user->ID );
		return ( $is_member || get_current_user_id() === $user->ID ) ? $user : null;
	}

	public static function template_include( string $template ): string {
		if ( get_query_var( self::EDIT_VAR ) ) {
			status_header( 200 );
			return locate_template( 'quest/profile-edit.php' ) ?: QUEST_CORE_DIR . 'templates/profile-edit-page.php';
		}
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return $template;
		}
		if ( ! self::viewed_member() ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return get_404_template() ?: $template;
		}
		status_header( 200 );
		// A theme can override with quest/profile.php.
		return locate_template( 'quest/profile.php' ) ?: QUEST_CORE_DIR . 'templates/profile-page.php';
	}

	public static function document_title( string $title ): string {
		if ( get_query_var( self::EDIT_VAR ) ) {
			return __( 'Edit profile', 'quest-core' ) . ' · ' . get_bloginfo( 'name' );
		}
		$user = self::viewed_member();
		return $user ? $user->display_name . ' · ' . get_bloginfo( 'name' ) : $title;
	}

	/* ------------------------------------------------------------------ */
	/* Profile data                                                        */
	/* ------------------------------------------------------------------ */

	public static function level( int $user_id ): int {
		return max( 1, (int) get_user_meta( $user_id, 'quest_level', true ) );
	}

	/** Border tier from the spec: bronze 1-9, silver 10-24, gold 25-49, legendary 50+. */
	public static function tier( int $level ): string {
		return match ( true ) {
			$level >= 50 => 'legendary',
			$level >= 25 => 'gold',
			$level >= 10 => 'silver',
			default      => 'bronze',
		};
	}

	public static function tier_label( string $tier ): string {
		return array(
			'bronze'    => __( 'Bronze', 'quest-core' ),
			'silver'    => __( 'Silver', 'quest-core' ),
			'gold'      => __( 'Gold', 'quest-core' ),
			'legendary' => __( 'Legendary', 'quest-core' ),
		)[ $tier ] ?? '';
	}

	/** The title shown under the name. Unlockable titles come with rewards (step 7). */
	public static function title( int $user_id ): string {
		$title = (string) get_user_meta( $user_id, 'quest_title', true );
		if ( $title ) {
			return $title;
		}
		return 'company' === Quest_Accounts::role_of( $user_id ) ? __( 'New Guild', 'quest-core' ) : __( 'Newcomer', 'quest-core' );
	}

	public static function layout( int $user_id ): string {
		$layout = (string) get_user_meta( $user_id, 'quest_layout', true );
		return in_array( $layout, self::LAYOUTS, true ) ? $layout : 'classic';
	}

	public static function accent( int $user_id ): string {
		$color = sanitize_hex_color( (string) get_user_meta( $user_id, 'quest_accent', true ) );
		return $color ?: self::SWATCHES[0];
	}

	/** Image URL for an attachment stored in user meta, or ''. */
	public static function image_url( int $user_id, string $meta_key, string $size = 'large' ): string {
		$id = (int) get_user_meta( $user_id, $meta_key, true );
		return $id ? (string) wp_get_attachment_image_url( $id, $size ) : '';
	}

	/** Use the member's uploaded photo everywhere WordPress shows an avatar. */
	public static function avatar_data( array $args, $id_or_email ): array {
		$user_id = 0;
		if ( is_numeric( $id_or_email ) ) {
			$user_id = (int) $id_or_email;
		} elseif ( $id_or_email instanceof WP_User ) {
			$user_id = $id_or_email->ID;
		} elseif ( $id_or_email instanceof WP_Post ) {
			$user_id = (int) $id_or_email->post_author;
		} elseif ( $id_or_email instanceof WP_Comment ) {
			$user_id = (int) $id_or_email->user_id;
		}
		if ( $user_id ) {
			$url = self::image_url( $user_id, 'quest_avatar', 'thumbnail' );
			if ( $url ) {
				$args['url']          = $url;
				$args['found_avatar'] = true;
			}
		}
		return $args;
	}

	/** @return array{occupation: ?WP_Term, specialties: WP_Term[]} */
	public static function specialties( int $user_id ): array {
		$occ_id = (int) get_user_meta( $user_id, 'quest_occupation', true );
		$occ    = $occ_id ? get_term( $occ_id, Quest_Specialties::TAXONOMY ) : null;
		$terms  = array();
		foreach ( array_map( 'intval', (array) get_user_meta( $user_id, 'quest_specialties', true ) ) as $id ) {
			$term = get_term( $id, Quest_Specialties::TAXONOMY );
			if ( $term instanceof WP_Term ) {
				$terms[] = $term;
			}
		}
		return array( 'occupation' => $occ instanceof WP_Term ? $occ : null, 'specialties' => $terms );
	}

	/** @return array<int, array{label: string, url: string}> */
	public static function links( int $user_id ): array {
		$links = get_user_meta( $user_id, 'quest_links', true );
		return is_array( $links ) ? $links : array();
	}

	/** @return array{experience: array, education: array} */
	public static function cv( int $user_id ): array {
		$cv = get_user_meta( $user_id, 'quest_cv', true );
		return array(
			'experience' => is_array( $cv['experience'] ?? null ) ? $cv['experience'] : array(),
			'education'  => is_array( $cv['education'] ?? null ) ? $cv['education'] : array(),
		);
	}

	public static function is_owner( int $user_id ): bool {
		return is_user_logged_in() && get_current_user_id() === $user_id;
	}

	/** Explorers and visitors don't see stats or leaderboards (spec). */
	public static function viewer_sees_stats(): bool {
		return current_user_can( 'quest_view_stats' );
	}

	/* ------------------------------------------------------------------ */
	/* Edit page                                                           */
	/* ------------------------------------------------------------------ */

	public static function render_edit(): string {
		if ( ! is_user_logged_in() || '' === Quest_Accounts::role_of( get_current_user_id() ) ) {
			return '<p class="q-card q-auth">' . esc_html__( 'Log in to edit your profile.', 'quest-core' ) . ' <a href="' . esc_url( Quest_Accounts::url( 'login' ) ) . '">' . esc_html__( 'Log in', 'quest-core' ) . '</a></p>';
		}
		$user_id = get_current_user_id();
		ob_start();
		$vars = array(
			'user'    => wp_get_current_user(),
			'role'    => Quest_Accounts::role_of( $user_id ),
			'notice'  => self::take_notice(),
		);
		extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract
		include QUEST_CORE_DIR . 'templates/profile-edit.php';
		return (string) ob_get_clean();
	}

	private static function notice( string $type, string $text ): void {
		set_transient( 'quest_notice_' . get_current_user_id(), array( 'type' => $type, 'text' => $text ), 120 );
	}

	private static function take_notice(): array {
		$key    = 'quest_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		delete_transient( $key );
		return is_array( $notice ) ? $notice : array();
	}

	/* ------------------------------------------------------------------ */
	/* Form handling                                                       */
	/* ------------------------------------------------------------------ */

	public static function handle_forms(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['quest_action'] ) || ! is_user_logged_in() ) {
			return;
		}
		$action  = sanitize_key( wp_unslash( $_POST['quest_action'] ) );
		$actions = array(
			'profile_basics'       => 'save_basics',
			'profile_cv'           => 'save_cv',
			'profile_look'         => 'save_look',
			'profile_availability' => 'save_availability',
			'availability_add'     => 'add_availability',
			'availability_delete'  => 'delete_availability',
			'portfolio_add'        => 'add_portfolio',
			'portfolio_delete'     => 'delete_portfolio',
		);
		if ( ! isset( $actions[ $action ] ) ) {
			return;
		}
		if ( ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_' . $action ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}
		$user_id = get_current_user_id();
		if ( '' === Quest_Accounts::role_of( $user_id ) ) {
			return;
		}

		$tab = call_user_func( array( __CLASS__, $actions[ $action ] ), $user_id );

		wp_safe_redirect( self::edit_url( is_string( $tab ) ? $tab : '' ) );
		exit;
	}

	public static function edit_url( string $tab = '' ): string {
		$url = home_url( '/profile/edit/' );
		return $tab ? $url . '#' . $tab : $url;
	}

	/** Upload one image or PDF from a form field. Returns attachment id, 0 if none, or WP_Error. */
	private static function upload( string $field, array $allowed_mimes, int $max_mb = 5 ) {
		if ( empty( $_FILES[ $field ]['name'] ) ) {
			return 0;
		}
		if ( ! current_user_can( 'upload_files' ) ) {
			return new WP_Error( 'quest_upload', __( 'You can\'t upload files.', 'quest-core' ) );
		}
		$size = (int) ( $_FILES[ $field ]['size'] ?? 0 );
		if ( $size > $max_mb * MB_IN_BYTES ) {
			/* translators: %d: size in megabytes */
			return new WP_Error( 'quest_upload', sprintf( __( 'Files can be up to %d MB.', 'quest-core' ), $max_mb ) );
		}
		$name  = sanitize_file_name( wp_unslash( $_FILES[ $field ]['name'] ) );
		$check = wp_check_filetype( $name );
		if ( ! in_array( $check['type'], $allowed_mimes, true ) ) {
			return new WP_Error( 'quest_upload', __( 'That file type isn\'t allowed.', 'quest-core' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		return media_handle_upload( $field, 0, array(), array( 'test_form' => false, 'mimes' => array( $check['ext'] => $check['type'] ) ) );
	}

	private static function image_mimes(): array {
		return array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' );
	}

	/** Replace an attachment stored in user meta, deleting the old file. */
	private static function replace_attachment( int $user_id, string $meta_key, int $new_id ): void {
		$old = (int) get_user_meta( $user_id, $meta_key, true );
		if ( $old && $old !== $new_id && (int) get_post_field( 'post_author', $old ) === $user_id ) {
			wp_delete_attachment( $old, true );
		}
		update_user_meta( $user_id, $meta_key, $new_id );
	}

	private static function save_basics( int $user_id ): string {
		$errors = array();

		foreach ( array( 'avatar' => 'quest_avatar', 'banner' => 'quest_banner' ) as $field => $meta ) {
			$result = self::upload( $field, self::image_mimes() );
			if ( is_wp_error( $result ) ) {
				$errors[] = $result->get_error_message();
			} elseif ( $result ) {
				self::replace_attachment( $user_id, $meta, (int) $result );
			}
			if ( ! empty( $_POST[ 'remove_' . $field ] ) ) {
				self::replace_attachment( $user_id, $meta, 0 );
			}
		}

		$name = sanitize_text_field( wp_unslash( $_POST['display_name'] ?? '' ) );
		if ( mb_strlen( $name ) >= 2 ) {
			wp_update_user( array( 'ID' => $user_id, 'display_name' => $name, 'nickname' => $name ) );
			if ( 'company' === Quest_Accounts::role_of( $user_id ) ) {
				update_user_meta( $user_id, 'quest_company_name', $name );
			}
		}

		update_user_meta( $user_id, 'quest_headline', sanitize_text_field( wp_unslash( $_POST['headline'] ?? '' ) ) );
		update_user_meta( $user_id, 'description', sanitize_textarea_field( wp_unslash( $_POST['bio'] ?? '' ) ) );

		$links  = array();
		$labels = (array) wp_unslash( $_POST['link_label'] ?? array() );
		$urls   = (array) wp_unslash( $_POST['link_url'] ?? array() );
		foreach ( $urls as $i => $url ) {
			$url = esc_url_raw( trim( (string) $url ) );
			if ( $url ) {
				$label   = sanitize_text_field( (string) ( $labels[ $i ] ?? '' ) );
				$links[] = array( 'label' => $label ?: (string) wp_parse_url( $url, PHP_URL_HOST ), 'url' => $url );
			}
		}
		update_user_meta( $user_id, 'quest_links', array_slice( $links, 0, 6 ) );

		$errors
			? self::notice( 'error', implode( ' ', $errors ) )
			: self::notice( 'success', __( 'Profile saved.', 'quest-core' ) );
		return 'basics';
	}

	private static function save_cv( int $user_id ): string {
		$cv = array();
		foreach ( array( 'experience', 'education' ) as $list ) {
			$rows = (array) wp_unslash( $_POST[ $list ] ?? array() );
			$cv[ $list ] = array();
			foreach ( $rows as $row ) {
				$row   = (array) $row;
				$title = sanitize_text_field( (string) ( $row['title'] ?? '' ) );
				if ( '' === $title ) {
					continue;
				}
				$cv[ $list ][] = array(
					'title' => $title,
					'org'   => sanitize_text_field( (string) ( $row['org'] ?? '' ) ),
					'from'  => sanitize_text_field( (string) ( $row['from'] ?? '' ) ),
					'to'    => sanitize_text_field( (string) ( $row['to'] ?? '' ) ),
					'text'  => sanitize_textarea_field( (string) ( $row['text'] ?? '' ) ),
				);
			}
			$cv[ $list ] = array_slice( $cv[ $list ], 0, self::MAX_CV_ROWS );
		}
		update_user_meta( $user_id, 'quest_cv', $cv );

		$pdf = self::upload( 'cv_pdf', array( 'application/pdf' ), 10 );
		if ( is_wp_error( $pdf ) ) {
			self::notice( 'error', $pdf->get_error_message() );
			return 'cv';
		}
		if ( $pdf ) {
			self::replace_attachment( $user_id, 'quest_cv_pdf', (int) $pdf );
		}
		if ( ! empty( $_POST['remove_cv_pdf'] ) ) {
			self::replace_attachment( $user_id, 'quest_cv_pdf', 0 );
		}

		self::notice( 'success', __( 'CV saved.', 'quest-core' ) );
		return 'cv';
	}

	private static function save_look( int $user_id ): string {
		$layout = sanitize_key( wp_unslash( $_POST['layout'] ?? '' ) );
		$choice = sanitize_text_field( wp_unslash( $_POST['accent'] ?? '' ) );
		$accent = sanitize_hex_color( 'custom' === $choice ? wp_unslash( $_POST['accent_custom'] ?? '' ) : $choice );
		update_user_meta( $user_id, 'quest_layout', in_array( $layout, self::LAYOUTS, true ) ? $layout : 'classic' );
		update_user_meta( $user_id, 'quest_accent', $accent ?: self::SWATCHES[0] );
		self::notice( 'success', __( 'Look saved. Check your profile!', 'quest-core' ) );
		return 'look';
	}

	private static function save_availability( int $user_id ): string {
		$days = array_values( array_intersect( array_map( 'intval', (array) wp_unslash( $_POST['days'] ?? array() ) ), range( 0, 6 ) ) );
		update_user_meta( $user_id, 'quest_avail_days', $days );
		update_user_meta( $user_id, 'quest_avail_set', 1 );
		self::notice( 'success', __( 'Weekly schedule saved.', 'quest-core' ) );
		return 'availability';
	}

	private static function add_availability( int $user_id ): string {
		$from   = sanitize_text_field( wp_unslash( $_POST['from'] ?? '' ) );
		$to     = sanitize_text_field( wp_unslash( $_POST['to'] ?? '' ) ) ?: $from;
		$status = sanitize_key( wp_unslash( $_POST['status'] ?? '' ) );
		$note   = sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) );

		$result = Quest_Availability::add( $user_id, $from, $to, $status, $note );
		is_wp_error( $result )
			? self::notice( 'error', $result->get_error_message() )
			: self::notice( 'success', __( 'Dates added to your calendar.', 'quest-core' ) );
		return 'availability';
	}

	private static function delete_availability( int $user_id ): string {
		Quest_Availability::delete( $user_id, absint( $_POST['id'] ?? 0 ) );
		self::notice( 'success', __( 'Dates removed.', 'quest-core' ) );
		return 'availability';
	}

	private static function add_portfolio( int $user_id ): string {
		$title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
		if ( mb_strlen( $title ) < 2 ) {
			self::notice( 'error', __( 'Give your piece a title.', 'quest-core' ) );
			return 'portfolio';
		}
		$image = self::upload( 'image', self::image_mimes(), 8 );
		if ( is_wp_error( $image ) ) {
			self::notice( 'error', $image->get_error_message() );
			return 'portfolio';
		}
		$video = esc_url_raw( wp_unslash( $_POST['video'] ?? '' ) );
		if ( ! $image && ! $video ) {
			self::notice( 'error', __( 'Add an image or a video link.', 'quest-core' ) );
			return 'portfolio';
		}

		Quest_Portfolio::create( $user_id, array(
			'title'   => $title,
			'text'    => sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ),
			'image'   => (int) $image,
			'video'   => $video,
			'link'    => esc_url_raw( wp_unslash( $_POST['link'] ?? '' ) ),
			'outside' => ! empty( $_POST['outside'] ),
		) );
		self::notice( 'success', __( 'Added to your portfolio.', 'quest-core' ) );
		return 'portfolio';
	}

	private static function delete_portfolio( int $user_id ): string {
		Quest_Portfolio::delete( $user_id, absint( $_POST['id'] ?? 0 ) );
		self::notice( 'success', __( 'Removed from your portfolio.', 'quest-core' ) );
		return 'portfolio';
	}
}
