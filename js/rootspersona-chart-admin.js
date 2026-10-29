/**
 * Draw the tree chart (admin): choose the person the relationships are counted
 * from by name; the person's number goes in a hidden field.
 */
(function () {
	'use strict';

	var cfg = window.rootspersonaChartAdmin;
	var input = document.getElementById('rp_auto_root');
	var hidden = document.getElementById('rp_auto_root_id');
	var list = document.getElementById('rp_auto_root_list');
	var batch = document.getElementById('rp_auto_batch');
	if (!cfg || !input || !hidden || !list || !batch || !window.fetch) {
		return;
	}

	var timer = null;
	var last = '';

	function clear() {
		list.innerHTML = '';
		list.hidden = true;
	}

	function item(text, cls) {
		var li = document.createElement('li');
		li.style.margin = '0';
		if (cls) {
			li.textContent = text;
			li.style.padding = '6px 10px';
			li.style.opacity = '.7';
		}
		return li;
	}

	input.addEventListener('input', function () {
		// Typing anew: the earlier choice no longer holds.
		hidden.value = '';
		clearTimeout(timer);
		var q = input.value.trim();
		if (q.length < 2) {
			clear();
			return;
		}
		timer = setTimeout(function () {
			last = q;
			var url = cfg.people + (cfg.people.indexOf('?') < 0 ? '?' : '&') + 'batch=' + encodeURIComponent(batch.value) + '&q=' + encodeURIComponent(q);
			fetch(url, { credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } })
				.then(function (r) {
					return r.json();
				})
				.then(function (people) {
					if (q !== last) {
						return;
					}
					list.innerHTML = '';
					if (!people.length) {
						list.appendChild(item(cfg.none, 'empty'));
					}
					people.forEach(function (p) {
						var li = item();
						var b = document.createElement('button');
						b.type = 'button';
						b.className = 'button-link';
						b.style.cssText = 'display:block;width:100%;text-align:left;padding:6px 10px;text-decoration:none';
						b.textContent = p.name + (p.years ? ' (' + p.years + ')' : '');
						b.addEventListener('click', function () {
							input.value = b.textContent;
							hidden.value = p.id;
							clear();
						});
						li.appendChild(b);
						list.appendChild(li);
					});
					list.hidden = false;
				})
				.catch(clear);
		}, 250);
	});

	input.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') {
			clear();
		}
	});
	// Another tree: the person chosen belongs to the old one.
	batch.addEventListener('change', function () {
		input.value = '';
		hidden.value = '';
		clear();
	});
	document.addEventListener('click', function (e) {
		if (!list.contains(e.target) && e.target !== input) {
			clear();
		}
	});
})();
