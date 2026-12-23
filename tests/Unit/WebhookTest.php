<?php

namespace KemyPay\WooCommerce\Tests\Unit;

use KemyPay\WooCommerce\Tests\KemyPayTestCase;

final class WebhookTest extends KemyPayTestCase {

	const PAYLOAD = '{"id":"evt_1","type":"payment_session.completed","data":{"id":"s1"},"mode":"test"}';

	public function test_accepts_a_valid_signature() {
		$header = 't=' . self::NOW . ',v1=' . hash_hmac( 'sha256', self::NOW . '.' . self::PAYLOAD, self::WEBHOOK_SECRET );
		$event  = \KemyPay_WC_Webhook::construct_event( self::PAYLOAD, $header, self::WEBHOOK_SECRET, 300, self::NOW + 10 );
		$this->assertSame( 'evt_1', $event['id'] );
	}

	public function test_accepts_one_valid_signature_among_several() {
		$good   = hash_hmac( 'sha256', self::NOW . '.' . self::PAYLOAD, self::WEBHOOK_SECRET );
		$header = 't=' . self::NOW . ',v1=' . str_repeat( 'a', 64 ) . ',v1=' . strtoupper( $good );
		\KemyPay_WC_Webhook::verify_signature( self::PAYLOAD, $header, self::WEBHOOK_SECRET, 300, self::NOW );
		$this->addToAssertionCount( 1 );
	}

	/**
	 * @dataProvider refused
	 */
	public function test_refuses_bad_deliveries( $payload, $header, $now ) {
		$this->expectException( \KemyPay_WC_Signature_Exception::class );
		\KemyPay_WC_Webhook::verify_signature( $payload, $header, self::WEBHOOK_SECRET, 300, $now );
	}

	public function refused() {
		$valid = \KemyPay_WC_Webhook::generate_test_header( self::PAYLOAD, self::WEBHOOK_SECRET, self::NOW );
		return array(
			'no header'        => array( self::PAYLOAD, '', self::NOW ),
			'malformed'        => array( self::PAYLOAD, 'v1=abc', self::NOW ),
			'wrong secret'     => array( self::PAYLOAD, \KemyPay_WC_Webhook::generate_test_header( self::PAYLOAD, 'whsec_fake_other', self::NOW ), self::NOW ),
			'altered body'     => array( self::PAYLOAD . ' ', $valid, self::NOW ),
			'too old'          => array( self::PAYLOAD, $valid, self::NOW + 301 ),
			'from the future'  => array( self::PAYLOAD, $valid, self::NOW - 301 ),
		);
	}

	public function test_refuses_an_empty_secret() {
		$this->expectException( \KemyPay_WC_Invalid_Argument_Exception::class );
		\KemyPay_WC_Webhook::verify_signature( self::PAYLOAD, 't=1,v1=' . str_repeat( 'a', 64 ), ' ' );
	}

	public function test_refuses_a_signed_body_that_is_not_an_event() {
		$this->expectException( \UnexpectedValueException::class );
		$payload = '{"hello":"world"}';
		\KemyPay_WC_Webhook::construct_event( $payload, \KemyPay_WC_Webhook::generate_test_header( $payload, self::WEBHOOK_SECRET, self::NOW ), self::WEBHOOK_SECRET, 300, self::NOW );
	}

	public function test_signature_errors_never_contain_the_secret() {
		try {
			\KemyPay_WC_Webhook::verify_signature( self::PAYLOAD, 't=' . self::NOW . ',v1=' . str_repeat( 'b', 64 ), self::WEBHOOK_SECRET, 300, self::NOW );
			$this->fail( 'Accepted a wrong signature' );
		} catch ( \KemyPay_WC_Signature_Exception $e ) {
			$this->assertStringNotContainsString( self::WEBHOOK_SECRET, $e->getMessage() );
		}
	}
}
