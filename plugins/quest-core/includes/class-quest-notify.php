<?php
/**
 * Notifications: the bell on the side rail, its panel, and the /notifications/ page.
 *
 * Each alert is a row in {prefix}quest_notifications: who gets it (user_id), who did it (actor),
 * a kind (see kinds()), the object it is about (a quest, order or post id) and a little data
 * (role title, amount…). The sentence is written when the alert is SHOWN, so it is translated
 * into the reader's language and always shows the current quest title.
 *
 * Members switch whole groups off in Edit profile > Notifications (user meta quest_notify_off).
 * New chat messages are not alerts: they keep their own badge on Messages.
 * Alerts still unread after a few minutes also go out by email: see Quest_Mail.
 */

defined( 'ABSPATH' ) || exit;

class Quest_Notify {

	const DB_VERSION = '2'; // 2: mail, mail_at (Quest_Mail's queue)
	const QUERY_VAR  = 'quest_notifications';
	const META_OFF   = 'quest_notify_off';
	const PER_PAGE   = 30;
	const PANEL      = 15;
	const KEEP_DAYS  = 120;

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'quest_notifications';
	}

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( self::QUERY_VAR ) ) );
		add_action( 'template_redirect', array( __CLASS__, 'page' ), 4 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_form' ), 6 );
		add_action( 'wp_ajax_quest_notif_list', array( __CLASS__, 'ajax_list' ) );
		add_action( 'wp_ajax_quest_notif_read', array( __CLASS__, 'ajax_read' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render' ), 6 );
		add_action( 'quest_daily', array( __CLASS__, 'cleanup' ) );
	}

	public static function install(): void {
		global $wpdb;
		if ( get_option( 'quest_notify_db' ) === self::DB_VERSION && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', self::table() ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			actor bigint(20) unsigned NOT NULL DEFAULT 0,
			kind varchar(40) NOT NULL,
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			data text NULL,
			created_at datetime NOT NULL,
			read_at datetime NULL DEFAULT NULL,
			mail tinyint(3) unsigned NOT NULL DEFAULT 0,
			mail_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY inbox (user_id,read_at),
			KEY latest (user_id,id),
			KEY mail (mail,mail_at)
		) $charset;" );
		update_option( 'quest_notify_db', self::DB_VERSION );
	}

	public static function rewrite(): void {
		add_rewrite_rule( '^notifications/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
	}

	public static function url( array $args = array() ): string {
		return add_query_arg( $args, home_url( '/notifications/' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Kinds and groups                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Groups a member can switch off. 'account' (verification results) is always on.
	 *
	 * @param string $role leave out the groups that role never gets; '' = all groups
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function groups( string $role = '' ): array {
		$creators = array(
			'new_quests' => array( __( 'New quests to snipe', 'quest-core' ), __( 'A new quest on the board has an open role that fits your specialties. By email, at most once a day.', 'quest-core' ) ),
			'replies'    => array( __( 'Replies to your pitches and snipes', 'quest-core' ), __( 'A company accepts, counters or declines the project you pitched or the role you sniped.', 'quest-core' ) ),
		);
		return ( in_array( $role, array( '', 'creator' ), true ) ? $creators : array() ) + array(
			'deals'   => array( __( 'Deals', 'quest-core' ), __( 'Invites, offers and counter-offers, new snipes and pitches for companies, and sheet changes waiting for you.', 'quest-core' ) ),
			'quests'  => array( __( 'Quest progress', 'quest-core' ), __( 'Funding, start of work, files, messages on the quest page, deliveries, changes asked, completion, cancellations and disputes.', 'quest-core' ) ),
			'orders'  => array( __( 'Showcase orders', 'quest-core' ), __( 'New orders, messages, deliveries, revisions, problems, completed and cancelled orders.', 'quest-core' ) ),
			'reviews' => array( __( 'Reviews', 'quest-core' ), __( 'Reviews and scores you receive.', 'quest-core' ) ),
			'social'  => array( __( 'Followers and posts', 'quest-core' ), __( 'New followers, and comments, likes and shares on your posts.', 'quest-core' ) ),
		);
	}

	/** kind => group. Kinds with the same unread actor + object are merged (see DEDUPE). */
	public static function kinds(): array {
		return array(
			'trade_invite'      => 'deals',
			'trade_counter'     => 'deals',
			'trade_accept'      => 'deals',
			'trade_decline'     => 'deals',
			'trade_withdraw'    => 'deals',
			'trade_expired'     => 'deals',
			'snipe_new'         => 'deals',
			'snipe_accept'      => 'replies',
			'snipe_counter'     => 'replies',
			'snipe_decline'     => 'replies',
			'snipe_taken'       => 'replies',
			'pitch_new'         => 'deals',
			'pitch_accept'      => 'replies',
			'pitch_counter'     => 'replies',
			'pitch_decline'     => 'replies',
			'pitch_withdraw'    => 'deals',
			'pitch_expired'     => 'deals',
			'change_proposed'   => 'deals',
			'change_declined'   => 'deals',
			'change_applied'    => 'deals',
			'change_withdrawn'  => 'deals',
			'role_removed'      => 'deals',
			'role_left'         => 'deals',
			'quest_new'         => 'new_quests',
			'quest_funded'      => 'quests',
			'quest_started'     => 'quests',
			'quest_files'       => 'quests',
			'quest_objective'   => 'quests',
			'quest_message'     => 'quests',
			'quest_submitted'   => 'quests',
			'quest_changes'     => 'quests',
			'quest_completed'   => 'quests',
			'quest_cancelled'   => 'quests',
			'quest_disputed'    => 'quests',
			'quest_resolved'    => 'quests',
			'order_paid'        => 'orders',
			'order_message'     => 'orders',
			'order_delivered'   => 'orders',
			'order_revision'    => 'orders',
			'order_completed'   => 'orders',
			'order_cancelled'   => 'orders',
			'order_problem'     => 'orders',
			'order_solved'      => 'orders',
			'order_decided_work'   => 'account',
			'order_decided_paid'   => 'account',
			'order_decided_refund' => 'account',
			'review_waiting'    => 'reviews',
			'review_coop'       => 'reviews',
			'review_company'    => 'reviews',
			'review_solo'       => 'reviews',
			'review_order'      => 'reviews',
			'review_taken_back' => 'reviews',
			'dispute_opened'    => 'reviews',
			'dispute_kept'      => 'account',
			'dispute_hidden'    => 'account',
			'dispute_removed'   => 'account',
			'disputed_kept'     => 'account',
			'disputed_hidden'   => 'account',
			'disputed_removed'  => 'account',
			'follow'            => 'social',
			'comment'           => 'social',
			'like'              => 'social',
			'share'             => 'social',
			'company_verified'  => 'account',
			'company_rejected'  => 'account',
			'audience_verified' => 'account',
			'audience_rejected' => 'account',
			'social_ended'      => 'account',
			'lb_first'          => 'account',
			'lb_lost'           => 'account',
			'mod_warning'       => 'account',
			'mod_removed'       => 'account',
			'mod_restored'      => 'account',
			'mod_lifted'        => 'account',
			'mod_appeal'        => 'account',
			'report_acted'      => 'account',
			'report_dismissed'  => 'account',
		);
	}

	/** Kinds that update one unread alert instead of piling up (a chatty quest page, many likes). */
	const DEDUPE = array( 'quest_message', 'order_message', 'like', 'share', 'comment', 'quest_files' );

	public static function off_groups( int $user_id ): array {
		$off = get_user_meta( $user_id, self::META_OFF, true );
		return is_array( $off ) ? array_values( array_intersect( $off, array_keys( self::groups() ) ) ) : array();
	}

	public static function wants( int $user_id, string $kind ): bool {
		$group = self::kinds()[ $kind ] ?? '';
		return '' !== $group && ! in_array( $group, self::off_groups( $user_id ), true );
	}

	/* ------------------------------------------------------------------ */
	/* Sending                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Alert one member. Skips the actor themself, unknown kinds, members without a Quest
	 * account and groups the member switched off.
	 */
	public static function send( int $user_id, string $kind, int $object_id = 0, int $actor = 0, array $data = array() ): void {
		/** Fires for every alert, even one the member switched off (coins and missions listen). */
		do_action( 'quest_event', $user_id, $kind, $object_id, $actor, $data );
		if ( ! $user_id || $user_id === $actor || ! isset( self::kinds()[ $kind ] ) || '' === Quest_Accounts::role_of( $user_id ) || ! self::wants( $user_id, $kind ) ) {
			return;
		}
		global $wpdb;
		$now = current_time( 'mysql', true );
		$old = null;
		if ( in_array( $kind, self::DEDUPE, true ) ) {
			$old = $wpdb->get_row( $wpdb->prepare( 'SELECT id, mail, mail_at FROM ' . self::table() . ' WHERE user_id = %d AND kind = %s AND object_id = %d AND actor = %d AND read_at IS NULL ORDER BY id DESC LIMIT 1', $user_id, $kind, $object_id, $actor ), ARRAY_A ); // phpcs:ignore WordPress.DB
			if ( $old ) {
				$wpdb->delete( self::table(), array( 'id' => (int) $old['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- re-added below so it moves to the top
			}
		}
		$wpdb->insert( self::table(), array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'user_id'    => $user_id,
			'actor'      => $actor,
			'kind'       => $kind,
			'object_id'  => $object_id,
			'data'       => $data ? wp_json_encode( $data ) : null,
			'created_at' => $now,
		) + Quest_Mail::stamp( $user_id, $kind, $old ) );
		do_action( 'quest_notified', (int) $wpdb->insert_id, $user_id, $kind, $object_id, $actor, $data );
	}

	/** Alert several members (duplicates and the actor are skipped). */
	public static function send_many( array $user_ids, string $kind, int $object_id = 0, int $actor = 0, array $data = array() ): void {
		foreach ( array_unique( array_map( 'intval', $user_ids ) ) as $uid ) {
			self::send( $uid, $kind, $object_id, $actor, $data );
		}
	}

	/** Company + every creator on the quest (invited or accepted). */
	public static function quest_people( int $quest_id ): array {
		$out = array( Quest_Quests::company( $quest_id ) );
		foreach ( Quest_Quests::roles( $quest_id ) as $role ) {
			if ( $role['creator'] && 'open' !== $role['status'] ) {
				$out[] = (int) $role['creator'];
			}
		}
		return array_values( array_unique( array_filter( $out ) ) );
	}

	/** Alert everyone on a quest but the actor. */
	public static function quest( int $quest_id, string $kind, int $actor = 0, array $data = array() ): void {
		self::send_many( self::quest_people( $quest_id ), $kind, $quest_id, $actor, $data );
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	public static function unread( int $user_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE user_id = %d AND read_at IS NULL', $user_id ) ); // phpcs:ignore WordPress.DB
	}

	/** @return array{items: array, total: int} newest first */
	public static function latest( int $user_id, int $limit, int $offset = 0, bool $unread_only = false ): array {
		global $wpdb;
		$where = $wpdb->prepare( 'user_id = %d', $user_id ) . ( $unread_only ? ' AND read_at IS NULL' : '' );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE $where ORDER BY id DESC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$total = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE $where" ); // phpcs:ignore WordPress.DB
		return array( 'items' => array_values( array_filter( array_map( array( __CLASS__, 'shape' ), (array) $rows ) ) ), 'total' => $total );
	}

	public static function mark_read( int $user_id, int $id = 0 ): void {
		global $wpdb;
		$now = current_time( 'mysql', true );
		if ( $id ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET read_at = %s WHERE id = %d AND user_id = %d AND read_at IS NULL', $now, $id, $user_id ) ); // phpcs:ignore WordPress.DB
			return;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET read_at = %s WHERE user_id = %d AND read_at IS NULL', $now, $user_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Daily: old read alerts go. */
	public static function cleanup(): void {
		global $wpdb;
		$cut = gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE read_at IS NOT NULL AND created_at < %s', $cut ) ); // phpcs:ignore WordPress.DB
	}

	/** A row ready to show: sentence, link, picture, time. Null when what it points to is gone. */
	public static function shape( array $r ): ?array {
		$kind  = (string) $r['kind'];
		$obj   = (int) $r['object_id'];
		$actor = (int) $r['actor'];
		$d     = json_decode( (string) $r['data'], true );
		$d     = is_array( $d ) ? $d : array();
		$text  = self::text( $kind, $obj, $actor, $d );
		if ( '' === $text ) {
			return null;
		}
		$who = $actor && get_userdata( $actor ) ? Quest_Messages::person( $actor ) : array( 'name' => 'Quest', 'avatar' => '', 'initial' => 'Q' );
		$at  = strtotime( $r['created_at'] . ' UTC' );
		return array(
			'id'      => (int) $r['id'],
			'kind'    => $kind,
			'group'   => self::kinds()[ $kind ] ?? '',
			'text'    => $text,
			'url'     => self::url( array( 'go' => (int) $r['id'] ) ),
			'unread'  => null === $r['read_at'],
			'avatar'  => $who['avatar'],
			'initial' => $who['initial'],
			/* translators: %s: time, like "5 mins" */
			'ago'     => sprintf( __( '%s ago', 'quest-core' ), human_time_diff( $at ) ),
			'date'    => wp_date( 'j M Y, H:i', $at ),
		);
	}

	/** Where an alert leads. */
	public static function target( string $kind, int $obj, int $actor ): string {
		$group = self::kinds()[ $kind ] ?? '';
		if ( str_starts_with( $kind, 'mod_' ) || str_starts_with( $kind, 'report_' ) ) {
			return self::url(); // The alert says it all.
		}
		if ( 'follow' === $kind ) {
			return Quest_Profiles::profile_url( $actor );
		}
		if ( in_array( $kind, array( 'company_verified', 'company_rejected' ), true ) ) {
			return Quest_Profiles::edit_url( 'company' );
		}
		if ( in_array( $kind, array( 'audience_verified', 'audience_rejected', 'social_ended' ), true ) ) {
			return Quest_Profiles::edit_url( 'audience' );
		}
		if ( in_array( $kind, array( 'lb_first', 'lb_lost' ), true ) && class_exists( 'Quest_Leaderboards' ) ) {
			return Quest_Leaderboards::url( Quest_Leaderboards::board_from_id( $obj ) );
		}
		if ( in_array( $kind, array( 'comment', 'like', 'share' ), true ) ) {
			$post = ( 'share' === $kind ? Quest_Shares::find( $actor, $obj ) : null ) ?? get_post( $obj ); // A share leads to the member's own post.
			return $post ? Quest_Feed::permalink( $post ) : home_url( '/' );
		}
		if ( 'review_taken_back' === $kind || str_starts_with( $kind, 'dispute' ) ) {
			$review = Quest_Solo::is_solo( $obj ) ? 'solo' : ( Quest_Orders::POST_TYPE === get_post_type( $obj ) ? 'order' : 'coop_creator' );
			return Quest_Disputes::object_url( $review, $obj );
		}
		if ( 'review_solo' === $kind ) {
			return Quest_Solo::url( $obj ) . '#reviews';
		}
		if ( 'orders' === $group || 'review_order' === $kind || str_starts_with( $kind, 'order_' ) ) {
			return Quest_Orders::url( $obj ) . ( 'order_message' === $kind ? '#q-order-log' : '' );
		}
		$anchors = array(
			'trade_invite'    => 'trades',
			'trade_counter'   => 'trades',
			'snipe_new'       => 'trades',
			'snipe_counter'   => 'trades',
			'pitch_new'       => 'trades',
			'pitch_counter'   => 'trades',
			'change_proposed' => 'changes',
			'quest_files'     => 'objectives',
			'quest_objective' => 'objectives',
			'quest_message'   => 'messages',
			'quest_submitted' => 'messages',
			'quest_changes'   => 'messages',
			'quest_completed' => 'reviews',
			'review_waiting'  => 'reviews',
			'review_coop'     => 'reviews',
			'review_company'  => 'reviews',
		);
		return Quest_Quests::url( $obj ) . ( isset( $anchors[ $kind ] ) ? '#' . $anchors[ $kind ] : '' );
	}

	/** The sentence for an alert, in the reader's language. '' hides it. */
	public static function text( string $kind, int $obj, int $actor, array $d ): string {
		$who   = $actor ? Quest_Quests::name( $actor ) : __( 'Quest', 'quest-core' );
		$title = '';
		if ( $obj && ! in_array( $kind, array( 'follow', 'company_verified', 'company_rejected', 'audience_verified', 'audience_rejected', 'lb_first', 'lb_lost' ), true ) ) {
			$post = get_post( $obj );
			if ( ! $post || 'trash' === $post->post_status ) {
				return ''; // The quest, order or post was deleted.
			}
			$title = Quest_Solo::is_solo( $post ) ? Quest_Solo::title( $obj ) : (string) $post->post_title;
		}
		$title = '' !== $title ? '“' . $title . '”' : __( 'your post', 'quest-core' );
		$role  = (string) ( $d['role'] ?? '' );
		$money = isset( $d['pay'] ) ? Quest_Finances::money( (int) $d['pay'] ) : '';
		$label = (string) ( $d['label'] ?? '' );
		$note  = (string) ( $d['note'] ?? '' );
		$what  = (string) ( $d['what'] ?? '' );
		switch ( $kind ) {
			/* translators: %s: reason */
			case 'mod_warning':       return sprintf( __( 'The Quest team gave you a warning: %s', 'quest-core' ), $note );
			case 'mod_lifted':        return __( 'Your suspension is over. Welcome back.', 'quest-core' );
			case 'mod_appeal':
				return '' !== $note
					/* translators: %s: what the Quest team wrote */
					? sprintf( __( 'The Quest team accepted your appeal and lifted your suspension: %s', 'quest-core' ), $note )
					: __( 'The Quest team accepted your appeal and lifted your suspension. Welcome back.', 'quest-core' );
			case 'mod_removed':
				return sprintf( match ( $what ) {
					/* translators: %s: reason */
					'comment' => __( 'The Quest team took down one of your comments: %s', 'quest-core' ),
					/* translators: %s: reason */
					'service' => __( 'The Quest team took down one of your services: %s', 'quest-core' ),
					/* translators: %s: reason */
					'message' => __( 'The Quest team took down one of your messages: %s', 'quest-core' ),
					/* translators: %s: reason */
					default   => __( 'The Quest team took down one of your posts: %s', 'quest-core' ),
				}, $note );
			case 'mod_restored':
				return match ( $what ) {
					'comment' => __( 'The Quest team put your comment back.', 'quest-core' ),
					'service' => __( 'The Quest team put your service back.', 'quest-core' ),
					'message' => __( 'The Quest team put your message back.', 'quest-core' ),
					default   => __( 'The Quest team put your post back.', 'quest-core' ),
				};
			case 'report_acted':      return __( 'Thanks for your report. The Quest team checked it and took action.', 'quest-core' );
			case 'report_dismissed':  return __( 'Thanks for your report. The Quest team checked it and found nothing against the rules.', 'quest-core' );
			/* translators: 1: company, 2: quest, 3: role, 4: pay */
			case 'trade_invite':      return sprintf( __( '%1$s invited you to %2$s as %3$s for %4$s.', 'quest-core' ), $who, $title, $role, $money );
			/* translators: 1: name, 2: role, 3: quest, 4: pay */
			case 'trade_counter':     return sprintf( __( '%1$s sent a counter-offer for %2$s on %3$s: %4$s. Your move.', 'quest-core' ), $who, $role, $title, $money );
			/* translators: 1: name, 2: role, 3: quest */
			case 'trade_accept':      return sprintf( __( '%1$s accepted the deal for %2$s on %3$s.', 'quest-core' ), $who, $role, $title );
			/* translators: 1: name, 2: role, 3: quest */
			case 'trade_decline':     return sprintf( __( '%1$s declined the role %2$s on %3$s. The role is open again.', 'quest-core' ), $who, $role, $title );
			/* translators: 1: company, 2: role, 3: quest */
			case 'trade_withdraw':    return sprintf( __( '%1$s withdrew the offer for %2$s on %3$s.', 'quest-core' ), $who, $role, $title );
			/* translators: 1: role, 2: quest */
			case 'trade_expired':     return sprintf( __( 'The offer for %1$s on %2$s expired after 7 days.', 'quest-core' ), $role, $title );
			/* translators: 1: creator, 2: role, 3: quest, 4: price */
			case 'snipe_new':         return sprintf( __( '%1$s sniped the role %2$s on %3$s for %4$s.', 'quest-core' ), $who, $role, $title, $money );
			/* translators: 1: company, 2: quest, 3: role */
			case 'snipe_accept':      return sprintf( __( '%1$s accepted your snipe: you are on %2$s as %3$s.', 'quest-core' ), $who, $title, $role );
			/* translators: 1: company, 2: quest, 3: pay */
			case 'snipe_counter':     return sprintf( __( '%1$s confirmed your snipe on %2$s with a counter-offer: %3$s. Your move.', 'quest-core' ), $who, $title, $money );
			/* translators: 1: company, 2: role, 3: quest */
			case 'snipe_decline':     return sprintf( __( '%1$s declined your snipe for %2$s on %3$s.', 'quest-core' ), $who, $role, $title );
			/* translators: 1: role, 2: quest */
			case 'snipe_taken':       return sprintf( __( 'The role %1$s on %2$s went to another creator.', 'quest-core' ), $role, $title );
			/* translators: 1: creator, 2: project */
			case 'pitch_new':         return sprintf( __( '%1$s pitched you a project: %2$s.', 'quest-core' ), $who, $title );
			/* translators: 1: company, 2: project */
			case 'pitch_accept':      return sprintf( __( '%1$s accepted your project pitch %2$s. You are on the team.', 'quest-core' ), $who, $title );
			/* translators: 1: company, 2: project, 3: pay */
			case 'pitch_counter':     return sprintf( __( '%1$s answered your project pitch %2$s with a counter-offer: %3$s. Your move.', 'quest-core' ), $who, $title, $money );
			/* translators: 1: company, 2: project */
			case 'pitch_decline':     return sprintf( __( '%1$s declined your project pitch %2$s.', 'quest-core' ), $who, $title );
			/* translators: 1: creator, 2: project */
			case 'pitch_withdraw':    return sprintf( __( '%1$s withdrew the project pitch %2$s.', 'quest-core' ), $who, $title );
			/* translators: %s: project */
			case 'pitch_expired':     return sprintf( __( 'The project pitch %s expired after 7 days without an answer.', 'quest-core' ), $title );
			/* translators: 1: company, 2: quest */
			case 'change_proposed':   return sprintf( __( '%1$s proposed changes to %2$s. Confirm or decline them.', 'quest-core' ), $who, $title );
			/* translators: 1: creator, 2: quest */
			case 'change_declined':   return sprintf( __( '%1$s declined your changes to %2$s. The sheet stays as it was.', 'quest-core' ), $who, $title );
			/* translators: %s: quest */
			case 'change_applied':    return sprintf( __( 'Everyone confirmed: the changes to %s now apply.', 'quest-core' ), $title );
			/* translators: 1: company, 2: quest */
			case 'change_withdrawn':  return sprintf( __( '%1$s withdrew the proposed changes to %2$s.', 'quest-core' ), $who, $title );
			/* translators: 1: company, 2: role, 3: quest */
			case 'role_removed':      return sprintf( __( '%1$s took you off the role %2$s on %3$s.', 'quest-core' ), $who, $role, $title );
			/* translators: 1: creator, 2: role, 3: quest */
			case 'role_left':         return sprintf( __( '%1$s left the role %2$s on %3$s.', 'quest-core' ), $who, $role, $title );
			case 'quest_new':
				/* translators: 1: company, 2: quest */
				return in_array( Quest_Quests::state( $obj ), array( 'draft', 'cancelled' ), true ) ? '' : sprintf( __( 'New quest to snipe from %1$s: %2$s.', 'quest-core' ), $who, $title );
			/* translators: 1: company, 2: quest */
			case 'quest_funded':      return sprintf( __( '%1$s funded %2$s. Work starts soon.', 'quest-core' ), $who, $title );
			/* translators: %s: quest */
			case 'quest_started':     return sprintf( __( 'Work started on %s.', 'quest-core' ), $title );
			/* translators: 1: creator, 2: objective, 3: quest */
			case 'quest_files':       return sprintf( __( '%1$s sent files for “%2$s” on %3$s.', 'quest-core' ), $who, $label, $title );
			/* translators: 1: objective, 2: quest */
			case 'quest_objective':   return sprintf( __( 'Objective done: “%1$s” on %2$s.', 'quest-core' ), $label, $title );
			/* translators: 1: name, 2: quest */
			case 'quest_message':     return sprintf( __( '%1$s wrote on %2$s.', 'quest-core' ), $who, $title );
			/* translators: 1: name, 2: quest */
			case 'quest_submitted':   return sprintf( __( '%1$s sent the final delivery for %2$s. Approve it or ask for changes.', 'quest-core' ), $who, $title );
			/* translators: 1: company, 2: quest */
			case 'quest_changes':     return sprintf( __( '%1$s asked for changes on %2$s.', 'quest-core' ), $who, $title );
			/* translators: %s: quest */
			case 'quest_completed':   return sprintf( __( '%s is completed. Leave your review.', 'quest-core' ), $title );
			/* translators: %s: quest */
			case 'quest_cancelled':   return sprintf( __( '%s was cancelled.', 'quest-core' ), $title );
			/* translators: 1: name, 2: quest */
			case 'quest_disputed':    return sprintf( __( '%1$s opened a dispute on %2$s. The Quest team will look at it.', 'quest-core' ), $who, $title );
			/* translators: %s: quest */
			case 'quest_resolved':    return sprintf( __( 'The Quest team closed the dispute on %s.', 'quest-core' ), $title );
			/* translators: 1: buyer, 2: service */
			case 'order_paid':        return sprintf( __( '%1$s ordered %2$s and sent the brief. The clock has started.', 'quest-core' ), $who, $title );
			/* translators: 1: name, 2: service */
			case 'order_message':     return sprintf( __( '%1$s wrote on the order %2$s.', 'quest-core' ), $who, $title );
			/* translators: 1: creator, 2: service */
			case 'order_delivered':   return sprintf( __( '%1$s delivered %2$s. Accept it or ask for a revision.', 'quest-core' ), $who, $title );
			/* translators: 1: buyer, 2: service */
			case 'order_revision':    return sprintf( __( '%1$s asked for a revision on %2$s.', 'quest-core' ), $who, $title );
			case 'order_completed':
				return ! empty( $d['auto'] )
					/* translators: %s: service */
					? sprintf( __( 'The order %s was accepted automatically and is complete.', 'quest-core' ), $title )
					/* translators: 1: buyer, 2: service */
					: sprintf( __( '%1$s accepted your delivery. The order %2$s is complete.', 'quest-core' ), $who, $title );
			/* translators: 1: name, 2: service */
			case 'order_cancelled':   return sprintf( __( '%1$s cancelled the order %2$s.', 'quest-core' ), $who, $title );
			/* translators: 1: name, 2: service */
			case 'order_problem':     return sprintf( __( '%1$s reported a problem on the order %2$s. It is on hold: read the report and answer.', 'quest-core' ), $who, $title );
			/* translators: 1: name, 2: service */
			case 'order_solved':      return sprintf( __( '%1$s closed the problem on %2$s. The order goes on.', 'quest-core' ), $who, $title );
			/* translators: 1: service, 2: reason */
			case 'order_decided_work':   return sprintf( __( 'The Quest team decided on %1$s: the work goes on. %2$s', 'quest-core' ), $title, $note );
			/* translators: 1: service, 2: reason */
			case 'order_decided_paid':   return sprintf( __( 'The Quest team decided on %1$s: the order is complete and the creator is paid. %2$s', 'quest-core' ), $title, $note );
			/* translators: 1: service, 2: reason */
			case 'order_decided_refund': return sprintf( __( 'The Quest team decided on %1$s: the order is cancelled and the buyer refunded. %2$s', 'quest-core' ), $title, $note );
			/* translators: 1: name, 2: quest */
			case 'review_waiting':    return sprintf( __( '%1$s reviewed you on %2$s. Leave your review to see it.', 'quest-core' ), $who, $title );
			case 'review_coop':
				/* translators: 1: quest, 2: score out of 20, 3: XP */
				return sprintf( __( 'Your review for %1$s is in: %2$s/20 and +%3$s XP.', 'quest-core' ), $title, number_format_i18n( (float) ( $d['score'] ?? 0 ), 1 ), number_format_i18n( (int) ( $d['xp'] ?? 0 ) ) );
			/* translators: 1: creator, 2: quest */
			case 'review_company':    return sprintf( __( '%1$s rated your company on %2$s.', 'quest-core' ), $who, $title );
			/* translators: 1: name, 2: Solo quest */
			case 'review_solo':       return sprintf( __( '%1$s reviewed your Solo quest %2$s.', 'quest-core' ), $who, $title );
			/* translators: 1: buyer, 2: service */
			case 'review_order':      return sprintf( __( '%1$s scored your order %2$s.', 'quest-core' ), $who, $title );
			/* translators: 1: name, 2: quest or service */
			case 'review_taken_back': return sprintf( __( '%1$s took back their review on %2$s.', 'quest-core' ), $who, $title );
			/* translators: 1: name, 2: quest or service */
			case 'dispute_opened':    return sprintf( __( '%1$s disputed your review on %2$s. The Quest team will decide.', 'quest-core' ), $who, $title );
			/* translators: 1: quest or service, 2: reason */
			case 'dispute_kept':      return sprintf( __( 'Your dispute on %1$s: the review stays. %2$s', 'quest-core' ), $title, $note );
			/* translators: 1: quest or service, 2: reason */
			case 'dispute_hidden':    return sprintf( __( 'Your dispute on %1$s: the comment is hidden, the scores stay. %2$s', 'quest-core' ), $title, $note );
			/* translators: 1: quest or service, 2: reason */
			case 'dispute_removed':   return sprintf( __( 'Your dispute on %1$s: the review is removed. %2$s', 'quest-core' ), $title, $note );
			/* translators: 1: quest or service, 2: reason */
			case 'disputed_kept':     return sprintf( __( 'Your disputed review on %1$s stays. %2$s', 'quest-core' ), $title, $note );
			/* translators: 1: quest or service, 2: reason */
			case 'disputed_hidden':   return sprintf( __( 'The Quest team hid the comment of your review on %1$s. %2$s', 'quest-core' ), $title, $note );
			/* translators: 1: quest or service, 2: reason */
			case 'disputed_removed':  return sprintf( __( 'The Quest team removed your review on %1$s. %2$s', 'quest-core' ), $title, $note );
			/* translators: %s: name */
			case 'follow':            return sprintf( __( '%s started following you.', 'quest-core' ), $who );
			/* translators: 1: name, 2: post */
			case 'comment':           return sprintf( __( '%1$s commented on %2$s.', 'quest-core' ), $who, $title );
			/* translators: 1: name, 2: post */
			case 'like':              return sprintf( __( '%1$s liked %2$s.', 'quest-core' ), $who, $title );
			/* translators: 1: name, 2: post */
			case 'share':             return sprintf( __( '%1$s shared %2$s.', 'quest-core' ), $who, $title );
			case 'company_verified':  return __( 'Your company is verified. You can now post Co-op quests.', 'quest-core' );
			case 'company_rejected':
				/* translators: %s: reason */
				return '' !== $note ? sprintf( __( 'Your company verification was turned down: %s', 'quest-core' ), $note ) : __( 'Your company verification was turned down.', 'quest-core' );
			case 'audience_verified': return __( 'Your audience numbers are verified and now show on your profile.', 'quest-core' );
			case 'audience_rejected':
				/* translators: %s: reason */
				return '' !== $note ? sprintf( __( 'Your audience numbers were turned down: %s', 'quest-core' ), $note ) : __( 'Your audience numbers were turned down.', 'quest-core' );
			/* translators: %s: platform, e.g. YouTube */
			case 'social_ended':      return sprintf( __( 'Quest can’t read your %s numbers any more, so they no longer show. Connect it again to bring them back.', 'quest-core' ), Quest_Social_Links::label( (string) ( $d['platform'] ?? '' ) ) );
			/* translators: %s: leaderboard name, e.g. Overall or Video */
			case 'lb_first':          return sprintf( __( 'You are number 1 on the %s leaderboard. Your new badge and title are on your profile.', 'quest-core' ), Quest_Leaderboards::label( Quest_Leaderboards::board_from_id( $obj ) ) );
			/* translators: %s: leaderboard name */
			case 'lb_lost':           return sprintf( __( 'Someone passed you on the %s leaderboard, so its number 1 badge is gone for now. Win it back with your next reviews.', 'quest-core' ), Quest_Leaderboards::label( Quest_Leaderboards::board_from_id( $obj ) ) );
		}
		return '';
	}

	/* ------------------------------------------------------------------ */
	/* AJAX (the bell)                                                     */
	/* ------------------------------------------------------------------ */

	private static function check(): int {
		check_ajax_referer( 'quest_notif', 'nonce' );
		$uid = get_current_user_id();
		if ( ! $uid || '' === Quest_Accounts::role_of( $uid ) ) {
			wp_send_json_error( null, 403 );
		}
		return $uid;
	}

	public static function ajax_list(): void {
		$uid = self::check();
		if ( ! empty( $_POST['count'] ) ) {
			wp_send_json_success( array( 'unread' => self::unread( $uid ) ) );
		}
		wp_send_json_success( array( 'unread' => self::unread( $uid ), 'items' => self::latest( $uid, self::PANEL )['items'] ) );
	}

	public static function ajax_read(): void {
		$uid = self::check();
		self::mark_read( $uid, absint( $_POST['id'] ?? 0 ) );
		wp_send_json_success( array( 'unread' => self::unread( $uid ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* Page, panel and settings                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * What a link in an email asks for: go (an alert), chat (a member), quest, board or settings.
	 * The log-in page carries it along, so a signed-out reader still lands there.
	 *
	 * @return array<string, int>
	 */
	public static function link_args(): array {
		$out = array();
		foreach ( array( 'go', 'chat', 'quest', 'board', 'settings' ) as $key ) {
			$value = isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? absint( $_GET[ $key ] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks a page.
			if ( $value ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/** /notifications/: the full list; ?go=ID marks one read and opens what it is about. */
	public static function page(): void {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return;
		}
		$uid = get_current_user_id();
		if ( ! $uid || '' === Quest_Accounts::role_of( $uid ) ) {
			wp_safe_redirect( add_query_arg( self::link_args(), Quest_Accounts::url( 'login' ) ) );
			exit;
		}
		$link = self::link_args();
		if ( isset( $link['chat'] ) ) {
			wp_safe_redirect( home_url( '/' ) . '#chat-' . $link['chat'] ); // The theme's messenger opens it.
			exit;
		}
		if ( isset( $link['quest'] ) || isset( $link['board'] ) ) {
			wp_safe_redirect( isset( $link['quest'] ) && Quest_Quests::get( $link['quest'] ) ? Quest_Quests::url( $link['quest'] ) : Quest_Quests::board_url( array( 'snipe' => 1 ) ) );
			exit;
		}
		if ( isset( $link['settings'] ) ) {
			wp_safe_redirect( Quest_Profiles::edit_url( 'notifications' ) );
			exit;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- opening your own alert only marks it read.
		if ( isset( $_GET['go'] ) ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d AND user_id = %d', absint( $_GET['go'] ), $uid ), ARRAY_A ); // phpcs:ignore WordPress.DB
			if ( ! $row ) {
				wp_safe_redirect( self::url() );
				exit;
			}
			self::mark_read( $uid, (int) $row['id'] );
			wp_safe_redirect( self::target( (string) $row['kind'], (int) $row['object_id'], (int) $row['actor'] ) );
			exit;
		}
		$paged  = max( 1, absint( $_GET['pg'] ?? 1 ) );
		$unread = ! empty( $_GET['unread'] );
		// phpcs:enable
		nocache_headers();
		status_header( 200 );
		add_filter( 'document_title_parts', function ( array $parts ): array {
			$parts['title'] = __( 'Notifications', 'quest-core' );
			return $parts;
		} );
		$list   = self::latest( $uid, self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE, $unread );
		$notice = Quest_Profiles::take_notice();
		include QUEST_CORE_DIR . 'templates/notifications-page.php';
		exit;
	}

	/** Forms: mark all read (page) and the Edit profile > Notifications settings. */
	public static function handle_form(): void {
		$action = isset( $_POST['quest_action'] ) ? sanitize_key( wp_unslash( $_POST['quest_action'] ) ) : '';
		if ( ! in_array( $action, array( 'notify_prefs', 'notify_read_all' ), true ) || ! is_user_logged_in() ) {
			return;
		}
		if ( ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_' . $action ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}
		$uid = get_current_user_id();
		if ( 'notify_read_all' === $action ) {
			self::mark_read( $uid );
			wp_safe_redirect( self::url() );
			exit;
		}
		$on  = array_map( 'sanitize_key', (array) wp_unslash( $_POST['notify_on'] ?? array() ) );
		$off = array_values( array_diff( array_keys( self::groups( Quest_Accounts::role_of( $uid ) ) ), $on ) );
		update_user_meta( $uid, self::META_OFF, $off );
		Quest_Mail::save_groups( $uid, array_map( 'sanitize_key', (array) wp_unslash( $_POST['mail_on'] ?? array() ) ) );
		Quest_Profiles::notice( 'success', __( 'Notification settings saved.', 'quest-core' ) );
		wp_safe_redirect( Quest_Profiles::edit_url( 'notifications' ) );
		exit;
	}

	/** The bell's panel, filled by the theme's JavaScript. */
	public static function render(): void {
		$uid = get_current_user_id();
		if ( ! $uid || '' === Quest_Accounts::role_of( $uid ) ) {
			return;
		}
		?>
		<aside class="q-msgr__panel q-notif" id="q-notif-panel" hidden aria-labelledby="q-notif-title" data-q-notif
			data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
			data-nonce="<?php echo esc_attr( wp_create_nonce( 'quest_notif' ) ); ?>"
			data-t-empty="<?php esc_attr_e( 'No notifications yet. Deals, quest updates, orders and reviews will show up here.', 'quest-core' ); ?>"
			data-t-fail="<?php esc_attr_e( 'Notifications could not load. Try again in a moment.', 'quest-core' ); ?>">
			<header class="q-msgr__phead">
				<h2 id="q-notif-title"><?php esc_html_e( 'Notifications', 'quest-core' ); ?></h2>
				<button type="button" class="q-ibtn q-msgr__x" data-q-notif-close aria-label="<?php esc_attr_e( 'Close notifications', 'quest-core' ); ?>"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
			</header>
			<div class="q-notif__bar">
				<button type="button" class="q-notif__readall" data-q-notif-readall><?php esc_html_e( 'Mark all as read', 'quest-core' ); ?></button>
				<a href="<?php echo esc_url( Quest_Profiles::edit_url( 'notifications' ) ); ?>"><?php esc_html_e( 'Settings', 'quest-core' ); ?></a>
			</div>
			<ul class="q-notif__list" data-q-notif-list aria-live="polite"></ul>
			<a class="q-notif__all" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'See all notifications', 'quest-core' ); ?></a>
		</aside>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Hooks other modules fire                                            */
	/* ------------------------------------------------------------------ */

	/** Small helper for trades: role title and offer on the table. */
	public static function role_data( array $role, ?array $offer = null ): array {
		$out = array( 'role' => (string) ( $role['title'] ?? '' ) );
		if ( $offer ) {
			$out['pay'] = (int) $offer['pay'];
		}
		return $out;
	}
}
