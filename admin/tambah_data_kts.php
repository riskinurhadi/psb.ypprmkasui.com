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

// HAK AKSES: Developer, Super Admin, dan Admin Pendaftaran
if ($role != 'Developer' && $role != 'Super Admin' && $role != 'Admin Pendaftaran') {
    die("Akses ditolak! Anda tidak memiliki izin untuk menambah Data KTS.");
}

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
// PROSES SIMPAN DATA KTS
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
    $kategori_santri = trim($conn->real_escape_string($_POST['kategori_santri'] ?? 'Baru'));
    
    // Generate No Pendaftaran Khusus KTS
    $no_pendaftaran = 'KTS-' . date('YmdHis') . rand(10, 99);
    $pilihan_sekolah = $jenjang_sekolah ?: '-';
    $status_pendaftaran = 'Lengkap';

    if ($kategori_santri == 'Lama') {
        // INSERT KE TABEL KHUSUS SANTRI LAMA
        try {
            $stmt_lama = $conn->prepare("INSERT INTO kts_santri_lama (no_kts, nama_lengkap, nisn, jenjang_sekolah, kelas, tempat_lahir, tanggal_lahir, nama_wali, alamat) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt_lama->bind_param("sssssssss", $no_pendaftaran, $nama_lengkap, $nisn, $jenjang_sekolah, $kelas, $tempat_lahir, $tanggal_lahir, $nama_wali, $alamat);
            $stmt_lama->execute();
            $stmt_lama->close();
            $status_pesan = 'sukses';
        } catch (Exception $e) {
            $status_pesan = 'gagal';
            $pesan_error = "Gagal menyimpan data santri lama. Error: " . $e->getMessage();
        }
    } else {
        // ==========================================
        // INSERT KE TABEL PENDAFTARAN (SANTRI BARU)
        // ==========================================
        $conn->begin_transaction();

        try {
            // 1. Simpan ke tabel pendaftaran
            $stmt_pendaftaran = $conn->prepare("INSERT INTO pendaftaran (no_pendaftaran, pilihan_sekolah, kategori_santri, status_pendaftaran) VALUES (?, ?, ?, ?)");
            $stmt_pendaftaran->bind_param("ssss", $no_pendaftaran, $pilihan_sekolah, $kategori_santri, $status_pendaftaran);
            $stmt_pendaftaran->execute();
            $pendaftaran_id = $conn->insert_id;
            $stmt_pendaftaran->close();

            // 2. Simpan ke tabel data_diri
            $stmt_diri = $conn->prepare("INSERT INTO data_diri (pendaftaran_id, nama_lengkap, nisn, tempat_lahir, tanggal_lahir) VALUES (?, ?, ?, ?, ?)");
            $stmt_diri->bind_param("issss", $pendaftaran_id, $nama_lengkap, $nisn, $tempat_lahir, $tanggal_lahir);
            $stmt_diri->execute();
            $stmt_diri->close();

            // 3. Simpan ke tabel data_keluarga
            $stmt_keluarga = $conn->prepare("INSERT INTO data_keluarga (pendaftaran_id, ayah_nama) VALUES (?, ?)");
            $stmt_keluarga->bind_param("is", $pendaftaran_id, $nama_wali);
            $stmt_keluarga->execute();
            $stmt_keluarga->close();

            // 4. Simpan ke tabel data_alamat
            $stmt_alamat = $conn->prepare("INSERT INTO data_alamat (pendaftaran_id, kecamatan) VALUES (?, ?)");
            $stmt_alamat->bind_param("is", $pendaftaran_id, $alamat);
            $stmt_alamat->execute();
            $stmt_alamat->close();

            $conn->commit();
            $status_pesan = 'sukses';
            
        } catch (Exception $e) {
            $conn->rollback();
            $status_pesan = 'gagal';
            $pesan_error = "Gagal menyimpan data santri baru. Error: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Data KTS - PSB RM</title>
    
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
        
        <div class="topbar-card">
            <div class="d-flex align-items-center">
                <a href="kartu_tanda_santri.php" class="btn btn-light me-3 shadow-sm" style="border-radius: 10px;">
                    <i class="fas fa-arrow-left"></i>
                </a>
                <div>
                    <h5 class="fw-bold text-dark m-0">Tambah Data KTS Manual</h5>
                    <p class="text-muted m-0" style="font-size: 0.8rem;">Input data khusus penerbitan Kartu Tanda Santri</p>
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
                    <h6 class="section-title"><i class="fas fa-user-plus text-primary-green me-2"></i> Form Isian Kartu Tanda Santri</h6>
                    
                    <form action="" method="POST" id="formTambahKTS">
                        <div class="row g-4">
                            <!-- Kategori Santri -->
                            <div class="col-md-12">
                                <label class="form-label fw-bold text-dark">Kategori Santri (Penting)</label>
                                <select class="form-select border-primary" name="kategori_santri" style="border-width: 2px;" required>
                                    <option value="" disabled selected>-- Pilih Status Santri --</option>
                                    <option value="Baru">Santri Baru (Baru Mendaftar)</option>
                                    <option value="Lama">Santri Lama (Telah Aktif/Naik Kelas)</option>
                                </select>
                            </div>

                            <div class="col-md-12"><hr class="text-muted m-0"></div>

                            <!-- Data Diri Utama -->
                            <div class="col-md-6">
                                <label class="form-label">Nama Lengkap Santri</label>
                                <input type="text" class="form-control" name="nama_lengkap" placeholder="Contoh: Ahmad Budi" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">NISN</label>
                                <input type="text" class="form-control" name="nisn" placeholder="Contoh: 0041234567" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Jenjang Pendidikan</label>
                                <select class="form-select" name="jenjang_sekolah" required>
                                    <option value="" disabled selected>-- Pilih Jenjang --</option>
                                    <option value="RA">RA</option>
                                    <option value="MI">MI</option>
                                    <option value="MTs">MTs</option>
                                    <option value="MA">MA</option>
                                    <option value="SMK">SMK</option>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Kelas (Kosongkan jika Santri Baru)</label>
                                <input type="text" class="form-control" name="kelas" placeholder="Contoh: VII, VIII, atau 1, 2">
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Tempat Lahir</label>
                                <input type="text" class="form-control" name="tempat_lahir" placeholder="Contoh: Way Kanan" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Tanggal Lahir</label>
                                <input type="date" class="form-control" name="tanggal_lahir" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Nama Wali (Ayah/Ibu/Wali)</label>
                                <input type="text" class="form-control" name="nama_wali" placeholder="Contoh: Budi Santoso" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Alamat / Kecamatan</label>
                                <input type="text" class="form-control" name="alamat" placeholder="Contoh: Kasui / Way Kanan" required>
                            </div>

                            <div class="col-md-12 mt-4 text-end">
                                <a href="kartu_tanda_santri.php" class="btn btn-light me-2" style="border-radius: 50px; font-weight: 500;">Batal</a>
                                <button type="submit" class="btn btn-solid-custom"><i class="fas fa-save me-2"></i> Simpan Data KTS</button>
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
                title: 'Tersimpan!',
                text: 'Data KTS berhasil ditambahkan.',
                confirmButtonColor: '#0da15b',
                confirmButtonText: 'Kembali ke Daftar KTS'
            }).then(() => {
                window.location.href = 'kartu_tanda_santri.php';
            });
        <?php elseif ($status_pesan == 'gagal'): ?>
            Swal.fire({
                icon: 'error',
                title: 'Gagal Menyimpan!',
                text: '<?= addslashes($pesan_error) ?>',
                confirmButtonColor: '#ef4444'
            });
        <?php endif; ?>

        document.getElementById('formTambahKTS').addEventListener('submit', function(e) {
            if('<?= $status_pesan ?>' !== 'sukses') {
                e.preventDefault();
                Swal.fire({
                    title: 'Simpan Data?',
                    text: "Pastikan data KTS sudah diisi dengan benar.",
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