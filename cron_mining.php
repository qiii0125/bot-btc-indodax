<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/indicators.php';

header('Content-Type: application/json');

if (($_GET['key'] ?? '') !== CRON_SECRET) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

// 1. Ambil data ticker live BTC/IDR dari Indodax
$data = httpGetJson('https://indodax.com/api/ticker/btcidr', 15);
if (!$data || !isset($data['ticker'])) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'Gagal mengambil ticker Indodax']);
    exit;
}

$t = $data['ticker'];
$pdo = getDB();

// 2. Simpan ke tabel btc_ticks (data mining tiap 5 menit)
$stmt = $pdo->prepare(
    "INSERT INTO btc_ticks (server_time, last_price, buy_price, sell_price, high_24h, low_24h, vol_btc, vol_idr)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
);
$stmt->execute([
    (int)($t['server_time'] ?? time()),
    (float)$t['last'],
    (float)$t['buy'],
    (float)$t['sell'],
    (float)$t['high'],
    (float)$t['low'],
    (float)($t['vol_btc'] ?? 0),
    (float)($t['vol_idr'] ?? 0),
]);
$tickId = (int)$pdo->lastInsertId();

// 3. Ambil 100 data terakhir untuk hitung 5 indikator
$rows = $pdo->query(
    "SELECT * FROM (SELECT * FROM btc_ticks ORDER BY server_time DESC LIMIT 100) sub ORDER BY server_time ASC"
)->fetchAll();

$analysis = analyzeIndicators($rows);

// 4. Simpan hasil sinyal ke tabel signal_logs (bahan evaluasi paper)
$stmtLog = $pdo->prepare(
    "INSERT INTO signal_logs
     (tick_id, price, rsi_val, macd_val, macd_signal, ema9_val, ema21_val, bb_upper, bb_middle, bb_lower, stoch_k, stoch_d, total_score, conclusion)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
);
$stmtLog->execute([
    $tickId,
    $analysis['price'],
    $analysis['rsi']['val'],
    $analysis['macd']['val'],
    $analysis['macd']['signal_line'],
    $analysis['ema']['ema9'],
    $analysis['ema']['ema21'],
    $analysis['bb']['upper'],
    $analysis['bb']['middle'],
    $analysis['bb']['lower'],
    $analysis['stoch']['k'],
    $analysis['stoch']['d'],
    $analysis['total_score'],
    $analysis['conclusion'],
]);

echo json_encode([
    'ok'          => true,
    'tick_id'     => $tickId,
    'price'       => $analysis['price'],
    'total_score' => $analysis['total_score'],
    'conclusion'  => $analysis['conclusion'],
    'timestamp'   => date('Y-m-d H:i:s'),
]);
