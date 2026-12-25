<?php
require_once 'config.php';
require_once 'periode_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$aktif = get_active_tahun_ajaran($conn);

echo json_encode([
    'id' => intval($aktif['id'] ?? 0),
    'nama_tahun' => (string)($aktif['nama_tahun'] ?? '2027/2028'),
    'kode_tahun' => (string)($aktif['kode_tahun'] ?? '27')
]);
