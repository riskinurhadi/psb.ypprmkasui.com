<?php
session_start();

// Cek login
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit;
}

require_once '../config.php';
$conn->set_charset("utf8mb4");

$nama_lengkap_admin = $_SESSION['nama_lengkap'];
$role = $_SESSION['role'];
$username = $_SESSION['username'] ?? '';

// HAK AKSES
if ($role != 'Developer' && $role != 'Super Admin' && $role != 'Admin Pendaftaran') {
    die("Akses ditolak! Anda tidak memiliki izin untuk mengedit Data KTS.");
}

// Cek ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("ID Data tidak valid!");
}

$id_kts = intval($_GET['id']);
$status_pesan = '';
$pesan_error = '';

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

// ==========================================
// PROSES UPDATE DATA KTS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nama_lengkap = trim($conn->real_escape_string($_POST['nama_lengkap'] ?? ''));
    $nisn = trim($conn->real_escape_string($_POST['nisn'] ?? ''));
    $jenjang_sekolah = trim($conn->real_escape_string($_POST['jenjang_sekolah'] ?? ''));
    $kelas = trim($conn->real_escape_string($_POST['kelas'] ?? ''));
    $tempat_lahir = trim($conn->real_escape_string($_POST['tempat_lahir'] ?? ''));
    $tanggal_lahir = trim($conn->real_escape_string($_POST['tanggal_lahir'] ?? ''));
    $nama_wali = trim($conn->real_escape_string($_POST['nama_wali'] ?? ''));
    $alamat = trim($conn->real_escape_string($_POST['alamat'] ?? ''));

    try {
        $stmt_update = $conn->prepare("UPDATE kts_santri_lama SET nama_lengkap = ?, nisn = ?, jenjang_sekolah = ?, kelas = ?, tempat_lahir = ?, tanggal_lahir = ?, nama_wali = ?, alamat = ? WHERE id = ?");
        $stmt_update->bind_param("ssssssssi", $nama_lengkap, $nisn, $jenjang_sekolah, $kelas, $tempat_lahir, $tanggal_lahir, $nama_wali, $alamat, $id_kts);
        $stmt_update->execute();
        $stmt_update->close();
        
        $status_pesan = 'sukses';
    } catch (Exception $e) {
        $status_pesan = 'gagal';
        $pesan_error = "Gagal memperbarui data. Error: " . $e->getMessage();
    }
}

