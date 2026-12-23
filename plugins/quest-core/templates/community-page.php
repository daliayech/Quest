<?php
/**
 * Feed page: /community/?type=creator|company&pg=2
 * Everyone's posts (creators and companies), shown to every signed-in account
 * (Explorers included); visitors are sent to Log in. Members who can post
 * write from the top. A theme can override this file with quest/community.php.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
$type = sanitize_key( wp_unslash( $_GET['type'] ?? '' ) );
$page = max( 1, absint( $_GET['pg'] ?? 1 ) );
// phpcs:enable
$types = array(
	''        => __( 'Everyone', 'quest-core' ),
	'creator' => __( 'Creators', 'quest-core' ),
	'company' => __( 'Companies', 'quest-core' ),
);
$type  = isset( $types[ $type ] ) ? $type : '';
$found = Quest_Feed::community( $type, $page );
$pages = max( 1, (int) ceil( $found['total'] / Quest_Feed::PAGE_SIZE ) );

// The feed partial's variables: the viewer writes from the top when they can post.
$viewer_id  = get_current_user_id();
$member     = $viewer_id ? wp_get_current_user() : null;
$member_id  = $viewer_id;
$role       = $viewer_id ? Quest_Accounts::role_of( $viewer_id ) : '';
$is_owner   = $viewer_id && Quest_Feed::can_post( $viewer_id );
$feed_posts = $found['posts'];
if ( $feed_posts && 'company' !== $type ) { // 1 boosted Solo quest in every 8 posts, only from people the viewer doesn't follow.
	$feed_posts = Quest_Boosts::fill(
		array( 'solo' ),
		$feed_posts,
		fn( $p ) => array( 'solo', (int) $p->ID ),
		function ( array $ids ) {
			$out = array();
			foreach ( get_posts( array( 'post_type' => Quest_Feed::POST_TYPE, 'post__in' => $ids, 'posts_per_page' => count( $ids ), 'post_status' => 'publish', 'meta_key' => '_quest_kind', 'meta_value' => 'solo' ) ) as $p ) { // phpcs:ignore WordPress.DB.SlowDBQuery
				$out[ (int) $p->ID ] = $p;
			}
			return $out;
		},
		array( 4, 12, 20 ),
		$viewer_id ? Quest_Follows::following( $viewer_id ) : array()
	);
}

get_header();
?>
<div class="q-members q-community">
	<header class="q-members__head">
		<h1><?php esc_html_e( 'Feed', 'quest-core' ); ?></h1>
		<p class="q-muted"><?php esc_html_e( 'What creators and companies on Quest are sharing.', 'quest-core' ); ?></p>
		<nav class="q-members__filters" aria-label="<?php esc_attr_e( 'Show posts from', 'quest-core' ); ?>">
			<?php foreach ( $types as $k => $label ) : ?>
				<a class="q-fchip" href="<?php echo esc_url( Quest_Feed::community_url( array( 'type' => $k ) ) ); ?>"<?php echo $k === $type ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
	</header>
	<?php include QUEST_CORE_DIR . 'templates/partials/feed.php'; ?>
	<?php if ( $pages > 1 ) : ?>
		<nav class="q-pager" aria-label="<?php esc_attr_e( 'Pages', 'quest-core' ); ?>">
			<?php if ( $page > 1 ) : ?><a class="q-btn q-btn--ghost" href="<?php echo esc_url( Quest_Feed::community_url( array( 'type' => $type, 'pg' => $page - 1 ) ) ); ?>"><?php esc_html_e( 'Newer posts', 'quest-core' ); ?></a><?php endif; ?>
			<span class="q-muted"><?php /* translators: 1: page, 2: pages */ echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'quest-core' ), $page, $pages ) ); ?></span>
			<?php if ( $page < $pages ) : ?><a class="q-btn q-btn--ghost" href="<?php echo esc_url( Quest_Feed::community_url( array( 'type' => $type, 'pg' => $page + 1 ) ) ); ?>"><?php esc_html_e( 'Older posts', 'quest-core' ); ?></a><?php endif; ?>
		</nav>
	<?php endif; ?>
</div>
<?php
get_footer();
