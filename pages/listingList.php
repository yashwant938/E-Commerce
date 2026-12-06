<?php
if (!defined('app')) {
    die('Direct access not permitted');
}
$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?>
<div class="container">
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
                <img src="files/img/property/<?php echo $e($imgFile); ?>" alt="Property preview" loading="lazy">
              </div>
            <?php } ?>
            <div class="card-body">
              <div class="d-flex justify-content-between align-items-center mb-1">
                <h5 class="card-title mb-0"><?php echo $e($property['location']); ?></h5>
                <span class="badge <?php echo (int) $property['property_type'] === 0 ? 'bg-info text-dark' : 'bg-dark'; ?>">
                  <?php echo (int) $property['property_type'] === 0 ? 'Lease' : 'Sale'; ?>
                </span>
              </div>
              <p class="card-text fw-semibold mb-1">&#8377;<?php echo $e($property['price']); ?></p>
              <p class="card-text text-muted small mb-0"><?php echo $e($property['address']); ?></p>
            </div>
          </div>
        </a>
      </div>
    <?php } ?>
  </div>
<?php } else { ?>
  <div class="alert alert-light text-center border">No properties match your current filter criteria.</div>
<?php } ?>
</div>
