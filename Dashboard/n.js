// ✅ PRELOAD jsQR — do this BEFORE any scanning logic
if (typeof jsQR === 'undefined') {
    const script = document.createElement('script');
    script.src = 'https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.min.js';
    script.onload = () => {
        console.log('✅ jsQR loaded successfully.');
    };
    script.onerror = () => {
        console.error('❌ Failed to load jsQR library.');
        alert("Scanner failed to initialize. Please check your internet connection.");
    };
    document.head.appendChild(script);
}

// Function to get correct base URL for API calls — /wall-touch/Dashboard/
function getBaseURL() {
    const url = new URL(window.location.href);
    return url.origin + url.pathname.replace(/\/[^\/]+$/, ''); // → /wall-touch/Dashboard
}

// ✅ Universal QR Scanner with CORRECT paths for your structure
async function startCameraQRScan() {
    // Check if jsQR is available (now preloaded, but double-check)
    if (typeof jsQR === 'undefined') {
        alert("❌ Scanner not ready. Please refresh the page.");
        return;
    }

    const qrModal = document.getElementById('qrModal');
    if (!qrModal) {
        console.error('❌ QR modal not found');
        return;
    }

    // Show your existing styled modal
    qrModal.classList.add('active');
    document.body.style.overflow = 'hidden';

    // Start scanning into your existing #qr-video
    startCameraScanning();
}

async function startCameraScanning() {
    let stream = null;
    let scanning = true;

    try {
        const video = document.getElementById('qr-video');
        if (!video) {
            throw new Error('Video element #qr-video not found');
        }

        // ✅ Critical for iOS: Add playsinline and muted
        video.setAttribute('playsinline', '');
        video.setAttribute('autoplay', '');
        video.setAttribute('muted', '');
        video.setAttribute('disablePictureInPicture', '');
        video.style.display = 'block';

        // ✅ Camera constraints — fallback to front camera if back fails
        let constraints = { 
            video: { 
                facingMode: 'environment', 
                width: { ideal: 640 }, 
                height: { ideal: 480 } 
            } 
        };

        // Try environment first, then user (for tablets/iPads)
        try {
            stream = await navigator.mediaDevices.getUserMedia(constraints);
        } catch (e1) {
            console.warn('Back camera failed, trying front:', e1);
            constraints.video.facingMode = 'user';
            stream = await navigator.mediaDevices.getUserMedia(constraints);
        }

        video.srcObject = stream;

        // Wait for video to be ready
        await new Promise((resolve) => {
            const timeout = setTimeout(resolve, 2000);
            video.onloadedmetadata = () => {
                clearTimeout(timeout);
                video.play().catch(e => console.warn('Video play failed:', e));
                resolve();
            };
        });

        // ✅ Create canvas with willReadFrequently: true (fixes warning + boosts mobile FPS)
        const canvas = document.createElement('canvas');
        const canvasContext = canvas.getContext('2d', { willReadFrequently: true });

        // Function to scan frame
        function scanFrame() {
            if (!scanning || !video || video.readyState < 2) return;

            try {
                canvas.width = video.videoWidth || 640;
                canvas.height = video.videoHeight || 480;
                canvasContext.drawImage(video, 0, 0, canvas.width, canvas.height);

                const imageData = canvasContext.getImageData(0, 0, canvas.width, canvas.height);

                // ✅ Safety check
                if (typeof jsQR !== 'function') {
                    console.warn('❌ jsQR not available');
                    return;
                }

                const code = jsQR(imageData.data, canvas.width, canvas.height, {
                    inversionAttempts: "attemptBoth"
                });

                if (code && code.data) {
                    scanning = false;
                    if (stream) stream.getTracks().forEach(track => track.stop());
                    video.srcObject = null;
                    autoSubmitAttendance(code.data);
                    return;
                }
            } catch (err) {
                console.error('Scan frame error:', err);
            }

            if (scanning) {
                requestAnimationFrame(scanFrame);
            }
        }

        // Start scanning
        scanFrame();

        // Timeout after 30s
        setTimeout(() => {
            if (scanning) {
                scanning = false;
                if (stream) stream.getTracks().forEach(track => track.stop());
                qrModal.classList.remove('active');
                document.body.style.overflow = '';
                alert("⏱️ No QR code detected. Please try again.");
            }
        }, 30000);

    } catch (error) {
        console.error('Camera initialization failed:', error);

        // ✅ Clear modal and show user-friendly error
        if (stream) stream.getTracks().forEach(track => track.stop());

        // Mobile-specific error handling
        let errorMessage = 'Camera Error';
        if (error.name === 'NotAllowedError') {
            errorMessage = 'Camera access was denied. Please allow permissions in Site Settings.';
        } else if (error.name === 'NotFoundError') {
            errorMessage = 'No camera found on this device.';
        } else if (error.name === 'NotSupportedError') {
            errorMessage = 'Camera not supported.';
        } else if (error.message.includes('TypeError')) {
            // Common on mobile when using HTTP
            errorMessage = 'Camera Error: TypeError\n\n• Check permissions (🔒 → Site Settings)\n• Try Chrome/Safari\n• Ensure HTTPS (use ngrok for mobile)';
        } else {
            errorMessage = error.message;
        }

        // Close modal and show alert
        qrModal.classList.remove('active');
        document.body.style.overflow = '';
        alert(errorMessage);
    }
}

