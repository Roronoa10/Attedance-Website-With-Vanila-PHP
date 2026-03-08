<?php
session_start();

// Check if QR admin is logged in
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin' || !isset($_SESSION['admin_type']) || $_SESSION['admin_type'] !== 'qr_admin') {
    header('Location: ../index.php');
    exit();
}

// Include connection
require_once '../connection.php';

// Get local server URL dynamically
function getBaseUrl() {
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
    $host = $_SERVER['HTTP_HOST'];
    // Since generate_qr.php is in /Dashboard/, strip the filename
    $path = dirname($_SERVER['SCRIPT_NAME']); // e.g., /wall-touch/Dashboard
    return $protocol . "://" . $host . $path;
}

$base_url = getBaseUrl();

// In Admin/qr_display.php, update the generateQRCodeData function:
function generateQRCodeData($base_url) {
    $timestamp = time();
    $random = bin2hex(random_bytes(4));
    $qr_id = "ATT-" . date('Ymd-His', $timestamp) . "-" . $random;
    
    // ✅ FIX: Use /scan_qr.php directly (not /max/scan_qr.php)
    $api_endpoint = "/scan_qr.php"; // ← relative to Dashboard/
    $qr_data = $base_url . $api_endpoint . "?qr_code=" . $qr_id;
    
    // Store code in database for verification
    global $conn;
    $sql = "INSERT INTO qr_codes (qr_code, generated_at, status) VALUES (?, NOW(), 'active')";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $qr_id);
    $stmt->execute();
    $stmt->close();
    
    // Clean old QR codes
    $clean_sql = "DELETE FROM qr_codes WHERE generated_at < NOW() - INTERVAL 5 MINUTE";
    $conn->query($clean_sql);
    
    return $qr_data;
}

// Generate QR code data with URL
$qr_data = generateQRCodeData($base_url);

// Use Google Charts API to generate QR code
$qr_url = "https://chart.googleapis.com/chart?chs=500x500&cht=qr&chl=" . urlencode($qr_data) . "&choe=UTF-8&chld=L|1&margin=0";

