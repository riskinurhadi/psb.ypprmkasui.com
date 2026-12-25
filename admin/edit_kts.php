<?php
session_start();

// Cek login
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit;
}

require_once '../config.php';
$conn->set_charset("utf8mb4");

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$kategori = isset($_GET['kategori']) ? $_GET['kategori'] : 'Baru';

// Ambil Data Santri Berdasarkan Kategori
$data = [];
if ($kategori == 'Lama') {
    $q = $conn->query("SELECT * FROM kts_santri_lama WHERE id = $id");
    if ($q && $q->num_rows > 0) {
        $data = $q->fetch_assoc();
    }
} else {
    // Kategori Baru (Dari tabel pendaftaran)
    $query = "
        SELECT 
            p.id, p.no_pendaftaran AS no_kts, p.pilihan_sekolah AS jenjang_sekolah, '-' AS kelas,
            d.nama_lengkap, d.nisn, d.tempat_lahir, d.tanggal_lahir, d.pas_foto,
            k.ayah_nama AS nama_wali, a.kecamatan AS alamat
        FROM pendaftaran p 
        JOIN data_diri d ON p.id = d.pendaftaran_id 
        LEFT JOIN data_keluarga k ON p.id = k.pendaftaran_id
        LEFT JOIN data_alamat a ON p.id = a.pendaftaran_id
        WHERE p.id = $id
    ";
    $q = $conn->query($query);
    if ($q && $q->num_rows > 0) {
        $data = $q->fetch_assoc();
    }
}

if (empty($data)) {
    die("Data santri tidak ditemukan!");
}

