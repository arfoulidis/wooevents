(function () {
	'use strict';

	if (!window.wc || !window.wc.wcBlocksRegistry || !window.wc.wcSettings || !window.wp || !window.wp.element) {
		return;
	}

	var settings = window.wc.wcSettings.getSetting('wooevents_test_data', {});
	var createElement = window.wp.element.createElement;
	var decodeEntities = (window.wp.htmlEntities && window.wp.htmlEntities.decodeEntities)
		? window.wp.htmlEntities.decodeEntities
		: function (s) { return s; };

	var title = decodeEntities(settings.title || 'WooEvents Test Payment (Admins Only)');
	var description = decodeEntities(settings.description || '');

	var Content = function () {
		return createElement('p', { style: { margin: '0' } }, description);
	};

	window.wc.wcBlocksRegistry.registerPaymentMethod({
		name: 'wooevents_test',
		label: createElement('span', null, title),
		content: createElement(Content),
		edit: createElement(Content),
		canMakePayment: function () {
			return true;
		},
		ariaLabel: title,
		supports: {
			features: settings.supports || ['products']
		}
	});
})();
