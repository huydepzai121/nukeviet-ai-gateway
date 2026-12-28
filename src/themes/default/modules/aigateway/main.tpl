{* Trang chủ. CSS và JS riêng: css/aigateway.home.css, js/aigateway.home.js. Nút data-copy và nút đổi sáng, tối do js/aigateway.js xử lý.
   Dòng <i></i> trong đoạn mã giữ chỗ cho dòng trống, vì hệ thống xóa dòng trống khi xuất trang *}
{function name=lp_price m=null}{if $m.sell_price_input > 0 and $m.sell_price_output > 0}{$LANG->getModule('lp_wb_price', $m.sell_price_input|money, $m.sell_price_output|money)}{else}{$LANG->getModule('lp_no_price')}{/if}{/function}
{function name=lp_copy}{'copy'|icon}<span class="lp-copy-do">{$LANG->getModule('copy')}</span><span class="lp-copy-ok" role="status">{$LANG->getModule('lp_copied')}</span>{/function}
<div class="aigw-lp" id="aigw-app">
    <header class="lp-site-header">
        <div class="lp-container lp-header-inner">
            <a href="{$URLS.home}" class="lp-brand">
                <span class="lp-brand-mark" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M2.5 4.5H7.2L9.5 8L7.2 11.5H2.5"/><path d="M8.5 4.5H13.5M11.2 2.3L13.5 4.5L11.2 6.7"/><path d="M8.5 11.5H13.5M11.2 9.3L13.5 11.5L11.2 13.7"/></svg>
                </span>
                <span class="lp-brand-name">{$SITE_NAME|escape:'html'}</span>
            </a>
            <nav class="lp-header-nav" aria-label="{$LANG->getModule('lp_nav_main')}">
                <a href="{$URLS.models}">{$LANG->getModule('nav_models')}</a>
                <a href="{$URLS.docs}">{$LANG->getModule('nav_docs')}</a>
            </nav>
            <div class="lp-header-actions">
                <button type="button" class="lp-icon-btn" data-aigw-theme-toggle aria-label="{$LANG->getModule('lp_theme_toggle')}" title="{$LANG->getModule('lp_theme_toggle')}">
                    <svg class="lp-theme-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/></svg>
                    <svg class="lp-theme-icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
                </button>
                {if $IS_USER}
                <a href="{$URLS.dashboard}" class="lp-btn lp-btn-primary lp-btn-sm">
                    <span class="lp-user-avatar" aria-hidden="true">{$ME.initial|escape:'html'}</span>
                    <span class="lp-header-user-label-full">{$LANG->getModule('lp_dashboard')}</span>
                    <span class="lp-header-user-label-short">{$LANG->getModule('lp_dashboard_short')}</span>
                </a>
                {else}
                <a href="{$URLS.login}" class="lp-btn lp-btn-ghost lp-btn-sm">{$LANG->getModule('home_cta_login')}</a>
                {if $CAN_REGISTER}<a href="{$URLS.register}" class="lp-btn lp-btn-primary lp-btn-sm lp-header-guest-register">{$LANG->getModule('lp_register')}</a>{/if}
                {/if}
                <button type="button" class="lp-icon-btn lp-menu-toggle" data-lp-menu aria-expanded="false" aria-controls="lp-menu" aria-label="{$LANG->getModule('sh_menu')}">{'menu'|icon}</button>
            </div>
        </div>
        <div class="lp-mobile-menu-panel" id="lp-menu">
            <div class="lp-mobile-menu-links">
                <a href="{$URLS.models}">{$LANG->getModule('lp_menu_models')}</a>
                <a href="{$URLS.docs}">{$LANG->getModule('lp_menu_docs')}</a>
                <a href="#capabilities">{$LANG->getModule('lp_menu_routing')}</a>
            </div>
            <div class="lp-mobile-menu-cta">
                {if $IS_USER}
                <a href="{$URLS.dashboard}" class="lp-btn lp-btn-primary lp-btn-sm">{$LANG->getModule('home_cta_dashboard')}</a>
                {else}
                <a href="{$URLS.login}" class="lp-btn lp-btn-secondary lp-btn-sm">{$LANG->getModule('home_cta_login')}</a>
                {if $CAN_REGISTER}<a href="{$URLS.register}" class="lp-btn lp-btn-primary lp-btn-sm">{$LANG->getModule('lp_register_account')}</a>{/if}
                {/if}
            </div>
        </div>
    </header>

    <main>
        <section class="lp-hero" aria-labelledby="lp-hero-heading">
            <div class="lp-container lp-hero-grid">
                <div class="lp-hero-copy">
                    <p class="lp-hero-meta"><span class="lp-hero-dot" aria-hidden="true"></span><span>{$LANG->getModule('lp_hero_meta')}</span></p>
                    <h1 class="lp-hero-title" id="lp-hero-heading">
                        <span class="lp-line">{$LANG->getModule('lp_hero_title_1')}</span>
                        <span class="lp-line"><em>{$LANG->getModule('lp_hero_title_2')}</em></span>
                    </h1>
                    <p class="lp-hero-lead">{if $VENDOR_NAMES neq ''}{$LANG->getModule('lp_hero_lead', $VENDOR_NAMES|escape:'html')}{else}{$LANG->getModule('lp_hero_lead_none')}{/if}</p>
                    <div class="lp-hero-cta-row">
                        {if $IS_USER}
                        <a href="{$URLS.dashboard}" class="lp-btn lp-btn-primary lp-btn-lg"><span>{$LANG->getModule('home_cta_dashboard')}</span>{'arrow-right'|icon}</a>
                        {else}
                        <a href="{if $CAN_REGISTER}{$URLS.register}{else}{$URLS.login}{/if}" class="lp-btn lp-btn-primary lp-btn-lg"><span>{$LANG->getModule('lp_get_started')}</span>{'arrow-right'|icon}</a>
                        {/if}
                        <a href="{$URLS.docs}" class="lp-btn lp-btn-secondary lp-btn-lg">{$LANG->getModule('home_cta_docs')}</a>
                    </div>
                    <p class="lp-hero-sub-auth">
                        {if $IS_USER}
                        {$LANG->getModule('lp_signed_in_as')} <strong>{$ME.name|escape:'html'}</strong> · <a href="#pricing">{$LANG->getModule('lp_see_pricing')}</a>
                        {else}
                        {$LANG->getModule('lp_have_account')} <a href="{$URLS.login}">{$LANG->getModule('home_cta_login')}</a> · <a href="#pricing">{$LANG->getModule('lp_see_token_pricing')}</a>
                        {/if}
                    </p>
                    <div class="lp-baseurl-box">
                        <div class="lp-baseurl-left">
                            <span class="lp-baseurl-label">{$LANG->getModule('lp_base_url')}</span>
                            <code class="lp-baseurl-value" id="lp-base-url">{$GATEWAY_URL|escape:'html'}</code>
                        </div>
                        <button type="button" class="lp-copy-chip" data-copy="#lp-base-url" data-copy-failed="{$LANG->getModule('lp_copy_failed')}" title="{$LANG->getModule('lp_copy_base_url')}">{lp_copy}</button>
                    </div>
                </div>

                <div class="lp-workbench" role="group" aria-label="{$LANG->getModule('lp_wb_label')}">
                    <div class="lp-wb-top">
                        <div class="lp-wb-tabs" id="lp-sdk-tabs" role="tablist" aria-label="{$LANG->getModule('lp_wb_tabs')}">
                            <button type="button" class="lp-wb-tab" role="tab" id="lp-tab-openai" aria-controls="lp-code-openai" aria-selected="true" data-endpoint="/v1/chat/completions">OpenAI SDK</button>
                            <button type="button" class="lp-wb-tab" role="tab" id="lp-tab-claude" aria-controls="lp-code-claude" aria-selected="false" tabindex="-1" data-endpoint="/v1/messages">Claude Code</button>
                            <button type="button" class="lp-wb-tab" role="tab" id="lp-tab-anthropic" aria-controls="lp-code-anthropic" aria-selected="false" tabindex="-1" data-endpoint="/v1/messages">Anthropic SDK</button>
                            <button type="button" class="lp-wb-tab" role="tab" id="lp-tab-curl" aria-controls="lp-code-curl" aria-selected="false" tabindex="-1" data-endpoint="/v1/chat/completions">cURL</button>
                        </div>
                        <button type="button" class="lp-wb-copy" id="lp-code-copy" data-copy="#lp-code-openai" data-copy-failed="{$LANG->getModule('lp_copy_failed')}" title="{$LANG->getModule('lp_copy_code')}">{lp_copy}</button>
                    </div>
                    {if $SAMPLES}
                    <div class="lp-wb-model-bar">
                        <span class="lp-wb-model-label">Model:</span>
                        <div class="lp-wb-model-pills" role="group" aria-label="{$LANG->getModule('lp_wb_models')}">
                            {foreach from=$SAMPLES item=m}
                            <button type="button" class="lp-wb-model-btn" aria-pressed="{if $m@first}true{else}false{/if}" title="{$m.model|escape:'html'}" data-lp-model="{$m.model|escape:'html'}" data-price="{lp_price m=$m}"><span class="lp-vendor-dot v-{$m.dot}" aria-hidden="true"></span><span>{$m.model|truncate:34:'...':true|escape:'html'}</span></button>
                            {/foreach}
                        </div>
                    </div>
                    {/if}
                    <div class="lp-wb-code-wrap">
                        <pre class="lp-wb-code" id="lp-code-openai" role="tabpanel" aria-labelledby="lp-tab-openai"><span class="c-kw">from</span> openai <span class="c-kw">import</span> OpenAI
