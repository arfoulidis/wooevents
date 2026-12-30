<?php

defined( 'ABSPATH' ) || exit;

class WooEvents_Product {
	public static function init(): void {
		add_filter( 'product_type_options', [ __CLASS__, 'add_event_type_option' ] );
		add_action( 'woocommerce_process_product_meta', [ __CLASS__, 'save_event_meta' ] );

		add_filter( 'woocommerce_product_data_tabs', [ __CLASS__, 'add_product_data_tab' ] );
		add_action( 'woocommerce_product_data_panels', [ __CLASS__, 'render_product_data_panel' ] );
		add_action( 'woocommerce_product_after_variable_attributes', [ __CLASS__, 'render_variation_fields' ], 15, 3 );
		add_action( 'woocommerce_save_product_variation', [ __CLASS__, 'save_variation_fields' ], 15, 2 );
		add_action( 'admin_footer', [ __CLASS__, 'render_product_admin_script' ] );

		add_filter( 'woocommerce_get_availability_text', [ __CLASS__, 'filter_availability_text' ], 20, 2 );
		add_filter( 'woocommerce_get_availability_class', [ __CLASS__, 'filter_availability_class' ], 20, 2 );
		add_filter( 'woocommerce_post_class', [ __CLASS__, 'add_product_class' ], 20, 2 );
		add_filter( 'woocommerce_dropdown_variation_attribute_options_html', [ __CLASS__, 'wrap_variation_dropdown' ], 20, 2 );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
	}

	public static function add_event_type_option( array $options ): array {
		$options['wooevents_is_event'] = [
			'id'            => WooEvents_Helpers::META_IS_EVENT,
			'wrapper_class' => 'show_if_simple show_if_variable',
			'label'         => WooEvents_Helpers::t( 'Εισιτήριο Event / Workshop', 'Event / Workshop Ticket' ),
			'description'   => WooEvents_Helpers::t(
				'Ενεργοποιεί κουμπιά ημερομηνιών, κείμενο θέσεων, QR εισιτήρια, απλό checkout, αποκλειστικό καλάθι και αυτόματα emails.',
				'Enables push-button date options, spot availability text, QR tickets, simplified checkout, exclusive cart, and automated emails.'
			),
			'default'       => 'no',
		];
		return $options;
	}

	public static function add_product_data_tab( array $tabs ): array {
		$tabs['wooevents_event_data'] = [
			'label'    => WooEvents_Helpers::t( 'Workshop / Event', 'Workshop / Event' ),
			'target'   => 'wooevents_event_product_data',
			'class'    => [ 'show_if_simple', 'show_if_variable', 'wooevents_tab' ],
			'priority' => 25,
		];
		return $tabs;
	}

