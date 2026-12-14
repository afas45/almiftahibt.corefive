<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$korwil_filter = isset($_GET['korwil']) ? trim($_GET['korwil']) : '';
$kategori_filter = isset($_GET['kategori_id']) ? (int)$_GET['kategori_id'] : 0;

$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

// Fetch options for filters
$korwil_list = $pdo->query("SELECT DISTINCT korwil FROM mmu WHERE korwil IS NOT NULL AND korwil != '' ORDER BY korwil ASC")->fetchAll(PDO::FETCH_COLUMN);
$kategori_list = $pdo->query("SELECT id, nama_model FROM kategori_ujian ORDER BY id ASC")->fetchAll();

// Build WHERE conditions
$conditions = [];
$params = [];

if (!empty($korwil_filter)) {
    $conditions[] = "mmu.korwil = ?";
    $params[] = $korwil_filter;
}

if (!empty($search)) {
    $conditions[] = "(mmu.nama_mmu LIKE ? OR mmu.korwil LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
}

// Additional condition for category filter inside penugasan join or main filter
$join_kategori_cond = "";
if ($kategori_filter > 0) {
    $join_kategori_cond = " AND pn.kategori_ujian_id = " . (int)$kategori_filter;
    // Also if filtering by category, we only want MMUs that have students/assignments in that category or show 0
}

$where_clause = !empty($conditions) ? "WHERE " . implode(" AND ", $conditions) : "";

// Count Total MMUs matching filters
$stmt_count = $pdo->prepare("SELECT COUNT(*) FROM mmu $where_clause");
$stmt_count->execute($params);
$total_data = $stmt_count->fetchColumn();
$total_pages = ceil($total_data / $per_page);

// Query Rekap Global MMU
$sql = "
    SELECT 
        mmu.id as mmu_id,
        mmu.nama_mmu,
        mmu.korwil,
        COUNT(DISTINCT m.id) as jumlah_peserta,
        COUNT(DISTINCT CASE WHEN pn.status = 'sudah_dinilai' THEN m.id END) as peserta_ikut,
        (COUNT(DISTINCT m.id) - COUNT(DISTINCT CASE WHEN pn.status = 'sudah_dinilai' THEN m.id END)) as peserta_tidak_ikut,
        GROUP_CONCAT(DISTINCT k.nama_model ORDER BY k.id SEPARATOR ', ') as kategori_ujian,
        AVG(p.nilai_akhir) as rata_rata
    FROM mmu
    LEFT JOIN murid m ON mmu.id = m.mmu_id
    LEFT JOIN penugasan pn ON m.id = pn.murid_id $join_kategori_cond
    LEFT JOIN kategori_ujian k ON pn.kategori_ujian_id = k.id
    LEFT JOIN penilaian p ON pn.id = p.penugasan_id
    $where_clause
    GROUP BY mmu.id
    ORDER BY rata_rata DESC, mmu.nama_mmu ASC
    LIMIT $per_page OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rekaps = $stmt->fetchAll();
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between no-print">
    <div>
        <h2 class="text-2xl font-bold text-gray-800">Rekapitulasi Global</h2>
        <p class="text-gray-500">Statistik dan peringkat rata-rata nilai antar Madrasah & Korwil.</p>
    </div>
    <div class="mt-4 md:mt-0 flex gap-2">
        <button onclick="window.print()" class="btn-primary px-4 py-2 rounded-xl flex items-center font-medium shadow-md">
            <i class="ph ph-printer text-lg mr-2"></i> Cetak Laporan
        </button>
    </div>
</div>

