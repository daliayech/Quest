<?php defined( 'ABSPATH' ) || exit; ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<header class="q-header">
	<a class="q-logo" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php bloginfo( 'name' ); ?></a>
	<?php
	wp_nav_menu( array(
		'theme_location' => 'primary',
		'container'      => 'nav',
		'container_class'=> 'q-nav',
		'fallback_cb'    => false,
	) );
	?>
	<div class="q-account">
		<?php if ( is_user_logged_in() ) : ?>
			<span class="q-account__name"><?php echo esc_html( wp_get_current_user()->display_name ); ?></span>
			<a class="q-btn q-btn--ghost" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Log out', 'quest-theme' ); ?></a>
		<?php else : ?>
			<a class="q-btn q-btn--ghost" href="<?php echo esc_url( home_url( '/login/' ) ); ?>"><?php esc_html_e( 'Log in', 'quest-theme' ); ?></a>
			<a class="q-btn" href="<?php echo esc_url( home_url( '/join/' ) ); ?>"><?php esc_html_e( 'Join', 'quest-theme' ); ?></a>
		<?php endif; ?>
	</div>
</header>
<main class="q-main">
