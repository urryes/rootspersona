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
	var pendingFinish = false;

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

		form.addEventListener('submit', function (e) {
			var selected = Array.prototype.filter.call(sel.options, function (o) {
				return o.selected;
			});
			if (!selected.length && !pendingFinish) {
				return; // let the server answer "No people selected."
			}
			e.preventDefault();
			if (submit) {
				if (submit.disabled) { return; }
				submit.disabled = true;
			}
			document.body.style.cursor = 'wait';

			var total = selected.length;
			var done = 0;
			var created = 0;
			var errors = 0;
			var lines = [];

			function report(message) {
				say(format(cfg.i18n.progress, String(done), String(total)) + ' ' + message);
			}
			report('');
			window.rpPageQueue.run(cfg.ajaxurl, form.querySelector('input[name="_wpnonce"]').value,
				form.querySelector('input[name="batch_id"]').value,
				selected.map(function (o) { return o.value; }), function (processed, data) {
					created += data.created;
					errors += data.errors;
					data.lines.forEach(function (line) {
						var tmp = document.createElement('textarea');
						tmp.innerHTML = line;
						lines.push(tmp.value);
					});
					selected.slice(done, processed).forEach(function (o) { o.remove(); });
					done = processed;
					pendingFinish = true;
					report('');
				}, report).then(function () {
					pendingFinish = false;
					say(format(cfg.i18n.finished, String(created), String(errors)));
					if (msg) {
						lines.forEach(function (line) {
							msg.appendChild(document.createElement('br'));
							msg.appendChild(document.createTextNode(line));
						});
					}
				}).catch(function (err) {
					say(format(cfg.i18n.stopped, String(done), String(total)) + ' ' + err.message + ' ' + window.rpQueueText.resume);
				}).finally(function () {
					document.body.style.cursor = 'default';
					if (submit) { submit.disabled = false; }
				});
		});
	});
})();
