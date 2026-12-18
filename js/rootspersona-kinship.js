/**
 * RootsPersona relationship calculator: "This is me" on persona pages (kept in
 * localStorage), how the page's person is related to the visitor, and a
 * comparison of any two people of the tree.
 */
(function () {
	'use strict';

	var cfg = window.rootspersonaKinship;
	if (!cfg || !window.fetch || !document.querySelectorAll) {
		return;
	}
	var t = cfg.i18n;

	function fmt(s) {
		var args = Array.prototype.slice.call(arguments, 1);
		var i = 0;
		return s.replace(/%(\d)\$s|%s/g, function (m, n) {
			return n ? args[n - 1] : args[i++];
		});
	}

	function el(tag, cls, text) {
		var e = document.createElement(tag);
		if (cls) {
			e.className = cls;
		}
		if (text !== undefined) {
			e.textContent = text;
		}
		return e;
	}

	function get(url, params) {
		var q = Object.keys(params).map(function (k) {
			return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]);
		}).join('&');
		var opts = { credentials: 'same-origin' };
		if (cfg.nonce) {
			opts.headers = { 'X-WP-Nonce': cfg.nonce };
		}
		return fetch(url + (url.indexOf('?') < 0 ? '?' : '&') + q, opts).then(function (r) {
			if (!r.ok) {
				throw new Error(r.status);
			}
			return r.json();
		});
	}

	/* "This is me", per tree, only in this browser. */
	function meKey(batch) {
		return 'rootspersonaKinMe:' + batch;
	}
	function getMe(batch) {
		try {
			var v = window.localStorage.getItem(meKey(batch));
			return v ? JSON.parse(v) : null;
		} catch (e) {
			return null;
		}
	}
	function setMe(batch, me) {
		try {
			if (me) {
				window.localStorage.setItem(meKey(batch), JSON.stringify(me));
			} else {
				window.localStorage.removeItem(meKey(batch));
			}
			refreshLabels();
		} catch (e) {}
	}

	/* A box to find a person of the tree by name. */
	function picker(batch, label, onPick) {
		var wrap = el('div', 'rp-kin__picker');
		var id = 'rp-kin-' + Math.random().toString(36).slice(2, 9);
		var lab = el('label', 'rp-kin__label', label);
		lab.setAttribute('for', id);
		var input = el('input', 'rp-kin__input');
		input.type = 'search';
		input.id = id;
		input.placeholder = t.typeName;
		input.autocomplete = 'off';
		var list = el('ul', 'rp-kin__list');
		list.hidden = true;
		wrap.appendChild(lab);
		wrap.appendChild(input);
		wrap.appendChild(list);
		var timer = null;
		var last = '';
		input.addEventListener('input', function () {
			clearTimeout(timer);
			var q = input.value.trim();
			if (q.length < 2) {
				list.hidden = true;
				return;
			}
			timer = setTimeout(function () {
				last = q;
				get(cfg.people, { batch: batch, q: q }).then(function (people) {
					if (q !== last) {
						return;
					}
					list.innerHTML = '';
					if (!people.length) {
						list.appendChild(el('li', 'rp-kin__empty', t.notFound));
					}
					people.forEach(function (p) {
						var li = el('li');
						var b = el('button', 'rp-kin__option');
						b.type = 'button';
						b.appendChild(el('span', 'rp-kin__opt-name', p.name));
						if (p.years) {
							b.appendChild(el('span', 'rp-kin__opt-years', p.years));
						}
						b.addEventListener('click', function () {
							input.value = p.name;
							list.hidden = true;
							onPick({ id: p.id, name: p.name });
						});
						li.appendChild(b);
						list.appendChild(li);
					});
					list.hidden = false;
				}).catch(function () {
					list.hidden = true;
				});
			}, 250);
		});
		input.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') {
				list.hidden = true;
			}
		});
		return wrap;
	}

	/* The answer: names, the term, the chain of people between them. */
	function showResult(box, batch, a, b, intro) {
		box.innerHTML = '';
		box.appendChild(el('p', 'rp-kin__wait', '…'));
		return get(cfg.endpoint, { batch: batch, a: a.id, b: b.id }).then(function (r) {
			box.innerHTML = '';
			if (!r.ok || r.none) {
				box.appendChild(el('p', 'rp-kin__none', r.message || t.none));
				return r;
			}
			var head = el('p', 'rp-kin__answer');
			if (intro) {
				head.appendChild(document.createTextNode(intro + ' '));
			}
			head.appendChild(el('strong', 'rp-kin__term', r.term));
			box.appendChild(head);
			if (r.chain && r.chain.length > 1) {
				var details = el('details', 'rp-kin__chain-box');
				details.appendChild(el('summary', '', t.chain));
				var ol = el('ol', 'rp-kin__chain');
				r.chain.forEach(function (c, i) {
					var li = el('li');
					if (c.step) {
						// "↓ her father": who the next person is to the one above.
						var prev = r.chain[i - 1].sex;
						var step = prev === 'F' ? fmt(t.her, c.step) : (prev === 'M' ? fmt(t.his, c.step) : c.step);
						li.appendChild(el('span', 'rp-kin__step', '↓ ' + step));
					}
					var n;
					if (c.url) {
						n = el('a', 'rp-kin__name', c.name);
						n.href = c.url;
					} else {
						n = el('span', 'rp-kin__name', c.name);
					}
					li.appendChild(n);
					ol.appendChild(li);
				});
				details.appendChild(ol);
				box.appendChild(details);
			}
			return r;
		}).catch(function () {
			box.innerHTML = '';
			box.appendChild(el('p', 'rp-kin__none', t.error));
		});
	}

	/* Persona page. */
	function pageBlock(sec) {
		var batch = sec.getAttribute('data-batch');
		var person = { id: sec.getAttribute('data-id'), name: sec.getAttribute('data-name') };
		var meArea = el('div', 'rp-kin__me');
		var meResult = el('div', 'rp-kin__result');
		var otherResult = el('div', 'rp-kin__result');
		sec.appendChild(meResult);
		sec.appendChild(meArea);

		function drawMe() {
			var me = getMe(batch);
			meArea.innerHTML = '';
			meResult.innerHTML = '';
			if (me && me.id === person.id) {
				meArea.appendChild(el('p', 'rp-kin__answer', t.isYou));
				meArea.appendChild(forgetLine(me));
				return;
			}
			if (me) {
				showResult(meResult, batch, person, me, fmt(t.toYou, me.name));
				meArea.appendChild(forgetLine(me));
				return;
			}
			meArea.appendChild(el('p', 'rp-kin__ask', t.askMe));
			var row = el('div', 'rp-kin__row');
			row.appendChild(picker(batch, t.findMe, function (p) {
				setMe(batch, p);
				drawMe();
			}));
			var mine = el('button', 'rp-kin__btn', t.thisIsMe);
			mine.type = 'button';
			mine.addEventListener('click', function () {
				setMe(batch, person);
				drawMe();
			});
			row.appendChild(mine);
			meArea.appendChild(row);
			meArea.appendChild(el('p', 'rp-kin__hint', t.meHint));
		}

		function forgetLine(me) {
			var p = el('p', 'rp-kin__hint');
			p.appendChild(document.createTextNode(fmt(t.youAre, me.name) + ' '));
			var f = el('button', 'rp-kin__link', t.forget);
			f.type = 'button';
			f.addEventListener('click', function () {
				setMe(batch, null);
				drawMe();
			});
			p.appendChild(f);
			return p;
		}

		drawMe();

		var other = el('div', 'rp-kin__other');
		other.appendChild(el('p', 'rp-kin__ask', t.other));
		other.appendChild(picker(batch, t.second, function (p) {
			showResult(otherResult, batch, person, p, person.name + ' → ' + p.name + ':');
		}));
		other.appendChild(otherResult);
		sec.appendChild(other);
	}

	/* [rootspersona_kinship]: any two people. */
	function toolBlock(sec) {
		var batch = sec.getAttribute('data-batch');
		var a = null;
		var b = null;
		var result = el('div', 'rp-kin__result');
		function run() {
			if (a && b) {
				showResult(result, batch, a, b, fmt(t.answer, a.name, b.name));
			}
		}
		var row = el('div', 'rp-kin__row');
		row.appendChild(picker(batch, t.who, function (p) {
			a = p;
			run();
		}));
		row.appendChild(picker(batch, t.toWhom, function (p) {
			b = p;
			run();
		}));
		sec.appendChild(row);
		sec.appendChild(result);
	}

	// Personal labels never enter cached HTML, the public index or the URL.
	var revision = 0;
	function refreshLabels() {
		var current = ++revision;
		var groups = new Map();
		document.querySelectorAll('[data-rp-kin-id]').forEach(function (node) {
			node.hidden = true;
			node.textContent = '';
			var batch = node.getAttribute('data-batch');
			if (!groups.has(batch)) {
				groups.set(batch, []);
			}
			groups.get(batch).push(node);
		});
		groups.forEach(function (nodes, batch) {
			var me = getMe(batch);
			if (!me || typeof me.id !== 'string' || !me.id) {
				return;
			}
			var headers = { 'Content-Type': 'application/json' };
			if (cfg.nonce) {
				headers['X-WP-Nonce'] = cfg.nonce;
			}
			var ids = Array.from(new Set(nodes.map(function (node) {
				return node.getAttribute('data-rp-kin-id');
			})));
			function load(page) {
				fetch(cfg.labels, {
					method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: headers,
					body: JSON.stringify({ batch: Number(batch), me: me.id, ids: page })
				}).then(function (response) {
					return response.ok ? response.json() : null;
				}).then(function (labels) {
					var active = getMe(batch);
					if (!labels || current !== revision || !active || active.id !== me.id) {
						return;
					}
					nodes.forEach(function (node) {
						var id = node.getAttribute('data-rp-kin-id');
						if (!Object.prototype.hasOwnProperty.call(labels, id) || typeof labels[id] !== 'string') {
							return;
						}
						node.textContent = id === me.id ? t.isYou : t.kinLabel + ' · ' + labels[id];
						node.hidden = false;
					});
				}).catch(function () {
					// Keep the ordinary results usable when REST is unavailable.
				});
			}
			for (var i = 0; i < ids.length; i += 20) {
				load(ids.slice(i, i + 20));
			}
		});
	}

	function start() {
		if (cfg.labels && document.querySelector('[data-rp-kin-id]')) {
			refreshLabels();
			window.addEventListener('storage', function (event) {
				if (!event.key || event.key.indexOf('rootspersonaKinMe:') === 0) {
					refreshLabels();
				}
			});
			window.addEventListener('pageshow', function (event) {
				if (event.persisted) { refreshLabels(); }
			});
		}
		Array.prototype.forEach.call(document.querySelectorAll('[data-rp-kin]'), function (sec) {
			if (sec.getAttribute('data-rp-kin-ready')) {
				return;
			}
			sec.setAttribute('data-rp-kin-ready', '1');
			if (sec.getAttribute('data-rp-kin') === 'page') {
				pageBlock(sec);
			} else {
				toolBlock(sec);
			}
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
