<?php

defined( 'ABSPATH' ) || exit;

class WooEvents_Cart {
	public static function init(): void {
		add_filter( 'woocommerce_add_to_cart_validation', [ __CLASS__, 'validate_add_to_cart' ], 20, 5 );
		add_action( 'woocommerce_check_cart_items', [ __CLASS__, 'check_cart_items' ], 20 );
		add_action( 'woocommerce_checkout_process', [ __CLASS__, 'validate_checkout_cart' ], 20 );
		add_action( 'woocommerce_store_api_cart_errors', [ __CLASS__, 'validate_store_api_cart' ], 20, 2 );
		add_action( 'template_redirect', [ __CLASS__, 'handle_clear_cart_action' ], 5 );
		add_action( 'woocommerce_before_add_to_cart_form', [ __CLASS__, 'render_product_cart_conflict_notice' ], 15 );
		add_filter( 'woocommerce_add_to_cart_fragments', [ __CLASS__, 'add_conflict_notice_fragments' ] );

		add_filter( 'woocommerce_product_needs_shipping', [ __CLASS__, 'product_needs_shipping' ], 20, 2 );
		add_filter( 'woocommerce_cart_needs_shipping', [ __CLASS__, 'cart_needs_shipping' ], 20 );
		add_filter( 'woocommerce_cart_needs_shipping_address', [ __CLASS__, 'cart_needs_shipping_address' ], 20 );
		add_filter( 'woocommerce_package_rates', [ __CLASS__, 'filter_package_rates' ], 99, 2 );
	}

	/**
	 * @return array<int,array{is_event:bool,product_id:int,variation_id:int}>
	 */
	public static function get_cart_items_meta(): array {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return [];
		}

		$items = [];
		foreach ( WC()->cart->get_cart() as $item ) {
			$product      = $item['data'] ?? null;
			$product_id   = (int) ( $item['product_id'] ?? 0 );
			$variation_id = (int) ( $item['variation_id'] ?? 0 );
			$pid_or_obj   = $product ? $product : $product_id;

			$items[] = [
				'is_event'     => WooEvents_Helpers::is_event_product( $pid_or_obj ),
				'product_id'   => $product_id,
				'variation_id' => $variation_id,
			];
		}

