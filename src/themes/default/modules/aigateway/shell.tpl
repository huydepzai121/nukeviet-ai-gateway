{* Khung chung của các trang bên trong. Mỗi trang kế thừa tệp này và điền các khối:
   attrs (thuộc tính data-* cho script), content (nội dung), modals (hộp thoại).
   Thành viên thấy thanh bên và thanh trên, khách thấy khung công khai giống trang chủ *}
{capture name=aigw_content}{block name=content}{/block}{/capture}
<div class="aigw {if $IS_USER}aigw-ws-shell{else}aigw-pub-shell{/if}" id="aigw-app" {block name=attrs}{/block}>
    {if $IS_USER}
    {include file='sidebar.tpl'}
    <div class="aigw-ws-main">
        {include file='topbar.tpl'}
        <main class="aigw-ws-content">
            {$smarty.capture.aigw_content}
        </main>
    </div>
    {else}
    {include file='public_header.tpl'}
    <main class="aigw-pub-main">
        <div class="aigw-pub-container">
            <div class="aigw-pub-content">
                {$smarty.capture.aigw_content}
            </div>
        </div>
    </main>
    <footer class="aigw-pub-footer">
        <div class="aigw-pub-container aigw-pub-footer-inner">
            <span>&copy; {$YEAR} {$SITE_NAME|escape:'html'} · {$LANG->getModule('lp_footer_desc')}</span>
            <div class="aigw-pub-footer-links">
                <a href="{$URLS.models}">{$LANG->getModule('nav_models')}</a>
                <a href="{$URLS.docs}">{$LANG->getModule('nav_docs')}</a>
                <a href="{$URLS.login}">{$LANG->getModule('home_cta_login')}</a>
            </div>
        </div>
    </footer>
    {/if}
    {block name=modals}{/block}
</div>
