<?php
/**
 * Engine 5 Indikator Teknikal (PHP Native)
 * 1. RSI (Period 14)
 * 2. MACD (Fast 12, Slow 26, Signal 9)
 * 3. EMA Crossover (EMA 9 vs EMA 21)
 * 4. Bollinger Bands (Period 20, StdDev 2)
 * 5. Stochastic Oscillator (%K 14, %D 3)
 */

function calcSMA(array $values, int $period): ?float {
    $n = count($values);
    if ($n < $period || $period <= 0) {
        return null;
    }
    $slice = array_slice($values, $n - $period, $period);
    return array_sum($slice) / $period;
}

function calcEMASeries(array $values, int $period): array {
    $n = count($values);
    if ($n < $period || $period <= 0) {
        return [];
    }
    $k = 2.0 / ($period + 1);
    $ema = [];
    $sma = array_sum(array_slice($values, 0, $period)) / $period;
    $ema[$period - 1] = $sma;

    for ($i = $period; $i < $n; $i++) {
        $ema[$i] = ($values[$i] * $k) + ($ema[$i - 1] * (1.0 - $k));
    }
    return $ema;
}

function calcRSI(array $closes, int $period = 14): ?float {
    $n = count($closes);
    if ($n <= $period) {
        return null;
    }
    $gains = [];
    $losses = [];
    for ($i = 1; $i < $n; $i++) {
        $diff = $closes[$i] - $closes[$i - 1];
        $gains[]  = $diff > 0 ? $diff : 0.0;
        $losses[] = $diff < 0 ? abs($diff) : 0.0;
    }

    $avgGain = array_sum(array_slice($gains, 0, $period)) / $period;
    $avgLoss = array_sum(array_slice($losses, 0, $period)) / $period;

    for ($i = $period; $i < count($gains); $i++) {
        $avgGain = (($avgGain * ($period - 1)) + $gains[$i]) / $period;
        $avgLoss = (($avgLoss * ($period - 1)) + $losses[$i]) / $period;
    }

    if ($avgLoss == 0.0) {
        return 100.0;
    }
    $rs = $avgGain / $avgLoss;
    return 100.0 - (100.0 / (1.0 + $rs));
}

function calcMACD(array $closes, int $fast = 12, int $slow = 26, int $signal = 9): ?array {
    if (count($closes) < $slow + $signal) {
        return null;
    }
    $emaFast = calcEMASeries($closes, $fast);
    $emaSlow = calcEMASeries($closes, $slow);

    $macdSeries = [];
    foreach ($emaSlow as $idx => $slowVal) {
        if (isset($emaFast[$idx])) {
            $macdSeries[] = $emaFast[$idx] - $slowVal;
        }
    }

    $signalSeries = calcEMASeries($macdSeries, $signal);
    if (empty($signalSeries)) {
        return null;
    }

    $lastMacd = end($macdSeries);
    $lastSignal = end($signalSeries);
    return [
        'macd'      => $lastMacd,
        'signal'    => $lastSignal,
        'histogram' => $lastMacd - $lastSignal,
    ];
}

function calcBollingerBands(array $closes, int $period = 20, float $stdMult = 2.0): ?array {
    $n = count($closes);
    if ($n < $period) {
        return null;
    }
    $slice = array_slice($closes, $n - $period, $period);
    $middle = array_sum($slice) / $period;

    $varianceSum = 0.0;
    foreach ($slice as $v) {
        $varianceSum += pow($v - $middle, 2);
    }
    $stdDev = sqrt($varianceSum / $period);
    $upper = $middle + ($stdMult * $stdDev);
    $lower = $middle - ($stdMult * $stdDev);
    $lastClose = end($slice);
    $bandwidth = ($upper - $lower) > 0 ? (($lastClose - $lower) / ($upper - $lower)) : 0.5;

    return [
        'upper'  => $upper,
        'middle' => $middle,
        'lower'  => $lower,
        'pct_b'  => $bandwidth,
    ];
}

function calcStochastic(array $closes, int $kPeriod = 14, int $dPeriod = 3): ?array {
    $n = count($closes);
    if ($n < $kPeriod + $dPeriod) {
        return null;
    }
    $kValues = [];
    for ($i = $kPeriod - 1; $i < $n; $i++) {
        $window = array_slice($closes, $i - $kPeriod + 1, $kPeriod);
        $lowest = min($window);
        $highest = max($window);
        if ($highest == $lowest) {
            $kValues[] = 50.0;
        } else {
            $kValues[] = (($closes[$i] - $lowest) / ($highest - $lowest)) * 100.0;
        }
    }

    $lastK = end($kValues);
    $lastD = calcSMA($kValues, $dPeriod);
    return [
        'k' => $lastK,
        'd' => $lastD ?? $lastK,
    ];
}

/**
 * Jalankan analisa 5 indikator + sistem scoring.
 * $rows harus terurut dari TERLAMA ke TERBARU (ORDER BY server_time ASC).
 */
