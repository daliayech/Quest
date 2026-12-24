<?php
/**
 * Orders: a buyer (company, Explorer or creator) buys one package of a creator's service.
 *
 * An order is a private post of type quest_order (author = buyer) with:
 *
 *   _o_service   service id
 *   _o_seller    the creator
 *   _o_tier      basic | standard | premium
 *   _o_pkg       the package as it was when ordered {name, desc, price, days, revisions}
 *   _o_title     the service title when ordered
 *   _o_state     unpaid → active → delivered → completed, or cancelled; 'disputed' while a problem
 *                is open (Quest_Order_Problems)
 *   _o_brief     what the buyer sent with the payment
 *   _o_due       delivery date (UTC, Y-m-d H:i:s), set on payment
 *   _o_rev_used  revisions asked for so far
 *   _o_log       list of {by, at, kind (msg|delivery|revision|problem|system), text, files[]}
 *   _o_review    the buyer's scores once given
 *   _o_review_gone  set once those scores were removed: the buyer can't score again
 *   _o_paid      1 once the (test) payment is recorded
 *   _o_paid_at   when, in UTC
 *   _o_clock     when the time to answer a delivery started again, after a problem was solved
 *
 * Until Konnect is connected (step 6) "Pay" is a test payment written as a sample row in Finances.
 * Pages: /orders/ (buying and selling) and /orders/{id}/.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Orders {

	const POST_TYPE    = 'quest_order';
	const QUERY_VAR    = 'quest_order';
	const FEE_PERCENT  = 10;  // Quest's cut, from the spec.
	const AUTO_DAYS    = 3;   // A delivery not answered in 3 days is accepted.
	const MIND_DAYS    = 10;  // Working days a consumer has to change their mind.
	const MAX_TEXT     = 3000;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( self::QUERY_VAR ) ) );
		add_action( 'template_redirect', array( __CLASS__, 'guard' ), 2 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_forms' ), 6 );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ) );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ) );
		add_action( 'quest_daily', array( __CLASS__, 'auto_complete' ) );
		add_action( 'wp_enqueue_scripts', function () {
			if ( absint( get_query_var( self::QUERY_VAR ) ) && function_exists( 'wp_enqueue_script_module' ) ) {
				wp_enqueue_script_module( 'quest-pdf-view', QUEST_CORE_URL . 'assets/js/pdf-view.js', array(), QUEST_CORE_VERSION );
			}
		} );
	}

	public static function register(): void {
		register_post_type( self::POST_TYPE, array(
			'labels'          => array(
				'name'          => __( 'Orders', 'quest-core' ),
				'singular_name' => __( 'Order', 'quest-core' ),
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => 'edit.php?post_type=' . Quest_Services::POST_TYPE,
			'supports'        => array( 'title', 'author' ),
			'capability_type' => 'post',
			'map_meta_cap'    => true,
			'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
			'show_in_rest'    => false,
		) );
	}

	public static function rewrite(): void {
		add_rewrite_rule( '^orders/?$', 'index.php?' . self::QUERY_VAR . '=list', 'top' );
		add_rewrite_rule( '^orders/([0-9]+)/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	public static function url( int $id = 0, array $args = array() ): string {
		return add_query_arg( $args, home_url( $id ? '/orders/' . $id . '/' : '/orders/' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	public static function states(): array {
		return array(
			'unpaid'    => __( 'Waiting for payment', 'quest-core' ),
			'active'    => __( 'In progress', 'quest-core' ),
			'delivered' => __( 'Delivered', 'quest-core' ),
			'disputed'  => __( 'Problem reported', 'quest-core' ),
			'completed' => _x( 'Completed', 'order state', 'quest-core' ),
			'cancelled' => _x( 'Cancelled', 'order state', 'quest-core' ),
		);
	}

	public static function state( int $id ): string {
		return (string) get_post_meta( $id, '_o_state', true );
	}

	public static function buyer( int $id ): int {
		return (int) get_post_field( 'post_author', $id );
	}

	public static function seller( int $id ): int {
		return (int) get_post_meta( $id, '_o_seller', true );
	}

	public static function pkg( int $id ): array {
		$p = get_post_meta( $id, '_o_pkg', true );
		return is_array( $p ) ? $p : array( 'name' => '', 'desc' => '', 'price' => 0, 'days' => 0, 'revisions' => 0 );
	}

	public static function log( int $id ): array {
		$l = get_post_meta( $id, '_o_log', true );
		// Only Quest's own lines: what members wrote stays as they wrote it.
		return is_array( $l ) ? array_map( fn( $e ) => 'system' === ( $e['kind'] ?? '' ) ? array_merge( $e, array( 'text' => Quest_I18n::replay( (string) $e['text'] ) ) ) : $e, $l ) : array();
	}

	public static function revisions_left( int $id ): int {
		$allowed = (int) self::pkg( $id )['revisions'];
		return $allowed < 0 ? 99 : max( 0, $allowed - (int) get_post_meta( $id, '_o_rev_used', true ) );
	}

	public static function is_party( int $id, int $uid ): bool {
		return $uid && ( self::buyer( $id ) === $uid || self::seller( $id ) === $uid );
	}

	/** @return WP_Post[] orders the member buys ('buying') or sells ('selling'). */
	public static function for_member( int $uid, string $side ): array {
		$args = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'private',
			'posts_per_page' => 100,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);
		if ( 'selling' === $side ) {
			$args['meta_key']   = '_o_seller'; // phpcs:ignore WordPress.DB.SlowDBQuery
			$args['meta_value'] = $uid; // phpcs:ignore WordPress.DB.SlowDBQuery
		} else {
			$args['author'] = $uid;
		}
		return get_posts( $args );
	}

	/** Orders waiting on this member: to pay or accept (buyer), to deliver (seller). */
	public static function waiting_count( int $uid ): int {
		$n = 0;
		foreach ( self::for_member( $uid, 'buying' ) as $o ) {
			$n += in_array( self::state( $o->ID ), array( 'unpaid', 'delivered' ), true ) ? 1 : 0;
		}
		foreach ( self::for_member( $uid, 'selling' ) as $o ) {
			$n += 'active' === self::state( $o->ID ) ? 1 : 0;
		}
		return $n;
	}

	/** Whole days left before the due date (negative when late), or null before payment. */
	public static function days_left( int $id ): ?int {
		$due = (string) get_post_meta( $id, '_o_due', true );
		if ( '' === $due ) {
			return null;
		}
		return (int) floor( ( strtotime( $due . ' UTC' ) - time() ) / DAY_IN_SECONDS );
	}

	/* ------------------------------------------------------------------ */
	/* Pages                                                               */
	/* ------------------------------------------------------------------ */

	/** Orders are private: signed-in parties (and staff) only. */
	public static function guard(): void {
		$v = get_query_var( self::QUERY_VAR );
		if ( ! $v ) {
			return;
		}
		$uid = get_current_user_id();
		if ( ! $uid ) {
			wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( 'list' === $v ? self::url() : self::url( absint( $v ) ) ), Quest_Accounts::url( 'login' ) ) );
			exit;
		}
	}

	public static function viewed(): ?WP_Post {
		$id   = absint( get_query_var( self::QUERY_VAR ) );
		$post = $id ? get_post( $id ) : null;
		$uid  = get_current_user_id();
		if ( ! $post || self::POST_TYPE !== $post->post_type || ! ( self::is_party( $id, $uid ) || user_can( $uid, 'manage_options' ) ) ) {
			return null;
		}
		return $post;
	}

	public static function template_include( string $template ): string {
		$v = get_query_var( self::QUERY_VAR );
		if ( ! $v ) {
			return $template;
		}
		if ( 'list' === $v ) {
			status_header( 200 );
			return locate_template( 'quest/orders.php' ) ?: QUEST_CORE_DIR . 'templates/orders-page.php';
		}
		if ( ! self::viewed() ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return get_404_template() ?: $template;
		}
		status_header( 200 );
		$id = self::viewed()->ID;
		if ( ! self::is_party( $id, get_current_user_id() ) ) { // An admin reading along.
			$lines = Quest_Records::order_lines( $id );
			Quest_Read_Log::add( 'order', $id, self::buyer( $id ), self::seller( $id ), count( $lines ), $lines );
		}
		return locate_template( 'quest/order.php' ) ?: QUEST_CORE_DIR . 'templates/order-page.php';
	}

	public static function document_title( string $title ): string {
		$v = get_query_var( self::QUERY_VAR );
		if ( ! $v ) {
			return $title;
		}
		/* translators: %d: order number */
		$name = 'list' === $v ? __( 'Orders', 'quest-core' ) : sprintf( __( 'Order #%d', 'quest-core' ), absint( $v ) );
		return $name . ' · ' . get_bloginfo( 'name' );
	}

	/* ------------------------------------------------------------------ */
	/* Actions                                                             */
	/* ------------------------------------------------------------------ */

	public static function handle_forms(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['quest_action'] ) || ! is_user_logged_in() ) {
			return;
		}
		$action  = sanitize_key( wp_unslash( $_POST['quest_action'] ) );
		$actions = array( 'order_place', 'order_pay', 'order_message', 'order_deliver', 'order_accept', 'order_revision', 'order_cancel', 'order_review', 'order_problem', 'order_solved' );
		if ( ! in_array( $action, $actions, true ) ) {
			return;
		}
		if ( ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_' . $action ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}
		$uid = get_current_user_id();
		if ( 'order_place' === $action ) {
			wp_safe_redirect( self::place( $uid ) );
			exit;
		}
		$id = absint( $_POST['order_id'] ?? 0 );
		if ( self::POST_TYPE !== get_post_type( $id ) || ! self::is_party( $id, $uid ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
		$text = mb_substr( trim( sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ) ), 0, self::MAX_TEXT );
		$res  = self::locked( $id, fn() => match ( $action ) {
			'order_pay'      => self::pay( $id, $uid, $text ),
			'order_message'  => self::message( $id, $uid, $text ),
			'order_deliver'  => self::deliver( $id, $uid, $text ),
			'order_accept'   => self::accept( $id, $uid ),
			'order_revision' => self::revision( $id, $uid, $text ),
			'order_cancel'   => self::cancel( $id, $uid, $text, ! empty( $_POST['personal'] ) ),
			'order_review'   => self::review( $id, $uid, $text ),
			'order_problem'  => Quest_Order_Problems::report( $id, $uid, sanitize_key( wp_unslash( $_POST['topic'] ?? '' ) ), $text ),
			'order_solved'   => Quest_Order_Problems::withdraw( $id, $uid ),
		} );
		if ( is_wp_error( $res ) ) {
			Quest_Profiles::notice( 'error', $res->get_error_message() );
		} elseif ( is_string( $res ) && '' !== $res ) {
			Quest_Profiles::notice( 'success', $res );
		}
		wp_safe_redirect( self::url( $id ) . ( 'order_message' === $action ? '#q-order-log' : '' ) );
		exit;
	}

	/** Run $fn alone for one order, with its data read fresh: two clicks, or a member and staff, never both move the money. */
	public static function locked( int $id, callable $fn ) {
		return Quest_XP::locked( 'order:' . $id, function () use ( $id, $fn ) {
			wp_cache_delete( $id, 'post_meta' );
			return $fn();
		} );
	}

	public static function add_log( int $id, int $by, string $kind, string $text, array $files = array() ): void {
		$log   = array_filter( (array) get_post_meta( $id, '_o_log', true ), 'is_array' ); // As saved, not translated.
		$log[] = array( 'by' => $by, 'at' => current_time( 'mysql', true ), 'kind' => $kind, 'text' => $text, 'files' => array_values( array_map( 'intval', $files ) ) );
		update_post_meta( $id, '_o_log', $log );
		wp_update_post( array( 'ID' => $id ) ); // Bumps "modified" so the list shows it first.
	}

	public static function set_state( int $id, string $state ): void {
		update_post_meta( $id, '_o_state', $state );
	}

	/** Files sent with a message or delivery, from the files[] field. */
	private static function files( int $id ) {
		if ( empty( $_FILES['files']['name'] ) || ! array_filter( (array) $_FILES['files']['name'] ) ) {
			return array();
		}
		return Quest_Quests::upload_many( 'files', 'order', $id );
	}

	/** Service page → new unpaid order for one package. */
	private static function place( int $uid ): string {
		$sid  = absint( $_POST['service_id'] ?? 0 );
		$tier = sanitize_key( wp_unslash( $_POST['tier'] ?? '' ) );
		$pkgs = Quest_Services::is_service( $sid ) ? Quest_Services::packages( $sid ) : array();
		if ( ! isset( $pkgs[ $tier ] ) || ! Quest_Services::can_buy( $sid, $uid ) ) {
			Quest_Profiles::notice( 'error', __( 'This package can\'t be ordered right now.', 'quest-core' ) );
			return $sid ? Quest_Services::url( $sid ) : Quest_Showcase::url();
		}
		$seller = (int) get_post_field( 'post_author', $sid );
		$id     = (int) wp_insert_post( array(
			'post_type'   => self::POST_TYPE,
			'post_status' => 'private',
			'post_author' => $uid,
			'post_title'  => get_the_title( $sid ),
		) );
		if ( ! $id ) {
			Quest_Profiles::notice( 'error', __( 'Your order could not be started. Please try again.', 'quest-core' ) );
			return Quest_Services::url( $sid );
		}
		update_post_meta( $id, '_o_service', $sid );
		update_post_meta( $id, '_o_seller', $seller );
		update_post_meta( $id, '_o_tier', $tier );
		update_post_meta( $id, '_o_pkg', $pkgs[ $tier ] );
		update_post_meta( $id, '_o_title', get_the_title( $sid ) );
		update_post_meta( $id, '_o_rev_used', 0 );
		self::set_state( $id, 'unpaid' );
		/* translators: %s: package name */
		self::add_log( $id, $uid, 'system', sprintf( __( 'Order started: %s package.', 'quest-core' ), $pkgs[ $tier ]['name'] ) );
		return self::url( $id );
	}

	private static function pay( int $id, int $uid, string $brief ) {
		if ( self::buyer( $id ) !== $uid || 'unpaid' !== self::state( $id ) ) {
			return new WP_Error( 'quest_order', __( 'This order is already paid.', 'quest-core' ) );
		}
		if ( mb_strlen( $brief ) < 10 ) {
			return new WP_Error( 'quest_order', __( 'Tell the creator what you need in a sentence or two before paying.', 'quest-core' ) );
		}
		$pkg = self::pkg( $id );
		if ( ! get_post_meta( $id, '_o_paid', true ) ) {
			Quest_Finances::record( array(
				'user_id'         => $uid,
				'type'            => 'quest_payment',
				'amount'          => -(int) $pkg['price'],
				'method'          => 'test',
				'is_sample'       => 1,
				/* translators: %s: service title */
				'description'     => sprintf( __( 'Service order: %s (test payment)', 'quest-core' ), get_post_field( 'post_title', $id ) ),
				'object_type'     => 'order',
				'object_id'       => $id,
				'counterparty_id' => self::seller( $id ),
			) );
			update_post_meta( $id, '_o_paid', 1 );
			update_post_meta( $id, '_o_paid_at', current_time( 'mysql', true ) );
		}
		update_post_meta( $id, '_o_brief', $brief );
		update_post_meta( $id, '_o_due', gmdate( 'Y-m-d H:i:s', time() + (int) $pkg['days'] * DAY_IN_SECONDS ) );
		self::set_state( $id, 'active' );
		/* translators: %s: amount */
		self::add_log( $id, $uid, 'system', sprintf( __( 'Paid %s (test payment). Quest holds the money until the order is complete.', 'quest-core' ), Quest_Finances::money( (int) $pkg['price'] ) ) );
		self::add_log( $id, $uid, 'msg', $brief );
		Quest_Notify::send( self::seller( $id ), 'order_paid', $id, $uid );
		return __( 'Paid. The creator has your brief and the clock has started.', 'quest-core' );
	}

	private static function message( int $id, int $uid, string $text ) {
		if ( 'cancelled' === self::state( $id ) ) {
			return new WP_Error( 'quest_order', __( 'This order is cancelled.', 'quest-core' ) );
		}
		$files = self::files( $id );
		if ( is_wp_error( $files ) ) {
			return $files;
		}
		if ( '' === $text && ! $files ) {
			return new WP_Error( 'quest_order', __( 'Write a message or add a file.', 'quest-core' ) );
		}
		self::add_log( $id, $uid, 'msg', $text, $files );
		Quest_Notify::send( self::buyer( $id ) === $uid ? self::seller( $id ) : self::buyer( $id ), 'order_message', $id, $uid );
		return '';
	}

	private static function deliver( int $id, int $uid, string $text ) {
		if ( self::seller( $id ) !== $uid || 'active' !== self::state( $id ) ) {
			return new WP_Error( 'quest_order', __( 'This order can\'t be delivered now.', 'quest-core' ) );
		}
		$files = self::files( $id );
		if ( is_wp_error( $files ) ) {
			return $files;
		}
		if ( mb_strlen( $text ) < 10 && ! $files ) {
			return new WP_Error( 'quest_order', __( 'Add the files, or a note with a link to the work.', 'quest-core' ) );
		}
		update_post_meta( $id, '_o_delivered_at', current_time( 'mysql', true ) );
		delete_post_meta( $id, '_o_clock' );
		self::set_state( $id, 'delivered' );
		self::add_log( $id, $uid, 'delivery', $text, $files );
		Quest_Notify::send( self::buyer( $id ), 'order_delivered', $id, $uid );
		/* translators: %d: days */
		return sprintf( __( 'Delivered. The buyer has %d days to accept or ask for a revision.', 'quest-core' ), self::AUTO_DAYS );
	}

	private static function accept( int $id, int $uid ) {
		if ( self::buyer( $id ) !== $uid || 'delivered' !== self::state( $id ) ) {
			return new WP_Error( 'quest_order', __( 'There is no delivery to accept.', 'quest-core' ) );
		}
		self::complete( $id, $uid, __( 'Delivery accepted. Order complete.', 'quest-core' ) );
		return __( 'Order complete. Please score the work below.', 'quest-core' );
	}

	/** Delivered → Completed: the creator is paid (test rows), counters go up. $tell: send the usual alerts. */
	public static function complete( int $id, int $by, string $note, bool $tell = true ): void {
		$seller = self::seller( $id );
		$price  = (int) self::pkg( $id )['price'];
		$fee    = (int) round( $price * self::FEE_PERCENT / 100 );
		/* translators: %s: service title */
		$desc = sprintf( __( 'Service order: %s (test)', 'quest-core' ), get_post_field( 'post_title', $id ) );
		Quest_Finances::record( array( 'user_id' => $seller, 'type' => 'quest_earning', 'amount' => $price, 'method' => 'test', 'is_sample' => 1, 'description' => $desc, 'object_type' => 'order', 'object_id' => $id, 'counterparty_id' => self::buyer( $id ) ) );
		Quest_Finances::record( array( 'user_id' => $seller, 'type' => 'platform_fee', 'amount' => -$fee, 'method' => 'test', 'is_sample' => 1, 'description' => $desc, 'object_type' => 'order', 'object_id' => $id ) );
		update_post_meta( $id, '_o_completed_at', current_time( 'mysql', true ) );
		self::set_state( $id, 'completed' );
		self::add_log( $id, $by, 'system', $note );
		if ( $tell ) {
			Quest_Notify::send( $seller, 'order_completed', $id, $by, $by ? array() : array( 'auto' => 1 ) );
			if ( ! $by ) {
				Quest_Notify::send( self::buyer( $id ), 'order_completed', $id, 0, array( 'auto' => 1 ) );
			}
		}
		self::count_sale( $id, 1 );
		do_action( 'quest_order_completed', $id );
	}

	/** Completed orders of the seller, the buyer and the service: up by one, or down when it is undone. */
	private static function count_sale( int $id, int $by ): void {
		Quest_Badges::bump( self::seller( $id ), 'orders_sold', $by );
		Quest_Badges::bump( self::buyer( $id ), 'orders_bought', $by );
		$sid = (int) get_post_meta( $id, '_o_service', true );
		if ( Quest_Services::is_service( $sid ) ) {
			update_post_meta( $sid, '_s_sold', max( 0, (int) get_post_meta( $sid, '_s_sold', true ) + $by ) );
		}
	}

	/** Staff reopen or refund a completed order: the creator's pay goes back to "held", counters go down. */
	public static function undo_complete( int $id ): void {
		$seller = self::seller( $id );
		$price  = (int) self::pkg( $id )['price'];
		$fee    = (int) round( $price * self::FEE_PERCENT / 100 );
		/* translators: %s: service title */
		$desc = sprintf( __( 'Order reopened after a problem: %s (test)', 'quest-core' ), get_post_field( 'post_title', $id ) );
		Quest_Finances::record( array( 'user_id' => $seller, 'type' => 'quest_earning', 'amount' => -$price, 'method' => 'test', 'is_sample' => 1, 'description' => $desc, 'object_type' => 'order', 'object_id' => $id, 'counterparty_id' => self::buyer( $id ) ) );
		Quest_Finances::record( array( 'user_id' => $seller, 'type' => 'platform_fee', 'amount' => $fee, 'method' => 'test', 'is_sample' => 1, 'description' => $desc, 'object_type' => 'order', 'object_id' => $id ) );
		delete_post_meta( $id, '_o_completed_at' );
		self::count_sale( $id, -1 );
	}

	/** The buyer gets the whole price back, and the coins and XP the order paid are taken back. */
	public static function refund( int $id ): void {
		if ( ! get_post_meta( $id, '_o_paid', true ) ) {
			return;
		}
		Quest_Finances::record( array(
			'user_id'     => self::buyer( $id ),
			'type'        => 'refund',
			'amount'      => (int) self::pkg( $id )['price'],
			'method'      => 'test',
			'is_sample'   => 1,
			/* translators: %s: service title */
			'description' => sprintf( __( 'Refund, cancelled order: %s (test)', 'quest-core' ), get_post_field( 'post_title', $id ) ),
			'object_type' => 'order',
			'object_id'   => $id,
		) );
		delete_post_meta( $id, '_o_paid' );
		Quest_XP::revoke( 'order:' . $id, true );
		/** Fires after an order's money goes back to the buyer (coins it paid are taken back). */
		do_action( 'quest_order_refunded', $id );
	}

	private static function revision( int $id, int $uid, string $text ) {
		if ( self::buyer( $id ) !== $uid || 'delivered' !== self::state( $id ) ) {
			return new WP_Error( 'quest_order', __( 'There is no delivery to revise.', 'quest-core' ) );
		}
		if ( self::revisions_left( $id ) < 1 ) {
			return new WP_Error( 'quest_order', __( 'This package has no revisions left. Accept the delivery, or message the creator.', 'quest-core' ) );
		}
		if ( mb_strlen( $text ) < 10 ) {
			return new WP_Error( 'quest_order', __( 'Say what should change in a sentence or two.', 'quest-core' ) );
		}
		update_post_meta( $id, '_o_rev_used', (int) get_post_meta( $id, '_o_rev_used', true ) + 1 );
		// The creator gets at least one more day.
		$due = max( strtotime( (string) get_post_meta( $id, '_o_due', true ) . ' UTC' ), time() + DAY_IN_SECONDS );
		update_post_meta( $id, '_o_due', gmdate( 'Y-m-d H:i:s', $due ) );
		self::set_state( $id, 'active' );
		self::add_log( $id, $uid, 'revision', $text );
		Quest_Notify::send( self::seller( $id ), 'order_revision', $id, $uid );
		return __( 'Revision asked. The creator will deliver again.', 'quest-core' );
	}

	/**
	 * Before payment, either side can cancel. After payment the creator can cancel (and refund) any
	 * time before delivery; the buyer can cancel once the order is late, or when they change their mind.
	 */
	public static function can_cancel( int $id, int $uid ): bool {
		$state = self::state( $id );
		if ( 'unpaid' === $state ) {
			return self::is_party( $id, $uid );
		}
		if ( 'active' !== $state ) {
			return false;
		}
		return self::seller( $id ) === $uid || ( self::buyer( $id ) === $uid && ( self::is_late( $id ) || self::can_change_mind( $id, $uid ) ) );
	}

	public static function is_late( int $id ): bool {
		$left = self::days_left( $id );
		return null !== $left && $left < 0;
	}

	/** Until when a consumer can change their mind (unix time). */
	public static function mind_deadline( int $id ): int {
		$at = (string) get_post_meta( $id, '_o_paid_at', true ) ?: (string) get_post_field( 'post_date_gmt', $id ); // Orders paid before 0.60.0 have no date of their own.
		return Quest_Order_Problems::after_working_days( (int) strtotime( $at . ' UTC' ), self::MIND_DAYS );
	}

	/** The legal right of someone who buys for themselves: until the first delivery, within MIND_DAYS working days. Not for companies. */
	public static function can_change_mind( int $id, int $uid ): bool {
		return 'active' === self::state( $id ) && self::buyer( $id ) === $uid && 'company' !== Quest_Accounts::role_of( $uid )
			&& ! get_post_meta( $id, '_o_delivered_at', true ) && time() <= self::mind_deadline( $id );
	}

	/** @param bool $personal the buyer says they bought for themselves, not for a business */
	public static function cancel( int $id, int $uid, string $reason, bool $personal = false ) {
		if ( ! self::can_cancel( $id, $uid ) ) {
			return new WP_Error( 'quest_order', __( 'This order can\'t be cancelled now.', 'quest-core' ) );
		}
		$mind = 'active' === self::state( $id ) && self::buyer( $id ) === $uid && ! self::is_late( $id );
		if ( $mind && ! $personal ) {
			return new WP_Error( 'quest_order', __( 'Tick the box to confirm that you bought this for yourself. For a business order, message the creator or report a problem.', 'quest-core' ) );
		}
		$reason = trim( (string) preg_replace( '/\s+/u', ' ', $reason ) );
		self::refund( $id );
		self::set_state( $id, 'cancelled' );
		Quest_Notify::send( self::buyer( $id ) === $uid ? self::seller( $id ) : self::buyer( $id ), 'order_cancelled', $id, $uid );
		if ( '' !== $reason ) {
			/* translators: %s: reason */
			$text = sprintf( __( 'Order cancelled: %s', 'quest-core' ), $reason );
		} else {
			$text = $mind ? __( 'Order cancelled: the buyer changed their mind.', 'quest-core' ) : __( 'Order cancelled.', 'quest-core' );
		}
		self::add_log( $id, $uid, 'system', $text );
		return __( 'Order cancelled.', 'quest-core' );
	}

	private static function review( int $id, int $uid, string $text ) {
		if ( self::buyer( $id ) !== $uid || 'completed' !== self::state( $id ) || get_post_meta( $id, '_o_review', true ) || get_post_meta( $id, '_o_review_gone', true ) ) {
			return new WP_Error( 'quest_order', __( 'You can\'t score this order.', 'quest-core' ) );
		}
		$review = array();
		foreach ( array_keys( Quest_Services::stats() ) as $key ) {
			$raw = wp_unslash( $_POST[ 'score_' . $key ] ?? '' );
			if ( '' === $raw || ! ctype_digit( (string) $raw ) || (int) $raw > Quest_Rewards::STAT_MAX ) {
				/* translators: %d: maximum score */
				return new WP_Error( 'quest_order', sprintf( __( 'Give every score as a whole number from 0 to %d.', 'quest-core' ), Quest_Rewards::STAT_MAX ) );
			}
			$review[ $key ] = (int) $raw;
		}
		$scores         = $review;
		$review['text'] = mb_substr( $text, 0, 1000 );
		$review['by']   = $uid;
		$review['at']   = current_time( 'mysql', true );
		$review['tier'] = (string) get_post_meta( $id, '_o_tier', true );
		update_post_meta( $id, '_o_review', $review );
		self::sync_service( $id, $review );
		// Feeds the creator's stats, and pays XP and rank points.
		Quest_Rewards::add_scores( self::seller( $id ), $scores );
		Quest_Notify::send( self::seller( $id ), 'review_order', $id, $uid );
		Quest_XP::pay_order_review( $id, self::seller( $id ), $uid, (int) self::pkg( $id )['price'], $scores );
		Quest_Badges::bump( self::seller( $id ), 'reviews' );
		Quest_Badges::bump( $uid, 'reviews_given' );
		return __( 'Thanks, your scores are posted on the service.', 'quest-core' );
	}

	/** Remove the buyer's scores: off the service, out of the creator's stats and rank. The XP is kept. */
	public static function remove_review( int $id ): bool {
		return (bool) Quest_Disputes::locked( $id, function () use ( $id ) {
			$review = get_post_meta( $id, '_o_review', true );
			if ( ! is_array( $review ) || ! $review ) {
				return false;
			}
			delete_post_meta( $id, '_o_review' );
			update_post_meta( $id, '_o_review_gone', current_time( 'mysql', true ) );
			self::sync_service( $id, null );
			$seller = self::seller( $id );
			Quest_Rewards::remove_scores( $seller, array_intersect_key( $review, Quest_Services::stats() ) );
			Quest_XP::revoke_points( 'order:' . $id );
			Quest_Badges::bump( $seller, 'reviews', -1 );
			Quest_Badges::bump( self::buyer( $id ), 'reviews_given', -1 );
			return true;
		} );
	}

	/** Blank the buyer's comment and keep the scores. */
	public static function hide_text( int $id ): bool {
		return (bool) Quest_Disputes::locked( $id, function () use ( $id ) {
			$review = get_post_meta( $id, '_o_review', true );
			if ( ! is_array( $review ) || ! $review ) {
				return false;
			}
			$review['text']        = '';
			$review['text_hidden'] = 1;
			update_post_meta( $id, '_o_review', $review );
			self::sync_service( $id, $review );
			return true;
		} );
	}

	/** Write an order's review into its service's list, or take it out (null). */
	private static function sync_service( int $id, ?array $review ): void {
		$sid = (int) get_post_meta( $id, '_o_service', true );
		if ( ! Quest_Services::is_service( $sid ) ) {
			return;
		}
		Quest_Disputes::locked( $sid, function () use ( $id, $sid, $review ) {
			$all = Quest_Services::reviews( $sid );
			if ( $review ) {
				$all[ $id ] = $review;
			} else {
				unset( $all[ $id ] );
			}
			update_post_meta( $sid, '_s_reviews', $all );
		} );
		Quest_Showcase::sync( $sid );
	}

	/** Daily: deliveries nobody answered for AUTO_DAYS days are accepted. */
	public static function auto_complete(): void {
		$ids = get_posts( array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'private',
			'posts_per_page' => 200,
			'fields'         => 'ids',
			'meta_key'       => '_o_state', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => 'delivered', // phpcs:ignore WordPress.DB.SlowDBQuery
		) );
		foreach ( $ids as $id ) {
			self::locked( (int) $id, function () use ( $id ) {
				$at = strtotime( ( get_post_meta( $id, '_o_clock', true ) ?: get_post_meta( $id, '_o_delivered_at', true ) ) . ' UTC' );
				if ( 'delivered' === self::state( $id ) && $at && $at < time() - self::AUTO_DAYS * DAY_IN_SECONDS ) {
					/* translators: %d: days */
					self::complete( (int) $id, 0, sprintf( __( 'No answer for %d days, so the delivery was accepted.', 'quest-core' ), self::AUTO_DAYS ) );
				}
			} );
		}
	}
}
