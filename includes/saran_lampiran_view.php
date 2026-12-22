<?php
/**
 * Shared helper & premium table UI for Saran & Lampiran (Admin & Juri).
 */

if (!function_exists('deleteLampiranFileSafe')) {
    function deleteLampiranFileSafe($filePath) {
        $filePath = trim((string)$filePath);
        if ($filePath === '') return;

        $relPath = preg_replace('#^(?:' . preg_quote(BASE_URL, '#') . '|/ujianalmiftah)?/#', '', $filePath);
        $relPath = ltrim($relPath, '/\\');
        if ($relPath === '') return;

        $realPath = __DIR__ . '/../' . $relPath;
        if (is_file($realPath)) {
            @unlink($realPath);
        }
    }
}

if (!function_exists('uploadLampiranFileSafe')) {
    function uploadLampiranFileSafe(array $fileInput, $customName = '') {
        if (!isset($fileInput['error']) || $fileInput['error'] === UPLOAD_ERR_NO_FILE) {
            return ['ok' => true, 'has_file' => false];
        }
        if ($fileInput['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'upload'];
        }
        if (($fileInput['size'] ?? 0) > 10 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'filesize'];
        }

        $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'];
        $allowedExts  = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];
        $ftype = (string)($fileInput['type'] ?? '');
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detected = @finfo_file($finfo, $fileInput['tmp_name']);
                @finfo_close($finfo);
                if ($detected) {
                    $ftype = $detected;
                }
            }
        }
        $ext = strtolower(pathinfo((string)($fileInput['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ftype, $allowedMimes, true) || !in_array($ext, $allowedExts, true)) {
            return ['ok' => false, 'error' => 'filetype'];
        }

        $uploadDir = __DIR__ . '/../uploads/lampiran/';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0775, true);
        }

        $uniqueName = time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest       = $uploadDir . $uniqueName;
        if (!move_uploaded_file($fileInput['tmp_name'], $dest)) {
            return ['ok' => false, 'error' => 'upload'];
        }

        $namaFile = trim((string)$customName);
        if ($namaFile === '') {
            $namaFile = (string)($fileInput['name'] ?? $uniqueName);
        }

        return [
            'ok'        => true,
            'has_file'  => true,
            'nama_file' => $namaFile,
            'file_path' => BASE_URL . '/uploads/lampiran/' . $uniqueName,
            'file_type' => $ftype,
        ];
    }
}

