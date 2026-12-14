<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('korwil');

$korwil = getKorwilName($pdo);

// Handle POST update kuota & juri (khusus MMU di korwilnya sendiri)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($korwil === '') {
        header("Location: " . BASE_URL . "/korwil/kebutuhan_juri.php?error=korwil_missing");
        exit;
    }

    if (isset($_POST['action']) && $_POST['action'] === 'update_kuota') {
        $id = (int)($_POST['id'] ?? 0);
        $kuota = max(0, (int)($_POST['kuota_juri'] ?? 0));
        $selected_juris = $_POST['juri_ids'] ?? [];

        // Pastikan MMU benar-benar milik korwil ini
        $chkMmu = $pdo->prepare("SELECT id FROM mmu WHERE id = ? AND korwil = ?");
        $chkMmu->execute([$id, $korwil]);
        if (!$chkMmu->fetch()) {
            header("Location: " . BASE_URL . "/korwil/kebutuhan_juri.php?error=forbidden");
            exit;
        }

        // Ambil daftar juri yang valid untuk korwil ini (juri beralamat korwil ini atau sudah ditugaskan di korwil ini)
        $allowedStmt = $pdo->prepare("
            SELECT DISTINCT u.id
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
        ");
        $allowedStmt->execute([$korwil, $korwil]);
        $allowed_ids = array_flip($allowedStmt->fetchAll(PDO::FETCH_COLUMN));

        $stmt = $pdo->prepare("UPDATE mmu SET kuota_juri = ? WHERE id = ? AND korwil = ?");
        $stmt->execute([$kuota, $id, $korwil]);

        $pdo->prepare("DELETE FROM kebutuhan_juri_detail WHERE mmu_id = ?")->execute([$id]);

        if (!empty($selected_juris) && is_array($selected_juris)) {
            $insert = $pdo->prepare("INSERT INTO kebutuhan_juri_detail (mmu_id, juri_id) VALUES (?, ?)");
            foreach ($selected_juris as $juri_id) {
                $jid = (int)$juri_id;
                if (isset($allowed_ids[$jid])) {
                    $insert->execute([$id, $jid]);
                }
            }
        }

        header("Location: " . BASE_URL . "/korwil/kebutuhan_juri.php?success=1");
        exit;
    }
}

$search = trim($_GET['search'] ?? '');

// Export CSV khusus korwilnya
if (isset($_GET['export']) && $_GET['export'] === 'kebutuhan' && $korwil !== '') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=kebutuhan_juri_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $korwil) . '_' . date('Ymd') . '.csv');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($output, ['Nama MMU', 'Ranting', 'Korwil', 'Kuota Juri', 'Nama Juri Ditugaskan']);

    $where_exp = "WHERE m.korwil = ?";
    $params_exp = [$korwil];
    if ($search !== '') {
        $where_exp .= " AND (m.nama_mmu LIKE ? OR m.ranting LIKE ?)";
        $params_exp[] = "%$search%";
        $params_exp[] = "%$search%";
    }

    $stmt_export = $pdo->prepare("
        SELECT m.nama_mmu, m.ranting, m.korwil, m.kuota_juri, GROUP_CONCAT(u.nama_lengkap SEPARATOR ', ') AS nama_juri
        FROM mmu m
        LEFT JOIN kebutuhan_juri_detail kjd ON m.id = kjd.mmu_id
        LEFT JOIN users u ON kjd.juri_id = u.id
        $where_exp
        GROUP BY m.id
        ORDER BY m.nama_mmu ASC
    ");
    $stmt_export->execute($params_exp);
    foreach ($stmt_export->fetchAll() as $row) {
        fputcsv($output, [$row['nama_mmu'], $row['ranting'], $row['korwil'], $row['kuota_juri'], $row['nama_juri'] ?? '']);
    }
    fclose($output);
    exit;
}

$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

$mmus = [];
$total_data = 0;
$total_pages = 0;
$all_juris = [];
$assignments = [];

