<?php
/**
 * Minimal WooCommerce stubs: a settings-aware WC_Payment_Gateway, a fake WC_Order, helpers.
 */

// phpcs:disable

namespace Automattic\WooCommerce\Blocks\Payments\Integrations {
	abstract class AbstractPaymentMethodType {
		protected $name = '';
		protected $settings = array();
		abstract public function initialize();
		public function get_name() { return $this->name; }
	}
}

namespace {

	function wc_format_decimal( $number, $dp = false ) {
		return false === $dp ? (string) $number : number_format( (float) $number, (int) $dp, '.', '' );
	}
	function wc_get_price_decimals() { return 2; }
	function wc_get_checkout_url() { return 'https://shop.example/checkout/'; }
	function wc_add_notice( $message, $type = 'success' ) { $GLOBALS['kemypay_test']['notices'][] = array( $type, $message ); }
	function wc_get_order( $id ) { return isset( $GLOBALS['kemypay_test']['orders'][ $id ] ) ? $GLOBALS['kemypay_test']['orders'][ $id ] : false; }
	function wc_get_logger() { return new KemyPay_Test_Logger(); }
	function WC() { return new KemyPay_Test_WC(); }

	class KemyPay_Test_Logger {
		public function log( $level, $message, $context = array() ) { $GLOBALS['kemypay_test']['logs'][] = array( $level, $message ); }
	}

	class KemyPay_Test_WC {
		public function api_request_url( $request ) { return 'https://shop.example/wc-api/' . $request . '/'; }
		public function payment_gateways() { return null; }
	}

	class WC_Admin_Settings {
		public static function add_error( $text ) { $GLOBALS['kemypay_test']['admin_errors'][] = $text; }
	}

	abstract class WC_Settings_API {
		public $id = '';
		public $form_fields = array();
		public $settings = array();
		public function init_settings() {
			$saved          = get_option( 'woocommerce_' . $this->id . '_settings', array() );
			$defaults       = array();
			foreach ( $this->form_fields as $key => $field ) {
				$defaults[ $key ] = isset( $field['default'] ) ? $field['default'] : '';
			}
			$this->settings = array_merge( $defaults, is_array( $saved ) ? $saved : array() );
		}
		public function get_option( $key, $empty_value = null ) {
			if ( empty( $this->settings ) ) {
				$this->init_settings();
			}
			if ( ! isset( $this->settings[ $key ] ) ) {
				return $empty_value;
			}
			return $this->settings[ $key ];
		}
		public function process_admin_options() {
			$this->init_settings();
			return true;
		}
	}

	abstract class WC_Payment_Gateway extends WC_Settings_API {
		public $title = '';
		public $description = '';
		public $enabled = 'no';
		public $method_title = '';
		public $method_description = '';
		public $has_fields = false;
		public $supports = array( 'products' );
		public $icon = '';
		public function is_available() { return 'yes' === $this->enabled; }
	}

	/**
	 * Fake order: enough of WC_Order for the plugin.
	 */
	class WC_Order {
		public $id;
		public $currency = 'USD';
		public $total = '49.00';
		public $payment_method = 'kemypay';
		public $status = 'pending';
		public $meta = array();
		public $notes = array();
		public $saves = 0;
		public $payment_complete_calls = array();
		public $billing_email = 'customer@example.com';

		public function __construct( $id = 1042 ) { $this->id = $id; }
		public function get_id() { return $this->id; }
		public function get_order_number() { return (string) $this->id; }
		public function get_currency() { return $this->currency; }
		public function get_total( $context = 'view' ) { return $this->total; }
		public function get_payment_method() { return $this->payment_method; }
		public function get_billing_email() { return $this->billing_email; }
		public function get_checkout_order_received_url() { return 'https://shop.example/checkout/order-received/' . $this->id . '/?key=wc_order_fake'; }
		public function get_meta( $key, $single = true ) { return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : ''; }
		public function update_meta_data( $key, $value ) { $this->meta[ $key ] = $value; }
		public function save() { ++$this->saves; return $this->id; }
		public function add_order_note( $note ) { $this->notes[] = $note; return count( $this->notes ); }
		public function is_paid() { return in_array( $this->status, array( 'processing', 'completed' ), true ); }
		public function update_status( $status, $note = '' ) { $this->status = $status; if ( '' !== $note ) { $this->notes[] = $note; } }
		public function payment_complete( $transaction_id = '' ) {
			$this->payment_complete_calls[] = $transaction_id;
			$this->status = 'processing';
			return true;
		}
	}
}
