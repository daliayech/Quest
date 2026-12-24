<?php
/**
 * Appeals: a suspended member asks the Quest team to look at the suspension again, from the page
 * they see instead of the site (templates/suspended-page.php). Staff answer in wp-admin › Quest
 * Reports › Appeals: lift the suspension, or keep it and say why.
 *
 * One appeal per suspension. When it is turned down and the suspension has no end date, the member
 * can appeal again AGAIN_DAYS days after the answer.
 *
 * Each appeal is a row in {prefix}quest_appeals with a copy of the suspension it is about.
 * suspended_at is the 'at' of that suspension (Quest_Sanctions::META). Status:
 *   open      waits for an answer
 *   accepted  staff lifted the suspension
 *   rejected  staff kept it
 *   ended     nobody answered before the suspension ended, was lifted, or was replaced by a new one
 *
 * The answer goes out by email even when notification emails are off: it is about the account.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Appeals {

	const DB_VERSION = '1';
	const PER_PAGE   = 30;
	const MIN_TEXT   = 20;
	const MAX_TEXT   = 1500;
	const AGAIN_DAYS = 30;

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'quest_appeals';
	}

	public static function init(): void {
		add_action( 'admin_post_quest_appeal_decide', array( __CLASS__, 'admin_decide' ) );
		add_action( 'quest_account_erased', array( __CLASS__, 'forget' ) );
		add_filter( 'quest_desk_queues', array( __CLASS__, 'desk' ) );
	}

	public static function install(): void {
		global $wpdb;
		if ( get_option( 'quest_appeals_db' ) === self::DB_VERSION && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', self::table() ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			suspended_at bigint(20) unsigned NOT NULL,
			until bigint(20) unsigned NOT NULL DEFAULT 0,
			reason text NULL,
			body text NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'open',
			note text NULL,
			decided_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			decided_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY queue (status,id),
			KEY member (user_id,suspended_at)
		) $charset;" );
		update_option( 'quest_appeals_db', self::DB_VERSION );
	}

	/* ------------------------------------------------------------------ */
	/* The member                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Where the member stands with the suspension in force.
	 *
	 * @param array $s the suspension
	 * @return array{can: bool, last: ?object, again: int} last = their newest appeal against it;
	 *               again = when they can send another one (unix time), 0 = never or now
	 */
	public static function standing( int $user_id, array $s ): array {
		global $wpdb;
		$last  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE user_id = %d AND suspended_at = %d ORDER BY id DESC LIMIT 1', $user_id, (int) $s['at'] ) ) ?: null; // phpcs:ignore WordPress.DB
		$again = $last && 'rejected' === $last->status && 0 === (int) $s['until']
			? (int) strtotime( $last->decided_at . ' UTC' ) + self::AGAIN_DAYS * DAY_IN_SECONDS
			: 0;
		$can   = ! $last || ( $again && $again <= time() );
		return array( 'can' => $can, 'last' => $last, 'again' => $can ? 0 : $again );
	}

	/** @return true|WP_Error */
	public static function send( int $user_id, string $body ) {
		$body = trim( $body );
		if ( mb_strlen( $body ) < self::MIN_TEXT ) {
			/* translators: %d: number of characters */
			return new WP_Error( 'quest_appeal', sprintf( __( 'Explain a little more: at least %d characters.', 'quest-core' ), self::MIN_TEXT ) );
		}
		return Quest_XP::locked( 'appeal:' . $user_id, function () use ( $user_id, $body ) {
			global $wpdb;
			$s = Quest_Sanctions::suspension( $user_id );
			if ( ! $s || ! self::standing( $user_id, $s )['can'] ) {
				return new WP_Error( 'quest_appeal', __( 'You already sent an appeal for this suspension.', 'quest-core' ) );
			}
			$ok = $wpdb->insert( self::table(), array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				'user_id'      => $user_id,
				'suspended_at' => (int) $s['at'],
				'until'        => (int) $s['until'],
				'reason'       => (string) $s['reason'],
				'body'         => mb_substr( $body, 0, self::MAX_TEXT ),
				'status'       => 'open',
				'created_at'   => current_time( 'mysql', true ),
			) );
			return $ok ? true : new WP_Error( 'quest_appeal', __( 'Your appeal could not be saved. Please try again.', 'quest-core' ) );
		} );
	}

	/**
	 * The form on the suspended page. Runs inside the gate, because no other form of a suspended member does.
	 *
	 * @return array{error: string, text: string} to show the form again
	 */
	public static function handle_form(): array {
		$out = array( 'error' => '', 'text' => '' );
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'appeal' !== sanitize_key( wp_unslash( $_POST['quest_action'] ?? '' ) ) ) {
			return $out;
		}
		$out['text'] = sanitize_textarea_field( wp_unslash( $_POST['appeal'] ?? '' ) );
		if ( ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_appeal' ) ) {
			$out['error'] = __( 'This page was open for too long. Send it again.', 'quest-core' );
			return $out;
		}
		$res = self::send( get_current_user_id(), $out['text'] );
		if ( is_wp_error( $res ) ) {
			$out['error'] = $res->get_error_message();
			return $out;
		}
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}

	/** The suspension is over or replaced: appeals nobody answered are closed. */
	public static function close_open( int $user_id ): void {
		global $wpdb;
		$wpdb->update( self::table(), array( 'status' => 'ended', 'decided_at' => current_time( 'mysql', true ) ), array( 'user_id' => $user_id, 'status' => 'open' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** An erased account takes its appeals with it. */
	public static function forget( int $user_id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'user_id' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/* ------------------------------------------------------------------ */
	/* Staff                                                               */
	/* ------------------------------------------------------------------ */

	public static function get( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ) ) ?: null; // phpcs:ignore WordPress.DB
	}

	/** Is the suspension this appeal is about still the one in force? */
	private static function is_current( object $a ): bool {
		$s = Quest_Sanctions::suspension( (int) $a->user_id );
		return $s && (int) $s['at'] === (int) $a->suspended_at;
	}

	/** @return object[] appeals to answer, longest wait first. A suspension can end hours before the daily cron closes its appeal. */
	public static function waiting(): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::table() . " WHERE status = 'open' ORDER BY id ASC LIMIT 200" ) ?: array(); // phpcs:ignore WordPress.DB
		return array_values( array_filter( $rows, array( __CLASS__, 'is_current' ) ) );
	}

	public static function closed_count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE status <> 'open'" ); // phpcs:ignore WordPress.DB
	}

	/** @return object[] latest answer first */
	public static function closed( int $limit, int $offset = 0 ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE status <> 'open' ORDER BY decided_at DESC, id DESC LIMIT %d OFFSET %d", $limit, $offset ) ) ?: array(); // phpcs:ignore WordPress.DB
	}

	public static function outcome( object $a ): string {
		return match ( $a->status ) {
			'accepted' => __( 'Suspension lifted', 'quest-core' ),
			'rejected' => __( 'Suspension kept', 'quest-core' ),
			'ended'    => __( 'Not answered: the suspension ended or changed first', 'quest-core' ),
			default    => __( 'Waiting', 'quest-core' ),
		};
	}

	/** @return string|WP_Error what happened, for the notice */
	public static function decide( int $id, bool $accept, string $note, int $by ) {
		global $wpdb;
		$note = mb_substr( trim( $note ), 0, Quest_Sanctions::MAX_REASON );
		$a    = self::get( $id );
		if ( ! $a || 'open' !== $a->status ) {
			return new WP_Error( 'quest_appeal', __( 'This appeal was already answered.', 'quest-core' ) );
		}
		if ( ! self::is_current( $a ) ) {
			return new WP_Error( 'quest_appeal', __( 'This suspension already ended or changed.', 'quest-core' ) );
		}
		if ( ! $accept && '' === $note ) {
			return new WP_Error( 'quest_appeal', __( 'Write why the suspension stays: the member sees it.', 'quest-core' ) );
		}
		// Claim it first, so two admins can't both answer.
		$claimed = $wpdb->update( self::table(), array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'status'     => $accept ? 'accepted' : 'rejected',
			'note'       => $note,
			'decided_by' => $by,
			'decided_at' => current_time( 'mysql', true ),
		), array( 'id' => $id, 'status' => 'open' ) );
		if ( ! $claimed ) {
			return new WP_Error( 'quest_appeal', __( 'This appeal was already answered.', 'quest-core' ) );
		}
		$member = (int) $a->user_id;
		$s      = Quest_Sanctions::suspension( $member );
		if ( $accept ) {
			Quest_Sanctions::lift( $member, $by, $note, 'mod_appeal' );
		}
		$user = get_userdata( $member );
		$sent = $user && Quest_Mail::send_appeal_answer( $user, $accept, $note, $s );
		$done = $accept ? __( 'The suspension is lifted.', 'quest-core' ) : __( 'The suspension stays. The member sees your answer when they sign in.', 'quest-core' );
		return $done . ' ' . ( $sent ? __( 'They got an email.', 'quest-core' ) : __( 'The email could not be sent.', 'quest-core' ) );
	}

	public static function admin_decide(): void {
		$id = absint( $_POST['appeal'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'quest_appeal_' . $id ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'quest-core' ) );
		}
		$do = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		Quest_Reports::finish(
			in_array( $do, array( 'lift', 'keep' ), true )
				? self::decide( $id, 'lift' === $do, sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ), get_current_user_id() )
				: new WP_Error( 'quest_appeal', __( 'Choose to lift or to keep the suspension.', 'quest-core' ) ),
			array( 'view' => 'appeals' )
		);
	}

	public static function desk( array $queues ): array {
		$items = array();
		foreach ( self::waiting() as $a ) {
			$items[] = array( 'text' => Quest_Quests::name( (int) $a->user_id ), 'at' => (int) strtotime( $a->created_at . ' UTC' ), 'url' => '' );
		}
		$queues['appeals'] = array(
			'label' => __( 'Appeals', 'quest-core' ),
			'help'  => __( 'Suspended members who ask you to look again.', 'quest-core' ),
			'url'   => Quest_Reports::admin_url( array( 'view' => 'appeals' ) ),
			'items' => $items,
		);
		return $queues;
	}
}
