<?php
require_once '../connection.php';

// Fetch all employees
$employees = [];
$admins = [];

try {
    // Fetch employees
    $employee_query = "SELECT * FROM employees ORDER BY id DESC";
    $employee_result = $conn->query($employee_query);
    
    if ($employee_result) {
        while ($row = $employee_result->fetch_assoc()) {
            $employees[] = $row;
        }
        $employee_result->free();
    }

    // Fetch admins
    $admin_query = "SELECT * FROM admins ORDER BY id DESC";
    $admin_result = $conn->query($admin_query);
    
    if ($admin_result) {
        while ($row = $admin_result->fetch_assoc()) {
            $admins[] = $row;
        }
        $admin_result->free();
    }
    
    // Return data as JSON (optional, if you want to use it via AJAX)
    // header('Content-Type: application/json');
    // echo json_encode(['employees' => $employees, 'admins' => $admins]);

} catch (Exception $e) {
    // Handle error silently or log it
    error_log("Fetch user error: " . $e->getMessage());
}

// Close connection
$conn->close();

// Now $employees and $admins arrays contain all user data
// You can use these arrays as needed in your application
?>