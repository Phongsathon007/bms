<?php
// =====================================================================
//  ตั้งค่าการเชื่อมต่อฐานข้อมูล
//  แก้ไฟล์นี้ไฟล์เดียวถ้า MySQL/MariaDB ของคุณไม่ใช่ค่าเริ่มต้น
//  XAMPP ค่าเริ่มต้น: host 127.0.0.1, user root, รหัสผ่านว่าง
// =====================================================================

const DB_HOST   = '127.0.0.1';
const DB_PORT   = 3306;
const DB_SOCKET = '';          // ใช้เมื่อเชื่อมผ่าน socket เช่น '/tmp/mysql.sock'
const DB_NAME   = 'benjama';
const DB_USER   = 'root';
const DB_PASS   = '';

date_default_timezone_set('Asia/Bangkok');

const APP_TITLE   = 'ระบบรายงานการใช้หลักสูตรสถานศึกษา';
const SCHOOL_NAME = 'โรงเรียนเบญจมานุสรณ์';
// ปีการศึกษาที่ระบบใช้เป็นค่าเริ่มต้น (เว้นว่าง = ใช้ปีที่ตั้ง is_current = 1)
const DEFAULT_YEAR_BE = 2569;

// =====================================================================
//  ระบบจัดการฐานข้อมูลสำหรับ ADMIN (สำรอง / กู้คืน)
//  โฟลเดอร์เก็บไฟล์สำรองต้องอยู่นอก webroot และ PHP ต้องเขียนได้
//  ค่าเริ่มต้นสำหรับ XAMPP: <xampp>/temp/benjama-backups (แก้ผ่าน env BENJAMA_BACKUP_DIR ได้)
// =====================================================================
define('BACKUP_DIR', getenv('BENJAMA_BACKUP_DIR') ?: dirname(__DIR__, 3) . '/temp/benjama-backups');
define('BACKUP_KEEP', 10);            // เก็บไฟล์สำรองล่าสุดกี่ไฟล์ (ไฟล์เก่ากว่าจะถูกลบอัตโนมัติ)
define('BACKUP_MAX_UPLOAD', 20 * 1024 * 1024); // ขนาดไฟล์อัปโหลดกู้คืนสูงสุด (bytes)
