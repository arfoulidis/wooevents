<?php
/**
 * Renders every WooEvents email type with minimal WordPress stubs and checks the output.
 * Run: php tests/email-check.php
 */

define( 'ABSPATH', __DIR__ . '/../' );
define( 'WOOEVENTS_DIR', __DIR__ . '/../' );

// Any PHP warning/notice (for example an undefined template variable) fails the test.
set_error_handler( static function ( int $no, string $str, string $file, int $line ): bool {
	fwrite( STDERR, "FAIL: PHP error [{$no}] {$str} in {$file}:{$line}\n" );
	exit( 1 );
} );

function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function wp_specialchars_decode( $s, $f = ENT_QUOTES ) { return htmlspecialchars_decode( (string) $s, $f ); }
function get_bloginfo( $k ) { return 'Airplants Studio'; }
$GLOBALS['we_test_options'] = [];
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['we_test_options'] ) ? $GLOBALS['we_test_options'][ $k ] : $d; }
function update_option( $k, $v, $a = false ) { $GLOBALS['we_test_options'][ $k ] = $v; return true; }
function home_url( $p = '/' ) { return 'https://example.com' . $p; }
function add_query_arg( $a, $b, $c = null ) {
	if ( is_array( $a ) ) {
		return $b . '?' . http_build_query( $a );
	}
	return $c . '?' . http_build_query( [ $a => $b ] );
}
function wp_get_current_user() { return (object) [ 'first_name' => 'Maria', 'last_name' => 'P', 'user_email' => 'maria@example.com' ]; }
function get_current_user_id() { return 1; }
function wp_date( $fmt, $ts, $tz = null ) { return ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz ?? new DateTimeZone( 'Europe/Athens' ) )->format( $fmt ); }
function sanitize_email( $e ) { return trim( (string) $e ); }
function is_email( $e ) { return filter_var( $e, FILTER_VALIDATE_EMAIL ) !== false; }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function wp_json_encode( $d ) { return json_encode( $d ); }
$GLOBALS['we_test_now'] = '2026-12-23 12:00:00';
function current_time( $type ) { return $GLOBALS['we_test_now']; }

$GLOBALS['we_test_mails']   = [];
$GLOBALS['we_test_actions'] = [];
function add_action( $hook, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['we_test_actions'][ $hook ][] = $cb;
}
function remove_action( $hook, $cb, $prio = 10 ) {
	if ( empty( $GLOBALS['we_test_actions'][ $hook ] ) ) {
		return;
	}
	$GLOBALS['we_test_actions'][ $hook ] = array_values( array_filter(
		$GLOBALS['we_test_actions'][ $hook ],
		static function ( $fn ) use ( $cb ): bool { return $fn !== $cb; }
	) );
}
function wp_mail( $to, $subject, $body, $headers = [], $attachments = [] ) {
	$phpmailer = new class {
		public bool $html = false;
		public array $embedded = [];
		public function isHTML( bool $is_html = true ): void { $this->html = $is_html; }
		public function addEmbeddedImage( string $path, string $cid, string $name = '', string $enc = 'base64', string $type = '' ): bool {
			$this->embedded[] = [
				'path'    => $path,
				'cid'     => $cid,
				'name'    => $name,
				'type'    => $type,
				'exists'  => is_file( $path ),
				'is_png'  => is_file( $path ) && substr( (string) file_get_contents( $path ), 0, 8 ) === "\x89PNG\r\n\x1a\n",
			];
			return true;
		}
	};
	foreach ( ( $GLOBALS['we_test_actions']['phpmailer_init'] ?? [] ) as $cb ) {
		$cb( $phpmailer );
	}
	$GLOBALS['we_test_mails'][] = [
		'to'       => $to,
		'subject'  => $subject,
		'body'     => $body,
		'embedded' => $phpmailer->embedded,
	];
	return true;
}

$GLOBALS['we_test_as_queue'] = [];
function as_enqueue_async_action( $hook, $args = [], $group = '' ) {
	$GLOBALS['we_test_as_queue'][] = [ 'hook' => $hook, 'args' => $args, 'group' => $group ];
	return count( $GLOBALS['we_test_as_queue'] );
}

class WC_Product {
	public int $id;
	public string $name;
	public array $meta;
	public function __construct( int $id, string $name, array $meta = [] ) { $this->id = $id; $this->name = $name; $this->meta = $meta; }
	public function get_id(): int { return $this->id; }
	public function get_name(): string { return $this->name; }
	public function is_type( string $t ): bool { return $t === 'simple'; }
	public function get_parent_id(): int { return 0; }
	public function get_meta( string $k ) { return $this->meta[ $k ] ?? ''; }
	public function get_permalink(): string { return 'https://example.com/product/' . $this->id; }
}

class WC_Order_Item_Product {
	public int $item_id;
	public int $product_id;
	public int $qty;
	public function __construct( int $item_id, int $product_id, int $qty = 1 ) { $this->item_id = $item_id; $this->product_id = $product_id; $this->qty = $qty; }
	public function get_id(): int { return $this->item_id; }
	public function get_product_id(): int { return $this->product_id; }
	public function get_variation_id(): int { return 0; }
	public function get_quantity(): int { return $this->qty; }
	public function get_name(): string { return 'Workshop'; }
	public function get_formatted_meta_data( $p = '_', $inc = true ): array { return []; }
	public function get_product() { return wc_get_product( $this->product_id ); }
}

class WC_Order {
	public int $id;
	public string $status;
	public string $email;
	public string $first_name;
	public string $last_name;
	public string $billing_country = '';
	public array $items;
	public array $notes = [];
	public ?DateTimeImmutable $created;
	public function __construct( int $id, string $status, string $email, string $first_name, string $last_name, array $items = [], ?DateTimeImmutable $created = null ) {
		$this->id = $id; $this->status = $status; $this->email = $email; $this->first_name = $first_name; $this->last_name = $last_name; $this->items = $items; $this->created = $created;
	}
	public function get_id(): int { return $this->id; }
	public function get_order_number(): string { return (string) $this->id; }
	public function get_status(): string { return $this->status; }
	public function has_status( $s ): bool { return in_array( $this->status, (array) $s, true ); }
	public function get_billing_email(): string { return $this->email; }
	public function get_billing_first_name(): string { return $this->first_name; }
	public function get_billing_country(): string { return $this->billing_country; }
	public function set_billing_country( string $country ): void { $this->billing_country = $country; }
	public function get_billing_last_name(): string { return $this->last_name; }
	public function get_formatted_billing_full_name(): string { return trim( $this->first_name . ' ' . $this->last_name ); }
	public function get_billing_phone(): string { return '6900000000'; }
	public function get_formatted_order_total(): string { return '45€'; }
	public function get_payment_method_title(): string { return 'Card'; }
	public function get_meta( string $k ) { return ''; }
	public function get_items( string $t = 'line_item' ): array { return $this->items; }
	public function get_date_created() { return $this->created; }
	public function add_order_note( string $n ): void { $this->notes[] = $n; }
}

