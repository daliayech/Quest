<?php
/**
 * Closing an account, from Edit profile › Account, or by staff for someone who asked in writing.
 *
 * 1. Open quests and orders come first: blockers() lists what has to be finished or cancelled.
 * 2. start(): invites, snipes, pitches and unpaid orders are closed, the member is signed out
 *    everywhere, gets an email, and nobody finds them any more. User meta CLOSING { at, until, by }.
 * 3. For UNDO_DAYS days they can sign in and keep the account: a page of its own asks (gate_page).
 * 4. The daily cron then runs erase(), unless something holds it back (held()): an open problem or
 *    dispute, or money Quest still owes them. Those wait on the Quest Dashboard.
 *
 * erase() deletes the profile, posts, services, files and settings. The row in wp_users stays, emptied
 * and without a role, because orders, quests, messages, reviews and payments of other members point to
 * it: they show "Former member". Payments, orders and invoices are kept 10 years, as the law asks; with
 * real payments, the name and email that belong to them are kept in KEPT, for admins only.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Closing {

	const CLOSING   = 'quest_closing'; // { at, until, by: staff member or 0 }
	const CLOSED    = 'quest_closed';  // unix time it was erased
	const KEPT      = 'quest_closed_identity'; // { name, email, company, reg }, only with real payments
	const UNDO_DAYS = 14;
	const PER_RUN   = 20;

	/** User meta that outlives the account: proof that the terms were accepted, and the two above. */
	const KEEP_META = array( 'quest_agreed', self::CLOSED, self::KEPT );

	/** @var array<int, array>|null accounts being closed, for this request */
	private static ?array $active = null;

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'gate_page' ), -19 ); // Right after the suspended members' gate, before every form.
		add_action( 'admin_init', array( __CLASS__, 'gate_ajax' ), 0 );
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'gate_rest' ), 200 );
		add_action( 'pre_comment_on_post', array( __CLASS__, 'gate_comment' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_form' ), 6 );
		add_action( 'quest_daily', array( __CLASS__, 'erase_due' ) );
		add_action( 'admin_post_quest_close_member', array( __CLASS__, 'admin_form' ) );
		add_filter( 'quest_desk_queues', array( __CLASS__, 'desk_queue' ) );
		add_filter( 'get_the_author_display_name', array( __CLASS__, 'author_name' ), 10, 2 );
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	/** @return array<int, array> member id => { at, until, by } */
	public static function active(): array {
		if ( null === self::$active ) {
			global $wpdb;
			self::$active = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s", self::CLOSING ) ) as $r ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$c = maybe_unserialize( $r->meta_value );
				if ( is_array( $c ) ) {
					self::$active[ (int) $r->user_id ] = $c;
				}
			}
		}
		return self::$active;
	}

	/** The account is on its way out, and can still be kept. */
	public static function is_closing( int $user_id ): bool {
		return isset( self::active()[ $user_id ] );
	}

	/** The account was erased. */
	public static function is_closed( int $user_id ): bool {
		return $user_id && (bool) get_user_meta( $user_id, self::CLOSED, true );
	}

	/** Erased accounts are saved as "Former member" in English; readers see it in their language. */
	public static function author_name( $name, $user_id ) {
		return self::is_closed( (int) $user_id ) ? __( 'Former member', 'quest-core' ) : $name;
	}

	/** Posts of one type that are in one of these states and belong to the member. @return int[] */
	private static function work( string $type, string $state_key, array $states, array $who ): array {
		return array_map( 'intval', get_posts( array(
			'post_type'      => $type,
			'post_status'    => Quest_Orders::POST_TYPE === $type ? 'private' : 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array_merge( array( array( 'key' => $state_key, 'value' => $states, 'compare' => 'IN' ) ), $who['meta_query'] ?? array() ), // phpcs:ignore WordPress.DB.SlowDBQuery
		) + $who ) );
	}

	/** @return int[] orders the member buys or sells, in these states */
	private static function orders( int $user_id, array $states ): array {
		return array_merge(
			self::work( Quest_Orders::POST_TYPE, '_o_state', $states, array( 'author' => $user_id ) ),
			self::work( Quest_Orders::POST_TYPE, '_o_state', $states, array( 'meta_query' => array( array( 'key' => '_o_seller', 'value' => $user_id ) ) ) ) // phpcs:ignore WordPress.DB.SlowDBQuery
		);
	}

	/** @return int[] Co-op quests the member posted, or is invited to or working on, in these states */
	private static function quests( int $user_id, array $states ): array {
		return self::work( Quest_Quests::POST_TYPE, '_q_state', $states, 'company' === Quest_Accounts::role_of( $user_id )
			? array( 'author' => $user_id )
			: array( 'meta_query' => array( array( 'key' => '_q_member', 'value' => $user_id ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	}

	/** Work to finish or cancel before the account can close. @return array<int, array{text:string, state:string, url:string}> */
	public static function blockers( int $user_id ): array {
		$out = array();
		foreach ( self::quests( $user_id, array( 'recruiting', 'funded', 'active', 'review', 'disputed' ) ) as $id ) {
			if ( Quest_Quests::is_company( $id, $user_id ) || Quest_Quests::on_team( $id, $user_id ) ) {
				$out[] = array( 'text' => (string) get_post_field( 'post_title', $id ), 'state' => Quest_Quests::states()[ Quest_Quests::state( $id ) ] ?? '', 'url' => Quest_Quests::url( $id ) );
			}
		}
		foreach ( self::orders( $user_id, array( 'active', 'delivered', 'disputed' ) ) as $id ) {
			$out[] = array(
				/* translators: 1: order number, 2: service */
				'text'  => sprintf( __( 'Order #%1$d: %2$s', 'quest-core' ), $id, get_post_field( 'post_title', $id ) ),
				'state' => Quest_Orders::states()[ Quest_Orders::state( $id ) ] ?? '',
				'url'   => Quest_Orders::url( $id ),
			);
		}
		return $out;
	}

	/** Real money (not test rows) Quest still has to pay out, in millimes. */
	private static function owed( int $user_id ): int {
		global $wpdb;
		return max( 0, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(amount) FROM ' . Quest_Finances::table() . " WHERE user_id = %d AND is_sample = 0 AND status IN ('completed','pending') AND type IN ('quest_earning','platform_fee','payout')", $user_id ) ) ); // phpcs:ignore WordPress.DB
	}

	private static function has_real_money( int $user_id ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Quest_Finances::table() . ' WHERE user_id = %d AND is_sample = 0 AND amount <> 0 LIMIT 1', $user_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Why the account can't be erased yet, or ''. */
	public static function held( int $user_id ): string {
		global $wpdb;
		if ( self::blockers( $user_id ) ) {
			return __( 'A quest or an order is still open.', 'quest-core' );
		}
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Quest_Disputes::table() . " WHERE status = 'open' AND ( subject = %d OR writer = %d ) LIMIT 1", $user_id, $user_id ) ) ) { // phpcs:ignore WordPress.DB
			return __( 'A disputed review is waiting for a decision.', 'quest-core' );
		}
		$owed = self::owed( $user_id );
		/* translators: %s: amount */
		return $owed ? sprintf( __( 'Quest still has to pay them %s.', 'quest-core' ), Quest_Finances::money( $owed ) ) : '';
	}

	public static function date( int $user_id ): string {
		return wp_date( 'j F Y', (int) ( self::active()[ $user_id ]['until'] ?? 0 ) );
	}

	/* ------------------------------------------------------------------ */
	/* Closing and keeping                                                 */
	/* ------------------------------------------------------------------ */

	/** @param int $by the staff member who does it, or 0 when it is the member. @return true|WP_Error */
	public static function start( int $user_id, int $by = 0 ) {
		$user = get_userdata( $user_id );
		if ( ! $user || ! Quest_Sanctions::can_sanction( $user_id ) ) {
			return new WP_Error( 'quest_close', __( 'Only Quest members can close their account here.', 'quest-core' ) );
		}
		if ( self::is_closing( $user_id ) ) {
			return new WP_Error( 'quest_close', __( 'This account is already closing.', 'quest-core' ) );
		}
		if ( self::blockers( $user_id ) ) {
			return new WP_Error( 'quest_close', __( 'Finish or cancel the open quests and orders first.', 'quest-core' ) );
		}
		self::close_pending( $user_id );
		Quest_Social_Links::forget( $user_id ); // The platforms want this done within days, not after the 14 to change their mind.
		$until = time() + self::UNDO_DAYS * DAY_IN_SECONDS;
		update_user_meta( $user_id, self::CLOSING, array( 'at' => time(), 'until' => $until, 'by' => $by ) );
		self::changed();
		Quest_Mail::send_closing( $user, $until );
		WP_Session_Tokens::get_instance( $user_id )->destroy_all();
		return true;
	}

	public static function keep( int $user_id ): void {
		delete_user_meta( $user_id, self::CLOSING );
		self::changed();
	}

	private static function changed(): void {
		self::$active = null;
		Quest_Leaderboards::mark_dirty(); // They leave the boards, and come back if they stay.
	}

	/** @return int[] quests where the creator sniped a role */
	private static function sniped( int $user_id ): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_q_pitches' AND meta_value LIKE %s", '%' . $wpdb->esc_like( '"creator";i:' . $user_id . ';' ) . '%' ) ) ); // phpcs:ignore WordPress.DB
	}

	/** Nobody should wait for an answer from someone who left. */
	private static function close_pending( int $user_id ): void {
		foreach ( self::quests( $user_id, array( 'pitch', 'recruiting' ) ) as $id ) {
			foreach ( Quest_Quests::roles( $id ) as $rid => $role ) {
				if ( 'invited' === $role['status'] && ( (int) $role['creator'] === $user_id || Quest_Quests::is_company( $id, $user_id ) ) ) {
					Quest_Trades::decline( $id, (string) $rid, $user_id );
				}
			}
		}
		foreach ( self::sniped( $user_id ) as $id ) {
			foreach ( Quest_Trades::pitches( $id ) as $pid => $p ) {
				if ( (int) $p['creator'] === $user_id && 'open' === $p['status'] ) {
					Quest_Trades::withdraw_pitch( $id, (string) $pid, $user_id );
				}
			}
		}
		foreach ( self::orders( $user_id, array( 'unpaid' ) ) as $id ) {
			Quest_Orders::locked( $id, fn() => Quest_Orders::cancel( $id, $user_id, '' ) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Erasing                                                             */
	/* ------------------------------------------------------------------ */

	/** Daily: accounts whose time to change their mind is over. */
	public static function erase_due(): void {
		$n = 0;
		foreach ( self::active() as $id => $c ) {
			if ( (int) $c['until'] <= time() && '' === self::held( $id ) ) {
				self::erase( $id );
				if ( ++$n >= self::PER_RUN ) {
					return; // The rest tomorrow.
				}
			}
		}
	}

	/** For good. Only called once start() ran and the time is over. */
	private static function erase( int $user_id ): void {
		global $wpdb;
		$user = get_userdata( $user_id );
		if ( ! $user || user_can( $user_id, 'manage_options' ) ) {
			return;
		}
		$name   = $user->display_name;
		$quests = array_unique( array_merge( wp_list_pluck( Quest_Records::quests_of( $user_id ), 'ID' ), self::sniped( $user_id ) ) );

		// Payment records have to say who was paid.
		if ( self::has_real_money( $user_id ) ) {
			update_user_meta( $user_id, self::KEPT, array(
				'name'    => $name,
				'email'   => $user->user_email,
				'company' => (string) get_user_meta( $user_id, 'quest_company_name', true ),
				'reg'     => (string) get_user_meta( $user_id, 'quest_company_reg', true ),
			) );
		}

		// Posts, Solo quests, services, portfolio, and quests never published.
		$status = array( 'publish', 'draft', 'pending', 'private', 'future', 'trash', 'auto-draft' );
		$posts  = get_posts( array( 'post_type' => array( Quest_Feed::POST_TYPE, Quest_Services::POST_TYPE, Quest_Portfolio::POST_TYPE ), 'post_status' => $status, 'author' => $user_id, 'posts_per_page' => -1, 'fields' => 'ids' ) );
		$drafts = get_posts( array( 'post_type' => Quest_Quests::POST_TYPE, 'post_status' => $status, 'author' => $user_id, 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_q_state', 'meta_value' => 'draft' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		foreach ( array_merge( $posts, $drafts ) as $id ) {
			wp_delete_post( (int) $id, true );
		}

		// Files, except those sent to someone else: work, quest messages and orders belong to both sides.
		foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'author' => $user_id, 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
			if ( ! in_array( Quest_Files::info( (int) $id )['kind'] ?? '', array( 'work', 'message', 'order' ), true ) ) {
				wp_delete_attachment( (int) $id, true );
			}
		}
		Quest_Companies::delete_doc( $user_id );

		// Rows that are only about them.
		$boosts = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Quest_Boosts::table() . ' WHERE user_id = %d', $user_id ) ) ); // phpcs:ignore WordPress.DB
		if ( $boosts ) {
			$wpdb->query( 'DELETE FROM ' . Quest_Boosts::seen_table() . ' WHERE boost_id IN (' . implode( ',', $boosts ) . ')' ); // phpcs:ignore WordPress.DB
		}
		foreach ( array( Quest_Notify::table(), Quest_Copilot::table(), Quest_Availability::table(), Quest_XP::table(), Quest_Boosts::table() ) as $table ) {
			$wpdb->delete( $table, array( 'user_id' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		// Who they followed, and who followed them.
		foreach ( Quest_Follows::following( $user_id ) as $other ) {
			if ( get_userdata( $other ) && ! self::is_closed( $other ) ) {
				Quest_Badges::bump( $other, 'followers', -1 );
			}
		}
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s", Quest_Follows::META, '%' . $wpdb->esc_like( 'i:' . $user_id . ';' ) . '%' ) ) as $fan ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$list = Quest_Follows::following( (int) $fan );
			if ( in_array( $user_id, $list, true ) ) {
				update_user_meta( (int) $fan, Quest_Follows::META, array_values( array_diff( $list, array( $user_id ) ) ) );
			}
		}

		// Their name in what stays: comments, quest messages and the history of their quests.
		$comments = $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE user_id = %d", $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $wpdb->comments, array( 'comment_author' => 'Former member', 'comment_author_email' => '', 'comment_author_url' => '', 'comment_author_IP' => '', 'comment_agent' => '' ), array( 'user_id' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $comments ) {
			clean_comment_cache( array_map( 'intval', $comments ) );
		}
		// Quests they left (a declined or withdrawn invite, a pitch) only have them in the history.
		$like = array( '%' . $wpdb->esc_like( '"by";i:' . $user_id . ';' ) . '%' );
		if ( '' !== trim( $name ) && ! $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE display_name = %s AND ID <> %d LIMIT 1", $name, $user_id ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$like[] = '%' . $wpdb->esc_like( $name ) . '%'; // Nobody else has this name, so every mention is theirs.
		}
		foreach ( $like as $find ) {
			$quests = array_merge( $quests, $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('_q_log','_q_staff_log') AND meta_value LIKE %s", $find ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		foreach ( array_unique( array_map( 'intval', $quests ) ) as $id ) {
			self::forget_name( $id, $name );
		}

		// Settings and counters, the role included.
		foreach ( array_keys( get_user_meta( $user_id ) ) as $key ) {
			if ( ! in_array( $key, self::KEEP_META, true ) ) {
				delete_user_meta( $user_id, $key );
			}
		}
		wp_delete_object_term_relationships( $user_id, array( Quest_Specialties::TAXONOMY ) );

		// The account itself: nobody can sign in, and the email address is free again.
		clean_user_cache( $user );
		$code = strtolower( wp_generate_password( 12, false ) );
		$wpdb->update( $wpdb->users, array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'user_login'          => 'closed-' . $user_id . '-' . $code,
			'user_nicename'       => 'former-member-' . $code,
			'user_email'          => '',
			'user_url'            => '',
			'user_pass'           => wp_hash_password( wp_generate_password( 40 ) ),
			'user_activation_key' => '',
			'display_name'        => 'Former member',
		), array( 'ID' => $user_id ) );
		update_user_meta( $user_id, self::CLOSED, time() );
		clean_user_cache( $user_id );
		self::changed();
		/** Fires once an account is erased. */
		do_action( 'quest_account_erased', $user_id );
	}

	/** Quest histories are saved as sentences with names in them. */
	private static function forget_name( int $quest_id, string $name ): void {
		if ( '' === trim( $name ) ) {
			return;
		}
		$find = '/(?<![\p{L}\p{N}])' . preg_quote( $name, '/' ) . '(?![\p{L}\p{N}])/u';
		foreach ( array( '_q_log', '_q_staff_log' ) as $key ) {
			$log = get_post_meta( $quest_id, $key, true );
			if ( ! is_array( $log ) ) {
				continue;
			}
			$new = $log;
			foreach ( $new as $i => $row ) {
				if ( isset( $row['text'] ) ) {
					$new[ $i ]['text'] = preg_replace( $find, 'Former member', (string) $row['text'] ) ?? $row['text'];
				}
			}
			if ( $new !== $log ) {
				update_post_meta( $quest_id, $key, wp_slash( $new ) );
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* While it closes: one page, nothing else                             */
	/* ------------------------------------------------------------------ */

	public static function gate_page(): void {
		$uid = get_current_user_id();
		if ( ! self::is_closing( $uid ) ) {
			return;
		}
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && 'account_keep' === sanitize_key( wp_unslash( $_POST['quest_action'] ?? '' ) ) ) {
			if ( ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_account_keep' ) ) {
				wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
			}
			self::keep( $uid );
			Quest_Profiles::notice( 'success', __( 'Welcome back. Your account stays open.', 'quest-core' ) );
			wp_safe_redirect( Quest_Profiles::edit_url() );
			exit;
		}
		$date = self::date( $uid );
		nocache_headers();
		status_header( 403 );
		include QUEST_CORE_DIR . 'templates/closing-page.php';
		exit;
	}

	private static function refusal(): string {
		return __( 'Your account is closing. Sign in again to keep it.', 'quest-core' );
	}

	public static function gate_ajax(): void {
		if ( ! self::is_closing( get_current_user_id() ) ) {
			return;
		}
		if ( wp_doing_ajax() ) {
			wp_send_json_error( array( 'message' => self::refusal() ), 403 );
		}
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}

	public static function gate_rest( $result ) {
		if ( ! is_wp_error( $result ) && self::is_closing( get_current_user_id() ) ) {
			return new WP_Error( 'quest_closing', self::refusal(), array( 'status' => 403 ) );
		}
		return $result;
	}

	public static function gate_comment(): void {
		if ( self::is_closing( get_current_user_id() ) ) {
			wp_die( esc_html( self::refusal() ), '', array( 'response' => 403 ) );
		}
	}

	/** Edit profile › Account. */
	public static function handle_form(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'account_close' !== sanitize_key( wp_unslash( $_POST['quest_action'] ?? '' ) ) || ! is_user_logged_in() ) {
			return;
		}
		if ( ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_account_close' ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}
		$user = wp_get_current_user();
		if ( empty( $_POST['sure'] ) ) {
			$res = new WP_Error( 'quest_close', __( 'Tick the box to confirm that you want to close your account.', 'quest-core' ) );
		} elseif ( ! wp_check_password( (string) wp_unslash( $_POST['password'] ?? '' ), $user->user_pass, $user->ID ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- passwords are not sanitized.
			$res = new WP_Error( 'quest_close', __( 'That password isn’t right. Try again.', 'quest-core' ) );
		} else {
			$res = self::start( $user->ID );
		}
		if ( is_wp_error( $res ) ) {
			Quest_Profiles::notice( 'error', $res->get_error_message() );
			wp_safe_redirect( Quest_Profiles::edit_url( 'account' ) );
			exit;
		}
		wp_logout();
		wp_safe_redirect( add_query_arg( 'closing', 1, Quest_Accounts::url( 'login' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* wp-admin                                                            */
	/* ------------------------------------------------------------------ */

	/** The member's record: close for someone who asked in writing, or keep. */
	public static function admin_form(): void {
		$id = absint( $_POST['member'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'quest_close_member_' . $id ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'quest-core' ) );
		}
		if ( ! empty( $_POST['keep'] ) ) {
			self::keep( $id );
			$notice = array( 'success', __( 'The account stays open.', 'quest-core' ) );
		} else {
			$res    = self::start( $id, get_current_user_id() );
			$notice = is_wp_error( $res )
				? array( 'error', $res->get_error_message() )
				/* translators: %d: days */
				: array( 'success', sprintf( __( 'The account is closing. It is deleted in %d days, and the member got an email.', 'quest-core' ), self::UNDO_DAYS ) );
		}
		set_transient( 'quest_close_notice_' . get_current_user_id(), $notice, 120 );
		wp_safe_redirect( Quest_Records::member_url( $id ) );
		exit;
	}

	public static function desk_queue( array $queues ): array {
		$items = array();
		foreach ( self::active() as $id => $c ) {
			$why = (int) $c['until'] <= time() ? self::held( $id ) : '';
			if ( '' !== $why ) {
				$items[] = array( 'text' => Quest_Quests::name( $id ) . ' · ' . $why, 'at' => (int) $c['until'], 'url' => Quest_Records::member_url( $id ) );
			}
		}
		$queues['closing'] = array(
			'label' => __( 'Accounts that can’t be deleted yet', 'quest-core' ),
			'help'  => __( 'These members closed their account, but something has to be settled first.', 'quest-core' ),
			'url'   => Quest_Records::url(),
			'items' => $items,
		);
		return $queues;
	}
}
