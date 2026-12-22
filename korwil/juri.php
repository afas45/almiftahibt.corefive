<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('korwil');
requireRolePermission($pdo, 'korwil.menu_juri');
ensureKorwilSchema($pdo);

$korwil = getKorwilName($pdo);
$canCreateJuri = hasRolePermission($pdo, 'korwil.juri_create');
$canEditJuri   = hasRolePermission($pdo, 'korwil.juri_edit');
$canDeleteJuri = hasRolePermission($pdo, 'korwil.juri_delete');
$canExportJuri = hasRolePermission($pdo, 'korwil.juri_export');

// ==========================================
// DOWNLOAD TEMPLATE CSV JURI (KHUSUS KORWIL)
// ==========================================
if (isset($_GET['download_template']) && $_GET['download_template'] === 'juri') {
    requireRolePermission($pdo, 'korwil.juri_create');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=template_juri_korwil.csv');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($output, ['Username', 'Nama Lengkap', 'Desa', 'Kecamatan', 'Kabupaten', 'Provinsi', 'Nama Bank', 'No. Rekening', 'Atas Nama Rekening']);
    fputcsv($output, [$korwil . '01', 'Nama Juri', 'Desa Contoh', 'Kec. Contoh', 'Kab. Contoh', 'Jawa Timur', 'BRI', '1234567890', 'Nama Juri']);
    fclose($output);
    exit;
}

