<?php
require __DIR__ . '/../db.php';
$config = require __DIR__ . '/../config.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/admin-lib.php';
require __DIR__ . '/hwid-monitor-lib.php';
require __DIR__ . '/layout.php';

$deviceId = max(0, (int)($_GET['device_id'] ?? 0));
if ($deviceId <= 0) {
    header('Location: hwid-online.php');
    exit;
}

$deviceStmt = $pdo->prepare(
    "SELECT d.*,
        (SELECT s.account_name FROM hwid_sessions s WHERE s.device_id=d.id ORDER BY s.id DESC LIMIT 1) AS account_name,
        (SELECT s.ip_address FROM hwid_sessions s WHERE s.device_id=d.id ORDER BY s.id DESC LIMIT 1) AS ip_address,
        (SELECT s.last_heartbeat FROM hwid_sessions s WHERE s.device_id=d.id ORDER BY s.id DESC LIMIT 1) AS last_heartbeat
     FROM hwid_devices d
     WHERE d.id=? LIMIT 1"
);
$deviceStmt->execute([$deviceId]);
$device = $deviceStmt->fetch(PDO::FETCH_ASSOC);
if (!$device) {
    http_response_code(404);
    exit('HWID nao encontrado.');
}

$hardwareMatch = hm_hardware_match(
    $device['cpu'],
    $device['hdd'],
    $device['mac']
);
$relatedStmt = $pdo->prepare(
    "SELECT id, banned
     FROM hwid_devices
     WHERE id=? OR {$hardwareMatch['sql']}
     ORDER BY id"
);
$relatedStmt->execute(array_merge(
    [$deviceId],
    $hardwareMatch['params']
));
$relatedDevices = $relatedStmt->fetchAll(PDO::FETCH_ASSOC);
$relatedIds = array_values(array_unique(array_map(
    'intval',
    array_column($relatedDevices, 'id')
)));
if (!$relatedIds) {
    $relatedIds = [$deviceId];
}

$deviceBanned = false;
foreach ($relatedDevices as $relatedDevice) {
    if (!empty($relatedDevice['banned'])) {
        $deviceBanned = true;
        break;
    }
}

$reportStmt = $pdo->prepare(
    'SELECT * FROM hwid_process_reports WHERE device_id=? ORDER BY id DESC LIMIT 1'
);
$reportStmt->execute([$deviceId]);
$report = $reportStmt->fetch(PDO::FETCH_ASSOC);

$relatedPlaceholders = implode(',', array_fill(0, count($relatedIds), '?'));
$accountBanLevel = (int)APP_ACCOUNT_BAN_ACCESS_LEVEL;
$accounts = adm_rows(
    $pdo,
    "SELECT linked.account_name,
        MIN(linked.first_seen) AS first_seen,
        MAX(linked.last_seen) AS last_seen,
        EXISTS(
          SELECT 1 FROM accounts a
          WHERE LOWER(a.login)=LOWER(linked.account_name)
            AND a.access_level={$accountBanLevel}
        ) AS banned,
        CASE WHEN EXISTS(
            SELECT 1 FROM accounts a
            WHERE LOWER(a.login)=LOWER(linked.account_name)
              AND a.access_level={$accountBanLevel}
          ) THEN COALESCE(
            (SELECT hb.reason
             FROM hwid_account_bans hb
             WHERE LOWER(hb.account_name)=LOWER(linked.account_name)
               AND hb.active=1
             ORDER BY hb.banned_at DESC LIMIT 1),
            'Conta bloqueada em accounts.access_level'
          ) ELSE NULL END AS ban_reason
     FROM (
        SELECT account_name, first_seen, last_seen
        FROM hwid_accounts
        WHERE device_id IN ({$relatedPlaceholders})
        UNION ALL
        SELECT account_name, login_time, last_heartbeat
        FROM hwid_sessions
        WHERE device_id IN ({$relatedPlaceholders})
          AND account_name IS NOT NULL
          AND account_name<>''
     ) linked
     GROUP BY linked.account_name
     ORDER BY MAX(linked.last_seen) DESC",
    array_merge($relatedIds, $relatedIds)
);

