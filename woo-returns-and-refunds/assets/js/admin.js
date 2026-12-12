( function () {
	'use strict';

	var form = document.querySelector( '.wrr-refund-form' );

	if ( ! form ) {
		return;
	}

	var destination = form.querySelector( '#wrr_destination' );
	var amountInput = form.querySelector( '#wrr_amount' );
	var creditField = form.querySelector( '.wrr-credit-field' );
	var creditInput = form.querySelector( '#wrr_credit_amount' );
	var itemInputs = form.querySelectorAll( '.wrr-item-qty' );
	var itemsTouched = false;

	function itemsTotal() {
		var total = 0;

		itemInputs.forEach( function ( input ) {
			var qty = parseInt( input.value, 10 ) || 0;
			var lineTotal = parseFloat( input.getAttribute( 'data-line-total' ) ) || 0;

			total += qty * lineTotal;
		} );

		return total;
	}

	function refresh() {
		var showCredit = 'split' === destination.value;

		creditField.classList.toggle( 'wrr-hidden', ! showCredit );

		if ( showCredit ) {
			if ( ! itemsTouched ) {
				amountInput.value = '0.00';
				creditInput.value = amountInput.max;
			}

			creditInput.max = amountInput.max;
			return;
		}

		if ( ! itemsTouched && parseFloat( amountInput.value ) === 0 ) {
			amountInput.value = amountInput.max;
		}
	}

	destination.addEventListener( 'change', refresh );

	itemInputs.forEach( function ( input ) {
		input.addEventListener( 'input', function () {
			itemsTouched = true;

			var total = itemsTotal();

			if ( total > 0 ) {
				amountInput.value = total.toFixed( 2 );

				if ( 'split' === destination.value ) {
					creditInput.value = '0.00';
				}
			}
		} );
	} );

	amountInput.addEventListener( 'input', function () {
		itemsTouched = false;
	} );

	refresh();
}() );