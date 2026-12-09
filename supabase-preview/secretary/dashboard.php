<?php
require __DIR__ . '/../config.php';
require_role('Corporate Secretary');
?>

<section class="owner-dashboard secretary-dashboard">
  <div class="owner-heading">
    <div>
      <span class="owner-label">SCENIUM MANAGEMENT</span>
      <h1>Secretary Dashboard</h1>
      
      <p>Welcome back, <?= e($_SESSION['name']) ?>.</p>
    </div>

    <form method="post" action="../logout.php" class="preview-logout">
      <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
      <button type="submit" class="owner-logout">Log out</button>
    </form>
  </div>

  

  <div class="secretary-dashboard-overview">

  <nav class="owner-grid" aria-label="Secretary management">

    <a class="owner-tile owner-users" href="../pending.php?feature=employees">
      <span class="owner-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24">
          <circle cx="9" cy="8" r="3"/>
          <path d="M3 21v-3a6 6 0 0 1 12 0v3"/>
          <path d="M16 5a3 3 0 0 1 0 6M18 15a5 5 0 0 1 3 5"/>
        </svg>
      </span>
      <h2>Manage Employees</h2>
      <span class="owner-tile-link">
        View employees <span aria-hidden="true">→</span>
      </span>
    </a>

    <a class="owner-tile owner-bookings" href="../pending.php?feature=customers">
      <span class="owner-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24">
          <rect x="3" y="4" width="18" height="16" rx="2"/>
          <circle cx="9" cy="10" r="2"/>
          <path d="M6 16a3 3 0 0 1 6 0M15 9h3M15 13h3"/>
        </svg>
      </span>
      <h2>Customer Records</h2>
      <span class="owner-tile-link">
        View customers <span aria-hidden="true">→</span>
      </span>
    </a>

    <a class="owner-tile owner-notifications" href="../pending.php?feature=bookings">
      <span class="owner-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24">
          <rect x="3" y="5" width="18" height="16" rx="2"/>
          <path d="M7 3v4M17 3v4M3 11h18M7 15h3M14 15h3"/>
        </svg>
      </span>
      <h2>Manage Bookings</h2>
      <span class="owner-tile-link">
        View bookings <span aria-hidden="true">→</span>
      </span>
    </a>

    <a class="owner-tile secretary-alerts"
       href="../pending.php?feature=notifications">
      <span class="owner-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24">
          <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>
        </svg>
      </span>
      <h2>Notifications</h2>
      <span class="owner-tile-link">
        View updates <span aria-hidden="true">→</span>
      </span>
    </a>

    <a class="owner-tile" href="../pending.php?feature=assignments">
  <span class="owner-icon" aria-hidden="true">
    <svg viewBox="0 0 24 24">
      <rect x="3" y="5" width="18" height="16" rx="2"/>
      <path d="M7 3v4M17 3v4M3 11h18"/>
      <path d="m8 16 3 3 5-5"/>
    </svg>
  </span>

  <h2>Event Staff Assignments</h2>

  <p>
    Check staff schedules and assign jobs to approved events.
  </p>

  <span class="owner-tile-link">
    Manage assignments <span aria-hidden="true">→</span>
  </span>
</a>

<a class="owner-tile" href="../pending.php?feature=attendance">
  <h2>Event Staff Attendance</h2>

  <p>
    Verify attendance for assigned events and review previous records.
  </p>

  <span class="owner-tile-link">
    Manage attendance <span aria-hidden="true">→</span>
  </span>
</a>





<a class="owner-tile owner-bookings" href="../pending.php?feature=payments">
  <span class="owner-icon" aria-hidden="true">
    <svg viewBox="0 0 24 24">
      <rect x="3" y="4" width="18" height="16" rx="2"/>
      <path d="M3 9h18M7 14h4M7 17h7"/>
    </svg>
  </span>

  <h2>Quotations and Payments</h2>

  <p>
    Confirm quotations, verify customer payments, and monitor balances.
  </p>

  <span class="owner-tile-link">
    Manage payments <span aria-hidden="true">→</span>
  </span>
</a>




   </nav>

  <?php require __DIR__ . '/../booking-calendar.php'; ?>

</div>
</section>


<script src="/scenium/supabase-preview/calendar-popup.js?v=1" defer></script>
