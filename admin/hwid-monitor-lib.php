<?php

require_once __DIR__ . '/../includes/access-levels.php';

function hm_h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function hm_limit($value, $max)
{
    $value = trim((string)$value);
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max, 'UTF-8');
    }
    return substr($value, 0, $max);
}

function hm_json_response($status, array $payload)
{
    http_response_code((int)$status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function hm_client_secret(array $config)
{
    $secret = '';
    if (!empty($config['hwid_monitor']['client_secret'])) {
        $secret = (string)$config['hwid_monitor']['client_secret'];
    } elseif (!empty($config['hwid']['secret'])) {
        $secret = (string)$config['hwid']['secret'];
    } else {
        $secret = (string)getenv('L2_HWID_MONITOR_SECRET');
    }

    if ($secret === '' || $secret === 'COLOQUE_A_MESMA_CHAVE_DO_HWID') {
        return '';
    }
    return $secret;
}

function hm_normalize_name($value)
{
    $value = preg_replace('/\.exe$/i', '', trim((string)$value));
    $value = strtolower($value);
    return preg_replace('/[^a-z0-9]+/', '', $value);
}

function hm_hardware_match($cpu, $hdd, $mac, $alias = '')
{
    $prefix = $alias !== '' ? $alias . '.' : '';
    $parts = [
        'cpu' => strtolower(trim((string)$cpu)),
        'hdd' => strtolower(trim((string)$hdd)),
        'mac' => strtolower(trim((string)$mac)),
    ];
    $pairs = [
        ['cpu', 'hdd'],
        ['cpu', 'mac'],
        ['hdd', 'mac'],
    ];
    $conditions = [];
    $params = [];

    foreach ($pairs as $pair) {
        $first = $parts[$pair[0]];
        $second = $parts[$pair[1]];
        if (!hm_usable_hardware_part($first) ||
            !hm_usable_hardware_part($second)) {
            continue;
        }

        $conditions[] = '(' . $prefix . $pair[0] . '=? AND ' .
            $prefix . $pair[1] . '=?)';
        $params[] = $first;
        $params[] = $second;
    }

    return [
        'sql' => $conditions ? '(' . implode(' OR ', $conditions) . ')' : '0=1',
        'params' => $params,
    ];
}

function hm_usable_hardware_part($value)
{
    $value = strtolower(trim((string)$value));
    return $value !== '' &&
        strpos($value, 'fail') === false &&
        $value !== 'unknown';
}

function hm_load_rules(PDO $pdo)
{
    try {
        $stmt = $pdo->query(
            "SELECT pattern, match_type, risk_score, label
             FROM hwid_process_rules
             WHERE enabled=1
             ORDER BY risk_score DESC, id ASC"
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

function hm_rule_matches($name, array $rule)
{
    $normalizedName = hm_normalize_name($name);
    $normalizedPattern = hm_normalize_name($rule['pattern'] ?? '');
    if ($normalizedName === '' || $normalizedPattern === '') {
        return false;
    }

    $type = (string)($rule['match_type'] ?? 'contains');
    if ($type === 'exact') {
        return $normalizedName === $normalizedPattern;
    }
    if ($type === 'fuzzy') {
        $distance = levenshtein($normalizedName, $normalizedPattern);
        $limit = strlen($normalizedPattern) >= 8 ? 2 : 1;
        return $distance <= $limit;
    }
    return strpos($normalizedName, $normalizedPattern) !== false;
}

function hm_classify_process(array $process, array $rules)
{
    $name = (string)($process['name'] ?? '');
    $publisher = trim((string)($process['publisher'] ?? ''));
    $signed = !empty($process['signed']);
    $riskScore = 0;
    $reasons = [];

    foreach ($rules as $rule) {
        if (!hm_rule_matches($name, $rule)) {
            continue;
        }

        $score = max(0, min(100, (int)($rule['risk_score'] ?? 0)));
        if ($score > $riskScore) {
            $riskScore = $score;
        }
        $label = trim((string)($rule['label'] ?? 'Regra de nome suspeito'));
        if ($label !== '') {
            $reasons[] = $label;
        }
    }

    if (!empty($process['local_suspicious'])) {
        $riskScore = max($riskScore, 75);
        $reasons[] = 'Sinal local do anti-cheat';
    }

    $isMicrosoft = ($signed && stripos($publisher, 'microsoft') !== false) ||
        hm_known_windows_process($name);
    if ($riskScore >= 70) {
        $category = 'suspicious';
    } elseif ($isMicrosoft) {
        $category = 'microsoft';
        if (!$signed && $publisher === '') {
            $riskScore = min($riskScore, 5);
            $reasons[] = 'Nome exato de processo padrao do Windows; fornecedor indisponivel';
        }
    } elseif ($signed) {
        $category = 'trusted';
    } else {
        $category = 'unsigned';
        $riskScore = max($riskScore, $publisher === '' ? 20 : 15);
        $reasons[] = $publisher === ''
            ? 'Sem fornecedor e sem assinatura confiavel'
            : 'Sem assinatura digital confiavel';
    }

    $reasons = array_values(array_unique($reasons));
    return [
        'category' => $category,
        'risk_score' => $riskScore,
        'risk_reason' => hm_limit(implode('; ', $reasons), 255),
    ];
}

function hm_known_windows_process($name)
{
    static $known = [
        'aggregatorhost',
        'applicationframehost',
        'audiodg',
        'conhost',
        'csrss',
        'ctfmon',
        'dllhost',
        'dwm',
        'explorer',
        'fontdrvhost',
        'lsass',
        'memorycompression',
        'mousocoreworker',
        'msmpeng',
        'registry',
        'runtimebroker',
        'searchhost',
        'securityhealthservice',
        'services',
        'shellexperiencehost',
        'sihost',
        'smss',
        'spoolsv',
        'startmenuexperiencehost',
        'svchost',
        'system',
        'systemsettings',
        'taskhostw',
        'textinputhost',
        'useroobebroker',
        'wininit',
        'winlogon',
        'wmiprvse',
    ];

    return in_array(hm_normalize_name($name), $known, true);
}

function hm_category_label($category)
{
    $labels = [
        'microsoft' => 'Microsoft / Sistema',
        'trusted' => 'Assinado',
        'unsigned' => 'Sem assinatura',
        'suspicious' => 'Suspeito',
    ];
    return $labels[$category] ?? 'Outro';
}

function hm_admin_name()
{
    foreach (['admin_login', 'account', 'login', 'username'] as $key) {
        if (!empty($_SESSION[$key])) {
            return hm_limit($_SESSION[$key], 64);
        }
    }
    return 'admin';
}

function hm_csrf_token($scope)
{
    if (function_exists('app_csrf_token')) {
        return app_csrf_token($scope);
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['hm_csrf'][$scope])) {
        $_SESSION['hm_csrf'][$scope] = bin2hex(random_bytes(24));
    }
    return $_SESSION['hm_csrf'][$scope];
}

function hm_csrf_valid($scope, $token)
{
    return hash_equals(hm_csrf_token($scope), (string)$token);
}

function hm_character_name(PDO $pdo, $account)
{
    try {
        $stmt = $pdo->prepare(
            "SELECT char_name
             FROM characters
             WHERE account_name=? AND online=1
             ORDER BY lastAccess DESC
             LIMIT 1"
        );
        $stmt->execute([$account]);
        $name = $stmt->fetchColumn();
        return $name !== false ? (string)$name : '';
    } catch (Throwable $e) {
        try {
            $stmt = $pdo->prepare(
                "SELECT char_name
                 FROM characters
                 WHERE account_name=? AND online=1
                 LIMIT 1"
            );
            $stmt->execute([$account]);
            $name = $stmt->fetchColumn();
            return $name !== false ? (string)$name : '';
        } catch (Throwable $ignored) {
            return '';
        }
    }
}

function hm_format_date($value)
{
    if (!$value) {
        return '-';
    }
    $timestamp = strtotime((string)$value);
    return $timestamp ? date('d/m/Y H:i:s', $timestamp) : '-';
}
