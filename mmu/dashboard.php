<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('mmu');
requireRolePermission($pdo, 'mmu.menu_dashboard');

$mmu_id = getSessionMmuId($pdo);

// Stats
$total_murid = $pdo->prepare("SELECT COUNT(*) FROM murid WHERE mmu_id = ?");
$total_murid->execute([$mmu_id]);
$total_murid = $total_murid->fetchColumn();

$total_dinilai = $pdo->prepare("
    SELECT COUNT(DISTINCT m.id) FROM murid m
    JOIN penugasan pn ON m.id = pn.murid_id
    JOIN penilaian p ON pn.id = p.penugasan_id
    WHERE m.mmu_id = ?
");
$total_dinilai->execute([$mmu_id]);
$total_dinilai = $total_dinilai->fetchColumn();

$rata_nilai = $pdo->prepare("
    SELECT ROUND(AVG(p.nilai_akhir), 1) FROM murid m
    JOIN penugasan pn ON m.id = pn.murid_id
    JOIN penilaian p ON pn.id = p.penugasan_id
    WHERE m.mmu_id = ?
");
$rata_nilai->execute([$mmu_id]);
$rata_nilai = $rata_nilai->fetchColumn() ?: '0.0';

// Chart data: Nilai distribusi per Kategori for this MMU
$nilai_kategori_mmu = $pdo->prepare("
    SELECT k.nama_model, COUNT(p.id) as total, ROUND(AVG(p.nilai_akhir), 1) as rata
    FROM murid m
    JOIN penugasan pn ON m.id = pn.murid_id
    JOIN penilaian p ON pn.id = p.penugasan_id
    JOIN kategori_ujian k ON pn.kategori_ujian_id = k.id
    WHERE m.mmu_id = ?
    GROUP BY k.id, k.nama_model
    ORDER BY k.nama_model
");
$nilai_kategori_mmu->execute([$mmu_id]);
$nilai_kategori_mmu = $nilai_kategori_mmu->fetchAll();

// Recent grades
$recent_grades = $pdo->prepare("
    SELECT m.nama_murid, m.nis, k.nama_model, p.nilai_akhir, p.waktu_input
    FROM murid m
    JOIN penugasan pn ON m.id = pn.murid_id
    JOIN penilaian p ON pn.id = p.penugasan_id
    JOIN kategori_ujian k ON pn.kategori_ujian_id = k.id
    WHERE m.mmu_id = ?
    ORDER BY p.waktu_input DESC
    LIMIT 8
");
$recent_grades->execute([$mmu_id]);
$recent_grades = $recent_grades->fetchAll();
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<!-- Page Header -->
<div class="page-header">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="page-title">Dashboard MMU</h1>
            <p class="page-subtitle">Selamat datang kembali, <strong><?= htmlspecialchars($_SESSION['nama_lengkap'] ?? $_SESSION['username'] ?? 'User') ?></strong>.</p>
        </div>
        <div class="flex items-center gap-2">
            <span class="badge badge-green">
                <i class="ph ph-identification-badge mr-1"></i> MMU
            </span>
        </div>
    </div>
</div>

<!-- ===== 4 STAT CARDS ===== -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    
    <div class="stat-card bg-navy animate-in delay-1">
        <div class="stat-icon teal">
            <i class="ph ph-users-three"></i>
        </div>
        <div>
            <div class="stat-label">Total Murid</div>
            <div class="stat-value"><?= $total_murid ?></div>
            <div class="stat-change up"><i class="ph ph-trend-up"></i> Terdaftar</div>
        </div>
    </div>

    <div class="stat-card bg-teal animate-in delay-2">
        <div class="stat-icon green">
            <i class="ph ph-check-circle"></i>
        </div>
        <div>
            <div class="stat-label">Sudah Dinilai</div>
            <div class="stat-value"><?= $total_dinilai ?></div>
            <div class="stat-change up"><i class="ph ph-trend-up"></i> Murid</div>
        </div>
    </div>

    <div class="stat-card bg-green animate-in delay-3">
        <div class="stat-icon navy">
            <i class="ph ph-chart-line-up"></i>
        </div>
        <div>
            <div class="stat-label">Rata-rata Nilai</div>
            <div class="stat-value"><?= $rata_nilai ?></div>
            <div class="stat-change up"><i class="ph ph-trend-up"></i> Keseluruhan</div>
        </div>
    </div>

    <div class="stat-card bg-mint animate-in delay-4">
        <div class="stat-icon mint">
            <i class="ph ph-exam"></i>
        </div>
        <div>
            <div class="stat-label">Belum Dinilai</div>
            <div class="stat-value"><?= max(0, $total_murid - $total_dinilai) ?></div>
            <div class="stat-change down"><i class="ph ph-clock"></i> Menunggu</div>
        </div>
    </div>

</div>

<!-- ===== CHARTS ROW ===== -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-6">
    
    <!-- Chart: Rata-rata Nilai per Kategori (Bar) -->
    <div class="panel animate-in delay-2">
        <div class="panel-header">
            <span class="panel-title"><i class="ph ph-chart-bar"></i> Rata-rata Nilai per Kategori</span>
        </div>
        <div class="panel-body">
            <div class="chart-container">
                <canvas id="chartNilaiMMU"></canvas>
            </div>
        </div>
    </div>

    <!-- CTA Card -->
    <div class="animate-in delay-3" style="border-radius:var(--radius-lg);padding:2rem;display:flex;flex-direction:column;justify-content:center;background:#1B4965;position:relative;overflow:hidden;box-shadow:0 4px 12px rgba(27,73,101,0.22);">
        <!-- Decorative -->
        <div style="position:absolute;right:-3rem;top:-3rem;width:10rem;height:10rem;border-radius:50%;background:rgba(123,228,149,0.1);"></div>
        <div style="position:absolute;right:2rem;bottom:-2rem;width:6rem;height:6rem;border-radius:50%;background:rgba(86,197,150,0.08);"></div>
        <div style="position:absolute;left:-2rem;bottom:1rem;width:5rem;height:5rem;border-radius:50%;background:rgba(207,244,210,0.06);"></div>

        <div style="position:relative;z-index:1;">
            <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:1rem;">
                <div style="width:2.75rem;height:2.75rem;border-radius:0.75rem;background:rgba(255,255,255,0.15);display:flex;align-items:center;justify-content:center;">
                    <i class="ph ph-printer" style="font-size:1.25rem;color:white;"></i>
                </div>
                <div>
                    <span style="font-size:1.125rem;font-weight:800;color:#ffffff;display:block;line-height:1.2;">Persiapan Ujian</span>
                    <span style="font-size:0.6875rem;color:rgba(207,244,210,0.6);">Cetak form sebelum ujian</span>
                </div>
            </div>
            <p style="font-size:0.8125rem;color:rgba(207,244,210,0.8);margin-bottom:1.5rem;line-height:1.65;">
                Cetak form kolom kosong untuk penilaian Juri sebelum ujian dimulai. Formulir akan disiapkan sesuai dengan daftar murid Anda.
            </p>
            <div style="display:flex;flex-wrap:wrap;gap:0.625rem;">
                <?php if (hasRolePermission($pdo, 'mmu.menu_cetak')): ?>
                <a href="<?= BASE_URL ?>/mmu/cetak_kosong.php" class="btn" style="background:white;color:#205072;font-weight:700;font-size:0.8125rem;padding:0.625rem 1.25rem;box-shadow:0 2px 8px rgba(0,0,0,0.15);">
                    <i class="ph ph-printer"></i> Cetak Form
                </a>
                <?php endif; ?>
                <?php if (hasRolePermission($pdo, 'mmu.menu_murid')): ?>
                <a href="<?= BASE_URL ?>/mmu/murid.php" class="btn" style="background:rgba(255,255,255,0.15);color:white;border:1px solid rgba(255,255,255,0.25);font-size:0.8125rem;padding:0.625rem 1.25rem;">
                    <i class="ph ph-users-three"></i> Kelola Murid
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<!-- ===== DATA TABLE ===== -->
<div class="panel animate-in delay-4">
    <div class="panel-header">
        <span class="panel-title"><i class="ph ph-list-dashes"></i> Nilai Terbaru Murid Anda</span>
        <?php if (hasRolePermission($pdo, 'mmu.menu_rekap')): ?>
        <a href="<?= BASE_URL ?>/mmu/rekap.php" class="panel-action">Lihat Semua <i class="ph ph-arrow-right"></i></a>
        <?php endif; ?>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Nama Murid</th>
                    <th>NIS</th>
                    <th>Model Ujian</th>
                    <th>Tanggal</th>
                    <th style="text-align:right;">Nilai Akhir</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($recent_grades) > 0): ?>
                    <?php foreach ($recent_grades as $row): ?>
                    <tr>
                        <td style="font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($row['nama_murid']) ?></td>
                        <td style="font-family:'JetBrains Mono',monospace;font-size:0.75rem;color:var(--text-muted);"><?= htmlspecialchars($row['nis']) ?></td>
                        <td><span class="badge badge-teal"><?= htmlspecialchars($row['nama_model']) ?></span></td>
                        <td style="color:var(--text-muted);font-size:0.75rem;white-space:nowrap;"><?= date('d M Y, H:i', strtotime($row['waktu_input'])) ?></td>
                        <td style="text-align:right;font-weight:700;color:var(--teal);font-size:0.9375rem;"><?= number_format($row['nilai_akhir'], 1) ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="empty-state">
                            <i class="ph ph-clipboard-text" style="font-size:2.5rem;display:block;margin-bottom:0.75rem;opacity:0.3;"></i>
                            <p style="font-weight:500;">Belum ada nilai yang diinputkan untuk murid Anda.</p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4/dist/chart.umd.min.js"></script>
<script>
Chart.defaults.font.family = "'Inter', sans-serif";
Chart.defaults.font.size = 12;
Chart.defaults.color = '#5a6a7e';

const ctxMMU = document.getElementById('chartNilaiMMU');
if (ctxMMU) {
    const labels = <?= json_encode(array_column($nilai_kategori_mmu, 'nama_model')) ?>;
    const rata   = <?= json_encode(array_map('floatval', array_column($nilai_kategori_mmu, 'rata'))) ?>;
    
    new Chart(ctxMMU, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'Rata-rata Nilai',
                data: rata,
                backgroundColor: function(ctx) {
                    const g = ctx.chart.ctx.createLinearGradient(0, 0, 0, 260);
                    g.addColorStop(0, '#008C99');
                    g.addColorStop(1, '#00CC99');
                    return g;
                },
                borderRadius: 6,
                borderSkipped: false,
                barThickness: 32,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { backgroundColor: '#205072', padding: 12, cornerRadius: 8 }
            },
            scales: {
                y: { beginAtZero: true, max: 100, grid: { color: '#f0f0f0', drawBorder: false }, border: { display: false } },
                x: { grid: { display: false }, border: { display: false } }
            }
        }
    });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
