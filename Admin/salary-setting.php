<?php
session_start();

// Check if admin is logged in
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../index.php');
    exit();
}

// Include connection
require_once '../connection.php';

$message = '';
$message_type = '';

// Get current settings
$settings_sql = "SELECT * FROM salary_settings LIMIT 1";
$settings_result = $conn->query($settings_sql);
$settings = $settings_result->fetch_assoc();

// If no settings exist, create default
if (!$settings) {
    $default_sql = "INSERT INTO salary_settings (late_cut_per_minute, absent_cut_per_day, overtime_rate_per_minute, tax_percentage, provident_fund, created_at) 
                    VALUES (2, 500, 3, 10, 5, NOW())";
    $conn->query($default_sql);
    $settings_result = $conn->query($settings_sql);
    $settings = $settings_result->fetch_assoc();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_settings'])) {
    $late_cut = floatval($_POST['late_cut']);
    $absent_cut = floatval($_POST['absent_cut']);
    $overtime_rate = floatval($_POST['overtime_rate']);
    $tax_percentage = floatval($_POST['tax_percentage']);
    $provident_fund = floatval($_POST['provident_fund']);
    $bonus_conditions = $conn->real_escape_string($_POST['bonus_conditions']);
    
    // Update settings
    $update_sql = "UPDATE salary_settings SET 
                    late_cut_per_minute = ?,
                    absent_cut_per_day = ?,
                    overtime_rate_per_minute = ?,
                    tax_percentage = ?,
                    provident_fund = ?,
                    bonus_conditions = ?,
                    updated_at = NOW()";
    
    $stmt = $conn->prepare($update_sql);
    $stmt->bind_param("ddddds", $late_cut, $absent_cut, $overtime_rate, $tax_percentage, $provident_fund, $bonus_conditions);
    
    if ($stmt->execute()) {
        $message = "Salary settings updated successfully!";
        $message_type = "success";
        // Refresh settings
        $settings_result = $conn->query($settings_sql);
        $settings = $settings_result->fetch_assoc();
    } else {
        $message = "Failed to update settings: " . $conn->error;
        $message_type = "error";
    }
    $stmt->close();
}

// Create table if not exists
$table_sql = "CREATE TABLE IF NOT EXISTS salary_settings (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    late_cut_per_minute DECIMAL(10,2) DEFAULT 2.00,
    absent_cut_per_day DECIMAL(10,2) DEFAULT 500.00,
    overtime_rate_per_minute DECIMAL(10,2) DEFAULT 3.00,
    tax_percentage DECIMAL(5,2) DEFAULT 10.00,
    provident_fund DECIMAL(5,2) DEFAULT 5.00,
    bonus_conditions TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)";
$conn->query($table_sql);

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Salary Settings - Wall Touch</title>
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
                        'float': 'float 6s ease-in-out infinite',
                        'pulse-glow': 'pulseGlow 2s ease-in-out infinite'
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
                        float: {
                            '0%, 100%': { transform: 'translateY(0)' },
                            '50%': { transform: 'translateY(-10px)' }
                        },
                        pulseGlow: {
                            '0%, 100%': { boxShadow: '0 0 20px rgba(139, 92, 246, 0.3)' },
                            '50%': { boxShadow: '0 0 30px rgba(139, 92, 246, 0.6)' }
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
        
        .gradient-bg {
            background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
        }
        
        .glass-card {
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        .hover-lift {
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .hover-lift:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.1);
        }
        
        input:focus, textarea:focus, select:focus {
            border-color: #8b5cf6 !important;
            box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.1) !important;
        }
        
        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 60px;
            height: 30px;
        }
        
        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        
        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 34px;
        }
        
        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 22px;
            width: 22px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }
        
        input:checked + .toggle-slider {
            background-color: #10b981;
        }
        
        input:checked + .toggle-slider:before {
            transform: translateX(30px);
        }
    </style>
