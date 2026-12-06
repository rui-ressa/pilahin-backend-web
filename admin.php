<?php
session_start();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: index.html");
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - PILAH.IN</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Plus Jakarta Sans', sans-serif; }
        body { background: #f2f7f3; color: #1f2d22; }
        .topbar {
            background: #0d6e15; color: #fff; padding: 16px 32px;
            display: flex; justify-content: space-between; align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
        }
        .topbar h1 { font-size: 20px; font-weight: 800; display: flex; align-items: center; gap: 10px; }
        .topbar a {
            background: #fff; color: #0d6e15; text-decoration: none;
            padding: 8px 16px; border-radius: 20px; font-weight: 700; font-size: 14px;
        }
        .container { max-width: 1150px; margin: 28px auto; padding: 0 20px; }
        .tabs { display: flex; gap: 12px; margin-bottom: 24px; }
        .tab-btn {
            padding: 12px 22px; border: none; border-radius: 12px; cursor: pointer;
            font-weight: 700; font-size: 15px; background: #dcebdd; color: #0d6e15;
            transition: 0.2s;
        }
        .tab-btn.active { background: #0d6e15; color: #fff; }
        .panel { display: none; }
        .panel.active { display: block; }
        .grid-2 { display: grid; grid-template-columns: 380px 1fr; gap: 24px; align-items: start; }
        @media (max-width: 900px) { .grid-2 { grid-template-columns: 1fr; } }
        .card {
            background: #fff; border-radius: 16px; padding: 22px;
            box-shadow: 0 4px 16px rgba(0,0,0,0.05);
        }
        .card h2 { font-size: 17px; margin-bottom: 16px; color: #0d6e15; }
        .form-group { margin-bottom: 13px; }
        .form-group label { display: block; font-size: 13px; font-weight: 700; margin-bottom: 5px; }
        .form-group input, .form-group textarea, .form-group select {
            width: 100%; padding: 10px 12px; border: 1.5px solid #d5e3d7;
            border-radius: 10px; font-size: 14px; outline: none;
        }
        .form-group input:focus, .form-group textarea:focus, .form-group select:focus { border-color: #0d6e15; }
        .btn-submit {
            width: 100%; padding: 12px; background: #0d6e15; color: #fff;
            border: none; border-radius: 10px; font-weight: 700; font-size: 15px; cursor: pointer;
        }
        .btn-submit:hover { background: #09520f; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { padding: 12px 10px; text-align: left; border-bottom: 1px solid #edf3ee; vertical-align: top; }
        th { background: #f6faf7; color: #0d6e15; font-weight: 700; }
        .badge {
            display: inline-block; padding: 4px 10px; border-radius: 20px;
            background: #e3f5e6; color: #0d6e15; font-weight: 700; font-size: 12px;
        }
        .btn-del {
            background: #fee2e2; color: #dc2626; border: none; padding: 6px 10px;
            border-radius: 8px; cursor: pointer; font-weight: 700; font-size: 12px;
        }
        .btn-del:hover { background: #fecaca; }
        .btn-del:hover { background: #fecaca; }
.btn-edit {
    background: #e0f2fe; color: #0369a1; border: none; padding: 6px 10px;
    border-radius: 8px; cursor: pointer; font-weight: 700; font-size: 12px; margin-right: 4px;
}
.btn-edit:hover { background: #bae6fd; }
.btn-cancel {
    width: 100%; padding: 10px; margin-top: 8px; background: #e5e7eb; color: #374151;
    border: none; border-radius: 10px; font-weight: 700; font-size: 14px; cursor: pointer;
}
.filter-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; }
       
    </style>
</head>
<body>

<div class="topbar">
    <h1><i class="fa-solid fa-shield-halved"></i> PILAH.IN — Admin Dashboard</h1>
    <a href="index.html"><i class="fa-solid fa-arrow-left"></i> Kembali ke Beranda</a>
</div>

<div class="container">
    <div class="tabs">
        <button class="tab-btn active" onclick="switchTab('waste', this)"><i class="fa-solid fa-recycle"></i> Kelola Jenis Sampah</button>
        <button class="tab-btn" onclick="switchTab('quiz', this)"><i class="fa-solid fa-circle-question"></i> Kelola Soal Kuis</button>
        <button type="button" class="tab-btn" id="tabBtnNotif" onclick="switchTab('notif', this)"><i class="fa-solid fa-bell"></i> Kelola Notif</button>
        <button type="button" class="tab-btn" id="tabBtnUsers" onclick="showAdminUsers(this)"><i class="fa-solid fa-users"></i> Kelola User</button>
    </div>

    <!-- TAB 1: JENIS SAMPAH -->
    <div id="panel-waste" class="panel active">
        <div class="grid-2">
          <div class="card">
    <h2 id="wasteFormTitle"><i class="fa-solid fa-plus-circle"></i> Tambah Data Sampah</h2>
    <form id="wasteForm" enctype="multipart/form-data">
        <input type="hidden" id="wId" value="">
        <div class="form-group">
            <label>Nama Sampah</label>
            <input type="text" id="wName" placeholder="Contoh: Botol Kaca Sirup" required>
        </div>
        <div class="form-group">
            <label>Label Material</label>
            <input type="text" id="wMaterial" placeholder="Contoh: 🍾 Material Kaca" required>
        </div>
        <div class="form-group">
            <label>Status Pengelolaan</label>
            <input type="text" id="wStatusTitle" placeholder="Contoh: Bisa didaur ulang" required>
        </div>
        <div class="form-group">
            <label>Keterangan Status</label>
            <textarea id="wStatusDesc" rows="2" placeholder="Penjelasan singkat manfaat daur ulang..." required></textarea>
        </div>
        <div class="form-group">
            <label>Deskripsi Lengkap</label>
            <textarea id="wDesc" rows="2" placeholder="Deskripsi jenis sampah..." required></textarea>
        </div>
        <div class="form-group">
            <label>Langkah Penanganan (pisahkan dengan koma)</label>
            <input type="text" id="wSteps" placeholder="Kosongkan isi, Bilas bersih, Setor ke bank sampah" required>
        </div>
        <div class="form-group">
            <label>Upload Foto Asli (Opsional saat edit jika pakai path)</label>
            <input type="file" id="wImgFile" accept="image/*">
        </div>
        <div class="form-group">
            <label>URL Gambar / Path Asset</label>
            <input type="text" id="wImg" value="asset/plastik_demo.png" required>
        </div>
        <button type="submit" id="wasteSubmitBtn" class="btn-submit">Simpan Data Sampah</button>
        <button type="button" id="wasteCancelBtn" class="btn-cancel" style="display:none;" onclick="resetWasteForm()">Batal Edit</button>
    </form>
</div>

            <div class="card">
                <h2>Daftar Master Sampah (<span id="wasteCount">0</span>)</h2>
                <div style="overflow-x:auto;">
                    <table>
                        <thead>
                            <tr>
                                <th>Nama</th>
                                <th>Material</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="wasteTableBody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 2: SOAL KUIS -->
    <div id="panel-quiz" class="panel">
        <div class="grid-2">
            <div class="card">
                <h2><i class="fa-solid fa-plus-circle"></i> Tambah Soal Kuis</h2>
                <form id="quizForm">
                    <div class="form-group">
                        <label>Level Kuis</label>
                        <select id="qLevel">
                            <option value="1">Level 1</option>
                            <option value="2">Level 2</option>
                            <option value="3">Level 3</option>
                            <option value="4">Level 4</option>
                            <option value="5">Level 5</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Pertanyaan</label>
                        <textarea id="qQuestion" rows="2" placeholder="Tulis pertanyaan kuis..." required></textarea>
                    </div>
                    <div class="form-group">
                        <label>Opsi A</label>
                        <input type="text" id="qOptA" placeholder="A. ..." required>
                    </div>
                    <div class="form-group">
                        <label>Opsi B</label>
                        <input type="text" id="qOptB" placeholder="B. ..." required>
                    </div>
                    <div class="form-group">
                        <label>Opsi C</label>
                        <input type="text" id="qOptC" placeholder="C. ..." required>
                    </div>
                    <div class="form-group">
                        <label>Jawaban Benar</label>
                        <select id="qCorrect">
                            <option value="A">Opsi A</option>
                            <option value="B">Opsi B</option>
                            <option value="C">Opsi C</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Gambar Ilustrasi</label>
                        <select id="qImg">
                            <option value="asset/plastik_demo.png">Plastik</option>
                            <option value="asset/organik_demo.png">Organik</option>
                            <option value="asset/kertas_demo.png">Kertas</option>
                            <option value="asset/kimia_demo.png">Kimia / B3</option>
                            <option value="asset/kaca_demo.png">Kaca</option>
                            <option value="asset/logam_demo.png">Logam</option>
                        </select>
                    </div>
                    <button type="submit" class="btn-submit">Simpan Soal Kuis</button>
                </form>
            </div>

            <div class="card">
                <div class="filter-bar">
                    <h2>Daftar Soal Kuis (<span id="quizCount">0</span>)</h2>
                    <select id="filterLevel" onchange="loadQuizTable()" style="padding:8px 12px; border-radius:8px; border:1.5px solid #d5e3d7;">
                        <option value="0">Semua Level</option>
                        <option value="1">Level 1</option>
                        <option value="2">Level 2</option>
                        <option value="3">Level 3</option>
                        <option value="4">Level 4</option>
                        <option value="5">Level 5</option>
                    </select>
                </div>
                <div style="overflow-x:auto;">
                    <table>
                        <thead>
                            <tr>
                                <th>Level</th>
                                <th>Pertanyaan & Kunci</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="quizTableBody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function switchTab(tab, btn) {
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.panel').forEach(p => p.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById('panel-' + tab).classList.add('active');
}

// LOAD DATA SAMPAH
let wasteCache = [];

async function loadWasteTable() {
    const res = await fetch('api/master_data.php?action=get_waste');
    const json = await res.json();
    wasteCache = json.data || [];
    const tbody = document.getElementById('wasteTableBody');
    document.getElementById('wasteCount').textContent = wasteCache.length;

    tbody.innerHTML = wasteCache.map(item => `
        <tr>
            <td>
                <div style="display:flex;align-items:center;gap:10px;">
                    <img src="${item.image_url || 'asset/plastik_demo.png'}" alt="${item.name}" style="width:42px;height:42px;object-fit:cover;border-radius:8px;border:1px solid #e5e7eb;">
                    <strong>${item.name}</strong>
                </div>
            </td>
            <td><span class="badge">${item.material}</span></td>
            <td>${item.status_title}</td>
            <td style="white-space:nowrap;">
                <button type="button" class="btn-edit" onclick="editWaste(${item.id})"><i class="fa-solid fa-pen"></i></button>
                <button type="button" class="btn-del" onclick="deleteWaste(${item.id})"><i class="fa-solid fa-trash"></i></button>
            </td>
        </tr>
    `).join('');
}

function editWaste(id) {
    const item = wasteCache.find(w => Number(w.id) === Number(id));
    if (!item) return;

    let stepsText = '';
    try {
        const parsed = JSON.parse(item.steps);
        stepsText = Array.isArray(parsed) ? parsed.join(', ') : (item.steps || '');
    } catch {
        stepsText = item.steps || '';
    }

    document.getElementById('wId').value = item.id;
    document.getElementById('wName').value = item.name || '';
    document.getElementById('wMaterial').value = item.material || '';
    document.getElementById('wStatusTitle').value = item.status_title || '';
    document.getElementById('wStatusDesc').value = item.status_desc || '';
    document.getElementById('wDesc').value = item.description || '';
    document.getElementById('wSteps').value = stepsText;
    document.getElementById('wImg').value = item.image_url || '';
    document.getElementById('wImgFile').value = '';

    document.getElementById('wasteFormTitle').innerHTML = '<i class="fa-solid fa-pen"></i> Edit Data Sampah';
    document.getElementById('wasteSubmitBtn').textContent = 'Update Data Sampah';
    document.getElementById('wasteCancelBtn').style.display = 'block';
    document.getElementById('wasteForm').scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function resetWasteForm() {
    document.getElementById('wasteForm').reset();
    document.getElementById('wId').value = '';
    document.getElementById('wImg').value = 'asset/plastik_demo.png';
    document.getElementById('wasteFormTitle').innerHTML = '<i class="fa-solid fa-plus-circle"></i> Tambah Data Sampah';
    document.getElementById('wasteSubmitBtn').textContent = 'Simpan Data Sampah';
    document.getElementById('wasteCancelBtn').style.display = 'none';
}

document.getElementById('wasteForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const editId = document.getElementById('wId').value.trim();
    const stepsArray = document.getElementById('wSteps').value.split(',').map(s => s.trim()).filter(Boolean);

    const fd = new FormData();
    fd.append('id', editId);
    fd.append('name', document.getElementById('wName').value);
    fd.append('material', document.getElementById('wMaterial').value);
    fd.append('status_title', document.getElementById('wStatusTitle').value);
    fd.append('status_desc', document.getElementById('wStatusDesc').value);
    fd.append('description', document.getElementById('wDesc').value);
    fd.append('steps', JSON.stringify(stepsArray));
    fd.append('image_url', document.getElementById('wImg').value);

    const fileInput = document.getElementById('wImgFile');
    if (fileInput.files && fileInput.files[0]) {
        fd.append('image_file', fileInput.files[0]);
    }

    const actionName = editId ? 'update_waste' : 'add_waste';
    const res = await fetch(`api/master_data.php?action=${actionName}`, {
        method: 'POST',
        body: fd
    });
    const json = await res.json();
    alert(json.message);
    if (json.status === 'success') {
        resetWasteForm();
        loadWasteTable();
    }
});

async function deleteWaste(id) {
    if (!confirm('Yakin hapus data sampah ini?')) return;
    const res = await fetch('api/master_data.php?action=delete_waste', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id })
    });
    const json = await res.json();
    if (json.status === 'success') loadWasteTable();
}

// LOAD DATA KUIS
async function loadQuizTable() {
    const lvl = document.getElementById('filterLevel').value;
    const res = await fetch(`api/master_data.php?action=get_quiz&level=${lvl}`);
    const json = await res.json();
    const tbody = document.getElementById('quizTableBody');
    document.getElementById('quizCount').textContent = json.data.length;

    tbody.innerHTML = json.data.map(q => `
        <tr>
            <td><span class="badge">Lvl ${q.level}</span></td>
            <td>
                <strong>${q.question}</strong><br>
                <small style="color:#555;">${q.option_a} | ${q.option_b} | ${q.option_c}</small><br>
                <small style="color:#0d6e15; font-weight:700;">Kunci: ${q.correct_answer}</small>
            </td>
            <td><button class="btn-del" onclick="deleteQuiz(${q.id})"><i class="fa-solid fa-trash"></i></button></td>
        </tr>
    `).join('');
}

document.getElementById('quizForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = {
        level: document.getElementById('qLevel').value,
        question: document.getElementById('qQuestion').value,
        option_a: document.getElementById('qOptA').value,
        option_b: document.getElementById('qOptB').value,
        option_c: document.getElementById('qOptC').value,
        option_d: '',
        correct_answer: document.getElementById('qCorrect').value,
        image_url: document.getElementById('qImg').value
    };

    const res = await fetch('api/master_data.php?action=add_quiz', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
    });
    const json = await res.json();
    alert(json.message);
    if (json.status === 'success') {
        e.target.reset();
        loadQuizTable();
    }
});

async function deleteQuiz(id) {
    if (!confirm('Yakin hapus soal kuis ini?')) return;
    const res = await fetch('api/master_data.php?action=delete_quiz', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id })
    });
    const json = await res.json();
    if (json.status === 'success') loadQuizTable();
}



