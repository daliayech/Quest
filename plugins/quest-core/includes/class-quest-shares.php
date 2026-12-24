<?php
/**
 * Sharing a post: creators and companies put someone else's feed post or Solo quest on their own
 * feed, with a few words of their own if they like.
 *
 * A share is a feed post whose meta _quest_shared holds the original's id, so it has its own likes
 * and comments and shows the original inside it. Sharing a share shares the original. The original
 * keeps the list of members sharing it (_quest_shares): each member shares a post once.
 * When the original is deleted or its author hidden, the share stays and says so.
 *
 * Visitors, Explorers (who don't write posts) and the author get the link instead.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Shares {

	const META      = '_quest_shared';
	const LIST_META = '_quest_shares';
	const MAX_CHARS = 1000;

	public static function init(): void {
		add_action( 'wp_ajax_quest_share', array( __CLASS__, 'ajax_share' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_dialog' ), 7 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ) );
		add_action( 'trashed_post', array( __CLASS__, 'forget' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'remember' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	public static function is_share( int $post_id ): bool {
		return (int) get_post_meta( $post_id, self::META, true ) > 0;
	}

	/** The post everyone sees when this one is shared: itself, or what it shares. Null when it can't be seen. */
	public static function original( int $post_id ): ?WP_Post {
		$post = get_post( (int) get_post_meta( $post_id, self::META, true ) ?: $post_id );
		if ( ! $post || Quest_Feed::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}
		$author = (int) $post->post_author;
		return get_userdata( $author ) && ! Quest_Sanctions::is_hidden( $author ) ? $post : null;
	}

	/** @return int[] members sharing this post */
	public static function sharers( int $post_id ): array {
		return array_values( array_filter( array_map( 'intval', (array) get_post_meta( $post_id, self::LIST_META, true ) ) ) );
	}

	/** This member's share of a post, if any. */
	public static function find( int $user_id, int $original ): ?WP_Post {
		$found = get_posts( array( 'post_type' => Quest_Feed::POST_TYPE, 'post_status' => 'publish', 'author' => $user_id, 'posts_per_page' => 1, 'meta_key' => self::META, 'meta_value' => $original ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		return $found[0] ?? null;
	}

	/** Shared less than a day ago: deleting it now takes the mission's coins back. */
	public static function is_fresh( WP_Post $post ): bool {
		return self::is_share( $post->ID ) && time() - (int) get_post_time( 'U', true, $post ) < DAY_IN_SECONDS;
	}

	/* ------------------------------------------------------------------ */
	/* Sharing                                                             */
	/* ------------------------------------------------------------------ */

	/** @return int|WP_Error the new post */
	public static function share( int $user_id, int $post_id, string $text ) {
		if ( ! Quest_Feed::can_post( $user_id ) ) {
			return new WP_Error( 'quest_share', __( 'Only creators and companies can share on the Feed.', 'quest-core' ) );
		}
		$post = self::original( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'quest_share', __( 'This post isn’t available any more.', 'quest-core' ) );
		}
		if ( (int) $post->post_author === $user_id ) {
			return new WP_Error( 'quest_share', __( 'This is your own post: it is already on your feed.', 'quest-core' ) );
		}
		$text  = mb_substr( trim( $text ), 0, self::MAX_CHARS );
		$share = Quest_XP::locked( 'share:' . $user_id, function () use ( $user_id, $post, $text ) {
			if ( self::find( $user_id, $post->ID ) ) {
				return new WP_Error( 'quest_share', __( 'You already shared this post.', 'quest-core' ) );
			}
			$id = wp_insert_post( wp_slash( array(
				'post_type'      => Quest_Feed::POST_TYPE,
				'post_status'    => 'publish',
				'post_author'    => $user_id,
				'post_title'     => wp_trim_words( $text, 8, '…' ),
				'post_content'   => $text,
				'comment_status' => 'open',
				'meta_input'     => array( self::META => $post->ID ),
			) ), true );
			return is_wp_error( $id ) ? new WP_Error( 'quest_share', __( 'Your post could not be saved. Please try again.', 'quest-core' ) ) : (int) $id;
		} );
		if ( is_wp_error( $share ) || ! $share ) {
			return $share ?: new WP_Error( 'quest_share', __( 'Your post could not be saved. Please try again.', 'quest-core' ) );
		}
		self::remember( $share );
		Quest_Notify::send( (int) $post->post_author, 'share', $post->ID, $user_id );
		do_action( 'quest_activity', $user_id, 'share', (int) $post->post_author, (string) $post->ID, array( 'object_type' => 'share', 'object_id' => $share ) );
		return $share;
	}

	public static function ajax_share(): void {
		check_ajax_referer( 'quest_share', 'nonce' );
		$post_id = absint( $_POST['post_id'] ?? 0 );
		$share   = self::share( get_current_user_id(), $post_id, sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ) );
		if ( is_wp_error( $share ) ) {
			wp_send_json_error( array( 'message' => $share->get_error_message() ), 400 );
		}
		$original = (int) get_post_meta( $share, self::META, true );
		wp_send_json_success( array( 'id' => $original, 'count' => count( self::sharers( $original ) ), 'url' => Quest_Feed::permalink( get_post( $share ) ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* The original's list of sharers                                      */
	/* ------------------------------------------------------------------ */

	private static function relist( int $share, bool $on ): void {
		$original = (int) get_post_meta( $share, self::META, true );
		if ( ! $original || Quest_Feed::POST_TYPE !== get_post_type( $original ) ) {
			return;
		}
		$who  = array( (int) get_post_field( 'post_author', $share ) );
		$list = array_values( array_diff( self::sharers( $original ), $who ) );
		update_post_meta( $original, self::LIST_META, $on ? array_merge( $list, $who ) : $list );
	}

	public static function remember( $post_id ): void {
		self::relist( (int) $post_id, true );
	}

	public static function forget( $post_id ): void {
		self::relist( (int) $post_id, false );
	}

	/** A share is deleted. Its author doing so within a day gives back the coins it earned. */
	public static function on_delete( $post_id ): void {
		$post = get_post( (int) $post_id );
		if ( ! $post || ! self::is_share( $post->ID ) ) {
			return;
		}
		self::forget( $post->ID );
		if ( (int) $post->post_author === get_current_user_id() && self::is_fresh( $post ) ) {
			do_action( 'quest_share_undone', $post->ID );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Button and pop-up                                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * The Share button under a post. It opens the pop-up for members who can share this post on their
	 * feed; for everyone else it shares or copies the link. Empty when a share's original is gone.
	 */
	public static function button( int $post_id, string $url = '' ): string {
		$post = self::original( $post_id );
		if ( ! $post ) {
			return '';
		}
		$uid    = get_current_user_id();
		$author = (int) $post->post_author;
		$name   = get_the_author_meta( 'display_name', $author );
		$list   = self::sharers( $post->ID );
		$feed   = $uid && $uid !== $author && Quest_Feed::can_post( $uid );
		$url    = '' !== $url && $post->ID === $post_id ? $url : Quest_Feed::permalink( $post );
		$mine   = $feed && in_array( $uid, $list, true ) ? self::find( $uid, $post->ID ) : null;
		return '<button type="button" class="q-react" data-q-react="share" data-id="' . $post->ID . '" data-url="' . esc_url( $url ) . '"'
			. ' data-title="' . esc_attr( Quest_Solo::is_solo( $post ) ? Quest_Solo::title( $post->ID ) : $name ) . '" data-done="' . esc_attr__( 'Link copied', 'quest-core' ) . '"'
			/* translators: %s: member's name */
			. ( $feed ? ' aria-haspopup="dialog" data-share-feed data-by="' . esc_attr( sprintf( __( 'Post by %s', 'quest-core' ), $name ) ) . '"' . ( $mine ? ' data-shared="' . esc_url( Quest_Feed::permalink( $mine ) ) . '"' : '' ) : '' ) . '>'
			. '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4l6 6-6 6M20 10H9a5 5 0 0 0-5 5v5"/></svg>'
			. '<span data-share-label>' . esc_html__( 'Share', 'quest-core' ) . '</span>'
			. '<span class="q-num" data-n-share' . ( $list ? '' : ' hidden' ) . '>' . esc_html( number_format_i18n( count( $list ) ) ) . '</span>'
			. '</button>';
	}

	/** One pop-up for the whole page; the theme's main.js fills in which post is being shared. */
	public static function render_dialog(): void {
		$uid = get_current_user_id();
		if ( $uid && Quest_Feed::can_post( $uid ) ) {
			include QUEST_CORE_DIR . 'templates/partials/share-dialog.php';
		}
	}
}
