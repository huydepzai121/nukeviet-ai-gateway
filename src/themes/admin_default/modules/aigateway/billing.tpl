<div class="aigw-admin" data-checkss="{$CHECKSS}" data-action="{$FORM_ACTION}">
    {if $BILLING_MODE eq 'none'}
    <div class="alert alert-info"><i class="fa-solid fa-circle-info"></i> {$LANG->getModule('billing_none_note')} <a href="{$CONFIG_URL}">{$LANG->getModule('menu_config')}</a></div>
    {/if}
    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="card aigw-kpi h-100"><div class="card-body"><div class="aigw-kpi-label">{$LANG->getModule('sum_balance')}</div><div class="aigw-kpi-value">{$SUM.balance|money}</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card aigw-kpi h-100"><div class="card-body"><div class="aigw-kpi-label">{$LANG->getModule('sum_topup')}</div><div class="aigw-kpi-value text-success">{$SUM.topup|money}</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card aigw-kpi h-100"><div class="card-body"><div class="aigw-kpi-label">{$LANG->getModule('sum_spent')}</div><div class="aigw-kpi-value">{$SUM.spent|money}</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card aigw-kpi h-100"><div class="card-body"><div class="aigw-kpi-label">{$LANG->getModule('billing_mode')}</div><div class="aigw-kpi-value fs-5">{$LANG->getModule("billing_mode_{$BILLING_MODE}")}</div>
            <div class="small {if $TOPUP_ENABLED}text-success{else}text-muted{/if}">{if $TOPUP_ENABLED}<i class="fa-solid fa-circle-check"></i> {$LANG->getModule('topup_on')}{else}{$LANG->getModule('topup_off')}{/if}</div></div></div></div>
    </div>

    <div class="row g-3">
        <div class="col-xl-8 order-2 order-xl-1">
            <div class="card">
                <div class="card-header">
                    <ul class="nav nav-tabs card-header-tabs">
                        <li class="nav-item"><a class="nav-link{if $TAB eq 'balances'} active{/if}" href="{$TAB_URL}balances">{$LANG->getModule('tab_balances')}</a></li>
                        <li class="nav-item"><a class="nav-link{if $TAB eq 'transactions'} active{/if}" href="{$TAB_URL}transactions">{$LANG->getModule('tab_transactions')}</a></li>
                        <li class="nav-item"><a class="nav-link{if $TAB eq 'topups'} active{/if}" href="{$TAB_URL}topups">{$LANG->getModule('tab_topups')}</a></li>
                    </ul>
                </div>
                <div class="card-body p-0">
                    <form class="d-flex gap-2 p-3 border-bottom" method="get" action="{$smarty.const.NV_BASE_ADMINURL}index.php">
                        <input type="hidden" name="{$smarty.const.NV_LANG_VARIABLE}" value="{$smarty.const.NV_LANG_DATA}">
                        <input type="hidden" name="{$smarty.const.NV_NAME_VARIABLE}" value="{$MODULE_NAME}">
                        <input type="hidden" name="{$smarty.const.NV_OP_VARIABLE}" value="{$OP}">
                        <input type="hidden" name="tab" value="{$TAB}">
                        <input type="search" class="form-control form-control-sm" name="q" value="{$Q|escape:'html'}" placeholder="{$LANG->getModule('search_username')}" aria-label="{$LANG->getModule('search')}">
                        <button type="submit" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-magnifying-glass"></i></button>
                    </form>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            {if $TAB eq 'balances'}
                            <thead class="table-light"><tr><th class="ps-3">{$LANG->getModule('member')}</th><th class="text-end">{$LANG->getModule('balance')}</th><th class="text-end">{$LANG->getModule('sum_topup')}</th><th class="text-end">{$LANG->getModule('sum_spent')}</th>{if $BILLING_MODE eq 'wallet'}<th class="text-end">{$LANG->getModule('wallet_pending')}</th>{/if}<th class="pe-3">{$LANG->getModule('updated')}</th></tr></thead>
                            <tbody>
                                {foreach from=$ROWS item=row}
                                <tr>
                                    <td class="ps-3"><a href="#" data-aigw-fill-user="{$row.username|escape:'html'}">{$row.username|default:"#{$row.userid}"|escape:'html'}</a> <a href="{$DEPOSIT_URL}&amp;user={$row.username|default:''|escape:'url'}" class="badge text-bg-light border text-decoration-none ms-1" title="{$LANG->getModule('menu_deposit')}"><i class="fa-solid fa-plus"></i> {$LANG->getModule('dep_short')}</a><div class="small text-muted">{$row.email|escape:'html'}</div></td>
                                    <td class="text-end fw-medium{if $row.balance lt 0} text-danger{/if}">{$row.balance|money}</td>
                                    <td class="text-end">{$row.total_topup|money}</td>
                                    <td class="text-end">{$row.total_spent|money}</td>
                                    {if $BILLING_MODE eq 'wallet'}<td class="text-end">{$row.wallet_pending|money} {if $row.wallet_pending gt 0}<button type="button" class="btn btn-sm btn-link p-0" data-aigw-action="settle" data-id="{$row.userid}" data-refresh="1">{$LANG->getModule('settle_now')}</button>{/if}</td>{/if}
                                    <td class="pe-3 small text-muted">{if $row.updated_time}{$row.updated_time|ddatetime:1}{/if}</td>
                                </tr>
                                {foreachelse}
                                <tr><td colspan="6" class="text-center text-muted py-5">{$LANG->getModule('no_data')}</td></tr>
                                {/foreach}
                            </tbody>
                            {elseif $TAB eq 'transactions'}
                            <thead class="table-light"><tr><th class="ps-3">{$LANG->getModule('time')}</th><th>{$LANG->getModule('member')}</th><th>{$LANG->getModule('tx_type')}</th><th class="text-end">{$LANG->getModule('amount')}</th><th class="pe-3">{$LANG->getModule('note')}</th></tr></thead>
                            <tbody>
                                {foreach from=$ROWS item=row}
                                <tr>
                                    <td class="ps-3 small text-nowrap">{$row.add_time|ddatetime:1}</td>
                                    <td>{$row.username|default:"#{$row.userid}"|escape:'html'}</td>
                                    <td><span class="badge bg-body-secondary text-body-emphasis fw-normal">{$LANG->getModule("tx_{$row.type}")}</span></td>
                                    <td class="text-end fw-medium {if $row.amount gt 0}text-success{else}text-danger{/if}">{if $row.amount gt 0}+{/if}{$row.amount|money}</td>
                                    <td class="pe-3 small">{$row.note|escape:'html'}{if $row.admin_name}<div class="text-muted">{$LANG->getModule('by_admin', $row.admin_name)|escape:'html'}</div>{/if}{if $row.ref}<div class="text-muted"><code>{$row.ref|escape:'html'}</code></div>{/if}</td>
                                </tr>
                                {foreachelse}
                                <tr><td colspan="5" class="text-center text-muted py-5">{$LANG->getModule('no_data')}</td></tr>
                                {/foreach}
                            </tbody>
                            {else}
                            <thead class="table-light"><tr><th class="ps-3">{$LANG->getModule('topup_code')}</th><th>{$LANG->getModule('member')}</th><th class="text-end">{$LANG->getModule('amount')}</th><th>{$LANG->getModule('time')}</th><th>{$LANG->getModule('status')}</th><th class="pe-3"></th></tr></thead>
                            <tbody>
                                {foreach from=$ROWS item=row}
                                <tr>
                                    <td class="ps-3"><code>{$row.code|escape:'html'}</code>{if $row.gateway_ref}<div class="small text-muted">{$row.gateway_ref|escape:'html'}</div>{/if}</td>
                                    <td>{$row.username|default:"#{$row.userid}"|escape:'html'}</td>
                                    <td class="text-end">{$row.amount|money}{if $row.status eq 1 and $row.paid_amount neq $row.amount}<div class="small text-success">{$LANG->getModule('received')}: {$row.paid_amount|money}</div>{/if}</td>
                                    <td class="small">{$row.add_time|ddatetime:1}{if $row.paid_time}<div class="text-success">{$row.paid_time|ddatetime:1}</div>{/if}</td>
                                    <td><span class="badge {if $row.status eq 1}text-bg-success{elseif $row.status eq 0}text-bg-warning{else}text-bg-secondary{/if}">{$LANG->getModule("topup_status_{$row.status}")}</span></td>
                                    <td class="pe-3 text-end">{if $row.status neq 1}<button type="button" class="btn btn-sm btn-outline-success" data-aigw-action="markpaid" data-id="{$row.id}" data-confirm="{$LANG->getModule('confirm_markpaid')}" data-refresh="1">{$LANG->getModule('mark_paid')}</button>{/if}</td>
                                </tr>
                                {foreachelse}
                                <tr><td colspan="6" class="text-center text-muted py-5">{$LANG->getModule('no_data')}</td></tr>
                                {/foreach}
                            </tbody>
                            {/if}
                        </table>
                    </div>
                </div>
                {if $GENERATE_PAGE}<div class="card-footer">{$GENERATE_PAGE}</div>{/if}
            </div>
        </div>
        <div class="col-xl-4 order-1 order-xl-2">
            <div class="card mb-3">
                <div class="card-header fw-medium"><i class="fa-solid fa-scale-balanced me-1"></i> {$LANG->getModule('adjust_balance')}</div>
                <div class="card-body">
                    <form class="ajax-submit" method="post" action="{$FORM_ACTION}" novalidate>
                        <input type="hidden" name="checkss" value="{$CHECKSS}">
                        <input type="hidden" name="action" value="adjust">
                        <div class="mb-3">
                            <label class="form-label">{$LANG->getModule('member_username_email')}</label>
                            <input type="text" class="form-control" name="user" id="aigw-adjust-user" autocomplete="off">
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{$LANG->getModule('amount')}</label>
                            <div class="input-group"><input type="number" step="any" class="form-control" name="amount"><span class="input-group-text">{$CURRENCY}</span></div>
                            <div class="invalid-feedback"></div>
                            <div class="form-text">{$LANG->getModule('adjust_help')}</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{$LANG->getModule('note')}</label>
                            <input type="text" class="form-control" name="note" maxlength="250">
                        </div>
                        <button type="submit" class="btn btn-primary w-100"{if $BILLING_MODE eq 'none'} disabled{/if}>{$LANG->getModule('adjust_submit')}</button>
                    </form>
                </div>
            </div>
            <div class="card">
                <div class="card-header fw-medium"><i class="fa-solid fa-building-columns me-1"></i> {$LANG->getModule('sepay_setup')}</div>
                <div class="card-body small">
                    <p class="mb-2">{$LANG->getModule('sepay_setup_help')}</p>
                    <div class="input-group input-group-sm">
                        <input type="text" class="form-control font-monospace" readonly value="{$WEBHOOK_URL}" id="aigw-webhook-url" aria-label="Webhook URL">
                        <button type="button" class="btn btn-outline-primary" data-aigw-copy="#aigw-webhook-url"><i class="fa-solid fa-copy"></i></button>
                    </div>
                    <div class="text-muted mt-2">{$LANG->getModule('sepay_auth_note')}</div>
                </div>
            </div>
        </div>
    </div>
</div>
