<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!isset($_SESSION['user'])) {
    header('Location: ../login.php');
    exit;
}

$adminUser = (string)$_SESSION['user'];
$adminStmt = $pdo->prepare("
    SELECT login, access_level
    FROM accounts
    WHERE login=?
    LIMIT 1
");
$adminStmt->execute([$adminUser]);
$adminAccount = $adminStmt->fetch(PDO::FETCH_ASSOC);

$allowedLevels = $config['admin']['allowed_access_levels'] ?? [1, 2];
if (!is_array($allowedLevels)) {
    $allowedLevels = [1, 2];
}

$allowedLevels = array_map('intval', $allowedLevels);
$adminAccessLevel = (int)($adminAccount['access_level'] ?? 0);

if (!$adminAccount || !in_array($adminAccessLevel, $allowedLevels, true)) {
    http_response_code(403);
    exit('Acesso restrito ao Admin/GM.');
}
