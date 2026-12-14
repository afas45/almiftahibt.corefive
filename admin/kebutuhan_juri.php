<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] == 'update_kuota') {
        $id = (int)$_POST['id'];
        $kuota = (int)$_POST['kuota_juri'];
        $selected_juris = $_POST['juri_ids'] ?? [];
        
        // Update kuota
        $stmt = $pdo->prepare("UPDATE mmu SET kuota_juri = ? WHERE id = ?");
        $stmt->execute([$kuota, $id]);
        
        // Clear existing assignments
        $pdo->prepare("DELETE FROM kebutuhan_juri_detail WHERE mmu_id = ?")->execute([$id]);
        
        // Insert selected juri assignments
        if (!empty($selected_juris)) {
            $insert = $pdo->prepare("INSERT INTO kebutuhan_juri_detail (mmu_id, juri_id) VALUES (?, ?)");
            foreach ($selected_juris as $juri_id) {
                $insert->execute([$id, (int)$juri_id]);
            }
        }
        
        header("Location: " . BASE_URL . "/admin/kebutuhan_juri.php?success=1");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] == 'clear_all') {
        $pdo->exec("UPDATE mmu SET kuota_juri = 0");
        $pdo->exec("TRUNCATE TABLE kebutuhan_juri_detail");
        header("Location: " . BASE_URL . "/admin/kebutuhan_juri.php?deleted=all");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] == 'import_csv') {
        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
            $file = fopen($_FILES['csv_file']['tmp_name'], 'r');
            $first_line = fgets($file);
            $delimiter = strpos($first_line, ';') !== false ? ';' : ',';
            rewind($file);
            $header = fgetcsv($file, 0, $delimiter);
            $count = 0;
            $skipped = 0;
            
            // Map MMU
            $mmus = $pdo->query("SELECT id, nama_mmu FROM mmu")->fetchAll();
            $mmu_map = [];
            foreach ($mmus as $m) $mmu_map[strtolower(trim($m['nama_mmu']))] = $m['id'];
            
            // Map Juri
            $juris = $pdo->query("SELECT id, username FROM users WHERE role = 'juri'")->fetchAll();
            $juri_map = [];
            foreach ($juris as $j) $juri_map[strtolower(trim($j['username']))] = $j['id'];

            set_time_limit(0);
            ini_set('memory_limit', '-1');
            
            $pdo->beginTransaction();
            try {
                $insert_mmu = $pdo->prepare("INSERT INTO mmu (nama_mmu, ranting, korwil, kuota_juri) VALUES (?, '-', '-', ?)");
                $check_user = $pdo->prepare("SELECT id FROM users WHERE username = ?");
                $insert_user = $pdo->prepare("INSERT INTO users (username, password, role, mmu_id, nama_lengkap) VALUES (?, ?, 'mmu', ?, ?)");
                $update_mmu = $pdo->prepare("UPDATE mmu SET kuota_juri = ? WHERE id = ?");
                $delete_detail = $pdo->prepare("DELETE FROM kebutuhan_juri_detail WHERE mmu_id = ?");
                $insert_detail = $pdo->prepare("INSERT INTO kebutuhan_juri_detail (mmu_id, juri_id) VALUES (?, ?)");

                while (($row = fgetcsv($file, 0, $delimiter)) !== false) {
                    if (count($row) >= 2) {
                        $mmu_name = strtolower(trim($row[0]));
                        $kuota = (int)($row[1] ?? 0);
                        
                        $juri_usernames = [];
                        if (isset($row[2]) && trim($row[2]) !== '') {
                            $juri_string = implode(',', array_slice($row, 2));
                            $juri_usernames = array_map('trim', explode(',', $juri_string));
                            $juri_usernames = array_filter($juri_usernames);
                        }
                        
                        if (!isset($mmu_map[$mmu_name])) {
                            // Tambah MMU baru jika belum ada
                            $insert_mmu->execute([trim($row[0]), $kuota]);
                            $mmu_id = $pdo->lastInsertId();
                            
                            $username = str_replace(' ', '', trim($row[0]));
                            $hash = password_hash('123456', PASSWORD_DEFAULT);
                            $nama_lengkap = trim($row[0]);
                            $check_user->execute([$username]);
                            if($check_user->fetch()) $username .= '_' . $mmu_id;
                            
                            $insert_user->execute([$username, $hash, $mmu_id, $nama_lengkap]);
                            
                            $mmu_map[$mmu_name] = $mmu_id;
                        }
                        
                        // Tindih data yang sudah ada (atau yang baru dibuat)
                        $mmu_id = $mmu_map[$mmu_name];
                        
                        $update_mmu->execute([$kuota, $mmu_id]);
                        $delete_detail->execute([$mmu_id]);
                        
                        foreach ($juri_usernames as $u) {
                            $u_lower = strtolower($u);
                            if (isset($juri_map[$u_lower])) {
                                $insert_detail->execute([$mmu_id, $juri_map[$u_lower]]);
                            }
                        }
                        $count++;
                    }
                }
                $pdo->commit();
            } catch (Exception $e) {
                $pdo->rollBack();
                // We'll let it fail silently and redirect, or could add error param
            }
            fclose($file);
            header("Location: " . BASE_URL . "/admin/kebutuhan_juri.php?success=import&count=$count&skipped=$skipped");
            exit;
        }
    }
}

