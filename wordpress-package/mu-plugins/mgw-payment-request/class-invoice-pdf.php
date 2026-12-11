<?php
/**
 * Branded customer-facing invoice PDF (rebate / proof of purchase).
 *
 * @package MGW_Payment_Request
 */
defined( 'ABSPATH' ) || exit;

class MGW_Payment_Request_Invoice_PDF {

	const FEE_LABEL = 'Credit card processing fee';
	/** Gross-up rate: 4% of pre-fee == 3.8461% of charged total. */
	const CARD_FEE_RATE = 0.04;

	/**
	 * @param float $pre_fee Items + shipping + tax.
	 * @return float
	 */
	public static function card_fee_amount( $pre_fee ) {
		$pre_fee = max( 0, (float) $pre_fee );
		return round( $pre_fee * self::CARD_FEE_RATE, 2 );
	}

	/**
	 * @param WC_Order $order
	 * @param array    $opts {
	 *     @type bool   $paid
	 *     @type string $paid_date
	 *     @type string $last4
	 * }
	 * @return string Binary PDF.
	 */
	public static function from_order( WC_Order $order, $opts = array() ) {
		$paid      = ! empty( $opts['paid'] ) || $order->is_paid();
		$paid_date = isset( $opts['paid_date'] ) ? (string) $opts['paid_date'] : '';
		$last4     = isset( $opts['last4'] ) ? (string) $opts['last4'] : (string) $order->get_meta( MGW_Payment_Request::META_LAST4, true );
		if ( $paid && ! $paid_date ) {
			$dp = $order->get_date_paid();
			$paid_date = $dp ? $dp->date_i18n( 'Y-m-d H:i T' ) : gmdate( 'Y-m-d' );
		}

		$company = self::company_block();
		$why     = (string) $order->get_meta( MGW_Payment_Request::META_WHY, true );
		$created = $order->get_date_created();
		$inv_no  = $order->get_order_number();

		$lines   = array();
		$lines[] = array( 'type' => 'title', 'text' => 'INVOICE' );
		$lines[] = array( 'type' => 'text', 'text' => $company['name'] );
		foreach ( $company['address'] as $a ) {
			$lines[] = array( 'type' => 'muted', 'text' => $a );
		}
		if ( $company['phone'] ) {
			$lines[] = array( 'type' => 'muted', 'text' => 'Phone: ' . $company['phone'] );
		}
		if ( $company['email'] ) {
			$lines[] = array( 'type' => 'muted', 'text' => 'Email: ' . $company['email'] );
		}
		if ( $company['web'] ) {
			$lines[] = array( 'type' => 'muted', 'text' => $company['web'] );
		}
		$lines[] = array( 'type' => 'spacer' );
		$lines[] = array( 'type' => 'text', 'text' => 'Invoice #: ' . $inv_no );
		$lines[] = array( 'type' => 'text', 'text' => 'Date: ' . ( $created ? $created->date_i18n( 'Y-m-d' ) : gmdate( 'Y-m-d' ) ) );
		$lines[] = array( 'type' => 'text', 'text' => 'Status: ' . ( $paid ? 'PAID' : 'PAYMENT DUE' ) );
		if ( $paid ) {
			$lines[] = array( 'type' => 'paid', 'text' => 'PAID' . ( $paid_date ? ' on ' . $paid_date : '' ) . ( $last4 ? ' · Card ending ' . $last4 : '' ) );
		}
		$lines[] = array( 'type' => 'spacer' );
		$lines[] = array( 'type' => 'heading', 'text' => 'Bill to' );
		$lines[] = array( 'type' => 'text', 'text' => $order->get_formatted_billing_full_name() );
		$lines[] = array( 'type' => 'text', 'text' => $order->get_billing_email() );
		if ( $order->get_billing_phone() ) {
			$lines[] = array( 'type' => 'text', 'text' => $order->get_billing_phone() );
		}
		if ( $why ) {
			$lines[] = array( 'type' => 'spacer' );
			$lines[] = array( 'type' => 'heading', 'text' => 'Reference / source' );
			$lines[] = array( 'type' => 'text', 'text' => $why );
		}
		$lines[] = array( 'type' => 'spacer' );
		$lines[] = array( 'type' => 'heading', 'text' => 'Items' );

		foreach ( $order->get_items() as $item ) {
			$label = $item->get_name() . '  ×' . $item->get_quantity();
			$amt   = self::money( (float) $item->get_total(), $order );
			$lines[] = array( 'type' => 'row', 'left' => $label, 'right' => $amt );
		}
		if ( (float) $order->get_shipping_total() > 0 ) {
			$lines[] = array(
				'type'  => 'row',
				'left'  => 'Shipping',
				'right' => self::money( (float) $order->get_shipping_total(), $order ),
			);
		}
		foreach ( $order->get_fees() as $fee ) {
			$lines[] = array(
				'type'  => 'row',
				'left'  => $fee->get_name(),
				'right' => self::money( (float) $fee->get_total(), $order ),
			);
		}
		$lines[] = array( 'type' => 'spacer' );
		$lines[] = array(
			'type'  => 'total',
			'left'  => $paid ? 'Amount paid' : 'Total due',
			'right' => self::money( (float) $order->get_total(), $order ),
		);
		$lines[] = array( 'type' => 'spacer' );
		$lines[] = array(
			'type' => 'footer',
			'text' => 'This document is an official invoice from ' . $company['name'] . ' and may be used as proof of purchase for manufacturer rebates and records. Full card numbers are not stored.',
		);
		if ( ! $paid ) {
			$lines[] = array(
				'type' => 'footer',
				'text' => 'A secure payment link was emailed separately. Pay online to complete this invoice.',
			);
		}

		return self::render( $lines, self::logo_jpeg() );
	}

