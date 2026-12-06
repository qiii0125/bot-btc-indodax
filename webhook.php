<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/indicators.php';
require_once __DIR__ . '/ai_helper.php';

$rawInput = file_get_contents('php://input');
$update = json_decode($rawInput, true);

if (!$update) {
    http_response_code(200);
    echo 'OK';
    exit;
}

$defaultKeyboard = [
    'inline_keyboard' => [
        [
            ['text' => '📊 Analisa 5 Indikator', 'callback_data' => 'btn_analisa'],
            ['text' => '💰 Harga Live',          'callback_data' => 'btn_harga'],
        ],
        [
            ['text' => '🤖 Ringkasan AI',        'callback_data' => 'btn_ai'],
            ['text' => '📜 5 Riwayat Sinyal',    'callback_data' => 'btn_riwayat'],
        ],
    ],
];

function getLatestRows(PDO $pdo, int $limit = 100): array {
    return $pdo->query(
        "SELECT * FROM (SELECT * FROM btc_ticks ORDER BY server_time DESC LIMIT {$limit}) sub ORDER BY server_time ASC"
    )->fetchAll();
}

function sendMessage(int|string $chatId, string $text, ?array $replyMarkup = null): void {
    $payload = [
        'chat_id'    => $chatId,
        'text'       => $text,
        'parse_mode' => 'Markdown',
    ];
    if ($replyMarkup !== null) {
        $payload['reply_markup'] = $replyMarkup;
    }
    telegramRequest('sendMessage', $payload);
}

$chatId = null;
$command = '';
$extraArg = '';

if (isset($update['callback_query'])) {
    $cb = $update['callback_query'];
    $chatId = $cb['message']['chat']['id'] ?? null;
    $cbData = $cb['data'] ?? '';
    telegramRequest('answerCallbackQuery', ['callback_query_id' => $cb['id']]);

    $command = match ($cbData) {
        'btn_analisa' => '/analisa',
        'btn_harga'   => '/harga',
        'btn_riwayat' => '/riwayat',
        'btn_ai'      => '/ai_ringkas',
        default       => '/start',
    };
} elseif (isset($update['message']['text'])) {
    $chatId = $update['message']['chat']['id'];
    $text = trim($update['message']['text']);
    $parts = explode(' ', $text, 2);
    $command = strtolower(explode('@', $parts[0])[0]);
    $extraArg = isset($parts[1]) ? trim($parts[1]) : '';
}

if (!$chatId) {
    exit;
}

