<?php
session_start();
// Check if admin is logged in
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../index.php');
    exit();
}
// Include connection
require_once '../connection.php';
// Initialize variables
$employee_id = isset($_GET['employee_id']) ? $_GET['employee_id'] : '';
$filter_month = isset($_GET['month']) ? intval($_GET['month']) : date('m');
$filter_year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');
$employee_data = null;
$attendance_data = [];
$statistics = [];
// Get all employees for dropdown
$employees_sql = "SELECT employee_id, full_name FROM employees WHERE status = 'active' ORDER BY full_name";
$employees_result = $conn->query($employees_sql);
$employees = [];
while ($row = $employees_result->fetch_assoc()) {
    $employees[] = $row;
}
// Validate month and year
if ($filter_month < 1 || $filter_month > 12) $filter_month = date('m');
if ($filter_year < 2020 || $filter_year > 2030) $filter_year = date('Y');

// ✅ FIXED: Get office hours — no `is_default`, `month`, `year` exist
$default_start_time = '09:00:00';
$default_end_time = '17:00:00';
$default_working_days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

$office_hours = null;
$office_result = $conn->query("SELECT * FROM office_hours ORDER BY created_at DESC LIMIT 1");
if ($office_result && $office_result->num_rows > 0) {
    $office_hours = $office_result->fetch_assoc();
}

if ($office_hours) {
    $default_start_time = !empty($office_hours['start_time']) ? $office_hours['start_time'] : '09:00:00';
    $default_end_time = !empty($office_hours['end_time']) ? $office_hours['end_time'] : '17:00:00';
    if (!empty($office_hours['working_days'])) {
        $default_working_days = array_map('trim', explode(',', $office_hours['working_days']));
    }
}

