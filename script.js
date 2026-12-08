// ================= STATE GLOBAL & SINKRONISASI BACKEND =================
let isUserLoggedIn = false;
let currentUser = {
    id: null,
    name: "Tamu (Belum Login)",
    email: "Silakan login untuk melihat profil",
    avatar: "asset/profil_icon_noakun.png",
    role: "user"
};

let searchHistory = [];
let userFavorites = [];
let unlockedLevel = 1;
let userHighScore = 0;

// Database lokal bawaan (akan otomatis digabung dengan data dari tabel waste_items di MySQL)
const wasteDetailDatabase = {};

       
// Cek Sesi Login & Tarik Semua Data User dari MySQL
async function syncUserFromServer() {
    try {
        const res = await fetch('api/auth.php?action=check');
        const data = await res.json();

        if (data.status === 'logged_in') {
            isUserLoggedIn = true;
            currentUser = {
                id: data.user.id,
                name: data.user.nama,
                email: data.user.email,
                avatar: data.user.foto_profil || "asset/profil_icon_noakun.png",
                role: data.user.role
            };
            updateProfileUI();
            await loadUserDataFromServer();
        } else {
            isUserLoggedIn = false;
        }
    } catch (err) {
        console.error("Gagal cek sesi login:", err);
    }
}

async function loadUserDataFromServer() {
    if (!isUserLoggedIn) return;
    try {
        const res = await fetch('api/user_data.php?action=get_all');
        const data = await res.json();

        if (data.status === 'success') {
            searchHistory = data.history || [];
            userFavorites = data.favorites || [];
            unlockedLevel = data.quiz?.unlocked_level || 1;
            userHighScore = data.quiz?.high_score || 0;

            // Update 3 Kotak Ringkasan Profil
            const elTotal = document.getElementById('statTotalPilah');
            const elHari = document.getElementById('statHariAktif');
            const elScore = document.getElementById('statHighScore');
            if (elTotal) elTotal.textContent = data.stats.total_pilah;
            if (elHari) elHari.textContent = data.stats.total_pilah > 0 ? 1 : 0;
            if (elScore) elScore.textContent = userHighScore;

            // Update Modal Statistik
            const circleNum = document.querySelector('#modalStatistik .circle-num');
            const miniBoxes = document.querySelectorAll('#modalStatistik .stat-mini-box h4');
            if (circleNum) circleNum.textContent = data.stats.total_pilah;
            if (miniBoxes.length >= 4) {
                miniBoxes[0].textContent = data.stats.daur_ulang;
                miniBoxes[1].textContent = data.stats.pemanfaatan_kembali;
                miniBoxes[2].textContent = data.stats.peningkatan_nilai;
                miniBoxes[3].textContent = data.stats.pengomposan;
            }

            renderFavoritesModal();
            renderLevelCards();
        }
    } catch (err) {
        console.error("Gagal memuat data user:", err);
    }
}

function renderFavoritesModal() {
    const favContainer = document.querySelector('#modalFavorite .empty-state-content');
    if (!favContainer) return;

    if (userFavorites.length === 0) {
        favContainer.innerHTML = `
            <i class="fa-solid fa-heart-crack empty-icon"></i>
            <p>Belum Ada Koleksi Favorite</p>
        `;
        return;
    }

    favContainer.innerHTML = userFavorites.map(name => `
        <div class="history-item" style="width: 100%; display: flex; justify-content: space-between; align-items: center; padding: 10px 14px; border-bottom: 1px solid #eee; cursor: pointer;" onclick="openTrashDetail('${name}')">
            <span style="font-weight: 600; color: #1a7a21;"><i class="fa-solid fa-heart" style="color: #e74c3c; margin-right: 8px;"></i>${name}</span>
            <i class="fa-solid fa-chevron-right" style="color: #888;"></i>
        </div>
    `).join('');
}

// ================= 1. BANNER SLIDER =================
const slider = document.getElementById('bannerSlider');
const prevBtn = document.getElementById('prevBtn');
const nextBtn = document.getElementById('nextBtn');
const dots = document.querySelectorAll('.dot');

let currentIndex = 0;
const totalSlides = 3;

function updateSlide(index) {
    if (!slider) return;
    currentIndex = index;
    const slideWidth = slider.clientWidth;
    slider.scrollTo({ left: slideWidth * currentIndex, behavior: 'smooth' });
    dots.forEach((dot, idx) => dot.classList.toggle('active', idx === currentIndex));
}

function goToSlide(index) { updateSlide(index); }

if (nextBtn) nextBtn.addEventListener('click', () => updateSlide((currentIndex + 1) % totalSlides));
if (prevBtn) prevBtn.addEventListener('click', () => updateSlide((currentIndex - 1 + totalSlides) % totalSlides));

if (slider) {
    slider.addEventListener('scroll', () => {
        const slideWidth = slider.clientWidth;
        const newIndex = Math.round(slider.scrollLeft / slideWidth);
        if (newIndex !== currentIndex) {
            currentIndex = newIndex;
            dots.forEach((dot, idx) => dot.classList.toggle('active', idx === currentIndex));
        }
    });
}

// ================= 2. CONTROLLER FITUR KAMERA / SCAN =================
const scanModal = document.getElementById('scanModal');
const closeScanModalBtn = document.getElementById('closeScanModal');
const scanMenuItem = document.querySelectorAll('.menu-item')[1];
const webcamVideo = document.getElementById('webcamVideo');
const captureBtn = document.getElementById('captureBtn');
const scanResult = document.getElementById('scanResult');

let mediaStream = null;

if (scanMenuItem && scanModal) {
    scanMenuItem.addEventListener('click', (e) => {
        e.preventDefault();
        if (!isUserLoggedIn) {
            document.getElementById('loginBtn')?.click();
            return;
        }
        scanModal.classList.add('active');
        startCamera();
    });
}

async function startCamera() {
    try {
        mediaStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: "environment" } });
        if (webcamVideo) webcamVideo.srcObject = mediaStream;
    } catch (err) {
        alert("Gagal mengakses kamera. Pastikan kamu memberi izin akses kamera di browser!");
    }
}

function stopCamera() {
    if (mediaStream) {
        mediaStream.getTracks().forEach(track => track.stop());
        mediaStream = null;
    }
    if (scanResult) scanResult.style.display = 'none';
}

if (closeScanModalBtn && scanModal) {
    closeScanModalBtn.addEventListener('click', () => { scanModal.classList.remove('active'); stopCamera(); });
}

if (scanModal) {
    scanModal.addEventListener('click', (e) => {
        if (e.target === scanModal) { scanModal.classList.remove('active'); stopCamera(); }
    });
}

const TM_MODEL_URL = "https://teachablemachine.withgoogle.com/models/wWihMhj1B/";
let tmModel = null;
let isLoadingTmModel = false;

async function loadTeachableMachineModel() {
    if (tmModel || isLoadingTmModel) return tmModel;
    if (!window.tmImage) {
        console.warn("Library @teachablemachine/image belum termuat.");
        return null;
    }
    try {
        isLoadingTmModel = true;
        const modelURL = TM_MODEL_URL + "model.json";
        const metadataURL = TM_MODEL_URL + "metadata.json";
        tmModel = await window.tmImage.load(modelURL, metadataURL);
        return tmModel;
    } catch (err) {
        console.error("Gagal memuat model Teachable Machine:", err);
        return null;
    } finally {
        isLoadingTmModel = false;
    }
}

if (scanMenuItem && scanModal) {
    scanMenuItem.addEventListener('click', () => {
        loadTeachableMachineModel();
    });
}

if (captureBtn) {
    captureBtn.addEventListener('click', async () => {
        if (!webcamVideo || !webcamVideo.videoWidth) {
            alert("Kamera belum siap. Tunggu sebentar lalu coba lagi.");
            return;
        }

        const categoryElem = document.getElementById('detectedCategory');
        const tipsElem = document.getElementById('detectedTips');

        captureBtn.disabled = true;
        if (categoryElem) categoryElem.innerText = "Menganalisis...";
        if (tipsElem) tipsElem.innerText = "Sedang mencocokkan jenis sampah dengan model...";
        if (scanResult) scanResult.style.display = 'block';

        try {
            const model = await loadTeachableMachineModel();
            if (!model) {
                throw new Error("Model AI tidak tersedia");
            }

            const canvas = document.createElement('canvas');
            canvas.width = webcamVideo.videoWidth;
            canvas.height = webcamVideo.videoHeight;
            const ctx = canvas.getContext('2d');
            ctx.drawImage(webcamVideo, 0, 0, canvas.width, canvas.height);

            const predictions = await model.predict(canvas);
            predictions.sort((a, b) => b.probability - a.probability);

            const topResult = predictions[0];
            const confidencePct = (topResult.probability * 100).toFixed(1);

            if (categoryElem) categoryElem.innerText = topResult.className;
            if (tipsElem) {
                tipsElem.innerText = `Tingkat kecocokan: ${confidencePct}%. Klik hasil ini untuk lihat detail & cara kelola.`;
            }
        } catch (err) {
            console.error(err);
            if (categoryElem) categoryElem.innerText = "Gagal Mendeteksi";
            if (tipsElem) tipsElem.innerText = "Cek koneksi internet atau pastikan pencahayaan cukup lalu coba lagi.";
        } finally {
            captureBtn.disabled = false;
        }
    });
}

