{extends file='shell.tpl'}
{block name=content}
{function name=aigw_price v=0 sub=false}{if $v > 0}<span class="{if $sub}aigw-m-val-sub{else}aigw-m-val{/if}">{$v|money}</span>{elseif $sub}<span class="aigw-m-val-sub">-</span>{else}<span class="aigw-m-missing">{$LANG->getModule('lp_no_price')}</span>{/if}{/function}
{function name=aigw_model_id id=''}<button type="button" class="aigw-m-id-btn" data-copy-text="{$id|escape:'html'}" data-copy-failed="{$LANG->getModule('lp_copy_failed')}" title="{$LANG->getModule('lp_copy_model')}"><span>{$id|escape:'html'}</span>{'copy'|icon}</button>{/function}
<div class="aigw-page-head">
    <div class="aigw-page-head-main">
        <h1 class="aigw-page-title">{$LANG->getModule('pricing_title')}</h1>
        <p class="aigw-page-desc">{$LANG->getModule('pricing_desc')}</p>
    </div>
    <div class="aigw-page-head-actions">
        {if $IS_USER}
        <a href="{$URLS.keys}" class="aigw-btn aigw-btn-secondary">{$LANG->getModule('models_manage_keys')}</a>
        {else}
        <a href="{if $CAN_REGISTER}{$URLS.register}{else}{$URLS.login}{/if}" class="aigw-btn aigw-btn-primary">{$LANG->getModule('models_create_key')} {'arrow-right'|icon}</a>
        {/if}
    </div>
</div>

<div class="aigw-models-spec-strip">
    <div class="aigw-models-spec-items">
        {foreach from=['OpenAI API', 'Anthropic API', 'Streaming', 'Tool calling'] item=spec}
        <span>{'check'|icon} {$spec}</span>
        {/foreach}
    </div>
    <span>{$LANG->getModule('price_per_million_cur', $CURRENCY)}</span>
</div>

{if $MODEL_COUNT}
<div class="aigw-models-toolbar">
    <div class="aigw-search-box">
        {'search'|icon}
        <input type="search" class="aigw-input" id="aigw-model-search" placeholder="{$LANG->getModule('models_search_ph')}" aria-label="{$LANG->getModule('models_search_ph')}" autocomplete="off">
    </div>
    <div class="aigw-filter-pills" role="group" aria-label="{$LANG->getModule('models_filter_vendor')}">
        <button type="button" class="aigw-filter-pill" data-model-vendor="" aria-pressed="true"><span>{$LANG->getModule('all')}</span><span class="cnt">{$MODEL_COUNT}</span></button>
        {foreach from=$VENDORS key=code item=v}
        <button type="button" class="aigw-filter-pill" data-model-vendor="{$code|escape:'html'}" aria-pressed="false"><span>{$v.name|escape:'html'}</span><span class="cnt">{$v.count}</span></button>
        {/foreach}
    </div>
</div>
{/if}

{if $COMBOS}
<section class="aigw-panel" data-model-group="combo">
    <div class="aigw-panel-head"><h2 class="aigw-panel-title"><span class="aigw-vendor-dot aigw-v-combo"></span><span>{$LANG->getModule('models_combo')}</span><span class="aigw-panel-count">{$COMBOS|count}</span></h2></div>
    {foreach from=$COMBOS item=c}
    <div class="aigw-combo-row" data-model-row="combo {$c.name|lower|escape:'html'} {$c.title|lower|escape:'html'}" data-vendor="">
        <div>
            <div class="aigw-m-name">{$c.title|default:$c.name|escape:'html'}</div>
            {aigw_model_id id=$c.name}
        </div>
        <div class="aigw-combo-note">{if $c.strategy eq 'fusion'}{$LANG->getModule('combo_price_fusion')}{else}{$LANG->getModule('combo_price')}{/if}</div>
    </div>
    {/foreach}
</section>
{/if}

