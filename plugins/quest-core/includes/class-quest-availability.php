<?php
/**
 * Availability calendar.
 *
 * - Weekly schedule: the weekdays a creator usually works (user meta quest_avail_days, 0 = Sunday).
 * - Exceptions: date ranges marked available or unavailable (table {prefix}quest_availability).
 * - Booked days from accepted Co-op quests come in through the `quest_booked_ranges` filter (step 5).
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Availability {

	const LOOKAHEAD_DAYS = 120;
	const MAX_RANGE_DAYS = 366;

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'quest_availability';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		dbDelta( "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			start_date date NOT NULL,
			end_date date NOT NULL,
			status varchar(20) NOT NULL,
			note varchar(190) NOT NULL DEFAULT '',
			note_public tinyint(1) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_dates (user_id, start_date, end_date)
		) {$charset};" );
	}

	/** @return int[] weekdays, 0 = Sunday. Defaults to Monday-Friday until the creator sets it. */
	public static function weekly( int $user_id ): array {
		if ( ! get_user_meta( $user_id, 'quest_avail_set', true ) ) {
			return array( 1, 2, 3, 4, 5 );
		}
		return array_map( 'intval', (array) get_user_meta( $user_id, 'quest_avail_days', true ) );
	}

	/** @return object[] upcoming and current exceptions, soonest first. */
	public static function exceptions( int $user_id ): array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT id, start_date, end_date, status, note, note_public FROM {$table} WHERE user_id = %d AND end_date >= %s ORDER BY created_at ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$user_id,
			self::today()
		) );
	}

	public static function add( int $user_id, string $from, string $to, string $status, string $note ) {
		global $wpdb;
		$start = self::parse_date( $from );
		$end   = self::parse_date( $to );
		if ( ! $start || ! $end ) {
			return new WP_Error( 'quest_dates', __( 'Pick valid dates.', 'quest-core' ) );
		}
		if ( $end < $start ) {
			return new WP_Error( 'quest_dates', __( 'The end date must be after the start date.', 'quest-core' ) );
		}
		if ( $start->format( 'Y-m-d' ) < self::today() ) {
			return new WP_Error( 'quest_dates', __( 'Past days can\'t be changed.', 'quest-core' ) );
		}
		if ( $start->diff( $end )->days > self::MAX_RANGE_DAYS ) {
			return new WP_Error( 'quest_dates', __( 'Pick a range of one year or less.', 'quest-core' ) );
		}
		if ( ! in_array( $status, array( 'available', 'unavailable' ), true ) ) {
			return new WP_Error( 'quest_dates', __( 'Choose available or unavailable.', 'quest-core' ) );
		}
		$wpdb->insert( self::table(), array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'user_id'    => $user_id,
			'start_date' => $start->format( 'Y-m-d' ),
			'end_date'   => $end->format( 'Y-m-d' ),
			'status'     => $status,
			'note'       => mb_substr( $note, 0, 190 ),
			'created_at' => current_time( 'mysql', true ),
		) );
		return true;
	}

	/**
	 * Set days straight from the calendar: from $from to $to (inclusive).
	 * $status is 'available', 'unavailable' or 'reset' (back to the usual work days).
	 * Older changes that overlap are trimmed so the newest one is the only one that counts.
	 */
	public static function set_days( int $user_id, string $from, string $to, string $status, string $note = '', bool $public = false ) {
		global $wpdb;
		$start = self::parse_date( $from );
		$end   = self::parse_date( $to ?: $from );
		if ( ! $start || ! $end ) {
			return new WP_Error( 'quest_dates', __( 'Pick valid dates.', 'quest-core' ) );
		}
		if ( $end < $start ) {
			return new WP_Error( 'quest_dates', __( 'The end date must be after the start date.', 'quest-core' ) );
		}
		if ( $start->format( 'Y-m-d' ) < self::today() ) {
			return new WP_Error( 'quest_dates', __( 'Past days can\'t be changed.', 'quest-core' ) );
		}
		if ( $start->diff( $end )->days > self::MAX_RANGE_DAYS ) {
			return new WP_Error( 'quest_dates', __( 'Pick a range of one year or less.', 'quest-core' ) );
		}
		if ( ! in_array( $status, array( 'available', 'unavailable', 'reset' ), true ) ) {
			return new WP_Error( 'quest_dates', __( 'Choose how you are on those days.', 'quest-core' ) );
		}
		$s = $start->format( 'Y-m-d' );
		$e = $end->format( 'Y-m-d' );

		// Trim older rows that overlap the chosen days, keeping their parts outside.
		$table = self::table();
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok    = true;
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d AND start_date <= %s AND end_date >= %s FOR UPDATE", $user_id, $e, $s ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( null === $rows || '' !== $wpdb->last_error ) {
			$ok   = false; // the lookup failed: save nothing rather than leave overlaps
			$rows = array();
		}
		foreach ( $rows as $row ) {
			$ok = $ok && false !== $wpdb->delete( $table, array( 'id' => $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$keep = array( 'user_id' => $user_id, 'status' => $row->status, 'note' => $row->note, 'note_public' => $row->note_public, 'created_at' => $row->created_at );
			if ( $row->start_date < $s ) {
				$ok = $ok && false !== $wpdb->insert( $table, $keep + array( 'start_date' => $row->start_date, 'end_date' => $start->modify( '-1 day' )->format( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			if ( $row->end_date > $e ) {
				$ok = $ok && false !== $wpdb->insert( $table, $keep + array( 'start_date' => $end->modify( '+1 day' )->format( 'Y-m-d' ), 'end_date' => $row->end_date ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}

		$note = mb_substr( trim( $note ), 0, 190 );
		if ( $ok && ! ( 'reset' === $status && '' === $note ) ) { // 'reset' with no note: back to the usual schedule, nothing to store.
			$ok = false !== $wpdb->insert( $table, array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				'user_id'     => $user_id,
				'start_date'  => $s,
				'end_date'    => $e,
				'status'      => $status, // 'reset' keeps only the note; days() then uses the weekly schedule.
				'note'        => $note,
				'note_public' => $public && '' !== $note ? 1 : 0,
				'created_at'  => current_time( 'mysql', true ),
			) );
		}
		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return new WP_Error( 'quest_dates', __( 'Your days could not be saved. Please try again.', 'quest-core' ) );
		}
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return true;
	}

	/**
	 * Notes per day. Visitors only get notes marked public.
	 *
	 * @return array<string, array{note: string, public: bool}>
	 */
	public static function notes( int $user_id, bool $include_private ): array {
		$out = array();
		foreach ( self::exceptions( $user_id ) as $ex ) {
			if ( '' === $ex->note || ( ! $ex->note_public && ! $include_private ) ) {
				continue;
			}
			$d   = new DateTimeImmutable( $ex->start_date, wp_timezone() );
			$end = $ex->end_date;
			for ( $i = 0; $i <= self::MAX_RANGE_DAYS && $d->format( 'Y-m-d' ) <= $end; $i++ ) {
				$out[ $d->format( 'Y-m-d' ) ] = array( 'note' => $ex->note, 'public' => (bool) $ex->note_public );
				$d = $d->modify( '+1 day' );
			}
		}
		return $out;
	}

	public static function delete( int $user_id, int $id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => $id, 'user_id' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	private static function parse_date( string $value ): ?DateTimeImmutable {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
		return ( $date && $date->format( 'Y-m-d' ) === $value ) ? $date : null;
	}

	private static function today(): string {
		return wp_date( 'Y-m-d' );
	}

	/**
	 * Status of each day from $from for $days days: 'available', 'off' (not a work day),
	 * 'unavailable' (blocked by the creator) or 'booked' (on a quest).
	 *
	 * @return array<string, string> date => status
	 */
	public static function days( int $user_id, string $from, int $days ): array {
		$weekly     = self::weekly( $user_id );
		$exceptions = self::exceptions( $user_id );
		/** Booked ranges from accepted quests: array of ['start' => Y-m-d, 'end' => Y-m-d]. */
		$booked = (array) apply_filters( 'quest_booked_ranges', array(), $user_id );

		$out  = array();
		$date = new DateTimeImmutable( $from, wp_timezone() );
		for ( $i = 0; $i < $days; $i++ ) {
			$d      = $date->format( 'Y-m-d' );
			$status = in_array( (int) $date->format( 'w' ), $weekly, true ) ? 'available' : 'off';
			foreach ( $exceptions as $ex ) { // Later rows win, so the newest change counts.
				if ( 'reset' !== $ex->status && $d >= $ex->start_date && $d <= $ex->end_date ) {
					$status = $ex->status;
				}
			}
			foreach ( $booked as $range ) {
				if ( $d >= ( $range['start'] ?? '' ) && $d <= ( $range['end'] ?? '' ) ) {
					$status = 'booked';
				}
			}
			$out[ $d ] = $status;
			$date      = $date->modify( '+1 day' );
		}
		return $out;
	}

	/**
	 * The badge for the profile header.
	 *
	 * @return array{key: string, label: string}
	 */
	public static function badge( int $user_id ): array {
		$days = self::days( $user_id, self::today(), self::LOOKAHEAD_DAYS );
		$i      = 0;
		$booked = false;
		foreach ( $days as $date => $status ) {
			$booked = $booked || 'booked' === $status;
			if ( 'available' === $status ) {
				if ( 0 === $i ) {
					return array( 'key' => 'now', 'label' => __( 'Available', 'quest-core' ) );
				}
				/* translators: %s: a date such as "5 Jan" */
				return array( 'key' => 'soon', 'label' => sprintf( __( 'Available from %s', 'quest-core' ), wp_date( 'j M', ( new DateTimeImmutable( $date . ' 12:00', wp_timezone() ) )->getTimestamp() ) ) );
			}
			$i++;
		}
		if ( $booked ) {
			return array( 'key' => 'booked', 'label' => __( 'Fully booked', 'quest-core' ) );
		}
		return array( 'key' => 'off', 'label' => __( 'Not taking work', 'quest-core' ) );
	}
}
