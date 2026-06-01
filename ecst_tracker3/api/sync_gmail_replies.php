<?php
/**
 * Gmail Sync API Endpoint
 * Call this to sync replies from the configured Gmail account
 * Usage: POST /api/sync_gmail_replies.php or GET /api/sync_gmail_replies.php
 */

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json');

http_response_code(410);
echo json_encode(['success' => false, 'error' => 'Gmail reply sync has been disabled. Use the normal send email flow instead.']);
