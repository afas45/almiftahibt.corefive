<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/penugasan_export.php';

requireRole('admin');
ensureKorwilSchema($pdo);
ensurePenugasanJuriSchema($pdo);

$hijriMonths = getHijriMonths();
$mode        = $_GET['mode'] ?? 'mmu';
if (!in_array($mode, ['mmu', 'juri'], true)) {
    $mode = 'mmu';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_kuota') {
        $id             = (int)($_POST['id'] ?? 0);
        $kuota          = max(0, (int)($_POST['kuota_juri'] ?? 0));
        $selected_juris = $_POST['juri_ids'] ?? [];
        $unique_juris   = array_values(array_unique(array_filter(array_map('intval', is_array($selected_juris) ? $selected_juris : []), function ($v) {
            return $v > 0;
        })));

        if (count($unique_juris) > $kuota) {
            header("Location: " . BASE_URL . "/admin/kebutuhan_juri.php?mode=mmu&error=kuota_exceeded&kuota=" . $kuota . "&selected=" . count($unique_juris));
            exit;
        }

        $pdo->prepare("UPDATE mmu SET kuota_juri = ? WHERE id = ?")->execute([$kuota, $id]);

        saveMmuSchedules(
            $pdo,
            $id,
            $_POST['hijri_day'] ?? [],
            $_POST['hijri_month'] ?? [],
            $_POST['hijri_year'] ?? [],
            $_POST['jam_ujian'] ?? []
        );

        $pdo->prepare("DELETE FROM kebutuhan_juri_detail WHERE mmu_id = ?")->execute([$id]);

        if (!empty($unique_juris)) {
            $insert = $pdo->prepare("INSERT IGNORE INTO kebutuhan_juri_detail (mmu_id, juri_id) VALUES (?, ?)");
            foreach ($unique_juris as $juri_id) {
                $insert->execute([$id, $juri_id]);
            }
        }

        header("Location: " . BASE_URL . "/admin/kebutuhan_juri.php?mode=mmu&success=1");
        exit;
    } elseif ($action === 'update_juri_mmus') {
        $juri_id       = (int)($_POST['juri_id'] ?? 0);
        $selected_mmus = $_POST['mmu_ids'] ?? [];
        $unique_mmus   = array_values(array_unique(array_filter(array_map('intval', is_array($selected_mmus) ? $selected_mmus : []), function ($v) {
            return $v > 0;
        })));

        $chkJuri = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'juri'");
        $chkJuri->execute([$juri_id]);
        if ($chkJuri->fetch()) {
            $quotaCheck = validateJuriMmuQuota($pdo, $juri_id, $unique_mmus);
            if (!$quotaCheck['ok']) {
                header("Location: " . BASE_URL . "/admin/kebutuhan_juri.php?mode=juri&error=kuota_exceeded&detail=" . urlencode(implode(', ', $quotaCheck['full_mmus'])));
                exit;
            }

            $pdo->beginTransaction();
            try {
                $pdo->prepare("DELETE FROM kebutuhan_juri_detail WHERE juri_id = ?")->execute([$juri_id]);
                if (!empty($unique_mmus)) {
                    $insert = $pdo->prepare("INSERT IGNORE INTO kebutuhan_juri_detail (mmu_id, juri_id) VALUES (?, ?)");
                    foreach ($unique_mmus as $mid) {
                        $insert->execute([$mid, $juri_id]);
                    }
                }
                $pdo->commit();
            } catch (Exception $e) {
                $pdo->rollBack();
                header("Location: " . BASE_URL . "/admin/kebutuhan_juri.php?mode=juri&error=kuota_exceeded");
                exit;
            }
        }

        header("Location: " . BASE_URL . "/admin/kebutuhan_juri.php?mode=juri&success=juri_updated");
        exit;
    } elseif ($action === 'clear_all') {
        $pdo->exec("UPDATE mmu SET kuota_juri = 0, tanggal_hijriyah = NULL, jam_ujian = NULL");
        $pdo->exec("TRUNCATE TABLE mmu_jadwal_ujian");
        $pdo->exec("TRUNCATE TABLE kebutuhan_juri_detail");
        header("Location: " . BASE_URL . "/admin/kebutuhan_juri.php?mode=" . urlencode($mode) . "&deleted=all");
        exit;
    } elseif ($action === 'import_csv') {
        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
            $file       = fopen($_FILES['csv_file']['tmp_name'], 'r');
            $first_line = fgets($file);
            $delimiter  = strpos($first_line, ';') !== false ? ';' : ',';
            rewind($file);
            fgetcsv($file, 0, $delimiter);
            $count   = 0;
            $skipped = 0;

            $mmus = $pdo->query("SELECT id, nama_mmu FROM mmu")->fetchAll();
            $mmu_map = [];
            foreach ($mmus as $m) {
                $mmu_map[strtolower(trim($m['nama_mmu']))] = $m['id'];
            }

            $juris = $pdo->query("SELECT id, username FROM users WHERE role = 'juri'")->fetchAll();
            $juri_map = [];
            foreach ($juris as $j) {
                $juri_map[strtolower(trim($j['username']))] = $j['id'];
            }

            set_time_limit(0);
            ini_set('memory_limit', '-1');

            $pdo->beginTransaction();
            try {
                $insert_mmu    = $pdo->prepare("INSERT INTO mmu (nama_mmu, ranting, korwil, kuota_juri, tanggal_hijriyah, jam_ujian) VALUES (?, '-', '-', ?, ?, ?)");
                $check_user    = $pdo->prepare("SELECT id FROM users WHERE username = ?");
                $insert_user   = $pdo->prepare("INSERT INTO users (username, password, role, mmu_id, nama_lengkap) VALUES (?, ?, 'mmu', ?, ?)");
                $update_mmu    = $pdo->prepare("UPDATE mmu SET kuota_juri = ?, tanggal_hijriyah = ?, jam_ujian = ? WHERE id = ?");
                $delete_jadwal = $pdo->prepare("DELETE FROM mmu_jadwal_ujian WHERE mmu_id = ?");
                $insert_jadwal = $pdo->prepare("INSERT INTO mmu_jadwal_ujian (mmu_id, hari_ke, tanggal_hijriyah, jam_ujian) VALUES (?, ?, ?, ?)");
                $delete_detail = $pdo->prepare("DELETE FROM kebutuhan_juri_detail WHERE mmu_id = ?");
                $insert_detail = $pdo->prepare("INSERT INTO kebutuhan_juri_detail (mmu_id, juri_id) VALUES (?, ?)");

                while (($row = fgetcsv($file, 0, $delimiter)) !== false) {
                    if (count($row) >= 2 && trim($row[0] ?? '') !== '') {
                        $mmu_name = strtolower(trim($row[0]));
                        $kuota    = (int)($row[1] ?? 0);

                        $tgl_hijri      = null;
                        $jam_ujian      = null;
                        $juri_col_start = 2;

                        if (count($row) >= 5) {
                            $tgl_raw        = trim($row[2] ?? '');
                            $jam_raw        = trim($row[3] ?? '');
                            $tgl_hijri      = $tgl_raw !== '' ? $tgl_raw : null;
                            $jam_ujian      = $jam_raw !== '' ? $jam_raw : null;
                            $juri_col_start = 4;
                        }

                        $juri_usernames = [];
                        if (isset($row[$juri_col_start]) && trim($row[$juri_col_start]) !== '') {
                            $juri_string    = implode(',', array_slice($row, $juri_col_start));
                            $juri_usernames = array_filter(array_map('trim', explode(',', $juri_string)));
                        }

                        if (!isset($mmu_map[$mmu_name])) {
                            $insert_mmu->execute([trim($row[0]), $kuota, $tgl_hijri, $jam_ujian]);
                            $mmu_id = $pdo->lastInsertId();

                            $username     = str_replace(' ', '', trim($row[0]));
                            $hash         = password_hash('123456', PASSWORD_DEFAULT);
                            $nama_lengkap = trim($row[0]);
                            $check_user->execute([$username]);
                            if ($check_user->fetch()) {
                                $username .= '_' . $mmu_id;
                            }

                            $insert_user->execute([$username, $hash, $mmu_id, $nama_lengkap]);
                            $mmu_map[$mmu_name] = $mmu_id;
                        }

                        $mmu_id = $mmu_map[$mmu_name];
                        $update_mmu->execute([$kuota, $tgl_hijri, $jam_ujian, $mmu_id]);
                        $delete_jadwal->execute([$mmu_id]);
                        if ($tgl_hijri !== null) {
                            $tglItems = array_values(array_filter(array_map('trim', preg_split('/[,;|]/', $tgl_hijri))));
                            $jamItems = $jam_ujian !== null ? array_values(array_filter(array_map('trim', preg_split('/[,;|]/', $jam_ujian)))) : [];
                            foreach ($tglItems as $idx => $tItem) {
                                $jItem = $jamItems[$idx] ?? ($jamItems[0] ?? $jam_ujian);
                                $insert_jadwal->execute([$mmu_id, $idx + 1, $tItem, $jItem]);
                            }
                        }

                        $delete_detail->execute([$mmu_id]);
                        $added_juris = [];
                        foreach ($juri_usernames as $u) {
                            $u_lower = strtolower($u);
                            if (isset($juri_map[$u_lower])) {
                                $jid = (int)$juri_map[$u_lower];
                                if (isset($added_juris[$jid])) {
                                    continue;
                                }
                                if ($kuota <= 0 || count($added_juris) >= $kuota) {
                                    $skipped++;
                                    continue;
                                }
                                $insert_detail->execute([$mmu_id, $jid]);
                                $added_juris[$jid] = true;
                            }
                        }
                        $count++;
                    }
                }
                $pdo->commit();
            } catch (Exception $e) {
                $pdo->rollBack();
            }
            fclose($file);
            header("Location: " . BASE_URL . "/admin/kebutuhan_juri.php?mode=mmu&success=import&count=$count&skipped=$skipped");
            exit;
        }
    }
}

