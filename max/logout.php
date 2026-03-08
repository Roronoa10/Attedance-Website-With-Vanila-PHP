<?php
// logout.php - Complete Session Destruction and Redirect

// Start session with security settings
session_start([
    'use_only_cookies' => 1,
    'cookie_lifetime' => 0,
    'cookie_secure' => isset($_SERVER['HTTPS']),
    'cookie_httponly' => true,
    'use_strict_mode' => true
]);

// Store user info for logging (optional)
$username = $_SESSION['username'] ?? 'Guest';
$employee_id = $_SESSION['employee_id'] ?? 'N/A';

// Create log directory if it doesn't exist
if (!file_exists('logs')) {
    mkdir('logs', 0755, true);
}

// Log the logout
$log_message = date('Y-m-d H:i:s') . " | User: $username | ID: $employee_id | IP: " . 
               $_SERVER['REMOTE_ADDR'] . " | Action: Logout" . PHP_EOL;
@file_put_contents('logs/access.log', $log_message, FILE_APPEND | LOCK_EX);

// Step 1: Unset all session variables
$_SESSION = array();

// Step 2: If session cookie exists, delete it
if (isset($_COOKIE[session_name()])) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Step 3: Destroy the session completely
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}

// Step 4: Clear any application-specific cookies
$cookies_to_clear = ['remember_token', 'user_session', 'login_token'];
foreach ($cookies_to_clear as $cookie) {
    if (isset($_COOKIE[$cookie])) {
        setcookie($cookie, '', time() - 3600, '/');
        unset($_COOKIE[$cookie]);
    }
}

// Step 5: Clear browser cache headers
header("Cache-Control: no-cache, no-store, must-revalidate, max-age=0, s-maxage=0");
header("Expires: Thu, 01 Jan 1970 00:00:00 GMT");
header("Pragma: no-cache");

// Step 6: Add security headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// Step 7: Redirect to index.php
header("Location: ../index.php");
exit(); // Always exit after header redirect
?>