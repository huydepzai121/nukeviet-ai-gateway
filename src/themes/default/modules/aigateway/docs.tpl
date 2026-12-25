<div class="aigw aigw-app aigw-shell" id="aigw-app">
    {include file='sidebar.tpl'}
    <div class="aigw-shell-main">
        {include file='topbar.tpl'}
        <div class="aigw-shell-content">
                <div class="aigw-pagehead">
                    <div>
                        <h1>{$LANG->getModule('docs_title')}</h1>
                        <p>{$LANG->getModule('docs_desc')}</p>
                    </div>
                </div>
                <nav class="aigw-toc aigw-toc-inline" aria-label="{$LANG->getModule('docs_toc')}">
                    <div class="aigw-toc-title">{$LANG->getModule('docs_toc')}</div>
                    <a href="#doc-start">{$LANG->getModule('doc_start_t')}</a>
                    <a href="#doc-auth">{$LANG->getModule('doc_auth_t')}</a>
                    <a href="#doc-endpoints">{$LANG->getModule('doc_endpoints_t')}</a>
                    <a href="#doc-tools">{$LANG->getModule('doc_tools_t')}</a>
                    <a href="#doc-billing">{$LANG->getModule('doc_billing_t')}</a>
                    <a href="#doc-limits">{$LANG->getModule('doc_limits_t')}</a>
                    <a href="#doc-errors">{$LANG->getModule('doc_errors_t')}</a>
                </nav>
                <article class="aigw-doc">
                    <section id="doc-start">
                        <h2>{'zap'|icon} {$LANG->getModule('doc_start_t')}</h2>
                        <ol class="aigw-doc-steps">
                            <li>{$LANG->getModule('doc_start_1')} {if not $IS_USER}<a href="{$URLS.register}">{$LANG->getModule('home_cta_start')}</a>{/if}</li>
                            <li>{$LANG->getModule('doc_start_2')} <a href="{$URLS.keys}">{$LANG->getModule('api_keys')}</a></li>
                            <li>{$LANG->getModule('doc_start_3')}</li>
                        </ol>
                        <div class="aigw-baseurl">
                            <span class="aigw-baseurl-label">Base URL</span>
                            <code id="aigw-doc-base">{$GATEWAY_URL}</code>
                            <button type="button" class="aigw-iconbtn" data-copy="#aigw-doc-base" aria-label="{$LANG->getModule('copy')}">{'copy'|icon}</button>
                        </div>
                        <p class="aigw-muted">{$LANG->getModule('doc_start_note')}</p>
                    </section>

                    <section id="doc-auth">
                        <h2>{'lock'|icon} {$LANG->getModule('doc_auth_t')}</h2>
                        <p>{$LANG->getModule('doc_auth_d')}</p>
