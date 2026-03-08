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
// Get month and year for filtering
$current_month = date('m');
$current_year = date('Y');
$month = isset($_GET['month']) ? intval($_GET['month']) : $current_month;
$year = isset($_GET['year']) ? intval($_GET['year']) : $current_year;
$selected_employee = isset($_GET['employee_id']) ? $_GET['employee_id'] : '';
// Variables
$employee = null;
$metrics = null;
$calculated_values = null;
$existing_salary = null;
$message = null;
$message_type = null;
$show_payment_modal = false;
// Handle salary save with payment
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_with_payment'])) {
    error_log("Starting salary save with payment process...");
    $employee_id = $_POST['employee_id'];
    $employee_name = $_POST['employee_name'];
    $month = $_POST['month'];
    $year = $_POST['year'];
    // Get posted values
    $basic_salary = floatval($_POST['basic_salary']);
    $house_rent = floatval($_POST['house_rent']);
    $medical_allowance = floatval($_POST['medical_allowance']);
    $transport_allowance = floatval($_POST['transport_allowance']);
    $bonus = floatval($_POST['bonus']);
    $total_salary = $basic_salary + $house_rent + $medical_allowance + $transport_allowance + $bonus;
    $late_deduction = floatval($_POST['late_deduction']);
    $absent_deduction = floatval($_POST['absent_deduction']);
    $overtime_addition = floatval($_POST['overtime_addition']);
    $tax_deduction = floatval($_POST['tax_deduction']);
    $pf_deduction = floatval($_POST['pf_deduction']);
    $other_deductions = floatval($_POST['other_deductions']);
    $other_additions = floatval($_POST['other_additions']);
    $override_notes = $_POST['override_notes'] ?? '';
    // Payment details
    $payment_status = $_POST['payment_status'];
    $paid_amount = floatval($_POST['paid_amount']);
    $payment_method = $_POST['payment_method'];
    $payment_date = $_POST['payment_date'];
    $payment_notes = $_POST['payment_notes'] ?? '';
    // Calculate totals
    $total_deductions = $late_deduction + $absent_deduction + $tax_deduction + $pf_deduction + $other_deductions;
    $total_additions = $overtime_addition + $other_additions;
    // Calculate gross and net salary
    $gross_salary = $total_salary + $total_additions - ($late_deduction + $absent_deduction);
    $net_salary = $gross_salary - $tax_deduction - $pf_deduction - $other_deductions + $other_additions;
    // Ensure net salary is not negative
    if ($net_salary < 0) {
        $net_salary = 0;
    }
    // Check if paid amount is valid
    if ($paid_amount > $net_salary) {
        $paid_amount = $net_salary;
    }
    error_log("Saving salary with payment: $payment_status, Amount: $paid_amount");
    // Check if record already exists
    $check_sql = "SELECT id FROM salary_given WHERE employee_id = ? AND month = ? AND year = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("sii", $employee_id, $month, $year);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    if ($check_result->num_rows > 0) {
       // Update existing record
error_log("Record exists, updating...");
$row = $check_result->fetch_assoc();
$sql = "UPDATE salary_given SET 
        basic_salary = ?,
        house_rent = ?,
        medical_allowance = ?,
        transport_allowance = ?,
        bonus = ?,
        total_salary = ?,
        late_deduction = ?,
        absent_deduction = ?,
        overtime_addition = ?,
        tax_deduction = ?,
        pf_deduction = ?,
        other_deductions = ?,
        other_additions = ?,
        total_deductions = ?,
        total_additions = ?,
        gross_salary = ?,
        net_salary = ?,
        override_notes = ?,
        payment_status = ?,
        paid_amount = ?,
        payment_method = ?,
        payment_date = ?,
        payment_notes = ?,
        payment_updated_at = NOW(),
        updated_at = NOW()
        WHERE id = ?";
