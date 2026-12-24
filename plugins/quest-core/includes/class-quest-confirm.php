<?php
/**
 * New members confirm their email address.
 *
 * Joining sends an email with a link. Until it is used, the account has the user meta META, a bar on
 * every page asks for it, and Quest_Mail sends nothing else to that address. The member can finish
 * their profile and look around, but anything that reaches other people (posts, likes, messages,
 * quests, orders, reviews…) is refused: see ALLOWED and AJAX. Fake accounts can't farm XP this way.
 *
 * An account without META counts as confirmed, so accounts made before this existed, and those staff
 * create in wp-admin, are never asked. Resetting the password from an email confirms the address too.
 *
 * Staff can switch the whole step off (wp-admin > Quest Emails) or confirm one member by hand
 * (wp-admin > the member's record), in case the site can't send emails.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Confirm {

	const META    = 'quest_confirm_pending'; // { sent: unix time, day: 'Y-m-d', n: emails that day, ok: bool }
	const DONE    = 'quest_confirm_done';    // unix time
	const EXPIRES = 7 * DAY_IN_SECONDS;
	const GAP     = MINUTE_IN_SECONDS;       // between two emails
	const PER_DAY = 5;

	/** Forms (quest_action) a member can send before confirming: only what concerns their own account. */
	const ALLOWED = array(
		'join', 'login', 'onboarding', 'confirm_send', 'confirm_change', 'warning_read', 'notify_prefs', 'notify_read_all',
		'profile_basics', 'profile_about', 'profile_cv', 'profile_look', 'profile_availability', 'availability_day',
		'profile_showcase', 'profile_audience', 'audience_gate', 'social_connect', 'social_sync', 'social_disconnect', 'portfolio_add', 'portfolio_site', 'portfolio_delete',
		'company_details', 'company_verify', 'account_close',
	);

	/** AJAX calls refused until then. */
	const AJAX = array( 'quest_msg_send', 'quest_feed_react', 'quest_share', 'quest_follow' );

	public static function init(): void {
		add_action( 'quest_account_created', array( __CLASS__, 'on_join' ), 20 );
		add_action( 'after_password_reset', array( __CLASS__, 'on_password_reset' ) );
		add_action( 'template_redirect', array( __CLASS__, 'link_page' ), -30 ); // Before the visitors' gate: the link works signed out.
		add_action( 'template_redirect', array( __CLASS__, 'gate_form' ), -15 ); // After the suspension gate, before every form.
		add_action( 'admin_init', array( __CLASS__, 'gate_ajax' ), 1 );
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'gate_rest' ), 201 );
		add_action( 'pre_comment_on_post', array( __CLASS__, 'gate_comment' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_form' ), 5 );
		add_action( 'wp_body_open', array( __CLASS__, 'bar' ) );
		add_action( 'admin_post_quest_confirm_member', array( __CLASS__, 'admin_confirm' ) );
	}

	/* ------------------------------------------------------------------ */
	/* State                                                               */
	/* ------------------------------------------------------------------ */

	/** Still has to confirm? Always no while staff have the step switched off. */
	public static function is_pending( int $user_id ): bool {
		return $user_id && Quest_Mail::settings()['confirm'] && is_array( get_user_meta( $user_id, self::META, true ) );
	}

	public static function confirm( int $user_id ): void {
		if ( delete_user_meta( $user_id, self::META ) ) {
			update_user_meta( $user_id, self::DONE, time() );
		}
	}

	public static function on_join( int $user_id ): void {
		if ( Quest_Mail::settings()['confirm'] ) {
			update_user_meta( $user_id, self::META, array() );
			self::send( $user_id );
		}
	}

	/** They opened the reset link in that mailbox. */
	public static function on_password_reset( $user ): void {
		if ( $user instanceof WP_User ) {
			self::confirm( $user->ID );
		}
	}

	/* ------------------------------------------------------------------ */
	/* The email                                                           */
	/* ------------------------------------------------------------------ */

	/** The address is part of the proof: a link sent to an address that was corrected since doesn't work. */
	private static function token( WP_User $user, int $expires ): string {
		return substr( hash_hmac( 'sha256', 'quest-confirm|' . $user->ID . '|' . strtolower( $user->user_email ) . '|' . $expires, wp_salt( 'auth' ) ), 0, 32 );
	}

	public static function link( WP_User $user ): string {
		$expires = time() + self::EXPIRES;
		return add_query_arg( array( 'quest_confirm' => $user->ID, 'e' => $expires, 'k' => self::token( $user, $expires ) ), home_url( '/' ) );
	}

	/** How many emails were sent today. */
	private static function sent_today( array $p ): int {
		return gmdate( 'Y-m-d' ) === ( $p['day'] ?? '' ) ? (int) ( $p['n'] ?? 0 ) : 0;
	}

	/** Send the link. False when the mail server refused it. */
	private static function send( int $user_id ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		$p = (array) get_user_meta( $user_id, self::META, true );
		$p = array( 'sent' => time(), 'day' => gmdate( 'Y-m-d' ), 'n' => self::sent_today( $p ) + 1, 'ok' => false );
		update_user_meta( $user_id, self::META, $p ); // First, so two clicks at once don't send two.
		$p['ok'] = Quest_Mail::send_confirm( $user, self::link( $user ) );
		update_user_meta( $user_id, self::META, $p );
		return $p['ok'];
	}

	/* ------------------------------------------------------------------ */
	/* The link                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * /?quest_confirm=ID&e=EXPIRES&k=TOKEN. Mail programs open links by themselves to check them, so a
	 * signed-out reader presses a button; the member's own signed-in browser confirms at once.
	 */
	public static function link_page(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- the token in the address is the proof.
		if ( empty( $_GET['quest_confirm'] ) ) {
			return;
		}
		$uid     = absint( $_GET['quest_confirm'] );
		$expires = absint( $_GET['e'] ?? 0 );
		$key     = isset( $_GET['k'] ) && is_string( $_GET['k'] ) ? sanitize_key( $_GET['k'] ) : '';
		// phpcs:enable
		$user  = get_userdata( $uid );
		$valid = $user && hash_equals( self::token( $user, $expires ), $key );
		$mine  = $valid && get_current_user_id() === $uid;
		if ( ! $valid ) {
			$state = 'bad';
		} elseif ( ! is_array( get_user_meta( $uid, self::META, true ) ) ) {
			$state = 'done'; // The link was already used.
		} elseif ( $expires < time() ) {
			$state = 'old';
		} elseif ( $mine || 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			self::confirm( $uid );
			$state = 'done';
		} else {
			$state = 'ask';
		}
		if ( $valid && ! $mine ) {
			switch_to_user_locale( $uid );
		}
		$name = $valid ? Quest_Quests::name( $uid ) : '';
		$next = is_user_logged_in() ? Quest_Accounts::after_login_url( wp_get_current_user() ) : Quest_Accounts::url( 'login' );
		nocache_headers();
		status_header( 'bad' === $state ? 403 : 200 );
		header( 'Referrer-Policy: no-referrer' );
		include QUEST_CORE_DIR . 'templates/confirm-page.php';
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* The bar                                                             */
	/* ------------------------------------------------------------------ */

	public static function bar(): void {
		$uid = get_current_user_id();
		if ( ! self::is_pending( $uid ) ) {
			return;
		}
		$p      = (array) get_user_meta( $uid, self::META, true );
		$email  = wp_get_current_user()->user_email;
		$notice = get_transient( 'quest_confirm_notice_' . $uid );
		delete_transient( 'quest_confirm_notice_' . $uid );
		$notice = is_array( $notice ) ? $notice : array();
		include QUEST_CORE_DIR . 'templates/partials/confirm-bar.php';
	}

	/** "Send it again" and "Change address" in the bar. */
	public static function handle_form(): void {
		$action = isset( $_POST['quest_action'] ) ? sanitize_key( wp_unslash( $_POST['quest_action'] ) ) : '';
		if ( ! in_array( $action, array( 'confirm_send', 'confirm_change' ), true ) || ! is_user_logged_in() ) {
			return;
		}
		if ( ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_' . $action ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}
		$uid = get_current_user_id();
		if ( self::is_pending( $uid ) ) {
			$typed = 'confirm_change' === $action ? sanitize_text_field( wp_unslash( $_POST['email'] ?? '' ) ) : null;
			$error = self::again( $uid, $typed );
			set_transient( 'quest_confirm_notice_' . $uid, array( 'error' => $error, 'typed' => $error ? (string) $typed : '' ), 120 );
		}
		wp_safe_redirect( home_url( wp_unslash( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ) ) ) );
		exit;
	}

	/** Send the email again, to a new address if one is given. Returns what went wrong, or ''. */
	private static function again( int $uid, ?string $email ): string {
		$p   = (array) get_user_meta( $uid, self::META, true );
		$old = get_userdata( $uid )->user_email;
		$new = null !== $email && strtolower( $email ) !== strtolower( $old );
		if ( $new && ! is_email( $email ) ) {
			return __( 'Enter a valid email address.', 'quest-core' );
		}
		if ( self::sent_today( $p ) >= self::PER_DAY ) {
			return __( 'That’s enough emails for today. Check your spam folder, or try again tomorrow.', 'quest-core' );
		}
		if ( ! $new && ! empty( $p['ok'] ) && (int) ( $p['sent'] ?? 0 ) > time() - self::GAP ) {
			return __( 'We just sent it. Wait a minute before asking for another one.', 'quest-core' );
		}
		if ( $new ) {
			if ( email_exists( $email ) ) {
				return __( 'Another account uses this email address.', 'quest-core' );
			}
			add_filter( 'send_email_change_email', '__return_false' ); // WordPress would write to the mistyped address.
			$r = wp_update_user( array( 'ID' => $uid, 'user_email' => $email ) );
			remove_filter( 'send_email_change_email', '__return_false' );
			if ( is_wp_error( $r ) ) {
				return $r->get_error_message();
			}
		}
		return self::send( $uid ) ? '' : __( 'The email could not be sent. Try again in a few minutes.', 'quest-core' );
	}

	/* ------------------------------------------------------------------ */
	/* What has to wait                                                    */
	/* ------------------------------------------------------------------ */

	private static function refusal(): string {
		return __( 'Confirm your email address first. The link is in the email we sent you.', 'quest-core' );
	}

	/** Any form that isn't in ALLOWED, so a new feature waits by default. */
	public static function gate_form(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! self::is_pending( get_current_user_id() ) ) {
			return;
		}
		$action = isset( $_POST['quest_action'] ) && is_string( $_POST['quest_action'] ) ? sanitize_key( wp_unslash( $_POST['quest_action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- only refuses.
		if ( in_array( $action, self::ALLOWED, true ) && empty( $_POST['quest_coins_form'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$state = 'wait';
		$name  = '';
		$next  = '';
		nocache_headers();
		status_header( 403 );
		include QUEST_CORE_DIR . 'templates/confirm-page.php';
		exit;
	}

	public static function gate_ajax(): void {
		$action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_key( $_REQUEST['action'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- only refuses.
		if ( wp_doing_ajax() && in_array( $action, self::AJAX, true ) && self::is_pending( get_current_user_id() ) ) {
			wp_send_json_error( array( 'message' => self::refusal() ), 403 );
		}
	}

	public static function gate_rest( $result ) {
		if ( ! is_wp_error( $result ) && ! in_array( $_SERVER['REQUEST_METHOD'] ?? 'GET', array( 'GET', 'HEAD', 'OPTIONS' ), true ) && self::is_pending( get_current_user_id() ) ) {
			return new WP_Error( 'quest_confirm', self::refusal(), array( 'status' => 403 ) );
		}
		return $result;
	}

	public static function gate_comment(): void {
		if ( self::is_pending( get_current_user_id() ) ) {
			wp_die( esc_html( self::refusal() ), '', array( 'response' => 403, 'back_link' => true ) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* wp-admin                                                            */
	/* ------------------------------------------------------------------ */

	/** Members who still have to confirm. */
	public static function count_pending(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s", self::META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** "Mark as confirmed" on a member's record. */
	public static function admin_confirm(): void {
		$member = absint( $_POST['member'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can’t do that.', 'quest-core' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'quest_confirm_member_' . $member );
		self::confirm( $member );
		wp_safe_redirect( Quest_Records::member_url( $member ) );
		exit;
	}
}
