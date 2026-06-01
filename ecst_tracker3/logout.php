<?php
require_once __DIR__ . '/includes/auth.php';

// Prevent caching of logout response
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, post-check=0, pre-check=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

// Perform logout (clears session and cookies)
logout_user();

// Redirect to login page with logout confirmation
header('Location: login.php?logged_out=1');
exit;
