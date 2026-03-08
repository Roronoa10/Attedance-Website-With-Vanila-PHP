





<?php
// Set timezone for Bangladesh
date_default_timezone_set('Asia/Dhaka');

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Include database connection
require_once '../connection.php';

// Also set MySQL timezone
$conn->query("SET time_zone = '+06:00'");



































// Function to send JSON response
function sendResponse($success, $message, $data = []) {
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);
    exit();
}

// Handle GET request (for testing)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_GET['qr_code'])) {
        $qr_code = $_GET['qr_code'];
        
        // Check if QR code exists and is active
        $stmt = $conn->prepare("SELECT * FROM qr_codes WHERE qr_code = ? AND status = 'active'");
        $stmt->bind_param("s", $qr_code);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            sendResponse(false, 'Invalid or expired QR code. Please scan a fresh QR code.');
        }
        
        sendResponse(true, 'QR code is valid. Please send employee ID via POST request.');
    } else {
        sendResponse(false, 'No QR code provided.');
    }
}

// Handle POST request (for actual scanning from mobile app)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    // Check if all required data is present
    if (!isset($input['qr_code']) || !isset($input['employee_id'])) {
        sendResponse(false, 'Missing required data. Please provide QR code and employee ID.');
    }
    
    $qr_code = $input['qr_code'];
    $employee_id = $input['employee_id'];
    
    // 1. Verify QR code exists and is active
    $stmt = $conn->prepare("SELECT * FROM qr_codes WHERE qr_code = ? AND status = 'active'");
    $stmt->bind_param("s", $qr_code);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        sendResponse(false, 'Invalid or expired QR code. Please scan a fresh QR code.');
    }
    
    // 2. Check if employee exists and is active
    $stmt = $conn->prepare("SELECT * FROM employees WHERE employee_id = ? AND status = 'active'");
    $stmt->bind_param("s", $employee_id);
    $stmt->execute();
    $employee = $stmt->get_result()->fetch_assoc();
    
    if (!$employee) {
        sendResponse(false, 'Employee not found or inactive.');
    }
    
    // 3. Check if already marked attendance today
    $today = date('Y-m-d');
    $stmt = $conn->prepare("SELECT * FROM attendance WHERE employee_id = ? AND attendance_date = ?");
    $stmt->bind_param("ss", $employee_id, $today);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    
    if ($existing) {
        sendResponse(false, 'Attendance already marked for today.');
    }
    
    // 4. Mark attendance
    $current_time = date('H:i:s');
    
    $stmt = $conn->prepare("INSERT INTO attendance (employee_id, user_id, attendance_date, attendance_time, attendance_type, status, qr_code) VALUES (?, ?, ?, ?, 'auto', 'present', ?)");
    $stmt->bind_param("sisss", $employee_id, $employee['id'], $today, $current_time, $qr_code);
    
    if ($stmt->execute()) {
        // 5. Update QR code status
        $update = $conn->prepare("UPDATE qr_codes SET status = 'used', used_at = NOW(), used_by = ? WHERE qr_code = ?");
        $update->bind_param("ss", $employee_id, $qr_code);
        $update->execute();
        
        sendResponse(true, 'Attendance marked successfully!', [
            'employee_name' => $employee['full_name'],
            'employee_id' => $employee_id,
            'date' => $today,
            'time' => $current_time,
            'qr_code' => $qr_code
        ]);
    } else {
        sendResponse(false, 'Failed to mark attendance. Please try again.');
    }
}

// If no valid method
sendResponse(false, 'Invalid request method.');
?>