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
    <title>Reset Password · Cyb3rC1ph3r</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-KK94CHFLLe+nY2dmCWGMq91rCGa5gtU4mk92HdvYe+M/SXH301p5ILy+dN9+nJOZ" crossorigin="anonymous">
    <link rel="stylesheet" href="<?php echo $e($route->urlFor('home')); ?>files/css/main.css">
</head>
<body>
<div class="form-ekyc">
  <?php if ((string) $type === '0') { ?>
    <form action="<?php echo $e($route->urlFor('sendResetOTP')); ?>" method="post">
      <h1 class="h3 mb-3 fw-normal">Reset Password</h1>
      <?php if (isset($message)) { ?>
        <div class="alert alert-secondary" role="alert"><?php echo $e($message); ?></div>
      <?php } ?>
      <?php if (isset($_SESSION['message'])) { ?>
        <div class="alert alert-secondary" role="alert"><?php echo $e($_SESSION['message']); unset($_SESSION['message']); ?></div>
      <?php } ?>
      <div class="mb-3">
        <label for="reset_email">Email</label>
        <input type="email" class="form-control" name="reset_email" id="reset_email" required>
      </div>
      <?php echo $csrf->input('sendotp-form', -1, 1); ?>
      <button class="w-100 btn btn-lg btn-primary" type="submit">Send OTP</button>
    </form>
  <?php } else { ?>
    <form action="<?php echo $e($route->urlFor('verifyResetOTP')); ?>" method="post">
      <h1 class="h3 mb-3 fw-normal">Verify Reset OTP</h1>
      <?php if (isset($message)) { ?>
        <div class="alert alert-secondary" role="alert"><?php echo $e($message); ?></div>
      <?php } ?>
      <?php if (isset($_SESSION['message'])) { ?>
        <div class="alert alert-secondary" role="alert"><?php echo $e($_SESSION['message']); unset($_SESSION['message']); ?></div>
      <?php } ?>
      <div class="mb-3">
        <label for="reset_email">Email</label>
        <input type="email" class="form-control" name="reset_email" id="reset_email" value="<?php echo $e($reset_email ?? ''); ?>" required readonly>
      </div>
      <div class="mb-3">
        <label for="reset_otp">OTP</label>
        <input type="text" class="form-control" name="reset_otp" id="reset_otp" required autocomplete="one-time-code">
      </div>
      <?php echo $csrf->input('verifyotp-form', -1, 1); ?>
      <button class="w-100 btn btn-lg btn-primary" type="submit">Verify OTP</button>
    </form>
  <?php } ?>
</div>
</body>
</html>
