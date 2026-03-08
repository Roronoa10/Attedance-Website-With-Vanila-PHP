<?php
session_start();

// Check if admin is logged in
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../index.php');
    exit();
}

// Include connection
require_once '../connection.php';

// Fetch admin data
$admin_id = $_SESSION['user_id'];
$sql = "SELECT * FROM admins WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
$admin = $result->fetch_assoc();

// Fetch admin photo
$admin_photo = '../uploads/admin/default_admin.jpg'; // Default
if (file_exists('../uploads/admin/admin_' . $admin_id . '.jpg')) {
    $admin_photo = '../uploads/admin/admin_' . $admin_id . '.jpg';
} elseif (file_exists('../uploads/admin/admin_' . $admin_id . '.png')) {
    $admin_photo = '../uploads/admin/admin_' . $admin_id . '.png';
}

// Get statistics
$total_employees = 0;
$active_employees = 0;
$pending_employees = 0;
$today_attendance = 0;

$emp_query = "SELECT COUNT(*) as total FROM employees";
$emp_result = $conn->query($emp_query);
if ($emp_result) {
    $total_employees = $emp_result->fetch_assoc()['total'];
}

$active_query = "SELECT COUNT(*) as active FROM employees WHERE status = 'active'";
$active_result = $conn->query($active_query);
if ($active_result) {
    $active_employees = $active_result->fetch_assoc()['active'];
}

$pending_query = "SELECT COUNT(*) as pending FROM employees WHERE status = 'pending'";
$pending_result = $conn->query($pending_query);
if ($pending_result) {
    $pending_employees = $pending_result->fetch_assoc()['pending'];
}

$today = date('Y-m-d');
$attendance_query = "SELECT COUNT(DISTINCT employee_id) as today FROM attendance WHERE attendance_date = ?";
$att_stmt = $conn->prepare($attendance_query);
$att_stmt->bind_param("s", $today);
$att_stmt->execute();
$att_result = $att_stmt->get_result();
if ($att_result->num_rows > 0) {
    $today_attendance = $att_result->fetch_assoc()['today'];
}
$att_stmt->close();

// Recent employees
$recent_query = "SELECT * FROM employees ORDER BY registration_date DESC LIMIT 5";
$recent_result = $conn->query($recent_query);
$recent_employees = [];
if ($recent_result) {
    while ($row = $recent_result->fetch_assoc()) {
        $recent_employees[] = $row;
    }
}

// Recent attendance
$recent_att_query = "SELECT a.*, e.full_name FROM attendance a 
                     LEFT JOIN employees e ON a.employee_id = e.employee_id 
                     ORDER BY a.attendance_date DESC, a.attendance_time DESC LIMIT 5";
$recent_att_result = $conn->query($recent_att_query);
$recent_attendance = [];
if ($recent_att_result) {
    while ($row = $recent_att_result->fetch_assoc()) {
        $recent_attendance[] = $row;
    }
}

