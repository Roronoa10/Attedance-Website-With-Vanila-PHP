<?php
session_start();

require_once 'connection.php';
require_once 'auth.php';

$error_message = '';
$success_message = '';

// Process login form
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username_email = trim($_POST['username_email']);
    $password = $_POST['password'];
    $user_type = $_POST['user_type'];
    
    if (empty($username_email) || empty($password)) {
        $error_message = "Please enter both username/email and password!";
    } else {
        if ($user_type == 'employee') {
            // DIRECT DATABASE CHECK FOR EMPLOYEE
            $sql = "SELECT * FROM employees WHERE (email = ? OR employee_id = ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ss", $username_email, $username_email);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $employee = $result->fetch_assoc();
                
                // Check status first
                if ($employee['status'] != 'active') {
                    $error_message = "Your account is not active. Please contact administrator.";
                } 
                // Then check password
                else if (password_verify($password, $employee['password'])) {
                    // Login successful
                    $_SESSION['user_id'] = $employee['id'];
                    $_SESSION['username'] = $employee['full_name'];
                    $_SESSION['email'] = $employee['email'];
                    $_SESSION['user_type'] = 'employee';
                    $_SESSION['employee_id'] = $employee['employee_id'];
                    
                    $success_message = "Login successful! Redirecting...";
                    echo '<script>
                        setTimeout(function() {
                            window.location.href = "Dashboard/dashboard.php";
                        }, 1500);
                    </script>';
                } else {
                    $error_message = "Invalid password!";
                }
            } else {
                $error_message = "Employee not found!";
            }
            $stmt->close();
            
        } elseif ($user_type == 'admin') {
            // DIRECT DATABASE CHECK FOR ADMIN
            $sql = "SELECT * FROM admins WHERE (email = ? OR username = ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ss", $username_email, $username_email);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $admin = $result->fetch_assoc();
                
                // Check password
                if (password_verify($password, $admin['password'])) {
                    $_SESSION['user_id'] = $admin['id'];
                    $_SESSION['username'] = $admin['username'];
                    $_SESSION['email'] = $admin['email'];
                    $_SESSION['user_type'] = 'admin';
                    $_SESSION['admin_type'] = $admin['admin_type'] ?? 'super_admin'; // Default to super_admin if not set
                    
                    $success_message = "Login successful! Redirecting...";
                    
                    // Check admin type for redirection
                    if (isset($admin['admin_type']) && $admin['admin_type'] == 'qr_admin') {
                        echo '<script>
                            setTimeout(function() {
                                window.location.href = "Dashboard/qr_display.php";
                            }, 1500);
                        </script>';
                    } else {
                        echo '<script>
                            setTimeout(function() {
                                window.location.href = "Admin/dashboard.php";
                            }, 1500);
                        </script>';
                    }
                } else {
                    $error_message = "Invalid admin password!";
                }
            } else {
                $error_message = "Admin not found!";
            }
            $stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Wall Touch</title>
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
            border-radius: 100%;
            overflow: hidden;
        }
        
        @keyframes logoGlow {
            0% {
                box-shadow: 0 10px 30px rgba(139, 92, 246, 0.3);
            }
            100% {
                box-shadow: 0 15px 40px rgba(139, 92, 246, 0.5);
            }
        }
        
        .login-container {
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
        
        .login-btn {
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
        
        .login-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(31, 41, 55, 0.3);
        }
        
        .login-btn:active {
            transform: translateY(-1px);
        }
        
        .login-btn::after {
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
        
        .login-btn:focus:not(:active)::after {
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
        
        .password-toggle {
            transition: all 0.3s ease;
        }
        
        .password-toggle:hover {
            color: #8B5CF6;
            transform: scale(1.1);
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
        
        .user-type-btn {
            transition: all 0.3s ease;
            border: 2px solid #e5e7eb;
        }
        
        .user-type-btn.active {
            border-color: #8B5CF6;
            background: rgba(139, 92, 246, 0.1);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(139, 92, 246, 0.2);
        }
        
        .register-link {
            position: relative;
            transition: all 0.3s ease;
        }
        
        .register-link::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            width: 0;
            height: 2px;
            background: linear-gradient(135deg, #8B5CF6 0%, #7C3AED 100%);
            transition: width 0.3s ease;
        }
        
        .register-link:hover::after {
            width: 100%;
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center px-4 py-8">
    <!-- Animated Background -->
    <div class="bg-animation">
        <div class="bg-circle"></div>
        <div class="bg-circle"></div>
        <div class="bg-circle"></div>
        <div class="bg-circle"></div>
    </div>

    <!-- Main Container -->
    <div class="w-full max-w-6xl mx-auto flex flex-col lg:flex-row items-center justify-center gap-12 lg:gap-24">
        
        <!-- Left Side - Company Info -->
        <div class="w-full lg:w-1/2 text-center lg:text-left">
            <!-- Logo -->
            <div class="logo-container w-32 h-32 mx-auto lg:mx-0 mb-10 floating">
                <div class="relative w-full h-full">
                    <div class="pulse-ring rounded-full"></div>
                    <img src="326539110_6268007556552562_6130908991891073188_n.png" alt="Wall Touch Logo" class="w-full h-full object-cover">
                </div>
            </div>
            
            <!-- Company Name -->
            <h1 class="text-5xl font-bold mb-4">
                <span class="form-title">Wall Touch</span>
            </h1>
            
            <!-- Tagline -->
            <p class="text-xl text-gray-600 mb-8 max-w-lg mx-auto lg:mx-0">
                Login to your employee or admin account to manage attendance with ease and security.
            </p>
            
            <!-- Decorative Line -->
            <div class="h-1 w-48 bg-gradient-to-r from-purple-500 to-purple-300 rounded-full mx-auto lg:mx-0 mb-10"></div>
            
            <!-- Simple Features -->
            <div class="max-w-lg mx-auto lg:mx-0 space-y-4">
                <div class="flex items-center">
                    <i class="fas fa-shield-alt text-purple-600 text-xl mr-3"></i>
                    <span class="text-gray-700">Enterprise-grade security</span>
                </div>
                <div class="flex items-center">
                    <i class="fas fa-clock text-purple-600 text-xl mr-3"></i>
                    <span class="text-gray-700">24/7 access from anywhere</span>
                </div>
                <div class="flex items-center">
                    <i class="fas fa-users text-purple-600 text-xl mr-3"></i>
                    <span class="text-gray-700">Employee & Admin portals</span>
                </div>
                <div class="flex items-center">
                    <i class="fas fa-qrcode text-purple-600 text-xl mr-3"></i>
                    <span class="text-gray-700">QR Code Attendance System</span>
                </div>
            </div>
        </div>

        <!-- Right Side - Clean Login Form -->
        <div class="w-full lg:w-1/2 max-w-md">
            <div class="login-container p-8 md:p-10">
                <!-- Messages -->
                <?php if ($success_message): ?>
                    <div class="mb-6 success-message rounded-xl p-5 text-white shadow-xl">
                        <div class="flex items-center">
                            <div class="flex-shrink-0 mr-3">
                                <i class="fas fa-check-circle text-2xl"></i>
                            </div>
                            <div>
                                <h3 class="font-bold text-base">Success!</h3>
                                <p class="mt-1 text-sm"><?php echo $success_message; ?></p>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
                
                <?php if ($error_message): ?>
                    <div class="mb-6 error-message rounded-xl p-5 text-white shadow-xl">
                        <div class="flex items-center">
                            <div class="flex-shrink-0 mr-3">
                                <i class="fas fa-exclamation-circle text-2xl"></i>
                            </div>
                            <div>
                                <h3 class="font-bold text-base">Error</h3>
                                <p class="mt-1 text-sm"><?php echo $error_message; ?></p>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Form Header -->
                <div class="text-center mb-8">
                    <h2 class="text-2xl font-bold form-title mb-2">
                        Welcome Back
                    </h2>
                    <p class="text-gray-600">Sign in to your account</p>
                </div>
                
                <form action="" method="POST" id="loginForm" class="space-y-6">
                    <!-- User Type Selection -->
                    <div class="grid grid-cols-2 gap-4 mb-6">
                        <button type="button" class="user-type-btn py-3 px-4 rounded-lg text-center" data-type="employee">
                            <div class="flex items-center justify-center">
                                <i class="fas fa-user-tie mr-2"></i>
                                <span class="font-medium">Employee</span>
                            </div>
                        </button>
                        
                        <button type="button" class="user-type-btn py-3 px-4 rounded-lg text-center" data-type="admin">
                            <div class="flex items-center justify-center">
                                <i class="fas fa-user-shield mr-2"></i>
                                <span class="font-medium">Admin</span>
                            </div>
                        </button>
                    </div>
                    <input type="hidden" name="user_type" id="user_type" value="employee" required>
                    
                    <!-- Username/Email -->
                    <div class="input-container">
                        <input type="text" id="username_email" name="username_email" 
                               class="input-field"
                               placeholder=" "
                               value="<?php echo isset($_POST['username_email']) ? htmlspecialchars($_POST['username_email']) : ''; ?>"
                               required>
                        <label for="username_email" class="input-label" id="username_label">
                            <i class="fas fa-user mr-2"></i>Email or ID
                        </label>
                    </div>
                    
                    <!-- Password -->
                    <div class="input-container">
                        <input type="password" id="password" name="password" 
                               class="input-field pr-12"
                               placeholder=" "
                               required>
                        <label for="password" class="input-label">
                            <i class="fas fa-lock mr-2"></i>Password
                        </label>
                        <button type="button" class="absolute right-4 top-1/2 transform -translate-y-1/2 password-toggle toggle-password" data-target="password">
                            <i class="fas fa-eye text-gray-400"></i>
                        </button>
                    </div>
                    
                    <!-- Remember Me & Forgot Password -->
                    <div class="flex items-center justify-between mb-2">
                        <div class="flex items-center">
                            <input id="remember_me" type="checkbox" class="w-4 h-4 text-purple-600 border-gray-300 rounded focus:ring-purple-500">
                            <label for="remember_me" class="ml-2 text-sm text-gray-700">
                                Remember me
                            </label>
                        </div>
                        <a href="#" class="text-sm text-purple-600 hover:text-purple-800 font-medium">
                            Forgot password?
                        </a>
                    </div>
                    
                    <!-- Submit Button -->
                    <button type="submit" class="login-btn w-full">
                        <span class="flex items-center justify-center">
                            <i class="fas fa-sign-in-alt mr-3"></i>
                            Sign In
                        </span>
                    </button>
                    
                    <!-- Register Link -->
                    <div class="text-center pt-6 border-t border-gray-200">
                        <p class="text-gray-600 text-sm">
                            New employee? 
                            <a href="registration.php" class="text-purple-600 hover:text-purple-800 font-semibold register-link ml-1">
                                Register here
                            </a>
                        </p>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // User type selection
        document.querySelectorAll('.user-type-btn').forEach(button => {
            button.addEventListener('click', function() {
                const type = this.getAttribute('data-type');
                
                // Remove active class from all buttons
                document.querySelectorAll('.user-type-btn').forEach(btn => {
                    btn.classList.remove('active');
                });
                
                // Add active class to clicked button
                this.classList.add('active');
                
                // Set hidden input value
                document.getElementById('user_type').value = type;
                
                // Update label
                const label = document.getElementById('username_label');
                const icon = label.querySelector('i');
                
                if (type === 'employee') {
                    icon.className = 'fas fa-user mr-2';
                    icon.nextSibling.textContent = 'Email or Employee ID';
                } else {
                    icon.className = 'fas fa-user-shield mr-2';
                    icon.nextSibling.textContent = 'Username or Email';
                }
            });
        });

        // Set employee as default active
        document.querySelector('[data-type="employee"]').classList.add('active');
        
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
        
        // Input label animation
        document.querySelectorAll('.input-field').forEach(input => {
            if (input.value) {
                input.nextElementSibling.style.top = '0';
                input.nextElementSibling.style.fontSize = '14px';
                input.nextElementSibling.style.color = '#8B5CF6';
                input.nextElementSibling.style.fontWeight = '500';
            }
        });
        
        // Form validation
        const form = document.getElementById('loginForm');
        form.addEventListener('submit', function(e) {
            const username = document.getElementById('username_email').value;
            const password = document.getElementById('password').value;
            
            if (!username || !password) {
                e.preventDefault();
                if (!username) {
                    document.getElementById('username_email').style.borderColor = '#ef4444';
                    document.getElementById('username_email').style.animation = 'shake 0.5s';
                }
                if (!password) {
                    document.getElementById('password').style.borderColor = '#ef4444';
                    document.getElementById('password').style.animation = 'shake 0.5s';
                }
                
                setTimeout(() => {
                    document.querySelectorAll('.input-field').forEach(input => {
                        input.style.animation = '';
                    });
                }, 500);
            }
        });
    </script>
</body>
</html>