// ==========================================
// HANDLE POST ACTIONS (KHUSUS JURI DI KORWILNYA)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($korwil === '') {
        header("Location: " . BASE_URL . "/korwil/juri.php?error=korwil_missing");
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        requireRolePermission($pdo, 'korwil.juri_create', BASE_URL . '/korwil/juri.php');
        $username     = trim($_POST['username'] ?? '');
        $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
        $desa         = trim($_POST['desa'] ?? '');
        $kecamatan    = trim($_POST['kecamatan'] ?? '');
        $kabupaten    = trim($_POST['kabupaten'] ?? '');
        $provinsi     = trim($_POST['provinsi'] ?? '');
        $nama_bank    = trim($_POST['nama_bank'] ?? '');
        $rekening     = trim($_POST['rekening'] ?? '');
        $atas_nama    = trim($_POST['atas_nama_rekening'] ?? '');
        $pass_raw     = trim($_POST['password'] ?? '');
        $password     = password_hash($pass_raw !== '' ? $pass_raw : '123456', PASSWORD_DEFAULT);
        $alamat       = formatAlamatJuri($desa, $kecamatan, $kabupaten, $provinsi, '');

        if ($username === '' || $nama_lengkap === '') {
            header("Location: " . BASE_URL . "/korwil/juri.php?error=invalid_input");
            exit;
        }

        try {
            $stmt = $pdo->prepare("
                INSERT INTO users (username, password, role, korwil, nama_lengkap, alamat, desa, kecamatan, kabupaten, provinsi, nama_bank, rekening, atas_nama_rekening)
                VALUES (?, ?, 'juri', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $username,
                $password,
                $korwil,
                $nama_lengkap,
                $alamat !== '' ? $alamat : null,
                $desa !== '' ? $desa : null,
                $kecamatan !== '' ? $kecamatan : null,
                $kabupaten !== '' ? $kabupaten : null,
                $provinsi !== '' ? $provinsi : null,
                $nama_bank !== '' ? $nama_bank : null,
                $rekening !== '' ? $rekening : null,
                $atas_nama !== '' ? $atas_nama : null,
            ]);
            header("Location: " . BASE_URL . "/korwil/juri.php?success=juri_add");
        } catch (PDOException $e) {
            header("Location: " . BASE_URL . "/korwil/juri.php?error=juri_username_exists");
        }
        exit;
    } elseif ($action === 'edit') {
        requireRolePermission($pdo, 'korwil.juri_edit', BASE_URL . '/korwil/juri.php');
        $id           = (int)($_POST['id'] ?? 0);
        $username     = trim($_POST['username'] ?? '');
        $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
        $desa         = trim($_POST['desa'] ?? '');
        $kecamatan    = trim($_POST['kecamatan'] ?? '');
        $kabupaten    = trim($_POST['kabupaten'] ?? '');
        $provinsi     = trim($_POST['provinsi'] ?? '');
        $nama_bank    = trim($_POST['nama_bank'] ?? '');
        $rekening     = trim($_POST['rekening'] ?? '');
        $atas_nama    = trim($_POST['atas_nama_rekening'] ?? '');
        $pass_raw     = trim($_POST['password'] ?? '');
        $alamat       = formatAlamatJuri($desa, $kecamatan, $kabupaten, $provinsi, '');

        try {
            if ($pass_raw !== '') {
                $password = password_hash($pass_raw, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("
                    UPDATE users
                    SET username = ?, password = ?, korwil = ?, nama_lengkap = ?, alamat = ?,
                        desa = ?, kecamatan = ?, kabupaten = ?, provinsi = ?, nama_bank = ?, rekening = ?, atas_nama_rekening = ?
                    WHERE id = ? AND role = 'juri' AND (korwil = ? OR alamat = ?)
                ");
                $stmt->execute([
                    $username,
                    $password,
                    $korwil,
                    $nama_lengkap,
                    $alamat !== '' ? $alamat : null,
                    $desa !== '' ? $desa : null,
                    $kecamatan !== '' ? $kecamatan : null,
                    $kabupaten !== '' ? $kabupaten : null,
                    $provinsi !== '' ? $provinsi : null,
                    $nama_bank !== '' ? $nama_bank : null,
                    $rekening !== '' ? $rekening : null,
                    $atas_nama !== '' ? $atas_nama : null,
                    $id,
                    $korwil,
                    $korwil,
                ]);
            } else {
                $stmt = $pdo->prepare("
                    UPDATE users
                    SET username = ?, korwil = ?, nama_lengkap = ?, alamat = ?,
                        desa = ?, kecamatan = ?, kabupaten = ?, provinsi = ?, nama_bank = ?, rekening = ?, atas_nama_rekening = ?
                    WHERE id = ? AND role = 'juri' AND (korwil = ? OR alamat = ?)
                ");
                $stmt->execute([
                    $username,
                    $korwil,
                    $nama_lengkap,
                    $alamat !== '' ? $alamat : null,
                    $desa !== '' ? $desa : null,
                    $kecamatan !== '' ? $kecamatan : null,
                    $kabupaten !== '' ? $kabupaten : null,
                    $provinsi !== '' ? $provinsi : null,
                    $nama_bank !== '' ? $nama_bank : null,
                    $rekening !== '' ? $rekening : null,
                    $atas_nama !== '' ? $atas_nama : null,
                    $id,
                    $korwil,
                    $korwil,
                ]);
            }
            if ($stmt->rowCount() === 0) {
                $chk = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'juri' AND (korwil = ? OR alamat = ?)");
                $chk->execute([$id, $korwil, $korwil]);
                if (!$chk->fetch()) {
                    header("Location: " . BASE_URL . "/korwil/juri.php?error=forbidden");
                    exit;
                }
            }
            header("Location: " . BASE_URL . "/korwil/juri.php?success=juri_edit");
        } catch (PDOException $e) {
            header("Location: " . BASE_URL . "/korwil/juri.php?error=juri_username_exists");
        }
        exit;
    } elseif ($action === 'delete') {
        requireRolePermission($pdo, 'korwil.juri_delete', BASE_URL . '/korwil/juri.php');
        $id   = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'juri' AND (korwil = ? OR alamat = ?)");
        $stmt->execute([$id, $korwil, $korwil]);
        if ($stmt->rowCount() > 0) {
            header("Location: " . BASE_URL . "/korwil/juri.php?deleted=juri");
        } else {
            header("Location: " . BASE_URL . "/korwil/juri.php?error=forbidden");
        }
        exit;
    } elseif ($action === 'import_csv') {
        requireRolePermission($pdo, 'korwil.juri_create', BASE_URL . '/korwil/juri.php');
        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
            $file       = fopen($_FILES['csv_file']['tmp_name'], 'r');
            $first_line = fgets($file);
            $delimiter  = strpos($first_line, ';') !== false ? ';' : ',';
            rewind($file);
            fgetcsv($file, 0, $delimiter);
            $count = 0;
            $hash  = password_hash('123456', PASSWORD_DEFAULT);
            $stmt  = $pdo->prepare("
                INSERT INTO users (username, password, role, korwil, nama_lengkap, alamat, desa, kecamatan, kabupaten, provinsi, nama_bank, rekening, atas_nama_rekening)
                VALUES (?, ?, 'juri', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            while (($row = fgetcsv($file, 1000, $delimiter)) !== false) {
                $uname = trim($row[0] ?? '');
                $fname = trim($row[1] ?? '');
                if ($uname !== '' && $fname !== '') {
                    $desa = trim($row[2] ?? '');
                    $kec  = trim($row[3] ?? '');
                    $kab  = trim($row[4] ?? '');
                    $prov = trim($row[5] ?? '');
                    $bank = trim($row[6] ?? '');
                    $rek  = trim($row[7] ?? '');
                    $an   = trim($row[8] ?? '');
                    $alm  = formatAlamatJuri($desa, $kec, $kab, $prov, '');

                    try {
                        $stmt->execute([
                            $uname,
                            $hash,
                            $korwil,
                            $fname,
                            $alm !== '' ? $alm : null,
                            $desa !== '' ? $desa : null,
                            $kec !== '' ? $kec : null,
                            $kab !== '' ? $kab : null,
                            $prov !== '' ? $prov : null,
                            $bank !== '' ? $bank : null,
                            $rek !== '' ? $rek : null,
                            $an !== '' ? $an : null,
                        ]);
                        $count++;
                    } catch (PDOException $e) {
                        // skip duplicate username
                    }
                }
            }
            fclose($file);
            header("Location: " . BASE_URL . "/korwil/juri.php?success=juri_import&count=$count");
            exit;
        }
    }
}

// ==========================================
// EXPORT CSV JURI (KHUSUS KORWIL)
// ==========================================
if (isset($_GET['export']) && $_GET['export'] === 'juri' && $korwil !== '') {
    requireRolePermission($pdo, 'korwil.juri_export');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=data_juri_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $korwil) . '_' . date('Ymd') . '.csv');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($output, ['Username', 'Nama Lengkap', 'Korwil', 'Desa', 'Kecamatan', 'Kabupaten', 'Provinsi', 'Alamat Lengkap', 'Nama Bank', 'No. Rekening', 'Atas Nama Rekening']);
    $stmt = $pdo->prepare("
        SELECT DISTINCT u.username, u.nama_lengkap, u.korwil, u.desa, u.kecamatan, u.kabupaten, u.provinsi, u.alamat, u.nama_bank, u.rekening, u.atas_nama_rekening
        FROM users u
        WHERE u.role = 'juri'
          AND (
                u.korwil = ?
                OR u.alamat = ?
                OR u.id IN (
                    SELECT kjd.juri_id
                    FROM kebutuhan_juri_detail kjd
                    JOIN mmu m ON kjd.mmu_id = m.id
                    WHERE m.korwil = ?
                )
          )
        ORDER BY (u.korwil = ? OR u.alamat = ?) DESC, u.nama_lengkap ASC
    ");
    $stmt->execute([$korwil, $korwil, $korwil, $korwil, $korwil]);
    foreach ($stmt->fetchAll() as $row) {
        fputcsv($output, [
            $row['username'],
            $row['nama_lengkap'],
            $row['korwil'] ?? '',
            $row['desa'] ?? '',
            $row['kecamatan'] ?? '',
            $row['kabupaten'] ?? '',
            $row['provinsi'] ?? '',
            $row['alamat'] ?? '',
            $row['nama_bank'] ?? '',
            $row['rekening'] ?? '',
            $row['atas_nama_rekening'] ?? '',
        ]);
    }
    fclose($output);
    exit;
}

// ==========================================
// QUERY DATA JURI (KHUSUS KORWIL)
// ==========================================
$search_juri = trim($_GET['search_juri'] ?? '');
$filter_juri = $_GET['filter_juri'] ?? 'semua';
if (!in_array($filter_juri, ['semua', 'lokal'], true)) {
    $filter_juri = 'semua';
}
$page_juri     = isset($_GET['page_juri']) ? max(1, (int)$_GET['page_juri']) : 1;
$per_page_juri = 20;
$offset_juri   = ($page_juri - 1) * $per_page_juri;

$juris            = [];
$total_juri       = 0;
$total_pages_juri = 0;

if ($korwil !== '') {
    if ($filter_juri === 'lokal') {
        $where_juri  = "WHERE u.role = 'juri' AND (u.korwil = ? OR u.alamat = ?)";
        $params_juri = [$korwil, $korwil];
    } else {
        $where_juri  = "WHERE u.role = 'juri' AND (
            u.korwil = ?
            OR u.alamat = ?
            OR u.id IN (
                SELECT kjd.juri_id
                FROM kebutuhan_juri_detail kjd
                JOIN mmu m ON kjd.mmu_id = m.id
                WHERE m.korwil = ?
            )
        )";
        $params_juri = [$korwil, $korwil, $korwil];
    }

    if ($search_juri !== '') {
        $where_juri .= " AND (u.username LIKE ? OR u.nama_lengkap LIKE ? OR u.alamat LIKE ? OR u.desa LIKE ? OR u.kecamatan LIKE ? OR u.kabupaten LIKE ? OR u.provinsi LIKE ? OR u.nama_bank LIKE ? OR u.rekening LIKE ? OR u.atas_nama_rekening LIKE ?)";
        $sj = "%$search_juri%";
        for ($i = 0; $i < 10; $i++) {
            $params_juri[] = $sj;
        }
    }

    $stmt_juri_count = $pdo->prepare("SELECT COUNT(DISTINCT u.id) FROM users u $where_juri");
    $stmt_juri_count->execute($params_juri);
    $total_juri       = (int)$stmt_juri_count->fetchColumn();
    $total_pages_juri = (int)ceil($total_juri / $per_page_juri);

    $stmt_juri = $pdo->prepare("
        SELECT DISTINCT u.*
        FROM users u
        $where_juri
        ORDER BY (u.korwil = ? OR u.alamat = ?) DESC, u.nama_lengkap ASC
        LIMIT $per_page_juri OFFSET $offset_juri
    ");
    $stmt_juri->execute(array_merge($params_juri, [$korwil, $korwil]));
    $juris = $stmt_juri->fetchAll();
}
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
    <div>
        <h2 class="text-2xl font-bold text-gray-800 flex items-center gap-2">
            <span class="w-9 h-9 rounded-xl bg-gradient-to-tr from-tosca to-green text-white flex items-center justify-center shadow-md">
                <i class="ph ph-gavel"></i>
            </span>
            Data Juri
        </h2>
        <p class="text-gray-500 mt-1">Kelola dan lihat data Juri, alamat domisili, serta rekening khusus wilayah Korwil <strong><?= htmlspecialchars($korwil ?: '-') ?></strong>.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <span class="badge badge-teal">
            <i class="ph ph-map-pin-area mr-1"></i> Korwil <?= htmlspecialchars($korwil ?: '-') ?>
        </span>
        <?php if ($korwil !== ''): ?>
        <?php if ($canCreateJuri): ?>
        <button onclick="document.getElementById('modal-import-juri').classList.remove('hidden')" class="px-4 py-2 text-sm border border-gray-200 bg-white rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-600 font-medium">
            <i class="ph ph-upload-simple mr-1.5"></i> Import CSV
        </button>
        <?php endif; ?>
        <?php if ($canExportJuri): ?>
        <a href="<?= BASE_URL ?>/korwil/juri.php?export=juri" class="px-4 py-2 text-sm border border-tosca text-tosca bg-tosca/5 rounded-xl hover:bg-tosca/10 transition-colors flex items-center font-medium">
            <i class="ph ph-download-simple mr-1.5"></i> Export CSV
        </a>
        <?php endif; ?>
        <?php if ($canCreateJuri): ?>
        <button onclick="openModalAddJuri()" class="btn-primary text-sm px-4 py-2 rounded-xl flex items-center font-medium shadow-md">
            <i class="ph ph-plus-circle text-lg mr-2"></i> Tambah Juri
        </button>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Alerts -->
<?php if (isset($_GET['success'])): ?>
    <?php
    $msg = "Data berhasil disimpan.";
    if ($_GET['success'] == 'juri_add') $msg = "Data Juri berhasil ditambahkan ke korwil " . htmlspecialchars($korwil) . ".";
    if ($_GET['success'] == 'juri_edit') $msg = "Data Juri berhasil diperbarui.";
    if ($_GET['success'] == 'juri_import') $msg = "Import berhasil! " . (int)($_GET['count'] ?? 0) . " data Juri ditambahkan ke korwil " . htmlspecialchars($korwil) . ".";
    ?>
    <div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm">
        <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
        <p class="text-sm text-green-700 font-medium"><?= $msg ?></p>
    </div>
<?php endif; ?>

<?php if (isset($_GET['deleted'])): ?>
    <div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm">
        <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
        <p class="text-sm text-green-700 font-medium">Data Juri berhasil dihapus.</p>
    </div>
<?php endif; ?>

<?php if (isset($_GET['error'])): ?>
    <?php
    $err = "Terjadi kesalahan saat memproses data.";
    if ($_GET['error'] == 'juri_username_exists') $err = "Gagal! Username sudah digunakan oleh pengguna lain.";
    if ($_GET['error'] == 'forbidden') $err = "Akses ditolak! Anda hanya dapat mengubah juri yang terdaftar pada korwil Anda.";
    if ($_GET['error'] == 'korwil_missing') $err = "Wilayah Korwil pada akun Anda belum diatur oleh Admin.";
    if ($_GET['error'] == 'invalid_input') $err = "Username dan Nama Lengkap wajib diisi.";
    if ($_GET['error'] == 'no_permission') $err = "Akses ditolak! Admin tidak mengizinkan aksi tersebut untuk role Korwil.";
    ?>
    <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 flex items-start shadow-sm">
        <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5"></i>
        <p class="text-sm text-red-600 font-medium"><?= $err ?></p>
    </div>
<?php endif; ?>

<!-- Search & Filter -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 mb-4">
    <form method="GET" action="" class="flex flex-wrap gap-3 items-center">
        <div class="relative flex-1 min-w-[200px]">
            <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
            <input type="text" name="search_juri" value="<?= htmlspecialchars($search_juri) ?>" placeholder="Cari nama, username, alamat (desa/kec/kab/prov), atau rekening..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
        </div>
        <div class="flex items-center gap-1 bg-gray-100 p-1 rounded-xl text-xs font-medium shrink-0">
            <a href="?<?= http_build_query(array_filter(['search_juri' => $search_juri, 'filter_juri' => 'semua'])) ?>"
               class="px-3 py-1.5 rounded-lg <?= $filter_juri === 'semua' ? 'bg-white text-tosca shadow-sm font-semibold' : 'text-gray-600' ?>">
                Semua Juri Korwil
            </a>
            <a href="?<?= http_build_query(array_filter(['search_juri' => $search_juri, 'filter_juri' => 'lokal'])) ?>"
               class="px-3 py-1.5 rounded-lg <?= $filter_juri === 'lokal' ? 'bg-white text-tosca shadow-sm font-semibold' : 'text-gray-600' ?>">
                Juri <?= htmlspecialchars($korwil ?: 'Korwil') ?>
            </a>
        </div>
        <input type="hidden" name="filter_juri" value="<?= htmlspecialchars($filter_juri) ?>">
        <button type="submit" class="btn-primary px-5 py-2 rounded-xl text-sm font-semibold">Cari</button>
        <?php if ($search_juri !== ''): ?>
        <a href="<?= BASE_URL ?>/korwil/juri.php<?= $filter_juri !== 'semua' ? '?filter_juri=' . urlencode($filter_juri) : '' ?>" class="px-4 py-2 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-50">Reset</a>
        <?php endif; ?>
    </form>
</div>

<!-- Table Juri -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
        <span class="text-sm text-gray-500">Total <strong><?= $total_juri ?></strong> juri</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr>
                    <th class="py-2.5 px-4 bg-gray-50 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100">Nama Juri</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100">Username</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100">Korwil</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100">Alamat</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100">Rekening</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-semibold text-gray-600 text-xs uppercase tracking-wider border-b border-gray-100 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($juris as $u): ?>
                <?php
                $is_korwil_juri  = (($u['korwil'] ?? '') === $korwil || ($u['alamat'] ?? '') === $korwil);
                $korwil_display  = trim($u['korwil'] ?? '') !== '' ? trim($u['korwil']) : (($u['alamat'] ?? '') === $korwil ? $korwil : '');
                $raw_alamat      = trim($u['alamat'] ?? '');
                $alamat_fallback = ($raw_alamat !== '' && $raw_alamat !== $korwil) ? $raw_alamat : '';
                $alamat_lengkap  = formatAlamatJuri(
                    $u['desa'] ?? '',
                    $u['kecamatan'] ?? '',
                    $u['kabupaten'] ?? '',
                    $u['provinsi'] ?? '',
                    $alamat_fallback
                );
                ?>
                <tr class="hover:bg-gray-50/80 transition-colors">
                    <td class="py-3 px-4">
                        <div class="flex items-center">
                            <div class="w-9 h-9 rounded-full bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center font-bold mr-3 shrink-0">
                                <?= htmlspecialchars(mb_substr($u['nama_lengkap'], 0, 1)) ?>
                            </div>
                            <span class="font-semibold text-gray-800"><?= htmlspecialchars($u['nama_lengkap']) ?></span>
                        </div>
                    </td>
                    <td class="py-3 px-4 text-sm text-gray-600 font-mono">@<?= htmlspecialchars($u['username']) ?></td>
                    <td class="py-3 px-4 text-sm whitespace-nowrap">
                        <?php if ($korwil_display !== ''): ?>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">
                                <?= htmlspecialchars($korwil_display) ?>
                            </span>
                        <?php else: ?>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500">
                                Pusat
                            </span>
                        <?php endif; ?>
                    </td>
                    <td class="py-3 px-4 text-sm text-gray-600 max-w-xs">
                        <?= $alamat_lengkap !== '' ? htmlspecialchars($alamat_lengkap) : '<span class="text-gray-400">-</span>' ?>
                    </td>
                    <td class="py-3 px-4 text-sm text-gray-700 whitespace-nowrap">
                        <?php if (!empty($u['rekening']) || !empty($u['nama_bank']) || !empty($u['atas_nama_rekening'])): ?>
                            <div class="font-medium text-gray-800">
                                <?= !empty($u['nama_bank']) ? '<span class="inline-block px-1.5 py-0.5 rounded bg-gray-100 text-gray-700 text-xs font-semibold mr-1">' . htmlspecialchars($u['nama_bank']) . '</span>' : '' ?>
                                <span class="font-mono"><?= htmlspecialchars($u['rekening'] ?: '-') ?></span>
                            </div>
                            <?php if (!empty($u['atas_nama_rekening'])): ?>
                                <div class="text-xs text-gray-500 mt-0.5">a.n. <?= htmlspecialchars($u['atas_nama_rekening']) ?></div>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="py-3 px-4 text-right whitespace-nowrap">
                        <?php if ($is_korwil_juri): ?>
                            <?php if ($canEditJuri): ?>
                            <button onclick='openModalEditJuri(<?= json_encode([
                                "id" => (int)$u["id"],
                                "username" => $u["username"],
                                "nama_lengkap" => $u["nama_lengkap"],
                                "desa" => $u["desa"] ?? "",
                                "kecamatan" => $u["kecamatan"] ?? "",
                                "kabupaten" => $u["kabupaten"] ?? "",
                                "provinsi" => $u["provinsi"] ?? "",
                                "nama_bank" => $u["nama_bank"] ?? "",
                                "rekening" => $u["rekening"] ?? "",
                                "atas_nama_rekening" => $u["atas_nama_rekening"] ?? "",
                            ]) ?>)' class="p-2 text-blue-500 bg-blue-50 hover:bg-blue-100 hover:text-blue-600 rounded-lg transition-colors mr-1" title="Edit">
                                <i class="ph ph-pencil-simple text-lg"></i>
                            </button>
                            <?php endif; ?>
                            <?php if ($canDeleteJuri): ?>
                            <form method="POST" action="" class="inline-block" onsubmit="return confirm('Yakin ingin menghapus juri ini? Semua penugasannya juga akan terhapus.');">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                <button type="submit" class="p-2 text-red-500 bg-red-50 hover:bg-red-100 hover:text-red-600 rounded-lg transition-colors" title="Hapus">
                                    <i class="ph ph-trash text-lg"></i>
                                </button>
                            </form>
                            <?php endif; ?>
                            <?php if (!$canEditJuri && !$canDeleteJuri): ?>
                                <span class="text-xs text-gray-400 italic">Hanya lihat</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="text-xs text-gray-400 italic">Juri Pusat</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (count($juris) == 0): ?>
                <tr>
                    <td colspan="6" class="py-12 px-6 text-center text-gray-400">
                        <i class="ph ph-gavel text-4xl block mb-3 text-gray-300"></i>
                        Belum ada data juri di korwil ini. Klik <strong>Tambah Juri</strong> untuk menambahkan.
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    require_once __DIR__ . '/../includes/pagination.php';
    $params_j = [];
    if ($search_juri !== '') $params_j['search_juri'] = $search_juri;
    if ($filter_juri !== 'semua') $params_j['filter_juri'] = $filter_juri;
    renderPagination($total_pages_juri, $page_juri, '', $params_j, 'page_juri');
    ?>
