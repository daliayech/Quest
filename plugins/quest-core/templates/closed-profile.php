<?php
/** The address of a member who closed their account. */
defined( 'ABSPATH' ) || exit;

get_header();
?>
<section class="q-panel q-closedprofile">
	<h1><?php esc_html_e( 'Former member', 'quest-core' ); ?></h1>
	<p><?php esc_html_e( 'This member closed their account, so their profile is gone.', 'quest-core' ); ?></p>
	<p><a class="q-btn" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Go to Home', 'quest-core' ); ?></a></p>
</section>
<?php
get_footer();
