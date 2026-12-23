<?php
/**
 * Grid of Solo quest cards. Expects $solos (WP_Post[]).
 * Used by the Quests tab and the Overview. With $solo_social = true (Overview), signed-in
 * members can like, comment, share and save each card right there (same endpoints as the Feed).
 */

defined( 'ABSPATH' ) || exit;

$solo_social = ! empty( $solo_social );
$sg_viewer   = get_current_user_id();
$sg_saved    = $solo_social && $sg_viewer ? Quest_Feed::saved( $sg_viewer ) : array();
$sg_seller   = $sg_viewer && Quest_Services::can_sell( $sg_viewer );
?>
<ul class="q-sologrid<?php echo $solo_social ? ' q-sologrid--social' : ''; ?>"<?php if ( $solo_social ) : ?> data-q-feed data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'quest_feed_react' ) ); ?>"<?php endif; ?>>
	<?php foreach ( $solos as $s ) :
		$cover = Quest_Feed::media( $s->ID );
		$spec  = Quest_Solo::specialty( $s->ID );
		$score = Quest_Solo::score( $s->ID );
		$n_img = count( Quest_Solo::gallery( $s->ID ) );
		?>
		<li class="q-solocard"<?php echo $solo_social ? ' id="solo-' . (int) $s->ID . '"' : ''; ?>>
			<a class="q-solocard__link" href="<?php echo esc_url( Quest_Solo::url( $s->ID ) ); ?>">
				<span class="q-solocard__cover">
					<?php if ( $cover && 'image' === $cover['type'] ) : ?>
						<img src="<?php echo esc_url( (string) wp_get_attachment_image_url( $cover['id'], 'medium_large' ) ?: $cover['url'] ); ?>" alt="" loading="lazy">
					<?php elseif ( $cover ) : ?>
						<video src="<?php echo esc_url( $cover['url'] ); ?>#t=0.5" muted playsinline preload="metadata"></video>
						<span class="q-solocard__play" aria-hidden="true">▶</span>
					<?php else : ?>
						<span class="q-solocard__none" aria-hidden="true">⚔</span>
					<?php endif; ?>
					<?php if ( $n_img > 1 ) : ?>
						<span class="q-solocard__count q-num"><?php echo esc_html( '1/' . $n_img ); ?></span>
					<?php endif; ?>
				</span>
				<span class="q-solocard__body">
					<b class="q-solocard__title"><?php echo esc_html( Quest_Solo::title( $s->ID ) ); ?></b>
					<span class="q-solocard__meta">
						<?php if ( $spec ) : ?><span class="q-tag"><?php echo esc_html( $spec->name ); ?></span><?php endif; ?>
						<span class="q-muted q-small"><?php echo esc_html( get_the_date( 'j M Y', $s ) ); ?></span>
					</span>
					<span class="q-solocard__nums">
						<span title="<?php esc_attr_e( 'Overall score', 'quest-core' ); ?>"><b class="q-num"><?php echo null === $score['overall'] ? '—' : esc_html( (string) $score['overall'] ); ?></b>/100</span>
						<span><?php /* translators: %d: number of reviews */ echo esc_html( sprintf( _n( '%d review', '%d reviews', $score['count'], 'quest-core' ), $score['count'] ) ); ?></span>
						<span><?php /* translators: %d: number of likes */ echo esc_html( sprintf( _n( '%d like', '%d likes', count( Quest_Feed::likes( $s->ID ) ), 'quest-core' ), count( Quest_Feed::likes( $s->ID ) ) ) ); ?></span>
					</span>
				</span>
			</a>
			<?php if ( $sg_seller && (int) $s->post_author === $sg_viewer ) :
				$sg_made = Quest_Services::made_from_solo( $s->ID );
				?>
				<a class="q-solocard__sell q-small" href="<?php echo esc_url( $sg_made ? Quest_Services::url( $sg_made ) : Quest_Services::from_solo_url( $s->ID ) ); ?>"><?php echo $sg_made ? esc_html__( 'See it on the Showcase', 'quest-core' ) : esc_html__( '+ Offer as a service', 'quest-core' ); ?></a>
			<?php endif; ?>
			<?php if ( $solo_social ) :
				$sg_likes = Quest_Feed::likes( $s->ID );
				$sg_liked = in_array( $sg_viewer, $sg_likes, true );
				$sg_mine  = (int) $s->post_author === $sg_viewer;
				$sg_n_com = (int) get_comments_number( $s->ID );
				$sg_url   = Quest_Solo::url( $s->ID );
				$sg_box   = 'q-sc-' . (int) $s->ID;
				?>
				<div class="q-post__acts q-solocard__acts">
					<?php if ( $sg_viewer && ! $sg_mine ) : ?>
						<button type="button" class="q-react" aria-pressed="<?php echo $sg_liked ? 'true' : 'false'; ?>" data-q-react="like" data-id="<?php echo (int) $s->ID; ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
							<span class="screen-reader-text"><?php esc_html_e( 'Like', 'quest-core' ); ?></span><span class="q-num" data-n-out><?php echo esc_html( number_format_i18n( count( $sg_likes ) ) ); ?></span>
						</button>
					<?php else : ?>
						<span class="q-react" title="<?php esc_attr_e( 'Likes', 'quest-core' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg><span class="screen-reader-text"><?php esc_html_e( 'Likes', 'quest-core' ); ?></span><span class="q-num"><?php echo esc_html( number_format_i18n( count( $sg_likes ) ) ); ?></span></span>
					<?php endif; ?>
					<button type="button" class="q-react" aria-expanded="false" aria-controls="<?php echo esc_attr( $sg_box ); ?>" data-q-react="comment">
						<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/></svg>
						<span class="screen-reader-text"><?php esc_html_e( 'Comments', 'quest-core' ); ?></span><span class="q-num"><?php echo esc_html( number_format_i18n( $sg_n_com ) ); ?></span>
					</button>
					<button type="button" class="q-react" data-q-react="share" data-url="<?php echo esc_url( $sg_url ); ?>" data-title="<?php echo esc_attr( Quest_Solo::title( $s->ID ) ); ?>" data-done="<?php esc_attr_e( 'Link copied', 'quest-core' ); ?>">
						<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4l6 6-6 6M20 10H9a5 5 0 0 0-5 5v5"/></svg>
						<span data-share-label><?php esc_html_e( 'Share', 'quest-core' ); ?></span>
					</button>
					<?php if ( $sg_viewer && ! $sg_mine ) : ?>
						<button type="button" class="q-react q-react--save" aria-pressed="<?php echo in_array( $s->ID, $sg_saved, true ) ? 'true' : 'false'; ?>" data-q-react="save" data-id="<?php echo (int) $s->ID; ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12v18l-6-4-6 4z"/></svg>
							<span class="screen-reader-text"><?php esc_html_e( 'Save', 'quest-core' ); ?></span>
						</button>
					<?php endif; ?>
				</div>
				<div class="q-post__comments q-solocard__comments" id="<?php echo esc_attr( $sg_box ); ?>" hidden>
					<?php $sg_comments = $sg_n_com ? get_comments( array( 'post_id' => $s->ID, 'status' => 'approve', 'orderby' => 'comment_date_gmt', 'order' => 'DESC', 'number' => 5 ) ) : array(); ?>
					<?php if ( $sg_comments ) : ?>
						<ul class="q-comments">
							<?php foreach ( array_reverse( $sg_comments ) as $c ) : ?>
								<li><b><?php echo esc_html( $c->comment_author ); ?></b> <?php echo esc_html( $c->comment_content ); ?> <span class="q-muted q-small"><?php /* translators: %s: time span */ echo esc_html( sprintf( __( '%s ago', 'quest-core' ), human_time_diff( (int) strtotime( $c->comment_date_gmt . ' UTC' ) ) ) ); ?></span> <?php echo Quest_Reports::button( 'comment', (int) $c->comment_ID, (int) $c->user_id, 'q-reportmini' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></li>
							<?php endforeach; ?>
						</ul>
						<?php if ( $sg_n_com > 5 ) : ?><a class="q-small" href="<?php echo esc_url( $sg_url ); ?>"><?php esc_html_e( 'See all comments', 'quest-core' ); ?></a><?php endif; ?>
					<?php endif; ?>
					<?php if ( $sg_viewer ) : ?>
						<form method="post" class="q-comment-form">
							<?php echo wp_nonce_field( 'quest_feed_comment', '_quest_nonce', true, false ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<input type="hidden" name="quest_action" value="feed_comment">
							<input type="hidden" name="post_id" value="<?php echo (int) $s->ID; ?>">
							<input type="hidden" name="back" value="<?php echo esc_url( Quest_Profiles::profile_url( (int) $s->post_author ) . '#solo-' . (int) $s->ID ); ?>">
							<label class="screen-reader-text" for="q-scf-<?php echo (int) $s->ID; ?>"><?php esc_html_e( 'Write a comment', 'quest-core' ); ?></label>
							<input id="q-scf-<?php echo (int) $s->ID; ?>" type="text" name="comment" maxlength="1000" placeholder="<?php esc_attr_e( 'Write a comment…', 'quest-core' ); ?>" required>
							<button type="submit" class="q-btn q-btn--small"><?php esc_html_e( 'Send', 'quest-core' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</li>
	<?php endforeach; ?>
</ul>
<?php
unset( $solo_social ); // Only the include that set it gets the social bar.
