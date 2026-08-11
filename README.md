# Plug Product Gratis — Manual

Plugin de WooCommerce que agrega automáticamente uno o varios productos **con valor 0** al carrito del cliente cuando se cumplen las condiciones que definas.

## Instalación

1. Comprime la carpeta `plug-product-gratis` en un ZIP (ya tienes uno generado: `plug-product-gratis.zip`).
2. En WordPress: **Plugins → Añadir nuevo → Subir plugin** → selecciona el ZIP → **Instalar** → **Activar**.
3. Alternativa por FTP: copia la carpeta `plug-product-gratis` dentro de `/wp-content/plugins/`.

Requisitos: WordPress 6.0+, WooCommerce 7.0+, PHP 7.4+.

## Dónde se configura

- **WooCommerce → Productos gratis**: listado y creación de reglas.
- **WooCommerce → Ajustes de regalos**: comportamiento general en el carrito (`admin.php?page=ppg-settings`).

## Crear una regla

Cada regla tiene cuatro bloques:

### 1. Condiciones

**Por categorías de producto**
- Selecciona una o varias categorías (incluye subcategorías automáticamente: si eliges la categoría padre, cuentan los productos de sus hijas).
- *Coincidencia*: `Cualquiera` (basta con que compre de una) o `Todas` (debe haber productos de todas las categorías elegidas).
- *Cantidad mínima*: número de artículos de esas categorías que debe haber en el carrito.

**Por monto del carrito**
- *Monto mínimo*: el regalo se activa a partir de ese valor.
- *Monto máximo* (opcional): permite crear tramos, por ejemplo 50–100 regala A y 100+ regala B.
- *El monto se calcula sobre*: todo el carrito, o solo los productos de las categorías seleccionadas.
- *Repetir el regalo por cada múltiplo*: con mínimo 50 y un carrito de 160, se añaden 3 unidades del regalo (limitable con "máximo de repeticiones").

**Lógica**: si activas ambas condiciones eliges si se deben cumplir las dos (Y) o al menos una (O).

> El monto se calcula con el precio de los productos por su cantidad, excluyendo los propios regalos y sin contar envío.

### 2. Productos gratis

Añade tantas filas como quieras: cada una es un producto (o una variación concreta) y su cantidad. El buscador es el mismo de WooCommerce.

Requisitos del producto regalado: debe ser **comprable** (con precio definido, aunque sea 0) y **tener stock**. Si no lo está, la regla simplemente no lo añade.

### 3. Vigencia

- **Rango de fecha y hora**: inicio y fin con fecha + hora. Puedes dejar vacío el inicio (empieza ya) o el fin (no caduca). Usa la zona horaria de WordPress.
- **Días de la semana y franja horaria diaria**: por ejemplo, solo viernes y sábados de 18:00 a 22:00. Si "Desde" es mayor que "Hasta", la franja cruza la medianoche (22:00–02:00).

### 4. Opciones avanzadas (columna lateral)

- **Prioridad**: número mayor = se evalúa antes.
- **Regla exclusiva**: si se cumple, no se evalúan las reglas de menor prioridad.
- **Roles de usuario**: limita la promoción a ciertos roles o a visitantes sin cuenta.

**Importante**: la regla solo se aplica si está **publicada**. Guárdala como borrador para desactivarla temporalmente.

## Ajustes generales

| Ajuste | Efecto |
|---|---|
| Permitir eliminar el regalo | Muestra u oculta la "x" del regalo en el carrito |
| No volver a añadirlo tras eliminarlo | Respeta la decisión del cliente durante su sesión |
| Permitir cambiar la cantidad | Si está desactivado, la cantidad queda fija |
| Acumular reglas | Aplica todas las reglas que coincidan; desactivado, solo la primera por prioridad |
| Texto del precio | Texto que sustituye al 0,00 (ej. "Gratis") |
| Etiqueta del regalo | Distintivo junto al nombre del producto |
| Precio original tachado | Muestra el valor del regalo tachado |

## Comportamiento en el carrito

- El regalo se añade y se retira solo cada vez que se recalcula el carrito.
- Si el cliente ya compra el mismo producto a precio normal, la línea del regalo se mantiene **separada**.
- En el pedido, la línea queda registrada a 0 con la meta `_ppg_gift_rule` (id de la regla) y una meta visible "Promoción".

## Ejemplos rápidos

**Regalo por categoría**: condición "Por categorías" → categoría *Cafés*, coincidencia *Cualquiera*, cantidad mínima 1 → regalo: taza × 1.

**Regalo por monto con fecha**: condición "Por monto" → mínimo 100 → vigencia 01/12 00:00 a 24/12 23:59 → regalo: set navideño × 1.

**Ambas**: categorías *Vinos* **Y** monto ≥ 80 → regalos: sacacorchos × 1 y copa × 2.

**Happy hour**: monto ≥ 30, días viernes y sábado, franja 18:00–22:00 → regalo: postre × 1.

## El regalo no aparece en el carrito

1. Abre la regla: el panel **Diagnóstico** (columna derecha) marca en rojo los problemas de configuración: producto sin precio, sin stock, producto variable sin variación elegida, regla sin condiciones o sin regalos guardados.
2. Si el diagnóstico está limpio, activa **WooCommerce → Ajustes de regalos → Modo diagnóstico**, recarga la página del carrito y mira **WooCommerce → Estado → Registros**, fuente `plug-product-gratis`. Verás por cada regla el total del carrito, los artículos que coinciden con las categorías y si cada condición se cumple.
3. Causas frecuentes:
   - El producto de regalo **no tiene precio**. WooCommerce lo considera no comprable y no se puede añadir; ponle precio `0`.
   - Se eligió el **producto variable padre** en vez de una variación.
   - El **monto se compara sin impuestos ni envío**: si tu tienda muestra precios con IVA incluido, el subtotal real puede ser menor de lo que ves.
   - La regla está en **borrador** o fuera del rango de fechas.
   - El producto de regalo está **oculto en el catálogo** — eso sí funciona, pero si está en *borrador* no.
4. Desactiva el modo diagnóstico al terminar: genera un registro por cada carga del carrito.

## Ganchos para desarrolladores

```php
apply_filters( 'ppg_rule_is_active', $active, $rule );
apply_filters( 'ppg_rule_matches_cart', $matches, $rule, $items );
apply_filters( 'ppg_rule_gifts', $gifts, $rule, $items );
apply_filters( 'ppg_cart_items', $items, $cart );      // artículos usados para calcular el monto
apply_filters( 'ppg_desired_gifts', $desired, $cart ); // regalos finales antes de aplicarse
```

## Estructura de archivos

```
plug-product-gratis/
├─ plug-product-gratis.php        Arranque, constantes, compatibilidad HPOS/bloques
├─ includes/
│  ├─ class-ppg-post-type.php     Tipo de contenido "Regla de regalo"
│  ├─ class-ppg-rule.php          Modelo de regla + evaluación de condiciones
│  ├─ class-ppg-admin.php         Metaboxes, guardado, columnas y ajustes
│  ├─ class-ppg-cart.php          Motor del carrito (añadir/quitar/precio 0)
│  └─ class-ppg-settings.php      Ajustes globales
├─ assets/
│  ├─ css/admin.css, css/front.css
│  └─ js/admin.js
└─ readme.txt
```
