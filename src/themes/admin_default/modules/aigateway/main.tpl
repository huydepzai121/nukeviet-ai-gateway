<div class="aigw-admin" data-checkss="{$CHECKSS}" data-action="{$FORM_ACTION}">
    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-3">
            <div class="card aigw-kpi h-100">
                <div class="card-body">
                    <div class="aigw-kpi-icon bg-primary-subtle text-primary"><i class="fa-solid fa-bolt"></i></div>
                    <div class="aigw-kpi-label">{$LANG->getModule('stat_requests_today')}</div>
                    <div class="aigw-kpi-value">{$TODAY.requests|dnumber}</div>
                    <div class="small text-muted">{$LANG->getModule('stat_errors')}: {$TODAY.errors|dnumber}</div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card aigw-kpi h-100">
                <div class="card-body">
                    <div class="aigw-kpi-icon bg-info-subtle text-info"><i class="fa-solid fa-microchip"></i></div>
                    <div class="aigw-kpi-label">{$LANG->getModule('stat_tokens_today')}</div>
                    <div class="aigw-kpi-value">{$TODAY.tokens|tokens}</div>
                    <div class="small text-muted">{$LANG->getModule('stat_month')}: {$MONTH.tokens|tokens}</div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card aigw-kpi h-100">
                <div class="card-body">
                    <div class="aigw-kpi-icon bg-success-subtle text-success"><i class="fa-solid fa-coins"></i></div>
                    <div class="aigw-kpi-label">{$LANG->getModule('stat_revenue_month')}</div>
                    <div class="aigw-kpi-value">{$MONTH.charged|money}</div>
                    <div class="small text-muted">{$LANG->getModule('stat_cost_usd')}: ${$MONTH.cost_usd|string_format:'%.2f'}</div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card aigw-kpi h-100">
                <div class="card-body">
                    <div class="aigw-kpi-icon bg-warning-subtle text-warning"><i class="fa-solid fa-key"></i></div>
                    <div class="aigw-kpi-label">{$LANG->getModule('stat_active_keys')}</div>
                    <div class="aigw-kpi-value">{$COUNTS.keys|dnumber}</div>
                    <div class="small text-muted">{$LANG->getModule('stat_users')}: {$COUNTS.users|dnumber} · {$LANG->getModule('stat_inflight')}: {$COUNTS.inflight|dnumber}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-xl-8">
            <div class="card h-100">
                <div class="card-header fw-medium"><i class="fa-solid fa-chart-column me-1"></i> {$LANG->getModule('chart_30days')}</div>
                <div class="card-body">
                    <div class="aigw-chart-wrap"><canvas id="aigw-admin-chart" data-label-requests="{$LANG->getModule('requests')}" data-label-errors="{$LANG->getModule('stat_errors')}" data-label-charged="{$LANG->getModule('charged')}"></canvas></div>
                    <script type="application/json" id="aigw-admin-chart-data">{$CHART}</script>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center">
                    <span class="fw-medium"><i class="fa-solid fa-server me-1"></i> {$LANG->getModule('upstream_health')}</span>
                    <a href="{$UPSTREAMS_URL}" class="ms-auto small">{$LANG->getModule('view_all')}</a>
                </div>
                <div class="card-body">
                    <div class="d-flex gap-2 mb-3">
                        <span class="badge text-bg-success">{$HEALTH.ok} {$LANG->getModule('state_ok')}</span>
                        <span class="badge text-bg-warning">{$HEALTH.cooling} {$LANG->getModule('state_cooling')}</span>
                        <span class="badge text-bg-secondary">{$HEALTH.off} {$LANG->getModule('state_off')}</span>
                    </div>
                    {if empty($UPSTREAMS)}
                    <div class="text-center py-4">
                        <p class="text-muted mb-2">{$LANG->getModule('upstream_none')}</p>
                        <a href="{$ADD_UPSTREAM_URL}" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus"></i> {$LANG->getModule('upstream_add')}</a>
                    </div>
                    {else}
                    <ul class="list-unstyled mb-0 aigw-health">
                        {foreach from=$UPSTREAMS item=u}
                        <li class="d-flex align-items-center py-2 border-bottom">
                            <span class="aigw-dot aigw-dot-{$u.state} me-2"></span>
                            <div class="flex-grow-1 text-truncate">
                                <div class="fw-medium text-truncate">{$u.title|escape:'html'}</div>
                                <div class="small text-muted">{$LANG->getModule("provider_{$u.provider}")} · {$u.total_requests|dnumber} req</div>
                            </div>
                            {if $u.total_errors gt 0}<span class="small text-danger ms-2">{$u.total_errors|dnumber} {$LANG->getModule('stat_errors')|lower}</span>{/if}
                        </li>
                        {/foreach}
                    </ul>
                    {/if}
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-6 col-xl-4">
            <div class="card h-100">
                <div class="card-header fw-medium"><i class="fa-solid fa-cubes me-1"></i> {$LANG->getModule('top_models_month')}</div>
                <div class="card-body p-0">
                    <table class="table table-sm align-middle mb-0">
                        <tbody>
                            {foreach from=$TOP_MODELS item=m}
                            <tr>
                                <td class="ps-3"><code>{$m.model|escape:'html'}</code></td>
                                <td class="text-end">{$m.requests|dnumber}</td>
                                <td class="text-end pe-3">{$m.charged|money}</td>
                            </tr>
                            {foreachelse}
                            <tr><td class="text-center text-muted py-4">{$LANG->getModule('no_data')}</td></tr>
                            {/foreach}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-6 col-xl-4">
            <div class="card h-100">
                <div class="card-header fw-medium"><i class="fa-solid fa-users me-1"></i> {$LANG->getModule('top_users_month')}</div>
                <div class="card-body p-0">
                    <table class="table table-sm align-middle mb-0">
                        <tbody>
                            {foreach from=$TOP_USERS item=u}
                            <tr>
                                <td class="ps-3">{$u.username|default:"#{$u.userid}"|escape:'html'}</td>
                                <td class="text-end">{$u.tokens|tokens}</td>
                                <td class="text-end pe-3">{$u.charged|money}</td>
                            </tr>
                            {foreachelse}
                            <tr><td class="text-center text-muted py-4">{$LANG->getModule('no_data')}</td></tr>
                            {/foreach}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center">
                    <span class="fw-medium"><i class="fa-solid fa-triangle-exclamation me-1"></i> {$LANG->getModule('recent_errors')}</span>
                    <a href="{$LOGS_URL}&amp;status=error" class="ms-auto small">{$LANG->getModule('view_all')}</a>
                </div>
                <div class="card-body p-0">
                    <ul class="list-unstyled mb-0">
                        {foreach from=$ERRORS item=e}
                        <li class="px-3 py-2 border-bottom small">
                            <div class="d-flex"><span class="badge text-bg-danger me-2">{$e.status_code}</span><code class="text-truncate">{$e.model|escape:'html'}</code><span class="ms-auto text-muted text-nowrap">{$e.add_time|ddatetime:1}</span></div>
                            <div class="text-muted text-truncate mt-1" title="{$e.error|escape:'html'}">{$e.upstream|default:'-'|escape:'html'} · {$e.error|escape:'html'}</div>
                        </li>
                        {foreachelse}
                        <li class="text-center text-muted py-4">{$LANG->getModule('no_errors')}</li>
                        {/foreach}
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>
