<?php
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit;
}

require_once '../config.php';
require_once '../periode_helper.php';
$conn->set_charset("utf8mb4");

$ta = get_selected_tahun_ajaran($conn);
$ta_p = $ta['sql_cond_p'];

$nama_lengkap_admin = $_SESSION['nama_lengkap'];
$role = $_SESSION['role'];

// Hanya Developer, Super Admin, dan Admin Keuangan yang boleh akses
if ($role != 'Developer' && $role != 'Super Admin' && $role != 'Admin Keuangan') {
    die("Akses ditolak! Anda tidak memiliki izin untuk melihat laporan keuangan.");
}

// ==========================================
// TARGET BIAYA STATIS (Tanpa Seragam)
// ==========================================
$t_pendaftaran = 150000;
$t_bangunan = 2000000;
$t_fasilitas = 500000;
$t_tahunan = 1200000;
$t_bulanan = 550000;

// ==========================================
// VARIABEL PENAMPUNG DATA
// ==========================================
$sum_pendaftaran = 0; $lunas_pendaftaran = []; $belum_pendaftaran = [];
$sum_bangunan = 0; $lunas_bangunan = []; $belum_bangunan = [];
$sum_fasilitas = 0; $lunas_fasilitas = []; $belum_fasilitas = [];
$sum_tahunan = 0; $lunas_tahunan = []; $belum_tahunan = [];
$sum_bulanan = 0; $lunas_bulanan = []; $belum_bulanan = [];

$tracking_data = [];

// ==========================================
// QUERY AMBIL DATA KESELURUHAN
// ==========================================
$query = "
    SELECT 
        p.id, p.no_pendaftaran, d.nama_lengkap, d.jenis_kelamin, p.pilihan_sekolah,
        IFNULL(b.bayar_pendaftaran, 0) as b_daftar,
        IFNULL(b.bayar_bangunan, 0) as b_bangunan,
        IFNULL(b.bayar_fasilitas, 0) as b_fasilitas,
        IFNULL(b.bayar_tahunan, 0) as b_tahunan,
        IFNULL(b.bayar_bulanan, 0) as b_bulanan
    FROM pendaftaran p 
    JOIN data_diri d ON p.id = d.pendaftaran_id 
    LEFT JOIN data_pembayaran b ON p.id = b.pendaftaran_id
    WHERE $ta_p
    ORDER BY p.created_at DESC
