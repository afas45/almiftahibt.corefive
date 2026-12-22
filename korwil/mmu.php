<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('korwil');
requireRolePermission($pdo, 'korwil.menu_mmu');

$korwil = getKorwilName($pdo);
$canEditKuotaMmu = hasRolePermission($pdo, 'korwil.mmu_edit_kuota');
$canExportMmu    = hasRolePermission($pdo, 'korwil.mmu_export');

// ==========================================
// UPDATE KUOTA JURI MMU (KHUSUS KORWIL)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_kuota') {
    requireRolePermission($pdo, 'korwil.mmu_edit_kuota', BASE_URL . '/korwil/mmu.php');
    if ($korwil === '') {
        header("Location: " . BASE_URL . "/korwil/mmu.php?error=korwil_missing");
        exit;
    }
    $id    = (int)($_POST['id'] ?? 0);
    $kuota = max(0, (int)($_POST['kuota_juri'] ?? 0));

    $chk = $pdo->prepare("SELECT id FROM mmu WHERE id = ? AND korwil = ?");
    $chk->execute([$id, $korwil]);
    if (!$chk->fetch()) {
        header("Location: " . BASE_URL . "/korwil/mmu.php?error=forbidden");
        exit;
    }

    $assignedCount = getMmuAssignedJuriCount($pdo, $id);
    if ($kuota < $assignedCount) {
        header("Location: " . BASE_URL . "/korwil/mmu.php?error=kuota_kurang&assigned=" . $assignedCount);
        exit;
    }

    $stmt  = $pdo->prepare("UPDATE mmu SET kuota_juri = ? WHERE id = ? AND korwil = ?");
    $stmt->execute([$kuota, $id, $korwil]);
    header("Location: " . BASE_URL . "/korwil/mmu.php?success=kuota");
    exit;
}

// ==========================================
// EXPORT CSV MMU (KHUSUS KORWIL)
// ==========================================
if (isset($_GET['export']) && $_GET['export'] === 'mmu' && $korwil !== '') {
    requireRolePermission($pdo, 'korwil.mmu_export');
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
}

// ==========================================
// QUERY DATA MMU (KHUSUS KORWIL)
// ==========================================
$search_mmu   = trim($_GET['search_mmu'] ?? '');
$page_mmu     = isset($_GET['page_mmu']) ? max(1, (int)$_GET['page_mmu']) : 1;
$per_page_mmu = 20;
$offset_mmu   = ($page_mmu - 1) * $per_page_mmu;

$mmus            = [];
$total_mmu       = 0;
$total_pages_mmu = 0;

