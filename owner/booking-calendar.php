<?php
// Shared calendar for the Owner and Corporate Secretary dashboards.
if (
    !isset($db) ||
    !in_array(
        $_SESSION['role'] ?? '',
        ['Owner', 'Corporate Secretary'],
        true
    )
) {
    http_response_code(403);
    exit('Access denied.');
}

$ocTimezone = new DateTimeZone('Asia/Manila');
$ocToday = new DateTimeImmutable('today', $ocTimezone);
$ocMinimumDate = $ocToday->modify('+7 days');

$ocMonthInput = $_GET['calendar_month'] ?? '';

if (
    !is_string($ocMonthInput)
    || !preg_match('/^(20[0-9]{2})-(0[1-9]|1[0-2])$/', $ocMonthInput)
) {
    $ocMonthInput = $ocToday->format('Y-m');
}

$ocMonth = new DateTimeImmutable(
    $ocMonthInput . '-01',
    $ocTimezone
);

$ocNextMonth = $ocMonth->modify('+1 month');
$ocPreviousMonth = $ocMonth->modify('-1 month');

$ocSelectedInput = $_GET['calendar_day'] ?? '';

$ocDefaultDay = $ocToday->format('Y-m') === $ocMonthInput
    ? $ocToday->format('Y-m-d')
    : $ocMonth->format('Y-m-d');

$ocSelectedDay = $ocDefaultDay;

if (
    is_string($ocSelectedInput)
    && preg_match(
        '/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/',
        $ocSelectedInput,
        $ocDateParts
    )
    && checkdate(
        (int) $ocDateParts[2],
        (int) $ocDateParts[3],
        (int) $ocDateParts[1]
    )
    && substr($ocSelectedInput, 0, 7) === $ocMonthInput
) {
    $ocSelectedDay = $ocSelectedInput;
}

$ocSelectedDate = new DateTimeImmutable(
    $ocSelectedDay,
    $ocTimezone
);

// Retain the year selected for your existing analytics graph.
$ocGraphYear = isset($year) ? (int) $year : (int) date('Y');

$ocLink = static function ($month, $day = null) use ($ocGraphYear) {
    $parameters = [
        'year' => $ocGraphYear,
        'calendar_month' => $month
    ];

    if ($day !== null) {
        $parameters['calendar_day'] = $day;
    }

    return 'dashboard.php?'
        . http_build_query($parameters)
        . '#owner-booking-calendar';
};

$ocFormatDate = static function ($value) use ($ocTimezone) {
    return (new DateTimeImmutable($value, $ocTimezone))
        ->format('F j, Y — g:i A');
};

/*
 * Date-specific holiday markers.
 *
 * These entries cover the dates in Proclamation No. 1006 for 2026.
 * Additional proclamations, local holidays and other years must
 * be added separately. Do not automatically repeat movable dates.
 */
$ocHolidays = [
    '2026-01-01' => "New Year's Day",
    '2026-02-17' => 'Chinese New Year',
    '2026-02-25' => 'EDSA Anniversary — special working day',
    '2026-04-02' => 'Maundy Thursday',
    '2026-04-03' => 'Good Friday',
    '2026-04-04' => 'Black Saturday',
    '2026-04-09' => 'Araw ng Kagitingan',
    '2026-05-01' => 'Labor Day',
    '2026-06-12' => 'Independence Day',
    '2026-08-21' => 'Ninoy Aquino Day',
    '2026-08-31' => 'National Heroes Day',
    '2026-11-01' => "All Saints' Day",
    '2026-11-02' => "All Souls' Day",
    '2026-11-30' => 'Bonifacio Day',
    '2026-12-08' => 'Feast of the Immaculate Conception',
    '2026-12-24' => 'Christmas Eve',
    '2026-12-25' => 'Christmas Day',
    '2026-12-30' => 'Rizal Day',
    '2026-12-31' => 'Last Day of the Year'
];

$ocDays = [];
$ocDaysInMonth = (int) $ocMonth->format('t');

for ($ocDayNumber = 1; $ocDayNumber <= $ocDaysInMonth; $ocDayNumber++) {
    $ocDateKey = sprintf(
        '%s-%02d',
        $ocMonthInput,
        $ocDayNumber
    );

    $ocDays[$ocDateKey] = [
        'reserved' => 0,
        'events' => []
    ];
}

$ocLoadError = false;

