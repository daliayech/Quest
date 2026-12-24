<?php
/**
 * wp-admin → Quest Audience → Connections: the app of each platform, and who is connected.
 * Vars: $settings, $done, $members.
 */
defined( 'ABSPATH' ) || exit;

$q_notes = array(
	'saved'     => array( 'success', __( 'Settings saved.', 'quest-core' ) ),
	'dropped'   => array( 'success', __( 'Disconnected. The numbers read from that account are deleted.', 'quest-core' ) ),
	'missing'   => array( 'warning', __( 'Saved, but a platform needs both its ID and its secret before it can be switched on.', 'quest-core' ) ),
	'bad_base'  => array( 'error', __( 'Saved, except the test address. It must look like http://localhost:10003', 'quest-core' ) ),
	'no_sodium' => array( 'error', __( "This server can't store keys safely (the PHP sodium extension is missing).", 'quest-core' ) ),
);
$q_note  = $q_notes[ $done ] ?? null;
$q_help  = array(
	'youtube'   => __( 'Google Cloud: make a project, switch on “YouTube Data API v3” and “YouTube Analytics API”, then create an OAuth client of type “Web application”. While the app is in testing, add each Google account that may connect as a test user. Test connections end after 7 days.', 'quest-core' ),
	'instagram' => __( 'Meta for Developers: make a Business app, add “Instagram”, and choose “API setup with Instagram login”. Until Meta has reviewed the app and verified the company, only accounts added to the app can connect. The address must start with https.', 'quest-core' ),
	'tiktok'    => __( 'TikTok for Developers: make an app with a Sandbox, add “Login Kit” and the permissions user.info.profile, user.info.stats and video.list. On a test address pick the Desktop platform, on the real site pick Web. Until TikTok has reviewed the app, only the sandbox’s accounts can connect.', 'quest-core' ),
	'twitch'    => __( 'Twitch: turn on two-factor login for your Twitch account, then register an application with the client type “Confidential”. No review is needed.', 'quest-core' ),
);
$q_local = '' === $settings['base'] && ! str_starts_with( home_url(), 'https://' );
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Connections', 'quest-core' ); ?></h1>
	<?php if ( $q_note ) : ?>
		<div class="notice notice-<?php echo esc_attr( $q_note[0] ); ?> is-dismissible"><p><?php echo esc_html( $q_note[1] ); ?></p></div>
	<?php endif; ?>
	<p style="font-size:14px;max-width:760px;"><?php esc_html_e( 'Members can connect these accounts, so their audience numbers fill in by themselves every day. Each platform first needs an app that belongs to Quest: make it on the platform’s site, then paste its ID and secret here. Facebook, Snapchat, X and LinkedIn stay typed by hand, with screenshots.', 'quest-core' ); ?></p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="quest_social_apps">
		<?php wp_nonce_field( 'quest_social_apps' ); ?>

		<?php foreach ( Quest_Social_Links::platforms() as $slug => $p ) :
			$app = Quest_Social_Links::app( $slug );
			$id  = 'q-app-' . $slug;
			?>
			<div class="card" style="max-width:820px;">
				<h2 style="margin-top:.4em;"><?php echo esc_html( $p['label'] ); ?> <span style="font-weight:400;font-size:13px;color:#646970;"><?php echo Quest_Social_Links::is_on( $slug ) ? esc_html__( 'On', 'quest-core' ) : esc_html__( 'Off', 'quest-core' ); ?></span></h2>
				<p><?php echo esc_html( $q_help[ $slug ] ); ?> <a href="<?php echo esc_url( $p['console'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the platform’s site', 'quest-core' ); ?></a></p>
				<table class="form-table" role="presentation" style="margin-top:0;">
					<tr><th scope="row"><?php esc_html_e( 'Redirect address', 'quest-core' ); ?></th>
						<td><code><?php echo esc_html( Quest_Social_Links::callback_url( $slug ) ); ?></code><p class="description"><?php esc_html_e( 'Copy it into the app exactly as it is.', 'quest-core' ); ?></p></td></tr>
					<tr><th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'App ID (client ID or client key)', 'quest-core' ); ?></label></th>
						<td><input id="<?php echo esc_attr( $id ); ?>" type="text" class="regular-text" name="app[<?php echo esc_attr( $slug ); ?>][id]" value="<?php echo esc_attr( $app['id'] ); ?>" autocomplete="off" spellcheck="false"></td></tr>
					<tr><th scope="row"><label for="<?php echo esc_attr( $id ); ?>-secret"><?php esc_html_e( 'App secret', 'quest-core' ); ?></label></th>
						<td><input id="<?php echo esc_attr( $id ); ?>-secret" type="password" class="regular-text" name="app[<?php echo esc_attr( $slug ); ?>][secret]" value="" autocomplete="new-password" placeholder="<?php echo '' !== $app['secret'] ? esc_attr__( 'Saved. Leave empty to keep it.', 'quest-core' ) : ''; ?>">
							<p class="description"><?php esc_html_e( 'Kept encrypted. Never share it in a chat or an email.', 'quest-core' ); ?></p></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Members', 'quest-core' ); ?></th>
						<td><label><input type="checkbox" name="app[<?php echo esc_attr( $slug ); ?>][on]" value="1" <?php checked( $app['on'] ); ?>> <?php esc_html_e( 'Show the Connect button', 'quest-core' ); ?></label>
						<?php if ( 'youtube' === $slug ) : ?>
							<br><label style="display:inline-block;margin-top:8px;"><input type="checkbox" name="youtube_full" value="1" <?php checked( Quest_Social_Links::youtube_full() ); ?>> <?php esc_html_e( 'YouTube has agreed in writing that Quest may show watch time, countries and ages on profiles, and add subscribers to the total', 'quest-core' ); ?></label>
							<p class="description"><?php esc_html_e( 'YouTube’s rules say that numbers which aren’t public may only be shown to the channel’s owner, and may not be added to other platforms’. Leave this off until YouTube agrees, or it can cut off Quest’s access.', 'quest-core' ); ?></p>
						<?php endif; ?></td></tr>
				</table>
			</div>
		<?php endforeach; ?>

		<div class="card" style="max-width:820px;">
			<h2 style="margin-top:.4em;"><?php esc_html_e( 'Testing on your own computer', 'quest-core' ); ?></h2>
			<?php if ( $q_local ) : ?>
				<p><strong><?php esc_html_e( 'The platforms don’t accept this site’s address yet, because it isn’t a public https address. Fill this in to test.', 'quest-core' ); ?></strong></p>
			<?php endif; ?>
			<p><label for="q-app-base"><?php esc_html_e( 'Test address', 'quest-core' ); ?></label> <input id="q-app-base" type="text" class="regular-text" name="base" value="<?php echo esc_attr( $settings['base'] ); ?>" placeholder="http://localhost:10003"></p>
			<p class="description"><?php esc_html_e( 'The localhost address of this site, with its port number. Google, TikTok and Twitch accept it, Instagram doesn’t. Leave it empty once the site is online.', 'quest-core' ); ?></p>
		</div>
		<?php submit_button(); ?>
	</form>

	<h2><?php esc_html_e( 'Connected members', 'quest-core' ); ?></h2>
	<?php if ( ! $members ) : ?>
		<p><?php esc_html_e( 'No one has connected an account yet.', 'quest-core' ); ?></p>
	<?php else : ?>
		<table class="widefat striped" style="max-width:960px;">
			<thead><tr>
				<th><?php esc_html_e( 'Member', 'quest-core' ); ?></th>
				<th><?php esc_html_e( 'Platform', 'quest-core' ); ?></th>
				<th><?php esc_html_e( 'Username', 'quest-core' ); ?></th>
				<th><?php esc_html_e( 'Followers', 'quest-core' ); ?></th>
				<th><?php esc_html_e( 'Last update', 'quest-core' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
				<?php foreach ( $members as $u ) : ?>
					<?php foreach ( Quest_Social_Links::links( $u->ID ) as $slug => $l ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( Quest_Profiles::profile_url( $u->ID ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $u->display_name ); ?></a></td>
							<td><?php echo esc_html( Quest_Social_Links::label( $slug ) ); ?></td>
							<td><?php echo esc_html( '@' . $l['handle'] ); ?></td>
							<td><?php echo 'ok' === $l['state'] ? esc_html( number_format_i18n( $l['data']['followers'] ) ) : '—'; ?></td>
							<td><?php
								echo esc_html( wp_date( get_option( 'date_format' ) . ' H:i', $l['synced'] ) );
								if ( 'ok' !== $l['state'] ) {
									echo '<br><strong>' . esc_html__( 'Access ended', 'quest-core' ) . '</strong>';
								} elseif ( $l['failed'] ) {
									echo '<br>' . esc_html__( 'The last update failed', 'quest-core' );
								}
							?></td>
							<td><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="quest_social_drop">
								<input type="hidden" name="user_id" value="<?php echo (int) $u->ID; ?>">
								<input type="hidden" name="platform" value="<?php echo esc_attr( $slug ); ?>">
								<?php wp_nonce_field( 'quest_social_drop_' . $u->ID ); ?>
								<button class="button button-link-delete"><?php esc_html_e( 'Disconnect', 'quest-core' ); ?></button>
							</form></td>
						</tr>
					<?php endforeach; ?>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
