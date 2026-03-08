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

// Get current month and year for filters
$current_month = date('m');
$current_year = date('Y');

// Get filter values or set defaults
$selected_month = isset($_GET['month']) ? intval($_GET['month']) : $current_month;
$selected_year = isset($_GET['year']) ? intval($_GET['year']) : $current_year;

// Validate month and year
if ($selected_month < 1 || $selected_month > 12) $selected_month = $current_month;
if ($selected_year < 2020 || $selected_year > 2030) $selected_year = $current_year;

// Get the selected salary record (if month and year are provided)
$selected_salary = null;
$salary_history = [];

// Get salary for selected month/year
if (isset($_GET['month']) && isset($_GET['year'])) {
    $salary_sql = "SELECT * FROM salary_given WHERE employee_id = ? AND month = ? AND year = ?";
    $stmt = $conn->prepare($salary_sql);
    $stmt->bind_param("sii", $employee_id, $selected_month, $selected_year);
    $stmt->execute();
    $salary_result = $stmt->get_result();
    $selected_salary = $salary_result->fetch_assoc();
    $stmt->close();
}

// Get recent 10 salary records for the employee
$recent_sql = "SELECT * FROM salary_given WHERE employee_id = ? ORDER BY year DESC, month DESC LIMIT 10";
$stmt = $conn->prepare($recent_sql);
$stmt->bind_param("s", $employee_id);
$stmt->execute();
$recent_result = $stmt->get_result();

while ($row = $recent_result->fetch_assoc()) {
    $salary_history[] = $row;
}
$stmt->close();

// If no specific salary selected and we have recent records, show the latest one
if (!$selected_salary && !empty($salary_history)) {
    $selected_salary = $salary_history[0];
    $selected_month = $selected_salary['month'];
    $selected_year = $selected_salary['year'];
}

// Get month list for dropdown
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

// Get year list for dropdown (last 3 years and next 1 year)
$years = [];
for ($year = $current_year - 3; $year <= $current_year + 1; $year++) {
    $years[] = $year;
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Salary Details - Wall Touch</title>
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
                        'info-light': '#60a5fa',
                        dark: '#1f2937',
                        'dark-light': '#374151'
                    },
                    animation: {
                        'slide-up': 'slideUp 0.5s ease-out',
                        'slide-in-right': 'slideInRight 0.6s ease-out',
                        'fade-in': 'fadeIn 0.8s ease-out',
                        'bounce-slow': 'bounce 2s infinite',
                        'pulse-glow': 'pulseGlow 2s infinite'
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
                        fadeIn: {
                            '0%': { opacity: '0' },
                            '100%': { opacity: '1' }
                        },
                        pulseGlow: {
                            '0%, 100%': { boxShadow: '0 0 5px rgba(139, 92, 246, 0.5)' },
                            '50%': { boxShadow: '0 0 20px rgba(139, 92, 246, 0.8)' }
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
        
        .salary-card {
            transition: all 0.3s ease;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.1), rgba(255, 255, 255, 0.05));
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .salary-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        
        .modal-overlay {
            background: rgba(0, 0, 0, 0.7);
        }
        
        .modal-content {
            animation: slideUp 0.4s ease-out;
        }
        
        .print-only {
            display: none;
        }
        
        @media print {
            body * {
                visibility: hidden;
            }
            .salary-slip-print, .salary-slip-print * {
                visibility: visible;
            }
            .salary-slip-print {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                background: white;
                padding: 20px;
            }
            .no-print {
                display: none !important;
            }
            .print-only {
                display: block !important;
            }
        }
        
        /* Custom scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
        }
        ::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }
        ::-webkit-scrollbar-thumb {
            background: linear-gradient(135deg, #8b5cf6, #a78bfa);
            border-radius: 10px;
        }
        
        /* Animated background elements */
        .floating-circle {
            animation: float 6s ease-in-out infinite;
        }
        
        @keyframes float {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-20px) rotate(180deg); }
        }
    </style>
