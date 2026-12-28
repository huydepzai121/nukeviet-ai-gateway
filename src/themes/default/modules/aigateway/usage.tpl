{extends file='shell.tpl'}
{block name=content}
<div class="aigw-page-head">
    <div class="aigw-page-head-main">
        <h1 class="aigw-page-title">{$LANG->getModule('nav_usage')}</h1>
        <p class="aigw-page-desc">{$LANG->getModule('page_usage_desc')}</p>
    </div>
</div>

<div class="aigw-kpi-grid">
    <div class="aigw-kpi-card">
        <div class="aigw-kpi-top"><span>{$LANG->getModule('requests')}</span></div>
        <div class="aigw-kpi-value">{$NUM_ITEMS|dnumber}</div>
        <div class="aigw-kpi-sub">{$PERIOD_LABEL}</div>
    </div>
    <div class="aigw-kpi-card">
        <div class="aigw-kpi-top"><span>{$LANG->getModule('input_tokens')}</span></div>
        <div class="aigw-kpi-value">{$TOTALS.inp|tokens}</div>
        <div class="aigw-kpi-sub">cache {$TOTALS.cr|tokens} / {$TOTALS.cw|tokens}</div>
    </div>
    <div class="aigw-kpi-card">
        <div class="aigw-kpi-top"><span>{$LANG->getModule('output_tokens')}</span></div>
        <div class="aigw-kpi-value">{$TOTALS.outp|tokens}</div>
        <div class="aigw-kpi-sub">token</div>
    </div>
    <div class="aigw-kpi-card is-hero">
        <div class="aigw-kpi-top"><span>{$LANG->getModule('cost')}</span></div>
        {capture assign=kpi}{$TOTALS.charged|money}{/capture}<div class="aigw-kpi-value{if $kpi|count_characters:true > 11} is-long{/if}">{$kpi}</div>
        <div class="aigw-kpi-sub">{$LANG->getModule('in_period')}</div>
    </div>
</div>

{include file='chart_panel.tpl' chart_title=$LANG->getModule('chart_30_days') top_title=$LANG->getModule('top_models')}

<section class="aigw-panel">
    <div class="aigw-panel-head"><h2 class="aigw-panel-title">{$LANG->getModule('filter_log')}</h2></div>
    <div class="aigw-panel-body">
        <form method="get" action="{$FORM_ACTION}" class="aigw-filter-grid">
            {if $FORM_HIDDEN}
            <input type="hidden" name="{$smarty.const.NV_LANG_VARIABLE}" value="{$smarty.const.NV_LANG_DATA}">
            <input type="hidden" name="{$smarty.const.NV_NAME_VARIABLE}" value="{$MODULE_NAME}">
            <input type="hidden" name="{$smarty.const.NV_OP_VARIABLE}" value="{$OP}">
            {/if}
            <div class="aigw-field">
                <label class="aigw-field-label" for="f-from">{$LANG->getModule('from_date')}</label>
                <input type="date" class="aigw-input" id="f-from" name="from" value="{$FILTER.from}">
            </div>
            <div class="aigw-field">
                <label class="aigw-field-label" for="f-to">{$LANG->getModule('to_date')}</label>
                <input type="date" class="aigw-input" id="f-to" name="to" value="{$FILTER.to}">
            </div>
            <div class="aigw-field">
                <label class="aigw-field-label" for="f-key">{$LANG->getModule('key')}</label>
                <select class="aigw-select" id="f-key" name="key">
                    <option value="0">{$LANG->getModule('all')}</option>
                    {foreach from=$KEYS item=k}
                    <option value="{$k.id}"{if $FILTER.key eq $k.id} selected{/if}>{$k.title|escape:'html':'UTF-8':false}</option>
                    {/foreach}
                </select>
            </div>
            <div class="aigw-field">
                <label class="aigw-field-label" for="f-model">Model</label>
                <select class="aigw-select" id="f-model" name="model">
                    <option value="">{$LANG->getModule('all')}</option>
                    {foreach from=$MODELS item=m}
                    <option value="{$m|escape:'html'}"{if $FILTER.model eq $m} selected{/if}>{$m|escape:'html'}</option>
                    {/foreach}
                </select>
            </div>
            <div class="aigw-field">
                <label class="aigw-field-label" for="f-status">{$LANG->getModule('status')}</label>
                <select class="aigw-select" id="f-status" name="status">
                    <option value="">{$LANG->getModule('all')}</option>
                    <option value="ok"{if $FILTER.status eq 'ok'} selected{/if}>{$LANG->getModule('status_ok')}</option>
                    <option value="error"{if $FILTER.status eq 'error'} selected{/if}>{$LANG->getModule('status_error')}</option>
                </select>
            </div>
            <button type="submit" class="aigw-btn aigw-btn-primary">{'search'|icon} {$LANG->getModule('filter')}</button>
        </form>
    </div>