$search = $_GET['search'] ?? '';
$where = "";
$params_export = [];

if ($search !== '') {
    $where = "WHERE m.nama_mmu LIKE ?";
    $params_export = ["%$search%"];
}

// Handle export
if (isset($_GET['export']) && $_GET['export'] == 'kebutuhan') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=kebutuhan_juri_' . date('Ymd') . '.csv');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($output, ['Nama MMU', 'Kuota Juri', 'Nama Juri Ditugaskan']);
    
    $stmt_export = $pdo->prepare("
        SELECT m.nama_mmu, m.kuota_juri, GROUP_CONCAT(u.nama_lengkap SEPARATOR ', ') as nama_juri
        FROM mmu m 
        LEFT JOIN kebutuhan_juri_detail kjd ON m.id = kjd.mmu_id
        LEFT JOIN users u ON kjd.juri_id = u.id
        $where
        GROUP BY m.id
        ORDER BY m.nama_mmu
    ");
    $stmt_export->execute($params_export);
    $rows = $stmt_export->fetchAll();
    foreach ($rows as $row) {
        fputcsv($output, [$row['nama_mmu'], $row['kuota_juri'], $row['nama_juri'] ?? '']);
    }
    fclose($output);
    exit;
}

$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

$stmt_count = $pdo->prepare("SELECT COUNT(*) FROM mmu m $where");
$stmt_count->execute($params_export);
$total_data = $stmt_count->fetchColumn();
$total_pages = ceil($total_data / $per_page);

$stmt_mmu = $pdo->prepare("SELECT id, nama_mmu, kuota_juri FROM mmu m $where ORDER BY nama_mmu ASC LIMIT $per_page OFFSET $offset");
$stmt_mmu->execute($params_export);
$mmus = $stmt_mmu->fetchAll();

$all_juris = $pdo->query("SELECT id, nama_lengkap FROM users WHERE role = 'juri' ORDER BY nama_lengkap ASC")->fetchAll();

// Get existing assignments for the listed MMUs
$assignments = [];
if (!empty($mmus)) {
    $mmu_ids = array_column($mmus, 'id');
    $placeholders = implode(',', array_fill(0, count($mmu_ids), '?'));
    $assign_rows = $pdo->prepare("SELECT kjd.mmu_id, kjd.juri_id, u.nama_lengkap FROM kebutuhan_juri_detail kjd JOIN users u ON kjd.juri_id = u.id WHERE kjd.mmu_id IN ($placeholders)");
    $assign_rows->execute($mmu_ids);
    foreach ($assign_rows->fetchAll() as $ar) {
        $assignments[$ar['mmu_id']][] = ['id' => $ar['juri_id'], 'nama' => $ar['nama_lengkap']];
    }
}
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between">
    <div>
        <h2 class="text-2xl font-bold text-gray-800">Kebutuhan Juri per MMU</h2>
        <p class="text-gray-500">Tentukan kuota dan pilih nama juri yang ditugaskan ke setiap lembaga.</p>
    </div>