{foreach from=$GROUPS key=vendor item=rows}
<section class="aigw-panel" data-model-group>
    <div class="aigw-panel-head"><h2 class="aigw-panel-title"><span class="aigw-vendor-dot aigw-v-{$VENDORS[$vendor].dot}"></span><span>{$VENDORS[$vendor].name|escape:'html'}</span><span class="aigw-panel-count">{$rows|count}</span></h2></div>
    <div class="aigw-m-head"><span>Model</span><span class="r">Input</span><span class="r">Output</span><span class="r">{$LANG->getModule('cache_write')}</span><span class="r">{$LANG->getModule('cache_read')}</span><span class="r">Context</span></div>
    {foreach from=$rows item=m}
    <div class="aigw-m-row" data-model-row="{$m.model|lower|escape:'html'} {$m.title|lower|escape:'html'} {$VENDORS[$vendor].name|lower|escape:'html'}" data-vendor="{$vendor|escape:'html'}">
        <div class="aigw-m-info">
            <div class="aigw-m-title-line"><span class="aigw-m-name">{$m.title|default:$m.model|escape:'html'}</span>{if $m.context_window > 0}<span class="aigw-m-ctx-mobile">{$m.context_window|tokens}</span>{/if}</div>
            {aigw_model_id id=$m.model}
        </div>
        <div class="aigw-m-metrics">
            <div class="aigw-m-primary-prices">
                <div class="aigw-m-cell"><span class="aigw-m-lbl">Input / 1M</span>{aigw_price v=$m.sell_price_input}</div>
                <div class="aigw-m-cell"><span class="aigw-m-lbl">Output / 1M</span>{aigw_price v=$m.sell_price_output}</div>
            </div>
            <div class="aigw-m-secondary-prices">
                <div class="aigw-m-cell"><span class="aigw-m-lbl">{$LANG->getModule('cache_write')}</span>{aigw_price v=$m.sell_price_cache_write sub=true}</div>
                <div class="aigw-m-cell"><span class="aigw-m-lbl">{$LANG->getModule('cache_read')}</span>{aigw_price v=$m.sell_price_cache_read sub=true}</div>
            </div>
            <div class="aigw-m-cell aigw-m-cell-ctx-desktop"><span class="aigw-m-val-sub">{if $m.context_window > 0}{$m.context_window|tokens}{else}-{/if}</span></div>
        </div>
    </div>
    {/foreach}
</section>
{/foreach}

{foreach from=$MEDIA key=kind item=rows}
{capture assign=unit_label}{$LANG->getModule('price_each')} {$LANG->getModule("unit_`$kind`")}{/capture}
{capture assign=input_label}{if $kind eq 'tts'}{$LANG->getModule('price_chars')}{else}Input / 1M{/if}{/capture}
<section class="aigw-panel aigw-m-media" data-model-group>
    <div class="aigw-panel-head"><h2 class="aigw-panel-title"><span class="aigw-vendor-dot aigw-v-other"></span><span>{$LANG->getModule("kind_`$kind`")}</span><span class="aigw-panel-count">{$rows|count}</span></h2></div>
    <div class="aigw-m-head"><span>Model</span><span class="r">{$unit_label}</span><span class="r">{$input_label}</span><span class="r">{if $kind neq 'tts'}Output / 1M{/if}</span></div>
    {foreach from=$rows item=m}
    <div class="aigw-m-row" data-model-row="{$m.model|lower|escape:'html'} {$m.title|lower|escape:'html'} {$VENDORS[$m.vendor].name|lower|escape:'html'}" data-vendor="{$m.vendor|escape:'html'}">
        <div class="aigw-m-info">
            <div class="aigw-m-title-line"><span class="aigw-m-name">{$m.title|default:$m.model|escape:'html'}</span></div>
            {aigw_model_id id=$m.model}
        </div>
        <div class="aigw-m-metrics">
            <div class="aigw-m-primary-prices">
                <div class="aigw-m-cell"><span class="aigw-m-lbl">{$unit_label}</span>{if $m.price_unit > 0 or ($m.price_input <= 0 and $m.price_output <= 0)}{aigw_price v=$m.sell_price_unit}{else}{aigw_price v=0 sub=true}{/if}</div>
            </div>
            <div class="aigw-m-secondary-prices">
                <div class="aigw-m-cell"><span class="aigw-m-lbl">{$input_label}</span>{aigw_price v=$m.sell_price_input sub=true}</div>
                <div class="aigw-m-cell">{if $kind neq 'tts'}<span class="aigw-m-lbl">Output / 1M</span>{aigw_price v=$m.sell_price_output sub=true}{/if}</div>
            </div>
        </div>
    </div>
    {/foreach}
</section>
{/foreach}

{if not $MODEL_COUNT}
<div class="aigw-panel"><div class="aigw-panel-body"><div class="aigw-empty-state">
    {'inbox'|icon}
    <h3>{$LANG->getModule('no_models')}</h3>
    <p>{$LANG->getModule('no_models_desc')}</p>
    <a href="{$URLS.docs}" class="aigw-btn aigw-btn-secondary">{$LANG->getModule('models_see_docs')}</a>
</div></div></div>
{else}
<div class="aigw-panel" id="aigw-model-empty" role="status" hidden><div class="aigw-panel-body"><div class="aigw-empty-state">
    {'search'|icon}
    <h3>{$LANG->getModule('models_no_match')}</h3>
    <p>{$LANG->getModule('models_no_match_desc')}</p>
    <button type="button" class="aigw-btn aigw-btn-secondary" data-model-reset>{$LANG->getModule('models_reset')}</button>
</div></div></div>
{/if}
{/block}
