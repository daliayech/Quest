<?php
/**
 * XP, levels, stats, titles, badges and borders: the numbers and catalogs behind the Stats tab.
 *
 * XP is earned in step 7 (reviews and XP). Until then everyone is level 1 with 0 XP,
 * and the Stats tab shows what can be unlocked. Numbers follow the approved spec and
 * will become editable in the admin (step 10).
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Rewards {

	/* ------------------------------------------------------------------ */
	/* XP and levels                                                       */
	/* ------------------------------------------------------------------ */

	/** Total XP needed to reach a level: 150 × L × (L − 1). Level 1 = 0, level 2 = 300, level 3 = 900… */
	public static function xp_for_level( int $level ): int {
		return 150 * $level * ( $level - 1 );
	}

	public static function xp( int $user_id ): int {
		return max( 0, (int) get_user_meta( $user_id, 'quest_xp', true ) );
	}

	public static function level_from_xp( int $xp ): int {
		$level = 1;
		while ( $level < 200 && self::xp_for_level( $level + 1 ) <= $xp ) {
			$level++;
		}
		return $level;
	}

	/** @return array{xp:int, level:int, from:int, to:int, into:int, need:int, percent:float} */
	public static function progress( int $user_id ): array {
		$xp    = self::xp( $user_id );
		$level = self::level_from_xp( $xp );
		$from  = self::xp_for_level( $level );
		$to    = self::xp_for_level( $level + 1 );
		return array(
			'xp'      => $xp,
			'level'   => $level,
			'from'    => $from,
			'to'      => $to,
			'into'    => $xp - $from,
			'need'    => $to - $xp,
			'percent' => $to > $from ? round( 100 * ( $xp - $from ) / ( $to - $from ), 1 ) : 0,
		);
	}

	/* ------------------------------------------------------------------ */
	/* Stats (star ratings)                                                */
	/* ------------------------------------------------------------------ */

	/** Creators: the six stats companies rate after a Co-op quest. Companies: what creators rate them on. */
	public static function stat_keys( string $role ): array {
		if ( 'company' === $role ) {
			return array(
				'clear_brief'   => __( 'Clear brief', 'quest-core' ),
				'communication' => __( 'Communication', 'quest-core' ),
				'fair_feedback' => __( 'Fair feedback', 'quest-core' ),
				'deadlines'     => __( 'Respects deadlines', 'quest-core' ),
			);
		}
		return array(
			'quality'          => __( 'Quality', 'quest-core' ),
			'communication'    => __( 'Communication', 'quest-core' ),
			'speed'            => __( 'Speed', 'quest-core' ),
			'creativity'       => __( 'Creativity', 'quest-core' ),
			'adaptability'     => __( 'Adaptability', 'quest-core' ),
			'professionalism'  => __( 'Professionalism', 'quest-core' ),
		);
	}

	/** Each stat is scored out of this by the reviewer. */
	const STAT_MAX = 20;

	/**
	 * Every stat's value is the average of all scores it received (out of 20).
	 * @return array<string, array{label:string, avg:float, count:int}>
	 */
	public static function stats( int $user_id, string $role ): array {
		$saved = get_user_meta( $user_id, 'quest_stats', true );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array();
		foreach ( self::stat_keys( $role ) as $key => $label ) {
			$out[ $key ] = array(
				'label' => $label,
				'avg'   => round( (float) ( $saved[ $key ]['avg'] ?? 0 ), 2 ),
				'count' => (int) ( $saved[ $key ]['count'] ?? 0 ),
			);
		}
		return $out;
	}

	/** Overall rating out of 100: the stats together. Null when nothing is rated yet. */
	public static function overall( array $stats ): ?int {
		$rated = array_filter( $stats, fn( $s ) => $s['count'] > 0 );
		if ( ! $rated ) {
			return null;
		}
		$avg = array_sum( array_column( $rated, 'avg' ) ) / count( $rated );
		return (int) round( $avg / self::STAT_MAX * 100 );
	}

	/**
	 * Add one review's scores (stat key => 0..20) to the running averages.
	 * Called by the review system (step 7). Returns the review's average out of 20.
	 */
	public static function add_scores( int $user_id, array $scores ): float {
		$saved = get_user_meta( $user_id, 'quest_stats', true );
		$saved = is_array( $saved ) ? $saved : array();
		$given = array();
		foreach ( $scores as $key => $score ) {
			$score = max( 0, min( self::STAT_MAX, (float) $score ) );
			$n     = (int) ( $saved[ $key ]['count'] ?? 0 );
			$avg   = (float) ( $saved[ $key ]['avg'] ?? 0 );
			$saved[ $key ] = array( 'avg' => ( $avg * $n + $score ) / ( $n + 1 ), 'count' => $n + 1 );
			$given[] = $score;
		}
		update_user_meta( $user_id, 'quest_stats', $saved );
		return $given ? array_sum( $given ) / count( $given ) : 0.0;
	}

	/** Simple counters shown on the Stats tab. Filled by later steps. */
	public static function counters( int $user_id, string $role ): array {
		$get = fn( string $k ) => (int) get_user_meta( $user_id, 'quest_count_' . $k, true );
		if ( 'company' === $role ) {
			return array(
				__( 'Co-op quests posted', 'quest-core' )    => $get( 'coop_posted' ),
				__( 'Co-op quests completed', 'quest-core' ) => $get( 'coop_done' ),
				__( 'Creators hired', 'quest-core' )         => $get( 'creators_hired' ),
			);
		}
		return array(
			__( 'Co-op quests', 'quest-core' ) => $get( 'coop_done' ),
			__( 'Solo quests', 'quest-core' )  => $get( 'solo_done' ),
			__( 'Snipes won', 'quest-core' )   => $get( 'snipes' ),
			__( 'Reviews received', 'quest-core' ) => $get( 'reviews' ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Titles                                                              */
	/* ------------------------------------------------------------------ */

	/** Titles unlocked by level. @return array<int, string> level => title */
	public static function titles( string $role ): array {
		if ( 'company' === $role ) {
			return array(
				1  => __( 'New Guild', 'quest-core' ),
				5  => __( 'Rising Guild', 'quest-core' ),
				10 => __( 'Trusted Guild', 'quest-core' ),
				25 => __( 'Renowned Guild', 'quest-core' ),
				50 => __( 'Legendary Guild', 'quest-core' ),
			);
		}
		return array(
			1  => __( 'Newcomer', 'quest-core' ),
			5  => __( 'Apprentice', 'quest-core' ),
			10 => __( 'Adventurer', 'quest-core' ),
			15 => __( 'Pathfinder', 'quest-core' ),
			20 => __( 'Veteran', 'quest-core' ),
			30 => __( 'Champion', 'quest-core' ),
			40 => __( 'Hero', 'quest-core' ),
			50 => __( 'Legend', 'quest-core' ),
		);
	}

	/** The best title for a level. */
	public static function title_for( string $role, int $level ): string {
		$title = '';
		foreach ( self::titles( $role ) as $min => $name ) {
			if ( $level >= $min ) {
				$title = $name;
			}
		}
		return $title;
	}

	/* ------------------------------------------------------------------ */
	/* Ranks (creators): won and lost through star reviews                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Rank points per review, on the star scale: 5★ most, 4★ medium, 3★ none, 2★ lose, 1★ lose most.
	 * Reviews are scored out of 20, which maps to stars as 0 = 1★, 5 = 2★, 10 = 3★, 15 = 4★, 20 = 5★.
	 */
	const RANK_POINTS = array( 1 => -30, 2 => -15, 3 => 0, 4 => 15, 5 => 30 );

	/** How much each kind of review counts. Co-op reviews from the company count fully. */
	const RANK_WEIGHT = array( 'coop' => 1.0, 'solo' => 0.2, 'explorer' => 0.0 );

	/** The eight ranks, lowest first, with the points needed and the border colour. */
	public static function ranks(): array {
		return array(
			'iron'        => array( 'label' => __( 'Iron', 'quest-core' ), 'min' => 0 ),
			'bronze'      => array( 'label' => __( 'Bronze', 'quest-core' ), 'min' => 100 ),
			'silver'      => array( 'label' => __( 'Silver', 'quest-core' ), 'min' => 250 ),
			'gold'        => array( 'label' => __( 'Gold', 'quest-core' ), 'min' => 500 ),
			'platinum'    => array( 'label' => __( 'Platinum', 'quest-core' ), 'min' => 850 ),
			'diamond'     => array( 'label' => __( 'Diamond', 'quest-core' ), 'min' => 1300 ),
			'master'      => array( 'label' => __( 'Master', 'quest-core' ), 'min' => 1900 ),
			'grandmaster' => array( 'label' => __( 'Grandmaster', 'quest-core' ), 'min' => 2600 ),
		);
	}

	public static function rank_points( int $user_id ): int {
		return max( 0, (int) get_user_meta( $user_id, 'quest_rank_points', true ) );
	}

	public static function rank_for_points( int $points ): string {
		$rank = 'iron';
		foreach ( self::ranks() as $key => $r ) {
			if ( $points >= $r['min'] ) {
				$rank = $key;
			}
		}
		return $rank;
	}

	public static function rank( int $user_id ): string {
		return self::rank_for_points( self::rank_points( $user_id ) );
	}

	/** @return array{rank:string, label:string, points:int, next:?string, next_label:string, need:int, percent:float} */
	public static function rank_progress( int $user_id ): array {
		$points = self::rank_points( $user_id );
		$rank   = self::rank_for_points( $points );
		$ranks  = self::ranks();
		$keys   = array_keys( $ranks );
		$next   = $keys[ array_search( $rank, $keys, true ) + 1 ] ?? null;
		$from   = $ranks[ $rank ]['min'];
		$to     = $next ? $ranks[ $next ]['min'] : $from;
		return array(
			'rank'       => $rank,
			'label'      => $ranks[ $rank ]['label'],
			'points'     => $points,
			'next'       => $next,
			'next_label' => $next ? $ranks[ $next ]['label'] : '',
			'need'       => $next ? $to - $points : 0,
			'percent'    => $next ? round( 100 * ( $points - $from ) / ( $to - $from ), 1 ) : 100,
		);
	}

	/**
	 * Rank points for one review. $avg_stars is the average of the stats given (1 to 5);
	 * between whole stars the points are shared out, so 4.5★ gives 22.5 → 23.
	 */
	/** Rank points for a review whose scores average $avg20 out of 20. */
	public static function points_for_score( float $avg20, string $kind = 'coop' ): int {
		return self::points_for_review( 1 + max( 0, min( self::STAT_MAX, $avg20 ) ) / 5, $kind );
	}

	public static function points_for_review( float $avg_stars, string $kind = 'coop' ): int {
		$avg   = max( 1.0, min( 5.0, $avg_stars ) );
		$low   = (int) floor( $avg );
		$high  = min( 5, $low + 1 );
		$base  = self::RANK_POINTS[ $low ] + ( self::RANK_POINTS[ $high ] - self::RANK_POINTS[ $low ] ) * ( $avg - $low );
		return (int) round( $base * ( self::RANK_WEIGHT[ $kind ] ?? 0 ) );
	}

	/**
	 * Apply a review to a creator's rank. Called by the review system (step 7).
	 * Points never go below 0. Returns the change: old and new rank, promoted or demoted.
	 */
	public static function apply_review( int $user_id, float $avg_stars, string $kind = 'coop' ): array {
		$before = self::rank_points( $user_id );
		$after  = max( 0, $before + self::points_for_review( $avg_stars, $kind ) );
		update_user_meta( $user_id, 'quest_rank_points', $after );
		$old = self::rank_for_points( $before );
		$new = self::rank_for_points( $after );
		$order = array_keys( self::ranks() );
		$move  = array_search( $new, $order, true ) <=> array_search( $old, $order, true );
		if ( 0 !== $move ) {
			/** Fires on promotion (1) or demotion (-1), e.g. for a notification. */
			do_action( 'quest_rank_changed', $user_id, $old, $new, $move );
		}
		return array( 'points' => $after - $before, 'old' => $old, 'new' => $new, 'move' => $move );
	}

	/* ------------------------------------------------------------------ */
	/* Badges                                                              */
	/* ------------------------------------------------------------------ */

	/** @return array<string, array{icon:string, name:string, how:string, roles:string[]}> */
	public static function badges(): array {
		$all = array( 'creator', 'company' );
		return array(
			'profile_complete' => array( 'icon' => '🪪', 'name' => __( 'Ready for Adventure', 'quest-core' ), 'how' => __( 'Add a photo, a bio and your first portfolio piece.', 'quest-core' ), 'roles' => $all ),
			'early_adopter'    => array( 'icon' => '🌱', 'name' => __( 'Early Adopter', 'quest-core' ), 'how' => __( 'Joined Quest before the public launch.', 'quest-core' ), 'roles' => $all ),
			'first_quest'      => array( 'icon' => '🗡️', 'name' => __( 'First Quest', 'quest-core' ), 'how' => __( 'Complete your first Co-op quest.', 'quest-core' ), 'roles' => array( 'creator' ) ),
			'team_player'      => array( 'icon' => '🤝', 'name' => __( 'Team Player', 'quest-core' ), 'how' => __( 'Complete 5 Co-op quests.', 'quest-core' ), 'roles' => array( 'creator' ) ),
			'five_star'        => array( 'icon' => '⭐', 'name' => __( 'Five Star', 'quest-core' ), 'how' => __( 'Get 5 stars in every stat on a Co-op quest.', 'quest-core' ), 'roles' => array( 'creator' ) ),
			'sniper'           => array( 'icon' => '🎯', 'name' => __( 'Sniper', 'quest-core' ), 'how' => __( 'Win a role on an open quest with a snipe.', 'quest-core' ), 'roles' => array( 'creator' ) ),
			'speed_runner'     => array( 'icon' => '⚡', 'name' => __( 'Speed Runner', 'quest-core' ), 'how' => __( 'Deliver 3 Co-op quests before the deadline.', 'quest-core' ), 'roles' => array( 'creator' ) ),
			'solo_artist'      => array( 'icon' => '🎨', 'name' => __( 'Solo Artist', 'quest-core' ), 'how' => __( 'Post 5 Solo quests.', 'quest-core' ), 'roles' => array( 'creator' ) ),
			'crowd_favourite'  => array( 'icon' => '🔥', 'name' => __( 'Crowd Favourite', 'quest-core' ), 'how' => __( 'Get 50 likes on one Solo quest.', 'quest-core' ), 'roles' => array( 'creator' ) ),
			'trade_master'     => array( 'icon' => '⚖️', 'name' => __( 'Trade Master', 'quest-core' ), 'how' => __( 'Close a deal after a counter-offer.', 'quest-core' ), 'roles' => $all ),
			'first_post'       => array( 'icon' => '📜', 'name' => __( 'Quest Giver', 'quest-core' ), 'how' => __( 'Post your first Co-op quest.', 'quest-core' ), 'roles' => array( 'company' ) ),
			'fair_client'      => array( 'icon' => '🛡️', 'name' => __( 'Fair Client', 'quest-core' ), 'how' => __( 'Keep a 4.5-star average from creators over 5 quests.', 'quest-core' ), 'roles' => array( 'company' ) ),
			'repeat_client'    => array( 'icon' => '🔁', 'name' => __( 'Repeat Client', 'quest-core' ), 'how' => __( 'Hire the same creator 3 times.', 'quest-core' ), 'roles' => array( 'company' ) ),
		);
	}

	/** Badge keys this member has earned. */
	public static function earned_badges( int $user_id ): array {
		$earned = get_user_meta( $user_id, 'quest_badges', true );
		$earned = is_array( $earned ) ? $earned : array();

		// Badges we can already work out today.
		$has_photo = (bool) get_user_meta( $user_id, 'quest_avatar', true );
		$has_bio   = '' !== trim( (string) get_user_meta( $user_id, 'description', true ) );
		$has_work  = 'company' === Quest_Accounts::role_of( $user_id ) || (bool) Quest_Portfolio::items( $user_id );
		if ( $has_photo && $has_bio && $has_work ) {
			$earned[] = 'profile_complete';
		}
		$user = get_userdata( $user_id );
		if ( $user && strtotime( $user->user_registered ) < strtotime( (string) get_option( 'quest_launch_date', '2027-06-01' ) ) ) {
			$earned[] = 'early_adopter';
		}
		return array_values( array_unique( $earned ) );
	}
}
