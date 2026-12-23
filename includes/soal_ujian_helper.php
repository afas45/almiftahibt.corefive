<?php
/**
 * Helper & UI bersama untuk menu Soal Ujian (Import & Tampilan PDF A4 per Kategori).
 */

if (!function_exists('ensureSoalUjianSchema')) {
    function ensureSoalUjianSchema(PDO $pdo) {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS soal_ujian (
                id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                kategori_ujian_id INT(11) NOT NULL,
                judul_soal VARCHAR(200) NOT NULL,
                kode_soal VARCHAR(50) NULL,
                keterangan TEXT NULL,
                file_name VARCHAR(255) NOT NULL,
                file_path VARCHAR(255) NOT NULL,
                file_size INT(11) NOT NULL DEFAULT 0,
                jumlah_lembar INT(11) NOT NULL DEFAULT 1,
                orientasi ENUM('portrait','landscape') NOT NULL DEFAULT 'portrait',
                uploaded_by INT(11) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_soal_kategori (kategori_ujian_id),
                CONSTRAINT fk_soal_kategori FOREIGN KEY (kategori_ujian_id) REFERENCES kategori_ujian (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (PDOException $e) {
            // Ignore if database user lacks CREATE privilege.
        }
    }
}

if (!function_exists('countPdfPagesApprox')) {
    function countPdfPagesApprox($filePath) {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return 1;
        }
        $content = @file_get_contents($filePath);
        if ($content === false || $content === '') {
            return 1;
        }
        $count = preg_match_all('/\/Type\s*\/Page\b(?!s)/', $content);
        if ($count && $count > 0) {
            return (int)$count;
        }
        return 1;
    }
}

if (!function_exists('deleteSoalPdfSafe')) {
    function deleteSoalPdfSafe($filePath) {
        $filePath = trim((string)$filePath);
        if ($filePath === '') {
            return;
        }
        $relPath = preg_replace('#^(?:' . preg_quote(BASE_URL, '#') . '|/ujianalmiftah)?/#', '', $filePath);
        $relPath = ltrim($relPath, '/\\');
        if ($relPath === '' || strpos($relPath, 'uploads/soal_ujian/') !== 0) {
            return;
        }
        $realPath = __DIR__ . '/../' . $relPath;
        if (is_file($realPath)) {
            @unlink($realPath);
        }
    }
}

if (!function_exists('uploadSoalPdfSafe')) {
    function uploadSoalPdfSafe(array $fileInput) {
        if (!isset($fileInput['error']) || $fileInput['error'] === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'error' => 'no_file'];
        }
        if ($fileInput['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'upload_failed'];
        }
        $size = (int)($fileInput['size'] ?? 0);
        if ($size <= 0 || $size > 20 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'filesize'];
        }

        $origName = (string)($fileInput['name'] ?? 'soal.pdf');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            return ['ok' => false, 'error' => 'filetype'];
        }

        $tmpPath = (string)($fileInput['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            return ['ok' => false, 'error' => 'upload_failed'];
        }

        $header = @file_get_contents($tmpPath, false, null, 0, 5);
        if ($header !== '%PDF-') {
            return ['ok' => false, 'error' => 'filetype'];
        }

        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detected = @finfo_file($finfo, $tmpPath);
                @finfo_close($finfo);
                if ($detected && !in_array($detected, ['application/pdf', 'application/x-pdf', 'application/octet-stream'], true)) {
                    return ['ok' => false, 'error' => 'filetype'];
                }
            }
        }

        $uploadDir = __DIR__ . '/../uploads/soal_ujian/';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0775, true);
        }

        $uniqueName = time() . '_' . bin2hex(random_bytes(4)) . '.pdf';
        $dest       = $uploadDir . $uniqueName;
        if (!@move_uploaded_file($tmpPath, $dest)) {
            if (!@copy($tmpPath, $dest)) {
                return ['ok' => false, 'error' => 'upload_failed'];
            }
            @unlink($tmpPath);
        }

        $pages = countPdfPagesApprox($dest);

        return [
            'ok'            => true,
            'file_name'     => mb_substr(basename($origName), 0, 255),
            'file_path'     => 'uploads/soal_ujian/' . $uniqueName,
            'file_size'     => $size,
            'jumlah_lembar' => $pages,
        ];
    }
}

if (!function_exists('formatSoalFileSize')) {
    function formatSoalFileSize($bytes) {
        $bytes = (int)$bytes;
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }
}

