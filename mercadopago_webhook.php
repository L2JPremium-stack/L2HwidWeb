<?php
require 'db.php';
$config = require 'config.php';
require_once __DIR__ . '/character_market_lib.php';

$donate = $config['donation'] ?? [];
$token = (string)($donate['mercadopago_access_token'] ?? '');

function mpGetPayment(string $paymentId, string $token): array {
    if ($paymentId === '' || $token === '') return [];

    $ch = curl_init('https://api.mercadopago.com/v1/payments/' . urlencode($paymentId));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
        CURLOPT_TIMEOUT => 20,
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $json = json_decode((string)$body, true);
    if ($code < 200 || $code >= 300 || !is_array($json)) return [];
    return $json;
}

$type = $_GET['type'] ?? $_POST['type'] ?? '';
$paymentId = $_GET['data_id'] ?? $_GET['id'] ?? $_POST['data_id'] ?? $_POST['id'] ?? '';

$raw = json_decode(file_get_contents('php://input'), true);
if (is_array($raw)) {
    $type = $type ?: (string)($raw['type'] ?? '');
    $paymentId = $paymentId ?: (string)($raw['data']['id'] ?? $raw['id'] ?? '');
}

if ($paymentId === '') {
    http_response_code(200);
    exit('ignored');
}

$payment = mpGetPayment((string)$paymentId, $token);
if (!$payment) {
    http_response_code(200);
    exit('not_found');
}

$status = (string)($payment['status'] ?? 'unknown');
$mpId = (string)($payment['id'] ?? $paymentId);
$ip = $_SERVER['REMOTE_ADDR'] ?? '-';

/* =========================
   DOAÇÕES EXISTENTES
========================= */
$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare("SELECT * FROM site_donations WHERE mp_payment_id=? FOR UPDATE");
    $stmt->execute([$mpId]);
    $donation = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($donation) {
        $pdo->prepare("UPDATE site_donations SET mp_status=?, updated_at=UNIX_TIMESTAMP() WHERE id=?")
            ->execute([$status, (int)$donation['id']]);

        if ($status === 'approved' && (int)$donation['credited'] === 0) {
            $pdo->prepare("UPDATE accounts SET balance = balance + ? WHERE login=?")
                ->execute([(int)$donation['total_coins'], (string)$donation['account']]);

            $pdo->prepare("UPDATE site_donations SET credited=1, updated_at=UNIX_TIMESTAMP() WHERE id=?")
                ->execute([(int)$donation['id']]);

            $pdo->prepare("INSERT INTO site_log (ip, account, action, details, time) VALUES (?, ?, 'donation_approved', ?, UNIX_TIMESTAMP())")
                ->execute([$ip, (string)$donation['account'], 'Doação aprovada. Créditos: ' . (int)$donation['total_coins']]);
        }

        $pdo->commit();
        http_response_code(200);
        exit('ok_donation');
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(200);
    exit('donation_error');
}

/* =========================
   MERCADO DE PERSONAGENS
========================= */
$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare("SELECT * FROM site_character_market WHERE mp_payment_id=? FOR UPDATE");
    $stmt->execute([$mpId]);
    $sale = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$sale) {
        $pdo->commit();
        http_response_code(200);
        exit('ignored_unknown_payment');
    }

    $saleId = (int)$sale['id'];
    $pdo->prepare("UPDATE site_character_market SET mp_status=?, updated_at=UNIX_TIMESTAMP() WHERE id=?")
        ->execute([$status, $saleId]);

    if ($status === 'approved' && (string)$sale['status'] === 'pending_payment') {
        $sale['mp_status'] = 'approved';
        $result = cmFinalizeApprovedSale($pdo, $sale, $ip);
        if (empty($result['ok'])) {
            cmAudit($pdo, $saleId, 'system', 'finalize_error', (string)($result['message'] ?? 'unknown'), $ip);
        }
    }

    $pdo->commit();
    http_response_code(200);
    exit('ok_market');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(200);
    exit('market_error');
}
