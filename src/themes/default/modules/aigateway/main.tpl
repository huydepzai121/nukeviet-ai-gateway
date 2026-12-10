<div class="aigw" id="aigw-app" data-action="{$FORM_ACTION}" data-checkss="{$CHECKSS}">
    {include file='nav.tpl'}

    {if $BILLING_MODE neq 'none' and not $CAN_SPEND}
    <div class="alert alert-warning d-flex align-items-center gap-2 aigw-alert" role="alert">
        <i class="fa-solid fa-triangle-exclamation"></i>
        <div>{$LANG->getModule('balance_low_notice')} <a href="{$TOPUP_URL}" class="alert-link">{$LANG->getModule('topup_now')}</a></div>
    </div>
    {/if}

    <div class="row g-3 mb-3">
        <div class="col-lg-4">
            <div class="aigw-balance h-100">
                <div class="aigw-balance-label">{if $BILLING_MODE eq 'none'}{$LANG->getModule('spent_total')}{else}{$LANG->getModule('balance')}{/if}</div>
                <div class="aigw-balance-value">{if $BILLING_MODE eq 'none'}{$BALANCE.total_spent|money}{else}{$BALANCE.balance|money}{/if}</div>
                <div class="aigw-balance-meta">
                    <span><i class="fa-solid fa-arrow-trend-up"></i> {$LANG->getModule('spent_month')}: <strong>{$MONTH.charged|money}</strong></span>
                    {if $BILLING_MODE eq 'wallet' and $BALANCE.pending > 0}
                    <span><i class="fa-regular fa-clock"></i> {$LANG->getModule('wallet_pending')}: {$BALANCE.pending|money}</span>
                    {/if}
                </div>
                <div class="d-flex gap-2 mt-3">
                    {if $BILLING_MODE neq 'none'}
                    <a href="{$TOPUP_URL}" class="btn btn-light btn-sm fw-semibold"><i class="fa-solid fa-plus"></i> {$LANG->getModule('topup')}</a>
                    {/if}
                    <a href="{$MODELS_URL}" class="btn btn-outline-light btn-sm"><i class="fa-solid fa-tags"></i> {$LANG->getModule('nav_models')}</a>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="row g-3 h-100">
                <div class="col-6 col-md-3">
                    <div class="aigw-stat">
                        <span class="aigw-stat-icon bg-primary-subtle text-primary"><i class="fa-solid fa-paper-plane"></i></span>
                        <div class="aigw-stat-label">{$LANG->getModule('stat_requests_today')}</div>
                        <div class="aigw-stat-value">{$TODAY.requests|dnumber}</div>
                        <div class="aigw-stat-sub">{$LANG->getModule('stat_errors')}: {$TODAY.errors|dnumber}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="aigw-stat">
                        <span class="aigw-stat-icon bg-info-subtle text-info"><i class="fa-solid fa-coins"></i></span>
                        <div class="aigw-stat-label">{$LANG->getModule('stat_tokens_today')}</div>
                        <div class="aigw-stat-value">{$TODAY.tokens|tokens}</div>
                        <div class="aigw-stat-sub">{$TODAY.input_tokens|tokens} in / {$TODAY.output_tokens|tokens} out</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="aigw-stat">
                        <span class="aigw-stat-icon bg-success-subtle text-success"><i class="fa-solid fa-receipt"></i></span>
                        <div class="aigw-stat-label">{$LANG->getModule('stat_cost_today')}</div>
                        <div class="aigw-stat-value">{$TODAY.charged|money}</div>
                        <div class="aigw-stat-sub">{$LANG->getModule('stat_avg_latency')}: {$TODAY.avg_ms|dnumber} ms</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="aigw-stat">
                        <span class="aigw-stat-icon bg-warning-subtle text-warning"><i class="fa-solid fa-calendar-days"></i></span>
                        <div class="aigw-stat-label">{$LANG->getModule('stat_requests_month')}</div>
                        <div class="aigw-stat-value">{$MONTH.requests|dnumber}</div>
                        <div class="aigw-stat-sub">{$MONTH.tokens|tokens} token</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-8">
            <div class="card aigw-card h-100">
                <div class="card-header">
                    <h2 class="aigw-card-title"><i class="fa-solid fa-chart-line"></i> {$LANG->getModule('chart_14_days')}</h2>
                    <a href="{$USAGE_URL}" class="btn btn-sm btn-link">{$LANG->getModule('view_detail')} <i class="fa-solid fa-arrow-right"></i></a>
                </div>
                <div class="card-body">
                    <div class="aigw-chart-wrap"><canvas id="aigw-chart" aria-label="{$LANG->getModule('chart_14_days')}" role="img"></canvas></div>
                    <script type="application/json" id="aigw-chart-data">{$CHART}</script>
                    <script type="application/json" id="aigw-chart-lang">{ "requests": "{$LANG->getModule('requests')}", "cost": "{$LANG->getModule('cost')}" }</script>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card aigw-card h-100">
                <div class="card-header">
                    <h2 class="aigw-card-title"><i class="fa-solid fa-ranking-star"></i> {$LANG->getModule('top_models_month')}</h2>
                </div>
                <div class="card-body">
                    {if empty($TOP_MODELS)}
                    <div class="aigw-empty"><i class="fa-regular fa-chart-bar"></i><p>{$LANG->getModule('no_usage_yet')}</p></div>
                    {else}
                    <ul class="aigw-toplist">
                        {foreach from=$TOP_MODELS item=m}
                        <li>
                            <div class="d-flex justify-content-between"><code>{$m.model|escape:'html'}</code><strong>{$m.charged|money}</strong></div>
                            <small class="text-body-secondary">{$m.requests|dnumber} {$LANG->getModule('requests')} · {$m.tokens|tokens} token</small>
                        </li>
                        {/foreach}
                    </ul>
                    {/if}
                </div>
            </div>
        </div>
    </div>

    <div class="card aigw-card mb-3">
        <div class="card-header">
            <h2 class="aigw-card-title"><i class="fa-solid fa-key"></i> {$LANG->getModule('api_keys')} <span class="badge text-bg-light">{$KEYS|count}/{$MAX_KEYS}</span></h2>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#aigw-create-key"><i class="fa-solid fa-plus"></i> {$LANG->getModule('key_create')}</button>
        </div>
        <div class="card-body p-0">
            {if empty($KEYS)}
            <div class="aigw-empty py-5">
                <i class="fa-solid fa-key"></i>
                <p>{$LANG->getModule('no_keys')}</p>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#aigw-create-key"><i class="fa-solid fa-plus"></i> {$LANG->getModule('key_create_first')}</button>
            </div>
            {else}
            <div class="table-responsive">
                <table class="table aigw-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>{$LANG->getModule('key_name')}</th>
                            <th>{$LANG->getModule('key')}</th>
                            <th>{$LANG->getModule('limits')}</th>
                            <th class="text-end">{$LANG->getModule('spent')}</th>
                            <th>{$LANG->getModule('last_used')}</th>
                            <th class="text-end"></th>
                        </tr>
                    </thead>
                    <tbody>
                        {foreach from=$KEYS item=k}
                        <tr>
                            <td>
                                <div class="fw-semibold">{$k.title|escape:'html'}</div>
                                <span class="badge rounded-pill text-bg-{$k.status_class}">{if $k.expired}{$LANG->getModule('key_expired')}{else}{$LANG->getModule("key_status_`$k.status`")}{/if}</span>
                            </td>
                            <td><code class="aigw-hint">{$k.key_hint|escape:'html'}</code></td>
                            <td class="small text-body-secondary">
                                <div>{$k.rpm_limit|dnumber} rpm · {$k.concurrency_limit|dnumber} {$LANG->getModule('concurrent')}</div>
                                {if $k.daily_limit > 0}<div>{$LANG->getModule('per_day')}: {$k.day_cost_now|money} / {$k.daily_limit|money}</div>{/if}
                                {if $k.monthly_limit > 0}<div>{$LANG->getModule('per_month')}: {$k.month_cost_now|money} / {$k.monthly_limit|money}</div>{/if}
                                {if not empty($k.allowed_models)}<div><i class="fa-solid fa-filter"></i> {$k.allowed_models|escape:'html'|truncate:40}</div>{/if}
                            </td>
                            <td class="text-end">
                                <div class="fw-semibold">{$k.total_cost|money}</div>
                                <small class="text-body-secondary">{$k.total_requests|dnumber} req</small>
                            </td>
                            <td class="small text-body-secondary">{if $k.last_used}{$k.last_used|dtime:'d/m/Y H:i'}{else}-{/if}</td>
                            <td class="text-end text-nowrap">
                                {if $k.status neq 2}
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-aigw-action="toggle" data-id="{$k.id}" title="{if $k.status eq 1}{$LANG->getModule('key_disable')}{else}{$LANG->getModule('key_enable')}{/if}"><i class="fa-solid {if $k.status eq 1}fa-pause{else}fa-play{/if}"></i></button>
                                {/if}
                                <button type="button" class="btn btn-sm btn-outline-danger" data-aigw-action="delete" data-id="{$k.id}" data-confirm="{$LANG->getModule('key_delete_confirm')}" title="{$LANG->getGlobal('delete')}"><i class="fa-solid fa-trash"></i></button>
                            </td>
                        </tr>
                        {/foreach}
                    </tbody>
                </table>
            </div>
            {/if}
        </div>
    </div>

    <div class="card aigw-card mb-3">
        <div class="card-header">
            <h2 class="aigw-card-title"><i class="fa-solid fa-plug"></i> {$LANG->getModule('quickstart')}</h2>
        </div>
        <div class="card-body">
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label small text-body-secondary mb-1">{$LANG->getModule('base_url_anthropic')}</label>
                    <div class="input-group">
                        <input type="text" class="form-control font-monospace" readonly value="{$GATEWAY_URL}" id="aigw-base-a">
                        <button class="btn btn-outline-secondary" type="button" data-copy="#aigw-base-a"><i class="fa-regular fa-copy"></i></button>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label small text-body-secondary mb-1">{$LANG->getModule('base_url_openai')}</label>
                    <div class="input-group">
                        <input type="text" class="form-control font-monospace" readonly value="{$GATEWAY_URL}/v1" id="aigw-base-o">
                        <button class="btn btn-outline-secondary" type="button" data-copy="#aigw-base-o"><i class="fa-regular fa-copy"></i></button>
                    </div>
                </div>
            </div>
            <ul class="nav nav-pills aigw-pills mb-3" role="tablist">
                <li class="nav-item" role="presentation"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#qs-claude" type="button" role="tab">Claude Code</button></li>
                <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#qs-codex" type="button" role="tab">Codex CLI</button></li>
                <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#qs-openai" type="button" role="tab">OpenAI SDK</button></li>
                <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#qs-anthropic" type="button" role="tab">Anthropic SDK</button></li>
                <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#qs-curl" type="button" role="tab">cURL</button></li>
            </ul>
            <div class="tab-content">
                <div class="tab-pane fade show active" id="qs-claude" role="tabpanel">
                    <p class="small text-body-secondary">{$LANG->getModule('qs_claude')}</p>