$bannedAccountCount = 0;
foreach ($accounts as $account) {
    if (!empty($account['banned'])) {
        $bannedAccountCount++;
    }
}
$canBanAccount = $bannedAccountCount < count($accounts);
$canApplyPenalty = !$deviceBanned || $canBanAccount;

$recentActions = adm_rows(
    $pdo,
    "SELECT action_name, reason, admin_name, created_at
     FROM hwid_admin_actions
     WHERE device_id IN ({$relatedPlaceholders})
     ORDER BY id DESC
     LIMIT 6",
    $relatedIds
);

$category = (string)($_GET['category'] ?? 'all');
$scope = (string)($_GET['scope'] ?? 'all');
$allowedCategories = ['all', 'microsoft', 'trusted', 'unsigned', 'suspicious'];
$allowedScopes = ['all', 'foreground', 'background'];
if (!in_array($category, $allowedCategories, true)) {
    $category = 'all';
}
if (!in_array($scope, $allowedScopes, true)) {
    $scope = 'all';
}

$processes = [];
if ($report) {
    $where = ['report_id=?'];
    $params = [(int)$report['id']];
    if ($category !== 'all') {
        $where[] = 'category=?';
        $params[] = $category;
    }
    if ($scope === 'foreground') {
        $where[] = 'is_foreground=1';
    } elseif ($scope === 'background') {
        $where[] = 'is_foreground=0';
    }

    $processes = adm_rows(
        $pdo,
        'SELECT * FROM hwid_process_entries WHERE ' . implode(' AND ', $where) .
        ' ORDER BY is_foreground DESC, risk_score DESC, process_name ASC',
        $params
    );
}

$csrf = hm_csrf_token('hwid_monitor_action');
$message = (string)($_GET['msg'] ?? '');
$messageMap = [
    'account_banned' => ['success', 'fa-user-lock', 'A conta selecionada foi banida sem bloquear o computador.'],
    'account_unbanned' => ['success', 'fa-user-check', 'A conta selecionada foi liberada. O estado do computador nao foi alterado.'],
    'device_banned' => ['success', 'fa-desktop', 'O computador foi bloqueado. As contas continuam liberadas para jogar em outro dispositivo.'],
    'device_unbanned' => ['success', 'fa-unlock', 'O computador foi liberado. Banimentos individuais de conta foram mantidos.'],
    'all_banned' => ['success', 'fa-shield-halved', 'O computador e todas as contas vinculadas foram bloqueados.'],
    'all_unbanned' => ['success', 'fa-shield', 'O computador e todas as contas vinculadas foram liberados.'],
    'reason_required' => ['danger', 'fa-circle-exclamation', 'Informe um motivo ou uma nota administrativa para concluir a acao.'],
    'account_required' => ['danger', 'fa-circle-exclamation', 'Selecione uma conta para esta acao.'],
    'invalid_account' => ['danger', 'fa-triangle-exclamation', 'A conta selecionada nao pertence a este computador. Atualize a pagina.'],
    'csrf' => ['danger', 'fa-triangle-exclamation', 'Sessao expirada. Atualize a pagina e tente novamente.'],
];
$feedback = $messageMap[$message] ?? null;
$categoryLabels = [
    'all' => 'Todos',
    'microsoft' => 'Microsoft',
    'trusted' => 'Assinados',
    'unsigned' => 'Sem assinatura',
    'suspicious' => 'Suspeitos',
];
$actionLabels = [
    'ban_account' => 'Conta banida',
    'unban_account' => 'Conta liberada',
    'ban_device' => 'HWID banido',
    'unban_device' => 'HWID liberado',
    'ban_device_accounts' => 'HWID e contas banidos',
    'unban_device_accounts' => 'HWID e contas liberados',
    'ban' => 'Banimento legado',
    'unban' => 'Liberacao legada',
];

