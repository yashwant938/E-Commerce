<?php
if (!defined('app')) {
    die('Direct access not permitted');
}
$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?>
<div class="form-ekyc">
  <form action="<?php echo $e($route->urlFor('addEkyc')); ?>" method="post" enctype="multipart/form-data">
    <h1 class="h3 mb-3 fw-normal">Identity Verification (e-KYC)</h1>
    <?php if (isset($message)) { ?>
      <div class="alert alert-secondary" role="alert"><?php echo $e($message); ?></div>
    <?php } ?>
    <div class="mb-3">
      <label for="kyc_full_name">Full Name</label>
      <input type="text" class="form-control" name="kyc_full_name" id="kyc_full_name" value="<?php echo $e($_SESSION['full_name'] ?? ''); ?>" required maxlength="120">
    </div>
    <div class="mb-3">
      <label for="addhar_file">Aadhaar Document (PDF, max 5 MB)</label>
      <input class="form-control" type="file" id="addhar_file" name="addhar_file" accept="application/pdf" required>
    </div>
    <div class="mb-3">
      <label for="kyc_email">KYC Email</label>
      <input type="email" class="form-control" name="kyc_email" id="kyc_email" value="" required>
    </div>
    <div class="mb-3">
      <label for="kyc_password">KYC Password</label>
      <input type="password" class="form-control" name="kyc_password" id="kyc_password" value="" required>
    </div>
    <div class="mb-3">
      <label for="ekyc_address">Residential Address</label>
      <textarea class="form-control" id="ekyc_address" name="ekyc_address" required maxlength="255"></textarea>
    </div>
    <?php echo $csrf->input('ekyc-form', -1, 1); ?>
    <button class="w-100 btn btn-lg btn-primary" type="submit">Submit e-KYC</button>
  </form>
</div>
