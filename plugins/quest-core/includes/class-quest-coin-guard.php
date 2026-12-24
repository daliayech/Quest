<?php
/**
 * Fair play for coins, plus the invite-a-friend reward.
 *
 *  - Same device or network: each member's recent networks (IP addresses, stored only as
 *    keyed hashes) and browsers (a random "quest_dev" cookie) are remembered. Two accounts
 *    that share one don't earn coins from each other, and can't invite each other.
 *  - Like rings: who each member likes, comments on, scores, follows and shares is counted per day.
 *    Once a day, accounts that mostly interact only with one or two others who do the same
 *    back are flagged: their streak and mission coins stop, and wp-admin lists them.
 *  - Repeated comments: the same comment text posted again doesn't count for missions.
 *  - Invite a friend: each member has an invite link. When a friend who joined through it
 *    finishes a first Co-op quest or service order, the inviter gets coins (most 10 friends).
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Coin_Guard {

	const NETS     = 'quest_seen_nets';
	const DEVICES  = 'quest_seen_devices';
	const PAIRS    = 'quest_coin_pairs';
	const RING     = 'quest_coin_ring';
	const TEXTS    = 'quest_coin_texts';
	const CODE     = 'quest_ref_code';
	const BY       = 'quest_referred_by';
	const FRIENDS  = 'quest_referrals';
	const COOKIE   = 'quest_ref';
	const DEV_KEY  = 'quest_dev';
	const KEEP     = 5;   // networks and browsers remembered per member
	const WINDOW   = 14;  // days of interactions the ring check looks at

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'remember' ), 35 );
		add_action( 'init', array( __CLASS__, 'catch_invite' ), 5 );
		add_action( 'wp_login', array( __CLASS__, 'on_login' ), 10, 2 );
		add_action( 'quest_account_created', array( __CLASS__, 'on_join' ), 5, 2 );
		add_filter( 'quest_coins_same_device', array( __CLASS__, 'filter_same' ), 10, 3 );
		add_action( 'quest_daily', array( __CLASS__, 'find_rings' ) );
		add_action( 'quest_completed', array( __CLASS__, 'on_quest_completed' ), 20 );
		add_action( 'quest_order_completed', array( __CLASS__, 'on_order_completed' ), 20 );
	}

	/* ------------------------------------------------------------------ */
	/* Networks and browsers                                               */
	/* ------------------------------------------------------------------ */

	private static function hash( string $value ): string {
		return substr( hash_hmac( 'sha256', $value, wp_salt( 'auth' ) ), 0, 20 );
	}

	/** This request's network, as a hash. IPv6 addresses count by their /64 (one home or phone). */
	public static function net(): string {
		$ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only hashed.
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		if ( false !== strpos( $ip, ':' ) ) {
			$ip = implode( ':', array_slice( explode( ':', inet_ntop( inet_pton( $ip ) ) ), 0, 4 ) );
		}
		return self::hash( 'ip|' . $ip );
	}

	/** This browser's id cookie, set once for a year. */
	public static function device(): string {
		$id = isset( $_COOKIE[ self::DEV_KEY ] ) ? preg_replace( '/[^a-zA-Z0-9]/', '', (string) wp_unslash( $_COOKIE[ self::DEV_KEY ] ) ) : '';
		if ( strlen( $id ) < 16 && ! headers_sent() ) {
			$id = wp_generate_password( 24, false );
			setcookie( self::DEV_KEY, $id, array( 'expires' => time() + YEAR_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
			$_COOKIE[ self::DEV_KEY ] = $id;
		}
		return strlen( $id ) >= 16 ? self::hash( 'dev|' . $id ) : '';
	}

	private static function add_seen( int $user_id, string $meta, string $hash ): void {
		if ( '' === $hash ) {
			return;
		}
		$list = get_user_meta( $user_id, $meta, true );
		$list = is_array( $list ) ? $list : array();
		if ( reset( $list ) === $hash ) {
			return;
		}
		$list = array_slice( array_values( array_unique( array_merge( array( $hash ), $list ) ) ), 0, self::KEEP );
		update_user_meta( $user_id, $meta, $list );
	}

	/** Once a day per member (and at every log-in), note the network and browser in use. */
	public static function remember(): void {
		$uid = get_current_user_id();
		if ( ! $uid || wp_doing_cron() ) {
			return;
		}
		$dev = self::device();
		if ( get_user_meta( $uid, 'quest_seen_day', true ) === current_time( 'Y-m-d' ) . '|' . $dev . '|' . self::net() ) {
			return;
		}
		update_user_meta( $uid, 'quest_seen_day', current_time( 'Y-m-d' ) . '|' . $dev . '|' . self::net() );
		self::add_seen( $uid, self::NETS, self::net() );
		self::add_seen( $uid, self::DEVICES, $dev );
	}

	public static function on_login( string $login, WP_User $user ): void {
		self::add_seen( $user->ID, self::NETS, self::net() );
		self::add_seen( $user->ID, self::DEVICES, self::device() );
	}

	/** Do two accounts share a recent network or browser? */
	public static function same( int $a, int $b ): bool {
		if ( ! $a || ! $b || $a === $b ) {
			return false;
		}
		foreach ( array( self::NETS, self::DEVICES ) as $meta ) {
			$x = (array) get_user_meta( $a, $meta, true );
			$y = (array) get_user_meta( $b, $meta, true );
			if ( array_intersect( array_filter( $x ), array_filter( $y ) ) ) {
				return true;
			}
		}
		return false;
	}

	public static function filter_same( bool $same, int $a, int $b ): bool {
		return $same || self::same( $a, $b );
	}

	/* ------------------------------------------------------------------ */
	/* Interactions and like rings                                         */
	/* ------------------------------------------------------------------ */

	/** Count one interaction toward the ring check. */
	public static function note( int $user_id, int $target ): void {
		if ( ! $user_id || ! $target || $user_id === $target ) {
			return;
		}
		$day   = current_time( 'Y-m-d' );
		$pairs = get_user_meta( $user_id, self::PAIRS, true );
		$pairs = is_array( $pairs ) ? $pairs : array();
		$cut   = gmdate( 'Y-m-d', strtotime( $day . ' 12:00 UTC' ) - self::WINDOW * DAY_IN_SECONDS );
		$pairs = array_filter( $pairs, fn( $d ) => $d >= $cut, ARRAY_FILTER_USE_KEY );
		$pairs[ $day ][ $target ] = (int) ( $pairs[ $day ][ $target ] ?? 0 ) + 1;
		update_user_meta( $user_id, self::PAIRS, $pairs );
	}

	/** @return array<int, int> who this member interacted with in the window, and how often */
	public static function partners( int $user_id ): array {
		$pairs = get_user_meta( $user_id, self::PAIRS, true );
		$out   = array();
		$cut   = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' 12:00 UTC' ) - self::WINDOW * DAY_IN_SECONDS );
		foreach ( is_array( $pairs ) ? $pairs : array() as $day => $list ) {
			if ( $day < $cut ) {
				continue;
			}
			foreach ( (array) $list as $who => $n ) {
				$out[ (int) $who ] = ( $out[ (int) $who ] ?? 0 ) + (int) $n;
			}
		}
		arsort( $out );
		return $out;
	}

	/** Most of this member's interactions go to at most 2 accounts: returns them, else []. */
	private static function circle( int $user_id ): array {
		$p     = self::partners( $user_id );
		$total = array_sum( $p );
		if ( $total < Quest_Coins::get( 'ring_min' ) ) {
			return array();
		}
		$top = array_slice( $p, 0, 2, true );
		return array_sum( $top ) * 100 >= $total * Quest_Coins::get( 'ring_share' ) ? array_keys( $top ) : array();
	}

	/** Daily: flag accounts whose circles point at each other. */
	public static function find_rings(): void {
		$ids = get_users( array( 'meta_key' => self::PAIRS, 'fields' => 'ID', 'number' => 5000 ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		$circles = array();
		foreach ( $ids as $id ) {
			$circles[ (int) $id ] = self::circle( (int) $id );
		}
		foreach ( $circles as $uid => $circle ) {
			$mutual = array_values( array_filter( $circle, fn( $o ) => in_array( $uid, $circles[ $o ] ?? array(), true ) ) );
			$had    = get_user_meta( $uid, self::RING, true );
			if ( $mutual ) {
				if ( ! is_array( $had ) || empty( $had['cleared'] ) ) {
					update_user_meta( $uid, self::RING, array( 'with' => $mutual, 'at' => current_time( 'mysql', true ) ) );
				}
			} elseif ( is_array( $had ) && empty( $had['cleared'] ) ) {
				delete_user_meta( $uid, self::RING ); // Behaviour changed: the flag lifts by itself.
			}
		}
	}

	/** Flagged and not cleared by an admin: mission and streak coins stop. */
	public static function in_ring( int $user_id ): bool {
		$r = get_user_meta( $user_id, self::RING, true );
		return is_array( $r ) && ! empty( $r['with'] ) && empty( $r['cleared'] );
	}

	/** @return array<int, array> flagged members for wp-admin */
	public static function flagged(): array {
		$out = array();
		foreach ( get_users( array( 'meta_key' => self::RING, 'fields' => 'ID' ) ) as $id ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			$r = get_user_meta( (int) $id, self::RING, true );
			if ( is_array( $r ) && ! empty( $r['with'] ) ) {
				$out[ (int) $id ] = $r;
			}
		}
		return $out;
	}

	/** An admin decided the accounts are fine: keep paying them (until they are cleared again manually). */
	public static function clear( int $user_id ): void {
		$r = get_user_meta( $user_id, self::RING, true );
		if ( is_array( $r ) ) {
			$r['cleared'] = current_time( 'mysql', true );
			update_user_meta( $user_id, self::RING, $r );
		}
	}

	/** The same comment text again (within the last 20) doesn't count. Remembers it either way. */
	public static function repeated( int $user_id, string $text ): bool {
		$norm = self::hash( 'txt|' . mb_strtolower( preg_replace( '/\s+/u', ' ', trim( $text ) ) ) );
		$list = get_user_meta( $user_id, self::TEXTS, true );
		$list = is_array( $list ) ? $list : array();
		$seen = in_array( $norm, $list, true );
		update_user_meta( $user_id, self::TEXTS, array_slice( array_values( array_unique( array_merge( array( $norm ), $list ) ) ), 0, 20 ) );
		return $seen;
	}

	/* ------------------------------------------------------------------ */
	/* Invite a friend                                                     */
	/* ------------------------------------------------------------------ */

	public static function code( int $user_id ): string {
		$code = (string) get_user_meta( $user_id, self::CODE, true );
		if ( '' === $code ) {
			$code = strtolower( wp_generate_password( 8, false ) );
			update_user_meta( $user_id, self::CODE, $code );
		}
		return $code;
	}

	public static function invite_url( int $user_id ): string {
		return add_query_arg( 'ref', self::code( $user_id ), home_url( '/join/' ) );
	}

	public static function by_code( string $code ): int {
		$code = preg_replace( '/[^a-z0-9]/', '', strtolower( $code ) );
		if ( strlen( $code ) < 6 ) {
			return 0;
		}
		$ids = get_users( array( 'meta_key' => self::CODE, 'meta_value' => $code, 'fields' => 'ID', 'number' => 1 ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		return $ids ? (int) $ids[0] : 0;
	}

	/** A visitor who opens an invite link: remember the code for 30 days. */
	public static function catch_invite(): void {
		if ( is_user_logged_in() || empty( $_GET['ref'] ) || headers_sent() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$code = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) wp_unslash( $_GET['ref'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( $code ) {
			setcookie( self::COOKIE, $code, array( 'expires' => time() + 30 * DAY_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
			$_COOKIE[ self::COOKIE ] = $code;
		}
	}

	/** A new account: note the network and browser, then link it to whoever invited it. */
	public static function on_join( int $user_id, string $type ): void {
		self::add_seen( $user_id, self::NETS, self::net() );
		self::add_seen( $user_id, self::DEVICES, self::device() );
		$code    = isset( $_COOKIE[ self::COOKIE ] ) ? (string) wp_unslash( $_COOKIE[ self::COOKIE ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned in by_code().
		$inviter = $code ? self::by_code( $code ) : 0;
		if ( ! $inviter || $inviter === $user_id || self::same( $inviter, $user_id ) ) {
			return; // An account made on the inviter's own network or browser doesn't count.
		}
		update_user_meta( $user_id, self::BY, $inviter );
		$list   = (array) get_user_meta( $inviter, self::FRIENDS, true );
		$list[] = $user_id;
		update_user_meta( $inviter, self::FRIENDS, array_values( array_unique( array_map( 'intval', array_filter( $list ) ) ) ) );
		if ( ! headers_sent() ) {
			setcookie( self::COOKIE, '', array( 'expires' => time() - HOUR_IN_SECONDS, 'path' => COOKIEPATH ?: '/' ) );
		}
	}

	/** @return int[] friends who joined through this member's link */
	public static function friends( int $user_id ): array {
		return array_values( array_filter( array_map( 'intval', (array) get_user_meta( $user_id, self::FRIENDS, true ) ) ) );
	}

	public static function rewarded( int $user_id ): int {
		return count( array_filter( self::friends( $user_id ), fn( $f ) => Quest_Coins::paid( $user_id, 'ref:' . $f ) ) );
	}

	/** A friend finished a first Co-op quest or order: pay whoever invited them, once. */
	public static function reward( int $friend ): void {
		$inviter = (int) get_user_meta( $friend, self::BY, true );
		if ( ! $inviter || Quest_Coins::paid( $inviter, 'ref:' . $friend ) || self::rewarded( $inviter ) >= Quest_Coins::get( 'ref_max' ) || self::same( $inviter, $friend ) ) {
			return;
		}
		Quest_Coins::give( $inviter, array(
			'key'             => 'ref:' . $friend,
			'coins'           => Quest_Coins::get( 'ref_coins' ),
			'method'          => 'first',
			/* translators: %s: friend's name */
			'description'     => sprintf( __( 'Invited friend finished a first quest: %s', 'quest-core' ), get_the_author_meta( 'display_name', $friend ) ),
			'counterparty_id' => $friend,
		) );
	}

	public static function on_quest_completed( int $quest_id ): void {
		self::reward( Quest_Quests::company( $quest_id ) );
		foreach ( Quest_Quests::roles( $quest_id ) as $r ) {
			if ( ! empty( $r['creator'] ) ) {
				self::reward( (int) $r['creator'] );
			}
		}
	}

	public static function on_order_completed( int $order_id ): void {
		self::reward( Quest_Orders::seller( $order_id ) );
		self::reward( Quest_Orders::buyer( $order_id ) );
	}
}
