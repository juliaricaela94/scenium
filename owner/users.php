<?php
require '../config.php';
require_role('Owner');

$q = $_GET['q'] ?? '';
$q = is_string($q) ? trim($q) : '';

$like = "%$q%";

$s = $db->prepare(
    "SELECT user_id, fname, lname, email, mobile, account_status
     FROM `user`
     WHERE role='Customer'
       AND (
           fname ILIKE ?
           OR lname ILIKE ?
           OR email ILIKE ?
       )
     ORDER BY created_at DESC, user_id DESC"
);

$s->bind_param('sss', $like, $like, $like);
$s->execute();
$rows = $s->get_result();
?>

<h2>Manage Users</h2>

<p>
    <a href="dashboard.php" class="back-dashboard">
        Back to Dashboard
    </a>
</p>

<p>
    View registered customers. New customer accounts
    are activated automatically.
</p>

<form method="get">
    <input
        name="q"
        value="<?= e($q) ?>"
        placeholder="Search name or email"
        aria-label="Search customers by name or email"
    >
    <button type="submit">Search</button>
</form>

<div class="customer-booking-table-wrap">
    <table border="1" cellpadding="5">
        <thead>
            <tr>
                <th scope="col">Name</th>
                <th scope="col">Email</th>
                <th scope="col">Mobile</th>
                <th scope="col">Status</th>
            </tr>
        </thead>

        <tbody>
            <?php if ($rows->num_rows === 0): ?>
                <tr>
                    <td colspan="4">No customers found.</td>
                </tr>
            <?php else: ?>
                <?php while ($r = $rows->fetch_assoc()): ?>
                    <tr>
                        <td>
                            <?= e($r['fname'] . ' ' . $r['lname']) ?>
                        </td>
                        <td><?= e($r['email']) ?></td>
                        <td><?= e($r['mobile']) ?></td>
                        <td><?= e($r['account_status']) ?></td>
                    </tr>
                <?php endwhile; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<script src="/scenium/script.js?v=8" defer></script>