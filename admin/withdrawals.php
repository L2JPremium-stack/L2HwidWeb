<?php
require __DIR__ . '/../db.php';
$config = require __DIR__ . '/../config.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/withdrawal_lib.php';
require __DIR__ . '/admin-lib.php';
require __DIR__ . '/layout.php';

adminWithdrawEnsureSchema($pdo);

$statusRaw = (string)($_GET['status'] ?? 'pending');
$allowedStatuses = ['pending', 'processing', 'api_error', 'paid', 'rejected', 'cancelled', 'all'];
$statusFilter = in_array($statusRaw, $allowedStatuses, true) ? $statusRaw : 'pending';
$where = '';
$params = [];
if ($statusFilter !== 'all') {
    $where = 'WHERE w.status=?';
    $params[] = $statusFilter;
}

$stmt = $pdo->prepare(
    "SELECT w.*, a.balance AS current_balance, a.access_level
     FROM site_balance_withdrawals w
     LEFT JOIN accounts a ON a.login=w.account
     {$where}
     ORDER BY
       CASE WHEN w.status='pending' THEN 0 WHEN w.status='api_error' THEN 1 ELSE 2 END,
       w.id DESC
     LIMIT 100"
);
$stmt->execute($params);
$withdrawals = $stmt->fetchAll(PDO::FETCH_ASSOC);

$statusCounts = [];
foreach (adm_rows(
    $pdo,
    'SELECT status, COUNT(*) total FROM site_balance_withdrawals GROUP BY status'
) as $row) {
    $statusCounts[(string)$row['status']] = (int)$row['total'];
}

$messages = [
    'manual_paid' => ['success', 'Saque marcado como pago.'],
    'rejected' => ['success', 'Saque recusado e saldo devolvido.'],
    'api_paid' => ['success', 'Payout API executado e saque marcado como pago.'],
    'api_disabled' => ['danger', 'Payout API desligada. Use o pagamento manual.'],
    'api_config' => ['danger', 'Payout API sem endpoint ou token configurado.'],
    'api_fail' => ['danger', 'Nao foi possivel executar a Payout API.'],
    'csrf' => ['danger', 'Sessao expirada. Atualize a pagina.'],
    'not_found' => ['danger', 'Saque nao encontrado ou ja processado.'],
    'fail' => ['danger', 'Nao foi possivel concluir a operacao.'],
];
$message = $messages[(string)($_GET['msg'] ?? '')] ?? null;
$apiEnabled = !empty($config['balance_withdrawal']['payout_api']['enabled']);
$csrf = app_csrf_token('admin_withdrawal_action');
$tabs = [
    'pending' => 'Pendentes',
    'api_error' => 'Erro API',
    'processing' => 'Processando',
    'paid' => 'Pagos',
    'rejected' => 'Recusados',
    'all' => 'Todos',
];

admin_layout_start(
    'Saques Pix',
    'withdrawals',
    'Analise pedidos, pague manualmente ou devolva o saldo com registro administrativo.'
);
?>

<?php if (!$apiEnabled): ?>
  <div class="admin-alert"><i class="fa-solid fa-circle-info"></i><span>A API de payout esta desligada. O fluxo seguro e pagar no aplicativo e marcar o pedido como pago.</span></div>
<?php endif; ?>
<?php if ($message): ?>
  <div class="admin-alert is-<?= adm_h($message[0]) ?>"><i class="fa-solid fa-circle-check"></i><span><?= adm_h($message[1]) ?></span></div>
<?php endif; ?>

