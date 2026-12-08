(function () {
	'use strict';

	// Site-wide settings. Each placement may override any of these through a
	// data attribute on its own container, so several placements with different
	// wording or styling can live on one page.
	var config = window.artinar || {};

	var ICON = '<svg class="art-in-ar-button-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 2.8 3.5 7.4v9.2L12 21.2l8.5-4.6V7.4z"/><path d="M3.5 7.4 12 12l8.5-4.6"/><path d="M12 12v9.2"/></svg>';

	var STYLES = ['theme', 'filled', 'outline'];
	var WIDTHS = ['full', 'auto'];

	// One shop-facing choice maps to the three shapes qr-code-styling draws.
	var QR_STYLES = {
		rounded: { dots: 'rounded', corner: 'extra-rounded', cornerDot: 'dot' },
		square: { dots: 'square', corner: 'square', cornerDot: 'square' },
		dots: { dots: 'dots', corner: 'dot', cornerDot: 'dot' },
		classy: { dots: 'classy-rounded', corner: 'extra-rounded', cornerDot: 'dot' }
	};

	var QR_SIZE_MIN = 120;
	var QR_SIZE_MAX = 400;
	var QR_SIZE_DEFAULT = 150;

	var QR_LAYOUTS = ['auto', 'stacked', 'row'];
	var QR_ALIGNMENTS = ['auto', 'start', 'center', 'end'];
	var QR_DISPLAYS = ['popup', 'inline'];

	var CLOSE_ICON = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6 6 18"/></svg>';

	// Without a native modal dialog there is no focus trap and no Escape, so
	// such a browser gets the card on the page instead.
	var SUPPORTS_DIALOG = typeof HTMLDialogElement !== 'undefined' && typeof HTMLDialogElement.prototype.showModal === 'function';

	// Corner radius of the card, in CSS pixels. Zero is a deliberate choice
	// (a hard-edged card), so it has to stay reachable.
	var QR_RADIUS_MIN = 0;
	var QR_RADIUS_MAX = 32;
	var QR_RADIUS_DEFAULT = 12;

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

	/**
	 * Read a boolean setting. The fallback matters for settings that default to
	 * on: a config object from a cached script would otherwise silently switch
	 * them off.
	 */
	function readBool(container, attribute, siteWide, fallback) {
		var value = container.getAttribute('data-' + attribute);
		if (value !== null) return value === '1' || value === 'true' || value === 'yes';
		if (typeof siteWide === 'undefined') return !!fallback;
		return !!siteWide;
	}

	function readChoice(container, attribute, siteWide, allowed, fallback) {
		var value = container.getAttribute('data-' + attribute) || siteWide || fallback;
		return allowed.indexOf(value) === -1 ? fallback : value;
	}

	/**
	 * Read a numeric setting, clamped to a range. Anything unparseable falls
	 * back to the default rather than to zero, which would hide the QR code.
	 */
	function readNumber(container, attribute, siteWide, min, max, fallback) {
		var raw = container.getAttribute('data-' + attribute);
		var value = parseInt(raw !== null ? raw : siteWide, 10);
		if (isNaN(value)) return fallback;
		return Math.min(max, Math.max(min, value));
	}

	/**
	 * Only http(s) images may reach the canvas renderer, mirroring the
	 * server-side sanitizer.
	 */
	function readImageUrl(container, attribute, siteWide) {
		var value = readText(container, attribute, siteWide, '');
		return isSafeUrl(value) ? value : '';
	}

	function readSettings(container) {
		return {
			buttonText: readText(container, 'text', config.buttonText, 'View on your wall'),
			fallbackText: readText(container, 'fallback', config.fallbackText, 'For the best experience, view this product in 3D on your phone.'),
			enableQR: readBool(container, 'qr', config.enableQR),
			qrTitle: readText(container, 'qr-title', config.qrTitle, 'See this artwork on your own wall'),
			qrNote: readText(container, 'qr-note', config.qrNote, ''),
			qrColor: readText(container, 'qr-color', config.qrColor, ''),
			qrBackground: readText(container, 'qr-bg', config.qrBackground, ''),
			qrSize: readNumber(container, 'qr-size', config.qrSize, QR_SIZE_MIN, QR_SIZE_MAX, QR_SIZE_DEFAULT),
			qrStyle: readChoice(container, 'qr-style', config.qrStyle, Object.keys(QR_STYLES), 'rounded'),
			qrLogo: readImageUrl(container, 'qr-logo', config.qrLogo),
			qrCornerColor: readText(container, 'qr-corner-color', config.qrCornerColor, ''),
			qrGradient: readText(container, 'qr-gradient', config.qrGradient, ''),
			qrCardBackground: readText(container, 'qr-card-bg', config.qrCardBackground, ''),
			qrCardText: readText(container, 'qr-card-text', config.qrCardText, ''),
			qrCardBorder: readText(container, 'qr-card-border', config.qrCardBorder, ''),
			qrCardRadius: readNumber(container, 'qr-card-radius', config.qrCardRadius, QR_RADIUS_MIN, QR_RADIUS_MAX, QR_RADIUS_DEFAULT),
			qrCardShadow: readBool(container, 'qr-card-shadow', config.qrCardShadow, true),
			qrPulse: readBool(container, 'qr-pulse', config.qrPulse, true),
			qrLayout: readChoice(container, 'qr-layout', config.qrLayout, QR_LAYOUTS, 'auto'),
			qrAlign: readChoice(container, 'qr-align', config.qrAlign, QR_ALIGNMENTS, 'auto'),
			qrDisplay: readChoice(container, 'qr-display', config.qrDisplay, QR_DISPLAYS, 'popup'),
			// The settings screen shows the popup opened, in the flow of the page.
			qrOpen: container.getAttribute('data-qr-open') === '1',
			desktopButton: readBool(container, 'desktop-button', config.desktopButton),
			mobileQR: readBool(container, 'mobile-qr', config.mobileQR),
			directAr: readBool(container, 'direct-ar', config.directAr, true),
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

	/**
	 * Tag a preview link with where the visit came from: the button, the QR code
	 * or the 3D viewer. The platform counts visits per source.
	 */
	function withSource(url, source, extra) {
		try {
			var parsed = new URL(url, window.location.href);
			parsed.searchParams.set('src', source);
			Object.keys(extra || {}).forEach(function (key) {
				parsed.searchParams.set(key, extra[key]);
			});
			return parsed.toString();
		} catch (e) {
			return url;
		}
	}

	/**
	 * The short code at the end of a preview link, which identifies the artwork
	 * to the platform.
	 */
	function codeOf(url) {
		try {
			var segments = new URL(url, window.location.href).pathname.split('/').filter(Boolean);
			var code = segments[segments.length - 1] || '';
			return /^[A-Za-z0-9]{3,16}$/.test(code) ? code : '';
		} catch (e) {
			return '';
		}
	}

	/**
	 * Count what a visitor did with the button. A beacon, because a click often
	 * leaves the page right away; and plain text, so the browser sends it without
	 * asking the platform first. Counting never gets in the visitor's way.
	 */
	function report(url, event) {
		var code = codeOf(url);
		if (!code || !config.eventsUrl || !navigator.sendBeacon) return;
		try {
			navigator.sendBeacon(config.eventsUrl, new Blob([JSON.stringify({ c: code, e: event })], { type: 'text/plain' }));
		} catch (e) {
			/* Ignore: the button works without the count. */
		}
	}

	/**
	 * Remember in this browser when this artwork was last seen or opened, and say
	 * whether that is the first time in 30 days. That turns page views into
	 * visitors, so the dashboard can compare how often visitors buy with and
	 * without a 3D view. Stays in the visitor's own browser; only the count is sent.
	 */
	function rememberFirst(key, product) {
		try {
			var list = JSON.parse(window.localStorage.getItem(key) || '{}');
			var now = Date.now();
			Object.keys(list).forEach(function (id) {
				if (now - list[id] > 2592e6) delete list[id];
			});
			var first = !list[product];
			list[product] = now;
			window.localStorage.setItem(key, JSON.stringify(list));
			return first;
		} catch (e) {
			/* Private mode or storage switched off: count nothing extra. */
			return false;
		}
	}

	/**
	 * Remember that the artwork was opened in 3D or AR, so the order confirmation
	 * page can tell whether a sale followed a 3D view.
	 */
	function rememberViewed(container) {
		var product = container.getAttribute('data-product') || '';
		if (!config.trackSales || !/^\d+$/.test(product)) return;
		if (rememberFirst('artinar_viewed', product)) {
			report(container.getAttribute('data-preview') || '', 'viewer');
		}
	}

	/**
	 * Remember that the visitor saw the button, so a sale without a 3D view
	 * counts towards the comparison.
	 */
	function rememberSeen(container, url) {
		var product = container.getAttribute('data-product') || '';
		if (!config.trackSales || !/^\d+$/.test(product)) return;
		if (rememberFirst('artinar_seen', product)) {
			report(url, 'visitor');
		}
	}

	// Each artwork counts as seen once per page view, also when a variation
	// switch rebuilds its button.
	var seen = {};

	function reportWhenSeen(container) {
		if (typeof IntersectionObserver === 'undefined') return;
		var observer = new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				if (!entry.isIntersecting) return;
				observer.disconnect();
				var url = container.getAttribute('data-preview') || '';
				var code = codeOf(url);
				if (!code || seen[code]) return;
				seen[code] = true;
				report(url, 'impression');
				rememberSeen(container, url);
			});
		}, { threshold: 0.5 });
		observer.observe(container);
	}

	/**
	 * The GLB and USDZ files of the artwork, from "glb|usdz".
	 */
	function readModels(raw) {
		var parts = (raw || '').split('|');
		var decode = function (value) {
			try {
				return decodeURIComponent(value || '');
			} catch (e) {
				return '';
			}
		};
		var glb = decode(parts[0]);
		var usdz = decode(parts[1]);
		return {
			glb: /^https:\/\//.test(glb) ? glb : '',
			usdz: /^https:\/\//.test(usdz) ? usdz : ''
		};
	}

	/**
	 * Put the artwork on the wall with the phone's own AR viewer, without the
	 * preview page in between. On an iPhone that is Quick Look, which needs a
	 * link with an image in it; on Android it is Scene Viewer, which falls back
	 * to the preview page when it is not installed. The scale stays locked: the
	 * artwork has its real size, and pinching would only make that a lie.
	 */
	function openDirectAr(models, device, fallbackUrl, title) {
		if (device.isIOS && models.usdz) {
			var anchor = document.createElement('a');
			anchor.setAttribute('rel', 'ar');
			anchor.href = models.usdz + '#allowsContentScaling=0';
			anchor.appendChild(document.createElement('img'));
			document.body.appendChild(anchor);
			anchor.click();
			anchor.remove();
			return true;
		}
		if (device.isAndroid && models.glb) {
			var params = 'file=' + encodeURIComponent(models.glb) +
				'&mode=ar_preferred&resizable=false&enable_vertical_placement=true' +
				(title ? '&title=' + encodeURIComponent(title) : '');
			window.location.href = 'intent://arvr.google.com/scene-viewer/1.0?' + params +
				'#Intent;scheme=https;package=com.google.ar.core;action=android.intent.action.VIEW;' +
				'S.browser_fallback_url=' + encodeURIComponent(fallbackUrl) + ';end;';
			return true;
		}
		return false;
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

	/**
	 * Whether a hex colour is light enough to need dark text on top of it.
	 */
	function isLightColor(hex) {
		var match = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(hex || '');
		if (!match) return false;
		var value = match[1];
		if (value.length === 3) {
			value = value[0] + value[0] + value[1] + value[1] + value[2] + value[2];
		}
		var number = parseInt(value, 16);
		var luma = 0.299 * ((number >> 16) & 255) + 0.587 * ((number >> 8) & 255) + 0.114 * (number & 255);
		return luma > 160;
	}

	/**
	 * The colour the code is drawn in: its own setting, else the button accent,
	 * else black.
	 */
	function qrForegroundColor(settings) {
		return settings.qrColor || settings.accent || '#000000';
	}

	/**
	 * "transparent" has to reach the canvas as a colour, not as the keyword.
	 */
	function qrBackgroundColor(settings) {
		if (settings.qrBackground === 'transparent') return 'rgba(0,0,0,0)';
		return settings.qrBackground || '#ffffff';
	}

	/**
	 * Draw the code, optionally with a logo in the middle.
	 *
	 * The logo is loaded first: qr-code-styling reads it through a canvas, so an
	 * image the browser refuses to share would otherwise leave the visitor with
	 * no QR code at all. If it cannot be loaded, the plain code is drawn instead.
	 */
	/**
	 * The colour of the three corner markers: their own setting, else the same
	 * colour as the rest of the code.
	 */
	function qrCornerColor(settings) {
		return settings.qrCornerColor || qrForegroundColor(settings);
	}

	/**
	 * A second colour turns the modules into a diagonal gradient. The gradient
	 * is only applied to the modules, never to the corner markers: those are
	 * what a scanner locks onto first, so they stay a flat, full-strength colour.
	 */
	function qrDotsOptions(settings, type) {
		var color = qrForegroundColor(settings);

		if (!settings.qrGradient) {
			return { color: color, type: type };
		}

		return {
			type: type,
			gradient: {
				type: 'linear',
				rotation: Math.PI / 4,
				colorStops: [
					{ offset: 0, color: color },
					{ offset: 1, color: settings.qrGradient }
				]
			}
		};
	}

	function renderQRCode(target, url, settings) {
		var corner = qrCornerColor(settings);
		var shape = QR_STYLES[settings.qrStyle] || QR_STYLES.rounded;
		// Render at twice the displayed size so the code stays crisp on phones
		// and high-density screens.
		var resolution = settings.qrSize * 2;

		var options = {
			width: resolution,
			height: resolution,
			margin: 4,
			data: url,
			dotsOptions: qrDotsOptions(settings, shape.dots),
			cornersSquareOptions: { color: corner, type: shape.corner },
			cornersDotOptions: { color: corner, type: shape.cornerDot },
			backgroundOptions: { color: qrBackgroundColor(settings) }
		};

		function draw() {
			new QRCodeStyling(options).append(target);
		}

		if (!settings.qrLogo) {
			options.imageOptions = { crossOrigin: 'anonymous', margin: 2 };
			draw();
			return;
		}

		var probe = new Image();
		probe.crossOrigin = 'anonymous';
		probe.onload = function () {
			options.image = settings.qrLogo;
			options.imageOptions = {
				crossOrigin: 'anonymous',
				margin: 2,
				imageSize: 0.3,
				hideBackgroundDots: true
			};
			// A logo covers modules, so the code needs the highest error
			// correction to stay readable.
			options.qrOptions = { errorCorrectionLevel: 'H' };
			draw();
		};
		probe.onerror = draw;
		probe.src = settings.qrLogo;
	}

	/**
	 * Translate the card settings into the custom properties and modifier
	 * classes the stylesheet reads. Anything left empty is simply not set, so
	 * the stylesheet's own default applies.
	 */
	function applyCardStyling(wrap, settings, inDialog) {
		var classes = ['art-in-ar-qr'];

		if (settings.qrLayout && settings.qrLayout !== 'auto') {
			classes.push('art-in-ar-qr--' + settings.qrLayout);
		} else if (inDialog) {
			// A popup is a narrow column, whatever the width of the screen.
			classes.push('art-in-ar-qr--stacked');
		}
		if (inDialog) {
			classes.push('art-in-ar-qr--in-dialog');
		}
		if (settings.qrAlign && settings.qrAlign !== 'auto') {
			classes.push('art-in-ar-qr--align-' + settings.qrAlign);
		}
		if (!settings.qrPulse) {
			classes.push('art-in-ar-qr--no-pulse');
		}

		wrap.className = classes.join(' ');

		if (settings.qrCardBackground) {
			wrap.style.setProperty('--artinar-qr-card-bg', settings.qrCardBackground === 'transparent' ? 'transparent' : settings.qrCardBackground);
		}
		if (settings.qrCardText) {
			wrap.style.setProperty('--artinar-qr-card-text', settings.qrCardText);
		}
		if (settings.qrCardBorder) {
			wrap.style.setProperty('--artinar-qr-card-border', settings.qrCardBorder === 'none' ? 'transparent' : settings.qrCardBorder);
		}
		if (typeof settings.qrCardRadius === 'number') {
			wrap.style.setProperty('--artinar-qr-card-radius', settings.qrCardRadius + 'px');
		}
		if (!settings.qrCardShadow) {
			wrap.style.setProperty('--artinar-qr-card-shadow', 'none');
		}
	}

	function buildQRCard(url, settings, inDialog) {
		var wrap = document.createElement('div');
		applyCardStyling(wrap, settings, inDialog);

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

		// The displayed size is a CSS custom property so the stylesheet keeps
		// control of the responsive cap on narrow screens.
		qrContainer.style.setProperty('--artinar-qr-size', settings.qrSize + 'px');
		// The ring and the pulse around the code follow the colour of the code.
		qrContainer.style.setProperty('--artinar-qr-ink', qrForegroundColor(settings));
		if (settings.qrBackground) {
			qrContainer.style.setProperty('--artinar-qr-bg', qrBackgroundColor(settings));
		}

		if (typeof QRCodeStyling !== 'undefined') {
			renderQRCode(qrContainer, url, settings);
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

	/**
	 * The popup that holds the QR card. The dialog is the surface, so it takes
	 * over the card's background, text colour and corners; the card inside is
	 * drawn without its own frame. The code itself is only drawn on first open.
	 */
	function buildQRDialog(url, settings, withQR) {
		var dialog = document.createElement('dialog');
		dialog.className = 'art-in-ar-dialog art-in-ar-dialog--viewer' + (withQR === false ? ' art-in-ar-dialog--viewer-only' : '');
		dialog.setAttribute('aria-label', settings.qrTitle || settings.buttonText || '');

		if (settings.qrCardBackground && settings.qrCardBackground !== 'transparent') {
			dialog.style.setProperty('--artinar-dialog-bg', settings.qrCardBackground);
		}
		if (settings.qrCardText) {
			dialog.style.setProperty('--artinar-dialog-text', settings.qrCardText);
		}
		if (typeof settings.qrCardRadius === 'number') {
			dialog.style.setProperty('--artinar-dialog-radius', settings.qrCardRadius + 'px');
		}

		var close = document.createElement('button');
		close.type = 'button';
		close.className = 'art-in-ar-dialog-close';
		close.setAttribute('aria-label', config.closeLabel || 'Close');
		close.innerHTML = CLOSE_ICON;
		close.addEventListener('click', function () {
			dialog.close();
		});
		dialog.appendChild(close);

		var content = document.createElement('div');
		content.className = 'art-in-ar-dialog-content';
		dialog.appendChild(content);

		var filled = false;
		dialog.__artinarFill = function () {
			if (filled) return;
			filled = true;
			// The artwork in 3D on this screen, so nobody has to reach for a
			// phone just to see it; the code next to it is for their own wall.
			var viewer = document.createElement('iframe');
			viewer.className = 'art-in-ar-viewer';
			viewer.src = withSource(url, 'viewer', { embed: '1' });
			viewer.title = config.viewerLabel || 'The artwork in 3D';
			viewer.setAttribute('allow', 'xr-spatial-tracking; fullscreen');
			viewer.setAttribute('loading', 'lazy');
			content.appendChild(viewer);
			if (withQR !== false) {
				content.appendChild(buildQRCard(withSource(url, 'qr'), settings, true));
			}
		};

		// A click on the backdrop lands on the dialog element itself.
		dialog.addEventListener('click', function (event) {
			if (event.target === dialog) dialog.close();
		});

		return dialog;
	}

	/**
	 * The desktop button in popup mode. It stays a real link to the preview
	 * page, so opening it in a new tab still leads somewhere useful.
	 */
	function createDialogButton(url, settings, dialog, container) {
		var button = createButton(url, settings);
		button.setAttribute('aria-haspopup', 'dialog');

		button.addEventListener('click', function (event) {
			if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
			event.preventDefault();
			dialog.__artinarFill();
			if (!dialog.open) {
				dialog.showModal();
				report(url, 'open_3d');
				rememberViewed(container);
			}
		});

		return button;
	}

	function detectDevice() {
		var ua = navigator.userAgent || '';
		return {
			isIOS: /iPad|iPhone|iPod/.test(ua) && !window.MSStream,
			isAndroid: /android/i.test(ua),
			// The browsers inside Instagram, Facebook and the like cannot open AR;
			// the preview page knows how to lead the visitor out of them.
			isInApp: /FBAN|FBAV|Instagram|Line\/|LinkedInApp|Pinterest|Snapchat|TikTok|Twitter/i.test(ua)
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
			// White text is unreadable on a light brand colour such as yellow.
			if (isLightColor(settings.accent)) {
				container.style.setProperty('--artinar-on-accent', '#111111');
			}
		}

		// Clean up previous elements in case of re-initialization.
		var oldBtn = container.querySelector('a[data-artinar="1"]');
		if (oldBtn) oldBtn.remove();
		var oldQR = container.querySelector('.art-in-ar-qr');
		if (oldQR) oldQR.remove();
		var oldDialog = container.querySelector('.art-in-ar-dialog');
		if (oldDialog) oldDialog.remove();

		if (!isSafeUrl(previewUrl)) {
			message.textContent = '';
			return;
		}

		var device = detectDevice();
		var isPhone = device.isIOS || device.isAndroid;

		// A phone gets the button, because it can open AR itself. A desktop gets
		// the QR code, because it cannot. Each side can additionally show the
		// other: a desktop button opens the 3D preview on the big screen, and a
		// QR on a phone lets the visitor hand the artwork to someone else.
		var showButton = isPhone || settings.desktopButton;
		var showQR = isPhone ? settings.mobileQR : settings.enableQR;

		if (showButton || showQR) {
			reportWhenSeen(container);
		}

		// On a computer the code can wait behind the button, so the product
		// page stays calm until a visitor asks for it.
		if (!isPhone && showQR && settings.qrDisplay === 'popup' && SUPPORTS_DIALOG) {
			var dialog = buildQRDialog(previewUrl, settings, true);
			container.insertBefore(createDialogButton(previewUrl, settings, dialog, container), container.firstChild);
			container.appendChild(dialog);

			if (settings.qrOpen) {
				dialog.classList.add('art-in-ar-dialog--static');
				dialog.__artinarFill();
				// Not show(): that would pull the focus out of the field being edited.
				dialog.setAttribute('open', '');
			}

			message.textContent = '';
			return;
		}

		if (showButton && !isPhone && SUPPORTS_DIALOG) {
			// The code is already on the page; the button opens the artwork in 3D.
			var viewerDialog = buildQRDialog(previewUrl, settings, false);
			container.insertBefore(createDialogButton(previewUrl, settings, viewerDialog, container), container.firstChild);
			container.appendChild(viewerDialog);
		} else if (showButton) {
			var button = createButton(withSource(previewUrl, 'button'), settings);
			var models = readModels(container.getAttribute('data-models'));
			button.addEventListener('click', function (event) {
				if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
				// Direct AR or the preview page: either way the visitor sees the artwork.
				rememberViewed(container);
				if (!isPhone || !settings.directAr || device.isInApp) return;
				var title = document.title || '';
				if (openDirectAr(models, device, button.href, title)) {
					event.preventDefault();
					report(previewUrl, 'open_ar');
				}
			});
			container.insertBefore(button, container.firstChild);
		}

		if (showQR) {
			container.appendChild(buildQRCard(withSource(previewUrl, 'qr'), settings));
		}

		message.textContent = showButton || showQR ? '' : settings.fallbackText;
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
			var originalModels = container.getAttribute('data-models') || '';
			var variationModels = {};
			(container.getAttribute('data-variation-models') || '').split(',').forEach(function (pair) {
				var separator = pair.indexOf(':');
				if (separator === -1) return;
				try {
					variationModels[pair.slice(0, separator)] = decodeURIComponent(pair.slice(separator + 1));
				} catch (e) {
					/* Skip a malformed pair: that size falls back to the preview page. */
				}
			});

			$form.on('found_variation', function (event, variation) {
				container.setAttribute('data-preview', variations[variation.variation_id] || originalPreview);
				container.setAttribute('data-models', variationModels[variation.variation_id] || '');
				reinitContainer(container);
			});

			$form.on('reset_data', function () {
				container.setAttribute('data-preview', originalPreview);
				container.setAttribute('data-models', originalModels);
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
