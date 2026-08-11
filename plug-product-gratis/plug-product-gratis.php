<?php
/**
 * Plugin Name:       Plug Product Gratis
 * Description:       Agrega automÃ¡ticamente uno o varios productos gratis (valor 0) al carrito segÃºn las categorÃ­as compradas, el monto del carrito y un rango de fecha/hora configurable.
 * Version:           1.0.2
 * Author:            Plug
 * Text Domain:       plug-product-gratis
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * WC tested up to:   9.9
 *
 * @package Plug_Product_Gratis
 */

defined( 'ABSPATH' ) || exit;

define( 'PPG_VERSION', '1.0.2' );
define( 'PPG_FILE', __FILE__ );
define( 'PPG_PATH', plugin_dir_path( __FILE__ ) );
define( 'PPG_URL', plugin_dir_url( __FILE__ ) );

/**
 * Compatibilidad con HPOS (tablas de pedidos personalizadas) y bloques de carrito/checkout.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PPG_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PPG_FILE, true );
		}
	}
);

/**
 * Arranque del plugin.
 */
function ppg_init() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-error"><p>';
				esc_html_e( 'Plug Product Gratis necesita que WooCommerce estÃ© instalado y activo.', 'plug-product-gratis' );
				echo '</p></div>';
			}
		);
		return;
	}

	require_once PPG_PATH . 'includes/class-ppg-settings.php';
	require_once PPG_PATH . 'includes/class-ppg-rule.php';
	require_once PPG_PATH . 'includes/class-ppg-post-type.php';
	require_once PPG_PATH . 'includes/class-ppg-cart.php';

	PPG_Post_Type::init();
	PPG_Cart::instance();

	if ( is_admin() ) {
		require_once PPG_PATH . 'includes/class-ppg-admin.php';
		PPG_Admin::init();
	}
}
add_action( 'plugins_loaded', 'ppg_init', 20 );

/**
 * Carga de traducciones.
 */
add_action(
	'init',
	function () {
		load_plugin_textdomain( 'plug-product-gratis', false, dirname( plugin_basename( PPG_FILE ) ) . '/languages' );
	}
);

/**
 * Enlace rÃ¡pido a los ajustes desde la lista de plugins.
 */
add_filter(
	'plugin_action_links_' . plugin_basename( PPG_FILE ),
	function ( $links ) {
		$links[] = '<a href="' . esc_url( admin_url( 'edit.php?post_type=ppg_gift_rule' ) ) . '">' . esc_html__( 'Reglas', 'plug-product-gratis' ) . '</a>';
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=ppg-settings' ) ) . '">' . esc_html__( 'Ajustes', 'plug-product-gratis' ) . '</a>';
		return $links;
	}
);
