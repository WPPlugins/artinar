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

	function createButton(url, text, rel, isAlt) {
		var a = document.createElement('a');
		a.href = isSafeUrl(url) ? url : '#';
		a.textContent = text || 'View on your wall';
		a.className = 'button' + (isAlt ? ' alt' : '');
		a.style.width = '100%';
		if (rel) a.setAttribute('rel', rel);
		a.setAttribute('data-artinar', '1');
		return a;
	}

	function buildQRCard(url, title, note) {
		var wrap = document.createElement('div');
		wrap.className = 'art-in-ar-qr';

		var h = document.createElement('div');
		h.className = 'art-in-ar-qr-title';
		h.textContent = title || 'Scan with your phone';
		wrap.appendChild(h);

		var qrContainer = document.createElement('div');
		qrContainer.className = 'art-in-ar-qr-image';
		wrap.appendChild(qrContainer);

		if (typeof QRCodeStyling !== 'undefined') {
			var qrCode = new QRCodeStyling({
				width: 200,
				height: 200,
				margin: 0,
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
			wrap.appendChild(p);
		}
		return wrap;
	}

	function openARIfPossible(glbUrl, usdzUrl, isIOS, isAndroid) {
		if (isIOS && isSafeUrl(usdzUrl)) {
			window.location.href = usdzUrl;
			return true;
		}
		if (isAndroid && isSafeUrl(glbUrl)) {
			var sceneUrl = 'https://arvr.google.com/scene-viewer/1.0?file=' + encodeURIComponent(glbUrl) + '&mode=ar_preferred';
			var a = document.createElement('a');
			a.href = sceneUrl;
			a.rel = 'ar noopener';
			a.target = '_self';
			document.body.appendChild(a);
			a.click();
			a.remove();
			return true;
		}
		return false;
	}

	function detectDevice() {
		var ua = navigator.userAgent || '';
		return {
			isIOS: /iPad|iPhone|iPod/.test(ua) && !window.MSStream,
			isAndroid: /android/i.test(ua)
		};
	}

	function buildSceneViewerUrl(glbUrl) {
		return 'https://arvr.google.com/scene-viewer/1.0?file=' + encodeURIComponent(glbUrl) + '&mode=ar_preferred';
	}

	function initContainer(container) {
		if (!container || container.__artinarInit) return;
		container.__artinarInit = true;

		var glbUrl = container.getAttribute('data-glb') || '';
		var usdzUrl = container.getAttribute('data-usdz') || '';
		var productUrl = container.getAttribute('data-link') || window.location.href;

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
		var qrTitle = config.qrTitle || 'Scan with your phone';
		var qrNote = config.qrNote || '';

		// Clean up previous elements in case of re-initialization.
		var oldBtn = container.querySelector('a[data-artinar="1"]');
		if (oldBtn) oldBtn.remove();
		var oldQR = container.querySelector('.art-in-ar-qr');
		if (oldQR) oldQR.remove();

		// Auto-open AR when user arrived via QR scan.
		if (location.hash === '#artinar-ar') {
			var attempted = openARIfPossible(glbUrl, usdzUrl, device.isIOS, device.isAndroid);
			try {
				history.replaceState('', document.title, window.location.pathname + window.location.search);
			} catch (ignore) { /* replaceState may throw in sandboxed iframes */ }
			if (attempted) {
				message.textContent = '';
				return;
			}
		}

		if (device.isIOS && isSafeUrl(usdzUrl)) {
			container.insertBefore(createButton(usdzUrl, buttonText, 'ar', false), container.firstChild);
			message.textContent = '';
		} else if (device.isAndroid && isSafeUrl(glbUrl)) {
			var androidBtn = createButton(buildSceneViewerUrl(glbUrl), buttonText, 'ar noopener', true);
			androidBtn.setAttribute('target', '_blank');
			container.insertBefore(androidBtn, container.firstChild);
			message.textContent = '';
		} else if ((glbUrl || usdzUrl) || (enableQR && config.variations && Object.keys(config.variations).length)) {
			if (enableQR) {
				var baseLink = productUrl.split('#')[0];
				var deepLink = (glbUrl || usdzUrl) ? baseLink + '#artinar-ar' : baseLink;
				container.appendChild(buildQRCard(deepLink, qrTitle, qrNote || fallbackText));
				message.textContent = '';
			} else {
				message.textContent = fallbackText;
			}
		} else {
			message.textContent = '';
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

		var originalData = {
			glb: container.getAttribute('data-glb') || '',
			usdz: container.getAttribute('data-usdz') || '',
			link: container.getAttribute('data-link') || ''
		};
		var variations = config.variations || {};

		$form.on('found_variation', function (event, variation) {
			var vData = variations[variation.variation_id];
			if (vData) {
				container.setAttribute('data-glb', vData.glb || '');
				container.setAttribute('data-usdz', vData.usdz || '');
				var link = originalData.link.split('?')[0].split('#')[0];
				var params = [];
				if (variation.attributes) {
					for (var key in variation.attributes) {
						if (variation.attributes[key]) {
							params.push(encodeURIComponent(key) + '=' + encodeURIComponent(variation.attributes[key]));
						}
					}
				}
				if (params.length) {
					link += '?' + params.join('&');
				}
				container.setAttribute('data-link', link);
			} else {
				container.setAttribute('data-glb', originalData.glb);
				container.setAttribute('data-usdz', originalData.usdz);
				container.setAttribute('data-link', originalData.link);
			}
			reinitContainer(container);
		});

		$form.on('reset_data', function () {
			container.setAttribute('data-glb', originalData.glb);
			container.setAttribute('data-usdz', originalData.usdz);
			container.setAttribute('data-link', originalData.link);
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
