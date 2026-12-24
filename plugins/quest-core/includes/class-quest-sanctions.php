<?php
/**
 * Warnings and suspensions, given by staff in wp-admin › Quest Reports.
 *
 * Every warning, suspension and lifted suspension is a row in {prefix}quest_sanctions, so staff
 * see a member's whole record. The suspension in force is also in user meta quest_suspended
 * { until (unix time, 0 = until staff lift it), reason, at, by }, which is what the site checks.
 *
 * A warned member sees a bar on every page until they confirm they read it.
 * A suspended member can sign in, but sees only a page with the reason, the end date and a form to
 * appeal (Quest_Appeals); every other form and AJAX call is refused. Others no longer find their profile, posts, services, open
 * quests or leaderboard place. Quests and orders already under way stay open for the other side.
 * A suspension with an end date ends by itself.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Sanctions {

	const DB_VERSION = '1';
	const META       = 'quest_suspended';
	const WARNED     = 'quest_warning_unread';
	const MAX_REASON = 500;

	/** @var array<int, array>|null suspensions in force, by member, for this request */
	private static ?array $active = null;

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'quest_sanctions';
	}

	public static function init(): void {
		// Before every other page handler, so a suspended member's forms never run.
		add_action( 'template_redirect', array( __CLASS__, 'gate_page' ), -20 );
		add_action( 'admin_init', array( __CLASS__, 'gate_ajax' ), 0 );
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'gate_rest' ), 200 );
		add_action( 'pre_comment_on_post', array( __CLASS__, 'gate_comment' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_form' ), 6 );
		add_action( 'wp_body_open', array( __CLASS__, 'warning_bar' ) );
		add_action( 'quest_daily', array( __CLASS__, 'end_finished' ) );
	}

	public static function install(): void {
		global $wpdb;
		if ( get_option( 'quest_sanctions_db' ) === self::DB_VERSION && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', self::table() ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			kind varchar(20) NOT NULL,
			days int(11) NOT NULL DEFAULT 0,
			reason text NULL,
			by_user bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY member (user_id,id)
		) $charset;" );
		update_option( 'quest_sanctions_db', self::DB_VERSION );
	}

	/** Lengths staff can choose, in days. 0 = until staff lift it. */
	public static function lengths(): array {
		return array(
			1  => __( 'Suspend for 1 day', 'quest-core' ),
			7  => __( 'Suspend for 7 days', 'quest-core' ),
			30 => __( 'Suspend for 30 days', 'quest-core' ),
			0  => __( 'Suspend until I lift it', 'quest-core' ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	private static function in_force( $s ): bool {
		return is_array( $s ) && isset( $s['until'] ) && ( 0 === (int) $s['until'] || (int) $s['until'] > time() );
	}

	/** @return array<int, array> every suspension in force: member id => { until, reason, at, by } */
	public static function active(): array {
		if ( null === self::$active ) {
			global $wpdb;
			self::$active = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s", self::META ) ) as $r ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$s = maybe_unserialize( $r->meta_value );
				if ( self::in_force( $s ) ) {
					self::$active[ (int) $r->user_id ] = $s;
				}
			}
		}
		return self::$active;
	}

	/** The suspension in force for a member, or null. */
	public static function suspension( int $user_id ): ?array {
		return self::active()[ $user_id ] ?? null;
	}

	public static function is_suspended( int $user_id ): bool {
		return null !== self::suspension( $user_id );
	}

	/** Suspended, or closing their account: others don't find them and nobody can reach them. */
	public static function is_hidden( int $user_id ): bool {
		return self::is_suspended( $user_id ) || Quest_Closing::is_closing( $user_id );
	}

	/** @return int[] members to leave out of lists, searches and boards */
	public static function hidden_ids(): array {
		return array_keys( self::active() + Quest_Closing::active() );
	}

	/** Leave hidden members' posts out of a WP_Query. WordPress ignores author__in when author__not_in is set, so only one is used. */
	public static function without_hidden( array $args ): array {
		$hidden = self::hidden_ids();
		if ( ! $hidden ) {
			return $args;
		}
		if ( isset( $args['author__in'] ) ) {
			$args['author__in'] = array_values( array_diff( $args['author__in'], $hidden ) ) ?: array( 0 );
		} else {
			$args['author__not_in'] = $hidden;
		}
		return $args;
	}

	/** Only Quest members can be warned or suspended, never staff. */
	public static function can_sanction( int $user_id ): bool {
		return '' !== Quest_Accounts::role_of( $user_id ) && ! user_can( $user_id, 'manage_options' );
	}

	/** @return object[] newest first */
	public static function history( int $user_id ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE user_id = %d ORDER BY id DESC LIMIT 100', $user_id ) ) ?: array(); // phpcs:ignore WordPress.DB
	}

	/** @return array{warning:int, suspension:int} */
	public static function tally( int $user_id ): array {
		$kinds = array_count_values( array_column( self::history( $user_id ), 'kind' ) );
		return array( 'warning' => $kinds['warning'] ?? 0, 'suspension' => $kinds['suspension'] ?? 0 );
	}

	/** "until 3 January 2027, 14:00", in the site's time zone and language. */
	public static function until_text( array $s ): string {
		return (int) $s['until']
			/* translators: %s: date and time */
			? sprintf( __( 'until %s', 'quest-core' ), wp_date( 'j F Y, H:i', (int) $s['until'] ) )
			: __( 'until the Quest team lifts it', 'quest-core' );
	}

	/** Paid work that a suspension would interrupt: staff see it before they decide. @return array{quests:int, orders:int} */
	public static function open_work( int $user_id ): array {
		$orders = array_merge( Quest_Orders::for_member( $user_id, 'buying' ), Quest_Orders::for_member( $user_id, 'selling' ) );
		return array(
			'quests' => count( Quest_Quests::for_member( $user_id, array( 'funded', 'active', 'review', 'disputed' ) ) ),
			'orders' => count( array_filter( $orders, fn( $o ) => in_array( Quest_Orders::state( $o->ID ), array( 'active', 'delivered', 'disputed' ), true ) ) ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Actions                                                             */
	/* ------------------------------------------------------------------ */

	private static function log( int $user_id, string $kind, string $reason, int $by, int $days = 0 ): void {
		global $wpdb;
		$wpdb->insert( self::table(), array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'user_id'    => $user_id,
			'kind'       => $kind,
			'days'       => $days,
			'reason'     => $reason,
			'by_user'    => $by,
			'created_at' => current_time( 'mysql', true ),
		) );
	}

	/** Why staff can't sanction this member with this reason, or '' when they can. */
	public static function refused( int $user_id, string $reason ): string {
		if ( ! self::can_sanction( $user_id ) ) {
			return __( 'Only Quest members can be warned or suspended, not staff or deleted accounts.', 'quest-core' );
		}
		return '' === trim( $reason ) ? __( 'Write a reason first: the member sees it.', 'quest-core' ) : '';
	}

	/** @return true|WP_Error */
	public static function warn( int $user_id, string $reason, int $by ) {
		$reason = mb_substr( trim( $reason ), 0, self::MAX_REASON );
		$why    = self::refused( $user_id, $reason );
		if ( '' !== $why ) {
			return new WP_Error( 'quest_sanction', $why );
		}
		self::log( $user_id, 'warning', $reason, $by );
		update_user_meta( $user_id, self::WARNED, array( 'reason' => $reason, 'at' => time() ) );
		Quest_Notify::send( $user_id, 'mod_warning', 0, 0, array( 'note' => mb_substr( $reason, 0, 300 ) ) );
		return true;
	}

	/** @param int $days 0 = until staff lift it. @return true|WP_Error */
	public static function suspend( int $user_id, int $days, string $reason, int $by ) {
		$reason = mb_substr( trim( $reason ), 0, self::MAX_REASON );
		$why    = self::refused( $user_id, $reason );
		if ( '' === $why && ! isset( self::lengths()[ $days ] ) ) {
			$why = __( 'Choose how long the suspension lasts.', 'quest-core' );
		}
		if ( '' !== $why ) {
			return new WP_Error( 'quest_sanction', $why );
		}
		update_user_meta( $user_id, self::META, array(
			'until'  => $days ? time() + $days * DAY_IN_SECONDS : 0,
			'reason' => $reason,
			'at'     => time(),
			'by'     => $by,
		) );
		self::log( $user_id, 'suspension', $reason, $by, $days );
		self::changed();
		Quest_Appeals::close_open( $user_id ); // An appeal is about one suspension, and this one may replace another.
		return true;
	}

	/**
	 * Staff end a suspension early.
	 *
	 * @param string $note  what staff want to say about it, if anything
	 * @param string $alert mod_lifted, or mod_appeal when it answers an appeal
	 * @return true|WP_Error
	 */
	public static function lift( int $user_id, int $by, string $note = '', string $alert = 'mod_lifted' ) {
		if ( ! self::is_suspended( $user_id ) ) {
			return new WP_Error( 'quest_sanction', __( 'This account is not suspended.', 'quest-core' ) );
		}
		delete_user_meta( $user_id, self::META );
		self::log( $user_id, 'lifted', $note, $by );
		self::changed();
		Quest_Appeals::close_open( $user_id );
		Quest_Notify::send( $user_id, $alert, 0, 0, '' !== $note ? array( 'note' => mb_substr( $note, 0, 300 ) ) : array() );
		return true;
	}

	private static function changed(): void {
		self::$active = null;
		Quest_Leaderboards::mark_dirty(); // Suspended creators leave the boards, and come back after.
	}

	/** Daily: tidy up suspensions whose end date has passed. */
	public static function end_finished(): void {
		foreach ( get_users( array( 'meta_key' => self::META, 'fields' => 'ID' ) ) as $id ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			if ( ! self::in_force( get_user_meta( (int) $id, self::META, true ) ) ) {
				delete_user_meta( (int) $id, self::META );
				self::changed();
				Quest_Appeals::close_open( (int) $id );
				Quest_Notify::send( (int) $id, 'mod_lifted' );
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* The gate                                                            */
	/* ------------------------------------------------------------------ */

	public static function gate_page(): void {
		$s = self::suspension( get_current_user_id() );
		if ( ! $s ) {
			return;
		}
		$form   = Quest_Appeals::handle_form();
		$appeal = Quest_Appeals::standing( get_current_user_id(), $s );
		nocache_headers();
		status_header( 403 );
		include QUEST_CORE_DIR . 'templates/suspended-page.php';
		exit;
	}

	public static function gate_ajax(): void {
		if ( ! self::is_suspended( get_current_user_id() ) ) {
			return;
		}
		if ( wp_doing_ajax() ) {
			wp_send_json_error( array( 'message' => __( 'Your account is suspended.', 'quest-core' ) ), 403 );
		}
		wp_safe_redirect( home_url( '/' ) ); // admin-post.php and wp-admin pages.
		exit;
	}

	public static function gate_rest( $result ) {
		if ( ! is_wp_error( $result ) && self::is_suspended( get_current_user_id() ) ) {
			return new WP_Error( 'quest_suspended', __( 'Your account is suspended.', 'quest-core' ), array( 'status' => 403 ) );
		}
		return $result;
	}

	public static function gate_comment(): void {
		if ( self::is_suspended( get_current_user_id() ) ) {
			wp_die( esc_html__( 'Your account is suspended.', 'quest-core' ), '', array( 'response' => 403 ) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Warnings                                                            */
	/* ------------------------------------------------------------------ */

	public static function warning_bar(): void {
		$uid = get_current_user_id();
		$w   = $uid ? get_user_meta( $uid, self::WARNED, true ) : null;
		if ( ! is_array( $w ) ) {
			return;
		}
		?>
		<section class="q-warnbar" role="alert">
			<div>
				<p><b><?php esc_html_e( 'The Quest team gave you a warning', 'quest-core' ); ?></b></p>
				<p><?php echo esc_html( (string) ( $w['reason'] ?? '' ) ); ?></p>
				<p class="q-small"><?php esc_html_e( 'If it happens again, your account can be suspended.', 'quest-core' ); ?></p>
			</div>
			<form method="post">
				<?php wp_nonce_field( 'quest_warning_read', '_quest_nonce' ); ?>
				<input type="hidden" name="quest_action" value="warning_read">
				<button type="submit" class="q-btn q-btn--small"><?php esc_html_e( 'I understand', 'quest-core' ); ?></button>
			</form>
		</section>
		<?php
	}

	public static function handle_form(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'warning_read' !== sanitize_key( wp_unslash( $_POST['quest_action'] ?? '' ) ) || ! is_user_logged_in() ) {
			return;
		}
		if ( ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_warning_read' ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}
		delete_user_meta( get_current_user_id(), self::WARNED );
		wp_safe_redirect( home_url( wp_unslash( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ) ) ) );
		exit;
	}
}
