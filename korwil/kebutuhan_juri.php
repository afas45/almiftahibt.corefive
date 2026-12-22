<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/penugasan_export.php';

requireRole('korwil');
requireRolePermission($pdo, 'korwil.menu_penugasan');
ensureKorwilSchema($pdo);
ensurePenugasanJuriSchema($pdo);

$canEditPenugasan   = hasRolePermission($pdo, 'korwil.penugasan_edit');
$canExportPenugasan = hasRolePermission($pdo, 'korwil.penugasan_export');

$korwil      = getKorwilName($pdo);
$hijriMonths = getHijriMonths();
$mode        = $_GET['mode'] ?? 'mmu';
if (!in_array($mode, ['mmu', 'juri'], true)) {
    $mode = 'mmu';
}

// Helper daftar juri yang diizinkan untuk korwil ini
function getAllowedJuriIdsForKorwil(PDO $pdo, $korwil) {
    $stmt = $pdo->prepare("
        SELECT DISTINCT u.id
        FROM users u
        WHERE u.role = 'juri'
          AND (
                u.korwil = ?
                OR u.alamat = ?
                OR u.id IN (
                    SELECT kjd.juri_id
                    FROM kebutuhan_juri_detail kjd
                    JOIN mmu m ON kjd.mmu_id = m.id
                    WHERE m.korwil = ?
                )
          )
    ");
    $stmt->execute([$korwil, $korwil, $korwil]);
    return array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));
}

// Handle POST update penugasan juri (khusus MMU & Juri di korwilnya sendiri)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($korwil === '') {
        header("Location: " . BASE_URL . "/korwil/kebutuhan_juri.php?error=korwil_missing");
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'update_kuota') {
        requireRolePermission($pdo, 'korwil.penugasan_edit', BASE_URL . '/korwil/kebutuhan_juri.php?mode=mmu');
        $id             = (int)($_POST['id'] ?? 0);
        $kuota          = max(0, (int)($_POST['kuota_juri'] ?? 0));
        $selected_juris = $_POST['juri_ids'] ?? [];
        $unique_juris   = array_values(array_unique(array_filter(array_map('intval', is_array($selected_juris) ? $selected_juris : []), function ($v) {
            return $v > 0;
        })));

        $chkMmu = $pdo->prepare("SELECT id FROM mmu WHERE id = ? AND korwil = ?");
        $chkMmu->execute([$id, $korwil]);
        if (!$chkMmu->fetch()) {
            header("Location: " . BASE_URL . "/korwil/kebutuhan_juri.php?mode=mmu&error=forbidden");
            exit;
        }

        $allowed_ids   = getAllowedJuriIdsForKorwil($pdo, $korwil);
        $allowed_juris = array_values(array_filter($unique_juris, function ($jid) use ($allowed_ids) {
            return isset($allowed_ids[$jid]);
        }));

        if (count($allowed_juris) > $kuota) {
            header("Location: " . BASE_URL . "/korwil/kebutuhan_juri.php?mode=mmu&error=kuota_exceeded&kuota=" . $kuota . "&selected=" . count($allowed_juris));
            exit;
        }

        $pdo->prepare("UPDATE mmu SET kuota_juri = ? WHERE id = ? AND korwil = ?")->execute([$kuota, $id, $korwil]);

        saveMmuSchedules(
            $pdo,
            $id,
            $_POST['hijri_day'] ?? [],
            $_POST['hijri_month'] ?? [],
            $_POST['hijri_year'] ?? [],
            $_POST['jam_ujian'] ?? []
        );

        $pdo->prepare("DELETE FROM kebutuhan_juri_detail WHERE mmu_id = ?")->execute([$id]);

        if (!empty($allowed_juris)) {
            $insert = $pdo->prepare("INSERT IGNORE INTO kebutuhan_juri_detail (mmu_id, juri_id) VALUES (?, ?)");
            foreach ($allowed_juris as $jid) {
                $insert->execute([$id, $jid]);
            }
        }

        header("Location: " . BASE_URL . "/korwil/kebutuhan_juri.php?mode=mmu&success=1");
        exit;
    } elseif ($action === 'update_juri_mmus') {
        requireRolePermission($pdo, 'korwil.penugasan_edit', BASE_URL . '/korwil/kebutuhan_juri.php?mode=juri');
        $juri_id       = (int)($_POST['juri_id'] ?? 0);
        $selected_mmus = $_POST['mmu_ids'] ?? [];
        $allowed_juris = getAllowedJuriIdsForKorwil($pdo, $korwil);

        if (!isset($allowed_juris[$juri_id])) {
            header("Location: " . BASE_URL . "/korwil/kebutuhan_juri.php?mode=juri&error=forbidden");
            exit;
        }

        // Ambil semua MMU milik korwil ini agar hanya penugasan korwil ini yang diperbarui
        $mmuKorwilStmt = $pdo->prepare("SELECT id FROM mmu WHERE korwil = ?");
        $mmuKorwilStmt->execute([$korwil]);
        $allowed_mmus = array_flip($mmuKorwilStmt->fetchAll(PDO::FETCH_COLUMN));

        $unique_mmus = array_values(array_unique(array_filter(array_map('intval', is_array($selected_mmus) ? $selected_mmus : []), function ($mid) use ($allowed_mmus) {
            return $mid > 0 && isset($allowed_mmus[$mid]);
        })));

        $quotaCheck = validateJuriMmuQuota($pdo, $juri_id, $unique_mmus);
        if (!$quotaCheck['ok']) {
            header("Location: " . BASE_URL . "/korwil/kebutuhan_juri.php?mode=juri&error=kuota_exceeded&detail=" . urlencode(implode(', ', $quotaCheck['full_mmus'])));
            exit;
        }

        $pdo->beginTransaction();
        try {
            $delStmt = $pdo->prepare("
                DELETE kjd
                FROM kebutuhan_juri_detail kjd
                JOIN mmu m ON kjd.mmu_id = m.id
                WHERE kjd.juri_id = ? AND m.korwil = ?
            ");
            $delStmt->execute([$juri_id, $korwil]);

            if (!empty($unique_mmus)) {
                $insert = $pdo->prepare("INSERT IGNORE INTO kebutuhan_juri_detail (mmu_id, juri_id) VALUES (?, ?)");
                foreach ($unique_mmus as $mIdInt) {
                    $insert->execute([$mIdInt, $juri_id]);
                }
            }
            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            header("Location: " . BASE_URL . "/korwil/kebutuhan_juri.php?mode=juri&error=kuota_exceeded");
            exit;
        }

        header("Location: " . BASE_URL . "/korwil/kebutuhan_juri.php?mode=juri&success=juri_updated");
        exit;
    }
}

