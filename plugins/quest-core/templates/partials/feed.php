<?php
/**
 * Feed window: Facebook-style posts with text, a photo or a video.
 * The owner sees everyone's newest posts and can write; visitors see this member's posts.
 *
 * Expects from profile-page.php: $member, $member_id, $role, $is_owner.
 */

defined( 'ABSPATH' ) || exit;

$viewer    = get_current_user_id();
$posts     = isset( $feed_posts ) ? $feed_posts : Quest_Feed::posts_for( $member_id, $is_owner ); // The Feed page passes everyone's posts.
$saved     = $viewer ? Quest_Feed::saved( $viewer ) : array();
$can_write = $is_owner && Quest_Feed::can_post( $member_id );
$first     = $member ? strtok( (string) $member->display_name, ' ' ) : '';
$avatar_of = function ( int $uid, string $name ): string {
	$img = Quest_Profiles::image_url( $uid, 'quest_avatar', 'thumbnail' );
	return $img
		? '<img src="' . esc_url( $img ) . '" alt="" width="44" height="44" loading="lazy">'
		: esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) );
};
$nonce = fn( string $action ) => wp_nonce_field( 'quest_' . $action, '_quest_nonce', true, false ) . '<input type="hidden" name="quest_action" value="' . esc_attr( $action ) . '">';
?>
<div class="q-feed" data-q-feed data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'quest_feed_react' ) ); ?>">

	<?php if ( $can_write ) : ?>
		<form class="q-panel q-compose" method="post" enctype="multipart/form-data" data-q-compose>
			<div class="q-compose__top">
				<span class="q-post__pic" aria-hidden="true"><?php echo $avatar_of( $member_id, $member->display_name ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				<label class="screen-reader-text" for="q-compose-text"><?php esc_html_e( 'Write a post', 'quest-core' ); ?></label>
				<textarea id="q-compose-text" name="text" rows="2" maxlength="<?php echo esc_attr( (string) Quest_Feed::MAX_CHARS ); ?>" placeholder="<?php /* translators: %s: first name */ echo esc_attr( sprintf( __( 'What are you working on, %s?', 'quest-core' ), $first ) ); ?>"></textarea>
			</div>
			<div class="q-compose__preview" data-q-preview hidden></div>
			<div class="q-compose__bar">
				<label class="q-react q-compose__add">
					<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="1"/><path d="M3 16l5-5 4 4 3-3 6 6"/><circle cx="15.5" cy="9.5" r="1.5"/></svg>
					<span><?php esc_html_e( 'Photo or video', 'quest-core' ); ?></span>
					<input type="file" name="media" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm" data-q-media>
				</label>
				<span class="q-muted q-small q-compose__hint"><?php /* translators: 1: image MB, 2: video MB */ echo esc_html( sprintf( __( 'Photos up to %1$d MB, videos up to %2$d MB', 'quest-core' ), Quest_Feed::IMAGE_MB, Quest_Feed::VIDEO_MB ) ); ?></span>
				<?php echo $nonce( 'feed_post' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<button type="submit" class="q-btn q-btn--amber"><?php esc_html_e( 'Post', 'quest-core' ); ?></button>
			</div>
		</form>
	<?php endif; ?>

	<?php if ( $is_owner && $posts ) : ?>
		<div class="q-mg__filters" role="group" aria-label="<?php esc_attr_e( 'Show', 'quest-core' ); ?>" data-q-filters="feed" hidden>
			<button type="button" class="q-fchip" aria-pressed="true" data-q-filter="all"><?php esc_html_e( 'Everything', 'quest-core' ); ?></button>
			<button type="button" class="q-fchip" aria-pressed="false" data-q-filter="mine"><?php esc_html_e( 'My posts', 'quest-core' ); ?></button>
			<button type="button" class="q-fchip" aria-pressed="false" data-q-filter="saved"><?php esc_html_e( 'Saved', 'quest-core' ); ?></button>
		</div>
	<?php endif; ?>

	<?php if ( ! $posts ) : ?>
		<section class="q-panel">
			<h3 class="q-panel__title"><?php esc_html_e( 'Nothing in the feed yet', 'quest-core' ); ?></h3>
			<p class="q-muted"><?php echo $can_write ? esc_html__( 'Write your first post above. Share progress, a finished piece or a short video.', 'quest-core' ) : esc_html__( 'Posts from this member show up here.', 'quest-core' ); ?></p>
		</section>
	<?php else : ?>
	<ul class="q-posts">
		<?php foreach ( $posts as $p ) :
			$author   = (int) $p->post_author;
			$user     = get_userdata( $author );
			$name     = $user ? $user->display_name : __( 'Former member', 'quest-core' );
			$mine     = $author === $member_id;
			$media    = Quest_Feed::media( $p->ID );
			$likes    = Quest_Feed::likes( $p->ID );
			$liked    = $viewer && in_array( $viewer, $likes, true );
			$is_saved = in_array( $p->ID, $saved, true );
			$comments = get_comments( array( 'post_id' => $p->ID, 'status' => 'approve', 'orderby' => 'comment_date_gmt', 'order' => 'ASC', 'number' => 50 ) );
			$n_com    = (int) get_comments_number( $p->ID );
			$link     = Quest_Boosts::link( Quest_Feed::permalink( $p ), 'solo', $p->ID );
			$is_solo  = Quest_Solo::is_solo( $p );
			$is_share = Quest_Shares::is_share( $p->ID );
			$shared   = $is_share ? Quest_Shares::original( $p->ID ) : null;
			$extra    = $is_solo ? count( Quest_Solo::gallery( $p->ID ) ) - 1 : 0;
			?>
			<li class="q-post<?php echo $is_solo && Quest_Boosts::placed( 'solo', $p->ID ) ? ' is-rec' : ''; ?>" id="post-<?php echo esc_attr( (string) $p->ID ); ?>" data-q-group="<?php echo $mine ? 'mine' : 'others'; ?>"<?php echo $is_saved ? ' data-q-saved' : ''; ?>>
				<article class="q-panel">
					<header class="q-post__head">
						<a class="q-post__pic" href="<?php echo esc_url( Quest_Profiles::profile_url( $author ) . '#feed' ); ?>" tabindex="-1" aria-hidden="true"><?php echo $avatar_of( $author, $name ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
						<span class="q-post__who">
							<a href="<?php echo esc_url( Quest_Profiles::profile_url( $author ) . '#feed' ); ?>"><b><?php echo esc_html( $name ); ?></b></a>
							<span class="q-muted q-small">
								<?php if ( in_array( Quest_Accounts::role_of( $author ), array( 'creator', 'company' ), true ) ) : ?><?php /* translators: short for "level" */ esc_html_e( 'LV', 'quest-core' ); ?> <?php echo esc_html( number_format_i18n( Quest_Profiles::level( $author ) ) ); ?> · <?php endif; ?>
								<time datetime="<?php echo esc_attr( (string) get_post_time( 'c', true, $p ) ); ?>"><?php /* translators: %s: time span such as "3 hours" */ echo esc_html( sprintf( __( '%s ago', 'quest-core' ), human_time_diff( (int) get_post_time( 'U', true, $p ) ) ) ); ?></time>
							</span>
						</span>
						<?php if ( $is_share ) : ?>
							<span class="q-post__kind"><?php esc_html_e( 'Shared post', 'quest-core' ); ?></span>
						<?php endif; ?>
						<?php if ( $is_solo ) : ?>
							<?php echo Quest_Boosts::label( 'solo', $p->ID ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<span class="q-post__kind q-post__kind--solo"><?php esc_html_e( 'Solo quest', 'quest-core' ); ?></span>
							<?php echo Quest_Boosts::button( 'solo', $p->ID, 'q-btn q-btn--ghost q-btn--small q-post__boost' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<?php endif; ?>
						<?php echo Quest_Reports::button( 'post', $p->ID, $author, 'q-react q-post__flag' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
						<?php if ( $viewer && ( $viewer === $author || current_user_can( 'delete_others_posts' ) ) ) : ?>
							<form method="post" class="q-post__del" data-confirm="<?php echo $viewer === $author && Quest_Shares::is_fresh( $p ) ? esc_attr__( 'Delete this post for good? You shared it less than a day ago, so coins you earned for sharing it are taken back.', 'quest-core' ) : esc_attr__( 'Delete this post for good?', 'quest-core' ); ?>">
								<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $p->ID ); ?>">
								<?php echo $nonce( 'feed_delete' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<button type="submit" class="q-react" title="<?php esc_attr_e( 'Delete post', 'quest-core' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg><span class="screen-reader-text"><?php esc_html_e( 'Delete post', 'quest-core' ); ?></span></button>
							</form>
						<?php endif; ?>
					</header>

					<?php if ( $is_solo ) :
						$spec  = Quest_Solo::specialty( $p->ID );
						$score = Quest_Solo::score( $p->ID );
						?>
						<div class="q-post__solo">
							<h3 class="q-post__title"><a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( Quest_Solo::title( $p->ID ) ); ?></a></h3>
							<p class="q-post__tags">
								<?php if ( $spec ) : ?><span class="q-tag q-tag--strong"><?php echo esc_html( $spec->name ); ?></span><?php endif; ?>
								<?php foreach ( array_slice( Quest_Solo::tools( $p->ID ), 0, 4 ) as $tool ) : ?><span class="q-tag q-tag--quiet"><?php echo esc_html( $tool ); ?></span><?php endforeach; ?>
								<?php if ( null !== $score['overall'] ) : ?>
									<span class="q-pill q-num" title="<?php esc_attr_e( 'Overall score from reviews', 'quest-core' ); ?>"><?php echo esc_html( $score['overall'] ); ?>/100 · <?php /* translators: %d: number of reviews */ echo esc_html( sprintf( _n( '%d review', '%d reviews', $score['count'], 'quest-core' ), $score['count'] ) ); ?></span>
								<?php endif; ?>
							</p>
						</div>
					<?php endif; ?>

					<?php if ( '' !== trim( $p->post_content ) ) : ?>
						<div class="q-post__text"><?php echo wp_kses_post( wpautop( esc_html( $p->post_content ) ) ); ?></div>
					<?php endif; ?>

					<?php if ( $media ) : ?>
						<div class="q-post__media">
							<?php if ( 'video' === $media['type'] ) : ?>
								<video src="<?php echo esc_url( $media['url'] ); ?>" controls playsinline preload="metadata"></video>
							<?php else : ?>
								<img src="<?php echo esc_url( $media['url'] ); ?>" alt="" loading="lazy">
							<?php endif; ?>
							<?php if ( $extra > 0 ) : ?>
								<a class="q-post__more" href="<?php echo esc_url( $link ); ?>"><?php /* translators: %d: number of other images */ echo esc_html( sprintf( _n( '+%d image', '+%d images', $extra, 'quest-core' ), $extra ) ); ?></a>
							<?php endif; ?>
						</div>
					<?php endif; ?>

					<?php if ( $is_share ) { include QUEST_CORE_DIR . 'templates/partials/shared-post.php'; } ?>

					<footer class="q-post__acts">
						<?php if ( $viewer ) : ?>
							<button type="button" class="q-react" aria-pressed="<?php echo $liked ? 'true' : 'false'; ?>" data-q-react="like" data-id="<?php echo esc_attr( (string) $p->ID ); ?>">
								<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
								<span class="screen-reader-text"><?php esc_html_e( 'Like', 'quest-core' ); ?></span><span class="q-num" data-n-out><?php echo esc_html( number_format_i18n( count( $likes ) ) ); ?></span>
							</button>
						<?php else : ?>
							<span class="q-react"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg><span class="screen-reader-text"><?php esc_html_e( 'Likes', 'quest-core' ); ?></span><span class="q-num"><?php echo esc_html( number_format_i18n( count( $likes ) ) ); ?></span></span>
						<?php endif; ?>
						<button type="button" class="q-react" aria-expanded="<?php echo $n_com ? 'true' : 'false'; ?>" aria-controls="q-c-<?php echo esc_attr( (string) $p->ID ); ?>" data-q-react="comment">
							<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/></svg>
							<span class="screen-reader-text"><?php esc_html_e( 'Comments', 'quest-core' ); ?></span><span class="q-num"><?php echo esc_html( number_format_i18n( $n_com ) ); ?></span>
						</button>
						<?php echo Quest_Shares::button( $p->ID, $link ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
						<?php if ( $viewer ) : ?>
							<button type="button" class="q-react q-react--save" aria-pressed="<?php echo $is_saved ? 'true' : 'false'; ?>" data-q-react="save" data-id="<?php echo esc_attr( (string) $p->ID ); ?>">
								<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12v18l-6-4-6 4z"/></svg>
								<span><?php esc_html_e( 'Save', 'quest-core' ); ?></span>
							</button>
						<?php endif; ?>
						<?php if ( $is_solo ) : ?>
							<a class="q-btn q-btn--small q-btn--ghost q-post__open" href="<?php echo esc_url( $link ); ?>"><?php echo Quest_Solo::can_review( $p->ID, $viewer ) ? esc_html__( 'Open and review', 'quest-core' ) : esc_html__( 'Open quest', 'quest-core' ); ?></a>
						<?php endif; ?>
					</footer>

					<div class="q-post__comments" id="q-c-<?php echo esc_attr( (string) $p->ID ); ?>"<?php echo $n_com ? '' : ' hidden'; ?>>
						<?php if ( $comments ) : ?>
							<ul class="q-comments">
								<?php foreach ( $comments as $c ) : ?>
									<li><b><?php echo esc_html( $c->comment_author ); ?></b> <?php echo esc_html( $c->comment_content ); ?> <span class="q-muted q-small"><?php /* translators: %s: time span */ echo esc_html( sprintf( __( '%s ago', 'quest-core' ), human_time_diff( (int) strtotime( $c->comment_date_gmt . ' UTC' ) ) ) ); ?></span> <?php echo Quest_Reports::button( 'comment', (int) $c->comment_ID, (int) $c->user_id, 'q-reportmini' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
						<?php if ( $viewer ) : ?>
							<form method="post" class="q-comment-form">
								<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $p->ID ); ?>">
								<label class="screen-reader-text" for="q-cf-<?php echo esc_attr( (string) $p->ID ); ?>"><?php esc_html_e( 'Write a comment', 'quest-core' ); ?></label>
								<input id="q-cf-<?php echo esc_attr( (string) $p->ID ); ?>" type="text" name="comment" maxlength="1000" placeholder="<?php esc_attr_e( 'Write a comment…', 'quest-core' ); ?>" required>
								<?php echo $nonce( 'feed_comment' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<button type="submit" class="q-btn q-btn--small"><?php esc_html_e( 'Send', 'quest-core' ); ?></button>
							</form>
						<?php else : ?>
							<p class="q-muted q-small"><?php esc_html_e( 'Log in to comment.', 'quest-core' ); ?></p>
						<?php endif; ?>
					</div>
				</article>
			</li>
		<?php endforeach; ?>
	</ul>
	<p class="q-muted q-mg__none" data-q-none hidden><?php esc_html_e( 'Nothing here right now.', 'quest-core' ); ?></p>
	<?php endif; ?>
</div>
