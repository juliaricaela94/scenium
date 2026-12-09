<?php
require __DIR__ . '/../config.php';

$staffDashboards = [
    'Event Staff' => '/scenium/event-staff/dashboard.php',
    'Maintenance Staff' => '/scenium/maintenance-staff/dashboard.php'
];

$role = $_SESSION['role'] ?? '';

if (
    isset($_SESSION['user_id']) &&
    isset($staffDashboards[$role])
) {
    header('Location: ' . $staffDashboards[$role]);
    exit;
}

header('Location: /scenium/login.php');
exit;