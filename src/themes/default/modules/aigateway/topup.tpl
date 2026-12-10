<div class="aigw aigw-app aigw-shell" id="aigw-app" data-action="{$FORM_ACTION}" data-checkss="{$CHECKSS}">
    {include file='sidebar.tpl'}
    <div class="aigw-shell-main">
        {include file='topbar.tpl'}
        <div class="aigw-shell-content">
                <div class="aigw-pagehead">
                    <div>
                        <h1>{$LANG->getModule('nav_topup')}</h1>
                        <p>{$LANG->getModule('page_topup_desc')}</p>
                    </div>
                </div>

                <div class="row">
                    <div class="col-xl-5">
                        <div class="aigw-kpi aigw-kpi-hero aigw-balance-card">
                            <div class="aigw-kpi-top"><span>{$LANG->getModule('balance')}</span><span class="aigw-kpi-icon">{'wallet'|icon}</span></div>
                            <div class="aigw-kpi-value" id="aigw-balance-value" data-balance="{$BALANCE.balance}">{$BALANCE.balance|money}</div>
                            <div class="aigw-balance-meta">
                                <div><span>{'arrow-down'|icon} {$LANG->getModule('total_topup')}</span><strong>{$BALANCE.total_topup|money}</strong></div>
                                <div><span>{'arrow-up'|icon} {$LANG->getModule('total_spent')}</span><strong>{$BALANCE.total_spent|money}</strong></div>
                            </div>
                        </div>

                        {if $MODE eq 'wallet'}
                        <div class="aigw-panel">
                            <div class="aigw-panel-head"><h2>{'wallet'|icon} {$LANG->getModule('wallet_mode_title')}</h2></div>
                            <div class="aigw-panel-body">
                                <p class="aigw-muted">{$LANG->getModule('wallet_mode_desc')}</p>
                                {if $WALLET_URL}<a href="{$WALLET_URL}" class="btn aigw-btn-primary">{'external'|icon} {$LANG->getModule('wallet_open')}</a>{/if}
                            </div>
                        </div>
                        {elseif not $ENABLED}
                        <div class="aigw-panel">
                            <div class="aigw-panel-body"><div class="aigw-empty">{'bank'|icon}<p>{$LANG->getModule('topup_disabled')}</p></div></div>
                        </div>
                        {else}
                        <div class="aigw-panel">
                            <div class="aigw-panel-head"><h2>{'qr'|icon} {$LANG->getModule('topup_by_bank')}</h2></div>
                            <div class="aigw-panel-body">
                                <form data-aigw-form="topup" novalidate>
                                    <label class="form-label" for="aigw-amount">{$LANG->getModule('topup_amount')}</label>
                                    <div class="aigw-presets">
                                        {foreach from=$PRESETS item=p}
                                        <button type="button" class="aigw-preset" data-amount="{$p}">{$p|money}</button>
                                        {/foreach}
                                    </div>
                                    <div class="input-group">
                                        <input type="number" class="form-control form-control-lg" id="aigw-amount" name="amount" min="{$CONFIG.topup_min}" step="1000" value="{$PRESETS[1]|default:$CONFIG.topup_min}" required>
                                        <span class="input-group-text">{$CONFIG.currency}</span>
                                    </div>
                                    <div class="invalid-feedback d-block"></div>
                                    <div class="form-text">{$LANG->getModule('topup_min_note', $CONFIG.topup_min|money)}</div>
                                    <button type="submit" class="btn aigw-btn-primary btn-lg w-100 mt-3">{'qr'|icon} {$LANG->getModule('topup_create_qr')}</button>
                                </form>

                                <div class="aigw-qr d-none" id="aigw-qr">
                                    <div class="aigw-qr-frame">
                                        <img src="" alt="VietQR" class="aigw-qr-img" id="aigw-qr-img" width="260" height="260">
                                    </div>
                                    <dl class="aigw-qr-info">
                                        <dt>{$LANG->getModule('bank')}</dt><dd>{$CONFIG.bank_code|escape:'html'}</dd>
                                        <dt>{$LANG->getModule('bank_account')}</dt><dd><span class="font-monospace" id="aigw-qr-acc">{$CONFIG.bank_account|escape:'html'}</span> <button type="button" class="aigw-iconbtn aigw-iconbtn-sm" data-copy="#aigw-qr-acc" aria-label="{$LANG->getModule('copy')}">{'copy'|icon}</button></dd>
                                        <dt>{$LANG->getModule('bank_account_name')}</dt><dd>{$CONFIG.bank_account_name|escape:'html'}</dd>
                                        <dt>{$LANG->getModule('amount')}</dt><dd class="aigw-cell-title" id="aigw-qr-amount"></dd>
                                        <dt>{$LANG->getModule('transfer_content')}</dt><dd><span class="aigw-transfer-code" id="aigw-qr-code"></span> <button type="button" class="aigw-iconbtn aigw-iconbtn-sm" data-copy="#aigw-qr-code" aria-label="{$LANG->getModule('copy')}">{'copy'|icon}</button></dd>
                                    </dl>
                                    <div class="aigw-qr-status" id="aigw-qr-status" data-paid="{$LANG->getModule('topup_paid')}" data-expired="{$LANG->getModule('topup_expired')}">
                                        <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                                        <span>{$LANG->getModule('topup_waiting')}</span>
                                        <span class="ms-auto font-monospace" id="aigw-qr-countdown"></span>
                                    </div>
                                    <p class="aigw-muted small mt-2 mb-0">{$LANG->getModule('topup_note')}</p>
                                    <button type="button" class="btn btn-link btn-sm mt-2 px-0" data-aigw-reload>{'refresh'|icon} {$LANG->getModule('topup_new')}</button>
                                </div>
                            </div>
                        </div>
                        {/if}
                    </div>

                    <div class="col-xl-7">
                        {if $MODE neq 'wallet'}
                        <div class="aigw-panel">
                            <div class="aigw-panel-head"><h2>{'history'|icon} {$LANG->getModule('topup_history')}</h2></div>
                            {if empty($HISTORY)}
                            <div class="aigw-panel-body"><div class="aigw-empty">{'inbox'|icon}<p>{$LANG->getModule('no_topups')}</p></div></div>
                            {else}
                            <div class="table-responsive">
                                <table class="table aigw-table align-middle mb-0">
                                    <thead><tr><th>{$LANG->getModule('time')}</th><th>{$LANG->getModule('transfer_content')}</th><th class="text-end">{$LANG->getModule('amount')}</th><th>{$LANG->getModule('status')}</th></tr></thead>
                                    <tbody>
                                        {foreach from=$HISTORY item=h}
                                        <tr>
                                            <td class="text-nowrap aigw-cell-muted">{$h.add_time|dtime:'d/m/Y H:i'}</td>
                                            <td><code>{$h.code}</code></td>
                                            <td class="text-end aigw-cell-title">{if $h.status eq 1}{$h.paid_amount|money}{else}{$h.amount|money}{/if}</td>
                                            <td><span class="aigw-pill {if $h.status eq 1}aigw-pill-success{elseif $h.status eq 0}aigw-pill-warning{else}aigw-pill-secondary{/if}">{$LANG->getModule("topup_status_`$h.status`")}</span></td>
                                        </tr>
                                        {/foreach}
                                    </tbody>
                                </table>
                            </div>
                            {/if}
                        </div>
                        {/if}
                        <div class="aigw-panel">
                            <div class="aigw-panel-head"><h2>{'swap'|icon} {$LANG->getModule('transactions')}</h2></div>
                            {if empty($TRANSACTIONS)}
                            <div class="aigw-panel-body"><div class="aigw-empty">{'inbox'|icon}<p>{$LANG->getModule('no_transactions')}</p></div></div>
                            {else}
                            <div class="table-responsive">
                                <table class="table aigw-table align-middle mb-0">
                                    <thead><tr><th>{$LANG->getModule('time')}</th><th>{$LANG->getModule('type')}</th><th>{$LANG->getModule('note')}</th><th class="text-end">{$LANG->getModule('amount')}</th></tr></thead>
                                    <tbody>
                                        {foreach from=$TRANSACTIONS item=t}
                                        <tr>
                                            <td class="text-nowrap aigw-cell-muted">{$t.add_time|dtime:'d/m/Y H:i'}</td>
                                            <td><span class="aigw-tag">{$LANG->getModule("tx_`$t.type`")}</span></td>
                                            <td class="aigw-cell-muted">{$t.note|escape:'html'}</td>
                                            <td class="text-end aigw-cell-title {if $t.amount >= 0}aigw-pos{else}aigw-neg{/if}">{if $t.amount >= 0}+{/if}{$t.amount|money}</td>
                                        </tr>
                                        {/foreach}
                                    </tbody>
                                </table>
                            </div>
                            {/if}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
