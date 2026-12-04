(function () {
	'use strict';
	const editor = document.querySelector('#rp-social-editor');
	if (!editor) return;
	editor.querySelectorAll('fieldset').forEach(function (row) {
		const input = row.querySelector('.rp-peer-name');
		const peer = row.querySelector('.rp-peer');
		const results = row.querySelector('.rp-peer-results');
		let timer;
		input.addEventListener('input', function () {
			peer.value = '';
			results.replaceChildren();
			clearTimeout(timer);
			const term = input.value.trim();
			if (term.length < 2) return;
			timer = setTimeout(async function () {
				const url = new URL(editor.dataset.lookup);
				url.searchParams.set('action', 'rp_story_lookup');
				url.searchParams.set('q', term);
				try {
					const response = await fetch(url);
					if (!response.ok) return;
					const people = await response.json();
					if (input.value.trim() !== term) return;
					for (const person of people) {
						const btn = document.createElement('button');
						btn.type = 'button';
						btn.className = 'button-link';
						btn.textContent = person.label;
						btn.onclick = function () {
							input.value = person.label;
							peer.value = person.id;
							results.replaceChildren();
						};
						results.append(btn, ' ');
					}
				} catch { results.replaceChildren(); }
			}, 250);
		});
		const media = row.querySelector('.rp-evidence');
		const title = row.querySelector('.rp-media-name');
		row.querySelector('.rp-media').onclick = function () {
			const frame = wp.media({ multiple: false });
			frame.on('select', function () {
				const item = frame.state().get('selection').first().toJSON();
				media.value = item.id;
				title.textContent = item.title;
			});
			frame.open();
		};
		row.querySelector('.rp-media-clear').onclick = function () {
			media.value = '';
			title.textContent = '';
		};
	});
})();
