(function () {
	'use strict';
	function removeDuplicates() {
		var seen = Object.create(null);
		var anchorUsed = false;
		Array.prototype.forEach.call(document.querySelectorAll('.rp-suggest[data-rp-suggest-page]'), function (section) {
			var key = JSON.stringify([section.getAttribute('data-rp-suggest-page'), section.getAttribute('data-rp-suggest-batch'), section.getAttribute('data-rp-suggest-person')]);
			if (seen[key]) {
				section.parentNode.removeChild(section);
				return;
			}
			seen[key] = true;
			if (anchorUsed) { section.removeAttribute('id'); }
			anchorUsed = true;
		});
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', removeDuplicates);
	} else {
		removeDuplicates();
	}
}());
