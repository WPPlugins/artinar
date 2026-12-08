/**
 * ArtInAR living product image.
 *
 * Brings the main product photo to life on a computer: the artwork tilts
 * gently towards the mouse and catches the light, and settles back when the
 * mouse leaves. Two displays:
 *
 * - "tilt": the photo itself, turned in CSS 3D with an edge, a shadow and a
 *   moving sheen. Needs no model, so it works for every product.
 * - "model": the artwork's own GLB model in <model-viewer>, framed to the size
 *   of the photo. The tilt runs on the photo while the model loads; the model
 *   only takes over once it has loaded, with a short crossfade, so there is
 *   never an empty frame. Without a model, or when it fails to load, the tilt
 *   simply stays.
 *
 * Nothing starts before the page has finished loading (load + idle), so the
 * photo stays what the browser paints first. Phones, tablets and visitors who
 * ask for less motion keep the plain photo.
 */
(function () {
	'use strict';

	var config = window.artinarLiving || {};

	if (!window.matchMedia || !window.requestAnimationFrame || !document.querySelectorAll) return;
	if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;
	if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

	var STRENGTH_MIN = 2;
	var STRENGTH_MAX = 15;
	var STRENGTH_DEFAULT = 8;

	// Share of the remaining distance covered per frame at 60 fps. Low enough
	// to feel weighty, high enough to keep up with the mouse.
	var EASE = 0.1;
	var SETTLED = 0.02;

	// How long the 3D viewer and the model together may take before the tilt
	// is kept for good.
	var MODEL_TIMEOUT = 20000;

	var modelViewerPromise = null;
	var stylePromise = null;

	function clamp(value, min, max) {
		return Math.min(max, Math.max(min, value));
	}

	function isHttps(url) {
		if (!url || typeof url !== 'string') return false;
		try {
			return new URL(url, window.location.href).protocol === 'https:';
		} catch (e) {
			return false;
		}
	}

	function afterLoad(callback) {
		var idle = function () {
			if (typeof window.requestIdleCallback === 'function') {
				window.requestIdleCallback(callback, { timeout: 2000 });
			} else {
				window.setTimeout(callback, 300);
			}
		};

		if (document.readyState === 'complete') {
			idle();
		} else {
			window.addEventListener('load', idle, { once: true });
		}
	}

	/**
	 * The stylesheet is loaded from here rather than printed in the head, so it
	 * never holds up the first paint of the product page.
	 */
	function loadStyles() {
		if (stylePromise) return stylePromise;

		stylePromise = new Promise(function (resolve) {
			if (!config.styleUrl) {
				resolve();
				return;
			}
			var link = document.createElement('link');
			link.rel = 'stylesheet';
			link.href = config.styleUrl;
			link.onload = resolve;
			// Without the stylesheet the classes simply do nothing.
			link.onerror = resolve;
			document.head.appendChild(link);
		});

		return stylePromise;
	}

	/**
	 * Load <model-viewer> once, from the copy bundled with the plugin. A theme
	 * or plugin that already defines it is used as is.
	 */
	function loadModelViewer() {
		if (modelViewerPromise) return modelViewerPromise;

		modelViewerPromise = new Promise(function (resolve, reject) {
			if (!window.customElements) {
				reject(new Error('No custom elements'));
				return;
			}

			var existing = window.customElements.get('model-viewer');
			if (existing) {
				resolve(existing);
				return;
			}

			if (!config.modelViewerUrl) {
				reject(new Error('No viewer'));
				return;
			}

			// ArtInAR models use KTX2 textures. Point the transcoder at the bundled
			// copy, or model-viewer fetches it from a Google CDN. Every new
			// <model-viewer> reads this global config in its constructor.
			if (config.transcoderUrl) {
				var global = window.ModelViewerElement = window.ModelViewerElement || {};
				if (!global.ktx2TranscoderLocation) global.ktx2TranscoderLocation = config.transcoderUrl;
			}

			var script = document.createElement('script');
			script.type = 'module';
			script.src = config.modelViewerUrl;
			script.onerror = reject;
			document.head.appendChild(script);

			window.customElements.whenDefined('model-viewer').then(function () {
				resolve(window.customElements.get('model-viewer'));
			});
		});

		return modelViewerPromise;
	}

	/**
	 * Offset of an element inside one of its positioned ancestors, ignoring
	 * transforms, so it can be measured while the artwork is tilted.
	 */
	function offsetWithin(node, ancestor) {
		var x = 0;
		var y = 0;

		while (node && node !== ancestor) {
			x += node.offsetLeft;
			y += node.offsetTop;
			node = node.offsetParent;
		}

		return node === ancestor ? { x: x, y: y } : null;
	}

	function readStrength(element) {
		var value = parseFloat(element.getAttribute('data-artinar-strength'));
		if (isNaN(value)) value = parseFloat(config.strength);
		if (isNaN(value)) value = STRENGTH_DEFAULT;
		return clamp(value, STRENGTH_MIN, STRENGTH_MAX);
	}

	function readMode(element) {
		var mode = element.getAttribute('data-artinar-mode') || config.mode;
		return mode === 'model' ? 'model' : 'tilt';
	}

	function readModel(element) {
		var own = element.getAttribute('data-artinar-glb');
		if (isHttps(own)) return own;
		return isHttps(config.glb) ? config.glb : '';
	}

	/**
	 * Bring one element to life.
	 */
	function bringToLife(element) {
		var photo = element.querySelector('img');
		if (!photo) return;

		element.__artinarLiving = true;

		var max = readStrength(element);
		var current = { rx: 0, ry: 0, lift: 0, gx: 50, gy: 50 };
		var goal = { rx: 0, ry: 0, lift: 0, gx: 50, gy: 50 };
		var keys = Object.keys(current);
		var hovering = false;
		var frame = 0;
		var lastTime = 0;

		var viewer = null;
		var radius = 0;
		var modelReady = false;
		var modelShown = false;
		var originalSource = photo.getAttribute('src');

		if (window.getComputedStyle(element).position === 'static') {
			element.style.position = 'relative';
		}

		element.classList.add('artinar-living');
		photo.classList.add('artinar-living__photo');

		var glare = document.createElement('span');
		glare.className = 'artinar-living__glare';
		glare.setAttribute('aria-hidden', 'true');
		element.appendChild(glare);

		/**
		 * Lay the sheen and the 3D viewer exactly over the photo, which may be
		 * smaller than the element that turns.
		 */
		function placeLayers() {
			var offset = offsetWithin(photo, element);
			var layers = viewer ? [glare, viewer] : [glare];

			layers.forEach(function (layer) {
				if (offset) {
					layer.style.left = offset.x + 'px';
					layer.style.top = offset.y + 'px';
					layer.style.width = photo.offsetWidth + 'px';
					layer.style.height = photo.offsetHeight + 'px';
				} else {
					layer.style.left = layer.style.top = '0';
					layer.style.width = layer.style.height = '100%';
				}
			});
		}

		function orbit() {
			// Turning the camera the other way round turns the artwork the
			// same way as the photo does in CSS.
			return (-current.ry).toFixed(3) + 'deg ' + (90 + current.rx).toFixed(3) + 'deg ' + radius + 'm';
		}

		function render() {
			if (modelShown && viewer) {
				viewer.cameraOrbit = orbit();
				return;
			}

			element.style.setProperty('--artinar-rx', current.rx.toFixed(3));
			element.style.setProperty('--artinar-ry', current.ry.toFixed(3));
			element.style.setProperty('--artinar-lift', current.lift.toFixed(3));
			element.style.setProperty('--artinar-gx', current.gx.toFixed(2) + '%');
			element.style.setProperty('--artinar-gy', current.gy.toFixed(2) + '%');
		}

		function tick(now) {
			var elapsed = lastTime ? Math.min(64, now - lastTime) : 16.7;
			var share = 1 - Math.pow(1 - EASE, elapsed / 16.7);
			var settled = true;

			lastTime = now;

			keys.forEach(function (key) {
				var distance = goal[key] - current[key];
				if (Math.abs(distance) > SETTLED) settled = false;
				current[key] += distance * share;
			});

			if (settled && !hovering) {
				keys.forEach(function (key) {
					current[key] = goal[key];
				});
				render();
				frame = 0;
				lastTime = 0;
				// will-change only while it moves: a promoted layer costs memory.
				element.classList.remove('is-artinar-moving');
				showModelWhenCalm();
				return;
			}

			render();
			frame = window.requestAnimationFrame(tick);
		}

		function start() {
			element.classList.add('is-artinar-moving');
			if (!frame) frame = window.requestAnimationFrame(tick);
		}

		element.addEventListener('pointerenter', function (event) {
			if (event.pointerType === 'touch') return;
			hovering = true;
			goal.lift = 1;
			start();
		});

		element.addEventListener('pointermove', function (event) {
			if (event.pointerType === 'touch') return;

			// The centre of a turned box stays put; its size is read without
			// the transform, so the tilt never feeds back into itself.
			var rect = element.getBoundingClientRect();
			var halfWidth = (element.offsetWidth || rect.width) / 2;
			var halfHeight = (element.offsetHeight || rect.height) / 2;
			if (!halfWidth || !halfHeight) return;

			var x = clamp((event.clientX - (rect.left + rect.width / 2)) / halfWidth, -1, 1);
			var y = clamp((event.clientY - (rect.top + rect.height / 2)) / halfHeight, -1, 1);

			hovering = true;
			goal.lift = 1;
			goal.ry = x * max;
			goal.rx = -y * max;
			goal.gx = 50 + x * 50;
			goal.gy = 50 + y * 50;
			start();
		});

		element.addEventListener('pointerleave', function () {
			hovering = false;
			goal.rx = 0;
			goal.ry = 0;
			goal.lift = 0;
			goal.gx = 50;
			goal.gy = 50;
			start();
		});

		/**
		 * Hand over to the model only while the artwork is at rest, so the
		 * switch from photo to model is a crossfade between two identical,
		 * straight images instead of a jump.
		 */
		function showModelWhenCalm() {
			if (!modelReady || modelShown || hovering || frame) return;
			if (photo.getAttribute('src') !== originalSource) return;

			modelShown = true;
			if (viewer) viewer.cameraOrbit = orbit();
			element.classList.add('artinar-living--model');
		}

		function hideModel() {
			if (!modelShown) return;
			modelShown = false;
			element.classList.remove('artinar-living--model');
			render();
		}

		function dropModel() {
			hideModel();
			modelReady = false;
			if (viewer && viewer.parentNode) viewer.parentNode.removeChild(viewer);
			viewer = null;
		}

		/**
		 * Put the camera straight in front of the artwork, at the distance where
		 * it fills the photo's box the way the photo does.
		 */
		function frameModel() {
			if (!viewer || typeof viewer.getDimensions !== 'function') return false;

			var size = viewer.getDimensions();
			var width = viewer.clientWidth;
			var height = viewer.clientHeight;
			var fov = typeof viewer.getFieldOfView === 'function' ? viewer.getFieldOfView() : 0;

			if (!size || !size.x || !size.y || !width || !height || !fov) return false;

			var visibleHeight = Math.max(size.y, size.x / (width / height));
			radius = +((visibleHeight / 2) / Math.tan((fov * Math.PI) / 360) + (size.z || 0) / 2).toFixed(4);

			viewer.cameraOrbit = orbit();
			if (typeof viewer.jumpCameraToGoal === 'function') viewer.jumpCameraToGoal();
			return true;
		}

		function loadModel(url) {
			var timer = window.setTimeout(dropModel, MODEL_TIMEOUT);

			loadModelViewer().then(function () {
				viewer = document.createElement('model-viewer');
				viewer.className = 'artinar-living__model';
				viewer.setAttribute('aria-hidden', 'true');
				viewer.setAttribute('tabindex', '-1');
				viewer.setAttribute('loading', 'eager');
				viewer.setAttribute('reveal', 'auto');
				viewer.setAttribute('interaction-prompt', 'none');
				viewer.setAttribute('disable-zoom', '');
				viewer.setAttribute('disable-pan', '');
				viewer.setAttribute('disable-tap', '');
				viewer.setAttribute('environment-image', 'neutral');
				viewer.setAttribute('shadow-intensity', '0');
				viewer.setAttribute('field-of-view', '25deg');
				viewer.setAttribute('min-field-of-view', '25deg');
				viewer.setAttribute('max-field-of-view', '25deg');
				viewer.setAttribute('min-camera-orbit', 'auto auto 0m');
				viewer.setAttribute('camera-orbit', '0deg 90deg auto');
				viewer.setAttribute('interpolation-decay', '30');

				viewer.addEventListener('error', function () {
					window.clearTimeout(timer);
					dropModel();
				}, { once: true });

				viewer.addEventListener('load', function () {
					// Measure on the next frames: the viewer settles its own
					// field of view to the box first.
					window.requestAnimationFrame(function () {
						if (!frameModel()) {
							window.clearTimeout(timer);
							dropModel();
							return;
						}
						window.requestAnimationFrame(function () {
							window.requestAnimationFrame(function () {
								window.clearTimeout(timer);
								if (!viewer) return;
								modelReady = true;
								showModelWhenCalm();
							});
						});
					});
				}, { once: true });

				viewer.setAttribute('src', url);
				element.appendChild(viewer);
				placeLayers();
			}).catch(function () {
				window.clearTimeout(timer);
				dropModel();
			});
		}

		placeLayers();

		if (typeof window.ResizeObserver === 'function') {
			new window.ResizeObserver(function () {
				placeLayers();
				if (modelReady) frameModel();
			}).observe(photo);
		}

		// WooCommerce swaps the main photo for the photo of a chosen variation.
		// The model shows the product's own artwork, so give way to the new
		// photo, and come back when the original returns.
		if (typeof window.MutationObserver === 'function') {
			new window.MutationObserver(function () {
				if (photo.getAttribute('src') !== originalSource) {
					hideModel();
				} else {
					showModelWhenCalm();
				}
			}).observe(photo, { attributes: true, attributeFilter: ['src', 'srcset'] });
		}

		var model = readMode(element) === 'model' ? readModel(element) : '';
		if (model) loadModel(model);
	}

	function findElements() {
		var found = [];

		function add(element) {
			if (!element || element.__artinarLiving) return;
			// A selector pointing at the image itself turns the element around it.
			if (element.tagName === 'IMG') element = element.parentElement;
			if (!element) return;

			for (var i = 0; i < found.length; i++) {
				if (found[i] === element || found[i].contains(element) || element.contains(found[i])) return;
			}
			found.push(element);
		}

		document.querySelectorAll('[data-artinar-living="1"]').forEach(add);

		if (config.selector) {
			try {
				add(document.querySelector(config.selector));
			} catch (e) {
				/* An invalid selector in the settings: only the data attribute applies. */
			}
		}

		return found;
	}

	afterLoad(function () {
		var elements = findElements();
		if (!elements.length) return;

		loadStyles().then(function () {
			elements.forEach(bringToLife);
		});
	});
})();
