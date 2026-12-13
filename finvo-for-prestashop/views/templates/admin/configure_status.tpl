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
<div class="panel finvo-admin-panel" id="finvo-config-status-panel" data-ajax-url="{$finvo_ajax_url|escape:'htmlall':'UTF-8'}" data-ajax-token="{$finvo_ajax_token|escape:'htmlall':'UTF-8'}">
  <div class="panel-heading">
    <i class="icon-file-text"></i>
    {l s='Finvo API Connection Status' mod='finvo'}
  </div>
  <div class="finvo-status-grid">
    <div class="finvo-status-summary">
      {if $finvo_configured}
        <span class="label label-success">{l s='API key configured' mod='finvo'}</span>
      {else}
        <span class="label label-warning">{l s='API key configuration required' mod='finvo'}</span>
      {/if}

      {if $finvo_company}
        <div class="finvo-company-meta">
          <strong>{$finvo_company.name|default:''|escape:'htmlall':'UTF-8'}</strong>
          {if !empty($finvo_company.taxNo)}
            <span class="finvo-muted">(Tax ID: {$finvo_company.taxNo|escape:'htmlall':'UTF-8'})</span>
          {/if}
        </div>
        <div class="finvo-muted">
          {l s='PDF templates:' mod='finvo'} {$finvo_templates_count|intval}
          | {l s='Bank accounts:' mod='finvo'} {$finvo_bank_accounts_count|intval}
          {if !empty($finvo_synced_at)}
            | {l s='Last sync:' mod='finvo'} {$finvo_synced_at|escape:'htmlall':'UTF-8'}
          {/if}
        </div>
      {else}
        <div class="finvo-muted">
          {l s='Enter your API key and click the button to test the connection and fetch PDF templates and bank accounts.' mod='finvo'}
        </div>
      {/if}

      <div class="finvo-links-row">
        <a href="https://finvo.pl/integracje" target="_blank" rel="noopener noreferrer">{l s='Integration documentation' mod='finvo'}</a>
        | <a href="https://finvo.pl/regulamin" target="_blank" rel="noopener noreferrer">{l s='Terms of Service' mod='finvo'}</a>
        | <a href="https://finvo.pl/polityka-prywatnosci" target="_blank" rel="noopener noreferrer">{l s='Privacy Policy' mod='finvo'}</a>
      </div>
    </div>

    <div class="finvo-status-actions">
      <button type="button" class="btn btn-primary" id="finvo-test-connection-btn">
        <i class="icon-refresh"></i>
        {l s='Test connection and fetch dictionaries' mod='finvo'}
      </button>
    </div>
  </div>
  <div id="finvo-test-connection-feedback" class="finvo-feedback" hidden></div>
</div>
