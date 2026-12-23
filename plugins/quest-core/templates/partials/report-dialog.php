<?php
/**
 * The "Report" pop-up, once per page. The theme's main.js opens it from any [data-q-report] button.
 */
defined( 'ABSPATH' ) || exit;
?>
<dialog class="q-dialog q-reportbox" id="q-reportbox" aria-labelledby="q-reportbox-title" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'quest_report' ) ); ?>" data-t-fail="<?php esc_attr_e( 'Your report was not sent. Try again.', 'quest-core' ); ?>">
	<div class="q-dialog__head">
		<h2 id="q-reportbox-title"
			data-post="<?php esc_attr_e( 'Report this post', 'quest-core' ); ?>"
			data-comment="<?php esc_attr_e( 'Report this comment', 'quest-core' ); ?>"
			data-service="<?php esc_attr_e( 'Report this service', 'quest-core' ); ?>"
			data-profile="<?php esc_attr_e( 'Report this member', 'quest-core' ); ?>"
			data-message="<?php esc_attr_e( 'Report this message', 'quest-core' ); ?>"></h2>
		<button type="button" class="q-ibtn" data-q-close aria-label="<?php esc_attr_e( 'Close', 'quest-core' ); ?>">×</button>
	</div>
	<form class="q-stack" data-q-report-form>
		<fieldset class="q-field">
			<legend class="q-field__label"><?php esc_html_e( 'What is wrong?', 'quest-core' ); ?></legend>
			<?php foreach ( Quest_Reports::reasons() as $key => $label ) : ?>
				<label class="q-reportbox__opt"><input type="radio" name="reason" value="<?php echo esc_attr( $key ); ?>" required> <span><?php echo esc_html( $label ); ?></span></label>
			<?php endforeach; ?>
		</fieldset>
		<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Anything the Quest team should know? (needed for “Something else”)', 'quest-core' ); ?></span>
			<textarea name="details" rows="3" maxlength="<?php echo (int) Quest_Reports::MAX_DETAILS; ?>" data-q-noai></textarea></label>
		<p class="q-muted q-small" data-for="message" hidden><?php /* translators: %d: number of messages */ echo esc_html( sprintf( __( 'The Quest team will see this message and up to %d messages before it, nothing else from your chats.', 'quest-core' ), Quest_Reports::CONTEXT ) ); ?></p>
		<p class="q-muted q-small"><?php esc_html_e( 'The member is not told who reported them.', 'quest-core' ); ?></p>
		<p class="q-alert" role="alert" data-q-report-err hidden></p>
		<button type="submit" class="q-btn q-btn--amber"><?php esc_html_e( 'Send report', 'quest-core' ); ?></button>
	</form>
	<div class="q-reportbox__done" data-q-report-done hidden tabindex="-1">
		<p><b><?php esc_html_e( 'Thank you. The Quest team will look at it.', 'quest-core' ); ?></b></p>
		<p class="q-muted"><?php esc_html_e( 'You get a notification when it is decided.', 'quest-core' ); ?></p>
		<button type="button" class="q-btn" data-q-close><?php esc_html_e( 'Done', 'quest-core' ); ?></button>
	</div>
</dialog>
