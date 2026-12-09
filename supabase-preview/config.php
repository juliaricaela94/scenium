<?php
declare(strict_types=1);
// Isolated LOCAL migration preview. This file does not replace /scenium/config.php.
ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)) {
    http_response_code(403);
    exit('Open this migration preview using localhost on the XAMPP laptop.');
}
date_default_timezone_set('Asia/Manila');
const PREVIEW_BASE = '/scenium/supabase-preview';
session_name('SCENIUM_PG_PREVIEW');
ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'path' => PREVIEW_BASE . '/',
    'httponly' => true,
    'samesite' => 'Strict',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
]);
session_start();
function e($text): string {
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function preview_redirect(string $path): void {
    header('Location: ' . PREVIEW_BASE . $path, true, 303);
    exit;
}
function require_role(string $role): void {
    if (empty($_SESSION['user_id'])) {
        preview_redirect('/login.php');
    }
    if (($_SESSION['role'] ?? '') !== $role) {
        http_response_code(403);
        exit('Access denied. This preview requires a Corporate Secretary account.');
    }
}
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
try {
    if (!extension_loaded('pdo_pgsql')) {
        throw new RuntimeException('PostgreSQL driver unavailable');
    }
    $passwordFile = 'C:/xampp/scenium-private/database-password.txt';
    if (!is_readable($passwordFile)) {
        throw new RuntimeException('Password file unavailable');
    }
    $databasePassword = rtrim((string) file_get_contents($passwordFile), "\r\n");
    if ($databasePassword === '') {
        throw new RuntimeException('Password file empty');
    }
    $db = new PDO(
        'pgsql:host=aws-0-ap-northeast-1.pooler.supabase.com;port=5432;dbname=postgres;sslmode=require;connect_timeout=10',
        'postgres.pscztadgwfkomppbfmbs',
        $databasePassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
         PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
         PDO::ATTR_EMULATE_PREPARES => false]
    );
    unset($databasePassword);
    $db->exec("SET TIME ZONE 'Asia/Manila'");
    $db->exec("SET statement_timeout = '15s'");
    // A preview session may read data only. No persistent DB setting is changed.
    $db->exec('SET default_transaction_read_only = on');
    if (isset($_SESSION['user_id'])) {
        $check = $db->prepare('SELECT user_id, fname, role, account_status FROM scenium."user" WHERE user_id = ?');
        $check->execute([(int) $_SESSION['user_id']]);
        $account = $check->fetch();
        if (!$account || $account['account_status'] !== 'Active') {
            $_SESSION = [];
            session_regenerate_id(true);
            preview_redirect('/login.php');
        }
        $_SESSION['name'] = $account['fname'];
        $_SESSION['role'] = $account['role'];
    }
} catch (Throwable $error) {
    error_log('Scenium PG preview connection/account check failed; code=' . $error->getCode());
    http_response_code(503);
    exit('Could not read Supabase. Check the connection using /scenium/supabase-test.php, then refresh this page.');
}

ob_start(static function (string $html): string {
    $role = $_SESSION['role'] ?? '';
    $brandLink = PREVIEW_BASE . ($role === 'Corporate Secretary' ? '/secretary/dashboard.php' : '/login.php');
    $who = isset($_SESSION['user_id']) ? e($_SESSION['name']) . ' &middot; ' . e($role) : '';
    return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Scenium | Supabase Preview</title>'
        . '<link rel="stylesheet" href="/scenium/style.css?v=pg-preview-1">'
        . '<link rel="stylesheet" href="' . PREVIEW_BASE . '/preview.css?v=1">'
        . '</head><body class="pg-preview">'
        . '<header class="topbar"><a class="brand" href="' . e($brandLink) . '">SCENIUM <span>&#9835;</span></a>'
        . '<div class="tag">Sound &amp; Lights for every party</div>'
        . ($who !== '' ? '<div class="who">' . $who . '</div>' : '') . '</header>'
        . '<p class="preview-banner">Supabase preview — Secretary dashboard and calendar. Other modules are awaiting conversion.</p>'
        . '<main class="card">' . $html . '</main>'
        . '<footer>&copy; Scenium Sound &amp; Lights Rental</footer></body></html>';
});
