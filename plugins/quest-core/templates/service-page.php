<?php
/**
 * A service, like a Fiverr gig page: gallery, description, packages to order, the creator and reviews.
 * /services/{id}/ — a theme can override this file with quest/service.php.
 */

defined( 'ABSPATH' ) || exit;

$svc     = Quest_Services::viewed();
$sid     = $svc->ID;
$seller  = (int) $svc->post_author;
$viewer  = get_current_user_id();
$notice  = $viewer ? Quest_Profiles::take_notice() : array();
$owner   = Quest_Services::can_edit( $sid, $viewer );
$buyable = Quest_Services::can_buy( $sid, $viewer );
$pkgs    = Quest_Services::packages( $sid );
$tiers   = Quest_Services::tiers();
$gallery = Quest_Services::gallery( $sid );
$score   = Quest_Services::score( $sid );
$reviews = Quest_Services::reviews( $sid );
$spec    = Quest_Services::specialty( $sid );
$cat     = $spec ? get_term( $spec->parent, Quest_Specialties::TAXONOMY ) : null;
$border  = Quest_Profiles::border( $seller );
$level   = Quest_Rewards::level_from_xp( Quest_Rewards::xp( $seller ) );
$sold    = (int) get_post_meta( $sid, '_s_sold', true );
$name    = get_the_author_meta( 'display_name', $seller );
$occ     = Quest_Profiles::specialties( $seller )['occupation'];
$live    = 'publish' === $svc->post_status;
$saved   = $viewer ? Quest_Feed::saved( $viewer ) : array();
$login   = add_query_arg( 'redirect_to', rawurlencode( Quest_Services::url( $sid ) ), Quest_Accounts::url( 'login' ) );

$stars = function ( ?int $overall, int $count ) {
	if ( null === $overall ) {
		echo '<span class="q-sccard__new">' . esc_html__( 'New', 'quest-core' ) . '</span>';
		return;
	}
	echo '<span class="q-sccard__rate"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M12 2.5l2.9 6 6.6.8-4.9 4.6 1.3 6.6L12 17.2l-5.9 3.3 1.3-6.6L2.5 9.3l6.6-.8z" fill="currentColor"/></svg><b class="q-num">' . (int) $overall . '</b><span class="q-muted q-small">/100</span> <span class="q-muted">(' . esc_html( number_format_i18n( $count ) ) . ')</span></span>';
};

