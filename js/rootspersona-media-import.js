/**
 * Tools → Upload photos: pick (or drop) the photo folder, send only the files the
 * family tree refers to, one at a time, and report what was placed.
 */
(function () {
	'use strict';

	var cfg = window.rootspersonaPhotos;
	if (!cfg) {
		return;
	}
	var drop = document.getElementById('rp-photos-drop');
	var folderInput = document.getElementById('rp-photos-folder');
	var filesInput = document.getElementById('rp-photos-files');
	var replaceBox = document.getElementById('rp-photos-replace');
	var progress = document.getElementById('rp-photos-progress');
	var bar = progress ? progress.querySelector('.rp-photos__bar span') : null;
	var status = progress ? progress.querySelector('.rp-photos__status') : null;
	var result = document.getElementById('rp-photos-result');
	var busy = false;

	function fmt(s) {
		var args = Array.prototype.slice.call(arguments, 1);
		var n = 0;
		return s.replace(/%(\d+\$)?d/g, function (m, pos) {
			var i = pos ? parseInt(pos, 10) - 1 : n++;
			return String(args[i]);
		});
	}

	function key(name) {
		var k = String(name || '');
		if (k.normalize) {
			k = k.normalize('NFC');
		}
		return k.toLowerCase();
	}

	// Same rules as Rootspersona_Media_Import::loose().
	function loose(name) {
		return key(name).replace(/ё/g, 'е').replace(/\[\d+\](?=\.[^.]+$)/, '').replace(/[\s\-_()\[\]]+/g, '');
	}

	// Loose key => name in the tree, when only one name has it.
	var looseMap = {};
	Object.keys(cfg.keys).forEach(function (k) {
		var l = loose(k);
		looseMap[l] = Object.prototype.hasOwnProperty.call(looseMap, l) ? null : k;
	});

	function el(tag, text) {
		var e = document.createElement(tag);
		if (text !== undefined) {
			e.textContent = text;
		}
		return e;
	}

	function list(title, items, open) {
		if (!items.length) {
			return null;
		}
		var d = el('details');
		if (open) {
			d.open = true;
		}
		d.appendChild(el('summary', title));
		var ul = el('ul');
		items.forEach(function (t) {
			ul.appendChild(el('li', t));
		});
		d.appendChild(ul);
		return d;
	}

	/* Files of a dropped folder (subfolders included). */
	function readEntry(entry) {
		return new Promise(function (resolve) {
			if (entry.isFile) {
				entry.file(function (f) {
					resolve([f]);
				}, function () {
					resolve([]);
				});
				return;
			}
			if (!entry.isDirectory) {
				resolve([]);
				return;
			}
			var reader = entry.createReader();
			var all = [];
			(function more() {
				reader.readEntries(function (entries) {
					if (!entries.length) {
						Promise.all(all).then(function (lists) {
							resolve([].concat.apply([], lists));
						});
						return;
					}
					entries.forEach(function (e) {
						all.push(readEntry(e));
					});
					more();
				}, function () {
					resolve([]);
				});
			})();
		});
	}

	function start(files) {
		if (busy) {
			return;
		}
		var queue = [];
		var seen = {};
		var skipped = 0;
		Array.prototype.forEach.call(files, function (f) {
			var k = key(f.name);
			if (!Object.prototype.hasOwnProperty.call(cfg.keys, k) && looseMap[loose(f.name)]) {
				k = looseMap[loose(f.name)];
			}
			if (!Object.prototype.hasOwnProperty.call(cfg.keys, k) || seen[k]) {
				return;
			}
			seen[k] = true;
			if (cfg.keys[k]) {
				skipped++;
				return;
			}
			queue.push({ file: f, key: k });
		});
		result.textContent = '';
		var missing = [];
		Object.keys(cfg.keys).forEach(function (k) {
			if (!cfg.keys[k] && !seen[k]) {
				missing.push(cfg.names[k] || k);
			}
		});
		if (!queue.length && !skipped) {
			result.appendChild(el('p', cfg.i18n.nothing));
			return;
		}
		busy = true;
		progress.hidden = false;
		var placed = 0;
		var people = {};
		var failed = [];
		var notes = [];
		var i = 0;

		function next() {
			if (i >= queue.length) {
				finish();
				return;
			}
			var item = queue[i];
			status.textContent = fmt(cfg.i18n.progress, i + 1, queue.length);
			bar.style.width = Math.round((i / queue.length) * 100) + '%';
			var body = new FormData();
			body.append('action', cfg.action);
			body.append('nonce', cfg.nonce);
			body.append('batch_id', cfg.batch);
			body.append('key', item.key);
			body.append('replace', replaceBox && replaceBox.checked ? '1' : '');
			body.append('file', item.file, item.file.name);
			fetch(cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' })
				.then(function (r) {
					return r.json();
				})
				.then(function (r) {
					if (r && r.success) {
						placed++;
						cfg.keys[item.key] = 1;
						(r.data.people || []).forEach(function (p) {
							people[p] = true;
						});
						notes = notes.concat(r.data.notes || []);
					} else {
						failed.push(item.file.name + ' — ' + (r && r.data && r.data.message ? r.data.message : '?'));
					}
					i++;
					next();
				})
				.catch(function () {
					failed.push(item.file.name + ' — ' + cfg.i18n.network);
					busy = false;
					finish();
				});
		}

		function finish() {
			busy = false;
			bar.style.width = '100%';
			status.textContent = cfg.i18n.done;
			result.textContent = '';
			result.appendChild(el('p', fmt(cfg.i18n.placed, placed) + ' ' + fmt(cfg.i18n.pages, Object.keys(people).length) + (skipped ? ' ' + fmt(cfg.i18n.skipped, skipped) : '')));
			[
				list(cfg.i18n.failed, failed, true),
				list(cfg.i18n.notes, notes, false),
				list(fmt(cfg.i18n.missing, missing.length), missing, false)
			].forEach(function (d) {
				if (d) {
					result.appendChild(d);
				}
			});
		}

		next();
	}

	if (folderInput) {
		folderInput.addEventListener('change', function () {
			start(folderInput.files);
			folderInput.value = '';
		});
	}
	if (filesInput) {
		filesInput.addEventListener('change', function () {
			start(filesInput.files);
			filesInput.value = '';
		});
	}
	if (drop) {
		['dragenter', 'dragover'].forEach(function (t) {
			drop.addEventListener(t, function (e) {
				e.preventDefault();
				drop.classList.add('is-over');
			});
		});
		['dragleave', 'drop'].forEach(function (t) {
			drop.addEventListener(t, function () {
				drop.classList.remove('is-over');
			});
		});
		drop.addEventListener('drop', function (e) {
			e.preventDefault();
			var items = e.dataTransfer && e.dataTransfer.items;
			if (items && items.length && items[0].webkitGetAsEntry) {
				var entries = [];
				for (var n = 0; n < items.length; n++) {
					var en = items[n].webkitGetAsEntry();
					if (en) {
						entries.push(readEntry(en));
					}
				}
				Promise.all(entries).then(function (lists) {
					start([].concat.apply([], lists));
				});
			} else if (e.dataTransfer) {
				start(e.dataTransfer.files);
			}
		});
	}
})();