// ================= 3. MODAL DETAIL SAMPAH + FAVORITE + LOG STATISTIK =================
const detailModal = document.getElementById('detailModal');
const closeDetailModal = document.getElementById('closeDetailModal');
const doneDetailBtn = document.getElementById('doneDetailBtn');
let activeWasteTitle = "";

function openTrashDetail(title) {
    const matchedKey = Object.keys(wasteDetailDatabase).find(k => k.toLowerCase().includes(title.toLowerCase())) || "Botol Air Mineral";
    const data = wasteDetailDatabase[matchedKey];
    activeWasteTitle = matchedKey;

    const isFav = userFavorites.includes(matchedKey);
    document.getElementById('detailTitle').innerHTML = `
        ${matchedKey}
        <button id="toggleFavDetailBtn" type="button" style="background:none; border:none; cursor:pointer; font-size:20px; margin-left:8px; color:${isFav ? '#e74c3c' : '#ccc'};" title="Favorit">
            <i class="fa-solid fa-heart"></i>
        </button>
    `;

    document.getElementById('detailMaterial').textContent = data.material;  
    document.getElementById('detailDesc').textContent = data.desc;
    document.getElementById('detailImg').src = data.img;
    document.getElementById('detailStatusTitle').innerHTML = `<i class="fa-solid fa-recycle"></i> ${data.statusTitle}`;
    document.getElementById('detailStatusDesc').textContent = data.statusDesc;

    const stepsUl = document.getElementById('detailSteps');
    if (stepsUl) {
        stepsUl.innerHTML = data.steps.map(step => `<li><i class="fa-solid fa-circle-check"></i> ${step}</li>`).join('');
    }

    const favBtn = document.getElementById('toggleFavDetailBtn');
    if (favBtn) {
        favBtn.addEventListener('click', async () => {
            if (!isUserLoggedIn) return;
            const res = await fetch('api/user_data.php?action=toggle_favorite', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ waste_name: matchedKey })
            });
            const json = await res.json();
            if (json.status === 'success') {
                favBtn.style.color = json.favorited ? '#e74c3c' : '#ccc';
                await loadUserDataFromServer();
            }
        });
    }

    if (detailModal) detailModal.classList.add('active');
}

if (scanResult) {
    scanResult.style.cursor = "pointer";
    scanResult.addEventListener('click', () => {
        const detectedTitle = document.getElementById('detectedCategory')?.textContent.trim() || "Botol Air Mineral";
        if (scanModal) scanModal.classList.remove('active');
        stopCamera();
        openTrashDetail(detectedTitle);
    });
}

if (closeDetailModal) closeDetailModal.addEventListener('click', () => detailModal?.classList.remove('active'));

if (doneDetailBtn) {
    doneDetailBtn.addEventListener('click', async () => {
        if (isUserLoggedIn && activeWasteTitle) {
            const statusText = document.getElementById('detailStatusTitle')?.textContent || "Daur Ulang";
            await fetch('api/user_data.php?action=add_sorting', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ waste_name: activeWasteTitle, action_type: statusText })
            });
            await loadUserDataFromServer();
        }
        if (detailModal) detailModal.classList.remove('active');
        if (scanModal) scanModal.classList.remove('active');
        stopCamera();
    });
}

// ================= 4. NAVIGASI SIDEBAR =================
const sidebarLinks = document.querySelectorAll('.sidebar .menu-item');
const profilePage = document.getElementById('profilePage');
const homePageContent = document.getElementById('homePageContent');

sidebarLinks.forEach(link => {
    link.addEventListener('click', function(e) {
        e.preventDefault();
        sidebarLinks.forEach(l => l.classList.remove('active'));
        this.classList.add('active');

        if (this.innerText.includes('Pindai Gambar') || this.innerText.includes('Kuis')) return;

        if (this.innerText.includes('Profil')) {
            if (homePageContent) homePageContent.style.display = 'none';
            if (profilePage) profilePage.style.display = 'flex';
        } else if (this.innerText.includes('Beranda')) {
            if (profilePage) profilePage.style.display = 'none';
            if (homePageContent) homePageContent.style.display = 'block';
        }
    });
});

// ================= 5. FITUR SEARCH BAR (SIMPAN KE DATABASE) =================
const searchInput = document.querySelector('.search-bar input');

if (searchInput) {
    searchInput.addEventListener('focus', function() {
        if (!isUserLoggedIn) {
            this.blur();
            document.getElementById('loginBtn')?.click();
        }
    });

    searchInput.addEventListener('keypress', async function(e) {
        if (!isUserLoggedIn) {
            e.preventDefault();
            this.blur();
            document.getElementById('loginBtn')?.click();
            return;
        }
        if (e.key === 'Enter') {
            const rawQuery = this.value.trim();
            if (!rawQuery) return;

            const matchedKey = Object.keys(wasteDetailDatabase).find(key =>
                key.toLowerCase().includes(rawQuery.toLowerCase())
            );

            if (matchedKey) {
                // Simpan riwayat pencarian ke MySQL
                await fetch('api/user_data.php?action=add_history', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ keyword: matchedKey })
                });
                await loadUserDataFromServer();

                openTrashDetail(matchedKey);
                this.value = '';
            } else {
                alert(`Sampah "${rawQuery}" tidak ditemukan. Coba ketik: Botol, Kaleng, Buah, atau Kardus.`);
            }
        }
    });
}

// ================= 6. AUTHENTICATION & USER PROFILE MANAGEMENT (MYSQL) =================
const authModal = document.getElementById('authModal');
const closeAuthModal = document.getElementById('closeAuthModal');
const authForm = document.getElementById('authForm');

const editProfileModal = document.getElementById('editProfileModal');
const closeEditProfileModal = document.getElementById('closeEditProfileModal');

const loginBtn = document.getElementById('loginBtn');
const signUpBtn = document.getElementById('signUpBtn');
const toggleAuthBtn = document.getElementById('toggleAuthBtn');
const authTitle = document.getElementById('authSubtitle');
const authSubmitBtn = document.getElementById('authSubmitBtn');
const authToggleText = document.getElementById('authToggleText');
const nameGroup = document.getElementById('nameGroup');

let isLoginMode = true;

function updateProfileUI() {
    const profileNameEl = document.getElementById('profileName');
    const profileEmailEl = document.getElementById('profileEmail');
    const mainProfileAvatar = document.getElementById('mainProfileAvatar');
    const avatarPreviewModal = document.getElementById('avatarPreviewModal');

    if (profileNameEl) profileNameEl.innerText = currentUser.name;
    if (profileEmailEl) profileEmailEl.innerText = currentUser.email;
    if (mainProfileAvatar) mainProfileAvatar.src = currentUser.avatar;
    if (avatarPreviewModal) avatarPreviewModal.src = currentUser.avatar;

    renderUserProfile(currentUser.name);
}

if (loginBtn) loginBtn.addEventListener('click', () => { setAuthMode(true); authModal?.classList.add('active'); });
if (signUpBtn) signUpBtn.addEventListener('click', () => { setAuthMode(false); authModal?.classList.add('active'); });
if (toggleAuthBtn) toggleAuthBtn.addEventListener('click', (e) => { e.preventDefault(); setAuthMode(!isLoginMode); });

function setAuthMode(isLogin) {
    isLoginMode = isLogin;
    if (isLoginMode) {
        if (authTitle) authTitle.textContent = 'Masuk untuk melanjutkan';
        if (authSubmitBtn) authSubmitBtn.textContent = 'Masuk';
        if (authToggleText) authToggleText.textContent = 'Belum punya akun PILAH.IN?';
        if (toggleAuthBtn) toggleAuthBtn.textContent = 'Daftar';
        if (nameGroup) nameGroup.style.display = 'none';
    } else {
        if (authTitle) authTitle.textContent = 'Buat akun baru kamu';
        if (authSubmitBtn) authSubmitBtn.textContent = 'Daftar';
        if (authToggleText) authToggleText.textContent = 'Sudah punya akun PILAH.IN?';
        if (toggleAuthBtn) toggleAuthBtn.textContent = 'Masuk';
        if (nameGroup) nameGroup.style.display = 'block';
    }
}