$search        = trim($_GET['search'] ?? '');
$status_filter = trim($_GET['status'] ?? '');

// Export CSV / PDF khusus korwilnya sesuai mode & filter aktif (Sesuai MMU / Sesuai Juri + Tanggal & Waktu)
if (isset($_GET['export']) && $_GET['export'] === 'kebutuhan' && $korwil !== '') {
    requireRolePermission($pdo, 'korwil.penugasan_export');
    streamPenugasanCsvExport($pdo, [
        'mode'          => $mode,
        'search'        => $search,
        'status_filter' => $status_filter,
        'fixed_korwil'  => $korwil,
    ]);
}
if (isset($_GET['export']) && $_GET['export'] === 'pdf' && $korwil !== '') {
    requireRolePermission($pdo, 'korwil.penugasan_export');
    renderPenugasanPdfDocument($pdo, [
        'mode'          => $mode,
        'search'        => $search,
        'status_filter' => $status_filter,
        'fixed_korwil'  => $korwil,
        'autoprint'     => isset($_GET['autoprint']),
    ]);
}

$page     = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 10;
$offset   = ($page - 1) * $per_page;

$mmus             = [];
$juris_list       = [];
$total_data       = 0;
$total_pages      = 0;
$all_juris        = [];
$all_mmus         = [];
$assignments      = [];
$schedulesMap     = [];
$juri_mmus_map    = [];
$kpi_total_mmu    = 0;
$kpi_total_kuota  = 0;
$kpi_total_plot   = 0;
$kpi_total_jadwal = 0;

