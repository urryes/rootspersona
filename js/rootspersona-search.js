/**
 * RootsPersona live search: suggestions under the box while typing, in two
 * groups (people, the rest of the site). Without JavaScript the form still
 * submits to the full results page.
 */
(function () {
	'use strict';

	var cfg = window.rootspersonaSearch;
	if (!cfg || !window.fetch) {
		return;
	}

	function el(tag, cls, text) {
		var e = document.createElement(tag);
		if (cls) {
			e.className = cls;
		}
		if (text) {
			e.textContent = text;
		}
		return e;
	}

	function setup(form) {
		var input = form.querySelector('.rp-search__input');
		var panel = form.querySelector('.rp-search__panel');
		if (!input || !panel) {
			return;
		}
		var timer = null;
		var controller = null;
		var lastQuery = '';
		var active = -1;

		function options() {
			return panel.querySelectorAll('[role="option"]');
		}

		function close() {
			panel.hidden = true;
			input.setAttribute('aria-expanded', 'false');
			active = -1;
		}

		function open() {
			panel.hidden = false;
			input.setAttribute('aria-expanded', 'true');
		}

		function highlight(index) {
			var list = options();
			if (!list.length) {
				return;
			}
			active = (index + list.length) % list.length;
			Array.prototype.forEach.call(list, function (o, i) {
				o.setAttribute('aria-selected', i === active ? 'true' : 'false');
			});
			list[active].scrollIntoView({ block: 'nearest' });
		}

		function item(url, name, meta, sub) {
			var a = el('a', 'rp-search__item');
			a.href = url;
			a.setAttribute('role', 'option');
			a.setAttribute('aria-selected', 'false');
			a.appendChild(el('span', 'rp-search__name', name));
			if (meta) {
				a.appendChild(el('span', 'rp-search__years', meta));
			}
			(sub || []).forEach(function (s) {
				if (s && s.text) {
					a.appendChild(el('span', s.cls, s.text));
				}
			});
			return a;
		}

		function render(data, q) {
			panel.textContent = '';
			active = -1;
			var total = (data.people_total || 0) + (data.site_total || 0);
			if (!total) {
				panel.appendChild(el('div', 'rp-search__empty', cfg.i18n.none));
				open();
				return;
			}
			if (data.people && data.people.length) {
				var g = el('div', 'rp-search__group');
				g.appendChild(el('div', 'rp-search__heading', cfg.i18n.people + ' · ' + data.people_total));
				data.people.forEach(function (p) {
					g.appendChild(item(p.url, p.name, p.years, [
						{ cls: 'rp-search__note', text: p.note },
						{ cls: 'rp-search__place', text: p.place }
					]));
				});
				panel.appendChild(g);
			}
			if (data.site && data.site.length) {
				var s = el('div', 'rp-search__group');
				s.appendChild(el('div', 'rp-search__heading', cfg.i18n.site + ' · ' + data.site_total));
				data.site.forEach(function (r) {
					var a = item(r.url, r.title, '');
					if (r.type) {
						a.appendChild(el('span', 'rp-search__type', r.type));
					}
					s.appendChild(a);
				});
				panel.appendChild(s);
			}
			var more = el('a', 'rp-search__more', cfg.i18n.all.replace('%s', String(total)));
			more.href = data.more_url;
			more.setAttribute('role', 'option');
			more.setAttribute('aria-selected', 'false');
			panel.appendChild(more);
			open();
		}

		function search(q) {
			if (controller) {
				controller.abort();
			}
			controller = window.AbortController ? new AbortController() : null;
			var url = cfg.endpoint + (cfg.endpoint.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(q);
			var headers = {};
			if (cfg.nonce) {
				headers['X-WP-Nonce'] = cfg.nonce;
			}
			fetch(url, { headers: headers, credentials: 'same-origin', signal: controller ? controller.signal : undefined })
				.then(function (r) {
					return r.json();
				})
				.then(function (data) {
					if (q === lastQuery) {
						render(data, q);
					}
				})
				.catch(function () {});
		}

		input.addEventListener('input', function () {
			var q = input.value.trim();
			clearTimeout(timer);
			if (q.length < 2) {
				lastQuery = '';
				close();
				return;
			}
			timer = setTimeout(function () {
				lastQuery = q;
				search(q);
			}, 250);
		});

		input.addEventListener('keydown', function (e) {
			if (panel.hidden) {
				return;
			}
			if (e.key === 'ArrowDown') {
				e.preventDefault();
				highlight(active + 1);
			} else if (e.key === 'ArrowUp') {
				e.preventDefault();
				highlight(active - 1);
			} else if (e.key === 'Enter' && active >= 0) {
				e.preventDefault();
				var list = options();
				if (list[active]) {
					window.location.href = list[active].href;
				}
			} else if (e.key === 'Escape') {
				close();
			}
		});

		input.addEventListener('focus', function () {
			if (panel.childNodes.length && input.value.trim().length >= 2) {
				open();
			}
		});

		document.addEventListener('click', function (e) {
			if (!form.contains(e.target)) {
				close();
			}
		});
	}

	function init() {
		Array.prototype.forEach.call(document.querySelectorAll('form.rp-search'), setup);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
