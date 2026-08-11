=== Plug Product Gratis ===
Contributors: plug
Tags: woocommerce, regalo, promocion, free gift, carrito
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
WC requires at least: 7.0
WC tested up to: 9.9
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Añade automáticamente uno o varios productos gratis al carrito según las categorías compradas, el monto del carrito y un rango de fecha/hora configurable.

== Description ==

Plug Product Gratis permite crear reglas ilimitadas de producto de regalo para WooCommerce:

* Regalo por comprar productos de una o varias categorías (coincidencia "cualquiera" o "todas", con cantidad mínima).
* Regalo por alcanzar un monto de carrito (con monto mínimo, máximo opcional para crear tramos y opción de repetir el regalo por cada múltiplo).
* Combinación de ambas condiciones con lógica Y / O.
* Uno o varios productos de regalo por regla, cada uno con su cantidad; admite variaciones.
* Vigencia por rango de fecha y hora, días de la semana y franja horaria diaria (zona horaria de WordPress).
* Prioridad entre reglas, reglas exclusivas y limitación por rol de usuario.
* Bloqueo opcional de la cantidad y de la eliminación del regalo en el carrito.
* Compatible con HPOS y con los bloques de carrito/pago.

Los regalos se añaden con precio 0, se retiran solos cuando la regla deja de cumplirse y no se mezclan con el mismo producto comprado a precio normal.

== Installation ==

1. Sube la carpeta `plug-product-gratis` a `/wp-content/plugins/` o instala el ZIP desde Plugins → Añadir nuevo → Subir plugin.
2. Activa el plugin.
3. Ve a WooCommerce → Productos gratis y crea tu primera regla.

== Changelog ==

= 1.0.2 =
* Nuevo: panel de diagnóstico en el editor de la regla que avisa de productos no comprables, sin stock, variables sin variación elegida, reglas sin condiciones o sin regalos.
* Nuevo: modo diagnóstico que registra cada evaluación del carrito en WooCommerce → Estado → Registros.

= 1.0.1 =
* Corregido: la página de ajustes se registra bajo el menú de WooCommerce (admin.php?page=ppg-settings). Antes devolvía "no tienes permisos" al colgar de un menú padre inexistente.

= 1.0.0 =
* Versión inicial.
