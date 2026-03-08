<?php
session_start();
// Check if admin is logged in
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../index.php');
    exit();
}
// Include connection
require_once '../connection.php';

// ✅ Helper function: Compute working days in a month (global config + holidays)
function getWorkingDaysThisMonth($conn, $year = null, $month = null) {
    if (!$year) $year = date('Y');
    if (!$month) $month = date('m');

    // Get global office config (only one row)
    $res = $conn->query("SELECT working_days FROM office_hours LIMIT 1");
    if (!$res || $res->num_rows === 0) return 0;
    $row = $res->fetch_assoc();
    $working_days = explode(',', $row['working_days']); // e.g. ['Saturday','Sunday',...]

    // Map names to weekday numbers (Mon=1 … Sun=7 — PHP date('N') standard)
    $dayToNum = [
        'Monday' => 1, 'Tuesday' => 2, 'Wednesday' => 3, 'Thursday' => 4,
        'Friday' => 5, 'Saturday' => 6, 'Sunday' => 7
    ];
    $working_nums = array_map(fn($d) => $dayToNum[trim($d)] ?? 0, $working_days);
    $working_nums = array_filter($working_nums); // remove invalid

    // Get holidays in this month
    $stmt = $conn->prepare("SELECT holiday_date FROM holidays WHERE YEAR(holiday_date) = ? AND MONTH(holiday_date) = ?");
    $stmt->bind_param("ii", $year, $month);
    $stmt->execute();
    $holiday_result = $stmt->get_result();
    $holiday_dates = [];
    while ($h = $holiday_result->fetch_assoc()) {
        $holiday_dates[] = date('Y-m-d', strtotime($h['holiday_date']));
    }

    $days_in_month = cal_days_in_month(CAL_GREGORIAN, $month, $year);
    $working_count = 0;

    for ($d = 1; $d <= $days_in_month; $d++) {
        $date_str = sprintf("%04d-%02d-%02d", $year, $month, $d);
        $weekday = date('N', strtotime($date_str)); // 1=Mon … 7=Sun
        $is_holiday = in_array($date_str, $holiday_dates);
        $is_working = in_array($weekday, $working_nums);

        if ($is_working && !$is_holiday) {
            $working_count++;
        }
    }

    return $working_count;
}

// Handle form submissions
$success_message = '';
$error_message = '';

// ✅ SET GLOBAL OFFICE HOURS (only one row — no monthly, no is_default)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['set_default_hours'])) {
    $start_time = $_POST['start_time'];
    $end_time = $_POST['end_time'];
    $lunch_start = $_POST['lunch_start'] ?? '';
    $lunch_end = $_POST['lunch_end'] ?? '';
    $working_days = isset($_POST['working_days']) ? implode(',', $_POST['working_days']) : '';

    // Check if any row exists
    $count = $conn->query("SELECT COUNT(*) as c FROM office_hours")->fetch_assoc()['c'];

    if ($count == 0) {
        // Insert first config
        $sql = "INSERT INTO office_hours (start_time, end_time, lunch_start, lunch_end, working_days, created_at) 
                VALUES (?, ?, ?, ?, ?, NOW())";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssss", $start_time, $end_time, $lunch_start, $lunch_end, $working_days);
    } else {
        // Update the only row
        $sql = "UPDATE office_hours SET 
                start_time = ?, 
                end_time = ?, 
                lunch_start = ?, 
                lunch_end = ?, 
                working_days = ?,
                updated_at = NOW()
                LIMIT 1";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssss", $start_time, $end_time, $lunch_start, $lunch_end, $working_days);
    }

    if ($stmt->execute()) {
        $success_message = "Office schedule updated successfully!";
    } else {
        $error_message = "Failed to update office schedule: " . $stmt->error;
    }
    $stmt->close();
}

// 2. ADD HOLIDAY
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_holiday'])) {
    $holiday_name = trim($_POST['holiday_name']);
    $holiday_date = $_POST['holiday_date'];
    $holiday_type = $_POST['holiday_type'];
    $description = trim($_POST['description']);
    $sql = "INSERT INTO holidays (holiday_name, holiday_date, holiday_type, description, created_at) 
            VALUES (?, ?, ?, ?, NOW())";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssss", $holiday_name, $holiday_date, $holiday_type, $description);
    if ($stmt->execute()) {
        $success_message = "Holiday added successfully!";
    } else {
        $error_message = "Failed to add holiday: " . $stmt->error;
    }
    $stmt->close();
}

// 3. DELETE HOLIDAY
if (isset($_GET['delete_holiday'])) {
    $holiday_id = $_GET['delete_holiday'];
    $sql = "DELETE FROM holidays WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $holiday_id);
    if ($stmt->execute()) {
        $success_message = "Holiday deleted successfully!";
    } else {
        $error_message = "Failed to delete holiday.";
    }
    $stmt->close();
}

// ✅ Get global office config (only one row)
$default_hours = null;
$sql = "SELECT * FROM office_hours LIMIT 1";
$result = $conn->query($sql);
if ($result && $result->num_rows > 0) {
    $default_hours = $result->fetch_assoc();
}

// Get all holidays
$sql = "SELECT * FROM holidays ORDER BY holiday_date";
$all_holidays_result = $conn->query($sql);
$all_holidays = [];
if ($all_holidays_result) {
    while ($row = $all_holidays_result->fetch_assoc()) {
        $all_holidays[] = $row;
    }
}

// Get upcoming holidays
$upcoming_holidays = [];
$sql = "SELECT * FROM holidays WHERE holiday_date >= CURDATE() ORDER BY holiday_date LIMIT 10";
$result = $conn->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $upcoming_holidays[] = $row;
    }
}

// ✅ Compute working days for current month (Dec 2025 = 25 expected)
$current_year = date('Y');
$current_month = date('n'); // numeric month
$working_days_this_month = getWorkingDaysThisMonth($conn, $current_year, $current_month);

