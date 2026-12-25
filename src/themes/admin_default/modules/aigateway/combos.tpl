<div class="aigw-admin" data-checkss="{$CHECKSS}" data-action="{$FORM_ACTION}">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <div>
            <h2 class="h5 mb-0">{$LANG->getModule('menu_combos')}</h2>
            <div class="small text-muted">{$LANG->getModule('combos_intro')}</div>
        </div>
        <button type="button" class="btn btn-primary text-nowrap ms-auto" data-aigw-modal="#aigw-combo-modal" data-json='{literal}{"id":0,"status":1,"is_public":1,"strategy":"fallback","smart_policy":"smart","smart_threshold":80}{/literal}'><i class="fa-solid fa-plus"></i> {$LANG->getModule('combo_add')}</button>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">{$LANG->getModule('combo')}</th>
                            <th>{$LANG->getModule('combo_strategy')}</th>
                            <th>{$LANG->getModule('combo_models')}</th>
                            <th class="text-center">{$LANG->getModule('public')}</th>
                            <th class="text-center">{$LANG->getModule('status')}</th>
                            <th class="pe-3"></th>
                        </tr>
                    </thead>
                    <tbody>
                        {foreach from=$ROWS item=row}
                        <tr>
                            <td class="ps-3">
                                <div class="fw-medium">{$row.title|default:$row.name|escape:'html'}</div>
                                <code class="small">{$row.name|escape:'html'}</code>
                            </td>
                            <td class="small">
                                {$LANG->getModule("combo_strategy_`$row.strategy`")}
                                {if $row.strategy eq 'fusion' and $row.judge_model}<div class="text-muted">{$LANG->getModule('combo_judge')}: {$row.judge_model|escape:'html'}</div>{/if}
                                {if $row.strategy eq 'smart'}<div class="text-muted">{$LANG->getModule('combo_router')}: {$row.router_model|escape:'html'}</div><div class="text-muted">{$LANG->getModule("combo_policy_`$row.smart_policy`")}{if $row.smart_policy eq 'custom'} {$row.smart_threshold}%{/if}</div>{/if}
                            </td>
                            <td>
                                {foreach from=$row.list item=m}
                                <div class="small"><span class="text-muted">{$m@iteration}.</span> <code>{$m|escape:'html'}</code></div>
                                {/foreach}
                            </td>
                            <td class="text-center">{if $row.is_public}<i class="fa-solid fa-eye text-success"></i>{else}<i class="fa-solid fa-eye-slash text-muted"></i>{/if}</td>
                            <td class="text-center">
                                <div class="form-check form-switch d-inline-block mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" aria-label="{$LANG->getModule('status')}" data-aigw-action="toggle" data-id="{$row.id}"{if $row.status} checked{/if}>
                                </div>
                            </td>
                            <td class="pe-3 text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-secondary" aria-label="{$LANG->getModule('combo_edit')}" data-aigw-modal="#aigw-combo-modal" data-json="{$row.json|escape:'html'}"><i class="fa-solid fa-pen"></i></button>
                                <button type="button" class="btn btn-sm btn-outline-danger" aria-label="{$LANG->getGlobal('delete')}" data-aigw-action="delete" data-id="{$row.id}" data-confirm="{$LANG->getModule('confirm_delete')}" data-refresh="1"><i class="fa-solid fa-trash"></i></button>
                            </td>
                        </tr>
                        {foreachelse}
                        <tr><td colspan="6" class="text-center text-muted py-5">{$LANG->getModule('no_data')}</td></tr>
                        {/foreach}
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer small text-muted">{$LANG->getModule('combo_note')}</div>
    </div>
</div>

