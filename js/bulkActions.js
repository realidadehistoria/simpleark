/**
 * Journal-scoped bulk ARK controls for the Simple ARK settings modal.
 */
(function($) {
	'use strict';

	var namespace = '.simpleArkBulkActions';
	var pendingButton = null;
	var returnFocus = null;

	function getForm() {
		return $('#simpleArkBulkActionsForm');
	}

	function setBusy($form, busy) {
		$form.find('[data-simpleark-bulk-action], [data-simpleark-confirm-accept], [data-simpleark-confirm-cancel]')
			.prop('disabled', !!busy);
		$form.attr('aria-busy', busy ? 'true' : 'false');
	}

	function showStatus($form, message, success) {
		var $status = $form.find('.simplearkpubid_bulk_status');
		$status
			.removeClass('is-success is-error')
			.addClass(success ? 'is-success' : 'is-error')
			.text(message || '')
			.prop('hidden', false);
	}

	function closeDialog($form) {
		$form.find('.simplearkpubid_confirm_overlay').prop('hidden', true);
		pendingButton = null;
		if (returnFocus && returnFocus.focus) {
			returnFocus.focus();
		}
		returnFocus = null;
	}

	function openDialog($form, button) {
		var $button = $(button);
		var $overlay = $form.find('.simplearkpubid_confirm_overlay');
		pendingButton = button;
		returnFocus = button;
		$form.find('#simpleArkConfirmTitle').text($button.attr('data-confirm-title') || '');
		$form.find('#simpleArkConfirmMessage').text($button.attr('data-confirm-message') || '');
		$form.find('[data-simpleark-confirm-accept]').text($.trim($button.text()));
		$overlay.prop('hidden', false);
		$form.find('[data-simpleark-confirm-cancel]').trigger('focus');
	}

	function responseMessage(response, fallback) {
		if (!response) return fallback;
		if (response.content && typeof response.content === 'object' && response.content.message) {
			return response.content.message;
		}
		if (typeof response.content === 'string' && response.content) {
			return response.content;
		}
		return fallback;
	}

	function updateCounters(response) {
		if (!response || !response.content || typeof response.content !== 'object') return;
		if (typeof response.content.arkAlphaCounter !== 'undefined') {
			$('#arkAlphaCounter').val(response.content.arkAlphaCounter);
		}
		if (typeof response.content.arkNumCounter !== 'undefined') {
			$('#arkNumCounter').val(response.content.arkNumCounter);
		}
	}

	function runAction($form, button) {
		var $button = $(button);
		var url = $button.attr('data-url');
		if (!url) return;

		setBusy($form, true);
		showStatus($form, $form.attr('data-working') || '', true);

		$.ajax({
			url: url,
			type: 'POST',
			dataType: 'json',
			data: $form.serialize()
		}).done(function(response) {
			var success = !!(response && (response.status === true || response.status === 1 || response.status === '1'));
			showStatus(
				$form,
				responseMessage(response, $form.attr('data-request-failed') || ''),
				success
			);
			if (success) updateCounters(response);
		}).fail(function(xhr) {
			var response = xhr && xhr.responseJSON ? xhr.responseJSON : null;
			showStatus(
				$form,
				responseMessage(response, $form.attr('data-request-failed') || ''),
				false
			);
		}).always(function() {
			setBusy($form, false);
		});
	}

	$(document)
		.off('submit' + namespace, '#simpleArkBulkActionsForm')
		.on('submit' + namespace, '#simpleArkBulkActionsForm', function(event) {
			event.preventDefault();
		})
		.off('click' + namespace, '#simpleArkBulkActionsForm [data-simpleark-bulk-action]')
		.on('click' + namespace, '#simpleArkBulkActionsForm [data-simpleark-bulk-action]', function() {
			var $form = getForm();
			if (!$(this).attr('data-confirm-message')) {
				runAction($form, this);
				return;
			}
			openDialog($form, this);
		})
		.off('click' + namespace, '#simpleArkBulkActionsForm [data-simpleark-confirm-cancel]')
		.on('click' + namespace, '#simpleArkBulkActionsForm [data-simpleark-confirm-cancel]', function() {
			closeDialog(getForm());
		})
		.off('click' + namespace, '#simpleArkBulkActionsForm [data-simpleark-confirm-accept]')
		.on('click' + namespace, '#simpleArkBulkActionsForm [data-simpleark-confirm-accept]', function() {
			var $form = getForm();
			var button = pendingButton;
			closeDialog($form);
			if (button) runAction($form, button);
		})
		.off('click' + namespace, '#simpleArkBulkActionsForm .simplearkpubid_confirm_overlay')
		.on('click' + namespace, '#simpleArkBulkActionsForm .simplearkpubid_confirm_overlay', function(event) {
			if (event.target === this) closeDialog(getForm());
		})
		.off('keydown' + namespace)
		.on('keydown' + namespace, function(event) {
			if (event.key === 'Escape' && pendingButton) closeDialog(getForm());
		});

}(jQuery));