if (closeAuthModal) closeAuthModal.addEventListener('click', () => authModal.classList.remove('active'));
if (closeEditProfileModal) closeEditProfileModal.addEventListener('click', () => editProfileModal.classList.remove('active'));

if (authForm) {
    authForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const emailInput = document.getElementById('authEmail').value.trim();
        const passwordInput = document.getElementById('authPassword').value;
        const nameInput = document.getElementById('authName').value.trim();

        const endpoint = isLoginMode ? 'api/auth.php?action=login' : 'api/auth.php?action=register';
        const payload = isLoginMode
            ? { email: emailInput, password: passwordInput }
            : { nama: nameInput, email: emailInput, password: passwordInput };

        try {
            const res = await fetch(endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const data = await res.json();

            if (data.status === 'success') {
                isUserLoggedIn = true;
                currentUser = {
                    id: data.user.id,
                    name: data.user.nama,
                    email: data.user.email,
                    avatar: data.user.foto_profil || "asset/profil_icon_noakun.png",
                    role: data.user.role
                };
                updateProfileUI();
                await loadUserDataFromServer();
                if (authModal) authModal.classList.remove('active');
                authForm.reset();
            } else {
                alert(data.message || "Gagal memproses akun.");
            }
        } catch (err) {
            alert("Terjadi kesalahan koneksi ke server PHP.");
        }
    });
}

function renderUserProfile(name) {
    const authContainer = document.querySelector('.auth-buttons');
    const savedAvatar = currentUser.avatar;
    const avatarHTML = savedAvatar
        ? `<img src="${savedAvatar}" style="width: 22px; height: 22px; border-radius: 50%; object-fit: cover;">`
        : `<i class="fa-solid fa-circle-user" style="font-size: 18px;"></i>`;

    const adminBtnHTML = currentUser.role === 'admin'
        ? `<a href="admin.php" style="display: flex; align-items: center; gap: 6px; background: #f59e0b; color: #1f2d22; padding: 8px 16px; border-radius: 20px; text-decoration: none; font-weight: 800; font-size: 14px; margin-right: 8px;"><i class="fa-solid fa-shield-halved"></i> Admin Panel</a>`
        : '';

    if (authContainer) {
        authContainer.style.display = 'flex';
        authContainer.style.alignItems = 'center';
        authContainer.innerHTML = `
            ${adminBtnHTML}
            <div class="user-profile-badge" id="topNavProfileBtn" style="display: flex; align-items: center; gap: 8px; background: #0d6e15; color: white; padding: 8px 18px; border-radius: 20px; cursor: pointer; font-weight: 700; font-size: 14px;">
                ${avatarHTML}
                <span>${name}</span>
            </div>
        `;
        document.getElementById('topNavProfileBtn')?.addEventListener('click', () => {
            editProfileModal?.classList.add('active');
        });
    }
}

// Upload & Kompres Foto Profil
const uploadAvatarInput = document.getElementById('uploadAvatarInput');
if (uploadAvatarInput) {
    uploadAvatarInput.addEventListener('change', (e) => {
        const file = e.target.files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = (event) => {
            const img = new Image();
            img.onload = () => {
                const canvas = document.createElement('canvas');
                const maxSize = 300;
                let width = img.width;
                let height = img.height;

                if (width > height && width > maxSize) {
                    height = Math.round((height * maxSize) / width);
                    width = maxSize;
                } else if (height > maxSize) {
                    width = Math.round((width * maxSize) / height);
                    height = maxSize;
                }

                canvas.width = width;
                canvas.height = height;
                canvas.getContext('2d').drawImage(img, 0, 0, width, height);

                const compressedDataUrl = canvas.toDataURL('image/jpeg', 0.8);
                const preview = document.getElementById('avatarPreviewModal');
                if (preview) preview.src = compressedDataUrl;
                currentUser.avatar = compressedDataUrl;
            };
            img.src = event.target.result;
        };
        reader.readAsDataURL(file);
    });
}

// Simpan Foto Profil ke Database MySQL
const saveAvatarBtn = document.getElementById('saveAvatarBtn');
if (saveAvatarBtn) {
    saveAvatarBtn.addEventListener('click', async () => {
        if (!isUserLoggedIn) return;
        const res = await fetch('api/auth.php?action=update_profile', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ nama: currentUser.name, foto_profil: currentUser.avatar })
        });
        const data = await res.json();
        if (data.status === 'success') {
            updateProfileUI();
            editProfileModal?.classList.remove('active');
            alert("Foto profil berhasil disimpan ke database!");
        }
    });
}

// Logout dari Session PHP
document.addEventListener('click', async (e) => {
    if (e.target && (e.target.id === 'logoutBtn' || e.target.closest('#logoutBtn'))) {
        e.preventDefault();
        await fetch('api/auth.php?action=logout');
        location.reload();
    }
});

// ================= DATABASE 6 KATEGORI SAMPAH =================
const categoryDatabase = {
    plastik: {
        title: "SAMPAH PLASTIK",
        desc: "Sampah berbahan plastik dengan jenis material dan tingkat daur ulang yang berbeda.",
        img: "asset/plastik_demo.png",
        gif: "asset/gif_sampah_rev.gif",
        qTitle: "Apa itu sampah plastik?",
        qDesc: "Sampah plastik adalah limbah yang berasal dari bahan sintetis berbasis minyak bumi. Plastik memiliki sifat kuat, ringan, dan tahan air, namun membutuhkan waktu ratusan tahun untuk terurai secara alami.",
        mTitle: "Cara mengelola sampah plastik",
        mSteps: [
            "Pastikan dalam keadaan bersih dan kering.",
            "Pisahkan berdasarkan jenis material jika diketahui (PET, PP, HDPE).",
            "Kumpulkan dan simpan di tempat yang sesuai.",
            "Setorkan ke bank sampah atau fasilitas daur ulang."
        ],
        cTitle: "Contoh sampah plastik",
        cItems: ["Botol Plastik", "Gelas Plastik", "Kantong Plastik", "Sedotan", "Toples Plastik"]
    },
    organik: {
        title: "SAMPAH ORGANIK",
        desc: "Sampah sisa makhluk hidup yang dapat terurai secara alami oleh mikroorganisme.",
        img: "asset/organik_demo.png",
        gif: "asset/gif_sampah_rev.gif",
        qTitle: "Apa itu sampah organik?",
        qDesc: "Sampah organik adalah bahan sisa makanan, buah, sayur, dan dedaunan yang mudah membusuk dan terurai kembali menjadi hara tanah.",
        mTitle: "Cara mengelola sampah organik",
        mSteps: [
            "Pisahkan dari kemasan plastik atau bahan non-organik.",
            "Cacah menjadi potongan kecil agar lebih cepat terurai.",
            "Olah menjadi kompos menggunakan komposter rumah tangga.",
            "Manfaatkan sebagai pakan maggot atau bibit pupuk tanaman."
        ],
        cTitle: "Contoh sampah organik",
        cItems: ["Sisa Buah & Sayur", "Daun Kering", "Ampas Kopi/Teh", "Cangkang Telur", "Sisa Makanan"]
    },
    kertas: {
        title: "SAMPAH KERTAS",
        desc: "Limbah buangan berbentuk lembaran, karton, atau kardus olahan serat kayu.",
        img: "asset/kertas_demo.png",
        gif: "asset/gif_sampah_rev.gif",
        qTitle: "Apa itu sampah kertas?",
        qDesc: "Sampah kertas terbuat dari pulp serat kayu. Sangat mudah didaur ulang menjadi kertas baru selama tidak terkontaminasi minyak atau air.",
        mTitle: "Cara mengelola sampah kertas",
        mSteps: [
            "Jaga kertas agar tetap kering dan tidak basah.",
            "Lepaskan staples, selotip, atau plastik pembungkus.",
            "Ratakan atau lipat kardus hingga pipih.",
            "Ikat rapi dan setorkan ke pengepul daur ulang."
        ],
        cTitle: "Contoh sampah kertas",
        cItems: ["Kertas Koran", "Kardus Kemasan", "Buku Bekas", "Brosur/Majalah", "Kotak Karton"]
    },
    kimia: {
        title: "SAMPAH KIMIA (B3)",
        desc: "Limbah bahan berbahaya dan beracun yang memerlukan penanganan khusus.",
        img: "asset/kimia_demo.png",
        gif: "asset/gif_sampah_rev.gif",
        qTitle: "Apa itu sampah kimia/B3?",
        qDesc: "Sampah B3 mengandung zat racun, korosif, atau dapat meledak yang membahayakan kesehatan manusia dan ekosistem jika dibuang sembarangan.",
        mTitle: "Cara mengelola sampah kimia",
        mSteps: [
            "Simpan terpisah dalam wadah tertutup rapat dan aman.",
            "Beri label peringatan khusus bahan berbahaya.",
            "Jangan pernah membakar atau membuangnya ke saluran air.",
            "Serahkan ke drop point B3 resmi Pemkot/faskes."
        ],
        cTitle: "Contoh sampah kimia",
        cItems: ["Baterai Bekas", "Lampu TL/Bohlam", "Botol Deterjen/Pestisida", "Obat Kadaluarsa", "Kaleng Aerosol"]
    },
    kaca: {
        title: "SAMPAH KACA",
        desc: "Limbah berupa kemasan atau benda berbahan silika yang tidak mudah rusak.",
        img: "asset/kaca_demo.png",
        gif: "asset/gif_sampah_rev.gif",
        qTitle: "Apa itu sampah kaca?",
        qDesc: "Kaca dibuat dari pasir silika yang dipanaskan. Material ini bisa didaur ulang 100% secara berulang-ulang tanpa kehilangan mutunya.",
        mTitle: "Cara mengelola sampah kaca",
        mSteps: [
            "Bilas sisa cairan di dalam botol/toples hingga bersih.",
            "Bungkus kaca pecah dengan koran tebal agar aman.",
            "Pisahkan dari jenis sampah cair atau organik.",
            "Salurkan ke bank sampah yang menerima material kaca."
        ],
        cTitle: "Contoh sampah kaca",
        cItems: ["Botol Sirup/Kecap", "Toples Kaca", "Pecahan Cermin/Gelas", "Botol Parfum", "Ampul Kaca"]
    },
    logam: {
        title: "SAMPAH LOGAM",
        desc: "Limbah berbahan dasar besi, aluminium, atau seng berkekuatan tinggi.",
        img: "asset/logam_demo.png",
        gif: "asset/gif_sampah_rev.gif",
        qTitle: "Apa itu sampah logam?",
        qDesc: "Sampah logam meliputi jenis ferus (besi) dan non-ferus (aluminium/tembaga). Memiliki nilai ekonomis daur ulang yang sangat tinggi.",
        mTitle: "Cara mengelola sampah logam",
        mSteps: [
            "Bersihkan sisa minuman atau makanan dari kaleng.",
            "Pipihkan kaleng aluminium untuk menghemat ruang simpan.",
            "Simpan di tempat kering agar tidak cepat berkarat.",
            "Jual atau setorkan ke bank sampah/pengepul logam."
        ],
        cTitle: "Contoh sampah logam",
        cItems: ["Kaleng Minuman Aluminium", "Kaleng Makanan Biskuit/Susu", "Paku/Kawat Bekas", "Seng Bekas", "Peralatan Dapur Logam"]
    }
};