$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Wall Touch</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'light-purple': '#a78bfa',
                        'lighter-purple': '#c4b5fd',
                        'light-green': '#86efac',
                        'lighter-green': '#bbf7d0',
                        'primary-purple': '#8b5cf6',
                        'secondary-green': '#10b981'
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
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            background-color: #f8fafc;
            overflow-x: hidden;
        }
        
        /* Sidebar */
        .sidebar {
            background: linear-gradient(180deg, #f3f4f6 0%, #ffffff 100%);
            box-shadow: 4px 0 20px rgba(139, 92, 246, 0.08);
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            z-index: 50;
            width: 280px;
            overflow-y: auto;
            border-right: 1px solid #e5e7eb;
        }

        .sidebar.collapsed {
            transform: translateX(-100%);
        }

        .sidebar.expanded {
            transform: translateX(0);
        }

        /* Main Content */
        .main-content {
            transition: margin-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            min-height: 100vh;
            margin-left: 280px;
        }

        .main-content.sidebar-collapsed {
            margin-left: 0;
        }

        /* Top Bar */
        .top-bar {
            background: white;
            box-shadow: 0 4px 15px rgba(139, 92, 246, 0.08);
            border-bottom: 2px solid rgba(139, 92, 246, 0.1);
            padding: 20px 30px;
            position: sticky;
            top: 0;
            z-index: 40;
        }

        .sidebar-toggle-btn {
            background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
            color: white;
            width: 45px;
            height: 45px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
            border: none;
            box-shadow: 0 5px 15px rgba(139, 92, 246, 0.2);
        }

        .sidebar-toggle-btn:hover {
            transform: scale(1.05);
            box-shadow: 0 8px 20px rgba(139, 92, 246, 0.3);
        }

        .page-title {
            color: #8b5cf6;
            font-weight: 700;
            font-size: 1.8rem;
        }

        .welcome-text {
            color: #6b7280;
            font-size: 1rem;
        }

        /* Mobile Overlay */
        .mobile-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.3);
            z-index: 45;
        }

        .mobile-overlay.active {
            display: block;
        }

        /* Keep all your original component styles */
        .sidebar-header {
            border-bottom: 2px solid rgba(139, 92, 246, 0.1);
            padding: 25px 20px;
            background: white;
        }
        
        .user-profile {
            padding: 20px;
            border-radius: 15px;
            background: white;
            border: 2px solid rgba(139, 92, 246, 0.1);
            margin: 20px;
            box-shadow: 0 4px 15px rgba(139, 92, 246, 0.05);
        }
        
        .user-photo {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            border: 4px solid rgba(139, 92, 246, 0.2);
            object-fit: cover;
            box-shadow: 0 8px 20px rgba(139, 92, 246, 0.1);
            transition: all 0.3s ease;
        }
        
        .user-photo:hover {
            transform: scale(1.05);
            border-color: rgba(139, 92, 246, 0.4);
            box-shadow: 0 12px 25px rgba(139, 92, 246, 0.15);
        }
        
        .nav-link {
            padding: 15px 20px;
            margin: 5px 15px;
            border-radius: 12px;
            color: #4b5563;
            display: flex;
            align-items: center;
            text-decoration: none;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            background: white;
            border: 1px solid #e5e7eb;
        }
        
        .nav-link:hover {
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.05), rgba(16, 185, 129, 0.05));
            transform: translateX(5px);
            border-color: rgba(139, 92, 246, 0.2);
            color: #7c3aed;
        }
        
        .nav-link.active {
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.1), rgba(16, 185, 129, 0.1));
            font-weight: 600;
            border-color: rgba(139, 92, 246, 0.3);
            color: #7c3aed;
            box-shadow: 0 5px 15px rgba(139, 92, 246, 0.1);
        }
        
        .nav-link::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background: linear-gradient(180deg, #8b5cf6 0%, #10b981 100%);
            transform: scaleY(0);
            transition: transform 0.3s ease;
        }
        
        .nav-link.active::before,
        .nav-link:hover::before {
            transform: scaleY(1);
        }
        
        .nav-icon {
            width: 40px;
            text-align: center;
            font-size: 1.2rem;
            transition: all 0.3s ease;
            color: #8b5cf6;
        }
        
        .nav-text {
            white-space: nowrap;
            opacity: 1;
            transition: opacity 0.3s ease;
        }
        
        .sidebar.collapsed .nav-text {
            opacity: 0;
            width: 0;
            overflow: hidden;
        }

        /* Keep your card, table, badge, quick-action, animation, scrollbar styles */
        .stat-card {
            background: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 10px 30px rgba(139, 92, 246, 0.05);
            border: 2px solid rgba(139, 92, 246, 0.1);
            transition: all 0.3s ease;
            height: 100%;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(139, 92, 246, 0.1);
            border-color: rgba(139, 92, 246, 0.2);
        }
        
        .stat-icon {
            width: 70px;
            height: 70px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-bottom: 20px;
        }
        
        .stat-icon.purple {
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.1), rgba(199, 210, 254, 0.1));
            color: #8b5cf6;
        }
        
        .stat-icon.green {
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), rgba(187, 247, 208, 0.1));
            color: #10b981;
        }
        
        .stat-icon.blue {
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.1), rgba(96, 165, 250, 0.1));
            color: #3b82f6;
        }
        
        .stat-icon.orange {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.1), rgba(251, 191, 36, 0.1));
            color: #f59e0b;
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .stat-number.purple {
            color: #8b5cf6;
        }
        
        .stat-number.green {
            color: #10b981;
        }
        
        .stat-number.blue {
            color: #3b82f6;
        }
        
        .stat-number.orange {
            color: #f59e0b;
        }
        
        .stat-label {
            color: #6b7280;
            font-size: 0.95rem;
            font-weight: 500;
        }
        
        .table-container {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(139, 92, 246, 0.05);
            border: 2px solid rgba(139, 92, 246, 0.1);
        }
        
        .table-header {
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.1), rgba(16, 185, 129, 0.1));
            color: #4b5563;
            padding: 20px 25px;
            border-bottom: 2px solid rgba(139, 92, 246, 0.1);
        }
        
        .table-header h3 {
            font-size: 1.3rem;
            font-weight: 600;
            color: #8b5cf6;
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .table th {
            background: #f8fafc;
            padding: 15px 20px;
            text-align: left;
            font-weight: 600;
            color: #4b5563;
            border-bottom: 2px solid #e5e7eb;
        }
        
        .table td {
            padding: 15px 20px;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: middle;
        }
        
        .table tbody tr {
            transition: all 0.2s ease;
        }
        
        .table tbody tr:hover {
            background: #f8fafc;
            transform: scale(1.002);
        }
        
        .status-badge {
            padding: 6px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-block;
        }
        
        .status-active {
            background: linear-gradient(135deg, #10b981 0%, #86efac 100%);
            color: white;
        }
        
        .status-pending {
            background: linear-gradient(135deg, #f59e0b 0%, #fde68a 100%);
            color: white;
        }
        
        .status-present {
            background: linear-gradient(135deg, #10b981 0%, #86efac 100%);
            color: white;
        }
        
        .status-absent {
            background: linear-gradient(135deg, #ef4444 0%, #fca5a5 100%);
            color: white;
        }
        
        .quick-action {
            background: white;
            border-radius: 15px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            text-decoration: none;
            color: #4b5563;
            transition: all 0.3s ease;
            border: 2px solid rgba(139, 92, 246, 0.1);
        }
        
        .quick-action:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(139, 92, 246, 0.1);
            border-color: rgba(139, 92, 246, 0.2);
            color: #8b5cf6;
        }
        
        .quick-action-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.1), rgba(199, 210, 254, 0.1));
            display: flex;
            align-items: center;
            justify-content: center;
            color: #8b5cf6;
            font-size: 1.2rem;
            transition: all 0.3s ease;
        }
        
        .quick-action:hover .quick-action-icon {
            background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
            color: white;
        }
        
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .fade-in {
            animation: fadeIn 0.6s ease-out;
        }
        
        .sidebar::-webkit-scrollbar {
            width: 6px;
        }
        
        .sidebar::-webkit-scrollbar-track {
            background: rgba(139, 92, 246, 0.05);
        }
        
        .sidebar::-webkit-scrollbar-thumb {
            background: rgba(139, 92, 246, 0.2);
            border-radius: 3px;
        }
        
        .sidebar::-webkit-scrollbar-thumb:hover {
            background: rgba(139, 92, 246, 0.3);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }

            .sidebar.active {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0 !important;
                width: 100% !important;
            }

            .mobile-overlay.active {
                display: block;
            }
        }
    </style>
