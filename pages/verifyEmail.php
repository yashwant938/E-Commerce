<?php
if (!defined('app')) {
    die('Direct access not permitted');
}
$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?>
<div class="form-ekyc">
  <form action="<?php echo $e($route->urlFor('verifyEmail')); ?>" method="post">
    <h1 class="h3 mb-3 fw-normal">OTP Verification</h1>
    <p>OTP sent to <?php echo $e($_SESSION['email'] ?? ''); ?></p>
    <?php if (isset($message)) { ?>
      <div class="alert alert-secondary" role="alert"><?php echo $e($message); ?></div>
    <?php } ?>
    <?php if (isset($_SESSION['message'])) { ?>
      <div class="alert alert-secondary" role="alert">
        <?php echo $e($_SESSION['message']); unset($_SESSION['message']); ?>
      </div>
    <?php } ?>
    <div class="mb-3">
      <label for="otp_code">6-Digit OTP</label>
      <input type="text" class="form-control" name="otp_code" id="otp_code" value="" required pattern="[0-9]{5,8}" autocomplete="one-time-code">
    </div>
    <?php echo $csrf->input('verifyemail-form', -1, 1); ?>
    <button class="w-100 btn btn-lg btn-primary" type="submit">Verify Email</button>
  </form>
  <form action="<?php echo $e($route->urlFor('resendEmailOTP')); ?>" method="post" class="mt-3 text-center">
    <?php echo $csrf->input('resendotp-form', 300, 1); ?>
    <button type="submit" class="btn btn-link">Resend OTP</button>
  </form>
</div>
