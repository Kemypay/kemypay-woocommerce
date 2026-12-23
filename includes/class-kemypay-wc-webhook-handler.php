<?php
/**
 * Turns verified KemyPay webhooks into order updates. An order is marked paid ONLY here: never from the browser,
 * never from the return URL.
 *
 * @package KemyPay_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Webhook handler.
 */
class KemyPay_WC_Webhook_Handler {

	/** Order meta: ids of the events already processed (the last ones). */
	const META_EVENTS = '_kemypay_events';

	/** Order meta: id of the session that paid the order. */
	const META_PAID_SESSION = '_kemypay_paid_session';

	/** Event ids kept per order. */
	const MAX_EVENTS = 50;

	/**
	 * Signing secrets by mode: array( 'test' => 'whsec_…', 'live' => 'whsec_…' ).
	 *
	 * @var array
	 */
	private $secrets;

	/**
	 * Loads an order: function ( int $order_id ): WC_Order|false.
	 *
	 * @var callable
	 */
	private $load_order;

	/**
	 * Takes a lock: function ( string $key ): bool. Releases it: function ( string $key ).
	 *
	 * @var callable[]
	 */
	private $lock;

	/**
	 * Writes a log line: function ( string $level, string $message ).
	 *
	 * @var callable
	 */
	private $log;

	/**
	 * Current Unix time (tests).
	 *
	 * @var int|null
	 */
	private $now;

	/**
	 * Constructor.
	 *
	 * @param array         $secrets    Signing secrets by mode.
	 * @param callable      $load_order Order loader.
	 * @param callable[]    $lock       array( 'acquire' => callable, 'release' => callable ).
	 * @param callable|null $log        Logger.
	 * @param int|null      $now        Current time (tests).
	 */
	public function __construct( array $secrets, $load_order, array $lock, $log = null, $now = null ) {
		$this->secrets    = array_filter( $secrets, 'strlen' );
		$this->load_order = $load_order;
		$this->lock       = $lock;
		$this->log        = null !== $log ? $log : static function () {};
		$this->now        = $now;
	}

	/**
	 * Handles one delivery.
	 *
	 * @param string      $payload          Raw body.
	 * @param string|null $signature_header X-KemyPay-Signature.
	 * @return array{status: int, message: string} HTTP status to answer, and a short message.
	 */
	public function handle( $payload, $signature_header ) {
		if ( array() === $this->secrets ) {
			$this->log( 'error', 'Webhook refused: no signing secret is set in the KemyPay settings.' );
			return $this->answer( 500, 'Webhook secret not configured' );
		}

		$event = null;
		$mode  = null;
		foreach ( $this->secrets as $secret_mode => $secret ) {
			try {
				$event = KemyPay_WC_Webhook::construct_event( $payload, $signature_header, $secret, KemyPay_WC_Webhook::DEFAULT_TOLERANCE, $this->now );
				$mode  = $secret_mode;
				break;
			} catch ( KemyPay_WC_Signature_Exception $e ) {
				continue;
			} catch ( UnexpectedValueException $e ) {
				$this->log( 'warning', 'Webhook refused: ' . $e->getMessage() );
				return $this->answer( 400, 'Not a KemyPay event' );
			}
		}
		if ( null === $event ) {
			$this->log( 'warning', 'Webhook refused: invalid, missing or expired signature.' );
			return $this->answer( 400, 'Invalid signature' );
		}
		if ( isset( $event['mode'] ) && $event['mode'] !== $mode ) {
			$this->log( 'warning', sprintf( 'Webhook %s refused: a %s event signed with the %s secret.', $event['id'], $event['mode'], $mode ) );
			return $this->answer( 400, 'Mode mismatch' );
		}

		$type = $event['type'];
		if ( 0 !== strpos( $type, 'payment_session.' ) ) {
			return $this->answer( 200, 'Ignored event type' );
		}
		$session = isset( $event['data'] ) && is_array( $event['data'] ) ? $event['data'] : array();
		$order   = $this->find_order( $session );
		if ( null === $order ) {
			$this->log( 'info', sprintf( 'Webhook %s (%s) ignored: the session %s is not one of this store.', $event['id'], $type, isset( $session['id'] ) ? (string) $session['id'] : '?' ) );
			return $this->answer( 200, 'Not a session of this store' );
		}

		$lock_key = 'kemypay_order_' . $order->get_id();
		if ( ! call_user_func( $this->lock['acquire'], $lock_key ) ) {
			return $this->answer( 409, 'Order busy, retry later' );
		}
		try {
			$order = $this->reload( $order );
			if ( in_array( $event['id'], $this->processed_events( $order ), true ) ) {
				return $this->answer( 200, 'Already processed' );
			}
			switch ( $type ) {
				case 'payment_session.completed':
					$this->on_completed( $order, $session, $mode );
					break;
				case 'payment_session.payment_failed':
					$reason = isset( $session['failure_code'] ) && is_string( $session['failure_code'] ) ? $session['failure_code'] : 'unknown';
					/* translators: 1: session id, 2: failure code. */
					$order->add_order_note( sprintf( __( 'KemyPay: a mobile money attempt failed for session %1$s (%2$s). The customer can try again.', 'kemypay-for-woocommerce' ), $session['id'], $reason ) );
					break;
				case 'payment_session.expired':
				case 'payment_session.cancelled':
					if ( ! $order->is_paid() ) {
						$order->add_order_note(
							sprintf(
								/* translators: 1: session id, 2: "expired" or "cancelled". */
								__( 'KemyPay: payment session %1$s %2$s without payment. A payment that still arrives will be recorded.', 'kemypay-for-woocommerce' ),
								$session['id'],
								'payment_session.expired' === $type ? __( 'expired', 'kemypay-for-woocommerce' ) : __( 'was cancelled', 'kemypay-for-woocommerce' )
							)
						);
					}
					break;
			}
			$this->remember_event( $order, $event['id'] );
			return $this->answer( 200, 'OK' );
		} finally {
			call_user_func( $this->lock['release'], $lock_key );
		}
	}

