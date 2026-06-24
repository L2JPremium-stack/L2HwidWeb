<?php
function cmCfg(array $config): array {
    return $config['character_market'] ?? [];
}

function cmEnabled(array $config): bool {
    $cfg = cmCfg($config);
    return !empty($cfg['enabled']);
}

function cmToken(array $config): string {
    $cfg = cmCfg($config);
    $don = $config['donation'] ?? [];
    return (string)($cfg['mercadopago_access_token'] ?: ($don['mercadopago_access_token'] ?? ''));
}

function cmWebhookUrl(array $config): string {
    $cfg = cmCfg($config);
    $don = $config['donation'] ?? [];
    return (string)($cfg['webhook_url'] ?: ($don['webhook_url'] ?? ''));
}

function cmEscrowAccount(array $config, int $saleId): string {
    $cfg = cmCfg($config);
    $prefix = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)($cfg['escrow_account_prefix'] ?? '__market_sale__'));
    return $prefix . $saleId;
}

function cmOnlyDigits(string $value): string {
    return preg_replace('/\D+/', '', $value) ?? '';
}

function cmValidCpf(string $cpf): bool {
    $cpf = cmOnlyDigits($cpf);
    if (strlen($cpf) !== 11) return false;
    if (preg_match('/^(\d)\1{10}$/', $cpf)) return false;

    for ($t = 9; $t < 11; $t++) {
        $sum = 0;
        for ($i = 0; $i < $t; $i++) {
            $sum += (int)$cpf[$i] * (($t + 1) - $i);
        }
        $digit = ((10 * $sum) % 11) % 10;
        if ((int)$cpf[$t] !== $digit) return false;
    }
    return true;
}

function cmBack(string $code): void {
    header('Location: panel.php?market_error=' . urlencode($code) . '#character-market-card');
    exit;
}

function cmSuccess(string $code = '1'): void {
    header('Location: panel.php?market_success=' . urlencode($code) . '#character-market-card');
    exit;
}

function cmMpRequest(string $method, string $url, array $payload, string $token, string $idempotencyKey): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
            'X-Idempotency-Key: ' . $idempotencyKey,
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_TIMEOUT => 12,
    ]);

    $body = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno) throw new RuntimeException('mp_curl: ' . $error);

    $json = json_decode((string)$body, true);
    if ($code < 200 || $code >= 300) {
        $msg = is_array($json) ? ($json['message'] ?? $json['error'] ?? $body) : $body;
        throw new RuntimeException('Mercado Pago HTTP ' . $code . ': ' . $msg);
    }

    return is_array($json) ? $json : [];
}

function cmGetPayment(string $paymentId, string $token): array {
    if ($paymentId === '' || $token === '') return [];

    $ch = curl_init('https://api.mercadopago.com/v1/payments/' . urlencode($paymentId));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
        CURLOPT_TIMEOUT => 15,
    ]);

    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $json = json_decode((string)$body, true);
    if ($code < 200 || $code >= 300 || !is_array($json)) return [];
    return $json;
}

function cmAudit(PDO $pdo, int $saleId, string $actor, string $action, string $details = '', string $ip = '-'): void {
    $stmt = $pdo->prepare("INSERT INTO site_character_market_audit (sale_id, actor_account, action, details, ip, created_at) VALUES (?, ?, ?, ?, ?, UNIX_TIMESTAMP())");
    $stmt->execute([$saleId, $actor, $action, $details, $ip]);
}