</head>
<body class="min-h-screen bg-gradient-to-br from-gray-50 to-gray-100">
    <!-- Animated Background -->
    <div class="fixed inset-0 -z-10 overflow-hidden">
        <div class="absolute w-40 h-40 top-10 left-10 bg-gradient-to-br from-purple-100 to-purple-50 rounded-full floating-circle"></div>
        <div class="absolute w-32 h-32 top-40 right-20 bg-gradient-to-br from-blue-100 to-blue-50 rounded-full floating-circle" style="animation-delay: -1s;"></div>
    </div>

    <!-- Main Container -->
    <div class="container mx-auto px-4 py-6 max-w-7xl">
        <!-- Header -->
        <div class="bg-white rounded-2xl shadow-xl p-6 mb-8 border-2 border-purple-100 animate-slide-up">
            <div class="flex flex-col md:flex-row items-center justify-between gap-6">
                <a href="dashboard.php" 
                   class="w-12 h-12 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl flex items-center justify-center shadow-lg hover:shadow-xl hover:-translate-x-1 transition-all duration-300 no-print">
                    <i class="fas fa-arrow-left"></i>
                </a>
                
                <div class="text-center flex-1">
                    <h1 class="text-3xl md:text-4xl font-bold bg-gradient-to-r from-primary to-purple-700 bg-clip-text text-transparent">
                        <i class="fas fa-money-check-alt mr-3"></i>My Salary Details
                    </h1>
                    <p class="text-gray-600 mt-2">View your complete salary history and download salary slips</p>
                </div>
                
                <div class="flex items-center gap-4">
                    <div class="text-right">
                        <div class="font-semibold text-gray-800"><?php echo htmlspecialchars($employee['full_name']); ?></div>
                        <div class="text-sm text-gray-500"><?php echo htmlspecialchars($employee['employee_id']); ?></div>
                    </div>
                    <div class="w-12 h-12 bg-gradient-to-r from-primary to-purple-600 rounded-xl flex items-center justify-center text-white font-bold shadow-lg">
                        <?php echo substr($employee['full_name'], 0, 1); ?>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
            <!-- Left Column - Filters and Recent Salaries -->
            <div class="lg:col-span-2">
                <!-- Filter Card -->
                <div class="bg-white rounded-2xl shadow-xl p-6 mb-6 border-2 border-purple-100 animate-slide-up">
                    <h3 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
                        <i class="fas fa-filter text-primary mr-3"></i>
                        Select Salary Period
                    </h3>
                    
                    <form method="GET" action="" class="space-y-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Month Selection -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-calendar-alt mr-2"></i>Select Month
                                </label>
                                <select name="month" class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300">
                                    <?php foreach ($months as $month): ?>
                                    <option value="<?php echo $month['num']; ?>" 
                                            <?php echo $selected_month == $month['num'] ? 'selected' : ''; ?>>
                                        <?php echo $month['name']; ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <!-- Year Selection -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-calendar mr-2"></i>Select Year
                                </label>
                                <select name="year" class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300">
                                    <?php foreach ($years as $year): ?>
                                    <option value="<?php echo $year; ?>" 
                                            <?php echo $selected_year == $year ? 'selected' : ''; ?>>
                                        <?php echo $year; ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        
                        <div class="flex flex-col sm:flex-row gap-4">
                            <button type="submit" 
                                    class="flex-1 px-6 py-3 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl hover:shadow-md transition-all duration-300 font-medium text-center">
                                <i class="fas fa-search mr-2"></i>View Salary
                            </button>
                            <a href="view-salary.php" 
                               class="px-6 py-3 bg-gradient-to-r from-gray-200 to-gray-300 text-gray-700 rounded-xl hover:shadow-md transition-all duration-300 font-medium text-center">
                                <i class="fas fa-redo mr-2"></i>Reset
                            </a>
                        </div>
                    </form>
                </div>
                
                <!-- Recent Salary History -->
                <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-purple-100 animate-slide-up">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-xl font-bold text-gray-800 flex items-center">
                            <i class="fas fa-history text-primary mr-3"></i>
                            Recent Salary History (Last 10 Records)
                        </h3>
                        <span class="px-3 py-1 bg-gradient-to-r from-primary/10 to-purple-100 text-primary rounded-full text-sm font-medium">
                            <?php echo count($salary_history); ?> records
                        </span>
                    </div>
                    
                    <?php if (!empty($salary_history)): ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead>
                                <tr class="bg-gradient-to-r from-purple-50 to-purple-100">
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Month/Year</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Basic Salary</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Additions</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Deductions</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Net Salary</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Status</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-purple-700 uppercase">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <?php foreach ($salary_history as $record): 
                                    $month_year = date('F Y', mktime(0, 0, 0, $record['month'], 1, $record['year']));
                                    $is_current = ($record['month'] == $selected_month && $record['year'] == $selected_year);
                                    $total_additions = $record['overtime_addition'] + $record['other_additions'];
                                ?>
                                <tr class="hover:bg-gray-50 transition-colors <?php echo $is_current ? 'bg-gradient-to-r from-primary/5 to-purple-50' : ''; ?>">
                                    <td class="px-4 py-4">
                                        <div class="font-semibold text-gray-800"><?php echo $month_year; ?></div>
                                        <?php if ($is_current): ?>
                                        <div class="text-xs text-primary font-medium">Currently Viewing</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-4 font-medium text-gray-800">
                                        ৳<?php echo number_format($record['basic_salary'], 2); ?>
                                    </td>
                                    <td class="px-4 py-4 font-medium text-green-600">
                                        +৳<?php echo number_format($total_additions, 2); ?>
                                        <div class="text-xs text-gray-500">
                                            Overtime: ৳<?php echo number_format($record['overtime_addition'], 2); ?>
                                        </div>
                                    </td>
                                    <td class="px-4 py-4 font-medium text-red-600">
                                        -৳<?php echo number_format($record['total_deductions'], 2); ?>
                                    </td>
                                    <td class="px-4 py-4 font-bold text-gray-900">
                                        ৳<?php echo number_format($record['net_salary'], 2); ?>
                                    </td>
                                    <td class="px-4 py-4">
                                        <?php if ($record['payment_status'] == 'paid'): ?>
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-gradient-to-r from-green-100 to-green-50 border border-green-300 text-green-800">
                                            <i class="fas fa-check-circle mr-2"></i>Paid
                                        </span>
                                        <?php elseif ($record['payment_status'] == 'pending'): ?>
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-gradient-to-r from-yellow-100 to-yellow-50 border border-yellow-300 text-yellow-800">
                                            <i class="fas fa-clock mr-2"></i>Pending
                                        </span>
                                        <?php else: ?>
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-gradient-to-r from-gray-100 to-gray-50 border border-gray-300 text-gray-800">
                                            <i class="fas fa-question-circle mr-2"></i><?php echo ucfirst($record['payment_status']); ?>
                                        </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-4">
                                        <div class="flex gap-2">
                                            <a href="?month=<?php echo $record['month']; ?>&year=<?php echo $record['year']; ?>" 
                                               class="px-3 py-1 bg-gradient-to-r from-primary/10 to-purple-100 text-primary rounded-lg hover:shadow-sm transition-all duration-300 text-sm font-medium">
                                                <i class="fas fa-eye mr-1"></i>View
                                            </a>
                                            <button onclick="printSalarySlip(<?php echo $record['id']; ?>)" 
                                                    class="px-3 py-1 bg-gradient-to-r from-green-50 to-green-100 text-green-700 border border-green-300 rounded-lg hover:shadow-sm transition-all duration-300 text-sm font-medium">
                                                <i class="fas fa-print mr-1"></i>Print
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="text-center py-12">
                        <div class="text-gray-300 text-6xl mb-4">
                            <i class="fas fa-file-invoice-dollar"></i>
                        </div>
                        <h4 class="text-gray-500 font-medium text-xl mb-3">No Salary Records Found</h4>
                        <p class="text-gray-400 mb-6">
                            You don't have any salary records yet.
                        </p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Right Column - Selected Salary Details -->
            <div class="lg:col-span-1">
                <div class="sticky top-6">
                    <!-- Selected Salary Card -->
                    <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-primary/20 animate-slide-in-right">
                        <div class="text-center mb-6">
                            <div class="w-16 h-16 bg-gradient-to-r from-primary to-purple-600 rounded-2xl flex items-center justify-center mx-auto mb-4 shadow-lg">
                                <i class="fas fa-money-bill-wave text-white text-2xl"></i>
                            </div>
                            <h3 class="text-xl font-bold text-gray-800">
                                <?php echo isset($selected_salary) ? date('F Y', mktime(0, 0, 0, $selected_month, 1, $selected_year)) : 'Select Salary'; ?>
                            </h3>
                            <p class="text-gray-500 text-sm mt-1">
                                <?php echo isset($selected_salary) ? 'Complete Salary Breakdown' : 'Choose a month to view salary'; ?>
                            </p>
                        </div>
                        
                        <?php if (isset($selected_salary)): 
                            // Calculate total additions
                            $total_additions = $selected_salary['overtime_addition'] + $selected_salary['other_additions'];
                        ?>
                        <!-- Salary Statistics -->
                        <div class="space-y-4 mb-6">
                            <!-- Net Salary -->
                            <div class="bg-gradient-to-r from-green-50 to-green-100 border-2 border-green-200 rounded-xl p-4">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <div class="text-sm text-green-700 font-medium">Net Salary</div>
                                        <div class="text-2xl font-bold text-green-800">
                                            ৳<?php echo number_format($selected_salary['net_salary'], 2); ?>
                                        </div>
                                        <div class="text-xs text-green-600 mt-1">
                                            Total after all adjustments
                                        </div>
                                    </div>
                                    <div class="w-10 h-10 bg-gradient-to-r from-green-500 to-green-600 rounded-lg flex items-center justify-center">
                                        <i class="fas fa-wallet text-white"></i>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Total Salary + Additions -->
                            <div class="bg-gradient-to-r from-blue-50 to-blue-100 border-2 border-blue-200 rounded-xl p-4">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <div class="text-sm text-blue-700 font-medium">Total Salary + Additions</div>
                                        <div class="text-xl font-bold text-blue-800">
                                            ৳<?php echo number_format($selected_salary['total_salary'] + $total_additions, 2); ?>
                                        </div>
                                        <div class="text-xs text-blue-600 mt-1">
                                            Base: ৳<?php echo number_format($selected_salary['total_salary'], 2); ?> 
                                            + Additions: ৳<?php echo number_format($total_additions, 2); ?>
                                        </div>
                                    </div>
                                    <div class="w-10 h-10 bg-gradient-to-r from-blue-500 to-blue-600 rounded-lg flex items-center justify-center">
                                        <i class="fas fa-calculator text-white"></i>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Additions -->
                            <div class="bg-gradient-to-r from-teal-50 to-teal-100 border-2 border-teal-200 rounded-xl p-4">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <div class="text-sm text-teal-700 font-medium">Total Additions</div>
                                        <div class="text-xl font-bold text-teal-800">
                                            +৳<?php echo number_format($total_additions, 2); ?>
                                        </div>
                                        <div class="text-xs text-teal-600 mt-1">
                                            Overtime: ৳<?php echo number_format($selected_salary['overtime_addition'], 2); ?>
                                            + Other: ৳<?php echo number_format($selected_salary['other_additions'], 2); ?>
                                        </div>
                                    </div>
                                    <div class="w-10 h-10 bg-gradient-to-r from-teal-500 to-teal-600 rounded-lg flex items-center justify-center">
                                        <i class="fas fa-plus-circle text-white"></i>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Deductions -->
                            <div class="bg-gradient-to-r from-orange-50 to-orange-100 border-2 border-orange-200 rounded-xl p-4">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <div class="text-sm text-orange-700 font-medium">Total Deductions</div>
                                        <div class="text-xl font-bold text-orange-800">
                                            -৳<?php echo number_format($selected_salary['total_deductions'], 2); ?>
                                        </div>
                                    </div>
                                    <div class="w-10 h-10 bg-gradient-to-r from-orange-500 to-orange-600 rounded-lg flex items-center justify-center">
                                        <i class="fas fa-minus-circle text-white"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Action Buttons -->
                        <div class="space-y-3">
                            <button onclick="openSalaryModal()" 
                                    class="w-full px-4 py-3 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl hover:shadow-md transition-all duration-300 font-medium flex items-center justify-center">
                                <i class="fas fa-eye mr-3"></i>View Full Details
                            </button>
                            <button onclick="printSalarySlip(<?php echo $selected_salary['id']; ?>)" 
                                    class="w-full px-4 py-3 bg-gradient-to-r from-green-500 to-green-600 text-white rounded-xl hover:shadow-md transition-all duration-300 font-medium flex items-center justify-center">
                                <i class="fas fa-print mr-3"></i>Print Salary Slip
                            </button>
                        </div>
                        
                        <!-- Payment Status -->
                        <div class="mt-6 pt-6 border-t border-gray-200">
                            <div class="flex items-center justify-between">
                                <div>
                                    <div class="text-sm text-gray-500">Payment Status</div>
                                    <div class="font-medium text-gray-800">
                                        <?php echo ucfirst($selected_salary['payment_status']); ?>
                                    </div>
                                </div>
                                <?php if ($selected_salary['payment_status'] == 'paid'): ?>
                                <div class="px-3 py-1 bg-gradient-to-r from-green-100 to-green-50 text-green-800 rounded-full text-sm font-medium">
                                    <i class="fas fa-check mr-1"></i>Paid
                                </div>
                                <?php elseif ($selected_salary['payment_status'] == 'pending'): ?>
                                <div class="px-3 py-1 bg-gradient-to-r from-yellow-100 to-yellow-50 text-yellow-800 rounded-full text-sm font-medium">
                                    <i class="fas fa-clock mr-1"></i>Pending
                                </div>
                                <?php else: ?>
                                <div class="px-3 py-1 bg-gradient-to-r from-gray-100 to-gray-50 text-gray-800 rounded-full text-sm font-medium">
                                    <?php echo ucfirst($selected_salary['payment_status']); ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php if ($selected_salary['payment_date']): ?>
                            <div class="mt-3 text-sm text-gray-500">
                                Paid on: <?php echo date('F d, Y', strtotime($selected_salary['payment_date'])); ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <?php else: ?>
                        <!-- No Salary Selected -->
                        <div class="text-center py-8">
                            <div class="text-gray-300 text-5xl mb-4">
                                <i class="fas fa-search"></i>
                            </div>
                            <h4 class="text-gray-500 font-medium text-lg mb-2">No Salary Selected</h4>
                            <p class="text-gray-400 text-sm">
                                Select a month and year to view complete salary details
                            </p>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                </div>
            </div>
        </div>
        
        <!-- Footer Info -->
       
    </div>
    
    <!-- Salary Details Modal -->
    <?php if (isset($selected_salary)): 
        $total_additions = $selected_salary['overtime_addition'] + $selected_salary['other_additions'];
        $gross_salary = $selected_salary['total_salary'] + $total_additions;
    ?>
    <div id="salaryModal" class="fixed inset-0 z-50 overflow-y-auto modal-overlay hidden">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="fixed inset-0 bg-black opacity-70" onclick="closeSalaryModal()"></div>
            
            <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-4xl modal-content">
                <!-- Modal Header -->
                <div class="sticky top-0 bg-gradient-to-r from-primary to-purple-700 text-white rounded-t-2xl p-6 z-10">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-2xl font-bold flex items-center">
                                <i class="fas fa-file-invoice-dollar mr-3"></i>
                                Complete Salary Details - <?php echo date('F Y', mktime(0, 0, 0, $selected_month, 1, $selected_year)); ?>
                            </h3>
                            <p class="text-primary-light mt-1">
                                <?php echo htmlspecialchars($employee['full_name']); ?> (<?php echo htmlspecialchars($employee['employee_id']); ?>)
                            </p>
                        </div>
                        <button onclick="closeSalaryModal()" 
                                class="w-10 h-10 bg-white/20 hover:bg-white/30 rounded-full flex items-center justify-center transition-all duration-300">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
                
                <!-- Modal Body -->
                <div class="p-6 max-h-[70vh] overflow-y-auto">
                    <!-- Salary Slip Printable Area -->
                    <div id="salarySlipContent" class="salary-slip-print">
                        <!-- Company Header -->
                        <div class="text-center mb-8 border-b pb-6">
                            <h2 class="text-3xl font-bold text-gray-800">WALL TOUCH LTD.</h2>
                            <p class="text-gray-600">Complete Salary Payment Slip</p>
                            <p class="text-sm text-gray-500 mt-2">
                                Period: <?php echo date('F Y', mktime(0, 0, 0, $selected_month, 1, $selected_year)); ?>
                            </p>
                        </div>
                        
                        <!-- Employee Info -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                            <div class="bg-gradient-to-r from-gray-50 to-gray-100 p-4 rounded-xl">
                                <h4 class="font-bold text-gray-700 mb-3 flex items-center">
                                    <i class="fas fa-user mr-2"></i>Employee Information
                                </h4>
                                <div class="space-y-2">
                                    <div class="flex">
                                        <span class="w-32 text-gray-600">Name:</span>
                                        <span class="font-medium"><?php echo htmlspecialchars($employee['full_name']); ?></span>
                                    </div>
                                    <div class="flex">
                                        <span class="w-32 text-gray-600">Employee ID:</span>
                                        <span class="font-medium"><?php echo htmlspecialchars($employee['employee_id']); ?></span>
                                    </div>
                                    <div class="flex">
                                        <span class="w-32 text-gray-600">Department:</span>
                                        <span class="font-medium">Not Specified</span>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="bg-gradient-to-r from-blue-50 to-blue-100 p-4 rounded-xl">
                                <h4 class="font-bold text-gray-700 mb-3 flex items-center">
                                    <i class="fas fa-calendar-alt mr-2"></i>Payment Information
                                </h4>
                                <div class="space-y-2">
                                    <div class="flex">
                                        <span class="w-32 text-gray-600">Payment Status:</span>
                                        <span class="font-medium"><?php echo ucfirst($selected_salary['payment_status']); ?></span>
                                    </div>
                                    <div class="flex">
                                        <span class="w-32 text-gray-600">Payment Date:</span>
                                        <span class="font-medium">
                                            <?php echo $selected_salary['payment_date'] ? date('F d, Y', strtotime($selected_salary['payment_date'])) : 'Not Paid'; ?>
                                        </span>
                                    </div>
                                    <div class="flex">
                                        <span class="w-32 text-gray-600">Payment Method:</span>
                                        <span class="font-medium"><?php echo $selected_salary['payment_method'] ? ucfirst(str_replace('_', ' ', $selected_salary['payment_method'])) : 'N/A'; ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Complete Salary Breakdown -->
                        <div class="mb-8">
                            <h4 class="text-xl font-bold text-gray-800 mb-4 flex items-center">
                                <i class="fas fa-money-bill-wave mr-2"></i>
                                Complete Salary Breakdown
                            </h4>
                            
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                <!-- Earnings -->
                                <div class="border-2 border-green-200 rounded-xl overflow-hidden">
                                    <div class="bg-gradient-to-r from-green-500 to-green-600 text-white p-3 font-bold">
                                        <i class="fas fa-plus-circle mr-2"></i>Basic Salary & Allowances
                                    </div>
                                    <div class="p-4 space-y-3">
                                        <div class="flex justify-between">
                                            <span class="text-gray-700">Basic Salary</span>
                                            <span class="font-medium">৳<?php echo number_format($selected_salary['basic_salary'], 2); ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-700">House Rent</span>
                                            <span class="font-medium">৳<?php echo number_format($selected_salary['house_rent'], 2); ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-700">Medical Allowance</span>
                                            <span class="font-medium">৳<?php echo number_format($selected_salary['medical_allowance'], 2); ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-700">Transport Allowance</span>
                                            <span class="font-medium">৳<?php echo number_format($selected_salary['transport_allowance'], 2); ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-700">Bonus</span>
                                            <span class="font-medium">৳<?php echo number_format($selected_salary['bonus'], 2); ?></span>
                                        </div>
                                        <div class="flex justify-between border-t pt-2">
                                            <span class="font-bold text-gray-800">Total Salary</span>
                                            <span class="font-bold text-green-700">৳<?php echo number_format($selected_salary['total_salary'], 2); ?></span>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Additions -->
                                <div class="border-2 border-teal-200 rounded-xl overflow-hidden">
                                    <div class="bg-gradient-to-r from-teal-500 to-teal-600 text-white p-3 font-bold">
                                        <i class="fas fa-plus-circle mr-2"></i>Additions
                                    </div>
                                    <div class="p-4 space-y-3">
                                        <div class="flex justify-between">
                                            <span class="text-gray-700">Overtime Addition</span>
                                            <span class="font-medium text-teal-600">+৳<?php echo number_format($selected_salary['overtime_addition'], 2); ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-700">Other Additions</span>
                                            <span class="font-medium text-teal-600">+৳<?php echo number_format($selected_salary['other_additions'], 2); ?></span>
                                        </div>
                                        <div class="flex justify-between border-t pt-2">
                                            <span class="font-bold text-gray-800">Total Additions</span>
                                            <span class="font-bold text-teal-700">+৳<?php echo number_format($total_additions, 2); ?></span>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Deductions -->
                                <div class="border-2 border-red-200 rounded-xl overflow-hidden">
                                    <div class="bg-gradient-to-r from-red-500 to-red-600 text-white p-3 font-bold">
                                        <i class="fas fa-minus-circle mr-2"></i>Deductions
                                    </div>
                                    <div class="p-4 space-y-3">
                                        <div class="flex justify-between">
                                            <span class="text-gray-700">Late Deductions</span>
                                            <span class="font-medium text-red-600">-৳<?php echo number_format($selected_salary['late_deduction'], 2); ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-700">Absent Deductions</span>
                                            <span class="font-medium text-red-600">-৳<?php echo number_format($selected_salary['absent_deduction'], 2); ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-700">Tax Deduction</span>
                                            <span class="font-medium text-red-600">-৳<?php echo number_format($selected_salary['tax_deduction'], 2); ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-700">PF Deduction</span>
                                            <span class="font-medium text-red-600">-৳<?php echo number_format($selected_salary['pf_deduction'], 2); ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-700">Other Deductions</span>
                                            <span class="font-medium text-red-600">-৳<?php echo number_format($selected_salary['other_deductions'], 2); ?></span>
                                        </div>
                                        <div class="flex justify-between border-t pt-2">
                                            <span class="font-bold text-gray-800">Total Deductions</span>
                                            <span class="font-bold text-red-700">-৳<?php echo number_format($selected_salary['total_deductions'], 2); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Salary Calculation Summary -->
                        <div class="bg-gradient-to-r from-primary/10 to-purple-100 border-2 border-primary/30 rounded-xl p-6 mb-6">
                            <h4 class="text-lg font-bold text-gray-800 mb-4 text-center">Salary Calculation</h4>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                <div class="text-center">
                                    <div class="text-sm text-gray-600">Total Salary</div>
                                    <div class="text-xl font-bold text-gray-800">৳<?php echo number_format($selected_salary['total_salary'], 2); ?></div>
                                    <div class="text-xs text-gray-500">Basic + Allowances</div>
                                </div>
                                <div class="text-center">
                                    <div class="text-sm text-gray-600">Additions</div>
                                    <div class="text-xl font-bold text-teal-600">+৳<?php echo number_format($total_additions, 2); ?></div>
                                    <div class="text-xs text-gray-500">Overtime + Others</div>
                                </div>
                                <div class="text-center">
                                    <div class="text-sm text-gray-600">Gross Salary</div>
                                    <div class="text-2xl font-bold text-blue-700">৳<?php echo number_format($gross_salary, 2); ?></div>
                                    <div class="text-xs text-gray-500">Total Salary + Additions</div>
                                </div>
                            </div>
                            
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mt-6 pt-6 border-t">
                                <div class="text-center">
                                    <div class="text-sm text-gray-600">Deductions</div>
                                    <div class="text-xl font-bold text-red-600">-৳<?php echo number_format($selected_salary['total_deductions'], 2); ?></div>
                                    <div class="text-xs text-gray-500">All deductions</div>
                                </div>
                                <div class="text-center md:col-span-2">
                                    <div class="text-sm text-gray-600">Net Payable Salary</div>
                                    <div class="text-3xl font-bold text-green-700">৳<?php echo number_format($selected_salary['net_salary'], 2); ?></div>
                                    <div class="text-xs text-gray-500">Gross Salary - Deductions</div>
                                </div>
                            </div>
                            
                            <!-- Formula Display -->
                            
                        </div>
                        
                        <!-- Additional Notes -->
                        <?php if (!empty($selected_salary['override_notes']) || !empty($selected_salary['payment_notes'])): ?>
                        <div class="border-t pt-6">
                            <h4 class="font-bold text-gray-700 mb-3">Additional Notes</h4>
                            <?php if (!empty($selected_salary['override_notes'])): ?>
                            <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4 mb-3">
                                <div class="text-sm text-yellow-800"><?php echo htmlspecialchars($selected_salary['override_notes']); ?></div>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($selected_salary['payment_notes'])): ?>
                            <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                                <div class="text-sm text-blue-800"><?php echo htmlspecialchars($selected_salary['payment_notes']); ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Print Footer -->
                        <div class="border-t pt-6 mt-8 text-center text-gray-500 text-sm print-only">
                            <p>This is a computer-generated document. No signature required.</p>
                            <p class="mt-2">Generated on: <?php echo date('F d, Y h:i A'); ?></p>
                        </div>
                    </div>
                </div>
                
                <!-- Modal Footer -->
                <div class="sticky bottom-0 bg-gray-50 rounded-b-2xl p-6 border-t flex flex-col sm:flex-row gap-4">
                    <button onclick="printSalarySlip(<?php echo $selected_salary['id']; ?>)" 
                            class="flex-1 px-6 py-3 bg-gradient-to-r from-green-500 to-green-600 text-white rounded-xl hover:shadow-md transition-all duration-300 font-medium flex items-center justify-center">
                        <i class="fas fa-print mr-3"></i>Print Salary Slip
                    </button>
                    <button onclick="closeSalaryModal()" 
                            class="flex-1 px-6 py-3 bg-gradient-to-r from-gray-200 to-gray-300 text-gray-700 rounded-xl hover:shadow-md transition-all duration-300 font-medium">
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <script>
    // Open Salary Modal
    function openSalaryModal() {
        const modal = document.getElementById('salaryModal');
        if (modal) {
            modal.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }
    }
    
    // Close Salary Modal
    function closeSalaryModal() {
        const modal = document.getElementById('salaryModal');
        if (modal) {
            modal.classList.add('hidden');
            document.body.style.overflow = 'auto';
        }
    }
    
    // Print Salary Slip
    function printSalarySlip(salaryId) {
        // Create a new window for printing
        const printWindow = window.open('', '_blank');
        
        // Get current date
        const currentDate = new Date().toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
        
        // Get the salary slip content HTML
        const content = `
            <!DOCTYPE html>
            <html>
            <head>
                <title>Salary Slip - <?php echo date('F Y', mktime(0, 0, 0, $selected_month, 1, $selected_year)); ?></title>
                <style>
                    body { 
                        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
                        margin: 20px; 
                        color: #333; 
                        background: #fff;
                    }
                    .header { 
                        text-align: center; 
                        margin-bottom: 30px; 
                        padding-bottom: 20px; 
                        border-bottom: 3px solid #8b5cf6;
                    }
                    .company-name { 
                        font-size: 28px; 
                        font-weight: bold; 
                        color: #8b5cf6; 
                        margin-bottom: 5px; 
                    }
                    .document-title { 
                        font-size: 18px; 
                        color: #666; 
                        margin-bottom: 10px; 
                    }
                    .info-section { 
                        margin-bottom: 25px; 
                    }
                    .section-title { 
                        font-size: 16px; 
                        font-weight: bold; 
                        color: #8b5cf6; 
                        margin-bottom: 10px; 
                        padding-bottom: 5px; 
                        border-bottom: 1px solid #e5e7eb; 
                    }
                    .grid-2 { 
                        display: grid; 
                        grid-template-columns: 1fr 1fr; 
                        gap: 20px; 
                        margin-bottom: 20px; 
                    }
                    .salary-breakdown { 
                        margin-bottom: 30px; 
                    }
                    .breakdown-grid {
                        display: grid;
                        grid-template-columns: 1fr 1fr 1fr;
                        gap: 15px;
                        margin-bottom: 20px;
                    }
                    .earnings { 
                        border: 2px solid #10b981; 
                        border-radius: 8px; 
                        overflow: hidden; 
                    }
                    .earnings-header { 
                        background: #10b981; 
                        color: white; 
                        padding: 10px; 
                        font-weight: bold; 
                        text-align: center;
                    }
                    .additions { 
                        border: 2px solid #0d9488; 
                        border-radius: 8px; 
                        overflow: hidden; 
                    }
                    .additions-header { 
                        background: #0d9488; 
                        color: white; 
                        padding: 10px; 
                        font-weight: bold; 
                        text-align: center;
                    }
                    .deductions { 
                        border: 2px solid #ef4444; 
                        border-radius: 8px; 
                        overflow: hidden; 
                    }
                    .deductions-header { 
                        background: #ef4444; 
                        color: white; 
                        padding: 10px; 
                        font-weight: bold; 
                        text-align: center;
                    }
                    .breakdown-content { 
                        padding: 15px; 
                    }
                    .breakdown-row { 
                        display: flex; 
                        justify-content: space-between; 
                        margin-bottom: 8px; 
                        padding-bottom: 8px;
                        border-bottom: 1px dashed #e5e7eb;
                    }
                    .breakdown-total { 
                        display: flex; 
                        justify-content: space-between; 
                        font-weight: bold; 
                        padding-top: 10px; 
                        margin-top: 10px; 
                        border-top: 2px solid #e5e7eb; 
                    }
                    .summary { 
                        background: #f8fafc; 
                        padding: 20px; 
                        border-radius: 8px; 
                        margin-bottom: 20px; 
                        border: 2px solid #e2e8f0;
                    }
                    .summary-grid { 
                        display: grid; 
                        grid-template-columns: 1fr 1fr 1fr; 
                        gap: 15px; 
                        text-align: center; 
                        margin-bottom: 15px;
                    }
                    .calculation-formula {
                        background: #fefce8;
                        padding: 15px;
                        border-radius: 6px;
                        margin-top: 15px;
                        border-left: 4px solid #f59e0b;
                    }
                    .net-salary { 
                        font-size: 24px; 
                        font-weight: bold; 
                        color: #059669; 
                    }
                    .footer { 
                        text-align: center; 
                        font-size: 12px; 
                        color: #6b7280; 
                        margin-top: 30px; 
                        padding-top: 15px; 
                        border-top: 1px solid #e5e7eb; 
                    }
                    @media print {
                        body { margin: 0; padding: 20px; }
                        .no-print { display: none !important; }
                        @page { margin: 20mm; }
                    }
                    @media screen and (max-width: 768px) {
                        .grid-2, .breakdown-grid, .summary-grid { grid-template-columns: 1fr; }
                    }
                </style>
            </head>
            <body>
                <div class="header">
                    <div class="company-name">WALL TOUCH LTD.</div>
                    <div class="document-title">Complete Salary Payment Slip</div>
                    <div>Period: <?php echo date('F Y', mktime(0, 0, 0, $selected_month, 1, $selected_year)); ?></div>
                </div>
                
                <div class="grid-2">
                    <div class="info-section">
                        <div class="section-title">Employee Information</div>
                        <div><strong>Name:</strong> <?php echo htmlspecialchars($employee['full_name']); ?></div>
                        <div><strong>Employee ID:</strong> <?php echo htmlspecialchars($employee['employee_id']); ?></div>
                        <div><strong>Department:</strong> Not Specified</div>
                    </div>
                    
                    <div class="info-section">
                        <div class="section-title">Payment Information</div>
                        <div><strong>Payment Status:</strong> <?php echo ucfirst($selected_salary['payment_status']); ?></div>
                        <div><strong>Payment Date:</strong> <?php echo $selected_salary['payment_date'] ? date('F d, Y', strtotime($selected_salary['payment_date'])) : 'Not Paid'; ?></div>
                        <div><strong>Payment Method:</strong> <?php echo $selected_salary['payment_method'] ? ucfirst(str_replace('_', ' ', $selected_salary['payment_method'])) : 'N/A'; ?></div>
                    </div>
                </div>
                
                <div class="salary-breakdown">
                    <div class="section-title">Complete Salary Breakdown</div>
                    <div class="breakdown-grid">
                        <div class="earnings">
                            <div class="earnings-header">Basic Salary & Allowances</div>
                            <div class="breakdown-content">
                                <div class="breakdown-row">
                                    <span>Basic Salary</span>
                                    <span>৳<?php echo number_format($selected_salary['basic_salary'], 2); ?></span>
                                </div>
                                <div class="breakdown-row">
                                    <span>House Rent</span>
                                    <span>৳<?php echo number_format($selected_salary['house_rent'], 2); ?></span>
                                </div>
                                <div class="breakdown-row">
                                    <span>Medical Allowance</span>
                                    <span>৳<?php echo number_format($selected_salary['medical_allowance'], 2); ?></span>
                                </div>
                                <div class="breakdown-row">
                                    <span>Transport Allowance</span>
                                    <span>৳<?php echo number_format($selected_salary['transport_allowance'], 2); ?></span>
                                </div>
                                <div class="breakdown-row">
                                    <span>Bonus</span>
                                    <span>৳<?php echo number_format($selected_salary['bonus'], 2); ?></span>
                                </div>
                                <div class="breakdown-total">
                                    <span>Total Salary</span>
                                    <span style="color: #059669;">৳<?php echo number_format($selected_salary['total_salary'], 2); ?></span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="additions">
                            <div class="additions-header">Additions</div>
                            <div class="breakdown-content">
                                <div class="breakdown-row">
                                    <span>Overtime Addition</span>
                                    <span style="color: #0d9488;">+৳<?php echo number_format($selected_salary['overtime_addition'], 2); ?></span>
                                </div>
                                <div class="breakdown-row">
                                    <span>Other Additions</span>
                                    <span style="color: #0d9488;">+৳<?php echo number_format($selected_salary['other_additions'], 2); ?></span>
                                </div>
                                <div class="breakdown-total">
                                    <span>Total Additions</span>
                                    <span style="color: #0d9488;">+৳<?php echo number_format($total_additions, 2); ?></span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="deductions">
                            <div class="deductions-header">Deductions</div>
                            <div class="breakdown-content">
                                <div class="breakdown-row">
                                    <span>Late Deductions</span>
                                    <span style="color: #dc2626;">-৳<?php echo number_format($selected_salary['late_deduction'], 2); ?></span>
                                </div>
                                <div class="breakdown-row">
                                    <span>Absent Deductions</span>
                                    <span style="color: #dc2626;">-৳<?php echo number_format($selected_salary['absent_deduction'], 2); ?></span>
                                </div>
                                <div class="breakdown-row">
                                    <span>Tax Deduction</span>
                                    <span style="color: #dc2626;">-৳<?php echo number_format($selected_salary['tax_deduction'], 2); ?></span>
                                </div>
                                <div class="breakdown-row">
                                    <span>PF Deduction</span>
                                    <span style="color: #dc2626;">-৳<?php echo number_format($selected_salary['pf_deduction'], 2); ?></span>
                                </div>
                                <div class="breakdown-row">
                                    <span>Other Deductions</span>
                                    <span style="color: #dc2626;">-৳<?php echo number_format($selected_salary['other_deductions'], 2); ?></span>
                                </div>
                                <div class="breakdown-total">
                                    <span>Total Deductions</span>
                                    <span style="color: #dc2626;">-৳<?php echo number_format($selected_salary['total_deductions'], 2); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="summary">
                    <div class="section-title">Salary Calculation Summary</div>
                    <div class="summary-grid">
                        <div>
                            <div>Total Salary</div>
                            <div style="font-size: 20px; font-weight: bold; color: #374151;">
                                ৳<?php echo number_format($selected_salary['total_salary'], 2); ?>
                            </div>
                            <div style="font-size: 12px; color: #6b7280;">Basic + Allowances</div>
                        </div>
                        <div>
                            <div>Total Additions</div>
                            <div style="font-size: 20px; font-weight: bold; color: #0d9488;">
                                +৳<?php echo number_format($total_additions, 2); ?>
                            </div>
                            <div style="font-size: 12px; color: #6b7280;">Overtime + Others</div>
                        </div>
                        <div>
                            <div>Gross Salary</div>
                            <div style="font-size: 22px; font-weight: bold; color: #1d4ed8;">
                                ৳<?php echo number_format($gross_salary, 2); ?>
                            </div>
                            <div style="font-size: 12px; color: #6b7280;">Total Salary + Additions</div>
                        </div>
                    </div>
                    
                    
                    
                </div>
                
                <?php if (!empty($selected_salary['override_notes']) || !empty($selected_salary['payment_notes'])): ?>
                <div class="info-section">
                    <div class="section-title">Additional Notes</div>
                    <?php if (!empty($selected_salary['override_notes'])): ?>
                    <div style="background: #fef3c7; padding: 10px; border-radius: 5px; margin-bottom: 10px; border-left: 4px solid #f59e0b;">
                        <?php echo htmlspecialchars($selected_salary['override_notes']); ?>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($selected_salary['payment_notes'])): ?>
                    <div style="background: #dbeafe; padding: 10px; border-radius: 5px; border-left: 4px solid #3b82f6;">
                        <?php echo htmlspecialchars($selected_salary['payment_notes']); ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <div class="footer">
                    <p>This is a computer-generated document. No signature required.</p>
                    <p>Generated on: ${currentDate}</p>
                </div>
                
                <script>
                    window.onload = function() {
                        window.print();
                        // Close the window after printing
                        setTimeout(function() {
                            window.close();
                        }, 1000);
                    }
                <\/script>
            </body>
            </html>
        `;
        
        printWindow.document.open();
        printWindow.document.write(content);
        printWindow.document.close();
    }
    
    // Close modal on Escape key
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeSalaryModal();
        }
    });
    
    // Add hover effects to salary cards
    document.addEventListener('DOMContentLoaded', function() {
        // Add animation to salary cards
        document.querySelectorAll('.salary-card').forEach(card => {
            card.addEventListener('mouseenter', function() {
                this.style.transform = 'translateY(-5px) scale(1.02)';
            });
            card.addEventListener('mouseleave', function() {
                this.style.transform = 'translateY(0) scale(1)';
            });
        });
        
        // Auto-focus on month select when page loads with selected salary
        <?php if (isset($selected_salary)): ?>
        const monthSelect = document.querySelector('select[name="month"]');
        if (monthSelect) {
            monthSelect.focus();
        }
        <?php endif; ?>
    });
    </script>
</body>
</html>