	public static function render_product_data_panel(): void {
		global $post;
		$product = $post ? wc_get_product( $post->ID ) : null;
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$event_date = (string) $product->get_meta( WooEvents_Helpers::META_EVENT_DATE );
		$event_time = (string) $product->get_meta( WooEvents_Helpers::META_EVENT_TIME );
		$duration   = (string) $product->get_meta( WooEvents_Helpers::META_EVENT_DURATION );
		$location   = (string) $product->get_meta( WooEvents_Helpers::META_LOCATION_NAME );
		$address    = (string) $product->get_meta( WooEvents_Helpers::META_LOCATION_ADDRESS );
		$maps_url   = (string) $product->get_meta( WooEvents_Helpers::META_MAPS_URL );
		$instructor = (string) $product->get_meta( WooEvents_Helpers::META_INSTRUCTOR );
		$extra_info = (string) $product->get_meta( WooEvents_Helpers::META_EXTRA_INFO );
		$review_url = (string) $product->get_meta( WooEvents_Helpers::META_REVIEW_URL );

		$default_loc = WooEvents_Settings::get( 'default_location_name', '' );
		$default_dur = WooEvents_Settings::get_int( 'default_duration_min', 0, 1440 );
		?>
		<div id="wooevents_event_product_data" class="panel woocommerce_options_panel hidden">
			<div class="options_group">
				<p class="form-field" style="background:#f6f7f7;padding:10px 12px;margin:10px 12px;border-left:3px solid #2d4a3e;">
					<?php echo esc_html( WooEvents_Helpers::t(
						'Αυτά τα στοιχεία εμφανίζονται στο email επιβεβαίωσης (με QR & ημερολόγιο) και χρησιμοποιούνται για τα αυτόματα emails υπενθύμισης (1 μέρα πριν) και αξιολόγησης (24 ώρες μετά). Για μεταβλητά προϊόντα με πολλές ημερομηνίες, όρισε ημερομηνία & ώρα μέσα σε κάθε παραλλαγή.',
						'These details appear in the ticket confirmation email (with QR & calendar links) and drive automated 1-day reminder and 24h post-event review emails. For variable products with multiple dates, set date & time inside each variation.'
					) ); ?>
				</p>

				<p class="form-field">
					<label for="wooevents_event_date"><?php echo esc_html( WooEvents_Helpers::t( 'Ημερομηνία Workshop', 'Workshop Date' ) ); ?></label>
					<input type="date" id="wooevents_event_date" name="<?php echo esc_attr( WooEvents_Helpers::META_EVENT_DATE ); ?>" value="<?php echo esc_attr( $event_date ); ?>" class="short" />
					<span class="description"><?php echo esc_html( WooEvents_Helpers::t( 'Για απλά προϊόντα (ή προεπιλογή αν δεν οριστεί στην παραλλαγή).', 'For simple products (or fallback if not set per variation).' ) ); ?></span>
				</p>

				<p class="form-field">
					<label for="wooevents_event_time"><?php echo esc_html( WooEvents_Helpers::t( 'Ώρα Έναρξης', 'Start Time' ) ); ?></label>
					<input type="time" id="wooevents_event_time" name="<?php echo esc_attr( WooEvents_Helpers::META_EVENT_TIME ); ?>" value="<?php echo esc_attr( $event_time ); ?>" class="short" />
				</p>

				<p class="form-field">
					<label for="wooevents_event_duration"><?php echo esc_html( WooEvents_Helpers::t( 'Διάρκεια (λεπτά)', 'Duration (minutes)' ) ); ?></label>
					<input type="number" min="0" max="1440" step="5" id="wooevents_event_duration" name="<?php echo esc_attr( WooEvents_Helpers::META_EVENT_DURATION ); ?>" value="<?php echo esc_attr( $duration ); ?>" placeholder="<?php echo esc_attr( (string) $default_dur ); ?>" class="short" />
					<span class="description"><?php echo esc_html( WooEvents_Helpers::t( 'Άφησε κενό για χρήση της προεπιλογής από τις Ρυθμίσεις.', 'Leave blank to use default duration from Settings.' ) ); ?></span>
				</p>
			</div>

			<div class="options_group">
				<?php
				woocommerce_wp_text_input( [
					'id'          => WooEvents_Helpers::META_LOCATION_NAME,
					'label'       => WooEvents_Helpers::t( 'Χώρος / Τοποθεσία', 'Venue / Location Name' ),
					'value'       => $location,
					'placeholder' => $default_loc !== '' ? $default_loc : WooEvents_Helpers::t( 'π.χ. Studio Airplants', 'e.g. Studio Name' ),
					'description' => WooEvents_Helpers::t( 'Άφησε κενό για τον προεπιλεγμένο χώρο από τις Ρυθμίσεις.', 'Leave empty to use default location from Settings.' ),
					'desc_tip'    => true,
				] );

				woocommerce_wp_text_input( [
					'id'          => WooEvents_Helpers::META_LOCATION_ADDRESS,
					'label'       => WooEvents_Helpers::t( 'Διεύθυνση Χώρου', 'Venue Address' ),
					'value'       => $address,
					'placeholder' => WooEvents_Helpers::t( 'π.χ. Ερμού 45, Αθήνα', 'e.g. 45 Main St, Athens' ),
					'description' => WooEvents_Helpers::t( 'Άφησε κενό για την προεπιλεγμένη διεύθυνση.', 'Leave empty to use default address.' ),
					'desc_tip'    => true,
				] );

				woocommerce_wp_text_input( [
					'id'          => WooEvents_Helpers::META_MAPS_URL,
					'label'       => WooEvents_Helpers::t( 'Σύνδεσμος Google Maps', 'Google Maps Link' ),
					'value'       => $maps_url,
					'placeholder' => 'https://maps.google.com/...',
					'type'        => 'url',
					'description' => WooEvents_Helpers::t( 'Άφησε κενό για τον προεπιλεγμένο σύνδεσμο χάρτη.', 'Leave empty to use default map URL.' ),
					'desc_tip'    => true,
				] );

				woocommerce_wp_text_input( [
					'id'          => WooEvents_Helpers::META_INSTRUCTOR,
					'label'       => WooEvents_Helpers::t( 'Εισηγητής / Host', 'Instructor / Host' ),
					'value'       => $instructor,
					'placeholder' => WooEvents_Helpers::t( 'Προαιρετικό', 'Optional' ),
				] );
				?>
			</div>

			<div class="options_group">
				<?php
				woocommerce_wp_textarea_input( [
					'id'          => WooEvents_Helpers::META_EXTRA_INFO,
					'label'       => WooEvents_Helpers::t( 'Τι να φέρουν / Πληροφορίες', 'What to Bring / Extra Info' ),
					'value'       => $extra_info,
					'rows'        => 3,
					'placeholder' => WooEvents_Helpers::t( 'Άφησε κενό για χρήση του προεπιλεγμένου κειμένου από τις Ρυθμίσεις Email.', 'Leave empty to use default text from Email Settings.' ),
				] );

				woocommerce_wp_text_input( [
					'id'          => WooEvents_Helpers::META_REVIEW_URL,
					'label'       => WooEvents_Helpers::t( 'Σύνδεσμος Αξιολόγησης', 'Review Link URL' ),
					'value'       => $review_url,
					'placeholder' => 'https://g.page/r/...',
					'type'        => 'url',
					'description' => WooEvents_Helpers::t( 'Προαιρετικό link (π.χ. Google Reviews). Αν μείνει κενό, χρησιμοποιείται η προεπιλογή Ρυθμίσεων ή η σελίδα προϊόντος (#reviews).', 'Optional review link (e.g. Google Reviews). Falls back to Settings default or product #reviews.' ),
					'desc_tip'    => true,
				] );
				?>
			</div>
		</div>
		<?php
	}