function cmColumnExists(PDO $pdo, string $table, string $column): bool {
    $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
    $stmt->execute([$column]);
    return (bool)$stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Finaliza uma venda aprovada com segurança e idempotência.
 * - Se status já for sold, não faz nada.
 * - Se mp_status já estiver approved, tenta finalizar mesmo assim.
 * - Se o personagem já estiver na conta do comprador mas a venda ficou pending, corrige status.
 * - Usa seller_credited quando a coluna existir para evitar crédito duplicado.
 */
function cmFinalizeApprovedSale(PDO $pdo, array $sale, string $ip = '-'): array {
    $saleId = (int)($sale['id'] ?? 0);
    if ($saleId <= 0) return ['ok' => false, 'message' => 'invalid_sale'];

    $sellerCreditedColumn = cmColumnExists($pdo, 'site_character_market', 'seller_credited');

    $stmt = $pdo->prepare("SELECT * FROM site_character_market WHERE id=? FOR UPDATE");
    $stmt->execute([$saleId]);
    $locked = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$locked) return ['ok' => false, 'message' => 'sale_not_found'];

    if ((string)$locked['status'] === 'sold') {
        return ['ok' => true, 'message' => 'already_sold'];
    }

    if ((string)$locked['status'] !== 'pending_payment') {
        return ['ok' => false, 'message' => 'not_pending'];
    }

    $buyer = (string)($locked['buyer_account'] ?? '');
    $seller = (string)($locked['seller_account'] ?? '');
    $charId = (int)($locked['char_id'] ?? 0);
    $escrow = (string)($locked['escrow_account'] ?? '');
    $sellerCredit = (int)($locked['seller_credit'] ?? 0);
    $charName = (string)($locked['char_name'] ?? '');

    if ($buyer === '' || $seller === '' || $charId <= 0 || $escrow === '') {
        return ['ok' => false, 'message' => 'bad_sale_data'];
    }

    $stmt = $pdo->prepare("SELECT obj_Id, account_name, online FROM characters WHERE obj_Id=? LIMIT 1 FOR UPDATE");
    $stmt->execute([$charId]);
    $char = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$char) return ['ok' => false, 'message' => 'char_missing'];

    $charAccount = (string)$char['account_name'];

    if ($charAccount === $escrow) {
        $stmt = $pdo->prepare("UPDATE characters SET account_name=? WHERE obj_Id=? AND account_name=?");
        $stmt->execute([$buyer, $charId, $escrow]);
        if ($stmt->rowCount() !== 1) {
            return ['ok' => false, 'message' => 'transfer_failed'];
        }
    } elseif ($charAccount === $buyer) {
        // Já foi transferido em tentativa anterior. Continua para corrigir status/log.
    } else {
        return ['ok' => false, 'message' => 'char_not_in_escrow'];
    }

    $shouldCreditSeller = true;
    if ($sellerCreditedColumn) {
        $shouldCreditSeller = ((int)($locked['seller_credited'] ?? 0) === 0);
    }

    if ($shouldCreditSeller && $sellerCredit > 0) {
        $stmt = $pdo->prepare("UPDATE accounts SET balance = balance + ? WHERE login=?");
        $stmt->execute([$sellerCredit, $seller]);

        if ($sellerCreditedColumn) {
            $pdo->prepare("UPDATE site_character_market SET seller_credited=1 WHERE id=?")->execute([$saleId]);
        }

        cmAudit($pdo, $saleId, $seller, 'seller_credit', 'Saldo creditado ao vendedor: ' . $sellerCredit, $ip);
        $pdo->prepare("INSERT INTO site_log (ip, account, action, details, time) VALUES (?, ?, 'character_sold', ?, UNIX_TIMESTAMP())")
            ->execute([$ip, $seller, 'Venda aprovada. Personagem vendido: ' . $charName . '. Saldo recebido: ' . $sellerCredit]);
    }

    $pdo->prepare("UPDATE site_character_market SET status='sold', mp_status='approved', sold_at=COALESCE(sold_at, UNIX_TIMESTAMP()), updated_at=UNIX_TIMESTAMP() WHERE id=?")
        ->execute([$saleId]);

    cmAudit($pdo, $saleId, $buyer, 'sold', 'Pagamento aprovado. Personagem transferido para o comprador.', $ip);
    $pdo->prepare("INSERT INTO site_log (ip, account, action, details, time) VALUES (?, ?, 'character_purchased', ?, UNIX_TIMESTAMP())")
        ->execute([$ip, $buyer, 'Compra aprovada. Personagem recebido: ' . $charName]);

    return ['ok' => true, 'message' => 'sold'];
}
