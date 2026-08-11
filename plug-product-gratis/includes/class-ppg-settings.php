<?php
/**
 * Ajustes globales del plugin.
 *
 * @package Plug_Product_Gratis
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class PPG_Settings
 */
class PPG_Settings {

	const OPTION = 'ppg_settings';

	/**
	 * Valores por defecto.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'allow_remove'    => 'no',   // El cliente puede quitar el regalo del carrito.
			'remember_remove' => 'yes',  // Si lo quita, no se vuelve a agregar durante la sesión.
			'allow_qty'       => 'no',   // El cliente puede cambiar la cantidad del regalo.
			'stack_rules'     => 'yes',  // Aplicar todas las reglas que coincidan.
			'price_text'      => __( 'Gratis', 'plug-product-gratis' ),
			'badge_text'      => __( 'Regalo', 'plug-product-gratis' ),
			'show_original'   => 'yes',  // Mostrar el precio original tachado.
			'debug'           => 'no',   // Registrar el diagnóstico en los registros de WooCommerce.
		);
	}

	/**
	 * Devuelve todos los ajustes.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Devuelve un ajuste concreto.
	 *
	 * @param string $key     Clave.
	 * @param mixed  $default Valor por defecto.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : $default;
	}

	/**
	 * Comprueba si un ajuste booleano está activo.
	 *
	 * @param string $key Clave.
	 * @return bool
	 */
	public static function is( $key ) {
		return 'yes' === self::get( $key );
	}

	/**
	 * Guarda los ajustes saneados.
	 *
	 * @param array $input Datos crudos.
	 * @return void
	 */
	public static function save( array $input ) {
		$clean = array(
			'allow_remove'    => isset( $input['allow_remove'] ) ? 'yes' : 'no',
			'remember_remove' => isset( $input['remember_remove'] ) ? 'yes' : 'no',
			'allow_qty'       => isset( $input['allow_qty'] ) ? 'yes' : 'no',
			'stack_rules'     => isset( $input['stack_rules'] ) ? 'yes' : 'no',
			'show_original'   => isset( $input['show_original'] ) ? 'yes' : 'no',
			'debug'           => isset( $input['debug'] ) ? 'yes' : 'no',
			'price_text'      => isset( $input['price_text'] ) ? sanitize_text_field( wp_unslash( $input['price_text'] ) ) : '',
			'badge_text'      => isset( $input['badge_text'] ) ? sanitize_text_field( wp_unslash( $input['badge_text'] ) ) : '',
		);

		update_option( self::OPTION, $clean );
	}
}
