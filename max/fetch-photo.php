<?php
session_start();
require_once 'connection.php';

// Fetch all user photos
$user_photos = [];

try {
    // Fetch employees with photos
    $employee_query = "SELECT id, employee_id, full_name, email, photo, registration_date, status FROM employees WHERE photo IS NOT NULL AND photo != '' ORDER BY id DESC";
    $employee_result = $conn->query($employee_query);
    
    if ($employee_result) {
        while ($row = $employee_result->fetch_assoc()) {
            $row['user_type'] = 'employee';
            $user_photos[] = $row;
        }
        $employee_result->free();
    }

    // Fetch admins with photos (if you add photo field to admins table)
    // $admin_query = "SELECT id, username, email, photo, created_at FROM admins WHERE photo IS NOT NULL AND photo != '' ORDER BY id DESC";
    // $admin_result = $conn->query($admin_query);
    
    // if ($admin_result) {
    //     while ($row = $admin_result->fetch_assoc()) {
    //         $row['user_type'] = 'admin';
    //         $user_photos[] = $row;
    //     }
    //     $admin_result->free();
    // }

    // If you don't have photos in admins table, fetch admins without photos
    $admin_query = "SELECT id, username, email, created_at FROM admins ORDER BY id DESC";
    $admin_result = $conn->query($admin_query);
    
    if ($admin_result) {
        while ($row = $admin_result->fetch_assoc()) {
            $row['user_type'] = 'admin';
            $row['photo'] = null; // No photo field in current admins table
            $row['full_name'] = $row['username'];
            $user_photos[] = $row;
        }
        $admin_result->free();
    }
    
} catch (Exception $e) {
    // Handle error silently or log it
    error_log("Fetch photo error: " . $e->getMessage());
}

// Function to get user photo by ID
function getUserPhoto($user_id, $user_type = 'employee') {
    global $conn;
    
    if ($user_type == 'employee') {
        $query = "SELECT photo, full_name FROM employees WHERE id = ?";
    } else {
        $query = "SELECT username as full_name FROM admins WHERE id = ?";
    }
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        
        if ($user_type == 'employee' && !empty($user['photo'])) {
            return [
                'photo' => $user['photo'],
                'name' => $user['full_name'],
                'has_photo' => true
            ];
        } else {
            return [
                'photo' => null,
                'name' => $user['full_name'],
                'has_photo' => false
            ];
        }
    }
    
    return [
        'photo' => null,
        'name' => 'Unknown User',
        'has_photo' => false
    ];
}

// Function to get photo URL (with default fallback)
function getPhotoUrl($photo_path, $size = 'medium') {
    if (!empty($photo_path) && file_exists($photo_path)) {
        return $photo_path;
    }
    
    // Default photo based on size
    $defaults = [
        'small' => 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#8B5CF6"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>'),
        'medium' => 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#8B5CF6"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>'),
        'large' => 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#8B5CF6"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>')
    ];
    
    return $defaults[$size] ?? $defaults['medium'];
}

// Function to display user photo
function displayUserPhoto($user_id, $user_type = 'employee', $size = 'medium', $classes = '') {
    $user_info = getUserPhoto($user_id, $user_type);
    
    $size_classes = [
        'small' => 'w-8 h-8',
        'medium' => 'w-12 h-12',
        'large' => 'w-24 h-24'
    ];
    
    $size_class = $size_classes[$size] ?? $size_classes['medium'];
    
    if ($user_info['has_photo']) {
        return '<img src="' . htmlspecialchars($user_info['photo']) . '" 
                alt="' . htmlspecialchars($user_info['name']) . '" 
                class="' . $size_class . ' rounded-full object-cover ' . $classes . '"
                title="' . htmlspecialchars($user_info['name']) . '">';
    } else {
        // Generate initials from name
        $initials = '';
        $name_parts = explode(' ', $user_info['name']);
        if (count($name_parts) >= 2) {
            $initials = strtoupper(substr($name_parts[0], 0, 1) . substr($name_parts[1], 0, 1));
        } else {
            $initials = strtoupper(substr($user_info['name'], 0, 2));
        }
        
        return '<div class="' . $size_class . ' rounded-full bg-gradient-to-br from-purple-500 to-purple-600 flex items-center justify-center text-white font-semibold ' . $classes . '"
                title="' . htmlspecialchars($user_info['name']) . '">' . $initials . '</div>';
    }
}

// Note: Don't close connection here if you want to use it elsewhere in the same request
?>