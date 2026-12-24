<?php
/**
 * One order: status, the package, the brief, deliveries and messages, and the next step for each side.
 * /orders/{id}/ — a theme can override this file with quest/order.php.
 */

defined( 'ABSPATH' ) || exit;

$order  = Quest_Orders::viewed();
$oid    = $order->ID;
$uid    = get_current_user_id();
$state  = Quest_Orders::state( $oid );
$states = Quest_Orders::states();
$buyer  = Quest_Orders::buyer( $oid );
$seller = Quest_Orders::seller( $oid );
$is_b   = $buyer === $uid;
$is_s   = $seller === $uid;
$pkg    = Quest_Orders::pkg( $oid );
$sid    = (int) get_post_meta( $oid, '_o_service', true );
$tier   = (string) get_post_meta( $oid, '_o_tier', true );
$notice = Quest_Profiles::take_notice();
$left   = Quest_Orders::days_left( $oid );
$due    = (string) get_post_meta( $oid, '_o_due', true );
$review = get_post_meta( $oid, '_o_review', true );
$gone   = (bool) get_post_meta( $oid, '_o_review_gone', true );
$other  = $is_b ? $seller : $buyer;
$cover  = $sid ? ( Quest_Services::gallery( $sid )[0] ?? null ) : null;
$can_up = current_user_can( 'quest_upload' );
$steps  = array( 'unpaid', 'active', 'delivered', 'completed' );
$prob   = Quest_Order_Problems::current( $oid );
$at     = array_search( $prob ? $prob['from'] : $state, $steps, true );
$gone_o = Quest_Closing::is_closed( $other );
$form   = function ( string $action, string $inner, string $class = '' ) use ( $oid ) {
	echo '<form method="post" enctype="multipart/form-data" class="' . esc_attr( $class ) . '">';
	wp_nonce_field( 'quest_' . $action, '_quest_nonce' );
	echo '<input type="hidden" name="quest_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="order_id" value="' . (int) $oid . '">';
	echo $inner; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts below.
	echo '</form>';
};
$files_field = $can_up ? '<label class="q-field"><span>' . esc_html__( 'Files (optional)', 'quest-core' ) . '</span><input type="file" name="files[]" multiple></label>' : '';

