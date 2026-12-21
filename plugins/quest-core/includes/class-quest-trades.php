<?php
/**
 * Trades on Co-op quests: counter-offers on invites and pitches on open roles.
 *
 * Invites. A role the company invites a creator to carries a trade:
 *   role['offers'] = list of { by: company|creator, pay (millimes), due (Y-m-d or ''), note, at (UTC) }
 *   role['origin'] = invite|pitch
 * The last offer is on the table; the other side answers: accept, counter or decline.
 * Each side may counter up to MAX_COUNTERS times. An offer nobody answers for EXPIRE_DAYS
 * expires and the role opens again. Accepting sets the role's pay (so the budget follows)
 * and, when the agreed date is later than the quest deadline, moves the deadline.
 *
 * Snipes. On an open (public) quest while recruiting, a creator who is not on the quest
 * snipes an open role: price, a short message and up to MAX_SAMPLES of their Solo quests.
 * (Stored as _q_pitches for history; the spec calls these snipes.) Several creators can snipe
 * one role; the company confirms one (accept, or counter into the trade window) and the
 * others are told the role is taken. A sniped role carries origin 'snipe': +SNIPE_BONUS XP.
 *
 * Project pitches (Quest_Pitches) are whole quests a creator proposes to a company: state
 * 'pitch', the creator's role is the trade. Accepting turns it into a normal Co-op quest.
 *   post meta _q_pitches = id => { id, creator, role, pay, due, note, solos[], at, status }
 *   status: open | accepted | countered | declined | withdrawn | expired
 * The company accepts (the creator joins at that price), counters (the pitch becomes the
 * role's trade, with the creator to answer) or declines. A creator has at most one open
 * trade per quest: an invite, a pitch, or a place on the team.
 *
 * Form actions use the trade_ prefix (Quest_Quests only handles coop_*).
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Trades {

	const MAX_COUNTERS = 3;
	const EXPIRE_DAYS  = 7;
	const MAX_SAMPLES  = 3;
	const MAX_NOTE     = 600;

	/** States in which trades run: recruiting quests, and project pitches. */
	const TRADE_STATES = array( 'recruiting', 'pitch' );

	/** Extra XP for a successful snipe, in percent (wp-admin › Quest Badges › XP settings). */
	public static function snipe_bonus(): int {
		return max( 0, min( 200, (int) get_option( 'quest_snipe_bonus', 25 ) ) );
	}

	/** Was this role won with a snipe? (older roles say 'pitch') */
	public static function is_snipe( array $role ): bool {
		return in_array( $role['origin'] ?? '', array( 'snipe', 'pitch' ), true );
	}

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'handle_forms' ), 6 );
		add_action( 'template_redirect', array( __CLASS__, 'expire_viewed' ), 5 );
		add_action( 'quest_daily', array( __CLASS__, 'expire_all' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
	}

	/** wp-admin › Quest Badges › XP settings: the snipe bonus. */
	public static function admin_menu(): void {
		add_submenu_page( 'quest-badges', __( 'XP settings', 'quest-core' ), __( 'XP settings', 'quest-core' ), 'manage_options', 'quest-xp', array( __CLASS__, 'settings_page' ) );
	}

	public static function register_settings(): void {
		register_setting( 'quest_xp', 'quest_snipe_bonus', array( 'type' => 'integer', 'default' => 25, 'sanitize_callback' => fn( $v ) => max( 0, min( 200, absint( $v ) ) ) ) );
	}

	public static function settings_page(): void {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'XP settings', 'quest-core' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'quest_xp' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="quest_snipe_bonus"><?php esc_html_e( 'Snipe bonus', 'quest-core' ); ?></label></th>
						<td><input type="number" min="0" max="200" step="1" id="quest_snipe_bonus" name="quest_snipe_bonus" value="<?php echo esc_attr( (string) self::snipe_bonus() ); ?>" class="small-text"> %
							<p class="description"><?php esc_html_e( 'Extra XP a creator earns at the end of a Co-op quest when they won their role with a snipe.', 'quest-core' ); ?></p></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * The offers of an invited role. Invites made before trades existed get the role's
	 * terms as the company's opening offer.
	 */
	public static function offers( array $role ): array {
		$offers = isset( $role['offers'] ) && is_array( $role['offers'] ) ? array_values( $role['offers'] ) : array();
		if ( ! $offers && 'invited' === ( $role['status'] ?? '' ) ) {
			$offers[] = array( 'by' => 'company', 'pay' => (int) $role['pay'], 'due' => '', 'note' => '', 'at' => (string) ( $role['since'] ?? '' ) );
		}
		return $offers;
	}

	/** The offer on the table, or null. */
	public static function current( array $role ): ?array {
		$offers = self::offers( $role );
		return $offers ? end( $offers ) : null;
	}

	/** Whose move it is on an invited role: company or creator. */
	public static function turn( array $role ): string {
		$cur = self::current( $role );
		return $cur && 'creator' === $cur['by'] ? 'company' : 'creator';
	}

	/** Counters a side has used (the opening offer doesn't count). */
	public static function counters_used( array $role, string $side ): int {
		$offers = self::offers( $role );
		array_shift( $offers );
		return count( array_filter( $offers, fn( $o ) => $side === $o['by'] ) );
	}

	public static function counters_left( array $role, string $side ): int {
		return max( 0, self::MAX_COUNTERS - self::counters_used( $role, $side ) );
	}

	/** When the offer on the table expires (UTC timestamp), or 0. */
	public static function expires_at( array $offer ): int {
		$t = $offer['at'] ? strtotime( $offer['at'] . ' UTC' ) : 0;
		return $t ? $t + self::EXPIRE_DAYS * DAY_IN_SECONDS : 0;
	}

	/** @return array<string, array> pitch id => pitch */
	public static function pitches( int $quest_id ): array {
		$p = get_post_meta( $quest_id, '_q_pitches', true );
		return is_array( $p ) ? $p : array();
	}

	/** @return array<string, array> open pitches, newest first, optionally for one role */
	public static function open_pitches( int $quest_id, string $rid = '' ): array {
		$out = array_filter( self::pitches( $quest_id ), fn( $p ) => 'open' === $p['status'] && ( '' === $rid || $rid === $p['role'] ) );
		uasort( $out, fn( $a, $b ) => strcmp( $b['at'], $a['at'] ) );
		return $out;
	}

	/** The creator's open pitch on this quest, or null. */
	public static function pitch_of( int $quest_id, int $creator_id ): ?array {
		foreach ( self::pitches( $quest_id ) as $p ) {
			if ( (int) $p['creator'] === $creator_id && 'open' === $p['status'] ) {
				return $p;
			}
		}
		return null;
	}

	/** The creator's latest closed snipe on this quest (taken, declined, expired), or null. */
	public static function last_closed_snipe( int $quest_id, int $creator_id ): ?array {
		$out = null;
		foreach ( self::pitches( $quest_id ) as $p ) {
			if ( (int) $p['creator'] === $creator_id && in_array( $p['status'], array( 'taken', 'declined', 'expired' ), true ) && ( ! $out || $p['at'] > $out['at'] ) ) {
				$out = $p;
			}
		}
		return $out;
	}

	/** Why a creator can't pitch for a role right now, or '' when they can. */
	public static function cannot_pitch( int $quest_id, string $rid, int $creator_id ): string {
		$roles = Quest_Quests::roles( $quest_id );
		if ( 'creator' !== Quest_Accounts::role_of( $creator_id ) ) {
			return __( 'Only creators can snipe roles.', 'quest-core' );
		}
		if ( 'recruiting' !== Quest_Quests::state( $quest_id ) || ! Quest_Quests::is_open( $quest_id ) ) {
			return __( 'This quest isn’t open to snipes.', 'quest-core' );
		}
		if ( ! isset( $roles[ $rid ] ) || 'open' !== $roles[ $rid ]['status'] ) {
			return __( 'This role is no longer open.', 'quest-core' );
		}
		if ( null !== Quest_Quests::role_of( $quest_id, $creator_id ) ) {
			return __( 'You are already on this quest.', 'quest-core' );
		}
		if ( self::pitch_of( $quest_id, $creator_id ) ) {
			return __( 'You already sniped a role on this quest. Withdraw it first to snipe another one.', 'quest-core' );
		}
		return '';
	}

	/** Trades waiting for this member on one quest (for the header counter). */
	public static function waiting( int $quest_id, int $user_id ): int {
		if ( ! in_array( Quest_Quests::state( $quest_id ), self::TRADE_STATES, true ) ) {
			return 0;
		}
		$n = 0;
		if ( Quest_Quests::is_company( $quest_id, $user_id ) ) {
			foreach ( Quest_Quests::roles( $quest_id ) as $r ) {
				$n += ( 'invited' === $r['status'] && 'company' === self::turn( $r ) ) ? 1 : 0;
			}
			$n += count( self::open_pitches( $quest_id ) );
			return $n;
		}
		$mine = Quest_Quests::role_of( $quest_id, $user_id );
		return ( $mine && 'invited' === $mine['status'] && 'creator' === self::turn( $mine ) ) ? 1 : 0;
	}

	/* ------------------------------------------------------------------ */
	/* Writing                                                             */
	/* ------------------------------------------------------------------ */

	/** Clean a typed offer: pay (TND text) and optional date. */
	public static function parse_offer( string $pay_raw, string $due_raw, string $note ) {
		$pay = Quest_Quests::parse_tnd( $pay_raw );
		if ( $pay <= 0 ) {
			return new WP_Error( 'trade_pay', __( 'Type the pay in TND, for example 450 or 450.500.', 'quest-core' ) );
		}
		$due = '';
		if ( '' !== trim( $due_raw ) ) {
			$d = DateTimeImmutable::createFromFormat( '!Y-m-d', trim( $due_raw ), wp_timezone() );
			if ( ! $d || $d->format( 'Y-m-d' ) !== trim( $due_raw ) ) {
				return new WP_Error( 'trade_due', __( 'Pick a valid date.', 'quest-core' ) );
			}
			if ( $d->format( 'Y-m-d' ) < Quest_Availability::today() ) {
				return new WP_Error( 'trade_due', __( 'Pick a date that is not in the past.', 'quest-core' ) );
			}
			$due = $d->format( 'Y-m-d' );
		}
		return array( 'pay' => $pay, 'due' => $due, 'note' => mb_substr( trim( $note ), 0, self::MAX_NOTE ) );
	}

	/** Who is acting on a role's trade: company, creator, or '' (not part of it). */
	private static function side( int $quest_id, array $role, int $user_id ): string {
		if ( Quest_Quests::is_company( $quest_id, $user_id ) ) {
			return 'company';
		}
		return (int) $role['creator'] === $user_id ? 'creator' : '';
	}

	/** Shared checks for answering a trade. @return array|WP_Error [roles, role, side] */
	private static function open_trade( int $quest_id, string $rid, int $user_id, bool $must_be_turn = true ) {
		$roles = Quest_Quests::roles( $quest_id );
		if ( ! in_array( Quest_Quests::state( $quest_id ), self::TRADE_STATES, true ) || ! isset( $roles[ $rid ] ) || 'invited' !== $roles[ $rid ]['status'] ) {
			return new WP_Error( 'trade_closed', __( 'This offer is no longer open.', 'quest-core' ) );
		}
		$side = self::side( $quest_id, $roles[ $rid ], $user_id );
		if ( '' === $side ) {
			return new WP_Error( 'trade_denied', __( 'This offer isn’t yours to answer.', 'quest-core' ) );
		}
		if ( $must_be_turn && self::turn( $roles[ $rid ] ) !== $side ) {
			return new WP_Error( 'trade_turn', __( 'Waiting for the other side to answer.', 'quest-core' ) );
		}
		return array( $roles, $roles[ $rid ], $side );
	}

	/** Counter the offer on the table. */
	public static function counter( int $quest_id, string $rid, int $user_id, array $offer ) {
		$t = self::open_trade( $quest_id, $rid, $user_id );
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		[ $roles, $role, $side ] = $t;
		if ( self::counters_left( $role, $side ) < 1 ) {
			return new WP_Error( 'trade_limit', __( 'You have used your counter-offers. Accept or decline this one.', 'quest-core' ) );
		}
		$offers   = self::offers( $role );
		$offers[] = array( 'by' => $side, 'pay' => $offer['pay'], 'due' => $offer['due'], 'note' => $offer['note'], 'at' => current_time( 'mysql', true ) );
		$roles[ $rid ]['offers'] = $offers;
		Quest_Quests::save_roles( $quest_id, $roles );
		$who = 'company' === $side ? Quest_Quests::name( Quest_Quests::company( $quest_id ) ) : Quest_Quests::name( (int) $role['creator'] );
		/* translators: 1: who, 2: role, 3: pay */
		Quest_Quests::add_log( $quest_id, $user_id, sprintf( __( '%1$s countered for %2$s: %3$s.', 'quest-core' ), $who, $role['title'], Quest_Finances::money( $offer['pay'] ) ) );
		Quest_Notify::send( 'company' === $side ? (int) $role['creator'] : Quest_Quests::company( $quest_id ), 'trade_counter', $quest_id, $user_id, Quest_Notify::role_data( $role, $offer ) );
		return true;
	}

	/** Accept the offer on the table: the creator joins the team on those terms. */
	public static function accept( int $quest_id, string $rid, int $user_id ) {
		$t = self::open_trade( $quest_id, $rid, $user_id );
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		[ $roles, $role, $side ] = $t;
		$cur     = self::current( $role );
		$creator = (int) $role['creator'];
		$roles[ $rid ] = array_merge( $role, array(
			'pay'    => (int) $cur['pay'],
			'due'    => (string) $cur['due'],
			'status' => 'accepted',
			'since'  => current_time( 'mysql', true ),
		) );
		Quest_Quests::save_roles( $quest_id, $roles );
		/* translators: 1: creator, 2: role, 3: pay */
		Quest_Quests::add_log( $quest_id, $user_id, sprintf( __( 'Deal: %1$s joins as %2$s for %3$s.', 'quest-core' ), Quest_Quests::name( $creator ), $role['title'], Quest_Finances::money( (int) $cur['pay'] ) ) );
		if ( $cur['due'] && $cur['due'] > Quest_Quests::deadline( $quest_id ) ) {
			update_post_meta( $quest_id, '_q_deadline', $cur['due'] );
			/* translators: %s: date */
			Quest_Quests::add_log( $quest_id, $user_id, sprintf( __( 'The deadline moved to %s, as agreed in the deal.', 'quest-core' ), wp_date( 'j M Y', strtotime( $cur['due'] . ' 12:00' ) ) ) );
		}
		Quest_Notify::send( 'company' === $side ? $creator : Quest_Quests::company( $quest_id ), 'trade_accept', $quest_id, $user_id, Quest_Notify::role_data( $role ) );
		self::close_pitches( $quest_id, $rid, $creator );
		self::count_deal( $creator, $roles[ $rid ] );
		if ( 'pitch' === Quest_Quests::state( $quest_id ) ) {
			Quest_Pitches::accepted( $quest_id, $user_id );
		}
		return true;
	}

	/** Badge counters when a creator joins through a trade. */
	private static function count_deal( int $creator, array $role ): void {
		if ( count( self::offers( $role ) ) > 1 ) {
			Quest_Badges::bump( $creator, 'deals' ); // closed after a counter-offer
		}
		if ( self::is_snipe( $role ) ) {
			Quest_Badges::bump( $creator, 'snipes' );
		}
	}

	/** End the trade: the creator declines, or the company withdraws. The role opens again. */
	public static function decline( int $quest_id, string $rid, int $user_id ) {
		$t = self::open_trade( $quest_id, $rid, $user_id, false );
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		[ $roles, $role, $side ] = $t;
		$creator = (int) $role['creator'];
		if ( 'pitch' === Quest_Quests::state( $quest_id ) ) {
			return Quest_Pitches::declined( $quest_id, $user_id, $side );
		}
		Quest_Notify::send( 'creator' === $side ? Quest_Quests::company( $quest_id ) : $creator, 'creator' === $side ? 'trade_decline' : 'trade_withdraw', $quest_id, $user_id, Quest_Notify::role_data( $role ) );
		$roles[ $rid ] = self::reopen( $role );
		Quest_Quests::save_roles( $quest_id, $roles );
		$text = 'creator' === $side
			/* translators: 1: creator, 2: role */
			? sprintf( __( '%1$s declined the role %2$s.', 'quest-core' ), Quest_Quests::name( $creator ), $role['title'] )
			/* translators: 1: creator, 2: role */
			: sprintf( __( 'The offer to %1$s for %2$s was withdrawn.', 'quest-core' ), Quest_Quests::name( $creator ), $role['title'] );
		Quest_Quests::add_log( $quest_id, $user_id, $text );
		return true;
	}

	/** A role back to open, with the trade cleared. */
	private static function reopen( array $role ): array {
		unset( $role['offers'], $role['origin'] );
		return array_merge( $role, array( 'creator' => 0, 'status' => 'open', 'since' => '' ) );
	}

	/** A creator pitches for an open role. */
	public static function pitch( int $quest_id, string $rid, int $creator_id, array $offer, array $solos ) {
		$why = self::cannot_pitch( $quest_id, $rid, $creator_id );
		if ( '' !== $why ) {
			return new WP_Error( 'trade_pitch', $why );
		}
		if ( mb_strlen( $offer['note'] ) < 10 ) {
			return new WP_Error( 'trade_pitch', __( 'Write a short message (at least 10 characters): why you, and how you would do it.', 'quest-core' ) );
		}
		$own   = wp_list_pluck( Quest_Solo::for_creator( $creator_id, 60 ), 'ID' );
		$solos = array_slice( array_values( array_intersect( array_map( 'intval', $solos ), array_map( 'intval', $own ) ) ), 0, self::MAX_SAMPLES );
		$roles = Quest_Quests::roles( $quest_id );
		$all   = self::pitches( $quest_id );
		$pid   = 'p' . strtolower( wp_generate_password( 8, false ) );
		$all[ $pid ] = array(
			'id'      => $pid,
			'creator' => $creator_id,
			'role'    => $rid,
			'pay'     => $offer['pay'],
			'due'     => $offer['due'],
			'note'    => $offer['note'],
			'solos'   => $solos,
			'at'      => current_time( 'mysql', true ),
			'status'  => 'open',
		);
		update_post_meta( $quest_id, '_q_pitches', $all );
		/* translators: 1: creator, 2: role */
		Quest_Quests::add_log( $quest_id, $creator_id, sprintf( __( '%1$s sniped the role %2$s.', 'quest-core' ), Quest_Quests::name( $creator_id ), $roles[ $rid ]['title'] ) );
		Quest_Notify::send( Quest_Quests::company( $quest_id ), 'snipe_new', $quest_id, $creator_id, Quest_Notify::role_data( $roles[ $rid ], $offer ) );
		return true;
	}

	/** The creator takes back their open pitch. */
	public static function withdraw_pitch( int $quest_id, string $pid, int $creator_id ) {
		$all = self::pitches( $quest_id );
		if ( ! isset( $all[ $pid ] ) || (int) $all[ $pid ]['creator'] !== $creator_id || 'open' !== $all[ $pid ]['status'] ) {
			return new WP_Error( 'trade_pitch', __( 'This snipe is no longer open.', 'quest-core' ) );
		}
		$all[ $pid ]['status'] = 'withdrawn';
		update_post_meta( $quest_id, '_q_pitches', $all );
		return true;
	}

	/**
	 * The company answers a pitch: accept, counter (with $offer) or decline.
	 */
	public static function answer_pitch( int $quest_id, string $pid, int $user_id, string $do, ?array $offer = null ) {
		$all = self::pitches( $quest_id );
		if ( ! Quest_Quests::is_company( $quest_id, $user_id ) ) {
			return new WP_Error( 'trade_denied', __( 'Only the company answers snipes.', 'quest-core' ) );
		}
		if ( ! isset( $all[ $pid ] ) || 'open' !== $all[ $pid ]['status'] || 'recruiting' !== Quest_Quests::state( $quest_id ) ) {
			return new WP_Error( 'trade_pitch', __( 'This snipe is no longer open.', 'quest-core' ) );
		}
		$p       = $all[ $pid ];
		$creator = (int) $p['creator'];
		$roles   = Quest_Quests::roles( $quest_id );
		$rid     = (string) $p['role'];

		if ( 'decline' === $do ) {
			$all[ $pid ]['status'] = 'declined';
			update_post_meta( $quest_id, '_q_pitches', $all );
			Quest_Notify::send( $creator, 'snipe_decline', $quest_id, $user_id, Quest_Notify::role_data( $roles[ $rid ] ?? array() ) );
			return true;
		}
		if ( ! isset( $roles[ $rid ] ) || 'open' !== $roles[ $rid ]['status'] ) {
			return new WP_Error( 'trade_pitch', __( 'Someone is already on this role. Free it first, or decline the snipe.', 'quest-core' ) );
		}
		if ( null !== Quest_Quests::role_of( $quest_id, $creator ) ) {
			return new WP_Error( 'trade_pitch', __( 'This creator is already on the quest.', 'quest-core' ) );
		}
		$now    = current_time( 'mysql', true );
		$offers = array( array( 'by' => 'creator', 'pay' => (int) $p['pay'], 'due' => (string) $p['due'], 'note' => (string) $p['note'], 'at' => $p['at'] ) );
		if ( 'counter' === $do ) {
			if ( ! $offer ) {
				return new WP_Error( 'trade_pay', __( 'Type your counter-offer.', 'quest-core' ) );
			}
			$offers[]      = array( 'by' => 'company', 'pay' => $offer['pay'], 'due' => $offer['due'], 'note' => $offer['note'], 'at' => $now );
			$roles[ $rid ] = array_merge( $roles[ $rid ], array( 'creator' => $creator, 'status' => 'invited', 'since' => $now, 'offers' => $offers, 'origin' => 'snipe' ) );
			$all[ $pid ]['status'] = 'countered';
			/* translators: 1: creator, 2: role, 3: pay */
			$log = sprintf( __( 'Snipe confirmed: counter-offer to %1$s for %2$s: %3$s.', 'quest-core' ), Quest_Quests::name( $creator ), $roles[ $rid ]['title'], Quest_Finances::money( $offer['pay'] ) );
		} else {
			$roles[ $rid ] = array_merge( $roles[ $rid ], array( 'creator' => $creator, 'status' => 'accepted', 'since' => $now, 'pay' => (int) $p['pay'], 'due' => (string) $p['due'], 'offers' => $offers, 'origin' => 'snipe' ) );
			$all[ $pid ]['status'] = 'accepted';
			/* translators: 1: creator, 2: role, 3: pay */
			$log = sprintf( __( 'Snipe accepted: %1$s joins as %2$s for %3$s.', 'quest-core' ), Quest_Quests::name( $creator ), $roles[ $rid ]['title'], Quest_Finances::money( (int) $p['pay'] ) );
		}
		update_post_meta( $quest_id, '_q_pitches', $all );
		Quest_Quests::save_roles( $quest_id, $roles );
		Quest_Quests::add_log( $quest_id, $user_id, $log );
		Quest_Notify::send( $creator, 'counter' === $do ? 'snipe_counter' : 'snipe_accept', $quest_id, $user_id, Quest_Notify::role_data( $roles[ $rid ], 'counter' === $do ? $offer : null ) );
		self::close_pitches( $quest_id, $rid, $creator ); // the other snipers: role taken
		if ( 'accept' === $do ) {
			Quest_Badges::bump( $creator, 'snipes' );
			if ( $p['due'] && $p['due'] > Quest_Quests::deadline( $quest_id ) ) {
				update_post_meta( $quest_id, '_q_deadline', $p['due'] );
				/* translators: %s: date */
				Quest_Quests::add_log( $quest_id, $user_id, sprintf( __( 'The deadline moved to %s, as agreed in the deal.', 'quest-core' ), wp_date( 'j M Y', strtotime( $p['due'] . ' 12:00' ) ) ) );
			}
		}
		return true;
	}

	/** Once a role is filled or confirmed, its other open snipes are marked 'taken'. */
	private static function close_pitches( int $quest_id, string $rid, int $joined ): void {
		$all     = self::pitches( $quest_id );
		$changed = false;
		foreach ( $all as $pid => $p ) {
			if ( 'open' === $p['status'] && ( $rid === $p['role'] || (int) $p['creator'] === $joined ) ) {
				$all[ $pid ]['status'] = (int) $p['creator'] === $joined ? 'accepted' : 'taken';
				$changed               = true;
				if ( 'taken' === $all[ $pid ]['status'] ) {
					$roles = $roles ?? Quest_Quests::roles( $quest_id );
					Quest_Notify::send( (int) $p['creator'], 'snipe_taken', $quest_id, 0, Quest_Notify::role_data( $roles[ $rid ] ?? array() ) );
				}
			}
		}
		if ( $changed ) {
			update_post_meta( $quest_id, '_q_pitches', $all );
		}
	}

	/** Offers and pitches nobody answered for EXPIRE_DAYS. */
	public static function expire( int $quest_id ): void {
		$state = Quest_Quests::state( $quest_id );
		if ( 'pitch' === $state ) {
			Quest_Pitches::expire( $quest_id );
			return;
		}
		if ( 'recruiting' !== $state ) {
			return;
		}
		$now     = time();
		$roles   = Quest_Quests::roles( $quest_id );
		$changed = false;
		foreach ( $roles as $rid => $role ) {
			if ( 'invited' !== $role['status'] ) {
				continue;
			}
			$cur = self::current( $role );
			$end = $cur ? self::expires_at( $cur ) : 0;
			if ( $end && $end < $now ) {
				/* translators: 1: creator, 2: role */
				Quest_Quests::add_log( $quest_id, 0, sprintf( __( 'The offer to %1$s for %2$s expired after 7 days. The role is open again.', 'quest-core' ), Quest_Quests::name( (int) $role['creator'] ), $role['title'] ) );
				Quest_Notify::send_many( array( (int) $role['creator'], Quest_Quests::company( $quest_id ) ), 'trade_expired', $quest_id, 0, Quest_Notify::role_data( $role ) );
				$roles[ $rid ] = self::reopen( $role );
				$changed       = true;
			}
		}
		if ( $changed ) {
			Quest_Quests::save_roles( $quest_id, $roles );
		}
		$all = self::pitches( $quest_id );
		$pch = false;
		foreach ( $all as $pid => $p ) {
			if ( 'open' === $p['status'] && strtotime( $p['at'] . ' UTC' ) + self::EXPIRE_DAYS * DAY_IN_SECONDS < $now ) {
				$all[ $pid ]['status'] = 'expired';
				$pch                   = true;
			}
		}
		if ( $pch ) {
			update_post_meta( $quest_id, '_q_pitches', $all );
		}
	}

	public static function expire_viewed(): void {
		$post = get_query_var( 'quest_view' ) ? Quest_Quests::viewed() : null;
		if ( $post ) {
			self::expire( $post->ID );
		}
	}

	public static function expire_all(): void {
		$ids = get_posts( array(
			'post_type'      => Quest_Quests::POST_TYPE,
			'post_status'    => 'any',
			'posts_per_page' => 500,
			'fields'         => 'ids',
			'meta_query'     => array( array( 'key' => '_q_state', 'value' => self::TRADE_STATES, 'compare' => 'IN' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		) );
		foreach ( $ids as $id ) {
			self::expire( (int) $id );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Forms                                                               */
	/* ------------------------------------------------------------------ */

	public static function handle_forms(): void {
		$action = isset( $_POST['quest_action'] ) ? sanitize_key( wp_unslash( $_POST['quest_action'] ) ) : '';
		if ( ! str_starts_with( $action, 'trade_' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return;
		}
		$id  = absint( $_POST['quest_id'] ?? 0 );
		$uid = get_current_user_id();
		if ( ! $uid || ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_' . $action ) || ! Quest_Quests::get( $id ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}
		if ( ! Quest_Quests::can_view( $id, $uid ) ) {
			wp_die( esc_html__( 'This quest is not available.', 'quest-core' ) );
		}
		self::expire( $id );
		$rid   = Quest_Quests::clean_rid( (string) wp_unslash( $_POST['role'] ?? '' ) );
		$pid   = Quest_Quests::clean_rid( (string) wp_unslash( $_POST['pitch'] ?? '' ) );
		$offer = fn() => self::parse_offer(
			sanitize_text_field( wp_unslash( $_POST['pay'] ?? '' ) ),
			sanitize_text_field( wp_unslash( $_POST['due'] ?? '' ) ),
			sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) )
		);
		$done   = '';
		$anchor = 'trades';

		switch ( $action ) {
			case 'trade_accept':
				$result = self::accept( $id, $rid, $uid );
				$done   = Quest_Quests::is_company( $id, $uid ) ? __( 'Deal. The creator is on the team.', 'quest-core' ) : __( 'Deal. You joined the team and the days are booked on your calendar.', 'quest-core' );
				break;
			case 'trade_counter':
				$o      = $offer();
				$result = is_wp_error( $o ) ? $o : self::counter( $id, $rid, $uid, $o );
				$done   = __( 'Counter-offer sent. The other side has 7 days to answer.', 'quest-core' );
				break;
			case 'trade_decline':
				$result = self::decline( $id, $rid, $uid );
				$done   = Quest_Quests::is_company( $id, $uid ) ? __( 'Offer withdrawn. The role is open again.', 'quest-core' ) : __( 'Offer declined.', 'quest-core' );
				break;
			case 'trade_pitch':
				$o      = $offer();
				$result = is_wp_error( $o ) ? $o : self::pitch( $id, $rid, $uid, $o, (array) wp_unslash( $_POST['solos'] ?? array() ) );
				$done   = __( 'Snipe sent. The company has 7 days to confirm you.', 'quest-core' );
				break;
			case 'trade_pitch_withdraw':
				$result = self::withdraw_pitch( $id, $pid, $uid );
				$done   = __( 'Snipe withdrawn.', 'quest-core' );
				break;
			case 'trade_pitch_answer':
				$do     = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
				$do     = in_array( $do, array( 'accept', 'counter', 'decline' ), true ) ? $do : 'decline';
				$o      = 'counter' === $do ? $offer() : null;
				$result = is_wp_error( $o ) ? $o : self::answer_pitch( $id, $pid, $uid, $do, $o );
				$done   = array(
					'accept'  => __( 'Snipe accepted. The creator is on the team.', 'quest-core' ),
					'counter' => __( 'Snipe confirmed with a counter-offer. The creator has 7 days to answer.', 'quest-core' ),
					'decline' => __( 'Snipe declined.', 'quest-core' ),
				)[ $do ];
				break;
			default:
				$result = new WP_Error( 'trade_denied', __( 'You can’t do that on this quest.', 'quest-core' ) );
		}
		Quest_Profiles::notice( is_wp_error( $result ) ? 'error' : 'success', is_wp_error( $result ) ? $result->get_error_message() : $done );
		wp_safe_redirect( Quest_Quests::url( $id ) . '#' . $anchor );
		exit;
	}
}
