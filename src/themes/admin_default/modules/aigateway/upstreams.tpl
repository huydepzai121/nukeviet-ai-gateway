<div class="aigw-admin" data-checkss="{$CHECKSS}" data-action="{$FORM_ACTION}">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <div>
            <h2 class="h5 mb-0">{$LANG->getModule('menu_upstreams')}</h2>
            <div class="small text-muted">{$LANG->getModule('upstream_intro')}</div>
        </div>
        <a href="{$ADD_URL}" class="btn btn-primary ms-auto"><i class="fa-solid fa-plus"></i> {$LANG->getModule('upstream_add')}</a>
    </div>
    {if empty($ROWS)}
    <div class="card">
        <div class="card-body text-center py-5">
            <div class="display-6 text-muted mb-2"><i class="fa-solid fa-server"></i></div>
            <p class="mb-3">{$LANG->getModule('upstream_none')}</p>
            <a href="{$ADD_URL}" class="btn btn-primary"><i class="fa-solid fa-plus"></i> {$LANG->getModule('upstream_add')}</a>
        </div>
    </div>
    {else}
    <div class="row g-3">
        {foreach from=$ROWS item=row}
        <div class="col-md-6 col-xxl-4">
            <div class="card h-100 aigw-upstream{if not $row.status} opacity-75{/if}">
                <div class="card-body">
                    <div class="d-flex align-items-start mb-2">
                        <span class="aigw-provider aigw-provider-{$row.provider} me-2">{if $row.catalog_name}{$row.catalog_name|escape:'html'}{else}{$LANG->getModule("provider_{$row.provider}")}{/if}</span>
                        <div class="ms-auto form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" aria-label="{$LANG->getModule('status')}" data-aigw-action="toggle" data-id="{$row.id}"{if $row.status} checked{/if}>
                        </div>
                    </div>
                    <h3 class="h6 mb-1"><a href="{$row.url_edit}" class="text-reset">{$row.title|escape:'html'}</a></h3>
                    <div class="small text-muted text-truncate mb-2">{$row.base_url|default:$LANG->getModule('base_default')|escape:'html'}</div>
                    <div class="mb-2">
                        {foreach from=$row.models_list item=m}<span class="badge bg-body-secondary text-body-emphasis fw-normal me-1 mb-1"><code>{$m|escape:'html'}</code></span>{/foreach}
                        {if $row.models_more gt 0}<span class="badge bg-body-secondary text-muted fw-normal">+{$row.models_more}</span>{/if}
                    </div>
                    <div class="row g-2 small text-center aigw-upstream-stats">
                        <div class="col-3"><div class="text-muted">{$LANG->getModule('priority')}</div><div class="fw-medium">{$row.priority}</div></div>
                        <div class="col-3"><div class="text-muted">{$LANG->getModule('weight')}</div><div class="fw-medium">{$row.weight}</div></div>
                        <div class="col-3"><div class="text-muted">{$LANG->getModule('requests')}</div><div class="fw-medium">{$row.total_requests|dnumber}</div></div>
                        <div class="col-3"><div class="text-muted">{$LANG->getModule('error_rate')}</div><div class="fw-medium{if $row.error_rate gt 10} text-danger{/if}">{$row.error_rate}%</div></div>
                    </div>
                    {if $row.cooling}
                    <div class="alert alert-warning small py-2 px-3 mt-3 mb-0">
                        <i class="fa-solid fa-snowflake"></i> {$LANG->getModule('cooling_for', $row.cool_left)}
                        {if $row.last_error}<div class="text-truncate" title="{$row.last_error|escape:'html'}">{$row.last_error|escape:'html'}</div>{/if}
                    </div>
                    {elseif $row.last_error and $row.last_error_time gt $smarty.now - 86400}
                    <div class="small text-danger text-truncate mt-3" title="{$row.last_error|escape:'html'}"><i class="fa-solid fa-circle-exclamation"></i> {$row.last_error|escape:'html'}</div>
                    {/if}
                </div>
                <div class="card-footer bg-transparent d-flex gap-1 flex-wrap">
                    <button type="button" class="btn btn-sm btn-outline-primary" data-aigw-action="test" data-id="{$row.id}"><i class="fa-solid fa-plug-circle-check" data-icon="fa-plug-circle-check"></i> {$LANG->getModule('test')}</button>
                    {if $row.cooling or $row.fail_count gt 0}<button type="button" class="btn btn-sm btn-outline-warning" data-aigw-action="reset" data-id="{$row.id}" data-refresh="1"><i class="fa-solid fa-rotate"></i> {$LANG->getModule('reset')}</button>{/if}
                    <a href="{$row.url_edit}" class="btn btn-sm btn-outline-secondary ms-auto"><i class="fa-solid fa-pen"></i> {$LANG->getGlobal('edit')}</a>
                    <button type="button" class="btn btn-sm btn-outline-danger" data-aigw-action="delete" data-id="{$row.id}" data-confirm="{$LANG->getModule('confirm_delete')}" data-refresh="1"><i class="fa-solid fa-trash"></i></button>
                </div>
            </div>
        </div>
        {/foreach}
    </div>
    {/if}
</div>
