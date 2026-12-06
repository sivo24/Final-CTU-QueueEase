<?php
// health.php - Lightweight deployment & database readiness check
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/config/database.php';

try {
    $pdo->query('SELECT 1');
    echo json_encode([
        'status'    => 'ok',
        'service'   => 'CTUQueueEase',
        'database'  => 'connected',
        'timezone'  => date_default_timezone_get(),
        'timestamp' => date('c'),
    ]);
} catch (Throwable $e) {
    error_log('[CTUQueueEase] Health check failed: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode([
        'status'  => 'error',
        'service' => 'CTUQueueEase',
        'message' => 'Database unavailable',
    ]);
}