$GLOBALS['we_test_products'] = [];
$GLOBALS['we_test_orders']   = [];
$GLOBALS['we_test_cart']     = [];
function wc_get_product( $id ) { return $GLOBALS['we_test_products'][ (int) $id ] ?? false; }
function wc_get_products( $args = [] ) { return array_values( $GLOBALS['we_test_products'] ); }
function wc_get_order( $id ) { return $GLOBALS['we_test_orders'][ (int) $id ] ?? false; }
class WE_Fake_Cart { public function get_cart(): array { return $GLOBALS['we_test_cart']; } }
class WE_Fake_Countries {
	public string $base = 'GR';
	public array $allowed = [ 'GR' => 'Greece', 'CY' => 'Cyprus' ];
	public function get_base_country(): string { return $this->base; }
	public function get_allowed_countries(): array { return $this->allowed; }
}
class WE_Fake_Customer {
	public string $billing_country = '';
	public function get_billing_country(): string { return $this->billing_country; }
	public function set_billing_country( string $country ): void { $this->billing_country = $country; }
}
$GLOBALS['we_test_countries'] = new WE_Fake_Countries();
$GLOBALS['we_test_customer']  = new WE_Fake_Customer();
function WC() {
	return (object) [
		'cart'      => new WE_Fake_Cart(),
		'countries' => $GLOBALS['we_test_countries'],
		'customer'  => $GLOBALS['we_test_customer'],
	];
}

require_once __DIR__ . '/../includes/class-wooevents-helpers.php';
require_once __DIR__ . '/../includes/class-wooevents-settings.php';
require_once __DIR__ . '/../includes/class-wooevents-qr.php';
require_once __DIR__ . '/../includes/class-wooevents-tickets.php';
require_once __DIR__ . '/../includes/class-wooevents-emails.php';
require_once __DIR__ . '/../includes/class-wooevents-cart.php';

function we_assert( bool $cond, string $msg ): void {
	if ( ! $cond ) {
		fwrite( STDERR, "FAIL: {$msg}\n" );
		exit( 1 );
	}
}

// 1. The three automated templates render with their sections.
$completed = WooEvents_Emails::render_preview_html( 'completed' );
we_assert( strpos( $completed['html'], '<!DOCTYPE html>' ) === 0, 'Completed email starts with the doctype (no stray output before it)' );
we_assert( strpos( $completed['html'], 'data:image/png;base64,' ) !== false, 'Completed email embeds the QR ticket' );
we_assert( strpos( $completed['html'], 'calendar.google.com/calendar/render' ) !== false, 'Completed email has the Google Calendar button' );
we_assert( strpos( $completed['subject'], "\n" ) === false && $completed['subject'] !== '', 'Completed subject is one non-empty line' );

$reminder = WooEvents_Emails::render_preview_html( 'reminder' );
we_assert( strpos( $reminder['html'], 'data:image/png;base64,' ) !== false, 'Reminder email includes the QR when enabled' );

$review = WooEvents_Emails::render_preview_html( 'review' );
we_assert( strpos( $review['html'], 'data:image/png;base64,' ) === false, 'Review email has no QR' );
we_assert( strpos( $review['html'], 'https://example.com/' ) !== false, 'Review email links to a review URL' );

$cancelled = WooEvents_Emails::render_preview_html( 'cancelled' );
we_assert( strpos( $cancelled['html'], '<!DOCTYPE html>' ) === 0, 'Cancelled email starts with the doctype' );
we_assert( strpos( $cancelled['html'], 'data:image/png;base64,' ) === false, 'Cancelled email has no QR' );
we_assert( strpos( $cancelled['html'], 'Κλείσε τη θέση σου' ) !== false, 'Cancelled email includes rebook CTA button' );
we_assert( strpos( $cancelled['subject'], 'Η θέση σου στο workshop σε περιμένει' ) !== false, 'Cancelled email uses expected default subject' );

// 2. Important update email: placeholders, escaping and header safety.
$update = WooEvents_Emails::render_update_preview_html( 0, 0, [
	'badge'                 => 'IMPORTANT UPDATE',
	'subject'               => "Change for {event_name}\r\nBcc: evil@example.com <b>x</b>",
	'heading'               => 'Hello <i>{customer_first_name}</i>',
	'message'               => "Hi {customer_first_name},\n<script>alert(1)</script>\nWe start at 19:00.",
	'include_event_details' => true,
	'include_calendar'      => false,
	'include_qr'            => false,
] );
we_assert( strpos( $update['subject'], "\n" ) === false && strpos( $update['subject'], "\r" ) === false, 'Update subject cannot carry a header line break' );
we_assert( strpos( $update['subject'], '<' ) === false, 'Update subject has no HTML' );
we_assert( strpos( $update['html'], '<script>' ) === false, 'Update message is escaped (no raw script tag)' );
we_assert( strpos( $update['html'], '&lt;script&gt;' ) !== false, 'Update message shows the escaped script text' );
we_assert( strpos( $update['html'], '<i>' ) === false, 'Update heading is escaped' );
we_assert( strpos( $update['html'], 'Hi Maria,' ) !== false, 'Update placeholders are replaced' );
we_assert( strpos( $update['html'], 'IMPORTANT UPDATE' ) !== false, 'Update badge is shown' );
we_assert( strpos( $update['html'], '#D97706' ) !== false, 'Update uses the amber alert bar' );
we_assert( strpos( $update['html'], 'Ημερομηνία &amp; Ώρα' ) !== false, 'Update shows the event card when asked' );
we_assert( strpos( $update['html'], 'data:image/png;base64,' ) === false, 'Update hides the QR when not asked' );
we_assert( strpos( $update['html'], 'calendar.google.com' ) === false, 'Update hides calendar buttons when not asked' );

