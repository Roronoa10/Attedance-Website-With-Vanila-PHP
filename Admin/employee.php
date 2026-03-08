<?php
session_start();

// Check if admin is logged in
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../index.php');
    exit();
}

// Include connection
require_once '../connection.php';

// Handle employee deletion
if (isset($_POST['action']) && $_POST['action'] == 'delete_employee') {
    $employee_id = $_POST['employee_id'];
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Delete from salary table first (foreign key constraint)
        $sql1 = "DELETE FROM employee_salary WHERE employee_id = ?";
        $stmt1 = $conn->prepare($sql1);
        $stmt1->bind_param("s", $employee_id);
        $stmt1->execute();
        $stmt1->close();
        
        // Delete from employees table
        $sql2 = "DELETE FROM employees WHERE employee_id = ?";
        $stmt2 = $conn->prepare($sql2);
        $stmt2->bind_param("s", $employee_id);
        
        if ($stmt2->execute()) {
            $conn->commit();
            $success_message = "Employee deleted successfully!";
        } else {
            throw new Exception("Failed to delete employee.");
        }
        $stmt2->close();
        
    } catch (Exception $e) {
        $conn->rollback();
        $error_message = $e->getMessage();
    }
}

// Handle employee update via AJAX
if (isset($_POST['action']) && $_POST['action'] == 'update_employee') {
    $response = ['success' => false, 'message' => ''];
    
    $employee_id = $_POST['employee_id'];
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $emergency_contact = trim($_POST['emergency_contact']);
    $emergency_contact_name = trim($_POST['emergency_contact_name']);
    $emergency_relation = trim($_POST['emergency_relation']);
    $status = trim($_POST['status']);
    $admin_notes = trim($_POST['admin_notes']);
    
    // Update employee information
    $sql = "UPDATE employees SET 
            full_name = ?, 
            email = ?, 
            phone = ?, 
            emergency_contact = ?,
            emergency_contact_name = ?,
            emergency_relation = ?,
            status = ?,
            admin_notes = ?
            WHERE employee_id = ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        "sssssssss", 
        $full_name, 
        $email, 
        $phone, 
        $emergency_contact,
        $emergency_contact_name,
        $emergency_relation,
        $status,
        $admin_notes,
        $employee_id
    );
    
    if ($stmt->execute()) {
        $response['success'] = true;
        $response['message'] = "Employee information updated successfully!";
    } else {
        $response['message'] = "Failed to update employee information.";
    }
    $stmt->close();
    
    header('Content-Type: application/json');
    echo json_encode($response);
    exit();
}

// Handle salary update via AJAX
if (isset($_POST['action']) && $_POST['action'] == 'update_salary') {
    $response = ['success' => false, 'message' => ''];
    
    $employee_id = $_POST['employee_id'];
    $basic_salary = floatval($_POST['basic_salary']);
    $house_rent = floatval($_POST['house_rent']);
    $medical_allowance = floatval($_POST['medical_allowance']);
    $transport_allowance = floatval($_POST['transport_allowance']);
    $bonus = floatval($_POST['bonus']);
    $effective_from = $_POST['effective_from'];
    
    // Check if salary record exists
    $check_sql = "SELECT id FROM employee_salary WHERE employee_id = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("s", $employee_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        // Update existing salary
        $sql = "UPDATE employee_salary SET 
                basic_salary = ?, 
                house_rent = ?, 
                medical_allowance = ?, 
                transport_allowance = ?, 
                bonus = ?,
                effective_from = ?
                WHERE employee_id = ?";
    } else {
        // Insert new salary record
        $sql = "INSERT INTO employee_salary 
                (employee_id, basic_salary, house_rent, medical_allowance, transport_allowance, bonus, effective_from) 
                VALUES (?, ?, ?, ?, ?, ?, ?)";
    }
    
    $stmt = $conn->prepare($sql);
    
    if ($check_result->num_rows > 0) {
        $stmt->bind_param("dddddss", 
            $basic_salary, $house_rent, $medical_allowance, 
            $transport_allowance, $bonus, $effective_from, $employee_id
        );
    } else {
        $stmt->bind_param("sddddds", 
            $employee_id, $basic_salary, $house_rent, $medical_allowance, 
            $transport_allowance, $bonus, $effective_from
        );
    }
    
    if ($stmt->execute()) {
        $response['success'] = true;
        $response['message'] = "Salary information updated successfully!";
        
        // Get updated total salary
        $total_sql = "SELECT total_salary FROM employee_salary WHERE employee_id = ?";
        $total_stmt = $conn->prepare($total_sql);
        $total_stmt->bind_param("s", $employee_id);
        $total_stmt->execute();
        $total_result = $total_stmt->get_result();
        
        if ($total_row = $total_result->fetch_assoc()) {
            $response['total_salary'] = number_format($total_row['total_salary'], 2);
        }
        $total_stmt->close();
        
    } else {
        $response['message'] = "Failed to update salary information.";
    }
    
    $stmt->close();
    $check_stmt->close();
    
    header('Content-Type: application/json');
    echo json_encode($response);
    exit();
}

