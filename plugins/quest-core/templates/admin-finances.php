<?php
/**
 * wp-admin → Quest Finances. Vars: $f, $totals, $rows, $count, $pages.
 */
defined( 'ABSPATH' ) || exit;

$types    = Quest_Finances::types();
$statuses = Quest_Finances::statuses();
$members  = get_users( array( 'role__in' => array( Quest_Roles::CREATOR, Quest_Roles::COMPANY, Quest_Roles::EXPLORER ), 'number' => 200, 'orderby' => 'display_name' ) );
$base     = admin_url( 'admin.php?page=quest-finances' );
$now      = array_filter( array( 'fin_q' => $f['search'], 'fin_type' => $f['type'], 'fin_status' => $f['status'], 'fin_period' => 'all' === $f['period'] ? '' : $f['period'] ), 'strlen' );
$link     = fn( array $args ): string => add_query_arg( array_map( 'rawurlencode', $args + $now ), $base );
$methods  = array( 'work' => __( 'Work', 'quest-core' ), 'free' => __( 'Mission', 'quest-core' ), 'first' => __( 'First steps', 'quest-core' ), 'admin' => __( 'By an admin', 'quest-core' ), 'refund' => __( 'Refund', 'quest-core' ), 'coins' => __( 'Coins', 'quest-core' ), 'test' => __( 'Test payment', 'quest-core' ), 'konnect' => 'Konnect', 'bank_transfer' => __( 'Bank transfer', 'quest-core' ) );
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
			<a class="button<?php echo $f['period'] === $key ? ' button-primary' : ''; ?>" href="<?php echo esc_url( $link( array( 'fin_period' => $key ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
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

	<h2><?php esc_html_e( 'Every transaction', 'quest-core' ); ?></h2>
	<form method="get" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:10px;">
		<input type="hidden" name="page" value="quest-finances">
		<input type="hidden" name="fin_period" value="<?php echo esc_attr( $f['period'] ); ?>">
		<label class="screen-reader-text" for="qf-q"><?php esc_html_e( 'Member, details or reference', 'quest-core' ); ?></label>
		<input type="search" id="qf-q" name="fin_q" value="<?php echo esc_attr( $f['search'] ); ?>" placeholder="<?php esc_attr_e( 'Member, details or reference', 'quest-core' ); ?>" style="min-width:240px;">
		<label class="screen-reader-text" for="qf-type"><?php esc_html_e( 'Type', 'quest-core' ); ?></label>
		<select name="fin_type" id="qf-type">
			<option value=""><?php esc_html_e( 'All types', 'quest-core' ); ?></option>
			<?php foreach ( $types as $key => $t ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( $f['type'], $key ); ?>><?php echo esc_html( $t['label'] ); ?></option><?php endforeach; ?>
		</select>
		<label class="screen-reader-text" for="qf-status"><?php esc_html_e( 'Status', 'quest-core' ); ?></label>
		<select name="fin_status" id="qf-status">
			<option value=""><?php esc_html_e( 'Any status', 'quest-core' ); ?></option>
			<?php foreach ( $statuses as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( $f['status'], $key ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
		</select>
		<button class="button button-primary"><?php esc_html_e( 'Show', 'quest-core' ); ?></button>
		<?php if ( $now ) : ?><a href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Clear', 'quest-core' ); ?></a><?php endif; ?>
		<span style="margin-inline-start:auto;"><?php /* translators: %s: number */ echo esc_html( sprintf( _n( '%s transaction', '%s transactions', $count, 'quest-core' ), number_format_i18n( $count ) ) ); ?></span>
		<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array_map( 'rawurlencode', array( 'action' => 'quest_finances_csv' ) + $now ), admin_url( 'admin-post.php' ) ), 'quest_finances_csv_all' ) ); ?>"><?php esc_html_e( 'Download as a spreadsheet (CSV)', 'quest-core' ); ?></a>
	</form>
	<table class="widefat striped">
		<thead><tr>
			<th><?php esc_html_e( 'Date', 'quest-core' ); ?></th>
			<th><?php esc_html_e( 'Member', 'quest-core' ); ?></th>
			<th><?php esc_html_e( 'With', 'quest-core' ); ?></th>
			<th><?php esc_html_e( 'Type', 'quest-core' ); ?></th>
			<th><?php esc_html_e( 'Details', 'quest-core' ); ?></th>
			<th><?php esc_html_e( 'Status', 'quest-core' ); ?></th>
			<th style="text-align:end"><?php esc_html_e( 'Amount', 'quest-core' ); ?></th>
			<th style="text-align:end"><?php esc_html_e( 'Coins', 'quest-core' ); ?></th>
		</tr></thead>
		<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="8"><?php $now ? esc_html_e( 'No transaction matches.', 'quest-core' ) : esc_html_e( 'No transactions yet.', 'quest-core' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $rows as $r ) : ?>
				<tr>
					<td><?php echo esc_html( Quest_Finances::date( $r->created_at ) ); ?></td>
					<td><?php echo Quest_Records::person( (int) $r->user_id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></td>
					<td><?php echo $r->counterparty_id ? Quest_Records::person( (int) $r->counterparty_id ) : '—'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></td>
					<td><?php echo esc_html( $types[ $r->type ]['label'] ?? $r->type ); ?></td>
					<td><?php echo esc_html( $r->description ); ?><?php echo $r->reference ? '<br><small>' . esc_html( $r->reference ) . '</small>' : ''; ?><?php echo $r->method ? ' <small>· ' . esc_html( $methods[ $r->method ] ?? $r->method ) . '</small>' : ''; ?><?php echo $r->is_sample ? ' <small>(' . esc_html__( 'sample', 'quest-core' ) . ')</small>' : ''; ?></td>
					<td><?php echo esc_html( $statuses[ $r->status ] ?? $r->status ); ?></td>
					<td style="text-align:end"><?php echo (int) $r->amount ? esc_html( Quest_Finances::money( (int) $r->amount, true ) ) : '—'; ?></td>
					<td style="text-align:end"><?php echo (int) $r->coins ? esc_html( Quest_Finances::coins( (int) $r->coins, true ) ) : '—'; ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( $pages > 1 ) : ?>
		<div class="tablenav"><div class="tablenav-pages">
			<?php echo wp_kses_post( (string) paginate_links( array( 'base' => add_query_arg( 'fin_pg', '%#%', $link( array() ) ), 'format' => '', 'current' => $f['page'], 'total' => $pages ) ) ); ?>
		</div></div>
	<?php endif; ?>

	<h2 style="margin-top:32px;"><?php esc_html_e( 'Try it with sample data', 'quest-core' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Real payments arrive with Konnect (step 6) and coins and boosts (step 8). Until then you can add example transactions to a member account to see how the pages look, and remove them all later.', 'quest-core' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:8px;align-items:center;margin-top:8px;">
		<input type="hidden" name="action" value="quest_finances_sample">
		<?php wp_nonce_field( 'quest_finances_sample' ); ?>
		<select name="user_id">
			<?php foreach ( $members as $m ) : ?>
				<option value="<?php echo esc_attr( (string) $m->ID ); ?>"><?php echo esc_html( $m->display_name . ' (' . Quest_Members::types()[ Quest_Accounts::role_of( $m->ID ) ] ?? '' . ')' ); ?></option>
			<?php endforeach; ?>
		</select>
		<button class="button button-primary" type="submit"><?php esc_html_e( 'Add sample transactions', 'quest-core' ); ?></button>
		<button class="button" type="submit" name="remove" value="1"><?php esc_html_e( 'Remove all sample transactions', 'quest-core' ); ?></button>
	</form>
</div>