$update_min = WooEvents_Emails::render_update_preview_html( 0, 0, [
	'subject'               => 'Quick note',
	'message'               => 'Bring a coat.',
	'include_event_details' => false,
	'include_calendar'      => true,
	'include_qr'            => true,
] );
we_assert( strpos( $update_min['html'], 'Ημερομηνία &amp; Ώρα' ) === false, 'Update hides the event card when not asked' );
we_assert( strpos( $update_min['html'], 'calendar.google.com/calendar/render' ) !== false, 'Calendar buttons work without the event card' );
we_assert( strpos( $update_min['html'], 'data:image/png;base64,' ) !== false, 'Update includes the QR when asked' );

// 3. Cart violation rules (WooEvents_Cart::get_cart_violation)
$GLOBALS['we_test_products'] = [
	10 => new WC_Product( 10, 'Terrarium A', [ WooEvents_Helpers::META_IS_EVENT => 'yes' ] ),
	11 => new WC_Product( 11, 'Terrarium B', [ WooEvents_Helpers::META_IS_EVENT => 'yes' ] ),
	99 => new WC_Product( 99, 'Ceramic Pot', [] ),
];
$GLOBALS['we_test_cart'] = [];
we_assert( WooEvents_Cart::get_cart_violation() === '', 'Empty cart has no violation' );
$GLOBALS['we_test_cart'] = [
	[ 'data' => $GLOBALS['we_test_products'][10], 'product_id' => 10, 'variation_id' => 0 ],
];
we_assert( WooEvents_Cart::get_cart_violation() === '', 'Event-only cart is valid' );
$GLOBALS['we_test_cart'][] = [ 'data' => $GLOBALS['we_test_products'][99], 'product_id' => 99, 'variation_id' => 0 ];
we_assert( WooEvents_Cart::get_cart_violation() === 'mixed_cart', 'Mixing workshop and regular product triggers mixed_cart' );
$GLOBALS['we_test_cart'] = [
	[ 'data' => $GLOBALS['we_test_products'][10], 'product_id' => 10, 'variation_id' => 0 ],
	[ 'data' => $GLOBALS['we_test_products'][11], 'product_id' => 11, 'variation_id' => 0 ],
];
WooEvents_Settings::update_subset( [ 'single_event_only' => 'no' ] );
we_assert( WooEvents_Cart::get_cart_violation() === '', 'Two events allowed when single_event_only is off' );
WooEvents_Settings::update_subset( [ 'single_event_only' => 'yes' ] );
we_assert( WooEvents_Cart::get_cart_violation() === 'different_event', 'Two events blocked when single_event_only is on' );

// 4. SQLite-backed wpdb stub to exercise email claims, stalled cron recovery, and broadcast locking/batching
define( 'ARRAY_A', 'ARRAY_A' );
class WE_SQLite_Wpdb {
	public string $prefix = 'wp_';
	public int $insert_id = 0;
	public PDO $pdo;
	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:' );
		$this->pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
		$this->pdo->exec( "CREATE TABLE wp_wooevents_tickets (
			id INTEGER PRIMARY KEY AUTOINCREMENT,
			order_id INTEGER NOT NULL,
			order_item_id INTEGER NOT NULL,
			product_id INTEGER NOT NULL,
			variation_id INTEGER NOT NULL DEFAULT 0,
			ticket_index INTEGER NOT NULL DEFAULT 1,
			ticket_code TEXT NOT NULL UNIQUE,
			customer_name TEXT NOT NULL DEFAULT '',
			customer_email TEXT NOT NULL DEFAULT '',
			customer_phone TEXT NOT NULL DEFAULT '',
			event_title TEXT NOT NULL DEFAULT '',
			variation_label TEXT NOT NULL DEFAULT '',
			order_status TEXT NOT NULL DEFAULT '',
			checked_in_at TEXT NULL,
			checked_in_by INTEGER NULL,
			created_at TEXT NOT NULL,
			UNIQUE(order_item_id, ticket_index)
		)" );
		$this->pdo->exec( "CREATE TABLE wp_wooevents_email_logs (
			id INTEGER PRIMARY KEY AUTOINCREMENT,
			order_id INTEGER NOT NULL,
			product_id INTEGER NOT NULL DEFAULT 0,
			variation_id INTEGER NOT NULL DEFAULT 0,
			email_type TEXT NOT NULL,
			recipient TEXT NOT NULL DEFAULT '',
			status TEXT NOT NULL DEFAULT 'sent',
			sent_at TEXT NOT NULL,
			UNIQUE(order_id, product_id, variation_id, email_type)
		)" );
		$this->pdo->exec( "CREATE TABLE wp_wooevents_broadcasts (
			id INTEGER PRIMARY KEY AUTOINCREMENT,
			product_id INTEGER NOT NULL,
			variation_id INTEGER NOT NULL DEFAULT 0,
			event_title TEXT NOT NULL DEFAULT '',
			variation_label TEXT NOT NULL DEFAULT '',
			subject TEXT NOT NULL DEFAULT '',
			message TEXT NOT NULL,
			recipients_total INTEGER NOT NULL DEFAULT 0,
			sent_count INTEGER NOT NULL DEFAULT 0,
			failed_count INTEGER NOT NULL DEFAULT 0,
			sent_by INTEGER NOT NULL DEFAULT 0,
			status TEXT NOT NULL DEFAULT 'done',
			locked_until TEXT NULL,
			payload TEXT NULL,
			sent_at TEXT NOT NULL
		)" );
	}
	private function translate( string $sql ): string {
		$sql = str_replace( 'INSERT IGNORE INTO', 'INSERT OR IGNORE INTO', $sql );
		$sql = preg_replace( "/DATE_SUB\(\s*'([^']+)'\s*,\s*INTERVAL\s+(\d+)\s+MINUTE\s*\)/i", "datetime('$1', '-$2 minutes')", $sql );
		$sql = preg_replace( "/DATE_ADD\(\s*'([^']+)'\s*,\s*INTERVAL\s+(\d+)\s+SECOND\s*\)/i", "datetime('$1', '+$2 seconds')", $sql );
		if ( stripos( $sql, 'ON DUPLICATE KEY UPDATE' ) !== false ) {
			$sql = preg_replace( '/ON DUPLICATE KEY UPDATE.*$/is', 'ON CONFLICT(order_id, product_id, variation_id, email_type) DO UPDATE SET recipient = excluded.recipient, status = excluded.status, sent_at = excluded.sent_at', $sql );
		}
		if ( preg_match( "/^SHOW TABLES LIKE '([^']+)'$/i", trim( $sql ), $m ) ) {
			return "SELECT name FROM sqlite_master WHERE type='table' AND name='" . $m[1] . "'";
		}
		return $sql;
	}
	public function prepare( string $query, ...$args ): string {
		if ( count( $args ) === 1 && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$i = 0;
		return (string) preg_replace_callback( '/%[dsf]/', function ( $m ) use ( $args, &$i ) {
			$val = $args[ $i++ ] ?? '';
			if ( $m[0] === '%d' ) {
				return (string) (int) $val;
			}
			return $this->pdo->quote( (string) $val );
		}, $query );
	}
	public function esc_like( string $text ): string { return $text; }
	public function query( string $sql ) {
		return $this->pdo->exec( $this->translate( $sql ) );
	}
	public function get_results( string $sql, $output = ARRAY_A ): array {
		$st = $this->pdo->query( $this->translate( $sql ) );
		return $st ? $st->fetchAll( PDO::FETCH_ASSOC ) : [];
	}
	public function get_row( string $sql, $output = ARRAY_A ) {
		$st = $this->pdo->query( $this->translate( $sql ) );
		$r  = $st ? $st->fetch( PDO::FETCH_ASSOC ) : false;
		return $r === false ? null : $r;
	}
	public function get_var( string $sql ) {
		$st = $this->pdo->query( $this->translate( $sql ) );
		$v  = $st ? $st->fetchColumn() : false;
		return $v === false ? null : $v;
	}
	public function get_col( string $sql ): array {
		$st = $this->pdo->query( $this->translate( $sql ) );
		return $st ? $st->fetchAll( PDO::FETCH_COLUMN, 0 ) : [];
	}
	public function insert( string $table, array $data, array $fmt = [] ) {
		$cols = implode( ',', array_keys( $data ) );
		$ph   = implode( ',', array_fill( 0, count( $data ), '?' ) );
		$st   = $this->pdo->prepare( "INSERT INTO {$table} ({$cols}) VALUES ({$ph})" );
		$ok   = $st->execute( array_values( $data ) );
		if ( $ok ) {
			$this->insert_id = (int) $this->pdo->lastInsertId();
			return 1;
		}
		return false;
	}
	public function update( string $table, array $data, array $where, array $fmt = [], array $wfmt = [] ) {
		$sets = [];
		$vals = [];
		foreach ( $data as $k => $v ) { $sets[] = "{$k} = ?"; $vals[] = $v; }
		$ws = [];
		foreach ( $where as $k => $v ) { $ws[] = "{$k} = ?"; $vals[] = $v; }
		$st = $this->pdo->prepare( "UPDATE {$table} SET " . implode( ',', $sets ) . ' WHERE ' . implode( ' AND ', $ws ) );
		$st->execute( $vals );
		return $st->rowCount();
	}
}
$GLOBALS['wpdb'] = new WE_SQLite_Wpdb();

