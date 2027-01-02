<?php
/**
 * ระบบจัดการฐานข้อมูลสำหรับ ADMIN (CRUD ทุกตาราง + Backup/Restore + Audit)
 * ---------------------------------------------------------------------
 * หลักการความปลอดภัย:
 *  - ชื่อตาราง/คอลัมน์ทุกตัวต้องผ่าน whitelist จาก information_schema (แคชต่อ request)
 *    แล้วค่อยครอบ backtick - ไม่รับชื่อจากผู้ใช้ไปต่อ SQL ตรง ๆ
 *  - ค่าข้อมูลทุกช่องส่งผ่าน prepared statement (q())
 *  - ตารางที่อ่านอย่างเดียว: admin_audit_log, id_sequence, views ทั้งหมด
 *  - ไม่รองรับแก้โครงสร้าง schema (CREATE/ALTER/DROP table) จากหน้าเว็บ
 *  - ไฟล์สำรองเก็บนอก webroot, ชื่อไฟล์สุ่ม, ดาวน์โหลดผ่าน endpoint ที่ตรวจสิทธิ์
 *  - กู้คืนเฉพาะไฟล์รูปแบบ BENJAMA-BACKUP v2 ที่ผ่านการตรวจสอบคำสั่งทีละคำสั่ง
 */
require_once __DIR__ . '/auth.php';

const ADMIN_AUDIT_TABLE   = 'admin_audit_log';
const ADMIN_BACKUP_RE     = '/^benjama-(backup|before-restore)-\d{8}-\d{6}-[a-f0-9]{8}\.sql$/';
const ADMIN_PENDING_RE    = '/^\.pending-[a-f0-9]{16}\.sql$/';
const ADMIN_MAX_SCAN_FILE = 100 * 1024 * 1024; // ขนาดไฟล์สำรองสูงสุดที่อ่านได้ (bytes)

/* =====================================================================
 *  ความรู้เกี่ยวกับตาราง (ชื่อไทย / กลุ่ม / คอลัมน์)
 * ===================================================================== */

function admin_ident(string $name): string
{
    return '`' . str_replace('`', '``', $name) . '`';
}

/** ตาราง/VIEW ทั้งหมดของระบบ: ชื่อ => [กลุ่ม, ชื่อไทย] */
function admin_defs(): array
{
    static $defs = null;
    if ($defs !== null) {
        return $defs;
    }
    return $defs = [
        // ข้อมูลอ้างอิง (Master Data)
        'TBDepartment'        => ['master', 'กลุ่มสาระการเรียนรู้'],
        'TBSubjectType'       => ['master', 'ประเภทวิชา'],
        'TBSubject'           => ['master', 'รายวิชา'],
        // ครูและบัญชีผู้ใช้
        'TBTeacher'           => ['people', 'ครูผู้สอน'],
        'TBUsers'             => ['people', 'บัญชีผู้ใช้งาน'],
        // รายงานและข้อมูลธุรกรรม
        'TBReport'            => ['report', 'รายงาน'],
        'TBTeaching'          => ['report', 'รายการสอนของครู'],
        'TBActivity'          => ['report', 'กิจกรรมตามหลักสูตร'],
        'TBSupervision'       => ['report', 'การนิเทศการสอน'],
        'TBSeminar'           => ['report', 'การพัฒนาตนเอง'],
        'TBReflection'        => ['report', 'ข้อสะท้อนผลการจัดการเรียนรู้'],
        // ตารางภายในของเว็บแอดมิน
        'admin_audit_log'     => ['system', 'ประวัติการจัดการฐานข้อมูล (อ่านอย่างเดียว)'],
        'id_sequence'         => ['system', 'ตัวนับรหัสถัดไปของแต่ละตาราง (อ่านอย่างเดียว)'],
    ];
}

function admin_groups(): array
{
    return [
        'master' => ['label' => 'ข้อมูลอ้างอิง (Master)', 'hint' => 'ข้อมูลพื้นฐานที่ใช้ประกอบการกรอกข้อมูลและ dropdown ในระบบ'],
        'people' => ['label' => 'ครูและบัญชีผู้ใช้', 'hint' => 'ข้อมูลครู วิชาเอก และบัญชีสำหรับเข้าสู่ระบบ'],
        'report' => ['label' => 'รายงานและข้อมูลธุรกรรม', 'hint' => 'ข้อมูลรายงานของครู - แก้ไข/ลบแล้วมีผลกับรายงานจริง และถูกบันทึกในประวัติการใช้งาน'],
        'views'  => ['label' => 'มุมมองสรุป (VIEW)', 'hint' => 'ข้อมูลคำนวณอัตโนมัติจากตารางจริง - เปิดดูได้อย่างเดียว'],
        'system' => ['label' => 'ประวัติและความปลอดภัย', 'hint' => 'ตารางภายในของระบบ (ประวัติการใช้งานและตัวนับรหัส) - เปิดดูได้อย่างเดียว'],
        'other'  => ['label' => 'ตารางอื่น ๆ', 'hint' => 'ตารางที่ระบบตรวจพบเพิ่มเติม'],
    ];
}

/** ตารางภายในของระบบ (ไม่นับเป็นตารางธุรกิจ และไม่อยู่ในไฟล์สำรอง/ตัวเลขสรุป) */
function admin_internal_tables(): array
{
    return [ADMIN_AUDIT_TABLE, 'id_sequence'];
}

/** ตารางที่ห้ามแก้/ลบจากหน้าเว็บเด็ดขาด */
function admin_readonly_tables(): array
{
    return admin_internal_tables();
}

function admin_is_transaction_table(string $name): bool
{
    return in_array($name, [
        'TBReport', 'TBTeaching', 'TBActivity', 'TBSupervision', 'TBSeminar', 'TBReflection',
    ], true);
}

