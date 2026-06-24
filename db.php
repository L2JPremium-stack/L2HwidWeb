<?php
$config = require __DIR__ . '/config.php';
require_once __DIR__ . '/includes/request.php';

try {
    $pdo = new PDO(
        'mysql:host='.$config['db']['host'].';dbname='.$config['db']['name'].';charset=utf8mb4',
        $config['db']['user'],
        $config['db']['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (Exception $e) {
   $erroConexao = $e->getMessage();
    require __DIR__ . '/erro_conexao.php';
    exit;
}
