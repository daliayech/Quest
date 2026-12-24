<?php
/**
 * Accounts: sign-up, log-in, log-out and onboarding.
 *
 * Pages (created automatically): /join, /login, /welcome.
 * Each page holds a shortcode: [quest_join], [quest_login], [quest_onboarding].
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Accounts {

	const META_ONBOARDED = 'quest_onboarded';

	/** Pages this module needs: option key => [slug, title, shortcode]. */
	public static function pages(): array {
		return array(
			'quest_page_join'    => array( 'join', __( 'Join Quest', 'quest-core' ), '[quest_join]' ),
			'quest_page_login'   => array( 'login', __( 'Log in', 'quest-core' ), '[quest_login]' ),
			'quest_page_welcome' => array( 'welcome', __( 'Set up your profile', 'quest-core' ), '[quest_onboarding]' ),
		);
	}

	/** Languages members can say they speak. The site itself is EN/FR/AR. */
	public static function languages(): array {
		return array(
			'ar' => __( 'Arabic', 'quest-core' ),
			'en' => __( 'English', 'quest-core' ),
			'fr' => __( 'French', 'quest-core' ),
			'de' => __( 'German', 'quest-core' ),
			'it' => __( 'Italian', 'quest-core' ),
			'es' => __( 'Spanish', 'quest-core' ),
			'tr' => __( 'Turkish', 'quest-core' ),
		);
	}

	public static function company_sizes(): array {
		return array(
			'1'     => __( 'Just me', 'quest-core' ),
			'2-10'  => __( '2 to 10 people', 'quest-core' ),
			'11-50' => __( '11 to 50 people', 'quest-core' ),
			'51+'   => __( 'More than 50 people', 'quest-core' ),
		);
	}

	public static function init(): void {
		add_shortcode( 'quest_join', array( __CLASS__, 'render_join' ) );
		add_shortcode( 'quest_login', array( __CLASS__, 'render_login' ) );
		add_shortcode( 'quest_onboarding', array( __CLASS__, 'render_onboarding' ) );

		add_action( 'template_redirect', array( __CLASS__, 'handle_forms' ) );
		add_action( 'template_redirect', array( __CLASS__, 'redirects' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'visitors_gate' ), 0 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'rest_gate' ), 10, 3 );
		add_action( 'admin_init', array( __CLASS__, 'block_admin' ) );
		add_filter( 'show_admin_bar', array( __CLASS__, 'show_admin_bar' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
	}

	/* ------------------------------------------------------------------ */
	/* Setup                                                               */
	/* ------------------------------------------------------------------ */

	/** Create the module's pages if they don't exist yet. */
	public static function create_pages(): void {
		foreach ( self::pages() as $option => list( $slug, $title, $shortcode ) ) {
			$page_id = (int) get_option( $option );
			if ( $page_id && get_post( $page_id ) ) {
				continue;
			}
			$existing = get_page_by_path( $slug );
			$page_id  = $existing ? $existing->ID : wp_insert_post( array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => $slug,
				'post_title'   => $title,
				'post_content' => $shortcode,
			) );
			if ( $page_id && ! is_wp_error( $page_id ) ) {
				update_option( $option, (int) $page_id );
			}
		}
	}

	public static function url( string $page ): string {
		$id = (int) get_option( 'quest_page_' . $page );
		return $id ? (string) get_permalink( $id ) : home_url( '/' . $page . '/' );
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                             */
	/* ------------------------------------------------------------------ */

	/** The member's Quest role (creator, company, explorer) or '' for admins and others. */
	public static function role_of( int $user_id ): string {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return '';
		}
		foreach ( array( Quest_Roles::CREATOR => 'creator', Quest_Roles::COMPANY => 'company', Quest_Roles::EXPLORER => 'explorer' ) as $role => $key ) {
			if ( in_array( $role, (array) $user->roles, true ) ) {
				return $key;
			}
		}
		return '';
	}

	public static function is_onboarded( int $user_id ): bool {
		return (bool) get_user_meta( $user_id, self::META_ONBOARDED, true );
	}

	/** Errors and old values survive one redirect in a short-lived transient. */
	private static function flash( string $form, array $errors, array $old = array() ): void {
		set_transient( 'quest_flash_' . self::flash_key(), array( 'form' => $form, 'errors' => $errors, 'old' => $old ), 120 );
	}

	private static function take_flash( string $form ): array {
		$key  = 'quest_flash_' . self::flash_key();
		$data = get_transient( $key );
		if ( is_array( $data ) && $data['form'] === $form ) {
			delete_transient( $key );
			return $data;
		}
		return array( 'errors' => array(), 'old' => array() );
	}

	private static function flash_key(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return is_user_logged_in() ? 'u' . get_current_user_id() : md5( $ip . wp_salt() );
	}

	private static function template( string $name, array $vars = array() ): string {
		ob_start();
		extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract
		include QUEST_CORE_DIR . 'templates/' . $name . '.php';
		return (string) ob_get_clean();
	}

	/* ------------------------------------------------------------------ */
	/* Rendering                                                           */
	/* ------------------------------------------------------------------ */

	public static function render_join(): string {
		if ( is_user_logged_in() ) {
			return self::template( 'already-in' );
		}
		return self::template( 'join', self::take_flash( 'join' ) );
	}

	public static function render_login(): string {
		if ( is_user_logged_in() ) {
			return self::template( 'already-in' );
		}
		return self::template( 'login', self::take_flash( 'login' ) );
	}

	public static function render_onboarding(): string {
		if ( ! is_user_logged_in() ) {
			return self::template( 'login', array( 'errors' => array(), 'old' => array() ) );
		}
		$user_id = get_current_user_id();
		$flash   = self::take_flash( 'onboarding' );

		return self::template( 'onboarding', array(
			'role'     => self::role_of( $user_id ),
			'user'     => wp_get_current_user(),
			'errors'   => $flash['errors'],
			'old'      => $flash['old'],
			'groups'   => Quest_Specialties::grouped(),
			'saved'    => array(
				'occupation'  => (int) get_user_meta( $user_id, 'quest_occupation', true ),
				'specialties' => array_map( 'intval', (array) get_user_meta( $user_id, 'quest_specialties', true ) ),
				'languages'   => (array) get_user_meta( $user_id, 'quest_languages', true ),
				'country'     => (string) get_user_meta( $user_id, 'quest_country', true ),
				'city'        => (string) get_user_meta( $user_id, 'quest_city', true ),
				'headline'    => (string) get_user_meta( $user_id, 'quest_headline', true ),
				'company'     => (string) get_user_meta( $user_id, 'quest_company_name', true ),
				'website'     => (string) get_user_meta( $user_id, 'quest_company_website', true ),
				'industry'    => (string) get_user_meta( $user_id, 'quest_company_industry', true ),
				'size'        => (string) get_user_meta( $user_id, 'quest_company_size', true ),
			),
		) );
	}

	/* ------------------------------------------------------------------ */
	/* Form handling                                                       */
	/* ------------------------------------------------------------------ */

	public static function handle_forms(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['quest_action'] ) ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['quest_action'] ) );

		match ( $action ) {
			'join'       => self::handle_join(),
			'login'      => self::handle_login(),
			'onboarding' => self::handle_onboarding(),
			default      => null,
		};
	}

	private static function handle_join(): void {
		if ( ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_join' ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}

		$type     = sanitize_key( wp_unslash( $_POST['account_type'] ?? '' ) );
		$name     = sanitize_text_field( wp_unslash( $_POST['display_name'] ?? '' ) );
		$email    = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
		$password = (string) wp_unslash( $_POST['password'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- passwords are not sanitized.
		$agree    = ! empty( $_POST['agree'] );
		$old      = array( 'account_type' => $type, 'display_name' => $name, 'email' => $email );

		$roles  = array( 'creator' => Quest_Roles::CREATOR, 'company' => Quest_Roles::COMPANY, 'explorer' => Quest_Roles::EXPLORER );
		$errors = array();

		if ( ! isset( $roles[ $type ] ) ) {
			$errors['account_type'] = __( 'Choose Creator, Company or Explorer.', 'quest-core' );
		}
		if ( mb_strlen( $name ) < 2 ) {
			$errors['display_name'] = 'company' === $type
				? __( 'Enter your company name.', 'quest-core' )
				: __( 'Enter your name.', 'quest-core' );
		}
		if ( ! is_email( $email ) ) {
			$errors['email'] = __( 'Enter a valid email address.', 'quest-core' );
		} elseif ( email_exists( $email ) ) {
			$errors['email'] = __( 'An account with this email already exists. Try logging in.', 'quest-core' );
		}
		if ( strlen( $password ) < 8 ) {
			$errors['password'] = __( 'Use at least 8 characters.', 'quest-core' );
		}
		if ( ! $agree ) {
			$errors['agree'] = __( 'You need to be 18 or older and accept the terms to join.', 'quest-core' );
		}

		if ( $errors ) {
			self::flash( 'join', $errors, $old );
			wp_safe_redirect( self::url( 'join' ) );
			exit;
		}

		$user_id = wp_insert_user( array(
			'user_login'   => self::unique_login( $name ),
			'user_email'   => $email,
			'user_pass'    => $password,
			'display_name' => $name,
			'nickname'     => $name,
			'role'         => $roles[ $type ],
		) );

		if ( is_wp_error( $user_id ) ) {
			self::flash( 'join', array( 'general' => $user_id->get_error_message() ), $old );
			wp_safe_redirect( self::url( 'join' ) );
			exit;
		}

		if ( 'company' === $type ) {
			update_user_meta( $user_id, 'quest_company_name', $name );
		}
		update_user_meta( $user_id, self::META_ONBOARDED, 0 );

		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, true );

		/** Fires after a Quest account is created. */
		do_action( 'quest_account_created', $user_id, $type );

		wp_safe_redirect( self::url( 'welcome' ) );
		exit;
	}

	/** Usernames are never shown; build one from the email. */
	/** The public address /u/{login}/ comes from this, so it is made from the name shown, never from the email. */
	private static function unique_login( string $name ): string {
		$base  = preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( $name ) ) );
		$base  = trim( substr( $base, 0, 40 ), '-' ) ?: 'member';
		$login = $base;
		$i     = 1;
		while ( username_exists( $login ) ) {
			$login = $base . ++$i;
		}
		return $login;
	}

	private static function handle_login(): void {
		if ( ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_login' ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}

		$email = sanitize_text_field( wp_unslash( $_POST['email'] ?? '' ) );
		$user  = wp_signon( array(
			'user_login'    => $email,
			'user_password' => (string) wp_unslash( $_POST['password'] ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			'remember'      => ! empty( $_POST['remember'] ),
		), is_ssl() );

		if ( is_wp_error( $user ) ) {
			self::flash( 'login', array( 'general' => __( 'That email and password don\'t match. Try again.', 'quest-core' ) ), array( 'email' => $email ) );
			wp_safe_redirect( add_query_arg( Quest_Notify::link_args(), self::url( 'login' ) ) );
			exit;
		}

		// Came from a link in an email: go on to what it was about.
		$link = self::is_onboarded( $user->ID ) && '' !== self::role_of( $user->ID ) ? Quest_Notify::link_args() : array();
		wp_safe_redirect( $link ? Quest_Notify::url( $link ) : self::after_login_url( $user ) );
		exit;
	}

	private static function handle_onboarding(): void {
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( self::url( 'login' ) );
			exit;
		}
		if ( ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_onboarding' ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}

		$user_id = get_current_user_id();
		$role    = self::role_of( $user_id );
		$errors  = array();

		$languages = array_values( array_intersect(
			array_map( 'sanitize_key', (array) wp_unslash( $_POST['languages'] ?? array() ) ),
			array_keys( self::languages() )
		) );
		$country   = sanitize_text_field( wp_unslash( $_POST['country'] ?? '' ) );
		$city      = sanitize_text_field( wp_unslash( $_POST['city'] ?? '' ) );

		if ( ! $languages ) {
			$errors['languages'] = __( 'Pick at least one language.', 'quest-core' );
		}

		$old = array( 'languages' => $languages, 'country' => $country, 'city' => $city );

		if ( 'creator' === $role ) {
			$occupation  = absint( $_POST['occupation'] ?? 0 );
			$specialties = array_values( array_unique( array_filter(
				array_map( 'absint', (array) wp_unslash( $_POST['specialties'] ?? array() ) ),
				fn( $id ) => Quest_Specialties::is_type( $id, 'specialty' ) || Quest_Specialties::is_type( $id, 'occupation' )
			) ) );
			$headline    = sanitize_text_field( wp_unslash( $_POST['headline'] ?? '' ) );

			if ( ! Quest_Specialties::is_type( $occupation, 'occupation' ) ) {
				$errors['occupation'] = __( 'Choose your main occupation.', 'quest-core' );
			}
			$specialties = array_values( array_diff( $specialties, array( $occupation ) ) );
			if ( ! $specialties ) {
				$errors['specialties'] = __( 'Choose at least one specialty.', 'quest-core' );
			} elseif ( count( $specialties ) > Quest_Specialties::MAX_PER_CREATOR ) {
				/* translators: %d: maximum number of specialties */
				$errors['specialties'] = sprintf( __( 'Choose up to %d specialties.', 'quest-core' ), Quest_Specialties::MAX_PER_CREATOR );
			}
			$old += array( 'occupation' => $occupation, 'specialties' => $specialties, 'headline' => $headline );
		}

		if ( 'company' === $role ) {
			$company  = sanitize_text_field( wp_unslash( $_POST['company'] ?? '' ) );
			$website  = esc_url_raw( wp_unslash( $_POST['website'] ?? '' ) );
			$industry = sanitize_text_field( wp_unslash( $_POST['industry'] ?? '' ) );
			$size     = sanitize_text_field( wp_unslash( $_POST['size'] ?? '' ) );

			if ( mb_strlen( $company ) < 2 ) {
				$errors['company'] = __( 'Enter your company name.', 'quest-core' );
			}
			if ( ! isset( self::company_sizes()[ $size ] ) ) {
				$errors['size'] = __( 'Choose your company size.', 'quest-core' );
			}
			$old += array( 'company' => $company, 'website' => $website, 'industry' => $industry, 'size' => $size );
		}

		if ( $errors ) {
			self::flash( 'onboarding', $errors, $old );
			wp_safe_redirect( self::url( 'welcome' ) );
			exit;
		}

		update_user_meta( $user_id, 'quest_languages', $languages );
		update_user_meta( $user_id, 'quest_country', $country );
		update_user_meta( $user_id, 'quest_city', $city );

		if ( 'creator' === $role ) {
			update_user_meta( $user_id, 'quest_occupation', $occupation );
			update_user_meta( $user_id, 'quest_specialties', $specialties );
			update_user_meta( $user_id, 'quest_headline', $headline );
			// Also attach the terms to the user so search can query them.
			wp_set_object_terms( $user_id, array_merge( array( $occupation ), $specialties ), Quest_Specialties::TAXONOMY );
		}

		if ( 'company' === $role ) {
			update_user_meta( $user_id, 'quest_company_name', $company );
			update_user_meta( $user_id, 'quest_company_website', $website );
			update_user_meta( $user_id, 'quest_company_industry', $industry );
			update_user_meta( $user_id, 'quest_company_size', $size );
			wp_update_user( array( 'ID' => $user_id, 'display_name' => $company ) );
		}

		update_user_meta( $user_id, self::META_ONBOARDED, 1 );

		/** Fires when a member finishes or updates onboarding. */
		do_action( 'quest_onboarding_saved', $user_id, $role );

		wp_safe_redirect( add_query_arg( 'saved', '1', Quest_Profiles::profile_url( $user_id ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Access rules                                                        */
	/* ------------------------------------------------------------------ */

	public static function after_login_url( WP_User $user ): string {
		if ( user_can( $user, 'manage_options' ) ) {
			return admin_url();
		}
		return self::is_onboarded( $user->ID ) ? home_url( '/' ) : self::url( 'welcome' );
	}

	public static function login_redirect( $redirect_to, $requested, $user ) {
		return $user instanceof WP_User ? self::after_login_url( $user ) : $redirect_to;
	}

	/** Members who haven't finished onboarding are sent back to it. */
	public static function redirects(): void {
		if ( ! is_user_logged_in() || is_admin() || wp_doing_ajax() ) {
			return;
		}
		$user_id = get_current_user_id();
		if ( '' === self::role_of( $user_id ) || self::is_onboarded( $user_id ) ) {
			return;
		}
		$welcome = (int) get_option( 'quest_page_welcome' );
		if ( $welcome && ! is_page( $welcome ) ) {
			wp_safe_redirect( self::url( 'welcome' ) );
			exit;
		}
	}

	/**
	 * WordPress's own data addresses (/wp-json/wp/v2/…) list users, posts and comments to anyone.
	 * Quest doesn't use them, so only staff, who need them for the wp-admin editor, get an answer.
	 */
	public static function rest_gate( $result, $server, $request ) {
		$route = strtolower( (string) $request->get_route() );
		if ( null === $result && preg_match( '#^/(wp/v2|oembed/1\.0/embed|batch/v1)(/|$)#', $route ) && ! current_user_can( 'edit_others_posts' ) ) {
			return new WP_Error( 'quest_rest', __( 'You can\'t open this.', 'quest-core' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return $result;
	}

	/**
	 * Visitors with no account see only the home page, the Showcase (linked from the home page),
	 * Join and Log in. Links in emails lead to Log in. Any other address sends them to the home page.
	 */
	public static function visitors_gate(): void {
		if ( is_user_logged_in() || is_admin() || wp_doing_ajax() || is_robots() || is_favicon() ) {
			return;
		}
		if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) && 'HEAD' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			return; // Form posts (Join, Log in) handle themselves.
		}
		if ( get_query_var( Quest_Notify::QUERY_VAR ) && Quest_Notify::link_args() ) {
			return; // A link in an email: Quest_Notify::page() asks to log in first.
		}
		if ( class_exists( 'Quest_Showcase' ) && get_query_var( Quest_Showcase::QUERY_VAR ) ) {
			return;
		}
		foreach ( array( 'join', 'login' ) as $page ) {
			$id = (int) get_option( 'quest_page_' . $page );
			if ( $id && is_page( $id ) ) {
				return;
			}
		}
		$home = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		$path = trailingslashit( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/', PHP_URL_PATH ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( $home === $path && is_front_page() ) {
			return;
		}
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}

	/** Only admins use the WordPress back office. */
	public static function block_admin(): void {
		if ( wp_doing_ajax() || current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( '' !== self::role_of( get_current_user_id() ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
	}

	public static function show_admin_bar( bool $show ): bool {
		return current_user_can( 'manage_options' ) ? $show : false;
	}
}
