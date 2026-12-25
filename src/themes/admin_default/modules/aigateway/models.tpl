<div class="aigw-admin" data-checkss="{$CHECKSS}" data-action="{$FORM_ACTION}">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <div>
            <h2 class="h5 mb-0">{$LANG->getModule('menu_models')}</h2>
            <div class="small text-muted">{$LANG->getModule('models_intro', $CONFIG.price_markup, $CURRENCY)}</div>
        </div>
        <div class="ms-auto d-flex gap-2">
            <input type="search" class="form-control" data-aigw-filter="#aigw-models-table" placeholder="{$LANG->getModule('search')}" aria-label="{$LANG->getModule('search')}">
            <button type="button" class="btn btn-primary text-nowrap" data-aigw-modal="#aigw-model-modal" data-json='{literal}{"id":0,"status":1,"is_public":1}{/literal}'><i class="fa-solid fa-plus"></i> {$LANG->getModule('model_add')}</button>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="aigw-models-table">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">{$LANG->getModule('model')}</th>
                            <th class="text-end">{$LANG->getModule('price_input')}</th>
                            <th class="text-end">{$LANG->getModule('price_output')}</th>
                            <th class="text-end">{$LANG->getModule('price_cache')}</th>
                            <th class="text-end">{$LANG->getModule('sell_price')}</th>
                            <th class="text-center">{$LANG->getModule('public')}</th>
                            <th class="text-center">{$LANG->getModule('status')}</th>
                            <th class="pe-3"></th>
                        </tr>
                    </thead>
                    <tbody>
                        {foreach from=$ROWS item=row}
                        <tr>
                            <td class="ps-3">
                                <div class="fw-medium">{$row.title|default:$row.model|escape:'html'}</div>
                                <code class="small">{$row.model|escape:'html'}</code>
                                {if $row.kind}<span class="badge text-bg-info fw-normal ms-1">{$LANG->getModule("kind_`$row.kind`")}</span>{/if}
                                {if $row.vendor}<span class="badge bg-body-secondary text-body-emphasis fw-normal ms-1">{$row.vendor|escape:'html'}</span>{/if}
                            </td>
                            <td class="text-end">${$row.price_input|floatval}</td>
                            <td class="text-end">${$row.price_output|floatval}</td>
                            <td class="text-end small text-muted">${$row.price_cache_write|floatval} / ${$row.price_cache_read|floatval}</td>
                            <td class="text-end small">{$row.sell_input|money} / {$row.sell_output|money}{if $row.price_unit > 0}<div class="text-muted">{$row.sell_unit|money} / {$LANG->getModule("unit_`$row.kind|default:'any'`")}</div>{/if}</td>
                            <td class="text-center">{if $row.is_public}<i class="fa-solid fa-eye text-success"></i>{else}<i class="fa-solid fa-eye-slash text-muted"></i>{/if}</td>
                            <td class="text-center">
                                <div class="form-check form-switch d-inline-block mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" aria-label="{$LANG->getModule('status')}" data-aigw-action="toggle" data-id="{$row.id}"{if $row.status} checked{/if}>
                                </div>
                            </td>
                            <td class="pe-3 text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-aigw-modal="#aigw-model-modal" data-json="{$row.json|escape:'html'}"><i class="fa-solid fa-pen"></i></button>
                                <button type="button" class="btn btn-sm btn-outline-danger" data-aigw-action="delete" data-id="{$row.id}" data-confirm="{$LANG->getModule('confirm_delete')}" data-refresh="1"><i class="fa-solid fa-trash"></i></button>
                            </td>
                        </tr>
                        {foreachelse}
                        <tr><td colspan="8" class="text-center text-muted py-5">{$LANG->getModule('no_data')}</td></tr>
                        {/foreach}
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer small text-muted">{$LANG->getModule('price_note')}</div>
    </div>
</div>

<div class="modal fade" id="aigw-model-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content ajax-submit" method="post" action="{$FORM_ACTION}" novalidate>
            <input type="hidden" name="checkss" value="{$CHECKSS}">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="0">
            <div class="modal-header">
                <h5 class="modal-title">{$LANG->getModule('model_edit')}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">{$LANG->getModule('model')} <span class="text-danger">*</span></label>
                        <input type="text" class="form-control font-monospace" name="model" placeholder="gpt-4o-mini">
                        <div class="invalid-feedback"></div>
                        <div class="form-text">{$LANG->getModule('model_help')}</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">{$LANG->getModule('title')}</label>
                        <input type="text" class="form-control" name="title">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{$LANG->getModule('vendor')}</label>
                        <input type="text" class="form-control" name="vendor" placeholder="openai">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">{$LANG->getModule('price_input')}</label>
                        <div class="input-group"><span class="input-group-text">$</span><input type="number" step="0.000001" min="0" class="form-control" name="price_input"></div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">{$LANG->getModule('price_output')}</label>
                        <div class="input-group"><span class="input-group-text">$</span><input type="number" step="0.000001" min="0" class="form-control" name="price_output"></div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">{$LANG->getModule('price_cache_write')}</label>
                        <div class="input-group"><span class="input-group-text">$</span><input type="number" step="0.000001" min="0" class="form-control" name="price_cache_write"></div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">{$LANG->getModule('price_cache_read')}</label>
                        <div class="input-group"><span class="input-group-text">$</span><input type="number" step="0.000001" min="0" class="form-control" name="price_cache_read"></div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="aigw-m-kind">{$LANG->getModule('model_kind')}</label>
                        <select class="form-select" name="kind" id="aigw-m-kind">
                            <option value="">{$LANG->getModule('kind_chat')}</option>
                            {foreach from=$KINDS item=k}<option value="{$k}">{$LANG->getModule("kind_`$k`")}</option>{/foreach}
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">{$LANG->getModule('price_unit')}</label>
                        <div class="input-group"><span class="input-group-text">$</span><input type="number" step="0.000001" min="0" class="form-control" name="price_unit"></div>
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label">{$LANG->getModule('context_window')}</label>
                        <input type="number" min="0" class="form-control" name="context_window">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label">{$LANG->getModule('order')}</label>
                        <input type="number" min="0" class="form-control" name="weight">
                    </div>
                    <div class="col-md-6 d-flex align-items-end gap-4">
                        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_public" value="1" id="aigw-m-public"><label class="form-check-label" for="aigw-m-public">{$LANG->getModule('public')}</label></div>
                        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="status" value="1" id="aigw-m-status"><label class="form-check-label" for="aigw-m-status">{$LANG->getModule('active')}</label></div>
                    </div>
                </div>
                <div class="form-text mt-3">{$LANG->getModule('price_per_million')} {$LANG->getModule('price_unit_help')}</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{$LANG->getGlobal('cancel')}</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> {$LANG->getGlobal('save')}</button>
            </div>
        </form>
    </div>
</div>