</div>

<!-- Modal Import Juri -->
<div id="modal-import-juri" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800"><i class="ph ph-upload-simple text-tosca mr-2"></i> Import Data Juri</h3>
            <button onclick="document.getElementById('modal-import-juri').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" class="p-6">
            <input type="hidden" name="action" value="import_csv">
            <div class="mb-4 text-sm text-gray-600 bg-gray-50 p-3 rounded-lg border border-gray-100">
                <p class="font-bold mb-1">Format CSV yang didukung:</p>
                <ul class="list-disc ml-5 mb-2 text-xs space-y-0.5">
                    <li>Kolom 1: Username</li>
                    <li>Kolom 2: Nama Lengkap</li>
                    <li>Kolom 3: Desa</li>
                    <li>Kolom 4: Kecamatan</li>
                    <li>Kolom 5: Kabupaten</li>
                    <li>Kolom 6: Provinsi</li>
                    <li>Kolom 7: Nama Bank</li>
                    <li>Kolom 8: No. Rekening</li>
                    <li>Kolom 9: Atas Nama Rekening</li>
                </ul>
                <p class="text-xs text-gray-500 mb-2"><em>*Korwil otomatis diisi <strong><?= htmlspecialchars($korwil) ?></strong> dan password default <strong>123456</strong>.</em></p>
                <a href="<?= BASE_URL ?>/korwil/juri.php?download_template=juri" class="text-tosca hover:underline text-sm font-medium inline-block"><i class="ph ph-download-simple mr-1"></i> Download Template CSV</a>
            </div>
            <input type="file" name="csv_file" accept=".csv" required class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-tosca/10 file:text-tosca hover:file:bg-tosca/20 transition-colors">
            <div class="mt-6 flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-import-juri').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 btn-primary rounded-xl shadow-md">Upload & Import</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Form Juri -->
