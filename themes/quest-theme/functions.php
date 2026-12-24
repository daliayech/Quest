<?php
/**
 * Quest theme setup.
 */

defined( 'ABSPATH' ) || exit;

define( 'QUEST_THEME_VERSION', '0.70.0' );

/**
 * Is this the real home page? Quest's own pages (/quests/, /showcase/, /finances/…) are built from
 * custom addresses that WordPress also reports as the "front page", so we compare the address too.
 */
function quest_is_home(): bool {
	if ( ! is_front_page() ) {
		return false;
	}
	$home = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
	$path = trailingslashit( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/', PHP_URL_PATH ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	return $home === $path;
}

add_action( 'after_setup_theme', function () {
	load_theme_textdomain( 'quest-theme', get_template_directory() . '/languages' );

	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
	add_theme_support( 'buddypress' );

	register_nav_menus( array(
		'primary' => __( 'Main menu', 'quest-theme' ),
	) );
} );

// Let the browser connect to Google Fonts early.
add_filter( 'wp_resource_hints', function ( $urls, $relation ) {
	if ( 'preconnect' === $relation ) {
		$urls[] = 'https://fonts.googleapis.com';
		$urls[] = array( 'href' => 'https://fonts.gstatic.com', 'crossorigin' => 'anonymous' );
	}
	return $urls;
}, 10, 2 );

add_action( 'wp_enqueue_scripts', function () {
	$uri = get_template_directory_uri();

	// main.css uses logical properties (margin-inline-start, etc.),
	// so the layout flips by itself for Arabic (right to left).
	// Fonts: Saira Semi Expanded (headings), Saira (text), JetBrains Mono (numbers).
	// Readex Pro and IBM Plex Sans Arabic cover Arabic letters, which the Latin fonts don't have.
	wp_enqueue_style(
		'quest-fonts',
		'https://fonts.googleapis.com/css2?family=Saira+Semi+Expanded:wght@500;600;700;800;900&family=Saira:wght@400;500;600;700&family=JetBrains+Mono:wght@500;700&family=Readex+Pro:wght@400;600;700&family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap',
		array(),
		null
	);
	wp_enqueue_style( 'quest-main', $uri . '/assets/css/main.css', array( 'quest-fonts' ), QUEST_THEME_VERSION );
	wp_enqueue_script( 'quest-main', $uri . '/assets/js/main.js', array(), QUEST_THEME_VERSION, array( 'in_footer' => true ) );
	wp_localize_script( 'quest-main', 'QuestText', array(
		'chat'   => __( 'Chat', 'quest-theme' ),
		'remove' => __( 'Remove', 'quest-theme' ),
	) );
	// Profile motion (shader banner, sticky tab bar, count-ups, letter reveals). Only profile pages have its hooks.
	wp_enqueue_script( 'quest-fx', $uri . '/assets/js/fx.js', array(), QUEST_THEME_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	// Home page: the 3D logo hologram (CSS 3D layers + a WebGL light beam) and the scroll motion.
	if ( quest_is_home() ) {
		wp_enqueue_script( 'quest-home', $uri . '/assets/js/home.js', array(), QUEST_THEME_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}
} );

// Home page: wide layout (like the Showcase) and its own body class.
add_filter( 'body_class', function ( $classes ) {
	if ( quest_is_home() ) {
		$classes[] = 'q-wide';
		$classes[] = 'q-homepage';
	}
	return $classes;
} );
