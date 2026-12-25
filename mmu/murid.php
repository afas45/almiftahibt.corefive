<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('mmu');
requireRolePermission($pdo, 'mmu.menu_murid');
$mmu_id = getSessionMmuId($pdo);
$canCreateMurid = hasRolePermission($pdo, 'mmu.murid_create');
$canEditMurid   = hasRolePermission($pdo, 'mmu.murid_edit');
$canDeleteMurid = hasRolePermission($pdo, 'mmu.murid_delete');

// Handle actions (Add/Edit/Delete) - Only for their own MMU
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] == 'add') {
        requireRolePermission($pdo, 'mmu.murid_create', BASE_URL . '/mmu/murid.php');
        $nis = trim($_POST['nis']);
        $nama_murid = trim($_POST['nama_murid']);
        $jenis_kelamin = $_POST['jenis_kelamin'] ?? null;
        $kelas = trim($_POST['kelas']);
        
        $stmt = $pdo->prepare("INSERT INTO murid (mmu_id, nis, nama_murid, jenis_kelamin, kelas) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$mmu_id, $nis, $nama_murid, $jenis_kelamin, $kelas]);
        
        header("Location: " . BASE_URL . "/mmu/murid.php?success=1");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] == 'edit') {
        requireRolePermission($pdo, 'mmu.murid_edit', BASE_URL . '/mmu/murid.php');
        $id = (int)($_POST['id'] ?? 0);
        $nis = trim($_POST['nis'] ?? '');
        $nama_murid = trim($_POST['nama_murid'] ?? '');
        $jenis_kelamin = trim($_POST['jenis_kelamin'] ?? '');
        $kelas = trim($_POST['kelas'] ?? '');

        if ($id <= 0 || $nis === '' || $nama_murid === '') {
            header("Location: " . BASE_URL . "/mmu/murid.php?error=invalid_input");
            exit;
        }

        $stmt = $pdo->prepare("UPDATE murid SET nis = ?, nama_murid = ?, jenis_kelamin = ?, kelas = ? WHERE id = ? AND mmu_id = ?");
        $stmt->execute([$nis, $nama_murid, $jenis_kelamin !== '' ? $jenis_kelamin : null, $kelas !== '' ? $kelas : null, $id, $mmu_id]);

        header("Location: " . BASE_URL . "/mmu/murid.php?success=edit");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] == 'delete') {
        requireRolePermission($pdo, 'mmu.murid_delete', BASE_URL . '/mmu/murid.php');
        $id = (int)$_POST['id'];
        
        // Ensure they only delete their own murid
        $stmt = $pdo->prepare("DELETE FROM murid WHERE id = ? AND mmu_id = ?");
        $stmt->execute([$id, $mmu_id]);
        
        header("Location: " . BASE_URL . "/mmu/murid.php?deleted=1");
        exit;
    }
}

$search = $_GET['search'] ?? '';
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

$where = "WHERE mmu_id = ?";
$params = [$mmu_id];

if ($search !== '') {
    $where .= " AND (nis LIKE ? OR nama_murid LIKE ? OR kelas LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param]);
}

$stmt_count = $pdo->prepare("SELECT COUNT(*) FROM murid $where");
$stmt_count->execute($params);
$total_data = $stmt_count->fetchColumn();
$total_pages = ceil($total_data / $per_page);

$murids = $pdo->prepare("SELECT * FROM murid $where ORDER BY nama_murid ASC LIMIT $per_page OFFSET $offset");
$murids->execute($params);
$murids = $murids->fetchAll();
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between">
    <div>
        <h2 class="text-2xl font-bold text-gray-800">Data Murid Anda</h2>
        <p class="text-gray-500">Kelola daftar peserta ujian dari lembaga Anda.</p>
    </div>
    <div class="mt-4 md:mt-0">
        <?php if ($canCreateMurid): ?>
        <button onclick="document.getElementById('modal-add').classList.remove('hidden')" class="btn-primary px-4 py-2 rounded-xl flex items-center font-medium shadow-md">
            <i class="ph ph-plus-circle text-lg mr-2"></i> Tambah Murid
        </button>
        <?php endif; ?>
    </div>
</div>

<?php if(isset($_GET['success'])): ?>
<div class="mb-6 p-4 rounded-lg bg-green-50 border border-green-200 flex items-start">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700"><?= $_GET['success'] === 'edit' ? 'Data murid berhasil diperbarui.' : 'Data murid berhasil ditambahkan.' ?></p>
</div>
<?php endif; ?>

<?php if(isset($_GET['deleted'])): ?>
<div class="mb-6 p-4 rounded-lg bg-green-50 border border-green-200 flex items-start">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700">Data murid berhasil dihapus.</p>
</div>
<?php endif; ?>

<?php if(isset($_GET['error'])): ?>
<div class="mb-6 p-4 rounded-lg bg-red-50 border border-red-200 flex items-start">
    <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-red-600">
        <?= $_GET['error'] === 'no_permission' ? 'Akses ditolak! Admin tidak mengizinkan aksi tersebut untuk role Operator MMU.' : 'Gagal menyimpan data. Pastikan NIS dan Nama Murid terisi dengan benar.' ?>
    </p>
</div>
<?php endif; ?>

