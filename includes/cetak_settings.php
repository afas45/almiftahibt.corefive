<?php
/**
 * Pengaturan Logo & Header untuk menu Cetak Kolom Nilai.
 * Hanya Admin yang dapat menyimpan/mengubah pengaturan ini.
 */

function ensureCetakSettingsSchema(PDO $pdo) {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS cetak_settings (
            id TINYINT(1) NOT NULL PRIMARY KEY,
            tahun_pelajaran VARCHAR(100) NOT NULL DEFAULT '1447-1448 H',
            judul_ujian VARCHAR(150) NOT NULL DEFAULT 'IMDA I',
            sub_header VARCHAR(200) NULL,
            logo_name VARCHAR(255) NULL,
            logo_data MEDIUMTEXT NULL,
            updated_by INT(11) NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("INSERT IGNORE INTO cetak_settings (id, tahun_pelajaran, judul_ujian, sub_header)
                    VALUES (1, '1447-1448 H', 'IMDA I', NULL)");
    } catch (PDOException $e) {
        // Ignore if database user lacks DDL privileges.
    }
}

function getCetakSettings(PDO $pdo) {
    ensureCetakSettingsSchema($pdo);
    $defaults = [
        'tahun_pelajaran' => '1447-1448 H',
        'judul_ujian'     => 'IMDA I',
        'sub_header'      => '',
        'logo_name'       => '',
        'logo_data'       => '',
        'updated_at'      => null,
    ];

    try {
        $stmt = $pdo->query("SELECT tahun_pelajaran, judul_ujian, sub_header, logo_name, logo_data, updated_at
                             FROM cetak_settings WHERE id = 1 LIMIT 1");
        $row = $stmt ? $stmt->fetch() : false;
        if ($row) {
            return [
                'tahun_pelajaran' => trim((string)($row['tahun_pelajaran'] ?? '')) !== '' ? $row['tahun_pelajaran'] : $defaults['tahun_pelajaran'],
                'judul_ujian'     => trim((string)($row['judul_ujian'] ?? '')) !== '' ? $row['judul_ujian'] : $defaults['judul_ujian'],
                'sub_header'      => trim((string)($row['sub_header'] ?? '')),
                'logo_name'       => trim((string)($row['logo_name'] ?? '')),
                'logo_data'       => trim((string)($row['logo_data'] ?? '')),
                'updated_at'      => $row['updated_at'] ?? null,
            ];
        }
    } catch (PDOException $e) {
        // Fall back to defaults.
    }

    return $defaults;
}

function saveCetakSettings(PDO $pdo, array $postData, array $fileInput = null, $removeLogo = false, $userId = null) {
    ensureCetakSettingsSchema($pdo);
    $current = getCetakSettings($pdo);

    $tahunPelajaran = trim((string)($postData['tahun_pelajaran'] ?? ''));
    $judulUjian     = trim((string)($postData['judul_ujian'] ?? ''));
    $subHeader      = trim((string)($postData['sub_header'] ?? ''));

    if ($tahunPelajaran === '' || $judulUjian === '') {
        return ['ok' => false, 'error' => 'Tahun Pelajaran dan Judul Ujian wajib diisi.'];
    }

    $tahunPelajaran = mb_substr($tahunPelajaran, 0, 100);
    $judulUjian     = mb_substr($judulUjian, 0, 150);
    $subHeader      = mb_substr($subHeader, 0, 200);

    $logoName = $current['logo_name'];
    $logoData = $current['logo_data'];

    if ($removeLogo) {
        $logoName = null;
        $logoData = null;
    } elseif ($fileInput !== null && isset($fileInput['error']) && $fileInput['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($fileInput['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Gagal mengunggah file logo. Periksa ukuran file (maks. 2 MB).'];
        }
        if (($fileInput['size'] ?? 0) > 2 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'Ukuran file logo terlalu besar. Maksimal 2 MB.'];
        }

        $tmpPath = $fileInput['tmp_name'] ?? '';
        $imgInfo = $tmpPath !== '' ? @getimagesize($tmpPath) : false;
        if ($imgInfo === false) {
            return ['ok' => false, 'error' => 'File logo bukan gambar yang valid.'];
        }

        $allowedMimes = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];
        $mime = $imgInfo['mime'] ?? '';
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detected = @finfo_file($finfo, $tmpPath);
                @finfo_close($finfo);
                if ($detected) {
                    $mime = $detected;
                }
            }
        }
        if (!in_array($mime, $allowedMimes, true)) {
            return ['ok' => false, 'error' => 'Format logo harus PNG, JPG/JPEG, GIF, atau WebP.'];
        }

        $raw = @file_get_contents($tmpPath);
        if ($raw === false || $raw === '') {
            return ['ok' => false, 'error' => 'Tidak dapat membaca data file logo.'];
        }

        $logoData = 'data:' . $mime . ';base64,' . base64_encode($raw);
        $logoName = mb_substr(basename((string)($fileInput['name'] ?? 'logo.png')), 0, 255);
    }

    try {
        $stmt = $pdo->prepare("
            INSERT INTO cetak_settings (id, tahun_pelajaran, judul_ujian, sub_header, logo_name, logo_data, updated_by)
            VALUES (1, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                tahun_pelajaran = VALUES(tahun_pelajaran),
                judul_ujian     = VALUES(judul_ujian),
                sub_header      = VALUES(sub_header),
                logo_name       = VALUES(logo_name),
                logo_data       = VALUES(logo_data),
                updated_by      = VALUES(updated_by)
        ");
        $stmt->execute([
            $tahunPelajaran,
            $judulUjian,
            $subHeader !== '' ? $subHeader : null,
            $logoName !== '' ? $logoName : null,
            $logoData !== '' ? $logoData : null,
            $userId !== null ? (int)$userId : null,
        ]);
        return ['ok' => true, 'error' => null];
    } catch (PDOException $e) {
        return ['ok' => false, 'error' => 'Terjadi kesalahan saat menyimpan pengaturan ke database.'];
    }
}

function renderCetakKopHeaderHtml(array $cetakSettings, $judulKolom, $pgId = '0') {
    $logoData       = trim((string)($cetakSettings['logo_data'] ?? ''));
    $tahunPelajaran = trim((string)($cetakSettings['tahun_pelajaran'] ?? '1447-1448 H'));
    $subHeader      = trim((string)($cetakSettings['sub_header'] ?? ''));

    ob_start();
    ?>
    <table style="width:100%; border-collapse:collapse; margin-bottom:2px;">
        <tr>
            <td style="width:40%; vertical-align:middle; padding-right:12px;">
                <?php if ($logoData !== ''): ?>
                <div id="logo-container-<?= htmlspecialchars((string)$pgId) ?>" class="logo-container" style="width:100%; max-width:260px; height:60px; display:flex; align-items:center; justify-content:flex-start;">
                    <img src="<?= htmlspecialchars($logoData) ?>" alt="Logo Kop" style="max-height:60px; max-width:250px; object-fit:contain; object-position:left;">
                </div>
                <?php else: ?>
                <div id="logo-container-<?= htmlspecialchars((string)$pgId) ?>" class="logo-container" style="width:100%; max-width:260px; height:60px; border:1px dashed #bbb; border-radius:8px; display:flex; align-items:center; justify-content:flex-start; padding-left:10px; color:#aaa; font-size:12px;">
                    Tanpa Logo
                </div>
                <?php endif; ?>
            </td>
            <td style="vertical-align:middle; text-align:right;">
                <div style="font-size:17px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; font-family:'Aptos','Calibri',sans-serif;"><?= htmlspecialchars($judulKolom) ?></div>
                <div style="font-size:12px; margin-top:3px; font-family:'Aptos','Calibri',sans-serif;">Tahun Pelajaran <?= htmlspecialchars($tahunPelajaran) ?></div>
                <?php if ($subHeader !== ''): ?>
                <div style="font-size:11px; margin-top:2px; font-family:'Aptos','Calibri',sans-serif;"><?= htmlspecialchars($subHeader) ?></div>
                <?php endif; ?>
            </td>
        </tr>
    </table>
    <?php
    return ob_get_clean();
}
