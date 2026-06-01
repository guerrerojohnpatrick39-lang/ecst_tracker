<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('focal');

ensure_notification_field();
$message = '';
$error = '';
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $allowedStatuses = ['Approved', 'Rejected'];

    $requestIds = [];
    if (!empty($_POST['request_ids']) && is_array($_POST['request_ids'])) {
        $requestIds = array_filter(array_map('intval', $_POST['request_ids']));
    } elseif (!empty($_POST['request_id'])) {
        $requestIds = [intval($_POST['request_id'])];
    }

    if (empty($requestIds) || !in_array($action, $allowedStatuses, true)) {
        $error = 'Invalid request action or no items selected.';
    } else {
        $placeholders = implode(',', array_fill(0, count($requestIds), '?'));
        $notePrefix = $action === 'Approved' ? 'Focal approved request for ' : 'Focal rejected request for ';
        $approvalMessage = $action === 'Approved' ? 'Approved' : 'Rejected';
        $updateStmt = db()->prepare(
            'UPDATE requests r
             JOIN students s ON r.student_id = s.id
             SET r.status = ?, r.updated_at = current_timestamp(),
                 r.coordinator_notification = 1,
                 r.notes = CASE
                     WHEN COALESCE(r.notes, "") = "" THEN CONCAT(?, s.name, ". Message: ", ?)
                     ELSE CONCAT(r.notes, " | ", ?, s.name, ". Message: ", ?)
                 END
             WHERE r.id IN (' . $placeholders . ') AND r.focal_id = ? AND r.status = ?'
        );
        $params = array_merge([
            $action,
            $notePrefix,
            $approvalMessage,
            $notePrefix,
            $approvalMessage,
        ], $requestIds, [$user['id'], 'Pending']);
        $updateStmt->execute($params);
        if ($updateStmt->rowCount() > 0) {
            $updatedCount = $updateStmt->rowCount();
            $message = $updatedCount . ' request' . ($updatedCount === 1 ? '' : 's') . ' updated to ' . htmlspecialchars($action) . '.';
        } else {
            $error = 'Unable to update the selected request(s). Only pending requests assigned to you can be changed.';
        }
    }
}

$pendingCountStmt = db()->prepare('SELECT COUNT(*) FROM requests WHERE focal_id = ? AND status = ?');
$pendingCountStmt->execute([$user['id'], 'Pending']);
$pendingInboxCount = $pendingCountStmt->fetchColumn();
$focalNotificationCount = db()->prepare('SELECT COUNT(*) FROM schedules sch JOIN assessments a ON sch.assessment_id = a.id JOIN requests r ON r.student_id = a.student_id AND r.course_id = a.course_id AND r.curriculum_id = a.curriculum_id WHERE r.focal_id = ? AND sch.focal_notification = 1');
$focalNotificationCount->execute([$user['id']]);
$focalNotificationCount = $focalNotificationCount->fetchColumn();
$messageInboxCountStmt = db()->prepare('SELECT COUNT(*) FROM messages WHERE recipient_id = ? AND message_notification = 1');
$messageInboxCountStmt->execute([$user['id']]);
$messageInboxCount = $messageInboxCountStmt->fetchColumn();
$dbClear = db()->prepare('UPDATE schedules sch JOIN assessments a ON sch.assessment_id = a.id JOIN requests r ON r.student_id = a.student_id AND r.course_id = a.course_id AND r.curriculum_id = a.curriculum_id SET sch.focal_notification = 0 WHERE r.focal_id = ? AND sch.focal_notification = 1');
$dbClear->execute([$user['id']]);
db()->prepare('UPDATE messages SET message_notification = 0 WHERE recipient_id = ? AND message_notification = 1')->execute([$user['id']]);

