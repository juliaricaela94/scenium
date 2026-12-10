<?php
require '../config.php';
require_role('Corporate Secretary');
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $f = trim($_POST['fname']);
  $l = trim($_POST['lname']);
  $contact = trim($_POST['contact']);
  $pos = $_POST['position'];
  $resume = trim($_POST['resume']);

  if (!$f || !$l || !$contact || !$resume || !in_array($pos, ['Event', 'Maintenance'])) {
    $msg = 'Fill in all fields.';
  } else {
    $base = strtolower(preg_replace('/[^a-z.]/i', '', "$f.$l"));
    $email = "$base@scenium.local";
    $n = 1;
    while (true) {
      $c = $db->prepare("SELECT 1 FROM user WHERE email=?");
      $c->bind_param('s', $email);
      $c->execute();
      if (!$c->get_result()->num_rows) break;
      $n++;
      $email = "$base$n@scenium.local";
    }

    $plain = bin2hex(random_bytes(6));
    $hash = password_hash($plain, PASSWORD_DEFAULT);

    $staffRole = $pos === 'Event'
    ? 'Event Staff'
    : 'Maintenance Staff';

$db->begin_transaction();

$s = $db->prepare(
    "INSERT INTO `user`
     (fname, lname, email, mobile, password, role, account_status)
     VALUES (?, ?, ?, ?, ?, ?, 'Active')"
);

$s->bind_param(
    'ssssss',
    $f,
    $l,
    $email,
    $contact,
    $hash,
    $staffRole
);

$s->execute();
$uid = $db->insert_id;

    $s = $db->prepare("INSERT INTO employee (user_id,contact_number,position,resume_summary)
                       VALUES (?,?,?,?)");
    $s->bind_param('isss', $uid, $contact, $pos, $resume);
    $s->execute();
    $db->commit();

    $msg = "Created. Login email: $email | Initial password: $plain (shown only once, give it to the employee)";
  }
}

$list = $db->query(
    "SELECT
         u.user_id,
         u.fname,
         u.lname,
         u.email,
         u.role,
         u.account_status,
         e.contact_number,
         CASE
             WHEN u.role = 'Maintenance Staff' THEN 'Not applicable'
             WHEN EXISTS (
                 SELECT 1
                 FROM event_staff_assignment a
                 JOIN booking b ON b.booking_id = a.booking_id
                 WHERE a.staff_user_id = u.user_id
                   AND a.assignment_status = 'Assigned'
                   AND b.booking_status = 'Approved'
                   AND b.end_datetime > NOW()
             ) THEN 'Assigned'
             ELSE 'Available'
         END AS availability_status
     FROM employee e
     JOIN `user` u ON u.user_id = e.user_id
     WHERE u.role IN ('Event Staff', 'Maintenance Staff')
     ORDER BY u.lname, u.fname"
);
?>
<h2>Manage Staff</h2>
<p><a href="dashboard.php">Back to dashboard</a></p>
<p><b><?= e($msg) ?></b></p>
<form method="post">
  <p><input name="fname" placeholder="First name" required></p>
  <p><input name="lname" placeholder="Last name" required></p>
  <p><input name="contact" placeholder="Contact number" required></p>
  <p>
  <label for="staff-position">Staff Type</label>

  <select id="staff-position" name="position" required>
    <option value="">Select staff type</option>
    <option value="Event">Event Staff</option>
    <option value="Maintenance">Maintenance Staff</option>
  </select>
</p>
  <p><textarea name="resume" placeholder="Resume details (skills, experience)" required></textarea></p>
  <button>Create Staff Account</button>
</form>
<div class="staff-table-wrap">
  <table border="1" cellpadding="5">
    <thead>
      <tr>
        <th>Name</th>
        <th>Login Email</th>
        <th>Staff Type</th>
        <th>Contact</th>
        <th>Availability</th>
        <th>Account Status</th>
        <th>Actions</th>
      </tr>
    </thead>

    <tbody>
      <?php while ($r = $list->fetch_assoc()): ?>
        <tr>
          <td>
            <?= e($r['fname'] . ' ' . $r['lname']) ?>
          </td>

          <td><?= e($r['email']) ?></td>

          <td><?= e($r['role']) ?></td>

          <td><?= e($r['contact_number']) ?></td>

          <td><?= e($r['availability_status']) ?></td>

          <td><?= e($r['account_status']) ?></td>

          <td>
            <a
              class="back-dashboard"
              href="staff-account.php?id=<?= (int) $r['user_id'] ?>"
            >
              Manage
            </a>
          </td>
        </tr>
      <?php endwhile; ?>
    </tbody>
  </table>
</div>

<script src="/scenium/script.js?v=5" defer></script>
