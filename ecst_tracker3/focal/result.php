<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('focal');

$user = current_user();
$filterCourse = intval($_GET['course'] ?? 0);
$filterAssessment = intval($_GET['assessment_id'] ?? 0);
$search = trim($_GET['search'] ?? '');
$selectedCourseName = '';

$courseList = db()->query('SELECT id, name FROM courses ORDER BY name')->fetchAll();
if ($filterCourse) {
    $courseStmt = db()->prepare('SELECT name FROM courses WHERE id = ?');
    $courseStmt->execute([$filterCourse]);
    $selectedCourseName = $courseStmt->fetchColumn() ?: '';
}

$message = '';
$error = '';

$courseAssessmentRows = db()->query('SELECT ca.id, ca.course_id, ca.assessment_name, c.name AS course_name FROM course_assessments ca JOIN courses c ON ca.course_id = c.id ORDER BY ca.course_id, ca.id')->fetchAll();
$courseAssessmentsByCourse = [];
foreach ($courseAssessmentRows as $row) {
    $courseAssessmentsByCourse[$row['course_id']][] = $row;
}
$filterAssessmentOptions = $filterCourse ? ($courseAssessmentsByCourse[$filterCourse] ?? []) : $courseAssessmentRows;

$assignedStudentsSql =
    'SELECT s.id AS student_id, s.name AS student_name, s.section AS student_section, q.id AS course_id, q.name AS course_name, cu.id AS curriculum_id, cu.name AS curriculum_name, r.course_assessment_id, ca.assessment_name AS assessment_name
     FROM requests r
     JOIN students s ON r.student_id = s.id
     JOIN courses q ON r.course_id = q.id
     JOIN curriculums cu ON r.curriculum_id = cu.id
     LEFT JOIN course_assessments ca ON r.course_assessment_id = ca.id
     WHERE r.focal_id = ? AND r.status = \'Approved\' AND r.course_assessment_id IS NOT NULL AND r.course_assessment_id <> 0
       AND NOT EXISTS (
           SELECT 1 FROM assessments a
           WHERE a.student_id = r.student_id
             AND a.course_id = r.course_id
             AND a.curriculum_id = r.curriculum_id
             AND a.course_assessment_id = r.course_assessment_id
             AND a.result IS NOT NULL
             AND a.result <> \'\'
       )';
$assignedStudentsParams = [$user['id']];

