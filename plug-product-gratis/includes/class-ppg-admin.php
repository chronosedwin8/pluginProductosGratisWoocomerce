<?php
/**
 * Interfaz de administración: metaboxes, columnas y ajustes.
 *
 * @package Plug_Product_Gratis
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class PPG_Admin
 */
class PPG_Admin {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'save_post_' . PPG_Rule::POST_TYPE, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
		add_action( 'admin_menu', array( __CLASS__, 'settings_menu' ) );
		add_filter( 'woocommerce_screen_ids', array( __CLASS__, 'screen_ids' ) );

		add_filter( 'manage_' . PPG_Rule::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . PPG_Rule::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
	}

	/**
	 * Placeholder del título.
	 *
	 * @param string  $text Texto.
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function title_placeholder( $text, $post ) {
		if ( $post && PPG_Rule::POST_TYPE === $post->post_type ) {
			return __( 'Nombre interno de la regla (ej. Regalo por compra mayor a 50)', 'plug-product-gratis' );
		}
		return $text;
	}

	/**
	 * Declara las pantallas del plugin como pantallas de WooCommerce
	 * para que se carguen select2 y los estilos de administración.
	 *
	 * @param array $ids Identificadores.
	 * @return array
	 */
	public static function screen_ids( $ids ) {
		$ids[] = PPG_Rule::POST_TYPE;
		$ids[] = 'edit-' . PPG_Rule::POST_TYPE;
		$ids[] = 'woocommerce_page_ppg-settings';
		return $ids;
	}

	/**
	 * Carga de scripts y estilos.
	 *
	 * @param string $hook Hook actual.
	 * @return void
	 */
	public static function enqueue( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$is_rule_edit = ( PPG_Rule::POST_TYPE === $screen->post_type && in_array( $hook, array( 'post.php', 'post-new.php' ), true ) );
		$is_settings  = ( 'ppg-settings' === ( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! $is_rule_edit && ! $is_settings ) {
			return;
		}

		wp_enqueue_style( 'woocommerce_admin_styles', WC()->plugin_url() . '/assets/css/admin.css', array(), WC_VERSION );
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'ppg-admin', PPG_URL . 'assets/css/admin.css', array(), PPG_VERSION );

		if ( $is_rule_edit ) {
			wp_enqueue_script( 'ppg-admin', PPG_URL . 'assets/js/admin.js', array( 'jquery', 'wc-enhanced-select' ), PPG_VERSION, true );
		}
	}

	/* --------------------------------------------------------------------- *
	 * Metaboxes.
	 * --------------------------------------------------------------------- */

	/**
	 * Registra los metaboxes.
	 *
	 * @return void
	 */
	public static function add_meta_boxes() {
		add_meta_box(
			'ppg-conditions',
			__( '1. Condiciones para activar el regalo', 'plug-product-gratis' ),
			array( __CLASS__, 'box_conditions' ),
			PPG_Rule::POST_TYPE,
			'normal',
			'high'
		);

		add_meta_box(
			'ppg-gifts',
			__( '2. Productos gratis que se añaden al carrito', 'plug-product-gratis' ),
			array( __CLASS__, 'box_gifts' ),
			PPG_Rule::POST_TYPE,
			'normal',
			'high'
		);

		add_meta_box(
			'ppg-schedule',
			__( '3. Vigencia de la promoción', 'plug-product-gratis' ),
			array( __CLASS__, 'box_schedule' ),
			PPG_Rule::POST_TYPE,
			'normal',
			'default'
		);

		add_meta_box(
			'ppg-diagnostics',
			__( 'Diagnóstico', 'plug-product-gratis' ),
			array( __CLASS__, 'box_diagnostics' ),
			PPG_Rule::POST_TYPE,
			'side',
			'high'
		);

		add_meta_box(
			'ppg-advanced',
			__( 'Opciones avanzadas', 'plug-product-gratis' ),
			array( __CLASS__, 'box_advanced' ),
			PPG_Rule::POST_TYPE,
			'side',
			'default'
		);
	}

