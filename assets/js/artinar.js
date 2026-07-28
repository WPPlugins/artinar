(function () {
	'use strict';

	// Site-wide settings. Each placement may override any of these through a
	// data attribute on its own container, so several placements with different
	// wording or styling can live on one page.
	var config = window.artinar || {};

	var ICON = '<svg class="art-in-ar-button-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 2.8 3.5 7.4v9.2L12 21.2l8.5-4.6V7.4z"/><path d="M3.5 7.4 12 12l8.5-4.6"/><path d="M12 12v9.2"/></svg>';

	var STYLES = ['theme', 'filled', 'outline'];
	var WIDTHS = ['full', 'auto'];

	/**
	 * Validate that a URL uses a safe protocol (http/https only).
	 */
	function isSafeUrl(url) {
		if (!url || typeof url !== 'string') return false;
		try {
			var parsed = new URL(url, window.location.href);
			return parsed.protocol === 'https:' || parsed.protocol === 'http:';
		} catch (e) {
			return false;
		}
	}

	/**
	 * Read a string setting: this placement's override, else the site-wide value,
	 * else the built-in default.
	 */
	function readText(container, attribute, siteWide, fallback) {
		var value = container.getAttribute('data-' + attribute);
		if (value !== null) return value;
		if (typeof siteWide === 'string' && siteWide !== '') return siteWide;
		return fallback;
	}

	function readBool(container, attribute, siteWide) {
		var value = container.getAttribute('data-' + attribute);
		if (value !== null) return value === '1' || value === 'true' || value === 'yes';
		return !!siteWide;
	}

	function readChoice(container, attribute, siteWide, allowed, fallback) {
		var value = container.getAttribute('data-' + attribute) || siteWide || fallback;
		return allowed.indexOf(value) === -1 ? fallback : value;
	}

	function readSettings(container) {
		return {
			buttonText: readText(container, 'text', config.buttonText, 'View on your wall'),
			fallbackText: readText(container, 'fallback', config.fallbackText, 'For the best experience, view this product in 3D on your phone.'),
			enableQR: readBool(container, 'qr', config.enableQR),
			qrTitle: readText(container, 'qr-title', config.qrTitle, 'See this artwork on your own wall'),
			qrNote: readText(container, 'qr-note', config.qrNote, ''),
			style: readChoice(container, 'style', config.buttonStyle, STYLES, 'theme'),
			width: readChoice(container, 'width', config.buttonWidth, WIDTHS, 'full'),
			accent: readText(container, 'color', config.accentColor, ''),
			showIcon: readBool(container, 'icon', config.showIcon)
		};
	}

	/**
	 * Per-variation preview URLs, encoded as "id:urlencoded,id:urlencoded".
	 */
	function readVariations(container) {
		var raw = container.getAttribute('data-variations');
		var map = {};
		if (!raw) return map;

		raw.split(',').forEach(function (pair) {
			var separator = pair.indexOf(':');
			if (separator === -1) return;
			try {
				map[pair.slice(0, separator)] = decodeURIComponent(pair.slice(separator + 1));
			} catch (e) {
				/* Skip a malformed pair rather than losing the whole set. */
			}
		});

		return map;
	}

	function createButton(url, settings) {
		var a = document.createElement('a');
		a.href = isSafeUrl(url) ? url : '#';
		a.textContent = settings.buttonText || 'View on your wall';

		var classes = ['art-in-ar-button'];
		if (settings.style === 'theme') {
			// Let the theme's own button styling do the work.
			classes.unshift('button');
		} else {
			classes.push('art-in-ar-button--' + settings.style);
		}
		classes.push('art-in-ar-button--' + settings.width);
		a.className = classes.join(' ');

		if (settings.showIcon) {
			a.insertAdjacentHTML('afterbegin', ICON);
		}

		a.setAttribute('data-artinar', '1');
		return a;
	}

	function buildQRCard(url, settings) {
		var wrap = document.createElement('div');
		wrap.className = 'art-in-ar-qr';

		var body = document.createElement('div');
		body.className = 'art-in-ar-qr-body';

		var h = document.createElement('div');
		h.className = 'art-in-ar-qr-title';
		h.textContent = settings.qrTitle || 'See this artwork on your own wall';
		body.appendChild(h);

		var scan = document.createElement('div');
		scan.className = 'art-in-ar-qr-scan';

		var qrContainer = document.createElement('div');
		qrContainer.className = 'art-in-ar-qr-image';
		scan.appendChild(qrContainer);

		if (typeof QRCodeStyling !== 'undefined') {
			var color = settings.accent || '#000000';
			var qrCode = new QRCodeStyling({
				width: 220,
				height: 220,
				margin: 4,
				data: url,
				dotsOptions: { color: color, type: 'rounded' },
				cornersSquareOptions: { color: color, type: 'extra-rounded' },
				cornersDotOptions: { color: color, type: 'dot' },
				backgroundOptions: { color: '#ffffff' },
				imageOptions: { crossOrigin: 'anonymous', margin: 2 }
			});
			qrCode.append(qrContainer);
		}

		var note = settings.qrNote || settings.fallbackText;
		if (note) {
			var p = document.createElement('div');
			p.className = 'art-in-ar-qr-note';
			p.textContent = note;
			scan.appendChild(p);
		}

		body.appendChild(scan);
		wrap.appendChild(body);
		return wrap;
	}

	function detectDevice() {
		var ua = navigator.userAgent || '';
		return {
			isIOS: /iPad|iPhone|iPod/.test(ua) && !window.MSStream,
			isAndroid: /android/i.test(ua)
		};
	}

	function initContainer(container) {
		if (!container || container.__artinarInit) return;
		container.__artinarInit = true;

		// The preview URL points at the AR interstitial (the Wall app), which
		// shows the intro step and then launches native AR on the phone.
		var previewUrl = container.getAttribute('data-preview') || '';
		var settings = readSettings(container);

		var message = container.querySelector('.art-in-ar-message');
		if (!message) {
			message = document.createElement('p');
			message.className = 'art-in-ar-message';
			container.appendChild(message);
		}

		// One custom property drives the button and the QR code alike.
		if (settings.accent) {
			container.style.setProperty('--artinar-accent', settings.accent);
		}

		// Clean up previous elements in case of re-initialization.
		var oldBtn = container.querySelector('a[data-artinar="1"]');
		if (oldBtn) oldBtn.remove();
		var oldQR = container.querySelector('.art-in-ar-qr');
		if (oldQR) oldQR.remove();

		if (!isSafeUrl(previewUrl)) {
			message.textContent = '';
			return;
		}

		var device = detectDevice();

		if (device.isIOS || device.isAndroid) {
			// On a phone: link straight to the interstitial.
			container.insertBefore(createButton(previewUrl, settings), container.firstChild);
			message.textContent = '';
		} else if (settings.enableQR) {
			// On desktop/unsupported: let the visitor scan to open the interstitial on their phone.
			container.appendChild(buildQRCard(previewUrl, settings));
			message.textContent = '';
		} else {
			message.textContent = settings.fallbackText;
		}
	}

	function reinitContainer(container) {
		container.__artinarInit = false;
		initContainer(container);
	}

	function initAll() {
		document.querySelectorAll('.art-in-ar-container').forEach(initContainer);
	}

	/**
	 * Keep every container in sync with the selected variation. Bound per
	 * container so a page with more than one placement switches them all.
	 */
	function bindVariationEvents() {
		if (typeof jQuery === 'undefined') return;

		document.querySelectorAll('.art-in-ar-container').forEach(function (container) {
			if (container.__artinarBound) return;

			var variations = readVariations(container);
			if (!Object.keys(variations).length) return;

			var $form = jQuery(container).closest('form.variations_form');
			if (!$form.length) $form = jQuery('form.variations_form').first();
			if (!$form.length) return;

			container.__artinarBound = true;
			var originalPreview = container.getAttribute('data-preview') || '';

			$form.on('found_variation', function (event, variation) {
				container.setAttribute('data-preview', variations[variation.variation_id] || originalPreview);
				reinitContainer(container);
			});

			$form.on('reset_data', function () {
				container.setAttribute('data-preview', originalPreview);
				reinitContainer(container);
			});
		});
	}

	function init() {
		initAll();
		bindVariationEvents();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}

	// Watch for containers added after initial load (e.g. WooCommerce Blocks, AJAX, page builders).
	new MutationObserver(function (mutations) {
		for (var i = 0; i < mutations.length; i++) {
			var nodes = mutations[i].addedNodes;
			for (var j = 0; j < nodes.length; j++) {
				if (nodes[j].nodeType !== 1) continue;
				if (nodes[j].classList.contains('art-in-ar-container')) {
					initContainer(nodes[j]);
					bindVariationEvents();
				} else if (nodes[j].querySelectorAll) {
					var found = nodes[j].querySelectorAll('.art-in-ar-container');
					if (found.length) {
						found.forEach(initContainer);
						bindVariationEvents();
					}
				}
			}
		}
	}).observe(document.documentElement, { childList: true, subtree: true });
})();
