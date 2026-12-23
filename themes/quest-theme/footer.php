<?php defined( 'ABSPATH' ) || exit; ?>
</main>
<footer class="q-footer">
	<p>&copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?></p>
	<?php if ( class_exists( 'Quest_I18n' ) ) : ?>
		<nav aria-label="<?php esc_attr_e( 'Language', 'quest-theme' ); ?>"><?php echo Quest_I18n::menu(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></nav>
	<?php endif; ?>
</footer>
<?php wp_footer(); ?>
</body>
</html>
