<?php
/**
 * Regenerates languages/kemypay-for-woocommerce.pot from the __(), esc_html__() and _e() calls of the plugin.
 * Usage: php bin/make-pot.php
 */

$root    = dirname( __DIR__ );
$domain  = 'kemypay-for-woocommerce';
$strings = array();
$files   = array_merge( array( $root . '/kemypay-for-woocommerce.php' ), glob( $root . '/includes/*.php' ) );
foreach ( $files as $file ) {
	$tokens = token_get_all( file_get_contents( $file ) );
	$count  = count( $tokens );
	for ( $i = 0; $i < $count; $i++ ) {
		if ( ! is_array( $tokens[ $i ] ) || T_STRING !== $tokens[ $i ][0] || ! in_array( $tokens[ $i ][1], array( '__', 'esc_html__', 'esc_attr__', '_e', 'esc_html_e' ), true ) ) {
			continue;
		}
		$args = array();
		for ( $j = $i + 1; $j < $count && ')' !== $tokens[ $j ]; $j++ ) {
			if ( is_array( $tokens[ $j ] ) && T_CONSTANT_ENCAPSED_STRING === $tokens[ $j ][0] ) {
				$args[] = eval( 'return ' . $tokens[ $j ][1] . ';' );
			}
		}
		if ( 2 === count( $args ) && $domain === $args[1] ) {
			$strings[ $args[0] ][] = str_replace( $root . '/', '', $file ) . ':' . $tokens[ $i ][2];
		}
	}
}
$js = file_get_contents( $root . '/assets/js/kemypay-blocks.js' );
preg_match_all( "/__\\( '((?:[^'\\\\]|\\\\.)*)', 'kemypay-for-woocommerce' \\)/", $js, $m );
foreach ( $m[1] as $text ) {
	$strings[ stripslashes( $text ) ][] = 'assets/js/kemypay-blocks.js';
}

$escape = static function ( $text ) {
	return addcslashes( $text, "\"\\\n" );
};
$out  = "# Copyright (C) 2026 Kemite Group, LLC\n# This file is distributed under the MIT license.\nmsgid \"\"\nmsgstr \"\"\n";
$out .= "\"Project-Id-Version: KemyPay for WooCommerce 0.1.0\\n\"\n\"Report-Msgid-Bugs-To: hi@kemypay.com\\n\"\n\"MIME-Version: 1.0\\n\"\n\"Content-Type: text/plain; charset=UTF-8\\n\"\n\"Content-Transfer-Encoding: 8bit\\n\"\n\"X-Domain: kemypay-for-woocommerce\\n\"\n";
foreach ( $strings as $text => $refs ) {
	$out .= "\n#: " . implode( ' ', array_unique( $refs ) ) . "\nmsgid \"" . $escape( $text ) . "\"\nmsgstr \"\"\n";
}
file_put_contents( $root . '/languages/kemypay-for-woocommerce.pot', $out );
echo count( $strings ) . " strings\n";
