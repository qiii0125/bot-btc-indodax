CREATE DATABASE IF NOT EXISTS crypto_bot;
USE crypto_bot;

CREATE TABLE IF NOT EXISTS btc_ticks (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    server_time BIGINT NOT NULL,
    last_price DECIMAL(18, 2) NOT NULL,
    buy_price DECIMAL(18, 2) NOT NULL,
    sell_price DECIMAL(18, 2) NOT NULL,
    high_24h DECIMAL(18, 2) NOT NULL,
    low_24h DECIMAL(18, 2) NOT NULL,
    vol_btc DECIMAL(18, 8) DEFAULT 0,
    vol_idr DECIMAL(20, 2) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_server_time (server_time)
);

CREATE TABLE IF NOT EXISTS signal_logs (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    tick_id BIGINT NOT NULL,
    price DECIMAL(18, 2) NOT NULL,
    rsi_val DECIMAL(8, 2) NULL,
    macd_val DECIMAL(18, 2) NULL,
    macd_signal DECIMAL(18, 2) NULL,
    ema9_val DECIMAL(18, 2) NULL,
    ema21_val DECIMAL(18, 2) NULL,
    bb_upper DECIMAL(18, 2) NULL,
    bb_middle DECIMAL(18, 2) NULL,
    bb_lower DECIMAL(18, 2) NULL,
    stoch_k DECIMAL(8, 2) NULL,
    stoch_d DECIMAL(8, 2) NULL,
    total_score INT NOT NULL,
    conclusion VARCHAR(20) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_created_at (created_at)
);
