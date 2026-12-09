<?php
require '../config.php';
require_role('Customer');
require_once __DIR__ . '/../booking-schedule.php';

date_default_timezone_set('Asia/Manila');

$msg = '';
$success = false;

$eventTypes = [
    'Birthday',
    'Wedding',
    'Debut',
    'Anniversary',
    'Corporate Event',
    'School Event',
    'Concert',
    'Other'
];

$months = [
    1 => 'January',
    2 => 'February',
    3 => 'March',
    4 => 'April',
    5 => 'May',
    6 => 'June',
    7 => 'July',
    8 => 'August',
    9 => 'September',
    10 => 'October',
    11 => 'November',
    12 => 'December'
];

if (empty($_SESSION['booking_csrf'])) {
    $_SESSION['booking_csrf'] = bin2hex(random_bytes(32));
}

function booking_value($name) {
    $value = $_POST[$name] ?? '';
    return is_string($value) ? $value : '';
}

function booking_date($prefix)
{
    return booking_schedule_date(
        booking_value($prefix . '_date'),
        booking_value($prefix . '_time')
    );
}

function valid_venue_map($url) {
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }

    $parts = parse_url($url);

    if (
        strtolower($parts['scheme'] ?? '') !== 'https' ||
        isset($parts['user']) ||
        isset($parts['pass'])
    ) {
        return false;
    }

    $host = strtolower($parts['host'] ?? '');
    $path = $parts['path'] ?? '';

    if ($host === 'maps.app.goo.gl') {
        return strlen(trim($path, '/')) > 0;
    }

    if ($host === 'maps.google.com') {
        return strlen($path) > 1 ||
               !empty($parts['query']);
    }

    if (in_array(
        $host,
        ['google.com', 'www.google.com'],
        true
    )) {
        return str_starts_with($path, '/maps/') ||
               ($path === '/maps' && !empty($parts['query']));
    }

    return false;
}

