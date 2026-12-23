<?php
/**
 * Plugin Name:          KemyPay for WooCommerce
 * Plugin URI:           https://github.com/Kemypay/kemypay-woocommerce
 * Description:          Get paid in crypto by customers anywhere in the world, and by mobile money where that is how they pay. Customers pay on a secure KemyPay page, in 38 languages.
 * Version:              0.1.0
 * Author:               KemyPay Team
 * Author URI:           https://kemypay.com
 * License:              MIT
 * License URI:          https://opensource.org/licenses/MIT
 * Text Domain:          kemypay-for-woocommerce
 * Domain Path:          /languages
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.5
 * WC tested up to:      11.4
 *
 * @package KemyPay_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'KEMYPAY_WC_VERSION', '0.1.0' );
define( 'KEMYPAY_WC_PLUGIN_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-kemypay-wc-exceptions.php';
require_once __DIR__ . '/includes/class-kemypay-wc-amount.php';
require_once __DIR__ . '/includes/class-kemypay-wc-webhook.php';
require_once __DIR__ . '/includes/class-kemypay-wc-api-client.php';
require_once __DIR__ . '/includes/class-kemypay-wc-checkout.php';
require_once __DIR__ . '/includes/class-kemypay-wc-webhook-handler.php';

/**
 * Declares compatibility with High-Performance Order Storage and the Cart and Checkout blocks.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/**
 * Loads the gateway once WooCommerce is loaded.
 */
add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			return;
		}
		require_once __DIR__ . '/includes/class-kemypay-wc-gateway.php';

		add_filter(
			'woocommerce_payment_gateways',
			static function ( $gateways ) {
				$gateways[] = 'KemyPay_WC_Gateway';
				return $gateways;
			}
		);

		add_filter(
			'plugin_action_links_' . plugin_basename( __FILE__ ),
			static function ( $links ) {
				$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=kemypay' );
				array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'kemypay-for-woocommerce' ) . '</a>' );
				return $links;
			}
		);
	}
);

/**
 * Registers KemyPay in the Checkout block.
 */
add_action(
	'woocommerce_blocks_loaded',
	static function () {
		if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			return;
		}
		require_once __DIR__ . '/includes/class-kemypay-wc-blocks-support.php';
		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			static function ( $registry ) {
				$registry->register( new KemyPay_WC_Blocks_Support() );
			}
		);
	}
);