	/**
	 * @return array{name:string,address:string[],phone:string,email:string,web:string}
	 */
	public static function company_block() {
		$name = get_bloginfo( 'name', 'display' );
		if ( ! $name ) {
			$name = 'Modular Gunworks LLC';
		}
		$address = array_filter(
			array(
				get_option( 'woocommerce_store_address', '' ),
				get_option( 'woocommerce_store_address_2', '' ),
				trim(
					implode(
						', ',
						array_filter(
							array(
								get_option( 'woocommerce_store_city', '' ),
								self::store_state(),
								get_option( 'woocommerce_store_postcode', '' ),
							)
						)
					)
				),
			)
		);
		if ( empty( $address ) ) {
			$address = array( 'Huntsville, AL' );
		}
		$phone = get_option( 'woocommerce_store_phone', '' );
		$email = get_option( 'woocommerce_email_from_address', '' );
		if ( ! $email ) {
			$email = get_option( 'admin_email', '' );
		}
		$web = home_url( '/' );
		$web = preg_replace( '#^https?://#', '', untrailingslashit( $web ) );

		return array(
			'name'    => $name,
			'address' => array_values( $address ),
			'phone'   => (string) $phone,
			'email'   => (string) $email,
			'web'     => (string) $web,
		);
	}

	/**
	 * @return string
	 */
	private static function store_state() {
		$loc = get_option( 'woocommerce_default_country', 'US:AL' );
		if ( is_string( $loc ) && strpos( $loc, ':' ) !== false ) {
			$parts = explode( ':', $loc, 2 );
			return isset( $parts[1] ) ? $parts[1] : '';
		}
		return '';
	}

	/**
	 * @param float    $amount
	 * @param WC_Order $order
	 * @return string
	 */
	private static function money( $amount, WC_Order $order ) {
		unset( $order );
		// Do not use wc_price() here: wp_strip_all_tags() leaves &#36; on the PDF.
		return '$' . number_format( (float) $amount, 2 );
	}

