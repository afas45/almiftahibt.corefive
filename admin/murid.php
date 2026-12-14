<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');

// Handle actions (Add/Edit/Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] == 'add') {
        $mmu_id = (int)$_POST['mmu_id'];
        $nis = trim($_POST['nis']);
        $nama_murid = trim($_POST['nama_murid']);
        $jenis_kelamin = $_POST['jenis_kelamin'] ?? null;
        $kelas = trim($_POST['kelas']);
        
        $stmt = $pdo->prepare("INSERT INTO murid (mmu_id, nis, nama_murid, jenis_kelamin, kelas) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$mmu_id, $nis, $nama_murid, $jenis_kelamin, $kelas]);
        
        header("Location: " . BASE_URL . "/admin/murid.php?success=add");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] == 'edit') {
        $id = (int)$_POST['id'];
        $mmu_id = (int)$_POST['mmu_id'];
        $nis = trim($_POST['nis']);
        $nama_murid = trim($_POST['nama_murid']);
        $jenis_kelamin = $_POST['jenis_kelamin'] ?? null;
        $kelas = trim($_POST['kelas']);
        
        $stmt = $pdo->prepare("UPDATE murid SET mmu_id = ?, nis = ?, nama_murid = ?, jenis_kelamin = ?, kelas = ? WHERE id = ?");
        $stmt->execute([$mmu_id, $nis, $nama_murid, $jenis_kelamin, $kelas, $id]);
        
        header("Location: " . BASE_URL . "/admin/murid.php?success=edit");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] == 'delete') {
        $id = (int)$_POST['id'];
        $stmt = $pdo->prepare("DELETE FROM murid WHERE id = ?");
        $stmt->execute([$id]);
        
        header("Location: " . BASE_URL . "/admin/murid.php?deleted=1");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] == 'clear_all') {
        $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
        $pdo->exec("TRUNCATE TABLE murid");
        $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
        header("Location: " . BASE_URL . "/admin/murid.php?deleted=all");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] == 'import_csv') {
        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
            $file = fopen($_FILES['csv_file']['tmp_name'], 'r');
            $first_line = fgets($file);
            $delimiter = strpos($first_line, ';') !== false ? ';' : ',';
            rewind($file);
            $header = fgetcsv($file, 0, $delimiter);
            
            $count = 0;
            // Get MMU mapping by name
            $mmus_map = [];
            $all_mmus = $pdo->query("SELECT id, nama_mmu FROM mmu")->fetchAll();
            foreach ($all_mmus as $m) { $mmus_map[strtolower(trim($m['nama_mmu']))] = $m['id']; }
            
            set_time_limit(0);
            ini_set('memory_limit', '-1');
            
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("INSERT INTO murid (mmu_id, nis, nama_murid, jenis_kelamin, kelas) VALUES (?, ?, ?, ?, ?)");
                while (($row = fgetcsv($file, 0, $delimiter)) !== false) {
                    if (count($row) >= 4) {
                        $mmu_name = strtolower(trim($row[0]));
                        $mmu_id = $mmus_map[$mmu_name] ?? null;
                        if ($mmu_id) {
                            $jk = strtoupper(trim($row[3] ?? ''));
                            if ($jk !== 'L' && $jk !== 'P') $jk = null;
                            $stmt->execute([$mmu_id, trim($row[1]), trim($row[2]), $jk, trim($row[4] ?? '')]);
                            $count++;
                        }
                    }
                }
                $pdo->commit();
            } catch (Exception $e) {
                $pdo->rollBack();
            }
            fclose($file);
            header("Location: " . BASE_URL . "/admin/murid.php?success=import&count=$count");
            exit;
        }
    }
}

// Parameter Pencarian & Paginasi
$search = $_GET['search'] ?? '';
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

$where = "";
$params = [];
$params_export = [];

