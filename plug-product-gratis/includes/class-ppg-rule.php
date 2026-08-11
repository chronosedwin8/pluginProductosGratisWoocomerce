<?php
/**
 * Modelo de regla de producto gratis.
 *
 * @package Plug_Product_Gratis
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class PPG_Rule
 */
class PPG_Rule {

	const POST_TYPE  = 'ppg_gift_rule';
	const META_PREFIX = '_ppg_';

	/**
	 * Post de la regla.
	 *
	 * @var WP_Post|null
	 */
	protected $post;

	/**
	 * Caché de metadatos.
	 *
	 * @var array
	 */
	protected $meta = array();

	/**
	 * Información de la última evaluación (para el modo diagnóstico).
	 *
	 * @var array
	 */
	protected $debug = array();

	/**
	 * Constructor.
	 *
	 * @param int|WP_Post $post Post o ID.
	 */
	public function __construct( $post ) {
		$this->post = get_post( $post );
	}

	/**
	 * ID de la regla.
	 *
	 * @return int
	 */
	public function get_id() {
		return $this->post ? (int) $this->post->ID : 0;
	}

	/**
	 * Nombre de la regla.
	 *
	 * @return string
	 */
	public function get_title() {
		return $this->post ? $this->post->post_title : '';
	}

	/**
	 * Lee un metadato.
	 *
	 * @param string $key     Clave sin prefijo.
	 * @param mixed  $default Valor por defecto.
	 * @return mixed
	 */
	public function get( $key, $default = '' ) {
		if ( ! array_key_exists( $key, $this->meta ) ) {
			$value = get_post_meta( $this->get_id(), self::META_PREFIX . $key, true );
			if ( '' === $value || null === $value || false === $value ) {
				$value = $default;
			}
			$this->meta[ $key ] = $value;
		}
		return $this->meta[ $key ];
	}

	/**
	 * Comprueba un metadato de tipo sí/no.
	 *
	 * @param string $key     Clave.
	 * @param string $default Valor por defecto.
	 * @return bool
	 */
	public function is( $key, $default = 'no' ) {
		return 'yes' === $this->get( $key, $default );
	}

	/**
	 * Prioridad de la regla (mayor = se evalúa antes).
	 *
	 * @return int
	 */
	public function get_priority() {
		return (int) $this->get( 'priority', 10 );
	}

	/**
	 * Regalos configurados: array de array( 'id' => int, 'qty' => int ).
	 *
	 * @return array
	 */
	public function get_gifts() {
		$gifts = $this->get( 'gifts', array() );
		if ( ! is_array( $gifts ) ) {
			return array();
		}

		$clean = array();
		foreach ( $gifts as $gift ) {
			$id  = isset( $gift['id'] ) ? absint( $gift['id'] ) : 0;
			$qty = isset( $gift['qty'] ) ? absint( $gift['qty'] ) : 1;
			if ( $id > 0 ) {
				$clean[] = array(
					'id'  => $id,
					'qty' => max( 1, $qty ),
				);
			}
		}
		return $clean;
	}

	/**
	 * Categorías seleccionadas.
	 *
	 * @return int[]
	 */
	public function get_categories() {
		$cats = $this->get( 'categories', array() );
		return is_array( $cats ) ? array_map( 'absint', $cats ) : array();
	}

	/* --------------------------------------------------------------------- *
	 * Vigencia (fecha / hora / días).
	 * --------------------------------------------------------------------- */

	/**
	 * Convierte un valor de fecha guardado a objeto DateTime en la zona horaria del sitio.
	 *
	 * @param string $value Valor "Y-m-d H:i".
	 * @return DateTimeImmutable|null
	 */
	protected function parse_datetime( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}
		$value = str_replace( 'T', ' ', $value );
		if ( 16 === strlen( $value ) ) {
			$value .= ':00';
		}

