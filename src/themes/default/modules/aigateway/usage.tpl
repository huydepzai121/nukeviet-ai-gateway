<div class="aigw" id="aigw-app">
    {include file='nav.tpl'}

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="aigw-stat">
                <span class="aigw-stat-icon bg-primary-subtle text-primary"><i class="fa-solid fa-paper-plane"></i></span>
                <div class="aigw-stat-label">{$LANG->getModule('requests')}</div>
                <div class="aigw-stat-value">{$NUM_ITEMS|dnumber}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="aigw-stat">
                <span class="aigw-stat-icon bg-info-subtle text-info"><i class="fa-solid fa-arrow-right-to-bracket"></i></span>
                <div class="aigw-stat-label">{$LANG->getModule('input_tokens')}</div>
                <div class="aigw-stat-value">{$TOTALS.inp|tokens}</div>
                <div class="aigw-stat-sub">cache: {$TOTALS.cr|tokens} {$LANG->getModule('cache_read')} · {$TOTALS.cw|tokens} {$LANG->getModule('cache_write')}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="aigw-stat">
                <span class="aigw-stat-icon bg-warning-subtle text-warning"><i class="fa-solid fa-arrow-right-from-bracket"></i></span>
                <div class="aigw-stat-label">{$LANG->getModule('output_tokens')}</div>
                <div class="aigw-stat-value">{$TOTALS.outp|tokens}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="aigw-stat">
                <span class="aigw-stat-icon bg-success-subtle text-success"><i class="fa-solid fa-receipt"></i></span>
                <div class="aigw-stat-label">{$LANG->getModule('cost')}</div>
                <div class="aigw-stat-value">{$TOTALS.charged|money}</div>
            </div>
        </div>
    </div>

    <div class="card aigw-card mb-3">
        <div class="card-body">
            <form method="get" action="{$FORM_ACTION}" class="row g-2 align-items-end">
                <input type="hidden" name="{$smarty.const.NV_LANG_VARIABLE}" value="{$smarty.const.NV_LANG_DATA}">
                <input type="hidden" name="{$smarty.const.NV_NAME_VARIABLE}" value="{$MODULE_NAME}">
                <input type="hidden" name="{$smarty.const.NV_OP_VARIABLE}" value="{$OP}">
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small mb-1" for="f-from">{$LANG->getModule('from_date')}</label>
                    <input type="date" class="form-control form-control-sm" id="f-from" name="from" value="{$FILTER.from}">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small mb-1" for="f-to">{$LANG->getModule('to_date')}</label>
                    <input type="date" class="form-control form-control-sm" id="f-to" name="to" value="{$FILTER.to}">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small mb-1" for="f-key">{$LANG->getModule('key')}</label>
                    <select class="form-select form-select-sm" id="f-key" name="key">
                        <option value="0">{$LANG->getModule('all')}</option>
                        {foreach from=$KEYS item=k}
                        <option value="{$k.id}"{if $FILTER.key eq $k.id} selected{/if}>{$k.title|escape:'html'}</option>
                        {/foreach}
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small mb-1" for="f-model">Model</label>
                    <select class="form-select form-select-sm" id="f-model" name="model">
                        <option value="">{$LANG->getModule('all')}</option>
                        {foreach from=$MODELS item=m}
                        <option value="{$m|escape:'html'}"{if $FILTER.model eq $m} selected{/if}>{$m|escape:'html'}</option>
                        {/foreach}
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small mb-1" for="f-status">{$LANG->getModule('status')}</label>
                    <select class="form-select form-select-sm" id="f-status" name="status">
                        <option value="">{$LANG->getModule('all')}</option>
                        <option value="ok"{if $FILTER.status eq 'ok'} selected{/if}>{$LANG->getModule('status_ok')}</option>
                        <option value="error"{if $FILTER.status eq 'error'} selected{/if}>{$LANG->getModule('status_error')}</option>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fa-solid fa-filter"></i> {$LANG->getModule('filter')}</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card aigw-card">
        <div class="card-body p-0">
            {if empty($LOGS)}
            <div class="aigw-empty py-5"><i class="fa-regular fa-folder-open"></i><p>{$LANG->getModule('no_logs')}</p></div>
            {else}
            <div class="table-responsive">
                <table class="table aigw-table table-sm align-middle mb-0">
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
                            <td class="text-nowrap small">{$l.add_time|dtime:'d/m H:i:s'}</td>
                            <td>
                                <code>{$l.model|escape:'html'}</code>
                                <div class="small">
                                    <span class="badge text-bg-light">{$l.endpoint}</span>
                                    {if $l.is_stream}<span class="badge text-bg-light">stream</span>{/if}
                                    {if $l.status_code >= 400}<span class="badge text-bg-danger" title="{$l.error|escape:'html'}">{$l.status_code}</span>{/if}
                                </div>
                            </td>
                            <td class="small">{$l.key_title|default:'-'|escape:'html'}</td>
                            <td class="text-end">{$l.input_tokens|dnumber}</td>
                            <td class="text-end">{$l.output_tokens|dnumber}</td>
                            <td class="text-end small text-body-secondary">{$l.cache_read_tokens|dnumber}/{$l.cache_write_tokens|dnumber}</td>
                            <td class="text-end small">{$l.duration_ms|dnumber} ms{if $l.ttft_ms > 0}<div class="text-body-secondary">TTFT {$l.ttft_ms|dnumber} ms</div>{/if}</td>
                            <td class="text-end fw-semibold">{$l.charged|money}</td>
                        </tr>
                        {/foreach}
                    </tbody>
                </table>
            </div>
            {/if}
        </div>
        {if not empty($GENERATE_PAGE)}
        <div class="card-footer bg-transparent">{$GENERATE_PAGE}</div>
        {/if}
    </div>
</div>
