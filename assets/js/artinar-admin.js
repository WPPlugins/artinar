/**
 * Live preview for the QR card on the settings screen.
 *
 * The card is not redrawn by a copy of the front-end code: a fresh container
 * with the current form values as data attributes is dropped into the page, and
 * the real front-end script picks it up through its own MutationObserver. What
 * the merchant sees here is literally what the shop renders.
 */
( function () {
	'use strict';

	var config = window.artinarAdmin || {};
	var fields = config.fields || {};

	var stage = document.querySelector( '.artinar-preview-stage' );
	if ( ! stage || ! config.previewUrl ) {
		return;
	}

	/**
	 * The value a single field contributes, already resolved: a checkbox
	 * becomes 1 or 0, and an empty field falls back to its default so the
	 * preview shows the wording or size a visitor would really get.
	 */
	function valueOf( input, fallback ) {
		if ( 'checkbox' === input.type ) {
			return input.checked ? '1' : '0';
		}

		var value = ( input.value || '' ).trim();

		return '' !== value ? value : fallback;
	}

	function render() {
		var container = document.createElement( 'div' );
		container.className = 'art-in-ar-container';
		container.setAttribute( 'data-preview', config.previewUrl );

		Object.keys( fields ).forEach( function ( option ) {
			var input = document.getElementById( option );
			if ( ! input ) {
				return;
			}
			container.setAttribute( fields[ option ].attribute, valueOf( input, fields[ option ].fallback ) );
		} );

		// Replacing the node rather than mutating it keeps the front-end's
		// "initialise once" guard honest, and clears the previous canvas.
		stage.textContent = '';
		stage.appendChild( container );
	}

	var pending;

	/**
	 * Drawing a QR code is canvas work, so typing a colour by hand should not
	 * redraw it on every keystroke.
	 */
	function scheduleRender() {
		window.clearTimeout( pending );
		pending = window.setTimeout( render, 150 );
	}

	Object.keys( fields ).forEach( function ( option ) {
		var input = document.getElementById( option );
		if ( ! input ) {
			return;
		}
		input.addEventListener( 'input', scheduleRender );
		input.addEventListener( 'change', scheduleRender );
	} );

	render();
} )();
