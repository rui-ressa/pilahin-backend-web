<?php
require_once 'koneksi.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["status" => "error", "message" => "Unauthorized"]);
    exit;
}

$uid    = (int)$_SESSION['user_id'];
$action =$_GET['action'] ?? '';
$input  = json_decode(file_get_contents('php://input'), true) ?? $_POST;

function saveFavoritePhoto(?array $file, int $uid): ?string {
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }

    $tmpName =$file['tmp_name'] ?? '';
    if (!is_uploaded_file($tmpName)) {
        return null;
    }

    $ext = strtolower(pathinfo($file['name'] ?? 'jpg', PATHINFO_EXTENSION));$allowed = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowed, true)) {$ext = 'jpg';
    }

    $uploadDir = __DIR__ . '/../uploads/favorites';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $fileName = 'fav_' . $uid . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $targetPath = $uploadDir . '/' .$fileName;

    if (!move_uploaded_file($tmpName,$targetPath)) {
        return null;
    }

    return 'uploads/favorites/' . $fileName;
}

function deleteFavoritePhotoFile(?string $relativePath): void {
    if (!$relativePath) return;
    $clean = ltrim($relativePath, '/');
    if (strpos($clean, 'uploads/favorites/') !== 0) return;

    $fullPath = realpath(__DIR__ . '/../' . $clean);$baseDir  = realpath(__DIR__ . '/../uploads/favorites');
    if ($fullPath && $baseDir && strpos($fullPath, $baseDir) === 0 && is_file($fullPath)) {
        @unlink($fullPath);
    }
}

// 1. AMBIL SEMUA DATA USER (History, Favorite, Statistik, Progres Kuis)
if ($action === 'get_all') {$hist = [];
    $qHist =$conn->prepare("SELECT keyword FROM search_history WHERE user_id = ? ORDER BY searched_at DESC LIMIT 10");
    $qHist->bind_param("i", $uid);$qHist->execute();
    $resHist =$qHist->get_result();
    while ($row =$resHist->fetch_assoc()) {
        $hist[] =$row['keyword'];
    }

    // Daftar favorit beserta foto hasil scan live jika ada
    $favs = [];
    $qFav =$conn->prepare("SELECT waste_name, image_url FROM favorites WHERE user_id = ? ORDER BY created_at DESC");
    $qFav->bind_param("i", $uid);$qFav->execute();
    $resFav =$qFav->get_result();
    while ($row = $resFav->fetch_assoc()) {$favs[] = [
            "waste_name" => $row['waste_name'],
            "image_url"  => $row['image_url'] ?? ''
        ];
    }

    $sortingLogs = [];
    $qLogs =$conn->prepare("SELECT waste_name, action_type, created_at FROM sorting_logs WHERE user_id = ? ORDER BY id DESC LIMIT 50");
    $qLogs->bind_param("i", $uid);$qLogs->execute();
    $resLogs =$qLogs->get_result();
    while ($row =$resLogs->fetch_assoc()) {
        $sortingLogs[] =$row;
    }

    $stats = [
        "total_pilah" => 0,
        "daur_ulang" => 0,
        "pemanfaatan_kembali" => 0,
        "peningkatan_nilai" => 0,
        "pengomposan" => 0
    ];
    $qStat =$conn->prepare("SELECT action_type, COUNT(*) as jml FROM sorting_logs WHERE user_id = ? GROUP BY action_type");
    $qStat->bind_param("i", $uid);$qStat->execute();
    $resStat =$qStat->get_result();
    while ($row =$resStat->fetch_assoc()) {
        $tipe = strtolower($row['action_type']);
        $jml  = (int)$row['jml'];
        $stats['total_pilah'] +=$jml;
        if (strpos($tipe, 'daur') !== false) $stats['daur_ulang'] +=$jml;
        elseif (strpos($tipe, 'manfaat') !== false || strpos($tipe, 'reuse') !== false) $stats['pemanfaatan_kembali'] +=$jml;
        elseif (strpos($tipe, 'nilai') !== false || strpos($tipe, 'upcycle') !== false) $stats['peningkatan_nilai'] +=$jml;
        elseif (strpos($tipe, 'kompos') !== false) $stats['pengomposan'] +=$jml;
    }

    $qProg =$conn->prepare("SELECT unlocked_level, high_score FROM quiz_progress WHERE user_id = ?");
    $qProg->bind_param("i", $uid);$qProg->execute();
    $prog =$qProg->get_result()->fetch_assoc() ?? ["unlocked_level" => 1, "high_score" => 0];

    echo json_encode([
        "status" => "success",
        "history" => $hist,
        "favorites" => $favs,
        "sorting_logs" => $sortingLogs,
        "stats" => $stats,
        "quiz" => [
            "unlocked_level" => (int)$prog['unlocked_level'],
            "high_score" => (int)$prog['high_score']
        ]
    ]);
    exit;
}

