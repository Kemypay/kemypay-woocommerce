<?php
/**
 * KemyPay in the WooCommerce Checkout block.
 *
 * @package KemyPay_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Registers KemyPay as a payment method of the Checkout block.
 */
final class KemyPay_WC_Blocks_Support extends AbstractPaymentMethodType {

	/**
	 * Payment method name (same as the gateway id).
	 *
	 * @var string
	 */
	protected $name = 'kemypay';

	/**
	 * Loads the gateway settings.
	 */
	public function initialize() {
		$this->settings = get_option( 'woocommerce_kemypay_settings', array() );
	}

	/**
	 * Active when the gateway is enabled and available.
	 *
	 * @return bool
	 */
	public function is_active() {
		$gateways = function_exists( 'WC' ) && WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		return isset( $gateways['kemypay'] ) && $gateways['kemypay']->is_available();
	}

	/**
	 * Script of the payment method (no build step: it uses the globals of WordPress and WooCommerce).
	 *
	 * @return string[]
	 */
	public function get_payment_method_script_handles() {
		wp_register_script(
			'kemypay-wc-blocks',
			plugins_url( 'assets/js/kemypay-blocks.js', KEMYPAY_WC_PLUGIN_FILE ),
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities', 'wp-i18n' ),
			KEMYPAY_WC_VERSION,
			true
		);
		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'kemypay-wc-blocks', 'kemypay-for-woocommerce', plugin_dir_path( KEMYPAY_WC_PLUGIN_FILE ) . 'languages' );
		}
		return array( 'kemypay-wc-blocks' );
	}

	/**
	 * Data given to the script.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		$methods = isset( $this->settings['methods'] ) ? (array) $this->settings['methods'] : array( 'crypto', 'mobile_money' );
		return array(
			'title'       => isset( $this->settings['title'] ) ? $this->settings['title'] : __( 'Crypto or mobile money', 'kemypay-for-woocommerce' ),
			'description' => isset( $this->settings['description'] ) ? $this->settings['description'] : '',
			'methods'     => array_values( array_intersect( array( 'crypto', 'mobile_money' ), $methods ) ),
			'testmode'    => ! isset( $this->settings['testmode'] ) || 'yes' === $this->settings['testmode'],
			'supports'    => array( 'products' ),
		);
	}
}
