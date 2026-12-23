<?php
/**
 * Reviews at the end of a Co-op quest.
 *
 * When a quest is completed:
 * - the company scores each creator on the six stats (out of 20) and writes an assessment;
 * - each creator scores the company on its four stats (out of 20), with an optional comment.
 *
 * Reviews are blind: for each company–creator pair, neither side sees the other's review
 * until both have sent theirs, or REVEAL_DAYS after completion. Only then do the scores
 * count: creator stats, Overall, rank points and XP; the company's client rating.
 *
 * Post meta on the quest:
 *   _q_rev_creator  creator id => {scores, text, at}   the company's review of each creator
 *   _q_rev_company  creator id => {scores, text, at}   each creator's review of the company
 *   _q_rev_shown    creator id => {at, xp, points}     revealed pairs, with what the creator earned
 *   _q_rev_gone     kind => creator id => time         reviews removed after they were shown (Quest_Disputes);
 *                                                      they can't be written again
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Coop_Reviews {

	const REVEAL_DAYS  = 14;
	const MIN_TEXT     = 20;

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'handle_forms' ), 6 );
		add_action( 'quest_daily', array( __CLASS__, 'reveal_due' ) );
		add_filter( 'quest_profile_latest_review', array( __CLASS__, 'latest_for_profile' ), 10, 2 );
	}

	/* ------------------------------------------------------------------ */
	/* Data                                                                */
	/* ------------------------------------------------------------------ */

	private static function get( int $quest_id, string $key ): array {
		$v = get_post_meta( $quest_id, $key, true );
		return is_array( $v ) ? $v : array();
	}

	/** The company's reviews of its creators. */
	public static function of_creators( int $quest_id ): array {
		return self::get( $quest_id, '_q_rev_creator' );
	}

	/** The creators' reviews of the company. */
	public static function of_company( int $quest_id ): array {
		return self::get( $quest_id, '_q_rev_company' );
	}

	public static function shown( int $quest_id ): array {
		return self::get( $quest_id, '_q_rev_shown' );
	}

	public static function is_shown( int $quest_id, int $creator ): bool {
		return isset( self::shown( $quest_id )[ $creator ] );
	}

	/** Was this review removed after it was shown? $kind is coop_creator or coop_company (see Quest_Disputes). */
	public static function is_gone( int $quest_id, int $creator, string $kind ): bool {
		return isset( self::get( $quest_id, '_q_rev_gone' )[ $kind ][ $creator ] );
	}

	/** Team members the company still has to review. @return array<int, array> */
	public static function to_review( int $quest_id ): array {
		return array_filter(
			array_diff_key( self::team( $quest_id ), self::of_creators( $quest_id ) ),
			fn( $creator ) => ! self::is_gone( $quest_id, (int) $creator, 'coop_creator' ),
			ARRAY_FILTER_USE_KEY
		);
	}

	/** Does this creator still have to rate the company? */
	public static function to_rate( int $quest_id, int $creator ): bool {
		return isset( self::team( $quest_id )[ $creator ] ) && ! isset( self::of_company( $quest_id )[ $creator ] ) && ! self::is_gone( $quest_id, $creator, 'coop_company' );
	}

	/** Creators who finished the quest on the team. */
	public static function team( int $quest_id ): array {
		$out = array();
		foreach ( Quest_Quests::roles( $quest_id ) as $role ) {
			if ( 'accepted' === $role['status'] && $role['creator'] ) {
				$out[ (int) $role['creator'] ] = $role;
			}
		}
		return $out;
	}

	public static function open( int $quest_id ): bool {
		return 'completed' === Quest_Quests::state( $quest_id );
	}

	/** Days left before reviews show anyway. */
	public static function days_to_reveal( int $quest_id ): int {
		$done = (string) get_post_meta( $quest_id, '_q_completed_at', true );
		if ( ! $done ) {
			return self::REVEAL_DAYS;
		}
		$left = strtotime( $done . ' UTC' ) + self::REVEAL_DAYS * DAY_IN_SECONDS - time();
		return max( 0, (int) ceil( $left / DAY_IN_SECONDS ) );
	}

	/** Average out of 20 of a review's scores. */
	public static function average( array $scores ): float {
		return $scores ? array_sum( $scores ) / count( $scores ) : 0.0;
	}

	/**
	 * XP for a creator from a Co-op review (spec): the quest size's base XP
	 * × (0.25 + 0.25 × average stars), at least 300, then the gentle slowdown
	 * at higher levels: XP / (1 + 0.02 × (level − 1)). A role won with a snipe gets
	 * Quest_Trades::snipe_bonus() percent more.
	 */
	public static function xp_for( int $quest_id, int $creator, float $avg20 ): int {
		return Quest_XP::slow( self::raw_xp( $quest_id, $creator, $avg20 ), $creator );
	}

	/** The same, before the level slowdown (Quest_XP::award applies it). */
	public static function raw_xp( int $quest_id, int $creator, float $avg20 ): int {
		$sizes = Quest_Quests::sizes();
		$base  = (int) ( $sizes[ Quest_Quests::size( Quest_Quests::budget( $quest_id ) ) ]['xp'] ?? 600 );
		$raw   = max( Quest_XP::rule( 'coop_min' ), $base * ( 0.25 + 0.25 * Quest_XP::stars( $avg20 ) ) );
		$role  = Quest_Quests::role_of( $quest_id, $creator );
		if ( $role && Quest_Trades::is_snipe( $role ) ) {
			$raw *= 1 + Quest_Trades::snipe_bonus() / 100; // a won snipe earns more (spec: +25%)
		}
		return (int) round( $raw );
	}

	/* ------------------------------------------------------------------ */
	/* Saving and revealing                                                */
	/* ------------------------------------------------------------------ */

	/** @return true|WP_Error */
	public static function review_creator( int $quest_id, int $creator, int $by, array $scores, string $text ) {
		if ( ! self::open( $quest_id ) || ! Quest_Quests::is_company( $quest_id, $by ) || ! isset( self::team( $quest_id )[ $creator ] ) ) {
			return new WP_Error( 'quest_review', __( 'You can review the team once the quest is completed.', 'quest-core' ) );
		}
		$all = self::of_creators( $quest_id );
		if ( isset( $all[ $creator ] ) || self::is_gone( $quest_id, $creator, 'coop_creator' ) ) {
			return new WP_Error( 'quest_review', __( 'You already reviewed this creator.', 'quest-core' ) );
		}
		$clean = self::clean_scores( $scores, Quest_Rewards::stat_keys( 'creator' ) );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		if ( mb_strlen( trim( $text ) ) < self::MIN_TEXT ) {
			/* translators: %d: number of characters */
			return new WP_Error( 'quest_review', sprintf( __( 'Write an assessment of at least %d characters: what went well, what could be better.', 'quest-core' ), self::MIN_TEXT ) );
		}
		$all[ $creator ] = array( 'scores' => $clean, 'text' => $text, 'at' => current_time( 'mysql', true ) );
		update_post_meta( $quest_id, '_q_rev_creator', $all );
		Quest_Quests::add_log( $quest_id, $by, sprintf( /* translators: %s: creator */ __( 'Review sent for %s.', 'quest-core' ), Quest_Quests::name( $creator ) ) );
		if ( ! isset( self::of_company( $quest_id )[ $creator ] ) ) {
			Quest_Notify::send( $creator, 'review_waiting', $quest_id, $by );
		}
		self::maybe_reveal( $quest_id, $creator );
		return true;
	}

	/** @return true|WP_Error */
	public static function review_company( int $quest_id, int $creator, array $scores, string $text ) {
		if ( ! self::open( $quest_id ) || ! isset( self::team( $quest_id )[ $creator ] ) ) {
			return new WP_Error( 'quest_review', __( 'You can rate the company once the quest is completed.', 'quest-core' ) );
		}
		$all = self::of_company( $quest_id );
		if ( isset( $all[ $creator ] ) || self::is_gone( $quest_id, $creator, 'coop_company' ) ) {
			return new WP_Error( 'quest_review', __( 'You already rated this company.', 'quest-core' ) );
		}
		$clean = self::clean_scores( $scores, Quest_Rewards::stat_keys( 'company' ) );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$all[ $creator ] = array( 'scores' => $clean, 'text' => $text, 'at' => current_time( 'mysql', true ) );
		update_post_meta( $quest_id, '_q_rev_company', $all );
		Quest_Quests::add_log( $quest_id, $creator, sprintf( /* translators: %s: creator */ __( '%s rated the company.', 'quest-core' ), Quest_Quests::name( $creator ) ) );
		if ( ! isset( self::of_creators( $quest_id )[ $creator ] ) ) {
			Quest_Notify::send( Quest_Quests::company( $quest_id ), 'review_waiting', $quest_id, $creator );
		}
		self::maybe_reveal( $quest_id, $creator );
		return true;
	}

	/** @return array<string,int>|WP_Error */
	private static function clean_scores( array $scores, array $keys ) {
		$out = array();
		foreach ( array_keys( $keys ) as $k ) {
			if ( ! isset( $scores[ $k ] ) || '' === (string) $scores[ $k ] || ! is_numeric( $scores[ $k ] ) ) {
				return new WP_Error( 'quest_review', __( 'Give a score out of 20 for every stat.', 'quest-core' ) );
			}
			$out[ $k ] = max( 0, min( Quest_Rewards::STAT_MAX, (int) $scores[ $k ] ) );
		}
		return $out;
	}

	/** Show a pair's reviews when both are in, or when the waiting time is over. */
	public static function maybe_reveal( int $quest_id, int $creator, bool $timeout = false ): void {
		if ( self::is_shown( $quest_id, $creator ) ) {
			return;
		}
		$of_creator = self::of_creators( $quest_id )[ $creator ] ?? null;
		$of_company = self::of_company( $quest_id )[ $creator ] ?? null;
		if ( ! $timeout && ! ( $of_creator && $of_company ) ) {
			return;
		}
		$shown              = self::shown( $quest_id );
		$shown[ $creator ]  = array( 'at' => current_time( 'mysql', true ), 'xp' => 0, 'points' => 0 );
		update_post_meta( $quest_id, '_q_rev_shown', $shown ); // Mark first, so a second request can't count it twice.

		if ( $of_creator ) {
			$avg    = Quest_Rewards::add_scores( $creator, $of_creator['scores'] );
			$paid   = Quest_XP::award( $creator, array(
				'key'       => 'coop:' . $quest_id . ':' . $creator,
				'source'    => 'coop',
				'object_id' => $quest_id,
				'from_user' => Quest_Quests::company( $quest_id ),
				'xp'        => self::raw_xp( $quest_id, $creator, $avg ),
				'points'    => Quest_Rewards::points_for_score( $avg, 'coop' ),
			) );
			$xp     = (int) ( $paid['xp'] ?? 0 );
			$rank   = array( 'points' => (int) ( $paid['points'] ?? 0 ) );
			Quest_Badges::bump( $creator, 'reviews' );
			if ( min( $of_creator['scores'] ) >= Quest_Rewards::STAT_MAX ) {
				Quest_Badges::bump( $creator, 'perfect_quests' );
			}
			$shown[ $creator ] = array_merge( $shown[ $creator ], array( 'xp' => $xp, 'points' => $rank['points'] ) );
			update_post_meta( $quest_id, '_q_rev_shown', $shown );
			update_user_meta( $creator, 'quest_last_coop_review', array( 'quest' => $quest_id, 'at' => $shown[ $creator ]['at'] ) );
			Quest_Notify::send( $creator, 'review_coop', $quest_id, Quest_Quests::company( $quest_id ), array( 'score' => round( $avg, 1 ), 'xp' => $xp ) );
		}
		if ( $of_company ) {
			$company = Quest_Quests::company( $quest_id );
			Quest_Rewards::add_scores( $company, $of_company['scores'] );
			Quest_Badges::bump( $company, 'reviews' );
			update_user_meta( $company, 'quest_last_coop_review', array( 'quest' => $quest_id, 'creator' => $creator, 'at' => $shown[ $creator ]['at'] ) );
			Quest_Notify::send( $company, 'review_company', $quest_id, $creator );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Removing (called by Quest_Disputes)                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Remove a review: coop_creator is the company's review of $creator, coop_company is $creator's
	 * rating of the company. Before the reveal it simply goes and can be written again. After it,
	 * the scores and rank points are undone, the creator's XP is kept, and it can't be written again
	 * (the writer has now seen the other side's review).
	 */
	public static function remove_review( int $quest_id, int $creator, string $kind ): bool {
		return (bool) Quest_Disputes::locked( $quest_id, function () use ( $quest_id, $creator, $kind ) {
			$key = 'coop_creator' === $kind ? '_q_rev_creator' : '_q_rev_company';
			$all = self::get( $quest_id, $key );
			$r   = $all[ $creator ] ?? null;
			if ( ! $r ) {
				return false;
			}
			unset( $all[ $creator ] );
			update_post_meta( $quest_id, $key, $all );
			$shown = self::shown( $quest_id );
			if ( ! isset( $shown[ $creator ] ) ) {
				return true;
			}
			$gone                      = self::get( $quest_id, '_q_rev_gone' );
			$gone[ $kind ][ $creator ] = current_time( 'mysql', true );
			update_post_meta( $quest_id, '_q_rev_gone', $gone );

			$subject = 'coop_creator' === $kind ? $creator : Quest_Quests::company( $quest_id );
			// A review written after a time-out reveal never counted, so there is nothing to undo.
			if ( (string) $r['at'] <= (string) $shown[ $creator ]['at'] ) {
				Quest_Rewards::remove_scores( $subject, $r['scores'] );
				Quest_Badges::bump( $subject, 'reviews', -1 );
				if ( 'coop_creator' === $kind ) {
					if ( min( $r['scores'] ) >= Quest_Rewards::STAT_MAX ) {
						Quest_Badges::bump( $creator, 'perfect_quests', -1 );
					}
					Quest_XP::revoke_points( 'coop:' . $quest_id . ':' . $creator );
					$shown[ $creator ]['points'] = 0;
					update_post_meta( $quest_id, '_q_rev_shown', $shown );
				}
			}
			self::refresh_latest( $subject );
			return true;
		} );
	}

	/** Blank a review's comment and keep its scores. */
	public static function hide_text( int $quest_id, int $creator, string $kind ): bool {
		return (bool) Quest_Disputes::locked( $quest_id, function () use ( $quest_id, $creator, $kind ) {
			$key = 'coop_creator' === $kind ? '_q_rev_creator' : '_q_rev_company';
			$all = self::get( $quest_id, $key );
			if ( ! isset( $all[ $creator ] ) ) {
				return false;
			}
			$all[ $creator ]['text']        = '';
			$all[ $creator ]['text_hidden'] = 1;
			update_post_meta( $quest_id, $key, $all );
			return true;
		} );
	}

	/** Point the profile's "latest review" at the newest shown review that still exists. */
	private static function refresh_latest( int $user_id ): void {
		$company = 'company' === Quest_Accounts::role_of( $user_id );
		$best    = null;
		foreach ( Quest_Quests::for_member( $user_id, array( 'completed' ) ) as $post ) {
			$reviews = $company ? self::of_company( $post->ID ) : self::of_creators( $post->ID );
			foreach ( self::shown( $post->ID ) as $creator => $s ) {
				if ( isset( $reviews[ $creator ] ) && ( $company || (int) $creator === $user_id ) && ( ! $best || $s['at'] > $best['at'] ) ) {
					$best = array( 'quest' => $post->ID, 'creator' => (int) $creator, 'at' => $s['at'] );
				}
			}
		}
		$best ? update_user_meta( $user_id, 'quest_last_coop_review', $best ) : delete_user_meta( $user_id, 'quest_last_coop_review' );
	}

	/** Daily: reveal pairs whose waiting time is over. */
	public static function reveal_due(): void {
		$ids = get_posts( array(
			'post_type'      => Quest_Quests::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'fields'         => 'ids',
			'meta_query'     => array( array( 'key' => '_q_state', 'value' => 'completed' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		) );
		foreach ( $ids as $id ) {
			if ( self::days_to_reveal( (int) $id ) > 0 ) {
				continue;
			}
			foreach ( array_keys( self::team( (int) $id ) ) as $creator ) {
				self::maybe_reveal( (int) $id, (int) $creator, true );
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* Forms                                                               */
	/* ------------------------------------------------------------------ */

	public static function handle_forms(): void {
		$action = isset( $_POST['quest_action'] ) ? sanitize_key( wp_unslash( $_POST['quest_action'] ) ) : '';
		if ( ! in_array( $action, array( 'review_coop_creator', 'review_coop_company' ), true ) ) {
			return;
		}
		$id  = absint( $_POST['quest_id'] ?? 0 );
		$uid = get_current_user_id();
		if ( ! $uid || ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_' . $action ) || ! Quest_Quests::get( $id ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}
		$scores = array_map( fn( $v ) => sanitize_text_field( (string) $v ), (array) wp_unslash( $_POST['score'] ?? array() ) );
		$text   = mb_substr( sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ), 0, 3000 );
		if ( 'review_coop_creator' === $action ) {
			$creator = absint( $_POST['creator'] ?? 0 );
			$result  = Quest_Disputes::locked( $id, fn() => self::review_creator( $id, $creator, $uid, $scores, $text ) );
			$done    = self::is_shown( $id, $creator )
				? __( 'Review sent. Both sides have rated, so the reviews are now visible.', 'quest-core' )
				: __( 'Review sent. It stays hidden until the creator rates you too.', 'quest-core' );
		} else {
			$result = Quest_Disputes::locked( $id, fn() => self::review_company( $id, $uid, $scores, $text ) );
			$done   = self::is_shown( $id, $uid )
				? __( 'Rating sent. Both sides have rated: your review and XP are in.', 'quest-core' )
				: __( 'Rating sent. You will see the company’s review of you once it has rated you too.', 'quest-core' );
		}
		Quest_Profiles::notice( is_wp_error( $result ) ? 'error' : 'success', is_wp_error( $result ) ? $result->get_error_message() : $done );
		wp_safe_redirect( Quest_Quests::url( $id ) . '#reviews' );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Profiles                                                            */
	/* ------------------------------------------------------------------ */

	/** The newest visible Co-op review of a member, for the Overview. */
	public static function latest_for_profile( $review, int $user_id ) {
		$last = get_user_meta( $user_id, 'quest_last_coop_review', true );
		if ( ! is_array( $last ) || empty( $last['quest'] ) ) {
			return $review;
		}
		$qid = (int) $last['quest'];
		if ( 'company' === Quest_Accounts::role_of( $user_id ) ) {
			$r      = self::of_company( $qid )[ (int) ( $last['creator'] ?? 0 ) ] ?? null;
			$from   = Quest_Quests::name( (int) ( $last['creator'] ?? 0 ) );
			$labels = Quest_Rewards::stat_keys( 'company' );
		} else {
			$r      = self::of_creators( $qid )[ $user_id ] ?? null;
			$from   = Quest_Quests::name( Quest_Quests::company( $qid ) );
			$labels = Quest_Rewards::stat_keys( 'creator' );
		}
		if ( ! $r || '' === trim( (string) $r['text'] ) ) {
			return $review;
		}
		$scores = array();
		arsort( $r['scores'] );
		foreach ( $r['scores'] as $k => $v ) {
			$scores[ $labels[ $k ] ?? $k ] = $v;
		}
		return array( 'from' => $from, 'text' => $r['text'], 'scores' => $scores );
	}
}
