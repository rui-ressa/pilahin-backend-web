<?php
header('Content-Type: application/json');
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/fcm_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$db = $conn ?? ($koneksi ?? null);
if (!$db) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Koneksi database tidak ditemukan']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? ($_POST['action'] ?? 'get');

if ($method === 'GET' && $action === 'get') {
    $userId = intval($_SESSION['user_id'] ?? 0);

    if ($userId <= 0) {
        echo json_encode(['status' => 'success', 'data' => []]);
        exit;
    }

    $stmt = $db->prepare("
        SELECT n.id, n.title, n.message, n.type, n.created_at
        FROM notifications n
        INNER JOIN users u ON u.id = ?
        WHERE n.created_at >= u.created_at
        ORDER BY n.id DESC
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $items = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $items[] = $row;
        }
    }

    echo json_encode(['status' => 'success', 'data' => $items]);
    exit;
}

$role = $_SESSION['role'] ?? 'user';
if ($role !== 'admin') {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Akses khusus admin']);
    exit;
}

if ($action === 'add') {
    $title = trim($_POST['title'] ?? '');
    $message = trim($_POST['message'] ?? '');
    $type = trim($_POST['type'] ?? 'info');

    if ($title === '' || $message === '') {
        echo json_encode(['status' => 'error', 'message' => 'Judul dan isi notifikasi wajib diisi']);
        exit;
    }

    $stmt = $db->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $title, $message, $type);
    if ($stmt->execute()) {
        $insertId = $stmt->insert_id;
        $pushResult = sendPushNotificationToAllUsers($title, $message, $type);
        echo json_encode([
            'status' => 'success',
            'id' => $insertId,
            'push_sent' => $pushResult['success'] ?? false,
            'push_message' => $pushResult['message'] ?? '',
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan notifikasi']);
    }
    exit;
}

if ($action === 'delete') {
    $id = intval($_POST['id'] ?? ($_GET['id'] ?? 0));
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'ID tidak valid']);
        exit;
    }

    $stmt = $db->prepare("DELETE FROM notifications WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus notifikasi']);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Aksi tidak dikenal']);