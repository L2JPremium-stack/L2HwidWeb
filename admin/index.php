<?php
require __DIR__ . '/../db.php';
$config = require __DIR__ . '/../config.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/admin-lib.php';
require __DIR__ . '/withdrawal_lib.php';
require __DIR__ . '/layout.php';

adminWithdrawEnsureSchema($pdo);

$onlineTimeout = adm_online_timeout($config);
$accountBanLevel = (int)APP_ACCOUNT_BAN_ACCESS_LEVEL;
$stats = [
    'online_characters' => adm_count($pdo, 'SELECT COUNT(*) FROM characters WHERE online=1'),
    'online_hwid' => adm_count(
        $pdo,
        "SELECT COUNT(DISTINCT device_id)
         FROM hwid_sessions
         WHERE active=1
           AND last_heartbeat >= DATE_SUB(NOW(), INTERVAL {$onlineTimeout} SECOND)"
    ),
    'characters' => adm_count($pdo, 'SELECT COUNT(*) FROM characters'),
    'accounts' => adm_count($pdo, 'SELECT COUNT(*) FROM accounts'),
    'banned_devices' => adm_count($pdo, 'SELECT COUNT(*) FROM hwid_devices WHERE banned=1'),
    'banned_accounts' => adm_count(
        $pdo,
        'SELECT COUNT(*) FROM accounts WHERE access_level=?',
        [$accountBanLevel]
    ),
    'pending_withdrawals' => adm_count(
        $pdo,
        "SELECT COUNT(*) FROM site_balance_withdrawals WHERE status='pending'"
    ),
];

$recentPlayers = adm_rows(
    $pdo,
    "SELECT
        s.account_name,
        s.device_id,
        s.ip_address,
        s.last_heartbeat,
        d.banned,
        (SELECT c.char_name
         FROM characters c
         WHERE c.account_name=s.account_name AND c.online=1
         ORDER BY c.lastAccess DESC LIMIT 1) AS char_name
     FROM hwid_sessions s
     INNER JOIN hwid_devices d ON d.id=s.device_id
     WHERE s.active=1
       AND s.last_heartbeat >= DATE_SUB(NOW(), INTERVAL {$onlineTimeout} SECOND)
       AND s.id=(
          SELECT MAX(s2.id)
          FROM hwid_sessions s2
          WHERE s2.device_id=s.device_id AND s2.active=1
       )
     ORDER BY s.last_heartbeat DESC
     LIMIT 6"
);

$recentBans = adm_rows(
    $pdo,
    "SELECT
        a.login AS account_name,
        COALESCE(
          (SELECT hb.device_id
           FROM hwid_account_bans hb
           WHERE LOWER(hb.account_name)=LOWER(a.login)
             AND hb.active=1
           ORDER BY hb.banned_at DESC
           LIMIT 1),
          (SELECT ha.device_id
           FROM hwid_accounts ha
           WHERE LOWER(ha.account_name)=LOWER(a.login)
           ORDER BY ha.last_seen DESC
           LIMIT 1)
        ) AS device_id,
        COALESCE(
          (SELECT hb.reason
           FROM hwid_account_bans hb
           WHERE LOWER(hb.account_name)=LOWER(a.login)
             AND hb.active=1
           ORDER BY hb.banned_at DESC
           LIMIT 1),
          'Bloqueio em accounts.access_level'
        ) AS reason,
        COALESCE(
          (SELECT hb.admin_name
           FROM hwid_account_bans hb
           WHERE LOWER(hb.account_name)=LOWER(a.login)
             AND hb.active=1
           ORDER BY hb.banned_at DESC
           LIMIT 1),
          'admin'
        ) AS admin_name,
        (SELECT hb.banned_at
         FROM hwid_account_bans hb
         WHERE LOWER(hb.account_name)=LOWER(a.login)
           AND hb.active=1
         ORDER BY hb.banned_at DESC
         LIMIT 1) AS banned_at
     FROM accounts a
     WHERE a.access_level={$accountBanLevel}
     ORDER BY banned_at IS NULL, banned_at DESC, a.login
     LIMIT 6"
);

