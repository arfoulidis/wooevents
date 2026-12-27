<?php

defined( 'ABSPATH' ) || exit;

class WooEvents_Tickets {
	/** @var array<int,bool> */
	private static $rendered_order_pages = [];

	public static function init(): void {
		add_action( 'woocommerce_order_status_on-hold', [ __CLASS__, 'on_order_status_change' ], 10, 1 );
		add_action( 'woocommerce_order_status_processing', [ __CLASS__, 'on_order_status_change' ], 10, 1 );
		add_action( 'woocommerce_order_status_completed', [ __CLASS__, 'on_order_status_change' ], 10, 1 );
		add_action( 'woocommerce_order_status_changed', [ __CLASS__, 'on_order_status_changed' ], 10, 4 );
		add_action( 'woocommerce_update_order', [ __CLASS__, 'on_order_updated' ], 20, 2 );

		add_action( 'woocommerce_email_after_order_table', [ __CLASS__, 'render_email_tickets' ], 15, 4 );
		add_action( 'woocommerce_thankyou', [ __CLASS__, 'render_thankyou_tickets' ], 5, 1 );
		add_action( 'woocommerce_order_details_after_order_table', [ __CLASS__, 'render_order_page_tickets' ], 15, 1 );
	}

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'wooevents_tickets';
	}

	public static function email_logs_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'wooevents_email_logs';
	}

	public static function broadcasts_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'wooevents_broadcasts';
	}

	public static function install_table(): void {
		global $wpdb;
		$table            = self::table_name();
		$logs_table       = self::email_logs_table_name();
		$broadcasts_table = self::broadcasts_table_name();
		$charset          = $wpdb->get_charset_collate();

		$sql_tickets = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			order_id BIGINT UNSIGNED NOT NULL,
			order_item_id BIGINT UNSIGNED NOT NULL,
			product_id BIGINT UNSIGNED NOT NULL,
			variation_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			ticket_index INT UNSIGNED NOT NULL DEFAULT 1,
			ticket_code VARCHAR(20) NOT NULL,
			customer_name VARCHAR(200) NOT NULL DEFAULT '',
			customer_email VARCHAR(200) NOT NULL DEFAULT '',
			customer_phone VARCHAR(60) NOT NULL DEFAULT '',
			event_title VARCHAR(255) NOT NULL DEFAULT '',
			variation_label VARCHAR(255) NOT NULL DEFAULT '',
			order_status VARCHAR(32) NOT NULL DEFAULT '',
			checked_in_at DATETIME NULL DEFAULT NULL,
			checked_in_by BIGINT UNSIGNED NULL DEFAULT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY ticket_code (ticket_code),
			UNIQUE KEY order_item_seat (order_item_id, ticket_index),
			KEY product_var (product_id, variation_id),
			KEY order_id (order_id),
			KEY order_status (order_status)
		) {$charset};";

		$sql_logs = "CREATE TABLE {$logs_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			order_id BIGINT UNSIGNED NOT NULL,
			product_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			variation_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			email_type VARCHAR(32) NOT NULL,
			recipient VARCHAR(200) NOT NULL DEFAULT '',
			status VARCHAR(20) NOT NULL DEFAULT 'sent',
			sent_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY order_event_type (order_id, product_id, variation_id, email_type),
			KEY email_type_sent (email_type, sent_at)
		) {$charset};";

		$sql_broadcasts = "CREATE TABLE {$broadcasts_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			product_id BIGINT UNSIGNED NOT NULL,
			variation_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			event_title VARCHAR(255) NOT NULL DEFAULT '',
			variation_label VARCHAR(255) NOT NULL DEFAULT '',
			subject VARCHAR(255) NOT NULL DEFAULT '',
			message LONGTEXT NOT NULL,
			recipients_total INT UNSIGNED NOT NULL DEFAULT 0,
			sent_count INT UNSIGNED NOT NULL DEFAULT 0,
			failed_count INT UNSIGNED NOT NULL DEFAULT 0,
			sent_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'done',
			locked_until DATETIME NULL DEFAULT NULL,
			payload LONGTEXT NULL,
			sent_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY product_var (product_id, variation_id),
			KEY sent_at (sent_at)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_tickets );
		dbDelta( $sql_logs );
		dbDelta( $sql_broadcasts );
		update_option( 'wooevents_db_version', WOOEVENTS_VERSION );
	}

	public static function on_order_status_change( int $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order ) {
			self::ensure_tickets_for_order( $order );
		}
	}

	/**
	 * @return array{name:string,email:string,phone:string}
	 */
	private static function order_customer_fields( WC_Order $order ): array {
		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		if ( $name === '' ) {
			$name = (string) $order->get_formatted_billing_full_name();
		}
		return [
			'name'  => $name,
			'email' => (string) $order->get_billing_email(),
			'phone' => (string) $order->get_billing_phone(),
		];
	}

	/**
	 * Tickets keep a copy of the customer's name, email, phone and order status.
	 * Only runs for orders that actually contain an event item.
	 */
	public static function sync_customer_data( WC_Order $order ): void {
		global $wpdb;
		$f = self::order_customer_fields( $order );
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table_name() . ' SET customer_name = %s, customer_email = %s, customer_phone = %s, order_status = %s WHERE order_id = %d',
				$f['name'],
				$f['email'],
				$f['phone'],
				(string) $order->get_status(),
				$order->get_id()
			)
		);
	}

	public static function on_order_status_changed( $order_id, $old_status, $new_status, $order = null ): void {
		global $wpdb;
		$oid = (int) $order_id;
		if ( $oid <= 0 ) {
			return;
		}
		if ( $order instanceof WC_Order && ! WooEvents_Helpers::is_event_order( $order ) ) {
			return;
		}
		$wpdb->update(
			self::table_name(),
			[ 'order_status' => sanitize_key( (string) $new_status ) ],
			[ 'order_id' => $oid ],
			[ '%s' ],
			[ '%d' ]
		);
	}

	public static function on_order_updated( $order_id, $order = null ): void {
		if ( $order instanceof WC_Order && WooEvents_Helpers::is_event_order( $order ) ) {
			self::sync_customer_data( $order );
		}
	}

	/**
	 * One-time upgrade backfill so existing ticket rows get their live order_status for fast SQL filtering.
	 */
	public static function backfill_ticket_order_statuses(): void {
		global $wpdb;
		$table = self::table_name();
		do {
			$oids = $wpdb->get_col( "SELECT DISTINCT order_id FROM {$table} WHERE order_status = '' LIMIT 100" );
			if ( empty( $oids ) ) {
				break;
			}
			foreach ( $oids as $oid ) {
				$order  = wc_get_order( (int) $oid );
				$status = $order instanceof WC_Order ? (string) $order->get_status() : 'deleted';
				$wpdb->update(
					$table,
					[ 'order_status' => $status ],
					[ 'order_id' => (int) $oid ],
					[ '%s' ],
					[ '%d' ]
				);
			}
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		} while ( count( $oids ) === 100 );
	}

	public static function ensure_tickets_for_order( WC_Order $order ): array {
		global $wpdb;
		$event_items = [];
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( $item instanceof WC_Order_Item_Product && WooEvents_Helpers::is_event_product( (int) $item->get_product_id() ) ) {
				$event_items[] = $item;
			}
		}
		if ( empty( $event_items ) ) {
			return [];
		}

		$table          = self::table_name();
		$order_id       = $order->get_id();
		$order_status   = (string) $order->get_status();
		$customer       = self::order_customer_fields( $order );
		$customer_name  = $customer['name'];
		$customer_email = $customer['email'];
		$customer_phone = $customer['phone'];

		self::sync_customer_data( $order );

		foreach ( $event_items as $item ) {
			$product_id      = (int) $item->get_product_id();
			$variation_id    = (int) $item->get_variation_id();
			$order_item_id   = (int) $item->get_id();
			$qty             = max( 1, (int) $item->get_quantity() );
			$parent_product  = wc_get_product( $product_id );
			$event_title     = $parent_product ? $parent_product->get_name() : $item->get_name();
			$variation_label = self::extract_variation_label( $item );

			for ( $seat = 1; $seat <= $qty; $seat++ ) {
				$exists = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT id FROM {$table} WHERE order_item_id = %d AND ticket_index = %d LIMIT 1",
						$order_item_id,
						$seat
					)
				);
				if ( $exists ) {
					continue;
				}

				$now = current_time( 'mysql' );
				for ( $attempt = 0; $attempt < 5; $attempt++ ) {
					$code     = 'WE-' . strtoupper( bin2hex( random_bytes( 5 ) ) );
					$inserted = $wpdb->insert(
						$table,
						[
							'order_id'        => $order_id,
							'order_item_id'   => $order_item_id,
							'product_id'      => $product_id,
							'variation_id'    => $variation_id,
							'ticket_index'    => $seat,
							'ticket_code'     => $code,
							'customer_name'   => $customer_name,
							'customer_email'  => $customer_email,
							'customer_phone'  => $customer_phone,
							'event_title'     => $event_title,
							'variation_label' => $variation_label,
							'order_status'    => $order_status,
							'created_at'      => $now,
						],
						[ '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
					);
					if ( $inserted ) {
						break;
					}
				}
			}
		}

		return self::get_for_order( $order_id );
	}

	private static function extract_variation_label( WC_Order_Item_Product $item ): string {
		$parts = [];
		foreach ( $item->get_formatted_meta_data( '_', true ) as $meta ) {
			$key = trim( wp_strip_all_tags( (string) $meta->display_key ) );
			$val = trim( wp_strip_all_tags( (string) $meta->display_value ) );
			if ( $key !== '' && $val !== '' ) {
				$parts[] = $key . ': ' . $val;
			}
		}
		if ( ! empty( $parts ) ) {
			return implode( ' • ', $parts );
		}

		$product = $item->get_product();
		if ( $product instanceof WC_Product_Variation ) {
			return trim( wp_strip_all_tags( wc_get_formatted_variation( $product, true, false, false ) ) );
		}
		return '';
	}

	public static function sync_existing_orders(): int {
		global $wpdb;
		$event_products = WooEvents_Helpers::get_event_products();
		if ( empty( $event_products ) ) {
			return 0;
		}

		$product_ids = [];
		foreach ( $event_products as $p ) {
			if ( $p instanceof WC_Product ) {
				$product_ids[] = (int) $p->get_id();
			}
		}
		if ( empty( $product_ids ) ) {
			return 0;
		}

		$table  = self::table_name();
		$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );

		// Find only order IDs that actually contain an event product, skipping all regular store orders.
		$placeholders = implode( ',', array_fill( 0, count( $product_ids ), '%s' ) );
		$order_ids    = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT oi.order_id
				FROM {$wpdb->prefix}woocommerce_order_items oi
				INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
				WHERE oi.order_item_type = 'line_item'
				  AND oim.meta_key = '_product_id'
				  AND oim.meta_value IN ({$placeholders})
				ORDER BY oi.order_id ASC",
				array_map( 'strval', $product_ids )
			)
		);

		$chunks = array_chunk( array_map( 'intval', (array) $order_ids ), 50 );
		foreach ( $chunks as $chunk ) {
			foreach ( $chunk as $order_id ) {
				$order = wc_get_order( $order_id );
				if ( $order instanceof WC_Order && $order->has_status( [ 'processing', 'completed', 'on-hold' ] ) ) {
					self::ensure_tickets_for_order( $order );
				}
			}
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		}

		$after = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		return max( 0, $after - $before );
	}

	public static function get_by_id( int $ticket_id ): ?array {
		global $wpdb;
		$table = self::table_name();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $ticket_id ),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	public static function get_by_code( string $code ): ?array {
		global $wpdb;
		$table = self::table_name();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE ticket_code = %s LIMIT 1", $code ),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	public static function get_for_order( int $order_id ): array {
		global $wpdb;
		$table = self::table_name();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE order_id = %d ORDER BY order_item_id ASC, ticket_index ASC",
				$order_id
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * @return array{where:string,params:array<int,mixed>}
	 */
	private static function build_tickets_where( array $filters ): array {
		global $wpdb;
		$where  = [ '1=1' ];
		$params = [];

		if ( ! empty( $filters['product_id'] ) ) {
			$where[]  = 'product_id = %d';
			$params[] = (int) $filters['product_id'];
		}
		if ( ! empty( $filters['variation_id'] ) ) {
			$where[]  = 'variation_id = %d';
			$params[] = (int) $filters['variation_id'];
		}
		if ( ! empty( $filters['order_statuses'] ) && is_array( $filters['order_statuses'] ) ) {
			$statuses = array_values( array_filter( array_map( 'sanitize_key', $filters['order_statuses'] ) ) );
			if ( ! empty( $statuses ) ) {
				$ph      = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
				$where[] = "order_status IN ({$ph})";
				$params  = array_merge( $params, $statuses );
			}
		}
		if ( ! empty( $filters['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( (string) $filters['search'] ) . '%';
			$where[]  = '(ticket_code LIKE %s OR customer_name LIKE %s OR customer_email LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		return [
			'where'  => implode( ' AND ', $where ),
			'params' => $params,
		];
	}

	/**
	 * @return array{total:int,checked_in:int}
	 */
	public static function count_tickets( array $filters = [] ): array {
		global $wpdb;
		$table = self::table_name();
		$built = self::build_tickets_where( $filters );
		$sql   = "SELECT COUNT(*) AS total, SUM(CASE WHEN checked_in_at IS NOT NULL THEN 1 ELSE 0 END) AS checked_in FROM {$table} WHERE {$built['where']}";
		if ( ! empty( $built['params'] ) ) {
			$sql = $wpdb->prepare( $sql, $built['params'] );
		}
		$row = $wpdb->get_row( $sql, ARRAY_A );
		return [
			'total'      => (int) ( $row['total'] ?? 0 ),
			'checked_in' => (int) ( $row['checked_in'] ?? 0 ),
		];
	}

	public static function get_tickets( array $filters = [] ): array {
		global $wpdb;
		$table  = self::table_name();
		$built  = self::build_tickets_where( $filters );
		$params = $built['params'];

		$sql = "SELECT * FROM {$table} WHERE {$built['where']} ORDER BY created_at DESC, id DESC";
		if ( ! empty( $filters['limit'] ) && (int) $filters['limit'] > 0 ) {
			$sql     .= ' LIMIT %d OFFSET %d';
			$params[] = (int) $filters['limit'];
			$params[] = max( 0, (int) ( $filters['offset'] ?? 0 ) );
		}
		if ( ! empty( $params ) ) {
			$sql = $wpdb->prepare( $sql, $params );
		}

		$rows = $wpdb->get_results( $sql, ARRAY_A );
		return is_array( $rows ) ? $rows : [];
	}

	public static function get_distinct_order_events( int $limit = 200 ): array {
		global $wpdb;
		$table = self::table_name();
		$limit = max( 1, min( 1000, $limit ) );
		$sql   = $wpdb->prepare(
			"SELECT order_id, product_id, variation_id,
				COUNT(*) AS seats,
				MAX(event_title) AS event_title,
				MAX(variation_label) AS variation_label,
				MAX(customer_name) AS customer_name,
				MAX(customer_email) AS customer_email,
				MAX(created_at) AS created_at
			FROM {$table}
			GROUP BY order_id, product_id, variation_id
			ORDER BY order_id DESC
			LIMIT %d",
			$limit
		);
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		return is_array( $rows ) ? $rows : [];
	}

	public static function has_email_been_sent( int $order_id, int $product_id, int $variation_id, string $email_type ): bool {
		$log = self::get_email_log( $order_id, $product_id, $variation_id, $email_type );
		return $log !== null && ( $log['status'] ?? '' ) === 'sent';
	}

	public static function get_email_log( int $order_id, int $product_id, int $variation_id, string $email_type ): ?array {
		global $wpdb;
		$table = self::email_logs_table_name();
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE order_id = %d AND product_id = %d AND variation_id = %d AND email_type = %s LIMIT 1",
				$order_id,
				$product_id,
				$variation_id,
				$email_type
			),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Fetches all email logs for the given order IDs in one query, indexed by "order:product:variation:type".
	 *
	 * @param int[] $order_ids
	 * @return array<string,array<string,mixed>>
	 */
	public static function get_email_logs_for_orders( array $order_ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $order_ids ) ) ) );
		if ( empty( $ids ) ) {
			return [];
		}

		$table = self::email_logs_table_name();
		$ph    = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE order_id IN ({$ph})", $ids ),
			ARRAY_A
		);
		$map   = [];
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$key         = (int) $row['order_id'] . ':' . (int) $row['product_id'] . ':' . (int) $row['variation_id'] . ':' . (string) $row['email_type'];
				$map[ $key ] = $row;
			}
		}
		return $map;
	}

	/**
	 * Reserves the right to send one email, before it is sent. Returns false when another process
	 * already sent, failed, or is actively sending it. A stalled 'sending' attempt (10+ minutes) can be reclaimed.
	 */
	public static function claim_email_log( int $order_id, int $product_id, int $variation_id, string $email_type, string $recipient ): bool {
		global $wpdb;
		$table = self::email_logs_table_name();
		$now   = current_time( 'mysql' );

		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$table} (order_id, product_id, variation_id, email_type, recipient, status, sent_at)
				VALUES (%d, %d, %d, %s, %s, 'sending', %s)",
				$order_id,
				$product_id,
				$variation_id,
				$email_type,
				$recipient,
				$now
			)
		);
		if ( (int) $inserted === 1 ) {
			return true;
		}

		$taken = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = 'sending', recipient = %s, sent_at = %s
				WHERE order_id = %d AND product_id = %d AND variation_id = %d AND email_type = %s
				AND status = 'sending' AND sent_at < DATE_SUB( %s, INTERVAL 10 MINUTE )",
				$recipient,
				$now,
				$order_id,
				$product_id,
				$variation_id,
				$email_type,
				$now
			)
		);
		return (int) $taken === 1;
	}

	public static function record_email_log( int $order_id, int $product_id, int $variation_id, string $email_type, string $recipient, string $status = 'sent' ): void {
		global $wpdb;
		$table = self::email_logs_table_name();
		$now   = current_time( 'mysql' );

		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (order_id, product_id, variation_id, email_type, recipient, status, sent_at)
				VALUES (%d, %d, %d, %s, %s, %s, %s)
				ON DUPLICATE KEY UPDATE recipient = VALUES(recipient), status = VALUES(status), sent_at = VALUES(sent_at)",
				$order_id,
				$product_id,
				$variation_id,
				$email_type,
				$recipient,
				$status,
				$now
			)
		);
	}

	public static function record_broadcast( array $data ): int {
		global $wpdb;

		$inserted = $wpdb->insert(
			self::broadcasts_table_name(),
			[
				'product_id'       => (int) ( $data['product_id'] ?? 0 ),
				'variation_id'     => (int) ( $data['variation_id'] ?? 0 ),
				'event_title'      => mb_substr( (string) ( $data['event_title'] ?? '' ), 0, 255 ),
				'variation_label'  => mb_substr( (string) ( $data['variation_label'] ?? '' ), 0, 255 ),
				'subject'          => mb_substr( (string) ( $data['subject'] ?? '' ), 0, 255 ),
				'message'          => (string) ( $data['message'] ?? '' ),
				'recipients_total' => (int) ( $data['recipients_total'] ?? 0 ),
				'sent_count'       => 0,
				'failed_count'     => 0,
				'sent_by'          => (int) ( $data['sent_by'] ?? 0 ),
				'status'           => (string) ( $data['status'] ?? 'queued' ),
				'payload'          => isset( $data['payload'] ) ? (string) $data['payload'] : null,
				'sent_at'          => current_time( 'mysql' ),
			],
			[ '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s' ]
		);

		return $inserted ? (int) $wpdb->insert_id : 0;
	}

	public static function get_broadcast( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . self::broadcasts_table_name() . ' WHERE id = %d', $id ),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Atomically leases a broadcast for one batch run so overlapping queue runners never send duplicates.
	 */
	public static function claim_broadcast( int $id, int $lock_seconds = 180 ): bool {
		global $wpdb;
		$table = self::broadcasts_table_name();
		$now   = current_time( 'mysql' );
		$lock  = max( 30, $lock_seconds );

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table}
				SET status = 'sending', locked_until = DATE_ADD(%s, INTERVAL %d SECOND)
				WHERE id = %d
				  AND status IN ('queued', 'sending')
				  AND (locked_until IS NULL OR locked_until < %s)",
				$now,
				$lock,
				$id,
				$now
			)
		);
		return (int) $updated === 1;
	}

	public static function release_broadcast_lock( int $id ): void {
		global $wpdb;
		$wpdb->update( self::broadcasts_table_name(), [ 'locked_until' => null ], [ 'id' => $id ], [ '%s' ], [ '%d' ] );
	}

	/**
	 * Marks a broadcast done and wipes the stored recipient email list from payload.
	 */
	public static function complete_broadcast( int $id ): void {
		global $wpdb;
		$wpdb->update(
			self::broadcasts_table_name(),
			[
				'status'       => 'done',
				'locked_until' => null,
				'payload'      => null,
			],
			[ 'id' => $id ],
			[ '%s', '%s', '%s' ],
			[ '%d' ]
		);
	}

	/**
	 * Finds queued/sending broadcasts whose batch lease expired (or never started after 5 minutes).
	 *
	 * @return int[]
	 */
	public static function get_stalled_broadcast_ids( int $limit = 10 ): array {
		global $wpdb;
		$table = self::broadcasts_table_name();
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $exists !== $table ) {
			return [];
		}

		$now  = current_time( 'mysql' );
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table}
				WHERE status IN ('queued', 'sending')
				  AND (
				    (locked_until IS NOT NULL AND locked_until < %s)
				    OR (locked_until IS NULL AND sent_at < DATE_SUB(%s, INTERVAL 5 MINUTE))
				  )
				ORDER BY id ASC
				LIMIT %d",
				$now,
				$now,
				max( 1, min( 50, $limit ) )
			)
		);
		return array_map( 'intval', (array) $rows );
	}

	/**
	 * Counts one finished email. Saved after every email so a crashed run resumes at the right place.
	 */
	public static function bump_broadcast_count( int $id, bool $ok ): void {
		global $wpdb;
		$column = $ok ? 'sent_count' : 'failed_count';
		$wpdb->query(
			$wpdb->prepare( 'UPDATE ' . self::broadcasts_table_name() . " SET {$column} = {$column} + 1 WHERE id = %d", $id )
		);
	}

	public static function get_broadcasts( int $limit = 30 ): array {
		global $wpdb;
		$table = self::broadcasts_table_name();
		$limit = max( 1, min( 200, $limit ) );

		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $exists !== $table ) {
			return [];
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} ORDER BY sent_at DESC, id DESC LIMIT %d",
				$limit
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : [];
	}

	public static function check_in( int $ticket_id, int $user_id ): bool {
		global $wpdb;
		$table   = self::table_name();
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET checked_in_at = %s, checked_in_by = %d WHERE id = %d AND checked_in_at IS NULL",
				current_time( 'mysql' ),
				$user_id,
				$ticket_id
			)
		);
		return (int) $updated > 0;
	}

	public static function undo_check_in( int $ticket_id ): bool {
		global $wpdb;
		$table   = self::table_name();
		$updated = $wpdb->update(
			$table,
			[
				'checked_in_at' => null,
				'checked_in_by' => null,
			],
			[ 'id' => $ticket_id ],
			[ '%s', '%d' ],
			[ '%d' ]
		);
		return $updated !== false;
	}

	public static function get_order_event_tickets( int $order_id, int $product_id, int $variation_id ): array {
		global $wpdb;
		$table = self::table_name();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE order_id = %d AND product_id = %d AND variation_id = %d ORDER BY ticket_index ASC, id ASC",
				$order_id,
				$product_id,
				$variation_id
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : [];
	}

	public static function check_in_order_event( int $order_id, int $product_id, int $variation_id, int $user_id ): array {
		global $wpdb;
		$table = self::table_name();
		$ids   = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE order_id = %d AND product_id = %d AND variation_id = %d AND checked_in_at IS NULL",
				$order_id,
				$product_id,
				$variation_id
			)
		);
		if ( empty( $ids ) ) {
			return [ 'count' => 0, 'ticket_ids' => [], 'checked_in_at' => '' ];
		}

		$now     = current_time( 'mysql' );
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET checked_in_at = %s, checked_in_by = %d WHERE order_id = %d AND product_id = %d AND variation_id = %d AND checked_in_at IS NULL",
				$now,
				$user_id,
				$order_id,
				$product_id,
				$variation_id
			)
		);

		return [
			'count'         => (int) $updated,
			'ticket_ids'    => array_map( 'intval', $ids ),
			'checked_in_at' => $now,
		];
	}

	public static function render_email_tickets( $order, $sent_to_admin, $plain_text, $email ): void {
		if ( ! $order instanceof WC_Order || ! $order->has_status( [ 'processing', 'completed' ] ) ) {
			return;
		}

		// When custom event completed email is enabled, avoid duplicating QR cards inside standard customer completed email.
		$email_id = is_object( $email ) && isset( $email->id ) ? (string) $email->id : '';
		if ( ! $sent_to_admin && $email_id === 'customer_completed_order' && class_exists( 'WooEvents_Settings' ) && WooEvents_Settings::get_bool( 'custom_completed_email' ) && WooEvents_Helpers::is_event_only_order( $order ) ) {
			return;
		}

		$tickets = self::ensure_tickets_for_order( $order );
		if ( empty( $tickets ) ) {
			return;
		}

		if ( $plain_text ) {
			echo "\n" . esc_html( WooEvents_Helpers::t( 'ΕΙΣΙΤΗΡΙΑ ΕΚΔΗΛΩΣΗΣ', 'EVENT TICKETS' ) ) . "\n";
			foreach ( $tickets as $t ) {
				$sig = WooEvents_Helpers::sign_ticket(
					$t['ticket_code'],
					(int) $t['order_id'],
					(int) $t['product_id'],
					(int) $t['variation_id']
				);
				echo '- ' . esc_html( $t['event_title'] );
				if ( $t['variation_label'] !== '' ) {
					echo ' (' . esc_html( $t['variation_label'] ) . ')';
				}
				echo ' | ' . esc_html( $t['ticket_code'] ) . ' | ' . esc_url_raw( WooEvents_Helpers::get_verify_url( $t['ticket_code'], $sig ) ) . "\n";
			}
			return;
		}

		self::output_ticket_cards( $tickets, true );
	}

	public static function render_thankyou_tickets( int $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order ) {
			self::render_order_page_tickets( $order );
		}
	}

	public static function render_order_page_tickets( $order ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$oid = $order->get_id();
		if ( ! empty( self::$rendered_order_pages[ $oid ] ) ) {
			return;
		}
		self::$rendered_order_pages[ $oid ] = true;
		if ( $order->has_status( [ 'on-hold', 'pending' ] ) ) {
			if ( WooEvents_Helpers::is_event_order( $order ) ) {
				echo '<p class="woocommerce-info">' . esc_html( WooEvents_Helpers::t(
					'Το εισιτήριο QR θα σταλεί στο email σου μόλις επιβεβαιωθεί η πληρωμή.',
					'Your QR event ticket will be sent via email as soon as payment is confirmed.'
				) ) . '</p>';
			}
			return;
		}

		if ( ! $order->has_status( [ 'processing', 'completed' ] ) ) {
			return;
		}

		$tickets = self::ensure_tickets_for_order( $order );
		if ( empty( $tickets ) ) {
			return;
		}

		self::output_order_event_summary( $tickets );
		self::output_ticket_cards( $tickets, false );
	}

	private static function output_order_event_summary( array $tickets ): void {
		$seen = [];
		foreach ( $tickets as $t ) {
			$key = (int) $t['product_id'] . ':' . (int) $t['variation_id'];
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = $t;
		}

		$accent = class_exists( 'WooEvents_Settings' ) ? (string) WooEvents_Settings::get( 'brand_accent_color', '#2D4A3E' ) : '#2D4A3E';

		foreach ( $seen as $t ) {
			$details = WooEvents_Helpers::get_event_details(
				(int) $t['product_id'],
				(int) $t['variation_id'],
				(string) $t['variation_label']
			);
			$sig = WooEvents_Helpers::sign_ticket(
				$t['ticket_code'],
				(int) $t['order_id'],
				(int) $t['product_id'],
				(int) $t['variation_id']
			);
			$gcal_url = WooEvents_Helpers::build_google_calendar_url( $details );
			$ics_url  = $details['start_dt'] instanceof DateTimeImmutable
				? WooEvents_Helpers::get_ics_download_url( $t['ticket_code'], $sig )
				: '';

			echo '<div class="wooevents-order-summary-card">';
			echo '<h2 style="color:' . esc_attr( $accent ) . ';">' . esc_html( $details['title'] !== '' ? $details['title'] : $t['event_title'] ) . '</h2>';

			echo '<div class="wooevents-order-meta-grid">';
			if ( $details['datetime_display'] !== '' ) {
				echo '<div class="wooevents-order-meta-item">';
				echo '<div class="wooevents-order-meta-label">' . esc_html( WooEvents_Helpers::t( 'Ημερομηνία & Ώρα', 'Date & Time' ) ) . '</div>';
				echo '<div class="wooevents-order-meta-value">' . esc_html( $details['datetime_display'] ) . '</div>';
				echo '</div>';
			}
			if ( $details['duration_label'] !== '' ) {
				echo '<div class="wooevents-order-meta-item">';
				echo '<div class="wooevents-order-meta-label">' . esc_html( WooEvents_Helpers::t( 'Διάρκεια', 'Duration' ) ) . '</div>';
				echo '<div class="wooevents-order-meta-value">' . esc_html( $details['duration_label'] ) . '</div>';
				echo '</div>';
			}
			$loc = WooEvents_Helpers::format_location_parts( (string) $details['location_name'], (string) $details['location_address'] );
			if ( $loc['name'] !== '' || $loc['address'] !== '' ) {
				echo '<div class="wooevents-order-meta-item">';
				echo '<div class="wooevents-order-meta-label">' . esc_html( WooEvents_Helpers::t( 'Τοποθεσία', 'Location' ) ) . '</div>';
				echo '<div class="wooevents-order-meta-value">';
				if ( $loc['name'] !== '' ) {
					echo esc_html( $loc['name'] );
				}
				if ( $loc['address'] !== '' ) {
					echo ( $loc['name'] !== '' ? '<br /><span style="font-weight:400;font-size:13px;color:#52525b;">' : '' )
						. esc_html( $loc['address'] )
						. ( $loc['name'] !== '' ? '</span>' : '' );
				}
				echo '</div></div>';
			}
			if ( $details['instructor'] !== '' ) {
				echo '<div class="wooevents-order-meta-item">';
				echo '<div class="wooevents-order-meta-label">' . esc_html( WooEvents_Helpers::t( 'Εισηγητής', 'Instructor' ) ) . '</div>';
				echo '<div class="wooevents-order-meta-value">' . esc_html( $details['instructor'] ) . '</div>';
				echo '</div>';
			}
			echo '</div>';

			if ( $gcal_url !== '' || $ics_url !== '' || $details['maps_url'] !== '' ) {
				echo '<div class="wooevents-order-actions">';
				if ( $gcal_url !== '' ) {
					echo '<a class="wooevents-order-btn" style="background:' . esc_attr( $accent ) . ';border-color:' . esc_attr( $accent ) . ';" href="' . esc_url( $gcal_url ) . '" target="_blank" rel="noopener">'
						. esc_html( WooEvents_Helpers::t( 'Προσθήκη στο Google Calendar', 'Add to Google Calendar' ) )
						. '</a>';
				}
				if ( $ics_url !== '' ) {
					echo '<a class="wooevents-order-btn wooevents-order-btn--secondary" href="' . esc_url( $ics_url ) . '">'
						. esc_html( WooEvents_Helpers::t( 'Λήψη Ημερολογίου (.ics)', 'Download Calendar (.ics)' ) )
						. '</a>';
				}
				if ( $details['maps_url'] !== '' ) {
					echo '<a class="wooevents-order-btn wooevents-order-btn--secondary" href="' . esc_url( $details['maps_url'] ) . '" target="_blank" rel="noopener">'
						. esc_html( WooEvents_Helpers::t( 'Οδηγίες Google Maps', 'Google Maps Directions' ) )
						. '</a>';
				}
				echo '</div>';
			}

			if ( $details['extra_info'] !== '' ) {
				echo '<div class="wooevents-order-extra-box" style="border-inline-start-color:' . esc_attr( $accent ) . ';">';
				echo '<strong>' . esc_html( WooEvents_Helpers::t( 'Χρήσιμες πληροφορίες:', 'Good to know:' ) ) . '</strong><br />';
				echo nl2br( esc_html( $details['extra_info'] ) );
				echo '</div>';
			}

			$cancel_policy = class_exists( 'WooEvents_Settings' ) ? trim( (string) WooEvents_Settings::get( 'completed_cancellation_policy', '' ) ) : '';
			if ( $cancel_policy !== '' ) {
				echo '<div class="wooevents-order-extra-box wooevents-order-cancel-box" style="border-inline-start-color:' . esc_attr( $accent ) . ';">';
				echo '<strong>' . esc_html( WooEvents_Helpers::t( 'Πολιτική ακύρωσης', 'Cancellation policy' ) ) . '</strong><br />';
				echo nl2br( esc_html( $cancel_policy ) );
				echo '</div>';
			}

			echo '</div>';
		}
	}

	private static function output_ticket_cards( array $tickets, bool $is_email ): void {
		$heading = WooEvents_Helpers::t( 'Τα Εισιτήριά σου (QR Check-in)', 'Your Event Tickets (QR Check-in)' );
		$note    = WooEvents_Helpers::t(
			'Δείξε αυτό το QR code στην είσοδο της εκδήλωσης.',
			'Show this QR code at the event entrance.'
		);
		$total   = count( $tickets );

		echo '<div style="margin:24px 0;">';
		echo '<h2 style="margin:0 0 8px;font-size:18px;color:#111111;">' . esc_html( $heading ) . '</h2>';
		echo '<p style="margin:0 0 16px;font-size:14px;color:#555555;">' . esc_html( $note ) . '</p>';

		foreach ( $tickets as $idx => $t ) {
			$sig    = WooEvents_Helpers::sign_ticket(
				$t['ticket_code'],
				(int) $t['order_id'],
				(int) $t['product_id'],
				(int) $t['variation_id']
			);
			$qr_url = WooEvents_Helpers::get_qr_image_url( $t['ticket_code'], $sig );
			$seat   = $total > 1 ? sprintf( ' (%d / %d)', $idx + 1, $total ) : '';

			echo '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border:1px solid #e5e5e5;border-collapse:collapse;margin-bottom:14px;background:#ffffff;">';
			echo '<tr>';
			echo '<td style="padding:16px;vertical-align:top;">';
			echo '<div style="font-size:16px;font-weight:700;color:#111111;margin-bottom:6px;">' . esc_html( $t['event_title'] . $seat ) . '</div>';
			if ( $t['variation_label'] !== '' ) {
				echo '<div style="font-size:14px;color:#333333;margin-bottom:8px;">' . esc_html( $t['variation_label'] ) . '</div>';
			}
			if ( $t['customer_name'] !== '' ) {
				echo '<div style="font-size:13px;color:#555555;margin-bottom:6px;">' . esc_html( $t['customer_name'] ) . '</div>';
			}
			echo '<div style="display:inline-block;padding:4px 10px;background:#111111;color:#ffffff;font-family:monospace;font-size:13px;letter-spacing:0.5px;">' . esc_html( $t['ticket_code'] ) . '</div>';
			echo '</td>';
			echo '<td style="padding:14px;width:168px;text-align:center;vertical-align:middle;">';
			echo '<img src="' . esc_url( $qr_url ) . '" width="' . ( $is_email ? '150' : '160' ) . '" height="' . ( $is_email ? '150' : '160' ) . '" alt="' . esc_attr( $t['ticket_code'] ) . '" style="display:block;margin:0 auto;border:1px solid #e5e5e5;padding:4px;background:#ffffff;" />';
			echo '</td>';
			echo '</tr>';
			echo '</table>';
		}

		echo '</div>';
	}
}
