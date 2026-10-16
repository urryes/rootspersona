/**
 * Map of a life on the persona page. Leaflet (bundled with the plugin) is loaded
 * only when a map comes near the screen, so pages stay light.
 */
(function () {
	'use strict';

	var cfg = window.rootspersonaMap;
	if (!cfg) {
		return;
	}
	var maps = document.querySelectorAll('.rp-map[data-rp-map]');
	if (!maps.length) {
		return;
	}
	var loading = null;

	function loadLeaflet() {
		if (window.L) {
			return Promise.resolve(window.L);
		}
		if (!loading) {
			loading = new Promise(function (resolve, reject) {
				var css = document.createElement('link');
				css.rel = 'stylesheet';
				css.href = cfg.leafletCss;
				document.head.appendChild(css);
				var js = document.createElement('script');
				js.src = cfg.leafletJs;
				js.onload = function () {
					resolve(window.L);
				};
				js.onerror = reject;
				document.head.appendChild(js);
			});
		}
		return loading;
	}

	function esc(s) {
		var d = document.createElement('div');
		d.textContent = String(s == null ? '' : s);
		return d.innerHTML;
	}

	function draw(el) {
		var points;
		try {
			points = JSON.parse(el.getAttribute('data-rp-map'));
		} catch (e) {
			return;
		}
		if (!points || !points.length) {
			return;
		}
		loadLeaflet().then(function (L) {
			el.classList.add('is-ready');
			var map = L.map(el, { scrollWheelZoom: false, attributionControl: true });
			// Plain credit, without the flag Leaflet 1.9 adds by default.
			map.attributionControl.setPrefix('<a href="https://leafletjs.com" target="_blank" rel="noopener">Leaflet</a>');
			L.tileLayer(cfg.tiles.url, {
				attribution: cfg.tiles.attribution,
				maxZoom: cfg.tiles.maxZoom || 18
			}).addTo(map);
			var bounds = [];
			// Hub map: pins carry the number of people instead of the order of a life.
			var counted = points.some(function (p) {
				return p.count;
			});
			points.forEach(function (p, i) {
				var icon = L.divIcon({
					className: 'rp-map__pin',
					html: '<span>' + (counted ? p.count : i + 1) + '</span>',
					iconSize: counted ? [34, 34] : [26, 26],
					iconAnchor: counted ? [17, 17] : [13, 13],
					popupAnchor: [0, -12]
				});
				var html = (counted ? p.events.map(esc).join('<br>') : '<strong>' + esc(p.events.join('; ')) + '</strong>' + (p.place ? '<br>' + esc(p.place) : ''))
					+ '<br><a href="https://www.openstreetmap.org/?mlat=' + p.lat + '&amp;mlon=' + p.lng + '#map=12/' + p.lat + '/' + p.lng + '" target="_blank" rel="noopener">' + esc(cfg.open) + '</a>';
				L.marker([p.lat, p.lng], { icon: icon, title: p.events.join('; '), alt: String(i + 1) }).addTo(map).bindPopup(html);
				bounds.push([p.lat, p.lng]);
			});
			if (bounds.length > 1) {
				if (!counted) L.polyline(bounds, { className: 'rp-map__path', weight: 2, dashArray: '4 6' }).addTo(map);
				map.fitBounds(bounds, { padding: [30, 30], maxZoom: 10 });
			} else {
				map.setView(bounds[0], 9);
			}
		}).catch(function () {
			el.classList.add('is-failed');
		});
	}

	if ('IntersectionObserver' in window) {
		var io = new IntersectionObserver(function (entries) {
			entries.forEach(function (en) {
				if (en.isIntersecting) {
					io.unobserve(en.target);
					draw(en.target);
				}
			});
		}, { rootMargin: '300px' });
		Array.prototype.forEach.call(maps, function (el) {
			io.observe(el);
		});
	} else {
		Array.prototype.forEach.call(maps, draw);
	}
})();
