<div class="aigw-admin" data-checkss="{$CHECKSS}" data-action="{$FORM_ACTION}">
    <div class="card mb-3">
        <div class="card-body">
            <form class="row g-2 align-items-end" method="get" action="{$smarty.const.NV_BASE_ADMINURL}index.php">
                <input type="hidden" name="{$smarty.const.NV_LANG_VARIABLE}" value="{$smarty.const.NV_LANG_DATA}">
                <input type="hidden" name="{$smarty.const.NV_NAME_VARIABLE}" value="{$MODULE_NAME}">
                <input type="hidden" name="{$smarty.const.NV_OP_VARIABLE}" value="{$OP}">
                <div class="col-6 col-md-2">
                    <label class="form-label small">{$LANG->getModule('member')}</label>
                    <input type="text" class="form-control form-control-sm" name="user" value="{$F.user|escape:'html'}">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small">{$LANG->getModule('model')}</label>
                    <select class="form-select form-select-sm" name="model">
                        <option value="">{$LANG->getModule('all')}</option>
                        {foreach from=$MODELS item=m}<option value="{$m|escape:'html'}"{if $F.model eq $m} selected{/if}>{$m|escape:'html'}</option>{/foreach}
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small">Upstream</label>
                    <select class="form-select form-select-sm" name="upstream">
                        <option value="0">{$LANG->getModule('all')}</option>
                        {foreach from=$UPSTREAMS key=uid item=ut}<option value="{$uid}"{if $F.upstream eq $uid} selected{/if}>{$ut|escape:'html'}</option>{/foreach}
                    </select>
                </div>
                <div class="col-6 col-md-1">
                    <label class="form-label small">{$LANG->getModule('status')}</label>
                    <select class="form-select form-select-sm" name="status">
                        <option value="">{$LANG->getModule('all')}</option>
                        <option value="ok"{if $F.status eq 'ok'} selected{/if}>OK</option>
                        <option value="error"{if $F.status eq 'error'} selected{/if}>{$LANG->getModule('stat_errors')}</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small">{$LANG->getModule('from_date')}</label>
                    <input type="date" class="form-control form-control-sm" name="from" value="{$F.from}">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small">{$LANG->getModule('to_date')}</label>
                    <input type="date" class="form-control form-control-sm" name="to" value="{$F.to}">
                </div>
                <div class="col-md-1 d-grid">
                    <button type="submit" class="btn btn-sm btn-primary"><i class="fa-solid fa-filter"></i></button>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-3 text-center">
        <div class="col-6 col-md"><div class="card"><div class="card-body py-2"><div class="small text-muted">{$LANG->getModule('requests')}</div><div class="fw-semibold fs-5">{$NUM_ITEMS|dnumber}</div></div></div></div>
        <div class="col-6 col-md"><div class="card"><div class="card-body py-2"><div class="small text-muted">{$LANG->getModule('tokens_in')}</div><div class="fw-semibold fs-5">{$TOTALS.input|tokens}</div></div></div></div>
        <div class="col-6 col-md"><div class="card"><div class="card-body py-2"><div class="small text-muted">{$LANG->getModule('tokens_out')}</div><div class="fw-semibold fs-5">{$TOTALS.output|tokens}</div></div></div></div>
        <div class="col-6 col-md"><div class="card"><div class="card-body py-2"><div class="small text-muted">{$LANG->getModule('stat_cost_usd')}</div><div class="fw-semibold fs-5">${$TOTALS.cost|floatval|string_format:'%.4f'}</div></div></div></div>
        <div class="col-12 col-md"><div class="card"><div class="card-body py-2"><div class="small text-muted">{$LANG->getModule('charged')}</div><div class="fw-semibold fs-5">{$TOTALS.charged|money}</div></div></div></div>
    </div>

    <div class="card">
        <div class="card-header d-flex align-items-center">
            <span class="fw-medium">{$LANG->getModule('menu_logs')}</span>
            <button type="button" class="btn btn-sm btn-outline-danger ms-auto" data-aigw-action="purge" data-confirm="{$LANG->getModule('confirm_purge', $CONFIG.log_retention_days)}" data-refresh="1"><i class="fa-solid fa-broom"></i> {$LANG->getModule('purge_old')}</button>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 aigw-logs">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">{$LANG->getModule('time')}</th>
                            <th>{$LANG->getModule('member')} / Key</th>
                            <th>{$LANG->getModule('model')}</th>
                            <th>Upstream</th>
                            <th class="text-end">{$LANG->getModule('tokens_in_out')}</th>
                            <th class="text-end">{$LANG->getModule('charged')}</th>
                            <th class="text-end">{$LANG->getModule('duration')}</th>
                            <th class="pe-3">{$LANG->getModule('status')}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {foreach from=$ROWS item=row}
                        <tr>
                            <td class="ps-3 text-nowrap small">{$row.add_time|ddatetime:1}</td>
                            <td class="small">{$row.username|default:"#{$row.userid}"|escape:'html'}<div class="text-muted">{$row.key_title|default:'-'|escape:'html'}</div></td>
                            <td class="small">
                                <code>{$row.model|escape:'html'}</code>
                                {if $row.upstream_model and $row.upstream_model neq $row.model}<div class="text-muted">→ {$row.upstream_model|escape:'html'}</div>{/if}
                                {if $row.combo}<div class="text-muted">combo: {$row.combo|escape:'html'}</div>{/if}
                                <div class="text-muted">{$row.endpoint|escape:'html'}{if $row.is_stream} · stream{/if}</div>
                            </td>
                            <td class="small">{$row.upstream_title|default:'-'|escape:'html'}{if $row.attempts gt 1}<div class="text-warning">{$LANG->getModule('attempts_n', $row.attempts)}</div>{/if}</td>
                            <td class="text-end small text-nowrap">{$row.input_tokens|dnumber} / {$row.output_tokens|dnumber}{if $row.units > 0}<div class="text-muted">{$LANG->getModule('units_n', $row.units|floatval)}</div>{/if}{if $row.cache_read_tokens or $row.cache_write_tokens}<div class="text-muted">cache {$row.cache_read_tokens|dnumber}r · {$row.cache_write_tokens|dnumber}w</div>{/if}</td>
                            <td class="text-end small text-nowrap">{$row.charged|money}<div class="text-muted">${$row.cost_usd|floatval}</div></td>
                            <td class="text-end small text-nowrap">{($row.duration_ms/1000)|string_format:'%.1f'}s{if $row.ttft_ms}<div class="text-muted">TTFT {($row.ttft_ms/1000)|string_format:'%.1f'}s</div>{/if}</td>
                            <td class="pe-3 small">
                                <span class="badge {if $row.status_code lt 400}text-bg-success{elseif $row.status_code eq 429}text-bg-warning{else}text-bg-danger{/if}">{$row.status_code}</span>
                                {if $row.error}<div class="text-danger text-truncate aigw-err" title="{$row.error|escape:'html'}">{$row.error|escape:'html'}</div>{/if}
                            </td>
                        </tr>
                        {foreachelse}
                        <tr><td colspan="8" class="text-center text-muted py-5">{$LANG->getModule('no_data')}</td></tr>
                        {/foreach}
                    </tbody>
                </table>
            </div>
        </div>
        {if $GENERATE_PAGE}<div class="card-footer">{$GENERATE_PAGE}</div>{/if}
    </div>
</div>
