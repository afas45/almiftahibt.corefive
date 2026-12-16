<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');
ensureKorwilSchema($pdo);

// ==========================================
// HANDLE POST ACTIONS (JURI)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $username     = trim($_POST['username'] ?? '');
        $pass_raw     = trim($_POST['password'] ?? '');
        $password     = password_hash($pass_raw !== '' ? $pass_raw : '123456', PASSWORD_DEFAULT);
        $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
        $korwil_val   = trim($_POST['korwil'] ?? '');
        $desa         = trim($_POST['desa'] ?? '');
        $kecamatan    = trim($_POST['kecamatan'] ?? '');
        $kabupaten    = trim($_POST['kabupaten'] ?? '');
        $provinsi     = trim($_POST['provinsi'] ?? '');
        $nama_bank    = trim($_POST['nama_bank'] ?? '');
        $rekening     = trim($_POST['rekening'] ?? '');
        $atas_nama    = trim($_POST['atas_nama_rekening'] ?? '');
        $alamat       = formatAlamatJuri($desa, $kecamatan, $kabupaten, $provinsi, '');

        try {
            $stmt = $pdo->prepare("
                INSERT INTO users (username, password, role, korwil, nama_lengkap, alamat, desa, kecamatan, kabupaten, provinsi, nama_bank, rekening, atas_nama_rekening)
                VALUES (?, ?, 'juri', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $username,
                $password,
                $korwil_val !== '' ? $korwil_val : null,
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
            header("Location: " . BASE_URL . "/admin/juri.php?success=juri_add");
        } catch (PDOException $e) {
            header("Location: " . BASE_URL . "/admin/juri.php?error=juri_username_exists");
        }
        exit;
    } elseif ($action === 'edit') {
        $id           = (int)($_POST['id'] ?? 0);
        $username     = trim($_POST['username'] ?? '');
        $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
        $korwil_val   = trim($_POST['korwil'] ?? '');
        $desa         = trim($_POST['desa'] ?? '');
        $kecamatan    = trim($_POST['kecamatan'] ?? '');
        $kabupaten    = trim($_POST['kabupaten'] ?? '');
        $provinsi     = trim($_POST['provinsi'] ?? '');
        $nama_bank    = trim($_POST['nama_bank'] ?? '');
        $rekening     = trim($_POST['rekening'] ?? '');
        $atas_nama    = trim($_POST['atas_nama_rekening'] ?? '');
        $pass_raw     = trim($_POST['password'] ?? '');

        $oldStmt = $pdo->prepare("SELECT alamat FROM users WHERE id = ? AND role = 'juri'");
        $oldStmt->execute([$id]);
        $oldAlamat = (string)($oldStmt->fetchColumn() ?? '');
        $alamat    = formatAlamatJuri($desa, $kecamatan, $kabupaten, $provinsi, $oldAlamat);

        try {
            if ($pass_raw !== '') {
                $password = password_hash($pass_raw, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("
                    UPDATE users
                    SET username = ?, password = ?, korwil = ?, nama_lengkap = ?, alamat = ?,
                        desa = ?, kecamatan = ?, kabupaten = ?, provinsi = ?, nama_bank = ?, rekening = ?, atas_nama_rekening = ?
                    WHERE id = ? AND role = 'juri'
                ");
                $stmt->execute([
                    $username,
                    $password,
                    $korwil_val !== '' ? $korwil_val : null,
                    $nama_lengkap,
                    $alamat,
                    $desa !== '' ? $desa : null,
                    $kecamatan !== '' ? $kecamatan : null,
                    $kabupaten !== '' ? $kabupaten : null,
                    $provinsi !== '' ? $provinsi : null,
                    $nama_bank !== '' ? $nama_bank : null,
                    $rekening !== '' ? $rekening : null,
                    $atas_nama !== '' ? $atas_nama : null,
                    $id,
                ]);
            } else {
                $stmt = $pdo->prepare("
                    UPDATE users
                    SET username = ?, korwil = ?, nama_lengkap = ?, alamat = ?,
                        desa = ?, kecamatan = ?, kabupaten = ?, provinsi = ?, nama_bank = ?, rekening = ?, atas_nama_rekening = ?
                    WHERE id = ? AND role = 'juri'
                ");
                $stmt->execute([
                    $username,
                    $korwil_val !== '' ? $korwil_val : null,
                    $nama_lengkap,
                    $alamat,
                    $desa !== '' ? $desa : null,
                    $kecamatan !== '' ? $kecamatan : null,
                    $kabupaten !== '' ? $kabupaten : null,
                    $provinsi !== '' ? $provinsi : null,
                    $nama_bank !== '' ? $nama_bank : null,
                    $rekening !== '' ? $rekening : null,
                    $atas_nama !== '' ? $atas_nama : null,
                    $id,
                ]);
            }
            header("Location: " . BASE_URL . "/admin/juri.php?success=juri_edit");
        } catch (PDOException $e) {
            header("Location: " . BASE_URL . "/admin/juri.php?error=juri_username_exists");
        }
        exit;
    } elseif ($action === 'delete') {
        $id   = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'juri'");
        $stmt->execute([$id]);
        header("Location: " . BASE_URL . "/admin/juri.php?deleted=juri");
        exit;
    } elseif ($action === 'clear_all') {
        $pdo->exec("DELETE FROM users WHERE role = 'juri'");
        header("Location: " . BASE_URL . "/admin/juri.php?deleted=juri_all");
        exit;
    } elseif ($action === 'import_csv') {
        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
            $file       = fopen($_FILES['csv_file']['tmp_name'], 'r');
            $first_line = fgets($file);
            $delimiter  = strpos($first_line, ';') !== false ? ';' : ',';
            rewind($file);
            fgetcsv($file, 1000, $delimiter);
            $count = 0;
            $hash  = password_hash('123456', PASSWORD_DEFAULT);

            $stmt = $pdo->prepare("
                INSERT INTO users (username, password, role, korwil, nama_lengkap, alamat, desa, kecamatan, kabupaten, provinsi, nama_bank, rekening, atas_nama_rekening)
                VALUES (?, ?, 'juri', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            while (($row = fgetcsv($file, 1000, $delimiter)) !== false) {
                $uname = trim($row[0] ?? '');
                $fname = trim($row[1] ?? '');
                if ($uname !== '' && $fname !== '') {
                    $kw   = trim($row[2] ?? '');
                    $desa = trim($row[3] ?? '');
                    $kec  = trim($row[4] ?? '');
                    $kab  = trim($row[5] ?? '');
                    $prov = trim($row[6] ?? '');
                    $bank = trim($row[7] ?? '');
                    $rek  = trim($row[8] ?? '');
                    $an   = trim($row[9] ?? '');
                    $alm  = formatAlamatJuri($desa, $kec, $kab, $prov, '');

                    try {
                        $stmt->execute([
                            $uname,
                            $hash,
                            $kw !== '' ? $kw : null,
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
                        // skip duplicate
                    }
                }
            }
            fclose($file);
            header("Location: " . BASE_URL . "/admin/juri.php?success=juri_import&count=$count");
            exit;
        }
    }
}

// ==========================================
// EXPORT CSV JURI
// ==========================================
if (isset($_GET['export']) && $_GET['export'] === 'juri') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=data_juri_' . date('Ymd') . '.csv');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($output, ['Username', 'Nama Lengkap', 'Korwil', 'Desa', 'Kecamatan', 'Kabupaten', 'Provinsi', 'Alamat Lengkap', 'Nama Bank', 'No. Rekening', 'Atas Nama Rekening']);
    $rows = $pdo->query("SELECT username, nama_lengkap, korwil, desa, kecamatan, kabupaten, provinsi, alamat, nama_bank, rekening, atas_nama_rekening FROM users WHERE role = 'juri' ORDER BY nama_lengkap ASC")->fetchAll();
    foreach ($rows as $row) {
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
// PENCARIAN & PAGINASI JURI
// ==========================================
$search_juri   = trim($_GET['search_juri'] ?? '');
$alamat_filter = trim($_GET['alamat'] ?? '');
$page_juri     = isset($_GET['page_juri']) ? max(1, (int)$_GET['page_juri']) : 1;
$per_page_juri = 20;
$offset_juri   = ($page_juri - 1) * $per_page_juri;

$where_juri  = "WHERE role = 'juri'";
$params_juri = [];
if ($search_juri !== '') {
    $where_juri .= " AND (username LIKE ? OR nama_lengkap LIKE ? OR korwil LIKE ? OR alamat LIKE ? OR desa LIKE ? OR kecamatan LIKE ? OR kabupaten LIKE ? OR provinsi LIKE ? OR nama_bank LIKE ? OR rekening LIKE ? OR atas_nama_rekening LIKE ?)";
    $sj = "%$search_juri%";
    for ($i = 0; $i < 11; $i++) {
        $params_juri[] = $sj;
    }
}
if ($alamat_filter !== '') {
    $where_juri .= " AND (korwil = ? OR alamat = ?)";
    $params_juri[] = $alamat_filter;
    $params_juri[] = $alamat_filter;
}

$stmt_juri_count = $pdo->prepare("SELECT COUNT(*) FROM users $where_juri");
$stmt_juri_count->execute($params_juri);
$total_juri       = (int)$stmt_juri_count->fetchColumn();
$total_pages_juri = (int)ceil($total_juri / $per_page_juri);

$stmt_juri = $pdo->prepare("SELECT * FROM users $where_juri ORDER BY nama_lengkap ASC LIMIT $per_page_juri OFFSET $offset_juri");
$stmt_juri->execute($params_juri);
$juris = $stmt_juri->fetchAll();

$korwils = $pdo->query("SELECT DISTINCT korwil FROM mmu WHERE korwil IS NOT NULL AND korwil != '' ORDER BY korwil ASC")->fetchAll(PDO::FETCH_COLUMN);
$alamats = $pdo->query("
    SELECT DISTINCT val FROM (
        SELECT korwil AS val FROM users WHERE role = 'juri' AND korwil IS NOT NULL AND korwil != ''
        UNION
        SELECT alamat AS val FROM users WHERE role = 'juri' AND alamat IS NOT NULL AND alamat != '' AND (desa IS NULL OR desa = '')
    ) t ORDER BY val ASC
")->fetchAll(PDO::FETCH_COLUMN);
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
        <p class="text-gray-500 mt-1">Kelola seluruh akun penguji (Juri), alamat domisili (Desa, Kec., Kab., Prov.), dan nomor rekening.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <button onclick="document.getElementById('modal-import-juri').classList.remove('hidden')" class="px-4 py-2 text-sm border border-gray-200 bg-white rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-600 font-medium">
            <i class="ph ph-upload-simple mr-1.5"></i> Import CSV
        </button>
        <a href="<?= BASE_URL ?>/admin/juri.php?export=juri" class="px-4 py-2 text-sm border border-tosca text-tosca bg-tosca/5 rounded-xl hover:bg-tosca/10 transition-colors flex items-center font-medium">
            <i class="ph ph-download-simple mr-1.5"></i> Export CSV
        </a>
        <form method="POST" action="" onsubmit="return confirm('PERINGATAN: Semua data Juri akan dihapus permanen. Lanjutkan?');" class="inline">
            <input type="hidden" name="action" value="clear_all">
            <button type="submit" class="px-4 py-2 text-sm border border-red-200 bg-red-50 rounded-xl hover:bg-red-100 transition-colors flex items-center text-red-600 font-medium">
                <i class="ph ph-trash mr-1.5"></i> Kosongkan
            </button>
        </form>
        <button onclick="openModalAddJuri()" class="btn-primary text-sm px-4 py-2 rounded-xl flex items-center font-medium shadow-md">
            <i class="ph ph-plus-circle text-lg mr-2"></i> Tambah Juri
        </button>
    </div>
</div>

<!-- Alerts -->
<?php if (isset($_GET['success'])): ?>
    <?php
    $msg = "Data berhasil disimpan.";
    if ($_GET['success'] == 'juri_add') $msg = "Data Juri berhasil ditambahkan.";
    if ($_GET['success'] == 'juri_edit') $msg = "Data Juri berhasil diperbarui.";
    if ($_GET['success'] == 'juri_import') $msg = "Import berhasil! " . (int)($_GET['count'] ?? 0) . " data Juri ditambahkan.";
    ?>
    <div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm">
        <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
        <p class="text-sm text-green-700 font-medium"><?= $msg ?></p>
    </div>
<?php endif; ?>

<?php if (isset($_GET['deleted'])): ?>
    <?php
    $msg = "Data berhasil dihapus.";
    if ($_GET['deleted'] == 'juri') $msg = "Data Juri berhasil dihapus.";
    if ($_GET['deleted'] == 'juri_all') $msg = "Semua data Juri berhasil dikosongkan.";
    ?>
    <div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm">
        <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
        <p class="text-sm text-green-700 font-medium"><?= $msg ?></p>
    </div>
<?php endif; ?>

<?php if (isset($_GET['error'])): ?>
    <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 flex items-start shadow-sm">
        <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5"></i>
        <p class="text-sm text-red-600 font-medium">Gagal! Username mungkin sudah digunakan oleh pengguna lain.</p>
    </div>
<?php endif; ?>

<!-- Search & Filter -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 mb-4">
    <form method="GET" action="" class="flex flex-wrap gap-3 items-end">
        <div class="flex-1 min-w-[200px]">
            <label class="block text-xs font-semibold text-gray-500 mb-1">Cari Juri</label>
            <div class="relative">
                <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                <input type="text" name="search_juri" value="<?= htmlspecialchars($search_juri) ?>" placeholder="Cari nama, username, desa/kec/kab/prov, atau rekening..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
            </div>
        </div>
        <div class="min-w-[160px]">
            <label class="block text-xs font-semibold text-gray-500 mb-1">Filter Korwil</label>
            <select name="alamat" class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
                <option value="">Semua Korwil</option>
                <?php foreach ($alamats as $al): ?>
                <option value="<?= htmlspecialchars($al) ?>" <?= $alamat_filter === $al ? 'selected' : '' ?>><?= htmlspecialchars($al) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn-primary px-5 py-2 rounded-xl text-sm font-semibold">Cari</button>
        <?php if ($search_juri !== '' || $alamat_filter !== ''): ?>
        <a href="<?= BASE_URL ?>/admin/juri.php" class="px-4 py-2 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-50">Reset</a>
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
                $korwil_display = trim($u['korwil'] ?? '');
                $raw_alamat     = trim($u['alamat'] ?? '');
                $alamat_fallback = ($raw_alamat !== '' && $raw_alamat !== $korwil_display) ? $raw_alamat : '';
                $alamat_lengkap = formatAlamatJuri(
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
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-tosca/10 text-tosca">
                            <?= htmlspecialchars($korwil_display) ?>
                        </span>
                        <?php else: ?>
                        <span class="text-gray-400">-</span>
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
                        <button onclick='openModalEditJuri(<?= json_encode([
                            "id" => (int)$u["id"],
                            "username" => $u["username"],
                            "nama_lengkap" => $u["nama_lengkap"],
                            "korwil" => $u["korwil"] ?? "",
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
                        <form method="POST" action="" class="inline-block" onsubmit="return confirm('Yakin ingin menghapus juri ini? Semua penugasannya juga akan terhapus.');">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                            <button type="submit" class="p-2 text-red-500 bg-red-50 hover:bg-red-100 hover:text-red-600 rounded-lg transition-colors" title="Hapus">
                                <i class="ph ph-trash text-lg"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (count($juris) == 0): ?>
                <tr>
                    <td colspan="6" class="py-12 px-6 text-center text-gray-400">
                        <i class="ph ph-gavel text-4xl block mb-3 text-gray-300"></i>
                        Belum ada data juri terdaftar.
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
    if ($alamat_filter !== '') $params_j['alamat'] = $alamat_filter;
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
                <ul class="list-disc ml-5 mb-3 text-xs space-y-0.5">
                    <li>Kolom 1: Username</li>
                    <li>Kolom 2: Nama Lengkap</li>
                    <li>Kolom 3: Korwil (Opsional)</li>
                    <li>Kolom 4: Desa</li>
                    <li>Kolom 5: Kecamatan</li>
                    <li>Kolom 6: Kabupaten</li>
                    <li>Kolom 7: Provinsi</li>
                    <li>Kolom 8: Nama Bank</li>
                    <li>Kolom 9: No. Rekening</li>
                    <li>Kolom 10: Atas Nama Rekening</li>
                </ul>
                <p class="text-xs text-gray-500 mb-2 mt-1"><em>*Password default juri: 123456</em></p>
                <a href="<?= BASE_URL ?>/admin/download_template.php?type=juri" class="text-tosca hover:underline text-sm font-medium inline-block mt-1"><i class="ph ph-download-simple mr-1"></i> Download Template CSV</a>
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
                        <input type="text" name="korwil" id="form-juri-korwil" list="korwil-juri-list" class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none text-sm" placeholder="Pilih / ketik korwil">
                        <datalist id="korwil-juri-list">
                            <?php foreach ($korwils as $kw): ?>
                            <option value="<?= htmlspecialchars($kw) ?>">
                            <?php endforeach; ?>
                        </datalist>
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
                        <input type="text" name="nama_bank" id="form-juri-bank" list="admin-bank-list" class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white outline-none text-sm" placeholder="BRI / BCA / Mandiri">
                        <datalist id="admin-bank-list">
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
    document.getElementById('form-juri-korwil').value = '';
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
    document.getElementById('form-juri-korwil').value = data.korwil || '';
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
