<?php
/**
 * Customer email layout. Variables are passed in by WooEvents_Emails::build_email().
 */

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( $lang ); ?>">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<title><?php echo esc_html( $subject ); ?></title>
</head>
<body style="margin:0;padding:0;background-color:#f3f2ee;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#18181b;-webkit-font-smoothing:antialiased;">
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f3f2ee;padding:28px 14px;">
		<tr>
			<td align="center">
				<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;width:100%;background-color:#ffffff;border:1px solid #e5e2d9;border-radius:12px;overflow:hidden;">
					<!-- Top Brand Bar -->
					<tr>
						<td style="background-color:<?php echo esc_attr( $top_bar ); ?>;height:6px;line-height:6px;font-size:0;">&nbsp;</td>
					</tr>

					<!-- Header -->
					<tr>
						<td style="padding:28px 32px 16px;text-align:center;">
							<?php if ( $logo_url !== '' ) : ?>
								<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $site_name ); ?>" style="max-height:54px;max-width:220px;height:auto;display:block;margin:0 auto 16px;" />
							<?php else : ?>
								<div style="font-size:15px;font-weight:700;letter-spacing:1.4px;text-transform:uppercase;color:#52525b;margin-bottom:14px;">
									<?php echo esc_html( $site_name ); ?>
								</div>
							<?php endif; ?>

							<?php if ( trim( $badge ) !== '' ) : ?>
								<?php if ( $type === 'update' ) : ?>
									<div style="display:inline-block;padding:5px 14px;border-radius:999px;background-color:#fef3c7;border:1px solid #f59e0b;color:#92400e;font-size:11px;font-weight:700;letter-spacing:1.1px;text-transform:uppercase;margin-bottom:14px;">
										<?php echo esc_html( $badge ); ?>
									</div>
								<?php else : ?>
									<div style="display:inline-block;padding:5px 14px;border-radius:999px;background-color:#f4f3ee;border:1px solid #e2dfd5;color:<?php echo esc_attr( $accent ); ?>;font-size:11px;font-weight:700;letter-spacing:1.1px;text-transform:uppercase;margin-bottom:14px;">
										<?php echo esc_html( $badge ); ?>
									</div>
								<?php endif; ?>
							<?php endif; ?>

							<?php if ( trim( $heading ) !== '' ) : ?>
								<h1 style="margin:0;font-size:24px;line-height:1.3;font-weight:700;color:#18181b;">
									<?php echo esc_html( $heading ); ?>
								</h1>
							<?php endif; ?>
						</td>
					</tr>

					<!-- Intro / Update Message Copy -->
					<?php if ( trim( $intro ) !== '' ) : ?>
						<?php if ( $type === 'update' ) : ?>
						<tr>
							<td style="padding:6px 32px 22px;">
								<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#fffbeb;border:1px solid #fde68a;border-left:4px solid #d97706;border-radius:8px;">
									<tr>
										<td style="padding:18px 22px;font-size:15px;line-height:1.65;color:#18181b;text-align:left;">
											<?php echo nl2br( esc_html( $intro ) ); ?>
										</td>
									</tr>
								</table>
							</td>
						</tr>
						<?php else : ?>
						<tr>
							<td style="padding:4px 32px 22px;font-size:15px;line-height:1.65;color:#3f3f46;text-align:center;">
								<?php echo nl2br( esc_html( $intro ) ); ?>
							</td>
						</tr>
						<?php endif; ?>
					<?php endif; ?>

					<!-- Event Details Cards (Completed, Reminder & Optional Update) -->
					<?php if ( $show_event_card ) : ?>
						<?php foreach ( $ctx['events'] as $ev ) :
							$d = $ev['details'];
							?>
						<tr>
							<td style="padding:0 32px 22px;">
								<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f8f7f3;border:1px solid #e6e3da;border-radius:10px;">
									<tr>
										<td style="padding:20px 22px;">
											<div style="font-size:18px;font-weight:700;color:<?php echo esc_attr( $accent ); ?>;margin:0 0 14px;line-height:1.35;">
												<?php echo esc_html( $d['title'] ); ?>
											</div>

											<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-size:14px;color:#27272a;line-height:1.5;">
												<?php if ( $d['datetime_display'] !== '' ) : ?>
												<tr>
													<td style="padding:5px 0;width:128px;color:#71717a;vertical-align:top;font-size:13px;"><?php echo esc_html( WooEvents_Helpers::t( 'Ημερομηνία & Ώρα', 'Date & Time' ) ); ?></td>
													<td style="padding:5px 0;font-weight:600;color:#18181b;vertical-align:top;"><?php echo esc_html( $d['datetime_display'] ); ?></td>
												</tr>
												<?php endif; ?>

												<?php if ( $d['duration_label'] !== '' ) : ?>
												<tr>
													<td style="padding:5px 0;width:128px;color:#71717a;vertical-align:top;font-size:13px;"><?php echo esc_html( WooEvents_Helpers::t( 'Διάρκεια', 'Duration' ) ); ?></td>
													<td style="padding:5px 0;font-weight:600;color:#18181b;vertical-align:top;"><?php echo esc_html( $d['duration_label'] ); ?></td>
												</tr>
												<?php endif; ?>

												<?php
												$loc = WooEvents_Helpers::format_location_parts( (string) $d['location_name'], (string) $d['location_address'] );
												if ( $show_location && ( $loc['name'] !== '' || $loc['address'] !== '' ) ) :
													?>
												<tr>
													<td style="padding:5px 0;width:128px;color:#71717a;vertical-align:top;font-size:13px;"><?php echo esc_html( WooEvents_Helpers::t( 'Τοποθεσία', 'Location' ) ); ?></td>
													<td style="padding:5px 0;vertical-align:top;">
														<?php if ( $loc['name'] !== '' ) : ?>
															<strong style="color:#18181b;"><?php echo esc_html( $loc['name'] ); ?></strong>
														<?php endif; ?>
														<?php if ( $loc['address'] !== '' ) : ?>
															<?php echo $loc['name'] !== '' ? '<br />' : ''; ?>
															<span style="color:#52525b;"><?php echo esc_html( $loc['address'] ); ?></span>
														<?php endif; ?>
														<?php if ( $d['maps_url'] !== '' ) : ?>
															<br /><a href="<?php echo esc_url( $d['maps_url'] ); ?>" target="_blank" rel="noopener" style="color:<?php echo esc_attr( $accent ); ?>;font-weight:600;text-decoration:underline;font-size:13px;"><?php echo esc_html( WooEvents_Helpers::t( 'Οδηγίες στο Google Maps →', 'Open in Google Maps →' ) ); ?></a>
														<?php endif; ?>
													</td>
												</tr>
												<?php endif; ?>

												<?php if ( $d['instructor'] !== '' ) : ?>
												<tr>
													<td style="padding:5px 0;width:128px;color:#71717a;vertical-align:top;font-size:13px;"><?php echo esc_html( WooEvents_Helpers::t( 'Εισηγητής', 'Instructor' ) ); ?></td>
													<td style="padding:5px 0;font-weight:600;color:#18181b;vertical-align:top;"><?php echo esc_html( $d['instructor'] ); ?></td>
												</tr>
												<?php endif; ?>

												<tr>
													<td style="padding:5px 0;width:128px;color:#71717a;vertical-align:top;font-size:13px;"><?php echo esc_html( WooEvents_Helpers::t( 'Συμμετέχων', 'Attendee' ) ); ?></td>
													<td style="padding:5px 0;font-weight:600;color:#18181b;vertical-align:top;">
														<?php echo esc_html( $ctx['customer_name'] ); ?>
														<?php if ( count( $ev['tickets'] ) > 1 ) : ?>
															<span style="font-weight:500;color:#52525b;">(<?php echo esc_html( sprintf( WooEvents_Helpers::t( '%d θέσεις', '%d seats' ), count( $ev['tickets'] ) ) ); ?>)</span>
														<?php endif; ?>
													</td>
												</tr>
											</table>

											<?php if ( $show_calendar && ( $ev['gcal_url'] !== '' || $ev['ics_url'] !== '' ) ) : ?>
												<div style="margin-top:16px;padding-top:14px;border-top:1px solid #e6e3da;">
													<?php if ( $ev['gcal_url'] !== '' ) : ?>
														<a href="<?php echo esc_url( $ev['gcal_url'] ); ?>" target="_blank" rel="noopener" style="display:inline-block;padding:10px 16px;background-color:<?php echo esc_attr( $accent ); ?>;color:#ffffff;text-decoration:none;border-radius:6px;font-size:13px;font-weight:600;margin-right:8px;margin-bottom:6px;">
															<?php echo esc_html( WooEvents_Helpers::t( '+ Google Calendar', '+ Google Calendar' ) ); ?>
														</a>
													<?php endif; ?>
													<?php if ( $ev['ics_url'] !== '' ) : ?>
														<a href="<?php echo esc_url( $ev['ics_url'] ); ?>" style="display:inline-block;padding:9px 15px;background-color:#ffffff;color:<?php echo esc_attr( $accent ); ?>;border:1px solid <?php echo esc_attr( $accent ); ?>;text-decoration:none;border-radius:6px;font-size:13px;font-weight:600;margin-bottom:6px;">
															<?php echo esc_html( WooEvents_Helpers::t( 'Λήψη .ics (Apple / Outlook)', 'Download .ics (Apple / Outlook)' ) ); ?>
														</a>
													<?php endif; ?>
												</div>
											<?php endif; ?>
										</td>
									</tr>
								</table>
							</td>
						</tr>
						<?php endforeach; ?>
					<?php elseif ( $show_calendar && ! empty( $ctx['events'] ) ) : ?>
						<?php foreach ( $ctx['events'] as $ev ) :
							if ( $ev['gcal_url'] === '' && $ev['ics_url'] === '' ) {
								continue;
							}
							?>
						<tr>
							<td style="padding:0 32px 20px;text-align:center;">
								<?php if ( $ev['gcal_url'] !== '' ) : ?>
									<a href="<?php echo esc_url( $ev['gcal_url'] ); ?>" target="_blank" rel="noopener" style="display:inline-block;padding:10px 16px;background-color:<?php echo esc_attr( $accent ); ?>;color:#ffffff;text-decoration:none;border-radius:6px;font-size:13px;font-weight:600;margin-right:8px;margin-bottom:6px;">
										<?php echo esc_html( WooEvents_Helpers::t( '+ Google Calendar', '+ Google Calendar' ) ); ?>
									</a>
								<?php endif; ?>
								<?php if ( $ev['ics_url'] !== '' ) : ?>
									<a href="<?php echo esc_url( $ev['ics_url'] ); ?>" style="display:inline-block;padding:9px 15px;background-color:#ffffff;color:<?php echo esc_attr( $accent ); ?>;border:1px solid <?php echo esc_attr( $accent ); ?>;text-decoration:none;border-radius:6px;font-size:13px;font-weight:600;margin-bottom:6px;">
										<?php echo esc_html( WooEvents_Helpers::t( 'Λήψη .ics (Apple / Outlook)', 'Download .ics (Apple / Outlook)' ) ); ?>
									</a>
								<?php endif; ?>
							</td>
						</tr>
						<?php endforeach; ?>
					<?php endif; ?>

					<!-- QR Ticket Boarding Passes -->
					<?php if ( $show_qr && ! empty( $ctx['tickets'] ) ) : ?>
					<tr>
						<td style="padding:0 32px 20px;">
							<div style="font-size:13px;font-weight:700;letter-spacing:0.8px;text-transform:uppercase;color:#71717a;margin-bottom:10px;">
								<?php echo esc_html( WooEvents_Helpers::t( 'Το Εισιτήριό σου (QR Check-in)', 'Your Workshop Ticket (QR Check-in)' ) ); ?>
							</div>
							<?php
							$total_tickets = count( $ctx['tickets'] );
							foreach ( $ctx['tickets'] as $idx => $t ) :
								$sig = WooEvents_Helpers::sign_ticket(
									$t['ticket_code'],
									(int) $t['order_id'],
									(int) $t['product_id'],
									(int) $t['variation_id']
								);
								$qr_is_embedded = false;
								if ( ! empty( $ctx['inline_qr'] ) ) {
									$qr_bin         = WooEvents_QR::render_png( WooEvents_Helpers::get_verify_url( $t['ticket_code'], $sig ), 5, 4 );
									$qr_src         = 'data:image/png;base64,' . base64_encode( $qr_bin );
									$qr_is_embedded = true;
								} elseif ( ! empty( $qr_cids[ $t['ticket_code'] ] ) ) {
									$qr_src         = 'cid:' . $qr_cids[ $t['ticket_code'] ];
									$qr_is_embedded = true;
								} else {
									$qr_src = WooEvents_Helpers::get_qr_image_url( $t['ticket_code'], $sig );
								}
								$seat_badge = $total_tickets > 1
									? sprintf( WooEvents_Helpers::t( 'Θέση %d από %d', 'Seat %d of %d' ), $idx + 1, $total_tickets )
									: WooEvents_Helpers::t( '1 Θέση', '1 Seat' );
								?>
								<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1.5px dashed #cfccc2;border-radius:10px;background-color:#ffffff;margin-bottom:12px;">
									<tr>
										<td style="padding:18px 18px 18px 20px;vertical-align:middle;">
											<div style="display:inline-block;padding:3px 9px;background-color:#f4f3ee;color:<?php echo esc_attr( $accent ); ?>;border-radius:4px;font-size:11px;font-weight:700;letter-spacing:0.5px;text-transform:uppercase;margin-bottom:8px;">
												<?php echo esc_html( $seat_badge ); ?>
											</div>
											<div style="font-size:16px;font-weight:700;color:#18181b;margin-bottom:4px;">
												<?php echo esc_html( $t['event_title'] ); ?>
											</div>
											<?php if ( ! empty( $t['variation_label'] ) ) : ?>
												<div style="font-size:13px;color:#52525b;margin-bottom:8px;">
													<?php echo esc_html( $t['variation_label'] ); ?>
												</div>
											<?php endif; ?>
											<div style="font-size:13px;color:#3f3f46;margin-bottom:10px;">
												<?php echo esc_html( $t['customer_name'] ); ?>
											</div>
											<div style="display:inline-block;padding:5px 11px;background-color:#18181b;color:#ffffff;border-radius:4px;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:13px;letter-spacing:0.8px;">
												<?php echo esc_html( $t['ticket_code'] ); ?>
											</div>
											<div style="font-size:12px;color:#71717a;margin-top:8px;">
												<?php echo esc_html( WooEvents_Helpers::t( 'Δείξε αυτό το QR code από το κινητό σου στην είσοδο.', 'Show this QR code on your phone at check-in.' ) ); ?>
											</div>
										</td>
										<td style="padding:14px 16px;width:162px;text-align:center;vertical-align:middle;border-left:1px dashed #e5e2d9;">
											<img src="<?php echo $qr_is_embedded ? esc_attr( $qr_src ) : esc_url( $qr_src ); ?>" width="142" height="142" alt="<?php echo esc_attr( $t['ticket_code'] ); ?>" style="display:block;margin:0 auto;border:1px solid #eceae2;padding:4px;border-radius:6px;background-color:#ffffff;" />
										</td>
									</tr>
								</table>
							<?php endforeach; ?>
						</td>
					</tr>
					<?php endif; ?>

					<!-- Review CTA Block (Review Email) -->
					<?php if ( $type === 'review' ) :
						$review_url   = (string) ( $ctx['primary']['review_url'] ?? home_url( '/' ) );
						$review_label = trim( (string) WooEvents_Settings::get( 'review_button_text', WooEvents_Helpers::t( 'Άφησε την Αξιολόγησή σου ★', 'Leave Your Review ★' ) ) );
						$review_extra = trim( WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'review_extra_note', '' ), $vars ) );
						?>
					<tr>
						<td style="padding:4px 32px 26px;text-align:center;">
							<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto;">
								<tr>
									<td style="background-color:<?php echo esc_attr( $accent ); ?>;border-radius:8px;">
										<a href="<?php echo esc_url( $review_url ); ?>" target="_blank" rel="noopener" style="display:inline-block;padding:15px 30px;font-size:16px;font-weight:700;color:#ffffff;text-decoration:none;letter-spacing:0.2px;">
											<?php echo esc_html( $review_label ); ?>
										</a>
									</td>
								</tr>
							</table>
							<?php if ( $review_extra !== '' ) : ?>
								<p style="margin:18px 0 0;font-size:14px;line-height:1.6;color:#52525b;">
									<?php echo nl2br( esc_html( $review_extra ) ); ?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<?php endif; ?>

					<!-- Rebook CTA Block (Cancelled Order Email) -->
					<?php if ( $type === 'cancelled' ) :
						$rebook_url   = (string) ( $ctx['primary']['event_url'] ?? home_url( '/' ) );
						$rebook_label = trim( (string) WooEvents_Settings::get( 'cancelled_button_text', WooEvents_Helpers::t( 'Κλείσε τη θέση σου →', 'Book your spot →' ) ) );
						$rebook_extra = trim( WooEvents_Helpers::replace_placeholders( (string) WooEvents_Settings::get( 'cancelled_extra_note', '' ), $vars ) );
						?>
					<tr>
						<td style="padding:4px 32px 26px;text-align:center;">
							<?php if ( $rebook_label !== '' ) : ?>
							<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto;">
								<tr>
									<td style="background-color:<?php echo esc_attr( $accent ); ?>;border-radius:8px;">
										<a href="<?php echo esc_url( $rebook_url ); ?>" target="_blank" rel="noopener" style="display:inline-block;padding:15px 30px;font-size:16px;font-weight:700;color:#ffffff;text-decoration:none;letter-spacing:0.2px;">
											<?php echo esc_html( $rebook_label ); ?>
										</a>
									</td>
								</tr>
							</table>
							<?php endif; ?>
							<?php if ( $rebook_extra !== '' ) : ?>
								<p style="margin:18px 0 0;font-size:14px;line-height:1.6;color:#52525b;">
									<?php echo nl2br( esc_html( $rebook_extra ) ); ?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<?php endif; ?>

					<!-- What to Bring / Good to Know -->
					<?php if ( $show_what_to_bring && $what_to_bring_text !== '' ) : ?>
					<tr>
						<td style="padding:0 32px 20px;">
							<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#faf9f6;border-left:4px solid <?php echo esc_attr( $accent ); ?>;border-radius:4px;">
								<tr>
									<td style="padding:14px 18px;">
										<?php if ( trim( $what_to_bring_title ) !== '' ) : ?>
											<div style="font-size:14px;font-weight:700;color:#18181b;margin-bottom:6px;">
												<?php echo esc_html( $what_to_bring_title ); ?>
											</div>
										<?php endif; ?>
										<div style="font-size:14px;line-height:1.6;color:#3f3f46;">
											<?php echo nl2br( esc_html( $what_to_bring_text ) ); ?>
										</div>
									</td>
								</tr>
							</table>
						</td>
					</tr>
					<?php endif; ?>

					<!-- Cancellation Policy -->
					<?php if ( $cancel_policy !== '' ) : ?>
					<tr>
						<td style="padding:0 32px 18px;font-size:12px;line-height:1.55;color:#71717a;">
							<strong><?php echo esc_html( WooEvents_Helpers::t( 'Πολιτική ακύρωσης:', 'Cancellation policy:' ) ); ?></strong>
							<?php echo nl2br( esc_html( $cancel_policy ) ); ?>
						</td>
					</tr>
					<?php endif; ?>

					<!-- Compact Booking Summary (NOT standard WC receipt table) -->
					<?php if ( $show_order_summary ) : ?>
					<tr>
						<td style="padding:0 32px 20px;">
							<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid #eceae2;padding-top:14px;">
								<tr>
									<td style="padding-top:12px;font-size:12px;color:#71717a;">
										<?php
										echo esc_html( sprintf(
											WooEvents_Helpers::t( 'Αρ. Κράτησης #%s', 'Booking #%s' ),
											$ctx['order_number']
										) );
										if ( $ctx['order_total'] !== '' ) {
											echo ' &bull; ' . esc_html( WooEvents_Helpers::t( 'Σύνολο: ', 'Total: ' ) . $ctx['order_total'] );
										}
										if ( $ctx['payment_method'] !== '' ) {
											echo ' &bull; ' . esc_html( $ctx['payment_method'] );
										}
										?>
									</td>
								</tr>
							</table>
						</td>
					</tr>
					<?php endif; ?>

					<!-- Contact Footer -->
					<?php if ( $show_contact ) : ?>
					<tr>
						<td style="background-color:#f8f7f3;border-top:1px solid #e6e3da;padding:20px 32px;text-align:center;font-size:13px;line-height:1.6;color:#52525b;">
							<?php if ( $footer_note !== '' ) : ?>
								<div style="margin-bottom:10px;"><?php echo nl2br( esc_html( $footer_note ) ); ?></div>
							<?php endif; ?>

							<?php
							$contact_parts = [];
							if ( $contact_phone !== '' ) {
								$tel_href        = preg_replace( '/[^0-9+]/', '', $contact_phone );
								$contact_parts[] = '<a href="tel:' . esc_attr( $tel_href ) . '" style="color:' . esc_attr( $accent ) . ';text-decoration:none;font-weight:600;">' . esc_html( $contact_phone ) . '</a>';
							}
							if ( $contact_email !== '' ) {
								$contact_parts[] = '<a href="mailto:' . esc_attr( $contact_email ) . '" style="color:' . esc_attr( $accent ) . ';text-decoration:none;font-weight:600;">' . esc_html( $contact_email ) . '</a>';
							}
							if ( $social_url !== '' ) {
								$slabel          = $social_label !== '' ? $social_label : $social_url;
								$contact_parts[] = '<a href="' . esc_url( $social_url ) . '" target="_blank" rel="noopener" style="color:' . esc_attr( $accent ) . ';text-decoration:none;font-weight:600;">' . esc_html( $slabel ) . '</a>';
							}
							if ( ! empty( $contact_parts ) ) {
								echo '<div style="margin-bottom:8px;">' . implode( ' &nbsp;&bull;&nbsp; ', $contact_parts ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							}
							?>
							<div style="font-size:12px;color:#a1a1aa;">
								&copy; <?php echo esc_html( gmdate( 'Y' ) . ' ' . $site_name ); ?>
							</div>
						</td>
					</tr>
					<?php endif; ?>
				</table>
			</td>
		</tr>
	</table>
</body>
</html>