// 4a. Email claim: fresh claim, concurrent reject, stalled >10m reclaim, failed NOT reclaimed
$GLOBALS['we_test_now'] = '2026-12-23 12:00:00';
we_assert( WooEvents_Tickets::claim_email_log( 100, 10, 0, 'reminder', 'a@example.com' ) === true, 'First claim succeeds' );
we_assert( WooEvents_Tickets::claim_email_log( 100, 10, 0, 'reminder', 'a@example.com' ) === false, 'Concurrent claim while sending fails' );
$GLOBALS['we_test_now'] = '2026-12-23 12:15:00';
we_assert( WooEvents_Tickets::claim_email_log( 100, 10, 0, 'reminder', 'a@example.com' ) === true, 'Stalled sending row (>10m) is reclaimed' );
WooEvents_Tickets::record_email_log( 100, 10, 0, 'reminder', 'a@example.com', 'failed' );
$GLOBALS['we_test_now'] = '2026-12-23 13:00:00';
we_assert( WooEvents_Tickets::claim_email_log( 100, 10, 0, 'reminder', 'a@example.com' ) === false, 'Failed row is NOT auto-reclaimed' );

// 4b. Scheduled cron skips active 'sending' without false sent count, and recovers stalled 'sending'
$tz        = new DateTimeZone( 'Europe/Athens' );
$start_dt  = ( new DateTimeImmutable( 'now', $tz ) )->modify( '+12 hours' );
$booked_dt = $start_dt->modify( '-3 days' );
$GLOBALS['we_test_products'][20] = new WC_Product( 20, 'Live Cron Event', [
	WooEvents_Helpers::META_IS_EVENT   => 'yes',
	WooEvents_Helpers::META_EVENT_DATE => $start_dt->format( 'Y-m-d' ),
	WooEvents_Helpers::META_EVENT_TIME => $start_dt->format( 'H:i' ),
] );
$order200 = new WC_Order( 200, 'completed', 'cron@example.com', 'Eleni', 'K', [ new WC_Order_Item_Product( 2001, 20, 1 ) ], $booked_dt );
$GLOBALS['we_test_orders'][200] = $order200;
WooEvents_Tickets::ensure_tickets_for_order( $order200 );
WooEvents_Settings::update_subset( [ 'reminder_enabled' => 'yes', 'reminder_hours_before' => 24, 'review_enabled' => 'no', 'contact_email' => 'studio@example.com' ] );

// Seed an active 'sending' row (just claimed 1 minute ago by another worker)
$GLOBALS['we_test_now'] = '2026-12-23 14:00:00';
we_assert( WooEvents_Tickets::claim_email_log( 200, 20, 0, 'reminder', 'cron@example.com' ) === true, 'Worker A claims reminder' );
$GLOBALS['we_test_mails'] = [];
$GLOBALS['we_test_now']   = '2026-12-23 14:01:00';
$cron_stats_busy = WooEvents_Emails::process_scheduled_emails();
we_assert( $cron_stats_busy['reminders_sent'] === 0 && count( $GLOBALS['we_test_mails'] ) === 0, 'Overlapping cron sends 0 and reports 0 sent (no false count)' );

