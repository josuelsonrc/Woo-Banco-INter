<?php
/**
 * Theme and page builder compatibility helpers.
 *
 * @package WooCommerce_Inter_Pix
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds opt-in context classes without requiring a specific theme or builder.
 */
class WCIP_Compatibility {

	/**
	 * Registers compatibility hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'body_class', array( __CLASS__, 'add_body_classes' ) );
	}

	/**
	 * Adds stable CSS hooks for theme and page builder integrations.
	 *
	 * @param array<int,string> $classes Body classes.
	 * @return array<int,string>
	 */
	public static function add_body_classes( $classes ) {
		if ( self::is_woodmart_active() ) {
			$classes[] = 'wcip-woodmart-active';
		}

		if ( self::is_elementor_active() ) {
			$classes[] = 'wcip-elementor-active';
		}

		if ( function_exists( 'is_order_received_page' ) && ( is_order_received_page() || is_view_order_page() ) ) {
			$classes[] = 'wcip-order-payment-page';
		}

		return array_values( array_unique( $classes ) );
	}

	/**
	 * Detects Woodmart and Woodmart child themes.
	 *
	 * @return bool
	 */
	public static function is_woodmart_active() {
		$theme      = wp_get_theme();
		$candidates = array(
			$theme->get_stylesheet(),
			$theme->get_template(),
			$theme->get( 'Name' ),
			$theme->parent() ? $theme->parent()->get( 'Name' ) : '',
		);

		foreach ( $candidates as $candidate ) {
			if ( false !== strpos( strtolower( (string) $candidate ), 'woodmart' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Detects Elementor Free or Pro.
	 *
	 * @return bool
	 */
	public static function is_elementor_active() {
		return defined( 'ELEMENTOR_VERSION' ) || did_action( 'elementor/loaded' );
	}
}

