/**
 * Live preview for the QR card on the settings screen.
 *
 * The card is not redrawn by a copy of the front-end code: a fresh container
 * with the current form values as data attributes is dropped into the page, and
 * the real front-end script picks it up through its own MutationObserver. What
 * the merchant sees here is literally what the shop renders.
 */

/**
 * Tabs on the settings screen.
 *
 * The tab links are real URLs (?tab=…), so the page works without this script.
 * With it, a click switches panels in place: every panel stays in the one form,
 * so saving on one tab keeps the settings on the others. The address bar and
 * the form's return address follow the open tab, so saving lands back on it.
 */
( function () {
	'use strict';

	var links = document.querySelectorAll( '[data-artinar-tab-link]' );
	var panels = document.querySelectorAll( '[data-artinar-panel]' );
	var layout = document.querySelector( '.artinar-settings-layout' );
	var referer = document.querySelector( '.artinar-settings-form input[name="_wp_http_referer"]' );
	if ( ! links.length || ! panels.length ) {
		return;
	}

	function urlFor( tab ) {
		var url = new URL( window.location.href );
		url.searchParams.set( 'tab', tab );
		url.searchParams.delete( 'settings-updated' );
		return url;
	}

	function show( tab ) {
		var hasPreview = false;

		Array.prototype.forEach.call( panels, function ( panel ) {
			var active = panel.getAttribute( 'data-artinar-panel' ) === tab;
			panel.hidden = ! active;
			if ( active ) {
				hasPreview = '1' === panel.getAttribute( 'data-artinar-preview' );
			}
		} );

		Array.prototype.forEach.call( links, function ( link ) {
			var active = link.getAttribute( 'data-artinar-tab-link' ) === tab;
			link.classList.toggle( 'nav-tab-active', active );
			if ( active ) {
				link.setAttribute( 'aria-current', 'page' );
			} else {
				link.removeAttribute( 'aria-current' );
			}
		} );

		if ( layout ) {
			layout.classList.toggle( 'artinar-no-preview', ! hasPreview );
		}

		var url = urlFor( tab );
		if ( referer ) {
			referer.value = url.pathname + url.search;
		}
		return url;
	}

	Array.prototype.forEach.call( links, function ( link ) {
		link.addEventListener( 'click', function ( event ) {
			if ( event.metaKey || event.ctrlKey || event.shiftKey || 1 === event.button ) {
				return; // Opening in a new tab or window: leave it to the browser.
			}
			event.preventDefault();
			var url = show( link.getAttribute( 'data-artinar-tab-link' ) );
			window.history.replaceState( null, '', url );
		} );
	} );

	// A field the browser flags as invalid on submit may sit on a hidden tab;
	// open that tab first so the message is visible.
	Array.prototype.forEach.call( panels, function ( panel ) {
		panel.addEventListener( 'invalid', function () {
			if ( panel.hidden ) {
				show( panel.getAttribute( 'data-artinar-panel' ) );
			}
		}, true );
	} );
} )();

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
		// The popup is shown opened, so its styling can be judged at a glance.
		container.setAttribute( 'data-qr-open', '1' );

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

	/*
	 * House style presets.
	 *
	 * A preset is nothing more than a set of values for the fields that already
	 * exist, derived from one brand colour. Filling the form rather than storing
	 * a preset keeps every field adjustable afterwards, and means the shop
	 * renders exactly what it rendered before.
	 */
	var brandInput = document.getElementById( 'artinar-brand-color' );
	var presetButtons = document.querySelectorAll( '[data-artinar-preset]' );
	if ( ! brandInput || ! presetButtons.length ) {
		return;
	}

	function channels( hex ) {
		var value = parseInt( hex.slice( 1 ), 16 );
		return [ ( value >> 16 ) & 255, ( value >> 8 ) & 255, value & 255 ];
	}

	/**
	 * Blend two hex colours; amount is how much of the second one goes in.
	 */
	function mix( from, to, amount ) {
		var a = channels( from );
		var b = channels( to );
		return '#' + a.map( function ( channel, index ) {
			var blended = Math.round( channel + ( b[ index ] - channel ) * amount );
			return ( '0' + blended.toString( 16 ) ).slice( -2 );
		} ).join( '' );
	}

	function isLight( hex ) {
		var c = channels( hex );
		return ( 0.299 * c[ 0 ] + 0.587 * c[ 1 ] + 0.114 * c[ 2 ] ) > 160;
	}

	/**
	 * The code itself always gets a darkened brand colour on a white tile: a
	 * scanner needs the contrast, whatever the brand colour is.
	 */
	var PRESETS = {
		soft: function ( brand ) {
			return {
				artinar_qr_color: mix( brand, '#000000', 0.55 ),
				artinar_qr_corner_color: isLight( brand ) ? mix( brand, '#000000', 0.45 ) : brand,
				artinar_qr_gradient: isLight( brand ) ? '' : brand,
				artinar_qr_style: 'rounded',
				artinar_qr_card_background: mix( brand, '#ffffff', 0.92 ),
				artinar_qr_card_border: mix( brand, '#ffffff', 0.75 ),
				artinar_qr_card_text: mix( brand, '#000000', 0.7 ),
				artinar_qr_card_radius: 16,
				artinar_qr_card_shadow: true,
				artinar_qr_pulse: true
			};
		},
		minimal: function ( brand ) {
			return {
				artinar_qr_color: mix( brand, '#000000', 0.55 ),
				artinar_qr_corner_color: '',
				artinar_qr_gradient: '',
				artinar_qr_style: 'square',
				artinar_qr_card_background: 'transparent',
				artinar_qr_card_border: 'none',
				artinar_qr_card_text: '',
				artinar_qr_card_radius: 0,
				artinar_qr_card_shadow: false,
				artinar_qr_pulse: false
			};
		},
		bold: function ( brand ) {
			return {
				artinar_qr_color: mix( brand, '#000000', 0.6 ),
				artinar_qr_corner_color: '',
				artinar_qr_gradient: '',
				artinar_qr_style: 'rounded',
				artinar_qr_card_background: brand,
				artinar_qr_card_border: 'none',
				artinar_qr_card_text: isLight( brand ) ? mix( brand, '#000000', 0.8 ) : '#ffffff',
				artinar_qr_card_radius: 20,
				artinar_qr_card_shadow: true,
				artinar_qr_pulse: true
			};
		},
		dark: function ( brand ) {
			return {
				artinar_qr_color: mix( brand, '#000000', 0.75 ),
				artinar_qr_corner_color: mix( brand, '#000000', 0.45 ),
				artinar_qr_gradient: '',
				artinar_qr_style: 'dots',
				artinar_qr_card_background: mix( brand, '#000000', 0.86 ),
				artinar_qr_card_border: mix( brand, '#000000', 0.6 ),
				artinar_qr_card_text: '#ffffff',
				artinar_qr_card_radius: 16,
				artinar_qr_card_shadow: true,
				artinar_qr_pulse: true
			};
		},
		classic: function () {
			return {
				artinar_qr_color: '',
				artinar_qr_corner_color: '',
				artinar_qr_gradient: '',
				artinar_qr_style: 'rounded',
				artinar_qr_card_background: '',
				artinar_qr_card_border: '',
				artinar_qr_card_text: '',
				artinar_qr_card_radius: config.radiusDefault,
				artinar_qr_card_shadow: true,
				artinar_qr_pulse: true
			};
		}
	};

	function setField( id, value ) {
		var input = document.getElementById( id );
		if ( ! input ) {
			return;
		}
		if ( 'checkbox' === input.type ) {
			input.checked = !! value;
		} else {
			input.value = value;
		}
	}

	var activePreset = '';

	function applyPreset( name ) {
		var brand = brandInput.value;
		var values = PRESETS[ name ]( brand );

		// The code sits on its own white tile in every style.
		values.artinar_qr_background = '';
		// The button follows the brand colour too, except in the plugin's own
		// classic look, which leaves the accent as it was.
		if ( 'classic' !== name ) {
			values.artinar_accent_color = brand;
		}

		Object.keys( values ).forEach( function ( id ) {
			setField( id, values[ id ] );
		} );

		activePreset = name;
		Array.prototype.forEach.call( presetButtons, function ( button ) {
			button.classList.toggle( 'is-active', button.getAttribute( 'data-artinar-preset' ) === name );
		} );

		scheduleRender();
	}

	Array.prototype.forEach.call( presetButtons, function ( button ) {
		button.addEventListener( 'click', function () {
			applyPreset( button.getAttribute( 'data-artinar-preset' ) );
		} );
	} );

	// Changing the brand colour re-applies the style that was last picked.
	brandInput.addEventListener( 'input', function () {
		if ( activePreset ) {
			applyPreset( activePreset );
		}
	} );
} )();
