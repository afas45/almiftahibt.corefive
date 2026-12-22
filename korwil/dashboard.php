<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('korwil');
requireRolePermission($pdo, 'korwil.menu_dashboard');

$korwil = getKorwilName($pdo);

$total_mmu = 0;
$total_murid = 0;
$total_juri_korwil = 0;
$total_juri_terplot = 0;
$total_kuota = 0;
$murid_per_mmu = [];
$ringkasan_mmu = [];

if ($korwil !== '') {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM mmu WHERE korwil = ?");
    $stmt->execute([$korwil]);
    $total_mmu = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM murid mr
        JOIN mmu m ON mr.mmu_id = m.id
        WHERE m.korwil = ?
    ");
    $stmt->execute([$korwil]);
    $total_murid = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'juri' AND (korwil = ? OR alamat = ?)");
    $stmt->execute([$korwil, $korwil]);
    $total_juri_korwil = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COALESCE(SUM(kuota_juri), 0) FROM mmu WHERE korwil = ?");
    $stmt->execute([$korwil]);
    $total_kuota = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM kebutuhan_juri_detail kjd
        JOIN mmu m ON kjd.mmu_id = m.id
        WHERE m.korwil = ?
    ");
    $stmt->execute([$korwil]);
    $total_juri_terplot = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT m.nama_mmu, COUNT(mr.id) AS total
        FROM mmu m
        LEFT JOIN murid mr ON m.id = mr.mmu_id
        WHERE m.korwil = ?
        GROUP BY m.id, m.nama_mmu
        ORDER BY total DESC, m.nama_mmu ASC
        LIMIT 10
    ");
    $stmt->execute([$korwil]);
    $murid_per_mmu = $stmt->fetchAll();

    $stmt = $pdo->prepare("
        SELECT
            m.id,
            m.nama_mmu,
            m.ranting,
            m.kuota_juri,
            COUNT(DISTINCT mr.id) AS jumlah_murid,
            COUNT(DISTINCT kjd.juri_id) AS jumlah_terplot
        FROM mmu m
        LEFT JOIN murid mr ON m.id = mr.mmu_id
        LEFT JOIN kebutuhan_juri_detail kjd ON m.id = kjd.mmu_id
        WHERE m.korwil = ?
        GROUP BY m.id, m.nama_mmu, m.ranting, m.kuota_juri
        ORDER BY m.nama_mmu ASC
        LIMIT 10
    ");
    $stmt->execute([$korwil]);
    $ringkasan_mmu = $stmt->fetchAll();
}
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<!-- Page Header -->
<div class="page-header">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="page-title">Dashboard Korwil</h1>
            <p class="page-subtitle">
                Selamat datang, <strong><?= htmlspecialchars($_SESSION['nama_lengkap'] ?? $_SESSION['username'] ?? 'Korwil') ?></strong>.
                Berikut ringkasan data wilayah <?= $korwil !== '' ? '<strong>' . htmlspecialchars($korwil) . '</strong>' : 'Anda' ?>.
            </p>
        </div>
        <div class="flex items-center gap-2">
            <span class="badge badge-teal">
                <i class="ph ph-map-pin-area mr-1"></i> Korwil <?= $korwil !== '' ? htmlspecialchars($korwil) : 'Belum Diatur' ?>
            </span>
        </div>
    </div>
</div>

<?php if ($korwil === ''): ?>
<div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 flex items-start gap-3">
    <i class="ph ph-warning-circle text-red-500 text-xl mt-0.5"></i>
    <div class="text-sm text-red-700">
        <strong>Wilayah Korwil belum diatur.</strong> Hubungi Admin untuk mengisi kolom Korwil pada akun Anda agar data dapat ditampilkan.
    </div>
</div>
<?php endif; ?>

<!-- ===== 4 STAT CARDS ===== -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="stat-card bg-navy animate-in delay-1">
        <div class="stat-icon navy">
            <i class="ph ph-buildings"></i>
        </div>
        <div>
            <div class="stat-label">MMU di Korwil</div>
            <div class="stat-value"><?= $total_mmu ?></div>
            <div class="stat-change up"><i class="ph ph-map-pin"></i> Wilayah <?= htmlspecialchars($korwil ?: '-') ?></div>
        </div>
    </div>

    <div class="stat-card bg-teal animate-in delay-2">
        <div class="stat-icon teal">
            <i class="ph ph-users-three"></i>
        </div>
        <div>
            <div class="stat-label">Total Murid</div>
            <div class="stat-value"><?= $total_murid ?></div>
            <div class="stat-change up"><i class="ph ph-trend-up"></i> Peserta Ujian</div>
        </div>
    </div>

    <div class="stat-card bg-green animate-in delay-3">
        <div class="stat-icon green">
            <i class="ph ph-gavel"></i>
        </div>
        <div>
            <div class="stat-label">Juri Korwil</div>
            <div class="stat-value"><?= $total_juri_korwil ?></div>
            <div class="stat-change up"><i class="ph ph-user-plus"></i> Alamat <?= htmlspecialchars($korwil ?: '-') ?></div>
        </div>
    </div>

    <div class="stat-card bg-mint animate-in delay-4">
        <div class="stat-icon mint">
            <i class="ph ph-clipboard-text"></i>
        </div>
        <div>
            <div class="stat-label">Penugasan Juri</div>
            <div class="stat-value"><?= $total_juri_terplot ?> / <?= $total_kuota ?></div>
            <div class="stat-change <?= $total_juri_terplot >= $total_kuota ? 'up' : 'down' ?>">
                <i class="ph ph-check-square-offset"></i> Terplot / Kuota
            </div>
        </div>
    </div>
</div>

<!-- ===== CHART & QUICK ACTIONS ===== -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-6">
    <div class="panel animate-in delay-2">
        <div class="panel-header">
            <span class="panel-title"><i class="ph ph-chart-bar"></i> Murid per MMU (Korwil <?= htmlspecialchars($korwil ?: '-') ?>)</span>
            <a href="<?= BASE_URL ?>/korwil/mmu.php" class="panel-action">Detail <i class="ph ph-arrow-right"></i></a>
        </div>
        <div class="panel-body">
            <div class="chart-container">
                <canvas id="chartMuridKorwil"></canvas>
            </div>
        </div>
    </div>

    <div class="animate-in delay-3" style="border-radius:var(--radius-lg);padding:2rem;display:flex;flex-direction:column;justify-content:center;background:#1B4965;position:relative;overflow:hidden;box-shadow:0 4px 12px rgba(27,73,101,0.22);">
        <div style="position:absolute;right:-3rem;top:-3rem;width:10rem;height:10rem;border-radius:50%;background:rgba(123,228,149,0.1);"></div>
        <div style="position:absolute;right:2rem;bottom:-2rem;width:6rem;height:6rem;border-radius:50%;background:rgba(86,197,150,0.08);"></div>

        <div style="position:relative;z-index:1;">
            <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:1rem;">
                <div style="width:2.75rem;height:2.75rem;border-radius:0.75rem;background:rgba(255,255,255,0.15);display:flex;align-items:center;justify-content:center;">
                    <i class="ph ph-map-pin-area" style="font-size:1.25rem;color:white;"></i>
                </div>
                <div>
                    <span style="font-size:1.125rem;font-weight:800;color:#ffffff;display:block;line-height:1.2;">Kelola Wilayah <?= htmlspecialchars($korwil ?: '-') ?></span>
                    <span style="font-size:0.6875rem;color:rgba(207,244,210,0.75);">Data MMU, Juri & Penugasan Juri</span>
                </div>
            </div>
            <p style="font-size:0.8125rem;color:rgba(207,244,210,0.85);margin-bottom:1.5rem;line-height:1.65;">
                Tambahkan juri baru untuk korwil <strong><?= htmlspecialchars($korwil ?: '-') ?></strong> (alamat otomatis diisi nama korwil), lihat daftar MMU di wilayah Anda, dan atur kebutuhan serta penugasan juri per MMU.
            </p>
            <div style="display:flex;flex-wrap:wrap;gap:0.625rem;">
                <?php if (hasRolePermission($pdo, 'korwil.menu_mmu')): ?>
                <a href="<?= BASE_URL ?>/korwil/mmu.php" class="btn" style="background:white;color:#205072;font-weight:700;font-size:0.8125rem;padding:0.625rem 1.15rem;box-shadow:0 2px 8px rgba(0,0,0,0.15);">
                    <i class="ph ph-buildings"></i> Data MMU
                </a>
                <?php endif; ?>
                <?php if (hasRolePermission($pdo, 'korwil.menu_juri')): ?>
                <a href="<?= BASE_URL ?>/korwil/juri.php" class="btn" style="background:white;color:#205072;font-weight:700;font-size:0.8125rem;padding:0.625rem 1.15rem;box-shadow:0 2px 8px rgba(0,0,0,0.15);">
                    <i class="ph ph-gavel"></i> Data Juri
                </a>
                <?php endif; ?>
                <?php if (hasRolePermission($pdo, 'korwil.menu_penugasan')): ?>
                <a href="<?= BASE_URL ?>/korwil/kebutuhan_juri.php" class="btn" style="background:rgba(255,255,255,0.15);color:white;border:1px solid rgba(255,255,255,0.25);font-size:0.8125rem;padding:0.625rem 1.15rem;">
                    <i class="ph ph-clipboard-text"></i> Penugasan Juri
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ===== RINGKASAN MMU ===== -->
<div class="panel animate-in delay-4">
    <div class="panel-header">
        <span class="panel-title"><i class="ph ph-buildings"></i> Ringkasan MMU & Penugasan Juri Korwil</span>
        <?php if (hasRolePermission($pdo, 'korwil.menu_penugasan')): ?>
        <a href="<?= BASE_URL ?>/korwil/kebutuhan_juri.php" class="panel-action">Kelola Penugasan <i class="ph ph-arrow-right"></i></a>
        <?php endif; ?>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Nama MMU</th>
                    <th>Ranting</th>
                    <th style="text-align:center;">Jumlah Murid</th>
                    <th style="text-align:center;">Kuota Juri</th>
                    <th style="text-align:center;">Juri Terplot</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($ringkasan_mmu) > 0): ?>
                    <?php foreach ($ringkasan_mmu as $row): ?>
                    <tr>
                        <td style="font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($row['nama_mmu']) ?></td>
                        <td style="color:var(--text-secondary);"><?= htmlspecialchars($row['ranting'] ?: '-') ?></td>
                        <td style="text-align:center;font-weight:600;"><?= (int)$row['jumlah_murid'] ?></td>
                        <td style="text-align:center;"><span class="badge badge-teal"><?= (int)$row['kuota_juri'] ?></span></td>
                        <td style="text-align:center;">
                            <span class="badge <?= (int)$row['jumlah_terplot'] >= (int)$row['kuota_juri'] && (int)$row['kuota_juri'] > 0 ? 'badge-green' : 'badge-navy' ?>">
                                <?= (int)$row['jumlah_terplot'] ?> Juri
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="empty-state">
                            <i class="ph ph-buildings" style="font-size:2.5rem;display:block;margin-bottom:0.75rem;opacity:0.3;"></i>
                            <p style="font-weight:500;">Belum ada data MMU untuk korwil ini.</p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4/dist/chart.umd.min.js"></script>
