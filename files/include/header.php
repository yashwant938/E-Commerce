<?php
if (!defined('app')) {
    die('Direct access not permitted');
}
?>
<header class="p-3 border-bottom bg-white shadow-sm">
    <div class="container">
      <div class="d-flex flex-wrap align-items-center justify-content-between">
        <a href="<?php echo htmlspecialchars($route->urlFor('home'), ENT_QUOTES, 'UTF-8'); ?>" class="d-flex align-items-center mb-2 mb-lg-0 link-body-emphasis text-decoration-none">
          <h3 class="mb-0 fw-bold">Cyb3rC1ph3r</h3>
        </a>

        <div class="dropdown text-end">
          <a href="#" class="d-block link-body-emphasis text-decoration-none dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu">
            <i class="fa-solid fa-circle-user fa-2xl"></i>
          </a>
          <ul class="dropdown-menu dropdown-menu-end text-small">
            <li><a class="dropdown-item" href="<?php echo htmlspecialchars($route->urlFor('myPropertyList'), ENT_QUOTES, 'UTF-8'); ?>">My Properties</a></li>
            <li><a class="dropdown-item" href="<?php echo htmlspecialchars($route->urlFor('checkPropertyForm'), ENT_QUOTES, 'UTF-8'); ?>">Verify Contract</a></li>
            <li><a class="dropdown-item" href="<?php echo htmlspecialchars($route->urlFor('profile'), ENT_QUOTES, 'UTF-8'); ?>">Profile</a></li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <form action="<?php echo htmlspecialchars($route->urlFor('logout'), ENT_QUOTES, 'UTF-8'); ?>" method="post" class="m-0">
                <?php if (isset($csrf)) { echo $csrf->input('logout-form', 300, 2); } ?>
                <button type="submit" class="dropdown-item text-danger">Sign out</button>
              </form>
            </li>
          </ul>
        </div>
      </div>
    </div>
</header>
