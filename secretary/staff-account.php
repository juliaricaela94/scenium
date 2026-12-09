<?php
require __DIR__ . '/../config.php';
require_role('Corporate Secretary');

header('Cache-Control: no-store');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function staff_input($key)
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function load_staff_account($db, $id)
{
    $stmt = $db->prepare(
        "SELECT
             u.user_id,
             u.fname,
             u.lname,
             u.email,
             u.role,
             u.account_status,
             e.contact_number,
             e.position,
             e.resume_summary,
             e.availability_status
         FROM `user` u
         JOIN employee e ON e.user_id = u.user_id
         WHERE u.user_id = ?
           AND u.role IN ('Event Staff', 'Maintenance Staff')
         LIMIT 1"
    );

    $stmt->bind_param('i', $id);
    $stmt->execute();

    return $stmt->get_result()->fetch_assoc();
}

$id = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$id) {
    http_response_code(400);
    echo '<p>Invalid staff account.</p>';
    echo '<p><a href="employees.php">Back to Manage Staff</a></p>';
    exit;
}

$staff = load_staff_account($db, $id);

if (!$staff) {
    http_response_code(404);
    echo '<p>Staff account not found.</p>';
    echo '<p><a href="employees.php">Back to Manage Staff</a></p>';
    exit;
}