if ($filterCourse) {
    $assignedStudentsSql .= ' AND q.id = ?';
    $assignedStudentsParams[] = $filterCourse;
}
if ($filterAssessment) {
    $assignedStudentsSql .= ' AND r.course_assessment_id = ?';
    $assignedStudentsParams[] = $filterAssessment;
}
if ($search !== '') {
    if (is_numeric($search)) {
        $studentIdParam = intval($search);
        $assignedStudentsSql .= ' AND (s.id = ? OR s.student_no = ? OR s.name LIKE ?)';
        $assignedStudentsParams[] = $studentIdParam;
        $assignedStudentsParams[] = $search;
        $assignedStudentsParams[] = '%' . $search . '%';
    } else {
        $assignedStudentsSql .= ' AND (s.student_no LIKE ? OR s.name LIKE ?)';
        $assignedStudentsParams[] = '%' . $search . '%';
        $assignedStudentsParams[] = '%' . $search . '%';
    }
}
$assignedStudentsSql .= ' ORDER BY q.name, s.name';
$assignedStudentsStmt = db()->prepare($assignedStudentsSql);
$assignedStudentsStmt->execute($assignedStudentsParams);
$assignedStudents = $assignedStudentsStmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['delete_assessment'])) {
        $assessmentId = intval($_POST['delete_assessment']);
        if ($assessmentId > 0) {
            $existingStmt = db()->prepare(
                'SELECT a.student_id, a.course_id, a.curriculum_id, a.course_assessment_id, a.result, a.status
                 FROM assessments a
                 JOIN requests r ON r.student_id = a.student_id
                    AND r.course_id = a.course_id
                    AND r.curriculum_id = a.curriculum_id
                 WHERE a.id = ? AND r.focal_id = ? AND r.status = \'Approved\''
            );
            $existingStmt->execute([$assessmentId, $user['id']]);
            $existing = $existingStmt->fetch();

            if ($existing) {
                $clearStmt = db()->prepare(
                    'UPDATE assessments a
                     JOIN requests r ON r.student_id = a.student_id
                        AND r.course_id = a.course_id
                        AND r.curriculum_id = a.curriculum_id
                     SET a.result = \'\', a.course_assessment_id = NULL
                     WHERE a.id = ? AND r.focal_id = ? AND r.status = \'Approved\''
                );
                $clearStmt->execute([$assessmentId, $user['id']]);

                if ($clearStmt->rowCount() > 0) {
                    $insertHistory = db()->prepare(
                        'INSERT INTO assessment_results (assessment_id, student_id, course_id, curriculum_id, course_assessment_id, result, status, recorded_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $insertHistory->execute([
                        $assessmentId,
                        $existing['student_id'],
                        $existing['course_id'],
                        $existing['curriculum_id'],
                        $existing['course_assessment_id'] ?: null,
                        '',
                        $existing['status'] ?: null,
                        $user['id']
                    ]);

                    $message = 'Assessment result cleared successfully and saved to history.';
                } else {
                    $error = 'Unable to clear this assessment result. Make sure it is assigned to you.';
                }
            } else {
                $error = 'Unable to clear this assessment result. Make sure it is assigned to you.';
            }
        } else {
            $error = 'Please provide a valid assessment to delete.';
        }
    } elseif (isset($_POST['add_new_assessment'])) {
        $studentSelections = $_POST['student_selection'] ?? [];
        if (!is_array($studentSelections)) {
            $studentSelections = [$studentSelections];
        }
        $result = trim($_POST['result_new'] ?? '');
        $addedCount = 0;
        $errors = [];

        if (empty($studentSelections)) {
            $error = 'Please select at least one student before adding new results.';
        } elseif ($result === '') {
            $error = 'Please select a result before adding a new assessment.';
        } else {
            foreach ($studentSelections as $studentSelection) {
                $studentParts = explode('|', $studentSelection);
                $studentId = intval($studentParts[0] ?? 0);
                $courseId = intval($studentParts[1] ?? 0);
                $curriculumId = intval($studentParts[2] ?? 0);
                $courseAssessmentId = intval($studentParts[3] ?? 0);

                if ($studentId <= 0 || $courseId <= 0 || $curriculumId <= 0 || $courseAssessmentId <= 0) {
                    $errors[] = 'One or more selected students are invalid.';
                    continue;
                }

                $requestStmt = db()->prepare(
                    'SELECT course_assessment_id FROM requests WHERE student_id = ? AND course_id = ? AND curriculum_id = ? AND course_assessment_id = ? AND focal_id = ? AND status = \'Approved\''
                );
                $requestStmt->execute([$studentId, $courseId, $curriculumId, $courseAssessmentId, $user['id']]);
                $request = $requestStmt->fetch();

                if (!$request || intval($request['course_assessment_id']) !== $courseAssessmentId) {
                    $errors[] = 'Student ID ' . $studentId . ' is not assigned to you, not approved, or has no approved assessment request for the selected assessment.';
                    continue;
                }

                $existingAssessmentStmt = db()->prepare(
                    'SELECT id, result, status FROM assessments WHERE student_id = ? AND course_id = ? AND curriculum_id = ? AND course_assessment_id = ? ORDER BY id DESC LIMIT 1'
                );
                $existingAssessmentStmt->execute([$studentId, $courseId, $curriculumId, $courseAssessmentId]);
                $existingAssessmentRow = $existingAssessmentStmt->fetch();

                if ($existingAssessmentRow) {
                    if ($existingAssessmentRow['result'] !== null && $existingAssessmentRow['result'] !== '') {
                        $errors[] = 'Assessment result already exists for student ID ' . $studentId . '.';
                        continue;
                    }

                    $updateStmt = db()->prepare(
                        'UPDATE assessments SET result = ?, status = ?, updated_by = ?, updated_at = current_timestamp() WHERE id = ?'
                    );
                    $updateStmt->execute([$result, 'Pending', $user['id'], $existingAssessmentRow['id']]);
                    $newAssessmentId = $existingAssessmentRow['id'];
                } else {
                    $insertStmt = db()->prepare(
                        'INSERT INTO assessments (student_id, course_id, curriculum_id, course_assessment_id, result, status, updated_by, updated_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, current_timestamp())'
                    );
                    $insertStmt->execute([$studentId, $courseId, $curriculumId, $courseAssessmentId, $result, 'Pending', $user['id']]);
                    $newAssessmentId = db()->lastInsertId();
                }

                $insertHistory = db()->prepare(
                    'INSERT INTO assessment_results (assessment_id, student_id, course_id, curriculum_id, course_assessment_id, result, status, recorded_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $insertHistory->execute([
                    $newAssessmentId,
                    $studentId,
                    $courseId,
                    $curriculumId,
                    $courseAssessmentId,
                    $result,
                    'Pending',
                    $user['id']
                ]);

                $addedCount++;
            }

            if ($addedCount > 0) {
                $message = 'New assessment result added successfully for ' . $addedCount . ' student' . ($addedCount > 1 ? 's' : '') . ' and saved to history.';
            }
            if (!empty($errors)) {
                $error = implode(' ', array_unique($errors));
            }
        }
    } elseif (isset($_POST['add_assessment'])) {
        $assessmentId = intval($_POST['add_assessment']);
        $result = trim($_POST['result'][$assessmentId] ?? '');
        $selectedAssessmentId = intval($_POST['course_assessment'][$assessmentId] ?? 0);

        if ($assessmentId > 0) {
            if ($selectedAssessmentId === 0) {
                $error = 'Please select an assessment before adding.';
            } elseif ($result === '') {
                $error = 'Please select a result before adding this assessment.';
            } else {
                $addStmt = db()->prepare(
                    'UPDATE assessments a
                     JOIN requests r ON r.student_id = a.student_id
                        AND r.course_id = a.course_id
                        AND r.curriculum_id = a.curriculum_id
                     LEFT JOIN course_assessments ca ON ca.id = ?
                     SET a.result = ?, a.course_assessment_id = NULLIF(?, 0), a.updated_by = ?, a.updated_at = current_timestamp()
                     WHERE a.id = ? AND r.focal_id = ? AND r.status = \'Approved\' AND (ca.course_id = a.course_id OR ? = 0) AND (a.result IS NULL OR a.result = \'\' )'
                );
                $addStmt->execute([$selectedAssessmentId, $result, $selectedAssessmentId, $user['id'], $assessmentId, $user['id'], $selectedAssessmentId]);

                if ($addStmt->rowCount() > 0) {
                    $insertHistory = db()->prepare(
                        'INSERT INTO assessment_results (assessment_id, student_id, course_id, curriculum_id, course_assessment_id, result, status, recorded_by)
                         SELECT a.id, a.student_id, a.course_id, a.curriculum_id, a.course_assessment_id, a.result, a.status, ?
                         FROM assessments a
                         JOIN requests r ON r.student_id = a.student_id
                            AND r.course_id = a.course_id
                            AND r.curriculum_id = a.curriculum_id
                         WHERE a.id = ? AND r.focal_id = ?'
                    );
                    $insertHistory->execute([$user['id'], $assessmentId, $user['id']]);

                    $message = 'Assessment result added successfully and saved to history.';
                } else {
                    $error = 'Unable to add this assessment result. Make sure it is assigned to you, currently empty, and the selected assessment matches the student course.';
                }
            }
        } else {
            $error = 'Please provide a valid assessment.';
        }
    } elseif (isset($_POST['save_assessment'])) {
        $assessmentId = intval($_POST['save_assessment']);
        $result = trim($_POST['result'][$assessmentId] ?? '');

        if ($assessmentId > 0) {
            if ($result === '') {
                $error = 'Please select a result before saving.';
            } else {
                $updateStmt = db()->prepare(
                    'UPDATE assessments a
                     JOIN requests r ON r.student_id = a.student_id
                        AND r.course_id = a.course_id
                        AND r.curriculum_id = a.curriculum_id
                     SET a.result = ?, a.updated_by = ?, a.updated_at = current_timestamp()
                     WHERE a.id = ? AND r.focal_id = ? AND r.status = \'Approved\''
                );
                $updateStmt->execute([$result, $user['id'], $assessmentId, $user['id']]);

                if ($updateStmt->rowCount() > 0) {
                    $insertHistory = db()->prepare(
                        'INSERT INTO assessment_results (assessment_id, student_id, course_id, curriculum_id, course_assessment_id, result, status, recorded_by)
                         SELECT a.id, a.student_id, a.course_id, a.curriculum_id, a.course_assessment_id, a.result, a.status, ?
                         FROM assessments a
                         JOIN requests r ON r.student_id = a.student_id
                            AND r.course_id = a.course_id
                            AND r.curriculum_id = a.curriculum_id
                         WHERE a.id = ? AND r.focal_id = ?'
                    );
                    $insertHistory->execute([$user['id'], $assessmentId, $user['id']]);

                    $message = 'Result updated successfully and saved to history.';
                } else {
                    $error = 'Unable to update this result. Make sure it is assigned to you.';
                }
            }
        } else {
            $error = 'Please provide a valid assessment.';
        }
    }
}