<div class="aigw-code"><button type="button" class="aigw-code-copy" data-copy-code><i class="fa-regular fa-copy"></i></button><pre><code>export ANTHROPIC_BASE_URL="{$GATEWAY_URL}"
export ANTHROPIC_AUTH_TOKEN="sk-aigw-..."
claude</code></pre></div>
                </div>
                <div class="tab-pane fade" id="qs-codex" role="tabpanel">
                    <p class="small text-body-secondary">{$LANG->getModule('qs_codex')}</p>
<div class="aigw-code"><button type="button" class="aigw-code-copy" data-copy-code><i class="fa-regular fa-copy"></i></button><pre><code># ~/.codex/config.toml
model = "gpt-5"
model_provider = "aigw"

[model_providers.aigw]
name = "AI Gateway"
base_url = "{$GATEWAY_URL}/v1"
env_key = "AIGW_API_KEY"
wire_api = "responses"

# Terminal:
# export AIGW_API_KEY="sk-aigw-..."</code></pre></div>
                </div>
                <div class="tab-pane fade" id="qs-openai" role="tabpanel">
                    <p class="small text-body-secondary">{$LANG->getModule('qs_openai')}</p>
<div class="aigw-code"><button type="button" class="aigw-code-copy" data-copy-code><i class="fa-regular fa-copy"></i></button><pre><code>from openai import OpenAI

