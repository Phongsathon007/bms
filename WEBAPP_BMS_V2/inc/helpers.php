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

/** เขียนไฟล์ตั้งค่าระบบแบบ atomic (เขียนไฟล์ชั่วคราวแล้ว rename) */
function save_app_settings(array $data): void
{
    $file = settings_file();
    $dir  = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
        throw new RuntimeException('สร้างโฟลเดอร์ storage ไม่ได้');
    }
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

/** บันทึกปีการศึกษาใช้งาน */
function set_active_year(int $year, array $user): void
{
    $name = trim(teacher_name($user));
    if ($name === '') {
        $name = (string)($user['username'] ?? '');
    }
    $settings = app_settings();
    $rounds   = is_array($settings['rounds'] ?? null) ? $settings['rounds'] : [];
    $key      = (string)$year;
    if (!isset($rounds[$key]) || !is_array($rounds[$key])) {
        $rounds[$key] = [
            'year_be'            => $year,
            'start_date'         => '',
            'end_date'           => '',
            'is_open'            => true,
            'required_semesters' => [1, 2],
        ];
    }
    $data = array_merge($settings, [
        'active_year_be' => $year,
        'rounds'         => $rounds,
        'updated_by'     => $name,
        'updated_by_id'  => (string)($user['user_id'] ?? ''),
        'updated_at'     => (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d H:i:s'),
    ]);
    save_app_settings($data);
}

/** วันที่ไทยแบบสั้นสำหรับแสดงช่วงเวลา เช่น 15 ก.พ. 2570 */
function date_th_short(?string $ymd): string
{
    $ymd = trim((string)$ymd);
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $ymd, $m)) {
        return '-';
    }
    $months = [
        1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.',
        5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.',
        9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.',
    ];
    $y = (int)$m[1];
    $mo = (int)$m[2];
    $d = (int)$m[3];
    if ($mo < 1 || $mo > 12) {
        return $ymd;
    }
    return $d . ' ' . $months[$mo] . ' ' . ($y + 543);
}

/** รายการรอบปีการศึกษาทั้งหมดในระบบ เรียงจากปีใหม่ -> เก่า */
function year_rounds(): array
{
    $settings = app_settings();
    $raw = is_array($settings['rounds'] ?? null) ? $settings['rounds'] : [];
    $out = [];
    foreach ($raw as $k => $row) {
        if (!is_array($row)) {
            continue;
        }
        $y = (int)($row['year_be'] ?? $k);
        if ($y < 2500 || $y > 2700) {
            continue;
        }
        $sd = trim((string)($row['start_date'] ?? ''));
        $ed = trim((string)($row['end_date'] ?? ''));
        $sems = $row['required_semesters'] ?? [1, 2];
        if (is_array($sems)) {
            $sems = array_map('intval', $sems);
            $sems = array_values(array_intersect([1, 2], $sems));
        } else {
            $sems = [1, 2];
        }
        $out[$y] = [
            'year_be'            => $y,
            'start_date'         => preg_match('/^\d{4}-\d{2}-\d{2}$/', $sd) ? $sd : '',
            'end_date'           => preg_match('/^\d{4}-\d{2}-\d{2}$/', $ed) ? $ed : '',
            'is_open'            => array_key_exists('is_open', $row) ? (bool)$row['is_open'] : true,
            'required_semesters' => $sems,
        ];
    }
    $cur = active_year();
    if (!isset($out[$cur])) {
        $out[$cur] = [
            'year_be'            => $cur,
            'start_date'         => '',
            'end_date'           => '',
            'is_open'            => true,
            'required_semesters' => [1, 2],
        ];
    }
    krsort($out, SORT_NUMERIC);
    return $out;
}

/** ข้อมูลรอบปีการศึกษาที่ระบุ */
function get_year_round(int $year): array
{
    $rounds = year_rounds();
    if (isset($rounds[$year])) {
        return $rounds[$year];
    }
    return [
        'year_be'            => $year,
        'start_date'         => '',
        'end_date'           => '',
        'is_open'            => true,
        'required_semesters' => [1, 2],
    ];
}

