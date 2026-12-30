<?php

define( 'ABSPATH', __DIR__ . '/../' );

require_once __DIR__ . '/../includes/class-wooevents-helpers.php';
require_once __DIR__ . '/../includes/class-wooevents-settings.php';
require_once __DIR__ . '/../includes/class-wooevents-qr.php';

function we_assert( bool $cond, string $msg ): void {
	if ( ! $cond ) {
		fwrite( STDERR, "FAIL: {$msg}\n" );
		exit( 1 );
	}
}

// 1. HMAC Sign & Verify
$secret = 'test-secret-key';
$sig    = WooEvents_Helpers::sign_ticket( 'WE-8F3A9C12B4', 101, 42, 77, $secret );
we_assert( strlen( $sig ) === 16, 'Signature must be 16 hex chars' );
we_assert( WooEvents_Helpers::verify_sig( $sig, $sig ), 'Valid signature verifies' );
we_assert( ! WooEvents_Helpers::verify_sig( $sig, str_repeat( '0', 16 ) ), 'Wrong signature fails' );
we_assert( ! WooEvents_Helpers::verify_sig( $sig, 'short' ), 'Short signature fails' );
$sig_other = WooEvents_Helpers::sign_ticket( 'WE-8F3A9C12B4', 101, 42, 78, $secret );
we_assert( ! WooEvents_Helpers::verify_sig( $sig, $sig_other ), 'Modified variation invalidates sig' );

// 2. Availability text (EL & EN)
we_assert( WooEvents_Helpers::format_availability_text( false, true, 0, true ) === 'Εξαντλήθηκαν οι θέσεις', 'EL sold out' );
we_assert( WooEvents_Helpers::format_availability_text( true, true, 1, true ) === 'Μόνο 1 διαθέσιμη θέση!', 'EL 1 spot' );
we_assert( WooEvents_Helpers::format_availability_text( true, true, 2, true ) === 'Μόνο 2 διαθέσιμες θέσεις!', 'EL 2 spots' );
we_assert( WooEvents_Helpers::format_availability_text( true, true, 8, true ) === '8 διαθέσιμες θέσεις', 'EL 8 spots' );
we_assert( WooEvents_Helpers::format_availability_text( true, false, null, true ) === 'Διαθέσιμες θέσεις', 'EL unmanaged' );
we_assert( WooEvents_Helpers::format_availability_text( true, true, 2, false ) === 'Only 2 spots left!', 'EN 2 spots' );
we_assert( WooEvents_Helpers::format_availability_text( false, true, 0, false ) === 'Sold out — no spots left', 'EN sold out' );

// 3. Cart isolation
we_assert( WooEvents_Helpers::can_mix_in_cart( true, false, false ) === true, 'Event into empty cart allowed' );
we_assert( WooEvents_Helpers::can_mix_in_cart( true, true, false ) === true, 'Event into event cart allowed' );
we_assert( WooEvents_Helpers::can_mix_in_cart( true, false, true ) === false, 'Event into normal cart blocked' );
we_assert( WooEvents_Helpers::can_mix_in_cart( false, true, false ) === false, 'Normal into event cart blocked' );
we_assert( WooEvents_Helpers::can_mix_in_cart( false, false, true ) === true, 'Normal into normal cart allowed' );

// 4. Ticket state machine
$base_ticket = [ 'product_id' => 10, 'variation_id' => 25, 'checked_in_at' => null ];
we_assert( WooEvents_Helpers::evaluate_ticket_state( $base_ticket, 'processing', '' )['code'] === 'valid', 'Processing ticket valid' );
we_assert( WooEvents_Helpers::evaluate_ticket_state( $base_ticket, 'completed', '10:25' )['code'] === 'valid', 'Exact event+var matches' );
we_assert( WooEvents_Helpers::evaluate_ticket_state( $base_ticket, 'completed', '10:all' )['code'] === 'valid', 'Product :all matches' );
we_assert( WooEvents_Helpers::evaluate_ticket_state( $base_ticket, 'completed', '10:26' )['code'] === 'wrong_event', 'Wrong variation detected' );
we_assert( WooEvents_Helpers::evaluate_ticket_state( $base_ticket, 'completed', '11:all' )['code'] === 'wrong_event', 'Wrong product detected' );
we_assert( WooEvents_Helpers::evaluate_ticket_state( $base_ticket, 'on-hold', '' )['code'] === 'unpaid', 'On-hold unpaid' );
we_assert( WooEvents_Helpers::evaluate_ticket_state( $base_ticket, 'cancelled', '' )['code'] === 'cancelled', 'Cancelled order' );
we_assert( WooEvents_Helpers::evaluate_ticket_state( $base_ticket, 'refunded', '' )['code'] === 'cancelled', 'Refunded order' );
$checked_ticket = [ 'product_id' => 10, 'variation_id' => 25, 'checked_in_at' => '2026-12-14 19:05:00' ];
we_assert( WooEvents_Helpers::evaluate_ticket_state( $checked_ticket, 'completed', '' )['code'] === 'checked_in', 'Checked in detected' );

// 5. ISO/IEC 18004 Annex I RS vector + Pure-PHP PNG & QR decoder check (V2, V5, V7, V8, V9)
$rs_method = new ReflectionMethod( 'WooEvents_QR', 'rs_encode' );
$rs_ec     = $rs_method->invoke( null, [ 32, 91, 11, 120, 209, 114, 220, 77, 67, 64, 236, 17, 236, 17, 236, 17 ], 10 );
we_assert( $rs_ec === [ 196, 35, 39, 119, 235, 215, 231, 226, 93, 23 ], 'ISO 18004 Annex I RS vector matches' );