// Advance clock past 10 minutes -> Worker B recovers stalled reminder
$GLOBALS['we_test_now'] = '2026-12-23 14:15:00';
$cron_stats_recovered = WooEvents_Emails::process_scheduled_emails();
we_assert( $cron_stats_recovered['reminders_sent'] === 1 && count( $GLOBALS['we_test_mails'] ) === 1, 'Cron recovers stalled sending row and sends exactly 1 reminder' );
$sent_mail = $GLOBALS['we_test_mails'][0];
$sent_body = $sent_mail['body'];
we_assert( strpos( $sent_body, '&amp;amp;' ) === false, 'Sent email must not contain double-escaped URLs' );
we_assert( count( $sent_mail['embedded'] ) === 1, 'Sent email attaches 1 inline CID QR image' );
$emb = $sent_mail['embedded'][0];
we_assert( $emb['exists'] === true && $emb['is_png'] === true && $emb['type'] === 'image/png', 'Inline QR attachment is a valid PNG file during wp_mail()' );
we_assert( ! file_exists( $emb['path'] ), 'Inline QR temp file is deleted immediately after wp_mail()' );
we_assert( empty( $GLOBALS['we_test_actions']['phpmailer_init'] ), 'phpmailer_init hook is removed after wp_mail()' );
we_assert( strpos( $sent_body, '<img src="cid:' . $emb['cid'] . '"' ) !== false, 'Sent email HTML references matching cid: QR image' );
$cron_stats_again = WooEvents_Emails::process_scheduled_emails();
we_assert( $cron_stats_again['reminders_sent'] === 0 && count( $GLOBALS['we_test_mails'] ) === 1, 'Subsequent cron skips sent reminder' );

// 4c. Broadcast batching (25 recipients -> 20 + 5), atomic lock, crash recovery, payload wipe
$GLOBALS['we_test_products'][30] = new WC_Product( 30, 'Big Event', [
	WooEvents_Helpers::META_IS_EVENT   => 'yes',
	WooEvents_Helpers::META_EVENT_DATE => '2026-12-28',
	WooEvents_Helpers::META_EVENT_TIME => '18:00',
] );
for ( $i = 1; $i <= 25; $i++ ) {
	$oid = 300 + $i;
	$ord = new WC_Order( $oid, 'completed', "guest{$i}@example.com", "Guest{$i}", 'Test', [ new WC_Order_Item_Product( 3000 + $i, 30, 1 ) ], $booked_dt );
	$GLOBALS['we_test_orders'][ $oid ] = $ord;
	WooEvents_Tickets::ensure_tickets_for_order( $ord );
}

$GLOBALS['we_test_mails']    = [];
$GLOBALS['we_test_as_queue'] = [];
$GLOBALS['we_test_now']      = '2026-12-23 15:00:00';

$recipients = WooEvents_Emails::get_event_recipients( 30, 0, false, false );
we_assert( count( $recipients ) === 25, 'Collected all 25 event recipients' );

$queued = WooEvents_Emails::queue_event_update( 30, 0, [
	'subject'               => 'Room update: {event_name}',
	'message'               => 'Hello {customer_first_name}, moved to Room 2.',
	'include_event_details' => true,
	'send_admin_copy'       => true,
], $recipients );
$bid = $queued['broadcast_id'];
we_assert( $bid > 0 && count( $GLOBALS['we_test_as_queue'] ) === 1, 'Broadcast queued and first async batch scheduled' );

// Batch 1 sends 20 and schedules batch 2
WooEvents_Emails::process_broadcast( $bid );
$row_after_1 = WooEvents_Tickets::get_broadcast( $bid );
we_assert( count( $GLOBALS['we_test_mails'] ) === 20 && (int) $row_after_1['sent_count'] === 20, 'Batch 1 sent 20 emails' );
we_assert( $row_after_1['status'] === 'sending' && $row_after_1['locked_until'] === null, 'Lock released between batches' );
we_assert( count( $GLOBALS['we_test_as_queue'] ) === 2, 'Batch 2 scheduled' );

// Simulate an active lock held by another worker (should prevent duplicate sends)
we_assert( WooEvents_Tickets::claim_broadcast( $bid, 180 ) === true, 'Simulate worker holding lock' );
WooEvents_Emails::process_broadcast( $bid );
we_assert( count( $GLOBALS['we_test_mails'] ) === 20, 'Locked broadcast rejects overlapping worker with 0 extra emails' );

// Simulate crash while holding lock -> advance clock past 180s -> watchdog resumes it
$GLOBALS['we_test_now'] = '2026-12-23 15:05:00';
$resumed = WooEvents_Emails::resume_stalled_broadcasts();
we_assert( $resumed === 1 && count( $GLOBALS['we_test_as_queue'] ) === 3, 'Watchdog finds expired broadcast lock and re-enqueues it' );

// Run final batch -> sends remaining 5 + 1 admin copy, marks done, wipes payload
WooEvents_Emails::process_broadcast( $bid );
$row_done = WooEvents_Tickets::get_broadcast( $bid );
we_assert( (int) $row_done['sent_count'] === 25 && (int) $row_done['failed_count'] === 0, 'Final batch sent remaining 5 recipients' );
we_assert( count( $GLOBALS['we_test_mails'] ) === 26, '25 participant emails + 1 admin copy sent (zero duplicates)' );
we_assert( $row_done['status'] === 'done' && $row_done['locked_until'] === null && $row_done['payload'] === null, 'Completed broadcast marked done, unlocked, and payload wiped' );

// 5. Duplicate address in settings/product renders only once in email HTML
$GLOBALS['we_test_products'][40] = new WC_Product( 40, '01 Pilates, Breathwork & Terrarium', [
	WooEvents_Helpers::META_IS_EVENT         => 'yes',
	WooEvents_Helpers::META_LOCATION_NAME    => 'Κλεάνθους 15, Θεσσαλονίκη 54351',
	WooEvents_Helpers::META_LOCATION_ADDRESS => 'Κλεάνθους 15, Θεσσαλονίκη 54351',
] );
$dup_preview = WooEvents_Emails::render_preview_html( 'completed', 40 );
we_assert( substr_count( $dup_preview['html'], 'Κλεάνθους 15, Θεσσαλονίκη 54351' ) === 1, 'Identical location name and address renders only once in email' );

// 6. Legacy 48h cancellation policy migrates automatically on first read (even on frontend without admin_init), while custom policy is preserved
$GLOBALS['we_test_options'][ WooEvents_Settings::OPTION_KEY ] = [
	'completed_cancellation_policy' => 'Σε περίπτωση που χρειαστεί να αλλάξεις ημερομηνία ή να ακυρώσεις, παρακαλούμε ενημέρωσέ μας τουλάχιστον 48 ώρες πριν το workshop.',
];
$ref_cache = new ReflectionProperty( 'WooEvents_Settings', 'cache' );
if ( PHP_VERSION_ID < 80100 ) {
	$ref_cache->setAccessible( true );
}
$ref_cache->setValue( null, null );
we_assert( strpos( (string) WooEvents_Settings::get( 'completed_cancellation_policy', '' ), '5 ημέρες πριν από την εκδήλωση' ) !== false, 'Untouched 48h policy migrates to 5-day default on first read' );
we_assert( strpos( (string) $GLOBALS['we_test_options'][ WooEvents_Settings::OPTION_KEY ]['completed_cancellation_policy'], '5 ημέρες πριν από την εκδήλωση' ) !== false, 'Migrated 5-day policy persisted to wp_options' );

