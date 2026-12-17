<?php
/**
 * Private Finances window on the member's own profile (#finances).
 * Only included when the viewer is the profile owner.
 */

defined( 'ABSPATH' ) || exit;

$uid     = get_current_user_id();
if ( ! $uid ) {
	return;
}
$role    = Quest_Accounts::role_of( $uid );
$f       = Quest_Finances::filters();
$t       = Quest_Finances::totals( $uid, $f['period'] );
$total_n = Quest_Finances::count( $uid, $f );
$pages   = max( 1, (int) ceil( $total_n / Quest_Finances::PER_PAGE ) );
$f['page'] = min( $f['page'], $pages );
$rows    = Quest_Finances::rows( $uid, $f, Quest_Finances::PER_PAGE, ( $f['page'] - 1 ) * Quest_Finances::PER_PAGE );
$types   = Quest_Finances::types();

// Summary cards: what matters depends on the account type.
$cards = array();
if ( 'creator' === $role ) {
	$cards[] = array( 'all' === $f['period'] ? __( 'Earned on Quest', 'quest-core' ) : sprintf( /* translators: %s: period, e.g. This week */ __( 'Earned · %s', 'quest-core' ), Quest_Finances::periods()[ $f['period'] ] ), Quest_Finances::money( $t['net_earned'] ), __( 'After Quest fees', 'quest-core' ), 'gold' );
	$cards[] = array( __( 'Paid to your bank', 'quest-core' ), Quest_Finances::money( $t['payouts'] ), '', '' );
	$cards[] = array( __( 'Waiting for payout', 'quest-core' ), Quest_Finances::money( $t['waiting'] ), __( 'Paid after the admin approves', 'quest-core' ), '' );
	$cards[] = array( __( 'Quest fees', 'quest-core' ), Quest_Finances::money( $t['fees'] ), '', '' );
} elseif ( 'company' === $role ) {
	$cards[] = array( __( 'Paid for quests', 'quest-core' ), Quest_Finances::money( $t['quests'] ), '', 'gold' );
}
$cards[] = array( __( 'Spent on boosts', 'quest-core' ), Quest_Finances::money( $t['boosts_money'] ), $t['boosts_coins'] ? sprintf( /* translators: %s: coins */ __( 'plus %s', 'quest-core' ), Quest_Finances::coins( $t['boosts_coins'] ) ) : '', '' );
$cards[] = array( __( 'Spent on coins', 'quest-core' ), Quest_Finances::money( $t['coins_money'] ), '', '' );
$cards[] = array( __( 'Other paid features', 'quest-core' ), Quest_Finances::money( $t['features'] ), '', '' );
$cards[] = array( __( 'Coin balance', 'quest-core' ), Quest_Finances::coins( $t['coins_balance'] ), '', '' );
if ( $t['pending_n'] ) {
	/* translators: %d: number of pending transactions */
	$cards[] = array( __( 'Pending', 'quest-core' ), Quest_Finances::money( $t['pending'] ), sprintf( _n( '%d transaction', '%d transactions', $t['pending_n'], 'quest-core' ), $t['pending_n'] ), 'muted' );
}

