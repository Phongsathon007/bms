-- =====================================================================
--  ระบบรายงานการใช้หลักสูตรสถานศึกษา โรงเรียนเบญจมานุสรณ์
--  สคริปต์สร้างฐานข้อมูล - MySQL 8.0+ / MariaDB 10.4+ (XAMPP, phpMyAdmin)
--  อ้างอิง: Data Dictionary + ER Diagram (ฉบับใหม่)
--           11 ตารางธุรกิจ:
--             TBDepartment, TBSubjectType, TBTeacher, TBUsers, TBSubject,
--             TBReport, TBTeaching, TBActivity, TBSupervision, TBSeminar,
--             TBReflection
--           ตาราง admin_audit_log และ id_sequence เป็นของเว็บแอดมิน
--           (ไม่ใช่ข้อมูลธุรกิจ ไม่ได้อยู่ใน Data Dictionary)
--  วิธีใช้: เปิด phpMyAdmin > แท็บ SQL > วางทั้งไฟล์ > Go
--           หรือ Import > เลือกไฟล์นี้ > Go
--  หมายเหตุ: สคริปต์นี้ลบตารางเดิมในฐานข้อมูล benjama ทิ้งก่อนสร้างใหม่
--            รันซ้ำได้ไม่จำกัด
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS benjama
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE benjama;

-- ลบตาราง/VIEW ของทั้ง schema เดิมและ schema ใหม่ ก่อนสร้างใหม่
DROP VIEW IF EXISTS v_dept_report_status;
DROP VIEW IF EXISTS v_achievement_summary;
DROP VIEW IF EXISTS v_teaching_match;
DROP VIEW IF EXISTS v_unit_summary;
DROP VIEW IF EXISTS v_training_summary;
DROP VIEW IF EXISTS v_teaching_load;

DROP TABLE IF EXISTS TBReflection;
DROP TABLE IF EXISTS TBSeminar;
DROP TABLE IF EXISTS TBSupervision;
DROP TABLE IF EXISTS TBActivity;
DROP TABLE IF EXISTS TBTeaching;
DROP TABLE IF EXISTS TBReport;
DROP TABLE IF EXISTS TBSubject;
DROP TABLE IF EXISTS TBUsers;
DROP TABLE IF EXISTS TBTeacher;
DROP TABLE IF EXISTS TBSubjectType;
DROP TABLE IF EXISTS TBDepartment;

DROP TABLE IF EXISTS admin_audit_log;
DROP TABLE IF EXISTS id_sequence;
DROP TABLE IF EXISTS approval_log;
DROP TABLE IF EXISTS achievement;
DROP TABLE IF EXISTS award_level;
DROP TABLE IF EXISTS achievement_type;
DROP TABLE IF EXISTS lesson_plan;
DROP TABLE IF EXISTS learning_unit;
DROP TABLE IF EXISTS training;
DROP TABLE IF EXISTS training_type;
DROP TABLE IF EXISTS supervision;
DROP TABLE IF EXISTS teaching_assignment;
DROP TABLE IF EXISTS report_narrative;
DROP TABLE IF EXISTS report;
DROP TABLE IF EXISTS user_account;
DROP TABLE IF EXISTS teacher_expertise;
DROP TABLE IF EXISTS teacher;
DROP TABLE IF EXISTS position;
DROP TABLE IF EXISTS narrative_section;
DROP TABLE IF EXISTS supervision_type;
DROP TABLE IF EXISTS activity;
DROP TABLE IF EXISTS activity_type;
DROP TABLE IF EXISTS subject;
DROP TABLE IF EXISTS subject_type;
DROP TABLE IF EXISTS level;
DROP TABLE IF EXISTS department;
DROP TABLE IF EXISTS academic_term;
DROP TABLE IF EXISTS semester;
DROP TABLE IF EXISTS academic_year;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- 1. ตารางข้อมูลหลัก (Master Data)
-- =====================================================================

