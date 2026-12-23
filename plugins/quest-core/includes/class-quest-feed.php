<?php
/**
 * Feed: Facebook-style posts with text, a photo or a video, likes, comments and saves.
 *
 * Posts are a private post type (quest_post). Comments use WordPress comments on the post.
 * Likes are a list of user ids in post meta; saved posts are a list of post ids in user meta.
 */

defined( 'ABSPATH' ) || exit;

class Quest_Feed {

	const POST_TYPE   = 'quest_post';
	const MAX_CHARS   = 3000;
	const PAGE_SIZE   = 20;
	const IMAGE_MB    = 8;
	const VIDEO_MB    = 50;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_forms' ), 6 );
		add_action( 'wp_ajax_quest_feed_react', array( __CLASS__, 'ajax_react' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'delete_media' ) );
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( self::PAGE_VAR ) ) );
		add_action( 'template_redirect', array( __CLASS__, 'members_only' ), 1 );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ) );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Community feed: everyone's posts, for signed-in members, /community/ */
	/* ------------------------------------------------------------------ */

	const PAGE_VAR = 'quest_community';

	public static function rewrite(): void {
		add_rewrite_rule( '^community/?$', 'index.php?' . self::PAGE_VAR . '=1', 'top' );
	}

	public static function community_url( array $args = array() ): string {
		return add_query_arg( array_filter( $args ), home_url( '/community/' ) );
	}

	/** The Feed page is for accounts only (Explorers included): visitors go to Log in. */
	public static function members_only(): void {
		if ( get_query_var( self::PAGE_VAR ) && ! is_user_logged_in() ) {
			wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( self::community_url() ), Quest_Accounts::url( 'login' ) ) );
			exit;
		}
	}

	public static function template_include( string $template ): string {
		if ( ! get_query_var( self::PAGE_VAR ) ) {
			return $template;
		}
		status_header( 200 );
		return locate_template( 'quest/community.php' ) ?: QUEST_CORE_DIR . 'templates/community-page.php';
	}

	public static function document_title( string $title ): string {
		return get_query_var( self::PAGE_VAR ) ? __( 'Feed', 'quest-core' ) . ' · ' . get_bloginfo( 'name' ) : $title;
	}

	/**
	 * Everyone's posts, newest first: creators and companies, or one of the two.
	 *
	 * @return array{posts: WP_Post[], total: int}
	 */
	public static function community( string $type = '', int $page = 1 ): array {
		$roles = array( 'creator' => Quest_Roles::CREATOR, 'company' => Quest_Roles::COMPANY );
		$ids   = get_users( array( 'role__in' => isset( $roles[ $type ] ) ? array( $roles[ $type ] ) : array_values( $roles ), 'fields' => 'ID', 'exclude' => Quest_Sanctions::hidden_ids() ) );
		if ( ! $ids ) {
			return array( 'posts' => array(), 'total' => 0 );
		}
		$q = new WP_Query( array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			'author__in'     => array_map( 'intval', $ids ),
			'posts_per_page' => self::PAGE_SIZE,
			'paged'          => max( 1, $page ),
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );
		return array( 'posts' => $q->posts, 'total' => (int) $q->found_posts );
	}

	public static function register(): void {
		register_post_type( self::POST_TYPE, array(
			'labels'          => array(
				'name'          => __( 'Feed posts', 'quest-core' ),
				'singular_name' => __( 'Feed post', 'quest-core' ),
			),
			'public'          => false,
			'show_ui'         => true, // Admins can moderate posts in wp-admin.
			'show_in_menu'    => true,
			'menu_icon'       => 'dashicons-format-status',
			'supports'        => array( 'editor', 'author', 'comments' ),
			'capability_type' => 'post',
			'map_meta_cap'    => true,
			'show_in_rest'    => false,
		) );
	}

	/** Who may write posts: creators and companies (Explorers browse, like and comment). */
	public static function can_post( int $user_id ): bool {
		return in_array( Quest_Accounts::role_of( $user_id ), array( 'creator', 'company' ), true );
	}

	/**
	 * Posts for a profile's Feed tab. The owner sees everyone's newest posts (the network);
	 * visitors see only this member's posts.
	 *
	 * @return WP_Post[]
	 */
	public static function posts_for( int $member_id, bool $owner ): array {
		$args = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => self::PAGE_SIZE,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( ! $owner ) {
			$args['author'] = $member_id;
			return get_posts( $args );
		}
		return get_posts( Quest_Sanctions::without_hidden( $args ) );
	}

	/** @return array{id:int, type:string, url:string}|null The post's photo or video. */
	public static function media( int $post_id ): ?array {
		$id = (int) get_post_meta( $post_id, '_quest_media', true );
		if ( ! $id ) {
			return null;
		}
		$url  = wp_get_attachment_url( $id );
		$mime = (string) get_post_mime_type( $id );
		if ( ! $url ) {
			return null;
		}
		return array( 'id' => $id, 'type' => str_starts_with( $mime, 'video/' ) ? 'video' : 'image', 'url' => (string) $url );
	}

	/** @return int[] */
	public static function likes( int $post_id ): array {
		return array_values( array_filter( array_map( 'intval', (array) get_post_meta( $post_id, '_quest_likes', true ) ) ) ); // no stray 0 from an empty value
	}

	public static function saved( int $user_id ): array {
		return array_values( array_filter( array_map( 'intval', (array) get_user_meta( $user_id, 'quest_saved_posts', true ) ) ) );
	}

	/** Link that opens a post on its author's profile. */
	public static function permalink( WP_Post $post ): string {
		if ( Quest_Solo::is_solo( $post ) ) {
			return Quest_Solo::url( $post->ID ); // Solo quests have their own page.
		}
		return Quest_Profiles::profile_url( (int) $post->post_author ) . '#post-' . $post->ID;
	}

	/* ------------------------------------------------------------------ */
	/* Forms: write, delete, comment                                       */
	/* ------------------------------------------------------------------ */

	public static function handle_forms(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['quest_action'] ) || ! is_user_logged_in() ) {
			return;
		}
		$action  = sanitize_key( wp_unslash( $_POST['quest_action'] ) );
		$actions = array(
			'feed_post'    => 'create',
			'feed_delete'  => 'delete',
			'feed_comment' => 'comment',
		);
		if ( ! isset( $actions[ $action ] ) ) {
			return;
		}
		if ( ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_' . $action ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}
		$user_id = get_current_user_id();
		if ( '' === Quest_Accounts::role_of( $user_id ) ) {
			return;
		}
		$anchor = call_user_func( array( __CLASS__, $actions[ $action ] ), $user_id );

		// A form can name where to go next (deleting a Solo quest from its own page).
		$next = wp_validate_redirect( esc_url_raw( wp_unslash( (string) ( $_POST['back'] ?? '' ) ) ), '' );
		if ( $next ) {
			wp_safe_redirect( $next );
			exit;
		}
		// Back to where the form was sent from (own profile or someone else's), on the Feed tab.
		// wp_get_referer() is empty when the form posts to its own page, so fall back to that page.
		$back = wp_get_referer() ?: home_url( wp_unslash( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ) ) );
		$back = strtok( $back, '#' );
		wp_safe_redirect( $back . '#' . ( $anchor ? $anchor : 'feed' ) );
		exit;
	}

	private static function create( int $user_id ): string {
		if ( ! self::can_post( $user_id ) ) {
			return 'feed';
		}
		$text = trim( sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ) );
		$text = mb_substr( $text, 0, self::MAX_CHARS );

		$media = 0;
		if ( ! empty( $_FILES['media']['name'] ) ) {
			$type  = (string) ( wp_check_filetype( sanitize_file_name( wp_unslash( $_FILES['media']['name'] ) ) )['type'] ?? '' );
			$video = str_starts_with( $type, 'video/' );
			$res   = Quest_Profiles::upload(
				'media',
				$video ? array( 'video/mp4', 'video/webm' ) : array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ),
				$video ? self::VIDEO_MB : self::IMAGE_MB
			);
			if ( is_wp_error( $res ) ) {
				Quest_Profiles::notice( 'error', $res->get_error_message() );
				return 'feed';
			}
			$media = (int) $res;
		}
		if ( '' === $text && ! $media ) {
			Quest_Profiles::notice( 'error', __( 'Write something or add a photo or video first.', 'quest-core' ) );
			return 'feed';
		}

		$post_id = wp_insert_post( array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			'post_author'    => $user_id,
			'post_title'     => wp_trim_words( $text, 8, '…' ),
			'post_content'   => $text,
			'comment_status' => 'open',
		), true );
		if ( is_wp_error( $post_id ) ) {
			Quest_Profiles::notice( 'error', __( 'Your post could not be saved. Please try again.', 'quest-core' ) );
			return 'feed';
		}
		if ( $media ) {
			update_post_meta( $post_id, '_quest_media', $media );
			wp_update_post( array( 'ID' => $media, 'post_parent' => $post_id ) );
		}
		Quest_Profiles::notice( 'success', __( 'Posted to your feed.', 'quest-core' ) );
		return 'post-' . $post_id;
	}

	private static function delete( int $user_id ): string {
		$post = get_post( absint( $_POST['post_id'] ?? 0 ) );
		if ( $post && self::POST_TYPE === $post->post_type && ( (int) $post->post_author === $user_id || current_user_can( 'delete_others_posts' ) ) ) {
			wp_delete_post( $post->ID, true );
			Quest_Profiles::notice( 'success', __( 'Post deleted.', 'quest-core' ) );
		}
		return 'feed';
	}

	private static function comment( int $user_id ): string {
		$post = get_post( absint( $_POST['post_id'] ?? 0 ) );
		$text = trim( sanitize_textarea_field( wp_unslash( $_POST['comment'] ?? '' ) ) );
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status || '' === $text ) {
			return 'feed';
		}
		$user = get_userdata( $user_id );
		Quest_Notify::send( (int) $post->post_author, 'comment', $post->ID, $user_id );
		do_action( 'quest_activity', $user_id, 'comment', (int) $post->post_author, (string) $post->ID, array( 'text' => $text ) );
		wp_insert_comment( array(
			'comment_post_ID'      => $post->ID,
			'user_id'              => $user_id,
			'comment_author'       => $user ? $user->display_name : '',
			'comment_author_email' => $user ? $user->user_email : '',
			'comment_content'      => mb_substr( $text, 0, 1000 ),
			'comment_approved'     => 1,
		) );
		return 'post-' . $post->ID;
	}

	/** Remove a post's photo or video file together with the post. */
	public static function delete_media( int $post_id ): void {
		if ( self::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		$media = (int) get_post_meta( $post_id, '_quest_media', true );
		if ( $media ) {
			wp_delete_attachment( $media, true );
		}
		foreach ( array_map( 'intval', (array) get_post_meta( $post_id, '_q_gallery', true ) ) as $att ) { // Solo quest images.
			if ( $att ) {
				wp_delete_attachment( $att, true );
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* Like and save (no page reload)                                      */
	/* ------------------------------------------------------------------ */

	public static function ajax_react(): void {
		check_ajax_referer( 'quest_feed_react', 'nonce' );
		$user_id = get_current_user_id();
		$post    = get_post( absint( $_POST['post_id'] ?? 0 ) );
		$kind    = sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) );
		$on      = ! empty( $_POST['on'] );
		$is_service = $post && Quest_Services::POST_TYPE === $post->post_type && 'publish' === $post->post_status; // Services can be saved from the Showcase.
		if ( ! $user_id || ! $post || ( self::POST_TYPE !== $post->post_type && ! $is_service ) || ! in_array( $kind, array( 'like', 'save' ), true ) || ( $is_service && 'like' === $kind ) ) {
			wp_send_json_error( null, 400 );
		}
		if ( 'like' === $kind ) {
			$likes = self::likes( $post->ID );
			if ( $on && ! in_array( $user_id, $likes, true ) ) {
				Quest_Notify::send( (int) $post->post_author, 'like', $post->ID, $user_id );
			} elseif ( ! $on && in_array( $user_id, $likes, true ) ) {
				do_action( 'quest_activity', $user_id, 'like', (int) $post->post_author, (string) $post->ID, array( 'off' => 1 ) );
			}
			$likes = $on ? array_values( array_unique( array_merge( $likes, array( $user_id ) ) ) ) : array_values( array_diff( $likes, array( $user_id ) ) );
			update_post_meta( $post->ID, '_quest_likes', $likes );
			if ( Quest_Solo::is_solo( $post ) ) { // "Most liked post" badges count Solo quests.
				Quest_Badges::set_max( (int) $post->post_author, 'best_post_likes', count( $likes ) );
			}
			wp_send_json_success( array( 'count' => count( $likes ) ) );
		}
		$saved = self::saved( $user_id );
		if ( (int) $post->post_author !== $user_id ) {
			do_action( 'quest_activity', $user_id, 'save', (int) $post->post_author, 's' . $post->ID, $on ? array() : array( 'off' => 1 ) );
		}
		$saved = $on ? array_values( array_unique( array_merge( $saved, array( $post->ID ) ) ) ) : array_values( array_diff( $saved, array( $post->ID ) ) );
		update_user_meta( $user_id, 'quest_saved_posts', $saved );
		wp_send_json_success( array( 'saved' => $on ) );
	}
}
