<?php
/**
 * wp-admin → Quest Emails. Vars: $s { on, name, from, confirm }, $stats { days, error }, $week, $waiting.
 */
defined( 'ABSPATH' ) || exit;

$q_done = isset( $_GET['done'] ) ? sanitize_key( $_GET['done'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$q_me   = wp_get_current_user()->user_email;
$q_note = array(
	'saved'  => array( 'success', __( 'Settings saved.', 'quest-core' ) ),
	'bad'    => array( 'error', __( 'Not saved: the sender address is not a valid email address.', 'quest-core' ) ),
	/* translators: %s: email address */
	'sent'   => array( 'success', sprintf( __( 'Test email handed to the mail server, for %s.', 'quest-core' ), $q_me ) ),
	'failed' => array( 'error', __( 'The test email could not be sent. The reason is below.', 'quest-core' ) ),
)[ $q_done ] ?? null;
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Quest Emails', 'quest-core' ); ?></h1>
	<?php if ( $q_note ) : ?>
		<div class="notice notice-<?php echo esc_attr( $q_note[0] ); ?> is-dismissible"><p><?php echo esc_html( $q_note[1] ); ?></p></div>
	<?php endif; ?>

	<p style="font-size:14px;max-width:760px;"><?php esc_html_e( 'Members get an email about alerts and private messages they haven’t read on Quest within 10 minutes. Everything waiting goes in one email, at most one per hour, in the member’s language.', 'quest-core' ); ?></p>
	<p style="font-size:14px;"><b><?php
		/* translators: 1: emails sent, 2: members */
		echo esc_html( sprintf( __( 'Sent in the last 7 days: %1$s. Members with an email waiting: %2$s.', 'quest-core' ), number_format_i18n( $week ), number_format_i18n( $waiting ) ) );
	?></b></p>
	<?php if ( ! empty( $stats['error']['text'] ) ) : ?>
		<p style="color:#b32d2e;"><?php
			/* translators: 1: how long ago, 2: error */
			echo esc_html( sprintf( __( 'Last email that failed, %1$s ago: %2$s', 'quest-core' ), human_time_diff( (int) $stats['error']['at'] ), $stats['error']['text'] ) );
		?></p>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="quest_mail_settings">
		<?php wp_nonce_field( 'quest_mail_settings' ); ?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Notification emails', 'quest-core' ); ?></th>
				<td><label><input type="checkbox" name="on" value="1" <?php checked( $s['on'] ); ?>> <?php esc_html_e( 'Send them', 'quest-core' ); ?></label>
					<p class="description"><?php esc_html_e( 'When off, alerts only show under the bell, and emails that were waiting are dropped. Password resets are still sent.', 'quest-core' ); ?></p></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'New members', 'quest-core' ); ?></th>
				<td><label><input type="checkbox" name="confirm" value="1" <?php checked( $s['confirm'] ); ?>> <?php esc_html_e( 'Ask them to confirm their email address', 'quest-core' ); ?></label>
					<p class="description"><?php esc_html_e( 'Until they do, they can set up their profile and look around, but not post, message, review or join quests. Turn this off if the site can’t send emails.', 'quest-core' ); ?>
					<?php
					/* translators: %s: number of members */
					echo esc_html( sprintf( __( 'Not confirmed yet: %s.', 'quest-core' ), number_format_i18n( Quest_Confirm::count_pending() ) ) );
					?></p></td></tr>
			<tr><th scope="row"><label for="q-mail-name"><?php esc_html_e( 'Sender name', 'quest-core' ); ?></label></th>
				<td><input id="q-mail-name" type="text" name="name" class="regular-text" maxlength="60" value="<?php echo esc_attr( $s['name'] ); ?>"></td></tr>
			<tr><th scope="row"><label for="q-mail-from"><?php esc_html_e( 'Sender address', 'quest-core' ); ?></label></th>
				<td><input id="q-mail-from" type="email" name="from" class="regular-text" value="<?php echo esc_attr( $s['from'] ); ?>" placeholder="no-reply@…">
					<p class="description"><?php esc_html_e( 'Use an address on Quest’s own domain, or emails land in spam. Empty = no-reply at the site’s address.', 'quest-core' ); ?></p></td></tr>
		</table>
		<?php submit_button(); ?>
	</form>

	<h2><?php esc_html_e( 'Send a test', 'quest-core' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="quest_mail_test">
		<?php wp_nonce_field( 'quest_mail_test' ); ?>
		<p>
			<label for="q-mail-lang"><?php esc_html_e( 'Language', 'quest-core' ); ?></label>
			<select id="q-mail-lang" name="lang">
				<?php foreach ( Quest_I18n::LANGS as $q_lang => $q_l ) : ?><option value="<?php echo esc_attr( $q_lang ); ?>"><?php echo esc_html( $q_l['name'] ); ?></option><?php endforeach; ?>
			</select>
			<button class="button"><?php
				/* translators: %s: email address */
				echo esc_html( sprintf( __( 'Send to %s', 'quest-core' ), $q_me ) );
			?></button>
		</p>
	</form>
	<?php if ( 'local' === wp_get_environment_type() ) : ?>
		<p class="description"><?php esc_html_e( 'This is the copy on your computer: no email leaves it. In the Local app, open your site, then Tools, then Mailpit to read them.', 'quest-core' ); ?></p>
	<?php else : ?>
		<p class="description"><?php esc_html_e( 'Emails sent by the web server itself often land in spam. Before launch, connect a sending service with an SMTP plugin.', 'quest-core' ); ?></p>
	<?php endif; ?>
</div>
