<div class="aigw-admin" data-checkss="{$CHECKSS}" data-action="{$FORM_ACTION}">
    {if $BILLING_MODE eq 'none'}
    <div class="alert alert-warning"><i class="fa-solid fa-triangle-exclamation"></i> {$LANG->getModule('billing_none_note')} <a href="{$CONFIG_URL}">{$LANG->getModule('menu_config')}</a></div>
    {/if}
    <div class="row g-3">
        <div class="col-xl-5">
            <div class="card">
                <div class="card-header fw-medium"><i class="fa-solid fa-hand-holding-dollar me-1"></i> {$LANG->getModule('menu_deposit')}</div>
                <div class="card-body">
                    <form id="aigw-dep-form" method="post" action="{$FORM_ACTION}" novalidate data-confirm-add="{$LANG->getModule('dep_confirm_add')|escape:'html'}" data-confirm-sub="{$LANG->getModule('dep_confirm_sub')|escape:'html'}" data-choose="{$LANG->getModule('dep_choose_user')|escape:'html'}" data-currency="{$CURRENCY|escape:'html'}">
                        <div class="mb-3">
                            <label class="form-label" for="aigw-dep-user">{$LANG->getModule('dep_user')}</label>
                            <div class="input-group">
                                <input type="text" class="form-control" name="user" id="aigw-dep-user" value="{$PRESET.username|default:''|escape:'html'}" placeholder="{$LANG->getModule('dep_user_ph')}" autocomplete="off">
                                <button type="button" class="btn btn-outline-primary" id="aigw-dep-pick" data-url="{$PICK_URL}" title="{$LANG->getModule('dep_pick')}"><i class="fa-solid fa-users"></i> {$LANG->getModule('dep_pick')}</button>
                                <div class="invalid-feedback"></div>
                            </div>
                            <div class="form-text">{$LANG->getModule('dep_user_help')}</div>
                        </div>

                        <div class="border rounded p-3 mb-3 bg-body-tertiary{if empty($PRESET)} d-none{/if}" id="aigw-dep-info">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary text-white fw-semibold" style="width:36px;height:36px" data-f="initial">{$PRESET.initial|default:''|escape:'html'}</span>
                                <div class="min-w-0">
                                    <div class="fw-medium text-truncate"><span data-f="username">{$PRESET.username|default:''|escape:'html'}</span> <span class="text-muted small">#<span data-f="userid">{$PRESET.userid|default:''}</span></span></div>
                                    <div class="small text-muted text-truncate"><span data-f="full_name">{$PRESET.full_name|default:''|escape:'html'}</span> &middot; <span data-f="email">{$PRESET.email|default:''|escape:'html'}</span></div>
                                </div>
                            </div>
                            <div class="row g-2 small">
                                <div class="col-4"><div class="text-muted">{$LANG->getModule('balance')}</div><div class="fw-semibold fs-6{if !empty($PRESET.negative)} text-danger{/if}" data-f="balance">{$PRESET.balance|default:''}</div></div>
                                <div class="col-4"><div class="text-muted">{$LANG->getModule('sum_topup')}</div><div class="fw-medium" data-f="total_topup">{$PRESET.total_topup|default:''}</div></div>
                                <div class="col-4"><div class="text-muted">{$LANG->getModule('sum_spent')}</div><div class="fw-medium" data-f="total_spent">{$PRESET.total_spent|default:''}</div></div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <div class="btn-group w-100" role="group" aria-label="{$LANG->getModule('dep_kind')}">
                                <input type="radio" class="btn-check" name="kind" id="aigw-dep-add" value="add" checked>
                                <label class="btn btn-outline-success" for="aigw-dep-add"><i class="fa-solid fa-plus"></i> {$LANG->getModule('dep_add')}</label>
                                <input type="radio" class="btn-check" name="kind" id="aigw-dep-sub" value="sub">
                                <label class="btn btn-outline-danger" for="aigw-dep-sub"><i class="fa-solid fa-minus"></i> {$LANG->getModule('dep_sub')}</label>
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="aigw-dep-amount">{$LANG->getModule('amount')}</label>
                            <div class="input-group">
                                <input type="number" step="any" min="0" class="form-control" name="amount" id="aigw-dep-amount">
                                <span class="input-group-text">{$CURRENCY}</span>
                                <div class="invalid-feedback"></div>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-1 mb-3">
                            {foreach from=$QUICK item=q}
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-aigw-dep-quick="{$q}">{$q|dnumber}</button>
                            {/foreach}
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="aigw-dep-note">{$LANG->getModule('note')}</label>
                            <input type="text" class="form-control" name="note" id="aigw-dep-note" maxlength="250" placeholder="{$LANG->getModule('dep_note_ph')}">
                        </div>
                        <button type="submit" class="btn btn-primary w-100"{if $BILLING_MODE eq 'none'} disabled{/if}><i class="fa-solid fa-check" data-icon="fa-check"></i> {$LANG->getModule('dep_submit')}</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-xl-7">
            <div class="card">
                <div class="card-header d-flex align-items-center justify-content-between gap-2">
                    <span class="fw-medium"><i class="fa-solid fa-clock-rotate-left me-1"></i> {$LANG->getModule('dep_history')}{if !empty($PRESET)}: {$PRESET.username|escape:'html'}{/if}</span>
                    <a class="small" href="{$BILLING_URL}">{$LANG->getModule('menu_billing')}</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th class="ps-3">{$LANG->getModule('time')}</th><th>{$LANG->getModule('member')}</th><th class="text-end">{$LANG->getModule('amount')}</th><th class="text-end">{$LANG->getModule('dep_balance_after')}</th><th>{$LANG->getModule('note')}</th><th class="pe-3">{$LANG->getModule('dep_admin')}</th></tr></thead>
                        <tbody>
                            {foreach from=$ROWS item=row}
                            <tr>
                                <td class="ps-3 text-nowrap small">{$row.add_time|ddatetime}</td>
                                <td><a href="{$FORM_ACTION}&amp;user={$row.username|default:''|escape:'url'}">{$row.username|default:"#{$row.userid}"|escape:'html'}</a></td>
                                <td class="text-end fw-medium {if $row.amount lt 0}text-danger{else}text-success{/if}">{if $row.amount gt 0}+{/if}{$row.amount|money}</td>
                                <td class="text-end">{$row.balance_after|money}</td>
                                <td class="small">{$row.note|escape:'html'}</td>
                                <td class="pe-3 small">{$row.admin_name|default:'-'|escape:'html'}</td>
                            </tr>
                            {foreachelse}
                            <tr><td colspan="6" class="text-center text-muted py-4">{$LANG->getModule('dep_empty')}</td></tr>
                            {/foreach}
                        </tbody>
                    </table>
                </div>
                {if $GENERATE_PAGE}<div class="card-footer">{$GENERATE_PAGE}</div>{/if}
            </div>
        </div>
    </div>
</div>
