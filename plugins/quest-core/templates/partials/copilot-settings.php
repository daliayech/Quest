<?php
/**
 * Edit profile > Co-pilot: free Quest AI allowance, or the member's own AI key. Saved with AJAX by assets/js/copilot.js.
 * Vars: $uid, $own.
 */
defined( 'ABSPATH' ) || exit;

$q_status    = Quest_Copilot::status( $uid );
$q_providers = Quest_Copilot_AI::providers();
$q_sel       = $own ? $own['provider'] : 'anthropic';
?>
<div class="q-copset" data-q-copset data-t-ok="<?php esc_attr_e( 'The key works. Pick a model, then save.', 'quest-core' ); ?>">
	<h2><?php esc_html_e( 'AI co-pilot', 'quest-core' ); ?></h2>
	<p class="q-muted"><?php esc_html_e( 'The co-pilot helps you write quest sheets, pitches, offers, bios and service packages, and finds creators, quests and services for you. It only writes drafts: you always decide what is saved or sent.', 'quest-core' ); ?></p>

	<div class="q-copset__now">
		<?php if ( $own ) : ?>
			<p><b><?php echo esc_html( sprintf( /* translators: 1: AI company, 2: last 4 characters */ __( 'Using your own %1$s key ending in %2$s.', 'quest-core' ), $q_providers[ $own['provider'] ]['label'], $own['last4'] ) ); ?></b> <?php esc_html_e( 'No Quest limit. The AI company bills you directly.', 'quest-core' ); ?></p>
		<?php else : ?>
			<p><b><?php echo esc_html( sprintf( /* translators: %d: messages left */ __( 'Using Quest AI: %d messages left this month.', 'quest-core' ), (int) $q_status['left'] ) ); ?></b> <?php echo esc_html( sprintf( /* translators: %d: free messages */ __( 'Everyone gets %d free messages a month, back on the 1st.', 'quest-core' ), (int) $q_status['free'] ) ); ?></p>
		<?php endif; ?>
	</div>

	<fieldset class="q-field">
		<legend class="q-field__label"><?php esc_html_e( 'Use your own AI key (optional)', 'quest-core' ); ?></legend>
		<p class="q-field__hint"><?php esc_html_e( 'Add an API key from Claude, ChatGPT or Gemini and the co-pilot uses it with no Quest limit. Your key is stored encrypted, only used from Quest’s server, and never shown again. Chat subscriptions such as Claude Pro or ChatGPT Plus can’t be linked: you need an API key from the company’s developer site.', 'quest-core' ); ?></p>
		<div class="q-row">
			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'AI company', 'quest-core' ); ?></span>
				<select data-q-copset-provider>
					<?php foreach ( $q_providers as $q_key => $q_p ) : ?>
						<option value="<?php echo esc_attr( $q_key ); ?>" data-keys="<?php echo esc_url( $q_p['keys'] ); ?>" data-hint="<?php echo esc_attr( $q_p['hint'] ); ?>" <?php selected( $q_sel, $q_key ); ?>><?php echo esc_html( $q_p['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'API key', 'quest-core' ); ?></span>
				<input type="password" autocomplete="off" spellcheck="false" data-q-copset-key placeholder="<?php echo esc_attr( $own ? '•••• ' . $own['last4'] : '' ); ?>">
				<span class="q-field__hint"><span data-q-copset-hint></span> · <a href="<?php echo esc_url( $q_providers[ $q_sel ]['keys'] ); ?>" target="_blank" rel="noopener" data-q-copset-link><?php esc_html_e( 'Get a key', 'quest-core' ); ?></a></span>
			</label>
		</div>
		<label class="q-field" data-q-copset-mwrap<?php echo $own ? '' : ' hidden'; ?>>
			<span class="q-field__label"><?php esc_html_e( 'Model', 'quest-core' ); ?></span>
			<select data-q-copset-model>
				<?php if ( $own && $own['model'] ) : ?><option value="<?php echo esc_attr( $own['model'] ); ?>" selected><?php echo esc_html( $own['model'] ); ?></option><?php endif; ?>
			</select>
		</label>
		<p class="q-alert" data-q-copset-err hidden></p>
		<p class="q-toast q-toast--inline" data-q-copset-ok hidden role="status"></p>
		<div class="q-copset__actions">
			<button type="button" class="q-btn q-btn--ghost" data-q-copset-test><?php esc_html_e( 'Test key', 'quest-core' ); ?></button>
			<button type="button" class="q-btn" data-q-copset-save><?php esc_html_e( 'Save key', 'quest-core' ); ?></button>
			<?php if ( $own ) : ?>
				<button type="button" class="q-btn q-btn--ghost q-btn--danger" data-q-copset-remove><?php esc_html_e( 'Remove my key', 'quest-core' ); ?></button>
			<?php endif; ?>
		</div>
	</fieldset>
	<p class="q-small q-muted"><?php esc_html_e( 'Your co-pilot chats are kept for 30 days so you can scroll back, then deleted. You can clear them any time from the co-pilot panel.', 'quest-core' ); ?></p>
</div>
