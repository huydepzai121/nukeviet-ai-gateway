<noscript>
    <div class="alert alert-danger m-0 rounded-0" role="alert">{$LANG->getGlobal('nojs')}</div>
</noscript>
<a class="ag-skip" href="#ag-main">{$LANG->getModule('ag_skip')}</a>
<header class="ag-header" id="ag-header">
    <nav class="navbar navbar-expand-lg ag-navbar" aria-label="{$LANG->getModule('ag_main_menu')}">
        <div class="container-xl">
            <a class="ag-brand" href="{$AG.home_url}" title="{$GCONFIG.site_name}">
                <span class="ag-brand-mark">{'zap'|icon}</span>
                <span class="ag-brand-text">{$GCONFIG.site_name}</span>
            </a>
            {if not $H1_EXISTS}
            <h1 class="visually-hidden">{$THEME_PAGE_TITLE}</h1>
            {/if}
            <button class="navbar-toggler ag-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#ag-nav" aria-controls="ag-nav" aria-expanded="false" aria-label="{$LANG->getModule('ag_toggle_menu')}">
                {'menu'|icon}
            </button>
            <div class="collapse navbar-collapse" id="ag-nav">
                <ul class="navbar-nav ag-menu">
                    {foreach from=$AG.nav item=item}
                    <li class="nav-item"><a class="nav-link{if $item.active} active{/if}" href="{$item.url}"{if $item.active} aria-current="page"{/if}>{$item.title}</a></li>
                    {/foreach}
                </ul>
                <div class="ag-actions">
                    {if $AG.is_user}
                    {if $AG.gw}
                    <a href="{$AG.dashboard_url}" class="btn ag-btn-primary ag-btn-sm">{'dashboard'|icon} {$LANG->getModule('ag_console')}</a>
                    {/if}
                    <div class="dropdown">
                        <button class="ag-userbtn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{$LANG->getModule('ag_account_menu')}">
                            <span class="ag-avatar">{$AG.user.initial|escape:'html'}</span>
                            <span class="ag-userbtn-name">{$AG.user.name|escape:'html'}</span>
                            {'chevron-down'|icon}
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end ag-dropdown">
                            <li class="ag-dropdown-head"><strong>{$AG.user.name|escape:'html'}</strong><small>@{$AG.user.username|escape:'html'}</small></li>
                            {if $AG.gw}
                            <li><a class="dropdown-item" href="{$AG.dashboard_url}">{'dashboard'|icon} {$LANG->getModule('ag_console')}</a></li>
                            <li><a class="dropdown-item" href="{$AG.keys_url}">{'key'|icon} {$LANG->getModule('ag_keys')}</a></li>
                            <li><a class="dropdown-item" href="{$AG.usage_url}">{'chart'|icon} {$LANG->getModule('ag_usage')}</a></li>
                            {/if}
                            <li><a class="dropdown-item" href="{$AG.account_url}">{'user'|icon} {$LANG->getModule('ag_account')}</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item ag-danger" href="{$AG.logout_url}">{'logout'|icon} {$LANG->getModule('ag_logout')}</a></li>
                        </ul>
                    </div>
                    {else}
                    <a href="{$AG.login_url}" class="btn ag-btn-ghost ag-btn-sm">{$LANG->getModule('ag_login')}</a>
                    <a href="{$AG.register_url}" class="btn ag-btn-primary ag-btn-sm">{$LANG->getModule('ag_register')} {'arrow-right'|icon}</a>
                    {/if}
                </div>
            </div>
        </div>
    </nav>
</header>
