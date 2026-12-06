<?php
// config/helpers.php - General helpers, security, and session management

if (!ob_get_level()) {
    ob_start();
}

if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/mailer.php';

function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf_token($token = null) {
    if ($token === null) {
        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    }
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    return is_string($token) && $sessionToken !== '' && hash_equals($sessionToken, $token);
}

function require_valid_csrf($redirectUrl = null) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verify_csrf_token()) {
        set_flash('error', 'Your session security token expired. Please try submitting again.');
        redirect($redirectUrl ?: ($_SERVER['REQUEST_URI'] ?? base_url('index.php')));
    }
}

function base_url($path = '') {
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '/';
    $scriptDir = str_replace('\\', '/', dirname($scriptName));
    // Normalize path by stripping subfolders
    $base = rtrim(str_replace(['/student', '/admin', '/api'], '', $scriptDir), '/');
    return ($base ?: '') . '/' . ltrim($path, '/');
}

function redirect($url) {
    if (!headers_sent()) {
        header('Location: ' . $url);
        exit;
    }
    echo '<script>window.location.href=' . json_encode($url) . ';</script>';
    echo '<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($url) . '"></noscript>';
    exit;
}

function sanitize($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

function is_logged_in() {
    return isset($_SESSION['user_id']);
}

function current_user() {
    if (!is_logged_in()) {
        return null;
    }
    return [
        'id'                => $_SESSION['user_id'] ?? null,
        'student_id_number' => $_SESSION['student_id_number'] ?? '',
        'full_name'         => $_SESSION['full_name'] ?? 'User',
        'email'             => $_SESSION['email'] ?? '',
        'role'              => $_SESSION['role'] ?? 'student',
        'office_id'         => $_SESSION['office_id'] ?? null,
        'course'            => $_SESSION['course'] ?? '',
        'year_level'        => $_SESSION['year_level'] ?? '',
        'profile_photo'     => $_SESSION['profile_photo'] ?? '',
    ];
}

function require_login($allowed_roles = []) {
    if (!is_logged_in()) {
        set_flash('error', 'Please log in to continue.');
        header('Location: ' . base_url('login.php'));
        exit;
    }

    if (!empty($allowed_roles)) {
        $user_role = $_SESSION['role'] ?? '';
        if (!in_array($user_role, (array)$allowed_roles)) {
            set_flash('error', 'Unauthorized access.');
            if ($user_role === 'student') {
                header('Location: ' . base_url('student/dashboard.php'));
            } else {
                header('Location: ' . base_url('admin/dashboard.php'));
            }
            exit;
        }
    }
}

function set_flash($type, $message) {
    $_SESSION['flash'] = [
        'type'    => $type, // success, error, warning, info
        'message' => $message
    ];
}

function get_flash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function render_status_badge($status) {
    $status = trim($status);
    switch ($status) {
        case 'Waiting':
            return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-300"><span class="w-1.5 h-1.5 mr-1.5 bg-amber-500 rounded-full animate-pulse"></span>Waiting</span>';
        case 'Now Serving':
            return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800 border border-emerald-300"><span class="w-1.5 h-1.5 mr-1.5 bg-emerald-500 rounded-full animate-ping"></span>Now Serving</span>';
        case 'Completed':
            return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-100 text-blue-800 border border-blue-300">Completed</span>';
        case 'Cancelled':
            return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-100 text-rose-800 border border-rose-300">Cancelled</span>';
        
        // Request statuses
        case 'Pending':
            return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-300">Pending</span>';
        case 'Processing':
            return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-100 text-indigo-800 border border-indigo-300">Processing</span>';
        case 'Approved':
            return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800 border border-emerald-300">Approved</span>';
        case 'Rejected':
            return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-100 text-rose-800 border border-rose-300">Rejected</span>';
        default:
            return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-800">' . htmlspecialchars($status) . '</span>';
    }
}

function time_ago($datetime) {
    if (!$datetime) return 'N/A';
    $time = strtotime($datetime);
    $diff = time() - $time;
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . ' mins ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hours ago';
    return date('M d, Y', $time);
}

function ensure_profile_photo_column($pdo) {
    try {
        $chk = $pdo->query("SHOW COLUMNS FROM users LIKE 'profile_photo'");
        if (!$chk->fetch()) {
            $pdo->exec("ALTER TABLE users ADD COLUMN profile_photo VARCHAR(255) NULL AFTER contact_number");
        }
    } catch (Exception $e) {}
}

function handle_profile_photo_action($pdo, $userId, $currentPhoto, $redirectUrl) {
    $action = $_POST['action'] ?? '';

    if ($action === 'upload_photo') {
        if (empty($_FILES['profile_photo']['name'])) {
            return ['Please choose an image file to upload.'];
        }
        $file = $_FILES['profile_photo'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['Upload failed. Please try again.'];
        }
        if ($file['size'] > 2 * 1024 * 1024) {
            return ['Image size must be 2MB or less.'];
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        if (!in_array($ext, $allowed, true) || !@getimagesize($file['tmp_name'])) {
            return ['Invalid image format. Allowed: JPG, PNG, WEBP, GIF.'];
        }

        $uploadDir = __DIR__ . '/../assets/uploads/profiles';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $filename = 'user_' . (int)$userId . '_' . time() . '.' . $ext;
        $destPath = $uploadDir . '/' . $filename;
        $relPath  = 'assets/uploads/profiles/' . $filename;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            return ['Could not save uploaded image.'];
        }

        if (!empty($currentPhoto)) {
            $oldFile = __DIR__ . '/../' . ltrim($currentPhoto, '/');
            if (is_file($oldFile)) {
                @unlink($oldFile);
            }
        }

        $upd = $pdo->prepare("UPDATE users SET profile_photo = ? WHERE id = ?");
        $upd->execute([$relPath, $userId]);
        $_SESSION['profile_photo'] = $relPath;

        set_flash('success', 'Profile photo updated!');
        redirect($redirectUrl);
    }

    if ($action === 'remove_photo') {
        if (!empty($currentPhoto)) {
            $oldFile = __DIR__ . '/../' . ltrim($currentPhoto, '/');
            if (is_file($oldFile)) {
                @unlink($oldFile);
            }
        }
        $upd = $pdo->prepare("UPDATE users SET profile_photo = NULL WHERE id = ?");
        $upd->execute([$userId]);
        $_SESSION['profile_photo'] = '';

        set_flash('success', 'Profile photo removed.');
        redirect($redirectUrl);
    }

    return [];
}