if (!function_exists('handleSaranLampiranPost')) {
    function handleSaranLampiranPost(PDO $pdo, $userId, $isAdmin, $redirectUrl) {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
        $action = $_POST['action'] ?? '';
        $userId = (int)$userId;

        if ($action === 'add') {
            if (!$isAdmin) {
                requireRolePermission($pdo, 'juri.saran_create', $redirectUrl);
            }
            $temuan    = trim($_POST['temuan'] ?? '');
            $usulan    = trim($_POST['usulan'] ?? '');
            $nama_file = '';
            $file_path = '';
            $file_type = '';

            if (isset($_FILES['lampiran'])) {
                $up = uploadLampiranFileSafe($_FILES['lampiran'], $_POST['nama_lampiran'] ?? '');
                if (!$up['ok']) {
                    header("Location: " . $redirectUrl . "?error=" . urlencode($up['error']));
                    exit;
                }
                if (!empty($up['has_file'])) {
                    $nama_file = $up['nama_file'];
                    $file_path = $up['file_path'];
                    $file_type = $up['file_type'];
                }
            }

            $stmt = $pdo->prepare("INSERT INTO saran_lampiran (user_id, temuan, usulan, nama_file, file_path, file_type) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$userId, $temuan, $usulan, $nama_file, $file_path, $file_type]);

            header("Location: " . $redirectUrl . "?success=add");
            exit;
        } elseif ($action === 'delete') {
            if (!$isAdmin) {
                requireRolePermission($pdo, 'juri.saran_delete', $redirectUrl);
            }
            $id = (int)($_POST['id'] ?? 0);
            if ($isAdmin) {
                $get = $pdo->prepare("SELECT file_path FROM saran_lampiran WHERE id = ?");
                $get->execute([$id]);
            } else {
                $get = $pdo->prepare("SELECT file_path FROM saran_lampiran WHERE id = ? AND user_id = ?");
                $get->execute([$id, $userId]);
            }
            $row = $get->fetch();
            if ($row && !empty($row['file_path'])) {
                deleteLampiranFileSafe($row['file_path']);
            }

            if ($isAdmin) {
                $stmt = $pdo->prepare("DELETE FROM saran_lampiran WHERE id = ?");
                $stmt->execute([$id]);
            } else {
                $stmt = $pdo->prepare("DELETE FROM saran_lampiran WHERE id = ? AND user_id = ?");
                $stmt->execute([$id, $userId]);
            }

            header("Location: " . $redirectUrl . "?deleted=1");
            exit;
        } elseif ($action === 'edit') {
            if (!$isAdmin) {
                requireRolePermission($pdo, 'juri.saran_edit', $redirectUrl);
            }
            $id           = (int)($_POST['id'] ?? 0);
            $temuan       = trim($_POST['temuan'] ?? '');
            $usulan       = trim($_POST['usulan'] ?? '');
            $namaLampiran = trim($_POST['nama_lampiran'] ?? '');

            if ($isAdmin) {
                $get = $pdo->prepare("SELECT id, file_path, file_type, nama_file FROM saran_lampiran WHERE id = ?");
                $get->execute([$id]);
            } else {
                $get = $pdo->prepare("SELECT id, file_path, file_type, nama_file FROM saran_lampiran WHERE id = ? AND user_id = ?");
                $get->execute([$id, $userId]);
            }
            $existing = $get->fetch();
            if (!$existing) {
                header("Location: " . $redirectUrl . "?error=notfound");
                exit;
            }

            $file_path = $existing['file_path'];
            $file_type = $existing['file_type'];
            $nama_file = $namaLampiran !== '' ? $namaLampiran : ($existing['nama_file'] ?? '');

            if (isset($_FILES['lampiran']) && ($_FILES['lampiran']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $up = uploadLampiranFileSafe($_FILES['lampiran'], $namaLampiran);
                if (!$up['ok']) {
                    header("Location: " . $redirectUrl . "?error=" . urlencode($up['error']));
                    exit;
                }
                if (!empty($up['has_file'])) {
                    if (!empty($existing['file_path'])) {
                        deleteLampiranFileSafe($existing['file_path']);
                    }
                    $nama_file = $up['nama_file'];
                    $file_path = $up['file_path'];
                    $file_type = $up['file_type'];
                }
            }

            if ($isAdmin) {
                $stmt = $pdo->prepare("UPDATE saran_lampiran SET temuan = ?, usulan = ?, nama_file = ?, file_path = ?, file_type = ? WHERE id = ?");
                $stmt->execute([$temuan, $usulan, $nama_file, $file_path, $file_type, $id]);
            } else {
                $stmt = $pdo->prepare("UPDATE saran_lampiran SET temuan = ?, usulan = ?, nama_file = ?, file_path = ?, file_type = ? WHERE id = ? AND user_id = ?");
                $stmt->execute([$temuan, $usulan, $nama_file, $file_path, $file_type, $id, $userId]);
            }

            header("Location: " . $redirectUrl . "?success=edit");
            exit;
        }
    }
}

if (isset($renderSaranView) && $renderSaranView === true):
    $isAdmin      = !empty($isAdmin);
    $totalItems   = count($items);
    $countFoto    = 0;
    $countPdf     = 0;
    $countUsulan  = 0;
    $pelaporSet   = [];

    foreach ($items as $it) {
        $ft = (string)($it['file_type'] ?? '');
        if (!empty($it['file_path'])) {
            if (strpos($ft, 'image') !== false) {
                $countFoto++;
            } elseif (strpos($ft, 'pdf') !== false) {
                $countPdf++;
            }
        }
        if (trim((string)($it['usulan'] ?? '')) !== '') {
            $countUsulan++;
        }
        if (!empty($it['user_id'])) {
            $pelaporSet[(int)$it['user_id']] = true;
        }
    }
    $countLampiran = $countFoto + $countPdf;
?>

<!-- Header Banner -->
<div class="relative overflow-hidden rounded-2xl mb-6 p-6 text-white shadow-lg" style="background-color: #1B4965;">
    <div style="position:absolute;right:-3rem;top:-3rem;width:12rem;height:12rem;border-radius:50%;background:rgba(123,228,149,0.12);pointer-events:none;"></div>
    <div style="position:absolute;right:8rem;bottom:-3.5rem;width:8rem;height:8rem;border-radius:50%;background:rgba(255,255,255,0.06);pointer-events:none;"></div>

    <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-2xl bg-white/15 backdrop-blur-sm border border-white/20 flex items-center justify-center shrink-0 shadow-inner">
                <i class="ph ph-note-pencil text-2xl text-white"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">Saran &amp; Lampiran</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-white/15 border border-white/20 text-mint">
                        <?= $isAdmin ? 'Rekap Seluruh Laporan' : 'Catatan Pelaksanaan Ujian' ?>
                    </span>
                </div>
                <p class="text-sm text-white/80 mt-1">
                    <?= $isAdmin
                        ? 'Pantau seluruh temuan lapangan, usulan perbaikan, dan dokumentasi foto/PDF dari admin &amp; juri dalam tampilan tabel terstruktur.'
                        : 'Catat temuan lapangan, usulan perbaikan, serta lampirkan bukti foto atau dokumen PDF secara rapi.' ?>
                </p>
            </div>
        </div>
        <?php
        $canSaranCreate = $isAdmin || hasRolePermission($pdo, 'juri.saran_create');
        $canSaranEdit   = $isAdmin || hasRolePermission($pdo, 'juri.saran_edit');
        $canSaranDelete = $isAdmin || hasRolePermission($pdo, 'juri.saran_delete');
        ?>
        <div class="flex flex-wrap items-center gap-2">
            <?php if ($isAdmin): ?>
            <a href="<?= BASE_URL ?>/admin/saran_lampiran.php?export=csv" class="px-3.5 py-2 text-sm rounded-xl bg-white/15 hover:bg-white/25 border border-white/20 text-white transition-all flex items-center font-medium backdrop-blur-sm">
                <i class="ph ph-download-simple mr-1.5"></i> Export CSV
            </a>
            <?php endif; ?>
            <?php if ($canSaranCreate): ?>
            <button onclick="document.getElementById('modal-add').classList.remove('hidden')" class="px-4 py-2 text-sm rounded-xl bg-white text-navy hover:bg-mint transition-all flex items-center font-semibold shadow-sm">
                <i class="ph ph-plus-circle text-lg mr-1.5 text-tosca"></i> Tambah Saran
            </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Alerts -->
<?php if (isset($_GET['success'])): ?>
<div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700 font-medium">
        <?= $_GET['success'] === 'edit' ? 'Data saran &amp; lampiran berhasil diperbarui.' : 'Saran &amp; lampiran berhasil ditambahkan.' ?>
    </p>
</div>
<?php endif; ?>

<?php if (isset($_GET['deleted'])): ?>
<div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700 font-medium">Data berhasil dihapus.</p>
</div>
<?php endif; ?>

<?php if (isset($_GET['error'])): ?>
<div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 flex items-start shadow-sm">
    <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-red-600 font-medium">
        <?php
        $err = $_GET['error'];
        if ($err === 'filetype') {
            echo 'Format file tidak didukung. Gunakan JPG, PNG, GIF, WebP, atau PDF.';
        } elseif ($err === 'filesize') {
            echo 'Ukuran file terlalu besar. Maksimal 10MB.';
        } elseif ($err === 'notfound') {
            echo 'Data tidak ditemukan atau tidak memiliki akses.';
        } elseif ($err === 'no_permission') {
            echo 'Akses ditolak! Admin tidak mengizinkan aksi tersebut untuk role Juri.';
        } else {
            echo 'Terjadi kesalahan saat memproses data.';
        }
        ?>
    </p>
</div>
<?php endif; ?>

<!-- 4 KPI Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="stat-card bg-navy animate-in delay-1">
        <div class="stat-icon navy"><i class="ph ph-note-pencil"></i></div>
        <div>
            <div class="stat-label">Total Catatan</div>
            <div class="stat-value"><?= $totalItems ?></div>
            <div class="stat-change up"><i class="ph ph-list-checks"></i> Temuan &amp; Usulan</div>
        </div>
    </div>
    <div class="stat-card bg-teal animate-in delay-2">
        <div class="stat-icon teal"><i class="ph ph-image"></i></div>
        <div>
            <div class="stat-label">Lampiran Foto</div>
            <div class="stat-value"><?= $countFoto ?></div>
            <div class="stat-change up"><i class="ph ph-camera"></i> Dokumentasi Gambar</div>
        </div>
    </div>
    <div class="stat-card bg-green animate-in delay-3">
        <div class="stat-icon green"><i class="ph ph-file-pdf"></i></div>
        <div>
            <div class="stat-label">Lampiran PDF</div>
            <div class="stat-value"><?= $countPdf ?></div>
            <div class="stat-change up"><i class="ph ph-files"></i> Dokumen Pendukung</div>
        </div>
    </div>
    <div class="stat-card bg-mint animate-in delay-4">
        <div class="stat-icon mint"><i class="ph <?= $isAdmin ? 'ph-users-three' : 'ph-lightbulb' ?>"></i></div>
        <div>
            <div class="stat-label"><?= $isAdmin ? 'Pelapor Aktif' : 'Memuat Usulan' ?></div>
            <div class="stat-value"><?= $isAdmin ? count($pelaporSet) : $countUsulan ?></div>
            <div class="stat-change up">
                <i class="ph <?= $isAdmin ? 'ph-user-check' : 'ph-paperclip' ?>"></i>
                <?= $isAdmin ? 'Kontributor Saran' : ($countLampiran . ' Ada Lampiran') ?>
            </div>
        </div>
    </div>
</div>

<!-- Search & Filter Bar -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 mb-5">
    <div class="flex flex-col md:flex-row gap-3 items-stretch md:items-end">
        <div class="flex-1">
            <label class="block text-xs font-semibold text-gray-500 mb-1">Cari Catatan</label>
            <div class="relative">
                <i class="ph ph-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400"></i>
                <input type="text" id="saran-search-input" oninput="filterSaranTable()" placeholder="<?= $isAdmin ? 'Cari nama pelapor, temuan, usulan, atau nama file...' : 'Cari isi temuan, usulan, atau nama file...' ?>" class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/40 focus:border-tosca outline-none transition-all">
            </div>
        </div>
        <div class="md:w-56">
            <label class="block text-xs font-semibold text-gray-500 mb-1">Jenis Lampiran</label>
            <select id="saran-filter-type" onchange="filterSaranTable()" class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/40 focus:border-tosca outline-none">
                <option value="all">Semua Data</option>
                <option value="has_file">Memiliki Lampiran</option>
                <option value="image">Lampiran Foto</option>
                <option value="pdf">Lampiran PDF</option>
                <option value="no_file">Tanpa Lampiran</option>
            </select>
        </div>
        <button type="button" id="saran-reset-btn" onclick="resetSaranFilter()" class="hidden px-4 py-2 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-50 transition-colors">
            Reset
        </button>
    </div>
</div>

<!-- Table Card -->
<?php if ($totalItems > 0): ?>
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="px-5 py-3.5 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2 bg-gray-50/40">
        <span class="text-sm text-gray-500">
            Menampilkan <strong id="saran-visible-count"><?= $totalItems ?></strong> dari <strong><?= $totalItems ?></strong> data saran &amp; lampiran
        </span>
        <span class="text-xs text-gray-400 hidden sm:inline-flex items-center gap-1">
            <i class="ph ph-eye text-tosca"></i> Klik thumbnail foto untuk memperbesar pratinjau
        </span>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse data-table" id="saran-table">
            <thead>
                <tr>
                    <th class="py-3 px-4 bg-gray-50/80 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100 text-center w-12">No</th>
                    <th class="py-3 px-4 bg-gray-50/80 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100 whitespace-nowrap">
                        <?= $isAdmin ? 'Pelapor &amp; Waktu' : 'Tanggal &amp; Waktu' ?>
                    </th>
                    <th class="py-3 px-4 bg-gray-50/80 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100 min-w-[220px]">Temuan Lapangan</th>
                    <th class="py-3 px-4 bg-gray-50/80 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100 min-w-[220px]">Usulan / Saran</th>
                    <th class="py-3 px-4 bg-gray-50/80 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100 min-w-[210px]">Lampiran</th>
                    <th class="py-3 px-4 bg-gray-50/80 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100 text-right whitespace-nowrap">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($items as $idx => $item): ?>
                <?php
                $hasFile   = !empty($item['file_path']);
                $fileType  = (string)($item['file_type'] ?? '');
                $isImg     = $hasFile && strpos($fileType, 'image') !== false;
                $isPdf     = $hasFile && strpos($fileType, 'pdf') !== false;
                $typeKey   = !$hasFile ? 'no_file' : ($isImg ? 'image' : ($isPdf ? 'pdf' : 'has_file'));
                $searchHay = strtolower(trim(
                    ($item['nama_lengkap'] ?? '') . ' ' .
                    ($item['temuan'] ?? '') . ' ' .
                    ($item['usulan'] ?? '') . ' ' .
                    ($item['nama_file'] ?? '')
                ));
                $pelaporNama = trim((string)($item['nama_lengkap'] ?? 'User'));
                $roleLabel   = strtoupper((string)($item['role'] ?? ''));
                ?>
                <tr class="hover:bg-gray-50/70 transition-colors align-top saran-row"
                    data-search="<?= htmlspecialchars($searchHay, ENT_QUOTES, 'UTF-8') ?>"
                    data-type="<?= $typeKey ?>">
                    <td class="py-4 px-4 text-center">
                        <span class="inline-flex items-center justify-center w-7 h-7 rounded-lg bg-gray-100 text-gray-600 text-xs font-bold">
                            <?= $idx + 1 ?>
                        </span>
                    </td>
                    <td class="py-4 px-4 whitespace-nowrap">
                        <?php if ($isAdmin): ?>
                        <div class="flex items-center gap-2.5">
                            <div class="w-9 h-9 rounded-xl bg-gradient-to-tr from-navy to-teal text-white flex items-center justify-center font-bold text-xs shadow-sm shrink-0">
                                <?= htmlspecialchars(mb_substr($pelaporNama, 0, 1)) ?>
                            </div>
                            <div>
                                <div class="font-bold text-gray-800 text-sm flex items-center gap-1.5">
                                    <span><?= htmlspecialchars($pelaporNama) ?></span>
                                    <?php if ($roleLabel !== ''): ?>
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold <?= $roleLabel === 'ADMIN' ? 'bg-navy/10 text-navy' : 'bg-tosca/10 text-tosca' ?>">
                                        <?= htmlspecialchars($roleLabel) ?>
                                    </span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-xs text-gray-400 flex items-center gap-1 mt-0.5">
                                    <i class="ph ph-calendar-blank"></i>
                                    <?= date('d M Y', strtotime($item['tanggal'])) ?>
                                    <span>&bull;</span>
                                    <?= date('H:i', strtotime($item['tanggal'])) ?>
                                </div>
                            </div>
                        </div>
                        <?php else: ?>
                        <div class="flex flex-col gap-1">
                            <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-800">
                                <i class="ph ph-calendar-blank text-tosca"></i>
                                <?= date('d M Y', strtotime($item['tanggal'])) ?>
                            </span>
                            <span class="inline-flex items-center gap-1.5 text-xs text-gray-400 font-mono">
                                <i class="ph ph-clock"></i>
                                <?= date('H:i', strtotime($item['tanggal'])) ?> WIB
                            </span>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td class="py-4 px-4 whitespace-normal max-w-sm">
                        <?php if (trim((string)($item['temuan'] ?? '')) !== ''): ?>
                        <div class="p-2.5 rounded-xl bg-amber-50/50 border border-amber-100/80 text-sm text-gray-800 leading-relaxed whitespace-pre-line">
                            <?= htmlspecialchars($item['temuan']) ?>
                        </div>
                        <?php else: ?>
                        <span class="text-xs text-gray-400 italic">- Tidak ada catatan temuan -</span>
                        <?php endif; ?>
                    </td>
                    <td class="py-4 px-4 whitespace-normal max-w-sm">
                        <?php if (trim((string)($item['usulan'] ?? '')) !== ''): ?>
                        <div class="p-2.5 rounded-xl bg-emerald-50/50 border border-emerald-100/80 text-sm text-gray-800 leading-relaxed whitespace-pre-line">
                            <?= htmlspecialchars($item['usulan']) ?>
                        </div>
                        <?php else: ?>
                        <span class="text-xs text-gray-400 italic">- Tidak ada usulan -</span>
                        <?php endif; ?>
                    </td>
                    <td class="py-4 px-4">
                        <?php if ($hasFile): ?>
                        <div class="flex items-center justify-between gap-2.5 p-2 rounded-xl bg-gray-50 border border-gray-200/70 max-w-[260px]">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <?php if ($isImg): ?>
                                <button type="button"
                                        onclick='openImagePreview(<?= htmlspecialchars(json_encode($item["file_path"]), ENT_QUOTES, "UTF-8") ?>, <?= htmlspecialchars(json_encode($item["nama_file"] ?: "Lampiran Foto"), ENT_QUOTES, "UTF-8") ?>)'
                                        class="group relative w-11 h-11 rounded-lg overflow-hidden border border-gray-200 shrink-0 focus:outline-none focus:ring-2 focus:ring-tosca"
                                        title="Perbesar Foto">
                                    <img src="<?= htmlspecialchars($item['file_path']) ?>" alt="Lampiran" class="w-full h-full object-cover">
                                    <span class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center text-white">
                                        <i class="ph ph-magnifying-glass-plus text-base"></i>
                                    </span>
                                </button>
                                <?php else: ?>
                                <div class="w-11 h-11 rounded-lg bg-red-50 text-red-500 border border-red-100 flex items-center justify-center shrink-0">
                                    <i class="ph ph-file-pdf text-2xl"></i>
                                </div>
                                <?php endif; ?>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold text-gray-800 truncate" title="<?= htmlspecialchars($item['nama_file'] ?: 'Lampiran') ?>">
                                        <?= htmlspecialchars($item['nama_file'] ?: 'Lampiran') ?>
                                    </p>
                                    <span class="inline-flex items-center gap-1 text-[10px] font-bold uppercase tracking-wide <?= $isPdf ? 'text-red-500' : 'text-tosca' ?>">
                                        <?= $isPdf ? 'PDF' : 'Foto' ?>
                                    </span>
                                </div>
                            </div>
                            <a href="<?= htmlspecialchars($item['file_path']) ?>" target="_blank" class="p-1.5 rounded-lg border border-gray-200 bg-white text-gray-600 hover:bg-gray-100 hover:text-navy transition-colors shrink-0" title="Buka di tab baru">
                                <i class="ph ph-arrow-square-out text-sm"></i>
                            </a>
                        </div>
                        <?php else: ?>
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs text-gray-400 bg-gray-50 border border-gray-100">
                            <i class="ph ph-minus-circle"></i> Tanpa lampiran
                        </span>
                        <?php endif; ?>
                    </td>
                    <td class="py-4 px-4 text-right whitespace-nowrap">
                        <div class="inline-flex items-center gap-1.5">
                            <?php if ($canSaranEdit): ?>
                            <button type="button"
                                    onclick='openEditModal(<?= htmlspecialchars(json_encode([
                                        "id" => (int)$item["id"],
                                        "temuan" => $item["temuan"] ?? "",
                                        "usulan" => $item["usulan"] ?? "",
                                        "nama_file" => $item["nama_file"] ?? "",
                                    ]), ENT_QUOTES, "UTF-8") ?>)'
                                    class="inline-flex items-center px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-blue-50 text-blue-600 hover:bg-blue-100 border border-blue-200/60 transition-colors"
                                    title="Edit">
                                <i class="ph ph-pencil-simple mr-1"></i> Edit
                            </button>
                            <?php endif; ?>
                            <?php if ($canSaranDelete): ?>
                            <form method="POST" action="" class="inline" onsubmit="return confirm('Hapus saran &amp; lampiran ini?');">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                                <button type="submit" class="inline-flex items-center px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-red-50 text-red-600 hover:bg-red-100 border border-red-200/60 transition-colors" title="Hapus">
                                    <i class="ph ph-trash"></i>
                                </button>
                            </form>
                            <?php endif; ?>
                            <?php if (!$canSaranEdit && !$canSaranDelete): ?>
                            <span class="text-xs text-gray-400 italic">Hanya lihat</span>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <tr id="saran-empty-filter" class="hidden">
                    <td colspan="6" class="py-10 px-6 text-center text-gray-400">
                        <i class="ph ph-funnel-x text-4xl block mb-2 text-gray-300"></i>
                        Tidak ada catatan yang cocok dengan pencarian atau filter.
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
<?php else: ?>
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-12 text-center">
    <div class="w-16 h-16 rounded-2xl bg-tosca/10 text-tosca flex items-center justify-center mx-auto mb-4">
        <i class="ph ph-note-pencil text-3xl"></i>
    </div>
    <h3 class="text-base font-bold text-gray-800 mb-1">Belum Ada Saran &amp; Lampiran</h3>
    <p class="text-sm text-gray-400 mb-5">Klik tombol di bawah untuk menambahkan temuan, usulan, atau dokumen pendukung.</p>
    <?php if ($canSaranCreate): ?>
    <button onclick="document.getElementById('modal-add').classList.remove('hidden')" class="btn-primary px-5 py-2.5 rounded-xl text-sm font-semibold inline-flex items-center shadow-md">
        <i class="ph ph-plus-circle text-lg mr-2"></i> Tambah Saran Pertama
    </button>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Modal Add -->
