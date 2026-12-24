<?php
/**
 * wp-admin → Quest Disputes → Order problems: decide on orders members reported a problem on.
 * Vars: $view, $ids, $total, $page, $notice.
 */
defined( 'ABSPATH' ) || exit;

$topics = Quest_Order_Problems::topics();
$when   = array( 'Quest_Records', 'when' );
$person = array( 'Quest_Records', 'person' );
$money  = fn( int $id ): string => Quest_Finances::money( (int) Quest_Orders::pkg( $id )['price'] );
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Quest Disputes', 'quest-core' ); ?></h1>
	<?php Quest_Disputes::admin_switch( 'orders' ); ?>
	<p class="description" style="max-width:860px;"><?php esc_html_e( 'A buyer or a creator reported a problem, so the order is on hold. Read what both sides wrote, then decide. They can still solve it themselves until you do. Both members see your reason.', 'quest-core' ); ?></p>

	<?php if ( is_array( $notice ) ) : ?>
		<div class="notice notice-<?php echo esc_attr( $notice[0] ); ?> is-dismissible"><p><?php echo esc_html( $notice[1] ); ?></p></div>
	<?php endif; ?>

	<h2 class="nav-tab-wrapper">
		<a class="nav-tab<?php echo 'open' === $view ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( Quest_Order_Problems::admin_url() ); ?>"><?php esc_html_e( 'Waiting', 'quest-core' ); ?></a>
		<a class="nav-tab<?php echo 'closed' === $view ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( Quest_Order_Problems::admin_url( array( 'view' => 'closed' ) ) ); ?>"><?php esc_html_e( 'Decided', 'quest-core' ); ?></a>
	</h2>

	<?php if ( ! $ids ) : ?>
		<p><?php echo 'open' === $view ? esc_html__( 'No order problems to decide right now.', 'quest-core' ) : esc_html__( 'Nothing decided yet.', 'quest-core' ); ?></p>
	<?php endif; ?>

	<?php
	// phpcs:disable WordPress.Security.EscapeOutput -- $person returns escaped HTML.
	foreach ( $ids as $id ) :
		$p      = Quest_Order_Problems::current( $id );
		$past   = array_reverse( Quest_Order_Problems::closed( $id ) );
		$done   = (string) get_post_meta( $id, '_o_delivered_at', true );
		$is_open = 'open' === $view && $p;
		?>
		<div class="card" id="order-<?php echo (int) $id; ?>" style="max-width:860px;margin-top:16px;padding:12px 16px;">
			<h3 style="margin:.2em 0;"><a href="<?php echo esc_url( Quest_Orders::url( $id ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( get_post_field( 'post_title', $id ) ); ?></a> <span style="font-weight:400;color:#646970;">#<?php echo (int) $id; ?></span></h3>
			<table class="widefat striped" style="margin:8px 0;"><tbody>
				<tr><th style="width:170px;"><?php esc_html_e( 'Buyer', 'quest-core' ); ?></th><td><?php echo $person( Quest_Orders::buyer( $id ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Creator', 'quest-core' ); ?></th><td><?php echo $person( Quest_Orders::seller( $id ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Price', 'quest-core' ); ?></th><td><?php echo esc_html( $money( $id ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Status', 'quest-core' ); ?></th><td><?php echo esc_html( Quest_Orders::states()[ Quest_Orders::state( $id ) ] ?? '' ); ?><?php if ( $p ) : ?> · <?php /* translators: %s: order state */ echo esc_html( sprintf( __( 'before: %s', 'quest-core' ), Quest_Orders::states()[ $p['from'] ] ?? '' ) ); ?><?php endif; ?></td></tr>
				<tr><th><?php esc_html_e( 'Last delivery', 'quest-core' ); ?></th><td><?php echo '' !== $done ? esc_html( $when( $done ) ) : esc_html__( 'None yet', 'quest-core' ); ?></td></tr>
				<?php foreach ( array_merge( $is_open ? array( $p ) : array(), $past ) as $x ) : ?>
					<tr><th><?php echo esc_html( $when( $x['at'] ) ); ?></th><td>
						<?php /* translators: %s: member */ echo wp_kses_post( sprintf( __( 'Reported by %s', 'quest-core' ), $person( (int) $x['by'] ) ) ); ?>:
						<strong><?php echo esc_html( $topics[ $x['topic'] ] ?? $x['topic'] ); ?></strong><br>
						<?php echo nl2br( esc_html( $x['reason'] ) ); ?>
						<?php if ( ! empty( $x['outcome'] ) ) : ?>
							<p style="margin:.6em 0 0;"><strong><?php echo esc_html( Quest_Order_Problems::outcomes()[ $x['outcome'] ] ?? $x['outcome'] ); ?></strong> · <?php echo $person( (int) $x['decided_by'] ); ?> · <?php echo esc_html( $when( $x['decided_at'] ) ); ?><?php if ( '' !== $x['note'] ) : ?><br><?php echo nl2br( esc_html( $x['note'] ) ); ?><?php endif; ?></p>
						<?php endif; ?>
					</td></tr>
				<?php endforeach; ?>
			</tbody></table>
			<p><a class="button" href="<?php echo esc_url( Quest_Records::url( array( 'view' => 'talk', 'type' => 'order', 'id' => $id ) ) ); ?>"><?php esc_html_e( 'Read the messages and deliveries', 'quest-core' ); ?></a></p>

			<?php if ( $is_open ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="quest_order_problem">
					<input type="hidden" name="order" value="<?php echo (int) $id; ?>">
					<?php wp_nonce_field( 'quest_order_problem_' . $id ); ?>
					<p><label><?php esc_html_e( 'Your reason (both members see it)', 'quest-core' ); ?><br>
						<textarea name="note" rows="2" required maxlength="<?php echo (int) Quest_Order_Problems::MAX_NOTE; ?>" style="width:100%;"></textarea></label></p>
					<?php if ( Quest_Order_Problems::can_work( $id ) ) : ?>
						<p style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
							<button class="button" name="outcome" value="work"><?php echo 'active' === $p['from'] ? esc_html__( 'The work goes on', 'quest-core' ) : esc_html__( 'The creator delivers again', 'quest-core' ); ?></button>
							<label><?php esc_html_e( 'More time:', 'quest-core' ); ?> <select name="days"><?php foreach ( Quest_Order_Problems::DAYS as $d ) : ?><option value="<?php echo (int) $d; ?>"<?php selected( 3, $d ); ?>><?php /* translators: %d: days */ echo esc_html( sprintf( _n( '%d day', '%d days', $d, 'quest-core' ), $d ) ); ?></option><?php endforeach; ?></select></label>
						</p>
					<?php endif; ?>
					<p style="display:flex;flex-wrap:wrap;gap:8px;">
						<button class="button" name="outcome" value="paid" onclick="return confirm(this.dataset.ask);" data-ask="<?php esc_attr_e( 'Complete this order and pay the creator? This can’t be undone.', 'quest-core' ); ?>"><?php esc_html_e( 'Complete it and pay the creator', 'quest-core' ); ?></button>
						<button class="button" name="outcome" value="refund" onclick="return confirm(this.dataset.ask);" data-ask="<?php esc_attr_e( 'Cancel this order and refund the buyer in full? This can’t be undone.', 'quest-core' ); ?>"><?php esc_html_e( 'Cancel it and refund the buyer', 'quest-core' ); ?></button>
					</p>
				</form>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
	<?php // phpcs:enable ?>

	<?php if ( $total > Quest_Order_Problems::PER_PAGE ) : ?>
		<div class="tablenav"><div class="tablenav-pages">
			<?php echo wp_kses_post( (string) paginate_links( array( 'base' => add_query_arg( 'paged', '%#%', Quest_Order_Problems::admin_url( 'closed' === $view ? array( 'view' => 'closed' ) : array() ) ), 'format' => '', 'current' => $page, 'total' => (int) ceil( $total / Quest_Order_Problems::PER_PAGE ) ) ) ); ?>
		</div></div>
	<?php endif; ?>
</div>
