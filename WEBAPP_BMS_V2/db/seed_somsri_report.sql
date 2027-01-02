-- =====================================================================
--  ข้อมูลในแบบกรอกข้อมูลของ "นางสมศรี ใจดี" (teacher_id = 'teacher001')
--  ปีการศึกษา 2569 - รันซ้ำได้ เพราะลบรายการเดิมก่อนใส่ใหม่
--  รหัสผ่านบัญชี teacher คือ 1234
-- =====================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
USE benjama;

-- หา report ภาคเรียนที่ 1 ของคุณสมศรีปี 2569 (ถ้ายังไม่มี ให้สร้างฉบับร่างให้)
SET @rid := (
  SELECT report_id
    FROM TBReport
   WHERE teacher_id = 'teacher001' AND academic_year = 2569 AND semester = 1
   ORDER BY CHAR_LENGTH(report_id) DESC, report_id DESC
   LIMIT 1
);
INSERT INTO TBReport (report_id, teacher_id, academic_year, semester, status)
SELECT 'R2569-001', 'teacher001', 2569, 1, 'DRAFT'
WHERE @rid IS NULL;
SET @rid := COALESCE(@rid, 'R2569-001');

-- ลบข้อมูลเดิมในรายงานฉบับนี้
DELETE FROM TBTeaching    WHERE report_id = @rid;
DELETE FROM TBActivity    WHERE report_id = @rid;
DELETE FROM TBSupervision WHERE report_id = @rid;

-- ---------------------------------------------------------------------
-- ข้อความสะท้อนผล (TBReflection)
-- ---------------------------------------------------------------------
INSERT INTO TBReflection (report_id, success, problem, solution, suggestion) VALUES
(@rid,
 'ในปีการศึกษานี้ข้าพเจ้าจัดการเรียนการสอนวิชาคณิตศาสตร์โดยเน้นผู้เรียนเป็นสำคัญ ใช้สื่อดิจิทัลและกิจกรรมกลุ่มสาระช่วยให้นักเรียนเห็นภาพและเข้าใจเนื้อหาได้ชัดเจนขึ้น มีการจัดการเรียนรู้แบบแยกตามความสามารถและให้เพื่อนช่วยเพื่อน (peer tutoring) ผลการประเมินรายวิชาพบว่านักเรียนร้อยละ 85 ผ่านเกณฑ์การประเมิน และคะแนนเฉลี่ยวิชาคณิตศาสตร์สูงกว่าเป้าหมายที่กำหนดไว้ นักเรียนสามารถนำความรู้ไปใช้ในสถานการณ์จริงได้มากขึ้น',
 'ปัญหาหลักที่พบคือนักเรียนมีพื้นฐานวิชาคณิตศาสตร์ไม่เท่ากัน บางคนยังขาดทักษะการคำนวณเบื้องต้นจึงตามเนื้อหาไม่ทัน ขณะที่อีกกลุ่มต้องการเนื้อหาท้าทายเพิ่มเติม เวลาในคาบเรียนมีจำกัด การจัดเตรียมสื่อและกิจกรรมสำหรับการสอนแบบแยกกลุ่มจึงใช้เวลาเตรียมการมาก อีกทั้งนักเรียนบางส่วนขาดอุปกรณ์การเรียนที่บ้านเมื่อต้องมอบหมายงานเพิ่มเติม',
 'เพื่อแก้ปัญหาดังกล่าว ข้าพเจ้าจัดกิจกรรมซ่อมเสริมก่อนคาบเรียนปกติ 2 ครั้งต่อสัปดาห์ ใช้แบบประเมินก่อนเรียนแบ่งกลุ่มนักเรียนและออกแบบงานที่ตรงกับระดับความสามารถ จัดให้เพื่อนครูในกลุ่มสาระช่วยนิเทศและแลกเปลี่ยนเทคนิคการสอนทุกเดือน รวมถึงสร้างสื่อออนไลน์สั้น ๆ ให้นักเรียนทบทวนได้ที่บ้านและปรับวิธีวัดประเมินโดยใช้การประเมินแบบสะสมคะแนนเพื่อติดตามพัฒนาการรายบุคคล',
 'ข้อเสนอแนะต่อโรงเรียนและกลุ่มสาระควรมีการจัดอบรมเชิงปฏิบัติการด้านการออกแบบการสอนคณิตศาสตร์อย่างต่อเนื่อง จัดสรรเวลาให้ครูในกลุ่มสาระได้ประชุม PLC เพื่อวางแผนร่วมกันอย่างน้อยเดือนละครั้ง และสนับสนุนสื่อการเรียนรู้ดิจิทัลที่ใช้ร่วมกันได้ในทุกห้องเรียน รวมถึงลดภาระงานเอกสารที่ซ้ำซ้อนเพื่อให้ครูมีเวลาดูแลนักเรียนได้เต็มที่')
ON DUPLICATE KEY UPDATE
  success = VALUES(success), problem = VALUES(problem),
  solution = VALUES(solution), suggestion = VALUES(suggestion);

-- ---------------------------------------------------------------------
-- รายวิชาที่สอน (TBTeaching)
-- ---------------------------------------------------------------------
INSERT INTO TBTeaching (report_id, subject_id, class_level, room_times, period_times) VALUES
(@rid, (SELECT subject_id FROM TBSubject WHERE subject_id = 'ค 21101'), 'ม.1', 3, 3),
(@rid, (SELECT subject_id FROM TBSubject WHERE subject_id = 'ค 21101'), 'ม.2', 3, 3);

-- ---------------------------------------------------------------------
-- กิจกรรมตามหลักสูตร (TBActivity) - 1 รายงาน : 1 แถว
-- ---------------------------------------------------------------------
INSERT INTO TBActivity (report_id, activity_1, activity_2, activity_3) VALUES
(@rid, 10, 8, 2)
ON DUPLICATE KEY UPDATE
  activity_1 = VALUES(activity_1),
  activity_2 = VALUES(activity_2), activity_3 = VALUES(activity_3);

-- ---------------------------------------------------------------------
-- การนิเทศการสอน (TBSupervision) - จองรหัส SV ถัดไปจาก id_sequence
-- ---------------------------------------------------------------------
INSERT INTO id_sequence (prefix, last_no) VALUES ('SV', 1)
    ON DUPLICATE KEY UPDATE last_no = last_no + 1;
SET @svn := (SELECT last_no FROM id_sequence WHERE prefix = 'SV');
SET @sv := CONCAT('SV', LPAD(@svn, GREATEST(3, CHAR_LENGTH(@svn)), '0'));

INSERT INTO TBSupervision
  (supervision_id, report_id, agency, agency_times, buddy_dept_id, coach_dept_id, coach_buddy_times, chair_times)
VALUES
  (@sv, @rid, 'ศึกษานิเทศก์ สพม.', 2, 'D02', 'D02', 4, 1);

-- ---------------------------------------------------------------------
-- การพัฒนาตนเอง (TBSeminar)
-- ---------------------------------------------------------------------
INSERT INTO TBSeminar (report_id, training_times, training_hours) VALUES
(@rid, 5, 30)
ON DUPLICATE KEY UPDATE training_times = VALUES(training_times), training_hours = VALUES(training_hours);
