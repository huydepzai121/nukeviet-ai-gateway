{* Tiêu đề và các bước do layout.auth.tpl vẽ *}
{assign var="FORM_URL" value="`$smarty.const.NV_BASE_SITEURL`index.php?`$smarty.const.NV_LANG_VARIABLE`=`$smarty.const.NV_LANG_DATA`&amp;`$smarty.const.NV_NAME_VARIABLE`=`$MODULE_NAME`&amp;`$smarty.const.NV_OP_VARIABLE`=lostactivelink"}
{if $DATA.step == 2}
{* Bước 2: Trả lời câu hỏi bảo mật *}
<form action="{$FORM_URL}" method="post"
    data-precheck="nv_precheck_form" autocomplete="off" novalidate
>
    <input type="hidden" name="userField" value="{$DATA.userField}">
    <input type="hidden" name="nv_seccode" value="{$DATA.nv_seccode}">
    <input type="hidden" name="checkss" value="{$DATA.checkss}">
    <input type="hidden" name="send" value="1">
    {* info chỉ là chữ «Bước 2» khi không có lỗi, tên bước đã có ở tiêu đề *}
    {if $DATA.info neq $LANG->getModule('step2')}
    <div class="alert alert-danger" role="alert">{$DATA.info}</div>
    {/if}
    <div class="alert alert-info">
        {$LANG->getModule('lostpass_question')}: <strong>{$QUESTION}</strong>
    </div>
    <div class="ag-field">
        <label class="form-label" for="la_answer">{$LANG->getModule('answer_question')}</label>
        <div class="input-group">
            <span class="input-group-text">{include file='icon.tpl' name='pen'}</span>
            <input type="text" class="form-control" id="la_answer" name="answer" maxlength="255" value=""
                placeholder="{$LANG->getModule('answer_question')}"
                data-valid data-error-type="feedback" aria-describedby="la_answer_err"
                data-error-mess="{$LANG->getModule('answer_empty')}"
            >
        </div>
        <div class="invalid-feedback" id="la_answer_err"></div>
    </div>
    <div class="ag-submit-row">
        <button type="submit" class="btn btn-primary">
            <span>{$LANG->getModule('lostactivelink_submit')}</span>{include file='icon.tpl' name='arrow'}
        </button>
    </div>
</form>
{else}
{* Bước 1: Tên đăng nhập hoặc email *}
<form action="{$FORM_URL}" method="post"
    data-precheck="nv_precheck_form" autocomplete="off" novalidate {$CAPTCHA_ATTRS}
>
    <input type="hidden" name="checkss" value="{$DATA.checkss}">
    {if $DATA.info neq $LANG->getModule('step1')}
    <div class="alert alert-danger" role="alert">{$DATA.info}</div>
    {/if}
    <div class="alert alert-info">
        <strong>{$LANG->getModule('lostactive_noactive')}</strong>
        <ul>
            <li>{$LANG->getModule('lostactive_info1')}</li>
            <li>{$LANG->getModule('lostactive_info2')}</li>
        </ul>
    </div>
    <div class="ag-field">
        <label class="form-label" for="la_user">{$LANG->getModule('username_or_email')}</label>
        <div class="input-group">
            <span class="input-group-text">{include file='icon.tpl' name='user'}</span>
            <input type="text" class="form-control" id="la_user" name="userField" maxlength="100" value="" autocomplete="username"
                placeholder="{$LANG->getModule('username_or_email')}"
                minlength="3" data-valid data-error-type="feedback" aria-describedby="la_user_err"
            >
        </div>
        <div class="invalid-feedback" id="la_user_err"></div>
    </div>
    <div class="ag-submit-row">
        <button type="submit" class="btn btn-primary">
            <span>{$LANG->getModule('lostactivelink_submit')}</span>{include file='icon.tpl' name='arrow'}
        </button>
    </div>
</form>
{/if}
{include file='nav.tpl'}
