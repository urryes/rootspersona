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