// Get employee details for modal
if (isset($_GET['action']) && $_GET['action'] == 'get_employee' && isset($_GET['id'])) {
    $employee_id = $_GET['id'];
    
    // Get employee details
    $sql = "SELECT * FROM employees WHERE employee_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $employee_id);
    $stmt->execute();
    $employee = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    // Get salary details
    $salary_sql = "SELECT * FROM employee_salary WHERE employee_id = ?";
    $salary_stmt = $conn->prepare($salary_sql);
    $salary_stmt->bind_param("s", $employee_id);
    $salary_stmt->execute();
    $salary = $salary_stmt->get_result()->fetch_assoc();
    $salary_stmt->close();
    
    $response = [
        'employee' => $employee,
        'salary' => $salary
    ];
    
    header('Content-Type: application/json');
    echo json_encode($response);
    exit();
}

// Search functionality
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

// Build query
$query = "SELECT e.*, 
          COALESCE(s.total_salary, 0) as current_salary,
          s.effective_from as salary_effective_from
          FROM employees e 
          LEFT JOIN employee_salary s ON e.employee_id = s.employee_id
          WHERE 1=1";

$params = [];
$types = "";

if (!empty($search)) {
    $query .= " AND (e.full_name LIKE ? OR e.employee_id LIKE ? OR e.email LIKE ? OR e.phone LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term]);
    $types .= "ssss";
}

if (!empty($status_filter) && $status_filter != 'all') {
    $query .= " AND e.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

$query .= " ORDER BY e.registration_date DESC";

// Prepare and execute
$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$employees = [];
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $employees[] = $row;
    }
}

// Get statistics
$stats_sql = "SELECT 
              COUNT(*) as total_employees,
              SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_employees,
              SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_employees,
              SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_employees
              FROM employees";
