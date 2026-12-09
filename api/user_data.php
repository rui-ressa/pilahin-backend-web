<?php
require_once 'koneksi.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["status" => "error", "message" => "Unauthorized"]);
    exit;
}

$uid    = (int)$_SESSION['user_id'];
$action = $_GET['action'] ?? '';
$input  = json_decode(file_get_contents('php://input'), true) ?? $_POST;

// 1. AMBIL SEMUA DATA USER (History, Favorite, Statistik, Progres Kuis)
if ($action === 'get_all') {
    // Riwayat pencarian (10 terbaru)
    $hist = [];
    $qHist = $conn->prepare("SELECT keyword FROM search_history WHERE user_id = ? ORDER BY searched_at DESC LIMIT 10");
    $qHist->bind_param("i", $uid);
    $qHist->execute();
    $resHist = $qHist->get_result();
    while ($row = $resHist->fetch_assoc()) {
        $hist[] = $row['keyword'];
    }

    // Daftar favorit
    $favs = [];
    $qFav = $conn->prepare("SELECT waste_name FROM favorites WHERE user_id = ? ORDER BY created_at DESC");
    $qFav->bind_param("i", $uid);
    $qFav->execute();
    $resFav = $qFav->get_result();
    while ($row = $resFav->fetch_assoc()) {
        $favs[] = $row['waste_name'];
    }

    // Riwayat log pemilahan terbaru untuk tab riwayat & filter kategori statistik
    $sortingLogs = [];
    $qLogs = $conn->prepare("SELECT waste_name, action_type, created_at FROM sorting_logs WHERE user_id = ? ORDER BY id DESC LIMIT 50");
    $qLogs->bind_param("i", $uid);
    $qLogs->execute();
    $resLogs = $qLogs->get_result();
    while ($row = $resLogs->fetch_assoc()) {
        $sortingLogs[] = $row;
    }

    // Statistik pemilahan dari sorting_logs
    $stats = [
        "total_pilah" => 0,
        "daur_ulang" => 0,
        "pemanfaatan_kembali" => 0,
        "peningkatan_nilai" => 0,
        "pengomposan" => 0
    ];
    $qStat = $conn->prepare("SELECT action_type, COUNT(*) as jml FROM sorting_logs WHERE user_id = ? GROUP BY action_type");
    $qStat->bind_param("i", $uid);
    $qStat->execute();
    $resStat = $qStat->get_result();
    while ($row = $resStat->fetch_assoc()) {
        $tipe = strtolower($row['action_type']);
        $jml  = (int)$row['jml'];
        $stats['total_pilah'] += $jml;
        if (strpos($tipe, 'daur') !== false) $stats['daur_ulang'] += $jml;
        elseif (strpos($tipe, 'manfaat') !== false || strpos($tipe, 'reuse') !== false) $stats['pemanfaatan_kembali'] += $jml;
        elseif (strpos($tipe, 'nilai') !== false || strpos($tipe, 'upcycle') !== false) $stats['peningkatan_nilai'] += $jml;
        elseif (strpos($tipe, 'kompos') !== false) $stats['pengomposan'] += $jml;
    }

    // Progres level & skor kuis tertinggi
    $qProg = $conn->prepare("SELECT unlocked_level, high_score FROM quiz_progress WHERE user_id = ?");
    $qProg->bind_param("i", $uid);
    $qProg->execute();
    $prog = $qProg->get_result()->fetch_assoc() ?? ["unlocked_level" => 1, "high_score" => 0];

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
        // Hapus duplikat lama jika kata kunci sama agar naik ke paling atas
        $del = $conn->prepare("DELETE FROM search_history WHERE user_id = ? AND keyword = ?");
        $del->bind_param("is", $uid, $keyword);
        $del->execute();

        $ins = $conn->prepare("INSERT INTO search_history (user_id, keyword) VALUES (?, ?)");
        $ins->bind_param("is", $uid, $keyword);
        $ins->execute();
    }
    echo json_encode(["status" => "success"]);
    exit;
}

// 3. HAPUS RIWAYAT PENCARIAN
if ($action === 'delete_history') {
    $keyword = trim($input['keyword'] ?? '');
    if ($keyword === 'ALL') {
        $del = $conn->prepare("DELETE FROM search_history WHERE user_id = ?");
        $del->bind_param("i", $uid);
    } else {
        $del = $conn->prepare("DELETE FROM search_history WHERE user_id = ? AND keyword = ?");
        $del->bind_param("is", $uid, $keyword);
    }
    $del->execute();
    echo json_encode(["status" => "success"]);
    exit;
}

// 4. TOGGLE FAVORIT (Tambah jika belum ada, hapus jika sudah ada)
if ($action === 'toggle_favorite') {
    $waste = trim($input['waste_name'] ?? '');
    if ($waste === '') {
        echo json_encode(["status" => "error", "message" => "Nama sampah kosong"]);
        exit;
    }

    $cek = $conn->prepare("SELECT id FROM favorites WHERE user_id = ? AND waste_name = ?");
    $cek->bind_param("is", $uid, $waste);
    $cek->execute();

    if ($cek->get_result()->num_rows > 0) {
        $del = $conn->prepare("DELETE FROM favorites WHERE user_id = ? AND waste_name = ?");
        $del->bind_param("is", $uid, $waste);
        $del->execute();
        echo json_encode(["status" => "success", "favorited" => false]);
    } else {
        $ins = $conn->prepare("INSERT INTO favorites (user_id, waste_name) VALUES (?, ?)");
        $ins->bind_param("is", $uid, $waste);
        $ins->execute();
        echo json_encode(["status" => "success", "favorited" => true]);
    }
    exit;
}

// 5. CATAT LOG PEMILAHAN SAMPAH
if ($action === 'add_sorting') {
    $waste  = trim($input['waste_name'] ?? '');
    $actionType = trim($input['action_type'] ?? 'Daur Ulang');

    if ($waste !== '') {
        $ins = $conn->prepare("INSERT INTO sorting_logs (user_id, waste_name, action_type) VALUES (?, ?, ?)");
        $ins->bind_param("iss", $uid, $waste, $actionType);
        $ins->execute();
    }
    echo json_encode(["status" => "success"]);
    exit;
}

// 6. SIMPAN SKOR & UNLOCK LEVEL KUIS
if ($action === 'save_quiz') {
    $level = (int)($input['level'] ?? 1);
    $score = (int)($input['score'] ?? 0);
    $nextLevel = ($score >= 60) ? $level + 1 : $level;

    $stmt = $conn->prepare("
        INSERT INTO quiz_progress (user_id, unlocked_level, high_score)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE
            unlocked_level = GREATEST(unlocked_level, VALUES(unlocked_level)),
            high_score = GREATEST(high_score, VALUES(high_score))
    ");
    $stmt->bind_param("iii", $uid, $nextLevel, $score);
    $stmt->execute();

    echo json_encode(["status" => "success"]);
    exit;
}

echo json_encode(["status" => "error", "message" => "Aksi tidak dikenali"]);
?>[cite: 10, 17]