	/**
	 * @return array{data:string,width:int,height:int}|null
	 */
	private static function logo_jpeg() {
		$candidates = array(
			get_stylesheet_directory() . '/assets/images/modular-gunworks-llc.png',
			WP_CONTENT_DIR . '/uploads/2026/02/modular-gunworks-llc-300x300.png',
			WP_CONTENT_DIR . '/uploads/2026/02/modular-gunworks-llc.png',
		);
		$path = '';
		foreach ( $candidates as $c ) {
			if ( $c && is_readable( $c ) ) {
				$path = $c;
				break;
			}
		}
		if ( ! $path || ! function_exists( 'imagecreatefrompng' ) ) {
			return null;
		}
		$src = @imagecreatefrompng( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $src ) {
			return null;
		}
		$sw = imagesx( $src );
		$sh = imagesy( $src );
		$max_w = 96;
		$max_h = 96;
		$scale = min( $max_w / max( 1, $sw ), $max_h / max( 1, $sh ), 1 );
		$dw    = max( 1, (int) round( $sw * $scale ) );
		$dh    = max( 1, (int) round( $sh * $scale ) );
		$dst   = imagecreatetruecolor( $dw, $dh );
		$white = imagecolorallocate( $dst, 255, 255, 255 );
		imagefilledrectangle( $dst, 0, 0, $dw, $dh, $white );
		imagecopyresampled( $dst, $src, 0, 0, 0, 0, $dw, $dh, $sw, $sh );
		ob_start();
		imagejpeg( $dst, null, 85 );
		$jpeg = ob_get_clean();
		imagedestroy( $src );
		imagedestroy( $dst );
		if ( ! $jpeg ) {
			return null;
		}
		return array(
			'data'   => $jpeg,
			'width'  => $dw,
			'height' => $dh,
		);
	}