-- 1. TBDepartment - กลุ่มสาระการเรียนรู้
--    (เพิ่ม FK dept_head_id -> TBTeacher หลังสร้าง TBTeacher)
CREATE TABLE TBDepartment (
    dept_id       VARCHAR(20)  NOT NULL COMMENT 'รหัสกลุ่มสาระการเรียนรู้ เช่น D01',
    dept_name     VARCHAR(100) NOT NULL COMMENT 'ชื่อกลุ่มสาระการเรียนรู้',
    dept_head_id  VARCHAR(20)  NULL     COMMENT 'รหัสครูผู้เป็นประธานกลุ่มสาระฯ',
    PRIMARY KEY (dept_id),
    UNIQUE KEY uq_department_name (dept_name),
    KEY ix_department_head (dept_head_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='ข้อมูลกลุ่มสาระการเรียนรู้';

-- 2. TBSubjectType - ประเภทวิชา
CREATE TABLE TBSubjectType (
    subject_type_id   VARCHAR(20) NOT NULL COMMENT 'รหัสประเภทวิชา เช่น ST01',
    subject_type_name VARCHAR(50) NOT NULL COMMENT 'ชื่อประเภทวิชา เช่น พื้นฐาน, เพิ่มเติม',
    PRIMARY KEY (subject_type_id),
    UNIQUE KEY uq_subject_type_name (subject_type_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='ข้อมูลประเภทวิชา';

-- 3. TBTeacher - ข้อมูลครูผู้สอน
CREATE TABLE TBTeacher (
    teacher_id    VARCHAR(20)  NOT NULL COMMENT 'รหัสครู (รหัสจาก Bookmark)',
    prefix        VARCHAR(20)  NOT NULL COMMENT 'คำนำหน้า เช่น นาย นาง นางสาว',
    gender        ENUM('ชาย','หญิง') NOT NULL COMMENT 'เพศ',
    teacher_name  VARCHAR(150) NOT NULL COMMENT 'ชื่อ - นามสกุลของครูผู้สอน',
    dept_id       VARCHAR(20)  NOT NULL COMMENT 'กลุ่มสาระการเรียนรู้ที่ครูสังกัด',
    hire_date     DATE         NOT NULL COMMENT 'วันที่บรรจุ (ใช้คำนวณประสบการณ์สอน)',
    eduTF         TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '1 = ตรงวิชาเอก, 0 = ไม่ตรงวิชาเอก',
    PRIMARY KEY (teacher_id),
    KEY ix_teacher_dept (dept_id),
    CONSTRAINT fk_teacher_dept FOREIGN KEY (dept_id) REFERENCES TBDepartment (dept_id)
        ON DELETE RESTRICT,
    CONSTRAINT ck_teacher_eduTF CHECK (eduTF IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='ข้อมูลครูผู้สอน';

-- FK ของประธานกลุ่มสาระ (TBDepartment.dept_head_id -> TBTeacher.teacher_id)
ALTER TABLE TBDepartment
    ADD CONSTRAINT fk_department_head FOREIGN KEY (dept_head_id) REFERENCES TBTeacher (teacher_id)
        ON DELETE SET NULL;

-- 4. TBUsers - ข้อมูลผู้ใช้งาน
CREATE TABLE TBUsers (
    user_id     VARCHAR(20)  NOT NULL COMMENT 'รหัสผู้ใช้งานระบบ',
    teacher_id  VARCHAR(20)  NULL     COMMENT 'รหัสครูที่ผูกกับบัญชี (เว้นว่างได้สำหรับ ADMIN/DIRECTOR)',
    username    VARCHAR(50)  NOT NULL COMMENT 'ชื่อผู้ใช้งานสำหรับเข้าสู่ระบบ',
    password    VARCHAR(255) NOT NULL COMMENT 'รหัสผ่านสำหรับเข้าสู่ระบบ (เก็บแบบแฮช)',
    role        ENUM('TEACHER','DEPT_HEAD','CURRICULUM_OFFICER','DIRECTOR','ADMIN') NOT NULL
                COMMENT 'สิทธิ์การใช้งานระบบ',
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_users_teacher (teacher_id),
    UNIQUE KEY uq_users_username (username),
    CONSTRAINT fk_users_teacher FOREIGN KEY (teacher_id) REFERENCES TBTeacher (teacher_id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='ข้อมูลผู้ใช้งานระบบ';

-- 5. TBSubject - ข้อมูลรายวิชาที่เปิดสอน
CREATE TABLE TBSubject (
    subject_id       VARCHAR(20)  NOT NULL COMMENT 'รหัสวิชาที่เปิดสอน เช่น ค 21101',
    subject_name     VARCHAR(150) NOT NULL COMMENT 'ชื่อรายวิชา',
    subject_type_id  VARCHAR(20)  NOT NULL COMMENT 'ประเภทของรายวิชา',
    dept_id          VARCHAR(20)  NOT NULL COMMENT 'กลุ่มสาระการเรียนรู้ของรายวิชา',
    unit_times       INT          NOT NULL DEFAULT 0 COMMENT 'จำนวนหน่วยการเรียนรู้ของรายวิชา',
    plan_times       INT          NOT NULL DEFAULT 0 COMMENT 'จำนวนแผนการจัดการเรียนรู้',
    total_hours      INT          NOT NULL DEFAULT 0 COMMENT 'เวลารวมที่ใช้จัดการเรียนการสอน (ชั่วโมง)',
    credits          DECIMAL(3,1) NOT NULL COMMENT 'หน่วยกิต เช่น 1.0, 1.5',
    PRIMARY KEY (subject_id),
    KEY ix_subject_dept (dept_id),
    KEY ix_subject_type (subject_type_id),
    CONSTRAINT fk_subject_dept FOREIGN KEY (dept_id) REFERENCES TBDepartment (dept_id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_subject_type FOREIGN KEY (subject_type_id) REFERENCES TBSubjectType (subject_type_id)
        ON DELETE RESTRICT,
    CONSTRAINT ck_subject_credits CHECK (credits > 0 AND credits <= 10),
    CONSTRAINT ck_subject_unit_times CHECK (unit_times >= 0),
    CONSTRAINT ck_subject_plan_times CHECK (plan_times >= 0),
    CONSTRAINT ck_subject_total_hours CHECK (total_hours >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='ข้อมูลรายวิชาที่เปิดสอน';

-- =====================================================================
-- 2. ตารางข้อมูลที่มีการเคลื่อนไหวของข้อมูล (Transaction Data)
-- =====================================================================

-- 6. TBReport - ข้อมูลรอบรายงานและสถานะ
CREATE TABLE TBReport (
    report_id       VARCHAR(30) NOT NULL COMMENT 'รหัสรายงานประจำภาคเรียน เช่น R2569-001',
    teacher_id      VARCHAR(20) NOT NULL COMMENT 'ครูเจ้าของรายงาน',
    academic_year   INT         NOT NULL COMMENT 'ปีการศึกษา (พ.ศ.) เช่น 2569',
    semester        TINYINT     NOT NULL DEFAULT 1 COMMENT 'ภาคเรียนที่ 1 หรือ 2 (1 รายงาน : 1 ภาคเรียน)',
    status          ENUM('DRAFT','PENDING','REVISION','APPROVED') NOT NULL DEFAULT 'DRAFT'
                    COMMENT 'สถานะการส่งและอนุมัติ',
    submitted_at    DATETIME    NULL COMMENT 'วันเวลาที่ครูส่งรายงาน',
    approved_by     VARCHAR(20) NULL COMMENT 'รหัสผู้อนุมัติ (ประธานกลุ่มสาระฯ หรือเจ้าหน้าที่งานหลักสูตร)',
    approved_at     DATETIME    NULL COMMENT 'วันเวลาที่กดอนุมัติรายงาน',
    revision_note   TEXT        NULL COMMENT 'รายละเอียดที่ผู้อนุมัติแจ้งให้แก้ไข',
    PRIMARY KEY (report_id),
    -- ครู 1 คนมีรายงาน 1 ฉบับต่อ 1 ภาคเรียน (ปีการศึกษาละ 2 ฉบับ)
    UNIQUE KEY uq_report_teacher_year_sem (teacher_id, academic_year, semester),
    KEY ix_report_status (status),
    KEY ix_report_year (academic_year, semester),
    KEY ix_report_approved_by (approved_by),
    CONSTRAINT fk_report_teacher FOREIGN KEY (teacher_id) REFERENCES TBTeacher (teacher_id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_report_approver FOREIGN KEY (approved_by) REFERENCES TBTeacher (teacher_id)
        ON DELETE RESTRICT,
    CONSTRAINT ck_report_academic_year CHECK (academic_year BETWEEN 2500 AND 2700),
    CONSTRAINT ck_report_semester CHECK (semester IN (1, 2)),
    CONSTRAINT ck_report_approved_fields
        CHECK (status <> 'APPROVED' OR (approved_by IS NOT NULL AND approved_at IS NOT NULL)),
    CONSTRAINT ck_report_revision_note
        CHECK (status <> 'REVISION' OR TRIM(COALESCE(revision_note, '')) <> '')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='ข้อมูลรอบรายงานและสถานะ (รายงานรายภาคเรียน)';

-- 7. TBTeaching - รายการสอนของครู
CREATE TABLE TBTeaching (
    teaching_id   INT          NOT NULL AUTO_INCREMENT COMMENT 'รหัสรายการสอน',
    report_id     VARCHAR(30)  NOT NULL COMMENT 'รหัสรายงาน (รายงานรายภาคเรียน)',
    subject_id    VARCHAR(20)  NOT NULL COMMENT 'รหัสวิชาที่สอน',
    class_level   VARCHAR(20)  NOT NULL COMMENT 'ระดับชั้นที่สอน (ม.1 - ม.6)',
    room_times    INT          NOT NULL COMMENT 'จำนวนห้องที่สอน',
    period_times  INT          NOT NULL COMMENT 'จำนวนคาบสอนต่อสัปดาห์',
    PRIMARY KEY (teaching_id),
    UNIQUE KEY uq_teaching (report_id, subject_id, class_level),
    KEY ix_teaching_report (report_id),
    KEY ix_teaching_subject (subject_id),
    CONSTRAINT fk_teaching_report FOREIGN KEY (report_id) REFERENCES TBReport (report_id)
        ON DELETE CASCADE,
    CONSTRAINT fk_teaching_subject FOREIGN KEY (subject_id) REFERENCES TBSubject (subject_id)
        ON DELETE RESTRICT,
    CONSTRAINT ck_teaching_room_times CHECK (room_times > 0),
    CONSTRAINT ck_teaching_period_times CHECK (period_times > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='รายการสอนของครู (รายภาคเรียน)';

-- 8. TBActivity - รายการกิจกรรมตามหลักสูตร
CREATE TABLE TBActivity (
    report_id   VARCHAR(30) NOT NULL COMMENT 'รหัสรายงาน (1 รายงาน : 1 แถว)',
    activity_1  INT         NOT NULL DEFAULT 0 COMMENT 'จำนวนครั้งกิจกรรมพัฒนาผู้เรียน (แนะแนว/ลูกเสือ/ชุมนุม)',
    activity_2  INT         NOT NULL DEFAULT 0 COMMENT 'จำนวนครั้งกิจกรรมลดเวลาเรียน - เพิ่มเวลารู้',
    activity_3  INT         NOT NULL DEFAULT 0 COMMENT 'จำนวนครั้งกิจกรรมลูกเสืออาสา',
    PRIMARY KEY (report_id),
    CONSTRAINT fk_activity_report FOREIGN KEY (report_id) REFERENCES TBReport (report_id)
        ON DELETE CASCADE,
    CONSTRAINT ck_activity_counts CHECK (activity_1 >= 0 AND activity_2 >= 0 AND activity_3 >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='รายการกิจกรรมตามหลักสูตร (รายภาคเรียน)';

-- 9. TBSupervision - ข้อมูลการนิเทศการสอน
CREATE TABLE TBSupervision (
    supervision_id    VARCHAR(20)  NOT NULL COMMENT 'รหัสการนิเทศ เช่น SV001',
    report_id         VARCHAR(30)  NOT NULL COMMENT 'รหัสรายงาน',
    agency            VARCHAR(150) NULL     COMMENT 'ชื่อหน่วยงานที่ทำการนิเทศ (นักวิชาการ/ศึกษานิเทศก์)',
    agency_times      INT          NOT NULL DEFAULT 0 COMMENT 'จำนวนครั้งที่ได้รับการนิเทศจากหน่วยงาน',
    buddy_dept_id     VARCHAR(20)  NULL     COMMENT 'กลุ่มสาระของเพื่อนครูนิเทศ',
    coach_dept_id     VARCHAR(20)  NULL     COMMENT 'กลุ่มสาระของหัวหน้ากลุ่มสาระ',
    coach_buddy_times INT          NOT NULL DEFAULT 0 COMMENT 'จำนวนครั้งจาก coach-buddy',
    chair_times       INT          NOT NULL DEFAULT 0 COMMENT 'จำนวนครั้งจากผู้บริหาร',
    PRIMARY KEY (supervision_id),
    KEY ix_supervision_report (report_id),
    KEY ix_supervision_buddy (buddy_dept_id),
    KEY ix_supervision_coach (coach_dept_id),
    CONSTRAINT fk_supervision_report FOREIGN KEY (report_id) REFERENCES TBReport (report_id)
        ON DELETE CASCADE,
    CONSTRAINT fk_supervision_buddy FOREIGN KEY (buddy_dept_id) REFERENCES TBDepartment (dept_id)
        ON DELETE SET NULL,
    CONSTRAINT fk_supervision_coach FOREIGN KEY (coach_dept_id) REFERENCES TBDepartment (dept_id)
        ON DELETE SET NULL,
    CONSTRAINT ck_supervision_times
        CHECK (agency_times >= 0 AND coach_buddy_times >= 0 AND chair_times >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='ข้อมูลการนิเทศการสอน';

-- 10. TBSeminar - ข้อมูลการพัฒนาตนเองของครู
CREATE TABLE TBSeminar (
    report_id       VARCHAR(30)  NOT NULL COMMENT 'รหัสรายงาน (1 รายงาน : 1 แถว)',
    training_times  INT          NOT NULL DEFAULT 0 COMMENT 'จำนวนการอบรม (ครั้ง)',
    training_hours  DECIMAL(6,2) NOT NULL DEFAULT 0.00 COMMENT 'จำนวนการอบรม (ชั่วโมง)',
    PRIMARY KEY (report_id),
    CONSTRAINT fk_seminar_report FOREIGN KEY (report_id) REFERENCES TBReport (report_id)
        ON DELETE CASCADE,
    CONSTRAINT ck_seminar_times CHECK (training_times >= 0),
    CONSTRAINT ck_seminar_hours CHECK (training_hours >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='ข้อมูลการพัฒนาตนเองของครู';

-- 11. TBReflection - ข้อมูลสะท้อนผลการจัดการเรียนรู้
CREATE TABLE TBReflection (
    report_id   VARCHAR(30) NOT NULL COMMENT 'รหัสรายงาน (1 รายงาน : 1 แถว)',
    success     TEXT        NULL COMMENT 'ผลความสำเร็จ',
    problem     TEXT        NULL COMMENT 'ปัญหา',
    solution    TEXT        NULL COMMENT 'แนวทางแก้ปัญหา',
    suggestion  TEXT        NULL COMMENT 'ข้อเสนอแนะ',
    PRIMARY KEY (report_id),
    CONSTRAINT fk_reflection_report FOREIGN KEY (report_id) REFERENCES TBReport (report_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='ข้อมูลสะท้อนผลการจัดการเรียนรู้';

-- =====================================================================
-- ตารางภายในของเว็บแอดมิน (ไม่ใช่ข้อมูลธุรกิจ ไม่ได้อยู่ใน Data Dictionary)
-- =====================================================================

-- admin_audit_log - ประวัติการจัดการฐานข้อมูลผ่านเว็บ (ADMIN)
CREATE TABLE admin_audit_log (
    audit_id    VARCHAR(20)  NOT NULL,
    user_id     VARCHAR(20)  NULL,
    username    VARCHAR(50)  NOT NULL,
    action      VARCHAR(20)  NOT NULL COMMENT 'INSERT / UPDATE / DELETE / BACKUP / RESTORE',
    table_name  VARCHAR(64)  NULL,
    row_key     VARCHAR(255) NULL,
    before_json LONGTEXT     NULL,
    after_json  LONGTEXT     NULL,
    ip_address  VARCHAR(45)  NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (audit_id),
    KEY ix_admin_audit_created (created_at),
    KEY ix_admin_audit_action (action, created_at),
    KEY ix_admin_audit_table (table_name, created_at),
    CONSTRAINT ck_admin_audit_action
        CHECK (action IN ('INSERT', 'UPDATE', 'DELETE', 'BACKUP', 'RESTORE'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- id_sequence - ตัวนับรหัสอัตโนมัติของตารางที่ระบบสร้างรหัสให้ (user, SV, audit)
CREATE TABLE id_sequence (
    prefix     VARCHAR(16)  NOT NULL,
    last_no    INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME     NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (prefix)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='ตัวนับรหัสอัตโนมัติ prefix + เลขลำดับ';

-- =====================================================================
-- ข้อมูลตั้งต้น
-- =====================================================================

INSERT INTO TBDepartment (dept_id, dept_name) VALUES
    ('D01', 'ภาษาไทย'),
    ('D02', 'คณิตศาสตร์'),
    ('D03', 'วิทยาศาสตร์และเทคโนโลยี'),
    ('D04', 'สังคมศึกษา ศาสนา และวัฒนธรรม'),
    ('D05', 'สุขศึกษาและพลศึกษา'),
    ('D06', 'ศิลปะ'),
    ('D07', 'การงานอาชีพ'),
    ('D08', 'ภาษาต่างประเทศ'),
    ('D09', 'กลุ่มงานแนะแนว');

INSERT INTO TBSubjectType (subject_type_id, subject_type_name) VALUES
    ('ST01', 'พื้นฐาน'),
    ('ST02', 'เพิ่มเติม');

-- ตัวอย่างรายวิชา (แก้/เพิ่มตามโครงสร้างหลักสูตรของโรงเรียน)
INSERT INTO TBSubject (subject_id, subject_name, subject_type_id, dept_id, unit_times, plan_times, total_hours, credits) VALUES
    ('ท 21101', 'ภาษาไทย 1',     'ST01', 'D01', 2, 8, 60, 1.5),
    ('ค 21101', 'คณิตศาสตร์ 1',  'ST01', 'D02', 2, 8, 60, 1.5),
    ('ว 21101', 'วิทยาศาสตร์ 1', 'ST01', 'D03', 2, 8, 60, 1.5),
    ('อ 21101', 'ภาษาอังกฤษ 1',  'ST01', 'D08', 2, 8, 60, 1.5);

-- ตัวนับรหัสของตารางที่ระบบสร้างรหัสอัตโนมัติ
INSERT INTO id_sequence (prefix, last_no) VALUES
    ('user', 0), ('SV', 0), ('audit', 0);

-- =====================================================================
-- จบสคริปต์ - ตรวจผล: SHOW TABLES;
-- =====================================================================
