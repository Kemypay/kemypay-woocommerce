<?php

namespace KemyPay\WooCommerce\Tests\Unit;

use KemyPay\WooCommerce\Tests\KemyPayTestCase;

final class ApiClientTest extends KemyPayTestCase {

	private $sleeps = array();

	private function client( $key = self::SECRET_KEY ) {
		return new \KemyPay_WC_Api_Client(
			$key,
			$this->transport(),
			array(
				'sleep' => function ( $seconds ) {
					$this->sleeps[] = $seconds;
				},
			)
		);
	}

	public function test_refuses_a_publishable_key() {
		$this->expectException( \KemyPay_WC_Invalid_Argument_Exception::class );
		$this->expectExceptionMessage( 'publishable key' );
		$this->client( 'pk_test_fake_123' );
	}

	public function test_refuses_a_malformed_key_without_echoing_it() {
		try {
			$this->client( 'secret_fake_value_42' );
			$this->fail( 'Accepted a malformed key' );
		} catch ( \KemyPay_WC_Invalid_Argument_Exception $e ) {
			$this->assertStringNotContainsString( 'secret_fake_value_42', $e->getMessage() );
		}
	}

	public function test_mode_comes_from_the_key() {
		$this->assertSame( 'test', $this->client()->get_mode() );
		$this->assertSame( 'live', $this->client( self::LIVE_KEY )->get_mode() );
	}

	public function test_creates_a_session_with_the_contract_headers() {
		$this->queue_session();
		$session = $this->client()->create_payment_session( array( 'amount' => '49.00', 'currency' => 'USD', 'reference' => 'order-1042' ) );

		$this->assertSame( self::SESSION_ID, $session['id'] );
		$this->assertCount( 1, $this->calls );
		$call = $this->calls[0];
		$this->assertSame( 'POST', $call['method'] );
		$this->assertSame( 'https://api.kemypay.com/v1/payment-sessions', $call['url'] );
		$this->assertSame( 'Bearer ' . self::SECRET_KEY, $call['headers']['Authorization'] );
		$this->assertStringStartsWith( 'KemyPay-SDK/php/' . KEMYPAY_WC_VERSION, $call['headers']['User-Agent'] );
		$this->assertSame( 'kemypay-woocommerce/' . KEMYPAY_WC_VERSION, $call['headers']['X-KemyPay-Client'] );
		$this->assertMatchesRegularExpression( '/^req_[0-9a-f]{24}$/', $call['headers']['X-Request-ID'] );
		$this->assertSame( 'application/json', $call['headers']['Content-Type'] );
		$this->assertSame( '{"amount":"49.00","currency":"USD","reference":"order-1042"}', $call['body'] );
	}

	public function test_refuses_a_float_amount_before_sending() {
		try {
			$this->client()->create_payment_session( array( 'amount' => 49.0, 'currency' => 'USD' ) );
			$this->fail( 'Sent a float' );
		} catch ( \KemyPay_WC_Invalid_Argument_Exception $e ) {
			$this->assertSame( array(), $this->calls );
		}
	}

	public function test_never_retries_a_post() {
		$this->queue_error( 503, 'SERVICE_UNAVAILABLE', 'Try again.' );
		$this->queue_session();
		try {
			$this->client()->create_payment_session( array( 'amount' => '49.00', 'currency' => 'USD' ) );
			$this->fail( 'No error' );
		} catch ( \KemyPay_WC_Api_Exception $e ) {
			$this->assertSame( 503, $e->get_http_status() );
			$this->assertCount( 1, $this->calls );
			$this->assertSame( array(), $this->sleeps );
		}
	}

	public function test_retries_a_get_with_a_growing_wait_and_a_new_request_id() {
		$this->responses[] = new \KemyPay_WC_Connection_Exception( 'Could not reach KemyPay.', 'NETWORK_ERROR' );
		$this->queue_error( 502, 'API_ERROR', 'Bad gateway' );
		$this->queue_session( array( 'status' => 'completed' ), 200 );

		$session = $this->client()->retrieve_payment_session( self::SESSION_ID );

		$this->assertSame( 'completed', $session['status'] );
		$this->assertCount( 3, $this->calls );
		$this->assertSame( array( 0.5, 1.0 ), $this->sleeps );
		$ids = array_map(
			function ( $call ) {
				return $call['headers']['X-Request-ID'];
			},
			$this->calls
		);
		$this->assertCount( 3, array_unique( $ids ) );
		$this->assertSame( 'https://api.kemypay.com/v1/payment-sessions/' . self::SESSION_ID, $this->calls[0]['url'] );
		$this->assertNull( $this->calls[0]['body'] );
	}

	public function test_a_429_waits_retry_after() {
		$this->queue_error( 429, 'RATE_LIMIT_EXCEEDED', 'Slow down.', array( 'retry_after' => 2 ) );
		$this->queue_session( array(), 200 );
		$this->client()->retrieve_payment_session( self::SESSION_ID );
		$this->assertSame( array( 2.0 ), $this->sleeps );
	}