/** ภาคเรียนที่ต้องจัดทำรายงานของปีการศึกษา (ค่าเริ่มต้น [1, 2]) */
function year_required_semesters(int $year): array
{
    $round = get_year_round($year);
    $sems = is_array($round['required_semesters'] ?? null) ? $round['required_semesters'] : [1, 2];
    return array_values(array_intersect([1, 2], array_map('intval', $sems)));
}

/** ภาคเรียนนี้ต้องจัดทำรายงานหรือไม่ */
function semester_required(int $year, int $semester): bool
{
    return in_array($semester, year_required_semesters($year), true);
}

/** จำนวนภาคเรียนที่ต้องจัดทำรายงานของปีการศึกษา */
function required_semester_count(int $year): int
{
    return count(year_required_semesters($year));
}

/** รายการภาคเรียนที่ครูแต่ละคนปิดใช้งานไว้ในปีการศึกษา (map: teacher_id => [1|2]) */
function all_teacher_disabled_semesters(int $year): array
{
    $raw = app_settings()['teacher_disabled_semesters'][(string)$year] ?? [];
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    foreach ($raw as $tid => $sems) {
        $tid = trim((string)$tid);
        if ($tid === '' || !is_array($sems)) {
            continue;
        }
        $clean = array_values(array_intersect([1, 2], array_unique(array_map('intval', $sems))));
        sort($clean);
        if ($clean) {
            $out[$tid] = $clean;
        }
    }
    return $out;
}

/** ภาคเรียนที่ครูคนนี้ปิดใช้งานไว้ในปีการศึกษา */
function teacher_disabled_semesters(int $year, string $teacherId): array
{
    $teacherId = trim($teacherId);
    if ($teacherId === '') {
        return [];
    }
    return all_teacher_disabled_semesters($year)[$teacherId] ?? [];
}

/** ภาคเรียนที่ครูคนนี้ต้องจัดทำรายงานในปีการศึกษา */
function teacher_required_semesters(int $year, string $teacherId): array
{
    $base     = year_required_semesters($year);
    $disabled = teacher_disabled_semesters($year, $teacherId);
    if (!$disabled) {
        return $base;
    }
    return array_values(array_diff($base, $disabled));
}

/** ครูคนนี้เปิดใช้งานการจัดทำรายงานในภาคเรียนนี้หรือไม่ */
function teacher_semester_enabled(int $year, int $semester, string $teacherId): bool
{
    return in_array($semester, teacher_required_semesters($year, $teacherId), true);
}

/** เปิด/ปิดการจัดทำรายงานของครูคนหนึ่ง (ระดับรายบุคคล ไม่กระทบครูอื่น) */
function set_teacher_semester(int $year, int $semester, bool $enabled, string $teacherId): void
{
    if ($year < 2500 || $year > 2700) {
        throw new InvalidArgumentException('ปีการศึกษาต้องอยู่ระหว่าง 2500 ถึง 2700');
    }
    if (!in_array($semester, [1, 2], true)) {
        throw new InvalidArgumentException('ภาคเรียนไม่ถูกต้อง');
    }
    $teacherId = trim($teacherId);
    if ($teacherId === '') {
        throw new InvalidArgumentException('ไม่พบรหัสครู');
    }
    if (!semester_required($year, $semester)) {
        throw new InvalidArgumentException('ภาคเรียนนี้ถูกปิดใช้งานในระดับโรงเรียนแล้ว');
    }

    $settings = app_settings();
    $allMap   = is_array($settings['teacher_disabled_semesters'] ?? null)
        ? $settings['teacher_disabled_semesters']
        : [];
    $yearKey  = (string)$year;
    $yearMap  = is_array($allMap[$yearKey] ?? null) ? $allMap[$yearKey] : [];
    $disabled = is_array($yearMap[$teacherId] ?? null)
        ? array_map('intval', $yearMap[$teacherId])
        : [];

    if ($enabled) {
        $disabled = array_values(array_filter($disabled, static fn($s) => $s !== $semester));
    } else {
        $disabled[] = $semester;
    }
    $disabled = array_values(array_intersect([1, 2], array_unique($disabled)));
    sort($disabled);

    if ($disabled) {
        $yearMap[$teacherId] = $disabled;
    } else {
        unset($yearMap[$teacherId]);
    }
    if ($yearMap) {
        $allMap[$yearKey] = $yearMap;
    } else {
        unset($allMap[$yearKey]);
    }

    $settings['teacher_disabled_semesters'] = $allMap;
    save_app_settings($settings);
}

