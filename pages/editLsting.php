<?php
if (!defined('app')) {
    die('Direct access not permitted');
}
$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$db = Database::getInstance();
Property::constructStatic($db);
$amenitys = Property::fetchAllAmenity() ?: [];
$locations = Property::fetchAllLocations() ?: [];
$amenityArr = json_decode((string) ($propertyDetail['amenity'] ?? '[]'), true);
if (!is_array($amenityArr)) {
    $amenityArr = [];
}
$amenityArr = array_map('strval', $amenityArr);
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-select@1.13.14/dist/css/bootstrap-select.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-datepicker/1.10.0/css/bootstrap-datepicker.min.css">
<br>
<section id="lesection">
  <div class="container">
    <form action="<?php echo $e($route->urlFor('editPoperty', ['uid' => $propertyDetail['property_uid']])); ?>" method="post" id="editPropertyForm" enctype="multipart/form-data">
      <a href="<?php echo $e($route->urlFor('viewPropertyDetails', ['uid' => $propertyDetail['property_uid']])); ?>">&larr; Go Back</a>
      <h1 class="text-center">Edit Property Details</h1>
      <div class="form-step form-step-active mt-4">
        <?php if (isset($message)) { ?>
          <div class="alert alert-secondary" role="alert"><?php echo $e($message); ?></div>
        <?php } ?>
        <div class="mb-3">
          <label for="location">Location:</label>
          <select name="location" id="location" class="form-control" required>
            <?php foreach ($locations as $location) { ?>
              <option value="<?php echo (int) $location['location_id']; ?>" <?php if ((int) $location['location_id'] === (int) $propertyDetail['location_id']) { echo 'selected'; } ?>>
                <?php echo $e($location['location_name']); ?>
              </option>
            <?php } ?>
          </select>
        </div>
        <div class="mb-3">
          <label for="plotSize">Property size (sq m):</label>
          <input class="form-control" type="number" id="plotSize" name="plotSize" min="1" value="<?php echo $e($propertyDetail['property_size']); ?>" required>
        </div>
        <div class="mb-3">
          <label for="price">Price (INR):</label>
          <input class="form-control" type="number" step="0.01" min="1" id="price" name="price" value="<?php echo $e($propertyDetail['price']); ?>" required>
        </div>
        <div class="mb-3">
          <label for="property_type">Property type:</label>
          <select name="property_type" id="property_type" class="form-control" required>
            <option value="0" <?php if ((int) $propertyDetail['property_type'] === 0) { echo 'selected'; } ?>>Lease</option>
            <option value="1" <?php if ((int) $propertyDetail['property_type'] === 1) { echo 'selected'; } ?>>Sale</option>
          </select>
        </div>
        <div class="lease-month-inp mb-3">
          <label for="lease_months">Lease Duration (1-60 months):</label>
          <input class="form-control" type="number" id="lease_months" name="lease_months" min="1" max="60" value="<?php echo $e($propertyDetail['lease_months']); ?>">
        </div>
        <div class="mb-3">
          <label for="amenity">Amenities:</label>
          <select class="select amenity form-control" id="amenity" name="amenity[]" multiple data-width="100%" required>
            <?php foreach ($amenitys as $amenity) { ?>
              <option value="<?php echo (int) $amenity['amenity_id']; ?>" <?php if (in_array((string) $amenity['amenity_id'], $amenityArr, true)) { echo 'selected'; } ?>>
                <?php echo $e($amenity['amenity_name']); ?>
              </option>
            <?php } ?>
          </select>
        </div>
        <div class="mb-3">
          <label for="propert_available_from" class="form-label">Available From (DD-MM-YYYY)</label>
          <input class="datepicker form-control" id="propert_available_from" name="propert_available_from" value="<?php echo $e(Functions::date_disp_format($propertyDetail['available_from'])); ?>" required>
        </div>
        <div class="mb-3">
          <label for="address">Address:</label>
          <textarea class="form-control" id="address" name="address" required maxlength="500"><?php echo $e($propertyDetail['address']); ?></textarea>
        </div>
        <div class="mb-3">
          <label for="description">Description:</label>
          <textarea class="form-control" id="description" name="description" required maxlength="2000"><?php echo $e($propertyDetail['description']); ?></textarea>
        </div>
        <?php echo $csrf->input('editlisting-form', -1, 1); ?>
        <button type="submit" class="btn btn-primary">Update Property</button>
      </div>
    </form>
  </div>
</section>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-datepicker/1.10.0/js/bootstrap-datepicker.min.js"></script>
<script src="<?php echo $e($route->urlFor('home')); ?>files/js/bootstrap-select.js"></script>
<script>
  $('#property_type').on('change', function() {
    $(".lease-month-inp").toggle($("#property_type").val() === "0");
  }).trigger('change');
  $('.datepicker').datepicker({ format: 'dd-mm-yyyy', autoclose: true });
  $(function () { $('.amenity').selectpicker(); });
</script>
