<?php

require __DIR__ . '/../db.php';
$config = require __DIR__ . '/../config.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/hwid-monitor-lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: hwid-online.php');
    exit;
}

$deviceId = max(0, (int)($_POST['device_id'] ?? 0));
$action = (string)($_POST['action'] ?? '');
$accountName = hm_limit($_POST['account_name'] ?? '', 45);
$reason = hm_limit($_POST['reason'] ?? '', 255);
$csrf = (string)($_POST['csrf_token'] ?? '');
$returnTo = (string)($_POST['return_to'] ?? '');
$returnTo = $returnTo === 'hwid-banned.php' ? 'hwid-banned.php' : '';

$legacyActions = [
    'ban' => 'ban_device_accounts',
    'unban' => 'unban_device_accounts',
];
$action = $legacyActions[$action] ?? $action;
$allowedActions = [
    'ban_account',
    'unban_account',
    'ban_device',
    'unban_device',
    'ban_device_accounts',
    'unban_device_accounts',
];

function hm_action_redirect($deviceId, $message, $returnTo = '')
{
    $target = $returnTo !== ''
        ? $returnTo . '?msg=' . rawurlencode($message)
        : 'hwid-player.php?device_id=' . (int)$deviceId .
            '&msg=' . rawurlencode($message);
    header('Location: ' . $target);
    exit;
}

if (!hm_csrf_valid('hwid_monitor_action', $csrf)) {
    hm_action_redirect($deviceId, 'csrf', $returnTo);
}
if ($deviceId <= 0 || !in_array($action, $allowedActions, true)) {
    header('Location: hwid-online.php');
    exit;
}
if ($reason === '') {
    hm_action_redirect($deviceId, 'reason_required', $returnTo);
}

$isAccountAction = in_array(
    $action,
    ['ban_account', 'unban_account'],
    true
);
if ($isAccountAction && $accountName === '') {
    hm_action_redirect($deviceId, 'account_required', $returnTo);
}

function hm_update_game_account_ban(PDO $pdo, array $accounts, bool $banned): void
{
    $normalized = [];
    foreach ($accounts as $account) {
        $account = strtolower(trim((string)$account));
        if ($account !== '') {
            $normalized[$account] = $account;
        }
    }

    if (!$normalized) {
        return;
    }

    $names = array_values($normalized);
    $placeholders = implode(',', array_fill(0, count($names), '?'));

    if ($banned) {
        $stmt = $pdo->prepare(
            "UPDATE accounts
             SET access_level=?
             WHERE LOWER(login) IN ({$placeholders})"
        );
        $stmt->execute(array_merge(
            [APP_ACCOUNT_BAN_ACCESS_LEVEL],
            $names
        ));
        return;
    }

    $stmt = $pdo->prepare(
        "UPDATE accounts
         SET access_level=0
         WHERE access_level=?
           AND LOWER(login) IN ({$placeholders})"
    );
    $stmt->execute(array_merge(
        [APP_ACCOUNT_BAN_ACCESS_LEVEL],
        $names
    ));
}

