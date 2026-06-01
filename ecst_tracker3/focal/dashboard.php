<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('focal');

ensure_notification_field();
$user = current_user();

$totalRequestsStmt = db()->prepare('SELECT COUNT(*) FROM requests WHERE focal_id = ?');
$totalRequestsStmt->execute([$user['id']]);
$totalRequests = $totalRequestsStmt->fetchColumn();

$pendingRequestsStmt = db()->prepare('SELECT COUNT(*) FROM requests WHERE focal_id = ? AND status = ?');
$pendingRequestsStmt->execute([$user['id'], 'Pending']);
$pendingRequests = $pendingRequestsStmt->fetchColumn();

$totalSchedulesStmt = db()->prepare('SELECT COUNT(*) FROM schedules sch
    JOIN assessments a ON sch.assessment_id = a.id
    JOIN requests r ON r.student_id = a.student_id
        AND r.course_id = a.course_id
        AND r.curriculum_id = a.curriculum_id
    WHERE r.focal_id = ?
      AND sch.status = ?
      AND sch.scheduled_date >= current_date()');
$totalSchedulesStmt->execute([$user['id'], 'Scheduled']);
$totalSchedules = $totalSchedulesStmt->fetchColumn();

$requestsStmt = db()->prepare('SELECT r.id, s.name AS student_name, s.section AS student_section, q.name AS course_name, cu.name AS curriculum_name, r.status, r.notes, r.updated_at
    FROM requests r
    JOIN students s ON r.student_id = s.id
    JOIN curriculums cu ON r.curriculum_id = cu.id
    JOIN courses q ON r.course_id = q.id
    WHERE r.focal_id = ?
    ORDER BY r.updated_at DESC');
$requestsStmt->execute([$user['id']]);
$requests = $requestsStmt->fetchAll();

$schedulesStmt = db()->prepare('SELECT sch.id, sch.scheduled_date, sch.location, sch.status, st.name AS student_name, st.section AS student_section, q.name AS course_name
    FROM schedules sch
    JOIN assessments a ON sch.assessment_id = a.id
    JOIN students st ON a.student_id = st.id
    JOIN courses q ON a.course_id = q.id
    JOIN requests r ON r.student_id = a.student_id
        AND r.course_id = a.course_id
        AND r.curriculum_id = a.curriculum_id
    WHERE r.focal_id = ?
      AND sch.status = ?
      AND sch.scheduled_date >= current_date()
    ORDER BY sch.scheduled_date ASC
    LIMIT 8');
$schedulesStmt->execute([$user['id'], 'Scheduled']);
$schedules = $schedulesStmt->fetchAll();

$pendingInboxCount = db()->prepare('SELECT COUNT(*) FROM requests WHERE focal_id = ? AND status = ?');
$pendingInboxCount->execute([$user['id'], 'Pending']);
$pendingInboxCount = $pendingInboxCount->fetchColumn();
$focalNotificationCount = db()->prepare('SELECT COUNT(*) FROM schedules sch JOIN assessments a ON sch.assessment_id = a.id JOIN requests r ON r.student_id = a.student_id AND r.course_id = a.course_id AND r.curriculum_id = a.curriculum_id WHERE r.focal_id = ? AND sch.focal_notification = 1');
$focalNotificationCount->execute([$user['id']]);
$focalNotificationCount = $focalNotificationCount->fetchColumn();
$messageInboxCountStmt = db()->prepare('SELECT COUNT(*) FROM messages WHERE recipient_id = ? AND message_notification = 1');
$messageInboxCountStmt->execute([$user['id']]);
$messageInboxCount = $messageInboxCountStmt->fetchColumn();
$totalInboxCount = intval($pendingInboxCount) + intval($focalNotificationCount) + intval($messageInboxCount);
$headerActions = '<a href="inbox.php" class="inbox-icon" title="Inbox">✉️' .
    ($totalInboxCount > 0 ? '<span class="badge">' . $totalInboxCount . '</span>' : '') .
    '</a>';

render_head('Focal Dashboard');
render_sidebar('dashboard.php');
render_header('Focal Dashboard', 'Overview of your requests, schedules, and upcoming work.', $headerActions);
?>
<div class="cards">
    <div class="card"><strong>Total Requests</strong><div class="value"><?= htmlspecialchars($totalRequests) ?></div></div>
    <div class="card"><strong>Pending Requests</strong><div class="value"><?= htmlspecialchars($pendingRequests) ?></div></div>
    <div class="card"><strong>Scheduled Assessments</strong><div class="value"><?= htmlspecialchars($totalSchedules) ?></div></div>
</div>

<div class="card" style="margin-top:24px;">
    <h2>Recent Requests</h2>
    <table>
        <thead>
            <tr><th>ID</th><th>Student</th><th>Section</th><th>Course</th><th>Curriculum</th><th>Status</th><th>Updated At</th></tr>
        </thead>
        <tbody>
            <?php foreach ($requests as $request): ?>
                <tr>
                    <td><?= htmlspecialchars($request['id']) ?></td>
                    <td><?= htmlspecialchars($request['student_name']) ?></td>
                    <td><?= htmlspecialchars($request['student_section'] ?? '') ?></td>
                    <td><?= htmlspecialchars($request['course_name']) ?></td>
                    <td><?= htmlspecialchars($request['curriculum_name']) ?></td>
                    <td><?= htmlspecialchars($request['status']) ?></td>
                    <td><?= htmlspecialchars($request['updated_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($requests)): ?><tr><td colspan="6">No requests assigned yet.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<div class="card" style="margin-top:24px;">
    <h2>Upcoming Schedules</h2>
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
            <?php if (empty($schedules)): ?><tr><td colspan="7">No scheduled assessments found.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php render_footer();