<div class="aigw-code"><div class="aigw-code-bar"><span class="aigw-dots"><i></i><i></i><i></i></span><span>HTTP</span><button type="button" class="aigw-code-copy" data-copy-code aria-label="{$LANG->getModule('copy')}">{'copy'|icon}</button></div><pre><code>Authorization: Bearer sk-aigw-...
# {$LANG->getModule('doc_auth_or')}
x-api-key: sk-aigw-...</code></pre></div>
                    </section>

                    <section id="doc-endpoints">
                        <h2>{'route'|icon} {$LANG->getModule('doc_endpoints_t')}</h2>
                        <p>{$LANG->getModule('doc_endpoints_d')}</p>
                        <div class="table-responsive">
                            <table class="table aigw-table aigw-table-doc mb-0">
                                <thead><tr><th>{$LANG->getModule('doc_method')}</th><th>Endpoint</th><th>{$LANG->getModule('doc_format')}</th></tr></thead>
                                <tbody>
                                    <tr><td><span class="aigw-method aigw-method-post">POST</span></td><td><code>/v1/chat/completions</code></td><td>OpenAI Chat Completions</td></tr>
                                    <tr><td><span class="aigw-method aigw-method-post">POST</span></td><td><code>/v1/responses</code></td><td>OpenAI Responses</td></tr>
                                    <tr><td><span class="aigw-method aigw-method-post">POST</span></td><td><code>/v1/messages</code></td><td>Anthropic Messages</td></tr>
                                    <tr><td><span class="aigw-method aigw-method-post">POST</span></td><td><code>/v1/messages/count_tokens</code></td><td>Anthropic</td></tr>
                                    <tr><td><span class="aigw-method aigw-method-post">POST</span></td><td><code>/v1beta/models/{literal}{model}{/literal}:generateContent</code></td><td>Google Gemini</td></tr>
                                    <tr><td><span class="aigw-method aigw-method-post">POST</span></td><td><code>/v1beta/models/{literal}{model}{/literal}:streamGenerateContent</code></td><td>Google Gemini (stream)</td></tr>
                                    <tr><td><span class="aigw-method aigw-method-post">POST</span></td><td><code>/v1/api/chat</code></td><td>Ollama</td></tr>
                                    <tr><td><span class="aigw-method aigw-method-post">POST</span></td><td><code>/v1/embeddings</code></td><td>OpenAI Embeddings</td></tr>
                                    <tr><td><span class="aigw-method aigw-method-post">POST</span></td><td><code>/v1/images/generations</code></td><td>{$LANG->getModule('kind_image')}</td></tr>
                                    <tr><td><span class="aigw-method aigw-method-post">POST</span></td><td><code>/v1/audio/speech</code></td><td>{$LANG->getModule('kind_tts')}</td></tr>
                                    <tr><td><span class="aigw-method aigw-method-get">GET</span></td><td><code>/v1/audio/voices?provider=...</code></td><td>{$LANG->getModule('doc_voices')}</td></tr>
                                    <tr><td><span class="aigw-method aigw-method-post">POST</span></td><td><code>/v1/audio/transcriptions</code></td><td>{$LANG->getModule('kind_stt')}</td></tr>
                                    <tr><td><span class="aigw-method aigw-method-post">POST</span></td><td><code>/v1/videos/generations</code></td><td>{$LANG->getModule('kind_video')}</td></tr>
                                    <tr><td><span class="aigw-method aigw-method-get">GET</span></td><td><code>/v1/videos/{literal}{id}{/literal}</code></td><td>{$LANG->getModule('doc_video_status')}</td></tr>
                                    <tr><td><span class="aigw-method aigw-method-post">POST</span></td><td><code>/v1/search</code></td><td>{$LANG->getModule('doc_search')}</td></tr>
                                    <tr><td><span class="aigw-method aigw-method-post">POST</span></td><td><code>/v1/web/fetch</code></td><td>{$LANG->getModule('doc_fetch')}</td></tr>
                                    <tr><td><span class="aigw-method aigw-method-get">GET</span></td><td><code>/v1/models</code></td><td>{$LANG->getModule('doc_models_list')}</td></tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="aigw-muted mt-3">{$LANG->getModule('doc_endpoints_cross')} <a href="{$URLS.models}">{$LANG->getModule('view_full_pricing')}</a></p>
                    </section>

                    <section id="doc-tools">
                        <h2>{'terminal'|icon} {$LANG->getModule('doc_tools_t')}</h2>
                        {include file='quickstart.tpl'}
                    </section>

                    <section id="doc-billing">
                        <h2>{'coins'|icon} {$LANG->getModule('doc_billing_t')}</h2>
                        <p>{$LANG->getModule('doc_billing_d', $CURRENCY)}</p>
<div class="aigw-code"><div class="aigw-code-bar"><span class="aigw-dots"><i></i><i></i><i></i></span><span>{$LANG->getModule('doc_formula')}</span></div><pre><code>{$LANG->getModule('cost')} = (input × {$LANG->getModule('doc_price_in')} + output × {$LANG->getModule('doc_price_out')}
         + cache_write × {$LANG->getModule('doc_price_cw')} + cache_read × {$LANG->getModule('doc_price_cr')}) / 1.000.000
         + {$LANG->getModule('doc_units')}</code></pre></div>
                        {if $BILLING_MODE neq 'none'}<p class="aigw-muted">{$LANG->getModule('doc_billing_topup')} <a href="{$URLS.topup}">{$LANG->getModule('nav_topup')}</a></p>{/if}
                    </section>

                    <section id="doc-limits">
                        <h2>{'gauge'|icon} {$LANG->getModule('doc_limits_t')}</h2>
                        <ul class="aigw-checklist">
                            <li>{'check'|icon} {$LANG->getModule('doc_limits_1')}</li>
                            <li>{'check'|icon} {$LANG->getModule('doc_limits_2')}</li>
                            <li>{'check'|icon} {$LANG->getModule('doc_limits_3')}</li>
                            <li>{'check'|icon} {$LANG->getModule('doc_limits_4')}</li>
                        </ul>
                    </section>

                    <section id="doc-errors">
                        <h2>{'alert'|icon} {$LANG->getModule('doc_errors_t')}</h2>
                        <div class="table-responsive">
                            <table class="table aigw-table aigw-table-doc mb-0">
                                <thead><tr><th>HTTP</th><th>{$LANG->getModule('doc_meaning')}</th></tr></thead>
                                <tbody>
                                    <tr><td><span class="aigw-tag aigw-tag-danger">401</span></td><td>{$LANG->getModule('doc_err_401')}</td></tr>
                                    <tr><td><span class="aigw-tag aigw-tag-danger">402</span></td><td>{$LANG->getModule('doc_err_402')}</td></tr>
                                    <tr><td><span class="aigw-tag aigw-tag-danger">403</span></td><td>{$LANG->getModule('doc_err_403')}</td></tr>
                                    <tr><td><span class="aigw-tag aigw-tag-danger">404</span></td><td>{$LANG->getModule('doc_err_404')}</td></tr>
                                    <tr><td><span class="aigw-tag aigw-tag-danger">429</span></td><td>{$LANG->getModule('doc_err_429')}</td></tr>
                                    <tr><td><span class="aigw-tag aigw-tag-danger">502 / 503</span></td><td>{$LANG->getModule('doc_err_5xx')}</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </article>
            </div>
        </div>
    </div>
