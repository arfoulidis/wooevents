<?php

defined( 'ABSPATH' ) || exit;

class WooEvents_QR {
	private static $gf_exp = null;
	private static $gf_log = null;

	// EC Level M specifications for Versions 1..9: [max_bytes, [[block_count, data_cw, ec_cw], ...], alignment_centers, version_bits]
	private const SPECS = [
		1 => [ 14,  [ [ 1, 16, 10 ] ], [], 0 ],
		2 => [ 26,  [ [ 1, 28, 16 ] ], [ 6, 18 ], 0 ],
		3 => [ 42,  [ [ 1, 44, 26 ] ], [ 6, 22 ], 0 ],
		4 => [ 62,  [ [ 2, 32, 18 ] ], [ 6, 26 ], 0 ],
		5 => [ 84,  [ [ 2, 43, 24 ] ], [ 6, 30 ], 0 ],
		6 => [ 106, [ [ 4, 27, 16 ] ], [ 6, 34 ], 0 ],
		7 => [ 122, [ [ 4, 31, 18 ] ], [ 6, 22, 38 ], 0x07C94 ],
		8 => [ 152, [ [ 2, 38, 22 ], [ 2, 39, 22 ] ], [ 6, 24, 42 ], 0x085BC ],
		9 => [ 180, [ [ 3, 36, 22 ], [ 2, 37, 22 ] ], [ 6, 26, 46 ], 0x09A99 ],
	];

	public static function init(): void {
		add_action( 'parse_request', [ __CLASS__, 'handle_qr_request' ], 1 );
	}

