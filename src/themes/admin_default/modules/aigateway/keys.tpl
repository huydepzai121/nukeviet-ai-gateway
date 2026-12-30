<div class="aigw-admin" data-checkss="{$CHECKSS}" data-action="{$FORM_ACTION}">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <div>
            <h2 class="h5 mb-0">{$LANG->getModule('menu_keys')}</h2>
            <div class="small text-muted">{$LANG->getModule('keys_total', $NUM_ITEMS)}. {$LANG->getModule('key_limits_help')} <a href="{$CONSOLE_URL}">{$LANG->getModule('api_keys')}</a></div>
        </div>
        <form class="ms-auto d-flex gap-2" method="get" action="{$smarty.const.NV_BASE_ADMINURL}index.php">
            <input type="hidden" name="{$smarty.const.NV_LANG_VARIABLE}" value="{$smarty.const.NV_LANG_DATA}">
            <input type="hidden" name="{$smarty.const.NV_NAME_VARIABLE}" value="{$MODULE_NAME}">
            <input type="hidden" name="{$smarty.const.NV_OP_VARIABLE}" value="{$OP}">
            <input type="search" class="form-control" name="q" value="{$Q|escape:'html'}" placeholder="{$LANG->getModule('keys_search_ph')}" aria-label="{$LANG->getModule('search')}">
            <select class="form-select" name="status" aria-label="{$LANG->getModule('status')}">
                <option value="0">{$LANG->getModule('all_status')}</option>
                {foreach from=[1, 2, 3, 4] item=st}<option value="{$st}"{if $STATUS eq $st} selected{/if}>{$LANG->getModule("key_status_{$st}")}</option>{/foreach}
            </select>
            <button type="submit" class="btn btn-outline-primary"><i class="fa-solid fa-magnifying-glass"></i></button>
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
                                <div class="fw-medium">{$row.name|escape:'html'}</div>
                                <code class="small">{$row.key_hint|escape:'html'}</code>
                            </td>
                            <td>{$row.username|escape:'html'}</td>
                            <td class="small">
                                <span class="text-muted">RPM</span> {if $row.rpm_limit}{$row.rpm_limit}{else}∞{/if}
                                · <span class="text-muted">{$LANG->getModule('conc_short')}</span> {if $row.concurrency_limit}{$row.concurrency_limit}{else}∞{/if}
                                {if $row.daily_limit gt 0}<br><span class="text-muted">{$LANG->getModule('per_day')}</span> {$row.daily_limit|money}{/if}
                                {if $row.monthly_limit gt 0}<br><span class="text-muted">{$LANG->getModule('per_month')}</span> {$row.monthly_limit|money}{/if}
                            </td>
                            <td class="text-end small">{$row.day|money}<br><span class="text-muted">{$row.month|money}</span></td>
                            <td class="text-end">{$row.total|money}</td>
                            <td class="small">{if $row.last_used}{$row.last_used|ddatetime:1}{else}<span class="text-muted">-</span>{/if}</td>
                            <td><span class="badge text-bg-{$row.status_class}">{$LANG->getModule("key_status_{$row.status}")}</span></td>
                            <td class="pe-3 text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-aigw-modal="#aigw-key-edit" data-json="{$row.json|escape:'html'}" title="{$LANG->getGlobal('edit')}"><i class="fa-solid fa-sliders"></i></button>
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
    <div class="modal-dialog modal-dialog-centered">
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
                    <div class="col-6">
                        <label class="form-label">{$LANG->getModule('rpm_limit')}</label>
                        <input type="number" min="0" class="form-control" name="rpm_limit">
                    </div>
                    <div class="col-6">
                        <label class="form-label">{$LANG->getModule('concurrency_limit')}</label>
                        <input type="number" min="0" class="form-control" name="concurrency_limit">
                    </div>
                    <div class="col-12"><div class="form-text">{$LANG->getModule('zero_unlimited')}</div></div>
                    <div class="col-6">
                        <label class="form-label">{$LANG->getModule('daily_limit')}</label>
                        <div class="input-group"><input type="number" min="0" step="any" class="form-control" name="daily_limit"><span class="input-group-text">{$CURRENCY}</span></div>
                    </div>
                    <div class="col-6">
                        <label class="form-label">{$LANG->getModule('monthly_limit')}</label>
                        <div class="input-group"><input type="number" min="0" step="any" class="form-control" name="monthly_limit"><span class="input-group-text">{$CURRENCY}</span></div>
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
