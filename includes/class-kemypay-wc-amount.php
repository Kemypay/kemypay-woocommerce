<?php
/**
 * Amounts as decimal strings, never floats.
 *
 * @package KemyPay_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Converts and compares amounts without floating point numbers.
 */
final class KemyPay_WC_Amount {

	/** ISO 4217 currencies without decimals. */
	const ZERO_DECIMAL = array( 'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );

	/** ISO 4217 currencies with three decimals. */
	const THREE_DECIMALS = array( 'BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND' );

	/**
	 * Number of decimals of a currency.
	 *
	 * @param string $currency ISO 4217 code.
	 * @return int
	 */
	public static function decimals( $currency ) {
		$currency = strtoupper( (string) $currency );
		if ( in_array( $currency, self::ZERO_DECIMAL, true ) ) {
			return 0;
		}
		if ( in_array( $currency, self::THREE_DECIMALS, true ) ) {
			return 3;
		}
		return 2;
	}

	/**
	 * Turns an order total (string as stored by WooCommerce) into the amount string sent to KemyPay.
	 *
	 * "49" → "49.00" (USD), "5000.00" → "5000" (XAF).
	 *
	 * @param string $total    Order total, a decimal string.
	 * @param string $currency ISO 4217 code.
	 * @return string
	 * @throws KemyPay_WC_Invalid_Argument_Exception When the total is a float, not positive, or has more decimals than the currency.
	 */
	public static function from_total( $total, $currency ) {
		if ( is_float( $total ) ) {
			throw new KemyPay_WC_Invalid_Argument_Exception( 'Amounts must be strings, never floats.' );
		}
		$total = trim( (string) $total );
		if ( 1 !== preg_match( '/^(\d+)(?:\.(\d+))?$/', $total, $parts ) ) {
			throw new KemyPay_WC_Invalid_Argument_Exception( 'The order total is not a positive decimal number.' );
		}
		$integer  = ltrim( $parts[1], '0' );
		$integer  = '' === $integer ? '0' : $integer;
		$fraction = isset( $parts[2] ) ? rtrim( $parts[2], '0' ) : '';
		$decimals = self::decimals( $currency );
		if ( strlen( $fraction ) > $decimals ) {
			throw new KemyPay_WC_Invalid_Argument_Exception( sprintf( 'The order total has more decimals than %s allows (%d).', esc_html( strtoupper( (string) $currency ) ), (int) $decimals ) );
		}
		if ( '0' === $integer && '' === $fraction ) {
			throw new KemyPay_WC_Invalid_Argument_Exception( 'The order total must be greater than zero.' );
		}
		return 0 === $decimals ? $integer : $integer . '.' . str_pad( $fraction, $decimals, '0' );
	}

	/**
	 * Compares two decimal strings exactly ("49" equals "49.00").
	 *
	 * @param string $a Amount.
	 * @param string $b Amount.
	 * @return bool
	 */
	public static function equals( $a, $b ) {
		$na = self::normalize( $a );
		$nb = self::normalize( $b );
		return null !== $na && $na === $nb;
	}

	/**
	 * Canonical form of a decimal string, or null when it is not one.
	 *
	 * @param mixed $value Amount.
	 * @return string|null
	 */
	public static function normalize( $value ) {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^(\d+)(?:\.(\d+))?$/', trim( $value ), $parts ) ) {
			return null;
		}
		$integer  = ltrim( $parts[1], '0' );
		$fraction = isset( $parts[2] ) ? rtrim( $parts[2], '0' ) : '';
		return ( '' === $integer ? '0' : $integer ) . ( '' === $fraction ? '' : '.' . $fraction );
	}
}