		try {
			return new DateTimeImmutable( $value, wp_timezone() );
		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * Indica si la regla está dentro de su ventana de vigencia.
	 *
	 * @param DateTimeImmutable|null $now Momento a evaluar.
	 * @return bool
	 */
	public function is_scheduled_now( $now = null ) {
		if ( null === $now ) {
			$now = new DateTimeImmutable( 'now', wp_timezone() );
		}

		// Rango de fechas.
		if ( $this->is( 'date_enabled' ) ) {
			$start = $this->parse_datetime( $this->get( 'date_start' ) );
			$end   = $this->parse_datetime( $this->get( 'date_end' ) );

			if ( $start && $now < $start ) {
				return false;
			}
			if ( $end && $now > $end ) {
				return false;
			}
		}

		// Días de la semana y franja horaria diaria.
		if ( $this->is( 'time_enabled' ) ) {
			$weekdays = $this->get( 'weekdays', array() );
			if ( is_array( $weekdays ) && ! empty( $weekdays ) ) {
				$weekdays = array_map( 'strval', $weekdays );
				if ( ! in_array( $now->format( 'w' ), $weekdays, true ) ) {
					return false;
				}
			}

			$time_start = trim( (string) $this->get( 'time_start' ) );
			$time_end   = trim( (string) $this->get( 'time_end' ) );

			if ( '' !== $time_start && '' !== $time_end ) {
				$current = (int) $now->format( 'Hi' );
				$from    = (int) str_replace( ':', '', $time_start );
				$to      = (int) str_replace( ':', '', $time_end );

				if ( $from <= $to ) {
					if ( $current < $from || $current > $to ) {
						return false;
					}
				} elseif ( $current < $from && $current > $to ) {
					// Franja que cruza la medianoche (ej. 22:00 - 02:00).
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Comprueba si el usuario actual cumple la restricción de roles.
	 *
	 * @return bool
	 */
	public function user_matches() {
		$roles = $this->get( 'roles', array() );
		if ( ! is_array( $roles ) || empty( $roles ) ) {
			return true;
		}

		if ( ! is_user_logged_in() ) {
			return in_array( 'guest', $roles, true );
		}

		$user = wp_get_current_user();
		foreach ( (array) $user->roles as $role ) {
			if ( in_array( $role, $roles, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Devuelve el motivo por el que la regla no está activa, o cadena vacía si lo está.
	 *
	 * @return string
	 */
	public function get_inactive_reason() {
		if ( ! $this->post || 'publish' !== $this->post->post_status ) {
			return __( 'La regla no está publicada.', 'plug-product-gratis' );
		}
		if ( ! $this->is_scheduled_now() ) {
			return __( 'Fuera del rango de fechas u horas configurado.', 'plug-product-gratis' );
		}
		if ( ! $this->user_matches() ) {
			return __( 'El rol del usuario actual no está entre los permitidos.', 'plug-product-gratis' );
		}
		if ( ! apply_filters( 'ppg_rule_is_active', true, $this ) ) {
			return __( 'Desactivada por el filtro ppg_rule_is_active.', 'plug-product-gratis' );
		}
		return '';
	}

	/**
	 * Indica si la regla está publicada y vigente.
	 *
	 * @return bool
	 */
	public function is_active() {
		return '' === $this->get_inactive_reason();
	}

	/**
	 * Comprueba si un producto puede regalarse.
	 *
	 * @param int $product_id ID de producto o variación.
	 * @return string Cadena vacía si es válido; si no, el motivo.
	 */
	public static function gift_problem( $product_id ) {
		$product = wc_get_product( $product_id );

		if ( ! $product ) {
			return __( 'El producto ya no existe.', 'plug-product-gratis' );
		}
		if ( 'publish' !== $product->get_status() ) {
			return __( 'El producto no está publicado.', 'plug-product-gratis' );
		}
		if ( $product->is_type( 'variable' ) ) {
			return __( 'Es un producto variable: elige una variación concreta, no el producto padre.', 'plug-product-gratis' );
		}
		if ( $product->is_type( 'grouped' ) || $product->is_type( 'external' ) ) {
			return __( 'Los productos agrupados y externos no se pueden añadir al carrito.', 'plug-product-gratis' );
		}
		if ( ! $product->is_purchasable() ) {
			return __( 'No es comprable: asígnale un precio (puede ser 0) en la pestaña General del producto.', 'plug-product-gratis' );
		}
		if ( ! $product->is_in_stock() ) {
			return __( 'Está sin existencias.', 'plug-product-gratis' );
		}
		return '';
	}

	/**
	 * Datos de la última evaluación.
	 *
	 * @return array
	 */
	public function get_debug() {
		return $this->debug;
	}

	/* --------------------------------------------------------------------- *
	 * Evaluación contra el carrito.
	 * --------------------------------------------------------------------- */

	/**
	 * Evalúa la regla contra los artículos del carrito.
	 *
	 * @param array $items Artículos: array( 'product_id', 'cats', 'qty', 'amount' ).
	 * @return array|false Lista de regalos a agregar o false si no aplica.
	 */
	public function evaluate( array $items ) {
		$this->debug = array();

		$use_cats   = $this->is( 'use_categories' );
		$use_amount = $this->is( 'use_amount' );

		// Sin condiciones no se aplica nada (evita regalar a todo el mundo por error).
		if ( ! $use_cats && ! $use_amount ) {
			$this->debug['motivo'] = __( 'La regla no tiene ninguna condición activada.', 'plug-product-gratis' );
			return false;
		}

		$cat_ids = $this->get_categories();
		if ( $use_cats && empty( $cat_ids ) ) {
			$this->debug['motivo'] = __( 'La condición de categorías está activa pero no hay categorías seleccionadas.', 'plug-product-gratis' );
			return false;
		}

		// Artículos que pertenecen a las categorías seleccionadas.
		$matched_items = array();
		$matched_cats  = array();
		$matched_qty   = 0;
		$matched_total = 0.0;
		$cart_total    = 0.0;

		foreach ( $items as $item ) {
			$cart_total += (float) $item['amount'];

			if ( empty( $cat_ids ) ) {
				continue;
			}

			$common = array_intersect( $cat_ids, (array) $item['cats'] );
			if ( ! empty( $common ) ) {
				$matched_items[] = $item;
				$matched_cats    = array_merge( $matched_cats, $common );
				$matched_qty    += (int) $item['qty'];
				$matched_total  += (float) $item['amount'];
			}
		}

		$matched_cats = array_unique( $matched_cats );

		// --- Condición de categorías. ---
		$cats_ok = false;
		if ( $use_cats ) {
			$min_qty = max( 1, (int) $this->get( 'categories_min_qty', 1 ) );

			if ( 'all' === $this->get( 'categories_match', 'any' ) ) {
				$cats_ok = ( count( array_diff( $cat_ids, $matched_cats ) ) === 0 ) && $matched_qty >= $min_qty;
			} else {
				$cats_ok = ! empty( $matched_items ) && $matched_qty >= $min_qty;
			}
		}

		// --- Condición de monto. ---
		$amount_ok  = false;
		$amount_ref = 0.0;
		if ( $use_amount ) {
			$scope      = $this->get( 'amount_scope', 'cart' );
			$use_scoped = ( 'categories' === $scope && ! empty( $cat_ids ) );
			$amount_ref = $use_scoped ? $matched_total : $cart_total;
			$min        = (float) $this->get( 'amount_min', 0 );
			$max        = (float) $this->get( 'amount_max', 0 );

			$amount_ok = ( $amount_ref >= $min );
			if ( $amount_ok && $max > 0 && $amount_ref > $max ) {
				$amount_ok = false;
			}
		}

		// --- Combinación de condiciones. ---
		if ( $use_cats && $use_amount ) {
			$logic   = $this->get( 'condition_logic', 'and' );
			$matches = ( 'or' === $logic ) ? ( $cats_ok || $amount_ok ) : ( $cats_ok && $amount_ok );
		} elseif ( $use_cats ) {
			$matches = $cats_ok;
		} else {
			$matches = $amount_ok;
		}

		$matches = (bool) apply_filters( 'ppg_rule_matches_cart', $matches, $this, $items );

		$this->debug = array(
			'total_carrito'      => wc_format_decimal( $cart_total, 2 ),
			'total_categorias'   => wc_format_decimal( $matched_total, 2 ),
			'articulos_cat'      => $matched_qty,
			'condicion_cat'      => $use_cats ? ( $cats_ok ? 'sí' : 'NO' ) : 'no usada',
			'condicion_monto'    => $use_amount ? ( $amount_ok ? 'sí' : 'NO' ) : 'no usada',
			'monto_comparado'    => wc_format_decimal( $amount_ref, 2 ),
			'monto_minimo'       => $use_amount ? wc_format_decimal( (float) $this->get( 'amount_min', 0 ), 2 ) : '-',
			'resultado'          => $matches ? 'APLICA' : 'no aplica',
		);

		if ( ! $matches ) {
			return false;
		}

		// --- Multiplicador (repetir el regalo por cada X de compra). ---
		$multiplier = 1;
		if ( $use_amount && $this->is( 'repeat_enabled' ) ) {
			$min = (float) $this->get( 'amount_min', 0 );
			if ( $min > 0 ) {
				$multiplier = (int) floor( $amount_ref / $min );
			}
			$max_repeat = (int) $this->get( 'repeat_max', 0 );
			if ( $max_repeat > 0 ) {
				$multiplier = min( $multiplier, $max_repeat );
			}
			$multiplier = max( 1, $multiplier );
		}

		$gifts = array();
		foreach ( $this->get_gifts() as $gift ) {
			$gifts[] = array(
				'id'  => $gift['id'],
				'qty' => $gift['qty'] * $multiplier,
			);
		}

		if ( empty( $gifts ) ) {
			$this->debug['motivo'] = __( 'La regla se cumple pero no tiene ningún producto de regalo guardado.', 'plug-product-gratis' );
			return false;
		}

		return apply_filters( 'ppg_rule_gifts', $gifts, $this, $items );
	}

	/* --------------------------------------------------------------------- *
	 * Consultas.
	 * --------------------------------------------------------------------- */

	/**
	 * Devuelve todas las reglas publicadas, ordenadas por prioridad descendente.
	 *
	 * @return PPG_Rule[]
	 */
	public static function get_published_rules() {
		$posts = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'orderby'          => 'date',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);

		$rules = array();
		foreach ( $posts as $post ) {
			$rules[] = new self( $post );
		}

		usort(
			$rules,
			function ( $a, $b ) {
				$pa = $a->get_priority();
				$pb = $b->get_priority();
				if ( $pa === $pb ) {
					return $a->get_id() <=> $b->get_id();
				}
				return $pb <=> $pa;
			}
		);

		return $rules;
	}
}
