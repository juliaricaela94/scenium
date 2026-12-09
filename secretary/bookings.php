<?php
require '../config.php';
require_role('Corporate Secretary');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'complete') {
  $id = (int)$_POST['id'];
  $s = $db->prepare("UPDATE booking SET booking_status='Completed'
                     WHERE booking_id=? AND booking_status='Approved' AND end_datetime < NOW()");
  $s->bind_param('i', $id);
  $s->execute();
  if ($s->affected_rows > 0) {
    $c = $db->prepare("SELECT customer_id FROM booking WHERE booking_id=?");
    $c->bind_param('i', $id);
    $c->execute();
    $cust = $c->get_result()->fetch_assoc();
    notify($db, $cust['customer_id'], "Your booking #$id is now Completed.");
  }
}

$allowed = ['Pending', 'Approved', 'Rejected', 'Cancelled', 'Completed'];
$f = $_GET['status'] ?? '';
$sql = "SELECT b.*, u.fname, u.lname FROM booking b JOIN user u ON u.user_id=b.customer_id";
if (in_array($f, $allowed)) {
  $rows = $db->prepare($sql . " WHERE b.booking_status=? ORDER BY b.created_at DESC");
  $rows->bind_param('s', $f);
} else {
  $rows = $db->prepare($sql . " ORDER BY b.created_at DESC");
}
$rows->execute();
$rows = $rows->get_result();
?>
<h2>Manage Bookings</h2>
<p>
  <a href="dashboard.php" class="back-dashboard">
    Back to Dashboard
  </a>
</p>
<form>
  Filter:
  <select name="status">
    <option value="">All</option>
    <?php foreach ($allowed as $st): ?>
      <option <?= $f === $st ? 'selected' : '' ?>><?= $st ?></option>
    <?php endforeach; ?>
  </select>
  <button type="submit">Apply Filter</button>
</form>
<table border="1" cellpadding="5">
  <tr><th>#</th><th>Customer</th><th>Event</th><th>Schedule</th><th>Venue</th><th>Cost</th><th>Status</th><th>Action</th></tr>
  <?php while ($r = $rows->fetch_assoc()): ?>
  <tr>
    <td><?= $r['booking_id'] ?></td>
    <td><?= e($r['fname'] . ' ' . $r['lname']) ?></td>
    <td><?= e($r['event_name']) ?></td>
    <td><?= e($r['start_datetime']) ?> to <?= e($r['end_datetime']) ?></td>
    <td><?= e($r['venue']) ?></td>
    <td><?= number_format($r['estimated_cost'], 2) ?></td>
    <td><?= e($r['booking_status']) ?></td>
    <td>
      <?php if ($r['booking_status'] === 'Approved' && strtotime($r['end_datetime']) < time()): ?>
      <form method="post">
        <input type="hidden" name="id" value="<?= $r['booking_id'] ?>">
        <button name="action" value="complete">Mark Completed</button>
      </form>
      <?php endif; ?>
    </td>
  </tr>
  <?php endwhile; ?>
</table>

<script src="/scenium/script.js?v=5" defer></script>