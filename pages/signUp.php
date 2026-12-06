<?php
if (!defined('app')) {
    die('Direct access not permitted');
}
$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$captchaSiteKey = Config::captchaSiteKey();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cyb3rC1ph3r Sign Up</title>
    <link rel="stylesheet" href="files/css/signUp.css">
    <style>
      .errormsg { color: #dc2626; text-align: center; width: 100%; min-height: 36px; line-height: 1.4; font-size: 15px; padding: 6px 0; }
    </style>
    <?php if (Config::captchaEnabled() && $captchaSiteKey !== '') { ?>
      <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    <?php } ?>
</head>
<body>
  <div class="registration grid-container">
    <span class="pointed-span">SIGNUP</span>
    <div class="row">
      <div class="ok">
        <form id="signup-form" method="POST" action="<?php echo $e($route->urlFor('signup')); ?>">
          <?php if (isset($_SESSION['error_message'])) { ?>
            <div class="errormsg" role="alert">
              <?php echo $e($_SESSION['error_message']); unset($_SESSION['error_message']); ?>
            </div>
          <?php } ?>
          <div class="input">
            <input type="text" id="full_name" name="full_name" placeholder="Full Name" required maxlength="120">
            <input type="email" id="email" name="email" placeholder="Email" required autocomplete="email">
            <input type="password" id="password" name="password" placeholder="Password (min 8 chars, upper, lower, digit)" required minlength="8" autocomplete="new-password">
            <input type="password" id="repassword" name="repassword" placeholder="Re-enter password" required minlength="8" autocomplete="new-password"><br>
            <?php if (Config::captchaEnabled() && $captchaSiteKey !== '') { ?>
              <div class="g-recaptcha" data-sitekey="<?php echo $e($captchaSiteKey); ?>"></div>
            <?php } ?>
            <?php echo $csrf->input('signup-form', -1, 1); ?>
            <button type="submit" class="signup-button">Signup</button>
          </div>
        </form>
      </div>
    </div>
  </div>
  <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.4/jquery.min.js"></script>
  <script src="files/js/jquery.validate.min.js"></script>
  <script>
    $("#signup-form").validate({
      rules: {
        full_name: { required: true },
        email: { required: true, email: true },
        password: { required: true, minlength: 8 },
        repassword: { required: true, minlength: 8, equalTo: "#password" }
      },
      submitHandler: function(form) { form.submit(); }
    });
  </script>
</body>
</html>
