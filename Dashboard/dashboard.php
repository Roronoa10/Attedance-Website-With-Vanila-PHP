<?php
date_default_timezone_set('Asia/Dhaka');
session_start();
require_once '../connection.php';
require_once '../auth.php';

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type'])) {
    header('Location: ../index.php');
    exit();
}

// If admin, redirect to admin dashboard
if ($_SESSION['user_type'] == 'admin') {
    header('Location: ../admin_dashboard.php');
    exit();
}

// If employee, show employee dashboard
if ($_SESSION['user_type'] != 'employee') {
    header('Location: ../index.php');
    exit();
}

// Check employee status
$user_id = $_SESSION['user_id'];
$sql = "SELECT * FROM employees WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows > 0) {
    $employee = $result->fetch_assoc();
    // Set session variables if not set
    if (!isset($_SESSION['employee_id'])) {
        $_SESSION['employee_id'] = $employee['employee_id'];
    }
    if (!isset($_SESSION['username'])) {
        $_SESSION['username'] = $employee['full_name'];
    }
    if (!isset($_SESSION['email'])) {
        $_SESSION['email'] = $employee['email'];
    }
    if ($employee['status'] != 'active') {
        session_destroy();
        header('Location: ../index.php?error=Your account is not active. Please contact administrator.');
        exit();
    }
} else {
    session_destroy();
    header('Location: ../index.php?error=Employee not found');
    exit();
}
$stmt->close();

// Now get variables from session
$employee_id = $_SESSION['employee_id'] ?? '';
$username = $_SESSION['username'] ?? '';
$email = $_SESSION['email'] ?? '';

// Generate initials
$initials = '';
$name_parts = explode(' ', $username);
if (count($name_parts) >= 2) {
    $initials = strtoupper(substr($name_parts[0], 0, 1) . substr($name_parts[1], 0, 1));
} else {
    $initials = strtoupper(substr($username, 0, 2));
}

// Get current time from server (already UTC)
$bd_now = new DateTime('now');
$hour = $bd_now->format('H');
if ($hour < 12) {
    $greeting = "Good Morning";
} elseif ($hour < 17) {
    $greeting = "Good Afternoon";
} else {
    $greeting = "Good Evening";
}


// Decide user photo (same logic style you already use)
$user_photo = '../uploads/emp/default_employee.jpg';
if (!empty($employee['photo']) && file_exists('../' . $employee['photo'])) {
    $user_photo = '../' . $employee['photo'];
}


// Initialize variables
$success_message = '';
$error_message = '';
$today = $bd_now->format('Y-m-d');
$has_departure_today = false;
$departure_time = '';
$has_attendance_today = false;
$attendance_time = '';
$attendance_type = '';

// Check existing attendance records for today
$check_attendance_sql = "SELECT attendance_time, attendance_type, departure_time FROM attendance 
                         WHERE employee_id = ? AND attendance_date = ? 
                         AND record_type != 'departure' 
                         LIMIT 1";
$check_attendance_stmt = $conn->prepare($check_attendance_sql);
$check_attendance_stmt->bind_param("ss", $employee_id, $today);
$check_attendance_stmt->execute();
$attendance_result = $check_attendance_stmt->get_result();
if ($attendance_result->num_rows > 0) {
    $has_attendance_today = true;
    $attendance_data = $attendance_result->fetch_assoc();
    // Convert attendance time from UTC to Bangladesh time
    $raw_attendance = $attendance_data['attendance_time'];
    $attendance_time = date(
    'h:i A',
    strtotime($attendance_data['attendance_time'])
);
$attendance_type = $attendance_data['attendance_type'];

}
$check_attendance_stmt->close();

// Check for departure
$check_departure_sql = "SELECT departure_time FROM attendance 
                       WHERE employee_id = ? AND attendance_date = ? 
                       AND departure_time IS NOT NULL 
                       AND departure_time != '' 
                       LIMIT 1";
$check_departure_stmt = $conn->prepare($check_departure_sql);
$check_departure_stmt->bind_param("ss", $employee_id, $today);
$check_departure_stmt->execute();
$departure_result = $check_departure_stmt->get_result();
if ($departure_result->num_rows > 0) {
    $has_departure_today = true;
    $departure_data = $departure_result->fetch_assoc();
    $departure_time = date('h:i A', strtotime($departure_data['departure_time']));
}
$check_departure_stmt->close();