	public static function handle_qr_request(): void {
		if ( ! isset( $_GET['we_qr'], $_GET['sig'] ) ) {
			return;
		}

		$code = sanitize_text_field( wp_unslash( $_GET['we_qr'] ) );
		$sig  = sanitize_text_field( wp_unslash( $_GET['sig'] ) );

		if ( ! preg_match( '/^WE-[A-Z0-9]{10}$/', $code ) || ! preg_match( '/^[a-f0-9]{16}$/', $sig ) ) {
			status_header( 403 );
			exit;
		}

		if ( $code === 'WE-SAMPLE0001' ) {
			if ( ! WooEvents_Helpers::verify_sig( WooEvents_Helpers::sign_ticket( 'WE-SAMPLE0001', 0, 0, 0 ), $sig ) ) {
				status_header( 403 );
				exit;
			}
			self::output_png( $code, $sig );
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

		self::output_png( $code, $sig );
	}

	/**
	 * Sends the QR image for a verified ticket code and stops.
	 * No nocache_headers(): it would add an "Expires: 1984" header that fights the one-day cache below.
	 */
	private static function output_png( string $code, string $sig ): void {
		$png = self::render_png( WooEvents_Helpers::get_verify_url( $code, $sig ), 6, 4 );
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		if ( function_exists( 'status_header' ) ) {
			status_header( 200 );
		}
		header( 'Content-Type: image/png' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: public, max-age=86400' );
		header( 'Content-Length: ' . strlen( $png ) );
		echo $png; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	public static function render_png( string $data, int $scale = 6, int $margin = 4 ): string {
		$matrix = self::encode_matrix( $data );
		if ( function_exists( 'imagecreate' ) ) {
			return self::render_png_gd( $matrix, $scale, $margin );
		}
		return self::render_png_pure( $matrix, $scale, $margin );
	}

	public static function render_png_gd( array $matrix, int $scale = 6, int $margin = 4 ): string {
		$n   = count( $matrix );
		$dim = ( $n + $margin * 2 ) * $scale;
		$im  = imagecreate( $dim, $dim );
		$bg  = imagecolorallocate( $im, 255, 255, 255 );
		$fg  = imagecolorallocate( $im, 17, 17, 17 );
		imagefilledrectangle( $im, 0, 0, $dim - 1, $dim - 1, $bg );

		for ( $r = 0; $r < $n; $r++ ) {
			for ( $c = 0; $c < $n; $c++ ) {
				if ( $matrix[ $r ][ $c ] ) {
					$x = ( $c + $margin ) * $scale;
					$y = ( $r + $margin ) * $scale;
					imagefilledrectangle( $im, $x, $y, $x + $scale - 1, $y + $scale - 1, $fg );
				}
			}
		}

		ob_start();
		imagepng( $im );
		$bin = (string) ob_get_clean();
		if ( PHP_VERSION_ID < 80000 ) {
			imagedestroy( $im );
		}
		return $bin;
	}

	public static function render_png_pure( array $matrix, int $scale = 6, int $margin = 4 ): string {
		$n   = count( $matrix );
		$dim = ( $n + $margin * 2 ) * $scale;

		$raw = '';
		for ( $y = 0; $y < $dim; $y++ ) {
			$mr = intdiv( $y, $scale ) - $margin;
			$row = "\x00";
			if ( $mr < 0 || $mr >= $n ) {
				$row .= str_repeat( "\xff", $dim );
			} else {
				$pad_px = str_repeat( "\xff", $margin * $scale );
				$row   .= $pad_px;
				for ( $c = 0; $c < $n; $c++ ) {
					$px   = $matrix[ $mr ][ $c ] ? "\x11" : "\xff";
					$row .= str_repeat( $px, $scale );
				}
				$row .= $pad_px;
			}
			$raw .= $row;
		}

		$ihdr = pack( 'NNCCCCC', $dim, $dim, 8, 0, 0, 0, 0 );
		$idat = gzcompress( $raw, 6 );

		return "\x89PNG\r\n\x1a\n"
			. self::png_chunk( 'IHDR', $ihdr )
			. self::png_chunk( 'IDAT', $idat )
			. self::png_chunk( 'IEND', '' );
	}

	private static function png_chunk( string $type, string $data ): string {
		return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', crc32( $type . $data ) );
	}

	public static function encode_matrix( string $data ): array {
		$len     = strlen( $data );
		$version = 0;
		foreach ( self::SPECS as $v => $spec ) {
			if ( $len <= $spec[0] ) {
				$version = $v;
				break;
			}
		}
		if ( $version === 0 ) {
			throw new InvalidArgumentException( 'QR payload exceeds maximum capacity of 180 bytes.' );
		}

		$spec       = self::SPECS[ $version ];
		$blocks_def = $spec[1];
		$align      = $spec[2];
		$ver_bits   = $spec[3];
		$size       = 4 * $version + 17;

		$total_data_cw = 0;
		foreach ( $blocks_def as $grp ) {
			$total_data_cw += $grp[0] * $grp[1];
		}

		$codewords = self::encode_data_codewords( $data, $total_data_cw );
		$stream    = self::build_interleaved_stream( $codewords, $blocks_def );

		$reserved = array_fill( 0, $size, array_fill( 0, $size, false ) );
		$base     = array_fill( 0, $size, array_fill( 0, $size, false ) );

		self::place_function_patterns( $base, $reserved, $size, $align, $ver_bits );
		self::place_data_bits( $base, $reserved, $size, $stream );

		$best_mask    = 0;
		$best_penalty = PHP_INT_MAX;
		$best_grid    = null;

		for ( $mask = 0; $mask < 8; $mask++ ) {
			$grid = $base;
			self::apply_mask( $grid, $reserved, $size, $mask );
			self::place_format_info( $grid, $size, $mask );
			$penalty = self::score_mask( $grid, $size );
			if ( $penalty < $best_penalty ) {
				$best_penalty = $penalty;
				$best_mask    = $mask;
				$best_grid    = $grid;
			}
		}

		return $best_grid;
	}

	private static function encode_data_codewords( string $data, int $total_data_cw ): array {
		$bits = [];
		$push = static function ( int $val, int $count ) use ( &$bits ): void {
			for ( $i = $count - 1; $i >= 0; $i-- ) {
				$bits[] = ( $val >> $i ) & 1;
			}
		};

		// Byte mode indicator (0100) + 8-bit byte count (valid for Versions 1..9)
		$push( 0b0100, 4 );
		$len = strlen( $data );
		$push( $len, 8 );
		for ( $i = 0; $i < $len; $i++ ) {
			$push( ord( $data[ $i ] ), 8 );
		}

		$cap_bits = $total_data_cw * 8;
		$term     = min( 4, $cap_bits - count( $bits ) );
		for ( $i = 0; $i < $term; $i++ ) {
			$bits[] = 0;
		}
		while ( count( $bits ) % 8 !== 0 ) {
			$bits[] = 0;
		}

		$cw = [];
		$bc = count( $bits );
		for ( $i = 0; $i < $bc; $i += 8 ) {
			$byte = 0;
			for ( $j = 0; $j < 8; $j++ ) {
				$byte = ( $byte << 1 ) | $bits[ $i + $j ];
			}
			$cw[] = $byte;
		}

		$pads = [ 0xEC, 0x11 ];
		$p    = 0;
		while ( count( $cw ) < $total_data_cw ) {
			$cw[] = $pads[ $p % 2 ];
			$p++;
		}

		return $cw;
	}

	private static function build_interleaved_stream( array $codewords, array $blocks_def ): array {
		$data_blocks = [];
		$ec_blocks   = [];
		$offset      = 0;
		$max_data    = 0;
		$ec_len      = $blocks_def[0][2];

		foreach ( $blocks_def as $grp ) {
			for ( $b = 0; $b < $grp[0]; $b++ ) {
				$slice         = array_slice( $codewords, $offset, $grp[1] );
				$offset       += $grp[1];
				$data_blocks[] = $slice;
				$ec_blocks[]   = self::rs_encode( $slice, $grp[2] );
				if ( $grp[1] > $max_data ) {
					$max_data = $grp[1];
				}
			}
		}

		$out = [];
		for ( $i = 0; $i < $max_data; $i++ ) {
			foreach ( $data_blocks as $blk ) {
				if ( isset( $blk[ $i ] ) ) {
					$out[] = $blk[ $i ];
				}
			}
		}
		for ( $i = 0; $i < $ec_len; $i++ ) {
			foreach ( $ec_blocks as $blk ) {
				$out[] = $blk[ $i ];
			}
		}

		return $out;
	}

	private static function init_gf(): void {
		if ( self::$gf_exp !== null ) {
			return;
		}
		self::$gf_exp = array_fill( 0, 512, 0 );
		self::$gf_log = array_fill( 0, 256, 0 );
		$x = 1;
		for ( $i = 0; $i < 255; $i++ ) {
			self::$gf_exp[ $i ] = $x;
			self::$gf_log[ $x ] = $i;
			$x <<= 1;
			if ( $x & 0x100 ) {
				$x ^= 0x11D;
			}
		}
		for ( $i = 255; $i < 512; $i++ ) {
			self::$gf_exp[ $i ] = self::$gf_exp[ $i - 255 ];
		}
	}

	private static function gf_mul( int $a, int $b ): int {
		if ( $a === 0 || $b === 0 ) {
			return 0;
		}
		return self::$gf_exp[ self::$gf_log[ $a ] + self::$gf_log[ $b ] ];
	}

	private static function rs_encode( array $data, int $ec_len ): array {
		self::init_gf();
		$gen = [ 1 ];
		for ( $i = 0; $i < $ec_len; $i++ ) {
			$next = array_fill( 0, count( $gen ) + 1, 0 );
			$root = self::$gf_exp[ $i ];
			foreach ( $gen as $idx => $coeff ) {
				$next[ $idx ]     ^= $coeff;
				$next[ $idx + 1 ] ^= self::gf_mul( $coeff, $root );
			}
			$gen = $next;
		}

		$rem = array_merge( $data, array_fill( 0, $ec_len, 0 ) );
		$n   = count( $data );
		for ( $i = 0; $i < $n; $i++ ) {
			$factor = $rem[ $i ];
			if ( $factor !== 0 ) {
				for ( $j = 0; $j <= $ec_len; $j++ ) {
					$rem[ $i + $j ] ^= self::gf_mul( $gen[ $j ], $factor );
				}
			}
		}

		return array_slice( $rem, $n );
	}

	private static function place_function_patterns( array &$grid, array &$reserved, int $size, array $align, int $ver_bits ): void {
		$draw_finder = static function ( int $top, int $left ) use ( &$grid, &$reserved, $size ): void {
			for ( $dr = -1; $dr <= 7; $dr++ ) {
				for ( $dc = -1; $dc <= 7; $dc++ ) {
					$r = $top + $dr;
					$c = $left + $dc;
					if ( $r < 0 || $r >= $size || $c < 0 || $c >= $size ) {
						continue;
					}
					$dark = ( $dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6 )
						&& ( $dr === 0 || $dr === 6 || $dc === 0 || $dc === 6 || ( $dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4 ) );
					$grid[ $r ][ $c ]     = $dark;
					$reserved[ $r ][ $c ] = true;
				}
			}
		};

		$draw_finder( 0, 0 );
		$draw_finder( 0, $size - 7 );
		$draw_finder( $size - 7, 0 );

		for ( $i = 8; $i < $size - 8; $i++ ) {
			$dark                  = ( $i % 2 ) === 0;
			$grid[6][ $i ]         = $dark;
			$reserved[6][ $i ]     = true;
			$grid[ $i ][6]         = $dark;
			$reserved[ $i ][6]     = true;
		}

		foreach ( $align as $ar ) {
			foreach ( $align as $ac ) {
				if ( ( $ar <= 8 && $ac <= 8 ) || ( $ar <= 8 && $ac >= $size - 9 ) || ( $ar >= $size - 9 && $ac <= 8 ) ) {
					continue;
				}
				for ( $dr = -2; $dr <= 2; $dr++ ) {
					for ( $dc = -2; $dc <= 2; $dc++ ) {
						$r                    = $ar + $dr;
						$c                    = $ac + $dc;
						$grid[ $r ][ $c ]     = ( max( abs( $dr ), abs( $dc ) ) !== 1 );
						$reserved[ $r ][ $c ] = true;
					}
				}
			}
		}

		// Reserve format info slots & dark module
		$grid[ $size - 8 ][8]     = true;
		$reserved[ $size - 8 ][8] = true;
		for ( $i = 0; $i < 9; $i++ ) {
			if ( $i !== 6 ) {
				$reserved[8][ $i ] = true;
				$reserved[ $i ][8] = true;
			}
		}
		for ( $i = 0; $i < 8; $i++ ) {
			$reserved[8][ $size - 1 - $i ] = true;
			if ( $i < 7 ) {
				$reserved[ $size - 1 - $i ][8] = true;
			}
		}

		// Version info blocks for Versions 7..9
		if ( $ver_bits !== 0 ) {
			for ( $i = 0; $i < 18; $i++ ) {
				$bit                          = ( ( $ver_bits >> $i ) & 1 ) === 1;
				$a                            = $size - 11 + ( $i % 3 );
				$b                            = intdiv( $i, 3 );
				$grid[ $a ][ $b ]             = $bit;
				$reserved[ $a ][ $b ]         = true;
				$grid[ $b ][ $a ]             = $bit;
				$reserved[ $b ][ $a ]         = true;
			}
		}
	}

	private static function place_data_bits( array &$grid, array $reserved, int $size, array $stream ): void {
		$total_bits = count( $stream ) * 8;
		$bit_idx    = 0;
		$up         = true;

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
					$val = false;
					if ( $bit_idx < $total_bits ) {
						$cw_val = $stream[ intdiv( $bit_idx, 8 ) ];
						$val    = ( ( $cw_val >> ( 7 - ( $bit_idx % 8 ) ) ) & 1 ) === 1;
					}
					$grid[ $r ][ $c ] = $val;
					$bit_idx++;
				}
			}
			$up = ! $up;
		}
	}