	/**
	 * `payment_session.completed`: checks the session against the order, then marks the order paid once.
	 *
	 * @param WC_Order $order   Order.
	 * @param array    $session Session from the event.
	 * @param string   $mode    `test` or `live`.
	 */
	private function on_completed( $order, array $session, $mode ) {
		$session_id = (string) $session['id'];
		$stored     = $this->stored_session( $order, $session_id );
		$payment    = isset( $session['payment'] ) && is_array( $session['payment'] ) ? $session['payment'] : array();
		$method     = isset( $payment['method'] ) && is_string( $payment['method'] ) ? $payment['method'] : '';
		$crypto     = isset( $payment['crypto_status'] ) && is_string( $payment['crypto_status'] ) ? $payment['crypto_status'] : '';
		$label      = $this->method_label( $method, $mode );

		if ( $order->is_paid() ) {
			if ( (string) $order->get_meta( self::META_PAID_SESSION, true ) !== $session_id ) {
				/* translators: 1: session id, 2: payment method. */
				$order->add_order_note( sprintf( __( 'KemyPay: a second payment was received for this already paid order (session %1$s, %2$s). Check it in your KemyPay space and settle it with the customer.', 'kemypay-for-woocommerce' ), $session_id, $label ) );
				$this->log( 'warning', sprintf( 'Order %d: second payment received (session %s).', $order->get_id(), $session_id ) );
			}
			return;
		}

		$currency = isset( $session['currency'] ) ? strtoupper( (string) $session['currency'] ) : '';
		$amount   = isset( $session['amount'] ) ? (string) $session['amount'] : '';
		$total    = $order->get_total( 'edit' );
		$total    = is_string( $total ) ? $total : wc_format_decimal( $total, wc_get_price_decimals() );
		$problem  = '';
		if ( $stored['currency'] !== $currency || strtoupper( (string) $order->get_currency() ) !== $currency ) {
			$problem = sprintf( 'currency %s, expected %s', $currency, strtoupper( (string) $order->get_currency() ) );
		} elseif ( ! KemyPay_WC_Amount::equals( $amount, $stored['amount'] ) || ! KemyPay_WC_Amount::equals( $amount, $total ) ) {
			$problem = sprintf( 'amount %s %s, order total %s %s', $amount, $currency, $total, strtoupper( (string) $order->get_currency() ) );
		} elseif ( 'wrong_amount' === $crypto ) {
			$problem = 'the customer sent less crypto than the amount due';
		}

		if ( '' !== $problem ) {
			/* translators: 1: session id, 2: what does not match. */
			$order->update_status( 'on-hold', sprintf( __( 'KemyPay: session %1$s is completed but does not match this order (%2$s). The order was NOT marked paid: check the payment in your KemyPay space.', 'kemypay-for-woocommerce' ), $session_id, $problem ) );
			$this->log( 'warning', sprintf( 'Order %d not marked paid: %s (session %s).', $order->get_id(), $problem, $session_id ) );
			return;
		}

		$order->update_meta_data( self::META_PAID_SESSION, $session_id );
		$order->payment_complete( $session_id );
		/* translators: 1: payment method, 2: session id. */
		$note = sprintf( __( 'KemyPay: payment received by %1$s (session %2$s).', 'kemypay-for-woocommerce' ), $label, $session_id );
		if ( 'paid_over' === $crypto ) {
			$note .= ' ' . __( 'The customer sent more crypto than the amount due: the difference is in your KemyPay balance.', 'kemypay-for-woocommerce' );
		}
		$order->add_order_note( $note );
	}

