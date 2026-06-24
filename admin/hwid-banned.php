<?php
require __DIR__ . '/../db.php';
$config = require __DIR__ . '/../config.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/admin-lib.php';
require __DIR__ . '/hwid-monitor-lib.php';
require __DIR__ . '/layout.php';

$query = trim((string)($_GET['q'] ?? ''));
$deviceWhere = ['d.banned=1'];
$deviceParams = [];
$accountBanLevel = (int)APP_ACCOUNT_BAN_ACCESS_LEVEL;
$accountWhere = ['a.access_level=?'];
$accountParams = [$accountBanLevel];

if ($query !== '') {
    $needle = '%' . $query . '%';
    $deviceWhere[] = "(
        CAST(d.id AS CHAR) LIKE ?
        OR EXISTS(
          SELECT 1 FROM hwid_accounts ha
          WHERE ha.device_id=d.id AND ha.account_name LIKE ?
        )
        OR EXISTS(
          SELECT 1 FROM hwid_admin_actions aa
          WHERE aa.device_id=d.id
            AND (aa.reason LIKE ? OR aa.admin_name LIKE ?)
        )
    )";
    $deviceParams = [$needle, $needle, $needle, $needle];

    $accountWhere[] = "(
        a.login LIKE ?
        OR EXISTS(
          SELECT 1 FROM hwid_account_bans hb
          WHERE LOWER(hb.account_name)=LOWER(a.login)
            AND hb.active=1
            AND (
              hb.reason LIKE ?
              OR hb.admin_name LIKE ?
              OR CAST(hb.device_id AS CHAR) LIKE ?
            )
        )
        OR EXISTS(
          SELECT 1 FROM hwid_accounts ha
          WHERE LOWER(ha.account_name)=LOWER(a.login)
            AND CAST(ha.device_id AS CHAR) LIKE ?
        )
    )";
    $accountParams = [$accountBanLevel, $needle, $needle, $needle, $needle, $needle];
}

$devices = adm_rows(
    $pdo,
    "SELECT
        d.id,
        d.first_seen,
        d.last_seen,
        (SELECT GROUP_CONCAT(DISTINCT ha.account_name ORDER BY ha.account_name SEPARATOR ', ')
         FROM hwid_accounts ha
         WHERE ha.device_id=d.id) AS accounts,
        COALESCE(
          (SELECT hb.reason
           FROM hwid_account_bans hb
           WHERE hb.device_id=d.id AND hb.active=1
           ORDER BY hb.banned_at DESC LIMIT 1),
          (SELECT aa.reason
           FROM hwid_admin_actions aa
           WHERE aa.device_id=d.id
             AND aa.action_name IN ('ban_device', 'ban_device_accounts', 'ban')
           ORDER BY aa.id DESC LIMIT 1)
        ) AS reason,
        COALESCE(
          (SELECT hb.admin_name
           FROM hwid_account_bans hb
           WHERE hb.device_id=d.id AND hb.active=1
           ORDER BY hb.banned_at DESC LIMIT 1),
          (SELECT aa.admin_name
           FROM hwid_admin_actions aa
           WHERE aa.device_id=d.id
             AND aa.action_name IN ('ban_device', 'ban_device_accounts', 'ban')
           ORDER BY aa.id DESC LIMIT 1)
        ) AS admin_name,
        COALESCE(
          (SELECT hb.banned_at
           FROM hwid_account_bans hb
           WHERE hb.device_id=d.id AND hb.active=1
           ORDER BY hb.banned_at DESC LIMIT 1),
          (SELECT aa.created_at
           FROM hwid_admin_actions aa
           WHERE aa.device_id=d.id
             AND aa.action_name IN ('ban_device', 'ban_device_accounts', 'ban')
           ORDER BY aa.id DESC LIMIT 1)
        ) AS banned_at,
        (SELECT COUNT(DISTINCT a.login)
         FROM accounts a
         WHERE a.access_level={$accountBanLevel}
           AND EXISTS(
             SELECT 1 FROM hwid_accounts ha
             WHERE ha.device_id=d.id
               AND LOWER(ha.account_name)=LOWER(a.login)
           )) AS account_count
     FROM hwid_devices d
     WHERE " . implode(' AND ', $deviceWhere) . "
     ORDER BY banned_at DESC, d.id DESC",
    $deviceParams
);

