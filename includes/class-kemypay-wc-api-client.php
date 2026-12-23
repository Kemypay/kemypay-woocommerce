<?php
/**
 * Minimal KemyPay API client: payment sessions only, through the WordPress HTTP API.
 *
 * It follows the contract of every official KemyPay SDK: `User-Agent: KemyPay-SDK/<lang>/<version>`,
 * `X-KemyPay-Client`, a new `X-Request-ID` per attempt, amounts as strings only, typed errors, keys never in errors,
 * retries with a growing wait on GET only (network error, timeout, 429, 5xx), never on POST.
 *
 * @package KemyPay_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * KemyPay API client used by the gateway.
 */
class KemyPay_WC_Api_Client {

	/** Base URL of the API (the same for live and test keys). */
	const API_BASE = 'https://api.kemypay.com/v1';

	/** Seconds before a call is abandoned. */
	const DEFAULT_TIMEOUT = 30;

	/** Extra attempts for a GET (never for a POST). */
	const DEFAULT_MAX_RETRIES = 2;

	/** First wait between two GET attempts, in seconds (then ×2). */
	const INITIAL_RETRY_DELAY = 0.5;

	/** Longest wait between two GET attempts, in seconds. */
	const MAX_RETRY_DELAY = 5.0;

	/**
	 * Secret key (`sk_test_…` or `sk_live_…`).
	 *
	 * @var string
	 */
	private $secret_key;

	/**
	 * Sends one HTTP call: function ( string $method, string $url, array $headers, ?string $body, int $timeout ): array
	 * returning array( 'status' => int, 'body' => string, 'headers' => array ), or throwing
	 * KemyPay_WC_Connection_Exception.
	 *
	 * @var callable
	 */
	private $transport;

	/**
	 * Waits the given number of seconds.
	 *
	 * @var callable
	 */
	private $sleep;

	/**
	 * Options: timeout, max_retries, api_base.
	 *
	 * @var array
	 */
	private $options;

	/**
	 * Constructor.
	 *
	 * @param string        $secret_key Secret key of the KemyPay business account.
	 * @param callable|null $transport  HTTP transport (default: the WordPress HTTP API).
	 * @param array         $options    `timeout` (seconds), `max_retries`, `sleep` (callable, tests).
	 * @throws KemyPay_WC_Invalid_Argument_Exception When the key is not a secret key.
	 */
	public function __construct( $secret_key, $transport = null, array $options = array() ) {
		$secret_key = trim( (string) $secret_key );
		if ( 0 === strpos( $secret_key, 'pk_' ) ) {
			throw new KemyPay_WC_Invalid_Argument_Exception( 'This is a publishable key (pk_…). The plugin needs the secret key (sk_test_… or sk_live_…) of your KemyPay business account.' );
		}
		if ( 1 !== preg_match( '/^sk_(test|live)_[A-Za-z0-9_\-]+$/', $secret_key ) ) {
			throw new KemyPay_WC_Invalid_Argument_Exception( 'The secret key must start with sk_test_ or sk_live_ (Developers → API keys in your KemyPay space).' );
		}
		$this->secret_key = $secret_key;
		$this->transport  = null !== $transport ? $transport : array( __CLASS__, 'wordpress_transport' );
		$this->sleep      = isset( $options['sleep'] ) && is_callable( $options['sleep'] ) ? $options['sleep'] : static function ( $seconds ) {
			if ( $seconds > 0 ) {
				usleep( (int) round( $seconds * 1000000 ) );
			}
		};
		$this->options    = array(
			'timeout'     => isset( $options['timeout'] ) ? max( 1, (int) $options['timeout'] ) : self::DEFAULT_TIMEOUT,
			'max_retries' => isset( $options['max_retries'] ) ? max( 0, (int) $options['max_retries'] ) : self::DEFAULT_MAX_RETRIES,
		);
	}

	/**
	 * Mode of the key: `test` or `live`.
	 *
	 * @return string
	 */
	public function get_mode() {
		return 0 === strpos( $this->secret_key, 'sk_live_' ) ? 'live' : 'test';
	}

