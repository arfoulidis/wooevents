<?php

defined( 'ABSPATH' ) || exit;

class WooEvents_Verify {
	private const COOKIE_ACTIVE_EVENT = 'wooevents_active_event';
	private const COOKIE_AUTO_CHECKIN = 'wooevents_auto_checkin';
	private const EVENT_OPTIONS_TRANSIENT = 'wooevents_verify_event_options';

	public static function init(): void {
		add_action( 'template_redirect', [ __CLASS__, 'handle_verify_request' ], 2 );
	}

	public static function handle_verify_request(): void {
		if ( ! isset( $_GET['we_verify'] ) ) {
			return;
		}

		$code = sanitize_text_field( wp_unslash( $_GET['we_verify'] ) );
		$sig  = isset( $_GET['sig'] ) ? sanitize_text_field( wp_unslash( $_GET['sig'] ) ) : '';

		$current_url = WooEvents_Helpers::get_verify_url( $code, $sig );
		if ( ! empty( $_GET['preview'] ) ) {
			$current_url = add_query_arg( 'preview', '1', $current_url );
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( $current_url ) );
			exit;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die(
				esc_html( WooEvents_Helpers::t(
					'Μόνο το προσωπικό του καταστήματος μπορεί να ελέγξει εισιτήρια.',
					'Only store staff can verify tickets.'
				) ),
				403
			);
		}

		$ticket    = WooEvents_Tickets::get_by_code( $code );
		$valid_sig = false;
		if ( $ticket ) {
			$expected = WooEvents_Helpers::sign_ticket(
				$ticket['ticket_code'],
				(int) $ticket['order_id'],
				(int) $ticket['product_id'],
				(int) $ticket['variation_id']
			);
			$valid_sig = WooEvents_Helpers::verify_sig( $expected, $sig );
		}

		$active_event = self::get_active_event_cookie();
		$order        = $ticket ? wc_get_order( (int) $ticket['order_id'] ) : null;
		$order        = $order instanceof WC_Order ? $order : null; // wc_get_order() returns false when the order is gone.
		$order_status = $order ? $order->get_status() : '';
		$state        = ( $ticket && $valid_sig )
			? WooEvents_Helpers::evaluate_ticket_state( $ticket, $order_status, $active_event )
			: [ 'code' => 'invalid', 'ok' => false ];

		if ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
			check_admin_referer( 'wooevents_verify_action' );
			$action   = isset( $_POST['we_action'] ) ? sanitize_key( wp_unslash( $_POST['we_action'] ) ) : '';
			$redirect = $current_url;

			if ( $action === 'set_active_event' ) {
				$raw_key = isset( $_POST['active_event'] ) ? sanitize_text_field( wp_unslash( $_POST['active_event'] ) ) : '';
				if ( $raw_key !== '' && ! preg_match( '/^\d+:(\d+|all)$/', $raw_key ) ) {
					$raw_key = '';
				}
				self::set_cookie( self::COOKIE_ACTIVE_EVENT, $raw_key, $raw_key === '' ? -3600 : 12 * HOUR_IN_SECONDS );
			} elseif ( $action === 'set_auto_checkin' ) {
				$val = ! empty( $_POST['auto_checkin'] ) ? '1' : '0';
				self::set_cookie( self::COOKIE_AUTO_CHECKIN, $val, 12 * HOUR_IN_SECONDS );
			} elseif ( $ticket && $valid_sig ) {
				if ( $action === 'checkin' ) {
					// Re-check payment status and the event lock: the page may be stale (refund, wrong date).
					if ( WooEvents_Helpers::can_check_in( $state['code'], false ) && WooEvents_Tickets::check_in( (int) $ticket['id'], get_current_user_id() ) ) {
						$redirect = add_query_arg( 'we_checked_now', '1', $current_url );
					}
				} elseif ( $action === 'checkin_all' ) {
					$res = WooEvents_Helpers::can_check_in( $state['code'], true )
						? WooEvents_Tickets::check_in_order_event(
							(int) $ticket['order_id'],
							(int) $ticket['product_id'],
							(int) $ticket['variation_id'],
							get_current_user_id()
						)
						: [ 'count' => 0 ];
					if ( $res['count'] > 0 ) {
						$redirect = add_query_arg( 'we_checked_now', '1', $current_url );
					}
				} elseif ( $action === 'undo_checkin' ) {
					WooEvents_Tickets::undo_check_in( (int) $ticket['id'] );
					// Tell the page not to auto check the ticket straight back in.
					$redirect = add_query_arg( 'we_undone', '1', $current_url );
				}
			}