?>
<div class="q-fin">
	<header class="q-fin__head">
		<p class="q-muted"><span aria-hidden="true">🔒</span> <?php esc_html_e( 'Only you can see this tab. Every payment, payout, boost and coin on your account is listed here.', 'quest-core' ); ?></p>
		<a class="q-btn q-btn--ghost" href="<?php echo esc_url( Quest_Finances::export_url( $f ) ); ?>"><?php esc_html_e( 'Download as spreadsheet (CSV)', 'quest-core' ); ?></a>
	</header>

	<nav class="q-tabs q-fin__periods" aria-label="<?php esc_attr_e( 'Period', 'quest-core' ); ?>">
		<?php foreach ( Quest_Finances::periods() as $key => $label ) : ?>
			<a class="q-tabs__link<?php echo $f['period'] === $key ? ' is-active' : ''; ?>" href="<?php echo esc_url( Quest_Finances::url( array( 'period' => $key, 'type' => $f['type'], 'status' => $f['status'] ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</nav>

	<div class="q-fin__cards">
		<?php foreach ( $cards as $card ) : ?>
			<div class="q-stat<?php echo $card[3] ? ' q-stat--' . esc_attr( $card[3] ) : ''; ?>">
				<span class="q-stat__label"><?php echo esc_html( $card[0] ); ?></span>
				<strong class="q-stat__value"><?php echo esc_html( $card[1] ); ?></strong>
				<?php if ( $card[2] ) : ?><span class="q-stat__note"><?php echo esc_html( $card[2] ); ?></span><?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>

	<section class="q-panel q-fin__list">
		<header class="q-fin__listhead">
			<h3 class="q-panel__title"><?php esc_html_e( 'Transactions', 'quest-core' ); ?></h3>
			<form class="q-fin__filters" method="get" action="<?php echo esc_url( Quest_Finances::url() ); ?>">
				<input type="hidden" name="fin_period" value="<?php echo esc_attr( $f['period'] ); ?>">
				<select name="fin_type" aria-label="<?php esc_attr_e( 'Type', 'quest-core' ); ?>" onchange="this.form.submit()">
					<option value=""><?php esc_html_e( 'All types', 'quest-core' ); ?></option>
					<?php foreach ( $types as $key => $type ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $f['type'], $key ); ?>><?php echo esc_html( $type['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="fin_status" aria-label="<?php esc_attr_e( 'Status', 'quest-core' ); ?>" onchange="this.form.submit()">
					<option value=""><?php esc_html_e( 'All statuses', 'quest-core' ); ?></option>
					<?php foreach ( Quest_Finances::statuses() as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $f['status'], $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<noscript><button class="q-btn q-btn--small" type="submit"><?php esc_html_e( 'Filter', 'quest-core' ); ?></button></noscript>
			</form>
		</header>
		<div>
			<?php if ( $rows ) : ?>
				<div class="q-fin__tablewrap">
					<table class="q-fin__table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Date', 'quest-core' ); ?></th>
								<th><?php esc_html_e( 'Details', 'quest-core' ); ?></th>
								<th><?php esc_html_e( 'Status', 'quest-core' ); ?></th>
								<th class="q-num"><?php esc_html_e( 'Amount', 'quest-core' ); ?></th>
								<th class="q-num"><?php esc_html_e( 'Coins', 'quest-core' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $r ) : ?>
								<tr class="is-<?php echo esc_attr( $r->status ); ?>">
									<td class="q-nowrap"><?php echo esc_html( Quest_Finances::date( $r->created_at ) ); ?></td>
									<td>
										<span class="q-fin__type q-fin__type--<?php echo esc_attr( $types[ $r->type ]['group'] ?? 'other' ); ?>"><?php echo esc_html( $types[ $r->type ]['label'] ?? $r->type ); ?></span>
										<span class="q-fin__desc"><?php echo esc_html( $r->description ); ?></span>
										<span class="q-muted q-small">
											<?php echo esc_html( implode( ' · ', array_filter( array(
												'#' . $r->id,
												$r->method ? ucwords( str_replace( '_', ' ', $r->method ) ) : '',
												$r->reference ? __( 'Ref.', 'quest-core' ) . ' ' . $r->reference : '',
												$r->is_sample ? __( 'Sample', 'quest-core' ) : '',
											) ) ) ); ?>
										</span>
									</td>
									<td><span class="q-pill q-pill--<?php echo esc_attr( $r->status ); ?>"><?php echo esc_html( Quest_Finances::statuses()[ $r->status ] ?? $r->status ); ?></span></td>
									<td class="q-num <?php echo (int) $r->amount > 0 ? 'is-in' : ( (int) $r->amount < 0 ? 'is-out' : '' ); ?>"><?php echo (int) $r->amount ? esc_html( Quest_Finances::money( (int) $r->amount, true ) ) : '—'; ?></td>
									<td class="q-num"><?php echo (int) $r->coins ? esc_html( Quest_Finances::coins( (int) $r->coins, true ) ) : '—'; ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php if ( $pages > 1 ) : ?>
					<nav class="q-fin__pager">
						<?php
						foreach ( array_unique( array_merge( array( 1 ), range( max( 1, $f['page'] - 3 ), min( $pages, $f['page'] + 3 ) ), array( $pages ) ) ) as $p ) : // first, last and 3 either side
							?>
							<a class="q-tabs__link<?php echo $p === $f['page'] ? ' is-active' : ''; ?>" href="<?php echo esc_url( Quest_Finances::url( array( 'period' => $f['period'], 'type' => $f['type'], 'status' => $f['status'], 'pg' => $p ) ) ); ?>"><?php echo esc_html( (string) $p ); ?></a>
						<?php endforeach; ?>
					</nav>
				<?php endif; ?>
			<?php else : ?>
				<p class="q-muted"><?php
				if ( $t['count'] || $f['type'] || $f['status'] ) {
					esc_html_e( 'No transactions match these filters.', 'quest-core' );
				} elseif ( 'all' !== $f['period'] ) {
					esc_html_e( 'No transactions in this period. Try "All time".', 'quest-core' );
				} else {
					esc_html_e( 'No transactions yet. Quest payments, payouts, coins and boosts will all show up here.', 'quest-core' );
				}
				?></p>
			<?php endif; ?>
		</div>
	</section>
</div>
