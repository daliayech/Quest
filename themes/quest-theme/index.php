<?php
/**
 * Fallback template. Real pages (quest board, profiles, feed) come in later steps.
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<?php if ( is_user_logged_in() && isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
	<p class="q-toast" role="status"><?php esc_html_e( 'Tutorial quest complete! Your profile is set up.', 'quest-theme' ); ?></p>
<?php endif; ?>
<section class="q-hero">
	<p class="q-hero__eyebrow"><?php esc_html_e( 'Level 1', 'quest-theme' ); ?></p>
	<h1 class="q-hero__title"><?php esc_html_e( 'Your next quest starts here', 'quest-theme' ); ?></h1>
	<p class="q-hero__text"><?php esc_html_e( 'Quest is being built. Creators and companies will team up on quests, earn XP and level up.', 'quest-theme' ); ?></p>
	<div class="q-xp" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="20" aria-label="<?php esc_attr_e( 'Build progress', 'quest-theme' ); ?>">
		<span class="q-xp__fill" style="inline-size: 20%"></span>
	</div>
	<p class="q-xp__label"><?php esc_html_e( 'Build progress: step 3 of 12', 'quest-theme' ); ?></p>
</section>
<?php
get_footer();