/** ชื่อช่องข้อมูลภาษาไทย (fallback = ชื่อคอลัมน์จริง) */
function admin_col_labels(): array
{
    static $labels = null;
    if ($labels !== null) {
        return $labels;
    }
    return $labels = [
        'year_id' => 'รหัสปีการศึกษา', 'year_be' => 'ปี พ.ศ. (เช่น 2569)',
        'start_date' => 'วันเริ่มต้นปีการศึกษา', 'end_date' => 'วันสิ้นสุดปีการศึกษา',
        'is_current' => 'เป็นปีการศึกษาปัจจุบัน', 'current_flag' => 'ธงปีปัจจุบัน (คำนวณอัตโนมัติ)',
        'created_at' => 'วันที่สร้าง', 'updated_at' => 'วันที่แก้ไขล่าสุด',
        'semester_id' => 'รหัสภาคเรียน', 'semester_no' => 'ภาคเรียนที่', 'name' => 'ชื่อ',
        'term_id' => 'รหัสภาคเรียนของปี', 'dept_id' => 'กลุ่มสาระการเรียนรู้',
        'dept_name' => 'ชื่อกลุ่มสาระ', 'short_name' => 'ชื่อย่อ',
        'level_id' => 'รหัสระดับชั้น', 'level_name' => 'ชื่อระดับชั้น', 'sort_order' => 'ลำดับการแสดง',
        'subject_type_id' => 'รหัสประเภทวิชา', 'type_name' => 'ชื่อประเภท',
        'training_type_id' => 'รหัสประเภทการอบรม', 'achievement_type_id' => 'รหัสประเภทผลงาน',
        'award_level_id' => 'รหัสระดับรางวัล', 'activity_type_id' => 'รหัสประเภทกิจกรรม',
        'supervision_type_id' => 'รหัสประเภทการนิเทศ',
        'position_id' => 'รหัสตำแหน่ง', 'position_name' => 'ชื่อตำแหน่ง',
        'subject_id' => 'รายวิชา', 'subject_code' => 'รหัสวิชา', 'subject_name' => 'ชื่อวิชา',
        'credits' => 'หน่วยกิต', 'total_hours' => 'ชั่วโมงรวม',
        'activity_id' => 'กิจกรรม', 'activity_name' => 'ชื่อกิจกรรม',
        'section_id' => 'หัวข้อ', 'section_code' => 'รหัสหัวข้อ', 'section_name' => 'ชื่อหัวข้อ',
        'teacher_id' => 'ครู', 'prefix' => 'คำนำหน้า', 'first_name' => 'ชื่อ', 'last_name' => 'นามสกุล',
        'hire_date' => 'วันบรรจุ', 'email' => 'อีเมล', 'phone' => 'โทรศัพท์', 'is_active' => 'เปิดใช้งาน',
        'user_id' => 'รหัสผู้ใช้', 'username' => 'ชื่อผู้ใช้', 'password_hash' => 'รหัสผ่าน (แฮช)',
        'role' => 'บทบาท', 'last_login_at' => 'เข้าสู่ระบบล่าสุด',
        'report_id' => 'รายงาน', 'status' => 'สถานะ', 'experience_years' => 'ประสบการณ์สอน (ปี)',
        'submitted_at' => 'เวลาที่ส่ง', 'approved_by' => 'ผู้อนุมัติ', 'approved_at' => 'เวลาที่อนุมัติ',
        'reject_reason' => 'เหตุผลที่ส่งคืน',
        'narrative_id' => 'รหัสข้อความ', 'content' => 'เนื้อหา',
        'assignment_id' => 'รายการที่สอน', 'periods_per_week' => 'คาบต่อสัปดาห์ (ต่อห้อง)',
        'class_count' => 'จำนวนห้องเรียน',
        'supervision_id' => 'รหัสนิเทศ', 'source_name' => 'แหล่ง/ผู้ให้การนิเทศ',
        'source_key' => 'คีย์อ้างอิงแหล่ง (คำนวณอัตโนมัติ)', 'times_per_year' => 'จำนวนครั้งต่อปี',
        'training_id' => 'รหัสการอบรม', 'title' => 'ชื่อเรื่อง', 'hours' => 'จำนวนชั่วโมง',
        'training_date' => 'วันที่อบรม', 'organizer' => 'หน่วยงานที่จัด',
        'unit_id' => 'รหัสหน่วย', 'unit_no' => 'หน่วยที่', 'unit_name' => 'ชื่อหน่วย',
        'planned_hours' => 'ชั่วโมงที่วางแผน',
        'plan_id' => 'รหัสแผน', 'plan_no' => 'แผนที่', 'plan_name' => 'ชื่อแผน',
        'achievement_id' => 'รหัสผลงาน/รางวัล', 'score' => 'คะแนน', 'achieved_on' => 'วันที่ได้รับ',
        'detail' => 'รายละเอียด',
        'approval_id' => 'รหัสประวัติ', 'actor_id' => 'ผู้ดำเนินการ', 'action' => 'การกระทำ',
        'comment' => 'ความคิดเห็น', 'action_at' => 'เวลาที่ทำรายการ',
        'audit_id' => 'รหัสประวัติ', 'table_name' => 'ตาราง', 'row_key' => 'คีย์แถว',
        'before_json' => 'ข้อมูลก่อนแก้', 'after_json' => 'ข้อมูลหลังแก้', 'ip_address' => 'IP Address',
        // คอลัมน์ของ schema ใหม่ (11 ตารางธุรกิจ)
        'dept_head_id' => 'ประธานกลุ่มสาระ (ครู)',
        'gender' => 'เพศ', 'teacher_name' => 'ชื่อ - นามสกุล',
        'eduTF' => 'ตรง/ไม่ตรงวิชาเอก (1=ตรง, 0=ไม่ตรง)',
        'password' => 'รหัสผ่าน (แฮช)',
        'subject_type_name' => 'ชื่อประเภทวิชา',
        'unit_times' => 'จำนวนหน่วยการเรียนรู้', 'plan_times' => 'จำนวนแผนการจัดการเรียนรู้',
        'academic_year' => 'ปีการศึกษา (พ.ศ.)', 'revision_note' => 'รายละเอียดที่ผู้อนุมัติแจ้งให้แก้ไข',
        'teaching_id' => 'รหัสรายการสอน', 'semester' => 'ภาคเรียนที่ (1 หรือ 2)',
        'class_level' => 'ระดับชั้น (ม.1 - ม.6)', 'room_times' => 'จำนวนห้องที่สอน',
        'period_times' => 'จำนวนคาบสอนต่อสัปดาห์',
        'activity_1' => 'กิจกรรมพัฒนาผู้เรียน (ครั้ง)',
        'activity_2' => 'กิจกรรมลดเวลาเรียน - เพิ่มเวลารู้ (ครั้ง)',
        'activity_3' => 'กิจกรรมลูกเสืออาสา (ครั้ง)',
        'supervision_id' => 'รหัสการนิเทศ', 'agency' => 'ชื่อหน่วยงานที่ทำการนิเทศ',
        'agency_times' => 'จำนวนครั้งที่นิเทศจากหน่วยงาน',
        'buddy_dept_id' => 'กลุ่มสาระของเพื่อนครูนิเทศ',
        'coach_dept_id' => 'กลุ่มสาระของหัวหน้ากลุ่มสาระ',
        'coach_buddy_times' => 'จำนวนครั้งจาก coach-buddy',
        'chair_times' => 'จำนวนครั้งจากผู้บริหาร',
        'training_times' => 'จำนวนการอบรม (ครั้ง)', 'training_hours' => 'จำนวนการอบรม (ชั่วโมง)',
        'success' => 'ผลความสำเร็จ', 'problem' => 'ปัญหา',
        'solution' => 'แนวทางแก้ปัญหา', 'suggestion' => 'ข้อเสนอแนะ',
        // คอลัมน์ใน VIEW สรุป
        'item_count' => 'จำนวนรายการ', 'avg_score' => 'คะแนนเฉลี่ย',
        'report_count' => 'จำนวนรายงาน', 'periods_per_week_total' => 'คาบรวมต่อสัปดาห์',
        'subject_rows' => 'จำนวนรายการวิชา', 'teacher_id' => 'ครู', 'teacher_dept_id' => 'กลุ่มสาระของครู',
        'subject_dept_id' => 'กลุ่มสาระของวิชา', 'is_major_match' => 'ตรงกับวิชาเอก',
        'training_count' => 'จำนวนการอบรม', 'unit_count' => 'จำนวนหน่วย',
        'plan_count' => 'จำนวนแผน', 'plan_hours' => 'ชั่วโมงรวมของแผน',
        'year_be' => 'ปี พ.ศ.',
    ];
}

function admin_col_label(string $col): string
{
    return admin_col_labels()[$col] ?? $col;
}

/* =====================================================================
 *  อ่านโครงสร้างจาก information_schema (whitelist)
 * ===================================================================== */

function admin_schema_list(): array
{
    return all(
        'SELECT TABLE_NAME, TABLE_TYPE, TABLE_COMMENT, TABLE_ROWS, DATA_LENGTH, INDEX_LENGTH
           FROM information_schema.TABLES
          WHERE TABLE_SCHEMA = ?
          ORDER BY TABLE_NAME',
        [DB_NAME]
    );
}

/** โครงสร้างของตาราง/VIEW ที่อยู่ในฐานข้อมูลจริง (null ถ้าไม่พบ/ไม่ผ่าน whitelist) */
function admin_table_meta(string $name): ?array
{
    static $cache = [];
    if (array_key_exists($name, $cache)) {
        return $cache[$name];
    }
    if ($name === '' || !preg_match('/^[A-Za-z0-9_]+$/', $name)) {
        return $cache[$name] = null;
    }
    $t = one(
        'SELECT TABLE_NAME, TABLE_TYPE, ENGINE, TABLE_ROWS, TABLE_COMMENT, DATA_LENGTH, INDEX_LENGTH
           FROM information_schema.TABLES
          WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
        [DB_NAME, $name]
    );
    if (!$t) {
        return $cache[$name] = null;
    }

    $columns = [];
    $pk = [];
    $autoCol = null;
    foreach (all(
        'SELECT COLUMN_NAME, ORDINAL_POSITION, COLUMN_DEFAULT, IS_NULLABLE, DATA_TYPE, COLUMN_TYPE,
                CHARACTER_MAXIMUM_LENGTH, NUMERIC_PRECISION, NUMERIC_SCALE, COLUMN_KEY, EXTRA,
                COLUMN_COMMENT, GENERATION_EXPRESSION
           FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
          ORDER BY ORDINAL_POSITION',
        [DB_NAME, $name]
    ) as $c) {
        $extra = (string)$c['EXTRA'];
        $col = [
            'name'        => (string)$c['COLUMN_NAME'],
            'ordinal'     => (int)$c['ORDINAL_POSITION'],
            'default'     => $c['COLUMN_DEFAULT'],
            'nullable'    => $c['IS_NULLABLE'] === 'YES',
            'data_type'   => strtolower((string)$c['DATA_TYPE']),
            'column_type' => strtolower((string)$c['COLUMN_TYPE']),
            'max_len'     => $c['CHARACTER_MAXIMUM_LENGTH'] !== null ? (int)$c['CHARACTER_MAXIMUM_LENGTH'] : null,
            'num_prec'    => $c['NUMERIC_PRECISION'] !== null ? (int)$c['NUMERIC_PRECISION'] : null,
            'num_scale'   => $c['NUMERIC_SCALE'] !== null ? (int)$c['NUMERIC_SCALE'] : null,
            'key'         => (string)$c['COLUMN_KEY'],
            'extra'       => $extra,
            'comment'     => (string)$c['COLUMN_COMMENT'],
            'generation'  => (string)($c['GENERATION_EXPRESSION'] ?? ''),
            'generated'   => stripos($extra, 'GENERATED') !== false,
            'auto'        => stripos($extra, 'auto_increment') !== false,
            'on_update'   => stripos($extra, 'on update') !== false,
            'has_default' => $c['COLUMN_DEFAULT'] !== null,
        ];
        $col['bool'] = ($col['data_type'] === 'tinyint' && strpos($col['column_type'], 'tinyint(1)') === 0);
        $columns[$col['name']] = $col;
        if ($col['key'] === 'PRI') {
            $pk[] = $col['name'];
        }
        if ($col['auto']) {
            $autoCol = $col['name'];
        }
    }

    // Foreign keys
    $fks = [];
    $fksByCol = [];
    $fkRows = all(
        'SELECT k.CONSTRAINT_NAME, k.COLUMN_NAME, k.ORDINAL_POSITION, k.REFERENCED_TABLE_NAME,
                k.REFERENCED_COLUMN_NAME, r.DELETE_RULE, r.UPDATE_RULE
           FROM information_schema.KEY_COLUMN_USAGE k
           JOIN information_schema.REFERENTIAL_CONSTRAINTS r
             ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
            AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
            AND r.TABLE_NAME = k.TABLE_NAME
          WHERE k.TABLE_SCHEMA = ? AND k.TABLE_NAME = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL
          ORDER BY k.CONSTRAINT_NAME, k.ORDINAL_POSITION',
        [DB_NAME, $name]
    );
    foreach ($fkRows as $r) {
        $cn = (string)$r['CONSTRAINT_NAME'];
        if (!isset($fks[$cn])) {
            $fks[$cn] = [
                'name'        => $cn,
                'columns'     => [],
                'ref_table'   => (string)$r['REFERENCED_TABLE_NAME'],
                'ref_columns' => [],
                'delete_rule' => (string)$r['DELETE_RULE'],
                'update_rule' => (string)$r['UPDATE_RULE'],
            ];
        }
        $fks[$cn]['columns'][]     = (string)$r['COLUMN_NAME'];
        $fks[$cn]['ref_columns'][] = (string)$r['REFERENCED_COLUMN_NAME'];
    }
    foreach ($fks as $fk) {
        if (count($fk['columns']) === 1 && count($fk['ref_columns']) === 1) {
            $fksByCol[$fk['columns'][0]] = $fk;
        }
    }

    // ตัวเลือกจาก CHECK (col IN (...)) → ใช้สร้าง dropdown
    $checkOptions = [];
    $checks = all(
        'SELECT cc.CHECK_CLAUSE
           FROM information_schema.CHECK_CONSTRAINTS cc
           JOIN information_schema.TABLE_CONSTRAINTS tc
             ON tc.CONSTRAINT_SCHEMA = cc.CONSTRAINT_SCHEMA
            AND tc.CONSTRAINT_NAME = cc.CONSTRAINT_NAME
          WHERE cc.CONSTRAINT_SCHEMA = ? AND tc.TABLE_NAME = ?',
        [DB_NAME, $name]
    );
    foreach ($checks as $chk) {
        $clause = trim((string)$chk['CHECK_CLAUSE']);
        if (preg_match('/^`?([A-Za-z0-9_]+)`?\s+in\s*\((.+)\)$/i', $clause, $m)) {
            $inner = $m[2];
            if (preg_match_all("/'((?:[^']|'')*)'/", $inner, $vm) && count($vm[1]) > 0) {
                if (!isset($checkOptions[$m[1]])) {
                    $checkOptions[$m[1]] = array_map(fn($v) => str_replace("''", "'", $v), $vm[1]);
                }
            } elseif (preg_match('/^\s*-?\d+(?:\.\d+)?(?:\s*,\s*-?\d+(?:\.\d+)?)*\s*$/', $inner)) {
                if (!isset($checkOptions[$m[1]])) {
                    $checkOptions[$m[1]] = array_map('trim', explode(',', $inner));
                }
            }
        }
    }

    $defs  = admin_defs();
    $group = $defs[$name][0] ?? 'other';
    $label = $defs[$name][1] ?? $name;
    $isView = $t['TABLE_TYPE'] === 'VIEW';
    $isInternal = in_array($name, admin_internal_tables(), true);

    // คีย์หลักแบบข้อความคอลัมน์เดียวที่มีคำนำหน้า (เช่น teacher001) = ระบบสร้างรหัสให้อัตโนมัติ
    $generatedPk = false;
    if (count($pk) === 1 && $autoCol === null) {
        $pkDef = $columns[$pk[0]] ?? null;
        if ($pkDef !== null
            && in_array($pkDef['data_type'], ['char', 'varchar'], true)
            && id_prefix($name) !== null) {
            $generatedPk = true;
            $columns[$pk[0]]['system_id'] = true;
        }
    }

    return $cache[$name] = [
        'name'           => $name,
        'type'           => (string)$t['TABLE_TYPE'],
        'engine'         => (string)($t['ENGINE'] ?? ''),
        'comment'        => (string)$t['TABLE_COMMENT'],
        'data_length'    => (int)$t['DATA_LENGTH'],
        'index_length'   => (int)$t['INDEX_LENGTH'],
        'columns'        => $columns,
        'column_order'   => array_keys($columns),
        'pk'             => $pk,
        'auto_col'       => $autoCol,
        'generated_pk'   => $generatedPk,
        'fks'            => $fks,
        'fks_by_col'     => $fksByCol,
        'check_options'  => $checkOptions,
        'group'          => $group,
        'label'          => $label,
        'is_view'        => $isView,
        'is_internal'    => $isInternal,
        'writable'       => !$isView && !in_array($name, admin_readonly_tables(), true) && count($pk) > 0,
    ];
}

