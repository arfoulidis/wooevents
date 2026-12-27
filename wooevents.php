<?php
/**
 * Plugin Name: WooEvents
 * Description: Manage WooCommerce virtual event & workshop tickets with push-button date/time selectors, exclusive cart, simplified checkout, custom QR confirmation emails, automated reminder & review emails, admin test mode, and QR check-in.
 * Version: 1.2.4
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * WC requires at least: 8.0
 * Text Domain: wooevents
 */

defined( 'ABSPATH' ) || exit;

define( 'WOOEVENTS_VERSION', '1.2.4' );
define( 'WOOEVENTS_FILE', __FILE__ );
define( 'WOOEVENTS_DIR', plugin_dir_path( __FILE__ ) );
define( 'WOOEVENTS_URL', plugin_dir_url( __FILE__ ) );

require_once WOOEVENTS_DIR . 'includes/class-wooevents-helpers.php';
require_once WOOEVENTS_DIR . 'includes/class-wooevents-settings.php';
require_once WOOEVENTS_DIR . 'includes/class-wooevents-tickets.php';
require_once WOOEVENTS_DIR . 'includes/class-wooevents-emails.php';

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WOOEVENTS_FILE, true );
	}
} );

register_activation_hook( __FILE__, function () {
	WooEvents_Tickets::install_table();
	add_filter( 'cron_schedules', [ 'WooEvents_Emails', 'register_cron_schedule' ] );
	WooEvents_Emails::ensure_cron_scheduled();
} );

register_deactivation_hook( __FILE__, function () {
	WooEvents_Emails::unschedule_cron();
} );

add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html( WooEvents_Helpers::t(
				'Το πρόσθετο WooEvents απαιτεί το WooCommerce για να λειτουργήσει.',
				'WooEvents requires WooCommerce to be installed and active.'
			) );
			echo '</p></div>';
		} );
		return;
	}

	require_once WOOEVENTS_DIR . 'includes/class-wooevents-product.php';
	require_once WOOEVENTS_DIR . 'includes/class-wooevents-cart.php';
	require_once WOOEVENTS_DIR . 'includes/class-wooevents-checkout.php';
	require_once WOOEVENTS_DIR . 'includes/class-wooevents-test-gateway.php';
	require_once WOOEVENTS_DIR . 'includes/class-wooevents-qr.php';
	require_once WOOEVENTS_DIR . 'includes/class-wooevents-verify.php';
	require_once WOOEVENTS_DIR . 'includes/class-wooevents-admin.php';
	require_once WOOEVENTS_DIR . 'includes/class-wooevents-admin-emails.php';
	require_once WOOEVENTS_DIR . 'includes/class-wooevents-admin-updates.php';

	WooEvents_Product::init();
	WooEvents_Cart::init();
	WooEvents_Checkout::init();
	WooEvents_Test_Gateway_Loader::init();
	WooEvents_QR::init();
	WooEvents_Tickets::init();
	WooEvents_Emails::init();
	WooEvents_Verify::init();
	WooEvents_Admin::init();
} );

add_action( 'admin_init', function () {
	if ( class_exists( 'WooCommerce' ) && get_option( 'wooevents_db_version' ) !== WOOEVENTS_VERSION ) {
		WooEvents_Tickets::install_table();
		WooEvents_Tickets::backfill_ticket_order_statuses();
		WooEvents_Emails::purge_legacy_ics_dir();
		WooEvents_Settings::migrate_cancellation_policy_default();
	}
} );