	/**
	 * Metabox de condiciones.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function box_conditions( $post ) {
		wp_nonce_field( 'ppg_save_rule', 'ppg_nonce' );
		$rule = new PPG_Rule( $post );

		$selected_cats = $rule->get_categories();
		$categories    = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		?>
		<div class="ppg-panel">

			<label class="ppg-switch">
				<input type="checkbox" class="ppg-toggle" data-target="#ppg-cats-fields" name="_ppg_use_categories" value="yes" <?php checked( $rule->is( 'use_categories' ) ); ?> />
				<strong><?php esc_html_e( 'Por categorías de producto', 'plug-product-gratis' ); ?></strong>
				<span class="description"><?php esc_html_e( 'El cliente tiene en el carrito productos de las categorías seleccionadas.', 'plug-product-gratis' ); ?></span>
			</label>

			<div id="ppg-cats-fields" class="ppg-subfields" <?php echo $rule->is( 'use_categories' ) ? '' : 'style="display:none"'; ?>>
				<p>
					<label for="ppg_categories"><?php esc_html_e( 'Categorías', 'plug-product-gratis' ); ?></label><br />
					<select id="ppg_categories" name="_ppg_categories[]" class="wc-enhanced-select" multiple="multiple" style="width:100%" data-placeholder="<?php esc_attr_e( 'Selecciona una o varias categorías…', 'plug-product-gratis' ); ?>">
						<?php
						if ( ! is_wp_error( $categories ) ) {
							foreach ( $categories as $term ) {
								printf(
									'<option value="%1$d" %2$s>%3$s</option>',
									(int) $term->term_id,
									selected( in_array( (int) $term->term_id, $selected_cats, true ), true, false ),
									esc_html( $term->name )
								);
							}
						}
						?>
					</select>
				</p>
				<p>
					<label for="ppg_categories_match"><?php esc_html_e( 'Coincidencia', 'plug-product-gratis' ); ?></label><br />
					<select id="ppg_categories_match" name="_ppg_categories_match">
						<option value="any" <?php selected( $rule->get( 'categories_match', 'any' ), 'any' ); ?>><?php esc_html_e( 'Cualquiera de las categorías seleccionadas', 'plug-product-gratis' ); ?></option>
						<option value="all" <?php selected( $rule->get( 'categories_match', 'any' ), 'all' ); ?>><?php esc_html_e( 'Todas las categorías seleccionadas', 'plug-product-gratis' ); ?></option>
					</select>
				</p>
				<p>
					<label for="ppg_categories_min_qty"><?php esc_html_e( 'Cantidad mínima de artículos de esas categorías', 'plug-product-gratis' ); ?></label><br />
					<input type="number" min="1" step="1" id="ppg_categories_min_qty" name="_ppg_categories_min_qty" value="<?php echo esc_attr( $rule->get( 'categories_min_qty', 1 ) ); ?>" class="small-text" />
				</p>
			</div>

			<hr />

			<label class="ppg-switch">
				<input type="checkbox" class="ppg-toggle" data-target="#ppg-amount-fields" name="_ppg_use_amount" value="yes" <?php checked( $rule->is( 'use_amount' ) ); ?> />
				<strong><?php esc_html_e( 'Por monto del carrito', 'plug-product-gratis' ); ?></strong>
				<span class="description"><?php esc_html_e( 'El subtotal del carrito alcanza el valor indicado.', 'plug-product-gratis' ); ?></span>
			</label>

			<div id="ppg-amount-fields" class="ppg-subfields" <?php echo $rule->is( 'use_amount' ) ? '' : 'style="display:none"'; ?>>
				<p>
					<label for="ppg_amount_min">
						<?php
						/* translators: %s: símbolo de moneda. */
						printf( esc_html__( 'Monto mínimo (%s)', 'plug-product-gratis' ), esc_html( get_woocommerce_currency_symbol() ) );
						?>
					</label><br />
					<input type="text" id="ppg_amount_min" name="_ppg_amount_min" value="<?php echo esc_attr( $rule->get( 'amount_min', '' ) ); ?>" class="wc_input_price" placeholder="0" />
				</p>
				<p>
					<label for="ppg_amount_max"><?php esc_html_e( 'Monto máximo (opcional, 0 = sin límite)', 'plug-product-gratis' ); ?></label><br />
					<input type="text" id="ppg_amount_max" name="_ppg_amount_max" value="<?php echo esc_attr( $rule->get( 'amount_max', '' ) ); ?>" class="wc_input_price" placeholder="0" />
					<span class="description"><?php esc_html_e( 'Útil para crear tramos: 0–50, 50–100, etc.', 'plug-product-gratis' ); ?></span>
				</p>
				<p>
					<label for="ppg_amount_scope"><?php esc_html_e( 'El monto se calcula sobre', 'plug-product-gratis' ); ?></label><br />
					<select id="ppg_amount_scope" name="_ppg_amount_scope">
						<option value="cart" <?php selected( $rule->get( 'amount_scope', 'cart' ), 'cart' ); ?>><?php esc_html_e( 'Todo el carrito', 'plug-product-gratis' ); ?></option>
						<option value="categories" <?php selected( $rule->get( 'amount_scope', 'cart' ), 'categories' ); ?>><?php esc_html_e( 'Solo los productos de las categorías seleccionadas', 'plug-product-gratis' ); ?></option>
					</select>
				</p>
				<p>
					<label>
						<input type="checkbox" class="ppg-toggle" data-target="#ppg-repeat-fields" name="_ppg_repeat_enabled" value="yes" <?php checked( $rule->is( 'repeat_enabled' ) ); ?> />
						<?php esc_html_e( 'Repetir el regalo por cada múltiplo del monto mínimo', 'plug-product-gratis' ); ?>
					</label>
				</p>
				<div id="ppg-repeat-fields" class="ppg-subfields" <?php echo $rule->is( 'repeat_enabled' ) ? '' : 'style="display:none"'; ?>>
					<p>
						<label for="ppg_repeat_max"><?php esc_html_e( 'Máximo de repeticiones (0 = sin límite)', 'plug-product-gratis' ); ?></label><br />
						<input type="number" min="0" step="1" id="ppg_repeat_max" name="_ppg_repeat_max" value="<?php echo esc_attr( $rule->get( 'repeat_max', 0 ) ); ?>" class="small-text" />
					</p>
				</div>
			</div>