try {
    $ocQuery = $db->prepare(
        "SELECT
            b.booking_id,
            b.event_name,
            b.start_datetime,
            b.end_datetime,
            b.booking_status,
            b.venue,
            u.fname,
            u.lname
         FROM booking b
         LEFT JOIN `user` u
            ON u.user_id = b.customer_id
         WHERE b.booking_status IN ('Pending', 'Approved', 'Completed')
           AND b.start_datetime < ?
           AND b.end_datetime > ?
           AND b.end_datetime > b.start_datetime
         ORDER BY b.start_datetime, b.booking_id"
    );

    if (!$ocQuery) {
        throw new RuntimeException('Unable to prepare calendar.');
    }

    $ocRangeEnd = $ocNextMonth->format('Y-m-d H:i:s');
    $ocRangeStart = $ocMonth->format('Y-m-d H:i:s');

    $ocQuery->bind_param('ss', $ocRangeEnd, $ocRangeStart);

    if (!$ocQuery->execute()) {
        throw new RuntimeException('Unable to load calendar.');
    }

    $ocResult = $ocQuery->get_result();

    while ($ocBooking = $ocResult->fetch_assoc()) {
        $ocBookingStart = new DateTimeImmutable(
            $ocBooking['start_datetime'],
            $ocTimezone
        );

        $ocBookingEnd = new DateTimeImmutable(
            $ocBooking['end_datetime'],
            $ocTimezone
        );

        // Clip multi-day bookings to the displayed month.
        $ocCursor = $ocBookingStart->setTime(0, 0);

        if ($ocCursor < $ocMonth) {
            $ocCursor = $ocMonth;
        }

        /*
         * The ending boundary is exclusive:
         * an event ending at midnight does not occupy the next day.
         */
        while (
            $ocCursor < $ocBookingEnd
            && $ocCursor < $ocNextMonth
        ) {
            $ocKey = $ocCursor->format('Y-m-d');

            $ocDays[$ocKey]['events'][] = $ocBooking;

            if (in_array(
                $ocBooking['booking_status'],
                ['Pending', 'Approved'],
                true
            )) {
                $ocDays[$ocKey]['reserved']++;
            }

            $ocCursor = $ocCursor->modify('+1 day');
        }
    }

    $ocQuery->close();
} catch (Throwable $ocError) {
    error_log('Owner calendar: ' . $ocError->getMessage());
    $ocLoadError = true;
}

$ocSelectedInfo = $ocDays[$ocSelectedDay];
$ocSelectedHoliday = $ocHolidays[$ocSelectedDay] ?? '';
?>

<aside
    class="oc-calendar"
    id="owner-booking-calendar"
    aria-labelledby="oc-title"
>
    <div class="oc-heading">
        <div>
            <span class="owner-label">EVENT SCHEDULE</span>
            <h2 id="oc-title">Booking Calendar</h2>
        </div>

        <a
            class="oc-control"
            href="<?= e($ocLink(
                $ocToday->format('Y-m'),
                $ocToday->format('Y-m-d')
            )) ?>"
        >Today</a>
    </div>

    <div class="oc-month-navigation">
        <a
            class="oc-control"
            href="<?= e($ocLink($ocPreviousMonth->format('Y-m'))) ?>"
            aria-label="Previous month"
        >←</a>

        <h3><?= e($ocMonth->format('F Y')) ?></h3>

        <a
            class="oc-control"
            href="<?= e($ocLink($ocNextMonth->format('Y-m'))) ?>"
            aria-label="Next month"
        >→</a>
    </div>

    <?php if ($ocLoadError): ?>
        <p role="alert" class="oc-notice">
            Booking availability could not be loaded.
            Refresh the page or check the database connection.
        </p>
    <?php else: ?>

        <div class="oc-grid" aria-label="Days of the week">
            <?php foreach (
                ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
                as $ocWeekday
            ): ?>
                <span class="oc-weekday"><?= e($ocWeekday) ?></span>
            <?php endforeach; ?>
        </div>

        <div
            class="oc-grid"
            aria-label="<?= e($ocMonth->format('F Y')) ?> dates"
        >
            <?php for (
                $ocBlank = 0;
                $ocBlank < (int) $ocMonth->format('w');
                $ocBlank++
            ): ?>
                <span aria-hidden="true"></span>
            <?php endfor; ?>

            <?php foreach ($ocDays as $ocDateKey => $ocInfo): ?>
                <?php
                $ocCellDate = new DateTimeImmutable(
                    $ocDateKey,
                    $ocTimezone
                );

                $ocCount = $ocInfo['reserved'];
                $ocHoliday = $ocHolidays[$ocDateKey] ?? '';

                // Gray takes precedence for dates closed to new requests.
                if ($ocCellDate < $ocMinimumDate) {
                    $ocState = 'closed';
                    $ocStateText = 'Closed to new bookings';
                } elseif ($ocCount >= 2) {
                    $ocState = 'full';
                    $ocStateText = 'Fully booked';
                } elseif ($ocCount === 1) {
                    $ocState = 'one';
                    $ocStateText = 'One event reserved';
                } else {
                    $ocState = 'available';
                    $ocStateText = 'No events reserved';
                }

                $ocAccessibleLabel =
                    $ocCellDate->format('F j, Y')
                    . ': '
                    . $ocStateText
                    . '. '
                    . $ocCount
                    . ' active reservations.'
                    . ($ocHoliday ? ' Holiday: ' . $ocHoliday . '.' : '');
                ?>

                <a
                    class="oc-day oc-<?= e($ocState) ?>
                        <?= $ocDateKey === $ocSelectedDay ? 'oc-selected' : '' ?>"
                    href="<?= e($ocLink($ocMonthInput, $ocDateKey)) ?>"
                    aria-label="<?= e($ocAccessibleLabel) ?>"
                    <?= $ocDateKey === $ocToday->format('Y-m-d')
                        ? 'aria-current="date"'
                        : '' ?>
                >
                    <strong><?= (int) $ocCellDate->format('j') ?></strong>

                    <small><?= $ocCount ?>/2</small>

                    <?php if ($ocHoliday): ?>
                        <span
                            class="oc-holiday-dot"
                            aria-hidden="true"
                        ></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>

        <ul class="oc-legend">
            <li><i class="oc-key-available"></i> Available</li>
            <li><i class="oc-key-one"></i> One event reserved</li>
            <li><i class="oc-key-full"></i> Fully booked</li>
            <li><i class="oc-key-closed"></i> Unavailable</li>
            <li><i class="oc-key-holiday"></i> Holiday</li>
        </ul>

        <button
    type="button"
    class="oc-view-more"
    id="oc-open-details"
    aria-haspopup="dialog"
    aria-controls="oc-details-dialog"
    
