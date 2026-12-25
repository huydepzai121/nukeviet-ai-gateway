<div class="aigw-admin" data-checkss="{$CHECKSS}" data-action="{$FORM_ACTION}">
    <form class="ajax-submit" method="post" action="{$FORM_ACTION}" novalidate>
        <input type="hidden" name="checkss" value="{$CHECKSS}">
        <input type="hidden" name="save" value="1">
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="card mb-3">
                    <div class="card-header fw-medium">{$LANG->getModule('upstream_basic')}</div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label" for="aigw-catalog">{$LANG->getModule('catalog')}</label>
                            <select class="form-select" id="aigw-catalog" name="catalog">
                                <option value="">{$LANG->getModule('catalog_none')}</option>
                                <optgroup label="{$LANG->getModule('catalog_free')}">
                                    {foreach from=$CATALOG key=code item=c}{if $c.free}<option value="{$code}"{if $ROW.catalog eq $code} selected{/if}>{$c.name|escape:'html'}</option>{/if}{/foreach}
                                </optgroup>
                                <optgroup label="{$LANG->getModule('catalog_paid')}">
                                    {foreach from=$CATALOG key=code item=c}{if !$c.free}<option value="{$code}"{if $ROW.catalog eq $code} selected{/if}>{$c.name|escape:'html'}</option>{/if}{/foreach}
                                </optgroup>
                            </select>
                            <div class="form-text">{$LANG->getModule('catalog_help')}</div>
                            <div class="alert alert-info small mt-2 mb-0 d-none" id="aigw-catalog-info">
                                <div data-note></div>
                                <a href="#" target="_blank" rel="noopener noreferrer" data-key-url>{$LANG->getModule('catalog_get_key')}</a>
                            </div>
                            <script type="application/json" id="aigw-catalog-data">{$CATALOG_JSON nofilter}</script>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="aigw-title">{$LANG->getModule('title')} <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="aigw-title" name="title" value="{$ROW.title|escape:'html'}" maxlength="190" placeholder="{$LANG->getModule('upstream_title_ph')}">
                            <div class="invalid-feedback"></div>
                        </div>
                        <label class="form-label aigw-if-custom">{$LANG->getModule('provider')}</label>
                        <div class="row g-2 mb-3 aigw-provider-pick aigw-if-custom">
                            {foreach from=$PROVIDERS key=code item=p}
                            <div class="col-6 col-md-4">
                                <input type="radio" class="btn-check" name="provider" id="aigw-pv-{$code}" value="{$code}" data-base="{$p.base}" data-format="{$p.format}"{if $ROW.provider eq $code} checked{/if}>
                                <label class="btn btn-outline-secondary w-100 text-start" for="aigw-pv-{$code}">
                                    <span class="d-block fw-medium">{$LANG->getModule("provider_{$code}")}</span>
                                    <span class="d-block small opacity-75">{$LANG->getModule("format_{$p.format}")}</span>
                                </label>
                            </div>
                            {/foreach}
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="aigw-base">{$LANG->getModule('base_url')}</label>
                            <input type="url" class="form-control" id="aigw-base" name="base_url" value="{$ROW.base_url|escape:'html'}" placeholder="https://">
                            <div class="form-text" id="aigw-base-hint">{$LANG->getModule('base_url_help')}</div>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="mb-3 aigw-if-key">
                            <label class="form-label" for="aigw-key">{$LANG->getModule('api_key')}</label>
                            <input type="password" class="form-control" id="aigw-key" name="api_key" value="" autocomplete="new-password" placeholder="{if $ROW.has_key}{$LANG->getModule('key_saved_keep')}{else}sk-...{/if}">
                            <div class="form-text">{$LANG->getModule('api_key_help')}</div>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="row g-3 aigw-if-bedrock">
                            <div class="col-md-4">
                                <label class="form-label" for="aigw-region">AWS Region</label>
                                <input type="text" class="form-control" id="aigw-region" name="aws_region" value="{$ROW.aws_region|escape:'html'}" placeholder="us-east-1">
                                <div class="invalid-feedback"></div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="aigw-ak">Access Key ID</label>
                                <input type="text" class="form-control" id="aigw-ak" name="aws_access_key" value="{$ROW.aws_access_key|escape:'html'}" autocomplete="off">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="aigw-sk">Secret Access Key</label>
                                <input type="password" class="form-control" id="aigw-sk" name="aws_secret_key" value="" autocomplete="new-password" placeholder="{if $ROW.has_secret}{$LANG->getModule('key_saved_keep')}{/if}">
                            </div>
                            <div class="col-12"><div class="form-text mt-0">{$LANG->getModule('bedrock_help')}</div></div>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header fw-medium">{$LANG->getModule('upstream_models')}</div>
                    <div class="card-body">
                        <textarea class="form-control font-monospace" id="aigw-models" name="models" rows="7" spellcheck="false">{$ROW.models|escape:'html'}</textarea>
                        <div class="invalid-feedback"></div>
                        <div class="form-text">{$LANG->getModule('upstream_models_help')}</div>
                        <div class="d-flex flex-wrap align-items-center gap-3 mt-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="aigw-fetch-models" data-id="{$ROW.id}"><i class="fa-solid fa-cloud-arrow-down"></i> {$LANG->getModule('catalog_fetch')}</button>
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" id="aigw-add-models" name="add_models" value="1">
                                <label class="form-check-label" for="aigw-add-models">{$LANG->getModule('catalog_add_models')}</label>
                            </div>
                        </div>
                        <div class="form-text">{$LANG->getModule('catalog_add_models_help')}</div>
                        <label class="form-label mt-3" for="aigw-headers">{$LANG->getModule('extra_headers')}</label>
                        <textarea class="form-control font-monospace" id="aigw-headers" name="extra_headers" rows="3" spellcheck="false" placeholder="OpenAI-Organization: org-xxx">{$ROW.headers_text|escape:'html'}</textarea>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card mb-3">
                    <div class="card-header fw-medium">{$LANG->getModule('upstream_routing')}</div>
                    <div class="card-body">
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" role="switch" id="aigw-status" name="status" value="1"{if $ROW.status} checked{/if}>
                            <label class="form-check-label" for="aigw-status">{$LANG->getModule('active')}</label>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="aigw-priority">{$LANG->getModule('priority')}</label>
                            <input type="number" class="form-control" id="aigw-priority" name="priority" value="{$ROW.priority}">
                            <div class="form-text">{$LANG->getModule('priority_help')}</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="aigw-weight">{$LANG->getModule('weight')}</label>
                            <input type="number" class="form-control" id="aigw-weight" name="weight" min="1" max="1000" value="{$ROW.weight}">
                            <div class="form-text">{$LANG->getModule('weight_help')}</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="aigw-conc">{$LANG->getModule('max_concurrency')}</label>
                            <input type="number" class="form-control" id="aigw-conc" name="max_concurrency" min="0" value="{$ROW.max_concurrency}">
                            <div class="form-text">{$LANG->getModule('zero_unlimited')}</div>
                        </div>
                        <div>
                            <label class="form-label" for="aigw-timeout">{$LANG->getModule('timeout')}</label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="aigw-timeout" name="timeout" min="30" max="3600" value="{$ROW.timeout}">
                                <span class="input-group-text">s</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> {$LANG->getGlobal('save')}</button>
                    <a href="{$BACK_URL}" class="btn btn-outline-secondary">{$LANG->getGlobal('cancel')}</a>
                </div>
            </div>
        </div>
    </form>
</div>
