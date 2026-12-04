(function () {
	'use strict';
	const box = document.querySelector('.rp-question-region');
	if (!box) return;
	const stage = box.querySelector('div');
	const marker = stage.querySelector('span');
	const inputs = Array.from(box.querySelectorAll('input'));
	const select = box.parentElement.querySelector('[name="rp_question_area"]');
	let start;
	function paint() {
		const [x,y,w,h] = inputs.map(el => Number(el.value));
		marker.hidden = !(w > 0 && h > 0 && x + w <= 100.001 && y + h <= 100.001);
		Object.assign(marker.style, {left:x+'%',top:y+'%',width:w+'%',height:h+'%'});
	}
	function point(event) {
		const rect = stage.getBoundingClientRect();
		const clamp = v => Math.min(100, Math.max(0, v));
		return [clamp(100*(event.clientX - rect.left)/rect.width),clamp(100*(event.clientY - rect.top)/rect.height)];
	}
	stage.onpointerdown = e => {
		if (e.button !== 0 || !e.isPrimary) return;
		start = point(e);
		stage.setPointerCapture(e.pointerId);
	};
	stage.onpointermove = e => {
		if (!start || !stage.hasPointerCapture(e.pointerId)) return;
		const [x,y] = point(e);
		const coords = [Math.min(start[0],x),Math.min(start[1],y),Math.abs(start[0]-x),Math.abs(start[1]-y)];
		inputs.forEach((el,i) => { el.value = coords[i].toFixed(3); });
		if (select) select.value = '';
		paint();
	};
	stage.onlostpointercapture = () => { start = null; };
	inputs.forEach(el => el.oninput = () => { if (select) select.value=''; paint(); });
	if (select) select.onchange = () => { inputs.forEach(el => {el.value='';}); paint(); };
})();