</div>

<?php if(isset($_GET['success'])): ?>
<div class="mb-6 p-4 rounded-lg bg-green-50 border border-green-200 flex items-start">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700">
        <?php if($_GET['success'] == 'import'): ?>
            Import berhasil! <strong><?= (int)($_GET['count'] ?? 0) ?></strong> data MMU diperbarui.
            <?php if(isset($_GET['skipped']) && $_GET['skipped'] > 0): ?>
                <span class="text-yellow-600">(<?= (int)$_GET['skipped'] ?> baris dilewati karena nama MMU tidak ditemukan atau kosong)</span>
            <?php endif; ?>
        <?php else: ?>
            Kuota dan penugasan juri berhasil diperbarui.
        <?php endif; ?>
    </p>
</div>
<?php endif; ?>

<?php if(isset($_GET['deleted'])): ?>
<div class="mb-6 p-4 rounded-lg bg-green-50 border border-green-200 flex items-start">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700">Semua data kebutuhan juri berhasil dikosongkan.</p>
</div>
<?php endif; ?>

<!-- Toolbar -->
<div class="flex flex-wrap items-center gap-2 mb-4">
    <form method="GET" action="" class="relative flex-1 min-w-[200px]">
        <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari MMU..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none transition-all">
    </form>
    <button onclick="document.getElementById('modal-import').classList.remove('hidden')" class="px-3 py-2 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-600">
        <i class="ph ph-upload-simple mr-1.5"></i> Import
    </button>
    <a href="<?= BASE_URL ?>/admin/kebutuhan_juri.php?export=kebutuhan<?= $search ? '&search='.urlencode($search) : '' ?>" class="px-3 py-2 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-600">
        <i class="ph ph-download-simple mr-1.5"></i> Export
    </a>
    <form method="POST" action="" onsubmit="return confirm('PERINGATAN: Semua kuota dan penugasan juri akan direset. Lanjutkan?');" class="inline">
        <input type="hidden" name="action" value="clear_all">
        <button type="submit" class="px-3 py-2 text-sm border border-red-200 rounded-xl hover:bg-red-50 transition-colors flex items-center text-red-500">
            <i class="ph ph-trash mr-1.5"></i> Kosongkan
        </button>
    </form>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse" id="table-kebutuhan">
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
                <?php foreach($mmus as $m): ?>
                <?php $mmu_juris = $assignments[$m['id']] ?? []; ?>
                <tr class="hover:bg-gray-50/50 transition-colors">
                    <td class="py-4 px-6 text-sm text-gray-600 font-mono"><?= $m['id'] ?></td>
                    <td class="py-4 px-6 font-medium text-gray-800">
                        <i class="ph ph-buildings text-tosca mr-2"></i><?= htmlspecialchars($m['nama_mmu']) ?>
                    </td>
                    <td class="py-4 px-6 text-center">
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-bold <?= $m['kuota_juri'] > 0 ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-500' ?>">
                            <?= $m['kuota_juri'] ?> Juri
                        </span>
                    </td>
                    <td class="py-4 px-6">
                        <?php if(!empty($mmu_juris)): ?>
                            <div class="flex flex-wrap gap-1">
                                <?php foreach($mmu_juris as $j): ?>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-tosca/10 text-tosca border border-tosca/20">
                                        <i class="ph ph-user mr-1"></i><?= htmlspecialchars($j['nama']) ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <span class="text-sm text-gray-400">Belum dipilih</span>
                        <?php endif; ?>
                    </td>
                    <td class="py-4 px-6 text-right">
                        <button onclick='openModalEdit(<?= $m["id"] ?>, <?= json_encode(htmlspecialchars($m["nama_mmu"])) ?>, <?= (int)$m["kuota_juri"] ?>, <?= json_encode(array_column($mmu_juris, "id")) ?>)' class="inline-flex items-center px-3 py-1.5 border border-gray-200 rounded-lg text-sm font-medium text-gray-600 bg-white hover:bg-gray-50 transition-colors shadow-sm">
                            <i class="ph ph-pencil-simple mr-1.5"></i> Set Kuota & Juri
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(count($mmus) == 0): ?>
                <tr>
                    <td colspan="5" class="py-8 px-6 text-center text-gray-400">Belum ada data lembaga MMU.</td>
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
                <label class="block text-sm font-medium text-gray-700 mb-2">Pilih Nama Juri</label>
                <p class="text-xs text-gray-500 mb-2"><i class="ph ph-info mr-1"></i> Pilih juri sesuai jumlah kuota di atas.</p>
                <!-- Pencarian Juri -->
                <div class="relative mb-2">
                    <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                    <input type="text" id="search-juri-input" oninput="filterJuriList()" placeholder="Cari nama juri..." class="w-full pl-9 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
                </div>
                <div class="max-h-48 overflow-y-auto border border-gray-200 rounded-xl p-3 space-y-2" id="juri-checklist">
                    <?php foreach($all_juris as $j): ?>
                    <label class="flex items-center p-2 hover:bg-gray-50 rounded-lg cursor-pointer transition-colors juri-item" data-nama="<?= strtolower(htmlspecialchars($j['nama_lengkap'])) ?>">
                        <input type="checkbox" name="juri_ids[]" value="<?= $j['id'] ?>" class="w-4 h-4 text-tosca border-gray-300 rounded focus:ring-tosca juri-checkbox" data-juri-id="<?= $j['id'] ?>">
                        <span class="ml-3 text-sm text-gray-700"><?= htmlspecialchars($j['nama_lengkap']) ?></span>
                    </label>
                    <?php endforeach; ?>
                    <?php if(count($all_juris) == 0): ?>
                        <p class="text-sm text-gray-400 text-center py-2">Belum ada data juri.</p>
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

