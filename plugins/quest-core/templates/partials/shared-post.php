<?php
/**
 * The original inside a shared post. Expects $shared (WP_Post, or null when it can't be seen) and
 * $avatar_of from feed.php.
 */

defined( 'ABSPATH' ) || exit;

if ( ! $shared ) : ?>
	<p class="q-shared q-shared--gone q-muted"><?php esc_html_e( 'This post isn’t available any more.', 'quest-core' ); ?></p>
	<?php
	return;
endif;

$sh_author = (int) $shared->post_author;
$sh_name   = get_the_author_meta( 'display_name', $sh_author );
$sh_media  = Quest_Feed::media( $shared->ID );
$sh_solo   = Quest_Solo::is_solo( $shared );
$sh_link   = Quest_Feed::permalink( $shared );
?>
<div class="q-shared">
	<div class="q-post__head">
		<a class="q-post__pic" href="<?php echo esc_url( Quest_Profiles::profile_url( $sh_author ) . '#feed' ); ?>" tabindex="-1" aria-hidden="true"><?php echo $avatar_of( $sh_author, $sh_name ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
		<span class="q-post__who">
			<a href="<?php echo esc_url( Quest_Profiles::profile_url( $sh_author ) . '#feed' ); ?>"><b><?php echo esc_html( $sh_name ); ?></b></a>
			<a class="q-muted q-small" href="<?php echo esc_url( $sh_link ); ?>"><time datetime="<?php echo esc_attr( (string) get_post_time( 'c', true, $shared ) ); ?>"><?php /* translators: %s: time span such as "3 hours" */ echo esc_html( sprintf( __( '%s ago', 'quest-core' ), human_time_diff( (int) get_post_time( 'U', true, $shared ) ) ) ); ?></time></a>
		</span>
		<?php if ( $sh_solo ) : ?><span class="q-post__kind q-post__kind--solo"><?php esc_html_e( 'Solo quest', 'quest-core' ); ?></span><?php endif; ?>
	</div>
	<?php if ( $sh_solo ) : ?>
		<h3 class="q-post__title"><a href="<?php echo esc_url( $sh_link ); ?>"><?php echo esc_html( Quest_Solo::title( $shared->ID ) ); ?></a></h3>
	<?php endif; ?>
	<?php if ( '' !== trim( $shared->post_content ) ) : ?>
		<div class="q-post__text"><?php echo wp_kses_post( wpautop( esc_html( $shared->post_content ) ) ); ?></div>
	<?php endif; ?>
	<?php if ( $sh_media ) : ?>
		<div class="q-post__media">
			<?php if ( 'video' === $sh_media['type'] ) : ?>
				<video src="<?php echo esc_url( $sh_media['url'] ); ?>" controls playsinline preload="metadata"></video>
			<?php else : ?>
				<img src="<?php echo esc_url( $sh_media['url'] ); ?>" alt="" loading="lazy">
			<?php endif; ?>
		</div>
	<?php endif; ?>
</div>
