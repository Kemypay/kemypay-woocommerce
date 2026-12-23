<?php

namespace KemyPay\WooCommerce\Tests\Unit;

use KemyPay\WooCommerce\Tests\KemyPayTestCase;

final class GatewayTest extends KemyPayTestCase {

	private function gateway( array $settings = array() ) {
		update_option( 'woocommerce_kemypay_settings', array_merge( array( 'enabled' => 'yes', 'test_secret_key' => self::SECRET_KEY ), $settings ) );
		return new \KemyPay_WC_Gateway();
	}

	public function test_registers_its_hooks_and_defaults() {
		$gateway = $this->gateway();
		$this->assertSame( 'kemypay', $gateway->id );
		$this->assertSame( array( 'products' ), $gateway->supports, 'Refunds are not supported' );
		$this->assertSame( 'Crypto or mobile money', $gateway->title );
		$this->assertArrayHasKey( 'woocommerce_api_kemypay', $GLOBALS['kemypay_test']['actions'] );
		$this->assertSame( array( 'crypto', 'mobile_money' ), $gateway->form_fields['methods']['default'] );
		$this->assertSame( array( 'crypto', 'mobile_money' ), array_keys( $gateway->form_fields['methods']['options'] ), 'Crypto first' );
		$this->assertStringContainsString( 'https://shop.example/wc-api/kemypay/', $gateway->form_fields['keys']['description'] );
	}

	public function test_is_available_only_with_a_key_for_the_mode() {
		$this->assertTrue( $this->gateway()->is_available() );
		$this->assertFalse( $this->gateway( array( 'testmode' => 'no' ) )->is_available() );
		$this->assertTrue( $this->gateway( array( 'testmode' => 'no', 'live_secret_key' => self::LIVE_KEY ) )->is_available() );
	}

	public function test_process_payment_fails_softly_and_logs_without_secrets() {
		$this->order();
		$gateway = $this->gateway( array( 'test_secret_key' => 'pk_test_fake_123' ) );
		$result  = $gateway->process_payment( 1042 );
		$this->assertSame( 'failure', $result['result'] );
		$this->assertSame( 'error', $GLOBALS['kemypay_test']['notices'][0][0] );
		foreach ( $GLOBALS['kemypay_test']['logs'] as $log ) {
			$this->assertStringNotContainsString( 'pk_test_fake_123', $log[1] );
		}
	}

	public function test_process_payment_redirects_to_the_hosted_page() {
		$this->order();
		$GLOBALS['kemypay_test']['wp_remote_responses'][] = array(
			'response' => array( 'code' => 201 ),
			'body'     => json_encode( array( 'success' => true, 'data' => $this->session() ) ),
		);
		$result = $this->gateway()->process_payment( 1042 );
		$this->assertSame( 'success', $result['result'] );
		$this->assertSame( 'https://kemypay.com/pay/session/' . self::SESSION_ID . '?t=fake', $result['redirect'] );
	}

	public function test_admin_warns_about_a_publishable_key() {
		$gateway = $this->gateway( array( 'test_secret_key' => 'pk_test_fake_1', 'test_webhook_secret' => 'oops' ) );
		$gateway->process_admin_options();
		$this->assertCount( 2, $GLOBALS['kemypay_test']['admin_errors'] );
		$this->assertStringContainsString( 'publishable key', $GLOBALS['kemypay_test']['admin_errors'][0] );
	}

	public function test_debug_log_is_off_by_default_but_errors_are_kept() {
		$gateway = $this->gateway();
		$gateway->log( 'info', 'hello' );
		$gateway->log( 'error', 'key ' . self::SECRET_KEY );
		$this->assertCount( 1, $GLOBALS['kemypay_test']['logs'] );
		$this->assertSame( 'key sk_test_***', $GLOBALS['kemypay_test']['logs'][0][1] );
	}

	public function test_blocks_support_gives_the_settings_to_the_script() {
		update_option( 'woocommerce_kemypay_settings', array( 'title' => 'Pay with crypto', 'methods' => array( 'mobile_money', 'crypto' ), 'testmode' => 'no' ) );
		$blocks = new \KemyPay_WC_Blocks_Support();
		$blocks->initialize();
		$data = $blocks->get_payment_method_data();
		$this->assertSame( 'kemypay', $blocks->get_name() );
		$this->assertSame( 'Pay with crypto', $data['title'] );
		$this->assertSame( array( 'crypto', 'mobile_money' ), $data['methods'] );
		$this->assertFalse( $data['testmode'] );
		$this->assertSame( array( 'kemypay-wc-blocks' ), $blocks->get_payment_method_script_handles() );
	}
}
