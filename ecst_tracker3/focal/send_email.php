<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('focal');

$user = current_user();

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

$message = '';
$messageType = '';
$logEntries = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailType = $_POST['emailType'] ?? '';
    $recipientRaw = $_POST['recipientEmail'] ?? '';
    $subject = trim($_POST['subject'] ?? '');
    $body = trim($_POST['body'] ?? '');

    if (empty($recipientRaw)) {
        $message = 'Please provide at least one recipient email address.';
        $messageType = 'danger';
    } else {
        // split recipients by comma or semicolon
        $parts = preg_split('/[,;\\s]+/', $recipientRaw, -1, PREG_SPLIT_NO_EMPTY);
        $recipients = array_map('trim', $parts);
        $validRecipients = [];
        foreach ($recipients as $r) {
            if (filter_var($r, FILTER_VALIDATE_EMAIL)) {
                $validRecipients[] = $r;
            }
        }

        if (empty($validRecipients)) {
            $message = 'No valid recipient email addresses provided.';
            $messageType = 'danger';
        } else {
            $successCount = 0;
            $failCount = 0;
            $scriptDebug = [];
            foreach ($validRecipients as $to) {
                $data = [
                    'type' => $emailType ?: 'custom',
                    'email' => $to,
                    'subject' => $subject,
                    'body' => $body,
                ];

                // include extra fields for known types
                if ($emailType === 'password_reset') {
                    $data['resetLink'] = $_POST['resetLink'] ?? '';
                } elseif ($emailType === 'schedule') {
                    $data['courseCode'] = $_POST['courseCode'] ?? '';
                    $data['courseTitle'] = $_POST['courseTitle'] ?? '';
                    $data['scheduleDate'] = $_POST['scheduleDate'] ?? '';
                } elseif ($emailType === 'billing') {
                    $data['amount'] = $_POST['amount'] ?? '';
                    $data['dueDate'] = $_POST['dueDate'] ?? '';
                    $data['description'] = $_POST['description'] ?? '';
                }

                $result = sendToAppScript($data);

                // log to DB
                try {
                    $stmt = db()->prepare('INSERT INTO email_logs (sender_id, recipients, subject, body, attachments, status, error_message) VALUES (?, ?, ?, ?, ?, ?, ?)');
                    $recipJson = json_encode([$to]);
                    $attachments = null;
                    $status = $result['success'] ? 'sent' : 'failed';
                    $errorMsg = $result['success'] ? null : ($result['error'] ?? 'unknown');
                    $stmt->execute([$user['id'] ?? null, $recipJson, $subject, $body, $attachments, $status, $errorMsg]);
                } catch (Exception $e) {
                    // ignore logging errors but capture
                }

                // Always store outbound email tracking for replies
                if ($result['success']) {
                    try {
                        db()->prepare('INSERT INTO email_tracking (sender_id, recipient_email, subject, status) VALUES (?, ?, ?, "sent")')->execute([$user['id'], $to, $subject]);
                    } catch (Exception $e) {
                        // ignore tracking errors
                    }
                }

                // Store message in inbox for recipient if they exist in system
                if ($result['success']) {
                    try {
                        $recipientStmt = db()->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
                        $recipientStmt->execute([$to]);
                        $recipient = $recipientStmt->fetch();
                        if ($recipient) {
                            $msgStmt = db()->prepare('INSERT INTO messages (sender_id, recipient_id, subject, body, message_notification) VALUES (?, ?, ?, ?, 1)');
                            $msgStmt->execute([$user['id'], $recipient['id'], $subject, $body]);
                        }
                    } catch (Exception $e) {
                        // ignore message storage errors
                    }
                }

                if ($result['success']) {
                    $successCount++;
                } else {
                    $failCount++;
                }
                if (!empty($result['error'])) {
                    $scriptDebug[] = "$to: " . htmlspecialchars($result['error']);
                }
            }

            $message = "Emails sent: $successCount. Failed: $failCount. Subject: " . ($subject !== '' ? $subject : '(empty)');
            if (!empty($scriptDebug)) {
                $message .= ' Response: ' . implode(' | ', $scriptDebug);
            }
            $messageType = ($failCount === 0) ? 'success' : 'warning';
        }
    }
}

render_head('Send Email');
render_sidebar('send_email.php');
render_header('Send Email', 'Send notifications and custom messages');
?>
<div class="card">
    <?php if(!empty($message)): ?>
        <div class="alert alert-<?php echo htmlspecialchars($messageType); ?>" style="margin-bottom:16px;">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>
    <form method="POST">
        <div class="form-row">
            <label>Recipient Email(s)</label>
            <input type="text" name="recipientEmail" placeholder="Enter one or more emails, separated by commas" required>
        </div>
        <div class="form-row">
            <label>Subject</label>
            <input type="text" name="subject" placeholder="Email subject">
        </div>
        <div class="form-row">
            <label>Message</label>
            <textarea name="body" placeholder="Message body (HTML may be supported by the Apps Script)"></textarea>
        </div>
      
        <div class="form-actions">
            <button class="button primary" type="submit">Send Email</button>
            <a class="button secondary" href="dashboard.php">Back</a>
        </div>
    </form>
</div>

<?php render_footer();
