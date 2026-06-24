CREATE TABLE IF NOT EXISTS hwid_process_reports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    session_id INT NOT NULL,
    device_id INT NOT NULL,
    account_name VARCHAR(45) NOT NULL,
    client_version VARCHAR(24) NOT NULL DEFAULT '',
    process_consent TINYINT(1) NOT NULL DEFAULT 0,
    process_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    foreground_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    suspicious_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    reported_at DATETIME NOT NULL,
    client_ip VARCHAR(45) NOT NULL DEFAULT '',
    nonce CHAR(32) NOT NULL,
    payload_hash CHAR(64) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_hwid_report_nonce (nonce),
    KEY idx_hwid_report_device_time (device_id, reported_at),
    KEY idx_hwid_report_account_time (account_name, reported_at),
    KEY idx_hwid_report_session (session_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hwid_process_entries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    report_id BIGINT UNSIGNED NOT NULL,
    process_name VARCHAR(190) NOT NULL,
    display_name VARCHAR(190) NOT NULL DEFAULT '',
    publisher VARCHAR(190) NOT NULL DEFAULT '',
    sha256 CHAR(64) NULL,
    signed_trusted TINYINT(1) NOT NULL DEFAULT 0,
    is_foreground TINYINT(1) NOT NULL DEFAULT 0,
    instance_count SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    category VARCHAR(24) NOT NULL,
    risk_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
    risk_reason VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY idx_hwid_entry_report_category (report_id, category),
    KEY idx_hwid_entry_risk (report_id, risk_score),
    KEY idx_hwid_entry_hash (sha256)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hwid_process_rules (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pattern VARCHAR(120) NOT NULL,
    match_type ENUM('exact', 'contains', 'fuzzy') NOT NULL DEFAULT 'contains',
    risk_score TINYINT UNSIGNED NOT NULL DEFAULT 80,
    label VARCHAR(160) NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_hwid_rule (pattern, match_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hwid_admin_actions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id INT NOT NULL,
    action_name VARCHAR(24) NOT NULL,
    reason VARCHAR(255) NOT NULL DEFAULT '',
    admin_name VARCHAR(64) NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_hwid_admin_device_time (device_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hwid_account_bans (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    account_name VARCHAR(45) NOT NULL,
    device_id INT NOT NULL,
    reason VARCHAR(255) NOT NULL DEFAULT '',
    admin_name VARCHAR(64) NOT NULL DEFAULT '',
    active TINYINT(1) NOT NULL DEFAULT 1,
    banned_at DATETIME NOT NULL,
    unbanned_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_hwid_account_device (account_name, device_id),
    KEY idx_hwid_account_active (account_name, active),
    KEY idx_hwid_account_device_active (device_id, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO hwid_process_rules
    (pattern, match_type, risk_score, label)
VALUES
    ('cheatengine', 'contains', 100, 'Nome associado ao Cheat Engine'),
    ('cheatengine', 'fuzzy', 90, 'Nome semelhante ao Cheat Engine'),
    ('l2phx', 'contains', 100, 'Nome associado ao L2PHX'),
    ('l2walker', 'contains', 100, 'Nome associado ao L2Walker'),
    ('l2tower', 'contains', 100, 'Nome associado ao L2Tower'),
    ('adrenaline', 'contains', 95, 'Nome associado ao Adrenaline'),
    ('adrenalin', 'contains', 90, 'Nome semelhante ao Adrenaline'),
    ('x64dbg', 'contains', 85, 'Depurador x64dbg aberto'),
    ('x32dbg', 'contains', 85, 'Depurador x32dbg aberto'),
    ('ollydbg', 'contains', 85, 'Depurador OllyDbg aberto'),
    ('processhacker', 'contains', 75, 'Process Hacker aberto'),
    ('httpdebugger', 'contains', 80, 'HTTP Debugger aberto'),
    ('packeteditor', 'contains', 90, 'Editor de pacotes identificado'),
    ('memoryviewer', 'contains', 80, 'Visualizador de memoria identificado');