function we_decode_qr_from_png( string $png, int $scale, int $margin ): string {
	we_assert( substr( $png, 0, 8 ) === "\x89PNG\r\n\x1a\n", 'PNG magic header valid' );
	$im = imagecreatefromstring( $png );
	we_assert( $im !== false, 'GD parsed PNG stream' );

	$w = imagesx( $im );
	$h = imagesy( $im );
	we_assert( $w === $h && ( $w % $scale ) === 0, 'Square PNG with exact module scale' );

	$total_mod = intdiv( $w, $scale );
	$size      = $total_mod - 2 * $margin;
	we_assert( $size >= 21 && ( ( $size - 17 ) % 4 ) === 0, 'Valid QR module grid dimension' );
	$version = intdiv( $size - 17, 4 );

	$is_dark = static function ( int $px, int $py ) use ( $im ): bool {
		$rgb = imagecolorat( $im, $px, $py );
		$c   = imagecolorsforindex( $im, $rgb );
		$lum = ( $c['red'] * 299 + $c['green'] * 587 + $c['blue'] * 114 ) / 1000;
		return $lum < 128;
	};

	// Verify 4-module white quiet zone around border
	for ( $i = 0; $i < $total_mod; $i++ ) {
		we_assert( ! $is_dark( $i * $scale + intdiv( $scale, 2 ), intdiv( $scale, 2 ) ), 'Top quiet zone white' );
		we_assert( ! $is_dark( $i * $scale + intdiv( $scale, 2 ), ( $total_mod - 1 ) * $scale + intdiv( $scale, 2 ) ), 'Bottom quiet zone white' );
		we_assert( ! $is_dark( intdiv( $scale, 2 ), $i * $scale + intdiv( $scale, 2 ) ), 'Left quiet zone white' );
		we_assert( ! $is_dark( ( $total_mod - 1 ) * $scale + intdiv( $scale, 2 ), $i * $scale + intdiv( $scale, 2 ) ), 'Right quiet zone white' );
	}

	$grid = [];
	for ( $r = 0; $r < $size; $r++ ) {
		for ( $c = 0; $c < $size; $c++ ) {
			$px              = ( $c + $margin ) * $scale + intdiv( $scale, 2 );
			$py              = ( $r + $margin ) * $scale + intdiv( $scale, 2 );
			$grid[ $r ][ $c ] = $is_dark( $px, $py );
		}
	}

	// Verify finders, timing patterns, dark module
	foreach ( [ [ 0, 0 ], [ 0, $size - 7 ], [ $size - 7, 0 ] ] as $pos ) {
		for ( $dr = 0; $dr < 7; $dr++ ) {
			for ( $dc = 0; $dc < 7; $dc++ ) {
				$exp = ( $dr === 0 || $dr === 6 || $dc === 0 || $dc === 6 || ( $dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4 ) );
				we_assert( $grid[ $pos[0] + $dr ][ $pos[1] + $dc ] === $exp, 'Finder pattern intact' );
			}
		}
	}
	for ( $i = 8; $i < $size - 8; $i++ ) {
		we_assert( $grid[6][ $i ] === ( ( $i % 2 ) === 0 ), 'Horizontal timing intact' );
		we_assert( $grid[ $i ][6] === ( ( $i % 2 ) === 0 ), 'Vertical timing intact' );
	}
	we_assert( $grid[ $size - 8 ][8] === true, 'Dark module intact' );

	// Verify V7-V9 version info blocks
	if ( $version >= 7 ) {
		$v1 = 0;
		$v2 = 0;
		for ( $i = 0; $i < 18; $i++ ) {
			$a = $size - 11 + ( $i % 3 );
			$b = intdiv( $i, 3 );
			if ( $grid[ $a ][ $b ] ) {
				$v1 |= ( 1 << $i );
			}
			if ( $grid[ $b ][ $a ] ) {
				$v2 |= ( 1 << $i );
			}
		}
		we_assert( $v1 === $v2, 'Version info copies match' );
		we_assert( ( $v1 >> 12 ) === $version, 'Version info encodes expected version' );
		$rem = $v1;
		for ( $i = 17; $i >= 12; $i-- ) {
			if ( ( $rem >> $i ) & 1 ) {
				$rem ^= ( 0x1F25 << ( $i - 12 ) );
			}
		}
		we_assert( $rem === 0, 'Version info BCH(18,6) checksum valid' );
	}

	// Read & verify both format info copies
	$coords1 = [
		[ 0, 8 ], [ 1, 8 ], [ 2, 8 ], [ 3, 8 ], [ 4, 8 ], [ 5, 8 ], [ 7, 8 ], [ 8, 8 ],
		[ 8, 7 ], [ 8, 5 ], [ 8, 4 ], [ 8, 3 ], [ 8, 2 ], [ 8, 1 ], [ 8, 0 ],
	];
	$fmt1 = 0;
	$fmt2 = 0;
	for ( $i = 0; $i < 15; $i++ ) {
		if ( $grid[ $coords1[ $i ][0] ][ $coords1[ $i ][1] ] ) {
			$fmt1 |= ( 1 << $i );
		}
		$bit2 = ( $i < 8 ) ? $grid[8][ $size - 1 - $i ] : $grid[ $size - 15 + $i ][8];
		if ( $bit2 ) {
			$fmt2 |= ( 1 << $i );
		}
	}
	we_assert( $fmt1 === $fmt2, 'Format info copies match' );
	$raw_fmt = $fmt1 ^ 0x5412;
	$f_rem   = $raw_fmt;
	for ( $i = 14; $i >= 10; $i-- ) {
		if ( ( $f_rem >> $i ) & 1 ) {
			$f_rem ^= ( 0x537 << ( $i - 10 ) );
		}
	}
	we_assert( $f_rem === 0, 'Format info BCH(15,5) checksum valid' );
	$ec_bits = ( $raw_fmt >> 13 ) & 0x3;
	$mask    = ( $raw_fmt >> 10 ) & 0x7;
	we_assert( $ec_bits === 0, 'EC level M (00) verified' );

	// Build reserved map matching version geometry
	$align_map = [
		1 => [],
		2 => [ 6, 18 ],
		3 => [ 6, 22 ],
		4 => [ 6, 26 ],
		5 => [ 6, 30 ],
		6 => [ 6, 34 ],
		7 => [ 6, 22, 38 ],
		8 => [ 6, 24, 42 ],
		9 => [ 6, 26, 46 ],
	];
	$blocks_map = [
		1 => [ [ 1, 16, 10 ] ],
		2 => [ [ 1, 28, 16 ] ],
		3 => [ [ 1, 44, 26 ] ],
		4 => [ [ 2, 32, 18 ] ],
		5 => [ [ 2, 43, 24 ] ],
		6 => [ [ 4, 27, 16 ] ],
		7 => [ [ 4, 31, 18 ] ],
		8 => [ [ 2, 38, 22 ], [ 2, 39, 22 ] ],
		9 => [ [ 3, 36, 22 ], [ 2, 37, 22 ] ],
	];

	$reserved = array_fill( 0, $size, array_fill( 0, $size, false ) );
	for ( $r = 0; $r < 9; $r++ ) {
		for ( $c = 0; $c < 9; $c++ ) {
			$reserved[ $r ][ $c ] = true;
		}
	}
	for ( $r = 0; $r < 9; $r++ ) {
		for ( $c = $size - 8; $c < $size; $c++ ) {
			$reserved[ $r ][ $c ] = true;
		}
	}
	for ( $r = $size - 8; $r < $size; $r++ ) {
		for ( $c = 0; $c < 9; $c++ ) {
			$reserved[ $r ][ $c ] = true;
		}
	}
	for ( $i = 8; $i < $size - 8; $i++ ) {
		$reserved[6][ $i ] = true;
		$reserved[ $i ][6] = true;
	}
	foreach ( $align_map[ $version ] as $ar ) {
		foreach ( $align_map[ $version ] as $ac ) {
			if ( ( $ar <= 8 && $ac <= 8 ) || ( $ar <= 8 && $ac >= $size - 9 ) || ( $ar >= $size - 9 && $ac <= 8 ) ) {
				continue;
			}
			for ( $dr = -2; $dr <= 2; $dr++ ) {
				for ( $dc = -2; $dc <= 2; $dc++ ) {
					$reserved[ $ar + $dr ][ $ac + $dc ] = true;
				}
			}
		}
	}
	if ( $version >= 7 ) {
		for ( $i = 0; $i < 18; $i++ ) {
			$a                     = $size - 11 + ( $i % 3 );
			$b                     = intdiv( $i, 3 );
			$reserved[ $a ][ $b ] = true;
			$reserved[ $b ][ $a ] = true;
		}
	}

	// Read zigzag bits & unmask
	$bits = [];
	$up   = true;
	for ( $col = $size - 1; $col > 0; $col -= 2 ) {
		if ( $col === 6 ) {
			$col--;
		}
		for ( $step = 0; $step < $size; $step++ ) {
			$r = $up ? ( $size - 1 - $step ) : $step;
			for ( $dx = 0; $dx < 2; $dx++ ) {
				$c = $col - $dx;
				if ( $reserved[ $r ][ $c ] ) {
					continue;
				}
				$flip = false;
				switch ( $mask ) {
					case 0: $flip = ( ( $r + $c ) % 2 ) === 0; break;
					case 1: $flip = ( $r % 2 ) === 0; break;
					case 2: $flip = ( $c % 3 ) === 0; break;
					case 3: $flip = ( ( $r + $c ) % 3 ) === 0; break;
					case 4: $flip = ( ( intdiv( $r, 2 ) + intdiv( $c, 3 ) ) % 2 ) === 0; break;
					case 5: $flip = ( ( ( $r * $c ) % 2 ) + ( ( $r * $c ) % 3 ) ) === 0; break;
					case 6: $flip = ( ( ( ( $r * $c ) % 2 ) + ( ( $r * $c ) % 3 ) ) % 2 ) === 0; break;
					case 7: $flip = ( ( ( ( $r + $c ) % 2 ) + ( ( $r * $c ) % 3 ) ) % 2 ) === 0; break;
				}
				$bits[] = ( $grid[ $r ][ $c ] xor $flip ) ? 1 : 0;
			}
		}
		$up = ! $up;
	}

	$cw_count = intdiv( count( $bits ), 8 );
	$stream   = [];
	for ( $i = 0; $i < $cw_count; $i++ ) {
		$val = 0;
		for ( $j = 0; $j < 8; $j++ ) {
			$val = ( $val << 1 ) | $bits[ $i * 8 + $j ];
		}
		$stream[] = $val;
	}

	// De-interleave blocks & verify RS syndromes == 0
	$blocks_def  = $blocks_map[ $version ];
	$data_blocks = [];
	$ec_blocks   = [];
	$max_data    = 0;
	$ec_len      = $blocks_def[0][2];

	foreach ( $blocks_def as $grp ) {
		for ( $b = 0; $b < $grp[0]; $b++ ) {
			$data_blocks[] = array_fill( 0, $grp[1], 0 );
			$ec_blocks[]   = array_fill( 0, $grp[2], 0 );
			if ( $grp[1] > $max_data ) {
				$max_data = $grp[1];
			}
		}
	}

	$idx = 0;
	for ( $i = 0; $i < $max_data; $i++ ) {
		foreach ( $data_blocks as $bi => $blk ) {
			if ( $i < count( $blk ) ) {
				$data_blocks[ $bi ][ $i ] = $stream[ $idx++ ];
			}
		}
	}
	for ( $i = 0; $i < $ec_len; $i++ ) {
		foreach ( $ec_blocks as $bi => $blk ) {
			$ec_blocks[ $bi ][ $i ] = $stream[ $idx++ ];
		}
	}

	// GF(256) syndrome check for every block
	$gf_exp = array_fill( 0, 512, 0 );
	$gf_log = array_fill( 0, 256, 0 );
	$x      = 1;
	for ( $i = 0; $i < 255; $i++ ) {
		$gf_exp[ $i ] = $x;
		$gf_log[ $x ] = $i;
		$x          <<= 1;
		if ( $x & 0x100 ) {
			$x ^= 0x11D;
		}
	}
	for ( $i = 255; $i < 512; $i++ ) {
		$gf_exp[ $i ] = $gf_exp[ $i - 255 ];
	}

	$all_data = [];
	foreach ( $data_blocks as $bi => $dblk ) {
		$full = array_merge( $dblk, $ec_blocks[ $bi ] );
		for ( $root = 0; $root < $ec_len; $root++ ) {
			$alpha = $gf_exp[ $root ];
			$eval  = 0;
			foreach ( $full as $coeff ) {
				if ( $eval !== 0 ) {
					$eval = $gf_exp[ $gf_log[ $eval ] + $gf_log[ $alpha ] ];
				}
				$eval ^= $coeff;
			}
			we_assert( $eval === 0, "RS syndrome non-zero at block {$bi} root {$root}" );
		}
		$all_data = array_merge( $all_data, $dblk );
	}

	// Decode Byte mode payload
	$dbits = [];
	foreach ( $all_data as $b ) {
		for ( $k = 7; $k >= 0; $k-- ) {
			$dbits[] = ( $b >> $k ) & 1;
		}
	}
	$read_bits = static function ( int $offset, int $count ) use ( $dbits ): int {
		$v = 0;
		for ( $i = 0; $i < $count; $i++ ) {
			$v = ( $v << 1 ) | $dbits[ $offset + $i ];
		}
		return $v;
	};

	$mode = $read_bits( 0, 4 );
	we_assert( $mode === 0b0100, 'Byte mode indicator 0100' );
	$len = $read_bits( 4, 8 );
	$out = '';
	for ( $i = 0; $i < $len; $i++ ) {
		$out .= chr( $read_bits( 12 + $i * 8, 8 ) );
	}
	return $out;
}

