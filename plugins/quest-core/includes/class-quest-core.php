<?php
/**
 * Main plugin class: loads translations and modules.
 *
 * Each feature from the spec (quests, trades, reviews, XP, coins, search...)
 * is added later as its own module in /includes and registered here.
 */

defined( 'ABSPATH' ) || exit;

final class Quest_Core {

	private static ?Quest_Core $instance = null;

	public static function instance(): Quest_Core {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ) );
	}

	public function load_textdomain(): void {
		load_plugin_textdomain( 'quest-core', false, dirname( plugin_basename( QUEST_CORE_FILE ) ) . '/languages' );
	}

	public static function activate(): void {
		Quest_Roles::add_roles();
		update_option( 'quest_core_version', QUEST_CORE_VERSION );
	}

	public static function deactivate(): void {
		// Roles and data are kept on deactivation so nothing is lost.
	}
}
