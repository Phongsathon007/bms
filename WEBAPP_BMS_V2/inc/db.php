<?php
require_once __DIR__ . '/config.php';

/** คืนค่าการเชื่อมต่อฐานข้อมูล (เชื่อมครั้งเดียว) */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = DB_SOCKET !== ''
        ? 'mysql:unix_socket=' . DB_SOCKET . ';dbname=' . DB_NAME . ';charset=utf8mb4'
        : 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        exit('<h1>เชื่อมต่อฐานข้อมูลไม่ได้</h1><p>ตรวจไฟล์ <code>inc/config.php</code> '
            . 'และตรวจว่า MySQL ใน XAMPP เปิดอยู่</p><pre>' . htmlspecialchars($e->getMessage()) . '</pre>');
    }
    $pdo->exec("SET time_zone = '+07:00'");
    return $pdo;
}

/** รันคำสั่ง SQL แล้วคืน statement */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/** ดึง 1 แถว (หรือ null) */
function one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

/** ดึงหลายแถว */
function all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

/** ดึงค่าเดียว */
function scalar(string $sql, array $params = [])
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

/**
 * ตรวจรหัสในตารางอ้างอิง แล้วคืนค่าเป็นข้อความ (ไม่แปลงเป็น int)
 * คืน null เมื่อรหัสว่างหรือไม่มีอยู่ในตาราง
 */
function ref_id(string $table, string $pk, $id): ?string
{
    $id = trim((string)($id ?? ''));
    if ($id === '') {
        return null;
    }
    return one("SELECT $pk FROM $table WHERE $pk = ?", [$id]) ? $id : null;
}

/**
 * คำนำหน้ารหัสของตารางที่ระบบสร้างรหัสให้อัตโนมัติ (ใช้ id_sequence)
 * ตารางอื่นผู้ใช้/แอดมินกรอกรหัสเองตามรูปแบบ เช่น D01, ST01, ค 21101, R2569-001
 */
function id_prefixes(): array
{
    return [
        'TBUsers'         => 'user',
        'TBSupervision'   => 'SV',
        'admin_audit_log' => 'audit',
    ];
}

/** คำนำหน้ารหัสของตาราง (หรือ null ถ้าไม่ได้สร้างอัตโนมัติ) */
function id_prefix(string $table): ?string
{
    return id_prefixes()[$table] ?? null;
}

/** สร้างรหัสจากคำนำหน้าและเลขลำดับ: (user, 1) -> user001, (SV, 12) -> SV012 */
function id_format(string $prefix, int $no): string
{
    return $prefix . str_pad((string)$no, 3, '0', STR_PAD_LEFT);
}

/** ตรวจว่ารหัสขึ้นต้นด้วยคำนำหน้าและตามด้วยตัวเลขอย่างน้อย 3 หลัก */
function id_valid(string $prefix, $value): bool
{
    if (!is_string($value) && !is_int($value)) {
        return false;
    }
    return (bool)preg_match('/^' . preg_quote($prefix, '/') . '\d{3,}$/', (string)$value);
}

/**
 * จองรหัสถัดไปจากตาราง id_sequence แบบ atomic แล้วคืนรหัสที่จัดรูปแบบแล้ว
 * ใช้ได้ทั้งในและนอก transaction (ถ้ามี transaction อยู่ จะอยู่ใน transaction เดียวกัน)
 */
function id_next(string $prefix): string
{
    q(
        'INSERT INTO id_sequence (prefix, last_no) VALUES (?, LAST_INSERT_ID(1))
         ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)',
        [$prefix]
    );
    $no = (int)db()->query('SELECT LAST_INSERT_ID()')->fetchColumn();
    return id_format($prefix, $no);
}

/**
 * รหัสรายงานตามตัวอย่างใน Data Dictionary: R{ปีการศึกษา}-{ลำดับ 3 หลัก}
 * เช่น R2569-001 (นับลำดับแยกตามปีการศึกษา)
 */
function next_report_id(int $academicYear): string
{
    $prefix = 'R' . $academicYear . '-';
    $rows = all(
        'SELECT report_id FROM TBReport WHERE report_id LIKE ?',
        [$prefix . '%']
    );
    $max = 0;
    $re = '/^' . preg_quote($prefix, '/') . '(\d+)$/';
    foreach ($rows as $row) {
        if (preg_match($re, (string)$row['report_id'], $m)) {
            $max = max($max, (int)$m[1]);
        }
    }
    return $prefix . str_pad((string)($max + 1), 3, '0', STR_PAD_LEFT);
}
