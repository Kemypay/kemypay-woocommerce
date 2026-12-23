<?php

namespace KemyPay\WooCommerce\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Resets the stubbed WordPress state and gives helpers (fake transport, sessions, signed events).
 */
abstract class KemyPayTestCase extends TestCase {

	const SECRET_KEY     = 'sk_test_fake_9f8e7d6c5b4a';
	const LIVE_KEY       = 'sk_live_fake_1a2b3c4d5e6f';
	const WEBHOOK_SECRET = 'whsec_fake_test_0123456789';
	const LIVE_SECRET    = 'whsec_fake_live_9876543210';
	const SESSION_ID     = '6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10';
	const NOW            = 1766398800;

	/** @var array[] Calls seen by the fake transport. */
	protected $calls = array();

	/** @var array[] Responses the fake transport gives, in order. */
	protected $responses = array();

	protected function setUp(): void {
		$GLOBALS['kemypay_test'] = array(
			'options'             => array(),
			'orders'              => array(),
			'notices'             => array(),
			'logs'                => array(),
			'admin_errors'        => array(),
			'wp_remote_calls'     => array(),
			'wp_remote_responses' => array(),
		);
		$this->calls     = array();
		$this->responses = array();
	}

	/** Fake HTTP transport: records the call and gives the next queued response. */
	protected function transport() {
		return function ( $method, $url, array $headers, $body, $timeout ) {
			$this->calls[] = compact( 'method', 'url', 'headers', 'body', 'timeout' );
			$next          = array_shift( $this->responses );
			if ( $next instanceof \Exception ) {
				throw $next;
			}
			return $next;
		};
	}

	protected function queue( $status, array $envelope ) {
		$this->responses[] = array(
			'status'  => $status,
			'body'    => json_encode( $envelope ),
			'headers' => array(),
		);
	}

	protected function queue_session( array $overrides = array(), $status = 201 ) {
		$this->queue(
			$status,
			array(
				'success' => true,
				'data'    => $this->session( $overrides ),
				'meta'    => array( 'request_id' => 'a4f8e2c1b3d97056', 'mode' => 'test' ),
			)
		);
	}

	protected function queue_error( $status, $code, $message, array $details = array() ) {
		$this->queue(
			$status,
			array(
				'success' => false,
				'error'   => array( 'code' => $code, 'message' => $message, 'details' => $details ),
				'meta'    => array( 'request_id' => 'b71c09e4d2a35f18' ),
			)
		);
	}

	protected function session( array $overrides = array() ) {
		return array_merge(
			array(
				'id'           => self::SESSION_ID,
				'object'       => 'payment_session',
				'status'       => 'open',
				'amount'       => '49.00',
				'currency'     => 'USD',
				'reference'    => 'wc-abc123-1042-1',
				'metadata'     => array( 'order_id' => '1042', 'source' => 'woocommerce' ),
				'url'          => 'https://kemypay.com/pay/session/' . self::SESSION_ID . '?t=fake',
				'payment'      => null,
				'mode'         => 'test',
				'expires_at'   => gmdate( 'c', self::NOW + 900 ),
				'completed_at' => null,
			),
			$overrides
		);
	}

	protected function order( $id = 1042 ) {
		$order                                      = new \WC_Order( $id );
		$GLOBALS['kemypay_test']['orders'][ $id ] = $order;
		return $order;
	}

	/** An order that already has a stored KemyPay session, as process_payment leaves it. */
	protected function order_with_session( $id = 1042, array $session = array() ) {
		$order = $this->order( $id );
		$order->update_meta_data(
			\KemyPay_WC_Checkout::META_SESSIONS,
			array(
				array_merge(
					array(
						'id'         => self::SESSION_ID,
						'amount'     => '49.00',
						'currency'   => 'USD',
						'url'        => 'https://kemypay.com/pay/session/' . self::SESSION_ID . '?t=fake',
						'expires_at' => gmdate( 'c', self::NOW + 900 ),
						'mode'       => 'test',
					),
					$session
				),
			)
		);
		return $order;
	}

	/** A signed delivery: array( payload, header ). */
	protected function delivery( $type, array $data = array(), $mode = 'test', $secret = self::WEBHOOK_SECRET, $event_id = null ) {
		$event   = array(
			'id'         => null !== $event_id ? $event_id : 'evt_ps_' . str_replace( '-', '', self::SESSION_ID ) . '_' . substr( $type, strlen( 'payment_session.' ) ),
			'type'       => $type,
			'created_at' => '2026-12-22T10:07:41+00:00',
			'data'       => $this->session( array_merge( array( 'status' => 'completed' ), $data ) ),
			'mode'       => $mode,
		);
		$payload = json_encode( $event );
		return array( $payload, \KemyPay_WC_Webhook::generate_test_header( $payload, $secret, self::NOW ) );
	}

	protected function handler( array $secrets = array( 'test' => self::WEBHOOK_SECRET, 'live' => self::LIVE_SECRET ) ) {
		return new \KemyPay_WC_Webhook_Handler(
			$secrets,
			'wc_get_order',
			array(
				'acquire' => array( 'KemyPay_WC_Gateway', 'acquire_lock' ),
				'release' => array( 'KemyPay_WC_Gateway', 'release_lock' ),
			),
			function ( $level, $message ) {
				$GLOBALS['kemypay_test']['logs'][] = array( $level, $message );
			},
			self::NOW
		);
	}
}
