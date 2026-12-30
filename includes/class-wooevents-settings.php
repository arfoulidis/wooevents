<?php

defined( 'ABSPATH' ) || exit;

class WooEvents_Settings {
	const OPTION_KEY = 'wooevents_settings';

	private const LEGACY_CANCELLATION_POLICY_EL  = 'Σε περίπτωση που χρειαστεί να αλλάξεις ημερομηνία ή να ακυρώσεις, παρακαλούμε ενημέρωσέ μας τουλάχιστον 48 ώρες πριν το workshop.';
	private const LEGACY_CANCELLATION_POLICY_EN  = 'If you need to reschedule or cancel, please let us know at least 48 hours before the workshop.';
	private const DEFAULT_CANCELLATION_POLICY_EL = 'Μπορείς να ακυρώσεις τη συμμετοχή σου έως και 5 ημέρες πριν από την εκδήλωση. Μετά την προθεσμία αυτή, το αντίτιμο του εισιτηρίου δεν επιστρέφεται. Αν η εκδήλωση αναβληθεί, μπορείς να επιλέξεις νέα ημερομηνία ή να ζητήσεις επιστροφή χρημάτων.';
	private const DEFAULT_CANCELLATION_POLICY_EN = 'You can cancel your participation up to 5 days before the event. After this deadline, the ticket fee is non-refundable. If the event is postponed, you can choose a new date or request a refund.';

	/** @var array|null */
	private static $cache = null;

