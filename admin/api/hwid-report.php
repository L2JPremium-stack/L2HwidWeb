<?php

require __DIR__ . '/../../db.php';
$config = require __DIR__ . '/../../config.php';
require __DIR__ . '/../hwid-monitor-lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    hm_json_response(405, ['ok' => false, 'error' => 'method_not_allowed']);
}

$contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($contentLength <= 0 || $contentLength > 524288) {
    hm_json_response(413, ['ok' => false, 'error' => 'payload_size']);
}

$rawBody = file_get_contents('php://input');
if (!is_string($rawBody) || $rawBody === '') {
    hm_json_response(400, ['ok' => false, 'error' => 'empty_body']);
}

$timestamp = (string)($_SERVER['HTTP_X_L2_TIMESTAMP'] ?? '');
$nonce = strtolower((string)($_SERVER['HTTP_X_L2_NONCE'] ?? ''));
$providedSignature = strtolower((string)($_SERVER['HTTP_X_L2_SIGNATURE'] ?? ''));
$secret = hm_client_secret($config);

if ($secret === '') {
    hm_json_response(503, ['ok' => false, 'error' => 'server_not_configured']);
}
if (!ctype_digit($timestamp) || abs(time() - (int)$timestamp) > 120) {
    hm_json_response(401, ['ok' => false, 'error' => 'expired_request']);
}
if (!preg_match('/^[a-f0-9]{32}$/', $nonce)) {
    hm_json_response(401, ['ok' => false, 'error' => 'invalid_nonce']);
}
if (!preg_match('/^[a-f0-9]{64}$/', $providedSignature)) {
    hm_json_response(401, ['ok' => false, 'error' => 'invalid_signature']);
}

$expectedSignature = hash_hmac(
    'sha256',
    $timestamp . "\n" . $nonce . "\n" . $rawBody,
    $secret
);
if (!hash_equals($expectedSignature, $providedSignature)) {
    hm_json_response(401, ['ok' => false, 'error' => 'signature_mismatch']);
}

$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    hm_json_response(400, ['ok' => false, 'error' => 'invalid_json']);
}

$cpu = strtolower(hm_limit($payload['cpu'] ?? '', 64));
$hdd = strtolower(hm_limit($payload['hdd'] ?? '', 64));
$mac = strtolower(hm_limit($payload['mac'] ?? '', 64));
$clientVersion = hm_limit($payload['client_version'] ?? '', 24);
$statusOnly = !empty($payload['status_only']);
$processConsent = !empty($payload['process_consent']) ? 1 : 0;
$processes = isset($payload['processes']) && is_array($payload['processes'])
    ? array_slice($payload['processes'], 0, 256)
    : [];

if ($cpu === '' || $hdd === '' || $mac === '') {
    hm_json_response(422, ['ok' => false, 'error' => 'invalid_hwid']);
}

$hardwareMatch = hm_hardware_match($cpu, $hdd, $mac);
$banStmt = $pdo->prepare(
    "SELECT id
     FROM hwid_devices
     WHERE banned=1 AND {$hardwareMatch['sql']}
     LIMIT 1"
);
$banStmt->execute($hardwareMatch['params']);
if ($banStmt->fetchColumn()) {
    hm_json_response(403, ['ok' => false, 'banned' => true]);
}

$deviceStmt = $pdo->prepare(
    "SELECT id, banned
     FROM hwid_devices
     WHERE cpu=? AND hdd=? AND mac=?
     LIMIT 1"
);
$deviceStmt->execute([$cpu, $hdd, $mac]);
$device = $deviceStmt->fetch(PDO::FETCH_ASSOC);

if (!$device) {
    hm_json_response(404, ['ok' => false, 'error' => 'device_not_registered']);
}
$deviceId = (int)$device['id'];
if ($statusOnly) {
    hm_json_response(200, [
        'ok' => true,
        'banned' => false,
        'status_only' => true,
    ]);
}

$sessionStmt = $pdo->prepare(
    "SELECT id, account_name
     FROM hwid_sessions
     WHERE device_id=? AND active=1
     ORDER BY id DESC
     LIMIT 1"
);
$sessionStmt->execute([$deviceId]);
$session = $sessionStmt->fetch(PDO::FETCH_ASSOC);

if (!$session) {
    hm_json_response(409, ['ok' => false, 'error' => 'active_session_not_found']);
}

