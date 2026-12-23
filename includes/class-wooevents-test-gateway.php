<?php

defined( 'ABSPATH' ) || exit;

class WooEvents_Test_Gateway_Loader {
	public static function init(): void {
		add_filter( 'woocommerce_payment_gateways', [ __CLASS__, 'register_gateway' ] );
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::register_blocks_support();
		} else {
			add_action( 'woocommerce_blocks_loaded', [ __CLASS__, 'register_blocks_support' ] );
		}
	}

	public static function register_gateway( array $gateways ): array {
		if ( class_exists( 'WC_Payment_Gateway' ) ) {
			$gateways[] = 'WooEvents_Test_Gateway';
		}
		return $gateways;
	}

	public static function register_blocks_support(): void {
		if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			return;
		}
		require_once WOOEVENTS_DIR . 'includes/class-wooevents-test-gateway-blocks.php';
		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			static function ( \Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $registry ): void {
				if ( class_exists( 'WooEvents_Test_Gateway_Blocks' ) ) {
					$registry->register( new WooEvents_Test_Gateway_Blocks() );
				}
			}
		);
	}
}

if ( class_exists( 'WC_Payment_Gateway' ) ) {
	class WooEvents_Test_Gateway extends WC_Payment_Gateway {
		public function __construct() {
			$this->id                 = 'wooevents_test';
			$this->has_fields         = false;
			$this->method_title       = WooEvents_Helpers::t( 'Δοκιμαστική Πληρωμή WooEvents (Μόνο Διαχειριστές)', 'WooEvents Test Payment (Admins Only)' );
			$this->method_description = WooEvents_Helpers::t(
				'Ενεργοποιείται από το WooCommerce → Event Tickets → Ρυθμίσεις (Δοκιμαστική Λειτουργία). Ορατή μόνο σε διαχειριστές καταστήματος για δοκιμές workshops χωρίς χρέωση.',
				'Controlled from WooCommerce → Event Tickets → Settings (Test Mode). Visible only to store administrators to test workshops without real charges.'
			);
			$this->supports           = [ 'products' ];

			$this->init_form_fields();
			$this->init_settings();

			$this->title       = WooEvents_Helpers::t( 'Δοκιμαστική Πληρωμή WooEvents (Μόνο Διαχειριστές)', 'WooEvents Test Payment (Admins Only)' );
			$this->description = WooEvents_Helpers::t(
				'Ολοκληρώνει άμεσα την παραγγελία workshop για δοκιμή εισιτηρίων QR και email. Οι πελάτες δεν βλέπουν αυτή την επιλογή.',
				'Instantly completes this workshop order to test QR tickets and emails. Regular customers cannot see this option.'
			);
			$this->enabled     = WooEvents_Settings::is_test_mode() ? 'yes' : 'no';

			add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, [ $this, 'process_admin_options' ] );
		}

		public function init_form_fields(): void {
			$this->form_fields = [
				'info' => [
					'title'       => WooEvents_Helpers::t( 'Διαχείριση από WooEvents', 'Managed in WooEvents' ),
					'type'        => 'title',
					'description' => sprintf(
						'<a href="%s" class="button">%s</a>',
						esc_url( admin_url( 'admin.php?page=wooevents&tab=settings' ) ),
						esc_html( WooEvents_Helpers::t( 'Άνοιγμα Ρυθμίσεων WooEvents', 'Open WooEvents Settings' ) )
					),
				],
			];
		}

		public function is_available(): bool {
			if ( ! WooEvents_Settings::is_test_mode() ) {
				return false;
			}
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				return false;
			}
			if ( ! WooEvents_Checkout::is_current_payment_for_event() ) {
				return false;
			}
			return true;
		}

		public function process_payment( $order_id ): array {
			if ( ! WooEvents_Settings::is_test_mode() || ! current_user_can( 'manage_woocommerce' ) ) {
				wc_add_notice(
					WooEvents_Helpers::t(
						'Η δοκιμαστική πληρωμή δεν είναι διαθέσιμη.',
						'Test payment is not available.'
					),
					'error'
				);
				return [ 'result' => 'failure' ];
			}

			$order = wc_get_order( (int) $order_id );
			if ( ! $order instanceof WC_Order ) {
				return [ 'result' => 'failure' ];
			}

			$txn_id = 'WE-TEST-' . strtoupper( bin2hex( random_bytes( 4 ) ) );
			$order->update_meta_data( '_wooevents_test_order', 'yes' );
			$order->add_order_note(
				WooEvents_Helpers::t(
					'Δοκιμαστική πληρωμή WooEvents (μόνο για διαχειριστές). Κωδικός συναλλαγής: ' . $txn_id,
					'WooEvents Test Payment (admins only). Transaction ID: ' . $txn_id
				)
			);
			$order->save();

			$order->payment_complete( $txn_id );
			if ( ! $order->has_status( 'completed' ) ) {
				$order->update_status(
					'completed',
					WooEvents_Helpers::t( 'Αυτόματη ολοκλήρωση δοκιμαστικής παραγγελίας workshop.', 'Auto-completed test workshop order.' )
				);
			}

			if ( function_exists( 'WC' ) && WC()->cart ) {
				WC()->cart->empty_cart();
			}

			return [
				'result'   => 'success',
				'redirect' => $this->get_return_url( $order ),
			];
		}
	}
}
