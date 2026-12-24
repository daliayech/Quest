<?php
/**
 * XP and rank points from reviews: one safe place that pays them, keeps a history and
 * tells the member what they earned on the next page they open.
 *
 * Every payment is a row in {prefix}quest_xp with a unique key (for example
 * "solo:12:7" = Solo quest 12 reviewed by member 7), so the same review can never pay twice.
 * Totals still live in user meta (quest_xp, quest_rank_points) because the rest of the
 * plugin reads them there; they are only changed inside a per-member lock, so two reviews
 * landing at the same moment can't overwrite each other.
 *
 * Sources and their rules (all editable in wp-admin › Quest Badges › XP settings):
 *   coop   the company's review at the end of a Co-op quest (size base × score, min 300, snipe bonus)
 *   solo   a review of a Solo quest: 10 XP from a creator or company, 1 from an Explorer,
 *          at most 150 per Solo quest and 150 per day (past that, no rank points either)
 *   order  the buyer's scores on a Showcase order: 2 XP per TND (at most 200) × score
 * Then the gentle slowdown at higher levels: XP / (1 + 0.02 × (level − 1)).
 *
 * User meta quest_fx holds what to show next time: XP gains, a rank change. The level-up
 * window compares the level with quest_seen_level (templates/partials/levelup.php).
 */

defined( 'ABSPATH' ) || exit;

final class Quest_XP {

