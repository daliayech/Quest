<?php
/**
 * Co-op quests (roadmap step 5a): the data and the lifecycle.
 *
 * A quest is a post of type "quest". The company is its author. Everything else
 * lives in post meta (keys start with _q_):
 *
 *   _q_state       draft | recruiting | funded | active | review | completed | cancelled | disputed
 *   _q_open        1 = open quest on the board, 0 = invite-only
 *   _q_category    top-level specialty category (term id)
 *   _q_deliverables, _q_start (Y-m-d), _q_deadline (Y-m-d), _q_revisions (included), _q_changes (used)
 *   _q_objectives  list of {label, done, by, at}
 *   _q_roles       map role id => {id, title, specialty, pay (millimes), creator, status open|invited|accepted, since}
 *   _q_budget      sum of role pay, in millimes (for the board filters)
 *   _q_member      one row per creator invited or accepted (for "quests I'm on" queries)
 *   _q_files       attachment ids from the quest sheet
 *   _q_log         timeline: list of {at, by, text}
 *   _q_staff_log   more history, same shape, that only admins see (Quest_Records)
 *   _q_dispute     {by, reason, at, from}
 *   _q_submitted_at, _q_completed_at (UTC datetimes)
 *
 * Messages and deliveries are comments of type "quest_msg" on the quest.
 * Trades with counter-offers (5b) and snipes (5c) build on the roles here.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Quests {

	const POST_TYPE   = 'quest';
	const MSG_TYPE    = 'quest_msg';
	const MAX_LOG     = 1000; // events kept per quest
	const MAX_ROLES   = 10;
	const MAX_OBJECTIVES = 20;
	const MAX_FILES_MB = 50;
	const MAX_OBJECTIVE_FILES = 20;
	const MAX_UPLOAD_AT_ONCE  = 5;

	/** States that hold a creator's days on their calendar. */
	const BOOKING_STATES = array( 'recruiting', 'funded', 'active', 'review', 'disputed' );

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'quest_booked_ranges', array( __CLASS__, 'booked_ranges' ), 10, 2 );
		add_filter( 'quest_manage_quests', array( __CLASS__, 'manage_list' ), 10, 2 );
		add_filter( 'quest_profile_active_quests', array( __CLASS__, 'active_for_overview' ), 10, 2 );
		add_filter( 'comments_clauses', array( __CLASS__, 'hide_messages' ), 10, 2 );
		add_filter( 'quest_company_open_quests', array( __CLASS__, 'open_for_company' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( 'quest_board', 'quest_view', 'quest_sheet' ) ) );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ) );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_forms' ), 6 );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( __CLASS__, 'meta_box' ) );
		add_action( 'admin_post_quest_resolve', array( __CLASS__, 'admin_resolve' ) );
		add_action( 'wp_ajax_quest_creator_finder', array( __CLASS__, 'ajax_finder' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/** The PDF reader loads on quest pages, to show PDFs sent by the team. */
	public static function enqueue(): void {
		if ( get_query_var( 'quest_view' ) && function_exists( 'wp_enqueue_script_module' ) ) {
			wp_enqueue_script_module( 'quest-pdf-view', QUEST_CORE_URL . 'assets/js/pdf-view.js', array(), QUEST_CORE_VERSION );
		}
	}

	/** Only the company, the team and the Quest staff can download a quest's files. */
	public static function can_download( int $id, int $user_id ): bool {
		return $user_id && ( self::is_participant( $id, $user_id ) || user_can( $user_id, 'manage_options' ) );
	}

	/**
	 * A sent file shown as it is: images as pictures, videos and audio play in place,
	 * PDFs open in the page reader, anything else as a card with its type and a download button.
	 * $extra is trusted HTML added to the caption (e.g. a Remove button).
	 * Without $download (visitors who didn't work on the quest) there are no Open or Download
	 * buttons, players hide their download option, PDFs show their first page only and files
	 * that can't be shown stay a card. Quest_Files checks the same rules when the file is asked for.
	 */
	public static function file_preview( int $id, string $meta = '', string $extra = '', bool $download = true ): string {
		$url = (string) wp_get_attachment_url( $id );
		if ( ! $url ) {
			return '';
		}
		$path = (string) get_attached_file( $id );
		$name = wp_basename( $path );
		$mime = (string) get_post_mime_type( $id );
		if ( '' === $mime ) { // Files sent before 0.18.0 were saved without a type.
			$mime = (string) wp_check_filetype( $name, self::any_mimes() )['type'];
		}
		$ext  = strtoupper( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		$size = file_exists( $path ) ? size_format( (int) filesize( $path ) ) : '';
		$open = $download && 'application/pdf' === $mime ? '<a class="q-btn q-btn--ghost q-btn--small" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html_x( 'Open', 'button', 'quest-core' ) . '</a>' : '';
		$cap  = '<figcaption class="q-file__cap"><span class="q-file__name">' . esc_html( $name ) . '</span><span class="q-muted q-small">' . esc_html( implode( ' · ', array_filter( array( $meta, $size ) ) ) ) . '</span>'
			. $open . ( $download ? '<a class="q-btn q-btn--ghost q-btn--small" href="' . esc_url( $url ) . '" download>' . esc_html__( 'Download', 'quest-core' ) . '</a>' : '' ) . $extra . '</figcaption>';
		$guard = $download ? '' : ' oncontextmenu="return false" draggable="false"';

		if ( in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'image/bmp' ), true ) ) {
			$src = (string) ( wp_get_attachment_image_url( $id, 'large' ) ?: $url );
			$img = '<img src="' . esc_url( $src ) . '" alt="' . esc_attr( $name ) . '" loading="lazy"' . $guard . '>';
			return '<figure class="q-file q-file--image">' . ( $download ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . $img . '</a>' : $img ) . $cap . '</figure>';
		}
		if ( in_array( $mime, array( 'video/mp4', 'video/webm', 'video/ogg', 'video/quicktime' ), true ) ) {
			return '<figure class="q-file q-file--video"><video src="' . esc_url( $url ) . '" controls playsinline preload="metadata"' . ( $download ? '' : ' controlslist="nodownload" disablepictureinpicture' ) . $guard . '></video>' . $cap . '</figure>';
		}
		if ( str_starts_with( $mime, 'audio/' ) ) {
			return '<figure class="q-file q-file--audio"><audio src="' . esc_url( $url ) . '" controls preload="metadata"' . ( $download ? '' : ' controlslist="nodownload"' ) . $guard . '></audio>' . $cap . '</figure>';
		}
		if ( 'application/pdf' === $mime && ! $download ) { // The reader needs the whole file: show the first page as a picture.
			$page = (string) wp_get_attachment_image_url( $id, 'large' );
			if ( $page ) {
				return '<figure class="q-file q-file--image"><img src="' . esc_url( $page ) . '" alt="' . esc_attr( $name ) . '" loading="lazy"' . $guard . '>' . $cap . '</figure>';
			}
		}
		if ( 'application/pdf' === $mime && $download ) {
			return '<figure class="q-file q-file--pdf"' . $guard . '><div class="q-pdf q-pdf--preview q-file__pdf" data-pdf="' . esc_url( $url ) . '" data-pdf-pages="3" data-pdf-error="' . esc_attr__( 'This PDF could not be shown here. Use Download instead.', 'quest-core' ) . '"><p class="q-muted q-pdf__status">' . esc_html__( 'Loading PDF…', 'quest-core' ) . '</p></div>'
				. $cap . '</figure>';
		}
		if ( ! $download ) {
			$cap = str_replace( '</figcaption>', '<span class="q-muted q-small q-file__lock">' . esc_html__( 'Only the team and the company can download this file.', 'quest-core' ) . '</span></figcaption>', $cap );
		}
		return '<figure class="q-file q-file--other"><span class="q-file__icon" aria-hidden="true">' . esc_html( $ext ? mb_substr( $ext, 0, 5 ) : 'FILE' ) . '</span>' . $cap . '</figure>';
	}

	public static function rewrite(): void {
		add_rewrite_rule( '^quests/?$', 'index.php?quest_board=1', 'top' );
		add_rewrite_rule( '^quests/new/?$', 'index.php?quest_sheet=new', 'top' );
		add_rewrite_rule( '^quests/([0-9]+)/edit/?$', 'index.php?quest_sheet=$matches[1]', 'top' );
		add_rewrite_rule( '^quests/([0-9]+)/?$', 'index.php?quest_view=$matches[1]', 'top' );
	}

	public static function register(): void {
		register_post_type( self::POST_TYPE, array(
			'labels'          => array(
				'name'          => __( 'Quests', 'quest-core' ),
				'singular_name' => __( 'Quest', 'quest-core' ),
				'all_items'     => __( 'All quests', 'quest-core' ),
				'edit_item'     => __( 'Edit quest', 'quest-core' ),
				'search_items'  => __( 'Search quests', 'quest-core' ),
			),
			'public'          => false, // Quest pages have their own addresses (/quests/{id}/).
			'show_ui'         => true,
			'show_in_menu'    => true,
			'menu_position'   => 57,
			'menu_icon'       => 'dashicons-flag',
			'supports'        => array( 'title', 'editor', 'author' ),
			'capability_type' => 'post',
			'map_meta_cap'    => true,
			'capabilities'    => array( 'create_posts' => 'do_not_allow' ), // Companies post from the site.
			'show_in_rest'    => false,
			'rewrite'         => false,
			'query_var'       => false,
		) );
	}

	/* ------------------------------------------------------------------ */
	/* Words                                                               */
	/* ------------------------------------------------------------------ */

	public static function states(): array {
		return array(
			'pitch'      => __( 'Pitch', 'quest-core' ),
			'draft'      => __( 'Draft', 'quest-core' ),
			'recruiting' => __( 'Recruiting', 'quest-core' ),
			'funded'     => __( 'Funded', 'quest-core' ),
			'active'     => __( 'In progress', 'quest-core' ),
			'review'     => __( 'In review', 'quest-core' ),
			'completed'  => _x( 'Completed', 'quest state', 'quest-core' ),
			'cancelled'  => _x( 'Cancelled', 'quest state', 'quest-core' ),
			'disputed'   => __( 'In dispute', 'quest-core' ),
		);
	}

	/** The main path, for the progress bar. */
	public static function path(): array {
		return array( 'draft', 'recruiting', 'funded', 'active', 'review', 'completed' );
	}

	/**
	 * Sizes by total budget, in TND: Small, Medium, Large, Epic, with their base XP (spec).
	 * The thresholds are a first proposal and can be changed with the quest_size_limits filter.
	 */
	public static function sizes(): array {
		$limits = (array) apply_filters( 'quest_size_limits', array( 'medium' => 500, 'large' => 2000, 'epic' => 6000 ) );
		return array(
			'small'  => array( 'label' => __( 'Small', 'quest-core' ), 'from' => 0, 'xp' => (int) Quest_XP::rule( 'coop_small' ) ),
			'medium' => array( 'label' => __( 'Medium', 'quest-core' ), 'from' => (int) $limits['medium'], 'xp' => (int) Quest_XP::rule( 'coop_medium' ) ),
			'large'  => array( 'label' => __( 'Large', 'quest-core' ), 'from' => (int) $limits['large'], 'xp' => (int) Quest_XP::rule( 'coop_large' ) ),
			'epic'   => array( 'label' => __( 'Epic', 'quest-core' ), 'from' => (int) $limits['epic'], 'xp' => (int) Quest_XP::rule( 'coop_epic' ) ),
		);
	}

	public static function size( int $budget_millimes ): string {
		$tnd  = $budget_millimes / Quest_Finances::MINOR;
		$size = 'small';
		foreach ( self::sizes() as $key => $s ) {
			if ( $tnd >= $s['from'] ) {
				$size = $key;
			}
		}
		return $size;
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	public static function get( int $id ): ?WP_Post {
		$post = $id ? get_post( $id ) : null;
		return ( $post && self::POST_TYPE === $post->post_type && 'trash' !== $post->post_status ) ? $post : null;
	}

	public static function state( int $id ): string {
		$state = (string) get_post_meta( $id, '_q_state', true );
		return isset( self::states()[ $state ] ) ? $state : 'draft';
	}

	public static function company( int $id ): int {
		return (int) get_post_field( 'post_author', $id );
	}

	public static function is_open( int $id ): bool {
		return (bool) get_post_meta( $id, '_q_open', true );
	}

	/** @return array<string, array> role id => role */
	public static function roles( int $id ): array {
		$roles = get_post_meta( $id, '_q_roles', true );
		return is_array( $roles ) ? $roles : array();
	}

	/** @return array<int, array{label: string, done: bool, by: int, at: string, files?: array, sent?: string}> */
	public static function objectives( int $id ): array {
		$list = get_post_meta( $id, '_q_objectives', true );
		return is_array( $list ) ? array_values( $list ) : array();
	}

	public static function budget( int $id ): int {
		return array_sum( array_map( fn( $r ) => (int) $r['pay'], self::roles( $id ) ) );
	}

	public static function deadline( int $id ): string {
		return (string) get_post_meta( $id, '_q_deadline', true );
	}

	public static function start( int $id ): string {
		return (string) get_post_meta( $id, '_q_start', true );
	}

	public static function category( int $id ): ?WP_Term {
		$term = get_term( (int) get_post_meta( $id, '_q_category', true ), Quest_Specialties::TAXONOMY );
		return $term instanceof WP_Term ? $term : null;
	}

	/** @return int[] creators whose role is accepted */
	public static function team( int $id ): array {
		$out = array();
		foreach ( self::roles( $id ) as $role ) {
			if ( 'accepted' === $role['status'] && $role['creator'] ) {
				$out[] = (int) $role['creator'];
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** The creator's role on this quest (invited or accepted), or null. */
	public static function role_of( int $id, int $user_id ): ?array {
		foreach ( self::roles( $id ) as $role ) {
			if ( $user_id && (int) $role['creator'] === $user_id && 'open' !== $role['status'] ) {
				return $role;
			}
		}
		return null;
	}

	public static function is_company( int $id, int $user_id ): bool {
		return $user_id && self::company( $id ) === $user_id;
	}

	public static function on_team( int $id, int $user_id ): bool {
		return in_array( $user_id, self::team( $id ), true );
	}

	/** Company, invited or accepted creators: they see messages and files. */
	public static function is_participant( int $id, int $user_id ): bool {
		return self::is_company( $id, $user_id ) || null !== self::role_of( $id, $user_id );
	}

	public static function can_view( int $id, int $user_id ): bool {
		if ( user_can( $user_id, 'manage_options' ) || self::is_company( $id, $user_id ) ) {
			return true;
		}
		$state = self::state( $id );
		if ( null !== self::role_of( $id, $user_id ) ) {
			return true; // the team, and a creator whose pitch this is
		}
		if ( in_array( $state, array( 'draft', 'pitch' ), true ) ) {
			return false;
		}
		if ( 'cancelled' === $state || Quest_Sanctions::is_hidden( self::company( $id ) ) ) {
			return false;
		}
		// Open quests while recruiting; every quest once it is funded, so anyone can see the work done.
		return self::is_open( $id ) || in_array( $state, array( 'funded', 'active', 'review', 'completed', 'disputed' ), true );
	}

	public static function log( int $id ): array {
		$log = get_post_meta( $id, '_q_log', true );
		return is_array( $log ) ? Quest_I18n::replay_rows( $log, 'text' ) : array();
	}

	public static function url( int $id, string $sub = '' ): string {
		return home_url( '/quests/' . $id . '/' . ( $sub ? $sub . '/' : '' ) );
	}

	/** @return WP_Comment[] messages, oldest first */
	public static function messages( int $id ): array {
		return get_comments( array( 'post_id' => $id, 'type' => self::MSG_TYPE, 'status' => 'approve', 'order' => 'ASC', 'orderby' => 'comment_ID' ) );
	}

	/** Quests a member is on: posted (company) or invited / accepted (creator). */
	public static function for_member( int $user_id, array $states = array() ): array {
		$args = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		);
		$args += 'company' === Quest_Accounts::role_of( $user_id )
			? array( 'author' => $user_id )
			: array( 'meta_query' => array( array( 'key' => '_q_member', 'value' => $user_id, 'type' => 'NUMERIC' ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		$posts = get_posts( $args );
		if ( $states ) {
			$posts = array_values( array_filter( $posts, fn( $p ) => in_array( self::state( $p->ID ), $states, true ) ) );
		}
		return $posts;
	}

	/** Things waiting for the member, for the header counter. */
	public static function waiting_count( int $user_id ): int {
		$n    = 0;
		$role = Quest_Accounts::role_of( $user_id );
		foreach ( self::for_member( $user_id, array( 'draft', 'pitch', 'recruiting', 'funded', 'review' ) ) as $post ) {
			$state = self::state( $post->ID );
			if ( 'creator' === $role ) {
				$n += Quest_Trades::waiting( $post->ID, $user_id ); // offers waiting for the creator's answer
				$n += Quest_Changes::waiting( $post->ID, $user_id ); // sheet changes to confirm
			} elseif ( 'company' === $role ) {
				$n += ( 'review' === $state || ( 'recruiting' === $state && self::ready_to_fund( $post->ID ) ) || 'funded' === $state ) ? 1 : 0;
				$n += Quest_Trades::waiting( $post->ID, $user_id ); // counter-offers and pitches to answer
			}
		}
		// Reviews still to write on completed quests (the last 60 days).
		foreach ( self::for_member( $user_id, array( 'completed' ) ) as $post ) {
			if ( strtotime( $post->post_modified_gmt . ' UTC' ) < time() - 60 * DAY_IN_SECONDS ) {
				continue;
			}
			if ( 'company' === $role ) {
				$n += Quest_Coop_Reviews::to_review( $post->ID ) ? 1 : 0;
			} elseif ( 'creator' === $role ) {
				$n += Quest_Coop_Reviews::to_rate( $post->ID, $user_id ) ? 1 : 0;
			}
		}
		return $n;
	}

	public static function ready_to_fund( int $id ): bool {
		$roles = self::roles( $id );
		if ( ! $roles ) {
			return false;
		}
		foreach ( $roles as $role ) {
			if ( 'accepted' !== $role['status'] ) {
				return false;
			}
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Writing                                                             */
	/* ------------------------------------------------------------------ */

	public static function add_log( int $id, int $by, string $text ): void {
		$log   = array_filter( (array) get_post_meta( $id, '_q_log', true ), 'is_array' ); // As saved, not translated.
		$log[] = array( 'at' => current_time( 'mysql', true ), 'by' => $by, 'text' => $text );
		update_post_meta( $id, '_q_log', array_slice( $log, -self::MAX_LOG ) );
	}

	/** History only admins see: sheet edits, files taken back, dispute reasons… Never shown on the quest page. */
	public static function staff_log( int $id ): array {
		$log = get_post_meta( $id, '_q_staff_log', true );
		return is_array( $log ) ? Quest_I18n::replay_rows( $log, 'text' ) : array();
	}

	public static function add_staff_log( int $id, int $by, string $text ): void {
		$log   = array_filter( (array) get_post_meta( $id, '_q_staff_log', true ), 'is_array' );
		$log[] = array( 'at' => current_time( 'mysql', true ), 'by' => $by, 'text' => $text );
		update_post_meta( $id, '_q_staff_log', wp_slash( array_slice( $log, -self::MAX_LOG ) ) );
	}

	public static function set_state( int $id, string $state ): void {
		update_post_meta( $id, '_q_state', $state );
		wp_update_post( array( 'ID' => $id ) ); // Bumps the modified date, so lists sort by latest activity.
	}

	/** Keep the _q_member rows in step with the roles. */
	public static function save_roles( int $id, array $roles ): void {
		update_post_meta( $id, '_q_roles', $roles );
		update_post_meta( $id, '_q_budget', array_sum( array_map( fn( $r ) => (int) $r['pay'], $roles ) ) );
		update_post_meta( $id, '_q_open_roles', count( array_filter( $roles, fn( $r ) => 'open' === $r['status'] ) ) ); // board filter
		delete_post_meta( $id, '_q_member' );
		$members = array();
		foreach ( $roles as $role ) {
			if ( 'open' !== $role['status'] && $role['creator'] ) {
				$members[] = (int) $role['creator'];
			}
		}
		foreach ( array_unique( $members ) as $member ) {
			add_post_meta( $id, '_q_member', $member );
		}
	}

	/**
	 * Create or update a quest from the sheet. $data is already cleaned by the form handler.
	 *
	 * @return int|WP_Error the quest id
	 */
	public static function save_sheet( int $company_id, int $id, array $data ) {
		$state = $id ? self::state( $id ) : 'draft';
		if ( $id && ! in_array( $state, array( 'draft', 'recruiting' ), true ) ) {
			return new WP_Error( 'quest_locked', __( 'This quest can\'t be edited any more: work has started.', 'quest-core' ) );
		}

		// What this edit changes, for the admins' history. Taken roles keep their terms unless the team confirmed.
		$edits = array();
		if ( $id ) {
			$was = self::roles( $id );
			$new = $data;
			foreach ( $new['roles'] as $i => $row ) {
				$r = $was[ $row['id'] ] ?? null;
				if ( $r && 'open' !== $r['status'] ) {
					$new['roles'][ $i ]['title'] = $row['title'] ?: $r['title'];
					if ( empty( $data['edit_taken'] ) || 'accepted' !== $r['status'] ) {
						$new['roles'][ $i ] = array_merge( $new['roles'][ $i ], array( 'specialty' => $r['specialty'], 'pay' => $r['pay'] ) );
					}
				}
			}
			$edits = Quest_Changes::diff( $id, $new );
		}

		$postarr = array(
			'post_type'    => self::POST_TYPE,
			'post_status'  => 'publish',
			'post_author'  => $company_id,
			'post_title'   => $data['title'],
			'post_content' => $data['description'],
		);
		if ( $id ) {
			$postarr['ID'] = $id;
			unset( $postarr['post_author'] );
		}
		$id = $id ? wp_update_post( $postarr, true ) : wp_insert_post( $postarr, true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		// Roles: rows already promised to a creator keep their specialty and pay.
		$old   = self::roles( $id );
		$roles = array();
		foreach ( $data['roles'] as $row ) {
			$rid = ( $row['id'] && isset( $old[ $row['id'] ] ) ) ? $row['id'] : 'r' . strtolower( wp_generate_password( 8, false, false ) );
			if ( isset( $old[ $rid ] ) && 'open' !== $old[ $rid ]['status'] ) {
				$keep = array( 'title' => $row['title'] ?: $old[ $rid ]['title'] );
				if ( ! empty( $data['edit_taken'] ) && 'accepted' === $old[ $rid ]['status'] ) { // Confirmed by the creator (Quest_Changes).
					$keep += array( 'specialty' => $row['specialty'], 'pay' => $row['pay'] );
				}
				$roles[ $rid ] = array_merge( $old[ $rid ], $keep );
				continue;
			}
			$roles[ $rid ] = array(
				'id'        => $rid,
				'title'     => $row['title'],
				'specialty' => $row['specialty'],
				'pay'       => $row['pay'],
				'creator'   => 0,
				'status'    => 'open',
				'since'     => '',
			);
		}
		// A role with a creator on it can't be dropped from the sheet by accident.
		foreach ( $old as $rid => $role ) {
			$drop = ! empty( $data['edit_taken'] ) && 'accepted' === $role['status'] && in_array( $rid, (array) ( $data['remove'] ?? array() ), true );
			if ( $drop ) {
				/* translators: 1: role, 2: creator */
				self::add_log( $id, $company_id, sprintf( __( 'Role removed: %1$s. %2$s left the quest.', 'quest-core' ), $role['title'], self::name( (int) $role['creator'] ) ) );
				continue;
			}
			if ( ! isset( $roles[ $rid ] ) && 'open' !== $role['status'] ) {
				$roles[ $rid ] = $role;
			}
		}
		self::save_roles( $id, array_slice( $roles, 0, self::MAX_ROLES, true ) );

		// Objectives: keep ticks on lines whose wording didn't change.
		$ticks = array();
		foreach ( self::objectives( $id ) as $o ) {
			$ticks[ $o['label'] ] = $o;
		}
		$objectives = array();
		foreach ( $data['objectives'] as $label ) {
			$objectives[] = $ticks[ $label ] ?? array( 'label' => $label, 'done' => false, 'by' => 0, 'at' => '' );
		}
		update_post_meta( $id, '_q_objectives', $objectives );

		update_post_meta( $id, '_q_open', $data['open'] ? 1 : 0 );
		update_post_meta( $id, '_q_category', $data['category'] );
		update_post_meta( $id, '_q_deliverables', $data['deliverables'] );
		update_post_meta( $id, '_q_start', $data['start'] );
		update_post_meta( $id, '_q_deadline', $data['deadline'] );
		update_post_meta( $id, '_q_revisions', $data['revisions'] );
		if ( ! metadata_exists( 'post', $id, '_q_state' ) ) {
			update_post_meta( $id, '_q_state', 'draft' );
			update_post_meta( $id, '_q_changes', 0 );
			self::add_log( $id, $company_id, __( 'Quest sheet created.', 'quest-core' ) );
		} elseif ( $edits ) {
			self::add_staff_log( $id, $company_id, __( 'Quest sheet edited.', 'quest-core' ) . "\n" . implode( "\n", $edits ) );
		}
		Quest_Matches::announce( (int) $id ); // An invite-only quest may just have been put on the board.
		return (int) $id;
	}

	/** Draft → Recruiting. */
	public static function publish( int $id, int $by ) {
		if ( 'draft' !== self::state( $id ) ) {
			return new WP_Error( 'quest_state', __( 'This quest is already published.', 'quest-core' ) );
		}
		$missing = self::missing_for_publish( $id );
		if ( $missing ) {
			return new WP_Error( 'quest_incomplete', implode( ' ', $missing ) );
		}
		self::set_state( $id, 'recruiting' );
		self::add_log( $id, $by, self::is_open( $id ) ? __( 'Published on the quest board. Recruiting.', 'quest-core' ) : __( 'Published. Recruiting by invite.', 'quest-core' ) );
		Quest_Badges::bump( $by, 'coop_posted' );
		if ( self::is_open( $id ) ) {
			Quest_Badges::bump( $by, 'open_quests' );
		}
		do_action( 'quest_published', $id, $by );
		Quest_Matches::announce( $id );
		return true;
	}

	/** @return string[] what still needs filling in before publishing */
	public static function missing_for_publish( int $id ): array {
		$out = array();
		if ( mb_strlen( trim( (string) get_post_field( 'post_content', $id ) ) ) < 20 ) {
			$out[] = __( 'Write a description of at least 20 characters.', 'quest-core' );
		}
		if ( ! self::roles( $id ) ) {
			$out[] = __( 'Add at least one role with its pay.', 'quest-core' );
		}
		if ( ! self::objectives( $id ) ) {
			$out[] = __( 'Add at least one objective.', 'quest-core' );
		}
		if ( self::deadline( $id ) < Quest_Availability::today() ) {
			$out[] = __( 'Pick a deadline that is not in the past.', 'quest-core' );
		}
		return $out;
	}

	/** Company invites a creator to an open role, at the role's pay: this opens a trade. */
	public static function invite( int $id, string $rid, int $creator_id, int $by ) {
		$roles = self::roles( $id );
		if ( 'recruiting' !== self::state( $id ) || ! isset( $roles[ $rid ] ) ) {
			return new WP_Error( 'quest_state', __( 'You can invite creators while the quest is recruiting.', 'quest-core' ) );
		}
		if ( 'open' !== $roles[ $rid ]['status'] ) {
			return new WP_Error( 'quest_role', __( 'Someone is already on this role.', 'quest-core' ) );
		}
		if ( 'creator' !== Quest_Accounts::role_of( $creator_id ) ) {
			return new WP_Error( 'quest_role', __( 'Only creators can be invited.', 'quest-core' ) );
		}
		if ( Quest_Sanctions::is_hidden( $creator_id ) ) {
			return new WP_Error( 'quest_role', __( 'This account is suspended, so it can’t be invited.', 'quest-core' ) );
		}
		if ( null !== self::role_of( $id, $creator_id ) ) {
			return new WP_Error( 'quest_role', __( 'This creator is already on this quest.', 'quest-core' ) );
		}
		$now           = current_time( 'mysql', true );
		$roles[ $rid ] = array_merge( $roles[ $rid ], array(
			'creator' => $creator_id,
			'status'  => 'invited',
			'since'   => $now,
			// The company's opening offer: the creator accepts, counters or declines (Quest_Trades).
			'offers'  => array( array( 'by' => 'company', 'pay' => (int) $roles[ $rid ]['pay'], 'due' => '', 'note' => '', 'at' => $now ) ),
			'origin'  => 'invite',
		) );
		self::save_roles( $id, $roles );
		// One open trade per creator per quest: an invite replaces their open pitch.
		$pitches = Quest_Trades::pitches( $id );
		foreach ( $pitches as $pid => $p ) {
			if ( (int) $p['creator'] === $creator_id && 'open' === $p['status'] ) {
				$pitches[ $pid ]['status'] = 'countered';
				update_post_meta( $id, '_q_pitches', $pitches );
			}
		}
		/* translators: 1: creator name, 2: role */
		self::add_log( $id, $by, sprintf( __( 'Invited %1$s as %2$s.', 'quest-core' ), self::name( $creator_id ), $roles[ $rid ]['title'] ) );
		Quest_Notify::send( $creator_id, 'trade_invite', $id, $by, Quest_Notify::role_data( $roles[ $rid ], array( 'pay' => (int) $roles[ $rid ]['pay'] ) ) );
		return true;
	}

	/** The invited creator answers the offer on the table: accept or decline. */
	public static function respond( int $id, int $creator_id, bool $accept ) {
		$mine = self::role_of( $id, $creator_id );
		if ( 'recruiting' !== self::state( $id ) || ! $mine || 'invited' !== $mine['status'] ) {
			return new WP_Error( 'quest_state', __( 'This invite is no longer open.', 'quest-core' ) );
		}
		return $accept ? Quest_Trades::accept( $id, $mine['id'], $creator_id ) : Quest_Trades::decline( $id, $mine['id'], $creator_id );
	}

	/** Free a role before work starts: the company withdraws an invite or removes a creator, or the creator leaves. */
	public static function unassign( int $id, string $rid, int $by ) {
		$roles = self::roles( $id );
		if ( ! in_array( self::state( $id ), array( 'recruiting', 'funded' ), true ) || ! isset( $roles[ $rid ] ) || 'open' === $roles[ $rid ]['status'] ) {
			return new WP_Error( 'quest_state', __( 'Roles can only change before work starts.', 'quest-core' ) );
		}
		$who = (int) $roles[ $rid ]['creator'];
		if ( 'accepted' === $roles[ $rid ]['status'] ) { // A withdrawn invite is told by the trade itself.
			Quest_Notify::send( $by === $who ? self::company( $id ) : $who, $by === $who ? 'role_left' : 'role_removed', $id, $by, Quest_Notify::role_data( $roles[ $rid ] ) );
		} elseif ( $by !== $who ) {
			Quest_Notify::send( $who, 'trade_withdraw', $id, $by, Quest_Notify::role_data( $roles[ $rid ] ) );
		}
		unset( $roles[ $rid ]['offers'], $roles[ $rid ]['origin'], $roles[ $rid ]['due'] );
		$roles[ $rid ] = array_merge( $roles[ $rid ], array( 'creator' => 0, 'status' => 'open', 'since' => '' ) );
		self::save_roles( $id, $roles );
		$text = $by === $who
			/* translators: 1: creator name, 2: role */
			? sprintf( __( '%1$s left the role %2$s.', 'quest-core' ), self::name( $who ), $roles[ $rid ]['title'] )
			/* translators: 1: creator name, 2: role */
			: sprintf( __( '%1$s was taken off the role %2$s.', 'quest-core' ), self::name( $who ), $roles[ $rid ]['title'] );
		self::add_log( $id, $by, $text );
		if ( 'funded' === self::state( $id ) ) { // A funded quest needs its full team again.
			self::set_state( $id, 'recruiting' );
			self::add_log( $id, $by, __( 'Back to recruiting until the role is filled. The money stays held.', 'quest-core' ) );
		}
		return true;
	}

	/** Millimes Quest holds for this quest. Quests funded before 0.66.0 only saved "1": theirs is the budget. */
	public static function held( int $id ): int {
		$paid = (int) get_post_meta( $id, '_q_paid', true );
		return 1 === $paid ? self::budget( $id ) : $paid;
	}

	/**
	 * Recruiting → Funded. Until Konnect is connected (step 6) this is a test payment:
	 * it writes a sample transaction that the Quest Finances test tool can remove.
	 */
	public static function fund( int $id, int $by ) {
		if ( 'recruiting' !== self::state( $id ) || ! self::ready_to_fund( $id ) ) {
			return new WP_Error( 'quest_state', __( 'Every role needs a creator who accepted before you fund the quest.', 'quest-core' ) );
		}
		if ( Quest_Changes::pending( $id ) ) {
			return new WP_Error( 'quest_change', __( 'Your proposed changes are still waiting for the team. Wait for them to confirm, or withdraw the changes, before you fund.', 'quest-core' ) );
		}
		// Money can already be held (a role was refilled after funding): only the difference moves.
		$budget = self::budget( $id );
		$due    = $budget - self::held( $id );
		if ( $due ) {
			$title = get_post_field( 'post_title', $id );
			Quest_Finances::record( array(
				'user_id'     => self::company( $id ),
				'type'        => $due > 0 ? 'quest_payment' : 'refund',
				'amount'      => -$due,
				'method'      => 'test',
				'is_sample'   => 1,
				'description' => $due > 0
					/* translators: %s: quest title */
					? sprintf( __( 'Co-op quest: %s (test payment)', 'quest-core' ), $title )
					/* translators: %s: quest title */
					: sprintf( __( 'Refund, lower total pay: %s (test)', 'quest-core' ), $title ),
				'object_type' => 'quest',
				'object_id'   => $id,
			) );
		}
		update_post_meta( $id, '_q_paid', $budget );
		self::set_state( $id, 'funded' );
		/* translators: %s: amount */
		self::add_log( $id, $by, sprintf( __( 'Funded: %s held by Quest (test payment).', 'quest-core' ), Quest_Finances::money( self::budget( $id ) ) ) );
		Quest_Notify::quest( $id, 'quest_funded', $by );
		return true;
	}

	/** Funded → In progress. */
	public static function kick_off( int $id, int $by ) {
		if ( 'funded' !== self::state( $id ) ) {
			return new WP_Error( 'quest_state', __( 'Fund the quest before work starts.', 'quest-core' ) );
		}
		self::set_state( $id, 'active' );
		self::add_log( $id, $by, __( 'Work started.', 'quest-core' ) );
		Quest_Notify::quest( $id, 'quest_started', $by );
		return true;
	}

	/** Company marks an objective done (or reopens it) and the team moves on. */
	public static function mark_objective( int $id, int $index, int $by, bool $done ) {
		$list = self::objectives( $id );
		if ( 'active' !== self::state( $id ) || ! isset( $list[ $index ] ) ) {
			return new WP_Error( 'quest_state', __( 'Objectives can be marked done while work is in progress.', 'quest-core' ) );
		}
		$list[ $index ] = array_merge( $list[ $index ], array( 'done' => $done, 'by' => $done ? $by : 0, 'at' => $done ? current_time( 'mysql', true ) : '' ) );
		update_post_meta( $id, '_q_objectives', $list );
		self::add_log( $id, $by, $done
			/* translators: %s: objective */
			? sprintf( __( 'Objective done: "%s".', 'quest-core' ), $list[ $index ]['label'] )
			/* translators: %s: objective */
			: sprintf( __( 'Objective reopened: "%s".', 'quest-core' ), $list[ $index ]['label'] ) );
		if ( $done ) {
			Quest_Notify::quest( $id, 'quest_objective', $by, array( 'label' => (string) $list[ $index ]['label'] ) );
		}
		return true;
	}

	/** Files a creator sent for one objective: list of {id, by, at}. */
	public static function objective_files( array $objective ): array {
		return array_values( array_filter( (array) ( $objective['files'] ?? array() ), fn( $f ) => ! empty( $f['id'] ) && get_post( (int) $f['id'] ) ) );
	}

	/** A team member sends files (and an optional note) for an objective. */
	public static function send_objective_files( int $id, int $index, int $by, array $files, string $note ) {
		$list = self::objectives( $id );
		if ( 'active' !== self::state( $id ) || ! isset( $list[ $index ] ) || ! empty( $list[ $index ]['done'] ) ) {
			return new WP_Error( 'quest_state', __( 'Files can be sent for open objectives while work is in progress.', 'quest-core' ) );
		}
		$have = self::objective_files( $list[ $index ] );
		if ( count( $have ) + count( $files ) > self::MAX_OBJECTIVE_FILES ) {
			/* translators: %d: number of files */
			return new WP_Error( 'quest_files', sprintf( __( 'An objective can hold up to %d files.', 'quest-core' ), self::MAX_OBJECTIVE_FILES ) );
		}
		foreach ( $files as $fid ) {
			$have[] = array( 'id' => (int) $fid, 'by' => $by, 'at' => current_time( 'mysql', true ) );
			wp_update_post( array( 'ID' => (int) $fid, 'post_parent' => $id ) );
		}
		$list[ $index ]['files'] = $have;
		$list[ $index ]['sent']  = current_time( 'mysql', true );
		update_post_meta( $id, '_q_objectives', $list );
		$label = $list[ $index ]['label'];
		/* translators: 1: number of files, 2: objective */
		$text = sprintf( _n( 'Sent %1$d file for "%2$s".', 'Sent %1$d files for "%2$s".', count( $files ), 'quest-core' ), count( $files ), $label );
		self::add_log( $id, $by, self::name( $by ) . ': ' . $text );
		self::add_message( $id, $by, '' !== $note ? $text . "\n\n" . $note : $text, 0, false, false );
		Quest_Notify::send( self::company( $id ), 'quest_files', $id, $by, array( 'label' => (string) $label ) );
		return true;
	}

	/** The sender takes a file back before the objective is done. */
	public static function remove_objective_file( int $id, int $index, int $file, int $by ) {
		$list = self::objectives( $id );
		if ( ! isset( $list[ $index ] ) || ! empty( $list[ $index ]['done'] ) ) {
			return new WP_Error( 'quest_state', __( 'That file can\'t be removed now.', 'quest-core' ) );
		}
		$keep = array();
		$gone = false;
		foreach ( self::objective_files( $list[ $index ] ) as $f ) {
			if ( (int) $f['id'] === $file && (int) $f['by'] === $by ) {
				$gone = true;
				$name = basename( (string) get_attached_file( $file ) );
				wp_delete_attachment( $file, true );
				continue;
			}
			$keep[] = $f;
		}
		if ( ! $gone ) {
			return new WP_Error( 'quest_files', __( 'You can only remove files you sent.', 'quest-core' ) );
		}
		$list[ $index ]['files'] = $keep;
		update_post_meta( $id, '_q_objectives', $list );
		/* translators: 1: file name, 2: objective */
		self::add_staff_log( $id, $by, sprintf( __( 'Took back the file %1$s from "%2$s".', 'quest-core' ), $name, $list[ $index ]['label'] ) );
		return true;
	}

	/** Post a message, with an optional file. */
	public static function add_message( int $id, int $by, string $text, int $file = 0, bool $delivery = false, bool $notify = true ) {
		$cid = wp_insert_comment( array(
			'comment_post_ID'  => $id,
			'user_id'          => $by,
			'comment_author'   => self::name( $by ),
			'comment_content'  => $text,
			'comment_type'     => self::MSG_TYPE,
			'comment_approved' => 1,
		) );
		if ( ! $cid ) {
			return new WP_Error( 'quest_msg', __( 'Your message could not be sent. Please try again.', 'quest-core' ) );
		}
		if ( $file ) {
			add_comment_meta( $cid, '_q_file', $file );
		}
		if ( $delivery ) {
			add_comment_meta( $cid, '_q_delivery', 1 );
		}
		if ( $notify ) {
			Quest_Notify::quest( $id, 'quest_message', $by );
		}
		return (int) $cid;
	}

	/** In progress → In review, with the final delivery. */
	public static function submit( int $id, int $by, string $note, int $file ) {
		if ( 'active' !== self::state( $id ) ) {
			return new WP_Error( 'quest_state', __( 'The delivery can be sent while work is in progress.', 'quest-core' ) );
		}
		if ( '' === $note && ! $file ) {
			return new WP_Error( 'quest_delivery', __( 'Add a note or a file to your delivery.', 'quest-core' ) );
		}
		$msg = self::add_message( $id, $by, $note ?: __( 'Final delivery.', 'quest-core' ), $file, true, false );
		if ( is_wp_error( $msg ) ) {
			return $msg;
		}
		update_post_meta( $id, '_q_submitted_at', current_time( 'mysql', true ) );
		self::set_state( $id, 'review' );
		/* translators: %s: name */
		self::add_log( $id, $by, sprintf( __( '%s sent the final delivery for review.', 'quest-core' ), self::name( $by ) ) );
		Quest_Notify::quest( $id, 'quest_submitted', $by );
		return true;
	}

	/** In review → In progress. */
	public static function ask_changes( int $id, int $by, string $note ) {
		if ( 'review' !== self::state( $id ) ) {
			return new WP_Error( 'quest_state', __( 'Changes can be asked for while the delivery is in review.', 'quest-core' ) );
		}
		if ( mb_strlen( $note ) < 5 ) {
			return new WP_Error( 'quest_changes', __( 'Say what needs to change.', 'quest-core' ) );
		}
		self::add_message( $id, $by, $note, 0, false, false );
		Quest_Notify::quest( $id, 'quest_changes', $by );
		update_post_meta( $id, '_q_changes', (int) get_post_meta( $id, '_q_changes', true ) + 1 );
		self::set_state( $id, 'active' );
		self::add_log( $id, $by, __( 'Changes asked. Back in progress.', 'quest-core' ) );
		return true;
	}

	/** In review → Completed. Payouts come with step 6, ratings and XP with step 7. */
	public static function approve( int $id, int $by ) {
		if ( 'review' !== self::state( $id ) ) {
			return new WP_Error( 'quest_state', __( 'There is no delivery to approve yet.', 'quest-core' ) );
		}
		update_post_meta( $id, '_q_completed_at', current_time( 'mysql', true ) );
		self::set_state( $id, 'completed' );
		self::add_log( $id, $by, __( 'Delivery approved. Quest completed.', 'quest-core' ) );
		Quest_Notify::quest( $id, 'quest_completed', $by );
		self::count_completion( $id );
		do_action( 'quest_completed', $id );
		return true;
	}

	/** Before work starts only (spec). A funded quest records a test refund. */
	public static function cancel( int $id, int $by, string $reason ) {
		$state = self::state( $id );
		if ( ! in_array( $state, array( 'draft', 'recruiting', 'funded' ), true ) ) {
			return new WP_Error( 'quest_state', __( 'Work has started, so this quest can\'t be cancelled. Open a dispute instead.', 'quest-core' ) );
		}
		if ( get_post_meta( $id, '_q_paid', true ) ) {
			self::refund( $id );
		}
		if ( 'draft' !== $state ) {
			Quest_Notify::quest( $id, 'quest_cancelled', $by );
		}
		self::set_state( $id, 'cancelled' );
		self::add_log( $id, $by, $reason
			/* translators: %s: reason */
			? sprintf( __( 'Quest cancelled: %s', 'quest-core' ), $reason )
			: __( 'Quest cancelled.', 'quest-core' ) );
		return true;
	}

	private static function refund( int $id ): void {
		Quest_Finances::record( array(
			'user_id'     => self::company( $id ),
			'type'        => 'refund',
			'amount'      => self::held( $id ),
			'method'      => 'test',
			'is_sample'   => 1,
			/* translators: %s: quest title */
			'description' => sprintf( __( 'Refund, cancelled quest: %s (test)', 'quest-core' ), get_post_field( 'post_title', $id ) ),
			'object_type' => 'quest',
			'object_id'   => $id,
		) );
		delete_post_meta( $id, '_q_paid' );
		/** Fires after a quest's money goes back to the company (coins it paid are taken back). */
		do_action( 'quest_refunded', $id );
	}

	/** After work starts, problems go to the admin. */
	public static function dispute( int $id, int $by, string $reason ) {
		$state = self::state( $id );
		if ( ! in_array( $state, array( 'active', 'review' ), true ) ) {
			return new WP_Error( 'quest_state', __( 'A dispute can be opened once work has started.', 'quest-core' ) );
		}
		if ( mb_strlen( $reason ) < 10 ) {
			return new WP_Error( 'quest_dispute', __( 'Explain the problem in a sentence or two, so the Quest team can help.', 'quest-core' ) );
		}
		update_post_meta( $id, '_q_dispute', array( 'by' => $by, 'reason' => $reason, 'at' => current_time( 'mysql', true ), 'from' => $state ) );
		/* translators: %s: reason */
		self::add_staff_log( $id, $by, sprintf( __( 'Reason for the dispute: %s', 'quest-core' ), $reason ) );
		self::set_state( $id, 'disputed' );
		/* translators: %s: name */
		self::add_log( $id, $by, sprintf( __( '%s opened a dispute. The Quest team will look at it.', 'quest-core' ), self::name( $by ) ) );
		Quest_Notify::quest( $id, 'quest_disputed', $by );
		return true;
	}

	/** Admin decision on a dispute: back to work, completed, or cancelled with a refund. */
	public static function resolve( int $id, int $by, string $outcome, string $note ) {
		if ( 'disputed' !== self::state( $id ) ) {
			return new WP_Error( 'quest_state', __( 'This quest is not in dispute.', 'quest-core' ) );
		}
		$suffix = $note ? ' ' . $note : '';
		switch ( $outcome ) {
			case 'resume':
				self::set_state( $id, 'active' );
				self::add_log( $id, $by, __( 'Dispute closed by the Quest team: work continues.', 'quest-core' ) . $suffix );
				break;
			case 'complete':
				update_post_meta( $id, '_q_completed_at', current_time( 'mysql', true ) );
				self::set_state( $id, 'completed' );
				self::add_log( $id, $by, __( 'Dispute closed by the Quest team: quest completed.', 'quest-core' ) . $suffix );
				self::count_completion( $id );
				do_action( 'quest_completed', $id );
				break;
			case 'cancel':
				if ( get_post_meta( $id, '_q_paid', true ) ) {
					self::refund( $id );
				}
				self::set_state( $id, 'cancelled' );
				self::add_log( $id, $by, __( 'Dispute closed by the Quest team: quest cancelled and refunded.', 'quest-core' ) . $suffix );
				break;
			default:
				return new WP_Error( 'quest_outcome', __( 'Pick an outcome.', 'quest-core' ) );
		}
		Quest_Notify::quest( $id, 'complete' === $outcome ? 'quest_completed' : 'quest_resolved', 0 );
		return true;
	}

	/**
	 * Counters the badges read (Co-op quests done, on time, early, big quests,
	 * companies worked with, versatility, repeat clients; company: done, hires, fast approvals).
	 */
	private static function count_completion( int $id ): void {
		if ( get_post_meta( $id, '_q_counted', true ) ) {
			return; // Count each quest once.
		}
		update_post_meta( $id, '_q_counted', 1 );

		$company   = self::company( $id );
		$deadline  = self::deadline( $id );
		$submitted = (string) get_post_meta( $id, '_q_submitted_at', true );
		$sent_day  = $submitted ? wp_date( 'Y-m-d', strtotime( $submitted . ' UTC' ) ) : '';
		$big       = in_array( self::size( self::budget( $id ) ), array( 'large', 'epic' ), true );
		$paid      = (bool) get_post_meta( $id, '_q_paid', true );
		/* translators: %s: quest title */
		$desc = sprintf( __( 'Co-op quest: %s (test)', 'quest-core' ), get_post_field( 'post_title', $id ) );

		foreach ( self::roles( $id ) as $role ) {
			$creator = (int) $role['creator'];
			if ( 'accepted' !== $role['status'] || ! $creator ) {
				continue;
			}
			if ( $paid && (int) $role['pay'] > 0 ) { // The held money goes to the creator, minus the Quest fee.
				$fee = (int) round( (int) $role['pay'] * Quest_Orders::FEE_PERCENT / 100 );
				Quest_Finances::record( array( 'user_id' => $creator, 'type' => 'quest_earning', 'amount' => (int) $role['pay'], 'method' => 'test', 'is_sample' => 1, 'description' => $desc, 'object_type' => 'quest', 'object_id' => $id, 'counterparty_id' => $company ) );
				Quest_Finances::record( array( 'user_id' => $creator, 'type' => 'platform_fee', 'amount' => -$fee, 'method' => 'test', 'is_sample' => 1, 'description' => $desc, 'object_type' => 'quest', 'object_id' => $id ) );
			}
			Quest_Badges::bump( $creator, 'coop_done' );
			if ( $big ) {
				Quest_Badges::bump( $creator, 'big_quests' );
			}
			if ( $sent_day && $deadline && $sent_day <= $deadline ) {
				Quest_Badges::bump( $creator, 'on_time' );
				if ( $sent_day < $deadline ) {
					Quest_Badges::bump( $creator, 'early' );
				}
			}
			// Companies worked with, and how often each one came back.
			$clients = (array) get_user_meta( $creator, 'quest_clients', true );
			$clients[ $company ] = (int) ( $clients[ $company ] ?? 0 ) + 1;
			update_user_meta( $creator, 'quest_clients', $clients );
			Quest_Badges::set_count( $creator, 'companies', count( $clients ) );
			Quest_Badges::set_count( $creator, 'repeat_clients', count( array_filter( $clients, fn( $n ) => $n >= 2 ) ) );
			// Specialties used.
			$used = array_map( 'intval', (array) get_user_meta( $creator, 'quest_specialties_done', true ) );
			if ( $role['specialty'] && ! in_array( (int) $role['specialty'], $used, true ) ) {
				$used[] = (int) $role['specialty'];
				update_user_meta( $creator, 'quest_specialties_done', $used );
			}
			Quest_Badges::set_count( $creator, 'specialties_used', count( $used ) );
			// The company's side: creators hired, and hired again.
			$hired = (array) get_user_meta( $company, 'quest_hired', true );
			$hired[ $creator ] = (int) ( $hired[ $creator ] ?? 0 ) + 1;
			update_user_meta( $company, 'quest_hired', $hired );
			Quest_Badges::bump( $company, 'creators_hired' );
			Quest_Badges::set_count( $company, 'repeat_hires', count( array_filter( $hired, fn( $n ) => $n >= 2 ) ) );
		}
		Quest_Badges::bump( $company, 'coop_done' );
		if ( $submitted && ( time() - strtotime( $submitted . ' UTC' ) ) <= DAY_IN_SECONDS ) {
			Quest_Badges::bump( $company, 'fast_approvals' );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Hooks into profiles and the calendar                                */
	/* ------------------------------------------------------------------ */

	/** Accepted quests book the creator's days from start to deadline. */
	public static function booked_ranges( array $ranges, int $user_id ): array {
		if ( 'creator' !== Quest_Accounts::role_of( $user_id ) ) {
			return $ranges;
		}
		foreach ( self::for_member( $user_id, self::BOOKING_STATES ) as $post ) {
			if ( self::on_team( $post->ID, $user_id ) && self::start( $post->ID ) && self::deadline( $post->ID ) ) {
				$ranges[] = array( 'start' => self::start( $post->ID ), 'end' => self::deadline( $post->ID ) );
			}
		}
		return $ranges;
	}

	/** Shape a quest for the Manage tab and the Overview. */
	public static function summary( int $id, int $viewer ): array {
		$state   = self::state( $id );
		$company = self::company( $id );
		$team    = self::team( $id );
		$mine    = self::role_of( $id, $viewer );
		$budget  = self::budget( $id );
		$size    = self::size( $budget );
		$is_co   = self::is_company( $id, $viewer );
		$map     = array( 'active' => 'active', 'review' => 'review', 'completed' => 'done' );
		$status  = $map[ $state ] ?? ( $mine && 'invited' === $mine['status'] ? 'invited' : $state );
		return array(
			'id'         => $id,
			'title'      => get_the_title( $id ),
			'with'       => $is_co
				/* translators: %d: number of creators */
				? sprintf( _n( 'Team of %d creator', 'Team of %d creators', count( $team ), 'quest-core' ), count( $team ) )
				: self::name( $company ),
			'company'    => self::name( $company ),
			'team'       => count( $team ),
			'kind'       => 'coop',
			'status'     => $status,
			'state'      => $state,
			'due'        => self::deadline( $id ),
			'size'       => self::sizes()[ $size ]['label'],
			'xp'         => self::sizes()[ $size ]['xp'],
			'pay'        => Quest_Finances::money( $is_co ? $budget : (int) ( $mine['pay'] ?? 0 ) ),
			'objectives' => array_map( fn( $o ) => array( $o['label'], (bool) $o['done'] ), self::objectives( $id ) ),
			'url'        => self::url( $id ),
		);
	}

	/** Manage tab: the real quests come after any sample ones from the test tool. */
	public static function manage_list( array $list, int $user_id ): array {
		foreach ( self::for_member( $user_id ) as $post ) {
			if ( 'cancelled' === self::state( $post->ID ) ) {
				continue;
			}
			$list[] = self::summary( $post->ID, $user_id );
		}
		return $list;
	}

	/** Overview: the creator's quests being worked on now. */
	public static function active_for_overview( array $list, int $user_id ): array {
		$real = array();
		$labels = self::states();
		foreach ( self::for_member( $user_id, array( 'recruiting', 'funded', 'active', 'review', 'disputed' ) ) as $post ) {
			if ( 'creator' === Quest_Accounts::role_of( $user_id ) && ! self::on_team( $post->ID, $user_id ) ) { // Accepted only, not invites.
				continue;
			}
			$s     = self::summary( $post->ID, $user_id );
			$objs  = self::objectives( $post->ID );
			$days  = $s['due'] ? (int) ( new DateTimeImmutable( Quest_Availability::today(), wp_timezone() ) )->diff( new DateTimeImmutable( $s['due'], wp_timezone() ) )->format( '%r%a' ) : null;
			$real[] = array(
				'title'     => $s['title'],
				'company'   => $s['company'],
				'team'      => $s['team'],
				/* translators: %s: Small, Medium, Large or Epic */
				'size'      => sprintf( _x( '%s quest', 'quest size', 'quest-core' ), $s['size'] ),
				'xp'        => $s['xp'],
				'pay'       => $s['pay'],
				'days_left' => null === $days ? null : max( 0, $days ),
				'steps'     => array_map( fn( $o ) => $o['label'], $objs ),
				'done'      => count( array_filter( $objs, fn( $o ) => $o['done'] ) ),
				'step_done' => array_map( fn( $o ) => (bool) $o['done'], $objs ),
				'state'     => $labels[ self::state( $post->ID ) ] ?? '',
				'order'     => array_search( self::state( $post->ID ), array( 'active', 'review', 'disputed', 'funded', 'recruiting' ), true ),
				'url'       => $s['url'],
			);
		}
		usort( $real, fn( $a, $b ) => $a['order'] <=> $b['order'] ); // Work in progress first, then quests still getting ready.
		return $real ? $real : $list; // Real quests replace the test tool's sample.
	}

	/** Public quest log for a profile: quests from Funded on, never drafts or cancelled ones. */
	public static function log_for_profile( int $user_id ): array {
		$out = array();
		foreach ( self::for_member( $user_id, array( 'funded', 'active', 'review', 'completed', 'disputed' ) ) as $post ) {
			if ( 'creator' === Quest_Accounts::role_of( $user_id ) && ! self::on_team( $post->ID, $user_id ) ) {
				continue;
			}
			$out[] = $post->ID;
		}
		return $out;
	}

	/** Messages stay out of every comment list except the quest page's own. */
	public static function hide_messages( array $clauses, WP_Comment_Query $query ): array {
		$type = $query->query_vars['type'] ?? '';
		if ( self::MSG_TYPE !== $type && ! in_array( self::MSG_TYPE, (array) ( $query->query_vars['type__in'] ?? array() ), true ) ) {
			global $wpdb;
			$clauses['where'] .= $wpdb->prepare( ' AND comment_type != %s', self::MSG_TYPE );
		}
		return $clauses;
	}

	/* ------------------------------------------------------------------ */
	/* Pages: /quests/ board, /quests/new/, /quests/{id}/, /quests/{id}/edit/ */
	/* ------------------------------------------------------------------ */

	public static function board_url( array $args = array() ): string {
		return add_query_arg( $args, home_url( '/quests/' ) );
	}

	public static function new_url(): string {
		return home_url( '/quests/new/' );
	}

	/** The quest on /quests/{id}/ or /quests/{id}/edit/, if the current visitor may see it. */
	public static function viewed(): ?WP_Post {
		$id   = absint( get_query_var( 'quest_view' ) ?: get_query_var( 'quest_sheet' ) );
		$post = self::get( $id );
		return ( $post && self::can_view( $post->ID, get_current_user_id() ) ) ? $post : null;
	}

	/** Companies can write quest sheets. Publishing needs a verified company (Quest_Companies::can_post_coop). */
	public static function can_write( int $user_id ): bool {
		return 'company' === Quest_Accounts::role_of( $user_id ) && user_can( $user_id, 'quest_create_coop' );
	}

	public static function template_include( string $template ): string {
		if ( get_query_var( 'quest_board' ) ) {
			status_header( 200 );
			return QUEST_CORE_DIR . 'templates/quest-board.php';
		}
		$sheet = get_query_var( 'quest_sheet' );
		if ( $sheet ) {
			if ( ! is_user_logged_in() ) {
				wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( home_url( add_query_arg( array() ) ) ), Quest_Accounts::url( 'login' ) ) );
				exit;
			}
			$uid = get_current_user_id();
			$ok  = 'new' === $sheet ? self::can_write( $uid ) : ( self::viewed() && self::is_company( (int) $sheet, $uid ) && in_array( self::state( (int) $sheet ), array( 'draft', 'recruiting' ), true ) );
			if ( $ok ) {
				status_header( 200 );
				return QUEST_CORE_DIR . 'templates/quest-sheet.php';
			}
			return self::not_found( $template );
		}
		if ( get_query_var( 'quest_view' ) ) {
			if ( ! self::viewed() ) {
				return self::not_found( $template );
			}
			status_header( 200 );
			return QUEST_CORE_DIR . 'templates/quest-page.php';
		}
		return $template;
	}

	private static function not_found( string $template ): string {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		return get_404_template() ?: $template;
	}

	public static function document_title( string $title ): string {
		$name = get_bloginfo( 'name' );
		if ( get_query_var( 'quest_board' ) ) {
			return __( 'Quest board', 'quest-core' ) . ' · ' . $name;
		}
		if ( 'new' === get_query_var( 'quest_sheet' ) ) {
			return __( 'New Co-op quest', 'quest-core' ) . ' · ' . $name;
		}
		$post = ( get_query_var( 'quest_view' ) || get_query_var( 'quest_sheet' ) ) ? self::viewed() : null;
		return $post ? get_the_title( $post ) . ' · ' . $name : $title;
	}

	/**
	 * Open quests on the board: recruiting, open to everyone, newest first.
	 *
	 * @return array{posts: WP_Post[], total: int, pages: int}
	 */
	public static function board( array $f, int $page = 1, int $per = 12 ): array {
		$meta = array(
			array( 'key' => '_q_state', 'value' => 'recruiting' ),
			array( 'key' => '_q_open', 'value' => '1' ),
		);
		if ( ! empty( $f['snipe'] ) ) {
			$meta[] = array( 'key' => '_q_open_roles', 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC' );
		}
		if ( ! empty( $f['category'] ) ) {
			$meta[] = array( 'key' => '_q_category', 'value' => (int) $f['category'], 'type' => 'NUMERIC' );
		}
		if ( ! empty( $f['size'] ) && isset( self::sizes()[ $f['size'] ] ) ) {
			$sizes = self::sizes();
			$keys  = array_keys( $sizes );
			$at    = array_search( $f['size'], $keys, true );
			$from  = $sizes[ $f['size'] ]['from'] * Quest_Finances::MINOR;
			$meta[] = array( 'key' => '_q_budget', 'value' => $from, 'compare' => '>=', 'type' => 'NUMERIC' );
			if ( isset( $keys[ $at + 1 ] ) ) {
				$meta[] = array( 'key' => '_q_budget', 'value' => $sizes[ $keys[ $at + 1 ] ]['from'] * Quest_Finances::MINOR, 'compare' => '<', 'type' => 'NUMERIC' );
			}
		}
		$args = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			's'              => (string) ( $f['q'] ?? '' ),
			'meta_query'     => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery
			'posts_per_page' => $per,
			'paged'          => max( 1, $page ),
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( ! empty( $f['ids'] ) ) { // Boosted spots: the same filters, among these quests only.
			$args['post__in'] = array_map( 'intval', $f['ids'] );
			$args['paged']    = 1;
		}
		$q = new WP_Query( Quest_Sanctions::without_hidden( $args ) );
		return array( 'posts' => $q->posts, 'total' => (int) $q->found_posts, 'pages' => (int) $q->max_num_pages );
	}

	/** 0.31.0: count open roles on quests saved before _q_open_roles existed (board filter). */
	public static function backfill_open_roles(): void {
		$ids = get_posts( array( 'post_type' => self::POST_TYPE, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_query' => array( array( 'key' => '_q_open_roles', 'compare' => 'NOT EXISTS' ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		foreach ( $ids as $id ) {
			update_post_meta( (int) $id, '_q_open_roles', count( array_filter( self::roles( (int) $id ), fn( $r ) => 'open' === $r['status'] ) ) );
		}
	}

	/** What a quest shows in the header search suggestions. */
	public static function search_card( int $id ): array {
		$company = self::company( $id );
		$size    = self::size( self::budget( $id ) );
		return array(
			'id'      => $id,
			'name'    => get_the_title( $id ),
			'url'     => self::url( $id ),
			'avatar'  => Quest_Profiles::image_url( $company, 'quest_avatar', 'thumbnail' ),
			'initial' => mb_strtoupper( mb_substr( self::name( $company ), 0, 1 ) ),
			'type'    => __( 'Co-op quest', 'quest-core' ),
			'line'    => implode( ' · ', array( self::name( $company ), self::sizes()[ $size ]['label'], Quest_Finances::money( self::budget( $id ) ) ) ),
			'quest'   => true,
		);
	}

	/** Company Overview: its recruiting quests. */
	public static function open_for_company( array $list, int $company_id ): array {
		$viewer = get_current_user_id();
		foreach ( self::for_member( $company_id, array( 'recruiting' ) ) as $post ) {
			if ( ! self::is_open( $post->ID ) && ! self::is_company( $post->ID, $viewer ) ) {
				continue;
			}
			$roles = self::roles( $post->ID );
			$size  = self::size( self::budget( $post->ID ) );
			$list[] = array(
				'title'     => get_the_title( $post ),
				'url'       => self::url( $post->ID ),
				/* translators: %s: Small, Medium, Large or Epic */
				'size'      => sprintf( _x( '%s quest', 'quest size', 'quest-core' ), self::sizes()[ $size ]['label'] ),
				'team'      => count( $roles ),
				'pay'       => Quest_Finances::money( self::budget( $post->ID ) ),
				'days_left' => self::days_left( $post->ID ),
			);
		}
		return $list;
	}

	public static function days_left( int $id ): ?int {
		$due = self::deadline( $id );
		if ( ! $due ) {
			return null;
		}
		return (int) ( new DateTimeImmutable( Quest_Availability::today(), wp_timezone() ) )->diff( new DateTimeImmutable( $due, wp_timezone() ) )->format( '%r%a' );
	}

	/** Pay as typed on the sheet ("450", "450,5", "1 200.250") to millimes. */
	public static function parse_tnd( string $raw ): int {
		$raw = str_replace( array( ' ', "\u{00A0}" ), '', trim( $raw ) );
		$raw = str_replace( ',', '.', $raw );
		if ( '' === $raw || ! preg_match( '/^\d{1,7}(\.\d{1,3})?$/', $raw ) ) {
			return -1;
		}
		return (int) round( (float) $raw * Quest_Finances::MINOR );
	}

	/** Top-level specialty categories for the sheet and board filters. @return WP_Term[] */
	public static function categories(): array {
		return array_map( fn( $g ) => $g['term'], Quest_Specialties::grouped() );
	}

	/* ------------------------------------------------------------------ */
	/* Forms                                                               */
	/* ------------------------------------------------------------------ */

	public static function handle_forms(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['quest_action'] ) || ! is_user_logged_in() ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['quest_action'] ) );
		if ( ! str_starts_with( $action, 'coop_' ) ) {
			return;
		}
		if ( ! isset( $_POST['_quest_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_quest_nonce'] ) ), 'quest_' . $action ) ) {
			wp_die( esc_html__( 'Your session expired. Please go back and try again.', 'quest-core' ) );
		}
		$uid = get_current_user_id();
		$id  = absint( $_POST['quest_id'] ?? 0 );

		if ( 'coop_sheet' === $action ) {
			self::handle_sheet( $uid, $id );
			return;
		}

		$post = self::get( $id );
		if ( ! $post || ! self::can_view( $id, $uid ) ) {
			wp_die( esc_html__( 'This quest is not available.', 'quest-core' ) );
		}
		$company = self::is_company( $id, $uid );
		$team    = self::on_team( $id, $uid );
		$text    = sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) );
		$rid     = self::clean_rid( (string) wp_unslash( $_POST['role'] ?? '' ) );
		$result  = new WP_Error( 'quest_denied', __( 'You can\'t do that on this quest.', 'quest-core' ) );
		$done    = '';
		$anchor  = '';

		switch ( $action ) {
			case 'coop_publish':
				if ( $company ) {
					$result = Quest_Companies::can_post_coop( $uid )
						? self::publish( $id, $uid )
						: new WP_Error( 'quest_verify', __( 'Only verified companies can publish Co-op quests. Send your company for verification in Edit profile, Company tab.', 'quest-core' ) );
					$done = __( 'Published. Creators can now see your quest.', 'quest-core' );
				}
				break;
			case 'coop_invite':
				if ( $company ) {
					$cid    = absint( $_POST['creator_id'] ?? 0 );
					$who    = $cid ? ( 'creator' === Quest_Accounts::role_of( $cid ) ? $cid : new WP_Error( 'quest_invite', __( 'Only creators can be invited.', 'quest-core' ) ) ) : self::find_creator( sanitize_text_field( wp_unslash( $_POST['creator'] ?? '' ) ) );
					$result = is_wp_error( $who ) ? $who : self::invite( $id, $rid, $who, $uid );
					$done   = __( 'Invite sent. The creator can accept or decline from the quest page.', 'quest-core' );
					$anchor = 'team';
				}
				break;
			case 'coop_add_role':
				if ( $company ) {
					$spec   = absint( $_POST['specialty'] ?? 0 );
					$spec   = ( Quest_Specialties::is_type( $spec, 'specialty' ) || Quest_Specialties::is_type( $spec, 'occupation' ) ) ? $spec : 0;
					$result = self::add_role( $id, $uid, mb_substr( sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ), 0, 80 ), $spec, self::parse_tnd( sanitize_text_field( wp_unslash( $_POST['pay'] ?? '' ) ) ) );
					$done   = __( 'Role added. Use its + box to find a creator for it.', 'quest-core' );
					$anchor = 'team';
				}
				break;
			case 'coop_respond':
				$accept = 'accept' === sanitize_key( wp_unslash( $_POST['answer'] ?? '' ) );
				$result = self::respond( $id, $uid, $accept );
				$done   = $accept ? __( 'You joined the team. The days are now booked on your calendar.', 'quest-core' ) : __( 'Invite declined.', 'quest-core' );
				break;
			case 'coop_unassign':
				$roles = self::roles( $id );
				if ( $company || ( isset( $roles[ $rid ] ) && (int) $roles[ $rid ]['creator'] === $uid ) ) {
					$result = self::unassign( $id, $rid, $uid );
					$done   = __( 'Role freed.', 'quest-core' );
					$anchor = 'team';
				}
				break;
			case 'coop_fund':
				if ( $company ) {
					$result = self::fund( $id, $uid );
					$done   = __( 'Funded (test payment). Start the work when the team is ready.', 'quest-core' );
				}
				break;
			case 'coop_kickoff':
				if ( $company ) {
					$result = self::kick_off( $id, $uid );
					$done   = __( 'Work started. Good luck, team!', 'quest-core' );
				}
				break;
			case 'coop_objective':
				$index = absint( $_POST['index'] ?? -1 );
				$anchor = 'objective-' . $index;
				$what   = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
				if ( $company && in_array( $what, array( 'done', 'reopen' ), true ) ) {
					$result = self::mark_objective( $id, $index, $uid, 'done' === $what );
					$left   = array_filter( self::objectives( $id ), fn( $o ) => empty( $o['done'] ) );
					if ( 'done' !== $what ) {
						$done = __( 'Objective reopened.', 'quest-core' );
					} else {
						$done = $left ? __( 'Objective marked done. On to the next one!', 'quest-core' ) : __( 'Objective marked done. That was the last one!', 'quest-core' );
					}
				} elseif ( $team && 'send' === $what ) {
					$files = self::upload_many( 'files', 'work', $id );
					if ( is_wp_error( $files ) ) {
						$result = $files;
					} elseif ( ! $files ) {
						$result = new WP_Error( 'quest_files', __( 'Choose at least one file to send.', 'quest-core' ) );
					} else {
						$result = self::send_objective_files( $id, $index, $uid, $files, mb_substr( $text, 0, 2000 ) );
						if ( is_wp_error( $result ) ) {
							array_map( fn( $f ) => wp_delete_attachment( $f, true ), $files );
						}
						$done = __( 'Files sent. The company marks the objective done when it is happy.', 'quest-core' );
					}
				} elseif ( $team && 'unsend' === $what ) {
					$result = self::remove_objective_file( $id, $index, absint( $_POST['file'] ?? 0 ), $uid );
					$done   = __( 'File removed.', 'quest-core' );
				}
				break;
			case 'coop_message':
				if ( self::is_participant( $id, $uid ) && ! in_array( self::state( $id ), array( 'draft', 'cancelled' ), true ) ) {
					$file = self::upload_file( 'file', $id );
					if ( is_wp_error( $file ) ) {
						$result = $file;
					} elseif ( '' === trim( $text ) && ! $file ) {
						$result = new WP_Error( 'quest_msg', __( 'Write a message or add a file.', 'quest-core' ) );
					} else {
						$result = self::add_message( $id, $uid, mb_substr( $text, 0, 4000 ), (int) $file );
					}
					$anchor = 'messages';
				}
				break;
			case 'coop_submit':
				if ( $team ) {
					$file   = self::upload_file( 'file', $id );
					$result = is_wp_error( $file ) ? $file : self::submit( $id, $uid, mb_substr( $text, 0, 4000 ), (int) $file );
					$done   = __( 'Delivery sent. The company will review it.', 'quest-core' );
				}
				break;
			case 'coop_changes':
				if ( $company ) {
					$result = self::ask_changes( $id, $uid, mb_substr( $text, 0, 4000 ) );
					$done   = __( 'Changes asked. The team sees your note in the messages.', 'quest-core' );
				}
				break;
			case 'coop_approve':
				if ( $company ) {
					$result = self::approve( $id, $uid );
					$done   = __( 'Quest completed! Now review each creator below.', 'quest-core' );
				}
				break;
			case 'coop_cancel':
				if ( $company ) {
					$result = self::cancel( $id, $uid, mb_substr( $text, 0, 500 ) );
					$done   = __( 'Quest cancelled.', 'quest-core' );
				}
				break;
			case 'coop_dispute':
				if ( $company || $team ) {
					$result = self::dispute( $id, $uid, mb_substr( $text, 0, 2000 ) );
					$done   = __( 'Dispute opened. The Quest team will contact you.', 'quest-core' );
				}
				break;
		}

		if ( is_wp_error( $result ) ) {
			Quest_Profiles::notice( 'error', $result->get_error_message() );
		} elseif ( $done ) {
			Quest_Profiles::notice( 'success', $done );
		}
		wp_safe_redirect( self::url( $id ) . ( $anchor ? '#' . $anchor : '' ) );
		exit;
	}

	/** Role ids are letters and digits ("r" + random). */
	public static function clean_rid( string $raw ): string {
		return substr( (string) preg_replace( '/[^A-Za-z0-9]/', '', $raw ), 0, 20 );
	}

	/** A creator by username, profile name or exact display name. */
	private static function find_creator( string $text ) {
		$text = trim( $text );
		if ( '' === $text ) {
			return new WP_Error( 'quest_invite', __( 'Type the creator’s name.', 'quest-core' ) );
		}
		$slug = sanitize_title( preg_replace( '#^.*/u/#', '', untrailingslashit( $text ) ) );
		$user = get_user_by( 'slug', $slug ) ?: get_user_by( 'login', $text );
		if ( $user && 'creator' === Quest_Accounts::role_of( $user->ID ) ) {
			return (int) $user->ID;
		}
		$found = array_values( array_filter(
			Quest_Members::search( $text, 'creator', 1, 10 )['users'] ?? array(),
			fn( $u ) => mb_strtolower( $u->display_name ) === mb_strtolower( $text )
		) );
		if ( 1 === count( $found ) ) {
			return (int) $found[0]->ID;
		}
		return new WP_Error( 'quest_invite', count( $found ) > 1
			? __( 'Several creators have that name. Paste the link to their profile instead.', 'quest-core' )
			/* translators: %s: what was typed */
			: sprintf( __( 'No creator called “%s”. Check the spelling, or paste the link to their profile.', 'quest-core' ), $text ) );
	}

	/**
	 * File types creators can send on objectives: everything WordPress allows,
	 * plus common design, video, 3D, font and archive formats. Code and
	 * programs (php, js, html, svg, exe…) stay blocked.
	 */
	public static function any_mimes(): array {
		$extra = array(
			'psd'     => 'image/vnd.adobe.photoshop',
			'ai'      => 'application/postscript',
			'eps'     => 'application/postscript',
			'indd'    => 'application/x-indesign',
			'fig'     => 'application/octet-stream',
			'sketch'  => 'application/octet-stream',
			'xd'      => 'application/octet-stream',
			'aep'     => 'application/octet-stream',
			'prproj'  => 'application/octet-stream',
			'drp'     => 'application/octet-stream',
			'blend'   => 'application/octet-stream',
			'fbx'     => 'application/octet-stream',
			'obj'     => 'application/octet-stream',
			'stl'     => 'application/octet-stream',
			'glb'     => 'model/gltf-binary',
			'rar'     => 'application/vnd.rar',
			'7z'      => 'application/x-7z-compressed',
			'ttf|otf' => 'font/ttf',
			'woff'    => 'font/woff',
			'woff2'   => 'font/woff2',
			'srt|vtt' => 'text/plain',
			'mkv'     => 'video/x-matroska',
			'heic'    => 'image/heic',
			'raw|cr2|nef|arw|dng' => 'image/x-raw',
		);
		$all = array_merge( get_allowed_mime_types(), $extra );
		foreach ( $all as $ext => $type ) {
			if ( preg_match( '/(^|\|)(php\d?|phtml|phar|js|mjs|html?|svgz?|xml|exe|msi|bat|cmd|sh|com|scr|jar|swf)(\||$)/i', $ext ) ) {
				unset( $all[ $ext ] );
			}
		}
		return (array) apply_filters( 'quest_objective_mimes', $all );
	}

	/**
	 * Up to MAX_UPLOAD_AT_ONCE files from a multiple file field (name="files[]"),
	 * stored privately (Quest_Files) as $kind 'work' of quest $of, or 'order' of order $of.
	 *
	 * @return int[]|WP_Error attachment ids
	 */
	public static function upload_many( string $field, string $kind, int $of ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked in handle_forms(); names sanitised below.
		$raw = $_FILES[ $field ] ?? null;
		if ( ! $raw || ! is_array( $raw['name'] ) ) {
			return array();
		}
		if ( ! current_user_can( 'quest_upload' ) ) {
			return new WP_Error( 'quest_upload', __( 'You can\'t upload files.', 'quest-core' ) );
		}
		$names = array_values( array_filter( $raw['name'], 'strlen' ) );
		if ( count( $names ) > self::MAX_UPLOAD_AT_ONCE ) {
			/* translators: %d: number of files */
			return new WP_Error( 'quest_upload', sprintf( __( 'Send up to %d files at a time.', 'quest-core' ), self::MAX_UPLOAD_AT_ONCE ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$mimes = self::any_mimes();
		$ids   = array();
		$error = null;
		foreach ( array_keys( $raw['name'] ) as $k ) {
			if ( '' === (string) $raw['name'][ $k ] ) {
				continue;
			}
			$name = sanitize_file_name( wp_unslash( $raw['name'][ $k ] ) );
			if ( UPLOAD_ERR_OK !== (int) $raw['error'][ $k ] ) {
				/* translators: %s: file name */
				$error = new WP_Error( 'quest_upload', sprintf( __( '“%s” could not be uploaded. It may be too big for the server.', 'quest-core' ), $name ) );
				break;
			}
			if ( (int) $raw['size'][ $k ] > self::MAX_FILES_MB * MB_IN_BYTES ) {
				/* translators: 1: file name, 2: size in megabytes */
				$error = new WP_Error( 'quest_upload', sprintf( __( '“%1$s” is too big. Files can be up to %2$d MB.', 'quest-core' ), $name, self::MAX_FILES_MB ) );
				break;
			}
			$check = wp_check_filetype( $name, $mimes );
			if ( ! $check['type'] ) {
				/* translators: %s: file name */
				$error = new WP_Error( 'quest_upload', sprintf( __( '“%s”: that file type isn\'t allowed.', 'quest-core' ), $name ) );
				break;
			}
			$_FILES['quest_one'] = array(
				'name'     => $name,
				'type'     => $check['type'],
				'tmp_name' => $raw['tmp_name'][ $k ],
				'error'    => (int) $raw['error'][ $k ],
				'size'     => (int) $raw['size'][ $k ],
			);
			// Real-type sniffing rejects many design formats (PSD, AI, FIG…); the extension list above is the gate.
			$id = media_handle_upload( 'quest_one', 0, array(), array( 'test_form' => false, 'test_type' => false, 'mimes' => $mimes ) );
			if ( is_wp_error( $id ) ) {
				$error = $id;
				break;
			}
			// Without type sniffing WordPress leaves the type empty: set it from the extension,
			// then build image sizes so pictures can show as pictures.
			wp_update_post( array( 'ID' => (int) $id, 'post_mime_type' => $check['type'] ) );
			if ( str_starts_with( $check['type'], 'image/' ) || str_starts_with( $check['type'], 'video/' ) ) {
				wp_update_attachment_metadata( (int) $id, wp_generate_attachment_metadata( (int) $id, (string) get_attached_file( (int) $id ) ) );
			}
			$ids[] = (int) $id;
		}
		unset( $_FILES['quest_one'] );
		// phpcs:enable
		if ( $error ) {
			array_map( fn( $f ) => wp_delete_attachment( $f, true ), $ids );
			return $error;
		}
		return Quest_Files::protect_new( $ids, $kind, $of );
	}

	/** Optional file on a message or delivery: images, PDF, ZIP or video, up to 50 MB. */
	private static function upload_file( string $field, int $quest ) {
		$id = Quest_Profiles::upload( $field, array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf', 'application/zip', 'video/mp4', 'video/webm' ), self::MAX_FILES_MB );
		if ( ! $id || is_wp_error( $id ) ) {
			return $id;
		}
		$kept = Quest_Files::protect_new( array( $id ), 'message', $quest );
		return is_wp_error( $kept ) ? $kept : $id;
	}

	/** Save the quest sheet, then publish when asked. */
	private static function handle_sheet( int $uid, int $id ): void {
		if ( ! self::can_write( $uid ) || ( $id && ! self::is_company( $id, $uid ) ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'quest-core' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in handle_forms().
		$p      = wp_unslash( $_POST );
		$errors = array();
		$data   = array(
			'title'        => mb_substr( sanitize_text_field( (string) ( $p['title'] ?? '' ) ), 0, 120 ),
			'description'  => mb_substr( sanitize_textarea_field( (string) ( $p['description'] ?? '' ) ), 0, 5000 ),
			'deliverables' => mb_substr( sanitize_textarea_field( (string) ( $p['deliverables'] ?? '' ) ), 0, 2000 ),
			'category'     => absint( $p['category'] ?? 0 ),
			'start'        => sanitize_text_field( (string) ( $p['start'] ?? '' ) ),
			'deadline'     => sanitize_text_field( (string) ( $p['deadline'] ?? '' ) ),
			'revisions'    => min( 10, absint( $p['revisions'] ?? 2 ) ),
			'open'         => ! empty( $p['open'] ),
			'roles'        => array(),
			'objectives'   => array(),
			'remove'       => array_values( array_filter( array_map( array( __CLASS__, 'clean_rid' ), array_map( 'strval', (array) ( $p['role_remove'] ?? array() ) ) ) ) ),
		);
		// phpcs:enable
		if ( mb_strlen( $data['title'] ) < 5 ) {
			$errors[] = __( 'Give the quest a title of at least 5 characters.', 'quest-core' );
		}
		$cat = get_term( $data['category'], Quest_Specialties::TAXONOMY );
		if ( ! $cat instanceof WP_Term || $cat->parent ) {
			$data['category'] = 0;
		}
		foreach ( array( 'start', 'deadline' ) as $k ) {
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $data[ $k ] ) ) {
				$data[ $k ] = '';
			}
		}
		if ( ! $data['start'] || ! $data['deadline'] ) {
			$errors[] = __( 'Pick a start date and a deadline.', 'quest-core' );
		} elseif ( $data['deadline'] < $data['start'] ) {
			$errors[] = __( 'The deadline must be on or after the start date.', 'quest-core' );
		}

		$titles = (array) ( $p['role_title'] ?? array() );
		$specs  = (array) ( $p['role_specialty'] ?? array() );
		$pays   = (array) ( $p['role_pay'] ?? array() );
		$ids    = (array) ( $p['role_id'] ?? array() );
		foreach ( $titles as $i => $t ) {
			if ( in_array( self::clean_rid( (string) ( $ids[ $i ] ?? '' ) ), $data['remove'], true ) ) {
				continue; // Ticked "Remove": a change the creator on it has to confirm.
			}
			$t   = mb_substr( sanitize_text_field( (string) $t ), 0, 80 );
			$pay = self::parse_tnd( (string) ( $pays[ $i ] ?? '' ) );
			if ( '' === $t && $pay <= 0 ) {
				continue; // Empty row.
			}
			if ( '' === $t ) {
				$errors[] = __( 'Each role needs a name, e.g. Video editor.', 'quest-core' );
				continue;
			}
			if ( $pay <= 0 ) {
				/* translators: %s: role name */
				$errors[] = sprintf( __( 'Set the pay for %s in TND.', 'quest-core' ), $t );
				continue;
			}
			$spec = absint( $specs[ $i ] ?? 0 );
			$data['roles'][] = array(
				'id'        => self::clean_rid( (string) ( $ids[ $i ] ?? '' ) ),
				'title'     => $t,
				'specialty' => ( Quest_Specialties::is_type( $spec, 'specialty' ) || Quest_Specialties::is_type( $spec, 'occupation' ) ) ? $spec : 0,
				'pay'       => $pay,
			);
		}
		$data['roles'] = array_slice( $data['roles'], 0, self::MAX_ROLES );

		$raw_objs = $p['objectives'] ?? array();
		$raw_objs = is_array( $raw_objs ) ? array_map( fn( $o ) => sanitize_text_field( (string) $o ), $raw_objs ) : preg_split( '/\R/', sanitize_textarea_field( (string) $raw_objs ) );
		foreach ( $raw_objs as $line ) {
			$line = trim( mb_substr( trim( $line, " \t-*•" ), 0, 160 ) );
			if ( '' !== $line && ! in_array( $line, $data['objectives'], true ) ) {
				$data['objectives'][] = $line;
			}
		}
		$data['objectives'] = array_slice( $data['objectives'], 0, self::MAX_OBJECTIVES );

		if ( $errors ) {
			set_transient( 'quest_sheet_old_' . $uid, $data + array( 'errors' => $errors ), 10 * MINUTE_IN_SECONDS );
			wp_safe_redirect( $id ? self::url( $id, 'edit' ) : self::new_url() );
			exit;
		}

		// Creators already on the quest must confirm any change first (Quest_Changes).
		if ( $id && Quest_Changes::confirmers( $id ) && in_array( self::state( $id ), array( 'draft', 'recruiting' ), true ) ) {
			$sent = Quest_Changes::propose( $id, $uid, $data );
			if ( is_wp_error( $sent ) ) {
				Quest_Profiles::notice( 'error', $sent->get_error_message() );
			} else {
				$names = implode( ', ', array_map( array( __CLASS__, 'name' ), Quest_Changes::confirmers( $id ) ) );
				/* translators: %s: creator names */
				Quest_Profiles::notice( 'success', sprintf( __( 'Changes sent to %s. They apply once confirmed; until then the quest stays as it was.', 'quest-core' ), $names ) );
			}
			wp_safe_redirect( self::url( $id ) . '#changes' );
			exit;
		}

		$saved = self::save_sheet( $uid, $id, $data );
		if ( is_wp_error( $saved ) ) {
			Quest_Profiles::notice( 'error', $saved->get_error_message() );
			wp_safe_redirect( $id ? self::url( $id ) : self::new_url() );
			exit;
		}
		$id = (int) $saved;

		if ( ! empty( $_POST['then_publish'] ) && 'draft' === self::state( $id ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$pub = Quest_Companies::can_post_coop( $uid )
				? self::publish( $id, $uid )
				: new WP_Error( 'quest_verify', __( 'Saved as a draft. Only verified companies can publish Co-op quests: send your company for verification in Edit profile, Company tab.', 'quest-core' ) );
			is_wp_error( $pub )
				? Quest_Profiles::notice( 'error', $pub->get_error_message() )
				: Quest_Profiles::notice( 'success', self::is_open( $id ) ? __( 'Published on the quest board. Invite creators from the Team box.', 'quest-core' ) : __( 'Published. Invite creators from the Team box.', 'quest-core' ) );
		} else {
			Quest_Profiles::notice( 'success', 'draft' === self::state( $id ) ? __( 'Draft saved. Only you can see it.', 'quest-core' ) : __( 'Quest sheet saved.', 'quest-core' ) );
		}
		wp_safe_redirect( self::url( $id ) );
		exit;
	}

	/** Old values and errors after a sheet failed to save. */
	public static function take_old( int $uid ): array {
		$old = get_transient( 'quest_sheet_old_' . $uid );
		delete_transient( 'quest_sheet_old_' . $uid );
		return is_array( $old ) ? $old : array();
	}

	/* ------------------------------------------------------------------ */
	/* Creator finder (the "+" box on an open role)                        */
	/* ------------------------------------------------------------------ */

	/** Sort orders for the finder. */
	public static function finder_sorts(): array {
		return array(
			'rating' => __( 'Best rating', 'quest-core' ),
			'level'  => __( 'Highest level', 'quest-core' ),
			'coop'   => __( 'Most Co-op quests', 'quest-core' ),
			'new'    => __( 'Newest', 'quest-core' ),
		);
	}

	/**
	 * Creators matching the finder filters.
	 *
	 * @param array $f q, category, specialty, level (min), overall (min /100), stat + stat_min (/20), free (on the quest dates), sort.
	 */
	public static function find_creators( int $quest_id, array $f, int $limit = 20 ): array {
		$args = array( 'role__in' => array( Quest_Roles::CREATOR ), 'number' => 300, 'orderby' => 'registered', 'order' => 'DESC', 'exclude' => Quest_Sanctions::hidden_ids() );
		if ( '' !== ( $f['q'] ?? '' ) ) {
			$args['search']         = '*' . $f['q'] . '*';
			$args['search_columns'] = array( 'display_name', 'user_nicename' );
		}
		$users  = ( new WP_User_Query( $args ) )->get_results();
		$start  = self::start( $quest_id );
		$end    = self::deadline( $quest_id );
		$span   = ( $start && $end ) ? (int) ( new DateTimeImmutable( $start ) )->diff( new DateTimeImmutable( $end ) )->days + 1 : 0;
		$taken  = array_map( fn( $r ) => (int) $r['creator'], array_filter( self::roles( $quest_id ), fn( $r ) => 'open' !== $r['status'] ) );
		$out    = array();
		foreach ( $users as $u ) {
			$id     = (int) $u->ID;
			$skills = Quest_Profiles::specialties( $id );
			$terms  = array_merge( $skills['occupation'] ? array( $skills['occupation'] ) : array(), $skills['specialties'] );
			$ids    = array_map( fn( $t ) => (int) $t->term_id, $terms );
			$cats   = array_map( fn( $t ) => (int) $t->parent, $terms );
			if ( ! empty( $f['specialty'] ) && ! in_array( (int) $f['specialty'], $ids, true ) ) {
				continue;
			}
			if ( ! empty( $f['category'] ) && ! in_array( (int) $f['category'], $cats, true ) ) {
				continue;
			}
			$level = Quest_Profiles::level( $id );
			if ( ! empty( $f['level'] ) && $level < (int) $f['level'] ) {
				continue;
			}
			$stats   = Quest_Rewards::stats( $id, 'creator' );
			$overall = Quest_Rewards::overall( $stats );
			if ( ! empty( $f['overall'] ) && ( null === $overall || $overall < (int) $f['overall'] ) ) {
				continue;
			}
			if ( ! empty( $f['stat'] ) && isset( $stats[ $f['stat'] ] ) && ! empty( $f['stat_min'] ) ) {
				if ( ! $stats[ $f['stat'] ]['count'] || $stats[ $f['stat'] ]['avg'] < (float) $f['stat_min'] ) {
					continue;
				}
			}
			$free = null;
			if ( $span > 0 && $span <= 366 ) {
				$days = Quest_Availability::days( $id, $start, $span );
				$free = ! array_intersect( array_values( $days ), array( 'booked', 'unavailable' ) );
				if ( ! empty( $f['free'] ) && ! $free ) {
					continue;
				}
			}
			$border = Quest_Profiles::border( $id );
			$top    = $stats;
			uasort( $top, fn( $a, $b ) => $b['avg'] <=> $a['avg'] );
			$out[]  = array(
				'id'          => $id,
				'name'        => $u->display_name,
				'url'         => Quest_Profiles::profile_url( $id ),
				'avatar'      => Quest_Profiles::image_url( $id, 'quest_avatar', 'thumbnail' ),
				'initial'     => mb_strtoupper( mb_substr( $u->display_name, 0, 1 ) ),
				'level'       => $level,
				'xp'          => Quest_Rewards::xp( $id ),
				'rank'        => 'plain' === $border ? '' : Quest_Profiles::border_label( $border ),
				'border'      => $border,
				'overall'     => $overall,
				'coop'        => (int) get_user_meta( $id, 'quest_count_coop_done', true ),
				'stats'       => array_values( array_map( fn( $s ) => array( 'label' => $s['label'], 'avg' => round( $s['avg'], 1 ) ), array_slice( array_filter( $top, fn( $s ) => $s['count'] > 0 ), 0, 3 ) ) ),
				'specialties' => array_slice( array_map( fn( $t ) => $t->name, $terms ), 0, 4 ),
				'free'        => $free,
				'on_quest'    => in_array( $id, $taken, true ),
				'registered'  => strtotime( $u->user_registered ),
			);
		}
		$sort = (string) ( $f['sort'] ?? 'rating' );
		usort( $out, function ( $a, $b ) use ( $sort ) {
			switch ( $sort ) {
				case 'level':
					return array( $b['level'], $b['xp'] ) <=> array( $a['level'], $a['xp'] );
				case 'coop':
					return $b['coop'] <=> $a['coop'];
				case 'new':
					return $b['registered'] <=> $a['registered'];
				default:
					return array( $b['overall'] ?? -1, $b['level'] ) <=> array( $a['overall'] ?? -1, $a['level'] );
			}
		} );
		// Boosted creator profiles that pass the same filters get 2 reserved "Recommended" spots.
		$by_id = array_column( $out, null, 'id' );
		$items = Quest_Boosts::fill(
			array( 'profile' ),
			array_slice( $out, 0, $limit ),
			fn( $c ) => array( 'profile', (int) $c['id'] ),
			fn( array $ids ) => array_intersect_key( $by_id, array_flip( $ids ) ),
			array( 2, 7 )
		);
		foreach ( $items as &$c ) {
			$c['recommended'] = Quest_Boosts::running_for( 'profile', (int) $c['id'] ) ? __( 'Recommended', 'quest-core' ) : '';
			$c['url']         = Quest_Boosts::link( $c['url'], 'profile', (int) $c['id'] );
		}
		unset( $c );
		return array( 'total' => count( $out ), 'items' => $items );
	}

	public static function ajax_finder(): void {
		$id  = absint( $_GET['quest'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		$uid = get_current_user_id();
		if ( ! check_ajax_referer( 'quest_finder_' . $id, 'nonce', false ) || ! self::get( $id ) || ! self::is_company( $id, $uid ) ) {
			wp_send_json_error( array( 'message' => __( 'You can\'t search for this quest.', 'quest-core' ) ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked above.
		$stat = sanitize_key( wp_unslash( $_GET['stat'] ?? '' ) );
		$f    = array(
			'q'         => mb_substr( trim( sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ) ), 0, 60 ),
			'category'  => absint( $_GET['category'] ?? 0 ),
			'specialty' => absint( $_GET['specialty'] ?? 0 ),
			'level'     => min( 200, absint( $_GET['level'] ?? 0 ) ),
			'overall'   => min( 100, absint( $_GET['overall'] ?? 0 ) ),
			'stat'      => isset( Quest_Rewards::stat_keys( 'creator' )[ $stat ] ) ? $stat : '',
			'stat_min'  => min( 20, absint( $_GET['stat_min'] ?? 0 ) ),
			'free'      => ! empty( $_GET['free'] ),
			'sort'      => isset( self::finder_sorts()[ sanitize_key( wp_unslash( $_GET['sort'] ?? '' ) ) ] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'rating',
		);
		// phpcs:enable
		wp_send_json_success( self::find_creators( $id, $f ) );
	}

	/** Add another role (one more creator) to a quest that is still a draft or recruiting. */
	public static function add_role( int $id, int $by, string $title, int $specialty, int $pay ) {
		if ( ! in_array( self::state( $id ), array( 'draft', 'recruiting' ), true ) ) {
			return new WP_Error( 'quest_state', __( 'Roles can be added until the quest is funded.', 'quest-core' ) );
		}
		$roles = self::roles( $id );
		if ( count( $roles ) >= self::MAX_ROLES ) {
			/* translators: %d: maximum roles */
			return new WP_Error( 'quest_role', sprintf( __( 'A quest can have up to %d roles.', 'quest-core' ), self::MAX_ROLES ) );
		}
		if ( mb_strlen( $title ) < 2 ) {
			return new WP_Error( 'quest_role', __( 'Name the role, e.g. Photographer.', 'quest-core' ) );
		}
		if ( $pay <= 0 ) {
			return new WP_Error( 'quest_role', __( 'Set the pay for the role in TND.', 'quest-core' ) );
		}
		$rid           = 'r' . strtolower( wp_generate_password( 8, false, false ) );
		$roles[ $rid ] = array( 'id' => $rid, 'title' => $title, 'specialty' => $specialty, 'pay' => $pay, 'creator' => 0, 'status' => 'open', 'since' => '' );
		self::save_roles( $id, $roles );
		/* translators: 1: role, 2: pay */
		self::add_log( $id, $by, sprintf( __( 'Added the role %1$s (%2$s).', 'quest-core' ), $title, Quest_Finances::money( $pay ) ) );
		return $rid;
	}

	/* ------------------------------------------------------------------ */
	/* wp-admin: disputes                                                  */
	/* ------------------------------------------------------------------ */

	public static function meta_box(): void {
		add_meta_box( 'quest-state', __( 'Quest state', 'quest-core' ), array( __CLASS__, 'render_meta_box' ), self::POST_TYPE, 'side', 'high' );
	}

	public static function render_meta_box( WP_Post $post ): void {
		$state = self::state( $post->ID );
		echo '<p><strong>' . esc_html( self::states()[ $state ] ) . '</strong> · <a href="' . esc_url( self::url( $post->ID ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open quest page', 'quest-core' ) . '</a></p>';
		echo '<p><a class="button" href="' . esc_url( Quest_Records::quest_url( $post->ID ) ) . '">' . esc_html__( 'Conversation and history', 'quest-core' ) . '</a></p>';
		if ( 'disputed' !== $state ) {
			return;
		}
		$d = (array) get_post_meta( $post->ID, '_q_dispute', true );
		echo '<p>' . esc_html( sprintf( /* translators: 1: name, 2: reason */ __( '%1$s: %2$s', 'quest-core' ), self::name( (int) ( $d['by'] ?? 0 ) ), (string) ( $d['reason'] ?? '' ) ) ) . '</p>';
		$url = admin_url( 'admin-post.php' );
		foreach ( array( 'resume' => __( 'Back to work', 'quest-core' ), 'complete' => __( 'Mark completed', 'quest-core' ), 'cancel' => __( 'Cancel and refund', 'quest-core' ) ) as $k => $label ) {
			echo '<p><a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'quest_resolve', 'quest' => $post->ID, 'outcome' => $k ), $url ), 'quest_resolve_' . $post->ID ) ) . '">' . esc_html( $label ) . '</a></p>';
		}
	}

	public static function admin_resolve(): void {
		$id = absint( $_GET['quest'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'quest_resolve_' . $id ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'quest-core' ) );
		}
		self::resolve( $id, get_current_user_id(), sanitize_key( wp_unslash( $_GET['outcome'] ?? '' ) ), '' );
		wp_safe_redirect( get_edit_post_link( $id, 'url' ) );
		exit;
	}

	public static function name( int $user_id ): string {
		if ( Quest_Closing::is_closed( $user_id ) ) {
			return __( 'Former member', 'quest-core' );
		}
		$user = get_userdata( $user_id );
		return $user ? $user->display_name : __( 'Someone', 'quest-core' );
	}
}
