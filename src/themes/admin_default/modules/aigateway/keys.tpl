<div class="aigw-admin" data-checkss="{$CHECKSS}" data-action="{$FORM_ACTION}">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <div>
            <h2 class="h5 mb-0">{$LANG->getModule('menu_keys')}</h2>
            <div class="small text-muted">{$LANG->getModule('keys_total', $NUM_ITEMS)}</div>
        </div>
        <form class="ms-auto d-flex gap-2" method="get" action="{$smarty.const.NV_BASE_ADMINURL}index.php">
            <input type="hidden" name="{$smarty.const.NV_LANG_VARIABLE}" value="{$smarty.const.NV_LANG_DATA}">
            <input type="hidden" name="{$smarty.const.NV_NAME_VARIABLE}" value="{$MODULE_NAME}">
            <input type="hidden" name="{$smarty.const.NV_OP_VARIABLE}" value="{$OP}">
            <input type="search" class="form-control" name="q" value="{$Q|escape:'html'}" placeholder="{$LANG->getModule('keys_search_ph')}" aria-label="{$LANG->getModule('search')}">
            <select class="form-select" name="status" aria-label="{$LANG->getModule('status')}">
                <option value="-1">{$LANG->getModule('all_status')}</option>
                <option value="1"{if $STATUS eq 1} selected{/if}>{$LANG->getModule('key_status_1')}</option>
                <option value="0"{if $STATUS eq 0} selected{/if}>{$LANG->getModule('key_status_0')}</option>
                <option value="2"{if $STATUS eq 2} selected{/if}>{$LANG->getModule('key_status_2')}</option>
            </select>
            <button type="submit" class="btn btn-outline-primary"><i class="fa-solid fa-magnifying-glass"></i></button>
            <button type="button" class="btn btn-primary text-nowrap" data-bs-toggle="modal" data-bs-target="#aigw-key-create"><i class="fa-solid fa-plus"></i> {$LANG->getModule('key_create')}</button>
        </form>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">{$LANG->getModule('key')}</th>
                            <th>{$LANG->getModule('member')}</th>
                            <th>{$LANG->getModule('limits')}</th>
                            <th class="text-end">{$LANG->getModule('spent_today_month')}</th>
                            <th class="text-end">{$LANG->getModule('total_spent')}</th>
                            <th>{$LANG->getModule('last_used')}</th>
                            <th>{$LANG->getModule('status')}</th>
                            <th class="pe-3"></th>
                        </tr>
                    </thead>
                    <tbody>
                        {foreach from=$ROWS item=row}
                        <tr>
                            <td class="ps-3">
                                <div class="fw-medium">{$row.title|escape:'html'}</div>
                                <code class="small">{$row.key_hint|escape:'html'}</code>
                            </td>
                            <td>{$row.username|default:"#{$row.userid}"|escape:'html'}</td>
                            <td class="small">
                                <span class="text-muted">RPM</span> {if $row.rpm_limit}{$row.rpm_limit}{else}∞{/if}
                                · <span class="text-muted">{$LANG->getModule('conc_short')}</span> {if $row.concurrency_limit}{$row.concurrency_limit}{else}∞{/if}
                                {if $row.daily_limit gt 0}<br><span class="text-muted">{$LANG->getModule('per_day')}</span> {$row.daily_limit|money}{/if}
                                {if $row.monthly_limit gt 0}<br><span class="text-muted">{$LANG->getModule('per_month')}</span> {$row.monthly_limit|money}{/if}
                                {if $row.total_limit gt 0}<br><span class="text-muted">{$LANG->getModule('total')}</span> {$row.total_limit|money}{/if}
                                {if $row.allowed_models}<br><span class="text-muted">{$LANG->getModule('models_limited')}</span>{/if}
                            </td>
                            <td class="text-end small">{$row.day_cost_now|money}<br><span class="text-muted">{$row.month_cost_now|money}</span></td>
                            <td class="text-end">{$row.total_cost|money}<div class="small text-muted">{$row.total_requests|dnumber} req</div></td>
                            <td class="small">{if $row.last_used}{$row.last_used|ddatetime:1}{if $row.last_ip}<div class="text-muted">{$row.last_ip|escape:'html'}</div>{/if}{else}<span class="text-muted">-</span>{/if}</td>
                            <td>
                                <span class="badge text-bg-{$row.status_class}">{$LANG->getModule("key_status_{$row.status}")}</span>
                                {if $row.expire_time gt 0}<div class="small {if $row.expire_time lt $smarty.now}text-danger{else}text-muted{/if}">{$LANG->getModule('expire')}: {$row.expire_time|ddatetime}</div>{/if}
                            </td>
                            <td class="pe-3 text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-aigw-modal="#aigw-key-edit" data-json="{$row.json|escape:'html'}" title="{$LANG->getGlobal('edit')}"><i class="fa-solid fa-sliders"></i></button>
                                <button type="button" class="btn btn-sm {if $row.status eq 2}btn-outline-success{else}btn-outline-warning{/if}" data-aigw-action="lock" data-id="{$row.id}" data-refresh="1" title="{if $row.status eq 2}{$LANG->getModule('unlock')}{else}{$LANG->getModule('lock')}{/if}"><i class="fa-solid {if $row.status eq 2}fa-lock-open{else}fa-lock{/if}"></i></button>
                                <button type="button" class="btn btn-sm btn-outline-danger" data-aigw-action="delete" data-id="{$row.id}" data-confirm="{$LANG->getModule('confirm_delete_key')}" data-refresh="1" title="{$LANG->getGlobal('delete')}"><i class="fa-solid fa-trash"></i></button>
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

