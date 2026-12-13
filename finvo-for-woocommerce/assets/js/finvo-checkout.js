(function () {
	'use strict';

	if (window.__finvoWcCheckoutInit) {
		return;
	}
	window.__finvoWcCheckoutInit = true;

	function syncNipVisibility() {
		var config = window.finvoWcCheckout || {};
		var checkbox = document.getElementById('billing_finvo_want_invoice');
		var nipField = document.getElementById('billing_finvo_nip_field');
		var nipInput = document.getElementById('billing_finvo_nip');
		if (!checkbox || !nipField) {
			return;
		}

		var hasValue = Boolean(nipInput && nipInput.value && nipInput.value.trim() !== '');
		var visible = Boolean(checkbox.checked) || Boolean(config.nipRequired) || hasValue;
		nipField.style.display = visible ? '' : 'none';
		nipField.setAttribute('aria-hidden', visible ? 'false' : 'true');
		if (visible) {
			nipField.classList.add('finvo-nip-visible');
		} else {
			nipField.classList.remove('finvo-nip-visible');
		}
	}

	function bindEvents() {
		syncNipVisibility();

		document.addEventListener('change', function (event) {
			if (event.target && event.target.id === 'billing_finvo_want_invoice') {
				syncNipVisibility();
			}
		});

		document.addEventListener('updated_checkout', syncNipVisibility);

		if (window.MutationObserver && document.body) {
			var checkoutForm = document.querySelector('form.checkout') || document.body;
			var observer = new window.MutationObserver(function () {
				syncNipVisibility();
			});
			observer.observe(checkoutForm, {
				childList: true,
				subtree: true
			});
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', bindEvents);
	} else {
		bindEvents();
	}
})();