// ==========================================
// AMBIL DATA LAMA UNTUK DITAMPILKAN
// ==========================================
$q_data = $conn->query("SELECT * FROM kts_santri_lama WHERE id = $id_kts");
if ($q_data->num_rows == 0) {
    die("Data santri lama tidak ditemukan.");
}
$data = $q_data->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit KTS Santri Lama - PSB RM</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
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
        .card-custom { background: #ffffff; border-radius: 15px; border: none; box-shadow: 0 4px 15px rgba(0,0,0,0.02); padding: 30px; margin-bottom: 30px;}

        .form-label { font-weight: 500; font-size: 0.85rem; color: var(--text-muted); margin-bottom: 5px; }
        .form-control, .form-select { border-radius: 10px; padding: 10px 15px; font-size: 0.9rem; border: 1px solid #cbd5e1; }
        .form-control:focus, .form-select:focus { border-color: var(--primary-green); box-shadow: 0 0 0 0.25rem rgba(13, 161, 91, 0.25); }
        
        .btn-solid-custom { background-color: var(--primary-green); color: #ffffff !important; font-weight: 500; border-radius: 50px; padding: 10px 25px; font-size: 0.9rem; transition: all 0.3s; border: none;}
        .btn-solid-custom:hover { background-color: var(--dark-green); }
        
        .section-title { font-size: 1.1rem; font-weight: 700; color: var(--dark-green); margin-bottom: 20px; padding-bottom: 10px; border-bottom: 2px solid #f1f5f9; }
    </style>
</head>
<body>

<div class="admin-wrapper" style="display: flex;">
    <?php include 'sidebar.php'; ?>

    <div class="main-content" style="flex-grow: 1; margin-left: 260px; padding: 30px; width: calc(100% - 260px);">
        
        <!-- Topbar -->
        <div class="topbar-card">
            <div class="d-flex align-items-center">
                <a href="kartu_tanda_santri.php?kategori=Lama" class="btn btn-light me-3 shadow-sm" style="border-radius: 10px;">
                    <i class="fas fa-arrow-left"></i>
                </a>
                <div>
                    <h5 class="fw-bold text-dark m-0">Edit Data Santri Lama</h5>
                    <p class="text-muted m-0" style="font-size: 0.8rem;">No. KTS: <strong><?= htmlspecialchars($data['no_kts']) ?></strong></p>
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

        <div class="row justify-content-center">
            <div class="col-xl-8 col-lg-10">
                <div class="card-custom">
                    <h6 class="section-title"><i class="fas fa-edit text-primary-green me-2"></i> Form Perubahan Data KTS</h6>
                    
                    <form action="" method="POST" id="formEditKTS">
                        <div class="row g-4">
                            <div class="col-md-6">
                                <label class="form-label">Nama Lengkap Santri</label>
                                <input type="text" class="form-control" name="nama_lengkap" value="<?= htmlspecialchars($data['nama_lengkap']) ?>" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">NISN</label>
                                <input type="text" class="form-control" name="nisn" value="<?= htmlspecialchars($data['nisn']) ?>" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Jenjang Sekolah</label>
                                <select class="form-select" name="jenjang_sekolah" required>
                                    <option value="" disabled <?= empty($data['jenjang_sekolah']) ? 'selected' : '' ?>>-- Pilih Jenjang --</option>
                                    <option value="RA" <?= ($data['jenjang_sekolah'] ?? '') == 'RA' ? 'selected' : '' ?>>RA</option>
                                    <option value="MI" <?= ($data['jenjang_sekolah'] ?? '') == 'MI' ? 'selected' : '' ?>>MI</option>
                                    <option value="MTs" <?= ($data['jenjang_sekolah'] ?? '') == 'MTs' ? 'selected' : '' ?>>MTs</option>
                                    <option value="MA" <?= ($data['jenjang_sekolah'] ?? '') == 'MA' ? 'selected' : '' ?>>MA</option>
                                    <option value="SMK" <?= ($data['jenjang_sekolah'] ?? '') == 'SMK' ? 'selected' : '' ?>>SMK</option>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Kelas</label>
                                <input type="text" class="form-control" name="kelas" value="<?= htmlspecialchars($data['kelas'] ?? '') ?>" placeholder="Contoh: VII, VIII, IX, atau 1, 2" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Tempat Lahir</label>
                                <input type="text" class="form-control" name="tempat_lahir" value="<?= htmlspecialchars($data['tempat_lahir']) ?>" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Tanggal Lahir</label>
                                <input type="date" class="form-control" name="tanggal_lahir" value="<?= htmlspecialchars($data['tanggal_lahir']) ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Nama Wali (Ayah/Ibu/Wali)</label>
                                <input type="text" class="form-control" name="nama_wali" value="<?= htmlspecialchars($data['nama_wali']) ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Alamat / Kecamatan</label>
                                <input type="text" class="form-control" name="alamat" value="<?= htmlspecialchars($data['alamat'] ?? '') ?>" placeholder="Contoh: Kasui" required>
                            </div>

                            <div class="col-md-12 mt-4 text-end">
                                <a href="kartu_tanda_santri.php?kategori=Lama" class="btn btn-light me-2" style="border-radius: 50px; font-weight: 500;">Batal</a>
                                <button type="submit" class="btn btn-solid-custom"><i class="fas fa-save me-2"></i> Update Data KTS</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        <?php if ($status_pesan == 'sukses'): ?>
            Swal.fire({
                icon: 'success',
                title: 'Diperbarui!',
                text: 'Data Santri Lama berhasil disimpan.',
                confirmButtonColor: '#0da15b',
                confirmButtonText: 'Kembali ke Daftar KTS'
            }).then(() => {
                window.location.href = 'kartu_tanda_santri.php?kategori=Lama';
            });
        <?php elseif ($status_pesan == 'gagal'): ?>
            Swal.fire({
                icon: 'error',
                title: 'Gagal Memperbarui!',
                text: '<?= addslashes($pesan_error) ?>',
                confirmButtonColor: '#ef4444'
            });
        <?php endif; ?>

        document.getElementById('formEditKTS').addEventListener('submit', function(e) {
            if('<?= $status_pesan ?>' !== 'sukses') {
                e.preventDefault();
                Swal.fire({
                    title: 'Simpan Perubahan?',
                    text: "Pastikan data sudah diperbarui dengan benar.",
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#0da15b',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Ya, Simpan!',
                    cancelButtonText: 'Batal',
                    reverseButtons: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        this.submit();
                    }
                });
            }
        });
    });
</script>

</body>
</html>