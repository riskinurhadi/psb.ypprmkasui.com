<?php
session_start();

// Cek apakah admin sudah login
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit;
}

require_once '../config.php';
require_once '../periode_helper.php';
$conn->set_charset("utf8mb4");

$ta = get_selected_tahun_ajaran($conn);
$ta_p = $ta['sql_cond_p'];
$ta_bare = $ta['sql_cond_bare'];

$nama_lengkap = $_SESSION['nama_lengkap'];
$role = $_SESSION['role'];
$username = $_SESSION['username'] ?? '';

// ==========================================
// MENGAMBIL DATA STATISTIK UNTUK DASHBOARD
// ==========================================
$q_total = $conn->query("SELECT COUNT(*) as t FROM pendaftaran WHERE $ta_bare")->fetch_assoc()['t'] ?? 0;
$q_l = $conn->query("SELECT COUNT(*) as t FROM pendaftaran p JOIN data_diri d ON p.id = d.pendaftaran_id WHERE $ta_p AND d.jenis_kelamin = 'Laki-laki'")->fetch_assoc()['t'] ?? 0;
$q_p = $conn->query("SELECT COUNT(*) as t FROM pendaftaran p JOIN data_diri d ON p.id = d.pendaftaran_id WHERE $ta_p AND d.jenis_kelamin = 'Perempuan'")->fetch_assoc()['t'] ?? 0;
$q_menunggu = $conn->query("SELECT COUNT(*) as t FROM pendaftaran WHERE $ta_bare AND status_pendaftaran = 'Menunggu Verifikasi'")->fetch_assoc()['t'] ?? 0;

// Mengambil 5 pendaftar terbaru
$recent_regs = $conn->query("SELECT p.no_pendaftaran, d.nama_lengkap, p.pilihan_sekolah, p.created_at, p.status_pendaftaran FROM pendaftaran p JOIN data_diri d ON p.id = d.pendaftaran_id WHERE $ta_p ORDER BY p.created_at DESC LIMIT 5");

// Mengecek jumlah notifikasi belum dibaca (Khusus Developer/Super Admin)
$unread = 0;
if ($role == 'Developer' || $role == 'Super Admin') {
    $q_unread = $conn->query("SELECT COUNT(*) as t FROM system_logs WHERE status_baca = 'Unread'");
    if ($q_unread) $unread = $q_unread->fetch_assoc()['t'];
}