admin_layout_start(
    'Analise do Jogador',
    $deviceBanned ? 'banned' : 'online',
    'Inventario, vinculos e penalidades independentes por conta ou computador.',
    ['eyebrow' => 'DISPOSITIVO #' . $deviceId]
);
?>

<?php if ($feedback): ?>
  <div class="admin-alert is-<?= adm_h($feedback[0]) ?>">
    <i class="fa-solid <?= adm_h($feedback[1]) ?>"></i>
    <span><?= adm_h($feedback[2]) ?></span>
  </div>
<?php endif; ?>

<section class="admin-device-hero <?= $deviceBanned ? 'is-banned' : '' ?>">
  <div class="admin-device-main">
    <span class="admin-device-icon"><i class="fa-solid fa-desktop"></i></span>
    <div>
      <span>COMPUTADOR MONITORADO</span>
      <h2><?= adm_h($device['account_name'] ?: 'Conta ainda nao vinculada') ?></h2>
      <p>IP <?= adm_h($device['ip_address'] ?: '-') ?> &bull; ultimo heartbeat <?= adm_h(adm_format_date($device['last_heartbeat'], true)) ?></p>
    </div>
  </div>
  <div class="admin-device-actions">
    <em class="admin-device-state"><?= $deviceBanned ? '<i class="fa-solid fa-lock"></i> HWID BANIDO' : '<i class="fa-solid fa-shield"></i> HWID ATIVO' ?></em>
    <div class="admin-device-action-buttons">
      <?php if ($canApplyPenalty): ?>
        <button class="admin-btn admin-btn-danger" type="button" data-penalty-open="apply">
          <i class="fa-solid fa-gavel"></i> Aplicar penalidade
        </button>
      <?php endif; ?>
      <?php if ($deviceBanned): ?>
        <button class="admin-btn admin-btn-success" type="button" data-penalty-open="unban_device">
          <i class="fa-solid fa-desktop"></i> Liberar HWID
        </button>
      <?php endif; ?>
      <?php if ($deviceBanned || $bannedAccountCount > 0): ?>
        <button class="admin-btn" type="button" data-penalty-open="unban_device_accounts">
          <i class="fa-solid fa-unlock-keyhole"></i> Liberar tudo
        </button>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="admin-device-facts">
  <div><i class="fa-solid fa-microchip"></i><span>CPU<strong><?= adm_h(substr((string)$device['cpu'], 0, 28)) ?></strong></span></div>
  <div><i class="fa-solid fa-hard-drive"></i><span>Disco<strong><?= adm_h(substr((string)$device['hdd'], 0, 28)) ?></strong></span></div>
  <div><i class="fa-solid fa-network-wired"></i><span>Rede<strong><?= adm_h(substr((string)$device['mac'], 0, 28)) ?></strong></span></div>
  <div><i class="fa-solid fa-fingerprint"></i><span>Identidades relacionadas<strong><?= count($relatedIds) ?> registro(s) do mesmo hardware</strong></span></div>
</section>

<section class="admin-penalty-overview">
  <div>
    <span class="admin-section-kicker">CENTRAL DE PENALIDADES</span>
    <h2>Escolha exatamente quem perde o acesso</h2>
    <p>Conta e computador sao bloqueios independentes. O modal mostra o impacto antes de executar.</p>
  </div>
  <div class="admin-penalty-statuses">
    <span class="<?= $deviceBanned ? 'is-danger' : 'is-safe' ?>"><i class="fa-solid fa-desktop"></i><strong>Computador</strong><?= $deviceBanned ? 'Banido' : 'Liberado' ?></span>
    <span class="<?= $bannedAccountCount > 0 ? 'is-warning' : 'is-safe' ?>"><i class="fa-solid fa-users"></i><strong>Contas banidas</strong><?= $bannedAccountCount ?> de <?= count($accounts) ?></span>
  </div>
</section>

