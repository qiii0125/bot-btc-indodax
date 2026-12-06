<?php
require_once __DIR__ . '/config.php';

function askGeminiAI(string $userQuestion, array $analysis): string {
    if (GEMINI_API_KEY === '') {
        return "Fitur AI Assistant belum aktif (GEMINI_API_KEY belum diisi di Environment Variables).";
    }

    $context = sprintf(
        "Data BTC/IDR Indodax (timeframe 5 menit): Harga Rp %s | RSI(14)=%.2f (%s) | MACD=%.2f (%s) | EMA9=%.0f vs EMA21=%.0f (%s) | Bollinger Lower=%.0f Upper=%.0f (%s) | Stochastic %%K=%.1f (%s) | Skor Total=%d | Kesimpulan=%s.",
        number_format($analysis['price'], 0, ',', '.'),
        $analysis['rsi']['val'] ?? 0, $analysis['rsi']['signal'],
        $analysis['macd']['val'] ?? 0, $analysis['macd']['signal'],
        $analysis['ema']['ema9'] ?? 0, $analysis['ema']['ema21'] ?? 0, $analysis['ema']['signal'],
        $analysis['bb']['lower'] ?? 0, $analysis['bb']['upper'] ?? 0, $analysis['bb']['signal'],
        $analysis['stoch']['k'] ?? 0, $analysis['stoch']['signal'],
        $analysis['total_score'], $analysis['conclusion']
    );

    $prompt = "Kamu adalah AI Assistant edukasi trading kripto di Bot Telegram proyek mahasiswa. "
            . "Jawablah dalam bahasa Indonesia yang singkat, jelas, dan objektif (maksimal 4 kalimat) "
            . "berdasarkan data teknikal berikut:\n{$context}\n\nPertanyaan user: {$userQuestion}\n"
            . "Jangan menjanjikan profit dan ingatkan risiko pasar kripto.";

    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . urlencode(GEMINI_API_KEY);
    $payload = [
        'contents' => [
            ['parts' => [['text' => $prompt]]]
        ],
        'generationConfig' => [
            'temperature'     => 0.4,
            'maxOutputTokens' => 300,
        ],
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_TIMEOUT        => 20,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false || $httpCode < 200 || $httpCode >= 300) {
        return "Maaf, AI Assistant sedang sibuk. Silakan coba lagi sebentar.";
    }

    $json = json_decode($response, true);
    $text = $json['candidates'][0]['content']['parts'][0]['text'] ?? null;
    return $text ? trim($text) : "AI tidak mengembalikan jawaban.";
}
