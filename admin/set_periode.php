<?php
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit;
}

require_once '../config.php';
require_once '../periode_helper.php';

ensure_tahun_ajaran_schema($conn);

$raw_id = $_POST['tahun_ajaran_id'] ?? ($_GET['tahun_ajaran_id'] ?? '');

if ($raw_id === 'all') {
    $_SESSION['selected_tahun_ajaran_id'] = 'all';
} elseif (is_numeric($raw_id)) {
    $id_check = intval($raw_id);
    $q = $conn->query("SELECT id FROM tahun_ajaran WHERE id = $id_check LIMIT 1");
    if ($q && $q->num_rows > 0) {
        $_SESSION['selected_tahun_ajaran_id'] = $id_check;
    }
}

$raw_redirect = $_POST['redirect'] ?? ($_GET['redirect'] ?? 'index.php');
$clean_redirect = basename(parse_url($raw_redirect, PHP_URL_PATH) ?: 'index.php');

// Validasi hanya mengarah ke file PHP yang benar-benar ada di folder admin/
if (
    !preg_match('/^[a-zA-Z0-9_-]+\.php$/', $clean_redirect) ||
    !file_exists(__DIR__ . '/' . $clean_redirect) ||
    $clean_redirect === 'set_periode.php' ||
    $clean_redirect === 'logout.php'
) {
    $clean_redirect = 'index.php';
}

header("Location: " . $clean_redirect);
exit;
