<?php

defined( 'ABSPATH' ) || exit;

/**
 * Admin: send an important update email to everyone participating in an event.
 */
class WooEvents_Admin_Updates {
	public static function init(): void {
		add_action( 'admin_post_wooevents_event_update', [ __CLASS__, 'handle_event_update' ] );
		add_action( 'wp_ajax_wooevents_event_recipients', [ __CLASS__, 'ajax_event_recipients' ] );
	}

	private static function draft_transient_key(): string {
		return 'wooevents_update_draft_' . get_current_user_id();
	}

	private static function normalize_event_variation( int $product_id, int $variation_id ): int {
		if ( $product_id <= 0 || $variation_id <= 0 ) {
			return 0;
		}
		$product = wc_get_product( $product_id );
		if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) ) {
			return 0;
		}
		$children = array_map( 'intval', $product->get_children() );
		return in_array( $variation_id, $children, true ) ? $variation_id : 0;
	}

	public static function ajax_event_recipients(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => 'Forbidden' ], 403 );
		}
		check_ajax_referer( 'wooevents_event_recipients', 'nonce' );

		$product_id          = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
		$variation_id        = isset( $_POST['variation_id'] ) ? (int) $_POST['variation_id'] : 0;
		$include_on_hold     = ! empty( $_POST['include_on_hold'] );
		$exclude_test_orders = ! empty( $_POST['exclude_test_orders'] );

		$variation_id = self::normalize_event_variation( $product_id, $variation_id );
		if ( $product_id <= 0 || ! WooEvents_Helpers::is_event_product( $product_id ) ) {
			wp_send_json_success( [
				'recipients_count' => 0,
				'seats_count'      => 0,
				'recipients'       => [],
			] );
		}

		$recipients = WooEvents_Emails::get_event_recipients( $product_id, $variation_id, $include_on_hold, $exclude_test_orders );
		$seats      = 0;
		$rows       = [];
		foreach ( $recipients as $r ) {
			$seats += (int) $r['seats_count'];
			$rows[] = [
				'name'            => (string) $r['customer_name'],
				'email'           => (string) $r['email'],
				'seats'           => (int) $r['seats_count'],
				'orders'          => implode( ', ', array_map( static function ( string $n ): string {
					return '#' . $n;
				}, $r['order_numbers'] ) ),
				'is_test'         => ! empty( $r['is_test'] ),
				'variation_label' => (string) $r['primary_variation_label'],
			];
		}

		wp_send_json_success( [
			'recipients_count' => count( $recipients ),
			'seats_count'      => $seats,
			'recipients'       => $rows,
		] );
	}

	public static function render_notices(): void {
		if ( isset( $_GET['we_upd_test'] ) ) {
			$ok = $_GET['we_upd_test'] === '1';
			echo '<div class="notice notice-' . ( $ok ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html(
				$ok
					? WooEvents_Helpers::t( 'Το δοκιμαστικό email ενημέρωσης στάλθηκε επιτυχώς! Το κείμενό σου διατηρήθηκε παρακάτω.', 'Test update email sent successfully! Your draft has been kept below.' )
					: WooEvents_Helpers::t( 'Αποτυχία αποστολής δοκιμαστικού email ενημέρωσης. Έλεγξε τη διεύθυνση email και τις ρυθμίσεις SMTP.', 'Failed to send test update email. Please check the recipient address and SMTP settings.' )
			) . '</p></div>';
		}
		if ( isset( $_GET['we_upd_dup'] ) ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( WooEvents_Helpers::t(
				'Αυτή η αποστολή ενημέρωσης έχει ήδη εκτελεστεί. Αποφεύχθηκε διπλή αποστολή.',
				'This event update was already submitted. Duplicate sending was prevented.'
			) ) . '</p></div>';
		}
		if ( isset( $_GET['we_upd_err'] ) ) {
			$code     = sanitize_key( wp_unslash( $_GET['we_upd_err'] ) );
			$messages = [
				'missing_event'   => WooEvents_Helpers::t( 'Επίλεξε πρώτα μια εκδήλωση.', 'Please select an event first.' ),
				'invalid_event'   => WooEvents_Helpers::t( 'Η επιλεγμένη εκδήλωση δεν είναι έγκυρο workshop/event.', 'The selected product is not a valid event.' ),
				'missing_subject' => WooEvents_Helpers::t( 'Συμπλήρωσε θέμα (Subject) για το email.', 'Please enter an email subject.' ),
				'missing_message' => WooEvents_Helpers::t( 'Συμπλήρωσε το κείμενο της ενημέρωσης.', 'Please enter the update message.' ),
				'no_recipients'   => WooEvents_Helpers::t( 'Δεν βρέθηκαν ενεργοί συμμετέχοντες για αυτή την εκδήλωση.', 'No active participants were found for this event.' ),
			];
			$err_text = $messages[ $code ] ?? WooEvents_Helpers::t( 'Δεν ήταν δυνατή η αποστολή της ενημέρωσης.', 'Could not send the event update.' );
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $err_text ) . '</p></div>';
		}
		if ( isset( $_GET['we_upd_queued'] ) ) {
			$count = (int) $_GET['we_upd_queued'];
			if ( $count > 0 ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf(
					WooEvents_Helpers::t(
						'Η σημαντική ενημέρωση μπήκε στην ουρά για %d συμμετέχοντες και στέλνεται στο παρασκήνιο. Η πρόοδος φαίνεται στο ιστορικό παρακάτω.',
						'Important update queued for %d participants. It is sent in the background; follow the progress in the history below.'
					),
					$count
				) ) . '</p></div>';
			} else {
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( WooEvents_Helpers::t( 'Δεν ήταν δυνατή η αποθήκευση της ενημέρωσης. Δοκίμασε ξανά.', 'Could not save the update. Please try again.' ) ) . '</p></div>';
			}
		}
	}

	public static function handle_event_update(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Forbidden', 403 );
		}
		check_admin_referer( 'wooevents_event_update' );

		$override = isset( $_POST['update_action_override'] ) ? sanitize_key( wp_unslash( $_POST['update_action_override'] ) ) : '';
		$mode     = in_array( $override, [ 'preview', 'send_test' ], true ) ? $override : 'send_all';

		$product_id   = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
		$variation_id = isset( $_POST['variation_id'] ) ? (int) $_POST['variation_id'] : 0;
		$variation_id = self::normalize_event_variation( $product_id, $variation_id );

		$payload = [
			'product_id'            => $product_id,
			'variation_id'          => $variation_id,
			'badge'                 => isset( $_POST['update_badge'] ) ? sanitize_text_field( wp_unslash( $_POST['update_badge'] ) ) : '',
			'subject'               => isset( $_POST['update_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['update_subject'] ) ) : '',
			'heading'               => isset( $_POST['update_heading'] ) ? sanitize_text_field( wp_unslash( $_POST['update_heading'] ) ) : '',
			'message'               => isset( $_POST['update_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['update_message'] ) ) : '',
			'include_on_hold'       => ! empty( $_POST['include_on_hold'] ),
			'exclude_test_orders'   => ! empty( $_POST['exclude_test_orders'] ),
			'include_event_details' => ! empty( $_POST['include_event_details'] ),
			'include_calendar'      => ! empty( $_POST['include_calendar'] ),
			'include_qr'            => ! empty( $_POST['include_qr'] ),
			'send_admin_copy'       => ! empty( $_POST['send_admin_copy'] ),
			'test_recipient'        => isset( $_POST['test_recipient'] ) ? sanitize_email( wp_unslash( $_POST['test_recipient'] ) ) : '',
		];

		if ( $mode === 'preview' ) {
			$built = WooEvents_Emails::render_update_preview_html( $product_id, $variation_id, $payload );
			WooEvents_Admin::render_preview_shell(
				WooEvents_Helpers::t( 'Προεπισκόπηση Ενημέρωσης Εκδήλωσης', 'Event Update Email Preview' ),
				$built['subject'],
				$built['html'],
				static function (): void {
					?>
		<strong><?php echo esc_html( WooEvents_Helpers::t( 'Προεπισκόπηση: Σημαντική Ενημέρωση Εκδήλωσης', 'Preview: Important Event Update' ) ); ?></strong>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wooevents&tab=updates' ) ); ?>" style="background:#3f3f46;color:#fff;">
			&larr; <?php echo esc_html( WooEvents_Helpers::t( 'Πίσω στις Ενημερώσεις', 'Back to Event Updates' ) ); ?>
		</a>
					<?php
				}
			);
		}

		if ( $mode === 'send_test' ) {
			set_transient( self::draft_transient_key(), $payload, HOUR_IN_SECONDS );
			$ok = WooEvents_Emails::send_update_test_email( $payload['test_recipient'], $product_id, $variation_id, $payload );
			wp_safe_redirect( add_query_arg( [
				'page'        => 'wooevents',
				'tab'         => 'updates',
				'we_upd_test' => $ok ? '1' : '0',
			], admin_url( 'admin.php' ) ) );
			exit;
		}

		// Mode: send_all
		$validation = WooEvents_Helpers::validate_event_update_payload( $product_id, $payload['subject'], $payload['message'] );
		if ( ! $validation['ok'] ) {
			set_transient( self::draft_transient_key(), $payload, HOUR_IN_SECONDS );
			wp_safe_redirect( add_query_arg( [
				'page'       => 'wooevents',
				'tab'        => 'updates',
				'we_upd_err' => $validation['errors'][0],
			], admin_url( 'admin.php' ) ) );
			exit;
		}

		if ( ! WooEvents_Helpers::is_event_product( $product_id ) ) {
			set_transient( self::draft_transient_key(), $payload, HOUR_IN_SECONDS );
			wp_safe_redirect( add_query_arg( [
				'page'       => 'wooevents',
				'tab'        => 'updates',
				'we_upd_err' => 'invalid_event',
			], admin_url( 'admin.php' ) ) );
			exit;
		}

		$token = isset( $_POST['broadcast_token'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_POST['broadcast_token'] ) ) : '';
		if ( $token !== '' && get_transient( 'wooevents_bt_' . $token ) ) {
			wp_safe_redirect( add_query_arg( [
				'page'       => 'wooevents',
				'tab'        => 'updates',
				'we_upd_dup' => '1',
			], admin_url( 'admin.php' ) ) );
			exit;
		}

		$recipients = WooEvents_Emails::get_event_recipients(
			$product_id,
			$variation_id,
			$payload['include_on_hold'],
			$payload['exclude_test_orders']
		);
		if ( empty( $recipients ) ) {
			set_transient( self::draft_transient_key(), $payload, HOUR_IN_SECONDS );
			wp_safe_redirect( add_query_arg( [
				'page'       => 'wooevents',
				'tab'        => 'updates',
				'we_upd_err' => 'no_recipients',
			], admin_url( 'admin.php' ) ) );
			exit;
		}

		if ( $token !== '' ) {
			set_transient( 'wooevents_bt_' . $token, 1, 10 * MINUTE_IN_SECONDS );
		}

		$queued = WooEvents_Emails::queue_event_update( $product_id, $variation_id, $payload, $recipients );
		if ( $queued['broadcast_id'] > 0 ) {
			delete_transient( self::draft_transient_key() );
		} else {
			set_transient( self::draft_transient_key(), $payload, HOUR_IN_SECONDS );
		}

		wp_safe_redirect( add_query_arg( [
			'page'          => 'wooevents',
			'tab'           => 'updates',
			'product_id'    => $product_id,
			'variation_id'  => $variation_id,
			'we_upd_queued' => $queued['broadcast_id'] > 0 ? $queued['recipients'] : 0,
		], admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function render_updates_tab(): void {
		$events       = WooEvents_Helpers::get_event_products();
		$defaults     = WooEvents_Emails::get_update_defaults();
		$tags         = WooEvents_Settings::get_merge_tags();
		unset( $tags['{order_total}'] );

		$current_user = wp_get_current_user();
		$default_to   = $current_user && $current_user->user_email ? $current_user->user_email : (string) get_option( 'admin_email' );

		$draft = get_transient( self::draft_transient_key() );
		if ( ! is_array( $draft ) ) {
			$draft = [];
		}

		$has_get_product = isset( $_GET['product_id'] ) && (int) $_GET['product_id'] > 0;
		$get_product_id  = $has_get_product ? (int) $_GET['product_id'] : 0;
		if ( $has_get_product && ! empty( $draft ) && (int) ( $draft['product_id'] ?? 0 ) !== $get_product_id ) {
			// Do not carry an older draft from Event A onto Event B when jumping here from Attendees.
			$draft = [];
		}

		$product_id      = $has_get_product ? $get_product_id : (int) ( $draft['product_id'] ?? 0 );
		$variation_id    = $has_get_product
			? ( isset( $_GET['variation_id'] ) ? (int) $_GET['variation_id'] : 0 )
			: (int) ( $draft['variation_id'] ?? 0 );

		if ( $product_id > 0 && ! WooEvents_Helpers::is_event_product( $product_id ) ) {
			$product_id   = 0;
			$variation_id = 0;
		}
		$variation_id = self::normalize_event_variation( $product_id, $variation_id );

		$badge                 = array_key_exists( 'badge', $draft ) ? (string) $draft['badge'] : $defaults['badge'];
		$subject               = array_key_exists( 'subject', $draft ) ? (string) $draft['subject'] : $defaults['subject'];
		$heading               = array_key_exists( 'heading', $draft ) ? (string) $draft['heading'] : $defaults['heading'];
		$message               = (string) ( $draft['message'] ?? '' );
		$include_on_hold       = ! empty( $draft['include_on_hold'] );
		$exclude_test_orders   = ! empty( $draft['exclude_test_orders'] );
		$include_event_details = array_key_exists( 'include_event_details', $draft ) ? ! empty( $draft['include_event_details'] ) : true;
		$include_calendar      = ! empty( $draft['include_calendar'] );
		$include_qr            = ! empty( $draft['include_qr'] );
		$send_admin_copy       = array_key_exists( 'send_admin_copy', $draft ) ? ! empty( $draft['send_admin_copy'] ) : true;
		$test_recipient        = ! empty( $draft['test_recipient'] ) ? (string) $draft['test_recipient'] : $default_to;

		$events_data         = [];
		$selected_variations = [];
		foreach ( $events as $ev ) {
			$eid  = (int) $ev->get_id();
			$vars = [];
			if ( $ev->is_type( 'variable' ) ) {
				foreach ( $ev->get_children() as $vid ) {
					$var = wc_get_product( $vid );
					if ( ! $var instanceof WC_Product ) {
						continue;
					}
					$vlabel = trim( wp_strip_all_tags( wc_get_formatted_variation( $var, true, false, false ) ) );
					$vdet   = WooEvents_Helpers::get_event_details( $eid, (int) $vid, $vlabel );
					$label  = $vlabel !== '' ? $vlabel : '#' . $vid;
					if ( $vdet['datetime_display'] !== '' && strpos( $label, $vdet['date_formatted'] ) === false && $vdet['date_formatted'] !== '' ) {
						$label .= ' (' . $vdet['datetime_display'] . ')';
					}
					$vars[] = [
						'id'    => (int) $vid,
						'label' => $label,
					];
				}
			}
			$events_data[ (string) $eid ] = [
				'id'          => $eid,
				'name'        => $ev->get_name(),
				'is_variable' => ! empty( $vars ),
				'variations'  => $vars,
			];
			if ( $eid === $product_id ) {
				$selected_variations = $vars;
			}
		}

		$initial_recipients = $product_id > 0
			? WooEvents_Emails::get_event_recipients( $product_id, $variation_id, $include_on_hold, $exclude_test_orders )
			: [];
		$initial_seats      = 0;
		foreach ( $initial_recipients as $r ) {
			$initial_seats += (int) $r['seats_count'];
		}

		$config = [
			'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( 'wooevents_event_recipients' ),
			'events'     => $events_data,
			'allDates'   => WooEvents_Helpers::t( 'Όλες οι Ημερομηνίες / Τμήματα', 'All Dates / Sessions' ),
			'i18n'       => [
				'selectEvent'      => WooEvents_Helpers::t( 'Επίλεξε μια εκδήλωση για να δεις τους παραλήπτες.', 'Select an event to preview recipients.' ),
				'loading'          => WooEvents_Helpers::t( 'Φόρτωση συμμετεχόντων...', 'Loading participants...' ),
				'loadError'        => WooEvents_Helpers::t( 'Δεν ήταν δυνατή η φόρτωση των παραληπτών. Δοκίμασε ξανά.', 'Could not load participants. Please try again.' ),
				'noneFound'        => WooEvents_Helpers::t( 'Δεν βρέθηκαν ενεργοί συμμετέχοντες για αυτή την επιλογή.', 'No active participants found for this selection.' ),
				'summaryTpl'       => WooEvents_Helpers::t( '%1$d μοναδικοί παραλήπτες (%2$d θέσεις)', '%1$d unique recipients (%2$d seats)' ),
				'summarySingleTpl' => WooEvents_Helpers::t( '1 μοναδικός παραλήπτης (%2$d θέσεις)', '1 unique recipient (%2$d seats)' ),
				'confirmCountTpl'  => WooEvents_Helpers::t( 'Αποστολή σε %d συμμετέχοντες', 'Send to %d participants' ),
				'confirmSingle'    => WooEvents_Helpers::t( 'Αποστολή σε 1 συμμετέχοντα', 'Send to 1 participant' ),
				'noRecipientsErr'  => WooEvents_Helpers::t( 'Δεν υπάρχουν παραλήπτες για αποστολή σε αυτή την εκδήλωση.', 'There are no recipients to email for this event.' ),
				'testEmailInvalid' => WooEvents_Helpers::t( 'Συμπλήρωσε μια έγκυρη διεύθυνση email για τη δοκιμαστική αποστολή.', 'Please enter a valid email address for the test email.' ),
				'sending'          => WooEvents_Helpers::t( 'Αποστολή...', 'Sending...' ),
				'seatsShort'       => WooEvents_Helpers::t( 'θέσεις', 'seats' ),
				'seatShort'        => WooEvents_Helpers::t( 'θέση', 'seat' ),
			],
		];

		$broadcasts = WooEvents_Tickets::get_broadcasts( 30 );
		$tz         = WooEvents_Helpers::site_timezone();
		?>

		<?php if ( empty( $events ) ) : ?>
			<div class="notice notice-info"><p>
				<?php echo esc_html( WooEvents_Helpers::t(
					'Δεν υπάρχουν ακόμα προϊόντα ορισμένα ως εκδηλώσεις / workshops.',
					'No Event/Workshop Ticket products configured yet.'
				) ); ?>
			</p></div>
		<?php endif; ?>

		<script type="application/json" id="wooevents-updates-config"><?php echo wp_json_encode( $config ); ?></script>

		<!-- Merge Tags Helper Bar -->
		<div class="wooevents-tag-bar">
			<div style="width:100%;font-size:12px;color:#50575e;margin-bottom:4px;">
				<strong><?php echo esc_html( WooEvents_Helpers::t( 'Διαθέσιμες μεταβλητές (κάνε κλικ σε ένα πεδίο και πάτα τη μεταβλητή για εισαγωγή):', 'Available placeholders (click a text field, then click a tag to insert):' ) ); ?></strong>
			</div>
			<?php foreach ( $tags as $tag => $desc ) : ?>
				<button type="button" class="wooevents-tag-btn" data-tag="<?php echo esc_attr( $tag ); ?>" title="<?php echo esc_attr( $desc ); ?>">
					<?php echo esc_html( $tag ); ?>
				</button>
			<?php endforeach; ?>
		</div>

		<form id="wooevents-update-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" aria-labelledby="we-update-form-heading">
			<?php wp_nonce_field( 'wooevents_event_update' ); ?>
			<input type="hidden" name="action" value="wooevents_event_update" />
			<input type="hidden" name="update_action" value="send_all" />
			<input type="hidden" name="broadcast_token" value="<?php echo esc_attr( wp_generate_password( 16, false, false ) ); ?>" />

			<div class="wooevents-card">
				<h2 id="we-update-form-heading">
					<?php echo esc_html( WooEvents_Helpers::t( 'Αποστολή Σημαντικής Ενημέρωσης σε Συμμετέχοντες Εκδήλωσης', 'Send Important Update to Event Participants' ) ); ?>
				</h2>
				<p class="description" style="margin-bottom:14px;">
					<?php echo esc_html( WooEvents_Helpers::t(
						'Στείλε ένα επείγον ή σημαντικό μήνυμα (π.χ. αλλαγή ώρας, αλλαγή χώρου, οδηγίες πρόσβασης ή καιρικές συνθήκες) σε όλους όσοι συμμετέχουν σε μια εκδήλωση. Κάθε παραλήπτης λαμβάνει ένα ξεχωριστό, προσωπικό email (χωρίς διπλές αποστολές αν έχει κλείσει πολλές θέσεις).',
						'Send an important update (e.g. schedule change, venue update, arrival notes, or weather notice) to everyone attending an event. Each unique attendee email receives one personalized message (deduplicated even if they booked multiple seats).'
					) ); ?>
				</p>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="we_upd_product">
								<?php echo esc_html( WooEvents_Helpers::t( 'Εκδήλωση / Workshop', 'Event / Workshop' ) ); ?>
								<span aria-hidden="true" class="wooevents-required">*</span>
							</label>
						</th>
						<td>
							<select id="we_upd_product" name="product_id" class="regular-text" required>
								<option value=""><?php echo esc_html( WooEvents_Helpers::t( '— Επίλεξε εκδήλωση —', '— Select an event —' ) ); ?></option>
								<?php foreach ( $events as $ev ) : ?>
									<option value="<?php echo esc_attr( (string) $ev->get_id() ); ?>" <?php selected( $product_id, $ev->get_id() ); ?>>
										<?php echo esc_html( $ev->get_name() ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>

					<tr id="we_upd_variation_row" <?php echo empty( $selected_variations ) ? 'hidden' : ''; ?>>
						<th scope="row">
							<label for="we_upd_variation"><?php echo esc_html( WooEvents_Helpers::t( 'Ημερομηνία / Τμήμα', 'Date / Session' ) ); ?></label>
						</th>
						<td>
							<select id="we_upd_variation" name="variation_id" class="regular-text">
								<option value="0"><?php echo esc_html( WooEvents_Helpers::t( 'Όλες οι Ημερομηνίες / Τμήματα', 'All Dates / Sessions' ) ); ?></option>
								<?php foreach ( $selected_variations as $v ) : ?>
									<option value="<?php echo esc_attr( (string) $v['id'] ); ?>" <?php selected( $variation_id, $v['id'] ); ?>>
										<?php echo esc_html( $v['label'] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description">
								<?php echo esc_html( WooEvents_Helpers::t( 'Επίλεξε συγκεκριμένη ημερομηνία ή στείλε σε όλα τα τμήματα της εκδήλωσης.', 'Target a specific session or send to all sessions of this event.' ) ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php echo esc_html( WooEvents_Helpers::t( 'Φίλτρο Παραληπτών', 'Recipient Filter' ) ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php echo esc_html( WooEvents_Helpers::t( 'Φίλτρο παραληπτών εκδήλωσης', 'Event recipient filter' ) ); ?></legend>
								<label class="wooevents-inline-check">
									<input type="checkbox" id="we_upd_on_hold" name="include_on_hold" value="1" <?php checked( $include_on_hold ); ?> />
									<span><?php echo esc_html( WooEvents_Helpers::t( 'Συμπερίληψη και παραγγελιών «Σε αναμονή» (on-hold), εκτός από τις πληρωμένες (processing / completed)', 'Also include "On hold" orders in addition to paid orders (processing / completed)' ) ); ?></span>
								</label>
								<label class="wooevents-inline-check">
									<input type="checkbox" id="we_upd_exclude_test" name="exclude_test_orders" value="1" <?php checked( $exclude_test_orders ); ?> />
									<span><?php echo esc_html( WooEvents_Helpers::t( 'Εξαίρεση δοκιμαστικών παραγγελιών (WooEvents Test Mode)', 'Exclude test orders (WooEvents Test Mode)' ) ); ?></span>
								</label>
							</fieldset>

							<div class="wooevents-recipients-panel" id="we-recipients-panel" data-count="<?php echo esc_attr( (string) count( $initial_recipients ) ); ?>">
								<div class="wooevents-recipients-summary" id="we-recipients-summary" role="status" aria-live="polite">
									<?php
									if ( $product_id <= 0 ) {
										echo esc_html( WooEvents_Helpers::t( 'Επίλεξε μια εκδήλωση για να δεις τους παραλήπτες.', 'Select an event to preview recipients.' ) );
									} elseif ( empty( $initial_recipients ) ) {
										echo '<span class="wooevents-badge wooevents-badge--warn">' . esc_html( WooEvents_Helpers::t( '0 παραλήπτες', '0 recipients' ) ) . '</span> ';
										echo esc_html( WooEvents_Helpers::t( 'Δεν βρέθηκαν ενεργοί συμμετέχοντες για αυτή την επιλογή.', 'No active participants found for this selection.' ) );
									} else {
										$cnt = count( $initial_recipients );
										echo '<span class="wooevents-badge wooevents-badge--ok">' . esc_html( (string) $cnt ) . '</span> ';
										echo esc_html( sprintf(
											$cnt === 1
												? WooEvents_Helpers::t( '1 μοναδικός παραλήπτης (%2$d θέσεις)', '1 unique recipient (%2$d seats)' )
												: WooEvents_Helpers::t( '%1$d μοναδικοί παραλήπτες (%2$d θέσεις)', '%1$d unique recipients (%2$d seats)' ),
											$cnt,
											$initial_seats
										) );
									}
									?>
								</div>
								<details class="wooevents-recipients-details" id="we-recipients-details" <?php echo empty( $initial_recipients ) ? 'hidden' : ''; ?>>
									<summary><?php echo esc_html( WooEvents_Helpers::t( 'Προβολή λίστας παραληπτών', 'View recipient list' ) ); ?></summary>
									<ul class="wooevents-recipients-list" id="we-recipients-list">
										<?php foreach ( $initial_recipients as $rec ) :
											$orders_str = implode( ', ', array_map( static function ( string $n ): string {
												return '#' . $n;
											}, $rec['order_numbers'] ) );
											?>
											<li>
												<strong><?php echo esc_html( $rec['customer_name'] !== '' ? $rec['customer_name'] : $rec['email'] ); ?></strong>
												<span class="wooevents-recip-email">&lt;<?php echo esc_html( $rec['email'] ); ?>&gt;</span>
												<span class="wooevents-recip-meta">
													(<?php echo esc_html( $rec['seats_count'] . ' ' . ( (int) $rec['seats_count'] === 1 ? WooEvents_Helpers::t( 'θέση', 'seat' ) : WooEvents_Helpers::t( 'θέσεις', 'seats' ) ) . ' • ' . $orders_str ); ?>)
												</span>
												<?php if ( ! empty( $rec['is_test'] ) ) : ?>
													<span class="wooevents-badge wooevents-badge--warn">TEST</span>
												<?php endif; ?>
											</li>
										<?php endforeach; ?>
									</ul>
								</details>
								<p class="wooevents-inline-error" id="we-recipients-error" role="alert" hidden></p>
							</div>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="we_upd_subject">
								<?php echo esc_html( WooEvents_Helpers::t( 'Θέμα Email (Subject)', 'Email Subject' ) ); ?>
								<span aria-hidden="true" class="wooevents-required">*</span>
							</label>
						</th>
						<td>
							<input type="text" id="we_upd_subject" name="update_subject" value="<?php echo esc_attr( $subject ); ?>" class="large-text wooevents-merge-target" required maxlength="240" />
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="we_upd_badge"><?php echo esc_html( WooEvents_Helpers::t( 'Ετικέτα Κορυφής (Badge)', 'Top Badge Label' ) ); ?></label>
						</th>
						<td>
							<input type="text" id="we_upd_badge" name="update_badge" value="<?php echo esc_attr( $badge ); ?>" class="regular-text wooevents-merge-target" maxlength="100" />
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="we_upd_heading"><?php echo esc_html( WooEvents_Helpers::t( 'Κεντρικός Τίτλος (Heading)', 'Heading' ) ); ?></label>
						</th>
						<td>
							<input type="text" id="we_upd_heading" name="update_heading" value="<?php echo esc_attr( $heading ); ?>" class="large-text wooevents-merge-target" maxlength="240" aria-describedby="we_upd_heading_help" />
							<p class="description" id="we_upd_heading_help">
								<?php echo esc_html( WooEvents_Helpers::t( 'Αν μείνει κενό, χρησιμοποιείται το Θέμα του email.', 'If left blank, falls back to the email subject.' ) ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="we_upd_message">
								<?php echo esc_html( WooEvents_Helpers::t( 'Κείμενο Ενημέρωσης', 'Update Message' ) ); ?>
								<span aria-hidden="true" class="wooevents-required">*</span>
							</label>
						</th>
						<td>
							<textarea id="we_upd_message" name="update_message" rows="7" class="large-text wooevents-merge-target" required placeholder="<?php echo esc_attr( WooEvents_Helpers::t( 'Γράψε εδώ τη σημαντική ενημέρωση προς τους συμμετέχοντες (π.χ. αλλαγή ώρας/χώρου, οδηγίες πρόσβασης, χρήσιμες σημειώσεις)...', 'Write your important update to participants here (e.g. time/venue change, access instructions, key notes)...' ) ); ?>"><?php echo esc_textarea( $message ); ?></textarea>
							<p class="description">
								<?php echo esc_html( WooEvents_Helpers::t( 'Οι αλλαγές γραμμής διατηρούνται αυτόματα. Μπορείς να χρησιμοποιήσεις μεταβλητές όπως {customer_first_name}, {event_name}, {event_datetime}.', 'Line breaks are preserved automatically. You can use placeholders such as {customer_first_name}, {event_name}, {event_datetime}.' ) ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php echo esc_html( WooEvents_Helpers::t( 'Επιλογές Περιεχομένου', 'Include in Email' ) ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php echo esc_html( WooEvents_Helpers::t( 'Επιλογές περιεχομένου email ενημέρωσης', 'Update email content options' ) ); ?></legend>
								<label class="wooevents-inline-check">
									<input type="checkbox" name="include_event_details" value="1" <?php checked( $include_event_details ); ?> />
									<span><?php echo esc_html( WooEvents_Helpers::t( 'Συμπερίληψη κάρτας στοιχείων εκδήλωσης (Ημερομηνία, Ώρα, Τοποθεσία, Google Maps)', 'Include Event Details card (Date, Time, Location, Google Maps)' ) ); ?></span>
								</label>
								<label class="wooevents-inline-check">
									<input type="checkbox" name="include_calendar" value="1" <?php checked( $include_calendar ); ?> />
									<span><?php echo esc_html( WooEvents_Helpers::t( 'Συμπερίληψη ενημερωμένων κουμπιών ημερολογίου (Google Calendar & επισύναψη .ics — χρήσιμο σε αλλαγή ώρας/ημερομηνίας)', 'Include updated calendar buttons (Google Calendar & .ics attachment — helpful when rescheduling)' ) ); ?></span>
								</label>
								<label class="wooevents-inline-check">
									<input type="checkbox" name="include_qr" value="1" <?php checked( $include_qr ); ?> />
									<span><?php echo esc_html( WooEvents_Helpers::t( 'Συμπερίληψη του QR εισιτηρίου κάθε συμμετέχοντα', 'Include each participant\'s QR ticket card(s)' ) ); ?></span>
								</label>
								<label class="wooevents-inline-check">
									<input type="checkbox" name="send_admin_copy" value="1" <?php checked( $send_admin_copy ); ?> />
									<span><?php echo esc_html( WooEvents_Helpers::t( 'Αποστολή αντιγράφου στο email επικοινωνίας / διαχειριστή', 'Send a copy to the store contact / admin email' ) ); ?></span>
								</label>
							</fieldset>
						</td>
					</tr>
				</table>

				<div class="wooevents-update-actions">
					<button type="submit" id="we-upd-send-btn" class="button button-primary button-large">
						<?php echo esc_html( WooEvents_Helpers::t( 'Αποστολή Ενημέρωσης στους Συμμετέχοντες', 'Send Update to Participants' ) ); ?>
					</button>
					<button type="submit" name="update_action_override" value="preview" formtarget="_blank" formnovalidate class="button button-secondary">
						<?php echo esc_html( WooEvents_Helpers::t( 'Προεπισκόπηση στον Browser', 'Preview in Browser' ) ); ?>
					</button>
				</div>

				<div class="wooevents-email-tools">
					<label for="we_upd_test_to" style="font-weight:600;">
						<?php echo esc_html( WooEvents_Helpers::t( 'Δοκιμαστική αποστολή πρώτα:', 'Send test email first:' ) ); ?>
					</label>
					<input type="email" id="we_upd_test_to" name="test_recipient" value="<?php echo esc_attr( $test_recipient ); ?>" class="regular-text" style="max-width:250px;" autocorrect="off" autocapitalize="none" spellcheck="false" placeholder="email@example.com" />
					<button type="submit" name="update_action_override" value="send_test" formnovalidate class="button button-secondary">
						<?php echo esc_html( WooEvents_Helpers::t( 'Αποστολή Δοκιμαστικού', 'Send Test Email' ) ); ?>
					</button>
				</div>
			</div>
		</form>

		<!-- Native confirmation dialog before emailing all participants -->
		<dialog id="we-broadcast-confirm" class="wooevents-dialog" aria-labelledby="we-broadcast-confirm-title">
			<h1 id="we-broadcast-confirm-title"><?php echo esc_html( WooEvents_Helpers::t( 'Επιβεβαίωση Αποστολής Ενημέρωσης', 'Confirm Event Update Broadcast' ) ); ?></h1>
			<p class="wooevents-dialog-desc">
				<?php echo esc_html( WooEvents_Helpers::t(
					'Πρόκειται να σταλεί σημαντική ενημέρωση email στους παρακάτω συμμετέχοντες:',
					'You are about to send an important update email to the following event participants:'
				) ); ?>
			</p>
			<dl class="wooevents-dialog-summary">
				<div>
					<dt><?php echo esc_html( WooEvents_Helpers::t( 'Εκδήλωση', 'Event' ) ); ?></dt>
					<dd id="we-confirm-event"></dd>
				</div>
				<div id="we-confirm-session-row" hidden>
					<dt><?php echo esc_html( WooEvents_Helpers::t( 'Ημερομηνία / Τμήμα', 'Date / Session' ) ); ?></dt>
					<dd id="we-confirm-session"></dd>
				</div>
				<div>
					<dt><?php echo esc_html( WooEvents_Helpers::t( 'Θέμα', 'Subject' ) ); ?></dt>
					<dd id="we-confirm-subject"></dd>
				</div>
				<div>
					<dt><?php echo esc_html( WooEvents_Helpers::t( 'Παραλήπτες', 'Recipients' ) ); ?></dt>
					<dd id="we-confirm-count"></dd>
				</div>
			</dl>
			<form method="dialog" class="wooevents-dialog-actions">
				<button type="submit" value="cancel" class="button button-secondary" autofocus>
					<?php echo esc_html( WooEvents_Helpers::t( 'Ακύρωση', 'Cancel' ) ); ?>
				</button>
				<button type="submit" value="confirm" id="we-confirm-submit-btn" class="button button-primary">
					<?php echo esc_html( WooEvents_Helpers::t( 'Επιβεβαίωση & Αποστολή', 'Confirm & Send' ) ); ?>
				</button>
			</form>
		</dialog>

		<!-- Broadcast History -->
		<div class="wooevents-card" style="max-width:none;">
			<h2><?php echo esc_html( WooEvents_Helpers::t( 'Ιστορικό Ενημερώσεων Εκδηλώσεων', 'Event Updates History' ) ); ?></h2>
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th style="width:155px;"><?php echo esc_html( WooEvents_Helpers::t( 'Ημερομηνία', 'Sent At' ) ); ?></th>
						<th><?php echo esc_html( WooEvents_Helpers::t( 'Εκδήλωση & Τμήμα', 'Event & Session' ) ); ?></th>
						<th><?php echo esc_html( WooEvents_Helpers::t( 'Θέμα & Μήνυμα', 'Subject & Message' ) ); ?></th>
						<th style="width:165px;"><?php echo esc_html( WooEvents_Helpers::t( 'Αποτέλεσμα', 'Delivery' ) ); ?></th>
						<th style="width:140px;"><?php echo esc_html( WooEvents_Helpers::t( 'Αποστολέας', 'Sent By' ) ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $broadcasts ) ) : ?>
						<tr>
							<td colspan="5"><?php echo esc_html( WooEvents_Helpers::t( 'Δεν έχουν σταλεί ενημερώσεις εκδηλώσεων ακόμα.', 'No event updates sent yet.' ) ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( $broadcasts as $b ) :
							$sender    = (int) $b['sent_by'] > 0 ? get_userdata( (int) $b['sent_by'] ) : null;
							$sent_ts   = WooEvents_Helpers::local_mysql_to_timestamp( (string) $b['sent_at'], $tz );
							$sent_disp = $sent_ts ? wp_date( 'd/m/Y H:i', $sent_ts, $tz ) : (string) $b['sent_at'];
							$in_flight = in_array( (string) ( $b['status'] ?? 'done' ), [ 'queued', 'sending' ], true );
							$sent_c    = (int) $b['sent_count'];
							$fail_c    = (int) $b['failed_count'];
							$tot_c     = (int) $b['recipients_total'];
							?>
							<tr>
								<td><?php echo esc_html( $sent_disp ); ?></td>
								<td>
									<strong><?php echo esc_html( (string) $b['event_title'] ); ?></strong>
									<?php if ( ! empty( $b['variation_label'] ) ) : ?>
										<br /><small><?php echo esc_html( (string) $b['variation_label'] ); ?></small>
									<?php else : ?>
										<br /><small><?php echo esc_html( WooEvents_Helpers::t( 'Όλες οι ημερομηνίες / απλό event', 'All dates / simple event' ) ); ?></small>
									<?php endif; ?>
								</td>
								<td>
									<strong><?php echo esc_html( (string) $b['subject'] ); ?></strong>
									<details class="wooevents-history-details">
										<summary><?php echo esc_html( WooEvents_Helpers::t( 'Προβολή μηνύματος', 'View message' ) ); ?></summary>
										<div class="wooevents-history-msg"><?php echo nl2br( esc_html( (string) $b['message'] ) ); ?></div>
									</details>
								</td>
								<td>
									<?php if ( $in_flight ) : ?>
										<span class="wooevents-badge wooevents-badge--warn">
											<?php echo esc_html( sprintf( '%s: %d / %d', WooEvents_Helpers::t( 'Σε αποστολή', 'Sending' ), $sent_c + $fail_c, $tot_c ) ); ?>
										</span><br />
									<?php endif; ?>
									<span class="wooevents-badge <?php echo $fail_c > 0 ? 'wooevents-badge--warn' : 'wooevents-badge--ok'; ?>">
										<?php echo esc_html( sprintf( '%d / %d %s', $sent_c, $tot_c, WooEvents_Helpers::t( 'στάλθηκαν', 'sent' ) ) ); ?>
									</span>
									<?php if ( $fail_c > 0 ) : ?>
										<br /><span class="wooevents-badge wooevents-badge--err" style="margin-top:4px;">
											<?php echo esc_html( sprintf( '%d %s', $fail_c, WooEvents_Helpers::t( 'απέτυχαν', 'failed' ) ) ); ?>
										</span>
									<?php endif; ?>
								</td>
								<td>
									<?php echo esc_html( $sender ? $sender->display_name : '—' ); ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
