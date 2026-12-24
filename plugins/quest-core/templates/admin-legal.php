<?php
/**
 * wp-admin → Quest Legal: the company details the legal pages show, and the switch from draft to final.
 */
defined( 'ABSPATH' ) || exit;

$q_done    = isset( $_GET['done'] ) ? sanitize_key( $_GET['done'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$q_details = Quest_Legal::details();
$q_missing = Quest_Legal::missing();
$q_note    = array(
	'saved'   => array( 'success', __( 'Settings saved.', 'quest-core' ) ),
	'bad'     => array( 'error', __( 'Saved, except an email address that isn’t valid.', 'quest-core' ) ),
	'missing' => array( 'warning', __( 'Saved, but the pages stay drafts until every detail is filled in.', 'quest-core' ) ),
)[ $q_done ] ?? null;
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Quest Legal', 'quest-core' ); ?></h1>
	<?php if ( $q_note ) : ?>
		<div class="notice notice-<?php echo esc_attr( $q_note[0] ); ?> is-dismissible"><p><?php echo esc_html( $q_note[1] ); ?></p></div>
	<?php endif; ?>
	<p style="font-size:14px;max-width:760px;"><?php esc_html_e( 'These details fill in the terms, the privacy policy and the refunds page, in every language. Until all of them are here and you mark the pages as final, each page says that it is a draft.', 'quest-core' ); ?></p>
	<p>
		<?php foreach ( Quest_Legal::pages() as $q_key => $q_label ) : ?>
			<a class="button" href="<?php echo esc_url( Quest_Legal::url( $q_key ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $q_label ); ?></a>
		<?php endforeach; ?>
	</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="quest_legal">
		<?php wp_nonce_field( 'quest_legal' ); ?>
		<table class="form-table" role="presentation">
			<?php foreach ( Quest_Legal::fields() as $q_key => $q_label ) : ?>
				<tr><th scope="row"><label for="q-legal-<?php echo esc_attr( $q_key ); ?>"><?php echo esc_html( $q_label ); ?></label></th>
					<td><input id="q-legal-<?php echo esc_attr( $q_key ); ?>" type="<?php echo str_contains( $q_key, 'email' ) ? 'email' : 'text'; ?>" name="<?php echo esc_attr( $q_key ); ?>" class="regular-text" maxlength="200" value="<?php echo esc_attr( $q_details[ $q_key ] ); ?>"></td></tr>
			<?php endforeach; ?>
			<tr><th scope="row"><?php esc_html_e( 'Final version', 'quest-core' ); ?></th>
				<td><label><input type="checkbox" name="final" value="1" <?php checked( Quest_Legal::is_final() ); ?>> <?php esc_html_e( 'A lawyer checked the texts, and they are final', 'quest-core' ); ?></label>
					<?php if ( $q_missing ) : ?>
						<p class="description"><?php
							/* translators: %s: list of details */
							echo esc_html( sprintf( __( 'Still missing: %s', 'quest-core' ), implode( ', ', $q_missing ) ) );
						?></p>
					<?php endif; ?></td></tr>
		</table>
		<?php submit_button(); ?>
	</form>
</div>