<div id="modal-add" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl transform transition-all max-h-[90vh] overflow-y-auto">
        <div class="px-6 py-4 flex justify-between items-center sticky top-0 text-white z-10" style="background: linear-gradient(135deg, #004C63, #008C99);">
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center">
                    <i class="ph ph-note-pencil text-lg"></i>
                </div>
                <div>
                    <h3 class="text-base font-bold text-white leading-tight">Tambah Saran &amp; Lampiran</h3>
                    <p class="text-xs text-white/75">Isi temuan, usulan, dan lampiran bila diperlukan</p>
                </div>
            </div>
            <button onclick="document.getElementById('modal-add').classList.add('hidden')" class="text-white/75 hover:text-white">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" class="p-6">
            <input type="hidden" name="action" value="add">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1"><i class="ph ph-magnifying-glass mr-1 text-amber-600"></i> Temuan</label>
                    <textarea name="temuan" rows="3" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/40 focus:border-tosca focus:bg-white transition-all outline-none resize-none" placeholder="Tuliskan temuan di lapangan..."></textarea>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1"><i class="ph ph-lightbulb mr-1 text-emerald-600"></i> Usulan</label>
                    <textarea name="usulan" rows="3" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/40 focus:border-tosca focus:bg-white transition-all outline-none resize-none" placeholder="Tuliskan usulan atau rekomendasi..."></textarea>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1"><i class="ph ph-tag mr-1 text-tosca"></i> Nama File Lampiran</label>
                    <input type="text" name="nama_lampiran" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/40 focus:border-tosca focus:bg-white transition-all outline-none" placeholder="Contoh: Foto Pelaksanaan Ujian">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1"><i class="ph ph-paperclip mr-1 text-tosca"></i> Upload Lampiran (Foto/PDF)</label>
                    <input type="file" name="lampiran" accept="image/*,.pdf" class="w-full px-4 py-2 border border-gray-200 rounded-xl text-sm file:mr-4 file:py-1 file:px-3 file:rounded-full file:border-0 file:text-sm file:font-medium file:bg-tosca/10 file:text-tosca hover:file:bg-tosca/20">
                    <p class="text-xs text-gray-400 mt-1"><i class="ph ph-info mr-1"></i> Format: JPG, PNG, GIF, WebP, PDF. Maksimal 10MB.</p>
                </div>
            </div>
            <div class="mt-6 flex justify-end space-x-3 pt-4 border-t border-gray-100">
                <button type="button" onclick="document.getElementById('modal-add').classList.add('hidden')" class="px-4 py-2 text-sm font-medium border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm font-semibold btn-primary rounded-xl shadow-md">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit -->