<section class="admin-card">
  <div class="admin-card-head">
    <div>
      <span class="admin-section-kicker">FINANCEIRO</span>
      <h2>Fila de solicitacoes</h2>
    </div>
    <span class="admin-security-note"><i class="fa-solid fa-lock"></i> Acoes protegidas por sessao e CSRF</span>
  </div>

  <nav class="admin-tabs" aria-label="Filtros de saque">
    <?php foreach ($tabs as $key => $label): ?>
      <a class="<?= $statusFilter === $key ? 'is-active' : '' ?>" href="?status=<?= adm_h($key) ?>">
        <?= adm_h($label) ?>
        <?php if (isset($statusCounts[$key])): ?><em><?= (int)$statusCounts[$key] ?></em><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </nav>

  <div class="admin-table-wrap">
    <table class="admin-table admin-withdraw-table">
      <thead>
        <tr><th>Pedido</th><th>Conta e valor</th><th>Chave Pix</th><th>Status</th><th>Historico</th><th>Acoes</th></tr>
      </thead>
      <tbody>
      <?php if (!$withdrawals): ?>
        <tr><td colspan="6" class="admin-table-empty">Nenhum saque encontrado neste filtro.</td></tr>
      <?php endif; ?>
      <?php foreach ($withdrawals as $withdrawal): ?>
        <?php
        $id = (int)$withdrawal['id'];
        $status = (string)$withdrawal['status'];
        $canAct = in_array($status, ['pending', 'api_error'], true);
        $pixKeyId = 'pixKey' . $id;
        ?>
        <tr id="withdrawal-<?= $id ?>">
          <td><strong>#<?= $id ?></strong><small><?= adm_h(adm_format_date($withdrawal['created_at'])) ?></small></td>
          <td>
            <strong><?= adm_h($withdrawal['account']) ?></strong>
            <span class="admin-money">R$ <?= number_format((float)$withdrawal['amount_brl'], 2, ',', '.') ?></span>
            <small><?= number_format((int)$withdrawal['amount_balance'], 0, ',', '.') ?> saldo debitado • saldo atual <?= number_format((int)($withdrawal['current_balance'] ?? 0), 0, ',', '.') ?></small>
          </td>
          <td>
            <span class="admin-pix-type"><?= adm_h(strtoupper($withdrawal['pix_key_type'])) ?></span>
            <div class="admin-copy-field">
              <input id="<?= adm_h($pixKeyId) ?>" value="<?= adm_h($withdrawal['pix_key']) ?>" readonly>
              <button type="button" title="Copiar chave" onclick="navigator.clipboard.writeText(document.getElementById('<?= adm_h($pixKeyId) ?>').value)"><i class="fa-regular fa-copy"></i></button>
            </div>
            <small><?= adm_h(adminWithdrawMaskPixKey((string)$withdrawal['pix_key_type'], (string)$withdrawal['pix_key'])) ?></small>
          </td>
          <td>
            <em class="admin-badge admin-status-<?= adm_h($status) ?>"><?= adm_h(adminWithdrawStatusLabel($status)) ?></em>
            <?php if (!empty($withdrawal['payout_reference'])): ?><small>Ref: <?= adm_h($withdrawal['payout_reference']) ?></small><?php endif; ?>
          </td>
          <td>
            <small>Atualizado: <?= adm_h(adm_format_date($withdrawal['updated_at'] ?: $withdrawal['created_at'])) ?></small>
            <small>Admin: <?= adm_h($withdrawal['processed_by'] ?: '-') ?></small>
            <?php if (!empty($withdrawal['admin_note'])): ?><small><?= adm_h($withdrawal['admin_note']) ?></small><?php endif; ?>
          </td>
          <td>
            <?php if ($canAct): ?>
              <details class="admin-action-menu">
                <summary><i class="fa-solid fa-ellipsis"></i> Processar</summary>
                <div>
                  <form method="post" action="withdrawal_action.php">
                    <input type="hidden" name="csrf_token" value="<?= adm_h($csrf) ?>">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <input type="hidden" name="action" value="manual_paid">
                    <input type="text" name="reference" maxlength="120" placeholder="Referencia Pix/manual">
                    <input type="text" name="note" maxlength="255" placeholder="Observacao">
                    <button class="admin-btn admin-btn-success" type="submit"><i class="fa-solid fa-check"></i> Marcar pago</button>
                  </form>
                  <form method="post" action="withdrawal_action.php">
                    <input type="hidden" name="csrf_token" value="<?= adm_h($csrf) ?>">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <input type="hidden" name="action" value="api_pay">
                    <button class="admin-btn" type="submit" <?= $apiEnabled ? '' : 'disabled' ?>><i class="fa-solid fa-cloud-arrow-up"></i> Enviar via API</button>
                  </form>
                  <form method="post" action="withdrawal_action.php" onsubmit="return confirm('Recusar este saque e devolver o saldo?');">
                    <input type="hidden" name="csrf_token" value="<?= adm_h($csrf) ?>">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <input type="hidden" name="action" value="reject">
                    <input type="text" name="note" maxlength="255" required placeholder="Motivo da recusa">
                    <button class="admin-btn admin-btn-danger" type="submit"><i class="fa-solid fa-xmark"></i> Recusar e devolver</button>
                  </form>
                </div>
              </details>
            <?php else: ?>
              <span class="admin-processed"><i class="fa-solid fa-check-double"></i> Processado</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php admin_layout_end(); ?>
