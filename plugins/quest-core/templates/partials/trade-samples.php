<?php
/**
 * Solo quest samples in a trade card. Expects $tr_sample_ids (int[]).
 */

defined( 'ABSPATH' ) || exit;

$tr_solos = array_filter( array_map( 'get_post', array_filter( $tr_sample_ids ) ) );
if ( ! $tr_solos ) {
	return;
}
?>
<div class="q-trade__samples">
	<span class="q-muted q-small"><?php esc_html_e( 'Samples', 'quest-core' ); ?></span>
	<ul>
		<?php foreach ( $tr_solos as $s ) :
			$thumb = get_post_thumbnail_id( $s ) ? wp_get_attachment_image_url( get_post_thumbnail_id( $s ), 'medium' ) : '';
			?>
			<li><a href="<?php echo esc_url( Quest_Solo::url( $s->ID ) ); ?>" target="_blank" rel="noopener">
				<?php if ( $thumb ) : ?><img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy" width="64" height="48"><?php endif; ?>
				<span><?php echo esc_html( Quest_Solo::title( $s->ID ) ?: __( 'Solo quest', 'quest-core' ) ); ?></span>
			</a></li>
		<?php endforeach; ?>
	</ul>
</div>
