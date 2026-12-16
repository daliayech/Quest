<?php
/**
 * A website shown inside the profile, in a browser-style window.
 * Vars: $site (from Quest_Site_Preview::get), $site_size ('big' = live and scrollable, 'card' = small live thumbnail).
 * Clicking the address bar, the button or a small card opens the real website in a new tab.
 */
defined( 'ABSPATH' ) || exit;

if ( empty( $site['url'] ) ) {
	return;
}
$site_size = $site_size ?? 'card';
$live      = ! empty( $site['embeddable'] );
?>
<div class="q-site q-site--<?php echo esc_attr( $site_size ); ?><?php echo $live ? ' is-live' : ' is-card'; ?>">
	<div class="q-site__bar">
		<span class="q-site__dots" aria-hidden="true"><i></i><i></i><i></i></span>
		<a class="q-site__address" href="<?php echo esc_url( $site['url'] ); ?>" target="_blank" rel="noopener nofollow">
			<?php if ( ! empty( $site['icon'] ) ) : ?><img src="<?php echo esc_url( $site['icon'] ); ?>" alt="" width="16" height="16" loading="lazy" onerror="this.remove()"><?php endif; ?>
			<span><?php echo esc_html( $site['host'] ); ?></span>
		</a>
		<a class="q-site__visit" href="<?php echo esc_url( $site['url'] ); ?>" target="_blank" rel="noopener nofollow"><?php esc_html_e( 'Visit website', 'quest-core' ); ?> <span aria-hidden="true">↗</span></a>
	</div>

	<?php if ( $live ) : ?>
		<div class="q-site__view">
			<iframe src="<?php echo esc_url( $site['url'] ); ?>" title="<?php echo esc_attr( $site['title'] ?: $site['host'] ); ?>" loading="lazy" referrerpolicy="no-referrer"
				sandbox="allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-forms"></iframe>
			<?php if ( 'card' === $site_size ) : ?>
				<a class="q-site__cover" href="<?php echo esc_url( $site['url'] ); ?>" target="_blank" rel="noopener nofollow" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: website */ __( 'Open %s', 'quest-core' ), $site['host'] ) ); ?>"></a>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<a class="q-site__preview" href="<?php echo esc_url( $site['url'] ); ?>" target="_blank" rel="noopener nofollow">
			<?php if ( ! empty( $site['image'] ) ) : ?>
				<img class="q-site__image" src="<?php echo esc_url( $site['image'] ); ?>" alt="" loading="lazy">
			<?php else : ?>
				<span class="q-site__placeholder" aria-hidden="true"><?php echo esc_html( mb_strtoupper( mb_substr( $site['host'], 0, 1 ) ) ); ?></span>
			<?php endif; ?>
			<span class="q-site__text">
				<strong><?php echo esc_html( $site['title'] ?: $site['host'] ); ?></strong>
				<?php if ( ! empty( $site['description'] ) ) : ?><span class="q-muted q-small"><?php echo esc_html( $site['description'] ); ?></span><?php endif; ?>
				<span class="q-site__hint q-small"><?php esc_html_e( 'This site can only be opened on its own page. Click to visit.', 'quest-core' ); ?></span>
			</span>
		</a>
	<?php endif; ?>
</div>