/** คอลัมน์ที่เป็นข้อมูลระบบ (ไม่ให้แก้ผ่านฟอร์ม) */
function admin_col_is_system(array $col): bool
{
    return $col['generated'] || $col['auto'] || !empty($col['system_id'])
        || in_array($col['name'], ['created_at', 'updated_at', 'password_hash', 'password'], true);
}

function admin_col_is_form(array $col): bool
{
    return !admin_col_is_system($col);
}

function admin_column_input_kind(array $meta, array $col): string
{
    $name = $col['name'];
    if ($name === 'password_hash') {
        return 'password';
    }
    if (isset($meta['fks_by_col'][$name])) {
        return 'fk';
    }
    if (isset($meta['check_options'][$name]) && !$col['bool']) {
        return 'select';
    }
    if ($col['bool']) {
        return 'bool';
    }
    $t = $col['data_type'];
    if (in_array($t, ['tinyint', 'smallint', 'mediumint', 'int', 'bigint'], true)) {
        return 'int';
    }
    if (in_array($t, ['decimal', 'numeric', 'float', 'double', 'real'], true)) {
        return 'decimal';
    }
    if ($t === 'date') {
        return 'date';
    }
    if (in_array($t, ['datetime', 'timestamp'], true)) {
        return 'datetime';
    }
    if ($t === 'time') {
        return 'time';
    }
    if (in_array($t, ['text', 'tinytext', 'mediumtext', 'longtext'], true)) {
        return 'textarea';
    }
    if (in_array($t, ['char', 'varchar'], true)) {
        return ($col['max_len'] !== null && $col['max_len'] > 255) ? 'textarea' : 'text';
    }
    return 'text';
}

/** ค่า DEFAULT ที่เป็น literal (ใช้ prefills ฟอร์มตอนสร้างแถว) */
function admin_default_prefill(array $col): string
{
    $d = $col['default'];
    if ($d === null) {
        return '';
    }
    if (preg_match("/^'(.*)'$/s", (string)$d, $m)) {
        return str_replace("''", "'", $m[1]);
    }
    if (preg_match('/^-?\d+(?:\.\d+)?$/', (string)$d)) {
        return (string)$d;
    }
    return '';
}

/** ตัวเลือกของ dropdown จาก CHECK แสดงชื่อไทยถ้ามี */
function admin_option_label(string $col, string $value): string
{
    if ($col === 'status') {
        return status_label($value) . ' (' . $value . ')';
    }
    if ($col === 'role') {
        return role_label($value) . ' (' . $value . ')';
    }
    if ($col === 'section_code') {
        $names = [
            '2.2-SUCCESS'  => '2.2 ผลสำเร็จจากการจัดการเรียนรู้',
            '2.2-PROBLEM'  => '2.2 ปัญหาและอุปสรรค',
            '2.3-SOLUTION' => '2.3 แนวทางแก้ไขปัญหา',
            '3-SUGGESTION' => '3 ข้อเสนอแนะ',
        ];
        return ($names[$value] ?? $value) . ' (' . $value . ')';
    }
    return $value;
}

/* =====================================================================
 *  ป้ายชื่อแถวสำหรับ FK / dropdown
 * ===================================================================== */

function admin_row_label(string $table, array $row, bool $withId = false): string
{
    $label = '';
    $idCol = null;
    switch ($table) {
        case 'TBTeacher':
            $label = trim(($row['prefix'] ?? '') . ' ' . ($row['teacher_name'] ?? ''));
            $idCol = 'teacher_id';
            break;
        case 'TBUsers':
            $label = (string)($row['username'] ?? '');
            $idCol = 'user_id';
            break;
        case 'TBSubject':
            $label = trim(($row['subject_id'] ?? '') . ' ' . ($row['subject_name'] ?? ''));
            $idCol = 'subject_id';
            break;
        case 'TBDepartment':
            $label = (string)($row['dept_name'] ?? '');
            $idCol = 'dept_id';
            break;
        case 'TBSubjectType':
            $label = (string)($row['subject_type_name'] ?? '');
            $idCol = 'subject_type_id';
            break;
        case 'TBReport':
            $label = 'รายงาน ' . ($row['report_id'] ?? '?')
                . (isset($row['semester']) ? ' · ภาคเรียนที่ ' . (int)$row['semester'] : '')
                . ' · ' . status_label((string)($row['status'] ?? ''));
            $idCol = 'report_id';
            break;
        case 'TBTeaching':
            $label = 'รายการสอน ' . ($row['teaching_id'] ?? '?');
            $idCol = 'teaching_id';
            break;
        case 'TBSupervision':
            $label = 'การนิเทศ ' . ($row['supervision_id'] ?? '?');
            $idCol = 'supervision_id';
            break;
        case 'TBActivity':
            $label = 'กิจกรรม ' . ($row['report_id'] ?? '?');
            $idCol = 'report_id';
            break;
        case 'TBSeminar':
            $label = 'การพัฒนาตนเอง ' . ($row['report_id'] ?? '?');
            $idCol = 'report_id';
            break;
        case 'TBReflection':
            $label = 'ข้อสะท้อนผล ' . ($row['report_id'] ?? '?');
            $idCol = 'report_id';
            break;
    }
    if ($label === '') {
        foreach (['dept_name', 'subject_type_name', 'type_name', 'teacher_name',
                  'subject_name', 'username', 'name'] as $cand) {
            if (isset($row[$cand]) && trim((string)$row[$cand]) !== '') {
                $label = (string)$row[$cand];
                break;
            }
        }
    }
    if ($label === '') {
        $first = reset($row);
        $label = (is_scalar($first) ? (string)$first : '?');
    }
    if ($withId && $idCol !== null && isset($row[$idCol])) {
        $label .= ' (' . $row[$idCol] . ')';
    }
    return $label;
}

