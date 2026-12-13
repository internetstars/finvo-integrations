/**
 * Copyright since 2026 Finvo
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the GNU General Public License (GPL 2.0)
 * that is bundled with this package in the file LICENSE.
 * It is also available through the world-wide-web at this URL:
 * https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @author    Finvo <support@finvo.pl>
 * @copyright Since 2026 Finvo
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GNU General Public License (GPL 2.0)
 */

(function () {
  'use strict';

  function showFeedback(el, ok, message) {
    if (!el) {
      return;
    }
    el.hidden = false;
    el.className = 'finvo-feedback ' + (ok ? 'finvo-feedback-success' : 'finvo-feedback-error');
    el.textContent = String(message || '');
  }

  function postForm(url, params) {
    var body = new URLSearchParams();
    Object.keys(params).forEach(function (key) {
      if (params[key] !== undefined && params[key] !== null) {
        body.append(key, String(params[key]));
      }
    });

    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: body.toString()
    }).then(function (response) {
      return response.text().then(function (text) {
        var parsed = null;
        try {
          parsed = JSON.parse(text);
        } catch (err) {
          parsed = { ok: false, error: text || 'Invalid server response.' };
        }
        return parsed;
      });
    });
  }

  function initTestConnection() {
    var panel = document.getElementById('finvo-config-status-panel');
    var btn = document.getElementById('finvo-test-connection-btn');
    var feedback = document.getElementById('finvo-test-connection-feedback');
    if (!panel || !btn) {
      return;
    }

    btn.addEventListener('click', function () {
      var ajaxUrl = panel.dataset.ajaxUrl || '';
      var token = panel.dataset.ajaxToken || '';
      var apiUrlInput = document.getElementById('FINVO_API_URL');
      var apiKeyInput = document.getElementById('FINVO_API_KEY');
      var companyIdInput = document.getElementById('FINVO_COMPANY_ID');

      btn.disabled = true;
      showFeedback(feedback, true, 'Testing connection and fetching dictionaries...');

      postForm(ajaxUrl, {
        ajax: '1',
        action: 'testConnection',
        token: token,
        api_url: apiUrlInput ? apiUrlInput.value : '',
        api_key: apiKeyInput ? apiKeyInput.value : '',
        company_id: companyIdInput ? companyIdInput.value : ''
      }).then(function (res) {
        btn.disabled = false;
        if (!res || !res.ok) {
          showFeedback(feedback, false, (res && res.error) ? res.error : 'Finvo API connection error.');
          return;
        }
        var companyName = (res.company && res.company.name) ? res.company.name : 'Finvo Company';
        var tplCount = Array.isArray(res.templates) ? res.templates.length : 0;
        var bankCount = Array.isArray(res.bankAccounts) ? res.bankAccounts.length : 0;
        showFeedback(
          feedback,
          true,
          'Connected to: ' + companyName + '. Fetched templates: ' + tplCount + ', bank accounts: ' + bankCount + '. Reloading...'
        );
        window.setTimeout(function () {
          window.location.reload();
        }, 700);
      }).catch(function (err) {
        btn.disabled = false;
        showFeedback(feedback, false, err && err.message ? err.message : 'Network error.');
      });
    });
  }

  function initOrderActions() {
    var panel = document.getElementById('finvo-order-panel');
    var feedback = document.getElementById('finvo-order-feedback');
    if (!panel) {
      return;
    }

    var buttons = panel.querySelectorAll('.js-finvo-action');
    buttons.forEach(function (button) {
      button.addEventListener('click', function () {
        var ajaxUrl = panel.dataset.ajaxUrl || '';
        var token = panel.dataset.ajaxToken || '';
        var orderId = panel.dataset.orderId || '';
        var action = button.dataset.action || '';
        var kind = button.dataset.kind || '';
        var invoiceId = button.dataset.invoiceId || '';

        button.disabled = true;
        showFeedback(feedback, true, 'Processing request in Finvo...');

        postForm(ajaxUrl, {
          ajax: '1',
          action: action,
          token: token,
          id_order: orderId,
          kind: kind,
          invoice_id: invoiceId
        }).then(function (res) {
          button.disabled = false;
          if (!res || !res.ok) {
            showFeedback(feedback, false, (res && res.error) ? res.error : 'Operation failed.');
            return;
          }
          showFeedback(feedback, true, 'Operation completed successfully. Reloading...');
          window.setTimeout(function () {
            window.location.reload();
          }, 500);
        }).catch(function (err) {
          button.disabled = false;
          showFeedback(feedback, false, err && err.message ? err.message : 'Communication error.');
        });
      });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      initTestConnection();
      initOrderActions();
    });
  } else {
    initTestConnection();
    initOrderActions();
  }
})();