$items = $db->query(
    "SELECT
         e.equipment_id,
         e.equipment_name,
         e.brand,
         e.category,
         e.rate,
         (
             SELECT COUNT(*)
             FROM equipment_unit u
             WHERE u.equipment_id = e.equipment_id
               AND u.status = 'Available'
         ) AS total_quantity
     FROM equipment e
     ORDER BY e.equipment_name"
)->fetch_all(MYSQLI_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $packageType = booking_value('package_type');
    $name = trim(booking_value('event_name'));
    $type = booking_value('event_type');
    $otherType = trim(booking_value('other_event_type'));

    $venueName = trim(booking_value('venue_name'));
    $street = trim(booking_value('street'));
    $barangay = trim(booking_value('barangay'));
    $city = trim(booking_value('city'));
    $province = trim(booking_value('province'));
    $mapLink = trim(booking_value('map_link'));

    $notes = trim(booking_value('notes'));
    $csrf = booking_value('csrf');

    $startDate = booking_date('start');
    $endDate = booking_date('end');

    $minimumDate = new DateTimeImmutable('today +7 days');

    if (!hash_equals($_SESSION['booking_csrf'], $csrf)) {
        $msg = 'Please refresh the page and try again.';
    } elseif (!in_array($packageType, ['Basic', 'Customized'], true)) {
    $msg = 'Choose Basic Package or Customized Package.';
} elseif ($name === '' || strlen($name) > 150) {
        $msg = 'Enter an event name of up to 150 characters.';
    } elseif (!in_array($type, $eventTypes, true)) {
        $msg = 'Choose an event type.';
    } elseif (
        $type === 'Other' &&
        ($otherType === '' || strlen($otherType) > 60)
    ) {
        $msg = 'Please specify your event type using up to 60 characters.';
    } elseif (!$startDate || !$endDate) {
        $msg = 'Enter valid start and end dates and times.';
    } elseif ($startDate < $minimumDate) {
        $msg = 'Book at least seven calendar days before the event.';
    } elseif ($endDate <= $startDate) {
        $msg = 'The end date and time must be after the start.';
    } elseif (
        $venueName === '' ||
        $street === '' ||
        $barangay === '' ||
        $city === '' ||
        $province === ''
    ) {
        $msg = 'Complete the venue name and address.';
    } elseif (!valid_venue_map($mapLink)) {
        $msg = 'Paste a valid HTTPS Google Maps location link.';
    } elseif (strlen($notes) > 2000 || strlen($mapLink) > 2000) {
        $msg = 'Notes or location link are too long.';
    } else {
        $venue = implode(', ', [
            $venueName,
            $street,
            $barangay,
            $city,
            $province
        ]);

        if (strlen($venue) > 255) {
            $msg = 'Please shorten the venue address to 255 characters.';
        } else {
            $transactionStarted = false;

            try {
                $db->begin_transaction();
                $transactionStarted = true;

                $scheduleLock = $db->query(
    "SELECT lock_id
     FROM booking_schedule_lock
     WHERE lock_id = 1
     FOR UPDATE"
)->fetch_assoc();

if (!$scheduleLock) {
    throw new RuntimeException(
        'The booking schedule lock is missing.'
    );
}


                // Re-read current equipment quantities and rates.
                $stock = $db->query(
                    "SELECT * FROM equipment
                     ORDER BY equipment_id FOR UPDATE"
                )->fetch_all(MYSQLI_ASSOC);

                $quantities = $_POST['qty'] ?? [];
                $chosen = [];
                $cost = 0;

                if (!is_array($quantities)) {
                    throw new InvalidArgumentException(
                        'Invalid equipment selection.'
                    );
                }

                foreach ($stock as $item) {
                    $id = (int)$item['equipment_id'];
                    $raw = $quantities[$id] ?? '0';

                    if (!is_string($raw) || !ctype_digit($raw)) {
                        throw new InvalidArgumentException(
                            'Equipment quantities must be whole numbers.'
                        );
                    }

                    $quantity = (int)$raw;

                   $availableCheck = $db->prepare(
    "SELECT COUNT(*) AS available_quantity
     FROM equipment_unit
     WHERE equipment_id = ?
       AND status = 'Available'"
);

$availableCheck->bind_param('i', $id);
$availableCheck->execute();

$availableRow = $availableCheck->get_result()->fetch_assoc();
$availableQuantity = (int) $availableRow['available_quantity'];

if ($quantity > $availableQuantity) {
    throw new InvalidArgumentException(
        'Only ' . $availableQuantity .
        ' unit(s) of ' . $item['equipment_name'] .
        ' are currently Available.'
    );
}

                    if ($quantity > 0) {
                        $chosen[$id] = $quantity;
                        $cost += $quantity * (float)$item['rate'];
                    }
                }

                if (!$chosen) {
                    throw new InvalidArgumentException(
                        'Select at least one piece of equipment.'
                    );
                }

                $start = $startDate->format('Y-m-d H:i:s');
$end = $endDate->format('Y-m-d H:i:s');

$reservedSchedules = booking_schedule_rows($db, true);

$scheduleProblem = booking_schedule_problem(
    $reservedSchedules,
    $startDate,
    $endDate
);

if ($scheduleProblem !== '') {
    throw new InvalidArgumentException($scheduleProblem);
}


                $savedType = $type === 'Other' ? $otherType : $type;

                // Store the map link with notes; no new address columns needed.
                $savedNotes = "Google Maps location: " . $mapLink;

                if ($notes !== '') {
                    $savedNotes .= "\n\nCustomer notes: " . $notes;
                }

                $customerId = (int)$_SESSION['user_id'];

               $save = $db->prepare(
    "INSERT INTO booking
     (
         customer_id, event_name, event_type,
         start_datetime, end_datetime, venue,
         guest_count, notes, estimated_cost, package_type
     )
     VALUES (?, ?, ?, ?, ?, ?, NULL, ?, NULL, ?)"
);

$save->bind_param(
    'isssssss',
    $customerId,
    $name,
    $savedType,
    $start,
    $end,
    $venue,
    $savedNotes,
    $packageType
);

$save->execute();

                $bookingId = $db->insert_id;

                foreach ($chosen as $equipmentId => $quantity) {
                    $saveItem = $db->prepare(
                        "INSERT INTO booking_item
                         (booking_id, equipment_id, quantity)
                         VALUES (?, ?, ?)"
                    );
                    $saveItem->bind_param(
                        'iii',
                        $bookingId,
                        $equipmentId,
                        $quantity
                    );
                    $saveItem->execute();
                }

                notify(
    $db,
    $customerId,
    "Booking #$bookingId submitted: $packageType Package. " .
    "Your equipment request and quotation are awaiting review."
);

                notify_role(
                    $db,
                    'Owner',
                    "New booking request #$bookingId: $name"
                );

                notify_role(
                    $db,
                    'Corporate Secretary',
                    "New booking request #$bookingId: $name"
                );

                $db->commit();
                $transactionStarted = false;

                $_SESSION['booking_csrf'] = bin2hex(random_bytes(32));

                $success = true;
               $msg = "Booking #$bookingId submitted! " .
       "$packageType Package selected. " .
       "Scenium will review your requested equipment " .
       "and confirm the quotation.";
            } catch (InvalidArgumentException $error) {
                if ($transactionStarted) {
                    $db->rollback();
                }

                $msg = $error->getMessage();
            } catch (Throwable $error) {
                if ($transactionStarted) {
                    $db->rollback();
                }

                error_log('Scenium booking: ' . $error->getMessage());
                $msg = 'Unable to save the booking. Please try again.';
            }
        }
    }
}
?>

