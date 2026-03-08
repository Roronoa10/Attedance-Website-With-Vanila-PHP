<?php
// No session or database needed for this test
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QR Scanner Test</title>
    <!-- Load Tailwind & Font Awesome -->
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Load your n.js -->
    <script src="Dashboard/n.js"></script>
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
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .test-card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(139, 92, 246, 0.1);
            padding: 24px;
            max-width: 500px;
            width: 100%;
            text-align: center;
        }
        .btn-primary {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            color: white;
            font-weight: 600;
            padding: 12px 24px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
        }
        .btn-primary:hover {
            transform: scale(1.05);
        }
        .result-box {
            margin-top: 20px;
            padding: 15px;
            border-radius: 8px;
            background: #f8fafc;
            border: 1px solid #e5e7eb;
            text-align: left;
            font-family: monospace;
            word-break: break-all;
        }
        /* QR Modal Design (Your Preferred Style) */
        .qr-modal {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.8);
            z-index: 1100;
            display: none;
            align-items: center;
            justify-content: center;
        }
        .qr-modal.active {
            display: flex;
        }
        .qr-modal-content {
            background: white;
            border-radius: 16px;
            width: 90%;
            max-width: 500px;
            padding: 24px;
            position: relative;
            animation: modalSlideIn 0.3s ease-out;
        }
        @keyframes modalSlideIn {
            from {
                transform: translateY(-50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        .qr-scanner-container {
            width: 100%;
            height: 300px;
            background: #000;
            border-radius: 12px;
            overflow: hidden;
            position: relative;
            margin-bottom: 20px;
        }
        #qr-video {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .qr-overlay {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 220px;
            height: 220px;
            border: 3px solid #8B5CF6;
            border-radius: 12px;
            box-shadow: 0 0 0 2000px rgba(0, 0, 0, 0.6);
            pointer-events: none;
        }
        /* Corner markers — your preferred design */
        .qr-overlay .corner {
            position: absolute;
            width: 24px;
            height: 24px;
        }
        .qr-overlay .corner.tl { top: -3px; left: -3px; }
        .qr-overlay .corner.tr { top: -3px; right: -3px; }
        .qr-overlay .corner.bl { bottom: -3px; left: -3px; }
        .qr-overlay .corner.br { bottom: -3px; right: -3px; }
        .qr-overlay .corner::before,
        .qr-overlay .corner::after {
            content: ''; position: absolute;
            background: #10B981;
        }
        .qr-overlay .corner.tl::before { top: 0; left: 0; width: 100%; height: 4px; }
        .qr-overlay .corner.tl::after { top: 0; left: 0; width: 4px; height: 100%; }
        .qr-overlay .corner.tr::before { top: 0; right: 0; width: 100%; height: 4px; }
        .qr-overlay .corner.tr::after { top: 0; right: 0; width: 4px; height: 100%; }
        .qr-overlay .corner.bl::before { bottom: 0; left: 0; width: 100%; height: 4px; }
        .qr-overlay .corner.bl::after { bottom: 0; left: 0; width: 4px; height: 100%; }
        .qr-overlay .corner.br::before { bottom: 0; right: 0; width: 100%; height: 4px; }
        .qr-overlay .corner.br::after { bottom: 0; right: 0; width: 4px; height: 100%; }
        /* Button Styles */
        .start-scanner-btn {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            color: white;
            font-weight: 600;
            padding: 12px 24px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
        }
        .start-scanner-btn:hover {
            transform: scale(1.05);
        }
        .close-btn {
            background: #ef4444;
            color: white;
            padding: 8px 16px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
        }
        .close-btn:hover {
            background: #dc2626;
        }
        /* Status Messages */
        .status-message {
            margin-top: 10px;
            padding: 10px;
            border-radius: 8px;
            font-weight: 600;
        }
        .status-success {
            background: #d1fae5;
            color: #059669;
        }
        .status-error {
            background: #fee2e2;
            color: #dc2626;
        }
        /* File Upload Fallback */
        .upload-fallback {
            margin-top: 20px;
            padding: 15px;
            border: 2px dashed #8b5cf6;
            border-radius: 8px;
            background: #f3f4f6;
            cursor: pointer;
        }
        .upload-fallback:hover {
            background: #e5e7eb;
        }
    </style>
</head>
<body>
    <div class="test-card">
        <h1 class="text-xl font-bold mb-4">QR Scanner Test</h1>
        <p class="mb-6 text-gray-600">Click below to open the QR scanner. Point your camera at any QR code.</p>

        <button onclick="openQRScanner()" class="btn-primary">
            <i class="fas fa-qrcode mr-2"></i> Open QR Scanner
        </button>

        <div id="scanResult" class="result-box mt-4 hidden">
            <strong>Scanned Result:</strong><br>
            <span id="qrData"></span>
        </div>
    </div>

    <!-- QR Scanner Modal -->
    <div class="qr-modal" id="qrModal">
        <div class="qr-modal-content">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-xl font-bold text-gray-800">Scan QR Code for Attendance</h3>
                <button id="closeQR" class="close-btn">
                    <i class="fas fa-times mr-2"></i> Close
                </button>
            </div>
            <div class="qr-scanner-container">
                <video id="qr-video" playsinline></video>
                <div class="qr-overlay">
                    <div class="corner tl"></div>
                    <div class="corner tr"></div>
                    <div class="corner bl"></div>
                    <div class="corner br"></div>
                </div>
            </div>
            <div class="text-center mb-6">
                <p class="text-gray-600 mb-2">Align the QR code inside the frame</p>
                <div id="qr-result" class="text-sm font-medium hidden">
                    <p class="text-green-600" id="qr-success"></p>
                    <p class="text-red-600" id="qr-error"></p>
                </div>
            </div>
            <div class="flex flex-col sm:flex-row justify-center gap-4">
                <button id="startScannerBtn" class="start-scanner-btn">
                    <i class="fas fa-video mr-2"></i> Start Scanner
                </button>
                <button id="cancelQR" class="close-btn">
                    Cancel
                </button>
            </div>
            <!-- File Upload Fallback -->
            <div id="fileUploadFallback" class="upload-fallback mt-4 hidden">
                <i class="fas fa-upload mr-2"></i> Or upload an image
                <input type="file" id="fileInput" accept="image/*" style="display:none;">
            </div>
        </div>
    </div>

    <script>
        // Initialize employee ID for n.js (set to dummy value for testing)
        window.currentEmployeeId = "TEST_EMPLOYEE_001";

        // Override n.js's auto-submit to show raw result
        const originalAutoSubmit = window.autoSubmitAttendance;
        window.autoSubmitAttendance = function(qrData) {
            console.log('✅ QR Code Detected:', qrData);
            document.getElementById('qrData').textContent = qrData;
            document.getElementById('scanResult').classList.remove('hidden');
            document.getElementById('qr-success').textContent = "✅ QR Code Scanned!";
            document.getElementById('qr-result').classList.remove('hidden');
            // Close modal after 3 seconds
            setTimeout(() => {
                closeScanner();
            }, 3000);
        };

        // Function to open scanner
        function openQRScanner() {
            document.getElementById('qrModal').classList.add('active');
            document.body.style.overflow = 'hidden';
            // Show file upload option if camera fails
            setTimeout(() => {
                if (!document.getElementById('qr-video').srcObject) {
                    document.getElementById('fileUploadFallback').classList.remove('hidden');
                }
            }, 3000);
        }

        // Function to close scanner
        function closeScanner() {
            document.getElementById('qrModal').classList.remove('active');
            document.body.style.overflow = 'auto';
            // Stop camera if active
            const video = document.getElementById('qr-video');
            if (video && video.srcObject) {
                video.srcObject.getTracks().forEach(track => track.stop());
            }
            // Hide result
            document.getElementById('qr-result').classList.add('hidden');
            document.getElementById('fileUploadFallback').classList.add('hidden');
        }

        // Start scanner button click
        document.getElementById('startScannerBtn').addEventListener('click', function() {
            const video = document.getElementById('qr-video');
            const canvasElement = document.createElement('canvas');
            const canvas = canvasElement.getContext('2d');

            navigator.mediaDevices.getUserMedia({ video: { facingMode: "environment" } })
                .then(function(stream) {
                    video.srcObject = stream;
                    video.play();

                    let scanning = true;

                    function tick() {
                        if (video.readyState === video.HAVE_ENOUGH_DATA && scanning) {
                            canvasElement.height = video.videoHeight;
                            canvasElement.width = video.videoWidth;
                            canvas.drawImage(video, 0, 0, canvasElement.width, canvasElement.height);
                            const imageData = canvas.getImageData(0, 0, canvasElement.width, canvasElement.height);
                            const code = jsQR(imageData.data, imageData.width, imageData.height, {
                                inversionAttempts: "attemptBoth",
                            });

                            if (code) {
                                scanning = false;
                                stream.getTracks().forEach(track => track.stop());
                                autoSubmitAttendance(code.data);
                            }
                        }
                        if (scanning) {
                            requestAnimationFrame(tick);
                        }
                    }

                    tick();
                })
                .catch(function(err) {
                    console.error("Error accessing camera: ", err);
                    document.getElementById('qr-error').textContent = "Cannot access camera. Please check permissions.";
                    document.getElementById('qr-result').classList.remove('hidden');
                    document.getElementById('fileUploadFallback').classList.remove('hidden');
                });
        });

        // Close button
        document.getElementById('closeQR').addEventListener('click', closeScanner);
        document.getElementById('cancelQR').addEventListener('click', closeScanner);

        // File upload
        document.getElementById('fileUploadFallback').addEventListener('click', function() {
            document.getElementById('fileInput').click();
        });

        document.getElementById('fileInput').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (!file) return;

            const reader = new FileReader();
            reader.onload = async function() {
                const img = new Image();
                img.onload = () => {
                    const canvas = document.createElement('canvas');
                    const ctx = canvas.getContext('2d');
                    canvas.width = img.width;
                    canvas.height = img.height;
                    ctx.drawImage(img, 0, 0);
                    const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
                    const code = jsQR(imageData.data, imageData.width, imageData.height);
                    if (code && code.data) {
                        autoSubmitAttendance(code.data);
                    } else {
                        document.getElementById('qr-error').textContent = "No QR code found in image";
                        document.getElementById('qr-result').classList.remove('hidden');
                    }
                };
                img.src = this.result;
            };
            reader.readAsDataURL(file);
        });
    </script>
</body>
</html>