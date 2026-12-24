<?php
/**
 * Taking reviews back, and disputes about unfair reviews.
 *
 * Take back: whoever wrote a review can remove it (Co-op, Solo, Showcase order).
 * Dispute: the member a review is about asks the Quest team to look at it. Staff decide in
 * wp-admin › Quest Disputes: keep the review, hide only its comment, or remove it.
 *
 * What a removed review undoes: its scores leave the averages and its rank points are reversed.
 * XP for finished paid work (Co-op, orders) is kept, so nobody can take a creator's XP away by
 * taking a review back. A Solo review its writer removes takes its small XP with it; one removed
 * by staff does not.
 *
 * A review is named by kind + object + party:
 *   coop_creator  quest, creator   the company's review of a creator
 *   coop_company  quest, creator   that creator's rating of the company
 *   solo          post, reviewer   a review of a Solo quest
 *   order         order, 0         the buyer's scores on a Showcase order
 * The modules that own the reviews remove them; this class only routes, records and tells people.
 *
 * Disputes are rows in {prefix}quest_disputes, each with a copy of the review as it was.
 * Status: open, kept, hidden (comment only), removed, gone (the writer took it back, or the
 * work was deleted).
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Disputes {

	const DB_VERSION = '1';
	const KINDS      = array( 'coop_creator', 'coop_company', 'solo', 'order' );
	const MIN_REASON = 20;
	const MAX_REASON = 1000;
	const PER_PAGE   = 50;

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'quest_disputes';
	}

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'handle_forms' ), 6 );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_quest_dispute_decide', array( __CLASS__, 'admin_decide' ) );
		add_action( 'wp_trash_post', array( __CLASS__, 'close_for_post' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'close_for_post' ) );
	}

	public static function install(): void {
		global $wpdb;
		if ( get_option( 'quest_disputes_db' ) === self::DB_VERSION && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', self::table() ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			kind varchar(20) NOT NULL,
			object_id bigint(20) unsigned NOT NULL,
			party bigint(20) unsigned NOT NULL DEFAULT 0,
			writer bigint(20) unsigned NOT NULL,
			subject bigint(20) unsigned NOT NULL,
			review_at varchar(20) NOT NULL DEFAULT '',
			review text NULL,
			reason text NULL,
			status varchar(20) NOT NULL DEFAULT 'open',
			note text NULL,
			decided_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			decided_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY review_key (kind,object_id,party),
			KEY queue (status,id)
		) $charset;" );
		update_option( 'quest_disputes_db', self::DB_VERSION );
	}

	/** Account types that can dispute a review about them. */
	public static function roles(): array {
		return (array) apply_filters( 'quest_dispute_roles', array( 'creator', 'company' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * One review, the same shape for every kind, or null when there is none.
	 *
	 * @return array{writer:int, subject:int, scores:array<string,int>, text:string, at:string, shown:bool, hidden:bool}|null
	 */
	public static function review( string $kind, int $object, int $party ): ?array {
		switch ( $kind ) {
			case 'coop_creator':
			case 'coop_company':
				if ( ! Quest_Quests::get( $object ) ) {
					return null;
				}
				$by_company = 'coop_creator' === $kind;
				$r          = ( $by_company ? Quest_Coop_Reviews::of_creators( $object ) : Quest_Coop_Reviews::of_company( $object ) )[ $party ] ?? null;
				$company    = Quest_Quests::company( $object );
				$writer     = $by_company ? $company : $party;
				$subject    = $by_company ? $party : $company;
				$scores     = (array) ( $r['scores'] ?? array() );
				$shown      = Quest_Coop_Reviews::is_shown( $object, $party );
				break;
			case 'solo':
				if ( ! Quest_Solo::is_solo( $object ) ) {
					return null;
				}
				$r       = Quest_Solo::reviews( $object )[ $party ] ?? null;
				$writer  = $party;
				$subject = (int) get_post_field( 'post_author', $object );
				$scores  = array_intersect_key( (array) $r, Quest_Solo::stats() );
				$shown   = true;
				break;
			case 'order':
				if ( Quest_Orders::POST_TYPE !== get_post_type( $object ) || $party ) {
					return null;
				}
				$r       = get_post_meta( $object, '_o_review', true );
				$writer  = Quest_Orders::buyer( $object );
				$subject = Quest_Orders::seller( $object );
				$scores  = is_array( $r ) ? array_intersect_key( $r, Quest_Services::stats() ) : array();
				$shown   = true;
				break;
			default:
				return null;
		}
		if ( ! is_array( $r ) || ! $r ) {
			return null;
		}
		return array(
			'writer'  => $writer,
			'subject' => $subject,
			'scores'  => array_map( 'intval', $scores ),
			'text'    => trim( (string) ( $r['text'] ?? '' ) ),
			'at'      => (string) ( $r['at'] ?? '' ),
			'shown'   => $shown,
			'hidden'  => ! empty( $r['text_hidden'] ),
		);
	}

	/** Labels of the scores a kind of review holds. */
	public static function labels( string $kind ): array {
		return match ( $kind ) {
			'coop_creator' => Quest_Rewards::stat_keys( 'creator' ),
			'coop_company' => Quest_Rewards::stat_keys( 'company' ),
			'order'        => Quest_Services::stats(),
			default        => Quest_Solo::stats(),
		};
	}

	public static function kind_label( string $kind ): string {
		return match ( $kind ) {
			'coop_creator' => __( 'Co-op review of a creator', 'quest-core' ),
			'coop_company' => __( 'Co-op rating of a company', 'quest-core' ),
			'order'        => __( 'Showcase order', 'quest-core' ),
			default        => __( 'Solo quest review', 'quest-core' ),
		};
	}

	public static function object_title( string $kind, int $object ): string {
		return 'solo' === $kind ? Quest_Solo::title( $object ) : (string) get_post_field( 'post_title', $object );
	}

	/** The page a review is on. */
	public static function object_url( string $kind, int $object ): string {
		return match ( $kind ) {
			'solo'  => Quest_Solo::url( $object ) . '#reviews',
			'order' => Quest_Orders::url( $object ),
			default => Quest_Quests::url( $object ) . '#reviews',
		};
	}

	/** The dispute about this version of a review (a Solo review edited since can be disputed again), or an open one. */
	public static function find( string $kind, int $object, int $party, string $review_at ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( // phpcs:ignore WordPress.DB
			'SELECT * FROM ' . self::table() . " WHERE kind = %s AND object_id = %d AND party = %d AND ( status = 'open' OR ( review_at = %s AND status <> 'gone' ) ) ORDER BY id DESC LIMIT 1",
			$kind,
			$object,
			$party,
			$review_at
		) );
		return $row ?: null;
	}

	public static function can_dispute( ?array $review, int $user_id ): bool {
		return $review && $user_id && $review['shown'] && $review['subject'] === $user_id && $review['writer'] !== $user_id
			&& in_array( Quest_Accounts::role_of( $user_id ), self::roles(), true );
	}

	/** Run $fn alone for one quest, order or post, with its meta read fresh. */
	public static function locked( int $object, callable $fn ) {
		return Quest_XP::locked( 'reviews:' . $object, function () use ( $object, $fn ) {
			wp_cache_delete( $object, 'post_meta' );
			return $fn();
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Actions                                                             */
	/* ------------------------------------------------------------------ */

	/** Remove a review through the module that owns it. False when there was nothing to remove. */
	private static function remove( string $kind, int $object, int $party, bool $by_staff ): bool {
		return match ( $kind ) {
			'coop_creator', 'coop_company' => Quest_Coop_Reviews::remove_review( $object, $party, $kind ),
			'solo'                         => Quest_Solo::remove_review( $object, $party, $by_staff ),
			'order'                        => Quest_Orders::remove_review( $object ),
			default                        => false,
		};
	}

	private static function hide_text( string $kind, int $object, int $party ): bool {
		return match ( $kind ) {
			'coop_creator', 'coop_company' => Quest_Coop_Reviews::hide_text( $object, $party, $kind ),
			'solo'                         => Quest_Solo::hide_text( $object, $party ),
			'order'                        => Quest_Orders::hide_text( $object ),
			default                        => false,
		};
	}

	/** The writer takes their own review back. @return true|WP_Error */
	public static function take_back( string $kind, int $object, int $party, int $user_id ) {
		$review = self::review( $kind, $object, $party );
		if ( ! $review || ! $user_id || $review['writer'] !== $user_id ) {
			return new WP_Error( 'quest_review', __( 'You can only take back a review you wrote.', 'quest-core' ) );
		}
		if ( ! self::remove( $kind, $object, $party, false ) ) {
			return new WP_Error( 'quest_review', __( 'This review was already removed.', 'quest-core' ) );
		}
		self::close( $kind, $object, $party );
		if ( $review['shown'] ) {
			Quest_Notify::send( $review['subject'], 'review_taken_back', $object, $user_id );
		}
		return true;
	}

	/** The member a review is about asks staff to look at it. @return true|WP_Error */
	public static function open( string $kind, int $object, int $party, int $user_id, string $reason ) {
		$review = self::review( $kind, $object, $party );
		if ( ! self::can_dispute( $review, $user_id ) ) {
			return new WP_Error( 'quest_dispute', __( 'You can only dispute a review about you.', 'quest-core' ) );
		}
		$reason = trim( $reason );
		if ( mb_strlen( $reason ) < self::MIN_REASON ) {
			/* translators: %d: number of characters */
			return new WP_Error( 'quest_dispute', sprintf( __( 'Explain why the review is unfair in at least %d characters, so the Quest team can decide.', 'quest-core' ), self::MIN_REASON ) );
		}
		$made = self::locked( $object, function () use ( $kind, $object, $party, $review, $reason ) {
			global $wpdb;
			if ( self::find( $kind, $object, $party, $review['at'] ) ) {
				return false;
			}
			return (bool) $wpdb->insert( self::table(), array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				'kind'       => $kind,
				'object_id'  => $object,
				'party'      => $party,
				'writer'     => $review['writer'],
				'subject'    => $review['subject'],
				'review_at'  => $review['at'],
				'review'     => wp_json_encode( array( 'scores' => $review['scores'], 'text' => $review['text'] ) ),
				'reason'     => mb_substr( $reason, 0, self::MAX_REASON ),
				'status'     => 'open',
				'created_at' => current_time( 'mysql', true ),
			) );
		} );
		if ( ! $made ) {
			return new WP_Error( 'quest_dispute', __( 'This review was already disputed.', 'quest-core' ) );
		}
		Quest_Notify::send( $review['writer'], 'dispute_opened', $object, $user_id );
		return true;
	}

	/** Close open disputes about a review that no longer exists. */
	public static function close( string $kind, int $object, int $party ): void {
		global $wpdb;
		$wpdb->update( self::table(), array( 'status' => 'gone', 'decided_at' => current_time( 'mysql', true ) ), array( 'kind' => $kind, 'object_id' => $object, 'party' => $party, 'status' => 'open' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** A quest, order or Solo quest is deleted: nothing is left to decide. */
	public static function close_for_post( $post_id ): void {
		global $wpdb;
		if ( in_array( get_post_type( $post_id ), array( Quest_Quests::POST_TYPE, Quest_Orders::POST_TYPE, Quest_Feed::POST_TYPE ), true ) ) {
			$wpdb->update( self::table(), array( 'status' => 'gone', 'decided_at' => current_time( 'mysql', true ) ), array( 'object_id' => (int) $post_id, 'status' => 'open' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Staff decision on an open dispute.
	 *
	 * @param string $decision keep, hide or remove
	 * @return string|WP_Error the final status
	 */
	public static function decide( int $id, string $decision, string $note, int $by ) {
		global $wpdb;
		$status = array( 'keep' => 'kept', 'hide' => 'hidden', 'remove' => 'removed' )[ $decision ] ?? '';
		$note   = mb_substr( trim( $note ), 0, 500 );
		$row    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
		if ( ! $row || '' === $status ) {
			return new WP_Error( 'quest_dispute', __( 'This dispute doesn’t exist.', 'quest-core' ) );
		}
		if ( '' === $note ) {
			return new WP_Error( 'quest_dispute', __( 'Write a reason first: both members see it.', 'quest-core' ) );
		}
		// Claim the row first, so two admins can't both decide it.
		$claimed = $wpdb->update( self::table(), array( 'status' => $status, 'note' => $note, 'decided_by' => $by, 'decided_at' => current_time( 'mysql', true ) ), array( 'id' => $id, 'status' => 'open' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $claimed ) {
			return new WP_Error( 'quest_dispute', __( 'This dispute is already closed.', 'quest-core' ) );
		}
		$object = (int) $row->object_id;
		$party  = (int) $row->party;
		$done   = match ( $status ) {
			'removed' => self::remove( $row->kind, $object, $party, true ),
			'hidden'  => self::hide_text( $row->kind, $object, $party ),
			default   => null !== self::review( $row->kind, $object, $party ),
		};
		if ( ! $done ) {
			$wpdb->update( self::table(), array( 'status' => 'gone' ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return new WP_Error( 'quest_dispute', __( 'The review was already gone, so the dispute is closed.', 'quest-core' ) );
		}
		$data = array( 'note' => mb_substr( $note, 0, 300 ) );
		Quest_Notify::send( (int) $row->subject, 'dispute_' . $status, $object, 0, $data );
		Quest_Notify::send( (int) $row->writer, 'disputed_' . $status, $object, 0, $data );
		return $status;
	}

	/* ------------------------------------------------------------------ */
	/* Members: buttons and forms                                          */
	/* ------------------------------------------------------------------ */

	/** Under a review: "Take back" for its writer, "Dispute" (or where the dispute stands) for the member it is about. */
	public static function controls( string $kind, int $object, int $party ): string {
		$uid    = get_current_user_id();
		$review = $uid ? self::review( $kind, $object, $party ) : null;
		if ( ! $review || ! in_array( $uid, array( $review['writer'], $review['subject'] ), true ) ) {
			return '';
		}
		$fields = function ( string $action ) use ( $kind, $object, $party ): string {
			return wp_nonce_field( 'quest_' . $action, '_quest_nonce', true, false )
				. '<input type="hidden" name="quest_action" value="' . esc_attr( $action ) . '">'
				. '<input type="hidden" name="kind" value="' . esc_attr( $kind ) . '">'
				. '<input type="hidden" name="object_id" value="' . $object . '">'
				. '<input type="hidden" name="party" value="' . $party . '">';
		};
		$dispute = self::find( $kind, $object, $party, $review['at'] );
		$out     = '';

		if ( $review['hidden'] ) {
			$out .= '<p class="q-muted q-small">' . esc_html__( 'The Quest team hid the comment of this review.', 'quest-core' ) . '</p>';
		}
		if ( $review['writer'] === $uid ) {
			if ( $dispute && 'open' === $dispute->status ) {
				$out .= '<p class="q-rvact__state">' . esc_html__( 'This review is disputed. The Quest team is looking at it.', 'quest-core' ) . '</p>';
			}
			if ( 'solo' === $kind ) {
				$confirm = __( 'Take this review back? Its scores, comment and XP are removed.', 'quest-core' );
			} elseif ( ! $review['shown'] ) {
				$confirm = __( 'Take this review back? Nobody has seen it yet, so you can write a new one.', 'quest-core' );
			} else {
				$confirm = __( 'Take this review back? Its scores and comment are removed for good, and you can’t write another one here.', 'quest-core' );
			}
			$out .= '<form method="post" data-confirm="' . esc_attr( $confirm ) . '">' . $fields( 'review_take_back' )
				. '<button type="submit" class="q-btn q-btn--small q-btn--ghost">' . esc_html__( 'Take back my review', 'quest-core' ) . '</button></form>';
		} elseif ( $dispute ) {
			$states = array(
				'open'   => __( 'You disputed this review. The Quest team is looking at it.', 'quest-core' ),
				'kept'   => __( 'You disputed this review. The Quest team decided it stays.', 'quest-core' ),
				'hidden' => __( 'You disputed this review. The Quest team hid its comment; the scores stay.', 'quest-core' ),
			);
			if ( isset( $states[ $dispute->status ] ) ) {
				$out .= '<p class="q-rvact__state">' . esc_html( $states[ $dispute->status ] )
					. ( '' !== (string) $dispute->note ? ' <q>' . esc_html( $dispute->note ) . '</q>' : '' ) . '</p>';
			}
		} elseif ( self::can_dispute( $review, $uid ) ) {
			$out .= '<details class="q-rvact__dispute"><summary class="q-btn q-btn--small q-btn--ghost">' . esc_html__( 'Dispute this review', 'quest-core' ) . '</summary>'
				. '<form method="post">' . $fields( 'review_dispute' )
				. '<label class="q-field"><span class="q-field__label">' . esc_html__( 'Why is it unfair?', 'quest-core' ) . '</span>'
				. '<textarea name="reason" rows="4" required minlength="' . self::MIN_REASON . '" maxlength="' . self::MAX_REASON . '" placeholder="' . esc_attr__( 'Say what is wrong and where we can check it, for example a message or a delivery date.', 'quest-core' ) . '"></textarea></label>'
				. '<p class="q-muted q-small">' . esc_html__( 'The Quest team reads this and decides. The reviewer is told you disputed it, but not your reason. You can dispute a review once.', 'quest-core' ) . '</p>'
				. '<button type="submit" class="q-btn q-btn--amber q-btn--small">' . esc_html__( 'Send to the Quest team', 'quest-core' ) . '</button></form></details>';
		}
		return '' === $out ? '' : '<div class="q-rvact">' . $out . '</div>';
	}

	public static function handle_forms(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['quest_action'] ) || ! is_user_logged_in() ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['quest_action'] ) );
		if ( ! in_array( $action, array( 'review_take_back', 'review_dispute' ), true ) ) {
			return;
		}
		if ( ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_' . $action ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}
		$uid    = get_current_user_id();
		$kind   = sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) );
		$object = absint( $_POST['object_id'] ?? 0 );
		$party  = absint( $_POST['party'] ?? 0 );
		if ( ! in_array( $kind, self::KINDS, true ) || '' === Quest_Accounts::role_of( $uid ) ) {
			return;
		}
		if ( 'review_take_back' === $action ) {
			$res  = self::take_back( $kind, $object, $party, $uid );
			$done = __( 'Your review is taken back.', 'quest-core' );
		} else {
			$res  = self::open( $kind, $object, $party, $uid, sanitize_textarea_field( wp_unslash( $_POST['reason'] ?? '' ) ) );
			$done = __( 'Sent. The Quest team will check the review and tell you what it decides.', 'quest-core' );
		}
		Quest_Profiles::notice( is_wp_error( $res ) ? 'error' : 'success', is_wp_error( $res ) ? $res->get_error_message() : $done );
		wp_safe_redirect( self::object_url( $kind, $object ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* wp-admin › Quest Disputes                                           */
	/* ------------------------------------------------------------------ */

	public static function open_count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE status = 'open'" ); // phpcs:ignore WordPress.DB
	}

	/** Reviews by this member that staff hid or removed: helps spot a repeat offender. */
	public static function upheld_against( int $writer ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE writer = %d AND status IN ('hidden','removed')", $writer ) ); // phpcs:ignore WordPress.DB
	}

	/** Disputes this member lost: helps spot someone who disputes everything. */
	public static function lost_by( int $subject ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE subject = %d AND status = 'kept'", $subject ) ); // phpcs:ignore WordPress.DB
	}

	public static function admin_menu(): void {
		$n     = self::open_count() + count( Quest_Order_Problems::open_ids() );
		$title = __( 'Quest Disputes', 'quest-core' ) . ( $n ? ' <span class="awaiting-mod">' . $n . '</span>' : '' );
		add_menu_page( __( 'Quest Disputes', 'quest-core' ), $title, 'manage_options', 'quest-disputes', array( __CLASS__, 'admin_page' ), 'dashicons-flag', 61 );
	}

	/** Reviews | Order problems, at the top of the page. */
	public static function admin_switch( string $now ): void {
		$pages = array(
			'reviews' => array( __( 'Reviews', 'quest-core' ), admin_url( 'admin.php?page=quest-disputes' ), self::open_count() ),
			'orders'  => array( __( 'Order problems', 'quest-core' ), Quest_Order_Problems::admin_url(), count( Quest_Order_Problems::open_ids() ) ),
		);
		$out = array();
		foreach ( $pages as $key => list( $label, $url, $n ) ) {
			$out[] = '<li><a href="' . esc_url( $url ) . '"' . ( $key === $now ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span class="count">(' . esc_html( number_format_i18n( $n ) ) . ')</span></a></li>';
		}
		echo '<ul class="subsubsub" style="float:none;">' . implode( ' | ', $out ) . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
	}

	public static function admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$view = 'closed' === sanitize_key( wp_unslash( $_GET['view'] ?? '' ) ) ? 'closed' : 'open';
		$page = max( 1, absint( $_GET['paged'] ?? 1 ) );
		// phpcs:enable
		$notice = get_transient( 'quest_dispute_notice_' . get_current_user_id() );
		delete_transient( 'quest_dispute_notice_' . get_current_user_id() );
		if ( 'orders' === sanitize_key( wp_unslash( $_GET['what'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
			[ 'ids' => $ids, 'total' => $total ] = Quest_Order_Problems::listed( $view, $page );
			include QUEST_CORE_DIR . 'templates/admin-order-problems.php';
			return;
		}
		$where = 'open' === $view ? "status = 'open'" : "status <> 'open'";
		$order = 'open' === $view ? 'id ASC' : 'decided_at DESC, id DESC'; // Longest wait first.
		$total = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE $where" ); // phpcs:ignore WordPress.DB
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE $where ORDER BY $order LIMIT %d OFFSET %d", self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE ) ) ?: array(); // phpcs:ignore WordPress.DB
		include QUEST_CORE_DIR . 'templates/admin-disputes.php';
	}

	public static function admin_decide(): void {
		$id = absint( $_POST['dispute'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'quest_dispute_' . $id ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'quest-core' ) );
		}
		$res  = self::decide( $id, sanitize_key( wp_unslash( $_POST['decision'] ?? '' ) ), sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ), get_current_user_id() );
		$text = array(
			'kept'    => __( 'The review stays. Both members were told.', 'quest-core' ),
			'hidden'  => __( 'The comment is hidden and the scores stay. Both members were told.', 'quest-core' ),
			'removed' => __( 'The review is removed: its scores and rank points no longer count. Both members were told.', 'quest-core' ),
		);
		set_transient( 'quest_dispute_notice_' . get_current_user_id(), is_wp_error( $res ) ? array( 'error', $res->get_error_message() ) : array( 'success', $text[ $res ] ), 120 );
		wp_safe_redirect( admin_url( 'admin.php?page=quest-disputes' ) );
		exit;
	}
}
