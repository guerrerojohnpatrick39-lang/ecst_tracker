<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/email_helper.php';
require_role('focal');

$user = current_user();
$message = '';
$error = '';
$courses = db()->query('SELECT id, name FROM courses ORDER BY name')->fetchAll();
$courseFilter = intval($_GET['course'] ?? 0);
$assessmentFilter = intval($_GET['assessment'] ?? 0);
$assessmentTypes = db()->query('SELECT id, course_id, assessment_name FROM course_assessments ORDER BY course_id, assessment_name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'request_schedule') {
    $requestIds = array_filter(array_map('intval', (array)($_POST['request_ids'] ?? [])));
    if (empty($requestIds) && !empty($_POST['request_id'])) {
        $requestIds = [intval($_POST['request_id'])];
    }
    $scheduledDate = trim($_POST['scheduled_date'] ?? '');
    $location = trim($_POST['location'] ?? '');

    if (empty($requestIds) || !$scheduledDate || !$location) {
        $error = 'Please select at least one approved request and complete the schedule details.';
    } else {
        $placeholders = implode(',', array_fill(0, count($requestIds), '?'));
                $eligibleStmt = db()->prepare('SELECT r.id, r.student_id, r.course_id, r.curriculum_id, r.course_assessment_id, r.email
            FROM requests r
            WHERE r.id IN (' . $placeholders . ')
              AND r.focal_id = ?
              AND r.status = ?
              AND NOT EXISTS (
                    SELECT 1 FROM assessments a
                    JOIN schedules sch ON sch.assessment_id = a.id
                    WHERE a.student_id = r.student_id
                      AND a.course_id = r.course_id
                      AND a.curriculum_id = r.curriculum_id
                      AND a.course_assessment_id = r.course_assessment_id
                      AND sch.approval_status IN (?, ?)
              )');
        $eligibleStmt->execute(array_merge($requestIds, [$user['id'], 'Approved', 'Pending', 'Approved']));
        $eligibleRows = $eligibleStmt->fetchAll(PDO::FETCH_ASSOC);

        if (count($eligibleRows) !== count($requestIds)) {
            $error = 'One or more selected requests cannot be scheduled. Only approved requests without a pending or approved schedule may be requested.';
        } else {
            $successCount = 0;
            db()->beginTransaction();
            try {
                    foreach ($eligibleRows as $requestRow) {
                    $assessmentIdStmt = db()->prepare('SELECT id FROM assessments WHERE student_id = ? AND course_id = ? AND curriculum_id = ? AND course_assessment_id = ? ORDER BY id DESC LIMIT 1');
                    $assessmentIdStmt->execute([$requestRow['student_id'], $requestRow['course_id'], $requestRow['curriculum_id'], $requestRow['course_assessment_id']]);
                    $assessmentId = intval($assessmentIdStmt->fetchColumn() ?: 0);

                    if ($assessmentId <= 0) {
                        $insertAssessmentStmt = db()->prepare('INSERT INTO assessments (student_id, course_id, curriculum_id, course_assessment_id, status, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, current_timestamp())');
                        $insertAssessmentStmt->execute([$requestRow['student_id'], $requestRow['course_id'], $requestRow['curriculum_id'], $requestRow['course_assessment_id'], 'Pending', $user['id']]);
                        $assessmentId = intval(db()->lastInsertId());
                    }

                    $assessor = trim($_POST['assessor'] ?? '');
                    // ensure schedules has assessor_name column (email_helper will attempt to add if missing on send)
                    $insertStmt = db()->prepare('INSERT INTO schedules (assessment_id, scheduled_date, location, status, approval_status, assessor_name, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, current_timestamp())');
                    $insertStmt->execute([$assessmentId, $scheduledDate, $location, 'Scheduled', 'Pending', $assessor ?: null, $user['id']]);
                    $scheduleInserted = $insertStmt->rowCount();
                    $successCount += $scheduleInserted;

                    // Auto-send schedule email to the email provided on the original request (if present)
                    $recipientEmail = $requestRow['email'] ?? null;
                    if ($recipientEmail && filter_var($recipientEmail, FILTER_VALIDATE_EMAIL) && $scheduleInserted) {
                        $subject = 'Assessment Schedule Notification';
                        $body = "Dear {$requestRow['student_id']},\n\nYour assessment has been scheduled on {$scheduledDate} at {$location}.";
                        if ($assessor) {
                            $body .= " Assessor: {$assessor}.";
                        }
                        $body .= "\n\nThank you.";
                        send_schedule_email($recipientEmail, $subject, $body, null, $user['id'], ['courseId' => $requestRow['course_id'], 'assessmentId' => $requestRow['course_assessment_id']]);
                    }
                }
                db()->commit();
                $message = $successCount . ' schedule request' . ($successCount === 1 ? '' : 's') . ' submitted for admin approval.';
            } catch (Exception $e) {
                db()->rollBack();
                $error = 'Unable to submit schedule requests. Please try again.';
            }
        }
    }
}

$requestsParams = [$user['id'], 'Approved'];
$requestsSql = 'SELECT r.id, s.name AS student_name, s.section AS student_section, q.name AS course_name, cu.name AS curriculum_name, ca.assessment_name, r.status, r.notes, r.updated_at,
    a.id AS assessment_id,
    sch.id AS schedule_id,
    sch.scheduled_date,
    sch.location,
    sch.approval_status,
    sch.status AS schedule_status
    FROM requests r
    JOIN students s ON r.student_id = s.id
    JOIN curriculums cu ON r.curriculum_id = cu.id
    JOIN courses q ON r.course_id = q.id
    JOIN course_assessments ca ON r.course_assessment_id = ca.id
    LEFT JOIN assessments a ON a.id = (
        SELECT id FROM assessments WHERE student_id = r.student_id AND course_id = r.course_id AND curriculum_id = r.curriculum_id AND course_assessment_id = r.course_assessment_id ORDER BY id DESC LIMIT 1
    )
    LEFT JOIN schedules sch ON sch.id = (
        SELECT id FROM schedules WHERE assessment_id = a.id ORDER BY id DESC LIMIT 1
    )
    WHERE r.focal_id = ? AND r.status = ?';
if ($courseFilter) {
    $requestsSql .= ' AND r.course_id = ?';
    $requestsParams[] = $courseFilter;
}
if ($assessmentFilter) {
    $requestsSql .= ' AND r.course_assessment_id = ?';
    $requestsParams[] = $assessmentFilter;
}
$requestsSql .= ' ORDER BY r.updated_at DESC';
$requestsStmt = db()->prepare($requestsSql);
$requestsStmt->execute($requestsParams);
$requests = $requestsStmt->fetchAll();

$eligibleParams = [$user['id'], 'Approved', 'Pending', 'Approved'];
$eligibleSql = 'SELECT r.id, s.name AS student_name, s.section AS student_section, q.name AS course_name, cu.name AS curriculum_name, ca.assessment_name,
        (SELECT id FROM assessments WHERE student_id = r.student_id AND course_id = r.course_id AND curriculum_id = r.curriculum_id AND course_assessment_id = r.course_assessment_id ORDER BY id DESC LIMIT 1) AS assessment_id
    FROM requests r
    JOIN students s ON r.student_id = s.id
    JOIN curriculums cu ON r.curriculum_id = cu.id
    JOIN courses q ON r.course_id = q.id
    JOIN course_assessments ca ON r.course_assessment_id = ca.id
    WHERE r.focal_id = ? AND r.status = ?';
if ($courseFilter) {
    $eligibleSql .= ' AND r.course_id = ?';
    array_splice($eligibleParams, 2, 0, [$courseFilter]);
}
if ($assessmentFilter) {
    $eligibleSql .= ' AND r.course_assessment_id = ?';
    array_splice($eligibleParams, 2 + ($courseFilter ? 1 : 0), 0, [$assessmentFilter]);
}
$eligibleSql .= '      AND NOT EXISTS (
          SELECT 1 FROM assessments a
          JOIN schedules sch ON sch.assessment_id = a.id
          WHERE a.student_id = r.student_id
            AND a.course_id = r.course_id
            AND a.curriculum_id = r.curriculum_id
            AND a.course_assessment_id = r.course_assessment_id
            AND sch.approval_status IN (?, ?)
      )
    ORDER BY r.updated_at DESC';
