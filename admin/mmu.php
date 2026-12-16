<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');

// ==========================================
// HANDLE POST ACTIONS (MMU)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $nama       = trim($_POST['nama_mmu'] ?? '');
        $ranting    = trim($_POST['ranting'] ?? '');
        $korwil     = trim($_POST['korwil'] ?? '');
        $kuota_juri = max(0, (int)($_POST['kuota_juri'] ?? 0));

        $stmt = $pdo->prepare("INSERT INTO mmu (nama_mmu, ranting, korwil, kuota_juri) VALUES (?, ?, ?, ?)");
        $stmt->execute([$nama, $ranting, $korwil, $kuota_juri]);

        $mmu_id       = $pdo->lastInsertId();
        $username     = str_replace(' ', '', $nama);
        $hash         = password_hash('123456', PASSWORD_DEFAULT);
        $nama_lengkap = trim($nama . ' ' . $ranting);

        $chk = $pdo->prepare("SELECT id FROM users WHERE username = ?");
        $chk->execute([$username]);
        if ($chk->fetch()) {
            $username .= '_' . $mmu_id;
        }

        $ins = $pdo->prepare("INSERT INTO users (username, password, role, mmu_id, nama_lengkap) VALUES (?, ?, 'mmu', ?, ?)");
        $ins->execute([$username, $hash, $mmu_id, $nama_lengkap]);

        header("Location: " . BASE_URL . "/admin/mmu.php?success=mmu_add");
        exit;
    } elseif ($action === 'edit') {
        $id         = (int)($_POST['id'] ?? 0);
        $nama       = trim($_POST['nama_mmu'] ?? '');
        $ranting    = trim($_POST['ranting'] ?? '');
        $korwil     = trim($_POST['korwil'] ?? '');
        $kuota_juri = max(0, (int)($_POST['kuota_juri'] ?? 0));

        $assignedCount = getMmuAssignedJuriCount($pdo, $id);
        if ($kuota_juri < $assignedCount) {
            header("Location: " . BASE_URL . "/admin/mmu.php?error=kuota_kurang&assigned=" . $assignedCount);
            exit;
        }

        $stmt = $pdo->prepare("UPDATE mmu SET nama_mmu = ?, ranting = ?, korwil = ?, kuota_juri = ? WHERE id = ?");
        $stmt->execute([$nama, $ranting, $korwil, $kuota_juri, $id]);

        header("Location: " . BASE_URL . "/admin/mmu.php?success=mmu_edit");
        exit;
    } elseif ($action === 'delete') {
        $id   = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM mmu WHERE id = ?");
        $stmt->execute([$id]);

        header("Location: " . BASE_URL . "/admin/mmu.php?deleted=mmu");
        exit;
    } elseif ($action === 'clear_all') {
        $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
        $pdo->exec("TRUNCATE TABLE mmu");
        $pdo->exec("SET FOREIGN_KEY_CHECKS=1");

        header("Location: " . BASE_URL . "/admin/mmu.php?deleted=mmu_all");
        exit;
    } elseif ($action === 'import_csv') {
        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
            $file       = fopen($_FILES['csv_file']['tmp_name'], 'r');
            $first_line = fgets($file);
            $delimiter  = strpos($first_line, ';') !== false ? ';' : ',';
            rewind($file);
            fgetcsv($file, 0, $delimiter); // skip header
            $count = 0;

            set_time_limit(0);
            ini_set('memory_limit', '-1');

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("INSERT INTO mmu (nama_mmu, ranting, korwil, kuota_juri) VALUES (?, ?, ?, ?)");
                $chk  = $pdo->prepare("SELECT id FROM users WHERE username = ?");
                $ins  = $pdo->prepare("INSERT INTO users (username, password, role, mmu_id, nama_lengkap) VALUES (?, ?, 'mmu', ?, ?)");
                $hash = password_hash('123456', PASSWORD_DEFAULT);

                while (($row = fgetcsv($file, 0, $delimiter)) !== false) {
                    if (count($row) >= 3) {
                        $kuota_csv = isset($row[3]) ? max(0, (int)$row[3]) : 0;
                        $stmt->execute([trim($row[0]), trim($row[1]), trim($row[2]), $kuota_csv]);

                        $mmu_id       = $pdo->lastInsertId();
                        $username     = str_replace(' ', '', trim($row[0]));
                        $nama_lengkap = trim(trim($row[0]) . ' ' . trim($row[1]));

                        $chk->execute([$username]);
                        if ($chk->fetch()) {
                            $username .= '_' . $mmu_id;
                        }

                        $ins->execute([$username, $hash, $mmu_id, $nama_lengkap]);
                        $count++;
                    }
                }
                $pdo->commit();
            } catch (Exception $e) {
                $pdo->rollBack();
            }
            fclose($file);
            header("Location: " . BASE_URL . "/admin/mmu.php?success=mmu_import&count=$count");
            exit;
        }
    }
}

