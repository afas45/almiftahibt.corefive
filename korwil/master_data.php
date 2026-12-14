<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('korwil');

$korwil = getKorwilName($pdo);

// ==========================================
// DOWNLOAD TEMPLATE CSV JURI (KHUSUS KORWIL)
// ==========================================
if (isset($_GET['download_template']) && $_GET['download_template'] === 'juri') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=template_juri_korwil.csv');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($output, ['Username', 'Nama Lengkap']);
    fputcsv($output, ['juri_' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $korwil ?: 'korwil')), 'Nama Juri']);
    fclose($output);
    exit;
}

// ==========================================
// HANDLE POST ACTIONS (KHUSUS JURI DI KORWILNYA)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($korwil === '') {
        header("Location: " . BASE_URL . "/korwil/master_data.php?error=korwil_missing");
        exit;
    }

    $type = $_POST['type'] ?? '';
    if ($type === 'juri') {
        $action = $_POST['action'] ?? '';

        if ($action === 'add') {
            $username     = trim($_POST['username'] ?? '');
            $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
            $pass_raw     = trim($_POST['password'] ?? '');
            $password     = password_hash($pass_raw !== '' ? $pass_raw : '123456', PASSWORD_DEFAULT);
            // Alamat wajib diisi nama korwilnya sendiri
            $alamat       = $korwil;

            if ($username === '' || $nama_lengkap === '') {
                header("Location: " . BASE_URL . "/korwil/master_data.php?error=invalid_input");
                exit;
            }

            try {
                $stmt = $pdo->prepare("INSERT INTO users (username, password, role, nama_lengkap, alamat) VALUES (?, ?, 'juri', ?, ?)");
                $stmt->execute([$username, $password, $nama_lengkap, $alamat]);
                header("Location: " . BASE_URL . "/korwil/master_data.php?success=juri_add");
            } catch (PDOException $e) {
                header("Location: " . BASE_URL . "/korwil/master_data.php?error=juri_username_exists");
            }
            exit;
        } elseif ($action === 'edit') {
            $id           = (int)($_POST['id'] ?? 0);
            $username     = trim($_POST['username'] ?? '');
            $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
            $pass_raw     = trim($_POST['password'] ?? '');

            try {
                if ($pass_raw !== '') {
                    $password = password_hash($pass_raw, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE users SET username = ?, password = ?, nama_lengkap = ?, alamat = ? WHERE id = ? AND role = 'juri' AND alamat = ?");
                    $stmt->execute([$username, $password, $nama_lengkap, $korwil, $id, $korwil]);
                } else {
                    $stmt = $pdo->prepare("UPDATE users SET username = ?, nama_lengkap = ?, alamat = ? WHERE id = ? AND role = 'juri' AND alamat = ?");
                    $stmt->execute([$username, $nama_lengkap, $korwil, $id, $korwil]);
                }
                if ($stmt->rowCount() === 0) {
                    $chk = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'juri' AND alamat = ?");
                    $chk->execute([$id, $korwil]);
                    if (!$chk->fetch()) {
                        header("Location: " . BASE_URL . "/korwil/master_data.php?error=forbidden");
                        exit;
                    }
                }
                header("Location: " . BASE_URL . "/korwil/master_data.php?success=juri_edit");
            } catch (PDOException $e) {
                header("Location: " . BASE_URL . "/korwil/master_data.php?error=juri_username_exists");
            }
            exit;
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'juri' AND alamat = ?");
            $stmt->execute([$id, $korwil]);
            if ($stmt->rowCount() > 0) {
                header("Location: " . BASE_URL . "/korwil/master_data.php?deleted=juri");
            } else {
                header("Location: " . BASE_URL . "/korwil/master_data.php?error=forbidden");
            }
            exit;
        } elseif ($action === 'import_csv') {
            if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
                $file = fopen($_FILES['csv_file']['tmp_name'], 'r');
                $first_line = fgets($file);
                $delimiter = strpos($first_line, ';') !== false ? ';' : ',';
                rewind($file);
                $header = fgetcsv($file, 0, $delimiter);
                $count = 0;
                $hash = password_hash('123456', PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, password, role, nama_lengkap, alamat) VALUES (?, ?, 'juri', ?, ?)");
                while (($row = fgetcsv($file, 1000, $delimiter)) !== false) {
                    $uname = trim($row[0] ?? '');
                    $fname = trim($row[1] ?? '');
                    if ($uname !== '' && $fname !== '') {
                        try {
                            $stmt->execute([$uname, $hash, $fname, $korwil]);
                            $count++;
                        } catch (PDOException $e) {
                            // skip duplicate username
                        }
                    }
                }
                fclose($file);
                header("Location: " . BASE_URL . "/korwil/master_data.php?success=juri_import&count=$count");
                exit;
            }
        }
    }
}

