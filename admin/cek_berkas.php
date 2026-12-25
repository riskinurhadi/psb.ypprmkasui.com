<?php
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit;
}

require_once '../config.php';
$conn->set_charset("utf8mb4");

$nama_lengkap_admin = $_SESSION['nama_lengkap'];
$role = $_SESSION['role'];

// Hanya Developer, Super Admin, dan Admin Pendaftaran yang boleh akses
if ($role != 'Developer' && $role != 'Super Admin' && $role != 'Admin Pendaftaran') {
    die("Akses ditolak! Anda tidak memiliki izin.");
}

$id_pendaftar = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id_pendaftar == 0) {
    die("ID Pendaftar tidak ditemukan.");
}

$status_pesan = '';

// --- PROSES UPLOAD ULANG BERKAS SATUAN (Jika ada yang diganti via Kamera/File) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['jenis_kolom']) && isset($_FILES['file_update'])) {
    $kolom = $_POST['jenis_kolom'];
    $file = $_FILES['file_update'];
    
    // Daftar kolom yang diizinkan untuk diupdate (Keamanan)
    $allowed_columns = ['pas_foto', 'kartu_keluarga', 'ktp_ortu', 'akta_kelahiran', 'ijazah_skhu', 'piagam_prestasi'];
    
    if (in_array($kolom, $allowed_columns) && $file['error'] == 0) {
        $q_no = $conn->query("SELECT no_pendaftaran FROM pendaftaran WHERE id = $id_pendaftar");
        $no_daftar = $q_no->fetch_assoc()['no_pendaftaran'];
        
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext == '') $ext = 'jpg';
        
        $dir = "../uploads/berkas/";
        if (!file_exists($dir)) mkdir($dir, 0777, true);
        
        $filename = "Update_" . $kolom . "_" . $no_daftar . "_" . time() . "." . $ext;
        $filepath = $dir . $filename;
        $db_filepath = "uploads/berkas/" . $filename;
        
        if (move_uploaded_file($file['tmp_name'], $filepath)) {
            // Hapus file lama jika ada
            $q_old = $conn->query("SELECT $kolom FROM data_berkas WHERE pendaftaran_id = $id_pendaftar");
            if ($q_old && $q_old->num_rows > 0) {
                $old_file = $q_old->fetch_assoc()[$kolom];
                if (!empty($old_file) && file_exists("../" . $old_file)) {
                    unlink("../" . $old_file);
                }
            }
            
            // Cek apakah data_berkas untuk pendaftaran_id ini sudah ada
            $cek_berkas = $conn->query("SELECT id FROM data_berkas WHERE pendaftaran_id = $id_pendaftar");
            if ($cek_berkas->num_rows > 0) {
                $conn->query("UPDATE data_berkas SET $kolom = '$db_filepath' WHERE pendaftaran_id = $id_pendaftar");
            } else {
                $conn->query("INSERT INTO data_berkas (pendaftaran_id, $kolom) VALUES ($id_pendaftar, '$db_filepath')");
            }
            $status_pesan = 'berkas_sukses';
        } else {
            $status_pesan = 'berkas_gagal';
        }
    }
}

// --- PROSES KEPUTUSAN VERIFIKASI AKHIR ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['keputusan_verifikasi'])) {
    $keputusan = $conn->real_escape_string($_POST['keputusan_verifikasi']);
    $catatan = $conn->real_escape_string($_POST['catatan_panitia']);
    
    if ($conn->query("UPDATE pendaftaran SET status_pendaftaran = '$keputusan' WHERE id = $id_pendaftar")) {
        $status_pesan = 'keputusan_sukses';
    } else {
        $status_pesan = 'keputusan_gagal';
    }
}

// --- AMBIL DATA PENDAFTAR & BERKAS LENGKAP ---
$query = "
    SELECT p.no_pendaftaran, p.status_pendaftaran, p.pilihan_sekolah, d.nama_lengkap, d.jenis_kelamin, b.* 
    FROM pendaftaran p 
    JOIN data_diri d ON p.id = d.pendaftaran_id 
    LEFT JOIN data_berkas b ON p.id = b.pendaftaran_id
    WHERE p.id = $id_pendaftar