// Mengambil Foto Profil Admin
$foto_path = "https://ui-avatars.com/api/?name=" . urlencode($nama_lengkap) . "&background=1e293b&color=fff&rounded=true";
$q_foto = $conn->query("SELECT foto_profil FROM users WHERE username = '$username'");
if ($q_foto && $q_foto->num_rows > 0) {
    $user_data = $q_foto->fetch_assoc();
    if(!empty($user_data['foto_profil']) && file_exists('../'.$user_data['foto_profil'])) {
        $foto_path = '../' . $user_data['foto_profil'];
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - PSB RM</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">

    <style>
        /* =========================================
           CSS VARIABLES UNTUK DARK MODE & LIGHT MODE
           ========================================= */
        :root {
            --primary-green: #0da15b; 
            --light-green: #e8f5e9;
            --bg-body: #f4f7fa;
            --bg-card: #ffffff;
            --text-dark: #1e293b;
            --text-muted: #64748b;
            --border-color: #f1f5f9;
            --support-blue: #2563eb; 
            --shadow-sm: 0 4px 15px rgba(0,0,0,0.02);
        }

        /* TEMA GELAP (DARK MODE) */
        [data-theme="dark"] {
            --bg-body: #0f172a;
            --bg-card: #1e293b;
            --text-dark: #f8fafc;
            --text-muted: #94a3b8;
            --border-color: #334155;
            --light-green: #064e3b;
            --shadow-sm: 0 4px 15px rgba(0,0,0,0.2);
        }

        body {
            font-family: 'Poppins', sans-serif;
            background-color: var(--bg-body);
            color: var(--text-dark);
            font-size: 0.9rem;
            transition: background-color 0.3s ease, color 0.3s ease;
        }

        /* Topbar & Cards */
        .topbar-card {
            background: var(--bg-card);
            border-radius: 15px;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 15px 25px;
            margin-bottom: 25px;
            transition: all 0.3s ease;
        }

        .card-custom {
            background: var(--bg-card);
            border-radius: 20px;
            border: 1px solid var(--border-color);
            box-shadow: var(--shadow-sm);
            padding: 30px;
            transition: all 0.3s ease;
        }

        .welcome-card {
            background: linear-gradient(135deg, var(--primary-green) 0%, #087d46 100%);
            border-radius: 20px;
            padding: 35px 40px;
            color: white;
            box-shadow: 0 10px 25px rgba(13, 161, 91, 0.2);
            position: relative;
            overflow: hidden;
            margin-bottom: 25px;
        }

        .welcome-card::after {
            content: '\f19d';
            font-family: 'Font Awesome 5 Free';
            font-weight: 900;
            position: absolute;
            right: -20px;
            bottom: -30px;
            font-size: 150px;
            opacity: 0.1;
            transform: rotate(-15deg);
        }

        /* Stat Cards */
        .stat-card {
            background: var(--bg-card);
            border-radius: 20px;
            border: 1px solid var(--border-color);
            box-shadow: var(--shadow-sm);
            padding: 25px;
            height: 100%;
            display: flex;
            align-items: center;
            gap: 20px;
            transition: transform 0.3s, background-color 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            border-color: var(--primary-green);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
        }

        /* List Items */
        .list-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 18px 20px;
            border: 1px solid var(--border-color);
            border-radius: 15px;
            margin-bottom: 15px;
            transition: all 0.3s;
            background-color: var(--bg-card);
        }

        .list-item:hover {
            border-color: var(--primary-green);
            box-shadow: 0 4px 12px rgba(0,0,0,0.03);
        }

        .list-icon {
            width: 45px;
            height: 45px;
            border-radius: 12px;
            background-color: var(--light-green);
            color: var(--primary-green);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }

        /* Dropdown Profil */
        .dropdown-menu-custom {
            background-color: var(--bg-card);
            border: 1px solid var(--border-color);
            box-shadow: 0 5px 25px rgba(0,0,0,0.1);
            border-radius: 12px;
            padding: 10px 0;
        }
    </style>
    
    <script>
        // Mencegah Flash Layar Putih (FOUC) saat halaman dimuat
        if (localStorage.getItem('theme') === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
        }
    </script>
</head>
<body>

<div class="admin-wrapper" style="display: flex;">
    <?php include 'sidebar.php'; ?>

    <div class="main-content" style="flex-grow: 1; padding: 30px;">
        
        <!-- TOPBAR -->
        <div class="topbar-card">
            <div class="d-flex align-items-center">
                <button class="btn d-md-none me-3 shadow-sm" id="sidebarToggle" style="border-radius: 10px; background: var(--bg-body); border: 1px solid var(--border-color); color: var(--text-dark);">
                    <i class="fas fa-bars"></i>
                </button>
                <div>
                    <h5 class="fw-bold m-0" style="color: var(--text-dark);">Dashboard Utama</h5>
                    <p class="m-0" style="font-size: 0.8rem; color: var(--text-muted);">Ringkasan data penerimaan santri baru.</p>
                </div>
            </div>
            
            <div class="d-flex text-end align-items-center dropdown">
                
                <!-- TOMBOL DARK MODE -->
                <button class="btn me-2 me-md-3 shadow-sm rounded-circle d-flex align-items-center justify-content-center" id="themeToggle" style="width: 45px; height: 45px; border: 1px solid var(--border-color); background: var(--bg-body); transition: 0.3s;">
                    <i class="fas fa-moon" style="color: var(--text-dark);" id="themeIcon"></i>
                </button>

                <!-- FITUR NOTIFIKASI KHUSUS SUPER ADMIN & DEVELOPER -->
                <?php if($role == 'Developer' || $role == 'Super Admin'): ?>
                <a href="notifikasi.php" class="position-relative me-3 me-md-4" title="Pusat Notifikasi" style="text-decoration: none;">
                    <div style="background: var(--bg-body); width: 45px; height: 45px; border-radius: 50%; display: flex; align-items: center; justify-content: center; transition: 0.3s; border: 1px solid var(--border-color);" onmouseover="this.style.filter='brightness(0.95)'" onmouseout="this.style.filter='none'">
                        <i class="fas fa-bell fs-5" style="color: var(--text-muted);"></i>
                        <?php if($unread > 0): ?>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger border border-light" style="font-size: 0.65rem;">
                                <?= $unread ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </a>
                <?php endif; ?>

                <div class="d-none d-md-block me-3">
                    <div class="fw-bold" style="font-size: 0.95rem; color: var(--text-dark);"><?= htmlspecialchars($nama_lengkap) ?></div>
                    <div class="text-muted" style="font-size: 0.8rem;"><?= htmlspecialchars($role) ?></div>
                </div>
                
                <!-- Dropdown Profil -->
                <div data-bs-toggle="dropdown" aria-expanded="false" style="cursor: pointer;">
                    <img src="<?= $foto_path ?>" alt="Avatar" width="45" height="45" style="border-radius: 50%; object-fit: cover; box-shadow: 0 2px 5px rgba(0,0,0,0.1); border: 2px solid var(--border-color);">
                </div>
                <ul class="dropdown-menu dropdown-menu-end dropdown-menu-custom mt-2 shadow">
                    <li><a class="dropdown-item py-2" href="profil.php" style="color: var(--text-dark);"><i class="fas fa-user-circle me-2 text-muted"></i> Profil Saya</a></li>
                    <li><hr class="dropdown-divider" style="border-color: var(--border-color);"></li>
                    <li><a class="dropdown-item py-2 text-danger" href="#" onclick="konfirmasiLogout(event)"><i class="fas fa-sign-out-alt me-2"></i> Keluar</a></li>
                </ul>
            </div>
        </div>

        <!-- KARTU SELAMAT DATANG -->
        <div class="welcome-card">
            <div class="mb-2 d-flex flex-wrap align-items-center gap-2">
                <span class="badge rounded-pill px-3 py-1" style="background: rgba(255,255,255,0.2); color: #ffffff; font-weight: 600; font-size: 0.78rem;">
                    <i class="fas fa-layer-group me-1"></i> Cluster: TA <?= htmlspecialchars($ta['nama_tahun']) ?>
                </span>
                <?php if ($ta['is_archive']): ?>
                    <span class="badge rounded-pill bg-warning text-dark px-3 py-1" style="font-size: 0.75rem;">
                        <i class="fas fa-archive me-1"></i> Mode Arsip (Santri Lama)
                    </span>
                <?php elseif ($ta['mode'] === 'all'): ?>
                    <span class="badge rounded-pill bg-info text-dark px-3 py-1" style="font-size: 0.75rem;">
                        <i class="fas fa-globe me-1"></i> Gabungan Semua Periode
                    </span>
                <?php else: ?>
                    <span class="badge rounded-pill bg-light text-success px-3 py-1" style="font-size: 0.75rem;">
                        <i class="fas fa-check-circle me-1"></i> Periode Aktif (Santri Baru)
                    </span>
                <?php endif; ?>
            </div>
            <h3 class="fw-bold mb-2">Selamat datang, <?= htmlspecialchars($nama_lengkap) ?>! 👋</h3>
            <p class="mb-0" style="font-size: 0.95rem; opacity: 0.9; max-width: 600px;">
                Ini adalah pusat kendali sistem penerimaan santri baru. Anda memiliki akses sebagai <strong><?= htmlspecialchars($role) ?></strong>. Silakan pantau pendaftar terbaru dan kelola data operasional dari sini.
            </p>
        </div>

        <!-- KARTU STATISTIK -->
        <div class="row g-4 mb-4">
            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: rgba(13, 161, 91, 0.1); color: var(--primary-green);">
                        <i class="fas fa-users"></i>
                    </div>
                    <div>
                        <p class="m-0" style="font-size: 0.85rem; color: var(--text-muted);">Total Pendaftar</p>
                        <h3 class="fw-bold m-0" style="color: var(--text-dark);"><?= $q_total ?> <span style="font-size: 0.9rem; font-weight: 500; color: var(--text-muted);">Santri</span></h3>
                    </div>
                </div>
            </div>
            
            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: rgba(59, 130, 246, 0.1); color: #3b82f6;">
                        <i class="fas fa-male"></i>
                    </div>
                    <div>
                        <p class="m-0" style="font-size: 0.85rem; color: var(--text-muted);">Pendaftar Putra</p>
                        <h3 class="fw-bold m-0" style="color: var(--text-dark);"><?= $q_l ?> <span style="font-size: 0.9rem; font-weight: 500; color: var(--text-muted);">Santri</span></h3>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: rgba(236, 72, 153, 0.1); color: #ec4899;">
                        <i class="fas fa-female"></i>
                    </div>
                    <div>
                        <p class="m-0" style="font-size: 0.85rem; color: var(--text-muted);">Pendaftar Putri</p>
                        <h3 class="fw-bold m-0" style="color: var(--text-dark);"><?= $q_p ?> <span style="font-size: 0.9rem; font-weight: 500; color: var(--text-muted);">Santri</span></h3>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: rgba(245, 158, 11, 0.1); color: #f59e0b;">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div>
                        <p class="m-0" style="font-size: 0.85rem; color: var(--text-muted);">Menunggu Verifikasi</p>
                        <h3 class="fw-bold m-0" style="color: var(--text-dark);"><?= $q_menunggu ?> <span style="font-size: 0.9rem; font-weight: 500; color: var(--text-muted);">Berkas</span></h3>
                    </div>
                </div>
            </div>
        </div>

        <!-- ROW BAWAH -->
        <div class="row g-4">
            
            <!-- PENDAFTAR TERBARU -->
            <div class="col-lg-8">
                <div class="card-custom h-100">
                    <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-4" style="border-color: var(--border-color) !important;">
                        <h5 class="fw-bold m-0" style="color: var(--text-dark);"><i class="fas fa-list-ul me-2 text-primary-green" style="color: var(--primary-green);"></i> Pendaftar Terbaru</h5>
                        <?php if ($role == 'Developer' || $role == 'Super Admin' || $role == 'Admin Pendaftaran') : ?>
                            <a href="data_pendaftar.php" class="btn btn-sm btn-light rounded-pill px-3" style="background: var(--bg-body); border: 1px solid var(--border-color); color: var(--text-dark);">Lihat Semua</a>
                        <?php endif; ?>
                    </div>

                    <?php 
                    if ($recent_regs && $recent_regs->num_rows > 0) {
                        while ($recent = $recent_regs->fetch_assoc()) {
                            // Menentukan warna badge berdasarkan status
                            $b_color = "bg-warning text-dark";
                            if($recent['status_pendaftaran'] == 'Lengkap' || $recent['status_pendaftaran'] == 'Lulus') $b_color = "bg-success text-white";
                            if($recent['status_pendaftaran'] == 'Belum Lengkap' || $recent['status_pendaftaran'] == 'Tidak Lulus') $b_color = "bg-danger text-white";
                    ?>
                        <div class="list-item">
                            <div class="list-icon">
                                <i class="fas fa-user"></i>
                            </div>
                            <div class="flex-grow-1">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div class="fw-bold" style="font-size: 0.95rem; color: var(--text-dark);"><?= htmlspecialchars($recent['nama_lengkap']) ?></div>
                                    <span class="badge rounded-pill <?= $b_color ?>" style="font-size: 0.7rem; font-weight: 500;"><?= $recent['status_pendaftaran'] ?></span>
                                </div>
                                <div class="d-flex justify-content-between mt-1">
                                    <div style="font-size: 0.8rem; color: var(--text-muted);"><i class="fas fa-graduation-cap me-1"></i> <?= htmlspecialchars($recent['pilihan_sekolah']) ?> &nbsp;|&nbsp; <i class="fas fa-hashtag me-1"></i> <?= htmlspecialchars($recent['no_pendaftaran']) ?></div>
                                    <div style="font-size: 0.75rem; color: var(--text-muted);"><i class="far fa-clock me-1"></i> <?= date('d M Y', strtotime($recent['created_at'])) ?></div>
                                </div>
                            </div>
                        </div>
                    <?php 
                        }
                    } else {
                        echo "<div class='text-center py-4' style='color: var(--text-muted);'>Belum ada data pendaftar.</div>";
                    }
                    ?>
                </div>
            </div>

            <!-- STATUS SISTEM -->
            <div class="col-lg-4">
                <div class="card-custom h-100">
                    <h5 class="fw-bold border-bottom pb-3 mb-4" style="color: var(--text-dark); border-color: var(--border-color) !important;"><i class="fas fa-server me-2" style="color: var(--primary-green);"></i> Status Sistem</h5>
                    
                    <div class="list-item">
                        <div class="list-icon" style="background-color: rgba(13, 161, 91, 0.1);"><i class="fas fa-database" style="color: var(--primary-green);"></i></div>
                        <div>
                            <div class="fw-bold" style="font-size: 0.95rem; color: var(--text-dark);">Koneksi Database</div>
                            <div style="font-size: 0.8rem; color: var(--primary-green); font-weight: 500;"><i class="fas fa-check-circle me-1"></i> Terhubung (Stabil)</div>
                        </div>
                    </div>

                    <div class="list-item">
                        <div class="list-icon" style="background-color: rgba(59, 130, 246, 0.1);"><i class="fas fa-newspaper" style="color: #3b82f6;"></i></div>
                        <div>
                            <div class="fw-bold" style="font-size: 0.95rem; color: var(--text-dark);">Sistem Pendaftaran</div>
                            <div style="font-size: 0.8rem; color: #3b82f6; font-weight: 500;">Berjalan Online</div>
                        </div>
                    </div>

                    <div class="list-item border-0 shadow-none pb-0" style="background: transparent;">
                        <div class="w-100 text-center">
                            <p class="m-0" style="font-size: 0.75rem; color: var(--text-muted);">Sistem Informasi Manajemen PSB<br>Pondok Pesantren Raudlatul Muta'allimin</p>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<script>
    // =========================================
    // FUNGSI DARK MODE TOGGLE (Simpan di LocalStorage)
    // =========================================
    const themeToggle = document.getElementById('themeToggle');
    const themeIcon = document.getElementById('themeIcon');
    
    // Set ikon saat pertama dimuat berdasarkan LocalStorage
    if (localStorage.getItem('theme') === 'dark') {
        themeIcon.classList.replace('fa-moon', 'fa-sun');
        themeIcon.classList.replace('text-dark', 'text-warning');
        themeIcon.style.color = '#f59e0b'; // Warna kuning sun
    }

    themeToggle.addEventListener('click', () => {
        let currentTheme = document.documentElement.getAttribute('data-theme');
        if (currentTheme === 'dark') {
            // Berubah ke Light Mode
            document.documentElement.removeAttribute('data-theme');
            localStorage.setItem('theme', 'light');
            themeIcon.classList.replace('fa-sun', 'fa-moon');
            themeIcon.classList.replace('text-warning', 'text-dark');
            themeIcon.style.color = 'var(--text-dark)';
        } else {
            // Berubah ke Dark Mode
            document.documentElement.setAttribute('data-theme', 'dark');
            localStorage.setItem('theme', 'dark');
            themeIcon.classList.replace('fa-moon', 'fa-sun');
            themeIcon.classList.replace('text-dark', 'text-warning');
            themeIcon.style.color = '#f59e0b';
        }
    });

    // =========================================
    // FUNGSI MEMUNCULKAN SIDEBAR DI MOBILE
    // =========================================
    document.getElementById('sidebarToggle').addEventListener('click', function() {
        document.getElementById('sidebar').classList.toggle('active');
        var overlay = document.getElementById('sidebarOverlay');
        if(overlay) overlay.classList.toggle('active');
    });
</script>

</body>
</html>