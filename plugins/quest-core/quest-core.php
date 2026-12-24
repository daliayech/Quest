<?php
/**
 * Plugin Name:       Quest Core
 * Description:       Quests, trades, reviews, XP, levels, coins and search for the Quest platform.
 * Version:           0.66.0
 * Requires at least: 6.5
 * Requires PHP:      8.2
 * Author:            Quest
 * Text Domain:       quest-core
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'QUEST_CORE_VERSION', '0.66.0' );
define( 'QUEST_CORE_FILE', __FILE__ );
define( 'QUEST_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'QUEST_CORE_URL', plugin_dir_url( __FILE__ ) );

require_once QUEST_CORE_DIR . 'includes/class-quest-roles.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-specialties.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-accounts.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-availability.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-portfolio.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-site-preview.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-rewards.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-xp.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-badge-art.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-badges.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-leaderboards.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-profiles.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-files.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-finances.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-feed.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-shares.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-solo.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-showcase.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-services.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-orders.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-order-problems.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-members.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-companies.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-quests.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-coop-reviews.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-disputes.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-trades.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-pitches.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-socials.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-changes.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-follows.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-messages.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-notify.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-mail.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-matches.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-confirm.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-tutorial.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-audience.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-social-links.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-copilot-ai.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-copilot.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-coins.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-coin-guard.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-boosts.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-sanctions.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-appeals.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-closing.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-reports.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-bugs.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-desk.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-records.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-read-log.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-i18n.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-legal.php';
require_once QUEST_CORE_DIR . 'includes/class-quest-core.php';

register_activation_hook( __FILE__, array( 'Quest_Core', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Quest_Core', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Quest_Core', 'instance' ) );