function analyzeIndicators(array $rows): array {
    $closes = array_map(fn($r) => (float)$r['last_price'], $rows);
    $lastRow = end($rows);
    $lastPrice = (float)$lastRow['last_price'];

    // 1. RSI (14)
    $rsi = calcRSI($closes, 14);
    if ($rsi === null) {
        $rsiScore = 0; $rsiSignal = 'SIDEWAYS'; $rsiNote = 'Data belum cukup';
    } elseif ($rsi < 30.0) {
        $rsiScore = 1; $rsiSignal = 'BELI'; $rsiNote = 'Oversold (jenuh jual)';
    } elseif ($rsi > 70.0) {
        $rsiScore = -1; $rsiSignal = 'JUAL'; $rsiNote = 'Overbought (jenuh beli)';
    } else {
        $rsiScore = 0; $rsiSignal = 'SIDEWAYS'; $rsiNote = 'Area netral (30-70)';
    }

    // 2. MACD (12, 26, 9)
    $macd = calcMACD($closes, 12, 26, 9);
    if ($macd === null) {
        $macdScore = 0; $macdSignal = 'SIDEWAYS'; $macdNote = 'Data belum cukup';
    } else {
        $histPct = $lastPrice > 0 ? (abs($macd['histogram']) / $lastPrice) * 100.0 : 0.0;
        if ($histPct < 0.015) {
            $macdScore = 0; $macdSignal = 'SIDEWAYS'; $macdNote = 'Histogram datar';
        } elseif ($macd['histogram'] > 0) {
            $macdScore = 1; $macdSignal = 'BELI'; $macdNote = 'Bullish momentum';
        } else {
            $macdScore = -1; $macdSignal = 'JUAL'; $macdNote = 'Bearish momentum';
        }
    }

    // 3. EMA Crossover (9 vs 21)
    $ema9Series  = calcEMASeries($closes, 9);
    $ema21Series = calcEMASeries($closes, 21);
    $ema9  = !empty($ema9Series)  ? end($ema9Series)  : null;
    $ema21 = !empty($ema21Series) ? end($ema21Series) : null;
    if ($ema9 === null || $ema21 === null) {
        $emaScore = 0; $emaSignal = 'SIDEWAYS'; $emaNote = 'Data belum cukup';
    } else {
        $gapPct = $ema21 > 0 ? (abs($ema9 - $ema21) / $ema21) * 100.0 : 0.0;
        if ($gapPct < 0.08) {
            $emaScore = 0; $emaSignal = 'SIDEWAYS'; $emaNote = 'Jarak EMA sangat tipis';
        } elseif ($ema9 > $ema21) {
            $emaScore = 1; $emaSignal = 'BELI'; $emaNote = 'EMA 9 di atas EMA 21';
        } else {
            $emaScore = -1; $emaSignal = 'JUAL'; $emaNote = 'EMA 9 di bawah EMA 21';
        }
    }

    // 4. Bollinger Bands (20, 2)
    $bb = calcBollingerBands($closes, 20, 2.0);
    if ($bb === null) {
        $bbScore = 0; $bbSignal = 'SIDEWAYS'; $bbNote = 'Data belum cukup';
    } elseif ($lastPrice <= $bb['lower'] || $bb['pct_b'] <= 0.15) {
        $bbScore = 1; $bbSignal = 'BELI'; $bbNote = 'Dekat/tembus Lower Band';
    } elseif ($lastPrice >= $bb['upper'] || $bb['pct_b'] >= 0.85) {
        $bbScore = -1; $bbSignal = 'JUAL'; $bbNote = 'Dekat/tembus Upper Band';
    } else {
        $bbScore = 0; $bbSignal = 'SIDEWAYS'; $bbNote = 'Di sekitar Middle Band';
    }

    // 5. Stochastic Oscillator (%K 14, %D 3)
    $stoch = calcStochastic($closes, 14, 3);
    if ($stoch === null) {
        $stochScore = 0; $stochSignal = 'SIDEWAYS'; $stochNote = 'Data belum cukup';
    } elseif ($stoch['k'] < 20.0) {
        $stochScore = 1; $stochSignal = 'BELI'; $stochNote = 'Oversold (%K < 20)';
    } elseif ($stoch['k'] > 80.0) {
        $stochScore = -1; $stochSignal = 'JUAL'; $stochNote = 'Overbought (%K > 80)';
    } else {
        $stochScore = 0; $stochSignal = 'SIDEWAYS'; $stochNote = 'Area netral (20-80)';
    }

    // Total Skor (-5 sampai +5)
    $totalScore = $rsiScore + $macdScore + $emaScore + $bbScore + $stochScore;
    if ($totalScore >= 2) {
        $conclusion = 'LAYAK BELI';
    } elseif ($totalScore <= -2) {
        $conclusion = 'LAYAK JUAL';
    } else {
        $conclusion = 'SIDEWAYS';
    }

    return [
        'tick_id'     => (int)$lastRow['id'],
        'server_time' => (int)$lastRow['server_time'],
        'price'       => $lastPrice,
        'sample_size' => count($closes),
        'rsi'         => ['val' => $rsi, 'score' => $rsiScore, 'signal' => $rsiSignal, 'note' => $rsiNote],
        'macd'        => ['val' => $macd['macd'] ?? null, 'signal_line' => $macd['signal'] ?? null, 'hist' => $macd['histogram'] ?? null, 'score' => $macdScore, 'signal' => $macdSignal, 'note' => $macdNote],
        'ema'         => ['ema9' => $ema9, 'ema21' => $ema21, 'score' => $emaScore, 'signal' => $emaSignal, 'note' => $emaNote],
        'bb'          => ['upper' => $bb['upper'] ?? null, 'middle' => $bb['middle'] ?? null, 'lower' => $bb['lower'] ?? null, 'score' => $bbScore, 'signal' => $bbSignal, 'note' => $bbNote],
        'stoch'       => ['k' => $stoch['k'] ?? null, 'd' => $stoch['d'] ?? null, 'score' => $stochScore, 'signal' => $stochSignal, 'note' => $stochNote],
        'total_score' => $totalScore,
        'conclusion'  => $conclusion,
    ];
}

