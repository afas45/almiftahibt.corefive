<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('juri');
requireRolePermission($pdo, 'juri.menu_dashboard');
$juri_id = $_SESSION['user_id'];

// Get Juri stats
$total_tugas = $pdo->prepare("SELECT COUNT(*) FROM penugasan WHERE juri_id = ?");
$total_tugas->execute([$juri_id]);
$total_tugas = $total_tugas->fetchColumn();

$tugas_selesai = $pdo->prepare("SELECT COUNT(*) FROM penugasan WHERE juri_id = ? AND status = 'sudah_dinilai'");
$tugas_selesai->execute([$juri_id]);
$tugas_selesai = $tugas_selesai->fetchColumn();

$tugas_sisa = $total_tugas - $tugas_selesai;

// Progress percentage
$progress = $total_tugas > 0 ? round(($tugas_selesai / $total_tugas) * 100) : 0;

?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6">
    <h2 class="text-2xl font-bold text-gray-800">Dashboard Juri</h2>
    <p class="text-gray-500">Selamat datang kembali, <?= htmlspecialchars($_SESSION['nama_lengkap'] ?? $_SESSION['username'] ?? 'Juri') ?>. Mari kita mulai penilaian.</p>
</div>

<!-- Stats Card -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-6 mb-8">
    
    <div class="stat-card bg-navy animate-in delay-1">
        <div class="stat-icon">
            <i class="ph ph-clipboard-text"></i>
        </div>
        <div>
            <div class="stat-label">Total Penugasan</div>
            <div class="stat-value"><?= $total_tugas ?></div>
            <div class="stat-change up"><i class="ph ph-trend-up"></i> Seluruh Tugas</div>
        </div>
    </div>

    <div class="stat-card bg-teal animate-in delay-2">
        <div class="stat-icon">
            <i class="ph ph-check-circle"></i>
        </div>
        <div>
            <div class="stat-label">Selesai Dinilai</div>
            <div class="stat-value"><?= $tugas_selesai ?></div>
            <div class="stat-change up"><i class="ph ph-trend-up"></i> Telah Dinilai</div>
        </div>
    </div>

    <div class="stat-card bg-green animate-in delay-3">
        <div class="stat-icon">
            <i class="ph ph-clock"></i>
        </div>
        <div>
            <div class="stat-label">Belum Dinilai</div>
            <div class="stat-value"><?= $tugas_sisa ?></div>
            <div class="stat-change up"><i class="ph ph-trend-up"></i> Sisa Tugas</div>
        </div>
    </div>
</div>

<!-- Progress Bar Card -->
<div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100 mb-8">
    <div class="flex justify-between items-end mb-2">
        <h3 class="font-bold text-gray-800">Progres Penilaian</h3>
        <span class="text-sm font-medium text-tosca"><?= $progress ?>% Selesai</span>
    </div>
    <div class="w-full bg-gray-200 rounded-full h-2.5">
        <div class="bg-tosca h-2.5 rounded-full transition-all duration-1000 ease-out" style="width: <?= $progress ?>%"></div>
    </div>
    <?php if (hasRolePermission($pdo, 'juri.menu_input_nilai')): ?>
    <div class="mt-6 flex justify-end">
        <a href="<?= BASE_URL ?>/juri/penugasan.php" class="btn-primary px-6 py-2.5 rounded-xl text-sm font-medium shadow-md flex items-center">
            Mulai Menilai <i class="ph ph-arrow-right ml-2 text-lg"></i>
        </a>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
