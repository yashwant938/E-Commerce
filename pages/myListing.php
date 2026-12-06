<?php
if (!defined('app')) {
    die('Direct access not permitted');
}
$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$db = Database::getInstance();
Property::constructStatic($db);
$properties = Property::fetchAllMyProperty($_SESSION['userId']);
?>
<br>
<section id="lesection">
  <div class="container">
    <div class="container-holder">
      <?php if ($properties) { ?>
        <div class="row">
          <?php foreach ($properties as $property) {
              $imgs = json_decode((string) ($property['images'] ?? '[]'), true);
              $imgFile = (is_array($imgs) && !empty($imgs[0])) ? basename((string) $imgs[0]) : '';
          ?>
            <div class="col-md-4">
              <a href="<?php echo $e($route->urlFor('viewPropertyDetails', ['uid' => $property['property_uid']])); ?>" style="text-decoration:none; color:inherit;">
                <div class="card mb-3 shadow-sm">
                  <?php if ($imgFile !== '') { ?>
                    <div class="card-img-holder">
                      <img src="../files/img/property/<?php echo $e($imgFile); ?>" alt="Property preview" loading="lazy">
                    </div>
                  <?php } ?>
                  <div class="card-body">
                    <h5 class="card-title"><?php echo $e($property['location']); ?></h5>
                    <p class="card-text fw-semibold">&#8377;<?php echo $e($property['price']); ?></p>
                    <?php if ((int) $property['buyer_id'] === (int) $_SESSION['userId']) { ?>
                      <div class="alert alert-success py-1 px-2 small mb-0" role="alert">
                        You <?php echo (int) $property['property_type'] === 0 ? 'leased' : 'purchased'; ?> this property
                      </div>
                    <?php } elseif ((int) $property['isSold'] === 1) { ?>
                      <div class="alert alert-success py-1 px-2 small mb-0" role="alert">
                        <?php echo (int) $property['property_type'] === 0 ? 'Leased' : 'Sold'; ?> to <?php echo $e($property['buyer_name']); ?>
                      </div>
                    <?php } else { ?>
                      <div class="alert alert-warning py-1 px-2 small mb-0" role="alert">Status: Listed</div>
                    <?php } ?>
                  </div>
                </div>
              </a>
            </div>
          <?php } ?>
        </div>
      <?php } else { ?>
        <div class="alert alert-light border text-center">You have not created or purchased any properties yet.</div>
      <?php } ?>
    </div>
    <div style="position: fixed; bottom: 20px; right: 20px;">
      <a href="<?php echo $e($route->urlFor('addPropertyForm')); ?>" class="btn btn-danger btn-circle btn-xl addpropertybtn" aria-label="Add property">
        <i class="fa-solid fa-plus fa-2xl"></i>
      </a>
    </div>
  </div>
</section>
