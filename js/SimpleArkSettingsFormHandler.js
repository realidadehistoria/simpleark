/**
 * @file plugins/pubIds/simplearkpubid/js/SimpleArkSettingsFormHandler.js
 *
 * Minimal handler to submit the settings form via AJAX.
 */
(function($) {
	$.pkp.plugins.pubIds.simplearkpubid = $.pkp.plugins.pubIds.simplearkpubid || { js: {} };

	$.pkp.plugins.pubIds.simplearkpubid.js.SimpleArkSettingsFormHandler = function($form, options) {
		this.parent($form, options);
	};
	$.pkp.classes.Helper.inherits(
		$.pkp.plugins.pubIds.simplearkpubid.js.SimpleArkSettingsFormHandler,
		$.pkp.controllers.form.AjaxFormHandler
	);


	// Both panels remain in the native OPS settings modal. Each original form
	// keeps its own submit handler; tab changes never submit or discard data.
	function selectSettingsTab($tab) {
		var $tabs = $tab.closest('.simplearkpubid_settings_tabs');
		if (!$tabs.length) return;
		var selectedPanel = $tab.attr('aria-controls');
		$tabs.find('[role="tab"]').each(function() {
			var active = this === $tab[0];
			$(this).attr('aria-selected', active ? 'true' : 'false')
				.attr('tabindex', active ? '0' : '-1')
				.toggleClass('pkp_button_primary', active);
		});
		$tabs.find('[role="tabpanel"]').each(function() {
			$(this).prop('hidden', this.id !== selectedPanel);
		});
		$tabs.find('#simpleArkSettingsForm').prop('hidden', selectedPanel === 'simpleArkAdvancedPanel');
	}

	$(document)
		.off('click.simpleArkSettingsTabs', '.simplearkpubid_settings_tabs [role="tab"]')
		.on('click.simpleArkSettingsTabs', '.simplearkpubid_settings_tabs [role="tab"]', function() {
			selectSettingsTab($(this));
		})
		.off('keydown.simpleArkSettingsTabs', '.simplearkpubid_settings_tabs [role="tab"]')
		.on('keydown.simpleArkSettingsTabs', '.simplearkpubid_settings_tabs [role="tab"]', function(event) {
			var keys = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];
			if (keys.indexOf(event.key) === -1) return;
			var $items = $(this).closest('[role="tablist"]').find('[role="tab"]');
			var index = $items.index(this);
			if (event.key === 'ArrowRight') index = (index + 1) % $items.length;
			if (event.key === 'ArrowLeft') index = (index - 1 + $items.length) % $items.length;
			if (event.key === 'Home') index = 0;
			if (event.key === 'End') index = $items.length - 1;
			event.preventDefault();
			$items.eq(index).trigger('focus').trigger('click');
		});

}(jQuery));
