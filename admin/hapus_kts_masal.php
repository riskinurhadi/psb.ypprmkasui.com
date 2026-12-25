<?php
session_start();

// Cek login
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit;
}

require_once '../config.php';

$role = $_SESSION['role'] ?? '';
if ($role != 'Developer' && $role != 'Super Admin' && $role != 'Admin Pendaftaran') {
    die("Akses ditolak!");
}

$kategori = $_POST['kategori'] ?? 'Baru';
$redirect_url = 'kartu_tanda_santri.php?kategori=' . urlencode($kategori);

$title = '';
$text = '';
$icon = '';

// Validasi request POST dan pastikan array id_hapus ada
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_hapus']) && is_array($_POST['id_hapus'])) {
    
    // Bersihkan ID dengan memastikan semuanya adalah angka murni (integer)
    $ids = array_map('intval', $_POST['id_hapus']);
    $ids = array_filter($ids); // Buang jika ada value 0 atau kosong
    
    if (count($ids) > 0) {
        // Buat placeholder tanda tanya sejumlah data yang dihapus (?, ?, ?)
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        // Buat tipe data parameter ('i' untuk integer)
        $types = str_repeat('i', count($ids));
        
        $conn->begin_transaction();
        try {
            // Eksekusi penghapusan sesuai kategori
            if ($kategori == 'Lama') {
                $stmt = $conn->prepare("DELETE FROM kts_santri_lama WHERE id IN ($placeholders)");
            } else {
                $stmt = $conn->prepare("DELETE FROM pendaftaran WHERE id IN ($placeholders)");
            }
            
            // Bind parameter array secara dinamis
            $stmt->bind_param($types, ...$ids);
            $stmt->execute();
            $deleted_count = $stmt->affected_rows;
            $stmt->close();
            
            $conn->commit();
            
            // Set pesan sukses
            $title = 'Berhasil Dihapus!';
            $text = "$deleted_count data santri telah berhasil dihapus secara permanen.";
            $icon = 'success';
            
        } catch (Exception $e) {
            $conn->rollback();
            // Set pesan error yang mudah dipahami orang awam
            $title = 'Gagal Menghapus!';
            $text = 'Terjadi kendala pada server saat menghapus data. Silakan coba lagi.';
            $icon = 'error';
        }
    } else {
        $title = 'Peringatan!';
        $text = 'ID data tidak valid.';
        $icon = 'warning';
    }
} else {
    $title = 'Oops!';
    $text = 'Tidak ada data yang dipilih untuk dihapus.';
    $icon = 'info';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Memproses Hapus Data...</title>
    <!-- Load Font & SweetAlert2 -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        body { font-family: 'Poppins', sans-serif; background-color: #f4f7fa; display: none; }
    </style>
</head>
<body>
    <script>
        // Tampilkan SweetAlert2 langsung saat halaman dimuat
        document.body.style.display = 'block';
        Swal.fire({
            title: '<?= $title ?>',
            text: '<?= addslashes($text) ?>',
            icon: '<?= $icon ?>',
            confirmButtonColor: '#0da15b',
            confirmButtonText: 'Kembali'
        }).then((result) => {
            // Kembali ke halaman KTS setelah tombol diklik
            window.location.href = '<?= $redirect_url ?>';
        });
    </script>
</body>
</html>