loadWasteTable();
loadQuizTable();
</script>


<!-- TAB 3: KELOLA NOTIFIKASI -->
<div id="tabContentNotif" class="panel" style="display: none;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; align-items: start;">
        <div style="background: #fff; padding: 20px; border-radius: 14px; box-shadow: 0 2px 10px rgba(0,0,0,0.05);">
            <h3 style="margin-top: 0;"><i class="fa-solid fa-paper-plane"></i> Kirim Notifikasi Baru</h3>
            <form id="formAddNotif" style="display: flex; flex-direction: column; gap: 12px;">
                <div>
                    <label style="display: block; font-weight: 600; margin-bottom: 4px;">Judul Notifikasi</label>
                    <input type="text" id="notifTitle" placeholder="Contoh: Jadwal Bank Sampah Minggu Ini" required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-weight: 600; margin-bottom: 4px;">Tipe</label>
                    <select id="notifType" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; box-sizing: border-box;">
                        <option value="info">Info Umum</option>
                        <option value="tips">Tips Pilah Sampah</option>
                        <option value="event">Pengumuman / Event</option>
                    </select>
                </div>
                <div>
                    <label style="display: block; font-weight: 600; margin-bottom: 4px;">Isi Pesan</label>
                    <textarea id="notifMessage" rows="3" placeholder="Tulis pesan notifikasi untuk pengguna..." required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; box-sizing: border-box;"></textarea>
                </div>
                <button type="submit" style="background: #0d6e15; color: #fff; border: none; padding: 11px 16px; border-radius: 8px; font-weight: 700; cursor: pointer;">
                    <i class="fa-solid fa-bell"></i> Kirim Notifikasi
                </button>
            </form>
        </div>

        <div style="background: #fff; padding: 20px; border-radius: 14px; box-shadow: 0 2px 10px rgba(0,0,0,0.05);">
            <h3 style="margin-top: 0;">Daftar Notifikasi Aktif (<span id="notifCount">0</span>)</h3>
            <div id="notifListAdmin" style="display: flex; flex-direction: column; gap: 10px;">
                <p style="color: #666;">Memuat notifikasi...</p>
            </div>
        </div>
    </div>