$resultOptions = ['Competent', 'Assess', 'Absent', 'NYC', 'Pending'];

$sql = 'SELECT a.id AS assessment_id, s.id AS student_id, s.name AS student_name, s.section AS student_section, q.name AS course_name, cu.name AS curriculum_name, a.result, a.status, q.id AS course_id, a.course_assessment_id, ca.assessment_name
        FROM assessments a
        JOIN students s ON a.student_id = s.id
        JOIN courses q ON a.course_id = q.id
        JOIN curriculums cu ON a.curriculum_id = cu.id
        JOIN requests r ON r.student_id = a.student_id
            AND r.course_id = a.course_id
            AND r.curriculum_id = a.curriculum_id
        LEFT JOIN course_assessments ca ON a.course_assessment_id = ca.id
        WHERE r.focal_id = ? AND r.status = \'Approved\' AND (a.result IS NOT NULL AND a.result <> \'\')';
    $params = [$user['id']];
if ($filterCourse) {
    $sql .= ' AND q.id = ?';
    $params[] = $filterCourse;
}
if ($filterAssessment) {
    $sql .= ' AND r.course_assessment_id = ?';
    $params[] = $filterAssessment;
}
if ($search !== '') {
    if (is_numeric($search)) {
        $studentIdParam = intval($search);
        $sql .= ' AND (s.id = ? OR s.student_no = ? OR s.name LIKE ?)';
        $params[] = $studentIdParam;
        $params[] = $search;
        $params[] = '%' . $search . '%';
    } else {
        $sql .= ' AND (s.student_no LIKE ? OR s.name LIKE ?)';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
    }
}
$sql .= ' ORDER BY q.name, s.name, a.id';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$assessments = $stmt->fetchAll();