async function autoSubmitAttendance(qrData) {
    const statusText = document.getElementById('qr-result');
    if (!statusText) return;

    const employeeId = window.currentEmployeeId || 'WT2512094';
    console.log('📤 Submitting QR:', qrData, 'for employee:', employeeId);

    // Extract qr_code if URL
    let extractedQR = qrData;
    if (qrData.startsWith('http')) {
        try {
            const url = new URL(qrData);
            const param = url.searchParams.get('qr_code');
            if (param) extractedQR = param;
        } catch (e) {}
    }

    statusText.innerHTML = `<p class="text-blue-600">✅ QR detected — submitting...</p>`;
    statusText.classList.remove('hidden');

    try {
        const baseURL = getBaseURL();
        const endpoint = `${baseURL}/scan_qr.php`; // ✅ CORRECT PATH

        console.log('📡 POST to:', endpoint);
        const response = await fetch(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ qr_code: extractedQR, employee_id: employeeId })
        });

        const result = await response.json();

        if (result.success) {
            statusText.innerHTML = `<p class="text-green-600 font-bold">
                <i class="fas fa-check-circle mr-2"></i> ${result.message}
            </p>`;

            // Auto close after 3 seconds
            setTimeout(() => {
                document.getElementById('qrModal').classList.remove('active');
                showToast('✅ Attendance marked successfully!', 'success');
                setTimeout(() => location.reload(), 1000);
            }, 3000);
        } else {
            statusText.innerHTML = `<p class="text-red-600">
                <i class="fas fa-exclamation-triangle mr-2"></i> ${result.message}
            </p>`;
        }
    } catch (error) {
        console.error('Submission error:', error);
        statusText.innerHTML = `<p class="text-red-600">
            <i class="fas fa-exclamation-triangle mr-2"></i> Connection failed
        </p>`;
    }
}

// Helper
function getEmployeeIdFromSession() {
    const hiddenInput = document.querySelector('input[name="employee_id"]');
    return hiddenInput?.value || localStorage.getItem('employee_id') || null;
}

// Toast
function showToast(message, type = 'success') {
    const toast = document.createElement('div');
    toast.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        padding: 15px 25px;
        background: ${type === 'success' ? '#10b981' : '#ef4444'};
        color: white;
        border-radius: 10px;
        box-shadow: 0 10px 25px rgba(0,0,0,0.2);
        z-index: 10000;
        animation: slideIn 0.3s ease;
        font-weight: 600;
    `;
    toast.innerHTML = `
        <div style="display:flex;align-items:center;">
            <i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'} mr-3"></i>
            <span>${message}</span>
        </div>
    `;
    document.body.appendChild(toast);
    setTimeout(() => {
        toast.style.animation = 'slideOut 0.3s ease';
        setTimeout(() => toast.remove(), 300);
    }, 5000);
}

// ✅ Initialize on load
document.addEventListener('DOMContentLoaded', () => {
    const employeeId = getEmployeeIdFromSession();
    if (employeeId) {
        window.currentEmployeeId = employeeId;
        console.log('✅ Employee ID set:', employeeId);
    }
});