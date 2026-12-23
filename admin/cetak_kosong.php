<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/cetak_settings.php';

requireRole('admin');
ensurePenugasanJuriSchema($pdo);
ensureKategoriUjianSchema($pdo);
ensureCetakSettingsSchema($pdo);

// Simpan pengaturan Logo & Header (khusus Admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['save_kop', 'remove_logo'], true)) {
    $removeLogo = (($_POST['action'] ?? '') === 'remove_logo') || (($_POST['remove_logo'] ?? '') === '1');
    $saveRes = saveCetakSettings(
        $pdo,
        [
            'tahun_pelajaran' => $_POST['tahun_pelajaran'] ?? '',
            'judul_ujian'     => $_POST['judul_ujian'] ?? '',
            'sub_header'      => $_POST['sub_header'] ?? '',
        ],
        $_FILES['logo_file'] ?? null,
        $removeLogo,
        $_SESSION['user_id'] ?? null
    );

    $preserveKeys = ['filter_type', 'mmu_id', 'juri_id', 'kategori_id', 'kelas', 'tanggal_ujian'];
    $redirectParams = [];
    foreach ($preserveKeys as $pk) {
        if (isset($_GET[$pk]) && $_GET[$pk] !== '') {
            $redirectParams[$pk] = $_GET[$pk];
        }
    }
    if ($saveRes['ok']) {
        $redirectParams['kop_saved'] = $removeLogo ? 'logo_removed' : '1';
    } else {
        $redirectParams['kop_error'] = $saveRes['error'] ?? 'Gagal menyimpan pengaturan.';
    }
    header("Location: " . BASE_URL . "/admin/cetak_kosong.php?" . http_build_query($redirectParams));
    exit;
}

$cetakSettings   = getCetakSettings($pdo);
$filter_type     = $_GET['filter_type'] ?? 'mmu';
$mmu_id          = isset($_GET['mmu_id'])      ? (int)$_GET['mmu_id']      : 0;
$juri_id         = isset($_GET['juri_id'])     ? (int)$_GET['juri_id']     : 0;
$kategori_id     = isset($_GET['kategori_id']) ? (int)$_GET['kategori_id'] : 0;
$kelas_filter    = trim($_GET['kelas'] ?? '');
$tanggal_filter  = trim($_GET['tanggal_ujian'] ?? '');
$tahun_pelajaran = $cetakSettings['tahun_pelajaran'];
$judul_ujian     = $cetakSettings['judul_ujian'];

$mmus     = $pdo->query("SELECT id, nama_mmu, ranting FROM mmu ORDER BY nama_mmu ASC")->fetchAll();
$juris    = $pdo->query("SELECT id, nama_lengkap FROM users WHERE role='juri' ORDER BY nama_lengkap ASC")->fetchAll();
$kategoris= $pdo->query("SELECT id, nama_model FROM kategori_ujian ORDER BY id")->fetchAll();
$kelas_list = $pdo->query("SELECT DISTINCT kelas FROM murid WHERE kelas IS NOT NULL AND kelas != '' ORDER BY kelas ASC")->fetchAll(PDO::FETCH_COLUMN);
$tanggal_list = getAvailableExamDates($pdo);

$murid_list = [];
$nama_juri_terpilih = '';
$nama_mmu_terpilih  = '';
$ranting_terpilih   = '';

$do_generate = ($kategori_id > 0) && (
    ($filter_type === 'all') ||
    ($filter_type === 'mmu'      && $mmu_id > 0) ||
    ($filter_type === 'juri'     && $juri_id > 0) ||
    ($filter_type === 'juri_mmu' && $juri_id > 0 && $mmu_id > 0) ||
    ($filter_type === 'kelas'    && $kelas_filter !== '') ||
    ($filter_type === 'tanggal'  && $tanggal_filter !== '')
);

