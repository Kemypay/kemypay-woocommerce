<?php
/**
 * Verification of KemyPay webhooks (same algorithm as the official kemypay-php SDK).
 *
 * Every delivery carries `X-KemyPay-Signature: t=<unix timestamp>,v1=<hex>`, where
 * `v1 = HMAC-SHA256(key: endpoint secret, message: "<timestamp>.<raw body>")`. Deliveries older or newer than
 * 300 seconds are refused, to block replayed requests.
 *
 * @package KemyPay_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Webhook signature verification.
 */
final class KemyPay_WC_Webhook {

	/** Header that carries the signature. */
	const SIGNATURE_HEADER = 'X-KemyPay-Signature';

	/** Maximum age of a delivery, in seconds. */
	const DEFAULT_TOLERANCE = 300;

	/**
	 * Verifies the signature and the age of a delivery, then returns the decoded event.
	 *
	 * @param string      $payload          Raw body, exactly as received.
	 * @param string|null $signature_header Value of the X-KemyPay-Signature header.
	 * @param string      $secret           Signing secret of the webhook endpoint.
	 * @param int         $tolerance        Maximum age in seconds.
	 * @param int|null    $now              Current Unix time (tests only).
	 * @return array The event (`id`, `type`, `data`, `mode`…).
	 * @throws KemyPay_WC_Signature_Exception When the signature is missing, wrong, too old or too new.
	 * @throws UnexpectedValueException When the body is signed but not a KemyPay event.
	 */
	public static function construct_event( $payload, $signature_header, $secret, $tolerance = self::DEFAULT_TOLERANCE, $now = null ) {
		self::verify_signature( $payload, $signature_header, $secret, $tolerance, $now );
		$data = json_decode( (string) $payload, true, 512, JSON_BIGINT_AS_STRING );
		if ( ! is_array( $data ) || ! isset( $data['id'], $data['type'] ) || ! is_string( $data['id'] ) || ! is_string( $data['type'] ) ) {
			throw new UnexpectedValueException( 'The webhook body is not a KemyPay event (no "id" or "type").' );
		}
		return $data;
	}

	/**
	 * Verifies the signature and the age of a delivery.
	 *
	 * @param string      $payload          Raw body.
	 * @param string|null $signature_header Header value.
	 * @param string      $secret           Endpoint secret.
	 * @param int         $tolerance        Maximum age in seconds.
	 * @param int|null    $now              Current Unix time (tests only).
	 * @throws KemyPay_WC_Signature_Exception When the signature is missing, wrong, too old or too new.
	 * @throws KemyPay_WC_Invalid_Argument_Exception When the secret is empty.
	 */
	public static function verify_signature( $payload, $signature_header, $secret, $tolerance = self::DEFAULT_TOLERANCE, $now = null ) {
		if ( '' === trim( (string) $secret ) ) {
			throw new KemyPay_WC_Invalid_Argument_Exception( 'The webhook signing secret is not set (WooCommerce → Settings → Payments → KemyPay).' );
		}
		list( $timestamp, $signatures ) = self::parse_header( (string) $signature_header );
		if ( null === $timestamp || array() === $signatures ) {
			throw new KemyPay_WC_Signature_Exception( 'Missing or malformed X-KemyPay-Signature header (expected "t=<timestamp>,v1=<signature>").' );
		}
		$now = null === $now ? time() : (int) $now;
		if ( abs( $now - $timestamp ) > (int) $tolerance ) {
			throw new KemyPay_WC_Signature_Exception( sprintf( 'Timestamp outside the tolerance of %d seconds: replayed or delayed delivery.', (int) $tolerance ) );
		}
		$expected = self::compute_signature( $timestamp, (string) $payload, (string) $secret );
		foreach ( $signatures as $signature ) {
			if ( hash_equals( $expected, $signature ) ) {
				return;
			}
		}
		throw new KemyPay_WC_Signature_Exception( 'Signature mismatch: check the signing secret of the endpoint.' );
	}

	/**
	 * The v1 signature for this timestamp and raw body.
	 *
	 * @param int    $timestamp Unix time.
	 * @param string $payload   Raw body.
	 * @param string $secret    Endpoint secret.
	 * @return string
	 */
	public static function compute_signature( $timestamp, $payload, $secret ) {
		return hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
	}

	/**
	 * Builds a signature header, for tests.
	 *
	 * @param string   $payload   Raw body.
	 * @param string   $secret    Endpoint secret.
	 * @param int|null $timestamp Unix time.
	 * @return string
	 */
	public static function generate_test_header( $payload, $secret, $timestamp = null ) {
		$timestamp = null === $timestamp ? time() : (int) $timestamp;
		return 't=' . $timestamp . ',v1=' . self::compute_signature( $timestamp, $payload, $secret );
	}

	/**
	 * Parses "t=1766401200,v1=abc…" (several v1 are accepted, during a secret rotation).
	 *
	 * @param string $header Header value.
	 * @return array{0: int|null, 1: string[]}
	 */
	private static function parse_header( $header ) {
		$timestamp  = null;
		$signatures = array();
		foreach ( explode( ',', $header ) as $item ) {
			$pair = explode( '=', trim( $item ), 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			list( $key, $value ) = $pair;
			if ( 't' === $key && 1 === preg_match( '/^\d{1,12}$/', $value ) ) {
				$timestamp = (int) $value;
			} elseif ( 'v1' === $key && 1 === preg_match( '/^[0-9a-fA-F]{64}$/', $value ) ) {
				$signatures[] = strtolower( $value );
			}
		}
		return array( $timestamp, $signatures );
	}
}
