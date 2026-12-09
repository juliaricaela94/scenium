<?php
require '../config.php';
require_role('Customer');
?>

<section class="owner-dashboard customer-dashboard">
  <div class="owner-heading">
    <div>
      <span class="owner-label">YOUR SCENIUM EXPERIENCE</span>
      <h1>Customer Dashboard</h1>
      <p>Welcome back, <?= e($_SESSION['name']) ?>.</p>
    </div>

    <a class="owner-logout" href="../logout.php">Log out</a>
  </div>

  <nav class="owner-grid" aria-label="Customer services">

    <a class="owner-tile owner-users" href="book.php">
      <span class="owner-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24">
          <rect x="3" y="5" width="18" height="16" rx="2"/>
          <path d="M7 3v4M17 3v4M3 11h18"/>
          <path d="M12 14v4M10 16h4"/>
        </svg>
      </span>

      <h2>Book an Event</h2>

      <span class="owner-tile-link">
        Plan your event <span aria-hidden="true">→</span>
      </span>
    </a>

    <a class="owner-tile owner-bookings" href="my_bookings.php">
      <span class="owner-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24">
          <rect x="5" y="4" width="14" height="17" rx="2"/>
          <rect x="9" y="2" width="6" height="4" rx="1"/>
          <path d="M9 11h6M9 15h6"/>
        </svg>
      </span>

      <h2>My Bookings</h2>

      <span class="owner-tile-link">
        Track your bookings <span aria-hidden="true">→</span>
      </span>
    </a>

    <a class="owner-tile owner-notifications"
       href="../notifications.php">
      <span class="owner-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24">
          <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>
        </svg>
      </span>

      <h2>Notifications</h2>

      <span class="owner-tile-link">
        Check updates <span aria-hidden="true">→</span>
      </span>
    </a>

  </nav>
</section>

<script src="/scenium/script.js?v=6" defer></script>
