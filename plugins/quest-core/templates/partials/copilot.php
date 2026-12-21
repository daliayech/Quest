<?php
/**
 * The co-pilot panel (opened from the side rail) and the "Write with AI" pop-up. Filled by assets/js/copilot.js.
 * Vars: $uid, $type, $id, $status.
 */
defined( 'ABSPATH' ) || exit;

$q_cop_starters = array(
	'company'  => array( __( 'Turn my idea into a quest sheet', 'quest-core' ), __( 'Find creators for a 30s product video', 'quest-core' ), __( 'Summarise this quest for me', 'quest-core' ) ),
	'creator'  => array( __( 'How do I rank up?', 'quest-core' ), __( 'Find open quests that fit me', 'quest-core' ), __( 'Improve my bio', 'quest-core' ) ),
	'explorer' => array( __( 'Find a logo designer under 200 TND', 'quest-core' ), __( 'How does Quest work?', 'quest-core' ) ),
)[ Quest_Accounts::role_of( $uid ) ] ?? array();
?>
<div class="q-cop" data-q-cop
	data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
	data-nonce="<?php echo esc_attr( wp_create_nonce( 'quest_copilot' ) ); ?>"
	data-ctx-type="<?php echo esc_attr( $type ); ?>" data-ctx-id="<?php echo (int) $id; ?>"
	data-status="<?php echo esc_attr( wp_json_encode( $status ) ); ?>"
	data-t-left="<?php /* translators: %d: messages left */ esc_attr_e( '%d free messages left this month', 'quest-core' ); ?>"
	data-t-own="<?php /* translators: %s: AI company */ esc_attr_e( 'Using your own %s key', 'quest-core' ); ?>"
	data-t-nokey="<?php esc_attr_e( 'Add your own AI key to start', 'quest-core' ); ?>"
	data-t-thinking="<?php esc_attr_e( 'Thinking…', 'quest-core' ); ?>"
	data-t-fail="<?php esc_attr_e( 'Something went wrong. Try again.', 'quest-core' ); ?>"
	data-t-copy="<?php esc_attr_e( 'Copy', 'quest-core' ); ?>"
	data-t-copied="<?php esc_attr_e( 'Copied', 'quest-core' ); ?>"
	data-t-for="<?php /* translators: %s: name of the text box */ esc_attr_e( 'For: %s', 'quest-core' ); ?>"
	data-t-write="<?php esc_attr_e( 'Write with AI', 'quest-core' ); ?>"
	data-t-undo="<?php esc_attr_e( 'Undo', 'quest-core' ); ?>"
	data-t-filled="<?php esc_attr_e( 'Draft added to the box. Read it over before you save.', 'quest-core' ); ?>"
	data-t-clear="<?php esc_attr_e( 'Clear this chat? It cannot be undone.', 'quest-core' ); ?>">

	<aside class="q-cop__panel" id="q-copilot-panel" hidden aria-labelledby="q-cop-title">
		<header class="q-cop__head">
			<div>
				<h2 id="q-cop-title"><span class="q-cop__spark" aria-hidden="true">✦</span> <?php esc_html_e( 'Co-pilot', 'quest-core' ); ?></h2>
				<p class="q-cop__status" data-q-cop-status></p>
			</div>
			<div class="q-cop__tools">
				<a class="q-ibtn" href="<?php echo esc_url( Quest_Profiles::edit_url( 'copilot' ) ); ?>" title="<?php esc_attr_e( 'Co-pilot settings', 'quest-core' ); ?>" aria-label="<?php esc_attr_e( 'Co-pilot settings', 'quest-core' ); ?>"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3h0a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8v0a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg></a>
				<button type="button" class="q-ibtn" data-q-cop-clear title="<?php esc_attr_e( 'Clear chat', 'quest-core' ); ?>" aria-label="<?php esc_attr_e( 'Clear chat', 'quest-core' ); ?>"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg></button>
				<button type="button" class="q-ibtn" data-q-cop-close aria-label="<?php esc_attr_e( 'Close co-pilot', 'quest-core' ); ?>"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
			</div>
		</header>
		<div class="q-cop__log" data-q-cop-log aria-live="polite">
			<div class="q-cop__hello" data-q-cop-hello>
				<p><?php esc_html_e( 'Ask me anything about Quest, or what you are working on. I can see the page you have open. I only write drafts: you decide what gets saved or sent.', 'quest-core' ); ?></p>
				<?php $q_cop_nokey = ! empty( $status['off'] ) && empty( $status['own'] ); ?>
				<div class="q-cop__nokey" data-q-cop-nokey<?php echo $q_cop_nokey ? '' : ' hidden'; ?>>
					<p><b><?php esc_html_e( 'Bring your own AI', 'quest-core' ); ?></b><br><?php esc_html_e( 'The co-pilot runs on your own AI key. Gemini keys from Google are free, and it takes about a minute to get one. Claude and ChatGPT keys work too, paid per use. Add it once in Edit profile and it works everywhere on Quest.', 'quest-core' ); ?></p>
					<a class="q-btn" href="<?php echo esc_url( Quest_Profiles::edit_url( 'copilot' ) ); ?>"><?php esc_html_e( 'Get a free key', 'quest-core' ); ?></a>
				</div>
				<?php if ( $q_cop_starters && ! $q_cop_nokey ) : ?>
					<div class="q-cop__starters">
						<?php foreach ( $q_cop_starters as $q_s ) : ?>
							<button type="button" class="q-cop__chip" data-q-cop-starter><?php echo esc_html( $q_s ); ?></button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<form class="q-cop__form" data-q-cop-form>
			<label class="screen-reader-text" for="q-cop-input"><?php esc_html_e( 'Message the co-pilot', 'quest-core' ); ?></label>
			<textarea id="q-cop-input" rows="1" maxlength="<?php echo (int) Quest_Copilot::MAX_LEN; ?>" placeholder="<?php esc_attr_e( 'Ask the co-pilot…', 'quest-core' ); ?>" data-q-cop-input data-q-noai></textarea>
			<button type="submit" class="q-btn q-cop__send"><?php esc_html_e( 'Send', 'quest-core' ); ?></button>
		</form>
	</aside>

	<dialog class="q-dialog q-cop__write" data-q-cop-dialog aria-labelledby="q-cop-wtitle">
		<form method="dialog" class="q-cop__wform" data-q-cop-wform>
			<h2 id="q-cop-wtitle"><span class="q-cop__spark" aria-hidden="true">✦</span> <?php esc_html_e( 'Write with AI', 'quest-core' ); ?></h2>
			<p class="q-muted q-small" data-q-cop-wfor></p>
			<label class="q-field">
				<span class="q-field__label"><?php esc_html_e( 'What should it write?', 'quest-core' ); ?></span>
				<textarea rows="3" maxlength="<?php echo (int) Quest_Copilot::MAX_LEN; ?>" data-q-cop-wask data-q-noai placeholder="<?php esc_attr_e( 'e.g. A friendly bio for a motion designer with 5 years of experience', 'quest-core' ); ?>"></textarea>
			</label>
			<div class="q-cop__quick">
				<button type="button" class="q-cop__chip" data-q-cop-quick="<?php esc_attr_e( 'Make what is in the box clearer and more professional. Keep the meaning.', 'quest-core' ); ?>"><?php esc_html_e( 'Improve it', 'quest-core' ); ?></button>
				<button type="button" class="q-cop__chip" data-q-cop-quick="<?php esc_attr_e( 'Make what is in the box shorter.', 'quest-core' ); ?>"><?php esc_html_e( 'Shorter', 'quest-core' ); ?></button>
				<button type="button" class="q-cop__chip" data-q-cop-quick="Translate what is in the box into English.">English</button>
				<button type="button" class="q-cop__chip" data-q-cop-quick="Translate what is in the box into French.">Français</button>
				<button type="button" class="q-cop__chip" data-q-cop-quick="Translate what is in the box into Arabic.">العربية</button>
			</div>
			<p class="q-alert" data-q-cop-werr hidden></p>
			<p class="q-cop__wnokey" data-q-cop-wnokey hidden><?php esc_html_e( 'Write with AI uses your own AI key. Gemini keys are free.', 'quest-core' ); ?> <a href="<?php echo esc_url( Quest_Profiles::edit_url( 'copilot' ) ); ?>"><?php esc_html_e( 'Add my AI key', 'quest-core' ); ?></a></p>
			<p class="q-cop__wstatus q-small q-muted" data-q-cop-wstatus></p>
			<div class="q-cop__wactions">
				<button type="button" class="q-btn q-btn--ghost" data-q-cop-wcancel><?php esc_html_e( 'Cancel', 'quest-core' ); ?></button>
				<button type="submit" class="q-btn" data-q-cop-wgo><?php esc_html_e( 'Write it', 'quest-core' ); ?></button>
			</div>
		</form>
	</dialog>
</div>
