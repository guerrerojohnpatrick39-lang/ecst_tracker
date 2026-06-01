<?php
require_once __DIR__ . '/../config.php';

// Session configuration constants
define('SESSION_TIMEOUT', 1800); // 30 minutes in seconds
define('SESSION_TOKEN_LENGTH', 32);

// Configure session settings
ini_set('session.use_strict_mode', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', (empty($_SERVER['HTTPS']) ? 0 : 1));
ini_set('session.cookie_samesite', 'Strict');
ini_set('session.gc_maxlifetime', SESSION_TIMEOUT);

session_start();

// Initialize session security token if not present
if (empty($_SESSION['_token'])) {
    $_SESSION['_token'] = bin2hex(random_bytes(SESSION_TOKEN_LENGTH / 2));
}

// Track last activity time for inactivity timeout
if (empty($_SESSION['_last_activity'])) {
    $_SESSION['_last_activity'] = time();
}

function db() {
    static $pdo;
    if (!$pdo) {
        $pdo = db_connect();
    }
    return $pdo;
}

function ensure_notification_field() {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    try {
        db()->query('SELECT coordinator_notification FROM requests LIMIT 1');
    } catch (PDOException $e) {
        db()->exec("ALTER TABLE requests ADD COLUMN coordinator_notification TINYINT(1) NOT NULL DEFAULT 0 AFTER notes");
    }
    try {
        db()->query('SELECT focal_notification FROM schedules LIMIT 1');
    } catch (PDOException $e) {
        db()->exec("ALTER TABLE schedules ADD COLUMN focal_notification TINYINT(1) NOT NULL DEFAULT 0 AFTER approval_status");
    }
    try {
        db()->query('SELECT email FROM requests LIMIT 1');
    } catch (PDOException $e) {
        db()->exec("ALTER TABLE requests ADD COLUMN email varchar(128) DEFAULT NULL AFTER course_assessment_id");
    }
    try {
        db()->query('SELECT message_notification FROM messages LIMIT 1');
    } catch (PDOException $e) {
        try {
            db()->exec("ALTER TABLE messages ADD COLUMN message_notification TINYINT(1) NOT NULL DEFAULT 1");
        } catch (PDOException $createErr) {
            db()->exec("CREATE TABLE IF NOT EXISTS `messages` (
              `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
              `sender_id` int(11) DEFAULT NULL,
              `recipient_id` int(11) NOT NULL,
              `external_sender` varchar(255) DEFAULT NULL,
              `subject` varchar(255) NOT NULL,
              `body` text NOT NULL,
              `message_notification` tinyint(1) NOT NULL DEFAULT 1,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp()
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
    }
    try {
        db()->query('SELECT external_sender FROM messages LIMIT 1');
    } catch (PDOException $e) {
        db()->exec("ALTER TABLE messages ADD COLUMN external_sender varchar(255) DEFAULT NULL");
    }
    try {
        db()->exec("ALTER TABLE messages MODIFY COLUMN sender_id int(11) NULL");
    } catch (PDOException $e) {
        // ignore if column does not exist or cannot be altered
    }
    try {
        db()->query('SELECT subject FROM email_tracking LIMIT 1');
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

function login_user($username, $password) {
    $stmt = db()->prepare('SELECT u.id, u.username, u.password, u.full_name, r.name AS role FROM users u JOIN roles r ON u.role_id = r.id WHERE u.username = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    if ($user && $user['password'] === $password) {
        // Create new session with security token
        $_SESSION['_token'] = bin2hex(random_bytes(SESSION_TOKEN_LENGTH / 2));
        $_SESSION['_last_activity'] = time();
        $_SESSION['user'] = [
            'id' => $user['id'],
            'username' => $user['username'],
            'full_name' => $user['full_name'],
            'role' => $user['role'],
        ];
        return true;
    }
    return false;
}

function current_user() {
    return $_SESSION['user'] ?? null;
}

function require_login() {
    validate_session();
    if (!current_user()) {
        header('Location: ../login.php');
        exit;
    }
}

function require_role($role) {
    require_login();
    if (current_user()['role'] !== $role) {
        header('HTTP/1.1 403 Forbidden');
        echo '<h1>403 Forbidden</h1><p>Access denied.</p>';
        exit;
    }
}

function redirect_by_role() {
    $user = current_user();
    if (!$user) {
        header('Location: login.php');
        exit;
    }
    switch ($user['role']) {
        case 'admin':
            header('Location: admin/dashboard.php');
            break;
        case 'focal':
            header('Location: focal/dashboard.php');
            break;
        case 'coordinator':
            header('Location: coordinator/dashboard.php');
            break;
        default:
            header('Location: ../login.php');
            break;
    }
    exit;
}

function logout_user() {
    // Clear all session data
    session_unset();
    
    // Destroy the session
    session_destroy();
    
    // Ensure session cookie is deleted
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => '/',
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']),
        'samesite' => 'Strict',
    ]);
    
    // Clear any other cookies that might store session data
    foreach ($_COOKIE as $key => $value) {
        setcookie($key, '', [
            'expires' => time() - 42000,
            'path' => '/',
            'httponly' => true,
            'secure' => !empty($_SERVER['HTTPS']),
            'samesite' => 'Strict',
        ]);
    }
}

/**
 * Check if user session is valid (exists and not timed out)
 * Resets inactivity timer on valid session
 */
function is_session_valid() {
    if (!isset($_SESSION['user'])) {
        return false;
    }
    
    // Check session timeout
    if (isset($_SESSION['_last_activity']) && (time() - $_SESSION['_last_activity']) > SESSION_TIMEOUT) {
        logout_user();
        return false;
    }
    
    // Reset last activity timestamp (keep session alive during activity)
    $_SESSION['_last_activity'] = time();
    
    return true;
}

/**
 * Validate session before displaying protected content
 * Includes timeout and token verification
 */
function validate_session() {
    if (!is_session_valid()) {
        session_destroy();
        header('Location: ' . (strpos($_SERVER['REQUEST_URI'], '/admin') !== false ? '../' : '') . 
               (strpos($_SERVER['REQUEST_URI'], '/coordinator') !== false ? '../' : '') . 
               (strpos($_SERVER['REQUEST_URI'], '/focal') !== false ? '../' : '') . 'login.php?session_expired=1');
        exit;
    }
    
    // Verify security token exists
    if (empty($_SESSION['_token'])) {
        logout_user();
        header('Location: ' . (strpos($_SERVER['REQUEST_URI'], '/admin') !== false ? '../' : '') . 
               (strpos($_SERVER['REQUEST_URI'], '/coordinator') !== false ? '../' : '') . 
               (strpos($_SERVER['REQUEST_URI'], '/focal') !== false ? '../' : '') . 'login.php?error=1');
        exit;
    }
}

