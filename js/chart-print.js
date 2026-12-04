(function () {
	'use strict';
	const svg = document.querySelector('main svg');
	const button = document.getElementById('print');
	button.onclick = () => window.print();
	document.querySelector('form').oninput = () => { button.disabled = true; };
	const cards = new Map();
	const families = new Map();
	for (const node of svg.querySelectorAll('[data-card]')) {
		const position = node.transform.baseVal.getItem(0).matrix;
		const rect = node.querySelector('rect');
		cards.set(node.dataset.card, {node, x: position.e, y: position.f, w: rect.width.baseVal.value, h: rect.height.baseVal.value});
	}
	for (const node of svg.querySelectorAll('[data-parents]')) {
		const key = ids => JSON.parse(ids).map(String);
		const family = {node, parents: key(node.dataset.parents), children: key(node.dataset.children)};
		for (const id of new Set(family.parents.concat(family.children))) {
			if (!families.has(id)) families.set(id, []);
			families.get(id).push(family);
		}
	}
	function redraw(family) {
		const parents = family.parents.map(id => cards.get(id));
		const children = family.children.map(id => cards.get(id));
		const center = card => ({x:card.x + card.w / 2, y:card.y + card.h / 2});
		const first = center(parents[0]);
		const last = center(parents[parents.length - 1]);
		const x = (first.x + last.x) / 2;
		const y = (first.y + last.y) / 2;
		let d = 'M' + first.x + ' ' + first.y + ' L' + last.x + ' ' + last.y;
		for (const child of children) {
			const end = center(child);
			const bus = (end.y + y) / 2;
			d += ' M' + x + ' ' + y + ' V' + bus + ' H' + end.x + ' V' + end.y;
		}
		const path = document.createElementNS(svg.namespaceURI, 'path');
		path.setAttribute('d', d);
		family.node.replaceChildren(path);
	}
	function move(id, x, y) {
		const card = cards.get(id);
		const bounds = svg.viewBox.baseVal;
		card.x = Math.min(Math.max(0, x), bounds.width - card.w);
		card.y = Math.min(Math.max(0, y), bounds.height - card.h);
		card.node.setAttribute('transform', 'translate(' + card.x + ' ' + card.y + ')');
		(families.get(id) || []).forEach(redraw);
	}
	function point(event) {
		return new DOMPoint(event.clientX, event.clientY).matrixTransform(svg.getScreenCTM().inverse());
	}
	for (const [id, card] of cards) {
		let offset = null;
		card.node.onpointerdown = event => {
			if (event.button !== 0 || !event.isPrimary) return;
			const p = point(event);
			offset = {x:p.x - card.x, y:p.y - card.y};
			card.node.setPointerCapture(event.pointerId);
		};
		card.node.onpointermove = event => {
			if (!offset || !card.node.hasPointerCapture(event.pointerId)) return;
			const p = point(event);
			move(id, p.x - offset.x, p.y - offset.y);
		};
		card.node.onlostpointercapture = () => { offset = null; };
		card.node.onkeydown = event => {
			const steps = {ArrowLeft:[-4,0],ArrowRight:[4,0],ArrowUp:[0,-4],ArrowDown:[0,4]};
			const step = steps[event.key];
			if (!step) return;
			event.preventDefault();
			move(id, card.x + step[0], card.y + step[1]);
		};
	}
})();
