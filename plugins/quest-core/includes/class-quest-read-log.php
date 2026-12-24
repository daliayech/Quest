<?php
/**
 * Reading log: which admin read which messages, and when (wp-admin › Quest Members › Reading log).
 *
 * One row for each conversation, list of conversations or reported message an admin was shown, in
 * wp-admin or on an order's page. It keeps who, when, which conversation, the words searched for and
 * the period the shown messages cover, never the messages themselves. Opening the same thing again within
 * WINDOW only moves the row's last_at. An admin's own conversations aren't logged.
 *
 * Every admin sees the log and nobody can edit it from wp-admin; rows go after KEEP_DAYS, as the
 * privacy policy says. Any new place that shows members' messages to admins must call add().
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Read_Log {

	const DB_VERSION = '1';
	const PER_PAGE   = 50;
	const KEEP_DAYS  = 1095; // 3 years, like reports. Also in legal/privacy-*.md.
	const WINDOW     = 30 * MINUTE_IN_SECONDS;

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'quest_read_log';
	}

	public static function init(): void {
		add_action( 'quest_daily', array( __CLASS__, 'purge' ) );
		add_action( 'load-edit-comments.php', array( __CLASS__, 'close_comment_list' ) );
		add_action( 'load-comment.php', array( __CLASS__, 'close_comment_editor' ) );
	}

	public static function install(): void {
		global $wpdb;
		if ( get_option( 'quest_read_log_db' ) === self::DB_VERSION && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', self::table() ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		// member_a, member_b: the two in a chat or a report, buyer and seller, a quest's company, or whose list or co-pilot chat it is.
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			admin_id bigint(20) unsigned NOT NULL,
			admin_name varchar(250) NOT NULL DEFAULT '',
			kind varchar(20) NOT NULL,
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			member_a bigint(20) unsigned NOT NULL DEFAULT 0,
			member_b bigint(20) unsigned NOT NULL DEFAULT 0,
			words varchar(200) NOT NULL DEFAULT '',
			shown int(10) unsigned NOT NULL DEFAULT 0,
			oldest varchar(19) NOT NULL DEFAULT '',
			newest varchar(19) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			last_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY admin_id (admin_id,last_at),
			KEY member_a (member_a),
			KEY member_b (member_b),
			KEY object_id (object_id),
			KEY created_at (created_at)
		) $charset;" );
		update_option( 'quest_read_log_db', self::DB_VERSION );
	}

	/* ------------------------------------------------------------------ */
	/* Writing                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Note that the admin signed in was shown messages.
	 *
	 * @param string $kind  a key of kinds(), or list_chat, list_quest, list_order
	 * @param int    $shown number of messages, or of conversations in a list
	 * @param array  $lines the messages shown, each with 'at' (UTC), oldest first
	 */
	public static function add( string $kind, int $object, int $a, int $b, int $shown, array $lines = array(), string $words = '' ): void {
		global $wpdb;
		$admin = wp_get_current_user();
		if ( ! $admin->exists() || in_array( $admin->ID, array( $a, $b ), true ) ) {
			return;
		}
		$t     = self::table();
		$now   = current_time( 'mysql', true );
		$times = array_filter( array_column( $lines, 'at' ) );
		$same  = array(
			'admin_id'  => $admin->ID,
			'kind'      => $kind,
			'object_id' => $object,
			'member_a'  => $a,
			'member_b'  => $b,
			'words'     => mb_substr( $words, 0, 200 ),
			'shown'     => $shown,
			'oldest'    => $times ? substr( (string) min( $times ), 0, 19 ) : '',
			'newest'    => $times ? substr( (string) max( $times ), 0, 19 ) : '',
		);
		// phpcs:disable WordPress.DB
		$row = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM $t WHERE admin_id = %d AND last_at > %s AND kind = %s AND object_id = %d AND member_a = %d AND member_b = %d AND words = %s AND shown = %d AND oldest = %s AND newest = %s ORDER BY id DESC LIMIT 1",
			$same['admin_id'],
			gmdate( 'Y-m-d H:i:s', time() - self::WINDOW ),
			$same['kind'],
			$same['object_id'],
			$same['member_a'],
			$same['member_b'],
			$same['words'],
			$same['shown'],
			$same['oldest'],
			$same['newest']
		) );
		if ( $row ) {
			$wpdb->update( $t, array( 'last_at' => $now ), array( 'id' => $row ) );
		} else {
			$wpdb->insert( $t, $same + array( 'admin_name' => mb_substr( $admin->display_name, 0, 250 ), 'created_at' => $now, 'last_at' => $now ) );
		}
		// phpcs:enable
	}

	public static function purge(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE last_at < %s', gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}

	/** Quest messages are stored as comments: WordPress' own comment screens would show them without logging it. */
	public static function close_comment_list(): void {
		$type = sanitize_key( wp_unslash( $_REQUEST['comment_type'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( Quest_Quests::MSG_TYPE === $type ) {
			wp_safe_redirect( Quest_Records::url( array( 'view' => 'talks', 'type' => 'quest' ) ) );
			exit;
		}
	}

	public static function close_comment_editor(): void {
		$c = get_comment( absint( $_REQUEST['c'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $c && Quest_Quests::MSG_TYPE === $c->comment_type ) {
			wp_safe_redirect( Quest_Records::quest_url( (int) $c->comment_post_ID ) );
			exit;
		}
	}

	/* ------------------------------------------------------------------ */
	/* Reading the log                                                     */
	/* ------------------------------------------------------------------ */

	public static function url( array $args = array() ): string {
		return Quest_Records::url( array( 'view' => 'reads' ) + $args );
	}

	/** @return array<string, string> the choices of the filter; 'list' covers the three list_ kinds */
	public static function kinds(): array {
		return array(
			'chat'    => __( 'Private chat', 'quest-core' ),
			'quest'   => __( 'Quest messages', 'quest-core' ),
			'order'   => __( 'Order messages', 'quest-core' ),
			'copilot' => __( 'Co-pilot chat', 'quest-core' ),
			'report'  => __( 'Reported message', 'quest-core' ),
			'list'    => __( 'Lists and searches', 'quest-core' ),
		);
	}

	/** @return array<int, string> every admin in the log, by the name they have now or had last */
	public static function admins(): array {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( 'SELECT admin_id, MAX(id) AS last_id FROM ' . self::table() . ' GROUP BY admin_id' ) ?: array() as $r ) { // phpcs:ignore WordPress.DB
			$user = get_userdata( (int) $r->admin_id );
			$out[ (int) $r->admin_id ] = $user ? $user->display_name : (string) $wpdb->get_var( $wpdb->prepare( 'SELECT admin_name FROM ' . self::table() . ' WHERE id = %d', $r->last_id ) ); // phpcs:ignore WordPress.DB
		}
		asort( $out );
		return $out;
	}

	/**
	 * The latest reading first.
	 *
	 * @param int[]|null $members only readings of these members' conversations; null for all
	 * @return array{items: object[], total: int}
	 */
	public static function rows( int $admin, string $kind, ?array $members, int $page, int $per = self::PER_PAGE ): array {
		global $wpdb;
		$where = '1=1';
		if ( $admin ) {
			$where .= $wpdb->prepare( ' AND admin_id = %d', $admin );
		}
		if ( 'list' === $kind ) {
			$where .= " AND kind IN ('list_chat','list_quest','list_order')";
		} elseif ( isset( self::kinds()[ $kind ] ) ) {
			$where .= $wpdb->prepare( ' AND kind = %s', $kind );
		}
		if ( null !== $members ) {
			$ids    = array_merge( array( 0 ), array_map( 'intval', $members ) );
			$in     = implode( ',', array_diff( $ids, array( 0 ) ) ?: array( -1 ) );
			$text   = "'" . implode( "','", $ids ) . "'";
			$where .= " AND ( member_a IN ($in) OR member_b IN ($in) OR ( kind = 'quest' AND ("
				. $wpdb->prepare( " object_id IN ( SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_author IN ($in) )", Quest_Quests::POST_TYPE )
				. " OR object_id IN ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_q_member' AND meta_value IN ($text) ) ) ) )";
		}
		$t     = self::table();
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $where" ); // phpcs:ignore WordPress.DB
		$items = $wpdb->get_results( "SELECT * FROM $t WHERE $where ORDER BY last_at DESC, id DESC " . $wpdb->prepare( 'LIMIT %d OFFSET %d', $per, ( $page - 1 ) * $per ) ) ?: array(); // phpcs:ignore WordPress.DB
		return array( 'items' => $items, 'total' => $total );
	}

	/** Table cells for one row, as safe HTML: when, who, what, what was shown. @return string[] */
	public static function cells( object $r ): array {
		$from  = Quest_Records::when( $r->created_at );
		$until = Quest_Records::when( $r->last_at );
		$user  = get_userdata( (int) $r->admin_id );
		$a     = (int) $r->member_a;
		$b     = (int) $r->member_b;
		$both  = Quest_Records::person( $a ) . ' · ' . Quest_Records::person( $b );
		$link  = fn( string $url, string $label ): string => '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		$list  = str_starts_with( $r->kind, 'list_' );
		$label = '<strong>' . esc_html( $list ? ( Quest_Records::talk_types()[ substr( $r->kind, 5 ) ] ?? $r->kind ) : ( self::kinds()[ $r->kind ] ?? $r->kind ) ) . '</strong>';
		$title = '';
		if ( 'quest' === $r->kind || 'order' === $r->kind ) {
			$title = 'order' === $r->kind ? (string) get_post_meta( (int) $r->object_id, '_o_title', true ) : (string) get_post_field( 'post_title', (int) $r->object_id );
			$title = '' !== $title ? $title : '#' . (int) $r->object_id;
		}
		$what = match ( $r->kind ) {
			'chat'    => $both . ' · ' . $link( Quest_Records::chat_url( $a, $b ), __( 'Conversation', 'quest-core' ) ),
			'quest'   => $link( Quest_Records::quest_url( (int) $r->object_id ), $title ) . ' · ' . Quest_Records::person( $a ),
			'order'   => $link( Quest_Records::url( array( 'view' => 'talk', 'type' => 'order', 'id' => (int) $r->object_id ) ), $title ) . ' · ' . $both,
			'copilot' => Quest_Records::person( $a ),
			'report'  => $both,
			default   => $a ? Quest_Records::person( $a ) : esc_html__( 'All members', 'quest-core' ),
		};
		if ( '' !== $r->words ) {
			/* translators: %s: words the admin searched for */
			$what .= '<br>' . esc_html( sprintf( __( 'Searched for: %s', 'quest-core' ), $r->words ) );
		}
		$n     = number_format_i18n( (int) $r->shown );
		$shown = $list
			/* translators: %s: number */
			? sprintf( _n( '%s conversation, latest message only', '%s conversations, latest message of each', (int) $r->shown, 'quest-core' ), $n )
			/* translators: %s: number */
			: sprintf( _n( '%s message', '%s messages', (int) $r->shown, 'quest-core' ), $n );
		$span = '';
		if ( '' !== $r->oldest ) {
			$x    = Quest_Records::when( $r->oldest );
			$y    = Quest_Records::when( $r->newest );
			$span = '<br><span style="color:#646970;">' . esc_html( $x === $y ? $x : $x . ' ' . Quest_I18n::arrow() . ' ' . $y ) . '</span>';
		}
		return array(
			esc_html( $from ) . ( $from === $until ? '' : '<br><span style="color:#646970;">' . esc_html( sprintf( /* translators: %s: date and time */ __( 'again until %s', 'quest-core' ), $until ) ) . '</span>' ),
			'<strong>' . esc_html( $user ? $user->display_name : $r->admin_name ) . '</strong>' . ( $user ? '' : '<br>' . esc_html__( 'Account deleted', 'quest-core' ) ),
			$label . '<br>' . $what,
			esc_html( $shown ) . $span,
		);
	}

	/** @return string[] */
	public static function head(): array {
		return array( __( 'When', 'quest-core' ), __( 'Admin', 'quest-core' ), __( 'What they read', 'quest-core' ), __( 'Messages shown', 'quest-core' ) );
	}
}
