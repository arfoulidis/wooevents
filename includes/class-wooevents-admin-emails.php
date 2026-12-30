<?php

defined( 'ABSPATH' ) || exit;

/**
 * Admin: email templates, previews, test sends, scheduler status and per-order resends.
 */
class WooEvents_Admin_Emails {
	public static function init(): void {
		add_action( 'admin_post_wooevents_save_emails', [ __CLASS__, 'handle_save_emails' ] );
		add_action( 'admin_post_wooevents_reset_emails', [ __CLASS__, 'handle_reset_emails' ] );
		add_action( 'admin_post_wooevents_send_test_email', [ __CLASS__, 'handle_send_test_email' ] );
		add_action( 'admin_post_wooevents_preview_email', [ __CLASS__, 'handle_preview_email' ] );
		add_action( 'admin_post_wooevents_run_scheduler', [ __CLASS__, 'handle_run_scheduler' ] );
		add_action( 'admin_post_wooevents_send_order_email', [ __CLASS__, 'handle_send_order_email' ] );
	}

	public static function handle_save_emails(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Forbidden', 403 );
		}
		check_admin_referer( 'wooevents_save_emails' );
		$raw       = wp_unslash( $_POST );
		$sanitized = WooEvents_Settings::sanitize_email_settings( is_array( $raw ) ? $raw : [] );
		WooEvents_Settings::update_subset( $sanitized );