	public static function defaults(): array {
		return [
			// Checkout & Cart
			'simplify_checkout'             => 'yes',
			'single_event_only'             => 'no',
			'auto_complete_orders'          => 'yes',

			// Payments & Test Mode
			'disabled_gateways'             => [ 'bacs' ],
			'test_mode'                     => 'no',
			'test_allow_bacs_for_admins'    => 'no',

			// Brand, Default Venue & Contact
			'brand_accent_color'            => '#2D4A3E',
			'brand_logo_url'                => '',
			'default_location_name'         => '',
			'default_location_address'      => '',
			'default_maps_url'              => '',
			'default_duration_min'          => 120,
			'default_review_url'            => '',
			'contact_phone'                 => '',
			'contact_email'                 => function_exists( 'get_option' ) ? (string) get_option( 'admin_email', '' ) : '',
			'contact_social_label'          => '',
			'contact_social_url'            => '',

			// Custom Order Completed / Ticket Email
			'custom_completed_email'        => 'yes',
			'completed_subject'             => WooEvents_Helpers::t(
				'Η θέση σου επιβεβαιώθηκε! {event_name} — Εισιτήριο & QR',
				'Your spot is confirmed! {event_name} — Ticket & QR'
			),
			'completed_badge'               => WooEvents_Helpers::t(
				'ΕΠΙΒΕΒΑΙΩΣΗ ΚΡΑΤΗΣΗΣ',
				'BOOKING CONFIRMED'
			),
			'completed_heading'             => WooEvents_Helpers::t(
				'Ανυπομονούμε να δημιουργήσουμε μαζί, {customer_first_name}!',
				'We can\'t wait to create together, {customer_first_name}!'
			),
			'completed_intro'               => WooEvents_Helpers::t(
				"Η κράτησή σου για το {event_name} ολοκληρώθηκε με επιτυχία.\nΠαρακάτω θα βρεις όλες τις πληροφορίες του workshop και το προσωπικό σου εισιτήριο QR για την είσοδο.",
				"Your booking for {event_name} is confirmed.\nBelow you'll find all workshop details along with your personal QR ticket for check-in."
			),
			'completed_what_to_bring_title' => WooEvents_Helpers::t(
				'Χρήσιμες Πληροφορίες & Τι να Φέρεις',
				'Good to Know Before You Arrive'
			),
			'completed_what_to_bring'       => WooEvents_Helpers::t(
				'Όλα τα υλικά του workshop παρέχονται από εμάς — φέρε μόνο την καλή σου διάθεση! Παρακαλούμε να βρίσκεσαι στον χώρο 10 λεπτά πριν την έναρξη.',
				'All workshop materials are provided — just bring yourself and good energy! Please arrive 10 minutes before the start time.'
			),
			'completed_cancellation_policy' => WooEvents_Helpers::t(
				self::DEFAULT_CANCELLATION_POLICY_EL,
				self::DEFAULT_CANCELLATION_POLICY_EN
			),
			'completed_footer_note'         => WooEvents_Helpers::t(
				'Έχεις κάποια απορία; Απάντησε σε αυτό το email ή επικοινώνησε μαζί μας — θα χαρούμε να βοηθήσουμε!',
				'Have any questions? Simply reply to this email or contact us — we\'re happy to help!'
			),
			'completed_show_calendar'       => 'yes',
			'completed_attach_ics'          => 'yes',
			'completed_show_location'       => 'yes',
			'completed_show_what_to_bring'  => 'yes',
			'completed_show_order_summary'  => 'yes',
			'completed_show_contact'        => 'yes',

			// Automated Reminder Email (1 day before)
			'reminder_enabled'              => 'yes',
			'reminder_hours_before'         => 24,
			'reminder_subject'              => WooEvents_Helpers::t(
				'Αύριο δημιουργούμε μαζί στο {event_name}!',
				'Tomorrow we create together at {event_name}!'
			),
			'reminder_badge'                => WooEvents_Helpers::t(
				'ΥΠΕΝΘΥΜΙΣΗ WORKSHOP',
				'WORKSHOP REMINDER'
			),
			'reminder_heading'              => WooEvents_Helpers::t(
				'Αύριο δημιουργούμε μαζί στο {event_name}!',
				'Tomorrow we create together at {event_name}!'
			),
			'reminder_body'                 => WooEvents_Helpers::t(
				"Γεια σου {customer_first_name},\n\nΣου θυμίζουμε ότι αύριο σε περιμένουμε στο {event_name}! Έχουμε ετοιμάσει όλα όσα χρειάζεσαι για να περάσουμε υπέροχα και να δημιουργήσουμε μαζί.\n\nΠαρακάτω θα βρεις συγκεντρωμένες τις λεπτομέρειες συνάντησης και το QR εισιτήριό σου για εύκολη είσοδο.",
				"Hi {customer_first_name},\n\nJust a friendly reminder that we're looking forward to seeing you tomorrow at {event_name}! Everything is ready for a great creative session.\n\nBelow you'll find all event details and your QR ticket for smooth check-in."
			),
			'reminder_include_qr'           => 'yes',
			'reminder_include_what_to_bring' => 'yes',

			// Automated Review Email (24 hours after)
			'review_enabled'                => 'yes',
			'review_hours_after'            => 24,
			'review_subject'                => WooEvents_Helpers::t(
				'Πώς πέρασες στο {event_name}; Θα χαρούμε να ακούσουμε τη γνώμη σου!',
				'How was {event_name}? We\'d love your feedback!'
			),
			'review_badge'                  => WooEvents_Helpers::t(
				'ΕΥΧΑΡΙΣΤΟΥΜΕ ΠΟΥ ΗΣΟΥΝ ΜΑΖΙ ΜΑΣ',
				'THANK YOU FOR JOINING US'
			),
			'review_heading'                => WooEvents_Helpers::t(
				'Σε ευχαριστούμε που δημιούργησες μαζί μας, {customer_first_name}!',
				'Thank you for creating with us, {customer_first_name}!'
			),
			'review_body'                   => WooEvents_Helpers::t(
				"Γεια σου {customer_first_name},\n\nΕλπίζουμε να απόλαυσες το {event_name} όσο κι εμείς! Η παρουσία και η δημιουργικότητά σου έκαναν τη συνάντησή μας ξεχωριστή.\n\nΗ γνώμη σου σημαίνει πολλά για εμάς και βοηθάει κι άλλους να ανακαλύψουν τα workshops μας. Θα μας αφιερώσεις 1 λεπτό για να αφήσεις την αξιολόγησή σου;",
				"Hi {customer_first_name},\n\nWe hope you enjoyed {event_name} as much as we did! Your presence and creativity made the session special.\n\nYour feedback means a lot to us and helps others discover our workshops. Could you spare 1 minute to leave a review?"
			),
			'review_button_text'            => WooEvents_Helpers::t(
				'Άφησε την Αξιολόγησή σου ★',
				'Leave Your Review ★'
			),
			'review_extra_note'             => WooEvents_Helpers::t(
				'Αν μοιραστείς τη δημιουργία σου στα social media, θα χαρούμε πολύ να μας κάνεις tag!',
				'If you share your creation on social media, we\'d love for you to tag us!'
			),

			// Automated Cancelled Order Recovery Email
			'cancelled_enabled'             => 'yes',
			'cancelled_subject'             => WooEvents_Helpers::t(
				'Η θέση σου στο workshop σε περιμένει! 🌿',
				'Your workshop spot is waiting for you! 🌿'
			),
			'cancelled_badge'               => WooEvents_Helpers::t(
				'Η ΚΡΑΤΗΣΗ ΔΕΝ ΟΛΟΚΛΗΡΩΘΗΚΕ',
				'BOOKING NOT COMPLETED'
			),
			'cancelled_heading'             => WooEvents_Helpers::t(
				'Η θέση σου στο {event_name} σε περιμένει, {customer_first_name}! 🌿',
				'Your spot at {event_name} is waiting, {customer_first_name}! 🌿'
			),
			'cancelled_body'                => WooEvents_Helpers::t(
				"Γεια σου, {customer_first_name}!\n\nΠαρατηρήσαμε ότι ξεκίνησες τη διαδικασία κράτησης για το {event_name}, αλλά δεν ολοκληρώθηκε η αγορά του εισιτηρίου σου.\n\nΜην αφήσεις τη δημιουργικότητά σου να περιμένει! Μια ξεχωριστή εμπειρία, όμορφες γνωριμίες και στιγμές δημιουργίας με τα δικά σου χέρια σε περιμένουν.\n\nΜπορείς να επιστρέψεις στο site μας και να πραγματοποιήσεις εκ νέου την κράτησή σου, εφόσον υπάρχουν διαθέσιμες θέσεις.",
				"Hi {customer_first_name}!\n\nWe noticed you started booking a spot for {event_name}, but your ticket purchase was not completed.\n\nDon't let your creativity wait! A unique hands-on experience, great company, and creative moments are waiting for you.\n\nYou can return to our site and complete your booking again, subject to seat availability."
			),
			'cancelled_button_text'         => WooEvents_Helpers::t(
				'Κλείσε τη θέση σου →',
				'Book your spot →'
			),
			'cancelled_extra_note'          => WooEvents_Helpers::t(
				"Εάν αντιμετώπισες κάποιο πρόβλημα κατά τη διαδικασία πληρωμής ή χρειάζεσαι τη βοήθειά μας, είμαστε εδώ για σένα.\n\nΑνυπομονούμε να δημιουργήσουμε μαζί!\nLet’s get our hands dirty! 🌱\nΗ ομάδα του {site_name}",
				"If you ran into any issue during payment or need our help, we're right here for you.\n\nWe can't wait to create together! 🌱\nThe {site_name} team"
			),
		];
	}

