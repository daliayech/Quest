<?php
/**
 * Sign-up form. Vars: $errors, $old.
 */
defined( 'ABSPATH' ) || exit;

$types = array(
	'creator'  => array( __( 'Creator', 'quest-core' ), __( 'Take on quests, earn XP, level up and show off your work.', 'quest-core' ) ),
	'company'  => array( __( 'Company', 'quest-core' ), __( 'Post Co-op quests, find creators and build your team.', 'quest-core' ) ),
	'explorer' => array( __( 'Explorer', 'quest-core' ), __( 'Browse, follow creators, like, save and comment.', 'quest-core' ) ),
);
// The home page's Hire / Work buttons link here with ?as=company or ?as=creator to pick the type.
$q_as   = isset( $_GET['as'] ) ? sanitize_key( wp_unslash( $_GET['as'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$chosen = $old['account_type'] ?? ( isset( $types[ $q_as ] ) ? $q_as : 'creator' );
?>
<form class="q-card q-auth" method="post" novalidate>
	<h2><?php esc_html_e( 'Join Quest', 'quest-core' ); ?></h2>

	<?php if ( ! empty( $errors['general'] ) ) : ?>
		<p class="q-alert" role="alert"><?php echo esc_html( $errors['general'] ); ?></p>
	<?php endif; ?>

	<fieldset class="q-choice">
		<legend><?php esc_html_e( 'I am a…', 'quest-core' ); ?></legend>
		<?php foreach ( $types as $key => list( $label, $hint ) ) : ?>
			<label class="q-choice__card">
				<input type="radio" name="account_type" value="<?php echo esc_attr( $key ); ?>" <?php checked( $chosen, $key ); ?> required>
				<span class="q-choice__title"><?php echo esc_html( $label ); ?></span>
				<span class="q-choice__hint"><?php echo esc_html( $hint ); ?></span>
			</label>
		<?php endforeach; ?>
		<?php $field = 'account_type'; include __DIR__ . '/_error.php'; ?>
	</fieldset>

	<label class="q-field">
		<span class="q-field__label" data-company="<?php esc_attr_e( 'Company name', 'quest-core' ); ?>" data-person="<?php esc_attr_e( 'Your name', 'quest-core' ); ?>"><?php echo 'company' === $chosen ? esc_html__( 'Company name', 'quest-core' ) : esc_html__( 'Your name', 'quest-core' ); ?></span>
		<input type="text" name="display_name" value="<?php echo esc_attr( $old['display_name'] ?? '' ); ?>" autocomplete="name" required>
		<?php $field = 'display_name'; include __DIR__ . '/_error.php'; ?>
	</label>

	<label class="q-field">
		<span class="q-field__label"><?php esc_html_e( 'Email', 'quest-core' ); ?></span>
		<input type="email" name="email" value="<?php echo esc_attr( $old['email'] ?? '' ); ?>" autocomplete="email" required>
		<?php if ( Quest_Mail::settings()['confirm'] ) : ?><span class="q-field__hint"><?php esc_html_e( 'We’ll send you a link to confirm it.', 'quest-core' ); ?></span><?php endif; ?>
		<?php $field = 'email'; include __DIR__ . '/_error.php'; ?>
	</label>

	<label class="q-field">
		<span class="q-field__label"><?php esc_html_e( 'Password', 'quest-core' ); ?></span>
		<input type="password" name="password" minlength="8" autocomplete="new-password" required>
		<span class="q-field__hint"><?php esc_html_e( 'At least 8 characters.', 'quest-core' ); ?></span>
		<?php $field = 'password'; include __DIR__ . '/_error.php'; ?>
	</label>

	<label class="q-check">
		<input type="checkbox" name="agree" value="1" required>
		<span><?php esc_html_e( 'I accept the terms of use and the privacy policy.', 'quest-core' ); ?></span>
	</label>
	<?php $field = 'agree'; include __DIR__ . '/_error.php'; ?>

	<?php wp_nonce_field( 'quest_join', '_quest_nonce' ); ?>
	<input type="hidden" name="quest_action" value="join">
	<button type="submit" class="q-btn q-btn--wide"><?php esc_html_e( 'Start my quest', 'quest-core' ); ?></button>

	<p class="q-auth__switch">
		<?php esc_html_e( 'Already a member?', 'quest-core' ); ?>
		<a href="<?php echo esc_url( Quest_Accounts::url( 'login' ) ); ?>"><?php esc_html_e( 'Log in', 'quest-core' ); ?></a>
	</p>
</form>
