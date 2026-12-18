<?php
/**
 * wp-admin → Quest Companies: check company registration requests.
 * Vars: $view, $users, $done.
 */
defined( 'ABSPATH' ) || exit;

$base     = admin_url( 'admin.php?page=quest-companies' );
$messages = array(
	'approve'  => __( 'Approved. The company now shows a verified tick and can post paid Co-op quests.', 'quest-core' ),
	'reject'   => __( 'Not approved. The company sees your reason in Edit profile.', 'quest-core' ),
	'unverify' => __( 'Verification removed. The tick is gone and the company can’t post paid Co-op quests.', 'quest-core' ),
);
$tabs     = array(
	'pending'  => __( 'Waiting', 'quest-core' ),
	'verified' => __( 'Verified', 'quest-core' ),
	'rejected' => __( 'Not approved', 'quest-core' ),
);
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Quest Companies', 'quest-core' ); ?></h1>
	<p class="description"><?php esc_html_e( 'Companies send their registration number (matricule fiscal or RNE) and a photo or PDF of their registration document. Open the document, check the name and number match, then approve. Only verified companies can post paid Co-op quests. Documents are private: only admins can open them.', 'quest-core' ); ?></p>

	<?php if ( isset( $messages[ $done ] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $messages[ $done ] ); ?></p></div>
	<?php endif; ?>

	<h2 class="nav-tab-wrapper">
		<?php foreach ( $tabs as $key => $label ) : ?>
			<a class="nav-tab<?php echo $view === $key ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'view', $key, $base ) ); ?>"><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</h2>

	<?php if ( ! $users ) : ?>
		<p><?php echo 'pending' === $view ? esc_html__( 'Nothing to check right now.', 'quest-core' ) : esc_html__( 'No one here yet.', 'quest-core' ); ?></p>
	<?php endif; ?>

	<?php foreach ( $users as $u ) :
		$d        = Quest_Companies::details( $u->ID );
		$doc      = Quest_Companies::doc( $u->ID );
		$verified = Quest_Companies::verified_copy( $u->ID );
		$reg      = (string) get_user_meta( $u->ID, 'quest_company_reg', true );
		$sent     = (int) get_user_meta( $u->ID, 'quest_company_sent', true );
		$note     = (string) get_user_meta( $u->ID, 'quest_company_note', true );
		?>
		<div class="card" style="max-width:none;margin-top:16px;padding:12px 16px;">
			<h3 style="margin:.2em 0;">
				<a href="<?php echo esc_url( Quest_Profiles::profile_url( $u->ID ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $u->display_name ); ?></a>
				<?php if ( $sent ) : ?>
					<span style="font-weight:400;color:#646970;"><?php /* translators: %s: time ago */ echo esc_html( sprintf( __( 'sent %s ago', 'quest-core' ), human_time_diff( $sent ) ) ); ?></span>
				<?php endif; ?>
			</h3>
			<table class="widefat striped" style="margin:8px 0;max-width:720px;">
				<tbody>
					<tr><th style="width:200px;"><?php esc_html_e( 'Registration number', 'quest-core' ); ?></th><td><code><?php echo esc_html( $reg ?: '—' ); ?></code></td></tr>
					<tr><th><?php esc_html_e( 'Account email', 'quest-core' ); ?></th><td><?php echo esc_html( $u->user_email ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Website', 'quest-core' ); ?></th><td><?php echo $d['website'] ? '<a href="' . esc_url( $d['website'] ) . '" target="_blank" rel="noopener nofollow">' . esc_html( $d['website'] ) . '</a>' : '—'; ?></td></tr>
					<tr><th><?php esc_html_e( 'Industry · size · city', 'quest-core' ); ?></th><td><?php echo esc_html( implode( ' · ', array_filter( array( $d['industry'], $d['size_label'], $d['city'] ) ) ) ?: '—' ); ?></td></tr>
					<?php if ( $verified ) : ?>
						<tr><th><?php esc_html_e( 'Approved before', 'quest-core' ); ?></th><td><?php echo esc_html( $verified['name'] . ' · ' . $verified['reg'] . ' · ' . wp_date( get_option( 'date_format' ), $verified['at'] ) ); ?></td></tr>
					<?php endif; ?>
					<tr><th><?php esc_html_e( 'Document', 'quest-core' ); ?></th><td>
						<?php if ( $doc ) : ?>
							<a class="button" href="<?php echo esc_url( Quest_Companies::doc_url( $u->ID ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open document', 'quest-core' ); ?></a>
							<span style="color:#646970;"><?php echo esc_html( $doc['name'] ); ?></span>
						<?php else : ?>
							<em><?php esc_html_e( 'No document.', 'quest-core' ); ?></em>
						<?php endif; ?>
					</td></tr>
				</tbody>
			</table>

			<?php if ( 'rejected' === $view && $note ) : ?>
				<p><strong><?php esc_html_e( 'Reason given:', 'quest-core' ); ?></strong> <?php echo esc_html( $note ); ?></p>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-start;">
				<input type="hidden" name="action" value="quest_company_review">
				<input type="hidden" name="user_id" value="<?php echo (int) $u->ID; ?>">
				<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
				<?php wp_nonce_field( 'quest_company_review_' . $u->ID ); ?>
				<?php if ( 'verified' !== $view || Quest_Companies::name_changed( $u->ID ) ) : ?>
					<button class="button button-primary" name="decision" value="approve"><?php esc_html_e( 'Approve', 'quest-core' ); ?></button>
				<?php endif; ?>
				<textarea name="note" rows="1" cols="50" placeholder="<?php esc_attr_e( 'Reason the company will see, e.g. The name on the document doesn’t match', 'quest-core' ); ?>"></textarea>
				<?php if ( 'pending' === $view ) : ?>
					<button class="button" name="decision" value="reject"><?php esc_html_e( 'Don’t approve', 'quest-core' ); ?></button>
				<?php endif; ?>
				<?php if ( $verified ) : ?>
					<button class="button button-link-delete" name="decision" value="unverify"><?php esc_html_e( 'Remove verification', 'quest-core' ); ?></button>
				<?php endif; ?>
			</form>
		</div>
	<?php endforeach; ?>
</div>