	/**
	 * Finds the order of a session: the order id from the metadata, and the session must be one the order created.
	 *
	 * @param array $session Session from the event.
	 * @return WC_Order|null
	 */
	private function find_order( array $session ) {
		if ( empty( $session['id'] ) || ! is_string( $session['id'] ) ) {
			return null;
		}
		$metadata = isset( $session['metadata'] ) && is_array( $session['metadata'] ) ? $session['metadata'] : array();
		$order_id = isset( $metadata['order_id'] ) ? (string) $metadata['order_id'] : '';
		if ( 1 !== preg_match( '/^\d{1,20}$/', $order_id ) ) {
			return null;
		}
		$order = call_user_func( $this->load_order, (int) $order_id );
		if ( ! $order || 'kemypay' !== $order->get_payment_method() ) {
			return null;
		}
		return null !== $this->stored_session( $order, $session['id'] ) ? $order : null;
	}

	/**
	 * Re-reads the order once the lock is held.
	 *
	 * @param WC_Order $order Order.
	 * @return WC_Order
	 */
	private function reload( $order ) {
		$fresh = call_user_func( $this->load_order, (int) $order->get_id() );
		return $fresh ? $fresh : $order;
	}

	/**
	 * The session as stored on the order when it was created.
	 *
	 * @param WC_Order $order      Order.
	 * @param string   $session_id Session id.
	 * @return array|null
	 */
	private function stored_session( $order, $session_id ) {
		foreach ( KemyPay_WC_Checkout::sessions( $order ) as $stored ) {
			if ( isset( $stored['id'] ) && hash_equals( (string) $stored['id'], (string) $session_id ) ) {
				return $stored;
			}
		}
		return null;
	}

	/**
	 * Events already processed for the order.
	 *
	 * @param WC_Order $order Order.
	 * @return string[]
	 */
	private function processed_events( $order ) {
		$events = $order->get_meta( self::META_EVENTS, true );
		return is_array( $events ) ? $events : array();
	}

	/**
	 * Remembers an event id.
	 *
	 * @param WC_Order $order    Order.
	 * @param string   $event_id Event id.
	 */
	private function remember_event( $order, $event_id ) {
		$events   = $this->processed_events( $order );
		$events[] = $event_id;
		$order->update_meta_data( self::META_EVENTS, array_slice( $events, -self::MAX_EVENTS ) );
		$order->save();
	}

	/**
	 * Readable payment method.
	 *
	 * @param string $method `crypto` or `mobile_money`.
	 * @param string $mode   `test` or `live`.
	 * @return string
	 */
	private function method_label( $method, $mode ) {
		$label = 'crypto' === $method ? __( 'crypto', 'kemypay-for-woocommerce' ) : ( 'mobile_money' === $method ? __( 'mobile money', 'kemypay-for-woocommerce' ) : $method );
		return 'test' === $mode ? $label . ' ' . __( '(test mode, no real money)', 'kemypay-for-woocommerce' ) : $label;
	}

	/**
	 * Log line.
	 *
	 * @param string $level   Level.
	 * @param string $message Message.
	 */
	private function log( $level, $message ) {
		call_user_func( $this->log, $level, KemyPay_WC_Redactor::clean( $message ) );
	}

	/**
	 * HTTP answer.
	 *
	 * @param int    $status  Status.
	 * @param string $message Message.
	 * @return array
	 */
	private function answer( $status, $message ) {
		return array(
			'status'  => $status,
			'message' => $message,
		);
	}
}
