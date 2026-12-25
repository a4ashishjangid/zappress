<?php
/**
 * Plugin Name:       ZapPress
 * Description:       Create automated workflows using WordPress data, API connections, schedules, and conditions without coding. For custom integration requests, contact: a4ashishjangid@gmail.com
 * Plugin URI:        https://github.com/a4ashishjangid/zappress/
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Aashish Kumar Jangid
 * Author URI: https://github.com/a4ashishjangid
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       zappress
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// Define plugin constants
define( 'ZAPPRESS_VERSION', '1.0.0' );
define( 'ZAPPRESS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ZAPPRESS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ZAPPRESS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Include activator and deactivator classes
require_once ZAPPRESS_PLUGIN_DIR . 'includes/class-zappress-activator.php';
require_once ZAPPRESS_PLUGIN_DIR . 'includes/class-zappress-deactivator.php';

// Activation & Deactivation Hooks
register_activation_hook( __FILE__, [ 'ZapPress_Activator', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'ZapPress_Deactivator', 'deactivate' ] );

// Initialize the plugin
add_action( 'plugins_loaded', 'zappress_init' );

/**
 * Initialize all core plugin dependencies, REST routers, action templates,
 * hooks, and custom triggers adapters when plugins are loaded.
 */
function zappress_init() {
	// Include encryption
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/class-zappress-encryption.php';

	// Include Logger Trait
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/trait-zappress-logger.php';

	// Include DB manager
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/class-zappress-db.php';

	// Database schema & legacy log cleanup migration check
	if ( get_option( 'zappress_db_version' ) !== '1.0.2' ) {
		ZapPress_Activator::activate();
		ZapPress_DB::cleanup_legacy_log_files();
		ZapPress_DB::reencrypt_connections();
		update_option( 'zappress_db_version', '1.0.2' );
	}

	// Surface credential decryption problems (e.g. rotated wp-config salts) instead of failing silently.
	add_action( 'zappress_decryption_failed', function () {
		set_transient( 'zappress_decrypt_failed', 1, DAY_IN_SECONDS );
	} );

	// Include core workflow runner & engine
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/class-zappress-engine.php';

	// Include scheduler
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/class-zappress-scheduler.php';
	ZapPress_Scheduler::init();

	// Include trigger classes
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/triggers/class-wp-triggers.php';

	// Include action step runners
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/actions/class-api-action.php';
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/actions/class-ai-actions.php';
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/actions/class-linkedin-action.php';
	ZapPress_LinkedIn_Action::init();
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/actions/class-wc-product-action.php';
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/actions/class-telegram-action.php';
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/actions/class-whatsapp-action.php';
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/actions/class-slack-action.php';
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/actions/class-discord-action.php';
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/actions/class-airtable-action.php';
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/actions/class-mailchimp-action.php';
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/actions/class-brevo-action.php';
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/actions/class-razorpay-action.php';
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/actions/class-notion-action.php';
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/actions/class-zoho-action.php';
	ZapPress_Zoho_Action::init();

	// Include minimal native integration registry
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/integrations/class-zappress-integration-registry.php';

	// Include OAuth 2.0 foundation (OTD-08)
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/oauth/class-zappress-oauth.php';

	// Include REST API Controller
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/class-zappress-api.php';
	ZapPress_API::get_instance();

	// Include admin dashboard setup
	if ( is_admin() ) {
		require_once ZAPPRESS_PLUGIN_DIR . 'admin/class-zappress-admin.php';
		ZapPress_Admin::get_instance();
	}

	// GitHub Releases native automatic updater.
	require_once ZAPPRESS_PLUGIN_DIR . 'includes/class-zappress-github-updater.php';
	( new ZapPress_GitHub_Updater() )->init();
}
