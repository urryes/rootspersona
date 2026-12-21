/* global rpQueueText */
(function () {
	'use strict';
	function pause(ms) {
		return new Promise(function (resolve) { setTimeout(resolve, ms); });
	}

	async function post(url, fields) {
		var body = new FormData();
		Object.keys(fields).forEach(function (key) {
			var value = fields[key];
			if (Array.isArray(value)) {
				value.forEach(function (item) { body.append(key + '[]', item); });
			} else {
				body.append(key, value);
			}
		});
		var response, json, error;
		try {
			response = await fetch(url, { method: 'POST', credentials: 'same-origin', body: body });
		} catch (network) {
			error = new Error(rpQueueText.failed);
			error.retry = true;
			throw error;
		}
		if (!response.ok) {
			error = new Error('HTTP ' + response.status);
			error.retry = [429, 500, 502, 503, 504, 524].indexOf(response.status) !== -1;
			throw error;
		}
		try {
			json = await response.json();
		} catch (invalid) {
			throw new Error(rpQueueText.failed);
		}
		if (!json || json.success !== true) {
			throw new Error(json && json.data && json.data.message || rpQueueText.failed);
		}
		return json.data;
	}

	async function run(url, nonce, batch, people, progress, report) {
		var done = 0, size = 10, retries = 0;
		while (true) {
			var slice = people.slice(done, done + size);
			var start = Date.now(), result;
			try {
				result = await post(url, {
					action: 'rootspersona_add_pages', _wpnonce: nonce, batch_id: batch,
					rp_mode: slice.length ? 'step' : 'finish', persons: slice
				});
			} catch (error) {
				if (!error.retry || retries >= 3) { throw error; }
				var seconds = 2 ** (++retries);
				size = Math.max(1, Math.floor(size / 2));
				report(error.message + ' ' + rpQueueText.retry.replace('%d', seconds));
				await pause(seconds * 1000);
				continue;
			}
			if (!slice.length) {
				if (!result || !result.finished) { throw new Error(rpQueueText.failed); }
				return;
			}
			var count = result && result.processed;
			if (!Number.isInteger(count) || count < 1 || count > slice.length) {
				throw new Error(rpQueueText.failed);
			}
			done += count;
			progress(done, result);
			if (count < slice.length || Date.now() - start > 7000) {
				size = Math.max(1, Math.floor(count / 2));
			} else if (!retries && Date.now() - start < 3000) {
				size = Math.min(20, size + 2);
			}
			retries = 0;
			await pause(500);
		}
	}
	window.rpPageQueue = { post: post, run: run };
}());
