<?php
require __DIR__ . '/../config.php';
require_role('Maintenance Staff');
?>

<section class="owner-dashboard">

  <div class="owner-heading">
    <div>
      <span class="owner-label">SCENIUM MAINTENANCE TEAM</span>
      <h1>Maintenance Staff Dashboard</h1>
      <p>Welcome back, <?= e($_SESSION['name']) ?>.</p>
    </div>

    <a class="owner-logout" href="../logout.php">
      Log out
    </a>
  </div>

  <div class="owner-welcome">
    <span class="owner-label">EQUIPMENT SUPPORT</span>
    <h2>Your maintenance workspace.</h2>
    <p>
      Stay informed about equipment-related updates
      and maintenance instructions sent to your account.
    </p>
  </div>

  <nav
    class="owner-grid"
    aria-label="Maintenance staff navigation"
  >

    <a
      class="owner-tile owner-notifications"
      href="../notifications.php"
    >
      <span class="owner-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24">
          <path
            d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"
          />
        </svg>
      </span>

      <h2>Notifications</h2>
      <p>Read updates and instructions from the Scenium team.</p>

      <span class="owner-tile-link">
        View updates <span aria-hidden="true">→</span>
      </span>
    </a>
<a class="owner-tile" href="../equipment.php">
  <span class="owner-icon" aria-hidden="true">
    <svg viewBox="0 0 24 24">
      <rect x="4" y="3" width="16" height="18" rx="2"/>
      <circle cx="12" cy="14" r="4"/>
      <circle cx="12" cy="7" r="1"/>
    </svg>
  </span>

  <h2>Equipment</h2>
  <p>Add equipment, inspect units, and update equipment conditions.</p>

  <span class="owner-tile-link">
    Open equipment <span aria-hidden="true">→</span>
  </span>
</a>
    <a class="owner-tile owner-bookings" href="../equipment-add.php">
      <span class="owner-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24">
          <rect x="4" y="3" width="16" height="18" rx="2"/>
          <path d="M12 8v8M8 12h8"/>
        </svg>
      </span>
      <h2>Add Equipment</h2>
      <p>Register equipment models and create individual units with QR labels.</p>
      <span class="owner-tile-link">Add equipment <span aria-hidden="true">→</span></span>
    </a>
  </nav>

</section>

<script src="/scenium/script.js?v=12" defer></script>