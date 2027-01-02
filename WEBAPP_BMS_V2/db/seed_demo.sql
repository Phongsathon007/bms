-- =====================================================================
--  ข้อมูลตัวอย่างสำหรับทดลองใช้งาน
--  นำเข้าหลังจาก db/database.sql แล้ว
--  ใช้ได้กับฐานข้อมูลใหม่ที่ยังไม่มีข้อมูลครู
--  รหัสผ่านของทุกบัญชี: 1234
-- =====================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
USE benjama;

INSERT INTO TBTeacher (teacher_id, prefix, gender, teacher_name, dept_id, hire_date, eduTF) VALUES
    ('teacher001', 'นาง',    'หญิง', 'สมศรี ใจดี',       'D02', '2015-05-01', 1),
    ('teacher002', 'นาย',    'ชาย',  'วิชัย มั่นคง',      'D02', '2010-05-01', 1),
    ('teacher003', 'นางสาว', 'หญิง', 'ปิยะ แสงทอง',       'D01', '2018-05-01', 1),
    ('teacher004', 'นาย',    'ชาย',  'สมชาย หลักสูตร',    'D01', '2012-05-01', 0),
    ('teacher005', 'นาย',    'ชาย',  'ธนา ผู้อำนวยการ',   'D01', '2005-05-01', 1),
    ('teacher006', 'นางสาว', 'หญิง', 'เมตตา ปรึกษาดี',   'D09', '2017-05-01', 1);

-- ประธานกลุ่มสาระการเรียนรู้ / กลุ่มงาน
UPDATE TBDepartment SET dept_head_id = 'teacher002' WHERE dept_id = 'D02';
UPDATE TBDepartment SET dept_head_id = 'teacher003' WHERE dept_id = 'D01';
UPDATE TBDepartment SET dept_head_id = 'teacher006' WHERE dept_id = 'D09';

INSERT INTO TBUsers (user_id, teacher_id, username, password, role) VALUES
    ('user001', 'teacher001', 'teacher',    '$2y$10$bySEi3O0C/iN3hpFLG67e.KBrD/ZBlcX7r1QbymUFy0rniqKKPSdi', 'TEACHER'),
    ('user002', 'teacher002', 'head',       '$2y$10$bySEi3O0C/iN3hpFLG67e.KBrD/ZBlcX7r1QbymUFy0rniqKKPSdi', 'DEPT_HEAD'),
    ('user003', 'teacher003', 'teacher2',   '$2y$10$bySEi3O0C/iN3hpFLG67e.KBrD/ZBlcX7r1QbymUFy0rniqKKPSdi', 'DEPT_HEAD'),
    ('user004', 'teacher004', 'curriculum', '$2y$10$bySEi3O0C/iN3hpFLG67e.KBrD/ZBlcX7r1QbymUFy0rniqKKPSdi', 'CURRICULUM_OFFICER'),
    ('user005', 'teacher005', 'director',   '$2y$10$bySEi3O0C/iN3hpFLG67e.KBrD/ZBlcX7r1QbymUFy0rniqKKPSdi', 'DIRECTOR'),
    ('user006', NULL,         'admin',      '$2y$10$bySEi3O0C/iN3hpFLG67e.KBrD/ZBlcX7r1QbymUFy0rniqKKPSdi', 'ADMIN'),
    ('user007', 'teacher006', 'guidance',   '$2y$10$bySEi3O0C/iN3hpFLG67e.KBrD/ZBlcX7r1QbymUFy0rniqKKPSdi', 'DEPT_HEAD');

-- ตัวนับรหัส: ขยับให้ต่อจากรหัสตัวอย่างสูงสุด แต่ไม่ย้อนค่าที่เคยจองไว้แล้ว
INSERT INTO id_sequence (prefix, last_no) VALUES ('user', 7)
    ON DUPLICATE KEY UPDATE last_no = GREATEST(last_no, VALUES(last_no));