/** [รหัสอ้างอิง => ป้ายชื่อ] ของ FK คอลัมน์หนึ่ง (แคชต่อ request) */
function admin_fk_map(array $meta, string $col): array
{
    static $cache = [];
    $fk = $meta['fks_by_col'][$col] ?? null;
    if (!$fk) {
        return [];
    }
    $refTable = $fk['ref_table'];
    $refCol   = $fk['ref_columns'][0];
    $cacheKey = $refTable . '.' . $refCol;
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }
    $refMeta = admin_table_meta($refTable);
    if (!$refMeta || !isset($refMeta['columns'][$refCol])) {
        return [];
    }
    $rows = all('SELECT * FROM ' . admin_ident($refTable) . ' ORDER BY ' . admin_ident($refCol));
    $map = [];
    foreach ($rows as $r) {
        $map[(string)$r[$refCol]] = admin_row_label($refTable, $r);
    }
    asort($map, SORT_NATURAL | SORT_FLAG_CASE);
    return $cache[$cacheKey] = $map;
}

/* =====================================================================
 *  Primary key / ค้นหาแถว
 * ===================================================================== */

/** ดึงค่า PK จาก request (pk[col]=value) - ต้องครบทุกคอลัมน์ ไม่งั้นคืน null */
function admin_pk_from(array $meta, $raw): ?array
{
    $pk = [];
    if (!is_array($raw) || $meta['pk'] === []) {
        return null;
    }
    foreach ($meta['pk'] as $col) {
        if (!isset($raw[$col]) || is_array($raw[$col]) || (string)$raw[$col] === '') {
            return null;
        }
        $pk[$col] = (string)$raw[$col];
    }
    return $pk;
}

function admin_row_pk(array $meta, array $row): array
{
    $pk = [];
    foreach ($meta['pk'] as $col) {
        $pk[$col] = (string)($row[$col] ?? '');
    }
    return $pk;
}

function admin_pk_key(array $meta, array $pk): string
{
    $parts = [];
    foreach ($meta['pk'] as $col) {
        $parts[] = $col . '=' . ($pk[$col] ?? '');
    }
    return implode(', ', $parts);
}

function admin_find_row(array $meta, array $pk): ?array
{
    if ($meta['pk'] === []) {
        return null;
    }
    $where = [];
    $params = [];
    foreach ($meta['pk'] as $col) {
        $where[] = admin_ident($col) . ' = ?';
        $params[] = $pk[$col] ?? '';
    }
    $row = one(
        'SELECT * FROM ' . admin_ident($meta['name']) . ' WHERE ' . implode(' AND ', $where) . ' LIMIT 1',
        $params
    );
    return $row ?: null;
}

function admin_table_count(string $name): int
{
    $meta = admin_table_meta($name);
    if (!$meta) {
        return 0;
    }
    return (int)scalar('SELECT COUNT(*) FROM ' . admin_ident($meta['name']));
}

/* =====================================================================
 *  ค้นหา + แบ่งหน้า (Table Browser)
 * ===================================================================== */

function admin_search_columns(array $meta): array
{
    $cols = [];
    foreach ($meta['column_order'] as $cn) {
        $c = $meta['columns'][$cn];
        if ($cn === 'password_hash' || $cn === 'password') {
            continue; // ไม่ค้นหาในคอลัมน์รหัสผ่าน
        }
        if (in_array($c['data_type'], ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'enum', 'set'], true)) {
            $cols[] = $cn;
        }
    }
    return $cols;
}

function admin_browse(array $meta, string $q, string $sort, string $dir, int $page, int $perPage = 50): array
{
    $q = trim($q);
    if ($perPage < 10 || $perPage > 200) {
        $perPage = 50;
    }
    // เรียงลำดับ: ต้องเป็นคอลัมน์จริงเท่านั้น
    if ($sort === '' || !isset($meta['columns'][$sort])) {
        $sort = $meta['pk'][0] ?? ($meta['column_order'][0] ?? '');
    }
    $dir = strtolower($dir) === 'desc' ? 'desc' : 'asc';

    $where = '';
    $params = [];
    if ($q !== '') {
        $ors = [];
        $like = '%' . addcslashes($q, '\\%_') . '%';
        foreach (admin_search_columns($meta) as $col) {
            $ors[] = admin_ident($col) . ' LIKE ?';
            $params[] = $like;
        }
        foreach ($meta['pk'] as $col) {
            $ors[] = admin_ident($col) . ' = ?';
            $params[] = $q;
        }
        if (!$ors) {
            $ors[] = '1 = 0'; // ไม่มีคอลัมน์ให้ค้นหา
        }
        $where = ' WHERE (' . implode(' OR ', $ors) . ')';
    }

    $total = (int)scalar('SELECT COUNT(*) FROM ' . admin_ident($meta['name']) . $where, $params);
    $pages = max(1, (int)ceil($total / $perPage));
    $page  = max(1, min($page, $pages));
    $offset = ($page - 1) * $perPage;

    $order = '';
    if ($sort !== '') {
        $dirSql = $dir === 'desc' ? ' DESC' : ' ASC';
        if (!empty($meta['generated_pk']) && $meta['pk'] === [$sort]) {
            $order = ' ORDER BY CHAR_LENGTH(' . admin_ident($sort) . ')' . $dirSql
                . ', ' . admin_ident($sort) . $dirSql;
        } else {
            $order = ' ORDER BY ' . admin_ident($sort) . $dirSql;
        }
    }
    $rows = all(
        'SELECT * FROM ' . admin_ident($meta['name']) . $where . $order
        . ' LIMIT ' . (int)$perPage . ' OFFSET ' . (int)$offset,
        $params
    );

    return [
        'rows'     => $rows,
        'total'    => $total,
        'pages'    => $pages,
        'page'     => $page,
        'per_page' => $perPage,
        'sort'     => $sort,
        'dir'      => $dir,
        'q'        => $q,
    ];
}

/* =====================================================================
 *  สถิติภาพรวม
 * ===================================================================== */

function admin_schema_stats(): array
{
    $tables = 0;
    $views = 0;
    $rows = 0;
    $bytes = 0;
    foreach (admin_schema_list() as $t) {
        if ($t['TABLE_TYPE'] === 'VIEW') {
            $views++;
            continue;
        }
        if (in_array((string)$t['TABLE_NAME'], admin_internal_tables(), true)) {
            continue;
        }
        $tables++;
        $rows  += admin_table_count((string)$t['TABLE_NAME']);
        $bytes += (int)$t['DATA_LENGTH'] + (int)$t['INDEX_LENGTH'];
    }
    $triggers = (int)scalar('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?', [DB_NAME]);
    return [
        'tables'   => $tables,
        'views'    => $views,
        'triggers' => $triggers,
        'rows'     => $rows,
        'bytes'    => $bytes,
    ];
}

/* =====================================================================
 *  บันทึก / แก้ไข / ลบ (CRUD)
 * ===================================================================== */

/**
 * ตรวจและแปลงค่าจากฟอร์ม → [คอลัมน์ => ค่าที่พร้อมบันทึก]
 * (คอลัมน์ที่เว้นว่างและมี DEFAULT จะไม่ถูกรวมในตอนสร้าง เพื่อให้ DB ใช้ค่าเริ่มต้น)
 */
function admin_collect_input(array $meta, string $mode, array $input, array &$errors): array
{
    $data = [];
    foreach ($meta['column_order'] as $name) {
        $col = $meta['columns'][$name];
        if ($name === 'password_hash' || $name === 'password' || !admin_col_is_form($col)) {
            continue;
        }
        if ($mode === 'edit' && in_array($name, $meta['pk'], true)) {
            continue; // แก้ PK ไม่ได้
        }

        $raw = $input[$name] ?? '';
        if (is_array($raw)) {
            $raw = '';
        }
        $raw   = trim((string)$raw);
        $label = admin_col_label($name) . ' (' . $name . ')';
        $kind  = admin_column_input_kind($meta, $col);

        if ($raw === '') {
            if ($col['nullable']) {
                $data[$name] = null;
                continue;
            }
            if ($mode === 'create' && $col['has_default']) {
                continue; // ให้ DB ใช้ DEFAULT
            }
            $errors[] = "กรุณากรอก {$label}";
            continue;
        }

        if ($kind === 'bool') {
            if ($raw !== '0' && $raw !== '1') {
                $errors[] = "{$label} ต้องเป็น 0 หรือ 1";
                continue;
            }
            $data[$name] = (int)$raw;
            continue;
        }
        if ($kind === 'select') {
            $opts = $meta['check_options'][$name] ?? [];
            if (!in_array($raw, $opts, true)) {
                $errors[] = "{$label} ไม่อยู่ในตัวเลือกที่อนุญาต";
                continue;
            }
            $data[$name] = $raw;
            continue;
        }
        if ($kind === 'fk') {
            $fk = $meta['fks_by_col'][$name];
            $exists = scalar(
                'SELECT 1 FROM ' . admin_ident($fk['ref_table'])
                . ' WHERE ' . admin_ident($fk['ref_columns'][0]) . ' = ? LIMIT 1',
                [$raw]
            );
            if ($exists === null) {
                $errors[] = "{$label} ไม่พบข้อมูลอ้างอิงรหัส {$raw}";
                continue;
            }
            $data[$name] = $raw;
            continue;
        }
        if ($kind === 'int') {
            if (!preg_match('/^-?\d+$/', $raw)) {
                $errors[] = "{$label} ต้องเป็นจำนวนเต็ม";
                continue;
            }
            $data[$name] = (int)$raw;
            continue;
        }
        if ($kind === 'decimal') {
            if (!is_numeric($raw)) {
                $errors[] = "{$label} ต้องเป็นตัวเลข";
                continue;
            }
            $data[$name] = $raw;
            continue;
        }
        if ($kind === 'date') {
            $d = DateTime::createFromFormat('!Y-m-d', $raw);
            if (!$d || $d->format('Y-m-d') !== $raw) {
                $errors[] = "{$label} ต้องเป็นวันที่รูปแบบ ค.ศ. YYYY-MM-DD";
                continue;
            }
            $data[$name] = $raw;
            continue;
        }
        if ($kind === 'datetime') {
            $norm = str_replace('T', ' ', $raw);
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $norm)) {
                $norm .= ':00';
            }
            $d = DateTime::createFromFormat('!Y-m-d H:i:s', $norm);
            if (!$d || $d->format('Y-m-d H:i:s') !== $norm) {
                $errors[] = "{$label} ต้องเป็นวันเวลา รูปแบบ YYYY-MM-DD HH:MM:SS";
                continue;
            }
            $data[$name] = $norm;
            continue;
        }
        if ($kind === 'time') {
            if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $raw)) {
                $errors[] = "{$label} ต้องเป็นเวลา รูปแบบ HH:MM:SS";
                continue;
            }
            $data[$name] = strlen($raw) === 5 ? $raw . ':00' : $raw;
            continue;
        }
        // ข้อความทั่วไป
        if ($col['max_len'] !== null && mb_strlen($raw, 'UTF-8') > $col['max_len']) {
            $errors[] = "{$label} ยาวเกิน {$col['max_len']} ตัวอักษร";
            continue;
        }
        $data[$name] = $raw;
    }

    // รหัสผ่าน (TBUsers): รับรหัสใหม่แล้วแฮช ไม่แก้คอลัมน์ password ตรง ๆ
    if ($meta['name'] === 'TBUsers') {
        $pw = (string)($input['password_new'] ?? '');
        if ($mode === 'create') {
            if (strlen($pw) < 8) {
                $errors[] = 'กรุณากำหนดรหัสผ่านเริ่มต้นอย่างน้อย 8 ตัวอักษร';
            } else {
                $data['password'] = password_hash($pw, PASSWORD_DEFAULT);
            }
        } elseif ($pw !== '') {
            if (strlen($pw) < 8) {
                $errors[] = 'รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร';
            } else {
                $data['password'] = password_hash($pw, PASSWORD_DEFAULT);
            }
        }
    }
    return $data;
}

