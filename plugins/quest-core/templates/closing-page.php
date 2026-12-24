<?php
/**
 * What a member sees when they sign in while their account is closing: keep it, or log out.
 * On its own, without the site header, like the suspended page. Vars: $date.
 */
defined( 'ABSPATH' ) || exit;
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title><?php echo esc_html( __( 'Account closing', 'quest-core' ) . ' · ' . get_bloginfo( 'name' ) ); ?></title>
	<script>try { if ( 'dark' === localStorage.getItem( 'quest-theme' ) ) { document.documentElement.setAttribute( 'data-theme', 'dark' ); } } catch ( e ) {}</script>
	<?php
	do_action( 'wp_enqueue_scripts' );
	wp_print_styles( array( 'quest-main' ) );
	?>
</head>
<body class="q-suspended">
	<main class="q-panel">
		<h1><?php esc_html_e( 'Your account is closing', 'quest-core' ); ?></h1>
		<p><?php /* translators: %s: date */ echo esc_html( sprintf( __( 'On %s we delete your profile, posts, services and files. Until then you can keep your account, and everything comes back as it was.', 'quest-core' ), $date ) ); ?></p>
		<p class="q-muted"><?php esc_html_e( 'Offers, snipes and unpaid orders that were waiting are already closed, and stay closed.', 'quest-core' ); ?></p>
		<div class="q-suspended__row">
			<form method="post">
				<?php wp_nonce_field( 'quest_account_keep', '_quest_nonce' ); ?>
				<input type="hidden" name="quest_action" value="account_keep">
				<button class="q-btn" type="submit"><?php esc_html_e( 'Keep my account', 'quest-core' ); ?></button>
			</form>
			<a class="q-btn q-btn--ghost" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Log out', 'quest-core' ); ?></a>
		</div>
	</main>
</body>
</html>
