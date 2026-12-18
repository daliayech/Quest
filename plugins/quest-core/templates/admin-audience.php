<?php
/**
 * wp-admin → Quest Audience: check members' audience numbers against their screenshots.
 * Vars: $view, $users, $done.
 */
defined( 'ABSPATH' ) || exit;

$base      = admin_url( 'admin.php?page=quest-audience' );
$platforms = Quest_Audience::platforms();
$messages  = array(
	'approve'  => __( 'Approved. The numbers now show on the member’s profile (and count for creators’ badges).', 'quest-core' ),
	'reject'   => __( 'Not approved. The member sees your reason in Edit profile.', 'quest-core' ),
	'unverify' => __( 'Verification removed. The audience no longer shows on the profile.', 'quest-core' ),
);
$tabs      = array(
	'pending'  => __( 'Waiting', 'quest-core' ),
	'verified' => __( 'Verified', 'quest-core' ),
	'rejected' => __( 'Not approved', 'quest-core' ),
);
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Quest Audience', 'quest-core' ); ?></h1>
	<p class="description"><?php esc_html_e( 'Members (creators, companies and explorers) send their audience numbers with screenshots from each app’s analytics. Open each screenshot, check the numbers match, then approve. Only approved numbers show on profiles and count toward creators’ Verified UGC audience badges.', 'quest-core' ); ?></p>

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
		$d        = Quest_Audience::data( $u->ID );
		$verified = Quest_Audience::verified( $u->ID );
		$proofs   = Quest_Audience::proofs( $u->ID );
		$sent     = (int) get_user_meta( $u->ID, 'quest_audience_sent', true );
		$note     = (string) get_user_meta( $u->ID, 'quest_audience_note', true );
		$old      = $verified ? Quest_Audience::total( $verified['data'] ) : null;
		?>
		<div class="card" style="max-width:none;margin-top:16px;padding:12px 16px;">
			<h3 style="margin:.2em 0;">
				<a href="<?php echo esc_url( Quest_Profiles::profile_url( $u->ID ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $u->display_name ); ?></a>
				<span style="font-weight:400;color:#646970;">
					<?php /* translators: %s: total audience */ echo esc_html( sprintf( __( 'Total %s', 'quest-core' ), number_format_i18n( Quest_Audience::total( $d ) ) ) ); ?>
					<?php if ( null !== $old && $old !== Quest_Audience::total( $d ) ) : ?>
						<?php /* translators: %s: previously approved total */ echo esc_html( sprintf( __( '(approved before: %s)', 'quest-core' ), number_format_i18n( $old ) ) ); ?>
					<?php endif; ?>
					<?php if ( $sent ) : ?>
						<?php /* translators: %s: time ago */ echo esc_html( ' · ' . sprintf( __( 'sent %s ago', 'quest-core' ), human_time_diff( $sent ) ) ); ?>
					<?php endif; ?>
				</span>
			</h3>

			<table class="widefat striped" style="margin:8px 0;">
				<thead><tr>
					<th><?php esc_html_e( 'Platform', 'quest-core' ); ?></th>
					<th><?php esc_html_e( 'Username', 'quest-core' ); ?></th>
					<th><?php esc_html_e( 'Followers', 'quest-core' ); ?></th>
					<th><?php esc_html_e( 'Avg views', 'quest-core' ); ?></th>
					<th><?php esc_html_e( 'Avg watch time', 'quest-core' ); ?></th>
				</tr></thead>
				<tbody>
					<?php foreach ( $d['platforms'] as $slug => $p ) : ?>
						<tr>
							<td><?php echo esc_html( $platforms[ $slug ] ?? $slug ); ?></td>
							<td><?php echo $p['handle'] ? esc_html( '@' . $p['handle'] ) : '—'; ?></td>
							<td><?php echo esc_html( number_format_i18n( $p['followers'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $p['views'] ) ); ?></td>
							<td><?php echo $p['watch'] ? esc_html( Quest_Audience::watch( $p['watch'] ) ) : '—'; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<p style="margin:4px 0;">
				<?php
				$parts = array();
				if ( $d['countries'] ) {
					$parts[] = __( 'Countries:', 'quest-core' ) . ' ' . implode( ', ', array_map( fn( $c ) => $c['name'] . ' ' . $c['pct'] . '%', $d['countries'] ) );
				}
				if ( $d['ages'] ) {
					$parts[] = __( 'Ages:', 'quest-core' ) . ' ' . implode( ', ', array_map( fn( $k, $v ) => "$k $v%", array_keys( $d['ages'] ), $d['ages'] ) );
				}
				if ( $d['gender'] ) {
					$parts[] = __( 'Gender:', 'quest-core' ) . ' ' . implode( ', ', array_map( fn( $k, $v ) => Quest_Audience::genders()[ $k ] . " $v%", array_keys( $d['gender'] ), $d['gender'] ) );
				}
				echo esc_html( implode( ' | ', $parts ) );
				?>
			</p>

			<div style="display:flex;flex-wrap:wrap;gap:8px;margin:8px 0;">
				<?php foreach ( $proofs as $id ) : ?>
					<a href="<?php echo esc_url( (string) wp_get_attachment_url( $id ) ); ?>" target="_blank" rel="noopener"><?php echo wp_get_attachment_image( $id, 'thumbnail', false, array( 'style' => 'display:block;border:1px solid #c3c4c7;' ) ); ?></a>
				<?php endforeach; ?>
				<?php if ( ! $proofs ) : ?><em><?php esc_html_e( 'No screenshots.', 'quest-core' ); ?></em><?php endif; ?>
			</div>

			<?php if ( 'rejected' === $view && $note ) : ?>
				<p><strong><?php esc_html_e( 'Reason given:', 'quest-core' ); ?></strong> <?php echo esc_html( $note ); ?></p>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-start;">
				<input type="hidden" name="action" value="quest_audience_review">
				<input type="hidden" name="user_id" value="<?php echo (int) $u->ID; ?>">
				<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
				<?php wp_nonce_field( 'quest_audience_review_' . $u->ID ); ?>
				<?php if ( 'verified' !== $view ) : ?>
					<button class="button button-primary" name="decision" value="approve"><?php esc_html_e( 'Approve', 'quest-core' ); ?></button>
				<?php endif; ?>
				<textarea name="note" rows="1" cols="50" placeholder="<?php esc_attr_e( 'Reason the creator will see, e.g. Followers in the screenshot don’t match', 'quest-core' ); ?>"></textarea>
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
