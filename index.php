<?php
require_once __DIR__ . '/config.php';
header('Content-Type: application/json');

try {
    $pdo = getDB();
    $tickCount = (int)$pdo->query("SELECT COUNT(*) FROM btc_ticks")->fetchColumn();
    $logCount  = (int)$pdo->query("SELECT COUNT(*) FROM signal_logs")->fetchColumn();
    echo json_encode([
        'status'      => 'online',
        'service'     => 'Bot Telegram Analisa BTC/IDR Indodax',
        'btc_ticks'   => $tickCount,
        'signal_logs' => $logCount,
        'server_time' => date('Y-m-d H:i:s T'),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'db_error',
        'error'  => $e->getMessage(),
    ]);
}
