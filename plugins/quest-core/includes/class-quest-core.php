<?php
/**
 * Main plugin class: loads translations and modules, and runs the
 * install routine on activation and whenever the plugin version changes.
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
		add_action( 'init', array( $this, 'load_textdomain' ), 1 );
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 20 );

		Quest_I18n::init(); // First: everything after it speaks the reader's language.
		Quest_Specialties::init();
		Quest_Accounts::init();
		Quest_Portfolio::init();
		Quest_Profiles::init();
		Quest_Files::init();
		Quest_Finances::init();
		Quest_Feed::init();
		Quest_Shares::init();
		Quest_Solo::init();
		Quest_Showcase::init();
		Quest_Services::init();
		Quest_Orders::init();
		Quest_Order_Problems::init();
		Quest_Members::init();
		Quest_Companies::init();
		Quest_Quests::init();
		Quest_Coop_Reviews::init();
		Quest_Disputes::init();
		Quest_Trades::init();
		Quest_Pitches::init();
		Quest_Changes::init();
		Quest_Follows::init();
		Quest_Messages::init();
		Quest_Notify::init();
		Quest_Mail::init();
		Quest_Matches::init();
		Quest_Confirm::init();
		Quest_Tutorial::init();
		Quest_Badges::init();
		Quest_Leaderboards::init();
		Quest_XP::init();
		Quest_Audience::init();
		Quest_Social_Links::init();
		Quest_Copilot::init();
		Quest_Coins::init();
		Quest_Coin_Guard::init();
		Quest_Boosts::init();
		Quest_Sanctions::init();
		Quest_Appeals::init();
		Quest_Closing::init();
		Quest_Reports::init();
		Quest_Bugs::init();
		Quest_Desk::init();
		Quest_Records::init();
		Quest_Read_Log::init();
		Quest_Legal::init();
	}

	public function load_textdomain(): void {
		load_plugin_textdomain( 'quest-core', false, dirname( plugin_basename( QUEST_CORE_FILE ) ) . '/languages' );
	}

	/** Everything that sets up data: safe to run more than once. */
	public static function install(): void {
		Quest_Roles::add_roles();
		Quest_Specialties::seed();
		Quest_Accounts::create_pages();
		Quest_Availability::install();
		Quest_Portfolio::register();
		Quest_Profiles::rewrite();
		Quest_Files::install();
		Quest_Finances::install();
		Quest_Finances::rewrite();
		Quest_Solo::rewrite();
		Quest_Showcase::rewrite();
		Quest_Services::register();
		Quest_Services::rewrite();
		Quest_Orders::register();
		Quest_Orders::rewrite();
		Quest_Showcase::backfill();
		Quest_Members::rewrite();
		Quest_Quests::rewrite();
		Quest_Feed::rewrite();
		Quest_Leaderboards::rewrite();
		Quest_Badges::install();
		Quest_Quests::backfill_open_roles();
		Quest_Messages::install();
		Quest_Notify::install();
		Quest_Notify::rewrite();
		Quest_XP::install();
		Quest_Disputes::install();
		Quest_Copilot::install();
		Quest_Coins::rewrite();
		Quest_Boosts::install();
		Quest_Sanctions::install();
		Quest_Appeals::install();
		Quest_Reports::install();
		Quest_Bugs::install();
		Quest_Read_Log::install();
		Quest_Legal::rewrite();
		Quest_Social_Links::rewrite();
		Quest_Social_Links::install();
		if ( ! wp_next_scheduled( 'quest_language_packs' ) ) {
			wp_schedule_single_event( time() + 10, 'quest_language_packs' ); // WordPress' own French and Arabic files.
		}
		flush_rewrite_rules( false );
		update_option( 'quest_core_version', QUEST_CORE_VERSION );
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'quest_core_version' ) !== QUEST_CORE_VERSION ) {
			self::install();
		}
	}

	public static function activate(): void {
		self::install();
	}

	public static function deactivate(): void {
		// Roles and data are kept on deactivation so nothing is lost.
		wp_clear_scheduled_hook( 'quest_daily' );
		wp_clear_scheduled_hook( Quest_Mail::HOOK );
		wp_clear_scheduled_hook( Quest_Matches::REMIND_HOOK );
		wp_clear_scheduled_hook( Quest_Social_Links::HOOK );
	}
}
