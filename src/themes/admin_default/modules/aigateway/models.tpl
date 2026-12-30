<div class="aigw-admin" data-checkss="{$CHECKSS}" data-action="{$FORM_ACTION}">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <div>
            <h2 class="h5 mb-0">{$LANG->getModule('menu_models')}</h2>
            <div class="small text-muted">{$LANG->getModule('models_intro')}</div>
        </div>
        <div class="ms-auto d-flex gap-2">
            <a href="{$CONSOLE_URL}" class="btn btn-outline-secondary text-nowrap">{$LANG->getModule('open_models')}</a>
            <input type="search" class="form-control" data-aigw-filter="#aigw-models-table" placeholder="{$LANG->getModule('search')}" aria-label="{$LANG->getModule('search')}">
            <button type="button" class="btn btn-primary text-nowrap" data-aigw-modal="#aigw-model-modal" data-json='{literal}{"model":"","kind":"image"}{/literal}'><i class="fa-solid fa-plus"></i> {$LANG->getModule('model_add')}</button>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="aigw-models-table">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">{$LANG->getModule('model')}</th>
                            <th>{$LANG->getModule('model_kind')}</th>
                            <th class="text-end">{$LANG->getModule('price_unit')}</th>
                            <th class="text-end">{$LANG->getModule('price_input')}</th>
                            <th class="text-end">{$LANG->getModule('price_output')}</th>
                            <th class="pe-3"></th>
                        </tr>
                    </thead>
                    <tbody>
                        {foreach from=$ROWS item=row}
                        <tr>
                            <td class="ps-3"><code>{$row.model|escape:'html'}</code></td>
                            <td>{$LANG->getModule("kind_`$row.kind`")}</td>
                            <td class="text-end">${$row.price_unit} / {$LANG->getModule("unit_`$row.kind`")}</td>
                            <td class="text-end">${$row.price_input}</td>
                            <td class="text-end">${$row.price_output}</td>
                            <td class="pe-3 text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-aigw-modal="#aigw-model-modal" data-json="{$row.json|escape:'html'}"><i class="fa-solid fa-pen"></i></button>
                                <button type="button" class="btn btn-sm btn-outline-danger" data-aigw-action="delete" data-id="{$row.model|escape:'html'}" data-confirm="{$LANG->getModule('confirm_delete')}" data-refresh="1"><i class="fa-solid fa-trash"></i></button>
                            </td>
                        </tr>
                        {foreachelse}
                        <tr><td colspan="6" class="text-center text-muted py-5">{$LANG->getModule('no_data')}</td></tr>
                        {/foreach}
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="aigw-model-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content ajax-submit" method="post" action="{$FORM_ACTION}" novalidate>
            <input type="hidden" name="checkss" value="{$CHECKSS}">
            <input type="hidden" name="action" value="save">
            <div class="modal-header">
                <h5 class="modal-title">{$LANG->getModule('model_edit')}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">{$LANG->getModule('model')} <span class="text-danger">*</span></label>
                        <input type="text" class="form-control font-monospace" name="model" placeholder="gpt-image-1">
                        <div class="invalid-feedback"></div>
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
                        <label class="form-label" for="aigw-m-kind">{$LANG->getModule('model_kind')}</label>
                        <select class="form-select" name="kind" id="aigw-m-kind">
                            {foreach from=$KINDS item=k}<option value="{$k}">{$LANG->getModule("kind_`$k`")}</option>{/foreach}
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">{$LANG->getModule('price_unit')}</label>
                        <div class="input-group"><span class="input-group-text">$</span><input type="number" step="0.000001" min="0" class="form-control" name="price_unit"></div>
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
