{extends file='shell.tpl'}
{block name=content}
{function name=doc_copy}<button type="button" class="aigw-code-copy-btn" data-copy-code data-copied="{$LANG->getModule('lp_copied')}" data-copy-failed="{$LANG->getModule('lp_copy_failed')}">{'copy'|icon} {$LANG->getModule('copy')}</button>{/function}
{$sections = ['start', 'auth', 'endpoints', 'tools', 'billing', 'limits', 'errors']}
<div class="aigw-page-head">
    <div class="aigw-page-head-main">
        <h1 class="aigw-page-title">{$LANG->getModule('docs_title')}</h1>
        <p class="aigw-page-desc">{$LANG->getModule('docs_desc')}</p>
    </div>
    <div class="aigw-page-head-actions"><a href="{$URLS.models}" class="aigw-btn aigw-btn-secondary">{$LANG->getModule('docs_see_pricing')}</a></div>
</div>
<div class="aigw-docs-layout">
    <nav class="aigw-docs-toc" aria-label="{$LANG->getModule('docs_toc')}">
        <div class="aigw-docs-toc-title">{$LANG->getModule('docs_toc')}</div>
        <div class="aigw-docs-toc-list">
            {foreach from=$sections item=s}
            <a href="#doc-{$s}"{if $s@first} class="is-active"{/if}>{$LANG->getModule("doc_`$s`_t")}</a>
            {/foreach}
        </div>
    </nav>
    <article class="aigw-docs-article">
        <section class="aigw-doc-sec" id="doc-start">
            <h2><span class="aigw-doc-num">01</span><span>{$LANG->getModule('doc_start_t')}</span></h2>
            <ol class="aigw-doc-steps">
                <li>{$LANG->getModule('doc_start_1')}{if not $IS_USER and $CAN_REGISTER} <a href="{$URLS.register}" class="aigw-inline-link">{$LANG->getModule('home_cta_start')}</a>{/if}</li>
                <li>{$LANG->getModule('doc_start_2')} <a href="{$URLS.keys}" class="aigw-inline-link">{$LANG->getModule('api_keys')}</a>.</li>
                <li>{$LANG->getModule('doc_start_3')}</li>
            </ol>
            <div class="aigw-baseurl-bar">
                <div class="aigw-baseurl-bar-left"><span class="aigw-baseurl-bar-lbl">{$LANG->getModule('base_url')}</span><code id="aigw-doc-base">{$GATEWAY_URL|escape:'html'}</code></div>
                <button type="button" class="aigw-btn aigw-btn-secondary" data-copy="#aigw-doc-base" data-copied="{$LANG->getModule('lp_copied')}" data-copy-failed="{$LANG->getModule('lp_copy_failed')}">{'copy'|icon} {$LANG->getModule('copy')}</button>
            </div>
            <p>{$LANG->getModule('doc_start_note')}</p>
        </section>

        <section class="aigw-doc-sec" id="doc-auth">
            <h2><span class="aigw-doc-num">02</span><span>{$LANG->getModule('doc_auth_t')}</span></h2>
            <p>{$LANG->getModule('doc_auth_d')}</p>
            <div class="aigw-code-box"><div class="aigw-code-bar"><span>HTTP Headers</span>{doc_copy}</div>