	/**
	 * @param array      $lines
	 * @param array|null $logo
	 * @return string
	 */
	private static function render( array $lines, $logo = null ) {
		$objects   = array();
		$objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
		$objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
		$objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';

		$logo_obj = null;
		if ( $logo && ! empty( $logo['data'] ) ) {
			$logo_obj = 5;
			$objects[5] = '<< /Type /XObject /Subtype /Image /Width ' . (int) $logo['width']
				. ' /Height ' . (int) $logo['height']
				. ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '
				. strlen( $logo['data'] ) . " >>\nstream\n" . $logo['data'] . "\nendstream";
		}

		$page_chunks = array_chunk( $lines, 42 );
		$page_ids    = array();
		$next        = $logo_obj ? 6 : 5;

		foreach ( $page_chunks as $pi => $chunk ) {
			$y      = 748;
			$stream = '';
			$content_ops = '';
			$header_x    = 50;
			$in_header   = false;
			$logo_bottom = 748;
			if ( 0 === $pi && $logo_obj ) {
				$lw = 52;
				$lh = (int) round( $lw * ( (int) $logo['height'] / max( 1, (int) $logo['width'] ) ) );
				$lh = min( $lh, 52 );
				$content_ops .= sprintf( "q %.2F 0 0 %.2F 50 %.2F cm /Im1 Do Q\n", $lw, $lh, 792 - 40 - $lh );
				$header_x    = 118;
				$in_header   = true;
				$logo_bottom = 792 - 40 - $lh;
				$y           = 748;
			}

			foreach ( $chunk as $row ) {
				$type = isset( $row['type'] ) ? $row['type'] : 'text';
				if ( 'spacer' === $type ) {
					if ( $in_header ) {
						$in_header = false;
						$header_x  = 50;
						$y         = min( $y, $logo_bottom - 14 );
						$stream   .= sprintf( "0.4 w 0.75 0.75 0.75 RG 50 %.2F m 545 %.2F l S\n 0 0 0 RG\n", $y, $y );
						$y        -= 18;
					} else {
						$y -= 10;
					}
					continue;
				}
				if ( 'row' === $type || 'total' === $type ) {
					$left  = self::pdf_escape( isset( $row['left'] ) ? $row['left'] : '' );
					$right = self::pdf_escape( isset( $row['right'] ) ? $row['right'] : '' );
					$font  = 'total' === $type ? '/F2' : '/F1';
					$size  = 'total' === $type ? 12 : 10;
					$stream .= sprintf( "BT %s %d Tf 50 %.2F Td (%s) Tj ET\n", $font, $size, $y, $left );
					$rx = 545 - ( strlen( isset( $row['right'] ) ? $row['right'] : '' ) * ( $size * 0.52 ) );
					$stream .= sprintf( "BT %s %d Tf %.2F %.2F Td (%s) Tj ET\n", $font, $size, max( 400, $rx ), $y, $right );
					if ( 'total' === $type ) {
						$stream .= sprintf( "0.7 w 50 %.2F m 545 %.2F l S\n", $y + 14, $y + 14 );
					}
					$y -= ( 'total' === $type ) ? 18 : 16;
					continue;
				}
				$text = isset( $row['text'] ) ? $row['text'] : '';
				$x    = $in_header ? $header_x : 50;
				foreach ( self::wrap( $text, 'footer' === $type ? 85 : ( $in_header ? 70 : 90 ) ) as $part ) {
					$esc = self::pdf_escape( $part );
					if ( 'title' === $type ) {
						$stream .= sprintf( "BT /F2 20 Tf %.2F %.2F Td (%s) Tj ET\n", $x, $y, $esc );
						$y -= 22;
					} elseif ( 'heading' === $type ) {
						$stream .= sprintf( "BT /F2 11 Tf %.2F %.2F Td (%s) Tj ET\n", $x, $y, $esc );
						$y -= 15;
					} elseif ( 'paid' === $type ) {
						$stream .= sprintf( "BT /F2 12 Tf %.2F %.2F Td (%s) Tj ET\n", $x, $y, $esc );
						$y -= 16;
					} elseif ( 'muted' === $type || 'footer' === $type ) {
						$stream .= sprintf( "BT /F1 9 Tf %.2F %.2F Td (%s) Tj ET\n", $x, $y, $esc );
						$y -= 12;
					} else {
						$stream .= sprintf( "BT /F1 10 Tf %.2F %.2F Td (%s) Tj ET\n", $x, $y, $esc );
						$y -= 13;
					}
				}
			}

			$page_id    = $next;
			$content_id = $next + 1;
			$resources  = '<< /Font << /F1 3 0 R /F2 4 0 R >>';
			if ( $logo_obj ) {
				$resources .= ' /XObject << /Im1 5 0 R >>';
			}
			$resources .= ' >>';
			$body = $content_ops . $stream;
			$objects[ $page_id ]    = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents ' . $content_id . ' 0 R /Resources ' . $resources . ' >>';
			$objects[ $content_id ] = '<< /Length ' . strlen( $body ) . " >>\nstream\n" . $body . "endstream";
			$page_ids[]             = $page_id;
			$next                  += 2;
		}

		$kids = array();
		foreach ( $page_ids as $id ) {
			$kids[] = $id . ' 0 R';
		}
		$objects[2] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . count( $page_ids ) . ' >>';
		ksort( $objects, SORT_NUMERIC );

		$pdf  = "%PDF-1.4\n";
		$xref = array( 0 => 0 );
		$max  = max( array_keys( $objects ) );
		for ( $i = 1; $i <= $max; $i++ ) {
			$body = isset( $objects[ $i ] ) ? $objects[ $i ] : '<< >>';
			$xref[ $i ] = strlen( $pdf );
			$pdf       .= $i . " 0 obj\n" . $body . "\nendobj\n";
		}
		$startxref = strlen( $pdf );
		$count     = $max + 1;
		$pdf      .= "xref\n0 " . $count . "\n";
		$pdf      .= "0000000000 65535 f \n";
		for ( $i = 1; $i <= $max; $i++ ) {
			$pdf .= sprintf( "%010d 00000 n \n", $xref[ $i ] );
		}
		$pdf .= 'trailer << /Size ' . $count . " /Root 1 0 R >>\n";
		$pdf .= "startxref\n" . $startxref . "\n%%EOF\n";
		return $pdf;
	}

	/**
	 * @param string $text
	 * @param int    $width
	 * @return string[]
	 */
	private static function wrap( $text, $width ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$out  = array();
		foreach ( explode( "\n", $text ) as $para ) {
			if ( '' === $para ) {
				$out[] = ' ';
				continue;
			}
			while ( strlen( $para ) > $width ) {
				$chunk = substr( $para, 0, $width );
				$sp    = strrpos( $chunk, ' ' );
				if ( false === $sp || $sp < 20 ) {
					$sp = $width;
				}
				$out[] = rtrim( substr( $para, 0, $sp ) );
				$para  = ltrim( substr( $para, $sp ) );
			}
			$out[] = $para;
		}
		return $out;
	}

	/**
	 * @param string $text
	 * @return string
	 */
	private static function pdf_escape( $text ) {
		$converted = function_exists( 'iconv' ) ? @iconv( 'UTF-8', 'Windows-1252//TRANSLIT', $text ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $converted || '' === $converted ) {
			$converted = wp_check_invalid_utf8( $text, true );
			$converted = utf8_decode( $converted ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_utf8_decode
		}
		return str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), $converted );
	}
}