try {
    $pdo->beginTransaction();

    $deviceStmt = $pdo->prepare(
        "SELECT id, cpu, hdd, mac
         FROM hwid_devices
         WHERE id=?
         FOR UPDATE"
    );
    $deviceStmt->execute([$deviceId]);
    $device = $deviceStmt->fetch(PDO::FETCH_ASSOC);
    if (!$device) {
        $pdo->rollBack();
        header('Location: hwid-online.php');
        exit;
    }

    $hardwareMatch = hm_hardware_match(
        $device['cpu'],
        $device['hdd'],
        $device['mac']
    );
    $relatedStmt = $pdo->prepare(
        "SELECT id
         FROM hwid_devices
         WHERE id=? OR {$hardwareMatch['sql']}
         FOR UPDATE"
    );
    $relatedStmt->execute(array_merge(
        [$deviceId],
        $hardwareMatch['params']
    ));
    $relatedIds = array_values(array_unique(array_map(
        'intval',
        $relatedStmt->fetchAll(PDO::FETCH_COLUMN)
    )));
    if (!$relatedIds) {
        $relatedIds = [$deviceId];
    }

    $placeholders = implode(',', array_fill(0, count($relatedIds), '?'));
    $linkedAccountsStmt = $pdo->prepare(
        "SELECT DISTINCT account_name
         FROM (
            SELECT account_name
            FROM hwid_accounts
            WHERE device_id IN ({$placeholders})
            UNION
            SELECT account_name
            FROM hwid_sessions
            WHERE device_id IN ({$placeholders})
              AND account_name IS NOT NULL
              AND account_name<>''
         ) linked_accounts
         ORDER BY account_name"
    );
    $linkedAccountsStmt->execute(array_merge($relatedIds, $relatedIds));
    $linkedAccounts = array_values(array_filter(array_map(
        'strval',
        $linkedAccountsStmt->fetchAll(PDO::FETCH_COLUMN)
    )));

    if ($isAccountAction) {
        $canonicalAccount = '';
        foreach ($linkedAccounts as $linkedAccount) {
            if (strcasecmp($linkedAccount, $accountName) === 0) {
                $canonicalAccount = $linkedAccount;
                break;
            }
        }
        if ($canonicalAccount === '') {
            $pdo->rollBack();
            hm_action_redirect($deviceId, 'invalid_account', $returnTo);
        }
        $accountName = strtolower($canonicalAccount);
    }

    $banAccountStmt = $pdo->prepare(
        "INSERT INTO hwid_account_bans
            (account_name, device_id, reason, admin_name,
             active, banned_at, unbanned_at)
         VALUES (?, ?, ?, ?, 1, NOW(), NULL)
         ON DUPLICATE KEY UPDATE
            reason=VALUES(reason),
            admin_name=VALUES(admin_name),
            active=1,
            banned_at=NOW(),
            unbanned_at=NULL"
    );

    if ($action === 'ban_account') {
        $banAccountStmt->execute([
            $accountName,
            $deviceId,
            $reason,
            hm_admin_name(),
        ]);
        hm_update_game_account_ban($pdo, [$accountName], true);

        $sessionStmt = $pdo->prepare(
            "UPDATE hwid_sessions
             SET active=0
             WHERE LOWER(account_name)=LOWER(?) AND active=1"
        );
        $sessionStmt->execute([$accountName]);
    } elseif ($action === 'unban_account') {
        $accountUnbanStmt = $pdo->prepare(
            "UPDATE hwid_account_bans
             SET active=0, unbanned_at=NOW()
             WHERE LOWER(account_name)=LOWER(?) AND active=1"
        );
        $accountUnbanStmt->execute([$accountName]);
        hm_update_game_account_ban($pdo, [$accountName], false);
    } elseif ($action === 'ban_device' ||
        $action === 'ban_device_accounts') {
        $updateStmt = $pdo->prepare(
            "UPDATE hwid_devices
             SET banned=1
             WHERE id IN ({$placeholders})"
        );
        $updateStmt->execute($relatedIds);

        $sessionStmt = $pdo->prepare(
            "UPDATE hwid_sessions
             SET active=0
             WHERE device_id IN ({$placeholders}) AND active=1"
        );
        $sessionStmt->execute($relatedIds);

        if ($action === 'ban_device_accounts') {
            foreach ($linkedAccounts as $linkedAccount) {
                $banAccountStmt->execute([
                    strtolower($linkedAccount),
                    $deviceId,
                    $reason,
                    hm_admin_name(),
                ]);
            }
            hm_update_game_account_ban($pdo, $linkedAccounts, true);

            if ($linkedAccounts) {
                $accountPlaceholders = implode(
                    ',',
                    array_fill(0, count($linkedAccounts), '?')
                );
                $accountSessionStmt = $pdo->prepare(
                    "UPDATE hwid_sessions
                     SET active=0
                     WHERE account_name IN ({$accountPlaceholders})
                       AND active=1"
                );
                $accountSessionStmt->execute($linkedAccounts);
            }
        }
    } elseif ($action === 'unban_device' ||
        $action === 'unban_device_accounts') {
        $updateStmt = $pdo->prepare(
            "UPDATE hwid_devices
             SET banned=0
             WHERE id IN ({$placeholders})"
        );
        $updateStmt->execute($relatedIds);

        if ($action === 'unban_device_accounts' && $linkedAccounts) {
            $accountPlaceholders = implode(
                ',',
                array_fill(0, count($linkedAccounts), '?')
            );
            $accountUnbanStmt = $pdo->prepare(
                "UPDATE hwid_account_bans
                 SET active=0, unbanned_at=NOW()
                 WHERE account_name IN ({$accountPlaceholders})
                   AND active=1"
            );
            $accountUnbanStmt->execute($linkedAccounts);
            hm_update_game_account_ban($pdo, $linkedAccounts, false);
        }
    }

    $auditDetails = [];
    if ($accountName !== '') {
        $auditDetails[] = 'account=' . $accountName;
    }
    if (!$isAccountAction) {
        $auditDetails[] = 'hardware_ids=' . implode(',', $relatedIds);
    }
    if ($action === 'ban_device_accounts' ||
        $action === 'unban_device_accounts') {
        $auditDetails[] = 'linked_accounts=' . count($linkedAccounts);
    }

    $auditReason = $reason;
    if ($auditDetails) {
        $auditReason .= ' [' . implode('; ', $auditDetails) . ']';
    }

    $logStmt = $pdo->prepare(
        "INSERT INTO hwid_admin_actions
            (device_id, action_name, reason, admin_name, created_at)
         VALUES (?, ?, ?, ?, NOW())"
    );
    $logStmt->execute([
        $deviceId,
        $action,
        hm_limit($auditReason, 255),
        hm_admin_name(),
    ]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    exit('Nao foi possivel concluir a acao.');
}

$messages = [
    'ban_account' => 'account_banned',
    'unban_account' => 'account_unbanned',
    'ban_device' => 'device_banned',
    'unban_device' => 'device_unbanned',
    'ban_device_accounts' => 'all_banned',
    'unban_device_accounts' => 'all_unbanned',
];
hm_action_redirect($deviceId, $messages[$action], $returnTo);
