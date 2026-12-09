<?php
require '../config.php';
require_role('Owner');

date_default_timezone_set('Asia/Manila');

$currentYear = (int) date('Y');
$yearInput = $_GET['year'] ?? $currentYear;

$year = is_scalar($yearInput)
    ? filter_var($yearInput, FILTER_VALIDATE_INT)
    : false;

if ($year === false || $year < 2000 || $year > $currentYear) {
    $year = $currentYear;
}

$monthNames = [
    1 => 'January', 'February', 'March', 'April',
    'May', 'June', 'July', 'August',
    'September', 'October', 'November', 'December'
];

$counts = array_fill(1, 12, 0);
$reportError = false;

/*
 * Historical activity:
 * - Uses event start dates.
 * - Includes Approved and Completed bookings.
 * - Excludes Pending, Rejected, and Cancelled bookings.
 * - Excludes events that have not started yet.
 */
$start = sprintf('%04d-01-01 00:00:00', $year);
$end = sprintf('%04d-01-01 00:00:00', $year + 1);
$asOf = date('Y-m-d H:i:s');

try {
    $stmt = $db->prepare(
        "SELECT EXTRACT(MONTH FROM start_datetime)::int AS month_number,
                COUNT(*) AS booking_count
         FROM booking
         WHERE booking_status IN ('Approved', 'Completed')
           AND start_datetime >= ?
           AND start_datetime < ?
           AND start_datetime <= ?
         GROUP BY EXTRACT(MONTH FROM start_datetime)::int"
    );

    if (!$stmt) {
        throw new RuntimeException('Unable to prepare report.');
    }

    $stmt->bind_param('sss', $start, $end, $asOf);

    if (!$stmt->execute()) {
        throw new RuntimeException('Unable to load report.');
    }

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $counts[(int) $row['month_number']] =
            (int) $row['booking_count'];
    }

    $stmt->close();
} catch (Throwable $error) {
    error_log('Owner booking report: ' . $error->getMessage());
    $reportError = true;
}

$total = array_sum($counts);
$highest = max($counts);
$peakMonths = [];

if ($highest > 0) {
    foreach ($counts as $month => $count) {
        if ($count === $highest) {
            $peakMonths[] = $monthNames[$month];
        }
    }
}

$peakText = $peakMonths ? implode(', ', $peakMonths) : 'No data';
$lastMonth = $year === $currentYear ? (int) date('n') : 12;

/* Rounded vertical scale with four equal intervals. */
$axisStep = max(1, (int) ceil($highest / 4));
$axisMaximum = $axisStep * 4;

$cards = [
    [
        'class' => 'owner-users',
        'url' => 'users.php',
        'title' => 'Manage Users',
        'description' => 'Review customer accounts and registration requests.',
        'link' => 'View accounts',
        'svg' => '<circle cx="12" cy="8" r="4"/>
                  <path d="M4 21v-2a8 8 0 0 1 16 0v2"/>'
    ],
    [
        'class' => 'owner-bookings',
        'url' => 'bookings.php',
        'title' => 'Manage Bookings',
        'description' => 'Review booking requests and manage event details.',
        'link' => 'View bookings',
        'svg' => '<rect x="3" y="5" width="18" height="16" rx="2"/>
                  <path d="M7 3v4M17 3v4M3 11h18M7 15h3M14 15h3"/>'
    ],
    [
        'class' => 'owner-notifications',
        'url' => '../notifications.php',
        'title' => 'Notifications',
        'description' => 'Stay informed about updates that need your attention.',
        'link' => 'View updates',
        'svg' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>'
    ]
];
?>