$search        = trim($_GET['search'] ?? '');
$korwil_filter = trim($_GET['korwil'] ?? '');
$status_filter = trim($_GET['status'] ?? '');

// Export CSV / PDF sesuai mode & filter aktif (Sesuai MMU / Sesuai Juri + Tanggal & Waktu)
if (isset($_GET['export']) && $_GET['export'] === 'kebutuhan') {
    streamPenugasanCsvExport($pdo, [
        'mode'          => $mode,
        'search'        => $search,
        'korwil_filter' => $korwil_filter,
        'status_filter' => $status_filter,
    ]);
}
if (isset($_GET['export']) && $_GET['export'] === 'pdf') {
    renderPenugasanPdfDocument($pdo, [
        'mode'          => $mode,
        'search'        => $search,
        'korwil_filter' => $korwil_filter,
        'status_filter' => $status_filter,
        'autoprint'     => isset($_GET['autoprint']),
    ]);
}

// Summary KPI
$kpi_total_mmu     = (int)$pdo->query("SELECT COUNT(*) FROM mmu")->fetchColumn();
$kpi_total_kuota   = (int)$pdo->query("SELECT COALESCE(SUM(kuota_juri), 0) FROM mmu")->fetchColumn();
$kpi_total_terplot = (int)$pdo->query("SELECT COUNT(*) FROM kebutuhan_juri_detail")->fetchColumn();
$kpi_total_jadwal  = (int)$pdo->query("SELECT COUNT(*) FROM mmu WHERE (tanggal_hijriyah IS NOT NULL AND tanggal_hijriyah != '') OR id IN (SELECT DISTINCT mmu_id FROM mmu_jadwal_ujian)")->fetchColumn();
$kpi_pct           = $kpi_total_kuota > 0 ? min(100, round(($kpi_total_terplot / $kpi_total_kuota) * 100)) : 0;