<div class="modal fade" id="aigw-combo-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content ajax-submit" method="post" action="{$FORM_ACTION}" novalidate>
            <input type="hidden" name="checkss" value="{$CHECKSS}">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="0">
            <div class="modal-header">
                <h5 class="modal-title">{$LANG->getModule('combo_edit')}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="aigw-c-name">{$LANG->getModule('combo_name')} <span class="text-danger">*</span></label>
                        <input type="text" class="form-control font-monospace" name="name" id="aigw-c-name" placeholder="coding-pro">
                        <div class="invalid-feedback"></div>
                        <div class="form-text">{$LANG->getModule('combo_name_help')}</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="aigw-c-title">{$LANG->getModule('title')}</label>
                        <input type="text" class="form-control" name="title" id="aigw-c-title">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="aigw-c-models">{$LANG->getModule('combo_models')} <span class="text-danger">*</span></label>
                        <select class="form-select mb-2" data-aigw-append="#aigw-c-models" aria-label="{$LANG->getModule('combo_models_pick')}">
                            <option value="">{$LANG->getModule('combo_models_pick')}</option>
                            {foreach from=$MODELS item=m}
                            <option value="{$m|escape:'html'}">{$m|escape:'html'}</option>
                            {/foreach}
                        </select>
                        <textarea class="form-control font-monospace" name="models" id="aigw-c-models" rows="5"></textarea>
                        <div class="invalid-feedback"></div>
                        <div class="form-text">{$LANG->getModule('combo_models_help')}</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="aigw-c-strategy">{$LANG->getModule('combo_strategy')}</label>
                        <select class="form-select" name="strategy" id="aigw-c-strategy">
                            {foreach from=$STRATEGIES item=s}
                            <option value="{$s}">{$LANG->getModule("combo_strategy_`$s`")}</option>
                            {/foreach}
                        </select>
                    </div>
                    <div class="col-md-6" data-aigw-when="#aigw-c-strategy=smart">
                        <label class="form-label" for="aigw-c-router">{$LANG->getModule('combo_router')} <span class="text-danger">*</span></label>
                        <input type="text" class="form-control font-monospace" name="router_model" id="aigw-c-router" placeholder="typesafe/jev-1.13">
                        <div class="invalid-feedback"></div>
                        <div class="form-text">{$LANG->getModule('combo_router_help')}</div>
                    </div>
                    <div class="col-md-6" data-aigw-when="#aigw-c-strategy=smart">
                        <label class="form-label" for="aigw-c-policy">{$LANG->getModule('combo_policy')}</label>
                        <select class="form-select" name="smart_policy" id="aigw-c-policy">
                            {foreach from=$POLICIES item=p}
                            <option value="{$p}">{$LANG->getModule("combo_policy_`$p`")}</option>
                            {/foreach}
                        </select>
                    </div>
                    <div class="col-md-6" data-aigw-when="#aigw-c-strategy=smart">
                        <label class="form-label" for="aigw-c-threshold">{$LANG->getModule('combo_threshold')}</label>
                        <input type="number" min="1" max="100" class="form-control" name="smart_threshold" id="aigw-c-threshold">
                        <div class="form-text">{$LANG->getModule('combo_threshold_help')}</div>
                    </div>
                    <div class="col-md-6" data-aigw-when="#aigw-c-strategy=fusion">
                        <label class="form-label" for="aigw-c-judge">{$LANG->getModule('combo_judge')}</label>
                        <input type="text" class="form-control font-monospace" name="judge_model" id="aigw-c-judge" list="aigw-c-judge-list">
                        <datalist id="aigw-c-judge-list">{foreach from=$MODELS item=m}<option value="{$m|escape:'html'}"></option>{/foreach}</datalist>
                        <div class="invalid-feedback"></div>
                        <div class="form-text">{$LANG->getModule('combo_judge_help')}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="aigw-c-weight">{$LANG->getModule('order')}</label>
                        <input type="number" min="0" class="form-control" name="weight" id="aigw-c-weight">
                    </div>
                    <div class="col-md-9 d-flex align-items-end gap-4">
                        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_public" value="1" id="aigw-c-public"><label class="form-check-label" for="aigw-c-public">{$LANG->getModule('public')}</label></div>
                        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="status" value="1" id="aigw-c-status"><label class="form-check-label" for="aigw-c-status">{$LANG->getModule('active')}</label></div>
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
<form class="aigw-admin ajax-submit mt-4" id="aigw-adapter-form" method="post" action="{$FORM_ACTION}" data-checkss="{$CHECKSS}" novalidate>
    <input type="hidden" name="checkss" value="{$CHECKSS}">
    <input type="hidden" name="action" value="adapter">
    <div class="card">
        <div class="card-header fw-medium">{$LANG->getModule('adapter_title')}</div>
        <div class="card-body">
            <div class="form-text mt-0 mb-3">{$LANG->getModule('adapter_intro')} {$LANG->getModule('adapter_models')}</div>
            <div class="row g-3">
                {foreach from=$POOLS key=cap item=pool}
                <div class="col-md-6 col-xxl-3">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" name="enabled_{$cap}" value="1" id="aigw-ad-{$cap}"{if $pool.enabled} checked{/if}>
                        <label class="form-check-label fw-medium" for="aigw-ad-{$cap}">{$LANG->getModule("adapter_`$cap`")}</label>
                    </div>
                    <textarea class="form-control font-monospace my-2" name="models_{$cap}" rows="3" spellcheck="false" aria-label="{$LANG->getModule("adapter_`$cap`")}">{"\n"|implode:$pool.models|escape:'html'}</textarea>
                    <div class="invalid-feedback"></div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="rotate_{$cap}" value="1" id="aigw-ad-r-{$cap}"{if $pool.round_robin} checked{/if}>
                        <label class="form-check-label" for="aigw-ad-r-{$cap}">{$LANG->getModule('adapter_rotate')}</label>
                    </div>
                </div>
                {/foreach}
            </div>
        </div>
        <div class="card-footer"><button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> {$LANG->getGlobal('save')}</button></div>
    </div>
</form>