get_header();
?>
<div class="q-order">
	<nav class="q-sc__crumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'quest-core' ); ?>">
		<a href="<?php echo esc_url( Quest_Orders::url( 0, array( 'side' => $is_s ? 'selling' : '' ) ) ); ?>"><?php esc_html_e( 'Orders', 'quest-core' ); ?></a>
		<span aria-hidden="true">/</span>
		<span><?php /* translators: %d: order number */ echo esc_html( sprintf( __( 'Order #%d', 'quest-core' ), $oid ) ); ?></span>
	</nav>

	<?php if ( $notice ) : ?>
		<p class="<?php echo 'error' === $notice['type'] ? 'q-alert' : 'q-toast q-toast--inline'; ?>" role="status"><?php echo esc_html( $notice['text'] ); ?></p>
	<?php endif; ?>

	<header class="q-order__head">
		<div>
			<h1><?php echo esc_html( $order->post_title ); ?></h1>
			<p class="q-muted">
				<?php /* translators: 1: package, 2: price */ echo esc_html( sprintf( __( '%1$s package · %2$s', 'quest-core' ), $pkg['name'], Quest_Services::price( (int) $pkg['price'] ) ) ); ?>
				<?php if ( $sid && Quest_Services::is_service( $sid ) ) : ?> · <a href="<?php echo esc_url( Quest_Services::url( $sid ) ); ?>"><?php esc_html_e( 'View service', 'quest-core' ); ?></a><?php endif; ?>
			</p>
		</div>
		<span class="q-pill q-order__state q-order__state--<?php echo esc_attr( $state ); ?>"><?php echo esc_html( $states[ $state ] ?? $state ); ?></span>
	</header>

	<?php if ( 'cancelled' !== $state ) : ?>
		<ol class="q-order__steps" aria-label="<?php esc_attr_e( 'Order progress', 'quest-core' ); ?>">
			<?php foreach ( $steps as $i => $st ) : ?>
				<li class="<?php echo false !== $at && $i < $at ? 'is-done' : ( $i === $at ? 'is-now' : '' ); ?>"<?php echo $i === $at ? ' aria-current="step"' : ''; ?>><span class="q-num"><?php echo (int) $i + 1; ?></span><?php echo esc_html( array( __( 'Pay', 'quest-core' ), __( 'Work', 'quest-core' ), __( 'Delivery', 'quest-core' ), __( 'Done', 'quest-core' ) )[ $i ] ); ?></li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>

	<div class="q-order__grid">
		<div class="q-order__main">
			<?php // The next step, for whoever has it. ?>
			<?php if ( $prob ) : ?>
				<section class="q-panel q-order__next q-order__problem">
					<h2 class="q-panel__title"><?php echo (int) $prob['by'] === $uid ? esc_html__( 'You reported a problem', 'quest-core' ) : esc_html( sprintf( /* translators: %s: member */ __( '%s reported a problem', 'quest-core' ), Quest_Quests::name( (int) $prob['by'] ) ) ); ?></h2>
					<p><b><?php echo esc_html( Quest_Order_Problems::topics()[ $prob['topic'] ] ?? '' ); ?></b></p>
					<blockquote><?php echo nl2br( esc_html( $prob['reason'] ) ); ?></blockquote>
					<p class="q-muted"><?php esc_html_e( 'The order is on hold: nothing is delivered, accepted or paid for now. Talk about it in the messages below. The Quest team reads them, and decides if you can’t agree.', 'quest-core' ); ?></p>
					<?php
					if ( (int) $prob['by'] === $uid ) {
						$form( 'order_solved', '<button class="q-btn" type="submit">' . esc_html__( 'It’s solved, close the problem', 'quest-core' ) . '</button>' );
					} elseif ( $is_b || $is_s ) {
						echo '<p><a class="q-btn" href="#q-order-log">' . esc_html__( 'Answer in the messages', 'quest-core' ) . '</a></p>';
					}
					?>
				</section>
			<?php elseif ( 'unpaid' === $state && $is_b ) : ?>
				<section class="q-panel q-order__next">
					<h2 class="q-panel__title"><?php esc_html_e( 'Send your brief and pay', 'quest-core' ); ?></h2>
					<?php $req = $sid ? (string) get_post_meta( $sid, '_s_requirements', true ) : ''; ?>
					<?php if ( '' !== $req ) : ?><div class="q-order__req"><b><?php esc_html_e( 'The creator asks for:', 'quest-core' ); ?></b><p><?php echo esc_html( $req ); ?></p></div><?php endif; ?>
					<?php
					$form( 'order_pay', '<label class="q-field"><span>' . esc_html__( 'Your brief', 'quest-core' ) . '</span><textarea name="text" rows="5" required minlength="10" maxlength="3000" placeholder="' . esc_attr__( 'What you need, links, examples, deadlines…', 'quest-core' ) . '"></textarea></label>'
						/* translators: %s: price */
						. '<button class="q-btn" type="submit">' . esc_html( sprintf( __( 'Pay %s (test)', 'quest-core' ), Quest_Services::price( (int) $pkg['price'] ) ) ) . '</button>'
						. '<p class="q-small q-muted">' . esc_html__( 'Test payment: no money moves until Konnect is connected. Quest holds the payment until you accept the delivery.', 'quest-core' ) . '</p>' );
					?>
				</section>
			<?php elseif ( 'unpaid' === $state && $is_s ) : ?>
				<p class="q-panel q-order__wait"><?php esc_html_e( 'Waiting for the buyer to send the brief and pay.', 'quest-core' ); ?></p>
			<?php elseif ( 'active' === $state && $is_s ) : ?>
				<section class="q-panel q-order__next">
					<h2 class="q-panel__title"><?php esc_html_e( 'Deliver the work', 'quest-core' ); ?></h2>
					<?php
					$form( 'order_deliver', '<label class="q-field"><span>' . esc_html__( 'Delivery note', 'quest-core' ) . '</span><textarea name="text" rows="4" maxlength="3000" placeholder="' . esc_attr__( 'What you made, how to use it, links…', 'quest-core' ) . '"></textarea></label>'
						. ( $can_up ? '<label class="q-field"><span>' . esc_html__( 'Files', 'quest-core' ) . '</span><input type="file" name="files[]" multiple></label>' : '' )
						. '<button class="q-btn" type="submit">' . esc_html__( 'Deliver now', 'quest-core' ) . '</button>' );
					?>
				</section>
			<?php elseif ( 'active' === $state && $is_b ) : ?>
				<p class="q-panel q-order__wait"><?php esc_html_e( 'The creator is working on it. You\'ll see the delivery here.', 'quest-core' ); ?></p>
			<?php elseif ( 'delivered' === $state && $is_b ) : ?>
				<section class="q-panel q-order__next">
					<h2 class="q-panel__title"><?php esc_html_e( 'Check the delivery', 'quest-core' ); ?></h2>
					<p class="q-muted"><?php /* translators: %d: days */ echo esc_html( sprintf( __( 'Accept it to complete the order and pay the creator, or ask for changes. With no answer in %d days it is accepted for you.', 'quest-core' ), Quest_Orders::AUTO_DAYS ) ); ?></p>
					<div class="q-order__choice">
						<?php $form( 'order_accept', '<button class="q-btn" type="submit">' . esc_html__( 'Accept and complete', 'quest-core' ) . '</button>' ); ?>
						<?php if ( Quest_Orders::revisions_left( $oid ) > 0 ) : ?>
							<details class="q-order__rev">
								<summary class="q-btn q-btn--ghost"><?php esc_html_e( 'Ask for a revision', 'quest-core' ); ?></summary>
								<?php
								$n_left = Quest_Orders::revisions_left( $oid );
								$form( 'order_revision', '<p class="q-small q-muted">' . esc_html( $n_left >= 99 ? __( 'Unlimited revisions.', 'quest-core' ) : sprintf( /* translators: %d: revisions */ _n( '%d revision left.', '%d revisions left.', $n_left, 'quest-core' ), $n_left ) ) . '</p>'
									. '<label class="q-field"><span>' . esc_html__( 'What should change?', 'quest-core' ) . '</span><textarea name="text" rows="3" required minlength="10" maxlength="3000"></textarea></label>'
									. '<button class="q-btn q-btn--small" type="submit">' . esc_html__( 'Send revision request', 'quest-core' ) . '</button>' );
								?>
							</details>
						<?php else : ?>
							<span class="q-small q-muted"><?php esc_html_e( 'No revisions left in this package.', 'quest-core' ); ?></span>
						<?php endif; ?>
					</div>
				</section>
			<?php elseif ( 'delivered' === $state && $is_s ) : ?>
				<p class="q-panel q-order__wait"><?php esc_html_e( 'Delivered. Waiting for the buyer to accept or ask for a revision.', 'quest-core' ); ?></p>
			<?php elseif ( 'completed' === $state && $is_b && ! $review && ! $gone ) : ?>
				<section class="q-panel q-order__next">
					<h2 class="q-panel__title"><?php esc_html_e( 'Score the work', 'quest-core' ); ?></h2>
					<p class="q-muted"><?php esc_html_e( 'Your scores show on the service and count toward the creator\'s stats. Each is out of 20.', 'quest-core' ); ?></p>
					<?php
					$inner = '<div class="q-order__scores">';
					foreach ( Quest_Services::stats() as $key => $label ) {
						$inner .= '<label class="q-field"><span>' . esc_html( $label ) . '</span><input type="number" name="score_' . esc_attr( $key ) . '" min="0" max="' . (int) Quest_Rewards::STAT_MAX . '" step="1" required inputmode="numeric"></label>';
					}
					$inner .= '</div><label class="q-field"><span>' . esc_html__( 'A few words (optional)', 'quest-core' ) . '</span><textarea name="text" rows="3" maxlength="1000"></textarea></label>'
						. '<button class="q-btn" type="submit">' . esc_html__( 'Post scores', 'quest-core' ) . '</button>';
					$form( 'order_review', $inner );
					?>
				</section>
			<?php elseif ( 'completed' === $state ) : ?>
				<?php if ( $review ) : ?>
					<section class="q-panel q-order__wait" id="review">
						<p><?php esc_html_e( 'Completed and scored. Thank you!', 'quest-core' ); ?></p>
						<p class="q-rev__scores">
							<?php foreach ( Quest_Services::stats() as $key => $label ) : ?>
								<span class="q-pill"><?php echo esc_html( $label ); ?> <b class="q-num"><?php echo (int) ( $review[ $key ] ?? 0 ); ?></b>/<?php echo (int) Quest_Rewards::STAT_MAX; ?></span>
							<?php endforeach; ?>
						</p>
						<?php if ( '' !== (string) ( $review['text'] ?? '' ) ) : ?><p class="q-rev__text"><?php echo esc_html( $review['text'] ); ?></p><?php endif; ?>
						<?php echo Quest_Disputes::controls( 'order', $oid, 0 ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
					</section>
				<?php else : ?>
					<p class="q-panel q-order__wait"><?php echo $gone ? esc_html__( 'Completed. The scores of this order were removed.', 'quest-core' ) : esc_html__( 'Completed. Waiting for the buyer\'s scores.', 'quest-core' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>

			<section class="q-panel q-order__logbox" id="q-order-log">
				<h2 class="q-panel__title"><?php esc_html_e( 'Activity', 'quest-core' ); ?></h2>
				<ol class="q-order__log">
					<?php foreach ( Quest_Orders::log( $oid ) as $e ) :
						$by   = (int) $e['by'];
						$kind = $e['kind'];
						?>
						<li class="q-order__entry q-order__entry--<?php echo esc_attr( $kind ); ?><?php echo $by === $uid ? ' is-mine' : ''; ?>">
							<?php if ( 'system' === $kind ) : ?>
								<p class="q-small q-muted"><span aria-hidden="true">◆</span> <?php echo esc_html( $e['text'] ); ?> · <?php echo esc_html( Quest_Finances::date( $e['at'] ) ); ?></p>
							<?php else : ?>
								<div class="q-order__who"><?php echo get_avatar( $by, 32 ); ?><b><?php echo esc_html( get_the_author_meta( 'display_name', $by ) ); ?></b>
									<?php if ( 'delivery' === $kind ) : ?><span class="q-tag"><?php esc_html_e( 'Delivery', 'quest-core' ); ?></span><?php elseif ( 'revision' === $kind ) : ?><span class="q-tag q-tag--quiet"><?php esc_html_e( 'Revision request', 'quest-core' ); ?></span><?php elseif ( 'problem' === $kind ) : ?><span class="q-tag q-tag--bad"><?php esc_html_e( 'Problem reported', 'quest-core' ); ?></span><?php endif; ?>
									<span class="q-small q-muted"><?php echo esc_html( Quest_Finances::date( $e['at'] ) ); ?></span></div>
								<?php if ( '' !== $e['text'] ) : ?><div class="q-order__text"><?php echo wp_kses_post( wpautop( make_clickable( esc_html( $e['text'] ) ) ) ); ?></div><?php endif; ?>
								<?php if ( ! empty( $e['files'] ) ) : ?>
									<div class="q-order__files"><?php foreach ( $e['files'] as $f ) { echo Quest_Quests::file_preview( (int) $f ); } // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></div>
								<?php endif; ?>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ol>
				<?php if ( 'cancelled' !== $state && ( $is_b || $is_s ) ) : ?>
					<?php
					$form( 'order_message', '<label class="q-field"><span>' . esc_html__( 'Message', 'quest-core' ) . '</span><textarea name="text" rows="3" maxlength="3000"></textarea></label>' . $files_field
						. '<button class="q-btn q-btn--ghost q-btn--small" type="submit">' . esc_html__( 'Send', 'quest-core' ) . '</button>', 'q-order__msg' );
					?>
				<?php endif; ?>
			</section>
		</div>

		<aside class="q-order__side">
			<div class="q-panel q-order__card">
				<?php if ( $cover && 'image' === $cover['type'] ) : ?><img class="q-order__cover" src="<?php echo esc_url( $cover['url'] ); ?>" alt=""><?php endif; ?>
				<dl class="q-order__facts">
					<div><dt><?php echo $is_b ? esc_html__( 'Creator', 'quest-core' ) : esc_html__( 'Buyer', 'quest-core' ); ?></dt><dd><?php if ( $gone_o ) : ?><?php echo esc_html( Quest_Quests::name( $other ) ); ?><?php else : ?><a href="<?php echo esc_url( Quest_Profiles::profile_url( $other ) ); ?>"><?php echo esc_html( get_the_author_meta( 'display_name', $other ) ); ?></a><?php endif; ?></dd></div>
					<div><dt><?php esc_html_e( 'Package', 'quest-core' ); ?></dt><dd><?php echo esc_html( ( Quest_Services::tiers()[ $tier ] ?? '' ) . ' · ' . $pkg['name'] ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Price', 'quest-core' ); ?></dt><dd class="q-num"><?php echo esc_html( Quest_Services::price( (int) $pkg['price'] ) ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Delivery', 'quest-core' ); ?></dt><dd><?php echo esc_html( Quest_Services::days_label( (int) $pkg['days'] ) ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Revisions', 'quest-core' ); ?></dt><dd><?php echo esc_html( Quest_Services::revisions_label( (int) $pkg['revisions'] ) ); ?><?php if ( (int) get_post_meta( $oid, '_o_rev_used', true ) ) : ?> <span class="q-muted q-small"><?php /* translators: %d: used */ echo esc_html( sprintf( __( '(%d used)', 'quest-core' ), (int) get_post_meta( $oid, '_o_rev_used', true ) ) ); ?></span><?php endif; ?></dd></div>
					<?php if ( '' !== $due && in_array( $state, array( 'active', 'delivered' ), true ) ) : ?>
						<div><dt><?php esc_html_e( 'Due', 'quest-core' ); ?></dt><dd><?php echo esc_html( Quest_Finances::date( $due ) ); ?>
							<?php if ( 'active' === $state && null !== $left ) : ?><span class="q-small <?php echo $left < 0 ? 'q-order__late' : 'q-muted'; ?>"><?php echo esc_html( $left < 0 ? __( 'Late', 'quest-core' ) : sprintf( /* translators: %d: days */ _n( '%d day left', '%d days left', $left, 'quest-core' ), $left ) ); ?></span><?php endif; ?></dd></div>
					<?php endif; ?>
				</dl>
				<?php if ( Quest_Order_Problems::can_report( $oid, $uid ) ) : ?>
					<details class="q-order__cancel">
						<summary class="q-small"><?php esc_html_e( 'Report a problem', 'quest-core' ); ?></summary>
						<?php
						$inner = '<p class="q-small q-muted">' . esc_html__( 'Try the messages first: most problems are solved there. A report puts the order on hold, and the Quest team decides if you can’t agree.', 'quest-core' ) . '</p>';
						if ( 'completed' === $state ) {
							/* translators: %s: date */
							$inner .= '<p class="q-small">' . esc_html( sprintf( __( 'You can report until %s.', 'quest-core' ), wp_date( 'j F Y', Quest_Order_Problems::deadline( $oid ) ) ) ) . '</p>';
						}
						$inner .= '<label class="q-field"><span>' . esc_html__( 'What is wrong?', 'quest-core' ) . '</span><select name="topic" required><option value="">' . esc_html__( 'Choose', 'quest-core' ) . '</option>';
						foreach ( Quest_Order_Problems::topics( $is_b ? 'buyer' : 'seller' ) as $key => $label ) {
							$inner .= '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
						}
						$inner .= '</select></label><label class="q-field"><span>' . esc_html__( 'Explain it', 'quest-core' ) . '</span><textarea name="text" rows="4" required minlength="' . Quest_Order_Problems::MIN_REASON . '" maxlength="' . Quest_Order_Problems::MAX_REASON . '"></textarea></label>'
							. '<p class="q-small q-muted">' . ( $is_b ? esc_html__( 'The creator and the Quest team read this.', 'quest-core' ) : esc_html__( 'The buyer and the Quest team read this.', 'quest-core' ) ) . '</p>'
							. '<button class="q-btn q-btn--small" type="submit">' . esc_html__( 'Report the problem', 'quest-core' ) . '</button>';
						$form( 'order_problem', $inner );
						?>
					</details>
				<?php endif; ?>
				<?php if ( Quest_Orders::can_cancel( $oid, $uid ) ) :
					$mind = 'active' === $state && $is_b && ! Quest_Orders::is_late( $oid );
					?>
					<details class="q-order__cancel">
						<summary class="q-small"><?php esc_html_e( 'Cancel this order', 'quest-core' ); ?></summary>
						<?php
						$inner = '<p class="q-small q-muted">' . ( get_post_meta( $oid, '_o_paid', true ) ? ( $is_b ? esc_html__( 'You get the full price back.', 'quest-core' ) : esc_html__( 'The buyer gets the payment back.', 'quest-core' ) ) : esc_html__( 'Nothing has been paid yet.', 'quest-core' ) ) . '</p>';
						if ( $mind ) {
							$inner .= '<p class="q-small">' . esc_html( sprintf( /* translators: %s: date */ __( 'If you bought this for yourself, you can change your mind until %s, as long as nothing has been delivered.', 'quest-core' ), wp_date( 'j F Y', Quest_Orders::mind_deadline( $oid ) ) ) ) . '</p>'
								. '<label class="q-check"><input type="checkbox" name="personal" value="1" required> <span>' . esc_html__( 'I bought this for myself, not for a business.', 'quest-core' ) . '</span></label>';
						}
						$form( 'order_cancel', $inner
							. '<label class="q-field"><span>' . esc_html__( 'Reason (optional)', 'quest-core' ) . '</span><input type="text" name="text" maxlength="200"></label>'
							. '<button class="q-btn q-btn--ghost q-btn--small" type="submit">' . esc_html__( 'Cancel order', 'quest-core' ) . '</button>' );
						?>
					</details>
				<?php endif; ?>
			</div>
		</aside>
	</div>
</div>
<?php
get_footer();
