<?php
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit;
}

require_once '../config.php';
require_once '../periode_helper.php';
$conn->set_charset("utf8mb4");

$nama_lengkap_admin = $_SESSION['nama_lengkap'] ?? 'Admin';
$role = $_SESSION['role'] ?? '';
$username = $_SESSION['username'] ?? '';
$user_id = intval($_SESSION['user_id'] ?? 0);

// Hanya Developer & Super Admin yang dapat mengelola Cluster Tahun Ajaran
if ($role != 'Developer' && $role != 'Super Admin') {
    die("Akses ditolak! Hanya Developer dan Super Admin yang dapat mengelola Tahun Ajaran.");
}

ensure_tahun_ajaran_schema($conn);

// Foto profil admin aktif
$foto_path = "https://ui-avatars.com/api/?name=" . urlencode($nama_lengkap_admin) . "&background=1e293b&color=fff&rounded=true";
$q_foto = $conn->query("SELECT foto_profil FROM users WHERE username = '" . $conn->real_escape_string($username) . "'");
if ($q_foto && $q_foto->num_rows > 0) {
    $user_data = $q_foto->fetch_assoc();
    if (!empty($user_data['foto_profil']) && file_exists('../' . $user_data['foto_profil'])) {
        $foto_path = '../' . $user_data['foto_profil'];
    }
}

function catat_log_ta($conn, $user_id, $nama_admin, $role_admin, $aksi, $deskripsi) {
    $u = intval($user_id);
    $n = $conn->real_escape_string($nama_admin);
    $r = $conn->real_escape_string($role_admin);
    $a = $conn->real_escape_string($aksi);
    $d = $conn->real_escape_string($deskripsi);
    @$conn->query("INSERT INTO system_logs (user_id, nama_admin, role_admin, aksi, deskripsi, status_baca) VALUES ($u, '$n', '$r', '$a', '$d', 'Unread')");
}

