(function ($) {
	'use strict';

	function extractOptions($select) {
		var rawHtml = $select.data('attribute_html');
		var $source = rawHtml ? $('<select></select>').html(rawHtml) : $select;
		var options = [];

		$source.find('option').each(function () {
			var val = $(this).attr('value');
			if (val !== undefined && val !== '') {
				options.push({
					value: val,
					label: $.trim($(this).text())
				});
			}
		});

		return options;
	}

	function syncButtons($form) {
		$form.find('.wooevents-attr-wrap').each(function () {
			var $wrap = $(this);
			var $select = $wrap.find('select').first();
			var currentVal = $select.val() || '';
			var available = {};

			$select.find('option').each(function () {
				var v = $(this).attr('value');
				if (v !== undefined && v !== '' && !this.disabled) {
					available[v] = true;
				}
			});

			$wrap.find('.wooevents-btn').each(function () {
				var $btn = $(this);
				var val = $btn.attr('data-value');
				var isSelected = val === currentVal;
				var isAvailable = Boolean(available[val]);

				$btn.toggleClass('is-selected', isSelected);
				$btn.attr('aria-pressed', isSelected ? 'true' : 'false');
				$btn.prop('disabled', !isAvailable);
				$btn.toggleClass('is-disabled', !isAvailable);
			});
		});
	}

	function enhanceForm($form) {
		$form.find('.wooevents-attr-wrap').each(function () {
			var $wrap = $(this);
			if ($wrap.hasClass('wooevents-enhanced')) {
				return;
			}

			var $select = $wrap.find('select').first();
			if (!$select.length) {
				return;
			}

			var options = extractOptions($select);
			if (!options.length) {
				return;
			}

			var groupLabel = $wrap.attr('data-attr-label') || 'Options';
			var $group = $('<div class="wooevents-btn-group" role="group"></div>').attr('aria-label', groupLabel);

			options.forEach(function (opt) {
				var $btn = $('<button type="button" class="wooevents-btn"></button>')
					.attr('data-value', opt.value)
					.attr('aria-pressed', 'false')
					.text(opt.label);

				$btn.on('click', function () {
					if ($btn.prop('disabled')) {
						return;
					}
					var val = $btn.attr('data-value');
					var nextVal = ($select.val() === val) ? '' : val;
					$select.val(nextVal).trigger('change');
				});

				$group.append($btn);
			});

			$wrap.append($group).addClass('wooevents-enhanced');
		});

		syncButtons($form);
		window.setTimeout(function () {
			syncButtons($form);
		}, 0);

		$form.on(
			'woocommerce_update_variation_values woocommerce_variation_has_changed reset_data found_variation',
			function () {
				syncButtons($form);
			}
		);
		$form.on('change', 'select', function () {
			syncButtons($form);
		});
	}

	$(function () {
		$('.wooevents-product form.variations_form').each(function () {
			enhanceForm($(this));
		});
	});
})(jQuery);
