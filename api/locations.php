<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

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

$input  = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $_GET['action'] ?? ($_POST['action'] ?? ($input['action'] ?? 'get'));

// Ambil daftar lokasi Bank Sampah / TPS (untuk Web & Flutter)
if ($action === 'get') {
    $rows = [];
    $res = $db->query("SELECT id, name, type, address, latitude, longitude, operating_hours, created_at FROM waste_locations ORDER BY id DESC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $row['id'] = (int)$row['id'];
            $row['latitude'] = (float)$row['latitude'];
            $row['longitude'] = (float)$row['longitude'];
            $rows[] = $row;
        }
    }

    echo json_encode(['status' => 'success', 'data' => $rows]);
    exit;
}

// Tambah & hapus khusus admin
$role = $_SESSION['role'] ?? 'user';
if ($role !== 'admin') {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Akses khusus admin']);
    exit;
}

if ($action === 'add') {
    $name    = trim($_POST['name'] ?? ($input['name'] ?? ''));
    $type    = trim($_POST['type'] ?? ($input['type'] ?? 'Bank Sampah'));
    $address = trim($_POST['address'] ?? ($input['address'] ?? ''));
    $latRaw  = $_POST['latitude'] ?? ($input['latitude'] ?? null);
    $lngRaw  = $_POST['longitude'] ?? ($input['longitude'] ?? null);
    $hours   = trim($_POST['operating_hours'] ?? ($input['operating_hours'] ?? '08.00 - 16.00 WIB'));

    if ($name === '' || $address === '' || !is_numeric($latRaw) || !is_numeric($lngRaw)) {
        echo json_encode(['status' => 'error', 'message' => 'Nama, alamat, latitude, dan longitude wajib diisi']);
        exit;
    }

    $latitude  = (float)$latRaw;
    $longitude = (float)$lngRaw;

    $stmt = $db->prepare("INSERT INTO waste_locations (name, type, address, latitude, longitude, operating_hours) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sssdds", $name, $type, $address, $latitude, $longitude, $hours);

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'id' => (int)$stmt->insert_id, 'message' => 'Lokasi berhasil ditambahkan']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan lokasi']);
    }
    exit;
}

if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? ($_GET['id'] ?? ($input['id'] ?? 0)));
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'ID lokasi tidak valid']);
        exit;
    }

    $stmt = $db->prepare("DELETE FROM waste_locations WHERE id = ?");
    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Lokasi berhasil dihapus']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus lokasi']);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Aksi tidak dikenal']);