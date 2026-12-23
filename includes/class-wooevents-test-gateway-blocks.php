<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
	return;
}

class WooEvents_Test_Gateway_Blocks extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {
	protected $name = 'wooevents_test';

	public function initialize(): void {
		$this->settings = [];
	}

	public function is_active(): bool {
		return WooEvents_Settings::is_test_mode() && current_user_can( 'manage_woocommerce' );
	}

	public function get_payment_method_script_handles(): array {
		wp_register_script(
			'wooevents-test-gateway-blocks',
			WOOEVENTS_URL . 'assets/wooevents-test-gateway-blocks.js',
			[ 'wc-blocks-registry', 'wp-element', 'wp-html-entities' ],
			WOOEVENTS_VERSION,
			true
		);
		return [ 'wooevents-test-gateway-blocks' ];
	}

	public function get_payment_method_data(): array {
		return [
			'title'       => WooEvents_Helpers::t( 'Δοκιμαστική Πληρωμή WooEvents (Μόνο Διαχειριστές)', 'WooEvents Test Payment (Admins Only)' ),
			'description' => WooEvents_Helpers::t(
				'Ολοκληρώνει άμεσα την παραγγελία workshop για δοκιμή εισιτηρίων QR και email. Οι πελάτες δεν βλέπουν αυτή την επιλογή.',
				'Instantly completes this workshop order to test QR tickets and emails. Regular customers cannot see this option.'
			),
			'supports'    => [ 'products' ],
		];
	}
}