// 2. SIMPAN RIWAYAT PENCARIAN
if ($action === 'add_history') {
    $keyword = trim($input['keyword'] ?? '');
    if ($keyword !== '') {
        $del =$conn->prepare("DELETE FROM search_history WHERE user_id = ? AND keyword = ?");
        $del->bind_param("is", $uid, $keyword);$del->execute();

        $ins =$conn->prepare("INSERT INTO search_history (user_id, keyword) VALUES (?, ?)");
        $ins->bind_param("is", $uid, $keyword);$ins->execute();
    }
    echo json_encode(["status" => "success"]);
    exit;
}

// 3. HAPUS RIWAYAT PENCARIAN
if ($action === 'delete_history') {
    $keyword = trim($input['keyword'] ?? '');
    if ($keyword === 'ALL') {
        $del =$conn->prepare("DELETE FROM search_history WHERE user_id = ?");
        $del->bind_param("i", $uid);
    } else {
        $del =$conn->prepare("DELETE FROM search_history WHERE user_id = ? AND keyword = ?");
        $del->bind_param("is", $uid,$keyword);
    }
    $del->execute();
    echo json_encode(["status" => "success"]);
    exit;
}

// 4. TOGGLE FAVORIT + SIMPAN FOTO SCAN LIVE
if ($action === 'toggle_favorite') {$waste = trim($input['waste_name'] ?? $_POST['waste_name'] ?? '');
    if ($waste === '') {
        echo json_encode(["status" => "error", "message" => "Nama sampah kosong"]);
        exit;
    }

    $cek =$conn->prepare("SELECT id, image_url FROM favorites WHERE user_id = ? AND waste_name = ?");
    $cek->bind_param("is", $uid, $waste);$cek->execute();
    $resCek =$cek->get_result();

    if ($existing =$resCek->fetch_assoc()) {
        $del =$conn->prepare("DELETE FROM favorites WHERE id = ? AND user_id = ?");
        $del->bind_param("ii", $existing['id'], $uid);$del->execute();
        deleteFavoritePhotoFile($existing['image_url'] ?? null);

        echo json_encode([
            "status" => "success",
            "favorited" => false,
            "image_url" => ""
        ]);
    } else {
        $uploadedFile = $_FILES['foto'] ?? $_FILES['image'] ?? null;
        $savedPath = saveFavoritePhoto($uploadedFile,$uid);

        $ins =$conn->prepare("INSERT INTO favorites (user_id, waste_name, image_url) VALUES (?, ?, ?)");
        $ins->bind_param("iss", $uid,$waste, $savedPath);$ins->execute();

        echo json_encode([
            "status" => "success",
            "favorited" => true,
            "image_url" => $savedPath ?? ""
        ]);
    }
    exit;
}

// 5. CATAT LOG PEMILAHAN SAMPAH
if ($action === 'add_sorting') {
    $waste  = trim($input['waste_name'] ?? '');
    $actionType = trim($input['action_type'] ?? 'Daur Ulang');

    if ($waste !== '') {
        $ins =$conn->prepare("INSERT INTO sorting_logs (user_id, waste_name, action_type) VALUES (?, ?, ?)");
        $ins->bind_param("iss", $uid,$waste, $actionType);$ins->execute();
    }
    echo json_encode(["status" => "success"]);
    exit;
}

// 6. SIMPAN SKOR & UNLOCK LEVEL KUIS
if ($action === 'save_quiz') {
    $level = (int)($input['level'] ?? 1);
    $score = (int)($input['score'] ?? 0);
    $nextLevel = ($score >= 60) ? $level + 1 :$level;

    $stmt =$conn->prepare("
        INSERT INTO quiz_progress (user_id, unlocked_level, high_score)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE
            unlocked_level = GREATEST(unlocked_level, VALUES(unlocked_level)),
            high_score = GREATEST(high_score, VALUES(high_score))
    ");
    $stmt->bind_param("iii", $uid,$nextLevel, $score);$stmt->execute();

    echo json_encode(["status" => "success"]);
    exit;
}

echo json_encode(["status" => "error", "message" => "Aksi tidak dikenali"]);
?>