// Get holidays for the selected period
$holidays_sql = "SELECT holiday_date, holiday_name, holiday_type FROM holidays";
$holidays_result = $conn->query($holidays_sql);
$holidays = [];
while ($row = $holidays_result->fetch_assoc()) {
    $holidays[$row['holiday_date']] = $row;
}
// Function to check if a date is a working day
function isWorkingDay($date_str, $working_days, $holidays) {
    $day_name = date('l', strtotime($date_str));
    // Check if it's a holiday
    if (isset($holidays[$date_str])) {
        return false; // Holiday is not a working day
    }
    // Check if it's in the working days list
    return in_array($day_name, $working_days);
}
// Function to check if date is in the future
function isFutureDate($date_str) {
    $today = date('Y-m-d');
    return $date_str > $today;
}
// Function to calculate late minutes
function calculateLateMinutes($attendance_time, $expected_time) {
    if (empty($attendance_time) || empty($expected_time)) return 0;
    $attendance = strtotime($attendance_time);
    $expected = strtotime($expected_time);
    if ($attendance > $expected) {
        return round(($attendance - $expected) / 60); // minutes
    }
    return 0;
}
// Function to calculate early departure minutes
function calculateEarlyDeparture($departure_time, $expected_end_time) {
    if (empty($departure_time) || empty($expected_end_time)) return 0;
    $departure = strtotime($departure_time);
    $expected = strtotime($expected_end_time);
    if ($departure < $expected) {
        return round(($expected - $departure) / 60); // minutes
    }
    return 0;
}
// Function to calculate overtime minutes
function calculateOvertime($departure_time, $expected_end_time) {
    if (empty($departure_time) || empty($expected_end_time)) return 0;
    $departure = strtotime($departure_time);
    $expected = strtotime($expected_end_time);
    if ($departure > $expected) {
        return round(($departure - $expected) / 60); // minutes
    }
    return 0;
}
// Function to calculate work duration in hours
function calculateWorkDuration($attendance_time, $departure_time) {
    if (empty($attendance_time) || empty($departure_time)) return 0;
    $start = strtotime($attendance_time);
    $end = strtotime($departure_time);
    if ($end < $start) return 0;
    $duration = round(($end - $start) / 3600, 2); // hours
    return max(0, $duration);
}
// Initialize statistics
$total_working_days = 0;
$present_count = 0;
$absent_count = 0;
$late_count = 0;
$early_departure_count = 0;
$overtime_count = 0;
$holiday_count = 0;
$future_count = 0;
$total_late_minutes = 0;
$total_early_minutes = 0;
$total_overtime_minutes = 0;
$total_work_hours = 0;
// If employee is selected, fetch data
if ($employee_id && $filter_month && $filter_year) {
    // Get employee details including photo
    $employee_sql = "SELECT * FROM employees WHERE employee_id = ?";
    $stmt = $conn->prepare($employee_sql);
    $stmt->bind_param("s", $employee_id);
    $stmt->execute();
    $employee_result = $stmt->get_result();
    $employee_data = $employee_result->fetch_assoc();
    $stmt->close();
    if ($employee_data) {
        // Get employee photo path
        $emp_photo = '../uploads/emp/default_employee.jpg';
        if (!empty($employee_data['photo']) && file_exists('../' . $employee_data['photo'])) {
            $emp_photo = '../' . $employee_data['photo'];
        }
        $employee_data['photo_path'] = $emp_photo;
        $title = "Attendance for " . $employee_data['full_name'] . " - " . date('F Y', mktime(0, 0, 0, $filter_month, 1, $filter_year));
        // Get all days in the month
        $days_in_month = date('t', mktime(0, 0, 0, $filter_month, 1, $filter_year));
        $today = date('Y-m-d');
        // Get attendance records for this month
        $start_date = "$filter_year-" . str_pad($filter_month, 2, '0', STR_PAD_LEFT) . "-01";
        $end_date = "$filter_year-" . str_pad($filter_month, 2, '0', STR_PAD_LEFT) . "-" . str_pad($days_in_month, 2, '0', STR_PAD_LEFT);
        $sql = "SELECT a.*, h.holiday_name, h.holiday_type 
                FROM attendance a 
                LEFT JOIN holidays h ON a.attendance_date = h.holiday_date 
                WHERE a.employee_id = ? AND a.attendance_date >= ? AND a.attendance_date <= ?
                ORDER BY a.attendance_date";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sss", $employee_id, $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result();
        $attendance_records_by_date = [];
        while ($row = $result->fetch_assoc()) {
            $attendance_records_by_date[$row['attendance_date']] = $row;
        }
        $stmt->close();
        // Process each day of the month
        for ($day = 1; $day <= $days_in_month; $day++) {
            $date_str = sprintf("%04d-%02d-%02d", $filter_year, $filter_month, $day);
            $is_future = isFutureDate($date_str);
            $is_working = isWorkingDay($date_str, $default_working_days, $holidays);
            if ($is_future) {
                // Future day - mark as upcoming
                $future_count++;
                $attendance_data[] = [
                    'attendance_date' => $date_str,
                    'attendance_time' => null,
                    'departure_time' => null,
                    'attendance_type' => null,
                    'status' => 'upcoming',
                    'holiday_name' => isset($holidays[$date_str]) ? $holidays[$date_str]['holiday_name'] : null,
                    'holiday_type' => isset($holidays[$date_str]) ? $holidays[$date_str]['holiday_type'] : null
                ];
            } elseif ($is_working) {
                $total_working_days++;
                if (isset($attendance_records_by_date[$date_str])) {
                    $record = $attendance_records_by_date[$date_str];
                    $present_count++;
                    // Calculate time metrics
                    $late_minutes = calculateLateMinutes($record['attendance_time'], $default_start_time);
                    if ($late_minutes > 0) {
                        $late_count++;
                        $total_late_minutes += $late_minutes;
                    }
                    // Calculate work duration
                    $work_hours = 0;
                    $early_minutes = 0;
                    $overtime_minutes = 0;
                    if (!empty($record['departure_time'])) {
                        $work_hours = calculateWorkDuration($record['attendance_time'], $record['departure_time']);
                        $total_work_hours += $work_hours;
                        $early_minutes = calculateEarlyDeparture($record['departure_time'], $default_end_time);
                        if ($early_minutes > 0) {
                            $early_departure_count++;
                            $total_early_minutes += $early_minutes;
                        }
                        $overtime_minutes = calculateOvertime($record['departure_time'], $default_end_time);
                        if ($overtime_minutes > 0) {
                            $overtime_count++;
                            $total_overtime_minutes += $overtime_minutes;
                        }
                    }
                    // Add calculated fields
                    $record['late_minutes'] = $late_minutes;
                    $record['early_minutes'] = $early_minutes;
                    $record['overtime_minutes'] = $overtime_minutes;
                    $record['work_hours'] = $work_hours;
                    $attendance_data[] = $record;
                } else {
                    $absent_count++;
                    // Create absent record for display
                    $attendance_data[] = [
                        'attendance_date' => $date_str,
                        'attendance_time' => null,
                        'departure_time' => null,
                        'attendance_type' => null,
                        'status' => 'absent',
                        'holiday_name' => null,
                        'holiday_type' => null,
                        'late_minutes' => 0,
                        'early_minutes' => 0,
                        'overtime_minutes' => 0,
                        'work_hours' => 0
                    ];
                }
            } else {
                // Non-working day or holiday
                if (isset($holidays[$date_str])) {
                    $holiday_count++;
                    // Create holiday record for display
                    $attendance_data[] = [
                        'attendance_date' => $date_str,
                        'attendance_time' => null,
                        'departure_time' => null,
                        'attendance_type' => null,
                        'status' => 'holiday',
                        'holiday_name' => $holidays[$date_str]['holiday_name'],
                        'holiday_type' => $holidays[$date_str]['holiday_type'],
                        'late_minutes' => 0,
                        'early_minutes' => 0,
                        'overtime_minutes' => 0,
                        'work_hours' => 0
                    ];
                } else {
                    // Weekend (non-working day that's not a holiday)
                    $attendance_data[] = [
                        'attendance_date' => $date_str,
                        'attendance_time' => null,
                        'departure_time' => null,
                        'attendance_type' => null,
                        'status' => 'weekend',
                        'holiday_name' => null,
                        'holiday_type' => 'weekend',
                        'late_minutes' => 0,
                        'early_minutes' => 0,
                        'overtime_minutes' => 0,
                        'work_hours' => 0
                    ];
                }
            }
        }
    }
}
// Calculate averages
$avg_late_minutes = $late_count > 0 ? round($total_late_minutes / $late_count) : 0;
$avg_early_minutes = $early_departure_count > 0 ? round($total_early_minutes / $early_departure_count) : 0;
$avg_overtime_minutes = $overtime_count > 0 ? round($total_overtime_minutes / $overtime_count) : 0;
$avg_work_hours = $present_count > 0 ? round($total_work_hours / $present_count, 2) : 0;
$attendance_rate = $total_working_days > 0 ? round(($present_count / $total_working_days) * 100) : 0;
// Get month list for dropdown
$months = [
    ['month_num' => 1, 'month_name' => 'January'],
    ['month_num' => 2, 'month_name' => 'February'],
    ['month_num' => 3, 'month_name' => 'March'],
    ['month_num' => 4, 'month_name' => 'April'],
    ['month_num' => 5, 'month_name' => 'May'],
    ['month_num' => 6, 'month_name' => 'June'],
    ['month_num' => 7, 'month_name' => 'July'],
    ['month_num' => 8, 'month_name' => 'August'],
    ['month_num' => 9, 'month_name' => 'September'],
    ['month_num' => 10, 'month_name' => 'October'],
    ['month_num' => 11, 'month_name' => 'November'],
    ['month_num' => 12, 'month_name' => 'December']
];
// Get year list for dropdown
$current_year = date('Y');
$years = [];
// Show from 2020 to next 2 years
for ($year = 2020; $year <= $current_year + 2; $year++) {
    $years[] = $year;
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Attendance - Admin Panel - Wall Touch</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#8b5cf6',
                        'primary-light': '#a78bfa',
                        secondary: '#a7f3d0',
                        'secondary-light': '#d1fae5',
                        'green-light': '#ecfdf5',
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
            background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
        }
        .gradient-bg-secondary {
            background: linear-gradient(135deg, #a7f3d0 0%, #6ee7b7 100%);
        }
        .gradient-bg-green {
            background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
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
        .attendance-card {
            transition: all 0.3s ease;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.1), rgba(255, 255, 255, 0.05));
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        .attendance-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        .stat-card {
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        .tab-button {
            transition: all 0.3s ease;
        }
        .tab-button.active {
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.1), rgba(167, 139, 250, 0.1));
            border-color: #8b5cf6;
            color: #8b5cf6;
        }
        .status-badge {
            transition: all 0.3s ease;
        }
        .time-badge {
            font-family: 'Courier New', monospace;
            font-weight: bold;
        }
        .employee-photo {
            border: 3px solid #8b5cf6;
            box-shadow: 0 10px 25px rgba(139, 92, 246, 0.2);
            transition: all 0.3s ease;
        }
        .employee-photo:hover {
            transform: scale(1.05);
            box-shadow: 0 15px 35px rgba(139, 92, 246, 0.3);
        }
    </style>