	/**
	 * Creates a payment session (POST /v1/payment-sessions). Never retried automatically: send it again with the same
	 * `reference` to get the same session.
	 *
	 * @param array $params `amount` (string), `currency`, `reference`, `methods`, `description`, `return_url`,
	 *                      `cancel_url`, `customer_email`, `metadata`.
	 * @return array The session.
	 * @throws KemyPay_WC_Invalid_Argument_Exception When the amount is not a decimal string.
	 * @throws KemyPay_WC_Api_Exception When KemyPay refuses the call or cannot be reached.
	 */
	public function create_payment_session( array $params ) {
		if ( ! isset( $params['amount'] ) || ! is_string( $params['amount'] ) ) {
			throw new KemyPay_WC_Invalid_Argument_Exception( 'The amount must be a string such as "49.00", never a number.' );
		}
		if ( 1 !== preg_match( '/^\d+(\.\d+)?$/', $params['amount'] ) ) {
			throw new KemyPay_WC_Invalid_Argument_Exception( 'The amount must be a positive decimal string such as "49.00".' );
		}
		if ( empty( $params['currency'] ) || ! is_string( $params['currency'] ) ) {
			throw new KemyPay_WC_Invalid_Argument_Exception( 'The currency (ISO 4217 code) is required.' );
		}
		return $this->request( 'POST', '/payment-sessions', $params );
	}

	/**
	 * Reads a payment session (GET /v1/payment-sessions/{id}), status up to date.
	 *
	 * @param string $id Session id.
	 * @return array The session.
	 * @throws KemyPay_WC_Invalid_Argument_Exception When the id is malformed.
	 * @throws KemyPay_WC_Api_Exception When KemyPay refuses the call or cannot be reached.
	 */
	public function retrieve_payment_session( $id ) {
		if ( 1 !== preg_match( '/^[A-Za-z0-9\-]{1,64}$/', (string) $id ) ) {
			throw new KemyPay_WC_Invalid_Argument_Exception( 'Invalid payment session id.' );
		}
		return $this->request( 'GET', '/payment-sessions/' . rawurlencode( (string) $id ) );
	}

	/**
	 * Sends a call, with retries on GET only.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path after /v1.
	 * @param array|null $body   JSON body.
	 * @return mixed The `data` of the KemyPay envelope.
	 * @throws KemyPay_WC_Api_Exception When KemyPay refuses the call or cannot be reached.
	 */
	public function request( $method, $path, $body = null ) {
		$attempt = 0;
		while ( true ) {
			try {
				return $this->send( $method, $path, $body );
			} catch ( KemyPay_WC_Api_Exception $error ) {
				$delay = $this->retry_delay( $method, $error, $attempt );
				if ( null === $delay ) {
					throw $error;
				}
				call_user_func( $this->sleep, $delay );
				++$attempt;
			}
		}
	}

	/**
	 * Seconds to wait before the next attempt, or null when the error must be thrown.
	 *
	 * @param string                   $method  HTTP method.
	 * @param KemyPay_WC_Api_Exception $error   Error.
	 * @param int                      $attempt Attempts already retried.
	 * @return float|null
	 */
	private function retry_delay( $method, KemyPay_WC_Api_Exception $error, $attempt ) {
		if ( 'GET' !== $method || $attempt >= $this->options['max_retries'] ) {
			return null;
		}
		$backoff = min( self::MAX_RETRY_DELAY, self::INITIAL_RETRY_DELAY * pow( 2, $attempt ) );
		if ( $error instanceof KemyPay_WC_Rate_Limit_Exception ) {
			$wait = null !== $error->get_retry_after() ? (float) $error->get_retry_after() : $backoff;
			return $wait <= self::MAX_RETRY_DELAY ? $wait : null;
		}
		if ( $error instanceof KemyPay_WC_Connection_Exception || $error->get_http_status() >= 500 ) {
			return $backoff;
		}
		return null;
	}