if ($do_generate) {
    if ($juri_id > 0) {
        $j = $pdo->prepare("SELECT nama_lengkap FROM users WHERE id = ?");
        $j->execute([$juri_id]);
        $nama_juri_terpilih = $j->fetchColumn() ?: '';
    }
    if ($mmu_id > 0) {
        $mm = $pdo->prepare("SELECT nama_mmu, ranting FROM mmu WHERE id = ?");
        $mm->execute([$mmu_id]);
        $mmrow = $mm->fetch();
        if ($mmrow) {
            $nama_mmu_terpilih = $mmrow['nama_mmu'];
            $ranting_terpilih  = $mmrow['ranting'];
        }
    }

    $sql_base = "
        SELECT m.nis, m.nama_murid, m.kelas, m.jenis_kelamin, mmu.nama_mmu, mmu.ranting,
               k.nama_model, u.nama_lengkap as nama_juri,
               m.mmu_id, p.juri_id
        FROM murid m
        JOIN penugasan p  ON m.id = p.murid_id
        JOIN kategori_ujian k ON p.kategori_ujian_id = k.id
        JOIN mmu ON m.mmu_id = mmu.id
        JOIN users u ON p.juri_id = u.id
        WHERE p.kategori_ujian_id = ?
    ";
    $params = [$kategori_id];

    if (($filter_type === 'mmu' || $filter_type === 'juri_mmu') && $mmu_id > 0) {
        $sql_base .= " AND m.mmu_id = ?";
        $params[] = $mmu_id;
    }
    if (($filter_type === 'juri' || $filter_type === 'juri_mmu') && $juri_id > 0) {
        $sql_base .= " AND p.juri_id = ?";
        $params[] = $juri_id;
    }
    if ($filter_type === 'kelas' && $kelas_filter !== '') {
        $sql_base .= " AND m.kelas = ?";
        $params[] = $kelas_filter;
    }
    if ($tanggal_filter !== '') {
        $dateClause = buildExamDateFilterClause($tanggal_filter, 'mmu');
        $sql_base .= $dateClause['sql'];
        $params = array_merge($params, $dateClause['params']);
    }

    $sql_base .= " ORDER BY mmu.nama_mmu ASC, u.nama_lengkap ASC, m.jenis_kelamin ASC, m.nama_murid ASC";

    $stmt = $pdo->prepare($sql_base);
    $stmt->execute($params);
    $murid_list = $stmt->fetchAll();
}