const categoryModalOverlay = document.getElementById('categoryModalOverlay');
const closeCategoryModalBtn = document.getElementById('closeCategoryModal');

function openCategoryModal(catKey) {
    const data = categoryDatabase[catKey] || categoryDatabase['plastik'];
    document.getElementById('catModalTitle').textContent = data.title;
    document.getElementById('catModalDesc').textContent = data.desc;
    if (document.getElementById('catModalImg')) document.getElementById('catModalImg').src = data.img;
    document.getElementById('catQuestionTitle').textContent = data.qTitle;
    document.getElementById('catQuestionDesc').textContent = data.qDesc;
    document.getElementById('catManageTitle').textContent = data.mTitle;
    document.getElementById('catManageSteps').innerHTML = data.mSteps.map((step, i) => `<li><span>${i + 1}</span> ${step}</li>`).join('');
    document.getElementById('catContohTitle').textContent = data.cTitle;
    document.getElementById('catContohItems').innerHTML = data.cItems.map((item, i) => `<li><span>${i + 1}</span> ${item}</li>`).join('');
    if (document.getElementById('catModalGif')) document.getElementById('catModalGif').src = data.gif;
    categoryModalOverlay?.classList.add('active');
}

if (closeCategoryModalBtn) closeCategoryModalBtn.addEventListener('click', () => categoryModalOverlay?.classList.remove('active'));
if (categoryModalOverlay) {
    categoryModalOverlay.addEventListener('click', (e) => {
        if (e.target === categoryModalOverlay) categoryModalOverlay.classList.remove('active');
    });
}

const catTabBtns = document.querySelectorAll('.cat-tab-btn');
const catTabContents = document.querySelectorAll('.cat-tab-content');
catTabBtns.forEach(btn => {
    btn.addEventListener('click', function() {
        const targetTab = this.getAttribute('data-tab');
        catTabBtns.forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        catTabContents.forEach(content => {
            content.classList.toggle('active', content.id === (targetTab === 'pengertian' ? 'catTabPengertian' : 'catTabContoh'));
        });
    });
});

