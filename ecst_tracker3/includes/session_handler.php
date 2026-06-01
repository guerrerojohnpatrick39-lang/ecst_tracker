<?php
/**
 * Session Handler - Client-side and server-side session management
 * Handles back button behavior, inactivity timers, and session validation
 */

/**
 * Output JavaScript for session management
 * Call this function in your page's footer to enable back button handling
 */
function output_session_script() {
    $sessionTimeout = SESSION_TIMEOUT;
    $warningTime = $sessionTimeout - 300; // Warn 5 minutes before timeout
    ?>
    <script>
    (function() {
        'use strict';
        
        // Session configuration
        const SESSION_TIMEOUT = <?php echo $sessionTimeout; ?>;
        const WARNING_TIME = <?php echo $warningTime; ?>;
        let inactivityTimer;
        let warningTimer;
        let lastActivityTime = Date.now();
        let backButtonPressed = false;
        
        /**
         * Reset inactivity timer on user activity
         * This keeps the session alive during normal use
         */
        function resetInactivityTimer() {
            lastActivityTime = Date.now();
            
            // Clear existing timers
            clearTimeout(inactivityTimer);
            clearTimeout(warningTimer);
            
            // Remove warning if visible
            const warningBox = document.getElementById('session-warning');
            if (warningBox) {
                warningBox.style.display = 'none';
            }
            
            // Set warning timer (5 minutes before timeout)
            warningTimer = setTimeout(function() {
                showSessionWarning();
            }, WARNING_TIME * 1000);
            
            // Set inactivity timeout
            inactivityTimer = setTimeout(function() {
                handleSessionTimeout();
            }, SESSION_TIMEOUT * 1000);
        }
        
        /**
         * Show session expiration warning
         */
        function showSessionWarning() {
            let warningBox = document.getElementById('session-warning');
            if (!warningBox) {
                warningBox = document.createElement('div');
                warningBox.id = 'session-warning';
                warningBox.style.cssText = `
                    position: fixed;
                    top: 20px;
                    right: 20px;
                    background: #fff3cd;
                    border: 1px solid #ffc107;
                    border-radius: 8px;
                    padding: 16px;
                    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                    z-index: 10000;
                    max-width: 300px;
                    font-family: system-ui, -apple-system, sans-serif;
                `;
                warningBox.innerHTML = `
                    <strong>Session expiring soon</strong><br>
                    Your session will expire in 5 minutes due to inactivity.
                    <div style="margin-top: 10px;">
                        <button onclick="location.href='${getCurrentPageUrl()}'" style="
                            padding: 6px 12px;
                            background: #ffc107;
                            border: none;
                            border-radius: 4px;
                            cursor: pointer;
                            margin-right: 6px;
                        ">Stay logged in</button>
                        <button onclick="location.href='../logout.php'" style="
                            padding: 6px 12px;
                            background: #ccc;
                            border: none;
                            border-radius: 4px;
                            cursor: pointer;
                        ">Logout</button>
                    </div>
                `;
                document.body.appendChild(warningBox);
            } else {
                warningBox.style.display = 'block';
            }
        }
        
        /**
         * Handle session timeout
         */
        function handleSessionTimeout() {
            // Clear all timers
            clearTimeout(inactivityTimer);
            clearTimeout(warningTimer);
            
            // Redirect to login with timeout message
            window.location.href = '<?php
                // Determine the correct path to login.php
                $depth = substr_count($_SERVER['REQUEST_URI'], '/');
                $path = '../';
                if (strpos($_SERVER['REQUEST_URI'], '/admin') !== false || 
                    strpos($_SERVER['REQUEST_URI'], '/coordinator') !== false ||
                    strpos($_SERVER['REQUEST_URI'], '/focal') !== false) {
                    $path = '../login.php';
                } else {
                    $path = 'login.php';
                }
                echo $path;
            ?>?session_expired=1';
        }
        
        /**
         * Get current page URL for staying logged in
         */
        function getCurrentPageUrl() {
            return window.location.href;
        }
        
        /**
         * Logout via AJAX call when back button is detected
         */
        function performAjaxLogout() {
            fetch('<?php
                if (strpos($_SERVER['REQUEST_URI'], '/admin') !== false) {
                    echo '../includes/ajax_logout.php';
                } elseif (strpos($_SERVER['REQUEST_URI'], '/coordinator') !== false) {
                    echo '../includes/ajax_logout.php';
                } elseif (strpos($_SERVER['REQUEST_URI'], '/focal') !== false) {
                    echo '../includes/ajax_logout.php';
                } else {
                    echo 'includes/ajax_logout.php';
                }
            ?>', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                credentials: 'same-origin'
            }).then(response => {
                // After logout, redirect to login page
                window.location.href = '<?php
                    if (strpos($_SERVER['REQUEST_URI'], '/admin') !== false) {
                        echo '../login.php?logged_out=1';
                    } elseif (strpos($_SERVER['REQUEST_URI'], '/coordinator') !== false) {
                        echo '../login.php?logged_out=1';
                    } elseif (strpos($_SERVER['REQUEST_URI'], '/focal') !== false) {
                        echo '../login.php?logged_out=1';
                    } else {
                        echo 'login.php?logged_out=1';
                    }
                ?>';
            }).catch(error => {
                console.error('Logout error:', error);
                // Fallback redirect on error
                window.location.href = '<?php
                    if (strpos($_SERVER['REQUEST_URI'], '/admin') !== false) {
                        echo '../login.php?logged_out=1';
                    } elseif (strpos($_SERVER['REQUEST_URI'], '/coordinator') !== false) {
                        echo '../login.php?logged_out=1';
                    } elseif (strpos($_SERVER['REQUEST_URI'], '/focal') !== false) {
                        echo '../login.php?logged_out=1';
                    } else {
                        echo 'login.php?logged_out=1';
                    }
                ?>';
            });
        }
        
        /**
         * Initialize back button handling
         * AUTO-LOGOUT when user clicks back button
         */
        function initBackButtonHandler() {
            // Track page state in browser history
            window.history.pushState({page: 'protected'}, '', window.location.href);
            
            // Listen for popstate event (browser back button)
            window.addEventListener('popstate', function(event) {
                // Back button was pressed - logout user
                clearTimeout(inactivityTimer);
                clearTimeout(warningTimer);
                performAjaxLogout();
            });
        }
        
        /**
         * Initialize all user activity tracking
         */
        function initActivityTracking() {
            const events = [
                'mousedown', 'keydown', 'scroll', 'touchstart', 'click'
            ];
            
            events.forEach(event => {
                document.addEventListener(event, function() {
                    resetInactivityTimer();
                }, { passive: true });
            });
        }
        
        /**
         * Initialize session handlers on page load
         */
        function init() {
            initBackButtonHandler();
            initActivityTracking();
            resetInactivityTimer(); // Start the initial timer
        }
        
        // Initialize when DOM is ready
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', init);
        } else {
            init();
        }
    })();
    </script>
    <?php
}

/**
 * Add back button history entry
 * This ensures the browser back button works smoothly within the application
 */
function init_history_state() {
    // This is called from PHP to initialize browser history management
    // The JavaScript above handles the client-side history management
}
?>