<section class="booking-page">
  <header class="booking-title">
    <span class="owner-label">PLAN YOUR CELEBRATION</span>
    <h1>Book an Event</h1>
    <p>Tell us about your event and the equipment you need.</p>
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

  <?php if ($success): ?>

    <p><a href="my_bookings.php">View My Bookings →</a></p>
    <p><a href="book.php">Create Another Booking</a></p>

  <?php else: ?>

    <form method="post" class="booking-form">
      <input
        type="hidden"
        name="csrf"
        value="<?= e($_SESSION['booking_csrf']) ?>"
      >

      <fieldset class="booking-section">
        <legend>Event Details</legend>

        <div class="booking-field">
          <label for="event-name">Event Name</label>
          <input
            id="event-name"
            name="event_name"
            maxlength="150"
            value="<?= e(booking_value('event_name')) ?>"
            placeholder="Example: Maria’s 18th Birthday"
            required
          >
        </div>

        <div class="booking-field">
          <label for="event-type">Event Type</label>
          <select id="event-type" name="event_type" required>
            <option value="">Select a celebration</option>

            <?php foreach ($eventTypes as $option): ?>
              <option
                value="<?= e($option) ?>"
                <?= booking_value('event_type') === $option
                    ? 'selected' : '' ?>
              >
                <?= e($option) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="booking-field">
          <label for="other-type">
            If Other, Specify Event Type
          </label>
          <input
            id="other-type"
            name="other_event_type"
            maxlength="60"
            value="<?= e(booking_value('other_event_type')) ?>"
            placeholder="Complete only if you selected Other"
          >
        </div>
      </fieldset>

      <?php
$calendarMinimum = (
    new DateTimeImmutable(
        'today +7 days',
        new DateTimeZone('Asia/Manila')
    )
)->format('Y-m-d');

$calendarSchedules = booking_schedule_rows($db);
?>

<fieldset
  class="booking-section"
  id="booking-schedule-section"