// Get working days for display
$default_working_days = isset($default_hours['working_days']) ? explode(',', $default_hours['working_days']) : ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];


?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Office Management - Wall Touch</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#8b5cf6',
                        'primary-light': '#a78bfa',
                        secondary: '#10b981',
                        'secondary-light': '#34d399',
                        warning: '#f59e0b',
                        'warning-light': '#fbbf24',
                        danger: '#ef4444',
                        'danger-light': '#f87171',
                        info: '#3b82f6',
                        'info-light': '#60a5fa'
                    },
                    animation: {
                        'slide-up': 'slideUp 0.5s ease-out',
                        'slide-in-right': 'slideInRight 0.6s ease-out',
                        'pulse-ring': 'pulse 2s infinite',
                        'float': 'float 20s infinite linear',
                        'bounce-slow': 'bounce 2s infinite'
                    },
                    keyframes: {
                        slideUp: {
                            '0%': { opacity: '0', transform: 'translateY(20px)' },
                            '100%': { opacity: '1', transform: 'translateY(0)' }
                        },
                        slideInRight: {
                            '0%': { opacity: '0', transform: 'translateX(20px)' },
                            '100%': { opacity: '1', transform: 'translateX(0)' }
                        },
                        float: {
                            '0%, 100%': { transform: 'translateY(0) rotate(0deg)' },
                            '25%': { transform: 'translateY(-10px) rotate(90deg)' },
                            '50%': { transform: 'translateY(0) rotate(180deg)' },
                            '75%': { transform: 'translateY(10px) rotate(270deg)' }
                        }
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            font-family: 'Poppins', sans-serif;
        }
        .gradient-bg {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .gradient-bg-secondary {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
        }
        .gradient-bg-warning {
            background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%);
        }
        .gradient-bg-danger {
            background: linear-gradient(135deg, #ef4444 0%, #f87171 100%);
        }
        .gradient-bg-info {
            background: linear-gradient(135deg, #3b82f6 0%, #60a5fa 100%);
        }
        .time-input {
            background: rgba(255, 255, 255, 0.1);
            border: 2px solid rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(10px);
        }
        .holiday-card {
            transition: all 0.3s ease;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.1), rgba(255, 255, 255, 0.05));
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        .holiday-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        .day-checkbox:checked + .day-label {
            background: linear-gradient(135deg, #8b5cf6 0%, #a78bfa 100%);
            color: white;
            border-color: #8b5cf6;
        }
        .tab-button {
            transition: all 0.3s ease;
        }
        .tab-button.active {
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.1), rgba(167, 139, 250, 0.1));
            border-color: #8b5cf6;
            color: #8b5cf6;
        }
        .calendar-day {
            transition: all 0.3s ease;
        }
        .calendar-day.holiday {
            background: linear-gradient(135deg, rgba(239, 68, 68, 0.1), rgba(252, 165, 165, 0.1));
            border-color: #ef4444;
        }
        .calendar-day.weekend {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.1), rgba(251, 191, 36, 0.1));
            border-color: #f59e0b;
        }
        .calendar-day.working {
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), rgba(52, 211, 153, 0.1));
            border-color: #10b981;
        }
        .calendar-day.non-working {
            background: linear-gradient(135deg, rgba(107, 114, 128, 0.1), rgba(156, 163, 175, 0.1));
            border-color: #6b7280;
        }
    </style>