<!-- Toolbar -->
<div class="flex flex-wrap items-center gap-2 mb-4">
    <form method="GET" action="" class="relative w-full md:max-w-md">
        <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari NIS, Nama, Kelas..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none transition-all">
    </form>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr>
                    <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100 w-16">No</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100">NIS / Nomor Peserta</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100">Nama Murid</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100">JK</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100">Kelas</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php $no = $offset + 1; foreach($murids as $m): ?>
                <tr class="hover:bg-gray-50/50 transition-colors">
                    <td class="py-4 px-6 text-sm text-gray-500 text-center"><?= $no++ ?></td>
                    <td class="py-4 px-6 text-sm font-mono text-gray-600"><?= htmlspecialchars($m['nis']) ?></td>
                    <td class="py-4 px-6 font-medium text-gray-800"><?= htmlspecialchars($m['nama_murid']) ?></td>
                    <td class="py-4 px-6 text-sm">
                        <?php if($m['jenis_kelamin'] == 'L'): ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-700">L</span>
                        <?php elseif($m['jenis_kelamin'] == 'P'): ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-pink-100 text-pink-700">P</span>
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="py-4 px-6 text-sm text-gray-600"><?= htmlspecialchars($m['kelas'] ?: '-') ?></td>
                    <td class="py-4 px-6 text-right space-x-2 flex justify-end">
                        <?php if ($canEditMurid): ?>
                        <button type="button" onclick='openModalEditMurid(<?= json_encode([
                            "id" => (int)$m["id"],
                            "nis" => $m["nis"] ?? "",
                            "nama_murid" => $m["nama_murid"] ?? "",
                            "jenis_kelamin" => $m["jenis_kelamin"] ?? "",
                            "kelas" => $m["kelas"] ?? "",
                        ]) ?>)' class="p-2 text-blue-500 bg-blue-50 hover:bg-blue-100 rounded-lg transition-colors" title="Edit">
                            <i class="ph ph-pencil-simple text-lg"></i>
                        </button>
                        <?php endif; ?>
                        <?php if ($canDeleteMurid): ?>
                        <form method="POST" action="" onsubmit="return confirm('Yakin ingin menghapus murid ini?');">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= $m['id'] ?>">
                            <button type="submit" class="p-2 text-red-500 bg-red-50 hover:bg-red-100 rounded-lg transition-colors" title="Hapus">
                                <i class="ph ph-trash text-lg"></i>
                            </button>
                        </form>
                        <?php endif; ?>
                        <?php if (!$canEditMurid && !$canDeleteMurid): ?>
                            <span class="text-xs text-gray-400 italic">Hanya lihat</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(count($murids) == 0): ?>
                <tr>
                    <td colspan="6" class="py-8 px-6 text-center text-gray-400">Belum ada data murid. Tambahkan murid untuk mulai.</td>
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

<!-- Modal Add Murid -->
<div id="modal-add" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl transform transition-all">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
            <h3 class="text-lg font-bold text-gray-800">Tambah Murid Baru</h3>
            <button onclick="document.getElementById('modal-add').classList.add('hidden')" class="text-gray-400 hover:text-gray-700">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>
        <form method="POST" action="" class="p-6">
            <input type="hidden" name="action" value="add">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">NIS / Nomor Peserta</label>
                    <input type="text" name="nis" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Lengkap Murid</label>
                    <input type="text" name="nama_murid" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Jenis Kelamin</label>
                    <select name="jenis_kelamin" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                        <option value="">-- Pilih --</option>
                        <option value="L">Laki-laki (L)</option>
                        <option value="P">Perempuan (P)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kelas (Opsional)</label>
                    <input type="text" name="kelas" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                </div>
            </div>
            <div class="mt-6 flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-add').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 btn-primary rounded-xl shadow-md">Simpan Data</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Murid -->
<div id="modal-edit" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl transform transition-all">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
            <h3 class="text-lg font-bold text-gray-800">Edit Data Murid</h3>
            <button onclick="document.getElementById('modal-edit').classList.add('hidden')" class="text-gray-400 hover:text-gray-700">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>
        <form method="POST" action="" class="p-6">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="edit-murid-id">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">NIS / Nomor Peserta</label>
                    <input type="text" name="nis" id="edit-murid-nis" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Lengkap Murid</label>
                    <input type="text" name="nama_murid" id="edit-murid-nama" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Jenis Kelamin</label>
                    <select name="jenis_kelamin" id="edit-murid-jk" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                        <option value="">-- Pilih --</option>
                        <option value="L">Laki-laki (L)</option>
                        <option value="P">Perempuan (P)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kelas (Opsional)</label>
                    <input type="text" name="kelas" id="edit-murid-kelas" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                </div>
            </div>
            <div class="mt-6 flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-edit').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 btn-primary rounded-xl shadow-md">Perbarui Data</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModalEditMurid(m) {
    document.getElementById('edit-murid-id').value = m.id || '';
    document.getElementById('edit-murid-nis').value = m.nis || '';
    document.getElementById('edit-murid-nama').value = m.nama_murid || '';
    document.getElementById('edit-murid-jk').value = m.jenis_kelamin || '';
    document.getElementById('edit-murid-kelas').value = m.kelas || '';
    document.getElementById('modal-edit').classList.remove('hidden');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