	public static function all(): array {
		if ( self::$cache !== null ) {
			return self::$cache;
		}
		$defaults = self::defaults();
		$saved    = function_exists( 'get_option' ) ? get_option( self::OPTION_KEY, [] ) : [];
		if ( ! is_array( $saved ) ) {
			$saved = [];
		}
		$saved       = self::upgrade_legacy_cancellation_policy( $saved );
		self::$cache = array_merge( $defaults, $saved );
		return self::$cache;
	}

	public static function get( string $key, $fallback = null ) {
		$all = self::all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $fallback;
	}

	public static function get_bool( string $key ): bool {
		return self::get( $key, 'no' ) === 'yes';
	}

	public static function get_int( string $key, int $min = 0, int $max = 10000 ): int {
		$val = (int) self::get( $key, $min );
		return max( $min, min( $max, $val ) );
	}

	public static function get_array( string $key ): array {
		$val = self::get( $key, [] );
		return is_array( $val ) ? $val : [];
	}

	public static function is_test_mode(): bool {
		return self::get_bool( 'test_mode' );
	}

	public static function update_subset( array $partial ): array {
		$existing = function_exists( 'get_option' ) ? get_option( self::OPTION_KEY, [] ) : [];
		if ( ! is_array( $existing ) ) {
			$existing = [];
		}
		$merged = array_merge( self::defaults(), $existing, $partial );
		if ( function_exists( 'update_option' ) ) {
			update_option( self::OPTION_KEY, $merged, false );
		}
		self::$cache = $merged;
		return $merged;
	}

	/**
	 * Replaces the old 48-hour built-in cancellation policy in saved options on first read or upgrade,
	 * leaving any store-customized policy untouched.
	 */
	public static function migrate_cancellation_policy_default(): void {
		self::$cache = null;
		self::all();
	}

