<?php
/**
 * The "Report a bug" pop-up, once per page. The theme's main.js opens it from [data-q-bug-open].
 */
defined( 'ABSPATH' ) || exit;
?>
<dialog class="q-dialog q-reportbox" id="q-bugbox" aria-labelledby="q-bugbox-title" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'quest_bug' ) ); ?>" data-t-fail="<?php esc_attr_e( 'Your report was not sent. Try again.', 'quest-core' ); ?>">
	<div class="q-dialog__head">
		<h2 id="q-bugbox-title"><?php esc_html_e( 'Report a bug', 'quest-core' ); ?></h2>
		<button type="button" class="q-ibtn" data-q-close aria-label="<?php esc_attr_e( 'Close', 'quest-core' ); ?>">×</button>
	</div>
	<form class="q-stack" data-q-bug-form>
		<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'What went wrong?', 'quest-core' ); ?></span>
			<textarea name="body" rows="5" maxlength="<?php echo (int) Quest_Bugs::MAX_TEXT; ?>" required placeholder="<?php esc_attr_e( 'What did you do, and what happened?', 'quest-core' ); ?>" data-q-noai></textarea></label>
		<p class="q-muted q-small"><?php esc_html_e( 'The page you are on, your browser and your screen size are sent with it.', 'quest-core' ); ?></p>
		<p class="q-alert" role="alert" data-q-bug-err hidden></p>
		<button type="submit" class="q-btn q-btn--amber"><?php esc_html_e( 'Send report', 'quest-core' ); ?></button>
	</form>
	<div class="q-reportbox__done" data-q-bug-done hidden tabindex="-1">
		<p><b><?php esc_html_e( 'Thank you. The Quest team will look at it.', 'quest-core' ); ?></b></p>
		<button type="button" class="q-btn" data-q-close><?php esc_html_e( 'Done', 'quest-core' ); ?></button>
	</div>
</dialog>
