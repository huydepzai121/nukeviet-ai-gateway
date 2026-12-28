<div class="aigw-ws-backdrop" data-aigw-side-close aria-hidden="true"></div>
<aside class="aigw-ws-sidebar" id="aigw-side" aria-label="{$LANG->getModule('sh_user_menu')}">
    <div class="aigw-ws-side-head">
        <a href="{$URLS.dashboard}" class="aigw-brand">{include file='brand.tpl'}<span>{$SITE_NAME|escape:'html'}</span></a>
        <button type="button" class="aigw-ws-side-close" data-aigw-side-close aria-label="{$LANG->getModule('sh_menu_close')}">{'x'|icon}</button>
    </div>
    <nav class="aigw-ws-side-nav" aria-label="{$LANG->getModule('lp_nav_main')}">
        {foreach from=['app' => 'side_account', 'help' => 'side_help'] key=group item=label}
        <div>
            <div class="aigw-ws-nav-group-label">{$LANG->getModule($label)}</div>
            <div class="aigw-ws-nav-list">
                {foreach from=$NAV item=item}{if $item.group eq $group}
                <a href="{$item.url}" class="aigw-ws-nav-link{if $item.active} is-active{/if}"{if $item.active} aria-current="page"{/if}>{$item.icon|icon}<span>{$item.title}</span></a>
                {/if}{/foreach}
                {if $group eq 'help'}
                <a href="{$URLS.account}" class="aigw-ws-nav-link">{'user'|icon}<span>{$LANG->getModule('sh_profile')}</span></a>
                {/if}
            </div>
        </div>
        {/foreach}
    </nav>
    <div class="aigw-ws-side-foot">
        <div class="aigw-ws-nav-group-label">{$LANG->getModule('base_url')}</div>
        <div class="aigw-ws-base-box">
            <code id="aigw-side-base">{$GATEWAY_URL|escape:'html'}</code>
            <button type="button" class="aigw-icon-btn" data-copy="#aigw-side-base" data-copy-failed="{$LANG->getModule('lp_copy_failed')}" title="{$LANG->getModule('lp_copy_base_url')}" aria-label="{$LANG->getModule('lp_copy_base_url')}">{'copy'|icon}</button>
        </div>
        <a href="{$URLS.home}" class="aigw-ws-nav-link">{'arrow-left'|icon}<span>{$LANG->getModule('sh_back_home')}</span></a>
    </div>
</aside>
