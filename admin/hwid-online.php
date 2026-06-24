<?php
require __DIR__ . '/../db.php';
$config = require __DIR__ . '/../config.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/admin-lib.php';
require __DIR__ . '/hwid-monitor-lib.php';
require __DIR__ . '/layout.php';

$onlineSeconds = adm_online_timeout($config);
$query = trim((string)($_GET['q'] ?? ''));
$whereSearch = '';
$params = [];
if ($query !== '') {
    $whereSearch = ' AND (s.account_name LIKE ? OR s.ip_address LIKE ? OR CAST(s.device_id AS CHAR) LIKE ?)';
    $needle = '%' . $query . '%';
    $params = [$needle, $needle, $needle];
}

$stmt = $pdo->prepare(
    "SELECT
        s.id AS session_id,
        s.account_name,
        s.device_id,
        s.ip_address,
        s.login_time,
        s.last_heartbeat,
        d.banned,
        r.id AS report_id,
        r.reported_at,
        r.process_count,
        r.foreground_count,
        r.suspicious_count,
        (SELECT c.char_name
         FROM characters c
         WHERE c.account_name=s.account_name AND c.online=1
         ORDER BY c.lastAccess DESC LIMIT 1) AS char_name
     FROM hwid_sessions s
     INNER JOIN hwid_devices d ON d.id=s.device_id
     LEFT JOIN hwid_process_reports r ON r.id=(
        SELECT MAX(r2.id)
        FROM hwid_process_reports r2
        WHERE r2.device_id=s.device_id
     )
     WHERE s.active=1
       AND s.last_heartbeat >= DATE_SUB(NOW(), INTERVAL {$onlineSeconds} SECOND)
       AND s.id=(
          SELECT MAX(s2.id)
          FROM hwid_sessions s2
          WHERE s2.device_id=s.device_id AND s2.active=1
       )
       {$whereSearch}
     ORDER BY COALESCE(r.suspicious_count, 0) DESC, s.last_heartbeat DESC"
);
$stmt->execute($params);
$players = $stmt->fetchAll(PDO::FETCH_ASSOC);

$suspiciousPlayers = 0;
$reportedPlayers = 0;
foreach ($players as $player) {
    if ((int)($player['suspicious_count'] ?? 0) > 0) {
        $suspiciousPlayers++;
    }
    if ($player['report_id'] !== null) {
        $reportedPlayers++;
    }
}

admin_layout_start(
    'Jogadores Online',
    'online',
    'Clientes protegidos com heartbeat recente e ultimo inventario recebido.',
    ['refresh' => 20, 'eyebrow' => 'MONITOR HWID EM TEMPO REAL']
);
?>

<section class="admin-live-strip">
  <span><i></i> Monitor ativo</span>
  <p>Atualizacao automatica a cada 20 segundos. Janela online: <?= $onlineSeconds ?> segundos.</p>
</section>

<section class="admin-stat-grid admin-stat-grid-three">
  <article class="admin-stat-card is-live">
    <span class="admin-stat-icon"><i class="fa-solid fa-signal"></i></span>
    <div><small>Online agora</small><strong><?= count($players) ?></strong><em>computadores ativos</em></div>
  </article>
  <article class="admin-stat-card is-warning">
    <span class="admin-stat-icon"><i class="fa-solid fa-triangle-exclamation"></i></span>
    <div><small>Com alerta alto</small><strong><?= $suspiciousPlayers ?></strong><em>exigem revisao</em></div>
  </article>
  <article class="admin-stat-card">
    <span class="admin-stat-icon"><i class="fa-solid fa-list-check"></i></span>
    <div><small>Inventario recebido</small><strong><?= $reportedPlayers ?></strong><em>nesta lista</em></div>
  </article>
</section>

<section class="admin-toolbar">
  <form class="admin-search" method="get">
    <label><i class="fa-solid fa-magnifying-glass"></i><input type="search" name="q" value="<?= adm_h($query) ?>" placeholder="Conta, IP ou numero do HWID"></label>
    <button class="admin-btn admin-btn-primary" type="submit">Buscar</button>
    <?php if ($query !== ''): ?><a class="admin-btn" href="hwid-online.php">Limpar</a><?php endif; ?>
  </form>
</section>

<section class="admin-card">
  <div class="admin-card-head">
    <div>
      <span class="admin-section-kicker">SESSOES PROTEGIDAS</span>
      <h2>Clientes conectados</h2>
    </div>
    <a href="hwid-banned.php">Ver banidos <i class="fa-solid fa-arrow-right"></i></a>
  </div>
  <div class="admin-table-wrap">
    <table class="admin-table admin-online-table">
      <thead><tr><th>Jogador</th><th>Computador</th><th>Sessao</th><th>Aplicativos</th><th>Risco</th><th></th></tr></thead>
      <tbody>
      <?php if (!$players): ?>
        <tr><td colspan="6" class="admin-table-empty">Nenhum cliente protegido online com este filtro.</td></tr>
      <?php endif; ?>
      <?php foreach ($players as $player): ?>
        <?php $alerts = (int)($player['suspicious_count'] ?? 0); ?>
        <tr>
          <td>
            <span class="admin-player-cell">
              <i class="fa-solid fa-user-shield"></i>
              <span><strong><?= adm_h($player['char_name'] ?: $player['account_name']) ?></strong><small><?= $player['char_name'] ? 'Conta: ' . adm_h($player['account_name']) : 'Personagem nao localizado online' ?></small><small>IP <?= adm_h($player['ip_address']) ?></small></span>
            </span>
          </td>
          <td><strong>HWID #<?= (int)$player['device_id'] ?></strong><em class="admin-badge <?= !empty($player['banned']) ? 'is-danger' : 'is-online' ?>"><?= !empty($player['banned']) ? 'Banido' : 'Ativo' ?></em></td>
          <td><small>Login: <?= adm_h(adm_format_date($player['login_time'], true)) ?></small><small>Heartbeat: <?= adm_h(adm_format_date($player['last_heartbeat'], true)) ?></small></td>
          <td>
            <?php if ($player['report_id'] === null): ?>
              <em class="admin-badge">Aguardando cliente</em>
            <?php else: ?>
              <strong><?= (int)$player['process_count'] ?> processos</strong>
              <small><?= (int)$player['foreground_count'] ?> em primeiro plano</small>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($alerts > 0): ?>
              <em class="admin-badge is-danger"><i class="fa-solid fa-triangle-exclamation"></i> <?= $alerts ?> alerta(s)</em>
            <?php else: ?>
              <em class="admin-badge is-safe"><i class="fa-solid fa-shield"></i> Sem alerta alto</em>
            <?php endif; ?>
          </td>
          <td><a class="admin-btn admin-btn-small" href="hwid-player.php?device_id=<?= (int)$player['device_id'] ?>"><i class="fa-solid fa-magnifying-glass-chart"></i> Analisar</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php admin_layout_end(); ?>
