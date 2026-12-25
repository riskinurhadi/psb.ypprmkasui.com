<?php
// =========================================================================
// ANTI TIMEOUT & MEMORY LIMITER (WAJIB DITARUH PALING ATAS)
// =========================================================================
set_time_limit(0);                 // Mengabaikan batas waktu eksekusi PHP
ini_set('max_execution_time', '0'); // Mengabaikan batas waktu eksekusi server
ini_set('memory_limit', '2048M');   // Memberikan izin memori RAM hingga 2 GB

session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    die("Akses ditolak.");
}

// =========================================================================
// ANTI FREEZE SESSION (Sangat Penting!)
// Melepas kunci sesi agar admin tetap bisa membuka menu lain di tab berbeda 
// saat proses eksport ZIP yang memakan waktu lama ini sedang berjalan di latar.
// =========================================================================
session_write_close(); 

require_once '../config.php';
require_once '../periode_helper.php';
require('fpdf/fpdf.php'); 

$conn->set_charset("utf8mb4");

$ta = get_selected_tahun_ajaran($conn);
$ta_p = $ta['sql_cond_p'];

// Karena session sudah ditutup, kita ambil data role & nama dari array session yang sudah di-copy
$role = $_SESSION['role'];
$nama_lengkap_admin = $_SESSION['nama_lengkap'];

if ($role != 'Developer' && $role != 'Super Admin' && $role != 'Admin Kesehatan') {
    die("Akses ditolak! Anda tidak memiliki izin.");
}