<div id="modal-form-juri" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl my-8">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800 flex items-center" id="juri-modal-title">
                <i class="ph ph-gavel text-tosca mr-2"></i> Tambah Juri Baru
            </h3>
            <button onclick="closeModalJuri()" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <form method="POST" action="" class="p-6">
            <input type="hidden" name="action" id="form-juri-action" value="add">
            <input type="hidden" name="id" id="form-juri-id" value="">

            <div class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Username Login</label>
                        <input type="text" name="username" id="form-juri-username" required class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none text-sm" placeholder="juri_nama">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Korwil</label>
                        <input type="text" value="<?= htmlspecialchars($korwil) ?>" readonly class="w-full px-3.5 py-2 bg-gray-100 border border-gray-200 rounded-xl text-gray-600 font-semibold cursor-not-allowed outline-none text-sm">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Lengkap Juri</label>
                    <input type="text" name="nama_lengkap" id="form-juri-nama" required class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none text-sm" placeholder="Nama Juri beserta gelar">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Provinsi</label>
                        <select name="provinsi" id="form-juri-provinsi" class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none text-sm">
                            <option value="">-- Pilih Provinsi --</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Kabupaten / Kota</label>
                        <select name="kabupaten" id="form-juri-kabupaten" disabled class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none text-sm disabled:bg-gray-100 disabled:text-gray-400">
                            <option value="">-- Pilih Kabupaten/Kota --</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Kecamatan</label>
                        <select name="kecamatan" id="form-juri-kecamatan" disabled class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none text-sm disabled:bg-gray-100 disabled:text-gray-400">
                            <option value="">-- Pilih Kecamatan --</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Desa / Kelurahan</label>
                        <select name="desa" id="form-juri-desa" disabled class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none text-sm disabled:bg-gray-100 disabled:text-gray-400">
                            <option value="">-- Pilih Desa/Kelurahan --</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Nama Bank</label>
                        <input type="text" name="nama_bank" id="form-juri-bank" list="korwil-bank-list" class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none text-sm" placeholder="BRI / BCA / Mandiri">
                        <datalist id="korwil-bank-list">
                            <option value="BRI">
                            <option value="BCA">
                            <option value="BNI">
                            <option value="Mandiri">
                            <option value="BSI">
                            <option value="Bank Jatim">
                            <option value="BTN">
                            <option value="CIMB Niaga">
                        </datalist>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">No. Rekening</label>
                        <input type="text" name="rekening" id="form-juri-rekening" class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none text-sm font-mono" placeholder="1234567890">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Atas Nama Rekening</label>
                    <input type="text" name="atas_nama_rekening" id="form-juri-atas-nama" class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none text-sm" placeholder="Nama pemilik rekening">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                    <input type="password" name="password" id="form-juri-password" class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none text-sm" placeholder="Default: 123456">
                    <p class="text-xs text-gray-500 mt-1 flex items-center" id="juri-pass-help">
                        <i class="ph ph-info mr-1"></i> Kosongkan untuk menggunakan password default 123456.
                    </p>
                </div>
            </div>
            <div class="mt-6 flex justify-end space-x-3">
                <button type="button" onclick="closeModalJuri()" class="px-5 py-2 text-sm font-medium border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm font-medium btn-primary rounded-xl shadow-md">Simpan Juri</button>
            </div>
        </form>
    </div>
