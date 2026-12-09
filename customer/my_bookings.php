<?php
require __DIR__ . '/../config.php';
require_role('Customer');

date_default_timezone_set('Asia/Manila');

$customerId = (int)$_SESSION['user_id'];
$msg = $_SESSION['customer_booking_message'] ?? '';
unset($_SESSION['customer_booking_message']);

if (empty($_SESSION['cancel_booking_csrf'])) {
    $_SESSION['cancel_booking_csrf'] = bin2hex(random_bytes(32));
}

function readable_booking_date($value) {
    $date = DateTimeImmutable::createFromFormat(
        'Y-m-d H:i:s',
        (string)$value,
        new DateTimeZone('Asia/Manila')
    );

    return $date ? $date->format('F j, Y — g:i A') : (string)$value;
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['cancel'])
) {
    $csrf = $_POST['csrf'] ?? '';
    $bookingId = (int)($_POST['id'] ?? 0);

    $reason = is_string($_POST['reason'] ?? null)
        ? trim($_POST['reason'])
        : '';

    if (
        !is_string($csrf) ||
        !hash_equals($_SESSION['cancel_booking_csrf'], $csrf)
    ) {
        $msg = 'Please refresh the page and try again.';
    } elseif ($reason === '' || strlen($reason) > 255) {
        $msg = 'Enter a cancellation reason of up to 255 characters.';
    } else {
        $transactionStarted = false;

        try {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

            $db->begin_transaction();
            $transactionStarted = true;

            $cancel = $db->prepare(
                "UPDATE booking
                 SET booking_status='Cancelled',
                     cancellation_reason=?
                 WHERE booking_id=?
                   AND customer_id=?
                   AND booking_status IN ('Pending','Approved')"
            );

            $cancel->bind_param(
                'sii',
                $reason,
                $bookingId,
                $customerId
            );
            $cancel->execute();

            if ($cancel->affected_rows === 1) {
                notify_role(
                    $db,
                    'Owner',
                    "Booking #$bookingId was cancelled by the customer."
                );

                notify_role(
                    $db,
                    'Corporate Secretary',
                    "Booking #$bookingId was cancelled by the customer."
                );

                $msg = "Booking #$bookingId has been cancelled.";
            } else {
                $msg = 'This booking could not be cancelled. '
                     . 'Its status may have changed.';
            }

            $db->commit();
            $transactionStarted = false;

            $_SESSION['customer_booking_message'] = $msg;

            header('Location: my_bookings.php');
            exit;
        } catch (Throwable $error) {
            if ($transactionStarted) {
                $db->rollback();
            }

            error_log('Scenium cancellation: ' . $error->getMessage());
            $msg = 'Unable to cancel the booking. Please try again.';
        }
    }
}

$list = $db->prepare(
    "SELECT *
     FROM booking
     WHERE customer_id=?
     ORDER BY start_datetime DESC"
);
$list->bind_param('i', $customerId);
$list->execute();

$bookings = $list->get_result()->fetch_all(MYSQLI_ASSOC);
?>

<section class="customer-bookings-page">
  <header class="booking-title">
    <span class="owner-label">YOUR EVENTS</span>
    <h1>My Bookings</h1>
    <p>Review your event schedules and booking status.</p>
  </header>

  <p>
    <a href="dashboard.php" class="back-dashboard">
      Back to Dashboard
    </a>
  </p>

  <?php if ($msg !== ''): ?>
    <div class="booking-message" role="status">
      <?= e($msg) ?>
    </div>
  <?php endif; ?>

  <?php if (!$bookings): ?>

    <p>You have no bookings yet.</p>
    <p><a href="book.php">Book Your First Event →</a></p>

  <?php else: ?>

    <div class="customer-booking-table-wrap">
      <table>
        <thead>
          <tr>
            <th>Booking</th>
            <th>Event</th>
            <th>Schedule</th>
            <th>Venue</th>
            <th>Package</th>
            <th>Quotation</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>

        <tbody>
          <?php foreach ($bookings as $booking): ?>
            <tr>
              <td>#<?= (int)$booking['booking_id'] ?></td>

              <td>
                <strong><?= e($booking['event_name']) ?></strong>
                <br>
                <small><?= e($booking['event_type']) ?></small>
              </td>

              <td>
                <strong>Start</strong><br>
                <?= e(readable_booking_date(
                    $booking['start_datetime']
                )) ?>

                <br><br>

                <strong>End</strong><br>
                <?= e(readable_booking_date(
                    $booking['end_datetime']
                )) ?>
              </td>

              <td><?= e($booking['venue']) ?></td>

             <td>
  <?php if (!empty($booking['package_type'])): ?>
    <?= e($booking['package_type']) ?> Package
  <?php else: ?>
    Previous equipment booking
  <?php endif; ?>
</td>

<td>
  <?php if ($booking['estimated_cost'] === null): ?>
    <span>Awaiting quotation</span>
  <?php else: ?>
    PHP <?= number_format(
        (float)$booking['estimated_cost'],
        2
    ) ?>
    <br>
    <small>Estimated amount</small>
  <?php endif; ?>
</td>

              <td><?= e($booking['booking_status']) ?></td>

              <td>
                <p>
  <a
    class="back-dashboard"
    href="/scenium/payments.php?booking=<?= (int)$booking['booking_id'] ?>"
  >
    View Quotation / Payments
  </a>
</p>
                <?php if (in_array(
                    $booking['booking_status'],
                    ['Pending', 'Approved'],
                    true
                )): ?>

                  <details>
                    <summary>Cancel Booking</summary>

                    <form
                      method="post"
                      class="customer-cancel-form"
                    >
                      <input
                        type="hidden"
                        name="id"
                        value="<?= (int)$booking['booking_id'] ?>"
                      >

                      <input
                        type="hidden"
                        name="csrf"
                        value="<?= e(
                            $_SESSION['cancel_booking_csrf']
                        ) ?>"
                      >

                      <label for="reason-<?= (int)$booking['booking_id'] ?>">
                        Cancellation Reason
                      </label>

                      <input
                        id="reason-<?= (int)$booking['booking_id'] ?>"
                        name="reason"
                        maxlength="255"
                        placeholder="Enter your reason"
                        required
                      >

                      <button
                        type="submit"
                        name="cancel"
                        value="1"
                      >
                        Confirm Cancellation
                      </button>
                    </form>
                  </details>

                <?php else: ?>
                  <small>No available action</small>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

  <?php endif; ?>
</section>

<script src="/scenium/script.js?v=7" defer></script>