	/**
	 * One attempt.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path.
	 * @param array|null $body   Body.
	 * @return mixed
	 * @throws KemyPay_WC_Api_Exception When KemyPay refuses the call or cannot be reached.
	 */
	private function send( $method, $path, $body ) {
		$request_id = self::new_request_id();
		$headers    = array(
			'Authorization'    => 'Bearer ' . $this->secret_key,
			'Accept'           => 'application/json',
			'User-Agent'       => 'KemyPay-SDK/php/' . KEMYPAY_WC_VERSION . ' (kemypay-woocommerce) PHP/' . PHP_VERSION,
			'X-KemyPay-Client' => 'kemypay-woocommerce/' . KEMYPAY_WC_VERSION,
			'X-Request-ID'     => $request_id,
		);
		$json       = null;
		if ( null !== $body ) {
			$json                    = (string) wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			$headers['Content-Type'] = 'application/json';
		}

		$response = call_user_func( $this->transport, $method, self::API_BASE . $path, $headers, $json, $this->options['timeout'] );
		$status   = isset( $response['status'] ) ? (int) $response['status'] : 0;
		$raw      = isset( $response['body'] ) ? (string) $response['body'] : '';
		$envelope = '' === $raw ? null : json_decode( $raw, true, 512, JSON_BIGINT_AS_STRING );
		$envelope = is_array( $envelope ) ? $envelope : null;
		$meta     = null !== $envelope && isset( $envelope['meta'] ) && is_array( $envelope['meta'] ) ? $envelope['meta'] : array();
		$id       = isset( $meta['request_id'] ) && is_string( $meta['request_id'] ) ? $meta['request_id'] : $request_id;

		if ( $status >= 200 && $status < 300 && null !== $envelope && false !== ( isset( $envelope['success'] ) ? $envelope['success'] : true ) && array_key_exists( 'data', $envelope ) ) {
			return $envelope['data'];
		}

		$error = null !== $envelope && isset( $envelope['error'] ) && is_array( $envelope['error'] ) ? $envelope['error'] : null;
		if ( null !== $error && isset( $error['code'] ) && is_string( $error['code'] ) && '' !== $error['code'] ) {
			// Every value that comes from the API is escaped: the message can be shown in the admin or at checkout.
			throw KemyPay_WC_Api_Exception::from_api_error(
				esc_html( $error['code'] ),
				esc_html( isset( $error['message'] ) && is_string( $error['message'] ) ? $error['message'] : 'The request was refused.' ),
				(int) $status,
				esc_html( $id ),
				isset( $error['details'] ) && is_array( $error['details'] ) ? map_deep( $error['details'], 'esc_html' ) : array()
			);
		}

		throw KemyPay_WC_Api_Exception::from_api_error( 'API_ERROR', sprintf( 'Unexpected answer from KemyPay (HTTP %d).', (int) $status ), (int) $status, esc_html( $id ), array() );
	}

	/**
	 * Default transport: the WordPress HTTP API.
	 *
	 * @param string      $method  HTTP method.
	 * @param string      $url     URL.
	 * @param array       $headers Headers.
	 * @param string|null $body    Body.
	 * @param int         $timeout Timeout in seconds.
	 * @return array
	 * @throws KemyPay_WC_Connection_Exception When the API cannot be reached.
	 */
	public static function wordpress_transport( $method, $url, array $headers, $body, $timeout ) {
		$args = array(
			'method'      => $method,
			'headers'     => $headers,
			'timeout'     => $timeout,
			'redirection' => 0,
			'user-agent'  => $headers['User-Agent'],
		);
		if ( null !== $body ) {
			$args['body'] = $body;
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			$message   = $response->get_error_message();
			$timed_out = false !== stripos( $message, 'timed out' ) || false !== stripos( $message, 'timeout' );
			$hint      = 'GET' === $method
				? 'Check the connection and try again.'
				: 'The call may or may not have reached KemyPay: it is safe to try again, the same order reference returns the same session.';
			throw new KemyPay_WC_Connection_Exception(
				esc_html( ( $timed_out ? 'No answer from KemyPay in time. ' : 'Could not reach KemyPay. ' ) . $hint . ' (' . $message . ')' ),
				$timed_out ? 'TIMEOUT' : 'NETWORK_ERROR',
				0,
				esc_html( $headers['X-Request-ID'] )
			);
		}
		return array(
			'status'  => (int) wp_remote_retrieve_response_code( $response ),
			'body'    => (string) wp_remote_retrieve_body( $response ),
			'headers' => array(),
		);
	}

	/**
	 * Random request id `req_<24 hex>`.
	 *
	 * @return string
	 */
	public static function new_request_id() {
		return 'req_' . bin2hex( random_bytes( 12 ) );
	}
}
