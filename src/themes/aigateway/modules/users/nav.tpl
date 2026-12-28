{* Liên kết sang các trang khác của khu tài khoản, dưới biểu mẫu *}
{if not empty($NAVS)}
<ul class="ag-auth-nav" data-area="other-form">
    {foreach from=$NAVS item=nav}
    <li><a href="{$nav.href}">{$nav.title}</a></li>
    {/foreach}
</ul>
{/if}
