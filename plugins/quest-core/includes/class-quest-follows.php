<?php
/**
 * Follows: every account (creator, company, Explorer) can follow and unfollow every other one.
 * user meta quest_following = int[] (who I follow); followers are counted in quest_count_followers (badges).
 */

defined( 'ABSPATH' ) || exit;

class Quest_Follows {

	const META = 'quest_following';
	const MAX  = 2000;

	public static function init(): void {
		add_action( 'wp_ajax_quest_follow', array( __CLASS__, 'ajax_toggle' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_form' ), 6 );
	}

	/** @return int[] */
	public static function following( int $user_id ): array {
		$ids = get_user_meta( $user_id, self::META, true );
		return is_array( $ids ) ? array_values( array_unique( array_map( 'intval', $ids ) ) ) : array();
	}

	public static function is_following( int $user_id, int $other ): bool {
		return in_array( $other, self::following( $user_id ), true );
	}

	public static function followers_count( int $user_id ): int {
		return Quest_Badges::count( $user_id, 'followers' );
	}

	/** Every account (creator, company, Explorer) can follow every other one, except itself. */
	public static function can_follow( int $user_id, int $other ): bool {
		return $user_id && $other && $user_id !== $other
			&& '' !== Quest_Accounts::role_of( $user_id )
			&& '' !== Quest_Accounts::role_of( $other );
	}

	/** @return bool|WP_Error the new state (true = following) */
	public static function set( int $user_id, int $other, bool $follow ) {
		if ( ! self::can_follow( $user_id, $other ) ) {
			return new WP_Error( 'quest_follow', __( 'You can\'t follow this account.', 'quest-core' ) );
		}
		$list = self::following( $user_id );
		$has  = in_array( $other, $list, true );
		if ( $follow && ! $has ) {
			if ( count( $list ) >= self::MAX ) {
				return new WP_Error( 'quest_follow', __( 'You follow the most accounts allowed.', 'quest-core' ) );
			}
			$list[] = $other;
			Quest_Badges::bump( $other, 'followers' );
			Quest_Notify::send( $other, 'follow', 0, $user_id );
		} elseif ( ! $follow && $has ) {
			$list = array_values( array_diff( $list, array( $other ) ) );
			Quest_Badges::bump( $other, 'followers', -1 );
		}
		update_user_meta( $user_id, self::META, $list );
		return $follow;
	}

	public static function ajax_toggle(): void {
		check_ajax_referer( 'quest_follow', 'nonce' );
		$uid   = get_current_user_id();
		$other = absint( $_POST['user'] ?? 0 );
		$want  = ! empty( $_POST['follow'] );
		$r     = self::set( $uid, $other, $want );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'following' => $r, 'followers' => self::followers_count( $other ) ) );
	}

	/** No-JavaScript fallback for the profile button. */
	public static function handle_form(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'quest_follow' !== sanitize_key( wp_unslash( $_POST['quest_action'] ?? '' ) ) ) {
			return;
		}
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'quest_follow' ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}
		$other = absint( $_POST['user'] ?? 0 );
		$r     = self::set( get_current_user_id(), $other, ! empty( $_POST['follow'] ) );
		if ( is_wp_error( $r ) ) {
			Quest_Profiles::notice( 'error', $r->get_error_message() );
		}
		wp_safe_redirect( Quest_Profiles::profile_url( $other ) );
		exit;
	}

	/** Follow + Message buttons for a profile header. */
	public static function buttons( int $member_id ): string {
		$uid = get_current_user_id();
		if ( ! self::can_follow( $uid, $member_id ) ) {
			return '';
		}
		$on  = self::is_following( $uid, $member_id );
		$out = '<form method="post" class="q-follow" data-q-follow data-msg="' . esc_attr__( 'Message', 'quest-core' ) . '">'
			. '<input type="hidden" name="quest_action" value="quest_follow">'
			. '<input type="hidden" name="nonce" value="' . esc_attr( wp_create_nonce( 'quest_follow' ) ) . '">'
			. '<input type="hidden" name="user" value="' . (int) $member_id . '">'
			. '<input type="hidden" name="follow" value="' . ( $on ? '' : '1' ) . '">'
			. '<button type="submit" class="q-btn ' . ( $on ? 'q-btn--ghost is-on' : 'q-btn--amber' ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '" data-on="' . esc_attr__( 'Following', 'quest-core' ) . '" data-off="' . esc_attr__( 'Follow', 'quest-core' ) . '">' . ( $on ? esc_html__( 'Following', 'quest-core' ) : esc_html__( 'Follow', 'quest-core' ) ) . '</button>'
			. '</form>';
		if ( Quest_Messages::can_message( $uid, $member_id ) || $on ) {
			$out .= '<button type="button" class="q-btn q-btn--ghost" data-q-chat="' . (int) $member_id . '">' . esc_html__( 'Message', 'quest-core' ) . '</button>';
		}
		return $out;
	}
}
