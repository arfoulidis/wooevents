<?php

defined( 'ABSPATH' ) || exit;

/**
 * WooEvents admin shell: menu, assets, tab router, attendees and settings tabs.
 * Email templates / automation live in WooEvents_Admin_Emails, event update broadcasts in WooEvents_Admin_Updates.
 */
class WooEvents_Admin {
	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'register_menu' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_admin_assets' ] );

		add_action( 'admin_post_wooevents_sync_orders', [ __CLASS__, 'handle_sync_orders' ] );
		add_action( 'admin_post_wooevents_checkin', [ __CLASS__, 'handle_checkin' ] );
		add_action( 'admin_post_wooevents_undo_checkin', [ __CLASS__, 'handle_undo_checkin' ] );
		add_action( 'admin_post_wooevents_lookup_code', [ __CLASS__, 'handle_lookup_code' ] );
		add_action( 'admin_post_wooevents_save_settings', [ __CLASS__, 'handle_save_settings' ] );

		WooEvents_Admin_Emails::init();
		WooEvents_Admin_Updates::init();
	}

	public static function register_menu(): void {
		add_submenu_page(
			'woocommerce',
			WooEvents_Helpers::t( 'Εισιτήρια Εκδηλώσεων', 'Event Tickets' ),
			WooEvents_Helpers::t( 'Event Tickets', 'Event Tickets' ),
			'manage_woocommerce',
			'wooevents',
			[ __CLASS__, 'render_page' ]
		);
	}

	public static function enqueue_admin_assets( string $hook ): void {
		if ( strpos( $hook, 'wooevents' ) === false ) {
			return;
		}
		wp_enqueue_style(
			'wooevents-admin',
			WOOEVENTS_URL . 'assets/wooevents-admin.css',
			[],
			WOOEVENTS_VERSION
		);
		wp_enqueue_script(
			'wooevents-admin',
			WOOEVENTS_URL . 'assets/wooevents-admin.js',
			[],
			WOOEVENTS_VERSION,
			true
		);
	}

	public static function handle_sync_orders(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Forbidden', 403 );
		}
		check_admin_referer( 'wooevents_sync_orders' );
		$created = WooEvents_Tickets::sync_existing_orders();
		wp_safe_redirect( add_query_arg( [ 'page' => 'wooevents', 'tab' => 'attendees', 'we_synced' => $created ], admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_checkin(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Forbidden', 403 );
		}
		check_admin_referer( 'wooevents_ticket_row' );
		$ticket_id = isset( $_POST['ticket_id'] ) ? (int) $_POST['ticket_id'] : 0;
		$back      = remove_query_arg( [ 'we_checkin_err', 'we_mail_sent', 'we_synced' ], self::redirect_back_url() );

		if ( $ticket_id > 0 ) {
			$ticket = WooEvents_Tickets::get_by_id( $ticket_id );
			$order  = $ticket ? wc_get_order( (int) $ticket['order_id'] ) : null;
			$status = $order instanceof WC_Order ? (string) $order->get_status() : '';
			$state  = $ticket ? WooEvents_Helpers::evaluate_ticket_state( $ticket, $status ) : [ 'code' => 'invalid' ];

			if ( ! WooEvents_Helpers::can_check_in( $state['code'], false ) ) {
				wp_safe_redirect( add_query_arg( 'we_checkin_err', '1', $back ) );
				exit;
			}

			WooEvents_Tickets::check_in( $ticket_id, get_current_user_id() );
		}
		wp_safe_redirect( $back );
		exit;
	}

	public static function handle_undo_checkin(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Forbidden', 403 );
		}
		check_admin_referer( 'wooevents_ticket_row' );
		$ticket_id = isset( $_POST['ticket_id'] ) ? (int) $_POST['ticket_id'] : 0;
		if ( $ticket_id > 0 ) {
			WooEvents_Tickets::undo_check_in( $ticket_id );
		}
		wp_safe_redirect( self::redirect_back_url() );
		exit;
	}

	public static function handle_lookup_code(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Forbidden', 403 );
		}
		check_admin_referer( 'wooevents_lookup_code' );
		$code   = isset( $_POST['ticket_code'] ) ? strtoupper( trim( sanitize_text_field( wp_unslash( $_POST['ticket_code'] ) ) ) ) : '';
		$ticket = $code !== '' ? WooEvents_Tickets::get_by_code( $code ) : null;

		if ( $ticket ) {
			$sig = WooEvents_Helpers::sign_ticket(
				$ticket['ticket_code'],
				(int) $ticket['order_id'],
				(int) $ticket['product_id'],
				(int) $ticket['variation_id']
			);
			wp_safe_redirect( WooEvents_Helpers::get_verify_url( $ticket['ticket_code'], $sig ) );
			exit;
		}

		wp_safe_redirect( add_query_arg( [ 'page' => 'wooevents', 'tab' => 'attendees', 'we_not_found' => 1 ], admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_save_settings(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Forbidden', 403 );
		}
		check_admin_referer( 'wooevents_save_settings' );
		$raw       = wp_unslash( $_POST );
		$sanitized = WooEvents_Settings::sanitize_general_settings( is_array( $raw ) ? $raw : [] );
		WooEvents_Settings::update_subset( $sanitized );

		wp_safe_redirect( add_query_arg( [ 'page' => 'wooevents', 'tab' => 'settings', 'we_saved' => 1 ], admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Shared full-page shell for browser email previews: a top bar (printed by $render_bar),
	 * the email subject and the email itself in an iframe. Prints the page and stops.
	 *
	 * @param callable $render_bar Prints the contents of the top bar.
	 */
	public static function render_preview_shell( string $page_title, string $subject, string $html, callable $render_bar ): void {
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( WooEvents_Helpers::is_greek() ? 'el' : 'en' ); ?>">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title><?php echo esc_html( $page_title . ' — ' . $subject ); ?></title>
	<style>
		body { margin: 0; background: #e5e5e5; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
		.we-preview-bar { position: sticky; top: 0; z-index: 10; background: #18181b; color: #fff; padding: 12px 20px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; font-size: 13px; }
		.we-preview-bar a { color: #d4d4d8; text-decoration: none; padding: 6px 10px; border-radius: 4px; }
		.we-preview-bar a.active { background: #2d4a3e; color: #fff; font-weight: 600; }
		.we-preview-bar a:hover { color: #fff; }
		.we-preview-subject { background: #fff; border-bottom: 1px solid #d4d4d8; padding: 10px 20px; font-size: 13px; color: #3f3f46; text-align: center; }
		.we-preview-frame { width: 100%; min-height: calc(100vh - 96px); border: 0; display: block; }
	</style>
</head>
<body>
	<div class="we-preview-bar"><?php $render_bar(); ?></div>
	<div class="we-preview-subject">
		<strong><?php echo esc_html( WooEvents_Helpers::t( 'Θέμα (Subject):', 'Subject:' ) ); ?></strong>
		<?php echo esc_html( $subject ); ?>
	</div>
	<iframe class="we-preview-frame" title="<?php echo esc_attr( WooEvents_Helpers::t( 'Προεπισκόπηση Email', 'Email Preview' ) ); ?>" srcdoc="<?php echo esc_attr( $html ); ?>"></iframe>
</body>
</html>
		<?php
		exit;
	}

	public static function redirect_back_url(): string {
		$referer = wp_get_referer();
		if ( $referer && strpos( $referer, 'page=wooevents' ) !== false ) {
			return $referer;
		}
		return admin_url( 'admin.php?page=wooevents' );
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'attendees';
		if ( ! in_array( $tab, [ 'attendees', 'settings', 'emails', 'updates', 'automation' ], true ) ) {
			$tab = 'attendees';
		}

		$tabs = [
			'attendees'  => WooEvents_Helpers::t( 'Συμμετέχοντες & Check-in', 'Attendees & Check-in' ),
			'settings'   => WooEvents_Helpers::t( 'Ρυθμίσεις & Δοκιμές', 'Settings & Testing' ),
			'emails'     => WooEvents_Helpers::t( 'Πρότυπα Email', 'Email Templates' ),
			'updates'    => WooEvents_Helpers::t( 'Ενημέρωση Εκδήλωσης', 'Event Updates' ),
			'automation' => WooEvents_Helpers::t( 'Αυτόματα Emails', 'Automated Emails' ),
		];
		?>
		<div class="wrap wooevents-admin-wrap">
			<h1><?php echo esc_html( WooEvents_Helpers::t( 'WooEvents — Workshops & Εισιτήρια', 'WooEvents — Workshops & Tickets' ) ); ?></h1>

			<nav class="nav-tab-wrapper" aria-label="WooEvents">
				<?php foreach ( $tabs as $tkey => $tlabel ) :
					$url = add_query_arg( [ 'page' => 'wooevents', 'tab' => $tkey ], admin_url( 'admin.php' ) );
					?>
					<a href="<?php echo esc_url( $url ); ?>" class="nav-tab <?php echo $tab === $tkey ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( $tlabel ); ?>
						<?php if ( $tkey === 'settings' && WooEvents_Settings::is_test_mode() ) : ?>
							<span class="wooevents-badge wooevents-badge--warn" style="margin-left:4px;">TEST</span>
						<?php endif; ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php self::render_notices(); ?>

			<?php
			if ( $tab === 'settings' ) {
				self::render_settings_tab();
			} elseif ( $tab === 'emails' ) {
				WooEvents_Admin_Emails::render_emails_tab();
			} elseif ( $tab === 'updates' ) {
				WooEvents_Admin_Updates::render_updates_tab();
			} elseif ( $tab === 'automation' ) {
				WooEvents_Admin_Emails::render_automation_tab();
			} else {
				self::render_attendees_tab();
			}
			?>
		</div>
		<?php
	}

	private static function render_notices(): void {
		if ( isset( $_GET['we_synced'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf(
				WooEvents_Helpers::t( 'Συγχρονισμός ολοκληρώθηκε: %d νέα εισιτήρια.', 'Sync complete: %d new tickets created.' ),
				(int) $_GET['we_synced']
			) ) . '</p></div>';
		}
		if ( isset( $_GET['we_not_found'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( WooEvents_Helpers::t( 'Δεν βρέθηκε εισιτήριο με αυτόν τον κωδικό.', 'No ticket found with that code.' ) ) . '</p></div>';
		}
		if ( isset( $_GET['we_checkin_err'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( WooEvents_Helpers::t( 'Δεν επιτρέπεται check-in για απλήρωτη ή ακυρωμένη παραγγελία.', 'Check-in is only allowed for paid (processing or completed) orders.' ) ) . '</p></div>';
		}
		if ( isset( $_GET['we_saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( WooEvents_Helpers::t( 'Οι ρυθμίσεις αποθηκεύτηκαν.', 'Settings saved.' ) ) . '</p></div>';
		}
		if ( isset( $_GET['we_reset'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( WooEvents_Helpers::t( 'Επαναφέρθηκαν τα προεπιλεγμένα κείμενα email.', 'Default email templates restored.' ) ) . '</p></div>';
		}
		if ( isset( $_GET['we_test_sent'] ) ) {
			$ok = $_GET['we_test_sent'] === '1';
			echo '<div class="notice notice-' . ( $ok ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html(
				$ok
					? WooEvents_Helpers::t( 'Το δοκιμαστικό email στάλθηκε επιτυχώς!', 'Test email sent successfully!' )
					: WooEvents_Helpers::t( 'Αποτυχία αποστολής δοκιμαστικού email. Έλεγξε τη διεύθυνση email και τις ρυθμίσεις SMTP του WordPress.', 'Failed to send test email. Please check the recipient address and your WordPress SMTP settings.' )
			) . '</p></div>';
		}
		if ( isset( $_GET['we_mail_sent'] ) ) {
			$ok = $_GET['we_mail_sent'] === '1';
			echo '<div class="notice notice-' . ( $ok ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html(
				$ok
					? WooEvents_Helpers::t( 'Το email στάλθηκε στον πελάτη.', 'Email sent to customer.' )
					: WooEvents_Helpers::t( 'Αποτυχία αποστολής email στον πελάτη.', 'Failed to send email to customer.' )
			) . '</p></div>';
		}
		if ( isset( $_GET['we_ran'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf(
				WooEvents_Helpers::t(
					'Έλεγχος αυτόματων email ολοκληρώθηκε (%d κρατήσεις ελέγχθηκαν): %d υπενθυμίσεις και %d email αξιολόγησης στάλθηκαν.',
					'Scheduled email check finished (%d bookings checked): %d reminders and %d review emails sent.'
				),
				(int) ( $_GET['we_checked'] ?? 0 ),
				(int) ( $_GET['we_rem'] ?? 0 ),
				(int) ( $_GET['we_rev'] ?? 0 )
			) ) . '</p></div>';
		}

		WooEvents_Admin_Updates::render_notices();
	}

	private static function render_attendees_tab(): void {
		$events       = WooEvents_Helpers::get_event_products();
		$product_id   = isset( $_GET['product_id'] ) ? (int) $_GET['product_id'] : 0;
		$variation_id = isset( $_GET['variation_id'] ) ? (int) $_GET['variation_id'] : 0;
		$status_scope = isset( $_GET['status_scope'] ) ? sanitize_key( wp_unslash( $_GET['status_scope'] ) ) : 'active';
		$search       = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

		$selected_product = $product_id > 0 ? wc_get_product( $product_id ) : null;
		$variations       = [];
		if ( $selected_product instanceof WC_Product && $selected_product->is_type( 'variable' ) ) {
			foreach ( $selected_product->get_children() as $vid ) {
				$var = wc_get_product( $vid );
				if ( $var ) {
					$variations[ $vid ] = $var;
				}
			}
			if ( $variation_id > 0 && ! isset( $variations[ $variation_id ] ) ) {
				$variation_id = 0;
			}
		} else {
			$variation_id = 0;
		}

		$filters = [
			'product_id'   => $product_id,
			'variation_id' => $variation_id,
			'search'       => $search,
		];
		if ( $status_scope === 'active' ) {
			$filters['order_statuses'] = [ 'processing', 'completed', 'on-hold' ];
		}

		$counts        = WooEvents_Tickets::count_tickets( $filters );
		$total_tickets = $counts['total'];
		$checked_cnt   = $counts['checked_in'];

		// Page directly in SQL and load full order objects only for the visible rows.
		$per_page     = 50;
		$total_pages  = max( 1, (int) ceil( $total_tickets / $per_page ) );
		$current_page = min( $total_pages, max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 ) );
		$page_tickets = $total_tickets > 0
			? WooEvents_Tickets::get_tickets( array_merge( $filters, [
				'limit'  => $per_page,
				'offset' => ( $current_page - 1 ) * $per_page,
			] ) )
			: [];

		$orders_cache = [];
		foreach ( $page_tickets as $i => $t ) {
			$oid = (int) $t['order_id'];
			if ( ! array_key_exists( $oid, $orders_cache ) ) {
				$orders_cache[ $oid ] = wc_get_order( $oid );
			}
			$order                               = $orders_cache[ $oid ];
			$page_tickets[ $i ]['_order']        = $order;
			$page_tickets[ $i ]['_order_status'] = $order instanceof WC_Order ? $order->get_status() : '';
		}

		$remaining_spots = self::compute_remaining_spots( $selected_product, $variation_id, $variations, $events );
		?>

		<?php if ( empty( $events ) ) : ?>
			<div class="notice notice-info"><p>
				<?php echo esc_html( WooEvents_Helpers::t(
					'Δεν έχεις ορίσει ακόμα προϊόντα ως workshops/εκδηλώσεις. Άνοιξε ένα προϊόν στο WooCommerce και τσέκαρε το "Εισιτήριο Event / Workshop" δίπλα στο "Εικονικό".',
					'No Event/Workshop Ticket products configured yet. Edit a product in WooCommerce and check "Event / Workshop Ticket" next to "Virtual".'
				) ); ?>
			</p></div>
		<?php endif; ?>

		<div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin:12px 0;">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'wooevents_sync_orders' ); ?>
				<input type="hidden" name="action" value="wooevents_sync_orders" />
				<button type="submit" class="button button-secondary">
					<?php echo esc_html( WooEvents_Helpers::t( 'Συγχρονισμός Υπαρχουσών Παραγγελιών', 'Sync Existing Orders' ) ); ?>
				</button>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:6px;">
				<?php wp_nonce_field( 'wooevents_lookup_code' ); ?>
				<input type="hidden" name="action" value="wooevents_lookup_code" />
				<input type="text" name="ticket_code" placeholder="WE-XXXXXXXXXX" class="regular-text" style="width:170px;" autocapitalize="characters" autocorrect="off" spellcheck="false" required />
				<button type="submit" class="button button-primary">
					<?php echo esc_html( WooEvents_Helpers::t( 'Έλεγχος Κωδικού', 'Verify Code' ) ); ?>
				</button>
			</form>

			<?php
			$update_link_args = [ 'page' => 'wooevents', 'tab' => 'updates' ];
			if ( $product_id > 0 ) {
				$update_link_args['product_id'] = $product_id;
				if ( $variation_id > 0 ) {
					$update_link_args['variation_id'] = $variation_id;
				}
			}
			?>
			<a href="<?php echo esc_url( add_query_arg( $update_link_args, admin_url( 'admin.php' ) ) ); ?>" class="button button-secondary">
				<?php echo esc_html(
					$product_id > 0
						? WooEvents_Helpers::t( 'Ενημέρωση Συμμετεχόντων Εκδήλωσης', 'Email Event Participants' )
						: WooEvents_Helpers::t( 'Αποστολή Ενημέρωσης Εκδήλωσης', 'Send Event Update' )
				); ?>
			</a>
		</div>

		<search>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:14px 0;">
				<input type="hidden" name="page" value="wooevents" />
				<input type="hidden" name="tab" value="attendees" />
				<select name="product_id" aria-label="<?php echo esc_attr( WooEvents_Helpers::t( 'Φίλτρο εκδήλωσης', 'Filter by event' ) ); ?>">
					<option value="0"><?php echo esc_html( WooEvents_Helpers::t( 'Όλες οι Εκδηλώσεις', 'All Events' ) ); ?></option>
					<?php foreach ( $events as $ev ) : ?>
						<option value="<?php echo esc_attr( (string) $ev->get_id() ); ?>" <?php selected( $product_id, $ev->get_id() ); ?>>
							<?php echo esc_html( $ev->get_name() ); ?>
						</option>
					<?php endforeach; ?>
				</select>

				<?php if ( ! empty( $variations ) ) : ?>
					<select name="variation_id" aria-label="<?php echo esc_attr( WooEvents_Helpers::t( 'Φίλτρο ημερομηνίας', 'Filter by date' ) ); ?>">
						<option value="0"><?php echo esc_html( WooEvents_Helpers::t( 'Όλες οι Ημερομηνίες / Ώρες', 'All Dates / Times' ) ); ?></option>
						<?php foreach ( $variations as $vid => $var ) :
							$vlabel = trim( wp_strip_all_tags( wc_get_formatted_variation( $var, true, false, false ) ) );
							?>
							<option value="<?php echo esc_attr( (string) $vid ); ?>" <?php selected( $variation_id, $vid ); ?>>
								<?php echo esc_html( $vlabel !== '' ? $vlabel : '#' . $vid ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>

				<select name="status_scope" aria-label="<?php echo esc_attr( WooEvents_Helpers::t( 'Κατάσταση παραγγελιών', 'Order status scope' ) ); ?>">
					<option value="active" <?php selected( $status_scope, 'active' ); ?>>
						<?php echo esc_html( WooEvents_Helpers::t( 'Ενεργές παραγγελίες', 'Active orders' ) ); ?>
					</option>
					<option value="all" <?php selected( $status_scope, 'all' ); ?>>
						<?php echo esc_html( WooEvents_Helpers::t( 'Όλες (και ακυρωμένες)', 'All (incl. cancelled)' ) ); ?>
					</option>
				</select>

				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php echo esc_attr( WooEvents_Helpers::t( 'Όνομα, email, κωδικός...', 'Name, email, code...' ) ); ?>" />
				<button type="submit" class="button"><?php echo esc_html( WooEvents_Helpers::t( 'Φιλτράρισμα', 'Filter' ) ); ?></button>
			</form>
		</search>

		<div class="wooevents-stat-grid">
			<div class="wooevents-stat-box">
				<div class="wooevents-stat-label"><?php echo esc_html( WooEvents_Helpers::t( 'Συμμετέχοντες', 'Signed Up' ) ); ?></div>
				<div class="wooevents-stat-val"><?php echo esc_html( (string) $total_tickets ); ?></div>
			</div>
			<div class="wooevents-stat-box">
				<div class="wooevents-stat-label">Check-in</div>
				<div class="wooevents-stat-val"><?php echo esc_html( $checked_cnt . ' / ' . $total_tickets ); ?></div>
			</div>
			<div class="wooevents-stat-box">
				<div class="wooevents-stat-label"><?php echo esc_html( WooEvents_Helpers::t( 'Διαθέσιμες Θέσεις', 'Remaining Spots' ) ); ?></div>
				<div class="wooevents-stat-val"><?php echo esc_html( $remaining_spots ); ?></div>
			</div>
		</div>

		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th style="width:135px;"><?php echo esc_html( WooEvents_Helpers::t( 'Κωδικός', 'Ticket Code' ) ); ?></th>
					<th><?php echo esc_html( WooEvents_Helpers::t( 'Πελάτης', 'Client' ) ); ?></th>
					<th><?php echo esc_html( WooEvents_Helpers::t( 'Εκδήλωση & Ημερομηνία', 'Event & Date' ) ); ?></th>
					<th style="width:170px;"><?php echo esc_html( WooEvents_Helpers::t( 'Παραγγελία', 'Order' ) ); ?></th>
					<th style="width:140px;">Check-in</th>
					<th style="width:245px;"><?php echo esc_html( WooEvents_Helpers::t( 'Ενέργειες', 'Actions' ) ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $page_tickets ) ) : ?>
					<tr><td colspan="6"><?php echo esc_html( WooEvents_Helpers::t( 'Δεν βρέθηκαν συμμετέχοντες.', 'No attendees found.' ) ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $page_tickets as $t ) :
						$sig = WooEvents_Helpers::sign_ticket(
							$t['ticket_code'],
							(int) $t['order_id'],
							(int) $t['product_id'],
							(int) $t['variation_id']
						);
						$verify_url = add_query_arg( 'preview', '1', WooEvents_Helpers::get_verify_url( $t['ticket_code'], $sig ) );
						$order      = $t['_order'];
						$is_test    = $order instanceof WC_Order && $order->get_meta( '_wooevents_test_order' ) === 'yes';
						?>
						<tr>
							<td><code><?php echo esc_html( $t['ticket_code'] ); ?></code></td>
							<td>
								<strong><?php echo esc_html( $t['customer_name'] ); ?></strong><br />
								<small><?php echo esc_html( $t['customer_email'] ); ?></small>
								<?php if ( $t['customer_phone'] !== '' ) : ?>
									<br /><small><?php echo esc_html( $t['customer_phone'] ); ?></small>
								<?php endif; ?>
							</td>
							<td>
								<strong><?php echo esc_html( $t['event_title'] ); ?></strong>
								<?php if ( $t['variation_label'] !== '' ) : ?>
									<br /><small><?php echo esc_html( $t['variation_label'] ); ?></small>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $order instanceof WC_Order ) : ?>
									<a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">#<?php echo esc_html( (string) $order->get_id() ); ?></a>
									<?php if ( $is_test ) : ?>
										<span class="wooevents-badge wooevents-badge--warn">TEST</span>
									<?php endif; ?>
									— <?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?><br />
									<small><?php echo esc_html( $order->get_date_created() ? $order->get_date_created()->date_i18n( 'd/m/Y H:i' ) : '' ); ?></small>
								<?php else : ?>
									#<?php echo esc_html( (string) $t['order_id'] ); ?>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( ! empty( $t['checked_in_at'] ) ) : ?>
									<span class="wooevents-badge wooevents-badge--ok"><?php echo esc_html( WooEvents_Helpers::t( 'Ελέγχθηκε', 'Checked in' ) ); ?></span><br />
									<small><?php echo esc_html( $t['checked_in_at'] ); ?></small>
								<?php else : ?>
									<span class="wooevents-badge wooevents-badge--muted"><?php echo esc_html( WooEvents_Helpers::t( 'Αναμονή', 'Pending' ) ); ?></span>
								<?php endif; ?>
							</td>
							<td>
								<?php
								$is_paid_order = $order instanceof WC_Order && $order->has_status( [ 'processing', 'completed' ] );
								if ( ! empty( $t['checked_in_at'] ) || $is_paid_order ) :
									?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin:0 2px 4px 0;">
										<?php wp_nonce_field( 'wooevents_ticket_row' ); ?>
										<input type="hidden" name="ticket_id" value="<?php echo esc_attr( (string) $t['id'] ); ?>" />
										<?php if ( empty( $t['checked_in_at'] ) ) : ?>
											<input type="hidden" name="action" value="wooevents_checkin" />
											<button type="submit" class="button button-small button-primary">Check-in</button>
										<?php else : ?>
											<input type="hidden" name="action" value="wooevents_undo_checkin" />
											<button type="submit" class="button button-small"><?php echo esc_html( WooEvents_Helpers::t( 'Αναίρεση', 'Undo' ) ); ?></button>
										<?php endif; ?>
									</form>
								<?php endif; ?>
								<a href="<?php echo esc_url( $verify_url ); ?>" target="_blank" rel="noopener" class="button button-small" style="margin:0 2px 4px 0;">
									<?php echo esc_html( WooEvents_Helpers::t( 'QR', 'QR' ) ); ?>
								</a>
								<?php if ( $order instanceof WC_Order && $is_paid_order ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin:0 0 4px 0;">
										<?php wp_nonce_field( 'wooevents_send_order_email' ); ?>
										<input type="hidden" name="action" value="wooevents_send_order_email" />
										<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order->get_id() ); ?>" />
										<input type="hidden" name="email_type" value="completed" />
										<button type="submit" class="button button-small">
											<?php echo esc_html( WooEvents_Helpers::t( 'Αποστολή Email', 'Resend Ticket' ) ); ?>
										</button>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>

		<?php if ( $total_pages > 1 ) : ?>
			<div class="tablenav bottom">
				<div class="tablenav-pages">
					<span class="displaying-num">
						<?php echo esc_html( sprintf( WooEvents_Helpers::t( '%d εισιτήρια', '%d tickets' ), $total_tickets ) ); ?>
					</span>
					<?php
					$paging_base = remove_query_arg( [ 'we_mail_sent', 'we_synced', 'we_not_found', 'we_checkin_err' ] );
					echo wp_kses_post( (string) paginate_links( [
						'base'      => add_query_arg( 'paged', '%#%', $paging_base ),
						'format'    => '',
						'current'   => $current_page,
						'total'     => $total_pages,
						'prev_text' => '&lsaquo;',
						'next_text' => '&rsaquo;',
					] ) );
					?>
				</div>
			</div>
		<?php endif; ?>
		<?php
	}

	private static function render_settings_tab(): void {
		$s               = WooEvents_Settings::all();
		$disabled_gw     = is_array( $s['disabled_gateways'] ) ? $s['disabled_gateways'] : [ 'bacs' ];
		$wc_gateways     = ( function_exists( 'WC' ) && WC()->payment_gateways() ) ? WC()->payment_gateways()->payment_gateways() : [];
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'wooevents_save_settings' ); ?>
			<input type="hidden" name="action" value="wooevents_save_settings" />

			<div class="wooevents-card">
				<h2><?php echo esc_html( WooEvents_Helpers::t( 'Checkout & Αποκλειστική Παραγγελία Workshop', 'Checkout & Exclusive Workshop Cart' ) ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html( WooEvents_Helpers::t( 'Απλό Checkout (Όνομα, Τηλέφωνο, Email)', 'Simplified Checkout (Name, Phone, Email only)' ) ); ?></th>
						<td>
							<label class="wooevents-inline-check">
								<input type="checkbox" name="simplify_checkout" value="1" <?php checked( $s['simplify_checkout'], 'yes' ); ?> />
								<span>
									<?php echo esc_html( WooEvents_Helpers::t(
										'Για παραγγελίες workshop, κρύβει όλα τα πεδία διεύθυνσης, πόλης, ΤΚ, εταιρείας και σημειώσεων — κρατάει μόνο Όνομα, Επώνυμο, Τηλέφωνο (υποχρεωτικό) και Email (υποχρεωτικό).',
										'For workshop orders, removes address, city, postcode, company and notes fields — keeping only First Name, Last Name, Phone (required) and Email (required).'
									) ); ?>
								</span>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html( WooEvents_Helpers::t( 'Αποκλειστικό Καλάθι', 'Exclusive Workshop Cart' ) ); ?></th>
						<td>
							<p class="description" style="margin-bottom:10px;color:#166534;font-weight:500;">
								✓ <?php echo esc_html( WooEvents_Helpers::t(
									'Πάντα ενεργό: Τα workshops δεν μπορούν ποτέ να συνδυαστούν στο ίδιο καλάθι με κανονικά προϊόντα του eshop.',
									'Always active: Workshops can never be mixed in the same cart with regular store products.'
								) ); ?>
							</p>
							<label class="wooevents-inline-check">
								<input type="checkbox" name="single_event_only" value="1" <?php checked( $s['single_event_only'], 'yes' ); ?> />
								<span>
									<?php echo esc_html( WooEvents_Helpers::t(
										'Περιορισμός σε ένα μόνο workshop / ημερομηνία ανά παραγγελία (οι πολλές θέσεις για το ίδιο workshop επιτρέπονται κανονικά).',
										'Restrict to strictly one workshop / date per order (multiple seats for the same workshop/date remain allowed).'
									) ); ?>
								</span>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html( WooEvents_Helpers::t( 'Αυτόματη Ολοκλήρωση Παραγγελίας', 'Auto-Complete Paid Orders' ) ); ?></th>
						<td>
							<label class="wooevents-inline-check">
								<input type="checkbox" name="auto_complete_orders" value="1" <?php checked( $s['auto_complete_orders'], 'yes' ); ?> />
								<span>
									<?php echo esc_html( WooEvents_Helpers::t(
										'Ολοκληρώνει αυτόματα τις πληρωμένες παραγγελίες workshop (Completed) ώστε να στέλνεται άμεσα το custom email με το QR εισιτήριο.',
										'Automatically sets paid workshop orders to Completed so the custom QR ticket email sends immediately.'
									) ); ?>
								</span>
							</label>
						</td>
					</tr>
				</table>
			</div>

			<div class="wooevents-card">
				<h2><?php echo esc_html( WooEvents_Helpers::t( 'Τρόποι Πληρωμής & Δοκιμαστική Λειτουργία (Test Mode)', 'Payment Gateways & Admin Test Mode' ) ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html( WooEvents_Helpers::t( 'Απενεργοποίηση τρόπων πληρωμής για Workshops', 'Disable Payment Gateways for Workshops' ) ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php echo esc_html( WooEvents_Helpers::t( 'Απενεργοποίηση τρόπων πληρωμής', 'Disable payment gateways' ) ); ?></legend>
								<div class="wooevents-gw-list">
									<?php
									$listed = [];
									foreach ( $wc_gateways as $gw_id => $gw ) {
										if ( $gw_id === 'wooevents_test' ) {
											continue;
										}
										$listed[ $gw_id ] = true;
										$gw_title         = method_exists( $gw, 'get_title' ) ? $gw->get_title() : $gw_id;
										$gw_method_title  = method_exists( $gw, 'get_method_title' ) ? $gw->get_method_title() : '';
										$label            = $gw_title !== '' ? $gw_title : $gw_method_title;
										$is_enabled_wc    = isset( $gw->enabled ) && $gw->enabled === 'yes';
										?>
										<label>
											<input type="checkbox" name="disabled_gateways[]" value="<?php echo esc_attr( $gw_id ); ?>" <?php checked( in_array( $gw_id, $disabled_gw, true ) ); ?> />
											<span>
												<strong><?php echo esc_html( $label ); ?></strong>
												<code><?php echo esc_html( $gw_id ); ?></code>
												<?php if ( ! $is_enabled_wc ) : ?>
													<small style="color:#646970;">(<?php echo esc_html( WooEvents_Helpers::t( 'ανενεργό στο WooCommerce', 'inactive in WooCommerce' ) ); ?>)</small>
												<?php endif; ?>
											</span>
										</label>
										<?php
									}
									if ( ! isset( $listed['bacs'] ) ) : ?>
										<label>
											<input type="checkbox" name="disabled_gateways[]" value="bacs" <?php checked( in_array( 'bacs', $disabled_gw, true ) ); ?> />
											<span><strong><?php echo esc_html( WooEvents_Helpers::t( 'Τραπεζική Κατάθεση', 'Direct Bank Transfer' ) ); ?></strong> <code>bacs</code></span>
										</label>
									<?php endif; ?>
								</div>
								<p class="description" style="margin-top:8px;">
									<?php echo esc_html( WooEvents_Helpers::t(
										'Προεπιλεγμένα η Τραπεζική Κατάθεση (bacs) είναι απενεργοποιημένη μόνο για παραγγελίες workshops. Για τα κανονικά προϊόντα του καταστήματος παραμένει κανονικά διαθέσιμη.',
										'By default, Direct Bank Transfer (bacs) is disabled for workshop orders only. Regular store products remain unaffected.'
									) ); ?>
								</p>
							</fieldset>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php echo esc_html( WooEvents_Helpers::t( 'Δοκιμαστική Λειτουργία (Test Mode)', 'Admin Test Mode' ) ); ?></th>
						<td>
							<label class="wooevents-inline-check">
								<input type="checkbox" name="test_mode" value="1" <?php checked( $s['test_mode'], 'yes' ); ?> />
								<span>
									<strong><?php echo esc_html( WooEvents_Helpers::t( 'Ενεργοποίηση Δοκιμαστικής Πληρωμής (Μόνο για Διαχειριστές)', 'Enable Admin-Only Test Payment Gateway' ) ); ?></strong>
								</span>
							</label>
							<p class="description" style="margin:0 0 10px 24px;">
								<?php echo esc_html( WooEvents_Helpers::t(
									'Όταν είναι ενεργό, οι συνδεδεμένοι διαχειριστές βλέπουν στο checkout την επιλογή «Δοκιμαστική Πληρωμή WooEvents» που ολοκληρώνει άμεσα την παραγγελία χωρίς χρέωση — ώστε να δοκιμάσεις checkout, QR εισιτήρια και emails. Οι κανονικοί πελάτες ΔΕΝ τη βλέπουν ποτέ.',
									'When enabled, logged-in store admins see "WooEvents Test Payment" at checkout which completes the workshop order immediately without real payment — letting you test checkout, QR tickets, and emails safely. Regular customers NEVER see it.'
								) ); ?>
							</p>

							<label class="wooevents-inline-check" style="margin-left:24px;">
								<input type="checkbox" name="test_allow_bacs_for_admins" value="1" <?php checked( $s['test_allow_bacs_for_admins'], 'yes' ); ?> />
								<span>
									<?php echo esc_html( WooEvents_Helpers::t(
										'Επίσης επίτρεψε την Τραπεζική Κατάθεση (bacs) μόνο για διαχειριστές όσο το Test Mode είναι ενεργό',
										'Also allow Bank Transfer (bacs) for admins only while Test Mode is active'
									) ); ?>
								</span>
							</label>

							<p class="description" style="margin:10px 0 0 24px;">
								<?php echo esc_html( WooEvents_Helpers::t( 'Προαιρετικό shortcode για σελίδα δοκιμών (ορατό μόνο σε διαχειριστές):', 'Optional admin-only shortcode for a test page:' ) ); ?>
								<code>[wooevents_test_tools]</code>
							</p>
						</td>
					</tr>
				</table>
			</div>

			<div class="wooevents-card">
				<h2><?php echo esc_html( WooEvents_Helpers::t( 'Εμφάνιση Email, Προεπιλεγμένος Χώρος & Επικοινωνία', 'Email Branding, Default Venue & Contact' ) ); ?></h2>
				<p class="description" style="margin-bottom:12px;">
					<?php echo esc_html( WooEvents_Helpers::t(
						'Αυτά τα στοιχεία χρησιμοποιούνται ως προεπιλογή σε όλα τα workshops. Μπορείς να τα αλλάξεις ανά προϊόν στην καρτέλα «Workshop / Event» του κάθε προϊόντος.',
						'These details are used as defaults across all workshops. You can override them per product in the product\'s "Workshop / Event" tab.'
					) ); ?>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="we_accent"><?php echo esc_html( WooEvents_Helpers::t( 'Χρώμα Brand (Accent)', 'Brand Accent Color' ) ); ?></label></th>
						<td>
							<input type="color" id="we_accent" name="brand_accent_color" value="<?php echo esc_attr( $s['brand_accent_color'] ); ?>" style="width:60px;height:36px;padding:2px;vertical-align:middle;" />
							<code><?php echo esc_html( $s['brand_accent_color'] ); ?></code>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="we_logo"><?php echo esc_html( WooEvents_Helpers::t( 'URL Λογότυπου Email (προαιρετικό)', 'Email Logo URL (optional)' ) ); ?></label></th>
						<td>
							<input type="url" id="we_logo" name="brand_logo_url" value="<?php echo esc_attr( $s['brand_logo_url'] ); ?>" class="regular-text" placeholder="https://..." />
							<p class="description"><?php echo esc_html( WooEvents_Helpers::t( 'Αν μείνει κενό, χρησιμοποιείται αυτόματα το λογότυπο του θέματος ή το όνομα καταστήματος.', 'If empty, automatically uses your site logo or store name.' ) ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="we_loc_name"><?php echo esc_html( WooEvents_Helpers::t( 'Προεπιλεγμένος Χώρος', 'Default Venue Name' ) ); ?></label></th>
						<td><input type="text" id="we_loc_name" name="default_location_name" value="<?php echo esc_attr( $s['default_location_name'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( WooEvents_Helpers::t( 'π.χ. Το Εργαστήρι μας', 'e.g. Our Workshop Studio' ) ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_loc_addr"><?php echo esc_html( WooEvents_Helpers::t( 'Προεπιλεγμένη Διεύθυνση', 'Default Venue Address' ) ); ?></label></th>
						<td><input type="text" id="we_loc_addr" name="default_location_address" value="<?php echo esc_attr( $s['default_location_address'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( WooEvents_Helpers::t( 'π.χ. Ερμού 45, Αθήνα 10563', 'e.g. 45 Main Street, Athens' ) ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_maps"><?php echo esc_html( WooEvents_Helpers::t( 'Προεπιλεγμένος Σύνδεσμος Google Maps', 'Default Google Maps URL' ) ); ?></label></th>
						<td><input type="url" id="we_maps" name="default_maps_url" value="<?php echo esc_attr( $s['default_maps_url'] ); ?>" class="regular-text" placeholder="https://maps.google.com/..." /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_dur"><?php echo esc_html( WooEvents_Helpers::t( 'Προεπιλεγμένη Διάρκεια (λεπτά)', 'Default Duration (minutes)' ) ); ?></label></th>
						<td><input type="number" id="we_dur" name="default_duration_min" min="0" max="1440" step="5" value="<?php echo esc_attr( (string) $s['default_duration_min'] ); ?>" class="small-text" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_rev_url"><?php echo esc_html( WooEvents_Helpers::t( 'Προεπιλεγμένος Σύνδεσμος Αξιολόγησης', 'Default Review Link URL' ) ); ?></label></th>
						<td>
							<input type="url" id="we_rev_url" name="default_review_url" value="<?php echo esc_attr( $s['default_review_url'] ); ?>" class="regular-text" placeholder="https://g.page/r/..." />
							<p class="description"><?php echo esc_html( WooEvents_Helpers::t( 'π.χ. το link για Google Reviews. Αν μείνει κενό, οδηγεί στις αξιολογήσεις της σελίδας του προϊόντος (#reviews).', 'e.g. your Google Reviews link. If empty, links to the product page #reviews section.' ) ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="we_phone"><?php echo esc_html( WooEvents_Helpers::t( 'Τηλέφωνο Επικοινωνίας', 'Contact Phone' ) ); ?></label></th>
						<td><input type="tel" id="we_phone" name="contact_phone" value="<?php echo esc_attr( $s['contact_phone'] ); ?>" class="regular-text" placeholder="+30 210 ..." /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_email"><?php echo esc_html( WooEvents_Helpers::t( 'Email Επικοινωνίας / Reply-To', 'Contact / Reply-To Email' ) ); ?></label></th>
						<td><input type="email" id="we_email" name="contact_email" value="<?php echo esc_attr( $s['contact_email'] ); ?>" class="regular-text" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_soc_lbl"><?php echo esc_html( WooEvents_Helpers::t( 'Social Media (π.χ. Instagram)', 'Social Media (e.g. Instagram)' ) ); ?></label></th>
						<td>
							<input type="text" id="we_soc_lbl" name="contact_social_label" value="<?php echo esc_attr( $s['contact_social_label'] ); ?>" class="regular-text" placeholder="@yourstudio" style="max-width:180px;margin-right:6px;" />
							<input type="url" name="contact_social_url" value="<?php echo esc_attr( $s['contact_social_url'] ); ?>" class="regular-text" placeholder="https://instagram.com/..." aria-label="Social URL" />
						</td>
					</tr>
				</table>
			</div>

			<p class="submit">
				<button type="submit" class="button button-primary button-large">
					<?php echo esc_html( WooEvents_Helpers::t( 'Αποθήκευση Ρυθμίσεων', 'Save Settings' ) ); ?>
				</button>
			</p>
		</form>
		<?php
	}

	private static function compute_remaining_spots( ?WC_Product $selected_product, int $variation_id, array $variations, array $events ): string {
		if ( $variation_id > 0 && isset( $variations[ $variation_id ] ) ) {
			$var = $variations[ $variation_id ];
			if ( $var->managing_stock() ) {
				return (string) max( 0, (int) $var->get_stock_quantity() );
			}
			return $var->is_in_stock() ? '∞' : '0';
		}

		$targets = $selected_product instanceof WC_Product ? [ $selected_product ] : $events;
		$total   = 0;
		$managed = false;

		foreach ( $targets as $ev ) {
			if ( $ev->is_type( 'variable' ) ) {
				foreach ( $ev->get_children() as $vid ) {
					$var = wc_get_product( $vid );
					if ( $var && $var->managing_stock() ) {
						$managed = true;
						$total  += max( 0, (int) $var->get_stock_quantity() );
					}
				}
			} elseif ( $ev->managing_stock() ) {
				$managed = true;
				$total  += max( 0, (int) $ev->get_stock_quantity() );
			}
		}

		return $managed ? (string) $total : '—';
	}
}