$payloads = [
	'v2' => 'https://a.gr/?w=1',
	'v5' => 'https://airplants.gr/?we_verify=WE-8F3A9C12B4&sig=' . $sig,
	'v7' => 'https://staging.airplants-workshops.example.gr/shop/?we_verify=WE-ABCDEF1234&sig=fedcba9876543210&ref=email',
	'v8' => 'https://staging.airplants-workshops.example.gr/workshops/christmas/?we_verify=WE-ABCDEF1234&sig=fedcba9876543210&channel=email&seat=01',
	'v9' => 'https://staging.airplants-workshops.example.gr/workshops/christmas-terrarium-diy/?we_verify=WE-ABCDEF1234&sig=fedcba9876543210&channel=woocommerce-email&seat=01',
];

foreach ( $payloads as $tag => $text ) {
	$matrix = WooEvents_QR::encode_matrix( $text );
	$bins   = [
		'gd'   => WooEvents_QR::render_png_gd( $matrix, 6, 4 ),
		'pure' => WooEvents_QR::render_png_pure( $matrix, 6, 4 ),
	];

	foreach ( $bins as $enc => $png ) {
		$decoded = we_decode_qr_from_png( $png, 6, 4 );
		we_assert( $decoded === $text, "Decoded QR mismatch for {$tag}-{$enc}: got '{$decoded}'" );
	}
}