// Group by MMU and Juri so each gets its own sheet
$grouped_sheets = [];
foreach ($murid_list as $m) {
    $key = $m['mmu_id'] . '_' . $m['juri_id'];
    if (!isset($grouped_sheets[$key])) {
        $grouped_sheets[$key] = [
            'nama_mmu'     => $m['nama_mmu'],
            'ranting'      => $m['ranting'],
            'nama_juri'    => $m['nama_juri'],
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
        <p class="text-gray-500">Atur logo &amp; header kop resmi, lalu preview dan cetak lembar kolom nilai.</p>
    </div>
</div>

<?php if (isset($_GET['kop_saved'])): ?>
<div class="mb-4 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm no-print">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700 font-medium">
        <?= $_GET['kop_saved'] === 'logo_removed'
            ? 'Logo kop berhasil dihapus dan pengaturan header disimpan.'
            : 'Pengaturan logo dan header kop berhasil disimpan untuk seluruh user (Admin & Operator MMU).' ?>
    </p>
</div>
<?php endif; ?>

<?php if (isset($_GET['kop_error'])): ?>
<div class="mb-4 p-4 rounded-xl bg-red-50 border border-red-200 flex items-start shadow-sm no-print">
    <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-red-600 font-medium"><?= htmlspecialchars($_GET['kop_error']) ?></p>
</div>
<?php endif; ?>

<!-- Pengaturan Logo & Header (Khusus Admin) -->
<div class="bg-white p-4 rounded-2xl shadow-sm border border-gray-100 mb-4 no-print">
    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 mb-3 border-b border-gray-100">
        <div class="flex items-center gap-2">
            <span class="w-8 h-8 rounded-lg bg-navy/10 text-navy flex items-center justify-center">
                <i class="ph ph-stamp text-lg"></i>
            </span>
            <div>
                <h3 class="text-sm font-bold text-gray-800">Pengaturan Logo &amp; Header Kop</h3>
                <p class="text-xs text-gray-500">Tersimpan permanen di server dan otomatis dipakai di halaman cetak Admin &amp; Operator MMU.</p>
            </div>
        </div>
        <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-navy/10 text-navy">
            <i class="ph ph-shield-check mr-1"></i> Khusus Admin
        </span>
    </div>

    <?php
    $postQuery = http_build_query(array_filter([
        'filter_type'   => $filter_type !== '' ? $filter_type : null,
        'mmu_id'        => $mmu_id > 0 ? $mmu_id : null,
        'juri_id'       => $juri_id > 0 ? $juri_id : null,
        'kategori_id'   => $kategori_id > 0 ? $kategori_id : null,
        'kelas'         => $kelas_filter !== '' ? $kelas_filter : null,
        'tanggal_ujian' => $tanggal_filter !== '' ? $tanggal_filter : null,
    ]));
    $postActionUrl = BASE_URL . '/admin/cetak_kosong.php' . ($postQuery !== '' ? ('?' . $postQuery) : '');
    $hasSavedLogo = ($cetakSettings['logo_data'] !== '');
    ?>
    <form method="POST" action="<?= htmlspecialchars($postActionUrl) ?>" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
        <input type="hidden" name="action" value="save_kop">
        <div class="flex-1 min-w-[150px]">
            <label class="block text-xs font-semibold text-gray-600 mb-1">Tahun Pelajaran</label>
            <input type="text" name="tahun_pelajaran" required value="<?= htmlspecialchars($cetakSettings['tahun_pelajaran']) ?>"
                   class="w-full px-3 py-1.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm">
        </div>
        <div class="flex-1 min-w-[150px]">
            <label class="block text-xs font-semibold text-gray-600 mb-1">Judul Ujian</label>
            <input type="text" name="judul_ujian" required value="<?= htmlspecialchars($cetakSettings['judul_ujian']) ?>"
                   class="w-full px-3 py-1.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm">
        </div>
        <div class="flex-1 min-w-[180px]">
            <label class="block text-xs font-semibold text-gray-600 mb-1">Keterangan Header (Opsional)</label>
            <input type="text" name="sub_header" value="<?= htmlspecialchars($cetakSettings['sub_header']) ?>"
                   placeholder="Contoh: Panitia Ujian Daerah"
                   class="w-full px-3 py-1.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm">
        </div>
        <div class="flex-1 min-w-[220px]">
            <label class="block text-xs font-semibold text-gray-600 mb-1">Logo Kop (PNG/JPG/WebP, Maks. 2MB)</label>
            <div class="flex items-center gap-2">
                <label class="cursor-pointer flex-1 flex items-center justify-between px-3 py-1.5 border border-dashed border-gray-300 rounded-xl hover:border-tosca hover:bg-tosca/5 transition-all text-xs text-gray-500">
                    <span id="logo-label" class="truncate"><?= $hasSavedLogo ? htmlspecialchars($cetakSettings['logo_name'] ?: 'Logo Tersimpan') : 'Pilih file logo...' ?></span>
                    <i class="ph ph-upload-simple text-gray-400 text-base ml-2"></i>
                    <input type="file" name="logo_file" id="logo-input" accept="image/png,image/jpeg,image/gif,image/webp" class="hidden" onchange="previewLogo(this)">
                </label>
                <div id="logo-preview-wrap" class="<?= $hasSavedLogo ? '' : 'hidden' ?> border border-gray-200 rounded-xl p-0.5 bg-gray-50 shrink-0">
                    <img id="logo-preview" src="<?= $hasSavedLogo ? htmlspecialchars($cetakSettings['logo_data']) : '' ?>" alt="Logo" class="h-8 w-auto object-contain rounded-lg">
                </div>
                <?php if ($hasSavedLogo): ?>
                <button type="submit" name="remove_logo" value="1" onclick="return confirm('Hapus logo kop yang tersimpan?');" class="px-2.5 py-1.5 rounded-xl text-xs font-semibold text-red-600 bg-red-50 hover:bg-red-100 border border-red-200 transition-colors shrink-0" title="Hapus Logo Tersimpan">
                    <i class="ph ph-trash text-base"></i>
                </button>
                <?php endif; ?>
            </div>
        </div>
        <div class="flex gap-2 w-full sm:w-auto">
            <button type="submit" class="px-4 py-1.5 rounded-xl shadow-md bg-navy text-white hover:bg-navy/90 text-sm font-semibold whitespace-nowrap flex items-center justify-center transition-colors">
                <i class="ph ph-floppy-disk mr-1.5 text-base"></i> Simpan Pengaturan
            </button>
        </div>
    </form>
</div>

<!-- Panel Filter (no-print) -->
<div class="bg-white p-4 rounded-2xl shadow-sm border border-gray-100 mb-6 no-print">
    <form method="GET" action="" id="form-filter" class="flex flex-col gap-3">
        <div class="flex flex-wrap items-end gap-3">
            <div class="flex-1 min-w-[160px]">
                <label class="block text-xs font-semibold text-gray-600 mb-1">Kategori Ujian</label>
                <select name="kategori_id" required class="w-full px-3 py-1.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm">
                    <option value="">-- Pilih Kategori --</option>
                    <?php foreach($kategoris as $k): ?>
                        <option value="<?= $k['id'] ?>" <?= $kategori_id == $k['id'] ? 'selected' : '' ?>><?= htmlspecialchars($k['nama_model']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="flex-1 min-w-[160px]">
                <label class="block text-xs font-semibold text-gray-600 mb-1">Grup / Filter Data</label>
                <select name="filter_type" id="filter_type_select" onchange="toggleFilters()" class="w-full px-3 py-1.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm font-medium">
                    <option value="all" <?= $filter_type=='all' ? 'selected' : '' ?>>Semua MMU</option>
                    <option value="mmu" <?= $filter_type=='mmu' ? 'selected' : '' ?>>Per MMU</option>
                    <option value="juri" <?= $filter_type=='juri' ? 'selected' : '' ?>>Per Juri</option>
                    <option value="juri_mmu" <?= $filter_type=='juri_mmu' ? 'selected' : '' ?>>Juri + MMU</option>
                    <option value="kelas" <?= $filter_type=='kelas' ? 'selected' : '' ?>>Per Kelas</option>
                    <option value="tanggal" <?= $filter_type=='tanggal' ? 'selected' : '' ?>>Per Tanggal Ujian</option>
                </select>
            </div>
            <div id="wrap-mmu" class="<?= in_array($filter_type, ['mmu','juri_mmu']) ? '' : 'hidden' ?> flex-1 min-w-[150px]">
                <label class="block text-xs font-semibold text-gray-600 mb-1">Pilih Lembaga (MMU)</label>
                <select name="mmu_id" class="w-full px-3 py-1.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm">
                    <option value="">-- Pilih MMU --</option>
                    <?php foreach($mmus as $m): ?>
                        <option value="<?= $m['id'] ?>" <?= $mmu_id == $m['id'] ? 'selected' : '' ?>><?= htmlspecialchars($m['nama_mmu']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div id="wrap-juri" class="<?= in_array($filter_type, ['juri','juri_mmu']) ? '' : 'hidden' ?> flex-1 min-w-[150px]">
                <label class="block text-xs font-semibold text-gray-600 mb-1">Pilih Juri</label>
                <select name="juri_id" class="w-full px-3 py-1.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm">
                    <option value="">-- Pilih Juri --</option>
                    <?php foreach($juris as $j): ?>
                        <option value="<?= $j['id'] ?>" <?= $juri_id == $j['id'] ? 'selected' : '' ?>><?= htmlspecialchars($j['nama_lengkap']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div id="wrap-kelas" class="<?= $filter_type=='kelas' ? '' : 'hidden' ?> flex-1 min-w-[140px]">
                <label class="block text-xs font-semibold text-gray-600 mb-1">Pilih Kelas</label>
                <select name="kelas" class="w-full px-3 py-1.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm">
                    <option value="">-- Pilih Kelas --</option>
                    <?php foreach($kelas_list as $kl): ?>
                        <option value="<?= htmlspecialchars($kl) ?>" <?= $kelas_filter == $kl ? 'selected' : '' ?>>Kelas <?= htmlspecialchars($kl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div id="wrap-tanggal" class="flex-1 min-w-[190px]">
                <label class="block text-xs font-semibold text-gray-600 mb-1">
                    Tanggal Pelaksanaan Ujian <span id="tanggal-req-note" class="text-[11px] font-normal text-gray-400"><?= $filter_type === 'tanggal' ? '(Wajib)' : '(Opsional)' ?></span>
                </label>
                <select name="tanggal_ujian" id="tanggal_ujian_select" <?= $filter_type === 'tanggal' ? 'required' : '' ?> class="w-full px-3 py-1.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm">
                    <option value="">-- Semua Tanggal --</option>
                    <?php foreach($tanggal_list as $tgl): ?>
                        <option value="<?= htmlspecialchars($tgl) ?>" <?= $tanggal_filter === $tgl ? 'selected' : '' ?>><?= htmlspecialchars($tgl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="flex gap-2 w-full sm:w-auto mt-2 sm:mt-0">
                <button type="submit" class="btn-primary flex-1 sm:flex-none py-1.5 px-4 rounded-xl shadow-md text-sm font-semibold whitespace-nowrap flex items-center justify-center">
                    <i class="ph ph-eye mr-1.5 text-base"></i> Preview
                </button>
                <?php if(count($murid_list) > 0): ?>
                <button type="button" onclick="window.print()" class="py-1.5 px-3 rounded-xl shadow-md border border-gray-200 text-gray-700 hover:bg-gray-50 bg-white text-sm font-semibold whitespace-nowrap flex items-center justify-center flex-1 sm:flex-none">
                    <i class="ph ph-printer mr-1.5 text-base"></i> Cetak
                </button>
                <?php endif; ?>
            </div>
        </div>
    </form>
</div>

<?php if(count($grouped_sheets) > 0):
    $first_sheet_key = array_key_first($grouped_sheets);
    $model_name  = $grouped_sheets[$first_sheet_key]['nama_model'];
    $is_almiftah_3_fasal = isAlMiftah3Fasal($model_name);
    $is_almiftah = isAlMiftah10Soal($model_name);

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

    $total_murid   = count($murid_list);
    $rows_per_page = $is_almiftah ? 20 : 25;

    $total_pages_all = 0;
    foreach ($grouped_sheets as $k => $sheet) {
        // tentukan rows_per_page per sheet berdasarkan model-nya
        $sheet_model         = $sheet['nama_model'];
        $sheet_is_3_fasal    = isAlMiftah3Fasal($sheet_model);
        $sheet_is_almiftah   = isAlMiftah10Soal($sheet_model);
        $sheet_rows          = $sheet_is_almiftah ? 20 : 25;
        $sheet_pages         = (int) ceil(count($sheet['murids']) / $sheet_rows);
        if ($sheet_pages < 1) $sheet_pages = 1;
        $grouped_sheets[$k]['total_pages']    = $sheet_pages;
        $grouped_sheets[$k]['rows_per_page']  = $sheet_rows;
        $grouped_sheets[$k]['is_almiftah']    = $sheet_is_almiftah;
        $grouped_sheets[$k]['is_3_fasal']     = $sheet_is_3_fasal;
        $total_pages_all += $sheet_pages;
    }
    
    $total_sheets = count($grouped_sheets);
?>

<!-- Print Action Bar (no-print) -->
<div class="mb-4 flex items-center justify-between no-print mx-auto" style="max-width: 800px;">
    <div class="flex items-center text-sm text-gray-500">
        <i class="ph ph-file-text text-tosca text-lg mr-2"></i>
        <span>Pratinjau: <strong><?= $paper_mode ?></strong> — <?= $total_murid ?> Peserta, <?= $total_sheets ?> Lembaga (<?= $total_pages_all ?> Halaman)</span>
    </div>
    <button type="button" onclick="window.print()" class="btn-primary px-6 py-2.5 rounded-xl shadow-lg font-bold flex items-center hover:scale-105 transition-all">
        <i class="ph ph-printer text-xl mr-2"></i> Cetak (<?= $paper_mode ?>)
    </button>
</div>

<!-- ====== PRINTABLE PAGES ====== -->
<div id="printable-area">
<?php
    foreach ($grouped_sheets as $sheet):
        $sheet_murids        = $sheet['murids'];
        $sheet_pages         = $sheet['total_pages'];
        $rows_per_page       = $sheet['rows_per_page'];   // ← diperbarui per sheet
        $is_almiftah         = $sheet['is_almiftah'];     // ← diperbarui per sheet
        $is_almiftah_3_fasal = $sheet['is_3_fasal'];      // ← diperbarui per sheet
        $model_name          = $sheet['nama_model'];      // ← diperbarui per sheet

        // judul kolom berdasarkan model sheet saat ini
        if ($is_almiftah) {
            $judul_kolom = "KOLOM NILAI UJIAN AL-MIFTAH " . strtoupper($judul_ujian);
            $paper_style = "width: 297mm; min-height: 210mm;";
        } elseif ($is_almiftah_3_fasal) {
            $judul_kolom = "KOLOM NILAI UJIAN AL-MIFTAH 3 FASAL " . strtoupper($judul_ujian);
            $paper_style = "width: 210mm; min-height: 297mm;";
        } else {
            $judul_kolom = "KOLOM NILAI BACA KITAB " . strtoupper($judul_ujian);
            $paper_style = "width: 210mm; min-height: 297mm;";
        }

        $header_juri        = $sheet['nama_juri'];
        $header_mmu_ranting = trim($sheet['nama_mmu'] . ' ' . $sheet['ranting']);
        $header_kelas       = $sheet['kelas'];

        for($pg = 0; $pg < $sheet_pages; $pg++):
            $start_idx   = $pg * $rows_per_page;
            $page_murids = array_slice($sheet_murids, $start_idx, $rows_per_page);
            $display_rows = max(count($page_murids), 5);
?>
<div class="print-page bg-white rounded-2xl shadow-xl border border-gray-200 mx-auto mb-6 print:mb-0 print:border-none print:shadow-none print:rounded-none" style="padding: 10mm 12mm; font-family: 'Aptos', 'Calibri', 'Segoe UI', sans-serif; <?= $paper_style ?>">

    <!-- HEADER -->
    <?= renderCetakKopHeaderHtml($cetakSettings, $judul_kolom, $pg) ?>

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

    <?php if($pg < $sheet_pages - 1): ?>
    <div style="font-size:9px; text-align:right; color:#999; margin-top:4px; font-family:'Aptos',sans-serif;">Halaman <?= $pg + 1 ?> / <?= $sheet_pages ?></div>
    <?php else: ?>
    <div style="font-size:9px; text-align:right; color:#999; margin-top:4px; font-family:'Aptos',sans-serif;">Halaman <?= $pg + 1 ?> / <?= $sheet_pages ?></div>
    <?php endif; ?>

</div>
<?php endfor; // page loop ?>
<?php endforeach; // sheet loop ?>
</div>

<?php elseif($do_generate): ?>
<div class="bg-yellow-50 border border-yellow-200 text-yellow-800 p-6 rounded-xl text-center no-print">
    <i class="ph ph-warning-circle text-4xl mb-2 text-yellow-500"></i>
    <h3 class="text-lg font-bold">Data Kosong</h3>
    <p>Tidak ada murid yang ditemukan dengan filter tersebut.</p>
</div>
<?php endif; ?>

<style>
@page {
    size: A4 <?= (isset($is_almiftah) && $is_almiftah) ? 'landscape' : 'portrait' ?>;
    margin: 0 !important; /* Hilangkan margin default browser agar tidak berantakan */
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
        padding: 10mm 12mm !important; /* Gunakan padding di elemen ini sebagai pengganti margin @page */
        border: none !important;
        box-shadow: none !important;
        border-radius: 0 !important;
        width: 100% !important;
        height: auto !important; /* Jangan gunakan 100vh karena memotong konten */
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
function toggleFilters() {
    const type = document.getElementById('filter_type_select').value;
    document.getElementById('wrap-mmu').classList.toggle('hidden',   !['mmu','juri_mmu'].includes(type));
    document.getElementById('wrap-juri').classList.toggle('hidden',  !['juri','juri_mmu'].includes(type));
    document.getElementById('wrap-kelas').classList.toggle('hidden', type !== 'kelas');

    const tglSel = document.getElementById('tanggal_ujian_select');
    const tglNote = document.getElementById('tanggal-req-note');
    if (tglSel) {
        tglSel.required = (type === 'tanggal');
    }
    if (tglNote) {
        tglNote.textContent = (type === 'tanggal') ? '(Wajib)' : '(Opsional)';
        tglNote.className = (type === 'tanggal') ? 'text-[11px] font-semibold text-red-500' : 'text-[11px] font-normal text-gray-400';
    }
}

function previewLogo(input) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        if (file.size > 2 * 1024 * 1024) {
            alert('Ukuran file logo terlalu besar. Maksimal 2 MB.');
            input.value = '';
            return;
        }
        const reader = new FileReader();
        reader.onload = function(e) {
            const dataUrl = e.target.result;
            document.getElementById('logo-preview-wrap').classList.remove('hidden');
            document.getElementById('logo-preview').src = dataUrl;
            document.getElementById('logo-label').textContent = file.name + ' (klik Simpan)';
            document.querySelectorAll('.logo-container').forEach(lc => {
                lc.innerHTML = '<img src="'+dataUrl+'" alt="Logo Kop" style="max-height:60px; max-width:250px; object-fit:contain; object-position:left;">';
                lc.style.border = 'none';
                lc.style.paddingLeft = '0';
            });
        };
        reader.readAsDataURL(file);
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
