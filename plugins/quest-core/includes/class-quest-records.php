<?php
/**
 * wp-admin › Quest Members: everything Quest holds about an account, for admins only.
 *
 * - Members: every account, with search; each opens a record with its messages, money, work,
 *   history, co-pilot chat and saved data.
 * - Quests: every Co-op quest, past and current, with its conversation, history log and money.
 * - Messages: every conversation on Quest (private chats, quest messages, order messages).
 *
 * Reading here changes nothing: messages stay unread for the member they were sent to.
 * Every conversation or list of messages shown goes in Quest_Read_Log.
 * Passwords can't be shown (WordPress only keeps a scrambled form) and SECRET data never is.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Records {

	const PAGE     = 'quest-members';
	const PER_PAGE = 50;
	const LINES    = 200; // messages per page of a conversation

	/** Never shown, not even to admins: the member's own AI key, and scrambled network and browser ids. */
	const SECRET = array( 'quest_copilot_key', 'quest_social_links', 'quest_social_id_youtube', 'quest_social_id_instagram', 'quest_social_id_tiktok', 'quest_social_id_twitch', 'quest_seen_nets', 'quest_seen_devices', 'quest_seen_day', 'quest_confirm_pending', 'quest_confirm_done' );

	/** Saved data that holds file ids. */
	const FILES = array( 'quest_avatar', 'quest_banner', 'quest_banner_video', 'quest_cv_pdf', 'quest_audience_proofs' );

	/** Saved data that holds member ids, and category ids. */
	const PEOPLE = array( 'quest_following', 'quest_referred_by', 'quest_referrals' );
	const TERMS  = array( 'quest_specialties', 'quest_company_hires' );

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
	}

	public static function admin_menu(): void {
		add_menu_page( __( 'Quest Members', 'quest-core' ), __( 'Quest Members', 'quest-core' ), 'manage_options', self::PAGE, array( __CLASS__, 'admin_page' ), 'dashicons-groups', 57 );
	}

	/* ------------------------------------------------------------------ */
	/* Links                                                               */
	/* ------------------------------------------------------------------ */

	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::PAGE ) + $args, admin_url( 'admin.php' ) );
	}

	public static function member_url( int $id, string $tab = '' ): string {
		return self::url( array_filter( array( 'member' => $id, 'tab' => $tab ) ) );
	}

	/** One private chat, opened on the page that holds a message. */
	public static function chat_url( int $a, int $b, int $message = 0 ): string {
		$args = array( 'view' => 'talk', 'type' => 'chat', 'a' => min( $a, $b ), 'b' => max( $a, $b ) );
		if ( $message ) {
			$args['at'] = $message;
		}
		return self::url( $args ) . ( $message ? '#m' . $message : '' );
	}

	/** The chat a private message belongs to, or '' when it doesn't exist. */
	public static function message_url( int $message ): string {
		global $wpdb;
		$m = $wpdb->get_row( $wpdb->prepare( 'SELECT sender, recipient FROM ' . Quest_Messages::table() . ' WHERE id = %d', $message ) ); // phpcs:ignore WordPress.DB
		return $m ? self::chat_url( (int) $m->sender, (int) $m->recipient, $message ) : '';
	}

	/** A member's name, linked to their record. Safe to print. */
	public static function person( int $id ): string {
		$user = get_userdata( $id );
		return $user
			? '<a href="' . esc_url( self::member_url( $id ) ) . '">' . esc_html( Quest_Quests::name( $id ) ) . '</a>'
			: esc_html__( 'Former member', 'quest-core' );
	}

	public static function when( string $utc ): string {
		$t = $utc ? strtotime( $utc . ' UTC' ) : false;
		return $t ? wp_date( 'j M Y, H:i', $t ) : '';
	}

	/* ------------------------------------------------------------------ */
	/* Members                                                             */
	/* ------------------------------------------------------------------ */

	/** @return int[] accounts whose name or email holds this text */
	public static function find( string $text, int $limit = 200 ): array {
		return array_map( 'intval', get_users( array(
			'search'         => '*' . $text . '*',
			'search_columns' => array( 'display_name', 'user_nicename', 'user_email' ),
			'number'         => $limit,
			'fields'         => 'ID',
		) ) );
	}

	/** @return array{items: WP_User[], total: int} newest account first */
	public static function members( string $search, string $type, int $page ): array {
		$roles = array( 'creator' => Quest_Roles::CREATOR, 'company' => Quest_Roles::COMPANY, 'explorer' => Quest_Roles::EXPLORER );
		$args  = array(
			'role__in'    => isset( $roles[ $type ] ) ? array( $roles[ $type ] ) : array_values( $roles ),
			'number'      => self::PER_PAGE,
			'offset'      => ( $page - 1 ) * self::PER_PAGE,
			'orderby'     => 'registered',
			'order'       => 'DESC',
			'count_total' => true,
		);
		if ( '' !== $search ) {
			$args += array( 'search' => '*' . $search . '*', 'search_columns' => array( 'display_name', 'user_nicename', 'user_email' ) );
		}
		$q = new WP_User_Query( $args );
		return array( 'items' => $q->get_results(), 'total' => (int) $q->get_total() );
	}

	/* ------------------------------------------------------------------ */
	/* Conversations                                                       */
	/* ------------------------------------------------------------------ */

	public static function talk_types(): array {
		return array(
			'chat'  => __( 'Private chats', 'quest-core' ),
			'quest' => __( 'Quest messages', 'quest-core' ),
			'order' => __( 'Order messages', 'quest-core' ),
		);
	}

	/**
	 * Conversations, the latest first. With a search, only those holding that text; $n then counts matches.
	 *
	 * @return array{items: array<int, array{url:string, title:string, n:int, last:string, at:string}>, total:int} title is safe HTML
	 */
	public static function talks( string $type, int $member = 0, string $search = '', int $page = 1, int $per = self::PER_PAGE ): array {
		$from = ( $page - 1 ) * $per;
		return match ( $type ) {
			'quest' => self::quest_talks( $member, $search, $per, $from ),
			'order' => self::order_talks( $member, $search, $per, $from ),
			default => self::chats( $member, $search, $per, $from ),
		};
	}

	private static function chats( int $member, string $search, int $per, int $from ): array {
		global $wpdb;
		$t     = Quest_Messages::table();
		$where = '1=1';
		if ( $member ) {
			$where .= $wpdb->prepare( ' AND (sender = %d OR recipient = %d)', $member, $member );
		}
		if ( '' !== $search ) {
			$where .= $wpdb->prepare( ' AND body LIKE %s', '%' . $wpdb->esc_like( $search ) . '%' );
		}
		$pairs = "SELECT CASE WHEN sender < recipient THEN sender ELSE recipient END AS a, CASE WHEN sender < recipient THEN recipient ELSE sender END AS b, COUNT(*) AS n, MAX(id) AS last_id FROM $t WHERE $where GROUP BY a, b";
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ( $pairs ) AS g" ); // phpcs:ignore WordPress.DB
		$rows  = $wpdb->get_results( "$pairs ORDER BY last_id DESC " . $wpdb->prepare( 'LIMIT %d OFFSET %d', $per, $from ) ) ?: array(); // phpcs:ignore WordPress.DB
		$items = array();
		foreach ( $rows as $r ) {
			$last    = $wpdb->get_row( $wpdb->prepare( "SELECT sender, body, created_at FROM $t WHERE id = %d", $r->last_id ) ); // phpcs:ignore WordPress.DB
			$body    = '' !== (string) $last->body ? $last->body : __( '(taken down)', 'quest-core' );
			$items[] = array(
				'url'   => self::chat_url( (int) $r->a, (int) $r->b, '' !== $search ? (int) $r->last_id : 0 ),
				'title' => self::person( (int) $r->a ) . ' · ' . self::person( (int) $r->b ),
				'n'     => (int) $r->n,
				'last'  => Quest_Quests::name( (int) $last->sender ) . ': ' . $body,
				'at'    => (string) $last->created_at,
			);
		}
		return array( 'items' => $items, 'total' => $total );
	}

	/** @return int[] ids of the member's quests or orders; never empty, so it is safe in IN () */
	private static function ids_of( string $type, int $member ): array {
		$posts = 'quest' === $type ? self::quests_of( $member ) : self::orders_of( $member );
		return array_merge( array( 0 ), wp_list_pluck( $posts, 'ID' ) );
	}

	private static function quest_talks( int $member, string $search, int $per, int $from ): array {
		global $wpdb;
		$where = $wpdb->prepare( "comment_type = %s AND comment_approved IN ('1','post-trashed')", Quest_Quests::MSG_TYPE );
		if ( $member ) {
			$where .= ' AND comment_post_ID IN (' . implode( ',', array_map( 'intval', self::ids_of( 'quest', $member ) ) ) . ')';
		}
		if ( '' !== $search ) {
			$where .= $wpdb->prepare( ' AND comment_content LIKE %s', '%' . $wpdb->esc_like( $search ) . '%' );
		}
		$sql   = "SELECT comment_post_ID AS quest, COUNT(*) AS n, MAX(comment_ID) AS last_id FROM {$wpdb->comments} WHERE $where GROUP BY comment_post_ID";
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ( $sql ) AS g" ); // phpcs:ignore WordPress.DB
		$items = array();
		foreach ( $wpdb->get_results( "$sql ORDER BY last_id DESC " . $wpdb->prepare( 'LIMIT %d OFFSET %d', $per, $from ) ) ?: array() as $r ) { // phpcs:ignore WordPress.DB
			$last    = get_comment( (int) $r->last_id );
			$items[] = array(
				'url'   => self::url( array( 'view' => 'talk', 'type' => 'quest', 'id' => (int) $r->quest ) ) . ( '' !== $search ? '#m' . (int) $r->last_id : '' ),
				'title' => esc_html( get_the_title( (int) $r->quest ) ) . ' · ' . self::person( Quest_Quests::company( (int) $r->quest ) ),
				'n'     => (int) $r->n,
				'last'  => Quest_Quests::name( (int) $last->user_id ) . ': ' . $last->comment_content,
				'at'    => (string) $last->comment_date_gmt,
			);
		}
		return array( 'items' => $items, 'total' => $total );
	}

	private static function order_talks( int $member, string $search, int $per, int $from ): array {
		global $wpdb;
		$where = $wpdb->prepare( "p.post_type = %s AND p.post_status = 'private'", Quest_Orders::POST_TYPE );
		if ( $member ) {
			$where .= ' AND p.ID IN (' . implode( ',', array_map( 'intval', self::ids_of( 'order', $member ) ) ) . ')';
		}
		if ( '' !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where .= $wpdb->prepare( " AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key IN ('_o_log','_o_brief') AND m.meta_value LIKE %s )", $like );
		}
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE $where" ); // phpcs:ignore WordPress.DB
		$items = array();
		foreach ( $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} p WHERE $where ORDER BY p.post_modified_gmt DESC, p.ID DESC " . $wpdb->prepare( 'LIMIT %d OFFSET %d', $per, $from ) ) as $id ) { // phpcs:ignore WordPress.DB
			$id    = (int) $id;
			$lines = self::order_lines( $id );
			if ( '' !== $search ) {
				$lines = array_values( array_filter( $lines, fn( $l ) => false !== mb_stripos( $l['text'], $search ) ) );
			}
			$last    = $lines ? end( $lines ) : null;
			$items[] = array(
				'url'   => self::url( array( 'view' => 'talk', 'type' => 'order', 'id' => $id ) ),
				'title' => esc_html( (string) get_post_meta( $id, '_o_title', true ) ) . ' · ' . self::person( Quest_Orders::buyer( $id ) ) . ' · ' . self::person( Quest_Orders::seller( $id ) ),
				'n'     => count( $lines ),
				'last'  => $last ? ( $last['by'] ? Quest_Quests::name( $last['by'] ) . ': ' : '' ) . $last['text'] : '',
				'at'    => $last ? $last['at'] : (string) get_post_field( 'post_modified_gmt', $id ),
			);
		}
		return array( 'items' => $items, 'total' => $total );
	}

	/** @return array{id:int, by:int, at:string, text:string, tag:string, files:int[]} */
	private static function line( int $by, string $at, string $text, string $tag = '', array $files = array(), int $id = 0 ): array {
		return array( 'id' => $id, 'by' => $by, 'at' => $at, 'text' => $text, 'tag' => $tag, 'files' => array_values( array_filter( array_map( 'intval', $files ) ) ) );
	}

	/** One page of a private chat, oldest first. Page 0 = the page holding message $at, or the last one. */
	public static function chat_lines( int $a, int $b, int $page, int $at = 0 ): array {
		global $wpdb;
		$t     = Quest_Messages::table();
		$where = $wpdb->prepare( '((sender = %d AND recipient = %d) OR (sender = %d AND recipient = %d))', $a, $b, $b, $a );
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $where" ); // phpcs:ignore WordPress.DB
		$pages = max( 1, (int) ceil( $total / self::LINES ) );
		if ( ! $page ) {
			$page = $at ? (int) ceil( (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $where AND " . $wpdb->prepare( 'id <= %d', $at ) ) / self::LINES ) : $pages; // phpcs:ignore WordPress.DB
		}
		$page = min( max( 1, $page ), $pages );
		$rows = $wpdb->get_results( "SELECT * FROM $t WHERE $where ORDER BY id ASC " . $wpdb->prepare( 'LIMIT %d OFFSET %d', self::LINES, ( $page - 1 ) * self::LINES ) ) ?: array(); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( $rows as $r ) {
			$gone  = '' === (string) $r->body;
			$out[] = self::line( (int) $r->sender, (string) $r->created_at, $gone ? self::taken_down( (int) $r->id ) : (string) $r->body, $gone ? __( 'Taken down', 'quest-core' ) : '', array(), (int) $r->id );
		}
		return array( 'lines' => $out, 'total' => $total, 'pages' => $pages, 'page' => $page );
	}

	/** What a message said before it was taken down: the copy saved with the report. */
	private static function taken_down( int $message ): string {
		global $wpdb;
		$copy = json_decode( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT copy FROM ' . Quest_Reports::table() . " WHERE kind = 'message' AND object_id = %d ORDER BY id DESC LIMIT 1", $message ) ), true ); // phpcs:ignore WordPress.DB
		return (string) ( $copy['text'] ?? '' );
	}

	/** @return array<string, string> what a quest's record can show */
	public static function quest_parts(): array {
		return array(
			'talk'  => __( 'Conversation', 'quest-core' ),
			'log'   => __( 'History log', 'quest-core' ),
			'money' => __( 'Money, coins and XP', 'quest-core' ),
			'all'   => __( 'Everything together', 'quest-core' ),
		);
	}

	/** One part of a quest's record, oldest first. */
	public static function quest_lines( int $id, string $part = 'all' ): array {
		$out = array();
		if ( 'log' !== $part && 'money' !== $part ) {
			$out = self::quest_talk( $id );
		}
		if ( 'log' === $part || 'all' === $part ) {
			$out = array_merge( $out, self::quest_log( $id ) );
		}
		if ( 'money' === $part || 'all' === $part ) {
			$out = array_merge( $out, self::quest_money( $id ) );
		}
		return self::in_order( $out );
	}

	/** Messages, and what people wrote with offers and snipes. */
	private static function quest_talk( int $id ): array {
		$out     = array();
		$company = Quest_Quests::company( $id );
		$msgs    = 'trash' === get_post_status( $id ) // WordPress parks a deleted quest's messages with it.
			? get_comments( array( 'post_id' => $id, 'type' => Quest_Quests::MSG_TYPE, 'status' => 'post-trashed', 'order' => 'ASC', 'orderby' => 'comment_ID' ) )
			: Quest_Quests::messages( $id );
		foreach ( $msgs as $m ) {
			$out[] = self::line(
				(int) $m->user_id,
				(string) $m->comment_date_gmt,
				(string) $m->comment_content,
				get_comment_meta( $m->comment_ID, '_q_delivery', true ) ? __( 'Final delivery', 'quest-core' ) : '',
				array( get_comment_meta( $m->comment_ID, '_q_file', true ) ),
				(int) $m->comment_ID
			);
		}
		$terms = fn( array $o ): string => trim( Quest_Finances::money( (int) $o['pay'] ) . ( ! empty( $o['due'] ) ? ' · ' . $o['due'] : '' ) . "\n" . ( $o['note'] ?? '' ) );
		foreach ( Quest_Quests::roles( $id ) as $role ) {
			foreach ( Quest_Trades::offers( $role ) as $o ) {
				/* translators: %s: role in the quest */
				$out[] = self::line( 'company' === $o['by'] ? $company : (int) $role['creator'], (string) $o['at'], $terms( $o ), sprintf( __( 'Offer for %s', 'quest-core' ), $role['title'] ) );
			}
		}
		foreach ( Quest_Trades::pitches( $id ) as $p ) {
			/* translators: %s: waiting, accepted, declined… */
			$out[] = self::line( (int) $p['creator'], (string) $p['at'], $terms( $p ), sprintf( __( 'Snipe (%s)', 'quest-core' ), Quest_Trades::snipe_states()[ $p['status'] ] ?? $p['status'] ) );
		}
		return $out;
	}

	/** Everything that happened: the team's timeline, the admins' extra log, reviews and review disputes. */
	private static function quest_log( int $id ): array {
		global $wpdb;
		$out = array();
		$log = array_merge( Quest_Quests::log( $id ), Quest_Quests::staff_log( $id ) );
		foreach ( $log as $l ) {
			$out[] = self::line( (int) ( $l['by'] ?? 0 ), (string) $l['at'], (string) $l['text'], __( 'Event', 'quest-core' ) );
		}
		$d = get_post_meta( $id, '_q_dispute', true );
		if ( is_array( $d ) && ! empty( $d['reason'] ) && ! array_filter( Quest_Quests::staff_log( $id ), fn( $l ) => str_contains( $l['text'], $d['reason'] ) ) ) {
			$out[] = self::line( (int) $d['by'], (string) $d['at'], (string) $d['reason'], __( 'Reason for the dispute', 'quest-core' ) ); // Disputes from before the admins' log.
		}
		foreach ( array( 'coop_creator' => Quest_Coop_Reviews::of_creators( $id ), 'coop_company' => Quest_Coop_Reviews::of_company( $id ) ) as $kind => $list ) {
			foreach ( array_keys( $list ) as $party ) {
				$r = Quest_Disputes::review( $kind, $id, (int) $party );
				if ( $r ) {
					$out[] = self::line( $r['writer'], $r['at'], self::scores( $r['scores'] ) . "\n" . $r['text'], sprintf( /* translators: %s: member */ __( 'Review of %s', 'quest-core' ), Quest_Quests::name( $r['subject'] ) ) );
				}
			}
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Quest_Disputes::table() . " WHERE object_id = %d AND kind IN ('coop_creator','coop_company')", $id ) ) ?: array(); // phpcs:ignore WordPress.DB
		foreach ( $rows as $r ) {
			/* translators: %s: member */
			$out[] = self::line( (int) $r->subject, (string) $r->created_at, (string) $r->reason, sprintf( __( 'Disputed the review by %s', 'quest-core' ), Quest_Quests::name( (int) $r->writer ) ) );
			if ( $r->decided_at ) {
				$out[] = self::line( (int) $r->decided_by, (string) $r->decided_at, self::label( $r->status ) . "\n" . $r->note, __( 'Decision on the disputed review', 'quest-core' ) );
			}
		}
		return $out;
	}

	/** Payments, refunds, coins and XP that came from the quest. */
	private static function quest_money( int $id ): array {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Quest_Finances::table() . " WHERE object_type = 'quest' AND object_id = %d", $id ) ) ?: array() as $r ) { // phpcs:ignore WordPress.DB
			$sum   = array_filter( array( (int) $r->amount ? Quest_Finances::money( (int) $r->amount, true ) : '', (int) $r->coins ? Quest_Finances::coins( (int) $r->coins, true ) : '', 'completed' === $r->status ? '' : ( Quest_Finances::statuses()[ $r->status ] ?? $r->status ) ) );
			$out[] = self::line( (int) $r->user_id, (string) $r->created_at, implode( ' · ', $sum ) . "\n" . Quest_I18n::replay( (string) $r->description ), Quest_Finances::types()[ $r->type ]['label'] ?? $r->type );
		}
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Quest_XP::table() . " WHERE source = 'coop' AND object_id = %d", $id ) ) ?: array() as $r ) { // phpcs:ignore WordPress.DB
			$out[] = self::line( (int) $r->user_id, (string) $r->created_at, '+' . number_format_i18n( (int) $r->xp ) . ' XP' . ( $r->revoked ? ' (' . __( 'taken back', 'quest-core' ) . ')' : '' ), 'XP' );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Quests                                                              */
	/* ------------------------------------------------------------------ */

	/** Which quest states count as current, and which as past. */
	const PAST = array( 'completed', 'cancelled' );

	public static function quest_url( int $id, string $part = '' ): string {
		return self::url( array_filter( array( 'view' => 'talk', 'type' => 'quest', 'id' => $id, 'part' => $part ) ) );
	}

	/**
	 * Every Co-op quest, the latest activity first.
	 *
	 * @param string $when   current | past | deleted | a state | '' for all
	 * @param string $search a title, a quest number, or someone on the quest (name or email)
	 * @return array{ids:int[], total:int}
	 */
	public static function quests( string $when, string $search, int $page ): array {
		global $wpdb;
		$state = "COALESCE( ( SELECT MAX(s.meta_value) FROM {$wpdb->postmeta} s WHERE s.post_id = p.ID AND s.meta_key = '_q_state' ), 'draft' )";
		$past  = "'" . implode( "','", self::PAST ) . "'";
		$where = $wpdb->prepare( 'p.post_type = %s', Quest_Quests::POST_TYPE );
		if ( 'deleted' === $when ) {
			$where .= " AND p.post_status = 'trash'";
		} elseif ( 'current' === $when ) {
			$where .= " AND p.post_status = 'publish' AND $state NOT IN ($past)";
		} elseif ( 'past' === $when ) {
			$where .= " AND p.post_status = 'publish' AND $state IN ($past)";
		} elseif ( isset( Quest_Quests::states()[ $when ] ) ) {
			$where .= " AND p.post_status = 'publish' AND " . $wpdb->prepare( "$state = %s", $when ); // phpcs:ignore WordPress.DB.PreparedSQL
		} else {
			$where .= " AND p.post_status IN ('publish','trash')";
		}
		if ( '' !== $search ) {
			$people = implode( ',', array_merge( array( 0 ), self::find( $search ) ) );
			$where .= $wpdb->prepare( ' AND ( p.post_title LIKE %s OR p.ID = %d', '%' . $wpdb->esc_like( $search ) . '%', absint( ltrim( $search, '#' ) ) )
				. " OR p.post_author IN ($people) OR EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_q_member' AND m.meta_value IN ('" . str_replace( ',', "','", $people ) . "') ) )";
		}
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE $where" ); // phpcs:ignore WordPress.DB
		$ids   = $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} p WHERE $where ORDER BY p.post_modified_gmt DESC, p.ID DESC " . $wpdb->prepare( 'LIMIT %d OFFSET %d', self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE ) ); // phpcs:ignore WordPress.DB
		return array( 'ids' => array_map( 'intval', $ids ), 'total' => $total );
	}

	/** The state in words; deleted quests say so. */
	public static function quest_state( int $id ): string {
		$s = Quest_Quests::states()[ Quest_Quests::state( $id ) ];
		return 'trash' === get_post_status( $id ) ? sprintf( /* translators: %s: state before it was deleted */ __( 'Deleted (was: %s)', 'quest-core' ), $s ) : $s;
	}

	/** What the buyer sent, then every message, delivery and event of an order. */
	public static function order_lines( int $id ): array {
		$tags = array( 'delivery' => __( 'Delivery', 'quest-core' ), 'revision' => __( 'Revision asked', 'quest-core' ), 'problem' => __( 'Problem reported', 'quest-core' ) );
		$out  = array();
		$log  = Quest_Orders::log( $id );
		$brief = trim( (string) get_post_meta( $id, '_o_brief', true ) );
		if ( '' !== $brief ) {
			$out[] = self::line( Quest_Orders::buyer( $id ), (string) get_post_field( 'post_date_gmt', $id ), $brief, __( 'Order details', 'quest-core' ) );
		}
		foreach ( $log as $l ) {
			$out[] = self::line( 'system' === $l['kind'] ? 0 : (int) $l['by'], (string) $l['at'], (string) $l['text'], $tags[ $l['kind'] ] ?? '', (array) ( $l['files'] ?? array() ) );
		}
		$r = Quest_Disputes::review( 'order', $id, 0 );
		if ( $r ) {
			$out[] = self::line( $r['writer'], $r['at'], self::scores( $r['scores'] ) . "\n" . $r['text'], __( 'Review', 'quest-core' ) );
		}
		return self::in_order( $out );
	}

	private static function in_order( array $lines ): array {
		usort( $lines, fn( $a, $b ) => strcmp( $a['at'], $b['at'] ) ?: $a['id'] <=> $b['id'] );
		return $lines;
	}

	private static function scores( array $scores ): string {
		return implode( ', ', array_map( fn( $k, $v ) => self::label( (string) $k ) . ' ' . $v . '/20', array_keys( $scores ), $scores ) );
	}

	/* ------------------------------------------------------------------ */
	/* One member                                                          */
	/* ------------------------------------------------------------------ */

	public static function tabs(): array {
		return array(
			''        => __( 'Overview', 'quest-core' ),
			'talks'   => __( 'Messages', 'quest-core' ),
			'money'   => __( 'Money and coins', 'quest-core' ),
			'work'    => __( 'Quests, orders and posts', 'quest-core' ),
			'history' => __( 'History', 'quest-core' ),
			'copilot' => __( 'Co-pilot chat', 'quest-core' ),
			'data'    => __( 'All saved data', 'quest-core' ),
		);
	}

	/** @return WP_Post[] every quest the member posted, joined, was invited to or pitched, whatever its state */
	public static function quests_of( int $id ): array {
		$args  = array( 'post_type' => Quest_Quests::POST_TYPE, 'post_status' => array( 'publish', 'trash' ), 'posts_per_page' => -1, 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => true );
		$posts = array_merge(
			get_posts( $args + array( 'author' => $id ) ),
			get_posts( $args + array( 'meta_query' => array( array( 'key' => '_q_member', 'value' => $id, 'type' => 'NUMERIC' ) ) ) ) // phpcs:ignore WordPress.DB.SlowDBQuery
		);
		return array_values( array_column( $posts, null, 'ID' ) );
	}

	/** @return WP_Post[] every order the member bought or sold */
	public static function orders_of( int $id ): array {
		$args  = array( 'post_type' => Quest_Orders::POST_TYPE, 'post_status' => 'private', 'posts_per_page' => -1, 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => true );
		$posts = array_merge(
			get_posts( $args + array( 'author' => $id ) ),
			get_posts( $args + array( 'meta_key' => '_o_seller', 'meta_value' => $id ) ) // phpcs:ignore WordPress.DB.SlowDBQuery
		);
		return array_values( array_column( $posts, null, 'ID' ) );
	}

	/** @return WP_Post[] posts, Solo quests or services, taken-down ones included */
	public static function posts_of( int $id, string $type ): array {
		return get_posts( array( 'post_type' => $type, 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'trash' ), 'author' => $id, 'posts_per_page' => 200, 'no_found_rows' => true ) );
	}

	/** Comments the member wrote, without quest messages (those are in Messages). */
	public static function comments_of( int $id ): array {
		return get_comments( array( 'user_id' => $id, 'status' => 'any', 'number' => 200 ) );
	}

	/** Rows of one of Quest's own tables about a member, newest first. Table and columns come from code only. */
	public static function table_rows( string $table, array $columns, int $id, int $limit = 200 ): array {
		global $wpdb;
		$where = implode( ' OR ', array_map( fn( $c ) => "$c = " . $id, $columns ) );
		return $wpdb->get_results( "SELECT * FROM $table WHERE $where ORDER BY id DESC LIMIT $limit" ) ?: array(); // phpcs:ignore WordPress.DB
	}

	/** Everything the co-pilot chat keeps (30 days), oldest first. */
	public static function copilot_lines( int $id ): array {
		$rows = array_reverse( self::table_rows( Quest_Copilot::table(), array( 'user_id' ), $id, 500 ) );
		return array_map( fn( $r ) => self::line( 'user' === $r->role ? $id : 0, (string) $r->created_at, (string) $r->body, 'user' === $r->role ? '' : __( 'Co-pilot', 'quest-core' ) ), $rows );
	}

	/** Every saved Quest setting and counter of the account, except SECRET. @return array<string, mixed> */
	public static function saved_data( int $id ): array {
		$out = array();
		foreach ( get_user_meta( $id ) as $key => $values ) {
			$key = (string) $key;
			if ( ( 0 === strpos( $key, 'quest_' ) || in_array( $key, array( 'first_name', 'last_name', 'description', 'locale' ), true ) ) && ! in_array( $key, self::SECRET, true ) ) {
				$out[ $key ] = maybe_unserialize( $values[0] );
			}
		}
		ksort( $out );
		return $out;
	}

	/** The names label() makes most often, listed so they reach the translation files. */
	public static function record_words(): array {
		return array(
			__( 'Accent', 'quest-core' ),
			__( 'Audience', 'quest-core' ),
			__( 'Audience note', 'quest-core' ),
			__( 'Audience proofs', 'quest-core' ),
			__( 'Audience sent', 'quest-core' ),
			__( 'Audience status', 'quest-core' ),
			__( 'Audience verified', 'quest-core' ),
			__( 'Avatar', 'quest-core' ),
			__( 'Banner', 'quest-core' ),
			__( 'Banner video', 'quest-core' ),
			__( 'City', 'quest-core' ),
			__( 'Coin streak', 'quest-core' ),
			__( 'Coins frozen', 'quest-core' ),
			__( 'Company doc', 'quest-core' ),
			__( 'Company founded', 'quest-core' ),
			__( 'Company hires', 'quest-core' ),
			__( 'Company industry', 'quest-core' ),
			__( 'Company name', 'quest-core' ),
			__( 'Company note', 'quest-core' ),
			__( 'Company reg', 'quest-core' ),
			__( 'Company sent', 'quest-core' ),
			__( 'Company size', 'quest-core' ),
			__( 'Company status', 'quest-core' ),
			__( 'Company verified', 'quest-core' ),
			__( 'Company website', 'quest-core' ),
			__( 'Contact email', 'quest-core' ),
			__( 'Contact phone', 'quest-core' ),
			__( 'Country', 'quest-core' ),
			__( 'Cv pdf', 'quest-core' ),
			__( 'Description', 'quest-core' ),
			__( 'Diplomas', 'quest-core' ),
			__( 'First name', 'quest-core' ),
			__( 'Following', 'quest-core' ),
			__( 'Has social', 'quest-core' ),
			__( 'Headline', 'quest-core' ),
			__( 'Hobbies', 'quest-core' ),
			__( 'Languages', 'quest-core' ),
			__( 'Last name', 'quest-core' ),
			__( 'Layout', 'quest-core' ),
			__( 'Links', 'quest-core' ),
			__( 'Locale', 'quest-core' ),
			__( 'Notify off', 'quest-core' ),
			__( 'Occupation', 'quest-core' ),
			__( 'Onboarded', 'quest-core' ),
			__( 'Portfolio site', 'quest-core' ),
			__( 'Rank points', 'quest-core' ),
			__( 'Saved posts', 'quest-core' ),
			__( 'Showcase badges', 'quest-core' ),
			__( 'Showcase title', 'quest-core' ),
			__( 'Socials', 'quest-core' ),
			__( 'Specialties', 'quest-core' ),
			__( 'Stats', 'quest-core' ),
			__( 'Suspended', 'quest-core' ),
			__( 'Tutorial seen', 'quest-core' ),
			__( 'Warnings', 'quest-core' ),
			__( 'Xp', 'quest-core' ),
			__( 'Years experience', 'quest-core' ),
			__( 'Quality', 'quest-core' ),
			__( 'Communication', 'quest-core' ),
			__( 'Speed', 'quest-core' ),
			__( 'Creativity', 'quest-core' ),
			__( 'Adaptability', 'quest-core' ),
			__( 'Professionalism', 'quest-core' ),
			__( 'Clear brief', 'quest-core' ),
			__( 'Fair feedback', 'quest-core' ),
			__( 'Deadlines', 'quest-core' ),
			__( 'Open', 'quest-core' ),
			__( 'Upheld', 'quest-core' ),
			__( 'Rejected', 'quest-core' ),
			__( 'Declined', 'quest-core' ),
			__( 'Accepted', 'quest-core' ),
			__( 'Kept', 'quest-core' ),
			__( 'Hidden', 'quest-core' ),
			__( 'Removed', 'quest-core' ),
			__( 'Gone', 'quest-core' ),
			__( 'Scheduled', 'quest-core' ),
			__( 'Running', 'quest-core' ),
			__( 'Ended', 'quest-core' ),
			__( 'Cancelled', 'quest-core' ),
			__( 'Available', 'quest-core' ),
			__( 'Busy', 'quest-core' ),
			__( 'Booked', 'quest-core' ),
			__( 'Off', 'quest-core' ),
		);
	}

	/** quest_company_name → Company name */
	public static function label( string $key ): string {
		$words = ucfirst( str_replace( '_', ' ', (string) preg_replace( '/^quest_/', '', $key ) ) );
		return translate( $words, 'quest-core' ); // phpcs:ignore WordPress.WP.I18n -- the common ones are in record_words().
	}

	/** A saved value in readable, safe HTML. */
	public static function value( string $key, $v, int $member ): string {
		if ( 'quest_company_doc' === $key ) {
			return Quest_Companies::doc( $member )
				? '<a href="' . esc_url( Quest_Companies::doc_url( $member ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the document', 'quest-core' ) . '</a>'
				: '—';
		}
		if ( in_array( $key, self::FILES, true ) ) {
			return implode( '<br>', array_map( array( __CLASS__, 'file' ), array_filter( array_map( 'intval', (array) $v ) ) ) ) ?: '—';
		}
		if ( in_array( $key, self::PEOPLE, true ) ) {
			return implode( ', ', array_map( array( __CLASS__, 'person' ), array_filter( array_map( 'intval', (array) $v ) ) ) ) ?: '—';
		}
		if ( in_array( $key, self::TERMS, true ) ) {
			return implode( ', ', array_map( function ( $id ): string {
				$term = get_term( (int) $id );
				return esc_html( $term instanceof WP_Term ? $term->name : (string) $id );
			}, array_filter( (array) $v ) ) ) ?: '—';
		}
		if ( is_object( $v ) ) {
			$v = (array) $v;
		}
		if ( is_array( $v ) ) {
			if ( ! $v ) {
				return '—';
			}
			$out = '';
			foreach ( $v as $k => $item ) {
				$out .= '<li>' . ( is_int( $k ) ? '' : '<strong>' . esc_html( self::label( (string) $k ) ) . ':</strong> ' ) . self::value( '', $item, $member ) . '</li>';
			}
			return '<ul style="margin:0 0 0 1.2em;list-style:disc;">' . $out . '</ul>';
		}
		if ( is_bool( $v ) ) {
			return $v ? esc_html__( 'Yes', 'quest-core' ) : esc_html__( 'No', 'quest-core' );
		}
		return null === $v || '' === (string) $v ? '—' : nl2br( esc_html( (string) $v ) );
	}

	/** A link to an uploaded file. */
	public static function file( int $id ): string {
		$url = wp_get_attachment_url( $id );
		return $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( wp_basename( (string) get_attached_file( $id ) ) ) . '</a>' : esc_html__( 'Deleted file', 'quest-core' );
	}

	/* ------------------------------------------------------------------ */
	/* The page                                                            */
	/* ------------------------------------------------------------------ */

	public static function admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only.
		$view   = sanitize_key( wp_unslash( $_GET['view'] ?? '' ) );
		$type   = sanitize_key( wp_unslash( $_GET['type'] ?? '' ) );
		$when_q = sanitize_key( wp_unslash( $_GET['when'] ?? '' ) );
		$part   = sanitize_key( wp_unslash( $_GET['part'] ?? '' ) );
		$tab    = sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) );
		$search = trim( sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ) );
		$page   = absint( $_GET['paged'] ?? 0 );
		$member = absint( $_GET['member'] ?? 0 );
		$id     = absint( $_GET['id'] ?? 0 );
		$a      = absint( $_GET['a'] ?? 0 );
		$b      = absint( $_GET['b'] ?? 0 );
		$at     = absint( $_GET['at'] ?? 0 );
		// phpcs:enable
		$user = $member ? get_userdata( $member ) : false;
		$tab  = isset( self::tabs()[ $tab ] ) ? $tab : '';
		$part = isset( self::quest_parts()[ $part ] ) ? $part : 'talk';
		if ( 'talk' === $view || 'talks' === $view ) {
			$type = isset( self::talk_types()[ $type ] ) ? $type : 'chat';
		}
		$who    = absint( $_GET['who'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		include QUEST_CORE_DIR . 'templates/admin-members.php';
	}
}
