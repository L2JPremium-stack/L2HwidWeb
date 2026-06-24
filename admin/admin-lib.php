<?php

require_once __DIR__ . '/../includes/access-levels.php';

function adm_h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function adm_table_exists(PDO $pdo, string $table): bool
{
    static $cache = [];
    if (array_key_exists($table, $cache)) {
        return $cache[$table];
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema=DATABASE() AND table_name=?'
        );
        $stmt->execute([$table]);
        $cache[$table] = (int)$stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        $cache[$table] = false;
    }

    return $cache[$table];
}

function adm_count(PDO $pdo, string $sql, array $params = []): int
{
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function adm_rows(PDO $pdo, string $sql, array $params = []): array
{
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

function adm_online_timeout(array $config): int
{
    return max(60, (int)($config['hwid_monitor']['online_timeout_seconds'] ?? 120));
}

function adm_format_date($value, bool $seconds = false): string
{
    if ($value === null || $value === '') {
        return '-';
    }

    if (is_numeric($value)) {
        $timestamp = (int)$value;
        while ($timestamp > 9999999999) {
            $timestamp = (int)floor($timestamp / 1000);
        }
    } else {
        $timestamp = strtotime((string)$value);
    }

    return $timestamp ? date($seconds ? 'd/m/Y H:i:s' : 'd/m/Y H:i', $timestamp) : '-';
}

function adm_race_icon(int $raceId, int $sex, int $classId): string
{
    $mageIds = [
        10, 11, 12, 13, 14, 15, 16, 17,
        25, 26, 27, 28, 29, 30,
        38, 39, 40, 41, 42, 43,
        60, 61, 62, 63,
        105, 106, 107, 108, 109,
        114, 115, 116,
        121, 122, 123,
        126, 127,
    ];
    $races = [0 => 'human', 1 => 'elf', 2 => 'dark', 3 => 'orc', 4 => 'dwarf'];
    $race = $races[$raceId] ?? 'human';
    $gender = $sex === 1 ? 'female' : 'male';
    $base = '../assets/img/races/';

    if (in_array($race, ['human', 'orc'], true)) {
        return $base . $race . '_' . $gender . '_' .
            (in_array($classId, $mageIds, true) ? 'mage' : 'fighter') . '.jpg';
    }

    return $base . $race . '_' . $gender . '.jpg';
}

function adm_process_icon(string $name, string $publisher, string $category): string
{
    $normalized = strtolower($name . ' ' . $publisher);
    $brands = [
        'chrome' => 'fa-brands fa-chrome',
        'firefox' => 'fa-brands fa-firefox-browser',
        'msedge' => 'fa-brands fa-edge',
        'edge' => 'fa-brands fa-edge',
        'discord' => 'fa-brands fa-discord',
        'steam' => 'fa-brands fa-steam',
        'opera' => 'fa-brands fa-opera',
        'spotify' => 'fa-brands fa-spotify',
        'github' => 'fa-brands fa-github',
        'skype' => 'fa-brands fa-skype',
    ];

    foreach ($brands as $needle => $icon) {
        if (strpos($normalized, $needle) !== false) {
            return $icon;
        }
    }

    if (strpos($normalized, 'microsoft') !== false || $category === 'microsoft') {
        return 'fa-brands fa-windows';
    }
    if ($category === 'suspicious') {
        return 'fa-solid fa-triangle-exclamation';
    }
    if ($category === 'unsigned') {
        return 'fa-solid fa-file-shield';
    }

    return 'fa-solid fa-cube';
}

function adm_nav_counts(PDO $pdo, array $config): array
{
    $counts = [
        'withdrawals' => 0,
        'characters' => 0,
        'online' => 0,
        'banned' => 0,
    ];

    if (adm_table_exists($pdo, 'site_balance_withdrawals')) {
        $counts['withdrawals'] = adm_count(
            $pdo,
            "SELECT COUNT(*) FROM site_balance_withdrawals WHERE status='pending'"
        );
    }
    if (adm_table_exists($pdo, 'characters')) {
        $counts['characters'] = adm_count($pdo, 'SELECT COUNT(*) FROM characters');
    }
    if (adm_table_exists($pdo, 'hwid_sessions')) {
        $timeout = adm_online_timeout($config);
        $counts['online'] = adm_count(
            $pdo,
            "SELECT COUNT(DISTINCT device_id)
             FROM hwid_sessions
             WHERE active=1
               AND last_heartbeat >= DATE_SUB(NOW(), INTERVAL {$timeout} SECOND)"
        );
    }
    if (adm_table_exists($pdo, 'hwid_devices')) {
        $bannedDevices = adm_count(
            $pdo,
            'SELECT COUNT(*) FROM hwid_devices WHERE banned=1'
        );
        $bannedAccounts = adm_table_exists($pdo, 'accounts')
            ? adm_count(
                $pdo,
                'SELECT COUNT(*) FROM accounts WHERE access_level=?',
                [APP_ACCOUNT_BAN_ACCESS_LEVEL]
            )
            : 0;
        $counts['banned'] = $bannedDevices + $bannedAccounts;
    }

    return $counts;
}
