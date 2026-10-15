/**
 * RootsPersona settings page: colour pickers (WordPress Iris), template colour sets with a
 * live preview, classic-only rows, and background images from the Media Library.
 * Expects rootspersonaSettings = { presets: { slug: { key: '#hex' } }, chooseImage, useImage }.
 */
(function ($) {
	'use strict';

	var cfg = window.rootspersonaSettings || { presets: {} };
	var applyingPreset = false;

	function preview() {
		return document.getElementById('rp-colors-preview');
	}

	function setPreviewVar(name, value) {
		var el = preview();
		if (!el || !name) {
			return;
		}
		if (value) {
			el.style.setProperty(name, value);
		} else {
			el.style.removeProperty(name);
		}
	}

	function refreshPreview() {
		$('.rp-tpl-color').each(function () {
			setPreviewVar($(this).data('var'), $(this).val());
		});
	}

	function markCustom() {
		if (applyingPreset) {
			return;
		}
		var $preset = $('#rp_tpl_color_preset');
		if ($preset.val() !== 'custom') {
			$preset.val('custom');
		}
	}

	function applyPreset(slug) {
		var colors = cfg.presets[slug];
		if (slug === 'custom' || !colors) {
			return;
		}
		applyingPreset = true;
		$('.rp-tpl-color').each(function () {
			var key = $(this).data('key');
			var value = colors[key] || '';
			if (value) {
				$(this).wpColorPicker('color', value);
			} else {
				$(this).val('');
				$(this).closest('.wp-picker-container').find('.wp-color-result').css('background-color', '');
			}
		});
		applyingPreset = false;
		refreshPreview();
		toggleColourInputs();
	}

	function toggleColourInputs() {
		var theme = $('#rp_tpl_color_preset').val() === 'theme';
		$('.rp-colors-grid').toggleClass('is-disabled', theme);
	}

	function toggleClassicRows() {
		var tpl = $('#rootspersona_plugin_persona_template').val();
		var classic = !tpl || tpl === 'classic';
		$('.rp-classic-only').toggle(classic);
		$('.rp-template-colors').toggle(!classic);
	}

	// Tabs: every section stays in the one form, only its visibility changes.
	var TAB_KEY = 'rootspersonaSettingsTab';

	function showTab(slug) {
		var $tabs = $('.rp-tabs .nav-tab');
		if (!$tabs.filter('[data-tab="' + slug + '"]').length) {
			slug = $tabs.first().data('tab');
		}
		$tabs.removeClass('nav-tab-active').removeAttr('aria-current');
		$tabs.filter('[data-tab="' + slug + '"]').addClass('nav-tab-active').attr('aria-current', 'page');
		$('.rp-tab-panel').attr('hidden', true);
		$('#rp-tab-' + slug).removeAttr('hidden');
		try {
			window.sessionStorage.setItem(TAB_KEY, slug);
		} catch (e) {}
	}

	function initialTab() {
		var hash = (window.location.hash || '').replace('#rp-tab-', '');
		if (hash) {
			return hash;
		}
		try {
			return window.sessionStorage.getItem(TAB_KEY) || '';
		} catch (e) {
			return '';
		}
	}

	$(function () {
		if ($('.rp-tabs').length) {
			$('.rp-settings').addClass('has-tabs');
			$('.rp-tabs').on('click', '.nav-tab', function (e) {
				e.preventDefault();
				showTab($(this).data('tab'));
			});
			showTab(initialTab());
		}

		$('.rp-color-field').each(function () {
			var $input = $(this);
			$input.wpColorPicker({
				change: function (event, ui) {
					if ($input.hasClass('rp-tpl-color')) {
						setPreviewVar($input.data('var'), ui.color.toString());
						markCustom();
					}
				},
				clear: function () {
					if ($input.hasClass('rp-tpl-color')) {
						setPreviewVar($input.data('var'), '');
						markCustom();
					}
				}
			});
		});

		$('#rp_tpl_color_preset').on('change', function () {
			applyPreset($(this).val());
			toggleColourInputs();
		});
		$('#rootspersona_plugin_persona_template').on('change', toggleClassicRows);

		refreshPreview();
		toggleColourInputs();
		toggleClassicRows();

		// Background images from the Media Library.
		$(document).on('click', '.rp-media-pick', function (e) {
			e.preventDefault();
			if (typeof wp === 'undefined' || !wp.media) {
				return;
			}
			var $target = $('#' + $(this).data('target'));
			var frame = wp.media({
				title: cfg.chooseImage || 'Choose image',
				button: { text: cfg.useImage || 'Use this image' },
				library: { type: 'image' },
				multiple: false
			});
			frame.on('select', function () {
				var att = frame.state().get('selection').first().toJSON();
				$target.val(att.url).trigger('change');
			});
			frame.open();
		});
		$(document).on('click', '.rp-media-clear', function (e) {
			e.preventDefault();
			$('#' + $(this).data('target')).val('').trigger('change');
		});
	});
})(jQuery);