// ================= SYSTEM KUIS PILAH.IN (5 LEVEL + MYSQL) =================
const quizDataByLevel = {
    1: [
        { q: "1. Botol air mineral bekas umumnya terbuat dari material apa?", opts: ["A. Kaca", "B. Plastik PET", "C. Logam"], key: 1, img: "asset/plastik_demo.png" },
        { q: "2. Kulit pisang termasuk jenis sampah apa?", opts: ["A. Organik", "B. Logam", "C. Kaca"], key: 0, img: "asset/organik_demo.png" },
        { q: "3. Apa yang sebaiknya dilakukan sebelum botol plastik bekas dikumpulkan untuk didaur ulang?", opts: ["A. Diisi tanah", "B. Dibakar", "C. Dikosongkan dan dibersihkan seperlunya"], key: 2, img: "asset/plastik_demo.png" },
        { q: "4. Manakah contoh sampah kertas?", opts: ["A. Kaleng minuman", "B. Kardus bekas", "C. Kulit jeruk"], key: 1, img: "asset/kertas_demo.png" },
        { q: "5. Pecahan kaca sebaiknya ditangani dengan cara apa?", opts: ["A. Dibungkus dengan aman dan diberi tanda sebelum diserahkan", "B. Dicampur begitu saja dengan sampah lain", "C. Dipegang langsung"], key: 0, img: "asset/kaca_demo.png" },
        { q: "6. Baterai bekas sebaiknya dibuang ke mana?", opts: ["A. Tempat sampah organik", "B. Tempat sampah kertas", "C. Tempat pengumpulan limbah khusus"], key: 2, img: "asset/kimia_demo.png" },
        { q: "7. Manakah tindakan terbaik untuk pakaian layak pakai yang sudah tidak digunakan?", opts: ["A. Langsung dibakar", "B. Didonasikan kepada orang yang membutuhkan", "C. Dibuang ke sungai"], key: 1, img: "asset/plastik_demo.png" },
        { q: "8. Kaleng minuman bekas umumnya termasuk sampah jenis apa?", opts: ["A. Logam", "B. Organik", "C. Kertas"], key: 0, img: "asset/logam_demo.png" },
        { q: "9. Apa yang sebaiknya dilakukan terhadap sisa makanan yang masih aman dan layak dikonsumsi?", opts: ["A. Langsung dibuang", "B. Dicampur dengan baterai bekas", "C. Dimanfaatkan atau dibagikan agar tidak terbuang"], key: 2, img: "asset/organik_demo.png" },
        { q: "10. Mengapa kita perlu memilah sampah sebelum membuangnya?", opts: ["A. Agar semua sampah tercampur", "B. Agar sampah lebih mudah dikelola dan didaur ulang", "C. Agar sampah semakin banyak"], key: 1, img: "asset/kertas_demo.png" }
    ],
    2: [
        { q: "1. Kode daur ulang angka 1 (PETE/PET) biasanya ditemukan pada kemasan apa?", opts: ["A. Pipa PVC", "B. Botol air mineral sekali pakai", "C. Styrofoam makanan"], key: 1, img: "asset/plastik_demo.png" },
        { q: "2. Jenis sampah apa yang paling cepat terurai secara alami di tanah?", opts: ["A. Sisa sayuran dan daun kering", "B. Kantong kresek", "C. Botol kaca"], key: 0, img: "asset/organik_demo.png" },
        { q: "3. Kertas bekas yang sudah terkena tumpahan minyak atau kuah makanan sebaiknya diapakan?", opts: ["A. Dijadikan kertas daur ulang putih", "B. Dipisahkan karena sulit didaur ulang bersama kertas bersih", "C. Dibuang ke selokan"], key: 1, img: "asset/kertas_demo.png" },
        { q: "4. Apa kepanjangan dari prinsip 3R dalam pengelolaan sampah?", opts: ["A. Reduce, Reuse, Recycle", "B. Remove, Repair, Return", "C. Read, Run, Rest"], key: 0, img: "asset/plastik_demo.png" },
        { q: "5. Membawa tas belanja kain sendiri saat ke minimarket adalah contoh penerapan apa?", opts: ["A. Recycle", "B. Reduce (mengurangi sampah)", "C. Pembakaran limbah"], key: 1, img: "asset/plastik_demo.png" },
        { q: "6. Manakah benda di bawah ini yang termasuk sampah logam bernilai jual tinggi di bank sampah?", opts: ["A. Kaleng aluminium bekas minuman", "B. Ranting pohon", "C. Tisu bekas"], key: 0, img: "asset/logam_demo.png" },
        { q: "7. Mengapa botol kaca bekas sirup sebaiknya tidak dipecahkan sebelum disetor?", opts: ["A. Agar lebih berat", "B. Membahayakan petugas dan menurunkan nilai guna ulang", "C. Supaya warnanya berubah"], key: 1, img: "asset/kaca_demo.png" },
        { q: "8. Bekas kemasan obat nyamuk semprot (aerosol) termasuk kategori sampah apa?", opts: ["A. Organik basah", "B. Kertas karton", "C. Limbah B3 (Bahan Berbahaya dan Beracun)"], key: 2, img: "asset/kimia_demo.png" },
        { q: "9. Cangkang telur dan ampas kopi paling cocok diolah menjadi apa?", opts: ["A. Pupuk kompos tanaman", "B. Bahan baku kaca", "C. Bijih plastik"], key: 0, img: "asset/organik_demo.png" },
        { q: "10. Tindakan menggunakan kembali toples kaca bekas selai untuk wadah bumbu disebut?", opts: ["A. Reduce", "B. Reuse", "C. Replace"], key: 1, img: "asset/kaca_demo.png" }
    ],
    3: [
        { q: "1. Apa fungsi utama larva lalat tentara hitam (Maggot BSF) dalam pengolahan sampah?", opts: ["A. Mengurai sampah organik dengan sangat cepat", "B. Menghancurkan kaca", "C. Meleburkan logam"], key: 0, img: "asset/organik_demo.png" },
        { q: "2. Mengapa sampah organik yang tercampur di TPA bisa memicu ledakan atau kebakaran?", opts: ["A. Menghasilkan gas metana yang mudah terbakar", "B. Mengandung banyak air", "C. Terlalu dingin"], key: 0, img: "asset/organik_demo.png" },
        { q: "3. Apa itu Eco-Enzyme yang sering dibuat dari limbah rumah tangga?", opts: ["A. Cairan serbaguna hasil fermentasi kulit buah, gula, dan air", "B. Bahan bakar dari plastik", "C. Cat tembok dari kertas"], key: 0, img: "asset/organik_demo.png" },
        { q: "4. Tempat sampah berwarna merah umumnya diperuntukkan bagi sampah jenis apa?", opts: ["A. Sampah organik", "B. Sampah B3 (berbahaya dan beracun)", "C. Sampah kertas"], key: 1, img: "asset/kimia_demo.png" },
        { q: "5. Manakah yang BUKAN termasuk sampah B3 rumah tangga?", opts: ["A. Lampu neon bekas", "B. Obat kedaluwarsa", "C. Kardus mie instan"], key: 2, img: "asset/kimia_demo.png" },
        { q: "6. Apa langkah pertama sebelum menyetor kardus bekas ke bank sampah agar hemat ruang?", opts: ["A. Dibasahi air", "B. Dilipat dan dipipihkan", "C. Dipotong kecil-kecil seperti serbuk"], key: 1, img: "asset/kertas_demo.png" },
        { q: "7. Plastik jenis HDPE (kode angka 2) biasa digunakan untuk produk apa?", opts: ["A. Botol sampo dan jerigen sabun cair", "B. Gelas kaca", "C. Kaleng sarden"], key: 0, img: "asset/plastik_demo.png" },
        { q: "8. Mengapa membakar sampah plastik di pekarangan rumah sangat berbahaya?", opts: ["A. Menghasilkan gas dioksin beracun pemicu kanker", "B. Menyuburkan tanaman sekitar", "C. Membuat udara lebih segar"], key: 0, img: "asset/plastik_demo.png" },
        { q: "9. Bagaimana cara kerja Bank Sampah di lingkungan masyarakat?", opts: ["A. Menukar sampah terpilah menjadi tabungan bernilai ekonomi", "B. Tempat membakar semua sampah warga", "C. Menimbun sampah di sungai"], key: 0, img: "asset/logam_demo.png" },
        { q: "10. Dalam pembuatan kompos, daun kering dan ranting berperan sebagai sumber unsur apa?", opts: ["A. Karbon (kompos cokelat)", "B. Logam berat", "C. Plastik mikro"], key: 0, img: "asset/organik_demo.png" }
    ],
    4: [
        { q: "1. Limbah elektronik (E-Waste) seperti HP rusak dan kabel bekas berbahaya karena mengandung apa?", opts: ["A. Logam berat seperti timbal dan merkuri", "B. Vitamin dan mineral", "C. Serat selulosa"], key: 0, img: "asset/kimia_demo.png" },
        { q: "2. Apa bahaya utama mikroplastik yang mencemari laut dan sungai?", opts: ["A. Masuk ke rantai makanan ikan dan kembali dikonsumsi manusia", "B. Membuat air laut menjadi tawar", "C. Menjadi makanan sehat terumbu karang"], key: 0, img: "asset/plastik_demo.png" },
        { q: "3. Kemasan karton minuman (Tetra Pak) terdiri dari lapisan kertas, plastik, dan apa?", opts: ["A. Aluminium foil", "B. Kaca tebal", "C. Karet ban"], key: 0, img: "asset/kertas_demo.png" },
        { q: "4. Apa risiko membuang minyak jelantah (minyak goreng bekas) langsung ke wastafel?", opts: ["A. Menyumbat pipa dan mencemari ekosistem air", "B. Membersihkan saluran air", "C. Menyuburkan ikan di sungai"], key: 0, img: "asset/kimia_demo.png" },
        { q: "5. Minyak jelantah yang dikumpulkan di pengepul khusus dapat diolah kembali menjadi apa?", opts: ["A. Bahan bakar Biodiesel ramah lingkungan", "B. Minyak goreng kemasan baru", "C. Kertas HVS"], key: 0, img: "asset/kimia_demo.png" },
        { q: "6. Apa perbedaan mendasar antara daur ulang (Recycle) dan Upcycle?", opts: ["A. Upcycle mengubah sampah menjadi produk baru bernilai lebih tinggi tanpa melebur materialnya", "B. Upcycle berarti membakar sampah", "C. Tidak ada bedanya"], key: 0, img: "asset/kaca_demo.png" },
        { q: "7. Kaca cermin rumah tangga berbeda dengan botol kaca kemasan karena adanya lapisan apa?", opts: ["A. Lapisan logam tipis di bagian belakang yang sulit didaur ulang bersama botol", "B. Lapisan kertas", "C. Lapisan kayu"], key: 0, img: "asset/kaca_demo.png" },
        { q: "8. Apa fungsi lubang resapan biopori di halaman rumah?", opts: ["A. Menyerap air hujan sekaligus mengomposkan sampah organik", "B. Tempat membuang baterai bekas", "C. Tempat membakar plastik"], key: 0, img: "asset/organik_demo.png" },
        { q: "9. Masker medis sekali pakai setelah digunakan sebaiknya diapakan sebelum dibuang?", opts: ["A. Digunting/dirusak talinya dan dibungkus rapat", "B. Dicuci lalu dijual kembali", "C. Dicampur dengan sampah buah"], key: 0, img: "asset/kimia_demo.png" },
        { q: "10. Mengapa kaleng aluminium bisa didaur ulang berkali-kali tanpa kehilangan kualitasnya?", opts: ["A. Struktur logam aluminium tetap stabil saat dilebur ulang", "B. Karena terbuat dari kertas", "C. Karena mudah larut di air"], key: 0, img: "asset/logam_demo.png" }
    ],
    5: [
        { q: "1. Apa konsep utama dari Ekonomi Sirkular (Circular Economy) dalam pengelolaan sampah?", opts: ["A. Menjaga produk dan material tetap berputar digunakan selama mungkin tanpa menjadi limbah", "B. Ambil, pakai, lalu buang ke TPA", "C. Mengirim semua sampah ke luar negeri"], key: 0, img: "asset/plastik_demo.png" },
        { q: "2. Apa yang dimaksud dengan kebijakan EPR (Extended Producer Responsibility)?", opts: ["A. Tanggung jawab produsen untuk mengelola kembali kemasan produknya setelah dikonsumsi", "B. Kewajiban pembeli membakar kemasan", "C. Larangan membuat kemasan"], key: 0, img: "asset/logam_demo.png" },
        { q: "3. Dalam hierarki pengelolaan sampah, tindakan mana yang menempati urutan paling prioritas?", opts: ["A. Pencegahan timbulan sampah sejak awal (Prevent/Reduce)", "B. Penimbunan di TPA (Landfill)", "C. Pembakaran sampah"], key: 0, img: "asset/organik_demo.png" },
        { q: "4. Sampah residu adalah jenis sampah yang...", opts: ["A. Sulit didaur ulang maupun dikomposkan sehingga berakhir di pemrosesan akhir", "B. Sangat mudah membusuk dalam 1 hari", "C. Bernilai tinggi di bank sampah"], key: 0, img: "asset/plastik_demo.png" },
        { q: "5. Apa dampak positif memilah sampah sejak dari sumbernya (rumah tangga)?", opts: ["A. Mengurangi beban TPA dan menjaga kemurnian material daur ulang", "B. Menambah biaya angkut sampah", "C. Mempercepat penuhnya TPA"], key: 0, img: "asset/kertas_demo.png" },
        { q: "6. Manakah contoh penerapan gaya hidup Zero Waste yang paling tepat?", opts: ["A. Membawa botol minum isi ulang dan kotak makan sendiri setiap beraktivitas", "B. Membeli air kemasan kecil setiap jam", "C. Menggunakan sedotan plastik sekali pakai"], key: 0, img: "asset/kaca_demo.png" },
        { q: "7. Apa yang terjadi jika kertas didaur ulang terlalu sering (lebih dari 5–7 kali)?", opts: ["A. Serat selulosanya memendek sehingga kualitas kertas menurun", "B. Berubah menjadi logam", "C. Menjadi semakin tebal dan keras seperti kaca"], key: 0, img: "asset/kertas_demo.png" },
        { q: "8. Mengapa plastik jenis PVC (kode angka 3) dan PS/Styrofoam (kode angka 6) jarang diterima bank sampah?", opts: ["A. Biaya daur ulangnya tinggi dan berisiko melepaskan zat kimia berbahaya", "B. Karena terlalu berat", "C. Karena mudah larut di udara"], key: 0, img: "asset/kimia_demo.png" },
        { q: "9. Fasilitas TPS 3R di tingkat kelurahan/desa berfungsi untuk apa?", opts: ["A. Mengurangi, menggunakan kembali, dan mendaur ulang sampah sebelum dikirim ke TPA", "B. Mengumpulkan seluruh sampah kota tanpa dipilah", "C. Membuang limbah pabrik ke sungai"], key: 0, img: "asset/organik_demo.png" },
        { q: "10. Sebagai agen perubahan lingkungan, langkah paling efektif mengajak orang sekitar memilah sampah adalah?", opts: ["A. Memulai dari kebiasaan diri sendiri dan menyediakan tempat sampah terpilah yang jelas", "B. Memarahi orang tanpa memberi contoh", "C. Mencampur kembali sampah yang sudah dipilah"], key: 0, img: "asset/logam_demo.png" }
    ]
};

