<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');

// Stats
$total_mmu   = $pdo->query("SELECT COUNT(*) FROM mmu")->fetchColumn();
$total_murid = $pdo->query("SELECT COUNT(*) FROM murid")->fetchColumn();
$total_juri  = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'juri'")->fetchColumn();
$total_penilaian = $pdo->query("SELECT COUNT(*) FROM penilaian")->fetchColumn();

// Chart data: Murid per MMU
$murid_per_mmu = $pdo->query("
    SELECT mm.nama_mmu, COUNT(m.id) as total
    FROM mmu mm
    LEFT JOIN murid m ON mm.id = m.mmu_id
    GROUP BY mm.id, mm.nama_mmu
    ORDER BY total DESC
    LIMIT 8
")->fetchAll();

// Chart data: Penilaian per Kategori
$nilai_per_kategori = $pdo->query("
    SELECT k.nama_model, COUNT(p.id) as total, ROUND(AVG(p.nilai_akhir),1) as rata
    FROM kategori_ujian k
    LEFT JOIN penugasan pn ON k.id = pn.kategori_ujian_id
    LEFT JOIN penilaian p ON pn.id = p.penugasan_id
    GROUP BY k.id, k.nama_model
    ORDER BY k.nama_model
")->fetchAll();

// Recent Assessments
$recent = $pdo->query("
    SELECT p.waktu_input, m.nama_murid, u.nama_lengkap as juri, k.nama_model, p.nilai_akhir
    FROM penilaian p
    JOIN penugasan pn ON p.penugasan_id = pn.id
    JOIN murid m ON pn.murid_id = m.id
    JOIN users u ON pn.juri_id = u.id
    JOIN kategori_ujian k ON pn.kategori_ujian_id = k.id
    ORDER BY p.waktu_input DESC LIMIT 8
")->fetchAll();
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<!-- Page Header -->
<div class="page-header">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="page-title">Dashboard</h1>
            <p class="page-subtitle">Selamat datang, <strong><?= htmlspecialchars($_SESSION['nama_lengkap'] ?? $_SESSION['username'] ?? 'Admin') ?></strong>. Berikut ringkasan sistem saat ini.</p>
        </div>
        <div class="flex items-center gap-2">
            <span class="badge badge-teal">
                <i class="ph ph-circle-wavy-check mr-1"></i> Admin
            </span>
        </div>
    </div>
</div>

<!-- ===== 4 STAT CARDS ===== -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    
    <div class="stat-card bg-navy animate-in delay-1">
        <div class="stat-icon navy">
            <i class="ph ph-buildings"></i>
        </div>
        <div>
            <div class="stat-label">Total Madrasah</div>
            <div class="stat-value"><?= $total_mmu ?></div>
            <div class="stat-change up"><i class="ph ph-trend-up"></i> MMU Terdaftar</div>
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
            <div class="stat-label">Juri Aktif</div>
            <div class="stat-value"><?= $total_juri ?></div>
            <div class="stat-change up"><i class="ph ph-trend-up"></i> Penguji</div>
        </div>
    </div>

    <div class="stat-card bg-mint animate-in delay-4">
        <div class="stat-icon mint">
            <i class="ph ph-clipboard-text"></i>
        </div>
        <div>
            <div class="stat-label">Total Penilaian</div>
            <div class="stat-value"><?= $total_penilaian ?></div>
            <div class="stat-change up"><i class="ph ph-trend-up"></i> Nilai Masuk</div>
        </div>
    </div>

</div>

<!-- ===== 2 CHARTS ROW ===== -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-6">
    
    <!-- Chart 1: Murid per MMU (Bar) -->
    <div class="panel animate-in delay-2">
        <div class="panel-header">
            <span class="panel-title"><i class="ph ph-chart-bar"></i> Murid per Madrasah</span>
            <a href="<?= BASE_URL ?>/admin/murid.php" class="panel-action">Detail <i class="ph ph-arrow-right"></i></a>
        </div>
        <div class="panel-body">
            <div class="chart-container">
                <canvas id="chartMuridPerMMU"></canvas>
            </div>
        </div>
    </div>

    <!-- Chart 2: Rata-rata Nilai per Kategori (Doughnut / Line) -->
    <div class="panel animate-in delay-3">
        <div class="panel-header">
            <span class="panel-title"><i class="ph ph-chart-pie-slice"></i> Rata-rata Nilai per Kategori</span>
            <a href="<?= BASE_URL ?>/admin/rekap.php" class="panel-action">Detail <i class="ph ph-arrow-right"></i></a>
        </div>
        <div class="panel-body">
            <div class="chart-container">
                <canvas id="chartNilaiKategori"></canvas>
            </div>
        </div>
    </div>

</div>

<!-- ===== DATA TABLE ===== -->
<div class="panel animate-in delay-4">
    <div class="panel-header">
        <span class="panel-title"><i class="ph ph-list-dashes"></i> Penilaian Terbaru</span>
        <a href="<?= BASE_URL ?>/admin/rekap.php" class="panel-action">Lihat Semua <i class="ph ph-arrow-right"></i></a>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Nama Murid</th>
                    <th>Model Ujian</th>
                    <th>Juri Penguji</th>
                    <th style="text-align:right;">Nilai Akhir</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($recent) > 0): ?>
                    <?php foreach ($recent as $row): ?>
                    <tr>
                        <td style="color:var(--text-muted);white-space:nowrap;font-size:0.75rem;"><?= date('d M Y, H:i', strtotime($row['waktu_input'])) ?></td>
                        <td style="font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($row['nama_murid']) ?></td>
                        <td><span class="badge badge-teal"><?= htmlspecialchars($row['nama_model']) ?></span></td>
                        <td style="color:var(--text-secondary);"><?= htmlspecialchars($row['juri']) ?></td>
                        <td style="text-align:right;font-weight:700;color:var(--teal);font-size:0.9375rem;"><?= number_format($row['nilai_akhir'], 1) ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="empty-state">
                            <i class="ph ph-clipboard-text" style="font-size:2.5rem;display:block;margin-bottom:0.75rem;opacity:0.3;"></i>
                            <p style="font-weight:500;">Belum ada data penilaian terbaru.</p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ===== CHART.JS ===== -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4/dist/chart.umd.min.js"></script>
<script>
// Color Palette
const NAVY   = '#004C63';
const TEAL   = '#008C99';
const GREEN  = '#0BB398';
const GREENL = '#00CC99';
const MINT   = '#FAF5D1';

// Shared defaults
Chart.defaults.font.family = "'Inter', sans-serif";
Chart.defaults.font.size = 12;
Chart.defaults.color = '#5a6a7e';

// ── Chart 1: Murid per MMU (Bar Chart) ──
const ctxBar = document.getElementById('chartMuridPerMMU');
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
                    gradient.addColorStop(0, TEAL);
                    gradient.addColorStop(1, GREEN);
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
                tooltip: {
                    backgroundColor: NAVY,
                    padding: 12,
                    cornerRadius: 8,
                    titleFont: { weight: '600' },
                }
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
                    ticks: {
                        font: { size: 10 },
                        maxRotation: 45,
                        minRotation: 0,
                        callback: function(value) {
                            let label = this.getLabelForValue(value);
                            return label.length > 12 ? label.substring(0, 12) + '…' : label;
                        }
                    },
                    border: { display: false }
                }
            }
        }
    });
}