$pendingWithdrawals = adm_rows(
    $pdo,
    "SELECT id, account, amount_brl, pix_key_type, created_at
     FROM site_balance_withdrawals
     WHERE status='pending'
     ORDER BY id DESC
     LIMIT 5"
);

admin_layout_start(
    'Dashboard',
    'dashboard',
    'Visao geral do servidor, jogadores e operacoes administrativas.'
);
?>

<section class="admin-welcome">
  <div>
    <span class="admin-kicker"><i class="fa-solid fa-fire-flame-curved"></i> COMANDO DO SERVIDOR</span>
    <h2>Bem-vindo, <?= adm_h($adminUser) ?></h2>
    <p>Acompanhe presenca, protecao HWID, personagens e saques em um unico painel.</p>
  </div>
  <div class="admin-welcome-actions">
    <a class="admin-btn admin-btn-primary" href="hwid-online.php">
      <i class="fa-solid fa-user-shield"></i> Monitorar jogadores
    </a>
    <a class="admin-btn" href="withdrawals.php">
      <i class="fa-brands fa-pix"></i> Abrir saques Pix
    </a>
  </div>
</section>

<section class="admin-stat-grid">
  <a class="admin-stat-card is-live" href="hwid-online.php">
    <span class="admin-stat-icon"><i class="fa-solid fa-signal"></i></span>
    <div><small>Clientes protegidos</small><strong><?= $stats['online_hwid'] ?></strong><em>heartbeat ativo</em></div>
  </a>
  <a class="admin-stat-card" href="characters.php?status=online">
    <span class="admin-stat-icon"><i class="fa-solid fa-users-viewfinder"></i></span>
    <div><small>Personagens online</small><strong><?= $stats['online_characters'] ?></strong><em>no GameServer</em></div>
  </a>
  <a class="admin-stat-card is-danger" href="hwid-banned.php">
    <span class="admin-stat-icon"><i class="fa-solid fa-ban"></i></span>
    <div><small>Computadores banidos</small><strong><?= $stats['banned_devices'] ?></strong><em><?= $stats['banned_accounts'] ?> contas bloqueadas</em></div>
  </a>
  <a class="admin-stat-card is-warning" href="withdrawals.php?status=pending">
    <span class="admin-stat-icon"><i class="fa-brands fa-pix"></i></span>
    <div><small>Saques pendentes</small><strong><?= $stats['pending_withdrawals'] ?></strong><em>aguardando analise</em></div>
  </a>
</section>

<section class="admin-mini-stats">
  <span><i class="fa-solid fa-address-card"></i><strong><?= $stats['accounts'] ?></strong> contas cadastradas</span>
  <span><i class="fa-solid fa-user-ninja"></i><strong><?= $stats['characters'] ?></strong> personagens criados</span>
  <span><i class="fa-solid fa-clock-rotate-left"></i><strong><?= $onlineTimeout ?>s</strong> janela do monitor</span>
</section>

