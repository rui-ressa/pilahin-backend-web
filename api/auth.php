<?php
require_once 'koneksi.php';

$action = $_GET['action'] ?? '';
$input  = json_decode(file_get_contents('php://input'), true) ?? $_POST;

function buildProfilePhotoUrl(?string $photoPath): ?string
{
    if ($photoPath === null || trim($photoPath) === '') {
        return null;
    }
    $clean = trim($photoPath);
    if (preg_match('#^https?://#i', $clean)) {
        return $clean;
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/pilahin/api/auth.php');
    $apiPos = strpos($scriptName, '/api/');
    $baseAppUrl = ($apiPos !== false) ? substr($scriptName, 0, $apiPos) : dirname(dirname($scriptName));
    if ($baseAppUrl === '/') {
        $baseAppUrl = '';
    }
    return $scheme . '://' . $host . $baseAppUrl . '/' . ltrim($clean, '/');
}

// 1. REGISTER AKUN BARU
if ($action === 'register') {
    $nama     = trim($input['nama'] ?? '');
    $email    = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';

    if ($nama === '' || $email === '' || $password === '') {
        echo json_encode(["status" => "error", "message" => "Semua kolom wajib diisi."]);
        exit;
    }

    $cek = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $cek->bind_param("s", $email);
    $cek->execute();
    if ($cek->get_result()->num_rows > 0) {
        echo json_encode(["status" => "error", "message" => "Email sudah terdaftar."]);
        exit;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (nama, email, password, role) VALUES (?, ?, ?, 'user')");
    $stmt->bind_param("sss", $nama, $email, $hash);

    if ($stmt->execute()) {
        $userId = $stmt->insert_id;

        $prog = $conn->prepare("INSERT INTO quiz_progress (user_id, unlocked_level, high_score) VALUES (?, 1, 0)");
        $prog->bind_param("i", $userId);
        $prog->execute();

        $_SESSION['user_id'] = $userId;
        $_SESSION['role']    = 'user';

        echo json_encode([
            "status" => "success",
            "message" => "Registrasi berhasil!",
            "user" => [
                "id" => $userId,
                "nama" => $nama,
                "email" => $email,
                "profile_photo" => null,
                "foto_profil" => null,
                "role" => "user"
            ]
        ]);
    } else {
        echo json_encode(["status" => "error", "message" => "Gagal mendaftar."]);
    }
    exit;
}

// 2. LOGIN
if ($action === 'login') {
    $email    = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';

    $stmt = $conn->prepare("SELECT id, nama, email, password, profile_photo, role FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($row = $res->fetch_assoc()) {
        if (password_verify($password, $row['password'])) {
            $_SESSION['user_id'] = $row['id'];
            $_SESSION['role']    = $row['role'];

            $photoUrl = buildProfilePhotoUrl($row['profile_photo'] ?? null);

            echo json_encode([
                "status" => "success",
                "message" => "Login berhasil!",
                "user" => [
                    "id" => (int)$row['id'],
                    "nama" => $row['nama'],
                    "email" => $row['email'],
                    "profile_photo" => $photoUrl,
                    "foto_profil" => $photoUrl,
                    "role" => $row['role']
                ]
            ]);
            exit;
        }
    }

    echo json_encode(["status" => "error", "message" => "Email atau password salah."]);
    exit;
}

// 3. CEK STATUS LOGIN SAAT HALAMAN DI-REFRESH
if ($action === 'check') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(["status" => "logged_out"]);
        exit;
    }

    $uid  = (int)$_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT id, nama, email, profile_photo, role FROM users WHERE id = ?");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($row = $res->fetch_assoc()) {
        $photoUrl = buildProfilePhotoUrl($row['profile_photo'] ?? null);

        echo json_encode([
            "status" => "logged_in",
            "user" => [
                "id" => (int)$row['id'],
                "nama" => $row['nama'],
                "email" => $row['email'],
                "profile_photo" => $photoUrl,
                "foto_profil" => $photoUrl,
                "role" => $row['role']
            ]
        ]);
    } else {
        session_destroy();
        echo json_encode(["status" => "logged_out"]);
    }
    exit;
}