if ($korwil !== '') {
    $s = $pdo->prepare("SELECT COUNT(*) FROM mmu WHERE korwil = ?");
    $s->execute([$korwil]);
    $kpi_total_mmu = (int)$s->fetchColumn();

    $s = $pdo->prepare("SELECT COALESCE(SUM(kuota_juri), 0) FROM mmu WHERE korwil = ?");
    $s->execute([$korwil]);
    $kpi_total_kuota = (int)$s->fetchColumn();

    $s = $pdo->prepare("SELECT COUNT(*) FROM kebutuhan_juri_detail kjd JOIN mmu m ON kjd.mmu_id = m.id WHERE m.korwil = ?");
    $s->execute([$korwil]);
    $kpi_total_plot = (int)$s->fetchColumn();

    $s = $pdo->prepare("SELECT COUNT(*) FROM mmu WHERE korwil = ? AND ((tanggal_hijriyah IS NOT NULL AND tanggal_hijriyah != '') OR id IN (SELECT DISTINCT mmu_id FROM mmu_jadwal_ujian))");
    $s->execute([$korwil]);
    $kpi_total_jadwal = (int)$s->fetchColumn();

    if ($mode === 'mmu') {
        $whereData     = buildPenugasanMmuWhere($search, '', $status_filter, $korwil);
        $where         = $whereData['sql'];
        $params_filter = $whereData['params'];

        $stmt_count = $pdo->prepare("SELECT COUNT(*) FROM mmu m $where");
        $stmt_count->execute($params_filter);
        $total_data  = (int)$stmt_count->fetchColumn();
        $total_pages = (int)ceil($total_data / $per_page);

        $stmt_mmu = $pdo->prepare("
            SELECT id, nama_mmu, ranting, korwil, kuota_juri, tanggal_hijriyah, jam_ujian
            FROM mmu m
            $where
            ORDER BY nama_mmu ASC
            LIMIT $per_page OFFSET $offset
        ");
        $stmt_mmu->execute($params_filter);
        $mmus = $stmt_mmu->fetchAll();

        $juriStmt = $pdo->prepare("
            SELECT DISTINCT u.id, u.nama_lengkap, u.korwil, u.alamat
            FROM users u
            WHERE u.role = 'juri'
              AND (
                    u.korwil = ?
                    OR u.alamat = ?
                    OR u.id IN (
                        SELECT kjd.juri_id
                        FROM kebutuhan_juri_detail kjd
                        JOIN mmu m ON kjd.mmu_id = m.id
                        WHERE m.korwil = ?
                    )
              )
            ORDER BY (u.korwil = ? OR u.alamat = ?) DESC, u.nama_lengkap ASC
        ");
        $juriStmt->execute([$korwil, $korwil, $korwil, $korwil, $korwil]);
        $all_juris = $juriStmt->fetchAll();

        if (!empty($mmus)) {
            $mmu_ids      = array_column($mmus, 'id');
            $schedulesMap = getMmuSchedulesMap($pdo, $mmu_ids);
            $placeholders = implode(',', array_fill(0, count($mmu_ids), '?'));
            $assign_rows  = $pdo->prepare("
                SELECT kjd.mmu_id, kjd.juri_id, u.nama_lengkap
                FROM kebutuhan_juri_detail kjd
                JOIN users u ON kjd.juri_id = u.id
                WHERE kjd.mmu_id IN ($placeholders)
                ORDER BY u.nama_lengkap ASC
            ");
            $assign_rows->execute($mmu_ids);
            foreach ($assign_rows->fetchAll() as $ar) {
                $assignments[$ar['mmu_id']][] = ['id' => $ar['juri_id'], 'nama' => $ar['nama_lengkap']];
            }
        }
    } else {
        $whereData     = buildPenugasanJuriWhere($search, '', $status_filter, $korwil);
        $where         = $whereData['sql'];
        $params_filter = $whereData['params'];

        $stmt_count = $pdo->prepare("SELECT COUNT(DISTINCT u.id) FROM users u $where");
        $stmt_count->execute($params_filter);
        $total_data  = (int)$stmt_count->fetchColumn();
        $total_pages = (int)ceil($total_data / $per_page);

        $stmt_j = $pdo->prepare("
            SELECT DISTINCT u.*
            FROM users u
            $where
            ORDER BY (u.korwil = ? OR u.alamat = ?) DESC, u.nama_lengkap ASC
            LIMIT $per_page OFFSET $offset
        ");
        $stmt_j->execute(array_merge($params_filter, [$korwil, $korwil]));
        $juris_list = $stmt_j->fetchAll();

        $allMmuStmt = $pdo->prepare("
            SELECT m.id, m.nama_mmu, m.ranting, m.korwil, m.kuota_juri, m.tanggal_hijriyah, m.jam_ujian,
                   COUNT(DISTINCT kjd.juri_id) AS jml_terplot
            FROM mmu m
            LEFT JOIN kebutuhan_juri_detail kjd ON m.id = kjd.mmu_id
            WHERE m.korwil = ?
            GROUP BY m.id
            ORDER BY m.nama_mmu ASC
        ");
        $allMmuStmt->execute([$korwil]);
        $all_mmus     = $allMmuStmt->fetchAll();
        $schedulesMap = getMmuSchedulesMap($pdo, array_column($all_mmus, 'id'));

        if (!empty($juris_list)) {
            $jids         = array_column($juris_list, 'id');
            $placeholders = implode(',', array_fill(0, count($jids), '?'));
            $mapStmt      = $pdo->prepare("
                SELECT kjd.juri_id, m.id AS mmu_id, m.nama_mmu, m.korwil, m.tanggal_hijriyah, m.jam_ujian
                FROM kebutuhan_juri_detail kjd
                JOIN mmu m ON kjd.mmu_id = m.id
                WHERE kjd.juri_id IN ($placeholders) AND m.korwil = ?
                ORDER BY m.nama_mmu ASC
            ");
            $mapStmt->execute(array_merge($jids, [$korwil]));
            foreach ($mapStmt->fetchAll() as $mr) {
                $juri_mmus_map[$mr['juri_id']][] = $mr;
            }
        }
    }
}
$kpi_pct = $kpi_total_kuota > 0 ? min(100, round(($kpi_total_plot / $kpi_total_kuota) * 100)) : 0;
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<!-- Header Banner -->
<div class="relative overflow-hidden rounded-2xl mb-6 p-6 text-white shadow-lg" style="background-color: #1B4965;">
    <div style="position:absolute;right:-3rem;top:-3rem;width:12rem;height:12rem;border-radius:50%;background:rgba(123,228,149,0.12);pointer-events:none;"></div>
    <div style="position:absolute;right:8rem;bottom:-3.5rem;width:8rem;height:8rem;border-radius:50%;background:rgba(255,255,255,0.06);pointer-events:none;"></div>

    <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-2xl bg-white/15 backdrop-blur-sm border border-white/20 flex items-center justify-center shrink-0 shadow-inner">
                <i class="ph ph-clipboard-text text-2xl text-white"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">Penugasan Juri</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-white/15 border border-white/20 text-mint">
                        <i class="ph ph-map-pin-area mr-1"></i>Korwil <?= htmlspecialchars($korwil ?: '-') ?>
                    </span>
                </div>
                <p class="text-sm text-white/80 mt-1">Atur penugasan berdasarkan <strong>Lembaga MMU</strong> atau <strong>Nama Juri</strong> khusus wilayah Anda, lengkap dengan jadwal beberapa hari (Hijriyah).</p>
            </div>
        </div>
        <?php if ($korwil !== '' && $canExportPenugasan): ?>
        <?php
        $baseFilterParams = array_filter([
            'mode'   => $mode,
            'search' => $search,
            'status' => $status_filter,
        ], function ($v) { return $v !== ''; });
        $exportCsvQuery = http_build_query(array_merge(['export' => 'kebutuhan'], $baseFilterParams));
        $exportPdfQuery = http_build_query(array_merge(['export' => 'pdf', 'autoprint' => '1'], $baseFilterParams));
        ?>
        <div class="flex flex-wrap items-center gap-2">
            <a id="btn-export-penugasan"
               data-base-url="<?= BASE_URL ?>/korwil/kebutuhan_juri.php"
               data-mode="<?= htmlspecialchars($mode) ?>"
               href="<?= BASE_URL ?>/korwil/kebutuhan_juri.php?<?= htmlspecialchars($exportCsvQuery) ?>"
               class="px-4 py-2 text-sm rounded-xl bg-white text-navy hover:bg-mint transition-all flex items-center font-semibold shadow-sm">
                <i class="ph ph-download-simple mr-1.5"></i> Export CSV (<?= $mode === 'mmu' ? 'Sesuai MMU' : 'Sesuai Juri' ?>)
            </a>
            <a id="btn-export-pdf-penugasan"
               target="_blank"
               data-base-url="<?= BASE_URL ?>/korwil/kebutuhan_juri.php"
               data-mode="<?= htmlspecialchars($mode) ?>"
               href="<?= BASE_URL ?>/korwil/kebutuhan_juri.php?<?= htmlspecialchars($exportPdfQuery) ?>"
               class="px-4 py-2 text-sm rounded-xl bg-[#0BB398] hover:bg-[#099e86] text-white transition-all flex items-center font-semibold shadow-sm">
                <i class="ph ph-file-pdf mr-1.5"></i> Export PDF (<?= $mode === 'mmu' ? 'Sesuai MMU' : 'Sesuai Juri' ?>)
            </a>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if (isset($_GET['success'])): ?>
<div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700 font-medium">
        <?= $_GET['success'] === 'juri_updated' ? 'Penugasan MMU untuk Juri berhasil diperbarui.' : 'Jadwal, kuota, dan penugasan juri berhasil diperbarui.' ?>
    </p>
</div>
<?php endif; ?>

<?php if (isset($_GET['error'])): ?>
<div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 flex items-start shadow-sm">
    <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-red-700 font-medium">
        <?php if ($_GET['error'] === 'kuota_exceeded'): ?>
            <?php if (!empty($_GET['detail'])): ?>
                Penugasan gagal disimpan karena kuota juri sudah penuh pada MMU: <strong><?= htmlspecialchars($_GET['detail']) ?></strong>.
            <?php else: ?>
                Penugasan gagal disimpan! Jumlah juri yang dipilih (<?= (int)($_GET['selected'] ?? 0) ?>) melebihi kuota MMU (<?= (int)($_GET['kuota'] ?? 0) ?>).
            <?php endif; ?>
        <?php elseif ($_GET['error'] === 'forbidden'): ?>
            Akses ditolak! Data bukan bagian dari korwil Anda.
        <?php elseif ($_GET['error'] === 'no_permission'): ?>
            Akses ditolak! Admin tidak mengizinkan Anda mengubah penugasan juri.
        <?php else: ?>
            Wilayah Korwil akun Anda belum diatur oleh Admin.
        <?php endif; ?>
    </p>
</div>
<?php endif; ?>

<!-- 4 KPI Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="stat-card bg-navy animate-in delay-1">
        <div class="stat-icon navy"><i class="ph ph-buildings"></i></div>
        <div>
            <div class="stat-label">MMU Korwil</div>
            <div class="stat-value"><?= $kpi_total_mmu ?></div>
            <div class="stat-change up"><i class="ph ph-map-pin"></i> Wilayah <?= htmlspecialchars($korwil ?: '-') ?></div>
        </div>
    </div>
    <div class="stat-card bg-teal animate-in delay-2">
        <div class="stat-icon teal"><i class="ph ph-users-four"></i></div>
        <div>
            <div class="stat-label">Total Kuota Juri</div>
            <div class="stat-value"><?= $kpi_total_kuota ?></div>
            <div class="stat-change up"><i class="ph ph-gavel"></i> Diatur di Data MMU</div>
        </div>
    </div>
    <div class="stat-card bg-green animate-in delay-3">
        <div class="stat-icon green"><i class="ph ph-user-check"></i></div>
        <div>
            <div class="stat-label">Juri Terplot</div>
            <div class="stat-value"><?= $kpi_total_plot ?> <span class="text-sm font-medium text-gray-400">(<?= $kpi_pct ?>%)</span></div>
            <div class="stat-change up"><i class="ph ph-trend-up"></i> Sudah Ditugaskan</div>
        </div>
    </div>
    <div class="stat-card bg-mint animate-in delay-4">
        <div class="stat-icon mint"><i class="ph ph-calendar-check"></i></div>
        <div>
            <div class="stat-label">MMU Terjadwal</div>
            <div class="stat-value"><?= $kpi_total_jadwal ?> / <?= $kpi_total_mmu ?></div>
            <div class="stat-change up"><i class="ph ph-moon-stars"></i> Kalender Hijriyah</div>
        </div>
    </div>
</div>

<!-- 2-Mode Switcher + Filter Bar -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 mb-5 space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-gray-100">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-gray-400 block">Metode Pengaturan Penugasan</span>
        </div>
        <div class="inline-flex p-1 bg-gray-100 rounded-xl gap-1 w-full sm:w-auto">
            <a href="?mode=mmu" class="flex-1 sm:flex-initial px-4 py-2 rounded-lg text-sm font-semibold flex items-center justify-center gap-2 transition-all <?= $mode === 'mmu' ? 'bg-white text-navy shadow-sm' : 'text-gray-500 hover:text-gray-800' ?>">
                <i class="ph ph-buildings text-base <?= $mode === 'mmu' ? 'text-tosca' : '' ?>"></i>
                Sesuai MMU
            </a>
            <a href="?mode=juri" class="flex-1 sm:flex-initial px-4 py-2 rounded-lg text-sm font-semibold flex items-center justify-center gap-2 transition-all <?= $mode === 'juri' ? 'bg-white text-navy shadow-sm' : 'text-gray-500 hover:text-gray-800' ?>">
                <i class="ph ph-gavel text-base <?= $mode === 'juri' ? 'text-tosca' : '' ?>"></i>
                Sesuai Nama Juri
            </a>
        </div>
    </div>

    <form method="GET" action="" id="penugasan-filter-form" class="flex flex-wrap gap-3 items-end">
        <input type="hidden" name="mode" value="<?= htmlspecialchars($mode) ?>">
        <div class="flex-1 min-w-[220px]">
            <label class="block text-xs font-semibold text-gray-500 mb-1">
                <?= $mode === 'mmu' ? 'Cari Lembaga / Jadwal' : 'Cari Nama Juri / Username' ?>
            </label>
            <div class="relative">
                <i class="ph ph-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>"
                       placeholder="<?= $mode === 'mmu' ? 'Cari MMU, ranting, atau tanggal hijriyah di korwil ' . htmlspecialchars($korwil) . '...' : 'Cari nama juri atau username...' ?>"
                       class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/40 focus:border-tosca outline-none transition-all">
            </div>
        </div>
        <div class="min-w-[180px]">
            <label class="block text-xs font-semibold text-gray-500 mb-1">Status</label>
            <select name="status" class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/40 focus:border-tosca outline-none">
                <option value="">Semua Status</option>
                <?php if ($mode === 'mmu'): ?>
                    <option value="terjadwal" <?= $status_filter === 'terjadwal' ? 'selected' : '' ?>>Sudah Terjadwal</option>
                    <option value="belum_terjadwal" <?= $status_filter === 'belum_terjadwal' ? 'selected' : '' ?>>Belum Terjadwal</option>
                    <option value="terpenuhi" <?= $status_filter === 'terpenuhi' ? 'selected' : '' ?>>Kuota Terpenuhi</option>
                    <option value="belum_lengkap" <?= $status_filter === 'belum_lengkap' ? 'selected' : '' ?>>Kuota Belum Lengkap</option>
                <?php else: ?>
                    <option value="terplot" <?= $status_filter === 'terplot' ? 'selected' : '' ?>>Sudah Punya MMU</option>
                    <option value="belum_terplot" <?= $status_filter === 'belum_terplot' ? 'selected' : '' ?>>Belum Ditugaskan</option>
                <?php endif; ?>
            </select>
        </div>
        <button type="submit" class="btn-primary px-5 py-2 rounded-xl text-sm font-semibold shadow-sm">Filter</button>
        <?php if ($search !== '' || $status_filter !== ''): ?>
        <a href="<?= BASE_URL ?>/korwil/kebutuhan_juri.php?mode=<?= htmlspecialchars($mode) ?>" class="px-4 py-2 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-50 transition-colors">Reset</a>
        <?php endif; ?>
    </form>
</div>

<?php if ($mode === 'mmu'): ?>
<!-- ==================== MODE 1: ATUR SESUAI MMU ==================== -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between bg-gray-50/40">
        <span class="text-sm text-gray-500">Menampilkan <strong><?= count($mmus) ?></strong> dari <strong><?= $total_data ?></strong> lembaga MMU</span>
        <span class="text-xs text-gray-400 hidden sm:inline"><i class="ph ph-moon-stars mr-1 text-tosca"></i> Jadwal dapat diisi beberapa hari (Hijriyah)</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr>
                    <th class="py-3 px-4 bg-gray-50/80 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100">Lembaga MMU</th>
                    <th class="py-3 px-4 bg-gray-50/80 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100">Tanggal (Hijriyah) &amp; Jam</th>
                    <th class="py-3 px-4 bg-gray-50/80 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100 text-center">Kuota &amp; Progres</th>
                    <th class="py-3 px-4 bg-gray-50/80 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100">Juri Ditugaskan</th>
                    <th class="py-3 px-4 bg-gray-50/80 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($mmus as $m): ?>
                <?php
                $mmu_juris   = $assignments[$m['id']] ?? [];
                $jml_plot    = count($mmu_juris);
                $kuota       = (int)$m['kuota_juri'];
                $pct         = $kuota > 0 ? min(100, (int)round(($jml_plot / $kuota) * 100)) : 0;
                $is_over     = ($jml_plot > $kuota);
                $is_complete = (!$is_over && $kuota > 0 && $jml_plot === $kuota);

                $schedRows = $schedulesMap[(int)$m['id']] ?? [];
                if (empty($schedRows) && !empty($m['tanggal_hijriyah'])) {
                    $schedRows = [['hari_ke' => 1, 'tanggal_hijriyah' => $m['tanggal_hijriyah'], 'jam_ujian' => $m['jam_ujian'] ?? '']];
                }
                ?>
                <tr class="hover:bg-gray-50/70 transition-colors">
                    <td class="py-3.5 px-4">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-navy to-teal text-white flex items-center justify-center font-bold text-sm shadow-sm shrink-0">
                                <?= htmlspecialchars(mb_substr($m['nama_mmu'], 0, 1)) ?>
                            </div>
                            <div>
                                <div class="font-bold text-gray-800"><?= htmlspecialchars($m['nama_mmu']) ?></div>
                                <div class="text-xs text-gray-400 mt-0.5">Ranting: <?= htmlspecialchars($m['ranting'] ?: '-') ?></div>
                            </div>
                        </div>
                    </td>
                    <td class="py-3.5 px-4">
                        <?php if (!empty($schedRows)): ?>
                            <div class="flex flex-col gap-1.5">
                                <?php foreach ($schedRows as $sr): ?>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200/70">
                                        <i class="ph ph-moon-stars"></i>
                                        <?= count($schedRows) > 1 ? 'H' . (int)$sr['hari_ke'] . ': ' : '' ?><?= htmlspecialchars($sr['tanggal_hijriyah']) ?>
                                    </span>
                                    <?php if (!empty($sr['jam_ujian'])): ?>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[11px] font-semibold bg-blue-50 text-blue-700 border border-blue-200/70 font-mono">
                                        <i class="ph ph-clock"></i><?= htmlspecialchars($sr['jam_ujian']) ?>
                                    </span>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-xs text-gray-400 bg-gray-50 border border-gray-100">
                                <i class="ph ph-calendar-blank"></i> Belum diatur
                            </span>
                        <?php endif; ?>
                    </td>
                    <td class="py-3.5 px-4 text-center">
                        <div class="inline-flex flex-col items-center min-w-[96px]">
                            <span class="text-xs font-bold <?= $is_over ? 'text-red-600' : ($is_complete ? 'text-emerald-600' : ($kuota > 0 ? 'text-navy' : 'text-gray-400')) ?>">
                                <?= $jml_plot ?> / <?= $kuota ?> Juri
                            </span>
                            <div class="w-full h-1.5 bg-gray-100 rounded-full overflow-hidden mt-1.5">
                                <div class="h-full rounded-full transition-all <?= $is_over ? 'bg-red-500' : ($is_complete ? 'bg-emerald-500' : 'bg-teal') ?>" style="width: <?= $is_over ? 100 : $pct ?>%;"></div>
                            </div>
                        </div>
                    </td>
                    <td class="py-3.5 px-4 max-w-xs">
                        <?php if (!empty($mmu_juris)): ?>
                            <div class="flex flex-wrap gap-1.5">
                                <?php foreach ($mmu_juris as $j): ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg text-xs font-medium bg-tosca/10 text-tosca border border-tosca/20">
                                        <i class="ph ph-user-circle mr-1 text-sm"></i><?= htmlspecialchars($j['nama']) ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <span class="text-xs text-gray-400 italic">Belum ada juri dipilih</span>
                        <?php endif; ?>
                    </td>
                    <td class="py-3.5 px-4 text-right whitespace-nowrap">
                        <?php if ($canEditPenugasan): ?>
                        <button onclick='openModalEdit(<?= json_encode([
                            "id" => (int)$m["id"],
                            "nama_mmu" => $m["nama_mmu"],
                            "kuota" => $kuota,
                            "schedules" => $schedRows,
                            "juri_ids" => array_column($mmu_juris, "id"),
                        ]) ?>)' class="inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-semibold text-white shadow-sm transition-all hover:opacity-90" style="background: linear-gradient(135deg, #004C63, #008C99);">
                            <i class="ph ph-sliders mr-1.5 text-sm"></i> Atur Penugasan
                        </button>
                        <?php else: ?>
                        <span class="text-xs text-gray-400 italic">Hanya lihat</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (count($mmus) == 0): ?>
                <tr>
                    <td colspan="5" class="py-12 px-6 text-center text-gray-400">
                        <i class="ph ph-clipboard-text text-4xl block mb-2 text-gray-300"></i>
                        Belum ada data lembaga MMU di korwil ini.
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php
    require_once __DIR__ . '/../includes/pagination.php';
    $additional_params = ['mode' => 'mmu'];
    if ($search !== '') $additional_params['search'] = $search;
    if ($status_filter !== '') $additional_params['status'] = $status_filter;
    renderPagination($total_pages, $page, '', $additional_params);
    ?>
</div>

<!-- Modal Form Sesuai MMU -->
<div id="modal-form" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-2xl w-full max-w-2xl overflow-hidden shadow-2xl my-8">
        <div class="px-6 py-4 flex justify-between items-center text-white" style="background: linear-gradient(135deg, #004C63, #008C99);">
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center">
                    <i class="ph ph-buildings text-lg"></i>
                </div>
                <div>
                    <h3 class="text-base font-bold text-white leading-tight">Atur Penugasan MMU</h3>
                    <p class="text-xs text-white/75" id="display-mmu"></p>
                </div>
            </div>
            <button onclick="closeModal()" class="text-white/70 hover:text-white transition-colors">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>

        <form method="POST" action="?mode=mmu" onsubmit="return penugasanUI.validateMmuFormSubmit(event)" class="p-6 space-y-5">
            <input type="hidden" name="action" value="update_kuota">
            <input type="hidden" name="id" id="form-id" value="">

            <!-- Multi-Day Hijri Schedule -->
            <div class="p-4 rounded-2xl bg-gray-50 border border-gray-100 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-tosca">
                        <i class="ph ph-moon-stars text-base"></i> Jadwal Ujian (Bisa Beberapa Hari)
                    </div>
                    <button type="button" onclick="penugasanUI.addScheduleRow('schedule-rows-container')" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-tosca/10 text-tosca hover:bg-tosca/20 transition-colors flex items-center gap-1">
                        <i class="ph ph-plus-circle"></i> Tambah Hari Ujian
                    </button>
                </div>
                <div id="schedule-rows-container" class="space-y-2.5 max-h-64 overflow-y-auto pr-1"></div>
            </div>

            <!-- Kuota & Checklist Juri -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-end">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Jumlah Kuota Juri</label>
                    <div class="flex items-center">
                        <button type="button" onclick="changeVal(-1)" class="w-10 h-10 rounded-l-xl bg-gray-100 border border-gray-200 flex items-center justify-center text-gray-600 hover:bg-gray-200 font-bold">-</button>
                        <input type="number" name="kuota_juri" id="form-kuota" required min="0" oninput="updateSelectedCounter()" class="w-full h-10 px-4 py-2 border-y border-gray-200 focus:ring-0 focus:outline-none text-center font-bold text-lg">
                        <button type="button" onclick="changeVal(1)" class="w-10 h-10 rounded-r-xl bg-gray-100 border border-gray-200 flex items-center justify-center text-gray-600 hover:bg-gray-200 font-bold">+</button>
                    </div>
                </div>
                <div class="flex flex-col items-start sm:items-end">
                    <span id="selected-counter-badge" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold bg-tosca/10 text-tosca border border-tosca/20">
                        <i class="ph ph-users"></i> Terpilih: 0 / 0
                    </span>
                    <p id="quota-warning-msg" class="hidden text-xs text-red-600 font-medium mt-1 sm:text-right"></p>
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Pilih Nama Juri (Korwil <?= htmlspecialchars($korwil) ?>)</label>
                <div class="relative mb-2">
                    <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                    <input type="text" id="search-juri-input" oninput="filterJuriList()" placeholder="Cari nama juri..." class="w-full pl-9 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/40 focus:border-tosca outline-none">
                </div>
                <div class="max-h-52 overflow-y-auto border border-gray-200 rounded-xl p-2.5 space-y-1.5 bg-gray-50/40" id="juri-checklist">
                    <?php foreach ($all_juris as $j): ?>
                    <?php $is_lokal = (($j['korwil'] ?? '') === $korwil || ($j['alamat'] ?? '') === $korwil); ?>
                    <label class="flex items-center justify-between p-2 bg-white hover:bg-tosca/5 border border-gray-100 rounded-xl cursor-pointer transition-colors juri-item" data-nama="<?= strtolower(htmlspecialchars($j['nama_lengkap'])) ?>">
                        <span class="flex items-center">
                            <input type="checkbox" name="juri_ids[]" value="<?= (int)$j['id'] ?>" onchange="penugasanUI.handleJuriCheckboxChange(this)" class="w-4 h-4 text-tosca border-gray-300 rounded focus:ring-tosca juri-checkbox" data-juri-id="<?= (int)$j['id'] ?>">
                            <span class="ml-3 text-sm font-medium text-gray-700"><?= htmlspecialchars($j['nama_lengkap']) ?></span>
                        </span>
                        <span class="text-[11px] px-2 py-0.5 rounded-full <?= $is_lokal ? 'bg-emerald-100 text-emerald-700 font-semibold' : 'bg-gray-100 text-gray-500' ?>">
                            <?= htmlspecialchars(($j['korwil'] ?? '') !== '' ? $j['korwil'] : ($j['alamat'] ?: '-')) ?>
                        </span>
                    </label>
                    <?php endforeach; ?>
                    <?php if (count($all_juris) == 0): ?>
                        <p class="text-sm text-gray-400 text-center py-3">Belum ada data juri di korwil ini.</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="flex justify-end space-x-3 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeModal()" class="px-5 py-2.5 text-sm font-medium border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2.5 text-sm font-semibold btn-primary rounded-xl shadow-md">Simpan Penugasan</button>
            </div>
        </form>
    </div>
</div>

<?php else: ?>
<!-- ==================== MODE 2: ATUR SESUAI NAMA JURI ==================== -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between bg-gray-50/40">
        <span class="text-sm text-gray-500">Menampilkan <strong><?= count($juris_list) ?></strong> dari <strong><?= $total_data ?></strong> juri di korwil</span>
        <span class="text-xs text-gray-400 hidden sm:inline"><i class="ph ph-gavel mr-1 text-tosca"></i> Pilih lembaga MMU korwil untuk setiap Juri</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr>
                    <th class="py-3 px-4 bg-gray-50/80 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100">Nama Juri</th>
                    <th class="py-3 px-4 bg-gray-50/80 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100">Korwil / Alamat</th>
                    <th class="py-3 px-4 bg-gray-50/80 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100 text-center">Jumlah MMU</th>
                    <th class="py-3 px-4 bg-gray-50/80 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100">MMU &amp; Jadwal Ditugaskan</th>
                    <th class="py-3 px-4 bg-gray-50/80 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($juris_list as $ju): ?>
                <?php
                $j_mmus   = $juri_mmus_map[$ju['id']] ?? [];
                $kw_juri  = trim($ju['korwil'] ?? '');
                $alm_juri = formatAlamatJuri($ju['desa'] ?? '', $ju['kecamatan'] ?? '', $ju['kabupaten'] ?? '', $ju['provinsi'] ?? '', ($ju['alamat'] ?? '') !== $kw_juri ? ($ju['alamat'] ?? '') : '');
                ?>
                <tr class="hover:bg-gray-50/70 transition-colors">
                    <td class="py-3.5 px-4">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-navy to-teal text-white flex items-center justify-center font-bold text-sm shadow-sm shrink-0">
                                <?= htmlspecialchars(mb_substr($ju['nama_lengkap'], 0, 1)) ?>
                            </div>
                            <div>
                                <div class="font-bold text-gray-800"><?= htmlspecialchars($ju['nama_lengkap']) ?></div>
                                <div class="text-xs text-gray-400 font-mono">@<?= htmlspecialchars($ju['username']) ?></div>
                            </div>
                        </div>
                    </td>
                    <td class="py-3.5 px-4">
                        <?php if ($kw_juri !== ''): ?>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700 mb-1">
                            <?= htmlspecialchars($kw_juri) ?>
                        </span>
                        <?php endif; ?>
                        <div class="text-xs text-gray-500 max-w-xs"><?= htmlspecialchars($alm_juri ?: '-') ?></div>
                    </td>
                    <td class="py-3.5 px-4 text-center">
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold <?= count($j_mmus) > 0 ? 'bg-emerald-50 text-emerald-700 border border-emerald-200/70' : 'bg-gray-100 text-gray-500' ?>">
                            <?= count($j_mmus) ?> MMU
                        </span>
                    </td>
                    <td class="py-3.5 px-4 max-w-md">
                        <?php if (!empty($j_mmus)): ?>
                            <div class="flex flex-wrap gap-1.5">
                                <?php foreach ($j_mmus as $jm): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-medium bg-tosca/10 text-tosca border border-tosca/20">
                                        <i class="ph ph-buildings"></i>
                                        <strong><?= htmlspecialchars($jm['nama_mmu']) ?></strong>
                                        <?php if (!empty($jm['tanggal_hijriyah'])): ?>
                                            <span class="text-[11px] text-emerald-700">&bull; <?= htmlspecialchars($jm['tanggal_hijriyah']) ?></span>
                                        <?php endif; ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <span class="text-xs text-gray-400 italic">Belum ditugaskan ke MMU di korwil ini</span>
                        <?php endif; ?>
                    </td>
                    <td class="py-3.5 px-4 text-right whitespace-nowrap">
                        <?php if ($canEditPenugasan): ?>
                        <button onclick='openModalJuriMmu(<?= json_encode([
                            "juri_id" => (int)$ju["id"],
                            "nama_lengkap" => $ju["nama_lengkap"],
                            "korwil" => $kw_juri ?: ($ju["alamat"] ?? ""),
                            "mmu_ids" => array_map("intval", array_column($j_mmus, "mmu_id")),
                        ]) ?>)' class="inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-semibold text-white shadow-sm transition-all hover:opacity-90" style="background: linear-gradient(135deg, #004C63, #008C99);">
                            <i class="ph ph-buildings mr-1.5 text-sm"></i> Atur MMU Juri
                        </button>
                        <?php else: ?>
                        <span class="text-xs text-gray-400 italic">Hanya lihat</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (count($juris_list) == 0): ?>
                <tr>
                    <td colspan="5" class="py-12 px-6 text-center text-gray-400">
                        <i class="ph ph-gavel text-4xl block mb-2 text-gray-300"></i>
                        Tidak ada data juri di korwil ini.
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    require_once __DIR__ . '/../includes/pagination.php';
    $additional_params = ['mode' => 'juri'];
    if ($search !== '') $additional_params['search'] = $search;
    if ($status_filter !== '') $additional_params['status'] = $status_filter;
    renderPagination($total_pages, $page, '', $additional_params);
    ?>
