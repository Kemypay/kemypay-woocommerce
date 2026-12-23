<?php
/**
 * Typed errors of the KemyPay API client.
 *
 * Every error carries the stable KemyPay `code`, a message, `details`, the HTTP status and the request id. Keys and
 * webhook secrets never appear in an error message.
 *
 * @package KemyPay_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Base class of every error returned by the KemyPay API client.
 */
class KemyPay_WC_Api_Exception extends Exception {

	/**
	 * Stable KemyPay error code (`VALIDATION_ERROR`, `INVALID_API_KEY`…).
	 *
	 * @var string
	 */
	protected $error_code;

	/**
	 * HTTP status (0 when the API could not be reached).
	 *
	 * @var int
	 */
	protected $http_status;

	/**
	 * Request id, to quote to hi@kemypay.com.
	 *
	 * @var string
	 */
	protected $request_id;

	/**
	 * Details of the error, as returned by the API.
	 *
	 * @var array
	 */
	protected $details;

	/**
	 * Constructor.
	 *
	 * @param string $message     Message (keys and secrets are masked).
	 * @param string $error_code  Stable KemyPay code.
	 * @param int    $http_status HTTP status.
	 * @param string $request_id  Request id.
	 * @param array  $details     Details.
	 */
	public function __construct( $message, $error_code = 'API_ERROR', $http_status = 0, $request_id = '', array $details = array() ) {
		parent::__construct( KemyPay_WC_Redactor::clean( (string) $message ) );
		$this->error_code  = (string) $error_code;
		$this->http_status = (int) $http_status;
		$this->request_id  = (string) $request_id;
		$this->details     = $details;
	}

	/**
	 * Stable KemyPay code.
	 *
	 * @return string
	 */
	public function get_error_code() {
		return $this->error_code;
	}

	/**
	 * HTTP status (0 when the API could not be reached).
	 *
	 * @return int
	 */
	public function get_http_status() {
		return $this->http_status;
	}

	/**
	 * Request id.
	 *
	 * @return string
	 */
	public function get_request_id() {
		return $this->request_id;
	}

	/**
	 * Details of the error.
	 *
	 * @return array
	 */
	public function get_details() {
		return $this->details;
	}

	/**
	 * Builds the right subclass from an API error.
	 *
	 * @param string $code        KemyPay code.
	 * @param string $message     Message.
	 * @param int    $http_status HTTP status.
	 * @param string $request_id  Request id.
	 * @param array  $details     Details.
	 * @return KemyPay_WC_Api_Exception
	 */
	public static function from_api_error( $code, $message, $http_status, $request_id, array $details ) {
		if ( 'IDEMPOTENCY_CONFLICT' === $code ) {
			return new KemyPay_WC_Idempotency_Exception( $message, $code, $http_status, $request_id, $details );
		}
		switch ( (int) $http_status ) {
			case 400:
			case 422:
				return new KemyPay_WC_Invalid_Request_Exception( $message, $code, $http_status, $request_id, $details );
			case 401:
				return new KemyPay_WC_Authentication_Exception( $message, $code, $http_status, $request_id, $details );
			case 403:
				return new KemyPay_WC_Permission_Exception( $message, $code, $http_status, $request_id, $details );
			case 404:
				return new KemyPay_WC_Not_Found_Exception( $message, $code, $http_status, $request_id, $details );
			case 429:
				return new KemyPay_WC_Rate_Limit_Exception( $message, $code, $http_status, $request_id, $details );
		}
		return new KemyPay_WC_Api_Exception( $message, $code, $http_status, $request_id, $details );
	}
}

/** 400 / 422: a field is missing or invalid (`details` says which). */
class KemyPay_WC_Invalid_Request_Exception extends KemyPay_WC_Api_Exception {}

/** 401: wrong, revoked or publishable key. */
class KemyPay_WC_Authentication_Exception extends KemyPay_WC_Api_Exception {}

/** 403: not allowed (IP address not allowed, business not verified yet…). */
class KemyPay_WC_Permission_Exception extends KemyPay_WC_Api_Exception {}

/** 404: unknown object in the mode of the key. */
class KemyPay_WC_Not_Found_Exception extends KemyPay_WC_Api_Exception {}

/** 409 IDEMPOTENCY_CONFLICT: the reference was already used with another body. */
class KemyPay_WC_Idempotency_Exception extends KemyPay_WC_Api_Exception {}

/** 429: too many calls. */
class KemyPay_WC_Rate_Limit_Exception extends KemyPay_WC_Api_Exception {

	/**
	 * Seconds to wait before the next call, when the API says it.
	 *
	 * @return int|null
	 */
	public function get_retry_after() {
		$details = $this->get_details();
		return isset( $details['retry_after'] ) && is_numeric( $details['retry_after'] ) ? (int) $details['retry_after'] : null;
	}
}

/** The API could not be reached, or did not answer in time (`NETWORK_ERROR`, `TIMEOUT`). */
class KemyPay_WC_Connection_Exception extends KemyPay_WC_Api_Exception {}

/** A webhook delivery with a missing, wrong, too old or too new signature. */
class KemyPay_WC_Signature_Exception extends Exception {}

/** A wrong argument given to the client (for example a publishable key, or a float amount). */
class KemyPay_WC_Invalid_Argument_Exception extends InvalidArgumentException {}

/**
 * Masks anything that looks like a KemyPay key or webhook secret.
 */
final class KemyPay_WC_Redactor {

	/**
	 * Masks keys (`sk_…`, `pk_…`) and webhook secrets (`whsec_…`).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function clean( $text ) {
		$text = (string) preg_replace( '/\b(sk|pk)_(test|live)_[A-Za-z0-9_\-]+/', '$1_$2_***', (string) $text );
		return (string) preg_replace( '/\bwhsec_[A-Za-z0-9_\-]+/', 'whsec_***', $text );
	}
}
