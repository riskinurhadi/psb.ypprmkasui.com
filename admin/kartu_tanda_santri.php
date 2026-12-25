<?php
session_start();

// Cek login
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit;
}

require_once '../config.php';
require_once '../periode_helper.php';
$conn->set_charset("utf8mb4");

$ta = get_selected_tahun_ajaran($conn);
$ta_p = $ta['sql_cond_p'];

$nama_lengkap_admin = $_SESSION['nama_lengkap'];
$role = $_SESSION['role'];
$username = $_SESSION['username'] ?? '';

// HAK AKSES: Developer, Super Admin, dan Admin Pendaftaran
if ($role != 'Developer' && $role != 'Super Admin' && $role != 'Admin Pendaftaran') {
    die("Akses ditolak! Anda tidak memiliki izin untuk mengelola Kartu Tanda Santri.");
}

// ==========================================
// MENDAPATKAN FOTO PROFIL ADMIN AKTIF
// ==========================================
$foto_path = "https://ui-avatars.com/api/?name=" . urlencode($nama_lengkap_admin) . "&background=1e293b&color=fff&rounded=true";
$q_foto = $conn->query("SELECT foto_profil FROM users WHERE username = '$username'");
if ($q_foto && $q_foto->num_rows > 0) {
    $user_data = $q_foto->fetch_assoc();
    if(!empty($user_data['foto_profil']) && file_exists('../'.$user_data['foto_profil'])) {
        $foto_path = '../' . $user_data['foto_profil'];
    }
}

$status_upload = '';

// ==============================================================
// 1. PROSES TINDAK LANJUT JIKA ADA DATA DUPLIKAT (TIMPA/SALINAN)
// ==============================================================
if (isset($_POST['action_import']) && isset($_SESSION['temp_import_data'])) {
    $action = $_POST['action_import'];
    $data_import = $_SESSION['temp_import_data'];
    
    if ($action == 'batal') {
        $status_upload = "Proses import dibatalkan oleh pengguna.";
        unset($_SESSION['temp_import_data'], $_SESSION['import_duplicates']);
    } else {
        $sukses = 0; $gagal = 0; $diupdate = 0;
        
        foreach ($data_import as $dt) {
            if (empty($dt['nama'])) continue;
            
            $nama = $conn->real_escape_string($dt['nama']);
            $nisn = $conn->real_escape_string($dt['nisn']);
            $jenjang = $conn->real_escape_string($dt['jenjang']);
            $kelas = $conn->real_escape_string($dt['kelas']);
            $tmp_lahir = $conn->real_escape_string($dt['tmp_lahir']);
            $tgl_lahir = $conn->real_escape_string($dt['tgl_lahir']);
            $wali = $conn->real_escape_string($dt['wali']);
            $alamat = $conn->real_escape_string($dt['alamat']);
            
            $no_kts = "KTS-" . date('YmdHis') . rand(100,999);
            
            if ($action == 'timpa' && !empty($nisn)) {
                $cek = $conn->query("SELECT id FROM kts_santri_lama WHERE nisn = '$nisn' LIMIT 1");
                if ($cek && $cek->num_rows > 0) {
                    $id_update = $cek->fetch_assoc()['id'];
                    $q_update = "UPDATE kts_santri_lama SET 
                                nama_lengkap = '$nama', jenjang_sekolah = '$jenjang', 
                                kelas = '$kelas', tempat_lahir = '$tmp_lahir', 
                                tanggal_lahir = '$tgl_lahir', nama_wali = '$wali', 
                                alamat = '$alamat' WHERE id = $id_update";
                    if ($conn->query($q_update)) $diupdate++; else $gagal++;
                    continue; 
                }
            }
            
            $q_insert = "INSERT INTO kts_santri_lama (no_kts, nama_lengkap, nisn, jenjang_sekolah, kelas, tempat_lahir, tanggal_lahir, nama_wali, alamat) 
                  VALUES ('$no_kts', '$nama', '$nisn', '$jenjang', '$kelas', '$tmp_lahir', '$tgl_lahir', '$wali', '$alamat')";
            if ($conn->query($q_insert)) $sukses++; else $gagal++;
        }
        
        unset($_SESSION['temp_import_data'], $_SESSION['import_duplicates']);
        
        if ($action == 'timpa') {
            $status_upload = "Selesai! $sukses data ditambahkan, $diupdate data diperbarui.";
        } else {
            $status_upload = "Selesai! Berhasil mengimpor $sukses data sebagai salinan.";
        }
        if ($gagal > 0) $status_upload .= " Terdapat $gagal data gagal diproses.";
    }
}

