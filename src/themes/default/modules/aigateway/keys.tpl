<div class="aigw aigw-app aigw-shell" id="aigw-app" data-action="{$FORM_ACTION}" data-checkss="{$CHECKSS}">
    {include file='sidebar.tpl'}
    <div class="aigw-shell-main">
        {include file='topbar.tpl'}
        <div class="aigw-shell-content">
                <div class="aigw-pagehead">
                    <div>
                        <h1>{$LANG->getModule('api_keys')} <span class="aigw-count">{$KEYS|count}/{$MAX_KEYS}</span></h1>
                        <p>{$LANG->getModule('page_keys_desc')}</p>
                    </div>
                    <div class="aigw-pagehead-actions">
                        <button type="button" class="btn aigw-btn-primary" data-bs-toggle="modal" data-bs-target="#aigw-create-key">{'plus'|icon} {$LANG->getModule('key_create')}</button>
                    </div>
                </div>

                <div class="aigw-notice aigw-notice-info">
                    {'lock'|icon}
                    <div>{$LANG->getModule('keys_security_note')}</div>
                </div>

                <div class="aigw-panel">
                    {if empty($KEYS)}
                    <div class="aigw-panel-body">
                        <div class="aigw-empty aigw-empty-lg">
                            {'key'|icon}
                            <p>{$LANG->getModule('no_keys')}</p>
                            <button type="button" class="btn aigw-btn-primary" data-bs-toggle="modal" data-bs-target="#aigw-create-key">{'plus'|icon} {$LANG->getModule('key_create_first')}</button>
                        </div>
                    </div>
                    {else}
                    <div class="table-responsive">
                        <table class="table aigw-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>{$LANG->getModule('key_name')}</th>
                                    <th>{$LANG->getModule('key')}</th>
                                    <th>{$LANG->getModule('limits')}</th>
                                    <th class="text-end">{$LANG->getModule('spent')}</th>
                                    <th>{$LANG->getModule('last_used')}</th>
                                    <th class="text-end"><span class="visually-hidden">{$LANG->getModule('actions')}</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                {foreach from=$KEYS item=k}
                                <tr>
                                    <td>
                                        <div class="aigw-cell-title">{$k.title|escape:'html'}</div>
                                        <span class="aigw-pill aigw-pill-{$k.status_class}">{if $k.expired}{$LANG->getModule('key_expired')}{else}{$LANG->getModule("key_status_`$k.status`")}{/if}</span>
                                    </td>
                                    <td><code class="aigw-hint">{$k.key_hint|escape:'html'}</code></td>
                                    <td class="aigw-cell-muted">
                                        <div>{$k.rpm_limit|dnumber} rpm · {$k.concurrency_limit|dnumber} {$LANG->getModule('concurrent')}</div>
                                        {if $k.daily_limit > 0}<div>{$LANG->getModule('per_day')}: {$k.day_cost_now|money} / {$k.daily_limit|money}</div>{/if}
                                        {if $k.monthly_limit > 0}<div>{$LANG->getModule('per_month')}: {$k.month_cost_now|money} / {$k.monthly_limit|money}</div>{/if}
                                        {if not empty($k.allowed_models)}<div>{'filter'|icon} {$k.allowed_models|escape:'html'|truncate:40}</div>{/if}
                                    </td>
                                    <td class="text-end">
                                        <div class="aigw-cell-title">{$k.total_cost|money}</div>
                                        <small class="aigw-cell-muted">{$k.total_requests|dnumber} req</small>
                                    </td>
                                    <td class="aigw-cell-muted">{if $k.last_used}{$k.last_used|dtime:'d/m/Y H:i'}{else}{$LANG->getModule('never_used')}{/if}</td>
                                    <td class="text-end text-nowrap">
                                        {if $k.status neq 2}
                                        <button type="button" class="aigw-iconbtn" data-aigw-action="toggle" data-id="{$k.id}" title="{if $k.status eq 1}{$LANG->getModule('key_disable')}{else}{$LANG->getModule('key_enable')}{/if}" aria-label="{if $k.status eq 1}{$LANG->getModule('key_disable')}{else}{$LANG->getModule('key_enable')}{/if}">{if $k.status eq 1}{'pause'|icon}{else}{'play'|icon}{/if}</button>
                                        {/if}
                                        <button type="button" class="aigw-iconbtn aigw-iconbtn-danger" data-aigw-action="delete" data-id="{$k.id}" data-confirm="{$LANG->getModule('key_delete_confirm')}" title="{$LANG->getGlobal('delete')}" aria-label="{$LANG->getGlobal('delete')}">{'trash'|icon}</button>
                                    </td>
                                </tr>
                                {/foreach}
                            </tbody>
                        </table>
                    </div>
                    {/if}
                </div>

                <div class="aigw-panel">
                    <div class="aigw-panel-head"><h2>{$LANG->getModule('quickstart')}</h2><a href="{$URLS.docs}" class="aigw-link">{$LANG->getModule('nav_docs')} {'arrow-right'|icon}</a></div>
                    <div class="aigw-panel-body">{include file='quickstart.tpl'}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="aigw-create-key" tabindex="-1" aria-labelledby="aigw-create-key-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content aigw-modal" data-aigw-form="create" novalidate>
                <div class="modal-header">
                    <h3 class="modal-title" id="aigw-create-key-title">{'key'|icon} {$LANG->getModule('key_create')}</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{$LANG->getGlobal('close')}"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="aigw-key-title" class="form-label">{$LANG->getModule('key_name')} <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="aigw-key-title" name="title" maxlength="100" placeholder="{$LANG->getModule('key_name_placeholder')}" required>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-6">
                            <label for="aigw-key-daily" class="form-label">{$LANG->getModule('daily_limit')}</label>
                            <input type="number" min="0" step="any" class="form-control" id="aigw-key-daily" name="daily_limit" placeholder="0">
                        </div>
                        <div class="col-6">
                            <label for="aigw-key-monthly" class="form-label">{$LANG->getModule('monthly_limit')}</label>
                            <input type="number" min="0" step="any" class="form-control" id="aigw-key-monthly" name="monthly_limit" placeholder="0">
                        </div>
                        <div class="col-12"><div class="form-text">{$LANG->getModule('limit_zero_hint')}</div></div>
                    </div>
                    <div>
                        <label for="aigw-key-models" class="form-label">{$LANG->getModule('allowed_models')}</label>
                        <textarea class="form-control font-monospace" id="aigw-key-models" name="allowed_models" rows="2" placeholder="claude-*&#10;gpt-5-mini"></textarea>
                        <div class="form-text">{$LANG->getModule('allowed_models_hint')}</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">{$LANG->getGlobal('cancel')}</button>
                    <button type="submit" class="btn aigw-btn-primary">{'sparkles'|icon} {$LANG->getModule('key_create')}</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="aigw-new-key" tabindex="-1" aria-labelledby="aigw-new-key-title" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content aigw-modal">
                <div class="modal-header border-0">
                    <h3 class="modal-title" id="aigw-new-key-title"><span class="text-success">{'check-circle'|icon}</span> {$LANG->getModule('key_created')}</h3>
                </div>
                <div class="modal-body pt-0">
                    <div class="aigw-notice aigw-notice-warn">{'eye-off'|icon}<div>{$LANG->getModule('key_show_once')}</div></div>
                    <div class="input-group">
                        <input type="text" class="form-control font-monospace" id="aigw-new-key-value" readonly>
                        <button class="btn aigw-btn-primary" type="button" data-copy="#aigw-new-key-value">{'copy'|icon} {$LANG->getModule('copy')}</button>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light" data-aigw-reload>{$LANG->getModule('key_saved_close')}</button>
                </div>
            </div>
        </div>
    </div>
</div>
