<nav class="aigw-nav mb-4" aria-label="{$LANG->getModule('module_title')}">
    <div class="aigw-nav-brand">
        <span class="aigw-logo"><i class="fa-solid fa-bolt"></i></span>
        <span>
            <strong>{$LANG->getModule('module_title')}</strong>
            <small class="d-block text-body-secondary">{$LANG->getModule('module_tagline')}</small>
        </span>
    </div>
    <ul class="aigw-nav-tabs">
        {foreach from=$NAV key=k item=item}
        <li><a href="{$item.url}" class="{if $item.active}active{/if}"{if $item.active} aria-current="page"{/if}><i class="fa-solid {$item.icon}"></i><span>{$item.title}</span></a></li>
        {/foreach}
    </ul>
</nav>