</div>

<script>


const origSwitchTab = typeof switchTab === 'function' ? switchTab : null;
window.switchTab = function(tabName, el) {
    const notifBox = document.getElementById('tabContentNotif');
    const notifBtn = document.getElementById('tabBtnNotif');
    const wastePanel = document.getElementById('panel-waste');
    const quizPanel = document.getElementById('panel-quiz');

    if (tabName === 'notif') {
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        if (notifBtn) notifBtn.classList.add('active');
        if (wastePanel) {
            wastePanel.classList.remove('active');
            wastePanel.style.display = 'none';
        }
        if (quizPanel) {
            quizPanel.classList.remove('active');
            quizPanel.style.display = 'none';
        }
        if (notifBox) notifBox.style.display = 'block';
        loadAdminNotifications();
        return;
    }

    if (notifBox) notifBox.style.display = 'none';
    if (notifBtn) notifBtn.classList.remove('active');
    if (wastePanel) wastePanel.style.display = '';
    if (quizPanel) quizPanel.style.display = '';
    if (origSwitchTab) origSwitchTab(tabName, el);
};

async function loadAdminNotifications() {
    const listEl = document.getElementById('notifListAdmin');
    const countEl = document.getElementById('notifCount');
    if (!listEl) return;

    const res = await fetch('api/notifications.php?action=get');
    const json = await res.json();
    const rows = json.data || [];
    if (countEl) countEl.textContent = rows.length;

    if (rows.length === 0) {
        listEl.innerHTML = '<p style="color: #777;">Belum ada notifikasi.</p>';
        return;
    }

    listEl.innerHTML = rows.map(n => `
        <div style="border: 1px solid #e5e7eb; border-radius: 10px; padding: 12px; display: flex; justify-content: space-between; gap: 12px; align-items: flex-start;">
            <div>
                <span style="font-size: 11px; font-weight: 700; text-transform: uppercase; background: #e6f4ea; color: #0d6e15; padding: 2px 8px; border-radius: 999px;">${n.type}</span>
                <div style="font-weight: 700; margin-top: 6px;">${n.title}</div>
                <div style="font-size: 14px; color: #4b5563; margin-top: 2px;">${n.message}</div>
                <div style="font-size: 11px; color: #9ca3af; margin-top: 4px;">${n.created_at}</div>
            </div>
            <button type="button" onclick="deleteAdminNotif(${n.id})" style="background: #fee2e2; color: #dc2626; border: none; padding: 8px 10px; border-radius: 8px; cursor: pointer;">
                <i class="fa-solid fa-trash"></i>
            </button>
        </div>
    `).join('');
}

