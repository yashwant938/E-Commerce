<?php
if (!defined('app')) {
    die('Direct access not permitted');
}
$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?>
<br>
<section id="lesection">
  <div class="container">
    <h4 class="font-weight-bold py-3 mb-4">Profile</h4>
    <div class="card overflow-hidden">
      <div class="row no-gutters row-bordered row-border-light">
        <div class="col-md-3 pt-0">
          <div class="list-group list-group-flush account-settings-links">
            <a class="list-group-item list-group-item-action active" data-bs-toggle="tab" href="#account-general">General</a>
            <a class="list-group-item list-group-item-action" data-bs-toggle="tab" href="#account-identity-proof">Identity Proof</a>
          </div>
        </div>
        <div class="col-md-9">
          <div class="tab-content">
            <div class="tab-pane fade show active" id="account-general">
              <div class="card-body">
                <?php if (isset($message)) { ?>
                  <div class="alert alert-secondary" role="alert"><?php echo $e($message); ?></div>
                <?php } ?>
                <form action="<?php echo $e($route->urlFor('updateProfile')); ?>" method="post">
                  <div class="form-group mb-3">
                    <label class="form-label" for="profile_full_name">Full Name</label>
                    <input type="text" class="form-control" id="profile_full_name" name="profile_full_name" value="<?php echo $e($_SESSION['full_name'] ?? ''); ?>" required maxlength="120">
                  </div>
                  <div class="form-group mb-3">
                    <label class="form-label">E-mail</label>
                    <input type="email" class="form-control mb-1" value="<?php echo $e($_SESSION['email'] ?? ''); ?>" disabled>
                  </div>
                  <div class="form-group mb-3">
                    <label for="profile_address">Address</label>
                    <textarea class="form-control" id="profile_address" name="profile_address" required maxlength="255"><?php echo $e($_SESSION['address'] ?? ''); ?></textarea>
                  </div>
                  <?php echo $csrf->input('profiledetails-form', -1, 1); ?>
                  <div class="text-end mt-3">
                    <button type="submit" class="btn btn-danger">Save Changes</button>
                  </div>
                </form>
              </div>
            </div>
            <div class="tab-pane fade" id="account-identity-proof">
              <div class="card-body pb-2">
                <?php if (isset($_SESSION['message'])) { ?>
                  <div class="alert alert-secondary" role="alert">
                    <?php echo $e($_SESSION['message']); unset($_SESSION['message']); ?>
                  </div>
                <?php } ?>
                <form action="<?php echo $e($route->urlFor('updateAadhar')); ?>" method="post" enctype="multipart/form-data">
                  <h5>Aadhaar Identity Document</h5>
                  <p class="text-muted small">
                    Status: <?php echo !empty($_SESSION['addhar_file_name']) ? 'On file (stored privately; direct web access disabled)' : 'Not uploaded'; ?>
                  </p>
                  <div class="mb-3">
                    <label for="addhar_file">Upload Replacement Aadhaar (PDF, max 5 MB)</label>
                    <input class="form-control" type="file" id="addhar_file" name="addhar_file" accept="application/pdf" required>
                  </div>
                  <?php echo $csrf->input('aadharupdate-form', -1, 1); ?>
                  <button class="btn btn-primary" type="submit">Update Aadhaar</button>
                </form>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>