			wp_safe_redirect( $redirect );
			exit;
		}

		$auto_checkin    = self::get_auto_checkin_cookie();
		$is_preview      = ! empty( $_GET['preview'] );
		$just_checked_in = ! empty( $_GET['we_checked_now'] );
		$just_undone     = ! empty( $_GET['we_undone'] );

		self::render_page( $ticket, $valid_sig, $order, $order_status, $state, $active_event, $auto_checkin, $is_preview, $just_checked_in, $just_undone, $current_url );
		exit;
	}

	/**
	 * Options for the "lock check-in to an event" dropdown, cached because every scan renders this page twice.
	 * Cleared when an event product or variation is saved (see WooEvents_Product).
	 *
	 * @return array<string,string> Map of "productId:variationId|all" => label.
	 */
	private static function get_event_lock_options(): array {
		$cached = get_transient( self::EVENT_OPTIONS_TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$options = [];
		foreach ( WooEvents_Helpers::get_event_products() as $ev ) {
			if ( $ev->get_status() === 'draft' ) {
				continue;
			}
			$pid                      = $ev->get_id();
			$options[ $pid . ':all' ] = $ev->get_name();
			if ( ! $ev->is_type( 'variable' ) ) {
				continue;
			}
			foreach ( $ev->get_children() as $vid ) {
				$var = wc_get_product( $vid );
				if ( ! $var ) {
					continue;
				}
				$vlabel                          = trim( wp_strip_all_tags( wc_get_formatted_variation( $var, true, false, false ) ) );
				$options[ $pid . ':' . $vid ] = '— ' . $ev->get_name() . ( $vlabel ? ' (' . $vlabel . ')' : '' );
			}
		}

		set_transient( self::EVENT_OPTIONS_TRANSIENT, $options, 5 * MINUTE_IN_SECONDS );
		return $options;
	}

	public static function clear_event_options_cache(): void {
		delete_transient( self::EVENT_OPTIONS_TRANSIENT );
	}

	private static function get_active_event_cookie(): string {
		if ( empty( $_COOKIE[ self::COOKIE_ACTIVE_EVENT ] ) ) {
			return '';
		}
		$val = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_ACTIVE_EVENT ] ) );
		return preg_match( '/^\d+:(\d+|all)$/', $val ) ? $val : '';
	}

	private static function get_auto_checkin_cookie(): bool {
		if ( ! isset( $_COOKIE[ self::COOKIE_AUTO_CHECKIN ] ) ) {
			return true;
		}
		return sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_AUTO_CHECKIN ] ) ) !== '0';
	}

	private static function set_cookie( string $name, string $val, int $ttl ): void {
		setcookie(
			$name,
			$val,
			[
				'expires'  => time() + $ttl,
				'path'     => COOKIEPATH ?: '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			]
		);
	}

	private static function render_page( ?array $ticket, bool $valid_sig, ?WC_Order $order, string $order_status, array $state, string $active_event, bool $auto_checkin, bool $is_preview, bool $just_checked_in, bool $just_undone, string $current_url ): void {
		$event_options = self::get_event_lock_options();
		$banners = [
			'valid'       => [ '#15803d', WooEvents_Helpers::t( 'ΕΓΚΥΡΟ ΕΙΣΙΤΗΡΙΟ', 'VALID TICKET' ) ],
			'checked_in'  => [ '#b45309', WooEvents_Helpers::t( 'ΗΔΗ ΕΛΕΓΜΕΝΟ', 'ALREADY CHECKED IN' ) ],
			'wrong_event' => [ '#b91c1c', WooEvents_Helpers::t( 'ΛΑΘΟΣ ΕΚΔΗΛΩΣΗ / ΗΜΕΡΟΜΗΝΙΑ', 'WRONG EVENT / DATE' ) ],
			'unpaid'      => [ '#b45309', WooEvents_Helpers::t( 'ΕΚΚΡΕΜΕΙ ΠΛΗΡΩΜΗ', 'PAYMENT PENDING' ) ],
			'cancelled'   => [ '#b91c1c', WooEvents_Helpers::t( 'ΑΚΥΡΩΜΕΝΗ ΠΑΡΑΓΓΕΛΙΑ', 'ORDER CANCELLED / REFUNDED' ) ],
			'invalid'     => [ '#b91c1c', WooEvents_Helpers::t( 'ΑΚΥΡΟ ΕΙΣΙΤΗΡΙΟ', 'INVALID TICKET' ) ],
		];

		if ( $just_checked_in && $state['code'] === 'checked_in' ) {
			$color = '#15803d';
			$title = WooEvents_Helpers::t( 'ΕΠΙΤΥΧΕΣ CHECK-IN!', 'CHECKED IN!' );
		} else {
			[ $color, $title ] = $banners[ $state['code'] ] ?? $banners['invalid'];
		}

		$siblings        = [];
		$seat_total      = 1;
		$unchecked_other = 0;
		if ( $ticket && $valid_sig ) {
			$siblings   = WooEvents_Tickets::get_order_event_tickets(
				(int) $ticket['order_id'],
				(int) $ticket['product_id'],
				(int) $ticket['variation_id']
			);
			$seat_total = max( 1, count( $siblings ) );
			foreach ( $siblings as $sib ) {
				if ( (int) $sib['id'] !== (int) $ticket['id'] && empty( $sib['checked_in_at'] ) ) {
					$unchecked_other++;
				}
			}
		}

		$can_checkin_all = $unchecked_other > 0
			&& in_array( $order_status, [ 'processing', 'completed' ], true )
			&& $state['code'] !== 'wrong_event';

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( WooEvents_Helpers::is_greek() ? 'el' : 'en' ); ?>">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="robots" content="noindex,nofollow" />
	<title><?php echo esc_html( $title ); ?> — WooEvents</title>
	<style>
		* { box-sizing: border-box; }
		body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f4f4f5; color: #111; padding: 16px; }
		.wrap { max-width: 520px; margin: 0 auto; }
		.bar { background: #fff; border: 1px solid #e4e4e7; border-radius: 6px; padding: 12px; margin-bottom: 14px; }
		.bar label.lbl-top { display: block; font-size: 12px; font-weight: 600; color: #52525b; margin-bottom: 6px; text-transform: uppercase; }
		.bar select { width: 100%; min-height: 40px; padding: 8px; font-size: 14px; border: 1px solid #d4d4d8; border-radius: 4px; background: #fff; }
		.bar-toggle { display: flex; align-items: center; gap: 8px; margin-top: 10px; font-size: 14px; font-weight: 500; cursor: pointer; }
		.status { background: <?php echo esc_attr( $color ); ?>; color: #fff; padding: 20px 16px; border-radius: 8px; text-align: center; margin-bottom: 14px; }
		.status h1 { margin: 0; font-size: 22px; letter-spacing: 0.4px; }
		.status p { margin: 6px 0 0; font-size: 14px; opacity: 0.95; }
		.card { background: #fff; border: 1px solid #e4e4e7; border-radius: 8px; padding: 16px; margin-bottom: 14px; }
		.row { padding: 8px 0; border-bottom: 1px solid #f4f4f5; }
		.row:last-child { border-bottom: 0; }
		.lbl { font-size: 12px; color: #71717a; text-transform: uppercase; }
		.val { font-size: 16px; font-weight: 600; margin-top: 2px; word-break: break-word; }
		.btn { width: 100%; min-height: 52px; border: 0; border-radius: 6px; font-size: 16px; font-weight: 700; cursor: pointer; margin-bottom: 10px; }
		.btn-ok { background: #15803d; color: #fff; }
		.btn-all { background: #111; color: #fff; }
		.btn-undo { background: #e4e4e7; color: #111; }
		.links { text-align: center; margin-top: 16px; font-size: 14px; }
		.links a { color: #111; }
	</style>
</head>
<body>
<div class="wrap">
	<div class="bar">
		<form method="post" action="<?php echo esc_url( $current_url ); ?>">
			<?php wp_nonce_field( 'wooevents_verify_action' ); ?>
			<input type="hidden" name="we_action" value="set_active_event" />
			<label class="lbl-top" for="we-active-event"><?php echo esc_html( WooEvents_Helpers::t( 'Έλεγχος για Τρέχουσα Εκδήλωση:', 'Lock Check to Current Event:' ) ); ?></label>
			<select id="we-active-event" name="active_event" onchange="this.form.submit()">
				<option value=""><?php echo esc_html( WooEvents_Helpers::t( 'Όλες οι εκδηλώσεις (χωρίς περιορισμό)', 'Any event (no lock)' ) ); ?></option>
				<?php foreach ( $event_options as $opt_key => $opt_label ) : ?>
					<option value="<?php echo esc_attr( $opt_key ); ?>" <?php selected( $active_event, $opt_key ); ?>>
						<?php echo esc_html( $opt_label ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</form>

		<form method="post" action="<?php echo esc_url( $current_url ); ?>">
			<?php wp_nonce_field( 'wooevents_verify_action' ); ?>
			<input type="hidden" name="we_action" value="set_auto_checkin" />
			<label class="bar-toggle">
				<input type="checkbox" name="auto_checkin" value="1" <?php checked( $auto_checkin ); ?> onchange="this.form.submit()" />
				<span><?php echo esc_html( WooEvents_Helpers::t( 'Αυτόματο Check-in κατά τη σάρωση', 'Auto Check-in on Scan' ) ); ?></span>
			</label>
		</form>
	</div>

	<div class="status">
		<h1><?php echo esc_html( $title ); ?></h1>
		<?php if ( $state['code'] === 'checked_in' && ! empty( $ticket['checked_in_at'] ) ) : ?>
			<p><?php echo esc_html( $ticket['checked_in_at'] ); ?></p>
		<?php elseif ( ! $valid_sig ) : ?>
			<p><?php echo esc_html( WooEvents_Helpers::t( 'Μη έγκυρη υπογραφή QR.', 'QR signature mismatch.' ) ); ?></p>
		<?php endif; ?>
	</div>

	<?php if ( $ticket && $valid_sig ) : ?>
		<div class="card">
			<div class="row">
				<div class="lbl"><?php echo esc_html( WooEvents_Helpers::t( 'Εκδήλωση', 'Event' ) ); ?></div>
				<div class="val"><?php echo esc_html( $ticket['event_title'] ); ?></div>
			</div>
			<?php if ( $ticket['variation_label'] !== '' ) : ?>
				<div class="row">
					<div class="lbl"><?php echo esc_html( WooEvents_Helpers::t( 'Ημερομηνία / Ώρα', 'Date / Time' ) ); ?></div>
					<div class="val"><?php echo esc_html( $ticket['variation_label'] ); ?></div>
				</div>
			<?php endif; ?>
			<?php if ( $seat_total > 1 ) : ?>
				<div class="row">
					<div class="lbl"><?php echo esc_html( WooEvents_Helpers::t( 'Θέση Παραγγελίας', 'Order Seat' ) ); ?></div>
					<div class="val">
						<?php echo esc_html( sprintf( WooEvents_Helpers::t( 'Θέση %d / %d', 'Seat %d / %d' ), (int) $ticket['ticket_index'], $seat_total ) ); ?>
					</div>
				</div>
			<?php endif; ?>
			<div class="row">
				<div class="lbl"><?php echo esc_html( WooEvents_Helpers::t( 'Πελάτης', 'Attendee' ) ); ?></div>
				<div class="val">
					<?php echo esc_html( $ticket['customer_name'] ); ?>
					<?php if ( $ticket['customer_email'] !== '' ) : ?>
						<br /><small style="font-weight:400;color:#52525b;"><?php echo esc_html( $ticket['customer_email'] ); ?></small>
					<?php endif; ?>
					<?php if ( $ticket['customer_phone'] !== '' ) : ?>
						<br /><small style="font-weight:400;color:#52525b;"><?php echo esc_html( $ticket['customer_phone'] ); ?></small>
					<?php endif; ?>
				</div>
			</div>
			<div class="row">
				<div class="lbl"><?php echo esc_html( WooEvents_Helpers::t( 'Κωδικός & Παραγγελία', 'Code & Order' ) ); ?></div>
				<div class="val">
					<code><?php echo esc_html( $ticket['ticket_code'] ); ?></code>
					— #<?php echo esc_html( (string) $ticket['order_id'] ); ?>
					<?php if ( $order instanceof WC_Order ) : ?>
						(<?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?>)
					<?php endif; ?>
				</div>
			</div>
		</div>

		<?php if ( $state['code'] === 'valid' ) : ?>
			<form id="we-auto-checkin-form" method="post" action="<?php echo esc_url( $current_url ); ?>">
				<?php wp_nonce_field( 'wooevents_verify_action' ); ?>
				<input type="hidden" name="we_action" value="checkin" />
				<button type="submit" class="btn btn-ok">
					<?php echo esc_html( WooEvents_Helpers::t( 'Επιβεβαίωση Εισόδου (Check-in)', 'Check In Attendee' ) ); ?>
				</button>
			</form>
			<?php if ( WooEvents_Helpers::should_auto_submit_checkin( $auto_checkin, $is_preview, $just_undone, $state['code'] ) ) : ?>
				<script>document.getElementById('we-auto-checkin-form').submit();</script>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( $can_checkin_all ) : ?>
			<form method="post" action="<?php echo esc_url( $current_url ); ?>">
				<?php wp_nonce_field( 'wooevents_verify_action' ); ?>
				<input type="hidden" name="we_action" value="checkin_all" />
				<button type="submit" class="btn btn-all">
					<?php echo esc_html( sprintf(
						WooEvents_Helpers::t( 'Check-in όλες οι υπόλοιπες θέσεις (+%d)', 'Check in remaining seats (+%d)' ),
						$unchecked_other
					) ); ?>
				</button>
			</form>
		<?php endif; ?>

		<?php if ( $state['code'] === 'checked_in' ) : ?>
			<form method="post" action="<?php echo esc_url( $current_url ); ?>">
				<?php wp_nonce_field( 'wooevents_verify_action' ); ?>
				<input type="hidden" name="we_action" value="undo_checkin" />
				<button type="submit" class="btn btn-undo">
					<?php echo esc_html( WooEvents_Helpers::t( 'Αναίρεση Check-in', 'Undo Check-in' ) ); ?>
				</button>
			</form>
		<?php endif; ?>
	<?php endif; ?>

	<div class="links">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wooevents' ) ); ?>">
			&larr; <?php echo esc_html( WooEvents_Helpers::t( 'Λίστα Συμμετεχόντων', 'Back to Event Tickets' ) ); ?>
		</a>
	</div>
</div>
</body>
</html>
		<?php
	}
}