$notif_type = '';
$notif_title = '';
$notif_text = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // 1. TAMBAH TAHUN AJARAN BARU
    if ($action === 'tambah') {
        $nama_tahun = trim($_POST['nama_tahun'] ?? '');
        $kode_tahun = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($_POST['kode_tahun'] ?? '')));
        $keterangan = trim($_POST['keterangan'] ?? '');
        $langsung_aktif = isset($_POST['langsung_aktif']) && $_POST['langsung_aktif'] === '1';

        if ($nama_tahun === '' || $kode_tahun === '') {
            $notif_type = 'error';
            $notif_title = 'Data Tidak Lengkap';
            $notif_text = 'Nama Tahun Ajaran dan Kode Tahun wajib diisi.';
        } else {
            $nt_esc = $conn->real_escape_string($nama_tahun);
            $kt_esc = $conn->real_escape_string($kode_tahun);
            $ket_esc = $conn->real_escape_string($keterangan);

            $cek = $conn->query("SELECT id FROM tahun_ajaran WHERE nama_tahun = '$nt_esc' LIMIT 1");
            if ($cek && $cek->num_rows > 0) {
                $notif_type = 'warning';
                $notif_title = 'Sudah Ada';
                $notif_text = "Tahun ajaran $nama_tahun sudah terdaftar.";
            } else {
                $conn->begin_transaction();
                try {
                    if ($langsung_aktif) {
                        $conn->query("UPDATE tahun_ajaran SET is_active = 0");
                    }
                    $is_act_val = $langsung_aktif ? 1 : 0;
                    if (!$conn->query("INSERT INTO tahun_ajaran (nama_tahun, kode_tahun, is_active, keterangan) VALUES ('$nt_esc', '$kt_esc', $is_act_val, '$ket_esc')")) {
                        throw new Exception($conn->error);
                    }
                    $new_id = intval($conn->insert_id);

                    if ($langsung_aktif) {
                        $conn->query("UPDATE pendaftaran SET kategori_santri = 'Lama' WHERE tahun_ajaran_id != $new_id");
                        $_SESSION['selected_tahun_ajaran_id'] = $new_id;
                    }
                    $conn->commit();

                    if ($langsung_aktif) {
                        @$conn->query("ALTER TABLE pendaftaran MODIFY COLUMN tahun_ajaran_id INT(11) NOT NULL DEFAULT $new_id");
                        catat_log_ta($conn, $user_id, $nama_lengkap_admin, $role, 'Tambah & Aktifkan TA', "Menambahkan dan mengaktifkan Tahun Ajaran $nama_tahun (kode $kode_tahun). Angkatan sebelumnya otomatis berstatus Santri Lama.");
                    } else {
                        catat_log_ta($conn, $user_id, $nama_lengkap_admin, $role, 'Tambah TA', "Menambahkan periode Tahun Ajaran $nama_tahun (kode $kode_tahun).");
                    }

                    $notif_type = 'success';
                    $notif_title = 'Berhasil!';
                    $notif_text = $langsung_aktif
                        ? "Tahun Ajaran $nama_tahun ditambahkan dan langsung diaktifkan. Data tahun sebelumnya otomatis ditandai Santri Lama."
                        : "Tahun Ajaran $nama_tahun berhasil ditambahkan.";
                } catch (Exception $e) {
                    $conn->rollback();
                    $notif_type = 'error';
                    $notif_title = 'Gagal Menyimpan';
                    $notif_text = $e->getMessage();
                }
            }
        }
    }

    // 2. AKTIFKAN TAHUN AJARAN (DAN ARSIPKAN SEBELUMNYA)
    elseif ($action === 'aktifkan') {
        $target_id = intval($_POST['tahun_ajaran_id'] ?? 0);
        $arsipkan_sebelumnya = isset($_POST['arsipkan_sebelumnya']) && $_POST['arsipkan_sebelumnya'] === '1';

        $q_t = $conn->query("SELECT * FROM tahun_ajaran WHERE id = $target_id LIMIT 1");
        if (!$q_t || $q_t->num_rows === 0) {
            $notif_type = 'error';
            $notif_title = 'Tidak Ditemukan';
            $notif_text = 'Tahun ajaran tujuan tidak ditemukan.';
        } else {
            $target = $q_t->fetch_assoc();
            $conn->begin_transaction();
            try {
                $conn->query("UPDATE tahun_ajaran SET is_active = 0");
                $conn->query("UPDATE tahun_ajaran SET is_active = 1 WHERE id = $target_id");
                if ($arsipkan_sebelumnya) {
                    $conn->query("UPDATE pendaftaran SET kategori_santri = 'Lama' WHERE tahun_ajaran_id != $target_id");
                    $conn->query("UPDATE pendaftaran SET kategori_santri = 'Baru' WHERE tahun_ajaran_id = $target_id");
                }
                $conn->commit();

                @$conn->query("ALTER TABLE pendaftaran MODIFY COLUMN tahun_ajaran_id INT(11) NOT NULL DEFAULT $target_id");
                $_SESSION['selected_tahun_ajaran_id'] = $target_id;

                catat_log_ta($conn, $user_id, $nama_lengkap_admin, $role, 'Aktifkan TA', "Mengaktifkan Tahun Ajaran {$target['nama_tahun']}." . ($arsipkan_sebelumnya ? " Angkatan lain ditandai Santri Lama." : ""));

                $notif_type = 'success';
                $notif_title = 'Periode Aktif Diperbarui!';
                $notif_text = "Tahun Ajaran {$target['nama_tahun']} sekarang aktif untuk pendaftaran baru." . ($arsipkan_sebelumnya ? " Data angkatan lainnya otomatis berstatus Santri Lama." : "");
            } catch (Exception $e) {
                $conn->rollback();
                $notif_type = 'error';
                $notif_title = 'Gagal Mengaktifkan';
                $notif_text = $e->getMessage();
            }
        }
    }

    // 3. SINKRONKAN DATA ANGKATAN KE TABEL KTS SANTRI LAMA
    elseif ($action === 'sync_kts') {
        $target_id = intval($_POST['tahun_ajaran_id'] ?? 0);
        $q_t = $conn->query("SELECT * FROM tahun_ajaran WHERE id = $target_id LIMIT 1");
        if (!$q_t || $q_t->num_rows === 0) {
            $notif_type = 'error';
            $notif_title = 'Tidak Ditemukan';
            $notif_text = 'Tahun ajaran sumber tidak ditemukan.';
        } else {
            $target = $q_t->fetch_assoc();
            $q_src = $conn->query("
                SELECT p.id, p.pilihan_sekolah,
                       d.nama_lengkap, d.nisn, d.tempat_lahir, d.tanggal_lahir,
                       k.ayah_nama, k.ibu_nama, k.wali_nama,
                       a.alamat_lengkap, a.kecamatan, a.kota_kabupaten,
                       b.pas_foto
                FROM pendaftaran p
                JOIN data_diri d ON p.id = d.pendaftaran_id
                LEFT JOIN data_keluarga k ON p.id = k.pendaftaran_id
                LEFT JOIN data_alamat a ON p.id = a.pendaftaran_id
                LEFT JOIN data_berkas b ON p.id = b.pendaftaran_id
                WHERE p.tahun_ajaran_id = $target_id
                ORDER BY p.id ASC
            ");

            $ditambah = 0;
            $dilewati = 0;
            if ($q_src) {
                while ($r = $q_src->fetch_assoc()) {
                    $nama = trim($r['nama_lengkap'] ?? '');
                    $nisn = trim($r['nisn'] ?? '');
                    if ($nama === '') {
                        $dilewati++;
                        continue;
                    }

                    $nama_esc = $conn->real_escape_string($nama);
                    $nisn_esc = $conn->real_escape_string($nisn);

                    if ($nisn !== '') {
                        $cek_dup = $conn->query("SELECT id FROM kts_santri_lama WHERE nisn = '$nisn_esc' OR nama_lengkap = '$nama_esc' LIMIT 1");
                    } else {
                        $cek_dup = $conn->query("SELECT id FROM kts_santri_lama WHERE nama_lengkap = '$nama_esc' LIMIT 1");
                    }

                    if ($cek_dup && $cek_dup->num_rows > 0) {
                        $dilewati++;
                        continue;
                    }

                    $no_kts = 'KTS-' . date('YmdHis') . rand(100, 999);
                    $jenjang = $conn->real_escape_string(trim($r['pilihan_sekolah'] ?? ''));
                    $tmp_lahir = $conn->real_escape_string(trim($r['tempat_lahir'] ?? ''));
                    $tgl_raw = trim($r['tanggal_lahir'] ?? '');
                    $tgl_lahir = ($tgl_raw !== '' && $tgl_raw !== '0000-00-00') ? $conn->real_escape_string($tgl_raw) : '0000-00-00';

                    $wali_raw = trim($r['ayah_nama'] ?? '');
                    if ($wali_raw === '') $wali_raw = trim($r['wali_nama'] ?? '');
                    if ($wali_raw === '') $wali_raw = trim($r['ibu_nama'] ?? '');
                    $wali = $conn->real_escape_string($wali_raw);

                    $alamat_parts = array_filter([trim($r['alamat_lengkap'] ?? ''), trim($r['kecamatan'] ?? ''), trim($r['kota_kabupaten'] ?? '')]);
                    $alamat = $conn->real_escape_string(implode(', ', $alamat_parts));
                    $pas_foto = $conn->real_escape_string(trim($r['pas_foto'] ?? ''));

                    $sql_ins = "INSERT INTO kts_santri_lama (no_kts, nama_lengkap, nisn, jenjang_sekolah, kelas, tempat_lahir, tanggal_lahir, nama_wali, alamat, pas_foto)
                                VALUES ('$no_kts', '$nama_esc', '$nisn_esc', '$jenjang', '-', '$tmp_lahir', '$tgl_lahir', '$wali', '$alamat', " . ($pas_foto !== '' ? "'$pas_foto'" : "NULL") . ")";
                    if ($conn->query($sql_ins)) {
                        $ditambah++;
                    } else {
                        $dilewati++;
                    }
                }
            }

            catat_log_ta($conn, $user_id, $nama_lengkap_admin, $role, 'Sync KTS Santri Lama', "Sinkronisasi TA {$target['nama_tahun']} ke tabel KTS Santri Lama: $ditambah ditambahkan, $dilewati dilewati.");

            $notif_type = 'success';
            $notif_title = 'Sinkronisasi Selesai!';
            $notif_text = "Dari TA {$target['nama_tahun']}: $ditambah santri berhasil disalin ke KTS Santri Lama, $dilewati data dilewati (sudah ada/kosong).";
        }
    }

    // 4. HAPUS TAHUN AJARAN (HANYA JIKA KOSONG & TIDAK AKTIF)
    elseif ($action === 'hapus') {
        $target_id = intval($_POST['tahun_ajaran_id'] ?? 0);
        $q_t = $conn->query("SELECT * FROM tahun_ajaran WHERE id = $target_id LIMIT 1");
        if (!$q_t || $q_t->num_rows === 0) {
            $notif_type = 'error';
            $notif_title = 'Tidak Ditemukan';
            $notif_text = 'Tahun ajaran tidak ditemukan.';
        } else {
            $target = $q_t->fetch_assoc();
            $cnt = intval($conn->query("SELECT COUNT(*) AS t FROM pendaftaran WHERE tahun_ajaran_id = $target_id")->fetch_assoc()['t'] ?? 0);
            if (intval($target['is_active']) === 1) {
                $notif_type = 'warning';
                $notif_title = 'Tidak Dapat Dihapus';
                $notif_text = 'Tahun ajaran yang sedang aktif tidak boleh dihapus.';
            } elseif ($cnt > 0) {
                $notif_type = 'warning';
                $notif_title = 'Masih Ada Data';
                $notif_text = "Tidak dapat menghapus TA {$target['nama_tahun']} karena masih memiliki $cnt data pendaftar.";
            } else {
                $conn->query("DELETE FROM tahun_ajaran WHERE id = $target_id");
                if (isset($_SESSION['selected_tahun_ajaran_id']) && intval($_SESSION['selected_tahun_ajaran_id']) === $target_id) {
                    unset($_SESSION['selected_tahun_ajaran_id']);
                }
                catat_log_ta($conn, $user_id, $nama_lengkap_admin, $role, 'Hapus TA', "Menghapus periode kosong TA {$target['nama_tahun']}.");
                $notif_type = 'success';
                $notif_title = 'Dihapus';
                $notif_text = "Tahun ajaran {$target['nama_tahun']} berhasil dihapus.";
            }
        }
    }
}

