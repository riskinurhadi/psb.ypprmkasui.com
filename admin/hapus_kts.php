<?php
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit;
}

require_once '../config.php';

$role = $_SESSION['role'] ?? '';
if ($role != 'Developer' && $role != 'Super Admin' && $role != 'Admin Pendaftaran') {
    die("Akses ditolak!");
}

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("ID tidak valid!");
}

$id = intval($_GET['id']);
$kategori = isset($_GET['kategori']) ? $_GET['kategori'] : 'Baru';

$conn->begin_transaction();
try {
    if ($kategori == 'Lama') {
        // Hapus dari tabel santri lama
        $stmt = $conn->prepare("DELETE FROM kts_santri_lama WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();
    } else {
        // Hapus dari tabel pendaftaran
        $stmt = $conn->prepare("DELETE FROM pendaftaran WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();
    }
    
    $conn->commit();
    $_SESSION['pesan'] = "Data berhasil dihapus.";
} catch (Exception $e) {
    $conn->rollback();
    $_SESSION['error'] = "Gagal menghapus data: " . $e->getMessage();
}

header("Location: kartu_tanda_santri.php?kategori=" . urlencode($kategori));
exit;
?>