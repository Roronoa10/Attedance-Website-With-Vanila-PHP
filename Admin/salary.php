<?php
session_start();
// Check if admin is logged in
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../index.php');
    exit();
}
// Include connection
require_once '../connection.php';
// Get salary settings
$settings_sql = "SELECT * FROM salary_settings LIMIT 1";
$settings_result = $conn->query($settings_sql);
$settings = $settings_result->fetch_assoc();
// If no settings, redirect to settings page
if (!$settings) {
    header('Location: salary-setting.php');
    exit();
}
// Get all employees
$employees_sql = "SELECT e.*, 
                  es.basic_salary, es.house_rent, es.medical_allowance, 
                  es.transport_allowance, es.bonus, es.total_salary
                  FROM employees e 
                  LEFT JOIN employee_salary es ON e.employee_id = es.employee_id
                  WHERE e.status = 'active'
                  ORDER BY e.full_name";
$employees_result = $conn->query($employees_sql);
$employees = [];
while ($row = $employees_result->fetch_assoc()) {
    $employees[] = $row;
}
// Get month and year for filtering
$current_month = date('m');
$current_year = date('Y');
$filter_month = isset($_GET['month']) ? intval($_GET['month']) : $current_month;
$filter_year = isset($_GET['year']) ? intval($_GET['year']) : $current_year;
$selected_employee = isset($_GET['employee_id']) ? $_GET['employee_id'] : '';
// Variables for calculation results
$employee = null;
$metrics = null;
$salary_calculation = null;
$existing_salary = null;
$message = null;
$message_type = null;
// Only process calculation if employee is selected
if (isset($_GET['calculate']) && $selected_employee) {
    // ✅ Get global office schedule (single row, no is_default)
    $office_hours_sql = "SELECT * FROM office_hours LIMIT 1";
    $office_result = $conn->query($office_hours_sql);
    $office_hours = $office_result->fetch_assoc();
    $default_start_time = '09:00:00';
    $default_end_time = '17:00:00';
    if ($office_hours) {
        $default_start_time = $office_hours['start_time'];
        $default_end_time = $office_hours['end_time'];
    }

    // ✅ Get working days from office_hours
    $working_days_names = isset($office_hours['working_days']) ? explode(',', $office_hours['working_days']) : ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
    // Map day names to numbers (Mon=1, ..., Sun=7) for use with date('N')
    $dayNameToNum = [
        'Monday' => 1, 'Tuesday' => 2, 'Wednesday' => 3, 'Thursday' => 4,
        'Friday' => 5, 'Saturday' => 6, 'Sunday' => 7
    ];
    $working_day_numbers = array_map(fn($d) => $dayNameToNum[trim($d)] ?? 0, $working_days_names);
    $working_day_numbers = array_filter($working_day_numbers); // remove invalid

    // Get holidays for calculation
    $holidays_sql = "SELECT holiday_date, holiday_name FROM holidays";
    $holidays_result = $conn->query($holidays_sql);
    $holidays = [];
    while ($row = $holidays_result->fetch_assoc()) {
        $holidays[$row['holiday_date']] = $row['holiday_name'];
    }

    // Function to calculate attendance metrics — ✅ FIXED: added $working_day_numbers as parameter
    function calculateAttendanceMetrics($employee_id, $month, $year, $conn, $default_start_time, $default_end_time, $holidays, $working_day_numbers) {
        $metrics = [
            'total_days' => 0,
            'working_days' => 0,
            'present_days' => 0,
            'absent_days' => 0,
            'late_minutes' => 0,
            'late_days' => 0,
            'overtime_minutes' => 0,
            'overtime_days' => 0,
            'holidays' => 0
        ];
        // Get days in month
        $days_in_month = date('t', mktime(0, 0, 0, $month, 1, $year));
        // Get attendance records for the month
        $start_date = "$year-" . str_pad($month, 2, '0', STR_PAD_LEFT) . "-01";
        $end_date = "$year-" . str_pad($month, 2, '0', STR_PAD_LEFT) . "-" . str_pad($days_in_month, 2, '0', STR_PAD_LEFT);
        $sql = "SELECT attendance_date, attendance_time, departure_time FROM attendance 
                WHERE employee_id = ? AND attendance_date BETWEEN ? AND ?
                ORDER BY attendance_date";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sss", $employee_id, $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result();
        $attendance_records = [];
        while ($row = $result->fetch_assoc()) {
            $attendance_records[$row['attendance_date']] = $row;
        }
        $stmt->close();
        // Process each day
        for ($day = 1; $day <= $days_in_month; $day++) {
            $date_str = sprintf("%04d-%02d-%02d", $year, $month, $day);
            $day_of_week = date('N', strtotime($date_str)); // 1=Monday, 7=Sunday
            $metrics['total_days']++;
            // Check if holiday
            if (isset($holidays[$date_str])) {
                $metrics['holidays']++;
                continue;
            }
            // ✅ FIXED: Use DB-configured working days instead of hardcoded Mon–Fri
            if (in_array($day_of_week, $working_day_numbers)) {
                $metrics['working_days']++;
                if (isset($attendance_records[$date_str])) {
                    $record = $attendance_records[$date_str];
                    $metrics['present_days']++;
                    // Calculate late minutes
                    if (!empty($record['attendance_time'])) {
                        $attendance_time = strtotime($record['attendance_time']);
                        $expected_time = strtotime($default_start_time);
                        if ($attendance_time > $expected_time) {
                            $late_minutes = round(($attendance_time - $expected_time) / 60);
                            $metrics['late_minutes'] += $late_minutes;
                            if ($late_minutes > 0) {
                                $metrics['late_days']++;
                            }
                        }
                    }
                    // Calculate overtime
                    if (!empty($record['departure_time'])) {
                        $departure_time = strtotime($record['departure_time']);
                        $expected_end = strtotime($default_end_time);
                        if ($departure_time > $expected_end) {
                            $overtime_minutes = round(($departure_time - $expected_end) / 60);
                            $metrics['overtime_minutes'] += $overtime_minutes;
                            if ($overtime_minutes > 0) {
                                $metrics['overtime_days']++;
                            }
                        }
                    }
                } else {
                    $metrics['absent_days']++;
                }
            }
        }
        return $metrics;
    }

    // Get employee salary details
    $emp_sql = "SELECT e.*, es.* FROM employees e 
                LEFT JOIN employee_salary es ON e.employee_id = es.employee_id
                WHERE e.employee_id = ?";
    $emp_stmt = $conn->prepare($emp_sql);
    $emp_stmt->bind_param("s", $selected_employee);
    $emp_stmt->execute();
    $employee = $emp_stmt->get_result()->fetch_assoc();
    $emp_stmt->close();

    if ($employee) {
        // Get photo path
        $emp_photo = '../uploads/emp/default_employee.jpg';
        if (!empty($employee['photo']) && file_exists('../' . $employee['photo'])) {
            $emp_photo = '../' . $employee['photo'];
        }
        $employee['photo_path'] = $emp_photo;

        // ✅ FIXED: Pass $working_day_numbers to function
        $metrics = calculateAttendanceMetrics(
            $selected_employee, 
            $filter_month, 
            $filter_year, 
            $conn, 
            $default_start_time, 
            $default_end_time, 
            $holidays,
            $working_day_numbers  // ✅ Added missing parameter
        );

        // Calculate auto-calculated values
        $basic_salary = $employee['basic_salary'] ?? 0;
        $house_rent = $employee['house_rent'] ?? 0;
        $medical_allowance = $employee['medical_allowance'] ?? 0;
        $transport_allowance = $employee['transport_allowance'] ?? 0;
        $bonus = $employee['bonus'] ?? 0;
        $total_salary = $basic_salary + $house_rent + $medical_allowance + $transport_allowance + $bonus;

        $late_deduction = $metrics['late_minutes'] * $settings['late_cut_per_minute'];
        $absent_deduction = $metrics['absent_days'] * $settings['absent_cut_per_day'];
        $overtime_addition = $metrics['overtime_minutes'] * $settings['overtime_rate_per_minute'];
        $gross_salary = $total_salary + $overtime_addition - ($late_deduction + $absent_deduction);
        $tax_deduction = ($gross_salary * $settings['tax_percentage']) / 100;
        $pf_deduction = ($total_salary * $settings['provident_fund']) / 100;

        $other_deductions = 0;
        $other_additions = 0;
        $total_deductions = $late_deduction + $absent_deduction + $tax_deduction + $pf_deduction + $other_deductions;
        $total_additions = $overtime_addition + $other_additions;
        $net_salary = $gross_salary - $tax_deduction - $pf_deduction - $other_deductions + $other_additions;

        // Ensure net salary is not negative
        if ($net_salary < 0) {
            $net_salary = 0;
        }

        // Check if salary already given for this month
        $check_sql = "SELECT * FROM salary_given WHERE employee_id = ? AND month = ? AND year = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("sii", $selected_employee, $filter_month, $filter_year);
        $check_stmt->execute();
        $existing_salary = $check_stmt->get_result()->fetch_assoc();
        $check_stmt->close();

        if ($existing_salary) {
            // Use existing salary data from database
            $salary_calculation = [
                'basic_salary' => $existing_salary['basic_salary'],
                'house_rent' => $existing_salary['house_rent'],
                'medical_allowance' => $existing_salary['medical_allowance'],
                'transport_allowance' => $existing_salary['transport_allowance'],
                'bonus' => $existing_salary['bonus'],
                'total_salary' => $existing_salary['total_salary'],
                'late_deduction' => $existing_salary['late_deduction'],
                'absent_deduction' => $existing_salary['absent_deduction'],
                'overtime_addition' => $existing_salary['overtime_addition'],
                'tax_deduction' => $existing_salary['tax_deduction'],
                'pf_deduction' => $existing_salary['pf_deduction'],
                'other_deductions' => $existing_salary['other_deductions'],
                'other_additions' => $existing_salary['other_additions'],
                'total_deductions' => $existing_salary['total_deductions'],
                'total_additions' => $existing_salary['total_additions'],
                'gross_salary' => $existing_salary['gross_salary'],
                'net_salary' => $existing_salary['net_salary'],
                'payment_status' => $existing_salary['payment_status'] ?? 'pending',
                'paid_amount' => $existing_salary['paid_amount'] ?? 0,
                'is_edited' => true
            ];
        } else {
            // Use auto-calculated values
            $salary_calculation = [
                'basic_salary' => $basic_salary,
                'house_rent' => $house_rent,
                'medical_allowance' => $medical_allowance,
                'transport_allowance' => $transport_allowance,
                'bonus' => $bonus,
                'total_salary' => $total_salary,
                'late_deduction' => $late_deduction,
                'absent_deduction' => $absent_deduction,
                'overtime_addition' => $overtime_addition,
                'tax_deduction' => $tax_deduction,
                'pf_deduction' => $pf_deduction,
                'other_deductions' => $other_deductions,
                'other_additions' => $other_additions,
                'total_deductions' => $total_deductions,
                'total_additions' => $total_additions,
                'gross_salary' => $gross_salary,
                'net_salary' => $net_salary,
                'payment_status' => 'pending',
                'paid_amount' => 0,
                'is_edited' => false
            ];
        }
    }
}
// Get months and years for dropdown
$months = [
    ['num' => 1, 'name' => 'January'],
    ['num' => 2, 'name' => 'February'],
    ['num' => 3, 'name' => 'March'],
    ['num' => 4, 'name' => 'April'],
    ['num' => 5, 'name' => 'May'],
    ['num' => 6, 'name' => 'June'],
    ['num' => 7, 'name' => 'July'],
    ['num' => 8, 'name' => 'August'],
    ['num' => 9, 'name' => 'September'],
    ['num' => 10, 'name' => 'October'],
    ['num' => 11, 'name' => 'November'],
    ['num' => 12, 'name' => 'December']
];
$current_year = date('Y');
$years = [];
for ($y = 2020; $y <= $current_year + 1; $y++) {
    $years[] = $y;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Salary - Wall Touch</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#8b5cf6',
                        'primary-light': '#a78bfa',
                        'primary-lighter': '#c4b5fd',
                        secondary: '#10b981',
                        'secondary-light': '#86efac',
                        'secondary-lighter': '#bbf7d0',
                        'light-green': '#d1fae5',
                        'light-purple': '#ede9fe'
                    },
                    animation: {
                        'slide-down': 'slideDown 0.5s ease',
                        'slide-up': 'slideUp 0.5s ease',
                        'fade-in': 'fadeIn 0.5s ease',
                        'bounce-in': 'bounceIn 0.6s ease',
                        'pulse-slow': 'pulse 3s ease-in-out infinite',
                        'float': 'float 6s ease-in-out infinite'
                    },
                    keyframes: {
                        slideDown: {
                            'from': { opacity: '0', transform: 'translateY(-20px)' },
                            'to': { opacity: '1', transform: 'translateY(0)' }
                        },
                        slideUp: {
                            'from': { opacity: '0', transform: 'translateY(20px)' },
                            'to': { opacity: '1', transform: 'translateY(0)' }
                        },
                        fadeIn: {
                            'from': { opacity: '0' },
                            'to': { opacity: '1' }
                        },
                        bounceIn: {
                            '0%': { opacity: '0', transform: 'scale(0.3)' },
                            '50%': { opacity: '1', transform: 'scale(1.05)' },
                            '70%': { transform: 'scale(0.9)' },
                            '100%': { transform: 'scale(1)' }
                        },
                        float: {
                            '0%, 100%': { transform: 'translateY(0)' },
                            '50%': { transform: 'translateY(-10px)' }
                        }
                    }
                }
            }
        }
    </script>
    <style>
        * {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .glass-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        .money-badge {
            font-family: 'Courier New', monospace;
            font-weight: bold;
        }
        .gradient-text {
            background: linear-gradient(135deg, #8b5cf6 0%, #10b981 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .salary-card {
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }
        .salary-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }
        .positive-change {
            background: linear-gradient(135deg, #d1fae5 0%, #bbf7d0 100%);
            border-color: #10b981;
        }
        .negative-change {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            border-color: #ef4444;
        }
        .neutral-change {
            background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
            border-color: #9ca3af;
        }
        .stat-card {
            transition: all 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        @media print {
            .no-print {
                display: none !important;
            }
            body {
                background: white !important;
                color: black !important;
            }
            .glass-card, .salary-card, .stat-card {
                box-shadow: none !important;
                border: 1px solid #ddd !important;
            }
        }
        .calculation-note {
            font-size: 0.75rem;
            color: #6b7280;
            margin-top: 0.25rem;
        }
    </style>
</head>
<body class="bg-gradient-to-br from-light-green to-light-purple min-h-screen">
    <!-- Animated Background -->
    <div class="fixed inset-0 overflow-hidden -z-10">
        <div class="absolute w-80 h-80 rounded-full bg-gradient-to-r from-green-200/20 to-emerald-200/10 -top-40 -left-40 animate-float"></div>
        <div class="absolute w-96 h-96 rounded-full bg-gradient-to-r from-purple-200/20 to-pink-200/10 -bottom-48 -right-48 animate-float" style="animation-delay: -3s;"></div>
        <div class="absolute w-64 h-64 rounded-full bg-gradient-to-r from-blue-200/10 to-cyan-200/10 top-1/4 right-1/4 animate-float" style="animation-delay: -1.5s;"></div>
    </div>
    <!-- Main Container -->
    <div class="container mx-auto px-4 py-8 max-w-7xl">
        <!-- Header -->
        <div class="bg-white rounded-2xl shadow-xl p-6 mb-8 animate-slide-down border border-purple-100">
            <div class="flex flex-col md:flex-row items-center justify-between gap-6">
                <div class="flex items-center gap-4">
                    <a href="dashboard.php" 
                       class="w-12 h-12 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl flex items-center justify-center hover:shadow-lg hover:-translate-x-1 transition-all duration-300 shadow-md">
                        <i class="fas fa-arrow-left"></i>
                    </a>
                    <a href="salary-setting.php"
                       class="w-12 h-12 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl flex items-center justify-center hover:shadow-lg hover:-translate-x-1 transition-all duration-300 shadow-md"
                       title="Salary Settings">
                        <i class="fas fa-cog"></i>
                    </a>
                </div>
                <div class="text-center flex-1">
                    <h1 class="text-3xl md:text-4xl font-bold text-transparent bg-gradient-to-r from-primary to-emerald-600 bg-clip-text">
                        Employee Salary Management
                    </h1>
                    <p class="text-gray-600 mt-2">View and calculate employee salaries</p>
                </div>
                <div class="flex items-center gap-3">
                    <span class="px-4 py-2 bg-gradient-to-r from-primary/10 to-purple-100 text-primary rounded-lg font-semibold border border-purple-200">
                        <i class="fas fa-money-bill-wave mr-2"></i>
                        Salary Portal
                    </span>
                </div>
            </div>
        </div>
        <!-- Success/Error Message -->
        <?php if (isset($message)): ?>
        <div class="mb-8 animate-slide-up">
            <div class="<?php echo $message_type == 'success' ? 'bg-gradient-to-r from-green-50 to-emerald-100 border-l-4 border-green-500 text-green-700' : 'bg-gradient-to-r from-red-50 to-red-100 border-l-4 border-red-500 text-red-700'; ?> p-4 rounded-lg shadow">
                <div class="flex items-center">
                    <i class="<?php echo $message_type == 'success' ? 'fas fa-check-circle' : 'fas fa-exclamation-circle'; ?> mr-3"></i>
                    <span><?php echo $message; ?></span>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <!-- Search Section -->
        <div class="bg-white rounded-2xl shadow-xl p-6 mb-8 animate-slide-up border border-purple-100">
            <h3 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
                <i class="fas fa-search text-primary mr-2"></i>
                Select Employee & Period
            </h3>
            <form method="GET" action="" class="space-y-6">
                <input type="hidden" name="calculate" value="1">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <!-- Employee Selection -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="fas fa-user text-purple-500 mr-2"></i>
                            Select Employee
                        </label>
                        <select name="employee_id" required
                                class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300">
                            <option value="">-- Select Employee --</option>
                            <?php foreach ($employees as $emp): ?>
                            <option value="<?php echo $emp['employee_id']; ?>" 
                                    <?php echo $selected_employee == $emp['employee_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($emp['employee_id'] . ' - ' . $emp['full_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- Month Selection -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="fas fa-calendar-alt text-purple-500 mr-2"></i>
                            Select Month
                        </label>
                        <select name="month" required
                                class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300">
                            <?php foreach ($months as $month): ?>
                            <option value="<?php echo $month['num']; ?>" 
                                    <?php echo $filter_month == $month['num'] ? 'selected' : ''; ?>>
                                <?php echo $month['name']; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- Year Selection -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="fas fa-calendar text-purple-500 mr-2"></i>
                            Select Year
                        </label>
                        <select name="year" required
                                class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300">
                            <?php foreach ($years as $year): ?>
                            <option value="<?php echo $year; ?>" 
                                    <?php echo $filter_year == $year ? 'selected' : ''; ?>>
                                <?php echo $year; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="text-center pt-4">
                    <button type="submit" 
                            name="calculate"
                            class="px-8 py-3 bg-gradient-to-r from-primary to-purple-700 text-white font-bold rounded-xl hover:shadow-lg hover:-translate-y-1 transition-all duration-300 shadow-md animate-pulse-slow">
                        <i class="fas fa-calculator mr-2"></i>
                        Calculate Salary
                    </button>
                </div>
            </form>
        </div>
        <?php if (isset($employee) && isset($metrics) && isset($salary_calculation)): 
            $month = $filter_month;
            $year = $filter_year;
        ?>
        <!-- Salary Calculation Results -->
        <div class="space-y-8" id="salaryResults">
            <!-- Employee Info -->
            <div class="bg-white rounded-2xl shadow-xl p-6 border border-purple-100 animate-bounce-in">
                <div class="flex flex-col md:flex-row items-center justify-between gap-6">
                    <div class="flex items-center">
                        <div class="relative">
                            <img src="<?php echo $employee['photo_path']; ?>" 
                                 alt="<?php echo htmlspecialchars($employee['full_name']); ?>" 
                                 class="w-20 h-20 rounded-xl object-cover border-4 border-purple-200">
                            <div class="absolute -bottom-2 -right-2 w-10 h-10 bg-gradient-to-r from-primary to-purple-600 rounded-full flex items-center justify-center">
                                <i class="fas fa-user text-white"></i>
                            </div>
                        </div>
                        <div class="ml-6">
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo htmlspecialchars($employee['full_name']); ?></h3>
                            <div class="flex flex-wrap gap-3 mt-2">
                                <span class="px-3 py-1 bg-gradient-to-r from-purple-100 to-purple-50 text-purple-700 rounded-lg text-sm font-medium">
                                    <i class="fas fa-id-card mr-1"></i>
                                    ID: <?php echo htmlspecialchars($employee['employee_id']); ?>
                                </span>
                                <span class="px-3 py-1 bg-gradient-to-r from-green-100 to-green-50 text-green-700 rounded-lg text-sm font-medium">
                                    <i class="fas fa-calendar mr-1"></i>
                                    Period: <?php echo date('F Y', strtotime($year . '-' . $month . '-01')); ?>
                                </span>
                                <?php if ($salary_calculation['is_edited']): ?>
                                <span class="px-3 py-1 bg-gradient-to-r from-green-100 to-green-50 text-green-700 rounded-lg text-sm font-medium">
                                    <i class="fas fa-save mr-1"></i>
                                    Saved to Database
                                </span>
                                <span class="px-3 py-1 bg-gradient-to-r from-blue-100 to-blue-50 text-blue-700 rounded-lg text-sm font-medium">
                                    <i class="fas fa-money-check mr-1"></i>
                                    Status: <?php echo ucfirst(str_replace('_', ' ', $salary_calculation['payment_status'])); ?>
                                </span>
                                <?php if ($salary_calculation['paid_amount'] > 0): ?>
                                <span class="px-3 py-1 bg-gradient-to-r from-emerald-100 to-emerald-50 text-emerald-700 rounded-lg text-sm font-medium">
                                    <i class="fas fa-check-circle mr-1"></i>
                                    Paid: ৳<?php echo number_format($salary_calculation['paid_amount'], 2); ?>
                                </span>
                                <?php endif; ?>
                                <?php else: ?>
                                <span class="px-3 py-1 bg-gradient-to-r from-orange-100 to-orange-50 text-orange-700 rounded-lg text-sm font-medium">
                                    <i class="fas fa-calculator mr-1"></i>
                                    Auto-calculated (Not Saved)
                                </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="text-right">
                        <div class="text-4xl font-bold gradient-text mb-2">
                            ৳<?php echo number_format($salary_calculation['net_salary'], 2); ?>
                        </div>
                        <div class="text-sm text-gray-500">Net Payable Amount</div>
                        <?php if (!$salary_calculation['is_edited']): ?>
                        <div class="text-xs text-orange-600 mt-1">
                            <i class="fas fa-exclamation-circle"></i> Go to edit page to save in database
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <!-- Edit Button -->
                <div class="mt-6 pt-6 border-t border-gray-200">
                    <div class="flex justify-end">
                        <a href="edit-salary.php?employee_id=<?php echo $employee['employee_id']; ?>&month=<?php echo $month; ?>&year=<?php echo $year; ?>&calculate=1"
                           class="px-6 py-3 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl hover:shadow-lg hover:-translate-y-1 transition-all duration-300 font-medium shadow-md">
                            <i class="fas fa-edit mr-2"></i>
                            Edit & Save Salary
                        </a>
                    </div>
                </div>
            </div>
            <!-- Attendance Metrics -->
            <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-5 gap-4">
                <!-- Working Days -->
                <div class="stat-card bg-gradient-to-r from-blue-50 to-blue-100 border-2 border-blue-300 rounded-xl p-4 text-center">
                    <div class="text-2xl font-bold text-blue-700"><?php echo $metrics['working_days']; ?></div>
                    <div class="text-sm font-semibold text-blue-600">Working Days</div>
                    <div class="text-xs text-gray-500 mt-1">Total</div>
                </div>
                <!-- Present Days -->
                <div class="stat-card bg-gradient-to-r from-green-50 to-green-100 border-2 border-green-300 rounded-xl p-4 text-center">
                    <div class="text-2xl font-bold text-green-700"><?php echo $metrics['present_days']; ?></div>
                    <div class="text-sm font-semibold text-green-600">Present Days</div>
                    <div class="text-xs text-gray-500 mt-1"><?php echo round(($metrics['present_days'] / max($metrics['working_days'], 1)) * 100); ?>%</div>
                </div>
                <!-- Absent Days -->
                <div class="stat-card bg-gradient-to-r from-red-50 to-red-100 border-2 border-red-300 rounded-xl p-4 text-center">
                    <div class="text-2xl font-bold text-red-700"><?php echo $metrics['absent_days']; ?></div>
                    <div class="text-sm font-semibold text-red-600">Absent Days</div>
                    <div class="text-xs text-gray-500 mt-1"><?php echo $metrics['absent_days']; ?> days</div>
                </div>
                <!-- Late Minutes -->
                <div class="stat-card bg-gradient-to-r from-orange-50 to-orange-100 border-2 border-orange-300 rounded-xl p-4 text-center">
                    <div class="text-2xl font-bold text-orange-700"><?php echo $metrics['late_minutes']; ?></div>
                    <div class="text-sm font-semibold text-orange-600">Late Minutes</div>
                    <div class="text-xs text-gray-500 mt-1"><?php echo $metrics['late_minutes']; ?> mins</div>
                </div>
                <!-- Overtime Minutes -->
                <div class="stat-card bg-gradient-to-r from-purple-50 to-purple-100 border-2 border-purple-300 rounded-xl p-4 text-center">
                    <div class="text-2xl font-bold text-purple-700"><?php echo $metrics['overtime_minutes']; ?></div>
                    <div class="text-sm font-semibold text-purple-600">Overtime Minutes</div>
                    <div class="text-xs text-gray-500 mt-1"><?php echo $metrics['overtime_minutes']; ?> mins</div>
                </div>
            </div>
            <!-- Salary Preview -->
            <div class="bg-white rounded-2xl shadow-xl p-6 border border-purple-100">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-xl font-bold text-gray-800 flex items-center">
                        <i class="fas fa-eye text-primary mr-2"></i>
                        Salary Preview (Read Only)
                    </h3>
                    <div class="flex gap-2">
                        <?php if (!$salary_calculation['is_edited']): ?>
                        <span class="px-3 py-1 bg-gradient-to-r from-orange-100 to-orange-50 text-orange-700 rounded-lg text-sm font-medium">
                            <i class="fas fa-calculator mr-1"></i>
                            Auto-calculated Values
                        </span>
                        <?php else: ?>
                        <span class="px-3 py-1 bg-gradient-to-r from-green-100 to-green-50 text-green-700 rounded-lg text-sm font-medium">
                            <i class="fas fa-save mr-1"></i>
                            Saved Values
                        </span>
                        <?php endif; ?>
                        <span class="px-3 py-1 bg-gradient-to-r from-blue-100 to-blue-50 text-blue-700 rounded-lg text-sm font-medium">
                            <i class="fas fa-eye mr-1"></i>
                            View Only
                        </span>
                    </div>
                </div>
                <!-- Salary Components -->
                <div class="bg-gradient-to-r from-purple-50 to-purple-100 rounded-xl p-5 border border-purple-300 mb-6">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <label class="block text-lg font-bold text-purple-700 mb-1">
                                <i class="fas fa-layer-group mr-2"></i>
                                Salary Components
                            </label>
                            <p class="text-sm text-purple-600">View salary breakdown</p>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                        <!-- Basic Salary -->
                        <div class="space-y-2">
                            <label class="block text-sm font-medium text-gray-700">
                                Basic Salary
                            </label>
                            <div class="relative">
                                <div class="w-full px-4 py-2 bg-white border border-purple-200 rounded-lg">
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-500">৳</span>
                                        <span class="font-bold text-purple-800"><?php echo number_format($salary_calculation['basic_salary'], 2); ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- House Rent -->
                        <div class="space-y-2">
                            <label class="block text-sm font-medium text-gray-700">
                                House Rent
                            </label>
                            <div class="relative">
                                <div class="w-full px-4 py-2 bg-white border border-purple-200 rounded-lg">
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-500">৳</span>
                                        <span class="font-bold text-purple-800"><?php echo number_format($salary_calculation['house_rent'], 2); ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- Medical Allowance -->
                        <div class="space-y-2">
                            <label class="block text-sm font-medium text-gray-700">
                                Medical Allowance
                            </label>
                            <div class="relative">
                                <div class="w-full px-4 py-2 bg-white border border-purple-200 rounded-lg">
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-500">৳</span>
                                        <span class="font-bold text-purple-800"><?php echo number_format($salary_calculation['medical_allowance'], 2); ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- Transport Allowance -->
                        <div class="space-y-2">
                            <label class="block text-sm font-medium text-gray-700">
                                Transport Allowance
                            </label>
                            <div class="relative">
                                <div class="w-full px-4 py-2 bg-white border border-purple-200 rounded-lg">
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-500">৳</span>
                                        <span class="font-bold text-purple-800"><?php echo number_format($salary_calculation['transport_allowance'], 2); ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- Bonus -->
                        <div class="space-y-2">
                            <label class="block text-sm font-medium text-gray-700">
                                Bonus
                            </label>
                            <div class="relative">
                                <div class="w-full px-4 py-2 bg-white border border-purple-200 rounded-lg">
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-500">৳</span>
                                        <span class="font-bold text-purple-800"><?php echo number_format($salary_calculation['bonus'], 2); ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Total Salary Display -->
                    <div class="pt-4 border-t border-purple-300 mt-4">
                        <div class="flex justify-between items-center">
                            <div class="text-lg font-semibold text-purple-700">
                                Total Salary
                            </div>
                            <div class="text-xl money-badge text-purple-800 font-bold">
                                ৳<?php echo number_format($salary_calculation['total_salary'], 2); ?>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Deductions and Additions -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Deductions -->
                    <div class="salary-card negative-change rounded-2xl p-6">
                        <h4 class="text-xl font-bold text-red-700 mb-6 flex items-center">
                            <i class="fas fa-minus-circle mr-2"></i>
                            Salary Deductions
                        </h4>
                        <div class="space-y-4">
                            <!-- Late Deduction -->
                            <div class="space-y-2">
                                <label class="block text-sm font-medium text-gray-700">
                                    <i class="fas fa-clock text-red-500 mr-2"></i>
                                    Late Arrival Deduction
                                </label>
                                <div class="w-full px-4 py-2 bg-white border border-red-200 rounded-lg">
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-500">৳</span>
                                        <span class="font-bold text-red-800"><?php echo number_format($salary_calculation['late_deduction'], 2); ?></span>
                                    </div>
                                </div>
                                <div class="calculation-note">
                                    = <?php echo $metrics['late_minutes']; ?> mins × ৳<?php echo $settings['late_cut_per_minute']; ?>/min
                                </div>
                            </div>
                            <!-- Absent Deduction -->
                            <div class="space-y-2">
                                <label class="block text-sm font-medium text-gray-700">
                                    <i class="fas fa-user-slash text-red-500 mr-2"></i>
                                    Absent Days Deduction
                                </label>
                                <div class="w-full px-4 py-2 bg-white border border-red-200 rounded-lg">
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-500">৳</span>
                                        <span class="font-bold text-red-800"><?php echo number_format($salary_calculation['absent_deduction'], 2); ?></span>
                                    </div>
                                </div>
                                <div class="calculation-note">
                                    = <?php echo $metrics['absent_days']; ?> days × ৳<?php echo $settings['absent_cut_per_day']; ?>/day
                                </div>
                            </div>
                            <!-- Tax Deduction -->
                            <div class="space-y-2">
                                <label class="block text-sm font-medium text-gray-700">
                                    <i class="fas fa-percentage text-red-500 mr-2"></i>
                                    Tax Deduction
                                </label>
                                <div class="w-full px-4 py-2 bg-white border border-red-200 rounded-lg">
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-500">৳</span>
                                        <span class="font-bold text-red-800"><?php echo number_format($salary_calculation['tax_deduction'], 2); ?></span>
                                    </div>
                                </div>
                                <div class="calculation-note">
                                    = <?php echo $settings['tax_percentage']; ?>% of Gross Salary
                                </div>
                            </div>
                            <!-- PF Deduction -->
                            <div class="space-y-2">
                                <label class="block text-sm font-medium text-gray-700">
                                    <i class="fas fa-piggy-bank text-red-500 mr-2"></i>
                                    Provident Fund
                                </label>
                                <div class="w-full px-4 py-2 bg-white border border-red-200 rounded-lg">
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-500">৳</span>
                                        <span class="font-bold text-red-800"><?php echo number_format($salary_calculation['pf_deduction'], 2); ?></span>
                                    </div>
                                </div>
                                <div class="calculation-note">
                                    = <?php echo $settings['provident_fund']; ?>% of Total Salary
                                </div>
                            </div>
                            <!-- Other Deductions -->
                            <?php if ($salary_calculation['other_deductions'] > 0): ?>
                            <div class="space-y-2">
                                <label class="block text-sm font-medium text-gray-700">
                                    <i class="fas fa-minus text-red-500 mr-2"></i>
                                    Other Deductions
                                </label>
                                <div class="w-full px-4 py-2 bg-white border border-red-200 rounded-lg">
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-500">৳</span>
                                        <span class="font-bold text-red-800"><?php echo number_format($salary_calculation['other_deductions'], 2); ?></span>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            <!-- Total Deductions Display -->
                            <div class="pt-4 border-t border-red-300 mt-4">
                                <div class="flex justify-between items-center">
                                    <div class="text-lg font-semibold text-red-700">
                                        Total Deductions
                                    </div>
                                    <div class="text-xl money-badge text-red-800 font-bold">
                                        -৳<?php echo number_format($salary_calculation['total_deductions'], 2); ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Additions -->
                    <div class="salary-card positive-change rounded-2xl p-6">
                        <h4 class="text-xl font-bold text-green-700 mb-6 flex items-center">
                            <i class="fas fa-plus-circle mr-2"></i>
                            Salary Additions
                        </h4>
                        <div class="space-y-4">
                            <!-- Overtime Addition -->
                            <div class="space-y-2">
                                <label class="block text-sm font-medium text-gray-700">
                                    <i class="fas fa-moon text-green-500 mr-2"></i>
                                    Overtime Addition
                                </label>
                                <div class="w-full px-4 py-2 bg-white border border-green-200 rounded-lg">
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-500">৳</span>
                                        <span class="font-bold text-green-800"><?php echo number_format($salary_calculation['overtime_addition'], 2); ?></span>
                                    </div>
                                </div>
                                <div class="calculation-note">
                                    = <?php echo $metrics['overtime_minutes']; ?> mins × ৳<?php echo $settings['overtime_rate_per_minute']; ?>/min
                                </div>
                            </div>
                            <!-- Other Additions -->
                            <?php if ($salary_calculation['other_additions'] > 0): ?>
                            <div class="space-y-2">
                                <label class="block text-sm font-medium text-gray-700">
                                    <i class="fas fa-plus text-green-500 mr-2"></i>
                                    Other Additions
                                </label>
                                <div class="w-full px-4 py-2 bg-white border border-green-200 rounded-lg">
                                    <div class="flex justify-between items-center">
                                        <span class="text-gray-500">৳</span>
                                        <span class="font-bold text-green-800"><?php echo number_format($salary_calculation['other_additions'], 2); ?></span>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            <!-- Total Additions Display -->
                            <div class="pt-4 border-t border-green-300 mt-4">
                                <div class="flex justify-between items-center">
                                    <div class="text-lg font-semibold text-green-700">
                                        Total Additions
                                    </div>
                                    <div class="text-xl money-badge text-green-800 font-bold">
                                        +৳<?php echo number_format($salary_calculation['total_additions'], 2); ?>
                                    </div>
                                </div>
                            </div>
                            <!-- Gross Salary Display -->
                            <div class="pt-4 border-t border-green-300">
                                <div class="flex justify-between items-center">
                                    <div class="text-lg font-semibold text-blue-700">
                                        Gross Salary
                                    </div>
                                    <div class="text-xl money-badge text-blue-800 font-bold">
                                        ৳<?php echo number_format($salary_calculation['gross_salary'], 2); ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Final Summary -->
                <div class="salary-card neutral-change rounded-2xl p-6 mt-6">
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        <!-- Notes Section -->
                        <?php if (isset($existing_salary['override_notes']) && !empty($existing_salary['override_notes'])): ?>
                        <div>
                            <h4 class="text-lg font-bold text-yellow-700 mb-4 flex items-center">
                                <i class="fas fa-sticky-note mr-2"></i>
                                Notes
                            </h4>
                            <div class="w-full px-4 py-3 bg-yellow-50 border-2 border-yellow-200 rounded-lg">
                                <?php echo nl2br(htmlspecialchars($existing_salary['override_notes'])); ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        <!-- Final Calculation -->
                        <div>
                            <h4 class="text-lg font-bold text-primary mb-4 flex items-center">
                                <i class="fas fa-calculator mr-2"></i>
                                Final Calculation
                            </h4>
                            <div class="space-y-3">
                                <div class="flex justify-between items-center">
                                    <div class="text-gray-700">
                                        <i class="fas fa-layer-group text-primary mr-2"></i>
                                        Gross Salary
                                    </div>
                                    <div class="money-badge text-gray-800 font-bold">
                                        ৳<?php echo number_format($salary_calculation['gross_salary'], 2); ?>
                                    </div>
                                </div>
                                <div class="flex justify-between items-center">
                                    <div class="text-gray-700">
                                        <i class="fas fa-minus text-red-500 mr-2"></i>
                                        Total Deductions
                                    </div>
                                    <div class="money-badge text-red-600 font-bold">
                                        -৳<?php echo number_format($salary_calculation['total_deductions'], 2); ?>
                                    </div>
                                </div>
                                <div class="pt-3 border-t border-gray-300">
                                    <div class="flex justify-between items-center">
                                        <div class="text-xl font-semibold text-primary">
                                            Net Payable Salary
                                        </div>
                                        <div class="text-2xl money-badge gradient-text font-bold">
                                            ৳<?php echo number_format($salary_calculation['net_salary'], 2); ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <!-- Action Buttons -->
                            <div class="pt-6 border-t border-gray-300">
                                <a href="edit-salary.php?employee_id=<?php echo $employee['employee_id']; ?>&month=<?php echo $month; ?>&year=<?php echo $year; ?>&calculate=1"
                                   class="w-full px-4 py-3 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl hover:shadow-lg hover:-translate-y-1 transition-all duration-300 font-medium flex items-center justify-center shadow-md">
                                    <i class="fas fa-edit mr-2"></i>
                                    Edit & Save Salary
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <script>
        // Add animations and interactions
        document.addEventListener('DOMContentLoaded', function() {
            // Animate cards on hover
            const salaryCards = document.querySelectorAll('.salary-card');
            salaryCards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-8px)';
                    this.style.boxShadow = '0 25px 50px rgba(0, 0, 0, 0.15)';
                });
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(-5px)';
                    this.style.boxShadow = '0 20px 40px rgba(0, 0, 0, 0.1)';
                });
            });
            // Animate stat cards
            const statCards = document.querySelectorAll('.stat-card');
            statCards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-3px)';
                    this.style.boxShadow = '0 10px 25px rgba(0, 0, 0, 0.1)';
                });
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                    this.style.boxShadow = 'none';
                });
            });
        });
    </script>
</body>
</html>
<?php
// ✅ Fixed: moved $conn->close() to the very end — after all PHP logic
if ($conn) {
    $conn->close();
}
?>