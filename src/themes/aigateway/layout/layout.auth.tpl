{include file='header_only.tpl'}
{assign var="ag_mark" value='<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M2.5 4.5H7.2L9.5 8L7.2 11.5H2.5"/><path d="M8.5 4.5H13.5M11.2 2.3L13.5 4.5L11.2 6.7"/><path d="M8.5 11.5H13.5M11.2 9.3L13.5 11.5L11.2 13.7"/></svg>'}
{assign var="ag_total" value=$AUTH.steps|@count}
<a class="ag-auth-skip" href="#ag-main">{$LANG->getModule('ag_skip')}</a>
<div class="aigw ag-auth" data-ag-auth="{$AUTH.page}" data-busy="{$AUTH.busy}" data-pass-show="{$LANG->getModule('ag_auth_pass_show')}" data-pass-hide="{$LANG->getModule('ag_auth_pass_hide')}">
    {* Cột trái tối, chỉ hiện từ 960px. Nền nằm ở lớp ngoài để luôn cao bằng cả trang, phần chữ dính theo màn hình khi cuộn *}
    <aside class="ag-rail" aria-label="{$LANG->getModule('ag_auth_about')}">
        <div class="ag-rail-in">
            <div class="ag-rail-top">
                <a href="{$AG.home_url}" class="ag-rail-brand"><span class="ag-rail-mark" aria-hidden="true">{$ag_mark}</span><span>{$GCONFIG.site_name|escape:'html':'UTF-8':false}</span></a>
                <a href="{$AG.home_url}" class="ag-rail-link">{'arrow-left'|icon}<span>{$LANG->getModule('ag_nav_home')}</span></a>
            </div>
            <div class="ag-rail-mid">
                <p class="ag-rail-kicker">{$AUTH.kicker}</p>
                <h2 class="ag-rail-heading">{$AUTH.heading} <em>{$AUTH.heading_em}</em></h2>
                <p class="ag-rail-desc">{$AUTH.desc}</p>
                {if $ag_total}
                <ol class="ag-rail-steps">
                    {foreach from=$AUTH.steps item=step}
                    <li class="{if $step.state}is-{$step.state}{/if}" data-auth-step="{$step.id}"{if $step.state eq 'active'} aria-current="step"{/if}><span class="ag-rail-num" aria-hidden="true"><b>{$step@iteration}</b>{'check'|icon}</span><span>{$step.title}</span></li>
                    {/foreach}
                </ol>
                {elseif $AUTH.base_url}
                <dl class="ag-rail-specs">
                    <div><dt>{$LANG->getModule('ag_auth_spec_base')}</dt><dd>{$AUTH.base_url}</dd></div>
                    <div><dt>{$LANG->getModule('ag_auth_spec_api')}</dt><dd>OpenAI · Anthropic · Gemini</dd></div>
                    <div><dt>{$LANG->getModule('ag_auth_spec_key')}</dt><dd>{$LANG->getModule('ag_auth_spec_key_val')}</dd></div>
                </dl>
                {/if}
            </div>
            <div class="ag-rail-foot">
                <span>&copy; {$AG.year} {$GCONFIG.site_name|escape:'html':'UTF-8':false}</span>
                {if $AG.gw}
                <span class="ag-rail-foot-links"><a href="{$AG.models_url}">{$LANG->getModule('ag_nav_pricing')}</a><a href="{$AG.docs_url}">{$LANG->getModule('ag_nav_docs')}</a></span>
                {/if}
            </div>
        </div>
    </aside>

    <div class="ag-auth-work">
        <header class="ag-auth-topbar">
            <a href="{$AG.home_url}" class="ag-auth-brand"><span class="ag-auth-mark" aria-hidden="true">{$ag_mark}</span><span>{$GCONFIG.site_name|escape:'html':'UTF-8':false}</span></a>
            {* Khách ở trang đăng nhập được mời đăng ký, ở các trang còn lại được mời đăng nhập. Đăng ký tắt thì không mời *}
            {if $AG.is_user}
                {assign var="ag_alt" value=['', $AG.account_url, $LANG->getModule('ag_account')]}
            {elseif $AUTH.page neq 'login' or $OP eq 'active'}
                {assign var="ag_alt" value=[$LANG->getModule('ag_auth_has_account'), $AUTH.login_url, $LANG->getModule('ag_login')]}
            {elseif $AUTH.can_register}
                {assign var="ag_alt" value=[$LANG->getModule('ag_auth_no_account'), $AUTH.register_url, $LANG->getModule('ag_register')]}
            {else}
                {assign var="ag_alt" value=[]}
            {/if}
            <div class="ag-auth-actions">
                {if not empty($ag_alt)}
                <p class="ag-auth-alt"><span>{$ag_alt[0]}</span> <a href="{$ag_alt[1]}">{$ag_alt[2]}</a></p>
                {/if}
                <button type="button" class="aigw-icon-btn" data-aigw-theme-toggle aria-label="{$LANG->getModule('ag_auth_theme')}" title="{$LANG->getModule('ag_auth_theme')}">{'moon'|icon:'aigw-theme-moon'}{'sun'|icon:'aigw-theme-sun'}</button>
            </div>
        </header>

        <main class="ag-auth-main" id="ag-main" tabindex="-1">
            <div class="ag-auth-canvas{if $AUTH.page eq 'register' and not $AUTH.state} is-wide{/if}">
                [THEME_ERROR_INFO]
                <div class="ag-auth-head">
                    {if not $H1_EXISTS}
                    <h1 class="ag-auth-title" data-auth-title data-2step="{$LANG->getModule('ag_auth_2step_title')}">{$AUTH.title}</h1>
                    {/if}
                    {if $AUTH.sub}
                    <p class="ag-auth-sub">{if $ag_total}<span>{$LANG->getModule('ag_auth_step')} <span data-auth-now>{$AUTH.step}</span> / {$ag_total}</span> · {/if}<span data-auth-sub data-2step="{$LANG->getModule('ag_auth_2step_sub')}">{$AUTH.sub}</span></p>
                    {/if}
                </div>
                {if $ag_total and not $AUTH.state}
                <div class="ag-auth-progress" aria-hidden="true">
                    <span>{$LANG->getModule('ag_auth_step')} <span data-auth-now>{$AUTH.step}</span>/{$ag_total}</span>
                    {foreach from=$AUTH.steps item=step}
                    <i class="{if $step.state}is-{$step.state}{/if}" data-auth-step="{$step.id}"></i>
                    {/foreach}
                </div>
                {/if}
                {if $AUTH.state}
                <div class="ag-auth-state is-{$AUTH.state}">
                    <span class="ag-auth-state-icon" aria-hidden="true">{if $AUTH.state eq 'ok'}{'check'|icon}{else}{'alert'|icon}{/if}</span>
                    <div class="ag-auth-state-body">{$MODULE_CONTENT}</div>
                    <div class="ag-auth-state-actions">
                        {if $AG.is_user}
                        <a class="btn btn-primary" href="{$AG.account_url}">{$LANG->getModule('ag_account')}</a>
                        {else}
                        <a class="btn btn-primary" href="{$AUTH.login_url}"><span>{$LANG->getModule('ag_auth_to_login')}</span>{'arrow-right'|icon}</a>
                        {/if}
                        <a class="btn btn-secondary" href="{$AG.home_url}">{$LANG->getModule('ag_auth_to_home')}</a>
                    </div>
                </div>
                {else}
                {$MODULE_CONTENT}
                {/if}
            </div>
        </main>

        <footer class="ag-auth-foot">
            <span>&copy; {$AG.year} {$GCONFIG.site_name|escape:'html':'UTF-8':false}</span>
            <span class="ag-auth-foot-links">
                <a href="{$AG.home_url}">{$LANG->getModule('ag_nav_home')}</a>
                {if $AG.gw}
                <a href="{$AG.models_url}">{$LANG->getModule('ag_nav_pricing')}</a>
                <a href="{$AG.docs_url}">{$LANG->getModule('ag_nav_docs')}</a>
                {/if}
            </span>
        </footer>
    </div>
</div>
{include file='footer_only.tpl'}
