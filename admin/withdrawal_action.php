<?php
require __DIR__ . '/../db.php';
$config = require __DIR__ . '/../config.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/withdrawal_lib.php';

adminWithdrawEnsureSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    adminWithdrawGoBack('fail');
}

if (!app_verify_csrf('admin_withdrawal_action')) {
    adminWithdrawGoBack('csrf');
}

$id = (int)($_POST['id'] ?? 0);
$action = (string)($_POST['action'] ?? '');
$note = trim((string)($_POST['note'] ?? ''));
$reference = trim((string)($_POST['reference'] ?? ''));
$ip = app_client_ip($config);

if ($id <= 0) {
    adminWithdrawGoBack('not_found');
}

function adminLoadPendingWithdrawal(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("
        SELECT *
        FROM site_balance_withdrawals
        WHERE id=?
          AND status IN ('pending','api_error')
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

if ($action === 'manual_paid') {
    try {
        $pdo->beginTransaction();

        $withdrawal = adminLoadPendingWithdrawal($pdo, $id);
        if (!$withdrawal) {
            throw new RuntimeException('not_found');
        }

        $stmt = $pdo->prepare("
            UPDATE site_balance_withdrawals
            SET status='paid',
                admin_note=?,
                processed_by=?,
                payout_provider='manual',
                payout_reference=?,
                updated_at=UNIX_TIMESTAMP(),
                paid_at=UNIX_TIMESTAMP()
            WHERE id=? AND status IN ('pending','api_error')
        ");
        $stmt->execute([$note, $adminUser, $reference, $id]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('not_found');
        }

        adminWithdrawLog(
            $pdo,
            $ip,
            (string)$withdrawal['account'],
            'withdrawal_paid',
            'Saque #' . $id . ' pago manualmente por ' . $adminUser . '. Ref: ' . $reference
        );

        adminWithdrawLog(
            $pdo,
            $ip,
            $adminUser,
            'admin_withdrawal_paid',
            'Marcou o saque #' . $id . ' como pago.'
        );

        $pdo->commit();
        adminWithdrawGoBack('manual_paid', 'paid');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        adminWithdrawGoBack($e->getMessage() === 'not_found' ? 'not_found' : 'fail');
    }
}

if ($action === 'reject') {
    try {
        $pdo->beginTransaction();

        $withdrawal = adminLoadPendingWithdrawal($pdo, $id);
        if (!$withdrawal) {
            throw new RuntimeException('not_found');
        }

        $account = (string)$withdrawal['account'];
        $amountBalance = (int)$withdrawal['amount_balance'];

        $stmt = $pdo->prepare("SELECT login FROM accounts WHERE login=? FOR UPDATE");
        $stmt->execute([$account]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            throw new RuntimeException('not_found');
        }

        $stmt = $pdo->prepare("UPDATE accounts SET balance = balance + ? WHERE login=?");
        $stmt->execute([$amountBalance, $account]);

        $stmt = $pdo->prepare("
            UPDATE site_balance_withdrawals
            SET status='rejected',
                admin_note=?,
                processed_by=?,
                payout_provider='manual',
                updated_at=UNIX_TIMESTAMP()
            WHERE id=? AND status IN ('pending','api_error')
        ");
        $stmt->execute([$note, $adminUser, $id]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('not_found');
        }

        adminWithdrawLog(
            $pdo,
            $ip,
            $account,
            'withdrawal_rejected',
            'Saque #' . $id . ' recusado por ' . $adminUser . '. Saldo devolvido: ' . $amountBalance
        );

        adminWithdrawLog(
            $pdo,
            $ip,
            $adminUser,
            'admin_withdrawal_rejected',
            'Recusou o saque #' . $id . ' e devolveu saldo.'
        );

        $pdo->commit();
        adminWithdrawGoBack('rejected', 'rejected');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        adminWithdrawGoBack($e->getMessage() === 'not_found' ? 'not_found' : 'fail');
    }
}

if ($action === 'api_pay') {
    $apiCfg = $config['balance_withdrawal']['payout_api'] ?? [];
    if (empty($apiCfg['enabled'])) {
        adminWithdrawGoBack('api_disabled');
    }

    if (trim((string)($apiCfg['endpoint'] ?? '')) === '' || trim((string)($apiCfg['access_token'] ?? '')) === '') {
        adminWithdrawGoBack('api_config');
    }

    $withdrawal = null;

    try {
        $pdo->beginTransaction();

        $withdrawal = adminLoadPendingWithdrawal($pdo, $id);
        if (!$withdrawal) {
            throw new RuntimeException('not_found');
        }

        $stmt = $pdo->prepare("
            UPDATE site_balance_withdrawals
            SET status='processing',
                admin_note='Payout API iniciado.',
                processed_by=?,
                payout_provider='api',
                updated_at=UNIX_TIMESTAMP()
            WHERE id=? AND status IN ('pending','api_error')
        ");
        $stmt->execute([$adminUser, $id]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('not_found');
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        adminWithdrawGoBack($e->getMessage() === 'not_found' ? 'not_found' : 'fail');
    }

    $result = adminWithdrawPayoutApi($config, $withdrawal, $adminUser);

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            SELECT *
            FROM site_balance_withdrawals
            WHERE id=? AND status='processing'
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->execute([$id]);
        $locked = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$locked) {
            throw new RuntimeException('not_found');
        }

        if (!empty($result['ok'])) {
            $stmt = $pdo->prepare("
                UPDATE site_balance_withdrawals
                SET status='paid',
                    admin_note='Pago via Payout API.',
                    processed_by=?,
                    payout_provider='api',
                    payout_reference=?,
                    payout_response=?,
                    updated_at=UNIX_TIMESTAMP(),
                    paid_at=UNIX_TIMESTAMP()
                WHERE id=? AND status='processing'
            ");
            $stmt->execute([
                $adminUser,
                (string)($result['reference'] ?? ''),
                substr((string)($result['raw'] ?? ''), 0, 60000),
                $id,
            ]);

            adminWithdrawLog(
                $pdo,
                $ip,
                (string)$locked['account'],
                'withdrawal_api_paid',
                'Saque #' . $id . ' pago via API por ' . $adminUser . '. Ref: ' . (string)($result['reference'] ?? '')
            );

            adminWithdrawLog(
                $pdo,
                $ip,
                $adminUser,
                'admin_withdrawal_api_paid',
                'Executou Payout API para saque #' . $id . '.'
            );

            $pdo->commit();
            adminWithdrawGoBack('api_paid', 'paid');
        }

        $message = (string)($result['message'] ?? 'Falha na Payout API.');
        $code = (string)($result['code'] ?? 'api_fail');

        $stmt = $pdo->prepare("
            UPDATE site_balance_withdrawals
            SET status='api_error',
                admin_note=?,
                processed_by=?,
                payout_provider='api',
                payout_response=?,
                updated_at=UNIX_TIMESTAMP()
            WHERE id=? AND status='processing'
        ");
        $stmt->execute([
            substr($message, 0, 255),
            $adminUser,
            substr((string)($result['raw'] ?? ''), 0, 60000),
            $id,
        ]);

        adminWithdrawLog(
            $pdo,
            $ip,
            (string)$locked['account'],
            'withdrawal_api_error',
            'Saque #' . $id . ' falhou na API: ' . $code
        );

        $pdo->commit();

        if (in_array($code, ['api_disabled', 'api_config'], true)) {
            adminWithdrawGoBack($code, 'api_error');
        }

        adminWithdrawGoBack('api_fail', 'api_error');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        adminWithdrawGoBack($e->getMessage() === 'not_found' ? 'not_found' : 'fail', 'api_error');
    }
}

adminWithdrawGoBack('fail');
