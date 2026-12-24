<?php
/**
 * Email notifications: the alerts under the bell, and unread private messages, sent by email.
 *
 * How an alert becomes an email:
 *   1. Quest_Notify::send() and Quest_Messages::send() save their row with the columns stamp()
 *      gives them: mail = WAITING and mail_at = in DELAY seconds.
 *   2. run() (WordPress cron) looks at the rows whose time has come. Anything the member has read
 *      on Quest by then is dropped. The rest goes out as ONE email, in the member's language,
 *      and at most one email per member every GAP seconds.
 *
 * Emails never quote what somebody wrote in a message: they say who wrote and link to Quest.
 *
 * Every email is optional: members choose by group in Edit profile > Notifications (user meta
 * quest_mail_off), and each email has a link that stops them all without signing in. Reminders
 * about open quests are decided by Quest_Matches and written here. Admins: wp-admin > Quest Emails.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Mail {

	const HOOK     = 'quest_mail_run';
	const META_OFF = 'quest_mail_off';
	const META_LAST = 'quest_mail_last';     // when the member last got an email (unix time)
	const META_NEW = 'quest_mail_new_quests'; // the same, for one that named new quests
	const OPTION   = 'quest_mail';       // { on, name, from, confirm }
	const STATS    = 'quest_mail_stats'; // { days: { 'Y-m-d': sent }, error: { text, at } }

	const DELAY    = 10 * MINUTE_IN_SECONDS; // time to read it on Quest first
	const GAP      = HOUR_IN_SECONDS;        // between two emails to one member
	const NEW_GAP  = DAY_IN_SECONDS;         // new quests start an email at most this often
	const REMIND   = DAY_IN_SECONDS;         // a repeated alert still unread after this is emailed again
	const RETRY    = HOUR_IN_SECONDS;        // after a failure
	const GIVE_UP  = 2 * DAY_IN_SECONDS;     // older alerts are no longer emailed
	const PER_RUN  = 40;                     // members per run
	const MAX_ROWS = 12;                     // lines in one email

	/** Values of the "mail" column. */
	const NONE    = 0;
	const WAITING = 1;
	const SENT    = 2;

	/** Alerts that never go out by email. */
	const NEVER = array( 'lb_first', 'lb_lost' );

	/** Alerts that have an email of their own (send_appeal_answer), sent right away. */
	const DIRECT = array( 'mod_appeal' );

	/** Alerts waiting for an answer from the member: listed first. */
	const ACTION = array( 'trade_invite', 'trade_counter', 'snipe_new', 'snipe_counter', 'pitch_new', 'pitch_counter', 'change_proposed', 'quest_submitted', 'quest_changes', 'order_paid', 'order_delivered', 'order_revision', 'order_problem', 'review_waiting', 'mod_warning' );

	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'quest_daily', array( __CLASS__, 'plan' ) ); // In case a run was lost.
		add_action( 'template_redirect', array( __CLASS__, 'unsubscribe_page' ), -30 ); // Before the visitors' and suspended members' gates.
		add_filter( 'wp_mail_from', array( __CLASS__, 'from_address' ) );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'from_name' ) );
		add_action( 'wp_mail_failed', array( __CLASS__, 'failed' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_quest_mail_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_quest_mail_test', array( __CLASS__, 'send_test' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Settings                                                            */
	/* ------------------------------------------------------------------ */

	/** @return array{on: bool, name: string, from: string, confirm: bool} */
	public static function settings(): array {
		$s = (array) get_option( self::OPTION, array() );
		return array(
			'on'      => (bool) ( $s['on'] ?? true ),
			'name'    => (string) ( $s['name'] ?? '' ) ?: 'Quest',
			'from'    => (string) ( $s['from'] ?? '' ),
			'confirm' => (bool) ( $s['confirm'] ?? true ), // New members confirm their address: Quest_Confirm.
		);
	}

	/**
	 * Groups a member can switch off: those of the bell, plus three that only matter for email.
	 *
	 * @param string $role leave out the groups that role never gets; '' = all groups
	 * @return string[]
	 */
	public static function groups( string $role = '' ): array {
		$own = array( 'messages', 'account' );
		if ( in_array( $role, array( '', 'creator' ), true ) ) {
			$own[] = 'reminders';
		}
		return array_merge( array_keys( Quest_Notify::groups( $role ) ), $own );
	}

	/** Until a member chooses, everything but likes, comments and followers is emailed. */
	public static function off_groups( int $user_id ): array {
		$off = get_user_meta( $user_id, self::META_OFF, true );
		return is_array( $off ) ? array_values( array_intersect( $off, self::groups() ) ) : array( 'social' );
	}

	/** Save the groups a member wants emails about. */
	public static function save_groups( int $user_id, array $on ): void {
		update_user_meta( $user_id, self::META_OFF, array_values( array_diff( self::groups( Quest_Accounts::role_of( $user_id ) ), $on ) ) );
	}

	/** @param string $kind an alert kind, 'message' (a private message) or 'reminder' (open quests) */
	public static function wants( int $user_id, string $kind ): bool {
		if ( in_array( $kind, self::NEVER, true ) || Quest_Confirm::is_pending( $user_id ) ) { // Nothing to an address nobody confirmed.
			return false;
		}
		$group = array( 'message' => 'messages', 'reminder' => 'reminders' )[ $kind ] ?? Quest_Notify::kinds()[ $kind ] ?? '';
		return '' !== $group && ! in_array( $group, self::off_groups( $user_id ), true );
	}

	/* ------------------------------------------------------------------ */
	/* Queue                                                               */
	/* ------------------------------------------------------------------ */

	private static function time( int $in = 0 ): string {
		return gmdate( 'Y-m-d H:i:s', time() + $in );
	}

	/**
	 * The mail columns for a new alert.
	 *
	 * @param array|null $old the unread alert this one replaces: its place in the queue is kept,
	 *                        and one already emailed isn't sent again before REMIND
	 * @return array{mail: int, mail_at: ?string}
	 */
	public static function stamp( int $user_id, string $kind, ?array $old = null ): array {
		$none = array( 'mail' => self::NONE, 'mail_at' => null );
		if ( ! self::settings()['on'] || in_array( $kind, self::DIRECT, true ) || ! self::wants( $user_id, $kind ) ) {
			return $none;
		}
		$was = (int) ( $old['mail'] ?? self::NONE );
		if ( self::WAITING === $was || ( self::SENT === $was && $old['mail_at'] > self::time( -self::REMIND ) ) ) {
			return array( 'mail' => $was, 'mail_at' => $old['mail_at'] );
		}
		$at = time() + self::DELAY;
		if ( 'quest_new' === $kind ) {
			$at = max( $at, (int) get_user_meta( $user_id, self::META_NEW, true ) + self::NEW_GAP );
		}
		self::wake( $at );
		return array( 'mail' => self::WAITING, 'mail_at' => gmdate( 'Y-m-d H:i:s', $at ) );
	}

	/** Make sure a run happens at this time or earlier. */
	private static function wake( int $at ): void {
		$next = wp_next_scheduled( self::HOOK );
		if ( $next && $next <= $at ) {
			return;
		}
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_single_event( $at, self::HOOK );
	}

	/** Schedule the next run for the earliest row still waiting. */
	public static function plan(): void {
		global $wpdb;
		$times = array_filter( array(
			$wpdb->get_var( 'SELECT MIN(mail_at) FROM ' . Quest_Notify::table() . ' WHERE mail = 1' ), // phpcs:ignore WordPress.DB
			$wpdb->get_var( 'SELECT MIN(mail_at) FROM ' . Quest_Messages::table() . ' WHERE mail = 1' ), // phpcs:ignore WordPress.DB
		) );
		if ( $times ) {
			self::wake( max( time() + MINUTE_IN_SECONDS, (int) strtotime( min( $times ) . ' UTC' ) ) );
		}
	}

	/** Forget everything that waits (emails switched off by an admin). */
	private static function drop_all(): void {
		global $wpdb;
		foreach ( array( Quest_Notify::table(), Quest_Messages::table() ) as $table ) {
			$wpdb->query( "UPDATE $table SET mail = 0 WHERE mail = 1" ); // phpcs:ignore WordPress.DB
		}
		wp_clear_scheduled_hook( self::HOOK );
	}

	/** Members with something due, longest wait first. */
	private static function due(): array {
		global $wpdb;
		$now = self::time();
		$out = array();
		foreach ( array( Quest_Notify::table() => 'user_id', Quest_Messages::table() => 'recipient' ) as $table => $who ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT $who AS uid, MIN(mail_at) AS at FROM $table WHERE mail = 1 AND mail_at <= %s GROUP BY $who ORDER BY at ASC LIMIT %d", $now, self::PER_RUN ), ARRAY_A ); // phpcs:ignore WordPress.DB
			foreach ( (array) $rows as $r ) {
				$uid         = (int) $r['uid'];
				$out[ $uid ] = isset( $out[ $uid ] ) ? min( $out[ $uid ], $r['at'] ) : $r['at'];
			}
		}
		asort( $out );
		return array_slice( array_keys( $out ), 0, self::PER_RUN );
	}

	/** Cron: send what is due. */
	public static function run(): void {
		global $wpdb;
		if ( ! self::settings()['on'] ) {
			self::drop_all();
			return;
		}
		foreach ( array( Quest_Notify::table(), Quest_Messages::table() ) as $table ) {
			$wpdb->query( "UPDATE $table SET mail = 0 WHERE mail = 1 AND read_at IS NOT NULL" ); // phpcs:ignore WordPress.DB -- already read on Quest
		}
		$fails = 0;
		foreach ( self::due() as $uid ) {
			$fails = false === self::send_to( $uid ) ? $fails + 1 : 0;
			if ( $fails >= 3 ) {
				break; // The mail server is down: don't wait for it once per member.
			}
		}
		self::plan();
	}

	/** Change the mail columns of some rows. Returns how many changed. */
	private static function mark( string $table, array $ids, int $from, int $to, ?string $at ): int {
		global $wpdb;
		if ( ! $ids ) {
			return 0;
		}
		$in = implode( ',', array_map( 'intval', $ids ) );
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE $table SET mail = %d, mail_at = %s WHERE mail = %d AND id IN ($in)", $to, $at ?? self::time(), $from ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Everything waiting for one member, in one email.
	 *
	 * @return bool|null true sent, false failed, null nothing to send
	 */
	private static function send_to( int $uid ): ?bool {
		global $wpdb;
		$alerts = Quest_Notify::table();
		$chats  = Quest_Messages::table();
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $alerts WHERE user_id = %d AND mail = 1 ORDER BY id DESC", $uid ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$msgs   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, sender, created_at FROM $chats WHERE recipient = %d AND mail = 1 ORDER BY id DESC", $uid ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$ids    = array( $alerts => array_column( $rows, 'id' ), $chats => array_column( $msgs, 'id' ) );

		$user = get_userdata( $uid );
		if ( ! $user || ! is_email( $user->user_email ) || '' === Quest_Accounts::role_of( $uid ) || Quest_Sanctions::is_hidden( $uid ) || Quest_Confirm::is_pending( $uid ) ) {
			foreach ( $ids as $table => $list ) {
				self::mark( $table, $list, self::WAITING, self::NONE, null );
			}
			return null;
		}
		$free = (int) get_user_meta( $uid, self::META_LAST, true ) + self::GAP;
		if ( $free > time() ) {
			foreach ( $ids as $table => $list ) {
				self::mark( $table, $list, self::WAITING, self::WAITING, gmdate( 'Y-m-d H:i:s', $free ) );
			}
			return null;
		}

		// Claimed before sending, so two runs at once never send the same email twice.
		$claimed = 0;
		foreach ( $ids as $table => $list ) {
			$claimed += self::mark( $table, $list, self::WAITING, self::SENT, null );
		}
		if ( ! $claimed ) {
			return null;
		}

		$old  = self::time( -self::GIVE_UP );
		$rows = array_filter( $rows, fn( $r ) => $r['created_at'] > $old && self::wants( $uid, (string) $r['kind'] ) );
		$msgs = self::wants( $uid, 'message' ) ? array_filter( $msgs, fn( $m ) => $m['created_at'] > $old ) : array();

		$switched = switch_to_user_locale( $uid );
		$items    = self::items( $uid, $rows, array_unique( array_map( 'intval', array_column( $msgs, 'sender' ) ) ) );
		$sent     = $items ? self::deliver( $user, $items ) : null;
		if ( $switched ) {
			restore_previous_locale();
		}

		if ( true === $sent ) {
			update_user_meta( $uid, self::META_LAST, time() );
			if ( in_array( 'quest_new', array_column( $rows, 'kind' ), true ) ) {
				update_user_meta( $uid, self::META_NEW, time() );
			}
			self::count();
		} elseif ( false === $sent ) {
			foreach ( $ids as $table => $list ) {
				self::mark( $table, $list, self::SENT, self::WAITING, self::time( self::RETRY ) );
			}
		}
		return $sent;
	}

	/**
	 * The lines of an email: alerts waiting for an answer first, then the newest.
	 *
	 * @param array[] $rows    alert rows
	 * @param int[]   $senders members whose private messages are unread
	 * @return array<int, array{text: string, url: string}>
	 */
	private static function items( int $uid, array $rows, array $senders ): array {
		global $wpdb;
		$first = array();
		$rest  = array();
		$talks = array();
		foreach ( $rows as $r ) {
			// An offer that was answered since is no longer news: one line per person and quest, the latest.
			if ( preg_match( '/^(trade|snipe|pitch)_/', (string) $r['kind'] ) ) {
				$talk = $r['object_id'] . '|' . $r['actor'];
				if ( isset( $talks[ $talk ] ) ) {
					continue;
				}
				$talks[ $talk ] = true;
			}
			$n = Quest_Notify::shape( $r );
			if ( ! $n || ( 'quest_new' === $r['kind'] && ! Quest_Matches::can_snipe( (int) $r['object_id'] ) ) ) {
				continue; // What it was about is gone, or the roles are taken.
			}
			$item = array( 'text' => $n['text'], 'url' => $n['url'] );
			if ( in_array( $r['kind'], self::ACTION, true ) ) {
				$first[] = $item;
			} else {
				$rest[] = $item;
			}
		}
		foreach ( $senders as $from ) {
			$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Quest_Messages::table() . " WHERE recipient = %d AND sender = %d AND read_at IS NULL AND body <> ''", $uid, $from ) ); // phpcs:ignore WordPress.DB
			if ( $n && get_userdata( $from ) && ! Quest_Sanctions::is_hidden( $from ) ) {
				$first[] = array(
					/* translators: 1: member, 2: number of messages */
					'text' => sprintf( _n( '%1$s sent you %2$d private message.', '%1$s sent you %2$d private messages.', $n, 'quest-core' ), Quest_Quests::name( $from ), $n ),
					'url'  => Quest_Notify::url( array( 'chat' => $from ) ),
				);
			}
		}
		return array_merge( $first, $rest );
	}

	/* ------------------------------------------------------------------ */
	/* The email itself                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * "3 quests are ready for you", for a creator who has been away. Quest_Matches decides when.
	 *
	 * @param int[] $quests open quests that fit them, newest first
	 */
	public static function send_reminder( WP_User $user, array $quests ): bool {
		if ( ! is_email( $user->user_email ) ) {
			return true; // Nothing to retry.
		}
		$switched = switch_to_user_locale( $user->ID );
		$items    = array();
		foreach ( array_slice( $quests, 0, Quest_Matches::LISTED ) as $id ) {
			$items[] = array(
				/* translators: 1: quest, 2: company, 3: total pay */
				'text' => sprintf( __( '%1$s by %2$s. Total pay: %3$s.', 'quest-core' ), '“' . get_post_field( 'post_title', $id, 'raw' ) . '”', Quest_Quests::name( Quest_Quests::company( $id ) ), Quest_Finances::money( Quest_Quests::budget( $id ) ) ),
				'url'  => Quest_Notify::url( array( 'quest' => $id ) ),
			);
		}
		$n  = count( $quests );
		$ok = self::deliver( $user, $items, array(
			/* translators: %s: number of quests */
			'subject' => sprintf( _n( '%s quest is ready for you', '%s quests are ready for you', $n, 'quest-core' ), number_format_i18n( $n ) ),
			'intro'   => __( 'These quests have open roles that fit your specialties. Snipe one before someone else does.', 'quest-core' ),
			'all'     => array( __( 'See the quest board', 'quest-core' ), Quest_Notify::url( array( 'board' => 1 ) ) ),
		) );
		if ( $switched ) {
			restore_previous_locale();
		}
		if ( $ok ) {
			update_user_meta( $user->ID, self::META_LAST, time() );
			self::count();
		}
		return $ok;
	}

	/** The link that confirms a new member's address. Sent even when notification emails are off. */
	public static function send_confirm( WP_User $user, string $url ): bool {
		$switched = switch_to_user_locale( $user->ID );
		$ok       = self::deliver( $user, array( array(
			'text' => __( 'Confirm that this is your email address, and everything on Quest opens to you. The link works for 7 days.', 'quest-core' ),
			'url'  => $url,
		) ), array(
			'subject' => __( 'Confirm your email address', 'quest-core' ),
			'intro'   => __( 'Welcome to Quest!', 'quest-core' ),
			'button'  => __( 'Confirm my email', 'quest-core' ),
			'foot'    => __( 'You get this email because someone joined Quest with this address. If it wasn’t you, ignore it: we won’t send you any notifications.', 'quest-core' ),
		) );
		if ( $switched ) {
			restore_previous_locale();
		}
		if ( $ok ) {
			self::count();
		}
		return $ok;
	}

	/** The account is closing: until when it can be kept. Sent even when notification emails are off. */
	public static function send_closing( WP_User $user, int $until ): bool {
		if ( ! is_email( $user->user_email ) ) {
			return true;
		}
		$switched = switch_to_user_locale( $user->ID );
		$ok       = self::deliver( $user, array( array(
			/* translators: %s: date */
			'text' => sprintf( __( 'We delete your profile, posts, services and files on %s. Changed your mind? Sign in before then and choose “Keep my account”.', 'quest-core' ), wp_date( 'j F Y', $until ) ),
			'url'  => Quest_Accounts::url( 'login' ),
		) ), array(
			'subject' => __( 'Your Quest account is closing', 'quest-core' ),
			'intro'   => __( 'You asked us to close your account.', 'quest-core' ),
			'button'  => __( 'Keep my account', 'quest-core' ),
			'foot'    => __( 'If you didn’t ask for this, sign in, keep your account and change your password.', 'quest-core' ),
		) );
		if ( $switched ) {
			restore_previous_locale();
		}
		if ( $ok ) {
			self::count();
		}
		return $ok;
	}

	/**
	 * The answer to an appeal. Sent even when notification emails are off, but only to a confirmed address.
	 *
	 * @param array $s the suspension it was about { until }
	 */
	public static function send_appeal_answer( WP_User $user, bool $accepted, string $note, array $s ): bool {
		if ( ! is_email( $user->user_email ) || Quest_Confirm::is_pending( $user->ID ) ) {
			return false;
		}
		$switched = switch_to_user_locale( $user->ID );
		if ( $accepted ) {
			$text = trim( __( 'Your suspension is lifted, and everything on your account is back.', 'quest-core' ) . ' ' . $note );
		} else {
			/* translators: 1: "until 3 January 2027, 14:00", 2: the reason */
			$text = sprintf( __( 'We looked at it again, and your account stays suspended %1$s. Our reason: %2$s', 'quest-core' ), Quest_Sanctions::until_text( $s ), $note );
		}
		$ok = self::deliver( $user, array( array( 'text' => $text, 'url' => Quest_Accounts::url( 'login' ) ) ), array(
			'subject' => $accepted ? __( 'Your appeal was accepted', 'quest-core' ) : __( 'Your appeal was turned down', 'quest-core' ),
			'intro'   => __( 'This is our answer to your appeal.', 'quest-core' ),
			'foot'    => __( 'You get this email because you appealed the suspension of your Quest account.', 'quest-core' ),
		) );
		if ( $switched ) {
			restore_previous_locale();
		}
		if ( $ok ) {
			self::count();
		}
		return $ok;
	}

	/**
	 * Write and send one email, in the current language.
	 *
	 * @param array $with subject, intro (a line above the list), all { label, url } (a link under it),
	 *                    button (its words) and foot (replaces the links to choose and stop emails)
	 */
	private static function deliver( WP_User $user, array $items, array $with = array() ): bool {
		$more    = count( $items ) - 1;
		$plain   = fn( string $s ): string => wp_specialchars_decode( $s, ENT_QUOTES ); // Titles are saved with &amp; in them.
		$subject = $with['subject'] ?? self::short( $plain( $items[0]['text'] ) );
		$intro   = $with['intro'] ?? '';
		if ( $more && ! isset( $with['subject'] ) ) {
			/* translators: 1: the first notification, 2: how many others are in the email */
			$subject = sprintf( _n( '%1$s (+%2$d more)', '%1$s (+%2$d more)', $more, 'quest-core' ), $subject, $more );
		}
		$name   = Quest_Quests::name( $user->ID );
		$stop   = self::unsubscribe_url( $user->ID );
		$lang   = Quest_I18n::current();
		$shown  = array_slice( $items, 0, self::MAX_ROWS );
		$all    = $with['all'] ?? ( count( $items ) > count( $shown ) ? array( __( 'See all notifications', 'quest-core' ), Quest_Notify::url() ) : null );
		$prefs  = Quest_Notify::url( array( 'settings' => 1 ) );
		$foot   = $with['foot'] ?? '';
		$button = $with['button'] ?? __( 'Open on Quest', 'quest-core' );

		ob_start();
		include QUEST_CORE_DIR . 'templates/email.php';
		$html = (string) ob_get_clean();

		/* translators: %s: member's name */
		$text = sprintf( __( 'Hi %s,', 'quest-core' ), $name ) . "\n\n" . ( $intro ? $intro . "\n\n" : '' );
		foreach ( $shown as $i ) {
			$text .= $plain( $i['text'] ) . "\n" . $i['url'] . "\n\n";
		}
		$text .= $all ? $all[0] . "\n" . $all[1] . "\n\n" : '';
		$text .= $foot ? $foot . "\n" : __( 'Choose which emails you get', 'quest-core' ) . ': ' . $prefs . "\n" . __( 'Stop these emails', 'quest-core' ) . ': ' . $stop . "\n";

		$alt = function ( $mailer ) use ( $text ): void {
			$mailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- PHPMailer's name.
		};
		add_action( 'phpmailer_init', $alt );
		$ok = wp_mail( $user->user_email, $subject, $html, array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), $foot ? array() : array(
			'List-Unsubscribe: <' . $stop . '>',
			'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
		) ) );
		remove_action( 'phpmailer_init', $alt );
		return (bool) $ok;
	}

	private static function short( string $text ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		return mb_strlen( $text ) > 90 ? rtrim( mb_substr( $text, 0, 89 ) ) . '…' : $text;
	}

	/** WordPress signs its emails "WordPress <wordpress@…>". Another plugin's sender is left alone. */
	public static function from_address( $from ) {
		if ( ! str_starts_with( (string) $from, 'wordpress@' ) ) {
			return $from;
		}
		$own = self::settings()['from'];
		return '' !== $own ? $own : 'no-reply@' . substr( (string) $from, strlen( 'wordpress@' ) );
	}

	public static function from_name( $name ) {
		return 'WordPress' === $name ? self::settings()['name'] : $name;
	}

	/* ------------------------------------------------------------------ */
	/* Unsubscribe                                                         */
	/* ------------------------------------------------------------------ */

	private static function token( int $uid ): string {
		return substr( hash_hmac( 'sha256', 'quest-unsubscribe|' . $uid, wp_salt( 'auth' ) ), 0, 32 );
	}

	public static function unsubscribe_url( int $uid ): string {
		return add_query_arg( array( 'quest_unsub' => $uid, 'k' => self::token( $uid ) ), home_url( '/' ) );
	}

	/**
	 * /?quest_unsub=ID&k=TOKEN, no sign-in needed. Opening it only asks, because mail programs
	 * open links by themselves to check them; the button, or the mail program's own Unsubscribe
	 * button (a POST), does it.
	 */
	public static function unsubscribe_page(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- the token in the address is the proof.
		if ( empty( $_GET['quest_unsub'] ) ) {
			return;
		}
		$uid   = absint( $_GET['quest_unsub'] );
		$key   = isset( $_GET['k'] ) && is_string( $_GET['k'] ) ? sanitize_key( $_GET['k'] ) : '';
		$valid = $uid && get_userdata( $uid ) && hash_equals( self::token( $uid ), $key );
		$state = $valid ? 'ask' : 'bad';
		$undo  = '';
		if ( $valid && 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			if ( isset( $_POST['undo'] ) && is_string( $_POST['undo'] ) ) {
				self::save_groups( $uid, array_diff( self::groups(), array_map( 'sanitize_key', explode( ',', wp_unslash( $_POST['undo'] ) ) ) ) );
				$state = 'back';
			} else {
				$undo = implode( ',', self::off_groups( $uid ) );
				self::save_groups( $uid, array() );
				$state = 'done';
			}
		}
		// phpcs:enable
		if ( $valid ) {
			switch_to_user_locale( $uid );
		}
		nocache_headers();
		status_header( $valid ? 200 : 403 );
		header( 'Referrer-Policy: no-referrer' );
		include QUEST_CORE_DIR . 'templates/unsubscribe-page.php';
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* wp-admin › Quest Emails                                             */
	/* ------------------------------------------------------------------ */

	private static function stats(): array {
		$s = (array) get_option( self::STATS, array() );
		return array( 'days' => (array) ( $s['days'] ?? array() ), 'error' => (array) ( $s['error'] ?? array() ) );
	}

	private static function count(): void {
		$s                  = self::stats();
		$day                = gmdate( 'Y-m-d' );
		$s['days'][ $day ]  = (int) ( $s['days'][ $day ] ?? 0 ) + 1;
		krsort( $s['days'] );
		$s['days'] = array_slice( $s['days'], 0, 30, true );
		update_option( self::STATS, $s, false );
	}

	/** Any email WordPress couldn't send, password resets included. */
	public static function failed( $error ): void {
		if ( ! $error instanceof WP_Error ) {
			return;
		}
		$s          = self::stats();
		$s['error'] = array( 'text' => mb_substr( wp_strip_all_tags( $error->get_error_message() ), 0, 300 ), 'at' => time() );
		update_option( self::STATS, $s, false );
	}

	public static function admin_menu(): void {
		add_menu_page( __( 'Quest Emails', 'quest-core' ), __( 'Quest Emails', 'quest-core' ), 'manage_options', 'quest-emails', array( __CLASS__, 'admin_page' ), 'dashicons-email-alt', 62 );
	}

	public static function admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wpdb;
		$s       = self::settings();
		$stats   = self::stats();
		$week    = array_sum( array_filter( $stats['days'], fn( $day ) => $day > gmdate( 'Y-m-d', time() - WEEK_IN_SECONDS ), ARRAY_FILTER_USE_KEY ) );
		$waiting = count( array_unique( array_merge(
			$wpdb->get_col( 'SELECT DISTINCT user_id FROM ' . Quest_Notify::table() . ' WHERE mail = 1 AND read_at IS NULL' ), // phpcs:ignore WordPress.DB
			$wpdb->get_col( 'SELECT DISTINCT recipient FROM ' . Quest_Messages::table() . ' WHERE mail = 1 AND read_at IS NULL' ) // phpcs:ignore WordPress.DB
		) ) );
		include QUEST_CORE_DIR . 'templates/admin-emails.php';
	}

	private static function guard( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can’t do that.', 'quest-core' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	private static function back( string $done ): void {
		wp_safe_redirect( add_query_arg( 'done', $done, admin_url( 'admin.php?page=quest-emails' ) ) );
		exit;
	}

	public static function save_settings(): void {
		self::guard( 'quest_mail_settings' );
		$from = trim( sanitize_text_field( wp_unslash( $_POST['from'] ?? '' ) ) );
		if ( '' !== $from && ! is_email( $from ) ) {
			self::back( 'bad' );
		}
		$on = ! empty( $_POST['on'] );
		update_option( self::OPTION, array(
			'on'      => $on,
			'name'    => mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ), 0, 60 ),
			'from'    => $from,
			'confirm' => ! empty( $_POST['confirm'] ),
		) );
		if ( ! $on ) {
			self::drop_all();
		}
		self::back( 'saved' );
	}

	/** A sample email to the admin's own address, in the chosen language. */
	public static function send_test(): void {
		self::guard( 'quest_mail_test' );
		$lang = sanitize_key( wp_unslash( $_POST['lang'] ?? '' ) );
		$to   = Quest_I18n::LANGS[ $lang ]['locale'] ?? 'en_US';
		$from = determine_locale();
		if ( $to !== $from ) {
			switch_to_locale( $to );
		}
		$ok = self::deliver( wp_get_current_user(), array(
			array(
				/* translators: 1: company, 2: quest, 3: role, 4: pay */
				'text' => sprintf( __( '%1$s invited you to %2$s as %3$s for %4$s.', 'quest-core' ), 'Nova Studio', '“Brand film”', Quest_I18n::term_name( 'Video Editor' ), Quest_Finances::money( 850000 ) ),
				'url'  => Quest_Notify::url(),
			),
			array(
				'text' => sprintf( _n( '%1$s sent you %2$d private message.', '%1$s sent you %2$d private messages.', 3, 'quest-core' ), 'Lina B.', 3 ),
				'url'  => Quest_Notify::url(),
			),
			array(
				/* translators: %s: quest */
				'text' => sprintf( __( 'Work started on %s.', 'quest-core' ), '“Brand film”' ),
				'url'  => Quest_Notify::url(),
			),
		) );
		if ( $to !== $from ) {
			restore_previous_locale();
		}
		self::back( $ok ? 'sent' : 'failed' );
	}
}
