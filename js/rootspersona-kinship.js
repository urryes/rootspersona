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
			last = q;
			list.hidden = true;
			if (q.length < 2) {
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
						if (!batch) {
							b.appendChild(el('span', 'rp-kin__opt-years', '#' + p.batch + ' · ' + p.id));
						}
						if (p.years) {
							b.appendChild(el('span', 'rp-kin__opt-years', p.years));
						}
						b.addEventListener('click', function () {
							input.value = p.name;
							list.hidden = true;
							onPick({ id: p.id, name: p.name, batch: p.batch });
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

	// Keep the reference person in this form only. Never change the visitor's saved identity.
	function relativeFilter(panel) {
		var form = document.getElementById(panel.dataset.form);
		if (!form || panel.childNodes.length) { return; }
		var kind = form.elements.namedItem('rp_kind');
		var details = panel.closest('details');
		var results = el('section', 'rp-search-results__group');
		results.setAttribute('aria-live', 'polite');
		results.hidden = true;
		details.parentNode.appendChild(results);
		var fields = el('div', 'rp-refine__fields');
		panel.appendChild(fields);
		var selected = null, version = 0, pending = null;
		function select(label, entries) {
			var wrap = el('label', '', label);
			var field = el('select');
			entries.forEach(function (pair) { field.add(new Option(pair[1], pair[0])); });
			wrap.appendChild(field);
			fields.appendChild(wrap);
			return field;
		}
		var relation = select(t.relationship, [
			['', t.noFilter], ['family', t.family], ['blood', t.blood], ['ancestors', t.ancestors],
			['descendants', t.descendants], ['siblings', t.siblings], ['cousins', t.cousins], ['spouses', t.spouses]
		]);
		var reference = select(t.reference, []);
		var side = select(t.side, [['', t.both], ['M', t.paternal], ['F', t.maternal]]);
		var depth = select(t.depth, [['0', t.unlimited]]);
		for (var n = 1; n <= 40; n++) { depth.add(new Option(n, n)); }
		var only = el('label', 'rp-relatives__only');
		var exact = el('input');
		exact.type = 'checkbox';
		only.appendChild(exact);
		only.appendChild(document.createTextNode(' ' + t.exact));
		panel.appendChild(only);
		var choose = picker(0, t.choose, function (p) {
			selected = p;
			update();
		});
		var search = choose.querySelector('input');
		search.addEventListener('input', function () { selected = null; update(); });
		search.addEventListener('keydown', function (e) {
			if (e.key === 'Enter') { e.preventDefault(); }
		});
		panel.appendChild(choose);
		var transcriptLabel = el('label', 'rp-relatives__only');
		var transcripts = el('input');
		transcripts.type = 'checkbox';
		transcripts.checked = !!form.elements.namedItem('rp_text');
		transcriptLabel.appendChild(transcripts);
		transcriptLabel.appendChild(document.createTextNode(' ' + t.transcripts));
		panel.appendChild(transcriptLabel);
		var note = el('p', 'rp-kin__hint');
		panel.appendChild(note);

		function references() {
			var previous = reference.value;
			reference.textContent = '';
			try {
				for (var i = 0; i < localStorage.length; i++) {
					var match = /^rootspersonaKinMe:([1-9][0-9]*)$/.exec(localStorage.key(i));
					if (!match) { continue; }
					var me = getMe(match[1]);
					if (me && me.id) {
						reference.add(new Option(t.thisIsMe + ' · ' + me.name + ' (#' + match[1] + ')', match[1]));
					}
				}
			} catch (e) {}
			reference.add(new Option(t.another, 'other'));
			if (previous) { reference.value = previous; }
			if (!reference.value) { reference.selectedIndex = 0; }
		}
		function showResults(active) {
			results.hidden = !active;
			for (var node = details.nextElementSibling; node && node !== results; node = node.nextElementSibling) {
				node.hidden = active;
			}
		}
		function update() {
			version++;
			if (pending) { pending.abort(); }
			showResults(false);
			results.textContent = '';
			var value = relation.value;
			panel.hidden = kind.value === 'site';
			if (panel.hidden) { value = relation.value = ''; }
			reference.parentNode.hidden = !value;
			choose.hidden = !value || reference.value !== 'other';
			side.parentNode.hidden = ['ancestors', 'siblings', 'cousins'].indexOf(value) === -1;
			depth.parentNode.hidden = value !== 'ancestors' && value !== 'descendants';
			only.hidden = depth.parentNode.hidden || depth.value === '0';
			transcriptLabel.hidden = !value || (kind.value !== 'photo' && kind.value !== 'document');
			note.hidden = !value;
			var help = kind.value === 'story' ? t.linkedStories : (!transcriptLabel.hidden ? t.taggedItems : t.peopleOnly);
			note.textContent = help + (depth.parentNode.hidden ? '' : ' ' + t.depthHelp);
		}
		references();
		update();
		relation.addEventListener('change', function () {
			if (relation.value && !kind.value) { kind.value = 'people'; kind.dispatchEvent(new Event('input')); }
			update();
		});
		[kind, reference, side, depth, exact, transcripts].forEach(function (field) { field.addEventListener('change', update); });
		window.addEventListener('storage', function (e) {
			if (!e.key || e.key.indexOf('rootspersonaKinMe:') === 0) { references(); update(); }
		});
		// Build marks with text nodes, keeping names and locations out of HTML parsing.
		function marked(tag, cls, value, query) {
			var node = el(tag, cls);
			var words = query.split(/[\s,;]+/).filter(function (word) {
				return word.length >= 2 && word.length <= 180;
			}).slice(0, 5);
			if (!words.length) {
				node.textContent = value;
				return node;
			}
			var alternatives = words.map(function (word) {
				return word.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/[её]/gi, '[её]');
			});
			value.split(new RegExp('(' + alternatives.join('|') + ')', 'iu')).forEach(function (part, i) {
				node.appendChild(i % 2 ? el('mark', '', part) : document.createTextNode(part));
			});
			return node;
		}

		function render(data, request) {
			results.textContent = '';
			var materials = request.kind !== 'people';
			var title = relation.options[relation.selectedIndex].text + ' · ' + data.reference;
			results.appendChild(el('h2', '', materials ? kind.options[kind.selectedIndex].text + ' · ' + title : title + ' (' + data.total + ')'));
			if (!data.items.length) { results.appendChild(el('p', '', materials ? t.noMaterials : t.notFound)); }
			var list = el('ul', 'rp-search-results__list');
			data.items.forEach(function (p) {
				var row = el('li', 'rp-search-results__item');
				var link = marked('a', '', p.name, request.q);
				link.href = p.url;
				row.appendChild(link);
				if (p.years) { row.appendChild(marked('span', 'rp-search__years', ' ' + p.years, request.q)); }
				if (p.relationship) { row.appendChild(el('span', 'rp-search__kin', p.relationship)); }
				['note', 'place'].forEach(function (key) {
					if (p[key]) { row.appendChild(el('br')); row.appendChild(marked('span', 'rp-search__' + key, p[key], request.q + ' ' + request.rp_place)); }
				});
				(p.matches || []).forEach(function (name) {
					row.appendChild(el('br'));
					row.appendChild(marked('span', 'rp-search__kin', name, request.q));
				});
				list.appendChild(row);
			});
			results.appendChild(list);
			if (materials && (request.previous.length || data.next !== null)) {
				var pages = el('nav', 'rp-search-results__pager');
				function navigate(label, cursor, history) {
					var button = el('button', '', label);
					button.type = 'button';
					button.addEventListener('click', function () {
						run(Object.assign({}, request, { cursor: cursor, previous: history }));
						results.scrollIntoView({ block: 'start' });
					});
					pages.appendChild(button);
				}
				var stack = request.previous.slice();
				if (stack.length) { navigate(t.previous, stack.pop(), stack); }
				pages.appendChild(el('span', '', String(request.previous.length + 1)));
				if (data.next !== null) { navigate(t.next, data.next, request.previous.concat(request.cursor)); }
				results.appendChild(pages);
			}
			if (data.pages > 1) {
				var nav = el('nav', 'rp-search-results__pager');
				function pageButton(label, page) {
					var button = el('button', '', label);
					button.type = 'button';
					button.disabled = page < 1 || page > data.pages;
					button.addEventListener('click', function () {
						run(Object.assign({}, request, { page: page }));
						results.scrollIntoView({ block: 'start' });
					});
					nav.appendChild(button);
				}
				pageButton(t.previous, data.page - 1);
				nav.appendChild(el('span', '', data.page + ' / ' + data.pages));
				pageButton(t.next, data.page + 1);
				results.appendChild(nav);
			}
		}
		function run(request) {
			var current = ++version;
			if (pending) { pending.abort(); }
			pending = window.AbortController ? new AbortController() : null;
			showResults(true);
			results.textContent = t.wait;
			var headers = { 'Content-Type': 'application/json' };
			if (cfg.nonce) { headers['X-WP-Nonce'] = cfg.nonce; }
			fetch(cfg.filter, {
				method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: headers,
				body: JSON.stringify(Object.assign({}, request, { previous: undefined })), signal: pending ? pending.signal : undefined
			}).then(function (response) {
				return response.json();
			}).then(function (data) {
				if (current !== version) { return; }
				if (!data.items) { results.textContent = data.message || t.error; return; }
				render(data, request);
			}).catch(function () { if (current === version) { results.textContent = t.error; } });
		}
		form.addEventListener('submit', function (event) {
			if (!relation.value) { return; }
			event.preventDefault();
			var other = reference.value === 'other';
			var anchor = other ? selected : getMe(reference.value);
			if (!anchor) {
				details.open = true;
				note.textContent = t.pickFirst;
				search.focus();
				return;
			}
			var values = new FormData(form);
			run({
				batch: Number(other ? anchor.batch : reference.value), root: anchor.id, relation: relation.value,
				kind: kind.value || 'people', cursor: 0, previous: [],
				transcripts: !transcriptLabel.hidden && transcripts.checked,
				exact: !only.hidden && exact.checked, side: side.parentNode.hidden ? '' : side.value, depth: depth.parentNode.hidden ? 0 : Number(depth.value),
				q: (values.get('rp_search') || '').trim(), rp_place: values.get('rp_place') || '',
				rp_from: values.get('rp_from') || '', rp_to: values.get('rp_to') || '', page: 1
			});
		});
	}

	function start() {
		var displayed = {};
		if (cfg.filter) { document.querySelectorAll('.rp-relatives').forEach(relativeFilter); }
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
				var key = JSON.stringify([sec.getAttribute('data-batch'), sec.getAttribute('data-id')]);
				if (displayed[key]) { sec.remove(); return; }
				displayed[key] = true;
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