	public static function render_variation_fields( int $loop, array $variation_data, WP_Post $variation ): void {
		$var_product = wc_get_product( $variation->ID );
		if ( ! $var_product instanceof WC_Product ) {
			return;
		}

		$parent_id = $var_product->get_parent_id();
		$is_event  = $parent_id ? WooEvents_Helpers::is_event_product( $parent_id ) : false;

		$v_date = (string) $var_product->get_meta( WooEvents_Helpers::META_EVENT_DATE );
		$v_time = (string) $var_product->get_meta( WooEvents_Helpers::META_EVENT_TIME );
		$v_dur  = (string) $var_product->get_meta( WooEvents_Helpers::META_EVENT_DURATION );
		$v_loc  = (string) $var_product->get_meta( WooEvents_Helpers::META_LOCATION_NAME );
		?>
		<div class="wooevents-variation-fields" style="<?php echo $is_event ? '' : 'display:none;'; ?>clear:both;padding:10px 12px;margin:8px 0;background:#f7f6f2;border:1px solid #dcdcde;border-radius:4px;">
			<p style="margin:0 0 8px;font-weight:600;color:#2d4a3e;">
				<?php echo esc_html( WooEvents_Helpers::t( 'WooEvents — Ημερομηνία & Ώρα Παραλλαγής (για Υπενθύμιση, Αξιολόγηση & Ημερολόγιο)', 'WooEvents — Variation Date & Time (for Reminders, Reviews & Calendar)' ) ); ?>
			</p>
			<div style="display:flex;flex-wrap:wrap;gap:12px;">
				<p class="form-row" style="margin:0;flex:1 1 160px;">
					<label for="we_var_date_<?php echo esc_attr( (string) $loop ); ?>" style="display:block;font-size:12px;margin-bottom:4px;">
						<?php echo esc_html( WooEvents_Helpers::t( 'Ημερομηνία', 'Event Date' ) ); ?>
					</label>
					<input type="date" id="we_var_date_<?php echo esc_attr( (string) $loop ); ?>" name="wooevents_var_date[<?php echo esc_attr( (string) $loop ); ?>]" value="<?php echo esc_attr( $v_date ); ?>" style="width:100%;" />
				</p>
				<p class="form-row" style="margin:0;flex:1 1 120px;">
					<label for="we_var_time_<?php echo esc_attr( (string) $loop ); ?>" style="display:block;font-size:12px;margin-bottom:4px;">
						<?php echo esc_html( WooEvents_Helpers::t( 'Ώρα Έναρξης', 'Start Time' ) ); ?>
					</label>
					<input type="time" id="we_var_time_<?php echo esc_attr( (string) $loop ); ?>" name="wooevents_var_time[<?php echo esc_attr( (string) $loop ); ?>]" value="<?php echo esc_attr( $v_time ); ?>" style="width:100%;" />
				</p>
				<p class="form-row" style="margin:0;flex:1 1 120px;">
					<label for="we_var_dur_<?php echo esc_attr( (string) $loop ); ?>" style="display:block;font-size:12px;margin-bottom:4px;">
						<?php echo esc_html( WooEvents_Helpers::t( 'Διάρκεια (λεπτά)', 'Duration (min)' ) ); ?>
					</label>
					<input type="number" min="0" max="1440" step="5" id="we_var_dur_<?php echo esc_attr( (string) $loop ); ?>" name="wooevents_var_duration[<?php echo esc_attr( (string) $loop ); ?>]" value="<?php echo esc_attr( $v_dur ); ?>" placeholder="—" style="width:100%;" />
				</p>
				<p class="form-row" style="margin:0;flex:1 1 180px;">
					<label for="we_var_loc_<?php echo esc_attr( (string) $loop ); ?>" style="display:block;font-size:12px;margin-bottom:4px;">
						<?php echo esc_html( WooEvents_Helpers::t( 'Χώρος (προαιρετικό)', 'Location override' ) ); ?>
					</label>
					<input type="text" id="we_var_loc_<?php echo esc_attr( (string) $loop ); ?>" name="wooevents_var_location[<?php echo esc_attr( (string) $loop ); ?>]" value="<?php echo esc_attr( $v_loc ); ?>" placeholder="—" style="width:100%;" />
				</p>
			</div>
		</div>
		<?php
	}

