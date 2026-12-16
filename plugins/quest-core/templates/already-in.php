<?php defined( 'ABSPATH' ) || exit; ?>
<div class="q-card q-auth">
	<h2><?php esc_html_e( 'You\'re already logged in', 'quest-core' ); ?></h2>
	<p>
		<a class="q-btn" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Go to Quest', 'quest-core' ); ?></a>
		<a class="q-btn q-btn--ghost" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Log out', 'quest-core' ); ?></a>
	</p>
</div>
