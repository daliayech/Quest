<?php
/**
 * Shown when an address does not exist, such as a profile that is not public.
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<section class="q-hero">
	<p class="q-hero__eyebrow">404</p>
	<h1 class="q-hero__title"><?php esc_html_e( 'This page could not be found', 'quest-theme' ); ?></h1>
	<p class="q-hero__text"><?php esc_html_e( 'The link may be old, or this profile is not public.', 'quest-theme' ); ?></p>
	<p><a class="q-btn" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Back to home', 'quest-theme' ); ?></a></p>
</section>
<?php
get_footer();
