<?php
/**
 * Reports: members flag posts, comments, services, profiles and private messages; staff decide in
 * wp-admin › Quest Reports.
 *
 * What can be reported (kind + object):
 *   post     a feed post or Solo quest   comment  a comment on one
 *   service  a Showcase service          profile  a member (object = user id)
 *   message  a private message the reporter received
 *
 * Each report is a row in {prefix}quest_reports with a copy of what was reported, so deleting it
 * afterwards hides nothing from staff. For a message the copy holds that message and the few
 * before it in the same chat; the whole chat is in Quest Members (Quest_Records). Reports about
 * the same thing are decided together.
 *
 * Decision: dismiss, or act: take the content down, warn or suspend the member, or both.
 * Content goes to the WordPress trash (30 days), so "Put it back" can undo it.
 * The reported member is never told who reported them.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Reports {

	const DB_VERSION  = '1';
	const PER_PAGE    = 30;
	const PER_DAY     = 20;
	const MAX_DETAILS = 1000;
	const CONTEXT     = 10; // messages copied before the reported one

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'quest_reports';
	}

	public static function init(): void {
		add_action( 'wp_ajax_quest_report', array( __CLASS__, 'ajax_report' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_dialog' ), 7 );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_quest_report_decide', array( __CLASS__, 'admin_decide' ) );
		add_action( 'admin_post_quest_report_restore', array( __CLASS__, 'admin_restore' ) );
		add_action( 'admin_post_quest_sanction', array( __CLASS__, 'admin_sanction' ) );
	}

	public static function install(): void {
		global $wpdb;
		if ( get_option( 'quest_reports_db' ) === self::DB_VERSION && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', self::table() ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			kind varchar(20) NOT NULL,
			object_id bigint(20) unsigned NOT NULL,
			subject bigint(20) unsigned NOT NULL,
			reporter bigint(20) unsigned NOT NULL,
			reason varchar(20) NOT NULL,
			details text NULL,
			copy longtext NULL,
			status varchar(20) NOT NULL DEFAULT 'open',
			removed tinyint(1) NOT NULL DEFAULT 0,
			account varchar(20) NOT NULL DEFAULT '',
			note text NULL,
			decided_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			decided_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY target (kind,object_id,status),
			KEY queue (status,id),
			KEY reporter (reporter,created_at),
			KEY subject (subject)
		) $charset;" );
		update_option( 'quest_reports_db', self::DB_VERSION );
	}

	public static function kinds(): array {
		return array(
			'post'    => __( 'Post', 'quest-core' ),
			'comment' => __( 'Comment', 'quest-core' ),
			'service' => __( 'Service', 'quest-core' ),
			'profile' => __( 'Profile', 'quest-core' ),
			'message' => __( 'Private message', 'quest-core' ),
		);
	}

	public static function reasons(): array {
		return array(
			'spam'    => __( 'Spam or a scam', 'quest-core' ),
			'abuse'   => __( 'Harassment, threats or hate', 'quest-core' ),
			'sexual'  => __( 'Sexual or violent content', 'quest-core' ),
			'stolen'  => __( 'Stolen work', 'quest-core' ),
			'fake'    => __( 'Fake account or pretending to be someone', 'quest-core' ),
			'outside' => __( 'Asks to pay outside Quest', 'quest-core' ),
			'other'   => __( 'Something else', 'quest-core' ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* What is reported                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * The thing behind a report, or null when it doesn't exist (any more).
	 *
	 * @return array{subject:int, text:string, media:string, url:string}|null
	 */
	public static function target( string $kind, int $object ): ?array {
		switch ( $kind ) {
			case 'post':
			case 'service':
				$post = get_post( $object );
				$type = 'post' === $kind ? Quest_Feed::POST_TYPE : Quest_Services::POST_TYPE;
				if ( ! $post || $type !== $post->post_type || 'publish' !== $post->post_status ) {
					return null;
				}
				$media = 'post' === $kind ? Quest_Feed::media( $object ) : ( Quest_Services::gallery( $object )[0] ?? null );
				$shared = 'post' === $kind && Quest_Shares::is_share( $object ) ? get_post( (int) get_post_meta( $object, Quest_Shares::META, true ) ) : null;
				$title = 'service' === $kind ? $post->post_title : ( Quest_Solo::is_solo( $post ) ? Quest_Solo::title( $object ) : '' );
				return array(
					'subject' => (int) $post->post_author,
					/* translators: %s: text of the post a member shared */
					'text'    => trim( $title . "\n" . $post->post_content . ( $shared ? "\n" . sprintf( __( 'Shared post: %s', 'quest-core' ), wp_html_excerpt( Quest_Solo::is_solo( $shared ) ? Quest_Solo::title( $shared->ID ) : $shared->post_content, 200, '…' ) ) : '' ) ),
					'media'   => $media ? (string) $media['url'] : '',
					'url'     => 'service' === $kind ? Quest_Services::url( $object ) : Quest_Feed::permalink( $post ),
				);
			case 'comment':
				$c    = get_comment( $object );
				$post = $c ? get_post( (int) $c->comment_post_ID ) : null;
				if ( ! $post || Quest_Feed::POST_TYPE !== $post->post_type || '1' !== (string) $c->comment_approved ) {
					return null;
				}
				return array( 'subject' => (int) $c->user_id, 'text' => (string) $c->comment_content, 'media' => '', 'url' => Quest_Feed::permalink( $post ) );
			case 'profile':
				$user = get_userdata( $object );
				if ( ! $user || '' === Quest_Accounts::role_of( $object ) ) {
					return null;
				}
				return array(
					'subject' => $object,
					'text'    => trim( implode( "\n", array_filter( array( $user->display_name, get_user_meta( $object, 'quest_headline', true ), get_user_meta( $object, 'description', true ) ) ) ) ),
					'media'   => Quest_Profiles::image_url( $object, 'quest_avatar', 'medium' ),
					'url'     => Quest_Profiles::profile_url( $object ),
				);
			case 'message':
				$m = self::message( $object );
				return $m && '' !== $m->body ? array( 'subject' => (int) $m->sender, 'text' => (string) $m->body, 'media' => '', 'url' => '' ) : null;
		}
		return null;
	}

	private static function message( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Quest_Messages::table() . ' WHERE id = %d', $id ) ) ?: null; // phpcs:ignore WordPress.DB
	}

	/** The messages before the reported one in the same chat, oldest first. */
	private static function context( object $m ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB
			'SELECT sender, body, created_at FROM ' . Quest_Messages::table() . ' WHERE id < %d AND ((sender = %d AND recipient = %d) OR (sender = %d AND recipient = %d)) ORDER BY id DESC LIMIT %d',
			$m->id,
			$m->sender,
			$m->recipient,
			$m->recipient,
			$m->sender,
			self::CONTEXT
		), ARRAY_A );
		return array_reverse( $rows ?: array() );
	}

	/** Can this member report this? Not their own things, not staff, and only messages sent to them. */
	public static function can_report( int $user_id, string $kind, int $object, ?array $target = null ): bool {
		$target ??= self::target( $kind, $object );
		if ( ! $target || '' === Quest_Accounts::role_of( $user_id ) || $target['subject'] === $user_id || '' === Quest_Accounts::role_of( $target['subject'] ) ) {
			return false;
		}
		return 'message' !== $kind || (int) self::message( $object )->recipient === $user_id;
	}

	/* ------------------------------------------------------------------ */
	/* Reporting                                                           */
	/* ------------------------------------------------------------------ */

	/** @return true|WP_Error */
	public static function report( int $user_id, string $kind, int $object, string $reason, string $details ) {
		$target  = self::target( $kind, $object );
		$details = mb_substr( trim( $details ), 0, self::MAX_DETAILS );
		if ( ! $target ) {
			return new WP_Error( 'quest_report', __( 'This was already removed.', 'quest-core' ) );
		}
		if ( ! self::can_report( $user_id, $kind, $object, $target ) ) {
			return new WP_Error( 'quest_report', __( 'You can’t report this.', 'quest-core' ) );
		}
		if ( ! isset( self::reasons()[ $reason ] ) ) {
			return new WP_Error( 'quest_report', __( 'Choose what is wrong.', 'quest-core' ) );
		}
		if ( 'other' === $reason && '' === $details ) {
			return new WP_Error( 'quest_report', __( 'Tell us what is wrong in a few words.', 'quest-core' ) );
		}
		$copy = array( 'text' => $target['text'], 'media' => $target['media'] );
		if ( 'message' === $kind ) {
			$copy['before'] = self::context( self::message( $object ) );
		}
		return Quest_XP::locked( 'report:' . $user_id, function () use ( $user_id, $kind, $object, $target, $reason, $details, $copy ) {
			global $wpdb;
			$t = self::table();
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE reporter = %d AND kind = %s AND object_id = %d AND status = 'open' LIMIT 1", $user_id, $kind, $object ) ) ) { // phpcs:ignore WordPress.DB
				return new WP_Error( 'quest_report', __( 'You already reported this. The Quest team is looking at it.', 'quest-core' ) );
			}
			$today = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE reporter = %d AND created_at > %s", $user_id, gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
			if ( $today >= self::PER_DAY ) {
				return new WP_Error( 'quest_report', __( 'You sent many reports today. Try again tomorrow.', 'quest-core' ) );
			}
			$ok = $wpdb->insert( $t, array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				'kind'       => $kind,
				'object_id'  => $object,
				'subject'    => $target['subject'],
				'reporter'   => $user_id,
				'reason'     => $reason,
				'details'    => $details,
				'copy'       => wp_json_encode( $copy ),
				'status'     => 'open',
				'created_at' => current_time( 'mysql', true ),
			) );
			return $ok ? true : new WP_Error( 'quest_report', __( 'Your report could not be saved. Please try again.', 'quest-core' ) );
		} );
	}

	public static function ajax_report(): void {
		check_ajax_referer( 'quest_report', 'nonce' );
		$res = self::report(
			get_current_user_id(),
			sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) ),
			absint( $_POST['object'] ?? 0 ),
			sanitize_key( wp_unslash( $_POST['reason'] ?? '' ) ),
			sanitize_textarea_field( wp_unslash( $_POST['details'] ?? '' ) )
		);
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ), 400 );
		}
		wp_send_json_success();
	}

	/** A flag button that opens the report pop-up. Empty for your own things and for visitors. */
	public static function button( string $kind, int $object, int $subject, string $class = 'q-react', bool $label = false ): string {
		$uid = get_current_user_id();
		if ( ! $uid || ! $subject || $uid === $subject || '' === Quest_Accounts::role_of( $uid ) || '' === Quest_Accounts::role_of( $subject ) ) {
			return '';
		}
		$names = array(
			'post'    => __( 'Report this post', 'quest-core' ),
			'comment' => __( 'Report this comment', 'quest-core' ),
			'service' => __( 'Report this service', 'quest-core' ),
			'profile' => __( 'Report this member', 'quest-core' ),
		);
		return '<button type="button" class="' . esc_attr( $class ) . ' q-report" data-q-report="' . esc_attr( $kind ) . '" data-id="' . $object . '" title="' . esc_attr( $names[ $kind ] ) . '" aria-haspopup="dialog">'
			. '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 21V4M5 4h12l-2.5 4L17 12H5"/></svg>'
			. ( $label ? '<span>' . esc_html( $names[ $kind ] ) . '</span>' : '<span class="screen-reader-text">' . esc_html( $names[ $kind ] ) . '</span>' )
			. '</button>';
	}

	/** One pop-up for the whole page; the theme's JavaScript fills in what is being reported. */
	public static function render_dialog(): void {
		$uid = get_current_user_id();
		if ( $uid && '' !== Quest_Accounts::role_of( $uid ) ) {
			include QUEST_CORE_DIR . 'templates/partials/report-dialog.php';
		}
	}

	/* ------------------------------------------------------------------ */
	/* Deciding                                                            */
	/* ------------------------------------------------------------------ */

	/** Take the content down. False when it was already gone. */
	private static function take_down( string $kind, int $object ): bool {
		if ( ! self::target( $kind, $object ) ) {
			return false;
		}
		switch ( $kind ) {
			case 'post':
			case 'service':
				return (bool) wp_trash_post( $object );
			case 'comment':
				return (bool) wp_trash_comment( $object );
			case 'message':
				global $wpdb;
				return (bool) $wpdb->update( Quest_Messages::table(), array( 'body' => '' ), array( 'id' => $object ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- shown as "removed by the Quest team".
		}
		return false;
	}

	/** Undo take_down(). $text is the message as it was. */
	private static function put_back( string $kind, int $object, string $text ): bool {
		switch ( $kind ) {
			case 'post':
			case 'service':
				if ( 'trash' !== get_post_status( $object ) ) {
					return false;
				}
				$live = fn() => 'publish'; // WordPress would bring it back as a draft.
				add_filter( 'wp_untrash_post_status', $live );
				$ok = (bool) wp_untrash_post( $object );
				remove_filter( 'wp_untrash_post_status', $live );
				return $ok;
			case 'comment':
				return (bool) wp_untrash_comment( $object );
			case 'message':
				global $wpdb;
				return (bool) $wpdb->update( Quest_Messages::table(), array( 'body' => $text ), array( 'id' => $object, 'body' => '' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return false;
	}

	/**
	 * Close every open report about one thing, up to the newest one staff saw on the page.
	 *
	 * @param bool   $remove  take the content down
	 * @param string $account '' (nothing), 'warn', or a suspension length in days ('0' = until lifted)
	 * @return string|WP_Error what happened, for the notice
	 */
	public static function decide( string $kind, int $object, int $upto, bool $dismiss, bool $remove, string $account, string $note, int $by ) {
		global $wpdb;
		$t    = self::table();
		$note = mb_substr( trim( $note ), 0, Quest_Sanctions::MAX_REASON );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE kind = %s AND object_id = %d AND status = 'open' AND id <= %d", $kind, $object, $upto ) ); // phpcs:ignore WordPress.DB
		if ( ! $rows ) {
			return new WP_Error( 'quest_report', __( 'These reports were already handled.', 'quest-core' ) );
		}
		$subject = (int) $rows[0]->subject;
		$remove  = $remove && 'profile' !== $kind;
		if ( $dismiss ) {
			$remove  = false;
			$account = '';
		} else {
			if ( ! $remove && '' === $account ) {
				return new WP_Error( 'quest_report', __( 'Choose what to do: take the content down, warn or suspend the member. If nothing is wrong, use “Nothing wrong”.', 'quest-core' ) );
			}
			if ( '' === $note ) {
				return new WP_Error( 'quest_report', __( 'Write a reason first: the member sees it.', 'quest-core' ) );
			}
			if ( '' !== $account ) {
				$why = Quest_Sanctions::refused( $subject, $note );
				if ( '' !== $why || ( 'warn' !== $account && ! isset( Quest_Sanctions::lengths()[ $account ] ) ) ) {
					return new WP_Error( 'quest_report', $why ?: __( 'Choose how long the suspension lasts.', 'quest-core' ) );
				}
			}
		}

		// Claim the reports first, so two admins can't both punish the same thing.
		$claimed = $wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB
			"UPDATE $t SET status = %s, removed = %d, account = %s, note = %s, decided_by = %d, decided_at = %s WHERE kind = %s AND object_id = %d AND status = 'open' AND id <= %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$dismiss ? 'dismissed' : 'acted',
			$remove ? 1 : 0,
			$account,
			$note,
			$by,
			current_time( 'mysql', true ),
			$kind,
			$object,
			$upto
		) );
		if ( ! $claimed ) {
			return new WP_Error( 'quest_report', __( 'These reports were already handled.', 'quest-core' ) );
		}

		$done = array();
		if ( $remove ) {
			if ( self::take_down( $kind, $object ) ) {
				$done[] = __( 'The content is taken down.', 'quest-core' );
			} else {
				$wpdb->query( $wpdb->prepare( "UPDATE $t SET removed = 0 WHERE kind = %s AND object_id = %d AND status = 'acted' AND id <= %d AND id >= %d", $kind, $object, $upto, min( array_map( fn( $r ) => (int) $r->id, $rows ) ) ) ); // phpcs:ignore WordPress.DB
				$done[] = __( 'The content was already gone.', 'quest-core' );
				$remove = false;
			}
		}
		if ( 'warn' === $account ) {
			Quest_Sanctions::warn( $subject, $note, $by );
			$done[] = __( 'The member is warned.', 'quest-core' );
		} elseif ( '' !== $account ) {
			Quest_Sanctions::suspend( $subject, (int) $account, $note, $by );
			$done[] = __( 'The account is suspended.', 'quest-core' );
		}
		if ( $remove ) {
			Quest_Notify::send( $subject, 'mod_removed', 0, 0, array( 'what' => $kind, 'note' => mb_substr( $note, 0, 300 ) ) );
		}
		foreach ( array_unique( array_map( fn( $r ) => (int) $r->reporter, $rows ) ) as $reporter ) {
			Quest_Notify::send( $reporter, $dismiss ? 'report_dismissed' : 'report_acted', 0, 0, array( 'what' => $kind ) );
		}
		$done[] = __( 'Everyone who reported it was told.', 'quest-core' );
		return $dismiss ? __( 'Closed: nothing wrong. Everyone who reported it was told.', 'quest-core' ) : implode( ' ', $done );
	}

	/** Undo a removal from the Decided tab. @return true|WP_Error */
	public static function restore( int $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d AND removed = 1', $id ) ); // phpcs:ignore WordPress.DB
		if ( ! $row ) {
			return new WP_Error( 'quest_report', __( 'There is nothing to put back.', 'quest-core' ) );
		}
		$copy = json_decode( (string) $row->copy, true );
		if ( ! self::put_back( $row->kind, (int) $row->object_id, (string) ( $copy['text'] ?? '' ) ) ) {
			return new WP_Error( 'quest_report', __( 'It is gone for good: removed content is kept for 30 days.', 'quest-core' ) );
		}
		$wpdb->update( self::table(), array( 'removed' => 0 ), array( 'kind' => $row->kind, 'object_id' => $row->object_id, 'removed' => 1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		Quest_Notify::send( (int) $row->subject, 'mod_restored', 0, 0, array( 'what' => $row->kind ) );
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* wp-admin › Quest Reports                                            */
	/* ------------------------------------------------------------------ */

	/** Things waiting for a decision (several reports about one thing count once). */
	public static function open_count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ( SELECT 1 AS one FROM ' . self::table() . " WHERE status = 'open' GROUP BY kind, object_id ) AS g" ); // phpcs:ignore WordPress.DB
	}

	/** One line per reported thing, most reported first, then the longest wait. */
	public static function waiting( int $limit, int $offset = 0 ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT kind, object_id, MAX(subject) AS subject, COUNT(*) AS n, MIN(created_at) AS first_at, MAX(id) AS upto FROM ' . self::table() . " WHERE status = 'open' GROUP BY kind, object_id ORDER BY n DESC, first_at ASC LIMIT %d OFFSET %d", $limit, $offset ) ) ?: array(); // phpcs:ignore WordPress.DB
	}

	/** The open reports about one thing, oldest first. */
	public static function reports_on( string $kind, int $object ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE kind = %s AND object_id = %d AND status = 'open' ORDER BY id ASC", $kind, $object ) ) ?: array(); // phpcs:ignore WordPress.DB
	}

	/** Reports by this member that staff dismissed: helps spot someone who reports everything. */
	public static function dismissed_by( int $reporter ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE reporter = %d AND status = 'dismissed'", $reporter ) ); // phpcs:ignore WordPress.DB
	}

	/** What was decided, in words. */
	public static function outcome( object $r ): string {
		if ( 'dismissed' === $r->status ) {
			return __( 'Nothing wrong', 'quest-core' );
		}
		$out = array();
		if ( $r->removed ) {
			$out[] = __( 'Content taken down', 'quest-core' );
		}
		if ( 'warn' === $r->account ) {
			$out[] = __( 'Member warned', 'quest-core' );
		} elseif ( '' !== $r->account ) {
			$out[] = (int) $r->account
				/* translators: %d: number of days */
				? sprintf( _n( 'Suspended for %d day', 'Suspended for %d days', (int) $r->account, 'quest-core' ), (int) $r->account )
				: __( 'Suspended until lifted', 'quest-core' );
		}
		return $out ? implode( ', ', $out ) : __( 'Content no longer hidden (put back, or already gone)', 'quest-core' );
	}

	public static function admin_url( array $args = array() ): string {
		return add_query_arg( array( 'page' => 'quest-reports' ) + $args, admin_url( 'admin.php' ) );
	}

	public static function admin_menu(): void {
		$n     = self::open_count() + ( current_user_can( 'manage_options' ) ? count( Quest_Appeals::waiting() ) : 0 );
		$title = __( 'Quest Reports', 'quest-core' ) . ( $n ? ' <span class="awaiting-mod">' . $n . '</span>' : '' );
		add_menu_page( __( 'Quest Reports', 'quest-core' ), $title, 'manage_options', 'quest-reports', array( __CLASS__, 'admin_page' ), 'dashicons-shield', 61 );
	}

	public static function admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$view   = sanitize_key( wp_unslash( $_GET['view'] ?? '' ) );
		$view   = in_array( $view, array( 'closed', 'appeals', 'accounts' ), true ) ? $view : 'open';
		$page   = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$member = absint( $_GET['member'] ?? 0 );
		$search = trim( sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ) );
		// phpcs:enable
		$notice = get_transient( 'quest_report_notice_' . get_current_user_id() );
		delete_transient( 'quest_report_notice_' . get_current_user_id() );
		$from  = ( $page - 1 ) * self::PER_PAGE;
		$total = 0;
		$rows  = array();
		$found = array();
		$closed = array();
		if ( 'open' === $view ) {
			$total = self::open_count();
			$rows  = self::waiting( self::PER_PAGE, $from );
		} elseif ( 'closed' === $view ) {
			$total = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE status <> 'open'" ); // phpcs:ignore WordPress.DB
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE status <> 'open' ORDER BY decided_at DESC, id DESC LIMIT %d OFFSET %d", self::PER_PAGE, $from ) ) ?: array(); // phpcs:ignore WordPress.DB
		} elseif ( 'appeals' === $view ) {
			$total  = Quest_Appeals::closed_count();
			$rows   = 1 === $page ? Quest_Appeals::waiting() : array(); // Always all on the first page.
			$closed = Quest_Appeals::closed( self::PER_PAGE, $from );
		} elseif ( '' !== $search ) {
			$found = get_users( array(
				'role__in'       => array( Quest_Roles::CREATOR, Quest_Roles::COMPANY, Quest_Roles::EXPLORER ),
				'search'         => '*' . $search . '*',
				'search_columns' => array( 'display_name', 'user_nicename', 'user_email' ),
				'number'         => 50,
				'orderby'        => 'display_name',
			) );
		}
		include QUEST_CORE_DIR . 'templates/admin-reports.php';
	}

	/** Remember the result for the next page load, then go there. @param string|WP_Error $res */
	public static function finish( $res, array $args = array() ): void {
		set_transient( 'quest_report_notice_' . get_current_user_id(), is_wp_error( $res ) ? array( 'error', $res->get_error_message() ) : array( 'success', $res ), 120 );
		wp_safe_redirect( self::admin_url( $args ) );
		exit;
	}

	private static function check( string $nonce ): void {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( $nonce ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'quest-core' ) );
		}
	}

	public static function admin_decide(): void {
		$kind   = sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) );
		$object = absint( $_POST['object'] ?? 0 );
		self::check( 'quest_report_' . $kind . '_' . $object );
		self::finish( self::decide(
			$kind,
			$object,
			absint( $_POST['upto'] ?? 0 ),
			'dismiss' === sanitize_key( wp_unslash( $_POST['do'] ?? '' ) ),
			! empty( $_POST['remove'] ),
			sanitize_key( wp_unslash( $_POST['account'] ?? '' ) ),
			sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ),
			get_current_user_id()
		) );
	}

	public static function admin_restore(): void {
		$id = absint( $_POST['report'] ?? 0 );
		self::check( 'quest_report_restore_' . $id );
		$res = self::restore( $id );
		self::finish( is_wp_error( $res ) ? $res : __( 'It is back on the site, and the member was told.', 'quest-core' ), array( 'view' => 'closed' ) );
	}

	/** Accounts tab: warn, suspend or lift without a report. */
	public static function admin_sanction(): void {
		$member = absint( $_POST['member'] ?? 0 );
		self::check( 'quest_sanction_' . $member );
		$do   = sanitize_key( wp_unslash( $_POST['account'] ?? '' ) );
		$note = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );
		$by   = get_current_user_id();
		if ( 'lift' === $do ) {
			$res  = Quest_Sanctions::lift( $member, $by );
			$done = __( 'The suspension is lifted and the member was told.', 'quest-core' );
		} elseif ( 'warn' === $do ) {
			$res  = Quest_Sanctions::warn( $member, $note, $by );
			$done = __( 'The member is warned.', 'quest-core' );
		} elseif ( '' === $do ) {
			$res  = new WP_Error( 'quest_sanction', __( 'Choose a warning or a suspension.', 'quest-core' ) );
			$done = '';
		} else {
			$res  = Quest_Sanctions::suspend( $member, (int) $do, $note, $by );
			$done = __( 'The account is suspended.', 'quest-core' );
		}
		self::finish( is_wp_error( $res ) ? $res : $done, array( 'view' => 'accounts', 'member' => $member ) );
	}
}