<div id="modal-edit" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl transform transition-all max-h-[90vh] overflow-y-auto">
        <div class="px-6 py-4 flex justify-between items-center text-white" style="background: linear-gradient(135deg, #004C63, #008C99);">
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center">
                    <i class="ph ph-pencil-simple text-lg"></i>
                </div>
                <div>
                    <h3 class="text-base font-bold text-white leading-tight">Edit Saran &amp; Lampiran</h3>
                    <p class="text-xs text-white/75">Perbarui isi temuan, usulan, atau ganti file lampiran</p>
                </div>
            </div>
            <button onclick="document.getElementById('modal-edit').classList.add('hidden')" class="text-white/75 hover:text-white">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" class="p-6">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="edit-id">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Temuan</label>
                    <textarea name="temuan" id="edit-temuan" rows="3" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/40 focus:border-tosca focus:bg-white transition-all outline-none resize-none"></textarea>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Usulan</label>
                    <textarea name="usulan" id="edit-usulan" rows="3" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/40 focus:border-tosca focus:bg-white transition-all outline-none resize-none"></textarea>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Nama File Lampiran</label>
                    <input type="text" name="nama_lampiran" id="edit-nama-file" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/40 focus:border-tosca focus:bg-white transition-all outline-none" placeholder="Nama lampiran">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Ganti Lampiran <span class="font-normal text-xs text-gray-400">(Opsional)</span></label>
                    <input type="file" name="lampiran" accept="image/*,.pdf" class="w-full px-4 py-2 border border-gray-200 rounded-xl text-sm file:mr-4 file:py-1 file:px-3 file:rounded-full file:border-0 file:text-sm file:font-medium file:bg-tosca/10 file:text-tosca hover:file:bg-tosca/20">
                    <p class="text-xs text-gray-400 mt-1">Kosongkan jika tetap menggunakan lampiran yang sudah ada.</p>
                </div>
            </div>
            <div class="mt-6 flex justify-end space-x-3 pt-4 border-t border-gray-100">
                <button type="button" onclick="document.getElementById('modal-edit').classList.add('hidden')" class="px-4 py-2 text-sm font-medium border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm font-semibold btn-primary rounded-xl shadow-md">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Preview Foto -->
