<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

session_start();
require 'db.php';
$config = require 'config.php';
require_once __DIR__ . '/character_market_lib.php';

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}
if (!cmEnabled($config)) cmBack('disabled');
if (!app_verify_csrf('character_market_buy')) cmBack('csrf');

$buyer = (string)$_SESSION['user'];
$ip = app_client_ip($config);
$cfg = cmCfg($config);
$saleId = (int)($_POST['sale_id'] ?? 0);
$cpf = cmOnlyDigits((string)($_POST['cpf'] ?? ''));
$email = trim((string)($_POST['email'] ?? ''));

if ($saleId <= 0) cmBack('sale');
if (!cmValidCpf($cpf)) cmBack('cpf');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) cmBack('email');

$token = cmToken($config);
if ($token === '' || $token === 'COLOQUE_SEU_ACCESS_TOKEN_AQUI') cmBack('mp_config');

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT * FROM site_character_market WHERE id=? FOR UPDATE");
    $stmt->execute([$saleId]);
    $sale = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$sale) throw new RuntimeException('sale');

    $saleStatus = (string)$sale['status'];

    // Se o próprio comprador já gerou Pix antes, volta para o mesmo QR Code.
    if ($saleStatus === 'pending_payment' && (string)$sale['buyer_account'] === $buyer && !empty($sale['qr_code'])) {
        $pdo->commit();
        header('Location: panel.php?char_market_payment=' . $saleId . '#character-market-card');
        exit;
    }

    // Não deixa outro comprador substituir Pix pendente.
    if ($saleStatus !== 'listed') {
        throw new RuntimeException('unavailable');
    }

    if (empty($cfg['allow_buy_own_listing']) && (string)$sale['seller_account'] === $buyer) {
        throw new RuntimeException('own');
    }

    // Confirma que o personagem ainda está travado no escrow da venda.
    $stmt = $pdo->prepare("SELECT obj_Id, account_name, online FROM characters WHERE obj_Id=? AND account_name=? LIMIT 1 FOR UPDATE");
    $stmt->execute([(int)$sale['char_id'], (string)$sale['escrow_account']]);
    $char = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$char) throw new RuntimeException('char');
    if (!empty($cfg['require_offline']) && (int)$char['online'] === 1) throw new RuntimeException('online');

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $map = ['sale'=>'sale','unavailable'=>'unavailable','own'=>'own','char'=>'char','online'=>'online'];
    cmBack($map[$e->getMessage()] ?? 'fail');
}

$expirationMinutes = (int)($cfg['pix_expiration_minutes'] ?? 1440);
$expiration = new DateTimeImmutable('+' . max(30, $expirationMinutes) . ' minutes', new DateTimeZone('America/Sao_Paulo'));
$amount = round((float)$sale['price_amount'], 2);

$payload = [
    'transaction_amount' => $amount,
    'description' => 'Compra do personagem ' . (string)$sale['char_name'],
    'payment_method_id' => 'pix',
    'date_of_expiration' => $expiration->format('Y-m-d\TH:i:s.vP'),
    'external_reference' => 'char_market_' . $saleId . '_' . $buyer,
    'notification_url' => cmWebhookUrl($config),
    'payer' => [
        'email' => $email,
        'identification' => [
            'type' => 'CPF',
            'number' => $cpf,
        ],
    ],
];

try {
    $payment = cmMpRequest(
        'POST',
        'https://api.mercadopago.com/v1/payments',
        $payload,
        $token,
        'char-market-' . $saleId . '-' . bin2hex(random_bytes(8))
    );
    $point = $payment['point_of_interaction']['transaction_data'] ?? [];

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT * FROM site_character_market WHERE id=? FOR UPDATE");
    $stmt->execute([$saleId]);
    $locked = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$locked || (string)$locked['status'] !== 'listed') {
        throw new RuntimeException('unavailable');
    }

    $pdo->prepare("
        UPDATE site_character_market
        SET buyer_account=?,
            mp_payment_id=?,
            mp_status=?,
            qr_code=?,
            ticket_url=?,
            status='pending_payment',
            updated_at=UNIX_TIMESTAMP()
        WHERE id=?
    ")->execute([
        $buyer,
        (string)($payment['id'] ?? ''),
        (string)($payment['status'] ?? 'pending'),
        (string)($point['qr_code'] ?? ''),
        (string)($point['ticket_url'] ?? ''),
        $saleId,
    ]);

    cmAudit($pdo, $saleId, $buyer, 'payment_created', 'PIX criado para compra do personagem.', $ip);
    $pdo->commit();

    header('Location: panel.php?char_market_payment=' . $saleId . '#character-market-card');
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    cmBack('mp');
}