$accountBans = adm_rows(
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
         LIMIT 1) AS banned_at,
        GREATEST(
          COALESCE((
            SELECT MAX(COALESCE(d.banned, 0))
            FROM hwid_account_bans hb
            LEFT JOIN hwid_devices d ON d.id=hb.device_id
            WHERE LOWER(hb.account_name)=LOWER(a.login)
              AND hb.active=1
          ), 0),
          COALESCE((
            SELECT MAX(COALESCE(d.banned, 0))
            FROM hwid_accounts ha
            LEFT JOIN hwid_devices d ON d.id=ha.device_id
            WHERE LOWER(ha.account_name)=LOWER(a.login)
          ), 0)
        ) AS device_banned,
        COALESCE(
          NULLIF((
            SELECT COUNT(DISTINCT hb.device_id)
            FROM hwid_account_bans hb
            WHERE LOWER(hb.account_name)=LOWER(a.login)
              AND hb.active=1
          ), 0),
          (SELECT COUNT(DISTINCT ha.device_id)
           FROM hwid_accounts ha
           WHERE LOWER(ha.account_name)=LOWER(a.login)),
          0
        ) AS source_count
     FROM accounts a
     WHERE " . implode(' AND ', $accountWhere) . "
     ORDER BY banned_at IS NULL, banned_at DESC, a.login",
    $accountParams
);

$message = (string)($_GET['msg'] ?? '');
$messageMap = [
    'account_unbanned' => 'A conta selecionada foi liberada.',
    'device_unbanned' => 'O computador foi liberado; bans individuais de conta foram mantidos.',
    'all_unbanned' => 'O computador e suas contas vinculadas foram liberados.',
    'csrf' => 'Sessao expirada. Atualize a pagina e tente novamente.',
];

admin_layout_start(
    'Player Banidos',
    'banned',
    'Gerencie separadamente computadores bloqueados e contas impedidas de acessar.',
    ['eyebrow' => 'CONTROLE DE ACESSO']
);
?>

<?php if (isset($messageMap[$message])): ?>
  <div class="admin-alert <?= $message === 'csrf' ? 'is-danger' : 'is-success' ?>">
    <i class="fa-solid <?= $message === 'csrf' ? 'fa-triangle-exclamation' : 'fa-circle-check' ?>"></i>
    <span><?= adm_h($messageMap[$message]) ?></span>
  </div>
<?php endif; ?>

<section class="admin-toolbar">
  <form class="admin-search" method="get">
    <label>
      <i class="fa-solid fa-magnifying-glass"></i>
      <input type="search" name="q" value="<?= adm_h($query) ?>" placeholder="HWID, conta, motivo ou admin">
    </label>
    <button class="admin-btn admin-btn-primary" type="submit">Buscar</button>
    <?php if ($query !== ''): ?><a class="admin-btn" href="hwid-banned.php">Limpar</a><?php endif; ?>
  </form>
  <span class="admin-result-count"><strong><?= count($devices) + count($accountBans) ?></strong> bloqueios encontrados</span>
</section>

