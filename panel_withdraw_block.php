<?php
$withdrawCfg = $config['balance_withdrawal'] ?? [];
$withdrawEnabled = !empty($withdrawCfg['enabled']);
$withdrawCoinName = (string)($withdrawCfg['coin_name'] ?? ($config['donation']['coin_name'] ?? 'Coins'));
$withdrawBalance = (int)($acc['balance'] ?? 0);
$withdrawBalancePerReal = max(1, (int)($withdrawCfg['site_balance_per_real'] ?? ($config['donation']['coins_per_real'] ?? 1)));
$withdrawMin = max(0.01, (float)($withdrawCfg['min_reais'] ?? 1.00));
$withdrawMax = max($withdrawMin, (float)($withdrawCfg['max_reais'] ?? 500.00));
$withdrawBalanceMax = floor(($withdrawBalance / $withdrawBalancePerReal) * 100) / 100;
$withdrawEffectiveMax = min($withdrawMax, $withdrawBalanceMax);
$withdrawInputMax = max($withdrawMin, $withdrawEffectiveMax);
$withdrawCanSubmit = $withdrawEnabled && $withdrawEffectiveMax >= $withdrawMin;
$withdrawRows = [];

try {
    $withdrawStmt = $pdo->prepare("
        SELECT id, amount_balance, amount_brl, pix_key_type, pix_key, status, created_at, updated_at, paid_at
        FROM site_balance_withdrawals
        WHERE account=?
        ORDER BY id DESC
        LIMIT 5
    ");
    $withdrawStmt->execute([$user]);
    $withdrawRows = $withdrawStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $ignored) {
    $withdrawRows = [];
}

function panelWithdrawMaskPixKey(string $type, string $key): string
{
    if ($type === 'cpf') {
        return substr($key, 0, 3) . '.***.***-' . substr($key, -2);
    }

    if ($type === 'cnpj') {
        return substr($key, 0, 2) . '.***.***/****-' . substr($key, -2);
    }

    if ($type === 'email') {
        [$name, $domain] = array_pad(explode('@', $key, 2), 2, '');
        return substr($name, 0, 2) . '***@' . $domain;
    }

    if ($type === 'phone') {
        return substr($key, 0, 4) . '*****' . substr($key, -2);
    }

    return substr($key, 0, 4) . '...' . substr($key, -4);
}

function panelWithdrawStatusLabel(string $status): string
{
    $labels = [
        'pending' => 'Pendente',
        'paid' => 'Pago',
        'rejected' => 'Recusado',
        'cancelled' => 'Cancelado',
    ];

    return $labels[$status] ?? 'Pendente';
}

$withdrawError = (string)($_GET['withdraw_error'] ?? '');
$withdrawErrors = [
    'disabled' => 'Sistema de saque indisponivel no momento.',
    'csrf' => 'Sessao expirada. Atualize a pagina e tente novamente.',
    'amount' => 'Valor de saque invalido ou fora do limite configurado.',
    'pix' => 'Chave Pix invalida para o tipo selecionado.',
    'confirm' => 'Confirme que a chave Pix esta correta.',
    'balance' => 'Saldo insuficiente para esse saque.',
    'pending' => 'Voce ja possui uma solicitacao de saque pendente.',
    'account' => 'Conta nao encontrada.',
    'fail' => 'Nao foi possivel solicitar o saque agora. Sistema indisponivel.',
];
?>

<div class="withdrawal-card" id="withdraw-card">
    <h3>Saque Pix do Saldo</h3>

    <?php if (($_GET['withdraw_success'] ?? '') === '1'): ?>
        <div class="msg success">Solicitacao de saque enviada. O saldo foi reservado e o pagamento ficara pendente de conferencia. </div>
    <?php endif; ?>

    <?php if ($withdrawError !== ''): ?>
        <div class="msg error"><?= htmlspecialchars($withdrawErrors[$withdrawError] ?? $withdrawErrors['fail']) ?></div>
    <?php endif; ?>

    <?php if (!$withdrawEnabled): ?>
        <div class="msg error">Sistema de saque indisponivel no momento.</div>
    <?php else: ?>
        <p class="withdrawal-muted">
            Escolha o valor em reais e informe a chave Pix que deve receber o pagamento.
        </p>

        <div class="withdrawal-summary">
            <div>
                <span>Saldo disponivel</span>
                <strong><?= number_format($withdrawBalance, 0, ',', '.') ?> <?= htmlspecialchars($withdrawCoinName) ?></strong>
            </div>
            <div>
                <span>Conversao</span>
                <strong><?= number_format($withdrawBalancePerReal, 0, ',', '.') ?> <?= htmlspecialchars($withdrawCoinName) ?> = R$ 1,00</strong>
            </div>
            <div>
                <span>Limite por saque</span>
                <strong>R$ <?= number_format($withdrawMin, 2, ',', '.') ?> a R$ <?= number_format($withdrawMax, 2, ',', '.') ?></strong>
            </div>
        </div>

        <?php if (!$withdrawCanSubmit): ?>
            <div class="msg error">Sistema indisponivel para sua conta: saldo menor que o minimo.</div>
        <?php endif; ?>

        <form class="withdrawal-form" method="post" action="withdraw_balance.php" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(app_csrf_token('balance_withdrawal')) ?>">

            <div class="withdrawal-grid">
                <div>
                    <label for="withdrawAmount">Valor para sacar</label>
                    <input
                        id="withdrawAmount"
                        name="amount_brl"
                        type="number"
                        inputmode="decimal"
                        step="0.01"
                        min="<?= htmlspecialchars(number_format($withdrawMin, 2, '.', '')) ?>"
                        max="<?= htmlspecialchars(number_format($withdrawInputMax, 2, '.', '')) ?>"
                        value="<?= htmlspecialchars(number_format($withdrawMin, 2, '.', '')) ?>"
                        <?= $withdrawCanSubmit ? 'required' : 'disabled' ?>>
                    <small>Debita <span id="withdrawCost"><?= number_format((int)ceil($withdrawMin * $withdrawBalancePerReal), 0, ',', '.') ?></span> <?= htmlspecialchars($withdrawCoinName) ?> do saldo.</small>
                </div>

                <div>
                    <label for="withdrawPixType">Tipo de chave Pix</label>
                    <select id="withdrawPixType" name="pix_key_type" <?= $withdrawCanSubmit ? '' : 'disabled' ?>>
                        <option value="cpf">CPF</option>
                        <option value="cnpj">CNPJ</option>
                        <option value="email">E-mail</option>
                        <option value="phone">Telefone</option>
                        <option value="random" selected>Chave aleatoria</option>
                    </select>
                </div>
            </div>

            <label for="withdrawPixKey">Chave Pix</label>
            <input
                id="withdrawPixKey"
                name="pix_key"
                type="text"
                maxlength="140"
                placeholder="Cole sua chave Pix"
                <?= $withdrawCanSubmit ? 'required' : 'disabled' ?>>

            <label class="withdrawal-confirm">
                <input type="checkbox" name="confirm_withdrawal" value="1" <?= $withdrawCanSubmit ? 'required' : 'disabled' ?>>
                <span>Confirmo que a chave Pix esta correta.</span>
            </label>

            <center><button type="submit" <?= $withdrawCanSubmit ? '' : 'disabled' ?>>Solicitar Saque Pix</button></center>
        </form>

        <?php if (!empty($withdrawRows)): ?>
            <div class="withdrawal-history">
                <h4>Meus saques recentes</h4>
                <div class="withdrawal-list">
                    <?php foreach ($withdrawRows as $row): ?>
                        <?php
                        $status = (string)($row['status'] ?? 'pending');
                        $pixType = (string)($row['pix_key_type'] ?? 'random');
                        $pixKey = (string)($row['pix_key'] ?? '');
                        ?>
                        <div class="withdrawal-row">
                            <div>
                                <strong>R$ <?= number_format((float)$row['amount_brl'], 2, ',', '.') ?></strong>
                                <span><?= number_format((int)$row['amount_balance'], 0, ',', '.') ?> <?= htmlspecialchars($withdrawCoinName) ?> - <?= htmlspecialchars(panelWithdrawMaskPixKey($pixType, $pixKey)) ?></span>
                            </div>
                            <em class="withdrawal-status withdrawal-status-<?= htmlspecialchars($status) ?>"><?= htmlspecialchars(panelWithdrawStatusLabel($status)) ?></em>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <script>
        (function(){
            const amount = document.getElementById('withdrawAmount');
            const cost = document.getElementById('withdrawCost');
            const pixType = document.getElementById('withdrawPixType');
            const pixKey = document.getElementById('withdrawPixKey');
            const perReal = <?= json_encode($withdrawBalancePerReal) ?>;

            function updateCost(){
                if (!amount || !cost) return;
                const value = Math.max(0, parseFloat(amount.value || '0'));
                cost.textContent = Math.ceil(value * perReal).toLocaleString('pt-BR');
            }

            function updatePixPlaceholder(){
                if (!pixType || !pixKey) return;
                const placeholders = {
                    cpf: '000.000.000-00',
                    cnpj: '00.000.000/0000-00',
                    email: 'seuemail@email.com',
                    phone: '+55 DDD numero',
                    random: 'Cole a chave aleatoria'
                };
                pixKey.placeholder = placeholders[pixType.value] || 'Cole sua chave Pix';
            }

            if (amount) amount.addEventListener('input', updateCost);
            if (pixType) pixType.addEventListener('change', updatePixPlaceholder);
            updateCost();
            updatePixPlaceholder();
        })();
        </script>
    <?php endif; ?>
</div>
