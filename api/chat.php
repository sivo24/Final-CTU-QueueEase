<?php
// api/chat.php - Live Office Chat API for Students & Staff/Admin
header('Content-Type: application/json');
require_once __DIR__ . '/../config/helpers.php';

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$user   = current_user();
$userId = (int)$user['id'];
$role   = $user['role'];

// Auto-create chat_messages table if not yet imported from schema.sql
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `chat_messages` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `student_id` INT NOT NULL,
          `office_id` INT NOT NULL,
          `sender_id` INT NOT NULL,
          `sender_role` ENUM('student', 'staff', 'admin') NOT NULL,
          `message` TEXT NOT NULL,
          `is_read` TINYINT(1) DEFAULT 0,
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
          FOREIGN KEY (`office_id`) REFERENCES `offices`(`id`) ON DELETE CASCADE,
          FOREIGN KEY (`sender_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
          INDEX `idx_chat_thread` (`student_id`, `office_id`, `created_at`)
        ) ENGINE=InnoDB
    ");
} catch (Exception $e) {
    // Ignore if already exists or handle gracefully below
}

$action = $_REQUEST['action'] ?? '';

try {
    // 1. List active offices with unread counts (Student) or all offices (Admin)
    if ($action === 'offices') {
        if ($role === 'student') {
            $stmt = $pdo->prepare("
                SELECT o.id, o.office_code, o.office_name, o.location,
                    (SELECT COUNT(*) FROM chat_messages m
                     WHERE m.office_id = o.id AND m.student_id = ? AND m.sender_role != 'student' AND m.is_read = 0) AS unread_count,
                    (SELECT m.message FROM chat_messages m
                     WHERE m.office_id = o.id AND m.student_id = ?
                     ORDER BY m.id DESC LIMIT 1) AS last_message,
                    (SELECT m.created_at FROM chat_messages m
                     WHERE m.office_id = o.id AND m.student_id = ?
                     ORDER BY m.id DESC LIMIT 1) AS last_time
                FROM offices o
                WHERE o.is_active = 1
                ORDER BY o.id ASC
            ");
            $stmt->execute([$userId, $userId, $userId]);
            $offices = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $offices = $pdo->query("SELECT id, office_code, office_name, location FROM offices WHERE is_active = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        }
        echo json_encode(['status' => 'success', 'offices' => $offices]);
        exit;
    }

    // 2. List student conversations for Staff / Admin
    if ($action === 'conversations') {
        if ($role === 'student') {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Forbidden']);
            exit;
        }

        $officeId = $role === 'staff' ? (int)$user['office_id'] : (int)($_GET['office_id'] ?? 0);
        $params = [];
        $whereOffice = '';
        if ($officeId > 0) {
            $whereOffice = 'WHERE m.office_id = ?';
            $params[] = $officeId;
        }

        $stmt = $pdo->prepare("
            SELECT
                m.student_id,
                m.office_id,
                u.full_name AS student_name,
                u.student_id_number,
                u.course,
                u.year_level,
                o.office_code,
                o.office_name,
                MAX(m.id) AS last_msg_id,
                MAX(m.created_at) AS last_time,
                SUM(CASE WHEN m.sender_role = 'student' AND m.is_read = 0 THEN 1 ELSE 0 END) AS unread_count,
                (SELECT m2.message FROM chat_messages m2
                 WHERE m2.student_id = m.student_id AND m2.office_id = m.office_id
                 ORDER BY m2.id DESC LIMIT 1) AS last_message
            FROM chat_messages m
            JOIN users u ON m.student_id = u.id
            JOIN offices o ON m.office_id = o.id
            {$whereOffice}
            GROUP BY m.student_id, m.office_id, u.full_name, u.student_id_number, u.course, u.year_level, o.office_code, o.office_name
            ORDER BY last_msg_id DESC
        ");
        $stmt->execute($params);
        $conversations = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['status' => 'success', 'conversations' => $conversations]);
        exit;
    }

    // 3. Fetch messages in a thread & mark incoming as read
    if ($action === 'messages') {
        $officeId  = (int)($_GET['office_id'] ?? 0);
        $studentId = $role === 'student' ? $userId : (int)($_GET['student_id'] ?? 0);

        if ($role === 'staff') {
            $officeId = (int)$user['office_id'];
        }

        if ($officeId <= 0 || $studentId <= 0) {
            echo json_encode(['status' => 'success', 'messages' => []]);
            exit;
        }

        // Mark opposite side's messages as read
        if ($role === 'student') {
            $mark = $pdo->prepare("UPDATE chat_messages SET is_read = 1 WHERE student_id = ? AND office_id = ? AND sender_role != 'student' AND is_read = 0");
            $mark->execute([$studentId, $officeId]);
        } else {
            $mark = $pdo->prepare("UPDATE chat_messages SET is_read = 1 WHERE student_id = ? AND office_id = ? AND sender_role = 'student' AND is_read = 0");
            $mark->execute([$studentId, $officeId]);
        }

        $stmt = $pdo->prepare("
            SELECT m.id, m.student_id, m.office_id, m.sender_id, m.sender_role, m.message, m.is_read, m.created_at,
                   u.full_name AS sender_name
            FROM chat_messages m
            JOIN users u ON m.sender_id = u.id
            WHERE m.student_id = ? AND m.office_id = ?
            ORDER BY m.id ASC
        ");
        $stmt->execute([$studentId, $officeId]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['status' => 'success', 'messages' => $messages]);
        exit;
    }

    // 4. Send a message
    if ($action === 'send' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verify_csrf_token()) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Invalid or expired security token. Please refresh the page.']);
            exit;
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }

        $officeId  = (int)($input['office_id'] ?? 0);
        $studentId = $role === 'student' ? $userId : (int)($input['student_id'] ?? 0);
        $message   = trim($input['message'] ?? '');

        if ($role === 'staff') {
            $officeId = (int)$user['office_id'];
        }

        if ($officeId <= 0 || $studentId <= 0 || $message === '') {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Office, recipient, and message are required.']);
            exit;
        }

        $ins = $pdo->prepare("
            INSERT INTO chat_messages (student_id, office_id, sender_id, sender_role, message)
            VALUES (?, ?, ?, ?, ?)
        ");
        $ins->execute([$studentId, $officeId, $userId, $role, $message]);

        echo json_encode([
            'status'     => 'success',
            'message_id' => (int)$pdo->lastInsertId()
        ]);
        exit;
    }

    // 5. Total unread count for badge
    if ($action === 'unread_count') {
        if ($role === 'student') {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM chat_messages WHERE student_id = ? AND sender_role != 'student' AND is_read = 0");
            $stmt->execute([$userId]);
        } elseif ($role === 'staff') {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM chat_messages WHERE office_id = ? AND sender_role = 'student' AND is_read = 0");
            $stmt->execute([(int)$user['office_id']]);
        } else {
            $stmt = $pdo->query("SELECT COUNT(*) FROM chat_messages WHERE sender_role = 'student' AND is_read = 0");
        }
        echo json_encode(['status' => 'success', 'unread' => (int)$stmt->fetchColumn()]);
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
} catch (Exception $e) {
    error_log('[CTUQueueEase] chat API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => (defined('APP_ENV') && APP_ENV === 'development') ? $e->getMessage() : 'Unable to process chat request.'
    ]);
}
