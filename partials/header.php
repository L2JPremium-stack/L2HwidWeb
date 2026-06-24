<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$config = $config ?? (file_exists(__DIR__ . '/../config.php') ? require __DIR__ . '/../config.php' : ['site'=>['name'=>'Site']]);

if (!isset($pdo) || !$pdo instanceof PDO) {
    http_response_code(404);
    exit;
}

$isLogged = isset($_SESSION['user']);
$currentUser = $isLogged ? $_SESSION['user'] : null;

$title = $title ?? $config['site']['name'];

/* =========================
   INFO DA CONTA
========================= */
$stmt = $pdo->prepare("
    SELECT access_level, lastactive, last_ip, failed_logins, balance
    FROM accounts
    WHERE login=?
");
$stmt->execute([$currentUser]);

 $acc = $stmt->fetch(PDO::FETCH_ASSOC) ?: [
    'access_level' => 0,
    'lastactive' => null,
    'last_ip' => '-',
    'failed_logins' => 0,
	'balance' => 0
];
?>
<header>

 

    <nav>
        <a href="index.php">Começar</a>

        <?php if ($isLogged): ?>
 
			<a href="news.php">Notícias</a>
        <?php else: ?>
			<a href="news.php">Notícias</a>
            <a href="register.php">Registrar</a>
            <a href="login.php">Conecte-se</a>

        <?php endif; ?>
    </nav>

    <div class="header-right">
        <?php if ($isLogged): ?>
			<div class="nav-badge">
               💰 Saldo: <strong><?= number_format((int)($acc['balance'] ?? 0), 0, ',', '.') ?></strong>
            </div>
			
 
			<a href="panel.php" class="ucp-button-header">Painel User</a>
			 
        <?php endif; ?>
        
    </div>
</header>
