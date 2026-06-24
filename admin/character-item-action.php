<?php
require __DIR__ . '/../db.php';
$config = require __DIR__ . '/../config.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/item-data-lib.php';

adminItemEnsureSchema($pdo);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: characters.php');
    exit;
}

$charId = max(0, (int)($_POST['char_id'] ?? 0));
$scope = (string)($_POST['scope'] ?? 'character');
$scope = $scope === 'account' ? 'account' : 'character';
$action = (string)($_POST['action'] ?? '');
$reason = trim((string)($_POST['reason'] ?? ''));
$objectIds = array_values(array_unique(array_filter(
    array_map('intval', (array)($_POST['object_ids'] ?? [])),
    static function (int $id): bool {
        return $id > 0;
    }
)));
$objectIds = array_slice($objectIds, 0, 250);

$back = 'character-items.php?char_id=' . $charId . '&scope=' . urlencode($scope);
if (!app_verify_csrf('admin_item_lock')) {
    header('Location: ' . $back . '&msg=csrf');
    exit;
}
if ($charId <= 0 || !$objectIds || !in_array($action, ['lock', 'unlock'], true)) {
    header('Location: ' . $back . '&msg=invalid');
    exit;
}
if ($action === 'lock' && $reason === '') {
    header('Location: ' . $back . '&msg=reason');
    exit;
}

$charStmt = $pdo->prepare(
    'SELECT obj_Id, char_name, account_name FROM characters WHERE obj_Id=? LIMIT 1'
);
$charStmt->execute([$charId]);
$sourceCharacter = $charStmt->fetch(PDO::FETCH_ASSOC);
if (!$sourceCharacter) {
    header('Location: characters.php');
    exit;
}

$placeholders = implode(',', array_fill(0, count($objectIds), '?'));
$itemSql =
    "SELECT i.object_id, i.item_id, i.owner_id, i.count, i.enchant_level, i.loc,
            c.char_name, c.account_name
     FROM items i
     INNER JOIN characters c ON c.obj_Id=i.owner_id
     WHERE i.object_id IN ({$placeholders})";
$itemParams = $objectIds;
if ($scope === 'account') {
    $itemSql .= ' AND c.account_name=?';
    $itemParams[] = (string)$sourceCharacter['account_name'];
} else {
    $itemSql .= ' AND i.owner_id=?';
    $itemParams[] = $charId;
}
$itemSql .= ' FOR UPDATE';

try {
    $pdo->beginTransaction();

    $itemStmt = $pdo->prepare($itemSql);
    $itemStmt->execute($itemParams);
    $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$items) {
        throw new RuntimeException('invalid');
    }

    $lockStmt = $pdo->prepare(
        "INSERT INTO site_admin_item_locks
          (object_id, item_id, owner_id, char_id, reason, active, locked_by, locked_at, unlocked_by, unlocked_at)
         VALUES (?, ?, ?, ?, ?, 1, ?, UNIX_TIMESTAMP(), NULL, NULL)
         ON DUPLICATE KEY UPDATE
           item_id=VALUES(item_id),
           owner_id=VALUES(owner_id),
           char_id=VALUES(char_id),
           reason=VALUES(reason),
           active=1,
           locked_by=VALUES(locked_by),
           locked_at=UNIX_TIMESTAMP(),
           unlocked_by=NULL,
           unlocked_at=NULL"
    );
    $unlockStmt = $pdo->prepare(
        "UPDATE site_admin_item_locks
         SET active=0, unlocked_by=?, unlocked_at=UNIX_TIMESTAMP()
         WHERE object_id=? AND active=1"
    );
    $logStmt = $pdo->prepare(
        "INSERT INTO site_admin_character_actions
          (admin, action, char_id, char_name, from_account, object_id, item_id, details, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, UNIX_TIMESTAMP())"
    );

    $changed = 0;
    foreach ($items as $item) {
        if ($action === 'lock') {
            $lockStmt->execute([
                (int)$item['object_id'],
                (int)$item['item_id'],
                (int)$item['owner_id'],
                (int)$item['owner_id'],
                substr($reason, 0, 255),
                $adminUser,
            ]);
            $changed++;
        } else {
            $unlockStmt->execute([$adminUser, (int)$item['object_id']]);
            if ($unlockStmt->rowCount() > 0) {
                $changed++;
            }
        }

        $details = [
            'count' => (int)$item['count'],
            'enchant' => (int)$item['enchant_level'],
            'location' => (string)$item['loc'],
            'reason' => $action === 'lock' ? $reason : null,
        ];
        $logStmt->execute([
            $adminUser,
            $action === 'lock' ? 'item_lock' : 'item_unlock',
            (int)$item['owner_id'],
            (string)$item['char_name'],
            (string)$item['account_name'],
            (int)$item['object_id'],
            (int)$item['item_id'],
            json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    $pdo->commit();
    header('Location: ' . $back . '&msg=' . ($action === 'lock' ? 'locked' : 'unlocked') . '&changed=' . $changed);
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    header('Location: ' . $back . '&msg=fail');
    exit;
}
