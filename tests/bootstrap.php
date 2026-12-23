<?php
/**
 * Test bootstrap: hand-written stubs of the WordPress and WooCommerce functions the plugin uses.
 * No WordPress install, no network, no real key.
 */

define( 'ABSPATH', __DIR__ . '/' );

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/stubs/wordpress.php';
require __DIR__ . '/stubs/woocommerce.php';
require __DIR__ . '/../kemypay-for-woocommerce.php';
require __DIR__ . '/../includes/class-kemypay-wc-gateway.php';
require __DIR__ . '/../includes/class-kemypay-wc-blocks-support.php';
