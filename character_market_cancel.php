<?php
session_start();
require 'db.php';
$config = require 'config.php';
require_once __DIR__ . '/character_market_lib.php';

if (!isset($_SESSION['user'])) header('Location: login.php');
if (!isset($_SESSION['user'])) exit;
if (!cmEnabled($config)) cmBack('disabled');
if (!app_verify_csrf('character_market_cancel')) cmBack('csrf');

$user = (string)$_SESSION['user'];
$ip = app_client_ip($config);
$saleId = (int)($_POST['sale_id'] ?? 0);
if ($saleId <= 0) cmBack('sale');

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("SELECT * FROM site_character_market WHERE id=? AND seller_account=? FOR UPDATE");
    $stmt->execute([$saleId, $user]);
    $sale = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$sale) throw new RuntimeException('sale');
    if ((string)$sale['status'] !== 'listed') throw new RuntimeException('locked');

    $stmt = $pdo->prepare("SELECT obj_Id, online FROM characters WHERE obj_Id=? AND account_name=? LIMIT 1 FOR UPDATE");
    $stmt->execute([(int)$sale['char_id'], (string)$sale['escrow_account']]);
    $char = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$char) throw new RuntimeException('char');
    if (!empty(cmCfg($config)['require_offline']) && (int)$char['online'] === 1) throw new RuntimeException('online');

    $pdo->prepare("UPDATE characters SET account_name=? WHERE obj_Id=? AND account_name=?")
        ->execute([$user, (int)$sale['char_id'], (string)$sale['escrow_account']]);
    $pdo->prepare("UPDATE site_character_market SET status='cancelled', updated_at=UNIX_TIMESTAMP() WHERE id=?")
        ->execute([$saleId]);

    cmAudit($pdo, $saleId, $user, 'cancelled', 'Venda cancelada pelo vendedor.', $ip);
    $pdo->prepare("INSERT INTO site_log (ip, account, action, details, time) VALUES (?, ?, 'character_sale_cancelled', ?, UNIX_TIMESTAMP())")
        ->execute([$ip, $user, 'Cancelou a venda do personagem ' . (string)$sale['char_name']]);

    $pdo->commit();
    cmSuccess('cancelled');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $map = ['sale'=>'sale','locked'=>'locked','char'=>'char','online'=>'online'];
    cmBack($map[$e->getMessage()] ?? 'fail');
}
