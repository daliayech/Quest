<?php
/**
 * Feed window: your quests and other creators' quests, to share and interact with.
 * The owner sees their own posts plus the creators they follow; visitors see only this member's posts.
 *
 * Expects from profile-page.php: $member, $member_id, $role, $is_owner.
 *
 * The Solo quest and social modules fill the filter quest_profile_feed with a list of arrays:
 * id, author, author_url, level, mine (bool), kind (solo|coop), title, text, when (timestamp),
 * hue (0-360, cover colour), image (URL), tags (list), likes, comments, shares, url,
 * top_comment (array: author, text).
 * Until then the Quest Badges test tool stores a sample feed in user meta.
 * Likes, saves and comments are shown but not stored yet.
 */

defined( 'ABSPATH' ) || exit;

$sample = get_user_meta( $member_id, 'quest_sample_feed', true );
$posts  = array_values( (array) apply_filters( 'quest_profile_feed', is_array( $sample ) ? $sample : array(), $member_id, $is_owner ) );
if ( ! $is_owner ) {
	$posts = array_values( array_filter( $posts, fn( $p ) => ! empty( $p['mine'] ) ) );
}
$mine_n = count( array_filter( $posts, fn( $p ) => ! empty( $p['mine'] ) ) );
?>
<div class="q-feed" data-q-feed>

	<?php if ( $is_owner && 'explorer' !== $role ) : ?>
		<section class="q-panel q-feed__compose">
			<span class="q-feed__me" aria-hidden="true"><?php echo esc_html( mb_strtoupper( mb_substr( $member->display_name, 0, 1 ) ) ); ?></span>
			<div>
				<h3 class="q-panel__title"><?php esc_html_e( 'Share your work', 'quest-core' ); ?></h3>
				<p class="q-muted q-small"><?php esc_html_e( 'Add a piece to your portfolio. Soon you can post it as a Solo quest that others review for XP.', 'quest-core' ); ?></p>
			</div>
			<a class="q-btn q-btn--amber" href="<?php echo esc_url( Quest_Profiles::edit_url( 'portfolio' ) ); ?>"><?php esc_html_e( 'Add work', 'quest-core' ); ?></a>
		</section>
	<?php endif; ?>

	<?php if ( $is_owner && $posts ) : ?>
		<div class="q-mg__filters" role="group" aria-label="<?php esc_attr_e( 'Show', 'quest-core' ); ?>" data-q-filters="feed" hidden>
			<button type="button" class="q-fchip" aria-pressed="true" data-q-filter="all"><?php esc_html_e( 'Everything', 'quest-core' ); ?></button>
			<button type="button" class="q-fchip" aria-pressed="false" data-q-filter="mine"><?php esc_html_e( 'My quests', 'quest-core' ); ?> <span class="q-num"><?php echo esc_html( number_format_i18n( $mine_n ) ); ?></span></button>
			<button type="button" class="q-fchip" aria-pressed="false" data-q-filter="others"><?php esc_html_e( 'Creators I follow', 'quest-core' ); ?> <span class="q-num"><?php echo esc_html( number_format_i18n( count( $posts ) - $mine_n ) ); ?></span></button>
		</div>
	<?php endif; ?>

	<?php if ( ! $posts ) : ?>
		<section class="q-panel">
			<h3 class="q-panel__title"><?php esc_html_e( 'Nothing in the feed yet', 'quest-core' ); ?></h3>
			<p class="q-muted"><?php echo $is_owner ? esc_html__( 'Your Solo quests and finished co-op quests show up here, next to new work from the creators you follow.', 'quest-core' ) : esc_html__( 'Solo quests and finished co-op quests from this member show up here.', 'quest-core' ); ?></p>
		</section>
	<?php else : ?>
	<ul class="q-posts">
		<?php foreach ( $posts as $p ) :
			$p     = (array) $p;
			$id    = sanitize_html_class( (string) ( $p['id'] ?? md5( (string) ( $p['title'] ?? '' ) ) ) );
			$mine  = ! empty( $p['mine'] );
			$name  = $mine ? $member->display_name : (string) ( $p['author'] ?? '' );
			$when  = ! empty( $p['when'] ) ? (int) $p['when'] : 0;
			$link  = (string) ( $p['url'] ?? '' );
			?>
			<li class="q-post" data-q-group="<?php echo $mine ? 'mine' : 'others'; ?>" data-q-post="<?php echo esc_attr( $id ); ?>">
				<article class="q-panel">
					<header class="q-post__head">
						<span class="q-post__pic" aria-hidden="true"><?php echo esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ); ?></span>
						<span class="q-post__who">
							<?php if ( ! $mine && ! empty( $p['author_url'] ) ) : ?>
								<a href="<?php echo esc_url( (string) $p['author_url'] ); ?>"><b><?php echo esc_html( $name ); ?></b></a>
							<?php else : ?>
								<b><?php echo esc_html( $name ); ?></b>
							<?php endif; ?>
							<span class="q-muted q-small">
								<?php if ( ! empty( $p['level'] ) ) : ?><?php /* translators: short for "level" */ esc_html_e( 'LV', 'quest-core' ); ?> <?php echo esc_html( number_format_i18n( (int) $p['level'] ) ); ?> · <?php endif; ?>
								<?php if ( $when ) : ?><time datetime="<?php echo esc_attr( gmdate( 'c', $when ) ); ?>"><?php /* translators: %s: time span such as "3 hours" */ echo esc_html( sprintf( __( '%s ago', 'quest-core' ), human_time_diff( $when ) ) ); ?></time><?php endif; ?>
							</span>
						</span>
						<span class="q-post__kind q-post__kind--<?php echo esc_attr( 'coop' === ( $p['kind'] ?? '' ) ? 'coop' : 'solo' ); ?>"><?php echo 'coop' === ( $p['kind'] ?? '' ) ? esc_html__( 'Co-op', 'quest-core' ) : esc_html__( 'Solo', 'quest-core' ); ?></span>
					</header>

					<div class="q-post__cover" style="--q-hue: <?php echo esc_attr( (string) (int) ( $p['hue'] ?? 270 ) ); ?>"<?php echo ! empty( $p['image'] ) ? ' data-img' : ''; ?>>
						<?php if ( ! empty( $p['image'] ) ) : ?>
							<img src="<?php echo esc_url( (string) $p['image'] ); ?>" alt="" loading="lazy">
						<?php endif; ?>
					</div>

					<h3 class="q-post__title"><?php if ( $link ) : ?><a href="<?php echo esc_url( $link ); ?>"><?php endif; ?><?php echo esc_html( (string) ( $p['title'] ?? '' ) ); ?><?php if ( $link ) : ?></a><?php endif; ?></h3>
					<?php if ( ! empty( $p['text'] ) ) : ?>
						<p class="q-post__text"><?php echo esc_html( (string) $p['text'] ); ?></p>
					<?php endif; ?>
					<?php if ( ! empty( $p['tags'] ) ) : ?>
						<p class="q-post__tags"><?php foreach ( (array) $p['tags'] as $t ) : ?><span class="q-tag q-tag--quiet"><?php echo esc_html( (string) $t ); ?></span><?php endforeach; ?></p>
					<?php endif; ?>

					<footer class="q-post__acts">
						<button type="button" class="q-react" aria-pressed="false" data-q-react="like" data-n="<?php echo esc_attr( (string) (int) ( $p['likes'] ?? 0 ) ); ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
							<span class="screen-reader-text"><?php esc_html_e( 'Like', 'quest-core' ); ?></span><span class="q-num" data-n-out><?php echo esc_html( number_format_i18n( (int) ( $p['likes'] ?? 0 ) ) ); ?></span>
						</button>
						<button type="button" class="q-react" aria-expanded="false" aria-controls="q-c-<?php echo esc_attr( $id ); ?>" data-q-react="comment">
							<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/></svg>
							<span class="screen-reader-text"><?php esc_html_e( 'Comments', 'quest-core' ); ?></span><span class="q-num"><?php echo esc_html( number_format_i18n( (int) ( $p['comments'] ?? 0 ) ) ); ?></span>
						</button>
						<button type="button" class="q-react" data-q-react="share" data-url="<?php echo esc_url( $link ? $link : Quest_Profiles::profile_url( $member_id ) . '#feed' ); ?>" data-title="<?php echo esc_attr( (string) ( $p['title'] ?? '' ) ); ?>" data-done="<?php esc_attr_e( 'Link copied', 'quest-core' ); ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4l6 6-6 6M20 10H9a5 5 0 0 0-5 5v5"/></svg>
							<span data-share-label><?php esc_html_e( 'Share', 'quest-core' ); ?></span>
						</button>
						<button type="button" class="q-react q-react--save" aria-pressed="false" data-q-react="save">
							<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12v18l-6-4-6 4z"/></svg>
							<span><?php esc_html_e( 'Save', 'quest-core' ); ?></span>
						</button>
					</footer>

					<div class="q-post__comments" id="q-c-<?php echo esc_attr( $id ); ?>" hidden>
						<?php if ( ! empty( $p['top_comment']['text'] ) ) : ?>
							<p class="q-post__comment"><b><?php echo esc_html( (string) ( $p['top_comment']['author'] ?? '' ) ); ?></b> <?php echo esc_html( (string) $p['top_comment']['text'] ); ?></p>
						<?php endif; ?>
						<p class="q-muted q-small"><?php esc_html_e( 'Writing comments opens with the Solo quests step.', 'quest-core' ); ?></p>
					</div>
				</article>
			</li>
		<?php endforeach; ?>
	</ul>
	<p class="q-muted q-mg__none" data-q-none hidden><?php esc_html_e( 'Nothing here right now.', 'quest-core' ); ?></p>
	<?php endif; ?>
</div>