<section class="owner-dashboard">
    <div class="owner-heading">
        <div>
            <span class="owner-label">SCENIUM MANAGEMENT</span>
            <h1>Owner Dashboard</h1>
            <p>Welcome back, <?= e($_SESSION['name'] ?? 'Owner') ?>.</p>
        </div>

        <a class="owner-logout" href="../logout.php">Log out</a>
    </div>

    <div class="owner-dashboard-overview">

    <nav class="owner-grid" aria-label="Owner management">
        <?php foreach ($cards as $card): ?>
            <a class="owner-tile <?= e($card['class']) ?>"
               href="<?= e($card['url']) ?>">
                <span class="owner-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <?= $card['svg'] ?>
                    </svg>
                </span>

                <h2><?= e($card['title']) ?></h2>
                <p><?= e($card['description']) ?></p>

                <span class="owner-tile-link">
                    <?= e($card['link']) ?>
                    <span aria-hidden="true">→</span>
                </span>
            </a>
        <?php endforeach; ?>
        <a class="owner-tile" href="../equipment.php">
  <span class="owner-icon" aria-hidden="true">
    <svg viewBox="0 0 24 24">
      <rect x="4" y="3" width="16" height="18" rx="2"/>
      <circle cx="12" cy="14" r="4"/>
      <circle cx="12" cy="7" r="1"/>
    </svg>
  </span>

  <h2>Equipment</h2>
  <p>View equipment counts, current statuses, and inspection history.</p>

  <span class="owner-tile-link">
    Open equipment <span aria-hidden="true">→</span>
  </span>
</a>

<a class="owner-tile owner-bookings" href="payment-status.php">
  <span class="owner-icon" aria-hidden="true">
    <svg viewBox="0 0 24 24">
      <rect x="3" y="4" width="18" height="16" rx="2"/>
      <path d="m7 12 3 3 7-7"/>
    </svg>
  </span>

  <h2>Payment Status</h2>

  <p>See whether customer bookings are unpaid, partially paid, or fully paid.</p>

  <span class="owner-tile-link">
    View payment status <span aria-hidden="true">→</span>
  </span>
</a>


<a class="owner-tile owner-bookings" href="reports.php">
  <h2>Reports and AI Analysis</h2>
  <p>Review booking trends, equipment preparation, and payment status.</p>
  <span class="owner-tile-link">Open reports →</span>
</a>
    </nav>

        <?php require __DIR__ . '/booking-calendar.php'; ?>

</div>

    <section class="owner-analytics" aria-labelledby="analytics-title">
        <div class="analytics-heading">
            <div>
                <span class="owner-label">BUSINESS ACTIVITY</span>
                <h2 id="analytics-title">Monthly Bookings</h2>
                <p>Review your busiest recorded months.</p>
            </div>

            <form method="get" class="analytics-filter">
                <input
    type="hidden"
    name="calendar_month"
    value="<?= e($ocMonthInput) ?>"
>

<input
    type="hidden"
    name="calendar_day"
    value="<?= e($ocSelectedDay) ?>"
