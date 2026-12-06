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
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-select@1.13.14/dist/css/bootstrap-select.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-datepicker/1.10.0/css/bootstrap-datepicker.min.css">
<br>
<section id="lesection">
  <div class="container">
    <form action="<?php echo $e($route->urlFor('addProperty')); ?>" method="post" id="addpropertyForm" enctype="multipart/form-data">
      <h1 class="text-center">Add Property Listing</h1>
      <div class="form-step form-step-active mt-4">
        <?php if (isset($message)) { ?>
          <div class="alert alert-secondary" role="alert"><?php echo $e($message); ?></div>
        <?php } ?>
        <div class="mb-3">
          <label for="location">Location:</label>
          <select name="location" id="location" class="form-control" required>
            <?php foreach ($locations as $location) { ?>
              <option value="<?php echo (int) $location['location_id']; ?>"><?php echo $e($location['location_name']); ?></option>
            <?php } ?>
          </select>
        </div>
        <div class="mb-3">
          <label for="plotSize">Property size (sq m):</label>
          <input class="form-control" type="number" id="plotSize" name="plotSize" min="1" required>
        </div>
        <div class="mb-3">
          <label for="price">Price (INR) (Per month for Lease):</label>
          <input class="form-control" type="number" step="0.01" min="1" id="price" name="price" required>
        </div>
        <div class="mb-3">
          <label for="property_type">Property type:</label>
          <select name="property_type" id="property_type" class="form-control" required>
            <option value="0">Lease</option>
            <option value="1">Sale</option>
          </select>
        </div>
        <div class="lease-month-inp mb-3">
          <label for="lease_months">Lease Duration (1-60 months):</label>
          <input class="form-control" type="number" id="lease_months" name="lease_months" min="1" max="60">
        </div>
        <div class="mb-3">
          <label for="amenity">Amenities:</label>
          <select class="select amenity form-control" name="amenity[]" id="amenity" multiple data-width="100%" required>
            <?php foreach ($amenitys as $amenity) { ?>
              <option value="<?php echo (int) $amenity['amenity_id']; ?>"><?php echo $e($amenity['amenity_name']); ?></option>
            <?php } ?>
          </select>
        </div>
        <div class="mb-3">
          <label for="propert_images" class="form-label">Property Image (JPEG/PNG/WebP, max 5 MB)</label>
          <input class="form-control" type="file" id="propert_images" name="propert_images" accept="image/jpeg,image/png,image/webp" required>
        </div>
        <div class="mb-3">
          <label for="property_ownership" class="form-label">Ownership Proof (PDF, max 5 MB)</label>
          <input class="form-control" type="file" id="property_ownership" name="property_ownership" accept="application/pdf" required>
        </div>
        <div class="mb-3">
          <label for="propert_available_from" class="form-label">Available From (DD-MM-YYYY)</label>
          <input class="datepicker form-control" id="propert_available_from" name="propert_available_from" placeholder="Select date..." required>
        </div>
        <div class="mb-3">
          <label for="address">Address:</label>
          <textarea class="form-control" id="address" name="address" required maxlength="500"></textarea>
        </div>
        <div class="mb-3">
          <label for="description">Description:</label>
          <textarea class="form-control" id="description" name="description" required maxlength="2000"></textarea>
        </div>
        <?php echo $csrf->input('addlisting-form', -1, 1); ?>
        <button type="submit" class="btn btn-primary">Add Property</button>
      </div>
    </form>
  </div>
</section>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-datepicker/1.10.0/js/bootstrap-datepicker.min.js"></script>
<script src="<?php echo $e($route->urlFor('home')); ?>files/js/bootstrap-select.js"></script>
<script src="<?php echo $e($route->urlFor('home')); ?>files/js/jquery.validate.min.js"></script>
<script>
  $('#property_type').on('change', function() {
    $(".lease-month-inp").toggle($("#property_type").val() === "0");
  }).trigger('change');
  $('.datepicker').datepicker({ format: 'dd-mm-yyyy', autoclose: true });
  $(function () { $('.amenity').selectpicker(); });
</script>
