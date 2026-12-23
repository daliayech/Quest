<?php
/**
 * Solo quests: a creator's own work, posted to the feed with a title, a specialty,
 * up to 6 images (or one video), the tools used and an optional link.
 *
 * A Solo quest is a feed post (Quest_Feed::POST_TYPE) with post meta _quest_kind = solo, so
 * likes, comments, saves and shares work exactly like any post. On top of that it has:
 *
 *   _q_title      the quest's title
 *   _q_specialty  specialty term id (from the fixed list)
 *   _q_tools      list of tool names
 *   _q_link       optional link to the full piece
 *   _q_gallery    extra image attachment ids (the first image or the video is _quest_media)
 *   _q_reviews    map reviewer id => {quality, creativity, text, at, role, text_hidden}
 *   _q_rev_barred reviewer ids whose review staff removed or whose comment staff hid: no new review here
 *
 * Each Solo quest has its own page at /solo/{id}/. Other members score it out of 20 on
 * Quality and Creativity. Each first review pays the author a little XP (Quest_XP::pay_solo_review).
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Solo {

	const QUERY_VAR  = 'quest_solo';
	const MAX_IMAGES = 6;
	const MAX_TOOLS  = 12;
	const MAX_TITLE  = 120;
	const MAX_REVIEW = 1000;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( self::QUERY_VAR ) ) );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ) );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_forms' ), 6 );
	}

	public static function rewrite(): void {
		add_rewrite_rule( '^solo/([0-9]+)/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	/** The stats a finished piece can show. Speed, communication and the rest come from Co-op work. */
	public static function stats(): array {
		return array(
			'quality'    => __( 'Quality', 'quest-core' ),
			'creativity' => __( 'Creativity', 'quest-core' ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	public static function is_solo( $post ): bool {
		$post = get_post( $post );
		return $post && Quest_Feed::POST_TYPE === $post->post_type && 'solo' === get_post_meta( $post->ID, '_quest_kind', true );
	}

	/** The Solo quest being viewed on /solo/{id}/, or null. */
	public static function viewed(): ?WP_Post {
		$id   = absint( get_query_var( self::QUERY_VAR ) );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || 'publish' !== $post->post_status || ! self::is_solo( $post ) ) {
			return null;
		}
		return Quest_Sanctions::is_suspended( (int) $post->post_author ) && ! current_user_can( 'manage_options' ) ? null : $post;
	}

	public static function url( int $id ): string {
		return home_url( '/solo/' . $id . '/' );
	}

	public static function title( int $id ): string {
		return (string) get_post_meta( $id, '_q_title', true );
	}

	public static function specialty( int $id ): ?WP_Term {
		$term = get_term( (int) get_post_meta( $id, '_q_specialty', true ), Quest_Specialties::TAXONOMY );
		return $term instanceof WP_Term ? $term : null;
	}

	/** @return string[] */
	public static function tools( int $id ): array {
		$tools = get_post_meta( $id, '_q_tools', true );
		return is_array( $tools ) ? $tools : array();
	}

	public static function link( int $id ): string {
		return (string) get_post_meta( $id, '_q_link', true );
	}

	/** @return array<int, array{id:int, type:string, url:string, full:string}> every image (or the video), first one first. */
	public static function gallery( int $id ): array {
		$out   = array();
		$first = Quest_Feed::media( $id );
		if ( $first ) {
			$out[] = $first + array( 'full' => $first['url'] );
		}
		foreach ( array_map( 'intval', (array) get_post_meta( $id, '_q_gallery', true ) ) as $att ) {
			$url = $att ? wp_get_attachment_image_url( $att, 'large' ) : '';
			if ( $url ) {
				$out[] = array( 'id' => $att, 'type' => 'image', 'url' => (string) $url, 'full' => (string) wp_get_attachment_url( $att ) );
			}
		}
		return $out;
	}

	/** @return array<int, array{quality:int, creativity:int, text:string, at:string, role:string}> reviewer id => review */
	public static function reviews( int $id ): array {
		$reviews = get_post_meta( $id, '_q_reviews', true );
		return is_array( $reviews ) ? $reviews : array();
	}

	/**
	 * Averages out of 20 per stat, and Overall out of 100.
	 *
	 * @return array{count:int, stats:array<string, float>, overall:?int}
	 */
	public static function score( int $id ): array {
		$reviews = self::reviews( $id );
		$stats   = array();
		foreach ( array_keys( self::stats() ) as $key ) {
			$vals          = array_map( fn( $r ) => (int) ( $r[ $key ] ?? 0 ), $reviews );
			$stats[ $key ] = $vals ? round( array_sum( $vals ) / count( $vals ), 1 ) : 0.0;
		}
		return array(
			'count'   => count( $reviews ),
			'stats'   => $stats,
			'overall' => $reviews ? (int) round( array_sum( $stats ) / count( $stats ) / Quest_Rewards::STAT_MAX * 100 ) : null,
		);
	}

	/** @return WP_Post[] a creator's Solo quests, newest first. */
	public static function for_creator( int $user_id, int $limit = 60 ): array {
		return get_posts( array(
			'post_type'      => Quest_Feed::POST_TYPE,
			'post_status'    => 'publish',
			'author'         => $user_id,
			'posts_per_page' => $limit,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'meta_key'       => '_quest_kind', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => 'solo', // phpcs:ignore WordPress.DB.SlowDBQuery
		) );
	}

	/** Creators post Solo quests; everyone else who is a member (not the author) can review them. */
	public static function can_post( int $user_id ): bool {
		return 'creator' === Quest_Accounts::role_of( $user_id ) && user_can( $user_id, 'quest_create_solo' );
	}

	/** @return int[] members who can't review this Solo quest any more, after a staff decision. */
	private static function barred( int $post_id ): array {
		$ids = get_post_meta( $post_id, '_q_rev_barred', true );
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	private static function bar( int $post_id, int $reviewer ): void {
		update_post_meta( $post_id, '_q_rev_barred', array_values( array_unique( array_merge( self::barred( $post_id ), array( $reviewer ) ) ) ) );
	}

	public static function can_review( int $post_id, int $user_id ): bool {
		return $user_id
			&& (int) get_post_field( 'post_author', $post_id ) !== $user_id
			&& user_can( $user_id, 'quest_review_solo' )
			&& ! in_array( $user_id, self::barred( $post_id ), true )
			&& '' !== Quest_Accounts::role_of( $user_id );
	}

	/* ------------------------------------------------------------------ */
	/* Page                                                                */
	/* ------------------------------------------------------------------ */

	public static function template_include( string $template ): string {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return $template;
		}
		if ( ! self::viewed() ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return get_404_template() ?: $template;
		}
		status_header( 200 );
		return locate_template( 'quest/solo.php' ) ?: QUEST_CORE_DIR . 'templates/solo-page.php';
	}

	public static function document_title( string $title ): string {
		$post = get_query_var( self::QUERY_VAR ) ? self::viewed() : null;
		return $post ? self::title( $post->ID ) . ' · ' . get_bloginfo( 'name' ) : $title;
	}

	/* ------------------------------------------------------------------ */
	/* Forms                                                               */
	/* ------------------------------------------------------------------ */

	public static function handle_forms(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['quest_action'] ) || ! is_user_logged_in() ) {
			return;
		}
		$action  = sanitize_key( wp_unslash( $_POST['quest_action'] ) );
		$actions = array(
			'solo_post'          => 'create',
			'solo_review'        => 'review',
			'solo_review_delete' => 'delete_review',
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
		$to = call_user_func( array( __CLASS__, $actions[ $action ] ), $user_id );
		wp_safe_redirect( $to );
		exit;
	}

	/** Remember what was typed when the form comes back with an error. */
	private static function keep_old( int $user_id, array $old ): void {
		set_transient( 'quest_solo_old_' . $user_id, $old, 300 );
	}

	public static function take_old( int $user_id ): array {
		$old = get_transient( 'quest_solo_old_' . $user_id );
		delete_transient( 'quest_solo_old_' . $user_id );
		return is_array( $old ) ? $old : array();
	}

	private static function create( int $user_id ): string {
		$back = Quest_Profiles::profile_url( $user_id ) . '#feed';
		if ( ! self::can_post( $user_id ) ) {
			return $back;
		}

		$title     = mb_substr( trim( sanitize_text_field( wp_unslash( $_POST['solo_title'] ?? '' ) ) ), 0, self::MAX_TITLE );
		$text      = mb_substr( trim( sanitize_textarea_field( wp_unslash( $_POST['solo_text'] ?? '' ) ) ), 0, Quest_Feed::MAX_CHARS );
		$specialty = absint( $_POST['solo_specialty'] ?? 0 );
		$tools_raw = sanitize_text_field( wp_unslash( $_POST['solo_tools'] ?? '' ) );
		$link_raw  = trim( (string) wp_unslash( $_POST['solo_link'] ?? '' ) );
		$link      = '' === $link_raw ? '' : esc_url_raw( preg_match( '#^https?://#i', $link_raw ) ? $link_raw : 'https://' . $link_raw, array( 'http', 'https' ) );
		$old = array( 'title' => $title, 'text' => $text, 'specialty' => $specialty, 'tools' => $tools_raw, 'link' => $link_raw );
		// On an error the pop-up opens again, filled in, with the message inside it. Files must be chosen again.
		$fail = function ( string $message ) use ( $user_id, $old, $back ): string {
			self::keep_old( $user_id, $old + array( 'error' => $message ) );
			return $back;
		};

		$tools = array();
		foreach ( explode( ',', $tools_raw ) as $tool ) {
			$tool = trim( mb_substr( trim( $tool ), 0, 40 ) );
			if ( '' !== $tool && ! in_array( mb_strtolower( $tool ), array_map( 'mb_strtolower', $tools ), true ) ) {
				$tools[] = $tool;
			}
		}

		$errors = array();
		if ( mb_strlen( $title ) < 3 ) {
			$errors[] = __( 'Give your Solo quest a title.', 'quest-core' );
		}
		if ( ! Quest_Specialties::is_type( $specialty, 'specialty' ) ) {
			$errors[] = __( 'Pick the specialty this work shows.', 'quest-core' );
		}
		if ( '' !== $link_raw && '' === $link ) {
			$errors[] = __( 'That link doesn\'t look right. Try something like https://behance.net/your-project', 'quest-core' );
		}
		$files = self::split_files( 'solo_media' );
		if ( ! $files && '' === $link ) {
			$errors[] = __( 'Add at least one image, a video or a link to the work.', 'quest-core' );
		}
		if ( count( $files ) > self::MAX_IMAGES ) {
			/* translators: %d: maximum number of images */
			$errors[] = sprintf( __( 'Add up to %d images.', 'quest-core' ), self::MAX_IMAGES );
		}
		if ( $errors ) {
			return $fail( implode( ' ', $errors ) );
		}

		// Upload: one video, or up to 6 images.
		$uploaded = array();
		$video    = false;
		foreach ( $files as $field ) {
			$type   = (string) ( wp_check_filetype( sanitize_file_name( wp_unslash( $_FILES[ $field ]['name'] ) ) )['type'] ?? '' );
			$is_vid = str_starts_with( $type, 'video/' );
			if ( $is_vid && count( $files ) > 1 ) {
				$res = new WP_Error( 'quest_upload', __( 'A video goes on its own. Post either one video or up to 6 images.', 'quest-core' ) );
			} else {
				$res = Quest_Profiles::upload(
					$field,
					$is_vid ? array( 'video/mp4', 'video/webm' ) : array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ),
					$is_vid ? Quest_Feed::VIDEO_MB : Quest_Feed::IMAGE_MB
				);
			}
			if ( is_wp_error( $res ) ) {
				foreach ( $uploaded as $att ) {
					wp_delete_attachment( $att, true ); // Nothing half-posted.
				}
				return $fail( $res->get_error_message() );
			}
			$video      = $video || $is_vid;
			$uploaded[] = (int) $res;
		}

		$post_id = wp_insert_post( array(
			'post_type'      => Quest_Feed::POST_TYPE,
			'post_status'    => 'publish',
			'post_author'    => $user_id,
			'post_title'     => $title,
			'post_content'   => $text,
			'comment_status' => 'open',
		), true );
		if ( is_wp_error( $post_id ) ) {
			foreach ( $uploaded as $att ) {
				wp_delete_attachment( $att, true );
			}
			return $fail( __( 'Your Solo quest could not be saved. Please try again.', 'quest-core' ) );
		}
		update_post_meta( $post_id, '_quest_kind', 'solo' );
		update_post_meta( $post_id, '_q_title', $title );
		update_post_meta( $post_id, '_q_specialty', $specialty );
		update_post_meta( $post_id, '_q_tools', array_slice( $tools, 0, self::MAX_TOOLS ) );
		update_post_meta( $post_id, '_q_link', $link );
		if ( $uploaded ) {
			update_post_meta( $post_id, '_quest_media', $uploaded[0] );
			update_post_meta( $post_id, '_q_gallery', array_slice( $uploaded, 1 ) );
			foreach ( $uploaded as $att ) {
				wp_update_post( array( 'ID' => $att, 'post_parent' => $post_id ) );
			}
		}
		delete_transient( 'quest_solo_old_' . $user_id );
		Quest_Badges::bump( $user_id, 'solo_posts' );
		do_action( 'quest_solo_posted', $user_id, (int) $post_id );
		Quest_Profiles::notice( 'success', __( 'Solo quest posted. It shows in your feed and in your Quests tab.', 'quest-core' ) );
		return self::url( $post_id ) . '#solo';
	}

	/**
	 * A multiple file field (name[]) arrives as one $_FILES entry of lists. Quest_Profiles::upload()
	 * reads single files, so each one gets its own entry: solo_media_0, solo_media_1, …
	 *
	 * @return string[] the new field names, empty files left out
	 */
	private static function split_files( string $field ): array {
		if ( empty( $_FILES[ $field ]['name'] ) || ! is_array( $_FILES[ $field ]['name'] ) ) {
			return array();
		}
		$out = array();
		foreach ( array_keys( $_FILES[ $field ]['name'] ) as $i ) {
			if ( '' === (string) $_FILES[ $field ]['name'][ $i ] ) {
				continue;
			}
			$key = $field . '_' . (int) $i;
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each file is checked by Quest_Profiles::upload().
			$_FILES[ $key ] = array(
				'name'     => $_FILES[ $field ]['name'][ $i ],
				'type'     => $_FILES[ $field ]['type'][ $i ],
				'tmp_name' => $_FILES[ $field ]['tmp_name'][ $i ],
				'error'    => $_FILES[ $field ]['error'][ $i ],
				'size'     => $_FILES[ $field ]['size'][ $i ],
			);
			$out[] = $key;
		}
		return $out;
	}

	private static function review( int $user_id ): string {
		$post_id = absint( $_POST['post_id'] ?? 0 );
		$post    = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status || ! self::is_solo( $post ) ) {
			return home_url( '/' );
		}
		$back = self::url( $post_id ) . '#review';
		if ( ! self::can_review( $post_id, $user_id ) ) {
			Quest_Profiles::notice( 'error', __( 'You can\'t review this Solo quest.', 'quest-core' ) );
			return $back;
		}
		$review = array();
		foreach ( array_keys( self::stats() ) as $key ) {
			$raw = wp_unslash( $_POST[ 'score_' . $key ] ?? '' );
			if ( '' === $raw || ! ctype_digit( (string) $raw ) || (int) $raw > Quest_Rewards::STAT_MAX ) {
				/* translators: %d: maximum score */
				Quest_Profiles::notice( 'error', sprintf( __( 'Give every score as a whole number from 0 to %d.', 'quest-core' ), Quest_Rewards::STAT_MAX ) );
				return $back;
			}
			$review[ $key ] = (int) $raw;
		}
		$review['text'] = mb_substr( trim( sanitize_textarea_field( wp_unslash( $_POST['review_text'] ?? '' ) ) ), 0, self::MAX_REVIEW );
		$review['at']   = current_time( 'mysql', true );
		$review['role'] = Quest_Accounts::role_of( $user_id );

		$first = Quest_Disputes::locked( $post_id, function () use ( $post_id, $user_id, &$review ) {
			$reviews = self::reviews( $post_id );
			if ( ! empty( $reviews[ $user_id ]['text_hidden'] ) ) { // Staff hid the comment: the scores can change, the comment stays hidden.
				$review['text']        = '';
				$review['text_hidden'] = 1;
			}
			$first               = ! isset( $reviews[ $user_id ] );
			$reviews[ $user_id ] = $review;
			update_post_meta( $post_id, '_q_reviews', $reviews );
			return $first;
		} );
		if ( $first ) { // Counters and XP go up once per reviewer, even when a review is edited later.
			Quest_Badges::bump( (int) $post->post_author, 'solo_reviews' );
			Quest_Badges::bump( $user_id, 'reviews_given' );
			Quest_Notify::send( (int) $post->post_author, 'review_solo', $post_id, $user_id );
			do_action( 'quest_activity', $user_id, 'score', (int) $post->post_author, (string) $post_id, array( 'text' => $review['text'] ) );
			Quest_XP::pay_solo_review( $post_id, $user_id, array_intersect_key( $review, self::stats() ) );
		}
		Quest_Profiles::notice( 'success', $first ? __( 'Thanks, your review is posted.', 'quest-core' ) : __( 'Your review is updated.', 'quest-core' ) );
		return $back;
	}

	private static function delete_review( int $user_id ): string {
		$post_id = absint( $_POST['post_id'] ?? 0 );
		if ( ! self::is_solo( $post_id ) ) {
			return home_url( '/' );
		}
		$who     = current_user_can( 'moderate_comments' ) ? absint( $_POST['reviewer'] ?? $user_id ) : $user_id;
		if ( self::remove_review( $post_id, $who, $who !== $user_id ) ) {
			Quest_Disputes::close( 'solo', $post_id, $who );
			Quest_Profiles::notice( 'success', __( 'Review removed.', 'quest-core' ) );
		}
		return self::url( $post_id ) . '#reviews';
	}

	/**
	 * Remove one member's review. Taken back by its writer, the XP it paid goes too; removed by
	 * staff, the author keeps the XP and the reviewer can't review this work again.
	 */
	public static function remove_review( int $post_id, int $reviewer, bool $by_staff ): bool {
		return (bool) Quest_Disputes::locked( $post_id, function () use ( $post_id, $reviewer, $by_staff ) {
			$reviews = self::reviews( $post_id );
			if ( ! isset( $reviews[ $reviewer ] ) ) {
				return false;
			}
			if ( $by_staff || ! empty( $reviews[ $reviewer ]['text_hidden'] ) ) {
				self::bar( $post_id, $reviewer );
			}
			unset( $reviews[ $reviewer ] );
			update_post_meta( $post_id, '_q_reviews', $reviews );
			$key = 'solo:' . $post_id . ':' . $reviewer;
			$by_staff ? Quest_XP::revoke_points( $key ) : Quest_XP::revoke( $key );
			Quest_Badges::bump( (int) get_post_field( 'post_author', $post_id ), 'solo_reviews', -1 );
			Quest_Badges::bump( $reviewer, 'reviews_given', -1 );
			return true;
		} );
	}

	/** Blank a review's comment and keep its scores. */
	public static function hide_text( int $post_id, int $reviewer ): bool {
		return (bool) Quest_Disputes::locked( $post_id, function () use ( $post_id, $reviewer ) {
			$reviews = self::reviews( $post_id );
			if ( ! isset( $reviews[ $reviewer ] ) ) {
				return false;
			}
			$reviews[ $reviewer ]['text']        = '';
			$reviews[ $reviewer ]['text_hidden'] = 1;
			update_post_meta( $post_id, '_q_reviews', $reviews );
			return true;
		} );
	}
}
