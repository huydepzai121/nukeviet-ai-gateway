{* Khác bản gốc: mỗi ô có nhãn, lỗi hiện dưới ô nhập (feedback) thay cho bong bóng *}
<form action="{$smarty.const.NV_BASE_SITEURL}index.php?{$smarty.const.NV_LANG_VARIABLE}={$smarty.const.NV_LANG_DATA}&amp;{$smarty.const.NV_NAME_VARIABLE}={$MODULE_NAME}&amp;{$smarty.const.NV_OP_VARIABLE}=lostpass" method="post"
    data-toggle="usersLostPass" data-precheck="nv_precheck_form"
    autocomplete="off" novalidate {$CAPTCHA_ATTRS}
>
    <input type="hidden" name="step" value="step1">
    <input type="hidden" name="checkss" value="{$DATA.checkss}">
    {if not empty($NV_REDIRECT)}
    <input type="hidden" name="nv_redirect" value="{$NV_REDIRECT}">
    {/if}
    <div class="alert alert-info" data-area="info" role="status" data-default="{$LANG->getModule('lostpass_info1')|escape}">{$LANG->getModule('lostpass_info1')}</div>
    <div data-area="form">
        {* Bước 1: Tên đăng nhập hoặc email *}
        <div class="ag-field" data-step="step1">
            <label class="form-label" for="lp_user">{$LANG->getModule('username_or_email')}</label>
            <div class="input-group">
                <span class="input-group-text">{include file='icon.tpl' name='user'}</span>
                <input type="text" class="form-control" id="lp_user" name="userField" maxlength="100" value="" autocomplete="username"
                    placeholder="{$LANG->getModule('username_or_email')}"
                    minlength="3" data-valid data-error-type="feedback" aria-describedby="lp_user_err"
                >
            </div>
            <div class="invalid-feedback" id="lp_user_err"></div>
        </div>

        {* Bước 2: Trả lời câu hỏi bảo mật *}
        <div class="ag-field d-none" data-step="step2">
            <label class="form-label" for="lp_answer">{$LANG->getModule('answer_question')}</label>
            <div class="input-group">
                <span class="input-group-text">{include file='icon.tpl' name='pen'}</span>
                <input type="text" class="form-control" id="lp_answer" name="answer" maxlength="255" value=""
                    placeholder="{$LANG->getModule('answer_question')}"
                    data-valid data-error-type="feedback" aria-describedby="lp_answer_err"
                    data-error-mess="{$LANG->getModule('answer_empty')}"
                >
            </div>
            <div class="invalid-feedback" id="lp_answer_err"></div>
        </div>

        {* Bước 3: Mã xác minh gửi qua email *}
        <div class="ag-field d-none" data-step="step3">
            <label class="form-label" for="lp_verify">{$LANG->getModule('lostpass_key')}</label>
            <div class="input-group">
                <span class="input-group-text">{include file='icon.tpl' name='shield'}</span>
                <input type="text" class="form-control ag-mono" id="lp_verify" name="verifykey" maxlength="10" value="" autocomplete="one-time-code"
                    placeholder="{$LANG->getModule('lostpass_key')}"
                    data-pattern="/^[a-zA-Z0-9]{literal}{10}{/literal}$/" data-valid data-error-type="feedback" aria-describedby="lp_verify_err"
                    data-error-mess="{$LANG->getModule('lostpass_active_error')}"
                >
            </div>
            <div class="invalid-feedback" id="lp_verify_err"></div>
        </div>

        {* Bước 4: Mật khẩu mới *}
        <div class="d-none" data-step="step4">
            <div class="ag-field">
                <label class="form-label" for="lp_newpass">{$LANG->getModule('pass_new')}</label>
                <div class="input-group">
                    <span class="input-group-text">{include file='icon.tpl' name='key'}</span>
                    <input type="password" autocomplete="new-password" class="form-control" id="lp_newpass" name="new_password" maxlength="{$GCONFIG.nv_upassmax}" value=""
                        placeholder="{$LANG->getModule('pass_new')}"
                        data-pattern="{$PASSWORD_PATTERN}" data-valid data-error-type="feedback" aria-describedby="lp_newpass_err"
                        data-error-mess="{$PASSWORD_RULE}"
                    >
                </div>
                <div class="invalid-feedback" id="lp_newpass_err"></div>
            </div>
            <div class="ag-field">
                <label class="form-label" for="lp_repass">{$LANG->getModule('pass_new_re')}</label>
                <div class="input-group">
                    <span class="input-group-text">{include file='icon.tpl' name='key'}</span>
                    <input type="password" autocomplete="new-password" class="form-control" id="lp_repass" name="re_password" maxlength="{$GCONFIG.nv_upassmax}" value=""
                        placeholder="{$LANG->getModule('pass_new_re')}"
                        data-valid data-error-type="feedback" data-valid-callback="userLostpassRepassCheck" aria-describedby="lp_repass_err"
                        data-error-mess="{$LANG->getGlobal('passwordsincorrect')}"
                    >
                </div>
                <div class="invalid-feedback" id="lp_repass_err"></div>
            </div>
        </div>

        <div class="ag-submit-row">
            <button type="submit" class="btn btn-primary">
                {* users.js bật chữ của bước đang làm theo data-step *}
                <span data-step="step1">{$LANG->getModule('lostpass_submit')}</span>
                <span class="d-none" data-step="step2">{$LANG->getGlobal('verify')}</span>
                <span class="d-none" data-step="step3">{$LANG->getGlobal('verify')}</span>
                <span class="d-none" data-step="step4">{$LANG->getModule('change_pass')}</span>
                {include file='icon.tpl' name='arrow'}
            </button>
        </div>
    </div>
</form>