</head>
<body class="min-h-screen bg-gradient-to-br from-purple-50 to-green-light">
    <!-- Animated Background -->
    <div class="fixed inset-0 -z-10 overflow-hidden">
        <div class="absolute w-32 h-32 top-20 left-10 bg-gradient-to-br from-purple-100 to-purple-50 rounded-full animate-float"></div>
        <div class="absolute w-24 h-24 top-40 right-20 bg-gradient-to-br from-green-100 to-green-50 rounded-full animate-float" style="animation-delay: -2s;"></div>
        <div class="absolute w-40 h-40 bottom-20 left-20 bg-gradient-to-br from-indigo-100 to-indigo-50 rounded-full animate-float" style="animation-delay: -4s;"></div>
        <div class="absolute w-28 h-28 bottom-40 right-10 bg-gradient-to-br from-emerald-100 to-emerald-50 rounded-full animate-float" style="animation-delay: -6s;"></div>
    </div>
    <!-- Main Container -->
    <div class="container mx-auto px-4 py-6 max-w-7xl">
        <!-- Header -->
        <div class="bg-white rounded-2xl shadow-xl p-6 mb-8 border-2 border-purple-100 animate-slide-up">
    <div class="flex flex-col md:flex-row items-center justify-between gap-6">

        <!-- Back -->
        <a href="dashboard.php" 
           class="w-12 h-12 bg-gradient-to-r from-primary to-purple-700
                  text-white rounded-xl flex items-center justify-center
                  shadow-lg hover:shadow-xl hover:-translate-x-1
                  transition-all duration-300">
            <i class="fas fa-arrow-left"></i>
        </a>

        <!-- Title -->
        <div class="text-center flex-1">
            <h1 class="text-3xl md:text-4xl font-bold
                       bg-gradient-to-r from-primary to-purple-700
                       bg-clip-text text-transparent">
                Employee Attendance
            </h1>
            <p class="text-gray-600 mt-2">
                View and analyze employee attendance records
            </p>
        </div>

        <!-- Right Side -->
        <div class="flex items-center gap-4">

            <!-- Admin Badge -->
            <span class="px-4 py-2
                         bg-gradient-to-r from-green-100 to-green-50
                         text-green-700 rounded-lg
                         font-semibold border border-green-200">
                <i class="fas fa-user-shield mr-2"></i>
                Admin Panel
            </span>

            <!-- Logout -->
            <a href="../max/logout.php"
               title="Logout"
               class="w-12 h-12 rounded-xl
                      flex items-center justify-center
                      bg-green-500 text-white
                      hover:bg-red-600
                      hover:shadow-lg
                      transition-all duration-300">
                <i class="fas fa-sign-out-alt text-lg"></i>
            </a>

        </div>

    </div>