// ── Chart 2: Nilai per Kategori (Doughnut Chart) ──
const ctxDoughnut = document.getElementById('chartNilaiKategori');
if (ctxDoughnut) {
    const kategoriLabels = <?= json_encode(array_column($nilai_per_kategori, 'nama_model')) ?>;
    const kategoriRata   = <?= json_encode(array_map('floatval', array_column($nilai_per_kategori, 'rata'))) ?>;
    const kategoriTotal  = <?= json_encode(array_map('intval', array_column($nilai_per_kategori, 'total'))) ?>;
    
    const doughnutColors = [NAVY, TEAL, GREEN, GREENL, MINT, '#a3e4d7', '#85c1e9', '#aed6f1'];

    new Chart(ctxDoughnut, {
        type: 'doughnut',
        data: {
            labels: kategoriLabels,
            datasets: [{
                data: kategoriTotal.map(v => v || 1),
                backgroundColor: doughnutColors.slice(0, kategoriLabels.length),
                borderWidth: 2,
                borderColor: '#fff',
                hoverOffset: 8,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '62%',
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        padding: 16,
                        usePointStyle: true,
                        pointStyleWidth: 10,
                        font: { size: 11, weight: '500' }
                    }
                },
                tooltip: {
                    backgroundColor: NAVY,
                    padding: 12,
                    cornerRadius: 8,
                    callbacks: {
                        label: function(ctx) {
                            const idx = ctx.dataIndex;
                            const rata = kategoriRata[idx] || 0;
                            return ` ${ctx.label}: ${kategoriTotal[idx]} penilaian (rata² ${rata})`;
                        }
                    }
                }
            }
        }
    });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
