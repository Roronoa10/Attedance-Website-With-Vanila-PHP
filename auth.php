<?php
// auth.php - COMPLETE FIXED VERSION
// Remove ALL other session_start() calls from your pages!

// Start session with 30-day persistence
if (session_status() === PHP_SESSION_NONE) {
    // 30 days in seconds
    $lifetime = 30 * 24 * 60 * 60;
    
    // Set session cookie parameters
    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path' => '/',
        'domain' => $_SERVER['HTTP_HOST'] ?? 'localhost',
        'secure' => false, // Set true if using HTTPS
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    
    // Set session name to prevent conflicts
    session_name('WALLTOUCH_SESSION');
    
    // Start session
    session_start();
    
    // Set session ID cookie with expiration
    if (!empty(session_id())) {
        setcookie(session_name(), session_id(), time() + $lifetime, '/');
    }
}

// Check if user is logged in
function isLoggedIn() {
    // Check if session has the required variables
    if (isset($_SESSION['user_type']) && isset($_SESSION['last_activity'])) {
        // 30 days timeout
        $inactive = 30 * 24 * 60 * 60;
        $session_life = time() - $_SESSION['last_activity'];
        
        // If session expired
        if ($session_life > $inactive) {
            logoutUser();
            return false;
        }
        
        // Update last activity
        $_SESSION['last_activity'] = time();
        return true;
    }
    return false;
}

// Check user type
function isAdmin() {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'admin';
}

function isEmployee() {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'employee';
}

function isSuperAdmin() {
    return isAdmin() && isset($_SESSION['admin_type']) && $_SESSION['admin_type'] === 'super_admin';
}

function isQRAdmin() {
    return isAdmin() && isset($_SESSION['admin_type']) && $_SESSION['admin_type'] === 'qr_admin';
}

// Redirect if not logged in
function requireLogin() {
    if (!isLoggedIn()) {
        // Store where they wanted to go
        $_SESSION['redirect_url'] = $_SERVER['REQUEST_URI'];
        header('Location: index.php');
        exit();
    }
}

// Prevent logged-in users from accessing login page
function preventLoginPageAccess() {
    if (isLoggedIn()) {
        if (isEmployee()) {
            header('Location: Dashboard/dashboard.php');
        } elseif (isAdmin()) {
            if (isQRAdmin()) {
                header('Location: Dashboard/display.php');
            } else {
                header('Location: Admin/dashboard.php');
            }
        }
        exit();
    }
}

// Logout function
function logoutUser() {
    // Clear all session data
    $_SESSION = [];
    
    // Delete session cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    // Destroy session
    session_destroy();
}

// Get current user info
function getCurrentUser() {
    if (isLoggedIn()) {
        return [
            'type' => $_SESSION['user_type'] ?? '',
            'id' => $_SESSION['user_id'] ?? $_SESSION['admin_id'] ?? null,
            'name' => $_SESSION['username'] ?? $_SESSION['full_name'] ?? '',
            'email' => $_SESSION['email'] ?? '',
            'employee_id' => $_SESSION['employee_id'] ?? null,
            'admin_type' => $_SESSION['admin_type'] ?? null
        ];
    }
    return null;
}
?>