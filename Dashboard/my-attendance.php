<?php
session_start();
// Check if user is logged in as employee
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'employee') {
    header('Location: ../index.php');
    exit();
}
// Include connection
require_once '../connection.php';
// Get employee info from session
$employee_id = $_SESSION['employee_id'];
$user_id = $_SESSION['user_id'];
// Get employee details
$employee_sql = "SELECT * FROM employees WHERE id = ? AND employee_id = ?";
$stmt = $conn->prepare($employee_sql);
$stmt->bind_param("is", $user_id, $employee_id);
$stmt->execute();
$employee_result = $stmt->get_result();
$employee = $employee_result->fetch_assoc();
$stmt->close();
if (!$employee) {
    header('Location: ../index.php');
    exit();
}
// Get current date filters or set defaults
$filter_type = isset($_GET['filter_type']) ? $_GET['filter_type'] : 'today';
$filter_month = isset($_GET['month']) ? intval($_GET['month']) : date('m');
$filter_year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');
$specific_date = isset($_GET['specific_date']) ? $_GET['specific_date'] : date('Y-m-d');
// Validate month and year
if ($filter_month < 1 || $filter_month > 12) $filter_month = date('m');
if ($filter_year < 2020 || $filter_year > 2030) $filter_year = date('Y');

// ✅ FIXED: Get office hours — no `is_default`, `month`, or `year` columns exist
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