</div>

<!-- Modal Form Sesuai Nama Juri -->
<div id="modal-juri-mmu" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-2xl w-full max-w-xl overflow-hidden shadow-2xl my-8">
        <div class="px-6 py-4 flex justify-between items-center text-white" style="background: linear-gradient(135deg, #004C63, #008C99);">
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center">
                    <i class="ph ph-gavel text-lg"></i>
                </div>
                <div>
                    <h3 class="text-base font-bold text-white leading-tight">Atur Penugasan per Juri</h3>
                    <p class="text-xs text-white/75" id="display-juri-nama"></p>
                </div>
            </div>
            <button onclick="closeModalJuriMmu()" class="text-white/70 hover:text-white transition-colors">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>

        <form method="POST" action="?mode=juri" onsubmit="return penugasanUI.validateJuriMmuFormSubmit(event)" class="p-6 space-y-4">
            <input type="hidden" name="action" value="update_juri_mmus">
            <input type="hidden" name="juri_id" id="form-juri-id-mmu" value="">

            <div class="flex items-center justify-between gap-2">
                <span class="text-sm font-semibold text-gray-700">Pilih Lembaga MMU (Korwil <?= htmlspecialchars($korwil) ?>)</span>
                <span id="mmu-selected-counter" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-tosca/10 text-tosca border border-tosca/20">
                    <i class="ph ph-buildings"></i> Terpilih: 0 MMU
                </span>
            </div>

            <div class="relative">
                <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                <input type="text" id="search-mmu-checklist-input" oninput="filterMmuChecklist()" placeholder="Cari nama MMU..." class="w-full pl-9 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/40 focus:border-tosca outline-none">
            </div>

            <div class="max-h-72 overflow-y-auto border border-gray-200 rounded-xl p-2.5 space-y-1.5 bg-gray-50/40" id="mmu-checklist">
                <?php foreach ($all_mmus as $am): ?>
                <?php
                $schedRows = $schedulesMap[(int)$am['id']] ?? [];
                $tglInfo = !empty($schedRows)
                    ? implode(', ', array_column($schedRows, 'tanggal_hijriyah'))
                    : ($am['tanggal_hijriyah'] ?? '');
                ?>
                <label class="flex items-center justify-between gap-3 p-2.5 bg-white hover:bg-tosca/5 border border-gray-100 rounded-xl cursor-pointer transition-colors mmu-check-item" data-nama="<?= strtolower(htmlspecialchars($am['nama_mmu'] . ' ' . $am['ranting'])) ?>">
                    <span class="flex items-start gap-3">
                        <input type="checkbox" name="mmu_ids[]" value="<?= (int)$am['id'] ?>" onchange="penugasanUI.handleMmuCheckboxChange(this)" class="mt-0.5 w-4 h-4 text-tosca border-gray-300 rounded focus:ring-tosca mmu-checkbox" data-mmu-id="<?= (int)$am['id'] ?>" data-kuota="<?= (int)$am['kuota_juri'] ?>" data-terplot="<?= (int)$am['jml_terplot'] ?>">
                        <span>
                            <span class="block text-sm font-semibold text-gray-800 mmu-check-name"><?= htmlspecialchars($am['nama_mmu']) ?></span>
                            <span class="block text-[11px] text-gray-400">
                                Ranting: <?= htmlspecialchars($am['ranting'] ?: '-') ?>
                                <?php if ($tglInfo !== ''): ?> &bull; <span class="text-emerald-600 font-medium"><?= htmlspecialchars($tglInfo) ?></span><?php endif; ?>
                            </span>
                        </span>
                    </span>
                    <span class="mmu-quota-badge text-[11px] px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 font-semibold shrink-0">
                        <?= (int)$am['jml_terplot'] ?> / <?= (int)$am['kuota_juri'] ?>
                    </span>
                </label>
                <?php endforeach; ?>
            </div>

            <div class="flex justify-end space-x-3 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeModalJuriMmu()" class="px-5 py-2.5 text-sm font-medium border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2.5 text-sm font-semibold btn-primary rounded-xl shadow-md">Simpan Penugasan Juri</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script src="<?= BASE_URL ?>/assets/js/penugasan_jadwal.js"></script>
