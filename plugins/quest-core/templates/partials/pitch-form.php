<?php
/**
 * "Pitch a project" pop-up on a company's profile, for creators (Quest_Pitches).
 * Expects from profile-page.php: $member_id (the company), $member.
 */

defined( 'ABSPATH' ) || exit;

$pf_uid   = get_current_user_id();
$pf_why   = Quest_Pitches::cannot( $pf_uid, $member_id );
$pf_solos = Quest_Solo::for_creator( $pf_uid, 30 );
$pf_today = Quest_Availability::today();
?>
<dialog class="q-dialog q-pitch q-pitchproj" id="q-pitchproj" aria-labelledby="q-pitchproj-title">
	<div class="q-dialog__head">
		<h2 id="q-pitchproj-title"><?php echo esc_html( sprintf( /* translators: %s: company */ __( 'Pitch a project to %s', 'quest-core' ), $member->display_name ) ); ?></h2>
		<button type="button" class="q-ibtn" data-q-close aria-label="<?php esc_attr_e( 'Close', 'quest-core' ); ?>">×</button>
	</div>
	<?php if ( '' !== $pf_why ) : ?>
		<p class="q-muted"><?php echo esc_html( $pf_why ); ?></p>
	<?php else : ?>
		<p class="q-muted"><?php echo esc_html( sprintf( /* translators: %d: days */ __( 'Propose a Co-op quest you would lead: the idea, your role and your price. The company accepts, counters or declines within %d days. If it accepts, it becomes a Co-op quest with you on the team, with full Co-op XP.', 'quest-core' ), Quest_Trades::EXPIRE_DAYS ) ); ?></p>
		<form method="post" class="q-stack">
			<?php wp_nonce_field( 'quest_pitch_project', '_quest_nonce' ); ?>
			<input type="hidden" name="quest_action" value="pitch_project">
			<input type="hidden" name="company" value="<?php echo (int) $member_id; ?>">
			<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Project title', 'quest-core' ); ?></span><input type="text" name="title" maxlength="120" required placeholder="<?php esc_attr_e( 'e.g. Ramadan launch video series', 'quest-core' ); ?>"></label>
			<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'The idea', 'quest-core' ); ?></span><textarea name="idea" rows="5" required minlength="20" maxlength="4000" placeholder="<?php esc_attr_e( 'What you would make, why it fits this company, and what they get', 'quest-core' ); ?>"></textarea></label>
			<div class="q-trade__form">
				<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Your role', 'quest-core' ); ?></span><input type="text" name="role" maxlength="80" required placeholder="<?php esc_attr_e( 'e.g. Director', 'quest-core' ); ?>"></label>
				<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Your price (TND)', 'quest-core' ); ?></span><input type="text" name="pay" inputmode="decimal" required class="q-input--short"></label>
			</div>
			<div class="q-trade__form">
				<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Start', 'quest-core' ); ?></span><input type="date" name="start" required min="<?php echo esc_attr( $pf_today ); ?>"></label>
				<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Deadline', 'quest-core' ); ?></span><input type="date" name="deadline" required min="<?php echo esc_attr( $pf_today ); ?>"></label>
			</div>
			<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Objectives (optional, one per line)', 'quest-core' ); ?></span><textarea name="objectives" rows="3" placeholder="<?php esc_attr_e( "Script\nShoot\nEdit and deliver", 'quest-core' ); ?>"></textarea></label>
			<fieldset class="q-field q-pitchproj__extra">
				<legend class="q-field__label"><?php echo esc_html( sprintf( /* translators: %d: max roles */ __( 'Other creators needed (optional, up to %d)', 'quest-core' ), Quest_Pitches::MAX_EXTRA ) ); ?></legend>
				<p class="q-muted q-small"><?php esc_html_e( 'These roles stay open: the company fills them once it accepts.', 'quest-core' ); ?></p>
				<?php for ( $i = 0; $i < 2; $i++ ) : ?>
					<div class="q-trade__form">
						<label class="q-field"><span class="screen-reader-text"><?php esc_html_e( 'Role', 'quest-core' ); ?></span><input type="text" name="extra_title[]" maxlength="80" placeholder="<?php esc_attr_e( 'Role, e.g. Sound designer', 'quest-core' ); ?>"></label>
						<label class="q-field"><span class="screen-reader-text"><?php esc_html_e( 'Pay (TND)', 'quest-core' ); ?></span><input type="text" name="extra_pay[]" inputmode="decimal" class="q-input--short" placeholder="<?php esc_attr_e( 'Pay (TND)', 'quest-core' ); ?>"></label>
					</div>
				<?php endfor; ?>
			</fieldset>
			<fieldset class="q-field q-pitch__solos">
				<legend class="q-field__label"><?php echo esc_html( sprintf( /* translators: %d: max samples */ __( 'Samples: up to %d of your Solo quests', 'quest-core' ), Quest_Trades::MAX_SAMPLES ) ); ?></legend>
				<?php if ( $pf_solos ) : ?>
					<div class="q-pitch__grid" data-q-pitch-solos data-max="<?php echo (int) Quest_Trades::MAX_SAMPLES; ?>">
						<?php foreach ( $pf_solos as $s ) :
							$thumb = get_post_thumbnail_id( $s ) ? wp_get_attachment_image_url( get_post_thumbnail_id( $s ), 'medium' ) : '';
							?>
							<label class="q-pitch__solo">
								<input type="checkbox" name="solos[]" value="<?php echo (int) $s->ID; ?>">
								<?php if ( $thumb ) : ?><img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy" width="120" height="80"><?php else : ?><span class="q-pitch__blank" aria-hidden="true">◆</span><?php endif; ?>
								<span><?php echo esc_html( Quest_Solo::title( $s->ID ) ?: __( 'Solo quest', 'quest-core' ) ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				<?php else : ?>
					<p class="q-muted q-small"><?php esc_html_e( 'You have no Solo quests yet. Posting one gives companies something to look at.', 'quest-core' ); ?></p>
				<?php endif; ?>
			</fieldset>
			<button class="q-btn q-btn--amber" type="submit"><?php esc_html_e( 'Send pitch', 'quest-core' ); ?></button>
		</form>
	<?php endif; ?>
</dialog>
