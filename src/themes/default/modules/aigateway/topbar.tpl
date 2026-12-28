<header class="aigw-ws-topbar">
    <div class="aigw-ws-topbar-left">
        <button type="button" class="aigw-icon-btn aigw-ws-side-toggle" data-aigw-side-toggle aria-controls="aigw-side" aria-expanded="false" aria-label="{$LANG->getModule('sh_menu')}">{'menu'|icon}</button>
        <a href="{$URLS.dashboard}" class="aigw-ws-mobile-mark" aria-label="{$SITE_NAME|escape:'html'}">{include file='brand.tpl'}</a>
        <div class="aigw-ws-crumb">
            <span class="aigw-ws-crumb-root">{$LANG->getModule('module_title')}</span>
            <span class="aigw-ws-crumb-sep" aria-hidden="true">/</span>
            <span class="aigw-ws-crumb-cur">{$CURRENT_TITLE}</span>
        </div>
    </div>
    <div class="aigw-ws-topbar-right">
        {if $BILLING_MODE eq 'none'}
        <a href="{$URLS.usage}" class="aigw-ws-balance-pill" title="{$LANG->getModule('spent_total')}">{'wallet'|icon}<span>{$ME.balance.total_spent|money}</span></a>
        {else}
        <a href="{$URLS.topup}" class="aigw-ws-balance-pill{if not $ME.can_spend} is-low{/if}" title="{$LANG->getModule('balance')}">{'wallet'|icon}<span>{$ME.balance.balance|money}</span></a>
        {/if}
        {include file='theme_toggle.tpl'}
        <div class="dropdown">
            <button type="button" class="aigw-ws-user-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{$LANG->getModule('sh_user_menu')}">
                <span class="aigw-ws-avatar" aria-hidden="true">{$ME.initial|escape:'html'}</span>
                <span class="aigw-ws-user-name">{$ME.name|escape:'html'}</span>
                {'chevron-down'|icon}
            </button>
            <div class="dropdown-menu dropdown-menu-end aigw-ws-user-pop">
                <div class="aigw-ws-user-pop-head"><strong>{$ME.name|escape:'html'}</strong><small>@{$ME.username|escape:'html'}</small></div>
                <a class="aigw-ws-pop-item dropdown-item" href="{$URLS.account}">{'user'|icon}<span>{$LANG->getModule('sh_profile')}</span></a>
                <a class="aigw-ws-pop-item dropdown-item" href="{$URLS.keys}">{'key'|icon}<span>{$LANG->getModule('api_keys')}</span></a>
                {if $BILLING_MODE neq 'none'}<a class="aigw-ws-pop-item dropdown-item" href="{$URLS.topup}">{'wallet'|icon}<span>{$LANG->getModule('nav_topup')}</span></a>{/if}
                <div class="aigw-ws-pop-div"></div>
                <a class="aigw-ws-pop-item dropdown-item is-danger" href="{$URLS.logout}">{'logout'|icon}<span>{$LANG->getModule('sh_logout')}</span></a>
            </div>
        </div>
    </div>
</header>