function admin_insert_row(array $meta, array $data): array
{
    if (!empty($meta['generated_pk']) && count($meta['pk']) === 1) {
        $pkCol = $meta['pk'][0];
        $prefix = id_prefix($meta['name']);
        if ($prefix !== null && !array_key_exists($pkCol, $data)) {
            $data[$pkCol] = id_next($prefix);
        }
    }
    $cols = array_keys($data);
    $sql  = 'INSERT INTO ' . admin_ident($meta['name']);
    if ($cols) {
        $sql .= ' (' . implode(', ', array_map('admin_ident', $cols)) . ') VALUES ('
              . implode(', ', array_fill(0, count($cols), '?')) . ')';
    } else {
        $sql .= ' () VALUES ()';
    }
    q($sql, array_values($data));
    $pk = [];
    foreach ($meta['pk'] as $pkCol) {
        if (array_key_exists($pkCol, $data)) {
            $pk[$pkCol] = (string)$data[$pkCol];
        }
    }
    if (count($pk) === count($meta['pk']) && $meta['pk'] !== []) {
        $row = admin_find_row($meta, $pk);
        if ($row) {
            return [$pk, $row];
        }
    }
    return [$pk, $data];
}

function admin_update_row(array $meta, array $pk, array $data): array
{
    if ($data) {
        $sets = [];
        $params = [];
        foreach ($data as $col => $val) {
            $sets[] = admin_ident($col) . ' = ?';
            $params[] = $val;
        }
        foreach ($meta['pk'] as $pkCol) {
            $params[] = $pk[$pkCol];
        }
        q(
            'UPDATE ' . admin_ident($meta['name']) . ' SET ' . implode(', ', $sets)
            . ' WHERE ' . implode(' AND ', array_map(fn($c) => admin_ident($c) . ' = ?', $meta['pk']))
            . ' LIMIT 1',
            $params
        );
    }
    return admin_find_row($meta, $pk) ?? [];
}

function admin_delete_row(array $meta, array $pk): void
{
    $params = [];
    foreach ($meta['pk'] as $col) {
        $params[] = $pk[$col] ?? '';
    }
    q(
        'DELETE FROM ' . admin_ident($meta['name'])
        . ' WHERE ' . implode(' AND ', array_map(fn($c) => admin_ident($c) . ' = ?', $meta['pk']))
        . ' LIMIT 1',
        $params
    );
}

/** ตารางลูกที่จะถูกลบตามเมื่อลบแถวนี้ (ON DELETE CASCADE) */
function admin_cascade_children(string $table): array
{
    $rows = all(
        "SELECT TABLE_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS
          WHERE CONSTRAINT_SCHEMA = ? AND REFERENCED_TABLE_NAME = ? AND DELETE_RULE = 'CASCADE'
          ORDER BY TABLE_NAME",
        [DB_NAME, $table]
    );
    return array_map(fn($r) => (string)$r['TABLE_NAME'], $rows);
}

/** แปลงข้อผิดพลาดจากฐานข้อมูลเป็นข้อความไทยที่อ่านง่าย */
function admin_db_error(Throwable $e): string
{
    $code = 0;
    $msg  = $e->getMessage();
    if ($e instanceof PDOException && isset($e->errorInfo[1])) {
        $code = (int)$e->errorInfo[1];
    }
    $map = [
        1062 => 'ข้อมูลซ้ำกับที่มีอยู่แล้ว (คอลัมน์ที่มีค่าต้องไม่ซ้ำ)',
        1048 => 'มีคอลัมน์ที่จำเป็นต้องมีค่าแต่ยังเว้นว่างอยู่',
        1451 => 'ลบหรือแก้ไขไม่ได้ เพราะมีข้อมูลอื่นอ้างอิงแถวนี้อยู่ (foreign key)',
        1452 => 'ข้อมูลอ้างอิงไม่มีอยู่จริง หรือถูกลบไปแล้ว (foreign key)',
        4025 => 'ข้อมูลไม่ผ่านเงื่อนไขความถูกต้องของฐานข้อมูล (CHECK constraint)',
        3819 => 'ข้อมูลไม่ผ่านเงื่อนไขความถูกต้องของฐานข้อมูล (CHECK constraint)',
        1264 => 'ค่าตัวเลขเกินช่วงที่คอลัมน์รองรับ',
        1265 => 'ข้อมูลถูกตัดทอน ไม่ตรงกับชนิดข้อมูลของคอลัมน์',
        1366 => 'รูปแบบข้อมูลไม่ถูกต้องสำหรับชนิดของคอลัมน์',
        1292 => 'รูปแบบวันที่/ตัวเลขไม่ถูกต้อง',
        1406 => 'ข้อมูลยาวเกินขนาดของคอลัมน์',
    ];
    $text = $map[$code] ?? 'ฐานข้อมูลปฏิเสธคำสั่ง';
    $detail = '';
    if ($code === 4025 || $code === 3819) {
        if (preg_match("/constraint '([^']+)'/i", $msg, $m)) {
            $detail = ' - ' . $m[1];
        } elseif (preg_match('/CONSTRAINT `([^`]+)`/i', $msg, $m)) {
            $detail = ' - ' . $m[1];
        }
    }
    return $text . $detail;
}

/* =====================================================================
 *  Audit log
 * ===================================================================== */

/** ปกปิดข้อมูลอ่อนไหวก่อนบันทึกลง audit */
function admin_audit_redact(string $table, ?array $row): ?array
{
    if ($row === null) {
        return null;
    }
    if ($table === 'TBUsers' && array_key_exists('password', $row)) {
        $row['password'] = '[ปกปิด]';
    }
    if ($table === 'TBUsers' && array_key_exists('password_hash', $row)) {
        $row['password_hash'] = '[ปกปิด]';
    }
    return $row;
}

function admin_audit(string $action, ?string $table, ?string $rowKey, ?array $before, ?array $after): void
{
    $u = current_user();
    q(
        'INSERT INTO admin_audit_log (audit_id, user_id, username, action, table_name, row_key, before_json, after_json, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [
            id_next('audit'),
            isset($u['user_id']) ? (string)$u['user_id'] : null,
            (string)($u['username'] ?? 'system'),
            $action,
            $table,
            $rowKey,
            $before === null ? null : (string)json_encode($before, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $after === null ? null : (string)json_encode($after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]
    );
}

/* =====================================================================
 *  เวลา / ขนาดไฟล์ (เวลาไทย)
 * ===================================================================== */

function admin_bkk(): DateTimeZone
{
    static $tz = null;
    return $tz ??= new DateTimeZone('Asia/Bangkok');
}

function admin_now_bkk(): DateTimeImmutable
{
    return new DateTimeImmutable('now', admin_bkk());
}

/** แสดงเวลาจาก timestamp (วินาที) เป็นวันที่ไทยแบบสั้น: 19/12/2569 20:45 */
function admin_format_ts(int $ts, bool $withTime = true): string
{
    $d = (new DateTimeImmutable('@' . $ts))->setTimezone(admin_bkk());
    return $d->format('j/n/') . ((int)$d->format('Y') + 543) . ($withTime ? ' ' . $d->format('H:i') : '');
}

function admin_format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1024 * 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return number_format($bytes / (1024 * 1024), 2) . ' MB';
}