// Group assessments by course for display
$assessmentsByCourse = [];
foreach ($assessments as $assessment) {
    $courseId = $assessment['course_id'];
    if (!isset($assessmentsByCourse[$courseId])) {
        $assessmentsByCourse[$courseId] = [
            'course_name' => $assessment['course_name'],
            'assessments' => []
        ];
    }
    $assessmentsByCourse[$courseId]['assessments'][] = $assessment;
}

render_head('Manage Results');
render_sidebar('result.php');
render_header('Manage Results', 'Update assessment status and result values for assigned students.');
?>

<?php if ($message): ?>
    <div class="alert" style="background:#e6f6e8; border-color:#b7ebc9; color:#1f6235;"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="card">
        <div class="filter-bar" style="margin-bottom:16px;">
            <form method="get" style="display:flex; gap:16px; flex-wrap:wrap; align-items:center;">
                <label for="course">Filter by course:</label>
                <select id="course" name="course" onchange="this.form.submit()">
                    <option value="" <?= $filterCourse === 0 ? 'selected' : '' ?>>All courses</option>
                    <?php foreach ($courseList as $course): ?>
                        <option value="<?= $course['id'] ?>" <?= intval($course['id']) === $filterCourse ? 'selected' : '' ?>><?= htmlspecialchars($course['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="assessment_id">Filter by assessment:</label>
                <select id="assessment_id" name="assessment_id" style="min-width:260px;" onchange="this.form.submit()">
                    <option value="" <?= $filterAssessment === 0 ? 'selected' : '' ?>>All assessments</option>
                    <?php foreach ($filterAssessmentOptions as $courseAssessment): ?>
                        <option value="<?= $courseAssessment['id'] ?>" <?= intval($courseAssessment['id']) === $filterAssessment ? 'selected' : '' ?>><?= htmlspecialchars($courseAssessment['course_name'] . ' - ' . $courseAssessment['assessment_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="search">Student</label>
                <input id="search" type="search" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Name or ID" style="min-width:240px; padding:6px 10px; border-radius:4px; border:1px solid #ccc;">
                <button type="submit" class="button secondary" style="margin-top:0;">Search</button>
            </form>
        </div>
    <form method="post">
        <div class="card" style="margin-bottom:20px; padding:16px;">
            <h2 style="margin-top:0;">Add a new assessment result</h2>
            <div class="form-row" style="display:flex; gap:12px; flex-wrap:wrap; align-items:flex-start;">
                <label style="min-width:140px; margin-top:4px;">Student</label>
                <div style="width:100%; min-width:0; max-width:none; max-height:380px; overflow:auto; padding:14px; border:1px solid #d7e2ed; border-radius:14px; background:#f8fbff; box-sizing:border-box;">
                    <label style="display:flex; align-items:center; gap:10px; margin-bottom:14px; font-weight:700; color:#0e4f8b;">
                        <input id="student_select_all" type="checkbox" style="width:18px; height:18px;">
                        Select all
                    </label>
                    <?php foreach ($assignedStudents as $student): ?>
                        <label style="display:flex; align-items:flex-start; gap:10px; margin-bottom:10px; padding:10px; border-radius:10px; background:#ffffff; border:1px solid transparent; cursor:pointer; word-break:break-word; white-space:normal;">
                            <input type="checkbox" name="student_selection[]" value="<?= htmlspecialchars($student['student_id'] . '|' . $student['course_id'] . '|' . $student['curriculum_id'] . '|' . $student['course_assessment_id']) ?>" style="margin-top:3px; width:18px; height:18px;">
                            <span style="line-height:1.6; color:#0f2138; font-size:0.95rem;">
                                <?= htmlspecialchars($student['student_name'] . ($student['student_section'] ? ' (' . $student['student_section'] . ')' : '') . ' / ' . $student['course_name'] . ' / ' . $student['curriculum_name']) ?>
                                <?php if (!empty($student['assessment_name'])): ?>
                                    <br><small style="color:#5a6a7a;">Assessment: <?= htmlspecialchars($student['assessment_name']) ?></small>
                                <?php endif; ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="form-row" style="display:flex; gap:12px; flex-wrap:wrap; align-items:center; margin-top:18px;">
                <label style="min-width:140px;">Result</label>
                <select name="result_new" style="min-width:180px;">
                    <option value="">Select result</option>
                    <?php foreach ($resultOptions as $option): ?>
                        <option value="<?= htmlspecialchars($option) ?>"><?= htmlspecialchars($option) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" name="add_new_assessment" value="1" class="button primary">Add New Result</button>
            </div>
        </div>
    </form>
</div>

<div class="card" style="margin-top:20px; padding:16px;">
    <h2 style="margin-top:0;">Edit or delete existing assessment results</h2>
    <?php if (empty($assessments)): ?>
        <p>No assessment results found for these filters.</p>
    <?php else: ?>
        <form method="post">
            <div style="overflow-x:auto; margin-top:14px;">
                <table style="width:100%; border-collapse:collapse;">
                <thead>
                    <tr>
                        <th style="text-align:left; padding:10px 12px; border-bottom:1px solid #d7e2ed;">Student</th>
                        <th style="text-align:left; padding:10px 12px; border-bottom:1px solid #d7e2ed;">Course / Curriculum</th>
                        <th style="text-align:left; padding:10px 12px; border-bottom:1px solid #d7e2ed;">Assessment</th>
                        <th style="text-align:left; padding:10px 12px; border-bottom:1px solid #d7e2ed;">Result</th>
                        <th style="text-align:center; padding:10px 12px; border-bottom:1px solid #d7e2ed;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($assessments as $assessment): ?>
                    <tr>
                        <td style="padding:12px; border-bottom:1px solid #f1f5fb;">
                            <strong><?= htmlspecialchars($assessment['student_name']) ?></strong>
                            <?php if ($assessment['student_section']): ?><br><small><?= htmlspecialchars($assessment['student_section']) ?></small><?php endif; ?>
                        </td>
                        <td style="padding:12px; border-bottom:1px solid #f1f5fb;">
                            <?= htmlspecialchars($assessment['course_name']) ?><br>
                            <small><?= htmlspecialchars($assessment['curriculum_name']) ?></small><br>
                            <small style="color:#5a6a7a;">Status: <?= htmlspecialchars($assessment['status'] ?? 'N/A') ?></small>
                        </td>
                        <td style="padding:12px; border-bottom:1px solid #f1f5fb;">
                            <?= htmlspecialchars($assessment['assessment_name'] ?? 'Not assigned') ?>
                        </td>
                        <td style="padding:12px; border-bottom:1px solid #f1f5fb;">
                            <select name="result[<?= $assessment['assessment_id'] ?>]" style="min-width:180px; padding:8px; border-radius:6px; border:1px solid #cbd5e1;">
                                <option value="">Select result</option>
                                <?php foreach ($resultOptions as $option): ?>
                                    <option value="<?= htmlspecialchars($option) ?>" <?= $assessment['result'] === $option ? 'selected' : '' ?>><?= htmlspecialchars($option) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td style="padding:12px; border-bottom:1px solid #f1f5fb; text-align:center; white-space:nowrap;">
                            <button type="submit" name="save_assessment" value="<?= $assessment['assessment_id'] ?>" class="button secondary" style="margin-right:8px;">Save</button>
                            <button type="submit" name="delete_assessment" value="<?= $assessment['assessment_id'] ?>" class="button tertiary" onclick="return confirm('Are you sure you want to clear this result?');">Delete</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </form>
    <?php endif; ?>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        var studentCheckboxes = Array.from(document.querySelectorAll('input[name="student_selection[]"]'));
        var selectAllToggle = document.getElementById('student_select_all');

        function updateSelectAllState() {
            if (!selectAllToggle) return;
            var checkedCount = studentCheckboxes.filter(function(cb) { return cb.checked; }).length;
            selectAllToggle.checked = checkedCount > 0 && checkedCount === studentCheckboxes.length;
        }

        studentCheckboxes.forEach(function(checkbox) {
            checkbox.addEventListener('change', function() {
                updateSelectAllState();
            });
        });

        if (selectAllToggle) {
            selectAllToggle.addEventListener('change', function() {
                studentCheckboxes.forEach(function(cb) {
                    cb.checked = selectAllToggle.checked;
                });
                updateSelectAllState();
            });
        }

        updateSelectAllState();
    });
</script>
<?php render_footer();
