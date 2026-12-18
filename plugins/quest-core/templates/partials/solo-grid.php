<?php
/**
 * Grid of Solo quest cards. Expects $solos (WP_Post[]).
 * Used by the Quests tab and the Overview.
 */

defined( 'ABSPATH' ) || exit;
?>
<ul class="q-sologrid">
	<?php foreach ( $solos as $s ) :
		$cover = Quest_Feed::media( $s->ID );
		$spec  = Quest_Solo::specialty( $s->ID );
		$score = Quest_Solo::score( $s->ID );
		$n_img = count( Quest_Solo::gallery( $s->ID ) );
		?>
		<li class="q-solocard">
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
		</li>
	<?php endforeach; ?>
</ul>