// 6. Settings defaults & sanitization
$defaults = WooEvents_Settings::defaults();
we_assert( $defaults['simplify_checkout'] === 'yes', 'Simplified checkout defaults to yes' );
we_assert( $defaults['disabled_gateways'] === [ 'bacs' ], 'Bank transfer (bacs) disabled by default' );
we_assert( $defaults['test_mode'] === 'no', 'Test mode defaults to off' );
we_assert( $defaults['custom_completed_email'] === 'yes', 'Custom completed email defaults to yes' );
we_assert( $defaults['reminder_enabled'] === 'yes' && (int) $defaults['reminder_hours_before'] === 24, 'Reminder defaults to 24h before' );
we_assert( $defaults['review_enabled'] === 'yes' && (int) $defaults['review_hours_after'] === 24, 'Review email defaults to 24h after' );
we_assert( $defaults['cancelled_enabled'] === 'yes', 'Cancelled order recovery email defaults to enabled' );
we_assert( strpos( $defaults['cancelled_subject'], 'Η θέση σου στο workshop σε περιμένει' ) !== false, 'Greek cancelled subject uses requested phrasing' );
we_assert( strpos( $defaults['reminder_subject'], 'Αύριο δημιουργούμε μαζί' ) !== false, 'Greek reminder subject uses requested phrasing' );

$san_email = WooEvents_Settings::sanitize_email_settings( [
	'cancelled_enabled'     => '1',
	'cancelled_subject'     => "Test Cancelled\nInjected",
	'cancelled_button_text' => 'Κλείσε ξανά',
] );
we_assert( $san_email['cancelled_enabled'] === 'yes' && strpos( $san_email['cancelled_subject'], "\n" ) === false, 'Cancelled email settings sanitized cleanly' );

