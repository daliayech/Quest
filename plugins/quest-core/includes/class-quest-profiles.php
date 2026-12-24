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

	const CV_VAR      = 'quest_cv_view';
	const MAX_HOBBIES  = 12;
	const MAX_DIPLOMAS = 10;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( self::QUERY_VAR, self::EDIT_VAR, self::CV_VAR ) ) );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'body_class', fn( $classes ) => get_query_var( self::QUERY_VAR ) ? array_merge( $classes, array( 'q-wide' ) ) : $classes );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ) );
		add_filter( 'pre_get_avatar_data', array( __CLASS__, 'avatar_data' ), 10, 2 );
		add_filter( 'pre_get_avatar', array( __CLASS__, 'avatar_initial' ), 10, 3 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_forms' ), 5 );
		add_shortcode( 'quest_profile_edit', array( __CLASS__, 'render_edit' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Routing                                                             */
	/* ------------------------------------------------------------------ */

	public static function rewrite(): void {
		add_rewrite_rule( '^u/([^/]+)/(?:cv|resume)/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]&' . self::CV_VAR . '=1', 'top' );
		add_rewrite_rule( '^u/([^/]+)/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
		// Edit profile has its own address, so it works without a WordPress page.
		add_rewrite_rule( '^profile/edit/?$', 'index.php?' . self::EDIT_VAR . '=1', 'top' );
	}

	public static function profile_url( int $user_id ): string {
		$user = get_userdata( $user_id );
		return $user ? home_url( '/u/' . rawurlencode( $user->user_nicename ) . '/' ) : home_url( '/' );
	}

	/** Full-page view of a creator's PDF CV. */
	public static function cv_url( int $user_id ): string {
		return trailingslashit( self::profile_url( $user_id ) ) . 'resume/';
	}

	/** The CV PDF attachment ID, or 0. */
	public static function cv_pdf( int $user_id ): int {
		$id = (int) get_user_meta( $user_id, 'quest_cv_pdf', true );
		return ( $id && 'application/pdf' === get_post_mime_type( $id ) ) ? $id : 0;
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
		if ( Quest_Sanctions::is_hidden( $user->ID ) && ! current_user_can( 'manage_options' ) ) {
			return null; // Only staff see a suspended member's profile.
		}
		return ( $is_member || get_current_user_id() === $user->ID ) ? $user : null;
	}

	/** The address belongs to a member who closed their account. */
	private static function is_closed_slug(): bool {
		$user = get_user_by( 'slug', sanitize_title( (string) get_query_var( self::QUERY_VAR ) ) );
		return $user && Quest_Closing::is_closed( $user->ID );
	}

	public static function template_include( string $template ): string {
		if ( get_query_var( self::EDIT_VAR ) ) {
			status_header( 200 );
			return locate_template( 'quest/profile-edit.php' ) ?: QUEST_CORE_DIR . 'templates/profile-edit-page.php';
		}
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return $template;
		}
		$member = self::viewed_member();
		if ( ! $member && self::is_closed_slug() ) {
			status_header( 410 );
			return QUEST_CORE_DIR . 'templates/closed-profile.php';
		}
		if ( $member && get_query_var( self::CV_VAR ) && ! self::cv_pdf( $member->ID ) ) {
			$member = null; // No CV to show.
		}
		if ( ! $member ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return get_404_template() ?: $template;
		}
		status_header( 200 );
		if ( get_query_var( self::CV_VAR ) ) {
			return locate_template( 'quest/cv.php' ) ?: QUEST_CORE_DIR . 'templates/cv-page.php';
		}
		// A theme can override with quest/profile.php.
		return locate_template( 'quest/profile.php' ) ?: QUEST_CORE_DIR . 'templates/profile-page.php';
	}

	/** The CV reader (PDF.js) loads only on profile and full-page CV views. */
	public static function enqueue(): void {
		if ( ! get_query_var( self::QUERY_VAR ) || ! function_exists( 'wp_enqueue_script_module' ) ) {
			return;
		}
		wp_enqueue_script_module( 'quest-pdf-view', QUEST_CORE_URL . 'assets/js/pdf-view.js', array(), QUEST_CORE_VERSION );
	}

	public static function document_title( string $title ): string {
		if ( get_query_var( self::EDIT_VAR ) ) {
			return __( 'Edit profile', 'quest-core' ) . ' · ' . get_bloginfo( 'name' );
		}
		$user = self::viewed_member();
		if ( $user && get_query_var( self::CV_VAR ) ) {
			return $user->display_name . ' · ' . __( 'Resume', 'quest-core' ) . ' · ' . get_bloginfo( 'name' );
		}
		return $user ? $user->display_name . ' · ' . get_bloginfo( 'name' ) : $title;
	}

	/* ------------------------------------------------------------------ */
	/* Profile data                                                        */
	/* ------------------------------------------------------------------ */

	public static function level( int $user_id ): int {
		return Quest_Rewards::level_from_xp( Quest_Rewards::xp( $user_id ) );
	}

	/**
	 * Avatar border: creators show their rank (Iron … Grandmaster).
	 * Companies and Explorers have no rank and get a plain border in their accent colour.
	 */
	public static function border( int $user_id ): string {
		return 'creator' === Quest_Accounts::role_of( $user_id ) ? Quest_Rewards::rank( $user_id ) : 'plain';
	}

	public static function border_label( string $border ): string {
		return Quest_Rewards::ranks()[ $border ]['label'] ?? '';
	}

	/** The title shown under the name: the one the member showcases, or their rarest. */
	public static function title( int $user_id ): string {
		return Quest_Badges::display_title( $user_id );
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

	/** The member WordPress asks a picture for, or 0. */
	private static function avatar_user( $id_or_email ): int {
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
		return $user_id;
	}

	/**
	 * Use the member's uploaded photo everywhere WordPress shows an avatar. Without one, a plain picture
	 * of ours: WordPress would otherwise ask Gravatar, which sends it a code made from the member's email.
	 */
	public static function avatar_data( array $args, $id_or_email ): array {
		$user_id = self::avatar_user( $id_or_email );
		$url     = $user_id ? self::image_url( $user_id, 'quest_avatar', 'thumbnail' ) : '';

		$args['url']          = $url ?: QUEST_CORE_URL . 'assets/img/member.svg';
		$args['found_avatar'] = (bool) $url;
		return $args;
	}

	/** No photo: the member's first letter on the Quest colours, like everywhere else on the site. */
	public static function avatar_initial( $html, $id_or_email, $args ) {
		$user_id = self::avatar_user( $id_or_email );
		$name    = $user_id ? (string) get_the_author_meta( 'display_name', $user_id ) : '';
		if ( null !== $html || '' === $name || self::image_url( $user_id, 'quest_avatar', 'thumbnail' ) ) {
			return $html;
		}
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#1001f3"/><stop offset=".55" stop-color="#6f00b4"/><stop offset="1" stop-color="#9300a4"/></linearGradient></defs><rect width="96" height="96" fill="url(#g)"/><text x="48" y="50" fill="#fff" font-family="Arial, sans-serif" font-size="46" font-weight="700" text-anchor="middle" dominant-baseline="central">' . esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ) . '</text></svg>';
		return sprintf(
			'<img alt="%1$s" src="data:image/svg+xml,%2$s" class="%3$s" height="%4$d" width="%4$d">',
			esc_attr( $args['alt'] ),
			esc_attr( rawurlencode( $svg ) ),
			esc_attr( implode( ' ', array_merge( array( 'avatar', 'avatar-' . (int) $args['size'], 'photo' ), (array) $args['class'] ) ) ),
			(int) $args['size']
		);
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

	/** @return string[] */
	public static function hobbies( int $user_id ): array {
		$hobbies = get_user_meta( $user_id, 'quest_hobbies', true );
		return is_array( $hobbies ) ? $hobbies : array();
	}

	/** @return array<int, array{title: string, school: string, year: string}> */
	public static function diplomas( int $user_id ): array {
		$diplomas = get_user_meta( $user_id, 'quest_diplomas', true );
		return is_array( $diplomas ) ? $diplomas : array();
	}

	/** Years of experience, or null when not filled in. */
	public static function years_experience( int $user_id ): ?int {
		$years = get_user_meta( $user_id, 'quest_years_experience', true );
		return '' === $years || false === $years ? null : (int) $years;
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

	public static function notice( string $type, string $text ): void {
		set_transient( 'quest_notice_' . get_current_user_id(), array( 'type' => $type, 'text' => $text ), 120 );
	}

	public static function take_notice(): array {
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
			'profile_about'        => 'save_about',
			'profile_cv'           => 'save_cv',
			'profile_look'         => 'save_look',
			'profile_availability' => 'save_availability',
			'availability_day'     => 'set_availability_day',
			'portfolio_add'        => 'add_portfolio',
			'portfolio_site'       => 'save_portfolio_site',
			'portfolio_delete'     => 'delete_portfolio',
			'profile_showcase'     => 'save_showcase',
			'profile_audience'     => 'save_audience',
			'audience_gate'        => 'save_audience_gate',
			'social_connect'       => 'social_connect',
			'social_sync'          => 'social_sync',
			'social_disconnect'    => 'social_disconnect',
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

		$tab = is_string( $tab ) ? $tab : '';
		// "profile:schedule" sends you back to a tab on your own profile instead of Edit profile.
		wp_safe_redirect( str_starts_with( $tab, 'profile:' ) ? self::profile_url( $user_id ) . '#' . substr( $tab, 8 ) : self::edit_url( $tab ) );
		exit;
	}

	/** URL of the member's looping banner video, or '' if none. */
	public static function banner_video( int $user_id ): string {
		$id = (int) get_user_meta( $user_id, 'quest_banner_video', true );
		$url = $id ? wp_get_attachment_url( $id ) : '';
		return $url ? (string) $url : '';
	}

	/**
	 * Contact details a creator or company chose to show: phone and email.
	 * Only signed-in accounts see them (see partials/contact.php).
	 *
	 * @return array{phone: string, email: string}
	 */
	public static function contact( int $user_id ): array {
		if ( ! in_array( Quest_Accounts::role_of( $user_id ), array( 'creator', 'company' ), true ) ) {
			return array( 'phone' => '', 'email' => '' );
		}
		return array(
			'phone' => (string) get_user_meta( $user_id, 'quest_contact_phone', true ),
			'email' => (string) get_user_meta( $user_id, 'quest_contact_email', true ),
		);
	}

	/** Keeps digits, spaces and + - ( ) . so "+216 22 123 456" stays readable. */
	public static function clean_phone( string $phone ): string {
		$phone = trim( preg_replace( '/[^0-9+\-\s().]/', '', $phone ) );
		$phone = preg_replace( '/\s+/', ' ', $phone );
		return preg_match_all( '/\d/', $phone ) >= 6 ? mb_substr( $phone, 0, 25 ) : '';
	}

	public static function edit_url( string $tab = '' ): string {
		$url = home_url( '/profile/edit/' );
		return $tab ? $url . '#' . $tab : $url;
	}

	/** Upload one image or PDF from a form field. Returns attachment id, 0 if none, or WP_Error. */
	public static function upload( string $field, array $allowed_mimes, int $max_mb = 5 ) {
		if ( empty( $_FILES[ $field ]['name'] ) ) {
			return 0;
		}
		if ( ! current_user_can( 'quest_upload' ) ) {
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
			// A good new upload wins over the "remove" tick; a rejected one keeps the current image.
			$result = self::upload( $field, self::image_mimes() );
			if ( is_wp_error( $result ) ) {
				$errors[] = $result->get_error_message();
			} elseif ( $result ) {
				self::replace_attachment( $user_id, $meta, (int) $result );
			} elseif ( ! empty( $_POST[ 'remove_' . $field ] ) ) {
				self::replace_attachment( $user_id, $meta, 0 );
			}
		}

		// Looping banner video (muted). Same rules: a good upload wins, a rejected one keeps the old video.
		$video = self::upload( 'banner_video', array( 'video/mp4', 'video/webm' ), 20 );
		if ( is_wp_error( $video ) ) {
			$errors[] = $video->get_error_message();
		} elseif ( $video ) {
			self::replace_attachment( $user_id, 'quest_banner_video', (int) $video );
		} elseif ( ! empty( $_POST['remove_banner_video'] ) ) {
			self::replace_attachment( $user_id, 'quest_banner_video', 0 );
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

		// Contact shown on the profile (creators and companies). Can differ from the sign-in email.
		if ( in_array( Quest_Accounts::role_of( $user_id ), array( 'creator', 'company' ), true ) ) {
			$raw_phone = sanitize_text_field( wp_unslash( $_POST['contact_phone'] ?? '' ) );
			$phone     = self::clean_phone( $raw_phone );
			if ( '' !== $raw_phone && '' === $phone ) {
				$errors[] = __( 'That phone number looks too short. Use digits, with + for the country code.', 'quest-core' );
			} else {
				update_user_meta( $user_id, 'quest_contact_phone', $phone );
			}
			$raw_email = trim( (string) wp_unslash( $_POST['contact_email'] ?? '' ) );
			$email     = sanitize_email( $raw_email );
			if ( '' !== $raw_email && ! is_email( $email ) ) {
				$errors[] = __( 'That contact email doesn\'t look right.', 'quest-core' );
			} else {
				update_user_meta( $user_id, 'quest_contact_email', $email );
			}
		}

		$bad_socials = Quest_Socials::save_from_post( $user_id );
		if ( $bad_socials ) {
			/* translators: %s: platform names */
			$errors[] = sprintf( __( 'Check your social media: %s. Paste the link to your profile, or just your @name.', 'quest-core' ), implode( ', ', $bad_socials ) );
		}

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

	private static function save_about( int $user_id ): string {
		// Hobbies: typed as a comma-separated list.
		$hobbies = array();
		foreach ( explode( ',', sanitize_text_field( wp_unslash( (string) ( $_POST['hobbies'] ?? '' ) ) ) ) as $hobby ) {
			$hobby = trim( mb_substr( trim( $hobby ), 0, 30 ) );
			if ( '' !== $hobby && ! in_array( mb_strtolower( $hobby ), array_map( 'mb_strtolower', $hobbies ), true ) ) {
				$hobbies[] = $hobby;
			}
		}
		update_user_meta( $user_id, 'quest_hobbies', array_slice( $hobbies, 0, self::MAX_HOBBIES ) );

		// Diplomas: rows of title, school, year. An empty title removes the row.
		$diplomas = array();
		foreach ( (array) wp_unslash( $_POST['diplomas'] ?? array() ) as $row ) {
			$row   = (array) $row;
			$title = mb_substr( sanitize_text_field( (string) ( $row['title'] ?? '' ) ), 0, 120 );
			if ( '' === $title ) {
				continue;
			}
			$year = preg_replace( '/[^0-9]/', '', (string) ( $row['year'] ?? '' ) );
			$diplomas[] = array(
				'title'  => $title,
				'school' => mb_substr( sanitize_text_field( (string) ( $row['school'] ?? '' ) ), 0, 120 ),
				'year'   => ( $year >= 1950 && $year <= (int) wp_date( 'Y' ) + 6 ) ? $year : '',
			);
		}
		update_user_meta( $user_id, 'quest_diplomas', array_slice( $diplomas, 0, self::MAX_DIPLOMAS ) );

		// Years of experience: 0 to 60, or empty.
		$years = trim( (string) wp_unslash( $_POST['years_experience'] ?? '' ) );
		if ( '' === $years || ! ctype_digit( $years ) ) {
			delete_user_meta( $user_id, 'quest_years_experience' ); // empty or not a whole number
		} else {
			update_user_meta( $user_id, 'quest_years_experience', min( 60, max( 0, (int) $years ) ) );
		}

		self::notice( 'success', __( 'About saved.', 'quest-core' ) );
		return 'about';
	}

	private static function save_cv( int $user_id ): string {
		$pdf = self::upload( 'cv_pdf', array( 'application/pdf' ), 10 );
		if ( is_wp_error( $pdf ) ) {
			self::notice( 'error', $pdf->get_error_message() );
			return 'resume';
		}
		if ( $pdf ) {
			self::replace_attachment( $user_id, 'quest_cv_pdf', (int) $pdf );
			self::notice( 'success', __( 'Resume uploaded. It now shows in the Resume tab on your profile.', 'quest-core' ) );
			return 'resume';
		}
		if ( ! empty( $_POST['remove_cv_pdf'] ) ) {
			self::replace_attachment( $user_id, 'quest_cv_pdf', 0 );
			self::notice( 'success', __( 'Resume removed.', 'quest-core' ) );
			return 'resume';
		}
		self::notice( 'error', __( 'Choose a PDF file first.', 'quest-core' ) );
		return 'resume';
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
		self::notice( 'success', __( 'Usual work days saved.', 'quest-core' ) );
		return 'profile:schedule';
	}

	private static function set_availability_day( int $user_id ): string {
		$from   = sanitize_text_field( wp_unslash( $_POST['from'] ?? '' ) );
		$to     = sanitize_text_field( wp_unslash( $_POST['to'] ?? '' ) ) ?: $from;
		$status = sanitize_key( wp_unslash( $_POST['status'] ?? '' ) );
		$note   = sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) );
		$result = Quest_Availability::set_days( $user_id, $from, $to, $status, $note, ! empty( $_POST['note_public'] ) );
		if ( ! is_wp_error( $result ) ) {
			do_action( 'quest_activity', $user_id, 'calendar', 0, self::class );
		}
		is_wp_error( $result )
			? self::notice( 'error', $result->get_error_message() )
			: self::notice( 'success', __( 'Schedule updated.', 'quest-core' ) );
		return 'profile:schedule';
	}

	private static function add_portfolio( int $user_id ): string {
		$title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
		if ( mb_strlen( $title ) < 2 ) {
			self::notice( 'error', __( 'Give your piece a title.', 'quest-core' ) );
			return 'resume';
		}
		$image = self::upload( 'image', self::image_mimes(), 8 );
		if ( is_wp_error( $image ) ) {
			self::notice( 'error', $image->get_error_message() );
			return 'resume';
		}
		$video = esc_url_raw( wp_unslash( $_POST['video'] ?? '' ) );
		$link  = Quest_Site_Preview::clean_url( wp_unslash( (string) ( $_POST['link'] ?? '' ) ) );
		if ( ! $image && ! $video && ! $link ) {
			self::notice( 'error', __( 'Add an image, a video link or a website.', 'quest-core' ) );
			return 'resume';
		}
		if ( count( Quest_Portfolio::items( $user_id ) ) >= Quest_Portfolio::MAX_ITEMS ) {
			if ( $image ) {
				wp_delete_attachment( (int) $image, true );
			}
			/* translators: %d: maximum number of portfolio pieces */
			self::notice( 'error', sprintf( __( 'This piece wasn\'t added. Your portfolio is full (%d pieces): remove one first.', 'quest-core' ), Quest_Portfolio::MAX_ITEMS ) );
			return 'resume';
		}
		if ( $link && ! $image && ! $video ) {
			Quest_Site_Preview::get( $link, true ); // Read the website now so the profile loads fast.
		}

		$created = Quest_Portfolio::create( $user_id, array(
			'title'   => $title,
			'text'    => sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ),
			'image'   => (int) $image,
			'video'   => $video,
			'link'    => $link,
			'outside' => ! empty( $_POST['outside'] ),
		) );
		if ( ! $created ) {
			if ( $image ) {
				wp_delete_attachment( (int) $image, true ); // Don't leave the upload lying around.
			}
			/* translators: %d: maximum number of portfolio pieces */
			self::notice( 'error', sprintf( __( 'This piece wasn\'t added. Your portfolio is full (%d pieces): remove one first.', 'quest-core' ), Quest_Portfolio::MAX_ITEMS ) );
			return 'resume';
		}
		self::notice( 'success', __( 'Added to your portfolio.', 'quest-core' ) );
		return 'resume';
	}

	private static function save_portfolio_site( int $user_id ): string {
		$raw = trim( (string) wp_unslash( $_POST['site'] ?? '' ) );
		if ( '' === $raw ) {
			delete_user_meta( $user_id, 'quest_portfolio_site' );
			self::notice( 'success', __( 'Portfolio website removed.', 'quest-core' ) );
			return 'resume';
		}
		if ( ! preg_match( '#^https?://#i', $raw ) ) {
			$raw = 'https://' . $raw;
		}
		$url = Quest_Site_Preview::clean_url( $raw );
		if ( '' === $url ) {
			self::notice( 'error', __( 'That website address doesn\'t look right. Try something like https://yourportfolio.com', 'quest-core' ) );
			return 'resume';
		}
		$site = Quest_Site_Preview::get( $url, true );
		update_user_meta( $user_id, 'quest_portfolio_site', $url );
		if ( empty( $site['ok'] ) ) {
			self::notice( 'success', __( 'Website saved. Quest couldn\'t reach it just now, so it shows as a simple link until it can.', 'quest-core' ) );
		} elseif ( empty( $site['embeddable'] ) ) {
			self::notice( 'success', __( 'Website saved. This site doesn\'t allow being shown inside other pages, so your profile shows a preview card that opens it.', 'quest-core' ) );
		} else {
			self::notice( 'success', __( 'Website saved. Visitors can now scroll through it on your Portfolio tab.', 'quest-core' ) );
		}
		return 'resume';
	}

	private static function delete_portfolio( int $user_id ): string {
		Quest_Portfolio::delete( $user_id, absint( $_POST['id'] ?? 0 ) );
		self::notice( 'success', __( 'Removed from your portfolio.', 'quest-core' ) );
		return 'resume';
	}

	/** Showcase picker on the Stats tab: 1 title and up to 5 badges. */
	private static function save_audience( int $user_id ): string {
		return Quest_Audience::save( $user_id );
	}

	private static function save_audience_gate( int $user_id ): string {
		return Quest_Audience::save_gate( $user_id );
	}

	private static function social_connect( int $user_id ): string {
		return Quest_Social_Links::start( $user_id );
	}

	private static function social_sync( int $user_id ): string {
		return Quest_Social_Links::sync_now( $user_id );
	}

	private static function social_disconnect( int $user_id ): string {
		return Quest_Social_Links::stop( $user_id );
	}

	private static function save_showcase( int $user_id ): string {
		$title  = sanitize_text_field( wp_unslash( $_POST['showcase_title'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$badges = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['showcase_badges'] ?? array() ) ); // phpcs:ignore WordPress.Security.NonceVerification
		Quest_Badges::save_showcase( $user_id, $title, $badges );
		self::notice( 'success', __( 'Showcase saved.', 'quest-core' ) );
		return 'profile:stats';
	}
}
