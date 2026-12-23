<?php
/**
 * The page behind the link in the "Confirm your email" email, and what a member who hasn't confirmed
 * sees when they send a form that has to wait. On its own, without the site header, like the
 * "Stop these emails" page: the reader may be signed out.
 * Vars: $state (ask, done, old, bad, wait), $name (the account's name), $next (where Continue goes).
 */
defined( 'ABSPATH' ) || exit;

$q_title = array(
	'ask'  => __( 'Confirm your email address', 'quest-core' ),
	'done' => __( 'Your email is confirmed', 'quest-core' ),
	'old'  => __( 'This link has expired', 'quest-core' ),
	'bad'  => __( 'This link doesn’t work', 'quest-core' ),
	'wait' => __( 'Confirm your email first', 'quest-core' ),
)[ $state ];
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title><?php echo esc_html( $q_title . ' · Quest' ); ?></title>
	<script>try { if ( 'dark' === localStorage.getItem( 'quest-theme' ) ) { document.documentElement.setAttribute( 'data-theme', 'dark' ); } } catch ( e ) {}</script>
	<?php
	do_action( 'wp_enqueue_scripts' );
	wp_print_styles( array( 'quest-main' ) );
	?>
</head>
<body class="q-suspended">
	<main class="q-panel">
		<h1><?php echo esc_html( $q_title ); ?></h1>
		<?php if ( 'ask' === $state ) : ?>
			<p><?php
				/* translators: %s: name of the account */
				echo esc_html( sprintf( __( 'This is for the Quest account “%s”. If you didn’t create it, close this page and nothing happens.', 'quest-core' ), $name ) );
			?></p>
			<form method="post"><button class="q-btn" type="submit"><?php esc_html_e( 'Confirm my email', 'quest-core' ); ?></button></form>
		<?php elseif ( 'done' === $state ) : ?>
			<p><?php esc_html_e( 'Everything on Quest is open to you now.', 'quest-core' ); ?></p>
			<p><a class="q-btn" href="<?php echo esc_url( $next ); ?>"><?php esc_html_e( 'Continue to Quest', 'quest-core' ); ?></a></p>
		<?php elseif ( 'wait' === $state ) : ?>
			<p><?php esc_html_e( 'Nothing was sent. Open the link in the email we sent you, then go back and try again.', 'quest-core' ); ?></p>
			<p><a class="q-btn" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Go to the home page', 'quest-core' ); ?></a></p>
			<p class="q-muted"><?php esc_html_e( 'You can ask for a new email, or correct your address, in the bar at the top of every page.', 'quest-core' ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'Log in and choose “Send it again” in the bar at the top of the page.', 'quest-core' ); ?></p>
			<p><a class="q-btn" href="<?php echo esc_url( $next ); ?>"><?php esc_html_e( 'Continue to Quest', 'quest-core' ); ?></a></p>
		<?php endif; ?>
	</main>
</body>
</html>