<pre class="aigw-code-pre">Authorization: Bearer <span class="aigw-c-str">sk-aigw-...</span>
<span class="aigw-c-cm"># {$LANG->getModule('doc_auth_or')}</span>
x-api-key: <span class="aigw-c-str">sk-aigw-...</span></pre></div>
        </section>

        <section class="aigw-doc-sec" id="doc-endpoints">
            <h2><span class="aigw-doc-num">03</span><span>{$LANG->getModule('doc_endpoints_t')}</span></h2>
            <p>{$LANG->getModule('doc_endpoints_d')}</p>
            <ul class="aigw-ep-list">
                {foreach from=[
                    ['POST', '/v1/chat/completions', 'OpenAI Chat Completions'],
                    ['POST', '/v1/responses', 'OpenAI Responses'],
                    ['POST', '/v1/messages', 'Anthropic Messages'],
                    ['POST', '/v1/messages/count_tokens', $LANG->getModule('doc_count_tokens')],
                    ['POST', '/v1beta/models/{model}<wbr>:generateContent', 'Google Gemini'],
                    ['POST', '/v1beta/models/{model}<wbr>:streamGenerateContent', 'Google Gemini (stream)'],
                    ['POST', '/v1/api/chat', 'Ollama'],
                    ['POST', '/v1/embeddings', 'OpenAI Embeddings'],
                    ['POST', '/v1/images/generations', $LANG->getModule('kind_image')],
                    ['POST', '/v1/audio/speech', $LANG->getModule('kind_tts')],
                    ['GET', '/v1/audio/voices?provider=...', $LANG->getModule('doc_voices')],
                    ['POST', '/v1/audio/transcriptions', $LANG->getModule('kind_stt')],
                    ['POST', '/v1/videos/generations', $LANG->getModule('kind_video')],
                    ['GET', '/v1/videos/{id}', $LANG->getModule('doc_video_status')],
                    ['POST', '/v1/search', $LANG->getModule('doc_search')],
                    ['POST', '/v1/web/fetch', $LANG->getModule('doc_fetch')],
                    ['GET', '/v1/models', $LANG->getModule('doc_models_list')]
                ] item=ep}
                <li class="aigw-ep-row"><div class="aigw-ep-left"><span class="aigw-http-m{if $ep[0] eq 'GET'} is-get{/if}">{$ep[0]}</span><code class="aigw-ep-path">{$ep[1]}</code></div><span class="aigw-ep-desc">{$ep[2]}</span></li>
                {/foreach}
            </ul>
            <p>{$LANG->getModule('doc_endpoints_cross')} <a href="{$URLS.models}" class="aigw-inline-link">{$LANG->getModule('view_full_pricing')}</a></p>
        </section>

        <section class="aigw-doc-sec" id="doc-tools">
            <h2><span class="aigw-doc-num">04</span><span>{$LANG->getModule('doc_tools_t')}</span></h2>
            {include file='quickstart.tpl'}
        </section>

        <section class="aigw-doc-sec" id="doc-billing">
            <h2><span class="aigw-doc-num">05</span><span>{$LANG->getModule('doc_billing_t')}</span></h2>
            <p>{$LANG->getModule('doc_billing_d', $CURRENCY)}</p>
            <div class="aigw-code-box"><div class="aigw-code-bar"><span>{$LANG->getModule('doc_formula')}</span>{doc_copy}</div>
<pre class="aigw-code-pre">{$LANG->getModule('cost')} = (input × {$LANG->getModule('doc_price_in')} + output × {$LANG->getModule('doc_price_out')}
         + cache_write × {$LANG->getModule('doc_price_cw')} + cache_read × {$LANG->getModule('doc_price_cr')}) / 1.000.000
         + {$LANG->getModule('doc_units')}</pre></div>
            {if $BILLING_MODE neq 'none'}<p>{$LANG->getModule('doc_billing_402')}{if $TOPUP_ENABLED} {$LANG->getModule('doc_billing_topup')} <a href="{$URLS.topup}" class="aigw-inline-link">{$LANG->getModule('nav_topup')}</a>.{/if}</p>{/if}
        </section>

        <section class="aigw-doc-sec" id="doc-limits">
            <h2><span class="aigw-doc-num">06</span><span>{$LANG->getModule('doc_limits_t')}</span></h2>
            <ul class="aigw-check-list">
                {foreach from=[1, 2, 3, 4] item=i}
                <li>{'check'|icon}<span>{$LANG->getModule("doc_limits_`$i`")}</span></li>
                {/foreach}
            </ul>
        </section>

        <section class="aigw-doc-sec" id="doc-errors">
            <h2><span class="aigw-doc-num">07</span><span>{$LANG->getModule('doc_errors_t')}</span></h2>
            <ul class="aigw-ep-list">
                {foreach from=['401' => '401', '402' => '402', '403' => '403', '404' => '404', '429' => '429', '5xx' => '502 / 503'] key=k item=code}
                <li class="aigw-err-row"><span><span class="aigw-pill {if $code eq '429'}aigw-pill-warn{else}aigw-pill-danger{/if}">{$code}</span></span><span class="aigw-err-meaning">{$LANG->getModule("doc_err_`$k`")}</span></li>
                {/foreach}
            </ul>
        </section>
    </article>
</div>
{/block}
