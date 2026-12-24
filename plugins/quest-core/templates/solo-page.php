<?php
/**
 * A Solo quest's own page: /solo/{id}/.
 * A theme can override this file with quest/solo.php.
 */

defined( 'ABSPATH' ) || exit;

$post      = Quest_Solo::viewed(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
$pid       = $post->ID;
$author    = (int) $post->post_author;
$creator   = get_userdata( $author );
$name      = $creator ? $creator->display_name : __( 'Former member', 'quest-core' );
$viewer    = get_current_user_id();
$is_owner  = $viewer && $viewer === $author;
$accent    = Quest_Profiles::accent( $author );
$avatar    = Quest_Profiles::image_url( $author, 'quest_avatar', 'thumbnail' );
$border    = Quest_Profiles::border( $author );
$spec      = Quest_Solo::specialty( $pid );
$tools     = Quest_Solo::tools( $pid );
$link      = Quest_Solo::link( $pid );
$gallery   = Quest_Solo::gallery( $pid );
$reviews   = Quest_Solo::reviews( $pid );
$score     = Quest_Solo::score( $pid );
$stats     = Quest_Solo::stats();
$can_rev   = Quest_Solo::can_review( $pid, $viewer );
$my_review = $viewer && isset( $reviews[ $viewer ] ) ? $reviews[ $viewer ] : null;
$likes     = Quest_Feed::likes( $pid );
$liked     = $viewer && in_array( $viewer, $likes, true );
$is_saved  = $viewer && in_array( $pid, Quest_Feed::saved( $viewer ), true );
$comments  = get_comments( array( 'post_id' => $pid, 'status' => 'approve', 'orderby' => 'comment_date_gmt', 'order' => 'ASC', 'number' => 200 ) );
$notice    = $viewer ? Quest_Profiles::take_notice() : array();
$roles     = Quest_Roles::labels();
$role_word = array( 'creator' => $roles[ Quest_Roles::CREATOR ], 'company' => $roles[ Quest_Roles::COMPANY ], 'explorer' => $roles[ Quest_Roles::EXPLORER ] );
$nonce     = fn( string $action ) => wp_nonce_field( 'quest_' . $action, '_quest_nonce', true, false ) . '<input type="hidden" name="quest_action" value="' . esc_attr( $action ) . '">';
$pic       = function ( int $uid, string $who ): string {
	$img = Quest_Profiles::image_url( $uid, 'quest_avatar', 'thumbnail' );
	return $img ? '<img src="' . esc_url( $img ) . '" alt="" width="40" height="40" loading="lazy">' : esc_html( mb_strtoupper( mb_substr( $who, 0, 1 ) ) );
};

get_header();
?>
<div class="q-solopage" id="solo" style="--q-profile-accent: <?php echo esc_attr( $accent ); ?>">

	<?php if ( $notice ) : ?>
		<p class="<?php echo 'error' === $notice['type'] ? 'q-alert' : 'q-toast q-toast--inline'; ?>" role="status"><?php echo esc_html( $notice['text'] ); ?></p>
	<?php endif; ?>

	<header class="q-solopage__head">
		<p class="q-solopage__crumb"><a href="<?php echo esc_url( Quest_Profiles::profile_url( $author ) . '#quests' ); ?>"><?php echo esc_html( Quest_I18n::arrow( true ) ); ?> <?php /* translators: %s: creator name */ echo esc_html( sprintf( __( '%s’s quests', 'quest-core' ), $name ) ); ?></a></p>
		<p class="q-eyebrow"><span class="q-post__kind q-post__kind--solo"><?php esc_html_e( 'Solo quest', 'quest-core' ); ?></span>
			<?php echo Quest_Boosts::label( 'solo', $pid ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php if ( $is_owner ) : ?><?php echo Quest_Boosts::button( 'solo', $pid ); // phpcs:ignore WordPress.Security.EscapeOutput ?><?php endif; ?></p>
		<h1 class="q-solopage__title"><?php echo esc_html( Quest_Solo::title( $pid ) ); ?></h1>
		<div class="q-solopage__by">
			<a class="q-post__pic q-dock__pic--<?php echo esc_attr( $border ); ?>" href="<?php echo esc_url( Quest_Profiles::profile_url( $author ) ); ?>" aria-hidden="true" tabindex="-1"><?php echo $pic( $author, $name ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
			<span>
				<a href="<?php echo esc_url( Quest_Profiles::profile_url( $author ) ); ?>"><b><?php echo esc_html( $name ); ?></b></a>
				<span class="q-muted q-small">
					<?php /* translators: short for "level" */ esc_html_e( 'LV', 'quest-core' ); ?> <?php echo esc_html( number_format_i18n( Quest_Profiles::level( $author ) ) ); ?>
					<?php if ( 'plain' !== $border ) : ?> · <?php echo esc_html( Quest_Profiles::border_label( $border ) ); ?><?php endif; ?>
					· <time datetime="<?php echo esc_attr( (string) get_post_time( 'c', true, $post ) ); ?>"><?php echo esc_html( get_the_date( '', $post ) ); ?></time>
				</span>
			</span>
		</div>
		<p class="q-post__tags">
			<?php if ( $spec ) : ?><span class="q-tag q-tag--strong"><?php echo esc_html( $spec->name ); ?></span><?php endif; ?>
			<?php foreach ( $tools as $tool ) : ?><span class="q-tag q-tag--quiet"><?php echo esc_html( $tool ); ?></span><?php endforeach; ?>
		</p>
	</header>

	<div class="q-solopage__grid">
		<div class="q-solopage__main">

			<?php if ( $gallery ) : ?>
				<div class="q-solo-gallery q-solo-gallery--<?php echo esc_attr( (string) min( 3, count( $gallery ) ) ); ?>">
					<?php foreach ( $gallery as $i => $m ) : ?>
						<figure class="q-solo-gallery__item<?php echo 0 === $i ? ' is-cover' : ''; ?>">
							<?php if ( 'video' === $m['type'] ) : ?>
								<video src="<?php echo esc_url( $m['url'] ); ?>" controls playsinline preload="metadata"></video>
							<?php else : ?>
								<a href="<?php echo esc_url( $m['full'] ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( $m['url'] ); ?>" alt="<?php /* translators: 1: number, 2: title */ echo esc_attr( sprintf( __( 'Image %1$d of %2$s', 'quest-core' ), $i + 1, Quest_Solo::title( $pid ) ) ); ?>" loading="<?php echo 0 === $i ? 'eager' : 'lazy'; ?>"></a>
							<?php endif; ?>
						</figure>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php if ( '' !== trim( $post->post_content ) || $link ) : ?>
				<section class="q-panel">
					<h2 class="q-panel__title"><?php esc_html_e( 'About this work', 'quest-core' ); ?></h2>
					<?php if ( '' !== trim( $post->post_content ) ) : ?>
						<div class="q-post__text"><?php echo wp_kses_post( wpautop( esc_html( $post->post_content ) ) ); ?></div>
					<?php endif; ?>
					<?php if ( $link ) : ?>
						<p><a class="q-btn q-btn--ghost" href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener nofollow"><?php esc_html_e( 'See the full piece', 'quest-core' ); ?> ↗</a> <span class="q-muted q-small"><?php echo esc_html( (string) wp_parse_url( $link, PHP_URL_HOST ) ); ?></span></p>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<!-- Likes, saves, share and comments: the same as on a feed post -->
			<section class="q-panel q-post" id="post-<?php echo esc_attr( (string) $pid ); ?>" data-q-feed data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'quest_feed_react' ) ); ?>">
				<footer class="q-post__acts">
					<?php if ( $viewer ) : ?>
						<button type="button" class="q-react" aria-pressed="<?php echo $liked ? 'true' : 'false'; ?>" data-q-react="like" data-id="<?php echo esc_attr( (string) $pid ); ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
							<span class="screen-reader-text"><?php esc_html_e( 'Like', 'quest-core' ); ?></span><span class="q-num" data-n-out><?php echo esc_html( number_format_i18n( count( $likes ) ) ); ?></span>
						</button>
					<?php else : ?>
						<span class="q-react"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg><span class="screen-reader-text"><?php esc_html_e( 'Likes', 'quest-core' ); ?></span><span class="q-num"><?php echo esc_html( number_format_i18n( count( $likes ) ) ); ?></span></span>
					<?php endif; ?>
					<span class="q-react"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/></svg><span class="screen-reader-text"><?php esc_html_e( 'Comments', 'quest-core' ); ?></span><span class="q-num"><?php echo esc_html( number_format_i18n( count( $comments ) ) ); ?></span></span>
					<button type="button" class="q-react" data-q-react="share" data-url="<?php echo esc_url( Quest_Solo::url( $pid ) ); ?>" data-title="<?php echo esc_attr( Quest_Solo::title( $pid ) ); ?>" data-done="<?php esc_attr_e( 'Link copied', 'quest-core' ); ?>">
						<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4l6 6-6 6M20 10H9a5 5 0 0 0-5 5v5"/></svg>
						<span data-share-label><?php esc_html_e( 'Share', 'quest-core' ); ?></span>
					</button>
					<?php if ( $viewer ) : ?>
						<button type="button" class="q-react q-react--save" aria-pressed="<?php echo $is_saved ? 'true' : 'false'; ?>" data-q-react="save" data-id="<?php echo esc_attr( (string) $pid ); ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12v18l-6-4-6 4z"/></svg>
							<span><?php esc_html_e( 'Save', 'quest-core' ); ?></span>
						</button>
					<?php endif; ?>
					<?php echo Quest_Reports::button( 'post', $pid, $author ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
					<?php if ( $viewer && ( $is_owner || current_user_can( 'delete_others_posts' ) ) ) : ?>
						<form method="post" class="q-post__del" data-confirm="<?php esc_attr_e( 'Delete this Solo quest for good? Its reviews go with it.', 'quest-core' ); ?>">
							<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $pid ); ?>">
							<input type="hidden" name="back" value="<?php echo esc_url( Quest_Profiles::profile_url( $author ) . '#quests' ); ?>">
							<?php echo $nonce( 'feed_delete' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<button type="submit" class="q-react" title="<?php esc_attr_e( 'Delete Solo quest', 'quest-core' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg><span class="screen-reader-text"><?php esc_html_e( 'Delete Solo quest', 'quest-core' ); ?></span></button>
						</form>
					<?php endif; ?>
				</footer>

				<div class="q-post__comments">
					<h2 class="q-panel__title"><?php esc_html_e( 'Comments', 'quest-core' ); ?></h2>
					<?php if ( $comments ) : ?>
						<ul class="q-comments">
							<?php foreach ( $comments as $c ) : ?>
								<li><b><?php echo esc_html( $c->comment_author ); ?></b> <?php echo esc_html( $c->comment_content ); ?> <span class="q-muted q-small"><?php /* translators: %s: time span */ echo esc_html( sprintf( __( '%s ago', 'quest-core' ), human_time_diff( (int) strtotime( $c->comment_date_gmt . ' UTC' ) ) ) ); ?></span> <?php echo Quest_Reports::button( 'comment', (int) $c->comment_ID, (int) $c->user_id, 'q-reportmini' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></li>
							<?php endforeach; ?>
						</ul>
					<?php else : ?>
						<p class="q-muted q-small"><?php esc_html_e( 'No comments yet.', 'quest-core' ); ?></p>
					<?php endif; ?>
					<?php if ( $viewer ) : ?>
						<form method="post" class="q-comment-form">
							<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $pid ); ?>">
							<input type="hidden" name="back" value="<?php echo esc_url( Quest_Solo::url( $pid ) . '#post-' . $pid ); ?>">
							<label class="screen-reader-text" for="q-cf-<?php echo esc_attr( (string) $pid ); ?>"><?php esc_html_e( 'Write a comment', 'quest-core' ); ?></label>
							<input id="q-cf-<?php echo esc_attr( (string) $pid ); ?>" type="text" name="comment" maxlength="1000" placeholder="<?php esc_attr_e( 'Write a comment…', 'quest-core' ); ?>" required>
							<?php echo $nonce( 'feed_comment' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<button type="submit" class="q-btn q-btn--small"><?php esc_html_e( 'Send', 'quest-core' ); ?></button>
						</form>
					<?php else : ?>
						<p class="q-muted q-small"><a href="<?php echo esc_url( Quest_Accounts::url( 'login' ) ); ?>"><?php esc_html_e( 'Log in', 'quest-core' ); ?></a> <?php esc_html_e( 'to like, comment and review.', 'quest-core' ); ?></p>
					<?php endif; ?>
				</div>
			</section>
		</div>

		<aside class="q-solopage__side">
			<?php if ( $is_owner && Quest_Services::can_sell( $viewer ) ) :
				$sp_made = Quest_Services::made_from_solo( $pid );
				?>
				<section class="q-panel q-solosell" aria-labelledby="q-sell-title">
					<h2 class="q-panel__title" id="q-sell-title"><?php esc_html_e( 'Sell this on the Showcase', 'quest-core' ); ?></h2>
					<?php if ( $sp_made ) : ?>
						<p class="q-small"><?php esc_html_e( 'You offer this as a service:', 'quest-core' ); ?> <a href="<?php echo esc_url( Quest_Services::url( $sp_made ) ); ?>"><?php echo esc_html( get_post_field( 'post_title', $sp_made ) ); ?></a></p>
						<a class="q-btn q-btn--ghost q-btn--small" href="<?php echo esc_url( Quest_Services::url( $sp_made, 'edit' ) ); ?>"><?php esc_html_e( 'Edit the service', 'quest-core' ); ?></a>
					<?php else : ?>
						<p class="q-small q-muted"><?php esc_html_e( 'Turn this work into a service buyers can order. Its title, specialty, tools, description and images are filled in for you; you add prices. This Solo quest stays as it is.', 'quest-core' ); ?></p>
						<a class="q-btn q-btn--small" href="<?php echo esc_url( Quest_Services::from_solo_url( $pid ) ); ?>"><?php esc_html_e( 'Offer as a service', 'quest-core' ); ?></a>
					<?php endif; ?>
				</section>
			<?php endif; ?>
			<section class="q-panel q-soloscore" aria-labelledby="q-score-title">
				<h2 class="q-panel__title" id="q-score-title"><?php esc_html_e( 'Score', 'quest-core' ); ?></h2>
				<?php if ( $score['count'] ) : ?>
					<div class="q-overall">
						<span class="q-overall__label"><?php esc_html_e( 'Overall', 'quest-core' ); ?></span>
						<strong class="q-overall__value"><?php echo esc_html( (string) $score['overall'] ); ?></strong><span class="q-overall__max">/100</span>
					</div>
					<p class="q-muted q-small"><?php /* translators: %d: number of reviews */ echo esc_html( sprintf( _n( 'From %d review', 'From %d reviews', $score['count'], 'quest-core' ), $score['count'] ) ); ?></p>
					<ul class="q-statbars">
						<?php foreach ( $stats as $key => $label ) : $avg = $score['stats'][ $key ]; ?>
							<li>
								<span class="q-statbars__label"><?php echo esc_html( $label ); ?></span>
								<span class="q-statbars__bar"><span style="inline-size: <?php echo esc_attr( (string) round( $avg / Quest_Rewards::STAT_MAX * 100 ) ); ?>%"></span></span>
								<span class="q-statbars__value"><?php echo esc_html( number_format_i18n( $avg, 1 ) ); ?><small>/20</small></span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p class="q-muted"><?php echo $is_owner ? esc_html__( 'No reviews yet. Share the link so other members can score your work.', 'quest-core' ) : esc_html__( 'No reviews yet. Be the first to score this work.', 'quest-core' ); ?></p>
				<?php endif; ?>
				<p class="q-muted q-small"><?php /* translators: %d: maximum score */ echo esc_html( sprintf( __( 'Members score Quality and Creativity out of %d. Overall is both together, out of 100.', 'quest-core' ), Quest_Rewards::STAT_MAX ) ); ?></p>
				<?php if ( $is_owner ) : ?>
					<p class="q-muted q-small"><?php esc_html_e( 'The XP these reviews give you is switched on in a later step (Reviews and XP).', 'quest-core' ); ?></p>
				<?php endif; ?>
			</section>

			<?php if ( $can_rev ) : ?>
				<section class="q-panel q-soloreview" id="review">
					<h2 class="q-panel__title"><?php echo $my_review ? esc_html__( 'Your review', 'quest-core' ) : esc_html__( 'Review this work', 'quest-core' ); ?></h2>
					<form method="post">
						<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $pid ); ?>">
						<?php foreach ( $stats as $key => $label ) : ?>
							<div class="q-field q-scorefield">
								<label class="q-field__label" for="q-score-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
								<span class="q-scorefield__input">
									<input id="q-score-<?php echo esc_attr( $key ); ?>" type="number" name="score_<?php echo esc_attr( $key ); ?>" min="0" max="<?php echo esc_attr( (string) Quest_Rewards::STAT_MAX ); ?>" step="1" inputmode="numeric" required value="<?php echo esc_attr( $my_review ? (string) (int) $my_review[ $key ] : '' ); ?>">
									<span class="q-muted">/ <?php echo esc_html( (string) Quest_Rewards::STAT_MAX ); ?></span>
								</span>
							</div>
						<?php endforeach; ?>
						<div class="q-field">
							<label class="q-field__label" for="q-review-text"><?php esc_html_e( 'A few words (optional)', 'quest-core' ); ?></label>
							<textarea id="q-review-text" name="review_text" rows="3" maxlength="<?php echo esc_attr( (string) Quest_Solo::MAX_REVIEW ); ?>" placeholder="<?php esc_attr_e( 'What works well, what could be better', 'quest-core' ); ?>"><?php echo esc_textarea( $my_review ? (string) $my_review['text'] : '' ); ?></textarea>
						</div>
						<?php echo $nonce( 'solo_review' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<button type="submit" class="q-btn q-btn--amber q-btn--wide"><?php echo $my_review ? esc_html__( 'Update review', 'quest-core' ) : esc_html__( 'Post review', 'quest-core' ); ?></button>
					</form>
				</section>
			<?php elseif ( ! $viewer ) : ?>
				<p class="q-panel q-muted"><a href="<?php echo esc_url( Quest_Accounts::url( 'login' ) ); ?>"><?php esc_html_e( 'Log in', 'quest-core' ); ?></a> <?php esc_html_e( 'to review this work.', 'quest-core' ); ?></p>
			<?php endif; ?>
		</aside>
	</div>

	<section class="q-panel q-soloreviews" id="reviews">
		<h2 class="q-panel__title"><?php esc_html_e( 'Reviews', 'quest-core' ); ?> <span class="q-muted q-num"><?php echo esc_html( number_format_i18n( count( $reviews ) ) ); ?></span></h2>
		<?php if ( $reviews ) : ?>
			<ul class="q-revlist">
				<?php foreach ( array_reverse( $reviews, true ) as $rid => $r ) :
					$ruser = get_userdata( (int) $rid );
					$rname = $ruser ? Quest_Quests::name( $ruser->ID ) : __( 'Former member', 'quest-core' );
					?>
					<li class="q-rev">
						<a class="q-post__pic" href="<?php echo esc_url( Quest_Profiles::profile_url( (int) $rid ) ); ?>" aria-hidden="true" tabindex="-1"><?php echo $pic( (int) $rid, $rname ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
						<div class="q-rev__body">
							<p class="q-rev__who">
								<a href="<?php echo esc_url( Quest_Profiles::profile_url( (int) $rid ) ); ?>"><b><?php echo esc_html( $rname ); ?></b></a>
								<span class="q-muted q-small"><?php echo esc_html( $role_word[ $r['role'] ?? '' ] ?? '' ); ?> · <?php /* translators: %s: time span */ echo esc_html( sprintf( __( '%s ago', 'quest-core' ), human_time_diff( (int) strtotime( $r['at'] . ' UTC' ) ) ) ); ?></span>
							</p>
							<p class="q-rev__scores">
								<?php foreach ( $stats as $key => $label ) : ?>
									<span class="q-pill"><?php echo esc_html( $label ); ?> <b class="q-num"><?php echo esc_html( (string) (int) ( $r[ $key ] ?? 0 ) ); ?></b>/<?php echo esc_html( (string) Quest_Rewards::STAT_MAX ); ?></span>
								<?php endforeach; ?>
							</p>
							<?php if ( '' !== (string) ( $r['text'] ?? '' ) ) : ?>
								<p class="q-rev__text"><?php echo esc_html( (string) $r['text'] ); ?></p>
							<?php endif; ?>
							<?php echo Quest_Disputes::controls( 'solo', $pid, (int) $rid ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
						</div>
						<?php if ( $viewer && (int) $rid !== $viewer && current_user_can( 'moderate_comments' ) ) : ?>
							<form method="post" class="q-rev__del" data-confirm="<?php esc_attr_e( 'Remove this review?', 'quest-core' ); ?>">
								<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $pid ); ?>">
								<input type="hidden" name="reviewer" value="<?php echo esc_attr( (string) $rid ); ?>">
								<?php echo $nonce( 'solo_review_delete' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<button type="submit" class="q-btn q-btn--small q-btn--ghost"><?php esc_html_e( 'Remove', 'quest-core' ); ?></button>
							</form>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p class="q-muted"><?php esc_html_e( 'No reviews yet.', 'quest-core' ); ?></p>
		<?php endif; ?>
	</section>
</div>
<?php
get_footer();