</head>
<body class="min-h-screen bg-gradient-to-br from-gray-50 to-gray-100">
    <!-- Animated Background -->
    <div class="fixed inset-0 -z-10 overflow-hidden">
        <div class="absolute w-32 h-32 top-20 left-10 bg-gradient-to-br from-purple-100 to-purple-50 rounded-full animate-float"></div>
        <div class="absolute w-24 h-24 top-40 right-20 bg-gradient-to-br from-green-100 to-green-50 rounded-full animate-float" style="animation-delay: -2s;"></div>
        <div class="absolute w-40 h-40 bottom-20 left-20 bg-gradient-to-br from-blue-100 to-blue-50 rounded-full animate-float" style="animation-delay: -4s;"></div>
        <div class="absolute w-28 h-28 bottom-40 right-10 bg-gradient-to-br from-yellow-100 to-yellow-50 rounded-full animate-float" style="animation-delay: -6s;"></div>
    </div>
    <!-- Loading Spinner -->
    <div id="loadingSpinner" class="hidden fixed inset-0 bg-white bg-opacity-80 z-50 flex items-center justify-center">
        <div class="w-12 h-12 border-4 border-gray-200 border-t-primary rounded-full animate-spin"></div>
    </div>
    <!-- Main Container -->
    <div class="container mx-auto px-4 py-6 max-w-7xl">
        <!-- Header -->
        <div class="bg-white rounded-2xl shadow-xl p-6 mb-8 border-2 border-purple-100 animate-slide-up">
            <div class="flex flex-col md:flex-row items-center justify-between gap-6">
                <a href="dashboard.php" 
                   class="w-12 h-12 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl flex items-center justify-center shadow-lg hover:shadow-xl hover:-translate-x-1 transition-all duration-300">
                    <i class="fas fa-arrow-left"></i>
                </a>
                <div class="text-center flex-1">
                    <h1 class="text-3xl md:text-4xl font-bold bg-gradient-to-r from-primary to-purple-700 bg-clip-text text-transparent">
                        Office Management
                    </h1>
                    <p class="text-gray-600 mt-2">Manage office hours, holidays, and working days</p>
                </div>
                <div class="flex items-center gap-4">
                    <span class="px-4 py-2 bg-gradient-to-r from-green-100 to-green-50 text-green-700 rounded-lg font-semibold border border-green-200">
                        <i class="fas fa-calendar-day mr-2"></i>
                        <?php echo date('F d, Y'); ?>
                    </span>
                    <span class="px-4 py-2 bg-gradient-to-r from-blue-100 to-blue-50 text-blue-700 rounded-lg font-semibold border border-blue-200">
                        <i class="fas fa-business-time mr-2"></i>
                        <?php echo $working_days_this_month; ?> working days this month
                    </span>
                </div>
            </div>
        </div>
        <!-- Messages -->
        <?php if ($success_message): ?>
            <div class="mb-8 rounded-xl p-5 text-white shadow-xl animate-slide-in-right" style="background: linear-gradient(135deg, #10b981 0%, #34d399 100%);">
                <div class="flex items-center">
                    <div class="flex-shrink-0 mr-4">
                        <i class="fas fa-check-circle text-2xl"></i>
                    </div>
                    <div>
                        <h3 class="font-bold text-lg">Success!</h3>
                        <p class="mt-1"><?php echo $success_message; ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="mb-8 rounded-xl p-5 text-white shadow-xl animate-slide-in-right" style="background: linear-gradient(135deg, #ef4444 0%, #f87171 100%);">
                <div class="flex items-center">
                    <div class="flex-shrink-0 mr-4">
                        <i class="fas fa-exclamation-circle text-2xl"></i>
                    </div>
                    <div>
                        <h3 class="font-bold text-lg">Error</h3>
                        <p class="mt-1"><?php echo $error_message; ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        <!-- Tabs Navigation -->
        <div class="flex flex-wrap gap-2 mb-8">
            <button onclick="switchTab('default')" id="tabDefault" 
                    class="tab-button px-6 py-3 rounded-xl border-2 border-gray-200 font-semibold text-gray-700 hover:border-primary hover:text-primary transition-all duration-300 active">
                <i class="fas fa-cog mr-2"></i>
                Office Schedule
            </button>
            <button onclick="switchTab('holidays')" id="tabHolidays" 
                    class="tab-button px-6 py-3 rounded-xl border-2 border-gray-200 font-semibold text-gray-700 hover:border-primary hover:text-primary transition-all duration-300">
                <i class="fas fa-umbrella-beach mr-2"></i>
                Holidays
            </button>
            <button onclick="switchTab('calendar')" id="tabCalendar" 
                    class="tab-button px-6 py-3 rounded-xl border-2 border-gray-200 font-semibold text-gray-700 hover:border-primary hover:text-primary transition-all duration-300">
                <i class="fas fa-calendar mr-2"></i>
                Calendar View
            </button>
        </div>
        <!-- Tab Content -->
        <div class="space-y-8">
            <!-- Office Schedule Tab -->
            <div id="tabContentDefault" class="tab-content">
                <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-purple-100 animate-slide-up">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-xl font-bold text-gray-800">
                            <i class="fas fa-clock text-primary mr-2"></i>
                            Office Schedule
                        </h3>
                        <span class="px-3 py-1 bg-gradient-to-r from-primary/10 to-purple-100 text-primary rounded-lg text-sm font-semibold">
                            Global settings for all months
                        </span>
                    </div>
                    <form method="POST" action="" class="space-y-6" id="defaultHoursForm">
                        <!-- Working Hours -->
                        <div class="bg-gradient-to-r from-blue-50 to-blue-100 rounded-xl p-6 border border-blue-200">
                            <h4 class="text-lg font-semibold text-blue-700 mb-4 flex items-center">
                                <i class="fas fa-business-time mr-2"></i>
                                Working Hours
                            </h4>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        <i class="fas fa-sign-in-alt text-green-500 mr-2"></i>
                                        Office Start Time *
                                    </label>
                                    <input type="time" name="start_time" 
                                           value="<?php echo isset($default_hours['start_time']) ? substr($default_hours['start_time'], 0, 5) : '10:00'; ?>" 
                                           class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300" required>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        <i class="fas fa-sign-out-alt text-red-500 mr-2"></i>
                                        Office End Time *
                                    </label>
                                    <input type="time" name="end_time" 
                                           value="<?php echo isset($default_hours['end_time']) ? substr($default_hours['end_time'], 0, 5) : '20:00'; ?>" 
                                           class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300" required>
                                </div>
                            </div>
                            <div class="mt-6">
                                <h5 class="text-md font-semibold text-gray-700 mb-3 flex items-center">
                                    <i class="fas fa-utensils text-yellow-500 mr-2"></i>
                                    Lunch Break (Optional)
                                </h5>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Lunch Start</label>
                                        <input type="time" name="lunch_start" 
                                               value="<?php echo isset($default_hours['lunch_start']) ? substr($default_hours['lunch_start'], 0, 5) : '14:00'; ?>" 
                                               class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Lunch End</label>
                                        <input type="time" name="lunch_end" 
                                               value="<?php echo isset($default_hours['lunch_end']) ? substr($default_hours['lunch_end'], 0, 5) : '15:00'; ?>" 
                                               class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- Working Days -->
                        <div class="bg-gradient-to-r from-green-50 to-green-100 rounded-xl p-6 border border-green-200">
                            <h4 class="text-lg font-semibold text-green-700 mb-4 flex items-center">
                                <i class="fas fa-calendar-check mr-2"></i>
                                Working Days
                            </h4>
                            <p class="text-sm text-gray-600 mb-4">Select which days are working days:</p>
                            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-7 gap-3">
                                <?php 
                                $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                                ?>
                                <?php foreach ($days as $day): ?>
                                <div>
                                    <input type="checkbox" id="day_<?php echo strtolower($day); ?>" 
                                           name="working_days[]" value="<?php echo $day; ?>" 
                                           class="hidden day-checkbox"
                                           <?php echo in_array($day, $default_working_days) ? 'checked' : ''; ?>>
                                    <label for="day_<?php echo strtolower($day); ?>" 
                                           class="day-label block w-full py-3 text-center border-2 border-gray-200 rounded-lg cursor-pointer hover:border-primary hover:bg-primary/5 transition-all duration-300 font-medium">
                                        <?php echo substr($day, 0, 3); ?>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="mt-4 text-sm text-gray-500">
                                <i class="fas fa-info-circle mr-2"></i>
                                Unselected days will be considered as non-working days
                            </div>
                        </div>
                        <!-- Submit Button -->
                        <div class="text-center pt-6 border-t border-gray-200">
                            <button type="submit" name="set_default_hours" 
                                    class="px-8 py-3 bg-gradient-to-r from-primary to-purple-700 text-white font-bold rounded-xl hover:shadow-xl hover:-translate-y-1 transition-all duration-300 shadow-lg">
                                <i class="fas fa-save mr-2"></i>
                                Save Schedule
                            </button>
                        </div>
                    </form>
                </div>
                <!-- Current Settings Display -->
                <?php if ($default_hours): ?>
                <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-green-100 animate-slide-up" style="animation-delay: 0.2s;">
                    <h4 class="text-lg font-bold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-check-circle text-green-500 mr-2"></i>
                        Current Office Schedule
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="bg-gradient-to-r from-green-50 to-green-100 rounded-xl p-5 border border-green-200">
                            <div class="flex items-center justify-between mb-4">
                                <h5 class="font-semibold text-green-700">Working Hours</h5>
                                <span class="px-3 py-1 bg-green-100 text-green-700 rounded-lg text-sm font-medium">
                                    <?php echo date('g:i A', strtotime($default_hours['start_time'])); ?> - <?php echo date('g:i A', strtotime($default_hours['end_time'])); ?>
                                </span>
                            </div>
                            <?php if (!empty($default_hours['lunch_start']) && $default_hours['lunch_start'] != '00:00:00'): ?>
                            <div class="flex items-center justify-between">
                                <span class="text-gray-600">Lunch Break:</span>
                                <span class="font-medium text-gray-800">
                                    <?php echo date('g:i A', strtotime($default_hours['lunch_start'])); ?> - <?php echo date('g:i A', strtotime($default_hours['lunch_end'])); ?>
                                </span>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="bg-gradient-to-r from-blue-50 to-blue-100 rounded-xl p-5 border border-blue-200">
                            <h5 class="font-semibold text-blue-700 mb-3">Working Days</h5>
                            <div class="flex flex-wrap gap-2">
                                <?php 
                                $working_days = isset($default_hours['working_days']) ? explode(',', $default_hours['working_days']) : [];
                                foreach ($days as $day): 
                                    $is_working = in_array($day, $working_days);
                                ?>
                                <span class="px-3 py-1 rounded-lg text-sm font-medium <?php echo $is_working ? 'bg-blue-100 text-blue-700 border border-blue-200' : 'bg-gray-100 text-gray-500 border border-gray-200'; ?>">
                                    <?php echo substr($day, 0, 3); ?>
                                </span>
                                <?php endforeach; ?>
                            </div>
                            <div class="mt-3 text-sm text-gray-500">
                                <i class="fas fa-clock mr-1"></i>
                                Last updated: <?php echo date('M d, Y', strtotime($default_hours['updated_at'] ?? $default_hours['created_at'])); ?>
                            </div>
                        </div>
                    </div>
                    <div class="mt-4 pt-4 border-t border-gray-200">
                        <div class="flex flex-wrap gap-2 text-sm">
                            <span class="px-3 py-1 bg-gradient-to-r from-blue-100 to-blue-50 text-blue-700 rounded font-medium">
                                <i class="fas fa-calendar-alt mr-1"></i>
                                Dec 2025: <strong><?php echo getWorkingDaysThisMonth($conn, 2025, 12); ?></strong> working days
                            </span>
                            <span class="px-3 py-1 bg-gradient-to-r from-gray-100 to-gray-50 text-gray-700 rounded font-medium">
                                <i class="fas fa-door-closed mr-1"></i>
                                Fridays: <?php echo cal_days_in_month(CAL_GREGORIAN, 12, 2025)/7; ?> (assuming Friday is off)
                            </span>
                            <span class="px-3 py-1 bg-gradient-to-r from-red-100 to-red-50 text-red-700 rounded font-medium">
    <i class="fas fa-umbrella-beach mr-1"></i>
    Holidays: <?php 
        $stmt = $conn->prepare("SELECT COUNT(*) as c FROM holidays WHERE YEAR(holiday_date) = ? AND MONTH(holiday_date) = ?");
        $year_dec = 2025;
        $month_dec = 12;
        $stmt->bind_param("ii", $year_dec, $month_dec);
        $stmt->execute();
        $r = $stmt->get_result()->fetch_assoc();
        echo isset($r['c']) ? (int)$r['c'] : 0;
        $stmt->close(); // Optional but good practice
    ?>
