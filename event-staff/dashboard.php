<?php
require __DIR__ . '/../config.php';
require_role('Event Staff');
?>

<section class="owner-dashboard">

  <div class="owner-heading">
    <div>
      <span class="owner-label">SCENIUM EVENT TEAM</span>
      <h1>Event Staff Dashboard</h1>
      <p>Welcome back, <?= e($_SESSION['name']) ?>.</p>
    </div>

    <a class="owner-logout" href="../logout.php">
      Log out
    </a>
  </div>

  <div class="owner-welcome">
    <span class="owner-label">EVENT OPERATIONS</span>
    <h2>Your event workspace.</h2>
    <p>
      Stay informed about event updates and instructions
      sent to your account.
    </p>
  </div>

  <nav class="owner-grid" aria-label="Event staff navigation">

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

    <a class="owner-tile" href="../event-assignments.php">
  <span class="owner-icon" aria-hidden="true">
    <svg viewBox="0 0 24 24">
      <rect x="3" y="5" width="18" height="16" rx="2"/>
      <path d="M7 3v4M17 3v4M3 11h18M7 15h4M7 18h7"/>
    </svg>
  </span>

  <h2>My Job Assignments</h2>

  <p>
    View your assigned events, schedules, and job instructions.
  </p>

  <span class="owner-tile-link">
    View assignments <span aria-hidden="true">→</span>
  </span>
</a>

<a class="owner-tile" href="../event-attendance.php">
  <h2>My Attendance</h2>

 <p>
  Report your arrival or inability to attend, and view your
  verified event attendance.
</p>

  <span class="owner-tile-link">
    View attendance <span aria-hidden="true">→</span>
  </span>
</a>

  </nav>

</section>

<script src="/scenium/script.js?v=12" defer></script>