// ==========================================
// EXPORT CSV MMU
// ==========================================
if (isset($_GET['export']) && $_GET['export'] === 'mmu') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=data_mmu_' . date('Ymd') . '.csv');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($output, ['Nama MMU', 'Ranting', 'Korwil', 'Kuota Juri']);
    $rows = $pdo->query("SELECT nama_mmu, ranting, korwil, kuota_juri FROM mmu ORDER BY nama_mmu ASC")->fetchAll();
    foreach ($rows as $row) {
        fputcsv($output, [$row['nama_mmu'], $row['ranting'], $row['korwil'], (int)$row['kuota_juri']]);
    }
    fclose($output);
    exit;
}

// ==========================================
// PENCARIAN & PAGINASI MMU
// ==========================================
$search_mmu   = trim($_GET['search_mmu'] ?? '');
$korwil_filter = trim($_GET['korwil'] ?? '');
$page_mmu     = isset($_GET['page_mmu']) ? max(1, (int)$_GET['page_mmu']) : 1;
$per_page_mmu = 20;
$offset_mmu   = ($page_mmu - 1) * $per_page_mmu;

$where_clauses = [];
$params_mmu    = [];
if ($search_mmu !== '') {
    $where_clauses[] = "(nama_mmu LIKE ? OR ranting LIKE ? OR korwil LIKE ?)";
    $sm = "%$search_mmu%";
    $params_mmu[] = $sm;
    $params_mmu[] = $sm;
    $params_mmu[] = $sm;
}
if ($korwil_filter !== '') {
    $where_clauses[] = "korwil = ?";
    $params_mmu[] = $korwil_filter;
}
$where_mmu = !empty($where_clauses) ? 'WHERE ' . implode(' AND ', $where_clauses) : '';

$stmt_mmu_count = $pdo->prepare("SELECT COUNT(*) FROM mmu $where_mmu");
$stmt_mmu_count->execute($params_mmu);
$total_mmu       = (int)$stmt_mmu_count->fetchColumn();
$total_pages_mmu = (int)ceil($total_mmu / $per_page_mmu);

$stmt_mmu = $pdo->prepare("SELECT * FROM mmu $where_mmu ORDER BY nama_mmu ASC LIMIT $per_page_mmu OFFSET $offset_mmu");
$stmt_mmu->execute($params_mmu);
$mmus = $stmt_mmu->fetchAll();

