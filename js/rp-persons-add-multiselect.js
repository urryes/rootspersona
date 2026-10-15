/**
 * Shift+click: range select with correct index after scroll (scrollTop-aware).
 * Ctrl/Cmd+click: native browser toggle — do not preventDefault or it breaks.
 */
(function () {
	'use strict';
	document.addEventListener('DOMContentLoaded', function () {
		var sel = document.getElementById('persons');
		if (!sel || !sel.multiple) {
			return;
		}

		var anchor = -1;

		function idxOf(opt) {
			var i;
			for (i = 0; i < sel.options.length; i++) {
				if (sel.options[i] === opt) {
					return i;
				}
			}
			return -1;
		}

		function idxFromEvent(e) {
			if (e.target && e.target.tagName === 'OPTION') {
				return idxOf(e.target);
			}
			var r = sel.getBoundingClientRect();
			var yContent = e.clientY - r.top + sel.scrollTop;
			var acc = 0;
			var lineH =
				parseInt(window.getComputedStyle(sel).lineHeight, 10) || 18;
			var i, h;
			for (i = 0; i < sel.options.length; i++) {
				h = sel.options[i].offsetHeight || lineH;
				if (yContent < acc + h) {
					return i;
				}
				acc += h;
			}
			return Math.max(0, sel.options.length - 1);
		}

		/* Only intercept Shift+click — custom range with scroll-safe index */
		function handleMd(e) {
			if (!e.shiftKey) {
				return;
			}
			var idx = idxFromEvent(e);
			if (idx < 0) {
				return;
			}
			e.preventDefault();
			e.stopPropagation();
			var a = anchor >= 0 ? anchor : idx;
			var lo = Math.min(a, idx);
			var hi = Math.max(a, idx);
			var i;
			for (i = 0; i < sel.options.length; i++) {
				sel.options[i].selected = i >= lo && i <= hi;
			}
		}

		sel.addEventListener('mousedown', handleMd, true);

		/* After any non-Shift click, remember anchor for next Shift+click */
		sel.addEventListener(
			'click',
			function (e) {
				if (e.shiftKey) {
					e.preventDefault();
					e.stopPropagation();
					return;
				}
				anchor = idxFromEvent(e);
			},
			false
		);
	});
})();

/**
 * Add Uploaded Persons: send the selection to the server in chunks.
 * A plain form post carries one field per person; above ~1000 people PHP's
 * max_input_vars silently truncates it and no page is created at all.
 */
(function () {
	'use strict';
	var CHUNK = 100;

	document.addEventListener('DOMContentLoaded', function () {
		var form = document.getElementById('rp-add-pages-form');
		var sel = document.getElementById('persons');
		var cfg = window.rootspersonaAddPages;
		if (!form || !sel || !cfg || !window.fetch) {
			return;
		}
		var msg = document.getElementById('rp-add-pages-msg');
		var submit = form.querySelector('input[name="submitAddPageForm"]');

		function say(text) {
			if (msg) {
				msg.textContent = text;
			}
		}

		function format(tpl, a, b) {
			return tpl.replace('%1$s', a).replace('%2$s', b);
		}

		function postChunk(values) {
			var body = new FormData();
			body.append('action', 'rootspersona_add_pages');
			body.append('_wpnonce', form.querySelector('input[name="_wpnonce"]').value);
			body.append('batch_id', form.querySelector('input[name="batch_id"]').value);
			values.forEach(function (v) {
				body.append('persons[]', v);
			});
			return fetch(cfg.ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' })
				.then(function (r) {
					return r.json();
				})
				.then(function (json) {
					if (!json || !json.success) {
						throw new Error(json && json.data && json.data.message ? json.data.message : cfg.i18n.failed);
					}
					return json.data;
				});
		}

		form.addEventListener('submit', function (e) {
			var selected = Array.prototype.filter.call(sel.options, function (o) {
				return o.selected;
			});
			if (!selected.length) {
				return; // let the server answer "No people selected."
			}
			e.preventDefault();
			if (submit) {
				submit.disabled = true;
			}
			document.body.style.cursor = 'wait';

			var total = selected.length;
			var done = 0;
			var created = 0;
			var errors = 0;
			var lines = [];

			function next() {
				if (done >= total) {
					document.body.style.cursor = 'default';
					if (submit) {
						submit.disabled = false;
					}
					say(format(cfg.i18n.finished, String(created), String(errors)));
					if (msg && lines.length) {
						lines.forEach(function (line) {
							msg.appendChild(document.createElement('br'));
							msg.appendChild(document.createTextNode(line));
						});
					}
					return;
				}
				var slice = selected.slice(done, done + CHUNK);
				postChunk(slice.map(function (o) {
					return o.value;
				}))
					.then(function (data) {
						created += data.created;
						errors += data.errors;
						data.lines.forEach(function (line) {
							// Lines arrive as escaped HTML; show them as plain text.
							var tmp = document.createElement('div');
							tmp.innerHTML = line;
							lines.push(tmp.textContent);
						});
						slice.forEach(function (o) {
							o.parentNode.removeChild(o);
						});
						done += slice.length;
						say(format(cfg.i18n.progress, String(done), String(total)));
						next();
					})
					.catch(function (err) {
						document.body.style.cursor = 'default';
						if (submit) {
							submit.disabled = false;
						}
						say(format(cfg.i18n.stopped, String(created), String(total)) + ' ' + err.message);
					});
			}

			say(format(cfg.i18n.progress, '0', String(total)));
			next();
		});
	});
})();