$eligibleRequestsStmt = db()->prepare($eligibleSql);
$eligibleRequestsStmt->execute($eligibleParams);
$eligibleRequests = $eligibleRequestsStmt->fetchAll();

render_head('Set Schedule');
render_sidebar('request_schedule.php');
render_header('Set Schedule', 'Set assessment schedules for approved requests.');
?>
<?php if ($message): ?><div class="alert"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<form method="get" style="display:flex; gap:12px; align-items:center; margin-bottom:16px; flex-wrap:wrap;">
    <label for="course">Filter by course:</label>
    <select id="course" name="course">
        <option value="">All courses</option>
        <?php foreach ($courses as $course): ?>
            <option value="<?= htmlspecialchars($course['id']) ?>" <?= $courseFilter === intval($course['id']) ? 'selected' : '' ?>><?= htmlspecialchars($course['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <label for="assessment">Filter by assessment type:</label>
    <select id="assessment" name="assessment">
        <option value="">All assessment types</option>
        <?php foreach ($assessmentTypes as $assessmentType): ?>
            <?php if (!$courseFilter || intval($assessmentType['course_id']) === $courseFilter): ?>
                <option value="<?= htmlspecialchars($assessmentType['id']) ?>" <?= $assessmentFilter === intval($assessmentType['id']) ? 'selected' : '' ?>><?= htmlspecialchars($assessmentType['assessment_name']) ?></option>
            <?php endif; ?>
        <?php endforeach; ?>
    </select>
    <button class="button secondary" type="submit">Filter</button>
</form>
<style>
    .schedule-request-list {
        max-height: 260px;
        overflow-y: auto;
        overflow-x: hidden;
        border: 1px solid #ddd;
        border-radius: 8px;
        padding: 12px;
        background: #fafafa;
    }
    .schedule-request-item {
        display: grid;
        grid-template-columns: auto 1fr;
        gap: 10px;
        align-items: center;
        padding: 10px 8px;
        border-radius: 8px;
        background: #fff;
        margin-bottom: 8px;
        box-sizing: border-box;
        min-width: 0;
    }
    .schedule-request-item:last-child {
        margin-bottom: 0;
    }
    .schedule-request-item input[type="checkbox"] {
        margin-top: 0;
        flex-shrink: 0;
    }
    .schedule-request-item span {
        display: block;
        line-height: 1.4;
        white-space: normal;
        overflow-wrap: break-word;
    }
    .schedule-select-all {
        background: transparent;
        padding: 8px 8px 10px;
        font-weight: 600;
        margin-bottom: 0;
    }
</style>
<div class="card" style="margin-bottom:24px;">
    <h2 style="margin-top:0;">Set Schedule</h2>
    <?php if (!empty($eligibleRequests)): ?>
        <form method="post" style="display:grid; gap:12px; max-width:720px;">
            <input type="hidden" name="action" value="request_schedule">
            <div style="display:grid; gap:8px; width:100%;">
                <label>Select approved requests</label>
                <div class="schedule-request-list">
                    <label class="schedule-request-item schedule-select-all">
                        <input type="checkbox" id="selectAllEligibleRequests">
                        <span>Select all</span>
                    </label>
                    <?php foreach ($eligibleRequests as $eligible): ?>
                        <label class="schedule-request-item">
                            <input type="checkbox" name="request_ids[]" value="<?= htmlspecialchars($eligible['id']) ?>" class="eligible-request-checkbox">
                            <span><?= htmlspecialchars($eligible['student_name'] . ' — ' . $eligible['course_name'] . ' (' . $eligible['assessment_name'] . ')') ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <label for="scheduled_date">Date</label>
            <input id="scheduled_date" type="date" name="scheduled_date" required>
            <label for="assessor">Assessor (optional)</label>
            <input id="assessor" type="text" name="assessor" placeholder="Enter assessor name">
            <label for="location">Location</label>
            <input id="location" type="text" name="location" placeholder="Enter assessment location" required>
            <button class="button primary" type="submit">Submit Schedule</button>
        </form>
    <?php else: ?>
        <p style="margin:0; color:#33415b;">There are no approved requests available for schedule request. Either all approved requests already have pending/admin-approved schedules, or no request is approved yet.</p>
    <?php endif; ?>
</div>
<div class="card">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Student</th>
                <th>Section</th>
                <th>Course</th>
                <th>Assessment Type</th>
                <th>Curriculum</th>
                <th>Request Status</th>
                <th>Schedule</th>
                <th>Approval</th>
                <th>Notes</th>
                <th>Updated At</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($requests as $request): ?>
                <tr>
                    <td><?= htmlspecialchars($request['id']) ?></td>
                    <td><?= htmlspecialchars($request['student_name']) ?></td>
                    <td><?= htmlspecialchars($request['student_section'] ?? '') ?></td>
                    <td><?= htmlspecialchars($request['course_name']) ?></td>
                    <td><?= htmlspecialchars($request['assessment_name']) ?></td>
                    <td><?= htmlspecialchars($request['curriculum_name']) ?></td>
                    <td><?= htmlspecialchars($request['status']) ?></td>
                    <td><?= $request['schedule_id'] ? htmlspecialchars($request['scheduled_date'] . ' @ ' . $request['location']) : '-' ?></td>
                    <td><?= $request['schedule_id'] ? htmlspecialchars($request['approval_status'] ?? 'Pending') : '-' ?></td>
                    <td><?= htmlspecialchars($request['notes']) ?></td>
                    <td><?= htmlspecialchars($request['updated_at']) ?></td>
                    <td>
                        <?php if ($request['status'] === 'Approved' && $request['schedule_id'] && $request['approval_status'] === 'Rejected'): ?>
                            <div style="margin-bottom:6px; font-size:0.95rem; color:#c0392b;">Previous schedule was rejected. Submit a new request using the form above.</div>
                        <?php endif; ?>

                        <?php if ($request['schedule_id']): ?>
                            <span style="font-size:0.95rem;">Schedule requested (<?= htmlspecialchars($request['approval_status'] ?? 'Pending') ?>)</span>
                        <?php elseif ($request['status'] === 'Approved'): ?>
                            <span style="color:#55606f; font-size:0.95rem;">Ready for schedule request</span>
                        <?php else: ?>
                            <span style="color:#55606f; font-size:0.95rem;">No actions available</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($requests)): ?><tr><td colspan="12">No approved requests available for schedule requests.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const selectAll = document.getElementById('selectAllEligibleRequests');
    if (!selectAll) return;

    selectAll.addEventListener('change', function() {
        document.querySelectorAll('.eligible-request-checkbox').forEach(function(checkbox) {
            checkbox.checked = selectAll.checked;
        });
    });
});
</script>
<?php render_footer();
