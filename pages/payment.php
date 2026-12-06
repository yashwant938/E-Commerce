<?php
if (!defined('app')) {
    die('Direct access not permitted');
}
$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Property Escrow Payment · Cyb3rC1ph3r</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-KK94CHFLLe+nY2dmCWGMq91rCGa5gtU4mk92HdvYe+M/SXH301p5ILy+dN9+nJOZ" crossorigin="anonymous">
    <link rel="stylesheet" href="<?php echo $e($route->urlFor('home')); ?>files/css/main.css">
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.4/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js" integrity="sha384-ENjdO4Dr2bkBIFxQpeoTz1HIcje39Wm4jDKdf19U8gI4ddQ3GYNS7NTKfAdVQSZe" crossorigin="anonymous"></script>
    <style>
      .payment_box { display: none; width: 100%; }
      .ekyc_box, .ekyc_box button, .razorpay-payment-button { width: 100%; }
    </style>
</head>
<body>
<br>
<section id="lesection">
  <div class="container">
    <main>
      <div class="py-4 text-center">
        <h2>Property Escrow Payment</h2>
      </div>
      <div class="row g-5">
        <div class="col-md-5 col-lg-4 order-md-last">
          <div class="ekyc_box">
            <div class="error-box"></div>
            <div class="mb-3">
              <label for="kyc_email">KYC Email</label>
              <input type="email" class="form-control" id="kyc_email" value="" required>
            </div>
            <div class="mb-3">
              <label for="kyc_password">KYC Password</label>
              <input type="password" class="form-control" id="kyc_password" value="" required>
            </div>
          </div>

          <div class="payment_box">
            <h4 class="d-flex justify-content-between align-items-center mb-3">
              <span class="text-primary">Property</span>
            </h4>
            <ul class="list-group mb-3">
              <li class="list-group-item d-flex justify-content-between lh-sm">
                <div>
                  <h6 class="my-0"><?php echo $e($propertyDetail['location']); ?></h6>
                  <small class="text-muted"><?php echo $e($propertyDetail['address']); ?></small>
                </div>
                <span class="text-muted">&#8377;<?php echo $e($propertyDetail['price']); ?></span>
              </li>
              <li class="list-group-item d-flex justify-content-between">
                <span>Total (INR)</span>
                <strong>&#8377;<?php echo $e($propertyDetail['price']); ?></strong>
              </li>
            </ul>
          </div>

          <div class="card p-2">
            <div class="payment_box">
              <form action="<?php echo $e($route->urlFor('buyPoperty', ['uid' => $propertyDetail['property_uid']])); ?>" method="POST">
                <?php if (!empty($payment_json['key'])) { ?>
                  <script
                    src="https://checkout.razorpay.com/v1/checkout.js"
                    data-key="<?php echo $e($payment_json['key']); ?>"
                    data-amount="<?php echo $e((int) round(((float) $payment_json['amount']) * 100)); ?>"
                    data-currency="INR"
                    data-name="<?php echo $e($payment_json['name']); ?>"
                    data-description="<?php echo $e($payment_json['description']); ?>"
                    data-prefill.name="<?php echo $e($payment_json['prefill']['name']); ?>"
                    data-prefill.email="<?php echo $e($payment_json['prefill']['email']); ?>"
                    data-order_id="<?php echo $e($payment_json['order_id']); ?>">
                  </script>
                <?php } else { ?>
                  <div class="alert alert-info small mb-2">Sandbox Escrow Mode (no live gateway charge).</div>
                  <input type="hidden" name="razorpay_payment_id" value="<?php echo $e('pay_sandbox_' . substr($payment_json['order_id'], -8)); ?>">
                  <input type="hidden" name="razorpay_signature" value="<?php echo $e(hash_hmac('sha256', $payment_json['order_id'] . '|pay_sandbox_' . substr($payment_json['order_id'], -8), Config::webhookSecret())); ?>">
                  <button type="submit" class="btn btn-success w-100">Confirm Sandbox Escrow Settlement</button>
                <?php } ?>
                <input type="hidden" name="kyc_email" id="recheck_kyc_email" required>
                <input type="hidden" name="kyc_password" id="recheck_kyc_password" required>
                <?php echo $csrf->input('submitpayment-form', 300, 1); ?>
              </form>
            </div>
            <div class="ekyc_box">
              <button type="button" class="btn btn-secondary" onclick="verifyKyc();">Verify e-KYC</button>
            </div>
          </div>
        </div>

        <div class="col-md-3 col-lg-4">
          <h4 class="mb-3">Buyer</h4>
          <div class="mb-3">
            <label class="form-label">Name</label>
            <input type="text" class="form-control" disabled value="<?php echo $e($_SESSION['full_name'] ?? ''); ?>">
          </div>
          <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" class="form-control" disabled value="<?php echo $e($_SESSION['email'] ?? ''); ?>">
          </div>
          <div class="mb-3">
            <label class="form-label">Address</label>
            <input type="text" class="form-control" disabled value="<?php echo $e($_SESSION['address'] ?? ''); ?>">
          </div>
        </div>

        <div class="col-md-3 col-lg-4">
          <h4 class="mb-3">Seller</h4>
          <div class="mb-3">
            <label class="form-label">Name</label>
            <input type="text" class="form-control" disabled value="<?php echo $e($propertyDetail['owner_name']); ?>">
          </div>
          <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" class="form-control" disabled value="<?php echo $e($propertyDetail['owner_email']); ?>">
          </div>
          <div class="mb-3">
            <label class="form-label">Address</label>
            <input type="text" class="form-control" disabled value="<?php echo $e($propertyDetail['owner_address']); ?>">
          </div>
        </div>
      </div>
    </main>
  </div>
</section>
<script>
  function verifyKyc() {
    var kyc_email = $("#kyc_email").val();
    var kyc_password = $("#kyc_password").val();
    var token = <?php echo json_encode($csrf->string('paymentcheckkyc-form', 300, 1)); ?>;
    $.post(<?php echo json_encode($route->urlFor('verifyEkyc')); ?>, {
      kyc_email: kyc_email,
      kyc_password: kyc_password,
      token: token
    }, function(data) {
      if (data && String(data.status) === "200") {
        $(".ekyc_box").hide();
        $(".payment_box").show();
        $("#recheck_kyc_email").val(kyc_email);
        $("#recheck_kyc_password").val(kyc_password);
      } else {
        var alertEl = $('<div class="alert alert-danger" role="alert"></div>').text((data && data.message) ? data.message : 'Verification failed.');
        $(".error-box").empty().append(alertEl);
      }
    });
  }
</script>
</body>
</html>
