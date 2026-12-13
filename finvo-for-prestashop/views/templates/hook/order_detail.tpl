<section class="box card finvo-order-detail-box">
  <div class="card-block">
    <h3 class="h3 card-title">{l s='Dokumenty sprzedazy Finvo' mod='finvo'}</h3>
    {if !empty($finvo_ksef_number)}
      <p class="finvo-ksef-info">
        {l s='Numer KSeF:' mod='finvo'}
        <strong>{$finvo_ksef_number|escape:'htmlall':'UTF-8'}</strong>
      </p>
    {/if}
    <ul class="list-unstyled finvo-customer-docs">
      {foreach from=$finvo_documents item=doc}
        <li class="finvo-customer-doc-item">
          <a class="btn btn-secondary btn-sm" href="{$doc.url|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener noreferrer">
            {$doc.label|escape:'htmlall':'UTF-8'} (PDF)
          </a>
        </li>
      {/foreach}
    </ul>
  </div>
</section>