$san_gen = WooEvents_Settings::sanitize_general_settings( [
	'simplify_checkout'  => '1',
	'single_event_only'  => '1',
	'disabled_gateways'  => [ 'bacs', 'cod', 'wooevents_test', 'bacs' ],
	'test_mode'          => '1',
	'brand_accent_color' => 'not-a-color',
	'default_duration_min' => 99999,
] );
we_assert( $san_gen['disabled_gateways'] === [ 'bacs', 'cod' ], 'Test gateway stripped and gateways deduped' );
we_assert( $san_gen['brand_accent_color'] === '#2D4A3E', 'Invalid accent color falls back safely' );
we_assert( $san_gen['default_duration_min'] === 1440, 'Duration clamped to max 1440 min' );
we_assert( $san_gen['single_event_only'] === 'yes', 'Single event toggle saved' );

// 7. Exclusive cart evaluation (non-event isolation + optional single-workshop mode)
$cart_regular = [ [ 'is_event' => false, 'product_id' => 50, 'variation_id' => 0 ] ];
$cart_event_a = [ [ 'is_event' => true, 'product_id' => 10, 'variation_id' => 101 ] ];

we_assert( WooEvents_Helpers::evaluate_cart_addition( true, 10, 101, [], true )['allowed'] === true, 'Event into empty cart allowed' );
we_assert( WooEvents_Helpers::evaluate_cart_addition( true, 10, 101, $cart_regular, false )['reason'] === 'mixed_cart', 'Event into regular cart blocked' );
we_assert( WooEvents_Helpers::evaluate_cart_addition( false, 50, 0, $cart_event_a, false )['reason'] === 'mixed_cart', 'Regular into event cart blocked' );
we_assert( WooEvents_Helpers::evaluate_cart_addition( true, 10, 101, $cart_event_a, true )['allowed'] === true, 'Multiple seats for same workshop/date allowed in strict mode' );
we_assert( WooEvents_Helpers::evaluate_cart_addition( true, 10, 102, $cart_event_a, true )['reason'] === 'different_event', 'Different date blocked in strict single-event mode' );
we_assert( WooEvents_Helpers::evaluate_cart_addition( true, 11, 0, $cart_event_a, true )['reason'] === 'different_event', 'Different workshop blocked in strict single-event mode' );
we_assert( WooEvents_Helpers::evaluate_cart_addition( true, 11, 0, $cart_event_a, false )['allowed'] === true, 'Different workshop allowed when strict mode off' );

// 8. Simplified checkout fields (only First Name, Last Name, Phone, Email)
$full_checkout = [
	'billing'  => [
		'billing_first_name' => [ 'label' => 'First name', 'required' => true ],
		'billing_last_name'  => [ 'label' => 'Last name', 'required' => true ],
		'billing_company'    => [ 'label' => 'Company', 'required' => false ],
		'billing_country'    => [ 'label' => 'Country', 'required' => true ],
		'billing_address_1'  => [ 'label' => 'Address', 'required' => true ],
		'billing_city'       => [ 'label' => 'City', 'required' => true ],
		'billing_state'      => [ 'label' => 'State', 'required' => true ],
		'billing_postcode'   => [ 'label' => 'Postcode', 'required' => true ],
		'billing_phone'      => [ 'label' => 'Phone', 'required' => false ],
		'billing_email'      => [ 'label' => 'Email', 'required' => true ],
	],
	'shipping' => [ 'shipping_address_1' => [ 'label' => 'Ship' ] ],
	'order'    => [ 'order_comments' => [ 'label' => 'Notes' ] ],
];
$simple = WooEvents_Helpers::simplify_checkout_fields_array( $full_checkout );
we_assert( array_keys( $simple['billing'] ) === [ 'billing_first_name', 'billing_last_name', 'billing_phone', 'billing_email' ], 'Simplified checkout keeps only name, phone, email' );
we_assert( $simple['billing']['billing_phone']['required'] === true, 'Phone forced required on simplified checkout' );
we_assert( $simple['billing']['billing_email']['autocomplete'] === 'email', 'Email autocomplete attribute set' );
we_assert( $simple['shipping'] === [] && $simple['order'] === [], 'Shipping and order notes removed' );

// 8b. Billing country fallback resolver for simplified checkout (WC 11.3+ requires valid allowed billing_country)
$allowed_gr_cy = [ 'GR' => 'Greece', 'CY' => 'Cyprus' ];
we_assert( WooEvents_Helpers::resolve_fallback_billing_country( '', 'GR', $allowed_gr_cy ) === 'GR', 'Empty billing country falls back to store base country' );
we_assert( WooEvents_Helpers::resolve_fallback_billing_country( 'cy', 'GR', $allowed_gr_cy ) === 'CY', 'Valid allowed billing country is preserved and normalized' );
we_assert( WooEvents_Helpers::resolve_fallback_billing_country( 'US', 'GR', $allowed_gr_cy ) === 'GR', 'Disallowed billing country falls back to allowed base country' );
we_assert( WooEvents_Helpers::resolve_fallback_billing_country( 'XX', 'GR', $allowed_gr_cy ) === 'GR', 'Invalid country code falls back to allowed base country' );
we_assert( WooEvents_Helpers::resolve_fallback_billing_country( '', 'US', $allowed_gr_cy ) === 'GR', 'Disallowed base country falls back to first allowed country' );
we_assert( WooEvents_Helpers::resolve_fallback_billing_country( '', 'GR', [] ) === 'GR', 'Empty allowed countries list still falls back to base country' );

// 9. Payment gateway filtering (BACS disabled + Admin-only Test Mode)
$all_gws = [ 'bacs' => 'Bank', 'viva' => 'Viva', 'cod' => 'COD', 'wooevents_test' => 'Test' ];
$cust_event = WooEvents_Helpers::filter_payment_gateways_array( $all_gws, true, [ 'bacs' ], true, false, false );
we_assert( ! isset( $cust_event['bacs'] ) && ! isset( $cust_event['wooevents_test'] ) && isset( $cust_event['viva'] ), 'Customer on event sees card only, no BACS, no Test' );

