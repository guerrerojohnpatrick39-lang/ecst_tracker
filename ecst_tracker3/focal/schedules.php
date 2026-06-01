    <?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('focal');

$user = current_user();

$statusFilter = trim($_GET['status'] ?? '');
$courseFilter = intval($_GET['course'] ?? 0);
$scheduledDate = trim($_GET['date'] ?? '');
$studentFilter = trim($_GET['student'] ?? '');
$courses = db()->query('SELECT id, name FROM courses ORDER BY name')->fetchAll();
$where = ['r.focal_id = ?'];
$params = [$user['id']];

if ($statusFilter) {
    $where[] = 'sch.status = ?';
    $params[] = $statusFilter;
}
if ($courseFilter) {
    $where[] = 'q.id = ?';
    $params[] = $courseFilter;
}
if ($scheduledDate) {
    $where[] = 'sch.scheduled_date = ?';
    $params[] = $scheduledDate;
}
if ($studentFilter) {
    $where[] = '(st.name LIKE ? OR st.section LIKE ?)';
    $params[] = '%' . $studentFilter . '%';
    $params[] = '%' . $studentFilter . '%';
}

$sql = 'SELECT sch.id, sch.scheduled_date, sch.location, sch.status, st.name AS student_name, st.section AS student_section, q.name AS course_name
    FROM schedules sch
    JOIN assessments a ON sch.assessment_id = a.id
    JOIN students st ON a.student_id = st.id
    JOIN courses q ON a.course_id = q.id
    JOIN requests r ON r.student_id = a.student_id
        AND r.course_id = a.course_id
        AND r.curriculum_id = a.curriculum_id';

if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY sch.scheduled_date ASC';

$schedulesStmt = db()->prepare($sql);
$schedulesStmt->execute($params);
$schedules = $schedulesStmt->fetchAll();

render_head('Assessment Schedules');
render_sidebar('schedules.php');
render_header('Assessment Schedules', 'Track scheduled assessments for your assigned requests.');
?>
<div class="card">
    <div class="filter-bar">
        <form method="get" style="display:flex; flex-wrap:wrap; gap:15px; align-items:flex-end;">
            <div style="flex:1; min-width:180px;">
                <label for="student">Student / Section:</label>
                <input id="student" type="text" name="student" value="<?= htmlspecialchars($studentFilter) ?>" placeholder="Search name or section">
            </div>
            <div style="flex:1; min-width:180px;">
                <label for="course">Course:</label>
                <select id="course" name="course">
                    <option value="">All courses</option>
                    <?php foreach ($courses as $course): ?>
                        <option value="<?= htmlspecialchars($course['id']) ?>" <?= $courseFilter === intval($course['id']) ? 'selected' : '' ?>><?= htmlspecialchars($course['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex:1; min-width:180px;">
                <label for="date">Date:</label>
                <input id="date" type="date" name="date" value="<?= htmlspecialchars($scheduledDate) ?>">
            </div>
            <div style="flex:1; min-width:180px;">
                <label for="status">Status:</label>
                <select id="status" name="status">
                    <option value="">All statuses</option>
                    <option value="Scheduled" <?= $statusFilter === 'Scheduled' ? 'selected' : '' ?>>Scheduled</option>
                    <option value="Completed" <?= $statusFilter === 'Completed' ? 'selected' : '' ?>>Completed</option>
                    <option value="Cancelled" <?= $statusFilter === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                </select>
            </div>
            <div style="align-self:flex-end;">
                <button class="button secondary" type="submit">Filter</button>
            </div>
        </form>
    </div>
    <table>
        <thead>
            <tr><th>ID</th><th>Date</th><th>Student</th><th>Section</th><th>Course</th><th>Location</th><th>Status</th></tr>
        </thead>
        <tbody>
            <?php foreach ($schedules as $schedule): ?>
                <tr>
                    <td><?= htmlspecialchars($schedule['id']) ?></td>
                    <td><?= htmlspecialchars($schedule['scheduled_date']) ?></td>
                    <td><?= htmlspecialchars($schedule['student_name']) ?></td>
                    <td><?= htmlspecialchars($schedule['student_section'] ?? '') ?></td>
                    <td><?= htmlspecialchars($schedule['course_name']) ?></td>
                    <td><?= htmlspecialchars($schedule['location']) ?></td>
                    <td><?= htmlspecialchars($schedule['status']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($schedules)): ?><tr><td colspan="7">No assessment schedules found.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php render_footer();
