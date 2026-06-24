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

function goBack(string $code): void {
    header('Location: panel.php?transfer_error=' . urlencode($code) . '#transfer-card');
    exit;
}

function goSuccess(): void {
    header('Location: panel.php?transfer_success=1#transfer-card');
    exit;
}

$cfg = $config['coin_transfer'] ?? [];
if (empty($cfg['enabled'])) {
    goBack('disabled');
}

if (!app_verify_csrf('transfer_balance')) {
    goBack('csrf');
}

$user = (string)$_SESSION['user'];
$ip = app_client_ip($config);

$itemId = (int)($cfg['item_id'] ?? 0);
$itemName = (string)($cfg['item_name'] ?? 'Coin Donate');
$rate = max(1, (int)($cfg['site_balance_per_item'] ?? 1));
$minAmount = max(1, (int)($cfg['min_amount'] ?? 1));
$maxAmount = max($minAmount, (int)($cfg['max_amount'] ?? 100000));
$requireOffline = !empty($cfg['require_offline_target']);
$allowOther = !empty($cfg['allow_send_to_other_character']);

$mode = (string)($_POST['mode'] ?? 'own');
$amount = (int)($_POST['amount'] ?? 0);
$ownCharId = (int)($_POST['char_id'] ?? 0);
$targetName = trim((string)($_POST['target_char'] ?? ''));

if ($itemId <= 0) goBack('config');
if ($amount < $minAmount || $amount > $maxAmount) goBack('amount');

$cost = $amount * $rate;

try {
    $pdo->beginTransaction();

    // Lock da conta do pagador para impedir duas transferências simultâneas gastarem o mesmo balance.
    $stmt = $pdo->prepare("SELECT login, balance FROM accounts WHERE login=? FOR UPDATE");
    $stmt->execute([$user]);
    $account = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$account) {
        throw new RuntimeException('account');
    }

    $balance = (int)($account['balance'] ?? 0);
    if ($balance < $cost) {
        throw new RuntimeException('balance');
    }

    if ($mode === 'other') {
        if (!$allowOther) {
            throw new RuntimeException('other_disabled');
        }

        if ($targetName === '' || mb_strlen($targetName) > 35) {
            throw new RuntimeException('target');
        }

        // Busca personagem por nome. Bloqueia a linha para impedir corrida.
        $stmt = $pdo->prepare("
            SELECT obj_Id, char_name, account_name, online
            FROM characters
            WHERE char_name=?
              AND (deletetime IS NULL OR deletetime = 0)
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->execute([$targetName]);
    } else {
        // Entrega apenas em personagem da própria conta.
        $stmt = $pdo->prepare("
            SELECT obj_Id, char_name, account_name, online
            FROM characters
            WHERE obj_Id=?
              AND account_name=?
              AND (deletetime IS NULL OR deletetime = 0)
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->execute([$ownCharId, $user]);
    }

    $char = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$char) {
        throw new RuntimeException('char');
    }

    $charId = (int)$char['obj_Id'];
    $charName = (string)$char['char_name'];
    $targetAccount = (string)$char['account_name'];

    if ($requireOffline && (int)($char['online'] ?? 0) === 1) {
        throw new RuntimeException('online');
    }

    // Lock lógico global para evitar colisão de object_id em duas requisições ao mesmo tempo.
    $lockStmt = $pdo->query("SELECT GET_LOCK('site_transfer_items_object_id', 10)");
    $gotLock = (int)$lockStmt->fetchColumn();
    if ($gotLock !== 1) {
        throw new RuntimeException('lock');
    }

    try {
        // Desconta balance.
        $stmt = $pdo->prepare("UPDATE accounts SET balance = balance - ? WHERE login=? AND balance >= ?");
        $stmt->execute([$cost, $user, $cost]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('balance');
        }

        // Tenta somar no stack existente do inventário.
        $stmt = $pdo->prepare("
            SELECT object_id, count
            FROM items
            WHERE owner_id=?
              AND item_id=?
              AND loc='INVENTORY'
            ORDER BY count DESC, object_id ASC
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->execute([$charId, $itemId]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            $objectId = (int)$existing['object_id'];

        $stmt = $pdo->prepare("
            UPDATE items
            SET count = count + ?
            WHERE object_id=?
              AND owner_id=?
              AND item_id=?
              AND loc='INVENTORY'
        ");
        $stmt->execute([$amount, $objectId, $charId, $itemId]);
        } else {
            // Cria object_id novo. O GET_LOCK acima impede colisão entre requisições do site.
            $objectId = (int)$pdo->query("SELECT COALESCE(MAX(object_id), 0) + 1 FROM items")->fetchColumn();

            $stmt = $pdo->prepare("
                INSERT INTO items
                (owner_id, object_id, item_id, count, enchant_level, loc, loc_data, time_of_use, custom_type1, custom_type2, mana_left, time)
                VALUES (?, ?, ?, ?, 0, 'INVENTORY', 0, 0, 0, 0, -1, 0)
            ");
            $stmt->execute([$charId, $objectId, $itemId, $amount]);
        }

        $stmt = $pdo->prepare("
            INSERT INTO site_balance_transfers
            (from_account, to_account, to_char_id, to_char_name, item_id, amount, site_balance_spent, mode, ip, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UNIX_TIMESTAMP())
        ");
        $stmt->execute([
            $user,
            $targetAccount,
            $charId,
            $charName,
            $itemId,
            $amount,
            $cost,
            ($mode === 'other' ? 'other' : 'own'),
            $ip
        ]);

         $logDetails = ($mode === 'other')
            ? 'Enviou ' . number_format($amount, 0, ',', '.') . ' ' . $itemName . ' para o personagem ' . $charName
            : 'Transferiu ' . number_format($amount, 0, ',', '.') . ' ' . $itemName . ' para o personagem ' . $charName;
        
        $stmt = $pdo->prepare("
            INSERT INTO site_log (ip, account, action, details, time)
            VALUES (?, ?, 'balance_transfer', ?, UNIX_TIMESTAMP())
        ");
        $stmt->execute([
            $ip,
            $user,
            $logDetails
        ]);

        $pdo->query("SELECT RELEASE_LOCK('site_transfer_items_object_id')");
        $pdo->commit();

        goSuccess();

    } catch (Throwable $e) {
        $pdo->query("SELECT RELEASE_LOCK('site_transfer_items_object_id')");
        throw $e;
    }

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $map = [
        'account' => 'account',
        'balance' => 'balance',
        'char' => 'char',
        'online' => 'online',
        'target' => 'target',
        'lock' => 'lock',
        'config' => 'config',
        'other_disabled' => 'other_disabled',
    ];

    $msg = $e->getMessage();
    goBack($map[$msg] ?? 'fail');
}
