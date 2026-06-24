<?php
require __DIR__ . '/../db.php';
$config = require __DIR__ . '/../config.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/admin-lib.php';
require __DIR__ . '/item-data-lib.php';
require __DIR__ . '/layout.php';

adminItemEnsureSchema($pdo);

$charId = max(0, (int)($_GET['char_id'] ?? 0));
$scope = (string)($_GET['scope'] ?? 'character');
$scope = $scope === 'account' ? 'account' : 'character';
$location = strtoupper((string)($_GET['location'] ?? 'ALL'));
$allowedLocations = ['ALL', 'PAPERDOLL', 'INVENTORY', 'WAREHOUSE'];
if (!in_array($location, $allowedLocations, true)) {
    $location = 'ALL';
}
$query = trim((string)($_GET['q'] ?? ''));

$charStmt = $pdo->prepare(
    "SELECT obj_Id, char_name, account_name, level, race, sex, classid, online
     FROM characters WHERE obj_Id=? LIMIT 1"
);
$charStmt->execute([$charId]);
$character = $charStmt->fetch(PDO::FETCH_ASSOC);
if (!$character) {
    header('Location: characters.php');
    exit;
}

$accountCharacters = adm_rows(
    $pdo,
    "SELECT obj_Id, char_name, level, online
     FROM characters
     WHERE account_name=?
     ORDER BY online DESC, lastAccess DESC, char_name ASC",
    [(string)$character['account_name']]
);

$itemParams = [];
if ($scope === 'account') {
    $ownerIds = array_map(static function (array $row): int {
        return (int)$row['obj_Id'];
    }, $accountCharacters);
} else {
    $ownerIds = [$charId];
}
$ownerPlaceholders = implode(',', array_fill(0, count($ownerIds), '?'));
$itemParams = $ownerIds;
$locationSql = '';
if ($location !== 'ALL') {
    $locationSql = ' AND i.loc=?';
    $itemParams[] = $location;
}

$items = adm_rows(
    $pdo,
    "SELECT
        i.owner_id,
        i.object_id,
        i.item_id,
        i.count,
        i.enchant_level,
        i.loc,
        i.loc_data,
        c.char_name,
        COALESCE(l.active, 0) AS locked,
        l.reason,
        l.locked_by,
        l.locked_at
     FROM items i
     INNER JOIN characters c ON c.obj_Id=i.owner_id
     LEFT JOIN site_admin_item_locks l ON l.object_id=i.object_id
     WHERE i.owner_id IN ({$ownerPlaceholders})
       {$locationSql}
     ORDER BY
       CASE i.loc WHEN 'PAPERDOLL' THEN 0 WHEN 'INVENTORY' THEN 1 WHEN 'WAREHOUSE' THEN 2 ELSE 3 END,
       i.enchant_level DESC,
       i.item_id ASC",
    $itemParams
);

$catalog = adminItemCatalog(array_column($items, 'item_id'));
foreach ($items as $key => $item) {
    $meta = $catalog[(int)$item['item_id']] ?? ['name' => 'Item #' . (int)$item['item_id'], 'type' => 'Item'];
    $items[$key]['item_name'] = $meta['name'];
    $items[$key]['item_type'] = $meta['type'];
}

if ($query !== '') {
    $needle = strtolower($query);
    $items = array_values(array_filter($items, static function (array $item) use ($needle): bool {
        $search = strtolower(
            $item['item_name'] . ' ' .
            $item['item_id'] . ' ' .
            $item['object_id'] . ' ' .
            $item['char_name']
        );
        return strpos($search, $needle) !== false;
    }));
}

$lockedCount = 0;
$equippedCount = 0;
foreach ($items as $item) {
    $lockedCount += !empty($item['locked']) ? 1 : 0;
    $equippedCount += strtoupper((string)$item['loc']) === 'PAPERDOLL' ? 1 : 0;
}

$message = (string)($_GET['msg'] ?? '');
$changed = max(0, (int)($_GET['changed'] ?? 0));
$csrf = app_csrf_token('admin_item_lock');

admin_layout_start(
    'Bolsa de ' . (string)$character['char_name'],
    'characters',
    'Selecione uma ou varias instancias para impedir movimentacao, venda, trade, descarte e destruicao.',
    ['eyebrow' => 'CONTA ' . (string)$character['account_name']]
);
?>

