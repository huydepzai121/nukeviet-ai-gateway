<div class="aigw aigw-app aigw-shell" id="aigw-app">
    {include file='sidebar.tpl'}
    <div class="aigw-shell-main">
        {include file='topbar.tpl'}
        <div class="aigw-shell-content">
                <div class="aigw-pagehead">
                    <div>
                        <h1>{$LANG->getModule('pricing_title')}</h1>
                        <p>{$LANG->getModule('pricing_desc')}</p>
                    </div>
                </div>
                <div class="aigw-chips mb-3">
                    <span class="aigw-chip">{'check'|icon} OpenAI API</span>
                    <span class="aigw-chip">{'check'|icon} Anthropic API</span>
                    <span class="aigw-chip">{'stream'|icon} Streaming</span>
                    <span class="aigw-chip">{'settings'|icon} Tool calling</span>
                </div>
                <div class="aigw-toolbar">
                    <div class="aigw-search">
                        {'search'|icon}
                        <input type="search" class="form-control" id="aigw-model-search" placeholder="{$LANG->getModule('models_search_ph')}" aria-label="{$LANG->getModule('models_search_ph')}">
                    </div>
                    <div class="aigw-toolbar-note">{'info'|icon} {$LANG->getModule('price_per_million_cur', $CURRENCY)}</div>
                </div>

                {if $COMBOS}
                <div class="aigw-panel aigw-model-group" data-vendor="combo">
                    <div class="aigw-panel-head">
                        <h2><span class="aigw-vendor">Combo</span> <span class="aigw-count">{$COMBOS|count}</span></h2>
                    </div>
                    <div class="table-responsive">
                        <table class="table aigw-table align-middle mb-0">
                            <tbody>
                                {foreach from=$COMBOS item=c}
                                <tr data-model-row="{$c.name|lower|escape:'html'} {$c.title|lower|escape:'html'}">
                                    <td>
                                        <div class="aigw-cell-title">{$c.title|default:$c.name|escape:'html'}</div>
                                        <button type="button" class="aigw-modelid" data-copy-text="{$c.name|escape:'html'}" title="{$LANG->getModule('copy')}"><code>{$c.name|escape:'html'}</code> {'copy'|icon}</button>
                                    </td>
                                    <td class="aigw-cell-muted">{if $c.strategy eq 'fusion'}{$LANG->getModule('combo_price_fusion')}{else}{$LANG->getModule('combo_price')}{/if}</td>
                                </tr>
                                {/foreach}
                            </tbody>
                        </table>
                    </div>
                </div>
                {/if}
                {foreach from=$GROUPS key=vendor item=rows}
                <div class="aigw-panel aigw-model-group" data-vendor="{$vendor|escape:'html'}">
                    <div class="aigw-panel-head">
                        <h2><span class="aigw-vendor aigw-vendor-{$vendor|escape:'html'}">{$vendor|capitalize|escape:'html'}</span> <span class="aigw-count">{$rows|count}</span></h2>
                    </div>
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
                                <tr data-model-row="{$m.model|lower|escape:'html'} {$m.title|lower|escape:'html'}">
                                    <td>
                                        <div class="aigw-cell-title">{$m.title|default:$m.model|escape:'html'}</div>
                                        <button type="button" class="aigw-modelid" data-copy-text="{$m.model|escape:'html'}" title="{$LANG->getModule('copy')}"><code>{$m.model|escape:'html'}</code> {'copy'|icon}</button>
                                    </td>
                                    <td class="text-end aigw-cell-title">{$m.sell_price_input|money}</td>
                                    <td class="text-end aigw-cell-title">{$m.sell_price_output|money}</td>
                                    <td class="text-end aigw-cell-muted">{if $m.price_cache_write > 0}{$m.sell_price_cache_write|money}{else}-{/if}</td>
                                    <td class="text-end aigw-cell-muted">{if $m.price_cache_read > 0}{$m.sell_price_cache_read|money}{else}-{/if}</td>
                                    <td class="text-end aigw-cell-muted">{if $m.context_window > 0}{$m.context_window|tokens}{else}-{/if}</td>
                                </tr>
                                {/foreach}
                            </tbody>
                        </table>
                    </div>
                </div>
                {/foreach}
                {foreach from=$MEDIA key=kind item=rows}
                <div class="aigw-panel aigw-model-group" data-vendor="{$kind}">
                    <div class="aigw-panel-head">
                        <h2><span class="aigw-vendor">{$LANG->getModule("kind_`$kind`")}</span> <span class="aigw-count">{$rows|count}</span></h2>
                    </div>
                    <div class="table-responsive">
                        <table class="table aigw-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Model</th>
                                    <th class="text-end">{$LANG->getModule('price_each')} {$LANG->getModule("unit_`$kind`")}</th>
                                    <th class="text-end">{if $kind eq 'tts'}{$LANG->getModule('price_chars')}{else}Input{/if}</th>
                                    {if $kind neq 'tts'}<th class="text-end">Output</th>{/if}
                                </tr>
                            </thead>
                            <tbody>
                                {foreach from=$rows item=m}
                                <tr data-model-row="{$m.model|lower|escape:'html'} {$m.title|lower|escape:'html'}">
                                    <td>
                                        <div class="aigw-cell-title">{$m.title|default:$m.model|escape:'html'}</div>
                                        <button type="button" class="aigw-modelid" data-copy-text="{$m.model|escape:'html'}" title="{$LANG->getModule('copy')}"><code>{$m.model|escape:'html'}</code> {'copy'|icon}</button>
                                    </td>
                                    <td class="text-end aigw-cell-title">{if $m.price_unit > 0}{$m.sell_price_unit|money}{else}-{/if}</td>
                                    <td class="text-end aigw-cell-muted">{if $m.price_input > 0}{$m.sell_price_input|money}{else}-{/if}</td>
                                    {if $kind neq 'tts'}<td class="text-end aigw-cell-muted">{if $m.price_output > 0}{$m.sell_price_output|money}{else}-{/if}</td>{/if}
                                </tr>
                                {/foreach}
                            </tbody>
                        </table>
                    </div>
                </div>
                {/foreach}
                {if !$GROUPS and !$MEDIA}
                <div class="aigw-panel"><div class="aigw-panel-body"><div class="aigw-empty aigw-empty-lg">{'tag'|icon}<p>{$LANG->getModule('no_models')}</p></div></div></div>
                {/if}
                <div class="aigw-empty d-none" id="aigw-model-empty">{'search'|icon}<p>{$LANG->getModule('models_no_match')}</p></div>
            </div>
        </div>
    </div>
