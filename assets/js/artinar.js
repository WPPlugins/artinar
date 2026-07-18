(function () {
	'use strict';

	var config = window.artinar || {};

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

	function createButton(url, text) {
		var a = document.createElement('a');
		a.href = isSafeUrl(url) ? url : '#';
		a.textContent = text || 'View on your wall';
		a.className = 'button';
		a.style.width = '100%';
		a.setAttribute('data-artinar', '1');
		return a;
	}

	function buildQRCard(url, title, note) {
		var wrap = document.createElement('div');
		wrap.className = 'art-in-ar-qr';

		var body = document.createElement('div');
		body.className = 'art-in-ar-qr-body';

		var h = document.createElement('div');
		h.className = 'art-in-ar-qr-title';
		h.textContent = title || 'See this artwork on your own wall';
		body.appendChild(h);

		var scan = document.createElement('div');
		scan.className = 'art-in-ar-qr-scan';

		var qrContainer = document.createElement('div');
		qrContainer.className = 'art-in-ar-qr-image';
		scan.appendChild(qrContainer);

		if (typeof QRCodeStyling !== 'undefined') {
			var qrCode = new QRCodeStyling({
				width: 220,
				height: 220,
				margin: 4,
				data: url,
				dotsOptions: { color: '#000000', type: 'rounded' },
				cornersSquareOptions: { color: '#000000', type: 'extra-rounded' },
				cornersDotOptions: { color: '#000000', type: 'dot' },
				backgroundOptions: { color: '#ffffff' },
				imageOptions: { crossOrigin: 'anonymous', margin: 2 }
			});
			qrCode.append(qrContainer);
		}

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

		var message = container.querySelector('.art-in-ar-message');
		if (!message) {
			message = document.createElement('p');
			message.className = 'art-in-ar-message';
			container.appendChild(message);
		}

		var device = detectDevice();
		var buttonText = config.buttonText || 'View on your wall';
		var fallbackText = config.fallbackText || 'For the best experience, view this product in 3D on your phone.';
		var enableQR = !!config.enableQR;
		var qrTitle = config.qrTitle || 'See this artwork on your own wall';
		var qrNote = config.qrNote || '';

		// Clean up previous elements in case of re-initialization.
		var oldBtn = container.querySelector('a[data-artinar="1"]');
		if (oldBtn) oldBtn.remove();
		var oldQR = container.querySelector('.art-in-ar-qr');
		if (oldQR) oldQR.remove();

		if (!isSafeUrl(previewUrl)) {
			message.textContent = '';
			return;
		}

		if (device.isIOS || device.isAndroid) {
			// On a phone: link straight to the interstitial.
			container.insertBefore(createButton(previewUrl, buttonText), container.firstChild);
			message.textContent = '';
		} else if (enableQR) {
			// On desktop/unsupported: let the visitor scan to open the interstitial on their phone.
			container.appendChild(buildQRCard(previewUrl, qrTitle, qrNote || fallbackText));
			message.textContent = '';
		} else {
			message.textContent = fallbackText;
		}
	}

	function reinitContainer(container) {
		container.__artinarInit = false;
		initContainer(container);
	}

	function initAll() {
		var containers = document.querySelectorAll('.art-in-ar-container');
		containers.forEach(initContainer);
	}

	function bindVariationEvents() {
		if (typeof jQuery === 'undefined') return;

		var $form = jQuery('form.variations_form');
		if (!$form.length) return;

		var container = document.querySelector('.art-in-ar-container');
		if (!container) return;

		var originalPreview = container.getAttribute('data-preview') || '';
		var variations = config.variations || {};

		$form.on('found_variation', function (event, variation) {
			var vData = variations[variation.variation_id];
			container.setAttribute('data-preview', (vData && vData.preview) || originalPreview);
			reinitContainer(container);
		});

		$form.on('reset_data', function () {
			container.setAttribute('data-preview', originalPreview);
			reinitContainer(container);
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
				} else if (nodes[j].querySelectorAll) {
					nodes[j].querySelectorAll('.art-in-ar-container').forEach(initContainer);
				}
			}
		}
	}).observe(document.documentElement, { childList: true, subtree: true });
})();
