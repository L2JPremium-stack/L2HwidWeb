<?php
$transferCfg = $config['coin_transfer'] ?? [];
$transferEnabled = !empty($transferCfg['enabled']);
$transferItemName = (string)($transferCfg['item_name'] ?? 'Coin Donate');
$transferItemId = (int)($transferCfg['item_id'] ?? 0);
$transferRate = max(1, (int)($transferCfg['site_balance_per_item'] ?? 1));
$transferMin = max(1, (int)($transferCfg['min_amount'] ?? 1));
$transferMax = max($transferMin, (int)($transferCfg['max_amount'] ?? 100000));
$transferAllowOther = !empty($transferCfg['allow_send_to_other_character']);
$transferRequireOffline = !empty($transferCfg['require_offline_target']);
$siteBalance = (int)($acc['balance'] ?? 0);
?>

<div class="panel-card transfer-card panel-full" id="transfer-card">
    <h3>Transferir saldo para o jogo</h3>

    <?php if (!$transferEnabled): ?>
        <div class="msg error">Transferência indisponível no momento.</div>
    <?php else: ?>
        <p class="transfer-muted">
            Seu saldo atual: <strong><?= number_format($siteBalance, 0, ',', '.') ?></strong> 
       
        </p>

        <?php if ($transferRequireOffline): ?>
            <p class="transfer-warning">Por segurança o personagem destino precisa estar offline.</p>
        <?php endif; ?>

        <?php if (($_GET['transfer_success'] ?? '') === '1'): ?>
            <div class="msg success">Transferência realizada com sucesso. O item foi enviado para a bolsa do personagem.</div>
        <?php endif; ?>

        <?php
        $transferError = (string)($_GET['transfer_error'] ?? '');
        $transferErrors = [
            'disabled' => 'Transferência desativada.',
            'config' => 'Configuração do item inválida.',
            'amount' => 'Quantidade inválida.',
            'balance' => 'Saldo insuficiente.',
            'char' => 'Personagem não encontrado.',
            'target' => 'Nome do personagem destino inválido.',
            'online' => 'O personagem destino está online. Saia do jogo e tente novamente.',
            'lock' => 'Sistema ocupado. Tente novamente.',
            'other_disabled' => 'Envio para outro jogador está desativado.',
            'csrf' => 'Sessão expirada. Atualize a página e tente novamente.',
            'fail' => 'Não foi possível concluir a transferência.',
        ];
        ?>
        <?php if ($transferError !== ''): ?>
            <div class="msg error"><?= htmlspecialchars($transferErrors[$transferError] ?? $transferErrors['fail']) ?></div>
        <?php endif; ?>

        <form class="transfer-form" method="post" action="transfer_balance.php" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(app_csrf_token('transfer_balance')) ?>">
            <div class="transfer-grid">
                <div>
                    <label for="transferAmount">Quantidade de itens</label>
                    <input id="transferAmount"
                           name="amount"
                           type="number"
                           min="<?= $transferMin ?>"
                           max="<?= min($transferMax, max($transferMin, intdiv($siteBalance, $transferRate))) ?>"
                           value="<?= $transferMin ?>"
                           required>
                    <small>Custo: <span id="transferCost"><?= $transferMin * $transferRate ?></span> saldo do site.</small>
                </div>

                <div>
                    <label for="transferMode">Destino</label>
                    <select id="transferMode" name="mode">
                        <option value="own">Meu personagem</option>
                        <?php if ($transferAllowOther): ?>
                            <option value="other">Outro jogador pelo nome</option>
                        <?php endif; ?>
                    </select>
                </div>
            </div>

            <div id="transferOwnBox">
                <label for="transferChar">Escolha o personagem da sua conta</label>
                <select id="transferChar" name="char_id">
                    <?php foreach ($characters as $c): ?>
                        <?php
                        $charId = (int)($c['obj_Id'] ?? 0);
                        $charName = (string)($c['char_name'] ?? '');
                        $online = (int)($c['online'] ?? 0) === 1;
                        ?>
                        <option value="<?= $charId ?>" <?= ($transferRequireOffline && $online) ? 'disabled' : '' ?>>
                            <?= htmlspecialchars($charName) ?><?= $online ? ' - ONLINE' : ' - offline' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($transferAllowOther): ?>
                <div id="transferOtherBox" style="display:none;">
                    <label for="transferTargetChar">Nome do personagem destino</label>
                    <input id="transferTargetChar"
                           name="target_char"
                           type="text"
                           maxlength="35"
                           placeholder="Nome exato do personagem">
                </div>
            <?php endif; ?>

           <center> <button type="submit">Transferir para o jogo</button> </center>
			<br>
        </form>

        <script>
        (function(){
            const amount = document.getElementById('transferAmount');
            const cost = document.getElementById('transferCost');
            const mode = document.getElementById('transferMode');
            const ownBox = document.getElementById('transferOwnBox');
            const otherBox = document.getElementById('transferOtherBox');
            const rate = <?= json_encode($transferRate) ?>;

            function updateCost(){
                const q = Math.max(0, parseInt(amount.value || '0', 10));
                cost.textContent = (q * rate).toLocaleString('pt-BR');
            }

            function updateMode(){
                if (!otherBox) return;
                const isOther = mode.value === 'other';
                ownBox.style.display = isOther ? 'none' : '';
                otherBox.style.display = isOther ? '' : 'none';
            }

            amount.addEventListener('input', updateCost);
            mode.addEventListener('change', updateMode);
            updateCost();
            updateMode();
        })();
        </script>
    <?php endif; ?>
</div>
