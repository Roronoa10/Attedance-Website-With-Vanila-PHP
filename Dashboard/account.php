<?php
session_start();

// Check if employee is logged in
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'employee') {
    header('Location: ../index.php');
    exit();
}

// Include connection
require_once '../connection.php';

$employee_id = $_SESSION['employee_id'];
$user_id = $_SESSION['user_id'];

// Get employee details with salary
$sql = "SELECT e.*, 
        s.basic_salary, s.house_rent, s.medical_allowance, s.transport_allowance, 
        s.bonus, s.total_salary, s.effective_from,
        COALESCE(s.total_salary, 0) as current_salary
        FROM employees e 
        LEFT JOIN employee_salary s ON e.employee_id = s.employee_id
        WHERE e.employee_id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $employee_id);
$stmt->execute();
$result = $stmt->get_result();
$employee = $result->fetch_assoc();
$stmt->close();

// Handle employee update
$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $full_name = trim($_POST['full_name']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    $emergency_contact = trim($_POST['emergency_contact']);
    $emergency_contact_name = trim($_POST['emergency_contact_name']);
    $emergency_relation = trim($_POST['emergency_relation']);
    
    // Photo upload handling
    $photo_path = $employee['photo'];
    
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
        $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
        $file_type = $_FILES['photo']['type'];
        $file_size = $_FILES['photo']['size'];
        
        if (in_array($file_type, $allowed_types) && $file_size <= 5 * 1024 * 1024) { // 5MB max
            $upload_dir = '../uploads/emp/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_extension = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
            $new_filename = 'emp_' . uniqid() . '_' . time() . '.' . $file_extension;
            $target_path = $upload_dir . $new_filename;
            
            if (move_uploaded_file($_FILES['photo']['tmp_name'], $target_path)) {
                // Delete old photo if exists and not default
                if (!empty($photo_path) && $photo_path != 'uploads/emp/default_employee.jpg' && file_exists('../' . $photo_path)) {
                    unlink('../' . $photo_path);
                }
                $photo_path = 'uploads/emp/' . $new_filename;
            }
        }
    }
    
    // Update employee information
    $update_sql = "UPDATE employees SET 
                    full_name = ?, 
                    email = ?, 
                    phone = ?, 
                    emergency_contact = ?,
                    emergency_contact_name = ?,
                    emergency_relation = ?,
                    photo = ?
                    WHERE employee_id = ?";
    
    $update_stmt = $conn->prepare($update_sql);
    $update_stmt->bind_param(
        "ssssssss", 
        $full_name, 
        $email, 
        $phone, 
        $emergency_contact,
        $emergency_contact_name,
        $emergency_relation,
        $photo_path,
        $employee_id
    );
    
    if ($update_stmt->execute()) {
        $success_message = "Profile updated successfully!";
        
        // Update session variables
        $_SESSION['username'] = $full_name;
        $_SESSION['email'] = $email;
        
        // Refresh employee data
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $employee_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $employee = $result->fetch_assoc();
        $stmt->close();
    } else {
        $error_message = "Failed to update profile. Please try again.";
    }
    $update_stmt->close();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Account - Wall Touch</title>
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
                    },
                    animation: {
                        'float': 'float 25s infinite linear',
                        'logo-glow': 'logoGlow 3s infinite alternate',
                        'slide-up': 'slideUp 0.8s ease-out',
                        'slide-in-right': 'slideInRight 0.6s cubic-bezier(0.4, 0, 0.2, 1)',
                        'shake': 'shake 0.5s cubic-bezier(0.4, 0, 0.2, 1)',
                        'pulse-ring': 'pulse 2s infinite',
                        'floating': 'floating 3s ease-in-out infinite',
                        'ripple': 'ripple 0.6s linear'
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
        
        /* Custom Animations */
        @keyframes float {
            0%, 100% {
                transform: translateY(0) rotate(0deg);
            }
            25% {
                transform: translateY(-20px) rotate(90deg);
            }
            50% {
                transform: translateY(0) rotate(180deg);
            }
            75% {
                transform: translateY(20px) rotate(270deg);
            }
        }
        
        @keyframes logoGlow {
            0% {
                box-shadow: 0 10px 30px rgba(139, 92, 246, 0.3);
            }
            100% {
                box-shadow: 0 15px 40px rgba(139, 92, 246, 0.5);
            }
        }
        
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(40px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        @keyframes slideInRight {
            from {
                opacity: 0;
                transform: translateX(30px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }
        
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
            20%, 40%, 60%, 80% { transform: translateX(5px); }
        }
        
        @keyframes pulse {
            0% {
                transform: scale(0.95);
                opacity: 1;
            }
            50% {
                transform: scale(1.05);
                opacity: 0.7;
            }
            100% {
                transform: scale(0.95);
                opacity: 1;
            }
        }
        
        @keyframes floating {
            0%, 100% {
                transform: translateY(0);
            }
            50% {
                transform: translateY(-15px);
            }
        }
        
        @keyframes ripple {
            to {
                transform: scale(4);
                opacity: 0;
            }
        }
        
        /* Upload overlay hover effect */
        .upload-overlay {
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        
        .upload-container:hover .upload-overlay {
            opacity: 1;
        }
        
        /* Photo hover effect */
        .employee-photo-large {
            transition: all 0.3s ease;
        }
        
        .upload-container:hover .employee-photo-large {
            transform: scale(1.05);
            border-color: rgba(139, 92, 246, 0.4);
            box-shadow: 0 12px 25px rgba(139, 92, 246, 0.15);
        }
        
        /* Button hover effects */
        .back-btn:hover {
            transform: translateX(-3px);
            box-shadow: 0 8px 20px rgba(139, 92, 246, 0.3);
        }
        
        .btn-save:hover, .btn-toggle:hover {
            transform: translateY(-3px);
        }
        
        /* Info item hover */
        .info-item-hover:hover {
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.02), rgba(199, 210, 254, 0.02));
        }
        
        /* Form input focus */
        .form-input:focus {
            box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.1);
        }
    </style>
</head>
<body class="min-h-screen bg-gradient-to-br from-gray-50 to-gray-100 overflow-x-hidden">
    <!-- Animated Background -->
    <div class="fixed inset-0 -z-10">
        <div class="absolute w-20 h-20 top-10 left-10 bg-gradient-to-br from-purple-100 to-purple-50 rounded-full animate-float"></div>
        <div class="absolute w-32 h-32 top-20 right-15 bg-gradient-to-br from-purple-100 to-purple-50 rounded-full animate-float" style="animation-delay: -5s;"></div>
        <div class="absolute w-16 h-16 bottom-30 left-15 bg-gradient-to-br from-purple-100 to-purple-50 rounded-full animate-float" style="animation-delay: -10s;"></div>
        <div class="absolute w-24 h-24 bottom-15 right-20 bg-gradient-to-br from-purple-100 to-purple-50 rounded-full animate-float" style="animation-delay: -15s;"></div>
    </div>

    <div class="container mx-auto px-4 py-6 max-w-6xl">
        <!-- Header -->
        <div class="bg-white rounded-2xl p-6 md:p-8 mb-8 shadow-xl border-2 border-purple-100 animate-slide-up"> <div class="flex flex-col md:flex-row items-center justify-between gap-6"> <!-- Back Button --> <a href="dashboard.php" class="bg-gradient-to-r from-purple-600 to-purple-700 text-white w-14 h-14 rounded-xl flex items-center justify-center shadow-lg hover:shadow-xl transition-all duration-300 back-btn"> <i class="fas fa-arrow-left text-lg"></i> </a> <!-- Title --> <div class="text-center flex-1"> <h1 class="text-3xl md:text-4xl font-bold bg-gradient-to-r from-purple-600 to-purple-800 bg-clip-text text-transparent"> My Account </h1> <p class="text-gray-600 mt-2"> View and manage your profile information </p> </div> <!-- Logout --> <a href="../max/logout.php" title="Logout" class="w-12 h-12 rounded-xl flex items-center justify-center bg-purple-500 text-black-600 border border-red-200 hover:bg-red-600 hover:text-white hover:shadow-lg transition-all duration-300"> <i class="fas fa-sign-out-alt text-lg"></i> </a> </div> </div>
        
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
            <div class="mb-8 rounded-xl p-5 text-white shadow-xl animate-shake" style="background: linear-gradient(135deg, #ef4444 0%, #f87171 100%);">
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
        
        <!-- Welcome Card -->
        <div class="bg-white rounded-2xl p-6 md:p-8 mb-8 shadow-xl border-2 border-purple-100 flex flex-col md:flex-row items-center gap-8 animate-slide-up" style="animation-delay: 0.2s;">
            <div class="text-center">
                <?php 
                $emp_photo = '../uploads/emp/default_employee.jpg';
                if (!empty($employee['photo']) && file_exists('../' . $employee['photo'])) {
                    $emp_photo = '../' . $employee['photo'];
                }
                ?>
                <div class="relative inline-block">
                    <img src="<?php echo $emp_photo; ?>" 
                         alt="<?php echo htmlspecialchars($employee['full_name']); ?>" 
                         class="w-40 h-40 md:w-48 md:h-48 rounded-full border-4 border-purple-200 shadow-lg object-cover employee-photo-large">
                    
                    <div class="upload-container cursor-pointer">
                        <div class="upload-overlay absolute inset-0 bg-black bg-opacity-50 rounded-full flex items-center justify-center">
                            <i class="fas fa-camera text-white text-2xl"></i>
                        </div>
                    </div>
                    
                    <div class="pulse-ring absolute inset-0 border-2 border-purple-300 rounded-full"></div>
                </div>
                
                <p class="text-gray-500 text-sm mt-3">Click to upload new photo</p>
                <input type="file" id="photo" name="photo" accept="image/*" class="hidden" onchange="previewImage(event)">
            </div>
            
            <div class="flex-1">
                <h2 class="text-2xl md:text-3xl font-bold text-gray-800"><?php echo htmlspecialchars($employee['full_name']); ?></h2>
                <div class="text-purple-600 font-semibold mt-2">ID: <?php echo htmlspecialchars($employee['employee_id']); ?></div>
                
                <span class="inline-block px-4 py-1 rounded-full text-sm font-semibold mt-3 
                    <?php echo $employee['status'] == 'active' ? 'bg-green-100 text-green-800' : 
                           ($employee['status'] == 'pending' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800'); ?>">
                    <i class="fas fa-check-circle mr-2"></i><?php echo ucfirst($employee['status']); ?>
                </span>
                
                <p class="text-gray-600 mt-4 leading-relaxed">
                    Welcome to your personal account dashboard. Here you can view your profile information, 
                    check your salary details, and update your personal contact information.
                </p>
            </div>
        </div>
        
        <!-- Toggle Button -->
        <button onclick="toggleEditMode()" id="toggleBtn" 
                class="w-full mb-8 py-4 px-6 bg-gradient-to-r from-purple-600 to-purple-700 text-white rounded-xl font-semibold 
                       flex items-center justify-center gap-3 shadow-lg hover:shadow-xl transition-all duration-300 btn-toggle">
            <i class="fas fa-edit"></i>
            <span>Edit Profile</span>
        </button>
        
        <!-- Main Content -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
            <!-- Left Column: Profile Information -->
            <div class="bg-white rounded-2xl shadow-xl border-2 border-purple-100 overflow-hidden animate-slide-up" style="animation-delay: 0.4s;">
                <div class="bg-gradient-to-r from-purple-50 to-purple-100 px-6 py-5 border-b-2 border-purple-200">
                    <h3 class="text-xl font-semibold text-purple-700 flex items-center gap-3">
                        <i class="fas fa-user-circle"></i>
                        Personal Information
                    </h3>
                </div>
                
                <form method="POST" action="" enctype="multipart/form-data" id="profileForm" class="p-6">
                    <input type="hidden" name="update_profile" value="1">
                    
                    <!-- View Mode -->
                    <div class="view-mode space-y-6">
                        <!-- Basic Info -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div class="info-item-hover p-4 rounded-xl transition-all duration-300">
                                <div class="flex items-start gap-4">
                                    <div class="w-12 h-12 rounded-lg bg-purple-100 flex items-center justify-center text-purple-600">
                                        <i class="fas fa-user"></i>
                                    </div>
                                    <div class="flex-1">
                                        <p class="text-sm text-gray-500 mb-1">Full Name</p>
                                        <p class="font-semibold text-gray-800"><?php echo htmlspecialchars($employee['full_name']); ?></p>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="info-item-hover p-4 rounded-xl transition-all duration-300">
                                <div class="flex items-start gap-4">
                                    <div class="w-12 h-12 rounded-lg bg-purple-100 flex items-center justify-center text-purple-600">
                                        <i class="fas fa-envelope"></i>
                                    </div>
                                    <div class="flex-1">
                                        <p class="text-sm text-gray-500 mb-1">Email Address</p>
                                        <p class="font-semibold text-gray-800"><?php echo htmlspecialchars($employee['email']); ?></p>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="info-item-hover p-4 rounded-xl transition-all duration-300">
                                <div class="flex items-start gap-4">
                                    <div class="w-12 h-12 rounded-lg bg-purple-100 flex items-center justify-center text-purple-600">
                                        <i class="fas fa-phone"></i>
                                    </div>
                                    <div class="flex-1">
                                        <p class="text-sm text-gray-500 mb-1">Phone Number</p>
                                        <p class="font-semibold text-gray-800"><?php echo htmlspecialchars($employee['phone']); ?></p>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="info-item-hover p-4 rounded-xl transition-all duration-300">
                                <div class="flex items-start gap-4">
                                    <div class="w-12 h-12 rounded-lg bg-purple-100 flex items-center justify-center text-purple-600">
                                        <i class="fas fa-id-card"></i>
                                    </div>
                                    <div class="flex-1">
                                        <p class="text-sm text-gray-500 mb-1">Employee ID</p>
                                        <p class="font-semibold text-gray-800"><?php echo htmlspecialchars($employee['employee_id']); ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Registration Date -->
                        <div class="bg-gradient-to-r from-yellow-50 to-yellow-100 rounded-xl p-5 border border-yellow-200">
                            <p class="text-sm font-semibold text-yellow-700 mb-2">Registration Date</p>
                            <p class="font-semibold text-gray-800">
                                <?php echo date('F j, Y', strtotime($employee['registration_date'])); ?>
                            </p>
                        </div>
                        
                        <!-- Emergency Contact -->
                        <div class="bg-gradient-to-r from-blue-50 to-blue-100 rounded-xl p-5 border border-blue-200">
                            <h4 class="font-semibold text-blue-700 flex items-center gap-3 mb-4">
                                <i class="fas fa-ambulance"></i>
                                Emergency Contact
                            </h4>
                            
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div>
                                    <p class="text-sm text-gray-500 mb-1">Contact Name</p>
                                    <p class="font-semibold text-gray-800"><?php echo htmlspecialchars($employee['emergency_contact_name']); ?></p>
                                </div>
                                
                                <div>
                                    <p class="text-sm text-gray-500 mb-1">Phone Number</p>
                                    <p class="font-semibold text-gray-800"><?php echo htmlspecialchars($employee['emergency_contact']); ?></p>
                                </div>
                                
                                <div>
                                    <p class="text-sm text-gray-500 mb-1">Relationship</p>
                                    <p class="font-semibold text-gray-800"><?php echo htmlspecialchars($employee['emergency_relation']); ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Edit Mode -->
                    <div class="edit-mode hidden space-y-6">
                        <!-- Basic Info Form -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Full Name *</label>
                                <input type="text" name="full_name" 
                                       value="<?php echo htmlspecialchars($employee['full_name']); ?>" 
                                       class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-purple-500 focus:ring  transition-all duration-300 form-input" required>
                            </div>
                            
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Email Address *</label>
                                <input type="email" name="email" 
                                       value="<?php echo htmlspecialchars($employee['email']); ?>" 
                                       class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-purple-500 focus:ring  transition-all duration-300 form-input" required>
                            </div>
                            
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Phone Number *</label>
                                <input type="text" name="phone" 
                                       value="<?php echo htmlspecialchars($employee['phone']); ?>" 
                                       class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-purple-500 focus:ring  transition-all duration-300 form-input" required>
                            </div>
                            
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Employee ID</label>
                                <input type="text" value="<?php echo htmlspecialchars($employee['employee_id']); ?>" 
                                       class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl bg-gray-50 cursor-not-allowed" readonly>
                            </div>
                        </div>
                        
                        <!-- Emergency Contact Form -->
                        <div class="bg-gradient-to-r from-blue-50 to-blue-100 rounded-xl p-5 border border-blue-200">
                            <h4 class="font-semibold text-blue-700 flex items-center gap-3 mb-4">
                                <i class="fas fa-ambulance"></i>
                                Emergency Contact
                            </h4>
                            
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Contact Name *</label>
                                    <input type="text" name="emergency_contact_name" 
                                           value="<?php echo htmlspecialchars($employee['emergency_contact_name']); ?>" 
                                           class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-blue-500 focus:ring  transition-all duration-300" required>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Phone Number *</label>
                                    <input type="text" name="emergency_contact" 
                                           value="<?php echo htmlspecialchars($employee['emergency_contact']); ?>" 
                                           class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-blue-500 focus:ring  transition-all duration-300" required>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Relationship *</label>
                                    <input type="text" name="emergency_relation" 
                                           value="<?php echo htmlspecialchars($employee['emergency_relation']); ?>" 
                                           class="w-full px-4 py-3 border-2 border-gray-200 rounded-xl focus:border-blue-500 focus:ring  transition-all duration-300" required>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Action Buttons -->
                        <div class="flex flex-col sm:flex-row gap-4 pt-6 border-t border-gray-200">
                            <button type="button" onclick="toggleEditMode()" 
                                    class="flex-1 py-3 px-6 bg-gray-100 text-gray-700 rounded-xl font-semibold 
                                           flex items-center justify-center gap-3 hover:bg-gray-200 transition-all duration-300">
                                <i class="fas fa-times"></i>
                                Cancel
                            </button>
                            
                            <button type="submit" 
                                    class="flex-1 py-3 px-6 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-xl font-semibold 
                                           flex items-center justify-center gap-3 shadow-lg hover:shadow-xl transition-all duration-300 btn-save">
                                <i class="fas fa-save"></i>
                                Save Changes
                            </button>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Right Column: Salary Information -->
            <div class="bg-white rounded-2xl shadow-xl border-2 border-green-100 overflow-hidden animate-slide-up" style="animation-delay: 0.4s;">
                <div class="bg-gradient-to-r from-green-50 to-green-100 px-6 py-5 border-b-2 border-green-200">
                    <h3 class="text-xl font-semibold text-green-700 flex items-center gap-3">
                        <i class="fas fa-money-bill-wave"></i>
                        Salary Details
                    </h3>
                </div>
                
                <div class="p-6">
                    <?php if ($employee['basic_salary']): ?>
                        <div class="space-y-4">
                            <div class="flex justify-between items-center py-3 border-b border-gray-100">
                                <span class="text-gray-600">Basic Salary</span>
                                <span class="font-semibold text-gray-800">৳ <?php echo number_format($employee['basic_salary'], 2); ?></span>
                            </div>
                            
                            <?php if ($employee['house_rent'] > 0): ?>
                            <div class="flex justify-between items-center py-3 border-b border-gray-100">
                                <span class="text-gray-600">House Rent Allowance</span>
                                <span class="font-semibold text-gray-800">৳ <?php echo number_format($employee['house_rent'], 2); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($employee['medical_allowance'] > 0): ?>
                            <div class="flex justify-between items-center py-3 border-b border-gray-100">
                                <span class="text-gray-600">Medical Allowance</span>
                                <span class="font-semibold text-gray-800">৳ <?php echo number_format($employee['medical_allowance'], 2); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($employee['transport_allowance'] > 0): ?>
                            <div class="flex justify-between items-center py-3 border-b border-gray-100">
                                <span class="text-gray-600">Transport Allowance</span>
                                <span class="font-semibold text-gray-800">৳ <?php echo number_format($employee['transport_allowance'], 2); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($employee['bonus'] > 0): ?>
                            <div class="flex justify-between items-center py-3 border-b border-gray-100">
                                <span class="text-gray-600">Bonus & Other Allowance</span>
                                <span class="font-semibold text-gray-800">৳ <?php echo number_format($employee['bonus'], 2); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Total Salary -->
                            <div class="bg-gradient-to-r from-green-50 to-green-100 rounded-xl p-6 border border-green-200 mt-6 text-center">
                                <div class="text-3xl font-bold text-green-700 mb-2">৳ <?php echo number_format($employee['current_salary'], 2); ?></div>
                                <div class="text-gray-600 mb-3">Total Monthly Salary</div>
                                
                                <?php if ($employee['effective_from']): ?>
                                    <div class="text-sm text-gray-500">
                                        Effective from <?php echo date('F j, Y', strtotime($employee['effective_from'])); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-10">
                            <div class="text-gray-300 text-5xl mb-4">
                                <i class="fas fa-money-bill-wave"></i>
                            </div>
                            <h4 class="text-gray-500 font-medium text-lg mb-3">No Salary Information</h4>
                            <p class="text-gray-400 text-sm max-w-sm mx-auto">
                                Salary details have not been assigned yet.<br>
                                Please contact your administrator.
                            </p>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Note -->
                    <div class="mt-6 p-4 bg-yellow-50 border border-yellow-200 rounded-xl">
                        <div class="flex items-start">
                            <i class="fas fa-info-circle text-yellow-500 mt-1 mr-3"></i>
                            <div class="text-yellow-800 text-sm">
                                <span class="font-semibold">Note:</span> Salary information is managed by your administrator. 
                                If you have any questions about your salary, please contact the HR department.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        let isEditing = false;
        
        // Toggle edit mode
        function toggleEditMode() {
            const viewMode = document.querySelector('.view-mode');
            const editMode = document.querySelector('.edit-mode');
            const toggleBtn = document.getElementById('toggleBtn');
            
            if (isEditing) {
                // Switch to view mode
                viewMode.classList.remove('hidden');
                editMode.classList.add('hidden');
                toggleBtn.innerHTML = '<i class="fas fa-edit"></i><span>Edit Profile</span>';
                toggleBtn.classList.remove('from-blue-600', 'to-blue-700');
                toggleBtn.classList.add('from-purple-600', 'to-purple-700');
                isEditing = false;
            } else {
                // Switch to edit mode
                viewMode.classList.add('hidden');
                editMode.classList.remove('hidden');
                toggleBtn.innerHTML = '<i class="fas fa-eye"></i><span>View Profile</span>';
                toggleBtn.classList.remove('from-purple-600', 'to-purple-700');
                toggleBtn.classList.add('from-blue-600', 'to-blue-700');
                isEditing = true;
            }
        }
        
        // Preview uploaded image
        function previewImage(event) {
            const input = event.target;
            const preview = document.querySelector('.employee-photo-large');
            
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    preview.src = e.target.result;
                }
                
                reader.readAsDataURL(input.files[0]);
                
                // Show success message
                const overlay = document.querySelector('.upload-overlay');
                const originalIcon = overlay.innerHTML;
                overlay.innerHTML = '<i class="fas fa-check text-white text-2xl"></i>';
                
                setTimeout(() => {
                    overlay.innerHTML = originalIcon;
                }, 2000);
            }
        }
        
        // Form validation
        document.getElementById('profileForm').addEventListener('submit', function(e) {
            const email = document.querySelector('input[name="email"]');
            const phone = document.querySelector('input[name="phone"]');
            const emergencyContact = document.querySelector('input[name="emergency_contact"]');
            
            let isValid = true;
            
            // Email validation
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(email.value)) {
                showError(email, 'Please enter a valid email address');
                isValid = false;
            } else {
                clearError(email);
            }
            
            // Phone validation (Bangladeshi format: 01XXXXXXXXX)
            const phoneRegex = /^01[3-9]\d{8}$/;
            if (!phoneRegex.test(phone.value)) {
                showError(phone, 'Please enter a valid Bangladeshi phone number (01XXXXXXXXX)');
                isValid = false;
            } else {
                clearError(phone);
            }
            
            // Emergency contact validation
            if (!phoneRegex.test(emergencyContact.value)) {
                showError(emergencyContact, 'Please enter a valid Bangladeshi phone number (01XXXXXXXXX)');
                isValid = false;
            } else {
                clearError(emergencyContact);
            }
            
            if (!isValid) {
                e.preventDefault();
            }
        });
        
        function showError(input, message) {
            // Remove existing error
            const existingError = input.parentNode.querySelector('.error-message');
            if (existingError) {
                existingError.remove();
            }
            
            // Create error message
            const errorDiv = document.createElement('div');
            errorDiv.className = 'error-message text-red-500 text-sm mt-2 flex items-center gap-2';
            errorDiv.innerHTML = `<i class="fas fa-exclamation-circle"></i>${message}`;
            
            input.parentNode.appendChild(errorDiv);
            input.classList.add('border-red-500');
            input.style.animation = 'shake 0.5s';
            
            setTimeout(() => {
                input.style.animation = '';
            }, 500);
        }
        
        function clearError(input) {
            const errorDiv = input.parentNode.querySelector('.error-message');
            if (errorDiv) {
                errorDiv.remove();
            }
            input.classList.remove('border-red-500');
        }
        
        // Real-time validation
        document.querySelectorAll('input[type="email"], input[type="text"]').forEach(input => {
            input.addEventListener('blur', function() {
                if (this.name === 'email') {
                    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                    if (this.value && !emailRegex.test(this.value)) {
                        showError(this, 'Please enter a valid email address');
                    } else {
                        clearError(this);
                    }
                }
                
                if (this.name === 'phone' || this.name === 'emergency_contact') {
                    const phoneRegex = /^01[3-9]\d{8}$/;
                    if (this.value && !phoneRegex.test(this.value)) {
                        showError(this, 'Please enter a valid Bangladeshi phone number (01XXXXXXXXX)');
                    } else {
                        clearError(this);
                    }
                }
            });
        });
        
        // Add ripple effect to buttons
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.btn, .back-btn').forEach(button => {
                button.addEventListener('click', function(e) {
                    const ripple = document.createElement('span');
                    const rect = this.getBoundingClientRect();
                    const size = Math.max(rect.width, rect.height);
                    const x = e.clientX - rect.left - size / 2;
                    const y = e.clientY - rect.top - size / 2;
                    
                    ripple.style.cssText = `
                        position: absolute;
                        border-radius: 50%;
                        background: rgba(255, 255, 255, 0.4);
                        transform: scale(0);
                        animation: ripple 0.6s linear;
                        width: ${size}px;
                        height: ${size}px;
                        top: ${y}px;
                        left: ${x}px;
                        pointer-events: none;
                    `;
                    
                    this.style.position = 'relative';
                    this.style.overflow = 'hidden';
                    this.appendChild(ripple);
                    
                    setTimeout(() => {
                        ripple.remove();
                    }, 600);
                });
            });
        });
    </script>
</body>
</html>