client = OpenAI(base_url="{$GATEWAY_URL}/v1", api_key="sk-aigw-...")
resp = client.chat.completions.create(
    model="claude-sonnet-4-5",
    messages=[{literal}{"role": "user", "content": "Xin chào"}{/literal}],
)
print(resp.choices[0].message.content)</code></pre></div>
                </div>
                <div class="tab-pane fade" id="qs-anthropic" role="tabpanel">
                    <p class="small text-body-secondary">{$LANG->getModule('qs_anthropic')}</p>
<div class="aigw-code"><button type="button" class="aigw-code-copy" data-copy-code><i class="fa-regular fa-copy"></i></button><pre><code>import anthropic

client = anthropic.Anthropic(base_url="{$GATEWAY_URL}", api_key="sk-aigw-...")
msg = client.messages.create(
    model="gpt-5-mini",
    max_tokens=1024,
    messages=[{literal}{"role": "user", "content": "Xin chào"}{/literal}],
)
print(msg.content[0].text)</code></pre></div>
                </div>
                <div class="tab-pane fade" id="qs-curl" role="tabpanel">
                    <p class="small text-body-secondary">{$LANG->getModule('qs_curl')}</p>
<div class="aigw-code"><button type="button" class="aigw-code-copy" data-copy-code><i class="fa-regular fa-copy"></i></button><pre><code>curl {$GATEWAY_URL}/v1/chat/completions \
  -H "Authorization: Bearer sk-aigw-..." \
  -H "Content-Type: application/json" \
  -d '{literal}{"model": "claude-haiku-4-5", "stream": true, "messages": [{"role": "user", "content": "Xin chào"}]}{/literal}'</code></pre></div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="aigw-create-key" tabindex="-1" aria-labelledby="aigw-create-key-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content aigw-form" data-aigw-form="create" novalidate>
                <div class="modal-header">
                    <h3 class="modal-title fs-5" id="aigw-create-key-title"><i class="fa-solid fa-key"></i> {$LANG->getModule('key_create')}</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{$LANG->getGlobal('close')}"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="aigw-key-title" class="form-label">{$LANG->getModule('key_name')} <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="aigw-key-title" name="title" maxlength="100" placeholder="{$LANG->getModule('key_name_placeholder')}" required>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label for="aigw-key-daily" class="form-label">{$LANG->getModule('daily_limit')}</label>
                            <input type="number" min="0" step="any" class="form-control" id="aigw-key-daily" name="daily_limit" placeholder="0">
                        </div>
                        <div class="col-6">
                            <label for="aigw-key-monthly" class="form-label">{$LANG->getModule('monthly_limit')}</label>
                            <input type="number" min="0" step="any" class="form-control" id="aigw-key-monthly" name="monthly_limit" placeholder="0">
                        </div>
                        <div class="col-12"><div class="form-text mt-0">{$LANG->getModule('limit_zero_hint')}</div></div>
                    </div>
                    <div>
                        <label for="aigw-key-models" class="form-label">{$LANG->getModule('allowed_models')}</label>
                        <textarea class="form-control font-monospace" id="aigw-key-models" name="allowed_models" rows="2" placeholder="claude-*&#10;gpt-5-mini"></textarea>
                        <div class="form-text">{$LANG->getModule('allowed_models_hint')}</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">{$LANG->getGlobal('cancel')}</button>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-wand-magic-sparkles"></i> {$LANG->getModule('key_create')}</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="aigw-new-key" tabindex="-1" aria-labelledby="aigw-new-key-title" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header border-0">
                    <h3 class="modal-title fs-5" id="aigw-new-key-title"><i class="fa-solid fa-circle-check text-success"></i> {$LANG->getModule('key_created')}</h3>
                </div>
                <div class="modal-body pt-0">
                    <div class="alert alert-warning small"><i class="fa-solid fa-eye-slash"></i> {$LANG->getModule('key_show_once')}</div>
                    <div class="input-group input-group-lg">
                        <input type="text" class="form-control font-monospace fs-6" id="aigw-new-key-value" readonly>
                        <button class="btn btn-primary" type="button" data-copy="#aigw-new-key-value"><i class="fa-regular fa-copy"></i> {$LANG->getModule('copy')}</button>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light" data-aigw-reload>{$LANG->getModule('key_saved_close')}</button>
                </div>
            </div>
        </div>
    </div>
</div>
