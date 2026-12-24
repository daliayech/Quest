<?php
/**
 * Direct messages between members (table {prefix}quest_messages), shown in a Facebook-style
 * messenger: a contacts panel opened from the side rail and chat windows docked at the bottom.
 *
 * Who can write to whom: a member you follow, or anyone who already wrote to you.
 * The browser polls with AJAX (no live socket): open windows every few seconds, unread counts less often.
 */

defined( 'ABSPATH' ) || exit;

class Quest_Messages {

	const DB_VERSION = '2'; // 2: mail, mail_at (Quest_Mail's queue)
	const MAX_LEN    = 2000;
	const PER_MINUTE = 20;

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'quest_messages';
	}

	public static function init(): void {
		foreach ( array( 'list', 'thread', 'send' ) as $a ) {
			add_action( 'wp_ajax_quest_msg_' . $a, array( __CLASS__, 'ajax_' . $a ) );
		}
		add_action( 'wp_footer', array( __CLASS__, 'render' ), 5 );
	}

	public static function install(): void {
		global $wpdb;
		if ( get_option( 'quest_messages_db' ) === self::DB_VERSION && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', self::table() ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			sender bigint(20) unsigned NOT NULL,
			recipient bigint(20) unsigned NOT NULL,
			body text NOT NULL,
			created_at datetime NOT NULL,
			read_at datetime NULL DEFAULT NULL,
			mail tinyint(3) unsigned NOT NULL DEFAULT 0,
			mail_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY pair (sender,recipient,id),
			KEY inbox (recipient,read_at),
			KEY mail (mail,mail_at)
		) $charset;" );
		update_option( 'quest_messages_db', self::DB_VERSION );
	}

	/** Members with a Quest role can message; a follow, or an earlier message to you, opens the chat. */
	public static function can_message( int $from, int $to ): bool {
		if ( ! $from || ! $to || $from === $to || '' === Quest_Accounts::role_of( $from ) || '' === Quest_Accounts::role_of( $to ) ) {
			return false;
		}
		if ( Quest_Sanctions::is_hidden( $from ) || Quest_Sanctions::is_hidden( $to ) ) {
			return false;
		}
		return Quest_Follows::is_following( $from, $to ) || self::has_written( $to, $from );
	}

	public static function has_written( int $from, int $to ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE sender = %d AND recipient = %d LIMIT 1', $from, $to ) ); // phpcs:ignore WordPress.DB
	}

	public static function unread_total( int $user_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE recipient = %d AND read_at IS NULL', $user_id ) ); // phpcs:ignore WordPress.DB
	}

	public static function person( int $id ): array {
		return array(
			'id'      => $id,
			'name'    => Quest_Quests::name( $id ),
			'avatar'  => Quest_Profiles::image_url( $id, 'quest_avatar', 'thumbnail' ),
			'initial' => mb_strtoupper( mb_substr( Quest_Quests::name( $id ), 0, 1 ) ),
			'url'     => Quest_Profiles::profile_url( $id ),
		);
	}

	/** People you follow plus everyone you have talked with, latest conversation first. */
	public static function contacts( int $user_id ): array {
		global $wpdb;
		$t    = self::table();
		$rows = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB
			"SELECT CASE WHEN sender = %d THEN recipient ELSE sender END AS other, MAX(id) AS last_id,
				SUM(CASE WHEN recipient = %d AND read_at IS NULL THEN 1 ELSE 0 END) AS unread
			FROM $t WHERE sender = %d OR recipient = %d GROUP BY other ORDER BY last_id DESC LIMIT 50", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$user_id,
			$user_id,
			$user_id,
			$user_id
		), ARRAY_A );
		$out = array();
		foreach ( $rows as $r ) {
			$other = (int) $r['other'];
			if ( ! get_userdata( $other ) ) {
				continue;
			}
			$last          = $wpdb->get_row( $wpdb->prepare( "SELECT sender, body, created_at FROM $t WHERE id = %d", (int) $r['last_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB
			$out[ $other ] = self::person( $other ) + array(
				'unread'    => (int) $r['unread'],
				'last'      => $last ? ( (int) $last['sender'] === $user_id ? __( 'You:', 'quest-core' ) . ' ' : '' ) . mb_substr( self::shown( $last['body'] ), 0, 60 ) : '',
				'lastAt'    => $last ? human_time_diff( strtotime( $last['created_at'] . ' UTC' ) ) : '',
				'following' => Quest_Follows::is_following( $user_id, $other ),
			);
		}
		foreach ( Quest_Follows::following( $user_id ) as $other ) {
			if ( ! isset( $out[ $other ] ) && get_userdata( $other ) ) {
				$out[ $other ] = self::person( $other ) + array( 'unread' => 0, 'last' => '', 'lastAt' => '', 'following' => true );
			}
		}
		return array_values( $out );
	}

	/** Messages between two members, after a message id (0 = the latest 50). Marks incoming ones read. */
	public static function thread( int $user_id, int $other, int $after = 0 ): array {
		global $wpdb;
		$t = self::table();
		if ( $after ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE id > %d AND ((sender = %d AND recipient = %d) OR (sender = %d AND recipient = %d)) ORDER BY id ASC LIMIT 100", $after, $user_id, $other, $other, $user_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		} else {
			$rows = array_reverse( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE (sender = %d AND recipient = %d) OR (sender = %d AND recipient = %d) ORDER BY id DESC LIMIT 50", $user_id, $other, $other, $user_id ), ARRAY_A ) ); // phpcs:ignore WordPress.DB
		}
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET read_at = %s WHERE recipient = %d AND sender = %d AND read_at IS NULL", current_time( 'mysql', true ), $user_id, $other ) ); // phpcs:ignore WordPress.DB
		return array_map( fn( $r ) => self::shape( $r, $user_id ), $rows );
	}

	/** An empty body means staff took the message down (Quest_Reports): nobody can send an empty one. */
	private static function shown( string $body ): string {
		return '' !== $body ? $body : __( 'Removed by the Quest team', 'quest-core' );
	}

	private static function shape( array $r, int $user_id ): array {
		$ts = strtotime( $r['created_at'] . ' UTC' );
		return array(
			'id'   => (int) $r['id'],
			'mine' => (int) $r['sender'] === $user_id,
			'body' => self::shown( (string) $r['body'] ),
			'gone' => '' === $r['body'], // taken down after a report
			'at'   => wp_date( 'j M, H:i', $ts ),
			'seen' => ! empty( $r['read_at'] ),
		);
	}

	/** @return array|WP_Error the saved message */
	public static function send( int $from, int $to, string $body ) {
		global $wpdb;
		$body = trim( str_replace( "\r\n", "\n", $body ) );
		if ( '' === $body ) {
			return new WP_Error( 'quest_msg', __( 'Write a message first.', 'quest-core' ) );
		}
		if ( Quest_Sanctions::is_suspended( $to ) ) {
			return new WP_Error( 'quest_msg', __( 'This account is suspended.', 'quest-core' ) );
		}
		if ( Quest_Closing::is_closing( $to ) || Quest_Closing::is_closed( $to ) ) {
			return new WP_Error( 'quest_msg', __( 'This account is closed.', 'quest-core' ) );
		}
		if ( ! self::can_message( $from, $to ) ) {
			return new WP_Error( 'quest_msg', __( 'Follow this member to send them a message.', 'quest-core' ) );
		}
		$key  = 'quest_msg_rate_' . $from;
		$sent = (int) get_transient( $key );
		if ( $sent >= self::PER_MINUTE ) {
			return new WP_Error( 'quest_msg', __( 'You are sending messages too fast. Wait a minute and try again.', 'quest-core' ) );
		}
		set_transient( $key, $sent + 1, MINUTE_IN_SECONDS );
		$row = array(
			'sender'     => $from,
			'recipient'  => $to,
			'body'       => mb_substr( $body, 0, self::MAX_LEN ),
			'created_at' => current_time( 'mysql', true ),
		);
		$wpdb->insert( self::table(), $row + self::mail_stamp( $from, $to ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return self::shape( $row + array( 'id' => (int) $wpdb->insert_id, 'read_at' => null ), $from );
	}

	/** One email per conversation: a message joins the one already waiting or sent for it. */
	private static function mail_stamp( int $from, int $to ): array {
		global $wpdb;
		$old   = $wpdb->get_row( $wpdb->prepare( 'SELECT mail, mail_at FROM ' . self::table() . ' WHERE sender = %d AND recipient = %d AND read_at IS NULL AND mail > 0 ORDER BY id DESC LIMIT 1', $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$stamp = Quest_Mail::stamp( $to, 'message', $old );
		return $old && $stamp['mail_at'] === $old['mail_at'] ? array() : $stamp;
	}

	private static function check(): int {
		check_ajax_referer( 'quest_msg', 'nonce' );
		$uid = get_current_user_id();
		if ( ! $uid || '' === Quest_Accounts::role_of( $uid ) ) {
			wp_send_json_error( array( 'message' => __( 'Sign in to use messages.', 'quest-core' ) ), 403 );
		}
		return $uid;
	}

	public static function ajax_list(): void {
		$uid = self::check();
		wp_send_json_success( array( 'unread' => self::unread_total( $uid ), 'contacts' => self::contacts( $uid ) ) );
	}

	public static function ajax_thread(): void {
		$uid   = self::check();
		$other = absint( $_POST['with'] ?? 0 );
		if ( ! $other || ! get_userdata( $other ) ) {
			wp_send_json_error( array( 'message' => __( 'This member doesn\'t exist.', 'quest-core' ) ), 404 );
		}
		wp_send_json_success( array(
			'person'   => self::person( $other ),
			'canWrite' => self::can_message( $uid, $other ),
			'suspended' => Quest_Sanctions::is_suspended( $other ),
			'closed'   => Quest_Closing::is_closing( $other ) || Quest_Closing::is_closed( $other ),
			'messages' => self::thread( $uid, $other, absint( $_POST['after'] ?? 0 ) ),
			'unread'   => self::unread_total( $uid ),
		) );
	}

	public static function ajax_send(): void {
		$uid = self::check();
		$msg = self::send( $uid, absint( $_POST['to'] ?? 0 ), sanitize_textarea_field( wp_unslash( (string) ( $_POST['body'] ?? '' ) ) ) );
		if ( is_wp_error( $msg ) ) {
			wp_send_json_error( array( 'message' => $msg->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'message' => $msg ) );
	}

	/** The messenger shell: contacts panel + window dock, filled by the theme's JavaScript. */
	public static function render(): void {
		$uid = get_current_user_id();
		if ( ! $uid || '' === Quest_Accounts::role_of( $uid ) ) {
			return;
		}
		?>
		<div class="q-msgr" data-q-msgr data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'quest_msg' ) ); ?>" data-me="<?php echo (int) $uid; ?>"
			data-t-empty="<?php esc_attr_e( 'Follow creators and companies to message them here.', 'quest-core' ); ?>"
			data-t-team="<?php esc_attr_e( 'The Quest team can read messages to handle reports and keep Quest safe.', 'quest-core' ); ?>"
			data-t-say="<?php esc_attr_e( 'Say hello 👋', 'quest-core' ); ?>"
			data-t-locked="<?php esc_attr_e( 'Follow this member to send them a message.', 'quest-core' ); ?>"
			data-t-suspended="<?php esc_attr_e( 'This account is suspended.', 'quest-core' ); ?>"
			data-t-closed="<?php esc_attr_e( 'This account is closed.', 'quest-core' ); ?>"
			data-t-report="<?php esc_attr_e( 'Report this message', 'quest-core' ); ?>"
			data-t-close="<?php esc_attr_e( 'Close chat', 'quest-core' ); ?>"
			data-t-min="<?php esc_attr_e( 'Minimize chat', 'quest-core' ); ?>"
			data-t-seen="<?php esc_attr_e( 'Seen', 'quest-core' ); ?>"
			data-t-fail="<?php esc_attr_e( 'Not sent. Try again.', 'quest-core' ); ?>"
			data-t-ph="<?php esc_attr_e( 'Aa', 'quest-core' ); ?>"
			data-t-send="<?php esc_attr_e( 'Send', 'quest-core' ); ?>">
			<aside class="q-msgr__panel" id="q-msgr-panel" hidden aria-labelledby="q-msgr-title">
				<header class="q-msgr__phead">
					<h2 id="q-msgr-title"><?php esc_html_e( 'Messages', 'quest-core' ); ?></h2>
					<button type="button" class="q-ibtn q-msgr__x" data-q-msgr-close aria-label="<?php esc_attr_e( 'Close messages', 'quest-core' ); ?>"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
				</header>
				<label class="q-msgr__search"><span class="screen-reader-text"><?php esc_html_e( 'Search people', 'quest-core' ); ?></span>
					<input type="search" placeholder="<?php esc_attr_e( 'Search people you follow', 'quest-core' ); ?>" data-q-msgr-filter autocomplete="off"></label>
				<p class="q-msgr__note"><?php esc_html_e( 'The Quest team can read messages to handle reports and keep Quest safe.', 'quest-core' ); ?></p>
				<ul class="q-msgr__list" data-q-msgr-list aria-live="polite"></ul>
			</aside>
			<div class="q-msgr__dock" data-q-msgr-dock></div>
		</div>
		<?php
	}
}