// ==============================================================
// 2. PROSES BACA FILE UPLOAD (EXCEL/CSV) AWAL
// ==============================================================
if (isset($_POST['upload_excel']) && isset($_FILES['file_excel'])) {
    $file_tmp = $_FILES['file_excel']['tmp_name'];
    $file_name = $_FILES['file_excel']['name'];
    $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

    if ($file_tmp) {
        $parsed_data = []; 
        
        $formatRowData = function($data) {
            $tgl_lahir_mentah = trim($data[5] ?? '');
            if (empty($tgl_lahir_mentah)) {
                $tgl_lahir = '0000-00-00';
            } elseif (is_numeric($tgl_lahir_mentah)) {
                $unix_date = ($tgl_lahir_mentah - 25569) * 86400; 
                $tgl_lahir = gmdate("Y-m-d", $unix_date);
            } else {
                $parsed = strtotime($tgl_lahir_mentah); 
                if (!$parsed) $parsed = strtotime(str_replace('/', '-', $tgl_lahir_mentah));
                $tgl_lahir = $parsed ? date('Y-m-d', $parsed) : '0000-00-00';
            }
            
            return [
                'nama' => trim($data[0] ?? ''), 'nisn' => trim($data[1] ?? ''),
                'jenjang' => trim($data[2] ?? ''), 'kelas' => trim($data[3] ?? ''),
                'tmp_lahir' => trim($data[4] ?? ''), 'tgl_lahir' => $tgl_lahir,
                'wali' => trim($data[6] ?? ''), 'alamat' => trim($data[7] ?? '')
            ];
        };

        if ($ext == 'csv') {
            $handle = fopen($file_tmp, "r");
            $header = fgetcsv($handle, 1000, ","); 
            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                if (count(array_filter($data)) > 0) {
                    $parsed_data[] = $formatRowData($data);
                }
            }
            fclose($handle);
        } elseif ($ext == 'xls' || $ext == 'xlsx') {
            $autoload_path = '../vendor/autoload.php';
            if (file_exists($autoload_path)) {
                require_once $autoload_path;
                try {
                    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file_tmp);
                    $worksheet = $spreadsheet->getActiveSheet();
                    $rows = $worksheet->toArray();
                    
                    $is_header = true;
                    foreach ($rows as $row) {
                        if ($is_header) { $is_header = false; continue; } 
                        if (count(array_filter($row)) > 0) {
                            $parsed_data[] = $formatRowData($row);
                        }
                    }
                } catch (Exception $e) {
                    $status_upload = "Format File Tidak Terbaca! Pastikan file Excel Anda tidak rusak dan sesuai dengan template.";
                }
            } else {
                $status_upload = "Sistem pembaca Excel belum siap. Silakan gunakan format CSV.";
            }
        } else {
            $status_upload = "Format file tidak didukung! Gunakan .csv, .xls, atau .xlsx";
        }

        if (!empty($parsed_data) && empty($status_upload)) {
            $nisns = [];
            foreach($parsed_data as $pd) {
                if (!empty($pd['nisn'])) $nisns[] = $conn->real_escape_string($pd['nisn']);
            }
            
            $duplicate_names = [];
            if (!empty($nisns)) {
                $nisns_str = implode("','", $nisns);
                $q_cek = $conn->query("SELECT nama_lengkap FROM kts_santri_lama WHERE nisn IN ('$nisns_str')");
                while($r = $q_cek->fetch_assoc()){
                    $duplicate_names[] = $r['nama_lengkap'];
                }
            }
            
            if (count($duplicate_names) > 0) {
                $_SESSION['temp_import_data'] = $parsed_data;
                $_SESSION['import_duplicates'] = array_unique($duplicate_names);
            } else {
                $sukses = 0; $gagal = 0;
                foreach ($parsed_data as $dt) {
                    if (empty($dt['nama'])) continue;
                    $nama = $conn->real_escape_string($dt['nama']);
                    $nisn = $conn->real_escape_string($dt['nisn']);
                    $jenjang = $conn->real_escape_string($dt['jenjang']);
                    $kelas = $conn->real_escape_string($dt['kelas']);
                    $tmp_lahir = $conn->real_escape_string($dt['tmp_lahir']);
                    $tgl_lahir = $conn->real_escape_string($dt['tgl_lahir']);
                    $wali = $conn->real_escape_string($dt['wali']);
                    $alamat = $conn->real_escape_string($dt['alamat']);
                    
                    $no_kts = "KTS-" . date('YmdHis') . rand(100,999);
                    $q_insert = "INSERT INTO kts_santri_lama (no_kts, nama_lengkap, nisn, jenjang_sekolah, kelas, tempat_lahir, tanggal_lahir, nama_wali, alamat) 
                          VALUES ('$no_kts', '$nama', '$nisn', '$jenjang', '$kelas', '$tmp_lahir', '$tgl_lahir', '$wali', '$alamat')";
                    if ($conn->query($q_insert)) $sukses++; else $gagal++;
                }
                $status_upload = "Selesai! Berhasil mengimpor $sukses data baru.";
                if($gagal > 0) $status_upload .= " Gagal: $gagal data.";
            }
        } elseif(empty($parsed_data) && empty($status_upload)) {
             $status_upload = "File kosong atau data tidak ditemukan.";
        }
    } else {
        $status_upload = "Gagal membaca file!";
    }
}

