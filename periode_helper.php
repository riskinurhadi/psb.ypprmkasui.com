<?php
/**
 * Helper Manajemen Cluster / Periode Tahun Ajaran PSB
 * Mengelola pemisahan data antar tahun ajaran dan status Santri Baru / Santri Lama.
 */

if (!function_exists('ensure_tahun_ajaran_schema')) {
    function ensure_tahun_ajaran_schema($conn) {
        static $checked = false;
        if ($checked || !$conn) {
            return;
        }
        $checked = true;

        $cek_tbl = $conn->query("SHOW TABLES LIKE 'tahun_ajaran'");
        if (!$cek_tbl || $cek_tbl->num_rows == 0) {
            $conn->query("
                CREATE TABLE IF NOT EXISTS `tahun_ajaran` (
                    `id` INT(11) NOT NULL AUTO_INCREMENT,
                    `nama_tahun` VARCHAR(20) NOT NULL,
                    `kode_tahun` VARCHAR(10) NOT NULL,
                    `is_active` TINYINT(1) NOT NULL DEFAULT 0,
                    `keterangan` VARCHAR(255) DEFAULT NULL,
                    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uq_nama_tahun` (`nama_tahun`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");
        }

        $cek_cnt = $conn->query("SELECT COUNT(*) AS total FROM tahun_ajaran");
        $row_cnt = $cek_cnt ? (int)($cek_cnt->fetch_assoc()['total'] ?? 0) : 0;
        if ($row_cnt === 0) {
            $conn->query("
                INSERT INTO `tahun_ajaran` (`id`, `nama_tahun`, `kode_tahun`, `is_active`, `keterangan`) VALUES
                (1, '2026/2027', '26', 0, 'Angkatan Tahun Pertama (Arsip - Status Santri Lama)'),
                (2, '2027/2028', '27', 1, 'Tahun Ajaran Aktif Saat Ini (Santri Baru)')
            ");
        }

        $cek_col = $conn->query("SHOW COLUMNS FROM pendaftaran LIKE 'tahun_ajaran_id'");
        if (!$cek_col || $cek_col->num_rows == 0) {
            $conn->query("ALTER TABLE `pendaftaran` ADD COLUMN `tahun_ajaran_id` INT(11) NOT NULL DEFAULT 1 AFTER `id`, ADD KEY `idx_pendaftaran_tahun_ajaran` (`tahun_ajaran_id`)");
            $conn->query("UPDATE `pendaftaran` SET `kategori_santri` = 'Lama' WHERE `tahun_ajaran_id` = 1");
            $q_act = $conn->query("SELECT id FROM tahun_ajaran WHERE is_active = 1 ORDER BY id DESC LIMIT 1");
            $act_id = ($q_act && $q_act->num_rows > 0) ? (int)$q_act->fetch_assoc()['id'] : 2;
            $conn->query("ALTER TABLE `pendaftaran` MODIFY COLUMN `tahun_ajaran_id` INT(11) NOT NULL DEFAULT $act_id");
        }
    }
}

if (!function_exists('get_all_tahun_ajaran')) {
    function get_all_tahun_ajaran($conn) {
        ensure_tahun_ajaran_schema($conn);
        $list = [];
        $q = $conn->query("SELECT * FROM tahun_ajaran ORDER BY is_active DESC, id DESC");
        if ($q) {
            while ($row = $q->fetch_assoc()) {
                $list[] = $row;
            }
        }
        return $list;
    }
}

if (!function_exists('get_active_tahun_ajaran')) {
    function get_active_tahun_ajaran($conn) {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        ensure_tahun_ajaran_schema($conn);

        $q = $conn->query("SELECT * FROM tahun_ajaran WHERE is_active = 1 ORDER BY id DESC LIMIT 1");
        if ($q && $q->num_rows > 0) {
            $cached = $q->fetch_assoc();
            return $cached;
        }

        $q_last = $conn->query("SELECT * FROM tahun_ajaran ORDER BY id DESC LIMIT 1");
        if ($q_last && $q_last->num_rows > 0) {
            $cached = $q_last->fetch_assoc();
            return $cached;
        }

        $cached = [
            'id' => 1,
            'nama_tahun' => '2027/2028',
            'kode_tahun' => '27',
            'is_active' => 1,
            'keterangan' => ''
        ];
        return $cached;
    }
}

if (!function_exists('get_selected_tahun_ajaran')) {
    function get_selected_tahun_ajaran($conn) {
        ensure_tahun_ajaran_schema($conn);

        $aktif = get_active_tahun_ajaran($conn);
        $sel = $_SESSION['selected_tahun_ajaran_id'] ?? null;

        if ($sel === 'all') {
            return [
                'mode' => 'all',
                'id' => null,
                'nama_tahun' => 'Semua Tahun',
                'kode_tahun' => '',
                'is_active' => false,
                'is_archive' => false,
                'sql_cond_p' => '1=1',
                'sql_cond_bare' => '1=1',
                'file_slug' => 'Semua_Tahun'
            ];
        }

        $target_id = ($sel !== null && is_numeric($sel)) ? intval($sel) : intval($aktif['id']);
        $q = $conn->query("SELECT * FROM tahun_ajaran WHERE id = $target_id LIMIT 1");

        if (!$q || $q->num_rows == 0) {
            $row = $aktif;
            $target_id = intval($aktif['id']);
        } else {
            $row = $q->fetch_assoc();
        }

        $is_active = intval($row['is_active']) === 1;
        $slug = preg_replace('/[^A-Za-z0-9_-]+/', '-', str_replace('/', '-', $row['nama_tahun']));
        $slug = trim($slug, '-');

        return [
            'mode' => 'single',
            'id' => $target_id,
            'nama_tahun' => $row['nama_tahun'],
            'kode_tahun' => $row['kode_tahun'],
            'is_active' => $is_active,
            'is_archive' => !$is_active,
            'sql_cond_p' => "p.tahun_ajaran_id = $target_id",
            'sql_cond_bare' => "tahun_ajaran_id = $target_id",
            'file_slug' => $slug !== '' ? $slug : ('TA_' . $target_id)
        ];
    }
}
