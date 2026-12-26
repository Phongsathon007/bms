<?php
require_once __DIR__ . '/db.php';

// อายุ session แบบ sliding: 12 ชั่วโมงนับจากกิจกรรมล่าสุด และแจ้งเตือนล่วงหน้า 2 ชั่วโมง
const SESSION_LIFETIME    = 12 * 60 * 60; // 43200 วินาที
const SESSION_WARN_BEFORE = 2 * 60 * 60;  // 7200 วินาที

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', (string)SESSION_LIFETIME);
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $https,
    ]);
    session_start();
}

/** ผู้ใช้ที่ล็อกอินอยู่ (null ถ้ายังไม่ล็อกอิน) */
function current_user(): ?array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache ?: null;
    }
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $row = one(
        'SELECT u.user_id, u.username, u.role, u.teacher_id,
                t.prefix, t.teacher_name, t.dept_id, t.hire_date,
                d.dept_name
           FROM TBUsers u
           LEFT JOIN TBTeacher t    ON t.teacher_id = u.teacher_id
           LEFT JOIN TBDepartment d ON d.dept_id    = t.dept_id
          WHERE u.user_id = ?',
        [$_SESSION['user_id']]
    );
    $cache = $row ?: false;
    return $row ?: null;
}

/** บังคับให้ล็อกอินก่อนใช้หน้า */
function require_login(): array
{
    $u = current_user();
    if (!$u) {
        if (!empty($GLOBALS['__session_expired'])) {
            redirect_from_root('login.php?expired=1');
        }
        redirect_from_root('login.php');
    }
    // ทุก request ที่ล็อกอินอยู่ถือเป็นกิจกรรม → ต่ออายุแบบ sliding 12 ชม. จากตอนนี้
    $_SESSION['last_activity'] = time();
    return $u;
}

/** ล้าง session และลบ cookie (ใช้ตอน logout) */
function destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'],
        ]);
    }
    session_destroy();
}

function is_manager(array $u): bool
{
    return in_array($u['role'], ['DEPT_HEAD', 'CURRICULUM_OFFICER', 'DIRECTOR', 'ADMIN'], true);
}

/**
 * สิทธิ์เปิดดู/พิมพ์รายงาน:
 * - เจ้าของรายงาน (teacher_id ตรงกัน)
 * - ADMIN / CURRICULUM_OFFICER / DIRECTOR ดูได้ทุกกลุ่มสาระ
 * - DEPT_HEAD ดูได้เฉพาะรายงานของครูในกลุ่มสาระของตน
 */
function can_access_report(array $user, array $report): bool
{
    if (!empty($user['teacher_id'])
        && trim((string)$user['teacher_id']) === trim((string)($report['teacher_id'] ?? ''))) {
        return true;
    }
    if (in_array($user['role'], ['ADMIN', 'CURRICULUM_OFFICER', 'DIRECTOR'], true)) {
        return true;
    }
    if ($user['role'] === 'DEPT_HEAD') {
        return !empty($user['dept_id'])
            && trim((string)$user['dept_id']) === trim((string)($report['dept_id'] ?? ''));
    }
    return false;
}

/** รายงานนี้เป็นของครูที่ผูกกับบัญชีผู้ใช้คนนี้หรือไม่ */
function is_own_report(array $user, array $report): bool
{
    return !empty($user['teacher_id'])
        && trim((string)$user['teacher_id']) === trim((string)($report['teacher_id'] ?? ''));
}

function role_label(string $role): string
{
    return [
        'TEACHER'            => 'ครู',
        'DEPT_HEAD'          => 'ประธานกลุ่มสาระการเรียนรู้',
        'CURRICULUM_OFFICER' => 'เจ้าหน้าที่งานหลักสูตร',
        'DIRECTOR'           => 'ผู้บริหาร',
        'ADMIN'              => 'ผู้ดูแลระบบ',
    ][$role] ?? $role;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function check_csrf(): void
{
    $expected = (string)($_SESSION['csrf'] ?? '');
    $given    = (string)($_POST['csrf'] ?? '');
    if ($expected === '' || !hash_equals($expected, $given)) {
        http_response_code(400);
        exit('คำขอไม่ถูกต้อง กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง');
    }
}

function flash(string $message, string $type = 'ok'): void
{
    $_SESSION['flash'][] = ['m' => $message, 't' => $type];
}

function flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

/**
 * redirect แบบอ้างอิงจากรากแอป (ใช้กับหน้าในโฟลเดอร์ย่อย เช่น /admin/)
 * $GLOBALS['__base_path'] = '../' ถูกตั้งโดย require_admin()
 */
function redirect_from_root(string $to): void
{
    redirect(($GLOBALS['__base_path'] ?? '') . $to);
}

/**
 * บังคับให้เป็นผู้ดูแลระบบ (ADMIN) เท่านั้น - ใช้กับทุกหน้าในโฟลเดอร์ admin/
 * ตั้ง base path ให้ redirect จาก auth ทำงานถูกต้องเมื่ออยู่ลึกหนึ่งชั้น
 */
function require_admin(): array
{
    $GLOBALS['__base_path'] = '../';
    $u = require_login();
    if (($u['role'] ?? '') !== 'ADMIN') {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        exit('<!DOCTYPE html><html lang="th"><head><meta charset="utf-8"><title>403 Forbidden</title></head>'
            . '<body style="font-family:Tahoma,sans-serif;padding:2rem"><h1>403 Forbidden</h1>'
            . '<p>หน้านี้สำหรับผู้ดูแลระบบ (ADMIN) เท่านั้น</p>'
            . '<p><a href="../dashboard.php">กลับหน้าหลัก</a></p></body></html>');
    }
    return $u;
}

// ตรวจหมดอายุ session (sliding) ทุก request: ถ้า inactivity เกิน 12 ชม. ให้ล้างสิทธิ์ทันที
if (!empty($_SESSION['user_id']) && isset($_SESSION['last_activity'])
    && (time() - (int)$_SESSION['last_activity']) > SESSION_LIFETIME) {
    $_SESSION = [];
    session_regenerate_id(true);
    $GLOBALS['__session_expired'] = true;
}