<i></i>
client = <span class="c-fn">OpenAI</span>(
    base_url=<span class="c-hl"><span class="c-str">"{$GATEWAY_URL|escape:'html'}"</span></span>,
    api_key=<span class="c-hl"><span class="c-str">"sk-aigw-..."</span></span>,
)
resp = client.chat.completions.<span class="c-fn">create</span>(
    model=<span class="c-hl"><span class="c-str">"<span data-lp-model-name>{$SAMPLE_MODEL|escape:'html'}</span>"</span></span>,
    messages=[{literal}{{/literal}<span class="c-str">"role"</span>: <span class="c-str">"user"</span>, <span class="c-str">"content"</span>: <span class="c-str">"{$LANG->getModule('lp_code_hello')}"</span>{literal}}{/literal}],
)
<span class="c-fn">print</span>(resp.choices[0].message.content)</pre>
                        <pre class="lp-wb-code" id="lp-code-claude" role="tabpanel" aria-labelledby="lp-tab-claude" hidden><span class="c-cm"># {$LANG->getModule('lp_code_claude')}</span>
<span class="c-kw">export</span> ANTHROPIC_BASE_URL=<span class="c-hl"><span class="c-str">"{$GATEWAY_URL|escape:'html'}"</span></span>
<span class="c-kw">export</span> ANTHROPIC_AUTH_TOKEN=<span class="c-hl"><span class="c-str">"sk-aigw-..."</span></span>
<span class="c-fn">claude</span> --model <span class="c-hl" data-lp-model-name>{$SAMPLE_MODEL|escape:'html'}</span></pre>
                        <pre class="lp-wb-code" id="lp-code-anthropic" role="tabpanel" aria-labelledby="lp-tab-anthropic" hidden><span class="c-kw">import</span> anthropic