// 4. UPDATE PROFIL (NAMA & FOTO)
if ($action === 'update_profile') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(["status" => "error", "message" => "Belum login."]);
        exit;
    }

    $uid  = (int)$_SESSION['user_id'];
    $nama = trim($input['nama'] ?? '');
    $foto = $input['profile_photo'] ?? ($input['foto_profil'] ?? null);

    if ($nama === '') {
        echo json_encode(["status" => "error", "message" => "Nama tidak boleh kosong."]);
        exit;
    }

    if ($foto !== null) {
        $stmt = $conn->prepare("UPDATE users SET nama = ?, profile_photo = ? WHERE id = ?");
        $stmt->bind_param("ssi", $nama, $foto, $uid);
    } else {
        $stmt = $conn->prepare("UPDATE users SET nama = ? WHERE id = ?");
        $stmt->bind_param("si", $nama, $uid);
    }

    $stmt->execute();
    echo json_encode(["status" => "success", "message" => "Profil diperbarui."]);
    exit;
}

// 5. UPLOAD FOTO PROFIL (MULTIPART / FORM-DATA)
if ($action === 'upload_avatar') {
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(["status" => "error", "message" => "Belum login."]);
        exit;
    }

    if (!isset($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(["status" => "error", "message" => "File foto tidak valid atau gagal diunggah."]);
        exit;
    }

    $uid = (int) $_SESSION['user_id'];
    $maxBytes = 3 * 1024 * 1024; // 3 MB
    if ((int) $_FILES['foto']['size'] > $maxBytes) {
        echo json_encode(["status" => "error", "message" => "Ukuran foto maksimal 3 MB."]);
        exit;
    }

    $tmpPath = $_FILES['foto']['tmp_name'];
    $imgInfo = @getimagesize($tmpPath);
    $mime = $imgInfo['mime'] ?? '';
    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($allowedMimes[$mime])) {
        echo json_encode(["status" => "error", "message" => "Format foto harus JPG, PNG, atau WEBP."]);
        exit;
    }

    $ext = $allowedMimes[$mime];
    $uploadDir = __DIR__ . '/../uploads/avatars';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    // Hapus file foto lama milik user jika ada
    $qOld = $conn->prepare("SELECT profile_photo FROM users WHERE id = ?");
    $qOld->bind_param("i", $uid);
    $qOld->execute();
    $oldRow = $qOld->get_result()->fetch_assoc();
    if (!empty($oldRow['profile_photo'])) {
        $oldRel = ltrim((string) $oldRow['profile_photo'], '/');
        $oldFull = __DIR__ . '/../' . $oldRel;
        if (is_file($oldFull) && strpos($oldRel, 'uploads/avatars/') === 0) {
            @unlink($oldFull);
        }
    }

    $fileName = 'avatar_' . $uid . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destFull = $uploadDir . '/' . $fileName;

    if (!move_uploaded_file($tmpPath, $destFull)) {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Gagal menyimpan file foto di server."]);
        exit;
    }

    $relativePath = 'uploads/avatars/' . $fileName;
    $stmt = $conn->prepare("UPDATE users SET profile_photo = ? WHERE id = ?");
    $stmt->bind_param("si", $relativePath, $uid);
    $stmt->execute();

    $avatarUrl = buildProfilePhotoUrl($relativePath);

    echo json_encode([
        "status" => "success",
        "message" => "Foto profil berhasil diperbarui.",
        "profile_photo" => $relativePath,
        "foto_profil" => $relativePath,
        "avatar_url" => $avatarUrl,
    ]);
    exit;
}

// 6. LOGOUT
if ($action === 'logout') {
    session_destroy();
    echo json_encode(["status" => "success", "message" => "Berhasil logout."]);
    exit;
}

echo json_encode(["status" => "error", "message" => "Aksi tidak dikenali."]);
?>