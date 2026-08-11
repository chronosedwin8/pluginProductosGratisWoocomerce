<?php
/**
 * Lógica de carrito: añade, mantiene y muestra los productos gratis.
 *
 * @package Plug_Product_Gratis
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class PPG_Cart
 */
class PPG_Cart {

	/**
	 * Instancia única.
	 *
	 * @var PPG_Cart|null
	 */
	protected static $instance = null;

	/**
	 * Evita reentradas durante la sincronización.
	 *
	 * @var bool
	 */
	protected $syncing = false;

	/**
	 * Indica que estamos añadiendo un regalo (para saltar validaciones de terceros).
	 *
	 * @var bool
	 */
	protected $adding_gift = false;

	/**
	 * Indica que la eliminación la hace el plugin, no el cliente.
	 *
	 * @var bool
	 */
	protected $removing_internally = false;

	/**
	 * Devuelve la instancia.
	 *
	 * @return PPG_Cart
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor: registra los hooks.
	 */
	protected function __construct() {
		// Motor.
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'sync' ), 5 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'set_gift_prices' ), 20 );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'bypass_validation' ), 999, 3 );

		// Interacción del cliente.
		add_action( 'woocommerce_cart_item_removed', array( $this, 'on_item_removed' ), 10, 2 );
		add_action( 'woocommerce_cart_item_restored', array( $this, 'on_item_restored' ), 10, 2 );
		add_action( 'woocommerce_cart_emptied', array( $this, 'clear_dismissed' ) );
		add_action( 'woocommerce_thankyou', array( $this, 'clear_dismissed' ) );

		// Presentación.
		add_filter( 'woocommerce_cart_item_price', array( $this, 'cart_item_price' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_subtotal', array( $this, 'cart_item_price' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_name', array( $this, 'cart_item_name' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_quantity', array( $this, 'cart_item_quantity' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_remove_link', array( $this, 'cart_item_remove_link' ), 10, 2 );
		add_filter( 'woocommerce_widget_cart_item_quantity', array( $this, 'mini_cart_quantity' ), 10, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_editable', array( $this, 'store_api_qty_editable' ), 10, 3 );

		// Pedido.
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'add_order_item_meta' ), 10, 4 );

		// Estilos front.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Estilos del front.
	 *
	 * @return void
	 */
	public function enqueue() {
		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) ) {
			wp_enqueue_style( 'ppg-front', PPG_URL . 'assets/css/front.css', array(), PPG_VERSION );
		}
	}

	/* --------------------------------------------------------------------- *
	 * Motor de sincronización.
	 * --------------------------------------------------------------------- */

	/**
	 * Añade o quita los regalos según las reglas activas.
	 *
	 * @param WC_Cart $cart Carrito.
	 * @return void
	 */
	public function sync( $cart ) {
		if ( $this->syncing ) {
			return;
		}
		if ( ! $cart instanceof WC_Cart ) {
			$cart = WC()->cart;
		}
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}
		$is_rest = defined( 'REST_REQUEST' ) && REST_REQUEST;
		if ( is_admin() && ! wp_doing_ajax() && ! $is_rest ) {
			return;
		}

		$this->syncing = true;

		$items   = $this->get_cart_items( $cart );
		$desired = array();

		// El carrito vacío (o solo con regalos) no debe generar regalos.
		if ( ! empty( $items ) ) {
			$stack = PPG_Settings::is( 'stack_rules' );
			$rules = PPG_Rule::get_published_rules();

			$this->log( sprintf( 'Sincronizando: %d artículo(s) comprados, %d regla(s) publicada(s).', count( $items ), count( $rules ) ) );

			foreach ( $rules as $rule ) {
				$inactive = $rule->get_inactive_reason();
				if ( '' !== $inactive ) {
					$this->log( sprintf( 'Regla #%d "%s": inactiva. %s', $rule->get_id(), $rule->get_title(), $inactive ) );
					continue;
				}

				$gifts = $rule->evaluate( $items );
				$this->log( sprintf( 'Regla #%d "%s": %s', $rule->get_id(), $rule->get_title(), wp_json_encode( $rule->get_debug(), JSON_UNESCAPED_UNICODE ) ) );

				if ( false === $gifts ) {
					continue;
				}

				foreach ( $gifts as $gift ) {
					$key = $rule->get_id() . '|' . $gift['id'];
					if ( isset( $desired[ $key ] ) ) {
						$desired[ $key ]['qty'] = max( $desired[ $key ]['qty'], $gift['qty'] );
						continue;
					}
					$desired[ $key ] = array(
						'rule' => $rule->get_id(),
						'id'   => $gift['id'],
						'qty'  => $gift['qty'],
					);
				}

				if ( ! $stack || $rule->is( 'exclusive' ) ) {
					break;
				}
			}
		}

		$desired = apply_filters( 'ppg_desired_gifts', $desired, $cart );

		$dismissed = $this->get_dismissed();
		$present   = array();

		// 1) Revisar los regalos que ya están en el carrito.
		foreach ( $cart->get_cart_contents() as $cart_item_key => $cart_item ) {
			if ( empty( $cart_item['ppg_gift'] ) ) {
				continue;
			}

			$gift_key = $cart_item['ppg_gift']['rule'] . '|' . $cart_item['ppg_gift']['gift_id'];

			if ( ! isset( $desired[ $gift_key ] ) ) {
				$this->remove_item( $cart, $cart_item_key );
				continue;
			}

			$present[ $gift_key ] = true;

			if ( ! PPG_Settings::is( 'allow_qty' ) && (int) $cart_item['quantity'] !== (int) $desired[ $gift_key ]['qty'] ) {
				$cart->set_quantity( $cart_item_key, $desired[ $gift_key ]['qty'], false );
			}
		}

		// 2) Añadir los que faltan.
		foreach ( $desired as $gift_key => $gift ) {
			if ( isset( $present[ $gift_key ] ) ) {
				continue;
			}
			if ( in_array( $gift_key, $dismissed, true ) ) {
				continue;
			}
			$this->add_gift( $cart, $gift );
		}

		$this->syncing = false;
	}

	/**
	 * Escribe una línea en los registros de WooCommerce si el modo diagnóstico está activo.
	 *
	 * @param string $message Mensaje.
	 * @return void
	 */
	protected function log( $message ) {
		if ( ! PPG_Settings::is( 'debug' ) || ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		wc_get_logger()->debug( $message, array( 'source' => 'plug-product-gratis' ) );
	}

	/**
	 * Construye la lista de artículos comprados (excluye los regalos).
	 *
	 * @param WC_Cart $cart Carrito.
	 * @return array
	 */
	protected function get_cart_items( $cart ) {
		$items = array();

		foreach ( $cart->get_cart_contents() as $cart_item ) {
			if ( ! empty( $cart_item['ppg_gift'] ) ) {
				continue;
			}

			$product = isset( $cart_item['data'] ) ? $cart_item['data'] : null;
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$parent_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
			$qty       = (int) $cart_item['quantity'];
			$price     = (float) $product->get_price();

			$items[] = array(
				'product_id' => $parent_id,
				'cats'       => wc_get_product_cat_ids( $parent_id ),
				'qty'        => $qty,
				'amount'     => $price * $qty,
			);
		}

		return apply_filters( 'ppg_cart_items', $items, $cart );
	}

	/**
	 * Añade un regalo al carrito.
	 *
	 * @param WC_Cart $cart Carrito.
	 * @param array   $gift Datos del regalo.
	 * @return bool
	 */
	protected function add_gift( $cart, $gift ) {
		$problem = PPG_Rule::gift_problem( $gift['id'] );
		if ( '' !== $problem ) {
			$this->log( sprintf( 'No se puede regalar el producto #%d: %s', $gift['id'], $problem ) );
			return false;
		}

		$product = wc_get_product( $gift['id'] );
		if ( ! $product->has_enough_stock( $gift['qty'] ) ) {
			$this->log( sprintf( 'No hay stock suficiente del producto #%d para regalar %d unidad(es).', $gift['id'], $gift['qty'] ) );
			return false;
		}

		$product_id   = $product->get_id();
		$variation_id = 0;
		$variation    = array();

		if ( $product->is_type( 'variation' ) ) {
			$variation_id = $product->get_id();
			$product_id   = $product->get_parent_id();
			$variation    = $product->get_variation_attributes();
		}

		$cart_item_data = array(
			'ppg_gift' => array(
				'rule'    => (int) $gift['rule'],
				'gift_id' => (int) $gift['id'],
			),
		);

		$notices_before = ( function_exists( 'wc_get_notices' ) && WC()->session ) ? wc_get_notices() : null;

		$this->adding_gift = true;
		try {
			$added = $cart->add_to_cart( $product_id, $gift['qty'], $variation_id, $variation, $cart_item_data );
		} catch ( Exception $e ) {
			$added = false;
		}
		$this->adding_gift = false;

		// No molestamos al cliente con avisos generados por el proceso automático.
		if ( ! $added ) {
			$this->log( sprintf( 'WooCommerce rechazó añadir el regalo #%d al carrito.', $gift['id'] ) );
			if ( null !== $notices_before && function_exists( 'wc_set_notices' ) ) {
				wc_set_notices( $notices_before );
			}
		} else {
			$this->log( sprintf( 'Regalo añadido: producto #%d × %d (regla #%d).', $gift['id'], $gift['qty'], $gift['rule'] ) );
		}

		return (bool) $added;
	}

	/**
	 * Elimina un regalo sin marcarlo como descartado por el cliente.
	 *
	 * @param WC_Cart $cart          Carrito.
	 * @param string  $cart_item_key Clave.
	 * @return void
	 */
	protected function remove_item( $cart, $cart_item_key ) {
		$this->removing_internally = true;
		$cart->remove_cart_item( $cart_item_key );
		$this->removing_internally = false;
	}

	/**
	 * Fuerza el precio 0 en los regalos.
	 *
	 * @param WC_Cart $cart Carrito.
	 * @return void
	 */
	public function set_gift_prices( $cart ) {
		if ( ! $cart instanceof WC_Cart ) {
			$cart = WC()->cart;
		}
		if ( ! $cart ) {
			return;
		}

		foreach ( $cart->get_cart_contents() as $cart_item ) {
			if ( empty( $cart_item['ppg_gift'] ) || empty( $cart_item['data'] ) ) {
				continue;
			}
			$cart_item['data']->set_price( 0 );
		}
	}

	/**
	 * Salta las validaciones de otros plugins mientras añadimos un regalo.
	 *
	 * @param bool $passed     Resultado.
	 * @param int  $product_id ID.
	 * @param int  $quantity   Cantidad.
	 * @return bool
	 */
	public function bypass_validation( $passed, $product_id, $quantity ) {
		return $this->adding_gift ? true : $passed;
	}

	/* --------------------------------------------------------------------- *
	 * Descartes del cliente.
	 * --------------------------------------------------------------------- */

	/**
	 * Lista de regalos descartados en la sesión.
	 *
	 * @return array
	 */
	protected function get_dismissed() {
		if ( ! PPG_Settings::is( 'allow_remove' ) || ! PPG_Settings::is( 'remember_remove' ) ) {
			return array();
		}
		if ( ! WC()->session ) {
			return array();
		}
		$list = WC()->session->get( 'ppg_dismissed', array() );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * Registra un regalo eliminado por el cliente.
	 *
	 * @param string  $cart_item_key Clave.
	 * @param WC_Cart $cart          Carrito.
	 * @return void
	 */
	public function on_item_removed( $cart_item_key, $cart ) {
		if ( $this->removing_internally || ! WC()->session ) {
			return;
		}
		if ( ! PPG_Settings::is( 'allow_remove' ) || ! PPG_Settings::is( 'remember_remove' ) ) {
			return;
		}

		$item = isset( $cart->removed_cart_contents[ $cart_item_key ] ) ? $cart->removed_cart_contents[ $cart_item_key ] : null;
		if ( ! $item || empty( $item['ppg_gift'] ) ) {
			return;
		}

		$list  = $this->get_dismissed();
		$key   = $item['ppg_gift']['rule'] . '|' . $item['ppg_gift']['gift_id'];
		$list[] = $key;
		WC()->session->set( 'ppg_dismissed', array_values( array_unique( $list ) ) );
	}

	/**
	 * Quita el descarte si el cliente restaura el regalo.
	 *
	 * @param string  $cart_item_key Clave.
	 * @param WC_Cart $cart          Carrito.
	 * @return void
	 */
	public function on_item_restored( $cart_item_key, $cart ) {
		if ( ! WC()->session ) {
			return;
		}
		$contents = $cart->get_cart_contents();
		if ( empty( $contents[ $cart_item_key ]['ppg_gift'] ) ) {
			return;
		}

		$key  = $contents[ $cart_item_key ]['ppg_gift']['rule'] . '|' . $contents[ $cart_item_key ]['ppg_gift']['gift_id'];
		$list = array_diff( $this->get_dismissed(), array( $key ) );
		WC()->session->set( 'ppg_dismissed', array_values( $list ) );
	}

	/**
	 * Limpia los descartes.
	 *
	 * @return void
	 */
	public function clear_dismissed() {
		if ( WC()->session ) {
			WC()->session->set( 'ppg_dismissed', array() );
		}
	}

	/* --------------------------------------------------------------------- *
	 * Presentación.
	 * --------------------------------------------------------------------- */

	/**
	 * Texto de precio/subtotal para los regalos.
	 *
	 * @param string $html      HTML original.
	 * @param array  $cart_item Artículo.
	 * @param string $cart_item_key Clave.
	 * @return string
	 */
	public function cart_item_price( $html, $cart_item, $cart_item_key ) {
		if ( empty( $cart_item['ppg_gift'] ) ) {
			return $html;
		}

		$text = PPG_Settings::get( 'price_text' );
		if ( '' === trim( (string) $text ) ) {
			return $html;
		}

		$output = '';
		if ( PPG_Settings::is( 'show_original' ) ) {
			$product = wc_get_product( $cart_item['ppg_gift']['gift_id'] );
			if ( $product ) {
				$original = wc_get_price_to_display( $product );
				if ( $original > 0 ) {
					$output .= '<del class="ppg-original">' . wp_kses_post( wc_price( $original ) ) . '</del> ';
				}
			}
		}

		return $output . '<span class="ppg-free">' . esc_html( $text ) . '</span>';
	}

	/**
	 * Añade el distintivo al nombre del producto.
	 *
	 * @param string $name          Nombre.
	 * @param array  $cart_item     Artículo.
	 * @param string $cart_item_key Clave.
	 * @return string
	 */
	public function cart_item_name( $name, $cart_item, $cart_item_key ) {
		if ( empty( $cart_item['ppg_gift'] ) ) {
			return $name;
		}

		$badge = PPG_Settings::get( 'badge_text' );
		if ( '' === trim( (string) $badge ) ) {
			return $name;
		}

		return $name . ' <span class="ppg-badge-cart">' . esc_html( $badge ) . '</span>';
	}

	/**
	 * Bloquea el campo de cantidad de los regalos.
	 *
	 * @param string $html          HTML original.
	 * @param string $cart_item_key Clave.
	 * @param array  $cart_item     Artículo.
	 * @return string
	 */
	public function cart_item_quantity( $html, $cart_item_key, $cart_item ) {
		if ( empty( $cart_item['ppg_gift'] ) || PPG_Settings::is( 'allow_qty' ) ) {
			return $html;
		}

		return sprintf(
			'<span class="ppg-qty">%1$s</span><input type="hidden" name="cart[%2$s][qty]" value="%3$d" />',
			esc_html( $cart_item['quantity'] ),
			esc_attr( $cart_item_key ),
			(int) $cart_item['quantity']
		);
	}

	/**
	 * Cantidad en el mini carrito.
	 *
	 * @param string $html          HTML.
	 * @param array  $cart_item     Artículo.
	 * @param string $cart_item_key Clave.
	 * @return string
	 */
	public function mini_cart_quantity( $html, $cart_item, $cart_item_key ) {
		if ( empty( $cart_item['ppg_gift'] ) ) {
			return $html;
		}

		$text = PPG_Settings::get( 'price_text' );
		$text = '' !== trim( (string) $text ) ? $text : __( 'Gratis', 'plug-product-gratis' );

		return '<span class="quantity">' . esc_html( $cart_item['quantity'] ) . ' × <span class="ppg-free">' . esc_html( $text ) . '</span></span>';
	}

	/**
	 * Oculta el enlace de eliminar si no se permite.
	 *
	 * @param string $link          HTML del enlace.
	 * @param string $cart_item_key Clave.
	 * @return string
	 */
	public function cart_item_remove_link( $link, $cart_item_key ) {
		$cart = WC()->cart;
		if ( ! $cart ) {
			return $link;
		}

		$contents = $cart->get_cart();
		if ( empty( $contents[ $cart_item_key ]['ppg_gift'] ) ) {
			return $link;
		}

		return PPG_Settings::is( 'allow_remove' ) ? $link : '';
	}

	/**
	 * Bloquea la edición de cantidad en el carrito de bloques (Store API).
	 *
	 * @param bool       $editable  Editable.
	 * @param WC_Product $product   Producto.
	 * @param array      $cart_item Artículo.
	 * @return bool
	 */
	public function store_api_qty_editable( $editable, $product, $cart_item ) {
		if ( ! empty( $cart_item['ppg_gift'] ) && ! PPG_Settings::is( 'allow_qty' ) ) {
			return false;
		}
		return $editable;
	}

	/* --------------------------------------------------------------------- *
	 * Pedido.
	 * --------------------------------------------------------------------- */

	/**
	 * Guarda la marca de regalo en la línea de pedido.
	 *
	 * @param WC_Order_Item_Product $item          Línea.
	 * @param string                $cart_item_key Clave.
	 * @param array                 $values        Datos del carrito.
	 * @param WC_Order              $order         Pedido.
	 * @return void
	 */
	public function add_order_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( empty( $values['ppg_gift'] ) ) {
			return;
		}

		$item->add_meta_data( '_ppg_gift_rule', (int) $values['ppg_gift']['rule'], true );

		$badge = PPG_Settings::get( 'badge_text' );
		if ( '' !== trim( (string) $badge ) ) {
			$item->add_meta_data( __( 'Promoción', 'plug-product-gratis' ), $badge, true );
		}
	}
}
