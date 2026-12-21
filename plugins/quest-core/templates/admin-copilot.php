<?php
/**
 * wp-admin → Quest Co-pilot. Vars: $s, $daily, $top.
 */
defined( 'ABSPATH' ) || exit;

$q_spent = Quest_Copilot::spent_micro() / 1000000;
$q_from  = defined( 'QUEST_COPILOT_KEY' ) && QUEST_COPILOT_KEY;
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Quest Co-pilot', 'quest-core' ); ?></h1>
	<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'quest-core' ); ?></p></div>
	<?php endif; ?>
	<?php if ( '' === Quest_Copilot::builtin_key() ) : ?>
		<div class="notice notice-warning"><p><?php esc_html_e( 'Quest AI has no Anthropic API key yet, so only members with their own key can use the co-pilot. Add one below.', 'quest-core' ); ?></p></div>
	<?php endif; ?>

	<p style="font-size:15px"><b><?php echo esc_html( sprintf( /* translators: 1: spent, 2: cap */ __( 'Spent this month: $%1$s of $%2$s', 'quest-core' ), number_format_i18n( $q_spent, 2 ), number_format_i18n( (float) $s['cap_usd'], 2 ) ) ); ?></b>
		<span class="description"><?php esc_html_e( '(estimated from tokens at list prices; your Anthropic bill is the final word)', 'quest-core' ); ?></span></p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="quest_copilot_settings">
		<?php wp_nonce_field( 'quest_copilot_settings' ); ?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Quest AI', 'quest-core' ); ?></th>
				<td><label><input type="checkbox" name="enabled" value="1" <?php checked( $s['enabled'] ); ?>> <?php esc_html_e( 'On for everyone (members with their own key always keep it)', 'quest-core' ); ?></label></td></tr>
			<tr><th scope="row"><label for="q-cop-key"><?php esc_html_e( 'Anthropic API key', 'quest-core' ); ?></label></th>
				<td><?php if ( $q_from ) : ?>
						<p><?php esc_html_e( 'Set in wp-config.php (QUEST_COPILOT_KEY).', 'quest-core' ); ?></p>
					<?php else : ?>
						<input id="q-cop-key" type="password" name="key" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( '' !== Quest_Copilot::builtin_key() ? __( 'Saved. Paste a new one to replace it.', 'quest-core' ) : 'sk-ant-…' ); ?>">
						<?php if ( '' !== Quest_Copilot::builtin_key() ) : ?><label><input type="checkbox" name="remove_key" value="1"> <?php esc_html_e( 'Remove', 'quest-core' ); ?></label><?php endif; ?>
						<p class="description"><?php esc_html_e( 'Stored encrypted. Create one at platform.claude.com under API keys.', 'quest-core' ); ?></p>
					<?php endif; ?></td></tr>
			<tr><th scope="row"><label for="q-cop-model"><?php esc_html_e( 'Model', 'quest-core' ); ?></label></th>
				<td><select id="q-cop-model" name="model">
					<?php foreach ( Quest_Copilot::BUILTIN_MODELS as $q_id => $q_m ) : ?>
						<option value="<?php echo esc_attr( $q_id ); ?>" <?php selected( $s['model'], $q_id ); ?>><?php echo esc_html( sprintf( '%s ($%s / $%s per million tokens in / out)', $q_m['label'], $q_m['in'], $q_m['out'] ) ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
			<tr><th scope="row"><label for="q-cop-free"><?php esc_html_e( 'Free messages per month', 'quest-core' ); ?></label></th>
				<td><input id="q-cop-free" type="number" min="0" name="free" value="<?php echo (int) $s['free']; ?>" class="small-text"></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'More with coins', 'quest-core' ); ?></th>
				<td><input type="number" min="1" name="pack_coins" value="<?php echo (int) $s['pack_coins']; ?>" class="small-text"> <?php esc_html_e( 'coins =', 'quest-core' ); ?>
					<input type="number" min="1" name="pack_msgs" value="<?php echo (int) $s['pack_msgs']; ?>" class="small-text"> <?php esc_html_e( 'messages', 'quest-core' ); ?>
					<p class="description"><?php esc_html_e( 'Used once coins are built. Until then members only get the free messages.', 'quest-core' ); ?></p></td></tr>
			<tr><th scope="row"><label for="q-cop-cap"><?php esc_html_e( 'Monthly spending cap (USD)', 'quest-core' ); ?></label></th>
				<td><input id="q-cop-cap" type="number" min="0" step="1" name="cap_usd" value="<?php echo esc_attr( (string) $s['cap_usd'] ); ?>" class="small-text">
					<p class="description"><?php esc_html_e( 'Quest AI pauses for everyone until next month when this is reached. 0 = no cap.', 'quest-core' ); ?></p></td></tr>
		</table>
		<?php submit_button(); ?>
	</form>

	<h2><?php esc_html_e( 'Last 14 days', 'quest-core' ); ?></h2>
	<table class="widefat striped" style="max-width:640px">
		<thead><tr><th><?php esc_html_e( 'Day', 'quest-core' ); ?></th><th><?php esc_html_e( 'Quest AI messages', 'quest-core' ); ?></th><th><?php esc_html_e( 'Own-key messages', 'quest-core' ); ?></th><th><?php esc_html_e( 'Cost', 'quest-core' ); ?></th></tr></thead>
		<tbody>
		<?php if ( ! $daily ) : ?>
			<tr><td colspan="4"><?php esc_html_e( 'No co-pilot use yet.', 'quest-core' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( array_slice( (array) $daily, 0, 14, true ) as $q_day => $q_row ) : ?>
			<tr><td><?php echo esc_html( $q_day ); ?></td><td><?php echo (int) $q_row['builtin']; ?></td><td><?php echo (int) $q_row['own']; ?></td><td>$<?php echo esc_html( number_format_i18n( $q_row['micro'] / 1000000, 3 ) ); ?></td></tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'Top users this month (Quest AI)', 'quest-core' ); ?></h2>
	<table class="widefat striped" style="max-width:640px">
		<thead><tr><th><?php esc_html_e( 'Member', 'quest-core' ); ?></th><th><?php esc_html_e( 'Messages', 'quest-core' ); ?></th></tr></thead>
		<tbody>
		<?php if ( ! $top ) : ?>
			<tr><td colspan="2"><?php esc_html_e( 'Nobody yet.', 'quest-core' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $top as $q_u ) : ?>
			<tr><td><a href="<?php echo esc_url( Quest_Profiles::profile_url( $q_u->ID ) ); ?>"><?php echo esc_html( $q_u->display_name ); ?></a></td><td><?php echo (int) Quest_Copilot::used( $q_u->ID ); ?></td></tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</div>