	public static function save_variation_fields( int $variation_id, int $loop ): void {
		$variation = wc_get_product( $variation_id );
		if ( ! $variation instanceof WC_Product ) {
			return;
		}

		// Nonce verified by WooCommerce before firing woocommerce_save_product_variation.
		if ( isset( $_POST['wooevents_var_date'][ $loop ] ) ) {
			$raw_date = sanitize_text_field( wp_unslash( $_POST['wooevents_var_date'][ $loop ] ) );
			$variation->update_meta_data(
				WooEvents_Helpers::META_EVENT_DATE,
				preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw_date ) ? $raw_date : ''
			);
		}
		if ( isset( $_POST['wooevents_var_time'][ $loop ] ) ) {
			$raw_time = sanitize_text_field( wp_unslash( $_POST['wooevents_var_time'][ $loop ] ) );
			$variation->update_meta_data(
				WooEvents_Helpers::META_EVENT_TIME,
				preg_match( '/^([01]?\d|2[0-3]):[0-5]\d$/', $raw_time ) ? $raw_time : ''
			);
		}
		if ( isset( $_POST['wooevents_var_duration'][ $loop ] ) ) {
			$raw_dur = trim( sanitize_text_field( wp_unslash( $_POST['wooevents_var_duration'][ $loop ] ) ) );
			$variation->update_meta_data(
				WooEvents_Helpers::META_EVENT_DURATION,
				$raw_dur !== '' ? (string) max( 0, min( 1440, (int) $raw_dur ) ) : ''
			);
		}
		if ( isset( $_POST['wooevents_var_location'][ $loop ] ) ) {
			$variation->update_meta_data(
				WooEvents_Helpers::META_LOCATION_NAME,
				sanitize_text_field( wp_unslash( $_POST['wooevents_var_location'][ $loop ] ) )
			);
		}
		$variation->save();
		WooEvents_Verify::clear_event_options_cache();
	}

	public static function save_event_meta( int $post_id ): void {
		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return;
		}
		// Nonce verified by WooCommerce process_product_meta before firing this hook.
		$is_event = ! empty( $_POST[ WooEvents_Helpers::META_IS_EVENT ] ) ? 'yes' : 'no';
		$product->update_meta_data( WooEvents_Helpers::META_IS_EVENT, $is_event );

		$raw_date = isset( $_POST[ WooEvents_Helpers::META_EVENT_DATE ] ) ? sanitize_text_field( wp_unslash( $_POST[ WooEvents_Helpers::META_EVENT_DATE ] ) ) : '';
		$product->update_meta_data(
			WooEvents_Helpers::META_EVENT_DATE,
			preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw_date ) ? $raw_date : ''
		);

		$raw_time = isset( $_POST[ WooEvents_Helpers::META_EVENT_TIME ] ) ? sanitize_text_field( wp_unslash( $_POST[ WooEvents_Helpers::META_EVENT_TIME ] ) ) : '';
		$product->update_meta_data(
			WooEvents_Helpers::META_EVENT_TIME,
			preg_match( '/^([01]?\d|2[0-3]):[0-5]\d$/', $raw_time ) ? $raw_time : ''
		);

		$raw_dur = isset( $_POST[ WooEvents_Helpers::META_EVENT_DURATION ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ WooEvents_Helpers::META_EVENT_DURATION ] ) ) ) : '';
		$product->update_meta_data(
			WooEvents_Helpers::META_EVENT_DURATION,
			$raw_dur !== '' ? (string) max( 0, min( 1440, (int) $raw_dur ) ) : ''
		);

		$text_fields = [
			WooEvents_Helpers::META_LOCATION_NAME,
			WooEvents_Helpers::META_LOCATION_ADDRESS,
			WooEvents_Helpers::META_INSTRUCTOR,
		];
		foreach ( $text_fields as $meta_key ) {
			if ( isset( $_POST[ $meta_key ] ) ) {
				$product->update_meta_data( $meta_key, sanitize_text_field( wp_unslash( $_POST[ $meta_key ] ) ) );
			}
		}

		$url_fields = [
			WooEvents_Helpers::META_MAPS_URL,
			WooEvents_Helpers::META_REVIEW_URL,
		];
		foreach ( $url_fields as $meta_key ) {
			if ( isset( $_POST[ $meta_key ] ) ) {
				$product->update_meta_data( $meta_key, esc_url_raw( trim( wp_unslash( $_POST[ $meta_key ] ) ) ) );
			}
		}

		if ( isset( $_POST[ WooEvents_Helpers::META_EXTRA_INFO ] ) ) {
			$product->update_meta_data(
				WooEvents_Helpers::META_EXTRA_INFO,
				sanitize_textarea_field( wp_unslash( $_POST[ WooEvents_Helpers::META_EXTRA_INFO ] ) )
			);
		}

		$product->save();
		WooEvents_Verify::clear_event_options_cache();
	}

	public static function render_product_admin_script(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->id !== 'product' ) {
			return;
		}
		?>
		<script>
		(function($) {
			function toggleWooEventsUI() {
				var checked = $('#<?php echo esc_js( WooEvents_Helpers::META_IS_EVENT ); ?>').is(':checked');
				$('.wooevents_tab').toggle(checked);
				$('.wooevents-variation-fields').toggle(checked);
				if (!checked && $('#wooevents_event_product_data').is(':visible')) {
					$('.general_tab a').trigger('click');
				}
			}
			$(document).ready(function() {
				toggleWooEventsUI();
				$('#<?php echo esc_js( WooEvents_Helpers::META_IS_EVENT ); ?>').on('change', toggleWooEventsUI);
				$('#woocommerce-product-data').on('woocommerce_variations_loaded woocommerce_variations_added', toggleWooEventsUI);
			});
		})(jQuery);
		</script>
		<?php
	}

	public static function filter_availability_text( string $text, $product ): string {
		if ( ! WooEvents_Helpers::is_event_product( $product ) ) {
			return $text;
		}

		$qty       = $product->get_stock_quantity();
		$formatted = WooEvents_Helpers::format_availability_text(
			(bool) $product->is_in_stock(),
			(bool) $product->managing_stock(),
			$qty === null ? null : (int) $qty,
			WooEvents_Helpers::is_greek()
		);

		return (string) apply_filters( 'wooevents_availability_text', $formatted, $product );
	}

	public static function filter_availability_class( string $class, $product ): string {
		if ( ! WooEvents_Helpers::is_event_product( $product ) ) {
			return $class;
		}
		$qty = $product->get_stock_quantity();
		if ( $product->is_in_stock() && $product->managing_stock() && $qty !== null && (int) $qty > 0 && (int) $qty <= 3 ) {
			$class .= ' wooevents-low-stock';
		}
		return $class;
	}

	public static function add_product_class( array $classes, $product ): array {
		if ( WooEvents_Helpers::is_event_product( $product ) ) {
			$classes[] = 'wooevents-product';
		}
		return $classes;
	}

	public static function wrap_variation_dropdown( string $html, array $args ): string {
		if ( empty( $args['product'] ) || ! WooEvents_Helpers::is_event_product( $args['product'] ) ) {
			return $html;
		}
		$label = wc_attribute_label( $args['attribute'], $args['product'] );
		return '<div class="wooevents-attr-wrap" data-attr-label="' . esc_attr( $label ) . '">' . $html . '</div>';
	}

	public static function enqueue_assets(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		wp_enqueue_style(
			'wooevents-frontend',
			WOOEVENTS_URL . 'assets/wooevents.css',
			[],
			WOOEVENTS_VERSION
		);

		if ( ! WooEvents_Helpers::is_event_product( get_queried_object_id() ) ) {
			return;
		}

		wp_enqueue_script(
			'wooevents-frontend',
			WOOEVENTS_URL . 'assets/wooevents.js',
			[ 'jquery', 'wc-add-to-cart-variation' ],
			WOOEVENTS_VERSION,
			true
		);
	}
}