const bgmQuiz = new Audio('asset/backsound_game.mp3');
bgmQuiz.loop = true;
bgmQuiz.volume = 0.3;
const finishSound = new Audio('asset/finish.mp3');

let currentLevel = 1;
let currentQuestionIndex = 0;
let userScore = 0;
let quizTimer = null;
const QUESTION_TIME_LIMIT = 10;
let timeLeft = QUESTION_TIME_LIMIT;

const quizWelcomeModal = document.getElementById('quizWelcomeModal');
const closeQuizWelcomeBtn = document.getElementById('closeQuizWelcomeBtn');
const welcomeStartBtn = document.getElementById('welcomeStartBtn');
const quizFullscreenPage = document.getElementById('quizFullscreenPage');
const quizLevelSelectContainer = document.getElementById('quizLevelSelectContainer');
const quizGameContainer = document.getElementById('quizGameContainer');
const quizResultContainer = document.getElementById('quizResultContainer');
const quizLevelCloseBtn = document.getElementById('quizLevelCloseBtn');
const levelCards = document.querySelectorAll('.level-card');
const quizProgressBar = document.getElementById('quizProgressBar');
const quizQuestionImg = document.getElementById('quizQuestionImg');
const quizQuestionText = document.getElementById('quizQuestionText');
const quizOptA = document.getElementById('quizOptA');
const quizOptB = document.getElementById('quizOptB');
const quizOptC = document.getElementById('quizOptC');
const quizAnsBtns = document.querySelectorAll('.quiz-ans-btn');
const quizExitXBtn = document.getElementById('quizExitXBtn');
const quizResultCloseBtn = document.getElementById('quizResultCloseBtn');
const quizConfirmOverlay = document.getElementById('quizConfirmOverlay');
const quizConfirmYesBtn = document.getElementById('quizConfirmYesBtn');
const quizConfirmNoBtn = document.getElementById('quizConfirmNoBtn');
const quizFeedbackOverlay = document.getElementById('quizFeedbackOverlay');
const feedbackImg = document.getElementById('feedbackImg');
const feedbackTitle = document.getElementById('feedbackTitle');
const feedbackDesc = document.getElementById('feedbackDesc');
const feedbackNextBtn = document.getElementById('feedbackNextBtn');
const finalScoreVal = document.getElementById('finalScoreVal');
const quizNextLevelBtn = document.getElementById('quizNextLevelBtn');

function renderLevelCards() {
    levelCards.forEach(card => {
        const lvl = parseInt(card.getAttribute('data-level'));
        const numBox = card.querySelector('.lvl-num');
        if (lvl <= unlockedLevel) {
            card.classList.remove('locked');
            card.classList.add('active');
            card.disabled = false;
            if (numBox) numBox.textContent = lvl;
        } else {
            card.classList.add('locked');
            card.classList.remove('active');
            card.disabled = true;
            if (numBox) numBox.innerHTML = '<i class="fa-solid fa-lock"></i>';
        }
    });
}

if (closeQuizWelcomeBtn) closeQuizWelcomeBtn.addEventListener('click', () => quizWelcomeModal?.classList.remove('active'));
if (welcomeStartBtn) {
    welcomeStartBtn.addEventListener('click', () => {
        quizWelcomeModal?.classList.remove('active');
        quizFullscreenPage?.classList.add('active');
        renderLevelCards();
        if (quizLevelSelectContainer) quizLevelSelectContainer.style.display = 'block';
        if (quizGameContainer) quizGameContainer.style.display = 'none';
        if (quizResultContainer) quizResultContainer.style.display = 'none';
    });
}

if (quizLevelCloseBtn) quizLevelCloseBtn.addEventListener('click', exitQuizToHome);

levelCards.forEach(card => {
    card.addEventListener('click', function() {
        if (this.classList.contains('locked')) return;
        const levelNum = parseInt(this.getAttribute('data-level'));
        if (quizDataByLevel[levelNum]) startQuizLevel(levelNum);
    });
});

function startQuizLevel(levelNum) {
    currentLevel = levelNum;
    if (quizLevelSelectContainer) quizLevelSelectContainer.style.display = 'none';
    if (quizGameContainer) quizGameContainer.style.display = 'flex';
    currentQuestionIndex = 0;
    userScore = 0;
    bgmQuiz.currentTime = 0;
    bgmQuiz.play().catch(() => {});
    loadQuestion();
}

