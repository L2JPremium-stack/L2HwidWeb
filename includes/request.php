<?php

function app_normalize_ip(string $ip): ?string
{
    $ip = trim($ip);
    if ($ip === '') {
        return null;
    }

    if ($ip[0] === '[') {
        $end = strpos($ip, ']');
        if ($end !== false) {
            $ip = substr($ip, 1, $end - 1);
        }
    } elseif (substr_count($ip, ':') === 1 && strpos($ip, '.') !== false) {
        [$host] = explode(':', $ip, 2);
        $ip = $host;
    }

    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
}

function app_ip_in_cidr(string $ip, string $cidr): bool
{
    if (strpos($cidr, '/') === false) {
        return $ip === $cidr;
    }

    [$network, $bits] = explode('/', $cidr, 2);
    $networkBin = @inet_pton($network);
    $ipBin = @inet_pton($ip);
    $bits = (int)$bits;

    if ($networkBin === false || $ipBin === false || strlen($networkBin) !== strlen($ipBin)) {
        return false;
    }

    $bytes = intdiv($bits, 8);
    $remainder = $bits % 8;

    if ($bytes > 0 && substr($networkBin, 0, $bytes) !== substr($ipBin, 0, $bytes)) {
        return false;
    }

    if ($remainder === 0) {
        return true;
    }

    $mask = (0xff << (8 - $remainder)) & 0xff;
    return (ord($networkBin[$bytes]) & $mask) === (ord($ipBin[$bytes]) & $mask);
}

function app_remote_addr_is_trusted(?array $config, string $remoteAddr): bool
{
    $trusted = $config['request']['trusted_proxies'] ?? ['127.0.0.1', '::1'];
    if (!is_array($trusted)) {
        return false;
    }

    foreach ($trusted as $entry) {
        $entry = trim((string)$entry);
        if ($entry === '') {
            continue;
        }

        if (strpos($entry, '/') !== false) {
            if (app_ip_in_cidr($remoteAddr, $entry)) {
                return true;
            }
            continue;
        }

        $trustedIp = app_normalize_ip($entry);
        if ($trustedIp !== null && $remoteAddr === $trustedIp) {
            return true;
        }
    }

    return false;
}

function app_first_header_ip(string $value): ?string
{
    foreach (explode(',', $value) as $part) {
        $ip = app_normalize_ip($part);
        if ($ip !== null) {
            return $ip;
        }
    }

    return null;
}

function app_client_ip(?array $config = null): string
{
    $remoteAddr = app_normalize_ip((string)($_SERVER['REMOTE_ADDR'] ?? '')) ?? '0.0.0.0';

    if (!app_remote_addr_is_trusted($config, $remoteAddr)) {
        return $remoteAddr;
    }

    $headers = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_REAL_IP',
        'HTTP_CLIENT_IP',
    ];

    foreach ($headers as $header) {
        $value = (string)($_SERVER[$header] ?? '');
        if ($value === '') {
            continue;
        }

        $ip = app_first_header_ip($value);
        if ($ip !== null) {
            return $ip;
        }
    }

    return $remoteAddr;
}

function app_csrf_key(string $scope): string
{
    $scope = preg_replace('/[^a-zA-Z0-9_]/', '_', $scope) ?: 'default';
    return 'csrf_' . $scope;
}

function app_csrf_token(string $scope): string
{
    $key = app_csrf_key($scope);

    if (empty($_SESSION[$key]) || !is_string($_SESSION[$key])) {
        $_SESSION[$key] = bin2hex(random_bytes(32));
    }

    return $_SESSION[$key];
}

function app_verify_csrf(string $scope, ?string $token = null): bool
{
    $key = app_csrf_key($scope);
    $expected = $_SESSION[$key] ?? '';

    if (!is_string($expected) || $expected === '') {
        return false;
    }

    if ($token === null) {
        $token = (string)($_POST['csrf_token'] ?? '');
    }

    return hash_equals($expected, (string)$token);
}