document.getElementById('formAddNotif')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData();
    fd.append('action', 'add');
    fd.append('title', document.getElementById('notifTitle').value);
    fd.append('type', document.getElementById('notifType').value);
    fd.append('message', document.getElementById('notifMessage').value);

    const res = await fetch('api/notifications.php', { method: 'POST', body: fd });
    const json = await res.json();
    if (json.status === 'success') {
        e.target.reset();
        loadAdminNotifications();
    } else {
        alert(json.message || 'Gagal mengirim notifikasi');
    }
});

async function deleteAdminNotif(id) {
    if (!confirm('Hapus notifikasi ini?')) return;
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', id);
    const res = await fetch('api/notifications.php', { method: 'POST', body: fd });
    const json = await res.json();
    if (json.status === 'success') loadAdminNotifications();
}
</script>

<!-- TAB 4: KELOLA USER -->
<div id="tabContentUsers" class="panel" style="display: none;">
  <div style="background: #fff; padding: 20px; border-radius: 14px; box-shadow: 0 2px 10px rgba(0,0,0,0.05);">
    <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 16px;">
      <h3 style="margin: 0;"><i class="fa-solid fa-users"></i> Kelola User (<span id="adminUserTotal">0</span>)</h3>
      <input
        type="text"
        id="adminUserSearch"
        placeholder="Cari nama atau email..."
        oninput="fetchAdminUsers()"
        style="padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px; min-width: 220px;"
      />
    </div>

    <div style="overflow-x: auto;">
      <table style="width: 100%; border-collapse: collapse;">
        <thead>
          <tr style="text-align: left; border-bottom: 2px solid #f0f0f0;">
            <th style="padding: 10px;">Nama</th>
            <th style="padding: 10px;">Email</th>
            <th style="padding: 10px;">Role</th>
            <th style="padding: 10px;">Terdaftar</th>
            <th style="padding: 10px;">Aksi</th>
          </tr>
        </thead>
        <tbody id="adminUserTableBody">
          <tr>
            <td colspan="5" style="padding: 14px; text-align: center;">Memuat data user...</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>
