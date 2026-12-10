<header class="aigw-topbar">
    <div class="aigw-topbar-left">
        <button type="button" class="aigw-topbar-btn aigw-topbar-menu" data-aigw-side-toggle aria-controls="aigw-side" aria-label="{$LANG->getModule('sh_menu')}">{'menu'|icon}</button>
        <div class="aigw-topbar-title">
            <h1>{$CURRENT.title}</h1>
            {if $CURRENT.desc}<p>{$CURRENT.desc}</p>{/if}
        </div>
    </div>
    <div class="aigw-topbar-right">
        <a href="{$URLS.docs}" class="aigw-topbar-link">{'book'|icon}<span>{$LANG->getModule('nav_docs')}</span></a>
        <a href="{$URLS.models}" class="aigw-topbar-link">{'grid'|icon}<span>{$LANG->getModule('nav_models')}</span></a>
        {if isset($ME)}
        <a href="{if $BILLING_MODE eq 'none'}{$URLS.usage}{else}{$URLS.topup}{/if}" class="aigw-topbar-balance" title="{if $BILLING_MODE eq 'none'}{$LANG->getModule('spent_total')}{else}{$LANG->getModule('balance')}{/if}">{'wallet'|icon}<span>{if $BILLING_MODE eq 'none'}{$ME.balance.total_spent|money}{else}{$ME.balance.balance|money}{/if}</span></a>
        <div class="dropdown aigw-topbar-user">
            <button type="button" class="aigw-topbar-userbtn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{$LANG->getModule('sh_user_menu')}">
                <span class="aigw-topbar-avatar">{$ME.initial|escape:'html'}</span>
                <span class="aigw-topbar-username">{$ME.name|escape:'html'}</span>
                {'chevron-down'|icon}
            </button>
            <div class="dropdown-menu dropdown-menu-end aigw-topbar-menu-pop">
                <div class="aigw-topbar-menu-head"><strong>{$ME.name|escape:'html'}</strong><small>@{$ME.username|escape:'html'}</small></div>
                <a class="dropdown-item" href="{$URLS.account}">{'user'|icon} {$LANG->getModule('sh_profile')}</a>
                <a class="dropdown-item" href="{$URLS.keys}">{'key'|icon} {$LANG->getModule('api_keys')}</a>
                {if $BILLING_MODE neq 'none'}<a class="dropdown-item" href="{$URLS.topup}">{'wallet'|icon} {$LANG->getModule('nav_topup')}</a>{/if}
                <div class="dropdown-divider"></div>
                <a class="dropdown-item aigw-danger-text" href="{$URLS.logout}">{'logout'|icon} {$LANG->getModule('sh_logout')}</a>
            </div>
        </div>
        {/if}
    </div>
</header>
