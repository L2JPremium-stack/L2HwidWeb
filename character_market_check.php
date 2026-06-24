<?php
session_start();
require 'db.php';
$config = require 'config.php';
require_once __DIR__ . '/character_market_lib.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user'])) {
    echo json_encode(['ok' => false]);
    exit;
}

$user = (string)$_SESSION['user'];
$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM site_character_market WHERE id=? AND buyer_account=? LIMIT 1");
$stmt->execute([$id, $user]);
$sale = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$sale) {
    echo json_encode(['ok' => false]);
    exit;
}

$token = cmToken($config);
$mpId = (string)($sale['mp_payment_id'] ?? '');
$ip = app_client_ip($config);
$debug = '';

// Sempre tenta recuperar/finalizar quando a venda está pendente.
// Antes o sistema parava se mp_status já estava approved, mas status ainda era pending_payment.
if ((string)$sale['status'] === 'pending_payment' && $mpId !== '') {
    $status = (string)($sale['mp_status'] ?? 'pending');

    if ($status !== 'approved') {
        $payment = cmGetPayment($mpId, $token);
        if ($payment) {
            $status = (string)($payment['status'] ?? 'unknown');
        }
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT * FROM site_character_market WHERE id=? FOR UPDATE");
        $stmt->execute([$id]);
        $locked = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($locked) {
            $pdo->prepare("UPDATE site_character_market SET mp_status=?, updated_at=UNIX_TIMESTAMP() WHERE id=?")
                ->execute([$status, $id]);

            if ($status === 'approved' && (string)$locked['status'] === 'pending_payment') {
                $locked['mp_status'] = 'approved';
                $result = cmFinalizeApprovedSale($pdo, $locked, $ip);
                $debug = (string)($result['message'] ?? '');
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $debug = 'error: ' . $e->getMessage();
    }
}

$stmt = $pdo->prepare("SELECT id, status, mp_status, char_name, buyer_account FROM site_character_market WHERE id=? AND buyer_account=? LIMIT 1");
$stmt->execute([$id, $user]);
$sale = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$sale) {
    echo json_encode(['ok' => false]);
    exit;
}

echo json_encode([
    'ok' => true,
    'status' => (string)$sale['status'],
    'mp_status' => (string)$sale['mp_status'],
    'char_name' => (string)$sale['char_name'],
    'done' => ((string)$sale['status'] === 'sold'),
    'debug' => $debug,
], JSON_UNESCAPED_UNICODE);