<i></i>
client = anthropic.<span class="c-fn">Anthropic</span>(
    base_url=<span class="c-hl"><span class="c-str">"{$GATEWAY_URL|escape:'html'}"</span></span>,
    api_key=<span class="c-hl"><span class="c-str">"sk-aigw-..."</span></span>,
)
msg = client.messages.<span class="c-fn">create</span>(
    model=<span class="c-hl"><span class="c-str">"<span data-lp-model-name>{$SAMPLE_MODEL|escape:'html'}</span>"</span></span>,
    max_tokens=1024,
    messages=[{literal}{{/literal}<span class="c-str">"role"</span>: <span class="c-str">"user"</span>, <span class="c-str">"content"</span>: <span class="c-str">"{$LANG->getModule('lp_code_hello')}"</span>{literal}}{/literal}],
)
<span class="c-fn">print</span>(msg.content[0].text)</pre>
                        <pre class="lp-wb-code" id="lp-code-curl" role="tabpanel" aria-labelledby="lp-tab-curl" hidden><span class="c-fn">curl</span> <span class="c-hl">{$GATEWAY_URL|escape:'html'}/chat/completions</span> \
  -H <span class="c-str">"Authorization: Bearer sk-aigw-..."</span> \
  -H <span class="c-str">"Content-Type: application/json"</span> \
  -d '{literal}{{/literal}
    <span class="c-str">"model"</span>: <span class="c-hl"><span class="c-str">"<span data-lp-model-name>{$SAMPLE_MODEL|escape:'html'}</span>"</span></span>,
    <span class="c-str">"stream"</span>: <span class="c-kw">true</span>,
    <span class="c-str">"messages"</span>: [{literal}{{/literal}<span class="c-str">"role"</span>: <span class="c-str">"user"</span>, <span class="c-str">"content"</span>: <span class="c-str">"{$LANG->getModule('lp_code_hello')}"</span>{literal}}{/literal}]
  {literal}}{/literal}'</pre>
                    </div>
                    <div class="lp-wb-foot">
                        <div class="lp-wb-foot-route"><span class="lp-wb-method">POST</span><span id="lp-endpoint">/v1/chat/completions</span></div>
                        <div class="lp-wb-foot-price" id="lp-price">{if $SAMPLES}{lp_price m=$SAMPLES[0]}{else}{$LANG->getModule('lp_no_public_model')}{/if}</div>
                    </div>
                </div>
            </div>
        </section>

        <section class="lp-section" id="capabilities" aria-labelledby="lp-cap-heading">
            <div class="lp-container">
                <div class="lp-spec-layout">
                    <div class="lp-spec-intro">
                        <p class="lp-section-index">01 / {$LANG->getModule('lp_cap_index')}</p>
                        <h2 class="lp-section-title" id="lp-cap-heading"><span class="lp-line">{$LANG->getModule('lp_cap_title_1')}</span> <span class="lp-line">{$LANG->getModule('lp_cap_title_2')}</span></h2>
                        <p class="lp-section-desc">{$LANG->getModule('lp_cap_desc')}</p>
                    </div>
                    <div class="lp-spec-list">
                        <article class="lp-spec-row">
                            <span class="lp-spec-num" aria-hidden="true">01</span>
                            <div class="lp-spec-body">
                                <h3>{$LANG->getModule('lp_spec_1_t')}</h3>
                                <p>{$LANG->getModule('lp_spec_1_d')}</p>
                                <span class="lp-spec-tag">/v1/chat/completions ↔ /v1/messages</span>
                            </div>
                        </article>
                        <article class="lp-spec-row">
                            <span class="lp-spec-num" aria-hidden="true">02</span>
                            <div class="lp-spec-body">
                                <h3>{$LANG->getModule('lp_spec_2_t')}</h3>
                                <p>{$LANG->getModule('lp_spec_2_d')}</p>
                                <span class="lp-spec-tag">{$LANG->getModule('lp_spec_2_tag')}</span>
                            </div>
                        </article>
                        <article class="lp-spec-row">
                            <span class="lp-spec-num" aria-hidden="true">03</span>
                            <div class="lp-spec-body">
                                <h3>{$LANG->getModule('lp_spec_3_t')}</h3>
                                <p>{$LANG->getModule('lp_spec_3_d')}</p>
                                <span class="lp-spec-tag">{$LANG->getModule('lp_spec_3_tag')}</span>
                            </div>
                        </article>
                        <article class="lp-spec-row">
                            <span class="lp-spec-num" aria-hidden="true">04</span>
                            <div class="lp-spec-body">
                                <h3>{if $TOPUP_AUTO}{$LANG->getModule('lp_spec_4_t_topup')}{else}{$LANG->getModule('lp_spec_4_t')}{/if}</h3>
                                <p>{$LANG->getModule('lp_spec_4_d')}{if $TOPUP_AUTO} {$LANG->getModule('lp_spec_4_d_topup')}{/if}</p>
                                <span class="lp-spec-tag">0 token = {0|money}{if $TOPUP_AUTO} · {$LANG->getModule('lp_spec_4_tag_topup')}{/if}</span>
                            </div>
                        </article>
                    </div>
                </div>

                <div class="lp-flow-card" role="group" aria-label="{$LANG->getModule('lp_flow_label')}">
                    <div class="lp-flow-head">
                        <span class="lp-flow-head-title">{$LANG->getModule('lp_flow_title')}</span>
                        <div class="lp-seg-control" role="group" aria-label="{$LANG->getModule('lp_flow_choose')}">
                            <button type="button" class="lp-seg-btn" data-lp-flow="normal" aria-pressed="true">{$LANG->getModule('lp_flow_normal')}</button>
                            <button type="button" class="lp-seg-btn" data-lp-flow="failover" aria-pressed="false">{$LANG->getModule('lp_flow_failover')}</button>
                        </div>
                    </div>
                    <div class="lp-flow-steps">
                        <div class="lp-flow-step">
                            <div class="lp-flow-step-kicker"><span>{$LANG->getModule('lp_flow_step')} 1</span><span>{$LANG->getModule('lp_flow_1_k')}</span></div>
                            <h3>{$LANG->getModule('lp_flow_1_t')}</h3>
                            <p>{if $BILLING_MODE eq 'none'}{$LANG->getModule('lp_flow_1_d_free')}{else}{$LANG->getModule('lp_flow_1_d')}{/if}</p>
                            <div class="lp-flow-status-stack">
                                <div class="lp-flow-node is-ok"><span>sk-aigw-••••</span><span>{$LANG->getModule('lp_flow_1_ok')}</span></div>
                            </div>
                        </div>
                        <div class="lp-flow-step" aria-live="polite">
                            <div class="lp-flow-step-kicker"><span>{$LANG->getModule('lp_flow_step')} 2</span><span>{$LANG->getModule('lp_flow_2_k')}</span></div>
                            <h3>{$LANG->getModule('lp_flow_2_t')}</h3>
                            <div data-lp-flow-case="normal">
                                <p>{$LANG->getModule('lp_flow_2_d')}</p>
                                <div class="lp-flow-status-stack">
                                    <div class="lp-flow-node is-ok"><span>{$LANG->getModule('lp_flow_primary')}</span><span>200 OK · stream</span></div>
                                    <div class="lp-flow-node is-dim"><span>{$LANG->getModule('lp_flow_backup')}</span><span>{$LANG->getModule('lp_flow_waiting')}</span></div>
                                </div>
                            </div>
                            <div data-lp-flow-case="failover" hidden>
                                <p>{$LANG->getModule('lp_flow_2_d_fail')}</p>
                                <div class="lp-flow-status-stack">
                                    <div class="lp-flow-node is-warn"><span>{$LANG->getModule('lp_flow_primary')}</span><span>HTTP 429 · {$LANG->getModule('lp_flow_resting')}</span></div>
                                    <div class="lp-flow-node is-ok"><span>{$LANG->getModule('lp_flow_backup')}</span><span>200 OK · {$LANG->getModule('lp_flow_takeover')}</span></div>
                                </div>
                            </div>
                        </div>
                        <div class="lp-flow-step">
                            <div class="lp-flow-step-kicker"><span>{$LANG->getModule('lp_flow_step')} 3</span><span>{$LANG->getModule('lp_flow_3_k')}</span></div>
                            <h3>{$LANG->getModule('lp_flow_3_t')}</h3>
                            <p>{$LANG->getModule('lp_flow_3_d', 0|money)}</p>
                            <div class="lp-flow-status-stack">
                                <div class="lp-flow-node"><span>{$LANG->getModule('lp_flow_3_cost')}</span><span>{0|money}</span></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="lp-section" id="pricing" aria-labelledby="lp-pricing-heading">
            <div class="lp-container">
                <div class="lp-pricing-head">
                    <div>
                        <p class="lp-section-index">02 / {$LANG->getModule('lp_pricing_index')}</p>
                        <h2 class="lp-section-title" id="lp-pricing-heading">{$LANG->getModule('lp_pricing_title')}</h2>
                        <p class="lp-section-desc">{$LANG->getModule('lp_pricing_desc', $CURRENCY_NAME)}</p>
                    </div>
                    {if $MODELS}
                    <div class="lp-filter-tabs" role="group" aria-label="{$LANG->getModule('lp_filter_label')}">
                        <button type="button" class="lp-filter-btn" data-lp-vendor="" aria-pressed="true"><span>{$LANG->getModule('lp_filter_all')}</span><span class="lp-filter-count">{$MODELS|count}</span></button>
                        {foreach from=$VENDORS item=v}
                        <button type="button" class="lp-filter-btn" data-lp-vendor="{$v.code|escape:'html'}" aria-pressed="false"><span>{$v.name|escape:'html'}</span><span class="lp-filter-count">{$v.count}</span></button>
                        {/foreach}
                    </div>
                    {/if}
                </div>

                <div class="lp-ledger-frame">
                    {if $MODELS}
                    <div class="lp-ledger-table-head" aria-hidden="true">
                        <span>Model</span>
                        <span>{$LANG->getModule('lp_col_vendor')}</span>
                        <span class="lp-col-right">{$LANG->getModule('lp_col_in')}</span>
                        <span class="lp-col-right">{$LANG->getModule('lp_col_out')}</span>
                    </div>
                    <div role="list">
                        {foreach from=$MODELS item=m}
                        <div class="lp-ledger-row" role="listitem" data-lp-row="{$m.vendor|escape:'html'}">
                            <div class="lp-model-main">
                                <div class="lp-model-title-line">
                                    <span class="lp-model-name">{$m.title|escape:'html'}</span>
                                    <span class="lp-model-vendor-mobile"><span class="lp-vendor-dot v-{$m.dot}" aria-hidden="true"></span>{$m.vendor_name|escape:'html'}</span>
                                </div>
                                <button type="button" class="lp-model-id-btn" data-copy-text="{$m.model|escape:'html'}" data-copy-failed="{$LANG->getModule('lp_copy_failed')}" title="{$LANG->getModule('lp_copy_model')}"><span>{$m.model|escape:'html'}</span><span class="lp-copy-ok" role="status">({$LANG->getModule('lp_copied_lower')})</span>{'copy'|icon}</button>
                            </div>
                            <div class="lp-model-vendor-desktop"><span class="lp-vendor-dot v-{$m.dot}" aria-hidden="true"></span><span>{$m.vendor_name|escape:'html'}</span></div>
                            <div class="lp-model-prices">
                                <div class="lp-price-cell"><span class="lp-price-label">{$LANG->getModule('lp_col_in')}</span>{if $m.sell_price_input > 0}<span class="lp-price-val">{$m.sell_price_input|money}</span>{else}<span class="lp-price-missing">{$LANG->getModule('lp_no_price')}</span>{/if}</div>
                                <div class="lp-price-cell"><span class="lp-price-label">{$LANG->getModule('lp_col_out')}</span>{if $m.sell_price_output > 0}<span class="lp-price-val">{$m.sell_price_output|money}</span>{else}<span class="lp-price-missing">{$LANG->getModule('lp_no_price')}</span>{/if}</div>
                            </div>
                        </div>
                        {/foreach}
                    </div>
                    {else}
                    <div class="lp-ledger-empty">
                        <h3>{$LANG->getModule('lp_empty_t')}</h3>
                        <p>{if $IS_USER}{$LANG->getModule('lp_empty_d_user')}{else}{$LANG->getModule('lp_empty_d')}{/if}</p>
                        <div class="lp-ledger-empty-actions">
                            {if $IS_USER}
                            <a href="{$URLS.dashboard}" class="lp-btn lp-btn-primary lp-btn-sm">{$LANG->getModule('home_cta_dashboard')}</a>
                            {else}
                            <a href="{$URLS.login}" class="lp-btn lp-btn-primary lp-btn-sm">{$LANG->getModule('home_cta_login')}</a>
                            {/if}
                            <a href="{$URLS.docs}" class="lp-btn lp-btn-secondary lp-btn-sm">{$LANG->getModule('lp_empty_docs')}</a>
                        </div>
                    </div>
                    {/if}
                    {if $MODELS}
                    <div class="lp-ledger-foot">
                        <span>{$LANG->getModule('lp_pricing_foot')}</span>
                        <a href="{$URLS.models}"><span>{$LANG->getModule('lp_pricing_full')}</span>{'arrow-right'|icon}</a>
                    </div>
                    {/if}
                </div>
            </div>
        </section>

        <section class="lp-section" id="connect" aria-labelledby="lp-connect-heading">
            <div class="lp-container lp-connect-grid">
                <div>
                    <p class="lp-section-index">03 / {$LANG->getModule('lp_connect_index')}</p>
                    <h2 class="lp-section-title" id="lp-connect-heading"><span class="lp-line">{$LANG->getModule('lp_connect_title_1')}</span> <span class="lp-line">{$LANG->getModule('lp_connect_title_2')}</span></h2>
                    <p class="lp-section-desc">{$LANG->getModule('lp_connect_desc')}</p>
                    <ol class="lp-steps-rail">
                        <li class="lp-step-item">
                            <span class="lp-step-badge" aria-hidden="true">1</span>
                            <div>
                                <h3>{if $TOPUP_AUTO}{$LANG->getModule('lp_step_1_t_topup')}{else}{$LANG->getModule('lp_step_1_t')}{/if}</h3>
                                <p>{if $TOPUP_AUTO}{$LANG->getModule('lp_step_1_d_topup')}{else}{$LANG->getModule('lp_step_1_d')}{/if}</p>
                            </div>
                        </li>
                        <li class="lp-step-item">
                            <span class="lp-step-badge" aria-hidden="true">2</span>
                            <div>
                                <h3>{$LANG->getModule('lp_step_2_t')}</h3>
                                <p>{$LANG->getModule('lp_step_2_d')}</p>
                            </div>
                        </li>
                        <li class="lp-step-item">
                            <span class="lp-step-badge" aria-hidden="true">3</span>
                            <div>
                                <h3>{$LANG->getModule('lp_step_3_t')}</h3>
                                <p>{$LANG->getModule('lp_step_3_d')}</p>
                            </div>
                        </li>
                    </ol>
                </div>

                <div class="lp-endpoint-panel">
                    <div class="lp-endpoint-head">
                        <span class="lp-flow-head-title">{$LANG->getModule('lp_ep_title')}</span>
                        <div class="lp-seg-control" id="lp-connect-tabs" role="tablist" aria-label="{$LANG->getModule('lp_ep_tabs')}">
                            <button type="button" class="lp-seg-btn" role="tab" id="lp-tab-endpoints" aria-controls="lp-endpoints" aria-selected="true">{$LANG->getModule('doc_endpoints_t')}</button>
                            <button type="button" class="lp-seg-btn" role="tab" id="lp-tab-codex" aria-controls="lp-codex" aria-selected="false" tabindex="-1">Codex CLI</button>
                        </div>
                    </div>
                    <div id="lp-endpoints" role="tabpanel" aria-labelledby="lp-tab-endpoints">
                        <ul class="lp-endpoint-list">
                            <li class="lp-endpoint-row"><div class="lp-endpoint-left"><span class="lp-http-method">POST</span><code class="lp-endpoint-path">/v1/chat/completions</code></div><span class="lp-endpoint-format">OpenAI Chat Completions</span></li>
                            <li class="lp-endpoint-row"><div class="lp-endpoint-left"><span class="lp-http-method">POST</span><code class="lp-endpoint-path">/v1/responses</code></div><span class="lp-endpoint-format">OpenAI Responses</span></li>
                            <li class="lp-endpoint-row"><div class="lp-endpoint-left"><span class="lp-http-method">POST</span><code class="lp-endpoint-path">/v1/messages</code></div><span class="lp-endpoint-format">Anthropic Messages</span></li>
                            <li class="lp-endpoint-row"><div class="lp-endpoint-left"><span class="lp-http-method">POST</span><code class="lp-endpoint-path">/v1beta/models/{literal}{model}{/literal}<wbr>:generateContent</code></div><span class="lp-endpoint-format">Google Gemini</span></li>
                            <li class="lp-endpoint-row"><div class="lp-endpoint-left"><span class="lp-http-method is-get">GET</span><code class="lp-endpoint-path">/v1/models</code></div><span class="lp-endpoint-format">{$LANG->getModule('lp_ep_models')}</span></li>
                        </ul>
                    </div>
                    <div id="lp-codex" role="tabpanel" aria-labelledby="lp-tab-codex" hidden>
                        <div class="lp-codex-box">
                            <div class="lp-codex-bar">
                                <span>~/.codex/config.toml</span>
                                <button type="button" class="lp-wb-copy" data-copy="#lp-codex-code" data-copy-failed="{$LANG->getModule('lp_copy_failed')}" title="{$LANG->getModule('lp_copy_codex')}">{lp_copy}</button>
                            </div>
                            <pre class="lp-wb-code" id="lp-codex-code">model = "{$CODEX_MODEL|escape:'html'}"