</div>

<script src="<?= BASE_URL ?>/assets/js/wilayah.js"></script>
<script>
const wilayahJuri = new WilayahSelector({
    apiUrl: '<?= BASE_URL ?>/wilayah_api.php',
    provId: 'form-juri-provinsi',
    kabId:  'form-juri-kabupaten',
    kecId:  'form-juri-kecamatan',
    desaId: 'form-juri-desa'
});

function openModalAddJuri() {
    document.getElementById('juri-modal-title').innerHTML = '<i class="ph ph-gavel text-tosca mr-2"></i> Tambah Juri Baru';
    document.getElementById('form-juri-action').value = 'add';
    document.getElementById('form-juri-id').value = '';
    document.getElementById('form-juri-username').value = '';
    document.getElementById('form-juri-nama').value = '';
    document.getElementById('form-juri-bank').value = '';
    document.getElementById('form-juri-rekening').value = '';
    document.getElementById('form-juri-atas-nama').value = '';
    document.getElementById('form-juri-password').value = '';
    document.getElementById('juri-pass-help').innerHTML = '<i class="ph ph-info mr-1"></i> Kosongkan untuk menggunakan password default 123456.';
    wilayahJuri.reset();
    document.getElementById('modal-form-juri').classList.remove('hidden');
}

function openModalEditJuri(data) {
    document.getElementById('juri-modal-title').innerHTML = '<i class="ph ph-pencil-simple text-tosca mr-2"></i> Edit Data Juri';
    document.getElementById('form-juri-action').value = 'edit';
    document.getElementById('form-juri-id').value = data.id;
    document.getElementById('form-juri-username').value = data.username || '';
    document.getElementById('form-juri-nama').value = data.nama_lengkap || '';
    document.getElementById('form-juri-bank').value = data.nama_bank || '';
    document.getElementById('form-juri-rekening').value = data.rekening || '';
    document.getElementById('form-juri-atas-nama').value = data.atas_nama_rekening || '';
    document.getElementById('form-juri-password').value = '';
    document.getElementById('juri-pass-help').innerHTML = '<i class="ph ph-info mr-1"></i> Biarkan kosong jika tidak ingin mengubah sandi.';
    wilayahJuri.setValues({
        provinsi:  data.provinsi || '',
        kabupaten: data.kabupaten || '',
        kecamatan: data.kecamatan || '',
        desa:      data.desa || ''
    });
    document.getElementById('modal-form-juri').classList.remove('hidden');
}

function closeModalJuri() {
    document.getElementById('modal-form-juri').classList.add('hidden');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
