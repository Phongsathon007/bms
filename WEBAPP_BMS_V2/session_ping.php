<?php
require_once __DIR__ . '/inc/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

/** ตอบกลับแบบ JSON แล้วจบ */
function ping_response(int $code, array $body): void
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($_SESSION['user_id'])) {
    ping_response(401, ['ok' => false, 'expired' => true]);
}

// ตรวจ CSRF จาก header X-CSRF-Token (หรือช่อง csrf ใน POST)
$expected = (string)($_SESSION['csrf'] ?? '');
$given    = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? ''));
if ($expected === '' || !hash_equals($expected, $given)) {
    ping_response(400, ['ok' => false, 'error' => 'csrf']);
}

$u = current_user();
if (!$u) {
    ping_response(401, ['ok' => false, 'expired' => true]);
}

// ต่ออายุแบบ sliding: นับ activity ล่าสุดเป็น sekarang
$now = time();
$_SESSION['last_activity'] = $now;

// ต่ออายุคุกกี้ในเบราว์เซอร์ให้ครบ 12 ชม. จากตอนนี้ด้วย
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), session_id(), [
        'expires'  => $now + SESSION_LIFETIME,
        'path'     => $p['path'],
        'domain'   => $p['domain'],
        'secure'   => $p['secure'],
        'httponly' => $p['httponly'],
        'samesite' => $p['samesite'],
    ]);
}

$expiresAt = $now + SESSION_LIFETIME;
ping_response(200, [
    'ok'          => true,
    'server_time' => $now,
    'expires_at'  => $expiresAt,
    'warn_at'     => $expiresAt - SESSION_WARN_BEFORE,
]);
