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
// ANTI FREEZE SESSION
// Melepas kunci sesi agar admin tetap bisa membuka menu lain di tab berbeda 
// saat proses eksport ZIP yang memakan waktu lama ini sedang berjalan.
// =========================================================================
session_write_close(); 

require_once '../config.php';
require_once '../periode_helper.php';
require('fpdf/fpdf.php'); 

$conn->set_charset("utf8mb4");

$ta = get_selected_tahun_ajaran($conn);
$ta_p = $ta['sql_cond_p'];

// Mengambil copy data session
$role = $_SESSION['role'];
$nama_lengkap_admin = $_SESSION['nama_lengkap'];

if ($role != 'Developer' && $role != 'Super Admin' && $role != 'Admin Keuangan') {
    die("Akses ditolak! Anda tidak memiliki izin.");
}

// Format Tanggal Indo
function tgl_indo($tanggal){
    if(empty($tanggal)) return '-';
	$bulan = array (1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');
	$pecahkan = explode('-', $tanggal);
	return $pecahkan[2] . ' ' . $bulan[ (int)$pecahkan[1] ] . ' ' . $pecahkan[0];
}

// --- QUERY DATA PEMBAYARAN LENGKAP ---
$q_utama = $conn->query("
    SELECT p.no_pendaftaran, d.nama_lengkap, d.jenis_kelamin, p.pilihan_sekolah, b.* 
    FROM pendaftaran p 
    JOIN data_diri d ON p.id = d.pendaftaran_id 
    JOIN data_pembayaran b ON p.id = b.pendaftaran_id
    WHERE $ta_p
");

if ($q_utama->num_rows == 0) {
    die("Belum ada data pembayaran yang diinput. Tidak ada yang bisa dieksport.");
}

// ==========================================
// PERSIAPAN PEMBUATAN FILE ZIP
// ==========================================
$zip = new ZipArchive();
$zip_filename = "Export_Kuitansi_PSB_" . $ta['file_slug'] . "_" . date('Ymd_His') . ".zip";
// Buat path sementara yang aman di OS aaPanel/Linux
$zip_path = tempnam(sys_get_temp_dir(), 'KUITANSI_ZIP_') . '.zip';

if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
    die("Maaf, server tidak dapat membuat file ZIP. Pastikan izin folder temporary tersedia.");
}

$tanggal_cetak = tgl_indo(date('Y-m-d'));

// Target Biaya Statis (Tanpa Seragam)
$target_pendaftaran = 150000;
$target_bangunan = 2000000;
$target_fasilitas = 500000;
$target_tahunan = 1200000;
$target_bulanan = 550000;

// ==========================================
// LOOPING: GENERATE PDF KUITANSI PER SANTRI
// ==========================================
while ($data = $q_utama->fetch_assoc()) {
    
    $pdf = new FPDF('P', 'mm', 'A4');
    $pdf->AddPage();
    $pdf->SetMargins(15, 15, 15);
    $pdf->SetAutoPageBreak(true, 15);

    // KOP SURAT
    $header_path = 'header/header.png';
    if (file_exists($header_path)) {
        $pdf->Image($header_path, 15, 15, 180);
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
        $pdf->Line(15, $pdf->GetY() + 2, 195, $pdf->GetY() + 2);
        $pdf->Ln(10);
    }

    $pdf->SetFont('Arial', 'BU', 14);
    $pdf->Cell(0, 8, 'BUKTI PEMBAYARAN SANTRI BARU', 0, 1, 'C');
    $pdf->SetFont('Arial', '', 10);
    $pdf->Cell(0, 5, 'No. Ref: INV-' . $data['no_pendaftaran'] . '-' . date('my'), 0, 1, 'C');
    $pdf->Ln(8);

    // INFO SISWA
    $pdf->SetFont('Arial', 'B', 11);
    $pdf->Cell(35, 6, 'No. Pendaftaran', 0, 0); $pdf->Cell(5, 6, ':', 0, 0); $pdf->Cell(0, 6, $data['no_pendaftaran'], 0, 1);
    $pdf->Cell(35, 6, 'Nama Santri', 0, 0); $pdf->Cell(5, 6, ':', 0, 0); $pdf->Cell(0, 6, strtoupper($data['nama_lengkap']) . ' ('.$data['jenis_kelamin'].')', 0, 1);
    $pdf->Cell(35, 6, 'Jenjang', 0, 0); $pdf->Cell(5, 6, ':', 0, 0); $pdf->Cell(0, 6, $data['pilihan_sekolah'], 0, 1);
    $pdf->Ln(5);

    // TABEL RINCIAN BIAYA
    $pdf->SetFont('Arial', 'B', 10);
    $pdf->SetFillColor(13, 161, 91); // Primary Green
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell(10, 8, 'NO', 1, 0, 'C', true);
    $pdf->Cell(70, 8, 'RINCIAN PEMBAYARAN', 1, 0, 'C', true);
    $pdf->Cell(35, 8, 'TAGIHAN (Rp)', 1, 0, 'C', true);
    $pdf->Cell(35, 8, 'DIBAYAR (Rp)', 1, 0, 'C', true);
    $pdf->Cell(30, 8, 'SISA (Rp)', 1, 1, 'C', true);

    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFont('Arial', '', 10);

    // Fungsi Render Baris Helper
    $printRow = function($pdf, $no, $nama, $target, $bayar) {
        $sisa = $target - $bayar;
        if ($sisa < 0) $sisa = 0;
        
        $pdf->Cell(10, 8, $no, 1, 0, 'C');
        $pdf->Cell(70, 8, ' ' . $nama, 1, 0, 'L');
        $pdf->Cell(35, 8, number_format($target, 0, ',', '.'), 1, 0, 'R');
        $pdf->Cell(35, 8, number_format($bayar, 0, ',', '.'), 1, 0, 'R');
        
        if ($sisa > 0) $pdf->SetTextColor(220, 38, 38);
        $pdf->Cell(30, 8, number_format($sisa, 0, ',', '.'), 1, 1, 'R');
        $pdf->SetTextColor(0, 0, 0);
    };

    // Rincian Pembayaran (Hanya 5 Komponen)
    $printRow($pdf, 1, 'Pendaftaran', $target_pendaftaran, $data['bayar_pendaftaran']);
    $printRow($pdf, 2, 'Infaq Bangunan', $target_bangunan, $data['bayar_bangunan']);
    $printRow($pdf, 3, 'Infaq Kursi & Meja', $target_fasilitas, $data['bayar_fasilitas']);
    $printRow($pdf, 4, 'Kegiatan Tahunan', $target_tahunan, $data['bayar_tahunan']);
    $printRow($pdf, 5, 'Uang Bulanan (Asrama & Makan)', $target_bulanan, $data['bayar_bulanan']);

    // Footer Tabel (Total)
    $pdf->SetFont('Arial', 'B', 10);
    $pdf->SetFillColor(241, 245, 249);
    $pdf->Cell(80, 8, 'TOTAL KESELURUHAN', 1, 0, 'C', true);
    $pdf->Cell(35, 8, 'Rp ' . number_format($data['total_biaya'], 0, ',', '.'), 1, 0, 'R', true);
    $pdf->SetTextColor(13, 161, 91);
    $pdf->Cell(35, 8, 'Rp ' . number_format($data['jumlah_dibayar'], 0, ',', '.'), 1, 0, 'R', true);

    if ($data['sisa_tagihan'] > 0) {
        $pdf->SetTextColor(220, 38, 38);
    } else {
        $pdf->SetTextColor(0, 0, 0);
    }
    $pdf->Cell(30, 8, 'Rp ' . number_format($data['sisa_tagihan'], 0, ',', '.'), 1, 1, 'R', true);
    $pdf->SetTextColor(0, 0, 0);

    $pdf->Ln(5);

    // STATUS & CATATAN
    $pdf->SetFont('Arial', '', 10);
    if ($data['status_pembayaran'] == 'Lunas') {
        $pdf->SetTextColor(22, 163, 74);
        $pdf->SetFont('Arial', 'B', 14);
        $pdf->Cell(0, 8, 'STATUS: LUNAS', 0, 1, 'L');
    } else {
        $pdf->SetTextColor(220, 38, 38);
        $pdf->SetFont('Arial', 'B', 14);
        $pdf->Cell(0, 8, 'STATUS: BELUM LUNAS', 0, 1, 'L');
    }
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFont('Arial', 'I', 10);
    if (!empty($data['catatan_kesepakatan'])) {
        $pdf->MultiCell(0, 6, 'Catatan: ' . $data['catatan_kesepakatan'], 0, 'L');
    }

    // TANDA TANGAN KASIR
    $pdf->Ln(15);
    $pdf->SetFont('Arial', '', 10);
    $pdf->SetX(130); $pdf->Cell(60, 6, 'Kasui, ' . $tanggal_cetak, 0, 1, 'C');
    $pdf->SetX(130); $pdf->Cell(60, 6, 'Diterima Oleh,', 0, 1, 'C');
    $pdf->Ln(20); 

    // Ambil nama petugas yang menginput dari database
    $nama_kasir = !empty($data['petugas']) ? explode(' (', $data['petugas'])[0] : $nama_lengkap_admin;
    $role_kasir = !empty($data['petugas']) && strpos($data['petugas'], '(') !== false ? rtrim(explode(' (', $data['petugas'])[1], ')') : 'Bag. Keuangan';

    $pdf->SetX(130); $pdf->SetFont('Arial', 'BU', 11); $pdf->Cell(60, 6, strtoupper($nama_kasir), 0, 1, 'C');
    $pdf->SetX(130); $pdf->SetFont('Arial', '', 10); $pdf->Cell(60, 5, 'Petugas / ' . $role_kasir, 0, 1, 'C');

    $pdf->SetY(270);
    $pdf->SetFont('Arial', 'I', 8);
    $pdf->SetTextColor(100, 100, 100);
    $pdf->Cell(0, 5, '*Kuitansi ini dicetak otomatis oleh Sistem Informasi PSB - Pondok Pesantren Raudlatul Muta\'allimin.', 0, 1, 'C');
    $pdf->Cell(0, 5, '*Harap simpan bukti pembayaran ini dengan baik sebagai dokumen yang sah.', 0, 1, 'C');

    // --- RAHASIA ZIP: Output PDF dalam bentuk String ('S') ---
    $pdfData = $pdf->Output('S'); 

    // Bersihkan nama untuk filepath ZIP
    $nama_bersih = preg_replace('/[^a-zA-Z0-9_-]/', '_', $data['nama_lengkap']);
    $nama_pdf = $data['no_pendaftaran'] . "_Kuitansi_" . $nama_bersih . ".pdf";

    // Masukkan String PDF ke dalam file ZIP
    $zip->addFromString($nama_pdf, $pdfData);
}

$zip->close();

// ==========================================
// PEMBERSIHAN BUFFER AGAR TIDAK CORRUPT 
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

// Hapus file ZIP sementara
if(file_exists($zip_path)) {
    unlink($zip_path);
}
exit;
?>