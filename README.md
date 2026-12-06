# Bot Telegram Analisa BTC/IDR Indodax (PHP + MySQL + Docker)

Proyek bot Telegram data mining harga BTC/IDR dari Indodax setiap 5 menit menggunakan PHP Native, TiDB Cloud (MySQL), Render (Docker Free Web Service), dan cron-job.org.

## Daftar File
- `Dockerfile` — Konfigurasi container PHP 8.3 + Apache + ekstensi `pdo_mysql` dan `curl` untuk Render.
- `database.sql` — Skema tabel `btc_ticks` dan `signal_logs`.
- `config.php` — Koneksi PDO SSL ke TiDB Cloud dan helper Telegram/HTTP.
- `indicators.php` — Perhitungan 5 indikator teknikal (RSI, MACD, EMA 9/21, Bollinger Bands, Stochastic) + sistem scoring.
- `seed_history.php` — Mengisi awal 100 candle 5 menit terakhir dari Indodax `history_v2`.
- `cron_mining.php` — Endpoint yang dipanggil `cron-job.org` setiap 5 menit untuk menyimpan ticker & log sinyal.
- `webhook.php` — Endpoint penerima pesan & tombol interaktif dari Telegram.
- `ai_helper.php` — Integrasi AI Assistant (Gemini API) untuk fitur `/tanya` dan ringkasan AI.
- `index.php` — Halaman status/health check server dan jumlah data di database.
