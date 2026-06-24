<?php

function adminWithdrawEnsureSchema(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `site_balance_withdrawals` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `account` VARCHAR(64) NOT NULL,
          `amount_balance` INT UNSIGNED NOT NULL,
          `amount_brl` DECIMAL(10,2) NOT NULL,
          `pix_key_type` ENUM('cpf','cnpj','email','phone','random') NOT NULL DEFAULT 'random',
          `pix_key` VARCHAR(140) NOT NULL,
          `status` ENUM('pending','processing','paid','rejected','cancelled','api_error') NOT NULL DEFAULT 'pending',
          `admin_note` VARCHAR(255) DEFAULT NULL,
          `processed_by` VARCHAR(64) DEFAULT NULL,
          `payout_provider` VARCHAR(32) DEFAULT NULL,
          `payout_reference` VARCHAR(120) DEFAULT NULL,
          `payout_response` MEDIUMTEXT DEFAULT NULL,
          `ip` VARCHAR(45) DEFAULT NULL,
          `created_at` INT UNSIGNED NOT NULL,
          `updated_at` INT UNSIGNED DEFAULT NULL,
          `paid_at` INT UNSIGNED DEFAULT NULL,
          PRIMARY KEY (`id`),
          KEY `idx_account_status` (`account`, `status`),
          KEY `idx_status_created` (`status`, `created_at`),
          KEY `idx_created_at` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    try {
        $pdo->exec("
            ALTER TABLE `site_balance_withdrawals`
            MODIFY `status` ENUM('pending','processing','paid','rejected','cancelled','api_error') NOT NULL DEFAULT 'pending'
        ");
    } catch (Throwable $ignored) {
    }

    $columns = [
        'processed_by' => "ALTER TABLE `site_balance_withdrawals` ADD `processed_by` VARCHAR(64) DEFAULT NULL AFTER `admin_note`",
        'payout_provider' => "ALTER TABLE `site_balance_withdrawals` ADD `payout_provider` VARCHAR(32) DEFAULT NULL AFTER `processed_by`",
        'payout_reference' => "ALTER TABLE `site_balance_withdrawals` ADD `payout_reference` VARCHAR(120) DEFAULT NULL AFTER `payout_provider`",
        'payout_response' => "ALTER TABLE `site_balance_withdrawals` ADD `payout_response` MEDIUMTEXT DEFAULT NULL AFTER `payout_reference`",
    ];

    foreach ($columns as $column => $sql) {
        if (!adminWithdrawColumnExists($pdo, $column)) {
            try {
                $pdo->exec($sql);
            } catch (Throwable $ignored) {
            }
        }
    }
}

function adminWithdrawColumnExists(PDO $pdo, string $column): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'site_balance_withdrawals'
          AND COLUMN_NAME = ?
    ");
    $stmt->execute([$column]);
    return (int)$stmt->fetchColumn() > 0;
}

function adminWithdrawMaskPixKey(string $type, string $key): string
{
    if ($type === 'cpf') {
        return substr($key, 0, 3) . '.***.***-' . substr($key, -2);
    }

    if ($type === 'cnpj') {
        return substr($key, 0, 2) . '.***.***/****-' . substr($key, -2);
    }

    if ($type === 'email') {
        [$name, $domain] = array_pad(explode('@', $key, 2), 2, '');
        return substr($name, 0, 2) . '***@' . $domain;
    }

    if ($type === 'phone') {
        return substr($key, 0, 4) . '*****' . substr($key, -2);
    }

    return substr($key, 0, 4) . '...' . substr($key, -4);
}

function adminWithdrawStatusLabel(string $status): string
{
    $labels = [
        'pending' => 'Pendente',
        'processing' => 'Processando',
        'paid' => 'Pago',
        'rejected' => 'Recusado',
        'cancelled' => 'Cancelado',
        'api_error' => 'Erro API',
    ];

    return $labels[$status] ?? 'Pendente';
}

function adminWithdrawGoBack(string $code, string $status = 'pending'): void
{
    header('Location: withdrawals.php?status=' . urlencode($status) . '&msg=' . urlencode($code));
    exit;
}

function adminWithdrawLog(PDO $pdo, string $ip, string $account, string $action, string $details): void
{
    $stmt = $pdo->prepare("
        INSERT INTO site_log (ip, account, action, details, time)
        VALUES (?, ?, ?, ?, UNIX_TIMESTAMP())
    ");
    $stmt->execute([$ip, $account, $action, $details]);
}

function adminWithdrawPayoutApi(array $config, array $withdrawal, string $adminUser): array
{
    $apiCfg = $config['balance_withdrawal']['payout_api'] ?? [];
    if (empty($apiCfg['enabled'])) {
        return ['ok' => false, 'code' => 'api_disabled', 'message' => 'Payout API desligada no config.php.'];
    }

    $endpoint = trim((string)($apiCfg['endpoint'] ?? ''));
    $token = trim((string)($apiCfg['access_token'] ?? ''));
    if ($endpoint === '' || $token === '') {
        return ['ok' => false, 'code' => 'api_config', 'message' => 'Endpoint/token da Payout API nao configurados.'];
    }

    $payload = [
        'external_reference' => 'withdrawal_' . (int)$withdrawal['id'],
        'amount' => (float)$withdrawal['amount_brl'],
        'currency' => 'BRL',
        'description' => 'Saque Pix ' . (int)$withdrawal['id'] . ' - ' . (string)$withdrawal['account'],
        'pix_key_type' => (string)$withdrawal['pix_key_type'],
        'pix_key' => (string)$withdrawal['pix_key'],
        'metadata' => [
            'account' => (string)$withdrawal['account'],
            'amount_balance' => (int)$withdrawal['amount_balance'],
            'approved_by' => $adminUser,
        ],
    ];

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
            'X-Idempotency-Key: withdrawal-' . (int)$withdrawal['id'],
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_TIMEOUT => max(5, (int)($apiCfg['timeout'] ?? 20)),
    ]);

    $body = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno) {
        return ['ok' => false, 'code' => 'curl', 'message' => $error, 'raw' => ''];
    }

    $json = json_decode((string)$body, true);
    if ($code < 200 || $code >= 300) {
        $message = is_array($json) ? (string)($json['message'] ?? $json['error'] ?? $body) : (string)$body;
        return ['ok' => false, 'code' => 'http_' . $code, 'message' => $message, 'raw' => (string)$body];
    }

    $reference = '';
    if (is_array($json)) {
        $reference = (string)($json['id'] ?? $json['reference'] ?? $json['payout_id'] ?? '');
    }

    if ($reference === '') {
        $reference = 'api_' . (int)$withdrawal['id'];
    }

    return [
        'ok' => true,
        'reference' => $reference,
        'raw' => (string)$body,
    ];
}
