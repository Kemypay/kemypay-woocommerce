<?php

namespace KemyPay\WooCommerce\Tests\Unit;

use KemyPay\WooCommerce\Tests\KemyPayTestCase;

final class WebhookHandlerTest extends KemyPayTestCase {

	private function completed( array $data = array(), $mode = 'test', $secret = self::WEBHOOK_SECRET, $event_id = null ) {
		$data = array_merge( array( 'payment' => array( 'method' => 'crypto', 'mobile_money_payment' => null, 'crypto_status' => 'paid' ) ), $data );
		return $this->delivery( 'payment_session.completed', $data, $mode, $secret, $event_id );
	}

	public function test_marks_the_order_paid_once() {
		$order = $this->order_with_session();
		list( $payload, $header ) = $this->completed();

		$first  = $this->handler()->handle( $payload, $header );
		$second = $this->handler()->handle( $payload, $header );

		$this->assertSame( 200, $first['status'] );
		$this->assertSame( 200, $second['status'] );
		$this->assertSame( 'Already processed', $second['message'] );
		$this->assertSame( array( self::SESSION_ID ), $order->payment_complete_calls );
		$this->assertSame( 'processing', $order->status );
		$this->assertSame( self::SESSION_ID, $order->get_meta( \KemyPay_WC_Webhook_Handler::META_PAID_SESSION ) );
		$this->assertStringContainsString( 'crypto (test mode, no real money)', end( $order->notes ) );
		$this->assertSame( array(), $GLOBALS['kemypay_test']['options'], 'The lock is released' );
	}

	public function test_mobile_money_payment_is_noted() {
		$order = $this->order_with_session();
		list( $payload, $header ) = $this->completed( array( 'payment' => array( 'method' => 'mobile_money', 'mobile_money_payment' => 'mm-1', 'crypto_status' => null ) ) );
		$this->handler()->handle( $payload, $header );
		$this->assertStringContainsString( 'by mobile money', end( $order->notes ) );
	}

	public function test_a_new_event_id_for_the_same_paid_session_does_nothing() {
		$order = $this->order_with_session();
		list( $payload, $header ) = $this->completed();
		$this->handler()->handle( $payload, $header );
		$notes = count( $order->notes );

		list( $payload, $header ) = $this->completed( array(), 'test', self::WEBHOOK_SECRET, 'evt_resent' );
		$this->handler()->handle( $payload, $header );

		$this->assertCount( 1, $order->payment_complete_calls );
		$this->assertCount( $notes, $order->notes );
	}

	public function test_a_second_paid_session_is_flagged_not_counted_twice() {
		$order = $this->order_with_session();
		$sessions   = \KemyPay_WC_Checkout::sessions( $order );
		$sessions[] = array_merge( $sessions[0], array( 'id' => '11111111-2222-3333-4444-555555555555' ) );
		$order->update_meta_data( \KemyPay_WC_Checkout::META_SESSIONS, $sessions );

		list( $payload, $header ) = $this->completed();
		$this->handler()->handle( $payload, $header );
		list( $payload, $header ) = $this->completed( array( 'id' => '11111111-2222-3333-4444-555555555555' ), 'test', self::WEBHOOK_SECRET, 'evt_other' );
		$this->handler()->handle( $payload, $header );

		$this->assertCount( 1, $order->payment_complete_calls );
		$this->assertStringContainsString( 'second payment', end( $order->notes ) );
	}

	public function test_an_amount_that_does_not_match_puts_the_order_on_hold() {
		$order = $this->order_with_session();
		list( $payload, $header ) = $this->completed( array( 'amount' => '1.00' ) );
		$result = $this->handler()->handle( $payload, $header );

		$this->assertSame( 200, $result['status'] );
		$this->assertSame( array(), $order->payment_complete_calls );
		$this->assertSame( 'on-hold', $order->status );
		$this->assertStringContainsString( 'NOT marked paid', end( $order->notes ) );
	}

	public function test_an_order_total_changed_after_the_session_is_not_marked_paid() {
		$order        = $this->order_with_session();
		$order->total = '99.00';
		list( $payload, $header ) = $this->completed();
		$this->handler()->handle( $payload, $header );
		$this->assertSame( array(), $order->payment_complete_calls );
		$this->assertSame( 'on-hold', $order->status );
	}

	public function test_a_currency_that_does_not_match_puts_the_order_on_hold() {
		$order = $this->order_with_session();
		list( $payload, $header ) = $this->completed( array( 'currency' => 'EUR' ) );
		$this->handler()->handle( $payload, $header );
		$this->assertSame( array(), $order->payment_complete_calls );
		$this->assertSame( 'on-hold', $order->status );
	}

	public function test_an_underpaid_crypto_session_is_not_marked_paid() {
		$order = $this->order_with_session();
		list( $payload, $header ) = $this->completed( array( 'payment' => array( 'method' => 'crypto', 'crypto_status' => 'wrong_amount' ) ) );
		$this->handler()->handle( $payload, $header );
		$this->assertSame( array(), $order->payment_complete_calls );
		$this->assertSame( 'on-hold', $order->status );
		$this->assertStringContainsString( 'less crypto', end( $order->notes ) );
	}