>
    View More →
</button>

<dialog
    id="oc-details-dialog"
    class="oc-popup"
    aria-labelledby="oc-details-heading"
>
    <div class="oc-popup-header">
        <h2 id="oc-details-heading">Booking Calendar Details</h2>

        <form method="dialog">
            <button type="submit" class="oc-popup-close">
                Close ×
            </button>
        </form>
    </div>

    <div class="oc-popup-body">

        <p class="oc-note">
            Maximum two events per day. Pending and Approved bookings
            reserve capacity. Times must not overlap, and equipment
            must be available.
        </p>

        <p class="oc-note">
            Gray dates are closed to new customer bookings under the
            seven-calendar-day advance rule. Click any date to view
            its records. Times use Philippine time.
        </p>

        <section class="oc-details" aria-labelledby="oc-selected-title">
            <h3 id="oc-selected-title">
                <?= e($ocSelectedDate->format('F j, Y')) ?>
            </h3>

            <?php if ($ocSelectedHoliday): ?>
                <p class="oc-holiday-label">
                    Holiday: <?= e($ocSelectedHoliday) ?>
                </p>
            <?php endif; ?>

            <p>
                <strong>
                    <?= (int) $ocSelectedInfo['reserved'] ?>/2
                </strong>
                active reservations
            </p>

            <?php if ($ocSelectedDate < $ocMinimumDate): ?>
                <p class="oc-notice">
                    This date is unavailable for new customer bookings.
                    Existing events remain visible below.
                </p>
            <?php elseif ($ocSelectedInfo['reserved'] >= 2): ?>
                <p class="oc-notice">
                    This date has reached the two-event limit.
                </p>
            <?php elseif ($ocSelectedInfo['reserved'] === 1): ?>
                <p class="oc-notice">
                    One event is reserved. Another booking must fit
                    outside its occupied time and pass equipment checks.
                </p>
            <?php else: ?>
                <p class="oc-notice">
                    No active reservations on this date.
                    New bookings must still pass schedule and equipment checks.
                </p>
            <?php endif; ?>

            <?php if (!$ocSelectedInfo['events']): ?>
                <p>No booking records to display for this date.</p>
            <?php endif; ?>

            <?php foreach ($ocSelectedInfo['events'] as $ocEvent): ?>
                <?php
                $ocCustomer = trim(
                    ($ocEvent['fname'] ?? '')
                    . ' '
                    . ($ocEvent['lname'] ?? '')
                );
                ?>
                <article class="oc-event">
                    <h4><?= e($ocEvent['event_name']) ?></h4>

                    <p>
                        <strong>Booking:</strong>
                        #<?= (int) $ocEvent['booking_id'] ?>
                        · <?= e($ocEvent['booking_status']) ?>
                    </p>

                    <p>
                        <strong>Customer:</strong>
                        <?= e($ocCustomer !== ''
                            ? $ocCustomer
                            : 'Customer record unavailable') ?>
                    </p>

                    <p>
                        <strong>Start:</strong>
                        <?= e($ocFormatDate($ocEvent['start_datetime'])) ?>
                    </p>

                    <p>
                        <strong>End:</strong>
                        <?= e($ocFormatDate($ocEvent['end_datetime'])) ?>
                    </p>

                    <p>
                        <strong>Venue:</strong>
                        <?= e($ocEvent['venue']) ?>
                    </p>
                </article>
            <?php endforeach; ?>

            <a class="oc-control" href="bookings.php">
                Open Manage Bookings →
            </a>
                </section>

        <p class="oc-note">
            Holiday markers currently contain the 2026 dates listed in
            Proclamation No. 1006 only. Additional national or local
            declarations and other years are not yet included.
            Holidays do not automatically close bookings.
        </p>

    </div>
</dialog>

    <?php endif; ?>
</aside>