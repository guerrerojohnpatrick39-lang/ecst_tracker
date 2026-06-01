<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('focal');

$user = current_user();
$filterCourse = intval($_GET['course'] ?? 0);
$selectedCourseName = '';

$courseList = db()->query('SELECT id, name FROM courses ORDER BY name')->fetchAll();
if ($filterCourse) {
    $courseStmt = db()->prepare('SELECT name FROM courses WHERE id = ?');
    $courseStmt->execute([$filterCourse]);
    $selectedCourseName = $courseStmt->fetchColumn() ?: '';
}

$courseAssessmentRows = db()->query('SELECT id, course_id, assessment_name FROM course_assessments ORDER BY course_id, id')->fetchAll();
$courseAssessmentHeaders = [];
$courseAssessmentOrder = [];
foreach ($courseAssessmentRows as $row) {
    $courseAssessmentHeaders[$row['course_id']][] = $row['assessment_name'];
    $courseAssessmentOrder[$row['course_id']][] = $row['id'];
}

$sql = 'SELECT a.id AS assessment_id, s.id AS student_id, s.name AS student_name, s.section AS student_section, cu.name AS curriculum_name, s.scholar, q.id AS course_id, q.name AS course_name, a.result, a.status, a.course_assessment_id
        FROM assessments a
        JOIN students s ON a.student_id = s.id
        JOIN courses q ON a.course_id = q.id
        JOIN curriculums cu ON a.curriculum_id = cu.id
        JOIN requests r ON r.student_id = a.student_id
            AND r.course_id = a.course_id
            AND r.curriculum_id = a.curriculum_id
        WHERE r.focal_id = ? 
            AND r.status = ?';
$params = [$user['id'], 'Approved'];
if ($filterCourse) {
    $sql .= ' AND q.id = ?';
    $params[] = $filterCourse;
}
$sql .= ' ORDER BY q.id, s.id, a.course_assessment_id';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$assessmentRows = $stmt->fetchAll();

$courseStudentRows = [];
foreach ($assessmentRows as $row) {
    $courseId = $row['course_id'];
    $studentId = $row['student_id'];
    $assessmentId = intval($row['course_assessment_id'] ?? 0);
    if (!isset($courseStudentRows[$courseId])) {
        $courseStudentRows[$courseId] = [];
    }
    if (!isset($courseStudentRows[$courseId][$studentId])) {
        $courseStudentRows[$courseId][$studentId] = [
            'student_name' => $row['student_name'],
            'student_section' => $row['student_section'],
            'curriculum_name' => $row['curriculum_name'],
            'scholar' => $row['scholar'],
            'course_results' => [],
        ];
    }

    $courseStudentRows[$courseId][$studentId]['course_results'][$assessmentId] = $row['result'] !== null && $row['result'] !== '' ? $row['result'] : $row['status'];
}

foreach ($courseList as $course) {
    $courseId = $course['id'];
    if (!isset($courseAssessmentOrder[$courseId])) {
        $courseAssessmentOrder[$courseId] = [0];
    }
    if (!isset($courseAssessmentHeaders[$courseId])) {
        $courseAssessmentHeaders[$courseId] = ['Assessment'];
    }
    $expectedCount = max(count($courseAssessmentOrder[$courseId]), count($courseAssessmentHeaders[$courseId]));
    while (count($courseAssessmentHeaders[$courseId]) < $expectedCount) {
        $courseAssessmentHeaders[$courseId][] = 'Assessment ' . (count($courseAssessmentHeaders[$courseId]) + 1);
    }
    while (count($courseAssessmentOrder[$courseId]) < $expectedCount) {
        $courseAssessmentOrder[$courseId][] = 0;
    }
}

render_head('Assessment Results');
render_sidebar('results.php');
render_header('Assessment Results', 'View assessment results assigned to you.');
?>
<div class="card">
    <div class="filter-bar">
        <label for="course">Filter assessment by course:</label>
        <form method="get">
            <select id="course" name="course" onchange="this.form.submit()">
                <option value="" <?= $filterCourse === 0 ? 'selected' : '' ?>>All courses</option>
                <?php foreach ($courseList as $course): ?>
                    <option value="<?= $course['id'] ?>" <?= intval($course['id']) === $filterCourse ? 'selected' : '' ?>><?= htmlspecialchars($course['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
</div>
<div>
    <p  
    style="font-size:0.9rem; color:#3f536f; margin-bottom:24px;">
        <?= count($assessmentRows) ?> assessment result<?= count($assessmentRows) !== 1 ? 's' : '' ?> found. </p>
</div>
<div class="card" style="margin-bottom:24px;">
    <?php if ($filterCourse): ?>
        <div style="font-weight:bold;">View assessment results for <?= htmlspecialchars($selectedCourseName) ?></div>
    <?php else: ?>
        <div style="font-weight:bold;">View assessment results for all courses</div>
    <?php endif; ?>
</div>

<div class="course-list">
    <?php if ($filterCourse): ?>
        <?php $renderCourses = array_filter($courseList, fn($course) => intval($course['id']) === $filterCourse); ?>
    <?php else: ?>
        <?php $renderCourses = $courseList; ?>
    <?php endif; ?>

    <?php foreach ($renderCourses as $course): ?>
        <?php $headers = $courseAssessmentHeaders[$course['id']] ?? ['Assessment']; ?>
        <?php $headerIds = $courseAssessmentOrder[$course['id']] ?? [0]; ?>
        <?php $students = $courseStudentRows[$course['id']] ?? []; ?>
        <div class="card course-section" style="margin-bottom:32px;">
            <h2 style="margin:0 0 12px; font-size:1.1rem;"> <?= htmlspecialchars($course['name']) ?></h2>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Section</th>
                        <th>Curriculum</th>
                        <th>Scholar</th>
                        <?php foreach ($headers as $header): ?>
                            <th><?= htmlspecialchars($header) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($students)): ?>
                        <tr><td colspan="<?= 5 + count($headers) ?>">No assessment results found for <?= htmlspecialchars($course['name']) ?>.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($students as $studentId => $student): ?>
                        <tr>
                            <td><?= htmlspecialchars($studentId) ?></td>
                            <td><?= htmlspecialchars($student['student_name']) ?></td>
                            <td><?= htmlspecialchars($student['student_section'] ?? '') ?></td>
                            <td><?= htmlspecialchars($student['curriculum_name']) ?></td>
                            <td><?= htmlspecialchars($student['scholar']) ?></td>
                            <?php foreach ($headerIds as $idx => $assessmentId): ?>
                                <td><?= htmlspecialchars($student['course_results'][$assessmentId] ?? 'N/A') ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endforeach; ?>
</div>
<?php render_footer(); ?>