>
  <legend>Event Schedule</legend>

  <p class="booking-help">
    Requests must be submitted at least seven calendar days
    before the event. Times use Philippine time.
  </p>

  <p class="booking-help schedule-reminder">
    <strong>Maximum of two events per day.</strong>
    Pending and approved bookings reserve a schedule.
    A second event is allowed only when its time does not
    overlap an existing event.
  </p>

  <?php foreach (
      ['start' => 'Start', 'end' => 'End'] as $key => $label
  ): ?>
    <h3><?= e($label) ?> Date and Time</h3>

    <div class="booking-calendar-grid">
      <div class="booking-field">
        <label for="<?= e($key) ?>-date">
          <?= e($label) ?> Date
        </label>

        <input
          id="<?= e($key) ?>-date"
          type="date"
          name="<?= e($key) ?>_date"
          min="<?= e($calendarMinimum) ?>"
          value="<?= e(booking_value($key . '_date')) ?>"
          required
        >

        <small id="<?= e($key) ?>-date-label"></small>
      </div>

      <div class="booking-field">
        <label for="<?= e($key) ?>-time">
          <?= e($label) ?> Time
        </label>

        <input
          id="<?= e($key) ?>-time"
          type="time"
          name="<?= e($key) ?>_time"
          value="<?= e(booking_value($key . '_time')) ?>"
          required
        >
      </div>
    </div>
  <?php endforeach; ?>

  <div
    id="booking-schedule-message"
    class="schedule-message"
    role="status"
    aria-live="polite"
  >
    Choose your event dates to check the reserved schedules.
  </div>

  <ul id="booking-reserved-times"></ul>

  <small class="booking-help">
    Availability is checked again when you submit your request.
  </small>
</fieldset>

<script type="application/json" id="booking-reserved-data">
<?= json_encode(
    $calendarSchedules,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_THROW_ON_ERROR
) ?>
</script>

      <fieldset class="booking-section">
        <legend>Venue Location</legend>

        <?php
        $addressFields = [
            'venue_name' => ['Venue Name', 'Example: Celebration Hall'],
            'street' => ['Building / House Number and Street', 'Complete street address'],
            'barangay' => ['Barangay', 'Barangay name'],
            'city' => ['City / Municipality', 'City or municipality'],
            'province' => ['Province / Region', 'Example: Metro Manila']
        ];
        ?>

        <?php foreach ($addressFields as $field => $details): ?>
          <div class="booking-field">
            <label for="<?= e($field) ?>"><?= e($details[0]) ?></label>
            <input
              id="<?= e($field) ?>"
              name="<?= e($field) ?>"
              maxlength="100"
              value="<?= e(booking_value($field)) ?>"
              placeholder="<?= e($details[1]) ?>"
              required
            >
          </div>
        <?php endforeach; ?>

        <div class="booking-field">
          <label for="map-link">Google Maps Venue Link</label>
          <input
            id="map-link"
            type="url"
            name="map_link"
            maxlength="2000"
            value="<?= e(booking_value('map_link')) ?>"
            placeholder="https://maps.app.goo.gl/..."
            aria-describedby="map-help"
            required
          >
          <small id="map-help">
            Search for your venue in Google Maps, select Share,
            then copy its link. Make sure the pin matches your address.
          </small>
        </div>

        <a
          href="https://www.google.com/maps"
          target="_blank"
          rel="noopener noreferrer"
        >Open Google Maps ↗</a>
      </fieldset>

      <fieldset class="booking-section booking-package-section">
  <legend>Choose Your Package</legend>

  <p class="booking-help">
    Select the setup that suits your event, then choose your
    requested equipment below.
  </p>

  <div class="booking-package-options">

    <label class="booking-package-option">
      <input
        type="radio"
        name="package_type"
        value="Basic"
        required
        <?= booking_value('package_type') === 'Basic'
            ? 'checked' : '' ?>
      >

      <span class="booking-package-content">
        <span class="booking-package-tag">FOR SMALL PARTIES</span>

        <strong class="booking-package-name">
          Basic Package
        </strong>

        <span class="booking-package-price">
          ₱15,000–₱25,000
          <small>per rental day</small>
        </span>

        <span class="booking-package-description">
          A smaller setup based on your party’s equipment needs.
          Scenium will confirm the included equipment, quantities,
          and exact daily package price.
        </span>

        <span class="booking-package-note">
          Each additional rental day is charged again.
          The displayed range is not a confirmed quotation.
        </span>

        <span class="booking-package-select">
          Select Basic Package
        </span>
      </span>
    </label>

    <label class="booking-package-option">
      <input
        type="radio"
        name="package_type"
        value="Customized"
        required
        <?= booking_value('package_type') === 'Customized'
            ? 'checked' : '' ?>
      >

      <span class="booking-package-content">
        <span class="booking-package-tag">TAILORED TO YOUR EVENT</span>

        <strong class="booking-package-name">
          Customized Package
        </strong>

        <span class="booking-package-price">
          Custom pricing
          <small>equipment × quantity × rental days</small>
        </span>

        <span class="booking-package-description">
          Choose the equipment and quantities your event needs.
          The quotation will account for each item’s daily rate
          and the rental duration.
        </span>

        <span class="booking-package-note">
          Equipment is subject to availability.
          Scenium will confirm your quotation after reviewing
          the request.
        </span>

        <span class="booking-package-select">
          Select Customized Package
        </span>
      </span>
    </label>

  </div>
