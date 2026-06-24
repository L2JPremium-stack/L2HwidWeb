<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

session_start();
require 'db.php';
$config = require 'config.php';

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

function withdrawBack(string $code): void
{
    header('Location: panel.php?withdraw_error=' . urlencode($code) . '#withdraw-card');
    exit;
}

function withdrawSuccess(): void
{
    header('Location: panel.php?withdraw_success=1#withdraw-card');
    exit;
}

function withdrawOnlyDigits(string $value): string
{
    return preg_replace('/\D+/', '', $value) ?? '';
}

function withdrawParseMoney(string $value): ?float
{
    $value = trim(str_replace(' ', '', $value));
    if ($value === '') {
        return null;
    }

    if (!preg_match('/^\d{1,8}([,.]\d{1,2})?$/', $value)) {
        return null;
    }

    return round((float)str_replace(',', '.', $value), 2);
}

function withdrawNormalizePixKey(string $type, string $key): ?string
{
    $key = trim($key);
    if ($key === '') {
        return null;
    }

    if ($type === 'cpf') {
        $digits = withdrawOnlyDigits($key);
        return strlen($digits) === 11 ? $digits : null;
    }

    if ($type === 'cnpj') {
        $digits = withdrawOnlyDigits($key);
        return strlen($digits) === 14 ? $digits : null;
    }

    if ($type === 'phone') {
        $digits = withdrawOnlyDigits($key);
        if (strlen($digits) < 10 || strlen($digits) > 13) {
            return null;
        }
        return '+' . $digits;
    }

    if ($type === 'email') {
        return filter_var($key, FILTER_VALIDATE_EMAIL) ? $key : null;
    }

    if ($type === 'random') {
        if (strlen($key) < 16 || strlen($key) > 140) {
            return null;
        }

        return preg_match('/^[A-Za-z0-9._@+\-]+$/', $key) ? $key : null;
    }

    return null;
}

function withdrawMaskPixKey(string $type, string $key): string
{
    if ($type === 'cpf') {
        return substr($key, 0, 3) . '.***.***-' . substr($key, -2);
    }

    if ($type === 'cnpj') {
        return substr($key, 0, 2) . '.***.***/****-' . substr($key, -2);
    }

    if ($type === 'email') {
        [$user, $domain] = array_pad(explode('@', $key, 2), 2, '');
        return substr($user, 0, 2) . '***@' . $domain;
    }

    if ($type === 'phone') {
        return substr($key, 0, 4) . '*****' . substr($key, -2);
    }

    return substr($key, 0, 4) . '...' . substr($key, -4);
}

function withdrawEnsureTable(PDO $pdo): void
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
}

$cfg = $config['balance_withdrawal'] ?? [];
if (empty($cfg['enabled'])) {
    withdrawBack('disabled');
}

if (!app_verify_csrf('balance_withdrawal')) {
    withdrawBack('csrf');
}

$allowedTypes = ['cpf', 'cnpj', 'email', 'phone', 'random'];
$pixType = (string)($_POST['pix_key_type'] ?? 'random');
if (!in_array($pixType, $allowedTypes, true)) {
    withdrawBack('pix');
}

$amountBrl = withdrawParseMoney((string)($_POST['amount_brl'] ?? ''));
if ($amountBrl === null) {
    withdrawBack('amount');
}

$pixKey = withdrawNormalizePixKey($pixType, (string)($_POST['pix_key'] ?? ''));
if ($pixKey === null) {
    withdrawBack('pix');
}

if ((string)($_POST['confirm_withdrawal'] ?? '') !== '1') {
    withdrawBack('confirm');
}

$minReais = max(0.01, (float)($cfg['min_reais'] ?? 1.00));
$maxReais = max($minReais, (float)($cfg['max_reais'] ?? 500.00));
$balancePerReal = max(1, (int)($cfg['site_balance_per_real'] ?? ($config['donation']['coins_per_real'] ?? 1)));
$allowMultiplePending = !empty($cfg['allow_multiple_pending']);

if ($amountBrl < $minReais || $amountBrl > $maxReais) {
    withdrawBack('amount');
}

$amountBalance = (int)ceil($amountBrl * $balancePerReal);
$user = (string)$_SESSION['user'];
$ip = app_client_ip($config);

try {
    if (!empty($cfg['auto_create_table'])) {
        withdrawEnsureTable($pdo);
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT login, balance FROM accounts WHERE login=? FOR UPDATE");
    $stmt->execute([$user]);
    $account = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$account) {
        throw new RuntimeException('account');
    }

    if ((int)($account['balance'] ?? 0) < $amountBalance) {
        throw new RuntimeException('balance');
    }

    if (!$allowMultiplePending) {
        $stmt = $pdo->prepare("
            SELECT id
            FROM site_balance_withdrawals
            WHERE account=? AND status='pending'
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->execute([$user]);
        if ($stmt->fetch(PDO::FETCH_ASSOC)) {
            throw new RuntimeException('pending');
        }
    }

    $stmt = $pdo->prepare("UPDATE accounts SET balance = balance - ? WHERE login=? AND balance >= ?");
    $stmt->execute([$amountBalance, $user, $amountBalance]);
    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('balance');
    }

    $stmt = $pdo->prepare("
        INSERT INTO site_balance_withdrawals
        (account, amount_balance, amount_brl, pix_key_type, pix_key, status, ip, created_at)
        VALUES (?, ?, ?, ?, ?, 'pending', ?, UNIX_TIMESTAMP())
    ");
    $stmt->execute([$user, $amountBalance, $amountBrl, $pixType, $pixKey, $ip]);

    $details = 'Solicitou saque Pix de R$ ' . number_format($amountBrl, 2, ',', '.') .
        ' usando ' . number_format($amountBalance, 0, ',', '.') .
        ' saldo. Chave: ' . withdrawMaskPixKey($pixType, $pixKey);

    $stmt = $pdo->prepare("
        INSERT INTO site_log (ip, account, action, details, time)
        VALUES (?, ?, 'balance_withdrawal', ?, UNIX_TIMESTAMP())
    ");
    $stmt->execute([$ip, $user, $details]);

    $pdo->commit();
    withdrawSuccess();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $map = [
        'account' => 'account',
        'balance' => 'balance',
        'pending' => 'pending',
    ];

    $msg = $e->getMessage();
    withdrawBack($map[$msg] ?? 'fail');
}