<script>
Chart.defaults.font.family = "'Inter', sans-serif";
Chart.defaults.font.size = 12;
Chart.defaults.color = '#5a6a7e';

const ctxBar = document.getElementById('chartMuridKorwil');
if (ctxBar) {
    new Chart(ctxBar, {
        type: 'bar',
        data: {
            labels: <?= json_encode(array_column($murid_per_mmu, 'nama_mmu')) ?>,
            datasets: [{
                label: 'Jumlah Murid',
                data: <?= json_encode(array_map('intval', array_column($murid_per_mmu, 'total'))) ?>,
                backgroundColor: function(ctx) {
                    const gradient = ctx.chart.ctx.createLinearGradient(0, 0, 0, 280);
                    gradient.addColorStop(0, '#008C99');
                    gradient.addColorStop(1, '#0BB398');
                    return gradient;
                },
                borderRadius: 6,
                borderSkipped: false,
                barThickness: 28,
                maxBarThickness: 36,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { backgroundColor: '#004C63', padding: 12, cornerRadius: 8 }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: '#f0f0f0', drawBorder: false },
                    ticks: { precision: 0, font: { size: 11 } },
                    border: { display: false }
                },
                x: {
                    grid: { display: false },
                    ticks: { font: { size: 10 }, maxRotation: 45, minRotation: 0 },
                    border: { display: false }
                }
            }
        }
    });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
