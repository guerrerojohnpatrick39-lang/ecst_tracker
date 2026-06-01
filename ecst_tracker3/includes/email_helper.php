<?php
require_once __DIR__ . '/auth.php';

function ensure_email_tables_and_columns() {
    try {
        db()->query('SELECT id FROM email_logs LIMIT 1');
    } catch (PDOException $e) {
        db()->exec("CREATE TABLE IF NOT EXISTS `email_logs` (
            `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `sender_id` int(11) DEFAULT NULL,
            `recipients` text,
            `subject` varchar(255) DEFAULT NULL,
            `body` text,
            `attachments` text DEFAULT NULL,
            `status` enum('sent','failed') DEFAULT 'sent',
            `error_message` text DEFAULT NULL,
            `created_at` timestamp NOT NULL DEFAULT current_timestamp()
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    try {
        db()->query('SELECT assessor_name FROM schedules LIMIT 1');
    } catch (PDOException $e) {
        try {
            db()->exec("ALTER TABLE schedules ADD COLUMN assessor_name varchar(255) DEFAULT NULL AFTER approval_status");
        } catch (PDOException $e) {
            // ignore
        }
    }

    try {
        db()->query('SELECT id FROM email_tracking LIMIT 1');
    } catch (PDOException $e) {
        db()->exec("CREATE TABLE IF NOT EXISTS `email_tracking` (
            `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `sender_id` int(11) NOT NULL,
            `recipient_email` varchar(255) NOT NULL,
            `subject` varchar(255) NOT NULL,
            `gmail_id` varchar(255) DEFAULT NULL,
            `status` enum('sent','replied') NOT NULL DEFAULT 'sent',
            `last_checked` timestamp NULL DEFAULT NULL,
            `created_at` timestamp NOT NULL DEFAULT current_timestamp()
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
}

function sendToAppScript(array $data, ?string $url = null) {
    if (!$url) {
        $url = "https://script.google.com/macros/s/AKfycbyBs03bkbhc6p97WFEGaTnJGfawLz4DRvg4Caxi0NJTQ8dal8XvmFmqE-DFkVQv1xxvaw/exec";
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 5);

    $response = curl_exec($ch);
    $error = null;
    if (curl_errno($ch)) {
        $error = curl_error($ch);
    }
    curl_close($ch);

    if ($response === false) {
        return ['success' => false, 'error' => $error];
    }

    $trimmedResponse = trim($response);
    $success = in_array($trimmedResponse, ['SUCCESS', 'OK'], true);
    if (!$success && !$error) {
        $error = $trimmedResponse;
    }

    return ['success' => $success, 'response' => $response, 'error' => $error];
}

function send_schedule_email(string $recipientEmail, string $subject, string $body, $attachments = null, $userId = null, $extra = []) {
    ensure_email_tables_and_columns();

    $data = array_merge(['type' => 'schedule', 'email' => $recipientEmail, 'subject' => $subject, 'body' => $body], $extra);
    $result = sendToAppScript($data);

    try {
        $stmt = db()->prepare('INSERT INTO email_logs (sender_id, recipients, subject, body, attachments, status, error_message) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $recipJson = json_encode([$recipientEmail]);
        $attachmentsTxt = is_array($attachments) ? json_encode($attachments) : ($attachments ?: null);
        $status = $result['success'] ? 'sent' : 'failed';
        $errorMsg = $result['success'] ? null : ($result['error'] ?? 'unknown');
        $stmt->execute([$userId, $recipJson, $subject, $body, $attachmentsTxt, $status, $errorMsg]);
    } catch (Exception $e) {
        // ignore logging errors
    }

    if ($result['success']) {
        try {
            db()->prepare('INSERT INTO email_tracking (sender_id, recipient_email, subject, status) VALUES (?, ?, ?, "sent")')->execute([$userId, $recipientEmail, $subject]);
        } catch (Exception $e) {
            // ignore
        }
    }

    return $result;
}

// If invoked directly for testing
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => true]);
}

?>
