{extends file='shell.tpl'}
{block name=attrs}data-action="{$FORM_ACTION}" data-checkss="{$CHECKSS}" data-network-error="{$LANG->getModule('network_error')}"{/block}
{block name=content}
<div class="aigw-page-head">
    <div class="aigw-page-head-main">
        <div class="aigw-page-title-row"><h1 class="aigw-page-title">{$LANG->getModule('api_keys')}</h1><span class="aigw-panel-count">{$KEYS|count}/{$MAX_KEYS}</span></div>
        <p class="aigw-page-desc">{$LANG->getModule('page_keys_desc')}</p>
    </div>
    <div class="aigw-page-head-actions"><button type="button" class="aigw-btn aigw-btn-primary" data-bs-toggle="modal" data-bs-target="#aigw-create-key">{'plus'|icon} {$LANG->getModule('key_create')}</button></div>
</div>

<div class="aigw-notice aigw-notice-info">{'lock'|icon}<div>{$LANG->getModule('keys_security_note')}</div></div>

<div class="aigw-panel">
    {if empty($KEYS)}
    <div class="aigw-panel-body">
        <div class="aigw-empty-state">
            {'key'|icon}
            <h3>{$LANG->getModule('no_keys')}</h3>
            <p>{$LANG->getModule('no_keys_desc')}</p>
            <button type="button" class="aigw-btn aigw-btn-primary" data-bs-toggle="modal" data-bs-target="#aigw-create-key">{'plus'|icon} {$LANG->getModule('key_create_first')}</button>
        </div>
    </div>
    {else}
    <div class="aigw-k-head"><span>{$LANG->getModule('key_name')}</span><span>{$LANG->getModule('key')}</span><span>{$LANG->getModule('limits')}</span><span class="r">{$LANG->getModule('spent')}</span><span>{$LANG->getModule('last_used')}</span><span class="r">{$LANG->getModule('actions')}</span></div>
    {foreach from=$KEYS item=k}
    {capture assign=toggle_label}{if $k.status eq 1}{$LANG->getModule('key_disable')}{else}{$LANG->getModule('key_enable')}{/if}{/capture}
    <div class="aigw-k-row">
        <div class="aigw-k-name-cell"><div class="aigw-k-title">{$k.title|escape:'html':'UTF-8':false}</div>{include file='key_status.tpl'}</div>
        <div class="aigw-k-hint-cell"><span class="aigw-k-lbl-m">{$LANG->getModule('key')}</span><code class="aigw-k-hint">{$k.key_hint|escape:'html'}</code></div>
        <div class="aigw-k-limits">
            <span class="aigw-k-lbl-m">{$LANG->getModule('limits')}</span>
            <div>{$k.rpm_limit|dnumber} rpm · {$k.concurrency_limit|dnumber} {$LANG->getModule('concurrent')}</div>
            {if $k.daily_limit > 0}<div>{$LANG->getModule('per_day')}: {$k.day_cost_now|money} / {$k.daily_limit|money}</div>{/if}
            {if $k.monthly_limit > 0}<div>{$LANG->getModule('per_month')}: {$k.month_cost_now|money} / {$k.monthly_limit|money}</div>{/if}
            {if not empty($k.allowed_models)}<div>Model: <code title="{$k.allowed_models|escape:'html'}">{$k.allowed_models|regex_replace:'/\s*[\r\n,]+\s*/':', '|truncate:80|escape:'html'}</code></div>{/if}
        </div>
        <div class="aigw-k-spent-box"><div><span class="aigw-k-lbl-m">{$LANG->getModule('spent')}</span><div class="aigw-k-spent-val">{$k.total_cost|money}</div></div><div class="aigw-k-spent-sub">{$k.total_requests|dnumber} req</div></div>
        <div class="aigw-k-last-cell"><span class="aigw-k-lbl-m">{$LANG->getModule('last_used')}</span>{if $k.last_used}{$k.last_used|dtime:'d/m/Y H:i'}{else}{$LANG->getModule('never_used')}{/if}</div>
        <div class="aigw-k-actions">
            {if $k.status neq 2}
            <button type="button" class="aigw-icon-btn" data-aigw-action="toggle" data-id="{$k.id}" title="{$toggle_label}" aria-label="{$toggle_label}: {$k.title|escape:'html':'UTF-8':false}">{if $k.status eq 1}{'pause'|icon}{else}{'play'|icon}{/if}</button>
            {/if}
            <button type="button" class="aigw-icon-btn is-danger" data-bs-toggle="modal" data-bs-target="#aigw-delete-key" data-id="{$k.id}" data-title="{$k.title|escape:'html':'UTF-8':false}" title="{$LANG->getGlobal('delete')}" aria-label="{$LANG->getGlobal('delete')}: {$k.title|escape:'html':'UTF-8':false}">{'trash'|icon}</button>
        </div>
    </div>
    {/foreach}
    {/if}
</div>

