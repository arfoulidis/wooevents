<?php

defined( 'ABSPATH' ) || exit;

class WooEvents_Emails {
	const CRON_HOOK     = 'wooevents_process_scheduled_emails';
	const CRON_INTERVAL = 'wooevents_15min';

	const BROADCAST_HOOK     = 'wooevents_process_broadcast';
	const BROADCAST_BATCH    = 20;
	const BROADCAST_LOCK_TTL = 180;

	public static function init(): void {
		// Replace standard WooCommerce completed (and optionally processing) & cancelled emails for event-only orders
		add_filter( 'woocommerce_email_enabled_customer_completed_order', [ __CLASS__, 'maybe_suppress_wc_completed_email' ], 20, 3 );
		add_filter( 'woocommerce_email_enabled_customer_processing_order', [ __CLASS__, 'maybe_suppress_wc_processing_email' ], 20, 3 );
		add_filter( 'woocommerce_email_enabled_customer_cancelled_order', [ __CLASS__, 'maybe_suppress_wc_customer_cancelled_email' ], 99, 3 );
		add_filter( 'woocommerce_email_recipient_cancelled_order', [ __CLASS__, 'filter_wc_cancelled_order_recipient' ], 999, 3 );
		add_filter( 'woocommerce_email_headers', [ __CLASS__, 'filter_wc_cancelled_order_headers' ], 999, 4 );

		// Send bespoke workshop confirmation email when order completes, and recovery email when cancelled
		add_action( 'woocommerce_order_status_completed', [ __CLASS__, 'handle_order_completed' ], 20, 1 );
		add_action( 'woocommerce_order_status_cancelled', [ __CLASS__, 'handle_order_cancelled' ], 20, 2 );

		// Order edit screen manual resend actions
		add_filter( 'woocommerce_order_actions', [ __CLASS__, 'register_order_actions' ], 20, 2 );
		add_action( 'woocommerce_order_action_wooevents_send_ticket_email', [ __CLASS__, 'handle_order_action_send_ticket' ] );
		add_action( 'woocommerce_order_action_wooevents_send_cancelled_email', [ __CLASS__, 'handle_order_action_send_cancelled' ] );

		// Calendar .ics download endpoint
		add_action( 'template_redirect', [ __CLASS__, 'handle_ics_request' ], 1 );

		// Automated reminder & review scheduler
		add_filter( 'cron_schedules', [ __CLASS__, 'register_cron_schedule' ] );
		add_action( self::CRON_HOOK, [ __CLASS__, 'process_scheduled_emails' ] );
		add_action( 'init', [ __CLASS__, 'ensure_cron_scheduled' ] );

		// Important event update emails are sent in small batches in the background (Action Scheduler).
		add_action( self::BROADCAST_HOOK, [ __CLASS__, 'process_broadcast' ] );
	}

	public static function register_cron_schedule( array $schedules ): array {
		if ( ! isset( $schedules[ self::CRON_INTERVAL ] ) ) {
			$schedules[ self::CRON_INTERVAL ] = [
				'interval' => 15 * MINUTE_IN_SECONDS,
				'display'  => WooEvents_Helpers::t( 'Κάθε 15 λεπτά (WooEvents)', 'Every 15 minutes (WooEvents)' ),
			];
		}
		return $schedules;
	}

