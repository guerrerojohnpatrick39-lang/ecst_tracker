<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');

$courses = db()->query('SELECT id, name FROM courses ORDER BY name')->fetchAll();
$courseList = $courses;
$filterCourse = intval($_GET['course'] ?? 0);
$selectedCourseName = '';
if ($filterCourse) {
    $courseStmt = db()->prepare('SELECT name FROM courses WHERE id = ?');
    $courseStmt->execute([$filterCourse]);
    $selectedCourseName = $courseStmt->fetchColumn() ?: '';
}

$totalUsers = db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
$totalCourses = count($courseList);
$totalAssessments = db()->query('SELECT COUNT(*) FROM assessments')->fetchColumn();
$totalRequests = db()->query('SELECT COUNT(*) FROM requests')->fetchColumn();
$totalSchedules = db()->query('SELECT COUNT(*) FROM schedules')->fetchColumn();
$requestStatuses = db()->query('SELECT status, COUNT(*) AS total FROM requests GROUP BY status')->fetchAll();

$courseAssessmentSql = 'SELECT q.id, q.name, COUNT(a.id) AS total_results
     FROM courses q
     LEFT JOIN assessments a ON a.course_id = q.id';
$params = [];
if ($filterCourse) {
    $courseAssessmentSql .= ' WHERE q.id = ?';
    $params[] = $filterCourse;
}
$courseAssessmentSql .= ' GROUP BY q.id, q.name ORDER BY q.name';
$courseAssessmentCounts = db()->prepare($courseAssessmentSql);
$courseAssessmentCounts->execute($params);
$courseAssessmentCounts = $courseAssessmentCounts->fetchAll();

$pendingInboxCount = db()->query("SELECT COUNT(*) FROM schedules WHERE approval_status = 'Pending'")->fetchColumn();
$headerActions = '<a href="inbox.php" class="inbox-icon" title="Inbox">✉️' .
    ($pendingInboxCount > 0 ? '<span class="badge">' . intval($pendingInboxCount) . '</span>' : '') .
    '</a>';

render_head('Admin Dashboard');
render_sidebar('dashboard.php');
render_header('Admin Dashboard', 'View assessment results and summaries for all courses.', $headerActions);
?>
<div class="cards">
    <div class="card"><strong>Total Users</strong><div class="value"><?= htmlspecialchars($totalUsers) ?></div></div>
    <div class="card"><strong>Total Courses</strong><div class="value"><?= htmlspecialchars($totalCourses) ?></div></div>
    <div class="card"><strong>Total Assessments</strong><div class="value"><?= htmlspecialchars($totalAssessments) ?></div></div>
    <div class="card"><strong>Total Requests</strong><div class="value"><?= htmlspecialchars($totalRequests) ?></div></div>
    <div class="card"><strong>Total Schedules</strong><div class="value"><?= htmlspecialchars($totalSchedules) ?></div></div>
</div>

<div class="card" style="margin-top: 20px;">
    <h2 style="margin:0 0 16px; font-size:1.1rem;">Request summary by status</h2>
    <table>
        <thead>
            <tr><th>Status</th><th>Total Requests</th></tr>
        </thead>
        <tbody>
            <?php foreach ($requestStatuses as $row): ?>
                <tr><td><?= htmlspecialchars($row['status']) ?></td><td><?= htmlspecialchars($row['total']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (empty($requestStatuses)): ?><tr><td colspan="2">No request data available.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<div class="card">
    <h2 style="margin:0 0 16px; font-size:1.1rem;">Assessment summary by course</h2>
    <table>
        <thead>
            <tr>
                <th>Course</th>
                <th>Assessment Results</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($courseAssessmentCounts as $course): ?>
                <tr>
                    <td><?= htmlspecialchars($course['name']) ?></td>
                    <td><?= htmlspecialchars($course['total_results']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php render_footer();