<script>
    
function showAdminUsers(btnEl) {
  document.querySelectorAll('.panel').forEach(p => {
    p.classList.remove('active');
    p.style.display = 'none';
  });
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  if (btnEl) btnEl.classList.add('active');

  const box = document.getElementById('tabContentUsers');
  if (box) {
    box.classList.add('active');
    box.style.display = 'block';
  }
  fetchAdminUsers();
}

async function fetchAdminUsers() {
  const tbody = document.getElementById('adminUserTableBody');
  const totalEl = document.getElementById('adminUserTotal');
  const q = document.getElementById('adminUserSearch')?.value.trim() || '';
  if (!tbody) return;

  const url = 'api/apiusers.php?action=list' + (q ? '&search=' + encodeURIComponent(q) : '');
  const res = await fetch(url, { credentials: 'include' });
  const data = await res.json();

  if (!res.ok || data.status !== 'success') {
    tbody.innerHTML = `<tr><td colspan="5" style="padding:14px;text-align:center;color:#dc2626;">${data.message || 'Gagal memuat user'}</td></tr>`;
    return;
  }

  const rows = data.data || [];
  if (totalEl) totalEl.textContent = rows.length;

  tbody.innerHTML = rows.length ? rows.map(u => `
    <tr style="border-bottom:1px solid #f3f4f6;">
      <td style="padding:10px;font-weight:600;">${u.nama || '-'}</td>
      <td style="padding:10px;">${u.email || '-'}</td>
      <td style="padding:10px;">
        <select onchange="updateAdminUserRole(${u.id}, this.value)">
          <option value="user" ${u.role === 'user' ? 'selected' : ''}>user</option>
          <option value="admin" ${u.role === 'admin' ? 'selected' : ''}>admin</option>
        </select>
      </td>
      <td style="padding:10px;">${u.created_at || '-'}</td>
      <td style="padding:10px;">
        <button type="button" onclick="removeAdminUser(${u.id})">Hapus</button>
      </td>
    </tr>
  `).join('') : `<tr><td colspan="5" style="padding:14px;text-align:center;">Belum ada user</td></tr>`;
}

async function updateAdminUserRole(id, role) {
  const body = new URLSearchParams({ action: 'role', id, role });
  await fetch('api/apiusers.php', { method: 'POST', credentials: 'include', body });
  fetchAdminUsers();
}

async function removeAdminUser(id) {
  if (!confirm('Hapus user ini?')) return;
  const body = new URLSearchParams({ action: 'delete', id });
  await fetch('api/apiusers.php', { method: 'POST', credentials: 'include', body });
  fetchAdminUsers();   
}
</script>
</body>
</html>