<?php if ($message === 'locked'): ?>
  <div class="admin-alert is-success"><i class="fa-solid fa-lock"></i><span><?= $changed ?> item(ns) travado(s). O GameServer aplica a regra em ate tres segundos.</span></div>
<?php elseif ($message === 'unlocked'): ?>
  <div class="admin-alert is-success"><i class="fa-solid fa-unlock"></i><span><?= $changed ?> item(ns) destravado(s).</span></div>
<?php elseif ($message === 'reason'): ?>
  <div class="admin-alert is-danger"><i class="fa-solid fa-triangle-exclamation"></i><span>Informe o motivo para travar os itens selecionados.</span></div>
<?php elseif (in_array($message, ['csrf', 'invalid', 'fail'], true)): ?>
  <div class="admin-alert is-danger"><i class="fa-solid fa-triangle-exclamation"></i><span>Nao foi possivel concluir a operacao. Atualize a pagina e tente novamente.</span></div>
<?php endif; ?>

<section class="admin-inventory-hero">
  <img src="<?= adm_h(adm_race_icon((int)$character['race'], (int)$character['sex'], (int)$character['classid'])) ?>"
       onerror="this.src='../assets/img/races/unknow.jpg'" alt="">
  <div>
    <span>PERSONAGEM SELECIONADO</span>
    <h2><?= adm_h($character['char_name']) ?></h2>
    <p>Conta <?= adm_h($character['account_name']) ?> • nivel <?= (int)$character['level'] ?> • <?= !empty($character['online']) ? 'online' : 'offline' ?></p>
  </div>
  <div class="admin-inventory-stats">
    <span><strong><?= count($items) ?></strong> exibidos</span>
    <span><strong><?= $equippedCount ?></strong> equipados</span>
    <span class="<?= $lockedCount > 0 ? 'is-danger' : '' ?>"><strong><?= $lockedCount ?></strong> travados</span>
  </div>
</section>

<section class="admin-toolbar admin-inventory-toolbar">
  <form class="admin-search" method="get">
    <input type="hidden" name="char_id" value="<?= $charId ?>">
    <input type="hidden" name="scope" value="<?= adm_h($scope) ?>">
    <label><i class="fa-solid fa-magnifying-glass"></i><input type="search" name="q" value="<?= adm_h($query) ?>" placeholder="Nome, item ID ou object ID"></label>
    <select name="location">
      <option value="ALL" <?= $location === 'ALL' ? 'selected' : '' ?>>Todos os locais</option>
      <option value="PAPERDOLL" <?= $location === 'PAPERDOLL' ? 'selected' : '' ?>>Equipados</option>
      <option value="INVENTORY" <?= $location === 'INVENTORY' ? 'selected' : '' ?>>Inventario</option>
      <option value="WAREHOUSE" <?= $location === 'WAREHOUSE' ? 'selected' : '' ?>>Armazem</option>
    </select>
    <button class="admin-btn admin-btn-primary" type="submit">Filtrar</button>
  </form>
  <div class="admin-scope-tabs">
    <a class="<?= $scope === 'character' ? 'is-active' : '' ?>" href="?char_id=<?= $charId ?>&scope=character"><i class="fa-solid fa-user"></i> Este personagem</a>
    <a class="<?= $scope === 'account' ? 'is-active' : '' ?>" href="?char_id=<?= $charId ?>&scope=account"><i class="fa-solid fa-users"></i> Conta inteira</a>
  </div>
</section>

<?php if ($scope === 'account' && count($accountCharacters) > 1): ?>
  <nav class="admin-character-switcher" aria-label="Personagens da conta">
    <?php foreach ($accountCharacters as $accountCharacter): ?>
      <a class="<?= (int)$accountCharacter['obj_Id'] === $charId ? 'is-active' : '' ?>" href="?char_id=<?= (int)$accountCharacter['obj_Id'] ?>&scope=account">
        <i class="fa-solid fa-user-ninja"></i>
        <?= adm_h($accountCharacter['char_name']) ?>
        <small>Lv <?= (int)$accountCharacter['level'] ?></small>
      </a>
    <?php endforeach; ?>
  </nav>
