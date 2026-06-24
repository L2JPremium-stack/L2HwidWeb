<?php

require_once __DIR__ . '/admin-lib.php';

function admin_layout_start(
    string $title,
    string $active,
    string $subtitle = '',
    array $options = []
): void {
    global $pdo, $config, $adminUser, $adminAccessLevel;

    $siteName = (string)($config['site']['name'] ?? 'Lineage II Server');
    $counts = adm_nav_counts($pdo, $config);
    $eyebrow = (string)($options['eyebrow'] ?? 'CENTRAL DE OPERACOES');
    $refresh = max(0, (int)($options['refresh'] ?? 0));
    $initial = strtoupper(substr((string)$adminUser, 0, 1));
    $profileCharacter = adm_rows(
        $pdo,
        "SELECT race, sex, classid
         FROM characters
         WHERE account_name=?
         ORDER BY online DESC, lastAccess DESC
         LIMIT 1",
        [$adminUser]
    );
    $profileImage = $profileCharacter
        ? adm_race_icon(
            (int)$profileCharacter[0]['race'],
            (int)$profileCharacter[0]['sex'],
            (int)$profileCharacter[0]['classid']
        )
        : '';
    $nav = [
        ['dashboard', 'index.php', 'fa-solid fa-chart-pie', 'Dashboard', null],
        ['withdrawals', 'withdrawals.php', 'fa-brands fa-pix', 'Saques Pix', $counts['withdrawals']],
        ['characters', 'characters.php', 'fa-solid fa-users', 'Personagens', $counts['characters']],
        ['online', 'hwid-online.php', 'fa-solid fa-signal', 'Jogadores Online', $counts['online']],
        ['banned', 'hwid-banned.php', 'fa-solid fa-user-lock', 'Player Banidos', $counts['banned']],
    ];
    ?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#120905">
  <?php if ($refresh > 0): ?>
    <meta http-equiv="refresh" content="<?= $refresh ?>">
  <?php endif; ?>
  <title><?= adm_h($siteName) ?> - <?= adm_h($title) ?></title>
  <link rel="icon" href="/favicon.ico">
  <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
  <link rel="stylesheet" href="../assets/css/style.css?v=6.4">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
</head>
<body class="admin-page">
<div class="admin-app">
  <aside class="admin-sidebar" id="adminSidebar">
    <a class="admin-brand" href="index.php" aria-label="Dashboard">
      <span class="admin-brand-mark"><i class="fa-solid fa-shield-halved"></i></span>
      <span>
        <strong><?= adm_h($siteName) ?></strong>
        <small>Admin Control</small>
      </span>
    </a>

    <div class="admin-profile">
      <span class="admin-profile-avatar">
        <?php if ($profileImage !== ''): ?>
          <img src="<?= adm_h($profileImage) ?>" onerror="this.parentNode.textContent='<?= adm_h($initial ?: 'A') ?>';" alt="Perfil">
        <?php else: ?>
          <?= adm_h($initial ?: 'A') ?>
        <?php endif; ?>
      </span>
      <div>
        <strong><?= adm_h($adminUser) ?></strong>
        <span><i class="fa-solid fa-crown"></i> Admin nivel <?= (int)$adminAccessLevel ?></span>
      </div>
    </div>

    <p class="admin-nav-label">Navegacao</p>
    <nav class="admin-nav" aria-label="Navegacao administrativa">
      <?php foreach ($nav as [$key, $href, $icon, $label, $badge]): ?>
        <a class="<?= $active === $key ? 'is-active' : '' ?>" href="<?= adm_h($href) ?>">
          <i class="<?= adm_h($icon) ?>"></i>
          <span><?= adm_h($label) ?></span>
          <?php if ($badge !== null && (int)$badge > 0): ?>
            <em><?= number_format((int)$badge, 0, ',', '.') ?></em>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>

    <div class="admin-sidebar-foot">
      <a href="../panel.php"><i class="fa-solid fa-arrow-left"></i> Painel do usuario</a>
      <a href="../logout.php"><i class="fa-solid fa-power-off"></i> Encerrar sessao</a>
    </div>
  </aside>

  <main class="admin-main">
    <header class="admin-topbar">
      <button class="admin-menu-toggle" type="button" aria-label="Abrir menu" data-admin-menu>
        <i class="fa-solid fa-bars"></i>
      </button>
      <div>
        <span class="admin-eyebrow"><?= adm_h($eyebrow) ?></span>
        <h1><?= adm_h($title) ?></h1>
        <?php if ($subtitle !== ''): ?>
          <p><?= adm_h($subtitle) ?></p>
        <?php endif; ?>
      </div>
      <div class="admin-topbar-actions">
        <a href="../panel.php" title="Painel do usuario"><i class="fa-solid fa-house"></i></a>
        <a href="../logout.php" title="Sair"><i class="fa-solid fa-power-off"></i></a>
      </div>
    </header>
    <div class="admin-content">
    <?php
}

function admin_layout_end(): void
{
    ?>
    </div>
  </main>
</div>
<script>
(() => {
  const toggle = document.querySelector('[data-admin-menu]');
  const sidebar = document.getElementById('adminSidebar');
  if (!toggle || !sidebar) return;
  toggle.addEventListener('click', () => {
    document.body.classList.toggle('admin-menu-open');
  });
  document.addEventListener('click', (event) => {
    if (window.innerWidth > 980 || !document.body.classList.contains('admin-menu-open')) return;
    if (!sidebar.contains(event.target) && !toggle.contains(event.target)) {
      document.body.classList.remove('admin-menu-open');
    }
  });
})();
</script>
</body>
</html>
    <?php
}
