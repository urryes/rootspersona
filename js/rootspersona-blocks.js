(function (wp, cfg) {
	'use strict';
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var c = wp.components;
	var definitions = {
		chart: { title: __('Tree chart', 'rootspersona'), icon: 'networking', description: __('The uploaded or automatically drawn chart of the family tree.', 'rootspersona') },
		hub: { title: __('Family tree overview', 'rootspersona'), icon: 'groups', description: __('People, surnames, places and remembrance days on one page.', 'rootspersona') },
		search: { title: __('Family tree search', 'rootspersona'), icon: 'search', description: __('Search people and site posts with instant suggestions.', 'rootspersona') },
		kinship: { title: __('Relationship calculator', 'rootspersona'), icon: 'randomize', description: __('Choose two people and find out how they are related.', 'rootspersona') }
	};

	function Preview(props) {
		var state = wp.element.useState('');
		var src = state[0], setSrc = state[1];
		var attributes = JSON.stringify(props.attributes);
		wp.element.useEffect(function () {
			var timer = window.setTimeout(function () {
				var url = new URL(cfg.previewUrl, window.location.href);
				url.searchParams.set('action', 'rootspersona_block_preview');
				url.searchParams.set('_wpnonce', cfg.nonce);
				url.searchParams.set('block', props.name);
				url.searchParams.set('attributes', attributes);
				url.searchParams.set('revision', props.revision);
				setSrc(url.toString());
			}, 300);
			return function () { window.clearTimeout(timer); };
		}, [props.name, attributes, props.revision]);
		return src ? el('iframe', {
			title: props.title, src: src,
			style: { width: '100%', height: props.name === 'search' ? '280px' : '480px', border: '1px solid #ddd', display: 'block' }
		}) : el(c.Spinner);
	}

	Object.keys(definitions).forEach(function (name) {
		var definition = definitions[name];
		wp.blocks.registerBlockType('rootspersona/' + name, {
			apiVersion: cfg.apiVersion, title: definition.title, description: definition.description,
			icon: definition.icon, category: 'widgets', keywords: ['RootsPersona', 'GEDCOM'],
			attributes: cfg.attributes[name], supports: { html: false, align: ['wide', 'full'] },
			edit: function (props) {
				var a = props.attributes;
				var revisionState = wp.element.useState(0);
				var settings = [];
				function field(key, component, options) {
					settings.push(el(component, Object.assign({ key: key, value: a[key], onChange: function (value) {
						var update = {}; update[key] = value; props.setAttributes(update);
					} }, options)));
				}
				if (name !== 'search') {
					field('batch', c.TextControl, {
						label: __('Tree (Batch Id)', 'rootspersona'), type: 'number', min: name === 'hub' ? 0 : 1,
						help: name === 'hub' ? __('Use 0 to include all trees.', 'rootspersona') : __('The tree number shown on the GEDCOM upload screen.', 'rootspersona'),
						onChange: function (value) { props.setAttributes({ batch: Math.max(name === 'hub' ? 0 : 1, parseInt(value, 10) || 0) }); }
					});
				}
				if (name === 'chart') {
					field('type', c.SelectControl, { label: __('Chart source', 'rootspersona'), options: [
						{ label: __('Uploaded chart (or drawn chart if none uploaded)', 'rootspersona'), value: '' },
						{ label: __('Chart drawn by RootsPersona', 'rootspersona'), value: 'drawn' }
					] });
					field('height', c.TextControl, { label: __('Chart height', 'rootspersona'), help: __('For example 600px or 80vh.', 'rootspersona') });
					field('width', c.SelectControl, { label: __('Chart width', 'rootspersona'), options: [
						{ label: __('Fit the block', 'rootspersona'), value: 'column' },
						{ label: __('Extend beyond the text column', 'rootspersona'), value: 'wide' }
					] });
				}
				if (name === 'hub') {
					field('title', c.TextControl, { label: __('Title', 'rootspersona'), help: __('Leave empty for the default title.', 'rootspersona') });
				}
				if (name === 'search') {
					field('placeholder', c.TextControl, { label: __('Search field hint', 'rootspersona'), placeholder: __('Search people and the site…', 'rootspersona') });
					field('results', c.TextControl, { label: __('Search results page URL', 'rootspersona'), help: __('Leave empty to find the existing results page automatically.', 'rootspersona') });
				}
				return el('div', wp.blockEditor.useBlockProps(),
					el(wp.blockEditor.InspectorControls, null, el(c.PanelBody, { title: definition.title }, settings)),
					el('div', { style: { display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: '8px', gap: '8px' } },
						el('strong', null, definition.title),
						el(c.Button, { variant: 'secondary', onClick: function () { revisionState[1](revisionState[0] + 1); } }, __('Refresh preview', 'rootspersona'))),
					el(Preview, { name: name, title: definition.title, attributes: a, revision: revisionState[0] }),
					el('p', { style: { fontSize: '12px', color: '#555' } }, __('Preview uses your access to the tree. Visitors may see fewer people.', 'rootspersona'))
				);
			},
			save: function () { return null; }
		});
	});
})(window.wp, window.rootspersonaBlocks);
