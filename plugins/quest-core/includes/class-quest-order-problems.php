<?php
/**
 * "Report a problem" on a Showcase order, and what the Quest team decides.
 *
 * Buyer and creator can report while the work is on or delivered. After the order is complete only
 * the buyer can, within WINDOW working days of the delivery, because a delivery nobody answers is
 * accepted automatically. Both sides and the Quest team see the report, so the other side can
 * answer it in the order's messages.
 *
 * Meanwhile the order's state is 'disputed': nothing can be delivered, accepted or cancelled, and
 * it isn't accepted automatically. Whoever reported it can close it when it is solved. If not,
 * staff decide in wp-admin › Quest Disputes › Order problems:
 *   work    the creator goes on (or delivers again), with more days
 *   paid    the order is complete and the creator is paid
 *   refund  the order is cancelled and the buyer gets everything back
 *
 * Order meta:
 *   _o_problem        the open one: { by, topic, reason, at, from }, from = the state before
 *   _o_problems       closed ones, oldest first: the same + { outcome, note, decided_by, decided_at }
 *   _o_problem_final  1 once staff decided 'paid': the order can't be reported again
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Order_Problems {

	const STATE      = 'disputed';
	const WINDOW     = 10; // working days after the delivery
	const MIN_REASON = 20;
	const MAX_REASON = 1500;
	const MAX_NOTE   = 500;
	const DAYS       = array( 1, 3, 7, 14 ); // more days staff can give the creator
	const PER_PAGE   = 50;

	/** Public holidays in Tunisia with a fixed date (month-day). The religious ones move each year: staff add them with the 'quest_holidays' filter. */
	const HOLIDAYS = array( '01-01', '03-20', '04-09', '05-01', '07-25', '08-13', '10-15', '12-17' );

	public static function init(): void {
		add_action( 'admin_post_quest_order_problem', array( __CLASS__, 'admin_decide' ) );
		add_filter( 'quest_desk_queues', array( __CLASS__, 'desk_queue' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Working days                                                        */
	/* ------------------------------------------------------------------ */

	/** The last second of the Nth working day after a moment, in the site's time zone. The day itself doesn't count. */
	public static function after_working_days( int $from, int $days ): int {
		$day = ( new DateTimeImmutable( '@' . $from ) )->setTimezone( wp_timezone() )->setTime( 23, 59, 59 );
		while ( $days > 0 ) {
			$day = $day->modify( '+1 day' );
			/** Days off: 'm-d' every year, or 'Y-m-d' for one year. */
			$off = (array) apply_filters( 'quest_holidays', self::HOLIDAYS );
			if ( (int) $day->format( 'N' ) < 6 && ! array_intersect( array( $day->format( 'm-d' ), $day->format( 'Y-m-d' ) ), $off ) ) {
				--$days;
			}
		}
		return $day->getTimestamp();
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	/** What can be wrong, for the side that reports. @return array<string, string> */
	public static function topics( string $side = '' ): array {
		$buyer  = array(
			'match'   => __( 'The delivery doesn’t match the order', 'quest-core' ),
			'missing' => __( 'Nothing was delivered, or something is missing', 'quest-core' ),
		);
		$seller = array(
			'scope' => __( 'The buyer asks for more than the package includes', 'quest-core' ),
		);
		$both   = array(
			'silent' => __( 'The other person stopped answering', 'quest-core' ),
			'other'  => __( 'Something else', 'quest-core' ),
		);
		return ( 'seller' === $side ? array() : $buyer ) + ( 'buyer' === $side ? array() : $seller ) + $both;
	}

	/** The open problem, or null. */
	public static function current( int $id ): ?array {
		$p = get_post_meta( $id, '_o_problem', true );
		return self::STATE === Quest_Orders::state( $id ) && is_array( $p ) ? $p : null;
	}

	/** @return array[] closed problems, oldest first */
	public static function closed( int $id ): array {
		$all = get_post_meta( $id, '_o_problems', true );
		return is_array( $all ) ? $all : array();
	}

	/** Until when the buyer can report a completed order (unix time), or 0. */
	public static function deadline( int $id ): int {
		$at = strtotime( (string) get_post_meta( $id, '_o_delivered_at', true ) . ' UTC' );
		return $at ? self::after_working_days( $at, self::WINDOW ) : 0;
	}

	public static function can_report( int $id, int $uid ): bool {
		if ( ! Quest_Orders::is_party( $id, $uid ) || ! get_post_meta( $id, '_o_paid', true ) ) {
			return false;
		}
		return match ( Quest_Orders::state( $id ) ) {
			'active', 'delivered' => true,
			'completed'           => Quest_Orders::buyer( $id ) === $uid && ! get_post_meta( $id, '_o_problem_final', true ) && time() <= self::deadline( $id ),
			default               => false,
		};
	}

	/** @return int[] orders with an open problem, longest wait first */
	public static function open_ids( int $limit = 200 ): array {
		$ids = get_posts( array( 'post_type' => Quest_Orders::POST_TYPE, 'post_status' => 'private', 'posts_per_page' => $limit, 'fields' => 'ids', 'meta_key' => '_o_state', 'meta_value' => self::STATE ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		usort( $ids, fn( $a, $b ) => strcmp( (string) ( self::current( $a )['at'] ?? '' ), (string) ( self::current( $b )['at'] ?? '' ) ) );
		return $ids;
	}

	/* ------------------------------------------------------------------ */
	/* The members                                                         */
	/* ------------------------------------------------------------------ */

	/** @return string|WP_Error what to tell the member */
	public static function report( int $id, int $uid, string $topic, string $reason ) {
		if ( ! self::can_report( $id, $uid ) ) {
			return new WP_Error( 'quest_order', __( 'You can’t report a problem on this order now.', 'quest-core' ) );
		}
		$side = Quest_Orders::buyer( $id ) === $uid ? 'buyer' : 'seller';
		if ( ! isset( self::topics( $side )[ $topic ] ) ) {
			return new WP_Error( 'quest_order', __( 'Choose what is wrong.', 'quest-core' ) );
		}
		$reason = mb_substr( trim( $reason ), 0, self::MAX_REASON );
		if ( mb_strlen( $reason ) < self::MIN_REASON ) {
			/* translators: %d: number of characters */
			return new WP_Error( 'quest_order', sprintf( __( 'Explain the problem in at least %d characters, so the other side can answer and the Quest team can decide.', 'quest-core' ), self::MIN_REASON ) );
		}
		update_post_meta( $id, '_o_problem', wp_slash( array(
			'by'     => $uid,
			'topic'  => $topic,
			'reason' => $reason,
			'at'     => current_time( 'mysql', true ),
			'from'   => Quest_Orders::state( $id ),
		) ) );
		Quest_Orders::set_state( $id, self::STATE );
		Quest_Orders::add_log( $id, $uid, 'problem', $reason );
		Quest_Notify::send( 'buyer' === $side ? Quest_Orders::seller( $id ) : Quest_Orders::buyer( $id ), 'order_problem', $id, $uid );
		return __( 'Problem reported. The order is on hold: try to solve it in the messages. The Quest team looks at it too and decides if you can’t agree.', 'quest-core' );
	}

	/** Whoever reported it says it is solved: the order goes on where it was. @return string|WP_Error */
	public static function withdraw( int $id, int $uid ) {
		$p = self::current( $id );
		if ( ! $p || (int) $p['by'] !== $uid ) {
			return new WP_Error( 'quest_order', __( 'Only the person who reported the problem can close it.', 'quest-core' ) );
		}
		$from = (string) $p['from'];
		if ( 'active' === $from ) { // The creator gets back the time the order was on hold.
			$held = max( 0, time() - (int) strtotime( $p['at'] . ' UTC' ) );
			update_post_meta( $id, '_o_due', gmdate( 'Y-m-d H:i:s', (int) strtotime( (string) get_post_meta( $id, '_o_due', true ) . ' UTC' ) + $held ) );
		} elseif ( 'delivered' === $from ) { // The buyer gets the full time to answer again.
			update_post_meta( $id, '_o_clock', current_time( 'mysql', true ) );
		}
		Quest_Orders::set_state( $id, $from );
		self::archive( $id, $p, 'solved', '', $uid );
		Quest_Orders::add_log( $id, $uid, 'system', __( 'Problem solved and closed. The order goes on.', 'quest-core' ) );
		Quest_Notify::send( Quest_Orders::buyer( $id ) === $uid ? Quest_Orders::seller( $id ) : Quest_Orders::buyer( $id ), 'order_solved', $id, $uid );
		return __( 'Closed. The order goes on where it was.', 'quest-core' );
	}

	private static function archive( int $id, array $p, string $outcome, string $note, int $by ): void {
		$all   = self::closed( $id );
		$all[] = $p + array( 'outcome' => $outcome, 'note' => $note, 'decided_by' => $by, 'decided_at' => current_time( 'mysql', true ) );
		update_post_meta( $id, '_o_problems', wp_slash( $all ) );
		delete_post_meta( $id, '_o_problem' );
	}

	/* ------------------------------------------------------------------ */
	/* The Quest team                                                      */
	/* ------------------------------------------------------------------ */

	/** How a problem ended, in words. */
	public static function outcomes(): array {
		return array(
			'solved' => __( 'Solved by the members', 'quest-core' ),
			'work'   => __( 'Back to work', 'quest-core' ),
			'paid'   => __( 'Completed, creator paid', 'quest-core' ),
			'refund' => __( 'Cancelled, buyer refunded', 'quest-core' ),
		);
	}

	/**
	 * Staff decision on an open problem.
	 *
	 * @param string $outcome work, paid or refund
	 * @param int    $days    more days for the creator (work)
	 * @return true|WP_Error
	 */
	public static function decide( int $id, string $outcome, string $note, int $days, int $by ) {
		$note = mb_substr( trim( $note ), 0, self::MAX_NOTE );
		if ( ! in_array( $outcome, array( 'work', 'paid', 'refund' ), true ) ) {
			return new WP_Error( 'quest_order', __( 'Pick an outcome.', 'quest-core' ) );
		}
		if ( '' === $note ) {
			return new WP_Error( 'quest_order', __( 'Write a reason first: both members see it.', 'quest-core' ) );
		}
		return Quest_Orders::locked( $id, function () use ( $id, $outcome, $note, $days, $by ) {
			$p = self::current( $id );
			if ( ! $p ) {
				return new WP_Error( 'quest_order', __( 'This problem is already closed.', 'quest-core' ) );
			}
			$was_done = 'completed' === $p['from'];
			if ( 'work' === $outcome && ! self::can_work( $id ) ) {
				return new WP_Error( 'quest_order', __( 'The creator is closing their account, so the work can’t go on. Pay them or refund the buyer.', 'quest-core' ) );
			}
			self::archive( $id, $p, $outcome, $note, $by );
			$line = array_map( 'trim', explode( "\n", $note ) );
			$line = implode( ' ', array_filter( $line ) ); // The history keeps one line per event.
			switch ( $outcome ) {
				case 'work':
					if ( $was_done ) {
						Quest_Orders::undo_complete( $id );
					}
					$days = in_array( $days, self::DAYS, true ) ? $days : 3;
					$due  = max( (int) strtotime( (string) get_post_meta( $id, '_o_due', true ) . ' UTC' ), time() + $days * DAY_IN_SECONDS );
					update_post_meta( $id, '_o_due', gmdate( 'Y-m-d H:i:s', $due ) );
					Quest_Orders::set_state( $id, 'active' );
					/* translators: %s: reason */
					Quest_Orders::add_log( $id, $by, 'system', sprintf( __( 'Problem decided by the Quest team: the work goes on. Reason: %s', 'quest-core' ), $line ) );
					break;
				case 'paid':
					/* translators: %s: reason */
					$text = sprintf( __( 'Problem decided by the Quest team: the order is complete and the creator is paid. Reason: %s', 'quest-core' ), $line );
					if ( $was_done ) { // Already paid the first time.
						Quest_Orders::set_state( $id, 'completed' );
						Quest_Orders::add_log( $id, $by, 'system', $text );
					} else {
						Quest_Orders::complete( $id, $by, $text, false );
					}
					update_post_meta( $id, '_o_problem_final', 1 );
					break;
				case 'refund':
					if ( $was_done ) {
						Quest_Orders::undo_complete( $id );
					}
					Quest_Orders::refund( $id );
					Quest_Orders::set_state( $id, 'cancelled' );
					/* translators: %s: reason */
					Quest_Orders::add_log( $id, $by, 'system', sprintf( __( 'Problem decided by the Quest team: the order is cancelled and the buyer refunded. Reason: %s', 'quest-core' ), $line ) );
					break;
			}
			Quest_Notify::send_many( array( Quest_Orders::buyer( $id ), Quest_Orders::seller( $id ) ), 'order_decided_' . $outcome, $id, 0, array( 'note' => mb_substr( $note, 0, 300 ) ) );
			return true;
		} );
	}

	/** The work can go on only while the creator still has their account. */
	public static function can_work( int $id ): bool {
		$seller = Quest_Orders::seller( $id );
		return '' !== Quest_Accounts::role_of( $seller ) && ! Quest_Closing::is_closing( $seller );
	}

	public static function admin_url( array $args = array() ): string {
		return add_query_arg( array( 'page' => 'quest-disputes', 'what' => 'orders' ) + $args, admin_url( 'admin.php' ) );
	}

	/** Orders on the page: open ones, or those that had a problem, the last touched first. @return array{ids:int[], total:int} */
	public static function listed( string $view, int $page ): array {
		if ( 'closed' !== $view ) {
			$ids = self::open_ids();
			return array( 'ids' => array_slice( $ids, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE ), 'total' => count( $ids ) );
		}
		$q = new WP_Query( array( 'post_type' => Quest_Orders::POST_TYPE, 'post_status' => 'private', 'posts_per_page' => self::PER_PAGE, 'paged' => $page, 'fields' => 'ids', 'orderby' => 'modified', 'meta_key' => '_o_problems', 'meta_compare' => 'EXISTS' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		return array( 'ids' => array_map( 'intval', $q->posts ), 'total' => (int) $q->found_posts );
	}

	public static function admin_decide(): void {
		$id = absint( $_POST['order'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'quest_order_problem_' . $id ) || Quest_Orders::POST_TYPE !== get_post_type( $id ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'quest-core' ) );
		}
		$res = self::decide( $id, sanitize_key( wp_unslash( $_POST['outcome'] ?? '' ) ), sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ), absint( $_POST['days'] ?? 0 ), get_current_user_id() );
		set_transient( 'quest_dispute_notice_' . get_current_user_id(), is_wp_error( $res ) ? array( 'error', $res->get_error_message() ) : array( 'success', __( 'Decided. Both members were told.', 'quest-core' ) ), 120 );
		wp_safe_redirect( self::admin_url() );
		exit;
	}

	public static function desk_queue( array $queues ): array {
		$items = array();
		foreach ( self::open_ids( 100 ) as $id ) {
			$p       = self::current( $id );
			$items[] = array(
				/* translators: 1: member, 2: service */
				'text' => sprintf( __( '%1$s reported a problem on %2$s', 'quest-core' ), Quest_Quests::name( (int) ( $p['by'] ?? 0 ) ), '“' . get_post_field( 'post_title', $id ) . '”' ),
				'at'   => (int) strtotime( ( $p['at'] ?? get_post_field( 'post_modified_gmt', $id ) ) . ' UTC' ),
				'url'  => self::admin_url() . '#order-' . $id,
			);
		}
		$queues['orders'] = array(
			'label' => __( 'Problems on orders', 'quest-core' ),
			'help'  => __( 'The order is on hold until the members solve it or you decide.', 'quest-core' ),
			'url'   => self::admin_url(),
			'items' => $items,
		);
		return $queues;
	}
}