$korwils = $pdo->query("SELECT DISTINCT korwil FROM mmu WHERE korwil IS NOT NULL AND korwil != '' ORDER BY korwil ASC")->fetchAll(PDO::FETCH_COLUMN);
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
    <div>
        <h2 class="text-2xl font-bold text-gray-800 flex items-center gap-2">
            <span class="w-9 h-9 rounded-xl bg-gradient-to-tr from-tosca to-green text-white flex items-center justify-center shadow-md">
                <i class="ph ph-buildings"></i>
            </span>
            Data MMU
        </h2>
        <p class="text-gray-500 mt-1">Kelola data lembaga Madrasah Miftahul Ulum (MMU) beserta ranting dan korwilnya.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <button onclick="document.getElementById('modal-import-mmu').classList.remove('hidden')" class="px-4 py-2 text-sm border border-gray-200 bg-white rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-600 font-medium">
            <i class="ph ph-upload-simple mr-1.5"></i> Import CSV
        </button>
        <a href="<?= BASE_URL ?>/admin/mmu.php?export=mmu" class="px-4 py-2 text-sm border border-tosca text-tosca bg-tosca/5 rounded-xl hover:bg-tosca/10 transition-colors flex items-center font-medium">
            <i class="ph ph-download-simple mr-1.5"></i> Export CSV
        </a>
        <form method="POST" action="" onsubmit="return confirm('PERINGATAN: Semua data MMU akan dihapus permanen beserta data murid terkait. Lanjutkan?');" class="inline">
            <input type="hidden" name="action" value="clear_all">
            <button type="submit" class="px-4 py-2 text-sm border border-red-200 bg-red-50 rounded-xl hover:bg-red-100 transition-colors flex items-center text-red-600 font-medium">
                <i class="ph ph-trash mr-1.5"></i> Kosongkan
            </button>
        </form>
        <button onclick="document.getElementById('modal-add-mmu').classList.remove('hidden')" class="btn-primary text-sm px-4 py-2 rounded-xl flex items-center font-medium shadow-md">
            <i class="ph ph-plus-circle text-lg mr-2"></i> Tambah MMU
        </button>
    </div>
</div>

<!-- Alerts -->
<?php if (isset($_GET['success'])): ?>
    <?php
    $msg = "Data berhasil disimpan.";
    if ($_GET['success'] == 'mmu_add') $msg = "Data MMU berhasil ditambahkan.";
    if ($_GET['success'] == 'mmu_edit') $msg = "Data MMU berhasil diperbarui.";
    if ($_GET['success'] == 'mmu_import') $msg = "Import berhasil! " . (int)($_GET['count'] ?? 0) . " data MMU ditambahkan.";
    ?>
    <div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm">
        <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
        <p class="text-sm text-green-700 font-medium"><?= $msg ?></p>
    </div>
<?php endif; ?>

<?php if (isset($_GET['deleted'])): ?>
    <?php
    $msg = "Data berhasil dihapus.";
    if ($_GET['deleted'] == 'mmu') $msg = "Data MMU beserta data terkait berhasil dihapus.";
    if ($_GET['deleted'] == 'mmu_all') $msg = "Semua data MMU berhasil dikosongkan.";
    ?>
    <div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm">
        <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
        <p class="text-sm text-green-700 font-medium"><?= $msg ?></p>
    </div>
<?php endif; ?>

<?php if (isset($_GET['error']) && $_GET['error'] === 'kuota_kurang'): ?>
    <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 flex items-start shadow-sm">
        <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5"></i>
        <p class="text-sm text-red-700 font-medium">Kuota juri tidak boleh kurang dari jumlah juri yang sudah ditugaskan (<?= (int)($_GET['assigned'] ?? 0) ?> juri). Kurangi penugasan juri di menu Penugasan Juri terlebih dahulu.</p>
    </div>
<?php endif; ?>