</fieldset>

      <?php
$equipmentGroups = [
    'Audio Systems' => [],
    'Backline Systems' => [],
    'Communication Systems' => [],
    'Lighting Systems' => [],
    'LED Wall Systems' => [],
    'Trusses Systems' => [],
    'Video Systems' => []
];

/* Accept common category names already used in the database. */
$categoryAliases = [
    'audio' => 'Audio Systems',
    'audio system' => 'Audio Systems',
    'audio systems' => 'Audio Systems',
    'sound' => 'Audio Systems',
    'sound equipment' => 'Audio Systems',

    'backline' => 'Backline Systems',
    'backline system' => 'Backline Systems',
    'backline systems' => 'Backline Systems',

    'communication' => 'Communication Systems',
    'communication system' => 'Communication Systems',
    'communication systems' => 'Communication Systems',

    'light' => 'Lighting Systems',
    'lights' => 'Lighting Systems',
    'lighting' => 'Lighting Systems',
    'lights system' => 'Lighting Systems',
    'lighting system' => 'Lighting Systems',
    'lighting systems' => 'Lighting Systems',

    'led wall' => 'LED Wall Systems',
    'led wall system' => 'LED Wall Systems',
    'led wall systems' => 'LED Wall Systems',

    'truss' => 'Trusses Systems',
    'trusses' => 'Trusses Systems',
    'truss system' => 'Trusses Systems',
    'trusses system' => 'Trusses Systems',
    'trusses systems' => 'Trusses Systems',

    'video' => 'Video Systems',
    'video system' => 'Video Systems',
    'video systems' => 'Video Systems'
];

/* Categorize the four existing entries if their category is missing. */
$existingItemCategories = [
    'led par light' => 'Lighting Systems',
    'moving head' => 'Lighting Systems',
    'line array speaker' => 'Audio Systems',
    'wireless mic' => 'Audio Systems'
];

foreach ($items as $equipmentItem) {
    $categoryKey = strtolower(trim(
        (string)($equipmentItem['category'] ?? '')
    ));

    $nameKey = strtolower(trim(
        (string)$equipmentItem['equipment_name']
    ));

    $groupName = $categoryAliases[$categoryKey]
        ?? $existingItemCategories[$nameKey]
        ?? 'Other Equipment';

    if (!isset($equipmentGroups[$groupName])) {
        $equipmentGroups[$groupName] = [];
    }

    $equipmentGroups[$groupName][] = $equipmentItem;
}

$postedQuantities = $_POST['qty'] ?? [];
if (!is_array($postedQuantities)) {
    $postedQuantities = [];
}

$companyBrands = [
    'JBL', 'Shure', 'Dicolor', 'DBTech', 'Claypaky',
    'Lightsky', 'RMB', 'VMB', 'Prolift', 'Prolite'
];
?>

