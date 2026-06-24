<?php
/**
 * avatar_upload.php — Upload/troca de foto de perfil do usuário
 */
$config = require 'config.php';
require 'db.php';
session_start();

header('Content-Type: application/json; charset=utf-8');

// Somente logados
if (!isset($_SESSION['user'])) {
    echo json_encode(['success' => false, 'error' => 'Acesso negado.']);
    exit;
}

// Somente POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Método inválido.']);
    exit;
}

// Verificar se há arquivo
if (empty($_FILES['avatar']) || $_FILES['avatar']['error'] === UPLOAD_ERR_NO_FILE) {
    echo json_encode(['success' => false, 'error' => 'Nenhum arquivo enviado.']);
    exit;
}

$user = $_SESSION['user'];
$file = $_FILES['avatar'];

// Erro de upload
if ($file['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'error' => 'Erro no upload (#' . $file['error'] . ').']);
    exit;
}

// Tamanho máximo: 4 MB
$maxBytes = 4 * 1024 * 1024;
if ($file['size'] > $maxBytes) {
    echo json_encode(['success' => false, 'error' => 'Arquivo muito grande. Máximo: 4 MB.']);
    exit;
}

// Validar tipo MIME real (não depender do navegador)
$allowedMime = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
$realMime = function_exists('mime_content_type') ? mime_content_type($file['tmp_name']) : $file['type'];

if (!in_array($realMime, $allowedMime, true)) {
    echo json_encode(['success' => false, 'error' => 'Tipo de arquivo inválido. Use JPG, PNG, WEBP ou GIF.']);
    exit;
}

// Destino
$avatarDir = __DIR__ . '/assets/img/avatars/';
if (!is_dir($avatarDir)) {
    if (!mkdir($avatarDir, 0755, true)) {
        echo json_encode(['success' => false, 'error' => 'Erro ao criar diretório de avatares.']);
        exit;
    }
}

// Nome do arquivo baseado no hash do login (sem expor o nome real)
$filename = hash('sha256', strtolower($user)) . '.jpg';
$destPath = $avatarDir . $filename;

// Processar imagem com GD (redimensiona, centraliza em 256x256, salva como JPEG)
if (function_exists('imagecreatefromstring')) {
    $raw = file_get_contents($file['tmp_name']);
    $src = @imagecreatefromstring($raw);

    if ($src === false) {
        echo json_encode(['success' => false, 'error' => 'Arquivo de imagem inválido ou corrompido.']);
        exit;
    }

    $srcW = imagesx($src);
    $srcH = imagesy($src);

    // Crop quadrado centralizado
    $side  = min($srcW, $srcH);
    $cropX = (int)(($srcW - $side) / 2);
    $cropY = (int)(($srcH - $side) / 2);

    $out = imagecreatetruecolor(256, 256);

    // Fundo preto para transparências (PNG com alpha)
    $black = imagecolorallocate($out, 10, 8, 6);
    imagefill($out, 0, 0, $black);

    imagecopyresampled($out, $src, 0, 0, $cropX, $cropY, 256, 256, $side, $side);
    imagedestroy($src);

    if (!imagejpeg($out, $destPath, 88)) {
        imagedestroy($out);
        echo json_encode(['success' => false, 'error' => 'Não foi possível salvar a imagem.']);
        exit;
    }

    imagedestroy($out);
} else {
    // Fallback sem GD — apenas move o arquivo
    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        echo json_encode(['success' => false, 'error' => 'Não foi possível salvar o arquivo.']);
        exit;
    }
}

// URL pública com cache-busting
$avatarUrl = 'assets/img/avatars/' . $filename . '?v=' . time();

echo json_encode(['success' => true, 'url' => $avatarUrl]);