<!-- Search & Filter -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 mb-4">
    <form method="GET" action="" class="flex flex-wrap gap-3 items-end">
        <div class="flex-1 min-w-[200px]">
            <label class="block text-xs font-semibold text-gray-500 mb-1">Cari MMU</label>
            <div class="relative">
                <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                <input type="text" name="search_mmu" value="<?= htmlspecialchars($search_mmu) ?>" placeholder="Cari nama MMU, ranting, atau korwil..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
            </div>
        </div>
        <div class="min-w-[160px]">
            <label class="block text-xs font-semibold text-gray-500 mb-1">Filter Korwil</label>
            <select name="korwil" class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
                <option value="">Semua Korwil</option>
                <?php foreach ($korwils as $kw): ?>
                <option value="<?= htmlspecialchars($kw) ?>" <?= $korwil_filter === $kw ? 'selected' : '' ?>><?= htmlspecialchars($kw) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn-primary px-5 py-2 rounded-xl text-sm font-semibold">Cari</button>
        <?php if ($search_mmu !== '' || $korwil_filter !== ''): ?>
        <a href="<?= BASE_URL ?>/admin/mmu.php" class="px-4 py-2 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-50">Reset</a>
        <?php endif; ?>
    </form>
</div>

<!-- Table MMU -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
        <span class="text-sm text-gray-500">Total <strong><?= $total_mmu ?></strong> lembaga MMU</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr>
                    <th class="py-2.5 px-4 bg-gray-50 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100">Nama MMU</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100">Ranting</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100">Korwil</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100 text-center">Kuota Juri</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($mmus as $mmu): ?>
                <tr class="hover:bg-gray-50/80 transition-colors">
                    <td class="py-3 px-4">
                        <div class="flex items-center">
                            <div class="w-9 h-9 rounded-full bg-tosca/10 text-tosca flex items-center justify-center font-bold mr-3 shrink-0">
                                <?= htmlspecialchars(mb_substr($mmu['nama_mmu'], 0, 1)) ?>
                            </div>
                            <span class="font-semibold text-gray-800"><?= htmlspecialchars($mmu['nama_mmu']) ?></span>
                        </div>
                    </td>
                    <td class="py-3 px-4 text-sm text-gray-600"><?= htmlspecialchars($mmu['ranting'] ?: '-') ?></td>
                    <td class="py-3 px-4">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-tosca/10 text-tosca">
                            <?= htmlspecialchars($mmu['korwil'] ?: '-') ?>
                        </span>
                    </td>
                    <td class="py-3 px-4 text-center">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold <?= (int)$mmu['kuota_juri'] > 0 ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-500' ?>">
                            <?= (int)$mmu['kuota_juri'] ?> Juri
                        </span>
                    </td>
                    <td class="py-3 px-4 text-right whitespace-nowrap">
                        <button onclick='openModalEditMmu(<?= (int)$mmu["id"] ?>, <?= json_encode($mmu["nama_mmu"]) ?>, <?= json_encode($mmu["ranting"] ?? "") ?>, <?= json_encode($mmu["korwil"] ?? "") ?>, <?= (int)$mmu["kuota_juri"] ?>)' class="p-2 text-blue-500 bg-blue-50 hover:bg-blue-100 hover:text-blue-600 rounded-lg transition-colors mr-1" title="Edit">
                            <i class="ph ph-pencil-simple text-lg"></i>
                        </button>
                        <form method="POST" action="" class="inline-block" onsubmit="return confirm('Yakin ingin menghapus MMU ini? Seluruh data murid dan nilai terkait juga akan terhapus.');">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$mmu['id'] ?>">
                            <button type="submit" class="p-2 text-red-500 bg-red-50 hover:bg-red-100 hover:text-red-600 rounded-lg transition-colors" title="Hapus">
                                <i class="ph ph-trash text-lg"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (count($mmus) == 0): ?>
                <tr>
                    <td colspan="5" class="py-12 px-6 text-center text-gray-400">
                        <i class="ph ph-buildings text-4xl block mb-3 text-gray-300"></i>
                        Belum ada data MMU.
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
    if ($korwil_filter !== '') $params_m['korwil'] = $korwil_filter;
    renderPagination($total_pages_mmu, $page_mmu, '', $params_m, 'page_mmu');
    ?>
</div>