// Set auto-refresh meta tag
$refresh_interval = 20; // seconds
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="refresh" content="<?php echo $refresh_interval; ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>QR Attendance - Wall Touch</title>
    <style>
        /* Your existing CSS remains the same */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        html, body {
            height: 100%;
            width: 100%;
            overflow: hidden;
        }
        
        body {
            background: #111827;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            font-family: 'Segoe UI', system-ui, sans-serif;
            padding: 10px;
        }
        
        .container {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 100%;
            max-width: 100%;
            max-height: 100%;
        }
        
        .qr-container {
            position: relative;
            margin: 0 auto;
            width: 90vmin;
            height: 90vmin;
            max-width: 500px;
            max-height: 500px;
        }
        
        .qr-code {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: 10px;
            background: white;
            padding: 10px;
            box-shadow: 0 0 40px rgba(139, 92, 246, 0.3);
            border: 4px solid #8b5cf6;
        }
        
        .scan-message {
            color: white;
            text-align: center;
            margin-top: 20px;
            font-size: clamp(18px, 4vw, 28px);
            font-weight: 600;
            text-shadow: 0 2px 10px rgba(0, 0, 0, 0.5);
            padding: 0 10px;
        }
        
        .scan-message i {
            color: #10b981;
            margin-right: 10px;
        }
        
        .timer {
            position: absolute;
            top: 15px;
            right: 15px;
            background: rgba(0, 0, 0, 0.7);
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
            font-size: clamp(14px, 3vw, 18px);
            font-weight: 600;
            display: flex;
            align-items: center;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
            z-index: 10;
        }
        
        .timer i {
            color: #8b5cf6;
            margin-right: 8px;
        }
        
        .countdown {
            color: #10b981;
            font-weight: 700;
            margin-left: 5px;
            min-width: 25px;
            text-align: center;
        }
        
        .current-time {
            position: absolute;
            top: 15px;
            left: 15px;
            background: rgba(0, 0, 0, 0.7);
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
            font-size: clamp(14px, 3vw, 18px);
            font-weight: 600;
            display: flex;
            align-items: center;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
            z-index: 10;
        }
        
        .current-time i {
            color: #f59e0b;
            margin-right: 8px;
        }
        
        .qr-container::before {
            content: '';
            position: absolute;
            top: -10px;
            left: -10px;
            right: -10px;
            bottom: -10px;
            background: linear-gradient(45deg, #8b5cf6, #10b981, #8b5cf6);
            border-radius: 15px;
            z-index: -1;
            opacity: 0.5;
            filter: blur(20px);
            animation: glow 3s infinite alternate;
        }
        
        @keyframes glow {
            0% { opacity: 0.3; }
            100% { opacity: 0.7; }
        }
        
        .refresh-indicator {
            position: absolute;
            bottom: 15px;
            right: 15px;
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-top: 2px solid #10b981;
            border-radius: 50%;
            animation: spin 2s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        @keyframes flash {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.7; }
        }
        
        @media (max-width: 768px) {
            .qr-container {
                width: 85vmin;
                height: 85vmin;
            }
            
            .timer, .current-time {
                padding: 6px 12px;
                font-size: 14px;
            }
        }
        
        @media (max-width: 480px) {
            .qr-container {
                width: 80vmin;
                height: 80vmin;
            }
            
            .scan-message {
                font-size: 20px;
                margin-top: 15px;
            }
        }
        
        @media (orientation: landscape) and (max-height: 500px) {
            .container {
                flex-direction: row;
                gap: 20px;
            }
            
            .qr-container {
                width: 70vmin;
                height: 70vmin;
            }
            
            .scan-message {
                margin-top: 0;
                font-size: 22px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Timer -->
        <div class="timer">
            <i class="fas fa-sync-alt"></i>
            Refresh: <span class="countdown" id="countdown"><?php echo $refresh_interval; ?></span>s
        </div>
        
        <!-- Current Time -->
        <div class="current-time">
            <i class="fas fa-clock"></i>
            <span id="currentTime"><?php echo date('h:i:s A'); ?></span>
        </div>
        
        <!-- QR Code -->
        <div class="qr-container">
            <img src="<?php echo $qr_url; ?>" 
                 alt="Attendance QR Code" 
                 class="qr-code" 
                 id="qrImage"
                 onerror="this.onerror=null; this.src='https://chart.googleapis.com/chart?chs=500x500&cht=qr&chl=<?php echo urlencode($base_url . "/api/scan_qr.php?qr_code=ATT-EMERGENCY-" . time()); ?>&choe=UTF-8&margin=0';">
            <div class="refresh-indicator"></div>
        </div>
        
        <!-- Scan Message -->
        <div class="scan-message">
            <i class="fas fa-qrcode"></i>
            Scan this QR code to mark attendance
        </div>
    </div>

<a href="../max/logout.php"
               title="Logout"
               class="w-10 h-10 sm:w-11 sm:h-11
                      rounded-full flex items-center justify-center
                      bg-green-500 text-red-600
                      border border-red-200
                      hover:bg-red-600 hover:text-white
                      hover:shadow-lg
                      transition-all duration-300">
                <i class="fas fa-sign-out-alt"></i>
            </a>
    
    <!-- Font Awesome for icons -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>
    <script src="n.js"></script>
    
    <script>
        // Countdown timer
        let timeLeft = <?php echo $refresh_interval; ?>;
        const countdownElement = document.getElementById('countdown');
        const qrImage = document.getElementById('qrImage');
        
        const countdown = setInterval(() => {
            timeLeft--;
            countdownElement.textContent = timeLeft;
            
            // Visual feedback when counting down
            if (timeLeft <= 10) {
                countdownElement.style.color = '#ef4444';
                countdownElement.style.animation = 'flash 0.5s infinite';
            }
            
            if (timeLeft <= 5) {
                qrImage.style.animation = 'flash 0.5s infinite';
            }
            
            if (timeLeft <= 0) {
                clearInterval(countdown);
                // The page will auto-refresh via meta tag
            }
        }, 1000);
        
        // Update current time
        function updateCurrentTime() {
            const now = new Date();
            const timeString = now.toLocaleTimeString('en-US', { 
                hour: '2-digit', 
                minute: '2-digit',
                second: '2-digit',
                hour12: true 
            });
            document.getElementById('currentTime').textContent = timeString;
        }
        
        setInterval(updateCurrentTime, 1000);
        
        // QR code error handling with retry
        qrImage.addEventListener('error', function() {
            console.log('QR code failed to load, retrying...');
            // Retry with different service
            const qrData = "<?php echo $qr_data; ?>";
            this.src = 'https://api.qrserver.com/v1/create-qr-code/?size=500x500&data=' + 
                      encodeURIComponent(qrData) + '&margin=0';
        });
        
        // Prevent zoom on double-tap (mobile)
        document.addEventListener('touchstart', function(event) {
            if (event.touches.length > 1) {
                event.preventDefault();
            }
        }, { passive: false });
        
        // Prevent context menu
        document.addEventListener('contextmenu', function(event) {
            event.preventDefault();
        });
        
        // Adjust QR code size based on screen
        function adjustQRSize() {
            const container = document.querySelector('.qr-container');
            const vh = window.innerHeight;
            const vw = window.innerWidth;
            
            // Use the smaller dimension (portrait or landscape)
            const minDimension = Math.min(vh, vw);
            
            if (minDimension < 500) {
                // For smaller screens
                container.style.width = (minDimension * 0.85) + 'px';
                container.style.height = (minDimension * 0.85) + 'px';
            } else {
                // For larger screens
                container.style.width = '500px';
                container.style.height = '500px';
            }
        }
        
        // Initial adjustment
        adjustQRSize();
        
        // Adjust on resize
        window.addEventListener('resize', adjustQRSize);
        window.addEventListener('orientationchange', adjustQRSize);
        
        // Prevent scrolling
        document.body.addEventListener('touchmove', function(e) {
            if (e.scale !== 1) {
                e.preventDefault();
            }
        }, { passive: false });
    </script>
</body>
</html>