WooEvents_Settings::update_subset( [
	'completed_cancellation_policy' => 'Custom store policy.',
] );
WooEvents_Settings::migrate_cancellation_policy_default();
we_assert( WooEvents_Settings::get( 'completed_cancellation_policy', '' ) === 'Custom store policy.', 'Custom cancellation policy is preserved during upgrade' );

// 7. Checkout & order-received copy overrides + cancellation box (only for event orders/carts)
require_once __DIR__ . '/../includes/class-wooevents-checkout.php';

$GLOBALS['we_test_is_checkout'] = true;
$GLOBALS['we_test_endpoint']    = '';
$GLOBALS['we_test_order_qvar']  = 0;
function is_admin() { return false; }
function wp_doing_ajax() { return false; }
function did_action( $tag ) { return $tag === 'wp' ? 1 : 0; }
function is_checkout() { return $GLOBALS['we_test_is_checkout']; }
function is_wc_endpoint_url( $ep = '' ) {
	if ( $ep === '' ) { return $GLOBALS['we_test_endpoint'] !== ''; }
	return $GLOBALS['we_test_endpoint'] === $ep;
}
function get_query_var( $k ) { return $k === 'order-received' ? $GLOBALS['we_test_order_qvar'] : ''; }
function absint( $v ) { return abs( (int) $v ); }

// Non-event cart keeps standard copy and no cancellation box
$GLOBALS['we_test_cart'] = [ [ 'data' => $GLOBALS['we_test_products'][99], 'product_id' => 99, 'variation_id' => 0 ] ];
we_assert( WooEvents_Checkout::filter_order_button_text( 'Αποστολή παραγγελίας' ) === 'Αποστολή παραγγελίας', 'Regular cart keeps Place Order text' );
we_assert( WooEvents_Checkout::filter_checkout_gettext( 'Διεύθυνση χρέωσης', 'Billing details', 'woocommerce' ) === 'Διεύθυνση χρέωσης', 'Regular cart keeps Billing heading' );
ob_start();
WooEvents_Checkout::render_cancellation_policy();
we_assert( ob_get_clean() === '', 'Regular cart renders no workshop cancellation policy' );

// Event cart gets workshop button, attendee heading, and cancellation box
$GLOBALS['we_test_cart'] = [ [ 'data' => $GLOBALS['we_test_products'][10], 'product_id' => 10, 'variation_id' => 0 ] ];
we_assert( WooEvents_Checkout::filter_order_button_text( 'Αποστολή παραγγελίας' ) === 'Κλείσε τη θέση σου', 'Event cart updates Place Order button' );
we_assert( WooEvents_Checkout::filter_checkout_gettext( 'Διεύθυνση χρέωσης', 'Billing details', 'woocommerce' ) === 'Στοιχεία Συμμετέχοντα', 'Event checkout updates Billing details heading' );
we_assert( WooEvents_Checkout::filter_checkout_gettext( 'Διεύθυνση χρέωσης', 'Billing address', 'barberry' ) === 'Στοιχεία Συμμετέχοντα', 'Event checkout updates Barberry Billing address heading' );
ob_start();
WooEvents_Checkout::render_cancellation_policy();
$cancel_html = (string) ob_get_clean();
we_assert( strpos( $cancel_html, 'Πολιτική ακύρωσης' ) !== false && strpos( $cancel_html, 'Custom store policy.' ) !== false, 'Event checkout renders cancellation policy box' );

// Order-received page: ticket order vs regular order
$regular_order = new WC_Order( 401, 'completed', 'reg@example.com', 'Reg', 'User', [ new WC_Order_Item_Product( 4011, 99, 1 ) ] );
$event_order   = new WC_Order( 402, 'completed', 'ev@example.com', 'Ev', 'User', [ new WC_Order_Item_Product( 4021, 10, 1 ) ] );
$GLOBALS['we_test_orders'][401] = $regular_order;
$GLOBALS['we_test_orders'][402] = $event_order;
$GLOBALS['we_test_cart']        = []; // Cart is empty on thank-you page
$GLOBALS['we_test_endpoint']    = 'order-received';

$GLOBALS['we_test_order_qvar'] = 401;
we_assert( WooEvents_Checkout::filter_thankyou_order_received_text( 'Σας ευχαριστούμε. Έχουμε λάβει την παραγγελία σας.', $regular_order ) === 'Σας ευχαριστούμε. Έχουμε λάβει την παραγγελία σας.', 'Regular order-received keeps default text' );
we_assert( WooEvents_Checkout::filter_checkout_gettext( 'Σας ευχαριστούμε. Έχουμε λάβει την παραγγελία σας.', 'Thank you. Your order has been received.', 'woocommerce' ) === 'Σας ευχαριστούμε. Έχουμε λάβει την παραγγελία σας.', 'Regular order-received keeps gettext thank-you text' );
we_assert( WooEvents_Checkout::filter_checkout_gettext( 'Διεύθυνση χρέωσης', 'Billing address', 'woocommerce' ) === 'Διεύθυνση χρέωσης', 'Regular order-received keeps Billing address heading' );

$GLOBALS['we_test_order_qvar'] = 402;
we_assert( WooEvents_Checkout::filter_thankyou_order_received_text( 'Σας ευχαριστούμε. Έχουμε λάβει την παραγγελία σας.', $event_order ) === 'Σας ευχαριστούμε. Η θέση σας είναι κρατημένη.', 'Event order-received updates thank-you text' );
we_assert( WooEvents_Checkout::filter_thankyou_order_received_text( 'Σας ευχαριστούμε. Έχουμε λάβει την παραγγελία σας.', null ) === 'Σας ευχαριστούμε. Η θέση σας είναι κρατημένη.', 'Event order-received updates thank-you text even when theme passes null $order' );
we_assert( WooEvents_Checkout::filter_checkout_gettext( 'Σας ευχαριστούμε. Έχουμε λάβει την παραγγελία σας.', 'Thank you. Your order has been received.', 'barberry' ) === 'Σας ευχαριστούμε. Η θέση σας είναι κρατημένη.', 'Event order-received updates direct gettext thank-you text in custom themes' );
we_assert( WooEvents_Checkout::filter_checkout_gettext( 'Διεύθυνση χρέωσης', 'Billing address', 'woocommerce' ) === 'Στοιχεία Συμμετέχοντα', 'Event order-received updates Billing address heading' );