<!-- Modal Add MMU -->
<div id="modal-add-mmu" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800 flex items-center">
                <i class="ph ph-buildings text-tosca mr-2"></i> Tambah MMU
            </h3>
            <button onclick="document.getElementById('modal-add-mmu').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <form method="POST" action="" class="p-6">
            <input type="hidden" name="action" value="add">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama MMU</label>
                    <input type="text" name="nama_mmu" required class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none" placeholder="Contoh: MMU Miftahul Ulum">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Ranting</label>
                    <input type="text" name="ranting" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none" placeholder="Nama Ranting">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Korwil</label>
                    <input type="text" name="korwil" required list="korwil-list" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none" placeholder="Nama Korwil (misal: J-1)">
                    <datalist id="korwil-list">
                        <?php foreach ($korwils as $kw): ?>
                        <option value="<?= htmlspecialchars($kw) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kuota Juri</label>
                    <input type="number" name="kuota_juri" min="0" value="0" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none" placeholder="0">
                </div>
            </div>
            <div class="mt-8 flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-add-mmu').classList.add('hidden')" class="px-5 py-2.5 text-sm font-medium border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2.5 text-sm font-medium btn-primary rounded-xl shadow-md">Simpan MMU</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit MMU -->
<div id="modal-edit-mmu" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800 flex items-center">
                <i class="ph ph-pencil-simple text-tosca mr-2"></i> Edit Data MMU
            </h3>
            <button onclick="document.getElementById('modal-edit-mmu').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <form method="POST" action="" class="p-6">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="edit-mmu-id" value="">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama MMU</label>
                    <input type="text" name="nama_mmu" id="edit-mmu-nama" required class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Ranting</label>
                    <input type="text" name="ranting" id="edit-mmu-ranting" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Korwil</label>
                    <input type="text" name="korwil" id="edit-mmu-korwil" list="korwil-list" required class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kuota Juri</label>
                    <input type="number" name="kuota_juri" id="edit-mmu-kuota" min="0" value="0" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none">
                </div>
            </div>
            <div class="mt-8 flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-edit-mmu').classList.add('hidden')" class="px-5 py-2.5 text-sm font-medium border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2.5 text-sm font-medium btn-primary rounded-xl shadow-md">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Import MMU -->
<div id="modal-import-mmu" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800"><i class="ph ph-upload-simple text-tosca mr-2"></i> Import Data MMU</h3>
            <button onclick="document.getElementById('modal-import-mmu').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" class="p-6">
            <input type="hidden" name="action" value="import_csv">
            <div class="mb-4 text-sm text-gray-600 bg-gray-50 p-3 rounded-lg border border-gray-100">
                <p class="font-bold mb-1">Format CSV yang didukung:</p>
                <ul class="list-disc ml-5 mb-3">
                    <li>Kolom 1: Nama MMU</li>
                    <li>Kolom 2: Ranting</li>
                    <li>Kolom 3: Korwil</li>
                    <li>Kolom 4: Kuota Juri (Opsional)</li>
                </ul>
                <a href="<?= BASE_URL ?>/admin/download_template.php?type=mmu" class="text-tosca hover:underline text-sm font-medium"><i class="ph ph-download-simple mr-1"></i> Download Template CSV</a>
            </div>
            <input type="file" name="csv_file" accept=".csv" required class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-tosca/10 file:text-tosca hover:file:bg-tosca/20 transition-colors">
            <div class="mt-6 flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-import-mmu').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 btn-primary rounded-xl shadow-md">Upload & Import</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModalEditMmu(id, nama, ranting, korwil, kuota) {
    document.getElementById('edit-mmu-id').value = id;
    document.getElementById('edit-mmu-nama').value = nama;
    document.getElementById('edit-mmu-ranting').value = ranting;
    document.getElementById('edit-mmu-korwil').value = korwil;
    document.getElementById('edit-mmu-kuota').value = kuota || 0;
    document.getElementById('modal-edit-mmu').classList.remove('hidden');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
