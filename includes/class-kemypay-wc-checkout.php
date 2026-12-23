<?php
/**
 * Creates (or reuses) the KemyPay payment session of an order and gives the hosted page URL.
 *
 * @package KemyPay_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Payment session of a WooCommerce order.
 */
class KemyPay_WC_Checkout {

	/** Order meta: every session created for the order (id, amount, currency, url, expires_at, mode). */
	const META_SESSIONS = '_kemypay_sessions';

	/** An open session is reused only if it stays payable at least this many seconds. */
	const REUSE_MARGIN = 120;

	/** The 38 languages of the hosted page. */
	const LANGUAGES = array( 'en', 'fr', 'ar', 'be', 'bg', 'bn', 'cs', 'da', 'de', 'el', 'es', 'et', 'fi', 'fil', 'he', 'hi', 'hu', 'id', 'it', 'ja', 'ko', 'lt', 'lv', 'nb', 'nl', 'pl', 'pt', 'ro', 'ru', 'sk', 'sl', 'sv', 'sw', 'th', 'tr', 'uk', 'vi', 'zh' );

	/**
	 * API client.
	 *
	 * @var KemyPay_WC_Api_Client
	 */
	private $client;

	/**
	 * Settings: `methods` (string[]), `reference_prefix`, `language` (`browser`|`store`), `locale`, `send_email`
	 * (bool), `return_url`, `cancel_url`, `now` (tests).
	 *
	 * @var array
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param KemyPay_WC_Api_Client $client   API client.
	 * @param array                 $settings Settings.
	 */
	public function __construct( KemyPay_WC_Api_Client $client, array $settings ) {
		$this->client   = $client;
		$this->settings = $settings;
	}

	/**
	 * Gives the hosted page URL where the customer pays the order. Reuses the last session while it is open and the
	 * order did not change; otherwise creates a new one (new reference, so a changed order never conflicts).
	 *
	 * @param WC_Order $order Order.
	 * @return string Hosted page URL.
	 * @throws KemyPay_WC_Api_Exception When KemyPay refuses the session.
	 * @throws KemyPay_WC_Invalid_Argument_Exception When the order total cannot be sent.
	 */
	public function payment_url( $order ) {
		$currency = strtoupper( (string) $order->get_currency() );
		$total    = $order->get_total( 'edit' );
		if ( ! is_string( $total ) ) {
			$total = wc_format_decimal( $total, wc_get_price_decimals() );
		}
		$amount   = KemyPay_WC_Amount::from_total( $total, $currency );
		$sessions = self::sessions( $order );
		$now      = isset( $this->settings['now'] ) ? (int) $this->settings['now'] : time();

		$last = end( $sessions );
		if ( is_array( $last ) && ! empty( $last['url'] ) && $last['currency'] === $currency
			&& KemyPay_WC_Amount::equals( $last['amount'], $amount ) && $last['mode'] === $this->client->get_mode()
			&& strtotime( (string) $last['expires_at'] ) > $now + self::REUSE_MARGIN ) {
			return $this->with_language( $last['url'] );
		}

		$session = $this->client->create_payment_session( $this->session_params( $order, $amount, $currency, count( $sessions ) + 1 ) );

		$sessions[] = array(
			'id'         => (string) $session['id'],
			'amount'     => (string) $session['amount'],
			'currency'   => strtoupper( (string) $session['currency'] ),
			'url'        => isset( $session['url'] ) ? (string) $session['url'] : '',
			'expires_at' => isset( $session['expires_at'] ) ? (string) $session['expires_at'] : '',
			'mode'       => isset( $session['mode'] ) ? (string) $session['mode'] : $this->client->get_mode(),
		);
		$order->update_meta_data( self::META_SESSIONS, $sessions );
		$order->save();

		/* translators: 1: payment session id, 2: "test" or "live". */
		$order->add_order_note( sprintf( __( 'KemyPay payment session %1$s created (%2$s mode). The customer was sent to the KemyPay payment page.', 'kemypay-for-woocommerce' ), $session['id'], $this->client->get_mode() ) );

		return $this->with_language( (string) $session['url'] );
	}

