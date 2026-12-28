{* Biểu đồ và danh sách model dùng nhiều. Biến: chart_title, top_title, top_link *}
<div class="aigw-grid-analytics">
    <section class="aigw-panel aigw-chart-panel">
        <div class="aigw-panel-head">
            <h2 class="aigw-panel-title">{$chart_title}</h2>
            <div class="aigw-chart-legend"><span><i class="aigw-lg-bar"></i>{$LANG->getModule('cost')}</span><span><i class="aigw-lg-line"></i>{$LANG->getModule('requests')}</span></div>
        </div>
        <div class="aigw-panel-body">{$CHART}</div>
    </section>
    <section class="aigw-panel">
        <div class="aigw-panel-head">
            <h2 class="aigw-panel-title">{$top_title}</h2>
            {if $top_link|default:''}<a href="{$top_link}" class="aigw-panel-link">{$LANG->getModule('view_detail')} {'arrow-right'|icon}</a>{/if}
        </div>
        <div class="aigw-panel-body">
            {if empty($TOP_MODELS)}
            <div class="aigw-empty-state">{'inbox'|icon}<p>{if !empty($IS_FILTERED)}{$LANG->getModule('no_logs_match')}{else}{$LANG->getModule('no_usage_yet')}{/if}</p></div>
            {else}
            <ul class="aigw-bar-list">
                {foreach from=$TOP_MODELS item=m}
                <li>
                    <div class="aigw-bar-row-top"><code>{$m.model|escape:'html'}</code><strong>{$m.charged|money}</strong></div>
                    <div class="aigw-bar-track"><span style="width: {$m.pct}%"></span></div>
                    <div class="aigw-bar-meta">{$m.requests|dnumber} {$LANG->getModule('requests')|lower} · {$m.tokens|tokens} token</div>
                </li>
                {/foreach}
            </ul>
            {/if}
        </div>
    </section>
</div>