>
                <div>
                    <label for="analytics-year">Year</label>
                    <input
                        type="number"
                        id="analytics-year"
                        name="year"
                        min="2000"
                        max="<?= $currentYear ?>"
                        value="<?= $year ?>"
                        required
                    >
                </div>
                <button type="submit">View graph</button>
            </form>
        </div>

        <?php if ($reportError): ?>
            <p role="alert" class="analytics-notice">
                The booking report could not be loaded.
                Please try again or check the database connection.
            </p>
        <?php else: ?>

            <div class="analytics-stats">
                <div class="analytics-stat">
                    <span>Recorded bookings</span>
                    <strong><?= number_format($total) ?></strong>
                    <small>Approved and completed events that have started</small>
                </div>

                <div class="analytics-stat">
                    <span>Busiest recorded month<?= count($peakMonths) > 1 ? 's' : '' ?></span>
                    <strong class="analytics-month"><?= e($peakText) ?></strong>
                    <small>Within <?= $year ?></small>
                </div>

                <div class="analytics-stat">
                    <span>Highest monthly total</span>
                    <strong><?= $highest ?></strong>
                    <small>Bookings in a single month</small>
                </div>
            </div>

            <p id="booking-chart-note" class="analytics-note">
                Based on event start dates. Pending, rejected, cancelled,
                and future events are excluded.
                <?php if ($year === $currentYear): ?>
                    <?= e($monthNames[$lastMonth]) ?> is still in progress;
                    later months are marked “—”.
                <?php endif; ?>
            </p>

            <?php if ($total === 0): ?>
                <p class="analytics-notice">
                    No matching historical bookings for <?= $year ?>.
                    The graph will update when qualifying records are available.
                </p>
            <?php endif; ?>

            <div class="analytics-chart-scroll">
                <figure class="analytics-chart"
                        aria-describedby="booking-chart-note">
                    <figcaption>
                        Bookings per month — <?= $year ?>
                    </figcaption>

                    <div class="analytics-plot" aria-hidden="true">
                        <div class="analytics-y-axis">
                            <?php for ($tick = 4; $tick >= 0; $tick--): ?>
                                <span><?= $tick * $axisStep ?></span>
                            <?php endfor; ?>
                        </div>

                        <div class="analytics-bars">
                            <?php foreach ($counts as $month => $count):
                                $isFuture = $month > $lastMonth;
                                $isPeak = $highest > 0
                                    && $count === $highest
                                    && !$isFuture;
                                $height = round(
                                    ($count / $axisMaximum) * 100,
                                    2
                                );
                            ?>
                                <div class="analytics-column">
                                    <div class="analytics-bar-track">
                                        <div
                                            class="analytics-bar <?= $isPeak ? 'is-peak' : '' ?>"
                                            style="height: <?= $height ?>%;"
                                            title="<?= e($monthNames[$month]) ?>: <?= $isFuture ? 'Not yet observed' : $count . ' bookings' ?>"
                                        >
                                            <span class="analytics-bar-value">
                                                <?= $isFuture ? '—' : $count ?>
                                            </span>
                                        </div>
                                    </div>

                                    <span class="analytics-month-label">
                                        <?= e(substr($monthNames[$month], 0, 3)) ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </figure>
            </div>

            <p class="analytics-legend">
                <span></span> Recorded bookings
                <span class="peak-key"></span> Highest monthly total
            </p>

            <details class="analytics-data">
                <summary>View exact monthly totals</summary>
                <table>
                    <caption>Monthly booking totals for <?= $year ?></caption>
                    <thead>
                        <tr>
                            <th scope="col">Month</th>
                            <th scope="col">Bookings</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($counts as $month => $count): ?>
                            <tr>
                                <th scope="row"><?= e($monthNames[$month]) ?></th>
                                <td>
                                    <?= $month > $lastMonth
                                        ? 'Not yet observed'
                                        : $count ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </details>

            <div class="analytics-insight">
                <span class="owner-label">REPORT EXPLANATION</span>
                <h3>What the graph shows</h3><p><a href="reports.php">Open reports and generate AI analysis →</a></p>
                <span class="analytics-badge">
                    Calculated booking summary
                </span>

                <?php if ($total === 0): ?>
                    <p>
                        There are no matching bookings to analyze for this
                        year. A busiest month cannot be identified yet.
                    </p>
                <?php else: ?>
                    <p>
                        <?= $year ?> has
                        <strong><?= number_format($total) ?></strong>
                        qualifying bookings in the available records.
                        <?php if (count($peakMonths) === 1): ?>
                            <strong><?= e($peakText) ?></strong>
                            has the highest recorded total of
                            <strong><?= $highest ?></strong>
                            booking<?= $highest === 1 ? '' : 's' ?>.
                        <?php else: ?>
                            <strong><?= e($peakText) ?></strong>
                            share the highest recorded total, with
                            <strong><?= $highest ?></strong>
                            booking<?= $highest === 1 ? '' : 's' ?> each.
                        <?php endif; ?>
                    </p>

                    <p>
                        Use these historical totals when reviewing equipment
                        preparation. Before buying additional stock, check
                        the equipment quantities requested, overlapping
                        reservations, and equipment in working condition.
                    </p>

                    <p class="analytics-note">
                        This graph does not establish a recurring peak season
                        or predict future demand. Missing records can affect
                        the results.
                        <?php if ($year === $currentYear): ?>
                            The current year and current month are incomplete.
                        <?php endif; ?>
                    </p>
                <?php endif; ?>

            </div>

        <?php endif; ?>
    </section>
</section>

<script src="/scenium/script.js?v=8" defer></script>
<script src="/scenium/owner/calendar-popup.js?v=2" defer></script>