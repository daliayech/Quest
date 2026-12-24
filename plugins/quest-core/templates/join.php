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
// A pen nib, an office building and a compass.
$icons = array(
	'creator'  => '<path d="M24 5 36 25l-6 12H18l-6-12z"/><path d="M24 5v18"/><circle cx="24" cy="26" r="3"/><path d="M17 43h14"/>',
	'company'  => '<path d="M9 43V9l18-4v38"/><path d="M27 18l12 4v21"/><path d="M5 43h38"/><path d="M15 16h6M15 23h6M15 30h6M33 28v0M33 35v0"/><path d="M15 43v-6h6v6"/>',
	'explorer' => '<circle cx="24" cy="24" r="19"/><path d="m32 16-5 11-11 5 5-11z"/><path d="M24 5v4M24 39v4M5 24h4M39 24h4"/>',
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

	<fieldset class="q-types">
		<legend><?php esc_html_e( 'I am a…', 'quest-core' ); ?></legend>
		<div class="q-types__row">
			<?php foreach ( $types as $key => list( $label ) ) : ?>
				<label class="q-type">
					<input type="radio" name="account_type" value="<?php echo esc_attr( $key ); ?>" aria-describedby="q-type-<?php echo esc_attr( $key ); ?>" <?php checked( $chosen, $key ); ?> required>
					<span class="q-type__tile">
						<svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?php echo $icons[ $key ]; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed SVG shapes above. ?></svg>
						<span class="q-type__name"><?php echo esc_html( $label ); ?></span>
					</span>
				</label>
			<?php endforeach; ?>
		</div>
		<?php foreach ( $types as $key => list( , $hint ) ) : // Only the chosen type's line shows. ?>
			<p class="q-type__hint" id="q-type-<?php echo esc_attr( $key ); ?>" data-type="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $hint ); ?></p>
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
		<span><?php echo Quest_Legal::consent(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></span>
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
