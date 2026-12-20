<?php
/**
 * Contact details under a bio: phone and email a creator or company chose to show.
 * Signed-in accounts only; visitors without an account get a sign-in hint.
 * Expects: $member_id, $is_owner.
 */

defined( 'ABSPATH' ) || exit;

$q_contact = Quest_Profiles::contact( (int) $member_id );
$q_socials = Quest_Socials::get( (int) $member_id );
$q_sites   = Quest_Profiles::links( (int) $member_id );
$q_reach   = '' !== $q_contact['phone'] || '' !== $q_contact['email'];
if ( ! $q_reach && ! $q_socials && ! $q_sites ) {
	if ( ! empty( $is_owner ) ) {
		echo '<p class="q-contact q-muted q-small"><a href="' . esc_url( Quest_Profiles::edit_url() ) . '">' . esc_html__( 'Add your social media, websites or contact details', 'quest-core' ) . '</a></p>';
	}
	return;
}
?>
<?php if ( $q_socials || $q_sites ) : ?>
	<div class="q-links2">
		<?php if ( $q_socials ) : ?>
			<ul class="q-socials" aria-label="<?php esc_attr_e( 'Social media', 'quest-core' ); ?>">
				<?php foreach ( $q_socials as $slug => $url ) : $p = Quest_Socials::platforms()[ $slug ]; ?>
					<li><a class="q-social q-social--<?php echo esc_attr( $slug ); ?>" href="<?php echo esc_url( $url ); ?>" rel="nofollow noopener me" target="_blank" title="<?php echo esc_attr( $p[0] . ' · ' . Quest_Socials::handle( $slug, $url ) ); ?>"><?php echo Quest_Socials::icon( $slug, 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span class="screen-reader-text"><?php echo esc_html( $p[0] . ': ' . Quest_Socials::handle( $slug, $url ) ); ?></span></a></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php if ( $q_sites ) : ?>
			<ul class="q-sites" aria-label="<?php esc_attr_e( 'Websites', 'quest-core' ); ?>">
				<?php foreach ( $q_sites as $site ) : ?>
					<li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/></svg><a href="<?php echo esc_url( $site['url'] ); ?>" rel="nofollow noopener me" target="_blank"><?php echo esc_html( $site['label'] ); ?></a><span class="q-sites__host q-muted q-small" dir="ltr"><?php echo esc_html( preg_replace( '#^www\.#', '', (string) wp_parse_url( $site['url'], PHP_URL_HOST ) ) ); ?></span></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
<?php endif; ?>
<?php if ( ! $q_reach ) {
	return;
} ?>
<?php if ( is_user_logged_in() ) : ?>
	<ul class="q-contact" aria-label="<?php esc_attr_e( 'Contact', 'quest-core' ); ?>">
		<?php if ( '' !== $q_contact['phone'] ) : ?>
			<li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/></svg><span class="screen-reader-text"><?php esc_html_e( 'Phone:', 'quest-core' ); ?> </span><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $q_contact['phone'] ) ); ?>" dir="ltr"><?php echo esc_html( $q_contact['phone'] ); ?></a></li>
		<?php endif; ?>
		<?php if ( '' !== $q_contact['email'] ) : ?>
			<li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg><span class="screen-reader-text"><?php esc_html_e( 'Email:', 'quest-core' ); ?> </span><a href="mailto:<?php echo esc_attr( antispambot( $q_contact['email'] ) ); ?>" dir="ltr"><?php echo esc_html( antispambot( $q_contact['email'] ) ); ?></a></li>
		<?php endif; ?>
	</ul>
<?php else : ?>
	<p class="q-contact q-muted q-small"><a href="<?php echo esc_url( Quest_Accounts::url( 'login' ) ); ?>"><?php esc_html_e( 'Log in to see contact details', 'quest-core' ); ?></a></p>
<?php endif; ?>
