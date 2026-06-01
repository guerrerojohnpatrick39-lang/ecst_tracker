<?php
require_once __DIR__ . '/includes/auth.php';

// Prevent caching of login page
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, post-check=0, pre-check=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

$error = '';
$message = '';

// Check for session expiration
if (isset($_GET['session_expired'])) {
    $message = 'Your session has expired due to inactivity. Please log in again.';
}

// Check for logout
if (isset($_GET['logged_out'])) {
    $message = 'You have been logged out successfully.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    if ($username === '' || $password === '') {
        $error = 'Please enter username and password.';
    } elseif (login_user($username, $password)) {
        redirect_by_role();
    } else {
        $error = 'Invalid login credentials.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Login - ECST Tracker</title>
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
        }
        html, body {
            height: 100%;
        }
        body {
            font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: linear-gradient(180deg, rgba(248, 250, 255, 0.94) 0%, rgba(243, 244, 255, 0.88) 40%, rgba(255, 255, 255, 0.95) 100%), url('ecst2.jpg');
            background-repeat: no-repeat;
            background-position: center;
            background-size: cover;
            min-height: 100vh;
            margin: 0;
            padding: 0;
            display: grid;
            place-items: center;
            color: #0f172a;
            overflow: hidden;
            position: relative;
        }
        body::before {
            content: '';
            position: absolute;
            width: 520px;
            height: 520px;
            top: -120px;
            left: -140px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(59, 130, 246, 0.32), transparent 58%);
            filter: blur(80px);
            opacity: 0.85;
            pointer-events: none;
        }
        body::after {
            content: '';
            position: absolute;
            width: 520px;
            height: 520px;
            bottom: -140px;
            right: -120px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(16, 185, 129, 0.28), transparent 58%);
            filter: blur(90px);
            opacity: 0.8;
            pointer-events: none;
        }
        .login-card {
            width: min(440px, calc(100% - 32px));
            max-width: 440px;
            background: rgba(255, 255, 255, 0.78);
            border-radius: 36px;
            padding: 42px 34px 30px;
            border: 1px solid rgba(255, 255, 255, 0.72);
            box-shadow: 0 32px 90px rgba(15, 23, 42, 0.18);
            backdrop-filter: blur(24px);
            position: relative;
            overflow: hidden;
            animation: floatCard 6s ease-in-out infinite;
        }
        .login-card::before {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.55), rgba(255, 255, 255, 0.16));
            pointer-events: none;
        }
        .login-card > * {
            position: relative;
            z-index: 1;
        }
        .login-card__header {
            text-align: center;
            margin-bottom: 30px;
        }
        .login-card h1 {
            margin: 0;
            font-size: clamp(28px, 4vw, 38px);
            line-height: 1;
            font-weight: 800;
            background: linear-gradient(135deg, #0f172a, #2563eb);
            -webkit-background-clip: text;
            color: transparent;
        }
        .login-card p.subtitle {
            margin: 16px auto 0;
            max-width: 320px;
            color: #475569;
            font-size: 15px;
            line-height: 1.75;
        }
        .login-card__body {
            display: grid;
            gap: 22px;
        }
        .login-card form {
            display: grid;
            gap: 20px;
        }
        .field-group {
            display: grid;
            gap: 10px;
        }
        .field-group label {
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.18em;
            color: #64748b;
        }
        .input-group {
            position: relative;
        }
        .input-group::before {
            content: '';
            position: absolute;
            inset: 0;
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.45);
            pointer-events: none;
        }
        .input-group svg {
            position: absolute;
            left: 16px;
            top: 50%;
            width: 20px;
            height: 20px;
            color: #0f172a;
            transform: translateY(-50%);
            pointer-events: none;
        }
        .login-card input {
            width: 100%;
            min-height: 54px;
            padding: 14px 16px 14px 50px;
            border-radius: 18px;
            border: none;
            background: rgba(241, 245, 255, 0.92);
            color: #0f172a;
            font-size: 15px;
            box-shadow: inset 0 1px 3px rgba(15, 23, 42, 0.08);
            transition: box-shadow 0.2s ease, transform 0.2s ease, background 0.2s ease;
        }
        .login-card input:focus {
            outline: none;
            background: rgba(255, 255, 255, 0.98);
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.12);
            transform: translateY(-1px);
        }
        .login-card button {
            width: 100%;
            padding: 18px 0;
            border: none;
            border-radius: 18px;
            background: linear-gradient(135deg, #0d1f34 0%, #0f344c 100%);
            color: #f8fafc;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            box-shadow: 0 18px 36px rgba(15, 23, 42, 0.24);
            transition: transform 0.24s ease, filter 0.24s ease, box-shadow 0.24s ease;
        }
        .login-card button:hover {
            transform: translateY(-2px);
            filter: brightness(1.08);
            box-shadow: 0 22px 40px rgba(15, 23, 42, 0.28);
        }
        .login-card button svg {
            width: 18px;
            height: 18px;
            fill: currentColor;
        }
        .login-card .error {
            color: #b91c1c;
            background: rgba(254, 226, 226, 0.96);
            padding: 14px 16px;
            border-radius: 16px;
            border: 1px solid rgba(248, 113, 113, 0.25);
            font-size: 14px;
        }
        .sample-users {
            margin-top: 10px;
            padding: 18px 20px;
            border-radius: 22px;
            background: rgba(248, 250, 255, 0.9);
            border: 1px solid rgba(148, 163, 184, 0.2);
            color: #334155;
            font-size: 14px;
            line-height: 1.75;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.6);
        }
        .sample-users strong {
            display: block;
            margin-bottom: 12px;
            color: #0f172a;
            font-size: 14px;
        }
        .sample-users ul {
            margin: 0;
            padding: 0;
        }
        .sample-users li {
            list-style: none;
            margin-bottom: 8px;
        }
        .sample-users li::before {
            content: '•';
            color: #2563eb;
            display: inline-block;
            width: 1em;
        }
        @keyframes floatCard {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-8px); }
        }
    </style>
