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
                <div class="col-md-7">
                    <strong class="text-danger">{ORDER.order_object} {ORDER.code}</strong>
                </div>
            </div>
            <div class="row mb-3">
                <label class="col-form-label col-md-4 pt-0">
                    {LANG.customer_money}:
                </label>
                <div class="col-md-7">
                    <strong class="text-danger">{ORDER.money_amount} {ORDER.money_unit}</strong>
                </div>
            </div>
            <!-- BEGIN: vietqr -->
            <div class="row mb-3">
                <label class="col-form-label col-md-4">
                    {LANG.atm_select_acq_id}:
                </label>
                <div class="col-md-7">
                    <div class="btn-group btn-group-pickbank">
                        <button type="button" class="btn btn-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                            <span class="val" data-toggle="btnVietQRBank">{LANG.atm_select_acq_id1}</span> <span></span>
                        </button>
                        <ul class="dropdown-menu">
                            <!-- BEGIN: acq_id -->
                            <li>
                                <a class="dropdown-item" href="#" data-toggle="selVietQRBank" data-shortname="{BANK.short_name}" data-name="{BANK.name}" data-acc="{ACCOUNT_NO}" data-acq="{ACQ_KEY}" data-money="{MONEY_NET}" data-info="{DATA.atm_transaction_info}"><strong>{BANK.short_name}</strong> {BANK.name}</a>
                            </li>
                            <!-- END: acq_id -->
                        </ul>
                        <input type="hidden" name="atm_acq" value="{DATA.atm_acq}">
                    </div>
                    <script type="text/javascript">
                    $(document).ready(function() {
                        var vietQR = $('#vietQRArea');

                        $('[data-toggle="selVietQRBank"]').on('click', function(e) {
                            e.preventDefault();
                            var $this = $(this);

                            $('[name="atm_acq"]').val($this.data('acq'));

                            $('[data-toggle="btnVietQRBank"]').html('{LANG.atm_select_acq_id1}');
                            $('.vietQRArea', vietQR).html('<i class="fa-solid fa-spinner fa-spin"></i> {LANG.atm_processing_api}');
                            vietQR.removeClass('d-none');

                            $.ajax({
                                type: 'POST',
                                url: '{AJAX_ACTION}',
                                data: {
                                    getvietqrcode: '{TOKEND}',
                                    acq: $this.data('acq')
                                },
                                dataType: 'json',
                                cache: false,
                                success: function(respon) {
                                    if (respon.success) {
                                        $('[name="atm_toacc"]').val($this.data('acc'));
                                        $('[name="atm_recvbank"]').val($this.data('name'));
                                        $('[data-toggle="btnVietQRBank"]').html($this.data('shortname'));
                                        $('.vietQRArea', vietQR).html('<img class="img-fluid" src="' + respon.img + '"><div class="mt-2">{SCAN_MESSAGE}</div>');
                                        vietQR.removeClass('d-none');
                                    } else {
                                        $('[data-toggle="btnVietQRBank"]').html('{LANG.atm_select_acq_id1}');
                                        $('.vietQRArea', vietQR).html('');
                                        vietQR.addClass('d-none');
                                        alert(respon.message);
                                    }
                                },
                                error: function(jqXHR, textStatus, errorThrown) {
                                    $('[data-toggle="btnVietQRBank"]').html('{LANG.atm_select_acq_id1}');
                                    console.log(jqXHR, textStatus, errorThrown);
                                    $('.vietQRArea', vietQR).html('');
                                    vietQR.addClass('d-none');
                                    alert('{LANG.exchange_system_error}');
                                }
                            });
                        });

                        if ({DATA.atm_acq} > -1) {
                            $('[data-toggle="selVietQRBank"][data-acq="{DATA.atm_acq}"]').trigger('click');
                        } else if ($('[data-toggle="selVietQRBank"]').length == 1) {
                            $('[data-toggle="selVietQRBank"]:first').trigger('click');
                        }
                    });
                    </script>
                </div>
            </div>
            <div class="row mb-3 d-none" id="vietQRArea">
                <div class="col-md-7 offset-md-4">
                    <div class="vietQRArea"></div>
                </div>
            </div>
            <!-- END: vietqr -->
            <div class="row mb-3{HIDE_ATM}">
                <label class="col-form-label col-md-4">
                    {LANG.atm_sendbank} <i class="text-danger">(*)</i>:
                </label>
                <div class="col-md-7">
                    <input class="form-control" type="text" name="atm_sendbank" value="{DATA.atm_sendbank}">
                </div>
            </div>
            <div class="row mb-3{HIDE_ATM}">
                <label class="col-form-label col-md-4">
                    {LANG.atm_fracc} <i class="text-danger">(*)</i>:
                </label>
                <div class="col-md-7">
                    <input class="form-control" type="text" name="atm_fracc" value="{DATA.atm_fracc}">
                </div>
            </div>
            <div class="row mb-3{HIDE_ATM}">
                <label class="col-form-label col-md-4">
                    {LANG.atm_time}:
                </label>
                <div class="col-md-7">
                    <input class="form-control" type="text" name="atm_time" value="{DATA.atm_time}">
                </div>
            </div>
            <div class="row mb-3{HIDE_ATM}">
                <label class="col-form-label col-md-4">
                    {LANG.atm_toacc} <i class="text-danger">(*)</i>:
                </label>
                <div class="col-md-7">
                    <input class="form-control" type="text" name="atm_toacc" value="{DATA.atm_toacc}">
                </div>
            </div>
            <div class="row mb-3{HIDE_ATM}">
                <label class="col-form-label col-md-4">
                    {LANG.atm_recvbank} <i class="text-danger">(*)</i>:
                </label>
                <div class="col-md-7">
                    <input class="form-control" type="text" name="atm_recvbank" value="{DATA.atm_recvbank}">
                </div>
            </div>
            <div class="row mb-3{HIDE_ATM}">
                <label class="col-form-label col-md-4">
                    {LANG.atm_filedepute}:
                </label>
                <div class="col-md-7">
                    <div class="form-check">
                        <!-- BEGIN: atm_filedepute -->
                        <div>
                            <strong class="text-info">{DATA.atm_filedepute}</strong> &nbsp; <a href="#" class="text-danger" data-toggle="changeAtmFile" data-ipt="atm_filedepute_key" data-file="atm_filedepute">({LANG.atm_changefile})</a>
                        </div>
                        <input type="hidden" name="atm_filedepute_key" value="{DATA.atm_filedepute_key}">
                        <!-- END: atm_filedepute -->
                        <input type="file" name="atm_filedepute"{SHOW_ATM_FILEDEPUTE} value="{DATA.atm_filedepute}">
                    </div>
                </div>
            </div>
            <div class="row mb-3{HIDE_ATM}">
                <label class="col-form-label col-md-4">
                    {LANG.atm_filebill}:
                </label>
                <div class="col-md-7">
                    <div class="form-check">
                        <!-- BEGIN: atm_filebill -->
                        <div>
                            <strong class="text-info">{DATA.atm_filebill}</strong> &nbsp; <a href="#" class="text-danger" data-toggle="changeAtmFile" data-ipt="atm_filebill_key" data-file="atm_filebill">({LANG.atm_changefile})</a>
                        </div>
                        <input type="hidden" name="atm_filebill_key" value="{DATA.atm_filebill_key}">
                        <!-- END: atm_filebill -->
                        <input type="file" name="atm_filebill"{SHOW_ATM_FILEBILL} value="{DATA.atm_filebill}">
                    </div>
                </div>
            </div>
            <div class="row mb-3{HIDE_VIETQR}">
                <label class="col-form-label col-md-4">
                    {LANG.vietqr_screenshots} <i class="text-danger">(*)</i>:
                </label>
                <div class="col-md-7">
                    <div class="form-check">
                        <!-- BEGIN: screenshots -->
                        <div>
                            <strong class="text-info">{DATA.vietqr_screenshots}</strong> &nbsp; <a href="#" class="text-danger" data-toggle="changeAtmFile" data-ipt="vietqr_screenshots_key" data-file="vietqr_screenshots">({LANG.atm_changefile})</a>
                        </div>
                        <input type="hidden" name="vietqr_screenshots_key" value="{DATA.vietqr_screenshots_key}">
                        <!-- END: screenshots -->
                        <input type="file" name="vietqr_screenshots"{SHOW_SCREENSHOTS} value="{DATA.vietqr_screenshots}">
                    </div>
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
