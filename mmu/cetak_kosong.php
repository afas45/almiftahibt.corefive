<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('mmu');
requireRolePermission($pdo, 'mmu.menu_cetak');
ensurePenugasanJuriSchema($pdo);
ensureKategoriUjianSchema($pdo);
$mmu_id = $_SESSION['mmu_id'];

$kategori_id     = isset($_GET['kategori_id']) ? (int)$_GET['kategori_id'] : 0;
$juri_id_filter  = isset($_GET['juri_id'])     ? (int)$_GET['juri_id']     : 0;
$kelas_filter    = trim($_GET['kelas'] ?? '');
$tanggal_filter  = trim($_GET['tanggal_ujian'] ?? '');
$filter_type     = $_GET['filter_type'] ?? 'mmu';
$tahun_pelajaran = trim($_GET['tahun_pelajaran'] ?? '1447-1448 H');
$judul_ujian     = trim($_GET['judul_ujian'] ?? 'IMDA I');

$kategoris = $pdo->query("SELECT id, nama_model FROM kategori_ujian ORDER BY id")->fetchAll();
$kelas_list = $pdo->prepare("SELECT DISTINCT m.kelas FROM murid m JOIN penugasan p ON m.id = p.murid_id WHERE m.mmu_id = ? AND m.kelas IS NOT NULL AND m.kelas != '' ORDER BY m.kelas ASC");
$kelas_list->execute([$mmu_id]);
$kelas_list = $kelas_list->fetchAll(PDO::FETCH_COLUMN);
$tanggal_list = getAvailableExamDates($pdo, $mmu_id);

$juris_mmu = $pdo->prepare("SELECT DISTINCT u.id, u.nama_lengkap FROM users u JOIN penugasan p ON u.id = p.juri_id JOIN murid m ON p.murid_id = m.id WHERE m.mmu_id = ? ORDER BY u.nama_lengkap");
$juris_mmu->execute([$mmu_id]);
$juris_mmu = $juris_mmu->fetchAll();

$mmu_info = $pdo->prepare("SELECT nama_mmu, ranting FROM mmu WHERE id = ?");
$mmu_info->execute([$mmu_id]);
$mmu_info = $mmu_info->fetch();
$nama_mmu = $mmu_info['nama_mmu'] ?? '';
$ranting_mmu = $mmu_info['ranting'] ?? '';
// Gabungkan nama MMU dan ranting: "A-01 Lebaksari"
$mmu_ranting_combined = trim($nama_mmu . ' ' . $ranting_mmu);

$murid_list = [];
$nama_juri_terpilih = '';

$do_generate = $kategori_id > 0 && (
    $filter_type === 'mmu' ||
    ($filter_type === 'juri'    && $juri_id_filter > 0) ||
    ($filter_type === 'kelas'   && $kelas_filter !== '') ||
    ($filter_type === 'tanggal' && $tanggal_filter !== '')
);

if ($do_generate) {
    $sql = "
        SELECT m.nis, m.nama_murid, m.kelas, m.jenis_kelamin,
               mmu.nama_mmu, mmu.ranting, k.nama_model, u.nama_lengkap as nama_juri
        FROM murid m
        JOIN penugasan p ON m.id = p.murid_id
        JOIN kategori_ujian k ON p.kategori_ujian_id = k.id
        JOIN mmu ON m.mmu_id = mmu.id
        JOIN users u ON p.juri_id = u.id
        WHERE m.mmu_id = ? AND p.kategori_ujian_id = ?
    ";
    $params = [$mmu_id, $kategori_id];

    if ($filter_type === 'juri' && $juri_id_filter > 0) {
        $sql .= " AND p.juri_id = ?";
        $params[] = $juri_id_filter;
    }
    if ($filter_type === 'kelas' && $kelas_filter !== '') {
        $sql .= " AND m.kelas = ?";
        $params[] = $kelas_filter;
    }
    if ($tanggal_filter !== '') {
        $dateClause = buildExamDateFilterClause($tanggal_filter, 'mmu');
        $sql .= $dateClause['sql'];
        $params = array_merge($params, $dateClause['params']);
    }
    $sql .= " ORDER BY m.jenis_kelamin ASC, m.nama_murid ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $murid_list = $stmt->fetchAll();

    if (!empty($murid_list)) $nama_juri_terpilih = $murid_list[0]['nama_juri'];
    if ($filter_type === 'juri' && $juri_id_filter > 0) {
        foreach($juris_mmu as $jj) {
            if ($jj['id'] == $juri_id_filter) { $nama_juri_terpilih = $jj['nama_lengkap']; break; }
        }
    }
}

