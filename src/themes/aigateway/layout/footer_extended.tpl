{if $OUTDATED_BROWSER}
<div class="offcanvas offcanvas-top show text-bg-warning" tabindex="-1" aria-label="{$LANG->getGlobal('chromeframe_title')}" data-bs-backdrop="static">
    <div class="offcanvas-body">
        {$LANG->getGlobal('chromeframe')}
    </div>
</div>
{/if}
{if $COOKIE_NOTICE}
<div class="cookie-notice">
    <button type="button" class="btn-close" aria-label="{$LANG->getGlobal('close')}" data-toggle="cookie_notice_hide"></button>
    {$LANG->getGlobal('cookie_notice', "{$smarty.const.NV_BASE_SITEURL}index.php?{$smarty.const.NV_LANG_VARIABLE}={$smarty.const.NV_LANG_DATA}&amp;{$smarty.const.NV_NAME_VARIABLE}=siteterms&amp;{$smarty.const.NV_OP_VARIABLE}=privacy{$GCONFIG.rewrite_exturl}")}
</div>
{/if}
<footer class="ag-footer">
    <div class="container-xl">
        [TOP_FOOTER]
        <div class="row ag-footer-cols">
            <div class="col-lg-4 col-md-12">
                <a class="ag-brand ag-brand-light" href="{$AG.home_url}">
                    <span class="ag-brand-mark">{'zap'|icon}</span>
                    <span class="ag-brand-text">{$GCONFIG.site_name}</span>
                </a>
                <p class="ag-footer-about">{$LANG->getModule('ag_footer_about')}</p>
                <div class="ag-footer-badges">
                    <span>{'check'|icon} OpenAI API</span>
                    <span>{'check'|icon} Anthropic API</span>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg-2 offset-lg-1">
                <h3>{$LANG->getModule('ag_footer_product')}</h3>
                <ul>
                    {if $AG.gw and $AG.is_user}
                    <li><a href="{$AG.models_url}">{$LANG->getModule('ag_nav_pricing')}</a></li>
                    <li><a href="{$AG.docs_url}">{$LANG->getModule('ag_nav_docs')}</a></li>
                    <li><a href="{$AG.docs_url}#doc-endpoints">{$LANG->getModule('ag_footer_endpoints')}</a></li>
                    <li><a href="{$AG.docs_url}#doc-errors">{$LANG->getModule('ag_footer_errors')}</a></li>
                    {elseif $AG.gw}
                    <li><a href="{$AG.home_url}#features">{$LANG->getModule('ag_nav_features')}</a></li>
                    <li><a href="{$AG.home_url}#pricing">{$LANG->getModule('ag_nav_pricing')}</a></li>
                    <li><a href="{$AG.home_url}#integrations">{$LANG->getModule('ag_nav_integrations')}</a></li>
                    <li><a href="{$AG.home_url}#faq">{$LANG->getModule('ag_nav_faq')}</a></li>
                    {/if}
                </ul>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <h3>{$LANG->getModule('ag_footer_account')}</h3>
                <ul>
                    {if $AG.is_user}
                    {if $AG.gw}
                    <li><a href="{$AG.dashboard_url}">{$LANG->getModule('ag_console')}</a></li>
                    <li><a href="{$AG.keys_url}">{$LANG->getModule('ag_keys')}</a></li>
                    <li><a href="{$AG.topup_url}">{$LANG->getModule('ag_topup')}</a></li>
                    {/if}
                    <li><a href="{$AG.logout_url}">{$LANG->getModule('ag_logout')}</a></li>
                    {else}
                    <li><a href="{$AG.login_url}">{$LANG->getModule('ag_login')}</a></li>
                    <li><a href="{$AG.register_url}">{$LANG->getModule('ag_register')}</a></li>
                    {/if}
                </ul>
            </div>
            <div class="col-12 col-md-4 col-lg-3">
                <h3>{$LANG->getModule('ag_footer_support')}</h3>
                <ul>
                    {if $AG.contact_url}<li><a href="{$AG.contact_url}">{'mail'|icon} {$LANG->getModule('ag_nav_contact')}</a></li>{/if}
                    {if $AG.terms_url}<li><a href="{$AG.terms_url}">{'shield'|icon} {$LANG->getModule('ag_footer_terms')}</a></li>{/if}
                    {if $GCONFIG.site_email}<li><a href="mailto:{$GCONFIG.site_email}">{'send'|icon} {$GCONFIG.site_email}</a></li>{/if}
                </ul>
            </div>
        </div>
        <div class="ag-footer-bar">
            <span>&copy; {$AG.year} {$GCONFIG.site_name}. {$LANG->getModule('ag_rights')}</span>
            <span class="ag-footer-power">[FOOTER_COPYRIGHT]</span>
        </div>
    </div>
</footer>
