<?php
/**
 * Orders: what the member bought and, for creators, what they sell and their services.
 * /orders/?side=selling — a theme can override this file with quest/orders.php.
 */

defined( 'ABSPATH' ) || exit;

$uid    = get_current_user_id();
$seller = Quest_Services::can_sell( $uid );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
$side   = $seller && 'selling' === ( $_GET['side'] ?? ( $seller ? 'selling' : '' ) ) ? 'selling' : 'buying';
$orders = Quest_Orders::for_member( $uid, $side );
$states = Quest_Orders::states();
$notice = Quest_Profiles::take_notice();

get_header();
?>
<div class="q-orders">
	<header class="q-sc__head q-orders__head">
		<div>
			<h1><?php esc_html_e( 'Orders', 'quest-core' ); ?></h1>
			<p class="q-sc__sub"><?php echo 'selling' === $side ? esc_html__( 'Services you sell and the orders buyers placed.', 'quest-core' ) : esc_html__( 'Services you ordered from creators.', 'quest-core' ); ?></p>
		</div>
		<?php if ( $seller ) : ?>
			<nav class="q-sc__shows" aria-label="<?php esc_attr_e( 'Orders', 'quest-core' ); ?>">
				<a href="<?php echo esc_url( Quest_Orders::url( 0, array( 'side' => 'selling' ) ) ); ?>"<?php echo 'selling' === $side ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Selling', 'quest-core' ); ?></a>
				<a href="<?php echo esc_url( Quest_Orders::url( 0, array( 'side' => 'buying' ) ) ); ?>"<?php echo 'buying' === $side ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Buying', 'quest-core' ); ?></a>
			</nav>
		<?php endif; ?>
	</header>

	<?php if ( $notice ) : ?>
		<p class="<?php echo 'error' === $notice['type'] ? 'q-alert' : 'q-toast q-toast--inline'; ?>" role="status"><?php echo esc_html( $notice['text'] ); ?></p>
	<?php endif; ?>

	<?php if ( 'selling' === $side ) :
		$mine = Quest_Services::for_creator( $uid, true );
		?>
		<section class="q-panel q-orders__services">
			<div class="q-orders__sechead">
				<h2 class="q-panel__title"><?php esc_html_e( 'My services', 'quest-core' ); ?></h2>
				<a class="q-btn q-btn--amber q-btn--small" href="<?php echo esc_url( Quest_Services::new_url() ); ?>"><span aria-hidden="true">+</span> <?php esc_html_e( 'New service', 'quest-core' ); ?></a>
			</div>
			<?php if ( $mine ) : ?>
				<ul class="q-orders__svclist" role="list">
					<?php foreach ( $mine as $s ) :
						$cover = Quest_Services::gallery( $s->ID )[0] ?? null;
						$live  = 'publish' === $s->post_status;
						$sc    = Quest_Services::score( $s->ID );
						?>
						<li>
							<span class="q-orders__thumb"><?php if ( $cover && 'image' === $cover['type'] ) : ?><img src="<?php echo esc_url( (string) wp_get_attachment_image_url( $cover['id'], 'thumbnail' ) ?: $cover['url'] ); ?>" alt=""><?php endif; ?></span>
							<span class="q-orders__main"><a href="<?php echo esc_url( Quest_Services::url( $s->ID ) ); ?>"><b><?php echo esc_html( get_the_title( $s ) ); ?></b></a>
								<span class="q-small q-muted"><?php /* translators: %s: price */ echo esc_html( sprintf( __( 'From %s', 'quest-core' ), Quest_Services::price( Quest_Services::from_price( $s->ID ) ) ) ); ?> · <?php echo null === $sc['overall'] ? esc_html__( 'No reviews yet', 'quest-core' ) : esc_html( sprintf( /* translators: 1: score, 2: reviews */ __( '%1$d/100 from %2$d reviews', 'quest-core' ), $sc['overall'], $sc['count'] ) ); ?></span></span>
							<span class="q-pill <?php echo $live ? 'q-pill--completed' : 'q-pill--pending'; ?>"><?php echo $live ? esc_html__( 'Live', 'quest-core' ) : esc_html__( 'Paused', 'quest-core' ); ?></span>
							<a class="q-btn q-btn--ghost q-btn--small" href="<?php echo esc_url( Quest_Services::url( $s->ID, 'edit' ) ); ?>"><?php esc_html_e( 'Edit', 'quest-core' ); ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p class="q-muted"><?php esc_html_e( 'No services yet. Offer one: set your packages and prices, and buyers can order from the Showcase.', 'quest-core' ); ?></p>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<section class="q-panel q-orders__list">
		<h2 class="q-panel__title"><?php echo 'selling' === $side ? esc_html__( 'Orders from buyers', 'quest-core' ) : esc_html__( 'Your orders', 'quest-core' ); ?></h2>
		<?php if ( $orders ) : ?>
			<table class="q-orders__table">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Service', 'quest-core' ); ?></th>
					<th scope="col"><?php echo 'selling' === $side ? esc_html__( 'Buyer', 'quest-core' ) : esc_html__( 'Creator', 'quest-core' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Price', 'quest-core' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Due', 'quest-core' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'quest-core' ); ?></th>
				</tr></thead>
				<tbody>
					<?php foreach ( $orders as $o ) :
						$st    = Quest_Orders::state( $o->ID );
						$who   = 'selling' === $side ? Quest_Orders::buyer( $o->ID ) : Quest_Orders::seller( $o->ID );
						$due   = (string) get_post_meta( $o->ID, '_o_due', true );
						$yours = ( 'selling' === $side && 'active' === $st ) || ( 'buying' === $side && in_array( $st, array( 'unpaid', 'delivered' ), true ) );
						?>
						<tr>
							<td><a href="<?php echo esc_url( Quest_Orders::url( $o->ID ) ); ?>"><b><?php echo esc_html( $o->post_title ); ?></b></a> <span class="q-small q-muted">#<?php echo (int) $o->ID; ?></span></td>
							<td><?php echo esc_html( get_the_author_meta( 'display_name', $who ) ); ?></td>
							<td class="q-num"><?php echo esc_html( Quest_Services::price( (int) Quest_Orders::pkg( $o->ID )['price'] ) ); ?></td>
							<td><?php echo '' !== $due && in_array( $st, array( 'active', 'delivered' ), true ) ? esc_html( Quest_Finances::date( $due ) ) : '—'; ?></td>
							<td><span class="q-pill q-order__state q-order__state--<?php echo esc_attr( $st ); ?>"><?php echo esc_html( $states[ $st ] ?? $st ); ?></span><?php if ( $yours ) : ?> <span class="q-count" title="<?php esc_attr_e( 'Your move', 'quest-core' ); ?>">!</span><?php endif; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php else : ?>
			<p class="q-muted"><?php echo 'selling' === $side ? esc_html__( 'No orders yet.', 'quest-core' ) : esc_html__( 'You haven\'t ordered anything yet.', 'quest-core' ); ?> <a href="<?php echo esc_url( Quest_Showcase::url() ); ?>"><?php esc_html_e( 'Browse the Showcase', 'quest-core' ); ?></a></p>
		<?php endif; ?>
	</section>
</div>
<?php
get_footer();