$stmt = $conn->prepare($sql);
// ✅ CORRECT: 17 d's (fields 1-17) + ss (18-19) + d (20) + sss (21-23) + i (24) = 24
$stmt->bind_param("dddddddddddddddddssdsssi", 
    $basic_salary,        // 1  d
    $house_rent,          // 2  d
    $medical_allowance,   // 3  d
    $transport_allowance, // 4  d
    $bonus,               // 5  d
    $total_salary,        // 6  d
    $late_deduction,      // 7  d
    $absent_deduction,    // 8  d
    $overtime_addition,   // 9  d
    $tax_deduction,       //10  d
    $pf_deduction,        //11  d
    $other_deductions,    //12  d
    $other_additions,     //13  d
    $total_deductions,    //14  d
    $total_additions,     //15  d
    $gross_salary,        //16  d
    $net_salary,          //17  d
    $override_notes,      //18  s
    $payment_status,      //19  s
    $paid_amount,         //20  d
    $payment_method,      //21  s
    $payment_date,        //22  s
    $payment_notes,       //23  s
    $row['id']            //24  i
);
    } else {
        // Insert new record
error_log("No record exists, inserting new...");
$sql = "INSERT INTO salary_given (
    employee_id, employee_name, month, year,
    basic_salary, house_rent, medical_allowance, transport_allowance, bonus, total_salary,
    late_deduction, absent_deduction, overtime_addition,
    tax_deduction, pf_deduction, other_deductions, other_additions,
    total_deductions, total_additions, gross_salary, net_salary,
    override_notes, payment_status, paid_amount, payment_method, payment_date, payment_notes
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
$stmt = $conn->prepare($sql);
// ✅ CORRECT: ssii + 17d + ss + d + sss = 2+2+17+2+1+3 = 27
$types = "ssii" . str_repeat("d", 17) . "ssdsss";
$stmt->bind_param($types, 
    $employee_id, $employee_name, $month, $year,
    $basic_salary, $house_rent, $medical_allowance, $transport_allowance, $bonus,
    $total_salary, $late_deduction, $absent_deduction, $overtime_addition,
    $tax_deduction, $pf_deduction, $other_deductions, $other_additions,
    $total_deductions, $total_additions, $gross_salary, $net_salary,
    $override_notes, $payment_status, $paid_amount, $payment_method, $payment_date, $payment_notes
);
    }
    if ($stmt->execute()) {
        $message = "Salary details saved successfully with payment information!";
        $message_type = "success";
        error_log("Salary saved successfully with payment!");
        // Get the saved salary data
        $saved_id = $check_result->num_rows > 0 ? $row['id'] : $stmt->insert_id;
        $get_saved_sql = "SELECT * FROM salary_given WHERE id = ?";
        $get_stmt = $conn->prepare($get_saved_sql);
        $get_stmt->bind_param("i", $saved_id);
        $get_stmt->execute();
        $existing_salary = $get_stmt->get_result()->fetch_assoc();
        $get_stmt->close();
    } else {
        $message = "Failed to save salary details: " . $stmt->error;
        $message_type = "error";
        error_log("Save failed: " . $stmt->error);
    }
    if (isset($stmt)) $stmt->close();
    if (isset($check_stmt)) $check_stmt->close();
}
// Only process calculation if employee is selected
if (isset($_GET['calculate']) && $selected_employee) {
    // ✅ Get global office schedule (single row, no is_default)
   // ✅ Get global office schedule (single row, no is_default)
$office_hours_sql = "SELECT start_time, end_time, working_days FROM office_hours LIMIT 1";
$office_result = $conn->query($office_hours_sql);
$office_hours = $office_result ? $office_result->fetch_assoc() : null;

// ✅ Safe defaults
$default_start_time = '09:00:00';
$default_end_time = '17:00:00';
$working_days_names = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

if ($office_hours) {
    $default_start_time = $office_hours['start_time'] ?? '09:00:00';
    $default_end_time = $office_hours['end_time'] ?? '17:00:00';
    if (!empty($office_hours['working_days'])) {
        $working_days_names = array_map('trim', explode(',', $office_hours['working_days']));
    }
}

// ✅ Convert day names → numbers (Mon=1, ..., Sun=7)
$dayNameToNum = [
    'Monday' => 1, 'Tuesday' => 2, 'Wednesday' => 3, 'Thursday' => 4,
    'Friday' => 5, 'Saturday' => 6, 'Sunday' => 7
];
$working_day_numbers = array_map(fn($d) => $dayNameToNum[$d] ?? 0, $working_days_names);
$working_day_numbers = array_filter($working_day_numbers);
$working_day_numbers = is_array($working_day_numbers) ? $working_day_numbers : [];


    // Get holidays for calculation
    $holidays_sql = "SELECT holiday_date, holiday_name FROM holidays";
    $holidays_result = $conn->query($holidays_sql);
    $holidays = [];
    while ($row = $holidays_result->fetch_assoc()) {
        $holidays[$row['holiday_date']] = $row['holiday_name'];
    }
    // ✅ Function now accepts $working_day_numbers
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
            // ✅ Use DB-configured working days instead of hardcoded Mon-Fri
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
        // ✅ Pass $working_day_numbers to function
        $metrics = calculateAttendanceMetrics(
            $selected_employee, 
            $month, 
            $year, 
            $conn, 
            $default_start_time, 
            $default_end_time, 
            $holidays,
            $working_day_numbers  // ✅ Fixed: was missing
        );
        // Calculate auto-calculated values for reference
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
        // Store calculated values for reference
        $calculated_values = [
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
            'net_salary' => $net_salary
        ];
        // Check if salary already given for this month
        $check_sql = "SELECT * FROM salary_given WHERE employee_id = ? AND month = ? AND year = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("sii", $selected_employee, $month, $year);
        $check_stmt->execute();
        $existing_salary = $check_stmt->get_result()->fetch_assoc();
        $check_stmt->close();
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
    <title>Edit Employee Salary - Wall Touch</title>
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
        .print-only {
            display: none;
        }
        .editable-field {
            background: #fefce8;
            border: 1px dashed #f59e0b;
        }
        .editable-field:focus {
            background: #fef3c7;
            border-color: #f59e0b;
            outline: none;
        }
        @media print {
            .no-print {
                display: none !important;
            }
            .print-only {
                display: block !important;
            }
            body {
                background: white !important;
                color: black !important;
            }
            .glass-card, .salary-card, .stat-card {
                box-shadow: none !important;
                border: 1px solid #ddd !important;
            }
            .editable-field {
                background: transparent !important;
                border: none !important;
            }
        }
        .calculation-note {
            font-size: 0.75rem;
            color: #6b7280;
            margin-top: 0.25rem;
        }
        .reference-badge {
            font-size: 0.7rem;
            padding: 2px 6px;
            border-radius: 4px;
            margin-left: 4px;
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
                    <a href="salary.php" 
                       class="w-12 h-12 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl flex items-center justify-center hover:shadow-lg hover:-translate-x-1 transition-all duration-300 shadow-md">
                        <i class="fas fa-arrow-left"></i>
                    </a>
                </div>
                <div class="text-center flex-1">
                    <h1 class="text-3xl md:text-4xl font-bold text-transparent bg-gradient-to-r from-primary to-emerald-600 bg-clip-text">
                        Edit & Save Salary
                    </h1>
                    <p class="text-gray-600 mt-2">Enter salary details manually and save with payment</p>
                </div>
                <div class="flex items-center gap-3">
                    <span class="px-4 py-2 bg-gradient-to-r from-primary/10 to-purple-100 text-primary rounded-lg font-semibold border border-purple-200">
                        <i class="fas fa-edit mr-2"></i>
                        Manual Entry Mode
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
        <?php if (isset($employee) && isset($metrics) && isset($calculated_values)): ?>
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
                                <?php if (isset($existing_salary)): ?>
                                <span class="px-3 py-1 bg-gradient-to-r from-green-100 to-green-50 text-green-700 rounded-lg text-sm font-medium">
                                    <i class="fas fa-save mr-1"></i>
                                    Saved to Database
                                </span>
                                <span class="px-3 py-1 bg-gradient-to-r from-blue-100 to-blue-50 text-blue-700 rounded-lg text-sm font-medium">
                                    <i class="fas fa-money-check mr-1"></i>
                                    Status: <?php echo ucfirst(str_replace('_', ' ', $existing_salary['payment_status'])); ?>
                                </span>
                                <?php if ($existing_salary['paid_amount'] > 0): ?>
                                <span class="px-3 py-1 bg-gradient-to-r from-emerald-100 to-emerald-50 text-emerald-700 rounded-lg text-sm font-medium">
                                    <i class="fas fa-check-circle mr-1"></i>
                                    Paid: ৳<?php echo number_format($existing_salary['paid_amount'], 2); ?>
                                </span>
                                <?php endif; ?>
                                <?php else: ?>
                                <span class="px-3 py-1 bg-gradient-to-r from-orange-100 to-orange-50 text-orange-700 rounded-lg text-sm font-medium">
                                    <i class="fas fa-pen mr-1"></i>
                                    Manual Entry Required
                                </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="text-right">
                        <div class="text-4xl font-bold gradient-text mb-2">
                            ৳<span id="netSalaryDisplay">0.00</span>
                        </div>
                        <div class="text-sm text-gray-500">Net Payable Amount</div>
                        <div class="text-xs text-orange-600 mt-1">
                            <i class="fas fa-info-circle"></i> Enter all values manually
                        </div>
                    </div>
                </div>
            </div>
            <!-- Attendance Metrics (For Reference Only) -->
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
            <!-- Manual Salary Entry Form -->
            <form method="POST" action="" id="salaryForm" class="space-y-6">
                <input type="hidden" name="employee_id" value="<?php echo $employee['employee_id']; ?>">
                <input type="hidden" name="employee_name" value="<?php echo htmlspecialchars($employee['full_name']); ?>">
                <input type="hidden" name="month" value="<?php echo $month; ?>">
                <input type="hidden" name="year" value="<?php echo $year; ?>">
                <!-- Salary Components -->
                <div class="bg-gradient-to-r from-purple-50 to-purple-100 rounded-xl p-5 border border-purple-300">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <label class="block text-lg font-bold text-purple-700 mb-1">
                                <i class="fas fa-layer-group mr-2"></i>
                                Salary Components (Enter Manually)
                            </label>
                            <p class="text-sm text-purple-600">Enter values manually. Reference values shown for guidance.</p>
                        </div>
                        <div class="bg-yellow-100 text-yellow-800 px-3 py-1 rounded-lg text-sm">
                            <i class="fas fa-lightbulb mr-1"></i>
                            Manual Entry Required
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                        <!-- Basic Salary -->
                        <div class="space-y-2">
                            <label class="block text-sm font-medium text-gray-700">
                                Basic Salary
                                <span class="reference-badge bg-blue-100 text-blue-800">
                                    Ref: ৳<?php echo number_format($calculated_values['basic_salary'], 2); ?>
                                </span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <span class="text-gray-500">৳</span>
                                </div>
                                <input type="number" 
                                       name="basic_salary" 
                                       step="0.01"
                                       min="0"
                                       required
                                       value="<?php echo isset($existing_salary['basic_salary']) ? $existing_salary['basic_salary'] : ''; ?>"
                                       class="w-full pl-10 pr-4 py-2 border border-purple-200 rounded-lg focus:border-purple-400 focus:ring-1 focus:ring-purple-200 transition-all editable-field"
                                       placeholder="Enter amount"
                                       oninput="calculateTotalSalary()">
                            </div>
                        </div>
                        <!-- House Rent -->
                        <div class="space-y-2">
                            <label class="block text-sm font-medium text-gray-700">
                                House Rent
                                <span class="reference-badge bg-blue-100 text-blue-800">
                                    Ref: ৳<?php echo number_format($calculated_values['house_rent'], 2); ?>
                                </span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <span class="text-gray-500">৳</span>
                                </div>
                                <input type="number" 
                                       name="house_rent" 
                                       step="0.01"
                                       min="0"
                                       required
                                       value="<?php echo isset($existing_salary['house_rent']) ? $existing_salary['house_rent'] : ''; ?>"
                                       class="w-full pl-10 pr-4 py-2 border border-purple-200 rounded-lg focus:border-purple-400 focus:ring-1 focus:ring-purple-200 transition-all editable-field"
                                       placeholder="Enter amount"
                                       oninput="calculateTotalSalary()">
                            </div>
                        </div>
                        <!-- Medical Allowance -->
                        <div class="space-y-2">
                            <label class="block text-sm font-medium text-gray-700">
                                Medical Allowance
                                <span class="reference-badge bg-blue-100 text-blue-800">
                                    Ref: ৳<?php echo number_format($calculated_values['medical_allowance'], 2); ?>
                                </span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <span class="text-gray-500">৳</span>
                                </div>
                                <input type="number" 
                                       name="medical_allowance" 
                                       step="0.01"
                                       min="0"
                                       required
                                       value="<?php echo isset($existing_salary['medical_allowance']) ? $existing_salary['medical_allowance'] : ''; ?>"
                                       class="w-full pl-10 pr-4 py-2 border border-purple-200 rounded-lg focus:border-purple-400 focus:ring-1 focus:ring-purple-200 transition-all editable-field"
                                       placeholder="Enter amount"
                                       oninput="calculateTotalSalary()">
                            </div>
                        </div>
                        <!-- Transport Allowance -->
                        <div class="space-y-2">
                            <label class="block text-sm font-medium text-gray-700">
                                Transport Allowance
                                <span class="reference-badge bg-blue-100 text-blue-800">
                                    Ref: ৳<?php echo number_format($calculated_values['transport_allowance'], 2); ?>
                                </span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <span class="text-gray-500">৳</span>
                                </div>
                                <input type="number" 
                                       name="transport_allowance" 
                                       step="0.01"
                                       min="0"
                                       required
                                       value="<?php echo isset($existing_salary['transport_allowance']) ? $existing_salary['transport_allowance'] : ''; ?>"
                                       class="w-full pl-10 pr-4 py-2 border border-purple-200 rounded-lg focus:border-purple-400 focus:ring-1 focus:ring-purple-200 transition-all editable-field"
                                       placeholder="Enter amount"
                                       oninput="calculateTotalSalary()">
                            </div>
                        </div>
                        <!-- Bonus -->
                        <div class="space-y-2">
                            <label class="block text-sm font-medium text-gray-700">
                                Bonus
                                <span class="reference-badge bg-blue-100 text-blue-800">
                                    Ref: ৳<?php echo number_format($calculated_values['bonus'], 2); ?>
                                </span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <span class="text-gray-500">৳</span>
                                </div>
                                <input type="number" 
                                       name="bonus" 
                                       step="0.01"
                                       min="0"
                                       required
                                       value="<?php echo isset($existing_salary['bonus']) ? $existing_salary['bonus'] : ''; ?>"
                                       class="w-full pl-10 pr-4 py-2 border border-purple-200 rounded-lg focus:border-purple-400 focus:ring-1 focus:ring-purple-200 transition-all editable-field"
                                       placeholder="Enter amount"
                                       oninput="calculateTotalSalary()">
                            </div>
                        </div>
                    </div>
                    <!-- Total Salary Display -->
                    <div class="pt-4 border-t border-purple-300 mt-4">
                        <div class="flex justify-between items-center">
                            <div class="text-lg font-semibold text-purple-700">
                                Total Salary (Auto-calculated)
                            </div>
                            <div class="text-xl money-badge text-purple-800 font-bold" id="totalSalaryDisplay">
                                ৳0.00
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
                            Salary Deductions (Enter Manually)
                        </h4>
                        <div class="space-y-4">
                            <!-- Late Deduction -->
                            <div class="space-y-2">
                                <label class="block text-sm font-medium text-gray-700">
                                    <i class="fas fa-clock text-red-500 mr-2"></i>
                                    Late Arrival Deduction
                                    <span class="reference-badge bg-red-100 text-red-800">
                                        Ref: ৳<?php echo number_format($calculated_values['late_deduction'], 2); ?>
                                    </span>
                                </label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                        <span class="text-gray-500">৳</span>
                                    </div>
                                    <input type="number" 
                                           name="late_deduction" 
                                           step="0.01"
                                           min="0"
                                           required
                                           value="<?php echo isset($existing_salary['late_deduction']) ? $existing_salary['late_deduction'] : ''; ?>"
                                           class="w-full pl-10 pr-4 py-2 border border-red-200 rounded-lg focus:border-red-400 focus:ring-1 focus:ring-red-200 transition-all editable-field"
                                           placeholder="Enter amount"
                                           oninput="calculateNetSalary()">
                                </div>
                                <div class="calculation-note">
                                    Based on <?php echo $metrics['late_minutes']; ?> mins × ৳<?php echo $settings['late_cut_per_minute']; ?>/min
                                </div>
                            </div>
                            <!-- Absent Deduction -->
                            <div class="space-y-2">
                                <label class="block text-sm font-medium text-gray-700">
                                    <i class="fas fa-user-slash text-red-500 mr-2"></i>
                                    Absent Days Deduction
                                    <span class="reference-badge bg-red-100 text-red-800">
                                        Ref: ৳<?php echo number_format($calculated_values['absent_deduction'], 2); ?>
                                    </span>
                                </label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                        <span class="text-gray-500">৳</span>
                                    </div>
                                    <input type="number" 
                                           name="absent_deduction" 
                                           step="0.01"
                                           min="0"
                                           required
                                           value="<?php echo isset($existing_salary['absent_deduction']) ? $existing_salary['absent_deduction'] : ''; ?>"
                                           class="w-full pl-10 pr-4 py-2 border border-red-200 rounded-lg focus:border-red-400 focus:ring-1 focus:ring-red-200 transition-all editable-field"
                                           placeholder="Enter amount"
                                           oninput="calculateNetSalary()">
                                </div>
                                <div class="calculation-note">
                                    Based on <?php echo $metrics['absent_days']; ?> days × ৳<?php echo $settings['absent_cut_per_day']; ?>/day
                                </div>
                            </div>
                            <!-- Tax Deduction -->
                            <div class="space-y-2">
                                <label class="block text-sm font-medium text-gray-700">
                                    <i class="fas fa-percentage text-red-500 mr-2"></i>
                                    Tax Deduction
                                    <span class="reference-badge bg-red-100 text-red-800">
                                        Ref: ৳<?php echo number_format($calculated_values['tax_deduction'], 2); ?>
                                    </span>
                                </label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                        <span class="text-gray-500">৳</span>
                                    </div>
                                    <input type="number" 
                                           name="tax_deduction" 
                                           step="0.01"
                                           min="0"
                                           required
                                           value="<?php echo isset($existing_salary['tax_deduction']) ? $existing_salary['tax_deduction'] : ''; ?>"
                                           class="w-full pl-10 pr-4 py-2 border border-red-200 rounded-lg focus:border-red-400 focus:ring-1 focus:ring-red-200 transition-all editable-field"
                                           placeholder="Enter amount"
                                           oninput="calculateNetSalary()">
                                </div>
                                <div class="calculation-note">
                                    <?php echo $settings['tax_percentage']; ?>% of Gross Salary (Reference)
                                </div>
                            </div>
                            <!-- PF Deduction -->
                            <div class="space-y-2">
                                <label class="block text-sm font-medium text-gray-700">
                                    <i class="fas fa-piggy-bank text-red-500 mr-2"></i>
                                    Provident Fund
                                    <span class="reference-badge bg-red-100 text-red-800">
                                        Ref: ৳<?php echo number_format($calculated_values['pf_deduction'], 2); ?>
                                    </span>
                                </label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                        <span class="text-gray-500">৳</span>
                                    </div>
                                    <input type="number" 
                                           name="pf_deduction" 
                                           step="0.01"
                                           min="0"
                                           required
                                           value="<?php echo isset($existing_salary['pf_deduction']) ? $existing_salary['pf_deduction'] : ''; ?>"
                                           class="w-full pl-10 pr-4 py-2 border border-red-200 rounded-lg focus:border-red-400 focus:ring-1 focus:ring-red-200 transition-all editable-field"
                                           placeholder="Enter amount"
                                           oninput="calculateNetSalary()">
                                </div>
                                <div class="calculation-note">
                                    <?php echo $settings['provident_fund']; ?>% of Total Salary (Reference)
                                </div>
                            </div>
                            <!-- Other Deductions -->
                            <div class="space-y-2">
                                <label class="block text-sm font-medium text-gray-700">
                                    <i class="fas fa-minus text-red-500 mr-2"></i>
                                    Other Deductions
                                </label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                        <span class="text-gray-500">৳</span>
                                    </div>
                                    <input type="number" 
                                           name="other_deductions" 
                                           step="0.01"
                                           min="0"
                                           required
                                           value="<?php echo isset($existing_salary['other_deductions']) ? $existing_salary['other_deductions'] : '0'; ?>"
                                           class="w-full pl-10 pr-4 py-2 border border-red-200 rounded-lg focus:border-red-400 focus:ring-1 focus:ring-red-200 transition-all editable-field"
                                           placeholder="Additional deductions"
                                           oninput="calculateNetSalary()">
                                </div>
                            </div>
                            <!-- Total Deductions Display -->
                            <div class="pt-4 border-t border-red-300 mt-4">
                                <div class="flex justify-between items-center">
                                    <div class="text-lg font-semibold text-red-700">
                                        Total Deductions
                                    </div>
                                    <div class="text-xl money-badge text-red-800 font-bold" id="totalDeductionsDisplay">
                                        -৳0.00
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Additions -->
                    <div class="salary-card positive-change rounded-2xl p-6">
                        <h4 class="text-xl font-bold text-green-700 mb-6 flex items-center">
                            <i class="fas fa-plus-circle mr-2"></i>
                            Salary Additions (Enter Manually)
                        </h4>
                        <div class="space-y-4">
                            <!-- Overtime Addition -->
                            <div class="space-y-2">
                                <label class="block text-sm font-medium text-gray-700">
                                    <i class="fas fa-moon text-green-500 mr-2"></i>
                                    Overtime Addition
                                    <span class="reference-badge bg-green-100 text-green-800">
                                        Ref: ৳<?php echo number_format($calculated_values['overtime_addition'], 2); ?>
                                    </span>
                                </label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                        <span class="text-gray-500">৳</span>
                                    </div>
                                    <input type="number" 
                                           name="overtime_addition" 
                                           step="0.01"
                                           min="0"
                                           required
                                           value="<?php echo isset($existing_salary['overtime_addition']) ? $existing_salary['overtime_addition'] : ''; ?>"
                                           class="w-full pl-10 pr-4 py-2 border border-green-200 rounded-lg focus:border-green-400 focus:ring-1 focus:ring-green-200 transition-all editable-field"
                                           placeholder="Enter amount"
                                           oninput="calculateNetSalary()">
                                </div>
                                <div class="calculation-note">
                                    Based on <?php echo $metrics['overtime_minutes']; ?> mins × ৳<?php echo $settings['overtime_rate_per_minute']; ?>/min
                                </div>
                            </div>
                            <!-- Other Additions -->
                            <div class="space-y-2">
                                <label class="block text-sm font-medium text-gray-700">
                                    <i class="fas fa-plus text-green-500 mr-2"></i>
                                    Other Additions
                                </label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                        <span class="text-gray-500">৳</span>
                                    </div>
                                    <input type="number" 
                                           name="other_additions" 
                                           step="0.01"
                                           min="0"
                                           required
                                           value="<?php echo isset($existing_salary['other_additions']) ? $existing_salary['other_additions'] : '0'; ?>"
                                           class="w-full pl-10 pr-4 py-2 border border-green-200 rounded-lg focus:border-green-400 focus:ring-1 focus:ring-green-200 transition-all editable-field"
                                           placeholder="Additional bonuses or allowances"
                                           oninput="calculateNetSalary()">
                                </div>
                            </div>
                            <!-- Total Additions Display -->
                            <div class="pt-4 border-t border-green-300 mt-4">
                                <div class="flex justify-between items-center">
                                    <div class="text-lg font-semibold text-green-700">
                                        Total Additions
                                    </div>
                                    <div class="text-xl money-badge text-green-800 font-bold" id="totalAdditionsDisplay">
                                        +৳0.00
                                    </div>
                                </div>
                            </div>
                            <!-- Gross Salary Display -->
                            <div class="pt-4 border-t border-green-300">
                                <div class="flex justify-between items-center">
                                    <div class="text-lg font-semibold text-blue-700">
                                        Gross Salary
                                    </div>
                                    <div class="text-xl money-badge text-blue-800 font-bold" id="grossSalaryDisplay">
                                        ৳0.00
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Notes and Final Calculation -->
                <div class="salary-card neutral-change rounded-2xl p-6">
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        <!-- Notes Section -->
                        <div>
                            <h4 class="text-lg font-bold text-yellow-700 mb-4 flex items-center">
                                <i class="fas fa-sticky-note mr-2"></i>
                                Notes & Remarks
                            </h4>
                            <textarea name="override_notes" 
                                      rows="4"
                                      class="w-full px-4 py-3 border-2 border-yellow-200 rounded-lg focus:border-yellow-500 focus:ring-2 focus:ring-yellow-100 transition-all editable-field"
                                      placeholder="Add notes about salary adjustments or reasons for changes..."><?php echo isset($existing_salary['override_notes']) ? htmlspecialchars($existing_salary['override_notes']) : ''; ?></textarea>
                            <p class="text-xs text-gray-500 mt-2">
                                These notes will be saved with the salary record for future reference.
                            </p>
                        </div>
                        <!-- Final Summary -->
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
                                    <div class="money-badge text-gray-800 font-bold" id="finalGrossSalary">
                                        ৳0.00
                                    </div>
                                </div>
                                <div class="flex justify-between items-center">
                                    <div class="text-gray-700">
                                        <i class="fas fa-minus text-red-500 mr-2"></i>
                                        Total Deductions
                                    </div>
                                    <div class="money-badge text-red-600 font-bold" id="finalDeductions">
                                        -৳0.00
                                    </div>
                                </div>
                                <div class="pt-3 border-t border-gray-300">
                                    <div class="flex justify-between items-center">
                                        <div class="text-xl font-semibold text-primary">
                                            Net Payable Salary
                                        </div>
                                        <div class="text-2xl money-badge gradient-text font-bold" id="finalNetSalary">
                                            ৳0.00
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <!-- Action Buttons -->
                            <div class="pt-6 border-t border-gray-300 space-y-3">
                                <!-- ✅ Fixed: Removed inline PHP from onclick -->
                                <button type="button" id="btnSaveWithPayment"
        class="w-full px-4 py-3 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl hover:shadow-lg hover:-translate-y-1 transition-all duration-300 font-medium shadow-md">
    <i class="fas fa-save mr-2"></i>
    Save Salary with Payment
</button>
                                <?php if (isset($existing_salary)): ?>
                                <button type="button" onclick="printSalarySlip()"
                                        class="w-full px-4 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white rounded-xl hover:shadow-lg hover:-translate-y-1 transition-all duration-300 font-medium shadow-md">
                                    <i class="fas fa-print mr-2"></i>
                                    Print Salary Slip
                                </button>
                                <?php else: ?>
                                <div class="p-3 bg-gradient-to-r from-orange-50 to-orange-100 border border-orange-300 rounded-lg">
                                    <p class="text-sm text-orange-700 text-center">
                                        <i class="fas fa-info-circle mr-1"></i>
                                        Save salary first to enable printing
                                    </p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
            <!-- Payment Modal (Required before saving) -->
            <div id="paymentModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
                <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md animate-slide-up">
                    <div class="bg-gradient-to-r from-yellow-500 to-orange-500 text-white p-6 rounded-t-2xl">
                        <div class="flex justify-between items-center">
                            <h3 class="text-xl font-bold">
                                <i class="fas fa-money-check mr-2"></i>
                                Payment Details Required
                            </h3>
                            <button onclick="closePaymentModal()" class="text-white hover:bg-white/20 w-10 h-10 rounded-lg flex items-center justify-center transition-colors">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                    <form id="paymentForm" class="p-6">
                        <div class="space-y-4">
                            <!-- Payment Status -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-check-circle text-yellow-500 mr-2"></i>
                                    Payment Status *
                                </label>
                                <select name="payment_status" 
                                        required
                                        class="w-full px-4 py-3 border-2 border-gray-200 rounded-lg focus:border-yellow-500 focus:ring-2 focus:ring-yellow-200 transition-all">
                                    <option value="">-- Select Status --</option>
                                    <option value="pending" <?php echo isset($existing_salary['payment_status']) && $existing_salary['payment_status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="partially_paid" <?php echo isset($existing_salary['payment_status']) && $existing_salary['payment_status'] == 'partially_paid' ? 'selected' : ''; ?>>Partially Paid</option>
                                    <option value="paid" <?php echo isset($existing_salary['payment_status']) && $existing_salary['payment_status'] == 'paid' ? 'selected' : ''; ?>>Paid</option>
                                </select>
                            </div>
                            <!-- Paid Amount -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-money-bill text-yellow-500 mr-2"></i>
                                    Paid Amount *
                                    <span class="text-sm text-gray-500">(Max: ৳<span id="maxPaidAmount">0.00</span>)</span>
                                </label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                        <span class="text-gray-500">৳</span>
                                    </div>
                                    <input type="number" 
                                           name="paid_amount" 
                                           step="0.01"
                                           min="0"
                                           required
                                           value="<?php echo isset($existing_salary['paid_amount']) ? $existing_salary['paid_amount'] : ''; ?>"
                                           class="w-full pl-10 pr-4 py-3 border-2 border-gray-200 rounded-lg focus:border-yellow-500 focus:ring-2 focus:ring-yellow-200 transition-all"
                                           oninput="validatePaidAmount()">
                                </div>
                            </div>
                            <!-- Payment Method -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-credit-card text-yellow-500 mr-2"></i>
                                    Payment Method *
                                </label>
                                <select name="payment_method" 
                                        required
                                        class="w-full px-4 py-3 border-2 border-gray-200 rounded-lg focus:border-yellow-500 focus:ring-2 focus:ring-yellow-200 transition-all">
                                    <option value="">-- Select Method --</option>
                                    <option value="cash" <?php echo isset($existing_salary['payment_method']) && $existing_salary['payment_method'] == 'cash' ? 'selected' : ''; ?>>Cash</option>
                                    <option value="bank_transfer" <?php echo isset($existing_salary['payment_method']) && $existing_salary['payment_method'] == 'bank_transfer' ? 'selected' : ''; ?>>Bank Transfer</option>
                                    <option value="check" <?php echo isset($existing_salary['payment_method']) && $existing_salary['payment_method'] == 'check' ? 'selected' : ''; ?>>Check</option>
                                    <option value="mobile_banking" <?php echo isset($existing_salary['payment_method']) && $existing_salary['payment_method'] == 'mobile_banking' ? 'selected' : ''; ?>>Mobile Banking</option>
                                </select>
                            </div>
                            <!-- Payment Date -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-calendar-alt text-yellow-500 mr-2"></i>
                                    Payment Date *
                                </label>
                                <input type="date" 
                                       name="payment_date" 
                                       required
                                       value="<?php echo isset($existing_salary['payment_date']) ? $existing_salary['payment_date'] : date('Y-m-d'); ?>"
                                       class="w-full px-4 py-3 border-2 border-gray-200 rounded-lg focus:border-yellow-500 focus:ring-2 focus:ring-yellow-200 transition-all">
                            </div>
                            <!-- Payment Notes -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-comment text-yellow-500 mr-2"></i>
                                    Payment Notes
                                </label>
                                <textarea name="payment_notes" 
                                          rows="2"
                                          class="w-full px-4 py-3 border-2 border-gray-200 rounded-lg focus:border-yellow-500 focus:ring-2 focus:ring-yellow-200 transition-all"
                                          placeholder="Add payment reference or notes..."><?php echo isset($existing_salary['payment_notes']) ? htmlspecialchars($existing_salary['payment_notes']) : ''; ?></textarea>
                            </div>
                        </div>
                        <div class="flex justify-end gap-3 mt-6">
                            <button type="button" onclick="closePaymentModal()"
                                    class="px-5 py-2 bg-gray-100 text-gray-700 font-medium rounded-lg hover:bg-gray-200 transition-colors">
                                Cancel
                            </button>
                            <!-- ✅ Fixed: Removed inline PHP from onclick -->
                            <button type="button" id="btnSubmitPayment"
        class="px-5 py-2 bg-gradient-to-r from-yellow-500 to-orange-500 text-white font-medium rounded-lg hover:opacity-90 transition-opacity">
    <i class="fas fa-save mr-2"></i>
    Save with Payment
</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <!-- Hidden Print Section (Using saved data from salary_given table) -->
        <?php if (isset($existing_salary)): ?>
        <div id="printSection" class="hidden print-only">
            <div class="p-8">
                <!-- Company Header -->
                <div class="text-center mb-8">
                    <div class="text-center mb-4">
                        <div class="w-32 h-32 bg-gradient-to-r from-primary to-purple-700 text-white rounded-full flex items-center justify-center mx-auto mb-4">
                            <i class="fas fa-building text-4xl"></i>
                        </div>
                        <h1 class="text-3xl font-bold text-primary">Wall Touch</h1>
                        <p class="text-gray-600">Employee Salary Slip</p>
                    </div>
                    <div class="text-sm text-gray-500">
                        Generated on: <?php echo date('F j, Y \a\t g:i A'); ?>
                    </div>
                </div>
                <!-- Employee Info -->
                <div class="mb-8 border-b pb-6">
                    <div class="flex justify-between items-start">
                        <div>
                            <h3 class="text-2xl font-bold text-gray-800"><?php echo htmlspecialchars($existing_salary['employee_name']); ?></h3>
                            <p class="text-gray-600">ID: <?php echo htmlspecialchars($existing_salary['employee_id']); ?></p>
                            <p class="text-gray-600">Period: <?php echo date('F Y', strtotime($existing_salary['year'] . '-' . $existing_salary['month'] . '-01')); ?></p>
                            <p class="text-gray-600">Salary Date: <?php echo date('F j, Y', strtotime($existing_salary['updated_at'])); ?></p>
                        </div>
                        <div class="text-right">
                            <div class="text-4xl font-bold text-primary">৳<?php echo number_format($existing_salary['net_salary'], 2); ?></div>
                            <p class="text-gray-600">Net Payable Amount</p>
                        </div>
                    </div>
                </div>
                <!-- Salary Components -->
                <div class="mb-8">
                    <h4 class="text-lg font-bold text-purple-700 mb-4">Salary Components</h4>
                    <table class="w-full border">
                        <tr class="bg-gray-50">
                            <th class="p-3 text-left">Component</th>
                            <th class="p-3 text-right">Amount (৳)</th>
                        </tr>
                        <tr class="border-b">
                            <td class="p-3">Basic Salary</td>
                            <td class="p-3 text-right"><?php echo number_format($existing_salary['basic_salary'], 2); ?></td>
                        </tr>
                        <tr class="border-b">
                            <td class="p-3">House Rent</td>
                            <td class="p-3 text-right"><?php echo number_format($existing_salary['house_rent'], 2); ?></td>
                        </tr>
                        <tr class="border-b">
                            <td class="p-3">Medical Allowance</td>
                            <td class="p-3 text-right"><?php echo number_format($existing_salary['medical_allowance'], 2); ?></td>
                        </tr>
                        <tr class="border-b">
                            <td class="p-3">Transport Allowance</td>
                            <td class="p-3 text-right"><?php echo number_format($existing_salary['transport_allowance'], 2); ?></td>
                        </tr>
                        <tr class="border-b">
                            <td class="p-3">Bonus</td>
                            <td class="p-3 text-right"><?php echo number_format($existing_salary['bonus'], 2); ?></td>
                        </tr>
                        <tr class="bg-gray-100 font-bold">
                            <td class="p-3">Total Salary</td>
                            <td class="p-3 text-right">৳<?php echo number_format($existing_salary['total_salary'], 2); ?></td>
                        </tr>
                    </table>
                </div>
                <!-- Salary Breakdown -->
                <div class="grid grid-cols-2 gap-6 mb-8">
                    <div>
                        <h4 class="text-lg font-bold text-green-700 mb-4">Additions</h4>
                        <table class="w-full">
                            <tr>
                                <td class="py-2">Overtime Addition</td>
                                <td class="py-2 text-right">+৳<?php echo number_format($existing_salary['overtime_addition'], 2); ?></td>
                            </tr>
                            <?php if ($existing_salary['other_additions'] > 0): ?>
                            <tr>
                                <td class="py-2">Other Additions</td>
                                <td class="py-2 text-right">+৳<?php echo number_format($existing_salary['other_additions'], 2); ?></td>
                            </tr>
                            <?php endif; ?>
                            <tr class="font-bold border-t">
                                <td class="py-2">Total Additions</td>
                                <td class="py-2 text-right">+৳<?php echo number_format($existing_salary['total_additions'], 2); ?></td>
                            </tr>
                        </table>
                    </div>
                    <div>
                        <h4 class="text-lg font-bold text-red-700 mb-4">Deductions</h4>
                        <table class="w-full">
                            <tr>
                                <td class="py-2">Late Arrival Deduction</td>
                                <td class="py-2 text-right">-৳<?php echo number_format($existing_salary['late_deduction'], 2); ?></td>
                            </tr>
                            <tr>
                                <td class="py-2">Absent Days Deduction</td>
                                <td class="py-2 text-right">-৳<?php echo number_format($existing_salary['absent_deduction'], 2); ?></td>
                            </tr>
                            <tr>
                                <td class="py-2">Tax Deduction</td>
                                <td class="py-2 text-right">-৳<?php echo number_format($existing_salary['tax_deduction'], 2); ?></td>
                            </tr>
                            <tr>
                                <td class="py-2">Provident Fund</td>
                                <td class="py-2 text-right">-৳<?php echo number_format($existing_salary['pf_deduction'], 2); ?></td>
                            </tr>
                            <?php if ($existing_salary['other_deductions'] > 0): ?>
                            <tr>
                                <td class="py-2">Other Deductions</td>
                                <td class="py-2 text-right">-৳<?php echo number_format($existing_salary['other_deductions'], 2); ?></td>
                            </tr>
                            <?php endif; ?>
                            <tr class="font-bold border-t">
                                <td class="py-2">Total Deductions</td>
                                <td class="py-2 text-right">-৳<?php echo number_format($existing_salary['total_deductions'], 2); ?></td>
                            </tr>
                        </table>
                    </div>
                </div>
                <!-- Final Summary -->
                <div class="border-t pt-6">
                    <table class="w-full">
                        <tr class="text-lg font-bold">
                            <td class="py-2">Total Salary</td>
                            <td class="py-2 text-right">৳<?php echo number_format($existing_salary['total_salary'], 2); ?></td>
                        </tr>
                        <tr class="text-lg font-bold">
                            <td class="py-2">Total Additions</td>
                            <td class="py-2 text-right">+৳<?php echo number_format($existing_salary['total_additions'], 2); ?></td>
                        </tr>
                        <tr class="text-lg font-bold">
                            <td class="py-2">Total Deductions</td>
                            <td class="py-2 text-right">-৳<?php echo number_format($existing_salary['total_deductions'], 2); ?></td>
                        </tr>
                        <tr class="text-2xl font-bold border-t border-b">
                            <td class="py-4">Net Payable Salary</td>
                            <td class="py-4 text-right text-primary">৳<?php echo number_format($existing_salary['net_salary'], 2); ?></td>
                        </tr>
                    </table>
                </div>
                <!-- Payment Information -->
                <div class="mt-6 p-4 border rounded-lg">
                    <h4 class="text-lg font-bold text-blue-700 mb-2">Payment Information</h4>
                    <table class="w-full">
                        <tr>
                            <td class="py-1 font-semibold">Status:</td>
                            <td class="py-1 font-bold text-blue-600"><?php echo ucfirst(str_replace('_', ' ', $existing_salary['payment_status'])); ?></td>
                        </tr>
                        <tr>
                            <td class="py-1 font-semibold">Paid Amount:</td>
                            <td class="py-1 font-bold text-green-600">৳<?php echo number_format($existing_salary['paid_amount'], 2); ?></td>
                        </tr>
                        <?php if ($existing_salary['paid_amount'] < $existing_salary['net_salary']): ?>
                        <tr>
                            <td class="py-1 font-semibold">Due Amount:</td>
                            <td class="py-1 font-bold text-red-600">৳<?php echo number_format($existing_salary['net_salary'] - $existing_salary['paid_amount'], 2); ?></td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <td class="py-1 font-semibold">Payment Method:</td>
                            <td class="py-1 font-bold"><?php echo ucfirst(str_replace('_', ' ', $existing_salary['payment_method'])); ?></td>
                        </tr>
                        <tr>
                            <td class="py-1 font-semibold">Payment Date:</td>
                            <td class="py-1 font-bold"><?php echo date('F j, Y', strtotime($existing_salary['payment_date'])); ?></td>
                        </tr>
                        <?php if (!empty($existing_salary['payment_notes'])): ?>
                        <tr>
                            <td class="py-1 font-semibold">Payment Notes:</td>
                            <td class="py-1"><?php echo nl2br(htmlspecialchars($existing_salary['payment_notes'])); ?></td>
                        </tr>
                        <?php endif; ?>
                    </table>
                </div>
                <!-- Notes (if any) -->
                <?php if (!empty($existing_salary['override_notes'])): ?>
                <div class="mt-6 p-4 border rounded-lg">
                    <h4 class="text-lg font-bold text-yellow-700 mb-2">Notes</h4>
                    <p class="text-gray-700"><?php echo nl2br(htmlspecialchars($existing_salary['override_notes'])); ?></p>
                </div>
                <?php endif; ?>
                <!-- Footer -->
                <div class="mt-12 pt-6 border-t text-center text-gray-500 text-sm">
                    <p>This is a computer-generated salary slip and does not require a signature.</p>
                    <p class="mt-2">Wall Touch HR Department</p>
                    <p class="mt-1">Generated from saved salary data</p>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <?php else: ?>
        <!-- No Employee Selected -->
        <div class="bg-white rounded-2xl shadow-xl p-8 text-center animate-slide-up">
            <div class="w-24 h-24 bg-gradient-to-r from-primary/10 to-purple-100 rounded-full flex items-center justify-center mx-auto mb-6">
                <i class="fas fa-exclamation-circle text-4xl text-primary"></i>
            </div>
            <h3 class="text-2xl font-bold text-gray-800 mb-4">No Employee Selected</h3>
            <p class="text-gray-600 mb-6">Please go back to the salary page and select an employee to edit.</p>
            <a href="salary.php" 
               class="px-6 py-3 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl hover:shadow-lg hover:-translate-y-1 transition-all duration-300 font-medium inline-flex items-center shadow-md">
                <i class="fas fa-arrow-left mr-2"></i>
                Back to Salary Page
            </a>
        </div>
        <?php endif; ?>
    </div>
    <script>
    // Global variable to store net salary
    let currentNetSalary = 0;
    // Calculate Total Salary from Components
    function calculateTotalSalary() {
        const basicSalary = parseFloat(document.querySelector('input[name="basic_salary"]').value) || 0;
        const houseRent = parseFloat(document.querySelector('input[name="house_rent"]').value) || 0;
        const medicalAllowance = parseFloat(document.querySelector('input[name="medical_allowance"]').value) || 0;
        const transportAllowance = parseFloat(document.querySelector('input[name="transport_allowance"]').value) || 0;
        const bonus = parseFloat(document.querySelector('input[name="bonus"]').value) || 0;
        const totalSalary = basicSalary + houseRent + medicalAllowance + transportAllowance + bonus;
        document.getElementById('totalSalaryDisplay').textContent = '৳' + formatNumber(totalSalary);
        // Trigger net salary calculation
        calculateNetSalary();
        return totalSalary;
    }
    // Calculate Net Salary Function (without calling validatePaidAmount)
    function calculateNetSalary() {
        // Get all input values
        const basicSalary = parseFloat(document.querySelector('input[name="basic_salary"]').value) || 0;
        const houseRent = parseFloat(document.querySelector('input[name="house_rent"]').value) || 0;
        const medicalAllowance = parseFloat(document.querySelector('input[name="medical_allowance"]').value) || 0;
        const transportAllowance = parseFloat(document.querySelector('input[name="transport_allowance"]').value) || 0;
        const bonus = parseFloat(document.querySelector('input[name="bonus"]').value) || 0;
        const totalSalary = basicSalary + houseRent + medicalAllowance + transportAllowance + bonus;
        const lateDeduction = parseFloat(document.querySelector('input[name="late_deduction"]').value) || 0;
        const absentDeduction = parseFloat(document.querySelector('input[name="absent_deduction"]').value) || 0;
        const taxDeduction = parseFloat(document.querySelector('input[name="tax_deduction"]').value) || 0;
        const pfDeduction = parseFloat(document.querySelector('input[name="pf_deduction"]').value) || 0;
        const otherDeductions = parseFloat(document.querySelector('input[name="other_deductions"]').value) || 0;
        const overtimeAddition = parseFloat(document.querySelector('input[name="overtime_addition"]').value) || 0;
        const otherAdditions = parseFloat(document.querySelector('input[name="other_additions"]').value) || 0;
        // Calculate totals
        const totalDeductions = lateDeduction + absentDeduction + taxDeduction + pfDeduction + otherDeductions;
        const totalAdditions = overtimeAddition + otherAdditions;
        // Calculate gross and net salary
        const grossSalary = totalSalary + totalAdditions - (lateDeduction + absentDeduction);
        const netSalary = grossSalary - taxDeduction - pfDeduction - otherDeductions + otherAdditions;
        currentNetSalary = Math.max(0, netSalary);
        // Update display
        document.getElementById('totalDeductionsDisplay').textContent = '-৳' + formatNumber(totalDeductions);
        document.getElementById('totalAdditionsDisplay').textContent = '+৳' + formatNumber(totalAdditions);
        document.getElementById('grossSalaryDisplay').textContent = '৳' + formatNumber(grossSalary);
        document.getElementById('finalGrossSalary').textContent = '৳' + formatNumber(grossSalary);
        document.getElementById('finalDeductions').textContent = '-৳' + formatNumber(totalDeductions);
        document.getElementById('finalNetSalary').textContent = '৳' + formatNumber(currentNetSalary);
        document.getElementById('netSalaryDisplay').textContent = formatNumber(currentNetSalary);
        // Update max paid amount in payment modal (without calling validatePaidAmount)
        document.getElementById('maxPaidAmount').textContent = formatNumber(currentNetSalary);
        return currentNetSalary;
    }
    // Separate function to calculate net salary for validation
    function calculateNetSalaryForValidation() {
        // Get all input values
        const basicSalary = parseFloat(document.querySelector('input[name="basic_salary"]').value) || 0;
        const houseRent = parseFloat(document.querySelector('input[name="house_rent"]').value) || 0;
        const medicalAllowance = parseFloat(document.querySelector('input[name="medical_allowance"]').value) || 0;
        const transportAllowance = parseFloat(document.querySelector('input[name="transport_allowance"]').value) || 0;
        const bonus = parseFloat(document.querySelector('input[name="bonus"]').value) || 0;
        const totalSalary = basicSalary + houseRent + medicalAllowance + transportAllowance + bonus;
        const lateDeduction = parseFloat(document.querySelector('input[name="late_deduction"]').value) || 0;
        const absentDeduction = parseFloat(document.querySelector('input[name="absent_deduction"]').value) || 0;
        const taxDeduction = parseFloat(document.querySelector('input[name="tax_deduction"]').value) || 0;
        const pfDeduction = parseFloat(document.querySelector('input[name="pf_deduction"]').value) || 0;
        const otherDeductions = parseFloat(document.querySelector('input[name="other_deductions"]').value) || 0;
        const overtimeAddition = parseFloat(document.querySelector('input[name="overtime_addition"]').value) || 0;
        const otherAdditions = parseFloat(document.querySelector('input[name="other_additions"]').value) || 0;
        // Calculate totals
        const totalDeductions = lateDeduction + absentDeduction + taxDeduction + pfDeduction + otherDeductions;
        const totalAdditions = overtimeAddition + otherAdditions;
        // Calculate gross and net salary
        const grossSalary = totalSalary + totalAdditions - (lateDeduction + absentDeduction);
        const netSalary = grossSalary - taxDeduction - pfDeduction - otherDeductions + otherAdditions;
        return Math.max(0, netSalary);
    }
    // Validate and open payment modal
    function validateAndOpenPaymentModal() {
        console.log('validateAndOpenPaymentModal called');
        // Validate all required fields
        const requiredFields = document.querySelectorAll('#salaryForm input[required]');
        let isValid = true;
        let missingFields = [];
        requiredFields.forEach(field => {
            if (!field.value.trim()) {
                isValid = false;
                missingFields.push(field.name.replace(/_/g, ' '));
                field.classList.add('border-red-500', 'border-2');
            } else {
                field.classList.remove('border-red-500', 'border-2');
            }
        });
        if (!isValid) {
            alert('Please fill all required fields: \n' + missingFields.join(', '));
            return false;
        }
        // Validate numeric values
        const numericFields = document.querySelectorAll('#salaryForm input[type="number"]');
        let numericErrors = [];
        numericFields.forEach(field => {
            const value = parseFloat(field.value);
            if (isNaN(value) || value < 0) {
                numericErrors.push(field.name.replace(/_/g, ' ') + ' must be a valid number');
                field.classList.add('border-red-500', 'border-2');
            } else {
                field.classList.remove('border-red-500', 'border-2');
            }
        });
        if (numericErrors.length > 0) {
            alert('Please correct the following errors:\n' + numericErrors.join('\n'));
            return false;
        }
        // Calculate net salary without triggering display updates
        const netSalary = calculateNetSalaryForValidation();
        // Update max paid amount
        document.getElementById('maxPaidAmount').textContent = formatNumber(netSalary);
        // Set default paid amount to net salary
        const paidAmountInput = document.querySelector('input[name="paid_amount"]');
        if (paidAmountInput && !paidAmountInput.value) {
            paidAmountInput.value = netSalary.toFixed(2);
        }
        // Open payment modal
        openPaymentModal();
        return true;
    }
    // Open payment modal
    function openPaymentModal() {
        console.log('Opening payment modal');
        document.getElementById('paymentModal').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }
    // Close payment modal
    function closePaymentModal() {
        document.getElementById('paymentModal').classList.add('hidden');
        document.body.style.overflow = 'auto';
    }
    // Validate paid amount
    function validatePaidAmount() {
        const paidAmountInput = document.querySelector('input[name="paid_amount"]');
        const paidAmount = parseFloat(paidAmountInput.value) || 0;
        // Get net salary from display element instead of recalculating
        const netSalaryText = document.getElementById('netSalaryDisplay').textContent.replace(/,/g, '');
        const netSalary = parseFloat(netSalaryText) || 0;
        if (paidAmount > netSalary) {
            paidAmountInput.value = netSalary.toFixed(2);
            alert('Paid amount cannot exceed net salary of ৳' + formatNumber(netSalary));
        }
    }
    // Submit form with payment
    function submitWithPayment() {
        console.log('submitWithPayment called');
        // Get payment form data
        const paymentForm = document.getElementById('paymentForm');
        const paymentData = new FormData(paymentForm);
        // Validate payment form
        let isValid = true;
        const paymentRequiredFields = paymentForm.querySelectorAll('[required]');
        let missingPaymentFields = [];
        paymentRequiredFields.forEach(field => {
            if (!field.value.trim()) {
                isValid = false;
                missingPaymentFields.push(field.name.replace(/_/g, ' '));
                field.classList.add('border-red-500', 'border-2');
            } else {
                field.classList.remove('border-red-500', 'border-2');
            }
        });
        if (!isValid) {
            alert('Please fill all required payment fields: ' + missingPaymentFields.join(', '));
            return false;
        }
        // Validate paid amount
        const paidAmountInput = document.querySelector('input[name="paid_amount"]');
        const paidAmount = parseFloat(paidAmountInput.value) || 0;
        if (paidAmount < 0) {
            alert('Paid amount cannot be negative');
            return false;
        }
        // Get salary form data
        const salaryForm = document.getElementById('salaryForm');
        const salaryData = new FormData(salaryForm);
        // Create a new form to submit all data
        const finalForm = document.createElement('form');
        finalForm.method = 'POST';
        finalForm.style.display = 'none';
        // Add all salary data
        for (let [key, value] of salaryData.entries()) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = key;
            input.value = value;
            finalForm.appendChild(input);
        }
        // Add all payment data
        for (let [key, value] of paymentData.entries()) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = key;
            input.value = value;
            finalForm.appendChild(input);
        }
        // Add save_with_payment flag
        const saveFlag = document.createElement('input');
        saveFlag.type = 'hidden';
        saveFlag.name = 'save_with_payment';
        saveFlag.value = '1';
        finalForm.appendChild(saveFlag);
        // Add form to body and submit
        document.body.appendChild(finalForm);
        // Show loading state
        const submitButton = document.getElementById('btnSubmitPayment');
        if (submitButton) {
            submitButton.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Saving...';
            submitButton.disabled = true;
        }
        console.log('Submitting form...');
        finalForm.submit();
        return true;
    }
    // Print Salary Slip
    function printSalarySlip() {
        const printSection = document.getElementById('printSection');
        if (!printSection) {
            alert('No saved salary data to print. Please save salary first.');
            return;
        }
        const printContent = printSection.innerHTML;
        const originalContent = document.body.innerHTML;
        document.body.innerHTML = printContent;
        window.print();
        document.body.innerHTML = originalContent;
        window.location.reload(); // Refresh to get updated data
    }
    // Format numbers with commas
    function formatNumber(num) {
        // Handle cases where num might be undefined or null
        if (num === undefined || num === null || isNaN(num)) {
            return '0.00';
        }
        // Convert to number if it's a string
        const number = typeof num === 'string' ? parseFloat(num) : num;
        // Check if it's a valid number
        if (isNaN(number)) {
            return '0.00';
        }
        return number.toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
    }
    // Initialize calculations on page load
    document.addEventListener('DOMContentLoaded', function() {
        console.log('Document loaded');
        if (document.getElementById('salaryForm')) {
            // Initialize with default values
            setTimeout(() => {
                calculateTotalSalary();
                calculateNetSalary();
            }, 100);
            <?php if (isset($existing_salary)): ?>
            // If there's existing salary, update calculations after a short delay
            setTimeout(() => {
                calculateTotalSalary();
                calculateNetSalary();
            }, 200);
            <?php endif; ?>
        }
        // ✅ Fixed: Bind event listeners for buttons (no inline PHP in JS)
        const btnSave = document.getElementById('btnSaveWithPayment');
        const btnSubmit = document.getElementById('btnSubmitPayment');
        if (btnSave) {
            btnSave.addEventListener('click', function() {
                validateAndOpenPaymentModal();
            });
        }
        if (btnSubmit) {
            btnSubmit.addEventListener('click', function() {
                submitWithPayment();
            });
        }
        // Close modal with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closePaymentModal();
            }
        });
        // Close modal when clicking outside
        const paymentModal = document.getElementById('paymentModal');
        if (paymentModal) {
            paymentModal.addEventListener('click', function(e) {
                if (e.target === this) {
                    closePaymentModal();
                }
            });
        }
        // Add input validation
        const numberInputs = document.querySelectorAll('input[type="number"]');
        numberInputs.forEach(input => {
            input.addEventListener('input', function() {
                if (this.value && parseFloat(this.value) < 0) {
                    this.value = '0';
                }
                // Update calculations when any number input changes
                calculateTotalSalary();
                calculateNetSalary();
            });
            input.addEventListener('blur', function() {
                if (this.value) {
                    this.value = parseFloat(this.value).toFixed(2);
                }
            });
        });
        // Set payment date to today by default
        const paymentDateInput = document.querySelector('input[name="payment_date"]');
        if (paymentDateInput && !paymentDateInput.value) {
            paymentDateInput.value = new Date().toISOString().split('T')[0];
        }
        // Add event listeners for payment modal inputs
        const paidAmountInput = document.querySelector('input[name="paid_amount"]');
        if (paidAmountInput) {
            paidAmountInput.addEventListener('input', validatePaidAmount);
        }
    });
</script>
</body>
</html>
<?php
// ✅ Moved connection close to the end
if (isset($conn) && $conn) {
    $conn->close();
}
?>