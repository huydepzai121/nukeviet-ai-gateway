<div class="aigw aigw-home" id="aigw-app">
    <div class="aigw-home-bg" aria-hidden="true">
        <span class="aigw-orb aigw-orb-1"></span>
        <span class="aigw-orb aigw-orb-2"></span>
        <span class="aigw-orb aigw-orb-3"></span>
        <span class="aigw-grid-overlay"></span>
    </div>

    <header class="aigw-home-header">
        <nav class="aigw-home-nav">
            <a href="{$URLS.home}" class="aigw-home-logo" aria-label="{$SITE_NAME|escape:'html'}">{'zap'|icon}</a>
            <div class="aigw-home-actions">
                <a href="{$URLS.docs}" class="aigw-home-iconlink" title="{$LANG->getModule('nav_docs')}" aria-label="{$LANG->getModule('nav_docs')}">{'book'|icon}</a>
                <a href="{$URLS.models}" class="aigw-home-iconlink" title="{$LANG->getModule('nav_models')}" aria-label="{$LANG->getModule('nav_models')}">{'grid'|icon}</a>
                {if $IS_USER}
                <a href="{$URLS.dashboard}" class="aigw-home-pill aigw-home-pill-user">
                    <span class="aigw-home-pill-avatar">{$ME.initial|escape:'html'}</span>
                    <span>{$LANG->getModule('nav_dashboard')}</span>
                    {'arrow-right'|icon}
                </a>
                {else}
                <a href="{$URLS.login}" class="aigw-home-pill">{$LANG->getModule('home_cta_login')}</a>
                {/if}
            </div>
        </nav>
    </header>

    <main class="aigw-home-main">
        <section class="aigw-home-hero">
            <div class="aigw-home-hero-text">
                <h1>{$SITE_NAME|escape:'html'}</h1>
                <p>{$LANG->getModule('sh_subtitle')}</p>
                <a href="{if $IS_USER}{$URLS.dashboard}{else}{$URLS.login}{/if}" class="aigw-sbtn aigw-sbtn-primary aigw-sbtn-lg">{if $IS_USER}{$LANG->getModule('home_cta_dashboard')}{else}{$LANG->getModule('sh_get_started')}{/if} {'arrow-right'|icon}</a>
            </div>
            <div class="aigw-home-hero-term">
                <div class="aigw-term">
                    <div class="aigw-term-head">
                        <span class="aigw-term-btns"><i class="t-close"></i><i class="t-min"></i><i class="t-max"></i></span>
                        <span class="aigw-term-title">terminal</span>
                    </div>
                    <div class="aigw-term-body">
                        <div class="aigw-term-line l1"><span class="t-prompt">$</span> <span class="t-cmd">curl</span> <span class="t-flag">-X POST</span> <span class="t-url">/v1/messages</span></div>
                        <div class="aigw-term-line l2"><span class="t-comment"># {$LANG->getModule('sh_term_routing')}</span></div>
                        <div class="aigw-term-line l3"><span class="t-ok">200 OK</span> <span class="t-resp">{literal}{ "content": "Xin chào!" }{/literal}</span></div>
                        <div class="aigw-term-line l4"><span class="t-prompt">$</span> <span class="t-cursor"></span></div>
                    </div>
                </div>
            </div>
        </section>

        <div class="aigw-home-tags">
            <span class="aigw-home-tag">{'swap'|icon} {$LANG->getModule('sh_tag_1')}</span>
            <span class="aigw-home-tag">{'shield'|icon} {$LANG->getModule('sh_tag_2')}</span>
            <span class="aigw-home-tag">{'chart'|icon} {$LANG->getModule('sh_tag_3')}</span>
        </div>

        <section class="aigw-home-features">
            <div class="aigw-home-feature">
                <span class="aigw-home-feature-icon g-blue">{'server'|icon}</span>
                <h3>{$LANG->getModule('sh_feat_1_t')}</h3>
                <p>{$LANG->getModule('sh_feat_1_d')}</p>
            </div>
            <div class="aigw-home-feature">
                <span class="aigw-home-feature-icon g-teal">{'users'|icon}</span>
                <h3>{$LANG->getModule('sh_feat_2_t')}</h3>
                <p>{$LANG->getModule('sh_feat_2_d')}</p>
            </div>
            <div class="aigw-home-feature">
                <span class="aigw-home-feature-icon g-purple">{'coins'|icon}</span>
                <h3>{$LANG->getModule('sh_feat_3_t')}</h3>
                <p>{$LANG->getModule('sh_feat_3_d')}</p>
            </div>
        </section>

        <section class="aigw-home-providers">
            <h2>{$LANG->getModule('sh_providers')}</h2>
            <p>{$LANG->getModule('sh_providers_desc')}</p>
            <div class="aigw-home-provider-list">
                {foreach from=$PROVIDERS item=pv}
                <div class="aigw-home-provider{if not $pv.supported} is-off{/if}">
                    <span class="aigw-home-provider-mark p-{$pv.tone}">{$pv.letter|escape:'html'}</span>
                    <span class="aigw-home-provider-name">{$pv.name|escape:'html'}</span>
                    <span class="aigw-home-provider-badge">{if $pv.supported}{$LANG->getModule('sh_supported')}{else}{$LANG->getModule('sh_soon')}{/if}</span>
                </div>
                {/foreach}
                <div class="aigw-home-provider is-off">
                    <span class="aigw-home-provider-mark p-gray">+</span>
                    <span class="aigw-home-provider-name">{$LANG->getModule('sh_more')}</span>
                    <span class="aigw-home-provider-badge">{$LANG->getModule('sh_soon')}</span>
                </div>
            </div>
        </section>
    </main>

    <footer class="aigw-home-footer">
        <div class="aigw-home-footer-in">
            <p>&copy; {$YEAR} {$SITE_NAME|escape:'html'}. {$LANG->getModule('sh_rights')}</p>
            <div class="aigw-home-footer-links">
                <a href="{$URLS.docs}">{$LANG->getModule('nav_docs')}</a>
                <a href="{$URLS.models}">{$LANG->getModule('nav_models')}</a>
            </div>
        </div>
    </footer>
</div>
