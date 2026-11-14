(function (wp) {
	'use strict';
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var controls = wp.components;
	var ServerSideRender = wp.serverSideRender.default || wp.serverSideRender;

	wp.blocks.registerBlockType('rootspersona/book-link', {
		apiVersion: window.rootspersonaBookBlock.apiVersion,
		title: __('Family book', 'rootspersona'),
		description: __('A link to the printable family book.', 'rootspersona'),
		icon: 'book',
		category: 'widgets',
		keywords: ['RootsPersona', 'GEDCOM'],
		attributes: {
			batch: { type: 'integer', default: 1 },
			root: { type: 'string', default: '' },
			type: { type: 'string', default: 'desc', enum: ['desc', 'anc'] },
			gen: { type: 'integer', default: 10 },
			text: { type: 'string', default: '' }
		},
		supports: { html: false },
		edit: function (props) {
			var a = props.attributes;
			var settings = [
				el(controls.TextControl, {
					key: 'batch', label: __('Tree (Batch Id)', 'rootspersona'),
					type: 'number', min: 1, value: a.batch,
					onChange: function (v) { props.setAttributes({ batch: Math.max(1, parseInt(v, 10) || 1) }); }
				}),
				el(controls.TextControl, {
					key: 'root', label: __('Person', 'rootspersona'), value: a.root,
					help: __('The number of the person in the tree, as on the edit screen or in the GEDCOM file (for example I13).', 'rootspersona'),
					onChange: function (v) { props.setAttributes({ root: v }); }
				}),
				el(controls.SelectControl, {
					key: 'type', label: __('Whom the book is about', 'rootspersona'), value: a.type,
					options: [
						{ label: __('Descendants of the person (children, grandchildren …)', 'rootspersona'), value: 'desc' },
						{ label: __('Ancestors of the person (parents, grandparents …)', 'rootspersona'), value: 'anc' }
					],
					onChange: function (v) { props.setAttributes({ type: v }); }
				}),
				el(controls.RangeControl, {
					key: 'gen', label: __('Generations', 'rootspersona'), min: 1, max: 30, value: a.gen,
					onChange: function (v) { props.setAttributes({ gen: v }); }
				}),
				el(controls.TextControl, {
					key: 'text', label: __('Link text', 'rootspersona'), value: a.text,
					placeholder: __('Family book for printing', 'rootspersona'),
					onChange: function (v) { props.setAttributes({ text: v }); }
				})
			];
			return el('div', wp.blockEditor.useBlockProps(),
				el(wp.blockEditor.InspectorControls, null,
					el(controls.PanelBody, { title: __('Family book', 'rootspersona') }, settings)),
				a.root.replace(/[^A-Za-z0-9_-]/g, '') ?
					el('div', { onClick: function (event) { event.preventDefault(); } },
						el(ServerSideRender, { block: 'rootspersona/book-link', attributes: a })) :
					el(controls.Placeholder, { icon: 'book', label: __('Family book', 'rootspersona') }, settings)
			);
		},
		save: function () { return null; }
	});
})(window.wp);