</span>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <!-- Holidays Tab -->
            <div id="tabContentHolidays" class="tab-content hidden">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <!-- Add Holiday Form -->
                    <div class="lg:col-span-2">
                        <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-purple-100 animate-slide-up">
                            <h3 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
                                <i class="fas fa-umbrella-beach text-yellow-500 mr-2"></i>
                                Add New Holiday / Off Day
                            </h3>
                            <form method="POST" action="" class="space-y-6" id="holidayForm">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Holiday Name *</label>
                                        <input type="text" name="holiday_name" 
                                               class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300" 
                                               placeholder="e.g., Eid-ul-Fitr, Christmas, Office Event" required>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Date *</label>
                                        <input type="date" name="holiday_date" 
                                               class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300" required>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Type *</label>
                                        <select name="holiday_type" 
                                                class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300" required>
                                            <option value="public">Public Holiday</option>
                                            <option value="national">National Holiday</option>
                                            <option value="religious">Religious Holiday</option>
                                            <option value="office">Office Holiday</option>
                                            <option value="emergency">Emergency Closure</option>
                                            <option value="other">Other</option>
                                        </select>
                                    </div>
                                    <div class="md:col-span-2">
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Description</label>
                                        <textarea name="description" rows="3" 
                                                  class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300" 
                                                  placeholder="Optional description about the holiday"></textarea>
                                    </div>
                                </div>
                                <div class="text-center pt-6 border-t border-gray-200">
                                    <button type="submit" name="add_holiday" 
                                            class="px-8 py-3 bg-gradient-to-r from-yellow-500 to-yellow-600 text-white font-bold rounded-xl hover:shadow-xl hover:-translate-y-1 transition-all duration-300 shadow-lg">
                                        <i class="fas fa-plus mr-2"></i>
                                        Add Holiday
                                    </button>
                                </div>
                            </form>
                        </div>
                        <!-- All Holidays List -->
                        <?php if (!empty($all_holidays)): ?>
                        <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-blue-100 mt-8 animate-slide-up" style="animation-delay: 0.2s;">
                            <h4 class="text-lg font-bold text-gray-800 mb-6 flex items-center">
                                <i class="fas fa-list-alt text-blue-500 mr-2"></i>
                                All Holidays (<?php echo $current_year; ?>)
                            </h4>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead>
                                        <tr class="bg-gradient-to-r from-blue-50 to-blue-100">
                                            <th class="px-6 py-3 text-left text-xs font-semibold text-blue-700 uppercase">Date</th>
                                            <th class="px-6 py-3 text-left text-xs font-semibold text-blue-700 uppercase">Holiday Name</th>
                                            <th class="px-6 py-3 text-left text-xs font-semibold text-blue-700 uppercase">Type</th>
                                            <th class="px-6 py-3 text-left text-xs font-semibold text-blue-700 uppercase">Description</th>
                                            <th class="px-6 py-3 text-left text-xs font-semibold text-blue-700 uppercase">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100">
                                        <?php foreach ($all_holidays as $holiday): ?>
                                        <tr class="hover:bg-gray-50 transition-colors">
                                            <td class="px-6 py-4">
                                                <div class="font-semibold text-gray-800">
                                                    <?php echo date('M d, Y', strtotime($holiday['holiday_date'])); ?>
                                                </div>
                                                <div class="text-sm text-gray-500">
                                                    <?php echo date('l', strtotime($holiday['holiday_date'])); ?>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="font-medium text-gray-800"><?php echo htmlspecialchars($holiday['holiday_name']); ?></div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <?php 
                                                $type_colors = [
                                                    'public' => 'bg-purple-100 text-purple-800',
                                                    'national' => 'bg-red-100 text-red-800',
                                                    'religious' => 'bg-green-100 text-green-800',
                                                    'office' => 'bg-blue-100 text-blue-800',
                                                    'emergency' => 'bg-yellow-100 text-yellow-800',
                                                    'other' => 'bg-gray-100 text-gray-800'
                                                ];
                                                $type_color = $type_colors[$holiday['holiday_type']] ?? 'bg-gray-100 text-gray-800';
                                                ?>
                                                <span class="px-3 py-1 rounded-full text-xs font-semibold <?php echo $type_color; ?>">
                                                    <?php echo ucfirst($holiday['holiday_type']); ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="text-sm text-gray-600 max-w-xs">
                                                    <?php echo htmlspecialchars($holiday['description'] ?: 'No description'); ?>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="flex gap-2">
                                                    <a href="?delete_holiday=<?php echo $holiday['id']; ?>" 
                                                       onclick="return confirm('Are you sure you want to delete this holiday?')"
                                                       class="px-3 py-1 bg-gradient-to-r from-danger to-red-600 text-white rounded-lg hover:shadow-md transition-all duration-300 text-sm">
                                                        <i class="fas fa-trash mr-1"></i> Delete
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <!-- Upcoming Holidays -->
                    <div>
                        <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-green-100 animate-slide-up" style="animation-delay: 0.3s;">
                            <h3 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
                                <i class="fas fa-calendar-star text-green-500 mr-2"></i>
                                Upcoming Holidays
                            </h3>
                            <?php if (!empty($upcoming_holidays)): ?>
                            <div class="space-y-4">
                                <?php foreach ($upcoming_holidays as $holiday): 
                                    $days_until = floor((strtotime($holiday['holiday_date']) - time()) / (60 * 60 * 24));
                                ?>
                                <div class="holiday-card rounded-xl p-4">
                                    <div class="flex justify-between items-start mb-2">
                                        <h4 class="font-bold text-gray-800"><?php echo htmlspecialchars($holiday['holiday_name']); ?></h4>
                                        <span class="px-2 py-1 bg-gradient-to-r from-green-100 to-green-50 text-green-700 rounded text-xs font-semibold">
                                            <?php echo ucfirst($holiday['holiday_type']); ?>
                                        </span>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center text-gray-600">
                                            <i class="fas fa-calendar-day mr-2"></i>
                                            <span><?php echo date('M d, Y', strtotime($holiday['holiday_date'])); ?></span>
                                        </div>
                                        <?php if ($days_until > 0): ?>
                                        <span class="px-2 py-1 bg-gradient-to-r from-yellow-100 to-yellow-50 text-yellow-700 rounded text-xs font-semibold">
                                            <i class="fas fa-clock mr-1"></i>
                                            <?php echo $days_until; ?> day<?php echo $days_until != 1 ? 's' : ''; ?> left
                                        </span>
                                        <?php else: ?>
                                        <span class="px-2 py-1 bg-gradient-to-r from-blue-100 to-blue-50 text-blue-700 rounded text-xs font-semibold">
                                            <i class="fas fa-bell mr-1"></i>
                                            Today
                                        </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($holiday['description']): ?>
                                    <p class="mt-3 text-sm text-gray-500">
                                        <?php echo htmlspecialchars($holiday['description']); ?>
                                    </p>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <?php else: ?>
                            <div class="text-center py-10">
                                <div class="text-gray-300 text-5xl mb-4">
                                    <i class="fas fa-umbrella-beach"></i>
                                </div>
                                <h4 class="text-gray-500 font-medium text-lg mb-3">No Upcoming Holidays</h4>
                                <p class="text-gray-400 text-sm">
                                    No holidays scheduled for the upcoming days.
                                </p>
                            </div>
                            <?php endif; ?>
                        </div>
                        <!-- Holiday Summary -->
                        <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-purple-100 mt-8 animate-slide-up" style="animation-delay: 0.4s;">
                            <h4 class="text-lg font-bold text-gray-800 mb-6 flex items-center">
                                <i class="fas fa-chart-pie text-purple-500 mr-2"></i>
                                Holiday Summary (<?php echo $current_year; ?>)
                            </h4>
                            <div class="space-y-4">
                                <?php 
                                $type_counts = [];
                                $total_holidays = count($all_holidays);
                                foreach ($all_holidays as $holiday) {
                                    $type = $holiday['holiday_type'];
                                    $type_counts[$type] = ($type_counts[$type] ?? 0) + 1;
                                }
                                ?>
                                <div>
                                    <div class="flex justify-between mb-1">
                                        <span class="text-sm font-medium text-gray-700">Total Holidays</span>
                                        <span class="text-sm font-bold text-primary"><?php echo $total_holidays; ?></span>
                                    </div>
                                    <div class="w-full bg-gray-200 rounded-full h-2">
                                        <div class="bg-gradient-to-r from-primary to-purple-600 h-2 rounded-full" style="width: 100%"></div>
                                    </div>
                                </div>
                                <?php foreach ($type_counts as $type => $count): 
                                    $percentage = $total_holidays > 0 ? round(($count / $total_holidays) * 100) : 0;
                                ?>
                                <div>
                                    <div class="flex justify-between mb-1">
                                        <span class="text-sm font-medium text-gray-700"><?php echo ucfirst($type); ?> Holidays</span>
                                        <span class="text-sm font-bold text-gray-800"><?php echo $count; ?> (<?php echo $percentage; ?>%)</span>
                                    </div>
                                    <div class="w-full bg-gray-200 rounded-full h-2">
                                        <?php 
                                        $bg_colors = [
                                            'public' => 'from-purple-500 to-purple-600',
                                            'national' => 'from-red-500 to-red-600',
                                            'religious' => 'from-green-500 to-green-600',
                                            'office' => 'from-blue-500 to-blue-600',
                                            'emergency' => 'from-yellow-500 to-yellow-600',
                                            'other' => 'from-gray-500 to-gray-600'
                                        ];
                                        $bg_class = $bg_colors[$type] ?? 'from-gray-500 to-gray-600';
                                        ?>
                                        <div class="bg-gradient-to-r <?php echo $bg_class; ?> h-2 rounded-full" style="width: <?php echo $percentage; ?>%"></div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Calendar View Tab -->
            <div id="tabContentCalendar" class="tab-content hidden">
                <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-purple-100 animate-slide-up">
                    <div class="flex flex-col md:flex-row justify-between items-center mb-6">
                        <h3 class="text-xl font-bold text-gray-800">
                            <i class="fas fa-calendar text-primary mr-2"></i>
                            Calendar View
                        </h3>
                        <div class="flex items-center gap-4 mt-4 md:mt-0">
                            <div class="flex items-center">
                                <div class="w-4 h-4 bg-gradient-to-r from-green-500 to-green-600 rounded mr-2"></div>
                                <span class="text-sm text-gray-600">Working Day</span>
                            </div>
                            <div class="flex items-center">
                                <div class="w-4 h-4 bg-gradient-to-r from-red-500 to-red-600 rounded mr-2"></div>
                                <span class="text-sm text-gray-600">Holiday</span>
                            </div>
                            <div class="flex items-center">
                                <div class="w-4 h-4 bg-gradient-to-r from-yellow-500 to-yellow-600 rounded mr-2"></div>
                                <span class="text-sm text-gray-600">Weekend/Non-working</span>
                            </div>
                        </div>
                    </div>
                    <!-- Month Selector -->
                    <div class="flex justify-center mb-8">
                        <div class="flex items-center space-x-4">
                            <button onclick="changeCalendarMonth(-1)" 
                                    class="w-10 h-10 bg-gradient-to-r from-gray-100 to-gray-200 rounded-full flex items-center justify-center hover:shadow-md transition-all duration-300">
                                <i class="fas fa-chevron-left text-gray-600"></i>
                            </button>
                            <div class="text-center">
                                <h4 id="calendarMonthYear" class="text-xl font-bold text-gray-800">
                                    <?php echo date('F Y'); ?>
                                </h4>
                                <p id="calendarInfo" class="text-sm text-gray-500">
                                    <span class="working-days-count"></span>
                                </p>
                            </div>
                            <button onclick="changeCalendarMonth(1)" 
                                    class="w-10 h-10 bg-gradient-to-r from-gray-100 to-gray-200 rounded-full flex items-center justify-center hover:shadow-md transition-all duration-300">
                                <i class="fas fa-chevron-right text-gray-600"></i>
                            </button>
                        </div>
                    </div>
                    <!-- Calendar -->
                    <div class="grid grid-cols-7 gap-2 mb-6">
                        <?php 
                        $weekdays = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
                        foreach ($weekdays as $day): 
                        ?>
                        <div class="text-center py-3 font-semibold text-gray-700 bg-gradient-to-r from-gray-50 to-gray-100 rounded-lg">
                            <?php echo $day; ?>
                        </div>
                        <?php endforeach; ?>
                        <div id="calendarDays" class="col-span-7 grid grid-cols-7 gap-2">
                            <!-- JavaScript will populate this -->
                        </div>
                    </div>
                    <!-- Day Details -->
                    <div id="dayDetails" class="hidden bg-gradient-to-r from-blue-50 to-blue-100 rounded-xl p-6 border border-blue-200">
                        <h4 class="text-lg font-semibold text-blue-700 mb-4" id="selectedDayTitle">Day Details</h4>
                        <div id="dayDetailsContent">
                            <!-- JavaScript will populate this -->
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    // Tab Switching
    function switchTab(tabName) {
        document.querySelectorAll('.tab-content').forEach(content => {
            content.classList.add('hidden');
        });
        document.querySelectorAll('.tab-button').forEach(button => {
            button.classList.remove('active');
        });
        document.getElementById('tabContent' + (tabName === 'default' ? 'Default' : tabName.charAt(0).toUpperCase() + tabName.slice(1))).classList.remove('hidden');
        document.getElementById('tab' + (tabName === 'default' ? 'Default' : tabName.charAt(0).toUpperCase() + tabName.slice(1))).classList.add('active');
    }

    // Initialize day checkboxes
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.day-checkbox').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                const label = this.nextElementSibling;
                if (this.checked) {
                    label.classList.add('bg-primary', 'text-white', 'border-primary');
                    label.classList.remove('border-gray-200', 'hover:bg-primary/5');
                } else {
                    label.classList.remove('bg-primary', 'text-white', 'border-primary');
                    label.classList.add('border-gray-200', 'hover:bg-primary/5');
                }
            });
            if (checkbox.checked) {
                const label = checkbox.nextElementSibling;
                label.classList.add('bg-primary', 'text-white', 'border-primary');
                label.classList.remove('border-gray-200', 'hover:bg-primary/5');
            }
        });

        // Initialize calendar
        generateCalendar(new Date().getFullYear(), new Date().getMonth());
    });

    // Calendar functionality
    let currentCalendarYear = new Date().getFullYear();
    let currentCalendarMonth = new Date().getMonth();

    const holidays = <?php echo json_encode($all_holidays); ?>;
    const defaultWorkingDays = <?php echo json_encode($default_working_days); ?>;

    function generateCalendar(year, month) {
        const calendarDays = document.getElementById('calendarDays');
        const monthYearElement = document.getElementById('calendarMonthYear');
        const infoElement = document.getElementById('calendarInfo');

        calendarDays.innerHTML = '';
        const monthNames = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        monthYearElement.textContent = `${monthNames[month]} ${year}`;

        // Count working days for this month (AJAX would be better, but inline PHP works for page load only)
        // For UX, we show a static hint since recomputing in JS is non-trivial without PHP bridge
        infoElement.innerHTML = `<i class="fas fa-business-time mr-1"></i> Working days will be: weekends (non-selected) + holidays excluded`;

        const firstDay = new Date(year, month, 1).getDay();
        const daysInMonth = new Date(year, month + 1, 0).getDate();
        const today = new Date();
        const isCurrentMonth = year === today.getFullYear() && month === today.getMonth();

        for (let i = 0; i < firstDay; i++) {
            const emptyCell = document.createElement('div');
            emptyCell.className = 'h-20 bg-gray-50 rounded-lg';
            calendarDays.appendChild(emptyCell);
        }

        for (let day = 1; day <= daysInMonth; day++) {
            const date = new Date(year, month, day);
            const yearStr = date.getFullYear();
            const monthStr = String(date.getMonth() + 1).padStart(2, '0');
            const dayStr = String(date.getDate()).padStart(2, '0');
            const dateString = `${yearStr}-${monthStr}-${dayStr}`;
            const dayOfWeek = date.getDay();
            const dayName = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'][dayOfWeek];

            let isHoliday = false;
            let holidayName = '', holidayType = '';
            for (const holiday of holidays) {
                if (holiday.holiday_date === dateString) {
                    isHoliday = true;
                    holidayName = holiday.holiday_name;
                    holidayType = holiday.holiday_type;
                    break;
                }
            }

            const isWorkingDay = !isHoliday && defaultWorkingDays.includes(dayName);
            const dayCell = document.createElement('div');
            dayCell.className = 'h-20 border-2 border-gray-200 rounded-lg p-2 cursor-pointer hover:border-primary hover:shadow-md transition-all duration-300';

            const isToday = isCurrentMonth && day === today.getDate();
            if (isToday) {
                dayCell.classList.add('border-green-500', 'bg-gradient-to-r', 'from-green-100', 'to-green-50');
                dayCell.style.borderWidth = '3px';
            }
            if (isHoliday) {
                dayCell.classList.add('bg-gradient-to-r', 'from-red-100', 'to-red-50', 'border-red-300');
            } else if (isWorkingDay) {
                dayCell.classList.add('bg-gradient-to-r', 'from-blue-100', 'to-blue-50', 'border-blue-300');
            } else {
                dayCell.classList.add('bg-gradient-to-r', 'from-yellow-100', 'to-yellow-50', 'border-yellow-300');
            }

            const startTime = '<?php echo isset($default_hours["start_time"]) ? date("g:i A", strtotime($default_hours["start_time"])) : "10:00 AM"; ?>';
            const endTime = '<?php echo isset($default_hours["end_time"]) ? date("g:i A", strtotime($default_hours["end_time"])) : "8:00 PM"; ?>';
            const hoursInfo = `${startTime} - ${endTime}`;

            let badgeColor = 'bg-gray-100 text-gray-700';
            let badgeText = '';
            if (isToday) {
                badgeColor = 'bg-green-100 text-green-700';
                badgeText = 'Today';
            } else if (isHoliday) {
                badgeColor = 'bg-red-100 text-red-700';
                badgeText = 'Holiday';
            } else if (isWorkingDay) {
                badgeColor = 'bg-blue-100 text-blue-700';
                badgeText = 'Working';
            } else {
                badgeColor = 'bg-yellow-100 text-yellow-700';
                badgeText = 'Closed';
            }

            dayCell.innerHTML = `
                <div class="flex justify-between items-start">
                    <span class="text-lg font-bold text-gray-800">${day}</span>
                    <span class="px-2 py-1 ${badgeColor} rounded text-xs font-medium">${badgeText}</span>
                </div>
                <div class="mt-2 text-xs text-gray-600">
                    ${isHoliday ? holidayName : (isWorkingDay ? hoursInfo : 'Office Closed')}
                </div>
            `;

            dayCell.addEventListener('click', function() {
                showDayDetails(year, month, day, isHoliday, isWorkingDay, holidayName, holidayType, hoursInfo, dayName);
            });
            calendarDays.appendChild(dayCell);
        }

        const totalCells = firstDay + daysInMonth;
        const remainingCells = (7 - (totalCells % 7)) % 7;
        for (let i = 0; i < remainingCells; i++) {
            const emptyCell = document.createElement('div');
            emptyCell.className = 'h-20 bg-gray-50 rounded-lg';
            calendarDays.appendChild(emptyCell);
        }
    }

    function changeCalendarMonth(delta) {
        currentCalendarMonth += delta;
        if (currentCalendarMonth < 0) {
            currentCalendarMonth = 11;
            currentCalendarYear--;
        } else if (currentCalendarMonth > 11) {
            currentCalendarMonth = 0;
            currentCalendarYear++;
        }
        generateCalendar(currentCalendarYear, currentCalendarMonth);
    }

    function showDayDetails(year, month, day, isHoliday, isWorkingDay, holidayName, holidayType, hoursInfo, dayName) {
        const monthNames = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        const dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        const date = new Date(year, month, day);
        document.getElementById('selectedDayTitle').textContent = `${dayNames[date.getDay()]}, ${monthNames[month]} ${day}, ${year}`;

        let detailsContent = '';
        if (isHoliday) {
            let typeColor = 'bg-red-100 text-red-700';
            switch(holidayType) {
                case 'public': typeColor = 'bg-purple-100 text-purple-700'; break;
                case 'national': typeColor = 'bg-red-100 text-red-700'; break;
                case 'religious': typeColor = 'bg-green-100 text-green-700'; break;
                case 'office': typeColor = 'bg-blue-100 text-blue-700'; break;
                case 'emergency': typeColor = 'bg-yellow-100 text-yellow-700'; break;
                default: typeColor = 'bg-gray-100 text-gray-700'; break;
            }
            detailsContent = `
                <div class="bg-gradient-to-r from-red-50 to-red-100 border-2 border-red-300 rounded-lg p-4 mb-4">
                    <div class="flex items-center justify-between mb-2">
                        <div class="flex items-center">
                            <i class="fas fa-umbrella-beach text-red-500 mr-2"></i>
                            <h5 class="font-semibold text-red-700">${holidayName}</h5>
                        </div>
                        <span class="px-2 py-1 ${typeColor} rounded text-xs font-semibold">
                            ${holidayType.charAt(0).toUpperCase() + holidayType.slice(1)} Holiday
                        </span>
                    </div>
                    <p class="text-gray-700">Office will be closed on this day.</p>
                </div>
            `;
        } else if (isWorkingDay) {
            detailsContent = `
                <div class="bg-gradient-to-r from-blue-50 to-blue-100 border-2 border-blue-300 rounded-lg p-4 mb-4">
                    <div class="flex items-center mb-2">
                        <i class="fas fa-briefcase text-blue-500 mr-2"></i>
                        <h5 class="font-semibold text-blue-700">Working Day (${dayName})</h5>
                    </div>
                    <div class="space-y-2">
                        <div class="flex justify-between">
                            <span class="text-gray-600">Office Hours:</span>
                            <span class="font-medium text-gray-800">${hoursInfo}</span>
                        </div>
                        <?php if (isset($default_hours['lunch_start']) && !empty($default_hours['lunch_start']) && $default_hours['lunch_start'] != '00:00:00'): ?>
                        <div class="flex justify-between">
                            <span class="text-gray-600">Lunch Break:</span>
                            <span class="font-medium text-gray-800"><?php echo date('g:i A', strtotime($default_hours['lunch_start'])); ?> - <?php echo date('g:i A', strtotime($default_hours['lunch_end'])); ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            `;
        } else {
            detailsContent = `
                <div class="bg-gradient-to-r from-yellow-50 to-yellow-100 border-2 border-yellow-300 rounded-lg p-4 mb-4">
                    <div class="flex items-center mb-2">
                        <i class="fas fa-calendar-times text-yellow-500 mr-2"></i>
                        <h5 class="font-semibold text-yellow-700">Non-working Day (${dayName})</h5>
                    </div>
                    <p class="text-gray-700">This day is not configured as a working day in your default settings.</p>
                </div>
            `;
        }
        document.getElementById('dayDetailsContent').innerHTML = detailsContent;
        document.getElementById('dayDetails').classList.remove('hidden');
        document.getElementById('dayDetails').scrollIntoView({ behavior: 'smooth' });
    }

    // Form validations
    document.addEventListener('DOMContentLoaded', function() {
        const defaultHoursForm = document.getElementById('defaultHoursForm');
        if (defaultHoursForm) {
            defaultHoursForm.addEventListener('submit', function(e) {
                const workingDays = this.querySelectorAll('input[name="working_days[]"]:checked');
                if (workingDays.length === 0) {
                    e.preventDefault();
                    alert('Please select at least one working day');
                    return false;
                }
            });
        }

        const holidayForm = document.getElementById('holidayForm');
        if (holidayForm) {
            holidayForm.addEventListener('submit', function(e) {
                const holidayName = this.querySelector('input[name="holiday_name"]');
                const holidayDate = this.querySelector('input[name="holiday_date"]');
                if (!holidayName.value.trim()) {
                    e.preventDefault();
                    alert('Please enter a holiday name');
                    return false;
                }
                if (!holidayDate.value) {
                    e.preventDefault();
                    alert('Please select a date');
                    return false;
                }
            });
        }
    });
    </script>
</body>
</html>