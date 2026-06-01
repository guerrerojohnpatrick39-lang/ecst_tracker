<?php
require_once __DIR__ . '/../config.php';

try {
    $pdo = db_connect();

    // Find IT course by code or name
    $stmt = $pdo->prepare("SELECT id FROM courses WHERE code = 'IT' OR name LIKE '%Information Technology%' LIMIT 1");
    $stmt->execute();
    $course = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$course) {
        echo "IT course not found\n";
        exit(1);
    }
    $courseId = $course['id'];

    // Pick a curriculum for this course
    $stmt = $pdo->prepare('SELECT id FROM curriculums WHERE course_id = ? ORDER BY id LIMIT 1');
    $stmt->execute([$courseId]);
    $cur = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$cur) {
        echo "No curriculum found for course id {$courseId}\n";
        exit(1);
    }
    $curriculumId = $cur['id'];

    // Create a unique student number
    $studentNo = date('y') . rand(1000,9999);
    $name = 'Test Student ' . rand(100,999);
    $section = 'IT-TEST';

    $insert = $pdo->prepare('INSERT INTO students (student_no, name, section, curriculum_id, scholar, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
    $insert->execute([$studentNo, $name, $section, $curriculumId, 'No']);

    $id = intval($pdo->lastInsertId());
    echo "Inserted student id={$id}, student_no={$studentNo}, curriculum_id={$curriculumId}, course_id={$courseId}\n";
} catch (Exception $e) {
    echo 'Error: ' . $e->getMessage() . "\n";
    exit(1);
}