// ==========================================
// EXPORT CSV (SCOPED TO KORWIL)
// ==========================================
if (isset($_GET['export']) && $korwil !== '') {
    if ($_GET['export'] === 'mmu') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=data_mmu_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $korwil) . '_' . date('Ymd') . '.csv');
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['Nama MMU', 'Ranting', 'Korwil', 'Kuota Juri']);
        $stmt = $pdo->prepare("SELECT nama_mmu, ranting, korwil, kuota_juri FROM mmu WHERE korwil = ? ORDER BY nama_mmu ASC");
        $stmt->execute([$korwil]);
        foreach ($stmt->fetchAll() as $row) {
            fputcsv($output, [$row['nama_mmu'], $row['ranting'], $row['korwil'], $row['kuota_juri']]);
        }
        fclose($output);
        exit;
    } elseif ($_GET['export'] === 'juri') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=data_juri_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $korwil) . '_' . date('Ymd') . '.csv');
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['Username', 'Nama Lengkap', 'Alamat / Korwil']);
        $stmt = $pdo->prepare("
            SELECT DISTINCT u.username, u.nama_lengkap, u.alamat
            FROM users u
            WHERE u.role = 'juri'
              AND (
                    u.alamat = ?
                    OR u.id IN (
                        SELECT kjd.juri_id
                        FROM kebutuhan_juri_detail kjd
                        JOIN mmu m ON kjd.mmu_id = m.id
                        WHERE m.korwil = ?
                    )
              )
            ORDER BY (u.alamat = ?) DESC, u.nama_lengkap ASC
        ");
        $stmt->execute([$korwil, $korwil, $korwil]);
        foreach ($stmt->fetchAll() as $row) {
            fputcsv($output, [$row['username'], $row['nama_lengkap'], $row['alamat']]);
        }
        fclose($output);
        exit;
    }
}

// ==========================================
// QUERY DATA MMU & JURI (SCOPED TO KORWIL)
// ==========================================
$search_mmu = trim($_GET['search_mmu'] ?? '');
$page_mmu = isset($_GET['page_mmu']) ? max(1, (int)$_GET['page_mmu']) : 1;
$per_page_mmu = 20;
$offset_mmu = ($page_mmu - 1) * $per_page_mmu;

$mmus = [];
$total_mmu = 0;
$total_pages_mmu = 0;

