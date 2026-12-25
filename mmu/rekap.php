<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('mmu');
requireRolePermission($pdo, 'mmu.menu_rekap');
$mmu_id = getSessionMmuId($pdo);

$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 50;
$offset = ($page - 1) * $per_page;

$stmt_count = $pdo->prepare("
    SELECT COUNT(*)
    FROM penilaian p
    JOIN penugasan pn ON p.penugasan_id = pn.id
    JOIN murid m ON pn.murid_id = m.id
    WHERE m.mmu_id = ?
");
$stmt_count->execute([$mmu_id]);
$total_data = $stmt_count->fetchColumn();
$total_pages = ceil($total_data / $per_page);

// Get graded students for this MMU
$stmt = $pdo->prepare("
    SELECT p.waktu_input, p.nilai_akhir, m.nis, m.nama_murid, m.kelas, k.nama_model, u.nama_lengkap as juri, s.isi_pesan as saran
    FROM penilaian p
    JOIN penugasan pn ON p.penugasan_id = pn.id
    JOIN murid m ON pn.murid_id = m.id
    JOIN kategori_ujian k ON pn.kategori_ujian_id = k.id
    JOIN users u ON pn.juri_id = u.id
    LEFT JOIN saran_kritik s ON s.user_id = u.id AND DATE(s.tanggal) = DATE(p.waktu_input)
    WHERE m.mmu_id = ?
    ORDER BY k.nama_model, p.nilai_akhir DESC
    LIMIT $per_page OFFSET $offset
");
$stmt->execute([$mmu_id]);
$rekaps = $stmt->fetchAll();

// Group by kategori for cleaner display
$grouped = [];
foreach($rekaps as $r) {
    $grouped[$r['nama_model']][] = $r;
}
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between no-print">
    <div>
        <h2 class="text-2xl font-bold text-gray-800">Rekap Hasil Ujian</h2>
        <p class="text-gray-500">Nilai akhir peserta ujian dari lembaga Anda.</p>
    </div>
    <div class="mt-4 md:mt-0">
        <button onclick="window.print()" class="btn-primary px-4 py-2 rounded-xl flex items-center font-medium shadow-md">
            <i class="ph ph-printer text-lg mr-2"></i> Cetak Rekapitulasi
        </button>
    </div>
</div>

<?php if(empty($grouped)): ?>
    <div class="bg-white p-8 rounded-2xl shadow-sm border border-gray-100 text-center">
        <div class="w-16 h-16 bg-gray-100 text-gray-400 rounded-full flex items-center justify-center mx-auto mb-4 text-3xl">
            <i class="ph ph-empty"></i>
        </div>
        <h3 class="text-lg font-bold text-gray-800">Belum Ada Data Nilai</h3>
        <p class="text-gray-500">Belum ada murid dari lembaga Anda yang dinilai oleh Juri.</p>
    </div>
<?php else: ?>

<div id="printable-area">
    <div class="hidden print:block text-center mb-8 border-b-2 border-black pb-4">
        <h1 class="text-2xl font-bold uppercase">Rekapitulasi Hasil Ujian</h1>
        <h2 class="text-xl font-semibold mt-1">Lembaga: <?= htmlspecialchars($_SESSION['nama_lengkap'] ?? $_SESSION['username'] ?? 'User') ?></h2>
    </div>

    <?php foreach($grouped as $kategori => $murids): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden mb-8 print:shadow-none print:border-none">
        <div class="px-6 py-4 bg-gradient-to-r from-tosca/10 to-transparent border-b border-gray-100 print:bg-white print:border-b-2 print:border-black">
            <h3 class="text-lg font-bold text-tosca flex items-center print:text-black">
                <i class="ph ph-books mr-2"></i> Kategori: <?= htmlspecialchars($kategori) ?>
            </h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse print-table">
                <thead>
                    <tr>
                        <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100 w-16 print:border-black">Rank</th>
                        <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100 print:border-black">Nama Murid</th>
                        <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100 print:border-black">NIS</th>
                        <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100 print:border-black">Juri Penilai</th>
                        <th class="py-2.5 px-4 bg-gray-50 font-medium text-gray-500 text-sm border-b border-gray-100 text-right print:border-black">Nilai Akhir</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php $rank = 1; foreach($murids as $m): ?>
                    <tr class="hover:bg-gray-50/50 transition-colors">
                        <td class="py-2.5 px-4 text-center print:border-black print:border">
                            <span class="<?= $rank <= 3 ? 'font-bold text-tosca print:text-black' : 'text-gray-500' ?>"><?= $rank ?></span>
                        </td>
                        <td class="py-2.5 px-4 font-medium text-gray-800 print:border-black print:border"><?= htmlspecialchars($m['nama_murid']) ?></td>
                        <td class="py-2.5 px-4 text-sm text-gray-600 font-mono print:border-black print:border"><?= htmlspecialchars($m['nis']) ?></td>
                        <td class="py-2.5 px-4 text-sm text-gray-600 print:border-black print:border"><?= htmlspecialchars($m['juri']) ?></td>
                        <td class="py-2.5 px-4 text-right font-bold text-gray-800 print:border-black print:border">
                            <?= round($m['nilai_akhir']) ?>
                        </td>
                    </tr>
                    <?php $rank++; endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<?php 
require_once __DIR__ . '/../includes/pagination.php';
renderPagination($total_pages, $page);
?>

<?php endif; ?>

<style>
@media print {
    .no-print, aside, header { display: none !important; }
    body { background-color: white; color: black; }
    .flex-1 { padding: 0 !important; margin: 0 !important; }
    .print-table th, .print-table td { border-color: black !important; }
    .print-table { border: 1px solid black; margin-bottom: 2rem; }
}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