";
$result = $conn->query($query);
if ($result->num_rows == 0) {
    die("Data tidak ditemukan.");
}
$data = $result->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cek Berkas: <?= htmlspecialchars($data['nama_lengkap']) ?></title>
    
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.1/cropper.min.css" rel="stylesheet">

    <style>
        :root { --primary-green: #0da15b; --bg-body: #f4f7fa; --text-dark: #1e293b; --text-muted: #64748b; }
        body { font-family: 'Poppins', sans-serif; background-color: var(--bg-body); color: var(--text-dark); font-size: 0.9rem; }
        
        .topbar-card { background: #ffffff; border-radius: 15px; box-shadow: 0 4px 15px rgba(0,0,0,0.02); display: flex; align-items: center; justify-content: space-between; padding: 15px 25px; margin-bottom: 25px; }
        .card-custom { background: #ffffff; border-radius: 15px; border: none; box-shadow: 0 4px 15px rgba(0,0,0,0.02); padding: 25px; margin-bottom: 20px;}

        .berkas-row { display: flex; align-items: center; justify-content: space-between; padding: 15px 0; border-bottom: 1px dashed #e2e8f0; }
        .berkas-row:last-child { border-bottom: none; }
        .berkas-title { font-weight: 600; color: var(--text-dark); font-size: 0.95rem;}
        .berkas-status { font-size: 0.8rem; font-weight: 500; padding: 4px 10px; border-radius: 8px; }
        .status-ada { background-color: #dcfce7; color: #16a34a; }
        .status-tidak { background-color: #fee2e2; color: #dc2626; }

        .btn-act { border: none; border-radius: 8px; padding: 6px 12px; font-size: 0.85rem; transition: 0.2s; color: white;}
        .btn-act-view { background-color: #0ea5e9; }
        .btn-act-view:hover { background-color: #0284c7; transform: translateY(-2px);}
        .btn-act-update { background-color: #f59e0b; }
        .btn-act-update:hover { background-color: #d97706; transform: translateY(-2px);}

        /* Kamera & Cropper Styles */
        #videoContainer { position: relative; overflow: hidden; border-radius: 8px; background-color: #000; display: flex; justify-content: center; align-items: center; min-height: 400px; }
        #videoStream { width: 100%; max-height: 60vh; object-fit: cover; }
        .img-container { max-height: 60vh; width: 100%; }
        .img-container img { display: block; max-width: 100%; }
        .camera-guide { position: absolute; top: 15%; bottom: 15%; left: 15%; right: 15%; border: 2px dashed rgba(255, 255, 255, 0.6); pointer-events: none; border-radius: 8px; }
    </style>
</head>
<body>

<div class="admin-wrapper" style="display: flex;">
    <?php include 'sidebar.php'; ?>

    <div class="main-content" style="flex-grow: 1; margin-left: 260px; padding: 30px; width: calc(100% - 260px);">
        
        <div class="topbar-card">
            <div class="d-flex align-items-center">
                <a href="verifikasi_berkas.php" class="btn btn-light me-3 shadow-sm" style="border-radius: 10px;"><i class="fas fa-arrow-left"></i></a>
                <div>
                    <h5 class="fw-bold text-dark m-0">Detail Berkas Fisik</h5>
                    <p class="text-muted m-0" style="font-size: 0.8rem;">Periksa dan putuskan status kelengkapan.</p>
                </div>
            </div>
            
            <div class="d-none d-md-block text-end">
                <div class="fw-bold" style="font-size: 0.9rem;"><?= htmlspecialchars($nama_lengkap_admin) ?></div>
                <div class="text-muted" style="font-size: 0.75rem;">Panitia Verifikasi</div>
            </div>
        </div>

        <div class="row g-4">
            
            <div class="col-lg-8">
                <div class="card-custom">
                    <div class="d-flex justify-content-between align-items-center mb-4 border-bottom pb-3">
                        <div>
                            <h5 class="fw-bold text-dark m-0"><i class="fas fa-folder-open text-primary-green me-2"></i> Kelengkapan Dokumen Fisik</h5>
                            <div class="text-muted mt-1" style="font-size: 0.8rem;">
                                <?= htmlspecialchars($data['nama_lengkap']) ?> - <?= htmlspecialchars($data['no_pendaftaran']) ?>
                            </div>
                        </div>
                    </div>

                    <?php 
                    $list_berkas = [
                        ['judul' => 'Pas Foto (3x4)', 'kolom' => 'pas_foto'],
                        ['judul' => 'Kartu Keluarga (KK)', 'kolom' => 'kartu_keluarga'],
                        ['judul' => 'KTP Orang Tua/Wali', 'kolom' => 'ktp_ortu'],
                        ['judul' => 'Akta Kelahiran', 'kolom' => 'akta_kelahiran'],
                        ['judul' => 'Ijazah / SKHU / SKL', 'kolom' => 'ijazah_skhu'],
                        ['judul' => 'Piagam Prestasi', 'kolom' => 'piagam_prestasi']
                    ];

                    foreach($list_berkas as $item):
                        $path = $data[$item['kolom']];
                        $ada = (!empty($path) && file_exists('../'.$path));
                    ?>
                        <div class="berkas-row">
                            <div>
                                <div class="berkas-title"><?= $item['judul'] ?></div>
                                <?php if($ada): ?>
                                    <span class="berkas-status status-ada"><i class="fas fa-check-circle me-1"></i> Tersedia</span>
                                <?php else: ?>
                                    <span class="berkas-status status-tidak"><i class="fas fa-times-circle me-1"></i> Tidak Ada</span>
                                <?php endif; ?>
                            </div>
                            <div class="d-flex gap-2">
                                <?php if($ada): ?>
                                    <a href="../<?= $path ?>" target="_blank" class="btn-act btn-act-view" title="Lihat/Download Dokumen">
                                        <i class="fas fa-eye"></i> Lihat
                                    </a>
                                <?php endif; ?>
                                <button type="button" class="btn-act btn-act-update" title="Update via Kamera" onclick="bukaModalKamera('<?= $item['kolom'] ?>', '<?= $item['judul'] ?>')">
                                    <i class="fas fa-camera"></i> Ganti
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card-custom bg-light">
                    <h5 class="fw-bold text-dark mb-3 border-bottom pb-2"><i class="fas fa-check-square text-primary-green me-2"></i> Keputusan Verifikasi Panitia</h5>
                    
                    <form action="" method="POST">
                        <div class="mb-3">
                            <label class="form-label text-dark fw-medium" style="font-size: 0.85rem;">Status Saat Ini</label>
                            <input type="text" class="form-control text-center fw-bold" value="<?= htmlspecialchars($data['status_pendaftaran']) ?>" disabled readonly>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label text-dark fw-medium" style="font-size: 0.85rem;">Ubah Status Kelengkapan</label>
                            <select class="form-select border-primary border-2 fw-bold" name="keputusan_verifikasi" required>
                                <option value="Menunggu Verifikasi" <?= $data['status_pendaftaran'] == 'Menunggu Verifikasi' ? 'selected' : '' ?>>Masih Menunggu</option>
                                <option value="Belum Lengkap" <?= $data['status_pendaftaran'] == 'Belum Lengkap' ? 'selected' : '' ?>>Berkas Belum Lengkap</option>
                                <option value="Lengkap" <?= $data['status_pendaftaran'] == 'Lengkap' ? 'selected' : '' ?>>Berkas Lengkap & Valid</option>
                            </select>
                        </div>
                        
                        <div class="mb-4">
                            <label class="form-label text-dark fw-medium" style="font-size: 0.85rem;">Catatan Khusus (Opsional)</label>
                            <textarea class="form-control" name="catatan_panitia" rows="3" placeholder="Contoh: KK kurang jelas, mohon bawa yang asli..."></textarea>
                        </div>

                        <button type="submit" class="btn w-100 text-white fw-bold py-2" style="background-color: var(--primary-green); border-radius: 50px;">
                            <i class="fas fa-save me-2"></i> Simpan Keputusan
                        </button>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- MODAL KAMERA & UPDATE BERKAS -->
<div class="modal fade" id="modalKamera" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="border-radius: 15px; border: none; overflow: hidden;">
            
            <form action="" method="POST" enctype="multipart/form-data" id="formUpdateBerkas">
                <input type="hidden" name="jenis_kolom" id="jenis_kolom">
                <input type="file" name="file_update" id="file_update" class="d-none" accept=".jpg, .jpeg, .png">
                
                <div class="modal-header text-white" style="background-color: #1e293b;">
                    <h5 class="modal-title"><i class="fas fa-camera me-2"></i> Update Berkas: <span id="judul_berkas_modal" class="text-warning"></span></h5>
                    <button type="button" class="btn-close btn-close-white" aria-label="Close" onclick="closeCameraModal()"></button>
                </div>

                <div class="modal-body bg-dark p-2">
                    
                    <!-- Fitur Magic Background (Hanya muncul jika Pas Foto) -->
                    <div class="form-check form-switch p-3 bg-light rounded border mb-2 d-none" id="magicBgContainer">
                        <input class="form-check-input ms-0 me-2" type="checkbox" id="toggleRedBg" value="1" checked style="width: 2.5em; height: 1.25em; cursor:pointer;">
                        <input type="hidden" id="is_pas_foto" value="0">
                        <label class="form-check-label fw-bold text-dark" for="toggleRedBg" style="cursor:pointer;"><i class="fas fa-magic text-warning me-1"></i> AI Hapus Latar & Ganti Merah</label>
                        <small class="d-block text-muted mt-1" style="font-size: 0.75rem;">Otomatis menyeleksi orang dan mengganti background menjadi warna merah (Photoroom API).</small>
                    </div>

                    <!-- Area Video Kamera -->
                    <div id="videoContainer">
                        <video id="videoStream" autoplay playsinline></video>
                        <div class="camera-guide" id="cameraGuide"></div>
                    </div>
                    
                    <!-- Area Hasil Jepretan -->
                    <canvas id="canvasCapture" style="display: none;"></canvas>
                    <div class="img-container d-none" id="imageResultContainer">
                        <img id="imageResult" src="">
                    </div>
                    
                    <!-- Toolbar Cropper -->
                    <div id="cropperTools" class="d-none mt-3 mb-2 px-3">
                        <div class="row g-2 justify-content-center">
                            <div class="col-auto text-center">
                                <span class="text-white d-block mb-1" style="font-size: 0.75rem;">Potong Dokumen</span>
                                <div class="btn-group" role="group">
                                    <button type="button" class="btn btn-outline-light btn-sm" onclick="setCropRatio(215/330)">F4 (Kertas)</button>
                                    <button type="button" class="btn btn-outline-light btn-sm" onclick="setCropRatio(210/297)">A4</button>
                                    <button type="button" class="btn btn-outline-light btn-sm" onclick="setCropRatio(3/4)" id="btnRatioPasFoto">3x4 (Foto)</button>
                                    <button type="button" class="btn btn-outline-light btn-sm" onclick="setCropRatio(NaN)">Bebas</button>
                                </div>
                            </div>
                            <div class="col-auto text-center">
                                <span class="text-white d-block mb-1" style="font-size: 0.75rem;">Putar & Balik</span>
                                <div class="btn-group" role="group">
                                    <button type="button" class="btn btn-outline-info btn-sm" onclick="rotateImage(-90)"><i class="fas fa-undo"></i></button>
                                    <button type="button" class="btn btn-outline-info btn-sm" onclick="rotateImage(90)"><i class="fas fa-redo"></i></button>
                                    <button type="button" class="btn btn-outline-info btn-sm" onclick="flipImage(true)"><i class="fas fa-arrows-alt-h"></i></button>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
                
                <div class="modal-footer justify-content-center bg-dark border-top-0">
                    <button type="button" class="btn btn-warning fw-bold d-none" id="btnUlangi"><i class="fas fa-redo me-1"></i> Ulangi Jepret</button>
                    <button type="button" class="btn btn-primary fw-bold" id="btnJepret"><i class="fas fa-camera text-white me-1"></i> Jepret Dokumen</button>
                    <button type="button" class="btn btn-success fw-bold d-none" id="btnGunakan"><i class="fas fa-cloud-upload-alt me-1"></i> Simpan & Unggah ke Server</button>
                </div>
            </form>

        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.1/cropper.min.js"></script>

<script>
    $(document).ready(function() {
        document.getElementById('sidebarToggle').addEventListener('click', function() {
            document.getElementById('sidebar').classList.toggle('active');
        });

        <?php if ($status_pesan == 'berkas_sukses'): ?>
            Swal.fire({ icon: 'success', title: 'Berhasil!', text: 'Dokumen berhasil diperbarui.', confirmButtonColor: '#0da15b', timer: 2000, showConfirmButton: false });
        <?php elseif ($status_pesan == 'berkas_gagal'): ?>
            Swal.fire({ icon: 'error', title: 'Gagal!', text: 'Gagal mengunggah dokumen baru.', confirmButtonColor: '#ef4444' });
        <?php elseif ($status_pesan == 'keputusan_sukses'): ?>
            Swal.fire({ icon: 'success', title: 'Tersimpan!', text: 'Keputusan verifikasi telah disimpan.', confirmButtonColor: '#0da15b', timer: 2000, showConfirmButton: false });
        <?php elseif ($status_pesan == 'keputusan_gagal'): ?>
            Swal.fire({ icon: 'error', title: 'Gagal!', text: 'Gagal menyimpan status verifikasi.', confirmButtonColor: '#ef4444' });
        <?php endif; ?>
    });

    // ==========================================
    // CROPPER.JS & KAMERA INTEGRATION
    // ==========================================
    const cameraModalEl = document.getElementById('modalKamera');
    const videoStream = document.getElementById('videoStream');
    const videoContainer = document.getElementById('videoContainer');
    const canvasCapture = document.getElementById('canvasCapture');
    const imageResult = document.getElementById('imageResult');
    const imageResultContainer = document.getElementById('imageResultContainer');
    
    const btnJepret = document.getElementById('btnJepret');
    const btnUlangi = document.getElementById('btnUlangi');
    const btnGunakan = document.getElementById('btnGunakan');
    const cropperTools = document.getElementById('cropperTools');
    
    let stream = null;
    let cropper = null;
    let scaleX = 1;
    let scaleY = 1;

    function bukaModalKamera(kolom, judul) {
        document.getElementById('jenis_kolom').value = kolom;
        document.getElementById('judul_berkas_modal').innerText = judul;
        
        // Memunculkan toggle Magic AI khusus jika Pas Foto
        if (kolom === 'pas_foto') {
            document.getElementById('magicBgContainer').classList.remove('d-none');
            document.getElementById('is_pas_foto').value = '1';
        } else {
            document.getElementById('magicBgContainer').classList.add('d-none');
            document.getElementById('is_pas_foto').value = '0';
        }
        
        var myModal = new bootstrap.Modal(cameraModalEl);
        myModal.show();
    }

    function closeCameraModal() {
        if (stream) stream.getTracks().forEach(track => track.stop());
        if(cropper) { cropper.destroy(); cropper = null; }
        bootstrap.Modal.getInstance(cameraModalEl).hide();
    }

    cameraModalEl.addEventListener('shown.bs.modal', async function () {
        try {
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            videoStream.srcObject = stream;
            resetToCameraView();
        } catch (err) {
            closeCameraModal();
            Swal.fire({ icon: 'error', title: 'Kamera Error', text: 'Browser tidak dapat mengakses kamera.', confirmButtonColor: '#0da15b' });
        }
    });

    cameraModalEl.addEventListener('hidden.bs.modal', function() {
        if (stream) stream.getTracks().forEach(track => track.stop());
        if(cropper) { cropper.destroy(); cropper = null; }
    });

    function resetToCameraView() {
        if(cropper) { cropper.destroy(); cropper = null; }
        scaleX = 1; scaleY = 1;
        
        videoContainer.classList.remove('d-none');
        imageResultContainer.classList.add('d-none');
        cropperTools.classList.add('d-none');
        
        btnJepret.classList.remove('d-none');
        btnUlangi.classList.add('d-none');
        btnGunakan.classList.add('d-none');
    }

    btnJepret.onclick = function() {
        canvasCapture.width = videoStream.videoWidth;
        canvasCapture.height = videoStream.videoHeight;
        
        const ctx = canvasCapture.getContext('2d');
        ctx.drawImage(videoStream, 0, 0, canvasCapture.width, canvasCapture.height);
        
        imageResult.src = canvasCapture.toDataURL('image/jpeg', 1.0);
        
        videoContainer.classList.add('d-none');
        imageResultContainer.classList.remove('d-none');
        cropperTools.classList.remove('d-none');
        
        btnJepret.classList.add('d-none');
        btnUlangi.classList.remove('d-none');
        btnGunakan.classList.remove('d-none');
        
        let defaultRatio = NaN;
        if (document.getElementById('jenis_kolom').value === 'pas_foto') {
            defaultRatio = 3/4;
        }

        cropper = new Cropper(imageResult, {
            aspectRatio: defaultRatio,
            viewMode: 1,
            autoCropArea: 0.9, 
            background: false
        });
    };

    function setCropRatio(ratio) { if(cropper) cropper.setAspectRatio(ratio); }
    function rotateImage(degree) { if(cropper) cropper.rotate(degree); }
    function flipImage(horizontal) {
        if(!cropper) return;
        scaleX = scaleX === 1 ? -1 : 1;
        cropper.scaleX(scaleX);
    }

    btnUlangi.onclick = function() { resetToCameraView(); };

    btnGunakan.onclick = async function() {
        if(!cropper) return;
        
        let originalText = btnGunakan.innerHTML;
        const isPasFoto = document.getElementById('is_pas_foto').value === '1';
        const isRedBg = document.getElementById('toggleRedBg').checked;

        btnGunakan.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Memproses...';
        btnGunakan.classList.add('disabled');
        btnUlangi.classList.add('disabled');
        
        let croppedCanvas = cropper.getCroppedCanvas({ maxWidth: 1500, maxHeight: 1500 });

        croppedCanvas.toBlob(async function(blob) {
            let finalBlob = blob;

            // JIKA TOGGLE GANTI BACKGROUND AKTIF & INI PAS FOTO
            if (isRedBg && isPasFoto) {
                try {
                    btnGunakan.innerHTML = '<i class="fas fa-magic fa-spin me-1"></i> Photoroom Sedang Memproses...';
                    
                    // --- KONFIGURASI PHOTOROOM API ---
                    // Dapatkan API Key gratis (sandbox) dari: https://www.photoroom.com/api
                    const photoroomApiKey = 'sandbox_sk_pr_default_fd44866fb2ec5ecb789bd2e7df6464773f0e38b6'; 
                    
                    let formData = new FormData();
                    formData.append('image_file', blob);
                    
                    // 1. Kirim gambar ke Server API Photoroom (sangat cepat)
                    const response = await fetch('https://sdk.photoroom.com/v1/segment', {
                        method: 'POST',
                        headers: {
                            'x-api-key': photoroomApiKey
                        },
                        body: formData
                    });

                    if (!response.ok) {
                        throw new Error('Kode Error: ' + response.status);
                    }
                    
                    // 2. Terima gambar orang yang sudah transparan (PNG)
                    let transparentBlob = await response.blob();
                    
                    // 3. Buat objek gambar virtual dari hasil Photoroom
                    let imgObj = new Image();
                    let transparentUrl = URL.createObjectURL(transparentBlob);
                    imgObj.src = transparentUrl;
                    await new Promise(r => imgObj.onload = r);
                    
                    // 4. Buat Canvas baru untuk mencampur Warna Merah + Orang transparan
                    let newCanvas = document.createElement('canvas');
                    newCanvas.width = imgObj.width;
                    newCanvas.height = imgObj.height;
                    let ctx = newCanvas.getContext('2d');
                    
                    // Isi canvas dengan warna Merah Resmi Pas Foto (#db0000)
                    ctx.fillStyle = '#db0000';
                    ctx.fillRect(0, 0, newCanvas.width, newCanvas.height);
                    
                    // Timpa dengan foto orang
                    ctx.drawImage(imgObj, 0, 0);
                    
                    // 5. Jadikan Blob JPG kembali siap diupload
                    finalBlob = await new Promise(r => newCanvas.toBlob(r, 'image/jpeg', 0.95));
                    
                } catch (err) {
                    console.error("Gagal ganti background:", err);
                    Swal.fire('Oops!', 'Koneksi ke Photoroom gagal (' + err.message + '). Pastikan API Key benar. Foto akan disimpan dalam versi aslinya (tanpa ubah background).', 'warning');
                    // Jika gagal, finalBlob akan tetap menggunakan foto potongan asli (blob pertama)
                }
            }

            // Simpan finalBlob ke dalam input file di form modal
            const fileName = `Scan_${new Date().getTime()}.jpg`;
            const file = new File([finalBlob], fileName, { type: "image/jpeg", lastModified: new Date().getTime() });
            
            const dataTransfer = new DataTransfer();
            dataTransfer.items.add(file);
            document.getElementById('file_update').files = dataTransfer.files;
            
            // Submit form secara otomatis
            document.getElementById('formUpdateBerkas').submit();
            
        }, 'image/jpeg', 0.90);
    };
</script>

</body>
</html>