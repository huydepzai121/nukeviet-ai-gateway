<div class="aigw" id="aigw-app" data-action="{$FORM_ACTION}" data-checkss="{$CHECKSS}">
    {include file='nav.tpl'}

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="aigw-balance mb-3">
                <div class="aigw-balance-label">{$LANG->getModule('balance')}</div>
                <div class="aigw-balance-value" id="aigw-balance-value" data-balance="{$BALANCE.balance}">{$BALANCE.balance|money}</div>
                <div class="aigw-balance-meta">
                    <span><i class="fa-solid fa-circle-arrow-down"></i> {$LANG->getModule('total_topup')}: <strong>{$BALANCE.total_topup|money}</strong></span>
                    <span><i class="fa-solid fa-circle-arrow-up"></i> {$LANG->getModule('total_spent')}: <strong>{$BALANCE.total_spent|money}</strong></span>
                </div>
            </div>

            {if $MODE eq 'wallet'}
            <div class="card aigw-card">
                <div class="card-body">
                    <h2 class="aigw-card-title mb-2"><i class="fa-solid fa-wallet"></i> {$LANG->getModule('wallet_mode_title')}</h2>
                    <p class="text-body-secondary">{$LANG->getModule('wallet_mode_desc')}</p>
                    {if $WALLET_URL}<a href="{$WALLET_URL}" class="btn btn-primary"><i class="fa-solid fa-arrow-up-right-from-square"></i> {$LANG->getModule('wallet_open')}</a>{/if}
                </div>
            </div>
            {elseif not $ENABLED}
            <div class="card aigw-card">
                <div class="card-body aigw-empty"><i class="fa-solid fa-building-columns"></i><p>{$LANG->getModule('topup_disabled')}</p></div>
            </div>
            {else}
            <div class="card aigw-card">
                <div class="card-header"><h2 class="aigw-card-title"><i class="fa-solid fa-qrcode"></i> {$LANG->getModule('topup_by_bank')}</h2></div>
                <div class="card-body">
                    <form class="aigw-form" data-aigw-form="topup" novalidate>
                        <label class="form-label" for="aigw-amount">{$LANG->getModule('topup_amount')}</label>
                        <div class="aigw-presets mb-2">
                            {foreach from=$PRESETS item=p}
                            <button type="button" class="btn btn-outline-primary btn-sm" data-amount="{$p}">{$p|money}</button>
                            {/foreach}
                        </div>
                        <div class="input-group mb-1">
                            <input type="number" class="form-control form-control-lg" id="aigw-amount" name="amount" min="{$CONFIG.topup_min}" step="1000" value="{$PRESETS[1]|default:$CONFIG.topup_min}" required>
                            <span class="input-group-text">{$CONFIG.currency}</span>
                        </div>
                        <div class="invalid-feedback d-block small mb-2"></div>
                        <div class="form-text mb-3">{$LANG->getModule('topup_min_note', $CONFIG.topup_min|money)}</div>
                        <button type="submit" class="btn btn-primary btn-lg w-100"><i class="fa-solid fa-qrcode"></i> {$LANG->getModule('topup_create_qr')}</button>
                    </form>

                    <div class="aigw-qr d-none" id="aigw-qr">
                        <div class="text-center">
                            <img src="" alt="VietQR" class="aigw-qr-img" id="aigw-qr-img" width="280" height="280">
                        </div>
                        <dl class="aigw-qr-info">
                            <dt>{$LANG->getModule('bank')}</dt><dd>{$CONFIG.bank_code|escape:'html'}</dd>
                            <dt>{$LANG->getModule('bank_account')}</dt><dd><span class="font-monospace" id="aigw-qr-acc">{$CONFIG.bank_account|escape:'html'}</span> <button type="button" class="btn btn-link btn-sm p-0" data-copy="#aigw-qr-acc"><i class="fa-regular fa-copy"></i></button></dd>
                            <dt>{$LANG->getModule('bank_account_name')}</dt><dd>{$CONFIG.bank_account_name|escape:'html'}</dd>
                            <dt>{$LANG->getModule('amount')}</dt><dd class="fw-bold" id="aigw-qr-amount"></dd>
                            <dt>{$LANG->getModule('transfer_content')}</dt><dd><span class="badge text-bg-warning fs-6 font-monospace" id="aigw-qr-code"></span> <button type="button" class="btn btn-link btn-sm p-0" data-copy="#aigw-qr-code"><i class="fa-regular fa-copy"></i></button></dd>
                        </dl>
                        <div class="aigw-qr-status" id="aigw-qr-status" data-paid="{$LANG->getModule('topup_paid')}" data-expired="{$LANG->getModule('topup_expired')}">
                            <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                            <span>{$LANG->getModule('topup_waiting')}</span>
                            <span class="ms-auto font-monospace" id="aigw-qr-countdown"></span>
                        </div>
                        <div class="small text-body-secondary mt-2">{$LANG->getModule('topup_note')}</div>
                        <button type="button" class="btn btn-link btn-sm mt-2 px-0" data-aigw-reload><i class="fa-solid fa-rotate-left"></i> {$LANG->getModule('topup_new')}</button>
                    </div>
                </div>
            </div>
            {/if}
        </div>

        <div class="col-lg-7">
            {if $MODE neq 'wallet'}
            <div class="card aigw-card mb-3">
                <div class="card-header"><h2 class="aigw-card-title"><i class="fa-solid fa-clock-rotate-left"></i> {$LANG->getModule('topup_history')}</h2></div>
                <div class="card-body p-0">
                    {if empty($HISTORY)}
                    <div class="aigw-empty py-4"><i class="fa-regular fa-file-lines"></i><p>{$LANG->getModule('no_topups')}</p></div>
                    {else}
                    <div class="table-responsive">
                        <table class="table aigw-table table-sm align-middle mb-0">
                            <thead><tr><th>{$LANG->getModule('time')}</th><th>{$LANG->getModule('transfer_content')}</th><th class="text-end">{$LANG->getModule('amount')}</th><th>{$LANG->getModule('status')}</th></tr></thead>
                            <tbody>
                                {foreach from=$HISTORY item=h}
                                <tr>
                                    <td class="small text-nowrap">{$h.add_time|dtime:'d/m/Y H:i'}</td>
                                    <td><code>{$h.code}</code></td>
                                    <td class="text-end">{if $h.status eq 1}{$h.paid_amount|money}{else}{$h.amount|money}{/if}</td>
                                    <td><span class="badge rounded-pill {if $h.status eq 1}text-bg-success{elseif $h.status eq 0}text-bg-warning{else}text-bg-secondary{/if}">{$LANG->getModule("topup_status_`$h.status`")}</span></td>
                                </tr>
                                {/foreach}
                            </tbody>
                        </table>
                    </div>
                    {/if}
                </div>
            </div>
            {/if}
            <div class="card aigw-card">
                <div class="card-header"><h2 class="aigw-card-title"><i class="fa-solid fa-right-left"></i> {$LANG->getModule('transactions')}</h2></div>
                <div class="card-body p-0">
                    {if empty($TRANSACTIONS)}
                    <div class="aigw-empty py-4"><i class="fa-regular fa-file-lines"></i><p>{$LANG->getModule('no_transactions')}</p></div>
                    {else}
                    <div class="table-responsive">
                        <table class="table aigw-table table-sm align-middle mb-0">
                            <thead><tr><th>{$LANG->getModule('time')}</th><th>{$LANG->getModule('type')}</th><th>{$LANG->getModule('note')}</th><th class="text-end">{$LANG->getModule('amount')}</th></tr></thead>
                            <tbody>
                                {foreach from=$TRANSACTIONS item=t}
                                <tr>
                                    <td class="small text-nowrap">{$t.add_time|dtime:'d/m/Y H:i'}</td>
                                    <td><span class="badge text-bg-light">{$LANG->getModule("tx_`$t.type`")}</span></td>
                                    <td class="small">{$t.note|escape:'html'}</td>
                                    <td class="text-end fw-semibold {if $t.amount >= 0}text-success{else}text-danger{/if}">{if $t.amount >= 0}+{/if}{$t.amount|money}</td>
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
