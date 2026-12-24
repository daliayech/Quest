<?php
/**
 * What a suspended member sees instead of every page: the reason, the end date, the appeal and Log out.
 * On its own, without the site header, because nothing in the header works for them.
 * Vars: $s { until, reason, at }, $appeal and $form (see partials/appeal.php).
 */
defined( 'ABSPATH' ) || exit;
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title><?php echo esc_html( __( 'Account suspended', 'quest-core' ) . ' · ' . get_bloginfo( 'name' ) ); ?></title>
	<script>try { if ( 'dark' === localStorage.getItem( 'quest-theme' ) ) { document.documentElement.setAttribute( 'data-theme', 'dark' ); } } catch ( e ) {}</script>
	<?php
	do_action( 'wp_enqueue_scripts' );
	wp_print_styles( array( 'quest-main' ) );
	?>
</head>
<body class="q-suspended">
	<main class="q-panel">
		<h1><?php esc_html_e( 'Your account is suspended', 'quest-core' ); ?></h1>
		<p><?php
			echo (int) $s['until']
				/* translators: %s: "until 3 January 2027, 14:00" */
				? esc_html( sprintf( __( 'You can use Quest again after the suspension ends. It lasts %s.', 'quest-core' ), Quest_Sanctions::until_text( $s ) ) )
				: esc_html__( 'You can’t use Quest until the Quest team lifts the suspension.', 'quest-core' );
		?></p>
		<h2><?php esc_html_e( 'Reason', 'quest-core' ); ?></h2>
		<blockquote><?php echo nl2br( esc_html( (string) $s['reason'] ) ); ?></blockquote>
		<p class="q-muted"><?php esc_html_e( 'Until then, others can’t find your profile, posts, services or open quests. Nothing is deleted.', 'quest-core' ); ?></p>
		<?php include QUEST_CORE_DIR . 'templates/partials/appeal.php'; ?>
		<p class="q-suspended__out"><a class="q-btn q-btn--ghost" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Log out', 'quest-core' ); ?></a></p>
	</main>
</body>
</html>