<fieldset class="booking-section equipment-catalog">
  <legend>Requested Equipment</legend>

  <p class="booking-help">
    Open a category to view its listed equipment.
    Enter your requested quantities and leave unused items at zero.
    For Basic Package requests, Scenium will confirm the setup
    and package quotation.
  </p>

  <p class="booking-help">
    Available-now counts reflect current warehouse condition.
    Your schedule and stock are checked again on submission.
    Categories without listed items are not yet selectable.
  </p>

  <div class="equipment-category-list">
    <?php foreach ($equipmentGroups as $groupName => $groupItems): ?>
      <details
        class="equipment-category"
        <?= $groupItems ? 'open' : '' ?>
      >
        <summary>
          <span><?= e($groupName) ?></span>
          <small>
            <?= count($groupItems) ?>
            listed equipment type(s)
          </small>
        </summary>

        <div class="equipment-category-body">
          <?php if ($groupName === 'LED Wall Systems'): ?>
            <p class="equipment-category-note">
              LED walls are the event’s big screens.
              Panel quantities and included accessories vary by set
              and will be confirmed in the quotation.
            </p>
          <?php endif; ?>

          <?php if (!$groupItems): ?>
            <p class="equipment-category-empty">
              Equipment details available upon request.
              Individual items have not yet been added to the catalog.
            </p>
          <?php else: ?>
            <div class="booking-equipment-grid">
              <?php foreach ($groupItems as $item): ?>
                <?php
                $equipmentId = (int)$item['equipment_id'];
                $availableNow = max(0, (int)$item['total_quantity']);

                $quantity = $postedQuantities[$equipmentId] ?? '0';
                if (!is_string($quantity) || !ctype_digit($quantity)) {
                    $quantity = '0';
                }

                $hasRate = $item['rate'] !== null
                    && (float)$item['rate'] > 0;
                ?>

                <div class="booking-equipment">
                  <label for="equipment-<?= $equipmentId ?>">
                    <?= e($item['equipment_name']) ?> — Quantity
                  </label>

                  <?php if (!empty($item['brand'])): ?>
  <small>Brand: <?= e($item['brand']) ?></small>
<?php endif; ?>

                  <small>
                    <?php if ($hasRate): ?>
                      Listed rate:
                      PHP <?= number_format((float)$item['rate'], 2) ?>
                    <?php else: ?>
                      Price upon quotation
                    <?php endif; ?>
                  </small>

                  <small>
                    Available now: <?= $availableNow ?>
                    <?= $availableNow === 0
                        ? '— Currently unavailable' : '' ?>
                  </small>

                  <input
                    id="equipment-<?= $equipmentId ?>"
                    type="number"
                    name="qty[<?= $equipmentId ?>]"
                    min="0"
                    max="<?= $availableNow ?>"
                    step="1"
                    value="<?= e($quantity) ?>"
                    aria-label="<?= e(
                        $item['equipment_name'] . ' quantity'
                    ) ?>"
                    required
                  >
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </details>
    <?php endforeach; ?>
  </div>

  <div class="booking-catalog-brands">
    <h3>Our equipment brands</h3>
    <p>
      Specific brands and models depend on the equipment selected
      and will be confirmed with your setup.
    </p>

    <ul>
      <?php foreach ($companyBrands as $brand): ?>
        <li><?= e($brand) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
</fieldset>

      <div class="booking-field">
        <label for="booking-notes">Additional Notes — Optional</label>
        <textarea
          id="booking-notes"
          name="notes"
          maxlength="2000"
          placeholder="Access instructions or other event details"
        ><?= e(booking_value('notes')) ?></textarea>
      </div>

      <button type="submit" class="booking-submit">
        Submit Booking Request
      </button>
    </form>
  <?php endif; ?>
</section>

<script src="/scenium/script.js?v=7" defer></script>
<script src="/scenium/booking-calendar.js?v=1" defer></script>