<?php
/**
 * Sheet changes that need the team's OK.
 *
 * Once a creator has accepted a role (from a pitch, a snipe or an invite), the company can still
 * change anything on the quest sheet, but the edit is held as a proposal (post meta _q_change)
 * until every creator who accepted confirms it. One decline drops it. Nothing changes before that.
 */

defined( 'ABSPATH' ) || exit;

class Quest_Changes {

	const META = '_q_change';

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'handle_form' ), 6 );
	}

	/** Creators who accepted a role, while the sheet can still be edited. @return int[] */
	public static function confirmers( int $id ): array {
		if ( ! in_array( Quest_Quests::state( $id ), array( 'draft', 'recruiting' ), true ) ) {
			return array();
		}
		$ids = array();
		foreach ( Quest_Quests::roles( $id ) as $role ) {
			if ( 'accepted' === $role['status'] && $role['creator'] ) {
				$ids[] = (int) $role['creator'];
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/** The change waiting for the team, or null. */
	public static function pending( int $id ): ?array {
		$c = get_post_meta( $id, self::META, true );
		return ( is_array( $c ) && ! empty( $c['data'] ) ) ? $c : null;
	}

	/** Creators still to confirm. @return int[] */
	public static function waiting_on( int $id ): array {
		$c = self::pending( $id );
		return $c ? array_values( array_diff( self::confirmers( $id ), array_map( 'intval', (array) $c['ok'] ) ) ) : array();
	}

	/** 1 when this creator has a change to answer on this quest. */
	public static function waiting( int $id, int $user_id ): int {
		return in_array( $user_id, self::waiting_on( $id ), true ) ? 1 : 0;
	}

	/** What the edit changes, in plain lines. @return string[] */
	public static function diff( int $id, array $data ): array {
		$lines = array();
		$post  = get_post( $id );
		$name  = function ( int $term ): string {
			$t = $term ? get_term( $term, Quest_Specialties::TAXONOMY ) : null;
			return $t instanceof WP_Term ? $t->name : __( 'Any', 'quest-core' );
		};
		$day = fn( string $ymd ) => $ymd ? wp_date( 'j M Y', ( new DateTimeImmutable( $ymd . ' 12:00', wp_timezone() ) )->getTimestamp() ) : '—';
		/* translators: 1: field, 2: old value, 3: new value */
		$from_to = fn( string $what, string $a, string $b ) => sprintf( __( '%1$s: %2$s → %3$s', 'quest-core' ), $what, $a, $b );

		if ( $data['title'] !== $post->post_title ) {
			$lines[] = $from_to( __( 'Title', 'quest-core' ), $post->post_title, $data['title'] );
		}
		if ( $data['description'] !== (string) $post->post_content ) {
			$lines[] = __( 'The description was rewritten.', 'quest-core' );
		}
		if ( $data['deliverables'] !== (string) get_post_meta( $id, '_q_deliverables', true ) ) {
			$lines[] = __( 'The deliverables changed.', 'quest-core' );
		}
		if ( (int) $data['category'] !== (int) get_post_meta( $id, '_q_category', true ) ) {
			$lines[] = $from_to( __( 'Category', 'quest-core' ), $name( (int) get_post_meta( $id, '_q_category', true ) ), $name( (int) $data['category'] ) );
		}
		if ( $data['start'] !== Quest_Quests::start( $id ) ) {
			$lines[] = $from_to( __( 'Start', 'quest-core' ), $day( Quest_Quests::start( $id ) ), $day( $data['start'] ) );
		}
		if ( $data['deadline'] !== Quest_Quests::deadline( $id ) ) {
			$lines[] = $from_to( __( 'Deadline', 'quest-core' ), $day( Quest_Quests::deadline( $id ) ), $day( $data['deadline'] ) );
		}
		if ( (int) $data['revisions'] !== (int) get_post_meta( $id, '_q_revisions', true ) ) {
			$lines[] = $from_to( __( 'Rounds of changes', 'quest-core' ), (string) (int) get_post_meta( $id, '_q_revisions', true ), (string) (int) $data['revisions'] );
		}
		if ( (bool) $data['open'] !== Quest_Quests::is_open( $id ) ) {
			$lines[] = $data['open'] ? __( 'The quest will be shown on the quest board.', 'quest-core' ) : __( 'The quest will be invite-only.', 'quest-core' );
		}

		$old  = Quest_Quests::roles( $id );
		$seen = array();
		foreach ( $data['roles'] as $row ) {
			$r = ( $row['id'] && isset( $old[ $row['id'] ] ) ) ? $old[ $row['id'] ] : null;
			if ( ! $r ) {
				/* translators: 1: role, 2: pay */
				$lines[] = sprintf( __( 'New role: %1$s, %2$s', 'quest-core' ), $row['title'], Quest_Finances::money( (int) $row['pay'] ) );
				continue;
			}
			$seen[ $r['id'] ] = true;
			$who = $r['creator'] && 'open' !== $r['status'] ? ' (' . Quest_Quests::name( (int) $r['creator'] ) . ')' : '';
			if ( $row['title'] !== $r['title'] ) {
				$lines[] = $from_to( __( 'Role name', 'quest-core' ) . $who, $r['title'], $row['title'] );
			}
			if ( (int) $row['pay'] !== (int) $r['pay'] ) {
				/* translators: %s: role name */
				$lines[] = $from_to( sprintf( __( 'Pay for %s', 'quest-core' ), $row['title'] ) . $who, Quest_Finances::money( (int) $r['pay'] ), Quest_Finances::money( (int) $row['pay'] ) );
			}
			if ( (int) $row['specialty'] !== (int) $r['specialty'] ) {
				/* translators: %s: role name */
				$lines[] = $from_to( sprintf( __( 'Specialty for %s', 'quest-core' ), $row['title'] ) . $who, $name( (int) $r['specialty'] ), $name( (int) $row['specialty'] ) );
			}
		}
		foreach ( $old as $rid => $r ) {
			if ( ! isset( $seen[ $rid ] ) && 'accepted' === $r['status'] && in_array( $rid, (array) ( $data['remove'] ?? array() ), true ) ) {
				/* translators: 1: role, 2: creator */
				$lines[] = sprintf( __( 'Role removed: %1$s. %2$s would leave the quest.', 'quest-core' ), $r['title'], Quest_Quests::name( (int) $r['creator'] ) );
				continue;
			}
			if ( ! isset( $seen[ $rid ] ) && 'open' === $r['status'] ) {
				/* translators: %s: role name */
				$lines[] = sprintf( __( 'Open role removed: %s', 'quest-core' ), $r['title'] );
			}
		}

		$was = array_map( fn( $o ) => $o['label'], Quest_Quests::objectives( $id ) );
		foreach ( array_diff( $data['objectives'], $was ) as $o ) {
			/* translators: %s: objective */
			$lines[] = sprintf( __( 'New objective: %s', 'quest-core' ), $o );
		}
		foreach ( array_diff( $was, $data['objectives'] ) as $o ) {
			/* translators: %s: objective */
			$lines[] = sprintf( __( 'Objective removed: %s', 'quest-core' ), $o );
		}
		if ( ! array_diff( $data['objectives'], $was ) && ! array_diff( $was, $data['objectives'] ) && $data['objectives'] !== $was ) {
			$lines[] = __( 'The objectives were put in a new order.', 'quest-core' );
		}
		return $lines;
	}

	/** Hold a sheet edit until the team confirms it. Replaces an earlier proposal. */
	public static function propose( int $id, int $by, array $data ) {
		$lines = self::diff( $id, $data );
		if ( ! $lines ) {
			delete_post_meta( $id, self::META );
			return new WP_Error( 'quest_nochange', __( 'Nothing changed on the sheet.', 'quest-core' ) );
		}
		$had = (bool) self::pending( $id );
		update_post_meta( $id, self::META, array(
			'by'    => $by,
			'at'    => current_time( 'mysql', true ),
			'data'  => $data,
			'lines' => $lines,
			'ok'    => array(),
		) );
		Quest_Quests::add_log( $id, $by, $had ? __( 'Updated the proposed changes. The team has to confirm them again.', 'quest-core' ) : __( 'Proposed changes to the quest sheet. They apply once the team confirms.', 'quest-core' ) );
		Quest_Notify::send_many( self::confirmers( $id ), 'change_proposed', $id, $by );
		return true;
	}

	/** Apply the proposal when nobody is left to confirm. Returns true if it was applied. */
	public static function maybe_apply( int $id ): bool {
		$c = self::pending( $id );
		if ( ! $c ) {
			return false;
		}
		if ( ! in_array( Quest_Quests::state( $id ), array( 'draft', 'recruiting' ), true ) ) {
			delete_post_meta( $id, self::META ); // Funded, cancelled…: too late for sheet changes.
			return false;
		}
		if ( self::waiting_on( $id ) ) {
			return false;
		}
		delete_post_meta( $id, self::META );
		$saved = Quest_Quests::save_sheet( Quest_Quests::company( $id ), $id, $c['data'] + array( 'edit_taken' => true ) );
		if ( is_wp_error( $saved ) ) {
			return false;
		}
		Quest_Quests::add_log( $id, (int) $c['by'], __( 'Everyone confirmed: the changes to the quest sheet now apply.', 'quest-core' ) );
		Quest_Notify::quest( $id, 'change_applied', 0 );
		return true;
	}

	public static function confirm( int $id, int $user_id ) {
		$c = self::pending( $id );
		if ( ! $c || ! in_array( $user_id, self::confirmers( $id ), true ) ) {
			return new WP_Error( 'quest_change', __( 'There are no changes for you to confirm.', 'quest-core' ) );
		}
		$c['ok'] = array_values( array_unique( array_merge( array_map( 'intval', (array) $c['ok'] ), array( $user_id ) ) ) );
		update_post_meta( $id, self::META, $c );
		Quest_Quests::add_log( $id, $user_id, __( 'Confirmed the proposed changes.', 'quest-core' ) );
		return self::maybe_apply( $id ) ? 'applied' : 'confirmed';
	}

	public static function decline( int $id, int $user_id, string $reason ) {
		if ( ! self::pending( $id ) || ! in_array( $user_id, self::confirmers( $id ), true ) ) {
			return new WP_Error( 'quest_change', __( 'There are no changes for you to answer.', 'quest-core' ) );
		}
		delete_post_meta( $id, self::META );
		Quest_Notify::send( Quest_Quests::company( $id ), 'change_declined', $id, $user_id );
		Quest_Quests::add_log(
			$id,
			$user_id,
			'' === $reason
				? __( 'Declined the proposed changes. The sheet stays as it was.', 'quest-core' )
				/* translators: %s: reason */
				: sprintf( __( 'Declined the proposed changes: %s. The sheet stays as it was.', 'quest-core' ), $reason )
		);
		return true;
	}

	public static function withdraw( int $id, int $by ) {
		if ( ! self::pending( $id ) || ! Quest_Quests::is_company( $id, $by ) ) {
			return new WP_Error( 'quest_change', __( 'There are no changes to withdraw.', 'quest-core' ) );
		}
		delete_post_meta( $id, self::META );
		Quest_Quests::add_log( $id, $by, __( 'Withdrew the proposed changes.', 'quest-core' ) );
		Quest_Notify::send_many( self::confirmers( $id ), 'change_withdrawn', $id, $by );
		return true;
	}

	public static function handle_form(): void {
		$action = sanitize_key( wp_unslash( $_POST['quest_action'] ?? '' ) );
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! in_array( $action, array( 'change_confirm', 'change_decline', 'change_withdraw' ), true ) ) {
			return;
		}
		$uid = get_current_user_id();
		if ( ! $uid || ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_' . $action ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}
		$id = absint( $_POST['quest_id'] ?? 0 );
		if ( ! Quest_Quests::get( $id ) ) {
			wp_die( esc_html__( 'This quest is not available.', 'quest-core' ) );
		}
		if ( 'change_confirm' === $action ) {
			$r    = self::confirm( $id, $uid );
			$done = 'applied' === $r ? __( 'Confirmed. Everyone agreed, so the changes now apply.', 'quest-core' ) : __( 'Confirmed. The changes apply once the rest of the team confirms.', 'quest-core' );
		} elseif ( 'change_decline' === $action ) {
			$r    = self::decline( $id, $uid, mb_substr( sanitize_text_field( wp_unslash( $_POST['text'] ?? '' ) ), 0, 300 ) );
			$done = __( 'Declined. The quest stays as it was.', 'quest-core' );
		} else {
			$r    = self::withdraw( $id, $uid );
			$done = __( 'Changes withdrawn. The quest stays as it was.', 'quest-core' );
		}
		is_wp_error( $r ) ? Quest_Profiles::notice( 'error', $r->get_error_message() ) : Quest_Profiles::notice( 'success', $done );
		wp_safe_redirect( Quest_Quests::url( $id ) . '#changes' );
		exit;
	}
}
