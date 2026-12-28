{* Tiêu đề trang do layout.auth.tpl vẽ. Khi mở trong cửa sổ riêng (có nv_header) trang chỉ có khung trống nên tự vẽ tiêu đề *}
{if not empty($NV_HEADER)}
<div class="aigw ag-auth ag-auth-window">
    <div class="ag-auth-canvas">
        <div class="ag-auth-head">
            <h1 class="ag-auth-title">{$LANG->getModule('login')}</h1>
            <p class="ag-auth-sub">{$GCONFIG.site_name}</p>
        </div>
        {include file='login_form.tpl'}
    </div>
</div>
{else}
{include file='login_form.tpl'}
{/if}
