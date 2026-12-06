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
    <title>Set New Password · Cyb3rC1ph3r</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-KK94CHFLLe+nY2dmCWGMq91rCGa5gtU4mk92HdvYe+M/SXH301p5ILy+dN9+nJOZ" crossorigin="anonymous">
    <link rel="stylesheet" href="<?php echo $e($route->urlFor('home')); ?>files/css/main.css">
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.4/jquery.min.js"></script>
</head>
<body>
<div class="form-ekyc">
  <?php if (isset($status) && $status === '1') { ?>
    <div class="alert alert-success" role="alert">
      Password updated securely and all previous sessions revoked. <a href="<?php echo $e($route->urlFor('home')); ?>">Sign in</a>.
    </div>
  <?php } else { ?>
    <form action="<?php echo $e($route->urlFor('updatePass', ['link' => $link])); ?>" method="post" id="resetpassform">
      <h1 class="h3 mb-3 fw-normal">Set New Password</h1>
      <?php if (isset($status) && $status === '0') { ?>
        <div class="alert alert-danger" role="alert">
          <?php echo $e($error_message ?? 'Error while updating password, please try again.'); ?>
        </div>
      <?php } ?>
      <div class="mb-3">
        <label for="new_pass">New Password (min 8 chars, upper, lower, digit)</label>
        <input type="password" class="form-control" name="new_pass" id="new_pass" required minlength="8" autocomplete="new-password">
      </div>
      <div class="mb-3">
        <label for="renew_pass">Confirm Password</label>
        <input type="password" class="form-control" name="renew_pass" id="renew_pass" required minlength="8" autocomplete="new-password">
      </div>
      <?php echo $csrf->input('newpass-form', -1, 1); ?>
      <button class="w-100 btn btn-lg btn-primary" type="submit">Update Password</button>
    </form>
  <?php } ?>
</div>
<script src="<?php echo $e($route->urlFor('home')); ?>files/js/jquery.validate.min.js"></script>
<script>
  $("#resetpassform").validate({
    rules: {
      new_pass: { required: true, minlength: 8 },
      renew_pass: { required: true, minlength: 8, equalTo: "#new_pass" }
    },
    submitHandler: function(form) { form.submit(); }
  });
</script>
</body>
</html>