if (!function_exists('handleSoalUjianPost')) {
    function handleSoalUjianPost(PDO $pdo, $userId, $redirectUrl) {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }
        ensureSoalUjianSchema($pdo);
        $action = $_POST['action'] ?? '';

        if ($action === 'import_pdf') {
            $kategoriId = (int)($_POST['kategori_ujian_id'] ?? 0);
            $judulInput = trim((string)($_POST['judul_soal'] ?? ''));
            $kodeSoal   = trim((string)($_POST['kode_soal'] ?? ''));
            $keterangan = trim((string)($_POST['keterangan'] ?? ''));
            $orientasi  = (($_POST['orientasi'] ?? 'portrait') === 'landscape') ? 'landscape' : 'portrait';

            if ($kategoriId <= 0) {
                header("Location: " . $redirectUrl . "?error=no_kategori");
                exit;
            }

            $chkKat = $pdo->prepare("SELECT id FROM kategori_ujian WHERE id = ?");
            $chkKat->execute([$kategoriId]);
            if (!$chkKat->fetchColumn()) {
                header("Location: " . $redirectUrl . "?error=no_kategori");
                exit;
            }

            if (empty($_FILES['pdf_files']['name'])) {
                header("Location: " . $redirectUrl . "?kategori_id=" . $kategoriId . "&error=no_file");
                exit;
            }

            $names    = is_array($_FILES['pdf_files']['name']) ? $_FILES['pdf_files']['name'] : [$_FILES['pdf_files']['name']];
            $types    = is_array($_FILES['pdf_files']['type']) ? $_FILES['pdf_files']['type'] : [$_FILES['pdf_files']['type']];
            $tmps     = is_array($_FILES['pdf_files']['tmp_name']) ? $_FILES['pdf_files']['tmp_name'] : [$_FILES['pdf_files']['tmp_name']];
            $errors   = is_array($_FILES['pdf_files']['error']) ? $_FILES['pdf_files']['error'] : [$_FILES['pdf_files']['error']];
            $sizes    = is_array($_FILES['pdf_files']['size']) ? $_FILES['pdf_files']['size'] : [$_FILES['pdf_files']['size']];

            $uploadedCount = 0;
            $lastError     = '';
            $lastInsertedId = 0;

            $ins = $pdo->prepare("
                INSERT INTO soal_ujian (kategori_ujian_id, judul_soal, kode_soal, keterangan, file_name, file_path, file_size, jumlah_lembar, orientasi, uploaded_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $totalFiles = count($names);
            for ($i = 0; $i < $totalFiles; $i++) {
                $singleFile = [
                    'name'     => $names[$i] ?? '',
                    'type'     => $types[$i] ?? '',
                    'tmp_name' => $tmps[$i] ?? '',
                    'error'    => $errors[$i] ?? UPLOAD_ERR_NO_FILE,
                    'size'     => $sizes[$i] ?? 0,
                ];
                if ($singleFile['error'] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $up = uploadSoalPdfSafe($singleFile);
                if (!$up['ok']) {
                    $lastError = $up['error'];
                    continue;
                }

                $baseTitle = pathinfo($up['file_name'], PATHINFO_FILENAME);
                if ($judulInput !== '' && $totalFiles === 1) {
                    $finalTitle = mb_substr($judulInput, 0, 200);
                } elseif ($judulInput !== '') {
                    $finalTitle = mb_substr($judulInput . ' - ' . $baseTitle, 0, 200);
                } else {
                    $finalTitle = mb_substr($baseTitle, 0, 200);
                }

                $ins->execute([
                    $kategoriId,
                    $finalTitle,
                    $kodeSoal !== '' ? mb_substr($kodeSoal, 0, 50) : null,
                    $keterangan !== '' ? $keterangan : null,
                    $up['file_name'],
                    $up['file_path'],
                    $up['file_size'],
                    $up['jumlah_lembar'],
                    $orientasi,
                    (int)$userId,
                ]);
                $lastInsertedId = (int)$pdo->lastInsertId();
                $uploadedCount++;
            }

            if ($uploadedCount === 0) {
                $errCode = $lastError !== '' ? $lastError : 'no_file';
                header("Location: " . $redirectUrl . "?kategori_id=" . $kategoriId . "&error=" . urlencode($errCode));
                exit;
            }

            header("Location: " . $redirectUrl . "?kategori_id=" . $kategoriId . "&soal_id=" . $lastInsertedId . "&success=import&count=" . $uploadedCount);
            exit;
        } elseif ($action === 'edit_soal') {
            $id         = (int)($_POST['id'] ?? 0);
            $kategoriId = (int)($_POST['kategori_ujian_id'] ?? 0);
            $judulSoal  = trim((string)($_POST['judul_soal'] ?? ''));
            $kodeSoal   = trim((string)($_POST['kode_soal'] ?? ''));
            $keterangan = trim((string)($_POST['keterangan'] ?? ''));
            $orientasi  = (($_POST['orientasi'] ?? 'portrait') === 'landscape') ? 'landscape' : 'portrait';

            $get = $pdo->prepare("SELECT * FROM soal_ujian WHERE id = ?");
            $get->execute([$id]);
            $existing = $get->fetch();
            if (!$existing || $kategoriId <= 0 || $judulSoal === '') {
                header("Location: " . $redirectUrl . "?error=invalid_input");
                exit;
            }

            $fileName     = $existing['file_name'];
            $filePath     = $existing['file_path'];
            $fileSize     = (int)$existing['file_size'];
            $jumlahLembar = (int)$existing['jumlah_lembar'];

            if (isset($_FILES['pdf_file']) && ($_FILES['pdf_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $up = uploadSoalPdfSafe($_FILES['pdf_file']);
                if (!$up['ok']) {
                    header("Location: " . $redirectUrl . "?kategori_id=" . $kategoriId . "&soal_id=" . $id . "&error=" . urlencode($up['error']));
                    exit;
                }
                deleteSoalPdfSafe($existing['file_path']);
                $fileName     = $up['file_name'];
                $filePath     = $up['file_path'];
                $fileSize     = $up['file_size'];
                $jumlahLembar = $up['jumlah_lembar'];
            }

            $upd = $pdo->prepare("
                UPDATE soal_ujian
                SET kategori_ujian_id = ?, judul_soal = ?, kode_soal = ?, keterangan = ?,
                    file_name = ?, file_path = ?, file_size = ?, jumlah_lembar = ?, orientasi = ?
                WHERE id = ?
            ");
            $upd->execute([
                $kategoriId,
                mb_substr($judulSoal, 0, 200),
                $kodeSoal !== '' ? mb_substr($kodeSoal, 0, 50) : null,
                $keterangan !== '' ? $keterangan : null,
                $fileName,
                $filePath,
                $fileSize,
                $jumlahLembar,
                $orientasi,
                $id,
            ]);

            header("Location: " . $redirectUrl . "?kategori_id=" . $kategoriId . "&soal_id=" . $id . "&success=edit");
            exit;
        } elseif ($action === 'delete_soal') {
            $id = (int)($_POST['id'] ?? 0);
            $returnKategori = (int)($_POST['return_kategori_id'] ?? 0);
            $get = $pdo->prepare("SELECT file_path FROM soal_ujian WHERE id = ?");
            $get->execute([$id]);
            $row = $get->fetch();
            if ($row) {
                deleteSoalPdfSafe($row['file_path']);
                $pdo->prepare("DELETE FROM soal_ujian WHERE id = ?")->execute([$id]);
            }

            $qs = $returnKategori > 0 ? ("kategori_id=" . $returnKategori . "&deleted=1") : "deleted=1";
            header("Location: " . $redirectUrl . "?" . $qs);
            exit;
        }
    }
}

if (!function_exists('renderSoalUjianView')) {
    function renderSoalUjianView(PDO $pdo, array $options = []) {
        ensureKategoriUjianSchema($pdo);
        ensureSoalUjianSchema($pdo);

        $canManage   = !empty($options['can_manage']);
        $canDownload = array_key_exists('can_download', $options) ? (bool)$options['can_download'] : true;
        $basePageUrl = $options['base_url'] ?? (BASE_URL . '/admin/soal_ujian.php');

        $selectedKategoriId = isset($_GET['kategori_id']) ? (int)$_GET['kategori_id'] : 0;
        $selectedSoalId     = isset($_GET['soal_id']) ? (int)$_GET['soal_id'] : 0;
        $search             = trim((string)($_GET['search'] ?? ''));

        $kategoris = $pdo->query("SELECT id, nama_model FROM kategori_ujian ORDER BY id ASC")->fetchAll();
        $katCountsRows = $pdo->query("SELECT kategori_ujian_id, COUNT(*) AS cnt, COALESCE(SUM(jumlah_lembar), 0) AS lembar FROM soal_ujian GROUP BY kategori_ujian_id")->fetchAll();
        $katCounts = [];
        $totalAllSoal = 0;
        $totalAllLembar = 0;
        foreach ($katCountsRows as $kc) {
            $katCounts[(int)$kc['kategori_ujian_id']] = [
                'cnt'    => (int)$kc['cnt'],
                'lembar' => (int)$kc['lembar'],
            ];
            $totalAllSoal   += (int)$kc['cnt'];
            $totalAllLembar += (int)$kc['lembar'];
        }

        $where = [];
        $params = [];
        if ($selectedKategoriId > 0) {
            $where[] = "s.kategori_ujian_id = ?";
            $params[] = $selectedKategoriId;
        }
        if ($search !== '') {
            $where[] = "(s.judul_soal LIKE ? OR s.kode_soal LIKE ? OR s.file_name LIKE ? OR k.nama_model LIKE ?)";
            $sp = '%' . $search . '%';
            $params[] = $sp;
            $params[] = $sp;
            $params[] = $sp;
            $params[] = $sp;
        }
        $whereSql = !empty($where) ? ("WHERE " . implode(" AND ", $where)) : "";

        $stmt = $pdo->prepare("
            SELECT s.*, k.nama_model, u.nama_lengkap AS uploader_nama
            FROM soal_ujian s
            JOIN kategori_ujian k ON s.kategori_ujian_id = k.id
            LEFT JOIN users u ON s.uploaded_by = u.id
            $whereSql
            ORDER BY k.id ASC, s.created_at DESC, s.id DESC
        ");
        $stmt->execute($params);
        $soals = $stmt->fetchAll();

        $activeSoal = null;
        if (!empty($soals)) {
            if ($selectedSoalId > 0) {
                foreach ($soals as $s) {
                    if ((int)$s['id'] === $selectedSoalId) {
                        $activeSoal = $s;
                        break;
                    }
                }
            }
            if ($activeSoal === null) {
                $activeSoal = $soals[0];
                $selectedSoalId = (int)$activeSoal['id'];
            }
        }
        ?>

<!-- Hero Header -->
<div class="rounded-2xl p-6 mb-6 text-white shadow-lg relative overflow-hidden no-print" style="background: linear-gradient(135deg, #205072 0%, #329D9C 100%);">
    <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            <div class="w-12 h-12 rounded-2xl bg-white/15 border border-white/20 flex items-center justify-center shrink-0">
                <i class="ph ph-file-pdf text-2xl text-white"></i>
            </div>
            <div>
                <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">Soal Ujian (A4)</h2>
                <p class="text-sm text-white/80 mt-0.5">
                    <?= $canManage
                        ? 'Import file PDF soal per kategori ujian dan tampilkan tiap lembar soal dalam format kertas A4 siap cetak.'
                        : 'Tampilkan dan cetak lembar soal ujian PDF ukuran A4 sesuai kategori ujian.' ?>
                </p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <?php if ($canManage): ?>
            <button type="button" onclick="openModalImportSoal()" class="px-4 py-2.5 text-sm rounded-xl bg-white text-navy hover:bg-mint transition-all flex items-center font-bold shadow-md">
                <i class="ph ph-file-arrow-up text-lg mr-1.5 text-tosca"></i> Import PDF Soal
            </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Alerts -->
<?php if (isset($_GET['success'])): ?>
<div class="mb-5 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm no-print">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700 font-medium">
        <?php if ($_GET['success'] === 'import'): ?>
            Berhasil mengimport <strong><?= (int)($_GET['count'] ?? 1) ?></strong> file PDF soal ujian! Lembar soal ukuran A4 ditampilkan di bawah.
        <?php elseif ($_GET['success'] === 'edit'): ?>
            Informasi soal ujian berhasil diperbarui.
        <?php else: ?>
            Data berhasil disimpan.
        <?php endif; ?>
    </p>
</div>
<?php endif; ?>

<?php if (isset($_GET['deleted'])): ?>
<div class="mb-5 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm no-print">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700 font-medium">File soal ujian berhasil dihapus.</p>
</div>
<?php endif; ?>

<?php if (isset($_GET['error'])): ?>
<div class="mb-5 p-4 rounded-xl bg-red-50 border border-red-200 flex items-start shadow-sm no-print">
    <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-red-600 font-medium">
        <?php
        $err = $_GET['error'];
        if ($err === 'filetype') echo 'Format file tidak valid! Hanya file PDF (.pdf) yang diperbolehkan.';
        elseif ($err === 'filesize') echo 'Ukuran file PDF terlalu besar! Maksimal 20 MB per file.';
        elseif ($err === 'no_kategori') echo 'Pilih kategori ujian terlebih dahulu.';
        elseif ($err === 'no_file') echo 'Pilih minimal satu file PDF untuk diimport.';
        elseif ($err === 'invalid_input') echo 'Judul soal dan kategori wajib diisi.';
        else echo 'Gagal memproses file PDF soal.';
        ?>
    </p>
</div>
<?php endif; ?>

<!-- Summary Cards (Solid Colors) -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6 no-print">
    <div class="stat-card bg-navy">
        <div class="stat-icon"><i class="ph ph-files"></i></div>
        <div>
            <div class="stat-label">Total File PDF Soal</div>
            <div class="stat-value"><?= $totalAllSoal ?></div>
            <div class="stat-change up"><i class="ph ph-file-pdf"></i> Terimport</div>
        </div>
    </div>
    <div class="stat-card bg-teal">
        <div class="stat-icon"><i class="ph ph-book-open-text"></i></div>
        <div>
            <div class="stat-label">Kategori Ujian</div>
            <div class="stat-value"><?= count($kategoris) ?></div>
            <div class="stat-change up"><i class="ph ph-folders"></i> Tersedia</div>
        </div>
    </div>
    <div class="stat-card bg-green">
        <div class="stat-icon"><i class="ph ph-note"></i></div>
        <div>
            <div class="stat-label">Estimasi Lembar A4</div>
            <div class="stat-value"><?= $totalAllLembar ?></div>
            <div class="stat-change up"><i class="ph ph-printer"></i> Siap Cetak A4</div>
        </div>
    </div>
</div>

<!-- Category Filter Tabs + Search -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 mb-6 no-print">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
            <a href="<?= htmlspecialchars($basePageUrl . ($search !== '' ? ('?search=' . urlencode($search)) : '')) ?>"
               class="px-3.5 py-2 rounded-xl text-xs font-semibold transition-all border <?= $selectedKategoriId === 0 ? 'bg-navy text-white border-navy shadow-sm' : 'bg-gray-50 text-gray-600 border-gray-200 hover:bg-gray-100' ?>">
                Semua Kategori (<?= $totalAllSoal ?>)
            </a>
            <?php foreach ($kategoris as $k):
                $kid = (int)$k['id'];
                $cnt = $katCounts[$kid]['cnt'] ?? 0;
                $tabUrl = $basePageUrl . '?kategori_id=' . $kid . ($search !== '' ? ('&search=' . urlencode($search)) : '');
            ?>
            <a href="<?= htmlspecialchars($tabUrl) ?>"
               class="px-3.5 py-2 rounded-xl text-xs font-semibold transition-all border <?= $selectedKategoriId === $kid ? 'bg-tosca text-white border-tosca shadow-sm' : 'bg-gray-50 text-gray-600 border-gray-200 hover:bg-gray-100' ?>">
                <?= htmlspecialchars($k['nama_model']) ?>
                <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] <?= $selectedKategoriId === $kid ? 'bg-white/20 text-white' : 'bg-gray-200 text-gray-700' ?>"><?= $cnt ?></span>
            </a>
            <?php endforeach; ?>
        </div>

        <form method="GET" action="<?= htmlspecialchars($basePageUrl) ?>" class="flex items-center gap-2 min-w-[240px]">
            <?php if ($selectedKategoriId > 0): ?>
                <input type="hidden" name="kategori_id" value="<?= $selectedKategoriId ?>">
            <?php endif; ?>
            <div class="relative flex-1">
                <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari judul / kode soal..." class="w-full pl-9 pr-3 py-2 border border-gray-200 rounded-xl text-xs focus:ring-2 focus:ring-tosca/40 focus:border-tosca outline-none">
            </div>
            <?php if ($search !== ''): ?>
                <a href="<?= htmlspecialchars($basePageUrl . ($selectedKategoriId > 0 ? ('?kategori_id=' . $selectedKategoriId) : '')) ?>" class="px-3 py-2 text-xs bg-gray-100 text-gray-600 rounded-xl hover:bg-gray-200">Reset</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<?php if (!empty($soals)): ?>
<div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">

    <!-- Sidebar Daftar Paket PDF Soal -->
    <div class="xl:col-span-4 bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden no-print">
        <div class="px-4 py-3.5 border-b border-gray-100 flex items-center justify-between bg-gray-50/70">
            <span class="text-xs font-bold uppercase tracking-wider text-gray-600 flex items-center gap-1.5">
                <i class="ph ph-list-bullets text-tosca text-base"></i> Daftar PDF Soal (<?= count($soals) ?>)
            </span>
            <span class="text-[11px] text-gray-400">Klik untuk buka A4</span>
        </div>
        <div class="divide-y divide-gray-100 max-h-[680px] overflow-y-auto">
            <?php foreach ($soals as $s):
                $isActive = ((int)$s['id'] === (int)$selectedSoalId);
                $viewUrl  = $basePageUrl . '?' . http_build_query(array_filter([
                    'kategori_id' => $selectedKategoriId > 0 ? $selectedKategoriId : null,
                    'search'      => $search !== '' ? $search : null,
                    'soal_id'     => (int)$s['id'],
                ]));
            ?>
            <div class="p-3.5 transition-colors <?= $isActive ? 'bg-tosca/10 border-l-4 border-l-tosca' : 'hover:bg-gray-50' ?>">
                <div class="flex items-start justify-between gap-2">
                    <a href="<?= htmlspecialchars($viewUrl) ?>" class="flex-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5 mb-1">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-navy/10 text-navy">
                                <?= htmlspecialchars($s['nama_model']) ?>
                            </span>
                            <?php if (!empty($s['kode_soal'])): ?>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700">
                                Kode: <?= htmlspecialchars($s['kode_soal']) ?>
                            </span>
                            <?php endif; ?>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-gray-100 text-gray-600">
                                <?= strtoupper($s['orientasi']) ?> A4
                            </span>
                        </div>
                        <div class="font-bold text-sm text-gray-800 truncate"><?= htmlspecialchars($s['judul_soal']) ?></div>
                        <div class="text-[11px] text-gray-500 mt-0.5 flex flex-wrap items-center gap-2">
                            <span><i class="ph ph-file-pdf text-red-500"></i> <?= htmlspecialchars($s['file_name']) ?></span>
                            <span>&bull; <?= (int)$s['jumlah_lembar'] ?> lembar</span>
                            <span>&bull; <?= formatSoalFileSize($s['file_size']) ?></span>
                        </div>
                    </a>
                    <?php if ($canManage): ?>
                    <div class="flex items-center gap-1 shrink-0">
                        <button type="button"
                                onclick='openModalEditSoal(<?= htmlspecialchars(json_encode([
                                    "id" => (int)$s["id"],
                                    "kategori_ujian_id" => (int)$s["kategori_ujian_id"],
                                    "judul_soal" => $s["judul_soal"],
                                    "kode_soal" => $s["kode_soal"] ?? "",
                                    "keterangan" => $s["keterangan"] ?? "",
                                    "orientasi" => $s["orientasi"] ?? "portrait",
                                    "file_name" => $s["file_name"],
                                ]), ENT_QUOTES, "UTF-8") ?>)'
                                class="p-1.5 rounded-lg text-blue-600 bg-blue-50 hover:bg-blue-100 transition-colors"
                                title="Edit Info / Ganti PDF">
                            <i class="ph ph-pencil-simple text-sm"></i>
                        </button>
                        <form method="POST" action="" class="inline" onsubmit="return confirm('Hapus file PDF soal ini?');">
                            <input type="hidden" name="action" value="delete_soal">
                            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                            <input type="hidden" name="return_kategori_id" value="<?= $selectedKategoriId ?>">
                            <button type="submit" class="p-1.5 rounded-lg text-red-600 bg-red-50 hover:bg-red-100 transition-colors" title="Hapus Soal">
                                <i class="ph ph-trash text-sm"></i>
                            </button>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Viewer A4 Multi-Lembar Soal -->
    <div class="xl:col-span-8">
        <?php if ($activeSoal !== null):
            $activePdfUrl = BASE_URL . '/' . ltrim($activeSoal['file_path'], '/');
            $isLandscape  = (($activeSoal['orientasi'] ?? 'portrait') === 'landscape');
            $a4PageStyle  = $isLandscape ? 'width: 297mm; min-height: 210mm;' : 'width: 210mm; min-height: 297mm;';
        ?>
        <!-- Action Bar Viewer -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 mb-4 flex flex-wrap items-center justify-between gap-3 no-print">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="badge badge-teal"><?= htmlspecialchars($activeSoal['nama_model']) ?></span>
                    <?php if (!empty($activeSoal['kode_soal'])): ?>
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800">Kode: <?= htmlspecialchars($activeSoal['kode_soal']) ?></span>
                    <?php endif; ?>
                    <span id="pdf-page-badge" class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-700">
                        Memuat lembar A4...
                    </span>
                </div>
                <h3 class="text-base font-bold text-gray-800 mt-1 truncate"><?= htmlspecialchars($activeSoal['judul_soal']) ?></h3>
                <?php if (!empty($activeSoal['keterangan'])): ?>
                    <p class="text-xs text-gray-500 mt-0.5"><?= nl2br(htmlspecialchars($activeSoal['keterangan'])) ?></p>
                <?php endif; ?>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <select id="a4-zoom-select" onchange="setA4Zoom(this.value)" class="px-2.5 py-1.5 text-xs border border-gray-200 rounded-xl bg-white text-gray-700 font-medium">
                    <option value="fit" selected>Zoom: Pas Lebar</option>
                    <option value="0.75">75%</option>
                    <option value="1">100% (A4 Asli)</option>
                    <option value="1.25">125%</option>
                </select>
                <?php if ($canDownload): ?>
                <a href="<?= htmlspecialchars($activePdfUrl) ?>" download="<?= htmlspecialchars($activeSoal['file_name']) ?>" class="px-3.5 py-2 text-xs font-semibold rounded-xl border border-tosca text-tosca bg-tosca/5 hover:bg-tosca/10 transition-colors flex items-center">
                    <i class="ph ph-download-simple mr-1.5 text-sm"></i> Download PDF
                </a>
                <?php endif; ?>
                <button type="button" onclick="window.print()" class="btn-primary px-4 py-2 text-xs font-bold rounded-xl shadow-md flex items-center">
                    <i class="ph ph-printer mr-1.5 text-sm"></i> Cetak A4
                </button>
            </div>
        </div>

        <!-- Container Lembar A4 -->
        <div id="soal-a4-scroll-wrap" class="overflow-x-auto pb-4">
            <div id="soal-a4-sheets" class="flex flex-col items-center gap-6">
                <!-- Placeholder saat PDF.js memuat halaman -->
                <div id="pdf-loading-box" class="bg-white rounded-2xl shadow-sm border border-gray-200 p-10 text-center w-full no-print">
                    <i class="ph ph-spinner-gap text-4xl text-tosca animate-spin block mb-2"></i>
                    <p class="text-sm font-semibold text-gray-700">Menyiapkan beberapa lembar soal ukuran A4...</p>
                    <p class="text-xs text-gray-400 mt-1"><?= htmlspecialchars($activeSoal['file_name']) ?></p>
                </div>
            </div>

            <!-- Fallback Embedded PDF Viewer jika offline / PDF.js gagal -->
            <div id="pdf-fallback-box" class="hidden">
                <div class="a4-sheet-fallback bg-white rounded-2xl shadow-lg border border-gray-200 mx-auto overflow-hidden" style="<?= $a4PageStyle ?> max-width:100%;">
                    <iframe src="<?= htmlspecialchars($activePdfUrl) ?>#view=FitH" style="width:100%; height:297mm; border:none;"></iframe>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php else: ?>
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-12 text-center no-print">
    <div class="w-16 h-16 rounded-2xl bg-tosca/10 text-tosca flex items-center justify-center mx-auto mb-4">
        <i class="ph ph-file-pdf text-3xl"></i>
    </div>
    <h3 class="text-lg font-bold text-gray-800 mb-1">Belum Ada Soal Ujian</h3>
    <p class="text-sm text-gray-500 max-w-md mx-auto mb-5">
        <?= $canManage
            ? 'Belum ada file PDF soal untuk kategori ini. Import PDF soal ukuran A4 (bisa berisi beberapa lembar soal sekaligus).'
            : 'Admin belum mengunggah file PDF soal untuk kategori ini.' ?>
    </p>
    <?php if ($canManage): ?>
    <button type="button" onclick="openModalImportSoal()" class="btn-primary px-5 py-2.5 rounded-xl text-sm font-semibold inline-flex items-center shadow-md">
        <i class="ph ph-file-arrow-up text-lg mr-2"></i> Import PDF Soal Sekarang
    </button>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($canManage): ?>
<!-- Modal Import PDF Soal -->
<div id="modal-import-soal" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl w-full max-w-xl overflow-hidden shadow-2xl max-h-[92vh] overflow-y-auto">
        <div class="px-6 py-4 flex justify-between items-center text-white sticky top-0 z-10" style="background: linear-gradient(135deg, #205072, #329D9C);">
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center"><i class="ph ph-file-arrow-up text-lg"></i></div>
                <div>
                    <h3 class="text-base font-bold">Import PDF Soal Ujian (A4)</h3>
                    <p class="text-[11px] text-white/75">Satu PDF dapat berisi beberapa lembar soal ukuran A4</p>
                </div>
            </div>
            <button type="button" onclick="document.getElementById('modal-import-soal').classList.add('hidden')" class="text-white/80 hover:text-white"><i class="ph ph-x text-xl"></i></button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" class="p-6 space-y-4">
            <input type="hidden" name="action" value="import_pdf">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Kategori Ujian <span class="text-red-500">*</span></label>
                    <select name="kategori_ujian_id" required class="w-full px-3.5 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca focus:border-tosca">
                        <option value="">-- Pilih Kategori --</option>
                        <?php foreach ($kategoris as $k): ?>
                            <option value="<?= (int)$k['id'] ?>" <?= $selectedKategoriId === (int)$k['id'] ? 'selected' : '' ?>><?= htmlspecialchars($k['nama_model']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Kode Soal / Paket (Opsional)</label>
                    <input type="text" name="kode_soal" placeholder="Contoh: A / Paket 1" class="w-full px-3.5 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca focus:border-tosca">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Judul Soal (Opsional)</label>
                    <input type="text" name="judul_soal" placeholder="Otomatis pakai nama file PDF jika kosong" class="w-full px-3.5 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca focus:border-tosca">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Orientasi Kertas A4</label>
                    <select name="orientasi" class="w-full px-3.5 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca focus:border-tosca">
                        <option value="portrait" selected>A4 Portrait (210 × 297 mm)</option>
                        <option value="landscape">A4 Landscape (297 × 210 mm)</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Keterangan (Opsional)</label>
                <textarea name="keterangan" rows="2" placeholder="Catatan tambahan untuk juri / panitia..." class="w-full px-3.5 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca focus:border-tosca"></textarea>
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">File PDF Soal <span class="text-red-500">*</span></label>
                <label class="cursor-pointer block border-2 border-dashed border-gray-300 rounded-2xl p-6 text-center hover:border-tosca hover:bg-tosca/5 transition-all">
                    <i class="ph ph-file-pdf text-4xl text-red-500 block mb-2"></i>
                    <span class="text-sm font-semibold text-gray-700 block">Klik untuk pilih 1 atau beberapa file PDF soal</span>
                    <span class="text-xs text-gray-400">Format .pdf (maks. 20 MB/file), otomatis menampilkan seluruh lembar soal A4</span>
                    <input type="file" name="pdf_files[]" accept=".pdf,application/pdf" multiple required class="hidden" onchange="showSelectedPdfNames(this)">
                    <p id="selected-pdf-names" class="mt-2 text-xs text-tosca font-semibold"></p>
                </label>
            </div>

            <div class="pt-2 flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('modal-import-soal').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50 text-sm">Batal</button>
                <button type="submit" class="px-5 py-2 btn-primary rounded-xl shadow-md text-sm font-semibold flex items-center">
                    <i class="ph ph-upload-simple mr-1.5"></i> Import &amp; Tampilkan A4
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Soal -->
<div id="modal-edit-soal" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl w-full max-w-xl overflow-hidden shadow-2xl max-h-[92vh] overflow-y-auto">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
            <h3 class="text-base font-bold text-gray-800 flex items-center gap-2"><i class="ph ph-pencil-simple text-tosca"></i> Edit Soal Ujian</h3>
            <button type="button" onclick="document.getElementById('modal-edit-soal').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" class="p-6 space-y-4">
            <input type="hidden" name="action" value="edit_soal">
            <input type="hidden" name="id" id="edit-soal-id">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Kategori Ujian <span class="text-red-500">*</span></label>
                    <select name="kategori_ujian_id" id="edit-soal-kategori" required class="w-full px-3.5 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca focus:border-tosca">
                        <?php foreach ($kategoris as $k): ?>
                            <option value="<?= (int)$k['id'] ?>"><?= htmlspecialchars($k['nama_model']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Kode Soal</label>
                    <input type="text" name="kode_soal" id="edit-soal-kode" class="w-full px-3.5 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca focus:border-tosca">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Judul Soal <span class="text-red-500">*</span></label>
                    <input type="text" name="judul_soal" id="edit-soal-judul" required class="w-full px-3.5 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca focus:border-tosca">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Orientasi Kertas A4</label>
                    <select name="orientasi" id="edit-soal-orientasi" class="w-full px-3.5 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca focus:border-tosca">
                        <option value="portrait">A4 Portrait (210 × 297 mm)</option>
                        <option value="landscape">A4 Landscape (297 × 210 mm)</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Keterangan</label>
                <textarea name="keterangan" id="edit-soal-keterangan" rows="2" class="w-full px-3.5 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca focus:border-tosca"></textarea>
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Ganti File PDF (Opsional — saat ini: <span id="edit-soal-filename" class="text-tosca"></span>)</label>
                <input type="file" name="pdf_file" accept=".pdf,application/pdf" class="w-full text-xs text-gray-600 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-tosca/10 file:text-tosca hover:file:bg-tosca/20">
            </div>

            <div class="pt-2 flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('modal-edit-soal').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50 text-sm">Batal</button>
                <button type="submit" class="px-5 py-2 btn-primary rounded-xl shadow-md text-sm font-semibold">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<style>
<?php $activeIsLandscape = ($activeSoal !== null && ($activeSoal['orientasi'] ?? 'portrait') === 'landscape'); ?>
@page {
    size: A4 <?= $activeIsLandscape ? 'landscape' : 'portrait' ?>;
    margin: 0 !important;
}
.a4-sheet-page {
    width: <?= $activeIsLandscape ? '297mm' : '210mm' ?>;
    min-height: <?= $activeIsLandscape ? '210mm' : '297mm' ?>;
    background: #ffffff;
    box-shadow: 0 10px 30px rgba(15, 23, 42, 0.12);
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    overflow: hidden;
    position: relative;
    transform-origin: top center;
}
.a4-sheet-canvas {
    width: 100%;
    height: auto;
    display: block;
}
.a4-sheet-badge {
    position: absolute;
    top: 10px;
    right: 12px;
    background: rgba(15, 23, 42, 0.72);
    color: #fff;
    font-size: 11px;
    font-weight: 700;
    padding: 3px 9px;
    border-radius: 999px;
    pointer-events: none;
}
@media print {
    .no-print, aside, header, nav, footer, .a4-sheet-badge { display: none !important; }
    body, html, main, .flex-1, #main-content-area, .max-w-7xl, #soal-a4-scroll-wrap {
        height: auto !important;
        overflow: visible !important;
        display: block !important;
        background: #fff !important;
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
    }
    #soal-a4-sheets {
        display: block !important;
    }
    .a4-sheet-outer {
        width: 100% !important;
        height: auto !important;
        margin: 0 !important;
        padding: 0 !important;
    }
    .a4-sheet-page {
        width: 100% !important;
        min-height: auto !important;
        border: none !important;
        box-shadow: none !important;
        border-radius: 0 !important;
        transform: none !important;
        page-break-after: always;
        page-break-inside: avoid;
        margin: 0 !important;
    }
    .a4-sheet-page:last-child {
        page-break-after: auto;
    }
}
</style>

<script>
function openModalImportSoal() {
    document.getElementById('modal-import-soal').classList.remove('hidden');
}
function showSelectedPdfNames(input) {
    const label = document.getElementById('selected-pdf-names');
    if (!input.files || input.files.length === 0) {
        label.textContent = '';
        return;
    }
    const names = Array.from(input.files).map(f => f.name);
    label.textContent = names.length + ' file dipilih: ' + names.join(', ');
}
function openModalEditSoal(data) {
    document.getElementById('edit-soal-id').value = data.id || '';
    document.getElementById('edit-soal-kategori').value = data.kategori_ujian_id || '';
    document.getElementById('edit-soal-judul').value = data.judul_soal || '';
    document.getElementById('edit-soal-kode').value = data.kode_soal || '';
    document.getElementById('edit-soal-keterangan').value = data.keterangan || '';
    document.getElementById('edit-soal-orientasi').value = data.orientasi || 'portrait';
    document.getElementById('edit-soal-filename').textContent = data.file_name || '';
    document.getElementById('modal-edit-soal').classList.remove('hidden');
}
</script>

<?php if ($activeSoal !== null): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script>
let currentZoomMode = 'fit';

function applyA4Scale() {
    const wrap = document.getElementById('soal-a4-scroll-wrap');
    const outers = document.querySelectorAll('.a4-sheet-outer');
    if (!wrap || outers.length === 0) return;
    const availWidth = Math.max(280, wrap.clientWidth - 16);

    outers.forEach(outer => {
        const pageEl = outer.querySelector('.a4-sheet-page');
        if (!pageEl) return;
        pageEl.style.transform = 'none';
        const naturalW = pageEl.offsetWidth;
        const naturalH = pageEl.offsetHeight;
        let scale = 1;
        if (currentZoomMode === 'fit') {
            scale = Math.min(1, availWidth / naturalW);
        } else {
            scale = parseFloat(currentZoomMode) || 1;
        }
        pageEl.style.transform = 'scale(' + scale + ')';
        outer.style.width = Math.round(naturalW * scale) + 'px';
        outer.style.height = Math.round(naturalH * scale) + 'px';
    });
}

function setA4Zoom(val) {
    currentZoomMode = val;
    applyA4Scale();
}

window.addEventListener('resize', applyA4Scale);

(async function renderA4PdfSheets() {
    const pdfUrl = <?= json_encode(BASE_URL . '/' . ltrim($activeSoal['file_path'], '/')) ?>;
    const container = document.getElementById('soal-a4-sheets');
    const badgeEl = document.getElementById('pdf-page-badge');
    const fallbackEl = document.getElementById('pdf-fallback-box');

    if (typeof pdfjsLib === 'undefined') {
        if (container) container.classList.add('hidden');
        if (fallbackEl) fallbackEl.classList.remove('hidden');
        if (badgeEl) badgeEl.textContent = <?= (int)$activeSoal['jumlah_lembar'] ?> + ' Lembar (Mode Browser)';
        return;
    }

    try {
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
        const pdf = await pdfjsLib.getDocument(pdfUrl).promise;
        const totalPages = pdf.numPages;

        if (badgeEl) {
            badgeEl.textContent = totalPages + ' Lembar Soal • Ukuran A4';
        }
        container.innerHTML = '';

        for (let pageNum = 1; pageNum <= totalPages; pageNum++) {
            const page = await pdf.getPage(pageNum);
            // Render dengan resolusi tinggi (scale 2.0) agar tajam saat dicetak A4
            const viewport = page.getViewport({ scale: 2.0 });

            const outer = document.createElement('div');
            outer.className = 'a4-sheet-outer flex justify-center';

            const sheet = document.createElement('div');
            sheet.className = 'a4-sheet-page';

            const canvas = document.createElement('canvas');
            canvas.className = 'a4-sheet-canvas';
            canvas.width = viewport.width;
            canvas.height = viewport.height;

            const badge = document.createElement('div');
            badge.className = 'a4-sheet-badge no-print';
            badge.textContent = 'Lembar ' + pageNum + ' / ' + totalPages + ' (A4)';

            sheet.appendChild(canvas);
            sheet.appendChild(badge);
            outer.appendChild(sheet);
            container.appendChild(outer);

            const ctx = canvas.getContext('2d');
            await page.render({ canvasContext: ctx, viewport: viewport }).promise;
        }

        applyA4Scale();
    } catch (err) {
        console.error('Gagal merender PDF A4:', err);
        if (container) container.classList.add('hidden');
        if (fallbackEl) fallbackEl.classList.remove('hidden');
        if (badgeEl) badgeEl.textContent = 'Mode Browser PDF';
    }
})();
</script>
<?php endif; ?>

        <?php
    }
}
