{* Khác bản gốc: lỗi hiện dưới ô nhập (feedback) thay cho bong bóng, và khung info để trống khi chưa có thông báo *}
<form action="{$smarty.const.NV_BASE_SITEURL}index.php?{$smarty.const.NV_LANG_VARIABLE}={$smarty.const.NV_LANG_DATA}&amp;{$smarty.const.NV_NAME_VARIABLE}={$MODULE_NAME}&amp;{$smarty.const.NV_OP_VARIABLE}=login" method="post"
    data-toggle="userLogin" data-precheck="nv_precheck_form"
    autocomplete="off" novalidate {$CAPTCHA_ATTRS}
    data-note-webview1="{$LANG->getModule('note_webview1')}"
    data-note-webview2="{$LANG->getModule('note_webview2')}"
    data-note-webview3="{$LANG->getModule('note_webview3')}"
>
    <input type="hidden" name="_csrf" value="{$CSRF}">
    <input type="hidden" name="cant_do_2step" value="0">
    {if not empty($NV_HEADER)}
    <input type="hidden" name="nv_header" value="{$NV_HEADER}">
    {/if}
    {if not empty($NV_REDIRECT)}
    <input type="hidden" name="nv_redirect" value="{$NV_REDIRECT}">
    {/if}
    <div data-area="info" data-default="" role="status"></div>
    <div data-area="form">
        <div data-area="step1">
            <div class="ag-field">
                <label class="form-label" for="nv_login">{$LANG->getGlobal('username_email')}</label>
                <div class="input-group">
                    <span class="input-group-text">{include file='icon.tpl' name='user'}</span>
                    <input type="text" autocomplete="username" class="form-control" id="nv_login" name="nv_login" maxlength="100" value=""
                        placeholder="{$LANG->getGlobal('username_email')}"
                        data-error-mess="{$LANG->getGlobal('username_empty')}"
                        data-valid data-error-type="feedback" aria-describedby="nv_login_err"
                    >
                </div>
                <div class="invalid-feedback" id="nv_login_err"></div>
            </div>
            <div class="ag-field">
                <label class="form-label" for="nv_password">{$LANG->getGlobal('password')}</label>
                <div class="input-group">
                    <span class="input-group-text">{include file='icon.tpl' name='lock'}</span>
                    <input type="password" autocomplete="current-password" class="form-control" id="nv_password" name="nv_password" maxlength="100" value=""
                        placeholder="{$LANG->getGlobal('password')}"
                        data-error-mess="{$LANG->getGlobal('password_empty')}"
                        data-valid data-error-type="feedback" aria-describedby="nv_password_err"
                    >
                </div>
                <div class="invalid-feedback" id="nv_password_err"></div>
            </div>
            <div class="ag-submit-row">
                <button type="button" class="btn btn-secondary ag-btn-square" data-bs-toggle="tooltip" data-bs-trigger="hover" title="{$LANG->getGlobal('reset')}" aria-label="{$LANG->getGlobal('reset')}" data-toggle="nv-reset-form">
                    {include file='icon.tpl' name='reset'}
                </button>
                <button type="submit" class="btn btn-primary">
                    <span>{$LANG->getGlobal('loginsubmit')}</span>{include file='icon.tpl' name='arrow'}
                </button>
            </div>
            <div class="ag-passkey d-none" data-area="passkey-ctn">
                <button class="btn btn-secondary w-100 d-none" type="button" data-toggle="passkey-btn">
                    <i class="fa-solid fa-key" data-icon="fa-key" aria-hidden="true"></i> <span>{$LANG->getGlobal('passkey_login')}</span>
                </button>
                <a class="btn btn-secondary w-100 d-none" href="#" role="button" data-toggle="passkey-link">
                    <i class="fa-solid fa-key" aria-hidden="true"></i> <span>{$LANG->getGlobal('passkey_login')}</span>
                </a>
                <div class="ag-form-error d-none" role="alert" data-area="passkey-error"></div>
            </div>
        </div>
        <div data-area="step2" class="d-none">
            <div class="d-none" data-item="app">
                <div class="ag-field">
                    <label class="form-label" for="nv_totppin">{$LANG->getGlobal('2teplogin_totppin_label')}</label>
                    <div class="input-group">
                        <span class="input-group-text">{include file='icon.tpl' name='key'}</span>
                        <input type="text" class="form-control ag-mono" placeholder="{$LANG->getGlobal('2teplogin_totppin_placeholder')}"
                            value="" name="nv_totppin" id="nv_totppin" minlength="6" maxlength="6" inputmode="numeric" autocomplete="one-time-code"
                            data-valid data-error-type="feedback" aria-describedby="nv_totppin_err"
                            data-error-mess="{$LANG->getGlobal('2teplogin_totppin_placeholder')}"
                        >
                    </div>
                    <div class="invalid-feedback" id="nv_totppin_err"></div>
                </div>
                <div class="ag-submit-row">
                    <button type="button" class="btn btn-secondary" data-toggle="validReset2fa">{$LANG->getGlobal('reset')}</button>
                    <button class="btn btn-primary" type="submit"><span>{$LANG->getGlobal('verify')}</span></button>
                </div>
            </div>
            <div class="d-none" data-item="code">
                <div class="ag-field">
                    <label class="form-label" for="nv_backupcodepin">{$LANG->getGlobal('2teplogin_code_label')}</label>
                    <div class="input-group">
                        <span class="input-group-text">{include file='icon.tpl' name='key'}</span>
                        <input type="text" class="form-control ag-mono" placeholder="{$LANG->getGlobal('2teplogin_code_placeholder')}"
                            value="" name="nv_backupcodepin" id="nv_backupcodepin" minlength="8" maxlength="8"
                            data-valid data-error-type="feedback" aria-describedby="nv_backupcodepin_err"
                            data-error-mess="{$LANG->getGlobal('2teplogin_code_placeholder')}"
                        >
                    </div>
                    <div class="invalid-feedback" id="nv_backupcodepin_err"></div>
                </div>
                <div class="ag-submit-row">
                    <button type="button" class="btn btn-secondary" data-toggle="validReset2fa">{$LANG->getGlobal('reset')}</button>
                    <button class="btn btn-primary" type="submit"><span>{$LANG->getGlobal('verify')}</span></button>
                </div>
            </div>
            <div class="d-none" data-item="key">
                <p class="ag-auth-note">{$LANG->getGlobal('2fa_method_key2')}</p>
                <div class="ag-form-error d-none" role="alert" data-area="passkey-error"></div>
                <button class="btn btn-primary w-100" type="button" data-toggle="passkey-verify">
                    <i class="fa-solid fa-key" data-icon="fa-key" aria-hidden="true"></i> <span>{$LANG->getGlobal('2fa_method_key1')}</span>
                </button>
                <input type="hidden" name="auth_assertion" value="">
            </div>
            <div class="ag-2fa-methods" data-area="step2-methods" data-is-key="0">
                <p class="ag-2fa-title">{$LANG->getGlobal('2fa_problems')}</p>
                <ul>
                    <li data-area="2fa-cctn"><a href="#" role="button" data-toggle="2fa-choose" data-method="key">{$LANG->getGlobal('2fa_method_key')}</a></li>
                    <li data-area="2fa-cctn"><a href="#" role="button" data-toggle="2fa-choose" data-method="app">{$LANG->getGlobal('2fa_method_app')}</a></li>
                    <li data-area="2fa-cctn"><a href="#" role="button" data-toggle="2fa-choose" data-method="code">{$LANG->getGlobal('2fa_method_code')}</a></li>
                    <li data-area="2fa-cctn"><a href="#" role="button" data-toggle="2fa-choose-recovery">{$LANG->getGlobal('2fa_recovery')}</a></li>
                </ul>
            </div>
        </div>

        <div class="alert alert-warning d-none" role="alert" data-toggle="webview-warning"></div>

        {if $smarty.const.NV_OPENID_ALLOWED}
        {* Đăng nhập bằng dịch vụ khác, chỉ hiện dịch vụ đang bật trong cấu hình *}
        <div class="ag-auth-divider"><span>{$LANG->getModule('login_with')}</span></div>
        {if in_array('google-identity', $GCONFIG.openid_servers, true)}
        <script src="https://accounts.google.com/gsi/client" async defer></script>
        <div id="g_id_onload" data-client_id="{$GCONFIG.google_client_id}" data-context="signin"
            data-ux_mode="popup" data-callback="GIDHandleCredentialResponse"
            data-itp_support="true" data-use_fedcm_for_prompt="true"
            data-url="{$smarty.const.NV_BASE_SITEURL}index.php?{$smarty.const.NV_LANG_VARIABLE}={$smarty.const.NV_LANG_DATA}&amp;{$smarty.const.NV_NAME_VARIABLE}={$MODULE_NAME}&amp;{$smarty.const.NV_OP_VARIABLE}=oauth&amp;server=google-identity"
            data-csrf="{$OAUTH_CHECKSS}" data-redirect="{$NV_REDIRECT}">
        </div>
        <div class="g_id_signin" data-type="standard" data-shape="rectangular"
            data-theme="outline" data-text="signin_with" data-size="large"
            data-locale="{$smarty.const.NV_LANG_INTERFACE}" data-logo_alignment="center" data-width="300">
        </div>
        <div id="g_id_confirm" class="d-none">
            <div class="alert alert-info" role="alert">
                <p>{$LANG->getModule('g_id_confirm')}</p>
                <a href="" class="btn btn-primary">{$LANG->getModule('g_id_confirm2')}</a>
            </div>
        </div>
        {/if}
        <div class="ag-oauth">
            {assign var="oauth_icons" value=[
                'google' => '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M21.8 12.2c0-.7-.1-1.4-.2-2H12v3.8h5.5c-.2 1.2-1 2.3-2 3v2.5h3.3c1.9-1.8 3-4.4 3-7.3z" fill="#4285F4"/><path d="M12 22c2.7 0 5-.9 6.7-2.5l-3.3-2.5c-.9.6-2.1 1-3.4 1-2.6 0-4.8-1.8-5.6-4.1H3v2.6C4.7 19.8 8.1 22 12 22z" fill="#34A853"/><path d="M6.4 13.9c-.2-.6-.3-1.2-.3-1.9s.1-1.3.3-1.9V7.5H3C2.4 8.9 2 10.4 2 12s.4 3.1 1 4.5l3.4-2.6z" fill="#FBBC05"/><path d="M12 6c1.5 0 2.8.5 3.9 1.5l2.9-2.9C17 2.9 14.7 2 12 2 8.1 2 4.7 4.2 3 7.5l3.4 2.6C7.2 7.8 9.4 6 12 6z" fill="#EA4335"/></svg>',
                'facebook' => '<svg viewBox="0 0 24 24" fill="#1877F2" aria-hidden="true"><path d="M22 12a10 10 0 1 0-11.56 9.88v-6.99H7.9V12h2.54V9.8c0-2.5 1.49-3.89 3.77-3.89 1.09 0 2.24.2 2.24.2v2.46h-1.26c-1.24 0-1.63.77-1.63 1.56V12h2.78l-.44 2.89h-2.34v6.99A10 10 0 0 0 22 12z"/></svg>',
                'zalo' => '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="4" fill="#0068FF"/><text x="12" y="15.5" text-anchor="middle" fill="#fff" font-family="sans-serif" font-size="8.5" font-weight="700">Zalo</text></svg>'
            ]}
            {foreach from=$GCONFIG.openid_servers item=server}
            {if $server == 'google-identity'}
                {continue}
            {/if}
            {assign var="server_name" value=$server|replace:'-':' '|capitalize}
            <a class="btn btn-secondary" href="{$smarty.const.NV_BASE_SITEURL}index.php?{$smarty.const.NV_LANG_VARIABLE}={$smarty.const.NV_LANG_DATA}&amp;{$smarty.const.NV_NAME_VARIABLE}={$MODULE_NAME}&amp;{$smarty.const.NV_OP_VARIABLE}=oauth&amp;server={$server}&amp;nv_redirect={$NV_REDIRECT ?: $DEFAULT_REDIRECT}" data-toggle="openID_load" aria-label="{$LANG->getModule('login_with')} {$server_name}">
                {if isset($oauth_icons[$server])}{$oauth_icons[$server]}{else}{include file='icon.tpl' name='sso'}{/if}<span>{$server_name}</span>
            </a>
            {/foreach}
        </div>
        {/if}
    </div>
    {include file='nav.tpl'}
</form>