$korwils = $pdo->query("SELECT DISTINCT korwil FROM mmu WHERE korwil IS NOT NULL AND korwil != '' ORDER BY korwil ASC")->fetchAll(PDO::FETCH_COLUMN);

$page     = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 10;
$offset   = ($page - 1) * $per_page;

// Data untuk Mode 1 (MMU) & Mode 2 (Juri)
$mmus         = [];
$juris_list   = [];
$total_data   = 0;
$total_pages  = 0;
$assignments  = [];
$schedulesMap = [];
$all_juris    = [];
$all_mmus     = [];
$juri_mmus_map = [];

if ($mode === 'mmu') {
    $whereData     = buildPenugasanMmuWhere($search, $korwil_filter, $status_filter);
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

    $all_juris = $pdo->query("SELECT id, nama_lengkap, korwil, alamat FROM users WHERE role = 'juri' ORDER BY nama_lengkap ASC")->fetchAll();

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
    $whereData     = buildPenugasanJuriWhere($search, $korwil_filter, $status_filter);
    $where         = $whereData['sql'];
    $params_filter = $whereData['params'];

    $stmt_count = $pdo->prepare("SELECT COUNT(*) FROM users u $where");
    $stmt_count->execute($params_filter);
    $total_data  = (int)$stmt_count->fetchColumn();
    $total_pages = (int)ceil($total_data / $per_page);

    $stmt_j = $pdo->prepare("
        SELECT u.*
        FROM users u
        $where
        ORDER BY u.nama_lengkap ASC
        LIMIT $per_page OFFSET $offset
    ");
    $stmt_j->execute($params_filter);
    $juris_list = $stmt_j->fetchAll();

    // Semua MMU beserta jumlah terplot & jadwalnya untuk modal checklist MMU
    $all_mmus = $pdo->query("
        SELECT m.id, m.nama_mmu, m.ranting, m.korwil, m.kuota_juri, m.tanggal_hijriyah, m.jam_ujian,
               COUNT(DISTINCT kjd.juri_id) AS jml_terplot
        FROM mmu m
        LEFT JOIN kebutuhan_juri_detail kjd ON m.id = kjd.mmu_id
        GROUP BY m.id
        ORDER BY m.nama_mmu ASC
    ")->fetchAll();
    $allMmuIds    = array_column($all_mmus, 'id');
    $schedulesMap = getMmuSchedulesMap($pdo, $allMmuIds);

    if (!empty($juris_list)) {
        $jids         = array_column($juris_list, 'id');
        $placeholders = implode(',', array_fill(0, count($jids), '?'));
        $mapStmt      = $pdo->prepare("
            SELECT kjd.juri_id, m.id AS mmu_id, m.nama_mmu, m.korwil, m.tanggal_hijriyah, m.jam_ujian
            FROM kebutuhan_juri_detail kjd
            JOIN mmu m ON kjd.mmu_id = m.id
            WHERE kjd.juri_id IN ($placeholders)
            ORDER BY m.nama_mmu ASC
        ");
        $mapStmt->execute($jids);
        foreach ($mapStmt->fetchAll() as $mr) {
            $juri_mmus_map[$mr['juri_id']][] = $mr;
        }
    }
}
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
                        Multi-Hari Hijriyah &amp; 2 Mode Atur
                    </span>
                </div>
                <p class="text-sm text-white/80 mt-1">Atur penugasan berdasarkan <strong>Lembaga MMU</strong> atau <strong>Nama Juri</strong> lengkap dengan jadwal beberapa hari (Hijriyah) &amp; jam.</p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button onclick="document.getElementById('modal-import').classList.remove('hidden')" class="px-3.5 py-2 text-sm rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-white transition-all flex items-center font-medium backdrop-blur-sm">
                <i class="ph ph-upload-simple mr-1.5"></i> Import CSV
            </button>
            <?php
            $baseFilterParams = array_filter([
                'mode'   => $mode,
                'search' => $search,
                'korwil' => $korwil_filter,
                'status' => $status_filter,
            ], function ($v) { return $v !== ''; });
            $exportCsvQuery = http_build_query(array_merge(['export' => 'kebutuhan'], $baseFilterParams));
            $exportPdfQuery = http_build_query(array_merge(['export' => 'pdf', 'autoprint' => '1'], $baseFilterParams));
            ?>
            <a id="btn-export-penugasan"
               data-base-url="<?= BASE_URL ?>/admin/kebutuhan_juri.php"
               data-mode="<?= htmlspecialchars($mode) ?>"
               href="<?= BASE_URL ?>/admin/kebutuhan_juri.php?<?= htmlspecialchars($exportCsvQuery) ?>"
               class="px-3.5 py-2 text-sm rounded-xl bg-white text-navy hover:bg-mint transition-all flex items-center font-semibold shadow-sm">
                <i class="ph ph-download-simple mr-1.5"></i> Export CSV (<?= $mode === 'mmu' ? 'Sesuai MMU' : 'Sesuai Juri' ?>)
            </a>
            <a id="btn-export-pdf-penugasan"
               target="_blank"
               data-base-url="<?= BASE_URL ?>/admin/kebutuhan_juri.php"
               data-mode="<?= htmlspecialchars($mode) ?>"
               href="<?= BASE_URL ?>/admin/kebutuhan_juri.php?<?= htmlspecialchars($exportPdfQuery) ?>"
               class="px-3.5 py-2 text-sm rounded-xl bg-[#0BB398] hover:bg-[#099e86] text-white transition-all flex items-center font-semibold shadow-sm">
                <i class="ph ph-file-pdf mr-1.5"></i> Export PDF (<?= $mode === 'mmu' ? 'Sesuai MMU' : 'Sesuai Juri' ?>)
            </a>
            <form method="POST" action="?mode=<?= htmlspecialchars($mode) ?>" onsubmit="return confirm('PERINGATAN: Semua kuota, jadwal, dan penugasan juri akan direset. Lanjutkan?');" class="inline">
                <input type="hidden" name="action" value="clear_all">
                <button type="submit" class="px-3.5 py-2 text-sm rounded-xl bg-red-500/20 hover:bg-red-500/35 border border-red-300/30 text-white transition-all flex items-center font-medium">
                    <i class="ph ph-trash mr-1.5"></i> Kosongkan
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Alerts -->
<?php if (isset($_GET['success'])): ?>
<div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700 font-medium">
        <?php if ($_GET['success'] == 'import'): ?>
            Import berhasil! <strong><?= (int)($_GET['count'] ?? 0) ?></strong> data penugasan MMU diperbarui.
            <?php if ((int)($_GET['skipped'] ?? 0) > 0): ?>
                <span class="text-amber-700 font-semibold">(<?= (int)$_GET['skipped'] ?> juri dilewati karena melebihi kuota MMU.)</span>
            <?php endif; ?>
        <?php elseif ($_GET['success'] == 'juri_updated'): ?>
            Penugasan MMU untuk Juri berhasil diperbarui.
        <?php else: ?>
            Jadwal, kuota, dan penugasan juri berhasil diperbarui.
        <?php endif; ?>
    </p>
</div>
<?php endif; ?>

<?php if (isset($_GET['error']) && $_GET['error'] === 'kuota_exceeded'): ?>
<div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 flex items-start shadow-sm">
    <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-red-700 font-medium">
        <?php if (!empty($_GET['detail'])): ?>
            Penugasan gagal disimpan karena kuota juri sudah penuh pada MMU: <strong><?= htmlspecialchars($_GET['detail']) ?></strong>.
        <?php else: ?>
            Penugasan gagal disimpan! Jumlah juri yang dipilih (<?= (int)($_GET['selected'] ?? 0) ?>) melebihi kuota MMU (<?= (int)($_GET['kuota'] ?? 0) ?>).
        <?php endif; ?>
    </p>
</div>
<?php endif; ?>

<?php if (isset($_GET['deleted'])): ?>
<div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700 font-medium">Semua data penugasan dan jadwal juri berhasil dikosongkan.</p>
</div>
<?php endif; ?>

<!-- 4 KPI Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="stat-card bg-navy animate-in delay-1">
        <div class="stat-icon navy"><i class="ph ph-buildings"></i></div>
        <div>
            <div class="stat-label">Total Lembaga MMU</div>
            <div class="stat-value"><?= $kpi_total_mmu ?></div>
            <div class="stat-change up"><i class="ph ph-check-circle"></i> Terdaftar</div>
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
            <div class="stat-value"><?= $kpi_total_terplot ?> <span class="text-sm font-medium text-gray-400">(<?= $kpi_pct ?>%)</span></div>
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
                       placeholder="<?= $mode === 'mmu' ? 'Cari nama MMU, ranting, korwil, atau tanggal hijriyah...' : 'Cari nama juri, username, atau korwil...' ?>"
                       class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/40 focus:border-tosca outline-none transition-all">
            </div>
        </div>
        <div class="min-w-[150px]">
            <label class="block text-xs font-semibold text-gray-500 mb-1">Korwil</label>
            <select name="korwil" class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/40 focus:border-tosca outline-none">
                <option value="">Semua Korwil</option>
                <?php foreach ($korwils as $kw): ?>
                <option value="<?= htmlspecialchars($kw) ?>" <?= $korwil_filter === $kw ? 'selected' : '' ?>><?= htmlspecialchars($kw) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="min-w-[175px]">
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
        <?php if ($search !== '' || $korwil_filter !== '' || $status_filter !== ''): ?>
        <a href="<?= BASE_URL ?>/admin/kebutuhan_juri.php?mode=<?= htmlspecialchars($mode) ?>" class="px-4 py-2 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-50 transition-colors">Reset</a>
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
                                <div class="flex items-center gap-1.5 mt-0.5 text-xs text-gray-400">
                                    <span>Ranting: <?= htmlspecialchars($m['ranting'] ?: '-') ?></span>
                                    <span>&bull;</span>
                                    <span class="px-1.5 py-0.5 rounded bg-tosca/10 text-tosca font-semibold"><?= htmlspecialchars($m['korwil'] ?: '-') ?></span>
                                </div>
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
                        <button onclick='openModalEdit(<?= json_encode([
                            "id" => (int)$m["id"],
                            "nama_mmu" => $m["nama_mmu"],
                            "kuota" => $kuota,
                            "schedules" => $schedRows,
                            "juri_ids" => array_column($mmu_juris, "id"),
                        ]) ?>)' class="inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-semibold text-white shadow-sm transition-all hover:opacity-90" style="background: linear-gradient(135deg, #004C63, #008C99);">
                            <i class="ph ph-sliders mr-1.5 text-sm"></i> Atur Penugasan
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (count($mmus) == 0): ?>
                <tr>
                    <td colspan="5" class="py-12 px-6 text-center text-gray-400">
                        <i class="ph ph-clipboard-text text-4xl block mb-2 text-gray-300"></i>
                        Tidak ada data lembaga MMU yang sesuai filter.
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
    if ($korwil_filter !== '') $additional_params['korwil'] = $korwil_filter;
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
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Pilih Juri Ditugaskan</label>
                <div class="relative mb-2">
                    <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                    <input type="text" id="search-juri-input" oninput="filterJuriList()" placeholder="Cari nama juri..." class="w-full pl-9 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/40 focus:border-tosca outline-none">
                </div>
                <div class="max-h-52 overflow-y-auto border border-gray-200 rounded-xl p-2.5 space-y-1.5 bg-gray-50/40" id="juri-checklist">
                    <?php foreach ($all_juris as $j): ?>
                    <?php $asal = trim($j['korwil'] ?? '') !== '' ? $j['korwil'] : ($j['alamat'] ?? ''); ?>
                    <label class="flex items-center justify-between p-2 bg-white hover:bg-tosca/5 border border-gray-100 rounded-xl cursor-pointer transition-colors juri-item" data-nama="<?= strtolower(htmlspecialchars($j['nama_lengkap'] . ' ' . $asal)) ?>">
                        <span class="flex items-center">
                            <input type="checkbox" name="juri_ids[]" value="<?= (int)$j['id'] ?>" onchange="penugasanUI.handleJuriCheckboxChange(this)" class="w-4 h-4 text-tosca border-gray-300 rounded focus:ring-tosca juri-checkbox" data-juri-id="<?= (int)$j['id'] ?>">
                            <span class="ml-3 text-sm font-medium text-gray-700"><?= htmlspecialchars($j['nama_lengkap']) ?></span>
                        </span>
                        <?php if ($asal !== ''): ?>
                        <span class="text-[11px] px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 font-medium">
                            <?= htmlspecialchars($asal) ?>
                        </span>
                        <?php endif; ?>
                    </label>
                    <?php endforeach; ?>
                    <?php if (count($all_juris) == 0): ?>
                        <p class="text-sm text-gray-400 text-center py-3">Belum ada data juri.</p>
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
        <span class="text-sm text-gray-500">Menampilkan <strong><?= count($juris_list) ?></strong> dari <strong><?= $total_data ?></strong> juri</span>
        <span class="text-xs text-gray-400 hidden sm:inline"><i class="ph ph-gavel mr-1 text-tosca"></i> Pilih lembaga MMU untuk setiap Juri</span>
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
                $j_mmus    = $juri_mmus_map[$ju['id']] ?? [];
                $kw_juri   = trim($ju['korwil'] ?? '');
                $alm_juri  = formatAlamatJuri($ju['desa'] ?? '', $ju['kecamatan'] ?? '', $ju['kabupaten'] ?? '', $ju['provinsi'] ?? '', ($ju['alamat'] ?? '') !== $kw_juri ? ($ju['alamat'] ?? '') : '');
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
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-tosca/10 text-tosca mb-1">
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
                            <span class="text-xs text-gray-400 italic">Belum ditugaskan ke MMU manapun</span>
                        <?php endif; ?>
                    </td>
                    <td class="py-3.5 px-4 text-right whitespace-nowrap">
                        <button onclick='openModalJuriMmu(<?= json_encode([
                            "juri_id" => (int)$ju["id"],
                            "nama_lengkap" => $ju["nama_lengkap"],
                            "korwil" => $kw_juri ?: ($ju["alamat"] ?? ""),
                            "mmu_ids" => array_map("intval", array_column($j_mmus, "mmu_id")),
                        ]) ?>)' class="inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-semibold text-white shadow-sm transition-all hover:opacity-90" style="background: linear-gradient(135deg, #004C63, #008C99);">
                            <i class="ph ph-buildings mr-1.5 text-sm"></i> Atur MMU Juri
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (count($juris_list) == 0): ?>
                <tr>
                    <td colspan="5" class="py-12 px-6 text-center text-gray-400">
                        <i class="ph ph-gavel text-4xl block mb-2 text-gray-300"></i>
                        Tidak ada data juri yang sesuai filter.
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
    if ($korwil_filter !== '') $additional_params['korwil'] = $korwil_filter;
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
                <span class="text-sm font-semibold text-gray-700">Pilih Lembaga MMU yang Ditugaskan</span>
                <span id="mmu-selected-counter" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-tosca/10 text-tosca border border-tosca/20">
                    <i class="ph ph-buildings"></i> Terpilih: 0 MMU
                </span>
            </div>

            <div class="relative">
                <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                <input type="text" id="search-mmu-checklist-input" oninput="filterMmuChecklist()" placeholder="Cari nama MMU atau korwil..." class="w-full pl-9 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/40 focus:border-tosca outline-none">
            </div>

            <div class="max-h-72 overflow-y-auto border border-gray-200 rounded-xl p-2.5 space-y-1.5 bg-gray-50/40" id="mmu-checklist">
                <?php foreach ($all_mmus as $am): ?>
                <?php
                $schedRows = $schedulesMap[(int)$am['id']] ?? [];
                $tglInfo = !empty($schedRows)
                    ? implode(', ', array_column($schedRows, 'tanggal_hijriyah'))
                    : ($am['tanggal_hijriyah'] ?? '');
                ?>
                <label class="flex items-center justify-between gap-3 p-2.5 bg-white hover:bg-tosca/5 border border-gray-100 rounded-xl cursor-pointer transition-colors mmu-check-item" data-nama="<?= strtolower(htmlspecialchars($am['nama_mmu'] . ' ' . $am['korwil'] . ' ' . $am['ranting'])) ?>">
                    <span class="flex items-start gap-3">
                        <input type="checkbox" name="mmu_ids[]" value="<?= (int)$am['id'] ?>" onchange="penugasanUI.handleMmuCheckboxChange(this)" class="mt-0.5 w-4 h-4 text-tosca border-gray-300 rounded focus:ring-tosca mmu-checkbox" data-mmu-id="<?= (int)$am['id'] ?>" data-kuota="<?= (int)$am['kuota_juri'] ?>" data-terplot="<?= (int)$am['jml_terplot'] ?>">
                        <span>
                            <span class="block text-sm font-semibold text-gray-800 mmu-check-name"><?= htmlspecialchars($am['nama_mmu']) ?></span>
                            <span class="block text-[11px] text-gray-400">
                                Korwil: <strong><?= htmlspecialchars($am['korwil'] ?: '-') ?></strong>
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

