<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require 'db.php';

if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['ok' => false]);
    exit;
}

$id = (int)($_GET['id'] ?? 0);
$user = (string)$_SESSION['user'];

$stmt = $pdo->prepare("\n    SELECT id, mp_status, credited, total_coins\n    FROM site_donations\n    WHERE id=? AND account=?\n");
$stmt->execute([$id, $user]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    http_response_code(404);
    echo json_encode(['ok' => false]);
    exit;
}

echo json_encode([
    'ok' => true,
    'status' => $row['mp_status'],
    'credited' => (bool)$row['credited'],
    'coins' => (int)$row['total_coins'],
]);
