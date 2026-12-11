<?php
/**
 * Minimal Helvetica PDF writer for payment-evidence packs.
 *
 * @package MGW_Payment_Request
 */
defined( 'ABSPATH' ) || exit;

class MGW_Payment_Request_PDF {

	/**
	 * @param string[] $lines
	 * @return string Binary PDF.
	 */
	public static function from_lines( array $lines ) {
		$wrapped = array();
		foreach ( $lines as $line ) {
			$line = is_string( $line ) ? $line : '';
			foreach ( self::wrap( $line, 90 ) as $part ) {
				$wrapped[] = $part;
			}
		}
		if ( empty( $wrapped ) ) {
			$wrapped[] = ' ';
		}

		$pages     = array_chunk( $wrapped, 50 );
		$objects   = array();
		$objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
		$objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

		$page_ids = array();
		$next     = 4;
		foreach ( $pages as $page_lines ) {
			$stream = "BT /F1 11 Tf 14 TL 50 742 Td\n";
			$first  = true;
			foreach ( $page_lines as $line ) {
				$text = self::pdf_escape( $line );
				if ( $first ) {
					$stream .= '(' . $text . ") Tj\n";
					$first   = false;
				} else {
					$stream .= 'T* (' . $text . ") Tj\n";
				}
			}
			$stream .= "ET\n";

			$page_id    = $next;
			$content_id = $next + 1;
			$objects[ $page_id ]    = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents ' . $content_id . ' 0 R /Resources << /Font << /F1 3 0 R >> >> >>';
			$objects[ $content_id ] = '<< /Length ' . strlen( $stream ) . " >>\nstream\n" . $stream . "endstream";
			$page_ids[]             = $page_id;
			$next                  += 2;
		}

		$kids         = array();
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