	private static function upgrade_legacy_cancellation_policy( array $saved ): array {
		if ( ! array_key_exists( 'completed_cancellation_policy', $saved ) ) {
			return $saved;
		}
		$current = trim( (string) $saved['completed_cancellation_policy'] );
		if ( $current === self::LEGACY_CANCELLATION_POLICY_EL ) {
			$saved['completed_cancellation_policy'] = self::DEFAULT_CANCELLATION_POLICY_EL;
		} elseif ( $current === self::LEGACY_CANCELLATION_POLICY_EN ) {
			$saved['completed_cancellation_policy'] = self::DEFAULT_CANCELLATION_POLICY_EN;
		} else {
			return $saved;
		}
		if ( function_exists( 'update_option' ) ) {
			update_option( self::OPTION_KEY, $saved, false );
		}
		return $saved;
	}

	public static function sanitize_general_settings( array $input ): array {
		$gateways = [];
		if ( isset( $input['disabled_gateways'] ) && is_array( $input['disabled_gateways'] ) ) {
			foreach ( $input['disabled_gateways'] as $gw ) {
				$clean = self::clean_key( (string) $gw );
				if ( $clean !== '' && $clean !== 'wooevents_test' ) {
					$gateways[] = $clean;
				}
			}
			$gateways = array_values( array_unique( $gateways ) );
		}

		$accent = self::clean_hex_color( (string) ( $input['brand_accent_color'] ?? '#2D4A3E' ), '#2D4A3E' );

		return [
			'simplify_checkout'          => ! empty( $input['simplify_checkout'] ) ? 'yes' : 'no',
			'single_event_only'          => ! empty( $input['single_event_only'] ) ? 'yes' : 'no',
			'auto_complete_orders'       => ! empty( $input['auto_complete_orders'] ) ? 'yes' : 'no',
			'disabled_gateways'          => $gateways,
			'test_mode'                  => ! empty( $input['test_mode'] ) ? 'yes' : 'no',
			'test_allow_bacs_for_admins' => ! empty( $input['test_allow_bacs_for_admins'] ) ? 'yes' : 'no',
			'brand_accent_color'         => $accent,
			'brand_logo_url'             => self::clean_url( (string) ( $input['brand_logo_url'] ?? '' ) ),
			'default_location_name'      => self::clean_text( (string) ( $input['default_location_name'] ?? '' ) ),
			'default_location_address'   => self::clean_text( (string) ( $input['default_location_address'] ?? '' ) ),
			'default_maps_url'           => self::clean_url( (string) ( $input['default_maps_url'] ?? '' ) ),
			'default_duration_min'       => max( 0, min( 1440, (int) ( $input['default_duration_min'] ?? 120 ) ) ),
			'default_review_url'         => self::clean_url( (string) ( $input['default_review_url'] ?? '' ) ),
			'contact_phone'              => self::clean_text( (string) ( $input['contact_phone'] ?? '' ) ),
			'contact_email'              => self::clean_email( (string) ( $input['contact_email'] ?? '' ) ),
			'contact_social_label'       => self::clean_text( (string) ( $input['contact_social_label'] ?? '' ) ),
			'contact_social_url'         => self::clean_url( (string) ( $input['contact_social_url'] ?? '' ) ),
		];
	}