</head>
<body>
    <!-- Mobile Overlay -->
    <div class="mobile-overlay" id="mobileOverlay"></div>
    
    <!-- Sidebar -->
    <div class="sidebar expanded" id="sidebar">
        <div class="sidebar-header">
            <div class="flex items-center justify-between">
                <div class="flex items-center space-x-3">
                    <img src="../326539110_6268007556552562_6130908991891073188_n.png" alt="Logo" class="w-12 h-12 rounded-lg">
                    <span class="text-gray-800 font-bold text-xl">Wall Touch</span>
                </div>
                <button id="closeSidebarMobile" class="text-gray-600 md:hidden">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
        
        <div class="mt-6 px-4">
            <a href="dashboard.php" class="nav-link active">
                <div class="nav-icon"><i class="fas fa-tachometer-alt"></i></div>
                <span class="nav-text">Dashboard</span>
            </a>
            <a href="ap-re.php" class="nav-link">
                <div class="nav-icon"><i class="fas fa-user-plus"></i></div>
                <span class="nav-text">Approve Employee</span>
            </a>
            <a href="attendance_records.php" class="nav-link">
                <div class="nav-icon"><i class="fas fa-clipboard-check"></i></div>
                <span class="nav-text">Attendance Records</span>
            </a>
            <a href="employee.php" class="nav-link">
                <div class="nav-icon"><i class="fa-solid fa-user-tie"></i></div>
                <span class="nav-text">Manage Employee</span>
            </a>

             <a href="setting.php" class="nav-link">
                <div class="nav-icon"><i class="fa-solid fa-user-tie"></i></div>
                <span class="nav-text">Manage Admins</span>
            </a>
            

            
        </div>
        
        <div class="mt-auto p-4">
            <a href="../max/logout.php" class="nav-link" style="background: linear-gradient(135deg, rgba(239, 68, 68, 0.1), rgba(252, 165, 165, 0.1)); border-color: rgba(239, 68, 68, 0.2);">
                <div class="nav-icon" style="color: #ef4444;"><i class="fas fa-sign-out-alt"></i></div>
                <span class="nav-text">Logout</span>
            </a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content" id="mainContent">
        <!-- Top Bar (fully restored) -->
        <div class="top-bar">
    <div class="flex items-center justify-between">

        <!-- Left -->
        <div class="flex items-center space-x-4">
            <button class="sidebar-toggle-btn" id="sidebarToggle">
                <i class="fas fa-bars"></i>
            </button>
            <div>
                <h1 class="page-title">Admin Dashboard</h1>
                <p class="welcome-text">
                    Welcome back,
                    <span class="font-semibold text-purple-600">
                        <?php echo htmlspecialchars($admin['username']); ?>
                    </span>
                    • <?php echo date('l, F j, Y'); ?>
                </p>
            </div>
        </div>

        <!-- Right -->
        <div class="flex items-center space-x-4">

            <!-- Logout -->
            <a href="../max/logout.php"
               title="Logout"
               class="w-11 h-11
                      rounded-xl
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

        
        <!-- Dashboard Content (fully intact) -->
        <div class="p-6">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8 fade-in">
                <div class="stat-card">
                    <div class="flex items-start justify-between">
                        <div>
                            <div class="stat-icon purple"><i class="fas fa-users"></i></div>
                            <div class="stat-number purple"><?php echo $total_employees; ?></div>
                            <div class="stat-label">Total Employees</div>
                        </div>
                        <div class="text-right"><div class="text-sm text-gray-500">All Time</div></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="flex items-start justify-between">
                        <div>
                            <div class="stat-icon green"><i class="fas fa-user-check"></i></div>
                            <div class="stat-number green"><?php echo $active_employees; ?></div>
                            <div class="stat-label">Active Employees</div>
                        </div>
                        <div class="text-right"><div class="text-sm text-green-500 font-semibold">✓ Verified</div></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="flex items-start justify-between">
                        <div>
                            <div class="stat-icon orange"><i class="fas fa-user-clock"></i></div>
                            <div class="stat-number orange"><?php echo $pending_employees; ?></div>
                            <div class="stat-label">Pending Approvals</div>
                        </div>
                        <div class="text-right"><div class="text-sm text-orange-500 font-semibold">Require Action</div></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="flex items-start justify-between">
                        <div>
                            <div class="stat-icon blue"><i class="fas fa-clipboard-check"></i></div>
                            <div class="stat-number blue"><?php echo $today_attendance; ?></div>
                            <div class="stat-label">Today's Attendance</div>
                        </div>
                        <div class="text-right"><div class="text-sm text-blue-500"><?php echo date('M d, Y'); ?></div></div>
                    </div>
                </div>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8 fade-in">
                <a href="ap-re.php" class="quick-action">
                    <div class="quick-action-icon"><i class="fas fa-user-plus"></i></div>
                    <div><h4 class="font-semibold"> Approve Employee</h4><p class="text-sm text-gray-500">Approve or Reject Employee</p></div>
                </a>
                <a href="attendance_records.php" class="quick-action">
                    <div class="quick-action-icon"><i class="fas fa-history"></i></div>
                    <div><h4 class="font-semibold">View Records</h4><p class="text-sm text-gray-500">Check attendance history</p></div>
                </a>
                <a href="employee.php" class="quick-action">
                    <div class="quick-action-icon"><i class="fa-solid fa-user-tie"></i></div>
                    <div><h4 class="font-semibold">Manage Employee</h4><p class="text-sm text-gray-500">Manage Employee Details</p></div>
                </a>
                <a href="office.php" class="quick-action">
                    <div class="quick-action-icon"><i class="fa-solid fa-building-circle-arrow-right"></i></div>
                    <div><h4 class="font-semibold">Office Time</h4><p class="text-sm text-gray-500">Manage Office Hours</p></div>
                </a>
                <a href="salary.php" class="quick-action">
                    <div class="quick-action-icon"><i class="fa-solid fa-building-circle-arrow-right"></i></div>
                    <div><h4 class="font-semibold">Salary</h4><p class="text-sm text-gray-500">Manage Employee Salaries</p></div>
                </a>
            </div>
            
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8 fade-in">
                <div class="table-container">
                    <div class="table-header">
                        <h3>Recent Employees</h3>
                        <p class="text-sm opacity-90">Newly registered employees</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead>
                                <tr><th>Employee ID</th><th>Name</th><th>Status</th><th>Date</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_employees as $employee): ?>
                                <tr>
                                    <td class="font-semibold text-purple-600"><?php echo htmlspecialchars($employee['employee_id']); ?></td>
                                    <td>
                                        <div class="flex items-center">
                                            <?php 
                                            $emp_photo = '../uploads/emp/default_employee.jpg';
                                            if (!empty($employee['photo']) && file_exists('../' . $employee['photo'])) {
                                                $emp_photo = '../' . $employee['photo'];
                                            }
                                            ?>
                                            <img src="<?php echo $emp_photo; ?>" alt="Employee Photo" class="w-8 h-8 rounded-full mr-3">
                                            <?php echo htmlspecialchars($employee['full_name']); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="status-badge <?php echo $employee['status'] == 'active' ? 'status-active' : 'status-pending'; ?>">
                                            <?php echo ucfirst($employee['status']); ?>
                                        </span>
                                    </td>
                                    <td class="text-gray-600"><?php echo date('M d, Y', strtotime($employee['registration_date'])); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="p-4 border-t text-center">
                        <a href="employee.php" class="text-purple-600 hover:text-purple-800 font-semibold">View All Employees →</a>
                    </div>
                </div>
                
                <div class="table-container">
                    <div class="table-header">
                        <h3>Recent Attendance</h3>
                        <p class="text-sm opacity-90">Latest attendance records</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead>
                                <tr><th>Employee</th><th>Date</th><th>Time</th><th>Type</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_attendance as $attendance): ?>
                                <tr>
                                    <td class="font-semibold"><?php echo htmlspecialchars($attendance['full_name'] ?? 'N/A'); ?></td>
                                    <td class="text-gray-600"><?php echo date('M d, Y', strtotime($attendance['attendance_date'])); ?></td>
                                    <td class="text-gray-600"><?php echo date('h:i A', strtotime($attendance['attendance_time'])); ?></td>
                                    <td>
                                        <span class="status-badge <?php echo $attendance['attendance_type'] == 'auto' ? 'status-active' : 'status-pending'; ?>">
                                            <?php echo ucfirst($attendance['attendance_type'] ?? 'manual'); ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="p-4 border-t text-center">
                        <a href="attendance_records.php" class="text-purple-600 hover:text-purple-800 font-semibold">View All Records →</a>
                    </div>
                </div>
            </div>
            
            <div class="bg-gradient-to-r from-purple-50 to-green-50 rounded-2xl p-6 border border-purple-100 fade-in">
                <div class="flex flex-col md:flex-row md:items-center justify-between">
                    <div>
                        <h3 class="text-xl font-bold text-gray-800 mb-2">System Information</h3>
                        <p class="text-gray-600">Wall Touch Attendance Management System</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
