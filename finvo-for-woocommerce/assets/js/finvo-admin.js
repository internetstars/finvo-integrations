(function () {
	'use strict';

	var config = window.finvoWcAdmin || {};
	var i18n = config.i18n || {};

	function clearNode(node) {
		while (node.firstChild) {
			node.removeChild(node.firstChild);
		}
	}

	function createTextSpan(text) {
		var span = document.createElement('span');
		span.textContent = text;
		return span;
	}

	function postAjax(action, fields) {
		var params = new URLSearchParams();
		params.append('action', action);
		params.append('nonce', config.nonce || '');

		Object.keys(fields || {}).forEach(function (key) {
			var value = fields[key];
			if (value !== undefined && value !== null) {
				params.append(key, String(value));
			}
		});

		return window.fetch(config.ajaxUrl || '', {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
			},
			body: params.toString()
		}).then(function (response) {
			return response.json().catch(function () {
				return {
					success: false,
					data: {
						message: i18n.requestError || 'Request failed.'
					}
				};
			});
		});
	}

	function populateSelect(selectId, items, labelKey) {
		var select = document.getElementById(selectId);
		if (!select || !Array.isArray(items)) {
			return;
		}

		var previousValue = select.value;
		clearNode(select);

		var defaultOption = document.createElement('option');
		defaultOption.value = '';
		defaultOption.textContent = i18n.defaultOption || 'Domyslny z Finvo';
		select.appendChild(defaultOption);

		items.forEach(function (item) {
			if (!item || !item.id) {
				return;
			}
			var option = document.createElement('option');
			option.value = String(item.id);
			option.textContent = String(item[labelKey] || item.id);
			if (option.value === previousValue) {
				option.selected = true;
			}
			select.appendChild(option);
		});
	}

	function renderConnectionSuccess(box, data) {
		clearNode(box);
		box.className = 'finvo-status-box finvo-status-success';

		var headingWrap = document.createElement('div');
		var heading = document.createElement('strong');
		heading.textContent = i18n.connectionSuccess || 'Polaczenie z Finvo aktywne.';
		headingWrap.appendChild(heading);
		box.appendChild(headingWrap);

		var companyRow = document.createElement('div');
		companyRow.className = 'finvo-status-meta';
		companyRow.appendChild(
			createTextSpan((i18n.companyLabel || 'Firma:') + ' ' + (data.company_name || '-'))
		);
		if (data.company_nip) {
			companyRow.appendChild(
				createTextSpan((i18n.nipLabel || 'NIP:') + ' ' + data.company_nip)
			);
		}
		var ksefText = data.ksef_enabled
			? (i18n.ksefEnabled || 'wlaczony') + ' (' + (data.ksef_environment || 'test') + ')'
			: (i18n.ksefDisabled || 'wylaczony');
		companyRow.appendChild(
			createTextSpan((i18n.ksefLabel || 'KSeF:') + ' ' + ksefText)
		);
		box.appendChild(companyRow);

		var dictRow = document.createElement('div');
		dictRow.className = 'finvo-status-meta';
		dictRow.appendChild(
			createTextSpan((i18n.templatesLabel || 'Szablony PDF:') + ' ' + String(data.templates_count || 0))
		);
		dictRow.appendChild(
			createTextSpan((i18n.bankAccountsLabel || 'Rachunki bankowe:') + ' ' + String(data.bank_accounts_count || 0))
		);
		dictRow.appendChild(
			createTextSpan((i18n.warehousesLabel || 'Magazyny:') + ' ' + String(data.warehouses_count || 0))
		);
		box.appendChild(dictRow);
	}

	function renderConnectionMessage(box, className, message) {
		clearNode(box);
		box.className = 'finvo-status-box ' + className;
		box.textContent = message;
	}

	function bindTestConnection() {
		var button = document.getElementById('finvo-wc-test-connection');
		var statusBox = document.getElementById('finvo-wc-connection-status');
		if (!button || !statusBox) {
			return;
		}

		button.addEventListener('click', function () {
			var urlInput = document.getElementById('finvo_wc_api_url');
			var keyInput = document.getElementById('finvo_wc_api_key');
			var companyInput = document.getElementById('finvo_wc_company_id');

			button.disabled = true;
			renderConnectionMessage(
				statusBox,
				'finvo-status-loading',
				i18n.testing || 'Laczenie z Finvo API...'
			);

			postAjax('finvo_wc_test_connection', {
				api_url: urlInput ? urlInput.value.trim() : '',
				api_key: keyInput ? keyInput.value.trim() : '',
				company_id: companyInput ? companyInput.value.trim() : ''
			}).then(function (payload) {
				if (payload && payload.success && payload.data) {
					renderConnectionSuccess(statusBox, payload.data);
					populateSelect('finvo_wc_template_id', payload.data.templates, 'name');
					populateSelect('finvo_wc_bank_account_id', payload.data.bank_accounts, 'label');
				} else {
					var errorMessage = payload && payload.data && payload.data.message
						? payload.data.message
						: (i18n.connectionError || 'Nie udalo sie polaczyc z Finvo API.');
					renderConnectionMessage(statusBox, 'finvo-status-error', errorMessage);
				}
			}).catch(function () {
				renderConnectionMessage(
					statusBox,
					'finvo-status-error',
					i18n.requestError || 'Blad komunikacji z serwerem WordPress.'
				);
			}).finally(function () {
				button.disabled = false;
			});
		});
	}

	function bindMetaboxActions() {
		document.addEventListener('click', function (event) {
			var button = event.target.closest ? event.target.closest('.finvo-js-action') : null;
			if (!button || button.disabled) {
				return;
			}

			var action = button.getAttribute('data-action');
			var orderId = button.getAttribute('data-order-id');
			if (!action || !orderId) {
				return;
			}

			var confirmText = button.getAttribute('data-confirm');
			if (confirmText && !window.confirm(confirmText)) {
				return;
			}

			var metabox = button.closest('.finvo-metabox');
			var buttons = metabox ? metabox.querySelectorAll('.finvo-js-action') : [button];
			var feedback = metabox ? metabox.querySelector('.finvo-metabox-feedback') : null;

			Array.prototype.forEach.call(buttons, function (item) {
				item.disabled = true;
			});

			if (feedback) {
				feedback.className = 'finvo-metabox-feedback is-loading';
				feedback.textContent = i18n.processing || 'Przetwarzanie operacji w Finvo...';
			}

			var requestFields = {
				order_id: orderId
			};

			var kind = button.getAttribute('data-kind');
			if (kind) {
				requestFields.kind = kind;
			}

			var invoiceId = button.getAttribute('data-invoice-id');
			if (invoiceId) {
				requestFields.invoice_id = invoiceId;
			}

			postAjax(action, requestFields).then(function (payload) {
				if (payload && payload.success) {
					if (feedback) {
						feedback.className = 'finvo-metabox-feedback is-success';
						feedback.textContent = (payload.data && payload.data.message)
							? payload.data.message
							: 'OK';
					}
					window.setTimeout(function () {
						window.location.reload();
					}, 500);
					return;
				}

				var errMsg = payload && payload.data && payload.data.message
					? payload.data.message
					: (i18n.requestError || 'Blad operacji Finvo.');
				if (feedback) {
					feedback.className = 'finvo-metabox-feedback is-error';
					feedback.textContent = errMsg;
				}
				Array.prototype.forEach.call(buttons, function (item) {
					item.disabled = false;
				});
			}).catch(function () {
				if (feedback) {
					feedback.className = 'finvo-metabox-feedback is-error';
					feedback.textContent = i18n.requestError || 'Blad komunikacji z serwerem WordPress.';
				}
				Array.prototype.forEach.call(buttons, function (item) {
					item.disabled = false;
				});
			});
		});
	}

	function init() {
		bindTestConnection();
		bindMetaboxActions();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
