<div class="aigw-admin" data-checkss="{$CHECKSS}" data-action="{$FORM_ACTION}">
    <form class="ajax-submit" method="post" action="{$FORM_ACTION}" novalidate>
        <input type="hidden" name="checkss" value="{$CHECKSS}">
        <input type="hidden" name="saveconfig" value="1">
        <div class="row g-3">
            <div class="col-xl-6">
                <div class="card mb-3">
                    <div class="card-header fw-medium"><i class="fa-solid fa-tower-broadcast me-1"></i> {$LANG->getModule('cfg_gateway')}</div>
                    <div class="card-body">
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" role="switch" id="cfg-enabled" name="gateway_enabled" value="1"{if $CONFIG.gateway_enabled} checked{/if}>
                            <label class="form-check-label" for="cfg-enabled">{$LANG->getModule('cfg_gateway_enabled')}</label>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="cfg-url">{$LANG->getModule('cfg_gateway_url')}</label>
                            <input type="url" class="form-control font-monospace" id="cfg-url" name="gateway_url" value="{$CONFIG.gateway_url|escape:'html'}" placeholder="{$smarty.const.NV_MY_DOMAIN}">
                            <div class="invalid-feedback"></div>
                            <div class="form-text">{$LANG->getModule('cfg_gateway_url_help')}</div>
                        </div>
                        <div class="mb-3 p-3 rounded border bg-body-tertiary">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                <span class="small text-body-secondary">{$LANG->getModule('base_url_all')}:</span>
                                <code>{$GATEWAY_URL|escape:'html'}</code>
                                {if $REWRITE_WORKS}
                                <span class="badge text-bg-success">{$LANG->getModule('rewrite_ok')}</span>
                                {else}
                                <span class="badge text-bg-danger">{$LANG->getModule('rewrite_fail')}</span>
                                {/if}
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                <span class="small text-body-secondary">{$LANG->getModule('rewrite_beta')}:</span>
                                <code>{$GATEWAY_URL|escape:'html'}beta</code>
                                {if $REWRITE_BETA}
                                <span class="badge text-bg-success">{$LANG->getModule('rewrite_ok')}</span>
                                {else}
                                <span class="badge text-bg-warning">{$LANG->getModule('rewrite_fail')}</span>
                                {/if}
                            </div>
                            {if not $REWRITE_WORKS or not $REWRITE_BETA}
                            <div class="small mb-2">{$LANG->getModule('rewrite_help')}</div>
                            {if $REWRITE_APACHE === false}
                            <button type="button" class="btn btn-sm btn-primary mb-2" data-aigw-action="rewrite"><i class="fa-solid fa-wand-magic-sparkles" data-icon="fa-wand-magic-sparkles"></i> {$LANG->getModule('rewrite_write')}</button>
                            {/if}
                            {if $REWRITE_APACHE === null}
                            <div class="small text-body-secondary mb-1">Nginx:</div>
                            <pre class="small bg-body border rounded p-2 mb-0"><code>{$NGINX_RULE|escape:'html'}</code></pre>
                            {else}
                            <div class="small text-body-secondary mb-1">.htaccess:</div>
                            <pre class="small bg-body border rounded p-2 mb-0"><code>{$APACHE_RULE|escape:'html'}</code></pre>
                            {/if}
                            {/if}
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{$LANG->getModule('cfg_allowed_groups')}</label>
                            <div class="aigw-checklist">
                                {foreach from=$GROUPS item=g}
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="checkbox" name="allowed_groups[]" value="{$g.id}" id="cfg-g{$g.id}"{if $g.checked} checked{/if}>
                                    <label class="form-check-label" for="cfg-g{$g.id}">{$g.title|escape:'html'}</label>
                                </div>
                                {/foreach}
                            </div>
                            <div class="form-text">{$LANG->getModule('cfg_allowed_groups_help')}</div>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="cfg-unknown" name="allow_unknown_models" value="1"{if $CONFIG.allow_unknown_models} checked{/if}>
                            <label class="form-check-label" for="cfg-unknown">{$LANG->getModule('cfg_allow_unknown')}</label>
                        </div>
                    </div>
                </div>
                <div class="card mb-3">
                    <div class="card-header fw-medium"><i class="fa-solid fa-gauge-high me-1"></i> {$LANG->getModule('cfg_limits')}</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-6 col-md-4"><label class="form-label">{$LANG->getModule('cfg_max_keys')}</label><input type="number" min="0" class="form-control" name="max_keys_per_user" value="{$CONFIG.max_keys_per_user}"></div>
                            <div class="col-6 col-md-4"><label class="form-label">{$LANG->getModule('rpm_limit')}</label><input type="number" min="0" class="form-control" name="default_rpm" value="{$CONFIG.default_rpm}"></div>
                            <div class="col-6 col-md-4"><label class="form-label">{$LANG->getModule('concurrency_limit')}</label><input type="number" min="0" class="form-control" name="default_concurrency" value="{$CONFIG.default_concurrency}"></div>
                            <div class="col-6 col-md-4"><label class="form-label">{$LANG->getModule('daily_limit')}</label><input type="number" min="0" step="any" class="form-control" name="default_daily_limit" value="{$CONFIG.default_daily_limit}"></div>
                            <div class="col-6 col-md-4"><label class="form-label">{$LANG->getModule('monthly_limit')}</label><input type="number" min="0" step="any" class="form-control" name="default_monthly_limit" value="{$CONFIG.default_monthly_limit}"></div>
                            <div class="col-6 col-md-4"><label class="form-label">{$LANG->getModule('cfg_max_tokens')}</label><input type="number" min="1" class="form-control" name="default_max_tokens" value="{$CONFIG.default_max_tokens}"></div>
                        </div>
                        <div class="form-text">{$LANG->getModule('cfg_limits_help')}</div>
                    </div>
                </div>
                <div class="card mb-3">
                    <div class="card-header fw-medium"><i class="fa-solid fa-route me-1"></i> {$LANG->getModule('cfg_routing')}</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-6 col-md-3"><label class="form-label">{$LANG->getModule('cfg_max_attempts')}</label><input type="number" min="1" max="10" class="form-control" name="max_attempts" value="{$CONFIG.max_attempts}"></div>
                            <div class="col-6 col-md-3"><label class="form-label">{$LANG->getModule('cfg_cooldown')}</label><input type="number" min="5" class="form-control" name="cooldown_seconds" value="{$CONFIG.cooldown_seconds}"></div>
                            <div class="col-6 col-md-3"><label class="form-label">{$LANG->getModule('cfg_sticky_ttl')}</label><input type="number" min="0" class="form-control" name="sticky_ttl" value="{$CONFIG.sticky_ttl}"></div>
                            <div class="col-6 col-md-3"><label class="form-label">{$LANG->getModule('cfg_log_days')}</label><input type="number" min="1" class="form-control" name="log_retention_days" value="{$CONFIG.log_retention_days}"></div>
                            <div class="col-6 col-md-3"><label class="form-label">{$LANG->getModule('cfg_combo_sticky')}</label><input type="number" min="1" max="1000" class="form-control" name="combo_sticky_limit" value="{$CONFIG.combo_sticky_limit}"></div>
                        </div>
                        <div class="form-text">{$LANG->getModule('cfg_routing_help')}</div>
                        <div class="form-check form-switch mt-3">
                            <input class="form-check-input" type="checkbox" role="switch" id="cfg-retry" name="upstream_retry" value="1"{if $CONFIG.upstream_retry} checked{/if}>
                            <label class="form-check-label" for="cfg-retry">{$LANG->getModule('cfg_retry')}</label>
                        </div>
                        <div class="form-text">{$LANG->getModule('cfg_retry_help')}</div>
                    </div>
                </div>
            </div>
            <div class="col-xl-6">
                <div class="card mb-3">
                    <div class="card-header fw-medium"><i class="fa-solid fa-coins me-1"></i> {$LANG->getModule('cfg_billing')}</div>
                    <div class="card-body">
                        <label class="form-label">{$LANG->getModule('billing_mode')}</label>
                        <div class="row g-2 mb-3">
                            {foreach from=['balance', 'wallet', 'none'] item=bm}
                            <div class="col-md-4">
                                <input type="radio" class="btn-check" name="billing_mode" id="cfg-bm-{$bm}" value="{$bm}"{if $CONFIG.billing_mode eq $bm} checked{/if}>
                                <label class="btn btn-outline-secondary w-100 h-100 text-start" for="cfg-bm-{$bm}">
                                    <span class="d-block fw-medium">{$LANG->getModule("billing_mode_{$bm}")}</span>
                                    <span class="d-block small opacity-75">{$LANG->getModule("billing_mode_{$bm}_help")}</span>
                                </label>
                            </div>
                            {/foreach}
                        </div>
                        <div class="row g-3">
                            <div class="col-6 col-md-3">
                                <label class="form-label">{$LANG->getModule('currency')}</label>
                                <select class="form-select" name="currency"><option value="VND"{if $CONFIG.currency eq 'VND'} selected{/if}>VND</option><option value="USD"{if $CONFIG.currency eq 'USD'} selected{/if}>USD</option></select>
                            </div>
                            <div class="col-6 col-md-3"><label class="form-label">{$LANG->getModule('cfg_usd_rate')}</label><input type="number" step="any" min="0" class="form-control" name="usd_rate" value="{$CONFIG.usd_rate}"></div>
                            <div class="col-6 col-md-3"><label class="form-label">{$LANG->getModule('cfg_markup')}</label><div class="input-group"><span class="input-group-text">×</span><input type="number" step="0.01" min="0" class="form-control" name="price_markup" value="{$CONFIG.price_markup}"></div></div>
                            <div class="col-6 col-md-3"><label class="form-label">{$LANG->getModule('cfg_min_balance')}</label><input type="number" step="any" class="form-control" name="min_balance" value="{$CONFIG.min_balance}"></div>
                            <div class="col-md-6"><label class="form-label">{$LANG->getModule('cfg_free_credit')}</label><input type="number" step="any" min="0" class="form-control" name="free_credit" value="{$CONFIG.free_credit}"><div class="form-text">{$LANG->getModule('cfg_free_credit_help')}</div></div>
                        </div>
                        <hr>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">{$LANG->getModule('cfg_wallet_module')}</label>
                                <input type="text" class="form-control" name="wallet_module" value="{$CONFIG.wallet_module|escape:'html'}">
                                <div class="form-text">{if $WALLET_READY}<span class="text-success"><i class="fa-solid fa-circle-check"></i> {$LANG->getModule('wallet_found')}</span>{else}{$LANG->getModule('wallet_not_found')}{/if}</div>
                            </div>
                            <div class="col-md-6"><label class="form-label">{$LANG->getModule('cfg_wallet_settle')}</label><input type="number" step="any" min="1" class="form-control" name="wallet_settle_amount" value="{$CONFIG.wallet_settle_amount}"><div class="form-text">{$LANG->getModule('cfg_wallet_settle_help')}</div></div>
                        </div>
                    </div>
                </div>
                <div class="card mb-3">
                    <div class="card-header fw-medium"><i class="fa-solid fa-qrcode me-1"></i> {$LANG->getModule('cfg_topup')}</div>
                    <div class="card-body">
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" role="switch" id="cfg-topup" name="topup_enabled" value="1"{if $CONFIG.topup_enabled} checked{/if}>
                            <label class="form-check-label" for="cfg-topup">{$LANG->getModule('cfg_topup_enabled')}</label>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label class="form-label">{$LANG->getModule('cfg_bank')}</label>
                                <select class="form-select" name="bank_code">
                                    <option value="">--</option>
                                    {foreach from=$BANKS key=code item=bname}<option value="{$code}"{if $CONFIG.bank_code eq $code} selected{/if}>{$bname} ({$code})</option>{/foreach}
                                </select>
                            </div>
                            <div class="col-md-3"><label class="form-label">{$LANG->getModule('cfg_bank_account')}</label><input type="text" class="form-control" name="bank_account" value="{$CONFIG.bank_account|escape:'html'}"></div>
                            <div class="col-md-4"><label class="form-label">{$LANG->getModule('cfg_bank_name')}</label><input type="text" class="form-control text-uppercase" name="bank_account_name" value="{$CONFIG.bank_account_name|escape:'html'}"></div>
                            <div class="col-6 col-md-3"><label class="form-label">{$LANG->getModule('cfg_topup_min')}</label><input type="number" min="1000" class="form-control" name="topup_min" value="{$CONFIG.topup_min}"></div>
                            <div class="col-6 col-md-3"><label class="form-label">{$LANG->getModule('cfg_topup_max')}</label><input type="number" min="1000" class="form-control" name="topup_max" value="{$CONFIG.topup_max}"><div class="invalid-feedback"></div></div>
                            <div class="col-6 col-md-3"><label class="form-label">{$LANG->getModule('cfg_topup_prefix')}</label><input type="text" maxlength="10" class="form-control text-uppercase" name="topup_prefix" value="{$CONFIG.topup_prefix|escape:'html'}"></div>
                            <div class="col-6 col-md-3"><label class="form-label">{$LANG->getModule('cfg_topup_expire')}</label><input type="number" min="5" class="form-control" name="topup_expire_minutes" value="{$CONFIG.topup_expire_minutes}"></div>
                            <div class="col-12">
                                <label class="form-label">{$LANG->getModule('cfg_sepay_key')}</label>
                                <input type="password" class="form-control" name="sepay_api_key" value="" autocomplete="new-password" placeholder="{if $HAS_SEPAY}{$LANG->getModule('key_saved_keep')}{/if}">
                                {if $HAS_SEPAY}<div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="sepay_clear" value="1" id="cfg-sepay-clear"><label class="form-check-label small" for="cfg-sepay-clear">{$LANG->getModule('cfg_sepay_clear')}</label></div>{/if}
                                <div class="form-text">{$LANG->getModule('cfg_sepay_help')} <code>{$WEBHOOK_URL|escape:'html'}</code></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="aigw-savebar">
            <button type="submit" class="btn btn-primary px-4"><i class="fa-solid fa-floppy-disk"></i> {$LANG->getGlobal('save')}</button>
        </div>
    </form>
</div>
