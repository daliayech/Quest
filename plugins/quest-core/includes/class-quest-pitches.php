<?php
/**
 * Project pitches: a creator proposes a whole Co-op quest to a company (spec "Pitches").
 *
 * A pitch is a quest post (author = the company) in state 'pitch', visible only to the
 * company and the creator. The creator's own role is the trade (Quest_Trades): the company
 * accepts, counters or declines; the creator can counter back. Other roles the creator
 * suggests stay open. Accepting makes it a normal Co-op quest with the creator on the team:
 * Recruiting when the company is verified and the sheet is complete, otherwise a Draft the
 * company finishes and publishes. Declined or expired pitches are cancelled.
 *
 *   _q_pitched_by     creator id
 *   _q_pitch_solos    up to 3 of the creator's Solo quest ids (samples)
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Pitches {

	const MAX_EXTRA = 4; // other roles the creator can suggest

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'handle_form' ), 6 );
	}

	public static function creator_of( int $quest_id ): int {
		return (int) get_post_meta( $quest_id, '_q_pitched_by', true );
	}

	/** @return int[] Solo quest ids */
	public static function samples( int $quest_id ): array {
		return array_values( array_filter( array_map( 'intval', (array) get_post_meta( $quest_id, '_q_pitch_solos', true ) ) ) );
	}

	/** Why this creator can't pitch to this company, or ''. */
	public static function cannot( int $creator, int $company ): string {
		if ( 'creator' !== Quest_Accounts::role_of( $creator ) ) {
			return __( 'Only creators can pitch projects.', 'quest-core' );
		}
		if ( 'company' !== Quest_Accounts::role_of( $company ) ) {
			return __( 'Pitches go to companies.', 'quest-core' );
		}
		if ( Quest_Sanctions::is_suspended( $company ) ) {
			return __( 'This account is suspended.', 'quest-core' );
		}
		$open = array_filter( Quest_Quests::for_member( $creator, array( 'pitch' ) ), fn( $p ) => Quest_Quests::is_company( $p->ID, $company ) );
		if ( $open ) {
			return __( 'You already have a pitch waiting with this company.', 'quest-core' );
		}
		return '';
	}

	/**
	 * Create a pitch. $d: title, idea, role, specialty, pay (millimes), start, deadline,
	 * objectives[], extra[] {title, pay}, solos[].
	 *
	 * @return int|WP_Error quest id
	 */
	public static function create( int $creator, int $company, array $d ) {
		$why = self::cannot( $creator, $company );
		if ( '' !== $why ) {
			return new WP_Error( 'pitch', $why );
		}
		if ( '' === $d['title'] || mb_strlen( $d['idea'] ) < 20 ) {
			return new WP_Error( 'pitch', __( 'Give the project a title and describe the idea in at least 20 characters.', 'quest-core' ) );
		}
		if ( '' === $d['role'] || $d['pay'] <= 0 ) {
			return new WP_Error( 'pitch', __( 'Name your role and your price in TND.', 'quest-core' ) );
		}
		if ( ! $d['start'] || ! $d['deadline'] || $d['start'] < Quest_Availability::today() || $d['deadline'] < $d['start'] ) {
			return new WP_Error( 'pitch', __( 'Pick a start date from today on, and a deadline after it.', 'quest-core' ) );
		}
		$id = wp_insert_post( array(
			'post_type'    => Quest_Quests::POST_TYPE,
			'post_status'  => 'publish',
			'post_author'  => $company,
			'post_title'   => $d['title'],
			'post_content' => $d['idea'],
		), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$now   = current_time( 'mysql', true );
		$rid   = 'r' . strtolower( wp_generate_password( 8, false, false ) );
		$roles = array(
			$rid => array(
				'id'        => $rid,
				'title'     => $d['role'],
				'specialty' => $d['specialty'],
				'pay'       => $d['pay'],
				'creator'   => $creator,
				'status'    => 'invited',
				'since'     => $now,
				'origin'    => 'project',
				'offers'    => array( array( 'by' => 'creator', 'pay' => $d['pay'], 'due' => '', 'note' => '', 'at' => $now ) ),
			),
		);
		foreach ( array_slice( $d['extra'], 0, self::MAX_EXTRA ) as $row ) {
			$x           = 'r' . strtolower( wp_generate_password( 8, false, false ) );
			$roles[ $x ] = array( 'id' => $x, 'title' => $row['title'], 'specialty' => 0, 'pay' => $row['pay'], 'creator' => 0, 'status' => 'open', 'since' => '' );
		}
		Quest_Quests::save_roles( $id, $roles );
		update_post_meta( $id, '_q_objectives', array_map( fn( $l ) => array( 'label' => $l, 'done' => false, 'by' => 0, 'at' => '' ), $d['objectives'] ) );
		update_post_meta( $id, '_q_open', 0 );
		update_post_meta( $id, '_q_category', 0 );
		update_post_meta( $id, '_q_deliverables', '' );
		update_post_meta( $id, '_q_start', $d['start'] );
		update_post_meta( $id, '_q_deadline', $d['deadline'] );
		update_post_meta( $id, '_q_revisions', 2 );
		update_post_meta( $id, '_q_changes', 0 );
		update_post_meta( $id, '_q_state', 'pitch' );
		update_post_meta( $id, '_q_pitched_by', $creator );
		$own = array_map( 'intval', wp_list_pluck( Quest_Solo::for_creator( $creator, 60 ), 'ID' ) );
		update_post_meta( $id, '_q_pitch_solos', array_slice( array_values( array_intersect( array_map( 'intval', $d['solos'] ), $own ) ), 0, Quest_Trades::MAX_SAMPLES ) );
		/* translators: 1: creator, 2: company */
		Quest_Quests::add_log( $id, $creator, sprintf( __( '%1$s pitched this project to %2$s.', 'quest-core' ), Quest_Quests::name( $creator ), Quest_Quests::name( $company ) ) );
		Quest_Notify::send( $company, 'pitch_new', (int) $id, $creator );
		return (int) $id;
	}

	/** The trade on the creator's role was accepted: the pitch becomes a Co-op quest. */
	public static function accepted( int $quest_id, int $by ): void {
		$company = Quest_Quests::company( $quest_id );
		$ready   = Quest_Companies::can_post_coop( $company ) && ! Quest_Quests::missing_for_publish( $quest_id );
		Quest_Quests::set_state( $quest_id, $ready ? 'recruiting' : 'draft' );
		Quest_Quests::add_log( $quest_id, $by, $ready
			? __( 'Pitch accepted. The project is now a Co-op quest, recruiting by invite.', 'quest-core' )
			: __( 'Pitch accepted. The company finishes the quest sheet, then publishes it.', 'quest-core' ) );
		$creator = self::creator_of( $quest_id );
		if ( $creator ) {
			Quest_Badges::bump( $creator, 'pitches' );
		}
		if ( $ready ) {
			Quest_Badges::bump( $company, 'coop_posted' );
		}
	}

	/** Either side ends the pitch. */
	public static function declined( int $quest_id, int $by, string $side ) {
		Quest_Quests::set_state( $quest_id, 'cancelled' );
		Quest_Quests::add_log( $quest_id, $by, 'company' === $side ? __( 'The company declined the pitch.', 'quest-core' ) : __( 'The creator withdrew the pitch.', 'quest-core' ) );
		Quest_Notify::send( 'company' === $side ? self::creator_of( $quest_id ) : Quest_Quests::company( $quest_id ), 'company' === $side ? 'pitch_decline' : 'pitch_withdraw', $quest_id, $by );
		return true;
	}

	/** Nobody answered for 7 days. */
	public static function expire( int $quest_id ): void {
		foreach ( Quest_Quests::roles( $quest_id ) as $role ) {
			$cur = 'invited' === $role['status'] ? Quest_Trades::current( $role ) : null;
			$end = $cur ? Quest_Trades::expires_at( $cur ) : 0;
			if ( $end && $end < time() ) {
				Quest_Quests::set_state( $quest_id, 'cancelled' );
				Quest_Quests::add_log( $quest_id, 0, __( 'The pitch expired after 7 days without an answer.', 'quest-core' ) );
				Quest_Notify::send_many( array( self::creator_of( $quest_id ), Quest_Quests::company( $quest_id ) ), 'pitch_expired', $quest_id );
				return;
			}
		}
	}

	/** The "Pitch a project" form on a company's profile. */
	public static function handle_form(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'pitch_project' !== sanitize_key( wp_unslash( $_POST['quest_action'] ?? '' ) ) ) {
			return;
		}
		$uid = get_current_user_id();
		if ( ! $uid || ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_pitch_project' ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}
		$company = absint( $_POST['company'] ?? 0 );
		$date    = function ( string $key ): string {
			$raw = sanitize_text_field( wp_unslash( $_POST[ $key ] ?? '' ) );
			$d   = DateTimeImmutable::createFromFormat( '!Y-m-d', $raw, wp_timezone() );
			return ( $d && $d->format( 'Y-m-d' ) === $raw ) ? $raw : '';
		};
		$extra = array();
		$names = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['extra_title'] ?? array() ) );
		$pays  = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['extra_pay'] ?? array() ) );
		foreach ( $names as $i => $name ) {
			$name = mb_substr( trim( $name ), 0, 80 );
			$pay  = Quest_Quests::parse_tnd( (string) ( $pays[ $i ] ?? '' ) );
			if ( '' !== $name && $pay > 0 ) {
				$extra[] = array( 'title' => $name, 'pay' => $pay );
			}
		}
		$objectives = array_slice( array_values( array_filter( array_map( fn( $l ) => mb_substr( trim( $l ), 0, 200 ), explode( "\n", sanitize_textarea_field( wp_unslash( $_POST['objectives'] ?? '' ) ) ) ) ) ), 0, 20 );
		$result     = self::create( $uid, $company, array(
			'title'      => mb_substr( sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ), 0, 120 ),
			'idea'       => mb_substr( trim( sanitize_textarea_field( wp_unslash( $_POST['idea'] ?? '' ) ) ), 0, 4000 ),
			'role'       => mb_substr( sanitize_text_field( wp_unslash( $_POST['role'] ?? '' ) ), 0, 80 ),
			'specialty'  => absint( $_POST['specialty'] ?? 0 ),
			'pay'        => Quest_Quests::parse_tnd( sanitize_text_field( wp_unslash( $_POST['pay'] ?? '' ) ) ),
			'start'      => $date( 'start' ),
			'deadline'   => $date( 'deadline' ),
			'objectives' => $objectives,
			'extra'      => $extra,
			'solos'      => array_map( 'absint', (array) wp_unslash( $_POST['solos'] ?? array() ) ),
		) );
		if ( is_wp_error( $result ) ) {
			Quest_Profiles::notice( 'error', $result->get_error_message() );
			wp_safe_redirect( Quest_Profiles::profile_url( $company ) . '#overview' );
			exit;
		}
		Quest_Profiles::notice( 'success', __( 'Pitch sent. The company has 7 days to accept, counter or decline it.', 'quest-core' ) );
		wp_safe_redirect( Quest_Quests::url( $result ) . '#trades' );
		exit;
	}
}
