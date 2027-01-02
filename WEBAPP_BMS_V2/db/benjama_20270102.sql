/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.19  Distrib 10.11.19-MariaDB, for osx10.20 (arm64)
--
-- Host: localhost    Database: benjama
-- ------------------------------------------------------
-- Server version	10.11.19-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `TBActivity`
--

DROP TABLE IF EXISTS `TBActivity`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `TBActivity` (
  `report_id` varchar(30) NOT NULL COMMENT 'รหัสรายงาน (1 รายงาน : 1 แถว)',
  `activity_1` int(11) NOT NULL DEFAULT 0 COMMENT 'จำนวนครั้งกิจกรรมพัฒนาผู้เรียน (แนะแนว/ลูกเสือ/ชุมนุม)',
  `activity_2` int(11) NOT NULL DEFAULT 0 COMMENT 'จำนวนครั้งกิจกรรมลดเวลาเรียน - เพิ่มเวลารู้',
  `activity_3` int(11) NOT NULL DEFAULT 0 COMMENT 'จำนวนครั้งกิจกรรมลูกเสืออาสา',
  PRIMARY KEY (`report_id`),
  CONSTRAINT `fk_activity_report` FOREIGN KEY (`report_id`) REFERENCES `TBReport` (`report_id`) ON DELETE CASCADE,
  CONSTRAINT `ck_activity_counts` CHECK (`activity_1` >= 0 and `activity_2` >= 0 and `activity_3` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='รายการกิจกรรมตามหลักสูตร (รายภาคเรียน)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `TBActivity`
--

LOCK TABLES `TBActivity` WRITE;
/*!40000 ALTER TABLE `TBActivity` DISABLE KEYS */;
INSERT INTO `TBActivity` VALUES
('R2569-001',10,8,2),
('R2569-002',0,0,0),
('R2569-003',0,0,0),
('R2569-004',0,0,0),
('R2569-005',0,0,0);
/*!40000 ALTER TABLE `TBActivity` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `TBDepartment`
--

DROP TABLE IF EXISTS `TBDepartment`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `TBDepartment` (
  `dept_id` varchar(20) NOT NULL COMMENT 'รหัสกลุ่มสาระการเรียนรู้ เช่น D01',
  `dept_name` varchar(100) NOT NULL COMMENT 'ชื่อกลุ่มสาระการเรียนรู้',
  `dept_head_id` varchar(20) DEFAULT NULL COMMENT 'รหัสครูผู้เป็นประธานกลุ่มสาระฯ',
  PRIMARY KEY (`dept_id`),
  UNIQUE KEY `uq_department_name` (`dept_name`),
  KEY `ix_department_head` (`dept_head_id`),
  CONSTRAINT `fk_department_head` FOREIGN KEY (`dept_head_id`) REFERENCES `TBTeacher` (`teacher_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ข้อมูลกลุ่มสาระการเรียนรู้';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `TBDepartment`
--

LOCK TABLES `TBDepartment` WRITE;
/*!40000 ALTER TABLE `TBDepartment` DISABLE KEYS */;
INSERT INTO `TBDepartment` VALUES
('D01','ภาษาไทย','teacher003'),
('D02','คณิตศาสตร์','teacher002'),
('D03','วิทยาศาสตร์และเทคโนโลยี',NULL),
('D04','สังคมศึกษา ศาสนา และวัฒนธรรม',NULL),
('D05','สุขศึกษาและพลศึกษา',NULL),
('D06','ศิลปะ',NULL),
('D07','การงานอาชีพ',NULL),
('D08','ภาษาต่างประเทศ',NULL),
('D09','กลุ่มงานแนะแนว','teacher006');
/*!40000 ALTER TABLE `TBDepartment` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `TBReflection`
--

DROP TABLE IF EXISTS `TBReflection`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `TBReflection` (
  `report_id` varchar(30) NOT NULL COMMENT 'รหัสรายงาน (1 รายงาน : 1 แถว)',
  `success` text DEFAULT NULL COMMENT 'ผลความสำเร็จ',
  `problem` text DEFAULT NULL COMMENT 'ปัญหา',
  `solution` text DEFAULT NULL COMMENT 'แนวทางแก้ปัญหา',
  `suggestion` text DEFAULT NULL COMMENT 'ข้อเสนอแนะ',
  PRIMARY KEY (`report_id`),
  CONSTRAINT `fk_reflection_report` FOREIGN KEY (`report_id`) REFERENCES `TBReport` (`report_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ข้อมูลสะท้อนผลการจัดการเรียนรู้';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `TBReflection`
--

LOCK TABLES `TBReflection` WRITE;
/*!40000 ALTER TABLE `TBReflection` DISABLE KEYS */;
INSERT INTO `TBReflection` VALUES
('R2569-001','ในปีการศึกษานี้ข้าพเจ้าจัดการเรียนการสอนวิชาคณิตศาสตร์โดยเน้นผู้เรียนเป็นสำคัญ ใช้สื่อดิจิทัลและกิจกรรมกลุ่มสาระช่วยให้นักเรียนเห็นภาพและเข้าใจเนื้อหาได้ชัดเจนขึ้น มีการจัดการเรียนรู้แบบแยกตามความสามารถและให้เพื่อนช่วยเพื่อน (peer tutoring) ผลการประเมินรายวิชาพบว่านักเรียนร้อยละ 85 ผ่านเกณฑ์การประเมิน และคะแนนเฉลี่ยวิชาคณิตศาสตร์สูงกว่าเป้าหมายที่กำหนดไว้ นักเรียนสามารถนำความรู้ไปใช้ในสถานการณ์จริงได้มากขึ้น','ปัญหาหลักที่พบคือนักเรียนมีพื้นฐานวิชาคณิตศาสตร์ไม่เท่ากัน บางคนยังขาดทักษะการคำนวณเบื้องต้นจึงตามเนื้อหาไม่ทัน ขณะที่อีกกลุ่มต้องการเนื้อหาท้าทายเพิ่มเติม เวลาในคาบเรียนมีจำกัด การจัดเตรียมสื่อและกิจกรรมสำหรับการสอนแบบแยกกลุ่มจึงใช้เวลาเตรียมการมาก อีกทั้งนักเรียนบางส่วนขาดอุปกรณ์การเรียนที่บ้านเมื่อต้องมอบหมายงานเพิ่มเติม','เพื่อแก้ปัญหาดังกล่าว ข้าพเจ้าจัดกิจกรรมซ่อมเสริมก่อนคาบเรียนปกติ 2 ครั้งต่อสัปดาห์ ใช้แบบประเมินก่อนเรียนแบ่งกลุ่มนักเรียนและออกแบบงานที่ตรงกับระดับความสามารถ จัดให้เพื่อนครูในกลุ่มสาระช่วยนิเทศและแลกเปลี่ยนเทคนิคการสอนทุกเดือน รวมถึงสร้างสื่อออนไลน์สั้น ๆ ให้นักเรียนทบทวนได้ที่บ้านและปรับวิธีวัดประเมินโดยใช้การประเมินแบบสะสมคะแนนเพื่อติดตามพัฒนาการรายบุคคล','ข้อเสนอแนะต่อโรงเรียนและกลุ่มสาระควรมีการจัดอบรมเชิงปฏิบัติการด้านการออกแบบการสอนคณิตศาสตร์อย่างต่อเนื่อง จัดสรรเวลาให้ครูในกลุ่มสาระได้ประชุม PLC เพื่อวางแผนร่วมกันอย่างน้อยเดือนละครั้ง และสนับสนุนสื่อการเรียนรู้ดิจิทัลที่ใช้ร่วมกันได้ในทุกห้องเรียน รวมถึงลดภาระงานเอกสารที่ซ้ำซ้อนเพื่อให้ครูมีเวลาดูแลนักเรียนได้เต็มที่'),
('R2569-002',NULL,NULL,NULL,NULL),
('R2569-003',NULL,NULL,NULL,NULL),
('R2569-004',NULL,NULL,NULL,NULL),
('R2569-005',NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `TBReflection` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `TBReport`
--

DROP TABLE IF EXISTS `TBReport`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `TBReport` (
  `report_id` varchar(30) NOT NULL COMMENT 'รหัสรายงานประจำภาคเรียน เช่น R2569-001',
  `teacher_id` varchar(20) NOT NULL COMMENT 'ครูเจ้าของรายงาน',
  `academic_year` int(11) NOT NULL COMMENT 'ปีการศึกษา (พ.ศ.) เช่น 2569',
  `semester` tinyint(4) NOT NULL DEFAULT 1 COMMENT 'ภาคเรียนที่ 1 หรือ 2 (1 รายงาน : 1 ภาคเรียน)',
  `status` enum('DRAFT','PENDING','REVISION','APPROVED') NOT NULL DEFAULT 'DRAFT' COMMENT 'สถานะการส่งและอนุมัติ',
  `submitted_at` datetime DEFAULT NULL COMMENT 'วันเวลาที่ครูส่งรายงาน',
  `approved_by` varchar(20) DEFAULT NULL COMMENT 'รหัสผู้อนุมัติ (ประธานกลุ่มสาระฯ หรือเจ้าหน้าที่งานหลักสูตร)',
  `approved_at` datetime DEFAULT NULL COMMENT 'วันเวลาที่กดอนุมัติรายงาน',
  `revision_note` text DEFAULT NULL COMMENT 'รายละเอียดที่ผู้อนุมัติแจ้งให้แก้ไข',
  PRIMARY KEY (`report_id`),
  UNIQUE KEY `uq_report_teacher_year_sem` (`teacher_id`,`academic_year`,`semester`),
  KEY `ix_report_status` (`status`),
  KEY `ix_report_year` (`academic_year`,`semester`),
  KEY `ix_report_approved_by` (`approved_by`),
  CONSTRAINT `fk_report_approver` FOREIGN KEY (`approved_by`) REFERENCES `TBTeacher` (`teacher_id`),
  CONSTRAINT `fk_report_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `TBTeacher` (`teacher_id`),
  CONSTRAINT `ck_report_academic_year` CHECK (`academic_year` between 2500 and 2700),
  CONSTRAINT `ck_report_semester` CHECK (`semester` in (1,2)),
  CONSTRAINT `ck_report_approved_fields` CHECK (`status` <> 'APPROVED' or `approved_by` is not null and `approved_at` is not null),
  CONSTRAINT `ck_report_revision_note` CHECK (`status` <> 'REVISION' or trim(coalesce(`revision_note`,'')) <> '')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ข้อมูลรอบรายงานและสถานะ (รายงานรายภาคเรียน)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `TBReport`
--

LOCK TABLES `TBReport` WRITE;
/*!40000 ALTER TABLE `TBReport` DISABLE KEYS */;
INSERT INTO `TBReport` VALUES
('R2569-001','teacher001',2569,1,'APPROVED','2027-01-02 17:02:35','teacher002','2027-01-02 17:02:48',NULL),
('R2569-002','teacher001',2569,2,'APPROVED','2027-01-02 20:17:18','teacher002','2027-01-02 20:17:33',NULL),
('R2569-003','teacher002',2569,1,'APPROVED','2027-01-02 17:08:58','teacher004','2027-01-02 17:10:03',NULL),
('R2569-004','teacher002',2569,2,'APPROVED','2027-01-02 19:40:34','teacher004','2027-01-02 19:41:48',NULL),
('R2569-005','teacher004',2569,1,'PENDING','2027-01-02 21:21:15',NULL,NULL,NULL);
/*!40000 ALTER TABLE `TBReport` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `TBSeminar`
--

DROP TABLE IF EXISTS `TBSeminar`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `TBSeminar` (
  `report_id` varchar(30) NOT NULL COMMENT 'รหัสรายงาน (1 รายงาน : 1 แถว)',
  `training_times` int(11) NOT NULL DEFAULT 0 COMMENT 'จำนวนการอบรม (ครั้ง)',
  `training_hours` decimal(6,2) NOT NULL DEFAULT 0.00 COMMENT 'จำนวนการอบรม (ชั่วโมง)',
  PRIMARY KEY (`report_id`),
  CONSTRAINT `fk_seminar_report` FOREIGN KEY (`report_id`) REFERENCES `TBReport` (`report_id`) ON DELETE CASCADE,
  CONSTRAINT `ck_seminar_times` CHECK (`training_times` >= 0),
  CONSTRAINT `ck_seminar_hours` CHECK (`training_hours` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ข้อมูลการพัฒนาตนเองของครู';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `TBSeminar`
--

LOCK TABLES `TBSeminar` WRITE;
/*!40000 ALTER TABLE `TBSeminar` DISABLE KEYS */;
INSERT INTO `TBSeminar` VALUES
('R2569-001',5,30.00),
('R2569-004',0,0.00);
/*!40000 ALTER TABLE `TBSeminar` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `TBSubject`
--

DROP TABLE IF EXISTS `TBSubject`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `TBSubject` (
  `subject_id` varchar(20) NOT NULL COMMENT 'รหัสวิชาที่เปิดสอน เช่น ค 21101',
  `subject_name` varchar(150) NOT NULL COMMENT 'ชื่อรายวิชา',
  `subject_type_id` varchar(20) NOT NULL COMMENT 'ประเภทของรายวิชา',
  `dept_id` varchar(20) NOT NULL COMMENT 'กลุ่มสาระการเรียนรู้ของรายวิชา',
  `unit_times` int(11) NOT NULL DEFAULT 0 COMMENT 'จำนวนหน่วยการเรียนรู้ของรายวิชา',
  `plan_times` int(11) NOT NULL DEFAULT 0 COMMENT 'จำนวนแผนการจัดการเรียนรู้',
  `total_hours` int(11) NOT NULL DEFAULT 0 COMMENT 'เวลารวมที่ใช้จัดการเรียนการสอน (ชั่วโมง)',
  `credits` decimal(3,1) NOT NULL COMMENT 'หน่วยกิต เช่น 1.0, 1.5',
  PRIMARY KEY (`subject_id`),
  KEY `ix_subject_dept` (`dept_id`),
  KEY `ix_subject_type` (`subject_type_id`),
  CONSTRAINT `fk_subject_dept` FOREIGN KEY (`dept_id`) REFERENCES `TBDepartment` (`dept_id`),
  CONSTRAINT `fk_subject_type` FOREIGN KEY (`subject_type_id`) REFERENCES `TBSubjectType` (`subject_type_id`),
  CONSTRAINT `ck_subject_credits` CHECK (`credits` > 0 and `credits` <= 10),
  CONSTRAINT `ck_subject_unit_times` CHECK (`unit_times` >= 0),
  CONSTRAINT `ck_subject_plan_times` CHECK (`plan_times` >= 0),
  CONSTRAINT `ck_subject_total_hours` CHECK (`total_hours` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ข้อมูลรายวิชาที่เปิดสอน';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `TBSubject`
--

LOCK TABLES `TBSubject` WRITE;
/*!40000 ALTER TABLE `TBSubject` DISABLE KEYS */;
INSERT INTO `TBSubject` VALUES
('1','1','ST01','D01',1,1,1,1.0),
('111111','111111','ST02','D02',1,1,1,1.0),
('ค 21101','คณิตศาสตร์ 1','ST01','D02',2,8,60,1.5),
('ค11111','คณิตศาสตร์','ST01','D02',4,10,20,1.0),
('ท 21101','ภาษาไทย 1','ST01','D01',2,8,60,1.5),
('ว 21101','วิทยาศาสตร์ 1','ST01','D03',2,8,60,1.5),
('อ 21101','ภาษาอังกฤษ 1','ST01','D08',2,8,60,1.5);
/*!40000 ALTER TABLE `TBSubject` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `TBSubjectType`
--

DROP TABLE IF EXISTS `TBSubjectType`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `TBSubjectType` (
  `subject_type_id` varchar(20) NOT NULL COMMENT 'รหัสประเภทวิชา เช่น ST01',
  `subject_type_name` varchar(50) NOT NULL COMMENT 'ชื่อประเภทวิชา เช่น พื้นฐาน, เพิ่มเติม',
  PRIMARY KEY (`subject_type_id`),
  UNIQUE KEY `uq_subject_type_name` (`subject_type_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ข้อมูลประเภทวิชา';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `TBSubjectType`
--

LOCK TABLES `TBSubjectType` WRITE;
/*!40000 ALTER TABLE `TBSubjectType` DISABLE KEYS */;
INSERT INTO `TBSubjectType` VALUES
('ST01','พื้นฐาน'),
('ST02','เพิ่มเติม');
/*!40000 ALTER TABLE `TBSubjectType` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `TBSupervision`
--

DROP TABLE IF EXISTS `TBSupervision`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `TBSupervision` (
  `supervision_id` varchar(20) NOT NULL COMMENT 'รหัสการนิเทศ เช่น SV001',
  `report_id` varchar(30) NOT NULL COMMENT 'รหัสรายงาน',
  `agency` varchar(150) DEFAULT NULL COMMENT 'ชื่อหน่วยงานที่ทำการนิเทศ (นักวิชาการ/ศึกษานิเทศก์)',
  `agency_times` int(11) NOT NULL DEFAULT 0 COMMENT 'จำนวนครั้งที่ได้รับการนิเทศจากหน่วยงาน',
  `buddy_dept_id` varchar(20) DEFAULT NULL COMMENT 'กลุ่มสาระของเพื่อนครูนิเทศ',
  `coach_dept_id` varchar(20) DEFAULT NULL COMMENT 'กลุ่มสาระของหัวหน้ากลุ่มสาระ',
  `coach_buddy_times` int(11) NOT NULL DEFAULT 0 COMMENT 'จำนวนครั้งจาก coach-buddy',
  `chair_times` int(11) NOT NULL DEFAULT 0 COMMENT 'จำนวนครั้งจากผู้บริหาร',
  PRIMARY KEY (`supervision_id`),
  KEY `ix_supervision_report` (`report_id`),
  KEY `ix_supervision_buddy` (`buddy_dept_id`),
  KEY `ix_supervision_coach` (`coach_dept_id`),
  CONSTRAINT `fk_supervision_buddy` FOREIGN KEY (`buddy_dept_id`) REFERENCES `TBDepartment` (`dept_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_supervision_coach` FOREIGN KEY (`coach_dept_id`) REFERENCES `TBDepartment` (`dept_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_supervision_report` FOREIGN KEY (`report_id`) REFERENCES `TBReport` (`report_id`) ON DELETE CASCADE,
  CONSTRAINT `ck_supervision_times` CHECK (`agency_times` >= 0 and `coach_buddy_times` >= 0 and `chair_times` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ข้อมูลการนิเทศการสอน';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `TBSupervision`
--

LOCK TABLES `TBSupervision` WRITE;
/*!40000 ALTER TABLE `TBSupervision` DISABLE KEYS */;
INSERT INTO `TBSupervision` VALUES
('SV001','R2569-001','ศึกษานิเทศก์ สพม.',2,'D02','D02',4,1);
/*!40000 ALTER TABLE `TBSupervision` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `TBTeacher`
--

DROP TABLE IF EXISTS `TBTeacher`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `TBTeacher` (
  `teacher_id` varchar(20) NOT NULL COMMENT 'รหัสครู (รหัสจาก Bookmark)',
  `prefix` varchar(20) NOT NULL COMMENT 'คำนำหน้า เช่น นาย นาง นางสาว',
  `gender` enum('ชาย','หญิง') NOT NULL COMMENT 'เพศ',
  `teacher_name` varchar(150) NOT NULL COMMENT 'ชื่อ - นามสกุลของครูผู้สอน',
  `dept_id` varchar(20) NOT NULL COMMENT 'กลุ่มสาระการเรียนรู้ที่ครูสังกัด',
  `hire_date` date NOT NULL COMMENT 'วันที่บรรจุ (ใช้คำนวณประสบการณ์สอน)',
  `eduTF` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = ตรงวิชาเอก, 0 = ไม่ตรงวิชาเอก',
  PRIMARY KEY (`teacher_id`),
  KEY `ix_teacher_dept` (`dept_id`),
  CONSTRAINT `fk_teacher_dept` FOREIGN KEY (`dept_id`) REFERENCES `TBDepartment` (`dept_id`),
  CONSTRAINT `ck_teacher_eduTF` CHECK (`eduTF` in (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ข้อมูลครูผู้สอน';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `TBTeacher`
--

LOCK TABLES `TBTeacher` WRITE;
/*!40000 ALTER TABLE `TBTeacher` DISABLE KEYS */;
INSERT INTO `TBTeacher` VALUES
('teacher001','นาง','หญิง','สมศรี ใจดี','D02','2015-05-01',1),
('teacher002','นาย','ชาย','วิชัย มั่นคง','D02','2010-05-01',1),
('teacher003','นางสาว','หญิง','ปิยะ แสงทอง','D01','2018-05-01',1),
('teacher004','นาย','ชาย','สมชาย หลักสูตร','D01','2012-05-01',0),
('teacher005','นาย','ชาย','ธนา ผู้อำนวยการ','D01','2005-05-01',1),
('teacher006','นางสาว','หญิง','เมตตา ปรึกษาดี','D09','2017-05-01',1);
/*!40000 ALTER TABLE `TBTeacher` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `TBTeaching`
--

DROP TABLE IF EXISTS `TBTeaching`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `TBTeaching` (
  `teaching_id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'รหัสรายการสอน',
  `report_id` varchar(30) NOT NULL COMMENT 'รหัสรายงาน (รายงานรายภาคเรียน)',
  `subject_id` varchar(20) NOT NULL COMMENT 'รหัสวิชาที่สอน',
  `class_level` varchar(20) NOT NULL COMMENT 'ระดับชั้นที่สอน (ม.1 - ม.6)',
  `room_times` int(11) NOT NULL COMMENT 'จำนวนห้องที่สอน',
  `period_times` int(11) NOT NULL COMMENT 'จำนวนคาบสอนต่อสัปดาห์',
  PRIMARY KEY (`teaching_id`),
  UNIQUE KEY `uq_teaching` (`report_id`,`subject_id`,`class_level`),
  KEY `ix_teaching_report` (`report_id`),
  KEY `ix_teaching_subject` (`subject_id`),
  CONSTRAINT `fk_teaching_report` FOREIGN KEY (`report_id`) REFERENCES `TBReport` (`report_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_teaching_subject` FOREIGN KEY (`subject_id`) REFERENCES `TBSubject` (`subject_id`),
  CONSTRAINT `ck_teaching_room_times` CHECK (`room_times` > 0),
  CONSTRAINT `ck_teaching_period_times` CHECK (`period_times` > 0)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='รายการสอนของครู (รายภาคเรียน)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `TBTeaching`
--

LOCK TABLES `TBTeaching` WRITE;
/*!40000 ALTER TABLE `TBTeaching` DISABLE KEYS */;
INSERT INTO `TBTeaching` VALUES
(1,'R2569-001','ค 21101','ม.1',3,3),
(2,'R2569-001','ค 21101','ม.2',3,3),
(3,'R2569-003','ค11111','ม.1',8,2),
(4,'R2569-004','111111','ม.1',9,2),
(5,'R2569-002','111111','ม.1',1,2),
(6,'R2569-005','1','ม.1',1,2);
/*!40000 ALTER TABLE `TBTeaching` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `TBUsers`
--

DROP TABLE IF EXISTS `TBUsers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `TBUsers` (
  `user_id` varchar(20) NOT NULL COMMENT 'รหัสผู้ใช้งานระบบ',
  `teacher_id` varchar(20) DEFAULT NULL COMMENT 'รหัสครูที่ผูกกับบัญชี (เว้นว่างได้สำหรับ ADMIN/DIRECTOR)',
  `username` varchar(50) NOT NULL COMMENT 'ชื่อผู้ใช้งานสำหรับเข้าสู่ระบบ',
  `password` varchar(255) NOT NULL COMMENT 'รหัสผ่านสำหรับเข้าสู่ระบบ (เก็บแบบแฮช)',
  `role` enum('TEACHER','DEPT_HEAD','CURRICULUM_OFFICER','DIRECTOR','ADMIN') NOT NULL COMMENT 'สิทธิ์การใช้งานระบบ',
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_teacher` (`teacher_id`),
  CONSTRAINT `fk_users_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `TBTeacher` (`teacher_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ข้อมูลผู้ใช้งานระบบ';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `TBUsers`
--

LOCK TABLES `TBUsers` WRITE;
/*!40000 ALTER TABLE `TBUsers` DISABLE KEYS */;
INSERT INTO `TBUsers` VALUES
('user001','teacher001','teacher','$2y$10$bySEi3O0C/iN3hpFLG67e.KBrD/ZBlcX7r1QbymUFy0rniqKKPSdi','TEACHER'),
('user002','teacher002','head','$2y$10$bySEi3O0C/iN3hpFLG67e.KBrD/ZBlcX7r1QbymUFy0rniqKKPSdi','DEPT_HEAD'),
('user003','teacher003','teacher2','$2y$10$bySEi3O0C/iN3hpFLG67e.KBrD/ZBlcX7r1QbymUFy0rniqKKPSdi','DEPT_HEAD'),
('user004','teacher004','curriculum','$2y$10$bySEi3O0C/iN3hpFLG67e.KBrD/ZBlcX7r1QbymUFy0rniqKKPSdi','CURRICULUM_OFFICER'),
('user005','teacher005','director','$2y$10$bySEi3O0C/iN3hpFLG67e.KBrD/ZBlcX7r1QbymUFy0rniqKKPSdi','DIRECTOR'),
('user006',NULL,'admin','$2y$10$bySEi3O0C/iN3hpFLG67e.KBrD/ZBlcX7r1QbymUFy0rniqKKPSdi','ADMIN'),
('user007','teacher006','teacher3','$2y$10$bySEi3O0C/iN3hpFLG67e.KBrD/ZBlcX7r1QbymUFy0rniqKKPSdi','DEPT_HEAD');
/*!40000 ALTER TABLE `TBUsers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `admin_audit_log`
--

DROP TABLE IF EXISTS `admin_audit_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin_audit_log` (
  `audit_id` varchar(20) NOT NULL,
  `user_id` varchar(20) DEFAULT NULL,
  `username` varchar(50) NOT NULL,
  `action` varchar(20) NOT NULL COMMENT 'INSERT / UPDATE / DELETE / BACKUP / RESTORE',
  `table_name` varchar(64) DEFAULT NULL,
  `row_key` varchar(255) DEFAULT NULL,
  `before_json` longtext DEFAULT NULL,
  `after_json` longtext DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`audit_id`),
  KEY `ix_admin_audit_created` (`created_at`),
  KEY `ix_admin_audit_action` (`action`,`created_at`),
  KEY `ix_admin_audit_table` (`table_name`,`created_at`),
  CONSTRAINT `ck_admin_audit_action` CHECK (`action` in ('INSERT','UPDATE','DELETE','BACKUP','RESTORE'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admin_audit_log`
--

LOCK TABLES `admin_audit_log` WRITE;
/*!40000 ALTER TABLE `admin_audit_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `admin_audit_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `id_sequence`
--

DROP TABLE IF EXISTS `id_sequence`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `id_sequence` (
  `prefix` varchar(16) NOT NULL,
  `last_no` int(10) unsigned NOT NULL DEFAULT 0,
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`prefix`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ตัวนับรหัสอัตโนมัติ prefix + เลขลำดับ';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `id_sequence`
--

LOCK TABLES `id_sequence` WRITE;
/*!40000 ALTER TABLE `id_sequence` DISABLE KEYS */;
INSERT INTO `id_sequence` VALUES
('audit',0,NULL),
('SV',1,'2027-01-02 16:54:38'),
('user',7,'2027-01-02 16:54:38');
/*!40000 ALTER TABLE `id_sequence` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2027-01-02 21:26:11