</head>
<body>
<div class="login-card">
    <div class="login-card__header">
        <h1>ECST Tracker</h1>
        <p class="subtitle">ECST Resultant Tracker with Automated E-Mail Request System</p>
    </div>
    <div class="login-card__body">
        <form method="post">
            <div class="field-group">
                <label for="username">Username</label>
                <div class="input-group">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
                    <input type="text" id="username" name="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" autocomplete="username">
                </div>
            </div>
            <div class="field-group">
                <label for="password">Password</label>
                <div class="input-group">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 17a2 2 0 1 0 0-4 2 2 0 0 0 0 4zm6-7h-1V7a5 5 0 0 0-10 0v3H6c-1.11 0-2 .89-2 2v8c0 1.1.89 2 2 2h12c1.11 0 2-.9 2-2v-8c0-1.11-.89-2-2-2zm-8-3a3 3 0 0 1 6 0v3H10V7zm8 13H6v-8h12v8z"/></svg>
                    <input type="password" id="password" name="password" autocomplete="current-password">
                </div>
                <label style="font-weight:500; font-size:0.9rem; display:flex; align-items:center; gap:8px; margin-top:6px;"><input type="checkbox" id="showPassword"> Show password</label>
            </div>
            <button type="submit">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-6-6l6 6-6 6" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
                Login
            </button>
        </form>
        <?php if ($message): ?>
            <div class="error" style="background: rgba(220, 252, 231, 0.96); color: #15803d; border-color: rgba(34, 197, 94, 0.25);"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <div class="sample-users">
            <strong>Sample Accounts</strong>
            <ul>
                <li>admin / admin123</li>
                <li>focal / focal123</li>
                <li>coordinator / coordinator123</li>
            </ul>
        </div>
    </div>
</div>
</body>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var cb = document.getElementById('showPassword');
    var pw = document.getElementById('password');
    if (cb && pw) {
        cb.addEventListener('change', function() {
            pw.type = this.checked ? 'text' : 'password';
        });
    }
});
</script>
</html>
