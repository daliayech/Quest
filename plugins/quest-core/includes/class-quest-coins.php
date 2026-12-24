<?php
/**
 * Coins: one wallet per member, filled by buying (a test button until Konnect is live),
 * by real work, and for free by being active (login streak, daily and weekly missions,
 * one-time first steps). Coins pay for visibility boosts (Quest_Boosts) and Co-pilot messages.
 *
 * The Finances ledger is the wallet: every coin movement is a row written with
 * Quest_Finances::record(), and the balance is the sum of those rows. Earned coins are
 * spent before bought ones. Each payment has a unique key (the row's reference), so the same
 * reward is never paid twice.
 *
 * Every number lives in the "quest_coins" option and can be changed under Quest Coins in wp-admin.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Coins {

	const QUERY_VAR = 'quest_coins';
	const OPTION    = 'quest_coins';
	const DAY_META  = 'quest_coin_day';
	const WEEK_META = 'quest_coin_week';
	const STREAK    = 'quest_coin_streak';
	const SEEN      = 'quest_coin_seen';
	const FROZEN    = 'quest_coins_frozen';
	const BASELINE  = 'quest_coin_badges';

	/** Members whose badges or profile may have changed in this request (checked on shutdown). */
	private static array $dirty = array();

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( self::QUERY_VAR ) ) );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ), 20 );
		add_action( 'init', array( __CLASS__, 'daily_visit' ), 40 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_form' ), 2 ); // Members can't reach wp-admin, so forms post to /coins/.
		add_action( 'wp_ajax_quest_tutorial_done', array( __CLASS__, 'ajax_tutorial_done' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_quest_coins_admin', array( __CLASS__, 'admin_save' ) );
		add_filter( 'quest_copilot_can_buy', '__return_true' );

		// Coins from work and progress.
		add_action( 'quest_level_up', array( __CLASS__, 'on_level_up' ), 10, 3 );
		add_action( 'quest_rank_changed', array( __CLASS__, 'on_rank_changed' ), 10, 4 );
		add_action( 'quest_completed', array( __CLASS__, 'on_quest_completed' ) );
		add_action( 'quest_order_completed', array( __CLASS__, 'on_order_completed' ) );
		add_action( 'quest_leaderboards_rebuilt', array( __CLASS__, 'on_leaderboards' ) );
		add_action( 'quest_solo_posted', array( __CLASS__, 'on_solo_posted' ), 10, 2 );
		add_action( 'quest_published', array( __CLASS__, 'on_quest_published' ), 10, 2 );
		add_action( 'quest_refunded', array( __CLASS__, 'on_quest_refunded' ) );
		add_action( 'quest_order_refunded', array( __CLASS__, 'on_order_refunded' ) );
		add_action( 'quest_share_undone', array( __CLASS__, 'on_share_undone' ) );

		// Activity: alerts tell us most of what members do; a few places fire quest_activity directly.
		add_action( 'quest_event', array( __CLASS__, 'on_event' ), 10, 5 );
		add_action( 'quest_activity', array( __CLASS__, 'activity' ), 10, 5 );

		// Badges and the full profile are checked once at the end of a request that changed them.
		add_action( 'added_user_meta', array( __CLASS__, 'on_meta' ), 10, 3 );
		add_action( 'updated_user_meta', array( __CLASS__, 'on_meta' ), 10, 3 );
		add_action( 'shutdown', array( __CLASS__, 'check_dirty' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Settings                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Every number, with its label and group, as wp-admin shows it.
	 *
	 * @return array<string, array{0:string, 1:int, 2:string}> key => [label, default, group]
	 */
	public static function fields(): array {
		return array(
			'pack1_tnd' => array( __( 'Starter pack: price (TND)', 'quest-core' ), 5, 'packs' ),
			'pack1'     => array( __( 'Starter pack: coins', 'quest-core' ), 50, 'packs' ),
			'pack2_tnd' => array( __( 'Small pack: price (TND)', 'quest-core' ), 10, 'packs' ),
			'pack2'     => array( __( 'Small pack: coins', 'quest-core' ), 110, 'packs' ),
			'pack3_tnd' => array( __( 'Medium pack: price (TND)', 'quest-core' ), 25, 'packs' ),
			'pack3'     => array( __( 'Medium pack: coins', 'quest-core' ), 300, 'packs' ),
			'pack4_tnd' => array( __( 'Large pack: price (TND)', 'quest-core' ), 50, 'packs' ),
			'pack4'     => array( __( 'Large pack: coins', 'quest-core' ), 650, 'packs' ),
			'pack5_tnd' => array( __( 'Studio pack: price (TND)', 'quest-core' ), 100, 'packs' ),
			'pack5'     => array( __( 'Studio pack: coins', 'quest-core' ), 1400, 'packs' ),

			'coop_per'     => array( __( 'Co-op creator: TND of pay per coin', 'quest-core' ), 10, 'work' ),
			'coop_min'     => array( __( 'Co-op creator: least coins', 'quest-core' ), 20, 'work' ),
			'coop_max'     => array( __( 'Co-op creator: most coins', 'quest-core' ), 300, 'work' ),
			'coop_good'    => array( __( 'Co-op review of 16/20 or more: bonus', 'quest-core' ), 20, 'work' ),
			'coop_perfect' => array( __( 'Co-op review of 20/20: bonus', 'quest-core' ), 50, 'work' ),
			'company_per'  => array( __( 'Co-op company: TND spent per coin', 'quest-core' ), 25, 'work' ),
			'company_min'  => array( __( 'Co-op company: least coins', 'quest-core' ), 10, 'work' ),
			'company_max'  => array( __( 'Co-op company: most coins', 'quest-core' ), 150, 'work' ),
			'snipe'        => array( __( 'Snipe confirmed', 'quest-core' ), 10, 'work' ),
			'seller_per'   => array( __( 'Order seller: TND per coin', 'quest-core' ), 20, 'work' ),
			'seller_min'   => array( __( 'Order seller: least coins', 'quest-core' ), 5, 'work' ),
			'seller_max'   => array( __( 'Order seller: most coins', 'quest-core' ), 100, 'work' ),
			'buyer_per'    => array( __( 'Order buyer: TND per coin', 'quest-core' ), 50, 'work' ),
			'buyer_max'    => array( __( 'Order buyer: most coins', 'quest-core' ), 30, 'work' ),
			'solo_post'    => array( __( 'Solo quest posted (first of the day)', 'quest-core' ), 3, 'work' ),
			'solo_review'  => array( __( 'Review received on a Solo quest', 'quest-core' ), 1, 'work' ),
			'solo_rev_max' => array( __( 'Most review coins per Solo quest', 'quest-core' ), 15, 'work' ),
			'level_every'  => array( __( 'Level-up coins: every how many levels', 'quest-core' ), 10, 'work' ),
			'level_coins'  => array( __( 'Level-up coins: coins each time', 'quest-core' ), 100, 'work' ),
			'badge'        => array( __( 'Badge unlocked (ladder step)', 'quest-core' ), 5, 'work' ),
			'badge_unique' => array( __( 'Unique top-3 badge unlocked', 'quest-core' ), 25, 'work' ),
			'lb1'          => array( __( 'Leaderboard: first time number 1', 'quest-core' ), 2000, 'work' ),
			'lb2'          => array( __( 'Leaderboard: first time number 2', 'quest-core' ), 1000, 'work' ),
			'lb3'          => array( __( 'Leaderboard: first time number 3', 'quest-core' ), 500, 'work' ),
			'lb_min'       => array( __( 'Leaderboard: ranked creators a board needs before it pays coins', 'quest-core' ), 10, 'work' ),
			'rank_bronze'      => array( __( 'Rank promotion: Bronze', 'quest-core' ), 50, 'work' ),
			'rank_silver'      => array( __( 'Rank promotion: Silver', 'quest-core' ), 100, 'work' ),
			'rank_gold'        => array( __( 'Rank promotion: Gold', 'quest-core' ), 150, 'work' ),
			'rank_platinum'    => array( __( 'Rank promotion: Platinum', 'quest-core' ), 250, 'work' ),
			'rank_diamond'     => array( __( 'Rank promotion: Diamond', 'quest-core' ), 400, 'work' ),
			'rank_master'      => array( __( 'Rank promotion: Master', 'quest-core' ), 600, 'work' ),
			'rank_grandmaster' => array( __( 'Rank promotion: Grandmaster', 'quest-core' ), 1000, 'work' ),

			'streak1' => array( __( 'Login streak: day 1', 'quest-core' ), 2, 'free' ),
			'streak2' => array( __( 'Login streak: day 2', 'quest-core' ), 2, 'free' ),
			'streak3' => array( __( 'Login streak: day 3', 'quest-core' ), 3, 'free' ),
			'streak4' => array( __( 'Login streak: day 4', 'quest-core' ), 3, 'free' ),
			'streak5' => array( __( 'Login streak: day 5', 'quest-core' ), 4, 'free' ),
			'streak6' => array( __( 'Login streak: day 6', 'quest-core' ), 4, 'free' ),
			'streak7' => array( __( 'Login streak: day 7 (weekly chest)', 'quest-core' ), 10, 'free' ),
			'm_like'     => array( __( 'Mission: like 5 posts or Solo quests', 'quest-core' ), 2, 'free' ),
			'm_comment'  => array( __( 'Mission: write 2 comments', 'quest-core' ), 3, 'free' ),
			'm_score'    => array( __( 'Mission: score a Solo quest with a comment', 'quest-core' ), 3, 'free' ),
			'm_follow'   => array( __( 'Mission: follow someone new', 'quest-core' ), 2, 'free' ),
			'm_share'    => array( __( 'Mission: share a post on your feed', 'quest-core' ), 2, 'free' ),
			'm_calendar' => array( __( 'Mission: update your calendar', 'quest-core' ), 2, 'free' ),
			'm_pitch'    => array( __( 'Mission: send a pitch or a snipe', 'quest-core' ), 3, 'free' ),
			'm_trade'    => array( __( 'Mission: reply to a trade offer', 'quest-core' ), 2, 'free' ),
			'm_save'     => array( __( 'Mission: save 3 posts or services', 'quest-core' ), 2, 'free' ),
			'm_browse'   => array( __( 'Mission: browse 3 Showcase categories', 'quest-core' ), 2, 'free' ),
			'all_done'   => array( __( 'All 3 daily missions done: bonus', 'quest-core' ), 5, 'free' ),
			'w_solo'     => array( __( 'Weekly: post a Solo quest', 'quest-core' ), 10, 'free' ),
			'w_score5'   => array( __( 'Weekly: score 5 Solo quests by different creators', 'quest-core' ), 10, 'free' ),
			'w_login5'   => array( __( 'Weekly: log in on 5 days', 'quest-core' ), 10, 'free' ),
			'w_quest'    => array( __( 'Weekly (companies): post or reopen a quest', 'quest-core' ), 15, 'free' ),
			'cap_day'    => array( __( 'Free coins: most per day', 'quest-core' ), 25, 'free' ),
			'cap_week'   => array( __( 'Free coins: most per week', 'quest-core' ), 120, 'free' ),
			'explorer_pct' => array( __( 'Explorers get this % of streak and mission coins', 'quest-core' ), 50, 'free' ),
			'min_age'    => array( __( 'Account age before activity coins (days)', 'quest-core' ), 3, 'free' ),
			'ring_min'   => array( __( 'Like rings: least interactions in 14 days before checking', 'quest-core' ), 10, 'free' ),
			'ring_share' => array( __( 'Like rings: flag when this % goes to 1 or 2 accounts that do the same back', 'quest-core' ), 80, 'free' ),
			'comment_min' => array( __( 'Shortest comment that counts (characters)', 'quest-core' ), 15, 'free' ),

			'f_tutorial' => array( __( 'First step: finish the tutorial', 'quest-core' ), 10, 'first' ),
			'f_profile'  => array( __( 'First step: fill in every profile section', 'quest-core' ), 30, 'first' ),
			'f_solo'     => array( __( 'First step: post a first Solo quest', 'quest-core' ), 20, 'first' ),
			'f_company'  => array( __( 'First step: company verified', 'quest-core' ), 50, 'first' ),
			'f_audience' => array( __( 'First step: audience kit verified', 'quest-core' ), 50, 'first' ),
			'f_coop'     => array( __( 'First step: complete a first Co-op quest', 'quest-core' ), 50, 'first' ),
			'ref_coins'  => array( __( 'Invite a friend: coins when they finish a first quest or order', 'quest-core' ), 50, 'first' ),
			'ref_max'    => array( __( 'Invite a friend: most friends rewarded', 'quest-core' ), 10, 'first' ),

			'copilot_coins' => array( __( 'Co-pilot pack: price in coins (messages are set under Co-pilot)', 'quest-core' ), 10, 'spend' ),
		);
	}

	public static function groups(): array {
		return array(
			'packs' => __( 'Coin packs (test buying until Konnect is live)', 'quest-core' ),
			'work'  => __( 'Coins from work and progress (no cap)', 'quest-core' ),
			'free'  => __( 'Free coins from being active', 'quest-core' ),
			'first' => __( 'One-time first steps (outside the caps)', 'quest-core' ),
			'spend' => __( 'Spending', 'quest-core' ),
		);
	}

	public static function get( string $key ): int {
		static $saved = null;
		if ( null === $saved ) {
			$saved = get_option( self::OPTION, array() );
			$saved = is_array( $saved ) ? $saved : array();
		}
		$f = self::fields();
		return isset( $saved[ $key ] ) ? (int) $saved[ $key ] : (int) ( $f[ $key ][1] ?? 0 );
	}

	/** @return array<int, array{name:string, tnd:int, coins:int, bonus:int}> */
	public static function packs(): array {
		$names = array( 1 => _x( 'Starter', 'coin pack', 'quest-core' ), 2 => _x( 'Small', 'coin pack', 'quest-core' ), 3 => _x( 'Medium', 'coin pack', 'quest-core' ), 4 => _x( 'Large', 'coin pack', 'quest-core' ), 5 => _x( 'Studio', 'coin pack', 'quest-core' ) );
		$base  = max( 1, self::get( 'pack1' ) / max( 1, self::get( 'pack1_tnd' ) ) ); // Coins per TND in the smallest pack.
		$out   = array();
		foreach ( $names as $i => $name ) {
			$tnd   = self::get( "pack{$i}_tnd" );
			$coins = self::get( "pack{$i}" );
			if ( $tnd > 0 && $coins > 0 ) {
				$out[ $i ] = array( 'name' => $name, 'tnd' => $tnd, 'coins' => $coins, 'bonus' => (int) round( ( $coins / ( $tnd * $base ) - 1 ) * 100 ) );
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Wallet                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * What a member holds, from the ledger. Earned coins are used first, then bought ones.
	 * Test purchases are kept apart from real money (is_sample) but their coins still count.
	 *
	 * @return array{bought:int, earned:int, balance:int}
	 */
	public static function wallet( int $user_id ): array {
		global $wpdb;
		$t = Quest_Finances::table();
		$r = $wpdb->get_row( $wpdb->prepare( // phpcs:ignore WordPress.DB
			"SELECT
				SUM(CASE WHEN type = 'coin_purchase' AND coins > 0 THEN coins ELSE 0 END) AS bought_in,
				SUM(CASE WHEN type <> 'coin_purchase' AND coins > 0 THEN coins ELSE 0 END) AS earned_in,
				SUM(CASE WHEN coins < 0 THEN -coins ELSE 0 END) AS spent
			FROM {$t} WHERE user_id = %d AND status = 'completed' AND ( is_sample = 0 OR method = 'test' )",
			$user_id
		) );
		$bought = (int) ( $r->bought_in ?? 0 );
		$earned = (int) ( $r->earned_in ?? 0 );
		$spent  = (int) ( $r->spent ?? 0 );
		$e_left = max( 0, $earned - $spent );
		$b_left = max( 0, $bought - max( 0, $spent - $earned ) );
		return array( 'bought' => $b_left, 'earned' => $e_left, 'balance' => $e_left + $b_left );
	}

	public static function balance( int $user_id ): int {
		return self::wallet( $user_id )['balance'];
	}

	public static function has_wallet( int $user_id ): bool {
		return '' !== Quest_Accounts::role_of( $user_id );
	}

	public static function frozen( int $user_id ): bool {
		return (bool) get_user_meta( $user_id, self::FROZEN, true );
	}

	/** Was this reward key paid before? Keys sit in the ledger row's reference. */
	public static function paid( int $user_id, string $key ): bool {
		global $wpdb;
		$t = Quest_Finances::table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE user_id = %d AND reference = %s LIMIT 1", $user_id, self::ref( $key ) ) ); // phpcs:ignore WordPress.DB
	}

	private static function ref( string $key ): string {
		return 'qc:' . substr( $key, 0, 96 );
	}

	/**
	 * Pay coins once for a key. Returns the coins paid (0 if paid before, frozen, or no wallet).
	 *
	 * @param array $a key, coins, description, method (work|free|first|admin|refund), type, object_type, object_id, counterparty_id
	 */
	public static function give( int $user_id, array $a ): int {
		$coins = (int) ( $a['coins'] ?? 0 );
		if ( $coins <= 0 || ! $user_id || ! self::has_wallet( $user_id ) || empty( $a['key'] ) ) {
			return 0;
		}
		if ( self::frozen( $user_id ) && 'admin' !== ( $a['method'] ?? '' ) ) {
			return 0;
		}
		return (int) Quest_XP::locked( 'coins:' . $user_id, function () use ( $user_id, $a, $coins ) {
			if ( self::paid( $user_id, (string) $a['key'] ) ) {
				return 0;
			}
			$id = Quest_Finances::record( array(
				'user_id'         => $user_id,
				'type'            => (string) ( $a['type'] ?? 'coins_earned' ),
				'coins'           => $coins,
				'description'     => (string) ( $a['description'] ?? '' ),
				'reference'       => self::ref( (string) $a['key'] ),
				'method'          => (string) ( $a['method'] ?? 'work' ),
				'object_type'     => (string) ( $a['object_type'] ?? '' ),
				'object_id'       => (int) ( $a['object_id'] ?? 0 ),
				'counterparty_id' => (int) ( $a['counterparty_id'] ?? 0 ),
			) );
			if ( $id ) {
				self::toast( $user_id, $coins, (string) ( $a['description'] ?? '' ) );
			}
			return $id ? $coins : 0;
		} );
	}

	/**
	 * Spend coins. Returns the ledger row id, or 0 when the balance is too low or the wallet is frozen.
	 *
	 * @param array $a coins, type (boost|paid_feature|coin_adjust), description, key, object_type, object_id
	 */
	public static function spend( int $user_id, array $a ): int {
		$coins = (int) ( $a['coins'] ?? 0 );
		if ( $coins <= 0 || ! self::has_wallet( $user_id ) || ( self::frozen( $user_id ) && 'coin_adjust' !== ( $a['type'] ?? '' ) ) ) {
			return 0;
		}
		return (int) Quest_XP::locked( 'coins:' . $user_id, function () use ( $user_id, $a, $coins ) {
			if ( self::balance( $user_id ) < $coins ) {
				return 0;
			}
			return Quest_Finances::record( array(
				'user_id'     => $user_id,
				'type'        => (string) ( $a['type'] ?? 'boost' ),
				'coins'       => -$coins,
				'method'      => 'coins',
				'description' => (string) ( $a['description'] ?? '' ),
				'reference'   => empty( $a['key'] ) ? '' : self::ref( (string) $a['key'] ),
				'object_type' => (string) ( $a['object_type'] ?? '' ),
				'object_id'   => (int) ( $a['object_id'] ?? 0 ),
			) );
		} );
	}

	/** Test purchase of a pack: adds the coins and a test row in Finances (no money moves). */
	public static function buy_pack( int $user_id, int $pack ): int {
		$p = self::packs()[ $pack ] ?? null;
		if ( ! $p || ! self::has_wallet( $user_id ) || self::frozen( $user_id ) ) {
			return 0;
		}
		$id = Quest_Finances::record( array(
			'user_id'     => $user_id,
			'type'        => 'coin_purchase',
			'amount'      => -$p['tnd'] * Quest_Finances::MINOR,
			'coins'       => $p['coins'],
			'method'      => 'test',
			'is_sample'   => 1,
			/* translators: 1: pack name, 2: coins */
			'description' => sprintf( __( '%1$s pack: %2$s coins (test purchase, no money taken)', 'quest-core' ), $p['name'], number_format_i18n( $p['coins'] ) ),
			'reference'   => 'TEST-' . strtoupper( wp_generate_password( 8, false ) ),
		) );
		return $id ? $p['coins'] : 0;
	}

	/** A small "+N coins" note shown on the next page the member opens. */
	private static function toast( int $user_id, int $coins, string $why ): void {
		$list   = get_user_meta( $user_id, 'quest_coin_toast', true );
		$list   = is_array( $list ) ? $list : array();
		$list[] = array( 'c' => $coins, 'w' => mb_substr( $why, 0, 90 ) );
		update_user_meta( $user_id, 'quest_coin_toast', array_slice( $list, -4 ) );
	}

	public static function take_toasts( int $user_id ): array {
		$list = get_user_meta( $user_id, 'quest_coin_toast', true );
		if ( $list ) {
			delete_user_meta( $user_id, 'quest_coin_toast' );
		}
		return is_array( $list ) ? Quest_I18n::replay_rows( $list, 'w' ) : array();
	}

	/* ------------------------------------------------------------------ */
	/* Coins from work and progress                                        */
	/* ------------------------------------------------------------------ */

	private static function clamp( int $v, int $min, int $max ): int {
		return max( $min, min( $max, $v ) );
	}

	public static function on_level_up( int $user_id, int $from, int $to ): void {
		$every = max( 1, self::get( 'level_every' ) );
		for ( $lv = (int) ( floor( $from / $every ) + 1 ) * $every; $lv <= $to; $lv += $every ) {
			self::give( $user_id, array(
				'key'         => 'level:' . $lv,
				'coins'       => self::get( 'level_coins' ),
				/* translators: %d: level */
				'description' => sprintf( __( 'Reached level %d', 'quest-core' ), $lv ),
			) );
		}
	}

	public static function on_rank_changed( int $user_id, string $old, string $new, int $move ): void {
		if ( $move <= 0 || 'creator' !== Quest_Accounts::role_of( $user_id ) ) {
			return;
		}
		$ranks = Quest_Rewards::ranks();
		$keys  = array_keys( $ranks );
		$from  = (int) array_search( $old, $keys, true );
		$to    = (int) array_search( $new, $keys, true );
		for ( $i = $from + 1; $i <= $to; $i++ ) { // A jump over a rank pays the skipped one too, once each.
			$rank = $keys[ $i ];
			self::give( $user_id, array(
				'key'         => 'rank:' . $rank,
				'coins'       => self::get( 'rank_' . $rank ),
				/* translators: %s: rank name */
				'description' => sprintf( __( 'Promoted to %s for the first time', 'quest-core' ), $ranks[ $rank ]['label'] ),
			) );
		}
	}

	/** The company's coins, once per completed quest. The creators' come with their reviews (on_event). */
	public static function on_quest_completed( int $quest_id ): void {
		$company = Quest_Quests::company( $quest_id );
		$tnd     = (int) floor( Quest_Quests::budget( $quest_id ) / Quest_Finances::MINOR );
		$title   = get_the_title( $quest_id );
		self::give( $company, array(
			'key'         => 'coopco:' . $quest_id,
			'coins'       => self::clamp( intdiv( $tnd, max( 1, self::get( 'company_per' ) ) ), self::get( 'company_min' ), self::get( 'company_max' ) ),
			/* translators: %s: quest title */
			'description' => sprintf( __( 'Co-op quest completed: %s', 'quest-core' ), $title ),
			'object_type' => 'quest',
			'object_id'   => $quest_id,
		) );
		self::first_step( $company, 'coop', $quest_id );
	}

	/** A quest refunded after a dispute: coins it paid (snipes, completion) are taken back, once each. */
	public static function on_quest_refunded( int $quest_id ): void {
		/* translators: %s: quest title */
		self::claw_back( 'quest', $quest_id, sprintf( __( 'Taken back: the quest “%s” was refunded after a dispute', 'quest-core' ), get_the_title( $quest_id ) ) );
	}

	/** An order refunded after it was complete: the same. */
	public static function on_order_refunded( int $order_id ): void {
		/* translators: %s: service title */
		self::claw_back( 'order', $order_id, sprintf( __( 'Taken back: the order “%s” was refunded after a problem', 'quest-core' ), get_post_field( 'post_title', $order_id ) ) );
	}

	/** A share deleted by its author within a day: the mission's coins go back. */
	public static function on_share_undone( int $share_id ): void {
		self::claw_back( 'share', $share_id, __( 'Taken back: a post you shared was deleted within a day', 'quest-core' ) );
	}

	private static function claw_back( string $type, int $object_id, string $why ): void {
		global $wpdb;
		$t    = Quest_Finances::table();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, user_id, coins FROM {$t} WHERE object_type = %s AND object_id = %d AND type = 'coins_earned' AND method <> 'first' AND coins > 0 AND status = 'completed'", $type, $object_id ) ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $r ) {
			$uid = (int) $r->user_id;
			if ( self::paid( $uid, 'clawback:' . $r->id ) ) {
				continue;
			}
			$take = min( (int) $r->coins, self::balance( $uid ) ); // Never below zero.
			if ( $take > 0 ) {
				self::spend( $uid, array(
					'coins'       => $take,
					'type'        => 'coin_adjust',
					'key'         => 'clawback:' . $r->id,
					'description' => $why,
					'object_type' => $type,
					'object_id'   => $object_id,
				) );
			}
		}
	}

	/** A creator's Co-op coins, paid when the company's review of them is revealed. */
	private static function coop_creator( int $creator, int $quest_id, float $avg ): void {
		$pay = 0;
		foreach ( Quest_Quests::roles( $quest_id ) as $r ) {
			if ( (int) ( $r['creator'] ?? 0 ) === $creator ) {
				$pay += (int) $r['pay'];
			}
		}
		$coins = self::clamp( intdiv( (int) floor( $pay / Quest_Finances::MINOR ), max( 1, self::get( 'coop_per' ) ) ), self::get( 'coop_min' ), self::get( 'coop_max' ) );
		if ( $avg >= Quest_Rewards::STAT_MAX ) {
			$coins += self::get( 'coop_perfect' );
		} elseif ( $avg >= 16 ) {
			$coins += self::get( 'coop_good' );
		}
		self::give( $creator, array(
			'key'             => 'coop:' . $quest_id,
			'coins'           => $coins,
			/* translators: %s: quest title */
			'description'     => sprintf( __( 'Co-op quest completed: %s', 'quest-core' ), get_the_title( $quest_id ) ),
			'object_type'     => 'quest',
			'object_id'       => $quest_id,
			'counterparty_id' => Quest_Quests::company( $quest_id ),
		) );
		self::first_step( $creator, 'coop', $quest_id );
	}

	public static function on_order_completed( int $order_id ): void {
		$tnd    = (int) floor( (int) Quest_Orders::pkg( $order_id )['price'] / Quest_Finances::MINOR );
		$title  = get_post_field( 'post_title', $order_id );
		$seller = Quest_Orders::seller( $order_id );
		$buyer  = Quest_Orders::buyer( $order_id );
		/* translators: %s: order title */
		$desc = sprintf( __( 'Order completed: %s', 'quest-core' ), $title );
		self::give( $seller, array( 'key' => 'order:' . $order_id, 'coins' => self::clamp( intdiv( $tnd, max( 1, self::get( 'seller_per' ) ) ), self::get( 'seller_min' ), self::get( 'seller_max' ) ), 'description' => $desc, 'object_type' => 'order', 'object_id' => $order_id, 'counterparty_id' => $buyer ) );
		self::give( $buyer, array( 'key' => 'order:' . $order_id, 'coins' => min( self::get( 'buyer_max' ), intdiv( $tnd, max( 1, self::get( 'buyer_per' ) ) ) ), 'description' => $desc, 'object_type' => 'order', 'object_id' => $order_id, 'counterparty_id' => $seller ) );
	}

	/** First time on the podium of each board: 1st, 2nd and 3rd each pay once per board. */
	public static function on_leaderboards( array $boards ): void {
		foreach ( $boards as $board => $b ) {
			// Being first of two is no feat: a small board pays nothing yet, and its places stay to be won.
			if ( (int) ( $b['total'] ?? 0 ) < self::get( 'lb_min' ) ) {
				continue;
			}
			foreach ( array_slice( (array) ( $b['rows'] ?? array() ), 0, 3 ) as $i => $row ) {
				if ( (int) ( $row['points'] ?? 0 ) <= 0 ) {
					continue;
				}
				$pos = $i + 1;
				self::give( (int) $row['id'], array(
					'key'         => 'lb' . $pos . ':' . $board,
					'coins'       => self::get( 'lb' . $pos ),
					/* translators: 1: place (1, 2 or 3), 2: leaderboard name */
					'description' => sprintf( __( 'Number %1$d on the %2$s leaderboard for the first time', 'quest-core' ), $pos, Quest_Leaderboards::label( (string) $board ) ),
				) );
			}
		}
	}

	public static function on_solo_posted( int $user_id, int $post_id ): void {
		self::give( $user_id, array(
			'key'         => 'solopost:' . self::today(),
			'coins'       => self::get( 'solo_post' ),
			'description' => __( 'Posted a Solo quest (first of the day)', 'quest-core' ),
			'object_type' => 'solo',
			'object_id'   => $post_id,
		) );
		self::first_step( $user_id, 'solo', $post_id );
		self::weekly_progress( $user_id, 'w_solo', (string) $post_id );
	}

	public static function on_quest_published( int $quest_id, int $by ): void {
		$company = Quest_Quests::company( $quest_id );
		if ( $company ) {
			self::weekly_progress( $company, 'w_quest', (string) $quest_id );
		}
	}

	/** Badges unlocked since the last check: 5 coins a step, 25 for a unique top-3 badge, once each. */
	public static function check_badges( int $user_id ): void {
		if ( ! in_array( Quest_Accounts::role_of( $user_id ), array( 'creator', 'company' ), true ) ) {
			return;
		}
		Quest_Badges::forget( $user_id );
		$held = Quest_Badges::held( $user_id );
		$done = get_user_meta( $user_id, self::BASELINE, true );
		if ( ! is_array( $done ) ) {
			// First check: badges earned before coins existed count as already paid.
			update_user_meta( $user_id, self::BASELINE, array_values( $held ) );
			return;
		}
		$new = array_values( array_diff( $held, $done ) );
		if ( ! $new ) {
			return;
		}
		update_user_meta( $user_id, self::BASELINE, array_values( array_unique( array_merge( $done, $new ) ) ) );
		foreach ( $new as $id ) {
			$b = Quest_Badges::badge( $id );
			if ( ! $b ) {
				continue;
			}
			$unique = ! empty( $b['style'] ) || $b['step'] >= $b['steps'] - 3;
			self::give( $user_id, array(
				'key'         => 'badge:' . $id,
				'coins'       => self::get( $unique ? 'badge_unique' : 'badge' ),
				/* translators: %s: badge name */
				'description' => sprintf( __( 'Badge unlocked: %s', 'quest-core' ), $b['name'] ),
			) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* First steps                                                         */
	/* ------------------------------------------------------------------ */

	public static function first_steps( string $role ): array {
		$all = array(
			'tutorial' => array( __( 'Finish the tutorial', 'quest-core' ), array( 'creator', 'company', 'explorer' ) ),
			'profile'  => array( __( 'Fill in every profile section', 'quest-core' ), array( 'creator', 'company', 'explorer' ) ),
			'solo'     => array( __( 'Post a first Solo quest', 'quest-core' ), array( 'creator' ) ),
			'company'  => array( __( 'Get your company verified', 'quest-core' ), array( 'company' ) ),
			'audience' => array( __( 'Get your audience kit verified', 'quest-core' ), array( 'creator', 'company', 'explorer' ) ),
			'coop'     => array( __( 'Complete a first Co-op quest', 'quest-core' ), array( 'creator', 'company' ) ),
		);
		$out = array();
		foreach ( $all as $k => $s ) {
			if ( in_array( $role, $s[1], true ) ) {
				$out[ $k ] = array( 'label' => $s[0], 'coins' => self::get( 'f_' . $k ) );
			}
		}
		return $out;
	}

	public static function first_step( int $user_id, string $step, int $object_id = 0 ): int {
		$steps = self::first_steps( Quest_Accounts::role_of( $user_id ) );
		if ( ! isset( $steps[ $step ] ) ) {
			return 0;
		}
		return self::give( $user_id, array(
			'key'         => 'first:' . $step,
			'coins'       => $steps[ $step ]['coins'],
			'method'      => 'first',
			/* translators: %s: goal */
			'description' => sprintf( __( 'First step: %s', 'quest-core' ), $steps[ $step ]['label'] ),
			'object_id'   => $object_id,
		) );
	}

	/** Is every profile section filled in? */
	public static function profile_complete( int $user_id ): bool {
		$role = Quest_Accounts::role_of( $user_id );
		$has  = function ( string $k ) use ( $user_id ): bool {
			$v = get_user_meta( $user_id, $k, true );
			return is_array( $v ) ? (bool) array_filter( $v ) : '' !== trim( (string) $v );
		};
		$need = $has( 'quest_avatar' ) && $has( 'description' );
		if ( 'creator' === $role ) {
			$skills = Quest_Profiles::specialties( $user_id );
			$need   = $need && ( $skills['specialties'] || $skills['occupation'] ) && ( $has( 'quest_city' ) || $has( 'quest_country' ) )
				&& ( $has( 'quest_years_experience' ) || $has( 'quest_diplomas' ) ) && $has( 'quest_hobbies' ) && $has( 'quest_links' );
		} elseif ( 'company' === $role ) {
			$need = $need && $has( 'quest_company_industry' ) && $has( 'quest_company_website' ) && ( $has( 'quest_city' ) || $has( 'quest_country' ) ) && $has( 'quest_company_size' );
		}
		return $need;
	}

	public static function ajax_tutorial_done(): void {
		check_ajax_referer( 'quest_tutorial', 'nonce' );
		$uid = get_current_user_id();
		$got = $uid ? self::first_step( $uid, 'tutorial' ) : 0;
		wp_send_json_success( array( 'coins' => $got ) );
	}

	/* ------------------------------------------------------------------ */
	/* Free coins: streak, missions, caps                                  */
	/* ------------------------------------------------------------------ */

	public static function today(): string {
		return current_time( 'Y-m-d' );
	}

	public static function week(): string {
		return wp_date( 'o-\WW' ); // ISO week in the site's time zone, e.g. 2026-W52.
	}

	/** Activity coins start once the account is a few days old (first steps don't wait). */
	public static function old_enough( int $user_id ): bool {
		$u = get_userdata( $user_id );
		return $u && ( time() - strtotime( $u->user_registered . ' UTC' ) ) >= self::get( 'min_age' ) * DAY_IN_SECONDS;
	}

	/** Daily missions for an account type. */
	public static function missions( string $role ): array {
		$all = array(
			'm_like'     => array( __( 'Like 5 posts or Solo quests', 'quest-core' ), 5, array( 'creator', 'company', 'explorer' ) ),
			'm_comment'  => array( __( 'Write 2 comments (15+ characters)', 'quest-core' ), 2, array( 'creator', 'company', 'explorer' ) ),
			'm_score'    => array( __( 'Score a Solo quest with a written comment', 'quest-core' ), 1, array( 'creator', 'company', 'explorer' ) ),
			'm_follow'   => array( __( 'Follow someone new', 'quest-core' ), 1, array( 'creator', 'company', 'explorer' ) ),
			'm_share'    => array( __( 'Share someone’s post on your feed', 'quest-core' ), 1, array( 'creator', 'company' ) ), // Explorers don't write posts.
			'm_calendar' => array( __( 'Update your availability calendar', 'quest-core' ), 1, array( 'creator' ) ),
			'm_pitch'    => array( __( 'Send a pitch or a snipe', 'quest-core' ), 1, array( 'creator' ) ),
			'm_trade'    => array( __( 'Reply to a trade offer', 'quest-core' ), 1, array( 'creator', 'company' ) ),
			'm_save'     => array( __( 'Save 3 posts or services', 'quest-core' ), 3, array( 'company', 'explorer' ) ),
			'm_browse'   => array( __( 'Browse 3 Showcase categories', 'quest-core' ), 3, array( 'explorer' ) ),
		);
		$out = array();
		foreach ( $all as $k => $m ) {
			if ( in_array( $role, $m[2], true ) ) {
				$out[ $k ] = array( 'label' => $m[0], 'target' => $m[1], 'coins' => self::get( $k ) );
			}
		}
		return $out;
	}

	public static function weekly_missions( string $role ): array {
		$all = array(
			'w_solo'   => array( __( 'Post a Solo quest', 'quest-core' ), 1, array( 'creator' ) ),
			'w_score5' => array( __( 'Score 5 Solo quests by different creators', 'quest-core' ), 5, array( 'creator', 'company', 'explorer' ) ),
			'w_login5' => array( __( 'Log in on 5 days of the week', 'quest-core' ), 5, array( 'creator', 'company', 'explorer' ) ),
			'w_quest'  => array( __( 'Post or reopen a quest', 'quest-core' ), 1, array( 'company' ) ),
		);
		$out = array();
		foreach ( $all as $k => $m ) {
			if ( in_array( $role, $m[2], true ) ) {
				$out[ $k ] = array( 'label' => $m[0], 'target' => $m[1], 'coins' => self::get( $k ) );
			}
		}
		return $out;
	}

	/** Streak and mission coins as this member gets them (Explorers get a share). */
	public static function share( int $user_id, int $coins ): int {
		return 'explorer' === Quest_Accounts::role_of( $user_id ) ? (int) ceil( $coins * self::get( 'explorer_pct' ) / 100 ) : $coins;
	}

	/** Pick $n of $pool for a member and a period, the same all day (or week). */
	private static function pick( array $pool, int $user_id, string $period, int $n ): array {
		$keys = array_keys( $pool );
		usort( $keys, fn( $a, $b ) => strcmp( md5( $user_id . '|' . $period . '|' . $a ), md5( $user_id . '|' . $period . '|' . $b ) ) );
		return array_slice( $keys, 0, $n );
	}

	/** Today's state: the 3 missions, their progress, what was paid. */
	public static function day_state( int $user_id ): array {
		$s = get_user_meta( $user_id, self::DAY_META, true );
		if ( ! is_array( $s ) || ( $s['day'] ?? '' ) !== self::today() ) {
			$s = array(
				'day'      => self::today(),
				'missions' => self::pick( self::missions( Quest_Accounts::role_of( $user_id ) ), $user_id, self::today(), 3 ),
				'progress' => array(),
				'done'     => array(),
				'bonus'    => 0,
				'earned'   => 0,
			);
		}
		return $s;
	}

	public static function week_state( int $user_id ): array {
		$s = get_user_meta( $user_id, self::WEEK_META, true );
		if ( ! is_array( $s ) || ( $s['week'] ?? '' ) !== self::week() ) {
			$s = array(
				'week'     => self::week(),
				'missions' => self::pick( self::weekly_missions( Quest_Accounts::role_of( $user_id ) ), $user_id, self::week(), 2 ),
				'progress' => array(),
				'done'     => array(),
				'earned'   => 0,
			);
		}
		return $s;
	}

	/**
	 * Pay free coins inside the daily and weekly caps (Explorers get a share). Returns what was paid.
	 *
	 * @param array $about object_type and object_id of what earned them, when undoing it takes them back.
	 */
	private static function free( int $user_id, string $key, int $coins, string $why, array $about = array() ): int {
		if ( Quest_Coin_Guard::in_ring( $user_id ) ) {
			return 0; // Flagged as a like ring: no streak or mission coins until it lifts or an admin clears it.
		}
		if ( 'explorer' === Quest_Accounts::role_of( $user_id ) ) {
			$coins = (int) ceil( $coins * self::get( 'explorer_pct' ) / 100 );
		}
		$day   = self::day_state( $user_id );
		$week  = self::week_state( $user_id );
		$coins = min( $coins, max( 0, self::get( 'cap_day' ) - (int) $day['earned'] ), max( 0, self::get( 'cap_week' ) - (int) $week['earned'] ) );
		if ( $coins <= 0 ) {
			return 0;
		}
		$got = self::give( $user_id, array( 'key' => $key, 'coins' => $coins, 'method' => 'free', 'description' => $why ) + $about );
		if ( $got ) {
			$day  = self::day_state( $user_id ); // Read again: give() may have taken a while.
			$week = self::week_state( $user_id );
			$day['earned']  = (int) $day['earned'] + $got;
			$week['earned'] = (int) $week['earned'] + $got;
			update_user_meta( $user_id, self::DAY_META, $day );
			update_user_meta( $user_id, self::WEEK_META, $week );
		}
		return $got;
	}

	/** First request of the day for a signed-in member: streak, the weekly login count, badge check. */
	public static function daily_visit(): void {
		$uid = get_current_user_id();
		if ( ! $uid || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! self::has_wallet( $uid ) ) {
			return;
		}
		$today = self::today();
		if ( get_user_meta( $uid, self::SEEN, true ) === $today ) {
			return;
		}
		update_user_meta( $uid, self::SEEN, $today );
		self::$dirty[ $uid ] = true;
		if ( ! self::old_enough( $uid ) ) {
			return;
		}
		$st        = get_user_meta( $uid, self::STREAK, true );
		$st        = is_array( $st ) ? $st : array( 'last' => '', 'n' => 0 );
		$yesterday = wp_date( 'Y-m-d', strtotime( $today . ' 12:00 UTC' ) - DAY_IN_SECONDS, new DateTimeZone( 'UTC' ) );
		$n         = $st['last'] === $yesterday ? (int) $st['n'] + 1 : 1;
		update_user_meta( $uid, self::STREAK, array( 'last' => $today, 'n' => $n ) );
		$step = ( ( $n - 1 ) % 7 ) + 1;
		/* translators: 1: day of the streak (1-7), 2: days in a row */
		self::free( $uid, 'streak:' . $today, self::get( 'streak' . $step ), sprintf( _n( 'Login streak: day %1$d of 7 (%2$d day in a row)', 'Login streak: day %1$d of 7 (%2$d days in a row)', $n, 'quest-core' ), $step, $n ) );
		self::weekly_progress( $uid, 'w_login5', $today );
	}

	public static function streak( int $user_id ): array {
		$st = get_user_meta( $user_id, self::STREAK, true );
		$st = is_array( $st ) ? $st : array( 'last' => '', 'n' => 0 );
		$alive = in_array( $st['last'], array( self::today(), wp_date( 'Y-m-d', strtotime( self::today() . ' 12:00 UTC' ) - DAY_IN_SECONDS, new DateTimeZone( 'UTC' ) ) ), true );
		$n     = $alive ? (int) $st['n'] : 0;
		return array( 'n' => $n, 'step' => $n ? ( ( $n - 1 ) % 7 ) + 1 : 0, 'today' => $st['last'] === self::today() );
	}

	/**
	 * Something a member did that may count toward a mission.
	 *
	 * @param int    $user_id Who did it.
	 * @param string $what    like|comment|score|follow|share|calendar|pitch|trade|save|browse
	 * @param int    $target  The other member (for the one-per-pair-per-day rule), or 0.
	 * @param string $key     What it was done to (post id, category…), so repeats don't count.
	 * @param array  $data    Extra: text (comments and reviews), off (an undo), object_type and object_id (what an undo takes the coins back for).
	 */
	public static function activity( int $user_id, string $what, int $target = 0, string $key = '', array $data = array() ): void {
		if ( ! $user_id || ! self::has_wallet( $user_id ) || $target === $user_id ) {
			return;
		}
		$mission = 'm_' . $what;
		if ( $target && empty( $data['off'] ) && in_array( $what, array( 'like', 'comment', 'score', 'follow', 'share' ), true ) ) {
			Quest_Coin_Guard::note( $user_id, $target ); // Counted for the like-ring check.
		}
		if ( $target && self::same_device( $user_id, $target ) ) {
			return; // Accounts on the same network or browser don't earn from each other.
		}
		if ( in_array( $what, array( 'comment', 'score' ), true ) ) {
			$text = trim( (string) ( $data['text'] ?? '' ) );
			if ( mb_strlen( $text ) < self::get( 'comment_min' ) || Quest_Coin_Guard::repeated( $user_id, $text ) ) {
				return;
			}
		}
		if ( 'score' === $what && $target ) {
			self::weekly_progress( $user_id, 'w_score5', (string) $target ); // Different creators.
		}
		if ( ! self::old_enough( $user_id ) ) {
			return;
		}
		$day = self::day_state( $user_id );
		if ( ! in_array( $mission, $day['missions'], true ) || in_array( $mission, $day['done'], true ) ) {
			return;
		}
		// Liking, commenting on, scoring or sharing the same member counts once a day.
		$item = in_array( $what, array( 'like', 'comment', 'score', 'follow', 'share' ), true ) && $target ? 'u' . $target : 'k' . $key;
		$list = (array) ( $day['progress'][ $mission ] ?? array() );
		if ( ! empty( $data['off'] ) ) { // An undo before the mission is done takes the step back.
			$day['progress'][ $mission ] = array_values( array_diff( $list, array( $item ) ) );
			update_user_meta( $user_id, self::DAY_META, $day );
			return;
		}
		if ( in_array( $item, $list, true ) ) {
			return;
		}
		$list[] = $item;
		$day['progress'][ $mission ] = $list;
		$all = self::missions( Quest_Accounts::role_of( $user_id ) );
		$m   = $all[ $mission ] ?? null;
		$finished = $m && count( $list ) >= $m['target'];
		if ( $finished ) {
			$day['done'][] = $mission;
		}
		update_user_meta( $user_id, self::DAY_META, $day );
		if ( $finished ) {
			/* translators: %s: mission */
			self::free( $user_id, 'mission:' . self::today() . ':' . $mission, $m['coins'], sprintf( __( 'Daily mission: %s', 'quest-core' ), $m['label'] ), array_intersect_key( $data, array( 'object_type' => 1, 'object_id' => 1 ) ) );
			$day = self::day_state( $user_id );
			if ( count( array_intersect( $day['missions'], $day['done'] ) ) >= count( $day['missions'] ) && ! $day['bonus'] ) {
				$day['bonus'] = 1;
				update_user_meta( $user_id, self::DAY_META, $day );
				self::free( $user_id, 'missions:' . self::today(), self::get( 'all_done' ), __( 'All daily missions done', 'quest-core' ) );
			}
		}
	}

	private static function weekly_progress( int $user_id, string $mission, string $item ): void {
		if ( ! self::has_wallet( $user_id ) || ! self::old_enough( $user_id ) ) {
			return;
		}
		$week = self::week_state( $user_id );
		if ( ! in_array( $mission, $week['missions'], true ) || in_array( $mission, $week['done'], true ) ) {
			return;
		}
		$list = (array) ( $week['progress'][ $mission ] ?? array() );
		if ( in_array( $item, $list, true ) ) {
			return;
		}
		$list[] = $item;
		$week['progress'][ $mission ] = $list;
		$m = self::weekly_missions( Quest_Accounts::role_of( $user_id ) )[ $mission ] ?? null;
		$finished = $m && count( $list ) >= $m['target'];
		if ( $finished ) {
			$week['done'][] = $mission;
		}
		update_user_meta( $user_id, self::WEEK_META, $week );
		if ( $finished ) {
			/* translators: %s: mission */
			self::free( $user_id, 'weekly:' . self::week() . ':' . $mission, $m['coins'], sprintf( __( 'Weekly mission: %s', 'quest-core' ), $m['label'] ) );
		}
	}

	/** Alerts are what members do to each other: most missions and some rewards start here. */
	public static function on_event( int $user_id, string $kind, int $object_id, int $actor, array $data ): void {
		switch ( $kind ) {
			case 'like':
				self::activity( $actor, 'like', $user_id, (string) $object_id );
				break;
			case 'follow':
				self::activity( $actor, 'follow', $user_id, (string) $user_id );
				break;
			case 'trade_counter':
			case 'trade_accept':
			case 'pitch_counter':
			case 'pitch_accept':
			case 'trade_decline':
			case 'snipe_counter':
				self::activity( $actor, 'trade', 0, $kind . ':' . $object_id );
				break;
			case 'snipe_accept':
				self::activity( $actor, 'trade', 0, $kind . ':' . $object_id );
				self::give( $user_id, array(
					'key'         => 'snipe:' . $object_id,
					'coins'       => self::get( 'snipe' ),
					/* translators: %s: quest title */
					'description' => sprintf( __( 'Snipe confirmed: %s', 'quest-core' ), get_the_title( $object_id ) ),
					'object_type' => 'quest',
					'object_id'   => $object_id,
				) );
				break;
			case 'snipe_new':
			case 'pitch_new':
				self::activity( $actor, 'pitch', 0, $kind . ':' . $object_id );
				break;
			case 'review_solo':
				$left = self::get( 'solo_rev_max' ) - self::count_keys( $user_id, 'solorev:' . $object_id . ':' );
				if ( $left > 0 && ! self::same_device( $user_id, $actor ) ) {
					self::give( $user_id, array(
						'key'             => 'solorev:' . $object_id . ':' . $actor,
						'coins'           => self::get( 'solo_review' ),
						/* translators: %s: Solo quest title */
						'description'     => sprintf( __( 'Review received on your Solo quest: %s', 'quest-core' ), Quest_Solo::title( $object_id ) ),
						'object_type'     => 'solo',
						'object_id'       => $object_id,
						'counterparty_id' => $actor,
					) );
				}
				break;
			case 'review_coop':
				self::coop_creator( $user_id, $object_id, (float) ( $data['score'] ?? 0 ) );
				break;
			case 'company_verified':
				self::first_step( $user_id, 'company' );
				break;
			case 'audience_verified':
				self::first_step( $user_id, 'audience' );
				break;
		}
	}

	/** Reserved for the IP/device flag (not built yet): accounts sharing one don't pay each other. */
	private static function same_device( int $a, int $b ): bool {
		return (bool) apply_filters( 'quest_coins_same_device', false, $a, $b );
	}

	private static function count_keys( int $user_id, string $prefix ): int {
		global $wpdb;
		$t = Quest_Finances::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE user_id = %d AND reference LIKE %s", $user_id, $wpdb->esc_like( self::ref( $prefix ) ) . '%' ) ); // phpcs:ignore WordPress.DB
	}

	public static function on_meta( $meta_id, $user_id, $key ): void {
		$key = (string) $key;
		if ( 0 === strpos( $key, 'quest_count_' ) || 0 === strpos( $key, 'quest_flag_' ) || in_array( $key, array( 'quest_stats', 'quest_rank_points', 'quest_xp', 'quest_avatar', 'description', 'quest_links', 'quest_hobbies', 'quest_company_website', 'quest_company_industry', 'quest_specialties', 'quest_occupation', 'quest_city', 'quest_country' ), true ) ) {
			self::$dirty[ (int) $user_id ] = true;
		}
	}

	public static function check_dirty(): void {
		$list = self::$dirty;
		self::$dirty = array();
		foreach ( array_keys( $list ) as $uid ) {
			if ( ! self::has_wallet( $uid ) ) {
				continue;
			}
			self::check_badges( $uid );
			if ( ! self::paid( $uid, 'first:profile' ) && self::profile_complete( $uid ) ) {
				self::first_step( $uid, 'profile' );
			}
			// First steps done before coins existed still count.
			$done = array(
				'solo'     => Quest_Badges::count( $uid, 'solo_posts' ) > 0,
				'coop'     => Quest_Badges::count( $uid, 'coop_done' ) > 0,
				'company'  => 'verified' === get_user_meta( $uid, 'quest_company_status', true ),
				'audience' => 'verified' === get_user_meta( $uid, 'quest_audience_status', true ),
			);
			foreach ( array_keys( array_filter( $done ) ) as $step ) {
				if ( ! self::paid( $uid, 'first:' . $step ) ) {
					self::first_step( $uid, $step );
				}
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* The /coins/ page                                                    */
	/* ------------------------------------------------------------------ */

	public static function rewrite(): void {
		add_rewrite_rule( '^coins/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
	}

	public static function url( array $args = array() ): string {
		return add_query_arg( $args, home_url( '/coins/' ) );
	}

	public static function template_include( string $template ): string {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return $template;
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::url() ) );
			exit;
		}
		add_filter( 'document_title_parts', function ( array $parts ): array {
			$parts['title'] = __( 'Coins and missions', 'quest-core' );
			return $parts;
		} );
		status_header( 200 );
		return QUEST_CORE_DIR . 'templates/coins-page.php';
	}

	/** Buttons on /coins/: buy a test pack, buy Co-pilot messages. Boost forms post here too (Quest_Boosts). */
	public static function handle_form(): void {
		if ( empty( $_POST['quest_coins_form'] ) ) {
			return;
		}
		$uid = get_current_user_id();
		if ( ! $uid || ! check_admin_referer( 'quest_coins', 'quest_coins_nonce' ) ) {
			wp_die( esc_html__( 'Please sign in again.', 'quest-core' ), '', array( 'response' => 403 ) );
		}
		$do = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		if ( 'buy' === $do ) {
			$got = self::buy_pack( $uid, absint( $_POST['pack'] ?? 0 ) );
			/* translators: %s: coins */
			Quest_Profiles::notice( $got ? 'success' : 'error', $got ? sprintf( __( '%s coins added to your wallet (test purchase, no money taken).', 'quest-core' ), number_format_i18n( $got ) ) : __( 'That pack could not be added.', 'quest-core' ) );
		} elseif ( 'copilot' === $do ) {
			$price = self::get( 'copilot_coins' );
			$msgs  = (int) Quest_Copilot::settings()['pack_msgs'];
			$ok    = self::spend( $uid, array( 'coins' => $price, 'type' => 'paid_feature', 'object_type' => 'copilot', /* translators: %d: messages */ 'description' => sprintf( __( 'Co-pilot: %d extra messages', 'quest-core' ), $msgs ) ) );
			if ( $ok ) {
				update_user_meta( $uid, 'quest_copilot_extra', Quest_Copilot::extra( $uid ) + $msgs );
			}
			/* translators: %d: messages */
			Quest_Profiles::notice( $ok ? 'success' : 'error', $ok ? sprintf( __( '%d Co-pilot messages added.', 'quest-core' ), $msgs ) : __( 'Not enough coins for that.', 'quest-core' ) );
		} elseif ( 'boost' === $do || 'boost_stop' === $do ) {
			Quest_Boosts::handle_form( $uid, $do );
		}
		wp_safe_redirect( self::url() . ( 'buy' === $do ? '#packs' : '#boosts' ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* wp-admin: Quest Coins                                               */
	/* ------------------------------------------------------------------ */

	public static function admin_menu(): void {
		add_menu_page( __( 'Quest Coins', 'quest-core' ), __( 'Quest Coins', 'quest-core' ), 'manage_options', 'quest-coins', array( __CLASS__, 'admin_page' ), 'dashicons-database', 59 );
	}

	public static function admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		include QUEST_CORE_DIR . 'templates/admin-coins.php';
	}

	public static function admin_save(): void {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'quest_coins_admin' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'quest-core' ), '', array( 'response' => 403 ) );
		}
		$do   = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		$back = admin_url( 'admin.php?page=quest-coins' );
		if ( 'settings' === $do ) {
			$out = array();
			foreach ( self::fields() as $key => $f ) {
				if ( isset( $_POST['f'][ $key ] ) && '' !== $_POST['f'][ $key ] ) {
					$out[ $key ] = max( 0, (int) wp_unslash( $_POST['f'][ $key ] ) );
				}
			}
			update_option( self::OPTION, $out, false );
			Quest_Boosts::save_settings( wp_unslash( (array) ( $_POST['b'] ?? array() ) ) );
			$back = add_query_arg( 'saved', 1, $back );
		} elseif ( 'clear_ring' === $do ) {
			Quest_Coin_Guard::clear( absint( $_POST['user'] ?? 0 ) );
		} elseif ( in_array( $do, array( 'give', 'take', 'freeze', 'unfreeze' ), true ) ) {
			$uid    = absint( $_POST['user'] ?? 0 );
			$coins  = absint( $_POST['coins'] ?? 0 );
			$reason = mb_substr( sanitize_text_field( wp_unslash( $_POST['reason'] ?? '' ) ), 0, 160 );
			if ( $uid && 'give' === $do && $coins ) {
				/* translators: %s: reason */
				self::give( $uid, array( 'key' => 'admin:' . wp_generate_password( 10, false ), 'coins' => $coins, 'method' => 'admin', 'type' => 'coin_adjust', 'description' => sprintf( __( 'Added by Quest: %s', 'quest-core' ), $reason ?: __( 'no reason given', 'quest-core' ) ) ) );
			} elseif ( $uid && 'take' === $do && $coins ) {
				$coins = min( $coins, self::balance( $uid ) );
				/* translators: %s: reason */
				self::spend( $uid, array( 'coins' => $coins, 'type' => 'coin_adjust', 'description' => sprintf( __( 'Taken back by Quest: %s', 'quest-core' ), $reason ?: __( 'no reason given', 'quest-core' ) ) ) );
			} elseif ( $uid && 'freeze' === $do ) {
				update_user_meta( $uid, self::FROZEN, $reason ?: 1 );
			} elseif ( $uid && 'unfreeze' === $do ) {
				delete_user_meta( $uid, self::FROZEN );
			}
			$back = add_query_arg( array( 'member' => $uid, 'done' => $do ), $back );
		}
		wp_safe_redirect( $back );
		exit;
	}
}