	/**
	 * Body of POST /v1/payment-sessions for the order.
	 *
	 * @param WC_Order $order    Order.
	 * @param string   $amount   Amount string.
	 * @param string   $currency Currency.
	 * @param int      $attempt  Number of the session for this order (1, 2…).
	 * @return array
	 */
	public function session_params( $order, $amount, $currency, $attempt ) {
		$params  = array(
			'amount'      => $amount,
			'currency'    => $currency,
			'reference'   => substr( $this->reference_prefix() . $order->get_id() . '-' . (int) $attempt, 0, 100 ),
			/* translators: %s: order number. */
			'description' => mb_substr( sprintf( __( 'Order #%s', 'kemypay-for-woocommerce' ), $order->get_order_number() ), 0, 200 ),
			'return_url'  => isset( $this->settings['return_url'] ) ? $this->settings['return_url'] : $order->get_checkout_order_received_url(),
			'cancel_url'  => isset( $this->settings['cancel_url'] ) ? $this->settings['cancel_url'] : wc_get_checkout_url(),
			'metadata'    => array(
				'order_id' => (string) $order->get_id(),
				'source'   => 'woocommerce',
			),
		);
		$methods = $this->methods();
		if ( array() !== $methods ) {
			$params['methods'] = $methods;
		}
		$email = (string) $order->get_billing_email();
		if ( ! empty( $this->settings['send_email'] ) && '' !== $email && strlen( $email ) <= 180 ) {
			$params['customer_email'] = $email;
		}
		return $params;
	}

	/**
	 * `methods` to send: empty when every method is allowed (the KemyPay default: crypto and mobile money).
	 *
	 * @return string[]
	 */
	public function methods() {
		$chosen = isset( $this->settings['methods'] ) ? array_values( array_intersect( array( 'crypto', 'mobile_money' ), (array) $this->settings['methods'] ) ) : array();
		return 1 === count( $chosen ) ? $chosen : array();
	}

	/**
	 * Prefix of the references, unique per store so that two stores on one KemyPay account never collide.
	 *
	 * @return string
	 */
	private function reference_prefix() {
		$prefix = isset( $this->settings['reference_prefix'] ) ? (string) $this->settings['reference_prefix'] : 'wc-';
		$prefix = (string) preg_replace( '/[^A-Za-z0-9._:\-]/', '', $prefix );
		return '' === $prefix ? 'wc-' : $prefix;
	}

	/**
	 * Adds `&lang=` to the hosted page URL when the store language must be forced.
	 *
	 * @param string $url Hosted page URL.
	 * @return string
	 */
	private function with_language( $url ) {
		if ( empty( $this->settings['language'] ) || 'store' !== $this->settings['language'] || empty( $this->settings['locale'] ) ) {
			return $url;
		}
		$locale = strtolower( (string) $this->settings['locale'] );
		$lang   = 0 === strpos( $locale, 'fil' ) ? 'fil' : substr( $locale, 0, 2 );
		if ( 'no' === $lang || 'nn' === $lang ) {
			$lang = 'nb';
		}
		if ( ! in_array( $lang, self::LANGUAGES, true ) ) {
			return $url;
		}
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . 'lang=' . $lang;
	}

	/**
	 * Sessions stored on the order.
	 *
	 * @param WC_Order $order Order.
	 * @return array[]
	 */
	public static function sessions( $order ) {
		$sessions = $order->get_meta( self::META_SESSIONS, true );
		return is_array( $sessions ) ? array_values( array_filter( $sessions, 'is_array' ) ) : array();
	}

	/**
	 * Default reference prefix of this store: "wc-" and 6 characters derived from the site URL.
	 *
	 * @param string $site_url Site URL.
	 * @return string
	 */
	public static function default_reference_prefix( $site_url ) {
		return 'wc-' . substr( hash( 'sha256', (string) $site_url ), 0, 6 ) . '-';
	}
}
