<header class="aigw-pub-header">
    <div class="aigw-pub-container aigw-pub-header-inner">
        <a href="{$URLS.home}" class="aigw-brand">{include file='brand.tpl'}<span>{$SITE_NAME|escape:'html'}</span></a>
        <nav class="aigw-pub-nav" aria-label="{$LANG->getModule('lp_nav_main')}">
            {foreach from=$NAV item=item}{if $item.group eq 'help'}
            <a href="{$item.url}"{if $item.active} class="is-active" aria-current="page"{/if}>{$item.title}</a>
            {/if}{/foreach}
        </nav>
        <div class="aigw-pub-actions">
            {include file='theme_toggle.tpl'}
            <a href="{$URLS.login}" class="aigw-btn aigw-btn-ghost">{$LANG->getModule('home_cta_login')}</a>
            {if $CAN_REGISTER}<a href="{$URLS.register}" class="aigw-btn aigw-btn-primary aigw-pub-reg-desktop">{$LANG->getModule('lp_register')}</a>{/if}
            <button type="button" class="aigw-icon-btn aigw-pub-menu-btn" data-aigw-pub-menu aria-expanded="false" aria-controls="aigw-pub-menu" aria-label="{$LANG->getModule('sh_menu')}">{'menu'|icon}</button>
        </div>
    </div>
    <div class="aigw-pub-mobile-menu" id="aigw-pub-menu">
        <div class="aigw-pub-mobile-links">
            {foreach from=$NAV item=item}{if $item.group eq 'help'}
            <a href="{$item.url}"{if $item.active} class="is-active" aria-current="page"{/if}>{$item.title}</a>
            {/if}{/foreach}
        </div>
        <div class="aigw-pub-mobile-cta">
            <a href="{$URLS.login}" class="aigw-btn aigw-btn-secondary">{$LANG->getModule('home_cta_login')}</a>
            {if $CAN_REGISTER}<a href="{$URLS.register}" class="aigw-btn aigw-btn-primary">{$LANG->getModule('lp_register_account')}</a>{/if}
        </div>
    </div>
</header>