// Ambil statistik setiap cluster tahun ajaran
$ta_aktif = get_active_tahun_ajaran($conn);
$list_ta = [];
$total_seluruh_data = 0;

$q_list = $conn->query("
    SELECT ta.*,
           COUNT(DISTINCT p.id) AS total_pendaftar,
           SUM(CASE WHEN p.kategori_santri = 'Baru' THEN 1 ELSE 0 END) AS jml_baru,
           SUM(CASE WHEN p.kategori_santri = 'Lama' THEN 1 ELSE 0 END) AS jml_lama,
           IFNULL(SUM(b.jumlah_dibayar), 0) AS total_uang
    FROM tahun_ajaran ta
    LEFT JOIN pendaftaran p ON p.tahun_ajaran_id = ta.id
    LEFT JOIN data_pembayaran b ON b.pendaftaran_id = p.id
    GROUP BY ta.id
    ORDER BY ta.is_active DESC, ta.id DESC
");
if ($q_list) {
    while ($row = $q_list->fetch_assoc()) {
        $list_ta[] = $row;
        $total_seluruh_data += intval($row['total_pendaftar']);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Tahun Ajaran - PSB RM</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <style>
        :root {
            --primary-green: #0da15b;
            --dark-green: #087d46;
            --light-green: #e8f5e9;
            --bg-body: #f4f7fa;
            --text-dark: #1e293b;
            --text-muted: #64748b;
        }
        body { font-family: 'Poppins', sans-serif; background-color: var(--bg-body); color: var(--text-dark); font-size: 0.9rem; }
        .topbar-card { background: #ffffff; border-radius: 15px; box-shadow: 0 4px 15px rgba(0,0,0,0.02); display: flex; align-items: center; justify-content: space-between; padding: 15px 25px; margin-bottom: 25px; }
        .card-custom { background: #ffffff; border-radius: 15px; border: none; box-shadow: 0 4px 15px rgba(0,0,0,0.02); padding: 24px 26px; }
        .stat-card { background: #ffffff; border-radius: 16px; border: 1px solid #f1f5f9; box-shadow: 0 4px 15px rgba(0,0,0,0.02); padding: 22px; display: flex; align-items: center; gap: 16px; height: 100%; }
        .stat-icon { width: 54px; height: 54px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; }
        .btn-solid-custom { background-color: var(--primary-green); color: #ffffff !important; font-weight: 500; border-radius: 50px; padding: 8px 20px; font-size: 0.85rem; border: none; transition: 0.2s; }
        .btn-solid-custom:hover { background-color: var(--dark-green); transform: translateY(-1px); }
        .table-custom thead th { background-color: #f8fafc; color: #64748b; font-size: 0.74rem; font-weight: 600; text-transform: uppercase; padding: 12px 14px; border-bottom: 1px solid #e2e8f0; white-space: nowrap; }
        .table-custom tbody td { padding: 14px; vertical-align: middle; font-size: 0.86rem; border-bottom: 1px solid #f1f5f9; }
    </style>
</head>
<body>

<div class="admin-wrapper">
    <?php include 'sidebar.php'; ?>

    <div class="main-content">
        <div class="topbar-card">
            <div class="d-flex align-items-center">
                <button class="btn btn-light d-md-none me-3 shadow-sm" id="sidebarToggle" style="border-radius: 10px;">
                    <i class="fas fa-bars"></i>
                </button>
                <div>
                    <h5 class="fw-bold text-dark m-0">Cluster Tahun Ajaran & Arsip</h5>
                    <p class="text-muted m-0" style="font-size: 0.8rem;">Pisahkan data santri baru setiap tahun dan kelola transisi status Santri Lama.</p>
                </div>
            </div>
            <div class="d-none d-md-flex text-end align-items-center">
                <div class="me-3">
                    <div class="fw-bold" style="font-size: 0.9rem;"><?= htmlspecialchars($nama_lengkap_admin) ?></div>
                    <div class="text-muted" style="font-size: 0.75rem;"><?= htmlspecialchars($role) ?></div>
                </div>
                <img src="<?= $foto_path ?>" alt="Avatar" width="45" height="45" style="border-radius: 50%; object-fit: cover;">
            </div>
        </div>

        <!-- Ringkasan -->
        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="stat-icon" style="background: #dcfce7; color: #16a34a;"><i class="fas fa-calendar-check"></i></div>
                    <div>
                        <div class="text-muted" style="font-size: 0.8rem;">Tahun Ajaran Aktif</div>
                        <h4 class="fw-bold m-0 text-dark">TA <?= htmlspecialchars($ta_aktif['nama_tahun']) ?></h4>
                        <small class="text-muted">Kode Nomor: <strong>SB<?= htmlspecialchars($ta_aktif['kode_tahun']) ?>-xxx</strong></small>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="stat-icon" style="background: #e0f2fe; color: #0284c7;"><i class="fas fa-layer-group"></i></div>
                    <div>
                        <div class="text-muted" style="font-size: 0.8rem;">Total Cluster / Periode</div>
                        <h4 class="fw-bold m-0 text-dark"><?= count($list_ta) ?> Periode</h4>
                        <small class="text-muted">Data terisolasi per angkatan</small>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="stat-icon" style="background: #fef3c7; color: #d97706;"><i class="fas fa-users"></i></div>
                    <div>
                        <div class="text-muted" style="font-size: 0.8rem;">Total Seluruh Data (Semua TA)</div>
                        <h4 class="fw-bold m-0 text-dark"><?= number_format($total_seluruh_data, 0, ',', '.') ?> Santri</h4>
                        <small class="text-muted">Termasuk arsip angkatan lama</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Daftar Cluster -->
        <div class="card-custom">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
                <div>
                    <h5 class="fw-bold text-dark m-0" style="font-size: 1.05rem;">Daftar Periode / Cluster Data</h5>
                    <small class="text-muted">Pendaftar publik selalu masuk ke periode berstatus <strong>Aktif</strong>. Gunakan dropdown di sidebar untuk berpindah tampilan.</small>
                </div>
                <button class="btn btn-solid-custom" data-bs-toggle="modal" data-bs-target="#modalTambahTA">
                    <i class="fas fa-plus-circle me-2"></i> Buka Tahun Ajaran Baru
                </button>
            </div>

            <div class="table-responsive">
                <table class="table table-custom align-middle">
                    <thead>
                        <tr>
                            <th>Tahun Ajaran</th>
                            <th class="text-center">Kode No. Daftar</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Jumlah Data</th>
                            <th class="text-end">Total Uang Masuk</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($list_ta as $row):
                            $is_act = intval($row['is_active']) === 1;
                            $jml = intval($row['total_pendaftar']);
                            $jml_b = intval($row['jml_baru']);
                            $jml_l = intval($row['jml_lama']);
                        ?>
                        <tr>
                            <td>
                                <div class="fw-bold text-dark">TA <?= htmlspecialchars($row['nama_tahun']) ?></div>
                                <small class="text-muted"><?= htmlspecialchars($row['keterangan'] ?: '-') ?></small>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-light text-dark border px-3 py-2" style="font-family: monospace;">
                                    SB<?= htmlspecialchars($row['kode_tahun']) ?>-001
                                </span>
                            </td>
                            <td class="text-center">
                                <?php if ($is_act): ?>
                                    <span class="badge bg-success rounded-pill px-3 py-2"><i class="fas fa-check-circle me-1"></i>Aktif</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark rounded-pill px-3 py-2"><i class="fas fa-archive me-1"></i>Arsip</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <div class="fw-bold text-dark"><?= $jml ?> Santri</div>
                                <small class="text-muted">Baru: <?= $jml_b ?> &bull; Lama: <?= $jml_l ?></small>
                            </td>
                            <td class="text-end fw-semibold text-success">
                                Rp <?= number_format(floatval($row['total_uang']), 0, ',', '.') ?>
                            </td>
                            <td class="text-center">
                                <div class="d-flex flex-wrap justify-content-center gap-1">
                                    <a href="set_periode.php?tahun_ajaran_id=<?= intval($row['id']) ?>&redirect=index.php" class="btn btn-sm btn-outline-primary rounded-pill px-3" title="Lihat Dashboard Cluster Ini">
                                        <i class="fas fa-eye me-1"></i> Lihat
                                    </a>

                                    <?php if (!$is_act): ?>
                                        <button type="button" class="btn btn-sm btn-success rounded-pill px-3" onclick="konfirmasiAktifkan(<?= intval($row['id']) ?>, '<?= htmlspecialchars(addslashes($row['nama_tahun'])) ?>')">
                                            <i class="fas fa-bolt me-1"></i> Aktifkan
                                        </button>
                                    <?php endif; ?>

                                    <?php if ($jml > 0): ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="konfirmasiSyncKTS(<?= intval($row['id']) ?>, '<?= htmlspecialchars(addslashes($row['nama_tahun'])) ?>', <?= $jml ?>)" title="Salin ke tabel KTS Santri Lama">
                                            <i class="fas fa-id-card me-1"></i> Sync KTS Lama
                                        </button>
                                    <?php endif; ?>

                                    <?php if (!$is_act && $jml === 0): ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3" onclick="konfirmasiHapusTA(<?= intval($row['id']) ?>, '<?= htmlspecialchars(addslashes($row['nama_tahun'])) ?>')">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal Tambah Tahun Ajaran -->
<div class="modal fade" id="modalTambahTA" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content border-0 shadow" style="border-radius: 16px;">
            <input type="hidden" name="action" value="tambah">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">Buka Tahun Ajaran Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Nama Tahun Ajaran <span class="text-danger">*</span></label>
                    <input type="text" name="nama_tahun" class="form-control" placeholder="Contoh: 2028/2029" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Kode Tahun (Prefix Nomor) <span class="text-danger">*</span></label>
                    <input type="text" name="kode_tahun" class="form-control" maxlength="6" placeholder="Contoh: 28 (hasil: SB28-001)" required>
                    <small class="text-muted">Digunakan agar nomor pendaftaran antar tahun tidak pernah bentrok.</small>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Keterangan</label>
                    <input type="text" name="keterangan" class="form-control" placeholder="Contoh: Penerimaan Santri Baru Angkatan Ke-3">
                </div>
                <div class="form-check p-3 rounded-3" style="background: #f0fdf4; border: 1px solid #bbf7d0;">
                    <input class="form-check-input ms-0 me-2" type="checkbox" name="langsung_aktif" value="1" id="chkLangsungAktif" checked>
                    <label class="form-check-label fw-medium text-dark" for="chkLangsungAktif">
                        Langsung aktifkan &amp; ubah angkatan sebelumnya menjadi <strong>Santri Lama</strong>
                    </label>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-solid-custom px-4">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Form Aksi Tersembunyi -->
<form id="formAktifkan" method="POST" style="display:none;">
    <input type="hidden" name="action" value="aktifkan">
    <input type="hidden" name="tahun_ajaran_id" id="akt_id">
    <input type="hidden" name="arsipkan_sebelumnya" value="1">
</form>

<form id="formSyncKTS" method="POST" style="display:none;">
    <input type="hidden" name="action" value="sync_kts">
    <input type="hidden" name="tahun_ajaran_id" id="sync_id">
</form>

<form id="formHapusTA" method="POST" style="display:none;">
    <input type="hidden" name="action" value="hapus">
    <input type="hidden" name="tahun_ajaran_id" id="hapus_id">
</form>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    const sidebarToggle = document.getElementById('sidebarToggle');
    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function() {
            document.getElementById('sidebar').classList.toggle('active');
        });
    }

    <?php if ($notif_type !== ''): ?>
    Swal.fire({
        icon: <?= json_encode($notif_type) ?>,
        title: <?= json_encode($notif_title) ?>,
        text: <?= json_encode($notif_text) ?>,
        confirmButtonColor: '#0da15b'
    });
    <?php endif; ?>

    function konfirmasiAktifkan(id, nama) {
        Swal.fire({
            title: 'Aktifkan TA ' + nama + '?',
            html: 'Pendaftaran baru akan masuk ke <b>TA ' + nama + '</b>.<br>Data pada tahun ajaran lain akan otomatis berstatus <b>Santri Lama</b> (tetap aman sebagai arsip).',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#0da15b',
            cancelButtonColor: '#94a3b8',
            confirmButtonText: 'Ya, Aktifkan',
            cancelButtonText: 'Batal'
        }).then((res) => {
            if (res.isConfirmed) {
                document.getElementById('akt_id').value = id;
                document.getElementById('formAktifkan').submit();
            }
        });
    }

    function konfirmasiSyncKTS(id, nama, jml) {
        Swal.fire({
            title: 'Sinkronkan ke KTS Santri Lama?',
            html: 'Sistem akan menyalin data santri dari <b>TA ' + nama + ' (' + jml + ' data)</b> ke tabel <code>kts_santri_lama</code>.<br><small class="text-muted">Data yang NISN atau namanya sudah ada akan otomatis dilewati.</small>',
            icon: 'info',
            showCancelButton: true,
            confirmButtonColor: '#0da15b',
            cancelButtonColor: '#94a3b8',
            confirmButtonText: 'Mulai Sinkronisasi',
            cancelButtonText: 'Batal'
        }).then((res) => {
            if (res.isConfirmed) {
                document.getElementById('sync_id').value = id;
                document.getElementById('formSyncKTS').submit();
            }
        });
    }

    function konfirmasiHapusTA(id, nama) {
        Swal.fire({
            title: 'Hapus TA ' + nama + '?',
            text: 'Periode kosong ini akan dihapus permanen.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ef4444',
            cancelButtonColor: '#94a3b8',
            confirmButtonText: 'Ya, Hapus',
            cancelButtonText: 'Batal'
        }).then((res) => {
            if (res.isConfirmed) {
                document.getElementById('hapus_id').value = id;
                document.getElementById('formHapusTA').submit();
            }
        });
    }
</script>
</body>
</html>
