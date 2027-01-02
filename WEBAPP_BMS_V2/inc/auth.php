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

/** ครูคนนี้เป็นประธานกลุ่มสาระการเรียนรู้ / หัวหน้ากลุ่มงาน ตามข้อมูล TBDepartment หรือไม่ */
function teacher_is_dept_head(string $teacherId): bool
{
    static $cache = [];
    $teacherId = trim($teacherId);
    if ($teacherId === '') {
        return false;
    }
    if (!array_key_exists($teacherId, $cache)) {
        $cache[$teacherId] = (int)scalar(
            'SELECT COUNT(*) FROM TBDepartment WHERE dept_head_id = ?',
            [$teacherId]
        ) > 0;
    }
    return $cache[$teacherId];
}

/** ครูคนนี้เป็นเจ้าหน้าที่งานหลักสูตร (CURRICULUM_OFFICER) ตามข้อมูล TBUsers หรือไม่ */
function teacher_is_curriculum_officer(string $teacherId): bool
{
    static $cache = [];
    $teacherId = trim($teacherId);
    if ($teacherId === '') {
        return false;
    }
    if (!array_key_exists($teacherId, $cache)) {
        $cache[$teacherId] = (int)scalar(
            "SELECT COUNT(*) FROM TBUsers WHERE teacher_id = ? AND role = 'CURRICULUM_OFFICER'",
            [$teacherId]
        ) > 0;
    }
    return $cache[$teacherId];
}

/** ผู้ใช้คนนี้เป็นประธานกลุ่มสาระฯ (จากตำแหน่งใน TBDepartment) หรือไม่ */
function is_dept_head(array $u): bool
{
    return teacher_is_dept_head((string)($u['teacher_id'] ?? ''));
}

function is_manager(array $u): bool
{
    return in_array($u['role'], ['DEPT_HEAD', 'CURRICULUM_OFFICER', 'DIRECTOR', 'ADMIN'], true)
        || is_dept_head($u);
}

/**
 * สิทธิ์อนุมัติ/ส่งคืนรายงาน (ต้องอยู่ในสถานะ PENDING):
 * - รายงานของประธานกลุ่มสาระฯ / หัวหน้ากลุ่มงาน หรือเจ้าหน้าที่งานหลักสูตร -> เจ้าหน้าที่งานหลักสูตร (CURRICULUM_OFFICER) อนุมัติ (รวมถึงรายงานของตนเองได้)
 * - รายงานของครูทั่วไป -> ประธานกลุ่มสาระฯ ของกลุ่มสาระที่ครูกำลังสอน (DEPT_HEAD ตามตำแหน่ง, ห้ามอนุมัติตัวเอง)
 */
function can_approve_report(array $user, array $report): bool
{
    if ((string)($report['status'] ?? '') !== 'PENDING') {
        return false;
    }
    $reportTeacher = trim((string)($report['teacher_id'] ?? ''));
    $myTeacher     = trim((string)($user['teacher_id'] ?? ''));
    if ($reportTeacher === '' || $myTeacher === '') {
        return false;
    }

    if (teacher_is_dept_head($reportTeacher) || teacher_is_curriculum_officer($reportTeacher)) {
        return ($user['role'] ?? '') === 'CURRICULUM_OFFICER';
    }

    if ($myTeacher === $reportTeacher) {
        return false;
    }

    if (!is_dept_head($user)) {
        return false;
    }
    $reportDept = trim((string)($report['dept_id'] ?? ''));
    if ($reportDept === '') {
        $reportDept = (string)(scalar('SELECT dept_id FROM TBTeacher WHERE teacher_id = ?', [$reportTeacher]) ?? '');
    }
    if ($reportDept === '') {
        return false;
    }
    $head = scalar('SELECT dept_head_id FROM TBDepartment WHERE dept_id = ?', [$reportDept]);
    return trim((string)$head) === $myTeacher;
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
    if ($user['role'] === 'DEPT_HEAD' || is_dept_head($user)) {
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
        require_once __DIR__ . '/layout.php';
        error_page(400, 'คำขอไม่ถูกต้อง', 'กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง', current_user());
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
        require_once __DIR__ . '/layout.php';
        error_page(403, 'หน้านี้สำหรับผู้ดูแลระบบ (ADMIN) เท่านั้น', 'บัญชีของคุณไม่มีสิทธิ์เข้าถึงหน้าผู้ดูแลระบบ', $u);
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
