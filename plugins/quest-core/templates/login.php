<?php
/**
 * Log-in form. Vars: $errors, $old.
 */
defined( 'ABSPATH' ) || exit;
?>
<form class="q-card q-auth" method="post" novalidate>
	<h2><?php esc_html_e( 'Welcome back', 'quest-core' ); ?></h2>

	<?php if ( ! empty( $_GET['closing'] ) && empty( $errors['general'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a line. ?>
		<p class="q-toast q-toast--inline" role="status"><?php /* translators: %d: days */ echo esc_html( sprintf( __( 'Your account is closing. To keep it, sign in within %d days.', 'quest-core' ), Quest_Closing::UNDO_DAYS ) ); ?></p>
	<?php endif; ?>
	<?php if ( ! empty( $errors['general'] ) ) : ?>
		<p class="q-alert" role="alert"><?php echo esc_html( $errors['general'] ); ?></p>
	<?php endif; ?>

	<label class="q-field">
		<span class="q-field__label"><?php esc_html_e( 'Email', 'quest-core' ); ?></span>
		<input type="email" name="email" value="<?php echo esc_attr( $old['email'] ?? '' ); ?>" autocomplete="email" required>
	</label>

	<label class="q-field">
		<span class="q-field__label"><?php esc_html_e( 'Password', 'quest-core' ); ?></span>
		<input type="password" name="password" autocomplete="current-password" required>
	</label>

	<label class="q-check">
		<input type="checkbox" name="remember" value="1" checked>
		<span><?php esc_html_e( 'Keep me logged in', 'quest-core' ); ?></span>
	</label>

	<?php wp_nonce_field( 'quest_login', '_quest_nonce' ); ?>
	<input type="hidden" name="quest_action" value="login">
	<button type="submit" class="q-btn q-btn--wide"><?php esc_html_e( 'Log in', 'quest-core' ); ?></button>

	<p class="q-auth__switch">
		<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php esc_html_e( 'Forgot your password?', 'quest-core' ); ?></a>
		·
		<?php esc_html_e( 'New here?', 'quest-core' ); ?>
		<a href="<?php echo esc_url( Quest_Accounts::url( 'join' ) ); ?>"><?php esc_html_e( 'Join Quest', 'quest-core' ); ?></a>
	</p>
</form>