function admin_format_datetime(?string $dt): string
{
    if ($dt === null || $dt === '') {
        return '-';
    }
    $ts = strtotime($dt);
    if ($ts === false) {
        return $dt;
    }
    return date('j/n/', $ts) . (date('Y', $ts) + 543) . ' ' . date('H:i:s', $ts);
}

/* =====================================================================
 *  BACKUP - สร้างไฟล์ .sql (โครงสร้าง + ข้อมูล + VIEW + TRIGGER)
 * ===================================================================== */

/** โฟลเดอร์เก็บไฟล์สำรอง (นอก webroot) - สร้างถ้ายังไม่มี */
function admin_backup_dir(): string
{
    $dir = rtrim(BACKUP_DIR, '/\\');
    if (!is_dir($dir)) {
        if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('สร้างโฟลเดอร์เก็บไฟล์สำรองไม่ได้ ' . $dir
                . ' - ตรวจสิทธิ์เขียนของ PHP หรือตั้งค่า BACKUP_DIR ใน inc/config.php');
        }
        @chmod($dir, 0775);
    }
    if (!is_writable($dir)) {
        throw new RuntimeException('โฟลเดอร์เก็บไฟล์สำรองเขียนไม่ได้ ' . $dir
            . ' - ตรวจสิทธิ์ของโฟลเดอร์ (PHP ต้องเขียนไฟล์ได้)');
    }
    return $dir;
}

/** ลบไฟล์ pending ที่ค้างเกิน 1 ชั่วโมง */
function admin_pending_cleanup(int $maxAge = 3600): void
{
    try {
        $dir = admin_backup_dir();
    } catch (Throwable $e) {
        return;
    }
    foreach (scandir($dir) ?: [] as $f) {
        if (preg_match(ADMIN_PENDING_RE, $f)) {
            $p = $dir . '/' . $f;
            if (is_file($p) && (time() - (int)filemtime($p)) > $maxAge) {
                @unlink($p);
            }
        }
    }
}

function admin_backup_name(string $kind): string
{
    if (!in_array($kind, ['backup', 'before-restore'], true)) {
        throw new InvalidArgumentException('ชนิดไฟล์สำรองไม่ถูกต้อง');
    }
    return 'benjama-' . $kind . '-' . admin_now_bkk()->format('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sql';
}

/** รายการไฟล์สำรอง เรียงใหม่สุดก่อน */
function admin_backup_list(): array
{
    try {
        $dir = admin_backup_dir();
    } catch (Throwable $e) {
        return [];
    }
    $out = [];
    foreach (scandir($dir) ?: [] as $f) {
        if (!preg_match(ADMIN_BACKUP_RE, $f)) {
            continue;
        }
        $p = $dir . '/' . $f;
        if (!is_file($p)) {
            continue;
        }
        $kind  = strpos($f, '-before-restore-') !== false ? 'auto' : 'manual';
        $stamp = preg_match('/-(\d{8})-(\d{6})-[a-f0-9]{8}\.sql$/', $f, $m) ? $m[1] . '-' . $m[2] : '';
        $dt = $stamp !== '' ? DateTimeImmutable::createFromFormat('!Ymd-His', $stamp, admin_bkk()) : false;
        $out[] = [
            'name'    => $f,
            'size'    => (int)filesize($p),
            'kind'    => $kind,
            'created' => $dt ? $dt->getTimestamp() : (int)filemtime($p),
            'mtime'   => (int)filemtime($p),
        ];
    }
    usort($out, fn($a, $b) => $b['created'] <=> $a['created'] ?: strcmp($b['name'], $a['name']));
    return $out;
}

/** เก็บไฟล์ล่าสุดตาม BACKUP_KEEP (ไฟล์เก่ากว่าจะถูกลบ) */
function admin_backup_prune(): void
{
    $keep = max(1, (int)BACKUP_KEEP);
    $files = admin_backup_list();
    foreach (array_slice($files, $keep) as $f) {
        $p = admin_backup_dir() . '/' . $f['name'];
        if (is_file($p)) {
            @unlink($p);
        }
    }
    admin_pending_cleanup();
}

/** path ของไฟล์สำรองเดิม (ตรวจชื่อ + path ต้องอยู่ในโฟลเดอร์สำรองจริง) */
function admin_backup_path(string $name): string
{
    if (!preg_match(ADMIN_BACKUP_RE, $name)) {
        throw new RuntimeException('ชื่อไฟล์สำรองไม่ถูกต้อง');
    }
    $dir = realpath(admin_backup_dir());
    $real = $dir !== false ? realpath($dir . '/' . $name) : false;
    if ($real === false || strpos($real, $dir . DIRECTORY_SEPARATOR) !== 0 || !is_file($real)) {
        throw new RuntimeException('ไม่พบไฟล์สำรองที่ระบุ');
    }
    return $real;
}

/** ตัด DEFINER=`user`@`host` ออกจาก VIEW/TRIGGER เพื่อให้กู้คืนด้วยบัญชีใดก็ได้ */
function admin_strip_definer(string $sql): string
{
    $sql = (string)preg_replace('/\s+DEFINER\s*=\s*`[^`]*`@`[^`]*`/i', '', $sql);
    $sql = (string)preg_replace('/\s+DEFINER\s*=\s*\'[^\']*\'@\'[^\']*\'/i', '', $sql);
    $sql = (string)preg_replace('/\s+DEFINER\s*=\s*[A-Za-z0-9_]+@[A-Za-z0-9_.%]+/i', '', $sql);
    return $sql;
}

/** สร้างข้อความ SQL dump ของฐานข้อมูลทั้งหมด (ยกเว้นตารางภายใน admin_audit_log) */
function admin_export_sql(): array
{
    $pdo = db();
    $tables = all(
        "SELECT TABLE_NAME FROM information_schema.TABLES
          WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME <> ?
          ORDER BY TABLE_NAME",
        [DB_NAME, ADMIN_AUDIT_TABLE]
    );
    $views = all('SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME', [DB_NAME]);
    $triggers = all('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ? ORDER BY TRIGGER_NAME', [DB_NAME]);

    $meta = [
        'tables'     => count($tables),
        'views'      => count($views),
        'triggers'   => count($triggers),
        'rows'       => 0,
        'created_at' => admin_now_bkk()->format('Y-m-d H:i:s'),
    ];

    $lines = [];
    $lines[] = '-- BENJAMA-BACKUP v2';
    $lines[] = '-- META: ' . json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $lines[] = '-- ระบบรายงานการใช้หลักสูตรสถานศึกษา · โรงเรียนเบญจมานุสรณ์';
    $lines[] = '-- ฐานข้อมูล: ' . DB_NAME . ' · สร้างเมื่อ ' . $meta['created_at'] . ' (เวลาไทย)';
    $lines[] = '-- คำเตือน: ไฟล์นี้มีข้อมูลทั้งหมดของระบบ รวมถึงรหัสผ่านที่ถูกแฮชแล้ว - ห้ามเผยแพร่';
    $lines[] = '-- หมายเหตุ: ไม่รวมตาราง admin_audit_log (ประวัติการจัดการฐานข้อมูลจะคงอยู่หลังกู้คืน) · รวมตาราง id_sequence (ตัวนับรหัสของแต่ละตาราง) ไว้ในไฟล์';
    $lines[] = 'SET NAMES utf8mb4;';
    $lines[] = 'SET FOREIGN_KEY_CHECKS = 0;';
    $lines[] = 'SET UNIQUE_CHECKS = 0;';

    $totalRows = 0;
    foreach ($tables as $t) {
        $name = (string)$t['TABLE_NAME'];
        $metaT = admin_table_meta($name);
        if (!$metaT || $metaT['is_view']) {
            throw new RuntimeException("อ่านโครงสร้างตาราง {$name} ไม่สำเร็จ");
        }
        $ident = admin_ident($name);
        $createRow = all('SHOW CREATE TABLE ' . $ident);
        if (!$createRow) {
            throw new RuntimeException("อ่านโครงสร้างตาราง {$name} ไม่สำเร็จ");
        }
        $createSql = (string)array_values($createRow[0])[1];

        $lines[] = '';
        $lines[] = '-- ------------------------------------------------------------';
        $lines[] = '-- ตาราง: ' . $name . ' - ' . $metaT['label'];
        $lines[] = 'DROP TABLE IF EXISTS ' . $ident . ';';
        $lines[] = rtrim($createSql, ';') . ';';

        $cols = [];
        foreach ($metaT['column_order'] as $cn) {
            if (!$metaT['columns'][$cn]['generated']) {
                $cols[] = $cn;
            }
        }
        if (!$cols) {
            continue;
        }
        $colList = implode(', ', array_map('admin_ident', $cols));
        $st = $pdo->query('SELECT ' . $colList . ' FROM ' . $ident);
        $batch = [];
        $batchBytes = 0;
        $flush = function () use (&$batch, &$batchBytes, &$lines, &$totalRows, $ident, $colList) {
            if (!$batch) {
                return;
            }
            $lines[] = 'INSERT INTO ' . $ident . ' (' . $colList . ') VALUES';
            $lines[] = implode(",\n", $batch) . ';';
            $totalRows += count($batch);
            $batch = [];
            $batchBytes = 0;
        };
        while (($r = $st->fetch(PDO::FETCH_NUM)) !== false) {
            $vals = [];
            foreach ($r as $v) {
                $vals[] = $v === null ? 'NULL' : $pdo->quote((string)$v);
            }
            $line = '(' . implode(', ', $vals) . ')';
            $batch[] = $line;
            $batchBytes += strlen($line);
            if (count($batch) >= 50 || $batchBytes >= 512 * 1024) {
                $flush();
            }
        }
        $flush();
    }

    foreach ($views as $v) {
        $name = (string)$v['TABLE_NAME'];
        $row = all('SHOW CREATE VIEW ' . admin_ident($name));
        if (!$row) {
            throw new RuntimeException("อ่านโครงสร้าง VIEW {$name} ไม่สำเร็จ");
        }
        $createSql = admin_strip_definer((string)($row[0]['Create View'] ?? array_values($row[0])[1]));
        $lines[] = '';
        $lines[] = '-- VIEW: ' . $name;
        $lines[] = 'DROP VIEW IF EXISTS ' . admin_ident($name) . ';';
        $lines[] = rtrim($createSql, ';') . ';';
    }

    foreach ($triggers as $tg) {
        $name = (string)$tg['TRIGGER_NAME'];
        $row = all('SHOW CREATE TRIGGER ' . admin_ident($name));
        if (!$row) {
            throw new RuntimeException("อ่านโครงสร้าง TRIGGER {$name} ไม่สำเร็จ");
        }
        $r0 = $row[0];
        $createSql = (string)($r0['SQL Original Statement'] ?? $r0['Create Trigger'] ?? '');
        if ($createSql === '') {
            throw new RuntimeException("อ่านโครงสร้าง TRIGGER {$name} ไม่สำเร็จ");
        }
        $createSql = admin_strip_definer($createSql);
        $lines[] = '';
        $lines[] = '-- TRIGGER: ' . $name;
        $lines[] = 'DROP TRIGGER IF EXISTS ' . admin_ident($name) . ';';
        $lines[] = rtrim($createSql, ';') . ';';
    }

    $lines[] = '';
    $lines[] = 'SET UNIQUE_CHECKS = 1;';
    $lines[] = 'SET FOREIGN_KEY_CHECKS = 1;';
    $lines[] = '-- END BENJAMA-BACKUP';

    $meta['rows'] = $totalRows;
    $lines[1] = '-- META: ' . json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return ['sql' => implode("\n", $lines) . "\n", 'meta' => $meta];
}

/** สร้างไฟล์สำรองใหม่แล้วคืนข้อมูลไฟล์ */
function admin_create_backup(string $kind = 'backup'): array
{
    $dir = admin_backup_dir();
    admin_pending_cleanup();
    $export = admin_export_sql();
    $name = admin_backup_name($kind);
    $tmp  = $dir . '/.' . $name . '.part';
    $final = $dir . '/' . $name;

    $written = @file_put_contents($tmp, $export['sql'], LOCK_EX);
    if ($written === false) {
        throw new RuntimeException('เขียนไฟล์สำรองไม่สำเร็จ - ตรวจสิทธิ์เขียนโฟลเดอร์ ' . $dir);
    }
    @chmod($tmp, 0600); // ไฟล์สำรองมีข้อมูลอ่อนไหว: อ่าน/เขียนได้เฉพาะเจ้าของไฟล์
    if (!@rename($tmp, $final)) {
        @unlink($tmp);
        throw new RuntimeException('บันทึกไฟล์สำรองไม่สำเร็จ');
    }
    admin_backup_prune();

    $export['name']  = $name;
    $export['path']  = $final;
    $export['size']  = (int)filesize($final);
    $export['kind']  = $kind;
    return $export;
}

/* =====================================================================
 *  RESTORE - ตรวจไฟล์ + เขียนทับทั้งชุด
 * ===================================================================== */

/**
 * แยกไฟล์ SQL เป็นคำสั่งย่อย (รองรับ '...' , "..." , `...` , คอมเมนต์ -- และ # )
 * ไฟล์ที่ระบบสร้างไม่มี DELIMITER/trigger แบบหลายคำสั่ง จึงไม่ต้องรองรับ DELIMITER
 */
function admin_sql_split(string $sql): array
{
    $out = [];
    $buf = '';
    $len = strlen($sql);
    $state = 'normal';
    $flush = function () use (&$buf, &$out) {
        $s = trim($buf);
        if ($s !== '') {
            $out[] = $s;
        }
        $buf = '';
    };
    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $nx = $i + 1 < $len ? $sql[$i + 1] : '';
        if ($state === 'normal') {
            if ($ch === '-' && $nx === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]) || $sql[$i + 2] === '-')) {
                $nl = strpos($sql, "\n", $i);
                if ($nl === false) {
                    break;
                }
                $i = $nl;
                $buf .= "\n";
                continue;
            }
            if ($ch === '#') {
                $nl = strpos($sql, "\n", $i);
                if ($nl === false) {
                    break;
                }
                $i = $nl;
                $buf .= "\n";
                continue;
            }
            if ($ch === '/' && $nx === '*') {
                $state = 'block';
                $buf .= '/*';
                $i++;
                continue;
            }
            if ($ch === "'") {
                $state = 'sq';
                $buf .= $ch;
                continue;
            }
            if ($ch === '"') {
                $state = 'dq';
                $buf .= $ch;
                continue;
            }
            if ($ch === '`') {
                $state = 'bt';
                $buf .= $ch;
                continue;
            }
            if ($ch === ';') {
                $flush();
                continue;
            }
            $buf .= $ch;
            continue;
        }
        if ($state === 'block') {
            $buf .= $ch;
            if ($ch === '*' && $nx === '/') {
                $buf .= '/';
                $i++;
                $state = 'normal';
            }
            continue;
        }
        $quote = $state === 'sq' ? "'" : ($state === 'dq' ? '"' : '`');
        $buf .= $ch;
        if ($quote !== '`' && $ch === '\\' && $i + 1 < $len) {
            $buf .= $sql[++$i];
            continue;
        }
        if ($ch === $quote) {
            if ($nx === $quote) {
                $buf .= $nx;
                $i++;
                continue;
            }
            $state = 'normal';
        }
    }
    $flush();
    return $out;
}