if ($korwil !== '') {
    $where_mmu  = "WHERE m.korwil = ?";
    $params_mmu = [$korwil];
    if ($search_mmu !== '') {
        $where_mmu .= " AND (m.nama_mmu LIKE ? OR m.ranting LIKE ?)";
        $sm = "%$search_mmu%";
        $params_mmu[] = $sm;
        $params_mmu[] = $sm;
    }

    $stmt_mmu_count = $pdo->prepare("SELECT COUNT(*) FROM mmu m $where_mmu");
    $stmt_mmu_count->execute($params_mmu);
    $total_mmu       = (int)$stmt_mmu_count->fetchColumn();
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
        <p class="text-gray-500 mt-1">Daftar lembaga MMU khusus wilayah Korwil <strong><?= htmlspecialchars($korwil ?: '-') ?></strong>.</p>
    </div>
    <div class="flex items-center gap-2">
        <span class="badge badge-teal">
            <i class="ph ph-map-pin-area mr-1"></i> Korwil <?= htmlspecialchars($korwil ?: '-') ?>
        </span>
        <?php if ($korwil !== '' && $canExportMmu): ?>
        <a href="<?= BASE_URL ?>/korwil/mmu.php?export=mmu" class="px-4 py-2 text-sm border border-tosca text-tosca bg-tosca/5 rounded-xl hover:bg-tosca/10 transition-colors flex items-center font-medium">
            <i class="ph ph-download-simple mr-1.5"></i> Export CSV
        </a>
        <?php endif; ?>
    </div>
</div>

<!-- Alerts -->
<?php if (isset($_GET['success']) && $_GET['success'] === 'kuota'): ?>
<div class="mb-4 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700 font-medium">Kuota Juri MMU berhasil diperbarui.</p>
</div>
<?php endif; ?>
<?php if (isset($_GET['error'])): ?>
<div class="mb-4 p-4 rounded-xl bg-red-50 border border-red-200 flex items-start shadow-sm">
    <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-red-600 font-medium">
        <?php if ($_GET['error'] === 'kuota_kurang'): ?>
            Kuota juri tidak boleh kurang dari jumlah juri yang sudah ditugaskan (<?= (int)($_GET['assigned'] ?? 0) ?> juri). Kurangi penugasan juri di menu Penugasan Juri terlebih dahulu.
        <?php elseif ($_GET['error'] === 'no_permission'): ?>
            Akses ditolak! Admin tidak mengizinkan Anda mengubah kuota juri MMU.
        <?php else: ?>
            Akses ditolak! Anda hanya dapat mengatur kuota MMU di korwil Anda.
        <?php endif; ?>
    </p>
</div>
<?php endif; ?>

<!-- Search -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 mb-4">
    <form method="GET" action="" class="flex flex-wrap gap-3 items-center">
        <div class="relative flex-1 min-w-[200px]">
            <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
            <input type="text" name="search_mmu" value="<?= htmlspecialchars($search_mmu) ?>" placeholder="Cari MMU atau ranting di korwil <?= htmlspecialchars($korwil) ?>..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
        </div>
        <button type="submit" class="btn-primary px-5 py-2 rounded-xl text-sm font-semibold">Cari</button>
        <?php if ($search_mmu !== ''): ?>
        <a href="<?= BASE_URL ?>/korwil/mmu.php" class="px-4 py-2 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-50">Reset</a>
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
                    <th class="py-2.5 px-4 bg-gray-50 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100 text-center">Murid</th>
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
                            <?= htmlspecialchars($mmu['korwil'] ?? '-') ?>
                        </span>
                    </td>
                    <td class="py-3 px-4 text-center text-sm font-semibold text-gray-700"><?= (int)$mmu['jumlah_murid'] ?></td>
                    <td class="py-3 px-4 text-center">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold <?= (int)$mmu['kuota_juri'] > 0 ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-500' ?>">
                            <?= (int)$mmu['kuota_juri'] ?> Juri
                        </span>
                    </td>
                    <td class="py-3 px-4 text-right whitespace-nowrap">
                        <?php if ($canEditKuotaMmu): ?>
                        <button onclick='openModalKuota(<?= (int)$mmu["id"] ?>, <?= json_encode($mmu["nama_mmu"]) ?>, <?= (int)$mmu["kuota_juri"] ?>)' class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-semibold text-blue-600 bg-blue-50 hover:bg-blue-100 transition-colors">
                            <i class="ph ph-pencil-simple mr-1"></i> Set Kuota
                        </button>
                        <?php else: ?>
                        <span class="text-xs text-gray-400 italic">Hanya lihat</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (count($mmus) == 0): ?>
                <tr>
                    <td colspan="6" class="py-12 px-6 text-center text-gray-400">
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
    renderPagination($total_pages_mmu, $page_mmu, '', $params_m, 'page_mmu');
    ?>
</div>

<!-- Modal Set Kuota MMU -->
<div id="modal-kuota-mmu" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-sm overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2">
                <i class="ph ph-users-four text-tosca"></i> Atur Kuota Juri
            </h3>
            <button onclick="document.getElementById('modal-kuota-mmu').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <form method="POST" action="" class="p-6 space-y-4">
            <input type="hidden" name="action" value="update_kuota">
            <input type="hidden" name="id" id="kuota-mmu-id" value="">
            <div>
                <p class="text-xs text-gray-500">Lembaga MMU</p>
                <p class="font-bold text-gray-800 text-base" id="kuota-mmu-nama"></p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1.5">Jumlah Kuota Juri</label>
                <input type="number" name="kuota_juri" id="kuota-mmu-val" required min="0" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-center font-bold text-lg focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none">
            </div>
            <div class="flex justify-end gap-3 pt-2">
                <button type="button" onclick="document.getElementById('modal-kuota-mmu').classList.add('hidden')" class="px-4 py-2 text-sm font-medium border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm font-semibold btn-primary rounded-xl shadow-md">Simpan Kuota</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModalKuota(id, nama, kuota) {
    document.getElementById('kuota-mmu-id').value = id;
    document.getElementById('kuota-mmu-nama').textContent = nama;
    document.getElementById('kuota-mmu-val').value = kuota || 0;
    document.getElementById('modal-kuota-mmu').classList.remove('hidden');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
