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

if (!app_verify_csrf('donation_create')) {
    header('Location: panel.php?donate_error=csrf');
    exit;
}

$donate = $config['donation'] ?? [];
if (empty($donate['enabled'])) {
    http_response_code(403);
    exit('Sistema de doação indisponível.');
}

function onlyDigits(string $value): string {
    return preg_replace('/\D+/', '', $value) ?? '';
}

function isValidCpf(string $cpf): bool {
    $cpf = onlyDigits($cpf);
    if (strlen($cpf) !== 11) return false;
    if (preg_match('/^(\d)\1{10}$/', $cpf)) return false;

    for ($t = 9; $t < 11; $t++) {
        $sum = 0;
        for ($i = 0; $i < $t; $i++) {
            $sum += (int)$cpf[$i] * (($t + 1) - $i);
        }
        $digit = ((10 * $sum) % 11) % 10;
        if ((int)$cpf[$t] !== $digit) return false;
    }
    return true;
}

function mpRequest(string $method, string $url, array $payload, string $token, string $idempotencyKey): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
            'X-Idempotency-Key: ' . $idempotencyKey,
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_TIMEOUT => 10,
    ]);

    $body = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno) {
        throw new RuntimeException('Erro cURL Mercado Pago: ' . $error);
    }

    $json = json_decode((string)$body, true);
    if ($code < 200 || $code >= 300) {
        $msg = $json['message'] ?? $json['error'] ?? $body;
        throw new RuntimeException('Mercado Pago HTTP ' . $code . ': ' . $msg);
    }

    return is_array($json) ? $json : [];
}
function refreshDbConnection(): void {
    global $pdo;

    try {
        $pdo->query('SELECT 1');
    } catch (Throwable $e) {
        $pdo = null;
        require __DIR__ . '/db.php';
    }
}
$user = (string)$_SESSION['user'];
$cpf = onlyDigits((string)($_POST['cpf'] ?? ''));

$email = trim((string)($_POST['email'] ?? ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    header('Location: panel.php?donate_error=email');
    exit;
}

$tickets = (int)($_POST['tickets'] ?? 0);

$minTickets = (int)($donate['min_tickets'] ?? 1);
$maxTickets = (int)($donate['max_tickets'] ?? 200);
$ticketPrice = (float)($donate['ticket_price'] ?? 5.00);
$coinsPerReal = (int)($donate['coins_per_real'] ?? 1);
$bonusMin = (float)($donate['bonus_min_amount'] ?? 100.00);
$bonusPercent = (int)($donate['bonus_percent'] ?? 5);
$token = (string)($donate['mercadopago_access_token'] ?? '');

if ($token === '' || $token === 'COLOQUE_SEU_ACCESS_TOKEN_AQUI') {
    exit('Configure o Access Token do Mercado Pago no config.php.');
}

if (!isValidCpf($cpf)) {
    header('Location: panel.php?donate_error=cpf');
    exit;
}

if ($tickets < $minTickets || $tickets > $maxTickets) {
    header('Location: panel.php?donate_error=tickets');
    exit;
}

$amount = round($tickets * $ticketPrice, 2);
$coins = (int)floor($amount * $coinsPerReal);
$bonusCoins = ($amount >= $bonusMin) ? (int)floor($coins * ($bonusPercent / 100)) : 0;
$totalCoins = $coins + $bonusCoins;

$pdo->prepare("\n    INSERT INTO site_donations\n    (account, cpf, tickets, amount, coins, bonus_coins, total_coins, mp_status, created_at)\n    VALUES (?, ?, ?, ?, ?, ?, ?, 'creating', UNIX_TIMESTAMP())\n")->execute([$user, $cpf, $tickets, $amount, $coins, $bonusCoins, $totalCoins]);
$donationId = (int)$pdo->lastInsertId();

$expiration = new DateTimeImmutable(
    '+1 day',
    new DateTimeZone('America/Sao_Paulo')
);

 

$payload = [
    'transaction_amount' => $amount,
    'description' => ($donate['ticket_name'] ?? 'Tickts Donate') . ' - ' . $tickets . ' unidade(s)',
    'payment_method_id' => 'pix',
    'date_of_expiration' => $expiration->format('Y-m-d\TH:i:s.vP'),
    'external_reference' => 'donation_' . $donationId . '_' . $user,
    'notification_url' => (string)($donate['webhook_url'] ?? ''),
    'payer' => [
        'email' => $email,
        'identification' => [
            'type' => 'CPF',
            'number' => $cpf,
        ],
    ],
];

try {
    $payment = mpRequest(
        'POST',
        'https://api.mercadopago.com/v1/payments',
        $payload,
        $token,
        'donation-' . $donationId . '-' . bin2hex(random_bytes(8))
    );

   $point = $payment['point_of_interaction']['transaction_data'] ?? [];

   refreshDbConnection();
   
   $pdo->prepare("
      UPDATE site_donations
SET mp_payment_id=?, mp_status=?, qr_code=?, ticket_url=?, updated_at=UNIX_TIMESTAMP()
WHERE id=?
   ")->execute([
       (string)($payment['id'] ?? ''),
       (string)($payment['status'] ?? 'pending'),
       (string)($point['qr_code'] ?? ''),
       (string)($point['ticket_url'] ?? ''),
       $donationId,
   ]);

    header('Location: panel.php?donation=' . $donationId);
    exit;
} catch (Throwable $e) {
    refreshDbConnection();

    $pdo->prepare("
        UPDATE site_donations
        SET mp_status='error', updated_at=UNIX_TIMESTAMP()
        WHERE id=?
    ")->execute([$donationId]);

    exit('Erro ao criar Pix: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}