$admin_event_test = WooEvents_Helpers::filter_payment_gateways_array( $all_gws, true, [ 'bacs' ], true, true, false );
we_assert( ! isset( $admin_event_test['bacs'] ) && isset( $admin_event_test['wooevents_test'] ) && isset( $admin_event_test['viva'] ), 'Admin in Test Mode sees Test gateway, still no BACS' );

$admin_event_bacs = WooEvents_Helpers::filter_payment_gateways_array( $all_gws, true, [ 'bacs' ], true, true, true );
we_assert( isset( $admin_event_bacs['bacs'] ) && isset( $admin_event_bacs['wooevents_test'] ), 'Admin with allow_bacs sees both Test and BACS' );

$admin_regular = WooEvents_Helpers::filter_payment_gateways_array( $all_gws, false, [ 'bacs' ], true, true, false );
we_assert( isset( $admin_regular['bacs'] ) && ! isset( $admin_regular['wooevents_test'] ), 'Regular products keep BACS and hide Test gateway' );

// 10. Event datetime resolution & fallback label parsing
$tz = new DateTimeZone( 'Europe/Athens' );
$dt_meta = WooEvents_Helpers::resolve_event_datetime( '2026-12-22', '18:30', '', $tz );
we_assert( $dt_meta !== null && $dt_meta->format( 'Y-m-d H:i' ) === '2026-12-22 18:30', 'Structured date & time resolved' );

$dt_gr = WooEvents_Helpers::parse_event_datetime_from_text( 'Ημερομηνία: 22/12/2026 • Ώρα: 18:00', $tz );
we_assert( $dt_gr !== null && $dt_gr->format( 'Y-m-d H:i' ) === '2026-12-22 18:00', 'Greek DD/MM/YYYY + HH:MM parsed' );

$dt_iso = WooEvents_Helpers::parse_event_datetime_from_text( 'Session 2026-12-25 11:15', $tz );
we_assert( $dt_iso !== null && $dt_iso->format( 'Y-m-d H:i' ) === '2026-12-25 11:15', 'ISO YYYY-MM-DD + HH:MM parsed' );

we_assert( WooEvents_Helpers::parse_event_datetime_from_text( '31/02/2026 18:00', $tz ) === null, 'Invalid calendar date rejected' );
we_assert( WooEvents_Helpers::parse_event_datetime_from_text( 'Morning Group', $tz ) === null, 'Non-date label returns null' );

// 11. Scheduled email window evaluator (24h before reminder & 24h after review)
$start_ts = ( new DateTimeImmutable( '2026-12-25 18:00:00', $tz ) )->getTimestamp();
$end_ts   = $start_ts + 7200; // 2 hours duration (ends 20:00)
$booked_early = $start_ts - ( 5 * 86400 );
$booked_late  = $start_ts - ( 10 * 3600 );

we_assert( WooEvents_Helpers::evaluate_scheduled_email_window( 'reminder', $start_ts, $end_ts, $booked_early, $start_ts - ( 30 * 3600 ), 24 ) === 'too_early', 'Reminder 30h before is too_early' );
we_assert( WooEvents_Helpers::evaluate_scheduled_email_window( 'reminder', $start_ts, $end_ts, $booked_early, $start_ts - ( 23 * 3600 ), 24 ) === 'due', 'Reminder 23h before is due' );
we_assert( WooEvents_Helpers::evaluate_scheduled_email_window( 'reminder', $start_ts, $end_ts, $booked_late, $start_ts - ( 8 * 3600 ), 24 ) === 'booked_late', 'Late booking inside 24h window skips duplicate reminder' );
we_assert( WooEvents_Helpers::evaluate_scheduled_email_window( 'reminder', $start_ts, $end_ts, $booked_early, $start_ts + 60, 24 ) === 'too_late', 'Reminder after start is too_late' );

we_assert( WooEvents_Helpers::evaluate_scheduled_email_window( 'review', $start_ts, $end_ts, $booked_early, $end_ts + ( 12 * 3600 ), 24 ) === 'too_early', 'Review 12h after end is too_early' );
we_assert( WooEvents_Helpers::evaluate_scheduled_email_window( 'review', $start_ts, $end_ts, $booked_early, $end_ts + ( 25 * 3600 ), 24 ) === 'due', 'Review 25h after end is due' );
we_assert( WooEvents_Helpers::evaluate_scheduled_email_window( 'review', $start_ts, $end_ts, $booked_early, $end_ts + ( 10 * 86400 ), 24 ) === 'expired', 'Old historical event (>7d past trigger) is expired' );

// 12. Placeholders, Google Calendar URL & RFC 5545 ICS builder
$replaced = WooEvents_Helpers::replace_placeholders( 'Αύριο δημιουργούμε μαζί στο {event_name}!', [ '{event_name}' => 'Christmas Terrarium' ] );
we_assert( $replaced === 'Αύριο δημιουργούμε μαζί στο Christmas Terrarium!', 'Placeholder replacement works' );

$cal_details = [
	'title'            => 'Christmas Terrarium',
	'start_dt'         => new DateTimeImmutable( '2026-12-25 18:00:00', $tz ),
	'end_dt'           => new DateTimeImmutable( '2026-12-25 20:00:00', $tz ),
	'location_name'    => 'Airplants Studio',
	'location_address' => 'Ermou 45, Athens',
	'maps_url'         => 'https://maps.google.com/?q=Athens',
	'variation_label'  => '25/12/2026 • 18:00',
	'extra_info'       => 'All materials included.',
];
$gcal = WooEvents_Helpers::build_google_calendar_url( $cal_details );
we_assert( strpos( $gcal, 'https://calendar.google.com/calendar/render?' ) === 0 && strpos( $gcal, 'Christmas%20Terrarium' ) !== false && strpos( $gcal, '20261225T160000Z%2F20261225T180000Z' ) !== false, 'Google Calendar UTC dates & params encoded' );

