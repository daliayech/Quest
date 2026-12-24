<?php
/**
 * The "Share" pop-up, once per page. The theme's main.js opens it from [data-share-feed] buttons.
 */
defined( 'ABSPATH' ) || exit;
?>
<dialog class="q-dialog q-reportbox" id="q-sharebox" aria-labelledby="q-sharebox-title" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'quest_share' ) ); ?>" data-t-fail="<?php esc_attr_e( 'It was not shared. Try again.', 'quest-core' ); ?>" data-t-copied="<?php esc_attr_e( 'Link copied', 'quest-core' ); ?>">
	<div class="q-dialog__head">
		<h2 id="q-sharebox-title"><?php esc_html_e( 'Share this post', 'quest-core' ); ?></h2>
		<button type="button" class="q-ibtn" data-q-close aria-label="<?php esc_attr_e( 'Close', 'quest-core' ); ?>">×</button>
	</div>
	<form class="q-stack" data-q-share-form>
		<input type="hidden" name="quest_action" value="feed_share">
		<p class="q-muted" data-q-share-by></p>
		<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Say something about it (optional)', 'quest-core' ); ?></span>
			<textarea name="text" rows="3" maxlength="<?php echo (int) Quest_Shares::MAX_CHARS; ?>" data-q-noai></textarea></label>
		<p class="q-alert" role="alert" data-q-share-err hidden></p>
		<button type="submit" class="q-btn q-btn--amber"><?php esc_html_e( 'Share on my feed', 'quest-core' ); ?></button>
	</form>
	<div class="q-reportbox__done" data-q-share-done hidden tabindex="-1">
		<p><b data-q-share-new><?php esc_html_e( 'It is on your feed now.', 'quest-core' ); ?></b><b data-q-share-old><?php esc_html_e( 'You already shared this post on your feed.', 'quest-core' ); ?></b></p>
		<a class="q-btn" href="#" data-q-share-see><?php esc_html_e( 'See it', 'quest-core' ); ?></a>
	</div>
	<div class="q-sharebox__link">
		<button type="button" class="q-btn q-btn--ghost q-btn--small" data-q-share-copy><?php esc_html_e( 'Copy the link', 'quest-core' ); ?></button>
		<button type="button" class="q-btn q-btn--ghost q-btn--small" data-q-share-more hidden><?php esc_html_e( 'Send it with another app', 'quest-core' ); ?></button>
	</div>
</dialog>