<div id="modal-preview-img" onclick="if(event.target===this) closeImagePreview()" class="fixed inset-0 bg-black/75 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-3xl w-full overflow-hidden shadow-2xl">
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
            <h4 class="text-sm font-bold text-gray-800 truncate pr-4" id="preview-img-title">Pratinjau Lampiran</h4>
            <div class="flex items-center gap-2 shrink-0">
                <a id="preview-img-link" href="#" target="_blank" class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-tosca/10 text-tosca hover:bg-tosca/20 transition-colors">
                    <i class="ph ph-arrow-square-out mr-1"></i> Buka Penuh
                </a>
                <button type="button" onclick="closeImagePreview()" class="p-1.5 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100">
                    <i class="ph ph-x text-lg"></i>
                </button>
            </div>
        </div>
        <div class="p-4 bg-gray-50 flex items-center justify-center max-h-[75vh] overflow-auto">
            <img id="preview-img-src" src="" alt="Pratinjau Lampiran" class="max-w-full max-h-[68vh] rounded-xl object-contain shadow-sm">
        </div>
    </div>
</div>

<script>
function openEditModal(data) {
    document.getElementById('edit-id').value = data.id || '';
    document.getElementById('edit-temuan').value = data.temuan || '';
    document.getElementById('edit-usulan').value = data.usulan || '';
    document.getElementById('edit-nama-file').value = data.nama_file || '';
    document.getElementById('modal-edit').classList.remove('hidden');
}

