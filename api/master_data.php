<?php
require_once 'koneksi.php';

$action = $_GET['action'] ?? '';
$input  = json_decode(file_get_contents('php://input'), true) ?? $_POST;

// 1. AMBIL SEMUA MASTER DATA SAMPAH
if ($action === 'get_waste') {
    $items = [];
    $res = $conn->query("SELECT * FROM waste_items ORDER BY id DESC");
    while ($row = $res->fetch_assoc()) {
        $items[] = $row;
    }
    echo json_encode(["status" => "success", "data" => $items]);
    exit;
}

// 2. AMBIL SOAL KUIS
if ($action === 'get_quiz') {
    $level = isset($_GET['level']) ? (int)$_GET['level'] : 0;
    $questions = [];

    if ($level > 0) {
        $stmt = $conn->prepare("SELECT * FROM quiz_questions WHERE level = ? ORDER BY id ASC");
        $stmt->bind_param("i", $level);
        $stmt->execute();
        $res = $stmt->get_result();
    } else {
        $res = $conn->query("SELECT * FROM quiz_questions ORDER BY level ASC, id ASC");
    }

    while ($row = $res->fetch_assoc()) {
        $questions[] = $row;
    }
    echo json_encode(["status" => "success", "data" => $questions]);
    exit;
}

// 3. TAMBAH DATA SAMPAH BARU (Khusus Admin)
function handleWasteImageUpload($fallbackPath = '') {
    $cleanFallback = trim($fallbackPath);
    if (!isset($_FILES['image_file']) || ($_FILES['image_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return $cleanFallback;
    }

    if ($_FILES['image_file']['error'] !== UPLOAD_ERR_OK) {
        return ['error' => 'Gagal mengupload file gambar.'];
    }

    $tmpName = $_FILES['image_file']['tmp_name'];
    $origName = basename($_FILES['image_file']['name']);
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    if (!in_array($ext, $allowedExt, true)) {
        return ['error' => 'Format gambar harus JPG, JPEG, PNG, WEBP, atau GIF.'];
    }

    $uploadDir = realpath(__DIR__ . '/../asset');
    if ($uploadDir === false) {
        $uploadDir = __DIR__ . '/../asset';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }
    }

    $safeBase = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
    $fileName = 'waste_' . time() . '_' . bin2hex(random_bytes(3)) . '_' . $safeBase . '.' . $ext;
    $targetPath = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR . $fileName;

    if (!move_uploaded_file($tmpName, $targetPath)) {
        return ['error' => 'Gagal menyimpan gambar ke folder asset/.'];
    }

    return 'asset/' . $fileName;
}

// 3B. EDIT DATA SAMPAH (Khusus Admin)
if ($action === 'update_waste') {
    if (($_SESSION['role'] ?? '') !== 'admin') {
        echo json_encode(["status" => "error", "message" => "Akses ditolak: Hanya Admin."]);
        exit;
    }

    $id          = (int)($input['id'] ?? 0);
    $name        = trim($input['name'] ?? '');
    $material    = trim($input['material'] ?? '');
    $statusTitle = trim($input['status_title'] ?? '');
    $statusDesc  = trim($input['status_desc'] ?? '');
    $description = trim($input['description'] ?? '');
    $steps       = trim($input['steps'] ?? '');
    $rawImgUrl   = trim($input['image_url'] ?? '');

    if ($id <= 0) {
        echo json_encode(["status" => "error", "message" => "ID data sampah tidak valid."]);
        exit;
    }

    $uploaded = handleWasteImageUpload($rawImgUrl);
    if (is_array($uploaded) && isset($uploaded['error'])) {
        echo json_encode(["status" => "error", "message" => $uploaded['error']]);
        exit;
    }
    $imageUrl = is_string($uploaded) ? $uploaded : $rawImgUrl;

    $stmt = $conn->prepare("UPDATE waste_items SET name = ?, material = ?, status_title = ?, status_desc = ?, description = ?, steps = ?, image_url = ? WHERE id = ?");
    $stmt->bind_param("sssssssi", $name, $material, $statusTitle, $statusDesc, $description, $steps, $imageUrl, $id);
    $stmt->execute();

    echo json_encode(["status" => "success", "message" => "Data sampah berhasil diperbarui."]);
    exit;
}

// 4. HAPUS DATA SAMPAH (Khusus Admin)
if ($action === 'delete_waste') {
    if (($_SESSION['role'] ?? '') !== 'admin') {
        echo json_encode(["status" => "error", "message" => "Akses ditolak: Hanya Admin."]);
        exit;
    }

    $id = (int)($input['id'] ?? 0);
    $stmt = $conn->prepare("DELETE FROM waste_items WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();

    echo json_encode(["status" => "success", "message" => "Data sampah dihapus."]);
    exit;
}

// 5. TAMBAH SOAL KUIS BARU (Khusus Admin)
if ($action === 'add_quiz') {
    if (($_SESSION['role'] ?? '') !== 'admin') {
        echo json_encode(["status" => "error", "message" => "Akses ditolak: Hanya Admin."]);
        exit;
    }

    $level    = (int)($input['level'] ?? 1);
    $question = trim($input['question'] ?? '');
    $imageUrl = trim($input['image_url'] ?? '');
    $optA     = trim($input['option_a'] ?? '');
    $optB     = trim($input['option_b'] ?? '');
    $optC     = trim($input['option_c'] ?? '');
    $optD     = trim($input['option_d'] ?? '');
    $correct  = strtoupper(trim($input['correct_answer'] ?? 'A'));

    $stmt = $conn->prepare("INSERT INTO quiz_questions (level, question, image_url, option_a, option_b, option_c, option_d, correct_answer) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("isssssss", $level, $question, $imageUrl, $optA, $optB, $optC, $optD, $correct);
    $stmt->execute();

    echo json_encode(["status" => "success", "message" => "Soal kuis ditambahkan."]);
    exit;
}

// 6. HAPUS SOAL KUIS (Khusus Admin)
if ($action === 'delete_quiz') {
    if (($_SESSION['role'] ?? '') !== 'admin') {
        echo json_encode(["status" => "error", "message" => "Akses ditolak: Hanya Admin."]);
        exit;
    }

    $id = (int)($input['id'] ?? 0);
    $stmt = $conn->prepare("DELETE FROM quiz_questions WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();

    echo json_encode(["status" => "success", "message" => "Soal kuis dihapus."]);
    exit;
}

echo json_encode(["status" => "error", "message" => "Aksi tidak dikenali."]);
?>