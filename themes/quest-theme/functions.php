<?php
/**
 * Quest theme setup.
 */

defined( 'ABSPATH' ) || exit;

define( 'QUEST_THEME_VERSION', '0.5.10' );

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

add_action( 'wp_enqueue_scripts', function () {
	$uri = get_template_directory_uri();

	// main.css uses logical properties (margin-inline-start, etc.),
	// so the layout flips by itself for Arabic (right to left).
	wp_enqueue_style( 'quest-main', $uri . '/assets/css/main.css', array(), QUEST_THEME_VERSION );
	wp_enqueue_script( 'quest-main', $uri . '/assets/js/main.js', array(), QUEST_THEME_VERSION, array( 'in_footer' => true ) );
} );
