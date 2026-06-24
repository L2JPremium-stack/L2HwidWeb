<?php
$donateCfg = $config['donation'] ?? [];
$ticketPrice = (float)($donateCfg['ticket_price'] ?? 5.00);
$bonusMin = (float)($donateCfg['bonus_min_amount'] ?? 100.00);
$bonusPercent = (int)($donateCfg['bonus_percent'] ?? 5);
$coinName = (string)($donateCfg['coin_name'] ?? 'Coins');
$donationView = null;

if (!empty($_GET['donation'])) {
    $donationId = (int)$_GET['donation'];
    $donationStmt = $pdo->prepare("\n        SELECT * FROM site_donations\n        WHERE id=? AND account=?\n        LIMIT 1\n    ");
    $donationStmt->execute([$donationId, $user]);
    $donationView = $donationStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
?>

<div class="panel-card donation-card" id="donation-card">
    <h3>Doação do Servidor</h3>

    <?php if ($donationView && !empty($donationView['qr_code'])): ?>
        <p class="donation-muted">Pagamento Pix gerado. Escaneie o QR Code ou copie o código.</p>

        <div class="donation-qr-wrap">
            <img class="donation-qr" src="https://api.qrserver.com/v1/create-qr-code/?size=260x260&data=<?= urlencode($donationView['qr_code']) ?>" alt="QR Code Pix">
          <br1>
		
         <center> <p class="donation-muted" id="donationStatusText">Status: <?= htmlspecialchars($donationView['mp_status']) ?></p></center>

		
		</div>
        
        <div class="donation-summary">
            <span>Valor</span>
            <strong>R$ <?= number_format((float)$donationView['amount'], 2, ',', '.') ?></strong>
        </div>
        <div class="donation-summary">
            <span>Crédito após aprovação</span>
            <strong><?= number_format((int)$donationView['total_coins'], 0, ',', '.') ?> <?= htmlspecialchars($coinName) ?></strong>
        </div>

        <label for="pixCopy">Pix Copia e Cola</label>
        <textarea id="pixCopy" class="donation-copy" readonly><?= htmlspecialchars($donationView['qr_code']) ?></textarea>

        <button type="button" class="donation-copy-btn" onclick="navigator.clipboard.writeText(document.getElementById('pixCopy').value)">Copiar código Pix</button>
       
		<script>
        (function(){
            const donationId = <?= (int)$donationView['id'] ?>;
            const el = document.getElementById('donationStatusText');
            async function checkDonation(){
                try {
                    const r = await fetch('donate_check.php?id=' + donationId, {cache: 'no-store'});
                    const j = await r.json();
                    if (!j.ok) return;
                    el.textContent = j.credited
                        ? 'Pagamento aprovado! ' + j.coins + ' <?= htmlspecialchars($coinName) ?> creditados.'
                        : 'Status: ' + j.status;
                    if (!j.credited) setTimeout(checkDonation, 7000);
                } catch(e) { setTimeout(checkDonation, 10000); }
            }
            setTimeout(checkDonation, 5000);
        })();
        </script>
    <?php else: ?>
        <p class="donation-muted">Cada Tickts Donate custa <strong>R$ <?= number_format($ticketPrice, 2, ',', '.') ?></strong>.</p>
        <p class="donation-muted">Acima de R$ <?= number_format($bonusMin, 2, ',', '.') ?> ganha bônus de <?= $bonusPercent ?>%</p>

        <?php if (($_GET['donate_error'] ?? '') === 'cpf'): ?>
            <div class="msg error">CPF inválido.</div>
        <?php elseif (($_GET['donate_error'] ?? '') === 'tickets'): ?>
            <div class="msg error">Quantidade inválida.</div>
			<?php elseif (($_GET['donate_error'] ?? '') === 'email'): ?>
    <div class="msg error">E-mail inválido.</div>
            <?php elseif (($_GET['donate_error'] ?? '') === 'csrf'): ?>
    <div class="msg error">Sessão expirada. Atualize a página e tente novamente.</div>
        <?php endif; ?>

        <form class="donation-form" method="post" action="donate_create.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(app_csrf_token('donation_create')) ?>">
            <label for="donateTickets">Quantidade de Tickts</label>
            <input id="donateTickets" name="tickets" type="number" min="<?= (int)($donateCfg['min_tickets'] ?? 1) ?>" max="<?= (int)($donateCfg['max_tickets'] ?? 200) ?>" value="20" required>
            <label for="donateEmail">E-mail</label>
            <input id="donateEmail" name="email"type="email" maxlength="120" placeholder="seuemail@email.com" required>
            <label for="donateCpf">CPF</label>
            <input id="donateCpf" name="cpf" type="text" inputmode="numeric" maxlength="14" placeholder="000.000.000-00" required>

            <div class="donation-preview">
                <div><span>Total</span><strong id="donateAmount">R$ 100,00</strong></div>
                <div><span>Recebe</span><strong id="donateCoins">105 <?= htmlspecialchars($coinName) ?></strong></div>
            </div>

            <center><button type="submit">Gerar QR Code Pix</button> </center>
        <br>

	   </form>

        <script>
        (function(){
            const price = <?= json_encode($ticketPrice) ?>;
            const bonusMin = <?= json_encode($bonusMin) ?>;
            const bonusPercent = <?= json_encode($bonusPercent) ?>;
            const input = document.getElementById('donateTickets');
            const amountEl = document.getElementById('donateAmount');
            const coinsEl = document.getElementById('donateCoins');
            const cpf = document.getElementById('donateCpf');

            function brl(v){ return v.toLocaleString('pt-BR', {style:'currency', currency:'BRL'}); }
            function update(){
                const q = Math.max(0, parseInt(input.value || '0', 10));
                const amount = q * price;
                const coins = Math.floor(amount);
                const bonus = amount >= bonusMin ? Math.floor(coins * (bonusPercent / 100)) : 0;
                amountEl.textContent = brl(amount);
                coinsEl.textContent = (coins + bonus).toLocaleString('pt-BR') + ' <?= htmlspecialchars($coinName) ?>';
            }
            input.addEventListener('input', update);
            update();

            cpf.addEventListener('input', function(){
                let v = this.value.replace(/\D/g, '').slice(0, 11);
                v = v.replace(/(\d{3})(\d)/, '$1.$2');
                v = v.replace(/(\d{3})(\d)/, '$1.$2');
                v = v.replace(/(\d{3})(\d{1,2})$/, '$1-$2');
                this.value = v;
            });
        })();
        </script>
    <?php endif; ?>
</div>
