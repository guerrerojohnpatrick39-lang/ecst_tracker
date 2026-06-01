<?php
/**
 * AJAX Logout Handler
 * Called when user clicks back button to logout
 */

require_once __DIR__ . '/auth.php';

// Set JSON response header
header('Content-Type: application/json');

// Perform logout
logout_user();

// Return success response
echo json_encode(['success' => true, 'message' => 'Logged out successfully']);
exit;
?>

