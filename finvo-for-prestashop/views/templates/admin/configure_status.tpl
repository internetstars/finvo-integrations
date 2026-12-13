<div class="panel finvo-admin-panel" id="finvo-config-status-panel" data-ajax-url="{$finvo_ajax_url|escape:'htmlall':'UTF-8'}" data-ajax-token="{$finvo_ajax_token|escape:'htmlall':'UTF-8'}">
  <div class="panel-heading">
    <i class="icon-file-text"></i>
    {l s='Status polaczenia z Finvo' mod='finvo'}
  </div>
  <div class="finvo-status-grid">
    <div class="finvo-status-summary">
      {if $finvo_configured}
        <span class="label label-success">{l s='Skonfigurowano klucz API' mod='finvo'}</span>
      {else}
        <span class="label label-warning">{l s='Wymaga konfiguracji klucza API' mod='finvo'}</span>
      {/if}

      {if $finvo_company}
        <div class="finvo-company-meta">
          <strong>{$finvo_company.name|default:''|escape:'htmlall':'UTF-8'}</strong>
          {if !empty($finvo_company.taxNo)}
            <span class="finvo-muted">(NIP: {$finvo_company.taxNo|escape:'htmlall':'UTF-8'})</span>
          {/if}
        </div>
        <div class="finvo-muted">
          {l s='Szablony PDF:' mod='finvo'} {$finvo_templates_count|intval}
          | {l s='Rachunki bankowe:' mod='finvo'} {$finvo_bank_accounts_count|intval}
          {if !empty($finvo_synced_at)}
            | {l s='Ostatnia synchronizacja:' mod='finvo'} {$finvo_synced_at|escape:'htmlall':'UTF-8'}
          {/if}
        </div>
      {else}
        <div class="finvo-muted">
          {l s='Wpisz klucz API i kliknij przycisk obok, aby sprawdzic polaczenie oraz pobrac szablony PDF i rachunki bankowe.' mod='finvo'}
        </div>
      {/if}

      <div class="finvo-links-row">
        <a href="https://finvo.pl/integracje" target="_blank" rel="noopener noreferrer">{l s='Dokumentacja integracji' mod='finvo'}</a>
        | <a href="https://finvo.pl/regulamin" target="_blank" rel="noopener noreferrer">{l s='Regulamin' mod='finvo'}</a>
        | <a href="https://finvo.pl/polityka-prywatnosci" target="_blank" rel="noopener noreferrer">{l s='Polityka prywatnosci' mod='finvo'}</a>
      </div>
    </div>

    <div class="finvo-status-actions">
      <button type="button" class="btn btn-primary" id="finvo-test-connection-btn">
        <i class="icon-refresh"></i>
        {l s='Testuj polaczenie i pobierz slowniki' mod='finvo'}
      </button>
    </div>
  </div>
  <div id="finvo-test-connection-feedback" class="finvo-feedback" hidden></div>
</div>
