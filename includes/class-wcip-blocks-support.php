<?php
/**
 * WooCommerce Checkout Blocks integration.
 *
 * @package WooCommerce_Inter_Pix
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Exposes the gateway to the block checkout.
 */
final class WCIP_Blocks_Support extends AbstractPaymentMethodType {

	/**
	 * Payment method name.
	 *
	 * @var string
	 */
	protected $name = 'inter_pix';

	/**
	 * Loads gateway settings.
	 *
	 * @return void
	 */
	public function initialize() {
		$this->settings = get_option( 'woocommerce_inter_pix_settings', array() );
	}

	/**
	 * Returns whether Blocks should display the method.
	 *
	 * @return bool
	 */
	public function is_active() {
		if ( 'yes' !== $this->get_setting( 'enabled', 'no' ) || 'BRL' !== get_woocommerce_currency() ) {
			return false;
		}

		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return false;
		}

		$gateways = WC()->payment_gateways()->payment_gateways();
		return isset( $gateways['inter_pix'] ) && $gateways['inter_pix']->is_available();
	}

	/**
	 * Registers block checkout assets.
	 *
	 * @return array<int,string>
	 */
	public function get_payment_method_script_handles() {
		wp_register_script(
			'wcip-blocks',
			WCIP_URL . 'assets/js/blocks.js',
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ),
			WCIP_VERSION,
			true
		);

		return array( 'wcip-blocks' );
	}

	/**
	 * Exposes display settings to block checkout JavaScript.
	 *
	 * @return array<string,mixed>
	 */
	public function get_payment_method_data() {
		return array(
			'title'       => $this->get_setting( 'title', __( 'Pix', 'woocommerce-inter-pix' ) ),
			'description' => $this->get_setting( 'description', __( 'Pague com Pix usando QR Code ou Pix Copia e Cola.', 'woocommerce-inter-pix' ) ),
			'supports'    => array( 'products' ),
		);
	}
}

