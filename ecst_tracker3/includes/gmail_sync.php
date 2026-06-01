<?php
/**
 * Gmail Reply Sync Module
 * Fetches replies from the configured Gmail account and stores them as messages in the inbox
 */

require_once __DIR__ . '/auth.php';

// Gmail configuration
if (!defined('GMAIL_ADDRESS_FILE')) {
    define('GMAIL_ADDRESS_FILE', __DIR__ . '/../config/.gmail_email');
}
if (!defined('GMAIL_PASSWORD_FILE')) {
    define('GMAIL_PASSWORD_FILE', __DIR__ . '/../config/.gmail_password');
}
if (!defined('GMAIL_ADDRESS')) {
    if (file_exists(GMAIL_ADDRESS_FILE)) {
        define('GMAIL_ADDRESS', trim(file_get_contents(GMAIL_ADDRESS_FILE)));
    } else {
        define('GMAIL_ADDRESS', 'guerrojohnpatrick2@gmail.com');
    }
}

function sync_gmail_replies() {
    try {
        // Determine Gmail password from credential files or config constant
        $gmail_password = null;
        if (file_exists(GMAIL_PASSWORD_FILE)) {
            $gmail_password = trim(file_get_contents(GMAIL_PASSWORD_FILE));
        } elseif (defined('GMAIL_PASSWORD') && GMAIL_PASSWORD !== null && GMAIL_PASSWORD !== '') {
            $gmail_password = GMAIL_PASSWORD;
        }

        if (empty(GMAIL_ADDRESS) || !filter_var(GMAIL_ADDRESS, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Gmail address is not configured correctly. Please set it in the Gmail setup page.'];
        }

        if (empty($gmail_password)) {
            return ['success' => false, 'error' => 'Gmail credentials not configured. Please set GMAIL_PASSWORD in config.php or use the Gmail setup page.'];
        }

        if (!extension_loaded('imap')) {
            return ['success' => false, 'error' => 'PHP IMAP extension is not loaded. Enable imap in php.ini and restart Apache.'];
        }

        // Connect to Gmail via IMAP
        $imap = @imap_open(
            '{imap.gmail.com:993/imap/ssl}INBOX',
            GMAIL_ADDRESS,
            $gmail_password
        );

        if (!$imap) {
            $imapError = trim(imap_last_error() ?: 'Unknown IMAP error');
            $help = '';
            if (stripos($imapError, 'Too many login failures') !== false) {
                $help = ' Gmail has temporarily blocked access after repeated failed login attempts. Recreate your Gmail app password, wait about 10 minutes, then retry.';
            } elseif (stripos($imapError, 'Invalid credentials') !== false || stripos($imapError, 'authentication failed') !== false) {
                $help = ' Verify your Gmail app password is correct and IMAP is enabled for the account.';
            }
            return ['success' => false, 'error' => 'Failed to connect to Gmail: ' . $imapError . $help];
        }

        // Get recent emails (check last 50 emails for replies)
        $emails = @imap_search($imap, 'ALL', SE_UID);
        if (!$emails) {
            imap_close($imap);
            return ['success' => true, 'message' => 'No new emails found'];
        }

        // Sort emails in reverse order (newest first)
        rsort($emails);
        $processed = 0;
        $errors = [];

        // Process only the last 50 emails to avoid overwhelming the system
        $emails_to_process = array_slice($emails, 0, 50);

        foreach ($emails_to_process as $uid) {
            try {
                $headers = @imap_headerinfo($imap, imap_msgno($imap, $uid), 15);
                if (!$headers) {
                    continue;
                }

                $subject = isset($headers->subject) ? imap_utf8($headers->subject) : 'No Subject';
                $from_email = '';
                $from_name = 'Unknown';

                // Extract sender email
                if (isset($headers->from) && is_array($headers->from)) {
                    foreach ($headers->from as $from) {
                        if (isset($from->mailbox) && isset($from->host)) {
                            $from_email = $from->mailbox . '@' . $from->host;
                            if (isset($from->personal)) {
                                $from_name = imap_utf8($from->personal);
                            }
                            break;
                        }
                    }
                }

                // Skip if no sender email
                if (empty($from_email)) {
                    continue;
                }

                // Check if this is a reply (subject contains "Re:" or "RE:")
                if (stripos($subject, 'Re:') === false) {
                    continue;
                }

                // Get email body
                $structure = @imap_fetchstructure($imap, imap_msgno($imap, $uid));
                $body = get_email_body($imap, imap_msgno($imap, $uid), $structure);

                // Check if we've already processed this email
                $existing = db()->prepare('SELECT id FROM messages WHERE subject LIKE ? AND body LIKE ? LIMIT 1');
                $existing->execute(['%' . $subject . '%', '%' . substr($body, 0, 100) . '%']);
                if ($existing->fetch()) {
                    continue; // Already processed
                }

                // Find corresponding sent email tracking record
                $tracking = db()->prepare('SELECT id, sender_id FROM email_tracking WHERE recipient_email = ? AND status = "sent" ORDER BY created_at DESC LIMIT 1');
                $tracking->execute([$from_email]);
                $track_record = $tracking->fetch();

                if (!$track_record) {
                    continue; // No corresponding sent email found
                }

                $recipient_id = $track_record['sender_id'];
                $external_sender = trim($from_name) !== '' ? "{$from_name} <{$from_email}>" : $from_email;

                // Insert the reply as a message for the original sender
                $insert = db()->prepare('INSERT INTO messages (sender_id, recipient_id, external_sender, subject, body, message_notification, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())');
                $insert->execute([
                    null,
                    $recipient_id,
                    $external_sender,
                    'RE: ' . $subject,
                    "From: {$external_sender}\n\n{$body}"
                ]);

                // Update tracking record
                $update_track = db()->prepare('UPDATE email_tracking SET status = "replied", last_checked = NOW() WHERE id = ?');
                $update_track->execute([$track_record['id']]);

                $processed++;

            } catch (Exception $e) {
                $errors[] = "Error processing email UID {$uid}: " . $e->getMessage();
            }
        }

        imap_close($imap);

        return [
            'success' => true,
            'message' => "Processed {$processed} email replies",
            'errors' => $errors
        ];

    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

function get_email_body($imap, $msg_num, $structure) {
    $body = '';

    if ($structure->type == 0) {
        // Simple message
        $body = imap_fetchbody($imap, $msg_num, '1');
        if ($structure->encoding == 3) { // BASE64
            $body = base64_decode($body);
        } elseif ($structure->encoding == 4) { // QUOTED-PRINTABLE
            $body = quoted_printable_decode($body);
        }
    } elseif ($structure->type == 1) {
        // Multipart message
        foreach ($structure->parts as $i => $part) {
            if ($part->type == 0) {
                $body = imap_fetchbody($imap, $msg_num, ($i + 1));
                if ($part->encoding == 3) {
                    $body = base64_decode($body);
                } elseif ($part->encoding == 4) {
                    $body = quoted_printable_decode($body);
                }
                break;
            }
        }
    }

    return trim($body);
}

// If called directly via cron or API endpoint
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    header('Content-Type: application/json');
    echo json_encode(sync_gmail_replies());
}