function loadQuestion() {
    clearInterval(quizTimer);
    const questions = quizDataByLevel[currentLevel];
    const qData = questions[currentQuestionIndex];
    if (quizQuestionText) quizQuestionText.textContent = qData.q;
    if (quizOptA) quizOptA.textContent = qData.opts[0];
    if (quizOptB) quizOptB.textContent = qData.opts[1];
    if (quizOptC) quizOptC.textContent = qData.opts[2];
    if (quizQuestionImg) quizQuestionImg.src = qData.img;

    timeLeft = QUESTION_TIME_LIMIT;
    updateProgressBar();
    quizTimer = setInterval(() => {
        timeLeft -= 0.1;
        updateProgressBar();
        if (timeLeft <= 0) {
            clearInterval(quizTimer);
            handleAnswer(-1);
        }
    }, 100);
}

function updateProgressBar() {
    if (quizProgressBar) {
        const percentage = (timeLeft / QUESTION_TIME_LIMIT) * 100;
        quizProgressBar.style.width = `${Math.max(0, percentage)}%`;
    }
}

quizAnsBtns.forEach(btn => {
    btn.addEventListener('click', function() {
        clearInterval(quizTimer);
        handleAnswer(parseInt(this.getAttribute('data-ans')));
    });
});

function handleAnswer(selectedIndex) {
    const questions = quizDataByLevel[currentLevel];
    const qData = questions[currentQuestionIndex];
    const isCorrect = (selectedIndex === qData.key);

    if (isCorrect) {
        userScore += 10;
        feedbackImg.src = "asset/jawaban_benar.png";
        feedbackTitle.textContent = "Hore, Jawaban Kamu Benar!";
        feedbackTitle.style.color = "#1a7a21";
        feedbackDesc.textContent = "Pengetahuanmu mantap! Pertahankan dan lanjut ke soal berikutnya.";
    } else {
        feedbackImg.src = "asset/jawaban_salah.png";
        feedbackTitle.textContent = "Waduh, Jawaban Kamu Kurang Tepat!";
        feedbackTitle.style.color = "#d9534f";
        const correctText = qData.opts[qData.key];
        feedbackDesc.textContent = selectedIndex === -1
            ? `Waktu habis! Jawaban yang benar adalah: ${correctText}`
            : `Jawaban yang benar adalah: ${correctText}`;
    }
    quizFeedbackOverlay?.classList.add('active');
}

if (feedbackNextBtn) {
    feedbackNextBtn.addEventListener('click', () => {
        quizFeedbackOverlay?.classList.remove('active');
        const questions = quizDataByLevel[currentLevel];
        currentQuestionIndex++;
        if (currentQuestionIndex < questions.length) loadQuestion();
        else finishQuiz();
    });
}

async function finishQuiz() {
    clearInterval(quizTimer);
    bgmQuiz.pause();
    bgmQuiz.currentTime = 0;
    finishSound.currentTime = 0;
    finishSound.play().catch(() => {});

    // Simpan skor & buka level berikutnya ke MySQL
    if (isUserLoggedIn) {
        await fetch('api/user_data.php?action=save_quiz', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ level: currentLevel, score: userScore })
        });
        await loadUserDataFromServer();
    }

    if (quizNextLevelBtn) {
        quizNextLevelBtn.textContent = "Pilih Level";
        quizNextLevelBtn.style.display = 'inline-block';
        quizNextLevelBtn.onclick = () => {
            if (quizResultContainer) quizResultContainer.style.display = 'none';
            if (quizGameContainer) quizGameContainer.style.display = 'none';
            if (quizLevelSelectContainer) quizLevelSelectContainer.style.display = 'block';
            renderLevelCards();
        };
    }

    if (quizGameContainer) quizGameContainer.style.display = 'none';
    if (quizResultContainer) quizResultContainer.style.display = 'flex';
    if (finalScoreVal) finalScoreVal.textContent = userScore;
}

if (quizExitXBtn) quizExitXBtn.addEventListener('click', () => quizConfirmOverlay?.classList.add('active'));
if (quizConfirmNoBtn) quizConfirmNoBtn.addEventListener('click', () => quizConfirmOverlay?.classList.remove('active'));
if (quizConfirmYesBtn) quizConfirmYesBtn.addEventListener('click', () => { quizConfirmOverlay?.classList.remove('active'); exitQuizToHome(); });
if (quizResultCloseBtn) quizResultCloseBtn.addEventListener('click', exitQuizToHome);

function exitQuizToHome() {
    clearInterval(quizTimer);
    bgmQuiz.pause();
    bgmQuiz.currentTime = 0;
    quizFullscreenPage?.classList.remove('active');
}

// ================= INISIALISASI SAAT HALAMAN DIBUKA =================
document.addEventListener('DOMContentLoaded', async () => {
    await loadMasterDataFromDB();
    await syncUserFromServer();
    renderLevelCards();

    // Kategori Sampah
    document.querySelectorAll('.category-card').forEach(btn => {
        btn.addEventListener('click', function() {
            const btnText = this.innerText.toLowerCase();
            let selectedCategory = 'plastik';
            if (btnText.includes('organik')) selectedCategory = 'organik';
            else if (btnText.includes('kertas')) selectedCategory = 'kertas';
            else if (btnText.includes('kimia')) selectedCategory = 'kimia';
            else if (btnText.includes('kaca')) selectedCategory = 'kaca';
            else if (btnText.includes('logam')) selectedCategory = 'logam';
            openCategoryModal(selectedCategory);
        });
    });

    // Tombol Kuis Sidebar
    document.getElementById('sidebarQuizBtn')?.addEventListener('click', (e) => {
        e.preventDefault();
        if (!isUserLoggedIn) {
            document.getElementById('loginBtn')?.click();
            return;
        }
        quizWelcomeModal?.classList.add('active');
    });

    // Riwayat Pencarian
    const historyModal = document.getElementById('historyModal');
    const closeHistoryBtn = document.getElementById('closeHistoryBtn');
    const clearHistoryBtn = document.getElementById('clearHistoryBtn');
    const historyList = document.getElementById('historyList');

    function renderHistory() {
        if (!historyList) return;
        historyList.innerHTML = '';
        if (searchHistory.length === 0) {
            historyList.innerHTML = '<div class="history-empty">Belum ada riwayat pencarian.</div>';
            return;
        }
        searchHistory.forEach((item) => {
            const itemDiv = document.createElement('div');
            itemDiv.className = 'history-item';
            itemDiv.innerHTML = `<span>${item}</span><i class="fa-regular fa-clock"></i>`;
            itemDiv.addEventListener('click', () => {
                historyModal?.classList.remove('active');
                openTrashDetail(item);
            });
            historyList.appendChild(itemDiv);
        });
    }

    const sidebarHistoryBtn = Array.from(document.querySelectorAll('.menu-item'))
        .find(el => el.textContent.trim().includes('Riwayat'));

    if (sidebarHistoryBtn) {
        sidebarHistoryBtn.addEventListener('click', (e) => {
            e.preventDefault();
            if (!isUserLoggedIn) {
                document.getElementById('loginBtn')?.click();
                return;
            }
            renderHistory();
            historyModal?.classList.add('active');
        });
    }

    closeHistoryBtn?.addEventListener('click', () => historyModal?.classList.remove('active'));
    historyModal?.addEventListener('click', (e) => { if (e.target === historyModal) historyModal.classList.remove('active'); });

    clearHistoryBtn?.addEventListener('click', async () => {
        if (isUserLoggedIn) {
            await fetch('api/user_data.php?action=delete_history', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ keyword: 'ALL' })
            });
            searchHistory = [];
            renderHistory();
        }
    });

    // Peta GPS Dinamis
    const googleMapsFrame = document.getElementById('googleMapsFrame');
    if (googleMapsFrame) {
        const mapStatusText = document.getElementById('mapStatusText');
        const refreshLocationBtn = document.getElementById('refreshLocationBtn');
        let lastLat = null, lastLng = null;

        function muatPeta(lat, lng) {
            const latFixed = lat.toFixed(6), lngFixed = lng.toFixed(6);
            googleMapsFrame.src = `https://maps.google.com/maps?q=Bank+Sampah+TPS&ll=${latFixed},${lngFixed}&z=14&output=embed`;
            if (mapStatusText) mapStatusText.textContent = `Menampilkan Bank Sampah & TPS asli di sekitar lokasi Anda (${latFixed}, ${lngFixed})`;
        }

        function mulaiPantauLokasi() {
            if (!navigator.geolocation) return;
            navigator.geolocation.watchPosition(
                (pos) => {
                    const lat = pos.coords.latitude, lng = pos.coords.longitude;
                    if (lastLat === null || Math.abs(lat - lastLat) > 0.001 || Math.abs(lng - lastLng) > 0.001) {
                        lastLat = lat; lastLng = lng;
                        muatPeta(lat, lng);
                    }
                },
                () => {
                    if (mapStatusText) mapStatusText.textContent = "Izin lokasi nonaktif. Aktifkan GPS browser lalu klik 'Lokasi Saya'.";
                },
                { enableHighAccuracy: true, maximumAge: 5000, timeout: 10000 }
            );
        }
        mulaiPantauLokasi();
        refreshLocationBtn?.addEventListener('click', () => { lastLat = null; lastLng = null; mulaiPantauLokasi(); });
    }

    // Modal Menu Profil
    document.getElementById('openEditProfileBtn')?.addEventListener('click', () => {
        if (!isUserLoggedIn) {
            document.getElementById('loginBtn')?.click();
            return;
        }
        editProfileModal?.classList.add('active');
    });

    document.getElementById('btnStatistik')?.addEventListener('click', () => document.getElementById('modalStatistik')?.classList.add('active'));
    document.getElementById('btnFavorite')?.addEventListener('click', () => document.getElementById('modalFavorite')?.classList.add('active'));
   document.getElementById('btnNotifikasi')?.addEventListener('click', async () => {
    const modal = document.getElementById('modalNotifikasi');
    modal?.classList.add('active');

    const targetBox = modal?.querySelector('.empty-state-content');
    if (!targetBox) return;

    targetBox.innerHTML = '<p style="color: #6b7280; padding: 12px 0;">Memuat notifikasi...</p>';

    try {
        const res = await fetch('api/notifications.php?action=get');
        const json = await res.json();
        console.log('NOTIF RESPONSE:', json);

        const items = Array.isArray(json.data) ? json.data : [];

        if (!items.length) {
            targetBox.innerHTML = `
                <i class="fa-solid fa-bell-slash empty-icon"></i>
                <p>Belum Ada Notifikasi</p>
            `;
            return;
        }

        targetBox.innerHTML = `
            <div style="max-height: 320px; overflow-y: auto; width: 100%; text-align: left; padding-right: 4px;">
                ${items.map(n => `
                    <div style="padding: 12px; border: 1px solid #e5e7eb; border-radius: 10px; margin-bottom: 10px; background: #f9fafb;">
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                            <span style="font-size: 11px; font-weight: 800; text-transform: uppercase; background: #e6f4ea; color: #0d6e15; padding: 2px 8px; border-radius: 999px;">${n.type || 'info'}</span>
                            <span style="font-size: 11px; color: #9ca3af;">${n.created_at || ''}</span>
                        </div>
                        <div style="font-weight: 700; color: #111827; margin-top: 6px; font-size: 14px;">${n.title || ''}</div>
                        <div style="color: #374151; margin-top: 3px; font-size: 13px;">${n.message || ''}</div>
                    </div>
                `).join('')}
            </div>
        `;
    } catch (err) {
        console.error('Gagal memuat notifikasi:', err);
        targetBox.innerHTML = '<p style="color: #dc2626; padding: 12px 0;">Gagal memuat notifikasi.</p>';
    }
});
    document.getElementById('btnAbout')?.addEventListener('click', () => document.getElementById('modalAbout')?.classList.add('active'));

    document.querySelectorAll('.closeProfileModal').forEach(btn => {
        btn.addEventListener('click', () => btn.closest('.modal-overlay')?.classList.remove('active'));
    });

    ['modalStatistik', 'modalFavorite', 'modalNotifikasi', 'modalAbout', 'editProfileModal'].forEach(id => {
        const el = document.getElementById(id);
        el?.addEventListener('click', (e) => { if (e.target === el) el.classList.remove('active'); });
    });
});