// 8. Simplified checkout billing country fallback (prevents WC 11.3+ "cannot accept your order without a billing country")
$GLOBALS['we_test_endpoint'] = '';
$GLOBALS['we_test_is_checkout'] = true;

// Regular cart: posted data & customer country are untouched
$GLOBALS['we_test_cart'] = [ [ 'data' => $GLOBALS['we_test_products'][99], 'product_id' => 99, 'variation_id' => 0 ] ];
$GLOBALS['we_test_customer']->billing_country = '';
$regular_posted = WooEvents_Checkout::filter_checkout_posted_data( [ 'billing_first_name' => 'Reg' ] );
we_assert( ! isset( $regular_posted['billing_country'] ), 'Regular cart does not inject billing_country into posted data' );
we_assert( WooEvents_Checkout::filter_default_billing_country( '' ) === '', 'Regular cart does not override empty default billing country' );
ob_start();
WooEvents_Checkout::render_hidden_billing_country();
we_assert( ob_get_clean() === '', 'Regular cart does not render hidden billing_country input' );

// Event-only cart: missing or disallowed billing_country falls back to store base/allowed country
$GLOBALS['we_test_cart'] = [ [ 'data' => $GLOBALS['we_test_products'][10], 'product_id' => 10, 'variation_id' => 0 ] ];
$GLOBALS['we_test_customer']->billing_country = '';
$event_posted = WooEvents_Checkout::filter_checkout_posted_data( [ 'billing_first_name' => 'Ev' ] );
we_assert( ( $event_posted['billing_country'] ?? '' ) === 'GR', 'Simplified event checkout injects base billing_country into posted data when missing' );

$event_posted_empty = WooEvents_Checkout::filter_checkout_posted_data( [ 'billing_country' => '' ] );
we_assert( ( $event_posted_empty['billing_country'] ?? '' ) === 'GR', 'Simplified event checkout replaces empty posted billing_country with base country' );

$event_posted_disallowed = WooEvents_Checkout::filter_checkout_posted_data( [ 'billing_country' => 'US' ] );
we_assert( ( $event_posted_disallowed['billing_country'] ?? '' ) === 'GR', 'Simplified event checkout replaces disallowed posted billing_country with allowed base country' );

$GLOBALS['we_test_customer']->billing_country = 'CY';
$event_posted_customer = WooEvents_Checkout::filter_checkout_posted_data( [ 'billing_first_name' => 'Ev' ] );
we_assert( ( $event_posted_customer['billing_country'] ?? '' ) === 'CY', 'Simplified event checkout preserves customer valid allowed billing_country' );

$GLOBALS['we_test_customer']->billing_country = '';
we_assert( WooEvents_Checkout::filter_default_billing_country( '' ) === 'GR', 'Simplified event checkout sets default billing_country fallback' );
WooEvents_Checkout::ensure_checkout_customer_country();
we_assert( $GLOBALS['we_test_customer']->billing_country === 'GR', 'Simplified event checkout populates empty customer billing_country before totals' );

$store_api_customer = new WE_Fake_Customer();
WooEvents_Checkout::ensure_store_api_customer_country( $store_api_customer );
we_assert( $store_api_customer->billing_country === 'GR', 'Store API checkout populates empty customer billing_country' );

ob_start();
WooEvents_Checkout::render_hidden_billing_country();
$hidden_country_html = (string) ob_get_clean();
we_assert( strpos( $hidden_country_html, 'name="billing_country"' ) !== false && strpos( $hidden_country_html, 'value="GR"' ) !== false, 'Simplified event checkout renders hidden billing_country input with fallback country' );

$fake_checkout_with_country = new class {
	public function get_checkout_fields( string $section = '' ): array {
		return [ 'billing_country' => [ 'type' => 'country' ] ];
	}
};
ob_start();
WooEvents_Checkout::render_hidden_billing_country( $fake_checkout_with_country );
we_assert( ob_get_clean() === '', 'Hidden billing_country input skipped if billing_country field is already present' );

$event_order->billing_country = '';
WooEvents_Checkout::ensure_order_country_fallback( $event_order, [] );
we_assert( $event_order->billing_country === 'GR', 'Order creation fallback populates empty billing_country on event order' );

// 9. Proactive single-product cart conflict notice & cart fragments
$GLOBALS['we_test_cart'] = [];
we_assert( WooEvents_Cart::render_conflict_slot_html( 'event' ) === '<div class="wooevents-cart-conflict-slot--event"></div>', 'Empty cart renders no workshop conflict notice' );
we_assert( WooEvents_Cart::render_conflict_slot_html( 'regular' ) === '<div class="wooevents-cart-conflict-slot--regular"></div>', 'Empty cart renders no regular product conflict notice' );

// Regular product in cart -> workshop page shows warning + clear cart link; regular page stays clean
$GLOBALS['we_test_cart'] = [ [ 'data' => $GLOBALS['we_test_products'][99], 'product_id' => 99, 'variation_id' => 0 ] ];
$event_conflict = WooEvents_Cart::render_conflict_slot_html( 'event' );
we_assert( strpos( $event_conflict, 'wooevents-cart-conflict' ) !== false && strpos( $event_conflict, 'we_clear_cart=1' ) !== false, 'Workshop page shows conflict notice with Clear cart link when regular product is in cart' );
we_assert( WooEvents_Cart::render_conflict_slot_html( 'regular' ) === '<div class="wooevents-cart-conflict-slot--regular"></div>', 'Regular product page stays clean when regular product is in cart' );

// Workshop in cart -> regular product page shows warning; workshop page stays clean; fragments carry both slots
$GLOBALS['we_test_cart'] = [ [ 'data' => $GLOBALS['we_test_products'][10], 'product_id' => 10, 'variation_id' => 0 ] ];
$regular_conflict = WooEvents_Cart::render_conflict_slot_html( 'regular' );
we_assert( strpos( $regular_conflict, 'wooevents-cart-conflict' ) !== false && strpos( $regular_conflict, 'we_clear_cart=1' ) !== false, 'Regular product page shows conflict notice when workshop is in cart' );
we_assert( WooEvents_Cart::render_conflict_slot_html( 'event' ) === '<div class="wooevents-cart-conflict-slot--event"></div>', 'Workshop page stays clean when workshop is in cart' );