if ($korwil !== '') {
    $where_mmu = "WHERE m.korwil = ?";
    $params_mmu = [$korwil];
    if ($search_mmu !== '') {
        $where_mmu .= " AND (m.nama_mmu LIKE ? OR m.ranting LIKE ?)";
        $sm = "%$search_mmu%";
        $params_mmu[] = $sm;
        $params_mmu[] = $sm;
    }

    $stmt_mmu_count = $pdo->prepare("SELECT COUNT(*) FROM mmu m $where_mmu");
    $stmt_mmu_count->execute($params_mmu);
    $total_mmu = (int)$stmt_mmu_count->fetchColumn();
    $total_pages_mmu = (int)ceil($total_mmu / $per_page_mmu);

    $stmt_mmu = $pdo->prepare("
        SELECT m.*, COUNT(mr.id) AS jumlah_murid
        FROM mmu m
        LEFT JOIN murid mr ON m.id = mr.mmu_id
        $where_mmu
        GROUP BY m.id
        ORDER BY m.nama_mmu ASC
        LIMIT $per_page_mmu OFFSET $offset_mmu
    ");
    $stmt_mmu->execute($params_mmu);
    $mmus = $stmt_mmu->fetchAll();
}

$search_juri = trim($_GET['search_juri'] ?? '');
$filter_juri = $_GET['filter_juri'] ?? 'semua';
if (!in_array($filter_juri, ['semua', 'lokal'], true)) {
    $filter_juri = 'semua';
}
$page_juri = isset($_GET['page_juri']) ? max(1, (int)$_GET['page_juri']) : 1;
$per_page_juri = 20;
$offset_juri = ($page_juri - 1) * $per_page_juri;

$juris = [];
$total_juri = 0;
$total_pages_juri = 0;

if ($korwil !== '') {
    if ($filter_juri === 'lokal') {
        $where_juri = "WHERE u.role = 'juri' AND u.alamat = ?";
        $params_juri = [$korwil];
    } else {
        $where_juri = "WHERE u.role = 'juri' AND (
            u.alamat = ?
            OR u.id IN (
                SELECT kjd.juri_id
                FROM kebutuhan_juri_detail kjd
                JOIN mmu m ON kjd.mmu_id = m.id
                WHERE m.korwil = ?
            )
        )";
        $params_juri = [$korwil, $korwil];
    }

    if ($search_juri !== '') {
        $where_juri .= " AND (u.username LIKE ? OR u.nama_lengkap LIKE ? OR u.alamat LIKE ?)";
        $sj = "%$search_juri%";
        $params_juri[] = $sj;
        $params_juri[] = $sj;
        $params_juri[] = $sj;
    }

    $stmt_juri_count = $pdo->prepare("SELECT COUNT(DISTINCT u.id) FROM users u $where_juri");
    $stmt_juri_count->execute($params_juri);
    $total_juri = (int)$stmt_juri_count->fetchColumn();
    $total_pages_juri = (int)ceil($total_juri / $per_page_juri);

    $stmt_juri = $pdo->prepare("
        SELECT DISTINCT u.*
        FROM users u
        $where_juri
        ORDER BY (u.alamat = ?) DESC, u.nama_lengkap ASC
        LIMIT $per_page_juri OFFSET $offset_juri
    ");
    $stmt_juri->execute(array_merge($params_juri, [$korwil]));
    $juris = $stmt_juri->fetchAll();
}
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
        <h2 class="text-3xl font-extrabold text-gray-900 tracking-tight">Data MMU & Juri</h2>
        <p class="text-gray-500 mt-1">Data lembaga MMU dan Juri khusus wilayah Korwil <strong><?= htmlspecialchars($korwil ?: '-') ?></strong>.</p>
    </div>
    <span class="badge badge-teal w-max">
        <i class="ph ph-map-pin-area mr-1"></i> Korwil <?= htmlspecialchars($korwil ?: '-') ?>
    </span>
</div>

<!-- Alerts -->
<?php if (isset($_GET['success'])): ?>
    <?php
    $msg = "Data berhasil disimpan.";
    if ($_GET['success'] == 'juri_add') $msg = "Data Juri berhasil ditambahkan dengan alamat " . htmlspecialchars($korwil) . ".";
    if ($_GET['success'] == 'juri_edit') $msg = "Data Juri berhasil diperbarui.";
    if ($_GET['success'] == 'juri_import') $msg = "Import berhasil! " . (int)($_GET['count'] ?? 0) . " data Juri ditambahkan ke korwil " . htmlspecialchars($korwil) . ".";
    ?>
    <div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm">
        <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
        <p class="text-sm text-green-700 font-medium"><?= $msg ?></p>
    </div>
<?php endif; ?>

<?php if (isset($_GET['deleted'])): ?>
    <div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm">
        <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
        <p class="text-sm text-green-700 font-medium">Data Juri berhasil dihapus.</p>
    </div>
<?php endif; ?>

<?php if (isset($_GET['error'])): ?>
    <?php
    $err = "Terjadi kesalahan saat memproses data.";
    if ($_GET['error'] == 'juri_username_exists') $err = "Gagal! Username sudah digunakan oleh pengguna lain.";
    if ($_GET['error'] == 'forbidden') $err = "Akses ditolak! Anda hanya dapat mengubah juri yang diinput pada korwil Anda.";
    if ($_GET['error'] == 'korwil_missing') $err = "Wilayah Korwil pada akun Anda belum diatur oleh Admin.";
    if ($_GET['error'] == 'invalid_input') $err = "Username dan Nama Lengkap wajib diisi.";
    ?>
    <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 flex items-start shadow-sm">
        <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5"></i>
        <p class="text-sm text-red-600 font-medium"><?= $err ?></p>
    </div>
<?php endif; ?>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-8">
    <!-- KOLOM MMU (KHUSUS KORWIL SENDIRI) -->
    <div class="flex flex-col space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="text-xl font-bold text-gray-800 flex items-center">
                <div class="w-8 h-8 rounded-lg bg-gradient-to-tr from-tosca to-green text-white flex items-center justify-center mr-3 shadow-md">
                    <i class="ph ph-buildings"></i>
                </div>
                Data MMU (<?= $total_mmu ?>)
            </h3>
            <a href="<?= BASE_URL ?>/korwil/master_data.php?export=mmu" class="px-3 py-2 text-sm border border-tosca text-tosca rounded-xl hover:bg-tosca/5 transition-colors flex items-center shrink-0">
                <i class="ph ph-download-simple mr-1.5"></i> Export CSV
            </a>
        </div>

        <!-- Toolbar MMU -->
        <div class="flex items-center gap-2 bg-white/50 p-2 rounded-xl border border-gray-100">
            <form method="GET" action="" class="relative flex-1">
                <?php if ($search_juri !== ''): ?><input type="hidden" name="search_juri" value="<?= htmlspecialchars($search_juri) ?>"><?php endif; ?>
                <?php if ($filter_juri !== 'semua'): ?><input type="hidden" name="filter_juri" value="<?= htmlspecialchars($filter_juri) ?>"><?php endif; ?>
                <?php if ($page_juri > 1): ?><input type="hidden" name="page_juri" value="<?= $page_juri ?>"><?php endif; ?>
                <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                <input type="text" name="search_mmu" value="<?= htmlspecialchars($search_mmu) ?>" placeholder="Cari MMU atau ranting..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none transition-all">
            </form>
            <?php if ($search_mmu !== ''): ?>
            <a href="<?= BASE_URL ?>/korwil/master_data.php?<?= http_build_query(array_filter(['search_juri' => $search_juri, 'filter_juri' => $filter_juri !== 'semua' ? $filter_juri : null, 'page_juri' => $page_juri > 1 ? $page_juri : null])) ?>" class="px-3 py-2 text-sm bg-gray-100 text-gray-600 rounded-xl hover:bg-gray-200 transition-colors flex items-center shrink-0">
                <i class="ph ph-x mr-1"></i> Reset
            </a>
            <?php endif; ?>
        </div>

        <div class="bg-white/80 backdrop-blur-xl rounded-2xl shadow-[0_8px_30px_rgb(0,0,0,0.04)] border border-gray-100 flex-1 overflow-hidden">
            <div class="overflow-x-auto h-[600px] custom-scrollbar">
                <table class="w-full text-left border-collapse">
                    <thead class="sticky top-0 bg-white/90 backdrop-blur-sm z-10 shadow-sm">
                        <tr>
                            <th class="py-2.5 px-4 font-semibold text-gray-600 text-sm border-b border-gray-100">Nama MMU</th>
                            <th class="py-2.5 px-4 font-semibold text-gray-600 text-sm border-b border-gray-100">Korwil</th>
                            <th class="py-2.5 px-4 font-semibold text-gray-600 text-sm border-b border-gray-100 text-center">Murid</th>
                            <th class="py-2.5 px-4 font-semibold text-gray-600 text-sm border-b border-gray-100 text-center">Kuota Juri</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php foreach ($mmus as $mmu): ?>
                        <tr class="hover:bg-gray-50/80 transition-colors group">
                            <td class="py-2.5 px-4">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 rounded-full bg-tosca/10 text-tosca flex items-center justify-center font-bold mr-3 shrink-0">
                                        <?= htmlspecialchars(mb_substr($mmu['nama_mmu'], 0, 1)) ?>
                                    </div>
                                    <div>
                                        <div class="font-semibold text-gray-800"><?= htmlspecialchars($mmu['nama_mmu']) ?></div>
                                        <div class="text-xs text-gray-400 mt-0.5">Ranting: <?= htmlspecialchars($mmu['ranting'] ?: '-') ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-2.5 px-4 text-sm text-gray-600"><?= htmlspecialchars($mmu['korwil'] ?? '-') ?></td>
                            <td class="py-2.5 px-4 text-center text-sm font-semibold text-gray-700"><?= (int)$mmu['jumlah_murid'] ?></td>
                            <td class="py-2.5 px-4 text-center">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold <?= (int)$mmu['kuota_juri'] > 0 ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-500' ?>">
                                    <?= (int)$mmu['kuota_juri'] ?> Juri
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (count($mmus) == 0): ?>
                        <tr>
                            <td colspan="4" class="py-12 px-6 text-center text-gray-400">
                                <i class="ph ph-buildings text-4xl block mb-3 text-gray-300"></i>
                                Belum ada data MMU untuk korwil ini.
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php
            require_once __DIR__ . '/../includes/pagination.php';
            $params_m = [];
            if ($search_mmu !== '') $params_m['search_mmu'] = $search_mmu;
            if ($search_juri !== '') $params_m['search_juri'] = $search_juri;
            if ($filter_juri !== 'semua') $params_m['filter_juri'] = $filter_juri;
            if ($page_juri > 1) $params_m['page_juri'] = $page_juri;
            renderPagination($total_pages_mmu, $page_mmu, '', $params_m, 'page_mmu');
            ?>
        </div>
    </div>

    <!-- KOLOM JURI (KHUSUS KORWIL SENDIRI) -->
    <div class="flex flex-col space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="text-xl font-bold text-gray-800 flex items-center">
                <div class="w-8 h-8 rounded-lg bg-gradient-to-tr from-tosca to-green text-white flex items-center justify-center mr-3 shadow-md">
                    <i class="ph ph-gavel"></i>
                </div>
                Data Juri (<?= $total_juri ?>)
            </h3>
            <?php if ($korwil !== ''): ?>
            <button onclick="openModalAddJuri()" class="btn-primary text-sm px-4 py-2 rounded-xl flex items-center font-medium shadow-md transition-all hover-scale">
                <i class="ph ph-plus-circle text-lg mr-2"></i> Tambah Juri
            </button>
            <?php endif; ?>
        </div>

        <!-- Toolbar Juri -->
        <div class="flex flex-col gap-2 bg-white/50 p-2 rounded-xl border border-gray-100">
            <div class="flex flex-wrap items-center gap-2 w-full">
                <form method="GET" action="" class="relative flex-1 min-w-[180px]">
                    <?php if ($search_mmu !== ''): ?><input type="hidden" name="search_mmu" value="<?= htmlspecialchars($search_mmu) ?>"><?php endif; ?>
                    <?php if ($page_mmu > 1): ?><input type="hidden" name="page_mmu" value="<?= $page_mmu ?>"><?php endif; ?>
                    <?php if ($filter_juri !== 'semua'): ?><input type="hidden" name="filter_juri" value="<?= htmlspecialchars($filter_juri) ?>"><?php endif; ?>
                    <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                    <input type="text" name="search_juri" value="<?= htmlspecialchars($search_juri) ?>" placeholder="Cari juri di korwil..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none transition-all">
                </form>
                <div class="flex items-center gap-1 bg-gray-100 p-1 rounded-xl text-xs font-medium shrink-0">
                    <a href="?<?= http_build_query(array_filter(['search_mmu' => $search_mmu, 'page_mmu' => $page_mmu > 1 ? $page_mmu : null, 'search_juri' => $search_juri, 'filter_juri' => 'semua'])) ?>"
                       class="px-2.5 py-1.5 rounded-lg <?= $filter_juri === 'semua' ? 'bg-white text-tosca shadow-sm font-semibold' : 'text-gray-600' ?>">
                        Semua
                    </a>
                    <a href="?<?= http_build_query(array_filter(['search_mmu' => $search_mmu, 'page_mmu' => $page_mmu > 1 ? $page_mmu : null, 'search_juri' => $search_juri, 'filter_juri' => 'lokal'])) ?>"
                       class="px-2.5 py-1.5 rounded-lg <?= $filter_juri === 'lokal' ? 'bg-white text-tosca shadow-sm font-semibold' : 'text-gray-600' ?>">
                        Input <?= htmlspecialchars($korwil ?: 'Korwil') ?>
                    </a>
                </div>
                <button type="button" onclick="document.getElementById('juri-action-buttons').classList.toggle('hidden')" class="px-3 py-2 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-700 shrink-0">
                    <i class="ph ph-sliders-horizontal md:mr-1.5"></i> <span class="hidden md:inline">Aksi</span>
                </button>
            </div>

            <div id="juri-action-buttons" class="hidden flex flex-wrap items-center gap-2 pt-2 border-t border-gray-100">
                <?php if ($search_juri !== ''): ?>
                <a href="<?= BASE_URL ?>/korwil/master_data.php?<?= http_build_query(array_filter(['search_mmu' => $search_mmu, 'page_mmu' => $page_mmu > 1 ? $page_mmu : null, 'filter_juri' => $filter_juri !== 'semua' ? $filter_juri : null])) ?>" class="px-3 py-2 text-sm bg-gray-100 text-gray-600 rounded-xl hover:bg-gray-200 transition-colors flex items-center shrink-0">
                    <i class="ph ph-x mr-1.5"></i> Reset
                </a>
                <?php endif; ?>
                <button onclick="document.getElementById('modal-import-juri').classList.remove('hidden')" class="px-3 py-2 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-600 shrink-0">
                    <i class="ph ph-upload-simple mr-1.5"></i> Import CSV
                </button>
                <a href="<?= BASE_URL ?>/korwil/master_data.php?export=juri" class="px-3 py-2 text-sm border border-tosca text-tosca rounded-xl hover:bg-tosca/5 transition-colors flex items-center shrink-0">
                    <i class="ph ph-download-simple mr-1.5"></i> Export CSV
                </a>
            </div>
        </div>

        <div class="bg-white/80 backdrop-blur-xl rounded-2xl shadow-[0_8px_30px_rgb(0,0,0,0.04)] border border-gray-100 flex-1 overflow-hidden">
            <div class="overflow-x-auto h-[600px] custom-scrollbar">
                <table class="w-full text-left border-collapse">
                    <thead class="sticky top-0 bg-white/90 backdrop-blur-sm z-10 shadow-sm">
                        <tr>
                            <th class="py-2.5 px-4 font-semibold text-gray-600 text-sm border-b border-gray-100">Juri</th>
                            <th class="py-2.5 px-4 font-semibold text-gray-600 text-sm border-b border-gray-100">Alamat / Korwil</th>
                            <th class="py-2.5 px-4 font-semibold text-gray-600 text-sm border-b border-gray-100 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php foreach ($juris as $u): ?>
                        <?php $is_korwil_juri = ($u['alamat'] === $korwil); ?>
                        <tr class="hover:bg-gray-50/80 transition-colors group">
                            <td class="py-2.5 px-4">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center font-bold mr-3 shadow-sm shrink-0">
                                        <?= htmlspecialchars(mb_substr($u['nama_lengkap'], 0, 1)) ?>
                                    </div>
                                    <div>
                                        <div class="font-semibold text-gray-800"><?= htmlspecialchars($u['nama_lengkap']) ?></div>
                                        <div class="text-xs text-gray-500 font-mono mt-0.5">@<?= htmlspecialchars($u['username']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-2.5 px-4 text-sm">
                                <?php if ($is_korwil_juri): ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">
                                        <i class="ph ph-map-pin mr-1"></i><?= htmlspecialchars($u['alamat']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600">
                                        <?= htmlspecialchars($u['alamat'] ?: '-') ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="py-2.5 px-4 text-right whitespace-nowrap">
                                <?php if ($is_korwil_juri): ?>
                                    <button onclick='openModalEditJuri(<?= (int)$u["id"] ?>, <?= json_encode($u["username"]) ?>, <?= json_encode($u["nama_lengkap"]) ?>)' class="p-2 text-blue-500 bg-blue-50 hover:bg-blue-100 hover:text-blue-600 rounded-lg transition-colors mr-1" title="Edit">
                                        <i class="ph ph-pencil-simple text-lg"></i>
                                    </button>
                                    <form method="POST" action="" class="inline-block" onsubmit="return confirm('Yakin ingin menghapus juri ini? Semua penugasannya juga akan terhapus.');">
                                        <input type="hidden" name="type" value="juri">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                        <button type="submit" class="p-2 text-red-500 bg-red-50 hover:bg-red-100 hover:text-red-600 rounded-lg transition-colors" title="Hapus">
                                            <i class="ph ph-trash text-lg"></i>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-xs text-gray-400 italic">Juri Pusat</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (count($juris) == 0): ?>
                        <tr>
                            <td colspan="3" class="py-12 px-6 text-center text-gray-400">
                                <i class="ph ph-gavel text-4xl block mb-3 text-gray-300"></i>
                                Belum ada data juri di korwil ini. Klik <strong>Tambah Juri</strong> untuk menambahkan.
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php
            $params_j = [];
            if ($search_juri !== '') $params_j['search_juri'] = $search_juri;
            if ($filter_juri !== 'semua') $params_j['filter_juri'] = $filter_juri;
            if ($search_mmu !== '') $params_j['search_mmu'] = $search_mmu;
            if ($page_mmu > 1) $params_j['page_mmu'] = $page_mmu;
            renderPagination($total_pages_juri, $page_juri, '', $params_j, 'page_juri');
            ?>
        </div>
    </div>
</div>

<!-- Modal Import Juri -->
<div id="modal-import-juri" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800"><i class="ph ph-upload-simple text-tosca mr-2"></i> Import Data Juri</h3>
            <button onclick="document.getElementById('modal-import-juri').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" class="p-6">
            <input type="hidden" name="type" value="juri">
            <input type="hidden" name="action" value="import_csv">
            <div class="mb-4 text-sm text-gray-600 bg-gray-50 p-3 rounded-lg border border-gray-100">
                <p class="font-bold mb-1">Format CSV yang didukung:</p>
                <ul class="list-disc ml-5 mb-2">
                    <li>Kolom 1: Username</li>
                    <li>Kolom 2: Nama Lengkap</li>
                </ul>
                <p class="text-xs text-gray-500 mb-2"><em>*Alamat otomatis diisi <strong><?= htmlspecialchars($korwil) ?></strong> dan password default <strong>123456</strong>.</em></p>
                <a href="<?= BASE_URL ?>/korwil/master_data.php?download_template=juri" class="text-tosca hover:underline text-sm font-medium inline-block"><i class="ph ph-download-simple mr-1"></i> Download Template CSV</a>
            </div>
            <input type="file" name="csv_file" accept=".csv" required class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-tosca/10 file:text-tosca hover:file:bg-tosca/20 transition-colors">
            <div class="mt-6 flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-import-juri').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 btn-primary rounded-xl shadow-md">Upload & Import</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Form Juri -->
<div id="modal-form-juri" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4 transition-opacity">
    <div class="bg-white rounded-2xl w-full max-w-md overflow-hidden shadow-2xl transform transition-all">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800 flex items-center" id="juri-modal-title">
                <i class="ph ph-gavel text-tosca mr-2"></i> Tambah Juri Baru
            </h3>
            <button onclick="closeModalJuri()" class="text-gray-400 hover:text-gray-700 transition-colors">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>
        <form method="POST" action="" class="p-6">
            <input type="hidden" name="type" value="juri">
            <input type="hidden" name="action" id="form-juri-action" value="add">
            <input type="hidden" name="id" id="form-juri-id" value="">

            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Username Login</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="ph ph-at text-gray-400"></i>
                        </div>
                        <input type="text" name="username" id="form-juri-username" required class="w-full pl-9 pr-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none" placeholder="juri_nama">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Lengkap Juri</label>
                    <input type="text" name="nama_lengkap" id="form-juri-nama" required class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none" placeholder="Nama Juri beserta gelar">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Alamat (Otomatis Nama Korwil)</label>
                    <input type="text" name="alamat" id="form-juri-alamat" value="<?= htmlspecialchars($korwil) ?>" readonly class="w-full px-4 py-2.5 bg-gray-100 border border-gray-200 rounded-xl text-gray-600 font-semibold cursor-not-allowed outline-none">
                    <p class="text-xs text-gray-500 mt-1 flex items-center">
                        <i class="ph ph-lock-simple mr-1"></i> Diisi otomatis sesuai nama korwil Anda.
                    </p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="ph ph-lock-key text-gray-400"></i>
                        </div>
                        <input type="password" name="password" id="form-juri-password" class="w-full pl-9 pr-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none" placeholder="Default: 123456">
                    </div>
                    <p class="text-xs text-gray-500 mt-1.5 flex items-center" id="juri-pass-help">
                        <i class="ph ph-info mr-1"></i> Kosongkan untuk menggunakan password default 123456.
                    </p>
                </div>
            </div>
            <div class="mt-8 flex justify-end space-x-3">
                <button type="button" onclick="closeModalJuri()" class="px-5 py-2.5 text-sm font-medium border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50 transition-colors">Batal</button>
                <button type="submit" class="px-5 py-2.5 text-sm font-medium btn-primary rounded-xl shadow-md">Simpan Juri</button>
            </div>
        </form>
    </div>
</div>

<script>
const KORWIL_NAME = <?= json_encode($korwil) ?>;

function openModalAddJuri() {
    document.getElementById('juri-modal-title').innerHTML = '<i class="ph ph-gavel text-tosca mr-2"></i> Tambah Juri Baru';
    document.getElementById('form-juri-action').value = 'add';
    document.getElementById('form-juri-id').value = '';
    document.getElementById('form-juri-username').value = '';
    document.getElementById('form-juri-nama').value = '';
    document.getElementById('form-juri-alamat').value = KORWIL_NAME;
    document.getElementById('form-juri-password').value = '';
    document.getElementById('juri-pass-help').innerHTML = '<i class="ph ph-info mr-1"></i> Kosongkan untuk menggunakan password default 123456.';
    document.getElementById('modal-form-juri').classList.remove('hidden');
}

function openModalEditJuri(id, username, nama) {
    document.getElementById('juri-modal-title').innerHTML = '<i class="ph ph-pencil-simple text-tosca mr-2"></i> Edit Data Juri';
    document.getElementById('form-juri-action').value = 'edit';
    document.getElementById('form-juri-id').value = id;
    document.getElementById('form-juri-username').value = username;
    document.getElementById('form-juri-nama').value = nama;
    document.getElementById('form-juri-alamat').value = KORWIL_NAME;
    document.getElementById('form-juri-password').value = '';
    document.getElementById('juri-pass-help').innerHTML = '<i class="ph ph-info mr-1"></i> Biarkan kosong jika tidak ingin mengubah sandi.';
    document.getElementById('modal-form-juri').classList.remove('hidden');
}

function closeModalJuri() {
    document.getElementById('modal-form-juri').classList.add('hidden');
}
</script>

<style>
.custom-scrollbar::-webkit-scrollbar { width: 6px; height: 6px; }
.custom-scrollbar::-webkit-scrollbar-track { background: #f8fafc; border-radius: 4px; }
.custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
.custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
