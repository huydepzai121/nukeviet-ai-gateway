<div class="aigw aigw-app aigw-shell" id="aigw-app">
    {include file='sidebar.tpl'}
    <div class="aigw-shell-main">
        {include file='topbar.tpl'}
        <div class="aigw-shell-content">
                <div class="aigw-pagehead">
                    <div>
                        <h1>{$LANG->getModule('nav_usage')}</h1>
                        <p>{$LANG->getModule('page_usage_desc')}</p>
                    </div>
                </div>

                <div class="row aigw-row">
                    <div class="col-6 col-xl-3">
                        <div class="aigw-kpi">
                            <div class="aigw-kpi-top"><span>{$LANG->getModule('requests')}</span><span class="aigw-kpi-icon aigw-tone-1">{'send'|icon}</span></div>
                            <div class="aigw-kpi-value">{$NUM_ITEMS|dnumber}</div>
                            <div class="aigw-kpi-sub">{$PERIOD_LABEL}</div>
                        </div>
                    </div>
                    <div class="col-6 col-xl-3">
                        <div class="aigw-kpi">
                            <div class="aigw-kpi-top"><span>{$LANG->getModule('input_tokens')}</span><span class="aigw-kpi-icon aigw-tone-2">{'arrow-down'|icon}</span></div>
                            <div class="aigw-kpi-value">{$TOTALS.inp|tokens}</div>
                            <div class="aigw-kpi-sub">cache {$TOTALS.cr|tokens} / {$TOTALS.cw|tokens}</div>
                        </div>
                    </div>
                    <div class="col-6 col-xl-3">
                        <div class="aigw-kpi">
                            <div class="aigw-kpi-top"><span>{$LANG->getModule('output_tokens')}</span><span class="aigw-kpi-icon aigw-tone-4">{'arrow-up'|icon}</span></div>
                            <div class="aigw-kpi-value">{$TOTALS.outp|tokens}</div>
                            <div class="aigw-kpi-sub">token</div>
                        </div>
                    </div>
                    <div class="col-6 col-xl-3">
                        <div class="aigw-kpi">
                            <div class="aigw-kpi-top"><span>{$LANG->getModule('cost')}</span><span class="aigw-kpi-icon aigw-tone-3">{'receipt'|icon}</span></div>
                            <div class="aigw-kpi-value">{$TOTALS.charged|money}</div>
                            <div class="aigw-kpi-sub">{$LANG->getModule('in_period')}</div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-xl-8">
                        <div class="aigw-panel">
                            <div class="aigw-panel-head">
                                <h2>{$LANG->getModule('chart_30_days')}</h2>
                                <div class="aigw-legend"><span class="lg-bar"></span>{$LANG->getModule('cost')}<span class="lg-line"></span>{$LANG->getModule('requests')}</div>
                            </div>
                            <div class="aigw-panel-body">{$CHART}</div>
                        </div>
                    </div>
                    <div class="col-xl-4">
                        <div class="aigw-panel">
                            <div class="aigw-panel-head"><h2>{$LANG->getModule('top_models')}</h2></div>
                            <div class="aigw-panel-body">
                                {if empty($TOP_MODELS)}
                                <div class="aigw-empty">{'inbox'|icon}<p>{$LANG->getModule('no_usage_yet')}</p></div>
                                {else}
                                <ul class="aigw-toplist">
                                    {foreach from=$TOP_MODELS item=m}
                                    <li>
                                        <div class="aigw-toplist-row"><code>{$m.model|escape:'html'}</code><strong>{$m.charged|money}</strong></div>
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
                    <div class="aigw-panel-head"><h2>{'filter'|icon} {$LANG->getModule('filter')}</h2></div>
                    <div class="aigw-panel-body">
                        <form method="get" action="{$FORM_ACTION}" class="row aigw-filter align-items-end">
                            <input type="hidden" name="{$smarty.const.NV_LANG_VARIABLE}" value="{$smarty.const.NV_LANG_DATA}">
                            <input type="hidden" name="{$smarty.const.NV_NAME_VARIABLE}" value="{$MODULE_NAME}">
                            <input type="hidden" name="{$smarty.const.NV_OP_VARIABLE}" value="{$OP}">
                            <div class="col-6 col-md-4 col-xl-2">
                                <label class="form-label" for="f-from">{$LANG->getModule('from_date')}</label>
                                <input type="date" class="form-control form-control-sm" id="f-from" name="from" value="{$FILTER.from}">
                            </div>
                            <div class="col-6 col-md-4 col-xl-2">
                                <label class="form-label" for="f-to">{$LANG->getModule('to_date')}</label>
                                <input type="date" class="form-control form-control-sm" id="f-to" name="to" value="{$FILTER.to}">
                            </div>
                            <div class="col-6 col-md-4 col-xl-2">
                                <label class="form-label" for="f-key">{$LANG->getModule('key')}</label>
                                <select class="form-select form-select-sm" id="f-key" name="key">
                                    <option value="0">{$LANG->getModule('all')}</option>
                                    {foreach from=$KEYS item=k}
                                    <option value="{$k.id}"{if $FILTER.key eq $k.id} selected{/if}>{$k.title|escape:'html'}</option>
                                    {/foreach}
                                </select>
                            </div>
                            <div class="col-6 col-md-4 col-xl-2">
                                <label class="form-label" for="f-model">Model</label>
                                <select class="form-select form-select-sm" id="f-model" name="model">
                                    <option value="">{$LANG->getModule('all')}</option>
                                    {foreach from=$MODELS item=m}
                                    <option value="{$m|escape:'html'}"{if $FILTER.model eq $m} selected{/if}>{$m|escape:'html'}</option>
                                    {/foreach}
                                </select>
                            </div>
                            <div class="col-6 col-md-4 col-xl-2">
                                <label class="form-label" for="f-status">{$LANG->getModule('status')}</label>
                                <select class="form-select form-select-sm" id="f-status" name="status">
                                    <option value="">{$LANG->getModule('all')}</option>
                                    <option value="ok"{if $FILTER.status eq 'ok'} selected{/if}>{$LANG->getModule('status_ok')}</option>
                                    <option value="error"{if $FILTER.status eq 'error'} selected{/if}>{$LANG->getModule('status_error')}</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-4 col-xl-2">
                                <button type="submit" class="btn aigw-btn-primary btn-sm w-100">{'search'|icon} {$LANG->getModule('filter')}</button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="aigw-panel">
                    <div class="aigw-panel-head"><h2>{'history'|icon} {$LANG->getModule('request_log')}</h2></div>
                    {if empty($LOGS)}
                    <div class="aigw-panel-body"><div class="aigw-empty aigw-empty-lg">{'inbox'|icon}<p>{$LANG->getModule('no_logs')}</p></div></div>
                    {else}
                    <div class="table-responsive">
                        <table class="table aigw-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>{$LANG->getModule('time')}</th>
                                    <th>Model</th>
                                    <th>{$LANG->getModule('key')}</th>
                                    <th class="text-end">Input</th>
                                    <th class="text-end">Output</th>
                                    <th class="text-end">Cache</th>
                                    <th class="text-end">{$LANG->getModule('duration')}</th>
                                    <th class="text-end">{$LANG->getModule('cost')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {foreach from=$LOGS item=l}
                                <tr>
                                    <td class="text-nowrap aigw-cell-muted">{$l.add_time|dtime:'d/m H:i:s'}</td>
                                    <td>
                                        <code>{$l.model|escape:'html'}</code>
                                        <div class="aigw-tags">
                                            <span class="aigw-tag">{$l.endpoint}</span>
                                            {if $l.is_stream}<span class="aigw-tag">stream</span>{/if}
                                            {if $l.status_code >= 400}<span class="aigw-tag aigw-tag-danger" title="{$l.error|escape:'html'}">{$l.status_code}</span>{else}<span class="aigw-tag aigw-tag-ok">{$l.status_code}</span>{/if}
                                        </div>
                                    </td>
                                    <td class="aigw-cell-muted">{$l.key_title|default:'-'|escape:'html'}</td>
                                    <td class="text-end">{$l.input_tokens|dnumber}</td>
                                    <td class="text-end">{$l.output_tokens|dnumber}{if $l.units > 0}<div class="aigw-cell-muted">{$LANG->getModule('units_n', $l.units|floatval)}</div>{/if}</td>
                                    <td class="text-end aigw-cell-muted">{$l.cache_read_tokens|dnumber}/{$l.cache_write_tokens|dnumber}</td>
                                    <td class="text-end aigw-cell-muted">{$l.duration_ms|dnumber} ms{if $l.ttft_ms > 0}<div>TTFT {$l.ttft_ms|dnumber} ms</div>{/if}</td>
                                    <td class="text-end aigw-cell-title">{$l.charged|money}</td>
                                </tr>
                                {/foreach}
                            </tbody>
                        </table>
                    </div>
                    {/if}
                    {if not empty($GENERATE_PAGE)}
                    <div class="aigw-panel-foot">{$GENERATE_PAGE}</div>
                    {/if}
                </div>
            </div>
        </div>
    </div>