	private static function apply_mask( array &$grid, array $reserved, int $size, int $mask ): void {
		for ( $r = 0; $r < $size; $r++ ) {
			for ( $c = 0; $c < $size; $c++ ) {
				if ( $reserved[ $r ][ $c ] ) {
					continue;
				}
				$flip = false;
				switch ( $mask ) {
					case 0:
						$flip = ( ( $r + $c ) % 2 ) === 0;
						break;
					case 1:
						$flip = ( $r % 2 ) === 0;
						break;
					case 2:
						$flip = ( $c % 3 ) === 0;
						break;
					case 3:
						$flip = ( ( $r + $c ) % 3 ) === 0;
						break;
					case 4:
						$flip = ( ( intdiv( $r, 2 ) + intdiv( $c, 3 ) ) % 2 ) === 0;
						break;
					case 5:
						$flip = ( ( ( $r * $c ) % 2 ) + ( ( $r * $c ) % 3 ) ) === 0;
						break;
					case 6:
						$flip = ( ( ( ( $r * $c ) % 2 ) + ( ( $r * $c ) % 3 ) ) % 2 ) === 0;
						break;
					case 7:
						$flip = ( ( ( ( $r + $c ) % 2 ) + ( ( $r * $c ) % 3 ) ) % 2 ) === 0;
						break;
				}
				if ( $flip ) {
					$grid[ $r ][ $c ] = ! $grid[ $r ][ $c ];
				}
			}
		}
	}

