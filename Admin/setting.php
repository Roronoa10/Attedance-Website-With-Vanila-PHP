<?php
session_start();
// Check if admin is logged in and is super_admin
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin' || $_SESSION['admin_type'] !== 'super_admin') {
    header('Location: ../index.php');
    exit();
}

// Include connection
require_once '../connection.php';

// Initialize messages
$success_message = '';
$error_message = '';

// Get current admin ID from session
$current_admin_id = $_SESSION['admin_id'] ?? 0;

// Handle form submissions
// 1. CREATE NEW ADMIN
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_admin'])) {
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $admin_type = $_POST['admin_type'];

    // Validation
    if (empty($username) || empty($email) || empty($password)) {
        $error_message = "All fields are required!";
    } elseif ($password !== $confirm_password) {
        $error_message = "Passwords do not match!";
    } elseif (strlen($password) < 6) {
        $error_message = "Password must be at least 6 characters long!";
    } else {
        // Check if username or email already exists
        $check_sql = "SELECT id FROM admins WHERE username = ? OR email = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("ss", $username, $email);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            $error_message = "Username or email already exists!";
        } else {
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Insert new admin
            $sql = "INSERT INTO admins (username, password, email, admin_type, created_at) 
                    VALUES (?, ?, ?, ?, NOW())";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssss", $username, $hashed_password, $email, $admin_type);
            
            if ($stmt->execute()) {
                $success_message = "Admin account created successfully!";
            } else {
                $error_message = "Failed to create admin: " . $stmt->error;
            }
            $stmt->close();
        }
        $check_stmt->close();
    }
}

// 2. UPDATE ADMIN
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_admin'])) {
    $admin_id = $_POST['admin_id'];
    $username = trim($_POST['edit_username']);
    $email = trim($_POST['edit_email']);
    $admin_type = $_POST['edit_admin_type'];
    $change_password = isset($_POST['change_password']) ? true : false;
    
    // Check if trying to update own account
    $is_own_account = ($admin_id == $current_admin_id);
    
    // Validation
    if (empty($username) || empty($email)) {
        $error_message = "Username and email are required!";
    } else {
        // Check if username or email already exists (excluding current admin)
        $check_sql = "SELECT id FROM admins WHERE (username = ? OR email = ?) AND id != ?";
        $check_stmt = $conn->prepare($check_sql);
        
        if ($check_stmt === false) {
            $error_message = "Failed to prepare check query: " . $conn->error;
        } else {
            $check_stmt->bind_param("ssi", $username, $email, $admin_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows > 0) {
                $error_message = "Username or email already exists!";
            } else {
                // Build update query WITHOUT updated_at column
                if ($change_password) {
                    $new_password = $_POST['new_password'];
                    $confirm_new_password = $_POST['confirm_new_password'];
                    
                    if (empty($new_password)) {
                        $error_message = "New password is required!";
                    } elseif (strlen($new_password) < 6) {
                        $error_message = "New password must be at least 6 characters!";
                    } elseif ($new_password !== $confirm_new_password) {
                        $error_message = "New passwords do not match!";
                    } else {
                        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                        $sql = "UPDATE admins SET username = ?, email = ?, admin_type = ?, password = ? WHERE id = ?";
                        $stmt = $conn->prepare($sql);
                        
                        if ($stmt) {
                            $stmt->bind_param("ssssi", $username, $email, $admin_type, $hashed_password, $admin_id);
                        } else {
                            $error_message = "Failed to prepare update query: " . $conn->error;
                        }
                    }
                } else {
                    $sql = "UPDATE admins SET username = ?, email = ?, admin_type = ? WHERE id = ?";
                    $stmt = $conn->prepare($sql);
                    
                    if ($stmt) {
                        $stmt->bind_param("sssi", $username, $email, $admin_type, $admin_id);
                    } else {
                        $error_message = "Failed to prepare update query: " . $conn->error;
                    }
                }
                
                if (empty($error_message) && isset($stmt)) {
                    if ($stmt->execute()) {
                        // If updating own account, update session
                        if ($is_own_account) {
                            $_SESSION['username'] = $username;
                            $_SESSION['admin_type'] = $admin_type;
                        }
                        $success_message = "Admin account updated successfully!";
                    } else {
                        $error_message = "Failed to update admin: " . $stmt->error;
                    }
                    $stmt->close();
                }
            }
            $check_stmt->close();
        }
    }
}