<!-- Modal Import -->
<div id="modal-import" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800"><i class="ph ph-upload-simple text-tosca mr-2"></i> Import Kebutuhan Juri</h3>
            <button onclick="document.getElementById('modal-import').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" class="p-6">
            <input type="hidden" name="action" value="import_csv">
            <div class="mb-4 text-sm text-gray-600 bg-gray-50 p-3 rounded-lg border border-gray-100">
                <p class="font-bold mb-1">Format CSV yang didukung:</p>
                <ul class="list-disc ml-5 mb-3">
                    <li>Kolom 1: Nama MMU (Sesuai master data)</li>
                    <li>Kolom 2: Kuota Juri (Angka)</li>
                    <li>Kolom 3: Username Juri Ditugaskan (Pisahkan dengan koma)</li>
                </ul>
                <a href="<?= BASE_URL ?>/admin/download_template.php?type=kebutuhan_juri" class="text-tosca hover:underline text-sm font-medium inline-block mt-1"><i class="ph ph-download-simple mr-1"></i> Download Template CSV</a>
            </div>
            
            <input type="file" name="csv_file" accept=".csv" required class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-tosca/10 file:text-tosca hover:file:bg-tosca/20 transition-colors">
            
            <div class="mt-6 flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-import').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 btn-primary rounded-xl shadow-md">Upload & Import</button>
            </div>
        </form>
    </div>
</div>

<script>
function changeVal(delta) {
    let inp = document.getElementById('form-kuota');
    let val = parseInt(inp.value) || 0;
    val += delta;
    if(val < 0) val = 0;
    inp.value = val;
}

function openModalEdit(id, nama_mmu, kuota, selectedJuriIds) {
    document.getElementById('form-id').value = id;
    document.getElementById('display-mmu').innerText = nama_mmu;
    document.getElementById('form-kuota').value = kuota;
    
    // Reset all checkboxes
    document.querySelectorAll('.juri-checkbox').forEach(cb => {
        cb.checked = false;
    });
    
    // Check selected juri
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

function searchTable(inputId, tableId) {
    const input = document.getElementById(inputId).value.toLowerCase();
    const table = document.getElementById(tableId);
    const rows = table.querySelectorAll('tbody tr');
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(input) ? '' : 'none';
    });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
