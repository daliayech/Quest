<?php
/**
 * Showcase: creators' services (and, under "Work samples", their Solo quests) in one marketplace-style page, /showcase/.
 *
 *   /showcase/                          all work, with the category tiles
 *   /showcase/{category}/               one category, with its specialty pills
 *   /showcase/{category}/{specialty}/   one specialty
 *
 * By default it lists services (Quest_Services), which buyers order. ?show=work lists Solo quests
 * (Quest_Solo) instead. Filters and sort come from the query string:
 * score, rank[], lv, tools[], top, avail, audience, video, budget, pmin, pmax, days, q, sort, pg.
 *
 * Sorting and filtering needs plain numbers in post meta, so each service and Solo quest keeps
 * an index that is updated whenever its reviews, likes, media, packages or specialty change:
 *
 *   _q_sc_overall  Overall score out of 100 (-1 when not reviewed yet)
 *   _q_sc_reviews  number of reviews
 *   _q_sc_likes    number of likes
 *   _q_sc_video    1 when the work is a video
 *   _q_sc_cat      the specialty's category (parent term id)
 *   _q_sc_best     "Recommended" order: the score pulled toward 70 while there are few reviews, ×10
 *   _q_sc_price    services: the cheapest package, in millimes
 *   _q_sc_days     services: the fastest delivery, in days
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Showcase {

	const QUERY_VAR = 'quest_showcase';
	const PER_PAGE  = 24;
	const TOP_SCORE = 90; // "Top rated": Overall 90+ …
	const TOP_MIN   = 3;  // … from at least 3 reviews.

	private static bool $syncing = false;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( self::QUERY_VAR, 'sc_cat', 'sc_spec' ) ) );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ) );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ) );
		add_filter( 'body_class', fn( $c ) => get_query_var( self::QUERY_VAR ) ? array_merge( $c, array( 'q-wide', 'q-showcase' ) ) : $c );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_meta' ), 10, 3 );
		}
	}

	public static function rewrite(): void {
		add_rewrite_rule( '^showcase/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
		add_rewrite_rule( '^showcase/([^/]+)/?$', 'index.php?' . self::QUERY_VAR . '=1&sc_cat=$matches[1]', 'top' );
		add_rewrite_rule( '^showcase/([^/]+)/([^/]+)/?$', 'index.php?' . self::QUERY_VAR . '=1&sc_cat=$matches[1]&sc_spec=$matches[2]', 'top' );
	}

	/* ------------------------------------------------------------------ */
	/* Index                                                               */
	/* ------------------------------------------------------------------ */

	public static function on_meta( $meta_id, $post_id, $key ): void {
		if ( self::$syncing || ! in_array( $key, array( '_q_reviews', '_quest_likes', '_quest_media', '_q_specialty', '_quest_kind', '_s_reviews', '_s_packages', '_s_gallery', '_s_specialty' ), true ) ) {
			return;
		}
		if ( Quest_Solo::is_solo( (int) $post_id ) || Quest_Services::is_service( (int) $post_id ) ) {
			self::sync( (int) $post_id );
		}
	}

	public static function sync( int $post_id ): void {
		self::$syncing = true;
		$service = Quest_Services::is_service( $post_id );
		if ( $service ) {
			$score   = Quest_Services::score( $post_id );
			$gallery = Quest_Services::gallery( $post_id );
			$media   = $gallery[0] ?? null;
			$spec    = Quest_Services::specialty( $post_id );
			update_post_meta( $post_id, '_q_sc_price', Quest_Services::from_price( $post_id ) );
			update_post_meta( $post_id, '_q_sc_days', Quest_Services::fastest( $post_id ) );
		} else {
			$score = Quest_Solo::score( $post_id );
			$media = Quest_Feed::media( $post_id );
			$spec  = Quest_Solo::specialty( $post_id );
		}
		$n = $score['count'];
		$o = $score['overall'];
		update_post_meta( $post_id, '_q_sc_overall', null === $o ? -1 : $o );
		update_post_meta( $post_id, '_q_sc_reviews', $n );
		update_post_meta( $post_id, '_q_sc_likes', $service ? 0 : count( Quest_Feed::likes( $post_id ) ) );
		update_post_meta( $post_id, '_q_sc_video', $media && 'video' === $media['type'] ? 1 : 0 );
		update_post_meta( $post_id, '_q_sc_cat', $spec ? (int) $spec->parent : 0 );
		// A few great reviews shouldn't beat many good ones: pull the score toward 70 by 3 imaginary reviews.
		update_post_meta( $post_id, '_q_sc_best', (int) round( 10 * ( ( $n * (int) $o ) + 3 * 70 ) / ( $n + 3 ) ) );
		self::$syncing = false;
	}

	/** Index every service and Solo quest (runs on install and update). */
	public static function backfill(): void {
		$ids = get_posts( array(
			'post_type'      => Quest_Services::POST_TYPE,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		) );
		$ids = array_merge( $ids, get_posts( array(
			'post_type'      => Quest_Feed::POST_TYPE,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_quest_kind', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => 'solo', // phpcs:ignore WordPress.DB.SlowDBQuery
		) ) );
		foreach ( $ids as $id ) {
			self::sync( (int) $id );
		}
	}

	/* ------------------------------------------------------------------ */
	/* URLs and the page                                                   */
	/* ------------------------------------------------------------------ */

	/** A specialty's slug without the "specialty-" prefix the seed list gives it. */
	public static function short_slug( WP_Term $term ): string {
		return (string) preg_replace( '/^specialty-/', '', $term->slug );
	}

	public static function url( ?WP_Term $cat = null, ?WP_Term $spec = null, array $args = array() ): string {
		$path = '/showcase/';
		if ( $cat ) {
			$path .= $cat->slug . '/';
			if ( $spec ) {
				$path .= self::short_slug( $spec ) . '/';
			}
		}
		$args = array_filter( $args, fn( $v ) => '' !== $v && null !== $v && 0 !== $v && array() !== $v );
		return add_query_arg( $args, home_url( $path ) );
	}

	/** @return array{cat:?WP_Term, spec:?WP_Term, ok:bool} the category and specialty in the address. */
	public static function viewed(): array {
		$out      = array( 'cat' => null, 'spec' => null, 'ok' => true );
		$cat_slug = sanitize_title( (string) get_query_var( 'sc_cat' ) );
		if ( '' === $cat_slug ) {
			return $out;
		}
		$cat = get_term_by( 'slug', $cat_slug, Quest_Specialties::TAXONOMY );
		if ( ! $cat instanceof WP_Term || 0 !== (int) $cat->parent ) {
			return array( 'cat' => null, 'spec' => null, 'ok' => false );
		}
		$out['cat'] = $cat;
		$spec_slug  = sanitize_title( (string) get_query_var( 'sc_spec' ) );
		if ( '' !== $spec_slug ) {
			$spec = get_term_by( 'slug', 'specialty-' . $spec_slug, Quest_Specialties::TAXONOMY ) ?: get_term_by( 'slug', $spec_slug, Quest_Specialties::TAXONOMY );
			if ( ! $spec instanceof WP_Term || (int) $spec->parent !== (int) $cat->term_id ) {
				return array( 'cat' => $cat, 'spec' => null, 'ok' => false );
			}
			$out['spec'] = $spec;
		}
		return $out;
	}

	public static function template_include( string $template ): string {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return $template;
		}
		if ( ! self::viewed()['ok'] ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return get_404_template() ?: $template;
		}
		status_header( 200 );
		$viewed = self::viewed();
		if ( $viewed['cat'] && is_user_logged_in() ) { // "Browse 3 Showcase categories" mission.
			do_action( 'quest_activity', get_current_user_id(), 'browse', 0, (string) $viewed['cat']->term_id );
		}
		return locate_template( 'quest/showcase.php' ) ?: QUEST_CORE_DIR . 'templates/showcase-page.php';
	}

	public static function document_title( string $title ): string {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return $title;
		}
		$v    = self::viewed();
		$name = $v['spec'] ? $v['spec']->name : ( $v['cat'] ? $v['cat']->name : __( 'Showcase', 'quest-core' ) );
		return $name . ' · ' . get_bloginfo( 'name' );
	}

	/* ------------------------------------------------------------------ */
	/* Filters                                                             */
	/* ------------------------------------------------------------------ */

	/** What the page lists: services (to buy) or work samples (Solo quests). */
	public static function shows(): array {
		return array(
			''     => __( 'Services', 'quest-core' ),
			'work' => __( 'Work samples', 'quest-core' ),
		);
	}

	public static function sorts( string $show = '' ): array {
		if ( 'work' === $show ) {
			return array(
				'best'    => __( 'Recommended', 'quest-core' ),
				'score'   => __( 'Highest score', 'quest-core' ),
				'reviews' => __( 'Most reviewed', 'quest-core' ),
				'likes'   => __( 'Most liked', 'quest-core' ),
				'new'     => __( 'Newest', 'quest-core' ),
			);
		}
		return array(
			'best'       => __( 'Recommended', 'quest-core' ),
			'score'      => __( 'Highest score', 'quest-core' ),
			'reviews'    => __( 'Most reviewed', 'quest-core' ),
			'price_low'  => __( 'Price: low to high', 'quest-core' ),
			'price_high' => __( 'Price: high to low', 'quest-core' ),
			'new'        => __( 'Newest', 'quest-core' ),
		);
	}

	/** Budget choices for services, in TND: key => [min, max] (0 = no limit). */
	public static function budgets(): array {
		return array(
			'u50'     => array( 0, 50, __( 'Under 50 TND', 'quest-core' ) ),
			'50-200'  => array( 50, 200, __( '50 to 200 TND', 'quest-core' ) ),
			'200-500' => array( 200, 500, __( '200 to 500 TND', 'quest-core' ) ),
			'500+'    => array( 500, 0, __( '500 TND and up', 'quest-core' ) ),
		);
	}

	/** Delivery time choices for services: days => label. */
	public static function delivery_steps(): array {
		return array(
			1 => __( 'Express 24h', 'quest-core' ),
			3 => __( 'Up to 3 days', 'quest-core' ),
			7 => __( 'Up to 7 days', 'quest-core' ),
		);
	}

	/** Minimum Overall score choices (out of 100). */
	public static function score_steps(): array {
		return array( 90 => __( '90 and up', 'quest-core' ), 75 => __( '75 and up', 'quest-core' ), 60 => __( '60 and up', 'quest-core' ) );
	}

	/** Minimum creator level choices. */
	public static function level_steps(): array {
		return array( 5, 10, 20, 30 );
	}

	/** The on/off filters shown as pills. */
	public static function toggles(): array {
		return array(
			'top'      => __( 'Top rated', 'quest-core' ),
			'avail'    => __( 'Available today', 'quest-core' ),
			'audience' => __( 'Verified audience', 'quest-core' ),
			'video'    => __( 'Video', 'quest-core' ),
		);
	}

	/** Read the filters from the query string. */
	public static function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$ranks = array_keys( Quest_Rewards::ranks() );
		$f     = array(
			'q'     => mb_substr( sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ), 0, 60 ),
			'score' => absint( $_GET['score'] ?? 0 ),
			'lv'    => absint( $_GET['lv'] ?? 0 ),
			'rank'  => array_values( array_intersect( $ranks, array_map( 'sanitize_key', (array) wp_unslash( $_GET['rank'] ?? array() ) ) ) ),
			'tools' => array_values( array_filter( array_map( fn( $t ) => mb_substr( sanitize_text_field( $t ), 0, 40 ), (array) wp_unslash( $_GET['tools'] ?? array() ) ) ) ),
			'sort'  => sanitize_key( wp_unslash( $_GET['sort'] ?? '' ) ),
			'show'  => 'work' === ( $_GET['show'] ?? '' ) ? 'work' : '',
			'budget' => sanitize_text_field( wp_unslash( $_GET['budget'] ?? '' ) ),
			'pmin'  => absint( $_GET['pmin'] ?? 0 ),
			'pmax'  => absint( $_GET['pmax'] ?? 0 ),
			'days'  => absint( $_GET['days'] ?? 0 ),
		);
		foreach ( array_keys( self::toggles() ) as $key ) {
			$f[ $key ] = empty( $_GET[ $key ] ) ? 0 : 1;
		}
		// phpcs:enable
		if ( ! isset( self::score_steps()[ $f['score'] ] ) ) {
			$f['score'] = 0;
		}
		if ( ! in_array( $f['lv'], self::level_steps(), true ) ) {
			$f['lv'] = 0;
		}
		if ( ! isset( self::sorts( $f['show'] )[ $f['sort'] ] ) || 'best' === $f['sort'] ) {
			$f['sort'] = '';
		}
		// A budget preset fills min and max; "custom" keeps what was typed.
		if ( isset( self::budgets()[ $f['budget'] ] ) ) {
			list( $f['pmin'], $f['pmax'] ) = self::budgets()[ $f['budget'] ];
		} elseif ( 'custom' !== $f['budget'] || ( ! $f['pmin'] && ! $f['pmax'] ) ) {
			$f['budget'] = '';
			$f['pmin']   = 0;
			$f['pmax']   = 0;
		}
		if ( ! isset( self::delivery_steps()[ $f['days'] ] ) ) {
			$f['days'] = 0;
		}
		if ( 'work' === $f['show'] ) { // Prices and delivery belong to services.
			$f['budget'] = '';
			$f['pmin']   = 0;
			$f['pmax']   = 0;
			$f['days']   = 0;
		}
		$f['tools'] = array_slice( $f['tools'], 0, 10 );
		return $f;
	}

	/** True when anything besides the sort narrows the list. */
	public static function narrowed( array $f ): bool {
		unset( $f['sort'], $f['show'], $f['pmin'], $f['pmax'] );
		return (bool) array_filter( $f );
	}

	/**
	 * Creators who pass the creator filters (rank, level, available today, verified audience),
	 * or null when none of those are set.
	 *
	 * @return int[]|null
	 */
	private static function creator_ids( array $f ): ?array {
		if ( ! $f['rank'] && ! $f['lv'] && ! $f['avail'] && ! $f['audience'] ) {
			return null;
		}
		$args = array( 'role' => Quest_Roles::CREATOR, 'fields' => 'ID', 'number' => 5000 );
		if ( $f['audience'] ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'OR',
				array( 'key' => 'quest_audience_status', 'value' => 'verified' ),
				array( 'key' => Quest_Social_Links::LIVE, 'compare' => 'EXISTS' ),
			);
		}
		$today = Quest_Availability::today();
		$out   = array();
		foreach ( array_map( 'intval', get_users( $args ) ) as $uid ) {
			if ( $f['rank'] && ! in_array( Quest_Rewards::rank( $uid ), $f['rank'], true ) ) {
				continue;
			}
			if ( $f['lv'] && Quest_Rewards::level_from_xp( Quest_Rewards::xp( $uid ) ) < $f['lv'] ) {
				continue;
			}
			if ( $f['avail'] && 'available' !== ( Quest_Availability::days( $uid, $today, 1 )[ $today ] ?? '' ) ) {
				continue;
			}
			$out[] = $uid;
		}
		return $out;
	}

	/**
	 * The work that matches.
	 *
	 * @return array{posts: WP_Post[], total: int, pages: int}
	 */
	public static function search( ?WP_Term $cat, ?WP_Term $spec, array $f, int $page = 1 ): array {
		$work = 'work' === $f['show'];
		$meta = array( 'relation' => 'AND' );
		if ( $work ) {
			$meta['kind'] = array( 'key' => '_quest_kind', 'value' => 'solo' );
		}
		if ( $spec ) {
			$meta[] = array( 'key' => $work ? '_q_specialty' : '_s_specialty', 'value' => (int) $spec->term_id, 'type' => 'NUMERIC' );
		} elseif ( $cat ) {
			$meta[] = array( 'key' => '_q_sc_cat', 'value' => (int) $cat->term_id, 'type' => 'NUMERIC' );
		}
		$min = max( $f['score'], $f['top'] ? self::TOP_SCORE : 0 );
		if ( $min ) {
			$meta[] = array( 'key' => '_q_sc_overall', 'value' => $min, 'compare' => '>=', 'type' => 'NUMERIC' );
		}
		if ( $f['top'] ) {
			$meta[] = array( 'key' => '_q_sc_reviews', 'value' => self::TOP_MIN, 'compare' => '>=', 'type' => 'NUMERIC' );
		}
		if ( $f['video'] ) {
			$meta[] = array( 'key' => '_q_sc_video', 'value' => 1, 'type' => 'NUMERIC' );
		}
		foreach ( $f['tools'] as $tool ) {
			// Tools are a stored list; each name sits in quotes inside it.
			$meta[] = array( 'key' => $work ? '_q_tools' : '_s_tools', 'value' => '"' . $tool . '"', 'compare' => 'LIKE' );
		}
		if ( $f['pmin'] ) {
			$meta[] = array( 'key' => '_q_sc_price', 'value' => $f['pmin'] * Quest_Finances::MINOR, 'compare' => '>=', 'type' => 'NUMERIC' );
		}
		if ( $f['pmax'] ) {
			$meta[] = array( 'key' => '_q_sc_price', 'value' => $f['pmax'] * Quest_Finances::MINOR, 'compare' => '<=', 'type' => 'NUMERIC' );
		}
		if ( $f['days'] ) {
			$meta[] = array( 'key' => '_q_sc_days', 'value' => $f['days'], 'compare' => '<=', 'type' => 'NUMERIC' );
		}

		// Sorting needs the index key in the meta query under a name.
		$sort_key = array(
			''           => '_q_sc_best',
			'score'      => '_q_sc_overall',
			'reviews'    => '_q_sc_reviews',
			'likes'      => '_q_sc_likes',
			'price_low'  => '_q_sc_price',
			'price_high' => '_q_sc_price',
		)[ $f['sort'] ] ?? '';
		$orderby = array( 'date' => 'DESC' );
		if ( $sort_key ) {
			$meta['sortkey'] = array( 'key' => $sort_key, 'type' => 'NUMERIC', 'compare' => 'EXISTS' );
			$orderby         = array( 'sortkey' => 'price_low' === $f['sort'] ? 'ASC' : 'DESC', 'date' => 'DESC' );
		}

		$args = array(
			'post_type'      => $work ? Quest_Feed::POST_TYPE : Quest_Services::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => self::PER_PAGE,
			'paged'          => max( 1, $page ),
			'meta_query'     => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery
			'orderby'        => $orderby,
		);
		if ( '' !== $f['q'] ) {
			$args['s'] = $f['q'];
		}
		$creators = self::creator_ids( $f );
		if ( null !== $creators ) {
			$args['author__in'] = $creators ?: array( 0 );
		}
		if ( ! empty( $f['ids'] ) ) { // Boosted spots: the same filters, among these items only.
			$args['post__in'] = array_map( 'intval', $f['ids'] );
			$args['paged']    = 1;
		}
		$q = new WP_Query( Quest_Sanctions::without_hidden( $args ) );
		return array( 'posts' => $q->posts, 'total' => (int) $q->found_posts, 'pages' => (int) $q->max_num_pages );
	}

	/**
	 * How many published pieces each category or specialty has.
	 *
	 * @return array<int, int> term id => count
	 */
	public static function counts( string $key, string $show = '' ): array {
		global $wpdb;
		$work = 'work' === $show;
		if ( 'specialty' === $key ) {
			$key = $work ? '_q_specialty' : '_s_specialty';
		}
		$kind = $work ? "JOIN {$wpdb->postmeta} k ON k.post_id = p.ID AND k.meta_key = '_quest_kind' AND k.meta_value = 'solo'" : '';
		$hidden = Quest_Sanctions::hidden_ids();
		$not    = $hidden ? 'AND p.post_author NOT IN (' . implode( ',', $hidden ) . ')' : ''; // Suspended members' work is off the Showcase.
		$rows = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT m.meta_value AS term, COUNT(*) AS n FROM {$wpdb->postmeta} m
			 JOIN {$wpdb->posts} p ON p.ID = m.post_id
			 {$kind}
			 WHERE m.meta_key = %s AND p.post_type = %s AND p.post_status = 'publish' {$not}
			 GROUP BY m.meta_value", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $kind is fixed SQL, $not holds only ids.
			$key,
			$work ? Quest_Feed::POST_TYPE : Quest_Services::POST_TYPE
		) );
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->term ] = (int) $r->n;
		}
		return $out;
	}

	/**
	 * The tools used most in a category (or everywhere), for the Tools filter.
	 *
	 * @return string[]
	 */
	public static function popular_tools( ?WP_Term $cat, string $show = '', int $limit = 24 ): array {
		global $wpdb;
		$tkey   = 'work' === $show ? '_q_tools' : '_s_tools';
		$cat_id = $cat ? (int) $cat->term_id : 0;
		$join   = $cat_id ? $wpdb->prepare( "JOIN {$wpdb->postmeta} c ON c.post_id = m.post_id AND c.meta_key = '_q_sc_cat' AND c.meta_value = %d", $cat_id ) : '';
		$values = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_status = 'publish' {$join} WHERE m.meta_key = '{$tkey}' LIMIT 2000" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $join is prepared above.
		);
		$count = array();
		$names = array();
		foreach ( $values as $v ) {
			foreach ( (array) maybe_unserialize( $v ) as $tool ) {
				$k            = mb_strtolower( (string) $tool );
				$count[ $k ]  = ( $count[ $k ] ?? 0 ) + 1;
				$names[ $k ] ??= (string) $tool;
			}
		}
		arsort( $count );
		return array_map( fn( $k ) => $names[ $k ], array_slice( array_keys( $count ), 0, $limit ) );
	}

	/** Line icons for the categories, matched by slug (it stays the same when a name is translated or renamed; unknown ones get a star). */
	public static function icon( string $slug, int $size = 28 ): string {
		$paths = array(
			'design'                     => '<path d="M12 19l7-7 3 3-7 7-3-3z"/><path d="M18 13l-1.5-7.5L2 2l3.5 14.5L13 18l5-5z"/><path d="M2 2l7.6 7.6"/><circle cx="11" cy="11" r="2"/>',
			'uiux-and-product'          => '<rect x="3" y="3" width="18" height="14" rx="2"/><path d="M3 7h18M8 21h8M12 17v4"/><path d="M7 11h5M7 14h3"/>',
			'video-and-animation'        => '<rect x="2" y="5" width="14" height="14" rx="2"/><path d="M16 10l6-4v12l-6-4z"/>',
			'photography'                => '<path d="M4 7h3l2-3h6l2 3h3a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V8a1 1 0 0 1 1-1z"/><circle cx="12" cy="13" r="4"/>',
			'web-and-development'        => '<path d="M8 8l-5 4 5 4M16 8l5 4-5 4M14 4l-4 16"/>',
			'ugc-and-influence'          => '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/><path d="M10.5 8.5v5l4-2.5z"/>',
			'content-and-writing'        => '<path d="M4 20h4L19 9l-4-4L4 16v4z"/><path d="M13.5 6.5l4 4M14 20h6"/>',
			'social-media-and-community' => '<circle cx="9" cy="8" r="3"/><path d="M3 20a6 6 0 0 1 12 0"/><circle cx="17" cy="9" r="2.5"/><path d="M16 14.5a5 5 0 0 1 5.5 5"/>',
			'marketing-and-ads'          => '<path d="M3 11v3a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1z"/><path d="M15 8a5 5 0 0 1 0 8M18 5a9 9 0 0 1 0 14"/>',
			'audio-and-music'            => '<path d="M9 18V5l11-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="17" cy="16" r="3"/>',
			'business-and-strategy'      => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 6-7"/><path d="M16 7h4v4"/>',
		);
		$path = $paths[ $slug ] ?? '<path d="M12 3l2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.6 6.6 19.5l1.2-6L3.3 9.3l6.1-.7z"/>';
		return '<svg class="q-sc__icon" viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg>';
	}
}