// 3. DELETE ADMIN
if (isset($_GET['delete_admin'])) {
    $admin_id = $_GET['delete_admin'];
    
    // Prevent deleting yourself
    if ($admin_id == $current_admin_id) {
        $error_message = "You cannot delete your own account!";
    } else {
        // Check if this is the last super admin
        $check_sql = "SELECT COUNT(*) as super_admin_count FROM admins WHERE admin_type = 'super_admin' AND id != ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("i", $admin_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result()->fetch_assoc();
        
        if ($check_result['super_admin_count'] == 0) {
            $error_message = "Cannot delete the last super admin!";
        } else {
            $sql = "DELETE FROM admins WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $admin_id);
            
            if ($stmt->execute()) {
                $success_message = "Admin account deleted successfully!";
            } else {
                $error_message = "Failed to delete admin.";
            }
            $stmt->close();
        }
        $check_stmt->close();
    }
}

// Get all admins
$sql = "SELECT * FROM admins ORDER BY created_at DESC";
$admins_result = $conn->query($sql);
$admins = [];
if ($admins_result) {
    while ($row = $admins_result->fetch_assoc()) {
        $admins[] = $row;
    }
}

// Get admin statistics
$total_admins = count($admins);
$super_admins = array_filter($admins, function($a) { return $a['admin_type'] == 'super_admin'; });
$qr_admins = array_filter($admins, function($a) { return $a['admin_type'] == 'qr_admin'; });
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Settings - Wall Touch</title>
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
        .admin-card {
            transition: all 0.3s ease;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.1), rgba(255, 255, 255, 0.05));
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        .admin-card:hover {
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
        .password-toggle {
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .password-toggle:hover {
            color: #8b5cf6;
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
                        Admin Settings
                    </h1>
                    <p class="text-gray-600 mt-2">Manage admin accounts and permissions</p>
                </div>
                <div class="flex items-center gap-4">
                    <span class="px-4 py-2 bg-gradient-to-r from-green-100 to-green-50 text-green-700 rounded-lg font-semibold border border-green-200">
                        <i class="fas fa-user-shield mr-2"></i>
                        Super Admin
                    </span>
                    <span class="px-4 py-2 bg-gradient-to-r from-blue-100 to-blue-50 text-blue-700 rounded-lg font-semibold border border-blue-200">
                        <i class="fas fa-users mr-2"></i>
                        <?php echo $total_admins; ?> Admins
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

        <!-- Admin Statistics -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
            <div class="bg-gradient-to-r from-purple-50 to-purple-100 rounded-2xl p-6 border-2 border-purple-200 shadow-lg animate-slide-up">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-2xl font-bold text-purple-700"><?php echo $total_admins; ?></h3>
                        <p class="text-gray-600">Total Admins</p>
                    </div>
                    <div class="w-16 h-16 bg-gradient-to-r from-purple-200 to-purple-300 rounded-full flex items-center justify-center">
                        <i class="fas fa-users text-purple-600 text-2xl"></i>
                    </div>
                </div>
            </div>
            
            <div class="bg-gradient-to-r from-blue-50 to-blue-100 rounded-2xl p-6 border-2 border-blue-200 shadow-lg animate-slide-up" style="animation-delay: 0.1s;">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-2xl font-bold text-blue-700"><?php echo count($super_admins); ?></h3>
                        <p class="text-gray-600">Super Admins</p>
                    </div>
                    <div class="w-16 h-16 bg-gradient-to-r from-blue-200 to-blue-300 rounded-full flex items-center justify-center">
                        <i class="fas fa-crown text-blue-600 text-2xl"></i>
                    </div>
                </div>
            </div>
            
            <div class="bg-gradient-to-r from-green-50 to-green-100 rounded-2xl p-6 border-2 border-green-200 shadow-lg animate-slide-up" style="animation-delay: 0.2s;">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-2xl font-bold text-green-700"><?php echo count($qr_admins); ?></h3>
                        <p class="text-gray-600">QR Admins</p>
                    </div>
                    <div class="w-16 h-16 bg-gradient-to-r from-green-200 to-green-300 rounded-full flex items-center justify-center">
                        <i class="fas fa-qrcode text-green-600 text-2xl"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Create New Admin Form -->
            <div class="lg:col-span-2">
                <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-purple-100 animate-slide-up">
                    <h3 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
                        <i class="fas fa-user-plus text-primary mr-2"></i>
                        Create New Admin Account
                    </h3>
                    <form method="POST" action="" class="space-y-6" id="createAdminForm">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-user text-primary mr-2"></i>
                                    Username *
                                </label>
                                <input type="text" name="username" 
                                       class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300" 
                                       placeholder="Enter username" required>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-envelope text-primary mr-2"></i>
                                    Email Address *
                                </label>
                                <input type="email" name="email" 
                                       class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300" 
                                       placeholder="admin@walltouch.com" required>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-lock text-primary mr-2"></i>
                                    Password *
                                </label>
                                <div class="relative">
                                    <input type="password" name="password" id="newPassword"
                                           class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300" 
                                           placeholder="Minimum 6 characters" required>
                                    <span class="password-toggle absolute right-3 top-3 text-gray-400"
                                          onclick="togglePassword('newPassword')">
                                        <i class="fas fa-eye"></i>
                                    </span>
                                </div>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-lock text-primary mr-2"></i>
                                    Confirm Password *
                                </label>
                                <div class="relative">
                                    <input type="password" name="confirm_password" id="confirmNewPassword"
                                           class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300" 
                                           placeholder="Confirm password" required>
                                    <span class="password-toggle absolute right-3 top-3 text-gray-400"
                                          onclick="togglePassword('confirmNewPassword')">
                                        <i class="fas fa-eye"></i>
                                    </span>
                                </div>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-user-tag text-primary mr-2"></i>
                                    Admin Type *
                                </label>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <label class="flex items-center p-4 border-2 border-gray-200 rounded-xl cursor-pointer hover:border-primary transition-all duration-300">
                                        <input type="radio" name="admin_type" value="super_admin" class="mr-3 text-primary">
                                        <div>
                                            <div class="font-semibold text-gray-800">Super Admin</div>
                                            <div class="text-sm text-gray-500">Full access to all features</div>
                                        </div>
                                    </label>
                                    <label class="flex items-center p-4 border-2 border-gray-200 rounded-xl cursor-pointer hover:border-primary transition-all duration-300">
                                        <input type="radio" name="admin_type" value="qr_admin" class="mr-3 text-primary" checked>
                                        <div>
                                            <div class="font-semibold text-gray-800">QR Admin</div>
                                            <div class="text-sm text-gray-500">QR management only</div>
                                        </div>
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div class="text-center pt-6 border-t border-gray-200">
                            <button type="submit" name="create_admin" 
                                    class="px-8 py-3 bg-gradient-to-r from-primary to-purple-700 text-white font-bold rounded-xl hover:shadow-xl hover:-translate-y-1 transition-all duration-300 shadow-lg">
                                <i class="fas fa-plus mr-2"></i>
                                Create Admin Account
                            </button>
                        </div>
                    </form>
                </div>

                <!-- All Admins List -->
                <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-blue-100 mt-8 animate-slide-up" style="animation-delay: 0.2s;">
                    <h4 class="text-lg font-bold text-gray-800 mb-6 flex items-center">
                        <i class="fas fa-list-alt text-blue-500 mr-2"></i>
                        All Admin Accounts (<?php echo $total_admins; ?>)
                    </h4>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead>
                                <tr class="bg-gradient-to-r from-blue-50 to-blue-100">
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-blue-700 uppercase">ID</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-blue-700 uppercase">Username</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-blue-700 uppercase">Email</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-blue-700 uppercase">Type</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-blue-700 uppercase">Created</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-blue-700 uppercase">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <?php foreach ($admins as $admin): 
                                    $is_current = ($admin['id'] == $current_admin_id);
                                ?>
                                <tr class="hover:bg-gray-50 transition-colors <?php echo $is_current ? 'bg-blue-50' : ''; ?>">
                                    <td class="px-6 py-4">
                                        <div class="font-semibold text-gray-800">#<?php echo $admin['id']; ?></div>
                                        <?php if ($is_current): ?>
                                        <div class="text-xs text-blue-600 font-medium">(You)</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="font-medium text-gray-800"><?php echo htmlspecialchars($admin['username']); ?></div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="text-gray-600"><?php echo htmlspecialchars($admin['email']); ?></div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <?php 
                                        $type_colors = [
                                            'super_admin' => 'bg-purple-100 text-purple-800',
                                            'qr_admin' => 'bg-green-100 text-green-800'
                                        ];
                                        $type_color = $type_colors[$admin['admin_type']] ?? 'bg-gray-100 text-gray-800';
                                        ?>
                                        <span class="px-3 py-1 rounded-full text-xs font-semibold <?php echo $type_color; ?>">
                                            <?php echo str_replace('_', ' ', ucfirst($admin['admin_type'])); ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="text-sm text-gray-600">
                                            <?php echo date('M d, Y', strtotime($admin['created_at'])); ?>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex gap-2">
                                            <button onclick="openEditModal(<?php echo htmlspecialchars(json_encode($admin)); ?>)"
                                                    class="px-3 py-1 bg-gradient-to-r from-primary to-purple-600 text-white rounded-lg hover:shadow-md transition-all duration-300 text-sm">
                                                <i class="fas fa-edit mr-1"></i> Edit
                                            </button>
                                            <?php if (!$is_current): ?>
                                            <a href="?delete_admin=<?php echo $admin['id']; ?>" 
                                               onclick="return confirm('Are you sure you want to delete this admin account?')"
                                               class="px-3 py-1 bg-gradient-to-r from-danger to-red-600 text-white rounded-lg hover:shadow-md transition-all duration-300 text-sm">
                                                <i class="fas fa-trash mr-1"></i> Delete
                                            </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Admin Permissions & Info -->
            <div>
                <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-green-100 animate-slide-up" style="animation-delay: 0.3s;">
                    <h3 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
                        <i class="fas fa-shield-alt text-green-500 mr-2"></i>
                        Admin Permissions
                    </h3>
                    <div class="space-y-6">
                        <!-- Super Admin -->
                        <div class="admin-card rounded-xl p-4">
                            <div class="flex items-center mb-3">
                                <div class="w-10 h-10 bg-gradient-to-r from-purple-200 to-purple-300 rounded-full flex items-center justify-center mr-3">
                                    <i class="fas fa-crown text-purple-600"></i>
                                </div>
                                <div>
                                    <h4 class="font-bold text-gray-800">Super Admin</h4>
                                    <p class="text-sm text-gray-500">Full system access</p>
                                </div>
                            </div>
                            <ul class="space-y-2 text-sm text-gray-600">
                                <li class="flex items-center">
                                    <i class="fas fa-check text-green-500 mr-2"></i>
                                    Manage all admin accounts
                                </li>
                                <li class="flex items-center">
                                    <i class="fas fa-check text-green-500 mr-2"></i>
                                    Access to all modules
                                </li>
                                <li class="flex items-center">
                                    <i class="fas fa-check text-green-500 mr-2"></i>
                                    System configuration
                                </li>
                                <li class="flex items-center">
                                    <i class="fas fa-check text-green-500 mr-2"></i>
                                    View all reports
                                </li>
                            </ul>
                        </div>
                        
                        <!-- QR Admin -->
                        <div class="admin-card rounded-xl p-4">
                            <div class="flex items-center mb-3">
                                <div class="w-10 h-10 bg-gradient-to-r from-green-200 to-green-300 rounded-full flex items-center justify-center mr-3">
                                    <i class="fas fa-qrcode text-green-600"></i>
                                </div>
                                <div>
                                    <h4 class="font-bold text-gray-800">QR Admin</h4>
                                    <p class="text-sm text-gray-500">Limited access</p>
                                </div>
                            </div>
                            <ul class="space-y-2 text-sm text-gray-600">
                                <li class="flex items-center">
                                    <i class="fas fa-check text-green-500 mr-2"></i>
                                    Generate QR codes
                                </li>
                                <li class="flex items-center">
                                    <i class="fas fa-check text-green-500 mr-2"></i>
                                    View attendance logs
                                </li>
                                <li class="flex items-center">
                                    <i class="fas fa-times text-red-500 mr-2"></i>
                                    Cannot manage admins
                                </li>
                                <li class="flex items-center">
                                    <i class="fas fa-times text-red-500 mr-2"></i>
                                    No system settings access
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Security Tips -->
                <div class="bg-white rounded-2xl shadow-xl p-6 border-2 border-yellow-100 mt-8 animate-slide-up" style="animation-delay: 0.4s;">
                    <h4 class="text-lg font-bold text-gray-800 mb-6 flex items-center">
                        <i class="fas fa-lightbulb text-yellow-500 mr-2"></i>
                        Security Tips
                    </h4>
                    <div class="space-y-4">
                        <div class="flex items-start">
                            <div class="flex-shrink-0 w-8 h-8 bg-gradient-to-r from-blue-100 to-blue-200 rounded-full flex items-center justify-center mr-3">
                                <i class="fas fa-key text-blue-600 text-sm"></i>
                            </div>
                            <div>
                                <h5 class="font-semibold text-gray-800">Strong Passwords</h5>
                                <p class="text-sm text-gray-600">Use at least 8 characters with mix of letters, numbers & symbols</p>
                            </div>
                        </div>
                        <div class="flex items-start">
                            <div class="flex-shrink-0 w-8 h-8 bg-gradient-to-r from-green-100 to-green-200 rounded-full flex items-center justify-center mr-3">
                                <i class="fas fa-user-shield text-green-600 text-sm"></i>
                            </div>
                            <div>
                                <h5 class="font-semibold text-gray-800">Principle of Least Privilege</h5>
                                <p class="text-sm text-gray-600">Grant only necessary permissions to each admin</p>
                            </div>
                        </div>
                        <div class="flex items-start">
                            <div class="flex-shrink-0 w-8 h-8 bg-gradient-to-r from-red-100 to-red-200 rounded-full flex items-center justify-center mr-3">
                                <i class="fas fa-history text-red-600 text-sm"></i>
                            </div>
                            <div>
                                <h5 class="font-semibold text-gray-800">Regular Audits</h5>
                                <p class="text-sm text-gray-600">Periodically review admin accounts and remove inactive ones</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Admin Modal -->
    <div id="editModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50 hidden">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md animate-slide-up">
            <div class="p-6">
                <div class="flex justify-between items-center mb-6">
                    <h3 class="text-xl font-bold text-gray-800">
                        <i class="fas fa-edit text-primary mr-2"></i>
                        Edit Admin Account
                    </h3>
                    <button onclick="closeEditModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-lg"></i>
                    </button>
                </div>
                <form method="POST" action="" id="editAdminForm">
                    <input type="hidden" name="admin_id" id="edit_admin_id">
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Username *</label>
                            <input type="text" name="edit_username" id="edit_username"
                                   class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300" required>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Email *</label>
                            <input type="email" name="edit_email" id="edit_email"
                                   class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300" required>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Admin Type *</label>
                            <select name="edit_admin_type" id="edit_admin_type"
                                    class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300" required>
                                <option value="super_admin">Super Admin</option>
                                <option value="qr_admin">QR Admin</option>
                            </select>
                        </div>
                        <div class="pt-4 border-t border-gray-200">
                            <label class="flex items-center mb-4">
                                <input type="checkbox" name="change_password" id="change_password" 
                                       class="mr-3 text-primary rounded focus:ring-primary">
                                <span class="text-sm font-medium text-gray-700">Change Password</span>
                            </label>
                            <div id="passwordFields" class="space-y-4 hidden">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">New Password</label>
                                    <div class="relative">
                                        <input type="password" name="new_password" id="edit_new_password"
                                               class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300">
                                        <span class="password-toggle absolute right-3 top-3 text-gray-400"
                                              onclick="togglePassword('edit_new_password')">
                                            <i class="fas fa-eye"></i>
                                        </span>
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Confirm New Password</label>
                                    <div class="relative">
                                        <input type="password" name="confirm_new_password" id="edit_confirm_new_password"
                                               class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all duration-300">
                                        <span class="password-toggle absolute right-3 top-3 text-gray-400"
                                              onclick="togglePassword('edit_confirm_new_password')">
                                            <i class="fas fa-eye"></i>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="flex gap-3 pt-6 mt-6 border-t border-gray-200">
                        <button type="button" onclick="closeEditModal()"
                                class="flex-1 px-4 py-3 border-2 border-gray-200 text-gray-700 font-semibold rounded-xl hover:border-gray-300 transition-all duration-300">
                            Cancel
                        </button>
                        <button type="submit" name="update_admin"
                                class="flex-1 px-4 py-3 bg-gradient-to-r from-primary to-purple-700 text-white font-semibold rounded-xl hover:shadow-md transition-all duration-300">
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    // Edit Modal Functions
    function openEditModal(admin) {
        document.getElementById('edit_admin_id').value = admin.id;
        document.getElementById('edit_username').value = admin.username;
        document.getElementById('edit_email').value = admin.email;
        document.getElementById('edit_admin_type').value = admin.admin_type;
        
        // Reset password fields
        document.getElementById('change_password').checked = false;
        document.getElementById('passwordFields').classList.add('hidden');
        document.getElementById('edit_new_password').value = '';
        document.getElementById('edit_confirm_new_password').value = '';
        
        document.getElementById('editModal').classList.remove('hidden');
    }

    function closeEditModal() {
        document.getElementById('editModal').classList.add('hidden');
    }

    // Toggle password visibility
    function togglePassword(fieldId) {
        const field = document.getElementById(fieldId);
        const icon = field.nextElementSibling.querySelector('i');
        
        if (field.type === 'password') {
            field.type = 'text';
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
        } else {
            field.type = 'password';
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        }
    }

    // Show/hide password fields in edit form
    document.getElementById('change_password').addEventListener('change', function() {
        const passwordFields = document.getElementById('passwordFields');
        const passwordInputs = passwordFields.querySelectorAll('input');
        
        if (this.checked) {
            passwordFields.classList.remove('hidden');
            passwordInputs.forEach(input => input.required = true);
        } else {
            passwordFields.classList.add('hidden');
            passwordInputs.forEach(input => input.required = false);
        }
    });

    // Form validations
    document.addEventListener('DOMContentLoaded', function() {
        // Create admin form validation
        const createAdminForm = document.getElementById('createAdminForm');
        if (createAdminForm) {
            createAdminForm.addEventListener('submit', function(e) {
                const password = document.getElementById('newPassword').value;
                const confirmPassword = document.getElementById('confirmNewPassword').value;
                
                if (password.length < 6) {
                    e.preventDefault();
                    alert('Password must be at least 6 characters long!');
                    return false;
                }
                
                if (password !== confirmPassword) {
                    e.preventDefault();
                    alert('Passwords do not match!');
                    return false;
                }
            });
        }
        
        // Edit admin form validation
        const editAdminForm = document.getElementById('editAdminForm');
        if (editAdminForm) {
            editAdminForm.addEventListener('submit', function(e) {
                const changePassword = document.getElementById('change_password').checked;
                
                if (changePassword) {
                    const newPassword = document.getElementById('edit_new_password').value;
                    const confirmNewPassword = document.getElementById('edit_confirm_new_password').value;
                    
                    if (newPassword.length < 6) {
                        e.preventDefault();
                        alert('New password must be at least 6 characters long!');
                        return false;
                    }
                    
                    if (newPassword !== confirmNewPassword) {
                        e.preventDefault();
                        alert('New passwords do not match!');
                        return false;
                    }
                }
            });
        }
        
        // Close modal on outside click
        document.getElementById('editModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeEditModal();
            }
        });
        
        // Close modal with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeEditModal();
            }
        });
    });
    </script>
</body>
</html>