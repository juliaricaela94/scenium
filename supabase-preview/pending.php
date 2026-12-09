<?php
require __DIR__ . '/config.php';
require_role('Corporate Secretary');
$features = [
    'employees' => 'Manage Employees', 'customers' => 'Customer Records',
    'bookings' => 'Manage Bookings', 'notifications' => 'Notifications',
    'assignments' => 'Event Staff Assignments', 'attendance' => 'Event Staff Attendance',
    'payments' => 'Quotations and Payments'
];
$key = is_string($_GET['feature'] ?? null) ? $_GET['feature'] : '';
$title = $features[$key] ?? 'This module';
?>
<section>
    <span class="owner-label">SUPABASE PREVIEW</span>
    <h1><?= e($title) ?></h1>
    <p>This module has not been converted yet. The working MySQL website is unchanged.</p>
    <a class="back-dashboard" href="<?= e(PREVIEW_BASE) ?>/secretary/dashboard.php">Back to Secretary Dashboard</a>
</section>
