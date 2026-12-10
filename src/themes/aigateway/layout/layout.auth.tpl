{include file='header_only.tpl'}
<div class="ag-auth" id="ag-main">
    <div class="ag-auth-bg" aria-hidden="true">
        <span class="ag-orb ag-orb-1"></span>
        <span class="ag-orb ag-orb-2"></span>
        <span class="ag-orb ag-orb-3"></span>
        <span class="ag-grid-overlay"></span>
    </div>
    <div class="ag-auth-wrap">
        <div class="ag-auth-brand">
            <a href="{$AG.home_url}" class="ag-auth-logo" aria-label="{$GCONFIG.site_name|escape:'html'}">{'zap'|icon}</a>
            <div class="ag-auth-name">{$GCONFIG.site_name|escape:'html'}</div>
            {if not empty($GCONFIG.site_description)}<p class="ag-auth-sub">{$GCONFIG.site_description|escape:'html'}</p>{/if}
        </div>
        [THEME_ERROR_INFO]
        <main class="ag-auth-card">
            {$MODULE_CONTENT}
        </main>
        <div class="ag-auth-links">
            <a href="{$AG.home_url}">{$LANG->getModule('ag_nav_home')}</a>
            {if $OP neq 'login'}<a href="{$AG.login_url}">{$LANG->getModule('ag_login')}</a>{/if}
            {if $OP neq 'register'}<a href="{$AG.register_url}">{$LANG->getModule('ag_register')}</a>{/if}
        </div>
        <div class="ag-auth-copy">&copy; {$AG.year} {$GCONFIG.site_name|escape:'html'}. {$LANG->getModule('ag_rights')}</div>
    </div>
</div>
{include file='footer_only.tpl'}
