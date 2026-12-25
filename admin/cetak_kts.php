<?php
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    die("Akses ditolak.");
}

require_once '../config.php';
$conn->set_charset("utf8mb4");

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("ID Pendaftaran tidak valid!");
}
$id = intval($_GET['id']);
$kategori = isset($_GET['kategori']) ? $_GET['kategori'] : 'Baru';

// ==========================================
// 1. AMBIL DATA BERDASARKAN KATEGORI (BARU / LAMA)
// ==========================================
if ($kategori == 'Lama') {
    $q_data = $conn->query("
        SELECT 
            no_kts AS no_pendaftaran, created_at, 
            nama_lengkap, nisn, tempat_lahir, tanggal_lahir, 
            nama_wali AS ayah_nama, '' AS wali_nama, 
            alamat AS kecamatan, pas_foto 
        FROM kts_santri_lama 
        WHERE id = $id
    ");
} else {
    // Diubah: Memanggil d.pas_foto dari tabel data_diri
    $q_data = $conn->query("
        SELECT p.no_pendaftaran, p.created_at, 
               d.nama_lengkap, d.nisn, d.tempat_lahir, d.tanggal_lahir, d.pas_foto, 
               k.ayah_nama, k.wali_nama, 
               a.kecamatan 
        FROM pendaftaran p 
        JOIN data_diri d ON p.id = d.pendaftaran_id 
        LEFT JOIN data_keluarga k ON p.id = k.pendaftaran_id 
        LEFT JOIN data_alamat a ON p.id = a.pendaftaran_id 
        WHERE p.id = $id
    ");
}

if (!$q_data || $q_data->num_rows == 0) {
    die("Data pendaftar tidak ditemukan.");
}
$data = $q_data->fetch_assoc();

// ==========================================
// 2. PERSIAPAN DATA TEKS (DENGAN STRIPSLASHES)
// ==========================================
function tgl_indo($tanggal){
    if(empty($tanggal) || $tanggal == '0000-00-00') return '-';
    $bulan = array (1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');
    $pecahkan = explode('-', $tanggal);
    return $pecahkan[2] . ' ' . $bulan[ (int)$pecahkan[1] ] . ' ' . $pecahkan[0];
}

$nama_lengkap = strtoupper(stripslashes($data['nama_lengkap'] ?? ''));
if(strlen($nama_lengkap) > 28) $nama_lengkap = substr($nama_lengkap, 0, 28) . '...';

$nisn = !empty($data['nisn']) ? $data['nisn'] : '-';
$ttl = stripslashes($data['tempat_lahir'] ?? '') . ', ' . tgl_indo($data['tanggal_lahir']);

$raw_wali = !empty($data['wali_nama']) ? $data['wali_nama'] : $data['ayah_nama'];
$nama_wali = stripslashes($raw_wali ?? '');

// Mengambil format penulisan asli dari database tanpa memaksakan huruf besar
$alamat = stripslashes($data['kecamatan'] ?? '-'); 

$tanggal_cetak = tgl_indo(date('Y-m-d'));

// ==========================================
// 3. PENGATURAN KANVAS GAMBAR (GD LIBRARY)
// Ukuran KTS Standar: 1011 x 638 pixel
// ==========================================
$canvas_w = 1011;
$canvas_h = 638;
$canvas = imagecreatetruecolor($canvas_w, $canvas_h);

// Warna Putih untuk background dasar jika blangko tidak ada
$bg_white = imagecolorallocate($canvas, 255, 255, 255);
imagefill($canvas, 0, 0, $bg_white);

// A. LOAD BACKGROUND BLANGKO
$blangko_path = file_exists('blangko/blangko_kts.png') ? 'blangko/blangko_kts.png' : (file_exists('blangko/blangko_kts.jpg') ? 'blangko/blangko_kts.jpg' : null);

if ($blangko_path) {
    // Sembunyikan warning profil warna sRGB dengan @
    $img_bg = @imagecreatefromstring(file_get_contents($blangko_path));
    if ($img_bg) {
        imagecopyresampled($canvas, $img_bg, 0, 0, 0, 0, $canvas_w, $canvas_h, imagesx($img_bg), imagesy($img_bg));
        imagedestroy($img_bg);
    }
}

// B. PENGATURAN FONT & WARNA
$font_bold = __DIR__ . '/fonts/arialbd.ttf';
if (!file_exists($font_bold)) {
    die("Error: File font '$font_bold' tidak ditemukan! Harap upload file font arialbd.ttf ke folder admin/fonts/");
}

$color_text = imagecolorallocate($canvas, 11, 74, 105); // Biru Gelap
$color_placeholder = imagecolorallocate($canvas, 200, 200, 200);

// ==========================================
// C. LOAD FOTO SANTRI (VERSI 3x4 PROPOSIONAL)
// Ukuran disesuaikan agar pas di frame: 240 x 320 px (Rasio 3:4)
// ==========================================
$x_foto = 65; 
$y_foto = 205; 
$w_foto = 240; 
$h_foto = 320; // Rasio 3:4

$foto_tersedia = false;
if (!empty($data['pas_foto']) && file_exists('../' . $data['pas_foto'])) {
    $img_foto = @imagecreatefromstring(file_get_contents('../' . $data['pas_foto']));
    if ($img_foto) {
        // AMBIL UKURAN ASLI FOTO
        $w_src = imagesx($img_foto);
        $h_src = imagesy($img_foto);
        
        // HITUNG RASIO AUTO-CENTER CROP 
        $target_ratio = $w_foto / $h_foto;
        $src_ratio = $w_src / $h_src;
        
        if ($src_ratio > $target_ratio) {
            // Gambar asli lebih lebar (Landscape / Webcam) -> Potong Kanan Kiri
            $crop_w = round($h_src * $target_ratio);
            $crop_h = $h_src;
            $crop_x = round(($w_src - $crop_w) / 2); // Ambil tengah
            $crop_y = 0;
        } else {
            // Gambar asli lebih tinggi (Portrait) -> Potong Bawah
            $crop_w = $w_src;
            $crop_h = round($w_src / $target_ratio);
            $crop_x = 0;
            // Dibagi 4 agar porsi wajah di atas tidak terpotong
            $crop_y = round(($h_src - $crop_h) / 4); 
        }

        // Terapkan Crop dan Resize
        imagecopyresampled($canvas, $img_foto, $x_foto, $y_foto, (int)$crop_x, (int)$crop_y, $w_foto, $h_foto, (int)$crop_w, (int)$crop_h);
        imagedestroy($img_foto);
        $foto_tersedia = true;
    }
}

if (!$foto_tersedia) {
    imagefilledrectangle($canvas, $x_foto, $y_foto, $x_foto + $w_foto, $y_foto + $h_foto, $color_placeholder);
    imagettftext($canvas, 20, 0, $x_foto + 55, $y_foto + 165, $color_text, $font_bold, "FOTO 3x4");
}

// ==========================================
// D. TULIS TEKS KONTEN 
// ==========================================
$x_label = 340;
$x_colon = 515;
$x_value = 535; // Mulai isi baris identitas
$y_start = 255; // Mulai baris identitas sedikit diturunkan
$y_gap = 37;    // Jarak antar baris teks
$size_label = 16; // Ukuran Font

// Judul KTS
imagettftext($canvas, 25, 0, $x_label, 210, $color_text, $font_bold, "KARTU TANDA SANTRI");

// Baris 1: Nama Lengkap
imagettftext($canvas, $size_label, 0, $x_label, $y_start, $color_text, $font_bold, "Nama Lengkap");
imagettftext($canvas, $size_label, 0, $x_colon, $y_start, $color_text, $font_bold, ":");
imagettftext($canvas, $size_label, 0, $x_value, $y_start, $color_text, $font_bold, $nama_lengkap);

// Baris 2: NISN
imagettftext($canvas, $size_label, 0, $x_label, $y_start + ($y_gap * 1), $color_text, $font_bold, "NISN");
imagettftext($canvas, $size_label, 0, $x_colon, $y_start + ($y_gap * 1), $color_text, $font_bold, ":");
imagettftext($canvas, $size_label, 0, $x_value, $y_start + ($y_gap * 1), $color_text, $font_bold, $nisn);

// Baris 3: T.T.L
imagettftext($canvas, $size_label, 0, $x_label, $y_start + ($y_gap * 2), $color_text, $font_bold, "T.T.L");
imagettftext($canvas, $size_label, 0, $x_colon, $y_start + ($y_gap * 2), $color_text, $font_bold, ":");
imagettftext($canvas, $size_label, 0, $x_value, $y_start + ($y_gap * 2), $color_text, $font_bold, $ttl);

// Baris 4: Nama Wali
imagettftext($canvas, $size_label, 0, $x_label, $y_start + ($y_gap * 3), $color_text, $font_bold, "Nama Wali");
imagettftext($canvas, $size_label, 0, $x_colon, $y_start + ($y_gap * 3), $color_text, $font_bold, ":");
imagettftext($canvas, $size_label, 0, $x_value, $y_start + ($y_gap * 3), $color_text, $font_bold, strtoupper($nama_wali));

// Baris 5: Alamat (Wordwrap)
imagettftext($canvas, $size_label, 0, $x_label, $y_start + ($y_gap * 4), $color_text, $font_bold, "Alamat");
imagettftext($canvas, $size_label, 0, $x_colon, $y_start + ($y_gap * 4), $color_text, $font_bold, ":");
$alamat_wrap = wordwrap($alamat, 24, "\n");
$lines = explode("\n", $alamat_wrap);
foreach ($lines as $i => $line) {
    imagettftext($canvas, $size_label, 0, $x_value, $y_start + ($y_gap * 4) + ($i * 25), $color_text, $font_bold, trim($line));
}

// ==========================================
// E. STEMPEL & TANDA TANGAN
// ==========================================
$x_ttd = 740;
$y_ttd_start = 485;

imagettftext($canvas, 13, 0, $x_ttd + 20, $y_ttd_start, $color_text, $font_bold, "Way Kanan, " . $tanggal_cetak);
imagettftext($canvas, 13, 0, $x_ttd + 85, $y_ttd_start + 20, $color_text, $font_bold, "Pembina");

// 1. Gambar Stempel
$stempel_path = 'img/stemp2.png';
if (file_exists($stempel_path)) {
    $img_stempel = @imagecreatefromstring(file_get_contents($stempel_path));
    if ($img_stempel) {
        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $img_stempel, $x_ttd, $y_ttd_start + 25, 0, 0, 115, 115, imagesx($img_stempel), imagesy($img_stempel));
        imagedestroy($img_stempel);
    }
}

// 2. Gambar TTD
$ttd_path = 'img/ttd.png';
if (file_exists($ttd_path)) {
    $img_ttd = @imagecreatefromstring(file_get_contents($ttd_path));
    if ($img_ttd) {
        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $img_ttd, $x_ttd + 50, $y_ttd_start + 28, 0, 0, 190, 95, imagesx($img_ttd), imagesy($img_ttd));
        imagedestroy($img_ttd);
    }
}

// Tulis Nama Pimpinan di Bawah
imagettftext($canvas, 13, 0, $x_ttd + 75, $y_ttd_start + 125, $color_text, $font_bold, "KH. Marsudi");

// ==========================================
// 4. OUTPUT KE BROWSER SEBAGAI PNG
// ==========================================
header('Content-Type: image/png');
header('Content-Disposition: inline; filename="KTS_'.$data['no_pendaftaran'].'.png"');

imagepng($canvas, null, 0);
imagedestroy($canvas);
?>