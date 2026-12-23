<?php
/**
 * KemyPay payment gateway for WooCommerce: hosted payment page, crypto first, then mobile money.
 *
 * @package KemyPay_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * KemyPay gateway.
 */
class KemyPay_WC_Gateway extends WC_Payment_Gateway {

	/** Gateway id (also the WC API endpoint: /?wc-api=kemypay). */
	const ID = 'kemypay';

	/** Log source in WooCommerce → Status → Logs. */
	const LOG_SOURCE = 'kemypay';

	/** A lock older than this many seconds is considered abandoned. */
	const LOCK_TTL = 60;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = self::ID;
		$this->has_fields         = false;
		$this->method_title       = __( 'KemyPay', 'kemypay-for-woocommerce' );
		$this->method_description = __( 'Get paid in crypto by customers anywhere in the world, and by mobile money where that is how they pay. Customers pay on a secure KemyPay page, in their own language.', 'kemypay-for-woocommerce' );
		$this->supports           = array( 'products' );
		$this->icon               = apply_filters( 'kemypay_wc_icon', '' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );
		$this->enabled     = $this->get_option( 'enabled' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_api_' . $this->id, array( $this, 'handle_webhook' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page' ) );
	}

	/**
	 * Settings fields.
	 */
	public function init_form_fields() {
		$webhook_url = function_exists( 'WC' ) && WC() ? WC()->api_request_url( self::ID ) : home_url( '/?wc-api=' . self::ID );

		$this->form_fields = array(
			'enabled'             => array(
				'title'   => __( 'Enable', 'kemypay-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Accept crypto and mobile money with KemyPay', 'kemypay-for-woocommerce' ),
				'default' => 'no',
			),
			'title'               => array(
				'title'       => __( 'Title', 'kemypay-for-woocommerce' ),
				'type'        => 'safe_text',
				'description' => __( 'What the customer sees at checkout.', 'kemypay-for-woocommerce' ),
				'default'     => __( 'Crypto or mobile money', 'kemypay-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'description'         => array(
				'title'       => __( 'Description', 'kemypay-for-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'Shown under the title at checkout.', 'kemypay-for-woocommerce' ),
				'default'     => __( 'Pay with USDT, USDC, BTC, ETH and more from any wallet, or by mobile money. You will finish on a secure KemyPay page.', 'kemypay-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'methods'             => array(
				'title'       => __( 'Payment methods', 'kemypay-for-woocommerce' ),
				'type'        => 'multiselect',
				'class'       => 'wc-enhanced-select',
				'options'     => array(
					'crypto'       => __( 'Crypto (worldwide)', 'kemypay-for-woocommerce' ),
					'mobile_money' => __( 'Mobile money', 'kemypay-for-woocommerce' ),
				),
				'default'     => array( 'crypto', 'mobile_money' ),
				'description' => __( 'Keep both to let the customer choose. Crypto is offered for amounts of at least 1 USD; mobile money when an operator takes the order currency.', 'kemypay-for-woocommerce' ),
			),
			'keys'                => array(
				'title'       => __( 'API keys and webhook', 'kemypay-for-woocommerce' ),
				'type'        => 'title',
				/* translators: %s: webhook URL. */
				'description' => sprintf( __( 'Find your keys in your KemyPay space, Developers → API keys. Then add this webhook URL in Developers → Webhooks, tick the payment_session.* events and paste the signing secret below: %s', 'kemypay-for-woocommerce' ), '<br><code>' . esc_html( $webhook_url ) . '</code>' ),
			),
			'testmode'            => array(
				'title'       => __( 'Test mode', 'kemypay-for-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Use the test keys (no real money moves)', 'kemypay-for-woocommerce' ),
				'default'     => 'yes',
				'description' => __( 'Test sessions show a "Test mode" banner on the payment page.', 'kemypay-for-woocommerce' ),
			),
			'test_secret_key'     => array(
				'title'       => __( 'Test secret key', 'kemypay-for-woocommerce' ),
				'type'        => 'password',
				'placeholder' => 'sk_test_…',
				'default'     => '',
			),
			'test_webhook_secret' => array(
				'title'       => __( 'Test webhook signing secret', 'kemypay-for-woocommerce' ),
				'type'        => 'password',
				'placeholder' => 'whsec_…',
				'default'     => '',
			),
			'live_secret_key'     => array(
				'title'       => __( 'Live secret key', 'kemypay-for-woocommerce' ),
				'type'        => 'password',
				'placeholder' => 'sk_live_…',
				'default'     => '',
				'description' => __( 'Live payments need a business verified by the KemyPay team. If the IP allowlist of the key is on, add the IP address of this server to it.', 'kemypay-for-woocommerce' ),
			),
			'live_webhook_secret' => array(
				'title'       => __( 'Live webhook signing secret', 'kemypay-for-woocommerce' ),
				'type'        => 'password',
				'placeholder' => 'whsec_…',
				'default'     => '',
			),
			'advanced'            => array(
				'title' => __( 'Advanced', 'kemypay-for-woocommerce' ),
				'type'  => 'title',
			),
			'language'            => array(
				'title'       => __( 'Payment page language', 'kemypay-for-woocommerce' ),
				'type'        => 'select',
				'options'     => array(
					'browser' => __( "The customer's browser language (recommended)", 'kemypay-for-woocommerce' ),
					'store'   => __( 'The language of this store', 'kemypay-for-woocommerce' ),
				),
				'default'     => 'browser',
				'description' => __( 'The payment page speaks 38 languages, and the customer can always change it.', 'kemypay-for-woocommerce' ),
			),
			'send_email'          => array(
				'title'   => __( 'Customer email', 'kemypay-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Send the billing email to KemyPay for the payment receipt', 'kemypay-for-woocommerce' ),
				'default' => 'yes',
			),
			'reference_prefix'    => array(
				'title'       => __( 'Reference prefix', 'kemypay-for-woocommerce' ),
				'type'        => 'text',
				'default'     => KemyPay_WC_Checkout::default_reference_prefix( home_url() ),
				'description' => __( 'Added before the order number in the KemyPay reference. Keep it unique if several stores share one KemyPay account.', 'kemypay-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'debug'               => array(
				'title'   => __( 'Debug log', 'kemypay-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Log events in WooCommerce → Status → Logs (keys and secrets are never logged)', 'kemypay-for-woocommerce' ),
				'default' => 'no',
			),
		);
	}

	/**
	 * Saves the settings and warns about keys that cannot work.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		$saved  = parent::process_admin_options();
		$checks = array(
			'test_secret_key'     => '/^sk_test_/',
			'live_secret_key'     => '/^sk_live_/',
			'test_webhook_secret' => '/^whsec_/',
			'live_webhook_secret' => '/^whsec_/',
		);
		foreach ( $checks as $field => $pattern ) {
			$value = trim( (string) $this->get_option( $field ) );
			if ( '' !== $value && 1 !== preg_match( $pattern, $value ) ) {
				$message = 0 === strpos( $value, 'pk_' )
					/* translators: %s: field title. */
					? sprintf( __( '%s: this is a publishable key (pk_…). Paste the secret key (sk_…).', 'kemypay-for-woocommerce' ), $this->form_fields[ $field ]['title'] )
					/* translators: %s: field title. */
					: sprintf( __( '%s does not have the expected format. Copy it again from your KemyPay space.', 'kemypay-for-woocommerce' ), $this->form_fields[ $field ]['title'] );
				WC_Admin_Settings::add_error( $message );
			}
		}
		return $saved;
	}

	/**
	 * Available only with a secret key for the current mode.
	 *
	 * @return bool
	 */
	public function is_available() {
		return parent::is_available() && '' !== $this->secret_key();
	}

	/**
	 * Creates (or reuses) the payment session and sends the customer to the hosted page.
	 *
	 * @param int $order_id Order id.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return array( 'result' => 'failure' );
		}
		try {
			$url = $this->checkout()->payment_url( $order );
		} catch ( Exception $e ) {
			$code = $e instanceof KemyPay_WC_Api_Exception ? $e->get_error_code() . ', request ' . $e->get_request_id() : get_class( $e );
			$this->log( 'error', sprintf( 'Order %d: payment session refused (%s): %s', $order->get_id(), $code, $e->getMessage() ) );
			/* translators: %s: error code and request id. */
			$order->add_order_note( sprintf( __( 'KemyPay could not open the payment page (%s). See WooCommerce → Status → Logs, source "kemypay".', 'kemypay-for-woocommerce' ), $code ) );
			wc_add_notice( __( 'This payment method is not available for this order right now. Please try again in a moment or choose another payment method.', 'kemypay-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}
		return array(
			'result'   => 'success',
			'redirect' => $url,
		);
	}

	/**
	 * WC API endpoint: /?wc-api=kemypay.
	 */
	public function handle_webhook() {
		$payload   = (string) file_get_contents( 'php://input' );
		$signature = isset( $_SERVER['HTTP_X_KEMYPAY_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_KEMYPAY_SIGNATURE'] ) ) : '';
		$result    = $this->webhook_handler()->handle( $payload, $signature );
		status_header( $result['status'] );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode( array( 'message' => $result['message'] ) );
		exit;
	}

	/**
	 * Thank-you page: says the payment is being confirmed while the webhook has not arrived yet.
	 *
	 * @param int $order_id Order id.
	 */
	public function thankyou_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order && ! $order->is_paid() ) {
			echo '<p class="kemypay-pending woocommerce-info">' . esc_html__( 'Thank you! We are confirming your payment. You will receive an email as soon as it is confirmed: crypto payments can take a few minutes.', 'kemypay-for-woocommerce' ) . '</p>';
		}
	}

	/**
	 * Session logic for the current settings.
	 *
	 * @return KemyPay_WC_Checkout
	 */
	public function checkout() {
		return new KemyPay_WC_Checkout(
			new KemyPay_WC_Api_Client( $this->secret_key() ),
			array(
				'methods'          => (array) $this->get_option( 'methods', array( 'crypto', 'mobile_money' ) ),
				'reference_prefix' => $this->get_option( 'reference_prefix' ),
				'language'         => $this->get_option( 'language', 'browser' ),
				'locale'           => function_exists( 'determine_locale' ) ? determine_locale() : get_locale(),
				'send_email'       => 'yes' === $this->get_option( 'send_email', 'yes' ),
			)
		);
	}

	/**
	 * Webhook logic for the current settings. Both secrets are tried: a test event is accepted only with the test
	 * secret, a live event only with the live secret.
	 *
	 * @return KemyPay_WC_Webhook_Handler
	 */
	public function webhook_handler() {
		return new KemyPay_WC_Webhook_Handler(
			array(
				'live' => trim( (string) $this->get_option( 'live_webhook_secret' ) ),
				'test' => trim( (string) $this->get_option( 'test_webhook_secret' ) ),
			),
			'wc_get_order',
			array(
				'acquire' => array( __CLASS__, 'acquire_lock' ),
				'release' => array( __CLASS__, 'release_lock' ),
			),
			array( $this, 'log' )
		);
	}

	/**
	 * Secret key of the current mode.
	 *
	 * @return string
	 */
	public function secret_key() {
		$field = 'yes' === $this->get_option( 'testmode', 'yes' ) ? 'test_secret_key' : 'live_secret_key';
		return trim( (string) $this->get_option( $field ) );
	}

	/**
	 * Writes a log line (errors always, the rest only with the debug log on). Secrets are masked.
	 *
	 * @param string $level   Level.
	 * @param string $message Message.
	 */
	public function log( $level, $message ) {
		if ( 'error' !== $level && 'yes' !== $this->get_option( 'debug', 'no' ) ) {
			return;
		}
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->log( $level, KemyPay_WC_Redactor::clean( $message ), array( 'source' => self::LOG_SOURCE ) );
		}
	}

	/**
	 * Takes the lock of an order (atomic: add_option fails when the row exists).
	 *
	 * @param string $key Lock key.
	 * @return bool
	 */
	public static function acquire_lock( $key ) {
		$option = '_' . $key . '_lock';
		if ( add_option( $option, (string) time(), '', 'no' ) ) {
			return true;
		}
		$since = (int) get_option( $option );
		if ( $since > 0 && time() - $since > self::LOCK_TTL ) {
			delete_option( $option );
			return (bool) add_option( $option, (string) time(), '', 'no' );
		}
		return false;
	}

	/**
	 * Releases the lock of an order.
	 *
	 * @param string $key Lock key.
	 */
	public static function release_lock( $key ) {
		delete_option( '_' . $key . '_lock' );
	}
}
