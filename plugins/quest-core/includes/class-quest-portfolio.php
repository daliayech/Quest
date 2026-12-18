<?php
/**
 * Portfolio pieces: the `portfolio_item` post type.
 *
 * Each piece belongs to one member (post_author) and holds a title,
 * description, an image and/or a video link, an optional external link,
 * and whether it was done outside Quest.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Portfolio {

	const POST_TYPE = 'portfolio_item';
	const MAX_ITEMS = 60;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	public static function register(): void {
		register_post_type( self::POST_TYPE, array(
			'labels'          => array(
				'name'          => __( 'Portfolio', 'quest-core' ),
				'singular_name' => __( 'Portfolio piece', 'quest-core' ),
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => true,
			'menu_icon'       => 'dashicons-format-gallery',
			'supports'        => array( 'title', 'editor', 'author', 'thumbnail' ),
			'capability_type' => 'post',
			'map_meta_cap'    => true,
			'show_in_rest'    => false,
		) );
	}

	/** @return WP_Post[] newest first */
	public static function items( int $user_id ): array {
		return get_posts( array(
			'post_type'      => self::POST_TYPE,
			'author'         => $user_id,
			'post_status'    => 'publish',
			'posts_per_page' => self::MAX_ITEMS,
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );
	}

	public static function create( int $user_id, array $data ): int {
		if ( count( self::items( $user_id ) ) >= self::MAX_ITEMS ) {
			return 0;
		}
		$post_id = wp_insert_post( array(
			'post_type'    => self::POST_TYPE,
			'post_status'  => 'publish',
			'post_author'  => $user_id,
			'post_title'   => $data['title'],
			'post_content' => $data['text'],
		) );
		if ( ! $post_id || is_wp_error( $post_id ) ) {
			return 0;
		}
		if ( $data['image'] ) {
			wp_update_post( array( 'ID' => $data['image'], 'post_parent' => $post_id ) );
			set_post_thumbnail( $post_id, $data['image'] );
		}
		update_post_meta( $post_id, 'quest_video', $data['video'] );
		update_post_meta( $post_id, 'quest_link', $data['link'] );
		update_post_meta( $post_id, 'quest_outside', $data['outside'] ? 1 : 0 );
		return (int) $post_id;
	}

	/** Only the owner can delete their piece; its image goes with it. */
	public static function delete( int $user_id, int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type || (int) $post->post_author !== $user_id ) {
			return;
		}
		$thumb = (int) get_post_thumbnail_id( $post_id );
		if ( $thumb ) {
			wp_delete_attachment( $thumb, true );
		}
		wp_delete_post( $post_id, true );
	}
}
