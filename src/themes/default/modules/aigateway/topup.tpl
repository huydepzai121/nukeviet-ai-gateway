{extends file='shell.tpl'}
{block name=attrs}data-action="{$FORM_ACTION}" data-checkss="{$CHECKSS}" data-network-error="{$LANG->getModule('network_error')}"{/block}
{block name=content}
<div class="aigw-page-head">
    <div class="aigw-page-head-main">
        <h1 class="aigw-page-title">{$LANG->getModule('nav_topup')}</h1>
        <p class="aigw-page-desc">{$LANG->getModule('page_topup_desc')}</p>
    </div>
</div>

<div class="aigw-topup-grid">
    <div>
        <div class="aigw-balance-hero{if not $ME.can_spend} is-low{/if}">
            <div class="aigw-balance-hero-lbl"><span>{$LANG->getModule('balance_available')}</span>{'wallet'|icon}</div>
            <div class="aigw-balance-hero-val" id="aigw-balance-value" data-balance="{$BALANCE.balance}">{$BALANCE.balance|money}</div>
            <div class="aigw-balance-sub-grid">
                <div><span>{$LANG->getModule('total_topup')}</span><strong>{$BALANCE.total_topup|money}</strong></div>
                <div><span>{$LANG->getModule('total_spent')}</span><strong>{$BALANCE.total_spent|money}</strong></div>
            </div>
        </div>

        {if not $ENABLED and $WALLET_URL}
        <section class="aigw-panel">
            <div class="aigw-panel-head"><h2 class="aigw-panel-title">{'wallet'|icon}<span>{$LANG->getModule('wallet_mode_title')}</span></h2></div>
            <div class="aigw-panel-body">
                <p class="aigw-topup-text">{$LANG->getModule('wallet_mode_desc')}</p>
                {if $WALLET_URL}<a href="{$WALLET_URL}" class="aigw-btn aigw-btn-primary">{$LANG->getModule('wallet_open')} {'arrow-right'|icon}</a>{/if}
            </div>
        </section>
        {elseif not $ENABLED}
        <div class="aigw-panel"><div class="aigw-panel-body"><div class="aigw-empty-state">
            {'wallet'|icon}
            <h3>{$LANG->getModule('topup_disabled')}</h3>
            <p>{$LANG->getModule('topup_disabled_desc')}</p>
        </div></div></div>
        {else}
        <section class="aigw-panel" id="aigw-topup-form">
            <div class="aigw-panel-head"><h2 class="aigw-panel-title">{'qr'|icon}<span>{$LANG->getModule('topup_by_bank')}</span></h2></div>
            <div class="aigw-panel-body">
                <form method="post" action="{$FORM_ACTION}" data-aigw-form="topup" novalidate>
                    {$default_amount = $PRESETS[2]|default:$CONFIG.topup_min}
                    <div class="aigw-field">
                        <label class="aigw-field-label" for="aigw-amount">{$LANG->getModule('topup_amount')}</label>
                        <div class="aigw-preset-grid">
                            {foreach from=$PRESETS item=p}
                            <button type="button" class="aigw-preset-btn{if $p eq $default_amount} is-active{/if}" data-amount="{$p}" aria-pressed="{if $p eq $default_amount}true{else}false{/if}">{$p|money}</button>
                            {/foreach}
                        </div>
                        <div class="aigw-input-group">
                            <input type="number" class="aigw-input mono" id="aigw-amount" name="amount" min="{$CONFIG.topup_min}" step="1000" value="{$default_amount}" aria-describedby="aigw-amount-err aigw-amount-hint" required>
                            <span class="aigw-input-addon">{$CONFIG.currency}</span>
                        </div>
                        <div class="aigw-field-error" id="aigw-amount-err" role="alert"></div>
                        <div class="aigw-field-hint" id="aigw-amount-hint">{$LANG->getModule('topup_min_note', $CONFIG.topup_min|money)}</div>
                    </div>
                    <button type="submit" class="aigw-btn aigw-btn-primary aigw-btn-block">{'qr'|icon} {$LANG->getModule('topup_create_qr')}</button>
                </form>
            </div>
        </section>

        <section class="aigw-panel" id="aigw-qr" hidden>
            <div class="aigw-panel-head"><h2 class="aigw-panel-title">{'qr'|icon}<span>{$LANG->getModule('topup_scan')}</span></h2></div>
            <div class="aigw-panel-body">
                <div class="aigw-qr-card" id="aigw-qr-card">
                    <div class="aigw-qr-frame"><img alt="VietQR" id="aigw-qr-img" width="192" height="192">{'check-circle'|icon:'aigw-qr-ico-paid'}{'clock'|icon:'aigw-qr-ico-expired'}</div>
                    <dl class="aigw-qr-dl">
                        <div class="aigw-qr-dl-row" data-qr-live><dt>{$LANG->getModule('bank')}</dt><dd>{$CONFIG.bank_code|escape:'html'}</dd></div>
                        <div class="aigw-qr-dl-row" data-qr-live><dt>{$LANG->getModule('bank_account')}</dt><dd><span class="mono" id="aigw-qr-acc">{$CONFIG.bank_account|escape:'html'}</span><button type="button" class="aigw-icon-btn" data-copy="#aigw-qr-acc" data-copy-failed="{$LANG->getModule('lp_copy_failed')}" title="{$LANG->getModule('copy')}" aria-label="{$LANG->getModule('copy')}: {$LANG->getModule('bank_account')}">{'copy'|icon}</button></dd></div>
                        <div class="aigw-qr-dl-row" data-qr-live><dt>{$LANG->getModule('bank_account_name')}</dt><dd>{$CONFIG.bank_account_name|escape:'html'}</dd></div>
                        <div class="aigw-qr-dl-row"><dt>{$LANG->getModule('amount')}</dt><dd class="mono" id="aigw-qr-amount"></dd></div>
                        <div class="aigw-qr-dl-row" data-qr-live><dt>{$LANG->getModule('transfer_content')}</dt><dd><span class="aigw-transfer-code" id="aigw-qr-code"></span><button type="button" class="aigw-icon-btn" data-copy="#aigw-qr-code" data-copy-failed="{$LANG->getModule('lp_copy_failed')}" title="{$LANG->getModule('copy')}" aria-label="{$LANG->getModule('copy')}: {$LANG->getModule('transfer_content')}">{'copy'|icon}</button></dd></div>
                    </dl>
                    <div class="aigw-qr-status" id="aigw-qr-status" data-paid="{$LANG->getModule('topup_paid')}" data-expired="{$LANG->getModule('topup_expired')}"><span class="aigw-spinner" aria-hidden="true"></span>{'check'|icon:'aigw-qr-ico-paid'}{'alert'|icon:'aigw-qr-ico-expired'}<span id="aigw-qr-status-text" role="status">{$LANG->getModule('topup_waiting')}</span><span class="aigw-qr-countdown" id="aigw-qr-countdown"></span></div>
                    <p class="aigw-qr-note" data-qr-live>{$LANG->getModule('topup_note')}</p>
                    <button type="button" class="aigw-btn aigw-btn-secondary aigw-btn-block" data-aigw-reload>{'refresh'|icon} {$LANG->getModule('topup_new')}</button>
                </div>
            </div>
        </section>
        {/if}
    </div>

    <div>
        {if $ENABLED or not empty($HISTORY)}
        <section class="aigw-panel">
            <div class="aigw-panel-head"><h2 class="aigw-panel-title">{$LANG->getModule('topup_history')}</h2></div>
            {if empty($HISTORY)}
            <div class="aigw-panel-body"><div class="aigw-empty-state">{'inbox'|icon}<p>{$LANG->getModule('no_topups')}</p></div></div>
            {else}
            {foreach from=$HISTORY item=h}
            <div class="aigw-tx-row">
                <div class="aigw-tx-left">
                    <div class="aigw-tx-top"><code class="aigw-tx-code">{$h.code|escape:'html'}</code><span class="aigw-pill{if $h.status eq 1} aigw-pill-ok{elseif $h.status eq 0} aigw-pill-warn{/if}">{$LANG->getModule("topup_status_`$h.status`")}</span></div>
                    <div class="aigw-tx-time">{$h.add_time|dtime:'d/m/Y H:i'}</div>
                </div>
                <span class="aigw-tx-amt">{if $h.status eq 1}{$h.paid_amount|money}{else}{$h.amount|money}{/if}</span>
            </div>
            {/foreach}
            {/if}
        </section>
        {/if}
        <section class="aigw-panel">
            <div class="aigw-panel-head"><h2 class="aigw-panel-title">{$LANG->getModule('transactions')}</h2></div>
            {if empty($TRANSACTIONS)}
            <div class="aigw-panel-body"><div class="aigw-empty-state">{'inbox'|icon}<p>{$LANG->getModule('no_transactions')}</p></div></div>
            {else}
            {foreach from=$TRANSACTIONS item=t}
            <div class="aigw-tx-row">
                <div class="aigw-tx-left">
                    <div class="aigw-tx-top"><span class="aigw-pill">{$LANG->getModule("tx_`$t.type`")}</span><span class="aigw-tx-time">{$t.add_time|dtime:'d/m/Y H:i'}</span></div>
                    {if $t.note neq ''}<div class="aigw-tx-note">{$t.note|escape:'html'}</div>{/if}
                </div>
                <span class="aigw-tx-amt {if $t.amount >= 0}is-pos{else}is-neg{/if}">{if $t.amount >= 0}+{/if}{$t.amount|money}</span>
            </div>
            {/foreach}
            {/if}
        </section>
    </div>
</div>
{/block}
