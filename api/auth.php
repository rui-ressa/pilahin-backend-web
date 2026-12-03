<?php
require_once 'koneksi.php';

$action = $_GET['action'] ?? '';
$input  = json_decode(file_get_contents('php://input'), true) ?? $_POST;

// 1. REGISTER AKUN BARU
if ($action === 'register') {
    $nama     = trim($input['nama'] ?? '');
    $email    = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';

    if ($nama === '' || $email === '' || $password === '') {
        echo json_encode(["status" => "error", "message" => "Semua kolom wajib diisi."]);
        exit;
    }

    // Cek apakah email sudah terdaftar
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

        // Otomatis buatkan baris progres kuis awal (Level 1 terbuka)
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

    $stmt = $conn->prepare("SELECT id, nama, email, password, foto_profil, role FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($row = $res->fetch_assoc()) {
        if (password_verify($password, $row['password'])) {
            $_SESSION['user_id'] = $row['id'];
            $_SESSION['role']    = $row['role'];

            echo json_encode([
                "status" => "success",
                "message" => "Login berhasil!",
                "user" => [
                    "id" => (int)$row['id'],
                    "nama" => $row['nama'],
                    "email" => $row['email'],
                    "foto_profil" => $row['foto_profil'],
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
    $stmt = $conn->prepare("SELECT id, nama, email, foto_profil, role FROM users WHERE id = ?");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($row = $res->fetch_assoc()) {
        echo json_encode([
            "status" => "logged_in",
            "user" => [
                "id" => (int)$row['id'],
                "nama" => $row['nama'],
                "email" => $row['email'],
                "foto_profil" => $row['foto_profil'],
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
    $foto = $input['foto_profil'] ?? null;

    if ($nama === '') {
        echo json_encode(["status" => "error", "message" => "Nama tidak boleh kosong."]);
        exit;
    }

    if ($foto !== null) {
        $stmt = $conn->prepare("UPDATE users SET nama = ?, foto_profil = ? WHERE id = ?");
        $stmt->bind_param("ssi", $nama, $foto, $uid);
    } else {
        $stmt = $conn->prepare("UPDATE users SET nama = ? WHERE id = ?");
        $stmt->bind_param("si", $nama, $uid);
    }

    $stmt->execute();
    echo json_encode(["status" => "success", "message" => "Profil diperbarui."]);
    exit;
}

// 5. LOGOUT
if ($action === 'logout') {
    session_destroy();
    echo json_encode(["status" => "success", "message" => "Berhasil logout."]);
    exit;
}

echo json_encode(["status" => "error", "message" => "Aksi tidak dikenali."]);
?>