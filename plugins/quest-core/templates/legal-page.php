<?php
/**
 * A legal page. Vars: $page, $title, $html (escaped in Quest_Legal::inline()).
 */
defined( 'ABSPATH' ) || exit;

get_header();
?>
<article class="q-legal">
	<nav class="q-legal__tabs" aria-label="<?php esc_attr_e( 'Legal pages', 'quest-core' ); ?>">
		<?php foreach ( Quest_Legal::pages() as $q_key => $q_label ) : ?>
			<a class="q-btn q-btn--small<?php echo $q_key === $page ? '' : ' q-btn--ghost'; ?>" href="<?php echo esc_url( Quest_Legal::url( $q_key ) ); ?>"<?php echo $q_key === $page ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $q_label ); ?></a>
		<?php endforeach; ?>
	</nav>
	<h1><?php echo esc_html( $title ); ?></h1>
	<p class="q-muted"><?php
		/* translators: %s: date */
		echo esc_html( sprintf( __( 'Last updated: %s', 'quest-core' ), wp_date( get_option( 'date_format' ), (int) strtotime( Quest_Legal::UPDATED . ' 12:00 UTC' ) ) ) );
	?></p>
	<?php if ( ! Quest_Legal::is_final() ) : ?>
		<p class="q-legal__draft"><b><?php esc_html_e( 'Draft.', 'quest-core' ); ?></b> <?php esc_html_e( 'This page is not final yet. Details in brackets are still missing.', 'quest-core' ); ?></p>
	<?php endif; ?>
	<?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in Quest_Legal::inline(). ?>
</article>
<?php
get_footer();