	private static function place_format_info( array &$grid, int $size, int $mask ): void {
		// EC level M = 00
		$data = $mask & 0x7;
		$rem  = $data << 10;
		for ( $i = 14; $i >= 10; $i-- ) {
			if ( ( $rem >> $i ) & 1 ) {
				$rem ^= ( 0x537 << ( $i - 10 ) );
			}
		}
		$fmt = ( ( $data << 10 ) | $rem ) ^ 0x5412;

		$coords1 = [
			[ 0, 8 ], [ 1, 8 ], [ 2, 8 ], [ 3, 8 ], [ 4, 8 ], [ 5, 8 ], [ 7, 8 ], [ 8, 8 ],
			[ 8, 7 ], [ 8, 5 ], [ 8, 4 ], [ 8, 3 ], [ 8, 2 ], [ 8, 1 ], [ 8, 0 ],
		];
		for ( $i = 0; $i < 15; $i++ ) {
			$bit = ( ( $fmt >> $i ) & 1 ) === 1;
			$grid[ $coords1[ $i ][0] ][ $coords1[ $i ][1] ] = $bit;

			if ( $i < 8 ) {
				$grid[8][ $size - 1 - $i ] = $bit;
			} else {
				$grid[ $size - 15 + $i ][8] = $bit;
			}
		}
	}