{include file='quickstart_panel.tpl'}
{/block}
{block name=modals}
<div class="modal fade" id="aigw-create-key" tabindex="-1" aria-labelledby="aigw-create-key-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content aigw-modal" method="post" action="{$FORM_ACTION}" data-aigw-form="create" novalidate>
            <div class="aigw-modal-head">
                <h3 id="aigw-create-key-title">{$LANG->getModule('key_create_t')}</h3>
                <button type="button" class="aigw-icon-btn" data-bs-dismiss="modal" aria-label="{$LANG->getGlobal('close')}">{'x'|icon}</button>
            </div>
            <div class="aigw-modal-body">
                <div class="aigw-field">
                    <label for="aigw-key-title" class="aigw-field-label">{$LANG->getModule('key_name')} <span class="req">*</span></label>
                    <input type="text" class="aigw-input" id="aigw-key-title" name="title" maxlength="100" placeholder="{$LANG->getModule('key_name_placeholder')}" aria-describedby="aigw-key-title-err" autocomplete="off" required>
                    <div class="aigw-field-error" id="aigw-key-title-err" role="alert"></div>
                </div>
                <div class="aigw-field">
                    <div class="aigw-modal-row-2">
                        <div class="aigw-field">
                            <label for="aigw-key-daily" class="aigw-field-label">{$LANG->getModule('daily_limit')} ({$CURRENCY})</label>
                            <input type="number" min="0" step="any" class="aigw-input mono" id="aigw-key-daily" name="daily_limit" placeholder="0" aria-describedby="aigw-key-limit-hint">
                        </div>
                        <div class="aigw-field">
                            <label for="aigw-key-monthly" class="aigw-field-label">{$LANG->getModule('monthly_limit')} ({$CURRENCY})</label>
                            <input type="number" min="0" step="any" class="aigw-input mono" id="aigw-key-monthly" name="monthly_limit" placeholder="0" aria-describedby="aigw-key-limit-hint">
                        </div>
                    </div>
                    <div class="aigw-field-hint" id="aigw-key-limit-hint">{$LANG->getModule('limit_zero_hint')}</div>
                </div>
                <div class="aigw-field">
                    <label for="aigw-key-models" class="aigw-field-label">{$LANG->getModule('allowed_models')}</label>
                    <textarea class="aigw-textarea" id="aigw-key-models" name="allowed_models" rows="2" placeholder="claude-*&#10;gpt-5-mini" aria-describedby="aigw-key-models-hint"></textarea>
                    <div class="aigw-field-hint" id="aigw-key-models-hint">{$LANG->getModule('allowed_models_hint')}</div>
                </div>
            </div>
            <div class="aigw-modal-foot">
                <button type="button" class="aigw-btn aigw-btn-secondary" data-bs-dismiss="modal">{$LANG->getGlobal('cancel')}</button>
                <button type="submit" class="aigw-btn aigw-btn-primary" data-busy-text="{$LANG->getModule('key_creating')}">{$LANG->getModule('key_create')}</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="aigw-new-key" tabindex="-1" aria-labelledby="aigw-new-key-title" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content aigw-modal">
            <div class="aigw-modal-head"><h3 id="aigw-new-key-title">{$LANG->getModule('key_created')}</h3></div>
            <div class="aigw-modal-body">
                <div class="aigw-notice aigw-notice-warn">{'eye-off'|icon}<div>{$LANG->getModule('key_show_once')}</div></div>
                <div class="aigw-input-group">
                    <input type="text" class="aigw-input mono" id="aigw-new-key-value" aria-labelledby="aigw-new-key-title" readonly>
                    <button class="aigw-btn aigw-btn-primary" type="button" data-copy="#aigw-new-key-value" data-copied="{$LANG->getModule('copied')}" data-copy-failed="{$LANG->getModule('copy_failed')}">{'copy'|icon} {$LANG->getModule('copy')}</button>
                </div>
            </div>
            <div class="aigw-modal-foot"><button type="button" class="aigw-btn aigw-btn-secondary" data-aigw-reload>{$LANG->getModule('key_saved_close')}</button></div>
        </div>
    </div>
</div>

<div class="modal fade" id="aigw-delete-key" tabindex="-1" aria-labelledby="aigw-delete-key-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content aigw-modal">
            <div class="aigw-modal-head">
                <h3 id="aigw-delete-key-title">{$LANG->getModule('key_delete_t')}</h3>
                <button type="button" class="aigw-icon-btn" data-bs-dismiss="modal" aria-label="{$LANG->getGlobal('close')}">{'x'|icon}</button>
            </div>
            <div class="aigw-modal-body"><p class="aigw-modal-text">{$LANG->getModule('key_delete_ask', '<strong data-aigw-delete-name></strong>')}</p></div>
            <div class="aigw-modal-foot">
                <button type="button" class="aigw-btn aigw-btn-secondary" data-bs-dismiss="modal">{$LANG->getGlobal('cancel')}</button>
                <button type="button" class="aigw-btn aigw-btn-danger" data-aigw-action="delete" data-id="">{$LANG->getModule('key_delete')}</button>
            </div>
        </div>
    </div>
</div>
{/block}