// PROSES SIMPAN DATA
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan_data'])) {
    $nama = $conn->real_escape_string($_POST['nama_lengkap']);
    $nisn = $conn->real_escape_string($_POST['nisn']);
    $jenjang = $conn->real_escape_string($_POST['jenjang_sekolah']);
    $kelas = $conn->real_escape_string($_POST['kelas']);
    $tmp_lahir = $conn->real_escape_string($_POST['tempat_lahir']);
    $tgl_lahir = $conn->real_escape_string($_POST['tanggal_lahir']);
    $wali = $conn->real_escape_string($_POST['nama_wali']);
    $alamat = $conn->real_escape_string($_POST['alamat']);
    
    // Proses Foto
    $foto_path = $data['pas_foto'] ?? '';
    
    // 1. Jika via Webcam (Base64)
    if (!empty($_POST['foto_data'])) {
        $img = $_POST['foto_data'];
        $img = str_replace('data:image/jpeg;base64,', '', $img);
        $img = str_replace(' ', '+', $img);
        $data_img = base64_decode($img);
        
        $file_name = 'kts_' . time() . '_' . $id . '.jpg';
        $file_dir = '../assets/uploads/kts/';
        
        if (!is_dir($file_dir)) mkdir($file_dir, 0777, true);
        $file_path = $file_dir . $file_name;
        
        if (file_put_contents($file_path, $data_img)) {
            if (!empty($foto_path) && file_exists('../' . $foto_path)) unlink('../' . $foto_path);
            $foto_path = 'assets/uploads/kts/' . $file_name;
        }
    } 
    // 2. Jika via Upload File Biasa
    elseif (!empty($_FILES['file_foto']['name'])) {
        $ext = strtolower(pathinfo($_FILES['file_foto']['name'], PATHINFO_EXTENSION));
        $file_name = 'kts_' . time() . '_' . $id . '.' . $ext;
        $file_dir = '../assets/uploads/kts/';
        
        if (!is_dir($file_dir)) mkdir($file_dir, 0777, true);
        
        if (move_uploaded_file($_FILES['file_foto']['tmp_name'], $file_dir . $file_name)) {
            if (!empty($foto_path) && file_exists('../' . $foto_path)) unlink('../' . $foto_path);
            $foto_path = 'assets/uploads/kts/' . $file_name;
        }
    }

    // Update ke Database
    if ($kategori == 'Lama') {
        $update_q = "UPDATE kts_santri_lama SET 
            nama_lengkap='$nama', nisn='$nisn', jenjang_sekolah='$jenjang', kelas='$kelas', 
            tempat_lahir='$tmp_lahir', tanggal_lahir='$tgl_lahir', nama_wali='$wali', 
            alamat='$alamat', pas_foto='$foto_path' WHERE id=$id";
        $conn->query($update_q);
    } else {
        $update_d = "UPDATE data_diri SET nama_lengkap='$nama', nisn='$nisn', tempat_lahir='$tmp_lahir', tanggal_lahir='$tgl_lahir', pas_foto='$foto_path' WHERE pendaftaran_id=$id";
        $update_p = "UPDATE pendaftaran SET pilihan_sekolah='$jenjang' WHERE id=$id";
        $update_k = "UPDATE data_keluarga SET ayah_nama='$wali' WHERE pendaftaran_id=$id";
        $update_a = "UPDATE data_alamat SET kecamatan='$alamat' WHERE pendaftaran_id=$id";
        $conn->query($update_d); $conn->query($update_p); $conn->query($update_k); $conn->query($update_a);
    }

    $_SESSION['pesan'] = "Data KTS berhasil diperbarui!";
    header("Location: kartu_tanda_santri.php?kategori=" . urlencode($kategori));
    exit;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Data KTS - PSB RM</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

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
        .card-custom { background: #ffffff; border-radius: 15px; border: none; box-shadow: 0 4px 15px rgba(0,0,0,0.02); padding: 25px; height: 100%; }

        .form-label { font-weight: 500; font-size: 0.85rem; color: var(--text-muted); margin-bottom: 5px; }
        .form-control, .form-select { border-radius: 10px; padding: 10px 15px; font-size: 0.9rem; border: 1px solid #cbd5e1; }
        .form-control:focus, .form-select:focus { border-color: var(--primary-green); box-shadow: 0 0 0 0.25rem rgba(13, 161, 91, 0.25); }
        
        .btn-solid-custom { background-color: var(--primary-green); color: #ffffff !important; font-weight: 500; border-radius: 50px; padding: 8px 25px; font-size: 0.9rem; transition: all 0.3s; border: none; text-decoration: none;}
        .btn-solid-custom:hover { background-color: var(--dark-green); transform: translateY(-2px); }
        
        .section-title { font-size: 1.1rem; font-weight: 700; color: var(--dark-green); margin-bottom: 20px; padding-bottom: 10px; border-bottom: 2px solid #f1f5f9; }
        
        #kamera-container { display: none; margin-top: 15px; text-align: center; }
        
        /* CSS Untuk Video dan Overlay Kamera 3x4 */
        #video-wrapper { position: relative; width: 100%; max-width: 320px; margin: 0 auto; overflow: hidden; border-radius: 10px; border: 2px dashed var(--primary-green); }
        #video { width: 100%; display: block; object-fit: cover;}
        
        .kamera-overlay { 
            position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%);
            height: 90%; aspect-ratio: 3/4; /* Ukuran Rasio 3x4 */
            border: 2px dashed rgba(255, 255, 255, 0.9);
            box-shadow: 0 0 0 200px rgba(0, 0, 0, 0.6); /* Menggelapkan area luar bingkai */
            pointer-events: none; 
        }
        
        /* Preview 3x4 */
        .foto-preview { width: 100%; max-width: 150px; border-radius: 10px; object-fit: cover; aspect-ratio: 3/4; border: 2px solid #cbd5e1; }
    </style>
</head>
<body>

<div class="admin-wrapper">
    <?php include 'sidebar.php'; ?>

    <div class="main-content">
        <div class="topbar-card">
            <div class="d-flex align-items-center gap-3">
                <a href="kartu_tanda_santri.php?kategori=<?= urlencode($kategori) ?>" class="btn btn-light shadow-sm" style="border-radius: 10px;"><i class="fas fa-arrow-left"></i></a>
                <div>
                    <h5 class="fw-bold text-dark m-0">Edit Data KTS (Santri <?= $kategori ?>)</h5>
                    <p class="text-muted m-0" style="font-size: 0.8rem;">No. KTS: <?= htmlspecialchars($data['no_kts'] ?? '-') ?></p>
                </div>
            </div>
        </div>

        <form action="" method="POST" enctype="multipart/form-data">
            <!-- Hidden input untuk menyimpan base64 foto kamera -->
            <input type="hidden" name="foto_data" id="foto_data">

            <div class="row">
                <!-- KOLOM KIRI: UPLOAD / KAMERA FOTO -->
                <div class="col-xl-4 col-lg-5 mb-4">
                    <div class="card-custom text-center">
                        <h6 class="section-title text-start"><i class="fas fa-camera text-primary-green me-2"></i> Pas Foto (3x4)</h6>
                        
                        <?php 
                        $foto_tampil = "../assets/img/avatar-placeholder.png"; 
                        if (!empty($data['pas_foto']) && file_exists('../' . $data['pas_foto'])) {
                            $foto_tampil = '../' . $data['pas_foto'];
                        }
                        ?>
                        
                        <img src="<?= $foto_tampil ?>" id="foto-preview" class="foto-preview mb-4 shadow-sm" alt="Preview Foto">

                        <div class="d-grid gap-2">
                            <button type="button" class="btn btn-outline-primary" style="border-radius: 50px;" onclick="bukaKamera()">
                                <i class="fas fa-camera me-1"></i> Buka Kamera / Webcam
                            </button>
                            <span class="text-muted" style="font-size: 0.8rem;">Atau Upload File</span>
                            <input class="form-control form-control-sm" type="file" name="file_foto" id="file_foto" accept="image/*" onchange="previewImage(this)">
                        </div>

                        <!-- Wadah Webcam dengan Overlay -->
                        <div id="kamera-container">
                            <div id="video-wrapper">
                                <video id="video" autoplay playsinline></video>
                                <div class="kamera-overlay"></div> <!-- Garis Bantu 3x4 -->
                            </div>
                            <canvas id="canvas-cam" style="display:none;"></canvas>
                            
                            <!-- Tombol Jepret dan Balik Kamera -->
                            <div class="d-flex justify-content-center gap-2 mt-3">
                                <button type="button" class="btn btn-secondary d-none" id="btnBalikKamera" style="border-radius: 50px;" title="Balik Kamera">
                                    <i class="fas fa-sync-alt"></i>
                                </button>
                                <button type="button" class="btn btn-danger" id="btnJepret" style="border-radius: 50px;">
                                    <i class="fas fa-bullseye me-1"></i> Ambil Foto
                                </button>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- KOLOM KANAN: IDENTITAS SANTRI -->
                <div class="col-xl-8 col-lg-7 mb-4">
                    <div class="card-custom">
                        <h6 class="section-title"><i class="fas fa-edit text-primary-green me-2"></i> Form Identitas Santri</h6>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Nama Lengkap Santri</label>
                                <input type="text" class="form-control" name="nama_lengkap" value="<?= htmlspecialchars(stripslashes($data['nama_lengkap'] ?? '')) ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">NISN</label>
                                <input type="text" class="form-control" name="nisn" value="<?= htmlspecialchars($data['nisn'] ?? '') ?>" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Jenjang Sekolah</label>
                                <select class="form-select" name="jenjang_sekolah" required>
                                    <?php 
                                    $jenjangs = ['RA', 'MI', 'MTs', 'MA', 'SMK'];
                                    $curr_jenjang = $data['jenjang_sekolah'] ?? '';
                                    foreach($jenjangs as $j) {
                                        $sel = ($curr_jenjang == $j) ? 'selected' : '';
                                        echo "<option value='$j' $sel>$j</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Kelas <small class="text-muted">(Penting untuk Santri Lama)</small></label>
                                <input type="text" class="form-control" name="kelas" value="<?= htmlspecialchars($data['kelas'] ?? '-') ?>">
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Tempat Lahir</label>
                                <input type="text" class="form-control" name="tempat_lahir" value="<?= htmlspecialchars($data['tempat_lahir'] ?? '') ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Tanggal Lahir</label>
                                <input type="date" class="form-control" name="tanggal_lahir" value="<?= htmlspecialchars($data['tanggal_lahir'] ?? '') ?>" required>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Nama Wali</label>
                                <input type="text" class="form-control" name="nama_wali" value="<?= htmlspecialchars($data['nama_wali'] ?? '') ?>" required>
                            </div>
                            <div class="col-md-6 mb-4">
                                <label class="form-label">Alamat Lengkap (Kecamatan/Desa)</label>
                                <input type="text" class="form-control" name="alamat" value="<?= htmlspecialchars($data['alamat'] ?? '') ?>" required>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end gap-2 mt-2 pt-3 border-top">
                            <a href="kartu_tanda_santri.php?kategori=<?= urlencode($kategori) ?>" class="btn btn-light" style="border-radius: 50px; font-weight: 500; padding: 8px 25px;">Batal</a>
                            <button type="submit" name="simpan_data" class="btn btn-solid-custom">
                                <i class="fas fa-save me-2"></i> Simpan Data & Foto
                            </button>
                        </div>

                    </div>
                </div>
            </div>
        </form>

    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<script>
    // Preview gambar jika upload via File
    function previewImage(input) {
        if (input.files && input.files[0]) {
            var reader = new FileReader();
            reader.onload = function(e) {
                document.getElementById('foto-preview').src = e.target.result;
                document.getElementById('foto_data').value = ""; // Kosongkan base64 kamera jika upload file
            }
            reader.readAsDataURL(input.files[0]);
        }
    }

    // ==========================================
    // LOGIKA KAMERA WEBCAM / HP
    // ==========================================
    const video = document.getElementById('video');
    const canvas = document.getElementById('canvas-cam');
    const context = canvas.getContext('2d');
    const kameraContainer = document.getElementById('kamera-container');
    const fotoPreview = document.getElementById('foto-preview');
    const btnJepret = document.getElementById('btnJepret');
    const inputFotoData = document.getElementById('foto_data');
    const btnBalikKamera = document.getElementById('btnBalikKamera');

    let currentStream = null;
    let useFrontCamera = true; // Default menggunakan kamera depan

    // Hentikan kamera yang sedang menyala
    function stopKamera() {
        if (currentStream) {
            currentStream.getTracks().forEach(track => track.stop());
        }
    }

    // Membuka kamera dengan spesifikasi menghadap depan/belakang
    async function startKamera() {
        stopKamera();
        
        const constraints = {
            video: {
                facingMode: (useFrontCamera ? "user" : "environment"),
                width: { ideal: 640 },
                height: { ideal: 480 }
            }
        };

        try {
            currentStream = await navigator.mediaDevices.getUserMedia(constraints);
            video.srcObject = currentStream;
            kameraContainer.style.display = 'block';
            
            // Tampilkan tombol putar kamera jika device punya lebih dari 1 kamera (seperti HP)
            navigator.mediaDevices.enumerateDevices().then(devices => {
                const videoInputs = devices.filter(device => device.kind === 'videoinput');
                if (videoInputs.length > 1) {
                    btnBalikKamera.classList.remove('d-none');
                }
            });
            
        } catch (err) {
            console.error("Gagal mengakses kamera:", err);
            Swal.fire({
                icon: 'error',
                title: 'Kamera Gagal',
                text: 'Pastikan perangkat ini memiliki kamera dan Anda telah memberikan izin akses ke browser.',
                confirmButtonColor: '#0da15b'
            });
        }
    }

    // Eksekusi Buka Kamera saat tombol ditekan
    function bukaKamera() {
        startKamera();
    }

    // Toggle Balik Kamera
    btnBalikKamera.addEventListener('click', () => {
        useFrontCamera = !useFrontCamera; // Balikkan mode kamera
        startKamera(); // Restart kamera dengan mode baru
    });

    // Eksekusi Jepret Foto
    btnJepret.addEventListener('click', () => {
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        
        // Membalik gambar secara horizontal HANYA JIKA pakai kamera depan (Mirror Effect)
        if (useFrontCamera) {
            context.translate(canvas.width, 0);
            context.scale(-1, 1);
        }
        
        // Gambar video ke canvas
        context.drawImage(video, 0, 0, canvas.width, canvas.height);
        
        // Kembalikan transformasi normal
        if (useFrontCamera) {
            context.translate(canvas.width, 0);
            context.scale(-1, 1);
        }

        // Ambil data gambar dalam bentuk base64
        const dataURL = canvas.toDataURL('image/jpeg', 0.9);
        
        // Masukkan ke pratinjau UI dan form input tersembunyi
        fotoPreview.src = dataURL;
        inputFotoData.value = dataURL; 
        document.getElementById('file_foto').value = ""; // Kosongkan input file biasa

        // Matikan kamera untuk menghemat resource
        stopKamera();
        kameraContainer.style.display = 'none';
        
        Swal.fire({
            icon: 'success',
            title: 'Berhasil Dijepret!',
            text: 'Foto telah diambil. Jangan lupa klik tombol Simpan Data di bawah.',
            timer: 2000,
            showConfirmButton: false
        });
    });
</script>

</body>
</html>