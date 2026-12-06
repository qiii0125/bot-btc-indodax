<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/indicators.php';

header('Content-Type: application/json');

if (($_GET['key'] ?? '') !== CRON_SECRET) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

$to = time();
$from = $to - (100 * 5 * 60); // 100 candle x 5 menit terakhir (~8,3 jam)
$url = "https://indodax.com/tradingview/history_v2?from={$from}&to={$to}&symbol=BTCIDR&tf=5";

$candles = httpGetJson($url, 20);
if (!$candles || !is_array($candles)) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'Gagal mengambil data history_v2 dari Indodax']);
    exit;
}

$pdo = getDB();
$stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM btc_ticks WHERE server_time = ?");
$stmtInsert = $pdo->prepare(
    "INSERT INTO btc_ticks (server_time, last_price, buy_price, sell_price, high_24h, low_24h, vol_btc, vol_idr)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
);

$inserted = 0;
foreach ($candles as $c) {
    $t = (int)($c['Time'] ?? $c['time'] ?? 0);
    $close = (float)($c['Close'] ?? $c['close'] ?? 0);
    $high  = (float)($c['High'] ?? $c['high'] ?? $close);
    $low   = (float)($c['Low'] ?? $c['low'] ?? $close);
    $vol   = (float)($c['Volume'] ?? $c['volume'] ?? 0);

    if ($t <= 0 || $close <= 0) {
        continue;
    }

    $stmtCheck->execute([$t]);
    if ((int)$stmtCheck->fetchColumn() > 0) {
        continue;
    }

    $stmtInsert->execute([$t, $close, $close, $close, $high, $low, $vol, $vol * $close]);
    $inserted++;
}

echo json_encode([
    'ok'       => true,
    'message'  => 'Seeding data historis 5 menit selesai',
    'fetched'  => count($candles),
    'inserted' => $inserted,
]);
