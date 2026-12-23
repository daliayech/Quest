<?php
/**
 * Finances: one record (ledger) of every money and coin movement on Quest.
 *
 * Every payment module (Konnect in step 6, coins and boosts in step 8) writes here
 * with Quest_Finances::record(). Members see their own page at /finances/, and the
 * admin sees platform totals under Quest Finances in wp-admin.
 *
 * Money is stored as whole millimes (1 TND = 1000 millimes), so sums never round wrongly.
 * Signs follow the member: positive = money or coins coming to them, negative = going out.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Finances {

	const QUERY_VAR = 'quest_finances';
	const CURRENCY  = 'TND';
	const MINOR     = 1000; // millimes per dinar
	const PER_PAGE  = 50;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( self::QUERY_VAR ) ) );
		add_action( 'template_redirect', array( __CLASS__, 'guard' ), 4 );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_quest_finances_sample', array( __CLASS__, 'admin_sample' ) );
		add_action( 'admin_post_quest_finances_csv', array( __CLASS__, 'admin_csv' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Storage                                                             */
	/* ------------------------------------------------------------------ */

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'quest_transactions';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		dbDelta( "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			type varchar(30) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'completed',
			amount bigint(20) NOT NULL DEFAULT 0,
			coins int(11) NOT NULL DEFAULT 0,
			currency char(3) NOT NULL DEFAULT 'TND',
			description varchar(255) NOT NULL DEFAULT '',
			reference varchar(100) NOT NULL DEFAULT '',
			method varchar(30) NOT NULL DEFAULT '',
			object_type varchar(30) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			counterparty_id bigint(20) unsigned NOT NULL DEFAULT 0,
			is_sample tinyint(1) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_date (user_id, created_at),
			KEY type_status (type, status)
		) {$charset};" );
	}

	/** Kinds of transaction, with who sees them and which way the money goes. */
	public static function types(): array {
		return array(
			'quest_earning' => array( 'label' => __( 'Quest earning', 'quest-core' ), 'group' => 'earned' ),
			'platform_fee'  => array( 'label' => __( 'Quest fee', 'quest-core' ), 'group' => 'fees' ),
			'payout'        => array( 'label' => __( 'Bank payout', 'quest-core' ), 'group' => 'payouts' ),
			'quest_payment' => array( 'label' => __( 'Quest payment', 'quest-core' ), 'group' => 'quests' ),
			'coin_purchase' => array( 'label' => __( 'Coins bought', 'quest-core' ), 'group' => 'coins' ),
			'coins_earned'  => array( 'label' => __( 'Coins earned', 'quest-core' ), 'group' => 'coins' ),
			'boost'         => array( 'label' => __( 'Visibility boost', 'quest-core' ), 'group' => 'boosts' ),
			'paid_feature'  => array( 'label' => __( 'Paid feature', 'quest-core' ), 'group' => 'features' ),
			'refund'        => array( 'label' => __( 'Refund', 'quest-core' ), 'group' => 'refunds' ),
			'coin_adjust'   => array( 'label' => __( 'Coins adjusted by Quest', 'quest-core' ), 'group' => 'coins' ),
		);
	}

	public static function statuses(): array {
		return array(
			'pending'   => __( 'Pending', 'quest-core' ),
			'completed' => __( 'Completed', 'quest-core' ),
			'failed'    => __( 'Failed', 'quest-core' ),
			'refunded'  => __( 'Refunded', 'quest-core' ),
		);
	}

	/** How it was paid, in words. */
	public static function method_label( string $method ): string {
		return array(
			'konnect'       => 'Konnect',
			'bank_transfer' => __( 'Bank transfer', 'quest-core' ),
			'coins'         => __( 'Coins', 'quest-core' ),
			'work'          => __( 'Work', 'quest-core' ),
			'free'          => __( 'Mission', 'quest-core' ),
			'first'         => __( 'First steps', 'quest-core' ),
			'admin'         => __( 'By an admin', 'quest-core' ),
			'refund'        => __( 'Refund', 'quest-core' ),
			'test'          => __( 'Test payment', 'quest-core' ),
		)[ $method ] ?? ucwords( str_replace( '_', ' ', $method ) );
	}

	/**
	 * Write one transaction. Called by the payment, coins and boost modules.
	 *
	 * @param array $args user_id, type, amount (millimes, signed), coins (signed), status,
	 *                    description, reference, method, object_type, object_id, counterparty_id.
	 * @return int The new transaction ID, or 0 on failure.
	 */
	public static function record( array $args ): int {
		global $wpdb;
		$args = wp_parse_args( $args, array(
			'user_id' => 0, 'type' => '', 'status' => 'completed', 'amount' => 0, 'coins' => 0,
			'currency' => self::CURRENCY, 'description' => '', 'reference' => '', 'method' => '',
			'object_type' => '', 'object_id' => 0, 'counterparty_id' => 0, 'is_sample' => 0,
			'created_at' => current_time( 'mysql', true ),
		) );
		if ( ! $args['user_id'] || ! isset( self::types()[ $args['type'] ] ) || ! isset( self::statuses()[ $args['status'] ] ) ) {
			return 0;
		}
		$ok = $wpdb->insert( self::table(), array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'user_id'         => (int) $args['user_id'],
			'type'            => $args['type'],
			'status'          => $args['status'],
			'amount'          => (int) $args['amount'],
			'coins'           => (int) $args['coins'],
			'currency'        => substr( (string) $args['currency'], 0, 3 ),
			'description'     => mb_substr( sanitize_text_field( (string) $args['description'] ), 0, 255 ),
			'reference'       => mb_substr( sanitize_text_field( (string) $args['reference'] ), 0, 100 ),
			'method'          => sanitize_key( (string) $args['method'] ),
			'object_type'     => sanitize_key( (string) $args['object_type'] ),
			'object_id'       => (int) $args['object_id'],
			'counterparty_id' => (int) $args['counterparty_id'],
			'is_sample'       => (int) (bool) $args['is_sample'],
			'created_at'      => $args['created_at'],
		) );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	public static function set_status( int $id, string $status ): bool {
		global $wpdb;
		if ( ! isset( self::statuses()[ $status ] ) ) {
			return false;
		}
		return false !== $wpdb->update( self::table(), array( 'status' => $status ), array( 'id' => $id ) ); // 0 rows changed = already that status // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	/** Filters from the URL: type, status, period. */
	public static function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$type   = sanitize_key( wp_unslash( $_GET['fin_type'] ?? '' ) );
		$status = sanitize_key( wp_unslash( $_GET['fin_status'] ?? '' ) );
		$period = sanitize_key( wp_unslash( $_GET['fin_period'] ?? 'all' ) );
		$page   = max( 1, (int) ( $_GET['fin_pg'] ?? 1 ) );
		// phpcs:enable
		return array(
			'type'   => isset( self::types()[ $type ] ) ? $type : '',
			'status' => isset( self::statuses()[ $status ] ) ? $status : '',
			'period' => isset( self::periods()[ $period ] ) ? $period : 'all',
			'page'   => $page,
		);
	}

	public static function periods(): array {
		return array(
			'week'  => __( 'This week', 'quest-core' ),
			'30d'   => __( 'Last 30 days', 'quest-core' ),
			'year'  => __( 'This year', 'quest-core' ),
			'all'   => __( 'All time', 'quest-core' ),
		);
	}

	/** Start of a period as a UTC datetime string, or '' for all time. */
	private static function since( string $period ): string {
		$tz  = wp_timezone();
		$now = new DateTimeImmutable( 'now', $tz );
		$start = match ( $period ) {
			// The week starts on the day set in Settings → General (Monday by default), at midnight.
			'week'  => $now->setTime( 0, 0 )->modify( '-' . ( ( (int) $now->format( 'w' ) - (int) get_option( 'start_of_week', 1 ) + 7 ) % 7 ) . ' days' ),
			'30d'   => $now->modify( '-30 days' ),
			'year'  => $now->setDate( (int) $now->format( 'Y' ), 1, 1 )->setTime( 0, 0 ),
			default => null,
		};
		return $start ? $start->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) : '';
	}

	/** WHERE clause for a user (0 = everyone) and filters. */
	private static function where( int $user_id, array $f ): string {
		global $wpdb;
		$sql = '1=1';
		if ( $user_id ) {
			$sql .= $wpdb->prepare( ' AND user_id = %d', $user_id );
		}
		if ( ! empty( $f['type'] ) ) {
			$sql .= $wpdb->prepare( ' AND type = %s', $f['type'] );
		}
		if ( ! empty( $f['status'] ) ) {
			$sql .= $wpdb->prepare( ' AND status = %s', $f['status'] );
		}
		if ( '' !== (string) ( $f['search'] ?? '' ) ) { // Admins only: a member's name or email, the details or the reference.
			$like = '%' . $wpdb->esc_like( $f['search'] ) . '%';
			$ids  = implode( ',', array_merge( array( 0 ), Quest_Records::find( $f['search'] ) ) );
			$sql .= $wpdb->prepare( ' AND ( description LIKE %s OR reference LIKE %s', $like, $like ) . " OR user_id IN ($ids) OR ( counterparty_id > 0 AND counterparty_id IN ($ids) ) )";
		}
		$since = self::since( $f['period'] ?? 'all' );
		if ( $since ) {
			$sql .= $wpdb->prepare( ' AND created_at >= %s', $since );
		}
		return $sql;
	}

	/** @return object[] */
	public static function rows( int $user_id, array $f, int $limit = self::PER_PAGE, int $offset = 0 ): array {
		global $wpdb;
		$table = self::table();
		$where = self::where( $user_id, $f );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return Quest_I18n::replay_rows( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", $limit, $offset ) ) ?: array(), 'description' );
	}

	public static function count( int $user_id, array $f ): int {
		global $wpdb;
		$table = self::table();
		$where = self::where( $user_id, $f );
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Totals for the summary cards. Only completed transactions count, except "pending".
	 * Money values are positive numbers in millimes.
	 */
	public static function totals( int $user_id, string $period = 'all' ): array {
		global $wpdb;
		$table = self::table();
		$where = self::where( $user_id, array( 'period' => $period ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT type, status, SUM(amount) AS amount, SUM(coins) AS coins, COUNT(*) AS n FROM {$table} WHERE {$where} GROUP BY type, status" );

		$t = array(
			'earned' => 0, 'fees' => 0, 'payouts' => 0, 'quests' => 0, 'coins_money' => 0,
			'boosts_money' => 0, 'boosts_coins' => 0, 'features' => 0, 'refunds' => 0,
			'coins_in' => 0, 'coins_out' => 0, 'pending' => 0, 'pending_n' => 0, 'count' => 0,
		);
		foreach ( $rows as $r ) {
			$amount = (int) $r->amount;
			$coins  = (int) $r->coins;
			if ( in_array( $r->status, array( 'completed', 'pending' ), true ) ) {
				$t['count'] += (int) $r->n; // failed / refunded rows aren't counted
			}
			if ( 'pending' === $r->status ) {
				$t['pending']   += abs( $amount );
				$t['pending_n'] += (int) $r->n;
				continue;
			}
			if ( 'completed' !== $r->status ) {
				continue;
			}
			switch ( $r->type ) {
				case 'quest_earning': $t['earned'] += $amount; break;
				case 'platform_fee':  $t['fees'] += -$amount; break;
				case 'payout':        $t['payouts'] += -$amount; break;
				case 'quest_payment': $t['quests'] += -$amount; break;
				case 'coin_purchase': $t['coins_money'] += -$amount; break;
				case 'boost':         $t['boosts_money'] += -$amount; $t['boosts_coins'] += -$coins; break;
				case 'paid_feature':  $t['features'] += -$amount; break;
				case 'refund':        $t['refunds'] += $amount; break;
			}
			if ( $coins > 0 ) {
				$t['coins_in'] += $coins;
			} elseif ( $coins < 0 ) {
				$t['coins_out'] += -$coins;
			}
		}
		$t['net_earned']    = $t['earned'] - $t['fees'];
		$t['waiting']       = max( 0, $t['net_earned'] - $t['payouts'] );
		$t['spent_paid']    = $t['coins_money'] + $t['boosts_money'] + $t['features'];
		$t['spent_total']   = $t['quests'] + $t['spent_paid'];
		$t['coins_balance'] = $t['coins_in'] - $t['coins_out'];
		return $t;
	}

	/**
	 * Data for the progress chart on the Finances tab: one bucket per day (week, 30 days)
	 * or month (this year, all time; years when all time spans more than 3 years).
	 * Completed transactions only, in the site's time zone.
	 *
	 * Creators get two series: "earned" (quest earnings after fees) and "paid" (bank payouts).
	 * Companies and Explorers get "spent" (quests, coins, boosts and paid features, less refunds).
	 *
	 * @return array{unit: string, series: string[], buckets: array<int, array{key: string, label: string, long: string, values: array<string,int>}>}
	 */
	public static function chart( int $user_id, string $period = 'all' ): array {
		global $wpdb;
		$table  = self::table();
		$where  = self::where( $user_id, array( 'period' => $period, 'status' => 'completed' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows   = $wpdb->get_results( "SELECT type, amount, created_at FROM {$table} WHERE {$where} ORDER BY created_at ASC" );
		$tz     = wp_timezone();
		$now    = new DateTimeImmutable( 'now', $tz );
		$series = 'creator' === Quest_Accounts::role_of( $user_id ) ? array( 'earned', 'paid' ) : array( 'spent' );

		// Pick the bucket size and the first bucket.
		$first = $rows ? ( new DateTimeImmutable( $rows[0]->created_at, new DateTimeZone( 'UTC' ) ) )->setTimezone( $tz ) : $now;
		switch ( $period ) {
			case 'week':
				$unit  = 'day';
				$start = new DateTimeImmutable( self::since( 'week' ), new DateTimeZone( 'UTC' ) );
				$start = $start->setTimezone( $tz )->setTime( 0, 0 );
				$end   = min( $start->modify( '+6 days' ), $now->setTime( 0, 0 ) ); // no empty future days
				break;
			case '30d':
				$unit  = 'day';
				$start = $now->setTime( 0, 0 )->modify( '-29 days' );
				$end   = $now->setTime( 0, 0 );
				break;
			case 'year':
				$unit  = 'month';
				$start = $now->setDate( (int) $now->format( 'Y' ), 1, 1 )->setTime( 0, 0 );
				$end   = $now->setDate( (int) $now->format( 'Y' ), (int) $now->format( 'n' ), 1 )->setTime( 0, 0 );
				break;
			default:
				$months = ( (int) $now->format( 'Y' ) - (int) $first->format( 'Y' ) ) * 12 + (int) $now->format( 'n' ) - (int) $first->format( 'n' );
				$unit   = $months > 36 ? 'year' : 'month';
				$start  = 'year' === $unit ? $first->setDate( (int) $first->format( 'Y' ), 1, 1 ) : $first->setDate( (int) $first->format( 'Y' ), (int) $first->format( 'n' ), 1 );
				$start  = $start->setTime( 0, 0 );
				// At least 6 months on the axis, so a new account still gets a readable chart.
				$floor  = $now->setDate( (int) $now->format( 'Y' ), (int) $now->format( 'n' ), 1 )->setTime( 0, 0 )->modify( '-5 months' );
				$start  = 'month' === $unit && $start > $floor ? $floor : $start;
				$end    = 'year' === $unit ? $now->setDate( (int) $now->format( 'Y' ), 1, 1 )->setTime( 0, 0 ) : $now->setDate( (int) $now->format( 'Y' ), (int) $now->format( 'n' ), 1 )->setTime( 0, 0 );
		}
		$fmt  = array( 'day' => 'Y-m-d', 'month' => 'Y-m', 'year' => 'Y' );
		$step = array( 'day' => '+1 day', 'month' => '+1 month', 'year' => '+1 year' );

		$buckets = array();
		for ( $d = $start; $d <= $end; $d = $d->modify( $step[ $unit ] ) ) {
			$key             = $d->format( $fmt[ $unit ] );
			$ts              = $d->setTime( 12, 0 )->getTimestamp();
			$buckets[ $key ] = array(
				'key'    => $key,
				'label'  => 'day' === $unit ? ( 'week' === $period ? wp_date( 'D', $ts ) : wp_date( 'j M', $ts ) ) : ( 'month' === $unit ? wp_date( 'M', $ts ) . ( 'all' === $period ? ' ' . wp_date( 'y', $ts ) : '' ) : wp_date( 'Y', $ts ) ),
				'long'   => 'day' === $unit ? wp_date( 'l j F Y', $ts ) : ( 'month' === $unit ? wp_date( 'F Y', $ts ) : wp_date( 'Y', $ts ) ),
				'values' => array_fill_keys( $series, 0 ),
			);
		}

		foreach ( $rows as $r ) {
			$key = ( new DateTimeImmutable( $r->created_at, new DateTimeZone( 'UTC' ) ) )->setTimezone( $tz )->format( $fmt[ $unit ] );
			if ( ! isset( $buckets[ $key ] ) ) {
				continue;
			}
			$amount = (int) $r->amount;
			if ( in_array( 'earned', $series, true ) ) {
				if ( in_array( $r->type, array( 'quest_earning', 'platform_fee' ), true ) ) {
					$buckets[ $key ]['values']['earned'] += $amount; // fees are negative
				} elseif ( 'payout' === $r->type ) {
					$buckets[ $key ]['values']['paid'] += -$amount;
				}
			} elseif ( in_array( $r->type, array( 'quest_payment', 'coin_purchase', 'boost', 'paid_feature', 'refund' ), true ) ) {
				$buckets[ $key ]['values']['spent'] += -$amount; // refunds are positive, so they lower spending
			}
		}
		return array( 'unit' => $unit, 'series' => $series, 'buckets' => array_values( $buckets ) );
	}

	/* ------------------------------------------------------------------ */
	/* Display helpers                                                     */
	/* ------------------------------------------------------------------ */

	public static function money( int $millimes, bool $signed = false ): string {
		$text = number_format_i18n( abs( $millimes ) / self::MINOR, 3 ) . ' ' . self::CURRENCY;
		if ( $signed && 0 !== $millimes ) {
			$text = ( $millimes > 0 ? '+' : '−' ) . $text;
		}
		return is_rtl() ? "\u{2066}" . $text . "\u{2069}" : $text; // Keeps sign, number and TND in the same order in Arabic.
	}

	public static function coins( int $coins, bool $signed = false ): string {
		/* translators: %s: number of coins */
		$text = sprintf( _n( '%s coin', '%s coins', abs( $coins ), 'quest-core' ), number_format_i18n( abs( $coins ) ) );
		return $signed && $coins ? ( is_rtl() ? "\u{200F}" : '' ) . ( $coins > 0 ? '+' : '−' ) . $text : $text;
	}

	public static function date( string $utc ): string {
		return wp_date( get_option( 'date_format' ) . ' · ' . get_option( 'time_format' ), strtotime( $utc . ' UTC' ) );
	}

	/** Link to the private Finances page (/finances/), with filters. */
	public static function url( array $args = array() ): string {
		$query = array();
		foreach ( array_filter( $args ) as $key => $value ) {
			$query[ 'fin_' . $key ] = $value;
		}
		return add_query_arg( $query, home_url( '/finances/' ) );
	}

	/** CSV download of the current filters. */
	public static function export_url( array $f ): string {
		$query = array( 'export' => 'csv' );
		foreach ( array( 'type', 'status', 'period' ) as $key ) {
			if ( ! empty( $f[ $key ] ) ) {
				$query[ 'fin_' . $key ] = $f[ $key ];
			}
		}
		return wp_nonce_url( add_query_arg( $query, home_url( '/finances/' ) ), 'quest_finances_csv' );
	}

	/* ------------------------------------------------------------------ */
	/* Members' page: /finances/                                           */
	/* ------------------------------------------------------------------ */

	public static function rewrite(): void {
		add_rewrite_rule( '^finances/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
	}

	/** /finances/: the member's private Finances page (opened from the side rail); it also serves the CSV download. */
	public static function guard(): void {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return;
		}
		if ( ! is_user_logged_in() || '' === Quest_Accounts::role_of( get_current_user_id() ) ) {
			wp_safe_redirect( Quest_Accounts::url( 'login' ) );
			exit;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['export'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'quest_finances_csv' ) ) {
			self::export_csv( get_current_user_id(), self::filters() );
		}
		nocache_headers();
		status_header( 200 );
		add_filter( 'document_title_parts', function ( array $parts ): array {
			$parts['title'] = __( 'Finances', 'quest-core' );
			return $parts;
		} );
		include QUEST_CORE_DIR . 'templates/finances-page.php';
		exit;
	}

	/** One member's transactions, or everyone's with who they belong to ($user_id 0, admins only). */
	private static function export_csv( int $user_id, array $f ): void {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="quest-finances-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // So Excel reads accents and Arabic correctly.
		$all = ! $user_id;
		$who = fn( int $id ): array => array( $id ?: '', $id && get_userdata( $id ) ? self::csv_safe( get_userdata( $id )->display_name ) : '' );
		fputcsv( $out, array_merge( array( 'ID', __( 'Date', 'quest-core' ), __( 'Type', 'quest-core' ), __( 'Description', 'quest-core' ), __( 'Status', 'quest-core' ), __( 'Amount (TND)', 'quest-core' ), __( 'Coins', 'quest-core' ), __( 'Method', 'quest-core' ), __( 'Reference', 'quest-core' ) ), $all ? array( __( 'Member ID', 'quest-core' ), __( 'Member', 'quest-core' ), __( 'Other party ID', 'quest-core' ), __( 'Other party', 'quest-core' ), __( 'Test', 'quest-core' ) ) : array() ) );
		for ( $offset = 0; ( $batch = self::rows( $user_id, $f, 1000, $offset ) ); $offset += 1000 ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
			foreach ( $batch as $r ) {
				fputcsv( $out, array_merge( array(
					$r->id,
					self::date( $r->created_at ),
					self::types()[ $r->type ]['label'] ?? $r->type,
					self::csv_safe( $r->description ),
					self::statuses()[ $r->status ] ?? $r->status,
					number_format( (int) $r->amount / self::MINOR, 3, '.', '' ),
					(int) $r->coins,
					self::method_label( $r->method ),
					self::csv_safe( $r->reference ),
				), $all ? array_merge( $who( (int) $r->user_id ), $who( (int) $r->counterparty_id ), array( $r->is_sample ? __( 'Yes', 'quest-core' ) : '' ) ) : array() ) );
			}
		}
		fclose( $out );
		exit;
	}

	/** Stops spreadsheet apps from running text that starts like a formula. */
	private static function csv_safe( string $value ): string {
		return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
	}

	/* ------------------------------------------------------------------ */
	/* Admin: platform totals                                             */
	/* ------------------------------------------------------------------ */

	public static function admin_menu(): void {
		add_menu_page( __( 'Quest Finances', 'quest-core' ), __( 'Quest Finances', 'quest-core' ), 'manage_options', 'quest-finances', array( __CLASS__, 'admin_page' ), 'dashicons-chart-line', 58 );
	}

	/** Platform revenue: what Quest itself earns, per type. */
	public static function platform_totals( string $period ): array {
		$t = self::totals( 0, $period );
		return array(
			'fees'      => $t['fees'],
			'boosts'    => $t['boosts_money'],
			'coins'     => $t['coins_money'],
			'features'  => $t['features'],
			'revenue'   => $t['fees'] + $t['boosts_money'] + $t['coins_money'] + $t['features'] - $t['refunds'],
			'paid_in'   => $t['quests'],
			'paid_out'  => $t['payouts'],
			'to_pay'    => max( 0, $t['net_earned'] - $t['payouts'] ),
			'pending'   => $t['pending'],
			'count'     => $t['count'],
		);
	}

	public static function admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$f      = self::admin_filters();
		$totals = self::platform_totals( $f['period'] );
		$count  = self::count( 0, $f );
		$pages  = max( 1, (int) ceil( $count / 100 ) );
		$f['page'] = min( $f['page'], $pages );
		$rows   = self::rows( 0, $f, 100, ( $f['page'] - 1 ) * 100 );
		include QUEST_CORE_DIR . 'templates/admin-finances.php';
	}

	/** The member filters plus a search over everyone's transactions. */
	private static function admin_filters(): array {
		return self::filters() + array( 'search' => trim( sanitize_text_field( wp_unslash( $_GET['fin_q'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
	}

	/** Every transaction that matches the filters, as a spreadsheet. */
	public static function admin_csv(): void {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'quest_finances_csv_all' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'quest-core' ) );
		}
		self::export_csv( 0, self::admin_filters() );
	}

	/** Adds or removes example transactions so the pages can be tried before payments exist. */
	public static function admin_sample(): void {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'quest_finances_sample' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'quest-core' ) );
		}
		global $wpdb;
		$user_id = (int) ( $_POST['user_id'] ?? 0 );
		if ( ! empty( $_POST['remove'] ) ) {
			$wpdb->delete( self::table(), array( 'is_sample' => 1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} elseif ( $user_id && '' !== Quest_Accounts::role_of( $user_id ) ) {
			$wpdb->delete( self::table(), array( 'is_sample' => 1, 'user_id' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- replace, don't double
			self::add_samples( $user_id, Quest_Accounts::role_of( $user_id ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=quest-finances&sample=1' ) );
		exit;
	}

	private static function add_samples( int $user_id, string $role ): void {
		$day = fn( int $ago ) => gmdate( 'Y-m-d H:i:s', time() - $ago * DAY_IN_SECONDS - wp_rand( 0, 36000 ) );
		$s   = array( 'user_id' => $user_id, 'is_sample' => 1, 'method' => 'konnect' );
		$list = array();
		if ( 'creator' === $role ) {
			$list[] = array( 'type' => 'quest_earning', 'amount' => 800000, 'description' => 'Co-op quest: Ramadan promo video', 'reference' => 'KON-SAMPLE-1042', 'created_at' => $day( 40 ) );
			$list[] = array( 'type' => 'platform_fee', 'amount' => -80000, 'description' => 'Quest fee 10%: Ramadan promo video', 'created_at' => $day( 40 ) );
			$list[] = array( 'type' => 'payout', 'amount' => -720000, 'method' => 'bank_transfer', 'description' => 'Bank transfer to your account', 'reference' => 'VIR-SAMPLE-0007', 'created_at' => $day( 33 ) );
			$list[] = array( 'type' => 'quest_earning', 'amount' => 450000, 'description' => 'Co-op quest: Café logo refresh', 'reference' => 'KON-SAMPLE-1101', 'created_at' => $day( 6 ) );
			$list[] = array( 'type' => 'platform_fee', 'amount' => -45000, 'description' => 'Quest fee 10%: Café logo refresh', 'created_at' => $day( 6 ) );
			$list[] = array( 'type' => 'quest_earning', 'status' => 'pending', 'amount' => 1200000, 'description' => 'Co-op quest: App onboarding screens (waiting for approval)', 'created_at' => $day( 1 ) );
			$list[] = array( 'type' => 'coins_earned', 'coins' => 60, 'method' => '', 'description' => 'Coins from Co-op quest: Café logo refresh', 'created_at' => $day( 6 ) );
		} elseif ( 'company' === $role ) {
			$list[] = array( 'type' => 'quest_payment', 'amount' => -800000, 'description' => 'Co-op quest: Ramadan promo video', 'reference' => 'KON-SAMPLE-1042', 'created_at' => $day( 41 ) );
			$list[] = array( 'type' => 'quest_payment', 'amount' => -1200000, 'status' => 'pending', 'description' => 'Co-op quest: App onboarding screens', 'reference' => 'KON-SAMPLE-1180', 'created_at' => $day( 2 ) );
			$list[] = array( 'type' => 'paid_feature', 'amount' => -25000, 'description' => 'Featured open quest (7 days)', 'reference' => 'KON-SAMPLE-1111', 'created_at' => $day( 9 ) );
		}
		$list[] = array( 'type' => 'coin_purchase', 'amount' => -20000, 'coins' => 200, 'description' => '200 coins pack', 'reference' => 'KON-SAMPLE-1150', 'created_at' => $day( 12 ) );
		$list[] = array( 'type' => 'boost', 'coins' => -120, 'method' => 'coins', 'description' => 'Profile boost (3 days)', 'created_at' => $day( 11 ) );
		$list[] = array( 'type' => 'boost', 'amount' => -15000, 'description' => 'Post boost (24 hours)', 'reference' => 'KON-SAMPLE-1162', 'created_at' => $day( 4 ) );
		$list[] = array( 'type' => 'coin_purchase', 'amount' => -10000, 'coins' => 100, 'status' => 'failed', 'description' => '100 coins pack (card declined)', 'reference' => 'KON-SAMPLE-1170', 'created_at' => $day( 3 ) );
		foreach ( $list as $row ) {
			self::record( array_merge( $s, $row ) );
		}
	}
}
