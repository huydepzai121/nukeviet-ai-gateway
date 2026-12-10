<div class="aigw" id="aigw-app">
    {if $IS_USER}{include file='nav.tpl'}{/if}
    <div class="aigw-hero mb-4">
        <h1 class="aigw-hero-title">{$LANG->getModule('pricing_title')}</h1>
        <p class="aigw-hero-desc">{$LANG->getModule('pricing_desc')}</p>
        <div class="aigw-hero-badges">
            <span><i class="fa-solid fa-plug-circle-check"></i> OpenAI API</span>
            <span><i class="fa-solid fa-plug-circle-check"></i> Anthropic API</span>
            <span><i class="fa-solid fa-bolt"></i> Streaming</span>
            <span><i class="fa-solid fa-screwdriver-wrench"></i> Tool calling</span>
        </div>
    </div>

    {foreach from=$GROUPS key=vendor item=rows}
    <div class="card aigw-card mb-3">
        <div class="card-header">
            <h2 class="aigw-card-title"><span class="aigw-vendor aigw-vendor-{$vendor|escape:'html'}">{$vendor|capitalize|escape:'html'}</span></h2>
            <small class="text-body-secondary">{$LANG->getModule('price_per_million_cur', $CURRENCY)}</small>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table aigw-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Model</th>
                            <th class="text-end">Input</th>
                            <th class="text-end">Output</th>
                            <th class="text-end">{$LANG->getModule('cache_write')}</th>
                            <th class="text-end">{$LANG->getModule('cache_read')}</th>
                            <th class="text-end">Context</th>
                        </tr>
                    </thead>
                    <tbody>
                        {foreach from=$rows item=m}
                        <tr>
                            <td>
                                <div class="fw-semibold">{$m.title|default:$m.model|escape:'html'}</div>
                                <code class="small">{$m.model|escape:'html'}</code>
                            </td>
                            <td class="text-end">{$m.sell_price_input|money}</td>
                            <td class="text-end">{$m.sell_price_output|money}</td>
                            <td class="text-end text-body-secondary">{if $m.price_cache_write > 0}{$m.sell_price_cache_write|money}{else}-{/if}</td>
                            <td class="text-end text-body-secondary">{if $m.price_cache_read > 0}{$m.sell_price_cache_read|money}{else}-{/if}</td>
                            <td class="text-end small">{if $m.context_window > 0}{$m.context_window|tokens}{else}-{/if}</td>
                        </tr>
                        {/foreach}
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    {foreachelse}
    <div class="aigw-empty py-5"><i class="fa-solid fa-tags"></i><p>{$LANG->getModule('no_models')}</p></div>
    {/foreach}
</div>
