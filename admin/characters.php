<?php
require __DIR__ . '/../db.php';
$config = require __DIR__ . '/../config.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/admin-lib.php';
require __DIR__ . '/layout.php';

$query = trim((string)($_GET['q'] ?? ''));
$status = (string)($_GET['status'] ?? 'all');

if (!in_array($status, ['all', 'online', 'offline', 'banned', 'phantom'], true)) {
    $status = 'all';
}
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 24;
$where = [];
$params = [];
$accountBanLevel = (int)APP_ACCOUNT_BAN_ACCESS_LEVEL;

if ($query !== '') {
    $where[] = '(c.char_name LIKE ? OR c.account_name LIKE ?)';
    $needle = '%' . $query . '%';
    $params[] = $needle;
    $params[] = $needle;
}
if ($status === 'online') {
    $where[] = 'c.online=1';
} elseif ($status === 'offline') {
    $where[] = 'c.online=0';
} elseif ($status === 'banned') {
    $where[] = "LEFT(c.account_name, 10) <> 'AutoPilot_' AND (
        a.access_level = {$accountBanLevel}
    )";
} elseif ($status === 'phantom') {
    $where[] = "LEFT(c.account_name, 10) = 'AutoPilot_'";
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM characters c
     LEFT JOIN accounts a ON a.login=c.account_name
     {$whereSql}"
);
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;
$stmt = $pdo->prepare(
    "SELECT
        c.obj_Id,
        c.char_name,
		c.account_name,
		CASE
			WHEN LEFT(c.account_name, 10) = 'AutoPilot_'
			THEN 1
			ELSE 0
		END AS is_fake_player,
		c.level,
        c.race,
        c.sex,
        c.classid,
        c.pvpkills,
        c.pkkills,
        c.online,
        c.lastAccess,
        c.hero,
        c.nobless,
        a.access_level,

        (SELECT ha.device_id
         FROM hwid_accounts ha
         WHERE ha.account_name=c.account_name
         ORDER BY ha.last_seen DESC
         LIMIT 1) AS device_id,

        (SELECT COUNT(*)
         FROM items i
         WHERE i.owner_id=c.obj_Id) AS item_count,

        (SELECT COUNT(*)
         FROM items i
         INNER JOIN site_admin_item_locks il
             ON il.object_id=i.object_id
            AND il.active=1
         WHERE i.owner_id=c.obj_Id) AS locked_item_count

     FROM characters c
     LEFT JOIN accounts a ON a.login=c.account_name

     {$whereSql}

     ORDER BY c.online DESC,
              c.lastAccess DESC,
              c.char_name ASC

     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$characters = $stmt->fetchAll(PDO::FETCH_ASSOC);

function characters_url(int $page, string $query, string $status): string
{
    return '?' . http_build_query(['q' => $query, 'status' => $status, 'page' => $page]);
}

admin_layout_start(
    'Personagens',
    'characters',
    'Consulte nick, conta, atividade, PvP/PK e vinculo com o computador.'
);
?>

<section class="admin-toolbar">
  <form class="admin-search" method="get">
    <label>
      <i class="fa-solid fa-magnifying-glass"></i>
      <input type="search" name="q" value="<?= adm_h($query) ?>" placeholder="Buscar personagem ou conta">
    </label>
	<select name="status">
	<option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Todos os status</option>
	<option value="online" <?= $status === 'online' ? 'selected' : '' ?>>Somente online</option>
	<option value="offline" <?= $status === 'offline' ? 'selected' : '' ?>>Somente offline</option>
	<option value="banned" <?= $status === 'banned' ? 'selected' : '' ?>>Contas banidas</option>
	<option value="phantom" <?= $status === 'phantom' ? 'selected' : '' ?>>Somente Phantom</option>
	</select>
    <button class="admin-btn admin-btn-primary" type="submit">Filtrar</button>
    <?php if ($query !== '' || $status !== 'all'): ?>
      <a class="admin-btn" href="characters.php">Limpar</a>
    <?php endif; ?>
  </form>
  <span class="admin-result-count"><strong><?= number_format($total, 0, ',', '.') ?></strong> encontrados</span>
</section>

<section class="admin-card">
  <div class="admin-card-head">
    <div>
      <span class="admin-section-kicker">BASE DE JOGADORES</span>
      <h2>Personagens cadastrados</h2>
    </div>
  </div>
  <div class="admin-character-grid">
    <?php if (!$characters): ?>
      <div class="admin-empty admin-empty-wide"><i class="fa-solid fa-user-slash"></i><p>Nenhum personagem encontrado com este filtro.</p></div>
    <?php endif; ?>
    <?php foreach ($characters as $character): ?>
      <?php
$isOnline = (int)$character['online'] === 1;
$isFakePlayer = !empty($character['is_fake_player']);
$isBanned = !$isFakePlayer && (int)$character['access_level'] === $accountBanLevel;
      ?>
      <article class="admin-character-card <?= $isBanned ? 'is-banned' : '' ?>">
        <img src="<?= adm_h(adm_race_icon((int)$character['race'], (int)$character['sex'], (int)$character['classid'])) ?>"
             onerror="this.src='../assets/img/races/unknow.jpg'"
             alt="" width="66" height="66">
        <div class="admin-character-copy">
          <div class="admin-character-title">
            <strong><?= adm_h($character['char_name']) ?></strong>
            <span class="admin-online-dot <?= $isOnline ? 'is-online' : '' ?>" title="<?= $isOnline ? 'Online' : 'Offline' ?>"></span>
          </div>
          <small>Conta: <?= adm_h($character['account_name']) ?></small>
          <p>Lv <?= (int)$character['level'] ?> <b>•</b> PvP <?= (int)$character['pvpkills'] ?> <b>•</b> PK <?= (int)$character['pkkills'] ?></p>
          <div class="admin-character-tags">
<?php if (!empty($character['hero'])): ?><em>Hero</em><?php endif; ?>
<?php if (!empty($character['nobless'])): ?><em>Nobless</em><?php endif; ?>
<?php if ($isFakePlayer): ?><em>Phantom</em><?php endif; ?>
<?php if ($isBanned): ?><em class="is-danger">Banido</em><?php endif; ?>
          </div>
        </div>
        <div class="admin-character-side">
          <small><?= adm_h(adm_format_date($character['lastAccess'])) ?></small>
          <span class="admin-character-actions">
          <?php if ($isFakePlayer): ?>
  <span class="admin-row-action is-disabled" title="FakePlayer / Phantom sem HWID real">
    <i class="fa-solid fa-robot"></i>
  </span>
<?php elseif (!empty($character['device_id'])): ?>
  <a class="admin-row-action" href="hwid-player.php?device_id=<?= (int)$character['device_id'] ?>" title="Abrir computador">
    <i class="fa-solid fa-display"></i>
  </a>
<?php else: ?>
  <span class="admin-row-action is-disabled" title="Sem HWID vinculado">
    <i class="fa-solid fa-display"></i>
  </span>
<?php endif; ?>
            <a class="admin-row-action admin-bag-action <?= (int)$character['locked_item_count'] > 0 ? 'has-locks' : '' ?>"
               href="character-items.php?char_id=<?= (int)$character['obj_Id'] ?>"
               title="Abrir bolsa: <?= (int)$character['item_count'] ?> itens, <?= (int)$character['locked_item_count'] ?> travados">
              <i class="fa-solid fa-bag-shopping"></i>
              <em><?= (int)$character['item_count'] ?></em>
            </a>
          </span>
        </div>
      </article>
    <?php endforeach; ?>
  </div>

  <?php if ($pages > 1): ?>
    <nav class="admin-pagination" aria-label="Paginacao">
      <a class="<?= $page <= 1 ? 'is-disabled' : '' ?>" href="<?= adm_h(characters_url(max(1, $page - 1), $query, $status)) ?>"><i class="fa-solid fa-chevron-left"></i></a>
      <?php for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++): ?>
        <a class="<?= $p === $page ? 'is-active' : '' ?>" href="<?= adm_h(characters_url($p, $query, $status)) ?>"><?= $p ?></a>
      <?php endfor; ?>
      <a class="<?= $page >= $pages ? 'is-disabled' : '' ?>" href="<?= adm_h(characters_url(min($pages, $page + 1), $query, $status)) ?>"><i class="fa-solid fa-chevron-right"></i></a>
    </nav>
  <?php endif; ?>
</section>

<?php admin_layout_end(); ?>