";
$result = $conn->query($query);
$total_siswa = $result->num_rows;

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $id_siswa = $row['id'];

        // 1. Akumulasi Pendaftaran
        $sum_pendaftaran += $row['b_daftar'];
        if ($row['b_daftar'] >= $t_pendaftaran) $lunas_pendaftaran[] = $id_siswa; else $belum_pendaftaran[] = $id_siswa;

        // 2. Akumulasi Bangunan
        $sum_bangunan += $row['b_bangunan'];
        if ($row['b_bangunan'] >= $t_bangunan) $lunas_bangunan[] = $id_siswa; else $belum_bangunan[] = $id_siswa;

        // 3. Akumulasi Fasilitas
        $sum_fasilitas += $row['b_fasilitas'];
        if ($row['b_fasilitas'] >= $t_fasilitas) $lunas_fasilitas[] = $id_siswa; else $belum_fasilitas[] = $id_siswa;

        // 4. Akumulasi Tahunan
        $sum_tahunan += $row['b_tahunan'];
        if ($row['b_tahunan'] >= $t_tahunan) $lunas_tahunan[] = $id_siswa; else $belum_tahunan[] = $id_siswa;

        // 5. Akumulasi Bulanan
        $sum_bulanan += $row['b_bulanan'];
        if ($row['b_bulanan'] >= $t_bulanan) $lunas_bulanan[] = $id_siswa; else $belum_bulanan[] = $id_siswa;

        // --- MENGHITUNG PROGRES UNTUK TABEL TRACKING ---
        $p_daftar = $row['b_daftar'] >= $t_pendaftaran ? 100 : round(($row['b_daftar'] / $t_pendaftaran) * 100);
        $p_bangunan = $row['b_bangunan'] >= $t_bangunan ? 100 : round(($row['b_bangunan'] / $t_bangunan) * 100);
        $p_fasilitas = $row['b_fasilitas'] >= $t_fasilitas ? 100 : round(($row['b_fasilitas'] / $t_fasilitas) * 100);
        $p_tahunan = $row['b_tahunan'] >= $t_tahunan ? 100 : round(($row['b_tahunan'] / $t_tahunan) * 100);
        $p_bulanan = $row['b_bulanan'] >= $t_bulanan ? 100 : round(($row['b_bulanan'] / $t_bulanan) * 100);

        // Progres Keseluruhan (Total 5 Komponen)
        $total_target_siswa = $t_pendaftaran + $t_bangunan + $t_fasilitas + $t_tahunan + $t_bulanan;
        $total_bayar_siswa = $row['b_daftar'] + $row['b_bangunan'] + $row['b_fasilitas'] + $row['b_tahunan'] + $row['b_bulanan'];
        $p_total = $total_bayar_siswa >= $total_target_siswa ? 100 : round(($total_bayar_siswa / $total_target_siswa) * 100);

        $tracking_data[] = [
            'nama' => $row['nama_lengkap'],
            'jenjang' => $row['pilihan_sekolah'],
            'gender' => $row['jenis_kelamin'],
            'p_daftar' => $p_daftar,
            'p_bangunan' => $p_bangunan,
            'p_fasilitas' => $p_fasilitas,
            'p_tahunan' => $p_tahunan,
            'p_bulanan' => $p_bulanan,
            'p_total' => $p_total
        ];
    }
}

// ==========================================
// FUNGSI HELPER UI
// ==========================================
function getBarColor($percent) {
    if ($percent == 100) return '#10b981'; // Hijau Lunas
    if ($percent >= 50) return '#f59e0b'; // Kuning Setengah
    return '#ef4444'; // Merah Kurang
}

