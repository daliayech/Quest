<?php
/**
 * Proposed sheet changes waiting for the creators who accepted (Quest_Changes).
 * Vars from quest-page.php: $qid, $uid, $is_co, $nonce.
 */

defined( 'ABSPATH' ) || exit;

$q_change = Quest_Changes::pending( $qid );
if ( ! $q_change || ! $uid ) {
	return;
}
$q_need = Quest_Changes::confirmers( $qid );
$q_ok   = array_map( 'intval', (array) $q_change['ok'] );
$q_mine = in_array( $uid, $q_need, true );
if ( ! $is_co && ! $q_mine && ! current_user_can( 'manage_options' ) ) {
	return;
}
$q_ago = human_time_diff( strtotime( $q_change['at'] . ' UTC' ) );
?>
<section class="q-panel q-qchange" id="changes" aria-labelledby="q-qchange-h">
	<div class="q-qchange__head">
		<h2 id="q-qchange-h" class="q-panel__title">
			<?php
			echo esc_html(
				$is_co
					? __( 'Your changes are waiting for the team', 'quest-core' )
					/* translators: %s: company name */
					: sprintf( __( '%s wants to change the quest', 'quest-core' ), Quest_Quests::name( Quest_Quests::company( $qid ) ) )
			);
			?>
		</h2>
		<span class="q-muted q-small"><?php /* translators: %s: time ago */ echo esc_html( sprintf( __( '%s ago', 'quest-core' ), $q_ago ) ); ?></span>
	</div>
	<p class="q-muted"><?php esc_html_e( 'Nothing changes until every creator on the quest confirms. If one declines, the quest stays as it was.', 'quest-core' ); ?></p>
	<ul class="q-qchange__lines">
		<?php foreach ( (array) $q_change['lines'] as $q_line ) : ?><li><?php echo esc_html( Quest_I18n::replay( (string) $q_line ) ); ?></li><?php endforeach; ?>
	</ul>
	<ul class="q-qchange__who" aria-label="<?php esc_attr_e( 'Who has to confirm', 'quest-core' ); ?>">
		<?php foreach ( $q_need as $q_c ) : $q_yes = in_array( $q_c, $q_ok, true ); ?>
			<li class="<?php echo $q_yes ? 'is-ok' : 'is-wait'; ?>"><span aria-hidden="true"><?php echo $q_yes ? '✓' : '…'; ?></span> <?php echo esc_html( Quest_Quests::name( $q_c ) ); ?> <span class="q-muted q-small"><?php echo $q_yes ? esc_html__( 'confirmed', 'quest-core' ) : esc_html__( 'waiting', 'quest-core' ); ?></span></li>
		<?php endforeach; ?>
	</ul>
	<?php if ( $q_mine && ! in_array( $uid, $q_ok, true ) ) : ?>
		<div class="q-qchange__acts">
			<form method="post"><?php echo $nonce( 'change_confirm' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><button class="q-btn q-btn--amber" type="submit"><?php esc_html_e( 'Confirm the changes', 'quest-core' ); ?></button></form>
			<details class="q-qchange__decline">
				<summary class="q-btn q-btn--ghost"><?php esc_html_e( 'Decline', 'quest-core' ); ?></summary>
				<form method="post" class="q-qnext__form"><?php echo $nonce( 'change_decline' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<label class="q-field"><span class="q-field__label"><?php esc_html_e( 'Why? (optional, the company sees it)', 'quest-core' ); ?></span><input type="text" name="text" maxlength="300"></label>
					<button class="q-btn q-btn--ghost" type="submit"><?php esc_html_e( 'Decline the changes', 'quest-core' ); ?></button>
				</form>
			</details>
		</div>
	<?php elseif ( $q_mine ) : ?>
		<p class="q-small"><?php esc_html_e( 'You confirmed. Waiting for the rest of the team.', 'quest-core' ); ?></p>
	<?php elseif ( $is_co ) : ?>
		<div class="q-qchange__acts">
			<a class="q-btn q-btn--ghost" href="<?php echo esc_url( Quest_Quests::url( $qid, 'edit' ) ); ?>"><?php esc_html_e( 'Edit the changes', 'quest-core' ); ?></a>
			<form method="post"><?php echo $nonce( 'change_withdraw' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><button class="q-btn q-btn--ghost" type="submit"><?php esc_html_e( 'Withdraw', 'quest-core' ); ?></button></form>
		</div>
	<?php endif; ?>
</section>
