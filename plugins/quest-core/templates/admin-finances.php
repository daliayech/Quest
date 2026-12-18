<?php
/**
 * wp-admin → Quest Finances. Vars: $f, $totals, $rows, $pages.
 */
defined( 'ABSPATH' ) || exit;

$types    = Quest_Finances::types();
$statuses = Quest_Finances::statuses();
$members  = get_users( array( 'role__in' => array( Quest_Roles::CREATOR, Quest_Roles::COMPANY, Quest_Roles::EXPLORER ), 'number' => 200, 'orderby' => 'display_name' ) );
$base     = admin_url( 'admin.php?page=quest-finances' );
$cards    = array(
	__( 'Quest revenue', 'quest-core' )          => array( $totals['revenue'], __( 'Fees + boosts + coins + paid features, minus refunds', 'quest-core' ) ),
	__( 'Quest fees', 'quest-core' )             => array( $totals['fees'], '' ),
	__( 'Boost sales', 'quest-core' )            => array( $totals['boosts'], '' ),
	__( 'Coin sales', 'quest-core' )             => array( $totals['coins'], '' ),
	__( 'Paid features', 'quest-core' )          => array( $totals['features'], '' ),
	__( 'Paid in by companies', 'quest-core' )   => array( $totals['paid_in'], __( 'Quest payments received', 'quest-core' ) ),
	__( 'Paid out to creators', 'quest-core' )   => array( $totals['paid_out'], __( 'Bank transfers made', 'quest-core' ) ),
	__( 'Still to pay creators', 'quest-core' )  => array( $totals['to_pay'], __( 'Earned, after fees, not yet transferred', 'quest-core' ) ),
	__( 'Pending', 'quest-core' )                => array( $totals['pending'], '' ),
);
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Quest Finances', 'quest-core' ); ?></h1>
	<?php if ( isset( $_GET['sample'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Sample transactions updated.', 'quest-core' ); ?></p></div>
	<?php endif; ?>

	<p>
		<?php foreach ( Quest_Finances::periods() as $key => $label ) : ?>
			<a class="button<?php echo $f['period'] === $key ? ' button-primary' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'fin_period', $key, $base ) ); ?>"><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</p>

	<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:12px;margin-block:16px;">
		<?php foreach ( $cards as $label => $card ) : ?>
			<div class="card" style="margin:0;padding:12px 16px;">
				<p style="margin:0;color:#646970;"><?php echo esc_html( $label ); ?></p>
				<p style="margin:4px 0;font-size:20px;font-weight:600;"><?php echo esc_html( Quest_Finances::money( (int) $card[0] ) ); ?></p>
				<?php if ( $card[1] ) : ?><p class="description" style="margin:0;"><?php echo esc_html( $card[1] ); ?></p><?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>

	<h2><?php esc_html_e( 'Latest transactions (all members)', 'quest-core' ); ?></h2>
	<table class="widefat striped">
		<thead><tr>
			<th><?php esc_html_e( 'Date', 'quest-core' ); ?></th>
			<th><?php esc_html_e( 'Member', 'quest-core' ); ?></th>
			<th><?php esc_html_e( 'Type', 'quest-core' ); ?></th>
			<th><?php esc_html_e( 'Details', 'quest-core' ); ?></th>
			<th><?php esc_html_e( 'Status', 'quest-core' ); ?></th>
			<th style="text-align:end"><?php esc_html_e( 'Amount', 'quest-core' ); ?></th>
			<th style="text-align:end"><?php esc_html_e( 'Coins', 'quest-core' ); ?></th>
		</tr></thead>
		<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="7"><?php esc_html_e( 'No transactions yet.', 'quest-core' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $rows as $r ) :
				$who = get_userdata( (int) $r->user_id );
				?>
				<tr>
					<td><?php echo esc_html( Quest_Finances::date( $r->created_at ) ); ?></td>
					<td><?php echo $who ? esc_html( $who->display_name ) : '—'; ?></td>
					<td><?php echo esc_html( $types[ $r->type ]['label'] ?? $r->type ); ?></td>
					<td><?php echo esc_html( $r->description ); ?><?php echo $r->reference ? '<br><small>' . esc_html( $r->reference ) . '</small>' : ''; ?><?php echo $r->is_sample ? ' <small>(' . esc_html__( 'sample', 'quest-core' ) . ')</small>' : ''; ?></td>
					<td><?php echo esc_html( $statuses[ $r->status ] ?? $r->status ); ?></td>
					<td style="text-align:end"><?php echo (int) $r->amount ? esc_html( Quest_Finances::money( (int) $r->amount, true ) ) : '—'; ?></td>
					<td style="text-align:end"><?php echo (int) $r->coins ? esc_html( Quest_Finances::coins( (int) $r->coins, true ) ) : '—'; ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( $pages > 1 ) : ?>
		<p class="tablenav-pages" style="margin-top:8px;">
			<?php for ( $p = 1; $p <= $pages; $p++ ) : ?>
				<a class="button<?php echo $p === $f['page'] ? ' button-primary' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'fin_period' => $f['period'], 'fin_type' => $f['type'], 'fin_status' => $f['status'], 'fin_pg' => $p ), $base ) ); ?>"><?php echo esc_html( (string) $p ); ?></a>
			<?php endfor; ?>
		</p>
	<?php endif; ?>

	<h2 style="margin-top:32px;"><?php esc_html_e( 'Try it with sample data', 'quest-core' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Real payments arrive with Konnect (step 6) and coins and boosts (step 8). Until then you can add example transactions to a member account to see how the pages look, and remove them all later.', 'quest-core' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:8px;align-items:center;margin-top:8px;">
		<input type="hidden" name="action" value="quest_finances_sample">
		<?php wp_nonce_field( 'quest_finances_sample' ); ?>
		<select name="user_id">
			<?php foreach ( $members as $m ) : ?>
				<option value="<?php echo esc_attr( (string) $m->ID ); ?>"><?php echo esc_html( $m->display_name . ' (' . ucfirst( Quest_Accounts::role_of( $m->ID ) ) . ')' ); ?></option>
			<?php endforeach; ?>
		</select>
		<button class="button button-primary" type="submit"><?php esc_html_e( 'Add sample transactions', 'quest-core' ); ?></button>
		<button class="button" type="submit" name="remove" value="1"><?php esc_html_e( 'Remove all sample transactions', 'quest-core' ); ?></button>
	</form>
</div>
