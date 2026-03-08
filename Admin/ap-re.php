<?php
session_start();

// Check if admin is logged in
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../index.php');
    exit();
}

// Include connection
require_once '../connection.php';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        $employee_id = $_POST['employee_id'];
        
        if ($action == 'approve') {
            // Approve employee
            $sql = "UPDATE employees SET status = 'active' WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $employee_id);
            
            if ($stmt->execute()) {
                $success_message = "Employee approved successfully!";
            } else {
                $error_message = "Failed to approve employee.";
            }
            $stmt->close();
            
        } elseif ($action == 'reject') {
            // Reject and delete employee
            $sql = "DELETE FROM employees WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $employee_id);
            
            if ($stmt->execute()) {
                $success_message = "Employee rejected and removed from system!";
            } else {
                $error_message = "Failed to reject employee.";
            }
            $stmt->close();
            
        } elseif ($action == 'update') {
            // Update employee information
            $full_name = trim($_POST['full_name']);
            $email = trim($_POST['email']);
            $phone = trim($_POST['phone']);
            $employee_id_field = trim($_POST['employee_id_field']);
            $emergency_contact = trim($_POST['emergency_contact']);
            $emergency_contact_name = trim($_POST['emergency_contact_name']);
            $emergency_relation = trim($_POST['emergency_relation']);
            $admin_notes = trim($_POST['admin_notes']);
            
            $sql = "UPDATE employees SET 
                    full_name = ?, 
                    email = ?, 
                    phone = ?, 
                    employee_id = ?,
                    emergency_contact = ?,
                    emergency_contact_name = ?,
                    emergency_relation = ?,
                    admin_notes = ?
                    WHERE id = ?";
            
            $stmt = $conn->prepare($sql);
            $stmt->bind_param(
                "ssssssssi", 
                $full_name, 
                $email, 
                $phone, 
                $employee_id_field,
                $emergency_contact,
                $emergency_contact_name,
                $emergency_relation,
                $admin_notes,
                $employee_id
            );
            
            if ($stmt->execute()) {
                $success_message = "Employee information updated successfully!";
            } else {
                $error_message = "Failed to update employee information.";
            }
            $stmt->close();
        }
        
        // Refresh the page after action
        header("Location: ap-re.php?message=" . ($success_message ? "success" : "error"));
        exit();
    }
}

// Fetch pending employees
$pending_sql = "SELECT * FROM employees WHERE status = 'pending' ORDER BY registration_date DESC";
$pending_result = $conn->query($pending_sql);
$pending_employees = [];

if ($pending_result && $pending_result->num_rows > 0) {
    while ($row = $pending_result->fetch_assoc()) {
        $pending_employees[] = $row;
    }
}

