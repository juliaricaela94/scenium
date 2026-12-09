<?php
require '../config.php';
require_role('Owner');
// for google maps
function booking_maps_link($notes) {
    $notes = (string) $notes;

    // Read the link saved by the customer booking form.
    if (!preg_match(
        '/\AGoogle Maps location:\s*(https:\/\/[^\s]+)/',
        $notes,
        $matches
    )) {
        return '';
    }

    $url = $matches[1];

    if (
        strlen($url) > 2000 ||
        !filter_var($url, FILTER_VALIDATE_URL)
    ) {
        return '';
    }

    $parts = parse_url($url);

    if (
        !is_array($parts) ||
        strtolower($parts['scheme'] ?? '') !== 'https' ||
        isset($parts['user']) ||
        isset($parts['pass']) ||
        (isset($parts['port']) && $parts['port'] !== 443)
    ) {
        return '';
    }

    $host = strtolower($parts['host'] ?? '');
    $path = $parts['path'] ?? '';

    if (
        $host === 'maps.app.goo.gl' &&
        trim($path, '/') !== ''
    ) {
        return $url;
    }

    if (
        $host === 'maps.google.com' &&
        (strlen($path) > 1 || !empty($parts['query']))
    ) {
        return $url;
    }

    if (
        in_array($host, ['google.com', 'www.google.com'], true) &&
        (
            str_starts_with($path, '/maps/') ||
            ($path === '/maps' && !empty($parts['query']))
        )
    ) {
        return $url;
    }

    return '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $id = (int)$_POST['id'];
  $a = $_POST['action'];

  if ($a === 'approve' || $a === 'reject') {
    $new = $a === 'approve' ? 'Approved' : 'Rejected';
    $s = $db->prepare("UPDATE booking SET booking_status=? WHERE booking_id=? AND booking_status='Pending'");
    $s->bind_param('si', $new, $id);
  } elseif ($a === 'complete') {
    $new = 'Completed';
    $s = $db->prepare("UPDATE booking SET booking_status=? WHERE booking_id=? AND booking_status='Approved' AND end_datetime < NOW()");
    $s->bind_param('si', $new, $id);
  }

  if (isset($s)) {
    $s->execute();
    if ($s->affected_rows > 0) {
      $c = $db->prepare("SELECT customer_id FROM booking WHERE booking_id=?");
      $c->bind_param('i', $id);
      $c->execute();
      $cust = $c->get_result()->fetch_assoc();
      notify($db, $cust['customer_id'], "Your booking #$id is now $new.");
    }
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
   <td>
    <div><?= e($r['venue']) ?></div>

    <?php $venueMap = booking_maps_link($r['notes'] ?? ''); ?>

    <?php if ($venueMap !== ''): ?>
        <a
            class="venue-map-button"
            href="<?= e($venueMap) ?>"
            target="_blank"
            rel="noopener noreferrer"
        >
            Open Venue in Google Maps ↗
        </a>
    <?php else: ?>
        <small>No Google Maps link saved.</small>
    <?php endif; ?>
</td>
    <td><?= number_format($r['estimated_cost'], 2) ?></td>
    <td><?= e($r['booking_status']) ?></td>
    <td>
      <form method="post">
        <input type="hidden" name="id" value="<?= $r['booking_id'] ?>">
        <?php if ($r['booking_status'] === 'Pending'): ?>
          <button name="action" value="approve">Approve</button>
          <button name="action" value="reject">Reject</button>
        <?php elseif ($r['booking_status'] === 'Approved' && strtotime($r['end_datetime']) < time()): ?>
          <button name="action" value="complete">Mark Completed</button>
        <?php endif; ?>
      </form>
    </td>
  </tr>
  <?php endwhile; ?>
</table>

<script src="/scenium/script.js?v=3" defer></script>