// ============================================================
// Group murid per Juri agar setiap halaman cetak = 1 juri
// ============================================================
$grouped_sheets = [];
foreach ($murid_list as $m) {
    $key = $m['nama_juri']; // karena mmu_id sudah pasti 1, cukup group by juri
    if (!isset($grouped_sheets[$key])) {
        $grouped_sheets[$key] = [
            'nama_juri'    => $m['nama_juri'],
            'nama_mmu'     => $m['nama_mmu'],
            'ranting'      => $m['ranting'],
            'nama_model'   => $m['nama_model'],
            'kelas'        => $m['kelas'],
            'murids'       => [],
        ];
    }
    $grouped_sheets[$key]['murids'][] = $m;
    if ($grouped_sheets[$key]['kelas'] !== $m['kelas']) {
        $grouped_sheets[$key]['kelas'] = 'Campuran';
    }
}

?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between no-print">
    <div>
        <h2 class="text-2xl font-bold text-gray-800">Cetak Kolom Nilai</h2>
        <p class="text-gray-500">Generate lembar kolom nilai sesuai format resmi.</p>
    </div>
</div>

<div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100 mb-6 no-print">
    <form method="GET" action="" class="space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Tahun Pelajaran</label>
                <input type="text" name="tahun_pelajaran" value="<?= htmlspecialchars($tahun_pelajaran) ?>"
                       class="w-full px-3 py-1.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Judul Ujian</label>
                <input type="text" name="judul_ujian" value="<?= htmlspecialchars($judul_ujian) ?>"
                       class="w-full px-3 py-1.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Kategori Ujian</label>
                <select name="kategori_id" required class="w-full px-3 py-1.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm">
                    <option value="">-- Pilih Model --</option>
                    <?php foreach($kategoris as $k): ?>
                        <option value="<?= $k['id'] ?>" <?= $kategori_id == $k['id'] ? 'selected' : '' ?>><?= htmlspecialchars($k['nama_model']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Grup / Filter Data</label>
                <select name="filter_type" id="mmu_filter_type_select" onchange="toggleMMUFilters()" class="w-full px-3 py-1.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm font-medium">
                    <option value="mmu" <?= $filter_type=='mmu' ? 'selected' : '' ?>>Semua (Per MMU)</option>
                    <option value="juri" <?= $filter_type=='juri' ? 'selected' : '' ?>>Per Juri</option>
                    <option value="kelas" <?= $filter_type=='kelas' ? 'selected' : '' ?>>Per Kelas</option>
                    <option value="tanggal" <?= $filter_type=='tanggal' ? 'selected' : '' ?>>Per Tanggal Ujian</option>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 items-end pt-2 border-t border-gray-100">
            <div id="mmu-wrap-juri" class="<?= $filter_type=='juri' ? '' : 'hidden' ?>">
                <label class="block text-xs font-semibold text-gray-600 mb-1">Pilih Juri</label>
                <select name="juri_id" class="w-full px-3 py-1.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm">
                    <option value="">-- Pilih Juri --</option>
                    <?php foreach($juris_mmu as $jj): ?>
                        <option value="<?= $jj['id'] ?>" <?= $juri_id_filter == $jj['id'] ? 'selected' : '' ?>><?= htmlspecialchars($jj['nama_lengkap']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div id="mmu-wrap-kelas" class="<?= $filter_type=='kelas' ? '' : 'hidden' ?>">
                <label class="block text-xs font-semibold text-gray-600 mb-1">Pilih Kelas</label>
                <select name="kelas" class="w-full px-3 py-1.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm">
                    <option value="">-- Pilih Kelas --</option>
                    <?php foreach($kelas_list as $kl): ?>
                        <option value="<?= htmlspecialchars($kl) ?>" <?= $kelas_filter == $kl ? 'selected' : '' ?>>Kelas <?= htmlspecialchars($kl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div id="mmu-wrap-tanggal">
                <label class="block text-xs font-semibold text-gray-600 mb-1">
                    Tanggal Pelaksanaan Ujian <span id="mmu-tanggal-req-note" class="text-[11px] font-normal text-gray-400"><?= $filter_type === 'tanggal' ? '(Wajib)' : '(Opsional)' ?></span>
                </label>
                <select name="tanggal_ujian" id="mmu_tanggal_ujian_select" <?= $filter_type === 'tanggal' ? 'required' : '' ?> class="w-full px-3 py-1.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm">
                    <option value="">-- Semua Tanggal --</option>
                    <?php foreach($tanggal_list as $tgl): ?>
                        <option value="<?= htmlspecialchars($tgl) ?>" <?= $tanggal_filter === $tgl ? 'selected' : '' ?>><?= htmlspecialchars($tgl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Logo Kop (Opsional)</label>
                <div class="flex items-center gap-2">
                    <label class="cursor-pointer flex-1 flex items-center justify-between px-3 py-1.5 border border-dashed border-gray-300 rounded-xl hover:border-tosca hover:bg-tosca/5 transition-all text-xs text-gray-500">
                        <span id="logo-label" class="truncate">Pilih file logo...</span>
                        <i class="ph ph-upload-simple text-gray-400 text-base ml-2"></i>
                        <input type="file" id="logo-input" accept="image/*" class="hidden" onchange="previewLogo(this)">
                    </label>
                    <div id="logo-preview-wrap" class="hidden border border-gray-200 rounded-xl p-0.5 bg-gray-50">
                        <img id="logo-preview" src="" alt="Logo" class="h-8 w-auto object-contain rounded-lg">
                    </div>
                    <button type="button" id="btn-remove-logo" onclick="removeLogo()" class="hidden text-xs text-red-500 hover:underline"><i class="ph ph-trash text-base"></i></button>
                </div>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn-primary flex-1 py-1.5 px-3 rounded-xl shadow-md text-sm font-semibold whitespace-nowrap flex items-center justify-center">
                    <i class="ph ph-file-text mr-1.5 text-base"></i> Generate
                </button>
                <?php if(count($murid_list) > 0): ?>
                <button type="button" onclick="window.print()" class="py-1.5 px-3 rounded-xl shadow-md border border-gray-200 text-gray-700 hover:bg-gray-50 bg-white text-sm font-semibold whitespace-nowrap flex items-center justify-center">
                    <i class="ph ph-printer mr-1.5 text-base"></i> Cetak
                </button>
                <?php endif; ?>
            </div>
        </div>
    </form>
</div>

<?php if(count($grouped_sheets) > 0):
    // Determine paper mode from first sheet
    $first_sheet_key = array_key_first($grouped_sheets);
    $first_sheet = $grouped_sheets[$first_sheet_key];
    $model_name  = $first_sheet['nama_model'];
    $is_almiftah_3_fasal = isAlMiftah3Fasal($model_name);
    $is_almiftah = isAlMiftah10Soal($model_name);
    $is_kitab4 = ($model_name === 'Baca Kitab 4');

    if ($is_almiftah) {
        $judul_kolom = "KOLOM NILAI UJIAN AL-MIFTAH " . strtoupper($judul_ujian);
        $paper_mode  = "A4 Landscape";
        $paper_style = "width: 297mm; min-height: 210mm;";
    } elseif ($is_almiftah_3_fasal) {
        $judul_kolom = "KOLOM NILAI UJIAN AL-MIFTAH 3 FASAL " . strtoupper($judul_ujian);
        $paper_mode  = "A4 Portrait";
        $paper_style = "width: 210mm; min-height: 297mm;";
    } else {
        $judul_kolom = "KOLOM NILAI BACA KITAB " . strtoupper($judul_ujian);
        $paper_mode  = "A4 Portrait";
        $paper_style = "width: 210mm; min-height: 297mm;";
    }

    $total_murid = count($murid_list);
    $rows_per_page = $is_almiftah ? 20 : 25;

    // Count total pages across all sheets
    $total_pages_all = 0;
    foreach ($grouped_sheets as $k => $sheet_ref) {
        $sheet_pages = ceil(count($sheet_ref['murids']) / $rows_per_page);
        if ($sheet_pages < 1) $sheet_pages = 1;
        $grouped_sheets[$k]['total_pages'] = $sheet_pages;
        $total_pages_all += $sheet_pages;
    }

    $total_sheets = count($grouped_sheets);
?>

<!-- Print Action Bar (no-print) -->
<div class="mb-4 flex items-center justify-between no-print mx-auto" style="max-width: 800px;">
    <div class="flex items-center text-sm text-gray-500">
        <i class="ph ph-file-text text-tosca text-lg mr-2"></i>
        <span>Pratinjau: <strong><?= $paper_mode ?></strong> — <?= $total_murid ?> Peserta, <?= $total_sheets ?> Juri (<?= $total_pages_all ?> Halaman)</span>
    </div>
    <button type="button" onclick="window.print()" class="btn-primary px-6 py-2.5 rounded-xl shadow-lg font-bold flex items-center hover:scale-105 transition-all">
        <i class="ph ph-printer text-xl mr-2"></i> Cetak (<?= $paper_mode ?>)
    </button>
</div>

<!-- ====== PRINTABLE PAGES ====== -->
<div id="printable-area">
<?php
    $sheet_index = 0;
    foreach ($grouped_sheets as $sheet):
        $sheet_index++;
        $sheet_murids = $sheet['murids'];
        $sheet_total  = count($sheet_murids);
        $sheet_pages  = $sheet['total_pages'];

        $header_juri        = $sheet['nama_juri'];
        $header_mmu_ranting = trim($sheet['nama_mmu'] . ' ' . $sheet['ranting']);
        $header_kelas       = $sheet['kelas'];

        for($pg = 0; $pg < $sheet_pages; $pg++):
            $start_idx = $pg * $rows_per_page;
            $page_murids = array_slice($sheet_murids, $start_idx, $rows_per_page);
            $display_rows = max(count($page_murids), 5);
?>
<div class="print-page bg-white rounded-2xl shadow-xl border border-gray-200 mx-auto mb-6 print:mb-0 print:border-none print:shadow-none print:rounded-none" style="padding: 10mm 12mm; font-family: 'Aptos', 'Calibri', 'Segoe UI', sans-serif; <?= $paper_style ?>">

    <!-- HEADER -->
    <table style="width:100%; border-collapse:collapse; margin-bottom:2px;">
        <tr>
            <td style="width:40%; vertical-align:middle; padding-right:12px;">
                <div id="logo-container-<?= $pg ?>" class="logo-container" style="width:100%; max-width:260px; height:60px; border:1px dashed #bbb; border-radius:8px; display:flex; align-items:center; justify-content:flex-start; color:#aaa; font-size:12px;">
                    Tanpa Logo
                </div>
            </td>
            <td style="vertical-align:middle; text-align:right;">
                <div style="font-size:17px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; font-family:'Aptos','Calibri',sans-serif;"><?= htmlspecialchars($judul_kolom) ?></div>
                <div style="font-size:12px; margin-top:3px; font-family:'Aptos','Calibri',sans-serif;">Tahun Pelajaran <?= htmlspecialchars($tahun_pelajaran) ?></div>
            </td>
        </tr>
    </table>

    <hr style="border:1.5px solid #000; margin:6px 0 8px 0;">

    <!-- INFO HEADER -->
    <table style="width:100%; border-collapse:collapse; margin-bottom:8px; font-family:'Aptos','Calibri',sans-serif; font-size:12px;">
        <tr>
            <td style="width:1%; white-space:nowrap; padding:0 0 3px 0;"><strong>Nama Juri</strong></td>
            <td style="width:1%; white-space:nowrap; padding:0 2px 3px 0;"><strong>:</strong></td>
            <td style="padding-bottom:3px;">
                <span style="border-bottom:1.5px solid #000; padding:0 4px; font-weight:700; color:#000;"><?= htmlspecialchars($header_juri) ?></span>
            </td>
            <td style="width:1%; white-space:nowrap; padding:0 0 3px 16px;"><strong>Jumlah Hadir</strong></td>
            <td style="width:1%; white-space:nowrap; padding:0 2px 3px 0;"><strong>:</strong></td>
            <td style="width:110px; padding-bottom:3px;">_______________</td>
        </tr>
        <tr>
            <td style="width:1%; white-space:nowrap; padding:0 0 3px 0;"><strong>MMU Ranting</strong></td>
            <td style="width:1%; white-space:nowrap; padding:0 2px 3px 0;"><strong>:</strong></td>
            <td style="padding-bottom:3px;">
                <span style="border-bottom:1.5px solid #000; padding:0 4px; font-weight:700; color:#000;"><?= htmlspecialchars($header_mmu_ranting) ?></span>
            </td>
            <td style="width:1%; white-space:nowrap; padding:0 0 3px 16px;"><strong>Kelas</strong></td>
            <td style="width:1%; white-space:nowrap; padding:0 2px 3px 0;"><strong>:</strong></td>
            <td style="width:110px; padding-bottom:3px;">
                <span style="border-bottom:1.5px solid #000; padding:0 4px; font-weight:700; color:#000;"><?= htmlspecialchars($header_kelas) ?></span>
            </td>
        </tr>
    </table>

    <!-- DATA TABLE -->
    <?php if($is_almiftah): ?>
    <table class="data-table" style="width:100%; border-collapse:collapse; margin-bottom:6px;">
        <thead>
            <tr>
                <th rowspan="2" style="border:1px solid #000; padding:3px 4px; text-align:center; vertical-align:middle; width:24px;">NO</th>
                <th rowspan="2" style="border:1px solid #000; padding:3px 4px; text-align:center; vertical-align:middle; width:80px;">ID MURID</th>
                <th rowspan="2" style="border:1px solid #000; padding:3px 6px; text-align:center; vertical-align:middle; font-weight:700; width:250px;">NAMA LENGKAP</th>
                <th rowspan="2" style="border:1px solid #000; padding:3px 4px; text-align:center; vertical-align:middle; width:24px;">JK</th>
                <th rowspan="2" style="border:1px solid #000; padding:3px 3px; text-align:center; vertical-align:middle; width:46px; font-size:8px; line-height:1.2;">KODE<br>SOAL</th>
                <th colspan="10" style="border:1px solid #000; padding:2px; text-align:center; font-weight:700;">PERTANYAAN</th>
                <th rowspan="2" style="border:1px solid #000; padding:3px 4px; text-align:center; vertical-align:middle; width:56px;">JUMLAH</th>
                <th rowspan="2" style="border:1px solid #000; padding:3px 3px; text-align:center; vertical-align:middle; width:72px; font-size:8px; line-height:1.2;">KEHADIRAN<br>(H / A / I / S)</th>
            </tr>
            <tr>
                <?php for($i=1; $i<=10; $i++): ?>
                <th style="border:1px solid #000; padding:2px; text-align:center; width:20px;"><?= $i ?></th>
                <?php endfor; ?>
            </tr>
        </thead>
        <tbody>
            <?php for($row=0; $row<$display_rows; $row++):
                $m = $page_murids[$row] ?? null;
                $no = $start_idx + $row + 1;
            ?>
            <tr>
                <td style="border:1px solid #000; padding:4px 3px; text-align:center;"><?= $m ? $no : '' ?></td>
                <td style="border:1px solid #000; padding:4px 4px; text-align:center;"><?= $m ? htmlspecialchars($m['nis']) : '' ?></td>
                <?php
                    $nama_display = $m ? strtoupper($m['nama_murid']) : '';
                    $nama_len = mb_strlen($nama_display);
                    $nama_font_size = ($nama_len > 35) ? max(9, round(12 * 35 / $nama_len)) : 12;
                ?>
                <td style="border:1px solid #000; padding:4px 5px; font-weight:<?= $m ? '600' : 'normal' ?>; font-size:<?= $nama_font_size ?>px; overflow:hidden; white-space:nowrap;"><?= $m ? htmlspecialchars($nama_display) : '&nbsp;' ?></td>
                <td style="border:1px solid #000; padding:4px 3px; text-align:center; font-weight:700; color:#000;"><?= $m ? htmlspecialchars($m['jenis_kelamin'] ?: '') : '' ?></td>
                <td style="border:1px solid #000; padding:3px 1px;">&nbsp;</td>
                <?php for($i=1; $i<=10; $i++): ?>
                <td style="border:1px solid #000; padding:3px 1px;">&nbsp;</td>
                <?php endfor; ?>
                <td style="border:1px solid #000; padding:3px 1px;">&nbsp;</td>
                <td style="border:1px solid #000; padding:3px 3px;">&nbsp;</td>
            </tr>
            <?php endfor; ?>
        </tbody>
    </table>

    <?php else: ?>
    <?php $is_kitab4 = ($model_name === 'Baca Kitab 4'); ?>
    <table class="data-table" style="width:100%; border-collapse:collapse; margin-bottom:6px;">
        <thead>
            <tr>
                <th rowspan="2" style="border:1px solid #000; padding:3px 4px; text-align:center; vertical-align:middle; width:24px;">NO</th>
                <th rowspan="2" style="border:1px solid #000; padding:3px 4px; text-align:center; vertical-align:middle; width:72px;">ID MURID</th>
                <th rowspan="2" style="border:1px solid #000; padding:3px 6px; text-align:center; vertical-align:middle; font-weight:700; width:210px;">NAMA LENGKAP</th>
                <th rowspan="2" style="border:1px solid #000; padding:3px 4px; text-align:center; vertical-align:middle; width:24px;">J/K</th>
                <th rowspan="2" style="border:1px solid #000; padding:3px 3px; text-align:center; vertical-align:middle; width:44px; font-size:8px; line-height:1.2;">KODE<br>SOAL</th>
                <th colspan="<?= $is_kitab4 ? 2 : 3 ?>" style="border:1px solid #000; padding:2px; text-align:center; font-weight:700;">KESALAHAN</th>
                <th rowspan="2" style="border:1px solid #000; padding:3px 4px; text-align:center; vertical-align:middle; width:52px;">JUMLAH</th>
                <th rowspan="2" style="border:1px solid #000; padding:3px 3px; text-align:center; vertical-align:middle; width:72px; font-size:8px; line-height:1.2;">KEHADIRAN<br>(H / A / I / S)</th>
            </tr>
            <tr>
                <th style="border:1px solid #000; padding:2px 4px; text-align:center; width:60px;"><?= $is_almiftah_3_fasal ? 'BACA LAFADZ' : 'LAFADZ' ?></th>
                <?php if(!$is_kitab4): ?>
                <th style="border:1px solid #000; padding:2px 1px; text-align:center; width:70px; font-size:9px; letter-spacing:-0.5px;">KEDUDUKAN</th>
                <?php endif; ?>
                <th style="border:1px solid #000; padding:2px 4px; text-align:center; width:60px;"><?= $is_almiftah_3_fasal ? 'PERTANYAAN' : 'MAKNA' ?></th>
            </tr>
        </thead>
        <tbody>
            <?php for($row=0; $row<$display_rows; $row++):
                $m = $page_murids[$row] ?? null;
                $no = $start_idx + $row + 1;
            ?>
            <tr>
                <td style="border:1px solid #000; padding:4px 3px; text-align:center;"><?= $m ? $no : '' ?></td>
                <td style="border:1px solid #000; padding:4px 4px; text-align:center;"><?= $m ? htmlspecialchars($m['nis']) : '' ?></td>
                <?php
                    $nama_display_k = $m ? strtoupper($m['nama_murid']) : '';
                    $nama_len_k = mb_strlen($nama_display_k);
                    $nama_font_size_k = ($nama_len_k > 35) ? max(9, round(12 * 35 / $nama_len_k)) : 12;
                ?>
                <td style="border:1px solid #000; padding:4px 5px; font-weight:<?= $m ? '600' : 'normal' ?>; font-size:<?= $nama_font_size_k ?>px; overflow:hidden; white-space:nowrap;"><?= $m ? htmlspecialchars($nama_display_k) : '&nbsp;' ?></td>
                <td style="border:1px solid #000; padding:4px 3px; text-align:center; font-weight:700; color:#000;"><?= $m ? htmlspecialchars($m['jenis_kelamin'] ?: '') : '' ?></td>
                <td style="border:1px solid #000; padding:3px 1px;">&nbsp;</td>
                <td style="border:1px solid #000; padding:3px 1px;">&nbsp;</td>
                <?php if(!$is_kitab4): ?>
                <td style="border:1px solid #000; padding:3px 1px;">&nbsp;</td>
                <?php endif; ?>
                <td style="border:1px solid #000; padding:3px 1px;">&nbsp;</td>
                <td style="border:1px solid #000; padding:3px 1px;">&nbsp;</td>
                <td style="border:1px solid #000; padding:3px 3px;">&nbsp;</td>
            </tr>
            <?php endfor; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <!-- FOOTER -->
    <table style="width:100%; margin-top:6px; font-family:'Aptos','Calibri',sans-serif; font-size:11px;">
        <tr>
            <td colspan="2" style="padding-bottom:4px;">
                <strong>Tanggal Tes :</strong> ________________________________________
            </td>
        </tr>
        <tr>
            <td style="font-style:italic; vertical-align:bottom; width:60%;">
                <em>Ket; Menulis kesalahan dan jumlah hadir dengan Angka,</em>
            </td>
            <td style="text-align:center; font-weight:700; width:40%;">
                JURI TES<br><br><br>
                <span style="font-weight:400;">( ...................................... )</span>
            </td>
        </tr>
    </table>

    <div style="font-size:9px; text-align:right; color:#999; margin-top:4px; font-family:'Aptos',sans-serif;">Halaman <?= ($pg + 1) ?> / <?= $sheet_pages ?></div>

</div>
<?php endfor; // page loop ?>
<?php endforeach; // sheet loop ?>
</div>

<?php elseif($do_generate): ?>
<div class="bg-yellow-50 border border-yellow-200 text-yellow-800 p-6 rounded-xl text-center no-print">
    <i class="ph ph-warning-circle text-4xl mb-2 text-yellow-500"></i>
    <h3 class="text-lg font-bold">Data Kosong</h3>
    <p>Tidak ada murid yang ditemukan. Pastikan sudah ada penugasan untuk filter ini.</p>
</div>
<?php endif; ?>

<style>
@page {
    size: A4 <?= (isset($is_almiftah) && $is_almiftah) ? 'landscape' : 'portrait' ?>;
    margin: 0 !important;
}
@media print {
    .no-print, aside, header, nav, footer { display: none !important; }
    body, html, main, .flex-1, #main-content-area, .max-w-7xl { 
        height: auto !important; 
        overflow: visible !important; 
        display: block !important; 
        background: white !important;
        margin: 0 !important;
        padding: 0 !important;
    }
    .print-page {
        padding: 10mm 12mm !important;
        border: none !important;
        box-shadow: none !important;
        border-radius: 0 !important;
        width: 100% !important;
        height: auto !important;
        min-height: 100% !important;
        margin: 0 !important;
        page-break-after: always;
        page-break-inside: avoid;
    }
    .print-page:last-child { page-break-after: auto; }
    * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
}

/* Aptos Font & Shrink to Fit */
.print-page, .data-table, .data-table th, .data-table td {
    font-family: 'Aptos', 'Calibri', 'Segoe UI', sans-serif !important;
}
.print-page, .print-page * {
    color: #000 !important;
}
.print-page th {
    color: #000 !important;
}
.data-table {
    table-layout: fixed;
    word-wrap: break-word;
    overflow-wrap: break-word;
}
.data-table th, .data-table td {
    border: 1px solid #000 !important;
}
.data-table th {
    background: transparent !important;
    color: #000 !important;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}
.data-table thead {
    border-bottom: 2px solid #000 !important;
}
.data-table thead tr:last-child th,
.data-table thead tr:first-child th[rowspan="2"] {
    border-bottom: 2px solid #000 !important;
}
.data-table td {
    font-size: 10px;
    height: 26px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
</style>

<script>
function toggleMMUFilters() {
    const type = document.getElementById('mmu_filter_type_select').value;
    document.getElementById('mmu-wrap-juri').classList.toggle('hidden',  type !== 'juri');
    document.getElementById('mmu-wrap-kelas').classList.toggle('hidden', type !== 'kelas');

    const tglSel = document.getElementById('mmu_tanggal_ujian_select');
    const tglNote = document.getElementById('mmu-tanggal-req-note');
    if (tglSel) {
        tglSel.required = (type === 'tanggal');
    }
    if (tglNote) {
        tglNote.textContent = (type === 'tanggal') ? '(Wajib)' : '(Opsional)';
        tglNote.className = (type === 'tanggal') ? 'text-[11px] font-semibold text-red-500' : 'text-[11px] font-normal text-gray-400';
    }
}

function applyLogo(base64, filename) {
    document.querySelectorAll('.logo-container').forEach(lc => {
        lc.innerHTML = '<img src="'+base64+'" style="max-height:60px; max-width:250px; object-fit:contain; object-position:left;">';
        lc.style.border = 'none';
    });
    document.getElementById('logo-preview-wrap').classList.remove('hidden');
    document.getElementById('logo-preview').src = base64;
    document.getElementById('logo-label').textContent = filename;
    document.getElementById('btn-remove-logo').classList.remove('hidden');
}

function previewLogo(input) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        const reader = new FileReader();
        reader.onload = function(e) {
            const img = new Image();
            img.onload = function() {
                const canvas = document.createElement('canvas');
                const ctx = canvas.getContext('2d');
                const MAX_WIDTH = 300;
                const MAX_HEIGHT = 150;
                let width = img.width;
                let height = img.height;

                if (width > height) {
                    if (width > MAX_WIDTH) {
                        height *= MAX_WIDTH / width;
                        width = MAX_WIDTH;
                    }
                } else {
                    if (height > MAX_HEIGHT) {
                        width *= MAX_HEIGHT / height;
                        height = MAX_HEIGHT;
                    }
                }
                canvas.width = width;
                canvas.height = height;
                ctx.drawImage(img, 0, 0, width, height);
                const dataUrl = canvas.toDataURL('image/png', 0.8);

                try {
                    localStorage.setItem('savedKopLogo', dataUrl);
                    localStorage.setItem('savedKopLogoName', file.name);
                    applyLogo(dataUrl, file.name);
                } catch(err) {
                    alert('Gagal menyimpan logo. Logo mungkin terlalu besar.');
                }
            };
            img.src = e.target.result;
        };
        reader.readAsDataURL(file);
    }
}

function removeLogo() {
    localStorage.removeItem('savedKopLogo');
    localStorage.removeItem('savedKopLogoName');
    
    document.getElementById('logo-input').value = '';
    document.getElementById('logo-preview-wrap').classList.add('hidden');
    document.getElementById('logo-preview').src = '';
    document.getElementById('logo-label').textContent = 'Pilih file logo...';
    document.getElementById('btn-remove-logo').classList.add('hidden');
    document.querySelectorAll('.logo-container').forEach(lc => {
        lc.innerHTML = 'Tanpa Logo';
        lc.style.border = '1px dashed #bbb';
    });
}

document.addEventListener('DOMContentLoaded', () => {
    const saved = localStorage.getItem('savedKopLogo');
    const name = localStorage.getItem('savedKopLogoName') || 'Logo Tersimpan';
    if(saved) {
        applyLogo(saved, name);
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