<div class="modal fade" id="aigw-key-edit" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content ajax-submit" method="post" action="{$FORM_ACTION}" novalidate>
            <input type="hidden" name="checkss" value="{$CHECKSS}">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="0">
            <div class="modal-header">
                <h5 class="modal-title">{$LANG->getModule('key_limits_edit')}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label">{$LANG->getModule('key_name')}</label>
                        <input type="text" class="form-control" name="title" maxlength="100">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">{$LANG->getModule('expire')}</label>
                        <input type="date" class="form-control" name="expire">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label">{$LANG->getModule('rpm_limit')}</label>
                        <input type="number" min="0" class="form-control" name="rpm_limit">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label">{$LANG->getModule('concurrency_limit')}</label>
                        <input type="number" min="0" class="form-control" name="concurrency_limit">
                    </div>
                    <div class="col-md-4 d-flex align-items-end"><div class="form-text">{$LANG->getModule('zero_unlimited')}</div></div>
                    <div class="col-md-4">
                        <label class="form-label">{$LANG->getModule('daily_limit')}</label>
                        <div class="input-group"><input type="number" min="0" step="any" class="form-control" name="daily_limit"><span class="input-group-text">{$CURRENCY}</span></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">{$LANG->getModule('monthly_limit')}</label>
                        <div class="input-group"><input type="number" min="0" step="any" class="form-control" name="monthly_limit"><span class="input-group-text">{$CURRENCY}</span></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">{$LANG->getModule('total_limit')}</label>
                        <div class="input-group"><input type="number" min="0" step="any" class="form-control" name="total_limit"><span class="input-group-text">{$CURRENCY}</span></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label">{$LANG->getModule('allowed_models')}</label>
                        <textarea class="form-control font-monospace" name="allowed_models" rows="3" placeholder="gpt-4o*&#10;claude-3-5-sonnet*"></textarea>
                        <div class="form-text">{$LANG->getModule('allowed_models_help')}</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{$LANG->getGlobal('cancel')}</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> {$LANG->getGlobal('save')}</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="aigw-key-create" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content ajax-submit" method="post" action="{$FORM_ACTION}" data-callback="aigwAdminKeyCreated" novalidate>
            <input type="hidden" name="checkss" value="{$CHECKSS}">
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">{$LANG->getModule('key_create_for')}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="aigw-create-fields">
                    <div class="mb-3">
                        <label class="form-label">{$LANG->getModule('member_username_email')}</label>
                        <input type="text" class="form-control" name="user" autocomplete="off">
                        <div class="invalid-feedback"></div>
                    </div>
                    <div>
                        <label class="form-label">{$LANG->getModule('key_name')}</label>
                        <input type="text" class="form-control" name="title" maxlength="100">
                    </div>
                </div>
                <div class="aigw-created d-none">
                    <div class="alert alert-warning small"><i class="fa-solid fa-triangle-exclamation"></i> {$LANG->getModule('key_show_once')}</div>
                    <div class="input-group">
                        <input type="text" class="form-control font-monospace" readonly data-aigw-newkey aria-label="API key">
                        <button type="button" class="btn btn-outline-primary" data-aigw-copy="[data-aigw-newkey]"><i class="fa-solid fa-copy"></i> {$LANG->getModule('copy')}</button>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" data-aigw-reload-on-close>{$LANG->getModule('close')}</button>
                <button type="submit" class="btn btn-primary aigw-create-fields">{$LANG->getModule('key_create')}</button>
            </div>
        </form>
    </div>
</div>
