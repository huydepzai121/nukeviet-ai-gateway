<div class="aigw-side-backdrop" data-aigw-side-close aria-hidden="true"></div>
<aside class="aigw-side" id="aigw-side" aria-label="{$LANG->getModule('side_account')}">
    <div class="aigw-side-head">
        <a href="{$URLS.home}" class="aigw-side-logo" aria-label="{$SITE_NAME|escape:'html'}">{'zap'|icon}</a>
        <div class="aigw-side-brand">
            <a href="{$URLS.home}">{$SITE_NAME|escape:'html'}</a>
            <small>AI Gateway</small>
        </div>
    </div>
    <nav class="aigw-side-nav">
        <div class="aigw-side-section">
            <div class="aigw-side-label">{$LANG->getModule('side_account')}</div>
            {foreach from=$NAV key=k item=item}{if $item.group eq 'app'}
            <a href="{$item.url}" class="aigw-side-link{if $item.active} active{/if}"{if $item.active} aria-current="page"{/if}>{$item.icon|icon}<span>{$item.title}</span></a>
            {/if}{/foreach}
        </div>
        <div class="aigw-side-section">
            <div class="aigw-side-label">{$LANG->getModule('side_help')}</div>
            {foreach from=$NAV key=k item=item}{if $item.group eq 'help'}
            <a href="{$item.url}" class="aigw-side-link{if $item.active} active{/if}"{if $item.active} aria-current="page"{/if}>{$item.icon|icon}<span>{$item.title}</span></a>
            {/if}{/foreach}
            <a href="{$URLS.account}" class="aigw-side-link">{'user'|icon}<span>{$LANG->getModule('sh_profile')}</span></a>
        </div>
    </nav>
    <div class="aigw-side-foot">
        <span class="aigw-side-label">{$LANG->getModule('base_url')}</span>
        <div class="aigw-side-base-box">
            <code id="aigw-side-base">{$GATEWAY_URL}</code>
            <button type="button" class="aigw-iconbtn" data-copy="#aigw-side-base" title="{$LANG->getModule('copy')}" aria-label="{$LANG->getModule('copy')}">{'copy'|icon}</button>
        </div>
        <a href="{$URLS.home}" class="aigw-side-link">{'home'|icon}<span>{$LANG->getModule('sh_back_home')}</span></a>
    </div>
</aside>