	const DB_VERSION = '1';
	const OPTION     = 'quest_xp_rules';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'quest_xp';
	}

	public static function locks_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'quest_locks';
	}

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_fx' ), 4 );
	}

	public static function install(): void {
		global $wpdb;
		if ( get_option( 'quest_xp_db' ) !== self::DB_VERSION || ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', self::table() ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			$charset = $wpdb->get_charset_collate();
			dbDelta( 'CREATE TABLE ' . self::table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				xp int(11) NOT NULL DEFAULT 0,
				points int(11) NOT NULL DEFAULT 0,
				source varchar(20) NOT NULL DEFAULT '',
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				from_user bigint(20) unsigned NOT NULL DEFAULT 0,
				ukey varchar(120) NOT NULL,
				note varchar(190) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				revoked tinyint(1) NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY ukey (ukey),
				KEY member (user_id,created_at),
				KEY object (source,object_id)
			) $charset;" );
			dbDelta( 'CREATE TABLE ' . self::locks_table() . " (
				name varchar(80) NOT NULL,
				at bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (name)
			) $charset;" );
			update_option( 'quest_xp_db', self::DB_VERSION );
		}
		if ( ! get_option( 'quest_xp_backfilled' ) ) {
			self::backfill();
			update_option( 'quest_xp_backfilled', 1, false );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Rules (admin-editable)                                              */
	/* ------------------------------------------------------------------ */

	/** Field => [default, label, help, step]. */
	public static function rule_fields(): array {
		return array(
			'coop_small'     => array( 600, __( 'Co-op base XP: Small quest', 'quest-core' ), '', 1 ),
			'coop_medium'    => array( 1500, __( 'Co-op base XP: Medium quest', 'quest-core' ), '', 1 ),
			'coop_large'     => array( 3000, __( 'Co-op base XP: Large quest', 'quest-core' ), '', 1 ),
			'coop_epic'      => array( 6000, __( 'Co-op base XP: Epic quest', 'quest-core' ), __( 'The base is multiplied by 0.25 + 0.25 × stars (a 20/20 review = 5 stars = × 1.5).', 'quest-core' ), 1 ),
			'coop_min'       => array( 300, __( 'Co-op minimum XP', 'quest-core' ), __( 'A finished Co-op quest never gives less than this (before the level slowdown).', 'quest-core' ), 1 ),
			'solo_review'    => array( 10, __( 'Solo review XP (creator or company)', 'quest-core' ), '', 1 ),
			'solo_explorer'  => array( 1, __( 'Solo review XP (Explorer)', 'quest-core' ), '', 1 ),
			'solo_per_quest' => array( 150, __( 'Solo XP limit per Solo quest', 'quest-core' ), '', 1 ),
			'solo_per_day'   => array( 150, __( 'Solo XP limit per day', 'quest-core' ), __( 'Counted per creator, from midnight in the site time zone.', 'quest-core' ), 1 ),
			'order_per_tnd'  => array( 2, __( 'Order XP per TND of the package', 'quest-core' ), '', 0.1 ),
			'order_max'      => array( 200, __( 'Order base XP limit', 'quest-core' ), __( 'Then multiplied by the score like Co-op, so an order gives 30 to 300 XP with the defaults.', 'quest-core' ), 1 ),
			'slowdown'       => array( 0.02, __( 'Level slowdown', 'quest-core' ), __( 'Earned XP = XP / (1 + this × (level − 1)). 0 turns it off.', 'quest-core' ), 0.005 ),
			'weight_coop'    => array( 1, __( 'Rank points weight: Co-op', 'quest-core' ), __( 'A 20/20 review gives 30 rank points × this weight, 10/20 gives 0, 0/20 takes 30 × weight away.', 'quest-core' ), 0.05 ),
			'weight_order'   => array( 0.5, __( 'Rank points weight: Showcase order', 'quest-core' ), '', 0.05 ),
			'weight_solo'    => array( 0.2, __( 'Rank points weight: Solo review', 'quest-core' ), '', 0.05 ),
			'weight_explorer' => array( 0, __( 'Rank points weight: Explorer review', 'quest-core' ), '', 0.05 ),
		);
	}

	public static function rule( string $key ): float {
		static $saved = null;
		if ( null === $saved ) {
			$saved = get_option( self::OPTION, array() );
			$saved = is_array( $saved ) ? $saved : array();
		}
		$fields = self::rule_fields();
		if ( isset( $saved[ $key ] ) && is_numeric( $saved[ $key ] ) ) {
			return (float) $saved[ $key ];
		}
		return (float) ( $fields[ $key ][0] ?? 0 );
	}

	public static function admin_menu(): void {
		add_submenu_page( 'quest-badges', __( 'XP settings', 'quest-core' ), __( 'XP settings', 'quest-core' ), 'manage_options', 'quest-xp', array( __CLASS__, 'settings_page' ) );
	}

	public static function register_settings(): void {
		register_setting( 'quest_xp', 'quest_snipe_bonus', array( 'type' => 'integer', 'default' => 25, 'sanitize_callback' => fn( $v ) => max( 0, min( 200, absint( $v ) ) ) ) );
		register_setting( 'quest_xp', self::OPTION, array(
			'type'              => 'array',
			'default'           => array(),
			'sanitize_callback' => function ( $v ) {
				$out = array();
				foreach ( self::rule_fields() as $k => $f ) {
					if ( isset( $v[ $k ] ) && is_numeric( $v[ $k ] ) ) {
						$out[ $k ] = max( 0, min( 100000, (float) $v[ $k ] ) );
					}
				}
				return $out;
			},
		) );
	}

	public static function settings_page(): void {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'XP settings', 'quest-core' ); ?></h1>
			<p><?php esc_html_e( 'Changes apply to reviews from now on. XP already earned stays as it is.', 'quest-core' ); ?></p>
			<form method="post" action="options.php">
				<?php settings_fields( 'quest_xp' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="quest_snipe_bonus"><?php esc_html_e( 'Snipe bonus', 'quest-core' ); ?></label></th>
						<td><input type="number" min="0" max="200" step="1" id="quest_snipe_bonus" name="quest_snipe_bonus" value="<?php echo esc_attr( (string) Quest_Trades::snipe_bonus() ); ?>" class="small-text"> %
							<p class="description"><?php esc_html_e( 'Extra XP a creator earns at the end of a Co-op quest when they won their role with a snipe.', 'quest-core' ); ?></p></td>
					</tr>
					<?php foreach ( self::rule_fields() as $k => $f ) : ?>
						<tr>
							<th scope="row"><label for="qxp-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $f[1] ); ?></label></th>
							<td><input type="number" min="0" step="<?php echo esc_attr( (string) $f[3] ); ?>" id="qxp-<?php echo esc_attr( $k ); ?>" name="<?php echo esc_attr( self::OPTION . '[' . $k . ']' ); ?>" value="<?php echo esc_attr( (string) ( 0 + self::rule( $k ) ) ); ?>" class="small-text">
								<?php if ( $f[2] ) : ?><p class="description"><?php echo esc_html( $f[2] ); ?></p><?php endif; ?></td>
						</tr>
					<?php endforeach; ?>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Locks: one writer per member at a time                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Run $fn while holding a lock named $name. A row in the locks table is the lock: inserting a
	 * row that already exists fails, on MySQL and on SQLite alike. Waits up to 5 seconds; a lock
	 * older than 15 seconds is treated as left over from a crashed request.
	 */
	public static function locked( string $name, callable $fn ) {
		global $wpdb;
		$table = self::locks_table();
		$name  = substr( $name, 0, 80 );
		$got   = false;
		$was   = $wpdb->suppress_errors( true );
		for ( $i = 0; $i < 50; $i++ ) {
			if ( $wpdb->insert( $table, array( 'name' => $name, 'at' => time() ), array( '%s', '%d' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$got = true;
				break;
			}
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE name = %s AND at < %d", $name, time() - 15 ) ); // phpcs:ignore WordPress.DB
			usleep( 100000 );
		}
		$wpdb->suppress_errors( $was );
		try {
			return $fn();
		} finally {
			if ( $got ) {
				$wpdb->delete( $table, array( 'name' => $name ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
	}

	/** Lock one member's numbers and read them fresh from the database. */
	public static function for_member( int $user_id, callable $fn ) {
		return self::locked( 'member:' . $user_id, function () use ( $user_id, $fn ) {
			wp_cache_delete( $user_id, 'user_meta' );
			return $fn();
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Paying and taking back                                              */
	/* ------------------------------------------------------------------ */

	/** The gentle slowdown at higher levels. */
	public static function slow( int $raw, int $user_id ): int {
		$level = Quest_Rewards::level_from_xp( Quest_Rewards::xp( $user_id ) );
		return (int) round( $raw / ( 1 + self::rule( 'slowdown' ) * ( $level - 1 ) ) );
	}

	/**
	 * Pay XP and rank points once for one review.
	 *
	 * @param array $a key (unique), source, object_id, from_user, xp (before the slowdown),
	 *                 points (signed), note, at (UTC mysql, default now), record_only (history only,
	 *                 totals already paid), quiet (no pop-up).
	 * @return array|null What was paid {xp, points, level_from, level_to, rank_old, rank_new}, or null if this key was paid before.
	 */
	public static function award( int $user_id, array $a ): ?array {
		global $wpdb;
		if ( ! $user_id || empty( $a['key'] ) ) {
			return null;
		}
		$res = self::for_member( $user_id, function () use ( $wpdb, $user_id, $a ) {
			$table = self::table();
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE ukey = %s", $a['key'] ) ) ) { // phpcs:ignore WordPress.DB
				return null;
			}
			$source = (string) ( $a['source'] ?? '' );
			$object = (int) ( $a['object_id'] ?? 0 );
			$at     = (string) ( $a['at'] ?? current_time( 'mysql', true ) );
			$record = ! empty( $a['record_only'] );
			$xp     = $record ? (int) ( $a['xp'] ?? 0 ) : self::slow( max( 0, (int) ( $a['xp'] ?? 0 ) ), $user_id );
			$note   = (string) ( $a['note'] ?? '' );
			if ( 'solo' === $source && ! $record ) {
				$left = self::solo_room( $user_id, $object, $at );
				if ( $xp > $left ) {
					$note = $left ? __( 'Solo limit reached: part of this review counted.', 'quest-core' ) : __( 'Solo limit reached: no XP from this review.', 'quest-core' );
					$xp   = $left;
					if ( ! $left && (int) ( $a['points'] ?? 0 ) > 0 ) {
						$a['points'] = 0; // Past the limit a good review adds no rank points either; a bad one still counts.
					}
				}
			}
			$xp_before  = Quest_Rewards::xp( $user_id );
			$pts_before = Quest_Rewards::rank_points( $user_id );
			$pts_after  = $record ? $pts_before : max( 0, $pts_before + (int) ( $a['points'] ?? 0 ) );
			$points     = $record ? (int) ( $a['points'] ?? 0 ) : $pts_after - $pts_before;

			$ok = $wpdb->insert( $table, array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				'user_id'    => $user_id,
				'xp'         => $xp,
				'points'     => $points,
				'source'     => $source,
				'object_id'  => $object,
				'from_user'  => (int) ( $a['from_user'] ?? 0 ),
				'ukey'       => substr( (string) $a['key'], 0, 120 ),
				'note'       => mb_substr( $note, 0, 190 ),
				'created_at' => $at,
			), array( '%d', '%d', '%d', '%s', '%d', '%d', '%s', '%s', '%s' ) );
			if ( ! $ok ) {
				return null; // Someone else wrote this key a moment ago.
			}
			if ( $record ) {
				return array( 'xp' => $xp, 'points' => $points, 'level_from' => 0, 'level_to' => 0, 'rank_old' => '', 'rank_new' => '' );
			}
			update_user_meta( $user_id, 'quest_xp', $xp_before + $xp );
			update_user_meta( $user_id, 'quest_rank_points', $pts_after );
			$out = array(
				'xp'         => $xp,
				'points'     => $points,
				'level_from' => Quest_Rewards::level_from_xp( $xp_before ),
				'level_to'   => Quest_Rewards::level_from_xp( $xp_before + $xp ),
				'rank_old'   => Quest_Rewards::rank_for_points( $pts_before ),
				'rank_new'   => Quest_Rewards::rank_for_points( $pts_after ),
			);
			if ( $out['level_to'] > $out['level_from'] && '' === get_user_meta( $user_id, 'quest_seen_level', true ) ) {
				update_user_meta( $user_id, 'quest_seen_level', $out['level_from'] ); // So the level-up window plays even before a first profile visit.
			}
						if ( empty( $a['quiet'] ) && ( $xp || $points ) ) {
				self::queue_fx( $user_id, array( 'xp' => $xp, 'points' => $points, 'source' => $source, 'rank_old' => $out['rank_old'], 'rank_new' => $out['rank_new'] ) );
			}
			return $out;
		} );
		if ( $res && ! empty( $res['rank_old'] ) && $res['rank_old'] !== $res['rank_new'] ) {
			$order = array_keys( Quest_Rewards::ranks() );
			$move  = array_search( $res['rank_new'], $order, true ) <=> array_search( $res['rank_old'], $order, true );
			do_action( 'quest_rank_changed', $user_id, $res['rank_old'], $res['rank_new'], $move );
		}
		if ( $res && ! empty( $res['xp'] ) && empty( $a['record_only'] ) ) {
			do_action( 'quest_xp_earned', $user_id, (int) $res['xp'], (string) ( $a['source'] ?? '' ), (int) ( $a['object_id'] ?? 0 ) );
		}
		if ( $res && ! empty( $res['level_to'] ) && $res['level_to'] > $res['level_from'] ) {
			/** Fires when a member reaches a new level. */
			do_action( 'quest_level_up', $user_id, (int) $res['level_from'], (int) $res['level_to'] );
		}
		return $res;
	}

	/**
	 * Take back what a key paid, for example when a review is deleted. Returns true if anything was taken back.
	 *
	 * @param bool $keep_loss leave rank points that were lost: a refund never improves a rank
	 */
	public static function revoke( string $key, bool $keep_loss = false ): bool {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE ukey = %s AND revoked = 0", $key ) ); // phpcs:ignore WordPress.DB
		if ( ! $row ) {
			return false;
		}
		$uid = (int) $row->user_id;
		return (bool) self::for_member( $uid, function () use ( $wpdb, $table, $key, $uid, $keep_loss ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE ukey = %s AND revoked = 0", $key ) ); // phpcs:ignore WordPress.DB
			if ( ! $row ) {
				return false;
			}
			// The key is renamed, so the same review posted again later can pay again.
			$wpdb->update( $table, array( 'revoked' => 1, 'ukey' => substr( $key, 0, 90 ) . ':x' . $row->id ), array( 'id' => $row->id ), array( '%d', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			update_user_meta( $uid, 'quest_xp', max( 0, Quest_Rewards::xp( $uid ) - (int) $row->xp ) );
			$points = $keep_loss ? max( 0, (int) $row->points ) : (int) $row->points;
			update_user_meta( $uid, 'quest_rank_points', max( 0, Quest_Rewards::rank_points( $uid ) - $points ) );
			return true;
		} );
	}

	/** Reverse only the rank points a key moved and keep its XP: the review is gone, the work was still done. */
	public static function revoke_points( string $key ): bool {
		global $wpdb;
		$table = self::table();
		$uid   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM {$table} WHERE ukey = %s AND revoked = 0", $key ) ); // phpcs:ignore WordPress.DB
		if ( ! $uid ) {
			return false;
		}
		return (bool) self::for_member( $uid, function () use ( $wpdb, $table, $key, $uid ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, points FROM {$table} WHERE ukey = %s AND revoked = 0", $key ) ); // phpcs:ignore WordPress.DB
			if ( ! $row || ! (int) $row->points ) {
				return false;
			}
			$wpdb->update( $table, array( 'points' => 0, 'note' => __( 'Review removed: the XP is kept, its rank points are reversed.', 'quest-core' ) ), array( 'id' => $row->id ), array( '%d', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			update_user_meta( $uid, 'quest_rank_points', max( 0, Quest_Rewards::rank_points( $uid ) - (int) $row->points ) );
			return true;
		} );
	}

	/** Solo XP still allowed for this Solo quest and this day. */
	private static function solo_room( int $user_id, int $post_id, string $at ): int {
		global $wpdb;
		$table    = self::table();
		$on_quest = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(xp),0) FROM {$table} WHERE source = 'solo' AND object_id = %d AND user_id = %d AND revoked = 0", $post_id, $user_id ) ); // phpcs:ignore WordPress.DB
		$tz       = wp_timezone();
		$day      = ( new DateTimeImmutable( $at, new DateTimeZone( 'UTC' ) ) )->setTimezone( $tz )->setTime( 0, 0 );
		$from     = $day->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$to       = $day->modify( '+1 day' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$today    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(xp),0) FROM {$table} WHERE source = 'solo' AND user_id = %d AND revoked = 0 AND created_at >= %s AND created_at < %s", $user_id, $from, $to ) ); // phpcs:ignore WordPress.DB
		return (int) max( 0, min( self::rule( 'solo_per_quest' ) - $on_quest, self::rule( 'solo_per_day' ) - $today ) );
	}

	/* ------------------------------------------------------------------ */
	/* What each kind of review pays                                       */
	/* ------------------------------------------------------------------ */

	/** Stars (1 to 5) for an average out of 20: 0 = 1★, 10 = 3★, 20 = 5★. */
	public static function stars( float $avg20 ): float {
		return 1 + max( 0, min( Quest_Rewards::STAT_MAX, $avg20 ) ) / 5;
	}

	/** A Solo quest review: the author earns a little, more from members than from Explorers. */
	public static function pay_solo_review( int $post_id, int $reviewer, array $scores, string $at = '' ): ?array {
		$author = (int) get_post_field( 'post_author', $post_id );
		if ( ! $author || $author === $reviewer ) {
			return null;
		}
		$explorer = 'explorer' === Quest_Accounts::role_of( $reviewer );
		$avg      = $scores ? array_sum( $scores ) / count( $scores ) : 0;
		return self::award( $author, array(
			'key'       => 'solo:' . $post_id . ':' . $reviewer,
			'source'    => 'solo',
			'object_id' => $post_id,
			'from_user' => $reviewer,
			'xp'        => (int) self::rule( $explorer ? 'solo_explorer' : 'solo_review' ),
			'points'    => Quest_Rewards::points_for_score( $avg, $explorer ? 'explorer' : 'solo' ),
			'at'        => $at ?: current_time( 'mysql', true ),
		) );
	}

	/** Base XP for an order (before the score): per TND of the package, up to a limit. */
	public static function order_base( int $price_millimes ): int {
		return (int) round( min( self::rule( 'order_max' ), self::rule( 'order_per_tnd' ) * $price_millimes / Quest_Finances::MINOR ) );
	}

	/** The buyer's scores on a finished Showcase order. */
	public static function pay_order_review( int $order_id, int $seller, int $buyer, int $price_millimes, array $scores, string $at = '' ): ?array {
		$avg = $scores ? array_sum( $scores ) / count( $scores ) : 0;
		return self::award( $seller, array(
			'key'       => 'order:' . $order_id,
			'source'    => 'order',
			'object_id' => $order_id,
			'from_user' => $buyer,
			'xp'        => (int) round( self::order_base( $price_millimes ) * ( 0.25 + 0.25 * self::stars( $avg ) ) ),
			'points'    => Quest_Rewards::points_for_score( $avg, 'order' ),
			'at'        => $at ?: current_time( 'mysql', true ),
		) );
	}

	/* ------------------------------------------------------------------ */
	/* History                                                             */
	/* ------------------------------------------------------------------ */

	/** Latest XP rows for a member, newest first. */
	public static function history( int $user_id, int $limit = 20 ): array {
		global $wpdb;
		$table = self::table();
		return Quest_I18n::replay_rows( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d AND revoked = 0 ORDER BY created_at DESC, id DESC LIMIT %d", $user_id, $limit ) ) ?: array(), 'note' ); // phpcs:ignore WordPress.DB
	}

	/** XP per source, for the summary above the history. */
	public static function totals( int $user_id ): array {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT source, SUM(xp) AS xp, COUNT(*) AS n FROM {$table} WHERE user_id = %d AND revoked = 0 GROUP BY source", $user_id ) ) ?: array(); // phpcs:ignore WordPress.DB
		$out   = array();
		foreach ( $rows as $r ) {
			$out[ $r->source ] = array( 'xp' => (int) $r->xp, 'n' => (int) $r->n );
		}
		return $out;
	}

	public static function source_label( string $source ): string {
		$labels = array(
			'coop'  => __( 'Co-op quest', 'quest-core' ),
			'solo'  => __( 'Solo quest review', 'quest-core' ),
			'order' => __( 'Showcase order', 'quest-core' ),
		);
		return $labels[ $source ] ?? __( 'Bonus', 'quest-core' );
	}

	/** Where a history row links to, and its title. */
	public static function object_link( object $row ): array {
		$id = (int) $row->object_id;
		if ( ! $id || ! get_post( $id ) ) {
			return array( '', '' );
		}
		switch ( $row->source ) {
			case 'coop':
				return array( Quest_Quests::url( $id ), get_the_title( $id ) );
			case 'solo':
				$title = (string) get_post_meta( $id, '_q_title', true );
				return array( Quest_Solo::url( $id ), $title ?: __( 'Solo quest', 'quest-core' ) );
			case 'order':
				$sid = (int) get_post_meta( $id, '_o_service', true );
				return array( $sid ? Quest_Services::url( $sid ) : '', $sid ? get_the_title( $sid ) : get_the_title( $id ) );
		}
		return array( '', '' );
	}

	/* ------------------------------------------------------------------ */
	/* What the member sees next time                                      */
	/* ------------------------------------------------------------------ */

	private static function queue_fx( int $user_id, array $event ): void {
		$fx   = get_user_meta( $user_id, 'quest_fx', true );
		$fx   = is_array( $fx ) ? $fx : array();
		$fx[] = $event;
		update_user_meta( $user_id, 'quest_fx', array_slice( $fx, -20 ) );
	}

	/** On any page: the XP pop-up, the rank window and the level-up hologram, once each. */
	public static function render_fx(): void {
		$uid = get_current_user_id();
		if ( ! $uid || is_admin() ) {
			return;
		}
		$role = Quest_Accounts::role_of( $uid );
		if ( '' === $role || 'explorer' === $role ) {
			return;
		}
		if ( ! get_user_meta( $uid, Quest_Tutorial::META, true ) ) {
			return; // The welcome tutorial opens first; the news waits for the next page.
		}
		$fx = get_user_meta( $uid, 'quest_fx', true );
		if ( is_array( $fx ) && $fx ) {
			delete_user_meta( $uid, 'quest_fx' );
		}
		$fx = is_array( $fx ) ? $fx : array();

		$xp     = 0;
		$points = 0;
		$srcs   = array();
		$rank   = null;
		foreach ( $fx as $e ) {
			$xp     += (int) ( $e['xp'] ?? 0 );
			$points += (int) ( $e['points'] ?? 0 );
			$srcs[]  = (string) ( $e['source'] ?? '' );
			if ( ! empty( $e['rank_old'] ) && $e['rank_old'] !== $e['rank_new'] ) {
				$rank = $rank ? array( 'old' => $rank['old'], 'new' => $e['rank_new'] ) : array( 'old' => $e['rank_old'], 'new' => $e['rank_new'] );
			}
		}
		if ( $rank && $rank['old'] === $rank['new'] ) {
			$rank = null;
		}
		$srcs = array_values( array_unique( array_filter( $srcs ) ) );
		if ( $xp || $points ) {
			$from = 1 === count( $srcs ) ? self::source_label( $srcs[0] ) : __( 'Reviews', 'quest-core' );
			?>
			<div class="q-xptoast" data-q-xptoast role="status" hidden>
				<span class="q-xptoast__xp q-num">+<?php echo esc_html( number_format_i18n( $xp ) ); ?> XP</span>
				<span class="q-xptoast__from"><?php echo esc_html( $from ); ?><?php if ( $points ) : ?> · <span class="q-num"><?php echo esc_html( ( $points > 0 ? '+' : '' ) . number_format_i18n( $points ) ); ?></span> <?php esc_html_e( 'rank points', 'quest-core' ); ?><?php endif; ?></span>
				<a class="q-xptoast__link" href="<?php echo esc_url( Quest_Profiles::profile_url( $uid ) . '#stats' ); ?>"><?php esc_html_e( 'See where it came from', 'quest-core' ); ?></a>
			</div>
			<?php
		}

		$member_id = $uid;
		$is_owner  = true;
		$level     = Quest_Profiles::level( $uid );
		include QUEST_CORE_DIR . 'templates/partials/levelup.php';

		if ( $rank && ! empty( $GLOBALS['quest_levelup_shown'] ) ) {
			// One window at a time: the rank news waits for the next page.
			self::queue_fx( $uid, array( 'xp' => 0, 'points' => 0, 'source' => '', 'rank_old' => $rank['old'], 'rank_new' => $rank['new'] ) );
			$rank = null;
		}
		if ( $rank ) {
			$ranks = Quest_Rewards::ranks();
			$order = array_keys( $ranks );
			$up    = array_search( $rank['new'], $order, true ) > array_search( $rank['old'], $order, true );
			?>
			<div class="q-levelup q-levelup--rank q-rank-<?php echo esc_attr( $rank['new'] ); ?><?php echo $up ? '' : ' is-down'; ?>" data-q-levelup data-from="0" data-to="0" hidden>
				<div class="q-levelup__card" role="dialog" aria-modal="true" aria-labelledby="q-rankup-title" tabindex="-1">
					<span class="q-levelup__rays" aria-hidden="true"></span>
					<p class="q-levelup__kicker" id="q-rankup-title"><?php echo $up ? esc_html__( 'Rank up', 'quest-core' ) : esc_html__( 'Rank down', 'quest-core' ); ?></p>
					<div class="q-levelup__num q-levelup__num--rank" aria-hidden="true"><span class="q-levelup__ring"></span><b><?php echo esc_html( mb_substr( $ranks[ $rank['new'] ]['label'], 0, 1 ) ); ?></b></div>
					<p class="q-levelup__line">
						<?php /* translators: 1: old rank, 2: new rank */ printf( esc_html__( '%1$s → %2$s', 'quest-core' ), esc_html( $ranks[ $rank['old'] ]['label'] ), '<strong>' . esc_html( $ranks[ $rank['new'] ]['label'] ) . '</strong>' ); ?>
					</p>
					<p class="q-levelup__next"><?php echo $up ? esc_html__( 'Your profile border has a new colour.', 'quest-core' ) : esc_html__( 'Strong reviews on your next quests win it back.', 'quest-core' ); ?></p>
					<div class="q-levelup__acts">
						<button type="button" class="q-btn q-btn--amber" data-q-levelup-close><?php echo $up ? esc_html__( 'Keep going', 'quest-core' ) : esc_html__( 'Got it', 'quest-core' ); ?></button>
					</div>
				</div>
			</div>
			<?php
		}
	}

	/* ------------------------------------------------------------------ */
	/* One-time catch-up for reviews made before this step                 */
	/* ------------------------------------------------------------------ */

	public static function backfill(): void {
		// Co-op reviews already paid their XP: write them into the history only.
		$quests = get_posts( array( 'post_type' => Quest_Quests::POST_TYPE, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_q_rev_shown' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		foreach ( $quests as $qid ) {
			$shown = get_post_meta( $qid, '_q_rev_shown', true );
			foreach ( is_array( $shown ) ? $shown : array() as $creator => $s ) {
				if ( ! empty( $s['xp'] ) || ! empty( $s['points'] ) ) {
					self::award( (int) $creator, array( 'key' => 'coop:' . $qid . ':' . $creator, 'source' => 'coop', 'object_id' => (int) $qid, 'from_user' => Quest_Quests::company( (int) $qid ), 'xp' => (int) $s['xp'], 'points' => (int) $s['points'], 'at' => (string) $s['at'], 'record_only' => true ) );
				}
			}
		}
		// Solo reviews: pay them now, oldest first, so the limits apply as they would have.
		$solos = get_posts( array( 'post_type' => Quest_Feed::POST_TYPE, 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_q_reviews' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		$todo  = array();
		foreach ( $solos as $pid ) {
			foreach ( Quest_Solo::reviews( (int) $pid ) as $reviewer => $r ) {
				$todo[] = array( (int) $pid, (int) $reviewer, array_intersect_key( $r, Quest_Solo::stats() ), (string) ( $r['at'] ?? '' ) );
			}
		}
		usort( $todo, fn( $a, $b ) => strcmp( $a[3], $b[3] ) );
		foreach ( $todo as $t ) {
			self::pay_solo_review( $t[0], $t[1], $t[2], $t[3] ?: current_time( 'mysql', true ) );
		}
		// Scored Showcase orders.
		$orders = get_posts( array( 'post_type' => Quest_Orders::POST_TYPE, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_o_review' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		foreach ( $orders as $oid ) {
			$r = get_post_meta( $oid, '_o_review', true );
			if ( is_array( $r ) ) {
				self::pay_order_review( (int) $oid, Quest_Orders::seller( (int) $oid ), (int) ( $r['by'] ?? 0 ), (int) Quest_Orders::pkg( (int) $oid )['price'], array_intersect_key( $r, Quest_Services::stats() ), (string) ( $r['at'] ?? '' ) );
				Quest_Badges::bump( Quest_Orders::seller( (int) $oid ), 'reviews' );
			}
		}
	}
}
