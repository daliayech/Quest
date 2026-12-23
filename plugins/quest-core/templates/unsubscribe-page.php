<?php
/**
 * The page behind "Stop these emails". On its own, without the site header: the reader may be signed out.
 * Vars: $state (ask, done, back, bad), $undo (the groups that were already off).
 */
defined( 'ABSPATH' ) || exit;

$q_title = array(
	'ask'  => __( 'Stop Quest emails?', 'quest-core' ),
	'done' => __( 'Quest emails are off', 'quest-core' ),
	'back' => __( 'Quest emails are back on', 'quest-core' ),
	'bad'  => __( 'This link doesn’t work', 'quest-core' ),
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
			<p><?php esc_html_e( 'You will no longer get any notification or reminder by email. Password resets still work.', 'quest-core' ); ?></p>
			<form method="post"><button class="q-btn" type="submit"><?php esc_html_e( 'Stop these emails', 'quest-core' ); ?></button></form>
		<?php elseif ( 'done' === $state ) : ?>
			<p><?php esc_html_e( 'You will still see your alerts under the bell on Quest.', 'quest-core' ); ?></p>
			<form method="post"><button class="q-btn q-btn--ghost" type="submit" name="undo" value="<?php echo esc_attr( $undo ); ?>"><?php esc_html_e( 'Turn them back on', 'quest-core' ); ?></button></form>
		<?php elseif ( 'back' === $state ) : ?>
			<p><?php esc_html_e( 'You get the same emails as before.', 'quest-core' ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'Use the link in your latest Quest email, or log in and open Edit profile, then Notifications.', 'quest-core' ); ?></p>
		<?php endif; ?>
		<?php if ( 'ask' !== $state ) : ?>
			<p><a href="<?php echo esc_url( Quest_Notify::url( array( 'settings' => 1 ) ) ); ?>"><?php esc_html_e( 'Choose which emails you get', 'quest-core' ); ?></a></p>
		<?php endif; ?>
	</main>
</body>
</html>
