<?php
/**
 * Regular pages, including Join, Log in and Set up your profile.
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();
	?>
	<article <?php post_class( 'q-page' ); ?>>
		<?php the_content(); ?>
	</article>
	<?php
endwhile;

get_footer();
