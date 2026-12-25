<form class="aigw-admin ajax-submit" id="aigw-saver-form" method="post" action="{$FORM_ACTION}" data-checkss="{$CHECKSS}" novalidate>
    <input type="hidden" name="checkss" value="{$CHECKSS}">
    <input type="hidden" name="presets" value="{$CONFIG.prompt_presets|escape:'html'}">
    <h2 class="h5 mb-0">{$LANG->getModule('menu_saver')}</h2>
    <div class="small text-muted mb-3">{$LANG->getModule('saver_intro')}</div>
    <div class="card mb-3">
        <div class="card-body">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" name="rtk_enabled" value="1" id="aigw-s-rtk"{if $CONFIG.rtk_enabled} checked{/if}>
                <label class="form-check-label fw-medium" for="aigw-s-rtk">{$LANG->getModule('saver_rtk')}</label>
            </div>
            <div class="form-text mb-3">{$LANG->getModule('saver_rtk_help')}</div>
            <div class="row g-3">
                {foreach from=$SAVERS key=saver item=levels}
                {assign var=field value="`$saver`_level"}
                <div class="col-md-6">
                    <label class="form-label fw-medium" for="aigw-s-{$saver}">{$LANG->getModule("saver_`$saver`")}</label>
                    <select class="form-select" name="{$field}" id="aigw-s-{$saver}">
                        <option value="">{$LANG->getModule('saver_off')}</option>
                        {foreach from=$levels item=l}
                        <option value="{$l}"{if $CONFIG.$field eq $l} selected{/if}>{$LANG->getModule("level_`$l`")}</option>
                        {/foreach}
                    </select>
                    <div class="form-text">{$LANG->getModule("saver_`$saver`_help")}</div>
                </div>
                {/foreach}
            </div>
        </div>
        <div class="card-footer small text-muted">{$LANG->getModule('saver_header')}</div>
    </div>
    <div class="card mb-3">
        <div class="card-header fw-medium">{$LANG->getModule('preset_title')}</div>
        <div class="card-body">
            <div class="form-text mt-0 mb-3">{$LANG->getModule('preset_help')}</div>
            <label class="form-label" for="aigw-preset-active">{$LANG->getModule('preset_active')}</label>
            <select class="form-select mb-3" name="prompt_preset" id="aigw-preset-active" data-value="{$CONFIG.prompt_preset|escape:'html'}"><option value="">{$LANG->getModule('preset_none')}</option></select>
            <div id="aigw-presets"></div>
            <button type="button" class="btn btn-outline-secondary btn-sm" data-preset-add><i class="fa-solid fa-plus"></i> {$LANG->getModule('preset_add')}</button>
        </div>
    </div>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> {$LANG->getGlobal('save')}</button>
</form>
<template id="aigw-preset-tpl">
    <div class="border rounded p-3 mb-3" data-block>
        <div class="d-flex gap-2 mb-2">
            <input type="text" class="form-control" maxlength="100" data-field="name" placeholder="{$LANG->getModule('preset_name')}" aria-label="{$LANG->getModule('preset_name')}">
            <button type="button" class="btn btn-outline-danger" data-block-remove aria-label="{$LANG->getGlobal('delete')}"><i class="fa-solid fa-trash"></i></button>
        </div>
        <textarea class="form-control mb-2" rows="4" data-field="system" placeholder="{$LANG->getModule('preset_system')}" aria-label="{$LANG->getModule('preset_system')}"></textarea>
        <div data-pairs></div>
        <button type="button" class="btn btn-link btn-sm p-0" data-pair-add><i class="fa-solid fa-plus"></i> {$LANG->getModule('preset_pair_add')}</button>
    </div>
</template>
<template id="aigw-pair-tpl">
    <div class="d-flex gap-2 mb-2" data-block>
        <textarea class="form-control" rows="2" data-field="user" placeholder="{$LANG->getModule('preset_user')}" aria-label="{$LANG->getModule('preset_user')}"></textarea>
        <textarea class="form-control" rows="2" data-field="assistant" placeholder="{$LANG->getModule('preset_assistant')}" aria-label="{$LANG->getModule('preset_assistant')}"></textarea>
        <button type="button" class="btn btn-outline-danger" data-block-remove aria-label="{$LANG->getGlobal('delete')}"><i class="fa-solid fa-xmark"></i></button>
    </div>
</template>
