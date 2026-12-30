<?php
require_once __DIR__ . '/auth.php';

/** กัน HTML injection */
function h(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** แสดงตัวเลขแบบไม่มีศูนย์เกินจำเป็น: 6.0 -> 6, 6.5 -> 6.5 */
function num($v): string
{
    if ($v === null || $v === '') {
        return '';
    }
    $f = (float)$v;
    return rtrim(rtrim(number_format($f, 1, '.', ''), '0'), '.');
}

function status_label(string $s): string
{
    return [
        'DRAFT'    => 'ฉบับร่าง',
        'PENDING'  => 'รออนุมัติ',
        'REVISION' => 'ต้องแก้ไข',
        'APPROVED' => 'อนุมัติแล้ว',
    ][$s] ?? $s;
}

function status_class(string $s): string
{
    return 'st-' . strtolower($s);
}

/** ไฟล์เก็บค่าตั้งของระบบ (ไม่ใช้ฐานข้อมูล) */
function settings_file(): string
{
    return dirname(__DIR__) . '/storage/settings.json';
}

/** ค่าตั้งทั้งหมดจากไฟล์ (คืน [] ถ้าไม่มีหรืออ่านไม่ได้) */
function app_settings(): array
{
    $file = settings_file();
    if (!is_file($file) || !is_readable($file)) {
        return [];
    }
    $data = json_decode((string)file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

/** ปีการศึกษาที่ระบบใช้อยู่ (2500-2700; ถ้าไม่ตั้งไว้จะใช้ DEFAULT_YEAR_BE) */
function active_year(): int
{
    $year = (int)(app_settings()['active_year_be'] ?? 0);
    if ($year < 2500 || $year > 2700) {
        return (int)DEFAULT_YEAR_BE;
    }
    return $year;
}

/** บันทึกปีการศึกษาใช้งาน (เขียนไฟล์ชั่วคราวแล้ว rename) */
function set_active_year(int $year, array $user): void
{
    $file = settings_file();
    $dir  = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
        throw new RuntimeException('สร้างโฟลเดอร์ storage ไม่ได้');
    }
    $name = trim(teacher_name($user));
    if ($name === '') {
        $name = (string)($user['username'] ?? '');
    }
    $data = array_merge(app_settings(), [
        'active_year_be' => $year,
        'updated_by'     => $name,
        'updated_by_id'  => (string)($user['user_id'] ?? ''),
        'updated_at'     => (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d H:i:s'),
    ]);
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    $tmp  = $dir . '/settings.json.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
        throw new RuntimeException('เขียนไฟล์ตั้งค่าไม่ได้ - ตรวจสิทธิ์เขียนโฟลเดอร์ storage');
    }
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        throw new RuntimeException('บันทึกไฟล์ตั้งค่าไม่ได้');
    }
}

/** ผู้ที่กำหนดปีการศึกษาได้: ADMIN และเจ้าหน้าที่งานหลักสูตร */
function can_set_year(array $user): bool
{
    return in_array($user['role'] ?? '', ['ADMIN', 'CURRICULUM_OFFICER'], true);
}

/** ปีที่เลือกได้ในหน้าตั้งค่า: ปีที่มีรายงาน, ปีที่ใช้อยู่ และปีถัดไป */
function year_choices(): array
{
    $years = year_options();
    $cur   = active_year();
    $years[] = $cur;
    $years[] = $cur + 1;
    $years = array_filter(array_map('intval', $years), fn($y) => $y >= 2500 && $y <= 2700);
    $years = array_values(array_unique($years));
    rsort($years);
    return $years;
}

/** ปีการศึกษาปัจจุบัน (ค่าที่ตั้งไว้ในระบบ หรือค่าเริ่มต้นจาก config.php) */
function current_year(): ?array
{
    return ['year_be' => active_year()];
}

/** ปีการศึกษาที่มีในระบบ (จากรายงาน) รวมปีปัจจุบัน เรียงใหม่ -> เก่า */
function year_options(): array
{
    $years = array_map('intval', array_column(
        all('SELECT DISTINCT academic_year FROM TBReport ORDER BY academic_year DESC'),
        'academic_year'
    ));
    $cur = active_year();
    if (!in_array($cur, $years, true)) {
        $years[] = $cur;
    }
    rsort($years);
    return array_values(array_unique($years));
}

/** ชื่อภาคเรียน */
function semester_name($no): string
{
    return [
        1 => 'ภาคเรียนที่ 1',
        2 => 'ภาคเรียนที่ 2',
    ][(int)$no] ?? ('ภาคเรียนที่ ' . (int)$no);
}

/** ตัวเลือกระดับชั้น (ตาม Data Dictionary: เลือก ม.1 - ม.6) */
function class_levels(): array
{
    return [
        'ม.1' => 'มัธยมศึกษาปีที่ 1',
        'ม.2' => 'มัธยมศึกษาปีที่ 2',
        'ม.3' => 'มัธยมศึกษาปีที่ 3',
        'ม.4' => 'มัธยมศึกษาปีที่ 4',
        'ม.5' => 'มัธยมศึกษาปีที่ 5',
        'ม.6' => 'มัธยมศึกษาปีที่ 6',
    ];
}

/** ชื่อระดับชั้นแบบเต็มสำหรับแสดง/พิมพ์ (เช่น ม.1 -> มัธยมศึกษาปีที่ 1) */
function class_level_label(string $level): string
{
    $map = class_levels();
    return $map[$level] ?? $level;
}

/** ชื่อครูแบบเต็ม (prefix + teacher_name ไม่มีเว้นวรรค) */
function teacher_name(array $t): string
{
    $name = trim((string)($t['teacher_name'] ?? ''));
    $prefix = trim((string)($t['prefix'] ?? ''));
    return $prefix . $name;
}

/** ชื่อครูแบบไม่มีคำนำหน้า (สำหรับกล่าวถึงด้วยคำว่า "คุณ") */
function teacher_name_plain(array $t): string
{
    $full = teacher_name($t);
    $prefix = trim((string)($t['prefix'] ?? ''));
    if ($prefix !== '' && str_starts_with($full, $prefix)) {
        $full = ltrim(mb_substr($full, mb_strlen($prefix)));
    }
    return $full;
}

/** ประสบการณ์สอนเป็นปี (ทศนิยม 1 ตำแหน่ง) จากวันบรรจุ */
function experience_from(?string $hireDate): ?float
{
    if (!$hireDate) {
        return null;
    }
    $start = new DateTime($hireDate);
    $now   = new DateTime();
    if ($now < $start) {
        return 0.0;
    }
    return round($start->diff($now)->days / 365.25, 1);
}

/** ประสบการณ์สอนที่ใช้แสดงผล (คำนวณจากวันบรรจุ) */
function effective_experience(array $report): float
{
    return (float)(experience_from($report['hire_date'] ?? null) ?? 0);
}

/** แปลงวันที่เป็น พ.ศ. แบบสั้น */
function date_th(?string $d): string
{
    if (!$d) {
        return '-';
    }
    $ts = strtotime($d);
    if ($ts === false) {
        return (string)$d;
    }
    return date('j/n/', $ts) . (date('Y', $ts) + 543);
}
