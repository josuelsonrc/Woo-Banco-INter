<?php
/**
 * Plugin Name: WooCommerce Pix Banco Inter Empresas
 * Plugin URI: https://developers.inter.co/
 * Description: Gateway Pix Cobrança do Banco Inter Empresas para WooCommerce com QR Code, webhook e consulta automática de pagamento.
 * Version: 1.0.1
 * Author: Codex
 * Text Domain: woocommerce-inter-pix
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 * WC requires at least: 8.2
 * WC tested up to: 10.8
 * License: GPLv3 or later
 *
 * @package WooCommerce_Inter_Pix
 */

defined( 'ABSPATH' ) || exit;

define( 'WCIP_VERSION', '1.0.1' );
define( 'WCIP_FILE', __FILE__ );
define( 'WCIP_PATH', plugin_dir_path( __FILE__ ) );
define( 'WCIP_URL', plugin_dir_url( __FILE__ ) );

/**
 * Returns a key derived from the WordPress salts.
 *
 * @return string
 */
function wcip_crypto_key() {
	return hash( 'sha256', wp_salt( 'auth' ) . wp_salt( 'secure_auth' ), true );
}

/**
 * Encrypts a sensitive setting before storing it in the database.
 *
 * @param string $value Plain text value.
 * @return string
 */
function wcip_encrypt_secret( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value || 0 === strpos( $value, 'wcip:v1:' ) ) {
		return $value;
	}

	if ( function_exists( 'openssl_encrypt' ) ) {
		$iv     = random_bytes( 12 );
		$tag    = '';
		$cipher = openssl_encrypt( $value, 'aes-256-gcm', wcip_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag );
		if ( false !== $cipher ) {
			return 'wcip:v1:' . base64_encode( $iv ) . ':' . base64_encode( $tag ) . ':' . base64_encode( $cipher );
		}
	}

	return 'wcip:v1:::' . base64_encode( $value );
}

/**
 * Decrypts a sensitive database setting.
 *
 * @param string $value Stored value.
 * @return string
 */
function wcip_decrypt_secret( $value ) {
	$value = (string) $value;
	if ( '' === $value || 0 !== strpos( $value, 'wcip:v1:' ) ) {
		return $value;
	}

	$parts = explode( ':', $value, 5 );
	if ( 5 !== count( $parts ) ) {
		return '';
	}

	if ( '' === $parts[2] && '' === $parts[3] ) {
		$plain = base64_decode( $parts[4], true );
		return false === $plain ? '' : $plain;
	}

	if ( ! function_exists( 'openssl_decrypt' ) ) {
		return '';
	}

	$iv     = base64_decode( $parts[2], true );
	$tag    = base64_decode( $parts[3], true );
	$cipher = base64_decode( $parts[4], true );
	if ( false === $iv || false === $tag || false === $cipher ) {
		return '';
	}

	$plain = openssl_decrypt( $cipher, 'aes-256-gcm', wcip_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag );
	return false === $plain ? '' : $plain;
}

/**
 * Declares compatibility with modern WooCommerce storage and checkout.
 *
 * @return void
 */
function wcip_declare_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WCIP_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WCIP_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'wcip_declare_compatibility' );

/**
 * Loads the gateway after WooCommerce.
 *
 * @return void
 */
function wcip_init() {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		return;
	}

	require_once WCIP_PATH . 'includes/class-wcip-api-client.php';
	require_once WCIP_PATH . 'includes/class-wcip-compatibility.php';
	require_once WCIP_PATH . 'includes/class-wcip-webhook-handler.php';
	require_once WCIP_PATH . 'includes/class-wc-gateway-inter-pix.php';

	add_filter(
		'woocommerce_payment_gateways',
		static function ( $gateways ) {
			$gateways[] = 'WC_Gateway_Inter_Pix';
			return $gateways;
		}
	);

	WCIP_Compatibility::init();
	WCIP_Webhook_Handler::init();
}
add_action( 'plugins_loaded', 'wcip_init', 20 );

/**
 * Registers support for the WooCommerce block checkout.
 *
 * @return void
 */
function wcip_init_blocks_support() {
	if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		return;
	}

	require_once WCIP_PATH . 'includes/class-wcip-blocks-support.php';

	add_action(
		'woocommerce_blocks_payment_method_type_registration',
		static function ( $payment_method_registry ) {
			$payment_method_registry->register( new WCIP_Blocks_Support() );
		}
	);
}
add_action( 'woocommerce_blocks_loaded', 'wcip_init_blocks_support' );
