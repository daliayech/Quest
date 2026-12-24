<?php
/**
 * Edit profile → Audience: connect YouTube, Instagram, TikTok or Twitch. Vars: $uid, $nonce.
 * Shows only the platforms staff switched on, and those the member already connected.
 */
defined( 'ABSPATH' ) || exit;

$q_links = Quest_Social_Links::links( $uid );
$q_plats = array_filter( Quest_Social_Links::platforms(), fn( $slug ) => isset( $q_links[ $slug ] ) || Quest_Social_Links::is_on( $slug ), ARRAY_FILTER_USE_KEY );
if ( ! $q_plats ) {
	return;
}
$q_url  = esc_url( Quest_Profiles::edit_url() );
$q_form = fn( string $action, string $slug, string $text, string $class = '' ) => '<form method="post" action="' . $q_url . '">' . $nonce( $action ) . '<input type="hidden" name="platform" value="' . esc_attr( $slug ) . '"><button class="q-btn q-btn--small ' . esc_attr( $class ) . '" type="submit">' . esc_html( $text ) . '</button></form>';
?>
<div class="q-social-links">
	<h3><?php esc_html_e( 'Connect your accounts', 'quest-core' ); ?></h3>
	<p class="q-muted"><?php esc_html_e( 'Your numbers fill in by themselves, update every day and show on your profile right away, with no screenshots and no review. Quest can only read them. It can’t post or change anything.', 'quest-core' ); ?></p>
	<ul class="q-social-links__list">
		<?php foreach ( $q_plats as $slug => $p ) :
			$l  = $q_links[ $slug ] ?? null;
			$ok = $l && 'ok' === $l['state'];
			?>
			<li class="q-social-link<?php echo $ok ? ' is-on' : ''; ?>">
				<span class="q-social-link__icon"><?php echo Quest_Socials::icon( $slug, 22 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				<div class="q-social-link__text">
					<strong><?php echo esc_html( $p['label'] ); ?><?php if ( $ok ) : ?> <span class="q-muted">@<?php echo esc_html( $l['handle'] ); ?></span><?php endif; ?></strong>
					<?php if ( $ok ) : ?>
						<span class="q-social-link__state"><?php
							/* translators: %s: time, e.g. 3 hours */
							echo esc_html( sprintf( __( 'Connected. Updated %s ago.', 'quest-core' ), human_time_diff( $l['synced'] ) ) );
						?></span>
						<?php if ( $l['failed'] ) : ?>
							<span class="q-social-link__warn"><?php esc_html_e( 'The last update didn’t work. Quest tries again by itself.', 'quest-core' ); ?></span>
						<?php endif; ?>
						<?php if ( 'youtube' === $slug && ! Quest_Social_Links::youtube_full() && ( $l['data']['watch'] || $l['data']['countries'] || $l['data']['ages'] ) ) : ?>
							<details class="q-social-link__private">
								<summary><?php esc_html_e( 'Only you see: watch time, countries, ages', 'quest-core' ); ?></summary>
								<ul>
									<?php if ( $l['data']['watch'] ) : ?><li><?php esc_html_e( 'Avg watch time', 'quest-core' ); ?>: <?php echo esc_html( Quest_Audience::watch( $l['data']['watch'] ) ); ?></li><?php endif; ?>
									<?php if ( $l['data']['countries'] ) : ?><li><?php esc_html_e( 'Top countries', 'quest-core' ); ?>: <?php echo esc_html( implode( ', ', array_map( fn( $c ) => Quest_Social_Links::country( $c['code'] ) . ' ' . $c['pct'] . '%', $l['data']['countries'] ) ) ); ?></li><?php endif; ?>
									<?php if ( $l['data']['ages'] ) : ?><li><?php esc_html_e( 'Age ranges', 'quest-core' ); ?>: <?php echo esc_html( implode( ', ', array_map( fn( $k, $v ) => "$k $v%", array_keys( $l['data']['ages'] ), $l['data']['ages'] ) ) ); ?></li><?php endif; ?>
								</ul>
								<p class="q-muted"><?php esc_html_e( 'YouTube doesn’t let Quest show these to others. To put them on your profile, type them below and add a screenshot.', 'quest-core' ); ?></p>
							</details>
						<?php endif; ?>
					<?php elseif ( $l ) : ?>
						<span class="q-social-link__warn"><?php esc_html_e( 'The access ended, so these numbers no longer show. Connect again to bring them back.', 'quest-core' ); ?></span>
					<?php else : ?>
						<span class="q-muted"><?php echo esc_html( $p['gives'] ); ?></span>
					<?php endif; ?>
				</div>
				<div class="q-social-link__actions">
					<?php
					// phpcs:disable WordPress.Security.EscapeOutput -- built escaped above.
					if ( $ok ) {
						echo $q_form( 'social_sync', $slug, __( 'Update now', 'quest-core' ), 'q-btn--ghost' );
					} elseif ( Quest_Social_Links::is_on( $slug ) ) {
						echo $q_form( 'social_connect', $slug, $l ? __( 'Connect again', 'quest-core' ) : __( 'Connect', 'quest-core' ) );
					}
					if ( $l ) {
						echo $q_form( 'social_disconnect', $slug, __( 'Disconnect', 'quest-core' ), 'q-btn--ghost' );
					}
					// phpcs:enable
					?>
				</div>
			</li>
		<?php endforeach; ?>
	</ul>
	<p class="q-muted q-small">
		<?php
		if ( isset( $q_plats['youtube'] ) ) {
			echo wp_kses(
				sprintf(
					/* translators: 1: YouTube Terms of Service link, 2: Google Privacy Policy link, 3: link to the Google account page */
					__( 'YouTube numbers come from YouTube API Services. By connecting it you accept the %1$s and the %2$s. You can also remove Quest in %3$s.', 'quest-core' ),
					'<a href="https://www.youtube.com/t/terms" target="_blank" rel="noopener">' . esc_html__( 'YouTube Terms of Service', 'quest-core' ) . '</a>',
					'<a href="https://policies.google.com/privacy" target="_blank" rel="noopener">' . esc_html__( 'Google Privacy Policy', 'quest-core' ) . '</a>',
					'<a href="https://myaccount.google.com/connections" target="_blank" rel="noopener">' . esc_html__( 'your Google account', 'quest-core' ) . '</a>'
				),
				array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ) )
			) . ' ';
		}
		esc_html_e( 'Disconnecting deletes the numbers Quest read from that account.', 'quest-core' );
		?>
	</p>
	<h3><?php esc_html_e( 'Other platforms, by hand', 'quest-core' ); ?></h3>
</div>
