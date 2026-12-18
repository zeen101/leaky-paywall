<?php
/**
 * Main PHP file used to for initial calls to Leaky Paywall classes and functions.
 *
 * @package Leaky Paywall
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
Plugin Name: Leaky Paywall
Plugin URI: https://leakypaywall.com/
Description: The first and most flexible metered paywall for WordPress. Sell subscriptions without sacrificing search and social visibility.
Author: Leaky Paywall
Version: 5.3.13
Author URI: https://leakypaywall.com/
Tags: paywall, subscriptions, metered, membership, pay wall, content monetization, metered access, metered pay wall, paid content
Text Domain: leaky-paywall
Domain Path: /i18n
Requires at least: 5.7
Requires PHP: 7.4
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html
*/

// Define global variables...
if ( ! defined( 'ZEEN101_STORE_URL' ) ) {
	define( 'ZEEN101_STORE_URL', 'https://zeen101.com' );
}

define( 'LEAKY_PAYWALL_NAME', 'Leaky Paywall for WordPress' );
define( 'LEAKY_PAYWALL_SLUG', 'leaky-paywall' );
define( 'LEAKY_PAYWALL_VERSION', '5.3.13' );
define( 'LEAKY_PAYWALL_DB_VERSION', '1.0.5' );
define( 'LEAKY_PAYWALL_URL', plugin_dir_url( __FILE__ ) );
define( 'LEAKY_PAYWALL_PATH', plugin_dir_path( __FILE__ ) );
define( 'LEAKY_PAYWALL_BASENAME', plugin_basename( __FILE__ ) );
define( 'LEAKY_PAYWALL_REL_DIR', dirname( LEAKY_PAYWALL_BASENAME ) );

define( 'LEAKY_PAYWALL_STRIPE_API_VERSION', '2020-03-02' );
define( 'LEAKY_PAYWALL_STRIPE_PARTNER_ID', 'pp_partner_IDILs8UMcYIw41' );

if ( ! defined( 'PAYPAL_LIVE_URL' ) ) {
	define( 'PAYPAL_LIVE_URL', 'https://www.paypal.com/' );
}
if ( ! defined( 'PAYPAL_SANDBOX_URL' ) ) {
	define( 'PAYPAL_SANDBOX_URL', 'https://www.sandbox.paypal.com/' );
}
if ( ! defined( 'PAYPAL_PAYMENT_SANDBOX_URL' ) ) {
	define( 'PAYPAL_PAYMENT_SANDBOX_URL', 'https://www.sandbox.paypal.com/cgi-bin/webscr' );
}
if ( ! defined( 'PAYPAL_PAYMENT_LIVE_URL' ) ) {
	define( 'PAYPAL_PAYMENT_LIVE_URL', 'https://www.paypal.com/cgi-bin/webscr' );
}
if ( ! defined( 'PAYPAL_NVP_API_SANDBOX_URL' ) ) {
	define( 'PAYPAL_NVP_API_SANDBOX_URL', 'https://api-3t.sandbox.paypal.com/nvp' );
}
if ( ! defined( 'PAYPAL_NVP_API_LIVE_URL' ) ) {
	define( 'PAYPAL_NVP_API_LIVE_URL', 'https://api-3t.paypal.com/nvp' );
}

// Load Action Scheduler for background processing.
require_once LEAKY_PAYWALL_PATH . 'vendor/woocommerce/action-scheduler/action-scheduler.php';

/**
 * Instantiate Pigeon Pack class, require helper files
 *
 * @since 1.0.0
 */