$sessionAccount = (string)$session['account_name'];
$accountBanStmt = $pdo->prepare(
    "SELECT
        EXISTS(
          SELECT 1 FROM accounts a
          WHERE LOWER(a.login)=LOWER(?)
            AND a.access_level=?
        ) AS access_banned,
        EXISTS(
          SELECT 1 FROM hwid_account_bans hb
          WHERE LOWER(hb.account_name)=LOWER(?)
            AND hb.active=1
        ) AS hwid_banned"
);
$accountBanStmt->execute([
    $sessionAccount,
    APP_ACCOUNT_BAN_ACCESS_LEVEL,
    $sessionAccount,
]);
$accountBan = $accountBanStmt->fetch(PDO::FETCH_ASSOC) ?: [];
if (!empty($accountBan['access_banned']) || !empty($accountBan['hwid_banned'])) {
    $closeSessionStmt = $pdo->prepare(
        "UPDATE hwid_sessions SET active=0 WHERE id=?"
    );
    $closeSessionStmt->execute([(int)$session['id']]);
    hm_json_response(403, [
        'ok' => false,
        'banned' => true,
        'ban_scope' => 'account',
    ]);
}

$rules = hm_load_rules($pdo);
$classified = [];
$foregroundCount = 0;
$suspiciousCount = 0;

foreach ($processes as $process) {
    if (!is_array($process)) {
        continue;
    }

    $name = hm_limit($process['name'] ?? '', 190);
    if ($name === '') {
        continue;
    }

    $item = [
        'name' => $name,
        'display_name' => hm_limit($process['display_name'] ?? '', 190),
        'publisher' => hm_limit($process['publisher'] ?? '', 190),
        'sha256' => strtolower(hm_limit($process['sha256'] ?? '', 64)),
        'signed' => !empty($process['signed']) ? 1 : 0,
        'foreground' => !empty($process['foreground']) ? 1 : 0,
        'local_suspicious' => !empty($process['local_suspicious']) ? 1 : 0,
        'instances' => max(1, min(999, (int)($process['instances'] ?? 1))),
    ];

    if ($item['sha256'] !== '' &&
        !preg_match('/^[a-f0-9]{64}$/', $item['sha256'])) {
        $item['sha256'] = '';
    }

    $classification = hm_classify_process($item, $rules);
    $item = array_merge($item, $classification);
    $classified[] = $item;

    if ($item['foreground']) {
        $foregroundCount++;
    }
    if ($item['risk_score'] >= 70) {
        $suspiciousCount++;
    }
}

try {
    $pdo->beginTransaction();

    $reportStmt = $pdo->prepare(
        "INSERT INTO hwid_process_reports
            (session_id, device_id, account_name, client_version,
             process_consent, process_count, foreground_count,
             suspicious_count, reported_at, client_ip, nonce, payload_hash)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?)"
    );
    $reportStmt->execute([
        (int)$session['id'],
        $deviceId,
        (string)$session['account_name'],
        $clientVersion,
        $processConsent,
        count($classified),
        $foregroundCount,
        $suspiciousCount,
        hm_limit($_SERVER['REMOTE_ADDR'] ?? '', 45),
        $nonce,
        hash('sha256', $rawBody),
    ]);
    $reportId = (int)$pdo->lastInsertId();

    $processStmt = $pdo->prepare(
        "INSERT INTO hwid_process_entries
            (report_id, process_name, display_name, publisher, sha256,
             signed_trusted, is_foreground, instance_count, category,
             risk_score, risk_reason)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    foreach ($classified as $item) {
        $processStmt->execute([
            $reportId,
            $item['name'],
            $item['display_name'],
            $item['publisher'],
            $item['sha256'] !== '' ? $item['sha256'] : null,
            $item['signed'],
            $item['foreground'],
            $item['instances'],
            $item['category'],
            $item['risk_score'],
            $item['risk_reason'],
        ]);
    }

    $heartbeatStmt = $pdo->prepare(
        "UPDATE hwid_sessions
         SET last_heartbeat=NOW()
         WHERE id=? AND active=1"
    );
    $heartbeatStmt->execute([(int)$session['id']]);

    $deviceUpdateStmt = $pdo->prepare(
        "UPDATE hwid_devices SET last_seen=NOW() WHERE id=?"
    );
    $deviceUpdateStmt->execute([$deviceId]);

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ((string)$e->getCode() === '23000') {
        hm_json_response(409, ['ok' => false, 'error' => 'replayed_request']);
    }
    hm_json_response(500, ['ok' => false, 'error' => 'database_error']);
}

hm_json_response(200, [
    'ok' => true,
    'banned' => false,
    'report_id' => $reportId,
    'next_report_seconds' => 60,
]);
