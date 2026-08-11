/* global jQuery, ppgGiftIndex */
( function ( $ ) {
	'use strict';

	$( function () {

		// Mostrar/ocultar bloques dependientes de un checkbox.
		$( document ).on( 'change', '.ppg-toggle', function () {
			var target = $( this ).data( 'target' );
			if ( ! target ) {
				return;
			}
			$( target ).toggle( $( this ).is( ':checked' ) );
		} );

		// Añadir fila de regalo.
		$( document ).on( 'click', '.ppg-add-gift', function ( e ) {
			e.preventDefault();

			var index = ( typeof ppgGiftIndex === 'undefined' ) ? 0 : ppgGiftIndex;
			var tpl   = $( '#tmpl-ppg-gift-row' ).html();

			if ( ! tpl ) {
				return;
			}

			$( '#ppg-gifts' ).append( tpl.replace( /__INDEX__/g, index ) );

			if ( typeof ppgGiftIndex !== 'undefined' ) {
				ppgGiftIndex = index + 1;
			}

			// Inicializa select2 en la fila nueva.
			$( document.body ).trigger( 'wc-enhanced-select-init' );
		} );

		// Quitar fila de regalo.
		$( document ).on( 'click', '.ppg-remove-row', function ( e ) {
			e.preventDefault();
			$( this ).closest( '.ppg-gift-row' ).remove();
		} );

		// Aviso si se publica una regla sin condiciones o sin regalos.
		$( '#post' ).on( 'submit', function () {
			var hasCondition = $( 'input[name="_ppg_use_categories"]' ).is( ':checked' ) || $( 'input[name="_ppg_use_amount"]' ).is( ':checked' );
			var hasGift      = false;

			$( '#ppg-gifts select.wc-product-search' ).each( function () {
				if ( $( this ).val() ) {
					hasGift = true;
				}
			} );

			if ( ! hasCondition || ! hasGift ) {
				return window.confirm(
					'La regla no tiene ' +
					( ! hasCondition ? 'ninguna condición activada' : '' ) +
					( ! hasCondition && ! hasGift ? ' ni ' : '' ) +
					( ! hasGift ? 'ningún producto de regalo' : '' ) +
					'. No se aplicará en la tienda. ¿Guardar de todos modos?'
				);
			}
		} );
	} );

} )( jQuery );