$ics = WooEvents_Helpers::build_ics_content( $cal_details, 'WE-TEST123456', 'Ticket WE-TEST123456' );
we_assert( strpos( $ics, "BEGIN:VCALENDAR\r\n" ) === 0, 'ICS starts with VCALENDAR' );
we_assert( strpos( $ics, 'DTSTART:20261225T160000Z' ) !== false && strpos( $ics, 'DTEND:20261225T180000Z' ) !== false, 'ICS encodes UTC DTSTART/DTEND' );
we_assert( strpos( $ics, 'BEGIN:VALARM' ) !== false && strpos( $ics, 'TRIGGER:-P1D' ) !== false, 'ICS contains 1-day alarm' );
we_assert( strpos( $ics, 'SUMMARY:Christmas Terrarium' ) !== false, 'ICS contains summary' );

// 13. Event update recipient collection, deduplication & validation
$ticket_rows = [
	// Maria bought 2 seats in order 101 + 1 seat in order 102 (uppercase email variant)
	[ 'order_id' => 101, 'product_id' => 50, 'variation_id' => 501, 'ticket_code' => 'WE-AAAA000001', 'customer_name' => 'Maria P', 'customer_email' => 'old@example.com', 'variation_label' => '25/12/2026 18:00' ],
	[ 'order_id' => 101, 'product_id' => 50, 'variation_id' => 501, 'ticket_code' => 'WE-AAAA000002', 'customer_name' => 'Maria P', 'customer_email' => 'old@example.com', 'variation_label' => '25/12/2026 18:00' ],
	[ 'order_id' => 102, 'product_id' => 50, 'variation_id' => 502, 'ticket_code' => 'WE-AAAA000003', 'customer_name' => 'Maria P', 'customer_email' => 'MARIA@example.com', 'variation_label' => '26/12/2026 18:00' ],
	// Nikos has an on-hold order
	[ 'order_id' => 103, 'product_id' => 50, 'variation_id' => 501, 'ticket_code' => 'WE-BBBB000001', 'customer_name' => 'Nikos K', 'customer_email' => 'nikos@example.com', 'variation_label' => '25/12/2026 18:00' ],
	// Cancelled order must never be included
	[ 'order_id' => 104, 'product_id' => 50, 'variation_id' => 501, 'ticket_code' => 'WE-CCCC000001', 'customer_name' => 'Elena C', 'customer_email' => 'elena@example.com', 'variation_label' => '25/12/2026 18:00' ],
	// Test order
	[ 'order_id' => 105, 'product_id' => 50, 'variation_id' => 501, 'ticket_code' => 'WE-DDDD000001', 'customer_name' => 'Admin Test', 'customer_email' => 'admin@example.com', 'variation_label' => '25/12/2026 18:00' ],
	// Invalid email skipped
	[ 'order_id' => 106, 'product_id' => 50, 'variation_id' => 501, 'ticket_code' => 'WE-EEEE000001', 'customer_name' => 'Bad Mail', 'customer_email' => 'not-an-email', 'variation_label' => '25/12/2026 18:00' ],
];
$order_map = [
	101 => [ 'status' => 'completed',  'email' => 'maria@example.com', 'first_name' => 'Maria', 'full_name' => 'Maria Papadopoulou', 'order_number' => '101', 'is_test' => false ],
	102 => [ 'status' => 'processing', 'email' => 'MARIA@example.com', 'first_name' => 'Maria', 'full_name' => 'Maria Papadopoulou', 'order_number' => '102', 'is_test' => false ],
	103 => [ 'status' => 'on-hold',    'email' => 'nikos@example.com', 'first_name' => 'Nikos', 'full_name' => 'Nikos K', 'order_number' => '103', 'is_test' => false ],
	104 => [ 'status' => 'cancelled',  'email' => 'elena@example.com', 'first_name' => 'Elena', 'full_name' => 'Elena C', 'order_number' => '104', 'is_test' => false ],
	105 => [ 'status' => 'completed',  'email' => 'admin@example.com', 'first_name' => 'Admin', 'full_name' => 'Admin Test', 'order_number' => '105', 'is_test' => true ],
	106 => [ 'status' => 'completed',  'email' => 'not-an-email',      'first_name' => 'Bad',   'full_name' => 'Bad Mail', 'order_number' => '106', 'is_test' => false ],
];

// Default: paid only (processing + completed), test orders included
$rec_default = WooEvents_Helpers::collect_event_recipients_from_rows( $ticket_rows, $order_map, [ 'processing', 'completed' ], false );
we_assert( count( $rec_default ) === 2, 'Paid recipients deduped to 2 (Maria + Admin Test)' );
we_assert( $rec_default[0]['email'] === 'maria@example.com', 'Live order email overrides stale ticket email' );
we_assert( $rec_default[0]['seats_count'] === 3 && count( $rec_default[0]['tickets'] ) === 3, 'Maria seats aggregated across orders and case-insensitive email' );
we_assert( $rec_default[0]['order_ids'] === [ 101, 102 ], 'Maria order IDs deduplicated' );
we_assert( $rec_default[1]['email'] === 'admin@example.com' && $rec_default[1]['is_test'] === true, 'Test order recipient flagged is_test' );

// Exclude test orders
$rec_no_test = WooEvents_Helpers::collect_event_recipients_from_rows( $ticket_rows, $order_map, [ 'processing', 'completed' ], true );
we_assert( count( $rec_no_test ) === 1 && $rec_no_test[0]['email'] === 'maria@example.com', 'Exclude test orders removes test-only recipient' );

