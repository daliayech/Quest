<?php
/**
 * Leaderboards: the top 100 creators, overall and in each main category.
 *
 *   /leaderboards/              Overall
 *   /leaderboards/{category}/   one main category (Design, Video and Animation, …)
 *
 * Order (no XP, by the user's rule): rank points, then Overall rating out of 100,
 * then the number of reviews, then who joined first. A creator is on a category's
 * board when their occupation or one of their specialties is in that category.
 * Creators show up once they have their first review.
 *
 * The boards are worked out once and kept in the option quest_leaderboards. They are
 * rebuilt at the end of any request that changed rank points, ratings, specialties
 * or roles, once a day, and when they are older than STALE seconds.
 *
 * Number 1 of each board holds a badge + title (Quest_Badges ladders lb_overall and
 * lb_c{term id}) through the flags quest_flag_lb1_overall / quest_flag_lb1_{term id}.
 * The flag moves when number 1 changes, so the badge drops like a rank does.
 * Number 1 needs at least 1 rank point, so a board of brand-new creators has no holder.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Leaderboards {

	const QUERY_VAR = 'quest_leaderboard';
	const OPTION    = 'quest_leaderboards';
	const HOLDERS   = 'quest_leaderboard_first';
	const TOP       = 100;
	const STALE     = 900; // 15 minutes.

	private static bool $dirty = false;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( self::QUERY_VAR, 'lb_cat' ) ) );
		add_action( 'template_redirect', array( __CLASS__, 'members_only' ), 1 );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ) );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ) );
		add_filter( 'body_class', fn( $c ) => get_query_var( self::QUERY_VAR ) ? array_merge( $c, array( 'q-leaderboards' ) ) : $c );
		foreach ( array( 'added_user_meta', 'updated_user_meta', 'deleted_user_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_meta' ), 10, 3 );
		}
		add_action( 'set_user_role', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'deleted_user', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'quest_daily', array( __CLASS__, 'rebuild' ) );
		add_action( 'shutdown', array( __CLASS__, 'maybe_rebuild' ) );
	}

	public static function rewrite(): void {
		add_rewrite_rule( '^leaderboards/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
		add_rewrite_rule( '^leaderboards/([^/]+)/?$', 'index.php?' . self::QUERY_VAR . '=1&lb_cat=$matches[1]', 'top' );
	}

	/* ------------------------------------------------------------------ */
	/* Boards                                                              */
	/* ------------------------------------------------------------------ */

	/** The main categories (top-level specialty terms), in list order. @return WP_Term[] */
	public static function categories(): array {
		static $cats = null;
		if ( null === $cats ) {
			$terms = taxonomy_exists( Quest_Specialties::TAXONOMY )
				? get_terms( array( 'taxonomy' => Quest_Specialties::TAXONOMY, 'hide_empty' => false, 'parent' => 0, 'orderby' => 'name' ) )
				: array();
			$cats  = is_array( $terms ) ? array_values( $terms ) : array();
		}
		return $cats;
	}

	/** Board keys: 'overall', then 'c{term id}' for each category. */
	public static function boards(): array {
		$out = array( 'overall' => __( 'Overall', 'quest-core' ) );
		foreach ( self::categories() as $cat ) {
			$out[ 'c' . $cat->term_id ] = $cat->name;
		}
		return $out;
	}

	public static function label( string $board ): string {
		return self::boards()[ $board ] ?? __( 'Overall', 'quest-core' );
	}

	/** The term id behind a board (0 for Overall), used as the object of an alert. */
	public static function board_id( string $board ): int {
		return 'overall' === $board ? 0 : (int) substr( $board, 1 );
	}

	public static function board_from_id( int $term_id ): string {
		return $term_id ? 'c' . $term_id : 'overall';
	}

	/** The flag name (after quest_flag_) of a board's number 1 badge. */
	public static function flag_key( string $board ): string {
		return 'lb1_' . ( 'overall' === $board ? 'overall' : self::board_id( $board ) );
	}

	public static function url( string $board = 'overall' ): string {
		if ( 'overall' === $board || '' === $board ) {
			return home_url( '/leaderboards/' );
		}
		$term = get_term( self::board_id( $board ), Quest_Specialties::TAXONOMY );
		return $term instanceof WP_Term ? home_url( '/leaderboards/' . $term->slug . '/' ) : home_url( '/leaderboards/' );
	}

	/** The board in the address: 'overall', 'c{id}', or '' when the category doesn't exist. */
	public static function viewed(): string {
		$slug = sanitize_title( (string) get_query_var( 'lb_cat' ) );
		if ( '' === $slug ) {
			return 'overall';
		}
		$term = get_term_by( 'slug', $slug, Quest_Specialties::TAXONOMY );
		return $term instanceof WP_Term && 0 === (int) $term->parent ? 'c' . $term->term_id : '';
	}

	/* ------------------------------------------------------------------ */
	/* Building                                                            */
	/* ------------------------------------------------------------------ */

	public static function on_meta( $meta_id, $user_id, $key ): void {
		if ( in_array( $key, array( 'quest_rank_points', 'quest_stats', 'quest_specialties', 'quest_occupation' ), true ) ) {
			self::$dirty = true;
		}
	}

	public static function mark_dirty(): void {
		self::$dirty = true;
	}

	public static function maybe_rebuild(): void {
		if ( self::$dirty ) {
			self::$dirty = false;
			self::rebuild();
		}
	}

	/** Main category ids of a creator's occupation and specialties. @return int[] */
	public static function categories_of( int $user_id ): array {
		$s    = Quest_Profiles::specialties( $user_id );
		$cats = array();
		foreach ( array_merge( $s['occupation'] ? array( $s['occupation'] ) : array(), $s['specialties'] ) as $term ) {
			if ( $term->parent ) {
				$cats[ (int) $term->parent ] = true;
			}
		}
		return array_keys( $cats );
	}

	/**
	 * Every ranked creator with the numbers the order uses.
	 *
	 * @return array<int, array{id:int, points:int, overall:int, reviews:int, cats:int[]}>
	 */
	private static function entries(): array {
		$ids = get_users( array( 'role' => Quest_Roles::CREATOR, 'fields' => 'ID', 'number' => -1, 'exclude' => Quest_Sanctions::hidden_ids() ) );
		$out = array();
		foreach ( $ids as $id ) {
			$id      = (int) $id;
			$stats   = Quest_Rewards::stats( $id, 'creator' );
			$overall = Quest_Rewards::overall( $stats );
			if ( null === $overall ) {
				continue; // Not reviewed yet.
			}
			$out[] = array(
				'id'      => $id,
				'points'  => Quest_Rewards::rank_points( $id ),
				'overall' => $overall,
				'reviews' => $stats ? max( array_column( $stats, 'count' ) ) : 0,
				'cats'    => self::categories_of( $id ),
			);
		}
		usort(
			$out,
			fn( $a, $b ) => array( $b['points'], $b['overall'], $b['reviews'], $a['id'] ) <=> array( $a['points'], $a['overall'], $a['reviews'], $b['id'] )
		);
		return $out;
	}

	/** Work out every board, save it, and move the number 1 badges. */
	public static function rebuild(): array {
		$all    = self::entries();
		$boards = array();
		foreach ( array_keys( self::boards() ) as $board ) {
			$list = 'overall' === $board ? $all : array_values( array_filter( $all, fn( $e ) => in_array( self::board_id( $board ), $e['cats'], true ) ) );
			$boards[ $board ] = array(
				'total' => count( $list ),
				'rows'  => array_map( fn( $e ) => array_diff_key( $e, array( 'cats' => 1 ) ), array_slice( $list, 0, self::TOP ) ),
			);
		}
		$data = array( 'at' => time(), 'boards' => $boards );
		update_option( self::OPTION, $data, false );
		self::move_badges( $boards );
		/** Fires after every rebuild with each board's top rows (coins for first-time podium places). */
		do_action( 'quest_leaderboards_rebuilt', $boards );
		return $data;
	}

	/** Give each board's number 1 its flag, and take it from whoever held it before. */
	private static function move_badges( array $boards ): void {
		$before = get_option( self::HOLDERS, array() );
		$before = is_array( $before ) ? $before : array();
		$now    = array();
		foreach ( $boards as $board => $b ) {
			$first = $b['rows'][0] ?? null;
			$now[ $board ] = $first && $first['points'] > 0 ? (int) $first['id'] : 0;
		}
		foreach ( array_unique( array_merge( array_keys( $before ), array_keys( $now ) ) ) as $board ) {
			$old = (int) ( $before[ $board ] ?? 0 );
			$new = (int) ( $now[ $board ] ?? 0 );
			if ( $old === $new ) {
				continue;
			}
			$flag = self::flag_key( (string) $board );
			if ( $old ) {
				Quest_Badges::flag( $old, $flag, false );
				if ( $new && class_exists( 'Quest_Notify' ) ) {
					Quest_Notify::send( $old, 'lb_lost', self::board_id( (string) $board ) );
				}
			}
			if ( $new ) {
				Quest_Badges::flag( $new, $flag, true );
				if ( class_exists( 'Quest_Notify' ) ) {
					Quest_Notify::send( $new, 'lb_first', self::board_id( (string) $board ) );
				}
			}
		}
		update_option( self::HOLDERS, array_filter( $now ), false );
	}

	/** The saved boards, rebuilt first when they are old. */
	public static function data(): array {
		$data = get_option( self::OPTION );
		if ( ! is_array( $data ) || empty( $data['boards'] ) || ( time() - (int) ( $data['at'] ?? 0 ) ) > self::STALE ) {
			$data = self::rebuild();
		}
		return $data;
	}

	/** @return array{total:int, rows:array} one board. */
	public static function board( string $board ): array {
		return self::data()['boards'][ $board ] ?? array( 'total' => 0, 'rows' => array() );
	}

	/**
	 * Where a creator stands on a board: position (1 = first, 0 = not on it) and,
	 * when outside the top 100, the rank points still needed to pass number 100.
	 */
	public static function standing( int $user_id, string $board ): array {
		$b = self::board( $board );
		foreach ( $b['rows'] as $i => $row ) {
			if ( (int) $row['id'] === $user_id ) {
				return array( 'pos' => $i + 1, 'need' => 0 );
			}
		}
		$last = end( $b['rows'] );
		$need = count( $b['rows'] ) >= self::TOP && $last ? max( 1, (int) $last['points'] - Quest_Rewards::rank_points( $user_id ) + 1 ) : 0;
		return array( 'pos' => 0, 'need' => $need );
	}

	/** The boards a creator is number 1 on (board keys). */
	public static function firsts( int $user_id ): array {
		$holders = get_option( self::HOLDERS, array() );
		return is_array( $holders ) ? array_keys( array_filter( $holders, fn( $id ) => (int) $id === $user_id ) ) : array();
	}

	/* ------------------------------------------------------------------ */
	/* The page                                                            */
	/* ------------------------------------------------------------------ */

	/** Signed-in accounts only; visitors are already sent home by Quest_Accounts::visitors_gate. */
	public static function members_only(): void {
		if ( get_query_var( self::QUERY_VAR ) && ! is_user_logged_in() ) {
			wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( self::url() ), Quest_Accounts::url( 'login' ) ) );
			exit;
		}
	}

	public static function template_include( string $template ): string {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return $template;
		}
		if ( '' === self::viewed() ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return get_404_template() ?: $template;
		}
		status_header( 200 );
		return locate_template( 'quest/leaderboards.php' ) ?: QUEST_CORE_DIR . 'templates/leaderboards-page.php';
	}

	public static function document_title( string $title ): string {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return $title;
		}
		$board = self::viewed();
		/* translators: %s: board name, e.g. Overall or Design */
		return sprintf( __( '%s leaderboard', 'quest-core' ), self::label( $board ?: 'overall' ) ) . ' · ' . get_bloginfo( 'name' );
	}
}
