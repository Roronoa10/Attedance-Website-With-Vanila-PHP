<?php
session_start();
require_once 'connection.php';

$success_message = '';
$error_message = '';

// Process registration form
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Sanitize and validate inputs
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $emergency_contact = trim($_POST['emergency_contact']);
    $emergency_contact_name = trim($_POST['emergency_contact_name']);
    $emergency_relation = trim($_POST['emergency_relation']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Basic validation
    $required_fields = [$full_name, $email, $phone, $emergency_contact, 
                       $emergency_contact_name, $emergency_relation, $password];
    
    if (in_array('', $required_fields)) {
        $error_message = "All fields are required!";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "Invalid email format!";
    } elseif ($password !== $confirm_password) {
        $error_message = "Passwords do not match!";
    } elseif (strlen($password) < 8) {
        $error_message = "Password must be at least 8 characters long!";
    } else {
        // Check if email already exists
        $check_email = $conn->prepare("SELECT id FROM employees WHERE email = ?");
        $check_email->bind_param("s", $email);
        $check_email->execute();
        $check_email->store_result();
        
        if ($check_email->num_rows > 0) {
            $error_message = "Email already registered!";
        } else {
            // Handle file upload
            $photo_path = '';
            if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
                $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/jpg'];
                $file_type = $_FILES['photo']['type'];
                
                if (in_array($file_type, $allowed_types)) {
                    $upload_dir = 'uploads/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    
                    $file_ext = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
                    $file_name = uniqid('emp_') . '_' . time() . '.' . $file_ext;
                    $photo_path = $upload_dir . $file_name;
                    
                    if (!move_uploaded_file($_FILES['photo']['tmp_name'], $photo_path)) {
                        $photo_path = '';
                    }
                }
            }
            
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Generate temporary ID
            $temp_id = 'WT' . date('ym') . str_pad(mt_rand(1, 999), 3, '0', STR_PAD_LEFT);
            
            // Insert into database
            $stmt = $conn->prepare("INSERT INTO employees (employee_id, full_name, email, phone, 
                                   emergency_contact, emergency_contact_name, emergency_relation, 
                                   photo, password) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssssssss", $temp_id, $full_name, $email, $phone, 
                             $emergency_contact, $emergency_contact_name, $emergency_relation, 
                             $photo_path, $hashed_password);
            
            if ($stmt->execute()) {
                $success_message = "Registration successful! Your temporary ID is: <strong>$temp_id</strong>. Admin will provide your official ID after verification. You can now <a href='index.php' class='underline font-medium'>login here</a>.";
                $_POST = array();
            } else {
                $error_message = "Registration failed. Please try again!";
            }
            
            $stmt->close();
        }
        $check_email->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Registration - Wall Touch</title>
    <script src="https://cdn.tailwindcss.com"></script>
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
            background: linear-gradient(135deg, #f5f7fa 0%, #e4e8f0 100%);
            min-height: 100vh;
            overflow-x: hidden;
        }
        
        /* Animated background elements */
        .bg-animation {
            position: fixed;
            width: 100%;
            height: 100%;
            z-index: -1;
        }
        
        .bg-circle {
            position: absolute;
            border-radius: 50%;
            background: linear-gradient(45deg, rgba(147, 51, 234, 0.1), rgba(139, 92, 246, 0.05));
            animation: float 25s infinite linear;
        }
        
        .bg-circle:nth-child(1) {
            width: 80px;
            height: 80px;
            top: 10%;
            left: 10%;
            animation-delay: 0s;
        }
        
        .bg-circle:nth-child(2) {
            width: 120px;
            height: 120px;
            top: 20%;
            right: 15%;
            animation-delay: -5s;
        }
        
        .bg-circle:nth-child(3) {
            width: 60px;
            height: 60px;
            bottom: 30%;
            left: 15%;
            animation-delay: -10s;
        }
        
        .bg-circle:nth-child(4) {
            width: 100px;
            height: 100px;
            bottom: 15%;
            right: 20%;
            animation-delay: -15s;
        }
        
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
        
        .logo-container {
    background: linear-gradient(135deg, #8B5CF6 0%, #7C3AED 100%);
    box-shadow: 0 10px 30px rgba(139, 92, 246, 0.3);
    transition: all 0.5s cubic-bezier(0.4, 0, 0.2, 1);
    animation: logoGlow 3s infinite alternate;

    /* Make the container round */
    border-radius: 100%;
    overflow: hidden; /* Prevent image overflow */
}

        
        @keyframes logoGlow {
            0% {
                box-shadow: 0 10px 30px rgba(139, 92, 246, 0.3);
            }
            100% {
                box-shadow: 0 15px 40px rgba(139, 92, 246, 0.5);
            }
        }
        
        .form-container {
            background: white;
            box-shadow: 0 20px 60px rgba(139, 92, 246, 0.15);
            backdrop-filter: blur(10px);
            border-radius: 24px;
            animation: slideUp 0.8s ease-out;
            border: 1px solid rgba(139, 92, 246, 0.1);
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
        
        .form-title {
            background: linear-gradient(135deg, #7C3AED 0%, #8B5CF6 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .input-container {
            position: relative;
            margin-bottom: 28px;
        }
        
        .input-field {
            width: 100%;
            padding: 16px 20px;
            background: white;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 16px;
            color: #1f2937;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            outline: none;
        }
        
        .input-field:focus {
            border-color: #8B5CF6;
            box-shadow: 0 0 0 4px rgba(139, 92, 246, 0.1);
            transform: translateY(-2px);
        }
        
        .input-label {
            position: absolute;
            left: 20px;
            top: 50%;
            transform: translateY(-50%);
            background: white;
            padding: 0 8px;
            color: #6b7280;
            font-size: 16px;
            pointer-events: none;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .input-field:focus + .input-label,
        .input-field:not(:placeholder-shown) + .input-label {
            top: 0;
            font-size: 14px;
            color: #8B5CF6;
            font-weight: 500;
        }
        
        .file-upload-area {
            border: 2px dashed #d1d5db;
            border-radius: 12px;
            padding: 40px 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            background: #f9fafb;
        }
        
        .file-upload-area:hover,
        .file-upload-area.dragover {
            border-color: #8B5CF6;
            background: rgba(139, 92, 246, 0.05);
            transform: translateY(-2px);
        }
        
        .submit-btn {
            background: linear-gradient(135deg, #1f2937 0%, #374151 100%);
            color: white;
            padding: 18px;
            border-radius: 12px;
            font-size: 18px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            box-shadow: 0 10px 25px rgba(31, 41, 55, 0.2);
        }
        
        .submit-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(31, 41, 55, 0.3);
        }
        
        .submit-btn:active {
            transform: translateY(-1px);
        }
        
        .submit-btn::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 5px;
            height: 5px;
            background: rgba(255, 255, 255, 0.6);
            opacity: 0;
            border-radius: 100%;
            transform: scale(1, 1) translate(-50%);
            transform-origin: 50% 50%;
        }
        
        .submit-btn:focus:not(:active)::after {
            animation: ripple 1s ease-out;
        }
        
        @keyframes ripple {
            0% {
                transform: scale(0, 0);
                opacity: 0.5;
            }
            100% {
                transform: scale(30, 30);
                opacity: 0;
            }
        }
        
        .success-message {
            animation: slideInRight 0.6s cubic-bezier(0.4, 0, 0.2, 1);
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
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
        
        .error-message {
            animation: shake 0.5s cubic-bezier(0.4, 0, 0.2, 1);
            background: linear-gradient(135deg, #ef4444 0%, #f87171 100%);
        }
        
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
            20%, 40%, 60%, 80% { transform: translateX(5px); }
        }
        
        .image-preview {
            border: 3px solid #e5e7eb;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }
        
        .image-preview:hover {
            border-color: #8B5CF6;
            transform: scale(1.02);
        }
        
        .password-toggle {
            transition: all 0.3s ease;
        }
        
        .password-toggle:hover {
            color: #8B5CF6;
            transform: scale(1.1);
        }
        
        .feature-card {
            background: rgba(139, 92, 246, 0.05);
            border: 1px solid rgba(139, 92, 246, 0.1);
            border-radius: 12px;
            transition: all 0.3s ease;
        }
        
        .feature-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(139, 92, 246, 0.1);
        }
        
        .pulse-ring {
            position: absolute;
            width: 100%;
            height: 100%;
            border: 2px solid rgba(139, 92, 246, 0.3);
            border-radius: 50%;
            animation: pulse 2s infinite;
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
        
        .floating {
            animation: floating 3s ease-in-out infinite;
        }
        
        @keyframes floating {
            0%, 100% {
                transform: translateY(0);
            }
            50% {
                transform: translateY(-15px);
            }
        }
        
        .gradient-border {
            position: relative;
            border-radius: 24px;
        }
        
        .gradient-border::before {
            content: '';
            position: absolute;
            top: -2px;
            left: -2px;
            right: -2px;
            bottom: -2px;
            background: linear-gradient(45deg, #8B5CF6, #7C3AED, #6D28D9, #5B21B6);
            border-radius: 26px;
            z-index: -1;
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        
        .gradient-border:hover::before {
            opacity: 1;
        }
        
        /* Select field styling */
        select.input-field {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%238B5CF6'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 16px center;
            background-size: 20px;
            padding-right: 50px;
            cursor: pointer;
        }
        
        select.input-field:focus {
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%236D28D9'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E");
        }
    </style>
</head>
<body class="min-h-screen flex flex-col">
    <!-- Animated Background -->
    <div class="bg-animation">
        <div class="bg-circle"></div>
        <div class="bg-circle"></div>
        <div class="bg-circle"></div>
        <div class="bg-circle"></div>
    </div>

    <!-- Header -->
    <header class="py-8 px-4">
        <div class="container mx-auto">
            <div class="flex flex-col items-center">
                <!-- Logo -->
                <div class="logo-container w-32 h-32 mx-auto lg:mx-0 mb-10 floating">
                    <div class="relative">
                        <div class="pulse-ring rounded-full"></div>
                        <img src="326539110_6268007556552562_6130908991891073188_n.png" alt="nothing">
                    </div>
                </div>
                
                <!-- Company Name -->
                <h1 class="text-5xl font-bold text-center mb-4">
                    <span class="form-title">Wall Touch</span>
                </h1>
                <p class="text-xl text-gray-600 text-center mb-2">Employee Registration Portal</p>
                 <p class="text-center text-gray-600 mb-3">
    If already signed up
</p>

<a href="index.php" class="flex justify-center">
    <button class="bg-green-500 hover:bg-purple-700 text-white font-semibold px-6 py-2 rounded-lg transition duration-300 shadow-md">
        Login Here
    </button>
</a>
<br>

                <div class="h-1 w-48 bg-gradient-to-r from-purple-500 to-purple-300 rounded-full mb-8"></div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="flex-grow px-4 pb-12">
        <div class="container mx-auto max-w-6xl">
            <!-- Features Section -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-10">
                <div class="feature-card p-6">
                    <div class="flex items-center mb-4">
                        <div class="w-12 h-12 rounded-lg bg-purple-100 flex items-center justify-center mr-4">
                            <i class="fas fa-shield-alt text-2xl text-purple-600"></i>
                        </div>
                        <h3 class="text-lg font-semibold text-gray-800">Secure Registration</h3>
                    </div>
                    <p class="text-gray-600">Your data is protected with enterprise-grade security protocols.</p>
                </div>
                
                <div class="feature-card p-6">
                    <div class="flex items-center mb-4">
                        <div class="w-12 h-12 rounded-lg bg-purple-100 flex items-center justify-center mr-4">
                            <i class="fas fa-id-card text-2xl text-purple-600"></i>
                        </div>
                        <h3 class="text-lg font-semibold text-gray-800">Temporary ID</h3>
                    </div>
                    <p class="text-gray-600">Receive temporary ID instantly. Official ID provided after admin verification.</p>
                </div>
                
                <div class="feature-card p-6">
                    <div class="flex items-center mb-4">
                        <div class="w-12 h-12 rounded-lg bg-purple-100 flex items-center justify-center mr-4">
                            <i class="fas fa-clock text-2xl text-purple-600"></i>
                        </div>
                        <h3 class="text-lg font-semibold text-gray-800">Quick Process</h3>
                    </div>
                    <p class="text-gray-600">Complete registration in under 2 minutes with our streamlined process.</p>
                </div>
            </div>

            <!-- Messages -->
            <?php if ($success_message): ?>
                <div class="max-w-2xl mx-auto mb-8 success-message rounded-xl p-6 text-white shadow-xl">
                    <div class="flex items-center">
                        <div class="flex-shrink-0 mr-4">
                            <i class="fas fa-check-circle text-3xl"></i>
                        </div>
                        <div>
                            <h3 class="font-bold text-lg">Registration Successful!</h3>
                            <p class="mt-1"><?php echo $success_message; ?></p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if ($error_message): ?>
                <div class="max-w-2xl mx-auto mb-8 error-message rounded-xl p-6 text-white shadow-xl">
                    <div class="flex items-center">
                        <div class="flex-shrink-0 mr-4">
                            <i class="fas fa-exclamation-circle text-3xl"></i>
                        </div>
                        <div>
                            <h3 class="font-bold text-lg">Registration Error</h3>
                            <p class="mt-1"><?php echo $error_message; ?></p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Registration Form -->
            <div class="gradient-border">
                <div class="form-container p-8 md:p-10">
                    <div class="flex items-center justify-between mb-10">
                        <h2 class="text-3xl font-bold form-title">
                            <i class="fas fa-user-plus mr-3"></i>Registration Form
                        </h2>
                        <div class="text-right">
                            <div class="text-sm text-gray-500">Step 1 of 1</div>
                            <div class="h-2 w-32 bg-gray-200 rounded-full overflow-hidden mt-1">
                                <div class="h-full bg-gradient-to-r from-purple-500 to-purple-300 rounded-full w-full"></div>
                            </div>
                        </div>
                    </div>
                    
                    <form action="" method="POST" enctype="multipart/form-data" id="registrationForm" class="space-y-2">
                        <!-- Two Column Layout for Desktop -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                            <!-- Left Column -->
                            <div class="space-y-6">
                                <!-- Full Name -->
                                <div class="input-container">
                                    <input type="text" id="full_name" name="full_name" 
                                           class="input-field"
                                           placeholder=" "
                                           value="<?php echo isset($_POST['full_name']) ? htmlspecialchars($_POST['full_name']) : ''; ?>"
                                           required>
                                    <label for="full_name" class="input-label">
                                        <i class="fas fa-user mr-2"></i>Full Name
                                    </label>
                                </div>
                                
                                <!-- Email -->
                                <div class="input-container">
                                    <input type="email" id="email" name="email" 
                                           class="input-field"
                                           placeholder=" "
                                           value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>"
                                           required>
                                    <label for="email" class="input-label">
                                        <i class="fas fa-envelope mr-2"></i>Email Address
                                    </label>
                                </div>
                                
                                <!-- Phone -->
                                <div class="input-container">
                                    <input type="tel" id="phone" name="phone" 
                                           class="input-field"
                                           placeholder=" "
                                           value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>"
                                           required>
                                    <label for="phone" class="input-label">
                                        <i class="fas fa-phone mr-2"></i>Phone Number
                                    </label>
                                </div>
                            </div>
                            
                            <!-- Right Column -->
                            <div class="space-y-6">
                                <!-- Emergency Contact Section -->
                                <div class="bg-purple-50 rounded-xl p-6 border border-purple-100">
                                    <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                                        <i class="fas fa-first-aid mr-3 text-purple-600"></i>
                                        Emergency Contact Information
                                    </h3>
                                    
                                    <!-- Emergency Contact Name -->
                                    <div class="input-container mb-6">
                                        <input type="text" id="emergency_contact_name" name="emergency_contact_name" 
                                               class="input-field"
                                               placeholder=" "
                                               value="<?php echo isset($_POST['emergency_contact_name']) ? htmlspecialchars($_POST['emergency_contact_name']) : ''; ?>"
                                               required>
                                        <label for="emergency_contact_name" class="input-label">
                                            <i class="fas fa-user-friends mr-2"></i>Emergency Contact Name
                                        </label>
                                    </div>
                                    
                                    <!-- Emergency Contact Phone -->
                                    <div class="input-container mb-6">
                                        <input type="tel" id="emergency_contact" name="emergency_contact" 
                                               class="input-field"
                                               placeholder=" "
                                               value="<?php echo isset($_POST['emergency_contact']) ? htmlspecialchars($_POST['emergency_contact']) : ''; ?>"
                                               required>
                                        <label for="emergency_contact" class="input-label">
                                            <i class="fas fa-phone-alt mr-2"></i>Emergency Contact Phone
                                        </label>
                                    </div>
                                    
                                    <!-- Relationship -->
                                    <div class="input-container">
                                        <select id="emergency_relation" name="emergency_relation" 
                                                class="input-field"
                                                required>
                                            <option value="">Select Relationship</option>
                                            <option value="Father" <?php echo (isset($_POST['emergency_relation']) && $_POST['emergency_relation'] == 'Father') ? 'selected' : ''; ?>>Father</option>
                                            <option value="Mother" <?php echo (isset($_POST['emergency_relation']) && $_POST['emergency_relation'] == 'Mother') ? 'selected' : ''; ?>>Mother</option>
                                            <option value="Spouse" <?php echo (isset($_POST['emergency_relation']) && $_POST['emergency_relation'] == 'Spouse') ? 'selected' : ''; ?>>Spouse</option>
                                            <option value="Sibling" <?php echo (isset($_POST['emergency_relation']) && $_POST['emergency_relation'] == 'Sibling') ? 'selected' : ''; ?>>Sibling</option>
                                            <option value="Child" <?php echo (isset($_POST['emergency_relation']) && $_POST['emergency_relation'] == 'Child') ? 'selected' : ''; ?>>Child</option>
                                            <option value="Friend" <?php echo (isset($_POST['emergency_relation']) && $_POST['emergency_relation'] == 'Friend') ? 'selected' : ''; ?>>Friend</option>
                                            <option value="Relative" <?php echo (isset($_POST['emergency_relation']) && $_POST['emergency_relation'] == 'Relative') ? 'selected' : ''; ?>>Relative</option>
                                            <option value="Other" <?php echo (isset($_POST['emergency_relation']) && $_POST['emergency_relation'] == 'Other') ? 'selected' : ''; ?>>Other</option>
                                        </select>
                                        <label for="emergency_relation" class="input-label">
                                            <i class="fas fa-users mr-2"></i>Relationship
                                        </label>
                                    </div>
                                </div>
                                
                                <!-- Photo Upload -->
                                <div>
                                    <label class="block text-gray-700 text-sm font-medium mb-3">
                                        <i class="fas fa-camera mr-2"></i>Profile Photo
                                    </label>
                                    <div class="file-upload-area" id="fileUploadArea">
                                        <input type="file" id="photo" name="photo" 
                                               class="hidden" accept="image/*">
                                        <div class="flex flex-col items-center justify-center">
                                            <i class="fas fa-cloud-upload-alt text-5xl text-purple-500 mb-4"></i>
                                            <p class="text-lg font-medium text-gray-700 mb-1">Click or drag to upload</p>
                                            <p class="text-gray-500 text-sm">PNG, JPG or GIF (Max: 2MB)</p>
                                            <p class="text-purple-600 text-sm mt-3 font-medium" id="fileName">
                                                <i class="fas fa-file-image mr-2"></i>No file selected
                                            </p>
                                        </div>
                                    </div>
                                    <div class="flex justify-center mt-6">
                                        <div class="relative">
                                            <div class="image-preview w-32 h-32 rounded-full overflow-hidden bg-gray-100 flex items-center justify-center">
                                                <img id="imagePreview" class="hidden w-full h-full object-cover" src="" alt="Preview">
                                                <i class="fas fa-user text-4xl text-gray-400" id="defaultIcon"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Password Section -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mt-8">
                            <!-- Password -->
                            <div class="input-container">
                                <input type="password" id="password" name="password" 
                                       class="input-field pr-12"
                                       placeholder=" "
                                       required>
                                <label for="password" class="input-label">
                                    <i class="fas fa-lock mr-2"></i>Password (Min 8 characters)
                                </label>
                                <button type="button" class="absolute right-4 top-1/2 transform -translate-y-1/2 password-toggle toggle-password" data-target="password">
                                    <i class="fas fa-eye text-gray-400"></i>
                                </button>
                                <div class="mt-2 text-sm text-gray-500">
                                    <i class="fas fa-info-circle mr-1"></i>
                                    Must contain at least 8 characters
                                </div>
                            </div>
                            
                            <!-- Confirm Password -->
                            <div class="input-container">
                                <input type="password" id="confirm_password" name="confirm_password" 
                                       class="input-field pr-12"
                                       placeholder=" "
                                       required>
                                <label for="confirm_password" class="input-label">
                                    <i class="fas fa-lock mr-2"></i>Confirm Password
                                </label>
                                <button type="button" class="absolute right-4 top-1/2 transform -translate-y-1/2 password-toggle toggle-password" data-target="confirm_password">
                                    <i class="fas fa-eye text-gray-400"></i>
                                </button>
                                <div class="mt-2 text-sm text-gray-500">
                                    <i class="fas fa-info-circle mr-1"></i>
                                    Re-enter your password
                                </div>
                            </div>
                        </div>
                        
                        <!-- Terms and Submit -->
                        <div class="pt-8 mt-8 border-t border-gray-200">
                            <div class="flex flex-col md:flex-row md:items-center justify-between space-y-6 md:space-y-0">
                                <div class="flex items-start">
                                    <div class="flex items-center h-5">
                                        <input id="terms" type="checkbox" class="w-4 h-4 text-purple-600 border-gray-300 rounded focus:ring-purple-500" required>
                                    </div>
                                    <label for="terms" class="ml-3 text-sm text-gray-700">
                                        I agree to the <a href="#" class="text-purple-600 hover:text-purple-800 font-medium">terms and conditions</a> 
                                        and understand that my official ID will be provided after admin verification.
                                    </label>
                                </div>
                                
                                <button type="submit" class="submit-btn w-full md:w-auto px-12">
                                    <span class="flex items-center justify-center">
                                        <i class="fas fa-user-plus mr-3"></i>
                                        Complete Registration
                                        <i class="fas fa-arrow-right ml-3"></i>
                                    </span>
                                </button>
                            </div>
                        </div>
                    </form>
                    
                    <!-- Additional Info -->
                    <div class="mt-10 p-6 bg-gradient-to-r from-purple-50 to-indigo-50 rounded-xl border border-purple-100">
                        <div class="flex items-start">
                            <div class="flex-shrink-0 mt-1">
                                <i class="fas fa-info-circle text-2xl text-purple-600"></i>
                            </div>
                            <div class="ml-4">
                                <h4 class="text-lg font-semibold text-gray-800 mb-2">Important Information</h4>
                                <ul class="space-y-2 text-gray-600">
                                    <li class="flex items-start">
                                        <i class="fas fa-check-circle text-purple-500 mr-2 mt-1"></i>
                                        <span>Emergency contact information is required for safety and security purposes</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="fas fa-check-circle text-purple-500 mr-2 mt-1"></i>
                                        <span>Your official Wall Touch employee ID will be assigned within 24-48 hours</span>
                                    </li>
                                    <li class="flex items-start">
                                        <i class="fas fa-check-circle text-purple-500 mr-2 mt-1"></i>
                                        <span>You'll receive login credentials via email once your account is activated</span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="py-6 px-4 mt-12">
        <div class="container mx-auto">
            <div class="text-center text-gray-600">
                <p class="mb-2">© <?php echo date('Y'); ?> Wall Touch Attendance Management System</p>
                <p class="text-sm">Designed with <i class="fas fa-heart text-purple-500"></i> for our valued employees</p>
                <div class="flex justify-center space-x-6 mt-4">
                    <a href="#" class="text-gray-400 hover:text-purple-600 transition-colors">
                        <i class="fab fa-facebook-f"></i>
                    </a>
                    <a href="#" class="text-gray-400 hover:text-purple-600 transition-colors">
                        <i class="fab fa-twitter"></i>
                    </a>
                    <a href="#" class="text-gray-400 hover:text-purple-600 transition-colors">
                        <i class="fab fa-linkedin-in"></i>
                    </a>
                    <a href="#" class="text-gray-400 hover:text-purple-600 transition-colors">
                        <i class="fab fa-instagram"></i>
                    </a>
                </div>
            </div>
        </div>
    </footer>

    <script>
        // File upload handling
        const fileUploadArea = document.getElementById('fileUploadArea');
        const fileInput = document.getElementById('photo');
        const fileName = document.getElementById('fileName');
        const imagePreview = document.getElementById('imagePreview');
        const defaultIcon = document.getElementById('defaultIcon');
        
        fileUploadArea.addEventListener('click', () => {
            fileInput.click();
        });
        
        fileInput.addEventListener('change', function() {
            if (this.files && this.files[0]) {
                const file = this.files[0];
                
                // Check file size
                if (file.size > 2 * 1024 * 1024) {
                    alert('File size must be less than 2MB');
                    this.value = '';
                    fileName.innerHTML = '<i class="fas fa-file-image mr-2"></i>No file selected';
                    return;
                }
                
                fileName.innerHTML = `<i class="fas fa-file-image mr-2"></i>${file.name}`;
                
                // Show preview
                const reader = new FileReader();
                reader.onload = function(e) {
                    imagePreview.src = e.target.result;
                    imagePreview.classList.remove('hidden');
                    defaultIcon.classList.add('hidden');
                }
                reader.readAsDataURL(file);
                
                // Visual feedback
                fileUploadArea.classList.add('dragover');
                setTimeout(() => {
                    fileUploadArea.classList.remove('dragover');
                }, 300);
            }
        });
        
        // Drag and drop
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            fileUploadArea.addEventListener(eventName, preventDefaults, false);
        });
        
        function preventDefaults(e) {
            e.preventDefault();
            e.stopPropagation();
        }
        
        ['dragenter', 'dragover'].forEach(eventName => {
            fileUploadArea.addEventListener(eventName, () => {
                fileUploadArea.classList.add('dragover');
            }, false);
        });
        
        ['dragleave', 'drop'].forEach(eventName => {
            fileUploadArea.addEventListener(eventName, () => {
                fileUploadArea.classList.remove('dragover');
            }, false);
        });
        
        fileUploadArea.addEventListener('drop', handleDrop, false);
        
        function handleDrop(e) {
            const files = e.dataTransfer.files;
            if (files.length) {
                fileInput.files = files;
                fileInput.dispatchEvent(new Event('change'));
            }
        }
        
        // Password toggle
        document.querySelectorAll('.toggle-password').forEach(button => {
            button.addEventListener('click', function() {
                const targetId = this.getAttribute('data-target');
                const input = document.getElementById(targetId);
                const icon = this.querySelector('i');
                
                if (input.type === 'password') {
                    input.type = 'text';
                    icon.classList.remove('fa-eye');
                    icon.classList.add('fa-eye-slash');
                } else {
                    input.type = 'password';
                    icon.classList.remove('fa-eye-slash');
                    icon.classList.add('fa-eye');
                }
            });
        });
        
        // Form validation with animation
        const form = document.getElementById('registrationForm');
        const password = document.getElementById('password');
        const confirmPassword = document.getElementById('confirm_password');
        
        // Real-time password validation
        function validatePassword() {
            if (password.value !== confirmPassword.value && confirmPassword.value.length > 0) {
                confirmPassword.style.borderColor = '#ef4444';
                confirmPassword.style.boxShadow = '0 0 0 4px rgba(239, 68, 68, 0.1)';
                
                // Show error message
                if (!confirmPassword.parentNode.querySelector('.password-error')) {
                    const errorDiv = document.createElement('div');
                    errorDiv.className = 'password-error mt-2 text-red-500 text-sm flex items-center';
                    errorDiv.innerHTML = '<i class="fas fa-exclamation-triangle mr-2"></i>Passwords do not match';
                    confirmPassword.parentNode.appendChild(errorDiv);
                }
            } else {
                confirmPassword.style.borderColor = '#8B5CF6';
                confirmPassword.style.boxShadow = '0 0 0 4px rgba(139, 92, 246, 0.1)';
                
                // Remove error message
                const errorDiv = confirmPassword.parentNode.querySelector('.password-error');
                if (errorDiv) {
                    errorDiv.remove();
                }
            }
        }
        
        password.addEventListener('input', validatePassword);
        confirmPassword.addEventListener('input', validatePassword);
        
        // Input label animation on load if value exists
        document.querySelectorAll('.input-field').forEach(input => {
            if (input.value) {
                input.nextElementSibling.style.top = '0';
                input.nextElementSibling.style.fontSize = '14px';
                input.nextElementSibling.style.color = '#8B5CF6';
                input.nextElementSibling.style.fontWeight = '500';
            }
            
            // For select elements
            if (input.tagName === 'SELECT' && input.value) {
                input.nextElementSibling.style.top = '0';
                input.nextElementSibling.style.fontSize = '14px';
                input.nextElementSibling.style.color = '#8B5CF6';
                input.nextElementSibling.style.fontWeight = '500';
            }
        });
        
        // Enhanced submit button animation
        const submitBtn = document.querySelector('.submit-btn');
        submitBtn.addEventListener('mouseenter', function() {
            this.style.background = 'linear-gradient(135deg, #111827 0%, #1f2937 100%)';
        });
        
        submitBtn.addEventListener('mouseleave', function() {
            this.style.background = 'linear-gradient(135deg, #1f2937 0%, #374151 100%)';
        });
        
        // Add ripple effect
        submitBtn.addEventListener('click', function(e) {
            const ripple = document.createElement('span');
            const rect = this.getBoundingClientRect();
            const size = Math.max(rect.width, rect.height);
            const x = e.clientX - rect.left - size / 2;
            const y = e.clientY - rect.top - size / 2;
            
            ripple.style.cssText = `
                position: absolute;
                border-radius: 50%;
                background: rgba(255, 255, 255, 0.7);
                transform: scale(0);
                animation: ripple-animation 0.6s linear;
                width: ${size}px;
                height: ${size}px;
                top: ${y}px;
                left: ${x}px;
                pointer-events: none;
            `;
            
            this.appendChild(ripple);
            
            setTimeout(() => {
                ripple.remove();
            }, 600);
        });
        
        // Form validation
        form.addEventListener('submit', function(e) {
            let valid = true;
            
            // Check password match
            if (password.value !== confirmPassword.value) {
                valid = false;
                confirmPassword.focus();
                confirmPassword.style.animation = 'shake 0.5s';
                setTimeout(() => {
                    confirmPassword.style.animation = '';
                }, 500);
            }
            
            // Check password length
            if (password.value.length < 8) {
                valid = false;
                password.focus();
                password.style.borderColor = '#ef4444';
                password.style.animation = 'shake 0.5s';
                setTimeout(() => {
                    password.style.animation = '';
                }, 500);
            }
            
            // Check terms agreement
            if (!document.getElementById('terms').checked) {
                valid = false;
                alert('Please agree to the terms and conditions');
                e.preventDefault();
                return;
            }
            
            if (!valid) {
                e.preventDefault();
            }
        });
        
        // Add CSS for animations
        const style = document.createElement('style');
        style.textContent = `
            @keyframes ripple-animation {
                to {
                    transform: scale(4);
                    opacity: 0;
                }
            }
            .animate-pulse {
                animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
            }
        `;
        document.head.appendChild(style);
        
        // Emergency contact section highlight
        const emergencySection = document.querySelector('.bg-purple-50');
        emergencySection.addEventListener('mouseenter', function() {
            this.style.transform = 'translateY(-5px)';
            this.style.transition = 'transform 0.3s ease';
        });
        
        emergencySection.addEventListener('mouseleave', function() {
            this.style.transform = 'translateY(0)';
        });
    </script>
</body>
</html>