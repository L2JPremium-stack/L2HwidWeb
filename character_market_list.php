<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

session_start();
require 'db.php';
$config = require 'config.php';
require_once __DIR__ . '/character_market_lib.php';

if (!isset($_SESSION['user'])) header('Location: login.php');
if (!isset($_SESSION['user'])) exit;
if (!cmEnabled($config)) cmBack('disabled');
if (!app_verify_csrf('character_market_list')) cmBack('csrf');

$user = (string)$_SESSION['user'];
$ip = app_client_ip($config);
$cfg = cmCfg($config);
$requireOffline = !empty($cfg['require_offline']);
$minPrice = (float)($cfg['min_price'] ?? 10.00);
$maxPrice = (float)($cfg['max_price'] ?? 5000.00);
$feePercent = max(0, min(80, (int)($cfg['fee_percent'] ?? 10)));
$creditPerReal = max(1, (int)($cfg['seller_credit_per_real'] ?? 1));

$charId = (int)($_POST['char_id'] ?? 0);
$price = round((float)str_replace(',', '.', (string)($_POST['price'] ?? '0')), 2);

if ($charId <= 0) cmBack('char');
if ($price < $minPrice || $price > $maxPrice) cmBack('price');

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT obj_Id, char_name, account_name, online FROM characters WHERE obj_Id=? AND account_name=? AND (deletetime IS NULL OR deletetime=0) LIMIT 1 FOR UPDATE");
    $stmt->execute([$charId, $user]);
    $char = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$char) throw new RuntimeException('char');
    if ($requireOffline && (int)($char['online'] ?? 0) === 1) throw new RuntimeException('online');

    $stmt = $pdo->prepare("SELECT id FROM site_character_market WHERE char_id=? AND status IN ('listed','pending_payment') LIMIT 1 FOR UPDATE");
    $stmt->execute([$charId]);
    if ($stmt->fetch()) throw new RuntimeException('already');

    $feeAmount = round($price * ($feePercent / 100), 2);
    $sellerCredit = (int)floor(($price - $feeAmount) * $creditPerReal);
    if ($sellerCredit <= 0) throw new RuntimeException('price');

    $stmt = $pdo->prepare("INSERT INTO site_character_market (char_id, char_name, seller_account, escrow_account, price_amount, fee_percent, fee_amount, seller_credit, status, created_at) VALUES (?, ?, ?, '', ?, ?, ?, ?, 'listed', UNIX_TIMESTAMP())");
    $stmt->execute([$charId, (string)$char['char_name'], $user, $price, $feePercent, $feeAmount, $sellerCredit]);
    $saleId = (int)$pdo->lastInsertId();
    $escrow = cmEscrowAccount($config, $saleId);

    $stmt = $pdo->prepare("UPDATE site_character_market SET escrow_account=?, updated_at=UNIX_TIMESTAMP() WHERE id=?");
    $stmt->execute([$escrow, $saleId]);

    // Some do painel do vendedor, mas mantém todos os itens porque items.owner_id continua no obj_Id.
    $stmt = $pdo->prepare("UPDATE characters SET account_name=? WHERE obj_Id=? AND account_name=?");
    $stmt->execute([$escrow, $charId, $user]);
    if ($stmt->rowCount() !== 1) throw new RuntimeException('char');

    cmAudit($pdo, $saleId, $user, 'listed', 'Personagem listado por R$ ' . number_format($price, 2, ',', '.'), $ip);
    $pdo->prepare("INSERT INTO site_log (ip, account, action, details, time) VALUES (?, ?, 'character_listed', ?, UNIX_TIMESTAMP())")
        ->execute([$ip, $user, 'Listou o personagem ' . (string)$char['char_name'] . ' por R$ ' . number_format($price, 2, ',', '.')]);

    $pdo->commit();
    cmSuccess('listed');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $map = ['char'=>'char','online'=>'online','already'=>'already','price'=>'price'];
    cmBack($map[$e->getMessage()] ?? 'fail');
}