	public function test_gives_up_after_the_last_retry() {
		$this->queue_error( 500, 'API_ERROR', 'Oops' );
		$this->queue_error( 500, 'API_ERROR', 'Oops' );
		$this->queue_error( 500, 'API_ERROR', 'Oops' );
		$this->expectException( \KemyPay_WC_Api_Exception::class );
		try {
			$this->client()->retrieve_payment_session( self::SESSION_ID );
		} finally {
			$this->assertCount( 3, $this->calls );
		}
	}

	/**
	 * @dataProvider errors
	 */
	public function test_maps_errors_to_typed_exceptions( $status, $code, $class ) {
		$this->queue_error( $status, $code, 'Refused.', array( 'field' => 'amount' ) );
		try {
			$this->client()->create_payment_session( array( 'amount' => '49.00', 'currency' => 'USD' ) );
			$this->fail( 'No error' );
		} catch ( \KemyPay_WC_Api_Exception $e ) {
			$this->assertInstanceOf( $class, $e );
			$this->assertSame( $code, $e->get_error_code() );
			$this->assertSame( $status, $e->get_http_status() );
			$this->assertSame( 'b71c09e4d2a35f18', $e->get_request_id() );
			$this->assertSame( array( 'field' => 'amount' ), $e->get_details() );
		}
	}

	public function errors() {
		return array(
			array( 422, 'VALIDATION_ERROR', \KemyPay_WC_Invalid_Request_Exception::class ),
			array( 401, 'AUTHENTICATION_FAILED', \KemyPay_WC_Authentication_Exception::class ),
			array( 403, 'BUSINESS_NOT_VERIFIED', \KemyPay_WC_Permission_Exception::class ),
			array( 404, 'RESOURCE_NOT_FOUND', \KemyPay_WC_Not_Found_Exception::class ),
			array( 409, 'IDEMPOTENCY_CONFLICT', \KemyPay_WC_Idempotency_Exception::class ),
			array( 429, 'RATE_LIMIT_EXCEEDED', \KemyPay_WC_Rate_Limit_Exception::class ),
			array( 500, 'API_ERROR', \KemyPay_WC_Api_Exception::class ),
		);
	}

	public function test_errors_never_contain_a_key_or_secret() {
		$this->queue_error( 401, 'AUTHENTICATION_FAILED', 'Key ' . self::SECRET_KEY . ' refused, secret whsec_fake_abc' );
		try {
			$this->client()->create_payment_session( array( 'amount' => '49.00', 'currency' => 'USD' ) );
		} catch ( \KemyPay_WC_Api_Exception $e ) {
			$this->assertStringNotContainsString( self::SECRET_KEY, $e->getMessage() );
			$this->assertStringNotContainsString( 'whsec_fake_abc', $e->getMessage() );
			$this->assertStringContainsString( 'sk_test_***', $e->getMessage() );
		}
	}

	public function test_an_answer_that_is_not_json_is_an_api_error() {
		$this->responses[] = array( 'status' => 502, 'body' => '<html>Bad gateway</html>' );
		$this->expectException( \KemyPay_WC_Api_Exception::class );
		$this->expectExceptionMessage( 'HTTP 502' );
		$this->client()->create_payment_session( array( 'amount' => '49.00', 'currency' => 'USD' ) );
	}

	public function test_the_wordpress_transport_uses_the_http_api() {
		$GLOBALS['kemypay_test']['wp_remote_responses'][] = array(
			'response' => array( 'code' => 201 ),
			'body'     => json_encode( array( 'success' => true, 'data' => $this->session() ) ),
		);
		$client = new \KemyPay_WC_Api_Client( self::SECRET_KEY );
		$client->create_payment_session( array( 'amount' => '49.00', 'currency' => 'USD' ) );

		$call = $GLOBALS['kemypay_test']['wp_remote_calls'][0];
		$this->assertSame( 'https://api.kemypay.com/v1/payment-sessions', $call['url'] );
		$this->assertSame( 'POST', $call['args']['method'] );
		$this->assertSame( 0, $call['args']['redirection'] );
		$this->assertSame( 30, $call['args']['timeout'] );
	}

	public function test_the_wordpress_transport_turns_a_wp_error_into_a_connection_error() {
		$GLOBALS['kemypay_test']['wp_remote_responses'][] = new \WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		$client = new \KemyPay_WC_Api_Client( self::SECRET_KEY, null, array( 'max_retries' => 0 ) );
		try {
			$client->retrieve_payment_session( self::SESSION_ID );
			$this->fail( 'No error' );
		} catch ( \KemyPay_WC_Connection_Exception $e ) {
			$this->assertSame( 'TIMEOUT', $e->get_error_code() );
			$this->assertSame( 0, $e->get_http_status() );
		}
	}
}