function openImagePreview(src, title) {
    document.getElementById('preview-img-src').src = src;
    document.getElementById('preview-img-link').href = src;
    document.getElementById('preview-img-title').textContent = title || 'Pratinjau Lampiran';
    document.getElementById('modal-preview-img').classList.remove('hidden');
}

function closeImagePreview() {
    document.getElementById('modal-preview-img').classList.add('hidden');
    document.getElementById('preview-img-src').src = '';
}

function filterSaranTable() {
    const q = (document.getElementById('saran-search-input')?.value || '').trim().toLowerCase();
    const typeFilter = document.getElementById('saran-filter-type')?.value || 'all';
    const resetBtn = document.getElementById('saran-reset-btn');
    if (resetBtn) {
        resetBtn.classList.toggle('hidden', q === '' && typeFilter === 'all');
    }

    const rows = document.querySelectorAll('.saran-row');
    let visible = 0;
    rows.forEach(row => {
        const hay = row.getAttribute('data-search') || '';
        const rtype = row.getAttribute('data-type') || 'no_file';
        const matchText = q === '' || hay.includes(q);
        let matchType = true;
        if (typeFilter === 'has_file') {
            matchType = rtype !== 'no_file';
        } else if (typeFilter !== 'all') {
            matchType = rtype === typeFilter;
        }

        const show = matchText && matchType;
        row.style.display = show ? '' : 'none';
        if (show) visible++;
    });

    const countEl = document.getElementById('saran-visible-count');
    if (countEl) countEl.textContent = String(visible);
    const emptyRow = document.getElementById('saran-empty-filter');
    if (emptyRow) emptyRow.classList.toggle('hidden', visible > 0 || rows.length === 0);
}

function resetSaranFilter() {
    const searchEl = document.getElementById('saran-search-input');
    const typeEl = document.getElementById('saran-filter-type');
    if (searchEl) searchEl.value = '';
    if (typeEl) typeEl.value = 'all';
    filterSaranTable();
}
</script>
<?php endif; ?>