if ($search !== '') {
    $where = "WHERE m.nama_murid LIKE ? OR m.nis LIKE ? OR mmu.nama_mmu LIKE ?";
    $search_param = "%$search%";
    $params = [$search_param, $search_param, $search_param];
    $params_export = $params;
}

// Total Data
$stmt_count = $pdo->prepare("SELECT COUNT(*) FROM murid m JOIN mmu ON m.mmu_id = mmu.id $where");
$stmt_count->execute($params);
$total_data = $stmt_count->fetchColumn();
$total_pages = ceil($total_data / $per_page);

// Handle export CSV
if (isset($_GET['export']) && $_GET['export'] == 'murid') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=data_murid_' . date('Ymd') . '.csv');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($output, ['Nama MMU', 'NIS', 'Nama Murid', 'JK', 'Kelas']);
    
    $stmt_export = $pdo->prepare("SELECT m.nis, m.nama_murid, m.jenis_kelamin, m.kelas, mmu.nama_mmu FROM murid m JOIN mmu ON m.mmu_id = mmu.id $where ORDER BY mmu.nama_mmu, m.nama_murid");
    $stmt_export->execute($params_export);
    $rows = $stmt_export->fetchAll();
    
    foreach ($rows as $row) {
        fputcsv($output, [$row['nama_mmu'], $row['nis'], $row['nama_murid'], $row['jenis_kelamin'], $row['kelas']]);
    }
    fclose($output);
    exit;
}

