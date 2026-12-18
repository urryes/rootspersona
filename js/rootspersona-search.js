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

	/* ------------------------------------------------------------------ */
	/* Prebuilt index (visitors): searched here, no request per keystroke. */
	/* Same rules and ranking as Rootspersona_Search on the server.        */
	/* ------------------------------------------------------------------ */

	var index = null;
	var indexPromise = null;

	var STORE_PREFIX = 'rootspersonaSearchIndex:';

	function store() {
		try {
			return window.sessionStorage;
		} catch (e) {
			return null;
		}
	}

	// A visitor page: drop a logged-in user's copy left in this tab (after log-out).
	if (!cfg.userIndex && store()) {
		try {
			for (var k = store().length - 1; k >= 0; k--) {
				var key = store().key(k);
				if (key && key.indexOf(STORE_PREFIX) === 0) {
					store().removeItem(key);
				}
			}
		} catch (e) {}
	}

	function hasIndex() {
		return !!(cfg.userIndex || cfg.index);
	}

	function loadIndex() {
		if (!hasIndex()) {
			return Promise.reject(new Error('no index'));
		}
		if (indexPromise) {
			return indexPromise;
		}
		if (cfg.userIndex) {
			// Logged-in: what this user may see, once per browser session.
			var storeKey = STORE_PREFIX + cfg.userKey;
			var kept = null;
			try {
				kept = store() ? store().getItem(storeKey) : null;
			} catch (e) {}
			if (kept) {
				try {
					index = JSON.parse(kept);
					indexPromise = Promise.resolve(index);
					return indexPromise;
				} catch (e) {}
			}
			indexPromise = fetch(cfg.userIndex, { credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } })
				.then(function (r) {
					if (!r.ok) {
						throw new Error('index ' + r.status);
					}
					return r.text();
				})
				.then(function (text) {
					var data = JSON.parse(text);
					if (!data || !data.people) {
						throw new Error('no index');
					}
					index = data;
					try {
						for (var i = store().length - 1; i >= 0; i--) {
							var old = store().key(i);
							if (old && old.indexOf(STORE_PREFIX) === 0) {
								store().removeItem(old);
							}
						}
						store().setItem(storeKey, text);
					} catch (e) {}
					return data;
				});
		} else {
			indexPromise = fetch(cfg.index, { credentials: 'omit' })
				.then(function (r) {
					if (!r.ok) {
						throw new Error('index ' + r.status);
					}
					return r.json();
				})
				.then(function (data) {
					index = data;
					return data;
				});
		}
		indexPromise.catch(function () {
			cfg.index = '';
			cfg.userIndex = '';
		});
		return indexPromise;
	}

	function norm(s) {
		return String(s || '').toLowerCase().replace(/ё/g, 'е').trim();
	}

	function terms(q) {
		var out = [];
		norm(q).split(/[\s,;]+/).forEach(function (w) {
			w = w.replace(/^[.()"'«»]+|[.()"'«»]+$/g, '');
			var ok = /^\d+$/.test(w) ? w.length >= 3 && w.length <= 4 : w.length >= 2;
			if (ok && out.indexOf(w) === -1) {
				out.push(w);
			}
		});
		return out.slice(0, 5);
	}

	/*
	 * Sound key of a word: the same rules as Rootspersona_Sound::key() in PHP
	 * (keep them alike). Велинов and Vilinov give the key of Вилинов.
	 */
	var CYR = {
		'а': 'a', 'б': 'b', 'в': 'v', 'г': 'g', 'ґ': 'g', 'д': 'd', 'е': 'e', 'є': 'je',
		'ж': 'Z', 'з': 'z', 'и': 'i', 'і': 'i', 'ї': 'ji', 'й': 'j', 'к': 'k', 'л': 'l',
		'м': 'm', 'н': 'n', 'о': 'o', 'п': 'p', 'р': 'r', 'с': 's', 'т': 't', 'у': 'u',
		'ф': 'f', 'х': 'h', 'ц': 'C', 'ч': 'Q', 'ш': 'S', 'щ': 'S', 'ъ': '', 'ь': '',
		'ы': 'i', 'э': 'e', 'ю': 'ju', 'я': 'ja'
	};
	var LAT = {
		'à': 'a', 'á': 'a', 'â': 'a', 'ã': 'a', 'ä': 'a', 'å': 'a', 'ą': 'a',
		'ç': 'c', 'ć': 'c', 'č': 'ch', 'ď': 'd', 'è': 'e', 'é': 'e', 'ê': 'e', 'ë': 'e',
		'ę': 'e', 'ě': 'e', 'ì': 'i', 'í': 'i', 'î': 'i', 'ï': 'i', 'ł': 'l', 'ñ': 'n',
		'ń': 'n', 'ň': 'n', 'ò': 'o', 'ó': 'o', 'ô': 'o', 'õ': 'o', 'ö': 'o', 'ø': 'o',
		'ř': 'r', 'ś': 's', 'š': 'sh', 'ß': 'ss', 'ť': 't', 'ù': 'u', 'ú': 'u', 'û': 'u',
		'ü': 'u', 'ů': 'u', 'ý': 'y', 'ÿ': 'y', 'ź': 'z', 'ż': 'z', 'ž': 'zh'
	};
	var LAT_RULES = [
		[/tsch/g, 'Q'], [/shch/g, 'S'], [/sch/g, 'S'], [/tch/g, 'Q'], [/ch/g, 'Q'], [/sh/g, 'S'],
		[/zh/g, 'Z'], [/kh/g, 'h'], [/ph/g, 'f'], [/th/g, 't'], [/gh/g, 'g'], [/t[sz]/g, 'C'],
		[/ck/g, 'k'], [/x/g, 'ks'], [/q/g, 'k'], [/w/g, 'v'], [/c(?=[eiy])/g, 's'], [/c/g, 'k'], [/y/g, 'i']
	];
	var VOICED = { b: 'p', v: 'f', g: 'k', d: 't', z: 's', Z: 'S' };

	function soundKey(word) {
		var w = String(word || '').toLowerCase().replace(/ё/g, 'е');
		var map = /[а-яіїєґ]/.test(w) ? CYR : LAT;
		w = w.replace(/./g, function (c) {
			return map.hasOwnProperty(c) ? map[c] : c;
		});
		if (map === LAT) {
			LAT_RULES.forEach(function (r) {
				w = w.replace(r[0], r[1]);
			});
		}
		w = w.replace(/[^a-zCQSZ]/g, '');
		if (w.length < 3) {
			return '';
		}
		w = w.replace(/[td]s/g, 'C');
		if (w.length >= 5) {
			w = w.replace(/([oe])va$/, '$1v').replace(/([sC])k(aja|aia|a)$/, '$1ki');
		}
		w = w.replace(/[aeiouj]+/g, function (m) {
			var v = m.charAt(m.length - 1);
			return (v === 'a' || v === 'o') ? 'A' : (v === 'u' ? 'U' : 'I');
		});
		var out = '';
		var next = '';
		for (var i = w.length - 1; i >= 0; i--) {
			var c = w.charAt(i);
			if (VOICED.hasOwnProperty(c) && (next === '' || 'pfktsShCQ'.indexOf(next) !== -1)) {
				c = VOICED[c];
			}
			out = c + out;
			next = c;
		}
		return out.replace(/(.)\1+/g, '$1');
	}

	function startsWord(text, t) {
		return text.indexOf(t) === 0 || text.indexOf(' ' + t) !== -1;
	}

	function rank(p, ts) {
		var score = 0;
		ts.forEach(function (t) {
			if (/^\d+$/.test(t)) {
				score += (+t === p.b || +t === p.d) ? 15 : 3;
				return;
			}
			var name = 0;
			if (p.sn === t) {
				name += 30;
			} else if (p.sn.indexOf(t) === 0) {
				name += 20;
			}
			if (startsWord(p.gn, t)) {
				name += p.gn.indexOf(t) === 0 ? 14 : 12;
			}
			if (!name && (p.sn + ' ' + p.gn).indexOf(t) !== -1) {
				name = 8;
			}
			if (name) {
				score += name;
			} else if (p.on.indexOf(t) !== -1) {
				score += 6;
			} else if (p.pn.indexOf(t) !== -1) {
				score += 4;
			} else {
				// Found by the sound of the name only.
				score += 2;
			}
		});
		return score;
	}

	function personMatches(p, t, key) {
		if (/^\d+$/.test(t)) {
			return p.yy.indexOf(t) !== -1;
		}
		return p.sn.indexOf(t) !== -1 || p.gn.indexOf(t) !== -1 || p.on.indexOf(t) !== -1 || p.pn.indexOf(t) !== -1
			|| !!(key && p.k && p.k.indexOf(' ' + key + ' ') !== -1);
	}

	function resultsUrl(q) {
		return cfg.results + (cfg.results.indexOf('?') === -1 ? '?' : '&') + cfg.param + '=' + encodeURIComponent(q);
	}

	function localSearch(q) {
		var ts = terms(q);
		var people = [];
		var site = [];
		if (ts.length) {
			var keys = ts.map(function (t) {
				return cfg.sound && !/^\d+$/.test(t) && t.length >= 3 ? soundKey(t) : '';
			});
			index.people.forEach(function (p) {
				for (var i = 0; i < ts.length; i++) {
					if (!personMatches(p, ts[i], keys[i])) {
						return;
					}
				}
				people.push({ p: p, s: rank(p, ts), k: p.sn + ' ' + p.gn });
			});
			people.sort(function (a, b) {
				if (a.s !== b.s) {
					return b.s - a.s;
				}
				if (a.k !== b.k) {
					return a.k < b.k ? -1 : 1;
				}
				return a.p.b - b.p.b;
			});
			var words = ts;
			index.site.forEach(function (s, order) {
				for (var i = 0; i < words.length; i++) {
					if (s.x.indexOf(words[i]) === -1) {
						return;
					}
				}
				var inTitle = words.every(function (w) { return norm(s.t).indexOf(w) !== -1; });
				site.push({ s: s, w: inTitle ? 0 : 1, o: order });
			});
			site.sort(function (a, b) {
				return a.w - b.w || a.o - b.o;
			});
		}
		var home = cfg.home || '';
		function abs(u) {
			return u.charAt(0) === '/' ? home + u : u;
		}
		return {
			people: people.slice(0, 6).map(function (x) {
				return { name: x.p.n, years: x.p.y, place: x.p.p, note: x.p.o, url: abs(x.p.u) };
			}),
			people_total: people.length,
			site: site.slice(0, 5).map(function (x) {
				return { title: x.s.t, type: x.s.k, url: abs(x.s.u) };
			}),
			site_total: site.length,
			more_url: resultsUrl(q)
		};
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

		function filtered() {
			return ['rp_kind', 'rp_place', 'rp_from', 'rp_to', 'rp_text'].some(function (key) {
				var field = form.elements.namedItem(key);
				return field && field.value;
			});
		}

		function render(data, q) {
			if (filtered()) { return; }
			panel.textContent = '';
			active = -1;
			var total = (data.people_total || 0) + (data.site_total || 0);
			if (!total && !cfg.i18n.unified) {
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
			var more = el('a', 'rp-search__more', cfg.i18n.unified || cfg.i18n.all.replace('%s', String(total)));
			var target = new URL(form.action, document.baseURI);
			new FormData(form).forEach(function (value, key) {
				if (value) { target.searchParams.set(key, value); }
			});
			target.searchParams.set(cfg.param, q);
			more.href = target.href;
			more.setAttribute('role', 'option');
			more.setAttribute('aria-selected', 'false');
			panel.appendChild(more);
			open();
		}

		function search(q) {
			if (index) {
				render(localSearch(q), q);
				return;
			}
			if (hasIndex()) {
				loadIndex()
					.then(function () {
						if (q === lastQuery) {
							render(localSearch(q), q);
						}
					})
					.catch(function () {
						if (q === lastQuery) { remote(q); }
					});
				return;
			}
			remote(q);
		}

		function remote(q) {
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
			lastQuery = q;
			close();
			panel.textContent = '';
			if (q.length < 2 || filtered()) {
				lastQuery = '';
				close();
				return;
			}
			// The local index answers at once; a server request waits for a pause in typing.
			timer = setTimeout(function () {
				search(q);
			}, index ? 40 : 250);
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

		Array.prototype.forEach.call(form.elements, function (field) {
			if (/^rp_(kind|place|from|to)$/.test(field.name)) {
				field.addEventListener('input', function () {
					clearTimeout(timer);
					lastQuery = '';
					close();
					panel.textContent = '';
				});
			}
		});

		input.addEventListener('focus', function () {
			if (filtered()) { return; }
			if (hasIndex() && !index) {
				loadIndex().catch(function () {});
			}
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
