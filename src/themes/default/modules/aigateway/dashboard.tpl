<div class="aigw aigw-app aigw-shell aigw-page-dashboard" id="aigw-app">
    {include file='sidebar.tpl'}
    <div class="aigw-shell-main">
        {include file='topbar.tpl'}
        <div class="aigw-shell-content">
                <div class="aigw-pagehead">
                    <div>
                        <h1>{$LANG->getModule('welcome_back', $ME.name|escape:'html')}</h1>
                        <p>{$LANG->getModule('page_dashboard_desc')}</p>
                    </div>
                    <div class="aigw-pagehead-actions">
                        <a href="{$URLS.keys}" class="btn aigw-btn-primary">{'plus'|icon} {$LANG->getModule('key_create')}</a>
                    </div>
                </div>

                {if $BILLING_MODE neq 'none' and not $CAN_SPEND}
                <div class="aigw-notice aigw-notice-warn" role="alert">
                    {'alert'|icon}
                    <div>{$LANG->getModule('balance_low_notice')} <a href="{$URLS.topup}">{$LANG->getModule('topup_now')}</a></div>
                </div>
                {/if}

                <div class="row aigw-row">
                    <div class="col-md-6 col-xl-3">
                        <div class="aigw-kpi aigw-kpi-hero">
                            <div class="aigw-kpi-top"><span>{if $BILLING_MODE eq 'none'}{$LANG->getModule('spent_total')}{else}{$LANG->getModule('balance')}{/if}</span><span class="aigw-kpi-icon">{'wallet'|icon}</span></div>
                            <div class="aigw-kpi-value">{if $BILLING_MODE eq 'none'}{$BALANCE.total_spent|money}{else}{$BALANCE.balance|money}{/if}</div>
                            <div class="aigw-kpi-sub">{$LANG->getModule('spent_month')}: {$MONTH.charged|money}</div>
                        </div>
                    </div>
                    <div class="col-md-6 col-xl-3">
                        <div class="aigw-kpi">
                            <div class="aigw-kpi-top"><span>{$LANG->getModule('stat_requests_today')}</span><span class="aigw-kpi-icon aigw-tone-1">{'send'|icon}</span></div>
                            <div class="aigw-kpi-value">{$TODAY.requests|dnumber}</div>
                            <div class="aigw-kpi-sub">{$LANG->getModule('stat_errors')}: {$TODAY.errors|dnumber} · {$TODAY.avg_ms|dnumber} ms</div>
                        </div>
                    </div>
                    <div class="col-md-6 col-xl-3">
                        <div class="aigw-kpi">
                            <div class="aigw-kpi-top"><span>{$LANG->getModule('stat_tokens_today')}</span><span class="aigw-kpi-icon aigw-tone-2">{'layers'|icon}</span></div>
                            <div class="aigw-kpi-value">{$TODAY.tokens|tokens}</div>
                            <div class="aigw-kpi-sub">{$TODAY.input_tokens|tokens} in · {$TODAY.output_tokens|tokens} out</div>
                        </div>
                    </div>
                    <div class="col-md-6 col-xl-3">
                        <div class="aigw-kpi">
                            <div class="aigw-kpi-top"><span>{$LANG->getModule('stat_cost_today')}</span><span class="aigw-kpi-icon aigw-tone-3">{'receipt'|icon}</span></div>
                            <div class="aigw-kpi-value">{$TODAY.charged|money}</div>
                            <div class="aigw-kpi-sub">{$MONTH.requests|dnumber} {$LANG->getModule('requests_this_month')}</div>
                        </div>
                    </div>
                </div>

                <div class="row aigw-row">
                    <div class="col-xl-8">
                        <div class="aigw-panel">
                            <div class="aigw-panel-head">
                                <h2>{$LANG->getModule('chart_14_days')}</h2>
                                <div class="aigw-legend"><span class="lg-bar"></span>{$LANG->getModule('cost')}<span class="lg-line"></span>{$LANG->getModule('requests')}</div>
                            </div>
                            <div class="aigw-panel-body">{$CHART}</div>
                        </div>
                    </div>
                    <div class="col-xl-4">
                        <div class="aigw-panel">
                            <div class="aigw-panel-head">
                                <h2>{$LANG->getModule('top_models_month')}</h2>
                                <a href="{$URLS.usage}" class="aigw-link">{$LANG->getModule('view_detail')} {'arrow-right'|icon}</a>
                            </div>
                            <div class="aigw-panel-body">
                                {if empty($TOP_MODELS)}
                                <div class="aigw-empty">{'inbox'|icon}<p>{$LANG->getModule('no_usage_yet')}</p></div>
                                {else}
                                <ul class="aigw-bars">
                                    {foreach from=$TOP_MODELS item=m}
                                    <li>
                                        <div class="aigw-bars-row"><code>{$m.model|escape:'html'}</code><strong>{$m.charged|money}</strong></div>
                                        <div class="aigw-bars-track"><span style="width: {$m.pct}%"></span></div>
                                        <small>{$m.requests|dnumber} {$LANG->getModule('requests')} · {$m.tokens|tokens} token</small>
                                    </li>
                                    {/foreach}
                                </ul>
                                {/if}
                            </div>
                        </div>
                    </div>
                </div>

                <div class="aigw-panel">
                    <div class="aigw-panel-head">
                        <h2>{$LANG->getModule('api_keys')} <span class="aigw-count">{$KEY_COUNT}/{$MAX_KEYS}</span></h2>
                        <a href="{$URLS.keys}" class="aigw-link">{$LANG->getModule('manage_keys')} {'arrow-right'|icon}</a>
                    </div>
                    {if empty($KEYS)}
                    <div class="aigw-panel-body">
                        <div class="aigw-empty">{'key'|icon}<p>{$LANG->getModule('no_keys')}</p><a href="{$URLS.keys}" class="btn aigw-btn-primary">{'plus'|icon} {$LANG->getModule('key_create_first')}</a></div>
                    </div>
                    {else}
                    <div class="aigw-keylist">
                        {foreach from=$KEYS item=k}
                        <div class="aigw-keylist-item">
                            <span class="aigw-keylist-icon">{'key'|icon}</span>
                            <div class="aigw-keylist-main">
                                <strong>{$k.title|escape:'html'}</strong>
                                <code>{$k.key_hint|escape:'html'}</code>
                            </div>
                            <div class="aigw-keylist-meta">
                                <span>{$k.total_cost|money}</span>
                                <small>{if $k.last_used}{$k.last_used|dtime:'d/m/Y H:i'}{else}{$LANG->getModule('never_used')}{/if}</small>
                            </div>
                            <span class="aigw-pill aigw-pill-{$k.status_class}">{if $k.expired}{$LANG->getModule('key_expired')}{else}{$LANG->getModule("key_status_`$k.status`")}{/if}</span>
                        </div>
                        {/foreach}
                    </div>
                    {/if}
                </div>

                <div class="aigw-panel">
                    <div class="aigw-panel-head"><h2>{$LANG->getModule('quickstart')}</h2><a href="{$URLS.docs}" class="aigw-link">{$LANG->getModule('nav_docs')} {'arrow-right'|icon}</a></div>
                    <div class="aigw-panel-body">{include file='quickstart.tpl'}</div>
                </div>
            </div>
        </div>
    </div>
</div>
