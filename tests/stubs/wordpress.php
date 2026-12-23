<?php
/**
 * Minimal WordPress stubs. State lives in $GLOBALS['kemypay_test'] and is reset by KemyPay_Test_Case.
 */

// phpcs:disable

function kemypay_test_state( $key, $default = null ) {
	return isset( $GLOBALS['kemypay_test'][ $key ] ) ? $GLOBALS['kemypay_test'][ $key ] : $default;
}

function __( $text, $domain = 'default' ) { return $text; }
function esc_html__( $text, $domain = 'default' ) { return htmlspecialchars( $text, ENT_QUOTES ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function map_deep( $value, $callback ) { if ( is_array( $value ) ) { foreach ( $value as $k => $v ) { $value[ $k ] = map_deep( $v, $callback ); } return $value; } return is_scalar( $value ) ? call_user_func( $callback, $value ) : $value; }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_url( $url ) { return (string) $url; }
function sanitize_text_field( $text ) { return trim( (string) $text ); }
function wp_unslash( $value ) { return $value; }
function wp_json_encode( $data, $options = 0 ) { return json_encode( $data, $options ); }
function home_url( $path = '' ) { return 'https://shop.example' . $path; }
function admin_url( $path = '' ) { return 'https://shop.example/wp-admin/' . $path; }
function get_locale() { return kemypay_test_state( 'locale', 'en_US' ); }
function determine_locale() { return get_locale(); }
function apply_filters( $hook, $value ) { return $value; }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['kemypay_test']['actions'][ $hook ][] = $callback; return true; }
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['kemypay_test']['filters'][ $hook ][] = $callback; return true; }
function plugin_basename( $file ) { return 'kemypay-for-woocommerce/' . basename( $file ); }
function plugins_url( $path, $file ) { return 'https://shop.example/wp-content/plugins/kemypay-for-woocommerce/' . $path; }
function plugin_dir_path( $file ) { return dirname( $file ) . '/'; }
function wp_register_script() { return true; }
function wp_set_script_translations() { return true; }
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function status_header( $code ) {}
function nocache_headers() {}

function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	if ( array_key_exists( $name, $GLOBALS['kemypay_test']['options'] ) ) {
		return false;
	}
	$GLOBALS['kemypay_test']['options'][ $name ] = $value;
	return true;
}
function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['kemypay_test']['options'] ) ? $GLOBALS['kemypay_test']['options'][ $name ] : $default;
}
function update_option( $name, $value ) { $GLOBALS['kemypay_test']['options'][ $name ] = $value; return true; }
function delete_option( $name ) { unset( $GLOBALS['kemypay_test']['options'][ $name ] ); return true; }

function wp_remote_request( $url, $args ) {
	$GLOBALS['kemypay_test']['wp_remote_calls'][] = array( 'url' => $url, 'args' => $args );
	$next = array_shift( $GLOBALS['kemypay_test']['wp_remote_responses'] );
	return $next;
}
function wp_remote_retrieve_response_code( $response ) { return $response['response']['code']; }
function wp_remote_retrieve_body( $response ) { return $response['body']; }

class WP_Error {
	private $message;
	public function __construct( $code = '', $message = '' ) { $this->message = $message; }
	public function get_error_message() { return $this->message; }
}