function leaky_paywall_plugins_loaded() {
	include_once ABSPATH . 'wp-admin/includes/plugin.php';
	if ( is_plugin_active( 'issuem/issuem.php' ) ) {
		define( 'ACTIVE_ISSUEM', true );
	} else {
		define( 'ACTIVE_ISSUEM', false );
	}

	require_once 'class.php';

	// Load license key class early so extension plugins can always use it.
	include LEAKY_PAYWALL_PATH . 'include/license-key.php';

	// Instantiate the Pigeon Pack class.
	if ( class_exists( 'Leaky_Paywall' ) ) {

		global $leaky_paywall;
		$leaky_paywall = new Leaky_Paywall();

		require_once LEAKY_PAYWALL_PATH . 'functions.php';
		require_once LEAKY_PAYWALL_PATH . 'shortcodes.php';
		require_once LEAKY_PAYWALL_PATH . 'subscriber-table.php';
		require_once LEAKY_PAYWALL_PATH . 'metaboxes.php';
		require_once LEAKY_PAYWALL_PATH . 'include/template-functions.php';
		require_once LEAKY_PAYWALL_PATH . 'include/ach-pending-modal.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/dashboard-widgets.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/lp-transaction.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/lp-incomplete-user.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/tools.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/tools/tools.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/tools/export.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/tools/import.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/insights/functions.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/subscribers/class-lp-subscriber-list-table.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/subscribers/subscriber.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/subscribers/functions.php';

		// Email classes.
		require_once LEAKY_PAYWALL_PATH . 'include/emails/class-lp-email.php';
		require_once LEAKY_PAYWALL_PATH . 'include/emails/email-template.php';
		require_once LEAKY_PAYWALL_PATH . 'include/emails/class-lp-email-new-subscriber.php';
		require_once LEAKY_PAYWALL_PATH . 'include/emails/class-lp-email-admin-new-subscriber.php';
		require_once LEAKY_PAYWALL_PATH . 'include/emails/class-lp-email-renewal-reminder.php';
		require_once LEAKY_PAYWALL_PATH . 'include/emails/class-lp-email-payment-receipt.php';
		require_once LEAKY_PAYWALL_PATH . 'include/emails/class-lp-emails.php';
		require_once LEAKY_PAYWALL_PATH . 'include/emails/receipt-tags.php';

		require_once LEAKY_PAYWALL_PATH . 'include/admin/settings/settings.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/insights/insights.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/dashboard/dashboard.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/onboarding/class-onboarding.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/onboarding/tracking.php';
		require_once LEAKY_PAYWALL_PATH . 'include/list-builder/class-lp-list-builder.php';
		require_once LEAKY_PAYWALL_PATH . 'include/class-lp-event-tracking.php';
		require_once LEAKY_PAYWALL_PATH . 'include/class-lp-store-client.php';
		require_once LEAKY_PAYWALL_PATH . 'include/pro-license.php';
		require_once LEAKY_PAYWALL_PATH . 'include/pro-license-migration.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/license-page.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/extensions-page.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/pro-prompts.php';
		require_once LEAKY_PAYWALL_PATH . 'include/admin/config-notices.php';
		require_once LEAKY_PAYWALL_PATH . 'include/class-lp-abilities.php';

		include LEAKY_PAYWALL_PATH . 'include/error-tracking.php';
		include LEAKY_PAYWALL_PATH . 'include/registration-functions.php';
		include LEAKY_PAYWALL_PATH . 'include/rest-functions.php';
		include LEAKY_PAYWALL_PATH . 'include/class-restrictions.php';
		include LEAKY_PAYWALL_PATH . 'include/class-rest-restrictions.php';
		include LEAKY_PAYWALL_PATH . 'include/class-rest-subscribers.php';
		include LEAKY_PAYWALL_PATH . 'include/class-lp-transaction.php';
		include LEAKY_PAYWALL_PATH . 'include/private-files.php';
		include LEAKY_PAYWALL_PATH . 'include/class-lp-logging.php';
		include LEAKY_PAYWALL_PATH . 'include/class-lp-nag-impressions.php';
		include LEAKY_PAYWALL_PATH . 'include/incomplete-user-cleanup.php';
		include LEAKY_PAYWALL_PATH . 'include/password-scrub.php';


		// gateways.
		include LEAKY_PAYWALL_PATH . 'include/gateways/gateway-functions.php';
		include LEAKY_PAYWALL_PATH . 'include/gateways/stripe/functions.php';
		include LEAKY_PAYWALL_PATH . 'include/gateways/paypal/functions.php';
		include LEAKY_PAYWALL_PATH . 'include/gateways/class-leaky-paywall-payment-gateway.php';
		include LEAKY_PAYWALL_PATH . 'include/gateways/class-leaky-paywall-payment-gateway-stripe.php';
		include LEAKY_PAYWALL_PATH . 'include/gateways/class-leaky-paywall-payment-gateway-stripe-checkout.php';
		include LEAKY_PAYWALL_PATH . 'include/gateways/class-leaky-paywall-payment-gateway-paypal.php';
		include LEAKY_PAYWALL_PATH . 'include/gateways/class-leaky-paywall-payment-gateway-manual.php';
		include LEAKY_PAYWALL_PATH . 'include/gateways/class-leaky-paywall-payment-gateways.php';

		if ( ! class_exists( 'Stripe\Stripe' ) ) {
			require_once LEAKY_PAYWALL_PATH . 'include/stripe/init.php';
		}

		do_action( 'leaky_paywall_plugins_loaded' );
	}
}
add_action( 'plugins_loaded', 'leaky_paywall_plugins_loaded', 4815162342 ); // wait for the plugins to be loaded before init.

/**
 * Runs on plugin activation.
 *
 * Sets onboarding redirect flag and schedules tracking cron.
 *
 * @since 4.23.0
 */
function leaky_paywall_activate() {
	// Only a fresh install goes through setup. Reactivating or reinstalling a
	// configured site would offer it Connect and other first-run steps again.
	if ( false === get_option( 'issuem-leaky-paywall' ) ) {
		update_option( 'leaky_paywall_onboarding_redirect', 1 );
	}

	update_option( 'leaky_paywall_onboarding_install_time', time() );

	if ( get_option( 'leaky_paywall_tracking_allow' ) && ! wp_next_scheduled( 'leaky_paywall_tracking_send' ) ) {
		wp_schedule_event( time(), 'weekly', 'leaky_paywall_tracking_send' );
	}
}
register_activation_hook( __FILE__, 'leaky_paywall_activate' );

function leaky_paywall_deactivate() {
	wp_clear_scheduled_hook( 'leaky_paywall_tracking_send' );

	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'leaky_paywall_rotate_debug_log' );
	}

	// The debug log holds subscriber data. A deactivated plugin has no reason
	// to leave it on disk.
	if ( function_exists( 'leaky_paywall_delete_log_files' ) ) {
		leaky_paywall_delete_log_files();
		delete_option( 'leaky_paywall_log_started' );
	}

	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'leaky_paywall_cleanup_exports' );
	}

	// Subscriber exports are the same story, and more sensitive.
	if ( function_exists( 'leaky_paywall_delete_export_files' ) ) {
		leaky_paywall_delete_export_files();
	}
}
register_deactivation_hook( __FILE__, 'leaky_paywall_deactivate' );
