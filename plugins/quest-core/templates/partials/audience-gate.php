<?php
/**
 * "Do you have social media?" question that unlocks the Audience kit.
 * Vars: $uid, $said_no, optional $gate_back ('profile' when shown on the profile page). Posts to Quest_Profiles::handle_forms() (audience_gate).
 */
defined( 'ABSPATH' ) || exit;

$gate_nonce = wp_nonce_field( 'quest_audience_gate', '_quest_nonce', true, false ) . '<input type="hidden" name="quest_action" value="audience_gate">' . ( ! empty( $gate_back ) ? '<input type="hidden" name="back" value="profile">' : '' );
?>
<div class="q-aud-gate">
	<h2><?php esc_html_e( 'Do you have social media?', 'quest-core' ); ?></h2>
	<p class="q-muted">
		<?php
		echo $said_no
			? esc_html__( 'You said you don’t use social media, so your Audience section is hidden. Started an account since? Unlock it any time.', 'quest-core' )
			: esc_html__( 'If you have Instagram, TikTok, YouTube or another account with followers, unlock your Audience section: add your numbers and screenshots, Quest checks them, and they show on your profile with a Verified tick.', 'quest-core' );
		?>
	</p>
	<form method="post" action="<?php echo esc_url( Quest_Profiles::edit_url() ); ?>" class="q-aud-gate__actions">
		<?php echo $gate_nonce; // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<button class="q-btn" type="submit" name="has_social" value="yes"><?php esc_html_e( 'Yes, unlock Audience', 'quest-core' ); ?></button>
		<?php if ( ! $said_no ) : ?>
			<button class="q-btn q-btn--ghost" type="submit" name="has_social" value="no"><?php esc_html_e( 'No, I don’t', 'quest-core' ); ?></button>
		<?php endif; ?>
	</form>
</div>