model_provider = "aigw"
<i></i>
[model_providers.aigw]
name = "AI Gateway"
base_url = "{$GATEWAY_URL|escape:'html'}"
env_key = "AIGW_API_KEY"
wire_api = "responses"</pre>
                        </div>
                    </div>
                    <div class="lp-endpoint-foot"><a href="{$URLS.docs}">{$LANG->getModule('lp_ep_docs')} →</a></div>
                </div>
            </div>
        </section>

        <section class="lp-cta-section" aria-labelledby="lp-cta-heading">
            <div class="lp-container">
                <div class="lp-cta-band">
                    <div class="lp-cta-copy">
                        {if $IS_USER}
                        <h2 id="lp-cta-heading">{$LANG->getModule('lp_cta_user_t')}</h2>
                        <p>{$LANG->getModule('lp_cta_user_d')}</p>
                        {else}
                        <h2 id="lp-cta-heading">{$LANG->getModule('lp_cta_t')}</h2>
                        <p>{if $TOPUP_AUTO}{$LANG->getModule('lp_cta_d_topup')}{else}{$LANG->getModule('lp_cta_d')}{/if}</p>
                        {/if}
                    </div>
                    <div class="lp-cta-actions">
                        {if $IS_USER}
                        <a href="{$URLS.dashboard}" class="lp-btn lp-btn-primary lp-btn-lg"><span>{$LANG->getModule('home_cta_dashboard')}</span>{'arrow-right'|icon}</a>
                        <a href="{$URLS.docs}" class="lp-btn lp-btn-secondary lp-btn-lg">{$LANG->getModule('home_cta_docs')}</a>
                        {else}
                        {if $CAN_REGISTER}<a href="{$URLS.register}" class="lp-btn lp-btn-primary lp-btn-lg"><span>{$LANG->getModule('home_cta_start')}</span>{'arrow-right'|icon}</a>{/if}
                        <a href="{$URLS.login}" class="lp-btn lp-btn-secondary lp-btn-lg">{$LANG->getModule('home_cta_login')}</a>
                        {/if}
                    </div>
                </div>
            </div>
        </section>
    </main>

    <footer class="lp-site-footer">
        <div class="lp-container lp-footer-inner">
            <div class="lp-footer-left">
                <span>&copy; {$YEAR} {$SITE_NAME|escape:'html'}</span>
                <span aria-hidden="true">·</span>
                <span>{$LANG->getModule('lp_footer_desc')}</span>
            </div>
            <div class="lp-footer-links">
                <a href="{$URLS.models}">{$LANG->getModule('nav_models')}</a>
                <a href="{$URLS.docs}">{$LANG->getModule('nav_docs')}</a>
                {if $IS_USER}
                <a href="{$URLS.dashboard}">{$LANG->getModule('lp_dashboard')}</a>
                {else}
                <a href="{$URLS.login}">{$LANG->getModule('home_cta_login')}</a>
                {if $CAN_REGISTER}<a href="{$URLS.register}">{$LANG->getModule('lp_register')}</a>{/if}
                {/if}
            </div>
        </div>
    </footer>
</div>
<script src="{$HOME_JS}"></script>