// Check for messages
if (isset($_GET['message'])) {
    if ($_GET['message'] == 'success') {
        $success_message = "Action completed successfully!";
    } elseif ($_GET['message'] == 'error') {
        $error_message = "An error occurred. Please try again.";
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Approve Employees - Wall Touch</title>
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
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            min-height: 100vh;
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }
        
        /* Header */
        .page-header {
            background: white;
            border-radius: 20px;
            padding: 25px 30px;
            margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(139, 92, 246, 0.08);
            border: 2px solid rgba(139, 92, 246, 0.1);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        
        .back-btn {
            background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
            color: white;
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            transition: all 0.3s ease;
            box-shadow: 0 5px 15px rgba(139, 92, 246, 0.2);
        }
        
        .back-btn:hover {
            transform: translateX(-3px);
            box-shadow: 0 8px 20px rgba(139, 92, 246, 0.3);
        }
        
        .page-title {
            color: #8b5cf6;
            font-weight: 700;
            font-size: 2.2rem;
            text-align: center;
            flex-grow: 1;
        }
        
        .page-subtitle {
            color: #6b7280;
            font-size: 1rem;
            text-align: center;
            margin-top: 5px;
        }
        
        /* Messages */
        .success-message {
            background: linear-gradient(135deg, #10b981 0%, #86efac 100%);
            color: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 30px;
            animation: slideDown 0.5s ease;
            box-shadow: 0 5px 20px rgba(16, 185, 129, 0.2);
        }
        
        .error-message {
            background: linear-gradient(135deg, #ef4444 0%, #fca5a5 100%);
            color: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 30px;
            animation: slideDown 0.5s ease;
            box-shadow: 0 5px 20px rgba(239, 68, 68, 0.2);
        }
        
        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        /* Employee Cards Container */
        .cards-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(500px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }
        
        @media (max-width: 768px) {
            .cards-container {
                grid-template-columns: 1fr;
            }
        }
        
        /* Employee Card */
        .employee-card {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(139, 92, 246, 0.08);
            border: 2px solid rgba(139, 92, 246, 0.1);
            transition: all 0.3s ease;
            height: 100%;
        }
        
        .employee-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(139, 92, 246, 0.15);
            border-color: rgba(139, 92, 246, 0.2);
        }
        
        .card-header {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.1), rgba(251, 191, 36, 0.1));
            padding: 20px;
            border-bottom: 2px solid rgba(139, 92, 246, 0.1);
        }
        
        .employee-id {
            font-size: 1.1rem;
            font-weight: 700;
            color: #8b5cf6;
            margin-bottom: 5px;
        }
        
        .employee-name {
            font-size: 1.4rem;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 5px;
        }
        
        .status-badge {
            display: inline-block;
            padding: 6px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            color: white;
            margin-top: 5px;
        }
        
        .status-pending {
            background: linear-gradient(135deg, #f59e0b 0%, #fde68a 100%);
        }
        
        .card-body {
            padding: 25px;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 25px;
        }
        
        @media (max-width: 640px) {
            .info-grid {
                grid-template-columns: 1fr;
            }
        }
        
        .info-item {
            display: flex;
            align-items: flex-start;
            gap: 12px;
        }
        
        .info-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.1), rgba(199, 210, 254, 0.1));
            display: flex;
            align-items: center;
            justify-content: center;
            color: #8b5cf6;
            flex-shrink: 0;
        }
        
        .info-content {
            flex-grow: 1;
        }
        
        .info-label {
            font-size: 0.85rem;
            color: #6b7280;
            margin-bottom: 3px;
        }
        
        .info-value {
            font-size: 1rem;
            font-weight: 600;
            color: #1f2937;
            word-break: break-word;
        }
        
        /* Form Inputs */
        .form-input {
            width: 100%;
            padding: 10px 15px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 0.95rem;
            color: #1f2937;
            transition: all 0.3s ease;
            outline: none;
        }
        
        .form-input:focus {
            border-color: #8b5cf6;
            box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.1);
        }
        
        .form-textarea {
            width: 100%;
            padding: 10px 15px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 0.95rem;
            color: #1f2937;
            transition: all 0.3s ease;
            outline: none;
            resize: vertical;
            min-height: 100px;
        }
        
        .form-textarea:focus {
            border-color: #8b5cf6;
            box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.1);
        }
        
        /* Emergency Contact */
        .emergency-section {
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.05), rgba(96, 165, 250, 0.05));
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            border: 1px solid rgba(59, 130, 246, 0.1);
        }
        
        .emergency-title {
            font-size: 1rem;
            font-weight: 600;
            color: #3b82f6;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .emergency-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }
        
        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 15px;
            margin-top: 20px;
        }
        
        .btn {
            padding: 14px 28px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 1rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            flex: 1;
        }
        
        .btn-approve {
            background: linear-gradient(135deg, #10b981 0%, #86efac 100%);
            color: white;
            box-shadow: 0 5px 15px rgba(16, 185, 129, 0.2);
        }
        
        .btn-approve:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(16, 185, 129, 0.3);
        }
        
        .btn-reject {
            background: linear-gradient(135deg, #ef4444 0%, #fca5a5 100%);
            color: white;
            box-shadow: 0 5px 15px rgba(239, 68, 68, 0.2);
        }
        
        .btn-reject:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(239, 68, 68, 0.3);
        }
        
        .btn-update {
            background: linear-gradient(135deg, #8b5cf6 0%, #a78bfa 100%);
            color: white;
            box-shadow: 0 5px 15px rgba(139, 92, 246, 0.2);
        }
        
        .btn-update:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(139, 92, 246, 0.3);
        }
        
        /* Photo Section */
        .photo-section {
            text-align: center;
            margin-bottom: 25px;
        }
        
        .employee-photo {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            border: 4px solid rgba(139, 92, 246, 0.2);
            object-fit: cover;
            margin: 0 auto 15px;
            box-shadow: 0 8px 20px rgba(139, 92, 246, 0.1);
            transition: all 0.3s ease;
        }
        
        .employee-photo:hover {
            transform: scale(1.05);
            border-color: rgba(139, 92, 246, 0.4);
            box-shadow: 0 12px 25px rgba(139, 92, 246, 0.15);
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(139, 92, 246, 0.08);
            border: 2px solid rgba(139, 92, 246, 0.1);
        }
        
        .empty-icon {
            font-size: 4rem;
            color: #c4b5fd;
            margin-bottom: 20px;
        }
        
        .empty-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: #8b5cf6;
            margin-bottom: 10px;
        }
        
        .empty-text {
            color: #6b7280;
            margin-bottom: 30px;
            max-width: 500px;
            margin-left: auto;
            margin-right: auto;
        }
        
        /* Section Headers */
        .section-header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid rgba(139, 92, 246, 0.1);
        }
        
        .section-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.1), rgba(199, 210, 254, 0.1));
            display: flex;
            align-items: center;
            justify-content: center;
            color: #8b5cf6;
            font-size: 1.3rem;
        }
        
        .section-title {
            font-size: 1.8rem;
            font-weight: 700;
            color: #8b5cf6;
        }
        
        .section-count {
            background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 1rem;
            font-weight: 600;
            margin-left: auto;
        }
        
        /* Confirmation Modal */
        .confirmation-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .modal-content {
            background: white;
            border-radius: 20px;
            padding: 30px;
            max-width: 500px;
            width: 100%;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: modalSlide 0.3s ease;
        }
        
        @keyframes modalSlide {
            from {
                opacity: 0;
                transform: translateY(-30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .modal-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: #ef4444;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .modal-text {
            color: #6b7280;
            margin-bottom: 25px;
            line-height: 1.6;
        }
        
        .modal-buttons {
            display: flex;
            gap: 15px;
        }
        
        .modal-btn {
            flex: 1;
            padding: 14px;
            border-radius: 12px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .modal-btn-cancel {
            background: #f3f4f6;
            color: #6b7280;
        }
        
        .modal-btn-cancel:hover {
            background: #e5e7eb;
        }
        
        .modal-btn-confirm {
            background: linear-gradient(135deg, #ef4444 0%, #fca5a5 100%);
            color: white;
        }
        
        .modal-btn-confirm:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(239, 68, 68, 0.3);
        }
        
        /* Toggle buttons for view/edit mode */
        .toggle-buttons {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .toggle-btn {
            padding: 8px 20px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.9rem;
            border: 2px solid #e5e7eb;
            background: white;
            color: #6b7280;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .toggle-btn.active {
            background: linear-gradient(135deg, #8b5cf6 0%, #a78bfa 100%);
            color: white;
            border-color: #8b5cf6;
        }
        
        .toggle-btn:hover:not(.active) {
            border-color: #8b5cf6;
            color: #8b5cf6;
        }
        
        /* View/Edit mode styles */
        .view-mode {
            display: block;
        }
        
        .edit-mode {
            display: none;
        }
        
        .editing .view-mode {
            display: none;
        }
        
        .editing .edit-mode {
            display: block;
        }
        
        /* Edit mode form */
        .edit-form {
            display: none;
        }
        
        .editing .edit-form {
            display: block;
        }
        
        .editing .view-form {
            display: none;
        }
    </style>
</head>
<body>
    <!-- Confirmation Modal -->
    <div class="confirmation-modal" id="confirmationModal">
        <div class="modal-content">
            <h3 class="modal-title">
                <i class="fas fa-exclamation-triangle"></i>
                Confirm Rejection
            </h3>
            <p class="modal-text" id="modalText">
                Are you sure you want to reject this employee? This action will permanently remove them from the system and cannot be undone.
            </p>
            <div class="modal-buttons">
                <button class="modal-btn modal-btn-cancel" onclick="closeModal()">
                    Cancel
                </button>
                <button class="modal-btn modal-btn-confirm" id="confirmRejectBtn">
                    Confirm Rejection
                </button>
            </div>
        </div>
    </div>

    <div class="container">
        <!-- Header -->
       <div class="page-header">
    <a href="dashboard.php" class="back-btn">
        <i class="fas fa-arrow-left"></i>
    </a>

    <div>
        <h1 class="page-title">Employee Approval System</h1>
        <p class="page-subtitle">Review, edit, approve, or reject employee registrations</p>
    </div>

    <!-- Logout -->
    <a href="../max/logout.php"
       title="Logout"
       class="w-12 h-12
              rounded-full
              flex items-center justify-center
              bg-green-500 text-white
              hover:bg-red-600
              hover:shadow-lg
              transition-all duration-300">
        <i class="fas fa-sign-out-alt text-lg"></i>
    </a>
</div>

        
        <!-- Messages -->
        <?php if (isset($success_message)): ?>
            <div class="success-message">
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
        
        <?php if (isset($error_message)): ?>
            <div class="error-message">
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
        
        <!-- Pending Employees Section -->
        <div class="mb-12">
            <div class="section-header">
                <div class="section-icon">
                    <i class="fas fa-user-clock"></i>
                </div>
                <h2 class="section-title">Pending Approvals</h2>
                <span class="section-count"><?php echo count($pending_employees); ?> Employees</span>
            </div>
            
            <?php if (empty($pending_employees)): ?>
                <div class="empty-state">
                    <div class="empty-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <h3 class="empty-title">No Pending Approvals</h3>
                    <p class="empty-text">All employee registrations have been reviewed. Check back later for new registrations.</p>
                    <a href="dashboard.php" class="btn btn-update" style="width: auto;">
                        <i class="fas fa-arrow-left mr-2"></i>
                        Back to Dashboard
                    </a>
                </div>
            <?php else: ?>
                <div class="cards-container">
                    <?php foreach ($pending_employees as $employee): ?>
                    <div class="employee-card" id="employee-<?php echo $employee['id']; ?>">
                        <!-- Update Form -->
                        <form method="POST" class="edit-form">
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="employee_id" value="<?php echo $employee['id']; ?>">
                            
                            <div class="card-header">
                                <div class="employee-id">
                                    <input type="text" name="employee_id_field" value="<?php echo htmlspecialchars($employee['employee_id']); ?>" class="form-input">
                                </div>
                                <div class="employee-name">
                                    <input type="text" name="full_name" value="<?php echo htmlspecialchars($employee['full_name']); ?>" class="form-input">
                                </div>
                                <span class="status-badge status-pending">
                                    <i class="fas fa-clock mr-2"></i>Pending Approval
                                </span>
                            </div>
                            
                            <div class="card-body">
                                <!-- Toggle Buttons -->
                                <div class="toggle-buttons">
                                    <button type="button" class="toggle-btn" onclick="toggleViewMode(<?php echo $employee['id']; ?>)">
                                        <i class="fas fa-eye mr-2"></i>View
                                    </button>
                                    <button type="button" class="toggle-btn active" onclick="toggleEditMode(<?php echo $employee['id']; ?>)">
                                        <i class="fas fa-edit mr-2"></i>Edit
                                    </button>
                                </div>
                                
                                <!-- Employee Photo -->
                                <div class="photo-section">
                                    <?php 
                                    $emp_photo = '../uploads/emp/default_employee.jpg';
                                    if (!empty($employee['photo']) && file_exists('../' . $employee['photo'])) {
                                        $emp_photo = '../' . $employee['photo'];
                                    }
                                    ?>
                                    <img src="<?php echo $emp_photo; ?>" 
                                         alt="<?php echo htmlspecialchars($employee['full_name']); ?>" 
                                         class="employee-photo">
                                    <p class="text-sm text-gray-500">Employee Photo</p>
                                </div>
                                
                                <!-- Basic Information -->
                                <div class="info-grid">
                                    <!-- Email -->
                                    <div class="info-item">
                                        <div class="info-icon">
                                            <i class="fas fa-envelope"></i>
                                        </div>
                                        <div class="info-content">
                                            <div class="info-label">Email Address</div>
                                            <input type="email" name="email" value="<?php echo htmlspecialchars($employee['email']); ?>" class="form-input">
                                        </div>
                                    </div>
                                    
                                    <!-- Phone -->
                                    <div class="info-item">
                                        <div class="info-icon">
                                            <i class="fas fa-phone"></i>
                                        </div>
                                        <div class="info-content">
                                            <div class="info-label">Phone Number</div>
                                            <input type="text" name="phone" value="<?php echo htmlspecialchars($employee['phone']); ?>" class="form-input">
                                        </div>
                                    </div>
                                    
                                    <!-- Registration Date -->
                                    <div class="info-item">
                                        <div class="info-icon">
                                            <i class="fas fa-calendar-alt"></i>
                                        </div>
                                        <div class="info-content">
                                            <div class="info-label">Registration Date</div>
                                            <div class="info-value"><?php echo date('F j, Y', strtotime($employee['registration_date'])); ?></div>
                                        </div>
                                    </div>
                                    
                                    <!-- Account Status -->
                                    <div class="info-item">
                                        <div class="info-icon">
                                            <i class="fas fa-user-tag"></i>
                                        </div>
                                        <div class="info-content">
                                            <div class="info-label">Account Status</div>
                                            <div class="info-value">
                                                <span class="status-badge status-pending">Pending</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Emergency Contact -->
                                <div class="emergency-section">
                                    <h4 class="emergency-title">
                                        <i class="fas fa-ambulance"></i>
                                        Emergency Contact Information
                                    </h4>
                                    <div class="emergency-grid">
                                        <!-- Contact Name -->
                                        <div class="info-item">
                                            <div class="info-icon">
                                                <i class="fas fa-user"></i>
                                            </div>
                                            <div class="info-content">
                                                <div class="info-label">Contact Name</div>
                                                <input type="text" name="emergency_contact_name" value="<?php echo htmlspecialchars($employee['emergency_contact_name']); ?>" class="form-input">
                                            </div>
                                        </div>
                                        
                                        <!-- Contact Number -->
                                        <div class="info-item">
                                            <div class="info-icon">
                                                <i class="fas fa-phone-alt"></i>
                                            </div>
                                            <div class="info-content">
                                                <div class="info-label">Contact Number</div>
                                                <input type="text" name="emergency_contact" value="<?php echo htmlspecialchars($employee['emergency_contact']); ?>" class="form-input">
                                            </div>
                                        </div>
                                        
                                        <!-- Relationship -->
                                        <div class="info-item">
                                            <div class="info-icon">
                                                <i class="fas fa-handshake"></i>
                                            </div>
                                            <div class="info-content">
                                                <div class="info-label">Relationship</div>
                                                <input type="text" name="emergency_relation" value="<?php echo htmlspecialchars($employee['emergency_relation']); ?>" class="form-input">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Admin Notes -->
                                <div class="info-item mb-4">
                                    <div class="info-icon">
                                        <i class="fas fa-sticky-note"></i>
                                    </div>
                                    <div class="info-content">
                                        <div class="info-label">Admin Notes</div>
                                        <textarea name="admin_notes" class="form-textarea"><?php echo htmlspecialchars($employee['admin_notes'] ?? ''); ?></textarea>
                                    </div>
                                </div>
                                
                                <!-- Save Button -->
                                <div class="action-buttons">
                                    <button type="submit" class="btn btn-update">
                                        <i class="fas fa-save mr-2"></i>
                                        Save Changes
                                    </button>
                                    
                                    <button type="button" class="btn" onclick="toggleViewMode(<?php echo $employee['id']; ?>)" style="background: #f3f4f6; color: #6b7280;">
                                        <i class="fas fa-times mr-2"></i>
                                        Cancel
                                    </button>
                                </div>
                            </div>
                        </form>
                        
                        <!-- View Form -->
                        <form method="POST" class="view-form">
                            <input type="hidden" name="action" value="approve">
                            <input type="hidden" name="employee_id" value="<?php echo $employee['id']; ?>">
                            
                            <div class="card-header">
                                <div class="employee-id"><?php echo htmlspecialchars($employee['employee_id']); ?></div>
                                <div class="employee-name"><?php echo htmlspecialchars($employee['full_name']); ?></div>
                                <span class="status-badge status-pending">
                                    <i class="fas fa-clock mr-2"></i>Pending Approval
                                </span>
                            </div>
                            
                            <div class="card-body">
                                <!-- Toggle Buttons -->
                                <div class="toggle-buttons">
                                    <button type="button" class="toggle-btn active" onclick="toggleViewMode(<?php echo $employee['id']; ?>)">
                                        <i class="fas fa-eye mr-2"></i>View
                                    </button>
                                    <button type="button" class="toggle-btn" onclick="toggleEditMode(<?php echo $employee['id']; ?>)">
                                        <i class="fas fa-edit mr-2"></i>Edit
                                    </button>
                                </div>
                                
                                <!-- Employee Photo -->
                                <div class="photo-section">
                                    <?php 
                                    $emp_photo = '../uploads/emp/default_employee.jpg';
                                    if (!empty($employee['photo']) && file_exists('../' . $employee['photo'])) {
                                        $emp_photo = '../' . $employee['photo'];
                                    }
                                    ?>
                                    <img src="<?php echo $emp_photo; ?>" 
                                         alt="<?php echo htmlspecialchars($employee['full_name']); ?>" 
                                         class="employee-photo">
                                    <p class="text-sm text-gray-500">Employee Photo</p>
                                </div>
                                
                                <!-- Basic Information -->
                                <div class="info-grid">
                                    <!-- Email -->
                                    <div class="info-item">
                                        <div class="info-icon">
                                            <i class="fas fa-envelope"></i>
                                        </div>
                                        <div class="info-content">
                                            <div class="info-label">Email Address</div>
                                            <div class="info-value"><?php echo htmlspecialchars($employee['email']); ?></div>
                                        </div>
                                    </div>
                                    
                                    <!-- Phone -->
                                    <div class="info-item">
                                        <div class="info-icon">
                                            <i class="fas fa-phone"></i>
                                        </div>
                                        <div class="info-content">
                                            <div class="info-label">Phone Number</div>
                                            <div class="info-value"><?php echo htmlspecialchars($employee['phone']); ?></div>
                                        </div>
                                    </div>
                                    
                                    <!-- Registration Date -->
                                    <div class="info-item">
                                        <div class="info-icon">
                                            <i class="fas fa-calendar-alt"></i>
                                        </div>
                                        <div class="info-content">
                                            <div class="info-label">Registration Date</div>
                                            <div class="info-value"><?php echo date('F j, Y', strtotime($employee['registration_date'])); ?></div>
                                        </div>
                                    </div>
                                    
                                    <!-- Account Status -->
                                    <div class="info-item">
                                        <div class="info-icon">
                                            <i class="fas fa-user-tag"></i>
                                        </div>
                                        <div class="info-content">
                                            <div class="info-label">Account Status</div>
                                            <div class="info-value">
                                                <span class="status-badge status-pending">Pending</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Emergency Contact -->
                                <div class="emergency-section">
                                    <h4 class="emergency-title">
                                        <i class="fas fa-ambulance"></i>
                                        Emergency Contact Information
                                    </h4>
                                    <div class="emergency-grid">
                                        <!-- Contact Name -->
                                        <div class="info-item">
                                            <div class="info-icon">
                                                <i class="fas fa-user"></i>
                                            </div>
                                            <div class="info-content">
                                                <div class="info-label">Contact Name</div>
                                                <div class="info-value"><?php echo htmlspecialchars($employee['emergency_contact_name']); ?></div>
                                            </div>
                                        </div>
                                        
                                        <!-- Contact Number -->
                                        <div class="info-item">
                                            <div class="info-icon">
                                                <i class="fas fa-phone-alt"></i>
                                            </div>
                                            <div class="info-content">
                                                <div class="info-label">Contact Number</div>
                                                <div class="info-value"><?php echo htmlspecialchars($employee['emergency_contact']); ?></div>
                                            </div>
                                        </div>
                                        
                                        <!-- Relationship -->
                                        <div class="info-item">
                                            <div class="info-icon">
                                                <i class="fas fa-handshake"></i>
                                            </div>
                                            <div class="info-content">
                                                <div class="info-label">Relationship</div>
                                                <div class="info-value"><?php echo htmlspecialchars($employee['emergency_relation']); ?></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Admin Notes -->
                                <div class="info-item mb-4">
                                    <div class="info-icon">
                                        <i class="fas fa-sticky-note"></i>
                                    </div>
                                    <div class="info-content">
                                        <div class="info-label">Admin Notes</div>
                                        <div class="info-value text-gray-700"><?php echo !empty($employee['admin_notes']) ? htmlspecialchars($employee['admin_notes']) : 'No notes added'; ?></div>
                                    </div>
                                </div>
                                
                                <!-- Approve/Reject Buttons -->
                                <div class="action-buttons">
                                    <button type="submit" class="btn btn-approve">
                                        <i class="fas fa-check mr-2"></i>
                                        Approve
                                    </button>
                                    
                                    <button type="button" class="btn btn-reject" onclick="showRejectModal(<?php echo $employee['id']; ?>, '<?php echo htmlspecialchars($employee['full_name']); ?>')">
                                        <i class="fas fa-times mr-2"></i>
                                        Reject
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        let currentEmployeeId = null;
        let currentEmployeeName = null;
        
        // Toggle to view mode
        function toggleViewMode(employeeId) {
            const card = document.getElementById(`employee-${employeeId}`);
            const editForm = card.querySelector('.edit-form');
            const viewForm = card.querySelector('.view-form');
            const viewBtn = viewForm.querySelector('.toggle-buttons button:nth-child(1)');
            const editBtn = viewForm.querySelector('.toggle-buttons button:nth-child(2)');
            
            editForm.style.display = 'none';
            viewForm.style.display = 'block';
            card.classList.remove('editing');
            
            viewBtn.classList.add('active');
            editBtn.classList.remove('active');
        }
        
        // Toggle to edit mode
        function toggleEditMode(employeeId) {
            const card = document.getElementById(`employee-${employeeId}`);
            const editForm = card.querySelector('.edit-form');
            const viewForm = card.querySelector('.view-form');
            const viewBtn = editForm.querySelector('.toggle-buttons button:nth-child(1)');
            const editBtn = editForm.querySelector('.toggle-buttons button:nth-child(2)');
            
            viewForm.style.display = 'none';
            editForm.style.display = 'block';
            card.classList.add('editing');
            
            viewBtn.classList.remove('active');
            editBtn.classList.add('active');
        }
        
        // Show reject confirmation modal
        function showRejectModal(id, name) {
            currentEmployeeId = id;
            currentEmployeeName = name;
            
            const modal = document.getElementById('confirmationModal');
            const modalText = document.getElementById('modalText');
            
            modalText.innerHTML = `
                Are you sure you want to reject <strong>${name}</strong>?<br><br>
                This action will:<br>
                • Permanently remove them from the system<br>
                • Delete all their information<br>
                • Cannot be undone<br><br>
                Please confirm this action.
            `;
            
            modal.style.display = 'flex';
        }
        
        // Close modal
        function closeModal() {
            const modal = document.getElementById('confirmationModal');
            modal.style.display = 'none';
            currentEmployeeId = null;
            currentEmployeeName = null;
        }
        
        // Confirm rejection
        document.getElementById('confirmRejectBtn').addEventListener('click', function() {
            if (currentEmployeeId) {
                // Create a form to submit
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = 'ap-re.php';
                
                const actionInput = document.createElement('input');
                actionInput.type = 'hidden';
                actionInput.name = 'action';
                actionInput.value = 'reject';
                
                const idInput = document.createElement('input');
                idInput.type = 'hidden';
                idInput.name = 'employee_id';
                idInput.value = currentEmployeeId;
                
                form.appendChild(actionInput);
                form.appendChild(idInput);
                document.body.appendChild(form);
                form.submit();
            }
        });
        
        // Close modal when clicking outside
        document.getElementById('confirmationModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
        
        // Close modal with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
            }
        });
        
        // Add ripple effect to buttons
        document.querySelectorAll('.btn, .toggle-btn').forEach(button => {
            button.addEventListener('click', function(e) {
                const ripple = document.createElement('span');
                const rect = this.getBoundingClientRect();
                const size = Math.max(rect.width, rect.height);
                const x = e.clientX - rect.left - size / 2;
                const y = e.clientY - rect.top - size / 2;
                
                ripple.style.cssText = `
                    position: absolute;
                    border-radius: 50%;
                    background: rgba(255, 255, 255, 0.3);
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
        
        // Add CSS for ripple animation
        const style = document.createElement('style');
        style.textContent = `
            @keyframes ripple {
                to {
                    transform: scale(4);
                    opacity: 0;
                }
            }
        `;
        document.head.appendChild(style);
        
        // Initialize all cards to view mode
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.employee-card').forEach(card => {
                const editForm = card.querySelector('.edit-form');
                const viewForm = card.querySelector('.view-form');
                editForm.style.display = 'none';
                viewForm.style.display = 'block';
            });
        });
    </script>
</body>
</html>