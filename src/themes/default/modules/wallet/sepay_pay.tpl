<!-- BEGIN: main -->
<h1 class="mb-3">
    {LANG.paygate_atm} {ROW_PAYMENT.paymentname}
</h1>
<!-- BEGIN: error -->
<div class="alert alert-danger">{ERROR}</div>
<!-- END: error -->
<form method="post" action="{FORM_ACTION}" enctype="multipart/form-data" {CAPTCHA_ATTRS}>
    <div class="card mb-3">
        <div class="card-body">
            <div class="row mb-3">
                <label class="col-form-label col-md-4 pt-0">
                    {LANG.customer_content}:
                </label>
                <div class="col-md-7 mt-md-70">
                    <strong class="text-danger">{ORDER.order_object} {ORDER.code}</strong>
                </div>
            </div>
            <div class="row mb-3">
                <label class="col-form-label col-md-4 pt-0">
                    {LANG.customer_money}:
                </label>
                <div class="col-md-7 mt-md-70">
                    <strong class="text-danger">{ORDER.money_amount} {ORDER.money_unit}</strong>
                </div>
            </div>
            <div class="row mb-3">
                <label class="col-form-label col-md-4" for="element_to_account">
                    {LANG.atm_toacc} <i class="text-danger">(*)</i>:
                </label>
                <div class="col-md-7">
                    <select class="form-select" name="to_account" id="element_to_account">
                        <option value="">{LANG.chose_account_number}</option>
                        <!-- BEGIN: account -->
                        <option value="{ACCOUNT_NO}"{ACCOUNT_SELECTED}>{ACCOUNT_NAME}</option>
                        <!-- END: account -->
                    </select>
                </div>
            </div>
            <div class="row">
                <div class="col-md-12 text-center">
                    <input type="hidden" value="1" name="fsubmit">
                    <input class="btn btn-primary" type="submit" value="{LANG.customer_submit}">
                </div>
            </div>
        </div>
    </div>
</form>
<!-- END: main -->