	public static function sanitize_email_settings( array $input ): array {
		return [
			'custom_completed_email'         => ! empty( $input['custom_completed_email'] ) ? 'yes' : 'no',
			'completed_subject'              => self::clean_text( (string) ( $input['completed_subject'] ?? '' ) ),
			'completed_badge'                => self::clean_text( (string) ( $input['completed_badge'] ?? '' ) ),
			'completed_heading'              => self::clean_text( (string) ( $input['completed_heading'] ?? '' ) ),
			'completed_intro'                => self::clean_textarea( (string) ( $input['completed_intro'] ?? '' ) ),
			'completed_what_to_bring_title'  => self::clean_text( (string) ( $input['completed_what_to_bring_title'] ?? '' ) ),
			'completed_what_to_bring'        => self::clean_textarea( (string) ( $input['completed_what_to_bring'] ?? '' ) ),
			'completed_cancellation_policy'  => self::clean_textarea( (string) ( $input['completed_cancellation_policy'] ?? '' ) ),
			'completed_footer_note'          => self::clean_textarea( (string) ( $input['completed_footer_note'] ?? '' ) ),
			'completed_show_calendar'        => ! empty( $input['completed_show_calendar'] ) ? 'yes' : 'no',
			'completed_attach_ics'           => ! empty( $input['completed_attach_ics'] ) ? 'yes' : 'no',
			'completed_show_location'        => ! empty( $input['completed_show_location'] ) ? 'yes' : 'no',
			'completed_show_what_to_bring'   => ! empty( $input['completed_show_what_to_bring'] ) ? 'yes' : 'no',
			'completed_show_order_summary'   => ! empty( $input['completed_show_order_summary'] ) ? 'yes' : 'no',
			'completed_show_contact'         => ! empty( $input['completed_show_contact'] ) ? 'yes' : 'no',

			'reminder_enabled'               => ! empty( $input['reminder_enabled'] ) ? 'yes' : 'no',
			'reminder_hours_before'          => max( 1, min( 336, (int) ( $input['reminder_hours_before'] ?? 24 ) ) ),
			'reminder_subject'               => self::clean_text( (string) ( $input['reminder_subject'] ?? '' ) ),
			'reminder_badge'                 => self::clean_text( (string) ( $input['reminder_badge'] ?? '' ) ),
			'reminder_heading'               => self::clean_text( (string) ( $input['reminder_heading'] ?? '' ) ),
			'reminder_body'                  => self::clean_textarea( (string) ( $input['reminder_body'] ?? '' ) ),
			'reminder_include_qr'            => ! empty( $input['reminder_include_qr'] ) ? 'yes' : 'no',
			'reminder_include_what_to_bring' => ! empty( $input['reminder_include_what_to_bring'] ) ? 'yes' : 'no',

			'review_enabled'                 => ! empty( $input['review_enabled'] ) ? 'yes' : 'no',
			'review_hours_after'             => max( 1, min( 336, (int) ( $input['review_hours_after'] ?? 24 ) ) ),
			'review_subject'                 => self::clean_text( (string) ( $input['review_subject'] ?? '' ) ),
			'review_badge'                   => self::clean_text( (string) ( $input['review_badge'] ?? '' ) ),
			'review_heading'                 => self::clean_text( (string) ( $input['review_heading'] ?? '' ) ),
			'review_body'                    => self::clean_textarea( (string) ( $input['review_body'] ?? '' ) ),
			'review_button_text'             => self::clean_text( (string) ( $input['review_button_text'] ?? '' ) ),
			'review_extra_note'              => self::clean_textarea( (string) ( $input['review_extra_note'] ?? '' ) ),

			'cancelled_enabled'              => ! empty( $input['cancelled_enabled'] ) ? 'yes' : 'no',
			'cancelled_subject'              => self::clean_text( (string) ( $input['cancelled_subject'] ?? '' ) ),
			'cancelled_badge'                => self::clean_text( (string) ( $input['cancelled_badge'] ?? '' ) ),
			'cancelled_heading'              => self::clean_text( (string) ( $input['cancelled_heading'] ?? '' ) ),
			'cancelled_body'                 => self::clean_textarea( (string) ( $input['cancelled_body'] ?? '' ) ),
			'cancelled_button_text'          => self::clean_text( (string) ( $input['cancelled_button_text'] ?? '' ) ),
			'cancelled_extra_note'           => self::clean_textarea( (string) ( $input['cancelled_extra_note'] ?? '' ) ),
		];
	}

	public static function email_option_keys(): array {
		return [
			'custom_completed_email',
			'completed_subject',
			'completed_badge',
			'completed_heading',
			'completed_intro',
			'completed_what_to_bring_title',
			'completed_what_to_bring',
			'completed_cancellation_policy',
			'completed_footer_note',
			'completed_show_calendar',
			'completed_attach_ics',
			'completed_show_location',
			'completed_show_what_to_bring',
			'completed_show_order_summary',
			'completed_show_contact',
			'reminder_enabled',
			'reminder_hours_before',
			'reminder_subject',
			'reminder_badge',
			'reminder_heading',
			'reminder_body',
			'reminder_include_qr',
			'reminder_include_what_to_bring',
			'review_enabled',
			'review_hours_after',
			'review_subject',
			'review_badge',
			'review_heading',
			'review_body',
			'review_button_text',
			'review_extra_note',
			'cancelled_enabled',
			'cancelled_subject',
			'cancelled_badge',
			'cancelled_heading',
			'cancelled_body',
			'cancelled_button_text',
			'cancelled_extra_note',
		];
	}

