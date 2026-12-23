<?php

namespace KemyPay\WooCommerce\Tests\Unit;

use KemyPay\WooCommerce\Tests\KemyPayTestCase;

final class AmountTest extends KemyPayTestCase {

	public function test_formats_the_total_with_the_decimals_of_the_currency() {
		$this->assertSame( '49.00', \KemyPay_WC_Amount::from_total( '49', 'USD' ) );
		$this->assertSame( '12.50', \KemyPay_WC_Amount::from_total( '12.5', 'eur' ) );
		$this->assertSame( '5000', \KemyPay_WC_Amount::from_total( '5000.00', 'XAF' ) );
		$this->assertSame( '1.250', \KemyPay_WC_Amount::from_total( '1.25', 'KWD' ) );
		$this->assertSame( '0.99', \KemyPay_WC_Amount::from_total( '000.990', 'USD' ) );
	}

	public function test_refuses_floats() {
		$this->expectException( \KemyPay_WC_Invalid_Argument_Exception::class );
		\KemyPay_WC_Amount::from_total( 49.0, 'USD' );
	}

	public function test_refuses_more_decimals_than_the_currency() {
		$this->expectException( \KemyPay_WC_Invalid_Argument_Exception::class );
		\KemyPay_WC_Amount::from_total( '5000.50', 'XAF' );
	}

	public function test_refuses_zero_and_garbage() {
		foreach ( array( '0', '0.00', '-1', '1e3', 'abc', '' ) as $bad ) {
			try {
				\KemyPay_WC_Amount::from_total( $bad, 'USD' );
				$this->fail( 'Accepted ' . $bad );
			} catch ( \KemyPay_WC_Invalid_Argument_Exception $e ) {
				$this->assertNotSame( '', $e->getMessage() );
			}
		}
	}

	public function test_compares_exactly() {
		$this->assertTrue( \KemyPay_WC_Amount::equals( '49', '49.00' ) );
		$this->assertTrue( \KemyPay_WC_Amount::equals( '5000.00', '5000' ) );
		$this->assertFalse( \KemyPay_WC_Amount::equals( '49.00', '49.01' ) );
		$this->assertFalse( \KemyPay_WC_Amount::equals( '0.1', '0.10000001' ) );
		$this->assertFalse( \KemyPay_WC_Amount::equals( 'abc', 'abc' ) );
	}
}
