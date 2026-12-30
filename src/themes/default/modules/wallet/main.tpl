<!-- BEGIN: main -->
<!-- BEGIN: payport_content -->
<div class="clearfix mb-3">{PAYPORT_CONTENT}</div>
<!-- END: payport_content -->
<!-- BEGIN: payment -->
<h1 class="mb-3">{LANG.select_pay}</h1>
<div class="mb-3">
    <div class="row">
        <!-- BEGIN: paymentloop -->
        <div class="col-sm-6 col-md-4">
            <div class="payport-item">
                <a title="{DATA_PAYMENT.name}" href="#" class="im" data-toggle="paymentsel" data-payment="{DATA_PAYMENT.payment}"><img src="{DATA_PAYMENT.images_button}" alt="{DATA_PAYMENT.name}"></a>
                <h3 class="text-center"><a title="{DATA_PAYMENT.name}" href="#" data-toggle="paymentsel" data-payment="{DATA_PAYMENT.payment}">{DATA_PAYMENT.name}</a></h3>
            </div>
        </div>
        <!-- END: paymentloop -->
    </div>
    <div class="payment-guide-ctn" id="payment-guide-ctn">
        <!-- BEGIN: paymentguideloop -->
        <div class="d-none payment-guide-item" id="payment-guide-{DATA_PAYMENT.payment}">
            <div class="card mb-3">
                <div class="card-body">
                    <h2>{DATA_PAYMENT.name}</h2>
                    <hr>
                    <!-- BEGIN: guide -->
                    <div class="mb-3">{DATA_PAYMENT.guide}</div>
                    <!-- END: guide -->
                    <div class="text-center">
                        <a href="{DATA_PAYMENT.url}" class="btn btn-primary">{LANG.continue}</a>
                    </div>
                </div>
            </div>
        </div>
        <!-- END: paymentguideloop -->
    </div>
</div>
<!-- END: payment -->
<!-- END: main -->