		return $items;
	}

	public static function cart_event_flags(): array {
		$has_event     = false;
		$has_non_event = false;

		foreach ( self::get_cart_items_meta() as $item ) {
			if ( $item['is_event'] ) {
				$has_event = true;
			} else {
				$has_non_event = true;
			}
		}

		return [ 'has_event' => $has_event, 'has_non_event' => $has_non_event ];
	}

	public static function is_event_only_cart(): bool {
		$flags = self::cart_event_flags();
		return $flags['has_event'] && ! $flags['has_non_event'];
	}

	public static function cart_has_event(): bool {
		$flags = self::cart_event_flags();
		return $flags['has_event'];
	}

	public static function has_multiple_distinct_events(): bool {
		$seen = [];
		foreach ( self::get_cart_items_meta() as $item ) {
			if ( ! $item['is_event'] ) {
				continue;
			}
			$key          = $item['product_id'] . ':' . $item['variation_id'];
			$seen[ $key ] = true;
		}
		return count( $seen ) > 1;
	}

	private static function clear_cart_url(): string {
		$base = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' );
		$url  = add_query_arg( 'we_clear_cart', '1', $base );
		return function_exists( 'wp_nonce_url' ) ? wp_nonce_url( $url, 'wooevents_clear_cart' ) : $url;
	}

	private static function clear_cart_link_html(): string {
		return ' <a href="' . esc_url( self::clear_cart_url() ) . '" class="button wc-forward" style="margin-left:8px;">'
			. esc_html( WooEvents_Helpers::t( 'Άδειασμα καλαθιού', 'Clear cart' ) )
			. '</a>';
	}

	/**
	 * Renders a cache-safe wrapper slot for the single-product cart conflict notice.
	 *
	 * @param string $context 'event' (on workshop pages) or 'regular' (on standard product pages).
	 */
	public static function render_conflict_slot_html( string $context ): string {
		$context = $context === 'event' ? 'event' : 'regular';
		$class   = 'wooevents-cart-conflict-slot--' . $context;
		$flags   = self::cart_event_flags();

		$has_conflict = ( $context === 'event' && $flags['has_non_event'] )
			|| ( $context === 'regular' && $flags['has_event'] );

		if ( ! $has_conflict ) {
			return '<div class="' . esc_attr( $class ) . '"></div>';
		}

		if ( $context === 'event' ) {
			$title = WooEvents_Helpers::t(
				'Υπάρχουν ήδη προϊόντα στο καλάθι σου',
				'You already have products in your cart'
			);
			$body = WooEvents_Helpers::t(
				'Τα workshops κλείνονται σε ξεχωριστή παραγγελία και δεν μπορούν να προστεθούν μαζί με άλλα προϊόντα. Ολοκλήρωσε ή άδειασε πρώτα το καλάθι σου για να κλείσεις τη θέση σου.',
				'Workshops are booked in a separate order and cannot be added alongside other products. Please complete or clear your cart first to book your spot.'
			);
		} else {
			$title = WooEvents_Helpers::t(
				'Έχεις ήδη ένα workshop στο καλάθι σου',
				'You already have a workshop in your cart'
			);
			$body = WooEvents_Helpers::t(
				'Τα workshops αποτελούν αποκλειστική παραγγελία και δεν μπορούν να συνδυαστούν με άλλα προϊόντα. Ολοκλήρωσε ή άδειασε πρώτα το καλάθι σου.',
				'Workshops are an exclusive order and cannot be combined with other products. Please complete or clear your cart first.'
			);
		}

		$cart_url  = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' );
		$clear_url = self::clear_cart_url();

		$html  = '<div class="' . esc_attr( $class ) . '">';
		$html .= '<div class="wooevents-cart-conflict" role="status">';
		$html .= '<div class="wooevents-cart-conflict__title">' . esc_html( $title ) . '</div>';
		$html .= '<p class="wooevents-cart-conflict__text">' . esc_html( $body ) . '</p>';
		$html .= '<div class="wooevents-cart-conflict__actions">';
		$html .= '<a class="wooevents-cart-conflict__btn wooevents-cart-conflict__btn--primary" href="' . esc_url( $cart_url ) . '">'
			. esc_html( WooEvents_Helpers::t( 'Προβολή καλαθιού', 'View cart' ) )
			. '</a>';
		$html .= '<a class="wooevents-cart-conflict__btn wooevents-cart-conflict__btn--secondary" href="' . esc_url( $clear_url ) . '">'
			. esc_html( WooEvents_Helpers::t( 'Άδειασμα καλαθιού', 'Clear cart' ) )
			. '</a>';
		$html .= '</div></div></div>';

		return $html;
	}

	public static function render_product_cart_conflict_notice(): void {
		global $product;
		$current = $product instanceof WC_Product ? $product : null;
		if ( ! $current && function_exists( 'get_the_ID' ) && function_exists( 'wc_get_product' ) ) {
			$maybe = wc_get_product( get_the_ID() );
			if ( $maybe instanceof WC_Product ) {
				$current = $maybe;
			}
		}
		if ( ! $current ) {
			return;
		}

		$context = WooEvents_Helpers::is_event_product( $current ) ? 'event' : 'regular';
		echo self::render_conflict_slot_html( $context );
	}

	public static function add_conflict_notice_fragments( array $fragments ): array {
		$fragments['.wooevents-cart-conflict-slot--event']   = self::render_conflict_slot_html( 'event' );
		$fragments['.wooevents-cart-conflict-slot--regular'] = self::render_conflict_slot_html( 'regular' );
		return $fragments;
	}

	private static function mixed_cart_message( bool $include_clear_link = true ): string {
		$text = WooEvents_Helpers::t(
			'Τα workshops αποτελούν αποκλειστική παραγγελία και δεν μπορούν να συνδυαστούν με άλλα προϊόντα. Ολοκλήρωσε ή άδειασε πρώτα το καλάθι σου.',
			'Workshops are an exclusive order and cannot be combined with other products. Please complete or clear your cart first.'
		);
		return $include_clear_link ? esc_html( $text ) . self::clear_cart_link_html() : $text;
	}

	private static function different_event_message( bool $include_clear_link = true ): string {
		$text = WooEvents_Helpers::t(
			'Κάθε workshop κλείνεται σε ξεχωριστή παραγγελία (μπορείς να επιλέξεις περισσότερες θέσεις για το ίδιο workshop/ημερομηνία). Ολοκλήρωσε ή άδειασε πρώτα το καλάθι σου.',
			'Each workshop must be booked in its own exclusive order (you may add multiple seats for the same workshop/date). Please complete or clear your cart first.'
		);
		return $include_clear_link ? esc_html( $text ) . self::clear_cart_link_html() : $text;
	}

	public static function handle_clear_cart_action(): void {
		if ( empty( $_GET['we_clear_cart'] ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'wooevents_clear_cart' ) ) {
			return;
		}

		WC()->cart->empty_cart();
		wc_add_notice(
			WooEvents_Helpers::t(
				'Το καλάθι σου αδειάστηκε. Μπορείς τώρα να προχωρήσεις στην κράτηση του workshop.',
				'Your cart has been cleared. You can now proceed with booking your workshop.'
			),
			'notice'
		);

		$referer = wp_get_referer();
		$target  = $referer ? remove_query_arg( [ 'we_clear_cart', '_wpnonce' ], $referer ) : ( function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' ) );
		wp_safe_redirect( $target );
		exit;
	}

	public static function validate_add_to_cart( bool $passed, int $product_id, int $quantity, int $variation_id = 0, array $variations = [] ): bool {
		if ( ! $passed ) {
			return false;
		}

		$adding_is_event   = WooEvents_Helpers::is_event_product( $product_id );
		$single_event_only = class_exists( 'WooEvents_Settings' ) && WooEvents_Settings::get_bool( 'single_event_only' );
		$result            = WooEvents_Helpers::evaluate_cart_addition(
			$adding_is_event,
			$product_id,
			$variation_id,
			self::get_cart_items_meta(),
			$single_event_only
		);

		if ( ! $result['allowed'] ) {
			wc_add_notice( self::violation_message( $result['reason'], true ), 'error' );
			return false;
		}

		return true;
	}

	/**
	 * The one place that decides whether the current cart breaks the workshop rules.
	 *
	 * @return string '' when fine, 'mixed_cart' (workshop + regular products) or 'different_event'
	 *                (more than one workshop/date while "single event only" is on).
	 */
	public static function get_cart_violation(): string {
		$flags = self::cart_event_flags();
		if ( $flags['has_event'] && $flags['has_non_event'] ) {
			return 'mixed_cart';
		}
		if ( $flags['has_event'] && WooEvents_Settings::get_bool( 'single_event_only' ) && self::has_multiple_distinct_events() ) {
			return 'different_event';
		}
		return '';
	}

	private static function violation_message( string $violation, bool $include_clear_link ): string {
		return $violation === 'different_event'
			? self::different_event_message( $include_clear_link )
			: self::mixed_cart_message( $include_clear_link );
	}

	public static function check_cart_items(): void {
		$violation = self::get_cart_violation();
		if ( $violation !== '' ) {
			wc_add_notice( self::violation_message( $violation, true ), 'error' );
		}
	}

	public static function validate_checkout_cart(): void {
		$violation = self::get_cart_violation();
		if ( $violation !== '' ) {
			wc_add_notice( self::violation_message( $violation, false ), 'error' );
		}
	}

	public static function validate_store_api_cart( WP_Error $cart_errors, WC_Cart $cart ): void {
		$violation = self::get_cart_violation();
		if ( $violation !== '' ) {
			$cart_errors->add( 'wooevents_' . $violation, self::violation_message( $violation, false ) );
		}
	}

	public static function product_needs_shipping( bool $needs_shipping, $product ): bool {
		if ( WooEvents_Helpers::is_event_product( $product ) ) {
			return false;
		}
		return $needs_shipping;
	}

	public static function cart_needs_shipping( bool $needs_shipping ): bool {
		if ( self::is_event_only_cart() ) {
			return false;
		}
		return $needs_shipping;
	}

	public static function cart_needs_shipping_address( bool $needs_address ): bool {
		if ( self::is_event_only_cart() ) {
			return false;
		}
		return $needs_address;
	}

	public static function filter_package_rates( array $rates, array $package ): array {
		if ( self::is_event_only_cart() ) {
			return [];
		}
		return $rates;
	}
}