<script>
const penugasanUI = new PenugasanJuriUI(<?= json_encode($hijriMonths) ?>);

function changeVal(delta) {
    let inp = document.getElementById('form-kuota');
    if (!inp) return;
    let val = parseInt(inp.value, 10) || 0;
    val += delta;
    if (val < 0) val = 0;
    inp.value = val;
    updateSelectedCounter();
}

function updateSelectedCounter() {
    penugasanUI.updateMmuQuotaCounter();
}

function openModalEdit(data) {
    document.getElementById('form-id').value = data.id;
    document.getElementById('display-mmu').innerText = data.nama_mmu;
    document.getElementById('form-kuota').value = data.kuota;
    penugasanUI.renderSchedules('schedule-rows-container', data.schedules || []);

    document.querySelectorAll('.juri-checkbox').forEach(cb => {
        cb.checked = false;
    });
    if (data.juri_ids && data.juri_ids.length > 0) {
        data.juri_ids.forEach(juriId => {
            const cb = document.querySelector('.juri-checkbox[data-juri-id="' + juriId + '"]');
            if (cb) cb.checked = true;
        });
    }
    penugasanUI.updateMmuQuotaCounter();
    document.getElementById('modal-form').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('modal-form').classList.add('hidden');
    const inp = document.getElementById('search-juri-input');
    if (inp) {
        inp.value = '';
        filterJuriList();
    }
}

