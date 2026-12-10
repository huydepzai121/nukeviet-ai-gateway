<div class="aigw-qs">
    <ul class="nav aigw-tabs" role="tablist">
        <li class="nav-item" role="presentation"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#qs-claude" type="button" role="tab" aria-selected="true">{'terminal'|icon} Claude Code</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#qs-codex" type="button" role="tab" aria-selected="false">{'terminal'|icon} Codex CLI</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#qs-openai" type="button" role="tab" aria-selected="false">{'code'|icon} OpenAI SDK</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#qs-anthropic" type="button" role="tab" aria-selected="false">{'code'|icon} Anthropic SDK</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#qs-curl" type="button" role="tab" aria-selected="false">{'code'|icon} cURL</button></li>
    </ul>
    <div class="tab-content">
        <div class="tab-pane fade show active" id="qs-claude" role="tabpanel">
            <p class="aigw-qs-note">{$LANG->getModule('qs_claude')}</p>
<div class="aigw-code"><div class="aigw-code-bar"><span class="aigw-dots"><i></i><i></i><i></i></span><span>bash</span><button type="button" class="aigw-code-copy" data-copy-code>{'copy'|icon} {$LANG->getModule('copy')}</button></div><pre><code>export ANTHROPIC_BASE_URL="{$GATEWAY_URL}"
export ANTHROPIC_AUTH_TOKEN="sk-aigw-..."
claude</code></pre></div>
        </div>
        <div class="tab-pane fade" id="qs-codex" role="tabpanel">
            <p class="aigw-qs-note">{$LANG->getModule('qs_codex')}</p>
<div class="aigw-code"><div class="aigw-code-bar"><span class="aigw-dots"><i></i><i></i><i></i></span><span>~/.codex/config.toml</span><button type="button" class="aigw-code-copy" data-copy-code>{'copy'|icon} {$LANG->getModule('copy')}</button></div><pre><code>model = "gpt-5"
model_provider = "aigw"

[model_providers.aigw]
name = "AI Gateway"
base_url = "{$GATEWAY_URL}"
env_key = "AIGW_API_KEY"
wire_api = "responses"</code></pre></div>
        </div>
        <div class="tab-pane fade" id="qs-openai" role="tabpanel">
            <p class="aigw-qs-note">{$LANG->getModule('qs_openai')}</p>
<div class="aigw-code"><div class="aigw-code-bar"><span class="aigw-dots"><i></i><i></i><i></i></span><span>python</span><button type="button" class="aigw-code-copy" data-copy-code>{'copy'|icon} {$LANG->getModule('copy')}</button></div><pre><code>from openai import OpenAI

client = OpenAI(base_url="{$GATEWAY_URL}", api_key="sk-aigw-...")
resp = client.chat.completions.create(
    model="claude-sonnet-4-5",
    messages=[{literal}{"role": "user", "content": "Xin chào"}{/literal}],
)
print(resp.choices[0].message.content)</code></pre></div>
        </div>
        <div class="tab-pane fade" id="qs-anthropic" role="tabpanel">
            <p class="aigw-qs-note">{$LANG->getModule('qs_anthropic')}</p>
<div class="aigw-code"><div class="aigw-code-bar"><span class="aigw-dots"><i></i><i></i><i></i></span><span>python</span><button type="button" class="aigw-code-copy" data-copy-code>{'copy'|icon} {$LANG->getModule('copy')}</button></div><pre><code>import anthropic

client = anthropic.Anthropic(base_url="{$GATEWAY_URL}", api_key="sk-aigw-...")
msg = client.messages.create(
    model="gpt-5-mini",
    max_tokens=1024,
    messages=[{literal}{"role": "user", "content": "Xin chào"}{/literal}],
)
print(msg.content[0].text)</code></pre></div>
        </div>
        <div class="tab-pane fade" id="qs-curl" role="tabpanel">
            <p class="aigw-qs-note">{$LANG->getModule('qs_curl')}</p>
<div class="aigw-code"><div class="aigw-code-bar"><span class="aigw-dots"><i></i><i></i><i></i></span><span>bash</span><button type="button" class="aigw-code-copy" data-copy-code>{'copy'|icon} {$LANG->getModule('copy')}</button></div><pre><code>curl {$GATEWAY_URL}/chat/completions \
  -H "Authorization: Bearer sk-aigw-..." \
  -H "Content-Type: application/json" \
  -d '{literal}{"model": "claude-haiku-4-5", "stream": true, "messages": [{"role": "user", "content": "Xin chào"}]}{/literal}'</code></pre></div>
        </div>
    </div>
</div>