// Decide user photo (same logic style you already use)
$user_photo = '../uploads/emp/default_employee.jpg';
if (!empty($employee['photo']) && file_exists('../' . $employee['photo'])) {
    $user_photo = '../' . $employee['photo'];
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
$attendance_data = [];
// Get attendance records for the selected period
switch ($filter_type) {
    case 'today':
        $title = "Today's Attendance";
        $date_str = date('Y-m-d');
        $is_future = isFutureDate($date_str);
        // Get attendance for today
        $sql = "SELECT a.*, h.holiday_name, h.holiday_type 
                FROM attendance a 
                LEFT JOIN holidays h ON a.attendance_date = h.holiday_date 
                WHERE a.employee_id = ? AND a.attendance_date = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $employee_id, $date_str);
        $stmt->execute();
        $result = $stmt->get_result();
        $attendance_records = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        // Check if today is a working day
        $is_working = isWorkingDay($date_str, $default_working_days, $holidays);
        if ($is_future) {
            $future_count = 1;
            // Future day - mark as upcoming
            $future_record = [
                'attendance_date' => $date_str,
                'attendance_time' => null,
                'departure_time' => null,
                'attendance_type' => null,
                'status' => 'upcoming',
                'holiday_name' => isset($holidays[$date_str]) ? $holidays[$date_str]['holiday_name'] : null,
                'holiday_type' => isset($holidays[$date_str]) ? $holidays[$date_str]['holiday_type'] : null
            ];
            $attendance_data[] = $future_record;
        } elseif ($is_working) {
            $total_working_days = 1;
            if (count($attendance_records) > 0) {
                $record = $attendance_records[0];
                $present_count = 1;
                // Calculate late minutes
                $late_minutes = calculateLateMinutes($record['attendance_time'], $default_start_time);
                if ($late_minutes > 0) $late_count = 1;
                // Calculate early departure
                if (!empty($record['departure_time'])) {
                    $early_departure = calculateEarlyDeparture($record['departure_time'], $default_end_time);
                    if ($early_departure > 0) $early_departure_count = 1;
                    $overtime = calculateOvertime($record['departure_time'], $default_end_time);
                    if ($overtime > 0) $overtime_count = 1;
                }
                $attendance_data = $attendance_records;
            } else {
                $absent_count = 1;
                // Create absent record for display
                $absent_record = [
                    'attendance_date' => $date_str,
                    'attendance_time' => null,
                    'departure_time' => null,
                    'attendance_type' => null,
                    'status' => 'absent',
                    'holiday_name' => null,
                    'holiday_type' => null
                ];
                $attendance_data[] = $absent_record;
            }
        } else {
            $holiday_count = isset($holidays[$date_str]) ? 1 : 0;
            // Create holiday record for display
            $holiday_record = [
                'attendance_date' => $date_str,
                'attendance_time' => null,
                'departure_time' => null,
                'attendance_type' => null,
                'status' => 'holiday',
                'holiday_name' => isset($holidays[$date_str]) ? $holidays[$date_str]['holiday_name'] : 'Non-working day',
                'holiday_type' => isset($holidays[$date_str]) ? $holidays[$date_str]['holiday_type'] : 'weekend'
            ];
            $attendance_data[] = $holiday_record;
        }
        break;
    case 'this_month':
    case 'custom_month':
        $title = "Attendance for " . date('F Y', mktime(0, 0, 0, $filter_month, 1, $filter_year));
        $today = date('Y-m-d');
        // Get all days in the month
        $days_in_month = date('t', mktime(0, 0, 0, $filter_month, 1, $filter_year));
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
                $future_record = [
                    'attendance_date' => $date_str,
                    'attendance_time' => null,
                    'departure_time' => null,
                    'attendance_type' => null,
                    'status' => 'upcoming',
                    'holiday_name' => isset($holidays[$date_str]) ? $holidays[$date_str]['holiday_name'] : null,
                    'holiday_type' => isset($holidays[$date_str]) ? $holidays[$date_str]['holiday_type'] : null
                ];
                $attendance_data[] = $future_record;
            } elseif ($is_working) {
                $total_working_days++;
                if (isset($attendance_records_by_date[$date_str])) {
                    $record = $attendance_records_by_date[$date_str];
                    $present_count++;
                    // Calculate late minutes
                    $late_minutes = calculateLateMinutes($record['attendance_time'], $default_start_time);
                    if ($late_minutes > 0) $late_count++;
                    // Calculate early departure
                    if (!empty($record['departure_time'])) {
                        $early_departure = calculateEarlyDeparture($record['departure_time'], $default_end_time);
                        if ($early_departure > 0) $early_departure_count++;
                        $overtime = calculateOvertime($record['departure_time'], $default_end_time);
                        if ($overtime > 0) $overtime_count++;
                    }
                    $attendance_data[] = $record;
                } else {
                    $absent_count++;
                    // Create absent record for display
                    $absent_record = [
                        'attendance_date' => $date_str,
                        'attendance_time' => null,
                        'departure_time' => null,
                        'attendance_type' => null,
                        'status' => 'absent',
                        'holiday_name' => null,
                        'holiday_type' => null
                    ];
                    $attendance_data[] = $absent_record;
                }
            } else {
                // Non-working day or holiday
                if (isset($holidays[$date_str])) {
                    $holiday_count++;
                    // Create holiday record for display
                    $holiday_record = [
                        'attendance_date' => $date_str,
                        'attendance_time' => null,
                        'departure_time' => null,
                        'attendance_type' => null,
                        'status' => 'holiday',
                        'holiday_name' => $holidays[$date_str]['holiday_name'],
                        'holiday_type' => $holidays[$date_str]['holiday_type']
                    ];
                    $attendance_data[] = $holiday_record;
                } else {
                    // Weekend (non-working day that's not a holiday)
                    $weekend_record = [
                        'attendance_date' => $date_str,
                        'attendance_time' => null,
                        'departure_time' => null,
                        'attendance_type' => null,
                        'status' => 'weekend',
                        'holiday_name' => null,
                        'holiday_type' => 'weekend'
                    ];
                    $attendance_data[] = $weekend_record;
                }
            }
        }
        break;
    case 'this_week':
        $title = "This Week's Attendance";
        $current_week = date('W');
        $today = date('Y-m-d');
        // Get attendance for this week
        $sql = "SELECT a.*, h.holiday_name, h.holiday_type 
                FROM attendance a 
                LEFT JOIN holidays h ON a.attendance_date = h.holiday_date 
                WHERE a.employee_id = ? AND YEARWEEK(a.attendance_date, 1) = YEARWEEK(CURDATE(), 1)
                ORDER BY a.attendance_date";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $employee_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $attendance_records_by_date = [];
        while ($row = $result->fetch_assoc()) {
            $attendance_records_by_date[$row['attendance_date']] = $row;
        }
        $stmt->close();
        // Get all dates of this week
        $start_of_week = date('Y-m-d', strtotime('monday this week'));
        for ($i = 0; $i < 7; $i++) {
            $date_str = date('Y-m-d', strtotime($start_of_week . " + $i days"));
            $is_future = isFutureDate($date_str);
            $is_working = isWorkingDay($date_str, $default_working_days, $holidays);
            if ($is_future) {
                $future_count++;
                $future_record = [
                    'attendance_date' => $date_str,
                    'attendance_time' => null,
                    'departure_time' => null,
                    'attendance_type' => null,
                    'status' => 'upcoming',
                    'holiday_name' => isset($holidays[$date_str]) ? $holidays[$date_str]['holiday_name'] : null,
                    'holiday_type' => isset($holidays[$date_str]) ? $holidays[$date_str]['holiday_type'] : null
                ];
                $attendance_data[] = $future_record;
            } elseif ($is_working) {
                $total_working_days++;
                if (isset($attendance_records_by_date[$date_str])) {
                    $record = $attendance_records_by_date[$date_str];
                    $present_count++;
                    $late_minutes = calculateLateMinutes($record['attendance_time'], $default_start_time);
                    if ($late_minutes > 0) $late_count++;
                    if (!empty($record['departure_time'])) {
                        $early_departure = calculateEarlyDeparture($record['departure_time'], $default_end_time);
                        if ($early_departure > 0) $early_departure_count++;
                        $overtime = calculateOvertime($record['departure_time'], $default_end_time);
                        if ($overtime > 0) $overtime_count++;
                    }
                    $attendance_data[] = $record;
                } else {
                    $absent_count++;
                }
            } elseif (isset($holidays[$date_str])) {
                $holiday_count++;
                $holiday_record = [
                    'attendance_date' => $date_str,
                    'attendance_time' => null,
                    'departure_time' => null,
                    'attendance_type' => null,
                    'status' => 'holiday',
                    'holiday_name' => $holidays[$date_str]['holiday_name'],
                    'holiday_type' => $holidays[$date_str]['holiday_type']
                ];
                $attendance_data[] = $holiday_record;
            } else {
                $weekend_record = [
                    'attendance_date' => $date_str,
                    'attendance_time' => null,
                    'departure_time' => null,
                    'attendance_type' => null,
                    'status' => 'weekend',
                    'holiday_name' => null,
                    'holiday_type' => 'weekend'
                ];
                $attendance_data[] = $weekend_record;
            }
        }
        break;
    case 'yesterday':
        $title = "Yesterday's Attendance";
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $sql = "SELECT a.*, h.holiday_name, h.holiday_type 
                FROM attendance a 
                LEFT JOIN holidays h ON a.attendance_date = h.holiday_date 
                WHERE a.employee_id = ? AND a.attendance_date = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $employee_id, $yesterday);
        $stmt->execute();
        $result = $stmt->get_result();
        $attendance_records = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $is_working = isWorkingDay($yesterday, $default_working_days, $holidays);
        if ($is_working) {
            $total_working_days = 1;
            if (count($attendance_records) > 0) {
                $record = $attendance_records[0];
                $present_count = 1;
                $late_minutes = calculateLateMinutes($record['attendance_time'], $default_start_time);
                if ($late_minutes > 0) $late_count = 1;
                if (!empty($record['departure_time'])) {
                    $early_departure = calculateEarlyDeparture($record['departure_time'], $default_end_time);
                    if ($early_departure > 0) $early_departure_count = 1;
                    $overtime = calculateOvertime($record['departure_time'], $default_end_time);
                    if ($overtime > 0) $overtime_count = 1;
                }
                $attendance_data = $attendance_records;
            } else {
                $absent_count = 1;
                $absent_record = [
                    'attendance_date' => $yesterday,
                    'attendance_time' => null,
                    'departure_time' => null,
                    'attendance_type' => null,
                    'status' => 'absent',
                    'holiday_name' => null,
                    'holiday_type' => null
                ];
                $attendance_data[] = $absent_record;
            }
        } else {
            $holiday_count = isset($holidays[$yesterday]) ? 1 : 0;
            $holiday_record = [
                'attendance_date' => $yesterday,
                'attendance_time' => null,
                'departure_time' => null,
                'attendance_type' => null,
                'status' => 'holiday',
                'holiday_name' => isset($holidays[$yesterday]) ? $holidays[$yesterday]['holiday_name'] : 'Non-working day',
                'holiday_type' => isset($holidays[$yesterday]) ? $holidays[$yesterday]['holiday_type'] : 'weekend'
            ];
            $attendance_data[] = $holiday_record;
        }
        break;
    case 'specific_date':
        $title = "Attendance for " . date('F d, Y', strtotime($specific_date));
        $is_future = isFutureDate($specific_date);
        $sql = "SELECT a.*, h.holiday_name, h.holiday_type 
                FROM attendance a 
                LEFT JOIN holidays h ON a.attendance_date = h.holiday_date 
                WHERE a.employee_id = ? AND a.attendance_date = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $employee_id, $specific_date);
        $stmt->execute();
        $result = $stmt->get_result();
        $attendance_records = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $is_working = isWorkingDay($specific_date, $default_working_days, $holidays);
        if ($is_future) {
            $future_count = 1;
            $future_record = [
                'attendance_date' => $specific_date,
                'attendance_time' => null,
                'departure_time' => null,
                'attendance_type' => null,
                'status' => 'upcoming',
                'holiday_name' => isset($holidays[$specific_date]) ? $holidays[$specific_date]['holiday_name'] : null,
                'holiday_type' => isset($holidays[$specific_date]) ? $holidays[$specific_date]['holiday_type'] : null
            ];
            $attendance_data[] = $future_record;
        } elseif ($is_working) {
            $total_working_days = 1;
            if (count($attendance_records) > 0) {
                $record = $attendance_records[0];
                $present_count = 1;
                $late_minutes = calculateLateMinutes($record['attendance_time'], $default_start_time);
                if ($late_minutes > 0) $late_count = 1;
                if (!empty($record['departure_time'])) {
                    $early_departure = calculateEarlyDeparture($record['departure_time'], $default_end_time);
                    if ($early_departure > 0) $early_departure_count = 1;
                    $overtime = calculateOvertime($record['departure_time'], $default_end_time);
                    if ($overtime > 0) $overtime_count = 1;
                }
                $attendance_data = $attendance_records;
            } else {
                $absent_count = 1;
                $absent_record = [
                    'attendance_date' => $specific_date,
                    'attendance_time' => null,
                    'departure_time' => null,
                    'attendance_type' => null,
                    'status' => 'absent',
                    'holiday_name' => null,
                    'holiday_type' => null
                ];
                $attendance_data[] = $absent_record;
            }
        } else {
            $holiday_count = isset($holidays[$specific_date]) ? 1 : 0;
            $holiday_record = [
                'attendance_date' => $specific_date,
                'attendance_time' => null,
                'departure_time' => null,
                'attendance_type' => null,
                'status' => 'holiday',
                'holiday_name' => isset($holidays[$specific_date]) ? $holidays[$specific_date]['holiday_name'] : 'Non-working day',
                'holiday_type' => isset($holidays[$specific_date]) ? $holidays[$specific_date]['holiday_type'] : 'weekend'
            ];
            $attendance_data[] = $holiday_record;
        }
        break;
    default:
        $title = "Today's Attendance";
        $date_str = date('Y-m-d');
        $is_future = isFutureDate($date_str);
        $sql = "SELECT a.*, h.holiday_name, h.holiday_type 
                FROM attendance a 
                LEFT JOIN holidays h ON a.attendance_date = h.holiday_date 
                WHERE a.employee_id = ? AND a.attendance_date = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $employee_id, $date_str);
        $stmt->execute();
        $result = $stmt->get_result();
        $attendance_records = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $is_working = isWorkingDay($date_str, $default_working_days, $holidays);
        if ($is_future) {
            $future_count = 1;
            $future_record = [
                'attendance_date' => $date_str,
                'attendance_time' => null,
                'departure_time' => null,
                'attendance_type' => null,
                'status' => 'upcoming',
                'holiday_name' => isset($holidays[$date_str]) ? $holidays[$date_str]['holiday_name'] : null,
                'holiday_type' => isset($holidays[$date_str]) ? $holidays[$date_str]['holiday_type'] : null
            ];
            $attendance_data[] = $future_record;
        } elseif ($is_working) {
            $total_working_days = 1;
            if (count($attendance_records) > 0) {
                $record = $attendance_records[0];
                $present_count = 1;
                $late_minutes = calculateLateMinutes($record['attendance_time'], $default_start_time);
                if ($late_minutes > 0) $late_count = 1;
                if (!empty($record['departure_time'])) {
                    $early_departure = calculateEarlyDeparture($record['departure_time'], $default_end_time);
                    if ($early_departure > 0) $early_departure_count = 1;
                    $overtime = calculateOvertime($record['departure_time'], $default_end_time);
                    if ($overtime > 0) $overtime_count = 1;
                }
                $attendance_data = $attendance_records;
            } else {
                $absent_count = 1;
                $absent_record = [
                    'attendance_date' => $date_str,
                    'attendance_time' => null,
                    'departure_time' => null,
                    'attendance_type' => null,
                    'status' => 'absent',
                    'holiday_name' => null,
                    'holiday_type' => null
                ];
                $attendance_data[] = $absent_record;
            }
        } else {
            $holiday_count = isset($holidays[$date_str]) ? 1 : 0;
            $holiday_record = [
                'attendance_date' => $date_str,
                'attendance_time' => null,
                'departure_time' => null,
                'attendance_type' => null,
                'status' => 'holiday',
                'holiday_name' => isset($holidays[$date_str]) ? $holidays[$date_str]['holiday_name'] : 'Non-working day',
                'holiday_type' => isset($holidays[$date_str]) ? $holidays[$date_str]['holiday_type'] : 'weekend'
            ];
            $attendance_data[] = $holiday_record;
        }
        break;
}
// Get month list for dropdown - FIXED: Show all months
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