$stats_result = $conn->query($stats_sql);
$stats = $stats_result->fetch_assoc();

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Management - Wall Touch</title>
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
                        danger: '#ef4444',
                        'danger-light': '#fca5a5',
                        warning: '#f59e0b',
                        'warning-light': '#fde68a'
                    },
                    animation: {
                        'slide-down': 'slideDown 0.5s ease',
                        'modal-slide': 'modalSlide 0.3s ease',
                        'spin': 'spin 1s linear infinite'
                    },
                    keyframes: {
                        slideDown: {
                            'from': { opacity: '0', transform: 'translateY(-20px)' },
                            'to': { opacity: '1', transform: 'translateY(0)' }
                        },
                        modalSlide: {
                            'from': { opacity: '0', transform: 'translateY(-30px)' },
                            'to': { opacity: '1', transform: 'translateY(0)' }
                        },
                        spin: {
                            'to': { transform: 'rotate(360deg)' }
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
    </style>
</head>
<body class="bg-gradient-to-br from-gray-50 to-gray-100 min-h-screen">
    <!-- Loading Spinner -->
    <div id="loadingSpinner" class="hidden fixed inset-0 bg-white bg-opacity-80 z-50 flex items-center justify-center">
        <div class="w-12 h-12 border-4 border-gray-200 border-t-primary rounded-full animate-spin"></div>
    </div>
    
    <!-- Employee Modal -->
    <div id="employeeModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-40 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-4xl max-h-[90vh] overflow-hidden animate-modal-slide">
            <!-- Modal Header -->
            <div class="bg-gradient-to-r from-primary to-purple-700 text-white p-6">
                <div class="flex justify-between items-center">
                    <h2 class="text-2xl font-bold" id="modalTitle">Employee Details</h2>
                    <button onclick="closeModal()" class="text-white hover:bg-white/20 w-10 h-10 rounded-lg flex items-center justify-center transition-colors">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
            
            <!-- Modal Body -->
            <div class="p-6 overflow-y-auto max-h-[calc(90vh-200px)]">
                <!-- Tabs -->
                <div class="flex border-b border-gray-200 mb-6">
                    <button onclick="switchTab('personal')" 
                            class="tab-personal px-6 py-3 font-medium text-gray-600 hover:text-primary transition-colors border-b-2 border-transparent data-[active=true]:border-primary data-[active=true]:text-primary"
                            data-active="true">
                        Personal Info
                    </button>
                    <button onclick="switchTab('salary')" 
                            class="tab-salary px-6 py-3 font-medium text-gray-600 hover:text-primary transition-colors border-b-2 border-transparent data-[active=false]:border-transparent data-[active=false]:text-gray-600"
                            data-active="false">
                        Salary Details
                    </button>
                </div>
                
                <form id="employeeForm">
                    <input type="hidden" id="modalEmployeeId" name="employee_id">
                    
                    <!-- Personal Info Tab -->
                    <div id="personalTab" class="tab-content">
                        <!-- Photo Section -->
                        <div class="text-center mb-8">
                            <img id="modalEmployeePhoto" src="../uploads/emp/default_employee.jpg" 
                                 alt="Employee Photo" 
                                 class="w-40 h-40 rounded-full object-cover border-4 border-primary/20 shadow-lg mx-auto mb-3">
                            <p class="text-sm text-gray-500">Employee Photo</p>
                        </div>
                        
                        <!-- Basic Information -->
                        <div class="mb-8">
                            <h3 class="text-lg font-semibold text-primary mb-4 pb-2 border-b border-primary/10">Basic Information</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Full Name *</label>
                                    <input type="text" id="modalFullName" name="full_name" 
                                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors" required>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Employee ID</label>
                                    <input type="text" id="modalEmployeeIdField" 
                                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg bg-gray-50 cursor-not-allowed" readonly>
                                </div>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Email Address *</label>
                                    <input type="email" id="modalEmail" name="email" 
                                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors" required>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Phone Number *</label>
                                    <input type="text" id="modalPhone" name="phone" 
                                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors" required>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Emergency Contact -->
                        <div class="mb-8">
                            <h3 class="text-lg font-semibold text-primary mb-4 pb-2 border-b border-primary/10">Emergency Contact</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Contact Name *</label>
                                    <input type="text" id="modalEmergencyName" name="emergency_contact_name" 
                                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors" required>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Contact Number *</label>
                                    <input type="text" id="modalEmergencyContact" name="emergency_contact" 
                                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors" required>
                                </div>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Relationship *</label>
                                <input type="text" id="modalEmergencyRelation" name="emergency_relation" 
                                       class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors" required>
                            </div>
                        </div>
                        
                        <!-- Account Information -->
                        <div class="mb-8">
                            <h3 class="text-lg font-semibold text-primary mb-4 pb-2 border-b border-primary/10">Account Information</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Registration Date</label>
                                    <input type="text" id="modalRegDate" 
                                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg bg-gray-50 cursor-not-allowed" readonly>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Account Status *</label>
                                    <select id="modalStatus" name="status" 
                                            class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors" required>
                                        <option value="pending">Pending</option>
                                        <option value="active">Active</option>
                                        <option value="inactive">Inactive</option>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Admin Notes</label>
                                <textarea id="modalAdminNotes" name="admin_notes" 
                                          class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors min-h-[100px]"></textarea>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Salary Tab -->
                    <div id="salaryTab" class="tab-content hidden">
                        <div>
                            <h3 class="text-lg font-semibold text-primary mb-4 pb-2 border-b border-primary/10">Salary Structure</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Basic Salary *</label>
                                    <input type="number" id="modalBasicSalary" name="basic_salary" step="0.01" min="0"
                                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors" required>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">House Rent Allowance</label>
                                    <input type="number" id="modalHouseRent" name="house_rent" step="0.01" min="0"
                                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors">
                                </div>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Medical Allowance</label>
                                    <input type="number" id="modalMedicalAllowance" name="medical_allowance" step="0.01" min="0"
                                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Transport Allowance</label>
                                    <input type="number" id="modalTransportAllowance" name="transport_allowance" step="0.01" min="0"
                                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors">
                                </div>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Bonus & Other Allowance</label>
                                    <input type="number" id="modalBonus" name="bonus" step="0.01" min="0"
                                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Effective From *</label>
                                    <input type="date" id="modalEffectiveFrom" name="effective_from"
                                           class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors" required>
                                </div>
                            </div>
                            
                            <!-- Total Salary Display -->
                            <div class="bg-gradient-to-r from-secondary/5 to-green-100/50 border border-secondary/20 rounded-xl p-6">
                                <div class="text-center pt-4 border-t border-dashed border-secondary/30">
                                    <div id="totalSalaryDisplay" class="text-3xl font-bold text-secondary">৳ 0.00</div>
                                    <div class="text-sm text-gray-600 mt-1">Total Monthly Salary</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Modal Footer -->
            <div class="border-t border-gray-200 p-6">
                <div class="flex justify-end gap-3">
                    <button onclick="closeModal()"
                            class="px-6 py-2.5 bg-gray-100 text-gray-700 font-medium rounded-lg hover:bg-gray-200 transition-colors">
                        <i class="fas fa-times mr-2"></i>
                        Cancel
                    </button>
                    <button onclick="saveEmployee()" id="saveButton"
                            class="px-6 py-2.5 bg-gradient-to-r from-secondary to-emerald-500 text-white font-medium rounded-lg hover:opacity-90 transition-opacity shadow-lg shadow-secondary/20">
                        <i class="fas fa-save mr-2"></i>
                        Save Changes
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Confirmation Modal -->
    <div id="confirmationModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-40 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md animate-modal-slide">
            <div class="bg-gradient-to-r from-danger to-red-500 text-white p-6 rounded-t-2xl">
                <div class="flex justify-between items-center">
                    <h2 class="text-xl font-bold">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        Confirm Deletion
                    </h2>
                    <button onclick="closeConfirmationModal()" class="text-white hover:bg-white/20 w-10 h-10 rounded-lg flex items-center justify-center transition-colors">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
            
            <div class="p-6">
                <div class="bg-gradient-to-r from-warning/10 to-yellow-50 border border-warning/20 rounded-xl p-4 mb-4">
                    <h3 class="text-warning font-semibold mb-2 flex items-center">
                        <i class="fas fa-exclamation-circle mr-2"></i>
                        Warning: This action cannot be undone!
                    </h3>
                    <p class="text-gray-700 text-sm" id="confirmationText">
                        Are you sure you want to delete this employee? This will permanently remove all their records including attendance and salary information.
                    </p>
                </div>
                <p class="text-gray-600 text-sm">
                    <strong>Note:</strong> This action is irreversible. Please make sure you want to proceed.
                </p>
            </div>
            
            <div class="border-t border-gray-200 p-6">
                <div class="flex justify-end gap-3">
                    <button onclick="closeConfirmationModal()"
                            class="px-5 py-2 bg-gray-100 text-gray-700 font-medium rounded-lg hover:bg-gray-200 transition-colors">
                        <i class="fas fa-times mr-2"></i>
                        Cancel
                    </button>
                    <form method="POST" id="deleteForm" class="inline">
                        <input type="hidden" name="action" value="delete_employee">
                        <input type="hidden" name="employee_id" id="deleteEmployeeId">
                        <button type="submit"
                                class="px-5 py-2 bg-gradient-to-r from-danger to-red-500 text-white font-medium rounded-lg hover:opacity-90 transition-opacity">
                            <i class="fas fa-trash mr-2"></i>
                            Delete Employee
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Container -->
    <div class="container mx-auto px-4 py-6 max-w-7xl">
        <!-- Header -->
        <div class="bg-white rounded-2xl shadow-lg border border-purple-100 p-6 mb-6">
            <div class="flex flex-col md:flex-row items-center justify-between gap-4 mb-6">
                <a href="dashboard.php" 
                   class="w-12 h-12 bg-gradient-to-r from-primary to-purple-700 text-white rounded-xl flex items-center justify-center hover:shadow-lg hover:-translate-x-1 transition-all duration-300 shadow-md shadow-primary/20">
                    <i class="fas fa-arrow-left"></i>
                </a>
                <div class="text-center">
                    <h1 class="text-3xl md:text-4xl font-bold text-primary mb-2">Employee Management</h1>
                    <p class="text-gray-600">Manage all employees in the system</p>
                </div>
                <div class="w-12"></div>
            </div>
        </div>
        
        <!-- Messages -->
        <?php if (isset($success_message)): ?>
            <div class="mb-6 bg-gradient-to-r from-secondary/10 to-emerald-50 border-l-4 border-secondary text-emerald-800 px-4 py-3 rounded-lg animate-slide-down">
                <div class="flex items-center">
                    <i class="fas fa-check-circle text-secondary mr-3"></i>
                    <span><?php echo $success_message; ?></span>
                </div>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error_message)): ?>
            <div class="mb-6 bg-gradient-to-r from-danger/10 to-red-50 border-l-4 border-danger text-red-800 px-4 py-3 rounded-lg animate-slide-down">
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle text-danger mr-3"></i>
                    <span><?php echo $error_message; ?></span>
                </div>
            </div>
        <?php endif; ?>
        
        <!-- Statistics -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
            <!-- Total Employees -->
            <div class="bg-white rounded-xl shadow-lg border border-purple-100 p-5 hover:shadow-xl hover:-translate-y-1 transition-all duration-300">
                <div class="flex items-center">
                    <div class="w-14 h-14 rounded-lg bg-gradient-to-r from-primary/10 to-purple-100 flex items-center justify-center mr-4">
                        <i class="fas fa-users text-primary text-xl"></i>
                    </div>
                    <div>
                        <div class="text-2xl font-bold text-gray-800"><?php echo $stats['total_employees']; ?></div>
                        <div class="text-sm text-gray-600">Total Employees</div>
                    </div>
                </div>
            </div>
            
            <!-- Active Employees -->
            <div class="bg-white rounded-xl shadow-lg border border-emerald-100 p-5 hover:shadow-xl hover:-translate-y-1 transition-all duration-300">
                <div class="flex items-center">
                    <div class="w-14 h-14 rounded-lg bg-gradient-to-r from-secondary/10 to-emerald-100 flex items-center justify-center mr-4">
                        <i class="fas fa-user-check text-secondary text-xl"></i>
                    </div>
                    <div>
                        <div class="text-2xl font-bold text-gray-800"><?php echo $stats['active_employees']; ?></div>
                        <div class="text-sm text-gray-600">Active Employees</div>
                    </div>
                </div>
            </div>
            
            <!-- Pending Employees -->
            <div class="bg-white rounded-xl shadow-lg border border-amber-100 p-5 hover:shadow-xl hover:-translate-y-1 transition-all duration-300">
                <div class="flex items-center">
                    <div class="w-14 h-14 rounded-lg bg-gradient-to-r from-warning/10 to-amber-100 flex items-center justify-center mr-4">
                        <i class="fas fa-user-clock text-warning text-xl"></i>
                    </div>
                    <div>
                        <div class="text-2xl font-bold text-gray-800"><?php echo $stats['pending_employees']; ?></div>
                        <div class="text-sm text-gray-600">Pending Approval</div>
                    </div>
                </div>
            </div>
            
            <!-- Inactive Employees -->
            <div class="bg-white rounded-xl shadow-lg border border-red-100 p-5 hover:shadow-xl hover:-translate-y-1 transition-all duration-300">
                <div class="flex items-center">
                    <div class="w-14 h-14 rounded-lg bg-gradient-to-r from-danger/10 to-red-100 flex items-center justify-center mr-4">
                        <i class="fas fa-user-slash text-danger text-xl"></i>
                    </div>
                    <div>
                        <div class="text-2xl font-bold text-gray-800"><?php echo $stats['inactive_employees']; ?></div>
                        <div class="text-sm text-gray-600">Inactive Employees</div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Search and Filter -->
        <div class="bg-white rounded-2xl shadow-lg border border-purple-100 p-6 mb-6">
            <form method="GET" action="" id="searchForm">
                <!-- Search Box -->
                <div class="relative mb-5">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <i class="fas fa-search text-gray-400"></i>
                    </div>
                    <input type="text" name="search" 
                           value="<?php echo htmlspecialchars($search); ?>"
                           class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors"
                           placeholder="Search by name, ID, email, or phone...">
                </div>
                
                <!-- Filter Buttons -->
                <div class="flex flex-wrap gap-2">
                    <button type="button" onclick="setFilter('all')"
                            class="filter-btn px-4 py-2 rounded-lg border transition-all duration-200 <?php echo empty($status_filter) || $status_filter == 'all' ? 'bg-gradient-to-r from-primary to-purple-600 text-white border-primary shadow-md shadow-primary/20' : 'bg-white text-gray-700 border-gray-300 hover:border-primary hover:text-primary'; ?>">
                        All Employees
                    </button>
                    <button type="button" onclick="setFilter('active')"
                            class="filter-btn px-4 py-2 rounded-lg border transition-all duration-200 <?php echo $status_filter == 'active' ? 'bg-gradient-to-r from-secondary to-emerald-500 text-white border-secondary shadow-md shadow-secondary/20' : 'bg-white text-gray-700 border-gray-300 hover:border-secondary hover:text-secondary'; ?>">
                        Active
                    </button>
                    <button type="button" onclick="setFilter('pending')"
                            class="filter-btn px-4 py-2 rounded-lg border transition-all duration-200 <?php echo $status_filter == 'pending' ? 'bg-gradient-to-r from-warning to-amber-500 text-white border-warning shadow-md shadow-warning/20' : 'bg-white text-gray-700 border-gray-300 hover:border-warning hover:text-warning'; ?>">
                        Pending
                    </button>
                    <button type="button" onclick="setFilter('inactive')"
                            class="filter-btn px-4 py-2 rounded-lg border transition-all duration-200 <?php echo $status_filter == 'inactive' ? 'bg-gradient-to-r from-danger to-red-500 text-white border-danger shadow-md shadow-danger/20' : 'bg-white text-gray-700 border-gray-300 hover:border-danger hover:text-danger'; ?>">
                        Inactive
                    </button>
                </div>
                <input type="hidden" name="status" id="statusFilter" value="<?php echo htmlspecialchars($status_filter); ?>">
            </form>
        </div>
        
        <!-- Employees Table -->
        <div class="bg-white rounded-2xl shadow-lg border border-purple-100 overflow-hidden">
            <!-- Table Header -->
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-primary">Employee List</h3>
            </div>
            
            <!-- Table Content -->
            <div class="overflow-x-auto">
                <?php if (empty($employees)): ?>
                    <!-- Empty State -->
                    <div class="text-center py-12 px-4">
                        <div class="text-primary text-5xl mb-4">
                            <i class="fas fa-users-slash"></i>
                        </div>
                        <h3 class="text-xl font-bold text-primary mb-2">No Employees Found</h3>
                        <p class="text-gray-600 max-w-md mx-auto mb-6">
                            <?php if (!empty($search) || !empty($status_filter)): ?>
                                No employees match your search criteria. Try different search terms or filters.
                            <?php else: ?>
                                No employees are registered in the system yet.
                            <?php endif; ?>
                        </p>
                    </div>
                <?php else: ?>
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gradient-to-r from-primary/5 to-purple-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-semibold text-primary uppercase tracking-wider">Photo</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold text-primary uppercase tracking-wider">Employee Details</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold text-primary uppercase tracking-wider">Contact</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold text-primary uppercase tracking-wider">Status</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold text-primary uppercase tracking-wider">Salary</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold text-primary uppercase tracking-wider">Registration Date</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold text-primary uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-100">
                            <?php foreach ($employees as $employee): ?>
                            <?php 
                            $emp_photo = '../uploads/emp/default_employee.jpg';
                            if (!empty($employee['photo']) && file_exists('../' . $employee['photo'])) {
                                $emp_photo = '../' . $employee['photo'];
                            }
                            
                            $status_classes = [
                                'active' => 'bg-gradient-to-r from-secondary/10 to-emerald-100 text-secondary border border-secondary/20',
                                'pending' => 'bg-gradient-to-r from-warning/10 to-amber-100 text-warning border border-warning/20',
                                'inactive' => 'bg-gradient-to-r from-danger/10 to-red-100 text-danger border border-danger/20'
                            ];
                            $status_class = $status_classes[$employee['status']] ?? '';
                            ?>
                            <tr class="hover:bg-purple-50/50 transition-colors duration-200">
                                <!-- Photo -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <img src="<?php echo $emp_photo; ?>" 
                                         alt="<?php echo htmlspecialchars($employee['full_name']); ?>" 
                                         class="w-12 h-12 rounded-full object-cover border-2 border-primary/20">
                                </td>
                                
                                <!-- Employee Details -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="font-medium text-gray-900"><?php echo htmlspecialchars($employee['full_name']); ?></div>
                                    <div class="text-sm text-gray-500"><?php echo htmlspecialchars($employee['employee_id']); ?></div>
                                </td>
                                
                                <!-- Contact -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm text-gray-900"><?php echo htmlspecialchars($employee['email']); ?></div>
                                    <div class="text-sm text-gray-500"><?php echo htmlspecialchars($employee['phone']); ?></div>
                                </td>
                                
                                <!-- Status -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="px-3 py-1 text-xs font-medium rounded-full <?php echo $status_class; ?>">
                                        <?php echo ucfirst($employee['status']); ?>
                                    </span>
                                </td>
                                
                                <!-- Salary -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-semibold text-gray-900">৳ <?php echo number_format($employee['current_salary'], 2); ?></div>
                                    <?php if (!empty($employee['salary_effective_from'])): ?>
                                        <div class="text-xs text-gray-500">Since <?php echo date('M Y', strtotime($employee['salary_effective_from'])); ?></div>
                                    <?php endif; ?>
                                </td>
                                
                                <!-- Registration Date -->
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                    <?php echo date('M j, Y', strtotime($employee['registration_date'])); ?>
                                </td>
                                
                                <!-- Actions -->
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <div class="flex items-center space-x-2">
                                        <!-- View Button -->
                                        <button onclick="viewEmployee('<?php echo $employee['employee_id']; ?>')"
                                                class="w-9 h-9 rounded-lg bg-gradient-to-r from-blue-500/10 to-blue-100 text-blue-600 hover:from-blue-500 hover:to-blue-600 hover:text-white transition-all duration-200 flex items-center justify-center"
                                                title="View Details">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        
                                        <!-- Edit Button -->
                                        <button onclick="editEmployee('<?php echo $employee['employee_id']; ?>')"
                                                class="w-9 h-9 rounded-lg bg-gradient-to-r from-primary/10 to-purple-100 text-primary hover:from-primary hover:to-purple-600 hover:text-white transition-all duration-200 flex items-center justify-center"
                                                title="Edit Employee">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        
                                        <!-- Delete Button -->
                                        <button onclick="confirmDelete('<?php echo $employee['employee_id']; ?>', '<?php echo htmlspecialchars($employee['full_name']); ?>')"
                                                class="w-9 h-9 rounded-lg bg-gradient-to-r from-danger/10 to-red-100 text-danger hover:from-danger hover:to-red-500 hover:text-white transition-all duration-200 flex items-center justify-center"
                                                title="Delete Employee">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        let currentEmployeeId = null;
        let currentViewMode = 'view';
        
        // Set filter and submit form
        function setFilter(status) {
            document.getElementById('statusFilter').value = status;
            document.getElementById('searchForm').submit();
        }
        
        // View employee details
        function viewEmployee(employeeId) {
            currentViewMode = 'view';
            loadEmployeeData(employeeId);
        }
        
        // Edit employee details
        function editEmployee(employeeId) {
            currentViewMode = 'edit';
            loadEmployeeData(employeeId);
        }
        
        // Load employee data for modal
        async function loadEmployeeData(employeeId) {
            showLoading(true);
            
            try {
                const response = await fetch(`?action=get_employee&id=${employeeId}`);
                const data = await response.json();
                
                if (data.employee) {
                    populateModal(data);
                    openModal();
                } else {
                    alert('Employee not found!');
                }
            } catch (error) {
                console.error('Error loading employee data:', error);
                alert('Failed to load employee data.');
            } finally {
                showLoading(false);
            }
        }
        
        // Populate modal with data
        function populateModal(data) {
            const emp = data.employee;
            const salary = data.salary || {};
            
            // Set form values
            document.getElementById('modalEmployeeId').value = emp.employee_id;
            document.getElementById('modalEmployeeIdField').value = emp.employee_id;
            document.getElementById('modalFullName').value = emp.full_name;
            document.getElementById('modalEmail').value = emp.email;
            document.getElementById('modalPhone').value = emp.phone;
            document.getElementById('modalEmergencyName').value = emp.emergency_contact_name;
            document.getElementById('modalEmergencyContact').value = emp.emergency_contact;
            document.getElementById('modalEmergencyRelation').value = emp.emergency_relation;
            document.getElementById('modalStatus').value = emp.status;
            document.getElementById('modalAdminNotes').value = emp.admin_notes || '';
            document.getElementById('modalRegDate').value = new Date(emp.registration_date).toLocaleDateString('en-US', {
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            });
            
            // Set salary values
            document.getElementById('modalBasicSalary').value = salary.basic_salary || '';
            document.getElementById('modalHouseRent').value = salary.house_rent || '';
            document.getElementById('modalMedicalAllowance').value = salary.medical_allowance || '';
            document.getElementById('modalTransportAllowance').value = salary.transport_allowance || '';
            document.getElementById('modalBonus').value = salary.bonus || '';
            document.getElementById('modalEffectiveFrom').value = salary.effective_from || '';
            
            // Calculate and display total salary
            calculateTotalSalary();
            
            // Set photo
            const photoUrl = emp.photo ? `../${emp.photo}` : '../uploads/emp/default_employee.jpg';
            document.getElementById('modalEmployeePhoto').src = photoUrl;
            
            // Set modal title
            document.getElementById('modalTitle').textContent = 
                currentViewMode === 'edit' ? `Edit ${emp.full_name}` : `View ${emp.full_name}`;
            
            // Enable/disable form fields based on mode
            const formInputs = document.querySelectorAll('#employeeForm input, #employeeForm select, #employeeForm textarea');
            formInputs.forEach(input => {
                if (input.id === 'modalEmployeeIdField' || input.id === 'modalRegDate') {
                    input.readOnly = true;
                    input.classList.add('bg-gray-50', 'cursor-not-allowed');
                    input.classList.remove('focus:ring-primary/30', 'focus:border-primary');
                } else {
                    if (currentViewMode === 'view') {
                        input.readOnly = true;
                        input.disabled = true;
                        input.classList.add('bg-gray-50', 'cursor-not-allowed');
                        input.classList.remove('focus:ring-primary/30', 'focus:border-primary');
                    } else {
                        input.readOnly = false;
                        input.disabled = false;
                        input.classList.remove('bg-gray-50', 'cursor-not-allowed');
                        input.classList.add('focus:ring-primary/30', 'focus:border-primary');
                    }
                }
            });
            
            // Show/hide save button
            const saveBtn = document.getElementById('saveButton');
            saveBtn.style.display = currentViewMode === 'edit' ? 'inline-flex' : 'none';
        }
        
        // Calculate total salary
        function calculateTotalSalary() {
            const basic = parseFloat(document.getElementById('modalBasicSalary').value) || 0;
            const houseRent = parseFloat(document.getElementById('modalHouseRent').value) || 0;
            const medical = parseFloat(document.getElementById('modalMedicalAllowance').value) || 0;
            const transport = parseFloat(document.getElementById('modalTransportAllowance').value) || 0;
            const bonus = parseFloat(document.getElementById('modalBonus').value) || 0;
            
            const total = basic + houseRent + medical + transport + bonus;
            document.getElementById('totalSalaryDisplay').textContent = `৳ ${total.toFixed(2)}`;
            
            return total;
        }
        
        // Switch tabs
        function switchTab(tabName) {
            // Update tab buttons
            document.querySelectorAll('.tab-personal, .tab-salary').forEach(tab => {
                tab.setAttribute('data-active', 'false');
                tab.classList.remove('border-primary', 'text-primary');
                tab.classList.add('border-transparent', 'text-gray-600');
            });
            
            const activeTab = document.querySelector(`.tab-${tabName}`);
            activeTab.setAttribute('data-active', 'true');
            activeTab.classList.add('border-primary', 'text-primary');
            activeTab.classList.remove('border-transparent', 'text-gray-600');
            
            // Update tab content
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.add('hidden');
            });
            document.getElementById(`${tabName}Tab`).classList.remove('hidden');
        }
        
        // Open modal
        function openModal() {
            document.getElementById('employeeModal').classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }
        
        // Close modal
        function closeModal() {
            document.getElementById('employeeModal').classList.add('hidden');
            document.body.style.overflow = 'auto';
            resetForm();
        }
        
        // Reset form
        function resetForm() {
            document.getElementById('employeeForm').reset();
            currentEmployeeId = null;
            currentViewMode = 'view';
            switchTab('personal');
        }
        
        // Save employee data
        async function saveEmployee() {
            if (currentViewMode !== 'edit') return;
            
            const employeeId = document.getElementById('modalEmployeeId').value;
            if (!employeeId) return;
            
            showLoading(true);
            
            try {
                // Save employee personal info
                const formData = new FormData(document.getElementById('employeeForm'));
                formData.append('action', 'update_employee');
                
                const empResponse = await fetch('', {
                    method: 'POST',
                    body: new URLSearchParams(formData)
                });
                
                const empResult = await empResponse.json();
                
                if (!empResult.success) {
                    throw new Error(empResult.message);
                }
                
                // Save salary info
                const salaryData = new FormData();
                salaryData.append('action', 'update_salary');
                salaryData.append('employee_id', employeeId);
                salaryData.append('basic_salary', document.getElementById('modalBasicSalary').value);
                salaryData.append('house_rent', document.getElementById('modalHouseRent').value);
                salaryData.append('medical_allowance', document.getElementById('modalMedicalAllowance').value);
                salaryData.append('transport_allowance', document.getElementById('modalTransportAllowance').value);
                salaryData.append('bonus', document.getElementById('modalBonus').value);
                salaryData.append('effective_from', document.getElementById('modalEffectiveFrom').value);
                
                const salaryResponse = await fetch('', {
                    method: 'POST',
                    body: new URLSearchParams(salaryData)
                });
                
                const salaryResult = await salaryResponse.json();
                
                if (!salaryResult.success) {
                    throw new Error(salaryResult.message);
                }
                
                // Update total salary display
                if (salaryResult.total_salary) {
                    document.getElementById('totalSalaryDisplay').textContent = `৳ ${salaryResult.total_salary}`;
                }
                
                alert('Employee information saved successfully!');
                
                // Close modal and reload page
                setTimeout(() => {
                    closeModal();
                    location.reload();
                }, 1500);
                
            } catch (error) {
                console.error('Error saving employee data:', error);
                alert(error.message || 'Failed to save employee information.');
            } finally {
                showLoading(false);
            }
        }
        
        // Confirm employee deletion
        function confirmDelete(employeeId, employeeName) {
            currentEmployeeId = employeeId;
            document.getElementById('deleteEmployeeId').value = employeeId;
            document.getElementById('confirmationText').innerHTML = `
                Are you sure you want to delete <strong>${employeeName}</strong> (ID: ${employeeId})?<br><br>
                This will permanently remove:
                <ul class="ml-5 mt-2 mb-2 space-y-1">
                    <li>• Employee profile information</li>
                    <li>• Attendance records</li>
                    <li>• Salary information</li>
                </ul>
                This action cannot be undone.
            `;
            document.getElementById('confirmationModal').classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }
        
        // Close confirmation modal
        function closeConfirmationModal() {
            document.getElementById('confirmationModal').classList.add('hidden');
            document.body.style.overflow = 'auto';
            currentEmployeeId = null;
        }
        
        // Show/hide loading spinner
        function showLoading(show) {
            document.getElementById('loadingSpinner').classList.toggle('hidden', !show);
        }
        
        // Calculate total salary on input change
        document.getElementById('modalBasicSalary').addEventListener('input', calculateTotalSalary);
        document.getElementById('modalHouseRent').addEventListener('input', calculateTotalSalary);
        document.getElementById('modalMedicalAllowance').addEventListener('input', calculateTotalSalary);
        document.getElementById('modalTransportAllowance').addEventListener('input', calculateTotalSalary);
        document.getElementById('modalBonus').addEventListener('input', calculateTotalSalary);
        
        // Close modals with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
                closeConfirmationModal();
            }
        });
        
        // Close modals when clicking outside
        document.querySelectorAll('#employeeModal, #confirmationModal').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    if (modal.id === 'employeeModal') closeModal();
                    if (modal.id === 'confirmationModal') closeConfirmationModal();
                }
            });
        });
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // Auto-submit search when typing stops
            let searchTimeout;
            document.querySelector('input[name="search"]').addEventListener('input', function() {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    document.getElementById('searchForm').submit();
                }, 500);
            });
        });
    </script>
</body>
</html>