function renderProgressCard($id, $title, $icon, $color, $target_per_siswa, $terkumpul, $lunas_arr, $belum_arr, $total_siswa) {
    $pct_lunas = $total_siswa > 0 ? round((count($lunas_arr) / $total_siswa) * 100) : 0;
    
    echo "
    <div class='col-xl-4 col-md-6 mb-4'>
        <div class='card card-progress border-0 h-100 shadow-sm' style='border-radius:15px; overflow:hidden; border: 1px solid #f1f5f9 !important;'>
            <div class='card-body p-4'>
                <div class='d-flex align-items-center mb-3'>
                    <div style='width: 45px; height: 45px; border-radius: 12px; background-color: {$color}20; color: {$color}; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; margin-right: 15px;'>
                        <i class='{$icon}'></i>
                    </div>
                    <div>
                        <h6 class='fw-bold m-0 text-dark'>{$title}</h6>
                        <small class='text-muted'>Rp " . number_format($target_per_siswa,0,',','.') . " / Siswa</small>
                    </div>
                </div>
                
                <div class='d-flex justify-content-between align-items-end mb-1 mt-4'>
                    <span class='text-muted' style='font-size:0.8rem;'>Santri Lunas</span>
                    <span class='fw-bold' style='color: {$color};'>{$pct_lunas}% (" . count($lunas_arr) . " org)</span>
                </div>
                <div class='progress' style='height: 8px; border-radius: 10px; background-color: #f1f5f9;'>
                    <div class='progress-bar' role='progressbar' style='width: {$pct_lunas}%; background-color: {$color}; border-radius: 10px;'></div>
                </div>
                
                <div class='d-flex justify-content-between mt-3 mb-4 border-top pt-3'>
                    <div>
                        <div class='text-muted' style='font-size:0.75rem;'>Total Masuk</div>
                        <div class='fw-bold text-dark' style='font-size:0.9rem;'>Rp " . number_format($terkumpul,0,',','.') . "</div>
                    </div>
                    <div class='text-end'>
                        <div class='text-muted' style='font-size:0.75rem;'>Belum Lunas</div>
                        <div class='fw-bold text-danger' style='font-size:0.9rem;'>" . count($belum_arr) . " org</div>
                    </div>
                </div>

                <a href='laporan_detail.php?kategori={$id}' class='btn w-100 fw-medium text-white shadow-sm' style='background-color: {$color}; border-radius: 50px; font-size: 0.85rem; transition: 0.3s;' onmouseover=\"this.style.filter='brightness(0.9)'\" onmouseout=\"this.style.filter='none'\">
                    <i class='fas fa-list-ul me-2'></i> Lihat Daftar Santri
                </a>
            </div>
        </div>
    </div>";
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Keuangan - PSB RM</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">

    <style>
        :root { --primary-green: #0da15b; --bg-body: #f4f7fa; --text-dark: #1e293b; --text-muted: #64748b; }
        body { font-family: 'Poppins', sans-serif; background-color: var(--bg-body); color: var(--text-dark); font-size: 0.9rem; }
        
        .topbar-card { background: #ffffff; border-radius: 15px; box-shadow: 0 4px 15px rgba(0,0,0,0.02); display: flex; align-items: center; justify-content: space-between; padding: 15px 25px; margin-bottom: 25px; }
        .card-custom { background: #ffffff; border-radius: 15px; border: none; box-shadow: 0 4px 15px rgba(0,0,0,0.02); padding: 20px 25px; }

        .table-custom { width: 100%; border-collapse: separate; border-spacing: 0; }
        .table-custom thead th { background-color: #f8fafc; color: #64748b; font-size: 0.75rem; font-weight: 600; text-transform: uppercase; padding: 12px 15px; border-bottom: 1px solid #e2e8f0; border-top: none; white-space: nowrap; text-align: center;}
        .table-custom tbody td { padding: 12px 10px; vertical-align: middle; color: #334155; font-size: 0.85rem; font-weight: 500; border-bottom: 1px solid #f1f5f9; }

        /* Mini Progress Bars for Table */
        .mini-progress { height: 6px; width: 100%; background-color: #e2e8f0; border-radius: 4px; overflow: hidden; margin-top: 4px;}
        .m-bar { height: 100%; border-radius: 4px; }
        .mini-label { display: flex; justify-content: space-between; font-size: 0.7rem; font-weight: 600; color: #94a3b8; }

        /* Overall Badge */
        .badge-overall { padding: 6px 12px; border-radius: 20px; font-weight: 700; font-size: 0.8rem; display: inline-block; white-space: nowrap; text-align: center; width: 100%;}
        .bg-100 { background-color: #10b981; color: white; box-shadow: 0 2px 8px rgba(16,185,129,0.3);}
        .bg-50 { background-color: #f59e0b; color: white; box-shadow: 0 2px 8px rgba(245,158,11,0.3);}
        .bg-0 { background-color: #ef4444; color: white; box-shadow: 0 2px 8px rgba(239,68,68,0.3);}

        div.dataTables_wrapper div.dataTables_length select { border-radius: 8px; border: 1px solid #cbd5e1; }
        div.dataTables_wrapper div.dataTables_filter input { border-radius: 50px; border: 1px solid #cbd5e1; padding: 4px 15px; }
        .page-item.active .page-link { background-color: var(--primary-green); border-color: var(--primary-green); }
    </style>
</head>
<body>

<div class="admin-wrapper">
    <?php include 'sidebar.php'; ?>

    <div class="main-content">
        
        <div class="topbar-card">
            <div class="d-flex align-items-center">
                <a href="keuangan.php" class="btn btn-light me-3 shadow-sm" style="border-radius: 10px;"><i class="fas fa-arrow-left"></i></a>
                <div>
                    <h5 class="fw-bold text-dark m-0">
                        Laporan Progres Keuangan
                        <span class="badge ms-2 rounded-pill <?= $ta['is_archive'] ? 'bg-warning text-dark' : ($ta['mode'] === 'all' ? 'bg-primary text-white' : 'bg-success text-white') ?>" style="font-size: 0.72rem; vertical-align: middle;">
                            TA <?= htmlspecialchars($ta['nama_tahun']) ?>
                        </span>
                    </h5>
                    <p class="text-muted m-0" style="font-size: 0.8rem;">Pantau tingkat persentase pelunasan per kategori biaya.</p>
                </div>
            </div>
        </div>

        <?php
        // Kalkulasi Total Pendapatan & Target Keseluruhan (Hanya 5 Komponen)
        $total_semua_terkumpul = $sum_pendaftaran + $sum_bangunan + $sum_fasilitas + $sum_tahunan + $sum_bulanan;
        $total_semua_target = ($t_pendaftaran + $t_bangunan + $t_fasilitas + $t_tahunan + $t_bulanan) * $total_siswa;
        ?>
        <div class="alert bg-white border-0 shadow-sm p-4 d-flex align-items-center justify-content-between mb-4" style="border-radius: 15px;">
            <div>
                <h5 class="fw-bold text-dark"><i class="fas fa-chart-line text-primary-green me-2"></i> Progress Pendapatan Yayasan</h5>
                <p class="text-muted m-0">Total akumulasi seluruh setoran santri berbanding dengan target keseluruhan.</p>
            </div>
            <div class="text-end">
                <h3 class="fw-bold text-success m-0">Rp <?= number_format($total_semua_terkumpul, 0, ',', '.') ?></h3>
                <small class="text-muted">Target Aktual: Rp <?= number_format($total_semua_target, 0, ',', '.') ?></small>
            </div>
        </div>

        <!-- ROW: PROGRESS CARDS (Hanya 5 Komponen Saja) -->
        <div class="row">
            <?php
                renderProgressCard('pendaftaran', 'Uang Pendaftaran', 'fas fa-id-badge', '#0ea5e9', $t_pendaftaran, $sum_pendaftaran, $lunas_pendaftaran, $belum_pendaftaran, $total_siswa);
                renderProgressCard('bangunan', 'Infaq Bangunan', 'fas fa-building', '#f59e0b', $t_bangunan, $sum_bangunan, $lunas_bangunan, $belum_bangunan, $total_siswa);
                renderProgressCard('fasilitas', 'Infaq Kursi & Meja', 'fas fa-chair', '#8b5cf6', $t_fasilitas, $sum_fasilitas, $lunas_fasilitas, $belum_fasilitas, $total_siswa);
                renderProgressCard('tahunan', 'Kegiatan Tahunan', 'fas fa-calendar-check', '#ec4899', $t_tahunan, $sum_tahunan, $lunas_tahunan, $belum_tahunan, $total_siswa);
                renderProgressCard('bulanan', 'Uang Makan/Asrama', 'fas fa-utensils', '#14b8a6', $t_bulanan, $sum_bulanan, $lunas_bulanan, $belum_bulanan, $total_siswa);
            ?>
        </div>

        <!-- TRACKING KESELURUHAN (Hanya 5 Kolom Progres + 1 Total) -->
        <div class="card-custom mt-2">
            <h5 class="fw-bold text-dark mb-4" style="font-size: 1.1rem;"><i class="fas fa-search-dollar text-primary-green me-2"></i> Tracking Pelunasan Santri</h5>

            <div class="table-responsive">
                <table id="tabelTracking" class="table table-custom">
                    <thead>
                        <tr>
                            <th width="20%" style="text-align: left;">NAMA SANTRI</th>
                            <th width="12%">PENDAFTARAN</th>
                            <th width="12%">BANGUNAN</th>
                            <th width="12%">FASILITAS</th>
                            <th width="12%">TAHUNAN</th>
                            <th width="12%">BULANAN</th>
                            <th width="15%">PROGRES TOTAL</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($tracking_data as $s) { 
                            $bg_total = 'bg-0';
                            if ($s['p_total'] == 100) $bg_total = 'bg-100';
                            elseif ($s['p_total'] >= 40) $bg_total = 'bg-50';
                        ?>
                        <tr>
                            <td style="text-align: left;">
                                <div class="fw-bold text-dark"><?= $s['nama'] ?></div>
                                <div class="text-muted" style="font-size:0.75rem;"><?= $s['jenjang'] ?> | <?= $s['gender'] ?></div>
                            </td>
                            <td>
                                <div class="mini-label"><span>Progres</span> <span style="color:<?= getBarColor($s['p_daftar']) ?>;"><?= $s['p_daftar'] ?>%</span></div>
                                <div class="mini-progress"><div class="m-bar" style="width: <?= $s['p_daftar'] ?>%; background-color: <?= getBarColor($s['p_daftar']) ?>;"></div></div>
                            </td>
                            <td>
                                <div class="mini-label"><span>Progres</span> <span style="color:<?= getBarColor($s['p_bangunan']) ?>;"><?= $s['p_bangunan'] ?>%</span></div>
                                <div class="mini-progress"><div class="m-bar" style="width: <?= $s['p_bangunan'] ?>%; background-color: <?= getBarColor($s['p_bangunan']) ?>;"></div></div>
                            </td>
                            <td>
                                <div class="mini-label"><span>Progres</span> <span style="color:<?= getBarColor($s['p_fasilitas']) ?>;"><?= $s['p_fasilitas'] ?>%</span></div>
                                <div class="mini-progress"><div class="m-bar" style="width: <?= $s['p_fasilitas'] ?>%; background-color: <?= getBarColor($s['p_fasilitas']) ?>;"></div></div>
                            </td>
                            <td>
                                <div class="mini-label"><span>Progres</span> <span style="color:<?= getBarColor($s['p_tahunan']) ?>;"><?= $s['p_tahunan'] ?>%</span></div>
                                <div class="mini-progress"><div class="m-bar" style="width: <?= $s['p_tahunan'] ?>%; background-color: <?= getBarColor($s['p_tahunan']) ?>;"></div></div>
                            </td>
                            <td>
                                <div class="mini-label"><span>Progres</span> <span style="color:<?= getBarColor($s['p_bulanan']) ?>;"><?= $s['p_bulanan'] ?>%</span></div>
                                <div class="mini-progress"><div class="m-bar" style="width: <?= $s['p_bulanan'] ?>%; background-color: <?= getBarColor($s['p_bulanan']) ?>;"></div></div>
                            </td>
                            <td class="text-center">
                                <span class="badge-overall <?= $bg_total ?>"><?= $s['p_total'] ?>% Selesai</span>
                            </td>
                        </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>

        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

<script>
    $(document).ready(function() {
        $('#tabelTracking').DataTable({
            language: { url: '//cdn.datatables.net/plug-ins/1.13.6/i18n/id.json', search: "_INPUT_", searchPlaceholder: "Cari nama santri..." },
            "dom": "<'row mb-3 align-items-center'<'col-sm-12 col-md-6'l><'col-sm-12 col-md-6 text-end'f>>" +
                   "<'row'<'col-sm-12'tr>>" +
                   "<'row mt-3 align-items-center'<'col-sm-12 col-md-5'i><'col-sm-12 col-md-7'p>>",
            "pageLength": 10
        });

        document.getElementById('sidebarToggle').addEventListener('click', function() {
            document.getElementById('sidebar').classList.toggle('active');
        });
    });
</script>

</body>
</html>