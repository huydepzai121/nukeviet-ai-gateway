{* Dòng <i></i> trong đoạn mã giữ chỗ cho dòng trống, vì hệ thống xóa dòng trống khi xuất trang *}
{function name=qs_bar lang=''}<div class="aigw-code-bar"><span>{$lang}</span><button type="button" class="aigw-code-copy-btn" data-copy-code data-copied="{$LANG->getModule('lp_copied')}" data-copy-failed="{$LANG->getModule('lp_copy_failed')}">{'copy'|icon} {$LANG->getModule('copy')}</button></div>{/function}
<div class="aigw-qs-tabs" role="tablist" aria-label="{$LANG->getModule('quickstart')}">
    {foreach from=['claude' => 'Claude Code', 'codex' => 'Codex CLI', 'openai' => 'OpenAI SDK', 'anthropic' => 'Anthropic SDK', 'curl' => 'cURL'] key=k item=label}
    <button type="button" class="aigw-qs-tab{if $k eq 'claude'} active{/if}" role="tab" id="qs-tab-{$k}" data-bs-toggle="tab" data-bs-target="#qs-{$k}" aria-controls="qs-{$k}" aria-selected="{if $k eq 'claude'}true{else}false{/if}">{$label}</button>
    {/foreach}
</div>
<div class="tab-content">
    <div class="tab-pane show active" id="qs-claude" role="tabpanel" aria-labelledby="qs-tab-claude">
        <p class="aigw-qs-note">{$LANG->getModule('qs_claude')}</p>
        <div class="aigw-code-box">{qs_bar lang='bash'}
<pre class="aigw-code-pre"><span class="aigw-c-kw">export</span> ANTHROPIC_BASE_URL=<span class="aigw-c-str">"{$GATEWAY_URL}"</span>
<span class="aigw-c-kw">export</span> ANTHROPIC_AUTH_TOKEN=<span class="aigw-c-str">"sk-aigw-..."</span>
<span class="aigw-c-fn">claude</span></pre></div>
    </div>
    <div class="tab-pane" id="qs-codex" role="tabpanel" aria-labelledby="qs-tab-codex">
        <p class="aigw-qs-note">{$LANG->getModule('qs_codex')}</p>
        <div class="aigw-code-box">{qs_bar lang='~/.codex/config.toml'}
<pre class="aigw-code-pre">model = <span class="aigw-c-str">"gpt-5"</span>
model_provider = <span class="aigw-c-str">"aigw"</span>
<i></i>
<span class="aigw-c-kw">[model_providers.aigw]</span>
name = <span class="aigw-c-str">"AI Gateway"</span>
base_url = <span class="aigw-c-str">"{$GATEWAY_URL}"</span>
env_key = <span class="aigw-c-str">"AIGW_API_KEY"</span>
wire_api = <span class="aigw-c-str">"responses"</span></pre></div>
    </div>
    <div class="tab-pane" id="qs-openai" role="tabpanel" aria-labelledby="qs-tab-openai">
        <p class="aigw-qs-note">{$LANG->getModule('qs_openai')}</p>
        <div class="aigw-code-box">{qs_bar lang='python'}
<pre class="aigw-code-pre"><span class="aigw-c-kw">from</span> openai <span class="aigw-c-kw">import</span> OpenAI
<i></i>
client = <span class="aigw-c-fn">OpenAI</span>(base_url=<span class="aigw-c-str">"{$GATEWAY_URL}"</span>, api_key=<span class="aigw-c-str">"sk-aigw-..."</span>)
resp = client.chat.completions.<span class="aigw-c-fn">create</span>(
    model=<span class="aigw-c-str">"claude-sonnet-4-5"</span>,
    messages=[{literal}{<span class="aigw-c-str">"role"</span>: <span class="aigw-c-str">"user"</span>, <span class="aigw-c-str">"content"</span>: <span class="aigw-c-str">"Xin chào"</span>}{/literal}],
)
<span class="aigw-c-fn">print</span>(resp.choices[0].message.content)</pre></div>
    </div>
    <div class="tab-pane" id="qs-anthropic" role="tabpanel" aria-labelledby="qs-tab-anthropic">
        <p class="aigw-qs-note">{$LANG->getModule('qs_anthropic')}</p>
        <div class="aigw-code-box">{qs_bar lang='python'}
<pre class="aigw-code-pre"><span class="aigw-c-kw">import</span> anthropic
<i></i>
client = anthropic.<span class="aigw-c-fn">Anthropic</span>(base_url=<span class="aigw-c-str">"{$GATEWAY_URL}"</span>, api_key=<span class="aigw-c-str">"sk-aigw-..."</span>)
msg = client.messages.<span class="aigw-c-fn">create</span>(
    model=<span class="aigw-c-str">"gpt-5-mini"</span>,
    max_tokens=1024,
    messages=[{literal}{<span class="aigw-c-str">"role"</span>: <span class="aigw-c-str">"user"</span>, <span class="aigw-c-str">"content"</span>: <span class="aigw-c-str">"Xin chào"</span>}{/literal}],
)
<span class="aigw-c-fn">print</span>(msg.content[0].text)</pre></div>
    </div>
    <div class="tab-pane" id="qs-curl" role="tabpanel" aria-labelledby="qs-tab-curl">
        <p class="aigw-qs-note">{$LANG->getModule('qs_curl')}</p>
        <div class="aigw-code-box">{qs_bar lang='bash'}
<pre class="aigw-code-pre"><span class="aigw-c-fn">curl</span> {$GATEWAY_URL}/chat/completions \
  -H <span class="aigw-c-str">"Authorization: Bearer sk-aigw-..."</span> \
  -H <span class="aigw-c-str">"Content-Type: application/json"</span> \
  -d '{literal}{<span class="aigw-c-str">"model"</span>: <span class="aigw-c-str">"claude-haiku-4-5"</span>, <span class="aigw-c-str">"stream"</span>: <span class="aigw-c-kw">true</span>, <span class="aigw-c-str">"messages"</span>: [{<span class="aigw-c-str">"role"</span>: <span class="aigw-c-str">"user"</span>, <span class="aigw-c-str">"content"</span>: <span class="aigw-c-str">"Xin chào"</span>}]}{/literal}'</pre></div>
    </div>
</div>