$stmt_data = $pdo->prepare("
    SELECT m.*, mmu.nama_mmu 
    FROM murid m 
    JOIN mmu ON m.mmu_id = mmu.id 
    $where
    ORDER BY mmu.nama_mmu, m.nama_murid ASC
    LIMIT $per_page OFFSET $offset
");
$stmt_data->execute($params);
$murids = $stmt_data->fetchAll();

$mmus = $pdo->query("SELECT id, nama_mmu FROM mmu ORDER BY nama_mmu ASC")->fetchAll();
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between">
    <div>
        <h2 class="text-2xl font-bold text-gray-800">Manajemen Data Murid</h2>
        <p class="text-gray-500">Kelola data murid (MMU, ID Murid, Nama Murid, JK, Kelas).</p>
    </div>
    <div class="mt-4 md:mt-0">
        <button onclick="openModalAdd()" class="btn-primary px-4 py-2 rounded-xl flex items-center font-medium shadow-md">
            <i class="ph ph-plus-circle text-lg mr-2"></i> Tambah Murid
        </button>
    </div>
</div>

<?php if(isset($_GET['success'])): ?>
<div class="mb-6 p-4 rounded-lg bg-green-50 border border-green-200 flex items-start">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700"><?php
        if($_GET['success'] == 'add') echo 'Data murid berhasil ditambahkan.';
        elseif($_GET['success'] == 'edit') echo 'Data murid berhasil diperbarui.';
        elseif($_GET['success'] == 'import') echo 'Import berhasil! ' . ($_GET['count'] ?? 0) . ' data murid ditambahkan.';
        else echo 'Operasi berhasil.';
    ?></p>
</div>
<?php endif; ?>

<?php if(isset($_GET['deleted'])): ?>
<div class="mb-6 p-4 rounded-lg bg-green-50 border border-green-200 flex items-start">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700"><?= $_GET['deleted'] == 'all' ? 'Semua data murid berhasil dikosongkan.' : 'Data murid berhasil dihapus.' ?></p>
</div>
<?php endif; ?>

<!-- Toolbar Responsive & Hide/Show Logic -->
<div class="flex flex-col gap-2 mb-4 bg-white p-3 rounded-xl shadow-sm border border-gray-100">
    <div class="flex items-center gap-2 w-full">
        <form method="GET" action="" class="relative w-full md:max-w-md">
            <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari murid..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none transition-all">
        </form>
        <button type="button" onclick="document.getElementById('action-buttons').classList.toggle('hidden')" class="px-3 py-2 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-700 shrink-0">
            <i class="ph ph-sliders-horizontal mr-1.5 md:mr-0 lg:mr-1.5"></i> <span class="hidden md:inline">Aksi Lain</span>
        </button>
    </div>

    <!-- Container hidden untuk aksi lainnya -->
    <div id="action-buttons" class="hidden flex flex-wrap items-center gap-2 mt-2 pt-2 border-t border-gray-100">
        <?php if($search): ?>
        <a href="<?= BASE_URL ?>/admin/murid.php" class="px-3 py-2 text-sm bg-gray-100 text-gray-600 rounded-xl hover:bg-gray-200 transition-colors flex items-center shrink-0">
            <i class="ph ph-x mr-1.5"></i> Reset
        </a>
        <?php endif; ?>
        <button onclick="document.getElementById('modal-import').classList.remove('hidden')" class="px-3 py-2 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-600 shrink-0">
            <i class="ph ph-upload-simple mr-1.5"></i> Import
        </button>
        <a href="<?= BASE_URL ?>/admin/murid.php?export=murid<?= $search ? '&search='.urlencode($search) : '' ?>" class="px-3 py-2 text-sm border border-tosca text-tosca rounded-xl hover:bg-tosca/5 transition-colors flex items-center shrink-0">
            <i class="ph ph-download-simple mr-1.5"></i> Export CSV
        </a>
        <form method="POST" action="" onsubmit="return confirm('PERINGATAN: Semua data murid akan dihapus permanen. Lanjutkan?');" class="inline shrink-0">
            <input type="hidden" name="action" value="clear_all">
            <button type="submit" class="px-3 py-2 text-sm border border-red-200 rounded-xl hover:bg-red-50 transition-colors flex items-center text-red-500">
                <i class="ph ph-trash mr-1.5"></i> Kosongkan
            </button>
        </form>
    </div>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm" id="table-murid">
            <thead>
                <tr>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">MMU</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">ID Murid</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">Nama Murid</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">JK</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">Kelas</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach($murids as $m): ?>
                <tr class="hover:bg-gray-50/50 transition-colors">
                    <td class="py-2.5 px-3 text-xs text-gray-800 font-medium">
                        <i class="ph ph-buildings mr-1 text-tosca"></i><?= htmlspecialchars($m['nama_mmu']) ?>
                    </td>
                    <td class="py-2.5 px-3 text-xs font-mono text-gray-600"><?= htmlspecialchars($m['nis']) ?></td>
                    <td class="py-2.5 px-3 text-xs font-medium text-gray-800"><?= htmlspecialchars($m['nama_murid']) ?></td>
                    <td class="py-2.5 px-3 text-xs text-gray-600">
                        <?php if($m['jenis_kelamin'] == 'L'): ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-blue-100 text-blue-700">L</span>
                        <?php elseif($m['jenis_kelamin'] == 'P'): ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-pink-100 text-pink-700">P</span>
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="py-2.5 px-3 text-xs text-gray-600"><?= htmlspecialchars($m['kelas'] ?: '-') ?></td>
                    <td class="py-2.5 px-3 text-right space-x-2 flex justify-end">
                        <button onclick="openModalEdit(<?= $m['id'] ?>, <?= $m['mmu_id'] ?>, '<?= htmlspecialchars(addslashes($m['nis'])) ?>', '<?= htmlspecialchars(addslashes($m['nama_murid'])) ?>', '<?= $m['jenis_kelamin'] ?? '' ?>', '<?= htmlspecialchars(addslashes($m['kelas'])) ?>')" class="p-2 text-blue-500 bg-blue-50 hover:bg-blue-100 rounded-lg transition-colors" title="Edit">
                            <i class="ph ph-pencil-simple text-lg"></i>
                        </button>
                        <form method="POST" action="" class="inline-block" onsubmit="return confirm('Yakin ingin menghapus murid ini?');">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= $m['id'] ?>">
                            <button type="submit" class="p-2 text-red-500 bg-red-50 hover:bg-red-100 rounded-lg transition-colors" title="Hapus">
                                <i class="ph ph-trash text-lg"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(count($murids) == 0): ?>
                <tr>
                    <td colspan="6" class="py-8 px-6 text-center text-gray-400">Belum ada data murid.</td>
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


<!-- Modal Form Murid -->
<div id="modal-form" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl transform transition-all">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
            <h3 class="text-lg font-bold text-gray-800" id="modal-title">Tambah Murid Baru</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-700">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>
        <form method="POST" action="" class="p-6">
            <input type="hidden" name="action" id="form-action" value="add">
            <input type="hidden" name="id" id="form-id" value="">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">MMU / Nama Lembaga</label>
                    <select name="mmu_id" id="form-mmu_id" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                        <option value="">-- Pilih MMU --</option>
                        <?php foreach($mmus as $mmu): ?>
                            <option value="<?= $mmu['id'] ?>"><?= htmlspecialchars($mmu['nama_mmu']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ID Murid</label>
                    <input type="text" name="nis" id="form-nis" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Lengkap Murid</label>
                    <input type="text" name="nama_murid" id="form-nama_murid" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Jenis Kelamin</label>
                    <select name="jenis_kelamin" id="form-jk" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                        <option value="">-- Pilih --</option>
                        <option value="L">Laki-laki (L)</option>
                        <option value="P">Perempuan (P)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kelas</label>
                    <input type="text" name="kelas" id="form-kelas" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                </div>
            </div>
            <div class="mt-6 flex justify-end space-x-3">
                <button type="button" onclick="closeModal()" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 btn-primary rounded-xl shadow-md">Simpan Data</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Import Murid -->
<div id="modal-import" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800"><i class="ph ph-upload-simple text-tosca mr-2"></i> Import Data Murid</h3>
            <button onclick="document.getElementById('modal-import').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" class="p-6">
            <input type="hidden" name="action" value="import_csv">
            <div class="mb-4 text-sm text-gray-600 bg-gray-50 p-3 rounded-lg border border-gray-100">
                <p class="font-bold mb-1">Format CSV yang didukung:</p>
                <ul class="list-disc ml-5 mb-3">
                    <li>Kolom 1: Asal MMU (Sesuai nama di master data)</li>
                    <li>Kolom 2: NIS</li>
                    <li>Kolom 3: Nama Murid</li>
                    <li>Kolom 4: Jenis Kelamin (L/P)</li>
                    <li>Kolom 5: Kelas</li>
                </ul>
                <a href="<?= BASE_URL ?>/admin/download_template.php?type=murid" class="text-tosca hover:underline text-sm font-medium inline-block mt-1"><i class="ph ph-download-simple mr-1"></i> Download Template CSV</a>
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
function openModalAdd() {
    document.getElementById('modal-title').innerText = 'Tambah Murid Baru';
    document.getElementById('form-action').value = 'add';
    document.getElementById('form-id').value = '';
    document.getElementById('form-mmu_id').value = '';
    document.getElementById('form-nis').value = '';
    document.getElementById('form-nama_murid').value = '';
    document.getElementById('form-jk').value = '';
    document.getElementById('form-kelas').value = '';
    document.getElementById('modal-form').classList.remove('hidden');
}

function openModalEdit(id, mmu_id, nis, nama_murid, jk, kelas) {
    document.getElementById('modal-title').innerText = 'Edit Data Murid';
    document.getElementById('form-action').value = 'edit';
    document.getElementById('form-id').value = id;
    document.getElementById('form-mmu_id').value = mmu_id;
    document.getElementById('form-nis').value = nis;
    document.getElementById('form-nama_murid').value = nama_murid;
    document.getElementById('form-jk').value = jk;
    document.getElementById('form-kelas').value = kelas;
    document.getElementById('modal-form').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('modal-form').classList.add('hidden');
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