function signalBadge(string $signal): string {
    return match ($signal) {
        'BELI', 'LAYAK BELI' => '🟢 ' . $signal,
        'JUAL', 'LAYAK JUAL' => '🔴 ' . $signal,
        default              => '🟡 ' . $signal,
    };
}

function formatAnalysisMessage(array $a, ?string $aiSummary = null): string {
    $waktu = date('d M Y, H:i', $a['server_time']) . ' WIB';
    $harga = formatRupiah($a['price']);

    $rsiStr   = $a['rsi']['val'] !== null ? number_format($a['rsi']['val'], 2) : 'N/A';
    $macdStr  = $a['macd']['val'] !== null
        ? number_format($a['macd']['val'], 0, ',', '.') . ' (Sig: ' . number_format($a['macd']['signal_line'], 0, ',', '.') . ')'
        : 'N/A';
    $emaStr   = ($a['ema']['ema9'] !== null && $a['ema']['ema21'] !== null)
        ? formatRupiah($a['ema']['ema9']) . ' vs ' . formatRupiah($a['ema']['ema21'])
        : 'N/A';
    $bbStr    = ($a['bb']['lower'] !== null && $a['bb']['upper'] !== null)
        ? 'L: ' . formatRupiah($a['bb']['lower']) . ' | U: ' . formatRupiah($a['bb']['upper'])
        : 'N/A';
    $stochStr = $a['stoch']['k'] !== null
        ? '%K ' . number_format($a['stoch']['k'], 1) . ' / %D ' . number_format($a['stoch']['d'], 1)
        : 'N/A';

    $msg  = "📊 *ANALISA BTC/IDR (INDODAX) — 5 MENIT*\n";
    $msg .= "🕒 Update: `{$waktu}`\n";
    $msg .= "💰 Harga: *{$harga}*\n";
    $msg .= "📦 Sampel Data DB: {$a['sample_size']} tick\n\n";

    $msg .= "*1. RSI (Period 14)*\n";
    $msg .= "   • Nilai: `{$rsiStr}` — " . signalBadge($a['rsi']['signal']) . " ({$a['rsi']['note']})\n\n";

    $msg .= "*2. MACD (12, 26, 9)*\n";
    $msg .= "   • Nilai: `{$macdStr}` — " . signalBadge($a['macd']['signal']) . " ({$a['macd']['note']})\n\n";

    $msg .= "*3. EMA Crossover (9 vs 21)*\n";
    $msg .= "   • Nilai: `{$emaStr}`\n   • Status: " . signalBadge($a['ema']['signal']) . " ({$a['ema']['note']})\n\n";

    $msg .= "*4. Bollinger Bands (20, 2)*\n";
    $msg .= "   • Range: `{$bbStr}`\n   • Status: " . signalBadge($a['bb']['signal']) . " ({$a['bb']['note']})\n\n";

    $msg .= "*5. Stochastic Oscillator (14, 3)*\n";
    $msg .= "   • Nilai: `{$stochStr}` — " . signalBadge($a['stoch']['signal']) . " ({$a['stoch']['note']})\n\n";

    $sign = $a['total_score'] > 0 ? '+' : '';
    $msg .= "📌 *KESIMPULAN: " . signalBadge($a['conclusion']) . "* (Skor: `{$sign}{$a['total_score']}` dari 5)\n";

    if ($aiSummary) {
        $msg .= "\n🤖 *Ringkasan AI Assistant:*\n{$aiSummary}\n";
    }

    $msg .= "\n⚠️ _Disclaimer: Alat bantu analisis edukasi, bukan saran finansial._";
    return $msg;
}
