<?php
/**
 * แต่งตั้งประธานกลุ่มสาระการเรียนรู้ / หัวหน้ากลุ่มงาน (สำหรับ ADMIN)
 */
require_once dirname(__DIR__) . '/inc/layout.php';

$user = require_login();
if (($user['role'] ?? '') !== 'ADMIN') {
    error_page(403, 'หน้านี้สำหรับผู้ดูแลระบบ (ADMIN)', 'บัญชีของคุณไม่มีสิทธิ์เข้าถึงหน้านี้', $user);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $heads = $_POST['dept_head_id'] ?? [];
    if (!is_array($heads)) {
        $heads = [];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $depts = all('SELECT dept_id, dept_head_id FROM TBDepartment ORDER BY dept_id');
        $oldHeads = [];
        $newHeads = [];

        foreach ($depts as $d) {
            $deptId = (string)$d['dept_id'];
            $oldHead = trim((string)($d['dept_head_id'] ?? ''));
            if ($oldHead !== '') {
                $oldHeads[] = $oldHead;
            }

            $newHead = trim((string)($heads[$deptId] ?? ''));
            if ($newHead !== '') {
                $valid = scalar(
                    'SELECT teacher_id FROM TBTeacher WHERE teacher_id = ? AND dept_id = ?',
                    [$newHead, $deptId]
                );
                if (!$valid) {
                    $newHead = '';
                }
            }

            q(
                'UPDATE TBDepartment SET dept_head_id = ? WHERE dept_id = ?',
                [$newHead !== '' ? $newHead : null, $deptId]
            );
            if ($newHead !== '') {
                $newHeads[] = $newHead;
            }
        }

        // ปรับสิทธิ์ผู้ถูกแต่งตั้งให้เป็น DEPT_HEAD (เฉพาะบัญชีที่เดิมเป็น TEACHER)
        $newHeads = array_values(array_unique($newHeads));
        foreach ($newHeads as $tid) {
            q("UPDATE TBUsers SET role = 'DEPT_HEAD' WHERE teacher_id = ? AND role = 'TEACHER'", [$tid]);
        }

        // คืนสิทธิ์อดีตประธานที่ไม่ได้เป็นประธานกลุ่มใดแล้วกลับเป็น TEACHER (เฉพาะบัญชีที่เดิมเป็น DEPT_HEAD)
        $removedHeads = array_diff(array_unique($oldHeads), $newHeads);
        foreach ($removedHeads as $tid) {
            q("UPDATE TBUsers SET role = 'TEACHER' WHERE teacher_id = ? AND role = 'DEPT_HEAD'", [$tid]);
        }

        $pdo->commit();
        flash('บันทึกการแต่งตั้งประธานกลุ่มสาระฯ / หัวหน้างานเรียบร้อยแล้ว');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('บันทึกไม่สำเร็จ ' . $e->getMessage(), 'err');
    }
    redirect('departments.php');
}

$depts = all(
    'SELECT d.dept_id, d.dept_name, d.dept_head_id,
            COUNT(t.teacher_id) AS teacher_count
       FROM TBDepartment d
       LEFT JOIN TBTeacher t ON t.dept_id = d.dept_id
      GROUP BY d.dept_id, d.dept_name, d.dept_head_id
      ORDER BY d.dept_id'
);

$teachersByDept = [];
foreach (all('SELECT teacher_id, prefix, teacher_name, dept_id FROM TBTeacher ORDER BY teacher_name, teacher_id') as $t) {
    $teachersByDept[(string)$t['dept_id']][] = $t;
}

page_head('ประธานกลุ่มสาระ', $user);
?>
<div class="page-head">
  <div class="page-head-copy">
    <span class="eyebrow">ผู้ดูแลระบบ · จัดการสิทธิ์อนุมัติ</span>
    <h1>ประธานกลุ่มสาระการเรียนรู้ / กลุ่มงาน</h1>
    <p class="page-sub">เมื่อเลือกประธานหรือหัวหน้างาน ระบบจะปรับสิทธิ์บัญชีของครูท่านนั้นเป็นประธานกลุ่มสาระฯ ให้อัตโนมัติ</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-line" href="../dashboard.php"><?= ui_icon('home') ?>กลับหน้าหลัก</a>
  </div>
</div>

<div class="card">
  <form method="post" action="departments.php">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <div class="table-scroll">
      <table class="data-table">
        <thead>
          <tr>
            <th style="width:90px">รหัส</th>
            <th>ชื่อกลุ่มสาระการเรียนรู้ / กลุ่มงาน</th>
            <th class="num" style="width:110px">จำนวนครู</th>
            <th style="min-width:260px">ประธานกลุ่มสาระฯ / หัวหน้างาน (ผู้อนุมัติ)</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($depts as $d):
          $did = (string)$d['dept_id'];
          $dTeachers = $teachersByDept[$did] ?? [];
          $curHead = (string)($d['dept_head_id'] ?? '');
        ?>
          <tr>
            <td><strong><?= h($did) ?></strong></td>
            <td><?= h(dept_full_label((string)$d['dept_name'], $did)) ?></td>
            <td class="num"><?= (int)$d['teacher_count'] ?> คน</td>
            <td>
              <select name="dept_head_id[<?= h($did) ?>]">
                <option value="">-- ยังไม่ระบุ --</option>
                <?php foreach ($dTeachers as $t):
                  $tid = (string)$t['teacher_id'];
                ?>
                  <option value="<?= h($tid) ?>" <?= $curHead === $tid ? 'selected' : '' ?>>
                    <?= h(teacher_name($t)) ?> (<?= h($tid) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="form-actions" style="margin-top:1rem;padding-top:1rem;border-top:1px solid var(--line-soft);display:flex;justify-content:flex-end">
      <button class="btn" type="submit"><?= ui_icon('check') ?>บันทึกการแต่งตั้งประธานกลุ่มสาระฯ</button>
    </div>
  </form>
</div>
<?php page_foot(); ?>