	public static function reset_email_defaults(): void {
		$defaults = self::defaults();
		$reset    = [];
		foreach ( self::email_option_keys() as $k ) {
			$reset[ $k ] = $defaults[ $k ];
		}
		self::update_subset( $reset );
	}

	public static function get_merge_tags(): array {
		return [
			'{customer_name}'       => WooEvents_Helpers::t( 'Ονοματεπώνυμο πελάτη', 'Customer full name' ),
			'{customer_first_name}' => WooEvents_Helpers::t( 'Όνομα πελάτη', 'Customer first name' ),
			'{event_name}'          => WooEvents_Helpers::t( 'Όνομα workshop / εκδήλωσης', 'Workshop / event name' ),
			'{event_date}'          => WooEvents_Helpers::t( 'Ημερομηνία εκδήλωσης', 'Event date' ),
			'{event_time}'          => WooEvents_Helpers::t( 'Ώρα έναρξης', 'Event start time' ),
			'{event_datetime}'      => WooEvents_Helpers::t( 'Ημερομηνία & ώρα', 'Event date & time' ),
			'{event_schedule}'      => WooEvents_Helpers::t( 'Επιλεγμένη ημερομηνία/παραλλαγή', 'Selected schedule / variation' ),
			'{event_duration}'      => WooEvents_Helpers::t( 'Διάρκεια', 'Duration' ),
			'{event_location}'      => WooEvents_Helpers::t( 'Χώρος / Τοποθεσία', 'Venue / Location' ),
			'{event_address}'       => WooEvents_Helpers::t( 'Διεύθυνση', 'Address' ),
			'{event_instructor}'    => WooEvents_Helpers::t( 'Εισηγητής / Host', 'Instructor / Host' ),
			'{seats_count}'         => WooEvents_Helpers::t( 'Αριθμός θέσεων', 'Number of seats' ),
			'{order_number}'        => WooEvents_Helpers::t( 'Αριθμός παραγγελίας', 'Order number' ),
			'{order_total}'         => WooEvents_Helpers::t( 'Ποσό πληρωμής', 'Order total' ),
			'{contact_phone}'       => WooEvents_Helpers::t( 'Τηλέφωνο επικοινωνίας', 'Contact phone' ),
			'{contact_email}'       => WooEvents_Helpers::t( 'Email επικοινωνίας', 'Contact email' ),
			'{site_name}'           => WooEvents_Helpers::t( 'Όνομα καταστήματος', 'Site name' ),
		];
	}

	private static function clean_text( string $val ): string {
		if ( function_exists( 'sanitize_text_field' ) ) {
			return sanitize_text_field( $val );
		}
		return trim( preg_replace( '/[\r\n\t]+/', ' ', strip_tags( $val ) ) );
	}

	private static function clean_textarea( string $val ): string {
		if ( function_exists( 'sanitize_textarea_field' ) ) {
			return sanitize_textarea_field( $val );
		}
		return trim( strip_tags( $val ) );
	}

	private static function clean_url( string $val ): string {
		$val = trim( $val );
		if ( $val === '' ) {
			return '';
		}
		if ( function_exists( 'esc_url_raw' ) ) {
			return esc_url_raw( $val );
		}
		return filter_var( $val, FILTER_SANITIZE_URL ) ?: '';
	}

	private static function clean_email( string $val ): string {
		$val = trim( $val );
		if ( $val === '' ) {
			return '';
		}
		if ( function_exists( 'sanitize_email' ) ) {
			return sanitize_email( $val );
		}
		return filter_var( $val, FILTER_SANITIZE_EMAIL ) ?: '';
	}

	private static function clean_key( string $val ): string {
		if ( function_exists( 'sanitize_key' ) ) {
			return sanitize_key( $val );
		}
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $val ) );
	}

	private static function clean_hex_color( string $val, string $fallback ): string {
		$val = trim( $val );
		if ( preg_match( '/^#([a-fA-F0-9]{3}|[a-fA-F0-9]{6})$/', $val ) ) {
			return strtoupper( $val );
		}
		return $fallback;
	}
}