/** ข้อความรายชื่อภาคเรียน เช่น "ภาคเรียนที่ 1 และ 2" */
function semesters_label(array $sems): string
{
    $sems = array_values(array_intersect([1, 2], array_map('intval', $sems)));
    if (!$sems) {
        return 'ไม่ต้องจัดทำรายงาน';
    }
    if (count($sems) === 2) {
        return 'ภาคเรียนที่ 1 และ 2';
    }
    return 'ภาคเรียนที่ ' . $sems[0];
}

/** เปิด/ปิดการต้องจัดทำรายงานของภาคเรียนหนึ่ง */
function set_year_semester(int $year, int $semester, bool $enabled, array $user): void
{
    if ($year < 2500 || $year > 2700) {
        throw new InvalidArgumentException('ปีการศึกษาต้องอยู่ระหว่าง 2500 ถึง 2700');
    }
    if (!in_array($semester, [1, 2], true)) {
        throw new InvalidArgumentException('ภาคเรียนไม่ถูกต้อง');
    }

    $settings = app_settings();
    $rounds   = year_rounds();
    if (!isset($rounds[$year])) {
        $rounds[$year] = [
            'year_be'            => $year,
            'start_date'         => '',
            'end_date'           => '',
            'is_open'            => true,
            'required_semesters' => [1, 2],
        ];
    }
    $sems = is_array($rounds[$year]['required_semesters'] ?? null)
        ? array_map('intval', $rounds[$year]['required_semesters'])
        : [1, 2];
    if ($enabled) {
        $sems[] = $semester;
    } else {
        $sems = array_values(array_filter($sems, static fn($s) => $s !== $semester));
    }
    $sems = array_values(array_intersect([1, 2], array_unique($sems)));
    sort($sems);
    $rounds[$year]['required_semesters'] = $sems;

    krsort($rounds, SORT_NUMERIC);
    $roundsOut = [];
    foreach ($rounds as $y => $r) {
        $roundsOut[(string)$y] = $r;
    }

    $name = trim(teacher_name($user));
    if ($name === '') {
        $name = (string)($user['username'] ?? '');
    }
    $data = array_merge($settings, [
        'rounds'        => $roundsOut,
        'updated_by'    => $name,
        'updated_by_id' => (string)($user['user_id'] ?? ''),
        'updated_at'    => (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d H:i:s'),
    ]);
    save_app_settings($data);
}

/** เพิ่มหรือแก้ไขรอบปีการศึกษาในไฟล์ตั้งค่า */
function save_year_round(int $year, string $startDate, string $endDate, bool $isOpen, bool $setActive, array $user): void
{
    if ($year < 2500 || $year > 2700) {
        throw new InvalidArgumentException('ปีการศึกษาต้องอยู่ระหว่าง 2500 ถึง 2700');
    }
    $startDate = trim($startDate);
    $endDate   = trim($endDate);
    if ($startDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
        throw new InvalidArgumentException('รูปแบบวันเริ่มเปิดรับรายงานไม่ถูกต้อง');
    }
    if ($endDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        throw new InvalidArgumentException('รูปแบบวันสิ้นสุดการส่งรายงานไม่ถูกต้อง');
    }
    if ($startDate !== '' && $endDate !== '' && $endDate < $startDate) {
        throw new InvalidArgumentException('วันสิ้นสุดต้องไม่ก่อนวันเริ่มเปิดรับรายงาน');
    }

    $settings = app_settings();
    $rounds   = year_rounds();
    $keepSems = is_array($rounds[$year]['required_semesters'] ?? null)
        ? $rounds[$year]['required_semesters']
        : [1, 2];
    $rounds[$year] = [
        'year_be'            => $year,
        'start_date'         => $startDate,
        'end_date'           => $endDate,
        'is_open'            => $isOpen,
        'required_semesters' => $keepSems,
    ];
    krsort($rounds, SORT_NUMERIC);
    $roundsOut = [];
    foreach ($rounds as $y => $r) {
        $roundsOut[(string)$y] = $r;
    }

    $name = trim(teacher_name($user));
    if ($name === '') {
        $name = (string)($user['username'] ?? '');
    }
    $data = array_merge($settings, [
        'rounds'        => $roundsOut,
        'updated_by'    => $name,
        'updated_by_id' => (string)($user['user_id'] ?? ''),
        'updated_at'    => (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d H:i:s'),
    ]);
    if ($setActive || empty($data['active_year_be'])) {
        $data['active_year_be'] = $year;
    }
    save_app_settings($data);
}

/** ลบรอบปีการศึกษา (ลบได้เฉพาะปีที่ไม่ใช่ปีปัจจุบันและไม่มีรายงาน) */
function delete_year_round(int $year, array $user): void
{
    if ($year === active_year()) {
        throw new InvalidArgumentException('ไม่สามารถลบปีการศึกษาปัจจุบันได้');
    }
    $cnt = (int)scalar('SELECT COUNT(*) FROM TBReport WHERE academic_year = ?', [$year]);
    if ($cnt > 0) {
        throw new InvalidArgumentException("ไม่สามารถลบปีการศึกษา $year ได้ เพราะมีรายงานในระบบแล้ว $cnt ฉบับ");
    }
    $settings = app_settings();
    $rounds   = year_rounds();
    unset($rounds[$year]);
    $roundsOut = [];
    foreach ($rounds as $y => $r) {
        $roundsOut[(string)$y] = $r;
    }
    $name = trim(teacher_name($user));
    if ($name === '') {
        $name = (string)($user['username'] ?? '');
    }
    $data = array_merge($settings, [
        'rounds'        => $roundsOut,
        'updated_by'    => $name,
        'updated_by_id' => (string)($user['user_id'] ?? ''),
        'updated_at'    => (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d H:i:s'),
    ]);
    save_app_settings($data);
}

/** ตรวจสถานะการเปิดรับรายงานของปีการศึกษาที่กำหนด (อิงเวลาไทย) */
function year_round_status(int $year): array
{
    $round = get_year_round($year);
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d');

    if (!$round['is_open']) {
        return [
            'open'   => false,
            'code'   => 'closed',
            'label'  => 'ปิดรับรายงาน',
            'reason' => 'ปิดรับการส่งรายงานปีการศึกษา ' . $year . ' แล้ว',
            'round'  => $round,
        ];
    }
    if ($round['start_date'] !== '' && $today < $round['start_date']) {
        return [
            'open'   => false,
            'code'   => 'not_started',
            'label'  => 'ยังไม่เปิดรับ',
            'reason' => 'เริ่มเปิดรับรายงานวันที่ ' . date_th_short($round['start_date']),
            'round'  => $round,
        ];
    }
    if ($round['end_date'] !== '' && $today > $round['end_date']) {
        return [
            'open'   => false,
            'code'   => 'expired',
            'label'  => 'หมดเขตรับรายงาน',
            'reason' => 'หมดเขตการส่งรายงานเมื่อวันที่ ' . date_th_short($round['end_date']),
            'round'  => $round,
        ];
    }
    return [
        'open'   => true,
        'code'   => 'open',
        'label'  => 'เปิดรับรายงาน',
        'reason' => '',
        'round'  => $round,
    ];
}

/** ผู้ที่กำหนดปีการศึกษาได้: ADMIN และเจ้าหน้าที่งานหลักสูตร */
function can_set_year(array $user): bool
{
    return in_array($user['role'] ?? '', ['ADMIN', 'CURRICULUM_OFFICER'], true);
}

/** ผู้ที่เปิดดูรายงานสรุปได้: ADMIN เจ้าหน้าที่งานหลักสูตร และผู้บริหาร */
function can_view_summary(array $user): bool
{
    return in_array($user['role'] ?? '', ['ADMIN', 'CURRICULUM_OFFICER', 'DIRECTOR'], true);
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

/** ปีการศึกษาที่มีในระบบ (จากรายงาน + รอบที่ตั้งค่าไว้) รวมปีปัจจุบัน เรียงใหม่ -> เก่า */
function year_options(): array
{
    $years = array_map('intval', array_column(
        all('SELECT DISTINCT academic_year FROM TBReport ORDER BY academic_year DESC'),
        'academic_year'
    ));
    foreach (array_keys(year_rounds()) as $ry) {
        $years[] = (int)$ry;
    }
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

/** ปี พ.ศ. ที่บรรจุจากวันบรรจุ (ค.ศ. + 543) */
function hire_year_be(?string $hireDate): ?int
{
    if (!$hireDate) {
        return null;
    }
    $hireDate = trim($hireDate);
    if (preg_match('/^(\d{4})-\d{2}-\d{2}/', $hireDate, $m)) {
        return (int)$m[1] + 543;
    }
    $ts = strtotime($hireDate);
    if ($ts === false) {
        return null;
    }
    return (int)date('Y', $ts) + 543;
}

/**
 * ประสบการณ์สอนเป็นจำนวนเต็มปี
 * สูตร: ปีการศึกษาของรายงาน (พ.ศ.) - ปี พ.ศ. ที่บรรจุ (ไม่ปัดเศษ)
 * ถ้าน้อยกว่าศูนย์ให้เป็น 0
 */
function experience_from_year($academicYear, ?string $hireDate): ?int
{
    $hireYear = hire_year_be($hireDate);
    if ($hireYear === null || !$academicYear) {
        return null;
    }
    return max(0, (int)$academicYear - $hireYear);
}

/** ประสบการณ์สอนที่ใช้แสดงผล (คำนวณจากปีการศึกษาของรายงานและวันบรรจุ) */
function effective_experience(array $report): int
{
    return (int)(experience_from_year($report['academic_year'] ?? null, $report['hire_date'] ?? null) ?? 0);
}

/** ชื่อผู้อนุมัติรายงานนี้ (ตามตำแหน่งของเจ้าของรายงาน) */
function report_approver_label(array $report): string
{
    $tid = (string)($report['teacher_id'] ?? '');
    return (teacher_is_dept_head($tid) || teacher_is_curriculum_officer($tid))
        ? 'เจ้าหน้าที่งานหลักสูตร'
        : 'ประธานกลุ่มสาระการเรียนรู้';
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

/** ตรวจว่าเป็นกลุ่มงานแนะแนว (ยกเว้นการกรอกรายวิชาสอนในตอนที่ 1-2) หรือไม่ */
function is_guidance_dept(?string $deptId, ?string $deptName = null): bool
{
    $id = strtoupper(trim((string)$deptId));
    if ($id === 'D09') {
        return true;
    }
    $name = trim((string)$deptName);
    return $name !== '' && (mb_strpos($name, 'แนะแนว') !== false || str_starts_with($name, 'กลุ่มงาน'));
}

/** ชื่อสังกัดแบบเต็มสำหรับเอกสารพิมพ์ (ไม่เติม "กลุ่มสาระการเรียนรู้" ซ้ำหน้า "กลุ่มงานแนะแนว") */
function dept_full_label(?string $deptName, ?string $deptId = null): string
{
    $name = trim((string)$deptName);
    if ($name === '') {
        return '-';
    }
    if (is_guidance_dept($deptId, $name) || str_starts_with($name, 'กลุ่มสาระ') || str_starts_with($name, 'กลุ่มงาน')) {
        return $name;
    }
    return 'กลุ่มสาระการเรียนรู้' . $name;
}

/** ตำแหน่งประธานผู้รับรองท้ายรายงาน */
function dept_chair_label(?string $deptName, ?string $deptId = null): string
{
    $full = dept_full_label($deptName, $deptId);
    return $full === '-' ? 'ประธานกลุ่มสาระการเรียนรู้' : ('ประธาน' . $full);
}