function filterJuriList() {
    const q = (document.getElementById('search-juri-input')?.value || '').toLowerCase();
    document.querySelectorAll('.juri-item').forEach(item => {
        const nama = item.getAttribute('data-nama');
        item.style.display = nama.includes(q) ? '' : 'none';
    });
}

function updateMmuSelectedCounter() {
    penugasanUI.updateMmuSelectedCounter();
}

function openModalJuriMmu(data) {
    document.getElementById('form-juri-id-mmu').value = data.juri_id;
    document.getElementById('display-juri-nama').innerText = data.nama_lengkap + (data.korwil ? ' (' + data.korwil + ')' : '');
    penugasanUI.initJuriMmuCheckboxes(data.mmu_ids || []);
    document.getElementById('modal-juri-mmu').classList.remove('hidden');
}

function closeModalJuriMmu() {
    document.getElementById('modal-juri-mmu').classList.add('hidden');
    const inp = document.getElementById('search-mmu-checklist-input');
    if (inp) {
        inp.value = '';
        filterMmuChecklist();
    }
}

function filterMmuChecklist() {
    const q = (document.getElementById('search-mmu-checklist-input')?.value || '').toLowerCase();
    document.querySelectorAll('.mmu-check-item').forEach(item => {
        const nama = item.getAttribute('data-nama');
        item.style.display = nama.includes(q) ? '' : 'none';
    });
}

(function () {
    const filterForm = document.getElementById('penugasan-filter-form');
    const exportCsvBtn = document.getElementById('btn-export-penugasan');
    const exportPdfBtn = document.getElementById('btn-export-pdf-penugasan');
    if (!filterForm) return;

    function syncExportUrl() {
        const fd = new FormData(filterForm);
        const updateBtn = (btn, exportType, extraParams) => {
            if (!btn) return;
            const params = new URLSearchParams();
            params.set('export', exportType);
            params.set('mode', btn.getAttribute('data-mode') || 'mmu');
            ['search', 'status'].forEach(k => {
                const val = (fd.get(k) || '').toString().trim();
                if (val !== '') params.set(k, val);
            });
            if (extraParams) {
                Object.entries(extraParams).forEach(([k, v]) => params.set(k, v));
            }
            btn.href = btn.getAttribute('data-base-url') + '?' + params.toString();
        };
        updateBtn(exportCsvBtn, 'kebutuhan');
        updateBtn(exportPdfBtn, 'pdf', { autoprint: '1' });
    }

    filterForm.querySelectorAll('input, select').forEach(el => {
        el.addEventListener('input', syncExportUrl);
        el.addEventListener('change', syncExportUrl);
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
