<?php
date_default_timezone_set('Asia/Dhaka');
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type'])) {
    header('Location: index.php');
    exit();
}

// If admin, redirect to admin dashboard
if ($_SESSION['user_type'] == 'admin') {
    header('Location: admin_dashboard.php');
    exit();
}

// If employee, show attendance page
if ($_SESSION['user_type'] != 'employee') {
    header('Location: index.php');
    exit();
}




// Get user info from session
$username = $_SESSION['username'] ?? '';
$employee_id = $_SESSION['employee_id'] ?? '';
$user_id = $_SESSION['user_id'] ?? '';

// Initialize variables
$error_message = '';
$success_message = '';
$attendance_type = '';
$today_attendance = null;
$has_submitted_today = false;

// Check if user has already submitted attendance today
require_once 'connection.php';
$today_date = date('Y-m-d');

$check_query = $conn->prepare("SELECT * FROM attendance WHERE employee_id = ? AND attendance_date = ?");
$check_query->bind_param("ss", $employee_id, $today_date);
$check_query->execute();
$result = $check_query->get_result();

if ($result->num_rows > 0) {
    $has_submitted_today = true;
    $today_attendance = $result->fetch_assoc();
}


//photo
$emp_photo = 'uploads/emp/default_employee.jpg';

$photo_stmt = $conn->prepare("SELECT photo FROM employees WHERE employee_id = ?");
$photo_stmt->bind_param("s", $employee_id);
$photo_stmt->execute();
$photo_result = $photo_stmt->get_result();

if ($photo_row = $photo_result->fetch_assoc()) {
    if (!empty($photo_row['photo']) && file_exists($photo_row['photo'])) {
        $emp_photo = $photo_row['photo'];
    }
}
$photo_stmt->close();



// Add this check before processing manual attendance
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $attendance_type = $_POST['attendance_type'] ?? '';
    
    // First, check if employee has ANY attendance today
    $check_any_attendance = $conn->prepare("SELECT * FROM attendance 
                                           WHERE employee_id = ? AND attendance_date = ? 
                                           AND record_type != 'departure'");
    $check_any_attendance->bind_param("ss", $employee_id, $today_date);
    $check_any_attendance->execute();
    $any_attendance_result = $check_any_attendance->get_result();
    
    if ($any_attendance_result->num_rows > 0) {
        $has_submitted_today = true;
        $today_attendance = $any_attendance_result->fetch_assoc();
        $check_any_attendance->close();
        
        $error_message = "You have already submitted attendance for today!";
        // Skip further processing
    } else {
        $check_any_attendance->close();
        
        // Continue with your existing code for manual submission
        if ($attendance_type == 'auto') {
            // ... auto redirect
        } elseif ($attendance_type == 'manual') {
            // ... manual processing
        }
    }
}




// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $attendance_type = $_POST['attendance_type'] ?? '';
    
    if ($attendance_type == 'auto') {
        // Redirect to auto attendance page
        header('Location: auto-attendance.php');
        exit();
    } elseif ($attendance_type == 'manual') {
        // Check if already submitted today
        if ($has_submitted_today) {
            $error_message = "You have already submitted attendance for today!";
        } else {
            $reason = trim($_POST['reason'] ?? '');
            $photo_data = $_POST['photo_data'] ?? '';
            $photo_file = $_FILES['photo_upload'] ?? null;
            
            if (empty($reason)) {
                $error_message = "Please provide a reason for manual attendance!";
            } else {
                // Handle photo upload
                $photo_path = '';
                
                // Check for file upload
                if ($photo_file && $photo_file['error'] == UPLOAD_ERR_OK) {
                    $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/jpg'];
                    $file_type = $photo_file['type'];
                    
                    if (in_array($file_type, $allowed_types)) {
                        $upload_dir = 'uploads/attendance/';
                        if (!file_exists($upload_dir)) {
                            mkdir($upload_dir, 0777, true);
                        }
                        
                        $file_ext = pathinfo($photo_file['name'], PATHINFO_EXTENSION);
                        $file_name = 'attendance_' . $employee_id . '_' . date('Ymd_His') . '.' . $file_ext;
                        $photo_path = $upload_dir . $file_name;
                        
                        if (move_uploaded_file($photo_file['tmp_name'], $photo_path)) {
                            // Success
                        } else {
                            $photo_path = '';
                        }
                    }
                }
                
                if (empty($photo_path)) {
                    $error_message = "Please take a photo for verification!";
                } else {
                    $bd_now = new DateTime('now', new DateTimeZone('Asia/Dhaka'));
$current_time = $bd_now->format('H:i:s');
$current_date = $bd_now->format('Y-m-d');
                    
                    $stmt = $conn->prepare("INSERT INTO attendance (employee_id, user_id, attendance_date, attendance_time, attendance_type, reason, photo_path, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'present')");
                    $stmt->bind_param("sisssss", $employee_id, $user_id, $current_date, $current_time, $attendance_type, $reason, $photo_path);
                    
                    if ($stmt->execute()) {
                        $success_message = "Attendance submitted successfully!";
                        $has_submitted_today = true;
                        
                        // Get the newly submitted attendance
                        $check_query->execute();
                        $result = $check_query->get_result();
                        $today_attendance = $result->fetch_assoc();
                        
                        // Clear form
                        $reason = '';
                    } else {
                        $error_message = "Failed to submit attendance. Please try again!";
                    }
                    
                    $stmt->close();
                }
            }
        }
    }
}
$check_query->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Give Attendance - Wall Touch</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            font-family: 'Poppins', sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #e4e8f0 100%);
            min-height: 100vh;
        }
        
        .attendance-container {
            background: white;
            border-radius: 24px;
            box-shadow: 0 20px 60px rgba(139, 92, 246, 0.15);
            border: 1px solid rgba(139, 92, 246, 0.1);
            animation: slideUp 0.8s ease-out;
        }
        
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(40px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .type-btn {
            transition: all 0.3s ease;
            border: 3px solid transparent;
            transform-style: preserve-3d;
        }
        
        .type-btn:hover {
            transform: translateY(-5px) rotateX(5deg);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.1);
        }
        
        .type-btn.active {
            border-color: #8B5CF6;
            transform: translateY(-5px) rotateX(5deg);
            box-shadow: 0 15px 40px rgba(139, 92, 246, 0.2);
        }
        
        .type-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none !important;
        }
        
        .type-btn:disabled:hover {
            transform: none !important;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }
        
        .auto-btn {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            color: white;
        }
        
        .manual-btn {
            background: linear-gradient(135deg, #8B5CF6 0%, #7C3AED 100%);
            color: white;
        }
        
        .input-field {
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            transition: all 0.3s ease;
        }
        
        .input-field:focus {
            border-color: #8B5CF6;
            box-shadow: 0 0 0 4px rgba(139, 92, 246, 0.1);
            transform: translateY(-2px);
        }
        
        .submit-btn {
            background: linear-gradient(135deg, #1f2937 0%, #374151 100%);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }
        
        .submit-btn:hover:not(:disabled) {
            transform: translateY(-3px);
            box-shadow: 0 15px 40px rgba(31, 41, 55, 0.4);
        }
        
        .submit-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none !important;
        }
        
        .user-info-card {
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.1), rgba(139, 92, 246, 0.05));
            border: 2px solid rgba(139, 92, 246, 0.2);
            border-radius: 16px;
            animation: slideInRight 0.6s ease-out;
        }
        
        @keyframes slideInRight {
            from {
                opacity: 0;
                transform: translateX(30px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }
        
        .success-message {
            animation: slideInRight 0.6s cubic-bezier(0.4, 0, 0.2, 1);
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
        }
        
        .error-message {
            animation: shake 0.5s cubic-bezier(0.4, 0, 0.2, 1);
            background: linear-gradient(135deg, #ef4444 0%, #f87171 100%);
        }
        
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
            20%, 40%, 60%, 80% { transform: translateX(5px); }
        }
        
        .already-submitted-card {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.1), rgba(245, 158, 11, 0.05));
            border: 2px solid rgba(245, 158, 11, 0.2);
            border-radius: 16px;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0%, 100% {
                opacity: 1;
            }
            50% {
                opacity: 0.9;
            }
        }
        
        .photo-container {
            border: 3px dashed #d1d5db;
            border-radius: 16px;
            transition: all 0.3s ease;
        }
        
        .photo-container:hover {
            border-color: #8B5CF6;
            background: rgba(139, 92, 246, 0.05);
        }
        
        .capture-btn {
            background: linear-gradient(135deg, #8B5CF6 0%, #7C3AED 100%);
            box-shadow: 0 10px 25px rgba(139, 92, 246, 0.3);
            transition: all 0.3s ease;
        }
        
        .capture-btn:hover {
            transform: scale(1.1);
            box-shadow: 0 15px 35px rgba(139, 92, 246, 0.4);
        }
        
        .photo-preview {
            border: 3px solid #e5e7eb;
            border-radius: 12px;
            transition: all 0.3s ease;
        }
        
        .photo-preview.captured {
            border-color: #10b981;
            box-shadow: 0 5px 20px rgba(16, 185, 129, 0.2);
        }
    </style>
</head>
<body class="min-h-screen">
    <div class="container mx-auto px-4 py-8">
        <!-- Header -->
<!-- Header -->
<div class="bg-white rounded-2xl shadow-xl p-6 mb-8 border-2 border-purple-100 animate-slide-up">
    <div class="flex flex-col md:flex-row items-center justify-between gap-6">

        <!-- Back Button -->
        <a href="Dashboard/dashboard.php"
           class="w-12 h-12 bg-gradient-to-r from-purple-600 to-purple-700
                  text-white rounded-xl flex items-center justify-center
                  shadow-lg hover:shadow-xl hover:-translate-x-1
                  transition-all duration-300">
            <i class="fas fa-arrow-left"></i>
        </a>

        <!-- Title -->
        <div class="text-center flex-1">
            <h1 class="text-3xl md:text-4xl font-bold
                       bg-gradient-to-r from-purple-600 to-purple-800
                       bg-clip-text text-transparent">
                Give Attendance
            </h1>
            <p class="text-gray-600 mt-2">
                Mark your attendance using auto or manual method
            </p>
        </div>

        <!-- User + Photo + Logout -->
        <div class="flex items-center gap-4">

            <!-- Name & ID -->
            <div class="text-right hidden sm:block">
                <div class="font-semibold text-gray-800">
                    <?php echo htmlspecialchars($employee['full_name']); ?>
                </div>
                <div class="text-sm text-gray-500">
                    <?php echo htmlspecialchars($employee['employee_id']); ?>
                </div>
            </div>


            <!-- Logout -->
            <a href="../max/logout.php"
               title="Logout"
               class="w-10 h-10 sm:w-11 sm:h-11
                      rounded-full flex items-center justify-center
                      bg-purple-300 text-white-600
                      border border-red-200
                      hover:bg-red-600 hover:text-white
                      hover:shadow-lg
                      transition-all duration-300">
                <i class="fas fa-sign-out-alt"></i>
            </a>

        </div>
    </div>
</div>



        <!-- Messages -->
        <?php if ($success_message): ?>
            <div class="max-w-2xl mx-auto mb-8 success-message rounded-xl p-6 text-white shadow-xl">
                <div class="flex items-center">
                    <div class="flex-shrink-0 mr-4">
                        <i class="fas fa-check-circle text-3xl"></i>
                    </div>
                    <div>
                        <h3 class="font-bold text-lg">Success!</h3>
                        <p class="mt-1"><?php echo $success_message; ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        
        <?php if ($error_message): ?>
            <div class="max-w-2xl mx-auto mb-8 error-message rounded-xl p-6 text-white shadow-xl">
                <div class="flex items-center">
                    <div class="flex-shrink-0 mr-4">
                        <i class="fas fa-exclamation-circle text-3xl"></i>
                    </div>
                    <div>
                        <h3 class="font-bold text-lg">Error</h3>
                        <p class="mt-1"><?php echo $error_message; ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Attendance Container -->
        <div class="attendance-container max-w-4xl mx-auto p-8">
            <!-- User Information -->
            <div class="user-info-card p-6 mb-8">
               <div class="user-info-card p-6 mb-8 flex flex-col sm:flex-row items-center gap-6">
    
    <!-- Employee Photo -->
    <div class="flex-shrink-0">
        <img src="<?php echo htmlspecialchars($emp_photo); ?>"
             alt="Employee Photo"
             class="w-20 h-20 sm:w-24 sm:h-24 rounded-full object-cover border-4 border-purple-500 shadow-lg">
    </div>

    <!-- Employee Info -->
    <div class="flex-1 w-full">
        <h3 class="text-xl font-bold text-gray-800 mb-2">Employee Information</h3>

        <div class="flex flex-wrap gap-4">
            <div class="flex items-center">
                <i class="fas fa-user text-purple-600 mr-2"></i>
                <span class="text-gray-700"><?php echo htmlspecialchars($username); ?></span>
            </div>

            <div class="flex items-center">
                <i class="fas fa-id-card text-purple-600 mr-2"></i>
                <span class="text-gray-700">ID: <?php echo htmlspecialchars($employee_id); ?></span>
            </div>

            <div class="flex items-center">
                <i class="fas fa-calendar-day text-purple-600 mr-2"></i>
                <span class="text-gray-700">Date: <?php echo date('F j, Y'); ?></span>
            </div>

            <div class="flex items-center">
                <i class="fas fa-clock text-purple-600 mr-2"></i>
                <span class="text-gray-700">
                    Time: <span id="currentTime"><?php echo date('H:i:s'); ?></span>
                </span>
            </div>
        </div>
    </div>

    <!-- Status Badge -->
    <div class="mt-4 sm:mt-0">
        <div class="px-4 py-2 bg-gradient-to-r from-purple-500 to-purple-600 text-white rounded-lg font-semibold text-center">
            <?php echo $has_submitted_today ? 'Attendance Submitted' : 'Ready to Mark Attendance'; ?>
        </div>
    </div>
</div>

            </div>

            <!-- Already Submitted Today -->
            <?php if ($has_submitted_today && $today_attendance): ?>
                <div class="already-submitted-card p-6 mb-8">
                    <div class="flex items-start">
                        <div class="flex-shrink-0 mt-1">
                            <i class="fas fa-check-circle text-2xl text-yellow-600"></i>
                        </div>
                        <div class="ml-4">
                            <h3 class="text-xl font-bold text-gray-800 mb-3">Attendance Already Submitted Today</h3>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                                <div class="bg-white/50 p-4 rounded-lg">
                                    <p class="text-sm text-gray-600">Submission Time</p>
                                   <p class="font-bold text-gray-800">
    <?php
    if (!empty($today_attendance['attendance_time'])) {
        // Convert from UTC to Bangladesh time
        $db_time = new DateTime($today_attendance['attendance_time']);
        $db_time->setTimezone(new DateTimeZone('Asia/Dhaka'));
        
        // Debug output
        $hour24 = (int)$db_time->format('H');
        $time24 = $db_time->format('H:i');
        $time12 = $db_time->format('h:i A');
        
        // Show both formats for debugging
        echo $time12 . " (24h: " . $time24 . ")";
    } else {
        echo 'N/A';
    }
    ?>
</p>
                                </div>
                                <div class="bg-white/50 p-4 rounded-lg">
                                    <p class="text-sm text-gray-600">Attendance Type</p>
                                    <p class="font-bold text-gray-800 capitalize"><?php echo htmlspecialchars($today_attendance['attendance_type']); ?></p>
                                </div>
                                <div class="bg-white/50 p-4 rounded-lg">
                                    <p class="text-sm text-gray-600">Status</p>
                                    <p class="font-bold text-green-600 capitalize"><?php echo htmlspecialchars($today_attendance['status']); ?></p>
                                </div>
                            </div>
                            <?php if (!empty($today_attendance['reason'])): ?>
                                <div class="bg-white/50 p-4 rounded-lg mb-4">
                                    <p class="text-sm text-gray-600">Reason</p>
                                    <p class="text-gray-800"><?php echo htmlspecialchars($today_attendance['reason']); ?></p>
                                </div>
                            <?php endif; ?>
                            <p class="text-sm text-gray-600">
                                <i class="fas fa-info-circle mr-2"></i>
                                You can only submit attendance once per day. Come back tomorrow!
                            </p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!$has_submitted_today): ?>
            <form action="" method="POST" id="attendanceForm" enctype="multipart/form-data">
                <!-- Attendance Type Selection -->
                <div class="mb-12">
                    <h3 class="text-2xl font-bold text-gray-800 mb-6 text-center">Select Attendance Method</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                        <!-- Auto Attendance Button -->
                        <button type="button" class="type-btn auto-btn p-8 rounded-2xl text-center" data-type="auto">
                            <div class="flex flex-col items-center">
                                <div class="w-20 h-20 rounded-full bg-white/20 flex items-center justify-center mb-4">
                                    <i class="fas fa-robot text-4xl"></i>
                                </div>
                                <h4 class="text-2xl font-bold mb-3">Auto Attendance</h4>
                                <p class="text-white/90 mb-4">Quick biometric verification</p>
                            </div>
                        </button>
                        
                        <!-- Manual Attendance Button -->
                        <button type="button" class="type-btn manual-btn p-8 rounded-2xl text-center" data-type="manual">
                            <div class="flex flex-col items-center">
                                <div class="w-20 h-20 rounded-full bg-white/20 flex items-center justify-center mb-4">
                                    <i class="fas fa-user-edit text-4xl"></i>
                                </div>
                                <h4 class="text-2xl font-bold mb-3">Manual Attendance</h4>
                                <p class="text-white/90 mb-4">Submit with reason and photo</p>
                            </div>
                        </button>
                    </div>
                    <input type="hidden" name="attendance_type" id="attendance_type" value="">
                </div>

                <!-- Manual Attendance Form -->
                <div id="manualForm" class="hidden">
                    <div class="border-t border-gray-200 pt-8 mb-8">
                        <h3 class="text-2xl font-bold text-gray-800 mb-6">Manual Attendance Details</h3>
                        
                        <!-- Reason Input -->
                        <div class="mb-8">
                            <label class="block text-gray-700 text-sm font-medium mb-2">
                                <i class="fas fa-comment-dots mr-2"></i>Reason for Manual Attendance
                            </label>
                            <textarea id="reason" name="reason" class="input-field w-full p-4 min-h-[120px]" placeholder="Enter reason for manual attendance (e.g., Late arrival, System issue, etc.)..." required></textarea>
                        </div>
                        
                        <!-- Photo Section -->
                        <div class="mb-8">
                            <h4 class="text-lg font-semibold text-gray-800 mb-4">
                                <i class="fas fa-camera mr-2"></i>Photo Verification (Required)
                            </h4>
                            
                            <div class="photo-container p-6">
                                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
                                    <!-- Photo Preview -->
                                    <div class="lg:w-1/2">
                                        <div class="relative">
                                            <div id="photoPlaceholder" class="w-full h-64 rounded-lg bg-gradient-to-br from-gray-100 to-gray-200 flex flex-col items-center justify-center">
                                                <i class="fas fa-camera text-4xl text-gray-400 mb-4"></i>
                                                <p class="text-gray-600 font-medium">Photo Preview</p>
                                                <p class="text-gray-500 text-sm mt-1">Photo will appear here</p>
                                            </div>
                                            <img id="photoPreview" class="w-full h-64 object-cover rounded-lg hidden photo-preview">
                                        </div>
                                    </div>
                                    
                                    <!-- Camera Controls -->
                                    <div class="lg:w-1/2">
                                        <div class="space-y-4">
                                            <input type="file" id="photo_upload" name="photo_upload" accept="image/*" class="hidden" capture="environment">
                                            <button type="button" id="takePhotoBtn" class="capture-btn w-full px-6 py-4 rounded-xl text-white font-semibold text-lg flex items-center justify-center">
                                                <i class="fas fa-camera mr-3"></i>
                                                Take Photo
                                            </button>
                                            <p class="text-sm text-gray-600 text-center">
                                                <i class="fas fa-info-circle mr-1"></i>
                                                Photo will open in camera mode
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Summary -->
                        <div class="bg-gray-50 rounded-xl p-6 mb-8">
                            <h4 class="text-lg font-semibold text-gray-800 mb-4">Attendance Summary</h4>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div class="flex items-center">
                                    <i class="fas fa-user text-purple-600 mr-3"></i>
                                    <div>
                                        <p class="text-sm text-gray-500">Employee Name</p>
                                        <p class="font-medium"><?php echo htmlspecialchars($username); ?></p>
                                    </div>
                                </div>
                                <div class="flex items-center">
                                    <i class="fas fa-calendar text-purple-600 mr-3"></i>
                                    <div>
                                        <p class="text-sm text-gray-500">Date</p>
                                        <p class="font-medium"><?php echo date('F j, Y'); ?></p>
                                    </div>
                                </div>
                                <div class="flex items-center">
                                    <i class="fas fa-clock text-purple-600 mr-3"></i>
                                    <div>
                                        <p class="text-sm text-gray-500">Time</p>
                                        <p class="font-medium" id="submissionTime"><?php echo date('H:i:s'); ?></p>
                                    </div>
                                </div>
                                <div class="flex items-center">
                                    <i class="fas fa-info-circle text-purple-600 mr-3"></i>
                                    <div>
                                        <p class="text-sm text-gray-500">Type</p>
                                        <p class="font-medium">Manual</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Submit Button -->
                <div class="border-t border-gray-200 pt-8">
                    <button type="submit" id="submitBtn" class="submit-btn text-white px-8 py-4 rounded-xl font-semibold text-lg w-full disabled:opacity-50 disabled:cursor-not-allowed" disabled>
                        <span class="flex items-center justify-center">
                            <i class="fas fa-paper-plane mr-3"></i>
                            Submit Attendance
                            <i class="fas fa-arrow-right ml-3"></i>
                        </span>
                    </button>
                </div>
            </form>
            <?php endif; ?>
        </div>

        <!-- Instructions -->
        <div class="max-w-4xl mx-auto mt-8 p-6 bg-gradient-to-r from-purple-50 to-indigo-50 rounded-xl border border-purple-100">
            <div class="flex items-start">
                <div class="flex-shrink-0 mt-1">
                    <i class="fas fa-info-circle text-2xl text-purple-600"></i>
                </div>
                <div class="ml-4">
                    <h4 class="text-lg font-semibold text-gray-800 mb-2">Important Information</h4>
                    <ul class="text-gray-600 space-y-2">
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mr-2 mt-1"></i>
                            <span><strong>One submission per day:</strong> Each employee can submit attendance only once per day</span>
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mr-2 mt-1"></i>
                            <span><strong>Photo required:</strong> For manual attendance, a photo is mandatory for verification</span>
                        </li>
                        <li class="flex items-start">
                            <i class="fas fa-check-circle text-green-500 mr-2 mt-1"></i>
                            <span><strong>Time recorded:</strong> Your submission time will be automatically recorded</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <script>
        // DOM Elements
        const autoBtn = document.querySelector('[data-type="auto"]');
        const manualBtn = document.querySelector('[data-type="manual"]');
        const attendanceType = document.getElementById('attendance_type');
        const manualForm = document.getElementById('manualForm');
        const submitBtn = document.getElementById('submitBtn');
        
        const photoUpload = document.getElementById('photo_upload');
        const takePhotoBtn = document.getElementById('takePhotoBtn');
        const photoPreview = document.getElementById('photoPreview');
        const photoPlaceholder = document.getElementById('photoPlaceholder');
        const reasonInput = document.getElementById('reason');
        
        // Check if attendance already submitted
        const hasSubmittedToday = <?php echo $has_submitted_today ? 'true' : 'false'; ?>;
        
        // Update time
        function updateTime() {
            const now = new Date();
            const time = now.toLocaleTimeString('en-US', { hour12: false });
            document.getElementById('currentTime').textContent = time;
            document.getElementById('submissionTime').textContent = time;
        }
        setInterval(updateTime, 1000);
        

        



        
        // Disable form if already submitted
        if (hasSubmittedToday) {
            autoBtn.disabled = true;
            manualBtn.disabled = true;
            autoBtn.innerHTML = `
                <div class="flex flex-col items-center">
                    <div class="w-20 h-20 rounded-full bg-white/20 flex items-center justify-center mb-4">
                        <i class="fas fa-check text-4xl"></i>
                    </div>
                    <h4 class="text-2xl font-bold mb-3">Already Submitted</h4>
                    <p class="text-white/90 mb-4">Attendance marked for today</p>
                </div>
            `;
            manualBtn.innerHTML = `
                <div class="flex flex-col items-center">
                    <div class="w-20 h-20 rounded-full bg-white/20 flex items-center justify-center mb-4">
                        <i class="fas fa-check text-4xl"></i>
                    </div>
                    <h4 class="text-2xl font-bold mb-3">Already Submitted</h4>
                    <p class="text-white/90 mb-4">Attendance marked for today</p>
                </div>
            `;
        } else {
            // Attendance Type Selection
            function selectAttendanceType(type) {
                // Remove active class from all buttons
                document.querySelectorAll('.type-btn').forEach(btn => {
                    btn.classList.remove('active');
                });
                
                // Add active class to selected button
                if (type === 'auto') {
    autoBtn.classList.add('active');
    manualBtn.classList.remove('active');
    manualForm.classList.add('hidden');

    submitBtn.disabled = false;
    submitBtn.innerHTML = `
        <span class="flex items-center justify-center">
            <i class="fas fa-robot mr-3"></i>
            Proceed to Auto Attendance
            <i class="fas fa-arrow-right ml-3"></i>
        </span>
    `;

    // ✅ Redirect on click
    submitBtn.onclick = function () {
        window.location.href = "Dashboard/dashboard.php";
    };
}
 else {
                    manualBtn.classList.add('active');
                    autoBtn.classList.remove('active');
                    manualForm.classList.remove('hidden');
                    checkFormCompletion();
                    submitBtn.innerHTML = `
                        <span class="flex items-center justify-center">
                            <i class="fas fa-user-edit mr-3"></i>
                            Submit Manual Attendance
                            <i class="fas fa-arrow-right ml-3"></i>
                        </span>
                    `;
                }
                
                attendanceType.value = type;
            }
            
            // Initialize with manual selected
            selectAttendanceType('manual');
            
            // Event Listeners for type buttons
            autoBtn.addEventListener('click', () => selectAttendanceType('auto'));
            manualBtn.addEventListener('click', () => selectAttendanceType('manual'));
        }
        
        // Take Photo Button
        takePhotoBtn.addEventListener('click', () => {
            photoUpload.click();
        });
        
        // Handle photo selection
        photoUpload.addEventListener('change', function(e) {
            if (this.files && this.files[0]) {
                const file = this.files[0];
                
                // Check file size (max 2MB)
                if (file.size > 2 * 1024 * 1024 * 1024 ) {
                    alert('Photo size must be less than 2MB');
                    this.value = '';
                    return;
                }
                
                // Check file type
                const validTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/jpg'];
                if (!validTypes.includes(file.type)) {
                    alert('Please upload a valid image file (JPG, PNG, GIF)');
                    this.value = '';
                    return;
                }
                
                // Preview image
                const reader = new FileReader();
                reader.onload = function(e) {
                    photoPreview.src = e.target.result;
                    photoPreview.classList.remove('hidden');
                    photoPreview.classList.add('captured');
                    photoPlaceholder.classList.add('hidden');
                    
                    // Update button
                    takePhotoBtn.innerHTML = `
                        <i class="fas fa-redo mr-3"></i>
                        Retake Photo
                    `;
                    takePhotoBtn.style.background = 'linear-gradient(135deg, #f59e0b 0%, #d97706 100%)';
                    
                    checkFormCompletion();
                };
                reader.readAsDataURL(file);
            }
        });
        
        // Check if form is complete
        function checkFormCompletion() {
            if (attendanceType.value !== 'manual') {
                submitBtn.disabled = false;
                return;
            }
            
            const reason = reasonInput.value.trim();
            const hasPhoto = photoUpload.files.length > 0;
            
            if (reason && hasPhoto) {
                submitBtn.disabled = false;
            } else {
                submitBtn.disabled = true;
            }
        }
        
        // Event Listeners
        reasonInput.addEventListener('input', checkFormCompletion);
        
        // Form submission
        document.getElementById('attendanceForm')?.addEventListener('submit', function(e) {
            if (attendanceType.value === 'manual') {
                const reason = reasonInput.value.trim();
                const hasPhoto = photoUpload.files.length > 0;
                
                if (!reason || !hasPhoto) {
                    e.preventDefault();
                    alert('Please provide both reason and photo for manual attendance!');
                }
            }
        });
        
        // Add animation to buttons
        document.querySelectorAll('button').forEach(button => {
            if (!button.disabled) {
                button.addEventListener('mouseenter', function() {
                    if (!this.disabled && !this.classList.contains('submit-btn')) {
                        this.style.transform = 'translateY(-3px)';
                    }
                });
                
                button.addEventListener('mouseleave', function() {
                    if (!this.disabled && !this.classList.contains('submit-btn')) {
                        this.style.transform = 'translateY(0)';
                    }
                });
            }
        });
        
        // Add ripple effect to buttons
        document.querySelectorAll('button').forEach(button => {
            button.addEventListener('click', function(e) {
                if (this.disabled) return;
                
                const ripple = document.createElement('span');
                const rect = this.getBoundingClientRect();
                const size = Math.max(rect.width, rect.height);
                const x = e.clientX - rect.left - size / 2;
                const y = e.clientY - rect.top - size / 2;
                
                ripple.style.cssText = `
                    position: absolute;
                    border-radius: 50%;
                    background: rgba(255, 255, 255, 0.6);
                    transform: scale(0);
                    animation: ripple-animation 0.6s linear;
                    width: ${size}px;
                    height: ${size}px;
                    top: ${y}px;
                    left: ${x}px;
                    pointer-events: none;
                `;
                
                this.appendChild(ripple);
                
                setTimeout(() => {
                    ripple.remove();
                }, 600);
            });
        });
        
        // Add CSS for ripple animation
        const style = document.createElement('style');
        style.textContent = `
            @keyframes ripple-animation {
                to {
                    transform: scale(4);
                    opacity: 0;
                }
            }
            button {
                position: relative;
                overflow: hidden;
            }
        `;
        document.head.appendChild(style);


        
    </script>
</body>
</html>