<section class="admin-card admin-banned-section">
  <div class="admin-card-head">
    <div>
      <span class="admin-section-kicker">BLOQUEIO DE HARDWARE</span>
      <h2>Computadores sem acesso</h2>
    </div>
    <span class="admin-security-note"><i class="fa-solid fa-desktop"></i> <?= count($devices) ?> HWID(s)</span>
  </div>

  <div class="admin-ban-grid">
    <?php if (!$devices): ?>
      <div class="admin-empty admin-empty-wide"><i class="fa-solid fa-shield"></i><p>Nenhum computador banido foi encontrado.</p></div>
    <?php endif; ?>
    <?php foreach ($devices as $device): ?>
      <article class="admin-ban-card">
        <div class="admin-ban-card-head">
          <span class="admin-ban-icon"><i class="fa-solid fa-desktop"></i></span>
          <div>
            <span>DISPOSITIVO</span>
            <h3>HWID #<?= (int)$device['id'] ?></h3>
          </div>
          <em class="admin-badge is-danger"><i class="fa-solid fa-lock"></i> Banido</em>
        </div>
        <dl>
          <div><dt>Contas conhecidas</dt><dd><?= adm_h($device['accounts'] ?: 'Nenhuma conta localizada') ?></dd></div>
          <div><dt>Contas tambem banidas</dt><dd><?= (int)$device['account_count'] ?></dd></div>
          <div><dt>Motivo</dt><dd><?= adm_h($device['reason'] ?: 'Bloqueio administrativo') ?></dd></div>
          <div><dt>Aplicado por</dt><dd><?= adm_h($device['admin_name'] ?: 'admin') ?> em <?= adm_h(adm_format_date($device['banned_at'])) ?></dd></div>
        </dl>
        <div class="admin-ban-card-actions">
          <a class="admin-btn" href="hwid-player.php?device_id=<?= (int)$device['id'] ?>"><i class="fa-solid fa-sliders"></i> Gerenciar bloqueios</a>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
</section>

<section class="admin-card admin-banned-section">
  <div class="admin-card-head">
    <div>
      <span class="admin-section-kicker">BLOQUEIO DE CONTA</span>
      <h2>Contas sem acesso</h2>
    </div>
    <span class="admin-security-note"><i class="fa-solid fa-user-lock"></i> <?= count($accountBans) ?> conta(s)</span>
  </div>

  <div class="admin-ban-grid">
    <?php if (!$accountBans): ?>
      <div class="admin-empty admin-empty-wide"><i class="fa-solid fa-user-shield"></i><p>Nenhuma conta banida foi encontrada.</p></div>
    <?php endif; ?>
    <?php foreach ($accountBans as $accountBan): ?>
      <article class="admin-ban-card admin-account-ban-card">
        <div class="admin-ban-card-head">
          <span class="admin-ban-icon"><i class="fa-solid fa-user-lock"></i></span>
          <div>
            <span>CONTA</span>
            <h3><?= adm_h($accountBan['account_name']) ?></h3>
          </div>
          <em class="admin-badge is-danger"><i class="fa-solid fa-lock"></i> Banida</em>
        </div>
        <dl>
          <div><dt>Escopo do computador de origem</dt><dd><?= !empty($accountBan['device_banned']) ? 'HWID tambem banido' : 'HWID permanece liberado' ?></dd></div>
          <div><dt>Registros relacionados</dt><dd><?= (int)$accountBan['source_count'] ?> dispositivo(s)</dd></div>
          <div><dt>Motivo</dt><dd><?= adm_h($accountBan['reason'] ?: 'Bloqueio administrativo') ?></dd></div>
          <div><dt>Aplicado por</dt><dd><?= adm_h($accountBan['admin_name'] ?: 'admin') ?> em <?= adm_h(adm_format_date($accountBan['banned_at'])) ?></dd></div>
        </dl>
        <div class="admin-ban-card-actions">
          <?php if ((int)($accountBan['device_id'] ?? 0) > 0): ?>
            <a class="admin-btn" href="hwid-player.php?device_id=<?= (int)$accountBan['device_id'] ?>"><i class="fa-solid fa-sliders"></i> Gerenciar conta</a>
          <?php else: ?>
            <span class="admin-btn is-disabled"><i class="fa-solid fa-circle-info"></i> Sem HWID vinculado</span>
          <?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
</section>

<?php admin_layout_end(); ?>