// Handle departure submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['departure_submit'])) {
    if ($has_departure_today) {
        $error_message = "You have already recorded departure today at $departure_time";
    } else {
        if (!$has_attendance_today) {
            $error_message = "You must mark attendance first before recording departure.";
        } else {
            $current_time = $bd_now->format('H:i:s');
            $update_departure_sql = "UPDATE attendance 
                                    SET departure_time = ? 
                                    WHERE employee_id = ? 
                                    AND attendance_date = ? 
                                    AND (departure_time IS NULL OR departure_time = '') 
                                    LIMIT 1";
            $update_departure_stmt = $conn->prepare($update_departure_sql);
            $update_departure_stmt->bind_param("sss", $current_time, $employee_id, $today);
            if ($update_departure_stmt->execute()) {
                $success_message = "Departure recorded successfully at " . $bd_now->format('h:i A');
                $has_departure_today = true;
                $departure_time = $bd_now->format('h:i A');
                header('Location: dashboard.php');
                exit();
            } else {
                $error_message = "Failed to record departure. Error: " . $update_departure_stmt->error;
            }
            $update_departure_stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Dashboard - Wall Touch</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- ✅ Load n.js — full scanning logic, mobile-ready, fallbacks -->
    <script src="n.js"></script>
    <style>
        * {
            font-family: 'Poppins', sans-serif;
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #e4e8f0 100%);
            min-height: 100vh;
            overflow-x: hidden;
        }
        /* Sidebar Styles */
        .sidebar {
            background: linear-gradient(180deg, #1f2937 0%, #111827 100%);
            position: fixed;
            left: -280px;
            top: 0;
            height: 100vh;
            width: 280px;
            z-index: 1000;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 10px 0 30px rgba(0, 0, 0, 0.2);
            overflow-y: auto;
        }
        .sidebar.active {
            left: 0;
        }
        .sidebar-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 999;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }
        .sidebar-overlay.active {
            opacity: 1;
            visibility: visible;
        }
        /* Main Content */
        .main-content {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            min-height: 100vh;
            width: 100%;
        }
        .main-content.sidebar-open {
            margin-left: 280px;
            width: calc(100% - 280px);
        }
        @media (max-width: 768px) {
            .main-content.sidebar-open {
                margin-left: 0;
                width: 100%;
                transform: translateX(280px);
            }
        }
        /* Dashboard Cards */
        .dashboard-card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(139, 92, 246, 0.1);
            border: 1px solid rgba(139, 92, 246, 0.1);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .dashboard-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(139, 92, 246, 0.15);
        }
        /* QR Scanner Modal — YOUR PREFERRED DESIGN */
        .qr-modal {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.8);
            z-index: 1100;
            display: none;
            align-items: center;
            justify-content: center;
        }
        .qr-modal.active {
            display: flex;
        }
        .qr-modal-content {
            background: white;
            border-radius: 16px;
            width: 90%;
            max-width: 500px;
            padding: 24px;
            position: relative;
            animation: modalSlideIn 0.3s ease-out;
        }
        @keyframes modalSlideIn {
            from {
                transform: translateY(-50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        .qr-scanner-container {
            width: 100%;
            height: 300px;
            background: #000;
            border-radius: 12px;
            overflow: hidden;
            position: relative;
            margin-bottom: 20px;
        }
        #qr-video {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .qr-overlay {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 220px;
            height: 220px;
            border: 3px solid #8B5CF6;
            border-radius: 12px;
            box-shadow: 0 0 0 2000px rgba(0, 0, 0, 0.6);
            pointer-events: none;
        }
        /* Corner markers — clean green corners like before */
        .qr-overlay .corner {
            position: absolute;
            width: 24px;
            height: 24px;
        }
        .qr-overlay .corner.tl { top: -3px; left: -3px; }
        .qr-overlay .corner.tr { top: -3px; right: -3px; }
        .qr-overlay .corner.bl { bottom: -3px; left: -3px; }
        .qr-overlay .corner.br { bottom: -3px; right: -3px; }
        .qr-overlay .corner::before,
        .qr-overlay .corner::after {
            content: ''; position: absolute;
            background: #10B981;
        }
        .qr-overlay .corner.tl::before { top: 0; left: 0; width: 100%; height: 4px; }
        .qr-overlay .corner.tl::after { top: 0; left: 0; width: 4px; height: 100%; }
        .qr-overlay .corner.tr::before { top: 0; right: 0; width: 100%; height: 4px; }
        .qr-overlay .corner.tr::after { top: 0; right: 0; width: 4px; height: 100%; }
        .qr-overlay .corner.bl::before { bottom: 0; left: 0; width: 100%; height: 4px; }
        .qr-overlay .corner.bl::after { bottom: 0; left: 0; width: 4px; height: 100%; }
        .qr-overlay .corner.br::before { bottom: 0; right: 0; width: 100%; height: 4px; }
        .qr-overlay .corner.br::after { bottom: 0; right: 0; width: 4px; height: 100%; }
        /* Button Styles */
        .attendance-btn {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            box-shadow: 0 10px 30px rgba(16, 185, 129, 0.3);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .attendance-btn:hover {
            transform: scale(1.05);
            box-shadow: 0 15px 35px rgba(16, 185, 129, 0.4);
        }
        .departure-btn {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            box-shadow: 0 10px 30px rgba(245, 158, 11, 0.3);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .departure-btn:hover:not(:disabled) {
            transform: scale(1.05);
            box-shadow: 0 15px 35px rgba(245, 158, 11, 0.4);
        }
        .departure-btn:disabled {
            background: linear-gradient(135deg, #9ca3af 0%, #6b7280 100%);
            cursor: not-allowed;
            box-shadow: none;
        }
        /* Message Styles */
        .success-message {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            animation: slideIn 0.5s ease-out;
        }
        .error-message {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            animation: slideIn 0.5s ease-out;
        }
        .info-message {
            background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
            animation: slideIn 0.5s ease-out;
        }
        @keyframes slideIn {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        /* Status Badges */
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .status-present {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            color: white;
        }
        .status-departure {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: white;
        }
        /* Navigation Links */
        .nav-link {
            position: relative;
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
        }
        .nav-link:hover {
            background: rgba(139, 92, 246, 0.1);
            color: white;
            border-left-color: #8B5CF6;
        }
        .nav-link.active {
            background: rgba(139, 92, 246, 0.15);
            border-left: 4px solid #8B5CF6;
            color: white;
        }
        /* Sidebar Toggle Button */
        .sidebar-toggle {
            background: linear-gradient(135deg, #8B5CF6, #7C3AED);
            box-shadow: 0 5px 20px rgba(139, 92, 246, 0.3);
            transition: all 0.3s ease;
        }
        .sidebar-toggle:hover {
            transform: scale(1.1);
            box-shadow: 0 8px 25px rgba(139, 92, 246, 0.4);
        }
        /* Welcome Header */
        .welcome-header {
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.1), rgba(139, 92, 246, 0.05));
            border-radius: 16px;
            position: relative;
            overflow: hidden;
        }
        .welcome-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #8B5CF6, #7C3AED, #6D28D9);
        }
        /* Stats Cards */
        .stat-card::after {
            content: '';
            position: absolute;
            width: 120px;
            height: 120px;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 0%, rgba(255, 255, 255, 0) 70%);
            top: -60px;
            right: -60px;
            border-radius: 50%;
        }
        /* Purple Gradient Theme */
        .purple-gradient {
            background: linear-gradient(135deg, #8B5CF6 0%, #7C3AED 100%);
        }
        .purple-gradient-light {
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.1) 0%, rgba(124, 58, 237, 0.1) 100%);
        }
        .text-gradient {
            background: linear-gradient(135deg, #8B5CF6 0%, #7C3AED 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        /* Floating Animation */
        @keyframes float {
            0%, 100% {
                transform: translateY(0);
            }
            50% {
                transform: translateY(-10px);
            }
        }
        .float-animation {
            animation: float 6s ease-in-out infinite;
        }
    </style>
</head>
<body>
    <!-- Hidden inputs for JS -->
    <input type="hidden" id="employeeId" value="<?php echo htmlspecialchars($employee_id); ?>">
    <input type="hidden" id="userId" value="<?php echo htmlspecialchars($user_id); ?>">

    <!-- ✅ QR Modal — YOUR OLD DESIGN PRESERVED -->
    <div class="qr-modal" id="qrModal">
        <div class="qr-modal-content">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-xl font-bold text-gray-800">Scan QR Code for Attendance</h3>
                <button class="qr-modal-close text-gray-500 hover:text-gray-700 text-2xl">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="qr-scanner-container">
                <video id="qr-video" playsinline muted></video>
                <div class="qr-overlay">
                    <div class="corner tl"></div>
                    <div class="corner tr"></div>
                    <div class="corner bl"></div>
                    <div class="corner br"></div>
                </div>
            </div>
            <div class="text-center mb-6">
                <p class="text-gray-600 mb-2">Align the QR code inside the frame</p>
                <div id="qr-result" class="text-sm font-medium hidden">
                    <p class="text-green-600" id="qr-success"></p>
                    <p class="text-red-600" id="qr-error"></p>
                </div>
            </div>
            <div class="flex flex-col sm:flex-row justify-center gap-4">
                <button class="bg-purple-600 text-white px-6 py-2 rounded-lg font-medium hover:bg-purple-700 transition-colors" id="startScanner">
                    <i class="fas fa-video mr-2"></i> Start Scanner
                </button>
                <button class="bg-gray-300 text-gray-800 px-6 py-2 rounded-lg font-medium hover:bg-gray-400 transition-colors qr-modal-close">
                    Cancel
                </button>
            </div>
        </div>
    </div>

    <!-- Sidebar Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="p-6 border-b border-gray-800">
            <div class="flex items-center justify-between">
                <div class="flex items-center space-x-3">
                    <!-- BIG LOGO (FIXED) -->
                    <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-full
                                p-[3px]
                                bg-gradient-to-br from-purple-500 to-purple-700
                                shadow-lg">
                        <div class="w-full h-full rounded-full bg-white overflow-hidden">
                            <img
                                src="../326539110_6268007556552562_6130908991891073188_n.png"
                                alt="Office Logo"
                                class="w-full h-full object-cover">
                        </div>
                    </div>
                    <h2 class="text-xl font-bold text-white">Wall Touch</h2>
                </div>
                <button class="sidebar-close text-gray-400 hover:text-white text-xl">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
        <div class="p-6 border-b border-gray-800">
            <div class="flex items-center space-x-4">
                <div class="relative">
                    <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-full shadow-lg">
    <div class="w-full h-full rounded-full p-[3px] bg-gradient-to-br from-purple-500 to-purple-700">
        <div class="w-full h-full rounded-full bg-white overflow-hidden">
            <img
                src="<?php echo $user_photo; ?>"
                alt="<?php echo htmlspecialchars($username); ?>"
                class="w-full h-full object-cover"
            >
        </div>
    </div>
</div>
                    <div class="absolute bottom-0 right-0 w-4 h-4 bg-green-500 rounded-full border-2 border-gray-800"></div>
                </div>
                <div>
                    <h3 class="text-white font-semibold truncate max-w-[160px]"><?php echo htmlspecialchars($username); ?></h3>
                    <p class="text-gray-400 text-sm"><?php echo htmlspecialchars($employee_id); ?></p>
                    <p class="text-gray-500 text-xs mt-1 truncate max-w-[160px]"><?php echo htmlspecialchars($email); ?></p>
                </div>
            </div>
        </div>
        <nav class="p-4 space-y-2">
            <a href="dashboard.php" class="nav-link active flex items-center space-x-3 p-3 rounded-xl text-white">
                <div class="w-8 h-8 flex items-center justify-center">
                    <i class="fas fa-home"></i>
                </div>
                <span>Dashboard</span>
            </a>
            <a href="../attendance.php" class="nav-link flex items-center space-x-3 p-3 rounded-xl text-gray-400 hover:text-white">
                <div class="w-8 h-8 flex items-center justify-center">
                    <i class="fas fa-fingerprint"></i>
                </div>
                <span>Give Attendance</span>
            </a>
            <a href="my-attendance.php" class="nav-link flex items-center space-x-3 p-3 rounded-xl text-gray-400 hover:text-white">
                <div class="w-8 h-8 flex items-center justify-center">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <span>My Attendance</span>
            </a>
            <a href="account.php" class="nav-link flex items-center space-x-3 p-3 rounded-xl text-gray-400 hover:text-white">
                <div class="w-8 h-8 flex items-center justify-center">
                    <i class="fas fa-user-cog"></i>
                </div>
                <span>My Account</span>
            </a>
            <a href="../max/logout.php" class="nav-link flex items-center space-x-3 p-3 rounded-xl text-gray-400 hover:text-white mt-8">
                <div class="w-8 h-8 flex items-center justify-center">
                    <i class="fas fa-sign-out-alt"></i>
                </div>
                <span>Logout</span>
            </a>
        </nav>
        <div class="absolute bottom-0 left-0 right-0 p-6 border-t border-gray-800">
            <div class="text-center">
                <p class="text-gray-500 text-sm">Wall Touch System </p>
                <p class="text-gray-600 text-xs mt-1">© <?php echo date('Y'); ?> All rights reserved</p>
            </div>
        </div>
    </aside>

    <!-- Main Content -->
    <div class="main-content" id="mainContent">
        <div class="px-4 mt-6">
    <header class="bg-white/95 backdrop-blur-xl
                   border border-gray-200
                   rounded-2xl
                   shadow-md
                   px-6 py-6 sm:px-8 sm:py-8">

        <div class="flex items-center justify-between">

            <!-- LEFT -->
            <div class="flex items-center gap-4 sm:gap-6">

                <!-- Sidebar Toggle -->
                <button
                    class="sidebar-toggle w-12 h-12 sm:w-14 sm:h-14
                           rounded-full flex items-center justify-center
                           text-white shadow-lg"
                    id="sidebarToggle">
                    <i class="fas fa-bars text-xl sm:text-2xl"></i>
                </button>

                <!-- Logo + Title -->
                <div class="flex items-center gap-4">

                    <!-- BIG LOGO (FIXED) -->
                    <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-full
                                p-[3px]
                                bg-gradient-to-br from-purple-500 to-purple-700
                                shadow-lg">
                        <div class="w-full h-full rounded-full bg-white overflow-hidden">
                            <img
                                src="../326539110_6268007556552562_6130908991891073188_n.png"
                                alt="Office Logo"
                                class="w-full h-full object-cover">
                        </div>
                    </div>

                    <div>
                        <h1 class="text-xl sm:text-3xl font-bold text-gradient leading-tight">
                            Wall Touch
                        </h1>
                        <p class="text-sm sm:text-base text-gray-500">
                            Attendance Management System
                        </p>
                    </div>

                </div>
            </div>

            <!-- RIGHT -->
            <div class="flex items-center gap-6">

                <!-- Time & Date (UNCHANGED IDS) -->
                <div class="hidden md:block text-right">
                    <div id="currentTime"
                         class="font-bold text-gray-800 text-lg sm:text-xl">
                        00:00:00
                    </div>
                    <div id="currentDate"
                         class="text-sm text-gray-600">
                        Loading...
                    </div>
                </div>

                <!-- User -->
                <div class="flex items-center gap-3">
                    <div class="hidden sm:block text-right">
                        <p class="text-sm font-medium text-gray-700">
                            <?php echo htmlspecialchars($username); ?>
                        </p>
                        <p class="text-xs text-gray-500">
                            <?php echo htmlspecialchars($employee_id); ?>
                        </p>
                    </div>
                <?php

?>

<div class="w-14 h-14 sm:w-16 sm:h-16 rounded-full shadow-lg">
    <div class="w-full h-full rounded-full p-[3px] bg-gradient-to-br from-purple-500 to-purple-700">
        <div class="w-full h-full rounded-full bg-white overflow-hidden">
            <img
                src="<?php echo $user_photo; ?>"
                alt="<?php echo htmlspecialchars($username); ?>"
                class="w-full h-full object-cover"
            >
        </div>
    </div>
</div>
<a href="../max/logout.php"
   title="Logout"
   class="w-10 h-10 sm:w-11 sm:h-11
          rounded-full
          flex items-center justify-center
          bg-purple-500 text-black
          border border-red-200
          hover:bg-red-600 hover:text-white
          hover:shadow-lg
          transition-all duration-300">

    <i class="fas fa-sign-out-alt text-base sm:text-lg"></i>
</a>

                </div>

            </div>
        </div>
    </header>
</div>


        <div class="p-4 sm:p-6">
            <!-- Messages -->
            <?php if ($success_message): ?>
                <div class="success-message text-white p-4 rounded-xl mb-6 flex items-center justify-between">
                    <div class="flex items-center">
                        <i class="fas fa-check-circle mr-3 text-xl"></i>
                        <span class="font-semibold"><?php echo $success_message; ?></span>
                    </div>
                    <button onclick="this.parentElement.style.display='none'" class="text-white hover:text-gray-200">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="error-message text-white p-4 rounded-xl mb-6 flex items-center justify-between">
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-circle mr-3 text-xl"></i>
                        <span class="font-semibold"><?php echo $error_message; ?></span>
                    </div>
                    <button onclick="this.parentElement.style.display='none'" class="text-white hover:text-gray-200">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            <?php endif; ?>
            <?php if ($has_attendance_today || $has_departure_today): ?>
                <div class="info-message text-white p-4 rounded-xl mb-6">
                    <div class="flex items-center">
                        <i class="fas fa-info-circle mr-3 text-xl"></i>
                        <div>
                            <span class="font-semibold">Today's Status: </span>
                            <?php if ($has_attendance_today): ?>
                                <span>Arrival at <?php echo $attendance_time; ?> (<?php echo $attendance_type; ?>)</span>
                            <?php endif; ?>
                            <?php if ($has_departure_today): ?>
                                <span><?php echo $has_attendance_today ? ' | ' : ''; ?>Departure at <?php echo $departure_time; ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Welcome -->
            <div class="welcome-header p-4 sm:p-6 mb-6 sm:mb-8 dashboard-card">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between">
                    <div class="mb-4 lg:mb-0">
                        <h2 class="text-xl sm:text-2xl md:text-3xl font-bold text-gray-800 mb-2">
                            <?php echo $greeting; ?>, <?php echo htmlspecialchars($username); ?>!
                            <i class="fas fa-hand-wave text-yellow-500 ml-2"></i>
                        </h2>
                        <p class="text-sm sm:text-base text-gray-600">Welcome to your employee dashboard. Here's your daily overview and quick access to all features.</p>
                    </div>
                    <div>
                        <div class="flex flex-wrap gap-2 sm:gap-3">
                            <div class="px-3 py-2 sm:px-4 sm:py-2 purple-gradient text-white rounded-lg font-semibold text-sm sm:text-base">
                                ID: <?php echo htmlspecialchars($employee_id); ?>
                            </div>
                            <div class="px-3 py-2 sm:px-4 sm:py-2 bg-green-100 text-green-800 rounded-lg font-medium text-sm sm:text-base flex items-center">
                                <i class="fas fa-circle text-green-500 mr-2 text-xs"></i>
                                Active
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-6 mb-6 sm:mb-8">
                <!-- QR Code Button -->
                <div class="dashboard-card p-4 sm:p-6 flex flex-col items-center justify-center">
                    <h3 class="text-lg sm:text-xl font-bold text-gray-800 mb-3 sm:mb-4">QR Code Attendance</h3>
                    <?php if ($has_attendance_today): ?>
                        <button onclick="openQRScanner()" 
                                class="attendance-btn text-white font-bold py-3 sm:py-4 px-8 sm:px-12 rounded-lg w-full max-w-md">
                            <i class="fas fa-qrcode mr-2"></i>
                            Scan QR Code
                        </button>
                        <p class="text-gray-600 text-xs sm:text-sm mt-3 text-center">Scan QR code for automatic attendance</p>
                        <div class="mt-3 sm:mt-4">
                            <span class="status-badge status-present">
                                <i class="fas fa-check-circle mr-1"></i>
                                Attendance already marked
                            </span>
                        </div>
                    <?php else: ?>
                        <button onclick="openQRScanner()" 
                                class="attendance-btn text-white font-bold py-3 sm:py-4 px-8 sm:px-12 rounded-lg w-full max-w-md">
                            <i class="fas fa-qrcode mr-2"></i>
                            Scan QR Code
                        </button>
                        <p class="text-gray-600 text-xs sm:text-sm mt-3 text-center">Scan QR code for automatic attendance</p>
                    <?php endif; ?>
                </div>

                <!-- Departure -->
                <div class="dashboard-card p-4 sm:p-6 flex flex-col items-center justify-center">
                    <h3 class="text-lg sm:text-xl font-bold text-gray-800 mb-3 sm:mb-4">Office Departure</h3>
                    <form method="POST" action="" class="w-full max-w-md" id="departureForm">
                        <?php if ($has_departure_today): ?>
                            <button type="button" 
                                    class="departure-btn text-white font-bold py-3 sm:py-4 px-8 sm:px-12 rounded-lg w-full" disabled>
                                <i class="fas fa-check-circle mr-2"></i>
                                Departure Recorded
                            </button>
                            <p class="text-center text-green-600 font-medium mt-2 text-sm sm:text-base">
                                You departed at <?php echo $departure_time; ?>
                            </p>
                        <?php else: ?>
                            <?php if ($has_attendance_today): ?>
                                <button type="submit" 
                                        name="departure_submit" 
                                        id="departureSubmitBtn"
                                        class="departure-btn text-white font-bold py-3 sm:py-4 px-8 sm:px-12 rounded-lg w-full">
                                    <i class="fas fa-sign-out-alt mr-2"></i>
                                    Record Departure
                                </button>
                            <?php else: ?>
                                <button type="button" 
                                        class="departure-btn text-white font-bold py-3 sm:py-4 px-8 sm:px-12 rounded-lg w-full" disabled>
                                    <i class="fas fa-clock mr-2"></i>
                                    Mark Attendance First
                                </button>
                                <p class="text-center text-yellow-600 font-medium mt-2 text-sm sm:text-base">
                                    Please mark attendance before departure
                                </p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </form>
                    <p class="text-gray-600 text-xs sm:text-sm mt-3 text-center">
                        <?php if ($has_departure_today): ?>
                            Departure already recorded for today
                        <?php elseif ($has_attendance_today): ?>
                            Click to record your departure time from office
                        <?php else: ?>
                            Mark attendance first to enable departure
                        <?php endif; ?>
                    </p>
                    <div class="mt-3 sm:mt-4">
                        <div class="inline-flex items-center bg-yellow-100 text-yellow-800 px-3 py-2 sm:px-4 sm:py-2 rounded-lg">
                            <i class="fas fa-clock mr-2"></i>
                            Current Time: <span id="departureTime" class="font-bold ml-2"><?php 
                                echo $bd_now->format('h:i A');
                            ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Stats -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6 mb-6 sm:mb-8">
                <div class="dashboard-card p-4 sm:p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-500 text-xs sm:text-sm font-medium">Today's Status</p>
                            <h3 class="text-xl sm:text-2xl font-bold text-gray-800 mt-1 sm:mt-2">
                                <?php 
                                if ($has_departure_today) echo "Departed";
                                elseif ($has_attendance_today) echo "Present";
                                else echo "Not Marked";
                                ?>
                            </h3>
                            <p class="text-xs sm:text-sm text-gray-500 mt-1 truncate">
                                <?php 
                                if ($has_departure_today) echo "Departed at $departure_time";
                                elseif ($has_attendance_today) echo "Arrived at $attendance_time";
                                else echo "No attendance today";
                                ?>
                            </p>
                        </div>
                        <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl bg-gradient-to-br from-blue-500 to-blue-600 flex items-center justify-center">
                            <i class="fas fa-calendar-check text-white text-lg sm:text-xl"></i>
                        </div>
                    </div>
                </div>
                <div class="dashboard-card p-4 sm:p-6">
                    <div class="flex items-center justify-between">
                        <div>
    <?php
    // ================== THIS MONTH ATTENDANCE (FROM OFFICE HOURS) ==================

    $current_month = date('m');
    $current_year  = date('Y');
    $today         = date('Y-m-d');

    $working_days = 0;
    $present_days = 0;

    // 1️⃣ Get office working days
    $office_days = [];
    $office_result = $conn->query("
        SELECT working_days 
        FROM office_hours 
        ORDER BY created_at DESC 
        LIMIT 1
    ");

    if ($office_result && $office_result->num_rows > 0) {
        $office_row = $office_result->fetch_assoc();
        if (!empty($office_row['working_days'])) {
            $office_days = array_map('trim', explode(',', $office_row['working_days']));
        }
    }

    // Fallback (safety)
    if (empty($office_days)) {
        $office_days = ['Sunday','Monday','Tuesday','Wednesday','Thursday'];
    }

    // 2️⃣ Get holidays of this month
    $holiday_dates = [];
    $holiday_result = $conn->query("
        SELECT holiday_date 
        FROM holidays 
        WHERE MONTH(holiday_date) = $current_month 
        AND YEAR(holiday_date) = $current_year
    ");

    if ($holiday_result) {
        while ($row = $holiday_result->fetch_assoc()) {
            $holiday_dates[] = $row['holiday_date'];
        }
    }

    // 3️⃣ Total days in month
    $total_days = cal_days_in_month(CAL_GREGORIAN, $current_month, $current_year);

    // 4️⃣ Loop month days
    for ($day = 1; $day <= $total_days; $day++) {

        $date = sprintf('%04d-%02d-%02d', $current_year, $current_month, $day);
        $day_name = date('l', strtotime($date));

        // Skip non-office days
        if (!in_array($day_name, $office_days)) continue;

        // Skip holidays
        if (in_array($date, $holiday_dates)) continue;

        // Skip future dates
        if ($date > $today) continue;

        $working_days++;

        // Check attendance
        $stmt = $conn->prepare("
            SELECT id 
            FROM attendance 
            WHERE employee_id = ? 
            AND attendance_date = ?
            LIMIT 1
        ");
        $stmt->bind_param("ss", $employee_id, $date);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $present_days++;
        }
        $stmt->close();
    }

    // 5️⃣ Attendance percentage
    $attendance_percentage = $working_days > 0
        ? round(($present_days / $working_days) * 100, 2)
        : 0;

    // ================================================================================
    ?>

    <p class="text-gray-500 text-xs sm:text-sm font-medium">
        <?php echo date('F Y'); ?>
    </p>

    <h3 class="text-xl sm:text-2xl font-bold text-gray-800 mt-1 sm:mt-2">
        <?php echo $present_days; ?> / <?php echo $working_days; ?> Days
    </h3>

    <p class="text-xs sm:text-sm text-gray-500 mt-1">
        <?php echo $attendance_percentage; ?>% Attendance Rate
    </p>

    <p class="text-[11px] sm:text-xs text-gray-400 mt-1">
        Office days based on system working schedule
    </p>
</div>

                        <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl bg-gradient-to-br from-green-500 to-green-600 flex items-center justify-center">
                            <i class="fas fa-chart-line text-white text-lg sm:text-xl"></i>
                        </div>
                    </div>
                </div>
                <div class="dashboard-card p-4 sm:p-6">
    <?php
    // ================== ON TIME % (THIS MONTH) ==================

    $on_time_days = 0;
    $present_days_for_ontime = 0;

    $current_month = date('m');
    $current_year  = date('Y');
    $today         = date('Y-m-d');

    // 🔹 Office start time (already exists in system earlier)
    // Fallback safety
    $office_start_time = $default_start_time ?? '09:00:00';

    // 🔹 Office working days already fetched earlier
    // Fallback if not
    if (!isset($office_days) || empty($office_days)) {
        $office_days = ['Sunday','Monday','Tuesday','Wednesday','Thursday'];
    }

    // 🔹 Holidays already fetched earlier
    if (!isset($holiday_dates)) {
        $holiday_dates = [];
    }

    $total_days = cal_days_in_month(CAL_GREGORIAN, $current_month, $current_year);

    for ($day = 1; $day <= $total_days; $day++) {

        $date = sprintf('%04d-%02d-%02d', $current_year, $current_month, $day);
        $day_name = date('l', strtotime($date));

        // Skip non-office days
        if (!in_array($day_name, $office_days)) continue;

        // Skip holidays
        if (in_array($date, $holiday_dates)) continue;

        // Skip future days
        if ($date > $today) continue;

        // Check attendance + arrival time
        $stmt = $conn->prepare("
            SELECT attendance_time 
            FROM attendance 
            WHERE employee_id = ? 
            AND attendance_date = ?
            LIMIT 1
        ");
        $stmt->bind_param("ss", $employee_id, $date);
        $stmt->execute();
        $stmt->bind_result($attendance_time);

        if ($stmt->fetch()) {
            $present_days_for_ontime++;

            if (!empty($attendance_time) && $attendance_time <= $office_start_time) {
                $on_time_days++;
            }
        }
        $stmt->close();
    }

    // On-time percentage
    $on_time_percentage = $present_days_for_ontime > 0
        ? round(($on_time_days / $present_days_for_ontime) * 100, 2)
        : 0;

    // Performance label
    if ($on_time_percentage >= 90) {
        $performance_text = "Excellent Performance";
    } elseif ($on_time_percentage >= 75) {
        $performance_text = "Good Performance";
    } else {
        $performance_text = "Needs Improvement";
    }

    // =============================================================
    ?>

    <div class="flex items-center justify-between">
        <div>
            <p class="text-gray-500 text-xs sm:text-sm font-medium">On Time %</p>

            <h3 class="text-xl sm:text-2xl font-bold text-gray-800 mt-1 sm:mt-2">
                <?php echo $on_time_percentage; ?>%
            </h3>

            <p class="text-xs sm:text-sm text-gray-500 mt-1">
                <?php echo $performance_text; ?>
            </p>

            <p class="text-[11px] sm:text-xs text-gray-400 mt-1">
                Based on office start time (<?php echo date('h:i A', strtotime($office_start_time)); ?>)
            </p>
        </div>

        <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl purple-gradient flex items-center justify-center">
            <i class="fas fa-clock text-white text-lg sm:text-xl"></i>
        </div>
    </div>
</div>

                <div class="dashboard-card p-4 sm:p-6">
                    <div class="flex items-center justify-between">
                        <div>
    <?php
    // ========== TOTAL OFFICE WORKING DAYS (FULL MONTH) ==========

    $current_month = date('m');
    $current_year  = date('Y');

    // 1️⃣ Get office working days from office_hours
    $office_days = [];
    $office_rs = $conn->query("
        SELECT working_days 
        FROM office_hours 
        ORDER BY created_at DESC 
        LIMIT 1
    ");

    if ($office_rs && $office_rs->num_rows > 0) {
        $office_row = $office_rs->fetch_assoc();
        if (!empty($office_row['working_days'])) {
            $office_days = array_map('trim', explode(',', $office_row['working_days']));
        }
    }

    // Safety fallback
    if (empty($office_days)) {
        $office_days = ['Sunday','Monday','Tuesday','Wednesday','Thursday'];
    }

    // 2️⃣ Get holidays of this month
    $holiday_dates = [];
    $holiday_rs = $conn->query("
        SELECT holiday_date 
        FROM holidays
        WHERE MONTH(holiday_date) = $current_month
        AND YEAR(holiday_date) = $current_year
    ");

    if ($holiday_rs) {
        while ($row = $holiday_rs->fetch_assoc()) {
            $holiday_dates[] = $row['holiday_date'];
        }
    }

    // 3️⃣ Count total office working days in full month
    $total_office_days = 0;
    $days_in_month = cal_days_in_month(CAL_GREGORIAN, $current_month, $current_year);

    for ($day = 1; $day <= $days_in_month; $day++) {
        $date = sprintf('%04d-%02d-%02d', $current_year, $current_month, $day);
        $day_name = date('l', strtotime($date));

        // Must be an office working day
        if (!in_array($day_name, $office_days)) continue;

        // Must NOT be a holiday
        if (in_array($date, $holiday_dates)) continue;

        $total_office_days++;
    }
    // ============================================================
    ?>

    <p class="text-gray-500 text-xs sm:text-sm font-medium">
        Total Working Days
    </p>

    <h3 class="text-xl sm:text-2xl font-bold text-gray-800 mt-1 sm:mt-2">
        <?php echo $total_office_days; ?> Days
    </h3>

    <p class="text-xs sm:text-sm text-gray-500 mt-1">
        Scheduled office days in <?php echo date('F'); ?>
    </p>
</div>

                        <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl bg-gradient-to-br from-orange-500 to-orange-600 flex items-center justify-center">
                            <i class="fas fa-umbrella-beach text-white text-lg sm:text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 sm:gap-8 mb-6 sm:mb-8">
                <div class="lg:order-2">
                    <div class="dashboard-card p-4 sm:p-6 h-full">
                        <h3 class="text-lg sm:text-xl font-bold text-gray-800 mb-4 sm:mb-6">Quick Actions</h3>
                        <div class="space-y-3 sm:space-y-4">
                            <a href="../attendance.php" class="flex items-center p-3 sm:p-4 purple-gradient-light rounded-xl border border-purple-200 hover:border-purple-300 transition-all group">
                                <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg purple-gradient flex items-center justify-center mr-3 sm:mr-4 group-hover:scale-110 transition-transform">
                                    <i class="fas fa-fingerprint text-white text-sm sm:text-base"></i>
                                </div>
                                <div>
                                    <h4 class="font-semibold text-gray-800 text-sm sm:text-base">Give Attendance</h4>
                                    <p class="text-xs sm:text-sm text-gray-600">Mark today's attendance</p>
                                </div>
                            </a>
                            <a href="my-attendance.php" class="flex items-center p-3 sm:p-4 bg-gradient-to-r from-blue-50 to-blue-100 rounded-xl border border-blue-200 hover:border-blue-300 transition-all group">
                                <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg bg-gradient-to-br from-blue-500 to-blue-600 flex items-center justify-center mr-3 sm:mr-4 group-hover:scale-110 transition-transform">
                                    <i class="fas fa-calendar-alt text-white text-sm sm:text-base"></i>
                                </div>
                                <div>
                                    <h4 class="font-semibold text-gray-800 text-sm sm:text-base">View Attendance</h4>
                                    <p class="text-xs sm:text-sm text-gray-600">Check your records</p>
                                </div>
                            </a>
                            
                            <a href="view-salary.php" class="flex items-center p-3 sm:p-4 purple-gradient-light rounded-xl border border-purple-200 hover:border-purple-300 transition-all group">
                                <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg purple-gradient flex items-center justify-center mr-3 sm:mr-4 group-hover:scale-110 transition-transform">
                                    <i class="fas fa-money-bill-wave text-white text-sm sm:text-base"></i>
                                </div>
                                <div>
                                    <h4 class="font-semibold text-gray-800 text-sm sm:text-base">Salary</h4>
                                    <p class="text-xs sm:text-sm text-gray-600">View My Salaries</p>
                                </div>
                            </a>

                            <a href="account.php" class="flex items-center p-3 sm:p-4 bg-gradient-to-r from-green-50 to-green-100 rounded-xl border border-green-200 hover:border-green-300 transition-all group">
                                <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg bg-gradient-to-br from-green-500 to-green-600 flex items-center justify-center mr-3 sm:mr-4 group-hover:scale-110 transition-transform">
                                    <i class="fas fa-user-cog text-white text-sm sm:text-base"></i>
                                </div>
                                <div>
                                    <h4 class="font-semibold text-gray-800 text-sm sm:text-base">My Account</h4>
                                    <p class="text-xs sm:text-sm text-gray-600">Update profile & settings</p>
                                </div>
                            </a>


                        </div>
                    </div>
                </div>

                <!-- Big Scan Button -->
                <div class="lg:col-span-2 lg:order-1">
                    <div class="dashboard-card p-4 sm:p-6 md:p-8 h-full">
                        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between h-full">
                            <div class="lg:w-1/2 mb-6 lg:mb-0">
                                <h3 class="text-xl sm:text-2xl font-bold text-gray-800 mb-3 sm:mb-4">Mark Your Attendance</h3>
                                <p class="text-sm sm:text-base text-gray-600 mb-4 sm:mb-6">Record your daily attendance with secure verification. Ensure accurate tracking of your work hours.</p>
                                <div class="space-y-2 sm:space-y-3">
                                    <div class="flex items-center text-green-600 text-sm sm:text-base">
                                        <i class="fas fa-check-circle mr-2 sm:mr-3"></i>
                                        <span>Secure QR code verification</span>
                                    </div>
                                    <div class="flex items-center text-green-600 text-sm sm:text-base">
                                        <i class="fas fa-check-circle mr-2 sm:mr-3"></i>
                                        <span>Real-time status updates</span>
                                    </div>
                                    <div class="flex items-center text-green-600 text-sm sm:text-base">
                                        <i class="fas fa-check-circle mr-2 sm:mr-3"></i>
                                        <span>Instant confirmation receipt</span>
                                    </div>
                                </div>
                            </div>
                            <div class="lg:w-1/2 flex justify-center">
                                <button onclick="openQRScanner()" 
                                        class="attendance-btn w-32 h-32 sm:w-40 sm:h-40 md:w-48 md:h-48 rounded-full flex items-center justify-center">
                                    <div class="text-center">
                                        <i class="fas fa-qrcode text-white text-3xl sm:text-4xl md:text-5xl mb-3 sm:mb-4"></i>
                                        <div class="text-white font-bold text-lg sm:text-xl md:text-2xl">Scan QR</div>
                                    </div>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Feature Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6 mt-6 sm:mt-8">
                <a href="#" onclick="openQRScanner(); return false;" class="dashboard-card p-6 sm:p-8 text-center group cursor-pointer">
                    <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-2xl purple-gradient flex items-center justify-center mx-auto mb-4 sm:mb-6 group-hover:scale-110 transition-transform">
                        <i class="fas fa-qrcode text-white text-2xl sm:text-3xl"></i>
                    </div>
                    <h4 class="text-lg sm:text-2xl font-bold text-gray-800 mb-2 sm:mb-3">QR Attendance</h4>
                    <p class="text-xs sm:text-base text-gray-600 mb-3 sm:mb-4">Scan QR code for automatic attendance marking</p>
                    <div class="text-purple-600 font-medium text-sm sm:text-base flex items-center justify-center">
                        Scan QR Code <i class="fas fa-arrow-right ml-2 group-hover:translate-x-1 transition-transform"></i>
                    </div>
                </a>
                <a href="my-attendance.php" class="dashboard-card p-6 sm:p-8 text-center group">
                    <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-2xl bg-gradient-to-br from-blue-500 to-blue-600 flex items-center justify-center mx-auto mb-4 sm:mb-6 group-hover:scale-110 transition-transform">
                        <i class="fas fa-calendar-alt text-white text-2xl sm:text-3xl"></i>
                    </div>
                    <h4 class="text-lg sm:text-2xl font-bold text-gray-800 mb-2 sm:mb-3">My Attendance</h4>
                    <p class="text-xs sm:text-base text-gray-600 mb-3 sm:mb-4">View and track your attendance history and records</p>
                    <div class="text-blue-600 font-medium text-sm sm:text-base flex items-center justify-center">
                        View Records <i class="fas fa-arrow-right ml-2 group-hover:translate-x-1 transition-transform"></i>
                    </div>
                </a>
                <a href="account.php" class="dashboard-card p-6 sm:p-8 text-center group">
                    <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-2xl bg-gradient-to-br from-green-500 to-green-600 flex items-center justify-center mx-auto mb-4 sm:mb-6 group-hover:scale-110 transition-transform">
                        <i class="fas fa-user-cog text-white text-2xl sm:text-3xl"></i>
                    </div>
                    <h4 class="text-lg sm:text-2xl font-bold text-gray-800 mb-2 sm:mb-3">My Account</h4>
                    <p class="text-xs sm:text-base text-gray-600 mb-3 sm:mb-4">Manage your profile, password, and account settings</p>
                    <div class="text-green-600 font-medium text-sm sm:text-base flex items-center justify-center">
                        Manage Account <i class="fas fa-arrow-right ml-2 group-hover:translate-x-1 transition-transform"></i>
                    </div>
                </a>
            </div>

            <!-- Footer -->
            <footer class="mt-8 sm:mt-12 pt-6 sm:pt-8 border-t border-gray-200">
                <div class="flex flex-col md:flex-row md:items-center md:justify-between">
                    <div class="text-gray-600 mb-4 md:mb-0">
                        <p class="font-medium text-sm sm:text-base">© <?php echo date('Y'); ?> Wall Touch Attendance Management System</p>
                        <p class="text-xs sm:text-sm mt-1">Professional Attendance Tracking Solution</p>
                    </div>
                    <div>
                        <div class="flex flex-wrap gap-2 sm:gap-4">
                            <div class="flex items-center text-xs sm:text-sm text-gray-600">
                                <i class="fas fa-user mr-2 text-purple-500"></i>
                                <span>Employee: <strong class="truncate max-w-[100px] sm:max-w-none"><?php echo htmlspecialchars($username); ?></strong></span>
                            </div>
                            <div class="flex items-center text-xs sm:text-sm text-gray-600">
                                <i class="fas fa-id-card mr-2 text-purple-500"></i>
                                <span>ID: <strong><?php echo htmlspecialchars($employee_id); ?></strong></span>
                            </div>
                            <div class="flex items-center text-xs sm:text-sm text-gray-600">
                                <i class="fas fa-circle mr-2 text-green-500"></i>
                                <span>Status: <strong>Active</strong></span>
                            </div>
                        </div>
                    </div>
                </div>
            </footer>
        </div>
    </div>

    <!-- ✅ Critical: Initialize employee ID for n.js -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Required for n.js to submit
            window.currentEmployeeId = "<?php echo htmlspecialchars($employee_id); ?>";
            console.log('✅ Employee ID set for QR scanner:', window.currentEmployeeId);
        });

        // UI Control
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebarToggle');
        const sidebarOverlay = document.getElementById('sidebarOverlay');
        const mainContent = document.getElementById('mainContent');
        const sidebarClose = document.querySelector('.sidebar-close');
        const qrModal = document.getElementById('qrModal');
        const qrModalCloses = document.querySelectorAll('.qr-modal-close');
        let scanning = false;

        function toggleSidebar() {
            const isActive = sidebar.classList.toggle('active');
            sidebarOverlay.classList.toggle('active');
            mainContent.classList.toggle('sidebar-open');
            localStorage.setItem('sidebarState', isActive ? 'open' : 'closed');
        }

        sidebarToggle.addEventListener('click', toggleSidebar);
        sidebarOverlay.addEventListener('click', toggleSidebar);
        sidebarClose.addEventListener('click', toggleSidebar);

        // ✅ Open modal only — delegate scanning to n.js
        function openQRScanner() {
            <?php if ($has_attendance_today): ?>
                alert("You have already marked attendance today at <?php echo $attendance_time; ?>");
                return false;
            <?php endif; ?>
            qrModal.classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeQRScanner() {
            qrModal.classList.remove('active');
            document.body.style.overflow = 'auto';
        }

        qrModalCloses.forEach(btn => btn.addEventListener('click', closeQRScanner));

        // ✅ Start Scanner Button → calls n.js's startCameraQRScan()
// ✅ Start Scanner Button
document.getElementById('startScanner').addEventListener('click', function() {
    if (typeof startCameraQRScan === 'function') {
        startCameraQRScan();
    } else {
        alert("❌ Scanner not loaded. Check:\n• n.js path\n• Browser console\n• Network tab");
    }
});

        // Clock
        function updateClock() {
            const now = new Date();
            const time24hr = now.toLocaleTimeString('en-GB', {
                hour12: false,
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit'
            });
            const dateStr = now.toLocaleDateString('en-US', {
                weekday: 'long', year: 'numeric', month: 'long', day: 'numeric'
            });
            const time12hr = now.toLocaleTimeString('en-US', { hour12: true, hour: '2-digit', minute: '2-digit' });
            document.getElementById('currentTime').textContent = time24hr;
            document.getElementById('currentDate').textContent = dateStr;
            document.getElementById('departureTime').textContent = time12hr;
        }
        updateClock();
        setInterval(updateClock, 1000);

        // Restore sidebar
        const savedSidebarState = localStorage.getItem('sidebarState');
        if (savedSidebarState === 'open') {
            toggleSidebar();
        }

        // Departure confirmation
        const departureBtn = document.getElementById('departureSubmitBtn');
        if (departureBtn) {
            departureBtn.addEventListener('click', function(e) {
                <?php if (!$has_departure_today && $has_attendance_today): ?>
                    if (!confirm("Are you sure you want to record departure?")) {
                        e.preventDefault();
                    }
                <?php endif; ?>
            });
        }

        // Escape to close
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') {
                if (sidebar.classList.contains('active')) toggleSidebar();
                if (qrModal.classList.contains('active')) closeQRScanner();
            }
        });
    </script>

    <script>
setTimeout(() => {
    console.log('🔍 Functions available:');
    console.log('openQRScanner:', typeof openQRScanner);
    console.log('startCameraQRScan:', typeof startCameraQRScan);
    console.log('n.js loaded?', typeof startCameraQRScan === 'function' ? '✅ Yes' : '❌ No');
}, 1000);
</script>



</body>
</html>