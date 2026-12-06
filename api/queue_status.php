<?php
// api/queue_status.php - Live JSON Queue status feed
header('Content-Type: application/json');
require_once __DIR__ . '/../config/database.php';

try {
    // 1. Fetch current serving and waiting counts for all active offices
    $stmt = $pdo->query("
        SELECT 
            o.id as office_id,
            o.office_code,
            o.office_name,
            o.location,
            (SELECT ticket_number FROM queue_tickets q WHERE q.office_id = o.id AND q.queue_date = CURDATE() AND q.status = 'Now Serving' ORDER BY q.called_at DESC LIMIT 1) as current_serving,
            (SELECT called_at FROM queue_tickets q WHERE q.office_id = o.id AND q.queue_date = CURDATE() AND q.status = 'Now Serving' ORDER BY q.called_at DESC LIMIT 1) as called_at,
            (SELECT COUNT(*) FROM queue_tickets q WHERE q.office_id = o.id AND q.queue_date = CURDATE() AND q.status = 'Waiting') as waiting_count
        FROM offices o
        WHERE o.is_active = 1
        ORDER BY o.id ASC
    ");
    $offices = $stmt->fetchAll();

    // 2. Check student's ticket status if student_id is passed
    $studentTicket = null;
    $studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
    if ($studentId > 0) {
        $stStmt = $pdo->prepare("
            SELECT q.*, o.office_name 
            FROM queue_tickets q 
            JOIN offices o ON q.office_id = o.id
            WHERE q.student_id = ? AND q.queue_date = CURDATE() AND q.status IN ('Waiting', 'Now Serving') 
            ORDER BY q.id DESC LIMIT 1
        ");
        $stStmt->execute([$studentId]);
        $studentTicket = $stStmt->fetch();
    }

    echo json_encode([
        'status'         => 'success',
        'timestamp'      => date('Y-m-d H:i:s'),
        'offices'        => $offices,
        'student_ticket' => $studentTicket
    ]);
} catch (Exception $e) {
    error_log('[CTUQueueEase] queue_status error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => (defined('APP_ENV') && APP_ENV === 'development') ? $e->getMessage() : 'Unable to fetch queue status.'
    ]);
}

