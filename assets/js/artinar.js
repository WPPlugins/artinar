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

	/**
	 * Small inline AR/cube icon for the teaser badge (crisp, theme-neutral).
	 */
	function arIcon() {
		var ns = 'http://www.w3.org/2000/svg';
		var svg = document.createElementNS(ns, 'svg');
		svg.setAttribute('viewBox', '0 0 24 24');
		svg.setAttribute('width', '13');
		svg.setAttribute('height', '13');
		svg.setAttribute('aria-hidden', 'true');
		var path = document.createElementNS(ns, 'path');
		path.setAttribute('fill', 'currentColor');
		path.setAttribute('d', 'M21 16.5c0 .38-.21.71-.53.88l-7.9 4.44c-.16.12-.36.18-.57.18s-.41-.06-.57-.18l-7.9-4.44A.991.991 0 0 1 3 16.5v-9c0-.38.21-.71.53-.88l7.9-4.44c.16-.12.36-.18.57-.18s.41.06.57.18l7.9 4.44c.32.17.53.5.53.88v9M12 4.15L6.04 7.5 12 10.85 17.96 7.5 12 4.15M5 15.91l6 3.38v-6.71L5 9.21v6.7m14 0v-6.7l-6 3.37v6.71l6-3.38Z');
		svg.appendChild(path);
		return svg;
	}

	function buildQRCard(url, title, note, poster) {
		var wrap = document.createElement('div');
		wrap.className = 'art-in-ar-qr';

		// Teaser: the product image with an AR badge, so desktop visitors see
		// what the scan unlocks (the artwork previewed in their own space).
		if (poster && isSafeUrl(poster)) {
			var teaser = document.createElement('div');
			teaser.className = 'art-in-ar-qr-teaser';

			var img = document.createElement('img');
			img.src = poster;
			img.alt = '';
			img.loading = 'lazy';
			teaser.appendChild(img);

			var badge = document.createElement('span');
			badge.className = 'art-in-ar-qr-badge';
			badge.appendChild(arIcon());
			var badgeLabel = document.createElement('span');
			badgeLabel.textContent = 'AR';
			badge.appendChild(badgeLabel);
			teaser.appendChild(badge);

			wrap.appendChild(teaser);
		}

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
		var posterUrl = container.getAttribute('data-poster') || '';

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
				container.appendChild(buildQRCard(deepLink, qrTitle, qrNote || fallbackText, posterUrl));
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
