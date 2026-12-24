<?php
/**
 * Bug reports: the bug button in the top bar opens a pop-up where anyone signed in says what is broken
 * on the site. Staff read them in wp-admin › Quest Bugs and mark them fixed.
 *
 * The page, browser, screen size, language and version are saved with each report. Only the path of the
 * page is kept: what follows the "?" can hold private links.
 *
 * Reports about members or their content are Quest_Reports; problems with an order are Quest_Order_Problems.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Bugs {

	const DB_VERSION = '1';
	const PER_PAGE   = 30;
	const PER_DAY    = 20;
	const MAX_TEXT   = 2000;

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'quest_bugs';
	}

	public static function init(): void {
		add_action( 'wp_ajax_quest_bug', array( __CLASS__, 'ajax_send' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_dialog' ), 7 );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_quest_bug_status', array( __CLASS__, 'admin_status' ) );
		add_action( 'quest_account_erased', array( __CLASS__, 'forget' ) );
		add_filter( 'quest_desk_queues', array( __CLASS__, 'desk' ) );
	}

	public static function install(): void {
		global $wpdb;
		if ( get_option( 'quest_bugs_db' ) === self::DB_VERSION && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', self::table() ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			body text NOT NULL,
			page varchar(500) NOT NULL DEFAULT '',
			browser varchar(300) NOT NULL DEFAULT '',
			screen varchar(20) NOT NULL DEFAULT '',
			lang varchar(20) NOT NULL DEFAULT '',
			version varchar(20) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'open',
			fixed_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			fixed_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY queue (status,id),
			KEY user_id (user_id,created_at)
		) $charset;" );
		update_option( 'quest_bugs_db', self::DB_VERSION );
	}

	/* ------------------------------------------------------------------ */
	/* Reporting                                                           */
	/* ------------------------------------------------------------------ */

	/** The pop-up, once per page. The theme's main.js opens it from [data-q-bug-open]. */
	public static function render_dialog(): void {
		if ( is_user_logged_in() ) {
			include QUEST_CORE_DIR . 'templates/partials/bug-dialog.php';
		}
	}

	/** The path of a page on this site, or '' for anything else. */
	private static function clean_page( string $url ): string {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		return is_string( $path ) && str_starts_with( $path, '/' ) && ! str_starts_with( $path, '//' ) ? mb_substr( sanitize_text_field( rawurldecode( $path ) ), 0, 500 ) : '';
	}

	/** @return true|WP_Error */
	public static function send( int $user_id, string $body, string $page, string $screen, string $browser ) {
		global $wpdb;
		$body = mb_substr( trim( $body ), 0, self::MAX_TEXT );
		if ( '' === $body ) {
			return new WP_Error( 'quest_bug', __( 'Write what went wrong first.', 'quest-core' ) );
		}
		$t     = self::table();
		$today = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE user_id = %d AND created_at > %s", $user_id, gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
		if ( $today >= self::PER_DAY ) {
			return new WP_Error( 'quest_bug', __( 'You sent many reports today. Try again tomorrow.', 'quest-core' ) );
		}
		$ok = $wpdb->insert( $t, array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'user_id'    => $user_id,
			'body'       => $body,
			'page'       => self::clean_page( $page ),
			'browser'    => mb_substr( $browser, 0, 300 ),
			'screen'     => preg_match( '/^\d{1,5}x\d{1,5}$/', $screen ) ? $screen : '',
			'lang'       => determine_locale(),
			'version'    => QUEST_CORE_VERSION,
			'status'     => 'open',
			'created_at' => current_time( 'mysql', true ),
		) );
		return $ok ? true : new WP_Error( 'quest_bug', __( 'Your report could not be saved. Please try again.', 'quest-core' ) );
	}

	public static function ajax_send(): void {
		check_ajax_referer( 'quest_bug', 'nonce' );
		$res = self::send(
			get_current_user_id(),
			sanitize_textarea_field( wp_unslash( $_POST['body'] ?? '' ) ),
			(string) wp_unslash( $_POST['page'] ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- clean_page().
			sanitize_text_field( wp_unslash( $_POST['screen'] ?? '' ) ),
			sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) )
		);
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ), 400 );
		}
		wp_send_json_success();
	}

	/** An erased account takes its reports with it. */
	public static function forget( int $user_id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'user_id' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/* ------------------------------------------------------------------ */
	/* wp-admin › Quest Bugs                                               */
	/* ------------------------------------------------------------------ */

	public static function count( string $status ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE status = %s', $status ) ); // phpcs:ignore WordPress.DB
	}

	/** Open ones: longest wait first. Fixed ones: latest first. */
	public static function rows( string $status, int $limit, int $offset = 0 ): array {
		global $wpdb;
		$order = 'open' === $status ? 'id ASC' : 'fixed_at DESC, id DESC';
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE status = %s ORDER BY $order LIMIT %d OFFSET %d", $status, $limit, $offset ) ) ?: array(); // phpcs:ignore WordPress.DB
	}

	public static function desk( array $queues ): array {
		$items = array();
		foreach ( self::rows( 'open', 100 ) as $b ) {
			$items[] = array( 'text' => wp_html_excerpt( $b->body, 80, '…' ), 'at' => (int) strtotime( $b->created_at . ' UTC' ), 'url' => '' );
		}
		$queues['bugs'] = array(
			'label' => __( 'Bug reports', 'quest-core' ),
			'help'  => __( 'Things people say are broken on the site.', 'quest-core' ),
			'url'   => self::admin_url(),
			'items' => $items,
		);
		return $queues;
	}

	public static function admin_url( array $args = array() ): string {
		return add_query_arg( array( 'page' => 'quest-bugs' ) + $args, admin_url( 'admin.php' ) );
	}

	public static function admin_menu(): void {
		$n     = self::count( 'open' );
		$title = __( 'Quest Bugs', 'quest-core' ) . ( $n ? ' <span class="awaiting-mod">' . $n . '</span>' : '' );
		add_menu_page( __( 'Quest Bugs', 'quest-core' ), $title, 'manage_options', 'quest-bugs', array( __CLASS__, 'admin_page' ), 'dashicons-buddicons-replies', 61 );
	}

	public static function admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$view = 'fixed' === sanitize_key( wp_unslash( $_GET['view'] ?? '' ) ) ? 'fixed' : 'open';
		$page = max( 1, absint( $_GET['paged'] ?? 1 ) );
		// phpcs:enable
		$counts = array( 'open' => self::count( 'open' ), 'fixed' => self::count( 'fixed' ) );
		$rows   = self::rows( $view, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );
		include QUEST_CORE_DIR . 'templates/admin-bugs.php';
	}

	/** Mark one as fixed, or open it again. */
	public static function admin_status(): void {
		$id = absint( $_POST['bug'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'quest_bug_' . $id ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'quest-core' ) );
		}
		global $wpdb;
		$fixed = 'fixed' === sanitize_key( wp_unslash( $_POST['to'] ?? '' ) );
		$wpdb->update( self::table(), array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'status'   => $fixed ? 'fixed' : 'open',
			'fixed_by' => $fixed ? get_current_user_id() : 0,
			'fixed_at' => $fixed ? current_time( 'mysql', true ) : null,
		), array( 'id' => $id ) );
		wp_safe_redirect( self::admin_url( $fixed ? array() : array( 'view' => 'fixed' ) ) );
		exit;
	}
}