<!-- Filter Toolbar (no-print) -->
<div class="bg-white p-4 rounded-2xl shadow-sm border border-gray-100 mb-6 no-print">
    <form method="GET" action="" class="flex flex-wrap items-center gap-3">
        
        <!-- Search Input -->
        <div class="relative flex-1 min-w-[200px]">
            <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari Nama Madrasah atau Korwil..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none transition-all">
        </div>

        <!-- Filter Korwil -->
        <div class="min-w-[160px]">
            <select name="korwil" onchange="this.form.submit()" class="w-full px-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
                <option value="">-- Semua Korwil --</option>
                <?php foreach($korwil_list as $kw): ?>
                    <option value="<?= htmlspecialchars($kw) ?>" <?= $korwil_filter == $kw ? 'selected' : '' ?>><?= htmlspecialchars($kw) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Filter Kategori Ujian -->
        <div class="min-w-[180px]">
            <select name="kategori_id" onchange="this.form.submit()" class="w-full px-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
                <option value="">-- Semua Kategori Ujian --</option>
                <?php foreach($kategori_list as $kat): ?>
                    <option value="<?= $kat['id'] ?>" <?= $kategori_filter == $kat['id'] ? 'selected' : '' ?>><?= htmlspecialchars($kat['nama_model']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Reset Button -->
        <?php if(!empty($search) || !empty($korwil_filter) || $kategori_filter > 0): ?>
            <a href="<?= BASE_URL ?>/admin/rekap.php" class="px-3 py-2 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-600">
                <i class="ph ph-x mr-1.5"></i> Reset
            </a>
        <?php endif; ?>
    </form>
</div>

<!-- Table Card -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden print:shadow-none print:border-none" id="printable-area">
    
    <div class="hidden print:block text-center mb-6 border-b-2 border-black pb-4">
        <h1 class="text-2xl font-bold uppercase">Laporan Rekapitulasi Global Hasil Ujian</h1>
        <p class="text-sm">Tanggal Cetak: <?= date('d-m-Y H:i') ?></p>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse print-table">
            <thead>
                <tr class="bg-gray-50 border-b border-gray-100 print:bg-gray-200">
                    <th class="py-3.5 px-6 font-semibold text-gray-700 text-sm w-16 text-center print:border print:border-black">Rank</th>
                    <th class="py-3.5 px-6 font-semibold text-gray-700 text-sm print:border print:border-black">Nama Madrasah</th>
                    <th class="py-3.5 px-6 font-semibold text-gray-700 text-sm print:border print:border-black">Korwil</th>
                    <th class="py-3.5 px-6 font-semibold text-gray-700 text-sm text-center print:border print:border-black">Jumlah Peserta</th>
                    <th class="py-3.5 px-6 font-semibold text-gray-700 text-sm text-center print:border print:border-black">Peserta Ikut</th>
                    <th class="py-3.5 px-6 font-semibold text-gray-700 text-sm text-center print:border print:border-black">Peserta Tidak Ikut</th>
                    <th class="py-3.5 px-6 font-semibold text-gray-700 text-sm print:border print:border-black">Kategori Ujian</th>
                    <th class="py-3.5 px-6 font-semibold text-gray-700 text-sm text-right print:border print:border-black">Rata-rata</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php $rank = $offset + 1; foreach($rekaps as $r): ?>
                <tr class="hover:bg-gray-50/50 transition-colors">
                    <td class="py-4 px-6 text-center print:border print:border-black">
                        <?php if($rank == 1): ?>
                            <div class="w-7 h-7 rounded-full bg-yellow-100 text-yellow-600 flex items-center justify-center font-bold mx-auto border border-yellow-300 text-xs no-print">
                                <i class="ph ph-trophy"></i>
                            </div>
                            <span class="hidden print:inline font-bold">1</span>
                        <?php elseif($rank == 2): ?>
                            <div class="w-7 h-7 rounded-full bg-gray-100 text-gray-600 flex items-center justify-center font-bold mx-auto border border-gray-300 text-xs no-print">
                                2
                            </div>
                            <span class="hidden print:inline font-bold">2</span>
                        <?php elseif($rank == 3): ?>
                            <div class="w-7 h-7 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center font-bold mx-auto border border-amber-300 text-xs no-print">
                                3
                            </div>
                            <span class="hidden print:inline font-bold">3</span>
                        <?php else: ?>
                            <span class="font-medium text-gray-500"><?= $rank ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="py-4 px-6 font-semibold text-gray-800 print:border print:border-black">
                        <i class="ph ph-buildings text-tosca mr-2 no-print"></i><?= htmlspecialchars($r['nama_mmu']) ?>
                    </td>
                    <td class="py-4 px-6 text-sm text-gray-600 print:border print:border-black">
                        <?= htmlspecialchars($r['korwil'] ?: '-') ?>
                    </td>
                    <td class="py-4 px-6 text-center text-sm font-semibold text-gray-700 print:border print:border-black">
                        <?= number_format($r['jumlah_peserta']) ?>
                    </td>
                    <td class="py-4 px-6 text-center print:border print:border-black">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-800 print:bg-transparent print:text-black">
                            <?= number_format($r['peserta_ikut']) ?>
                        </span>
                    </td>
                    <td class="py-4 px-6 text-center print:border print:border-black">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $r['peserta_tidak_ikut'] > 0 ? 'bg-red-100 text-red-800' : 'bg-gray-100 text-gray-600' ?> print:bg-transparent print:text-black">
                            <?= number_format(max(0, $r['peserta_tidak_ikut'])) ?>
                        </span>
                    </td>
                    <td class="py-4 px-6 text-sm text-gray-600 print:border print:border-black">
                        <?php if($r['kategori_ujian']): ?>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-tosca/10 text-tosca border border-tosca/20 print:bg-transparent print:text-black print:border-0">
                                <?= htmlspecialchars($r['kategori_ujian']) ?>
                            </span>
                        <?php else: ?>
                            <span class="text-gray-400 text-xs">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="py-4 px-6 text-right print:border print:border-black">
                        <span class="font-bold text-base <?= ($r['rata_rata'] ?? 0) >= 80 ? 'text-green-600' : 'text-gray-800' ?>">
                            <?= $r['rata_rata'] !== null ? number_format($r['rata_rata'], 2) : '-' ?>
                        </span>
                    </td>
                </tr>
                <?php $rank++; endforeach; ?>
                <?php if(count($rekaps) == 0): ?>
                <tr>
                    <td colspan="8" class="py-8 px-6 text-center text-gray-400">Data rekapitulasi tidak ditemukan.</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="no-print">
        <?php 
        require_once __DIR__ . '/../includes/pagination.php';
        $additional_params = [];
        if (!empty($search)) $additional_params['search'] = $search;
        if (!empty($korwil_filter)) $additional_params['korwil'] = $korwil_filter;
        if ($kategori_filter > 0) $additional_params['kategori_id'] = $kategori_filter;
        renderPagination($total_pages, $page, '', $additional_params);
        ?>
    </div>
</div>

<style>
@media print {
    .no-print, aside, header, nav, footer { display: none !important; }
    body { background: white !important; margin: 0; padding: 10mm; }
    .print-table th, .print-table td { border: 1px solid #000 !important; }
}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