<div class="admin-detail-grid">
  <section class="admin-card">
    <div class="admin-card-head">
      <div><span class="admin-section-kicker">VINCULOS</span><h2>Contas neste computador</h2></div>
      <em class="admin-count-pill"><?= count($accounts) ?></em>
    </div>
    <div class="admin-account-list admin-account-manage-list">
      <?php if (!$accounts): ?><div class="admin-empty"><p>Nenhuma conta vinculada.</p></div><?php endif; ?>
      <?php foreach ($accounts as $account): ?>
        <div class="admin-account-manage-row">
          <i class="fa-solid fa-user"></i>
          <span>
            <strong><?= adm_h($account['account_name']) ?></strong>
            <small>Ultimo uso: <?= adm_h(adm_format_date($account['last_seen'])) ?></small>
            <?php if (!empty($account['ban_reason'])): ?><small title="<?= adm_h($account['ban_reason']) ?>">Motivo: <?= adm_h($account['ban_reason']) ?></small><?php endif; ?>
          </span>
          <div class="admin-account-controls">
            <em class="admin-badge <?= !empty($account['banned']) ? 'is-danger' : 'is-safe' ?>"><?= !empty($account['banned']) ? 'Banida' : 'Liberada' ?></em>
            <button
              class="admin-account-action <?= !empty($account['banned']) ? 'is-unban' : '' ?>"
              type="button"
              data-penalty-open="<?= !empty($account['banned']) ? 'unban_account' : 'ban_account' ?>"
              data-account="<?= adm_h($account['account_name']) ?>"
            >
              <i class="fa-solid <?= !empty($account['banned']) ? 'fa-user-check' : 'fa-user-lock' ?>"></i>
              <?= !empty($account['banned']) ? 'Liberar' : 'Banir conta' ?>
            </button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="admin-card">
    <div class="admin-card-head">
      <div><span class="admin-section-kicker">ULTIMO ENVIO</span><h2>Resumo do inventario</h2></div>
    </div>
    <?php if (!$report): ?>
      <div class="admin-empty"><i class="fa-solid fa-cloud-arrow-down"></i><p>O cliente ainda nao enviou um inventario de processos.</p></div>
    <?php else: ?>
      <div class="admin-report-summary">
        <div><strong><?= (int)$report['process_count'] ?></strong><span>processos</span></div>
        <div><strong><?= (int)$report['foreground_count'] ?></strong><span>primeiro plano</span></div>
        <div class="<?= (int)$report['suspicious_count'] > 0 ? 'is-danger' : '' ?>"><strong><?= (int)$report['suspicious_count'] ?></strong><span>alertas altos</span></div>
      </div>
      <p class="admin-report-date"><i class="fa-solid fa-clock-rotate-left"></i> Recebido em <?= adm_h(adm_format_date($report['reported_at'], true)) ?> &bull; cliente <?= adm_h($report['client_version']) ?></p>
    <?php endif; ?>
  </section>
</div>