// ==========================================
// FILTER KATEGORI SANTRI & JENJANG
// ==========================================
$kategori = isset($_GET['kategori']) ? $conn->real_escape_string($_GET['kategori']) : 'Baru';
$filter_jenjang = isset($_GET['jenjang']) ? $conn->real_escape_string($_GET['jenjang']) : '';

// ==========================================
// AMBIL DATA SANTRI UNTUK KTS
// ==========================================
if ($kategori == 'Lama') {
    $where_clause = "";
    if (!empty($filter_jenjang)) {
        $where_clause = "WHERE jenjang_sekolah = '$filter_jenjang'";
    }
    $query = "SELECT id, no_kts AS no_pendaftaran, nama_lengkap, nisn, jenjang_sekolah, kelas, tempat_lahir, tanggal_lahir, nama_wali AS ayah_nama, '' AS ibu_nama, alamat AS kecamatan, 'Lama' AS kategori_santri FROM kts_santri_lama $where_clause ORDER BY created_at DESC";
    $result = $conn->query($query);
    $kategori_error = false; 
} else {
    $where_clause = "WHERE $ta_p";
    if (!empty($filter_jenjang)) {
        $where_clause .= " AND p.pilihan_sekolah = '$filter_jenjang'";
    }
    $query = "SELECT p.id, p.no_pendaftaran, p.pilihan_sekolah AS jenjang_sekolah, '-' AS kelas, d.nama_lengkap, d.nisn, d.tempat_lahir, d.tanggal_lahir, k.ayah_nama, k.ibu_nama, a.kecamatan, p.kategori_santri, ta.nama_tahun FROM pendaftaran p JOIN data_diri d ON p.id = d.pendaftaran_id LEFT JOIN data_keluarga k ON p.id = k.pendaftaran_id LEFT JOIN data_alamat a ON p.id = a.pendaftaran_id LEFT JOIN tahun_ajaran ta ON p.tahun_ajaran_id = ta.id $where_clause ORDER BY p.created_at DESC";
    $result = $conn->query($query);
    $kategori_error = (!$result) ? true : false;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kartu Tanda Santri - PSB RM</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">

    <style>
        :root {
            --primary-green: #0da15b; 
            --dark-green: #087d46;
            --bg-body: #f4f7fa;
            --text-dark: #1e293b;
            --text-muted: #64748b;
        }

        body { font-family: 'Poppins', sans-serif; background-color: var(--bg-body); color: var(--text-dark); font-size: 0.9rem; }
        
        .topbar-card { background: #ffffff; border-radius: 15px; box-shadow: 0 4px 15px rgba(0,0,0,0.02); display: flex; align-items: center; justify-content: space-between; padding: 15px 25px; margin-bottom: 25px; }
        .card-custom { background: #ffffff; border-radius: 15px; border: none; box-shadow: 0 4px 15px rgba(0,0,0,0.02); padding: 20px 25px; }

        .table-custom { width: 100%; border-collapse: separate; border-spacing: 0; }
        .table-custom thead th { background-color: #f8fafc; color: #64748b; font-size: 0.75rem; font-weight: 600; text-transform: uppercase; padding: 12px 15px; border-bottom: 1px solid #e2e8f0; border-top: none; white-space: nowrap; }
        .table-custom thead th:first-child { border-top-left-radius: 10px; border-bottom-left-radius: 10px; }
        .table-custom thead th:last-child { border-top-right-radius: 10px; border-bottom-right-radius: 10px; }
        .table-custom tbody td { padding: 12px 15px; vertical-align: middle; color: #334155; font-size: 0.85rem; font-weight: 500; border-bottom: 1px solid #f1f5f9; }

        .btn-outline-custom { background-color: #ffffff; border: 1.5px solid var(--primary-green); color: var(--primary-green); font-weight: 500; border-radius: 50px; padding: 8px 20px; font-size: 0.85rem; transition: all 0.3s; }
        .btn-outline-custom:hover { background-color: var(--primary-green) !important; color: #ffffff !important; }
        
        .btn-solid-custom { background-color: var(--primary-green); color: #ffffff !important; font-weight: 500; border-radius: 50px; padding: 8px 20px; font-size: 0.85rem; transition: all 0.3s; border: none;}
        .btn-solid-custom:hover { background-color: var(--dark-green); }
        
        .btn-act { 
            border: none; border-radius: 8px; width: 36px; height: 36px;
            display: inline-flex; justify-content: center; align-items: center; 
            font-size: 1rem; transition: 0.2s; color: white; text-decoration: none;
        }
        .btn-act-edit { background-color: #fef08a; color: #ca8a04; }
        .btn-act-edit:hover { background-color: #fde047; color: #a16207; transform: translateY(-2px);}
        
        .btn-act-print { background-color: #1e293b; color: white; }
        .btn-act-print:hover { background-color: #0f172a; color: white; transform: translateY(-2px);}

        .btn-act-delete { background-color: #fee2e2; color: #dc2626; }
        .btn-act-delete:hover { background-color: #fecaca; color: #b91c1c; transform: translateY(-2px);}

        div.dataTables_wrapper div.dataTables_length label { display: flex; align-items: center; gap: 8px; font-weight: 500; }
        div.dataTables_wrapper div.dataTables_length select { border-radius: 8px; padding: 4px 30px 4px 10px; font-size: 0.85rem; width: auto; border: 1px solid #cbd5e1; }
        div.dataTables_wrapper div.dataTables_filter input { border-radius: 50px; padding: 4px 15px; font-size: 0.85rem; border: 1px solid #cbd5e1; }
        div.dataTables_wrapper div.dataTables_filter input:focus { border-color: var(--primary-green); outline: none; box-shadow: 0 0 0 0.25rem rgba(13, 161, 91, 0.25); }
        .page-item.active .page-link { background-color: var(--primary-green); border-color: var(--primary-green); }
    </style>
</head>
<body>

<form id="formLanjutImport" method="POST" action="" style="display:none;">
    <input type="hidden" name="action_import" id="action_import_val">
</form>

<div class="admin-wrapper">
    <?php include 'sidebar.php'; ?>

    <div class="main-content">
        
        <div class="topbar-card">
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-light d-md-none shadow-sm" id="sidebarToggle" style="border-radius: 10px;">
                    <i class="fas fa-bars"></i>
                </button>
                <div>
                    <h5 class="fw-bold text-dark m-0">
                        Kartu Tanda Santri (KTS)
                        <?php if ($kategori != 'Lama'): ?>
                            <span class="badge ms-2 rounded-pill <?= $ta['is_archive'] ? 'bg-warning text-dark' : ($ta['mode'] === 'all' ? 'bg-primary text-white' : 'bg-success text-white') ?>" style="font-size: 0.72rem; vertical-align: middle;">
                                TA <?= htmlspecialchars($ta['nama_tahun']) ?>
                            </span>
                        <?php endif; ?>
                    </h5>
                    <p class="text-muted m-0" style="font-size: 0.8rem;">Kelola dan cetak KTS calon santri</p>
                </div>
            </div>
            <div class="d-none d-md-flex text-end align-items-center">
                <div class="me-3">
                    <div class="fw-bold" style="font-size: 0.9rem;"><?= htmlspecialchars($nama_lengkap_admin) ?></div>
                    <div class="text-muted" style="font-size: 0.75rem;"><?= htmlspecialchars($role) ?></div>
                </div>
                <img src="<?= $foto_path ?>" alt="Avatar" width="45" height="45" style="border-radius: 50%; object-fit: cover; box-shadow: 0 2px 5px rgba(0,0,0,0.1);">
            </div>
        </div>

        <div class="card-custom">
            
            <?php if (isset($kategori_error) && $kategori_error): ?>
            <div class="alert alert-warning mb-4 border-0 shadow-sm" style="font-size: 0.85rem; border-radius: 10px; background-color: #fef08a; color: #854d0e;">
                <i class="fas fa-exclamation-triangle me-2"></i> <strong>Perhatian!</strong> Fitur Kategori Santri belum disetting di database pendaftaran.
            </div>
            <?php endif; ?>

            <div class="d-flex flex-column flex-md-row justify-content-between align-items-center mb-4 gap-3">
                <div class="d-flex flex-wrap align-items-center gap-3 w-100 w-md-auto justify-content-center justify-content-md-start">
                    <h5 class="fw-bold text-dark m-0 d-none d-lg-block" style="font-size: 1.1rem;">Daftar Kelengkapan KTS</h5>
                    
                    <select class="form-select form-select-sm fw-bold shadow-sm flex-fill flex-md-grow-0" onchange="window.location.href='?kategori='+this.value+'&jenjang=<?= $filter_jenjang ?>'" style="width: auto; border-radius: 8px; border: 1.5px solid var(--primary-green); color: var(--dark-green); cursor:pointer;">
                        <option value="Baru" <?= (isset($kategori) && $kategori == 'Baru') ? 'selected' : '' ?>>Santri Baru</option>
                        <option value="Lama" <?= (isset($kategori) && $kategori == 'Lama') ? 'selected' : '' ?>>Santri Lama</option>
                    </select>

                    <select class="form-select form-select-sm shadow-sm flex-fill flex-md-grow-0" onchange="window.location.href='?kategori=<?= $kategori ?>&jenjang='+this.value" style="width: auto; border-radius: 8px; border: 1px solid #cbd5e1; cursor:pointer;">
                        <option value="">Semua Jenjang</option>
                        <option value="RA" <?= $filter_jenjang == 'RA' ? 'selected' : '' ?>>RA</option>
                        <option value="MI" <?= $filter_jenjang == 'MI' ? 'selected' : '' ?>>MI</option>
                        <option value="MTs" <?= $filter_jenjang == 'MTs' ? 'selected' : '' ?>>MTs</option>
                        <option value="MA" <?= $filter_jenjang == 'MA' ? 'selected' : '' ?>>MA</option>
                        <option value="SMK" <?= $filter_jenjang == 'SMK' ? 'selected' : '' ?>>SMK</option>
                    </select>
                </div>
                
                <div class="d-flex flex-wrap gap-2 w-100 w-md-auto justify-content-center justify-content-md-end">
                    
                    <!-- Tombol Aksi Massal Tersembunyi -->
                    <button type="button" class="btn btn-dark text-decoration-none flex-fill flex-md-grow-0 d-none btn-aksi-masal" id="btnCetakTerpilih" onclick="cetakTerpilih()" style="border-radius: 50px;">
                        <i class="fas fa-print me-2"></i> Cetak Terpilih (<span class="countTerpilih">0</span>)
                    </button>
                    <button type="button" class="btn btn-danger text-decoration-none flex-fill flex-md-grow-0 d-none btn-aksi-masal" id="btnHapusTerpilih" onclick="hapusTerpilih()" style="border-radius: 50px;">
                        <i class="fas fa-trash me-2"></i> Hapus Terpilih (<span class="countTerpilih">0</span>)
                    </button>
                    
                    <!-- Tombol Standar -->
                    <button type="button" class="btn btn-outline-custom text-decoration-none flex-fill flex-md-grow-0" data-bs-toggle="modal" data-bs-target="#uploadModal">
                        <i class="fas fa-file-upload me-2"></i> Upload CSV
                    </button>
                    <a href="tambah_data_kts.php" class="btn btn-solid-custom text-decoration-none flex-fill flex-md-grow-0 justify-content-center">
                        <i class="fas fa-plus-circle me-2"></i> Tambah Manual
                    </a>
                </div>
            </div>

            <!-- Form Wrapper Untuk Checkbox Aksi Masal -->
            <form id="formAksiMasal" method="POST">
                <input type="hidden" name="kategori" value="<?= $kategori ?>">
                <div class="table-responsive">
                    <table id="tabelKTS" class="table table-custom">
                        <thead>
                            <tr>
                                <th width="3%" class="text-center">
                                    <input class="form-check-input" type="checkbox" id="checkAll">
                                </th>
                                <th width="5%">NO</th>
                                <th width="25%">NAMA SANTRI</th>
                                <th width="15%">NISN</th>
                                <th width="15%">JENJANG/KELAS</th>
                                <th width="20%">TEMPAT, TGL LAHIR</th>
                                <th width="10%">NAMA WALI</th>
                                <th width="10%" class="text-center">AKSI</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            if ($result && $result->num_rows > 0) {
                                $no = 1;
                                while ($row = $result->fetch_assoc()) {
                                    $nama = stripslashes(trim($row['nama_lengkap'] ?? ''));
$nisn = trim($row['nisn'] ?? '');
$tempat_lahir = stripslashes(trim($row['tempat_lahir'] ?? ''));
$tanggal_lahir = trim($row['tanggal_lahir'] ?? '');
$alamat = stripslashes(trim($row['kecamatan'] ?? ''));

$wali = stripslashes(trim($row['ayah_nama'] ?? ''));
if (empty($wali)) $wali = stripslashes(trim($row['ibu_nama'] ?? ''));

                                    $data_lengkap = (!empty($nama) && !empty($nisn) && !empty($tempat_lahir) && !empty($tanggal_lahir) && !empty($wali) && !empty($alamat) && $tanggal_lahir != '0000-00-00');
                                    $tgl_format = (!empty($tanggal_lahir) && $tanggal_lahir != '0000-00-00') ? date('d-m-Y', strtotime($tanggal_lahir)) : '-';
                                    
                                    $kategori_param = isset($row['kategori_santri']) ? $row['kategori_santri'] : 'Baru';
                                    $edit_url = "edit_kts.php?id=" . $row['id'] . "&kategori=" . $kategori_param;
                                    $delete_url = "hapus_kts.php?id=" . $row['id'] . "&kategori=" . $kategori_param;
                            ?>
                                <tr>
                                    <td class="text-center">
                                        <input class="form-check-input check-item" type="checkbox" name="id_hapus[]" value="<?= $row['id'] ?>">
                                    </td>
                                    <td><?= $no++ ?></td>
                                    <td class="fw-bold text-dark">
                                        <?= htmlspecialchars($nama ?: '-') ?>
                                        <?php if ($kategori != 'Lama' && !empty($row['nama_tahun'])): ?>
                                            <br><small class="badge <?= ($row['kategori_santri'] ?? 'Baru') === 'Lama' ? 'bg-secondary' : 'bg-success' ?> bg-opacity-10 <?= ($row['kategori_santri'] ?? 'Baru') === 'Lama' ? 'text-secondary' : 'text-success' ?> fw-semibold" style="font-size: 0.65rem;">
                                                TA <?= htmlspecialchars($row['nama_tahun']) ?> &bull; <?= htmlspecialchars($row['kategori_santri'] ?? 'Baru') ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($nisn ?: '-') ?></td>
                                    <td class="fw-bold text-secondary">
                                        <?= htmlspecialchars($row['jenjang_sekolah'] ?: '-') ?> <br>
                                        <small class="fw-normal">Kls: <?= htmlspecialchars($row['kelas'] ?: '-') ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($tempat_lahir ?: '-') ?>, <?= $tgl_format ?></td>
                                    <td><?= htmlspecialchars($wali ?: '-') ?></td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center gap-2">
                                            <a href="<?= $edit_url ?>" class="btn-act btn-act-edit" title="Edit Data"><i class="fas fa-edit"></i></a>
                                            <?php if ($data_lengkap): ?>
                                                <a href="cetak_kts.php?id=<?= $row['id'] ?>&kategori=<?= $kategori_param ?>" target="_blank" class="btn-act btn-act-print" title="Cetak KTS"><i class="fas fa-print"></i></a>
                                            <?php else: ?>
                                                <button type="button" class="btn-act btn-act-print" style="opacity: 0.5; cursor: not-allowed;" onclick="alertBelumLengkap()" title="Lengkapi data terlebih dahulu"><i class="fas fa-print"></i></button>
                                            <?php endif; ?>
                                            <button type="button" class="btn-act btn-act-delete" title="Hapus Data" onclick="konfirmasiHapus('<?= $delete_url ?>')"><i class="fas fa-trash"></i></button>
                                        </div>
                                    </td>
                                </tr>
                            <?php 
                                }
                            } 
                            ?>
                        </tbody>
                    </table>
                </div>
            </form>

        </div>
    </div>
</div>

<!-- Modal Upload CSV & Excel -->
<div class="modal fade" id="uploadModal" tabindex="-1" aria-labelledby="uploadModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 15px; border: none;">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-dark" id="uploadModalLabel"><i class="fas fa-file-excel text-primary-green me-2"></i> Import Data Santri Lama</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="" method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <p class="text-muted" style="font-size: 0.85rem;">
                        Gunakan fitur ini untuk mengimpor banyak data sekaligus. Anda dapat menggunakan format <b>Excel (.xls, .xlsx)</b> atau <b>CSV</b>.
                    </p>
                    <div class="mb-3">
                        <label class="form-label fw-bold" style="font-size: 0.9rem;">Pilih File</label>
                        <input type="file" class="form-control" name="file_excel" accept=".csv, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/vnd.ms-excel" required style="border-radius: 8px;">
                    </div>
                    <div class="alert alert-info py-2" style="font-size: 0.8rem; border-radius: 8px;">
                        <i class="fas fa-info-circle me-1"></i> Belum punya formatnya? 
                        <a href="template_data_santri.csv" class="fw-bold alert-link text-decoration-none" download>Download Template Input</a><br>
                        <span style="font-size: 0.75rem;">(Buka di Excel, isi, lalu biarkan tersimpan sebagai CSV atau Save As ke XLSX)</span>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-radius: 50px;">Batal</button>
                    <button type="submit" name="upload_excel" class="btn btn-solid-custom"><i class="fas fa-upload me-2"></i> Proses Import</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
    $(document).ready(function() {
        var table = $('#tabelKTS').DataTable({
            language: { url: '//cdn.datatables.net/plug-ins/1.13.6/i18n/id.json', search: "_INPUT_", searchPlaceholder: "Cari data santri..." },
            "dom": "<'row mb-3 align-items-center'<'col-sm-12 col-md-6'l><'col-sm-12 col-md-6 text-end'f>>" +
                   "<'row'<'col-sm-12'tr>>" +
                   "<'row mt-3 align-items-center'<'col-sm-12 col-md-5'i><'col-sm-12 col-md-7'p>>",
            "pageLength": 10,
            "columnDefs": [
                { "orderable": false, "targets": [0, 7] } 
            ]
        });
        
        const sidebarToggle = document.getElementById('sidebarToggle');
        if (sidebarToggle) {
            sidebarToggle.addEventListener('click', function() {
                document.getElementById('sidebar').classList.toggle('active');
            });
        }

        // Script Deteksi Checkbox Masal
        $('#checkAll').on('click', function(){
            var rows = table.rows({ 'search': 'applied' }).nodes();
            $('input[type="checkbox"]', rows).prop('checked', this.checked);
            toggleBtnAksiMasal();
        });

        $('#tabelKTS tbody').on('change', 'input[type="checkbox"]', function(){
            if(!this.checked){
                var el = $('#checkAll').get(0);
                if(el && el.checked && ('indeterminate' in el)){
                    el.indeterminate = true;
                }
            }
            toggleBtnAksiMasal();
        });

        function toggleBtnAksiMasal() {
            var selectedCount = $('.check-item:checked').length;
            if (selectedCount > 0) {
                $('.btn-aksi-masal').removeClass('d-none');
                $('.countTerpilih').text(selectedCount);
            } else {
                $('.btn-aksi-masal').addClass('d-none');
            }
        }
    });

    // Validasi Cetak
    function alertBelumLengkap() {
        Swal.fire({
            icon: 'warning',
            title: 'Data Belum Lengkap',
            text: 'Silakan edit dan lengkapi data santri (termasuk alamat) terlebih dahulu sebelum mencetak KTS.',
            confirmButtonColor: '#0da15b'
        });
    }

    // Konfirmasi Hapus Data Tunggal (Swal2)
    function konfirmasiHapus(url) {
        Swal.fire({
            title: 'Hapus Santri Ini?',
            text: "Data yang dihapus tidak bisa dikembalikan!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Ya, Hapus!',
            cancelButtonText: 'Batal'
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = url;
            }
        });
    }

    // Fungsi Cetak Massal
    function cetakTerpilih() {
        var selectedCount = $('.check-item:checked').length;
        if (selectedCount > 0) {
            var form = $('#formAksiMasal');
            form.attr('action', 'cetak_kts_masal.php'); // Arahkan ke file cetak
            form.attr('target', '_blank');              // Buka di tab baru
            form.submit();
        }
    }

    // Fungsi Hapus Massal
    function hapusTerpilih() {
        var selectedCount = $('.check-item:checked').length;
        Swal.fire({
            title: 'Hapus ' + selectedCount + ' Santri?',
            text: "Data yang dipilih akan dihapus secara permanen!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Ya, Hapus Semua!',
            cancelButtonText: 'Batal'
        }).then((result) => {
            if (result.isConfirmed) {
                var form = $('#formAksiMasal');
                form.attr('action', 'hapus_kts_masal.php'); // Arahkan ke file hapus
                form.removeAttr('target');                  // Jangan buka tab baru
                form.submit();
            }
        });
    }

    // ==========================================
    // NOTIFIKASI DUPLIKAT DAN HASIL UPLOAD
    // ==========================================
    <?php if (isset($_SESSION['import_duplicates'])): ?>
        <?php 
            $dup_arr = $_SESSION['import_duplicates'];
            $dup_names = implode(', ', array_slice($dup_arr, 0, 5));
            if (count($dup_arr) > 5) {
                $dup_names .= ' dan ' . (count($dup_arr) - 5) . ' lainnya...';
            }
        ?>
        Swal.fire({
            title: 'Data Duplikat Ditemukan!',
            html: 'Beberapa santri dengan NISN yang sama sudah terdaftar:<br><b style="color: #dc2626;"><?= addslashes($dup_names) ?></b><br><br>Pilih tindakan yang ingin Anda lakukan:',
            icon: 'warning',
            showDenyButton: true,
            showCancelButton: true,
            confirmButtonColor: '#0da15b',
            denyButtonColor: '#1e293b',
            cancelButtonColor: '#dc2626',
            confirmButtonText: '<i class="fas fa-save"></i> Timpa Data',
            denyButtonText: '<i class="fas fa-copy"></i> Tambah Salinan',
            cancelButtonText: 'Batal',
            allowOutsideClick: false
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('action_import_val').value = 'timpa';
                document.getElementById('formLanjutImport').submit();
            } else if (result.isDenied) {
                document.getElementById('action_import_val').value = 'salinan';
                document.getElementById('formLanjutImport').submit();
            } else {
                document.getElementById('action_import_val').value = 'batal';
                document.getElementById('formLanjutImport').submit();
            }
        });
    <?php elseif(!empty($status_upload)): ?>
        Swal.fire({
            icon: '<?= (strpos(strtolower($status_upload), 'berhasil') !== false || strpos(strtolower($status_upload), 'selesai') !== false) ? 'success' : 'error' ?>',
            title: 'Informasi Import',
            text: '<?= addslashes($status_upload) ?>',
            confirmButtonColor: '#0da15b'
        }).then(() => {
            window.location.href = 'kartu_tanda_santri.php?kategori=Lama';
        });
    <?php endif; ?>
</script>

</body>
</html>