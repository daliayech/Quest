<?php
/**
 * Visibility boosts, paid with coins (Quest_Coins). A boost gives one item a few reserved
 * "Recommended" spots in lists for 1, 3 or 7 days. It never changes XP, ranks, ratings,
 * badges or the leaderboards.
 *
 * How a list fills its spots (fill()):
 *  - reserved positions only (20 results: 2, 7 and 14; Feed: 1 in 8; Showcase: 2 a page);
 *  - only boosted items that pass the same search and filters as the list can enter;
 *  - quality floor: no warning badge, and an overall of at least 40/100 once rated 3+ times;
 *  - pacing: each boost aims for a view target (5 views per coin) spread over its days; the
 *    boost furthest behind its target gets the next spot, so every booster gets a fair turn;
 *  - one viewer sees the same boosted item in a spot at most 3 times a day;
 *  - an item already on the page keeps its place (with the label) instead of a second spot;
 *  - when nothing matches, the spot stays normal.
 * A boost that ends below half its view target gets back the coins for the missing views.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Boosts {

	const OPTION = 'quest_boosts';
	const DAYS   = array( 1, 3, 7 );
	const AHEAD  = 14; // days ahead a boost can be scheduled

	/** @var array<string, object[]> Running boosts by kind, for this request. */
	private static array $active = array();
	/** @var object[]|null Boosts waiting to start, for this request. */
	private static ?array $waiting = null;

	/** @var array<string, int> "kind:id" => boost id, for items placed in a spot on this page. */
	private static array $placed = array();

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'track_click' ), 1 );
		add_action( 'quest_daily', array( __CLASS__, 'sweep' ) );
		add_action( 'shutdown', array( __CLASS__, 'maybe_sweep' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Storage                                                             */
	/* ------------------------------------------------------------------ */

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'quest_boosts';
	}

	public static function seen_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'quest_boost_seen';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			kind varchar(20) NOT NULL,
			object_id bigint(20) unsigned NOT NULL,
			days smallint(5) unsigned NOT NULL DEFAULT 1,
			coins int(11) NOT NULL DEFAULT 0,
			target int(11) NOT NULL DEFAULT 0,
			views int(11) NOT NULL DEFAULT 0,
			clicks int(11) NOT NULL DEFAULT 0,
			starts_at datetime NOT NULL,
			ends_at datetime NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			refund int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY kind_status (kind, status, ends_at),
			KEY user_status (user_id, status)
		) {$charset};" );
		dbDelta( 'CREATE TABLE ' . self::seen_table() . " (
			boost_id bigint(20) unsigned NOT NULL,
			viewer varchar(40) NOT NULL,
			day char(10) NOT NULL,
			n smallint(5) unsigned NOT NULL DEFAULT 0,
			clicked tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (boost_id, viewer, day)
		) {$charset};" );
	}

	/* ------------------------------------------------------------------ */
	/* Settings and prices                                                 */
	/* ------------------------------------------------------------------ */

	/** What can be boosted, who owns it, and its prices in coins for 1 / 3 / 7 days. */
	public static function kinds(): array {
		return array(
			'profile' => array( 'label' => __( 'Profile', 'quest-core' ), 'role' => 'creator', 'prices' => array( 50, 120, 250 ), 'where' => __( 'Members search and the creator finder companies use on quests.', 'quest-core' ) ),
			'solo'    => array( 'label' => __( 'Solo quest', 'quest-core' ), 'role' => 'creator', 'prices' => array( 30, 75, 150 ), 'where' => __( 'The Feed and the Showcase “Work” view.', 'quest-core' ) ),
			'service' => array( 'label' => __( 'Service', 'quest-core' ), 'role' => 'creator', 'prices' => array( 40, 100, 200 ), 'where' => __( 'Showcase category and search pages.', 'quest-core' ) ),
			'quest'   => array( 'label' => __( 'Open quest', 'quest-core' ), 'role' => 'company', 'prices' => array( 40, 100, 200 ), 'where' => __( 'The quest board, including “Roles open to snipe”.', 'quest-core' ) ),
			'company' => array( 'label' => __( 'Company profile', 'quest-core' ), 'role' => 'company', 'prices' => array( 50, 120, 250 ), 'where' => __( 'Members search.', 'quest-core' ) ),
		);
	}

	public static function defaults(): array {
		$out = array(
			'views_per_coin' => 5,
			'max_running'    => 3,
			'min_overall'    => 40,
			'viewer_cap'     => 3,
			'refund_below'   => 50,
			'disc_gold'      => 10,
			'disc_diamond'   => 20,
		);
		foreach ( self::kinds() as $k => $kind ) {
			foreach ( self::DAYS as $i => $d ) {
				$out[ "{$k}_{$d}" ] = $kind['prices'][ $i ];
			}
		}
		return $out;
	}

	public static function field_labels(): array {
		$out = array(
			'views_per_coin' => __( 'View target: views per coin spent', 'quest-core' ),
			'max_running'    => __( 'Most running boosts per account', 'quest-core' ),
			'min_overall'    => __( 'Quality floor: least overall (out of 100)', 'quest-core' ),
			'viewer_cap'     => __( 'Times one person sees the same boosted spot a day', 'quest-core' ),
			'refund_below'   => __( 'Refund missing views when a boost ends below this % of its target', 'quest-core' ),
			'disc_gold'      => __( 'Rank perk: Gold and Platinum discount (%)', 'quest-core' ),
			'disc_diamond'   => __( 'Rank perk: Diamond and above discount (%)', 'quest-core' ),
		);
		foreach ( self::kinds() as $k => $kind ) {
			foreach ( self::DAYS as $d ) {
				/* translators: 1: what is boosted, 2: days */
				$out[ "{$k}_{$d}" ] = sprintf( _n( '%1$s boost, %2$d day (coins)', '%1$s boost, %2$d days (coins)', $d, 'quest-core' ), $kind['label'], $d );
			}
		}
		return $out;
	}

	public static function get( string $key ): int {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		return (int) ( $saved[ $key ] ?? self::defaults()[ $key ] ?? 0 );
	}

	public static function save_settings( array $in ): void {
		$out = array();
		foreach ( array_keys( self::defaults() ) as $key ) {
			if ( isset( $in[ $key ] ) && '' !== $in[ $key ] ) {
				$out[ $key ] = max( 0, (int) $in[ $key ] );
			}
		}
		update_option( self::OPTION, $out, false );
	}

	/** Rank perk for creators: Gold and Platinum pay 10% less, Diamond and above 20% less. */
	public static function discount( int $user_id ): int {
		if ( 'creator' !== Quest_Accounts::role_of( $user_id ) ) {
			return 0;
		}
		$rank = Quest_Rewards::rank_for_points( Quest_Rewards::rank_points( $user_id ) );
		if ( in_array( $rank, array( 'diamond', 'master', 'grandmaster' ), true ) ) {
			return self::get( 'disc_diamond' );
		}
		return in_array( $rank, array( 'gold', 'platinum' ), true ) ? self::get( 'disc_gold' ) : 0;
	}

	public static function price( int $user_id, string $kind, int $days ): int {
		$base = self::get( "{$kind}_{$days}" );
		return (int) ceil( $base * ( 100 - min( 90, self::discount( $user_id ) ) ) / 100 );
	}

	/* ------------------------------------------------------------------ */
	/* Who can boost what                                                  */
	/* ------------------------------------------------------------------ */

	/** The member who owns an item, or 0. */
	public static function owner( string $kind, int $object_id ): int {
		switch ( $kind ) {
			case 'profile':
				return 'creator' === Quest_Accounts::role_of( $object_id ) ? $object_id : 0;
			case 'company':
				return 'company' === Quest_Accounts::role_of( $object_id ) ? $object_id : 0;
			case 'solo':
				$p = get_post( $object_id );
				return $p && 'publish' === $p->post_status && Quest_Solo::is_solo( $p ) ? (int) $p->post_author : 0;
			case 'service':
				$p = get_post( $object_id );
				return $p && 'publish' === $p->post_status && Quest_Services::POST_TYPE === $p->post_type ? (int) $p->post_author : 0;
			case 'quest':
				return Quest_Quests::get( $object_id ) ? Quest_Quests::company( $object_id ) : 0;
		}
		return 0;
	}

	public static function title( string $kind, int $object_id ): string {
		switch ( $kind ) {
			case 'profile':
			case 'company':
				return (string) get_the_author_meta( 'display_name', $object_id );
			case 'solo':
				return Quest_Solo::title( $object_id );
		}
		return get_the_title( $object_id );
	}

	public static function item_url( string $kind, int $object_id ): string {
		switch ( $kind ) {
			case 'profile':
			case 'company':
				return Quest_Profiles::profile_url( $object_id );
			case 'solo':
				return Quest_Solo::url( $object_id );
			case 'service':
				return Quest_Services::url( $object_id );
		}
		return Quest_Quests::url( $object_id );
	}

	/** Why an item can't be boosted right now, or '' when it can. */
	public static function blocked( int $user_id, string $kind, int $object_id ): string {
		if ( ! isset( self::kinds()[ $kind ] ) || self::owner( $kind, $object_id ) !== $user_id ) {
			return __( 'Only the owner can boost this.', 'quest-core' );
		}
		if ( Quest_Coins::frozen( $user_id ) ) {
			return __( 'Your wallet is frozen. Contact Quest support.', 'quest-core' );
		}
		if ( in_array( $kind, array( 'profile', 'company' ), true ) && Quest_Badges::warnings( $user_id ) ) {
			return __( 'Your profile has a warning badge. You can boost it again once the warning clears.', 'quest-core' );
		}
		if ( 'quest' === $kind && ( ! Quest_Companies::is_verified( $user_id ) || 'recruiting' !== Quest_Quests::state( $object_id ) || ! Quest_Quests::is_open( $object_id ) ) ) {
			return __( 'Only an open quest on the quest board, from a verified company, can be boosted.', 'quest-core' );
		}
		if ( self::running_for( $kind, $object_id ) ) {
			return __( 'This already has a boost running.', 'quest-core' );
		}
		if ( self::waiting_for( $kind, $object_id ) ) {
			return __( 'This already has a boost waiting to start.', 'quest-core' );
		}
		if ( count( self::running_of( $user_id ) ) + count( self::waiting_of( $user_id ) ) >= self::get( 'max_running' ) ) {
			/* translators: %d: most boosts */
			return sprintf( __( 'You already have %d boosts running, the most at one time.', 'quest-core' ), self::get( 'max_running' ) );
		}
		return '';
	}

	/* ------------------------------------------------------------------ */
	/* Starting and ending                                                 */
	/* ------------------------------------------------------------------ */

	/** @return int|WP_Error The new boost id. */
	public static function start( int $user_id, string $kind, int $object_id, int $days, int $starts = 0 ) {
		if ( ! in_array( $days, self::DAYS, true ) ) {
			return new WP_Error( 'boost', __( 'Pick 1, 3 or 7 days.', 'quest-core' ) );
		}
		$now    = time();
		$starts = $starts > $now + 5 * MINUTE_IN_SECONDS ? $starts : $now; // A time in the past (or the next minutes) means now.
		if ( $starts > $now + self::AHEAD * DAY_IN_SECONDS ) {
			/* translators: %d: days */
			return new WP_Error( 'boost', sprintf( __( 'A boost can start at most %d days from now.', 'quest-core' ), self::AHEAD ) );
		}
		$why = self::blocked( $user_id, $kind, $object_id );
		if ( $why ) {
			return new WP_Error( 'boost', $why );
		}
		$coins = self::price( $user_id, $kind, $days );
		/* translators: 1: what is boosted, 2: its name, 3: days */
		$desc  = sprintf( _n( '%1$s boost: %2$s (%3$d day)', '%1$s boost: %2$s (%3$d days)', $days, 'quest-core' ), self::kinds()[ $kind ]['label'], self::title( $kind, $object_id ), $days );
		$row   = Quest_Coins::spend( $user_id, array( 'coins' => $coins, 'type' => 'boost', 'description' => $desc, 'object_type' => $kind, 'object_id' => $object_id ) );
		if ( ! $row ) {
			return new WP_Error( 'boost', __( 'Not enough coins for this boost.', 'quest-core' ) );
		}
		global $wpdb;
		$wpdb->insert( self::table(), array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'user_id'   => $user_id,
			'kind'      => $kind,
			'object_id' => $object_id,
			'days'      => $days,
			'coins'     => $coins,
			'target'    => max( 1, $coins * self::get( 'views_per_coin' ) ),
			'starts_at' => gmdate( 'Y-m-d H:i:s', $starts ),
			'ends_at'   => gmdate( 'Y-m-d H:i:s', $starts + $days * DAY_IN_SECONDS ),
			'status'    => 'active',
		) );
		self::$active  = array();
		self::$waiting = null;
		return (int) $wpdb->insert_id;
	}

	/** Called from the /coins/ form handler. */
	public static function handle_form( int $user_id, string $do ): void {
		$kind = sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- checked by Quest_Coins::handle_form.
		$obj  = absint( $_POST['object'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		$days = absint( $_POST['days'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'cancel' === sanitize_key( wp_unslash( $_POST['when'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::cancel( $user_id, absint( $_POST['boost'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$at = 0;
		if ( 'later' === sanitize_key( wp_unslash( $_POST['when'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$raw = sanitize_text_field( wp_unslash( $_POST['starts_at'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
			$dt  = DateTime::createFromFormat( 'Y-m-d\TH:i', $raw, wp_timezone() );
			if ( ! $dt ) {
				Quest_Profiles::notice( 'error', __( 'Pick the day and time the boost should start.', 'quest-core' ) );
				return;
			}
			$at = $dt->getTimestamp();
		}
		$res = self::start( $user_id, $kind, $obj, $days, $at );
		if ( is_wp_error( $res ) ) {
			Quest_Profiles::notice( 'error', $res->get_error_message() );
			return;
		}
		if ( $at > time() + 5 * MINUTE_IN_SECONDS ) {
			/* translators: 1: item name, 2: date and time */
			Quest_Profiles::notice( 'success', sprintf( __( 'Your boost for “%1$s” will start on %2$s. You can cancel it for a full refund until then.', 'quest-core' ), self::title( $kind, $obj ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $at ) ) );
			return;
		}
		/* translators: %s: item name */
		Quest_Profiles::notice( 'success', sprintf( __( 'Your boost for “%s” is running. It shows as “Recommended”; its results are below.', 'quest-core' ), self::title( $kind, $obj ) ) );
	}

	/** Cancel a boost that hasn't started yet: every coin comes back. */
	public static function cancel( int $user_id, int $id ): void {
		global $wpdb;
		$b = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE id = %d AND user_id = %d AND status = 'active' AND starts_at > %s", $id, $user_id, gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB
		if ( ! $b ) {
			Quest_Profiles::notice( 'error', __( 'That boost has already started, so it can no longer be cancelled.', 'quest-core' ) );
			return;
		}
		$wpdb->update( self::table(), array( 'status' => 'cancelled', 'refund' => (int) $b->coins ), array( 'id' => $b->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		Quest_Coins::give( $user_id, array(
			'key'         => 'boostcancel:' . $b->id,
			'coins'       => (int) $b->coins,
			'type'        => 'refund',
			'method'      => 'refund',
			/* translators: %s: item name */
			'description' => sprintf( __( 'Boost cancelled before it started: “%s”', 'quest-core' ), self::title( $b->kind, (int) $b->object_id ) ),
			'object_type' => $b->kind,
			'object_id'   => (int) $b->object_id,
		) );
		self::$active = array();
		self::$waiting = null;
		/* translators: %s: item name */
		Quest_Profiles::notice( 'success', sprintf( __( 'The boost for “%s” is cancelled and its coins are back in your wallet.', 'quest-core' ), self::title( $b->kind, (int) $b->object_id ) ) );
	}

	/** End boosts whose time is up, and refund missing views when the site was quiet. */
	public static function sweep(): void {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE status = 'active' AND ends_at <= %s LIMIT 200", gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $b ) {
			$refund = 0;
			if ( $b->target > 0 && $b->views * 100 < $b->target * self::get( 'refund_below' ) ) {
				$refund = (int) floor( $b->coins * ( $b->target - $b->views ) / $b->target );
			}
			$wpdb->update( self::table(), array( 'status' => 'ended', 'refund' => $refund ), array( 'id' => $b->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $refund > 0 ) {
				Quest_Coins::give( (int) $b->user_id, array(
					'key'         => 'boostrefund:' . $b->id,
					'coins'       => $refund,
					'type'        => 'refund',
					'method'      => 'refund',
					/* translators: 1: item name, 2: views, 3: view target */
					'description' => sprintf( __( 'Boost refund: “%1$s” reached %2$s of %3$s views', 'quest-core' ), self::title( $b->kind, (int) $b->object_id ), number_format_i18n( (int) $b->views ), number_format_i18n( (int) $b->target ) ),
					'object_type' => $b->kind,
					'object_id'   => (int) $b->object_id,
				) );
			}
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::seen_table() . ' WHERE day < %s', gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}

	/** Ending boosts shouldn't wait for the daily job: look every 10 minutes. */
	public static function maybe_sweep(): void {
		if ( get_transient( 'quest_boost_sweep' ) ) {
			return;
		}
		set_transient( 'quest_boost_sweep', 1, 10 * MINUTE_IN_SECONDS );
		self::sweep();
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	/** @return object[] running boosts of one kind */
	public static function active( string $kind ): array {
		if ( ! isset( self::$active[ $kind ] ) ) {
			global $wpdb;
			$now = gmdate( 'Y-m-d H:i:s' );
			self::$active[ $kind ] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE kind = %s AND status = 'active' AND starts_at <= %s AND ends_at > %s", $kind, $now, $now ) ) ?: array(); // phpcs:ignore WordPress.DB
		}
		return self::$active[ $kind ];
	}

	public static function running_for( string $kind, int $object_id ): ?object {
		foreach ( self::active( $kind ) as $b ) {
			if ( (int) $b->object_id === $object_id ) {
				return $b;
			}
		}
		return null;
	}

	/** @return object[] boosts paid for that start later */
	public static function waiting(): array {
		if ( null === self::$waiting ) {
			global $wpdb;
			self::$waiting = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE status = 'active' AND starts_at > %s ORDER BY starts_at", gmdate( 'Y-m-d H:i:s' ) ) ) ?: array(); // phpcs:ignore WordPress.DB
		}
		return self::$waiting;
	}

	public static function waiting_for( string $kind, int $object_id ): ?object {
		foreach ( self::waiting() as $b ) {
			if ( $b->kind === $kind && (int) $b->object_id === $object_id ) {
				return $b;
			}
		}
		return null;
	}

	public static function waiting_of( int $user_id ): array {
		return array_values( array_filter( self::waiting(), fn( $b ) => (int) $b->user_id === $user_id ) );
	}

	public static function running_of( int $user_id ): array {
		$out = array();
		foreach ( array_keys( self::kinds() ) as $k ) {
			foreach ( self::active( $k ) as $b ) {
				if ( (int) $b->user_id === $user_id ) {
					$out[] = $b;
				}
			}
		}
		return $out;
	}

	/** A member's boosts, newest first, with their results. */
	public static function history( int $user_id, int $limit = 20 ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE user_id = %d ORDER BY id DESC LIMIT %d', $user_id, $limit ) ) ?: array(); // phpcs:ignore WordPress.DB
	}

	/** The "Recommended" chip for an item with a running boost (wherever it shows in a list). */
	public static function label( string $kind, int $object_id ): string {
		if ( ! self::running_for( $kind, $object_id ) ) {
			return '';
		}
		return '<span class="q-rec" title="' . esc_attr__( 'Recommended: its owner boosted it with coins. Boosts never change XP, ranks or ratings.', 'quest-core' ) . '"><svg viewBox="0 0 24 24" width="12" height="12" aria-hidden="true"><path d="M12 2l2.6 6.6L21 9.3l-5 4.5 1.5 6.7L12 17l-5.5 3.5L8 13.8 3 9.3l6.4-.7z" fill="currentColor"/></svg>' . esc_html__( 'Recommended', 'quest-core' ) . '</span>';
	}

	/** A link that counts a click when the item sits in a boosted spot on this page. */
	public static function link( string $url, string $kind, int $object_id ): string {
		$b = self::$placed[ $kind . ':' . $object_id ] ?? 0;
		return $b ? add_query_arg( 'qrec', $b, $url ) : $url;
	}

	public static function placed( string $kind, int $object_id ): bool {
		return isset( self::$placed[ $kind . ':' . $object_id ] );
	}

	/* ------------------------------------------------------------------ */
	/* Filling the spots                                                   */
	/* ------------------------------------------------------------------ */

	private static function viewer(): string {
		$uid = get_current_user_id();
		if ( $uid ) {
			return 'u' . $uid;
		}
		$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
		$ua = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) );
		return 'v' . substr( hash_hmac( 'sha256', $ip . '|' . $ua, wp_salt( 'nonce' ) ), 0, 24 );
	}

	private static function seen_today( int $boost_id, string $viewer ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT n FROM ' . self::seen_table() . ' WHERE boost_id = %d AND viewer = %s AND day = %s', $boost_id, $viewer, gmdate( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB
	}

	private static function count_view( object $b, string $viewer ): void {
		global $wpdb;
		$day = gmdate( 'Y-m-d' );
		$t   = self::seen_table();
		if ( ! $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET n = n + 1 WHERE boost_id = %d AND viewer = %s AND day = %s", $b->id, $viewer, $day ) ) ) { // phpcs:ignore WordPress.DB
			$wpdb->insert( $t, array( 'boost_id' => $b->id, 'viewer' => $viewer, 'day' => $day, 'n' => 1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET views = views + 1 WHERE id = %d', $b->id ) ); // phpcs:ignore WordPress.DB
		$b->views++;
	}

	/** Clicks on a boosted spot: once per viewer per boost per day; the owner's own clicks don't count. */
	public static function track_click(): void {
		$id = absint( $_GET['qrec'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $id ) {
			return;
		}
		global $wpdb;
		$b = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
		if ( ! $b || (int) $b->user_id === get_current_user_id() ) {
			return;
		}
		$v   = self::viewer();
		$day = gmdate( 'Y-m-d' );
		$t   = self::seen_table();
		$ok  = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET clicked = 1 WHERE boost_id = %d AND viewer = %s AND day = %s AND clicked = 0", $id, $v, $day ) ); // phpcs:ignore WordPress.DB
		if ( $ok ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET clicks = clicks + 1 WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
		}
	}

	/** Below the quality floor: a warning badge, or rated 3+ times with an overall under 40. */
	private static function below_floor( object $b ): bool {
		$owner = (int) $b->user_id;
		if ( Quest_Badges::warnings( $owner ) ) {
			return true;
		}
		$min = self::get( 'min_overall' );
		if ( 'solo' === $b->kind || 'service' === $b->kind ) {
			$s = 'solo' === $b->kind ? Quest_Solo::score( (int) $b->object_id ) : Quest_Services::score( (int) $b->object_id );
			return null !== $s['overall'] && $s['count'] >= 3 && $s['overall'] < $min;
		}
		if ( 'profile' === $b->kind ) {
			$stats   = Quest_Rewards::stats( $owner, 'creator' );
			$overall = Quest_Rewards::overall( $stats );
			$count   = $stats ? max( array_map( fn( $s ) => (int) $s['count'], $stats ) ) : 0;
			return null !== $overall && $count >= 3 && $overall < $min;
		}
		return false;
	}

	/** How far behind its even pace a boost is (0 = on pace or ahead, so it waits). */
	private static function behind( object $b ): float {
		$start = strtotime( $b->starts_at . ' UTC' );
		$end   = strtotime( $b->ends_at . ' UTC' );
		$span  = max( 1, $end - $start );
		$done  = min( 1, ( time() - $start + HOUR_IN_SECONDS ) / $span ); // An hour of head start so a new boost shows at once.
		$want  = $b->target * $done;
		return max( 0, ( $want - $b->views ) / max( 1, $b->target ) );
	}

	/**
	 * Put boosted items into a list's reserved spots.
	 *
	 * @param string[] $kinds  Boost kinds this list can show.
	 * @param array    $items  The page as the list would show it.
	 * @param callable $id_of  fn( $item ): array{0:string kind, 1:int id} for an item already on the page.
	 * @param callable $match  fn( int[] $ids, string $kind ): array<int, mixed> boosted items that pass the list's
	 *                         search and filters, keyed by id, in the list's own item shape.
	 * @param int[]    $slots  1-based positions of the reserved spots.
	 * @param array    $skip   Owners whose boosts can't show here (e.g. people the viewer follows).
	 * @return array The page with boosted items in their spots.
	 */
	public static function fill( array $kinds, array $items, callable $id_of, callable $match, array $slots, array $skip = array() ): array {
		$viewer_id = get_current_user_id();
		$viewer    = self::viewer();
		$on_page   = array();
		foreach ( $items as $it ) {
			[ $k, $id ] = $id_of( $it );
			$on_page[ $k . ':' . $id ] = true;
		}
		$cands = array();
		foreach ( $kinds as $kind ) {
			foreach ( self::active( $kind ) as $b ) {
				if ( isset( $on_page[ $kind . ':' . $b->object_id ] ) || (int) $b->user_id === $viewer_id || in_array( (int) $b->user_id, $skip, true ) ) {
					continue;
				}
				$cands[ $kind ][ (int) $b->object_id ] = $b;
			}
		}
		$slots = array_values( array_filter( $slots, fn( $s ) => $s <= count( $items ) + 1 ) );
		if ( ! $cands || ! $slots ) {
			return $items;
		}
		$pool = array();
		foreach ( $cands as $kind => $list ) {
			$found = $match( array_keys( $list ), $kind );
			foreach ( $found as $id => $item ) {
				$b = $list[ $id ] ?? null;
				if ( ! $b || self::below_floor( $b ) || self::seen_today( (int) $b->id, $viewer ) >= self::get( 'viewer_cap' ) ) {
					continue;
				}
				$behind = self::behind( $b );
				if ( $behind <= 0 ) {
					continue;
				}
				$pool[] = array( 'b' => $b, 'item' => $item, 'score' => $behind );
			}
		}
		usort( $pool, fn( $x, $y ) => $y['score'] <=> $x['score'] );
		foreach ( $slots as $i => $pos ) {
			if ( ! isset( $pool[ $i ] ) ) {
				break;
			}
			$p = $pool[ $i ];
			array_splice( $items, $pos - 1, 0, array( $p['item'] ) );
			self::$placed[ $p['b']->kind . ':' . $p['b']->object_id ] = (int) $p['b']->id;
			self::count_view( $p['b'], $viewer );
		}
		return $items;
	}

	/** Reserved spots for a list of $per results: 2, 7 and 14 of 20, scaled for other sizes. */
	public static function slots( int $per ): array {
		if ( $per <= 12 ) {
			return array( 2, 7 );
		}
		return array( 2, 7, 14 );
	}

	/* ------------------------------------------------------------------ */
	/* The Boost button and its pop-up                                     */
	/* ------------------------------------------------------------------ */

	/** A "Boost" button with its pop-up, for the item's owner only. */
	public static function button( string $kind, int $object_id, string $class = 'q-btn q-btn--ghost q-btn--small' ): string {
		$uid = get_current_user_id();
		if ( ! $uid || self::owner( $kind, $object_id ) !== $uid ) {
			return '';
		}
		$running = self::running_for( $kind, $object_id );
		$waiting = $running ? null : self::waiting_for( $kind, $object_id );
		ob_start();
		$boost_kind = $kind;
		$boost_obj  = $object_id;
		$boost_cls  = $class;
		include QUEST_CORE_DIR . 'templates/partials/boost-button.php';
		return (string) ob_get_clean();
	}
}