	public function test_an_overpaid_or_late_crypto_session_is_paid() {
		$order = $this->order_with_session();
		list( $payload, $header ) = $this->completed( array( 'payment' => array( 'method' => 'crypto', 'crypto_status' => 'paid_over' ) ) );
		$this->handler()->handle( $payload, $header );
		$this->assertCount( 1, $order->payment_complete_calls );
		$this->assertStringContainsString( 'more crypto', end( $order->notes ) );

		$late = $this->order_with_session( 1043 );
		list( $payload, $header ) = $this->completed( array( 'metadata' => array( 'order_id' => '1043' ), 'payment' => array( 'method' => 'crypto', 'crypto_status' => 'paid_late' ) ), 'test', self::WEBHOOK_SECRET, 'evt_late' );
		$this->handler()->handle( $payload, $header );
		$this->assertCount( 1, $late->payment_complete_calls );
	}

	public function test_a_cancelled_order_paid_late_is_still_recorded() {
		$order         = $this->order_with_session();
		$order->status = 'cancelled';
		list( $payload, $header ) = $this->completed();
		$this->handler()->handle( $payload, $header );
		$this->assertCount( 1, $order->payment_complete_calls );
	}

	public function test_a_bad_signature_is_refused() {
		$order = $this->order_with_session();
		list( $payload ) = $this->completed();
		$result = $this->handler()->handle( $payload, 't=' . self::NOW . ',v1=' . str_repeat( '0', 64 ) );
		$this->assertSame( 400, $result['status'] );
		$this->assertSame( array(), $order->payment_complete_calls );
	}

	public function test_a_test_event_needs_the_test_secret() {
		$order = $this->order_with_session();
		list( $payload, $header ) = $this->completed( array(), 'test', self::LIVE_SECRET );
		$result = $this->handler()->handle( $payload, $header );
		$this->assertSame( 400, $result['status'] );
		$this->assertSame( 'Mode mismatch', $result['message'] );
		$this->assertSame( array(), $order->payment_complete_calls );
	}

	public function test_without_secret_the_webhook_fails_loudly() {
		$this->order_with_session();
		list( $payload, $header ) = $this->completed();
		$result = $this->handler( array( 'test' => '', 'live' => '' ) )->handle( $payload, $header );
		$this->assertSame( 500, $result['status'] );
	}

	public function test_sessions_of_other_stores_are_ignored() {
		$order = $this->order_with_session();
		list( $payload, $header ) = $this->completed( array( 'id' => '99999999-2222-3333-4444-555555555555' ) );
		$this->assertSame( 'Not a session of this store', $this->handler()->handle( $payload, $header )['message'] );

		list( $payload, $header ) = $this->completed( array( 'metadata' => array( 'order_id' => '7' ) ) );
		$this->assertSame( 200, $this->handler()->handle( $payload, $header )['status'] );

		list( $payload, $header ) = $this->completed( array( 'metadata' => array() ) );
		$this->assertSame( 200, $this->handler()->handle( $payload, $header )['status'] );

		$order->payment_method = 'bacs';
		list( $payload, $header ) = $this->completed();
		$this->assertSame( 'Not a session of this store', $this->handler()->handle( $payload, $header )['message'] );
		$this->assertSame( array(), $order->payment_complete_calls );
	}

	public function test_other_event_types_are_acknowledged() {
		list( $payload, $header ) = $this->delivery( 'crypto.payment.paid' );
		$this->assertSame( 'Ignored event type', $this->handler()->handle( $payload, $header )['message'] );
	}

	public function test_expired_cancelled_and_failed_add_a_note_only() {
		$order = $this->order_with_session();
		foreach ( array( 'payment_session.expired', 'payment_session.cancelled', 'payment_session.payment_failed' ) as $type ) {
			list( $payload, $header ) = $this->delivery( $type, array( 'failure_code' => 'insufficient_balance' ) );
			$this->assertSame( 200, $this->handler()->handle( $payload, $header )['status'] );
		}
		$this->assertSame( 'pending', $order->status );
		$this->assertCount( 3, $order->notes );
		$this->assertStringContainsString( 'insufficient_balance', $order->notes[2] );
	}

	public function test_a_busy_order_asks_kemypay_to_retry() {
		$this->order_with_session();
		add_option( '_kemypay_order_1042_lock', (string) time() );
		list( $payload, $header ) = $this->completed();
		$this->assertSame( 409, $this->handler()->handle( $payload, $header )['status'] );
	}

	public function test_an_abandoned_lock_is_taken_over() {
		$this->order_with_session();
		add_option( '_kemypay_order_1042_lock', (string) ( time() - 3600 ) );
		$this->assertTrue( \KemyPay_WC_Gateway::acquire_lock( 'kemypay_order_1042' ) );
	}
}
