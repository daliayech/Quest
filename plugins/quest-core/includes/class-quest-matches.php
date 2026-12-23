<?php
/**
 * Quests that fit a creator: an alert when a new one opens on the board, and a reminder by email
 * for creators who haven't visited for a while.
 *
 * A quest fits when one of its open roles asks for a specialty (or occupation) the creator has.
 * A role with no specialty counts for the quest's whole category.
 *
 * Both are choices in Edit profile > Notifications: "New quests to snipe" and "Reminders".
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Matches {

	const NEW_HOOK    = 'quest_new_on_board';
	const REMIND_HOOK = 'quest_remind_run';
	const ANNOUNCED   = '_q_announced';        // post meta: when creators were told
	const NUDGED      = 'quest_mail_reminded'; // user meta: { at: unix time, n: reminders since the last visit }

	const DELAY   = 5 * MINUTE_IN_SECONDS;   // time for the company to fix a mistake before creators hear about it
	const AWAY    = 7 * DAY_IN_SECONDS;      // days without a visit before the first reminder
	const WAITS   = array( 0, 14, 30 );      // days since the previous reminder; after the last one, silence until a visit
	const QUIET   = 3 * DAY_IN_SECONDS;      // no reminder this soon after any other email
	const PER_RUN = 50;                      // reminders per run
	const LISTED  = 3;                       // quests named in a reminder

	public static function init(): void {
		add_action( self::NEW_HOOK, array( __CLASS__, 'tell_creators' ) );
		add_action( 'quest_daily', array( __CLASS__, 'remind' ) );
		add_action( self::REMIND_HOOK, array( __CLASS__, 'remind' ) );
	}

	/* ------------------------------------------------------------------ */
	/* What fits whom                                                      */
	/* ------------------------------------------------------------------ */

	/** On the board, with a role a creator can still snipe. */
	public static function can_snipe( int $quest_id ): bool {
		return 'publish' === get_post_status( $quest_id )
			&& 'recruiting' === Quest_Quests::state( $quest_id )
			&& Quest_Quests::is_open( $quest_id )
			&& (int) get_post_meta( $quest_id, '_q_open_roles', true ) > 0
			&& Quest_Quests::deadline( $quest_id ) >= Quest_Availability::today()
			&& ! Quest_Sanctions::is_suspended( Quest_Quests::company( $quest_id ) );
	}

	/** @return int[] specialties and occupations the open roles ask for */
	public static function wanted( int $quest_id ): array {
		$out = array();
		foreach ( Quest_Quests::roles( $quest_id ) as $role ) {
			if ( 'open' !== $role['status'] ) {
				continue;
			}
			if ( ! empty( $role['specialty'] ) ) {
				$out[] = (int) $role['specialty'];
				continue;
			}
			$category = Quest_Quests::category( $quest_id );
			if ( $category ) {
				$ids = get_terms( array( 'taxonomy' => Quest_Specialties::TAXONOMY, 'parent' => $category->term_id, 'hide_empty' => false, 'fields' => 'ids' ) );
				$out = array_merge( $out, is_array( $ids ) ? array_map( 'intval', $ids ) : array() );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** @return int[] a creator's occupation and specialties */
	private static function skills( int $user_id ): array {
		return array_filter( array_map( 'intval', array_merge( array( get_user_meta( $user_id, 'quest_occupation', true ) ), (array) get_user_meta( $user_id, 'quest_specialties', true ) ) ) );
	}

	/** Not on the quest yet, and no snipe waiting on it. */
	private static function is_free( int $quest_id, int $user_id ): bool {
		return null === Quest_Quests::role_of( $quest_id, $user_id ) && null === Quest_Trades::pitch_of( $quest_id, $user_id );
	}

	/* ------------------------------------------------------------------ */
	/* New on the board                                                    */
	/* ------------------------------------------------------------------ */

	/** Called when a quest is published or its sheet saved: creators are told once per quest. */
	public static function announce( int $quest_id ): void {
		if ( ! get_post_meta( $quest_id, self::ANNOUNCED, true ) && self::can_snipe( $quest_id ) && ! wp_next_scheduled( self::NEW_HOOK, array( $quest_id ) ) ) {
			wp_schedule_single_event( time() + self::DELAY, self::NEW_HOOK, array( $quest_id ) );
		}
	}

	/** Cron: alert every creator the quest fits. */
	public static function tell_creators( int $quest_id ): void {
		if ( get_post_meta( $quest_id, self::ANNOUNCED, true ) || ! self::can_snipe( $quest_id ) ) {
			return;
		}
		$wanted = self::wanted( $quest_id );
		if ( ! $wanted || ! add_post_meta( $quest_id, self::ANNOUNCED, time(), true ) ) {
			return;
		}
		$ids     = get_objects_in_term( $wanted, Quest_Specialties::TAXONOMY ); // Members, but posts can carry these terms too.
		$company = Quest_Quests::company( $quest_id );
		foreach ( is_array( $ids ) ? array_unique( array_map( 'intval', $ids ) ) : array() as $uid ) {
			if ( 'creator' === Quest_Accounts::role_of( $uid ) && array_intersect( $wanted, self::skills( $uid ) ) && ! Quest_Sanctions::is_suspended( $uid ) && self::is_free( $quest_id, $uid ) ) {
				Quest_Notify::send( $uid, 'quest_new', $quest_id, $company );
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* Reminders                                                           */
	/* ------------------------------------------------------------------ */

	/** Unix time of the last day the member was on Quest. */
	private static function last_visit( WP_User $user ): int {
		$day = strtok( (string) get_user_meta( $user->ID, 'quest_seen_day', true ), '|' ); // Written by Quest_Coin_Guard.
		return (int) ( $day ? strtotime( $day . ' UTC' ) : strtotime( $user->user_registered . ' UTC' ) );
	}

	/** Is it time to remind this creator? Returns how many reminders they already got since their last visit, or null. */
	private static function due( WP_User $user ): ?int {
		$seen = self::last_visit( $user );
		if ( $seen > time() - self::AWAY || ! Quest_Mail::wants( $user->ID, 'reminder' ) || ! Quest_Accounts::is_onboarded( $user->ID ) || Quest_Sanctions::is_suspended( $user->ID ) ) {
			return null;
		}
		$last = (array) get_user_meta( $user->ID, self::NUDGED, true );
		$at   = (int) ( $last['at'] ?? 0 );
		$n    = $at > $seen + DAY_IN_SECONDS ? (int) ( $last['n'] ?? 0 ) : 0; // They came back since: start over.
		if ( ! isset( self::WAITS[ $n ] ) || $at > time() - self::WAITS[ $n ] * DAY_IN_SECONDS || (int) get_user_meta( $user->ID, Quest_Mail::META_LAST, true ) > time() - self::QUIET ) {
			return null;
		}
		return $n;
	}

	/** Cron, once a day: "3 quests are ready for you" to creators who have been away. */
	public static function remind(): void {
		if ( ! Quest_Mail::settings()['on'] ) {
			return;
		}
		$quests = array(); // quest id => what it asks for, newest first
		foreach ( Quest_Quests::board( array( 'snipe' => 1 ), 1, 200 )['posts'] as $p ) {
			if ( self::can_snipe( $p->ID ) ) {
				$quests[ $p->ID ] = self::wanted( $p->ID );
			}
		}
		$sent  = 0;
		$fails = 0;
		foreach ( $quests ? get_users( array( 'role' => Quest_Roles::CREATOR, 'fields' => 'ID', 'orderby' => 'ID' ) ) : array() as $uid ) {
			$user = get_userdata( (int) $uid );
			$n    = $user ? self::due( $user ) : null;
			if ( null === $n ) {
				continue;
			}
			$skills = self::skills( $user->ID );
			$fit    = array_keys( array_filter( $quests, fn( $wanted, $id ) => array_intersect( $wanted, $skills ) && self::is_free( $id, $user->ID ), ARRAY_FILTER_USE_BOTH ) );
			if ( ! $fit ) {
				continue;
			}
			update_user_meta( $user->ID, self::NUDGED, array( 'at' => time(), 'n' => $n + 1 ) ); // First, so a crash never sends it twice.
			if ( Quest_Mail::send_reminder( $user, $fit ) ) {
				$fails = 0;
			} else {
				update_user_meta( $user->ID, self::NUDGED, array( 'at' => $n ? time() - self::WAITS[ $n ] * DAY_IN_SECONDS : 0, 'n' => $n ) );
				if ( ++$fails >= 3 ) {
					return; // The mail server is down. Tomorrow's run tries again.
				}
			}
			if ( ++$sent >= self::PER_RUN ) {
				if ( ! wp_next_scheduled( self::REMIND_HOOK ) ) {
					wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::REMIND_HOOK );
				}
				return;
			}
		}
	}
}
