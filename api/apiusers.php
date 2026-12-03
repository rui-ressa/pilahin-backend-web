<?php
header('Content-Type: application/json');
require_once __DIR__ . '/koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$db = $conn ?? ($koneksi ?? null);
if (!$db) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Koneksi database tidak ditemukan']);
    exit;
}

$currentUserId = intval($_SESSION['user_id'] ?? 0);
$currentRole   = $_SESSION['role'] ?? 'user';

if ($currentUserId <= 0 || $currentRole !== 'admin') {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Akses khusus admin']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? ($_POST['action'] ?? 'list');

if ($method === 'GET' && $action === 'list') {
    $search = trim($_GET['search'] ?? '');

    if ($search !== '') {
        $like = '%' . $search . '%';
        $stmt = $db->prepare("SELECT id, nama, email, role, created_at FROM users WHERE nama LIKE ? OR email LIKE ? ORDER BY id DESC");
        $stmt->bind_param("ss", $like, $like);
    } else {
        $stmt = $db->prepare("SELECT id, nama, email, role, created_at FROM users ORDER BY id DESC");
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $users = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $users[] = $row;
        }
    }

    echo json_encode(['status' => 'success', 'data' => $users]);
    exit;
}

if ($method === 'POST' && $action === 'role') {
    $targetId = intval($_POST['id'] ?? 0);
    $newRole  = trim($_POST['role'] ?? '');

    if ($targetId <= 0 || !in_array($newRole, ['user', 'admin'], true)) {
        echo json_encode(['status' => 'error', 'message' => 'Data role atau ID tidak valid']);
        exit;
    }

    if ($targetId === $currentUserId && $newRole !== 'admin') {
        echo json_encode(['status' => 'error', 'message' => 'Tidak bisa menurunkan role akun admin sendiri']);
        exit;
    }

    $stmt = $db->prepare("UPDATE users SET role = ? WHERE id = ?");
    $stmt->bind_param("si", $newRole, $targetId);
    echo json_encode(['status' => $stmt->execute() ? 'success' : 'error']);
    exit;
}

if ($method === 'POST' && $action === 'delete') {
    $targetId = intval($_POST['id'] ?? 0);

    if ($targetId <= 0 || $targetId === $currentUserId) {
        echo json_encode(['status' => 'error', 'message' => 'Tidak bisa menghapus user ini']);
        exit;
    }

    $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
    $stmt->bind_param("i", $targetId);
    echo json_encode(['status' => $stmt->execute() ? 'success' : 'error']);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Aksi tidak dikenal']);