</section>

<section class="aigw-panel">
    <div class="aigw-panel-head"><h2 class="aigw-panel-title">{$LANG->getModule('request_log')} <span class="aigw-panel-count">{$NUM_ITEMS|dnumber}</span></h2></div>
    {if empty($LOGS)}
    <div class="aigw-panel-body"><div class="aigw-empty-state">{'inbox'|icon}<p>{if $IS_FILTERED}{$LANG->getModule('no_logs_match')}{else}{$LANG->getModule('no_logs')}{/if}</p></div></div>
    {else}
    <div class="aigw-u-head"><span>{$LANG->getModule('time')}</span><span>Model</span><span>{$LANG->getModule('key')}</span><span class="r">Input</span><span class="r">Output</span><span class="r">Cache R/W</span><span class="r">{$LANG->getModule('duration')}</span><span class="r">{$LANG->getModule('cost')}</span></div>
    {foreach from=$LOGS item=l}
    <div class="aigw-u-row">
        <div class="aigw-u-time">{$l.add_time|dtime:'d/m H:i:s'}</div>
        <div class="aigw-u-model">
            <code>{$l.model|escape:'html'}</code>
            <div class="aigw-u-tags">
                <span class="aigw-u-tag">{$l.endpoint|escape:'html'}</span>
                {if $l.is_stream}<span class="aigw-u-tag">stream</span>{/if}
                {if $l.status_code >= 400}<span class="aigw-u-tag aigw-u-tag-err" title="{$l.error|escape:'html'}">{$l.status_code}</span>{else}<span class="aigw-u-tag aigw-u-tag-ok">{$l.status_code}</span>{/if}
            </div>
        </div>
        <div class="aigw-u-key">{$l.key_title|default:'-'|escape:'html':'UTF-8':false}</div>
        <div class="aigw-u-stats">
            <div><span class="aigw-u-lbl">Input</span>{$l.input_tokens|dnumber}</div>
            <div><span class="aigw-u-lbl">Output</span>{$l.output_tokens|dnumber}{if $l.units > 0}<small>{$LANG->getModule('units_n', $l.units|floatval)}</small>{/if}</div>
            <div><span class="aigw-u-lbl">Cache R/W</span>{$l.cache_read_tokens|dnumber}/<wbr>{$l.cache_write_tokens|dnumber}</div>
            <div><span class="aigw-u-lbl">{$LANG->getModule('duration')}</span>{$l.duration_ms|dnumber} ms{if $l.ttft_ms > 0}<small>TTFT {$l.ttft_ms|dnumber} ms</small>{/if}</div>
        </div>
        <div class="aigw-u-cost">{$l.charged|money}</div>
    </div>
    {/foreach}
    {/if}
    {if not empty($GENERATE_PAGE)}
    <div class="aigw-panel-foot"><span class="aigw-pager-note">{$LANG->getModule('page_of', $PAGE, $NUM_PAGES)}</span><nav class="aigw-pager" aria-label="{$LANG->getModule('request_log')}">{$GENERATE_PAGE}</nav></div>
    {/if}
</section>
{/block}
