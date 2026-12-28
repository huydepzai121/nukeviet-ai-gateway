{extends file='shell.tpl'}
{block name=content}
<div class="aigw-page-head">
    <div class="aigw-page-head-main">
        <h1 class="aigw-page-title">{$LANG->getModule('welcome_back', $ME.name|escape:'html')}</h1>
        <p class="aigw-page-desc">{$LANG->getModule('page_dashboard_desc')}</p>
    </div>
    <div class="aigw-page-head-actions"><a href="{$URLS.keys}#aigw-create-key" class="aigw-btn aigw-btn-primary">{'plus'|icon} {$LANG->getModule('key_create')}</a></div>
</div>

{if $BILLING_MODE neq 'none' and not $CAN_SPEND}
<div class="aigw-notice aigw-notice-warn" role="alert">
    {'alert'|icon}
    <div>{$LANG->getModule('balance_low_notice')} <a href="{$URLS.topup}">{$LANG->getModule('topup_now')}</a></div>
</div>
{/if}

<div class="aigw-kpi-grid">
    <div class="aigw-kpi-card {if $BILLING_MODE neq 'none' and not $CAN_SPEND}is-warn{else}is-hero{/if}">
        <div class="aigw-kpi-top"><span>{if $BILLING_MODE eq 'none'}{$LANG->getModule('spent_total')}{else}{$LANG->getModule('balance')}{/if}</span>{'wallet'|icon}</div>
        {capture assign=kpi}{if $BILLING_MODE eq 'none'}{$BALANCE.total_spent|money}{else}{$BALANCE.balance|money}{/if}{/capture}<div class="aigw-kpi-value{if $kpi|count_characters:true > 11} is-long{/if}">{$kpi}</div>
        <div class="aigw-kpi-sub">{$LANG->getModule('spent_month')}: <span class="aigw-nowrap">{$MONTH.charged|money}</span></div>
    </div>
    <div class="aigw-kpi-card">
        <div class="aigw-kpi-top"><span>{$LANG->getModule('stat_requests_today')}</span></div>
        <div class="aigw-kpi-value">{$TODAY.requests|dnumber}</div>
        <div class="aigw-kpi-sub">{$LANG->getModule('stat_errors')}: {$TODAY.errors|dnumber} · {$TODAY.avg_ms|dnumber} ms</div>
    </div>
    <div class="aigw-kpi-card">
        <div class="aigw-kpi-top"><span>{$LANG->getModule('stat_tokens_today')}</span></div>
        <div class="aigw-kpi-value">{$TODAY.tokens|tokens}</div>
        <div class="aigw-kpi-sub">{$TODAY.input_tokens|tokens} in · {$TODAY.output_tokens|tokens} out</div>
    </div>
    <div class="aigw-kpi-card">
        <div class="aigw-kpi-top"><span>{$LANG->getModule('stat_cost_today')}</span></div>
        {capture assign=kpi}{$TODAY.charged|money}{/capture}<div class="aigw-kpi-value{if $kpi|count_characters:true > 11} is-long{/if}">{$kpi}</div>
        <div class="aigw-kpi-sub">{$MONTH.requests|dnumber} {$LANG->getModule('requests_this_month')}</div>
    </div>
</div>

{include file='chart_panel.tpl' chart_title=$LANG->getModule('chart_14_days') top_title=$LANG->getModule('top_models_month') top_link=$URLS.usage}

<section class="aigw-panel">
    <div class="aigw-panel-head">
        <h2 class="aigw-panel-title">{$LANG->getModule('api_keys')} <span class="aigw-panel-count">{$KEY_COUNT}/{$MAX_KEYS}</span></h2>
        <a href="{$URLS.keys}" class="aigw-panel-link">{$LANG->getModule('manage_keys')} {'arrow-right'|icon}</a>
    </div>
    {if empty($KEYS)}
    <div class="aigw-panel-body">
        <div class="aigw-empty-state">{'key'|icon}<p>{$LANG->getModule('no_keys')}</p><a href="{$URLS.keys}#aigw-create-key" class="aigw-btn aigw-btn-primary">{'plus'|icon} {$LANG->getModule('key_create_first')}</a></div>
    </div>
    {else}
    {foreach from=$KEYS item=k}
    <div class="aigw-dash-key-row">
        <div class="aigw-dash-key-main"><strong>{$k.title|escape:'html':'UTF-8':false}</strong><code>{$k.key_hint|escape:'html'}</code></div>
        <div class="aigw-dash-key-meta"><strong>{$k.total_cost|money}</strong><small>{if $k.last_used}{$k.last_used|dtime:'d/m/Y H:i'}{else}{$LANG->getModule('never_used')}{/if}</small></div>
        {include file='key_status.tpl'}
    </div>
    {/foreach}
    {/if}
</section>

{include file='quickstart_panel.tpl'}
{/block}
