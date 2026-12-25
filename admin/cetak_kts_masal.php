<?php
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    die("Akses ditolak! Silakan login kembali.");
}

// Cek apakah ada data ID yang dikirim
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['id_hapus'])) {
    die("Tidak ada data santri yang dipilih untuk dicetak. Silakan kembali dan centang data santri yang diinginkan.");
}

$kategori = $_POST['kategori'] ?? 'Baru';
$ids = $_POST['id_hapus']; // Array berisi ID santri yang tercentang
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak KTS Massal</title>
    <!-- Load Font & FontAwesome untuk Icon -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #cbd5e1;
            margin: 0;
            padding: 20px;
            padding-top: 80px; /* Jarak untuk panel tombol melayang */
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            justify-content: center;
        }

        /* --- STYLE PANEL TOMBOL MELAYANG (TIDAK IKUT TERCETAK) --- */
        .control-panel {
            position: fixed;
            top: 0; left: 0; right: 0;
            background: rgba(255, 255, 255, 0.95);
            padding: 15px 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 15px;
            z-index: 1000;
            backdrop-filter: blur(5px);
        }
        
        .btn-custom {
            padding: 10px 25px;
            border-radius: 50px;
            font-family: 'Poppins', sans-serif;
            font-weight: 500;
            font-size: 0.9rem;
            cursor: pointer;
            border: none;
            transition: 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
            color: white;
        }
        
        .btn-print { background-color: #1e293b; }
        .btn-print:hover { background-color: #0f172a; transform: translateY(-2px); }
        
        .btn-download { background-color: #0da15b; }
        .btn-download:hover { background-color: #087d46; transform: translateY(-2px); }

        /* --- STYLE KARTU KTS --- */
        .kts-card {
            width: 10cm; 
            height: 6.31cm;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.3);
            object-fit: contain;
            background: #fff;
        }
        
        /* --- PENGATURAN SAAT MASUK KE MODE PRINT KERTAS --- */
        @media print {
            @page {
                size: A4 portrait;
                margin: 1cm;
            }
            body {
                background: transparent;
                padding: 0;
                display: block; 
            }
            .control-panel {
                display: none !important; /* Sembunyikan tombol saat dicetak */
            }
            .kts-card {
                box-shadow: none; 
                margin-right: 0.2cm;
                margin-bottom: 0.5cm;
                page-break-inside: avoid; 
            }
        }
    </style>
</head>
<body>

    <!-- PANEL TOMBOL KONTROL -->
    <div class="control-panel">
        <button class="btn-custom btn-print" onclick="window.print()">
            <i class="fas fa-print"></i> Cetak / Save PDF
        </button>
        <button class="btn-custom btn-download" onclick="downloadSemuaJPG()">
            <i class="fas fa-download"></i> Download Semua (JPG)
        </button>
    </div>

    <!-- WADAH GAMBAR KTS -->
    <?php foreach ($ids as $id): ?>
        <img class="kts-card" src="cetak_kts.php?id=<?= intval($id) ?>&kategori=<?= urlencode($kategori) ?>" data-id="<?= intval($id) ?>" alt="KTS Santri">
    <?php endforeach; ?>

    <!-- JAVASCRIPT UNTUK DOWNLOAD MASAL -->
    <script>
        async function downloadSemuaJPG() {
            const images = document.querySelectorAll('.kts-card');
            const total = images.length;
            
            // Munculkan notifikasi loading
            Swal.fire({
                title: 'Mendownload...',
                html: 'Mohon tunggu, sedang menyiapkan <b>' + total + '</b> gambar KTS.',
                allowOutsideClick: false,
                didOpen: () => { Swal.showLoading(); }
            });

            for (let i = 0; i < total; i++) {
                const img = images[i];
                const url = img.src;
                const id_santri = img.getAttribute('data-id');
                
                try {
                    // Mengambil gambar sebagai Blob (file mentah)
                    const response = await fetch(url);
                    const blob = await response.blob();
                    const blobUrl = URL.createObjectURL(blob);
                    
                    // Membuat link virtual untuk mendownload file
                    const a = document.createElement('a');
                    a.href = blobUrl;
                    a.download = 'KTS_Santri_ID_' + id_santri + '.jpg';
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                    URL.revokeObjectURL(blobUrl);
                    
                    // Jeda 400 milidetik antar gambar agar browser tidak memblokir download beruntun (spam protection)
                    await new Promise(r => setTimeout(r, 400)); 
                } catch (err) {
                    console.error("Gagal mendownload ID " + id_santri, err);
                }
            }

            // Tutup loading dan tampilkan sukses
            Swal.close();
            Swal.fire({
                icon: 'success',
                title: 'Selesai!',
                text: total + ' Gambar KTS berhasil didownload.',
                confirmButtonColor: '#0da15b'
            });
        }
    </script>
</body>
</html>