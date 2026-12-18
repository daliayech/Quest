<?php
/**
 * Finding members: the search box in the site header (live suggestions),
 * the Members page at /members/?q=…&type=…, and "View as visitor" on your own profile.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Members {

	const QUERY_VAR = 'quest_members';
	const PER_PAGE  = 24;
	const SUGGEST   = 6;

	/** Set while the owner looks at their own profile as a visitor. */
	private static int $previewer = 0;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( self::QUERY_VAR ) ) );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ) );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ) );
		add_action( 'wp_ajax_quest_member_search', array( __CLASS__, 'ajax_search' ) );
		add_action( 'wp_ajax_nopriv_quest_member_search', array( __CLASS__, 'ajax_search' ) );
		add_action( 'template_redirect', array( __CLASS__, 'visitor_view' ), 1 );
		add_action( 'wp_body_open', array( __CLASS__, 'visitor_bar' ) );
		add_filter( 'body_class', fn( $c ) => self::$previewer ? array_merge( $c, array( 'q-previewing' ) ) : $c );
	}

	public static function rewrite(): void {
		add_rewrite_rule( '^members/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
	}

	public static function url( array $args = array() ): string {
		return add_query_arg( array_filter( $args ), home_url( '/members/' ) );
	}

	/** Account types a search can filter on. */
	public static function types(): array {
		return array(
			'creator'  => __( 'Creators', 'quest-core' ),
			'company'  => __( 'Companies', 'quest-core' ),
			'explorer' => __( 'Explorers', 'quest-core' ),
		);
	}

	/**
	 * Members whose name matches. Empty text lists everyone, newest first.
	 *
	 * @return array{users: WP_User[], total: int}
	 */
	public static function search( string $text, string $type = '', int $page = 1, int $per_page = self::PER_PAGE ): array {
		$roles = array( 'creator' => Quest_Roles::CREATOR, 'company' => Quest_Roles::COMPANY, 'explorer' => Quest_Roles::EXPLORER );
		$args  = array(
			'role__in' => isset( $roles[ $type ] ) ? array( $roles[ $type ] ) : array_values( $roles ),
			'number'   => $per_page,
			'paged'    => max( 1, $page ),
			'orderby'  => '' === $text ? 'registered' : 'display_name',
			'order'    => '' === $text ? 'DESC' : 'ASC',
		);
		if ( '' !== $text ) {
			$args['search']         = '*' . $text . '*';
			$args['search_columns'] = array( 'display_name', 'user_nicename' );
		}
		$query = new WP_User_Query( $args );
		return array( 'users' => $query->get_results(), 'total' => (int) $query->get_total() );
	}

	/** What a result shows: photo, name, account type, occupation, level and rank. */
	public static function card( WP_User $user ): array {
		$id     = $user->ID;
		$role   = Quest_Accounts::role_of( $id );
		$skills = Quest_Profiles::specialties( $id );
		$labels = Quest_Roles::labels();
		$map    = array( 'creator' => Quest_Roles::CREATOR, 'company' => Quest_Roles::COMPANY, 'explorer' => Quest_Roles::EXPLORER );
		$border = Quest_Profiles::border( $id );
		$line   = 'company' === $role
			? (string) get_user_meta( $id, 'quest_company_industry', true )
			: ( $skills['occupation'] ? $skills['occupation']->name : ( $skills['specialties'] ? $skills['specialties'][0]->name : '' ) );
		return array(
			'id'     => $id,
			'name'   => $user->display_name,
			'url'    => Quest_Profiles::profile_url( $id ),
			'avatar' => Quest_Profiles::image_url( $id, 'quest_avatar', 'thumbnail' ),
			'initial'=> mb_strtoupper( mb_substr( $user->display_name, 0, 1 ) ),
			'role'   => $role,
			'type'   => $labels[ $map[ $role ] ?? '' ] ?? '',
			'line'   => $line,
			'level'  => 'explorer' === $role ? 0 : Quest_Profiles::level( $id ),
			'rank'   => 'plain' === $border ? '' : Quest_Profiles::border_label( $border ),
			'border' => $border,
			'verified' => 'company' === $role && Quest_Companies::is_verified( $id ),
		);
	}

	/** Live suggestions for the header search box. Public: profiles are public too. */
	public static function ajax_search(): void {
		$text = mb_substr( trim( sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ) ), 0, 60 ); // phpcs:ignore WordPress.Security.NonceVerification -- read-only, public data.
		if ( mb_strlen( $text ) < 2 ) {
			wp_send_json_success( array( 'items' => array(), 'more' => '' ) );
		}
		$found  = self::search( $text, '', 1, self::SUGGEST );
		$quests = class_exists( 'Quest_Quests' ) ? Quest_Quests::board( array( 'q' => $text ), 1, 4 ) : array( 'posts' => array(), 'total' => 0 );
		wp_send_json_success( array(
			'items'       => array_map( array( __CLASS__, 'card' ), $found['users'] ),
			'total'       => $found['total'],
			'more'        => self::url( array( 'q' => $text ) ),
			'quests'      => array_map( fn( $p ) => Quest_Quests::search_card( $p->ID ), $quests['posts'] ),
			'quest_total' => $quests['total'],
			'quest_more'  => class_exists( 'Quest_Quests' ) ? Quest_Quests::board_url( array( 'q' => $text ) ) : '',
		) );
	}

	/* ------------------------------------------------------------------ */
	/* Members page                                                        */
	/* ------------------------------------------------------------------ */

	public static function template_include( string $template ): string {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return $template;
		}
		status_header( 200 );
		return locate_template( 'quest/members.php' ) ?: QUEST_CORE_DIR . 'templates/members-page.php';
	}

	public static function document_title( string $title ): string {
		return get_query_var( self::QUERY_VAR ) ? __( 'Members', 'quest-core' ) . ' · ' . get_bloginfo( 'name' ) : $title;
	}

	/* ------------------------------------------------------------------ */
	/* View as visitor                                                     */
	/* ------------------------------------------------------------------ */

	public static function visitor_url( int $user_id ): string {
		return add_query_arg( 'view', 'visitor', Quest_Profiles::profile_url( $user_id ) );
	}

	/**
	 * /u/{you}/?view=visitor: the page is drawn as if nobody were logged in,
	 * so the owner sees exactly what the public sees. Only for your own profile.
	 */
	public static function visitor_view(): void {
		if ( 'visitor' !== ( $_GET['view'] ?? '' ) || ! is_user_logged_in() || ! get_query_var( Quest_Profiles::QUERY_VAR ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- read-only view.
			return;
		}
		$member = Quest_Profiles::viewed_member();
		if ( ! $member || get_current_user_id() !== $member->ID ) {
			return;
		}
		self::$previewer = $member->ID;
		nocache_headers();
		wp_set_current_user( 0 );
	}

	public static function visitor_bar(): void {
		if ( ! self::$previewer ) {
			return;
		}
		?>
		<div class="q-previewbar" role="status">
			<span><b><?php esc_html_e( 'Visitor view.', 'quest-core' ); ?></b> <?php esc_html_e( 'This is your profile as people who are not logged in see it.', 'quest-core' ); ?></span>
			<a class="q-btn q-btn--small" href="<?php echo esc_url( Quest_Profiles::profile_url( self::$previewer ) ); ?>"><?php esc_html_e( 'Back to my view', 'quest-core' ); ?></a>
		</div>
		<?php
	}
}
