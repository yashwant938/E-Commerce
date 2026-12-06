<?php
if (!defined('app')) {
    die('Direct access not permitted');
}
$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$db = Database::getInstance();
Property::constructStatic($db);
$locations = Property::fetchAllLocations() ?: [];
$amenitys = Property::fetchAllAmenity() ?: [];
?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-datepicker/1.10.0/css/bootstrap-datepicker.min.css">
<div class="properties-filter-bar" id="properties-filter-bar">
  <div class="properties-filter-nav container">
    <div class="filter-nav-lhs">Properties</div>
    <div class="filter-nav-rhs">
      <nav class="filter-nav">
        <ul class="pful">
          <li class="fddli">
            <span class="filtnav-padd">
              <div class="search-holder">
                <input type="text" name="filtter_search" class="form-control" placeholder="Search Address...">
              </div>
            </span>
          </li>
          <li class="fddli">
            <span class="filtnav-padd">
              <div class="budget-holder d-flex gap-1">
                <input type="number" name="filtter_budget_min" class="form-control" placeholder="Min INR" min="0">
                <input type="number" name="filtter_budget_max" class="form-control" placeholder="Max INR" min="0">
              </div>
            </span>
          </li>
          <li class="fddli">
            <span class="filtnav-padd">
              <select id="sortby" class="form-select form-select-sm" aria-label="Sort listings">
                <option value="newest">Newest</option>
                <option value="price_asc">Price: Low to High</option>
                <option value="price_desc">Price: High to Low</option>
                <option value="size_desc">Largest Plot</option>
              </select>
            </span>
          </li>
          <li class="fddli">
            <span class="filtnav-padd">
              <span class="filter-selected-text">Filters</span>
            </span>
            <div class="fdd-menu property-filters">
              <div class="property-filters-holder">
                <div class="filter-box type-filter-box">
                  <div class="filter-headline">Type</div>
                  <ul class="filter-ul">
                    <li class="fli"><input type="checkbox" name="filtter_type" class="filter-checkbox" id="type_0" value="0"> <label for="type_0">Lease</label></li>
                    <li class="fli"><input type="checkbox" name="filtter_type" class="filter-checkbox" id="type_1" value="1"> <label for="type_1">Sale</label></li>
                  </ul>
                </div>
                <div class="filter-box location-filter-box">
                  <div class="filter-headline">Location</div>
                  <ul class="filter-ul">
                    <?php foreach ($locations as $location) { ?>
                      <li class="fli">
                        <input type="checkbox" name="filtter_location" class="filter-checkbox" id="filtter_location_<?php echo (int) $location['location_id']; ?>" value="<?php echo (int) $location['location_id']; ?>">
                        <label for="filtter_location_<?php echo (int) $location['location_id']; ?>"><?php echo $e($location['location_name']); ?></label>
                      </li>
                    <?php } ?>
                  </ul>
                </div>
                <div class="filter-box amenity-filter-box">
                  <div class="filter-headline">Amenities</div>
                  <ul class="filter-ul">
                    <?php foreach ($amenitys as $amenity) { ?>
                      <li class="fli">
                        <input type="checkbox" name="filtter_amenity" class="filter-checkbox" id="filtter_amenity_<?php echo (int) $amenity['amenity_id']; ?>" value="<?php echo (int) $amenity['amenity_id']; ?>">
                        <label for="filtter_amenity_<?php echo (int) $amenity['amenity_id']; ?>"><?php echo $e($amenity['amenity_name']); ?></label>
                      </li>
                    <?php } ?>
                  </ul>
                </div>
              </div>
            </div>
          </li>
          <li class="fddli last-pfdd">
            <span class="filtnav-padd">
              <span class="filter-selected-text">Availability</span>
            </span>
            <ul class="fdd-menu last-fdd date-menu">
              <li class="fli"><input type="text" class="form-control datepicker" id="filter-avi-date" placeholder="DD-MM-YYYY"></li>
            </ul>
          </li>
        </ul>
      </nav>
    </div>
  </div>
</div>
<br><br>
<section id="listingsection"></section>
<div class="container d-flex justify-content-center gap-2 my-3">
  <button type="button" class="btn btn-outline-secondary btn-sm" id="prev-page-btn">&larr; Previous</button>
  <span class="align-self-center small text-muted" id="page-indicator">Page 1</span>
  <button type="button" class="btn btn-outline-secondary btn-sm" id="next-page-btn">Next &rarr;</button>
</div>
<script>
  var currentPage = 1;
  var debounceTimer = null;

  function scheduleRender(resetPage) {
    if (resetPage) currentPage = 1;
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(property_render, 180);
  }

  $("input[name=filtter_budget_min], input[name=filtter_budget_max], input[name=filtter_search]").on('input', function() { scheduleRender(true); });
  $("input:checkbox[name=filtter_type], input:checkbox[name=filtter_location], input:checkbox[name=filtter_amenity]").on('change', function() { scheduleRender(true); });
  $("#sortby").on('change', function() { scheduleRender(true); });
  $("#prev-page-btn").on('click', function() { if (currentPage > 1) { currentPage--; property_render(); } });
  $("#next-page-btn").on('click', function() { currentPage++; property_render(); });

  function property_render() {
    var ft = [], fl = [], fa = [];
    $("input:checkbox[name=filtter_type]:checked").each(function() { ft.push($(this).val()); });
    $("input:checkbox[name=filtter_location]:checked").each(function() { fl.push($(this).val()); });
    $("input:checkbox[name=filtter_amenity]:checked").each(function() { fa.push($(this).val()); });

    var qs = $.param({
      ft: JSON.stringify(ft),
      fl: JSON.stringify(fl),
      fa: JSON.stringify(fa),
      min: $("input[name=filtter_budget_min]").val(),
      max: $("input[name=filtter_budget_max]").val(),
      avi: $("#filter-avi-date").val(),
      s: $("input[name=filtter_search]").val(),
      sort: $("#sortby").val(),
      page: currentPage
    });
    $("#page-indicator").text("Page " + currentPage);
    $.get("propertyList?" + qs, function(data) {
      $("#listingsection").html(data);
    });
  }
  property_render();
</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-datepicker/1.10.0/js/bootstrap-datepicker.min.js"></script>
<script>
  $('.datepicker').datepicker({ format: 'dd-mm-yyyy', autoclose: true }).on('changeDate', function() {
    $(".date-menu").hide();
    scheduleRender(true);
  });
</script>