// Get year list for dropdown
$current_year = date('Y');
$years = [];
// Show current year and next 2 years
for ($year = $current_year - 1; $year <= $current_year + 2; $year++) {
    $years[] = ['year' => $year];
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance History - Wall Touch</title>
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
    </style>
</head>
<body class="min-h-screen bg-gradient-to-br from-gray-50 to-gray-100">
    <!-- Animated Background -->
    <div class="fixed inset-0 -z-10 overflow-hidden">
        <div class="absolute w-32 h-32 top-20 left-10 bg-gradient-to-br from-purple-100 to-purple-50 rounded-full animate-float"></div>
        <div class="absolute w-24 h-24 top-40 right-20 bg-gradient-to-br from-blue-100 to-blue-50 rounded-full animate-float" style="animation-delay: -2s;"></div>
        <div class="absolute w-40 h-40 bottom-20 left-20 bg-gradient-to-br from-indigo-100 to-indigo-50 rounded-full animate-float" style="animation-delay: -4s;"></div>
        <div class="absolute w-28 h-28 bottom-40 right-10 bg-gradient-to-br from-violet-100 to-violet-50 rounded-full animate-float" style="animation-delay: -6s;"></div>
    </div>
    <!-- Main Container -->
    <div class="container mx-auto px-4 py-6 max-w-7xl">
        <!-- Header -->
<div class="bg-white rounded-2xl shadow-xl p-6 mb-8 border-2 border-purple-100 animate-slide-up">
    <div class="flex flex-col md:flex-row items-center justify-between gap-6">

        <!-- Back Button -->
        <a href="dashboard.php"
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
                My Attendance
            </h1>
            <p class="text-gray-600 mt-2">
                View your attendance history and statistics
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

            <!-- User Photo -->
            <a href="dashboard.php" title="Profile">
                <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-full shadow-lg">
                <div class="w-full h-full rounded-full p-[3px]
                            bg-gradient-to-br from-purple-500 to-purple-700">
                    <div class="w-full h-full rounded-full bg-white overflow-hidden">
                        <img
                            src="<?php echo $user_photo; ?>"
                            alt="<?php echo htmlspecialchars($username); ?>"
                            class="w-full h-full object-cover">
                    </div>
                </div>
            </div>
            </a>

            <!-- Logout -->
            <a href="../max/logout.php"
               title="Logout"
               class="w-10 h-10 sm:w-11 sm:h-11
                      rounded-full flex items-center justify-center
                      bg-purple-500 text-black
                      border border-red-200
                      hover:bg-red-600 hover:text-white
                      hover:shadow-lg
                      transition-all duration-300">
                <i class="fas fa-sign-out-alt"></i>
            </a>

        </div>
    </div>
</div>

        <!-- Filters and Statistics -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
            <!-- Filter Panel -->
            <div class="lg:col-span-2">
                <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-purple-100 animate-slide-up">
                    <h3 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
                        <i class="fas fa-filter text-primary mr-2"></i>
                        Filter Attendance
                    </h3>
                    <form method="GET" action="" class="space-y-6">
                        <!-- Quick Filters -->
                        <div class="mb-6">
                            <h4 class="text-lg font-semibold text-gray-700 mb-3">Quick Filters</h4>
                            <div class="flex flex-wrap gap-2">
                                <button type="submit" name="filter_type" value="today" 
                                        class="px-4 py-2 rounded-lg border-2 font-medium transition-all duration-300 <?php echo $filter_type == 'today' ? 'bg-gradient-to-r from-primary/10 to-purple-100 border-primary text-primary' : 'border-gray-200 text-gray-700 hover:border-primary hover:text-primary'; ?>">
                                    <i class="fas fa-calendar-day mr-2"></i>Today
                                </button>
                                <button type="submit" name="filter_type" value="yesterday" 
                                        class="px-4 py-2 rounded-lg border-2 font-medium transition-all duration-300 <?php echo $filter_type == 'yesterday' ? 'bg-gradient-to-r from-primary/10 to-purple-100 border-primary text-primary' : 'border-gray-200 text-gray-700 hover:border-primary hover:text-primary'; ?>">
                                    <i class="fas fa-calendar mr-2"></i>Yesterday
                                </button>
                                <button type="submit" name="filter_type" value="this_week" 
                                        class="px-4 py-2 rounded-lg border-2 font-medium transition-all duration-300 <?php echo $filter_type == 'this_week' ? 'bg-gradient-to-r from-primary/10 to-purple-100 border-primary text-primary' : 'border-gray-200 text-gray-700 hover:border-primary hover:text-primary'; ?>">
                                    <i class="fas fa-calendar-week mr-2"></i>This Week
                                </button>
                                <button type="submit" name="filter_type" value="this_month" 
                                        class="px-4 py-2 rounded-lg border-2 font-medium transition-all duration-300 <?php echo $filter_type == 'this_month' ? 'bg-gradient-to-r from-primary/10 to-purple-100 border-primary text-primary' : 'border-gray-200 text-gray-700 hover:border-primary hover:text-primary'; ?>">
                                    <i class="fas fa-calendar-alt mr-2"></i>This Month
                                </button>
                            </div>
                        </div>
                        <!-- Advanced Filters -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <!-- Month Filter -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Select Month</label>
                                <div class="flex gap-2">
                                    <select name="month" class="flex-1 px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300">
                                        <?php foreach ($months as $month): ?>
                                        <option value="<?php echo $month['month_num']; ?>" <?php echo $filter_month == $month['month_num'] ? 'selected' : ''; ?>>
                                            <?php echo $month['month_name']; ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" name="filter_type" value="custom_month" 
                                            class="px-4 py-3 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl hover:shadow-md transition-all duration-300">
                                        <i class="fas fa-search"></i>
                                    </button>
                                </div>
                            </div>
                            <!-- Year Filter -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Select Year</label>
                                <div class="flex gap-2">
                                    <select name="year" class="flex-1 px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300">
                                        <?php foreach ($years as $year_item): ?>
                                        <option value="<?php echo $year_item['year']; ?>" <?php echo $filter_year == $year_item['year'] ? 'selected' : ''; ?>>
                                            <?php echo $year_item['year']; ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" name="filter_type" value="custom_month" 
                                            class="px-4 py-3 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl hover:shadow-md transition-all duration-300">
                                        <i class="fas fa-search"></i>
                                    </button>
                                </div>
                            </div>
                            <!-- Specific Date -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Specific Date</label>
                                <div class="flex gap-2">
                                    <input type="date" name="specific_date" value="<?php echo $specific_date; ?>" 
                                           class="flex-1 px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300">
                                    <button type="submit" name="filter_type" value="specific_date" 
                                            class="px-4 py-3 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl hover:shadow-md transition-all duration-300">
                                        <i class="fas fa-search"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                    <!-- Current Filter Info -->
                    <div class="mt-6 pt-6 border-t border-gray-200">
                        <div class="flex items-center justify-between">
                            <div>
                                <h4 class="font-semibold text-gray-800"><?php echo $title; ?></h4>
                                <p class="text-sm text-gray-500">
                                    Showing <?php echo count($attendance_data); ?> attendance record(s)
                                </p>
                            </div>
                            <div class="px-4 py-2 bg-gradient-to-r from-primary/10 to-purple-100 text-primary rounded-lg font-semibold">
                                <i class="fas fa-calendar-check mr-2"></i>
                                <?php echo date('M d, Y'); ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Statistics Summary -->
            <div>
                <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-purple-100 animate-slide-up" style="animation-delay: 0.2s;">
                    <h3 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
                        <i class="fas fa-chart-bar text-primary mr-2"></i>
                        Statistics Summary
                    </h3>
                    <div class="space-y-4">
                        <!-- Working Days -->
                        <div class="stat-card bg-gradient-to-r from-blue-50 to-blue-100 border-2 border-blue-300 rounded-xl p-4">
                            <div class="flex items-center justify-between">
                                <div>
                                    <div class="text-sm text-blue-700 font-semibold">Working Days</div>
                                    <div class="text-2xl font-bold text-blue-800"><?php echo $total_working_days; ?></div>
                                </div>
                                <div class="w-12 h-12 bg-gradient-to-r from-blue-500 to-blue-600 rounded-xl flex items-center justify-center">
                                    <i class="fas fa-calendar-alt text-white text-xl"></i>
                                </div>
                            </div>
                        </div>
                        <!-- Present Days -->
                        <div class="stat-card bg-gradient-to-r from-green-50 to-green-100 border-2 border-green-300 rounded-xl p-4">
                            <div class="flex items-center justify-between">
                                <div>
                                    <div class="text-sm text-green-700 font-semibold">Present Days</div>
                                    <div class="text-2xl font-bold text-green-800"><?php echo $present_count; ?></div>
                                    <div class="text-xs text-green-600">
                                        <?php echo $total_working_days > 0 ? round(($present_count / $total_working_days) * 100) : 0; ?>% attendance
                                    </div>
                                </div>
                                <div class="w-12 h-12 bg-gradient-to-r from-green-500 to-green-600 rounded-xl flex items-center justify-center">
                                    <i class="fas fa-check-circle text-white text-xl"></i>
                                </div>
                            </div>
                        </div>
                        <!-- Late Days -->
                        <div class="stat-card bg-gradient-to-r from-orange-50 to-orange-100 border-2 border-orange-300 rounded-xl p-4">
                            <div class="flex items-center justify-between">
                                <div>
                                    <div class="text-sm text-orange-700 font-semibold">Late Days</div>
                                    <div class="text-2xl font-bold text-orange-800"><?php echo $late_count; ?></div>
                                </div>
                                <div class="w-12 h-12 bg-gradient-to-r from-orange-500 to-orange-600 rounded-xl flex items-center justify-center">
                                    <i class="fas fa-clock text-white text-xl"></i>
                                </div>
                            </div>
                        </div>
                        <!-- Absent Days -->
                        <div class="stat-card bg-gradient-to-r from-red-50 to-red-100 border-2 border-red-300 rounded-xl p-4">
                            <div class="flex items-center justify-between">
                                <div>
                                    <div class="text-sm text-red-700 font-semibold">Absent Days</div>
                                    <div class="text-2xl font-bold text-red-800"><?php echo $absent_count; ?></div>
                                </div>
                                <div class="w-12 h-12 bg-gradient-to-r from-red-500 to-red-600 rounded-xl flex items-center justify-center">
                                    <i class="fas fa-times-circle text-white text-xl"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- Attendance Records -->
        <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-purple-100 animate-slide-up" style="animation-delay: 0.3s;">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-xl font-bold text-gray-800 flex items-center">
                    <i class="fas fa-history text-primary mr-2"></i>
                    Attendance Records
                </h3>
                <div class="text-sm text-gray-500">
                    Office Hours: <?php echo date('g:i A', strtotime($default_start_time)); ?> - <?php echo date('g:i A', strtotime($default_end_time)); ?>
                    | Working Days: <?php echo implode(', ', array_map(function($day) { return substr($day, 0, 3); }, $default_working_days)); ?>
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
                            <th class="px-6 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Work Duration</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Type</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($attendance_data as $record): 
                            $date_str = $record['attendance_date'];
                            $day_name = date('l', strtotime($date_str));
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
                                $late_minutes = calculateLateMinutes($record['attendance_time'], $default_start_time);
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
                            $work_duration = '-';
                            if (!empty($record['attendance_time']) && !empty($record['departure_time'])) {
                                $work_duration = calculateWorkDuration($record['attendance_time'], $record['departure_time']) . ' hrs';
                            }
                        ?>
                        <tr class="hover:bg-gray-50 transition-colors">
                            <!-- Date -->
                            <td class="px-6 py-4">
                                <div class="font-semibold text-gray-800">
                                    <?php echo date('M d, Y', strtotime($date_str)); ?>
                                    <?php if ($record['status'] == 'upcoming'): ?>
                                    <span class="text-xs text-indigo-500 ml-1">(Future)</span>
                                    <?php endif; ?>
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
                                <div class="font-medium text-gray-800">
                                    <?php echo date('g:i A', strtotime($record['attendance_time'])); ?>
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
                                <div class="font-medium text-gray-800">
                                    <?php echo date('g:i A', strtotime($record['departure_time'])); ?>
                                </div>
                                <?php else: ?>
                                <span class="text-gray-400">-</span>
                                <?php endif; ?>
                            </td>
                            <!-- Work Duration -->
                            <td class="px-6 py-4">
                                <div class="font-medium text-gray-800">
                                    <?php echo $work_duration; ?>
                                </div>
                            </td>
                            <!-- Status -->
                            <td class="px-6 py-4">
                                <span class="status-badge inline-flex items-center px-3 py-1 rounded-full text-sm font-medium <?php echo $status_class; ?>">
                                    <i class="<?php echo $status_icon; ?> mr-2"></i>
                                    <?php echo $status; ?>
                                </span>
                            </td>
                            <!-- Type -->
                            <td class="px-6 py-4">
                                <div class="text-gray-600">
                                    <?php echo $type_text; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <!-- No records message -->
            <?php else: ?>
            <div class="text-center py-12">
                <div class="text-gray-300 text-6xl mb-4">
                    <i class="fas fa-calendar-times"></i>
                </div>
                <h4 class="text-gray-500 font-medium text-xl mb-3">No Attendance Records Found</h4>
                <p class="text-gray-400 mb-6">
                    No attendance records found for the selected filter.
                </p>
                <a href="?filter_type=today" class="px-6 py-3 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl hover:shadow-md transition-all duration-300 font-medium">
                    <i class="fas fa-calendar-day mr-2"></i>
                    View Today's Attendance
                </a>
            </div>
            <?php endif; ?>
        </div>
        <!-- Detailed Statistics -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mt-8">
            <!-- Late Statistics -->
            <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-orange-100 animate-slide-up" style="animation-delay: 0.4s;">
                <div class="flex items-center mb-4">
                    <div class="w-10 h-10 bg-gradient-to-r from-orange-500 to-orange-600 rounded-xl flex items-center justify-center mr-3">
                        <i class="fas fa-clock text-white"></i>
                    </div>
                    <h4 class="font-bold text-gray-800">Late Arrivals</h4>
                </div>
                <div class="text-center py-4">
                    <div class="text-4xl font-bold text-orange-600 mb-2"><?php echo $late_count; ?></div>
                    <p class="text-sm text-gray-500">Times late in selected period</p>
                </div>
            </div>
            <!-- Early Departure Statistics -->
            <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-yellow-100 animate-slide-up" style="animation-delay: 0.5s;">
                <div class="flex items-center mb-4">
                    <div class="w-10 h-10 bg-gradient-to-r from-yellow-500 to-yellow-600 rounded-xl flex items-center justify-center mr-3">
                        <i class="fas fa-running text-white"></i>
                    </div>
                    <h4 class="font-bold text-gray-800">Early Departures</h4>
                </div>
                <div class="text-center py-4">
                    <div class="text-4xl font-bold text-yellow-600 mb-2"><?php echo $early_departure_count; ?></div>
                    <p class="text-sm text-gray-500">Times left early in selected period</p>
                </div>
            </div>
            <!-- Overtime Statistics -->
            <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-green-100 animate-slide-up" style="animation-delay: 0.6s;">
                <div class="flex items-center mb-4">
                    <div class="w-10 h-10 bg-gradient-to-r from-green-500 to-green-600 rounded-xl flex items-center justify-center mr-3">
                        <i class="fas fa-moon text-white"></i>
                    </div>
                    <h4 class="font-bold text-gray-800">Overtime Hours</h4>
                </div>
                <div class="text-center py-4">
                    <div class="text-4xl font-bold text-green-600 mb-2"><?php echo $overtime_count; ?></div>
                    <p class="text-sm text-gray-500">Times worked overtime in selected period</p>
                </div>
            </div>
            <!-- Future Days Statistics -->
            <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-indigo-100 animate-slide-up" style="animation-delay: 0.7s;">
                <div class="flex items-center mb-4">
                    <div class="w-10 h-10 bg-gradient-to-r from-indigo-500 to-indigo-600 rounded-xl flex items-center justify-center mr-3">
                        <i class="fas fa-calendar-plus text-white"></i>
                    </div>
                    <h4 class="font-bold text-gray-800">Future Days</h4>
                </div>
                <div class="text-center py-4">
                    <div class="text-4xl font-bold text-indigo-600 mb-2"><?php echo $future_count; ?></div>
                    <p class="text-sm text-gray-500">Upcoming days in selected period</p>
                </div>
            </div>
        </div>
        <!-- Footer Info -->
        <div class="mt-8 text-center text-gray-500 text-sm">
            <p>
                <i class="fas fa-info-circle mr-2"></i>
                All times are based on your local timezone. Statistics are calculated based on working days only.
            </p>
            <p class="mt-2">
                Working Days: <?php echo $total_working_days; ?> | 
                Present: <?php echo $present_count; ?> | 
                Absent: <?php echo $absent_count; ?> | 
                Late: <?php echo $late_count; ?> |
                Future: <?php echo $future_count; ?>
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
        // Update date inputs with current date if empty
        const dateInput = document.querySelector('input[name="specific_date"]');
        if (dateInput && !dateInput.value) {
            const today = new Date().toISOString().split('T')[0];
            dateInput.value = today;
        }
        // Add animation to status badges on hover
        document.querySelectorAll('.status-badge').forEach(badge => {
            badge.addEventListener('mouseenter', function() {
                this.style.transform = 'scale(1.05)';
            });
            badge.addEventListener('mouseleave', function() {
                this.style.transform = 'scale(1)';
            });
        });
        // Auto-submit month/year when selected (optional)
        document.querySelectorAll('select[name="month"], select[name="year"]').forEach(select => {
            select.addEventListener('change', function() {
                if (this.name === 'month' || this.name === 'year') {
                    const form = this.closest('form');
                    const monthButton = form.querySelector('button[name="filter_type"][value="custom_month"]');
                    if (monthButton) {
                        form.submit();
                    }
                }
            });
        });
    });
    // Function to print attendance report
    function printAttendanceReport() {
        window.print();
    }
    // Function to export attendance data (placeholder for future implementation)
    function exportAttendanceData() {
        alert('Export feature will be implemented soon!');
    }
    </script>
</body>
</html>