$frags = WooEvents_Cart::add_conflict_notice_fragments( [] );
we_assert( isset( $frags['.wooevents-cart-conflict-slot--event'], $frags['.wooevents-cart-conflict-slot--regular'] ), 'Cart fragments expose both conflict notice slots for cached pages' );

// 10. Cancelled workshop order email: sends once, links to workshop page, mints no QR tickets, ignores regular orders
$GLOBALS['we_test_mails'] = [];
$cancelled_event_order = new WC_Order( 501, 'cancelled', 'nikos@example.com', 'Νίκος', 'Κ', [ new WC_Order_Item_Product( 5011, 10, 1 ) ] );
$cancelled_regular_order = new WC_Order( 502, 'cancelled', 'other@example.com', 'Άλλος', 'Π', [ new WC_Order_Item_Product( 5021, 99, 1 ) ] );
$GLOBALS['we_test_orders'][501] = $cancelled_event_order;
$GLOBALS['we_test_orders'][502] = $cancelled_regular_order;

WooEvents_Settings::update_subset( [
	'cancelled_enabled' => 'yes',
	'contact_phone'     => '2310 950479',
	'contact_email'     => 'sales@airplants.gr',
] );

WooEvents_Emails::handle_order_cancelled( 502 );
we_assert( count( $GLOBALS['we_test_mails'] ) === 0, 'Cancelled regular product order does not send workshop recovery email' );

WooEvents_Emails::handle_order_cancelled( 501 );
we_assert( count( $GLOBALS['we_test_mails'] ) === 1, 'Cancelled workshop order sends recovery email' );
we_assert( $GLOBALS['we_test_mails'][0]['to'] === 'nikos@example.com', 'Cancelled email addressed to customer' );
we_assert( strpos( $GLOBALS['we_test_mails'][0]['body'], 'Νίκος' ) !== false, 'Cancelled email personalizes customer first name' );
we_assert( strpos( $GLOBALS['we_test_mails'][0]['body'], 'Terrarium A' ) !== false, 'Cancelled email includes workshop title' );
we_assert( strpos( $GLOBALS['we_test_mails'][0]['body'], 'https://example.com/product/10' ) !== false, 'Cancelled email CTA links back to the workshop product page' );
we_assert( strpos( $GLOBALS['we_test_mails'][0]['body'], '2310 950479' ) !== false && strpos( $GLOBALS['we_test_mails'][0]['body'], 'sales@airplants.gr' ) !== false, 'Cancelled email footer includes store phone and email' );
we_assert( empty( $GLOBALS['we_test_mails'][0]['embedded'] ), 'Cancelled email embeds no QR images' );
$ticket_count_501 = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_wooevents_tickets WHERE order_id = 501' );
we_assert( $ticket_count_501 === 0, 'Cancelled workshop order does not mint QR tickets in tickets table' );

// Second trigger is deduplicated via email_logs
WooEvents_Emails::handle_order_cancelled( 501 );
we_assert( count( $GLOBALS['we_test_mails'] ) === 1, 'Duplicate cancelled order status trigger does not resend email' );

// Order edit manual resend still works when forced
WooEvents_Emails::handle_order_action_send_cancelled( $cancelled_event_order );
we_assert( count( $GLOBALS['we_test_mails'] ) === 2 && count( $cancelled_event_order->notes ) === 2, 'Manual order action resends cancelled email and logs order note' );

// Standard WC cancelled emails suppressed for event-only orders, untouched for regular orders
we_assert( WooEvents_Emails::maybe_suppress_wc_customer_cancelled_email( true, $cancelled_event_order, null ) === false, 'WC customer_cancelled_order suppressed for workshop order' );
we_assert( WooEvents_Emails::maybe_suppress_wc_customer_cancelled_email( true, $cancelled_regular_order, null ) === true, 'WC customer_cancelled_order kept for regular product order' );
we_assert( WooEvents_Emails::filter_wc_cancelled_order_recipient( 'sales@airplants.gr, nikos@example.com', $cancelled_event_order, null ) === 'sales@airplants.gr', 'WC cancelled_order strips customer billing email while keeping store admin recipient' );
we_assert( WooEvents_Emails::filter_wc_cancelled_order_recipient( 'nikos@example.com', $cancelled_event_order, null ) === '', 'WC cancelled_order becomes empty when customer is the only recipient' );
we_assert( WooEvents_Emails::filter_wc_cancelled_order_recipient( 'sales@airplants.gr, other@example.com', $cancelled_regular_order, null ) === 'sales@airplants.gr, other@example.com', 'WC cancelled_order keeps recipients unchanged for regular product order' );
$hdrs = WooEvents_Emails::filter_wc_cancelled_order_headers( "Content-Type: text/html\r\nCc: nikos@example.com, sales@airplants.gr\r\nBcc: nikos@example.com", 'cancelled_order', $cancelled_event_order, null );
we_assert( strpos( $hdrs, 'nikos@example.com' ) === false && strpos( $hdrs, 'Cc: sales@airplants.gr' ) !== false, 'WC cancelled_order strips customer email from Cc/Bcc headers' );

// Respects cancelled_enabled = no
WooEvents_Settings::update_subset( [ 'cancelled_enabled' => 'no' ] );
we_assert( WooEvents_Emails::maybe_suppress_wc_customer_cancelled_email( true, $cancelled_event_order, null ) === true, 'WC customer_cancelled_order re-enabled when WooEvents cancelled email is off' );
we_assert( WooEvents_Emails::filter_wc_cancelled_order_recipient( 'nikos@example.com', $cancelled_event_order, null ) === 'nikos@example.com', 'WC cancelled_order recipient untouched when WooEvents cancelled email is off' );
$cancelled_event_order_2 = new WC_Order( 503, 'cancelled', 'eleni@example.com', 'Ελένη', 'Μ', [ new WC_Order_Item_Product( 5031, 10, 1 ) ] );
$GLOBALS['we_test_orders'][503] = $cancelled_event_order_2;
WooEvents_Emails::handle_order_cancelled( 503 );
we_assert( count( $GLOBALS['we_test_mails'] ) === 2, 'Disabled cancelled_enabled setting suppresses automatic cancelled email' );

echo "EMAIL CHECKS PASSED\n";
