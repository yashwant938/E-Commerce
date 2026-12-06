<?php
if (!defined('app')) {
    die('Direct access not permitted');
}
$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$decodedImages = json_decode((string) ($propertyDetail['images'] ?? '[]'), true);
$primaryImage = (is_array($decodedImages) && !empty($decodedImages[0])) ? basename((string) $decodedImages[0]) : '';
?>
<br>
<section id="lesection">
  <div class="container">
    <div class="row">
      <div class="col-md-6">
        <?php if ($primaryImage !== '') { ?>
          <img src="../files/img/property/<?php echo $e($primaryImage); ?>" alt="Property Photo" class="property-photo img-fluid rounded shadow-sm" style="width:90%;">
        <?php } ?>
      </div>
      <div class="col-md-6">
        <h2>Location: <?php echo $e($propertyDetail['location']); ?></h2>
        <p class="text-muted">Price: &#8377;<?php echo $e($propertyDetail['price']); ?> <?php if ((int) $propertyDetail['property_type'] === 0) { echo 'Per Month'; } ?></p>
        <p class="text-muted">Owner: <?php echo ((int) $propertyDetail['isSold'] === 1 && (int) $propertyDetail['property_type'] === 1) ? $e($propertyDetail['buyer_name']) : $e($propertyDetail['owner_name']); ?></p>
        <p class="text-muted">Type: <?php echo (int) $propertyDetail['property_type'] === 0 ? 'Lease' : 'Sale'; ?></p>
        <?php if ((int) $propertyDetail['property_type'] === 0) { ?>
          <p class="text-muted">Duration: <?php echo (int) $propertyDetail['lease_months']; ?> Months</p>
        <?php } ?>
        <h4>Address</h4>
        <p class="text-muted"><?php echo $e($propertyDetail['address']); ?></p>
        <hr>
        <h4>Description</h4>
        <p><?php echo $e($propertyDetail['description']); ?></p>

        <?php if (isset($_SESSION['errorMessage'])) { ?>
          <div class="alert alert-danger" role="alert">
            <?php echo $e($_SESSION['errorMessage']); unset($_SESSION['errorMessage']); ?>
          </div>
        <?php } ?>

        <?php if ((int) $propertyDetail['isSold'] === 1) { ?>
          <?php if ((int) $propertyDetail['buyer_id'] === (int) $_SESSION['userId']) { ?>
            <div class="alert alert-success" role="alert">
              You <?php echo (int) $propertyDetail['property_type'] === 0 ? 'leased' : 'purchased'; ?> this property.
            </div>
            <a href="<?php echo $e($route->urlFor('popertyContract', ['uid' => $propertyDetail['property_uid']])); ?>" class="btn btn-dark" target="_blank" rel="noopener">Download Signed Contract</a>
          <?php } elseif ((int) $propertyDetail['created_by'] === (int) $_SESSION['userId']) { ?>
            <div class="alert alert-success" role="alert">
              Your property has been <?php echo (int) $propertyDetail['property_type'] === 0 ? 'leased' : 'sold'; ?> to <?php echo $e($propertyDetail['buyer_name']); ?>.
            </div>
            <a href="<?php echo $e($route->urlFor('popertyContract', ['uid' => $propertyDetail['property_uid']])); ?>" class="btn btn-dark" target="_blank" rel="noopener">Download Signed Contract</a>
          <?php } else { ?>
            <div class="alert alert-warning" role="alert">
              Property already <?php echo (int) $propertyDetail['property_type'] === 0 ? 'leased' : 'sold'; ?>.
            </div>
          <?php } ?>
        <?php } else { ?>
          <?php if ((int) $propertyDetail['created_by'] !== (int) $_SESSION['userId']) { ?>
            <?php if (Config::paymentSandboxMode()) { ?>
              <div class="mt-4">
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#buyModal">Proceed to Sandbox Escrow</button>
              </div>
            <?php } else { ?>
              <div class="mt-4">
                <p class="text-muted">Live payments are disabled. Enable <code>PAYMENT_SANDBOX_MODE=true</code> to test escrow checkout.</p>
              </div>
            <?php } ?>
          <?php } else { ?>
            <div class="alert alert-warning" role="alert">Status: Listed (Available)</div>
            <div class="mt-4 d-flex gap-2">
              <a href="<?php echo $e($route->urlFor('editPopertyForm', ['uid' => $propertyDetail['property_uid']])); ?>" class="btn btn-warning">Edit Listing</a>
              <form action="<?php echo $e($route->urlFor('removePoperty', ['uid' => $propertyDetail['property_uid']])); ?>" method="post" class="d-inline">
                <?php if (isset($csrf)) { echo $csrf->input('removeproperty-form', 300, 1); } ?>
                <button type="submit" class="btn btn-danger">Remove Listing</button>
              </form>
            </div>
          <?php } ?>
        <?php } ?>
      </div>
    </div>
  </div>
</section>

<div class="modal fade" id="buyModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Sandbox Escrow Terms &amp; Conditions</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form action="<?php echo $e($route->urlFor('paymentPoperty', ['uid' => $propertyDetail['property_uid']])); ?>" method="POST">
        <div class="modal-body">
          <div style="max-height: 50vh; overflow-y: auto; padding: 10px;">
            <h4>Terms and Conditions</h4>
            <p>All transactions execute through atomic escrow verification and canonical HMAC-SHA256 contract signing.</p>
          </div>
          <hr>
          <input type="checkbox" name="toc" id="toc" required>
          <label for="toc">I agree to the escrow terms and conditions</label>
          <?php if (isset($csrf)) { echo $csrf->input('initpayment-form', 300, 1); } ?>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
          <?php if (Config::paymentSandboxMode()) { ?>
            <button type="submit" class="btn btn-primary">Continue to Sandbox Payment</button>
          <?php } ?>
        </div>
      </form>
    </div>
  </div>
</div>
