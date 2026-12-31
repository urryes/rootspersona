((wp, labels) => {
    const el = wp.element.createElement;
    wp.blocks.registerBlockType('rootspersona/recent', {
        apiVersion: 3, title: labels.title, icon: 'clock', category: 'widgets',
        attributes: { count: { type: 'number', default: 10 } },
        edit: ({attributes, setAttributes}) => el('div', wp.blockEditor.useBlockProps(),
            el('strong', null, labels.title),
            el(wp.components.RangeControl, {label: labels.count, min: 1, max: 30,
                value: attributes.count, onChange: count => setAttributes({count})})),
        save: () => null
    });
})(window.wp, window.rpRecentLabels);