try {
    $pdo = getDB();

    if ($command === '/start' || $command === '/help') {
        $welcome  = "👋 *Selamat datang di Bot Analisa BTC/IDR Indodax!*\n\n";
        $welcome .= "Bot ini mengumpulkan data ticker BTC/IDR setiap *5 menit* ke database dan menghitung *5 indikator teknikal* (RSI, MACD, EMA 9/21, Bollinger Bands, Stochastic) untuk menyimpulkan kondisi *Layak Beli*, *Layak Jual*, atau *Sideways*.\n\n";
        $welcome .= "*Perintah tersedia:*\n";
        $welcome .= "• `/analisa` — Analisa lengkap 5 indikator & kesimpulan\n";
        $welcome .= "• `/harga` — Cek harga BTC/IDR terbaru dari Indodax\n";
        $welcome .= "• `/riwayat` — Lihat 5 riwayat sinyal terakhir di database\n";
        $welcome .= "• `/tanya <pertanyaan>` — Tanya AI Assistant soal kondisi BTC saat ini\n\n";
        $welcome .= "Atau langsung klik tombol di bawah:";
        sendMessage($chatId, $welcome, $defaultKeyboard);

    } elseif ($command === '/harga') {
        $data = httpGetJson('https://indodax.com/api/ticker/btcidr', 10);
        if (!$data || !isset($data['ticker'])) {
            sendMessage($chatId, "Gagal mengambil data harga dari Indodax. Coba lagi sebentar.", $defaultKeyboard);
        } else {
            $t = $data['ticker'];
            $waktu = date('d M Y, H:i:s', (int)$t['server_time']) . ' WIB';
            $msg  = "💰 *HARGA LIVE BTC/IDR (INDODAX)*\n";
            $msg .= "🕒 `{$waktu}`\n\n";
            $msg .= "• Harga Terakhir: *" . formatRupiah((float)$t['last']) . "*\n";
            $msg .= "• Beli (Bid): `" . formatRupiah((float)$t['buy']) . "`\n";
            $msg .= "• Jual (Ask): `" . formatRupiah((float)$t['sell']) . "`\n";
            $msg .= "• Tertinggi 24j: `" . formatRupiah((float)$t['high']) . "`\n";
            $msg .= "• Terendah 24j: `" . formatRupiah((float)$t['low']) . "`\n";
            $msg .= "• Volume 24j: `" . number_format((float)$t['vol_btc'], 4) . " BTC`";
            sendMessage($chatId, $msg, $defaultKeyboard);
        }

    } elseif ($command === '/analisa') {
        $rows = getLatestRows($pdo, 100);
        if (count($rows) < 26) {
            sendMessage($chatId, "Data di database baru " . count($rows) . " baris. Jalankan `seed_history.php` sekali atau tunggu cron job mengumpulkan minimal 26 data.", $defaultKeyboard);
        } else {
            $analysis = analyzeIndicators($rows);
            $msg = formatAnalysisMessage($analysis);
            sendMessage($chatId, $msg, $defaultKeyboard);
        }

    } elseif ($command === '/riwayat') {
        $logs = $pdo->query("SELECT price, total_score, conclusion, created_at FROM signal_logs ORDER BY id DESC LIMIT 5")->fetchAll();
        if (empty($logs)) {
            sendMessage($chatId, "Belum ada riwayat sinyal tersimpan. Pastikan cron job `cron_mining.php` sudah berjalan.", $defaultKeyboard);
        } else {
            $msg = "📜 *5 RIWAYAT SINYAL TERAKHIR (INTERVAL 5 MENIT)*\n\n";
            foreach ($logs as $i => $row) {
                $no = $i + 1;
                $sign = $row['total_score'] > 0 ? '+' : '';
                $msg .= "{$no}. `{$row['created_at']}`\n";
                $msg .= "   • Harga: *" . formatRupiah((float)$row['price']) . "*\n";
                $msg .= "   • Hasil: " . signalBadge($row['conclusion']) . " (Skor `{$sign}{$row['total_score']}`)\n\n";
            }
            sendMessage($chatId, $msg, $defaultKeyboard);
        }

    } elseif ($command === '/ai_ringkas' || $command === '/tanya') {
        $rows = getLatestRows($pdo, 100);
        if (count($rows) < 26) {
            sendMessage($chatId, "Data belum cukup untuk dianalisa AI. Jalankan seeding terlebih dahulu.", $defaultKeyboard);
        } else {
            $analysis = analyzeIndicators($rows);
            $question = $command === '/ai_ringkas'
                ? "Berikan ringkasan singkat kondisi BTC/IDR saat ini berdasarkan 5 indikator tersebut dan jelaskan kenapa kesimpulannya {$analysis['conclusion']}."
                : ($extraArg !== '' ? $extraArg : "Jelaskan kondisi BTC/IDR saat ini berdasarkan 5 indikator.");
            $aiAnswer = askGeminiAI($question, $analysis);
            $msg = "🤖 *AI ASSISTANT BTC/IDR*\n\n{$aiAnswer}\n\n📌 Kesimpulan Sistem: *" . signalBadge($analysis['conclusion']) . "*";
            sendMessage($chatId, $msg, $defaultKeyboard);
        }

    } else {
        sendMessage($chatId, "Perintah tidak dikenal. Ketik `/analisa`, `/harga`, `/riwayat`, atau `/tanya <pertanyaan>`.", $defaultKeyboard);
    }
} catch (Throwable $e) {
    error_log('Webhook error: ' . $e->getMessage());
    sendMessage($chatId, "Terjadi gangguan sementara pada server/database. Silakan coba lagi sebentar.");
}
