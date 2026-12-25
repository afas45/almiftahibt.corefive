<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('juri');
requireRolePermission($pdo, 'juri.menu_input_nilai');
$juri_id = $_SESSION['user_id'];
$canCreateNilai     = hasRolePermission($pdo, 'juri.nilai_create');
$canEditNilai       = hasRolePermission($pdo, 'juri.nilai_edit');
$canExportPenugasan = hasRolePermission($pdo, 'juri.penugasan_export');

$search = $_GET['search'] ?? '';
$filter_mmu = $_GET['mmu'] ?? '';
$filter_kategori = $_GET['kategori'] ?? '';
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 50;
$offset = ($page - 1) * $per_page;

$where = "WHERE p.juri_id = ?";
$params = [$juri_id];

if ($search !== '') {
    $where .= " AND (m.nama_murid LIKE ? OR m.nis LIKE ? OR mmu.nama_mmu LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param]);
}

if ($filter_mmu !== '') {
    $where .= " AND m.mmu_id = ?";
    $params[] = (int)$filter_mmu;
}

if ($filter_kategori !== '') {
    $where .= " AND k.id = ?";
    $params[] = (int)$filter_kategori;
}

$stmt_count = $pdo->prepare("
    SELECT COUNT(*) 
    FROM penugasan p
    JOIN murid m ON p.murid_id = m.id
    JOIN mmu ON m.mmu_id = mmu.id
    JOIN kategori_ujian k ON p.kategori_ujian_id = k.id
    $where
");
$stmt_count->execute($params);
$total_data = $stmt_count->fetchColumn();
$total_pages = ceil($total_data / $per_page);

$stmt = $pdo->prepare("
    SELECT p.id as penugasan_id, p.status, m.nis, m.nama_murid, m.kelas, mmu.nama_mmu, k.nama_model, k.id as model_id
    FROM penugasan p
    JOIN murid m ON p.murid_id = m.id
    JOIN mmu ON m.mmu_id = mmu.id
    JOIN kategori_ujian k ON p.kategori_ujian_id = k.id
    $where
    ORDER BY p.status ASC, m.nama_murid ASC
    LIMIT $per_page OFFSET $offset
");
$stmt->execute($params);
$penugasans = $stmt->fetchAll();

if (isset($_GET['export']) && $_GET['export'] == 'plotting') {
    requireRolePermission($pdo, 'juri.penugasan_export');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=data_penugasan_juri_' . date('Ymd') . '.csv');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($output, ['No', 'Nama Murid', 'ID Murid', 'Jenis Kelamin', 'Asal MMU', 'Kategori Ujian', 'Status']);
    
    $stmt_export = $pdo->prepare("
        SELECT p.status, m.nis, m.nama_murid, m.jenis_kelamin, m.kelas, mmu.nama_mmu, k.nama_model
        FROM penugasan p
        JOIN murid m ON p.murid_id = m.id
        JOIN mmu ON m.mmu_id = mmu.id
        JOIN kategori_ujian k ON p.kategori_ujian_id = k.id
        $where
        ORDER BY p.status ASC, m.nama_murid ASC
    ");
    $stmt_export->execute($params);
    $rows = $stmt_export->fetchAll();
    $no = 1;
    foreach ($rows as $r) {
        $status = $r['status'] == 'sudah_dinilai' ? 'Selesai' : 'Belum Dinilai';
        $jk = $r['jenis_kelamin'] == 'L' ? 'Laki-laki' : ($r['jenis_kelamin'] == 'P' ? 'Perempuan' : '-');
        fputcsv($output, [$no++, $r['nama_murid'], $r['nis'], $jk, $r['nama_mmu'], $r['nama_model'], $status]);
    }
    fclose($output);
    exit;
}

$mmus_list = $pdo->query("SELECT id, nama_mmu FROM mmu ORDER BY nama_mmu")->fetchAll();
$kategoris = $pdo->query("SELECT id, nama_model FROM kategori_ujian ORDER BY id")->fetchAll();
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6">
    <h2 class="text-2xl font-bold text-gray-800">Daftar Penugasan Ujian</h2>
    <p class="text-gray-500">Pilih murid di bawah ini untuk mulai memberikan penilaian.</p>
</div>

<?php if(isset($_GET['success'])): ?>
<div class="mb-6 p-4 rounded-lg bg-green-50 border border-green-200 flex items-start">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700">Nilai berhasil disimpan.</p>
</div>
<?php endif; ?>

<!-- Toolbar Responsive & Hide/Show Logic -->
<div class="flex flex-col gap-2 mb-4 bg-white p-3 rounded-xl shadow-sm border border-gray-100">
    <div class="flex items-center gap-2 w-full">
        <form method="GET" action="" class="relative w-full md:max-w-md">
            <?php if($filter_mmu): ?><input type="hidden" name="mmu" value="<?= htmlspecialchars($filter_mmu) ?>"><?php endif; ?>
            <?php if($filter_kategori): ?><input type="hidden" name="kategori" value="<?= htmlspecialchars($filter_kategori) ?>"><?php endif; ?>
            <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari Murid atau MMU..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none transition-all">
        </form>
        <button type="button" onclick="document.getElementById('juri-action-buttons').classList.toggle('hidden')" class="px-3 py-2 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-700 shrink-0">
            <i class="ph ph-sliders-horizontal md:mr-1.5"></i> <span class="hidden md:inline">Filter & Aksi</span>
        </button>
    </div>

    <!-- Container hidden untuk filter lainnya -->
    <div id="juri-action-buttons" class="<?= ($filter_mmu !== '' || $filter_kategori !== '') ? '' : 'hidden' ?> flex flex-wrap items-center gap-2 mt-2 pt-2 border-t border-gray-100">
        <!-- Filter MMU -->
        <form method="GET" action="" class="flex items-center gap-2 flex-1 min-w-[150px]">
            <?php if($search): ?><input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>"><?php endif; ?>
            <?php if($filter_kategori): ?><input type="hidden" name="kategori" value="<?= htmlspecialchars($filter_kategori) ?>"><?php endif; ?>
            <select name="mmu" onchange="this.form.submit()" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
                <option value="">Semua MMU</option>
                <?php foreach($mmus_list as $ml): ?>
                    <option value="<?= $ml['id'] ?>" <?= $filter_mmu == $ml['id'] ? 'selected' : '' ?>><?= htmlspecialchars($ml['nama_mmu']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        
        <!-- Filter Kategori -->
        <form method="GET" action="" class="flex items-center gap-2 flex-1 min-w-[150px]">
            <?php if($search): ?><input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>"><?php endif; ?>
            <?php if($filter_mmu): ?><input type="hidden" name="mmu" value="<?= htmlspecialchars($filter_mmu) ?>"><?php endif; ?>
            <select name="kategori" onchange="this.form.submit()" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
                <option value="">Semua Kategori</option>
                <?php foreach($kategoris as $kt): ?>
                    <option value="<?= $kt['id'] ?>" <?= $filter_kategori == $kt['id'] ? 'selected' : '' ?>><?= htmlspecialchars($kt['nama_model']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        
        <?php if($search || $filter_mmu || $filter_kategori): ?>
        <a href="<?= BASE_URL ?>/juri/penugasan.php" class="px-3 py-2 text-sm bg-gray-100 text-gray-600 rounded-xl hover:bg-gray-200 transition-colors flex items-center shrink-0">
            <i class="ph ph-x mr-1.5"></i> Reset
        </a>
        <?php endif; ?>

        <?php if ($canExportPenugasan): ?>
        <?php 
        $export_params = ['export' => 'plotting'];
        if($search) $export_params['search'] = $search;
        if($filter_mmu) $export_params['mmu'] = $filter_mmu;
        if($filter_kategori) $export_params['kategori'] = $filter_kategori;
        $export_qs = http_build_query($export_params);
        ?>
        <a href="<?= BASE_URL ?>/juri/penugasan.php?<?= $export_qs ?>" class="px-3 py-2 text-sm border border-tosca text-tosca rounded-xl hover:bg-tosca/5 transition-colors flex items-center shrink-0">
            <i class="ph ph-download-simple mr-1.5"></i> Export CSV
        </a>
        <?php endif; ?>
    </div>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">Nama Murid</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">Asal MMU</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">Kategori</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">Status</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach($penugasans as $p): ?>
                <tr class="hover:bg-gray-50/50 transition-colors <?= $p['status'] == 'sudah_dinilai' ? 'bg-gray-50/30' : '' ?>">
                    <td class="py-2.5 px-3">
                        <div class="font-medium text-gray-800 text-xs"><?= htmlspecialchars($p['nama_murid']) ?></div>
                        <div class="text-[10px] text-gray-400 font-mono mt-0.5">NIS: <?= htmlspecialchars($p['nis']) ?></div>
                    </td>
                    <td class="py-2.5 px-3 text-xs text-gray-600"><i class="ph ph-buildings mr-1"></i><?= htmlspecialchars($p['nama_mmu']) ?></td>
                    <td class="py-2.5 px-3">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-tosca/10 text-tosca border border-tosca/20">
                            <?= htmlspecialchars($p['nama_model']) ?>
                        </span>
                    </td>
                    <td class="py-2.5 px-3">
                        <?php if($p['status'] == 'sudah_dinilai'): ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-green-100 text-green-800"><i class="ph ph-check-circle mr-1"></i>Selesai</span>
                        <?php else: ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-yellow-100 text-yellow-800"><i class="ph ph-clock mr-1"></i>Belum</span>
                        <?php endif; ?>
                    </td>
                    <td class="py-2.5 px-3 text-right">
                        <?php if($p['status'] == 'sudah_dinilai'): ?>
                            <?php if ($canEditNilai): ?>
                            <a href="<?= BASE_URL ?>/juri/input_nilai.php?id=<?= $p['penugasan_id'] ?>" class="inline-flex items-center px-3 py-1.5 border border-gray-200 rounded-lg text-sm font-medium text-gray-600 bg-white hover:bg-gray-50 transition-colors shadow-sm">
                                <i class="ph ph-pencil-simple mr-1.5"></i> Edit Nilai
                            </a>
                            <?php else: ?>
                            <span class="text-xs text-gray-400 italic">Hanya lihat</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php if ($canCreateNilai): ?>
                            <a href="<?= BASE_URL ?>/juri/input_nilai.php?id=<?= $p['penugasan_id'] ?>" class="inline-flex items-center px-4 py-1.5 rounded-lg text-sm font-medium text-white btn-primary shadow-sm">
                                <i class="ph ph-pencil-simple-line mr-1.5"></i> Nilai Sekarang
                            </a>
                            <?php else: ?>
                            <span class="text-xs text-gray-400 italic">Hanya lihat</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(count($penugasans) == 0): ?>
                <tr>
                    <td colspan="5" class="py-8 px-6 text-center text-gray-400">Anda belum memiliki penugasan untuk menilai ujian.</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    
    <?php 
    require_once __DIR__ . '/../includes/pagination.php';
    $additional_params = [];
    if ($search !== '') $additional_params['search'] = $search;
    if ($filter_mmu !== '') $additional_params['mmu'] = $filter_mmu;
    if ($filter_kategori !== '') $additional_params['kategori'] = $filter_kategori;
    renderPagination($total_pages, $page, '', $additional_params);
    ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