	private static function score_mask( array $grid, int $size ): int {
		$penalty = 0;

		// Rule 1: 5+ consecutive same-color modules in rows & cols
		for ( $r = 0; $r < $size; $r++ ) {
			$run_r = 1;
			$run_c = 1;
			for ( $i = 1; $i < $size; $i++ ) {
				if ( $grid[ $r ][ $i ] === $grid[ $r ][ $i - 1 ] ) {
					$run_r++;
				} else {
					if ( $run_r >= 5 ) {
						$penalty += $run_r - 2;
					}
					$run_r = 1;
				}
				if ( $grid[ $i ][ $r ] === $grid[ $i - 1 ][ $r ] ) {
					$run_c++;
				} else {
					if ( $run_c >= 5 ) {
						$penalty += $run_c - 2;
					}
					$run_c = 1;
				}
			}
			if ( $run_r >= 5 ) {
				$penalty += $run_r - 2;
			}
			if ( $run_c >= 5 ) {
				$penalty += $run_c - 2;
			}
		}

		// Rule 2: 2x2 blocks
		for ( $r = 0; $r < $size - 1; $r++ ) {
			for ( $c = 0; $c < $size - 1; $c++ ) {
				$v = $grid[ $r ][ $c ];
				if ( $v === $grid[ $r ][ $c + 1 ] && $v === $grid[ $r + 1 ][ $c ] && $v === $grid[ $r + 1 ][ $c + 1 ] ) {
					$penalty += 3;
				}
			}
		}

		// Rule 3: finder-like 1:1:3:1:1 patterns
		for ( $r = 0; $r < $size; $r++ ) {
			for ( $c = 0; $c <= $size - 11; $c++ ) {
				if ( self::match_finder_like( $grid[ $r ], $c ) ) {
					$penalty += 40;
				}
			}
		}
		for ( $c = 0; $c < $size; $c++ ) {
			$column = array_column( $grid, $c );
			for ( $r = 0; $r <= $size - 11; $r++ ) {
				if ( self::match_finder_like( $column, $r ) ) {
					$penalty += 40;
				}
			}
		}

		// Rule 4: dark ratio balance
		$dark = 0;
		for ( $r = 0; $r < $size; $r++ ) {
			for ( $c = 0; $c < $size; $c++ ) {
				if ( $grid[ $r ][ $c ] ) {
					$dark++;
				}
			}
		}
		$pct      = ( $dark * 100 ) / ( $size * $size );
		$penalty += (int) ( abs( $pct - 50 ) / 5 ) * 10;

		return $penalty;
	}

	/**
	 * True when 11 modules starting at $offset look like a finder pattern (1:1:3:1:1 with a light border).
	 *
	 * @param bool[] $line One row or one column of the grid.
	 */
	private static function match_finder_like( array $line, int $offset ): bool {
		$p1 = [ true, false, true, true, true, false, true, false, false, false, false ];
		$p2 = [ false, false, false, false, true, false, true, true, true, false, true ];
		$m1 = true;
		$m2 = true;
		for ( $i = 0; $i < 11; $i++ ) {
			if ( $line[ $offset + $i ] !== $p1[ $i ] ) {
				$m1 = false;
			}
			if ( $line[ $offset + $i ] !== $p2[ $i ] ) {
				$m2 = false;
			}
		}
		return $m1 || $m2;
	}
}