get_header();
?>
<div class="q-svc">
	<nav class="q-sc__crumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'quest-core' ); ?>">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php esc_attr_e( 'Home', 'quest-core' ); ?>"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/></svg></a>
		<span aria-hidden="true">/</span><a href="<?php echo esc_url( Quest_Showcase::url() ); ?>"><?php esc_html_e( 'Showcase', 'quest-core' ); ?></a>
		<?php if ( $cat instanceof WP_Term ) : ?><span aria-hidden="true">/</span><a href="<?php echo esc_url( Quest_Showcase::url( $cat ) ); ?>"><?php echo esc_html( $cat->name ); ?></a><?php endif; ?>
		<?php if ( $spec && $cat instanceof WP_Term ) : ?><span aria-hidden="true">/</span><a href="<?php echo esc_url( Quest_Showcase::url( $cat, $spec ) ); ?>"><?php echo esc_html( $spec->name ); ?></a><?php endif; ?>
	</nav>

	<?php if ( $notice ) : ?>
		<p class="<?php echo 'error' === $notice['type'] ? 'q-alert' : 'q-toast q-toast--inline'; ?>" role="status"><?php echo esc_html( $notice['text'] ); ?></p>
	<?php endif; ?>

	<?php if ( $owner ) : ?>
		<div class="q-panel q-svc__ownerbar">
			<span><span class="q-pill <?php echo $live ? 'q-pill--completed' : 'q-pill--pending'; ?>"><?php echo $live ? esc_html__( 'Live', 'quest-core' ) : esc_html__( 'Paused', 'quest-core' ); ?></span>
				<span class="q-muted q-small"><?php echo $live ? esc_html__( 'This is your service. Buyers see it on the Showcase.', 'quest-core' ) : esc_html__( 'Paused: only you can see this page.', 'quest-core' ); ?></span></span>
			<span class="q-svc__owneracts">
				<a class="q-btn q-btn--ghost q-btn--small" href="<?php echo esc_url( Quest_Services::url( $sid, 'edit' ) ); ?>"><?php esc_html_e( 'Edit service', 'quest-core' ); ?></a>
				<?php if ( $live ) : ?><?php echo Quest_Boosts::button( 'service', $sid ); // phpcs:ignore WordPress.Security.EscapeOutput ?><?php endif; ?>
				<form method="post">
					<?php wp_nonce_field( 'quest_service_status', '_quest_nonce' ); ?>
					<input type="hidden" name="quest_action" value="service_status">
					<input type="hidden" name="service_id" value="<?php echo (int) $sid; ?>">
					<input type="hidden" name="live" value="<?php echo $live ? '' : '1'; ?>">
					<button class="q-btn q-btn--small<?php echo $live ? ' q-btn--ghost' : ''; ?>" type="submit"><?php echo $live ? esc_html__( 'Pause', 'quest-core' ) : esc_html__( 'Turn on', 'quest-core' ); ?></button>
				</form>
			</span>
		</div>
	<?php endif; ?>

	<div class="q-svc__grid">
		<div class="q-svc__main">
			<h1 class="q-svc__title"><?php echo esc_html( get_the_title( $svc ) ); ?></h1>
			<div class="q-svc__seller">
				<a class="q-sccard__who" href="<?php echo esc_url( Quest_Profiles::profile_url( $seller ) ); ?>">
					<span class="q-sccard__ava q-sccard__ava--<?php echo esc_attr( $border ); ?> q-svc__ava"><?php echo get_avatar( $seller, 48 ); ?></span>
					<span><b class="q-sccard__name"><?php echo esc_html( $name ); ?></b><?php if ( $occ ) : ?><span class="q-muted q-small q-svc__occ"><?php echo esc_html( $occ->name ); ?></span><?php endif; ?></span>
				</a>
				<span class="q-rankchip q-rankchip--<?php echo esc_attr( $border ); ?>"><?php echo esc_html( Quest_Profiles::border_label( $border ) ); ?></span>
				<span class="q-sccard__lv q-num"><?php /* translators: %d: level */ echo esc_html( sprintf( __( 'LV %d', 'quest-core' ), $level ) ); ?></span>
				<?php $stars( $score['overall'], $score['count'] ); ?>
				<?php if ( $sold ) : ?><span class="q-muted q-small"><?php /* translators: %s: orders */ echo esc_html( sprintf( _n( '%s order completed', '%s orders completed', $sold, 'quest-core' ), number_format_i18n( $sold ) ) ); ?></span><?php endif; ?>
			</div>

			<?php if ( $gallery ) : ?>
				<div class="q-svc__gallery" data-q-svc-gallery>
					<div class="q-svc__stage">
						<?php foreach ( $gallery as $i => $m ) : ?>
							<div class="q-svc__slide"<?php echo $i ? ' hidden' : ''; ?>>
								<?php if ( 'video' === $m['type'] ) : ?>
									<video src="<?php echo esc_url( $m['full'] ); ?>" controls playsinline preload="metadata"></video>
								<?php else : ?>
									<img src="<?php echo esc_url( $m['url'] ); ?>" alt="" loading="<?php echo $i ? 'lazy' : 'eager'; ?>">
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
						<?php if ( $viewer && ! $owner && $live ) : ?>
							<span data-q-feed data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'quest_feed_react' ) ); ?>">
								<button type="button" class="q-sccard__save" aria-pressed="<?php echo in_array( $sid, $saved, true ) ? 'true' : 'false'; ?>" data-q-react="save" data-id="<?php echo (int) $sid; ?>" title="<?php esc_attr_e( 'Save', 'quest-core' ); ?>">
									<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg><span class="screen-reader-text"><?php esc_html_e( 'Save this service', 'quest-core' ); ?></span>
								</button>
							</span>
						<?php endif; ?>
					</div>
					<?php if ( count( $gallery ) > 1 ) : ?>
						<div class="q-svc__thumbs" role="group" aria-label="<?php esc_attr_e( 'Images', 'quest-core' ); ?>">
							<?php foreach ( $gallery as $i => $m ) : ?>
								<button type="button" class="q-svc__thumb" data-i="<?php echo (int) $i; ?>" aria-pressed="<?php echo $i ? 'false' : 'true'; ?>">
									<?php if ( 'video' === $m['type'] ) : ?><video src="<?php echo esc_url( $m['full'] ); ?>#t=0.5" muted preload="metadata"></video><span class="q-svc__thumbplay" aria-hidden="true">▶</span>
									<?php else : ?><img src="<?php echo esc_url( (string) wp_get_attachment_image_url( $m['id'], 'thumbnail' ) ?: $m['url'] ); ?>" alt="" loading="lazy"><?php endif; ?>
									<span class="screen-reader-text"><?php /* translators: %d: image number */ echo esc_html( sprintf( __( 'Show item %d', 'quest-core' ), $i + 1 ) ); ?></span>
								</button>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<section class="q-svc__sec">
				<h2><?php esc_html_e( 'About this service', 'quest-core' ); ?></h2>
				<div class="q-svc__text"><?php echo wp_kses_post( wpautop( esc_html( $svc->post_content ) ) ); ?></div>
				<?php $tools = Quest_Services::tools( $sid ); ?>
				<?php if ( $tools || $spec ) : ?>
					<dl class="q-svc__facts">
						<?php if ( $spec ) : ?><div><dt><?php esc_html_e( 'Specialty', 'quest-core' ); ?></dt><dd><a href="<?php echo esc_url( $cat instanceof WP_Term ? Quest_Showcase::url( $cat, $spec ) : Quest_Showcase::url() ); ?>"><?php echo esc_html( $spec->name ); ?></a></dd></div><?php endif; ?>
						<?php if ( $tools ) : ?><div><dt><?php esc_html_e( 'Tools', 'quest-core' ); ?></dt><dd><?php foreach ( $tools as $t ) : ?><span class="q-tag q-tag--quiet"><?php echo esc_html( $t ); ?></span> <?php endforeach; ?></dd></div><?php endif; ?>
					</dl>
				<?php endif; ?>
			</section>

			<?php if ( count( $pkgs ) > 1 ) : ?>
				<section class="q-svc__sec">
					<h2><?php esc_html_e( 'Compare packages', 'quest-core' ); ?></h2>
					<div class="q-svc__tablewrap">
						<table class="q-svc__table">
							<thead><tr><th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Package', 'quest-core' ); ?></span></th>
								<?php foreach ( $pkgs as $tier => $p ) : ?><th scope="col"><span class="q-muted q-small"><?php echo esc_html( $tiers[ $tier ] ); ?></span><b class="q-num"><?php echo esc_html( Quest_Services::price( (int) $p['price'] ) ); ?></b><span><?php echo esc_html( $p['name'] ); ?></span></th><?php endforeach; ?>
							</tr></thead>
							<tbody>
								<tr><th scope="row"><?php esc_html_e( 'What you get', 'quest-core' ); ?></th><?php foreach ( $pkgs as $p ) : ?><td><?php echo esc_html( $p['desc'] ); ?></td><?php endforeach; ?></tr>
								<tr><th scope="row"><?php esc_html_e( 'Delivery time', 'quest-core' ); ?></th><?php foreach ( $pkgs as $p ) : ?><td><?php /* translators: %d: days */ echo esc_html( sprintf( _n( '%d day', '%d days', (int) $p['days'], 'quest-core' ), (int) $p['days'] ) ); ?></td><?php endforeach; ?></tr>
								<tr><th scope="row"><?php esc_html_e( 'Revisions', 'quest-core' ); ?></th><?php foreach ( $pkgs as $p ) : ?><td><?php echo (int) $p['revisions'] < 0 ? esc_html__( 'Unlimited', 'quest-core' ) : (int) $p['revisions']; ?></td><?php endforeach; ?></tr>
								<?php if ( $buyable ) : ?>
									<tr><th scope="row"><span class="screen-reader-text"><?php esc_html_e( 'Order', 'quest-core' ); ?></span></th>
										<?php foreach ( $pkgs as $tier => $p ) : ?><td><form method="post"><?php wp_nonce_field( 'quest_order_place', '_quest_nonce' ); ?><input type="hidden" name="quest_action" value="order_place"><input type="hidden" name="service_id" value="<?php echo (int) $sid; ?>"><input type="hidden" name="tier" value="<?php echo esc_attr( $tier ); ?>"><button class="q-btn q-btn--small" type="submit"><?php esc_html_e( 'Select', 'quest-core' ); ?></button></form></td><?php endforeach; ?>
									</tr>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</section>
			<?php endif; ?>

			<section class="q-svc__sec q-panel q-svc__about">
				<h2><?php esc_html_e( 'About the creator', 'quest-core' ); ?></h2>
				<div class="q-svc__aboutrow">
					<span class="q-sccard__ava q-sccard__ava--<?php echo esc_attr( $border ); ?> q-svc__ava--big"><?php echo get_avatar( $seller, 88 ); ?></span>
					<div>
						<a href="<?php echo esc_url( Quest_Profiles::profile_url( $seller ) ); ?>"><b><?php echo esc_html( $name ); ?></b></a>
						<?php if ( $occ ) : ?><div class="q-muted"><?php echo esc_html( $occ->name ); ?></div><?php endif; ?>
						<div class="q-svc__chips"><span class="q-rankchip q-rankchip--<?php echo esc_attr( $border ); ?>"><?php /* translators: %s: rank */ echo esc_html( sprintf( __( '%s rank', 'quest-core' ), Quest_Profiles::border_label( $border ) ) ); ?></span>
							<span class="q-sccard__lv q-num"><?php /* translators: %d: level */ echo esc_html( sprintf( __( 'LV %d', 'quest-core' ), $level ) ); ?></span>
							<?php $avail = Quest_Availability::badge( $seller ); ?><span class="q-status q-status--<?php echo esc_attr( $avail['key'] ); ?>"><?php echo esc_html( $avail['label'] ); ?></span></div>
						<div class="q-svc__aboutacts">
							<a class="q-btn q-btn--ghost q-btn--small" href="<?php echo esc_url( Quest_Profiles::profile_url( $seller ) ); ?>"><?php esc_html_e( 'View profile', 'quest-core' ); ?></a>
							<?php echo $owner ? '' : Quest_Follows::buttons( $seller ); // phpcs:ignore WordPress.Security.EscapeOutput -- built with escaping. ?>
							<?php echo Quest_Reports::button( 'service', $sid, $seller, 'q-react', true ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
						</div>
					</div>
				</div>
				<?php $bio = (string) get_the_author_meta( 'description', $seller ); ?>
				<?php if ( '' !== $bio ) : ?><p class="q-svc__bio"><?php echo esc_html( wp_trim_words( $bio, 60 ) ); ?></p><?php endif; ?>
			</section>

			<section class="q-svc__sec" id="reviews">
				<h2><?php esc_html_e( 'Reviews', 'quest-core' ); ?> <span class="q-muted"><?php echo esc_html( number_format_i18n( $score['count'] ) ); ?></span></h2>
				<?php if ( $reviews ) : ?>
					<div class="q-svc__scores">
						<div class="q-svc__overall"><b class="q-num"><?php echo (int) $score['overall']; ?></b><span class="q-muted">/100</span><span class="q-small q-muted"><?php esc_html_e( 'Overall', 'quest-core' ); ?></span></div>
						<ul class="q-svc__bars" role="list">
							<?php foreach ( Quest_Services::stats() as $key => $label ) :
								$val = (float) $score['stats'][ $key ];
								?>
								<li><span><?php echo esc_html( $label ); ?></span><span class="q-svc__bar" aria-hidden="true"><i style="inline-size: <?php echo esc_attr( (string) round( 100 * $val / Quest_Rewards::STAT_MAX ) ); ?>%"></i></span><b class="q-num"><?php echo esc_html( number_format_i18n( $val, 1 ) ); ?></b><span class="q-muted q-small">/20</span></li>
							<?php endforeach; ?>
						</ul>
					</div>
					<ul class="q-svc__reviews" role="list">
						<?php foreach ( array_reverse( $reviews, true ) as $rv_order => $r ) :
							$by  = (int) ( $r['by'] ?? 0 );
							$avg = array_sum( array_map( fn( $k ) => (int) ( $r[ $k ] ?? 0 ), array_keys( Quest_Services::stats() ) ) ) / count( Quest_Services::stats() );
							?>
							<li class="q-svc__review">
								<span class="q-svc__reviewer"><?php echo get_avatar( $by, 32 ); ?><b><?php echo esc_html( $by ? get_the_author_meta( 'display_name', $by ) : __( 'Buyer', 'quest-core' ) ); ?></b>
									<span class="q-muted q-small"><?php echo esc_html( $tiers[ $r['tier'] ?? '' ] ?? '' ); ?> · <?php /* translators: %s: time span */ echo esc_html( sprintf( __( '%s ago', 'quest-core' ), human_time_diff( (int) strtotime( ( $r['at'] ?? '' ) . ' UTC' ) ) ) ); ?></span></span>
								<span class="q-svc__reviewscore"><b class="q-num"><?php echo esc_html( number_format_i18n( $avg, 1 ) ); ?></b><span class="q-muted q-small">/20</span>
									<?php foreach ( Quest_Services::stats() as $key => $label ) : ?><span class="q-small q-muted"><?php echo esc_html( $label . ' ' . (int) ( $r[ $key ] ?? 0 ) ); ?></span><?php endforeach; ?></span>
								<?php if ( '' !== (string) ( $r['text'] ?? '' ) ) : ?><p><?php echo esc_html( $r['text'] ); ?></p><?php endif; ?>
								<?php echo Quest_Disputes::controls( 'order', (int) $rv_order, 0 ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p class="q-muted"><?php esc_html_e( 'No reviews yet. Buyers score the work after their order is complete.', 'quest-core' ); ?></p>
				<?php endif; ?>
			</section>
		</div>

		<aside class="q-svc__side">
			<div class="q-svc__buy">
				<?php $first = array_key_first( $pkgs ); ?>
				<div class="q-svc__tabs" role="tablist" aria-label="<?php esc_attr_e( 'Packages', 'quest-core' ); ?>" data-q-svc-tabs>
					<?php foreach ( $pkgs as $tier => $p ) : ?>
						<button type="button" role="tab" id="q-pt-<?php echo esc_attr( $tier ); ?>" aria-controls="q-pp-<?php echo esc_attr( $tier ); ?>" aria-selected="<?php echo $tier === $first ? 'true' : 'false'; ?>" tabindex="<?php echo $tier === $first ? '0' : '-1'; ?>"><?php echo esc_html( $tiers[ $tier ] ); ?></button>
					<?php endforeach; ?>
				</div>
				<?php foreach ( $pkgs as $tier => $p ) : ?>
					<div class="q-svc__pkg" role="tabpanel" id="q-pp-<?php echo esc_attr( $tier ); ?>" aria-labelledby="q-pt-<?php echo esc_attr( $tier ); ?>"<?php echo $tier === $first ? '' : ' hidden'; ?>>
						<div class="q-svc__pkghead"><b><?php echo esc_html( $p['name'] ); ?></b><span class="q-svc__pkgprice q-num"><?php echo esc_html( Quest_Services::price( (int) $p['price'] ) ); ?></span></div>
						<p><?php echo esc_html( $p['desc'] ); ?></p>
						<ul class="q-svc__pkgfacts" role="list">
							<li><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><?php echo esc_html( Quest_Services::days_label( (int) $p['days'] ) ); ?></li>
							<li><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 5v6h-6"/></svg><?php echo esc_html( Quest_Services::revisions_label( (int) $p['revisions'] ) ); ?></li>
						</ul>
						<?php if ( $buyable ) : ?>
							<form method="post">
								<?php wp_nonce_field( 'quest_order_place', '_quest_nonce' ); ?>
								<input type="hidden" name="quest_action" value="order_place">
								<input type="hidden" name="service_id" value="<?php echo (int) $sid; ?>">
								<input type="hidden" name="tier" value="<?php echo esc_attr( $tier ); ?>">
								<button class="q-btn q-svc__continue" type="submit"><?php esc_html_e( 'Continue', 'quest-core' ); ?> <span aria-hidden="true"><?php echo esc_html( Quest_I18n::arrow() ); ?></span></button>
							</form>
						<?php elseif ( ! $viewer ) : ?>
							<a class="q-btn q-svc__continue" href="<?php echo esc_url( $login ); ?>"><?php esc_html_e( 'Log in to order', 'quest-core' ); ?></a>
						<?php elseif ( $owner ) : ?>
							<p class="q-small q-muted"><?php esc_html_e( 'Buyers see an order button here.', 'quest-core' ); ?></p>
						<?php elseif ( ! $live ) : ?>
							<p class="q-small q-muted"><?php esc_html_e( 'This service is paused.', 'quest-core' ); ?></p>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
				<p class="q-svc__safe q-small q-muted"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 3l8 3v6c0 4.5-3.4 8-8 9-4.6-1-8-4.5-8-9V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/></svg><?php esc_html_e( 'Quest holds your payment until you accept the delivery.', 'quest-core' ); ?></p>
			</div>
		</aside>
	</div>
</div>
<?php
get_footer();
