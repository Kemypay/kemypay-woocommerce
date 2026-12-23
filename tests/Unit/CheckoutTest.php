<?php

namespace KemyPay\WooCommerce\Tests\Unit;

use KemyPay\WooCommerce\Tests\KemyPayTestCase;

final class CheckoutTest extends KemyPayTestCase {

	private function checkout( array $settings = array(), $key = self::SECRET_KEY ) {
		return new \KemyPay_WC_Checkout(
			new \KemyPay_WC_Api_Client( $key, $this->transport() ),
			array_merge(
				array(
					'methods'          => array( 'crypto', 'mobile_money' ),
					'reference_prefix' => 'wc-abc123-',
					'language'         => 'browser',
					'locale'           => 'fr_FR',
					'send_email'       => true,
					'now'              => self::NOW,
				),
				$settings
			)
		);
	}

	public function test_creates_the_session_and_stores_it_on_the_order() {
		$order = $this->order();
		$this->queue_session();

		$url = $this->checkout()->payment_url( $order );

		$this->assertSame( 'https://kemypay.com/pay/session/' . self::SESSION_ID . '?t=fake', $url );
		$body = json_decode( $this->calls[0]['body'], true );
		$this->assertSame( '49.00', $body['amount'] );
		$this->assertSame( 'USD', $body['currency'] );
		$this->assertSame( 'wc-abc123-1042-1', $body['reference'] );
		$this->assertSame( 'Order #1042', $body['description'] );
		$this->assertSame( array( 'order_id' => '1042', 'source' => 'woocommerce' ), $body['metadata'] );
		$this->assertSame( 'customer@example.com', $body['customer_email'] );
		$this->assertStringStartsWith( 'https://shop.example/checkout/order-received/1042/', $body['return_url'] );
		$this->assertSame( 'https://shop.example/checkout/', $body['cancel_url'] );
		$this->assertArrayNotHasKey( 'methods', $body, 'Both methods = the KemyPay default: methods is left out' );

		$stored = \KemyPay_WC_Checkout::sessions( $order );
		$this->assertCount( 1, $stored );
		$this->assertSame( self::SESSION_ID, $stored[0]['id'] );
		$this->assertSame( '49.00', $stored[0]['amount'] );
		$this->assertSame( 1, $order->saves );
		$this->assertStringContainsString( self::SESSION_ID, $order->notes[0] );
	}

	public function test_sends_only_the_chosen_method() {
		$order = $this->order();
		$this->queue_session();
		$this->checkout( array( 'methods' => array( 'crypto' ) ) )->payment_url( $order );
		$this->assertSame( array( 'crypto' ), json_decode( $this->calls[0]['body'], true )['methods'] );
	}

	public function test_can_leave_out_the_customer_email() {
		$order = $this->order();
		$this->queue_session();
		$this->checkout( array( 'send_email' => false ) )->payment_url( $order );
		$this->assertArrayNotHasKey( 'customer_email', json_decode( $this->calls[0]['body'], true ) );
	}

	public function test_zero_decimal_currency_is_sent_without_decimals() {
		$order           = $this->order();
		$order->currency = 'XAF';
		$order->total    = '5000.00';
		$this->queue_session( array( 'amount' => '5000.00', 'currency' => 'XAF' ) );
		$this->checkout()->payment_url( $order );
		$this->assertSame( '5000', json_decode( $this->calls[0]['body'], true )['amount'] );
	}

	public function test_reuses_the_open_session_of_an_unchanged_order() {
		$order = $this->order_with_session();
		$url   = $this->checkout()->payment_url( $order );
		$this->assertSame( array(), $this->calls, 'No new session while the last one is open' );
		$this->assertStringContainsString( self::SESSION_ID, $url );
	}

	public function test_creates_a_new_session_with_a_new_reference_when_the_order_changed() {
		$order        = $this->order_with_session();
		$order->total = '59.00';
		$this->queue_session( array( 'id' => '11111111-2222-3333-4444-555555555555', 'amount' => '59.00' ) );

		$this->checkout()->payment_url( $order );

		$this->assertSame( 'wc-abc123-1042-2', json_decode( $this->calls[0]['body'], true )['reference'] );
		$this->assertCount( 2, \KemyPay_WC_Checkout::sessions( $order ), 'The old session stays known: a late payment still counts' );
	}

	public function test_creates_a_new_session_when_the_last_one_is_about_to_expire() {
		$order = $this->order_with_session( 1042, array( 'expires_at' => gmdate( 'c', self::NOW + 60 ) ) );
		$this->queue_session( array( 'id' => '11111111-2222-3333-4444-555555555555' ) );
		$this->checkout()->payment_url( $order );
		$this->assertCount( 1, $this->calls );
	}

	public function test_creates_a_new_session_when_the_mode_changed() {
		$order = $this->order_with_session();
		$this->queue_session( array( 'id' => '11111111-2222-3333-4444-555555555555', 'mode' => 'live' ) );
		$this->checkout( array(), self::LIVE_KEY )->payment_url( $order );
		$this->assertCount( 1, $this->calls );
	}

	public function test_forces_the_store_language_when_asked() {
		$order = $this->order_with_session();
		$this->assertStringEndsWith( '?t=fake&lang=fr', $this->checkout( array( 'language' => 'store' ) )->payment_url( $order ) );
		$this->assertStringEndsWith( '&lang=nb', $this->checkout( array( 'language' => 'store', 'locale' => 'nn_NO' ) )->payment_url( $order ) );
		$this->assertStringEndsWith( '?t=fake', $this->checkout( array( 'language' => 'store', 'locale' => 'xx_YY' ) )->payment_url( $order ) );
		$this->assertStringEndsWith( '?t=fake', $this->checkout( array( 'language' => 'browser' ) )->payment_url( $order ) );
	}

	public function test_the_reference_prefix_is_cleaned_and_unique_per_store() {
		$this->assertSame( 'wc-', substr( \KemyPay_WC_Checkout::default_reference_prefix( 'https://shop.example' ), 0, 3 ) );
		$this->assertNotSame(
			\KemyPay_WC_Checkout::default_reference_prefix( 'https://shop.example' ),
			\KemyPay_WC_Checkout::default_reference_prefix( 'https://other.example' )
		);
		$order  = $this->order();
		$params = $this->checkout( array( 'reference_prefix' => 'my shop/#' ) )->session_params( $order, '49.00', 'USD', 1 );
		$this->assertSame( 'myshop1042-1', $params['reference'] );
	}

	public function test_api_errors_reach_the_caller_and_store_nothing() {
		$order = $this->order();
		$this->queue_error( 422, 'VALIDATION_ERROR', 'Crypto needs at least 1 USD.', array( 'methods' => 'crypto: amount too small' ) );
		try {
			$this->checkout()->payment_url( $order );
			$this->fail( 'No error' );
		} catch ( \KemyPay_WC_Invalid_Request_Exception $e ) {
			$this->assertSame( array(), \KemyPay_WC_Checkout::sessions( $order ) );
		}
	}
}
