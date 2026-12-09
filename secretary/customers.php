<?php
require '../config.php';
require_role('Corporate Secretary');

$q = $_GET['q'] ?? '';
$like = "%$q%";
$s = $db->prepare("SELECT * FROM user WHERE role='Customer' AND account_status='Active'
                   AND (fname ILIKE ? OR lname ILIKE ? OR email ILIKE ? OR mobile ILIKE ?)
                   ORDER BY created_at DESC");
$s->bind_param('ssss', $like, $like, $like, $like);
$s->execute();
$rows = $s->get_result();
?>
<h2>Customer Records</h2>
<p><a href="dashboard.php">Back to dashboard</a></p>
<form>
  <input name="q" value="<?= e($q) ?>" placeholder="Search name, email, or phone">
  <button>Search</button>
</form>
<table border="1" cellpadding="5">
  <tr><th>Name</th><th>Email</th><th>Mobile</th></tr>
  <?php while ($r = $rows->fetch_assoc()): ?>
  <tr>
    <td><?= e($r['fname'] . ' ' . $r['lname']) ?></td>
    <td><?= e($r['email']) ?></td>
    <td><?= e($r['mobile']) ?></td>
  </tr>
  <?php endwhile; ?>
</table>

<script src="/scenium/script.js?v=5" defer></script>