// Include on-hold orders
$rec_on_hold = WooEvents_Helpers::collect_event_recipients_from_rows( $ticket_rows, $order_map, [ 'processing', 'completed', 'on-hold' ], true );
we_assert( count( $rec_on_hold ) === 2 && $rec_on_hold[1]['email'] === 'nikos@example.com', 'Include on-hold adds Nikos while still excluding cancelled/invalid/test' );

// Update payload validation
$val_empty = WooEvents_Helpers::validate_event_update_payload( 0, '   ', '' );
we_assert( $val_empty['ok'] === false && $val_empty['errors'] === [ 'missing_event', 'missing_subject', 'missing_message' ], 'Empty payload reports all 3 errors' );
$val_ok = WooEvents_Helpers::validate_event_update_payload( 50, 'Important change', 'We start 30 minutes later.' );
we_assert( $val_ok['ok'] === true && $val_ok['errors'] === [], 'Valid update payload passes' );

// 14. Check-in rules: stale pages must not check in refunded / wrong-event tickets
we_assert( WooEvents_Helpers::can_check_in( 'valid', false ) === true, 'Valid ticket can be checked in' );
we_assert( WooEvents_Helpers::can_check_in( 'checked_in', false ) === false, 'Already checked-in seat is not checked in twice' );
we_assert( WooEvents_Helpers::can_check_in( 'checked_in', true ) === true, 'Remaining seats can be checked in from a checked-in seat' );
foreach ( [ 'unpaid', 'cancelled', 'wrong_event', 'invalid' ] as $bad_state ) {
	we_assert( WooEvents_Helpers::can_check_in( $bad_state, false ) === false && WooEvents_Helpers::can_check_in( $bad_state, true ) === false, "State {$bad_state} can never be checked in" );
}

// 15. Auto check-in must not undo an undo
we_assert( WooEvents_Helpers::should_auto_submit_checkin( true, false, false, 'valid' ) === true, 'Fresh valid scan auto checks in' );
we_assert( WooEvents_Helpers::should_auto_submit_checkin( true, false, true, 'valid' ) === false, 'No auto check-in right after an undo' );
we_assert( WooEvents_Helpers::should_auto_submit_checkin( true, true, false, 'valid' ) === false, 'No auto check-in in preview' );
we_assert( WooEvents_Helpers::should_auto_submit_checkin( false, false, false, 'valid' ) === false, 'No auto check-in when switched off' );
we_assert( WooEvents_Helpers::should_auto_submit_checkin( true, false, false, 'checked_in' ) === false, 'No auto check-in for a ticket that is not valid' );

// 16. Local MySQL dates are read in the site time zone, not as UTC
$athens = new DateTimeZone( 'Europe/Athens' );
$local  = WooEvents_Helpers::local_mysql_to_timestamp( '2026-12-23 18:00:00', $athens );
we_assert( $local === ( new DateTimeImmutable( '2026-12-23 16:00:00', new DateTimeZone( 'UTC' ) ) )->getTimestamp(), 'Athens 18:00 is 16:00 UTC (UTC+2 in winter)' );
$prev_tz = date_default_timezone_get();
date_default_timezone_set( 'UTC' );
we_assert( strtotime( '2026-12-23 18:00:00' ) - $local === 7200, 'strtotime() on a UTC server would be 2 hours off' );
date_default_timezone_set( $prev_tz );
we_assert( WooEvents_Helpers::local_mysql_to_timestamp( 'not a date', $athens ) === 0, 'Invalid date returns 0' );

// 17. Location deduplication (exact match, substring overlap, distinct venue + address)
we_assert(
	WooEvents_Helpers::format_location_parts( 'Κλεάνθους 15, Θεσσαλονίκη 54351', 'Κλεάνθους 15, Θεσσαλονίκη 54351' )
	=== [ 'name' => 'Κλεάνθους 15, Θεσσαλονίκη 54351', 'address' => '' ],
	'Identical Greek venue name and address deduplicated to one line'
);
we_assert(
	WooEvents_Helpers::format_location_parts( 'Κλεάνθους 15', 'Κλεάνθους 15, Θεσσαλονίκη 54351' )
	=== [ 'name' => 'Κλεάνθους 15, Θεσσαλονίκη 54351', 'address' => '' ],
	'Shorter name contained in address keeps full address once'
);
we_assert(
	WooEvents_Helpers::format_location_parts( 'Studio, Κλεάνθους 15', 'Κλεάνθους 15' )
	=== [ 'name' => 'Studio, Κλεάνθους 15', 'address' => '' ],
	'Address contained in venue name is not repeated'
);
we_assert(
	WooEvents_Helpers::format_location_parts( 'Airplants Studio', 'Κλεάνθους 15, Θεσσαλονίκη 54351' )
	=== [ 'name' => 'Airplants Studio', 'address' => 'Κλεάνθους 15, Θεσσαλονίκη 54351' ],
	'Distinct venue name and address both kept'
);
$dup_cal = array_merge( $cal_details, [
	'location_name'    => 'Κλεάνθους 15, Θεσσαλονίκη 54351',
	'location_address' => 'Κλεάνθους 15, Θεσσαλονίκη 54351',
] );
$dup_ics = WooEvents_Helpers::build_ics_content( $dup_cal, 'WE-DUP123456' );
we_assert( substr_count( $dup_ics, 'Κλεάνθους 15' ) === 1, 'ICS location does not duplicate identical venue/address' );

// 18. Updated 5-day cancellation policy default
we_assert( strpos( $defaults['completed_cancellation_policy'], '5 ημέρες πριν από την εκδήλωση' ) !== false, 'Default cancellation policy uses 5-day policy' );

echo "ALL CHECKS PASSED\n";
