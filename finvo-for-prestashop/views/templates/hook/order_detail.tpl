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
<section class="box card finvo-order-detail-box">
  <div class="card-block">
    <h3 class="h3 card-title">{l s='Finvo Sales Documents' mod='finvo'}</h3>
    {if !empty($finvo_ksef_number)}
      <p class="finvo-ksef-info">
        {l s='KSeF number:' mod='finvo'}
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
