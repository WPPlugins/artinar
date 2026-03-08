(function () {
	'use strict';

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
		const a = document.createElement('a');
		a.href = isSafeUrl(url) ? url : '#';
		a.textContent = text || 'View on your wall';
		a.className = 'button' + (isAlt ? ' alt' : '');
		a.style.width = '100%';
		if (rel) a.setAttribute('rel', rel);
		a.setAttribute('data-artinar', '1');
		return a;
	}

	function buildQRCard(url, title, note) {
		const wrap = document.createElement('div');
		wrap.className = 'art-in-ar-qr';

		const h = document.createElement('div');
		h.className = 'art-in-ar-qr-title';
		h.textContent = title || 'Scan with your phone';
		wrap.appendChild(h);

		const qrContainer = document.createElement('div');
		qrContainer.className = 'art-in-ar-qr-image';
		wrap.appendChild(qrContainer);

		if (typeof QRCodeStyling !== 'undefined') {
			const qrCode = new QRCodeStyling({
				width: 200,
				height: 200,
				margin: 0,
				data: url,
				// image: 'https://artinar.app/logo.png',
				dotsOptions: {
					color: '#000000',
					type: 'rounded'
				},
				cornersSquareOptions: {
					color: '#000000',
					type: 'extra-rounded'
				},
				cornersDotOptions: {
					color: '#000000',
					type: 'dot'
				},
				backgroundOptions: {
					color: '#ffffff'
				},
				imageOptions: {
					crossOrigin: 'anonymous',
					margin: 2
				}
			});
			qrCode.append(qrContainer);
		}

		if (note) {
			const p = document.createElement('div');
			p.className = 'art-in-ar-qr-note';
			p.textContent = note;
			wrap.appendChild(p);
		}
		return wrap;
	}

	function openARIfPossible(glbUrl, usdzUrl, isIOS, isAndroid) {
		// Returns true if attempted to open.
		if (isIOS && isSafeUrl(usdzUrl)) {
			window.location.href = usdzUrl;
			return true;
		}
		if (isAndroid && isSafeUrl(glbUrl)) {
			const sceneUrl = 'https://arvr.google.com/scene-viewer/1.0?file=' + encodeURIComponent(glbUrl) + '&mode=ar_preferred';
			const a = document.createElement('a');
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

	function initContainer(container) {
		if (!container || container.__artinarInit) return;
		container.__artinarInit = true;

		const glbUrl = container.getAttribute('data-glb') || '';
		const usdzUrl = container.getAttribute('data-usdz') || '';
		const productUrl = container.getAttribute('data-link') || window.location.href;

		let message = container.querySelector('.art-in-ar-message');
		if (!message) {
			message = document.createElement('p');
			message.className = 'art-in-ar-message';
			container.appendChild(message);
		}

		const ua = navigator.userAgent || navigator.vendor || window.opera;
		const isIOS = /iPad|iPhone|iPod/.test(ua) && !window.MSStream;
		const isAndroid = /android/i.test(ua);

		const buttonText = (window.artinar && artinar.buttonText) || 'View on your wall';
		const fallbackText = (window.artinar && artinar.fallbackText) || 'For the best experience, view this product in 3D on your phone.';
		const enableQR = !!(window.artinar && artinar.enableQR);
		const qrTitle = (window.artinar && artinar.qrTitle) || 'Scan with your phone';
		const qrNote = (window.artinar && artinar.qrNote) || '';

		// Clean up previous elements in case of re-initialization.
		const oldBtn = container.querySelector('a[data-artinar="1"]');
		if (oldBtn) oldBtn.remove();
		const oldQR = container.querySelector('.art-in-ar-qr');
		if (oldQR) oldQR.remove();

		// Auto-open AR when user arrived via QR scan.
		if (location.hash === '#artinar-ar') {
			const attempted = openARIfPossible(glbUrl, usdzUrl, isIOS, isAndroid);
			// Avoid re-trigger on refresh.
			try {
				history.replaceState('', document.title, window.location.pathname + window.location.search);
			} catch (ignore) { /* replaceState may throw in sandboxed iframes */ }
			if (attempted) {
				message.textContent = '';
				return; // we redirected/attempted
			}
		}

		if (isIOS && isSafeUrl(usdzUrl)) {
			const iosBtn = createButton(usdzUrl, buttonText, 'ar', false);
			container.insertBefore(iosBtn, container.firstChild);
			message.textContent = '';
		} else if (isAndroid && isSafeUrl(glbUrl)) {
			const sceneUrl = 'https://arvr.google.com/scene-viewer/1.0?file=' + encodeURIComponent(glbUrl) + '&mode=ar_preferred';
			const androidBtn = createButton(sceneUrl, buttonText, 'ar', true);
			androidBtn.setAttribute('target', '_blank');
			androidBtn.setAttribute('rel', 'noopener');
			container.insertBefore(androidBtn, container.firstChild);
			message.textContent = '';
		} else if ((glbUrl || usdzUrl)) {
			// Desktop or unsupported platform: show QR or fallback message.
			if (enableQR) {
				const deepLink = productUrl.split('#')[0] + '#artinar-ar';
				const qr = buildQRCard(deepLink, qrTitle, qrNote || fallbackText);
				container.appendChild(qr);
				message.textContent = '';
			} else {
				message.textContent = fallbackText;
			}
		} else {
			// No model data available.
			message.textContent = '';
		}
	}

	function reinitContainer(container) {
		container.__artinarInit = false;
		initContainer(container);
	}

	function initAll() {
		const containers = document.querySelectorAll('.art-in-ar-container');
		if (!containers.length) return;
		containers.forEach(initContainer);
	}

	function bindVariationEvents() {
		if (typeof jQuery === 'undefined') return;

		var $form = jQuery('form.variations_form');
		if (!$form.length) return;

		var container = document.querySelector('.art-in-ar-container');
		if (!container) return;

		// Store original parent-level data for reset.
		var originalData = {
			glb: container.getAttribute('data-glb') || '',
			usdz: container.getAttribute('data-usdz') || '',
			link: container.getAttribute('data-link') || ''
		};
		var variations = (window.artinar && artinar.variations) || {};

		$form.on('found_variation', function (event, variation) {
			var vData = variations[variation.variation_id];
			if (vData) {
				container.setAttribute('data-glb', vData.glb || '');
				container.setAttribute('data-usdz', vData.usdz || '');
				// Build a variation-specific link for the QR code.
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
})();