			<hr />

			<p>
				<label for="ppg_condition_logic"><strong><?php esc_html_e( 'Si activas ambas condiciones, se deben cumplir:', 'plug-product-gratis' ); ?></strong></label><br />
				<select id="ppg_condition_logic" name="_ppg_condition_logic">
					<option value="and" <?php selected( $rule->get( 'condition_logic', 'and' ), 'and' ); ?>><?php esc_html_e( 'Las dos condiciones (Y)', 'plug-product-gratis' ); ?></option>
					<option value="or" <?php selected( $rule->get( 'condition_logic', 'and' ), 'or' ); ?>><?php esc_html_e( 'Al menos una de las dos (O)', 'plug-product-gratis' ); ?></option>
				</select>
			</p>

			<p class="description">
				<?php esc_html_e( 'Nota: el monto se calcula con el precio de los productos por su cantidad, sin contar los regalos ni los gastos de envío.', 'plug-product-gratis' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Metabox de regalos.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function box_gifts( $post ) {
		$rule  = new PPG_Rule( $post );
		$gifts = $rule->get_gifts();
		?>
		<div class="ppg-panel">
			<table class="widefat ppg-gifts-table">
				<thead>
					<tr>
						<th class="ppg-col-product"><?php esc_html_e( 'Producto o variación', 'plug-product-gratis' ); ?></th>
						<th class="ppg-col-qty"><?php esc_html_e( 'Cantidad', 'plug-product-gratis' ); ?></th>
						<th class="ppg-col-actions">&nbsp;</th>
					</tr>
				</thead>
				<tbody id="ppg-gifts">
					<?php
					$index = 0;
					foreach ( $gifts as $gift ) {
						$product = wc_get_product( $gift['id'] );
						if ( ! $product ) {
							continue;
						}
						self::gift_row( $index, $gift['id'], wp_strip_all_tags( $product->get_formatted_name() ), $gift['qty'] );
						$index++;
					}
					?>
				</tbody>
			</table>

			<p>
				<button type="button" class="button ppg-add-gift"><?php esc_html_e( '+ Añadir producto gratis', 'plug-product-gratis' ); ?></button>
			</p>

			<p class="description">
				<?php esc_html_e( 'Los productos se añaden al carrito con precio 0. Deben ser productos comprables y con stock disponible. Para productos variables selecciona la variación concreta.', 'plug-product-gratis' ); ?>
			</p>

			<script type="text/html" id="tmpl-ppg-gift-row">
				<?php self::gift_row( '__INDEX__', '', '', 1 ); ?>
			</script>
			<script type="text/javascript">
				var ppgGiftIndex = <?php echo (int) max( 1, count( $gifts ) ); ?>;
			</script>
		</div>
		<?php
	}

	/**
	 * Pinta una fila de regalo.
	 *
	 * @param int|string $index Índice.
	 * @param int|string $id    ID de producto.
	 * @param string     $label Etiqueta del producto.
	 * @param int        $qty   Cantidad.
	 * @return void
	 */
	protected static function gift_row( $index, $id, $label, $qty ) {
		?>
		<tr class="ppg-gift-row">
			<td class="ppg-col-product">
				<select
					name="_ppg_gifts[<?php echo esc_attr( $index ); ?>][id]"
					class="wc-product-search"
					style="width:100%"
					data-placeholder="<?php esc_attr_e( 'Busca un producto…', 'plug-product-gratis' ); ?>"
					data-action="woocommerce_json_search_products_and_variations"
					data-security="<?php echo esc_attr( wp_create_nonce( 'search-products' ) ); ?>"
					data-allow_clear="true">
					<?php if ( $id ) : ?>
						<option value="<?php echo esc_attr( $id ); ?>" selected="selected"><?php echo esc_html( $label ); ?></option>
					<?php endif; ?>
				</select>
			</td>
			<td class="ppg-col-qty">
				<input type="number" min="1" step="1" name="_ppg_gifts[<?php echo esc_attr( $index ); ?>][qty]" value="<?php echo esc_attr( max( 1, (int) $qty ) ); ?>" class="small-text" />
			</td>
			<td class="ppg-col-actions">
				<button type="button" class="button ppg-remove-row" aria-label="<?php esc_attr_e( 'Quitar', 'plug-product-gratis' ); ?>">&times;</button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Metabox de vigencia.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function box_schedule( $post ) {
		$rule     = new PPG_Rule( $post );
		$weekdays = $rule->get( 'weekdays', array() );
		$weekdays = is_array( $weekdays ) ? array_map( 'strval', $weekdays ) : array();

		$days = array(
			'1' => __( 'Lunes', 'plug-product-gratis' ),
			'2' => __( 'Martes', 'plug-product-gratis' ),
			'3' => __( 'Miércoles', 'plug-product-gratis' ),
			'4' => __( 'Jueves', 'plug-product-gratis' ),
			'5' => __( 'Viernes', 'plug-product-gratis' ),
			'6' => __( 'Sábado', 'plug-product-gratis' ),
			'0' => __( 'Domingo', 'plug-product-gratis' ),
		);
		?>
		<div class="ppg-panel">
			<label class="ppg-switch">
				<input type="checkbox" class="ppg-toggle" data-target="#ppg-date-fields" name="_ppg_date_enabled" value="yes" <?php checked( $rule->is( 'date_enabled' ) ); ?> />
				<strong><?php esc_html_e( 'Limitar por rango de fecha y hora', 'plug-product-gratis' ); ?></strong>
			</label>

			<div id="ppg-date-fields" class="ppg-subfields" <?php echo $rule->is( 'date_enabled' ) ? '' : 'style="display:none"'; ?>>
				<p>
					<label for="ppg_date_start"><?php esc_html_e( 'Inicio', 'plug-product-gratis' ); ?></label><br />
					<input type="datetime-local" id="ppg_date_start" name="_ppg_date_start" value="<?php echo esc_attr( self::to_input( $rule->get( 'date_start' ) ) ); ?>" />
				</p>
				<p>
					<label for="ppg_date_end"><?php esc_html_e( 'Fin', 'plug-product-gratis' ); ?></label><br />
					<input type="datetime-local" id="ppg_date_end" name="_ppg_date_end" value="<?php echo esc_attr( self::to_input( $rule->get( 'date_end' ) ) ); ?>" />
				</p>
				<p class="description">
					<?php
					/* translators: %s: hora actual del sitio. */
					printf( esc_html__( 'Se usa la zona horaria de WordPress. Hora actual del sitio: %s', 'plug-product-gratis' ), esc_html( wp_date( 'd/m/Y H:i' ) ) );
					?>
					<br />
					<?php esc_html_e( 'Puedes dejar vacío el inicio (empieza ya) o el fin (no caduca).', 'plug-product-gratis' ); ?>
				</p>
			</div>

			<hr />

			<label class="ppg-switch">
				<input type="checkbox" class="ppg-toggle" data-target="#ppg-time-fields" name="_ppg_time_enabled" value="yes" <?php checked( $rule->is( 'time_enabled' ) ); ?> />
				<strong><?php esc_html_e( 'Limitar a días de la semana y franja horaria diaria', 'plug-product-gratis' ); ?></strong>
			</label>

			<div id="ppg-time-fields" class="ppg-subfields" <?php echo $rule->is( 'time_enabled' ) ? '' : 'style="display:none"'; ?>>
				<p>
					<strong><?php esc_html_e( 'Días activos', 'plug-product-gratis' ); ?></strong><br />
					<?php foreach ( $days as $value => $label ) : ?>
						<label class="ppg-day">
							<input type="checkbox" name="_ppg_weekdays[]" value="<?php echo esc_attr( $value ); ?>" <?php checked( in_array( (string) $value, $weekdays, true ) ); ?> />
							<?php echo esc_html( $label ); ?>
						</label>
					<?php endforeach; ?>
					<br /><span class="description"><?php esc_html_e( 'Si no marcas ninguno, aplica todos los días.', 'plug-product-gratis' ); ?></span>
				</p>
				<p>
					<label for="ppg_time_start"><?php esc_html_e( 'Desde', 'plug-product-gratis' ); ?></label>
					<input type="time" id="ppg_time_start" name="_ppg_time_start" value="<?php echo esc_attr( $rule->get( 'time_start' ) ); ?>" />
					&nbsp;
					<label for="ppg_time_end"><?php esc_html_e( 'Hasta', 'plug-product-gratis' ); ?></label>
					<input type="time" id="ppg_time_end" name="_ppg_time_end" value="<?php echo esc_attr( $rule->get( 'time_end' ) ); ?>" />
				</p>
				<p class="description"><?php esc_html_e( 'Ejemplo: happy hour de 18:00 a 20:00. Si "Desde" es mayor que "Hasta", la franja cruza la medianoche.', 'plug-product-gratis' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Metabox lateral con el diagnóstico de la regla.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function box_diagnostics( $post ) {
		$rule     = new PPG_Rule( $post );
		$problems = array();
		$oks      = array();

		// Estado general.
		$reason = $rule->get_inactive_reason();
		if ( '' !== $reason ) {
			$problems[] = $reason;
		} else {
			$oks[] = __( 'Publicada y vigente ahora mismo.', 'plug-product-gratis' );
		}

		// Condiciones.
		if ( ! $rule->is( 'use_categories' ) && ! $rule->is( 'use_amount' ) ) {
			$problems[] = __( 'No has activado ninguna condición: la regla nunca se aplicará.', 'plug-product-gratis' );
		}
		if ( $rule->is( 'use_categories' ) && ! $rule->get_categories() ) {
			$problems[] = __( 'La condición de categorías está activa pero no hay ninguna categoría seleccionada.', 'plug-product-gratis' );
		}
		if ( $rule->is( 'use_amount' ) && (float) $rule->get( 'amount_min', 0 ) <= 0 ) {
			$problems[] = __( 'El monto mínimo es 0: cualquier carrito lo cumplirá.', 'plug-product-gratis' );
		}

		// Regalos.
		$gifts = $rule->get_gifts();
		if ( empty( $gifts ) ) {
			$problems[] = __( 'No hay ningún producto de regalo guardado. Añádelo en el bloque 2 y vuelve a guardar.', 'plug-product-gratis' );
		} else {
			foreach ( $gifts as $gift ) {
				$product = wc_get_product( $gift['id'] );
				$name    = $product ? wp_strip_all_tags( $product->get_formatted_name() ) : '#' . $gift['id'];
				$problem = PPG_Rule::gift_problem( $gift['id'] );

				if ( '' !== $problem ) {
					/* translators: 1: nombre del producto, 2: motivo. */
					$problems[] = sprintf( __( '%1$s: %2$s', 'plug-product-gratis' ), $name, $problem );
				} else {
					/* translators: %s: nombre del producto. */
					$oks[] = sprintf( __( '%s se puede regalar.', 'plug-product-gratis' ), $name );
				}
			}
		}

		if ( empty( $problems ) ) {
			echo '<p class="ppg-diag-ok"><strong>' . esc_html__( 'Todo correcto.', 'plug-product-gratis' ) . '</strong></p>';
		}

		if ( $problems ) {
			echo '<ul class="ppg-diag ppg-diag-bad">';
			foreach ( $problems as $problem ) {
				echo '<li>' . esc_html( $problem ) . '</li>';
			}
			echo '</ul>';
		}

		if ( $oks ) {
			echo '<ul class="ppg-diag ppg-diag-good">';
			foreach ( $oks as $ok ) {
				echo '<li>' . esc_html( $ok ) . '</li>';
			}
			echo '</ul>';
		}

		echo '<p class="description">' . esc_html__( 'Este panel se actualiza al guardar la regla.', 'plug-product-gratis' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=ppg-settings' ) ) . '">' . esc_html__( 'Activar registro de diagnóstico', 'plug-product-gratis' ) . '</a></p>';
	}

	/**
	 * Metabox lateral con opciones avanzadas.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function box_advanced( $post ) {
		$rule       = new PPG_Rule( $post );
		$sel_roles  = $rule->get( 'roles', array() );
		$sel_roles  = is_array( $sel_roles ) ? $sel_roles : array();
		$all_roles  = function_exists( 'wp_roles' ) ? wp_roles()->get_names() : array();
		?>
		<p>
			<label for="ppg_priority"><strong><?php esc_html_e( 'Prioridad', 'plug-product-gratis' ); ?></strong></label><br />
			<input type="number" step="1" id="ppg_priority" name="_ppg_priority" value="<?php echo esc_attr( $rule->get( 'priority', 10 ) ); ?>" class="small-text" />
			<span class="description"><?php esc_html_e( 'Mayor número = se evalúa antes.', 'plug-product-gratis' ); ?></span>
		</p>

		<p>
			<label>
				<input type="checkbox" name="_ppg_exclusive" value="yes" <?php checked( $rule->is( 'exclusive' ) ); ?> />
				<strong><?php esc_html_e( 'Regla exclusiva', 'plug-product-gratis' ); ?></strong>
			</label><br />
			<span class="description"><?php esc_html_e( 'Si esta regla se cumple, no se evalúan las reglas de menor prioridad.', 'plug-product-gratis' ); ?></span>
		</p>

		<p>
			<label for="ppg_roles"><strong><?php esc_html_e( 'Limitar a roles de usuario', 'plug-product-gratis' ); ?></strong></label><br />
			<select id="ppg_roles" name="_ppg_roles[]" class="wc-enhanced-select" multiple="multiple" style="width:100%" data-placeholder="<?php esc_attr_e( 'Todos los usuarios', 'plug-product-gratis' ); ?>">
				<option value="guest" <?php selected( in_array( 'guest', $sel_roles, true ) ); ?>><?php esc_html_e( 'Visitante (sin cuenta)', 'plug-product-gratis' ); ?></option>
				<?php foreach ( $all_roles as $key => $name ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( in_array( $key, $sel_roles, true ) ); ?>><?php echo esc_html( $name ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>

		<p class="description">
			<?php esc_html_e( 'Recuerda: la regla solo funciona si está publicada. Guárdala como borrador para desactivarla.', 'plug-product-gratis' ); ?>
		</p>
		<?php
	}

	/**
	 * Convierte "Y-m-d H:i" al formato del input datetime-local.
	 *
	 * @param string $value Valor guardado.
	 * @return string
	 */
	protected static function to_input( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		return str_replace( ' ', 'T', substr( $value, 0, 16 ) );
	}

	/* --------------------------------------------------------------------- *
	 * Guardado.
	 * --------------------------------------------------------------------- */

	/**
	 * Guarda los metadatos de la regla.
	 *
	 * @param int     $post_id ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['ppg_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['ppg_nonce'] ) ), 'ppg_save_rule' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$checkboxes = array( 'use_categories', 'use_amount', 'repeat_enabled', 'date_enabled', 'time_enabled', 'exclusive' );
		foreach ( $checkboxes as $key ) {
			update_post_meta( $post_id, '_ppg_' . $key, isset( $_POST[ '_ppg_' . $key ] ) ? 'yes' : 'no' );
		}

		// Categorías.
		$cats = isset( $_POST['_ppg_categories'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['_ppg_categories'] ) ) : array();
		update_post_meta( $post_id, '_ppg_categories', array_values( array_filter( $cats ) ) );

		$match = isset( $_POST['_ppg_categories_match'] ) ? sanitize_key( wp_unslash( $_POST['_ppg_categories_match'] ) ) : 'any';
		update_post_meta( $post_id, '_ppg_categories_match', in_array( $match, array( 'any', 'all' ), true ) ? $match : 'any' );

		update_post_meta( $post_id, '_ppg_categories_min_qty', isset( $_POST['_ppg_categories_min_qty'] ) ? max( 1, absint( wp_unslash( $_POST['_ppg_categories_min_qty'] ) ) ) : 1 );

		// Montos.
		update_post_meta( $post_id, '_ppg_amount_min', isset( $_POST['_ppg_amount_min'] ) ? wc_format_decimal( wp_unslash( $_POST['_ppg_amount_min'] ) ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		update_post_meta( $post_id, '_ppg_amount_max', isset( $_POST['_ppg_amount_max'] ) ? wc_format_decimal( wp_unslash( $_POST['_ppg_amount_max'] ) ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$scope = isset( $_POST['_ppg_amount_scope'] ) ? sanitize_key( wp_unslash( $_POST['_ppg_amount_scope'] ) ) : 'cart';
		update_post_meta( $post_id, '_ppg_amount_scope', in_array( $scope, array( 'cart', 'categories' ), true ) ? $scope : 'cart' );

		update_post_meta( $post_id, '_ppg_repeat_max', isset( $_POST['_ppg_repeat_max'] ) ? absint( wp_unslash( $_POST['_ppg_repeat_max'] ) ) : 0 );

		$logic = isset( $_POST['_ppg_condition_logic'] ) ? sanitize_key( wp_unslash( $_POST['_ppg_condition_logic'] ) ) : 'and';
		update_post_meta( $post_id, '_ppg_condition_logic', in_array( $logic, array( 'and', 'or' ), true ) ? $logic : 'and' );

		// Regalos.
		$gifts = array();
		if ( isset( $_POST['_ppg_gifts'] ) && is_array( $_POST['_ppg_gifts'] ) ) {
			foreach ( wp_unslash( $_POST['_ppg_gifts'] ) as $row ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$id  = isset( $row['id'] ) ? absint( $row['id'] ) : 0;
				$qty = isset( $row['qty'] ) ? absint( $row['qty'] ) : 1;
				if ( $id > 0 ) {
					$gifts[] = array(
						'id'  => $id,
						'qty' => max( 1, $qty ),
					);
				}
			}
		}
		update_post_meta( $post_id, '_ppg_gifts', $gifts );

		// Vigencia.
		update_post_meta( $post_id, '_ppg_date_start', isset( $_POST['_ppg_date_start'] ) ? self::sanitize_datetime( wp_unslash( $_POST['_ppg_date_start'] ) ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		update_post_meta( $post_id, '_ppg_date_end', isset( $_POST['_ppg_date_end'] ) ? self::sanitize_datetime( wp_unslash( $_POST['_ppg_date_end'] ) ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		update_post_meta( $post_id, '_ppg_time_start', isset( $_POST['_ppg_time_start'] ) ? self::sanitize_time( wp_unslash( $_POST['_ppg_time_start'] ) ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		update_post_meta( $post_id, '_ppg_time_end', isset( $_POST['_ppg_time_end'] ) ? self::sanitize_time( wp_unslash( $_POST['_ppg_time_end'] ) ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$weekdays = isset( $_POST['_ppg_weekdays'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['_ppg_weekdays'] ) ) : array();
		$weekdays = array_values( array_intersect( $weekdays, array( '0', '1', '2', '3', '4', '5', '6' ) ) );
		update_post_meta( $post_id, '_ppg_weekdays', $weekdays );

		// Avanzado.
		update_post_meta( $post_id, '_ppg_priority', isset( $_POST['_ppg_priority'] ) ? (int) wp_unslash( $_POST['_ppg_priority'] ) : 10 );

		$roles = isset( $_POST['_ppg_roles'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['_ppg_roles'] ) ) : array();
		update_post_meta( $post_id, '_ppg_roles', array_values( array_filter( $roles ) ) );
	}

	/**
	 * Sanea un valor datetime-local.
	 *
	 * @param string $value Valor.
	 * @return string "Y-m-d H:i" o cadena vacía.
	 */
	protected static function sanitize_datetime( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$value = str_replace( 'T', ' ', $value );
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2})/', $value, $m ) ) {
			return $m[1] . ' ' . $m[2];
		}
		return '';
	}

	/**
	 * Sanea una hora HH:MM.
	 *
	 * @param string $value Valor.
	 * @return string
	 */
	protected static function sanitize_time( $value ) {
		$value = trim( (string) $value );
		return preg_match( '/^\d{2}:\d{2}$/', $value ) ? $value : '';
	}

	/* --------------------------------------------------------------------- *
	 * Columnas del listado.
	 * --------------------------------------------------------------------- */

	/**
	 * Define las columnas.
	 *
	 * @param array $columns Columnas.
	 * @return array
	 */
	public static function columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['ppg_conditions'] = __( 'Condiciones', 'plug-product-gratis' );
				$new['ppg_gifts']      = __( 'Regalos', 'plug-product-gratis' );
				$new['ppg_schedule']   = __( 'Vigencia', 'plug-product-gratis' );
				$new['ppg_status']     = __( 'Estado', 'plug-product-gratis' );
			}
		}
		return $new;
	}

	/**
	 * Contenido de las columnas.
	 *
	 * @param string $column  Columna.
	 * @param int    $post_id ID.
	 * @return void
	 */
	public static function column_content( $column, $post_id ) {
		$rule = new PPG_Rule( $post_id );

		switch ( $column ) {
			case 'ppg_conditions':
				$parts = array();
				if ( $rule->is( 'use_categories' ) ) {
					$names = array();
					foreach ( $rule->get_categories() as $term_id ) {
						$term = get_term( $term_id, 'product_cat' );
						if ( $term && ! is_wp_error( $term ) ) {
							$names[] = $term->name;
						}
					}
					$parts[] = __( 'Categorías:', 'plug-product-gratis' ) . ' ' . ( $names ? implode( ', ', $names ) : '—' );
				}
				if ( $rule->is( 'use_amount' ) ) {
					$txt = __( 'Monto ≥', 'plug-product-gratis' ) . ' ' . wp_strip_all_tags( wc_price( (float) $rule->get( 'amount_min', 0 ) ) );
					if ( (float) $rule->get( 'amount_max', 0 ) > 0 ) {
						$txt .= ' — ' . wp_strip_all_tags( wc_price( (float) $rule->get( 'amount_max', 0 ) ) );
					}
					$parts[] = $txt;
				}
				echo $parts ? esc_html( implode( ' | ', $parts ) ) : '—';
				break;

			case 'ppg_gifts':
				$names = array();
				foreach ( $rule->get_gifts() as $gift ) {
					$product = wc_get_product( $gift['id'] );
					if ( $product ) {
						$names[] = wp_strip_all_tags( $product->get_formatted_name() ) . ' × ' . $gift['qty'];
					}
				}
				echo $names ? esc_html( implode( ', ', $names ) ) : '—';
				break;

			case 'ppg_schedule':
				if ( ! $rule->is( 'date_enabled' ) && ! $rule->is( 'time_enabled' ) ) {
					esc_html_e( 'Siempre', 'plug-product-gratis' );
					break;
				}
				$out = array();
				if ( $rule->is( 'date_enabled' ) ) {
					$start = $rule->get( 'date_start' );
					$end   = $rule->get( 'date_end' );
					$out[] = ( $start ? $start : '…' ) . ' → ' . ( $end ? $end : '…' );
				}
				if ( $rule->is( 'time_enabled' ) ) {
					$ts    = $rule->get( 'time_start' );
					$te    = $rule->get( 'time_end' );
					$out[] = ( $ts && $te ) ? $ts . '–' . $te : __( 'Días concretos', 'plug-product-gratis' );
				}
				echo esc_html( implode( ' | ', $out ) );
				break;

			case 'ppg_status':
				if ( 'publish' !== get_post_status( $post_id ) ) {
					echo '<span class="ppg-badge ppg-badge-off">' . esc_html__( 'Inactiva', 'plug-product-gratis' ) . '</span>';
				} elseif ( $rule->is_scheduled_now() ) {
					echo '<span class="ppg-badge ppg-badge-on">' . esc_html__( 'Activa ahora', 'plug-product-gratis' ) . '</span>';
				} else {
					echo '<span class="ppg-badge ppg-badge-wait">' . esc_html__( 'Fuera de fecha', 'plug-product-gratis' ) . '</span>';
				}
				break;
		}
	}

	/* --------------------------------------------------------------------- *
	 * Página de ajustes.
	 * --------------------------------------------------------------------- */

	/**
	 * Añade el submenú de ajustes.
	 *
	 * @return void
	 */
	public static function settings_menu() {
		// El submenú cuelga del menú de WooCommerce, igual que el listado de reglas.
		// Colgarlo de "edit.php?post_type=..." rompe el hook porque ese menú padre no existe.
		add_submenu_page(
			'woocommerce',
			__( 'Ajustes de productos gratis', 'plug-product-gratis' ),
			__( 'Ajustes de regalos', 'plug-product-gratis' ),
			'manage_woocommerce',
			'ppg-settings',
			array( __CLASS__, 'settings_page' )
		);
	}

	/**
	 * Renderiza la página de ajustes.
	 *
	 * @return void
	 */
	public static function settings_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'No tienes permisos para ver esta página.', 'plug-product-gratis' ) );
		}

		if ( isset( $_POST['ppg_settings_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['ppg_settings_nonce'] ) ), 'ppg_save_settings' ) ) {
			PPG_Settings::save( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Ajustes guardados.', 'plug-product-gratis' ) . '</p></div>';
		}

		$s = PPG_Settings::all();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Ajustes de productos gratis', 'plug-product-gratis' ); ?></h1>
			<form method="post">
				<?php wp_nonce_field( 'ppg_save_settings', 'ppg_settings_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Comportamiento en el carrito', 'plug-product-gratis' ); ?></th>
						<td>
							<label><input type="checkbox" name="allow_remove" value="yes" <?php checked( 'yes', $s['allow_remove'] ); ?> /> <?php esc_html_e( 'Permitir que el cliente elimine el regalo del carrito', 'plug-product-gratis' ); ?></label><br />
							<label><input type="checkbox" name="remember_remove" value="yes" <?php checked( 'yes', $s['remember_remove'] ); ?> /> <?php esc_html_e( 'Si lo elimina, no volver a añadirlo durante la sesión', 'plug-product-gratis' ); ?></label><br />
							<label><input type="checkbox" name="allow_qty" value="yes" <?php checked( 'yes', $s['allow_qty'] ); ?> /> <?php esc_html_e( 'Permitir cambiar la cantidad del regalo', 'plug-product-gratis' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Acumular reglas', 'plug-product-gratis' ); ?></th>
						<td>
							<label><input type="checkbox" name="stack_rules" value="yes" <?php checked( 'yes', $s['stack_rules'] ); ?> /> <?php esc_html_e( 'Aplicar todas las reglas que se cumplan', 'plug-product-gratis' ); ?></label>
							<p class="description"><?php esc_html_e( 'Si lo desactivas, solo se aplica la primera regla que coincida según su prioridad.', 'plug-product-gratis' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ppg_price_text"><?php esc_html_e( 'Texto del precio', 'plug-product-gratis' ); ?></label></th>
						<td>
							<input type="text" id="ppg_price_text" name="price_text" value="<?php echo esc_attr( $s['price_text'] ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'Se muestra en lugar del precio 0 en el carrito. Déjalo vacío para mostrar el precio normal de WooCommerce.', 'plug-product-gratis' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ppg_badge_text"><?php esc_html_e( 'Etiqueta del regalo', 'plug-product-gratis' ); ?></label></th>
						<td>
							<input type="text" id="ppg_badge_text" name="badge_text" value="<?php echo esc_attr( $s['badge_text'] ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'Distintivo que acompaña al nombre del producto regalado.', 'plug-product-gratis' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Precio original', 'plug-product-gratis' ); ?></th>
						<td>
							<label><input type="checkbox" name="show_original" value="yes" <?php checked( 'yes', $s['show_original'] ); ?> /> <?php esc_html_e( 'Mostrar el precio original tachado junto al texto de gratis', 'plug-product-gratis' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Modo diagnóstico', 'plug-product-gratis' ); ?></th>
						<td>
							<label><input type="checkbox" name="debug" value="yes" <?php checked( 'yes', $s['debug'] ); ?> /> <?php esc_html_e( 'Registrar cada evaluación del carrito', 'plug-product-gratis' ); ?></label>
							<p class="description">
								<?php esc_html_e( 'Anota por qué se aplica o no cada regla. Consúltalo en WooCommerce → Estado → Registros, fuente "plug-product-gratis". Desactívalo cuando termines: genera muchos registros.', 'plug-product-gratis' ); ?>
								<br />
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-status&tab=logs' ) ); ?>"><?php esc_html_e( 'Abrir los registros', 'plug-product-gratis' ); ?></a>
							</p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