	public static function ensure_cron_scheduled(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 120, self::CRON_INTERVAL, self::CRON_HOOK );
		}
	}

	public static function unschedule_cron(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	public static function maybe_suppress_wc_completed_email( $enabled, $order, $email ): bool {
		if ( ! $enabled ) {
			return false;
		}
		if ( $order instanceof WC_Order && WooEvents_Settings::get_bool( 'custom_completed_email' ) && WooEvents_Helpers::is_event_only_order( $order ) ) {
			return false;
		}
		return (bool) $enabled;
	}

	public static function maybe_suppress_wc_processing_email( $enabled, $order, $email ): bool {
		if ( ! $enabled ) {
			return false;
		}
		if (
			$order instanceof WC_Order
			&& WooEvents_Settings::get_bool( 'custom_completed_email' )
			&& WooEvents_Settings::get_bool( 'auto_complete_orders' )
			&& WooEvents_Helpers::is_event_only_order( $order )
		) {
			return false;
		}
		return (bool) $enabled;
	}

	public static function maybe_suppress_wc_customer_cancelled_email( $enabled, $order = null, $email = null ): bool {
		if ( ! $enabled ) {
			return false;
		}
		if ( $order instanceof WC_Order && WooEvents_Settings::get_bool( 'cancelled_enabled' ) && WooEvents_Helpers::is_event_only_order( $order ) ) {
			return false;
		}
		return (bool) $enabled;
	}

	/**
	 * Strips the customer's billing email from WooCommerce's `cancelled_order` email on event-only orders
	 * so stores that copy customers on `cancelled_order` don't send the standard product cancellation email
	 * alongside WooEvents' workshop recovery email.
	 */
	public static function filter_wc_cancelled_order_recipient( $recipient, $order = null, $email = null ): string {
		$recipient_str = is_string( $recipient ) ? $recipient : '';
		if (
			$recipient_str === ''
			|| ! $order instanceof WC_Order
			|| ! WooEvents_Settings::get_bool( 'cancelled_enabled' )
			|| ! WooEvents_Helpers::is_event_only_order( $order )
		) {
			return $recipient_str;
		}

		$billing = strtolower( trim( sanitize_email( (string) $order->get_billing_email() ) ) );
		if ( $billing === '' ) {
			return $recipient_str;
		}

		$kept = [];
		foreach ( explode( ',', $recipient_str ) as $part ) {
			$trimmed = trim( $part );
			if ( $trimmed === '' ) {
				continue;
			}
			$addr = $trimmed;
			if ( preg_match( '/<([^>]+)>/', $trimmed, $m ) ) {
				$addr = trim( $m[1] );
			}
			if ( strtolower( $addr ) === $billing ) {
				continue;
			}
			$kept[] = $trimmed;
		}

		return implode( ', ', $kept );
	}

	/**
	 * Removes the customer's billing email from any Cc/Bcc headers added to `cancelled_order` on event-only orders.
	 */
	public static function filter_wc_cancelled_order_headers( $headers, $email_id = '', $order = null, $email = null ) {
		if (
			$email_id !== 'cancelled_order'
			|| ! $order instanceof WC_Order
			|| ! WooEvents_Settings::get_bool( 'cancelled_enabled' )
			|| ! WooEvents_Helpers::is_event_only_order( $order )
		) {
			return $headers;
		}

		$billing = strtolower( trim( sanitize_email( (string) $order->get_billing_email() ) ) );
		if ( $billing === '' ) {
			return $headers;
		}

		$is_array = is_array( $headers );
		$lines    = $is_array ? $headers : preg_split( "/\r\n|\n|\r/", (string) $headers );
		if ( ! is_array( $lines ) ) {
			return $headers;
		}

		$filtered = [];
		foreach ( $lines as $line ) {
			if ( ! is_string( $line ) ) {
				continue;
			}
			if ( preg_match( '/^(Cc|Bcc)\s*:\s*(.*)$/i', $line, $m ) ) {
				$remaining = self::filter_wc_cancelled_order_recipient( $m[2], $order, $email );
				if ( $remaining !== '' ) {
					$filtered[] = $m[1] . ': ' . $remaining;
				}
				continue;
			}
			$filtered[] = $line;
		}

		return $is_array ? $filtered : implode( "\r\n", $filtered );
	}

	public static function handle_order_completed( int $order_id ): void {
		if ( ! WooEvents_Settings::get_bool( 'custom_completed_email' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		// Same rule as maybe_suppress_wc_completed_email(): mixed orders keep the standard WooCommerce email.
		if ( ! $order instanceof WC_Order || ! WooEvents_Helpers::is_event_only_order( $order ) ) {
			return;
		}
		if ( WooEvents_Tickets::has_email_been_sent( $order_id, 0, 0, 'completed' ) ) {
			return;
		}
		self::send_order_email( $order, 'completed', 0, 0, false );
	}

	public static function handle_order_cancelled( int $order_id, $order = null ): void {
		if ( ! WooEvents_Settings::get_bool( 'cancelled_enabled' ) ) {
			return;
		}
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order instanceof WC_Order || ! WooEvents_Helpers::is_event_only_order( $order ) ) {
			return;
		}
		if ( WooEvents_Tickets::has_email_been_sent( $order_id, 0, 0, 'cancelled' ) ) {
			return;
		}
		$res = self::send_order_email_detailed( $order, 'cancelled', 0, 0, false );
		if ( $res === 'sent' ) {
			$order->add_order_note(
				sprintf(
					WooEvents_Helpers::t( 'Στάλθηκε αυτόματο email ακύρωσης / νέας κράτησης workshop (WooEvents) στο %s.', 'Sent automated WooEvents workshop cancelled / rebook email to %s.' ),
					sanitize_email( (string) $order->get_billing_email() )
				)
			);
		} elseif ( $res === 'failed' ) {
			$order->add_order_note(
				WooEvents_Helpers::t( 'Αποτυχία αποστολής αυτόματου email ακύρωσης workshop (WooEvents).', 'Failed to send automated WooEvents workshop cancelled email.' )
			);
		}
	}

	public static function register_order_actions( array $actions, $order = null ): array {
		if ( $order instanceof WC_Order && WooEvents_Helpers::is_event_order( $order ) ) {
			$actions['wooevents_send_ticket_email'] = WooEvents_Helpers::t(
				'Αποστολή email εισιτηρίου & QR (WooEvents)',
				'Send Workshop Ticket & QR Email (WooEvents)'
			);
			$actions['wooevents_send_cancelled_email'] = WooEvents_Helpers::t(
				'Αποστολή email ακύρωσης / νέας κράτησης (WooEvents)',
				'Send Workshop Cancelled / Rebook Email (WooEvents)'
			);
		}
		return $actions;
	}

	public static function handle_order_action_send_ticket( WC_Order $order ): void {
		if ( ! WooEvents_Helpers::is_event_order( $order ) ) {
			return;
		}
		$ok = self::send_order_email( $order, 'completed', 0, 0, true );
		$order->add_order_note(
			$ok
				? WooEvents_Helpers::t( 'Στάλθηκε email εισιτηρίου & QR (WooEvents).', 'Sent WooEvents workshop ticket & QR email.' )
				: WooEvents_Helpers::t( 'Αποτυχία αποστολής email εισιτηρίου (WooEvents).', 'Failed to send WooEvents workshop ticket email.' )
		);
	}

	public static function handle_order_action_send_cancelled( WC_Order $order ): void {
		if ( ! WooEvents_Helpers::is_event_order( $order ) ) {
			return;
		}
		$ok = self::send_order_email( $order, 'cancelled', 0, 0, true );
		$order->add_order_note(
			$ok
				? WooEvents_Helpers::t( 'Στάλθηκε email ακύρωσης / νέας κράτησης (WooEvents).', 'Sent WooEvents workshop cancelled / rebook email.' )
				: WooEvents_Helpers::t( 'Αποτυχία αποστολής email ακύρωσης (WooEvents).', 'Failed to send WooEvents workshop cancelled email.' )
		);
	}

	public static function handle_ics_request(): void {
		if ( ! isset( $_GET['we_ics'], $_GET['sig'] ) ) {
			return;
		}

		$code = sanitize_text_field( wp_unslash( $_GET['we_ics'] ) );
		$sig  = sanitize_text_field( wp_unslash( $_GET['sig'] ) );

		if ( ! preg_match( '/^WE-[A-Z0-9]{10}$/', $code ) || ! preg_match( '/^[a-f0-9]{16}$/', $sig ) ) {
			status_header( 403 );
			exit;
		}

		$ticket = WooEvents_Tickets::get_by_code( $code );
		if ( ! $ticket ) {
			status_header( 404 );
			exit;
		}

		$expected = WooEvents_Helpers::sign_ticket(
			$ticket['ticket_code'],
			(int) $ticket['order_id'],
			(int) $ticket['product_id'],
			(int) $ticket['variation_id']
		);
		if ( ! WooEvents_Helpers::verify_sig( $expected, $sig ) ) {
			status_header( 403 );
			exit;
		}

		$details = WooEvents_Helpers::get_event_details(
			(int) $ticket['product_id'],
			(int) $ticket['variation_id'],
			(string) $ticket['variation_label']
		);

		$ics = WooEvents_Helpers::build_ics_content(
			$details,
			$ticket['ticket_code'],
			WooEvents_Helpers::t( 'Κωδικός εισιτηρίου: ', 'Ticket code: ' ) . $ticket['ticket_code']
		);
		if ( $ics === '' ) {
			status_header( 404 );
			exit;
		}

		$filename = sanitize_file_name( 'workshop-' . $ticket['ticket_code'] . '.ics' );
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $ics; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Runs on WP-Cron (every 15 min) or manually from Admin -> Scheduled Emails.
	 *
	 * @return array{checked:int,reminders_sent:int,reviews_sent:int,errors:int}
	 */
	public static function process_scheduled_emails(): array {
		$stats = [
			'checked'        => 0,
			'reminders_sent' => 0,
			'reviews_sent'   => 0,
			'errors'         => 0,
		];

		self::resume_stalled_broadcasts();

		$reminder_enabled = WooEvents_Settings::get_bool( 'reminder_enabled' );
		$review_enabled   = WooEvents_Settings::get_bool( 'review_enabled' );
		if ( ! $reminder_enabled && ! $review_enabled ) {
			return $stats;
		}

		$reminder_hours = WooEvents_Settings::get_int( 'reminder_hours_before', 1, 336 );
		$review_hours   = WooEvents_Settings::get_int( 'review_hours_after', 1, 336 );
		$now_ts         = time();
		$groups         = WooEvents_Tickets::get_distinct_order_events( 500 );
		$order_ids      = array_map( static function ( array $g ): int {
			return (int) $g['order_id'];
		}, $groups );
		$logs_map       = WooEvents_Tickets::get_email_logs_for_orders( $order_ids );
		$orders_cache   = [];

		foreach ( $groups as $g ) {
			$order_id     = (int) $g['order_id'];
			$product_id   = (int) $g['product_id'];
			$variation_id = (int) $g['variation_id'];

			if ( ! array_key_exists( $order_id, $orders_cache ) ) {
				$orders_cache[ $order_id ] = wc_get_order( $order_id );
			}
			$order = $orders_cache[ $order_id ];
			if ( ! $order instanceof WC_Order || ! $order->has_status( [ 'processing', 'completed' ] ) ) {
				continue;
			}

			$details = WooEvents_Helpers::get_event_details( $product_id, $variation_id, (string) $g['variation_label'] );
			if ( ! $details['start_dt'] instanceof DateTimeImmutable ) {
				continue;
			}

			$stats['checked']++;
			$start_ts   = $details['start_dt']->getTimestamp();
			$end_ts     = $details['end_dt'] instanceof DateTimeImmutable ? $details['end_dt']->getTimestamp() : $start_ts;
			$created_dt = $order->get_date_created();
			$created_ts = $created_dt ? $created_dt->getTimestamp() : WooEvents_Helpers::local_mysql_to_timestamp( (string) $g['created_at'] );

			if ( $reminder_enabled ) {
				$rem_key    = $order_id . ':' . $product_id . ':' . $variation_id . ':reminder';
				$rem_status = isset( $logs_map[ $rem_key ] ) ? (string) ( $logs_map[ $rem_key ]['status'] ?? '' ) : '';
				if ( $rem_status === '' || $rem_status === 'sending' ) {
					$state = WooEvents_Helpers::evaluate_scheduled_email_window( 'reminder', $start_ts, $end_ts, $created_ts, $now_ts, $reminder_hours );
					if ( $state === 'due' ) {
						$res = self::send_order_email_detailed( $order, 'reminder', $product_id, $variation_id, false );
						if ( $res === 'sent' ) {
							$stats['reminders_sent']++;
						} elseif ( $res === 'failed' ) {
							$stats['errors']++;
						}
					}
				}
			}

			if ( $review_enabled ) {
				$rev_key    = $order_id . ':' . $product_id . ':' . $variation_id . ':review';
				$rev_status = isset( $logs_map[ $rev_key ] ) ? (string) ( $logs_map[ $rev_key ]['status'] ?? '' ) : '';
				if ( $rev_status === '' || $rev_status === 'sending' ) {
					$state = WooEvents_Helpers::evaluate_scheduled_email_window( 'review', $start_ts, $end_ts, $created_ts, $now_ts, $review_hours );
					if ( $state === 'due' ) {
						$res = self::send_order_email_detailed( $order, 'review', $product_id, $variation_id, false );
						if ( $res === 'sent' ) {
							$stats['reviews_sent']++;
						} elseif ( $res === 'failed' ) {
							$stats['errors']++;
						}
					}
				}
			}
		}

		return $stats;
	}

	/**
	 * Re-enqueues any broadcast whose previous worker crashed or timed out before scheduling the next batch.
	 */
	public static function resume_stalled_broadcasts(): int {
		$stalled = WooEvents_Tickets::get_stalled_broadcast_ids( 10 );
		foreach ( $stalled as $broadcast_id ) {
			self::schedule_broadcast_batch( $broadcast_id );
		}
		return count( $stalled );
	}

	/**
	 * Sends a custom WooEvents email ('completed', 'reminder', 'review', or 'cancelled') for a real order.
	 */
	public static function send_order_email(
		WC_Order $order,
		string $type,
		int $product_id = 0,
		int $variation_id = 0,
		bool $force = false
	): bool {
		return self::send_order_email_detailed( $order, $type, $product_id, $variation_id, $force ) !== 'failed';
	}

	/**
	 * @return string One of 'sent', 'skipped' (already claimed/sent), or 'failed'.
	 */
	private static function send_order_email_detailed(
		WC_Order $order,
		string $type,
		int $product_id = 0,
		int $variation_id = 0,
		bool $force = false
	): string {
		if ( ! in_array( $type, [ 'completed', 'reminder', 'review', 'cancelled' ], true ) ) {
			return 'failed';
		}

		$recipient = sanitize_email( (string) $order->get_billing_email() );
		if ( $recipient === '' || ! is_email( $recipient ) ) {
			return 'failed';
		}

		$order_id       = $order->get_id();
		$is_order_level = in_array( $type, [ 'completed', 'cancelled' ], true );
		$log_pid        = $is_order_level ? 0 : $product_id;
		$log_vid        = $is_order_level ? 0 : $variation_id;

		if ( $type === 'cancelled' ) {
			$context = self::build_cancelled_order_context( $order );
			if ( empty( $context['events'] ) ) {
				return 'failed';
			}
		} else {
			$all_tickets = WooEvents_Tickets::ensure_tickets_for_order( $order );
			if ( empty( $all_tickets ) ) {
				return 'failed';
			}

			if ( $type !== 'completed' && $product_id > 0 ) {
				$tickets = array_values( array_filter( $all_tickets, static function ( array $t ) use ( $product_id, $variation_id ): bool {
					return (int) $t['product_id'] === $product_id && (int) $t['variation_id'] === $variation_id;
				} ) );
				if ( empty( $tickets ) ) {
					$tickets = $all_tickets;
				}
			} else {
				$tickets = $all_tickets;
			}
			$context = self::build_order_context( $order, $tickets, false );
		}

		// Claim this email in the log before sending, so two PHP processes (overlapping cron runs,
		// a manual "Run now" click) can never both send it. A forced resend skips the claim.
		if ( ! $force && ! WooEvents_Tickets::claim_email_log( $order_id, $log_pid, $log_vid, $type, $recipient ) ) {
			return 'skipped';
		}

		$attachments = [];
		if ( $type === 'completed' && WooEvents_Settings::get_bool( 'completed_attach_ics' ) ) {
			foreach ( $context['events'] as $ev ) {
				if ( $ev['details']['start_dt'] instanceof DateTimeImmutable ) {
					$ics_path = self::write_ics_temp_file(
						$ev['details'],
						'order-' . $order_id . '-' . $ev['details']['product_id'] . '-' . $ev['details']['variation_id'],
						$ev['first_code'] !== '' ? WooEvents_Helpers::t( 'Κωδικός εισιτηρίου: ', 'Ticket code: ' ) . $ev['first_code'] : ''
					);
					if ( $ics_path !== '' ) {
						$attachments[] = $ics_path;
					}
				}
			}
		}

		$built = self::build_email( $type, $context );
		$sent  = self::send_html_mail( $recipient, $built['subject'], $built['html'], self::mail_headers(), $attachments, $built['inline_images'] );
		self::delete_temp_files( $attachments );
		WooEvents_Tickets::record_email_log( $order_id, $log_pid, $log_vid, $type, $recipient, $sent ? 'sent' : 'failed' );

		return $sent ? 'sent' : 'failed';
	}

	public static function send_test_email( string $type, string $recipient, int $product_id = 0 ): bool {
		if ( ! in_array( $type, [ 'completed', 'reminder', 'review', 'cancelled' ], true ) ) {
			return false;
		}
		$recipient = sanitize_email( $recipient );
		if ( $recipient === '' || ! is_email( $recipient ) ) {
			return false;
		}

		$context     = self::build_sample_context( $product_id, false );
		$attachments = [];
		if ( $type === 'completed' && WooEvents_Settings::get_bool( 'completed_attach_ics' ) && ! empty( $context['events'][0]['details']['start_dt'] ) ) {
			$ics_path = self::write_ics_temp_file( $context['events'][0]['details'], 'sample-preview', 'Sample Workshop Ticket' );
			if ( $ics_path !== '' ) {
				$attachments[] = $ics_path;
			}
		}

		$built   = self::build_email( $type, $context );
		$subject = '[TEST] ' . $built['subject'];
		$sent    = self::send_html_mail( $recipient, $subject, $built['html'], self::mail_headers(), $attachments, $built['inline_images'] );
		self::delete_temp_files( $attachments );
		return $sent;
	}

	public static function render_preview_html( string $type, int $product_id = 0 ): array {
		if ( ! in_array( $type, [ 'completed', 'reminder', 'review', 'cancelled' ], true ) ) {
			$type = 'completed';
		}
		$context = self::build_sample_context( $product_id, true );
		return self::build_email( $type, $context );
	}

	public static function get_update_defaults(): array {
		return [
			'badge'   => WooEvents_Helpers::t( 'ΣΗΜΑΝΤΙΚΗ ΕΝΗΜΕΡΩΣΗ', 'IMPORTANT UPDATE' ),
			'subject' => WooEvents_Helpers::t( 'Σημαντική ενημέρωση: {event_name}', 'Important update: {event_name}' ),
			'heading' => WooEvents_Helpers::t( 'Σημαντική ενημέρωση για το {event_name}', 'Important update for {event_name}' ),
		];
	}

	/**
	 * Collects unique active participants for a specific event (and optional variation/date).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function get_event_recipients(
		int $product_id,
		int $variation_id = 0,
		bool $include_on_hold = false,
		bool $exclude_test_orders = false
	): array {
		if ( $product_id <= 0 ) {
			return [];
		}

		$raw_tickets = WooEvents_Tickets::get_tickets( [
			'product_id'   => $product_id,
			'variation_id' => $variation_id,
		] );
		if ( empty( $raw_tickets ) ) {
			return [];
		}

		$order_map = [];
		foreach ( $raw_tickets as $t ) {
			$oid = (int) $t['order_id'];
			if ( $oid <= 0 || array_key_exists( $oid, $order_map ) ) {
				continue;
			}
			$order = wc_get_order( $oid );
			if ( ! $order instanceof WC_Order ) {
				$order_map[ $oid ] = null;
				continue;
			}
			$first_name = trim( (string) $order->get_billing_first_name() );
			$last_name  = trim( (string) $order->get_billing_last_name() );
			$full_name  = trim( $first_name . ' ' . $last_name );
			if ( $full_name === '' ) {
				$full_name = trim( (string) $order->get_formatted_billing_full_name() );
			}
			$order_map[ $oid ] = [
				'status'       => (string) $order->get_status(),
				'email'        => sanitize_email( (string) $order->get_billing_email() ),
				'first_name'   => $first_name,
				'full_name'    => $full_name,
				'order_number' => (string) $order->get_order_number(),
				'is_test'      => $order->get_meta( '_wooevents_test_order' ) === 'yes',
			];
		}

		$allowed_statuses = $include_on_hold
			? [ 'processing', 'completed', 'on-hold' ]
			: [ 'processing', 'completed' ];

		return WooEvents_Helpers::collect_event_recipients_from_rows(
			$raw_tickets,
			$order_map,
			$allowed_statuses,
			$exclude_test_orders
		);
	}

	private static function normalize_update_overrides( array $payload ): array {
		$defaults = self::get_update_defaults();
		$subject  = trim( wp_strip_all_tags( (string) ( $payload['subject'] ?? '' ) ) );
		$heading  = trim( wp_strip_all_tags( (string) ( $payload['heading'] ?? '' ) ) );
		$badge    = trim( wp_strip_all_tags( (string) ( $payload['badge'] ?? '' ) ) );
		$message  = trim( (string) ( $payload['message'] ?? '' ) );

		if ( $subject === '' ) {
			$subject = $defaults['subject'];
		}
		if ( $heading === '' ) {
			$heading = $subject;
		}

		return [
			'badge'                 => $badge,
			'subject'               => $subject,
			'heading'               => $heading,
			'message'               => $message,
			'include_event_details' => ! empty( $payload['include_event_details'] ),
			'include_calendar'      => ! empty( $payload['include_calendar'] ),
			'include_qr'            => ! empty( $payload['include_qr'] ),
		];
	}

	public static function render_update_preview_html( int $product_id, int $variation_id, array $payload ): array {
		$context   = self::build_sample_context( $product_id, true, $variation_id );
		$overrides = self::normalize_update_overrides( $payload );
		if ( $overrides['message'] === '' ) {
			$overrides['message'] = WooEvents_Helpers::t(
				"Γεια σου {customer_first_name},\n\nΕδώ θα εμφανιστεί το κείμενο της σημαντικής ενημέρωσης που θα στείλεις στους συμμετέχοντες.",
				"Hi {customer_first_name},\n\nYour important update message to event participants will appear here."
			);
		}
		return self::build_email( 'update', $context, $overrides );
	}

	public static function send_update_test_email( string $recipient_email, int $product_id, int $variation_id, array $payload ): bool {
		$recipient_email = sanitize_email( $recipient_email );
		if ( $recipient_email === '' || ! is_email( $recipient_email ) ) {
			return false;
		}

		$context   = self::build_sample_context( $product_id, false, $variation_id );
		$overrides = self::normalize_update_overrides( $payload );
		if ( $overrides['message'] === '' ) {
			$overrides['message'] = WooEvents_Helpers::t(
				"Γεια σου {customer_first_name},\n\nΑυτό είναι ένα δοκιμαστικό email σημαντικής ενημέρωσης.",
				"Hi {customer_first_name},\n\nThis is a test important update email."
			);
		}

		$attachments = [];
		if ( $overrides['include_calendar'] && ! empty( $context['events'][0]['details']['start_dt'] ) ) {
			$ics_path = self::write_ics_temp_file( $context['events'][0]['details'], 'sample-update-preview', 'Important Update' );
			if ( $ics_path !== '' ) {
				$attachments[] = $ics_path;
			}
		}

		$built   = self::build_email( 'update', $context, $overrides );
		$subject = '[TEST] ' . $built['subject'];
		$sent    = self::send_html_mail( $recipient_email, $subject, $built['html'], self::mail_headers(), $attachments, $built['inline_images'] );
		self::delete_temp_files( $attachments );
		return $sent;
	}

	/**
	 * Queues an important update email for everyone in $recipients (from get_event_recipients()).
	 * The history row is written first and the emails go out in small background batches,
	 * so a slow mail server or a short PHP time limit can never leave a half-sent, unlogged broadcast.
	 *
	 * @param array<int,array<string,mixed>> $recipients
	 * @return array{recipients:int,broadcast_id:int}
	 */
	public static function queue_event_update( int $product_id, int $variation_id, array $payload, array $recipients ): array {
		$result = [
			'recipients'   => count( $recipients ),
			'broadcast_id' => 0,
		];
		if ( empty( $recipients ) ) {
			return $result;
		}

		$overrides     = self::normalize_update_overrides( $payload );
		$event_details = WooEvents_Helpers::get_event_details( $product_id, $variation_id );
		$event_title   = $event_details['title'];
		if ( $event_title === '' && ! empty( $recipients[0]['tickets'][0]['event_title'] ) ) {
			$event_title = (string) $recipients[0]['tickets'][0]['event_title'];
		}
		$var_label = $variation_id > 0 ? $event_details['variation_label'] : '';
		if ( $variation_id > 0 && $var_label === '' && ! empty( $recipients[0]['primary_variation_label'] ) ) {
			$var_label = (string) $recipients[0]['primary_variation_label'];
		}

		$result['broadcast_id'] = WooEvents_Tickets::record_broadcast( [
			'product_id'       => $product_id,
			'variation_id'     => $variation_id,
			'event_title'      => $event_title,
			'variation_label'  => $var_label,
			'subject'          => $overrides['subject'],
			'message'          => $overrides['message'],
			'recipients_total' => count( $recipients ),
			'status'           => 'queued',
			'payload'          => wp_json_encode( [
				'overrides'           => $overrides,
				'include_on_hold'     => ! empty( $payload['include_on_hold'] ),
				'exclude_test_orders' => ! empty( $payload['exclude_test_orders'] ),
				'send_admin_copy'     => ! empty( $payload['send_admin_copy'] ),
				'emails'              => array_values( array_map( static function ( array $r ): string {
					return (string) $r['email'];
				}, $recipients ) ),
			] ),
			'sent_by'          => get_current_user_id(),
		] );

		if ( $result['broadcast_id'] > 0 ) {
			self::schedule_broadcast_batch( $result['broadcast_id'] );
		}

		return $result;
	}

	private static function schedule_broadcast_batch( int $broadcast_id ): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::BROADCAST_HOOK, [ $broadcast_id ], 'wooevents' );
			return;
		}
		// Action Scheduler ships with WooCommerce; this is only a safety net.
		self::process_broadcast( $broadcast_id );
	}

	/**
	 * Sends the next batch of a queued broadcast, then schedules the following batch (or finishes).
	 * Acquires an atomic row lease so overlapping workers never double-send; expired leases are
	 * re-enqueued automatically by resume_stalled_broadcasts() on the 15-minute cron.
	 *
	 * @param int|string $broadcast_id
	 */
	public static function process_broadcast( $broadcast_id ): void {
		$broadcast_id = (int) $broadcast_id;
		if ( $broadcast_id <= 0 || ! WooEvents_Tickets::claim_broadcast( $broadcast_id, self::BROADCAST_LOCK_TTL ) ) {
			return;
		}

		$row = WooEvents_Tickets::get_broadcast( $broadcast_id );
		if ( ! $row || $row['status'] === 'done' ) {
			WooEvents_Tickets::release_broadcast_lock( $broadcast_id );
			return;
		}

		$data   = json_decode( (string) $row['payload'], true );
		$emails = is_array( $data ) && isset( $data['emails'] ) && is_array( $data['emails'] ) ? $data['emails'] : [];
		if ( ! is_array( $data ) || empty( $data['overrides'] ) ) {
			WooEvents_Tickets::complete_broadcast( $broadcast_id );
			return;
		}

		$processed = (int) $row['sent_count'] + (int) $row['failed_count'];
		$batch     = array_slice( $emails, $processed, self::BROADCAST_BATCH );

		if ( ! empty( $batch ) ) {
			$by_email = [];
			foreach ( self::get_event_recipients(
				(int) $row['product_id'],
				(int) $row['variation_id'],
				! empty( $data['include_on_hold'] ),
				! empty( $data['exclude_test_orders'] )
			) as $rec ) {
				$by_email[ strtolower( (string) $rec['email'] ) ] = $rec;
			}

			$headers      = self::mail_headers();
			$ics_cache    = [];
			$orders_cache = [];
			foreach ( $batch as $email ) {
				// Someone whose order was cancelled after queueing is no longer a recipient: counted as not sent.
				$rec = $by_email[ strtolower( (string) $email ) ] ?? null;
				$ok  = $rec ? self::send_update_to_recipient( $rec, $data['overrides'], $headers, $ics_cache, $orders_cache ) : false;
				WooEvents_Tickets::bump_broadcast_count( $broadcast_id, $ok );
			}
			self::delete_temp_files( $ics_cache );
		}

		if ( $processed + count( $batch ) < count( $emails ) ) {
			WooEvents_Tickets::release_broadcast_lock( $broadcast_id );
			self::schedule_broadcast_batch( $broadcast_id );
			return;
		}

		self::finish_broadcast( $broadcast_id, $row, $data );
	}

	/**
	 * @param array<string,mixed> $rec        One entry from get_event_recipients().
	 * @param array<string,mixed> $overrides  Output of normalize_update_overrides().
	 * @param string[]            $ics_cache  Shared .ics temp files per event/session (caller deletes them).
	 * @param array<int,mixed>    $orders_cache
	 */
	private static function send_update_to_recipient( array $rec, array $overrides, array $headers, array &$ics_cache, array &$orders_cache ): bool {
		$context     = self::build_recipient_context( $rec, false );
		$attachments = [];
		if ( $overrides['include_calendar'] ) {
			foreach ( $context['events'] as $ev ) {
				if ( ! $ev['details']['start_dt'] instanceof DateTimeImmutable ) {
					continue;
				}
				$cache_key = $ev['details']['product_id'] . ':' . $ev['details']['variation_id'];
				if ( ! array_key_exists( $cache_key, $ics_cache ) ) {
					$ics_cache[ $cache_key ] = self::write_ics_temp_file(
						$ev['details'],
						'update-' . $ev['details']['product_id'] . '-' . $ev['details']['variation_id']
					);
				}
				if ( $ics_cache[ $cache_key ] !== '' ) {
					$attachments[] = $ics_cache[ $cache_key ];
				}
			}
		}

		$built = self::build_email( 'update', $context, $overrides );
		$ok    = self::send_html_mail( $rec['email'], $built['subject'], $built['html'], $headers, $attachments, $built['inline_images'] );

		foreach ( $rec['order_ids'] as $oid ) {
			if ( ! array_key_exists( $oid, $orders_cache ) ) {
				$orders_cache[ $oid ] = wc_get_order( $oid );
			}
			$order = $orders_cache[ $oid ];
			if ( $order instanceof WC_Order ) {
				$order->add_order_note(
					sprintf(
						$ok
							? WooEvents_Helpers::t( 'Στάλθηκε σημαντική ενημέρωση εκδήλωσης (%s) στο %s.', 'Sent important event update email (%s) to %s.' )
							: WooEvents_Helpers::t( 'Αποτυχία αποστολής σημαντικής ενημέρωσης εκδήλωσης (%s) στο %s.', 'Failed to send important event update email (%s) to %s.' ),
						$built['subject'],
						$rec['email']
					)
				);
			}
		}

		return $ok;
	}

	/**
	 * @param array<string,mixed> $row  Broadcast row as read before the last batch.
	 * @param array<string,mixed> $data Decoded payload.
	 */
	private static function finish_broadcast( int $broadcast_id, array $row, array $data ): void {
		WooEvents_Tickets::complete_broadcast( $broadcast_id );

		if ( empty( $data['send_admin_copy'] ) ) {
			return;
		}
		$admin_email = sanitize_email( (string) WooEvents_Settings::get( 'contact_email', '' ) );
		if ( $admin_email === '' || ! is_email( $admin_email ) ) {
			$admin_email = sanitize_email( (string) get_option( 'admin_email', '' ) );
		}
		if ( $admin_email === '' || ! is_email( $admin_email ) ) {
			return;
		}

		$fresh        = WooEvents_Tickets::get_broadcast( $broadcast_id ) ?: $row;
		$sample_ctx   = self::build_sample_context( (int) $row['product_id'], false, (int) $row['variation_id'] );
		$sample_built = self::build_email( 'update', $sample_ctx, $data['overrides'] );
		$copy_subject = sprintf(
			'[%s: %d/%d] %s',
			WooEvents_Helpers::t( 'ΑΝΤΙΓΡΑΦΟ', 'COPY' ),
			(int) $fresh['sent_count'],
			(int) $fresh['recipients_total'],
			$sample_built['subject']
		);
		self::send_html_mail( $admin_email, $copy_subject, $sample_built['html'], self::mail_headers(), [], $sample_built['inline_images'] );
	}

	/**
	 * Sends an HTML email via wp_mail(), attaching any inline CID images through phpmailer_init
	 * and cleaning up both the hook and temporary image files immediately afterward.
	 *
	 * @param array<int,string> $headers
	 * @param array<int,string> $attachments
	 * @param array<int,array{path:string,cid:string,name:string}> $inline_images
	 */
	private static function send_html_mail(
		string $to,
		string $subject,
		string $html,
		array $headers,
		array $attachments = [],
		array $inline_images = []
	): bool {
		$hook = null;
		if ( ! empty( $inline_images ) && function_exists( 'add_action' ) ) {
			$hook = static function ( $phpmailer ) use ( $inline_images ): void {
				if ( ! is_object( $phpmailer ) || ! method_exists( $phpmailer, 'addEmbeddedImage' ) ) {
					return;
				}
				if ( method_exists( $phpmailer, 'isHTML' ) ) {
					$phpmailer->isHTML( true );
				}
				foreach ( $inline_images as $img ) {
					if ( ! empty( $img['path'] ) && is_file( $img['path'] ) ) {
						$phpmailer->addEmbeddedImage( $img['path'], $img['cid'], $img['name'], 'base64', 'image/png' );
					}
				}
			};
			add_action( 'phpmailer_init', $hook, 10, 1 );
		}

		try {
			return (bool) wp_mail( $to, $subject, $html, $headers, $attachments );
		} finally {
			if ( $hook !== null && function_exists( 'remove_action' ) ) {
				remove_action( 'phpmailer_init', $hook, 10 );
			}
			if ( ! empty( $inline_images ) ) {
				$inline_paths = array_map( static function ( array $img ): string {
					return (string) ( $img['path'] ?? '' );
				}, $inline_images );
				self::delete_temp_files( $inline_paths );
			}
		}
	}

	private static function mail_headers(): array {
		$from_name  = (string) get_option( 'woocommerce_email_from_name', get_bloginfo( 'name' ) );
		$from_email = sanitize_email( (string) get_option( 'woocommerce_email_from_address', get_option( 'admin_email' ) ) );
		$reply_to   = sanitize_email( (string) WooEvents_Settings::get( 'contact_email', '' ) );

		$headers = [ 'Content-Type: text/html; charset=UTF-8' ];
		if ( $from_email !== '' ) {
			$safe_name = str_replace( [ "\r", "\n" ], '', wp_specialchars_decode( $from_name, ENT_QUOTES ) );
			$headers[] = sprintf( 'From: %s <%s>', $safe_name, $from_email );
		}
		if ( $reply_to !== '' && is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}
		return $headers;
	}

	private static function build_order_context( WC_Order $order, array $tickets, bool $inline_qr ): array {
		$first_name = trim( (string) $order->get_billing_first_name() );
		$last_name  = trim( (string) $order->get_billing_last_name() );
		$full_name  = trim( $first_name . ' ' . $last_name );
		if ( $full_name === '' ) {
			$full_name = trim( (string) $order->get_formatted_billing_full_name() );
		}
		if ( $first_name === '' ) {
			$first_name = $full_name !== '' ? explode( ' ', $full_name )[0] : WooEvents_Helpers::t( 'Φίλε/η', 'Friend' );
		}

		$events  = self::group_tickets_by_event( $tickets );
		$primary = $events[0]['details'] ?? WooEvents_Helpers::get_event_details( 0 );

		return [
			'customer_name'       => $full_name,
			'customer_first_name' => $first_name,
			'order_number'        => (string) $order->get_order_number(),
			'order_total'         => wp_strip_all_tags( (string) $order->get_formatted_order_total() ),
			'payment_method'      => (string) $order->get_payment_method_title(),
			'is_test_order'       => $order->get_meta( '_wooevents_test_order' ) === 'yes',
			'seats_count'         => count( $tickets ),
			'events'              => $events,
			'primary'             => $primary,
			'tickets'             => $tickets,
			'inline_qr'           => $inline_qr,
			'embed_qr'            => ! $inline_qr,
		];
	}

	/**
	 * Builds email context directly from order line items for cancelled orders so no QR tickets are minted.
	 */
	private static function build_cancelled_order_context( WC_Order $order ): array {
		$first_name = trim( (string) $order->get_billing_first_name() );
		$last_name  = trim( (string) $order->get_billing_last_name() );
		$full_name  = trim( $first_name . ' ' . $last_name );
		if ( $full_name === '' ) {
			$full_name = trim( (string) $order->get_formatted_billing_full_name() );
		}
		if ( $first_name === '' ) {
			$first_name = $full_name !== '' ? explode( ' ', $full_name )[0] : WooEvents_Helpers::t( 'Φίλε/η', 'Friend' );
		}

		$events      = [];
		$seen_keys   = [];
		$seats_count = 0;

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$pid = (int) $item->get_product_id();
			if ( ! WooEvents_Helpers::is_event_product( $pid ) ) {
				continue;
			}
			$vid         = (int) $item->get_variation_id();
			$seats_count += max( 1, (int) $item->get_quantity() );
			$key         = $pid . ':' . $vid;
			if ( isset( $seen_keys[ $key ] ) ) {
				continue;
			}
			$seen_keys[ $key ] = true;

			$vlabel  = WooEvents_Tickets::extract_variation_label( $item );
			$details = WooEvents_Helpers::get_event_details( $pid, $vid, $vlabel );
			if ( $details['title'] === '' ) {
				$details['title'] = (string) $item->get_name();
			}
			$events[] = [
				'details'    => $details,
				'tickets'    => [],
				'first_code' => '',
				'first_sig'  => '',
				'gcal_url'   => '',
				'ics_url'    => '',
			];
		}

		$primary = $events[0]['details'] ?? WooEvents_Helpers::get_event_details( 0 );

		return [
			'customer_name'       => $full_name,
			'customer_first_name' => $first_name,
			'order_number'        => (string) $order->get_order_number(),
			'order_total'         => wp_strip_all_tags( (string) $order->get_formatted_order_total() ),
			'payment_method'      => (string) $order->get_payment_method_title(),
			'is_test_order'       => $order->get_meta( '_wooevents_test_order' ) === 'yes',
			'seats_count'         => max( 1, $seats_count ),
			'events'              => $events,
			'primary'             => $primary,
			'tickets'             => [],
			'inline_qr'           => false,
			'embed_qr'            => false,
		];
	}

	/**
	 * Context for one unique attendee email (all their seats for the event, possibly across several orders).
	 *
	 * @param array<string,mixed> $recipient One entry from get_event_recipients().
	 */
	private static function build_recipient_context( array $recipient, bool $inline_qr = false ): array {
		$full_name  = trim( (string) ( $recipient['customer_name'] ?? '' ) );
		$first_name = trim( (string) ( $recipient['customer_first_name'] ?? '' ) );
		if ( $first_name === '' ) {
			$first_name = $full_name !== '' ? explode( ' ', $full_name )[0] : WooEvents_Helpers::t( 'Φίλε/η', 'Friend' );
		}
		if ( $full_name === '' ) {
			$full_name = $first_name;
		}

		$tickets       = is_array( $recipient['tickets'] ?? null ) ? $recipient['tickets'] : [];
		$events        = self::group_tickets_by_event( $tickets );
		$primary       = $events[0]['details'] ?? WooEvents_Helpers::get_event_details(
			(int) ( $recipient['primary_product_id'] ?? 0 ),
			(int) ( $recipient['primary_variation_id'] ?? 0 ),
			(string) ( $recipient['primary_variation_label'] ?? '' )
		);
		$order_numbers = is_array( $recipient['order_numbers'] ?? null ) ? $recipient['order_numbers'] : [];

		return [
			'customer_name'       => $full_name,
			'customer_first_name' => $first_name,
			'order_number'        => implode( ', ', $order_numbers ),
			'order_total'         => '',
			'payment_method'      => '',
			'is_test_order'       => ! empty( $recipient['is_test'] ),
			'seats_count'         => max( 1, (int) ( $recipient['seats_count'] ?? count( $tickets ) ) ),
			'events'              => $events,
			'primary'             => $primary,
			'tickets'             => $tickets,
			'inline_qr'           => $inline_qr,
			'embed_qr'            => ! $inline_qr,
		];
	}

	/**
	 * Groups ticket rows by event + session and resolves each group's details and calendar links.
	 *
	 * @param array<int,array<string,mixed>> $tickets
	 * @return array<int,array<string,mixed>>
	 */
	private static function group_tickets_by_event( array $tickets ): array {
		$grouped = [];
		foreach ( $tickets as $t ) {
			$key = (int) $t['product_id'] . ':' . (int) $t['variation_id'];
			if ( ! isset( $grouped[ $key ] ) ) {
				$details = WooEvents_Helpers::get_event_details(
					(int) $t['product_id'],
					(int) $t['variation_id'],
					(string) $t['variation_label']
				);
				if ( $details['title'] === '' ) {
					$details['title'] = (string) $t['event_title'];
				}
				$sig             = WooEvents_Helpers::sign_ticket(
					$t['ticket_code'],
					(int) $t['order_id'],
					(int) $t['product_id'],
					(int) $t['variation_id']
				);
				$grouped[ $key ] = [
					'details'    => $details,
					'tickets'    => [],
					'first_code' => $t['ticket_code'],
					'first_sig'  => $sig,
					'gcal_url'   => WooEvents_Helpers::build_google_calendar_url( $details ),
					'ics_url'    => $details['start_dt'] instanceof DateTimeImmutable ? WooEvents_Helpers::get_ics_download_url( $t['ticket_code'], $sig ) : '',
				];
			}
			$grouped[ $key ]['tickets'][] = $t;
		}

		return array_values( $grouped );
	}

	private static function build_sample_context( int $product_id = 0, bool $inline_qr = true, int $variation_id = 0 ): array {
		$chosen = null;

		if ( $product_id > 0 && function_exists( 'wc_get_product' ) ) {
			$p = wc_get_product( $product_id );
			if ( $p instanceof WC_Product ) {
				$chosen = $p;
			}
		}
		if ( ! $chosen ) {
			$events_list = WooEvents_Helpers::get_event_products();
			if ( ! empty( $events_list ) ) {
				$chosen = $events_list[0];
			}
		}

		$pid = 0;
		$vid = 0;
		$vlabel = '';
		if ( $chosen instanceof WC_Product ) {
			$pid = $chosen->get_id();
			if ( $chosen->is_type( 'variable' ) ) {
				$children = array_map( 'intval', $chosen->get_children() );
				if ( $variation_id > 0 && in_array( $variation_id, $children, true ) ) {
					$vid = $variation_id;
				} elseif ( ! empty( $children ) ) {
					$vid = (int) $children[0];
				}
				if ( $vid > 0 ) {
					$var = wc_get_product( $vid );
					if ( $var instanceof WC_Product_Variation ) {
						$vlabel = trim( wp_strip_all_tags( wc_get_formatted_variation( $var, true, false, false ) ) );
					}
				}
			}
		}

		$details = WooEvents_Helpers::get_event_details( $pid, $vid, $vlabel );
		if ( $details['title'] === '' ) {
			$details['title'] = WooEvents_Helpers::t( 'Δημιουργικό Workshop Terrarium', 'Creative Terrarium Workshop' );
		}
		if ( ! $details['start_dt'] instanceof DateTimeImmutable ) {
			$tz                  = WooEvents_Helpers::site_timezone();
			$sample_start        = ( new DateTimeImmutable( 'tomorrow 18:00:00', $tz ) );
			$dur                 = max( 60, (int) $details['duration_min'] );
			$details['start_dt'] = $sample_start;
			$details['end_dt']   = $sample_start->modify( '+' . $dur . ' minutes' );
			$details['date_formatted']   = function_exists( 'wp_date' )
				? wp_date( 'l, d/m/Y', $sample_start->getTimestamp(), $tz )
				: $sample_start->format( 'd/m/Y' );
			$details['time_formatted']   = $sample_start->format( 'H:i' );
			$details['datetime_display'] = $details['date_formatted'] . ' • ' . $details['time_formatted'];
		}
		if ( $details['location_name'] === '' ) {
			$details['location_name'] = (string) get_bloginfo( 'name' );
		}
		if ( empty( $details['event_url'] ) ) {
			$details['event_url'] = home_url( '/' );
		}
		if ( $details['review_url'] === '' ) {
			$details['review_url'] = home_url( '/' );
		}

		$sample_code = 'WE-SAMPLE0001';
		$sample_sig  = WooEvents_Helpers::sign_ticket( $sample_code, 0, 0, 0 );
		$sample_user = wp_get_current_user();
		$first_name  = ( $sample_user && $sample_user->first_name !== '' ) ? $sample_user->first_name : WooEvents_Helpers::t( 'Μαρία', 'Maria' );
		$full_name   = ( $sample_user && trim( $sample_user->first_name . ' ' . $sample_user->last_name ) !== '' )
			? trim( $sample_user->first_name . ' ' . $sample_user->last_name )
			: WooEvents_Helpers::t( 'Μαρία Παπαδοπούλου', 'Maria Papadopoulou' );

		$tickets = [
			[
				'id'              => 0,
				'order_id'        => 0,
				'product_id'      => 0,
				'variation_id'    => 0,
				'ticket_index'    => 1,
				'ticket_code'     => $sample_code,
				'customer_name'   => $full_name,
				'customer_email'  => $sample_user ? $sample_user->user_email : 'test@example.com',
				'customer_phone'  => '6900000000',
				'event_title'     => $details['title'],
				'variation_label' => $details['datetime_display'],
			],
		];

		$event_entry = [
			'details'    => $details,
			'tickets'    => $tickets,
			'first_code' => $sample_code,
			'first_sig'  => $sample_sig,
			'gcal_url'   => WooEvents_Helpers::build_google_calendar_url( $details ),
			'ics_url'    => '',
		];

		return [
			'customer_name'       => $full_name,
			'customer_first_name' => $first_name,
			'order_number'        => '1042',
			'order_total'         => '45,00 €',
			'payment_method'      => WooEvents_Helpers::t( 'Κάρτα / Δοκιμαστική Πληρωμή', 'Card / Test Payment' ),
			'is_test_order'       => true,
			'seats_count'         => 1,
			'events'              => [ $event_entry ],
			'primary'             => $details,
			'tickets'             => $tickets,
			'inline_qr'           => $inline_qr,
			'embed_qr'            => ! $inline_qr,
		];
	}

	private static function build_vars( array $ctx ): array {
		$p         = $ctx['primary'];
		$site_name = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );

		return [
			'{customer_name}'       => (string) $ctx['customer_name'],
			'{customer_first_name}' => (string) $ctx['customer_first_name'],
			'{event_name}'          => (string) ( $p['title'] ?? '' ),
			'{event_date}'          => (string) ( $p['date_formatted'] ?? '' ),
			'{event_time}'          => (string) ( $p['time_formatted'] ?? '' ),
			'{event_datetime}'      => (string) ( $p['datetime_display'] ?? '' ),
			'{event_schedule}'      => (string) ( $p['variation_label'] !== '' ? $p['variation_label'] : ( $p['datetime_display'] ?? '' ) ),
			'{event_duration}'      => (string) ( $p['duration_label'] ?? '' ),
			'{event_location}'      => (string) ( $p['location_name'] ?? '' ),
			'{event_address}'       => (string) ( $p['location_address'] ?? '' ),
			'{event_instructor}'    => (string) ( $p['instructor'] ?? '' ),
			'{seats_count}'         => (string) $ctx['seats_count'],
			'{order_number}'        => (string) $ctx['order_number'],
			'{order_total}'         => (string) $ctx['order_total'],
			'{contact_phone}'       => trim( (string) WooEvents_Settings::get( 'contact_phone', '' ) ),
			'{contact_email}'       => trim( (string) WooEvents_Settings::get( 'contact_email', '' ) ),
			'{site_name}'           => $site_name,
		];
	}

	private static function resolve_logo_url(): string {
		$custom = trim( (string) WooEvents_Settings::get( 'brand_logo_url', '' ) );
		if ( $custom !== '' ) {
			return $custom;
		}
		if ( function_exists( 'get_theme_mod' ) && function_exists( 'wp_get_attachment_image_url' ) ) {
			$logo_id = (int) get_theme_mod( 'custom_logo' );
			if ( $logo_id > 0 ) {
				$url = wp_get_attachment_image_url( $logo_id, 'medium' );
				if ( is_string( $url ) && $url !== '' ) {
					return $url;
				}
			}
		}
		return '';
	}

	private static function build_email( string $type, array $ctx, array $overrides = [] ): array {
		$vars      = self::build_vars( $ctx );
		$accent    = (string) WooEvents_Settings::get( 'brand_accent_color', '#2D4A3E' );
		$top_bar   = $type === 'update' ? '#D97706' : $accent;
		$logo_url  = self::resolve_logo_url();
		$site_name = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$lang      = WooEvents_Helpers::is_greek() ? 'el' : 'en';

		if ( $type === 'update' ) {
			$defaults = self::get_update_defaults();
			$subject  = WooEvents_Helpers::replace_placeholders( (string) ( $overrides['subject'] ?? $defaults['subject'] ), $vars );
			$badge    = WooEvents_Helpers::replace_placeholders( (string) ( $overrides['badge'] ?? $defaults['badge'] ), $vars );
			$heading  = WooEvents_Helpers::replace_placeholders( (string) ( $overrides['heading'] ?? $subject ), $vars );
			$intro    = WooEvents_Helpers::replace_placeholders( (string) ( $overrides['message'] ?? '' ), $vars );
		} elseif ( $type === 'reminder' ) {
			$subject = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'reminder_subject', '' ), $vars );
			$badge   = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'reminder_badge', '' ), $vars );
			$heading = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'reminder_heading', '' ), $vars );
			$intro   = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'reminder_body', '' ), $vars );
		} elseif ( $type === 'review' ) {
			$subject = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'review_subject', '' ), $vars );
			$badge   = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'review_badge', '' ), $vars );
			$heading = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'review_heading', '' ), $vars );
			$intro   = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'review_body', '' ), $vars );
		} elseif ( $type === 'cancelled' ) {
			$subject = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'cancelled_subject', '' ), $vars );
			$badge   = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'cancelled_badge', '' ), $vars );
			$heading = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'cancelled_heading', '' ), $vars );
			$intro   = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'cancelled_body', '' ), $vars );
		} else {
			$subject = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'completed_subject', '' ), $vars );
			$badge   = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'completed_badge', '' ), $vars );
			$heading = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'completed_heading', '' ), $vars );
			$intro   = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'completed_intro', '' ), $vars );
		}

		$subject = trim( str_replace( [ "\r", "\n" ], ' ', wp_strip_all_tags( $subject ) ) );
		if ( $subject === '' ) {
			$subject = $site_name . ' — ' . ( $ctx['primary']['title'] ?? 'Workshop' );
		}

		$show_event_card    = ! in_array( $type, [ 'review', 'cancelled' ], true ) && ( $type !== 'update' || ! empty( $overrides['include_event_details'] ) );
		$show_location      = $show_event_card && ( $type === 'reminder' || $type === 'update' || WooEvents_Settings::get_bool( 'completed_show_location' ) );
		$show_calendar      = ( $type === 'completed' && WooEvents_Settings::get_bool( 'completed_show_calendar' ) )
			|| ( $type === 'update' && ! empty( $overrides['include_calendar'] ) );
		$show_qr            = $type === 'completed'
			|| ( $type === 'reminder' && WooEvents_Settings::get_bool( 'reminder_include_qr' ) )
			|| ( $type === 'update' && ! empty( $overrides['include_qr'] ) );
		$show_what_to_bring = ( $type === 'completed' && WooEvents_Settings::get_bool( 'completed_show_what_to_bring' ) )
			|| ( $type === 'reminder' && WooEvents_Settings::get_bool( 'reminder_include_what_to_bring' ) );
		$show_order_summary = $type === 'completed' && WooEvents_Settings::get_bool( 'completed_show_order_summary' );
		$show_contact       = $type !== 'completed' || WooEvents_Settings::get_bool( 'completed_show_contact' );

		$what_to_bring_title = WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'completed_what_to_bring_title', '' ), $vars );
		$what_to_bring_text  = trim( (string) ( $ctx['primary']['extra_info'] ?? '' ) );
		if ( $what_to_bring_text !== '' ) {
			$what_to_bring_text = WooEvents_Helpers::replace_placeholders( $what_to_bring_text, $vars );
		}
		$cancel_policy = $type === 'completed'
			? trim( WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'completed_cancellation_policy', '' ), $vars ) )
			: '';
		$footer_note   = trim( WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'completed_footer_note', '' ), $vars ) );

		$contact_phone  = trim( (string) WooEvents_Settings::get( 'contact_phone', '' ) );
		$contact_email  = trim( (string) WooEvents_Settings::get( 'contact_email', '' ) );
		$social_label   = trim( (string) WooEvents_Settings::get( 'contact_social_label', '' ) );
		$social_url     = trim( (string) WooEvents_Settings::get( 'contact_social_url', '' ) );

		$qr_cids       = [];
		$inline_images = [];
		if ( $show_qr && ! empty( $ctx['tickets'] ) && empty( $ctx['inline_qr'] ) && ! empty( $ctx['embed_qr'] ) ) {
			foreach ( $ctx['tickets'] as $t ) {
				$code = (string) ( $t['ticket_code'] ?? '' );
				if ( $code === '' || isset( $qr_cids[ $code ] ) ) {
					continue;
				}
				$sig = WooEvents_Helpers::sign_ticket(
					$code,
					(int) $t['order_id'],
					(int) $t['product_id'],
					(int) $t['variation_id']
				);
				$png  = WooEvents_QR::render_png( WooEvents_Helpers::get_verify_url( $code, $sig ), 6, 4 );
				$path = self::write_qr_temp_file( $code, $png );
				if ( $path !== '' ) {
					$cid                    = 'we-qr-' . strtolower( preg_replace( '/[^A-Za-z0-9]/', '', $code ) );
					$qr_cids[ $code ]       = $cid;
					$inline_images[ $code ] = [
						'path' => $path,
						'cid'  => $cid,
						'name' => basename( $path ),
					];
				}
			}
		}

		$html = self::render_template(
			'email',
			compact( 'accent', 'badge', 'cancel_policy', 'contact_email', 'contact_phone', 'ctx', 'footer_note', 'heading', 'intro', 'lang', 'logo_url', 'qr_cids', 'show_calendar', 'show_contact', 'show_event_card', 'show_location', 'show_order_summary', 'show_qr', 'show_what_to_bring', 'site_name', 'social_label', 'social_url', 'subject', 'top_bar', 'type', 'vars', 'what_to_bring_text', 'what_to_bring_title' )
		);

		return [
			'subject'       => $subject,
			'html'          => $html,
			'inline_images' => array_values( $inline_images ),
		];
	}

	/**
	 * Renders a PHP template from includes/templates/ with the given variables and returns the output.
	 */
	private static function render_template( string $name, array $vars ): string {
		extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		ob_start();
		include WOOEVENTS_DIR . 'includes/templates/' . $name . '.php';
		return (string) ob_get_clean();
	}

	/**
	 * Writes a QR PNG to a private temp file for inline MIME (cid:) embedding.
	 * The caller deletes it right after wp_mail().
	 *
	 * @return string File path, or '' on failure.
	 */
	private static function write_qr_temp_file( string $ticket_code, string $png ): string {
		if ( $png === '' ) {
			return '';
		}
		$base = function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir();
		$dir  = rtrim( $base, '/\\' ) . '/wooevents-qr-' . bin2hex( random_bytes( 8 ) );
		$ok   = function_exists( 'wp_mkdir_p' ) ? wp_mkdir_p( $dir ) : @mkdir( $dir, 0700, true );
		if ( ! $ok ) {
			return '';
		}
		$safe = preg_replace( '/[^A-Za-z0-9\-_]/', '', $ticket_code );
		$name = 'ticket-' . ( $safe !== '' ? $safe : 'qr' ) . '.png';
		$path = $dir . '/' . ( function_exists( 'sanitize_file_name' ) ? sanitize_file_name( $name ) : $name );
		if ( @file_put_contents( $path, $png ) === false ) {
			@rmdir( $dir );
			return '';
		}
		return $path;
	}

	/**
	 * Writes an .ics calendar file for an email attachment. It lives in the system temp folder
	 * (outside the web root) inside a random directory, and the caller deletes it right after wp_mail().
	 *
	 * @return string File path, or '' when there is nothing to attach or the file could not be written.
	 */
	private static function write_ics_temp_file( array $details, string $slug, string $extra_desc = '' ): string {
		$ics = WooEvents_Helpers::build_ics_content( $details, $slug, $extra_desc );
		if ( $ics === '' ) {
			return '';
		}
		$dir = trailingslashit( get_temp_dir() ) . 'wooevents-' . bin2hex( random_bytes( 8 ) );
		if ( ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		$path = $dir . '/' . sanitize_file_name( 'workshop-' . $slug . '.ics' );
		if ( file_put_contents( $path, $ics ) === false ) {
			@rmdir( $dir );
			return '';
		}
		return $path;
	}

	/**
	 * @param array<int,string> $paths Files made by write_ics_temp_file() (empty strings are ignored).
	 */
	private static function delete_temp_files( array $paths ): void {
		foreach ( $paths as $path ) {
			if ( is_string( $path ) && $path !== '' && is_file( $path ) ) {
				@unlink( $path );
				@rmdir( dirname( $path ) );
			}
		}
	}

	/**
	 * Older versions kept .ics files in uploads/wooevents-ics (guarded only by .htaccess, which Nginx ignores).
	 * Removes that folder once, during the plugin upgrade.
	 */
	public static function purge_legacy_ics_dir(): void {
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) || empty( $upload['basedir'] ) ) {
			return;
		}
		$dir = trailingslashit( $upload['basedir'] ) . 'wooevents-ics';
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) scandir( $dir ) as $name ) {
			if ( is_file( $dir . '/' . $name ) ) {
				@unlink( $dir . '/' . $name );
			}
		}
		@rmdir( $dir );
	}
}
