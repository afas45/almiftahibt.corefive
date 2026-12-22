<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');
ensureKategoriUjianSchema($pdo);

$kategori_filter = isset($_GET['kategori']) ? trim($_GET['kategori']) : '';
$mmu_filter = isset($_GET['mmu_id']) ? (int)$_GET['mmu_id'] : 0;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

$kategoris = $pdo->query("SELECT id, nama_model FROM kategori_ujian ORDER BY id")->fetchAll();
$mmus_list = $pdo->query("SELECT id, nama_mmu FROM mmu ORDER BY nama_mmu ASC")->fetchAll();

$conditions = [];
$params = [];

if (!empty($kategori_filter)) {
    $conditions[] = "k.nama_model = ?";
    $params[] = $kategori_filter;
}

if (!empty($search)) {
    $conditions[] = "(m.nama_murid LIKE ? OR m.nis LIKE ? OR mmu.nama_mmu LIKE ? OR j.nama_lengkap LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

if ($mmu_filter > 0) {
    $conditions[] = "mmu.id = ?";
    $params[] = $mmu_filter;
}

$where_clause = !empty($conditions) ? "WHERE " . implode(" AND ", $conditions) : "";

// Count Total
$stmt_count = $pdo->prepare("
    SELECT COUNT(*)
    FROM penugasan p
    JOIN murid m ON p.murid_id = m.id
    JOIN mmu ON m.mmu_id = mmu.id
    JOIN kategori_ujian k ON p.kategori_ujian_id = k.id
    JOIN users j ON p.juri_id = j.id
    $where_clause
");
$stmt_count->execute($params);
$total_data = $stmt_count->fetchColumn();
$total_pages = ceil($total_data / $per_page);

// Fetch Data
$sql = "
    SELECT p.id as penugasan_id, p.status, m.nis, m.nama_murid, m.kelas, mmu.nama_mmu, k.nama_model, j.nama_lengkap as juri
    FROM penugasan p
    JOIN murid m ON p.murid_id = m.id
    JOIN mmu ON m.mmu_id = mmu.id
    JOIN kategori_ujian k ON p.kategori_ujian_id = k.id
    JOIN users j ON p.juri_id = j.id
    $where_clause
    ORDER BY p.status ASC, mmu.nama_mmu ASC, m.nama_murid ASC
    LIMIT $per_page OFFSET $offset
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$penugasans = $stmt->fetchAll();
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between">
    <div>
        <h2 class="text-2xl font-bold text-gray-800">Input / Edit Nilai <?= !empty($kategori_filter) ? '— ' . htmlspecialchars($kategori_filter) : '(Semua Kategori)' ?></h2>
        <p class="text-gray-500">Pilih penugasan di bawah ini untuk melihat atau mengubah nilai.</p>
    </div>
</div>

<!-- Toolbar Responsive & Hide/Show Logic -->
<div class="flex flex-col gap-2 mb-4 bg-white p-3 rounded-xl shadow-sm border border-gray-100">
    <div class="flex items-center gap-2 w-full">
        <form method="GET" action="" class="relative w-full md:max-w-md">
            <?php if(!empty($kategori_filter)): ?>
                <input type="hidden" name="kategori" value="<?= htmlspecialchars($kategori_filter) ?>">
            <?php endif; ?>
            <?php if($mmu_filter > 0): ?>
                <input type="hidden" name="mmu_id" value="<?= $mmu_filter ?>">
            <?php endif; ?>
            <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari Nama, NIS, MMU, atau Juri..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none transition-all">
        </form>
        <button type="button" onclick="document.getElementById('action-buttons').classList.toggle('hidden')" class="px-3 py-2 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-700 shrink-0">
            <i class="ph ph-sliders-horizontal md:mr-1.5"></i> <span class="hidden md:inline">Filter</span>
        </button>
    </div>

    <!-- Container hidden untuk filter lainnya -->
    <div id="action-buttons" class="hidden grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2 mt-2 pt-2 border-t border-gray-100">
        <form method="GET" action="" class="col-span-1">
            <?php if(!empty($search)): ?>
                <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
            <?php endif; ?>
            <?php if($mmu_filter > 0): ?>
                <input type="hidden" name="mmu_id" value="<?= $mmu_filter ?>">
            <?php endif; ?>
            <select name="kategori" onchange="this.form.submit()" class="w-full px-2 py-2 text-xs md:text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
                <option value="">Semua Kategori</option>
                <?php foreach($kategoris as $k): ?>
                    <option value="<?= htmlspecialchars($k['nama_model']) ?>" <?= $kategori_filter == $k['nama_model'] ? 'selected' : '' ?>><?= htmlspecialchars($k['nama_model']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>

        <form method="GET" action="" class="col-span-1">
            <?php if(!empty($search)): ?>
                <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
            <?php endif; ?>
            <?php if(!empty($kategori_filter)): ?>
                <input type="hidden" name="kategori" value="<?= htmlspecialchars($kategori_filter) ?>">
            <?php endif; ?>
            <select name="mmu_id" onchange="this.form.submit()" class="w-full px-2 py-2 text-xs md:text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
                <option value="">Semua MMU</option>
                <?php foreach($mmus_list as $ml): ?>
                    <option value="<?= $ml['id'] ?>" <?= $mmu_filter == $ml['id'] ? 'selected' : '' ?>><?= htmlspecialchars($ml['nama_mmu']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>

        <?php if(!empty($kategori_filter) || !empty($search) || $mmu_filter > 0): ?>
            <a href="<?= BASE_URL ?>/admin/input_nilai_pilih.php" class="col-span-2 px-3 py-2 text-sm bg-gray-100 text-gray-600 rounded-xl hover:bg-gray-200 transition-colors flex items-center justify-center shrink-0">
                <i class="ph ph-x mr-1.5"></i> Reset
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">No</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">Nama Murid</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">Asal MMU</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">Kat & Juri</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">Status</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php $no = $offset + 1; foreach($penugasans as $p): ?>
                <tr class="hover:bg-gray-50/50 transition-colors <?= $p['status'] == 'sudah_dinilai' ? 'bg-gray-50/30' : '' ?>">
                    <td class="py-2.5 px-3 text-xs text-gray-600"><?= $no++ ?></td>
                    <td class="py-2.5 px-3">
                        <div class="font-medium text-gray-800 text-xs"><?= htmlspecialchars($p['nama_murid']) ?></div>
                        <div class="text-[10px] text-gray-400 font-mono mt-0.5">NIS: <?= htmlspecialchars($p['nis']) ?></div>
                    </td>
                    <td class="py-2.5 px-3 text-xs text-gray-600"><i class="ph ph-buildings mr-1 text-tosca"></i><?= htmlspecialchars($p['nama_mmu']) ?></td>
                    <td class="py-2.5 px-3">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-tosca/10 text-tosca border border-tosca/20 mb-1 block w-max">
                            <?= htmlspecialchars($p['nama_model']) ?>
                        </span>
                        <div class="text-[10px] text-gray-500"><i class="ph ph-gavel text-blue-500 mr-1"></i><?= htmlspecialchars($p['juri']) ?></div>
                    </td>
                    <td class="py-2.5 px-3">
                        <?php if($p['status'] == 'sudah_dinilai'): ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-green-100 text-green-800"><i class="ph ph-check-circle mr-1"></i>Selesai</span>
                        <?php else: ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-yellow-100 text-yellow-800"><i class="ph ph-clock mr-1"></i>Belum</span>
                        <?php endif; ?>
                    </td>
                    <td class="py-2.5 px-3 text-right">
                        <a href="<?= BASE_URL ?>/admin/input_nilai.php?id=<?= $p['penugasan_id'] ?>" class="inline-flex items-center px-2 py-1.5 border border-gray-200 rounded-lg text-xs font-medium <?= $p['status'] == 'sudah_dinilai' ? 'text-gray-600 bg-white hover:bg-gray-50' : 'text-white btn-primary' ?> transition-colors shadow-sm">
                            <i class="ph <?= $p['status'] == 'sudah_dinilai' ? 'ph-pencil-simple' : 'ph-pencil-simple-line' ?> mr-1"></i> <?= $p['status'] == 'sudah_dinilai' ? 'Edit' : 'Input' ?>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(count($penugasans) == 0): ?>
                <tr>
                    <td colspan="6" class="py-8 px-6 text-center text-gray-400">Data penugasan tidak ditemukan.</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php 
    require_once __DIR__ . '/../includes/pagination.php';
    $additional_params = [];
    if (!empty($search)) $additional_params['search'] = $search;
    if (!empty($kategori_filter)) $additional_params['kategori'] = $kategori_filter;
    if ($mmu_filter > 0) $additional_params['mmu_id'] = $mmu_filter;
    renderPagination($total_pages, $page, '', $additional_params);
    ?>
</div>

<?php if (isset($_GET['success_admin'])): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        Swal.fire({
            title: 'Berhasil!',
            text: 'Berhasil disimpan oleh Admin!',
            icon: 'success',
            confirmButtonText: 'OK',
            confirmButtonColor: '#267D7C'
        }).then(() => {
            const url = new URL(window.location.href);
            url.searchParams.delete('success_admin');
            window.history.replaceState({}, '', url);
        });
    });
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