		wp_safe_redirect( add_query_arg( [ 'page' => 'wooevents', 'tab' => 'emails', 'we_saved' => 1 ], admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_reset_emails(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Forbidden', 403 );
		}
		check_admin_referer( 'wooevents_reset_emails' );
		WooEvents_Settings::reset_email_defaults();

		wp_safe_redirect( add_query_arg( [ 'page' => 'wooevents', 'tab' => 'emails', 'we_reset' => 1 ], admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_send_test_email(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Forbidden', 403 );
		}
		check_admin_referer( 'wooevents_send_test_email' );

		$type       = isset( $_POST['email_type'] ) ? sanitize_key( wp_unslash( $_POST['email_type'] ) ) : 'completed';
		$recipient  = isset( $_POST['test_recipient'] ) ? sanitize_email( wp_unslash( $_POST['test_recipient'] ) ) : '';
		$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;

		$ok = WooEvents_Emails::send_test_email( $type, $recipient, $product_id );
		wp_safe_redirect( add_query_arg( [
			'page'         => 'wooevents',
			'tab'          => 'emails',
			'we_test_sent' => $ok ? '1' : '0',
		], admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_preview_email(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Forbidden', 403 );
		}
		check_admin_referer( 'wooevents_preview_email' );

		$type       = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'completed';
		$product_id = isset( $_GET['product_id'] ) ? (int) $_GET['product_id'] : 0;
		$built      = WooEvents_Emails::render_preview_html( $type, $product_id );
		$events     = WooEvents_Helpers::get_event_products();

		$types = [
			'completed' => WooEvents_Helpers::t( 'Ολοκλήρωση / Εισιτήριο QR', 'Order Completed / QR Ticket' ),
			'reminder'  => WooEvents_Helpers::t( 'Υπενθύμιση (1 μέρα πριν)', 'Reminder (1 day before)' ),
			'review'    => WooEvents_Helpers::t( 'Αξιολόγηση (24 ώρες μετά)', 'Review (24h after)' ),
			'cancelled' => WooEvents_Helpers::t( 'Ακύρωση Παραγγελίας', 'Order Cancelled' ),
		];

		WooEvents_Admin::render_preview_shell(
			WooEvents_Helpers::t( 'Προεπισκόπηση Email', 'Email Preview' ),
			$built['subject'],
			$built['html'],
			static function () use ( $types, $type, $product_id, $events ): void {
				?>
		<div>
			<?php foreach ( $types as $tkey => $tlabel ) :
				$url = wp_nonce_url(
					add_query_arg(
						[
							'action'     => 'wooevents_preview_email',
							'type'       => $tkey,
							'product_id' => $product_id,
						],
						admin_url( 'admin-post.php' )
					),
					'wooevents_preview_email'
				);
				?>
				<a href="<?php echo esc_url( $url ); ?>" class="<?php echo $type === $tkey ? 'active' : ''; ?>"><?php echo esc_html( $tlabel ); ?></a>
			<?php endforeach; ?>
		</div>
		<div style="display:flex;align-items:center;gap:10px;">
			<?php if ( ! empty( $events ) ) : ?>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;align-items:center;gap:6px;margin:0;">
					<input type="hidden" name="action" value="wooevents_preview_email" />
					<input type="hidden" name="type" value="<?php echo esc_attr( $type ); ?>" />
					<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'wooevents_preview_email' ) ); ?>" />
					<select name="product_id" style="padding:4px 8px;border-radius:4px;">
						<option value="0"><?php echo esc_html( WooEvents_Helpers::t( 'Αυτόματο δείγμα', 'Auto sample' ) ); ?></option>
						<?php foreach ( $events as $ev ) : ?>
							<option value="<?php echo esc_attr( (string) $ev->get_id() ); ?>" <?php selected( $product_id, $ev->get_id() ); ?>>
								<?php echo esc_html( $ev->get_name() ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<button type="submit" style="padding:5px 10px;border:0;border-radius:4px;background:#3f3f46;color:#fff;cursor:pointer;">
						<?php echo esc_html( WooEvents_Helpers::t( 'Αλλαγή', 'Switch' ) ); ?>
					</button>
				</form>
			<?php endif; ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=wooevents&tab=emails' ) ); ?>" style="background:#3f3f46;color:#fff;">
				&larr; <?php echo esc_html( WooEvents_Helpers::t( 'Πίσω στα Πρότυπα', 'Back to Templates' ) ); ?>
			</a>
		</div>
				<?php
			}
		);
	}

	public static function handle_run_scheduler(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Forbidden', 403 );
		}
		check_admin_referer( 'wooevents_run_scheduler' );
		$stats = WooEvents_Emails::process_scheduled_emails();

		wp_safe_redirect( add_query_arg( [
			'page'       => 'wooevents',
			'tab'        => 'automation',
			'we_ran'     => 1,
			'we_rem'     => $stats['reminders_sent'],
			'we_rev'     => $stats['reviews_sent'],
			'we_checked' => $stats['checked'],
		], admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_send_order_email(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Forbidden', 403 );
		}
		check_admin_referer( 'wooevents_send_order_email' );

		$order_id     = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
		$product_id   = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
		$variation_id = isset( $_POST['variation_id'] ) ? (int) $_POST['variation_id'] : 0;
		$email_type   = isset( $_POST['email_type'] ) ? sanitize_key( wp_unslash( $_POST['email_type'] ) ) : 'completed';

		$ok    = false;
		$order = $order_id > 0 ? wc_get_order( $order_id ) : null;
		if ( $order instanceof WC_Order ) {
			$ok = WooEvents_Emails::send_order_email( $order, $email_type, $product_id, $variation_id, true );
		}

		$back = WooEvents_Admin::redirect_back_url();
		wp_safe_redirect( add_query_arg( 'we_mail_sent', $ok ? '1' : '0', remove_query_arg( [ 'we_mail_sent', 'we_ran' ], $back ) ) );
		exit;
	}

	public static function render_emails_tab(): void {
		$s            = WooEvents_Settings::all();
		$events       = WooEvents_Helpers::get_event_products();
		$tags         = WooEvents_Settings::get_merge_tags();
		$current_user = wp_get_current_user();
		$default_to   = $current_user && $current_user->user_email ? $current_user->user_email : get_option( 'admin_email' );

		$preview_base = wp_nonce_url(
			add_query_arg( [ 'action' => 'wooevents_preview_email' ], admin_url( 'admin-post.php' ) ),
			'wooevents_preview_email'
		);
		?>

		<!-- Preview & Test Email Card (Separate Form) -->
		<div class="wooevents-card">
			<h2><?php echo esc_html( WooEvents_Helpers::t( 'Προεπισκόπηση & Δοκιμαστική Αποστολή Email', 'Preview & Send Test Email' ) ); ?></h2>
			<p class="description" style="margin-bottom:12px;">
				<?php echo esc_html( WooEvents_Helpers::t(
					'Δες πώς φαίνονται τα 4 emails στον browser (με πραγματικό QR) ή στείλε ένα δοκιμαστικό email στο inbox σου. Αποθήκευσε πρώτα τυχόν αλλαγές παρακάτω.',
					'Preview all 4 emails in your browser (with a real QR code) or send a test email to your inbox. Save changes below first.'
				) ); ?>
			</p>

			<div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px;">
				<a href="<?php echo esc_url( add_query_arg( 'type', 'completed', $preview_base ) ); ?>" target="_blank" rel="noopener" class="button button-secondary">
					<?php echo esc_html( WooEvents_Helpers::t( 'Προεπισκόπηση: Ολοκλήρωση / QR', 'Preview: Order Completed / QR' ) ); ?>
				</a>
				<a href="<?php echo esc_url( add_query_arg( 'type', 'reminder', $preview_base ) ); ?>" target="_blank" rel="noopener" class="button button-secondary">
					<?php echo esc_html( WooEvents_Helpers::t( 'Προεπισκόπηση: Υπενθύμιση (1 μέρα πριν)', 'Preview: Reminder (1 day before)' ) ); ?>
				</a>
				<a href="<?php echo esc_url( add_query_arg( 'type', 'review', $preview_base ) ); ?>" target="_blank" rel="noopener" class="button button-secondary">
					<?php echo esc_html( WooEvents_Helpers::t( 'Προεπισκόπηση: Αξιολόγηση (24 ώρες μετά)', 'Preview: Review (24h after)' ) ); ?>
				</a>
				<a href="<?php echo esc_url( add_query_arg( 'type', 'cancelled', $preview_base ) ); ?>" target="_blank" rel="noopener" class="button button-secondary">
					<?php echo esc_html( WooEvents_Helpers::t( 'Προεπισκόπηση: Ακύρωση Παραγγελίας', 'Preview: Order Cancelled' ) ); ?>
				</a>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
				<?php wp_nonce_field( 'wooevents_send_test_email' ); ?>
				<input type="hidden" name="action" value="wooevents_send_test_email" />
				<select name="email_type" aria-label="<?php echo esc_attr( WooEvents_Helpers::t( 'Τύπος email', 'Email type' ) ); ?>">
					<option value="completed"><?php echo esc_html( WooEvents_Helpers::t( '1. Ολοκλήρωση Παραγγελίας (Εισιτήριο & QR)', '1. Order Completed (Ticket & QR)' ) ); ?></option>
					<option value="reminder"><?php echo esc_html( WooEvents_Helpers::t( '2. Υπενθύμιση (1 μέρα πριν)', '2. Reminder (1 day before)' ) ); ?></option>
					<option value="review"><?php echo esc_html( WooEvents_Helpers::t( '3. Αξιολόγηση (24 ώρες μετά)', '3. Review (24h after)' ) ); ?></option>
					<option value="cancelled"><?php echo esc_html( WooEvents_Helpers::t( '4. Ακύρωση Παραγγελίας (Επανάκτηση Κράτησης)', '4. Order Cancelled (Rebook Recovery)' ) ); ?></option>
				</select>
				<?php if ( ! empty( $events ) ) : ?>
					<select name="product_id" aria-label="<?php echo esc_attr( WooEvents_Helpers::t( 'Επιλογή workshop', 'Select workshop' ) ); ?>">
						<option value="0"><?php echo esc_html( WooEvents_Helpers::t( 'Πρώτο διαθέσιμο workshop / δείγμα', 'First available workshop / sample' ) ); ?></option>
						<?php foreach ( $events as $ev ) : ?>
							<option value="<?php echo esc_attr( (string) $ev->get_id() ); ?>"><?php echo esc_html( $ev->get_name() ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>
				<input type="email" name="test_recipient" value="<?php echo esc_attr( $default_to ); ?>" class="regular-text" style="max-width:240px;" required placeholder="email@example.com" />
				<button type="submit" class="button button-primary">
					<?php echo esc_html( WooEvents_Helpers::t( 'Αποστολή Δοκιμαστικού Email', 'Send Test Email' ) ); ?>
				</button>
			</form>

			<div class="wooevents-email-tools">
				<span style="font-size:13px;color:#50575e;">
					<?php echo esc_html( WooEvents_Helpers::t(
						'Θέλεις να στείλεις μια σημαντική ενημέρωση σε όλους τους συμμετέχοντες μιας συγκεκριμένης εκδήλωσης;',
						'Need to send an important update to everyone participating in a specific event?'
					) ); ?>
				</span>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wooevents&tab=updates' ) ); ?>" class="button button-secondary">
					<?php echo esc_html( WooEvents_Helpers::t( 'Αποστολή Ενημέρωσης Εκδήλωσης →', 'Send Event Update →' ) ); ?>
				</a>
			</div>
		</div>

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

		<!-- Main Email Templates Form -->
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'wooevents_save_emails' ); ?>
			<input type="hidden" name="action" value="wooevents_save_emails" />

			<!-- 1. Custom Order Completed Email -->
			<div class="wooevents-card">
				<h2><?php echo esc_html( WooEvents_Helpers::t( '1. Email Ολοκλήρωσης Παραγγελίας Workshop (Αντικαθιστά το κλασικό WooCommerce)', '1. Workshop Order Completed Email (Replaces Standard WooCommerce)' ) ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html( WooEvents_Helpers::t( 'Ενεργοποίηση Custom Email', 'Enable Custom Completed Email' ) ); ?></th>
						<td>
							<label class="wooevents-inline-check">
								<input type="checkbox" name="custom_completed_email" value="1" <?php checked( $s['custom_completed_email'], 'yes' ); ?> />
								<span><?php echo esc_html( WooEvents_Helpers::t(
									'Χρησιμοποίησε αυτό το ειδικό email εισιτηρίου (με πληροφορίες event, ημερολόγιο & QR) αντί του τυπικού email ολοκλήρωσης του WooCommerce για παραγγελίες workshop.',
									'Use this bespoke workshop ticket email (event details, calendar & QR) instead of the standard WooCommerce Completed Order email for workshop orders.'
								) ); ?></span>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="we_comp_subj"><?php echo esc_html( WooEvents_Helpers::t( 'Θέμα (Subject)', 'Subject' ) ); ?></label></th>
						<td><input type="text" id="we_comp_subj" name="completed_subject" value="<?php echo esc_attr( $s['completed_subject'] ); ?>" class="large-text wooevents-merge-target" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_comp_badge"><?php echo esc_html( WooEvents_Helpers::t( 'Ετικέτα Κορυφής (Badge)', 'Top Badge Label' ) ); ?></label></th>
						<td><input type="text" id="we_comp_badge" name="completed_badge" value="<?php echo esc_attr( $s['completed_badge'] ); ?>" class="regular-text wooevents-merge-target" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_comp_head"><?php echo esc_html( WooEvents_Helpers::t( 'Κεντρικός Τίτλος (Heading)', 'Heading' ) ); ?></label></th>
						<td><input type="text" id="we_comp_head" name="completed_heading" value="<?php echo esc_attr( $s['completed_heading'] ); ?>" class="large-text wooevents-merge-target" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_comp_intro"><?php echo esc_html( WooEvents_Helpers::t( 'Εισαγωγικό Κείμενο', 'Intro Message' ) ); ?></label></th>
						<td><textarea id="we_comp_intro" name="completed_intro" rows="4" class="large-text wooevents-merge-target"><?php echo esc_textarea( $s['completed_intro'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_wtb_title"><?php echo esc_html( WooEvents_Helpers::t( 'Τίτλος «Χρήσιμες Πληροφορίες»', '"Good to Know" Section Title' ) ); ?></label></th>
						<td><input type="text" id="we_wtb_title" name="completed_what_to_bring_title" value="<?php echo esc_attr( $s['completed_what_to_bring_title'] ); ?>" class="regular-text wooevents-merge-target" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_wtb_body"><?php echo esc_html( WooEvents_Helpers::t( 'Κείμενο «Τι να Φέρεις / Πληροφορίες»', 'Default "What to Bring / Practical Info"' ) ); ?></label></th>
						<td>
							<textarea id="we_wtb_body" name="completed_what_to_bring" rows="3" class="large-text wooevents-merge-target"><?php echo esc_textarea( $s['completed_what_to_bring'] ); ?></textarea>
							<p class="description"><?php echo esc_html( WooEvents_Helpers::t( 'Μπορεί να εξατομικευτεί ανά workshop μέσα από την επεξεργασία προϊόντος.', 'Can also be overridden per workshop in the product editor.' ) ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="we_cancel"><?php echo esc_html( WooEvents_Helpers::t( 'Πολιτική Αλλαγών / Ακυρώσεων', 'Cancellation / Reschedule Policy' ) ); ?></label></th>
						<td><textarea id="we_cancel" name="completed_cancellation_policy" rows="2" class="large-text wooevents-merge-target"><?php echo esc_textarea( $s['completed_cancellation_policy'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_footer"><?php echo esc_html( WooEvents_Helpers::t( 'Σημείωση Υποσέλιδου (Footer)', 'Footer Note' ) ); ?></label></th>
						<td><textarea id="we_footer" name="completed_footer_note" rows="2" class="large-text wooevents-merge-target"><?php echo esc_textarea( $s['completed_footer_note'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html( WooEvents_Helpers::t( 'Επιπλέον Στοιχεία (Extras)', 'Helpful Extras to Include' ) ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php echo esc_html( WooEvents_Helpers::t( 'Επιπλέον στοιχεία email', 'Email extra sections' ) ); ?></legend>
								<label class="wooevents-inline-check">
									<input type="checkbox" name="completed_show_calendar" value="1" <?php checked( $s['completed_show_calendar'], 'yes' ); ?> />
									<span><?php echo esc_html( WooEvents_Helpers::t( 'Κουμπιά «Προσθήκη στο Google Calendar» & λήψη .ics (όταν υπάρχει ημερομηνία)', '"Add to Google Calendar" & .ics download buttons (when date is set)' ) ); ?></span>
								</label>
								<label class="wooevents-inline-check">
									<input type="checkbox" name="completed_attach_ics" value="1" <?php checked( $s['completed_attach_ics'], 'yes' ); ?> />
									<span><?php echo esc_html( WooEvents_Helpers::t( 'Επισύναψη αρχείου ημερολογίου (.ics) στο email', 'Attach .ics calendar file to email' ) ); ?></span>
								</label>
								<label class="wooevents-inline-check">
									<input type="checkbox" name="completed_show_location" value="1" <?php checked( $s['completed_show_location'], 'yes' ); ?> />
									<span><?php echo esc_html( WooEvents_Helpers::t( 'Εμφάνιση Χώρου, Διεύθυνσης & κουμπιού Google Maps', 'Show Venue, Address & Google Maps link' ) ); ?></span>
								</label>
								<label class="wooevents-inline-check">
									<input type="checkbox" name="completed_show_what_to_bring" value="1" <?php checked( $s['completed_show_what_to_bring'], 'yes' ); ?> />
									<span><?php echo esc_html( WooEvents_Helpers::t( 'Εμφάνιση ενότητας «Χρήσιμες Πληροφορίες / Τι να φέρεις»', 'Show "Good to Know / What to Bring" box' ) ); ?></span>
								</label>
								<label class="wooevents-inline-check">
									<input type="checkbox" name="completed_show_order_summary" value="1" <?php checked( $s['completed_show_order_summary'], 'yes' ); ?> />
									<span><?php echo esc_html( WooEvents_Helpers::t( 'Διακριτική γραμμή αναφοράς κράτησης (#παραγγελίας & ποσό)', 'Compact booking reference line (order # & total)' ) ); ?></span>
								</label>
								<label class="wooevents-inline-check">
									<input type="checkbox" name="completed_show_contact" value="1" <?php checked( $s['completed_show_contact'], 'yes' ); ?> />
									<span><?php echo esc_html( WooEvents_Helpers::t( 'Εμφάνιση υποσέλιδου επικοινωνίας (τηλέφωνο, email, social)', 'Show contact footer (phone, email, social)' ) ); ?></span>
								</label>
							</fieldset>
						</td>
					</tr>
				</table>
			</div>

			<!-- 2. Automated Reminder Email (1 day before) -->
			<div class="wooevents-card">
				<h2><?php echo esc_html( WooEvents_Helpers::t( '2. Αυτόματο Email Υπενθύμισης (1 Μέρα Πριν το Event)', '2. Automated Reminder Email (1 Day Before Event)' ) ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html( WooEvents_Helpers::t( 'Ενεργοποίηση Υπενθύμισης', 'Enable Automated Reminder' ) ); ?></th>
						<td>
							<label class="wooevents-inline-check">
								<input type="checkbox" name="reminder_enabled" value="1" <?php checked( $s['reminder_enabled'], 'yes' ); ?> />
								<span><?php echo esc_html( WooEvents_Helpers::t( 'Αυτόματη αποστολή υπενθύμισης πριν το workshop', 'Automatically send reminder before the workshop' ) ); ?></span>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="we_rem_hours"><?php echo esc_html( WooEvents_Helpers::t( 'Ώρες πριν την έναρξη', 'Hours Before Event Start' ) ); ?></label></th>
						<td>
							<input type="number" id="we_rem_hours" name="reminder_hours_before" min="1" max="336" value="<?php echo esc_attr( (string) $s['reminder_hours_before'] ); ?>" class="small-text" />
							<span class="description"><?php echo esc_html( WooEvents_Helpers::t( 'Προεπιλογή: 24 ώρες (1 μέρα πριν).', 'Default: 24 hours (1 day before).' ) ); ?></span>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="we_rem_subj"><?php echo esc_html( WooEvents_Helpers::t( 'Θέμα (Subject)', 'Subject' ) ); ?></label></th>
						<td><input type="text" id="we_rem_subj" name="reminder_subject" value="<?php echo esc_attr( $s['reminder_subject'] ); ?>" class="large-text wooevents-merge-target" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_rem_badge"><?php echo esc_html( WooEvents_Helpers::t( 'Ετικέτα Κορυφής (Badge)', 'Top Badge Label' ) ); ?></label></th>
						<td><input type="text" id="we_rem_badge" name="reminder_badge" value="<?php echo esc_attr( $s['reminder_badge'] ); ?>" class="regular-text wooevents-merge-target" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_rem_head"><?php echo esc_html( WooEvents_Helpers::t( 'Κεντρικός Τίτλος (Heading)', 'Heading' ) ); ?></label></th>
						<td><input type="text" id="we_rem_head" name="reminder_heading" value="<?php echo esc_attr( $s['reminder_heading'] ); ?>" class="large-text wooevents-merge-target" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_rem_body"><?php echo esc_html( WooEvents_Helpers::t( 'Κείμενο Μηνύματος', 'Message Body' ) ); ?></label></th>
						<td><textarea id="we_rem_body" name="reminder_body" rows="5" class="large-text wooevents-merge-target"><?php echo esc_textarea( $s['reminder_body'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html( WooEvents_Helpers::t( 'Περιεχόμενα Υπενθύμισης', 'Include in Reminder' ) ); ?></th>
						<td>
							<label class="wooevents-inline-check">
								<input type="checkbox" name="reminder_include_qr" value="1" <?php checked( $s['reminder_include_qr'], 'yes' ); ?> />
								<span><?php echo esc_html( WooEvents_Helpers::t( 'Συμπερίληψη QR εισιτηρίου (ώστε να το έχουν εύκαιρο στην είσοδο)', 'Include QR ticket card(s) so attendees have it handy at the door' ) ); ?></span>
							</label>
							<label class="wooevents-inline-check">
								<input type="checkbox" name="reminder_include_what_to_bring" value="1" <?php checked( $s['reminder_include_what_to_bring'], 'yes' ); ?> />
								<span><?php echo esc_html( WooEvents_Helpers::t( 'Συμπερίληψη «Χρήσιμων Πληροφοριών / Τι να φέρεις»', 'Include "Good to Know / What to Bring" box' ) ); ?></span>
							</label>
						</td>
					</tr>
				</table>
			</div>

			<!-- 3. Automated Review Email (24 hours after) -->
			<div class="wooevents-card">
				<h2><?php echo esc_html( WooEvents_Helpers::t( '3. Αυτόματο Email Αξιολόγησης (24 Ώρες Μετά το Event)', '3. Automated Review Email (24 Hours After Event)' ) ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html( WooEvents_Helpers::t( 'Ενεργοποίηση Αξιολόγησης', 'Enable Review Email' ) ); ?></th>
						<td>
							<label class="wooevents-inline-check">
								<input type="checkbox" name="review_enabled" value="1" <?php checked( $s['review_enabled'], 'yes' ); ?> />
								<span><?php echo esc_html( WooEvents_Helpers::t( 'Αυτόματη αποστολή email αξιολόγησης μετά την ολοκλήρωση του workshop', 'Automatically send review request email after the workshop ends' ) ); ?></span>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="we_rev_hours"><?php echo esc_html( WooEvents_Helpers::t( 'Ώρες μετά τη λήξη', 'Hours After Event Ends' ) ); ?></label></th>
						<td>
							<input type="number" id="we_rev_hours" name="review_hours_after" min="1" max="336" value="<?php echo esc_attr( (string) $s['review_hours_after'] ); ?>" class="small-text" />
							<span class="description"><?php echo esc_html( WooEvents_Helpers::t( 'Προεπιλογή: 24 ώρες μετά το τέλος του workshop.', 'Default: 24 hours after the workshop ends.' ) ); ?></span>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="we_rev_subj"><?php echo esc_html( WooEvents_Helpers::t( 'Θέμα (Subject)', 'Subject' ) ); ?></label></th>
						<td><input type="text" id="we_rev_subj" name="review_subject" value="<?php echo esc_attr( $s['review_subject'] ); ?>" class="large-text wooevents-merge-target" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_rev_badge"><?php echo esc_html( WooEvents_Helpers::t( 'Ετικέτα Κορυφής (Badge)', 'Top Badge Label' ) ); ?></label></th>
						<td><input type="text" id="we_rev_badge" name="review_badge" value="<?php echo esc_attr( $s['review_badge'] ); ?>" class="regular-text wooevents-merge-target" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_rev_head"><?php echo esc_html( WooEvents_Helpers::t( 'Κεντρικός Τίτλος (Heading)', 'Heading' ) ); ?></label></th>
						<td><input type="text" id="we_rev_head" name="review_heading" value="<?php echo esc_attr( $s['review_heading'] ); ?>" class="large-text wooevents-merge-target" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_rev_body"><?php echo esc_html( WooEvents_Helpers::t( 'Κείμενο Μηνύματος', 'Message Body' ) ); ?></label></th>
						<td><textarea id="we_rev_body" name="review_body" rows="5" class="large-text wooevents-merge-target"><?php echo esc_textarea( $s['review_body'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_rev_btn"><?php echo esc_html( WooEvents_Helpers::t( 'Κείμενο Κουμπιού Αξιολόγησης', 'Review Button Label' ) ); ?></label></th>
						<td><input type="text" id="we_rev_btn" name="review_button_text" value="<?php echo esc_attr( $s['review_button_text'] ); ?>" class="regular-text" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_rev_extra"><?php echo esc_html( WooEvents_Helpers::t( 'Έξτρα Σημείωση (κάτω από το κουμπί)', 'Extra Note (below button)' ) ); ?></label></th>
						<td><textarea id="we_rev_extra" name="review_extra_note" rows="2" class="large-text wooevents-merge-target"><?php echo esc_textarea( $s['review_extra_note'] ); ?></textarea></td>
					</tr>
				</table>
			</div>

			<!-- 4. Automated Cancelled Order Recovery Email -->
			<div class="wooevents-card">
				<h2><?php echo esc_html( WooEvents_Helpers::t( '4. Email Ακύρωσης Παραγγελίας Workshop (Επανάκτηση Κράτησης)', '4. Workshop Order Cancelled Email (Rebook Recovery)' ) ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html( WooEvents_Helpers::t( 'Ενεργοποίηση Email Ακύρωσης', 'Enable Cancelled Order Email' ) ); ?></th>
						<td>
							<label class="wooevents-inline-check">
								<input type="checkbox" name="cancelled_enabled" value="1" <?php checked( $s['cancelled_enabled'], 'yes' ); ?> />
								<span><?php echo esc_html( WooEvents_Helpers::t(
									'Αυτόματη αποστολή αυτού του email στον πελάτη όταν μια παραγγελία workshop ακυρώνεται (π.χ. μη ολοκληρωμένη πληρωμή), με κουμπί επιστροφής στη σελίδα του workshop.',
									'Automatically email the customer when a workshop order is cancelled (e.g. incomplete payment), with a button back to the workshop page.'
								) ); ?></span>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="we_canc_subj"><?php echo esc_html( WooEvents_Helpers::t( 'Θέμα (Subject)', 'Subject' ) ); ?></label></th>
						<td><input type="text" id="we_canc_subj" name="cancelled_subject" value="<?php echo esc_attr( $s['cancelled_subject'] ); ?>" class="large-text wooevents-merge-target" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_canc_badge"><?php echo esc_html( WooEvents_Helpers::t( 'Ετικέτα Κορυφής (Badge)', 'Top Badge Label' ) ); ?></label></th>
						<td><input type="text" id="we_canc_badge" name="cancelled_badge" value="<?php echo esc_attr( $s['cancelled_badge'] ); ?>" class="regular-text wooevents-merge-target" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_canc_head"><?php echo esc_html( WooEvents_Helpers::t( 'Κεντρικός Τίτλος (Heading)', 'Heading' ) ); ?></label></th>
						<td><input type="text" id="we_canc_head" name="cancelled_heading" value="<?php echo esc_attr( $s['cancelled_heading'] ); ?>" class="large-text wooevents-merge-target" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_canc_body"><?php echo esc_html( WooEvents_Helpers::t( 'Κείμενο Μηνύματος', 'Message Body' ) ); ?></label></th>
						<td><textarea id="we_canc_body" name="cancelled_body" rows="6" class="large-text wooevents-merge-target"><?php echo esc_textarea( $s['cancelled_body'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="we_canc_btn"><?php echo esc_html( WooEvents_Helpers::t( 'Κείμενο Κουμπιού Κράτησης', 'Rebook Button Label' ) ); ?></label></th>
						<td>
							<input type="text" id="we_canc_btn" name="cancelled_button_text" value="<?php echo esc_attr( $s['cancelled_button_text'] ); ?>" class="regular-text" />
							<p class="description"><?php echo esc_html( WooEvents_Helpers::t( 'Οδηγεί αυτόματα πίσω στη σελίδα του workshop που προσπάθησε να κλείσει ο πελάτης.', 'Links automatically back to the workshop page the customer tried to book.' ) ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="we_canc_extra"><?php echo esc_html( WooEvents_Helpers::t( 'Υπογραφή / Έξτρα Σημείωση (κάτω από το κουμπί)', 'Sign-off / Extra Note (below button)' ) ); ?></label></th>
						<td><textarea id="we_canc_extra" name="cancelled_extra_note" rows="4" class="large-text wooevents-merge-target"><?php echo esc_textarea( $s['cancelled_extra_note'] ); ?></textarea></td>
					</tr>
				</table>
			</div>

			<p class="submit">
				<button type="submit" class="button button-primary button-large">
					<?php echo esc_html( WooEvents_Helpers::t( 'Αποθήκευση Προτύπων Email', 'Save Email Templates' ) ); ?>
				</button>
			</p>
		</form>

		<!-- Reset Defaults Form (Separate Form) -->
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px;" data-we-confirm="<?php echo esc_attr( WooEvents_Helpers::t( 'Επαναφορά όλων των κειμένων email στις προεπιλογές;', 'Reset all email templates back to defaults?' ) ); ?>">
			<?php wp_nonce_field( 'wooevents_reset_emails' ); ?>
			<input type="hidden" name="action" value="wooevents_reset_emails" />
			<button type="submit" class="button button-link-delete">
				<?php echo esc_html( WooEvents_Helpers::t( 'Επαναφορά προεπιλεγμένων κειμένων email', 'Reset email templates to defaults' ) ); ?>
			</button>
		</form>
		<?php
	}

	public static function render_automation_tab(): void {
		$next_ts        = wp_next_scheduled( WooEvents_Emails::CRON_HOOK );
		$tz             = WooEvents_Helpers::site_timezone();
		$next_str       = $next_ts ? wp_date( 'd/m/Y H:i:s', $next_ts, $tz ) : WooEvents_Helpers::t( 'Μη προγραμματισμένο', 'Not scheduled' );
		$reminder_on    = WooEvents_Settings::get_bool( 'reminder_enabled' );
		$review_on      = WooEvents_Settings::get_bool( 'review_enabled' );
		$reminder_hours = WooEvents_Settings::get_int( 'reminder_hours_before', 1, 336 );
		$review_hours   = WooEvents_Settings::get_int( 'review_hours_after', 1, 336 );
		$now_ts         = time();
		$groups         = WooEvents_Tickets::get_distinct_order_events( 150 );
		$group_oids     = array_map( static function ( array $g ): int {
			return (int) $g['order_id'];
		}, $groups );
		$logs_map       = WooEvents_Tickets::get_email_logs_for_orders( $group_oids );
		$orders_cache   = [];
		?>
		<div class="wooevents-card" style="max-width:none;">
			<div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;">
				<div>
					<h2 style="border:0;padding:0;margin:0 0 6px;"><?php echo esc_html( WooEvents_Helpers::t( 'Κατάσταση Χρονοπρογραμματιστή (WP-Cron)', 'Automated Scheduler Status (WP-Cron)' ) ); ?></h2>
					<div style="font-size:13px;color:#50575e;">
						<?php echo esc_html( WooEvents_Helpers::t( 'Επόμενος αυτόματος έλεγχος:', 'Next automatic check:' ) ); ?>
						<strong><?php echo esc_html( $next_str ); ?></strong>
						&nbsp;|&nbsp;
						<?php echo esc_html( WooEvents_Helpers::t( 'Υπενθύμιση:', 'Reminder:' ) ); ?>
						<span class="wooevents-badge <?php echo $reminder_on ? 'wooevents-badge--ok' : 'wooevents-badge--muted'; ?>">
							<?php echo esc_html( $reminder_on ? sprintf( '-%dh', $reminder_hours ) : 'OFF' ); ?>
						</span>
						&nbsp;|&nbsp;
						<?php echo esc_html( WooEvents_Helpers::t( 'Αξιολόγηση:', 'Review:' ) ); ?>
						<span class="wooevents-badge <?php echo $review_on ? 'wooevents-badge--ok' : 'wooevents-badge--muted'; ?>">
							<?php echo esc_html( $review_on ? sprintf( '+%dh', $review_hours ) : 'OFF' ); ?>
						</span>
					</div>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
					<?php wp_nonce_field( 'wooevents_run_scheduler' ); ?>
					<input type="hidden" name="action" value="wooevents_run_scheduler" />
					<button type="submit" class="button button-primary">
						<?php echo esc_html( WooEvents_Helpers::t( 'Εκτέλεση Ελέγχου Τώρα', 'Run Scheduler Now' ) ); ?>
					</button>
				</form>
			</div>
		</div>

		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th style="width:110px;"><?php echo esc_html( WooEvents_Helpers::t( 'Παραγγελία', 'Order' ) ); ?></th>
					<th><?php echo esc_html( WooEvents_Helpers::t( 'Πελάτης', 'Attendee' ) ); ?></th>
					<th><?php echo esc_html( WooEvents_Helpers::t( 'Workshop & Ημερομηνία', 'Workshop & Event Date' ) ); ?></th>
					<th style="width:200px;"><?php echo esc_html( WooEvents_Helpers::t( 'Email Εισιτηρίου', 'Ticket Email' ) ); ?></th>
					<th style="width:220px;"><?php echo esc_html( WooEvents_Helpers::t( 'Υπενθύμιση (1 μέρα πριν)', 'Reminder (1 day before)' ) ); ?></th>
					<th style="width:220px;"><?php echo esc_html( WooEvents_Helpers::t( 'Αξιολόγηση (24 ώρες μετά)', 'Review (24h after)' ) ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $groups ) ) : ?>
					<tr><td colspan="6"><?php echo esc_html( WooEvents_Helpers::t( 'Δεν υπάρχουν κρατήσεις workshop ακόμα.', 'No workshop bookings yet.' ) ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $groups as $g ) :
						$oid = (int) $g['order_id'];
						$pid = (int) $g['product_id'];
						$vid = (int) $g['variation_id'];

						if ( ! array_key_exists( $oid, $orders_cache ) ) {
							$orders_cache[ $oid ] = wc_get_order( $oid );
						}
						$order = $orders_cache[ $oid ];
						if ( ! $order instanceof WC_Order || ! $order->has_status( [ 'processing', 'completed' ] ) ) {
							continue;
						}

						$details    = WooEvents_Helpers::get_event_details( $pid, $vid, (string) $g['variation_label'] );
						$start_dt   = $details['start_dt'];
						$end_dt     = $details['end_dt'];
						$created_dt = $order->get_date_created();
						$created_ts = $created_dt ? $created_dt->getTimestamp() : WooEvents_Helpers::local_mysql_to_timestamp( (string) $g['created_at'] );

						$comp_log = $logs_map[ $oid . ':0:0:completed' ] ?? null;
						$rem_log  = $logs_map[ $oid . ':' . $pid . ':' . $vid . ':reminder' ] ?? null;
						$rev_log  = $logs_map[ $oid . ':' . $pid . ':' . $vid . ':review' ] ?? null;
						$edit_p   = get_edit_post_link( $pid );
						?>
						<tr>
							<td>
								<a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><strong>#<?php echo esc_html( (string) $oid ); ?></strong></a><br />
								<small><?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></small>
								<?php if ( $order->get_meta( '_wooevents_test_order' ) === 'yes' ) : ?>
									<br /><span class="wooevents-badge wooevents-badge--warn">TEST</span>
								<?php endif; ?>
							</td>
							<td>
								<strong><?php echo esc_html( $g['customer_name'] ); ?></strong>
								<?php if ( (int) $g['seats'] > 1 ) : ?>
									<small>(<?php echo esc_html( sprintf( WooEvents_Helpers::t( '%d θέσεις', '%d seats' ), (int) $g['seats'] ) ); ?>)</small>
								<?php endif; ?>
								<br /><small><?php echo esc_html( $g['customer_email'] ); ?></small>
							</td>
							<td>
								<strong><?php echo esc_html( $g['event_title'] ); ?></strong>
								<?php if ( $g['variation_label'] !== '' ) : ?>
									<br /><small><?php echo esc_html( $g['variation_label'] ); ?></small>
								<?php endif; ?>
								<br />
								<?php if ( $start_dt instanceof DateTimeImmutable ) : ?>
									<span class="wooevents-badge wooevents-badge--ok">
										<?php echo esc_html( wp_date( 'd/m/Y H:i', $start_dt->getTimestamp(), $tz ) ); ?>
									</span>
								<?php else : ?>
									<span class="wooevents-badge wooevents-badge--err">
										<?php echo esc_html( WooEvents_Helpers::t( 'Λείπει ημερομηνία', 'Missing event date' ) ); ?>
									</span>
									<?php if ( $edit_p ) : ?>
										<a href="<?php echo esc_url( $edit_p ); ?>" style="font-size:12px;margin-left:4px;"><?php echo esc_html( WooEvents_Helpers::t( 'Ορισμός →', 'Set date →' ) ); ?></a>
									<?php endif; ?>
								<?php endif; ?>
							</td>
							<td>
								<?php self::render_email_status_cell( $oid, 0, 0, 'completed', $comp_log, null, '' ); ?>
							</td>
							<td>
								<?php
								$rem_sched = '';
								$rem_state = 'missing_date';
								if ( $start_dt instanceof DateTimeImmutable ) {
									$start_ts  = $start_dt->getTimestamp();
									$end_ts    = $end_dt instanceof DateTimeImmutable ? $end_dt->getTimestamp() : $start_ts;
									$rem_state = WooEvents_Helpers::evaluate_scheduled_email_window( 'reminder', $start_ts, $end_ts, $created_ts, $now_ts, $reminder_hours );
									$rem_sched = wp_date( 'd/m/Y H:i', $start_ts - ( $reminder_hours * 3600 ), $tz );
								}
								self::render_email_status_cell( $oid, $pid, $vid, 'reminder', $rem_log, $rem_state, $rem_sched );
								?>
							</td>
							<td>
								<?php
								$rev_sched = '';
								$rev_state = 'missing_date';
								if ( $start_dt instanceof DateTimeImmutable ) {
									$start_ts  = $start_dt->getTimestamp();
									$end_ts    = $end_dt instanceof DateTimeImmutable ? $end_dt->getTimestamp() : $start_ts;
									$rev_state = WooEvents_Helpers::evaluate_scheduled_email_window( 'review', $start_ts, $end_ts, $created_ts, $now_ts, $review_hours );
									$rev_sched = wp_date( 'd/m/Y H:i', $end_ts + ( $review_hours * 3600 ), $tz );
								}
								self::render_email_status_cell( $oid, $pid, $vid, 'review', $rev_log, $rev_state, $rev_sched );
								?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	private static function render_email_status_cell(
		int $order_id,
		int $product_id,
		int $variation_id,
		string $email_type,
		?array $log,
		?string $window_state,
		string $scheduled_label
	): void {
		if ( $log !== null && ( $log['status'] ?? '' ) === 'sent' ) {
			echo '<span class="wooevents-badge wooevents-badge--ok">' . esc_html( WooEvents_Helpers::t( 'Στάλθηκε', 'Sent' ) ) . '</span><br />';
			echo '<small>' . esc_html( (string) $log['sent_at'] ) . '</small><br />';
		} elseif ( $log !== null && ( $log['status'] ?? '' ) === 'sending' ) {
			echo '<span class="wooevents-badge wooevents-badge--warn">' . esc_html( WooEvents_Helpers::t( 'Σε αποστολή', 'Sending' ) ) . '</span><br />';
			echo '<small>' . esc_html( (string) $log['sent_at'] ) . '</small><br />';
		} elseif ( $log !== null && ( $log['status'] ?? '' ) === 'failed' ) {
			echo '<span class="wooevents-badge wooevents-badge--err">' . esc_html( WooEvents_Helpers::t( 'Απέτυχε', 'Failed' ) ) . '</span><br />';
			echo '<small>' . esc_html( (string) $log['sent_at'] ) . '</small><br />';
		} elseif ( $email_type === 'completed' ) {
			echo '<span class="wooevents-badge wooevents-badge--muted">' . esc_html( WooEvents_Helpers::t( 'Δεν καταγράφηκε', 'Not logged' ) ) . '</span><br />';
		} elseif ( $window_state === 'missing_date' ) {
			echo '<span class="wooevents-badge wooevents-badge--err">' . esc_html( WooEvents_Helpers::t( 'Χωρίς ημερομηνία', 'No date' ) ) . '</span><br />';
		} elseif ( $window_state === 'due' ) {
			echo '<span class="wooevents-badge wooevents-badge--warn">' . esc_html( WooEvents_Helpers::t( 'Έτοιμο για αποστολή', 'Due now' ) ) . '</span><br />';
		} elseif ( $window_state === 'too_early' ) {
			echo '<span class="wooevents-badge wooevents-badge--muted">' . esc_html( WooEvents_Helpers::t( 'Προγραμματισμένο', 'Scheduled' ) ) . '</span><br />';
			echo '<small>' . esc_html( $scheduled_label ) . '</small><br />';
		} elseif ( $window_state === 'booked_late' ) {
			echo '<span class="wooevents-badge wooevents-badge--muted">' . esc_html( WooEvents_Helpers::t( 'Κράτηση τελευταίας στιγμής', 'Booked inside window' ) ) . '</span><br />';
		} elseif ( $window_state === 'too_late' || $window_state === 'expired' ) {
			echo '<span class="wooevents-badge wooevents-badge--muted">' . esc_html( WooEvents_Helpers::t( 'Παρήλθε', 'Past window' ) ) . '</span><br />';
		}

		$btn_label = ( $log !== null && ( $log['status'] ?? '' ) === 'sent' )
			? WooEvents_Helpers::t( 'Επαναποστολή', 'Resend' )
			: WooEvents_Helpers::t( 'Αποστολή τώρα', 'Send now' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:4px;">
			<?php wp_nonce_field( 'wooevents_send_order_email' ); ?>
			<input type="hidden" name="action" value="wooevents_send_order_email" />
			<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order_id ); ?>" />
			<input type="hidden" name="product_id" value="<?php echo esc_attr( (string) $product_id ); ?>" />
			<input type="hidden" name="variation_id" value="<?php echo esc_attr( (string) $variation_id ); ?>" />
			<input type="hidden" name="email_type" value="<?php echo esc_attr( $email_type ); ?>" />
			<button type="submit" class="button button-small"><?php echo esc_html( $btn_label ); ?></button>
		</form>
		<?php
	}
}