/**
 * ตรวจไฟล์สำรองและแยกคำสั่ง SQL
 * รับเฉพาะไฟล์รูปแบบ -- BENJAMA-BACKUP v2 ที่ระบบสร้างเอง (มีหัวไฟล์ META และ END ครบ)
 * ทุกคำสั่งต้องเป็นรูปแบบที่อนุญาต และห้ามแตะตาราง admin_audit_log
 * ไฟล์รูปแบบ v1 (รหัสตัวเลขเดิม) ไม่เข้ากันกับระบบรหัสข้อความปัจจุบัน
 */
function admin_parse_backup(string $path): array
{
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException('อ่านไฟล์สำรองไม่ได้');
    }
    $size = (int)filesize($path);
    if ($size === 0) {
        throw new RuntimeException('ไฟล์สำรองว่างเปล่า');
    }
    if ($size > ADMIN_MAX_SCAN_FILE) {
        throw new RuntimeException('ไฟล์สำรองมีขนาดใหญ่เกินไป');
    }
    $sql = (string)file_get_contents($path);
    $sql = (string)preg_replace('/^\xEF\xBB\xBF/', '', $sql); // ตัด BOM
    $lines = preg_split('/\r\n|\n|\r/', $sql);
    $headLine = trim((string)($lines[0] ?? ''));
    if ($headLine !== '-- BENJAMA-BACKUP v2') {
        if ($headLine === '-- BENJAMA-BACKUP v1') {
            throw new RuntimeException('ไฟล์สำรองรูปแบบ BENJAMA-BACKUP v1 เก่าเกินไปและไม่เข้ากันกับระบบรหัสข้อมูลปัจจุบัน - ต้องใช้ไฟล์รูปแบบ BENJAMA-BACKUP v2');
        }
        throw new RuntimeException('ไม่ใช่ไฟล์สำรองของระบบนี้ (ไม่พบหัวไฟล์ BENJAMA-BACKUP v2)');
    }
    $meta = null;
    foreach (array_slice($lines, 0, 12) as $ln) {
        if (preg_match('/^-- META: (\{.*\})\s*$/', $ln, $m)) {
            $decoded = json_decode($m[1], true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
            break;
        }
    }
    if (!$meta) {
        throw new RuntimeException('ไฟล์สำรองไม่สมบูรณ์ (ไม่พบข้อมูล META)');
    }
    $nonEmpty = array_values(array_filter(array_map('trim', $lines), fn($l) => $l !== ''));
    if (end($nonEmpty) !== '-- END BENJAMA-BACKUP') {
        throw new RuntimeException('ไฟล์สำรองไม่สมบูรณ์ (ไม่พบเครื่องหมาย END BENJAMA-BACKUP ท้ายไฟล์)');
    }

    $statements = admin_sql_split($sql);
    if (!$statements) {
        throw new RuntimeException('ไม่พบคำสั่ง SQL ในไฟล์สำรอง');
    }

    $tables = [];
    $views = [];
    $triggers = [];
    $inserts = 0;
    foreach ($statements as $stmt) {
        $ok = false;
        $m = [];
        if (preg_match('/^SET (?:NAMES utf8mb4|FOREIGN_KEY_CHECKS = [01]|UNIQUE_CHECKS = [01])$/i', $stmt)) {
            $ok = true;
        } elseif (preg_match('/^DROP TABLE IF EXISTS `([A-Za-z0-9_]+)`$/i', $stmt, $m)) {
            if ($m[1] === ADMIN_AUDIT_TABLE) {
                throw new RuntimeException('ไฟล์สำรองพยายามแก้ตารางภายใน admin_audit_log - ไม่อนุญาต');
            }
            $ok = true;
            $tables[$m[1]] = true;
        } elseif (preg_match('/^CREATE TABLE `([A-Za-z0-9_]+)` \(/i', $stmt, $m)) {
            if ($m[1] === ADMIN_AUDIT_TABLE) {
                throw new RuntimeException('ไฟล์สำรองพยายามแก้ตารางภายใน admin_audit_log - ไม่อนุญาต');
            }
            if ($m[1] === 'TBReport' && !preg_match('/`semester`\s+/i', $stmt)) {
                throw new RuntimeException('ไฟล์สำรองนี้เป็นโครงสร้างฐานข้อมูลรุ่นเดิม (TBReport ไม่มีคอลัมน์ภาคเรียน) จึงไม่สามารถกู้คืนเข้าสู่ระบบรุ่นปัจจุบันได้');
            }
            if (in_array($m[1], ['TBTeaching', 'TBActivity'], true) && preg_match('/`semester`\s+/i', $stmt)) {
                throw new RuntimeException('ไฟล์สำรองนี้เป็นโครงสร้างฐานข้อมูลรุ่นเดิม (' . $m[1] . ' ยังแยกภาคเรียนภายในรายงานเดียว) จึงไม่สามารถกู้คืนเข้าสู่ระบบรุ่นปัจจุบันได้');
            }
            $ok = true;
            $tables[$m[1]] = true;
        } elseif (preg_match('/^INSERT INTO `([A-Za-z0-9_]+)` \(/i', $stmt, $m)) {
            if ($m[1] === ADMIN_AUDIT_TABLE) {
                throw new RuntimeException('ไฟล์สำรองพยายามแก้ตารางภายใน admin_audit_log - ไม่อนุญาต');
            }
            $ok = true;
            $inserts++;
            $tables[$m[1]] = true;
        } elseif (preg_match('/^DROP VIEW IF EXISTS `([A-Za-z0-9_]+)`$/i', $stmt, $m)) {
            if ($m[1] === ADMIN_AUDIT_TABLE) {
                throw new RuntimeException('ไฟล์สำรองพยายามแก้VIEW ภายใน admin_audit_log - ไม่อนุญาต');
            }
            $ok = true;
            $views[$m[1]] = true;
        } elseif (preg_match('/^CREATE(?: OR REPLACE)?(?: ALGORITHM=\w+)?(?: SQL SECURITY \w+)? VIEW `([A-Za-z0-9_]+)` AS /i', $stmt, $m)) {
            if ($m[1] === ADMIN_AUDIT_TABLE || preg_match('/\b' . ADMIN_AUDIT_TABLE . '\b/i', $stmt)) {
                throw new RuntimeException('ไฟล์สำรองพยายามอ้างอิงตารางภายใน admin_audit_log - ไม่อนุญาต');
            }
            $ok = true;
            $views[$m[1]] = true;
        } elseif (preg_match('/^DROP TRIGGER IF EXISTS `([A-Za-z0-9_]+)`$/i', $stmt, $m)) {
            $ok = true;
            $triggers[$m[1]] = true;
        } elseif (preg_match('/^CREATE TRIGGER `?([A-Za-z0-9_]+)`?\s+/i', $stmt, $m)) {
            if (preg_match('/\b' . ADMIN_AUDIT_TABLE . '\b/i', $stmt)) {
                throw new RuntimeException('ไฟล์สำรองพยายามอ้างอิงตารางภายใน admin_audit_log - ไม่อนุญาต');
            }
            $ok = true;
            $triggers[$m[1]] = true;
        }
        if (!$ok) {
            $preview = trim((string)preg_replace('/\s+/', ' ', $stmt));
            throw new RuntimeException('พบคำสั่ง SQL ที่ไม่อนุญาตในไฟล์สำรอง ' . mb_substr($preview, 0, 90));
        }
    }
    if (!$tables) {
        throw new RuntimeException('ไฟล์สำรองไม่มีตารางข้อมูล');
    }
    if ((int)($meta['tables'] ?? -1) !== count($tables)
        || (int)($meta['views'] ?? -1) !== count($views)
        || (int)($meta['triggers'] ?? -1) !== count($triggers)) {
        throw new RuntimeException('ไฟล์สำรองไม่สมบูรณ์ จำนวนตาราง/VIEW/TRIGGER ไม่ตรงกับข้อมูลในไฟล์');
    }

    return [
        'statements'       => $statements,
        'meta'             => $meta,
        'tables'           => array_keys($tables),
        'views'            => array_keys($views),
        'triggers'         => array_keys($triggers),
        'insert_statements' => $inserts,
    ];
}

