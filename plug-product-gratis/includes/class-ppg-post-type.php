<?php
/**
 * Registro del tipo de contenido "Regla de regalo".
 *
 * @package Plug_Product_Gratis
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class PPG_Post_Type
 */
class PPG_Post_Type {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registra el CPT.
	 *
	 * @return void
	 */
	public static function register() {
		$labels = array(
			'name'               => __( 'Productos gratis', 'plug-product-gratis' ),
			'singular_name'      => __( 'Regla de regalo', 'plug-product-gratis' ),
			'menu_name'          => __( 'Productos gratis', 'plug-product-gratis' ),
			'add_new'            => __( 'Añadir regla', 'plug-product-gratis' ),
			'add_new_item'       => __( 'Añadir nueva regla', 'plug-product-gratis' ),
			'edit_item'          => __( 'Editar regla', 'plug-product-gratis' ),
			'new_item'           => __( 'Nueva regla', 'plug-product-gratis' ),
			'view_item'          => __( 'Ver regla', 'plug-product-gratis' ),
			'search_items'       => __( 'Buscar reglas', 'plug-product-gratis' ),
			'not_found'          => __( 'No hay reglas todavía.', 'plug-product-gratis' ),
			'not_found_in_trash' => __( 'No hay reglas en la papelera.', 'plug-product-gratis' ),
		);

		register_post_type(
			PPG_Rule::POST_TYPE,
			array(
				'labels'          => $labels,
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'woocommerce',
				'capability_type' => 'post',
				'map_meta_cap'    => true,
				'hierarchical'    => false,
				'supports'        => array( 'title' ),
				'has_archive'     => false,
				'rewrite'         => false,
				'query_var'       => false,
				'show_in_rest'    => false,
			)
		);
	}
}