<!-- Modal Import -->
<div id="modal-import" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800"><i class="ph ph-upload-simple text-tosca mr-2"></i> Import Penugasan Juri</h3>
            <button onclick="document.getElementById('modal-import').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <form method="POST" action="?mode=<?= htmlspecialchars($mode) ?>" enctype="multipart/form-data" class="p-6">
            <input type="hidden" name="action" value="import_csv">
            <div class="mb-4 text-sm text-gray-600 bg-gray-50 p-3 rounded-lg border border-gray-100">
                <p class="font-bold mb-1">Format CSV yang didukung:</p>
                <ul class="list-disc ml-5 mb-3 text-xs space-y-0.5">
                    <li>Kolom 1: Nama MMU</li>
                    <li>Kolom 2: Kuota Juri (Angka)</li>
                    <li>Kolom 3: Tanggal Hijriyah (pisahkan koma jika lebih dari 1 hari)</li>
                    <li>Kolom 4: Jam (contoh: 08:00 - 11:00 WIB)</li>
                    <li>Kolom 5: Username Juri Ditugaskan (pisahkan dengan koma)</li>
                </ul>
                <a href="<?= BASE_URL ?>/admin/download_template.php?type=kebutuhan_juri" class="text-tosca hover:underline text-sm font-medium inline-block mt-1"><i class="ph ph-download-simple mr-1"></i> Download Template CSV</a>
            </div>
            <input type="file" name="csv_file" accept=".csv" required class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-tosca/10 file:text-tosca hover:file:bg-tosca/20 transition-colors">
            <div class="mt-6 flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-import').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 btn-primary rounded-xl shadow-md">Upload &amp; Import</button>
            </div>
        </form>
    </div>
</div>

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
            ['search', 'korwil', 'status'].forEach(k => {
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