/**
 * กู้คืนฐานข้อมูลจากไฟล์ที่ parse แล้ว: ลบตาราง/VIEW เดิมทั้งหมด (ยกเว้น admin_audit_log)
 * แล้วรันคำสั่งในไฟล์ตามลำดับ
 */
function admin_restore_parsed(array $parsed): void
{
    $pdo = db();
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $pdo->exec('SET UNIQUE_CHECKS = 0');
    try {
        foreach (all('SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?', [DB_NAME]) as $v) {
            $pdo->exec('DROP VIEW IF EXISTS ' . admin_ident((string)$v['TABLE_NAME']));
        }
        foreach (all(
            "SELECT TABLE_NAME FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME <> ?",
            [DB_NAME, ADMIN_AUDIT_TABLE]
        ) as $t) {
            $pdo->exec('DROP TABLE IF EXISTS ' . admin_ident((string)$t['TABLE_NAME']));
        }
        foreach ($parsed['statements'] as $stmt) {
            $pdo->exec($stmt);
        }
    } finally {
        try {
            $pdo->exec('SET UNIQUE_CHECKS = 1');
        } catch (Throwable $e) {
        }
        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        } catch (Throwable $e) {
        }
    }

    // ตรวจสอบจำนวนวัตถุหลังกู้คืนให้ตรงกับ META ของไฟล์
    $meta = $parsed['meta'];
    $nt = (int)scalar(
        "SELECT COUNT(*) FROM information_schema.TABLES
          WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME <> ?",
        [DB_NAME, ADMIN_AUDIT_TABLE]
    );
    $nv = (int)scalar('SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?', [DB_NAME]);
    $ng = (int)scalar('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?', [DB_NAME]);
    if ($nt !== (int)($meta['tables'] ?? -1) || $nv !== (int)($meta['views'] ?? -1) || $ng !== (int)($meta['triggers'] ?? -1)) {
        throw new RuntimeException('ตรวจสอบหลังกู้คืนไม่ผ่าน (ตาราง ' . $nt . '/' . ($meta['tables'] ?? '?')
            . ', VIEW ' . $nv . '/' . ($meta['views'] ?? '?') . ', TRIGGER ' . $ng . '/' . ($meta['triggers'] ?? '?') . ')');
    }

    // หลังกู้คืน: ตรวจ id_sequence ให้มีครบทุกคำนำหน้าและไม่ต่ำกว่าเลขสูงสุดที่มีอยู่จริง
    // (important: admin_audit_log ไม่ถูกเขียนทับ จึงต้องขยับ sequence audit ตามแถวเดิม)
    admin_sync_id_sequences();
}

/**
 * ปรับตาราง id_sequence หลังกู้คืน: เพิ่มคำนำหน้าที่ขาด และดัน last_no ให้ไม่ต่ำกว่า
 * เลขสูงสุดของรหัสที่มีอยู่จริงในแต่ละตาราง (รวม audit จาก admin_audit_log ที่ระบบเก็บไว้)
 */
function admin_sync_id_sequences(): void
{
    $pdo = db();
    $hasSeq = (int)scalar(
        "SELECT COUNT(*) FROM information_schema.TABLES
          WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'id_sequence'",
        [DB_NAME]
    );
    if ($hasSeq === 0) {
        $pdo->exec(
            'CREATE TABLE `id_sequence` ('
            . '`prefix` VARCHAR(16) NOT NULL, '
            . '`last_no` INT UNSIGNED NOT NULL DEFAULT 0, '
            . '`updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP, '
            . 'PRIMARY KEY (`prefix`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }
    foreach (id_prefixes() as $table => $prefix) {
        q('INSERT IGNORE INTO id_sequence (prefix, last_no) VALUES (?, 0)', [$prefix]);
        $tableExists = (int)scalar(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?",
            [DB_NAME, $table]
        );
        if ($tableExists === 0) {
            continue;
        }
        $pkRows = all(
            "SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
              WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND CONSTRAINT_NAME = 'PRIMARY'
              ORDER BY ORDINAL_POSITION",
            [DB_NAME, $table]
        );
        if (count($pkRows) !== 1) {
            continue;
        }
        $pkCol = (string)$pkRows[0]['COLUMN_NAME'];
        $re = '/^' . preg_quote($prefix, '/') . '(\d+)$/';
        $max = 0;
        foreach (all('SELECT ' . admin_ident($pkCol) . ' AS id FROM ' . admin_ident($table)) as $row) {
            if (preg_match($re, (string)$row['id'], $m)) {
                $max = max($max, (int)$m[1]);
            }
        }
        if ($max > 0) {
            q('UPDATE id_sequence SET last_no = GREATEST(last_no, ?) WHERE prefix = ?', [$max, $prefix]);
        }
    }
}

/** path ของไฟล์ pending ที่กำลังจะกู้คืน (ตรวจรูปแบบชื่อให้อยู่ในโฟลเดอร์สำรอง) */
function admin_pending_path(string $pendingName): string
{
    if (!preg_match(ADMIN_PENDING_RE, $pendingName)) {
        throw new RuntimeException('ไฟล์รอการยืนยันไม่ถูกต้อง');
    }
    $dir = realpath(admin_backup_dir());
    $real = $dir !== false ? realpath($dir . '/' . $pendingName) : false;
    if ($real === false || strpos($real, $dir . DIRECTORY_SEPARATOR) !== 0 || !is_file($real)) {
        throw new RuntimeException('ไม่พบไฟล์ที่รอการยืนยัน (อาจหมดอายุแล้ว) กรุณาเลือกไฟล์ใหม่อีกครั้ง');
    }
    return $real;
}
