<?php

function adminItemEnsureSchema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS site_admin_item_locks (
          object_id INT NOT NULL,
          item_id INT NOT NULL DEFAULT 0,
          owner_id INT NOT NULL DEFAULT 0,
          char_id INT DEFAULT NULL,
          reason VARCHAR(255) DEFAULT NULL,
          active TINYINT(1) NOT NULL DEFAULT 1,
          locked_by VARCHAR(45) NOT NULL,
          locked_at INT UNSIGNED NOT NULL,
          unlocked_by VARCHAR(45) DEFAULT NULL,
          unlocked_at INT UNSIGNED DEFAULT NULL,
          PRIMARY KEY (object_id),
          KEY idx_active (active),
          KEY idx_owner (owner_id),
          KEY idx_char (char_id),
          KEY idx_item (item_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS site_admin_character_actions (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          admin VARCHAR(45) NOT NULL,
          action VARCHAR(40) NOT NULL,
          char_id INT DEFAULT NULL,
          char_name VARCHAR(35) DEFAULT NULL,
          from_account VARCHAR(45) DEFAULT NULL,
          to_account VARCHAR(45) DEFAULT NULL,
          object_id INT DEFAULT NULL,
          item_id INT DEFAULT NULL,
          details TEXT DEFAULT NULL,
          created_at INT UNSIGNED NOT NULL,
          PRIMARY KEY (id),
          KEY idx_char (char_id),
          KEY idx_object (object_id),
          KEY idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function adminItemCatalog(array $itemIds): array
{
    $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds))));
    if (!$itemIds) {
        return [];
    }

    $baseDir = dirname(__DIR__) . '/data/items';
    $wanted = array_fill_keys($itemIds, true);
    $catalog = [];
    $visited = [];
    $candidateFiles = [];

    foreach ($itemIds as $itemId) {
        $start = (int)floor($itemId / 100) * 100;
        $file = $baseDir . '/' . sprintf('%04d-%04d.xml', $start, $start + 99);
        if (is_file($file)) {
            $candidateFiles[$file] = true;
        }
    }

    foreach (array_keys($candidateFiles) as $file) {
        adminItemReadXml($file, $wanted, $catalog);
        $visited[$file] = true;
    }

    if (count($catalog) < count($wanted)) {
        foreach (glob($baseDir . '/*.xml') ?: [] as $file) {
            if (isset($visited[$file])) {
                continue;
            }
            adminItemReadXml($file, $wanted, $catalog);
            if (count($catalog) >= count($wanted)) {
                break;
            }
        }
    }

    foreach ($itemIds as $itemId) {
        if (!isset($catalog[$itemId])) {
            $catalog[$itemId] = [
                'name' => 'Item #' . $itemId,
                'type' => 'Item',
            ];
        }
    }

    return $catalog;
}

function adminItemReadXml(string $file, array $wanted, array &$catalog): void
{
    $previous = libxml_use_internal_errors(true);
    $xml = simplexml_load_file($file, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOBLANKS);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if ($xml === false) {
        return;
    }

    foreach ($xml->item as $item) {
        $itemId = (int)$item['id'];
        if (!isset($wanted[$itemId]) || isset($catalog[$itemId])) {
            continue;
        }
        $catalog[$itemId] = [
            'name' => trim((string)$item['name']) ?: 'Item #' . $itemId,
            'type' => trim((string)$item['type']) ?: 'Item',
        ];
    }
}

function adminItemLocationLabel(string $location): string
{
    $labels = [
        'PAPERDOLL' => 'Equipado',
        'INVENTORY' => 'Inventario',
        'WAREHOUSE' => 'Armazem',
        'CLANWH' => 'Armazem do cla',
        'PET' => 'Pet',
    ];
    return $labels[strtoupper($location)] ?? ucfirst(strtolower($location));
}

function adminItemIcon(string $type, string $location): string
{
    if (strtoupper($location) === 'PAPERDOLL') {
        return 'fa-solid fa-shield-halved';
    }

    $type = strtolower($type);
    if (strpos($type, 'weapon') !== false) {
        return 'fa-solid fa-khanda';
    }
    if (strpos($type, 'armor') !== false) {
        return 'fa-solid fa-shirt';
    }
    if (strpos($type, 'etc') !== false) {
        return 'fa-solid fa-gem';
    }
    return 'fa-solid fa-cube';
}
