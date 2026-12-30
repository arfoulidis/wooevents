<?php

defined( 'ABSPATH' ) || exit;

class WooEvents_Helpers {
	const META_IS_EVENT         = '_wooevents_is_event';
	const META_EVENT_DATE       = '_wooevents_event_date';
	const META_EVENT_TIME       = '_wooevents_event_time';
	const META_EVENT_DURATION   = '_wooevents_event_duration';
	const META_LOCATION_NAME    = '_wooevents_location_name';
	const META_LOCATION_ADDRESS = '_wooevents_location_address';
	const META_MAPS_URL         = '_wooevents_maps_url';
	const META_INSTRUCTOR       = '_wooevents_instructor';
	const META_EXTRA_INFO       = '_wooevents_extra_info';
	const META_REVIEW_URL       = '_wooevents_review_url';

	public static function is_greek(): bool {
		$locale = function_exists( 'get_locale' ) ? (string) get_locale() : 'el';
		return strpos( $locale, 'el' ) === 0;
	}

	public static function t( string $el, string $en ): string {
		return self::is_greek() ? $el : $en;
	}

	public static function is_event_product( $product_or_id ): bool {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}
		$product = is_numeric( $product_or_id ) ? wc_get_product( (int) $product_or_id ) : $product_or_id;
		if ( ! $product instanceof WC_Product ) {
			return false;
		}
		if ( $product->is_type( 'variation' ) && $product->get_parent_id() ) {
			$product = wc_get_product( $product->get_parent_id() );
			if ( ! $product instanceof WC_Product ) {
				return false;
			}
		}
		return $product->get_meta( self::META_IS_EVENT ) === 'yes';
	}

	public static function is_event_order( $order ): bool {
		if ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( (int) $order );
		}
		if ( ! $order instanceof WC_Order ) {
			return false;
		}
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( $item instanceof WC_Order_Item_Product && self::is_event_product( $item->get_product_id() ) ) {
				return true;
			}
		}
		return false;
	}

	public static function is_event_only_order( $order ): bool {
		if ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( (int) $order );
		}
		if ( ! $order instanceof WC_Order ) {
			return false;
		}
		$has_event     = false;
		$has_non_event = false;
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			if ( self::is_event_product( $item->get_product_id() ) ) {
				$has_event = true;
			} else {
				$has_non_event = true;
			}
		}
		return $has_event && ! $has_non_event;
	}

	public static function sign_ticket( string $code, int $order_id, int $product_id, int $variation_id, ?string $secret = null ): string {
		$secret  = $secret ?? ( function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : 'wooevents-fallback' );
		$payload = sprintf( '%s|%d|%d|%d', $code, $order_id, $product_id, $variation_id );
		return substr( hash_hmac( 'sha256', $payload, $secret ), 0, 16 );
	}

	public static function verify_sig( string $expected, string $provided ): bool {
		return strlen( $provided ) === 16 && hash_equals( $expected, $provided );
	}

	public static function format_availability_text( bool $in_stock, bool $managing_stock, ?int $qty, bool $is_greek ): string {
		if ( ! $in_stock || ( $managing_stock && $qty !== null && $qty <= 0 ) ) {
			return $is_greek ? 'Εξαντλήθηκαν οι θέσεις' : 'Sold out — no spots left';
		}

		if ( $managing_stock && $qty !== null ) {
			if ( $qty === 1 ) {
				return $is_greek ? 'Μόνο 1 διαθέσιμη θέση!' : 'Only 1 spot left!';
			}
			if ( $qty <= 3 ) {
				return $is_greek
					? sprintf( 'Μόνο %d διαθέσιμες θέσεις!', $qty )
					: sprintf( 'Only %d spots left!', $qty );
			}
			return $is_greek
				? sprintf( '%d διαθέσιμες θέσεις', $qty )
				: sprintf( '%d spots available', $qty );
		}

		return $is_greek ? 'Διαθέσιμες θέσεις' : 'Spots available';
	}

	public static function can_mix_in_cart( bool $adding_is_event, bool $cart_has_event, bool $cart_has_non_event ): bool {
		if ( $adding_is_event && $cart_has_non_event ) {
			return false;
		}
		if ( ! $adding_is_event && $cart_has_event ) {
			return false;
		}
		return true;
	}

	/**
	 * Evaluates whether adding a product/variation to the cart violates workshop exclusivity rules.
	 *
	 * @param array<int,array{is_event:bool,product_id:int,variation_id:int}> $existing_items
	 * @return array{allowed:bool,reason:string}
	 */
	public static function evaluate_cart_addition(
		bool $adding_is_event,
		int $adding_product_id,
		int $adding_variation_id,
		array $existing_items,
		bool $single_event_only = false
	): array {
		$has_event     = false;
		$has_non_event = false;

		foreach ( $existing_items as $item ) {
			if ( ! empty( $item['is_event'] ) ) {
				$has_event = true;
			} else {
				$has_non_event = true;
			}
		}

		if ( ! self::can_mix_in_cart( $adding_is_event, $has_event, $has_non_event ) ) {
			return [ 'allowed' => false, 'reason' => 'mixed_cart' ];
		}

		if ( $adding_is_event && $single_event_only && $has_event ) {
			foreach ( $existing_items as $item ) {
				if ( empty( $item['is_event'] ) ) {
					continue;
				}
				$ex_pid = (int) ( $item['product_id'] ?? 0 );
				$ex_vid = (int) ( $item['variation_id'] ?? 0 );
				if ( $ex_pid !== $adding_product_id || $ex_vid !== $adding_variation_id ) {
					return [ 'allowed' => false, 'reason' => 'different_event' ];
				}
			}
		}

		return [ 'allowed' => true, 'reason' => 'ok' ];
	}

	/**
	 * Pure helper to simplify Classic WooCommerce checkout fields for workshop orders:
	 * keeps only First Name, Last Name, Phone (required), and Email (required).
	 */
	public static function simplify_checkout_fields_array( array $fields ): array {
		$billing = isset( $fields['billing'] ) && is_array( $fields['billing'] ) ? $fields['billing'] : [];
		$keep    = [
			'billing_first_name' => [
				'priority'     => 10,
				'required'     => true,
				'class'        => [ 'form-row-first' ],
				'autocomplete' => 'given-name',
			],
			'billing_last_name'  => [
				'priority'     => 20,
				'required'     => true,
				'class'        => [ 'form-row-last' ],
				'autocomplete' => 'family-name',
			],
			'billing_phone'      => [
				'priority'     => 30,
				'required'     => true,
				'class'        => [ 'form-row-first' ],
				'autocomplete' => 'tel',
				'type'         => 'tel',
			],
			'billing_email'      => [
				'priority'     => 40,
				'required'     => true,
				'class'        => [ 'form-row-last' ],
				'autocomplete' => 'email',
				'type'         => 'email',
			],
		];

		$new_billing = [];
		foreach ( $keep as $key => $overrides ) {
			if ( isset( $billing[ $key ] ) && is_array( $billing[ $key ] ) ) {
				$field = array_merge( $billing[ $key ], $overrides );
				if ( $key === 'billing_phone' ) {
					$field['custom_attributes'] = array_merge(
						isset( $field['custom_attributes'] ) && is_array( $field['custom_attributes'] ) ? $field['custom_attributes'] : [],
						[ 'inputmode' => 'tel', 'enterkeyhint' => 'next' ]
					);
				} elseif ( $key === 'billing_email' ) {
					$field['custom_attributes'] = array_merge(
						isset( $field['custom_attributes'] ) && is_array( $field['custom_attributes'] ) ? $field['custom_attributes'] : [],
						[ 'autocorrect' => 'off', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'enterkeyhint' => 'done' ]
					);
				}
				$new_billing[ $key ] = $field;
			}
		}

		$fields['billing']  = $new_billing;
		$fields['shipping'] = [];
		$fields['order']    = [];

		return $fields;
	}

	/**
	 * Resolves a valid, allowed ISO country code for simplified workshop checkouts where
	 * the billing country field is omitted/hidden. Keeps an already-valid allowed country
	 * when present, otherwise falls back to the store base country or first allowed country.
	 *
	 * @param string               $current_country   Posted or customer billing country code.
	 * @param string               $base_country      Store base country code.
	 * @param array<string,string> $allowed_countries Map of allowed country codes => names.
	 */
	public static function resolve_fallback_billing_country(
		string $current_country,
		string $base_country,
		array $allowed_countries = []
	): string {
		$current = strtoupper( trim( $current_country ) );
		$base    = strtoupper( trim( $base_country ) );

		if ( empty( $allowed_countries ) ) {
			return $current !== '' ? $current : $base;
		}

		if ( $current !== '' && array_key_exists( $current, $allowed_countries ) ) {
			return $current;
		}
		if ( $base !== '' && array_key_exists( $base, $allowed_countries ) ) {
			return $base;
		}

		$first = array_key_first( $allowed_countries );
		return is_string( $first ) ? $first : ( $base !== '' ? $base : $current );
	}

	/**
	 * Pure helper to filter available payment gateways for workshop vs standard orders.
	 */
	public static function filter_payment_gateways_array(
		array $gateways,
		bool $is_event_order,
		array $disabled_ids,
		bool $test_mode,
		bool $is_admin,
		bool $allow_bacs_for_admins = false
	): array {
		if ( ! $is_event_order ) {
			unset( $gateways['wooevents_test'] );
			return $gateways;
		}

		foreach ( $disabled_ids as $gw_id ) {
			if ( $gw_id === 'bacs' && $test_mode && $is_admin && $allow_bacs_for_admins ) {
				continue;
			}
			unset( $gateways[ $gw_id ] );
		}

		if ( ! $test_mode || ! $is_admin ) {
			unset( $gateways['wooevents_test'] );
		}

		return $gateways;
	}

	public static function evaluate_ticket_state( array $ticket, string $order_status, string $expected_event_key = '' ): array {
		$paid_statuses    = [ 'processing', 'completed' ];
		$pending_statuses = [ 'on-hold', 'pending' ];

		if ( in_array( $order_status, $pending_statuses, true ) ) {
			return [ 'code' => 'unpaid', 'ok' => false ];
		}
		if ( ! in_array( $order_status, $paid_statuses, true ) ) {
			return [ 'code' => 'cancelled', 'ok' => false ];
		}

		if ( $expected_event_key !== '' ) {
			$parts       = explode( ':', $expected_event_key, 2 );
			$exp_product = (int) ( $parts[0] ?? 0 );
			$exp_var     = $parts[1] ?? 'all';
			$t_product   = (int) ( $ticket['product_id'] ?? 0 );
			$t_var       = (int) ( $ticket['variation_id'] ?? 0 );

			if ( $t_product !== $exp_product ) {
				return [ 'code' => 'wrong_event', 'ok' => false ];
			}
			if ( $exp_var !== 'all' && $t_var !== (int) $exp_var ) {
				return [ 'code' => 'wrong_event', 'ok' => false ];
			}
		}

		if ( ! empty( $ticket['checked_in_at'] ) ) {
			return [ 'code' => 'checked_in', 'ok' => false ];
		}

		return [ 'code' => 'valid', 'ok' => true ];
	}

	/**
	 * Whether staff may write a check-in for a ticket in this state.
	 * A single seat needs a fully valid ticket; "check in the rest of the order" is also fine
	 * when the scanned seat is already checked in.
	 */
	public static function can_check_in( string $state_code, bool $all_seats ): bool {
		if ( $state_code === 'valid' ) {
			return true;
		}
		return $all_seats && $state_code === 'checked_in';
	}

	/**
	 * The scan page submits the check-in form by itself only for a fresh, valid scan.
	 * Never after an undo (it would undo the undo) and never in preview mode.
	 */
	public static function should_auto_submit_checkin( bool $auto_enabled, bool $is_preview, bool $just_undone, string $state_code ): bool {
		return $auto_enabled && ! $is_preview && ! $just_undone && $state_code === 'valid';
	}

	/**
	 * Parses a MySQL datetime that WordPress stored in the site time zone (current_time( 'mysql' )).
	 * strtotime() would read it as UTC and shift it by the site's UTC offset.
	 */
	public static function local_mysql_to_timestamp( string $mysql, ?DateTimeZone $tz = null ): int {
		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $mysql, $tz ?? self::site_timezone() );
		return $dt instanceof DateTimeImmutable ? $dt->getTimestamp() : 0;
	}

	public static function site_timezone(): DateTimeZone {
		if ( function_exists( 'wp_timezone' ) ) {
			return wp_timezone();
		}
		return new DateTimeZone( 'Europe/Athens' );
	}

	/**
	 * Deterministic fallback parser for event date & time from variation labels like
	 * "20/12/2026 • 18:00" or "2026-12-20 18:30".
	 */
	public static function parse_event_datetime_from_text( string $text, ?DateTimeZone $tz = null ): ?DateTimeImmutable {
		$text = trim( $text );
		if ( $text === '' ) {
			return null;
		}
		$tz = $tz ?? self::site_timezone();

		$year  = 0;
		$month = 0;
		$day   = 0;

		if ( preg_match( '/\b(20\d{2})[-\/\.](\d{1,2})[-\/\.](\d{1,2})\b/', $text, $m ) ) {
			$year  = (int) $m[1];
			$month = (int) $m[2];
			$day   = (int) $m[3];
		} elseif ( preg_match( '/\b(\d{1,2})[-\/\.](\d{1,2})[-\/\.](20\d{2})\b/', $text, $m ) ) {
			$day   = (int) $m[1];
			$month = (int) $m[2];
			$year  = (int) $m[3];
		} else {
			return null;
		}

		if ( ! checkdate( $month, $day, $year ) ) {
			return null;
		}

		$hour   = 10;
		$minute = 0;
		if ( preg_match( '/\b([01]?\d|2[0-3]):([0-5]\d)\b/', $text, $tm ) ) {
			$hour   = (int) $tm[1];
			$minute = (int) $tm[2];
		}

		$str = sprintf( '%04d-%02d-%02d %02d:%02d:00', $year, $month, $day, $hour, $minute );
		$dt  = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $str, $tz );
		return $dt instanceof DateTimeImmutable ? $dt : null;
	}

	public static function resolve_event_datetime( string $meta_date, string $meta_time = '', string $fallback_text = '', ?DateTimeZone $tz = null ): ?DateTimeImmutable {
		$tz        = $tz ?? self::site_timezone();
		$meta_date = trim( $meta_date );
		$meta_time = trim( $meta_time );

		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $meta_date, $dm ) ) {
			$y = (int) $dm[1];
			$m = (int) $dm[2];
			$d = (int) $dm[3];
			if ( checkdate( $m, $d, $y ) ) {
				$h   = 10;
				$min = 0;
				if ( preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $meta_time, $tm ) ) {
					$h   = (int) $tm[1];
					$min = (int) $tm[2];
				}
				$str = sprintf( '%04d-%02d-%02d %02d:%02d:00', $y, $m, $d, $h, $min );
				$dt  = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $str, $tz );
				if ( $dt instanceof DateTimeImmutable ) {
					return $dt;
				}
			}
		}

		return self::parse_event_datetime_from_text( $fallback_text, $tz );
	}

	public static function format_duration_label( int $minutes, bool $is_greek ): string {
		if ( $minutes <= 0 ) {
			return '';
		}
		$hours = intdiv( $minutes, 60 );
		$mins  = $minutes % 60;

		if ( $hours > 0 && $mins > 0 ) {
			if ( $is_greek ) {
				return sprintf( '%d %s & %d λεπτά', $hours, $hours === 1 ? 'ώρα' : 'ώρες', $mins );
			}
			return sprintf( '%dh %dm', $hours, $mins );
		}
		if ( $hours > 0 ) {
			if ( $is_greek ) {
				return sprintf( '%d %s', $hours, $hours === 1 ? 'ώρα' : 'ώρες' );
			}
			return sprintf( '%d %s', $hours, $hours === 1 ? 'hour' : 'hours' );
		}
		return $is_greek ? sprintf( '%d λεπτά', $mins ) : sprintf( '%d min', $mins );
	}

	/**
	 * Resolves full workshop details by cascading Variation meta -> Product meta -> Global Settings -> Fallbacks.
	 */
	public static function get_event_details( int $product_id, int $variation_id = 0, string $variation_label = '' ): array {
		$product   = function_exists( 'wc_get_product' ) && $product_id > 0 ? wc_get_product( $product_id ) : null;
		$variation = function_exists( 'wc_get_product' ) && $variation_id > 0 ? wc_get_product( $variation_id ) : null;

		$title = $product instanceof WC_Product ? $product->get_name() : '';

		if ( $variation_label === '' && $variation instanceof WC_Product_Variation && function_exists( 'wc_get_formatted_variation' ) ) {
			$variation_label = trim( wp_strip_all_tags( wc_get_formatted_variation( $variation, true, false, false ) ) );
		}

		$var_date = $variation instanceof WC_Product ? (string) $variation->get_meta( self::META_EVENT_DATE ) : '';
		$var_time = $variation instanceof WC_Product ? (string) $variation->get_meta( self::META_EVENT_TIME ) : '';
		$var_dur  = $variation instanceof WC_Product ? (string) $variation->get_meta( self::META_EVENT_DURATION ) : '';
		$var_loc  = $variation instanceof WC_Product ? (string) $variation->get_meta( self::META_LOCATION_NAME ) : '';

		$prod_date = $product instanceof WC_Product ? (string) $product->get_meta( self::META_EVENT_DATE ) : '';
		$prod_time = $product instanceof WC_Product ? (string) $product->get_meta( self::META_EVENT_TIME ) : '';
		$prod_dur  = $product instanceof WC_Product ? (string) $product->get_meta( self::META_EVENT_DURATION ) : '';
		$prod_loc  = $product instanceof WC_Product ? (string) $product->get_meta( self::META_LOCATION_NAME ) : '';
		$prod_addr = $product instanceof WC_Product ? (string) $product->get_meta( self::META_LOCATION_ADDRESS ) : '';
		$prod_maps = $product instanceof WC_Product ? (string) $product->get_meta( self::META_MAPS_URL ) : '';
		$prod_inst = $product instanceof WC_Product ? (string) $product->get_meta( self::META_INSTRUCTOR ) : '';
		$prod_info = $product instanceof WC_Product ? (string) $product->get_meta( self::META_EXTRA_INFO ) : '';
		$prod_rev  = $product instanceof WC_Product ? (string) $product->get_meta( self::META_REVIEW_URL ) : '';

		$meta_date = $var_date !== '' ? $var_date : $prod_date;
		$meta_time = $var_time !== '' ? $var_time : $prod_time;

		$tz       = self::site_timezone();
		$start_dt = self::resolve_event_datetime( $meta_date, $meta_time, $variation_label, $tz );

		$default_dur = class_exists( 'WooEvents_Settings' ) ? WooEvents_Settings::get_int( 'default_duration_min', 0, 1440 ) : 120;
		if ( $var_dur !== '' && (int) $var_dur > 0 ) {
			$duration_min = (int) $var_dur;
		} elseif ( $prod_dur !== '' && (int) $prod_dur > 0 ) {
			$duration_min = (int) $prod_dur;
		} else {
			$duration_min = $default_dur;
		}

		$end_dt = null;
		if ( $start_dt instanceof DateTimeImmutable ) {
			$end_dt = $start_dt->modify( '+' . max( 30, $duration_min > 0 ? $duration_min : 120 ) . ' minutes' );
		}

		$location_name = $var_loc !== ''
			? $var_loc
			: ( $prod_loc !== '' ? $prod_loc : ( class_exists( 'WooEvents_Settings' ) ? (string) WooEvents_Settings::get( 'default_location_name', '' ) : '' ) );

		$location_address = $prod_addr !== ''
			? $prod_addr
			: ( class_exists( 'WooEvents_Settings' ) ? (string) WooEvents_Settings::get( 'default_location_address', '' ) : '' );

		$maps_url = $prod_maps !== ''
			? $prod_maps
			: ( class_exists( 'WooEvents_Settings' ) ? (string) WooEvents_Settings::get( 'default_maps_url', '' ) : '' );

		$extra_info = $prod_info !== ''
			? $prod_info
			: ( class_exists( 'WooEvents_Settings' ) ? (string) WooEvents_Settings::get( 'completed_what_to_bring', '' ) : '' );

		$event_url = $product instanceof WC_Product ? (string) $product->get_permalink() : '';
		if ( $event_url === '' && function_exists( 'home_url' ) ) {
			$event_url = home_url( '/' );
		}

		$review_url = $prod_rev;
		if ( $review_url === '' && class_exists( 'WooEvents_Settings' ) ) {
			$review_url = (string) WooEvents_Settings::get( 'default_review_url', '' );
		}
		if ( $review_url === '' && $product instanceof WC_Product ) {
			$review_url = rtrim( (string) $product->get_permalink(), '/' ) . '/#reviews';
		}

		$date_fmt = '';
		$time_fmt = '';
		if ( $start_dt instanceof DateTimeImmutable ) {
			$date_fmt = function_exists( 'wp_date' )
				? wp_date( 'l, d/m/Y', $start_dt->getTimestamp(), $tz )
				: $start_dt->format( 'd/m/Y' );
			$time_fmt = $start_dt->format( 'H:i' );
		}

		$datetime_fmt = trim( $date_fmt . ( $time_fmt !== '' ? ' • ' . $time_fmt : '' ) );
		if ( $datetime_fmt === '' && $variation_label !== '' ) {
			$datetime_fmt = $variation_label;
		}

		return [
			'product_id'       => $product_id,
			'variation_id'     => $variation_id,
			'title'            => $title,
			'variation_label'  => $variation_label,
			'start_dt'         => $start_dt,
			'end_dt'           => $end_dt,
			'date_formatted'   => $date_fmt,
			'time_formatted'   => $time_fmt,
			'datetime_display' => $datetime_fmt,
			'duration_min'     => $duration_min,
			'duration_label'   => self::format_duration_label( $duration_min, self::is_greek() ),
			'location_name'    => $location_name,
			'location_address' => $location_address,
			'maps_url'         => $maps_url,
			'instructor'       => $prod_inst,
			'extra_info'       => $extra_info,
			'event_url'        => $event_url,
			'review_url'       => $review_url,
		];
	}

	/**
	 * Evaluates whether an automated email (reminder or review) is due right now.
	 *
	 * @return string One of: 'due', 'too_early', 'too_late', 'booked_late', 'expired'
	 */
	public static function evaluate_scheduled_email_window(
		string $email_type,
		int $event_start_ts,
		int $event_end_ts,
		int $order_created_ts,
		int $now_ts,
		int $hours_offset
	): string {
		$offset_sec = max( 1, $hours_offset ) * 3600;

		if ( $email_type === 'reminder' ) {
			$trigger_ts = $event_start_ts - $offset_sec;
			if ( $now_ts >= $event_start_ts ) {
				return 'too_late';
			}
			if ( $order_created_ts >= $trigger_ts ) {
				return 'booked_late';
			}
			if ( $now_ts < $trigger_ts ) {
				return 'too_early';
			}
			return 'due';
		}

		if ( $email_type === 'review' ) {
			$base_ts    = $event_end_ts > $event_start_ts ? $event_end_ts : $event_start_ts;
			$trigger_ts = $base_ts + $offset_sec;
			$expiry_ts  = $trigger_ts + ( 7 * 86400 );
			if ( $now_ts < $trigger_ts ) {
				return 'too_early';
			}
			if ( $now_ts > $expiry_ts ) {
				return 'expired';
			}
			return 'due';
		}

		return 'too_early';
	}

	public static function replace_placeholders( string $template, array $vars ): string {
		if ( $template === '' || empty( $vars ) ) {
			return $template;
		}
		return strtr( $template, $vars );
	}

	/**
	 * Deduplicates venue name and street address for display when both fields hold the same text
	 * or one already includes the other. Keeps the raw fields untouched for merge tags.
	 *
	 * @return array{name:string,address:string}
	 */
	public static function format_location_parts( string $name, string $address ): array {
		$name    = trim( $name );
		$address = trim( $address );

		if ( $name === '' || $address === '' ) {
			return [ 'name' => $name, 'address' => $address ];
		}

		$normalize = static function ( string $s ): string {
			$s = preg_replace( '/\s+/u', ' ', trim( $s ) );
			$s = is_string( $s ) ? $s : '';
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		};

		$norm_name = $normalize( $name );
		$norm_addr = $normalize( $address );

		if ( $norm_name === $norm_addr || strpos( $norm_name, $norm_addr ) !== false ) {
			return [ 'name' => $name, 'address' => '' ];
		}
		if ( strpos( $norm_addr, $norm_name ) !== false ) {
			return [ 'name' => $address, 'address' => '' ];
		}

		return [ 'name' => $name, 'address' => $address ];
	}

	public static function build_google_calendar_url( array $details ): string {
		if ( empty( $details['start_dt'] ) || ! $details['start_dt'] instanceof DateTimeImmutable ) {
			return '';
		}
		$utc   = new DateTimeZone( 'UTC' );
		$start = $details['start_dt']->setTimezone( $utc );
		$end   = ( ! empty( $details['end_dt'] ) && $details['end_dt'] instanceof DateTimeImmutable )
			? $details['end_dt']->setTimezone( $utc )
			: $start->modify( '+120 minutes' );

		$loc      = self::format_location_parts( (string) ( $details['location_name'] ?? '' ), (string) ( $details['location_address'] ?? '' ) );
		$location = trim(
			$loc['name']
			. ( $loc['name'] !== '' && $loc['address'] !== '' ? ', ' : '' )
			. $loc['address']
		);

		$desc_parts = [];
		if ( ! empty( $details['variation_label'] ) ) {
			$desc_parts[] = $details['variation_label'];
		}
		if ( ! empty( $details['extra_info'] ) ) {
			$desc_parts[] = $details['extra_info'];
		}
		if ( ! empty( $details['maps_url'] ) ) {
			$desc_parts[] = 'Map: ' . $details['maps_url'];
		}

		$params = [
			'action'   => 'TEMPLATE',
			'text'     => (string) ( $details['title'] ?? 'Workshop' ),
			'dates'    => $start->format( 'Ymd\THis\Z' ) . '/' . $end->format( 'Ymd\THis\Z' ),
			'location' => $location,
			'details'  => implode( "\n\n", $desc_parts ),
		];

		return 'https://calendar.google.com/calendar/render?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
	}

	public static function build_ics_content( array $details, string $uid, string $extra_description = '' ): string {
		if ( empty( $details['start_dt'] ) || ! $details['start_dt'] instanceof DateTimeImmutable ) {
			return '';
		}
		$utc   = new DateTimeZone( 'UTC' );
		$now   = new DateTimeImmutable( 'now', $utc );
		$start = $details['start_dt']->setTimezone( $utc );
		$end   = ( ! empty( $details['end_dt'] ) && $details['end_dt'] instanceof DateTimeImmutable )
			? $details['end_dt']->setTimezone( $utc )
			: $start->modify( '+120 minutes' );

		$loc      = self::format_location_parts( (string) ( $details['location_name'] ?? '' ), (string) ( $details['location_address'] ?? '' ) );
		$location = trim(
			$loc['name']
			. ( $loc['name'] !== '' && $loc['address'] !== '' ? ', ' : '' )
			. $loc['address']
		);

		$desc_parts = [];
		if ( ! empty( $details['variation_label'] ) ) {
			$desc_parts[] = $details['variation_label'];
		}
		if ( $extra_description !== '' ) {
			$desc_parts[] = $extra_description;
		}
		if ( ! empty( $details['extra_info'] ) ) {
			$desc_parts[] = $details['extra_info'];
		}
		if ( ! empty( $details['maps_url'] ) ) {
			$desc_parts[] = $details['maps_url'];
		}

		$esc = static function ( string $s ): string {
			$s = str_replace( [ '\\', ';', ',', "\r\n", "\r", "\n" ], [ '\\\\', '\;', '\,', '\n', '\n', '\n' ], $s );
			return $s;
		};

		$summary = $esc( (string) ( $details['title'] ?? 'Workshop' ) );
		$loc_esc = $esc( $location );
		$desc    = $esc( implode( "\n\n", $desc_parts ) );
		$host    = function_exists( 'wp_parse_url' ) && function_exists( 'home_url' )
			? (string) wp_parse_url( home_url(), PHP_URL_HOST )
			: 'wooevents.local';

		$lines = [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//WooEvents//Workshop Ticket//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'BEGIN:VEVENT',
			'UID:' . preg_replace( '/[^A-Za-z0-9\-_]/', '', $uid ) . '@' . $host,
			'DTSTAMP:' . $now->format( 'Ymd\THis\Z' ),
			'DTSTART:' . $start->format( 'Ymd\THis\Z' ),
			'DTEND:' . $end->format( 'Ymd\THis\Z' ),
			'SUMMARY:' . $summary,
		];
		if ( $loc_esc !== '' ) {
			$lines[] = 'LOCATION:' . $loc_esc;
		}
		if ( $desc !== '' ) {
			$lines[] = 'DESCRIPTION:' . $desc;
		}
		$lines[] = 'BEGIN:VALARM';
		$lines[] = 'TRIGGER:-P1D';
		$lines[] = 'ACTION:DISPLAY';
		$lines[] = 'DESCRIPTION:' . $summary;
		$lines[] = 'END:VALARM';
		$lines[] = 'END:VEVENT';
		$lines[] = 'END:VCALENDAR';

		return implode( "\r\n", $lines ) . "\r\n";
	}

	public static function get_verify_url( string $code, string $sig ): string {
		return add_query_arg(
			[
				'we_verify' => $code,
				'sig'       => $sig,
			],
			home_url( '/' )
		);
	}

	public static function get_qr_image_url( string $code, string $sig ): string {
		return add_query_arg(
			[
				'we_qr' => $code,
				'sig'   => $sig,
			],
			home_url( '/' )
		);
	}

	public static function get_ics_download_url( string $code, string $sig ): string {
		return add_query_arg(
			[
				'we_ics' => $code,
				'sig'    => $sig,
			],
			home_url( '/' )
		);
	}

	public static function get_event_products(): array {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return [];
		}
		return wc_get_products( [
			'limit'      => -1,
			'status'     => [ 'publish', 'draft', 'private' ],
			'meta_key'   => self::META_IS_EVENT,
			'meta_value' => 'yes',
			'orderby'    => 'title',
			'order'      => 'ASC',
		] );
	}

	/**
	 * Filters and deduplicates event participants from ticket rows and live order metadata.
	 *
	 * @param array<int,array<string,mixed>> $ticket_rows Raw rows from wooevents_tickets.
	 * @param array<int,array<string,mixed>> $order_map   Map of order_id => ['status','email','first_name','full_name','order_number','is_test'].
	 * @param string[]                       $allowed_statuses Allowed WC order statuses.
	 * @param bool                           $exclude_test_orders Whether to skip WooEvents test orders.
	 * @return array<int,array<string,mixed>> Unique recipients keyed sequentially.
	 */
	public static function collect_event_recipients_from_rows(
		array $ticket_rows,
		array $order_map,
		array $allowed_statuses = [ 'processing', 'completed' ],
		bool $exclude_test_orders = false
	): array {
		$by_email = [];

		foreach ( $ticket_rows as $t ) {
			$order_id = (int) ( $t['order_id'] ?? 0 );
			if ( $order_id <= 0 || ! isset( $order_map[ $order_id ] ) || ! is_array( $order_map[ $order_id ] ) ) {
				continue;
			}

			$order_info = $order_map[ $order_id ];
			$status     = (string) ( $order_info['status'] ?? '' );
			if ( ! in_array( $status, $allowed_statuses, true ) ) {
				continue;
			}

			$is_test = ! empty( $order_info['is_test'] );
			if ( $exclude_test_orders && $is_test ) {
				continue;
			}

			$raw_email = trim( (string) ( $order_info['email'] ?? '' ) );
			if ( $raw_email === '' ) {
				$raw_email = trim( (string) ( $t['customer_email'] ?? '' ) );
			}
			if ( $raw_email === '' || filter_var( $raw_email, FILTER_VALIDATE_EMAIL ) === false ) {
				continue;
			}

			$email_key = strtolower( $raw_email );

			$full_name = trim( (string) ( $order_info['full_name'] ?? '' ) );
			if ( $full_name === '' ) {
				$full_name = trim( (string) ( $t['customer_name'] ?? '' ) );
			}
			$first_name = trim( (string) ( $order_info['first_name'] ?? '' ) );
			if ( $first_name === '' && $full_name !== '' ) {
				$parts      = preg_split( '/\s+/', $full_name );
				$first_name = is_array( $parts ) && isset( $parts[0] ) ? $parts[0] : '';
			}
			$order_number = trim( (string) ( $order_info['order_number'] ?? '' ) );
			if ( $order_number === '' ) {
				$order_number = (string) $order_id;
			}

			if ( ! isset( $by_email[ $email_key ] ) ) {
				$by_email[ $email_key ] = [
					'email'                   => $raw_email,
					'customer_name'           => $full_name,
					'customer_first_name'     => $first_name,
					'seats_count'             => 0,
					'order_ids'               => [],
					'order_numbers'           => [],
					'order_statuses'          => [],
					'is_test'                 => $is_test,
					'primary_product_id'      => (int) ( $t['product_id'] ?? 0 ),
					'primary_variation_id'    => (int) ( $t['variation_id'] ?? 0 ),
					'primary_variation_label' => (string) ( $t['variation_label'] ?? '' ),
					'tickets'                 => [],
				];
			} else {
				if ( ! $is_test ) {
					$by_email[ $email_key ]['is_test'] = false;
				}
				if ( $by_email[ $email_key ]['customer_name'] === '' && $full_name !== '' ) {
					$by_email[ $email_key ]['customer_name'] = $full_name;
				}
				if ( $by_email[ $email_key ]['customer_first_name'] === '' && $first_name !== '' ) {
					$by_email[ $email_key ]['customer_first_name'] = $first_name;
				}
			}

			$by_email[ $email_key ]['seats_count']++;
			$by_email[ $email_key ]['tickets'][] = $t;
			if ( ! in_array( $order_id, $by_email[ $email_key ]['order_ids'], true ) ) {
				$by_email[ $email_key ]['order_ids'][]      = $order_id;
				$by_email[ $email_key ]['order_numbers'][]  = $order_number;
				$by_email[ $email_key ]['order_statuses'][] = $status;
			}
		}

		return array_values( $by_email );
	}

	/**
	 * Validates required inputs for sending an important event update email.
	 *
	 * @return array{ok:bool,errors:string[]}
	 */
	public static function validate_event_update_payload( int $product_id, string $subject, string $message ): array {
		$errors = [];
		if ( $product_id <= 0 ) {
			$errors[] = 'missing_event';
		}
		if ( trim( $subject ) === '' ) {
			$errors[] = 'missing_subject';
		}
		if ( trim( $message ) === '' ) {
			$errors[] = 'missing_message';
		}
		return [
			'ok'     => empty( $errors ),
			'errors' => $errors,
		];
	}
}
