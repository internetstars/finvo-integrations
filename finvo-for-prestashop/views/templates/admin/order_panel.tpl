{*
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
 *}
<div class="card panel finvo-admin-panel" id="finvo-order-panel"
  data-order-id="{$finvo_order_id|intval}"
  data-ajax-url="{$finvo_ajax_url|escape:'htmlall':'UTF-8'}"
  data-ajax-token="{$finvo_ajax_token|escape:'htmlall':'UTF-8'}">
  <div class="card-header panel-heading">
    <h3 class="card-header-title">
      <i class="icon-file-text"></i>
      {l s='Finvo - Invoices & KSeF' mod='finvo'}
    </h3>
  </div>
  <div class="card-body panel-body">
    {if !$finvo_configured}
      <div class="alert alert-warning">
        {l s='The Finvo module is not configured.' mod='finvo'}
        <a href="{$finvo_settings_url|escape:'htmlall':'UTF-8'}">{l s='Go to settings' mod='finvo'}</a>
      </div>
    {else}
      {if $finvo_doc && !empty($finvo_doc.last_error)}
        <div class="alert alert-danger" id="finvo-order-last-error">
          {$finvo_doc.last_error|escape:'htmlall':'UTF-8'}
        </div>
      {/if}

      <div class="finvo-order-grid">
        <div class="finvo-order-block">
          <div class="finvo-block-label">{l s='Sales document' mod='finvo'}</div>
          {if $finvo_doc && !empty($finvo_doc.invoice_id)}
            <div class="finvo-doc-row">
              <strong>{$finvo_doc.invoice_number|default:$finvo_doc.invoice_id|escape:'htmlall':'UTF-8'}</strong>
              <span class="badge badge-info label label-info">{$finvo_doc.invoice_kind|default:'VAT'|escape:'htmlall':'UTF-8'}</span>
            </div>
            <div class="finvo-btn-row">
              <a class="btn btn-default btn-outline-secondary btn-sm" href="{$finvo_pdf_url|escape:'htmlall':'UTF-8'}&invoice_id={$finvo_doc.invoice_id|escape:'url'}" target="_blank" rel="noopener noreferrer">
                {l s='Download PDF' mod='finvo'}
              </a>
              <button type="button" class="btn btn-default btn-outline-secondary btn-sm js-finvo-action" data-action="sendEmail" data-invoice-id="{$finvo_doc.invoice_id|escape:'htmlall':'UTF-8'}">
                {l s='Send e-mail' mod='finvo'}
              </button>
              {if !empty($finvo_doc.ksef_number)}
                <button type="button" class="btn btn-default btn-outline-secondary btn-sm js-finvo-action" data-action="refreshKsef" data-invoice-id="{$finvo_doc.invoice_id|escape:'htmlall':'UTF-8'}">
                  {l s='Refresh KSeF status' mod='finvo'}
                </button>
              {else}
                <button type="button" class="btn btn-primary btn-sm js-finvo-action" data-action="sendKsef" data-invoice-id="{$finvo_doc.invoice_id|escape:'htmlall':'UTF-8'}">
                  {l s='Send to KSeF' mod='finvo'}
                </button>
              {/if}
            </div>
            <div class="finvo-ksef-row">
              <span class="finvo-muted">{l s='KSeF:' mod='finvo'}</span>
              {if !empty($finvo_doc.ksef_number)}
                <span class="badge badge-success label label-success">{$finvo_doc.ksef_number|escape:'htmlall':'UTF-8'}</span>
              {elseif !empty($finvo_doc.ksef_status)}
                <span class="badge badge-info label label-info">{$finvo_doc.ksef_status|escape:'htmlall':'UTF-8'}</span>
              {else}
                <span class="finvo-muted">{l s='Not sent' mod='finvo'}</span>
              {/if}
            </div>
          {else}
            <div class="finvo-muted">{l s='No final document issued yet.' mod='finvo'}</div>
            <div class="finvo-btn-row">
              <button type="button" class="btn btn-primary btn-sm js-finvo-action" data-action="issueInvoice" data-kind="{$finvo_default_kind|escape:'htmlall':'UTF-8'}">
                {l s='Issue VAT invoice' mod='finvo'}
              </button>
              <button type="button" class="btn btn-default btn-outline-secondary btn-sm js-finvo-action" data-action="issueInvoice" data-kind="RECEIPT">
                {l s='Issue receipt' mod='finvo'}
              </button>
            </div>
          {/if}
        </div>

        <div class="finvo-order-block">
          <div class="finvo-block-label">{l s='Proforma' mod='finvo'}</div>
          {if $finvo_doc && !empty($finvo_doc.proforma_id)}
            <div class="finvo-doc-row">
              <strong>{$finvo_doc.proforma_number|default:$finvo_doc.proforma_id|escape:'htmlall':'UTF-8'}</strong>
              <span class="badge badge-secondary label label-default">PROFORMA</span>
            </div>
            <div class="finvo-btn-row">
              <a class="btn btn-default btn-outline-secondary btn-sm" href="{$finvo_pdf_url|escape:'htmlall':'UTF-8'}&invoice_id={$finvo_doc.proforma_id|escape:'url'}" target="_blank" rel="noopener noreferrer">
                {l s='Download Proforma PDF' mod='finvo'}
              </a>
            </div>
          {else}
            <div class="finvo-muted">{l s='No Proforma issued.' mod='finvo'}</div>
            <div class="finvo-btn-row">
              <button type="button" class="btn btn-default btn-outline-secondary btn-sm js-finvo-action" data-action="issueInvoice" data-kind="PROFORMA">
                {l s='Issue Proforma' mod='finvo'}
              </button>
            </div>
          {/if}
        </div>
      </div>

      {if $finvo_corrections|@count > 0}
        <div class="finvo-corrections-box">
          <div class="finvo-block-label">{l s='Credit notes / Corrections' mod='finvo'}</div>
          <ul class="finvo-corrections-list">
            {foreach from=$finvo_corrections item=corr}
              <li>
                <strong>{$corr.number|default:$corr.correctionId|escape:'htmlall':'UTF-8'}</strong>
                {if !empty($corr.correctionId)}
                  <a class="btn btn-default btn-outline-secondary btn-xs" href="{$finvo_pdf_url|escape:'htmlall':'UTF-8'}&invoice_id={$corr.correctionId|escape:'url'}" target="_blank" rel="noopener noreferrer">
                    {l s='PDF' mod='finvo'}
                  </a>
                {/if}
              </li>
            {/foreach}
          </ul>
        </div>
      {/if}

      <div id="finvo-order-feedback" class="finvo-feedback" hidden></div>
    {/if}
  </div>
</div>