</div>

        <!-- Search Panel -->
        <div class="bg-white rounded-2xl shadow-xl p-6 mb-8 border-2 border-purple-100 animate-slide-up">
            <h3 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
                <i class="fas fa-search text-primary mr-2"></i>
                Search Employee Attendance
            </h3>
            <form method="GET" action="" class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <!-- Employee Selection -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="fas fa-user mr-2 text-purple-500"></i>
                            Select Employee
                        </label>
                        <select name="employee_id" required
                                class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300">
                            <option value="">-- Select Employee --</option>
                            <?php foreach ($employees as $emp): ?>
                            <option value="<?php echo $emp['employee_id']; ?>" <?php echo $employee_id == $emp['employee_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($emp['employee_id'] . ' - ' . $emp['full_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- Month Selection -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="fas fa-calendar-alt mr-2 text-purple-500"></i>
                            Select Month
                        </label>
                        <select name="month" required
                                class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300">
                            <?php foreach ($months as $month): ?>
                            <option value="<?php echo $month['month_num']; ?>" <?php echo $filter_month == $month['month_num'] ? 'selected' : ''; ?>>
                                <?php echo $month['month_name']; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- Year Selection -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="fas fa-calendar mr-2 text-purple-500"></i>
                            Select Year
                        </label>
                        <select name="year" required
                                class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300">
                            <?php foreach ($years as $year): ?>
                            <option value="<?php echo $year; ?>" <?php echo $filter_year == $year ? 'selected' : ''; ?>>
                                <?php echo $year; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="text-center pt-4">
                    <button type="submit" 
                            class="px-8 py-3 bg-gradient-to-r from-primary to-purple-700 text-white font-bold rounded-xl hover:shadow-xl hover:-translate-y-1 transition-all duration-300 shadow-lg">
                        <i class="fas fa-chart-bar mr-2"></i>
                        View Attendance Report
                    </button>
                </div>
            </form>
            <?php if ($employee_data): ?>
            <!-- Employee Info -->
            <div class="mt-8 pt-8 border-t border-gray-200">
                <div class="bg-gradient-to-r from-green-light to-emerald-50 rounded-xl p-6 border-2 border-emerald-200">
                    <div class="flex flex-col md:flex-row items-center justify-between">
                        <div class="flex items-center mb-4 md:mb-0">
                            <!-- Employee Photo -->
                            <div class="relative mr-4">
                                <img src="<?php echo $employee_data['photo_path']; ?>" 
                                     alt="<?php echo htmlspecialchars($employee_data['full_name']); ?>" 
                                     class="w-20 h-20 rounded-xl object-cover employee-photo">
                                <div class="absolute -top-1 -right-1 w-6 h-6 bg-gradient-to-r from-primary to-purple-600 rounded-full flex items-center justify-center">
                                    <i class="fas fa-user text-white text-xs"></i>
                                </div>
                            </div>
                            <div>
                                <h3 class="text-xl font-bold text-gray-800"><?php echo htmlspecialchars($employee_data['full_name']); ?></h3>
                                <div class="flex flex-wrap gap-3 mt-2">
                                    <span class="px-3 py-1 bg-gradient-to-r from-purple-100 to-purple-50 text-purple-700 rounded-lg text-sm font-medium">
                                        <i class="fas fa-id-card mr-1"></i>
                                        ID: <?php echo htmlspecialchars($employee_data['employee_id']); ?>
                                    </span>
                                    <span class="px-3 py-1 bg-gradient-to-r from-blue-100 to-blue-50 text-blue-700 rounded-lg text-sm font-medium">
                                        <i class="fas fa-envelope mr-1"></i>
                                        <?php echo htmlspecialchars($employee_data['email']); ?>
                                    </span>
                                    <span class="px-3 py-1 bg-gradient-to-r from-green-100 to-green-50 text-green-700 rounded-lg text-sm font-medium">
                                        <i class="fas fa-phone mr-1"></i>
                                        <?php echo htmlspecialchars($employee_data['phone']); ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="text-3xl font-bold text-primary mb-2">
                                <?php echo date('F Y', mktime(0, 0, 0, $filter_month, 1, $filter_year)); ?>
                            </div>
                            <div class="text-sm text-gray-500">
                                <i class="fas fa-calendar-check mr-1"></i>
                                Showing <?php echo count($attendance_data); ?> days
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php if ($employee_data): ?>
        <!-- Statistics Dashboard -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- Attendance Rate -->
            <div class="stat-card bg-gradient-to-r from-green-light to-emerald-50 border-2 border-emerald-300 rounded-xl p-5 animate-slide-up">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-sm font-semibold text-emerald-700 mb-1">Attendance Rate</div>
                        <div class="text-3xl font-bold text-emerald-800"><?php echo $attendance_rate; ?>%</div>
                        <div class="text-xs text-emerald-600 mt-2">
                            <?php echo $present_count; ?> of <?php echo $total_working_days; ?> working days
                        </div>
                    </div>
                    <div class="w-14 h-14 bg-gradient-to-r from-emerald-500 to-emerald-600 rounded-xl flex items-center justify-center">
                        <i class="fas fa-percentage text-white text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <div class="w-full bg-emerald-200 rounded-full h-2">
                        <div class="bg-gradient-to-r from-emerald-500 to-emerald-600 h-2 rounded-full" 
                             style="width: <?php echo min($attendance_rate, 100); ?>%"></div>
                    </div>
                </div>
            </div>
            <!-- Late Summary -->
            <div class="stat-card bg-gradient-to-r from-orange-50 to-orange-100 border-2 border-orange-300 rounded-xl p-5 animate-slide-up" style="animation-delay: 0.1s;">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-sm font-semibold text-orange-700 mb-1">Late Arrivals</div>
                        <div class="text-3xl font-bold text-orange-800"><?php echo $late_count; ?></div>
                        <div class="text-xs text-orange-600 mt-2">
                            Total: <?php echo $total_late_minutes; ?> min | Avg: <?php echo $avg_late_minutes; ?> min
                        </div>
                    </div>
                    <div class="w-14 h-14 bg-gradient-to-r from-orange-500 to-orange-600 rounded-xl flex items-center justify-center">
                        <i class="fas fa-clock text-white text-xl"></i>
                    </div>
                </div>
            </div>
            <!-- Overtime Summary -->
            <div class="stat-card bg-gradient-to-r from-blue-50 to-blue-100 border-2 border-blue-300 rounded-xl p-5 animate-slide-up" style="animation-delay: 0.2s;">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-sm font-semibold text-blue-700 mb-1">Overtime Work</div>
                        <div class="text-3xl font-bold text-blue-800"><?php echo $overtime_count; ?></div>
                        <div class="text-xs text-blue-600 mt-2">
                            Total: <?php echo $total_overtime_minutes; ?> min | Avg: <?php echo $avg_overtime_minutes; ?> min
                        </div>
                    </div>
                    <div class="w-14 h-14 bg-gradient-to-r from-blue-500 to-blue-600 rounded-xl flex items-center justify-center">
                        <i class="fas fa-moon text-white text-xl"></i>
                    </div>
                </div>
            </div>
            <!-- Work Hours Summary -->
            <div class="stat-card bg-gradient-to-r from-purple-50 to-purple-100 border-2 border-purple-300 rounded-xl p-5 animate-slide-up" style="animation-delay: 0.3s;">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-sm font-semibold text-purple-700 mb-1">Work Hours</div>
                        <div class="text-3xl font-bold text-purple-800"><?php echo number_format($total_work_hours, 1); ?></div>
                        <div class="text-xs text-purple-600 mt-2">
                            Total Hours | Avg: <?php echo $avg_work_hours; ?> hrs/day
                        </div>
                    </div>
                    <div class="w-14 h-14 bg-gradient-to-r from-purple-500 to-purple-600 rounded-xl flex items-center justify-center">
                        <i class="fas fa-business-time text-white text-xl"></i>
                    </div>
                </div>
            </div>
        </div>
        <!-- Detailed Statistics -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- Present Days -->
            <div class="stat-card bg-gradient-to-r from-green-50 to-green-100 border-2 border-green-300 rounded-xl p-4">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-sm font-semibold text-green-700">Present Days</div>
                        <div class="text-2xl font-bold text-green-800"><?php echo $present_count; ?></div>
                    </div>
                    <div class="w-12 h-12 bg-gradient-to-r from-green-500 to-green-600 rounded-xl flex items-center justify-center">
                        <i class="fas fa-check-circle text-white"></i>
                    </div>
                </div>
            </div>
            <!-- Absent Days -->
            <div class="stat-card bg-gradient-to-r from-red-50 to-red-100 border-2 border-red-300 rounded-xl p-4">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-sm font-semibold text-red-700">Absent Days</div>
                        <div class="text-2xl font-bold text-red-800"><?php echo $absent_count; ?></div>
                    </div>
                    <div class="w-12 h-12 bg-gradient-to-r from-red-500 to-red-600 rounded-xl flex items-center justify-center">
                        <i class="fas fa-times-circle text-white"></i>
                    </div>
                </div>
            </div>
            <!-- Early Departures -->
            <div class="stat-card bg-gradient-to-r from-yellow-50 to-yellow-100 border-2 border-yellow-300 rounded-xl p-4">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-sm font-semibold text-yellow-700">Early Departures</div>
                        <div class="text-2xl font-bold text-yellow-800"><?php echo $early_departure_count; ?></div>
                        <div class="text-xs text-yellow-600">
                            Total: <?php echo $total_early_minutes; ?> min
                        </div>
                    </div>
                    <div class="w-12 h-12 bg-gradient-to-r from-yellow-500 to-yellow-600 rounded-xl flex items-center justify-center">
                        <i class="fas fa-running text-white"></i>
                    </div>
                </div>
            </div>
            <!-- Holidays -->
            <div class="stat-card bg-gradient-to-r from-indigo-50 to-indigo-100 border-2 border-indigo-300 rounded-xl p-4">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-sm font-semibold text-indigo-700">Holidays</div>
                        <div class="text-2xl font-bold text-indigo-800"><?php echo $holiday_count; ?></div>
                    </div>
                    <div class="w-12 h-12 bg-gradient-to-r from-indigo-500 to-indigo-600 rounded-xl flex items-center justify-center">
                        <i class="fas fa-umbrella-beach text-white"></i>
                    </div>
                </div>
            </div>
        </div>
        <!-- Attendance Records -->
        <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-purple-100 animate-slide-up" style="animation-delay: 0.4s;">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-xl font-bold text-gray-800 flex items-center">
                    <i class="fas fa-calendar-alt text-primary mr-2"></i>
                    Daily Attendance Details
                </h3>
                <div class="text-sm text-gray-500">
                    Office Hours: <?php echo date('H:i', strtotime($default_start_time)); ?> - <?php echo date('H:i', strtotime($default_end_time)); ?>
                </div>
            </div>
            <?php if (!empty($attendance_data)): ?>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead>
                        <tr class="bg-gradient-to-r from-purple-50 to-purple-100">
                            <th class="px-6 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Date</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Day</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Check-in</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Check-out</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Work Hours</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Time Analysis</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Type</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($attendance_data as $record): 
                            $date_str = $record['attendance_date'];
                            $day_name = date('l', strtotime($date_str));
                            // Safely get calculated fields with defaults
                            $work_hours = isset($record['work_hours']) ? $record['work_hours'] : 0;
                            $late_minutes = isset($record['late_minutes']) ? $record['late_minutes'] : 0;
                            $early_minutes = isset($record['early_minutes']) ? $record['early_minutes'] : 0;
                            $overtime_minutes = isset($record['overtime_minutes']) ? $record['overtime_minutes'] : 0;
                            // Determine status
                            if ($record['status'] == 'upcoming') {
                                $status = 'Upcoming';
                                $status_class = 'bg-gradient-to-r from-indigo-100 to-indigo-50 border-indigo-300 text-indigo-800';
                                $status_icon = 'fas fa-calendar-plus';
                                $type_text = !empty($record['holiday_name']) ? 
                                    $record['holiday_name'] . ' (' . ucfirst($record['holiday_type']) . ')' : 
                                    'Regular Day';
                            } elseif (!empty($record['holiday_name'])) {
                                $status = 'Holiday';
                                $status_class = 'bg-gradient-to-r from-yellow-100 to-yellow-50 border-yellow-300 text-yellow-800';
                                $status_icon = 'fas fa-umbrella-beach';
                                $type_text = $record['holiday_name'] . ' (' . ucfirst($record['holiday_type']) . ')';
                            } elseif ($record['status'] == 'weekend') {
                                $status = 'Weekend';
                                $status_class = 'bg-gradient-to-r from-gray-100 to-gray-50 border-gray-300 text-gray-800';
                                $status_icon = 'fas fa-calendar-times';
                                $type_text = 'Non-working day';
                            } elseif ($record['status'] == 'absent') {
                                $status = 'Absent';
                                $status_class = 'bg-gradient-to-r from-red-100 to-red-50 border-red-300 text-red-800';
                                $status_icon = 'fas fa-times-circle';
                                $type_text = 'Regular Day';
                            } elseif ($record['status'] == 'present') {
                                // Calculate late minutes if not already calculated
                                if (!isset($record['late_minutes']) && !empty($record['attendance_time'])) {
                                    $late_minutes = calculateLateMinutes($record['attendance_time'], $default_start_time);
                                }
                                if ($late_minutes > 0) {
                                    $status = 'Late';
                                    $status_class = 'bg-gradient-to-r from-orange-100 to-orange-50 border-orange-300 text-orange-800';
                                    $status_icon = 'fas fa-clock';
                                } else {
                                    $status = 'Present';
                                    $status_class = 'bg-gradient-to-r from-green-100 to-green-50 border-green-300 text-green-800';
                                    $status_icon = 'fas fa-check-circle';
                                }
                                $type_text = 'Regular Day';
                            } else {
                                $status = 'Unknown';
                                $status_class = 'bg-gradient-to-r from-gray-100 to-gray-50 border-gray-300 text-gray-800';
                                $status_icon = 'fas fa-question-circle';
                                $type_text = 'Regular Day';
                            }
                            // Calculate work duration if check-in and check-out exist
                            $work_display = '-';
                            if ($work_hours > 0) {
                                $work_display = number_format($work_hours, 1) . ' hrs';
                            }
                        ?>
                        <tr class="hover:bg-gray-50 transition-colors">
                            <!-- Date -->
                            <td class="px-6 py-4">
                                <div class="font-semibold text-gray-800">
                                    <?php echo date('M d, Y', strtotime($date_str)); ?>
                                </div>
                            </td>
                            <!-- Day -->
                            <td class="px-6 py-4">
                                <div class="text-sm text-gray-600">
                                    <?php echo $day_name; ?>
                                </div>
                            </td>
                            <!-- Check-in Time -->
                            <td class="px-6 py-4">
                                <?php if (!empty($record['attendance_time'])): ?>
                                <div class="font-medium text-gray-800 time-badge">
                                    <?php echo date('H:i', strtotime($record['attendance_time'])); ?>
                                </div>
                                <div class="text-xs text-gray-500">
                                    <?php echo $record['attendance_type'] == 'manual' ? 'Manual' : 'Auto'; ?>
                                </div>
                                <?php else: ?>
                                <span class="text-gray-400">-</span>
                                <?php endif; ?>
                            </td>
                            <!-- Check-out Time -->
                            <td class="px-6 py-4">
                                <?php if (!empty($record['departure_time'])): ?>
                                <div class="font-medium text-gray-800 time-badge">
                                    <?php echo date('H:i', strtotime($record['departure_time'])); ?>
                                </div>
                                <?php else: ?>
                                <span class="text-gray-400">-</span>
                                <?php endif; ?>
                            </td>
                            <!-- Work Hours -->
                            <td class="px-6 py-4">
                                <div class="font-medium text-gray-800">
                                    <?php echo $work_display; ?>
                                </div>
                            </td>
                            <!-- Status -->
                            <td class="px-6 py-4">
                                <span class="status-badge inline-flex items-center px-3 py-1 rounded-full text-sm font-medium <?php echo $status_class; ?>">
                                    <i class="<?php echo $status_icon; ?> mr-2"></i>
                                    <?php echo $status; ?>
                                </span>
                            </td>
                            <!-- Time Analysis -->
                            <td class="px-6 py-4">
                                <div class="space-y-1">
                                    <?php if ($late_minutes > 0): ?>
                                    <div class="flex items-center text-orange-600 text-sm">
                                        <i class="fas fa-clock mr-2"></i>
                                        <span class="time-badge">Late: <?php echo $late_minutes; ?> min</span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($early_minutes > 0): ?>
                                    <div class="flex items-center text-yellow-600 text-sm">
                                        <i class="fas fa-running mr-2"></i>
                                        <span class="time-badge">Early: <?php echo $early_minutes; ?> min</span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($overtime_minutes > 0): ?>
                                    <div class="flex items-center text-blue-600 text-sm">
                                        <i class="fas fa-moon mr-2"></i>
                                        <span class="time-badge">Overtime: <?php echo $overtime_minutes; ?> min</span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($record['status'] == 'present' && $late_minutes == 0 && $early_minutes == 0 && $overtime_minutes == 0): ?>
                                    <span class="text-green-600 text-sm">
                                        <i class="fas fa-check mr-1"></i> On Time
                                    </span>
                                    <?php endif; ?>
                                    <?php if ($record['status'] != 'present'): ?>
                                    <span class="text-gray-400 text-sm">-</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <!-- Type -->
                            <td class="px-6 py-4">
                                <div class="text-gray-600 text-sm">
                                    <?php echo $type_text; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <!-- Summary Footer -->
            <div class="mt-8 pt-6 border-t border-gray-200">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div class="text-center p-4 bg-gradient-to-r from-green-50 to-green-100 rounded-xl border border-green-200">
                        <div class="text-lg font-bold text-green-700"><?php echo $total_working_days; ?></div>
                        <div class="text-sm text-green-600">Working Days</div>
                    </div>
                    <div class="text-center p-4 bg-gradient-to-r from-blue-50 to-blue-100 rounded-xl border border-blue-200">
                        <div class="text-lg font-bold text-blue-700"><?php echo number_format($total_work_hours, 1); ?> hrs</div>
                        <div class="text-sm text-blue-600">Total Work Hours</div>
                    </div>
                    <div class="text-center p-4 bg-gradient-to-r from-orange-50 to-orange-100 rounded-xl border border-orange-200">
                        <div class="text-lg font-bold text-orange-700"><?php echo $total_late_minutes; ?> min</div>
                        <div class="text-sm text-orange-600">Total Late Time</div>
                    </div>
                    <div class="text-center p-4 bg-gradient-to-r from-purple-50 to-purple-100 rounded-xl border border-purple-200">
                        <div class="text-lg font-bold text-purple-700"><?php echo $total_overtime_minutes; ?> min</div>
                        <div class="text-sm text-purple-600">Total Overtime</div>
                    </div>
                </div>
            </div>
            <?php else: ?>
            <div class="text-center py-12">
                <div class="text-gray-300 text-6xl mb-4">
                    <i class="fas fa-calendar-times"></i>
                </div>
                <h4 class="text-gray-500 font-medium text-xl mb-3">No Attendance Data Available</h4>
                <p class="text-gray-400 mb-6">
                    No attendance records found for the selected employee and period.
                </p>
            </div>
            <?php endif; ?>
        </div>
        <!-- Print/Export Options -->
        <div class="flex justify-center gap-4 mt-8">
            <button onclick="printReport()" 
                    class="px-6 py-3 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl hover:shadow-md transition-all duration-300 font-medium">
                <i class="fas fa-print mr-2"></i>
                Print Report
            </button>
            <button onclick="exportToExcel()" 
                    class="px-6 py-3 bg-gradient-to-r from-green-500 to-green-600 text-white rounded-xl hover:shadow-md transition-all duration-300 font-medium">
                <i class="fas fa-file-excel mr-2"></i>
                Export to Excel
            </button>
        </div>
        <?php elseif ($employee_id): ?>
        <!-- Employee not found message -->
        <div class="text-center py-12">
            <div class="text-gray-300 text-6xl mb-4">
                <i class="fas fa-user-slash"></i>
            </div>
            <h4 class="text-gray-500 font-medium text-xl mb-3">Employee Not Found</h4>
            <p class="text-gray-400 mb-6">
                The selected employee ID "<?php echo htmlspecialchars($employee_id); ?>" was not found in the system.
            </p>
        </div>
        <?php endif; ?>
        <!-- Footer Info -->
        <div class="mt-8 text-center text-gray-500 text-sm">
            <p>
                <i class="fas fa-info-circle mr-2"></i>
                All times are based on 24-hour format. Statistics are calculated based on working days only.
            </p>
            <p class="mt-2">
                Office Hours: <?php echo date('H:i', strtotime($default_start_time)); ?> - <?php echo date('H:i', strtotime($default_end_time)); ?>
                | Generated on: <?php echo date('F j, Y \a\t g:i A'); ?>
            </p>
        </div>
    </div>
    <script>
    // Initialize tooltips and animations
    document.addEventListener('DOMContentLoaded', function() {
        // Add smooth scroll behavior
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });
        // Add animation to status badges on hover
        document.querySelectorAll('.status-badge').forEach(badge => {
            badge.addEventListener('mouseenter', function() {
                this.style.transform = 'scale(1.05)';
            });
            badge.addEventListener('mouseleave', function() {
                this.style.transform = 'scale(1)';
            });
        });
        // Add animation to employee photo on hover
        const employeePhoto = document.querySelector('.employee-photo');
        if (employeePhoto) {
            employeePhoto.addEventListener('mouseenter', function() {
                this.style.transform = 'scale(1.05)';
            });
            employeePhoto.addEventListener('mouseleave', function() {
                this.style.transform = 'scale(1)';
            });
        }
    });
    // Function to print attendance report
    function printReport() {
        window.print();
    }
    // Function to export to Excel (simplified version)
    function exportToExcel() {
        alert('Excel export feature will be implemented soon! For now, you can use the Print function.');
    }
    // Auto-submit when employee is selected (optional)
    const employeeSelect = document.querySelector('select[name="employee_id"]');
    if (employeeSelect) {
        employeeSelect.addEventListener('change', function() {
            if (this.value && document.querySelector('select[name="month"]').value && document.querySelector('select[name="year"]').value) {
                // You can enable auto-submit if desired
                // this.form.submit();
            }
        });
    }
    </script>
</body>
</html>