if (empty($_SESSION['staff_manage_csrf'])) {
    $_SESSION['staff_manage_csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$temporaryPassword = null;

// Show a successful action's result once after redirect.
$flash = $_SESSION['staff_manage_flash'] ?? null;
unset($_SESSION['staff_manage_flash']);

if (
    is_array($flash) &&
    (int) ($flash['user_id'] ?? 0) === (int) $id
) {
    $message = $flash['message'] ?? '';
    $temporaryPassword = $flash['password'] ?? null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = staff_input('csrf');
    $action = staff_input('action');

    if (!hash_equals($_SESSION['staff_manage_csrf'], $csrf)) {
        $message = 'Your form expired. Refresh the page and try again.';
    } else {
        $transactionStarted = false;

        try {
            $db->begin_transaction();
            $transactionStarted = true;

            // Lock and recheck the target account before changing it.
            $lock = $db->prepare(
                "SELECT role, account_status
                 FROM `user`
                 WHERE user_id = ?
                 FOR UPDATE"
            );

            $lock->bind_param('i', $id);
            $lock->execute();

            $target = $lock->get_result()->fetch_assoc();

            if (
                !$target ||
                !in_array(
                    $target['role'],
                    ['Event Staff', 'Maintenance Staff'],
                    true
                )
            ) {
                throw new RuntimeException(
                    'This account is not a staff account.'
                );
            }

            $resultMessage = '';
            $newTemporaryPassword = null;

            if ($action === 'edit') {
                $first = staff_input('fname');
                $last = staff_input('lname');
                $contact = staff_input('contact');
                $position = staff_input('position');
                $resume = staff_input('resume');

                if (
                    $first === '' ||
                    $last === '' ||
                    $contact === '' ||
                    $resume === ''
                ) {
                    throw new RuntimeException(
                        'Complete all staff information fields.'
                    );
                }

                if (
                    strlen($first) > 100 ||
                    strlen($last) > 100
                ) {
                    throw new RuntimeException(
                        'First and last names must each be within 100 bytes.'
                    );
                }

                if (!preg_match('/^(09[0-9]{9}|\+639[0-9]{9})$/', $contact)) {
                    throw new RuntimeException(
                        'Use a mobile number such as 09123456789 or +639123456789.'
                    );
                }

                if (!in_array($position, ['Event', 'Maintenance'], true)) {
                    throw new RuntimeException('Select a valid staff type.');
                }

                if (strlen($resume) > 10000) {
                    throw new RuntimeException(
                        'Please shorten the résumé details.'
                    );
                }

                $role = $position === 'Event'
                    ? 'Event Staff'
                    : 'Maintenance Staff';

                $updateUser = $db->prepare(
                    "UPDATE `user`
                     SET fname = ?, lname = ?, mobile = ?, role = ?
                     WHERE user_id = ?"
                );

                $updateUser->bind_param(
                    'ssssi',
                    $first,
                    $last,
                    $contact,
                    $role,
                    $id
                );

                $updateUser->execute();

                $updateEmployee = $db->prepare(
                    "UPDATE employee
                     SET contact_number = ?,
                         position = ?,
                         resume_summary = ?
                     WHERE user_id = ?"
                );

                $updateEmployee->bind_param(
                    'sssi',
                    $contact,
                    $position,
                    $resume,
                    $id
                );

                $updateEmployee->execute();

                $resultMessage =
                    'Staff information updated. The login email stays the same.';

                notify(
                    $db,
                    $id,
                    'The Corporate Secretary updated your staff information.'
                );
            } elseif ($action === 'reset_password') {
                if ($target['account_status'] !== 'Active') {
                    throw new RuntimeException(
                        'Reactivate this account before resetting its password.'
                    );
                }

                if (staff_input('confirm_action') !== 'yes') {
                    throw new RuntimeException(
                        'Tick the confirmation box before resetting the password.'
                    );
                }

                $newTemporaryPassword = bin2hex(random_bytes(8));
                $hash = password_hash(
                    $newTemporaryPassword,
                    PASSWORD_DEFAULT
                );

                $reset = $db->prepare(
                    "UPDATE `user`
                     SET password = ?
                     WHERE user_id = ?"
                );

                $reset->bind_param('si', $hash, $id);
                $reset->execute();

                $resultMessage =
                    'Password reset. Copy the temporary password below before leaving this page.';

                notify(
                    $db,
                    $id,
                    'The Corporate Secretary reset your password. Contact them for your temporary password.'
                );
            } elseif ($action === 'deactivate') {
                if (staff_input('confirm_action') !== 'yes') {
                    throw new RuntimeException(
                        'Tick the confirmation box before deactivating the account.'
                    );
                }

                $deactivate = $db->prepare(
                    "UPDATE `user`
                     SET account_status = 'Inactive'
                     WHERE user_id = ?"
                );

                $deactivate->bind_param('i', $id);
                $deactivate->execute();

                $resultMessage =
                    'Account deactivated. Staff records have been preserved.';
            } elseif ($action === 'reactivate') {
                if ($target['account_status'] !== 'Inactive') {
                    throw new RuntimeException(
                        'Only an inactive account can be reactivated here.'
                    );
                }

                $reactivate = $db->prepare(
                    "UPDATE `user`
                     SET account_status = 'Active'
                     WHERE user_id = ?"
                );

                $reactivate->bind_param('i', $id);
                $reactivate->execute();

                $resultMessage = 'Staff account reactivated.';
            } else {
                throw new RuntimeException('Invalid action.');
            }

            $db->commit();
            $transactionStarted = false;

            $_SESSION['staff_manage_csrf'] =
                bin2hex(random_bytes(32));

            $_SESSION['staff_manage_flash'] = [
                'user_id' => $id,
                'message' => $resultMessage,
                'password' => $newTemporaryPassword
            ];

            header(
                'Location: staff-account.php?id=' . (int) $id,
                true,
                303
            );
            exit;
        } catch (Throwable $error) {
            if ($transactionStarted) {
                $db->rollback();
            }

            if (
                $error instanceof RuntimeException &&
                !($error instanceof mysqli_sql_exception)
            ) {
                $message = $error->getMessage();
            } else {
                error_log(
                    'Staff account management: ' . $error->getMessage()
                );

                $message =
                    'Unable to save the change. Please try again.';
            }
        }
    }

    $staff = load_staff_account($db, $id);
}

$csrf = $_SESSION['staff_manage_csrf'];
?>

<section class="staff-account-page">

  <h1>Manage Staff Account</h1>

  <p>
    <a class="back-dashboard" href="employees.php">
      Back to Manage Staff
    </a>
  </p>

  <p>
    <strong>Login email:</strong>
    <?= e($staff['email']) ?>
  </p>

  <p>
    <strong>Account status:</strong>
    <?= e($staff['account_status']) ?>
  </p>

  <?php if ($message !== ''): ?>
    <div class="booking-message" role="status">
      <?= e($message) ?>
    </div>
  <?php endif; ?>

  <?php if ($temporaryPassword !== null): ?>
    <div class="staff-password-result">
      <strong>New temporary password</strong>

      <code><?= e($temporaryPassword) ?></code>

      <p>
        Copy this and give it directly to the staff member.
        It will not be displayed again after refreshing or leaving.
      </p>
    </div>
  <?php endif; ?>

  <section class="staff-management-panel">
    <h2>Edit Staff Information</h2>

    <form method="post">
      <input
        type="hidden"
        name="csrf"
        value="<?= e($csrf) ?>"
      >

      <input type="hidden" name="action" value="edit">

      <div class="booking-field">
        <label for="staff-first">First Name</label>
        <input
          id="staff-first"
          name="fname"
          maxlength="100"
          value="<?= e($staff['fname']) ?>"
          required
        >
      </div>

      <div class="booking-field">
        <label for="staff-last">Last Name</label>
        <input
          id="staff-last"
          name="lname"
          maxlength="100"
          value="<?= e($staff['lname']) ?>"
          required
        >
      </div>

      <div class="booking-field">
        <label for="staff-contact">Mobile Number</label>
        <input
          id="staff-contact"
          type="tel"
          name="contact"
          maxlength="13"
          placeholder="09123456789"
          value="<?= e($staff['contact_number']) ?>"
          required
        >
      </div>

      <div class="booking-field">
        <label for="staff-type">Staff Type</label>
        <select id="staff-type" name="position" required>
          <option
            value="Event"
            <?= $staff['position'] === 'Event' ? 'selected' : '' ?>
          >
            Event Staff
          </option>

          <option
            value="Maintenance"
            <?= $staff['position'] === 'Maintenance' ? 'selected' : '' ?>
          >
            Maintenance Staff
          </option>
        </select>
      </div>

      <div class="booking-field">
        <label for="staff-resume">Résumé Details</label>
        <textarea
          id="staff-resume"
          name="resume"
          rows="5"
          required
        ><?= e($staff['resume_summary']) ?></textarea>
      </div>

      <button type="submit">Save Changes</button>
    </form>
  </section>

  <?php if ($staff['account_status'] === 'Active'): ?>

    <section class="staff-management-panel">
      <h2>Reset Password</h2>

      <p>
        Generate a new temporary password.
        The previous password will no longer work for login.
      </p>

      <form method="post">
        <input
          type="hidden"
          name="csrf"
          value="<?= e($csrf) ?>"
        >

        <input
          type="hidden"
          name="action"
          value="reset_password"
        >

        <label class="staff-confirm">
          <input
            type="checkbox"
            name="confirm_action"
            value="yes"
            required
          >
          <span>I confirm that this password should be reset.</span>
        </label>

        <button type="submit">Generate Temporary Password</button>
      </form>
    </section>

    <section class="staff-management-panel">
      <h2>Deactivate Account</h2>

      <p>
        Block access when this staff member leaves the company.
        Their existing records will remain.
      </p>

      <form method="post">
        <input
          type="hidden"
          name="csrf"
          value="<?= e($csrf) ?>"
        >

        <input type="hidden" name="action" value="deactivate">

        <label class="staff-confirm">
          <input
            type="checkbox"
            name="confirm_action"
            value="yes"
            required
          >
          <span>I confirm that this account should be deactivated.</span>
        </label>

        <button type="submit">Deactivate Account</button>
      </form>
    </section>

  <?php elseif ($staff['account_status'] === 'Inactive'): ?>

    <section class="staff-management-panel">
      <h2>Reactivate Account</h2>

      <p>Restore access if this staff member returns.</p>

      <form method="post">
        <input
          type="hidden"
          name="csrf"
          value="<?= e($csrf) ?>"
        >

        <input type="hidden" name="action" value="reactivate">

        <button type="submit">Reactivate Account</button>
      </form>
    </section>

  <?php endif; ?>

</section>

<script src="/scenium/script.js?v=12" defer></script>