// ================= SINKRONISASI DATA MASTER DARI MYSQL =================
async function loadMasterDataFromDB() {
    try {
        // 1. Ambil Data Sampah dari api/master_data.php?action=get_waste
        const wasteRes = await fetch('api/master_data.php?action=get_waste');
        const wasteJson = await wasteRes.json();
        if (wasteJson.status === 'success' && Array.isArray(wasteJson.data) && wasteJson.data.length > 0) {
            wasteJson.data.forEach(item => {
                let parsedSteps = [];
                try {
                    parsedSteps = JSON.parse(item.steps);
                } catch (e) {
                    parsedSteps = item.steps ? item.steps.split(',') : [];
                }
                wasteDetailDatabase[item.name] = {
                    material: item.material,
                    desc: item.description,
                    statusTitle: item.status_title,
                    statusDesc: item.status_desc,
                    img: item.image_url,
                    steps: parsedSteps
                };
            });
        }

        // 2. Ambil Soal Kuis dari api/master_data.php?action=get_quiz
        const quizRes = await fetch('api/master_data.php?action=get_quiz');
        const quizJson = await quizRes.json();
        if (quizJson.status === 'success' && Array.isArray(quizJson.data) && quizJson.data.length > 0) {
            const grouped = { 1: [], 2: [], 3: [], 4: [], 5: [] };
            const keyMap = { 'A': 0, 'B': 1, 'C': 2, 'D': 3 };

            quizJson.data.forEach(q => {
                const lvl = parseInt(q.level);
                if (!grouped[lvl]) grouped[lvl] = [];
                const opts = [q.option_a, q.option_b, q.option_c];
                if (q.option_d && q.option_d.trim() !== '') opts.push(q.option_d);

                grouped[lvl].push({
                    q: q.question,
                    opts: opts,
                    key: keyMap[q.correct_answer] ?? 0,
                    img: q.image_url || 'asset/plastik_demo.png'
                });
            });

            Object.keys(grouped).forEach(lvl => {
                if (grouped[lvl].length > 0) quizDataByLevel[lvl] = grouped[lvl];
            });
        }
    } catch (err) {
        console.warn("Gagal memuat master data dari DB, menggunakan fallback lokal:", err);
    }
}

function initUserNotifications() {
    const authContainer = document.querySelector('.auth-buttons');
    if (!authContainer || document.getElementById('notifBellBtn')) return;

    const bellWrapper = document.createElement('div');
    bellWrapper.style.position = 'relative';
    bellWrapper.style.marginRight = '8px';
    bellWrapper.innerHTML = `
        <button type="button" id="notifBellBtn" style="position: relative; background: #fff; color: #0d6e15; border: none; width: 38px; height: 38px; border-radius: 50%; cursor: pointer; font-size: 16px; display: flex; align-items: center; justify-content: center;">
            <i class="fa-solid fa-bell"></i>
            <span id="notifBadge" style="display: none; position: absolute; top: -3px; right: -3px; background: #dc2626; color: #fff; font-size: 10px; font-weight: 800; padding: 2px 5px; border-radius: 999px;">0</span>
        </button>
        <div id="notifDropdown" style="display: none; position: absolute; right: 0; top: 46px; width: 300px; max-height: 340px; overflow-y: auto; background: #fff; color: #1f2937; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.18); padding: 12px; z-index: 999;">
            <div style="font-weight: 800; margin-bottom: 8px; border-bottom: 1px solid #f3f4f6; padding-bottom: 6px;">Notifikasi</div>
            <div id="notifDropdownList" style="font-size: 13px;">Memuat...</div>
        </div>
    `;
    authContainer.prepend(bellWrapper);

    const bellBtn = document.getElementById('notifBellBtn');
    const dropdown = document.getElementById('notifDropdown');
    const badge = document.getElementById('notifBadge');
    const listEl = document.getElementById('notifDropdownList');

    bellBtn.addEventListener('click', async (e) => {
        e.stopPropagation();
        const isOpen = dropdown.style.display === 'block';
        dropdown.style.display = isOpen ? 'none' : 'block';
        if (!isOpen) {
            badge.style.display = 'none';
            const res = await fetch('api/notifications.php?action=get');
            const json = await res.json();
            const items = json.data || [];
            listEl.innerHTML = items.length
                ? items.map(n => `
                    <div style="padding: 8px; border-bottom: 1px solid #f3f4f6;">
                        <div style="font-weight: 700; color: #0d6e15;">${n.title}</div>
                        <div style="margin-top: 2px; color: #374151;">${n.message}</div>
                    </div>
                `).join('')
                : '<p style="color: #6b7280; margin: 6px 0;">Belum ada notifikasi.</p>';
        }
    });

    document.addEventListener('click', () => {
        dropdown.style.display = 'none';
    });

    fetch('api/notifications.php?action=get')
        .then(r => r.json())
        .then(json => {
            const count = (json.data || []).length;
            if (count > 0) {
                badge.textContent = count;
                badge.style.display = 'inline-block';
            }
        })
        .catch(() => {});
}

document.addEventListener('DOMContentLoaded', () => {
    initUserNotifications();
});

