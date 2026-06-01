<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');

ensure_notification_field();
$message = '';
$error = '';
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['approval_action'])) {
    $approvalAction = $_POST['approval_action'];
    $allowedApprovals = ['Approved', 'Rejected'];

    if (!in_array($approvalAction, $allowedApprovals, true)) {
        $error = 'Invalid approval action.';
    } elseif (!empty($_POST['schedule_ids']) && is_array($_POST['schedule_ids'])) {
        $scheduleIds = array_map('intval', $_POST['schedule_ids']);
        $scheduleIds = array_filter($scheduleIds, fn($id) => $id > 0);

        if (empty($scheduleIds)) {
            $error = 'Please select at least one schedule request to update.';
        } else {
            $placeholders = implode(',', array_fill(0, count($scheduleIds), '?'));
            $updateStmt = db()->prepare("UPDATE schedules SET approval_status = ?, focal_notification = 1 WHERE id IN ($placeholders) AND approval_status = ?");
            $params = array_merge([$approvalAction], $scheduleIds, ['Pending']);
            $updateStmt->execute($params);
            if ($updateStmt->rowCount() > 0) {
                $message = 'Schedule request(s) ' . strtolower($approvalAction) . ' successfully.';
            } else {
                $error = 'Unable to update the selected schedule requests. Only pending items can be changed.';
            }
        }
    } elseif (!empty($_POST['schedule_id'])) {
        $scheduleId = intval($_POST['schedule_id']);
        if ($scheduleId <= 0) {
            $error = 'Invalid schedule request.';
        } else {
            $updateStmt = db()->prepare('UPDATE schedules SET approval_status = ?, focal_notification = 1 WHERE id = ? AND approval_status = ?');
            $updateStmt->execute([$approvalAction, $scheduleId, 'Pending']);
            if ($updateStmt->rowCount() > 0) {
                $message = 'Schedule request ' . strtolower($approvalAction) . ' successfully.';
            } else {
                $error = 'Unable to update the schedule request. Only pending items can be changed.';
            }
        }
    }
}

$pendingInboxCount = db()->query("SELECT COUNT(*) FROM schedules WHERE approval_status = 'Pending'")->fetchColumn();

$inboxStmt = db()->prepare('SELECT sch.id, sch.scheduled_date, sch.location, s.name AS student_name, s.section AS student_section, q.name AS course_name, ca.assessment_name, cu.name AS curriculum_name, u1.full_name AS coordinator_name, u2.full_name AS focal_name
    FROM schedules sch
    JOIN assessments a ON sch.assessment_id = a.id
    LEFT JOIN course_assessments ca ON a.course_assessment_id = ca.id
    JOIN students s ON a.student_id = s.id
    JOIN courses q ON a.course_id = q.id
    JOIN curriculums cu ON a.curriculum_id = cu.id
    JOIN requests r ON r.student_id = a.student_id
        AND r.course_id = a.course_id
        AND r.curriculum_id = a.curriculum_id
    JOIN users u1 ON r.coordinator_id = u1.id
    JOIN users u2 ON r.focal_id = u2.id
    WHERE sch.approval_status = ?
    ORDER BY sch.scheduled_date ASC');
$inboxStmt->execute(['Pending']);
$inboxItems = $inboxStmt->fetchAll();

render_head('Admin Inbox');
render_sidebar('inbox.php');
render_header('Inbox', 'Review schedule approval requests from focal officers.');
?>
<?php if ($message): ?><div class="alert"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="card">
    <form method="post" id="batchForm" style="margin-bottom: 16px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
        <button class="button primary" type="submit" name="approval_action" value="Approved">Approve Selected</button>
        <button class="button danger" type="submit" name="approval_action" value="Rejected">Reject Selected</button>
        <span style="color:#55606f;">Select pending schedule requests to approve or reject them.</span>
    </form>
    <div style="overflow-x:auto;">
    <table>
        <thead>
            <tr>
                <th><input type="checkbox" id="selectAll"></th>
                <th>ID</th>
                <th>Date</th>
                <th>Student</th>
                <th>Section</th>
                <th>Course</th>
                <th>Assessment</th>
                <th>Curriculum</th>
                <th>Coordinator</th>
                <th>Focal</th>
                <th>Location</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($inboxItems as $item): ?>
                <tr>
                    <td><input type="checkbox" name="schedule_ids[]" form="batchForm" value="<?= htmlspecialchars($item['id']) ?>"></td>
                    <td><?= htmlspecialchars($item['id']) ?></td>
                    <td><?= htmlspecialchars($item['scheduled_date']) ?></td>
                    <td><?= htmlspecialchars($item['student_name']) ?></td>
                    <td><?= htmlspecialchars($item['student_section'] ?? '') ?></td>
                    <td><?= htmlspecialchars($item['course_name']) ?></td>
                    <td><?= htmlspecialchars($item['assessment_name'] ?? '') ?></td>
                    <td><?= htmlspecialchars($item['curriculum_name']) ?></td>
                    <td><?= htmlspecialchars($item['coordinator_name']) ?></td>
                    <td><?= htmlspecialchars($item['focal_name']) ?></td>
                    <td><?= htmlspecialchars($item['location']) ?></td>
                    <td>
                        <form method="post" style="display:inline-block; margin-right:6px;">
                            <input type="hidden" name="schedule_id" value="<?= htmlspecialchars($item['id']) ?>">
                            <input type="hidden" name="approval_action" value="Approved">
                            <button class="button primary" type="submit">Approve</button>
                        </form>
                        <form method="post" style="display:inline-block;">
                            <input type="hidden" name="schedule_id" value="<?= htmlspecialchars($item['id']) ?>">
                            <input type="hidden" name="approval_action" value="Rejected">
                            <button class="button danger" type="submit">Reject</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($inboxItems)): ?><tr><td colspan="12">No pending inbox items.</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
</div>
<script>
document.getElementById('selectAll')?.addEventListener('change', function() {
    document.querySelectorAll('input[name="schedule_ids[]"]').forEach(function(checkbox) {
        checkbox.checked = this.checked;
    }, this);
});
</script>
<?php render_footer();