<div class="admin-dashboard-grid">
  <section class="admin-card admin-card-wide">
    <div class="admin-card-head">
      <div>
        <span class="admin-section-kicker">PRESENCA EM TEMPO REAL</span>
        <h2>Jogadores conectados</h2>
      </div>
      <a href="hwid-online.php">Ver todos <i class="fa-solid fa-arrow-right"></i></a>
    </div>
    <div class="admin-player-list">
      <?php if (!$recentPlayers): ?>
        <div class="admin-empty"><i class="fa-solid fa-moon"></i><p>Nenhum cliente protegido online agora.</p></div>
      <?php endif; ?>
      <?php foreach ($recentPlayers as $player): ?>
        <a class="admin-player-row" href="hwid-player.php?device_id=<?= (int)$player['device_id'] ?>">
          <span class="admin-player-avatar"><i class="fa-solid fa-user-shield"></i></span>
          <span class="admin-player-name">
            <strong><?= adm_h($player['char_name'] ?: $player['account_name']) ?></strong>
            <small><?= $player['char_name'] ? 'Conta: ' . adm_h($player['account_name']) : 'Conta protegida' ?></small>
          </span>
          <span class="admin-player-meta">HWID #<?= (int)$player['device_id'] ?><small><?= adm_h($player['ip_address']) ?></small></span>
          <em class="admin-badge <?= !empty($player['banned']) ? 'is-danger' : 'is-online' ?>">
            <?= !empty($player['banned']) ? 'Banido' : 'Online' ?>
          </em>
        </a>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="admin-card">
    <div class="admin-card-head">
      <div>
        <span class="admin-section-kicker">SEGURANCA</span>
        <h2>Banimentos recentes</h2>
      </div>
      <a href="hwid-banned.php">Gerenciar</a>
    </div>
    <div class="admin-activity-list">
      <?php if (!$recentBans): ?>
        <div class="admin-empty"><i class="fa-solid fa-shield"></i><p>Nenhum banimento ativo.</p></div>
      <?php endif; ?>
      <?php foreach ($recentBans as $ban): ?>
        <a href="<?= (int)($ban['device_id'] ?? 0) > 0 ? 'hwid-player.php?device_id=' . (int)$ban['device_id'] : 'hwid-banned.php' ?>">
          <i class="fa-solid fa-user-lock"></i>
          <span><strong><?= adm_h($ban['account_name']) ?></strong><small><?= adm_h($ban['reason'] ?: 'Sem motivo informado') ?></small></span>
          <time><?= adm_h(adm_format_date($ban['banned_at'])) ?></time>
        </a>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="admin-card admin-card-wide">
    <div class="admin-card-head">
      <div>
        <span class="admin-section-kicker">FINANCEIRO</span>
        <h2>Saques aguardando aprovacao</h2>
      </div>
      <a href="withdrawals.php?status=pending">Abrir fila <i class="fa-solid fa-arrow-right"></i></a>
    </div>
    <div class="admin-table-wrap">
      <table class="admin-table admin-table-compact">
        <thead><tr><th>Pedido</th><th>Conta</th><th>Valor</th><th>Tipo Pix</th><th>Solicitado</th><th></th></tr></thead>
        <tbody>
        <?php if (!$pendingWithdrawals): ?>
          <tr><td colspan="6" class="admin-table-empty">Nenhum saque pendente.</td></tr>
        <?php endif; ?>
        <?php foreach ($pendingWithdrawals as $withdrawal): ?>
          <tr>
            <td><strong>#<?= (int)$withdrawal['id'] ?></strong></td>
            <td><?= adm_h($withdrawal['account']) ?></td>
            <td><strong class="admin-money">R$ <?= number_format((float)$withdrawal['amount_brl'], 2, ',', '.') ?></strong></td>
            <td><?= adm_h(strtoupper($withdrawal['pix_key_type'])) ?></td>
            <td><?= adm_h(adm_format_date($withdrawal['created_at'])) ?></td>
            <td><a class="admin-row-action" href="withdrawals.php?status=pending#withdrawal-<?= (int)$withdrawal['id'] ?>"><i class="fa-solid fa-arrow-up-right-from-square"></i></a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="admin-card">
    <div class="admin-card-head">
      <div>
        <span class="admin-section-kicker">ATALHOS</span>
        <h2>Acoes rapidas</h2>
      </div>
    </div>
    <div class="admin-quick-actions">
      <a href="characters.php"><i class="fa-solid fa-magnifying-glass"></i><span><strong>Buscar personagem</strong><small>Conta, nick ou status</small></span></a>
      <a href="hwid-online.php"><i class="fa-solid fa-display"></i><span><strong>Ver processos</strong><small>Primeiro e segundo plano</small></span></a>
      <a href="hwid-banned.php"><i class="fa-solid fa-unlock-keyhole"></i><span><strong>Desbanir jogador</strong><small>Computador e contas vinculadas</small></span></a>
    </div>
  </section>
</div>

<?php admin_layout_end(); ?>
