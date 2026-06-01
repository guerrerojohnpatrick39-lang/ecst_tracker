<?php
/**
 * Set cache-control headers for protected pages to prevent caching
 * This ensures users cannot access cached secure pages via browser back button after logout
 */
function set_secure_headers() {
    // Prevent caching of sensitive pages
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, post-check=0, pre-check=0');
    header('Pragma: no-cache');
    header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
    
    // Additional security headers
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-XSS-Protection: 1; mode=block');
    
    // Prevent access from browser history/cache after logout
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
}

function render_head($title) {
    // Set secure headers to prevent caching of protected pages
    set_secure_headers();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <!-- Prevent caching in browser history -->
        <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
        <meta http-equiv="Pragma" content="no-cache">
        <meta http-equiv="Expires" content="0">
        <title><?= htmlspecialchars($title) ?></title>
        <style>
            body {
                margin: 0;
                font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
                background: linear-gradient(180deg, #eaf5ff 0%, #f0fbf6 45%, #f8faff 100%);
                color: #15213d;
                min-height: 100vh;
                overflow-x: hidden;
            }
            body.fade-enter { opacity: 0; animation: fadeInBody 0.60s ease-out forwards; }
            body.fade-exit { animation: fadeOutBody 0.9s ease-in forwards; }
            @keyframes fadeInBody { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }
            @keyframes fadeOutBody { from { opacity: 1; } to { opacity: 0; } }
            .app-shell { display: flex; min-height: 100vh; }
            .sidebar {
                width: 280px;
                background: rgba(24, 33, 63, 0.96);
                color: #eef4ff;
                padding: 28px 18px;
                box-shadow: 4px 0 32px rgba(8, 18, 55, 0.18);
                backdrop-filter: blur(18px);
                border-right: 1px solid rgba(255, 255, 255, 0.08);
            }
            .sidebar .brand {
                font-size: 22px;
                font-weight: 800;
                letter-spacing: 0.06em;
                margin-bottom: 24px;
                text-transform: uppercase;
                color: #dfe9ff;
            }
            .sidebar .user-box {
                margin-bottom: 26px;
                padding: 18px 14px;
                background: rgba(31, 43, 82, 0.9);
                border-radius: 20px;
                border: 1px solid rgba(255, 255, 255, 0.08);
                box-shadow: inset 0 1px 0 rgba(255,255,255,0.08);
            }
            .sidebar .user-box .user-role { color: #84d5ff; letter-spacing: 0.04em; font-size: 12px; text-transform: uppercase; }
            .sidebar .user-box .user-name { margin-top: 8px; font-size: 17px; font-weight: 700; }
            .sidebar nav a {
                display: block;
                padding: 12px 14px;
                margin: 8px 0;
                color: #d9e4ff;
                text-decoration: none;
                border-radius: 16px;
                font-size: 14px;
                border: 1px solid transparent;
                transition: transform 0.24s ease, background 0.24s ease, color 0.24s ease, box-shadow 0.24s ease;
            }
            .sidebar nav a.active,
            .sidebar nav a:hover {
                background: linear-gradient(135deg, #1a6bff, #1dbc91);
                color: #fff;
                box-shadow: 0 18px 38px rgba(26, 118, 255, 0.22);
                transform: translateX(2px);
            }
            .sidebar .footer-link {
                display: block;
                margin-top: 28px;
                padding: 12px 14px;
                color: #9bb1ff;
                text-decoration: none;
                border-radius: 14px;
                border: 1px solid rgba(255, 255, 255, 0.08);
                transition: background 0.24s ease, color 0.24s ease, transform 0.24s ease;
            }
            .sidebar .footer-link:hover { background: rgba(255,255,255,0.06); transform: translateX(2px); }
            .main-content { flex: 1; padding: 30px 34px 38px; }
            .page-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; margin-bottom: 26px; }
            .page-header h1 { margin: 0 0 8px; font-size: 30px; letter-spacing: -0.03em; }
            .page-header p { margin: 0; color: #56637c; line-height: 1.6; }
            .header-actions { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
            .inbox-icon {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                width: 72px;
                height: 72px;
                border-radius: 18px;
                background: #ffffff;
                color: #1c314d;
                border: 1px solid rgba(34, 84, 255, 0.14);
                box-shadow: 0 10px 30px rgba(17, 68, 204, 0.12);
                text-decoration: none;
                position: relative;
                font-size: 2.1rem;
                line-height: 1;
            }
            .inbox-icon:hover { transform: translateY(-1px); }
            .inbox-icon .badge {
                position: absolute;
                top: 6px;
                right: 6px;
                min-width: 18px;
                height: 18px;
                padding: 0 6px;
                border-radius: 999px;
                background: #ff4e4e;
                color: #fff;
                font-size: 0.75rem;
                font-weight: 800;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                line-height: 1;
            }
            .header-actions a { color: #1764ff; text-decoration: none; font-weight: 700; transition: color 0.24s ease, transform 0.24s ease; }
            .header-actions a:hover { color: #14b37b; transform: translateY(-1px); }
            .cards { display: grid; gap: 18px; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); margin-bottom: 28px; }
            .card {
                position: relative;
                background: rgba(255, 255, 255, 0.94);
                border-radius: 24px;
                padding: 24px;
                box-shadow: 0 24px 60px rgba(22, 58, 107, 0.10);
                border: 1px solid rgba(255, 255, 255, 0.7);
                backdrop-filter: blur(16px);
                transition: transform 0.28s ease, box-shadow 0.28s ease, border-color 0.28s ease;
                overflow: hidden;
            }
            .card::before {
                content: '';
                position: absolute;
                inset: -2px;
                background: linear-gradient(135deg, rgba(26, 111, 255, 0.24), rgba(24, 184, 115, 0.18));
                filter: blur(16px);
                opacity: 0;
                transition: opacity 0.35s ease;
                pointer-events: none;
            }
            .card:hover::before { opacity: 1; }
            .card:hover { transform: translateY(-3px); box-shadow: 0 30px 72px rgba(21, 64, 118, 0.18); }
            .card strong { display: block; color: #41506d; margin-bottom: 10px; font-size: 15px; }
            .card .value { font-size: 34px; font-weight: 800; color: #0f2143; }
            table {
                width: 100%;
                border-collapse: collapse;
                background: rgba(255, 255, 255, 0.96);
                border-radius: 20px;
                overflow: hidden;
                box-shadow: 0 24px 48px rgba(20, 40, 90, 0.08);
                border: 1px solid rgba(31, 125, 255, 0.12);
            }
            table th, table td { padding: 14px 16px; border-bottom: 1px solid rgba(224, 231, 255, 0.9); text-align: left; }
            table th { background: rgba(244, 248, 255, 0.96); font-weight: 700; color: #354465; }
            table tr:last-child td { border-bottom: none; }
            .button {
                display: inline-block;
                padding: 12px 18px;
                border-radius: 14px;
                text-decoration: none;
                font-weight: 700;
                border: 1px solid transparent;
                cursor: pointer;
                transition: transform 0.24s ease, box-shadow 0.24s ease, background 0.24s ease, filter 0.24s ease;
                position: relative;
            }
            .button.primary { background: linear-gradient(135deg, #1a6bff, #12bb85); color: #fff; box-shadow: 0 16px 30px rgba(23, 93, 255, 0.24); }
            .button.secondary { background: rgba(243, 245, 255, 0.92); color: #243158; border-color: rgba(26, 111, 255, 0.12); box-shadow: 0 14px 28px rgba(36, 67, 132, 0.08); }
            .button.danger { background: linear-gradient(135deg, #ff4e6c, #ff8d41); color: #fff; box-shadow: 0 16px 30px rgba(255, 74, 124, 0.22); }
            .button:hover { transform: translateY(-1px); box-shadow: 0 22px 42px rgba(23, 93, 255, 0.18); filter: brightness(1.04); }
            .button:focus-visible { outline: 3px solid rgba(26, 111, 255, 0.22); outline-offset: 3px; }
            form .form-row { display: grid; gap: 12px; margin-bottom: 16px; }
            form label { font-weight: 700; color: #2e426e; }
            form input, form select, form textarea {
                width: 100%;
                padding: 14px 16px;
                border: 1px solid rgba(27, 113, 255, 0.15);
                border-radius: 14px;
                background: rgba(255, 255, 255, 0.96);
                color: #1f2954;
                box-shadow: inset 0 2px 6px rgba(18, 45, 88, 0.04);
            }
            form textarea { min-height: 120px; resize: vertical; }
            .form-actions { margin-top: 18px; display: flex; gap: 14px; flex-wrap: wrap; }
            .alert {
                background: rgba(255, 235, 205, 0.95);
                border: 1px solid rgba(255, 176, 48, 0.24);
                padding: 14px 16px;
                border-radius: 14px;
                margin-bottom: 22px;
                color: #6f531c;
                box-shadow: 0 14px 28px rgba(99, 74, 19, 0.08);
            }
            .filter-bar { display: flex; flex-wrap: wrap; gap: 14px; align-items: center; margin-bottom: 22px; }
            .filter-bar label { margin-right: 8px; font-weight: 700; }
            .table-actions a { margin-right: 10px; }
        </style>
    </head>
    <body>
    <div class="app-shell">
    <?php
}

function render_sidebar($active = '') {
    $user = current_user();
    $role = $user['role'] ?? '';
    $items = [];
    if ($role === 'admin') {
        $items = [
            ['url' => 'dashboard.php', 'label' => 'Dashboard'],
            ['url' => 'users.php', 'label' => 'Manage Users'],
            ['url' => 'courses.php', 'label' => 'Manage Courses'],
            ['url' => 'curriculums.php', 'label' => 'Manage Curriculums'],
            ['url' => 'assessments.php', 'label' => 'Manage Assessments'],
            ['url' => 'requests.php', 'label' => 'Requests'],
            ['url' => 'schedules.php', 'label' => 'Assessment Schedules'],
            ['url' => 'results.php', 'label' => 'Assessment Results'],
        ];
    } elseif ($role === 'focal') {
        $items = [
            ['url' => 'dashboard.php', 'label' => 'Dashboard'],
            ['url' => 'requests.php', 'label' => 'Coordinator Requests'],
            ['url' => 'request_schedule.php', 'label' => 'Set Schedule'],
            ['url' => 'schedules.php', 'label' => 'Assessment Schedules'],
            ['url' => 'send_email.php', 'label' => 'Send Email'],
            ['url' => 'results.php', 'label' => 'Assessment Results'],
            ['url' => 'result.php', 'label' => 'Manage Results'],
        ];
    } elseif ($role === 'coordinator') {
        $items = [
            ['url' => 'dashboard.php', 'label' => 'Dashboard'],
            ['url' => 'students.php', 'label' => 'Manage Students'],
            ['url' => 'request.php', 'label' => 'Submit Request'],
            ['url' => 'upload.php', 'label' => 'Upload Documents'],
            ['url' => 'history.php', 'label' => 'Request History'],
            ['url' => 'results.php', 'label' => 'Assessment Results'],
        ];
    }
    ?>
    <aside class="sidebar">
        <div class="brand">ECST Tracker</div>
        <div class="user-box">
            <div class="user-role"><?= htmlspecialchars(ucfirst($role)) ?></div>
            <div class="user-name"><?= htmlspecialchars($user['full_name'] ?? 'Guest') ?></div>
        </div>
        <nav>
            <?php foreach ($items as $item): ?>
                <a href="<?= htmlspecialchars($item['url']) ?>" class="<?= basename($item['url']) === basename($active) ? 'active' : '' ?>"><?= htmlspecialchars($item['label']) ?></a>
            <?php endforeach; ?>
        </nav>
        <a class="footer-link" href="../logout.php">Logout</a>
    </aside>
    <main class="main-content">
    <?php
}

function render_header($title, $subtitle = '', $actionsHtml = '') {
    ?>
    <div class="page-header">
        <div>
            <h1><?= htmlspecialchars($title) ?></h1>
            <?php if ($subtitle): ?>
                <p><?= htmlspecialchars($subtitle) ?></p>
            <?php endif; ?>
        </div>
        <?php if ($actionsHtml): ?>
        <div class="header-actions">
            <?= $actionsHtml ?>
        </div>
        <?php endif; ?>
    </div>
    <?php
}

function render_footer() {
    ?>
    </main>
    </div>
    <script>
        (function() {
            document.body.classList.add('fade-enter');
            document.querySelectorAll('a[href]').forEach(function(link) {
                var href = link.getAttribute('href');
                if (!href || href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:') || href.startsWith('javascript:') || href.startsWith('http')) {
                    return;
                }
                link.addEventListener('click', function(event) {
                    event.preventDefault();
                    document.body.classList.add('fade-exit');
                    setTimeout(function() { window.location = href; }, 220);
                });
            });
        })();
    </script>
    <?php
    // Include session management script for back button handling and inactivity timeout
    require_once __DIR__ . '/session_handler.php';
    output_session_script();
    ?>
    </body>
    </html>
    <?php
}