if ($korwil !== '') {
    $where = "WHERE m.korwil = ?";
    $params = [$korwil];
    if ($search !== '') {
        $where .= " AND (m.nama_mmu LIKE ? OR m.ranting LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    $stmt_count = $pdo->prepare("SELECT COUNT(*) FROM mmu m $where");
    $stmt_count->execute($params);
    $total_data = (int)$stmt_count->fetchColumn();
    $total_pages = (int)ceil($total_data / $per_page);

    $stmt_mmu = $pdo->prepare("SELECT id, nama_mmu, ranting, kuota_juri FROM mmu m $where ORDER BY nama_mmu ASC LIMIT $per_page OFFSET $offset");
    $stmt_mmu->execute($params);
    $mmus = $stmt_mmu->fetchAll();

    $juriStmt = $pdo->prepare("
        SELECT DISTINCT u.id, u.nama_lengkap, u.alamat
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
    $juriStmt->execute([$korwil, $korwil, $korwil]);
    $all_juris = $juriStmt->fetchAll();

    if (!empty($mmus)) {
        $mmu_ids = array_column($mmus, 'id');
        $placeholders = implode(',', array_fill(0, count($mmu_ids), '?'));
        $assign_rows = $pdo->prepare("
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
}
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between gap-3">
    <div>
        <h2 class="text-2xl font-bold text-gray-800">Kebutuhan Juri per MMU</h2>
        <p class="text-gray-500">Tentukan kuota dan pilih juri untuk lembaga MMU di korwil <strong><?= htmlspecialchars($korwil ?: '-') ?></strong>.</p>
    </div>
    <span class="badge badge-teal w-max">
        <i class="ph ph-map-pin-area mr-1"></i> Korwil <?= htmlspecialchars($korwil ?: '-') ?>
    </span>
</div>

<?php if (isset($_GET['success'])): ?>
<div class="mb-6 p-4 rounded-lg bg-green-50 border border-green-200 flex items-start">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700">Kuota dan penugasan juri berhasil diperbarui.</p>
</div>
<?php endif; ?>

<?php if (isset($_GET['error'])): ?>
<div class="mb-6 p-4 rounded-lg bg-red-50 border border-red-200 flex items-start">
    <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-red-600">
        <?= $_GET['error'] === 'forbidden' ? 'Akses ditolak! Lembaga MMU bukan bagian dari korwil Anda.' : 'Wilayah Korwil akun Anda belum diatur oleh Admin.' ?>
    </p>
</div>
<?php endif; ?>

<!-- Toolbar -->
<div class="flex flex-wrap items-center gap-2 mb-4">
    <form method="GET" action="" class="relative flex-1 min-w-[200px]">
        <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari MMU di korwil <?= htmlspecialchars($korwil) ?>..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none transition-all">
    </form>
    <?php if ($search !== ''): ?>
    <a href="<?= BASE_URL ?>/korwil/kebutuhan_juri.php" class="px-3 py-2 text-sm bg-gray-100 text-gray-600 rounded-xl hover:bg-gray-200 transition-colors flex items-center">
        <i class="ph ph-x mr-1.5"></i> Reset
    </a>
    <?php endif; ?>
    <a href="<?= BASE_URL ?>/korwil/kebutuhan_juri.php?export=kebutuhan<?= $search !== '' ? '&search=' . urlencode($search) : '' ?>" class="px-3 py-2 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-600">
        <i class="ph ph-download-simple mr-1.5"></i> Export CSV
    </a>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr>
                    <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100">ID MMU</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100">Nama Lembaga</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100 text-center">Kuota Juri</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100">Juri Ditugaskan</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($mmus as $m): ?>
                <?php $mmu_juris = $assignments[$m['id']] ?? []; ?>
                <tr class="hover:bg-gray-50/50 transition-colors">
                    <td class="py-4 px-6 text-sm text-gray-600 font-mono"><?= (int)$m['id'] ?></td>
                    <td class="py-4 px-6">
                        <div class="font-medium text-gray-800">
                            <i class="ph ph-buildings text-tosca mr-2"></i><?= htmlspecialchars($m['nama_mmu']) ?>
                        </div>
                        <div class="text-xs text-gray-400 mt-0.5 pl-6">Ranting: <?= htmlspecialchars($m['ranting'] ?: '-') ?></div>
                    </td>
                    <td class="py-4 px-6 text-center">
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-bold <?= (int)$m['kuota_juri'] > 0 ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-500' ?>">
                            <?= (int)$m['kuota_juri'] ?> Juri
                        </span>
                    </td>
                    <td class="py-4 px-6">
                        <?php if (!empty($mmu_juris)): ?>
                            <div class="flex flex-wrap gap-1">
                                <?php foreach ($mmu_juris as $j): ?>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-tosca/10 text-tosca border border-tosca/20">
                                        <i class="ph ph-user mr-1"></i><?= htmlspecialchars($j['nama']) ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <span class="text-sm text-gray-400">Belum dipilih</span>
                        <?php endif; ?>
                    </td>
                    <td class="py-4 px-6 text-right whitespace-nowrap">
                        <button onclick='openModalEdit(<?= (int)$m["id"] ?>, <?= json_encode($m["nama_mmu"]) ?>, <?= (int)$m["kuota_juri"] ?>, <?= json_encode(array_column($mmu_juris, "id")) ?>)' class="inline-flex items-center px-3 py-1.5 border border-gray-200 rounded-lg text-sm font-medium text-gray-600 bg-white hover:bg-gray-50 transition-colors shadow-sm">
                            <i class="ph ph-pencil-simple mr-1.5"></i> Set Kuota & Juri
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (count($mmus) == 0): ?>
                <tr>
                    <td colspan="5" class="py-8 px-6 text-center text-gray-400">Belum ada data lembaga MMU di korwil ini.</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php
    require_once __DIR__ . '/../includes/pagination.php';
    $additional_params = [];
    if ($search !== '') $additional_params['search'] = $search;
    renderPagination($total_pages, $page, '', $additional_params);
    ?>
</div>

<!-- Modal Form -->
<div id="modal-form" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md overflow-hidden shadow-2xl transform transition-all">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
            <h3 class="text-lg font-bold text-gray-800">Set Kuota & Pilih Juri</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-700">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>
        <form method="POST" action="" class="p-6">
            <input type="hidden" name="action" value="update_kuota">
            <input type="hidden" name="id" id="form-id" value="">

            <div class="mb-4">
                <p class="text-sm text-gray-500 mb-1">Lembaga:</p>
                <p class="font-bold text-gray-800 text-lg" id="display-mmu"></p>
            </div>

            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">Jumlah Kuota Juri</label>
                <div class="flex items-center">
                    <button type="button" onclick="changeVal(-1)" class="w-10 h-10 rounded-l-xl bg-gray-100 border border-gray-200 flex items-center justify-center text-gray-600 hover:bg-gray-200 font-bold">-</button>
                    <input type="number" name="kuota_juri" id="form-kuota" required min="0" class="w-full h-10 px-4 py-2 border-y border-gray-200 focus:ring-0 focus:outline-none text-center font-bold text-lg">
                    <button type="button" onclick="changeVal(1)" class="w-10 h-10 rounded-r-xl bg-gray-100 border border-gray-200 flex items-center justify-center text-gray-600 hover:bg-gray-200 font-bold">+</button>
                </div>
            </div>

            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">Pilih Nama Juri (Korwil <?= htmlspecialchars($korwil) ?>)</label>
                <p class="text-xs text-gray-500 mb-2"><i class="ph ph-info mr-1"></i> Pilih juri sesuai jumlah kuota di atas.</p>
                <div class="relative mb-2">
                    <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                    <input type="text" id="search-juri-input" oninput="filterJuriList()" placeholder="Cari nama juri..." class="w-full pl-9 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
                </div>
                <div class="max-h-48 overflow-y-auto border border-gray-200 rounded-xl p-3 space-y-2" id="juri-checklist">
                    <?php foreach ($all_juris as $j): ?>
                    <label class="flex items-center justify-between p-2 hover:bg-gray-50 rounded-lg cursor-pointer transition-colors juri-item" data-nama="<?= strtolower(htmlspecialchars($j['nama_lengkap'])) ?>">
                        <span class="flex items-center">
                            <input type="checkbox" name="juri_ids[]" value="<?= (int)$j['id'] ?>" class="w-4 h-4 text-tosca border-gray-300 rounded focus:ring-tosca juri-checkbox" data-juri-id="<?= (int)$j['id'] ?>">
                            <span class="ml-3 text-sm text-gray-700"><?= htmlspecialchars($j['nama_lengkap']) ?></span>
                        </span>
                        <span class="text-[11px] px-2 py-0.5 rounded-full <?= $j['alamat'] === $korwil ? 'bg-emerald-100 text-emerald-700 font-semibold' : 'bg-gray-100 text-gray-500' ?>">
                            <?= htmlspecialchars($j['alamat'] ?: '-') ?>
                        </span>
                    </label>
                    <?php endforeach; ?>
                    <?php if (count($all_juris) == 0): ?>
                        <p class="text-sm text-gray-400 text-center py-2">Belum ada data juri di korwil ini.</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="flex justify-end space-x-3">
                <button type="button" onclick="closeModal()" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 btn-primary rounded-xl shadow-md">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
function changeVal(delta) {
    let inp = document.getElementById('form-kuota');
    let val = parseInt(inp.value) || 0;
    val += delta;
    if (val < 0) val = 0;
    inp.value = val;
}

function openModalEdit(id, nama_mmu, kuota, selectedJuriIds) {
    document.getElementById('form-id').value = id;
    document.getElementById('display-mmu').innerText = nama_mmu;
    document.getElementById('form-kuota').value = kuota;

    document.querySelectorAll('.juri-checkbox').forEach(cb => {
        cb.checked = false;
    });

    if (selectedJuriIds && selectedJuriIds.length > 0) {
        selectedJuriIds.forEach(juriId => {
            const cb = document.querySelector('.juri-checkbox[data-juri-id="' + juriId + '"]');
            if (cb) cb.checked = true;
        });
    }

    document.getElementById('modal-form').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('modal-form').classList.add('hidden');
    document.getElementById('search-juri-input').value = '';
    filterJuriList();
}

function filterJuriList() {
    const q = document.getElementById('search-juri-input').value.toLowerCase();
    document.querySelectorAll('.juri-item').forEach(item => {
        const nama = item.getAttribute('data-nama');
        item.style.display = nama.includes(q) ? '' : 'none';
    });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
