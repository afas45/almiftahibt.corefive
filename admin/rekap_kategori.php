<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');
ensureKategoriUjianSchema($pdo);

$kategori_filter = isset($_GET['kategori_id']) ? (int)$_GET['kategori_id'] : 0;
$mmu_filter = isset($_GET['mmu_id']) ? (int)$_GET['mmu_id'] : 0;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 50;
$offset = ($page - 1) * $per_page;

$kategoris = $pdo->query("SELECT id, nama_model FROM kategori_ujian ORDER BY id")->fetchAll();
$mmus_list = $pdo->query("SELECT id, nama_mmu FROM mmu ORDER BY nama_mmu ASC")->fetchAll();

$conditions = [];
$params = [];

if ($kategori_filter > 0) {
    $conditions[] = "k.id = ?";
    $params[] = $kategori_filter;
}

if ($mmu_filter > 0) {
    $conditions[] = "mmu.id = ?";
    $params[] = $mmu_filter;
}

if (!empty($search)) {
    $conditions[] = "(m.nama_murid LIKE ? OR m.nis LIKE ? OR mmu.nama_mmu LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

$where_clause = !empty($conditions) ? "WHERE " . implode(" AND ", $conditions) : "";

$stmt_count = $pdo->prepare("
    SELECT COUNT(*)
    FROM penilaian p
    JOIN penugasan pn ON p.penugasan_id = pn.id
    JOIN murid m ON pn.murid_id = m.id
    JOIN mmu ON m.mmu_id = mmu.id
    JOIN kategori_ujian k ON pn.kategori_ujian_id = k.id
    $where_clause
");
$stmt_count->execute($params);
$total_data = $stmt_count->fetchColumn();
$total_pages = ceil($total_data / $per_page);

// Get graded students
$stmt = $pdo->prepare("
    SELECT p.waktu_input, p.nilai_akhir, m.nis, m.nama_murid, m.kelas, k.nama_model, u.nama_lengkap as juri, mmu.nama_mmu
    FROM penilaian p
    JOIN penugasan pn ON p.penugasan_id = pn.id
    JOIN murid m ON pn.murid_id = m.id
    JOIN mmu ON m.mmu_id = mmu.id
    JOIN kategori_ujian k ON pn.kategori_ujian_id = k.id
    JOIN users u ON pn.juri_id = u.id
    $where_clause
    ORDER BY k.nama_model ASC, mmu.nama_mmu ASC, p.nilai_akhir DESC
    LIMIT $per_page OFFSET $offset
");
$stmt->execute($params);
$rekaps = $stmt->fetchAll();

// Handle Export Excel
if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    $stmt_export = $pdo->prepare("
        SELECT p.waktu_input, p.nilai_akhir, m.nis, m.nama_murid, m.kelas, k.nama_model, u.nama_lengkap as juri, mmu.nama_mmu
        FROM penilaian p
        JOIN penugasan pn ON p.penugasan_id = pn.id
        JOIN murid m ON pn.murid_id = m.id
        JOIN mmu ON m.mmu_id = mmu.id
        JOIN kategori_ujian k ON pn.kategori_ujian_id = k.id
        JOIN users u ON pn.juri_id = u.id
        $where_clause
        ORDER BY k.nama_model ASC, mmu.nama_mmu ASC, p.nilai_akhir DESC
    ");
    $stmt_export->execute($params);
    $rekaps_export = $stmt_export->fetchAll();

    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="Rekap_Nilai_Kategori_' . date('Ymd_His') . '.xls"');
    
    echo "<table border='1'>";
    echo "<tr>
            <th>No</th>
            <th>NIS</th>
            <th>Nama Murid</th>
            <th>Asal MMU</th>
            <th>Kategori</th>
            <th>Juri Penilai</th>
            <th>Nilai Akhir</th>
          </tr>";
    
    $no = 1;
    foreach($rekaps_export as $m) {
        echo "<tr>";
        echo "<td>" . $no++ . "</td>";
        echo "<td>" . htmlspecialchars($m['nis']) . "</td>";
        echo "<td>" . htmlspecialchars($m['nama_murid']) . "</td>";
        echo "<td>" . htmlspecialchars($m['nama_mmu']) . "</td>";
        echo "<td>" . htmlspecialchars($m['nama_model']) . "</td>";
        echo "<td>" . htmlspecialchars($m['juri']) . "</td>";
        echo "<td>" . round($m['nilai_akhir']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    exit;
}
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between no-print">
    <div>
        <h2 class="text-2xl font-bold text-gray-800">Rekap Nilai Per Kategori</h2>
        <p class="text-gray-500">Nilai akhir peserta ujian, langsung menampilkan semua murid dan dapat difilter.</p>
    </div>
    <div class="mt-4 md:mt-0 flex gap-2">
        <button onclick="window.print()" class="btn-primary px-4 py-2 rounded-xl flex items-center font-medium shadow-md">
            <i class="ph ph-printer text-lg mr-2"></i> Cetak
        </button>
        <button onclick="exportExcel()" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-xl flex items-center font-medium shadow-md transition-colors">
            <i class="ph ph-file-xls text-lg mr-2"></i> Export Excel
        </button>
    </div>
</div>

<script>
function exportExcel() {
    const url = new URL(window.location.href);
    url.searchParams.set('export', 'excel');
    // Remove page limit for export if we want to export all, but here we export what is filtered
    // Actually, to export ALL filtered data, we shouldn't limit it by pagination in the export logic.
    // I will let it export the current page for now or we can redirect to a full export.
    window.location.href = url.toString();
}
</script>

<!-- Toolbar Filter & Search -->
<div class="flex flex-wrap items-center gap-3 mb-4 no-print">
    <form method="GET" action="" class="relative flex-1 min-w-[240px]">
        <?php if($kategori_filter > 0): ?>
            <input type="hidden" name="kategori_id" value="<?= $kategori_filter ?>">
        <?php endif; ?>
        <?php if($mmu_filter > 0): ?>
            <input type="hidden" name="mmu_id" value="<?= $mmu_filter ?>">
        <?php endif; ?>
        <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari Nama Murid, NIS, atau MMU..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none transition-all">
    </form>

    <form method="GET" action="" class="flex items-center gap-2">
        <?php if(!empty($search)): ?>
            <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
        <?php endif; ?>
        <?php if($mmu_filter > 0): ?>
            <input type="hidden" name="mmu_id" value="<?= $mmu_filter ?>">
        <?php endif; ?>
        <select name="kategori_id" onchange="this.form.submit()" class="px-4 py-2 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
            <option value="">Semua Kategori</option>
            <?php foreach($kategoris as $k): ?>
                <option value="<?= $k['id'] ?>" <?= $kategori_filter == $k['id'] ? 'selected' : '' ?>><?= htmlspecialchars($k['nama_model']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>

    <form method="GET" action="" class="flex items-center gap-2">
        <?php if(!empty($search)): ?>
            <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
        <?php endif; ?>
        <?php if($kategori_filter > 0): ?>
            <input type="hidden" name="kategori_id" value="<?= $kategori_filter ?>">
        <?php endif; ?>
        <select name="mmu_id" onchange="this.form.submit()" class="px-4 py-2 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
            <option value="">Semua MMU</option>
            <?php foreach($mmus_list as $ml): ?>
                <option value="<?= $ml['id'] ?>" <?= $mmu_filter == $ml['id'] ? 'selected' : '' ?>><?= htmlspecialchars($ml['nama_mmu']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>

    <?php if(!empty($search) || $kategori_filter > 0 || $mmu_filter > 0): ?>
        <a href="<?= BASE_URL ?>/admin/rekap_kategori.php" class="px-3 py-2 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-600">
            <i class="ph ph-x mr-1.5"></i> Reset
        </a>
    <?php endif; ?>
</div>

<?php if(empty($rekaps)): ?>
    <div class="bg-white p-8 rounded-2xl shadow-sm border border-gray-100 text-center">
        <div class="w-16 h-16 bg-gray-100 text-gray-400 rounded-full flex items-center justify-center mx-auto mb-4 text-3xl">
            <i class="ph ph-empty"></i>
        </div>
        <h3 class="text-lg font-bold text-gray-800">Belum Ada Data Nilai</h3>
        <p class="text-gray-500">Data nilai ujian belum tersedia atau tidak ditemukan berdasarkan filter.</p>
    </div>
<?php else: ?>

<div id="printable-area">
    <div class="hidden print:block text-center mb-8 border-b-2 border-black pb-4">
        <h1 class="text-2xl font-bold uppercase">Rekapitulasi Hasil Ujian Per Kategori</h1>
        <p class="text-sm">Tanggal Cetak: <?= date('d-m-Y H:i') ?></p>
        <?php if($kategori_filter > 0 || $mmu_filter > 0): ?>
            <p class="text-sm mt-1">
                Filter: 
                <?= $kategori_filter > 0 ? "Kategori ID: $kategori_filter" : "" ?>
                <?= $mmu_filter > 0 ? "MMU ID: $mmu_filter" : "" ?>
            </p>
        <?php endif; ?>
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden mb-8 print:shadow-none print:border-none">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse print-table">
                <thead>
                    <tr>
                        <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100 w-16 print:border-black">No</th>
                        <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100 print:border-black">NIS</th>
                        <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100 print:border-black">Nama Murid</th>
                        <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100 print:border-black">Asal MMU</th>
                        <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100 print:border-black">Kategori</th>
                        <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100 print:border-black">Juri Penilai</th>
                        <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100 text-right print:border-black">Nilai Akhir</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php $no = $offset + 1; foreach($rekaps as $m): ?>
                    <tr class="hover:bg-gray-50/50 transition-colors">
                        <td class="py-4 px-4 text-center text-sm text-gray-600 print:border-black print:border">
                            <?= $no++ ?>
                        </td>
                        <td class="py-4 px-4 text-sm text-gray-600 font-mono print:border-black print:border">
                            <?= htmlspecialchars($m['nis']) ?>
                        </td>
                        <td class="py-4 px-4 print:border-black print:border">
                            <div class="font-medium text-gray-800"><?= htmlspecialchars($m['nama_murid']) ?></div>
                        </td>
                        <td class="py-4 px-4 text-sm text-gray-600 print:border-black print:border">
                            <i class="ph ph-buildings mr-1 text-tosca no-print"></i><?= htmlspecialchars($m['nama_mmu']) ?>
                        </td>
                        <td class="py-4 px-4 print:border-black print:border">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-tosca/10 text-tosca border border-tosca/20 print:bg-transparent print:text-black print:border-0">
                                <?= htmlspecialchars($m['nama_model']) ?>
                            </span>
                        </td>
                        <td class="py-4 px-4 text-sm text-gray-600 print:border-black print:border">
                            <i class="ph ph-gavel text-blue-500 mr-1 no-print"></i><?= htmlspecialchars($m['juri']) ?>
                        </td>
                        <td class="py-4 px-4 text-right font-bold text-gray-800 print:border-black print:border text-lg">
                            <?= round($m['nilai_akhir']) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="no-print">
    <?php 
    require_once __DIR__ . '/../includes/pagination.php';
    $additional_params = [];
    if (!empty($search)) $additional_params['search'] = $search;
    if ($kategori_filter > 0) $additional_params['kategori_id'] = $kategori_filter;
    if ($mmu_filter > 0) $additional_params['mmu_id'] = $mmu_filter;
    renderPagination($total_pages, $page, '', $additional_params);
    ?>
</div>

<?php endif; ?>

<style>
@media print {
    .no-print, aside, header { display: none !important; }
    body { background-color: white; color: black; padding: 10mm; }
    .flex-1 { padding: 0 !important; margin: 0 !important; }
    .print-table th, .print-table td { border-color: black !important; }
    .print-table { border: 1px solid black; margin-bottom: 2rem; }
}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