<?php endif; ?>

<form class="admin-inventory-form" method="post" action="character-item-action.php">
  <input type="hidden" name="csrf_token" value="<?= adm_h($csrf) ?>">
  <input type="hidden" name="char_id" value="<?= $charId ?>">
  <input type="hidden" name="scope" value="<?= adm_h($scope) ?>">

  <section class="admin-card">
    <div class="admin-card-head">
      <div><span class="admin-section-kicker">ITENS DO BANCO + DATA XML</span><h2>Inventario da <?= $scope === 'account' ? 'conta' : 'personagem' ?></h2></div>
      <label class="admin-select-all"><input type="checkbox" data-select-all> Selecionar todos</label>
    </div>

    <div class="admin-item-grid">
      <?php if (!$items): ?>
        <div class="admin-empty admin-empty-wide"><i class="fa-solid fa-bag-shopping"></i><p>Nenhum item encontrado neste filtro.</p></div>
      <?php endif; ?>
      <?php foreach ($items as $item): ?>
        <?php
        $isLocked = !empty($item['locked']);
        $icon = adminItemIcon((string)$item['item_type'], (string)$item['loc']);
        ?>
        <label class="admin-item-card <?= $isLocked ? 'is-locked' : '' ?>">
          <input type="checkbox" name="object_ids[]" value="<?= (int)$item['object_id'] ?>" data-item-check>
          <span class="admin-item-icon"><i class="<?= adm_h($icon) ?>"></i></span>
          <span class="admin-item-copy">
            <span class="admin-item-title">
              <strong><?= adm_h($item['item_name']) ?><?= (int)$item['enchant_level'] > 0 ? ' +' . (int)$item['enchant_level'] : '' ?></strong>
              <?php if ($isLocked): ?><em class="admin-badge is-danger"><i class="fa-solid fa-lock"></i> Travado</em><?php endif; ?>
            </span>
            <small><?= adm_h($item['char_name']) ?> • <?= adm_h(adminItemLocationLabel((string)$item['loc'])) ?></small>
            <span class="admin-item-meta">
              <em>ID <?= (int)$item['item_id'] ?></em>
              <em>Objeto <?= (int)$item['object_id'] ?></em>
              <em>Qtd. <?= number_format((int)$item['count'], 0, ',', '.') ?></em>
            </span>
            <?php if ($isLocked): ?>
              <span class="admin-item-lock-note"><?= adm_h($item['reason'] ?: 'Sem motivo informado') ?> • <?= adm_h($item['locked_by'] ?: 'admin') ?></span>
            <?php endif; ?>
          </span>
        </label>
      <?php endforeach; ?>
    </div>
  </section>

  <?php if ($items): ?>
    <div class="admin-bulk-bar">
      <span><strong data-selected-count>0</strong> item(ns) selecionado(s)</span>
      <input type="text" name="reason" maxlength="255" placeholder="Motivo obrigatorio para travar">
      <button class="admin-btn admin-btn-danger" type="submit" name="action" value="lock"><i class="fa-solid fa-lock"></i> Travar selecionados</button>
      <button class="admin-btn admin-btn-success" type="submit" name="action" value="unlock"><i class="fa-solid fa-unlock"></i> Destravar selecionados</button>
    </div>
  <?php endif; ?>
</form>

<p class="admin-evidence-note"><i class="fa-solid fa-circle-info"></i> O bloqueio acompanha o `object_id` real. Itens iguais continuam independentes e somente as instancias selecionadas ficam travadas.</p>

<script>
(() => {
  const all = document.querySelector('[data-select-all]');
  const checks = [...document.querySelectorAll('[data-item-check]')];
  const count = document.querySelector('[data-selected-count]');
  const update = () => {
    const selected = checks.filter(input => input.checked).length;
    if (count) count.textContent = selected;
    if (all) {
      all.checked = selected > 0 && selected === checks.length;
      all.indeterminate = selected > 0 && selected < checks.length;
    }
  };
  if (all) all.addEventListener('change', () => {
    checks.forEach(input => { input.checked = all.checked; });
    update();
  });
  checks.forEach(input => input.addEventListener('change', update));
  update();
})();
</script>

<?php admin_layout_end(); ?>