document.addEventListener('DOMContentLoaded', function () {
    const sidebar = document.getElementById('sidebar');
    const mainContent = document.getElementById('mainContent');
    const mobileOverlay = document.getElementById('mobileOverlay');
    const sidebarToggle = document.getElementById('sidebarToggle');
    const closeSidebarMobile = document.getElementById('closeSidebarMobile');

    function isMobile() {
        return window.innerWidth <= 768;
    }

    function initializeSidebar() {
        if (isMobile()) {
            // Mobile: always start hidden
            sidebar.classList.remove('expanded', 'collapsed', 'active');
            mainContent.classList.remove('sidebar-collapsed');
            mobileOverlay.classList.remove('active');
        } else {
            // Desktop: respect saved state or default to expanded
            const isCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
            if (isCollapsed) {
                sidebar.classList.remove('expanded');
                sidebar.classList.add('collapsed');
                mainContent.classList.add('sidebar-collapsed');
            } else {
                sidebar.classList.remove('collapsed');
                sidebar.classList.add('expanded');
                mainContent.classList.remove('sidebar-collapsed');
            }
        }
    }

    function toggleSidebar() {
        if (isMobile()) {
            sidebar.classList.toggle('active');
            mobileOverlay.classList.toggle('active');
        } else {
            const isCollapsed = sidebar.classList.contains('collapsed');
            if (isCollapsed) {
                sidebar.classList.remove('collapsed');
                sidebar.classList.add('expanded');
                mainContent.classList.remove('sidebar-collapsed');
                localStorage.setItem('sidebarCollapsed', 'false');
            } else {
                sidebar.classList.remove('expanded');
                sidebar.classList.add('collapsed');
                mainContent.classList.add('sidebar-collapsed');
                localStorage.setItem('sidebarCollapsed', 'true');
            }
        }
    }

    // Bind events
    sidebarToggle.addEventListener('click', toggleSidebar);
    if (closeSidebarMobile) {
        closeSidebarMobile.addEventListener('click', toggleSidebar);
    }
    mobileOverlay.addEventListener('click', toggleSidebar);

    // Close on Escape
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && isMobile()) {
            sidebar.classList.remove('active');
            mobileOverlay.classList.remove('active');
        }
    });

    // Handle resize
    window.addEventListener('resize', initializeSidebar);

    // Initialize on load
    initializeSidebar();
});
</script>
</body>
</html>