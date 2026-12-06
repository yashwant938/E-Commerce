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
    <title>Cyb3rC1ph3r Login</title>
    <link rel="stylesheet" href="files/css/landing.css">
    <?php if (Config::captchaEnabled() && $captchaSiteKey !== '') { ?>
      <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    <?php } ?>
    <style>
      .errormsg { color: #dc2626; text-align: center; width: 100%; min-height: 36px; line-height: 1.4; font-size: 15px; padding: 6px 0; }
    </style>
</head>
<body>
  <div class="container">
    <div class="row1">
      <main>
        <img src="files/img/slide3.png" class="slide" alt="Property showcase 1">
        <img src="files/img/slide4.png" class="slide" alt="Property showcase 2">
        <img src="files/img/longin.jpg" class="slide" alt="Property showcase 3">
      </main>
    </div>
    <div class="row2">
      <img class="image" src="files/img/longin.jpg" alt="Cyb3rC1ph3r backdrop">
      <div class="card">
        <form id="login-form" method="POST" action="<?php echo $e($route->urlFor('signin')); ?>">
          <?php if (isset($_SESSION['error_message'])) { ?>
            <div class="errormsg" role="alert">
              <?php echo $e($_SESSION['error_message']); unset($_SESSION['error_message']); ?>
            </div>
          <?php } ?>
          <input type="email" name="email" id="email" placeholder="Email" required autocomplete="username">
          <input type="password" name="password" id="password" placeholder="Password" required autocomplete="current-password">
          <?php echo $csrf->input('login-form', -1, 1); ?>
          <?php if (Config::captchaEnabled() && $captchaSiteKey !== '') { ?>
            <div class="g-recaptcha" data-sitekey="<?php echo $e($captchaSiteKey); ?>"></div>
          <?php } ?>
          <div class="buttons">
            <button type="submit" class="login-button">Login</button>
          </div>
          <a href="<?php echo $e($route->urlFor('signUpForm')); ?>" class="register-button">Sign Up</a>
          <div class="forgot-pass"><a href="<?php echo $e($route->urlFor('resetPassword')); ?>">Forgotten password?</a></div>
        </form>
      </div>
    </div>
  </div>
  <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.4/jquery.min.js"></script>
  <script src="files/js/jquery.validate.min.js"></script>
  <script>
    $("#login-form").validate({
      rules: { password: "required", email: { required: true, email: true } },
      submitHandler: function(form) { form.submit(); }
    });
    const slides = document.querySelectorAll(".slide");
    let counter = 0;
    slides.forEach((slide, index) => { slide.style.top = `${index * 100}%`; });
    const goNext = () => {
      counter = (counter >= slides.length - 1) ? 0 : counter + 1;
      slides.forEach((slide) => { slide.style.transform = `translateY(-${counter * 100}%)`; });
    };
    setInterval(goNext, 4000);
  </script>
</body>
</html>