$requestsStmt = db()->prepare('SELECT r.id, s.name AS student_name, s.section AS student_section, q.name AS course_name, ca.assessment_name, cu.name AS curriculum_name, r.status, r.notes, r.updated_at, r.email
    FROM requests r
    JOIN students s ON r.student_id = s.id
    JOIN courses q ON r.course_id = q.id
    LEFT JOIN course_assessments ca ON r.course_assessment_id = ca.id
    JOIN curriculums cu ON r.curriculum_id = cu.id
    WHERE r.focal_id = ?
    ORDER BY r.updated_at DESC');
$requestsStmt->execute([$user['id']]);
$requests = $requestsStmt->fetchAll();

$messagesStmt = db()->prepare('SELECT m.id, COALESCE(m.external_sender, u.full_name) AS sender_name, m.subject, m.body, m.created_at
    FROM messages m
    LEFT JOIN users u ON m.sender_id = u.id
    WHERE m.recipient_id = ?
    ORDER BY m.created_at DESC');
$messagesStmt->execute([$user['id']]);
$messages = $messagesStmt->fetchAll();

$scheduleNotificationsStmt = db()->prepare('SELECT sch.id, sch.scheduled_date, sch.location, sch.approval_status, s.name AS student_name, s.section AS student_section, q.name AS course_name, ca.assessment_name, cu.name AS curriculum_name
    FROM schedules sch
    JOIN assessments a ON sch.assessment_id = a.id
    LEFT JOIN course_assessments ca ON a.course_assessment_id = ca.id
    JOIN students s ON a.student_id = s.id
    JOIN courses q ON a.course_id = q.id
    JOIN curriculums cu ON a.curriculum_id = cu.id
    JOIN requests r ON r.student_id = a.student_id
        AND r.course_id = a.course_id
        AND r.curriculum_id = a.curriculum_id
    WHERE r.focal_id = ? AND sch.focal_notification = 1
    ORDER BY sch.scheduled_date DESC');
$scheduleNotificationsStmt->execute([$user['id']]);
$scheduleNotifications = $scheduleNotificationsStmt->fetchAll();

function format_message_body($text) {
    $escaped = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $linked = preg_replace(
        '/((?:https?:\/\/|\.\.\/uploads\/|\/uploads\/)[^\s<]+)/i',
        '<a href="$1" target="_blank" rel="noreferrer noopener">$1</a>',
        $escaped
    );
    return nl2br($linked);
}

render_head('Focal Inbox');
render_sidebar('inbox.php');
render_header('Inbox', 'Review coordinator requests assigned to you.');
?>
<?php if ($message): ?><div class="alert"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="card">
    <form method="post" id="batchForm" style="margin-bottom: 16px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
        <button class="button primary" type="submit" name="action" value="Approved">Approve Selected</button>
        <button class="button danger" type="submit" name="action" value="Rejected">Reject Selected</button>
        <span style="color:#55606f;">Select pending coordinator requests to approve or reject them.</span>
    </form>
    <div style="overflow-x:auto;">
    <table>
        <thead>
            <tr>
                <th><input type="checkbox" id="selectAll"></th>
                <th>ID</th>
                <th>Student</th>
                <th>Section</th>
                <th>Email</th>
                <th>Course</th>
                <th>Request Type</th>
                <th>Curriculum</th>
                <th>Status</th>
                <th>Notes</th>
                <th>Updated</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($requests as $request): ?>
                <tr>
                    <td><input type="checkbox" name="request_ids[]" form="batchForm" value="<?= htmlspecialchars($request['id']) ?>" <?= $request['status'] === 'Pending' ? '' : 'disabled' ?>></td>
                    <td><?= htmlspecialchars($request['id']) ?></td>
                    <td><?= htmlspecialchars($request['student_name']) ?></td>
                    <td><?= htmlspecialchars($request['student_section'] ?? '') ?></td>
                    <td><?= htmlspecialchars($request['email'] ?? '') ?></td>
                    <td><?= htmlspecialchars($request['course_name']) ?></td>
                    <td><?= htmlspecialchars($request['assessment_name'] ?? '') ?></td>
                    <td><?= htmlspecialchars($request['curriculum_name']) ?></td>
                    <td><?= htmlspecialchars($request['status']) ?></td>
                    <td><?= htmlspecialchars($request['notes']) ?></td>
                    <td><?= htmlspecialchars($request['updated_at'] ?? '') ?></td>
                    <td>
                        <?php if ($request['status'] === 'Pending'): ?>
                            <form method="post" style="display:inline-block; margin-right:6px;">
                                <input type="hidden" name="request_id" value="<?= htmlspecialchars($request['id']) ?>">
                                <input type="hidden" name="action" value="Approved">
                                <button class="button primary" type="submit">Approve</button>
                            </form>
                            <form method="post" style="display:inline-block;">
                                <input type="hidden" name="request_id" value="<?= htmlspecialchars($request['id']) ?>">
                                <input type="hidden" name="action" value="Rejected">
                                <button class="button danger" type="submit">Reject</button>
                            </form>
                        <?php else: ?>
                            <span style="color:#55606f; font-size:0.95rem;">No action</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($requests)): ?><tr><td colspan="11">No coordinator requests found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
</div>
<div class="card" style="margin-top:24px;">
    <h2>Inbox Messages</h2>
    <div style="overflow-x:auto;">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Sender</th>
                <th>Subject</th>
                <th>Message</th>
                <th>Received</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($messages as $messageItem): ?>
                <tr>
                    <td><?= htmlspecialchars($messageItem['id']) ?></td>
                    <td><?= htmlspecialchars($messageItem['sender_name']) ?></td>
                    <td><?= htmlspecialchars($messageItem['subject']) ?></td>
                    <td><?= format_message_body($messageItem['body']) ?></td>
                    <td><?= htmlspecialchars($messageItem['created_at'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($messages)): ?><tr><td colspan="5">No inbox messages found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
</div>
<?php if (!empty($scheduleNotifications)): ?>
<div class="card" style="margin-top:24px;">
    <h2>Schedule Notifications</h2>
    <div style="overflow-x:auto;">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Date</th>
                <th>Student</th>
                <th>Section</th>
                <th>Course</th>
                <th>Assessment</th>
                <th>Curriculum</th>
                <th>Location</th>
                <th>Status</th>
                <th>Message</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($scheduleNotifications as $notification): ?>
                <tr>
                    <td><?= htmlspecialchars($notification['id']) ?></td>
                    <td><?= htmlspecialchars($notification['scheduled_date']) ?></td>
                    <td><?= htmlspecialchars($notification['student_name']) ?></td>
                    <td><?= htmlspecialchars($notification['student_section'] ?? '') ?></td>
                    <td><?= htmlspecialchars($notification['course_name']) ?></td>
                    <td><?= htmlspecialchars($notification['assessment_name'] ?? '') ?></td>
                    <td><?= htmlspecialchars($notification['curriculum_name']) ?></td>
                    <td><?= htmlspecialchars($notification['location']) ?></td>
                    <td><?= htmlspecialchars($notification['approval_status']) ?></td>
                    <td><?= htmlspecialchars($notification['approval_status'] === 'Approved' ? 'Approved by admin' : 'Rejected by admin') ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>
<script>
document.getElementById('selectAll')?.addEventListener('change', function() {
    document.querySelectorAll('input[name="request_ids[]"]:not(:disabled)').forEach(function(checkbox) {
        checkbox.checked = this.checked;
    }, this);
});
</script>
<?php render_footer();