<?php if ($recentActions): ?>
  <section class="admin-card admin-audit-card">
    <div class="admin-card-head">
      <div><span class="admin-section-kicker">AUDITORIA</span><h2>Ultimas decisoes administrativas</h2></div>
      <span class="admin-security-note"><i class="fa-solid fa-clock-rotate-left"></i> <?= count($recentActions) ?> registros</span>
    </div>
    <div class="admin-audit-list">
      <?php foreach ($recentActions as $recentAction): ?>
        <article>
          <span class="admin-audit-icon"><i class="fa-solid fa-file-shield"></i></span>
          <div>
            <strong><?= adm_h($actionLabels[$recentAction['action_name']] ?? $recentAction['action_name']) ?></strong>
            <p><?= adm_h($recentAction['reason'] ?: 'Sem observacao') ?></p>
          </div>
          <span><strong><?= adm_h($recentAction['admin_name']) ?></strong><small><?= adm_h(adm_format_date($recentAction['created_at'], true)) ?></small></span>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<section class="admin-card">
  <div class="admin-card-head">
    <div><span class="admin-section-kicker">APLICATIVOS DO WINDOWS</span><h2>Processos em execucao</h2></div>
    <span class="admin-security-note"><i class="fa-solid fa-filter"></i> <?= count($processes) ?> neste filtro</span>
  </div>

  <div class="admin-filter-row">
    <nav class="admin-tabs">
      <?php foreach ($categoryLabels as $filter => $label): ?>
        <a class="<?= $category === $filter ? 'is-active' : '' ?>" href="?device_id=<?= $deviceId ?>&category=<?= adm_h($filter) ?>&scope=<?= adm_h($scope) ?>"><?= adm_h($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <nav class="admin-tabs admin-tabs-secondary">
      <?php foreach (['all' => 'Todos os planos', 'foreground' => 'Primeiro plano', 'background' => 'Segundo plano'] as $filter => $label): ?>
        <a class="<?= $scope === $filter ? 'is-active' : '' ?>" href="?device_id=<?= $deviceId ?>&category=<?= adm_h($category) ?>&scope=<?= adm_h($filter) ?>"><?= adm_h($label) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>

  <div class="admin-process-grid">
    <?php if (!$processes): ?>
      <div class="admin-empty admin-empty-wide"><i class="fa-solid fa-window-restore"></i><p>Nenhum aplicativo encontrado neste filtro.</p></div>
    <?php endif; ?>
    <?php foreach ($processes as $process): ?>
      <?php
      $processCategory = (string)$process['category'];
      $risk = (int)$process['risk_score'];
      $icon = adm_process_icon((string)$process['process_name'], (string)$process['publisher'], $processCategory);
      ?>
      <article class="admin-process-card is-<?= adm_h($processCategory) ?>">
        <span class="admin-process-icon"><i class="<?= adm_h($icon) ?>"></i></span>
        <div class="admin-process-copy">
          <div class="admin-process-title">
            <strong><?= adm_h($process['display_name'] ?: $process['process_name']) ?></strong>
            <em class="admin-badge"><?= !empty($process['is_foreground']) ? 'Primeiro plano' : 'Segundo plano' ?></em>
          </div>
          <?php if ($process['display_name']): ?><small><?= adm_h($process['process_name']) ?></small><?php endif; ?>
          <p><i class="fa-solid fa-building"></i> <?= adm_h($process['publisher'] ?: 'Fornecedor nao informado') ?></p>
          <div class="admin-process-tags">
            <em class="admin-badge category-<?= adm_h($processCategory) ?>"><?= adm_h(hm_category_label($processCategory)) ?></em>
            <?php if ((int)$process['instance_count'] > 1): ?><em class="admin-badge"><?= (int)$process['instance_count'] ?> instancias</em><?php endif; ?>
          </div>
          <?php if ($process['risk_reason']): ?><p class="admin-risk-reason"><?= adm_h($process['risk_reason']) ?></p><?php endif; ?>
          <?php if ($process['sha256']): ?><code title="<?= adm_h($process['sha256']) ?>">SHA-256 <?= adm_h(substr($process['sha256'], 0, 22)) ?>...</code><?php endif; ?>
        </div>
        <span class="admin-risk-score <?= $risk >= 70 ? 'is-high' : ($risk >= 20 ? 'is-medium' : '') ?>"><strong><?= $risk ?></strong><small>risco</small></span>
      </article>
    <?php endforeach; ?>
  </div>
</section>

<p class="admin-evidence-note"><i class="fa-solid fa-scale-balanced"></i> Nome, fornecedor ausente ou hash isolado nao comprovam trapaca. Revise o conjunto de sinais antes de aplicar uma penalidade.</p>

<div class="admin-penalty-modal" hidden data-penalty-modal>
  <div class="admin-penalty-backdrop" data-penalty-close></div>
  <section class="admin-penalty-dialog" role="dialog" aria-modal="true" aria-labelledby="penaltyModalTitle">
    <form method="post" action="hwid-action.php" data-penalty-form>
      <input type="hidden" name="csrf_token" value="<?= adm_h($csrf) ?>">
      <input type="hidden" name="device_id" value="<?= $deviceId ?>">
      <input type="hidden" name="action" value="" data-penalty-action>
      <input type="hidden" name="account_name" value="" data-penalty-account>

      <header class="admin-penalty-dialog-head">
        <span class="admin-penalty-dialog-icon" data-penalty-icon><i class="fa-solid fa-gavel"></i></span>
        <div>
          <span>CONTROLE DE ACESSO</span>
          <h2 id="penaltyModalTitle" data-penalty-title>Aplicar penalidade</h2>
          <p data-penalty-subtitle>Escolha o alcance antes de confirmar.</p>
        </div>
        <button type="button" aria-label="Fechar" data-penalty-close><i class="fa-solid fa-xmark"></i></button>
      </header>

      <div class="admin-penalty-dialog-body">
        <div class="admin-penalty-scope-picker" data-penalty-picker>
          <label class="<?= !$canBanAccount ? 'is-disabled' : '' ?>">
            <input type="radio" name="scope_choice" value="ban_account" <?= !$canBanAccount ? 'disabled' : '' ?>>
            <span><i class="fa-solid fa-user-lock"></i><strong>Somente uma conta</strong><small>Bloqueia a conta em qualquer computador. O HWID permanece livre.</small></span>
          </label>
          <label class="<?= $deviceBanned ? 'is-disabled' : '' ?>">
            <input type="radio" name="scope_choice" value="ban_device" <?= $deviceBanned ? 'disabled' : '' ?>>
            <span><i class="fa-solid fa-desktop"></i><strong>Somente o computador</strong><small>Bloqueia este hardware. As contas podem jogar em outro computador.</small></span>
          </label>
          <label class="<?= $deviceBanned && !$canBanAccount ? 'is-disabled' : '' ?>">
            <input type="radio" name="scope_choice" value="ban_device_accounts" <?= $deviceBanned && !$canBanAccount ? 'disabled' : '' ?>>
            <span><i class="fa-solid fa-shield-halved"></i><strong>Computador + contas</strong><small>Bloqueio total do hardware e de todas as contas vinculadas.</small></span>
          </label>
        </div>

        <label class="admin-penalty-field" hidden data-penalty-account-field>
          <span>Conta que sera afetada</span>
          <select data-penalty-account-select>
            <option value="">Selecione uma conta</option>
            <?php foreach ($accounts as $account): ?>
              <?php if (empty($account['banned'])): ?>
                <option value="<?= adm_h($account['account_name']) ?>"><?= adm_h($account['account_name']) ?></option>
              <?php endif; ?>
            <?php endforeach; ?>
          </select>
        </label>

        <div class="admin-penalty-impact" data-penalty-impact>
          <i class="fa-solid fa-circle-info"></i>
          <div><strong>Escolha uma opcao</strong><p>O impacto exato da penalidade aparecera aqui.</p></div>
        </div>

        <div class="admin-penalty-reason-grid">
          <label class="admin-penalty-field">
            <span>Categoria</span>
            <select data-reason-preset>
              <option value="">Selecione ou escreva abaixo</option>
              <option value="Uso de programa proibido">Uso de programa proibido</option>
              <option value="Evasao de banimento">Evasao de banimento</option>
              <option value="Abuso, exploit ou fraude">Abuso, exploit ou fraude</option>
              <option value="Decisao revisada pela administracao">Decisao revisada</option>
              <option value="Outro motivo administrativo">Outro</option>
            </select>
          </label>
          <label class="admin-penalty-field admin-penalty-reason">
            <span data-reason-label>Motivo detalhado</span>
            <textarea name="reason" maxlength="255" required placeholder="Descreva a evidencia ou a justificativa da decisao." data-penalty-reason></textarea>
            <small><span data-reason-count>0</span>/255 caracteres</small>
          </label>
        </div>

        <label class="admin-penalty-ack">
          <input type="checkbox" required data-penalty-ack>
          <span>Revisei o alcance acima e confirmo que esta e a acao correta.</span>
        </label>
      </div>

      <footer class="admin-penalty-dialog-foot">
        <button class="admin-btn" type="button" data-penalty-close>Cancelar</button>
        <button class="admin-btn admin-btn-danger" type="submit" disabled data-penalty-submit>
          <i class="fa-solid fa-gavel"></i> Confirmar acao
        </button>
      </footer>
    </form>
  </section>
</div>

<script>
(() => {
  const modal = document.querySelector('[data-penalty-modal]');
  if (!modal) return;

  const form = modal.querySelector('[data-penalty-form]');
  const actionInput = modal.querySelector('[data-penalty-action]');
  const accountInput = modal.querySelector('[data-penalty-account]');
  const picker = modal.querySelector('[data-penalty-picker]');
  const accountField = modal.querySelector('[data-penalty-account-field]');
  const accountSelect = modal.querySelector('[data-penalty-account-select]');
  const title = modal.querySelector('[data-penalty-title]');
  const subtitle = modal.querySelector('[data-penalty-subtitle]');
  const icon = modal.querySelector('[data-penalty-icon] i');
  const impact = modal.querySelector('[data-penalty-impact]');
  const reason = modal.querySelector('[data-penalty-reason]');
  const reasonLabel = modal.querySelector('[data-reason-label]');
  const reasonCount = modal.querySelector('[data-reason-count]');
  const preset = modal.querySelector('[data-reason-preset]');
  const acknowledge = modal.querySelector('[data-penalty-ack]');
  const submit = modal.querySelector('[data-penalty-submit]');
  const scopeInputs = [...modal.querySelectorAll('input[name="scope_choice"]')];
  let lastFocus = null;

  const actions = {
    ban_account: {
      title: 'Banir somente a conta',
      subtitle: 'O computador continuara disponivel para outras contas.',
      icon: 'fa-user-lock',
      button: 'Banir conta',
      impact: account => `A conta ${account || 'selecionada'} perdera o acesso em qualquer computador. Nenhum HWID sera bloqueado.`,
      danger: true
    },
    ban_device: {
      title: 'Banir somente o computador',
      subtitle: 'As contas vinculadas poderao jogar em outro hardware.',
      icon: 'fa-desktop',
      button: 'Banir computador',
      impact: () => 'Todas as sessoes neste hardware serao encerradas. As contas permanecerao liberadas em outros computadores.',
      danger: true
    },
    ban_device_accounts: {
      title: 'Banimento completo',
      subtitle: 'Esta e a opcao de maior alcance.',
      icon: 'fa-shield-halved',
      button: 'Banir computador e contas',
      impact: () => `O hardware e todas as <?= count($accounts) ?> conta(s) vinculada(s) perderao o acesso. Sessoes relacionadas serao encerradas.`,
      danger: true
    },
    unban_account: {
      title: 'Liberar somente a conta',
      subtitle: 'O estado de banimento do computador sera preservado.',
      icon: 'fa-user-check',
      button: 'Liberar conta',
      impact: account => `A conta ${account || 'selecionada'} voltara a ter acesso em computadores liberados. O HWID atual nao sera alterado.`,
      danger: false
    },
    unban_device: {
      title: 'Liberar somente o HWID',
      subtitle: 'Banimentos individuais de conta serao preservados.',
      icon: 'fa-desktop',
      button: 'Liberar computador',
      impact: () => 'Este hardware voltara a aceitar conexoes, mas contas banidas continuarao sem acesso.',
      danger: false
    },
    unban_device_accounts: {
      title: 'Liberar computador e contas',
      subtitle: 'Remove todos os bloqueios vinculados a este hardware.',
      icon: 'fa-unlock-keyhole',
      button: 'Liberar tudo',
      impact: () => `O HWID e as <?= count($accounts) ?> conta(s) vinculada(s) serao liberados.`,
      danger: false
    }
  };

  function updateSummary(action, account = '') {
    const config = actions[action];
    actionInput.value = config ? action : '';
    accountInput.value = account;
    if (!config) {
      title.textContent = 'Aplicar penalidade';
      subtitle.textContent = 'Escolha o alcance antes de confirmar.';
      icon.className = 'fa-solid fa-gavel';
      impact.innerHTML = '<i class="fa-solid fa-circle-info"></i><div><strong>Escolha uma opcao</strong><p>O impacto exato da penalidade aparecera aqui.</p></div>';
      submit.disabled = true;
      return;
    }

    title.textContent = config.title;
    subtitle.textContent = config.subtitle;
    icon.className = `fa-solid ${config.icon}`;
    impact.innerHTML = `<i class="fa-solid ${config.danger ? 'fa-triangle-exclamation' : 'fa-circle-check'}"></i><div><strong>Impacto desta decisao</strong><p>${config.impact(account)}</p></div>`;
    submit.classList.toggle('admin-btn-danger', config.danger);
    submit.classList.toggle('admin-btn-success', !config.danger);
    submit.innerHTML = `<i class="fa-solid ${config.icon}"></i> ${config.button}`;
    reasonLabel.textContent = config.danger ? 'Motivo detalhado' : 'Nota da revisao';
    submit.disabled = !acknowledge.checked ||
      (action === 'ban_account' && !account);
  }

  function resetModal() {
    form.reset();
    actionInput.value = '';
    accountInput.value = '';
    picker.hidden = false;
    accountField.hidden = true;
    reasonCount.textContent = '0';
    updateSummary('');
  }

  function openModal(trigger) {
    resetModal();
    lastFocus = trigger;
    const mode = trigger.dataset.penaltyOpen;
    const account = trigger.dataset.account || '';

    if (mode !== 'apply') {
      picker.hidden = true;
      accountField.hidden = true;
      updateSummary(mode, account);
    }

    modal.hidden = false;
    document.body.classList.add('admin-modal-open');
    window.setTimeout(() => {
      const focusTarget = mode === 'apply'
        ? modal.querySelector('input[name="scope_choice"]:not(:disabled)')
        : reason;
      if (focusTarget) focusTarget.focus();
    }, 20);
  }

  function closeModal() {
    modal.hidden = true;
    document.body.classList.remove('admin-modal-open');
    if (lastFocus) lastFocus.focus();
  }

  document.querySelectorAll('[data-penalty-open]').forEach(trigger => {
    trigger.addEventListener('click', () => openModal(trigger));
  });
  modal.querySelectorAll('[data-penalty-close]').forEach(trigger => {
    trigger.addEventListener('click', closeModal);
  });

  scopeInputs.forEach(input => {
    input.addEventListener('change', () => {
      const needsAccount = input.value === 'ban_account';
      accountField.hidden = !needsAccount;
      const account = needsAccount ? accountSelect.value : '';
      updateSummary(input.value, account);
      if (needsAccount) accountSelect.focus();
    });
  });

  accountSelect.addEventListener('change', () => {
    updateSummary('ban_account', accountSelect.value);
  });
  preset.addEventListener('change', () => {
    if (preset.value && reason.value.trim() === '') {
      reason.value = preset.value + ': ';
      reason.dispatchEvent(new Event('input'));
      reason.focus();
    }
  });
  reason.addEventListener('input', () => {
    reasonCount.textContent = String(reason.value.length);
  });
  acknowledge.addEventListener('change', () => {
    if (actionInput.value) {
      submit.disabled = !acknowledge.checked ||
        (actionInput.value === 'ban_account' && !accountInput.value);
    }
  });
  form.addEventListener('submit', event => {
    if (!actionInput.value) {
      event.preventDefault();
      return;
    }
    submit.disabled = true;
    submit.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Processando...';
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !modal.hidden) closeModal();
  });
})();
</script>

<?php admin_layout_end(); ?>
