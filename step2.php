<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Langkah 2 - Alamat Domisili PSB</title>
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">

    <style>
        :root {
            --primary-green: #0da15b; 
            --dark-green: #087d46;
            --light-green: #eafbf3;
            --text-dark: #2d3748;
            --text-muted: #718096;
            --border-color: #e2e8f0;
        }

        body {
            font-family: 'Poppins', sans-serif;
            color: var(--text-dark);
            background-color: #f4f9f6;
            padding-top: 40px;
            padding-bottom: 60px;
        }

        .form-container {
            background-color: #ffffff;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            padding: 40px;
        }

        .step-indicator {
            display: flex;
            justify-content: space-between;
            margin-bottom: 40px;
            position: relative;
        }

        .step-indicator::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 2px;
            background-color: var(--border-color);
            z-index: 1;
            transform: translateY(-50%);
        }

        .step-item {
            position: relative;
            z-index: 2;
            background-color: #ffffff;
            padding: 0 15px;
            text-align: center;
        }

        .step-circle {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--border-color);
            color: var(--text-muted);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            margin: 0 auto 10px auto;
            transition: all 0.3s;
        }

        .step-item.active .step-circle, .step-item.completed .step-circle {
            background-color: var(--primary-green);
            color: white;
            box-shadow: 0 0 0 5px var(--light-green);
            border-color: var(--primary-green);
        }

        .step-item.completed .step-circle {
            background-color: var(--dark-green);
            box-shadow: none;
        }

        .step-title {
            font-size: 0.85rem;
            font-weight: 500;
            color: var(--text-muted);
        }

        .step-item.active .step-title {
            color: var(--primary-green);
            font-weight: 600;
        }

        .section-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: #ffffff;
            background-color: var(--dark-green);
            margin-bottom: 20px;
            padding: 10px 15px;
            border-radius: 8px;
            margin-top: 30px;
        }

        .form-label {
            font-weight: 500;
            font-size: 0.9rem;
            color: var(--text-dark);
            margin-bottom: 0.4rem;
        }

        .form-control, .form-select {
            border-radius: 8px;
            border: 1px solid var(--border-color);
            padding: 10px 15px;
            font-size: 0.95rem;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-green);
            box-shadow: 0 0 0 0.25rem rgba(13, 161, 91, 0.25);
        }

        .btn-next {
            background-color: var(--primary-green);
            color: white;
            border-radius: 8px;
            padding: 12px 30px;
            font-weight: 600;
            border: none;
            transition: all 0.3s;
        }

        .btn-next:hover {
            background-color: var(--dark-green);
            color: white;
            transform: translateY(-2px);
        }

        .btn-prev {
            background-color: #ffffff;
            color: var(--text-muted);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-prev:hover {
            background-color: #f8f9fa;
            color: var(--text-dark);
        }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="form-container">
                
                <!-- Header / Logo -->
                <div class="text-center mb-4">
                    <h4 class="fw-bold" style="color: var(--dark-green);">Formulir Pendaftaran Santri Baru</h4>
                    <p class="text-muted">Pondok Pesantren Raudlatul Mutaallimin</p>
                </div>

                <!-- Step Indicator -->
                <div class="step-indicator d-none d-md-flex">
                    <div class="step-item completed">
                        <div class="step-circle"><i class="fas fa-check"></i></div>
                        <div class="step-title">Data Diri & Sekolah</div>
                    </div>
                    <div class="step-item active">
                        <div class="step-circle">2</div>
                        <div class="step-title">Alamat Domisili</div>
                    </div>
                    <div class="step-item">
                        <div class="step-circle">3</div>
                        <div class="step-title">Data Orang Tua</div>
                    </div>
                    <div class="step-item">
                        <div class="step-circle">4</div>
                        <div class="step-title">Sekolah Asal & Berkas</div>
                    </div>
                </div>

                <!-- Form Start (novalidate ditambahkan untuk menonaktifkan tooltip bawaan browser) -->
                <form id="formStep2" action="step3.php" method="POST" novalidate>
                    
                    <h5 class="section-title"><i class="fas fa-map-marked-alt me-2"></i>Alamat Sesuai Kartu Keluarga</h5>
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label class="form-label">Alamat Jalan / Dusun</label>
                            <textarea class="form-control" name="alamat_lengkap" rows="2" placeholder="Contoh: Jl. Pramuka No. 12 / Dusun Suka Makmur"></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">RT</label>
                            <input type="text" class="form-control" name="rt" placeholder="Contoh: 001">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">RW</label>
                            <input type="text" class="form-control" name="rw" placeholder="Contoh: 002">
                        </div>

                        <!-- Bagian Dropdown API Wilayah -->
                        <div class="col-md-6">
                            <label class="form-label">Provinsi</label>
                            <select class="form-select" id="provinsi">
                                <option value="">-- Pilih Provinsi --</option>
                            </select>
                            <input type="hidden" name="provinsi" id="provinsi_nama">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Kota / Kabupaten</label>
                            <select class="form-select" id="kota" disabled>
                                <option value="">-- Pilih Kota/Kab --</option>
                            </select>
                            <input type="hidden" name="kota_kabupaten" id="kota_nama">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Kecamatan</label>
                            <select class="form-select" id="kecamatan" disabled>
                                <option value="">-- Pilih Kecamatan --</option>
                            </select>
                            <input type="hidden" name="kecamatan" id="kecamatan_nama">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Desa / Kelurahan</label>
                            <select class="form-select" id="kelurahan" disabled>
                                <option value="">-- Pilih Desa/Kel --</option>
                            </select>
                            <input type="hidden" name="desa_kelurahan" id="kelurahan_nama">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Kode Pos</label>
                            <input type="number" class="form-control" name="kode_pos" placeholder="Contoh: 34765">
                        </div>
                    </div>

                    <h5 class="section-title mt-5"><i class="fas fa-phone-alt me-2"></i>Kontak Yang Bisa Dihubungi</h5>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nomor WhatsApp Aktif</label>
                            <input type="number" class="form-control" name="no_whatsapp" placeholder="Contoh: 081234567890">
                            <small class="text-muted d-block mt-1">Sangat penting untuk informasi kelulusan.</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Alamat Email Aktif</label>
                            <input type="email" class="form-control" name="email" placeholder="Contoh: namakamu@gmail.com">
                            <small class="text-muted d-block mt-1">Biarkan kosong jika tidak memiliki email.</small>
                        </div>
                    </div>

                    <!-- Tombol Navigasi -->
                    <div class="d-flex justify-content-between mt-5 pt-3 border-top">
                        <a href="step1.php" class="btn btn-prev">
                            <i class="fas fa-arrow-left me-2"></i> Kembali
                        </a>
                        <button type="submit" class="btn btn-next">
                            Langkah Selanjutnya <i class="fas fa-arrow-right ms-2"></i>
                        </button>
                    </div>

                </form>
            </div>
        </div>
    </div>
</div>

<script>
    const apiBase = "https://www.emsifa.com/api-wilayah-indonesia/api";
    const formId = "formStep2";

    // Fungsi Load Provinsi (API)
    async function loadProvinsi() {
        try {
            const res = await fetch(`${apiBase}/provinces.json`);
            const data = await res.json();
            const select = document.getElementById("provinsi");
            data.forEach(prov => {
                select.innerHTML += `<option value="${prov.id}">${prov.name}</option>`;
            });
            restoreAPISelection(); // Coba kembalikan pilihan API yang tersimpan
        } catch (err) {
            console.error("Gagal load provinsi", err);
        }
    }

    // Fungsi Load Kota (API)
    async function loadKota(provId) {
        if (!provId) return;
        try {
            const res = await fetch(`${apiBase}/regencies/${provId}.json`);
            const data = await res.json();
            const select = document.getElementById("kota");
            select.innerHTML = '<option value="">-- Pilih Kota/Kab --</option>';
            data.forEach(kota => {
                select.innerHTML += `<option value="${kota.id}">${kota.name}</option>`;
            });
            select.disabled = false;
        } catch (err) { console.error(err); }
    }

    // Fungsi Load Kecamatan (API)
    async function loadKecamatan(kotaId) {
        if (!kotaId) return;
        try {
            const res = await fetch(`${apiBase}/districts/${kotaId}.json`);
            const data = await res.json();
            const select = document.getElementById("kecamatan");
            select.innerHTML = '<option value="">-- Pilih Kecamatan --</option>';
            data.forEach(kec => {
                select.innerHTML += `<option value="${kec.id}">${kec.name}</option>`;
            });
            select.disabled = false;
        } catch (err) { console.error(err); }
    }

    // Fungsi Load Kelurahan (API)
    async function loadKelurahan(kecId) {
        if (!kecId) return;
        try {
            const res = await fetch(`${apiBase}/villages/${kecId}.json`);
            const data = await res.json();
            const select = document.getElementById("kelurahan");
            select.innerHTML = '<option value="">-- Pilih Desa/Kel --</option>';
            data.forEach(kel => {
                select.innerHTML += `<option value="${kel.id}">${kel.name}</option>`;
            });
            select.disabled = false;
        } catch (err) { console.error(err); }
    }

    // --- EVENT LISTENER UNTUK DROPDOWN API ---
    document.getElementById("provinsi").addEventListener("change", function() {
        document.getElementById("provinsi_nama").value = this.options[this.selectedIndex].text;
        loadKota(this.value);
        triggerSave();
    });

    document.getElementById("kota").addEventListener("change", function() {
        document.getElementById("kota_nama").value = this.options[this.selectedIndex].text;
        loadKecamatan(this.value);
        triggerSave();
    });

    document.getElementById("kecamatan").addEventListener("change", function() {
        document.getElementById("kecamatan_nama").value = this.options[this.selectedIndex].text;
        loadKelurahan(this.value);
        triggerSave();
    });

    document.getElementById("kelurahan").addEventListener("change", function() {
        document.getElementById("kelurahan_nama").value = this.options[this.selectedIndex].text;
        triggerSave();
    });

    // --- FUNGSI AUTO-SAVE KE LOCALSTORAGE ---
    function triggerSave() {
        const formData = new FormData(document.getElementById(formId));
        const dataObj = {};
        
        // Simpan input reguler
        for (let [key, value] of formData.entries()) {
            dataObj[key] = value;
        }
        
        // Simpan juga ID dropdown API agar bisa di-load ulang nanti
        dataObj['api_provinsi'] = document.getElementById('provinsi').value;
        dataObj['api_kota'] = document.getElementById('kota').value;
        dataObj['api_kecamatan'] = document.getElementById('kecamatan').value;
        dataObj['api_kelurahan'] = document.getElementById('kelurahan').value;

        localStorage.setItem(formId, JSON.stringify(dataObj));
    }

    // --- FUNGSI RESTORE (MENGEMBALIKAN DATA SAAT REFRESH) ---
    async function restoreAPISelection() {
        const savedData = JSON.parse(localStorage.getItem(formId) || "{}");
        
        if (savedData.api_provinsi) {
            document.getElementById('provinsi').value = savedData.api_provinsi;
            await loadKota(savedData.api_provinsi);
            
            if (savedData.api_kota) {
                document.getElementById('kota').value = savedData.api_kota;
                await loadKecamatan(savedData.api_kota);
                
                if (savedData.api_kecamatan) {
                    document.getElementById('kecamatan').value = savedData.api_kecamatan;
                    await loadKelurahan(savedData.api_kecamatan);
                    
                    if (savedData.api_kelurahan) {
                        document.getElementById('kelurahan').value = savedData.api_kelurahan;
                    }
                }
            }
        }
    }

    // --- INISIALISASI SAAT HALAMAN DIBUKA ---
    document.addEventListener("DOMContentLoaded", async function() {
        // Load opsi provinsi dari API
        await loadProvinsi();
        
        // Restore data form reguler (Teks, Nomor, dll)
        const formElements = document.querySelectorAll(`#${formId} input:not([type="hidden"]), #${formId} textarea`);
        const savedData = JSON.parse(localStorage.getItem(formId) || "{}");
        
        formElements.forEach(el => {
            if (savedData[el.name]) {
                el.value = savedData[el.name];
            }
        });

        // Simpan setiap kali ada yang diketik (Input Manual)
        document.getElementById(formId).addEventListener("input", triggerSave);
        
        // Form Submit (Langsung ke langkah 3 tanpa hambatan)
        const form = document.getElementById(formId);
        form.addEventListener("submit", function(event) {
            // Karena tidak ada required dan validasi JS, form akan langsung ter-submit ke step3.php
        });
    });
</script>

</body>
</html>