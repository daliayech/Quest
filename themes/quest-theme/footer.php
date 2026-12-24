<?php defined( 'ABSPATH' ) || exit; ?>
</main>
<footer class="q-footer">
	<p>&copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?></p>
	<?php if ( class_exists( 'Quest_Legal' ) ) : ?>
		<nav class="q-footer__legal" aria-label="<?php esc_attr_e( 'Legal', 'quest-theme' ); ?>">
			<?php foreach ( Quest_Legal::pages() as $q_page => $q_title ) : ?>
				<a href="<?php echo esc_url( Quest_Legal::url( $q_page ) ); ?>"><?php echo esc_html( $q_title ); ?></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
	<?php if ( class_exists( 'Quest_I18n' ) ) : ?>
		<nav aria-label="<?php esc_attr_e( 'Language', 'quest-theme' ); ?>"><?php echo Quest_I18n::menu(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></nav>
	<?php endif; ?>
</footer>
<?php wp_footer(); ?>
</body>
</html>
