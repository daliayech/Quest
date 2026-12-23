<?php
/**
 * The bar a new member sees on every page until they confirm their email.
 * main.js reads data-allowed and data-ask: a form that has to wait isn't sent, so nothing typed is lost,
 * and the bar comes to the bottom of the screen instead.
 * Vars: $p { ok }, $email, $notice { error, typed } or empty.
 */
defined( 'ABSPATH' ) || exit;

$q_error = (string) ( $notice['error'] ?? '' );
$q_typed = (string) ( $notice['typed'] ?? '' );
?>
<section class="q-warnbar q-confirmbar" aria-labelledby="q-confirm-title" data-q-confirm data-allowed="<?php echo esc_attr( (string) wp_json_encode( Quest_Confirm::ALLOWED ) ); ?>" data-ask="<?php esc_attr_e( 'Confirm your email to do this', 'quest-core' ); ?>">
	<div>
		<p id="q-confirm-title" data-q-confirm-title tabindex="-1"><b><?php esc_html_e( 'Confirm your email address', 'quest-core' ); ?></b></p>
		<p><?php
			echo empty( $p['ok'] )
				/* translators: %s: email address */
				? esc_html( sprintf( __( 'We couldn’t send the email to %s. Check the address, or send it again.', 'quest-core' ), $email ) )
				/* translators: %s: email address */
				: esc_html( sprintf( __( 'Open the link we sent to %s. Until then you can set up your profile and look around, but not post, message or join quests.', 'quest-core' ), $email ) );
		?></p>
		<?php if ( '' !== $q_error ) : ?>
			<p class="q-confirmbar__bad" role="alert"><?php echo esc_html( $q_error ); ?></p>
		<?php elseif ( $notice ) : ?>
			<p role="status"><b><?php esc_html_e( 'Sent. It can take a minute, and it may be in your spam folder.', 'quest-core' ); ?></b></p>
		<?php endif; ?>
	</div>
	<div class="q-confirmbar__do">
		<form method="post">
			<?php wp_nonce_field( 'quest_confirm_send', '_quest_nonce', false ); ?>
			<input type="hidden" name="quest_action" value="confirm_send">
			<button type="submit" class="q-btn q-btn--small"><?php esc_html_e( 'Send it again', 'quest-core' ); ?></button>
		</form>
		<details<?php echo '' !== $q_typed ? ' open' : ''; ?>>
			<summary><?php esc_html_e( 'Wrong address?', 'quest-core' ); ?></summary>
			<form method="post">
				<?php wp_nonce_field( 'quest_confirm_change', '_quest_nonce', false ); ?>
				<input type="hidden" name="quest_action" value="confirm_change">
				<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Your email address', 'quest-core' ); ?></span>
					<input type="email" name="email" value="<?php echo esc_attr( '' !== $q_typed ? $q_typed : $email ); ?>" autocomplete="email" required></label>
				<button type="submit" class="q-btn q-btn--small"><?php esc_html_e( 'Save and send', 'quest-core' ); ?></button>
			</form>
		</details>
	</div>
</section>