</head>
<body class="bg-gradient-to-br from-light-green to-light-purple min-h-screen">
    <!-- Animated Background Elements -->
    <div class="fixed inset-0 overflow-hidden -z-10">
        <div class="absolute w-64 h-64 rounded-full bg-gradient-to-r from-purple-200/30 to-pink-200/20 -top-32 -left-32 animate-float"></div>
        <div class="absolute w-96 h-96 rounded-full bg-gradient-to-r from-green-200/20 to-blue-200/20 -bottom-48 -right-48 animate-float" style="animation-delay: -2s;"></div>
        <div class="absolute w-48 h-48 rounded-full bg-gradient-to-r from-purple-300/20 to-indigo-300/20 top-1/3 left-1/4 animate-float" style="animation-delay: -1s;"></div>
    </div>

    <!-- Main Container -->
    <div class="container mx-auto px-4 py-8 max-w-6xl">
        <!-- Header -->
        <div class="bg-white rounded-2xl shadow-xl p-6 mb-8 animate-slide-down border border-purple-100">
            <div class="flex flex-col md:flex-row items-center justify-between gap-6">
                <a href="dashboard.php" 
                   class="w-12 h-12 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl flex items-center justify-center hover:shadow-lg hover:-translate-x-1 transition-all duration-300 shadow-md">
                    <i class="fas fa-arrow-left"></i>
                </a>
                
                <div class="text-center flex-1">
                    <h1 class="text-3xl md:text-4xl font-bold text-transparent bg-gradient-to-r from-primary to-purple-700 bg-clip-text">
                        Salary Settings
                    </h1>
                    <p class="text-gray-600 mt-2">Configure salary calculation rules and deductions</p>
                </div>
                
                <div class="flex items-center gap-3">
                    <span class="px-4 py-2 bg-gradient-to-r from-green-100 to-green-50 text-green-700 rounded-lg font-semibold border border-green-200">
                        <i class="fas fa-cog mr-2"></i>
                        Admin Settings
                    </span>
                </div>
            </div>
        </div>

        <!-- Success/Error Message -->
        <?php if ($message): ?>
        <div class="mb-8 animate-slide-up">
            <div class="<?php echo $message_type == 'success' ? 'bg-gradient-to-r from-green-50 to-emerald-100 border-l-4 border-green-500 text-green-700' : 'bg-gradient-to-r from-red-50 to-red-100 border-l-4 border-red-500 text-red-700'; ?> p-4 rounded-lg shadow">
                <div class="flex items-center">
                    <i class="<?php echo $message_type == 'success' ? 'fas fa-check-circle' : 'fas fa-exclamation-circle'; ?> mr-3"></i>
                    <span><?php echo $message; ?></span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Settings Form -->
        <div class="bg-white rounded-2xl shadow-xl p-6 mb-8 animate-slide-up border border-purple-100">
            <div class="flex items-center justify-between mb-6 pb-4 border-b border-gray-200">
                <h2 class="text-2xl font-bold text-gray-800">
                    <i class="fas fa-money-bill-wave text-primary mr-2"></i>
                    Salary Calculation Rules
                </h2>
                <span class="px-3 py-1 bg-gradient-to-r from-purple-100 to-purple-50 text-purple-700 rounded-lg text-sm font-medium">
                    <i class="fas fa-info-circle mr-1"></i>
                    Applied to all employees
                </span>
            </div>

            <form method="POST" action="" class="space-y-8">
  <!-- 👇 ADD THIS LINE 👇 -->
  <input type="hidden" name="update_settings" value="1">
                <!-- Deductions Section -->
                <div class="bg-gradient-to-r from-red-50 to-red-100 rounded-xl p-6 border border-red-200">
                    <h3 class="text-xl font-bold text-red-700 mb-6 flex items-center">
                        <i class="fas fa-minus-circle mr-2"></i>
                        Salary Deductions
                    </h3>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- Late Arrival Deduction -->
                        <div class="bg-white p-5 rounded-xl border border-red-100 hover-lift">
                            <div class="flex items-start mb-4">
                                <div class="w-12 h-12 rounded-lg bg-gradient-to-r from-red-100 to-red-50 flex items-center justify-center mr-4">
                                    <i class="fas fa-clock text-red-500"></i>
                                </div>
                                <div class="flex-1">
                                    <label class="block text-sm font-semibold text-gray-700 mb-1">
                                        Late Arrival Deduction
                                        <span class="text-red-500">*</span>
                                    </label>
                                    <p class="text-xs text-gray-500 mb-3">Amount deducted per minute of late arrival</p>
                                    <div class="relative">
                                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                            <span class="text-gray-500">৳</span>
                                        </div>
                                        <input type="number" 
                                               name="late_cut" 
                                               step="0.01"
                                               min="0"
                                               max="100"
                                               value="<?php echo isset($settings['late_cut_per_minute']) ? $settings['late_cut_per_minute'] : '2.00'; ?>" 
                                               class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-300 focus:border-red-400 transition-all"
                                               required>
                                        <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                            <span class="text-gray-500">/min</span>
                                        </div>
                                    </div>
                                    <p class="text-xs text-gray-500 mt-2">Example: 2.00 means ৳2 per minute late</p>
                                </div>
                            </div>
                        </div>

                        <!-- Absent Day Deduction -->
                        <div class="bg-white p-5 rounded-xl border border-red-100 hover-lift">
                            <div class="flex items-start mb-4">
                                <div class="w-12 h-12 rounded-lg bg-gradient-to-r from-red-100 to-red-50 flex items-center justify-center mr-4">
                                    <i class="fas fa-user-slash text-red-500"></i>
                                </div>
                                <div class="flex-1">
                                    <label class="block text-sm font-semibold text-gray-700 mb-1">
                                        Absent Day Deduction
                                        <span class="text-red-500">*</span>
                                    </label>
                                    <p class="text-xs text-gray-500 mb-3">Amount deducted per absent day</p>
                                    <div class="relative">
                                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                            <span class="text-gray-500">৳</span>
                                        </div>
                                        <input type="number" 
                                               name="absent_cut" 
                                               step="0.01"
                                               min="0"
                                               max="10000"
                                               value="<?php echo isset($settings['absent_cut_per_day']) ? $settings['absent_cut_per_day'] : '500.00'; ?>" 
                                               class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-300 focus:border-red-400 transition-all"
                                               required>
                                        <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                            <span class="text-gray-500">/day</span>
                                        </div>
                                    </div>
                                    <p class="text-xs text-gray-500 mt-2">Example: 500.00 means ৳500 per absent day</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Overtime & Bonuses -->
                <div class="bg-gradient-to-r from-green-50 to-emerald-100 rounded-xl p-6 border border-green-200">
                    <h3 class="text-xl font-bold text-green-700 mb-6 flex items-center">
                        <i class="fas fa-plus-circle mr-2"></i>
                        Overtime & Additional Payments
                    </h3>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- Overtime Rate -->
                        <div class="bg-white p-5 rounded-xl border border-green-100 hover-lift">
                            <div class="flex items-start mb-4">
                                <div class="w-12 h-12 rounded-lg bg-gradient-to-r from-green-100 to-green-50 flex items-center justify-center mr-4">
                                    <i class="fas fa-moon text-green-500"></i>
                                </div>
                                <div class="flex-1">
                                    <label class="block text-sm font-semibold text-gray-700 mb-1">
                                        Overtime Rate
                                        <span class="text-green-500">*</span>
                                    </label>
                                    <p class="text-xs text-gray-500 mb-3">Amount added per minute of overtime</p>
                                    <div class="relative">
                                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                            <span class="text-gray-500">৳</span>
                                        </div>
                                        <input type="number" 
                                               name="overtime_rate" 
                                               step="0.01"
                                               min="0"
                                               max="100"
                                               value="<?php echo isset($settings['overtime_rate_per_minute']) ? $settings['overtime_rate_per_minute'] : '3.00'; ?>" 
                                               class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-green-300 focus:border-green-400 transition-all"
                                               required>
                                        <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                            <span class="text-gray-500">/min</span>
                                        </div>
                                    </div>
                                    <p class="text-xs text-gray-500 mt-2">Example: 3.00 means ৳3 per minute overtime</p>
                                </div>
                            </div>
                        </div>

                        <!-- Tax Percentage -->
                        <div class="bg-white p-5 rounded-xl border border-green-100 hover-lift">
                            <div class="flex items-start mb-4">
                                <div class="w-12 h-12 rounded-lg bg-gradient-to-r from-green-100 to-green-50 flex items-center justify-center mr-4">
                                    <i class="fas fa-percentage text-green-500"></i>
                                </div>
                                <div class="flex-1">
                                    <label class="block text-sm font-semibold text-gray-700 mb-1">
                                        Tax Deduction
                                        <span class="text-green-500">*</span>
                                    </label>
                                    <p class="text-xs text-gray-500 mb-3">Percentage deducted as income tax</p>
                                    <div class="relative">
                                        <input type="number" 
                                               name="tax_percentage" 
                                               step="0.01"
                                               min="0"
                                               max="50"
                                               value="<?php echo isset($settings['tax_percentage']) ? $settings['tax_percentage'] : '10.00'; ?>" 
                                               class="w-full pr-16 pl-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-green-300 focus:border-green-400 transition-all"
                                               required>
                                        <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                            <span class="text-gray-500">%</span>
                                        </div>
                                    </div>
                                    <p class="text-xs text-gray-500 mt-2">Example: 10.00 means 10% tax deduction</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Provident Fund -->
                    <div class="mt-6 grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- Provident Fund -->
                        <div class="bg-white p-5 rounded-xl border border-green-100 hover-lift">
                            <div class="flex items-start mb-4">
                                <div class="w-12 h-12 rounded-lg bg-gradient-to-r from-green-100 to-green-50 flex items-center justify-center mr-4">
                                    <i class="fas fa-piggy-bank text-green-500"></i>
                                </div>
                                <div class="flex-1">
                                    <label class="block text-sm font-semibold text-gray-700 mb-1">
                                        Provident Fund
                                        <span class="text-green-500">*</span>
                                    </label>
                                    <p class="text-xs text-gray-500 mb-3">Percentage deducted for provident fund</p>
                                    <div class="relative">
                                        <input type="number" 
                                               name="provident_fund" 
                                               step="0.01"
                                               min="0"
                                               max="20"
                                               value="<?php echo isset($settings['provident_fund']) ? $settings['provident_fund'] : '5.00'; ?>" 
                                               class="w-full pr-16 pl-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-green-300 focus:border-green-400 transition-all"
                                               required>
                                        <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                            <span class="text-gray-500">%</span>
                                        </div>
                                    </div>
                                    <p class="text-xs text-gray-500 mt-2">Example: 5.00 means 5% PF deduction</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Bonus Conditions -->
                <div class="bg-gradient-to-r from-purple-50 to-indigo-100 rounded-xl p-6 border border-purple-200">
                    <h3 class="text-xl font-bold text-purple-700 mb-6 flex items-center">
                        <i class="fas fa-gift mr-2"></i>
                        Bonus Conditions
                    </h3>
                    
                    <div class="bg-white p-5 rounded-xl border border-purple-100">
                        <label class="block text-sm font-semibold text-gray-700 mb-3">
                            <i class="fas fa-edit text-purple-500 mr-2"></i>
                            Bonus Rules & Conditions
                        </label>
                        <textarea name="bonus_conditions" 
                                  rows="4"
                                  class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-300 focus:border-purple-400 transition-all"
                                  placeholder="Enter bonus conditions (e.g., 'Full attendance bonus: ৳1000', 'Performance bonus: 5% of basic salary')"><?php echo isset($settings['bonus_conditions']) ? htmlspecialchars($settings['bonus_conditions']) : ''; ?></textarea>
                        <p class="text-xs text-gray-500 mt-2">
                            <i class="fas fa-lightbulb text-yellow-500 mr-1"></i>
                            These conditions will be considered during salary calculation
                        </p>
                    </div>
                </div>

                <!-- Form Actions -->
                <div class="flex justify-end gap-4 pt-6 border-t border-gray-200">
                    <a href="dashboard.php"
                       class="px-8 py-3 bg-gradient-to-r from-gray-100 to-gray-200 text-gray-700 font-bold rounded-xl hover:shadow-lg hover:-translate-y-1 transition-all duration-300">
                        <i class="fas fa-times mr-2"></i>
                        Cancel
                    </a>
                    <button type="submit" 
                            name="update_settings"
                            class="px-8 py-3 bg-gradient-to-r from-primary to-purple-700 text-white font-bold rounded-xl hover:shadow-lg hover:-translate-y-1 transition-all duration-300 animate-pulse-glow">
                        <i class="fas fa-save mr-2"></i>
                        Save Settings
                    </button>
                </div>
            </form>
        </div>

        <!-- Current Settings Summary -->
        <div class="bg-white rounded-2xl shadow-xl p-6 border border-purple-100 animate-slide-up">
            <h3 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
                <i class="fas fa-chart-line text-primary mr-2"></i>
                Current Settings Summary
            </h3>
            
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                <!-- Late Deduction -->
                <div class="bg-gradient-to-r from-red-50 to-red-100 p-5 rounded-xl border border-red-200 text-center">
                    <div class="w-16 h-16 rounded-full bg-white flex items-center justify-center mx-auto mb-4 border-4 border-red-200">
                        <i class="fas fa-clock text-red-500 text-2xl"></i>
                    </div>
                    <div class="text-3xl font-bold text-red-700 mb-2">
                        ৳<?php echo isset($settings['late_cut_per_minute']) ? number_format($settings['late_cut_per_minute'], 2) : '2.00'; ?>
                    </div>
                    <div class="text-sm font-semibold text-red-600">Late per Minute</div>
                    <div class="text-xs text-gray-600 mt-2">Deduction</div>
                </div>

                <!-- Absent Deduction -->
                <div class="bg-gradient-to-r from-red-50 to-red-100 p-5 rounded-xl border border-red-200 text-center">
                    <div class="w-16 h-16 rounded-full bg-white flex items-center justify-center mx-auto mb-4 border-4 border-red-200">
                        <i class="fas fa-user-slash text-red-500 text-2xl"></i>
                    </div>
                    <div class="text-3xl font-bold text-red-700 mb-2">
                        ৳<?php echo isset($settings['absent_cut_per_day']) ? number_format($settings['absent_cut_per_day'], 2) : '500.00'; ?>
                    </div>
                    <div class="text-sm font-semibold text-red-600">Absent per Day</div>
                    <div class="text-xs text-gray-600 mt-2">Deduction</div>
                </div>

                <!-- Overtime Rate -->
                <div class="bg-gradient-to-r from-green-50 to-green-100 p-5 rounded-xl border border-green-200 text-center">
                    <div class="w-16 h-16 rounded-full bg-white flex items-center justify-center mx-auto mb-4 border-4 border-green-200">
                        <i class="fas fa-moon text-green-500 text-2xl"></i>
                    </div>
                    <div class="text-3xl font-bold text-green-700 mb-2">
                        ৳<?php echo isset($settings['overtime_rate_per_minute']) ? number_format($settings['overtime_rate_per_minute'], 2) : '3.00'; ?>
                    </div>
                    <div class="text-sm font-semibold text-green-600">Overtime per Minute</div>
                    <div class="text-xs text-gray-600 mt-2">Addition</div>
                </div>

                <!-- Tax Percentage -->
                <div class="bg-gradient-to-r from-green-50 to-green-100 p-5 rounded-xl border border-green-200 text-center">
                    <div class="w-16 h-16 rounded-full bg-white flex items-center justify-center mx-auto mb-4 border-4 border-green-200">
                        <i class="fas fa-percentage text-green-500 text-2xl"></i>
                    </div>
                    <div class="text-3xl font-bold text-green-700 mb-2">
                        <?php echo isset($settings['tax_percentage']) ? number_format($settings['tax_percentage'], 2) : '10.00'; ?>%
                    </div>
                    <div class="text-sm font-semibold text-green-600">Tax Rate</div>
                    <div class="text-xs text-gray-600 mt-2">Deduction</div>
                </div>
            </div>

            <!-- Last Updated -->
            <div class="mt-8 pt-6 border-t border-gray-200">
                <div class="text-center text-gray-500 text-sm">
                    <i class="fas fa-history mr-2"></i>
                    Last Updated: <?php echo isset($settings['updated_at']) ? date('F j, Y \a\t g:i A', strtotime($settings['updated_at'])) : 'Never'; ?>
                </div>
            </div>
        </div>

        <!-- Information Footer -->
        <div class="mt-8 text-center text-gray-600 text-sm">
            <div class="bg-white p-4 rounded-xl border border-purple-100">
                <p class="mb-2">
                    <i class="fas fa-info-circle text-primary mr-2"></i>
                    These settings will automatically apply to all salary calculations.
                </p>
                <p>
                    <i class="fas fa-exclamation-triangle text-yellow-500 mr-2"></i>
                    Changes will affect future salary calculations only.
                </p>
            </div>
        </div>
    </div>

    <script>
        // Add input validation
        document.addEventListener('DOMContentLoaded', function() {
            const inputs = document.querySelectorAll('input[type="number"]');
            
            inputs.forEach(input => {
                input.addEventListener('change', function() {
                    const min = parseFloat(this.getAttribute('min'));
                    const max = parseFloat(this.getAttribute('max'));
                    const value = parseFloat(this.value);
                    
                    if (value < min) {
                        this.value = min;
                    } else if (value > max) {
                        this.value = max;
                    }
                });
                
                // Add animation on focus
                input.addEventListener('focus', function() {
                    this.parentElement.classList.add('animate-pulse-glow');
                });
                
                input.addEventListener('blur', function() {
                    this.parentElement.classList.remove('animate-pulse-glow');
                });
            });
            
            // Add floating animation to cards
            const cards = document.querySelectorAll('.hover-lift');
            cards.forEach(card => {
                card.addEventListener('mouseenter', () => {
                    card.style.transform = 'translateY(-8px)';
                });
                
                card.addEventListener('mouseleave', () => {
                    card.style.transform = 'translateY(0)';
                });
            });
            
            // Form submission animation
            const form = document.querySelector('form');
            form.addEventListener('submit', function(e) {
                const saveButton = this.querySelector('button[name="update_settings"]');
                saveButton.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Saving...';
                //saveButton.disabled = true;
            });
        });
    </script>
</body>
</html>