// Format Tanggal Indo
function tgl_indo($tanggal){
    if(empty($tanggal)) return '-';
	$bulan = array (1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');
	$pecahkan = explode('-', $tanggal);
	return $pecahkan[2] . ' ' . $bulan[ (int)$pecahkan[1] ] . ' ' . $pecahkan[0];
}

// --- QUERY DATA LENGKAP (HANYA YANG SUDAH DIPERIKSA) ---
$q_utama = $conn->query("
    SELECT p.no_pendaftaran, d.nama_lengkap, d.jenis_kelamin, d.tempat_lahir, d.tanggal_lahir, k.* 
    FROM pendaftaran p 
    JOIN data_diri d ON p.id = d.pendaftaran_id 
    JOIN data_kesehatan k ON p.id = k.pendaftaran_id 
    WHERE $ta_p AND k.catatan_kesehatan IS NOT NULL AND k.catatan_kesehatan != ''
");

if ($q_utama->num_rows == 0) {
    die("Belum ada data rekam medis yang sudah diperiksa. Tidak ada yang bisa dieksport.");
}

// ==========================================
// PERSIAPAN PEMBUATAN FILE ZIP
// ==========================================
$zip = new ZipArchive();
$zip_filename = "Export_Rekam_Medis_PSB_" . $ta['file_slug'] . "_" . date('Ymd_His') . ".zip";
// Buat path yang dijamin unik dan aman di sistem operasi aaPanel/Linux
$zip_path = tempnam(sys_get_temp_dir(), 'PSB_ZIP_') . '.zip';

if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
    die("Maaf, server tidak dapat membuat file ZIP. Pastikan izin folder temporary tersedia.");
}

$tanggal_cetak = tgl_indo(date('Y-m-d'));

// ==========================================
// LOOPING: GENERATE PDF PER SANTRI
// ==========================================
while ($data = $q_utama->fetch_assoc()) {
    
    $umur_santri = (new DateTime($data['tanggal_lahir']))->diff(new DateTime('today'))->y;

    // Logika Petugas Pemeriksa
    $nama_pemeriksa = $nama_lengkap_admin;
    $role_pemeriksa = $role;
    if (!empty($data['petugas_medis']) && $data['petugas_medis'] !== 'Admin Kesehatan') {
        $pecah_petugas = explode(' (', $data['petugas_medis']);
        $nama_pemeriksa = $pecah_petugas[0];
        $role_pemeriksa = isset($pecah_petugas[1]) ? rtrim($pecah_petugas[1], ')') : 'Bag. Kesehatan';
    }

    $pdf = new FPDF('P', 'mm', 'A4');
    $pdf->AddPage();
    $pdf->SetMargins(20, 20, 20);
    $pdf->SetAutoPageBreak(true, 20);

    // KOP SURAT
    $header_path = 'header/header_keuangan.png';
    if (file_exists($header_path)) {
        $pdf->Image($header_path, 5, 5, 195);
        $pdf->SetY(50); 
    } else {
        $pdf->SetFont('Arial', 'B', 14);
        $pdf->Cell(0, 6, 'PONDOK PESANTREN', 0, 1, 'C');
        $pdf->SetFont('Arial', 'B', 18);
        $pdf->SetTextColor(0, 100, 0); 
        $pdf->Cell(0, 8, "RAUDLATUL MUTA'ALLIMIN", 0, 1, 'C');
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(0, 5, 'JAYA TINGGI - KASUI - WAY KANAN - LAMPUNG', 0, 1, 'C');
        $pdf->SetLineWidth(0.5);
        $pdf->Line(20, $pdf->GetY() + 2, 190, $pdf->GetY() + 2);
        $pdf->Ln(10);
    }

    $pdf->SetFont('Arial', 'BU', 14);
    $pdf->Cell(0, 8, 'SURAT KETERANGAN PEMERIKSAAN KESEHATAN', 0, 1, 'C');
    $pdf->SetFont('Arial', '', 10);
    $pdf->Cell(0, 5, 'Nomor Rekam Medis: RM-' . $data['no_pendaftaran'], 0, 1, 'C');
    $pdf->Ln(5);

    $pdf->SetFont('Arial', '', 11);
    $pdf->MultiCell(0, 6, 'Berdasarkan hasil pemeriksaan fisik dan rekam medis yang telah dilakukan di Pos Kesehatan Pondok Pesantren Raudlatul Muta\'allimin, dengan ini menerangkan bahwa calon santri di bawah ini:', 0, 'J');
    $pdf->Ln(5);

    $pdf->SetX(25);
    $pdf->Cell(45, 6, 'Nama Lengkap', 0, 0); $pdf->Cell(5, 6, ':', 0, 0); 
    $pdf->SetFont('Arial', 'B', 11); $pdf->Cell(0, 6, strtoupper($data['nama_lengkap']), 0, 1);
    $pdf->SetFont('Arial', '', 11);

    $pdf->SetX(25);
    $pdf->Cell(45, 6, 'No. Pendaftaran', 0, 0); $pdf->Cell(5, 6, ':', 0, 0); $pdf->Cell(0, 6, $data['no_pendaftaran'], 0, 1);
    $pdf->SetX(25);
    $pdf->Cell(45, 6, 'Jenis Kelamin', 0, 0); $pdf->Cell(5, 6, ':', 0, 0); $pdf->Cell(0, 6, $data['jenis_kelamin'], 0, 1);
    $pdf->SetX(25);
    $pdf->Cell(45, 6, 'Tempat, Tgl Lahir', 0, 0); $pdf->Cell(5, 6, ':', 0, 0); $pdf->Cell(0, 6, $data['tempat_lahir'] . ', ' . tgl_indo($data['tanggal_lahir']) . ' ('.$umur_santri.' Tahun)', 0, 1);
    $pdf->Ln(5);

    $pdf->MultiCell(0, 6, 'Telah menjalani serangkaian pemeriksaan administrasi kesehatan dan fisik dengan rincian sebagai berikut:', 0, 'J');
    $pdf->Ln(3);

    $pdf->SetFont('Arial', 'B', 11);
    $pdf->SetFillColor(230, 230, 230);
    $pdf->Cell(60, 8, ' JENIS PEMERIKSAAN', 1, 0, 'L', true);
    $pdf->Cell(110, 8, ' HASIL PEMERIKSAAN', 1, 1, 'C', true);

    $pdf->SetFont('Arial', '', 11);
    $pdf->Cell(60, 8, ' Tinggi Badan', 1, 0, 'L'); $pdf->Cell(110, 8, ($data['tinggi_badan'] > 0 ? $data['tinggi_badan'].' cm' : '-'), 1, 1, 'C');
    $pdf->Cell(60, 8, ' Berat Badan', 1, 0, 'L'); $pdf->Cell(110, 8, ($data['berat_badan'] > 0 ? $data['berat_badan'].' kg' : '-'), 1, 1, 'C');
    $pdf->Cell(60, 8, ' Suhu Tubuh', 1, 0, 'L'); $pdf->Cell(110, 8, (!empty($data['suhu_tubuh']) ? $data['suhu_tubuh'].' ' . chr(176).'C' : '-'), 1, 1, 'C');
    $pdf->Cell(60, 8, ' Tensi Darah', 1, 0, 'L'); $pdf->Cell(110, 8, (!empty($data['tensi_darah']) ? $data['tensi_darah'].' mmHg' : '-'), 1, 1, 'C');
    $pdf->Cell(60, 8, ' Hemoglobin (HB)', 1, 0, 'L'); $pdf->Cell(110, 8, (!empty($data['hb']) ? $data['hb'].' g/dL' : '-'), 1, 1, 'C');
    $pdf->Cell(60, 8, ' Golongan Darah', 1, 0, 'L'); $pdf->Cell(110, 8, (!empty($data['golongan_darah']) ? $data['golongan_darah'] : '-'), 1, 1, 'C');

    $pdf->Cell(60, 12, ' Riwayat Penyakit', 1, 0, 'L');
    $riwayat = !empty($data['riwayat_penyakit']) ? $data['riwayat_penyakit'] : 'Tidak ada';
    $x_pos = $pdf->GetX(); $y_pos = $pdf->GetY();
    $pdf->MultiCell(110, 6, $riwayat, 0, 'C');
    $pdf->SetXY($x_pos, $y_pos); $pdf->Cell(110, 12, '', 1, 1, 'C');

    $pdf->Cell(60, 12, ' Kelainan Fisik', 1, 0, 'L');
    $kelainan = !empty($data['kelainan_fisik']) ? $data['kelainan_fisik'] : 'Tidak ditemukan kelainan';
    $x_pos = $pdf->GetX(); $y_pos = $pdf->GetY();
    $pdf->MultiCell(110, 6, $kelainan, 0, 'C');
    $pdf->SetXY($x_pos, $y_pos); $pdf->Cell(110, 12, '', 1, 1, 'C');

    $pdf->Ln(5);

    $pdf->SetFont('Arial', 'B', 11);
    $pdf->Cell(0, 6, 'Kesimpulan & Catatan Medis:', 0, 1, 'L');
    $pdf->SetFont('Arial', 'I', 11);
    $pdf->SetFillColor(250, 250, 250);
    $pdf->MultiCell(0, 7, $data['catatan_kesehatan'], 1, 'J', true);
    $pdf->Ln(5);

    $pdf->SetFont('Arial', '', 11);
    $pdf->MultiCell(0, 6, 'Demikian surat keterangan pemeriksaan ini dibuat dengan sebenar-benarnya untuk dapat dipergunakan sebagai administrasi.', 0, 'J');

    $pdf->Ln(5);
    $pdf->SetX(120); $pdf->Cell(70, 6, 'Kasui, ' . $tanggal_cetak, 0, 1, 'C');
    $pdf->SetX(120); $pdf->Cell(70, 6, 'Petugas Pemeriksa,', 0, 1, 'C');
    $pdf->Ln(15); 
    $pdf->SetX(120); $pdf->SetFont('Arial', 'BU', 11); $pdf->Cell(70, 6, strtoupper($nama_pemeriksa), 0, 1, 'C');
    $pdf->SetX(120); $pdf->SetFont('Arial', '', 10); $pdf->Cell(70, 5, $role_pemeriksa, 0, 1, 'C');

    // --- RAHASIA ZIP: Output PDF dalam bentuk String ('S') ---
    $pdfData = $pdf->Output('S'); 

    // Bersihkan nama agar aman jadi nama file
    $nama_bersih = preg_replace('/[^a-zA-Z0-9_-]/', '_', $data['nama_lengkap']);
    $nama_pdf = $data['no_pendaftaran'] . "_" . $nama_bersih . ".pdf";

    // Masukkan String PDF ke dalam file ZIP
    $zip->addFromString($nama_pdf, $pdfData);
}

$zip->close();

// ==========================================
// PEMBERSIHAN BUFFER AGAR TIDAK CORRUPT 
// DAN DOWNLOAD OTOMATIS KE BROWSER
// ==========================================
if (ob_get_level()) {
    ob_end_clean();
}

header('Content-Type: application/zip');
header('Content-disposition: attachment; filename='.$zip_filename);
header('Content-Length: ' . filesize($zip_path));
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

readfile($zip_path);

// Hapus file ZIP sementara dari server
if(file_exists($zip_path)) {
    unlink($zip_path);
}
exit;
?>