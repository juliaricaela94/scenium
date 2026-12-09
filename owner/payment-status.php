<?php
require __DIR__ . '/../config.php';
require_role('Owner');

header('Cache-Control: no-store');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* Confirm the current account still has Owner access. */
$userId = (int)($_SESSION['user_id'] ?? 0);

$accountQuery = $db->prepare(
    "SELECT role, account_status
     FROM `user`
     WHERE user_id = ?"
);

$accountQuery->bind_param('i', $userId);
$accountQuery->execute();

$account = $accountQuery->get_result()->fetch_assoc();

if (
    !$account ||
    $account['role'] !== 'Owner' ||
    $account['account_status'] !== 'Active'
) {
    http_response_code(403);
    exit('You do not have access to this page.');
}

/* This page never accepts payment changes. */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit('This page is read-only.');
}

$allowedFilters = [
    'All',
    'Awaiting Quotation',
    'Unpaid',
    'Partially Paid',
    'Fully Paid'
];

$filter = $_GET['status'] ?? 'All';

if (
    !is_string($filter) ||
    !in_array($filter, $allowedFilters, true)
) {
    $filter = 'All';
}

$rows = [];
$loadError = '';

try {
    /*
     * SUM uses the database's decimal amounts.
     * Only Verified payments count toward payment status.
     * No receipt or reference-number data is retrieved.
     */
    $statement = $db->prepare(
        "SELECT *
         FROM (
             SELECT
                 b.booking_id,
                 b.event_name,
                 b.start_datetime,
                 b.booking_status,
                 TRIM(CONCAT(
                     COALESCE(u.fname, ''),
                     ' ',
                     COALESCE(u.lname, '')
                 )) AS customer_name,

                 CASE
                     WHEN q.booking_id IS NULL
                         THEN 'Awaiting Quotation'
                     WHEN COALESCE(p.verified_total, 0) <= 0
                         THEN 'Unpaid'
                     WHEN COALESCE(p.verified_total, 0) >= q.total_amount
                         THEN 'Fully Paid'
                     ELSE 'Partially Paid'
                 END AS payment_state

             FROM booking b

             LEFT JOIN `user` u
                 ON u.user_id = b.customer_id

             LEFT JOIN booking_payment_quote q
                 ON q.booking_id = b.booking_id

             LEFT JOIN (
                 SELECT booking_id, SUM(amount) AS verified_total
                 FROM booking_payment
                 WHERE payment_status = 'Verified'
                 GROUP BY booking_id
             ) p ON p.booking_id = b.booking_id
         ) AS payment_overview

         WHERE (? = 'All' OR payment_state = ?)
         ORDER BY start_datetime DESC, booking_id DESC"
    );

    $statement->bind_param('ss', $filter, $filter);
    $statement->execute();

    $rows = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $error) {
    error_log('Owner payment status: ' . $error->getMessage());
    $loadError = 'Unable to load payment statuses. Please try again.';
}
?>

<section class="booking-page">
  <header class="booking-title">
    <span class="owner-label">SCENIUM MANAGEMENT</span>
    <h1>Customer Payment Status</h1>
    <p>
      Monitor payment status for customer bookings.
      Quotations and payment verification are handled by the Secretary.
    </p>
  </header>

  <p>
    <a href="dashboard.php" class="back-dashboard">
      Back to Dashboard
    </a>
  </p>

  <form method="get" class="booking-form">
    <div class="booking-field">
      <label for="owner-payment-filter">Payment Status</label>

      <select id="owner-payment-filter" name="status">
        <?php foreach ($allowedFilters as $option): ?>
          <option
            value="<?= e($option) ?>"
            <?= $filter === $option ? 'selected' : '' ?>
          >
            <?= e($option) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <button type="submit">Filter Bookings</button>
  </form>

  <p>
    Only payments verified by the Secretary count toward payment status.
    Pending or rejected submissions do not count as paid.
  </p>

  <?php if ($loadError !== ''): ?>
    <div class="booking-message" role="alert">
      <?= e($loadError) ?>
    </div>

  <?php elseif (!$rows): ?>
    <p>No bookings match this filter.</p>

  <?php else: ?>
    <div style="overflow-x:auto;">
      <table>
        <thead>
          <tr>
            <th scope="col">Booking</th>
            <th scope="col">Customer</th>
            <th scope="col">Event</th>
            <th scope="col">Start — Philippine Time</th>
            <th scope="col">Booking Status</th>
            <th scope="col">Payment Status</th>
          </tr>
        </thead>

        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr>
              <td>#<?= (int)$row['booking_id'] ?></td>

              <td>
                <?= e(
                    $row['customer_name'] !== ''
                    ? $row['customer_name']
                    : 'Customer'
                ) ?>
              </td>

              <td><?= e($row['event_name']) ?></td>

              <td><?= e($row['start_datetime']) ?></td>

              <td><?= e($row['booking_status']) ?></td>

              <td>
                <strong><?= e($row['payment_state']) ?></strong>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>