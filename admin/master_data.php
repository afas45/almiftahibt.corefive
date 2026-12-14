<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');

// Handle actions (Add/Edit/Delete) for MMU and Juri
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = $_POST['type'] ?? '';
    
    // ==========================================
    // LOGIKA MMU
    // ==========================================
    if ($type === 'mmu') {
        if (isset($_POST['action']) && $_POST['action'] == 'add') {
            $nama = trim($_POST['nama_mmu']);
            $ranting = trim($_POST['ranting']);
            $korwil = trim($_POST['korwil']);
            
            $stmt = $pdo->prepare("INSERT INTO mmu (nama_mmu, ranting, korwil) VALUES (?, ?, ?)");
            $stmt->execute([$nama, $ranting, $korwil]);
            
            $mmu_id = $pdo->lastInsertId();
            $username = str_replace(' ', '', $nama);
            $hash = password_hash('123456', PASSWORD_DEFAULT);
            $nama_lengkap = $nama . ' ' . $ranting;
            $chk = $pdo->prepare("SELECT id FROM users WHERE username = ?");
            $chk->execute([$username]);
            if($chk->fetch()) $username .= '_' . $mmu_id;
            
            $ins = $pdo->prepare("INSERT INTO users (username, password, role, mmu_id, nama_lengkap) VALUES (?, ?, 'mmu', ?, ?)");
            $ins->execute([$username, $hash, $mmu_id, $nama_lengkap]);

            
            header("Location: " . BASE_URL . "/admin/master_data.php?success=mmu_add");
            exit;
        } elseif (isset($_POST['action']) && $_POST['action'] == 'edit') {
            $id = (int)$_POST['id'];
            $nama = trim($_POST['nama_mmu']);
            $ranting = trim($_POST['ranting']);
            $korwil = trim($_POST['korwil']);
            
            $stmt = $pdo->prepare("UPDATE mmu SET nama_mmu = ?, ranting = ?, korwil = ? WHERE id = ?");
            $stmt->execute([$nama, $ranting, $korwil, $id]);
            
            header("Location: " . BASE_URL . "/admin/master_data.php?success=mmu_edit");
            exit;
        } elseif (isset($_POST['action']) && $_POST['action'] == 'delete') {
            $id = (int)$_POST['id'];
            $stmt = $pdo->prepare("DELETE FROM mmu WHERE id = ?");
            $stmt->execute([$id]);
            
            header("Location: " . BASE_URL . "/admin/master_data.php?deleted=mmu");
            exit;
        } elseif (isset($_POST['action']) && $_POST['action'] == 'clear_all') {
            $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
            $pdo->exec("TRUNCATE TABLE mmu");
            $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
            header("Location: " . BASE_URL . "/admin/master_data.php?deleted=mmu_all");
            exit;
        } elseif (isset($_POST['action']) && $_POST['action'] == 'import_csv') {
            if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
                $file = fopen($_FILES['csv_file']['tmp_name'], 'r');
                $first_line = fgets($file);
                $delimiter = strpos($first_line, ';') !== false ? ';' : ',';
                rewind($file);
                $header = fgetcsv($file, 0, $delimiter); // skip header
                $count = 0;
                
                set_time_limit(0);
                ini_set('memory_limit', '-1');
                
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare("INSERT INTO mmu (nama_mmu, ranting, korwil) VALUES (?, ?, ?)");
                    $chk = $pdo->prepare("SELECT id FROM users WHERE username = ?");
                    $ins = $pdo->prepare("INSERT INTO users (username, password, role, mmu_id, nama_lengkap) VALUES (?, ?, 'mmu', ?, ?)");
                    $hash = password_hash('123456', PASSWORD_DEFAULT);
                    
                    while (($row = fgetcsv($file, 0, $delimiter)) !== false) {
                        if (count($row) >= 3) {
                            $stmt->execute([trim($row[0]), trim($row[1]), trim($row[2])]);
                            
                            $mmu_id = $pdo->lastInsertId();
                            $username = str_replace(' ', '', trim($row[0]));
                            
                            $nama_lengkap = trim($row[0]) . ' ' . trim($row[1]);
                            $chk->execute([$username]);
                            if($chk->fetch()) $username .= '_' . $mmu_id;
                            
                            $ins->execute([$username, $hash, $mmu_id, $nama_lengkap]);
                            $count++;
                        }
                    }
                    $pdo->commit();
                } catch (Exception $e) {
                    $pdo->rollBack();
                }
                fclose($file);
                header("Location: " . BASE_URL . "/admin/master_data.php?success=mmu_import&count=$count");
                exit;
            }
        }
    } 
    // ==========================================
    // LOGIKA JURI
    // ==========================================
    elseif ($type === 'juri') {
        if (isset($_POST['action']) && $_POST['action'] == 'add') {
            $username = trim($_POST['username']);
            $password = password_hash('123456', PASSWORD_DEFAULT); // Force default password
            $nama_lengkap = trim($_POST['nama_lengkap']);
            $alamat = trim($_POST['alamat']);
            
            try {
                $stmt = $pdo->prepare("INSERT INTO users (username, password, role, nama_lengkap, alamat) VALUES (?, ?, 'juri', ?, ?)");
                $stmt->execute([$username, $password, $nama_lengkap, $alamat]);
                header("Location: " . BASE_URL . "/admin/master_data.php?success=juri_add");
            } catch(PDOException $e) {
                header("Location: " . BASE_URL . "/admin/master_data.php?error=juri_username_exists");
            }
            exit;
        } elseif (isset($_POST['action']) && $_POST['action'] == 'edit') {
            $id = (int)$_POST['id'];
            $username = trim($_POST['username']);
            $nama_lengkap = trim($_POST['nama_lengkap']);
            $alamat = trim($_POST['alamat']);
            
            try {
                if (!empty($_POST['password'])) {
                    // Update with new password
                    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE users SET username = ?, password = ?, nama_lengkap = ?, alamat = ? WHERE id = ? AND role = 'juri'");
                    $stmt->execute([$username, $password, $nama_lengkap, $alamat, $id]);
                } else {
                    // Update without changing password
                    $stmt = $pdo->prepare("UPDATE users SET username = ?, nama_lengkap = ?, alamat = ? WHERE id = ? AND role = 'juri'");
                    $stmt->execute([$username, $nama_lengkap, $alamat, $id]);
                }
                header("Location: " . BASE_URL . "/admin/master_data.php?success=juri_edit");
            } catch(PDOException $e) {
                header("Location: " . BASE_URL . "/admin/master_data.php?error=juri_username_exists");
            }
            exit;
        } elseif (isset($_POST['action']) && $_POST['action'] == 'delete') {
            $id = (int)$_POST['id'];
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'juri'");
            $stmt->execute([$id]);
            header("Location: " . BASE_URL . "/admin/master_data.php?deleted=juri");
            exit;
        } elseif (isset($_POST['action']) && $_POST['action'] == 'clear_all') {
            $pdo->exec("DELETE FROM users WHERE role = 'juri'");
            header("Location: " . BASE_URL . "/admin/master_data.php?deleted=juri_all");
            exit;
        } elseif (isset($_POST['action']) && $_POST['action'] == 'import_csv') {
            if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
                $file = fopen($_FILES['csv_file']['tmp_name'], 'r');
                $first_line = fgets($file);
                $delimiter = strpos($first_line, ';') !== false ? ';' : ',';
                rewind($file);
                $header = fgetcsv($file, 1000, $delimiter);
                $count = 0;
                while (($row = fgetcsv($file, 1000, $delimiter)) !== false) {
                    if (count($row) >= 3) {
                        try {
                            $password = password_hash('123456', PASSWORD_DEFAULT); // Force default password
                            $stmt = $pdo->prepare("INSERT INTO users (username, password, role, nama_lengkap, alamat) VALUES (?, ?, 'juri', ?, ?)");
                            $stmt->execute([trim($row[0]), $password, trim($row[1]), trim($row[2] ?? '')]);
                            $count++;
                        } catch(PDOException $e) { /* skip duplicate */ }
                    }
                }
                fclose($file);
                header("Location: " . BASE_URL . "/admin/master_data.php?success=juri_import&count=$count");
                exit;
            }
        }
    }
}

// Handle export CSV
if (isset($_GET['export'])) {
    if ($_GET['export'] == 'mmu') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=data_mmu_' . date('Ymd') . '.csv');
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM for UTF-8
        fputcsv($output, ['Nama MMU', 'Ranting', 'Korwil']);
        $rows = $pdo->query("SELECT nama_mmu, ranting, korwil FROM mmu ORDER BY nama_mmu ASC")->fetchAll();
        foreach ($rows as $row) {
            fputcsv($output, [$row['nama_mmu'], $row['ranting'], $row['korwil']]);
        }
        fclose($output);
        exit;
    } elseif ($_GET['export'] == 'juri') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=data_juri_' . date('Ymd') . '.csv');
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        fputcsv($output, ['Username', 'Nama Lengkap', 'Alamat']);
        $rows = $pdo->query("SELECT username, nama_lengkap, alamat FROM users WHERE role = 'juri' ORDER BY nama_lengkap ASC")->fetchAll();
        foreach ($rows as $row) {
            fputcsv($output, [$row['username'], $row['nama_lengkap'], $row['alamat']]);
        }
        fclose($output);
        exit;
    }
}
// Parameter Pencarian & Paginasi MMU
$search_mmu = $_GET['search_mmu'] ?? '';
$page_mmu = isset($_GET['page_mmu']) ? max(1, (int)$_GET['page_mmu']) : 1;
$per_page_mmu = 20;
$offset_mmu = ($page_mmu - 1) * $per_page_mmu;

$where_mmu = "";
$params_mmu = [];
if ($search_mmu !== '') {
    $where_mmu = "WHERE nama_mmu LIKE ? OR ranting LIKE ? OR korwil LIKE ?";
    $sm = "%$search_mmu%";
    $params_mmu = [$sm, $sm, $sm];
}

$stmt_mmu_count = $pdo->prepare("SELECT COUNT(*) FROM mmu $where_mmu");
$stmt_mmu_count->execute($params_mmu);
$total_mmu = $stmt_mmu_count->fetchColumn();
$total_pages_mmu = ceil($total_mmu / $per_page_mmu);

$stmt_mmu = $pdo->prepare("SELECT * FROM mmu $where_mmu ORDER BY nama_mmu ASC LIMIT $per_page_mmu OFFSET $offset_mmu");
$stmt_mmu->execute($params_mmu);
$mmus = $stmt_mmu->fetchAll();

// Parameter Pencarian & Paginasi Juri
$search_juri = $_GET['search_juri'] ?? '';
$page_juri = isset($_GET['page_juri']) ? max(1, (int)$_GET['page_juri']) : 1;
$per_page_juri = 20;
$offset_juri = ($page_juri - 1) * $per_page_juri;

$where_juri = "WHERE role = 'juri'";
$params_juri = [];
if ($search_juri !== '') {
    $where_juri .= " AND (username LIKE ? OR nama_lengkap LIKE ? OR alamat LIKE ?)";
    $sj = "%$search_juri%";
    $params_juri = [$sj, $sj, $sj];
}

$stmt_juri_count = $pdo->prepare("SELECT COUNT(*) FROM users $where_juri");
$stmt_juri_count->execute($params_juri);
$total_juri = $stmt_juri_count->fetchColumn();
$total_pages_juri = ceil($total_juri / $per_page_juri);

$stmt_juri = $pdo->prepare("SELECT * FROM users $where_juri ORDER BY nama_lengkap ASC LIMIT $per_page_juri OFFSET $offset_juri");
$stmt_juri->execute($params_juri);
$juris = $stmt_juri->fetchAll();
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-8">
    <h2 class="text-3xl font-extrabold text-gray-900 tracking-tight">Master Data</h2>
    <p class="text-gray-500 mt-1">Kelola data instansi MMU dan Juri dalam satu tampilan terpusat.</p>
</div>

<!-- Alerts -->
<?php if(isset($_GET['success'])): ?>
    <?php 
    $msg = "Data berhasil disimpan.";
    if($_GET['success'] == 'mmu_add') $msg = "Data MMU berhasil ditambahkan.";
    if($_GET['success'] == 'mmu_edit') $msg = "Data MMU berhasil diperbarui.";
    if($_GET['success'] == 'juri_add') $msg = "Data Juri berhasil ditambahkan.";
    if($_GET['success'] == 'juri_edit') $msg = "Data Juri berhasil diperbarui.";
    if($_GET['success'] == 'mmu_import') $msg = "Import berhasil! " . ($_GET['count'] ?? 0) . " data MMU ditambahkan.";
    if($_GET['success'] == 'juri_import') $msg = "Import berhasil! " . ($_GET['count'] ?? 0) . " data Juri ditambahkan.";
    ?>
    <div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm transition-all">
        <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
        <p class="text-sm text-green-700 font-medium"><?= $msg ?></p>
    </div>
<?php endif; ?>

<?php if(isset($_GET['deleted'])): ?>
    <?php 
    $msg = "Data berhasil dihapus.";
    if($_GET['deleted'] == 'mmu') $msg = "Data MMU beserta data terkait berhasil dihapus.";
    if($_GET['deleted'] == 'mmu_all') $msg = "Semua data MMU berhasil dikosongkan.";
    if($_GET['deleted'] == 'juri') $msg = "Data Juri berhasil dihapus.";
    if($_GET['deleted'] == 'juri_all') $msg = "Semua data Juri berhasil dikosongkan.";
    ?>
    <div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm transition-all">
        <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
        <p class="text-sm text-green-700 font-medium"><?= $msg ?></p>
    </div>
<?php endif; ?>

<?php if(isset($_GET['error'])): ?>
    <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 flex items-start shadow-sm transition-all">
        <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5"></i>
        <p class="text-sm text-red-600 font-medium">Gagal! Username mungkin sudah digunakan oleh Juri lain.</p>
    </div>
<?php endif; ?>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-8">
    <!-- KOLOM MMU -->
    <div class="flex flex-col space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="text-xl font-bold text-gray-800 flex items-center">
                <div class="w-8 h-8 rounded-lg bg-gradient-to-tr from-tosca to-green text-white flex items-center justify-center mr-3 shadow-md">
                    <i class="ph ph-buildings"></i>
                </div>
                Data MMU
            </h3>
            <button onclick="document.getElementById('modal-add-mmu').classList.remove('hidden')" class="btn-primary text-sm px-4 py-2 rounded-xl flex items-center font-medium shadow-md transition-all hover-scale">
                <i class="ph ph-plus-circle text-lg mr-2"></i> Tambah MMU
            </button>
        </div>

        <!-- Toolbar MMU -->
        <div class="flex flex-col gap-2 bg-white/50 p-2 rounded-xl border border-gray-100">
            <div class="flex items-center gap-2 w-full">
                <form method="GET" action="" class="relative w-full xl:max-w-xs">
                    <?php if($search_juri !== ''): ?><input type="hidden" name="search_juri" value="<?= htmlspecialchars($search_juri) ?>"><?php endif; ?>
                    <?php if($page_juri > 1): ?><input type="hidden" name="page_juri" value="<?= $page_juri ?>"><?php endif; ?>
                    <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                    <input type="text" name="search_mmu" value="<?= htmlspecialchars($search_mmu) ?>" placeholder="Cari MMU..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none transition-all">
                </form>
                <button type="button" onclick="document.getElementById('mmu-action-buttons').classList.toggle('hidden')" class="px-3 py-2 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-700 shrink-0">
                    <i class="ph ph-sliders-horizontal md:mr-1.5"></i> <span class="hidden md:inline">Aksi</span>
                </button>
            </div>
            
            <div id="mmu-action-buttons" class="hidden flex flex-wrap items-center gap-2 pt-2 border-t border-gray-100">
                <?php if($search_mmu !== ''): ?>
                <a href="<?= BASE_URL ?>/admin/master_data.php?<?= http_build_query(array_filter(['search_juri' => $search_juri, 'page_juri' => $page_juri > 1 ? $page_juri : null])) ?>" class="px-3 py-2 text-sm bg-gray-100 text-gray-600 rounded-xl hover:bg-gray-200 transition-colors flex items-center shrink-0">
                    <i class="ph ph-x mr-1.5"></i> Reset
                </a>
                <?php endif; ?>
                <button onclick="document.getElementById('modal-import-mmu').classList.remove('hidden')" class="px-3 py-2 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-600 shrink-0" title="Import CSV">
                    <i class="ph ph-upload-simple mr-1.5"></i> Import
                </button>
                <a href="<?= BASE_URL ?>/admin/master_data.php?export=mmu" class="px-3 py-2 text-sm border border-tosca text-tosca rounded-xl hover:bg-tosca/5 transition-colors flex items-center shrink-0" title="Export CSV">
                    <i class="ph ph-download-simple mr-1.5"></i> Export CSV
                </a>
                <form method="POST" action="" onsubmit="return confirm('PERINGATAN: Semua data MMU akan dihapus permanen beserta data murid terkait. Lanjutkan?');" class="inline shrink-0">
                    <input type="hidden" name="type" value="mmu">
                    <input type="hidden" name="action" value="clear_all">
                    <button type="submit" class="px-3 py-2 text-sm border border-red-200 rounded-xl hover:bg-red-50 transition-colors flex items-center text-red-500" title="Kosongkan Data">
                        <i class="ph ph-trash mr-1.5"></i> Kosongkan
                    </button>
                </form>
            </div>
        </div>
        
        <div class="bg-white/80 backdrop-blur-xl rounded-2xl shadow-[0_8px_30px_rgb(0,0,0,0.04)] border border-gray-100 flex-1 overflow-hidden">
            <div class="overflow-x-auto h-[600px] custom-scrollbar">
                <table class="w-full text-left border-collapse" id="table-mmu">
                    <thead class="sticky top-0 bg-white/90 backdrop-blur-sm z-10 shadow-sm">
                        <tr>
                            <th class="py-2.5 px-4 font-semibold text-gray-600 text-sm border-b border-gray-100">Nama MMU</th>
                            <th class="py-2.5 px-4 font-semibold text-gray-600 text-sm border-b border-gray-100">Korwil</th>
                            <th class="py-2.5 px-4 font-semibold text-gray-600 text-sm border-b border-gray-100 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php foreach($mmus as $mmu): ?>
                        <tr class="hover:bg-gray-50/80 transition-colors group">
                            <td class="py-2.5 px-4">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 rounded-full bg-tosca/10 text-tosca flex items-center justify-center font-bold mr-3 group-hover:bg-tosca group-hover:text-white transition-colors">
                                        <?= substr($mmu['nama_mmu'], 0, 1) ?>
                                    </div>
                                    <div>
                                        <div class="font-semibold text-gray-800"><?= htmlspecialchars($mmu['nama_mmu']) ?></div>
                                        <div class="text-xs text-gray-400 mt-0.5">Ranting: <?= htmlspecialchars($mmu['ranting'] ?: '-') ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-2.5 px-4 text-sm text-gray-600"><?= htmlspecialchars($mmu['korwil'] ?? '') ?></td>
                            <td class="py-2.5 px-4 text-right whitespace-nowrap">
                                <button onclick="openModalEditMmu(<?= $mmu['id'] ?>, '<?= htmlspecialchars(addslashes($mmu['nama_mmu'])) ?>', '<?= htmlspecialchars(addslashes($mmu['ranting'] ?? '')) ?>', '<?= htmlspecialchars(addslashes($mmu['korwil'] ?? '')) ?>')" class="p-2 text-blue-500 bg-blue-50 hover:bg-blue-100 hover:text-blue-600 rounded-lg transition-colors mr-1" title="Edit">
                                    <i class="ph ph-pencil-simple text-lg"></i>
                                </button>
                                <form method="POST" action="" class="inline-block" onsubmit="return confirm('Yakin ingin menghapus MMU ini? Seluruh data murid dan nilai terkait juga akan terhapus.');">
                                    <input type="hidden" name="type" value="mmu">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $mmu['id'] ?>">
                                    <button type="submit" class="p-2 text-red-500 bg-red-50 hover:bg-red-100 hover:text-red-600 rounded-lg transition-colors" title="Hapus">
                                        <i class="ph ph-trash text-lg"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if(count($mmus) == 0): ?>
                        <tr>
                            <td colspan="3" class="py-12 px-6 text-center text-gray-400 flex flex-col items-center">
                                <i class="ph ph-buildings text-4xl mb-3 text-gray-300"></i>
                                Belum ada data MMU.
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php 
            require_once __DIR__ . '/../includes/pagination.php';
            $params_m = [];
            if ($search_mmu !== '') $params_m['search_mmu'] = $search_mmu;
            if ($search_juri !== '') $params_m['search_juri'] = $search_juri;
            if ($page_juri > 1) $params_m['page_juri'] = $page_juri;
            renderPagination($total_pages_mmu, $page_mmu, '', $params_m, 'page_mmu');
            ?>
        </div>
    </div>

    <!-- KOLOM JURI -->
    <div class="flex flex-col space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="text-xl font-bold text-gray-800 flex items-center">
                <div class="w-8 h-8 rounded-lg bg-gradient-to-tr from-tosca to-green text-white flex items-center justify-center mr-3 shadow-md">
                    <i class="ph ph-gavel"></i>
                </div>
                Data Juri
            </h3>
            <button onclick="openModalAddJuri()" class="btn-primary text-sm px-4 py-2 rounded-xl flex items-center font-medium shadow-md transition-all hover-scale">
                <i class="ph ph-plus-circle text-lg mr-2"></i> Tambah Juri
            </button>
        </div>

        <!-- Toolbar Juri -->
        <div class="flex flex-col gap-2 bg-white/50 p-2 rounded-xl border border-gray-100">
            <div class="flex items-center gap-2 w-full">
                <form method="GET" action="" class="relative w-full xl:max-w-xs">
                    <?php if($search_mmu !== ''): ?><input type="hidden" name="search_mmu" value="<?= htmlspecialchars($search_mmu) ?>"><?php endif; ?>
                    <?php if($page_mmu > 1): ?><input type="hidden" name="page_mmu" value="<?= $page_mmu ?>"><?php endif; ?>
                    <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                    <input type="text" name="search_juri" value="<?= htmlspecialchars($search_juri) ?>" placeholder="Cari Juri..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none transition-all">
                </form>
                <button type="button" onclick="document.getElementById('juri-action-buttons').classList.toggle('hidden')" class="px-3 py-2 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-700 shrink-0">
                    <i class="ph ph-sliders-horizontal md:mr-1.5"></i> <span class="hidden md:inline">Aksi</span>
                </button>
            </div>
            
            <div id="juri-action-buttons" class="hidden flex flex-wrap items-center gap-2 pt-2 border-t border-gray-100">
                <?php if($search_juri !== ''): ?>
                <a href="<?= BASE_URL ?>/admin/master_data.php?<?= http_build_query(array_filter(['search_mmu' => $search_mmu, 'page_mmu' => $page_mmu > 1 ? $page_mmu : null])) ?>" class="px-3 py-2 text-sm bg-gray-100 text-gray-600 rounded-xl hover:bg-gray-200 transition-colors flex items-center shrink-0">
                    <i class="ph ph-x mr-1.5"></i> Reset
                </a>
                <?php endif; ?>
                <button onclick="document.getElementById('modal-import-juri').classList.remove('hidden')" class="px-3 py-2 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors flex items-center text-gray-600 shrink-0" title="Import CSV">
                    <i class="ph ph-upload-simple mr-1.5"></i> Import
                </button>
                <a href="<?= BASE_URL ?>/admin/master_data.php?export=juri" class="px-3 py-2 text-sm border border-tosca text-tosca rounded-xl hover:bg-tosca/5 transition-colors flex items-center shrink-0" title="Export CSV">
                    <i class="ph ph-download-simple mr-1.5"></i> Export CSV
                </a>
                <form method="POST" action="" onsubmit="return confirm('PERINGATAN: Semua data Juri akan dihapus permanen. Lanjutkan?');" class="inline shrink-0">
                    <input type="hidden" name="type" value="juri">
                    <input type="hidden" name="action" value="clear_all">
                    <button type="submit" class="px-3 py-2 text-sm border border-red-200 rounded-xl hover:bg-red-50 transition-colors flex items-center text-red-500" title="Kosongkan Data">
                        <i class="ph ph-trash mr-1.5"></i> Kosongkan
                    </button>
                </form>
            </div>
        </div>
        
        <div class="bg-white/80 backdrop-blur-xl rounded-2xl shadow-[0_8px_30px_rgb(0,0,0,0.04)] border border-gray-100 flex-1 overflow-hidden">
            <div class="overflow-x-auto h-[600px] custom-scrollbar">
                <table class="w-full text-left border-collapse" id="table-juri">
                    <thead class="sticky top-0 bg-white/90 backdrop-blur-sm z-10 shadow-sm">
                        <tr>
                            <th class="py-2.5 px-4 font-semibold text-gray-600 text-sm border-b border-gray-100">Juri</th>
                            <th class="py-2.5 px-4 font-semibold text-gray-600 text-sm border-b border-gray-100">Alamat</th>
                            <th class="py-2.5 px-4 font-semibold text-gray-600 text-sm border-b border-gray-100 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php foreach($juris as $u): ?>
                        <tr class="hover:bg-gray-50/80 transition-colors group">
                            <td class="py-2.5 px-4">
                                <div class="flex items-center">
                                    <div class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center font-bold mr-3 shadow-sm group-hover:bg-blue-600 group-hover:text-white transition-colors">
                                        <?= substr($u['nama_lengkap'], 0, 1) ?>
                                    </div>
                                    <div>
                                        <div class="font-semibold text-gray-800"><?= htmlspecialchars($u['nama_lengkap']) ?></div>
                                        <div class="text-xs text-gray-500 font-mono mt-0.5">@<?= htmlspecialchars($u['username']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-2.5 px-4 text-sm text-gray-600"><?= htmlspecialchars($u['alamat'] ?: '-') ?></td>
                            <td class="py-2.5 px-4 text-right whitespace-nowrap">
                                <button onclick="openModalEditJuri(<?= $u['id'] ?>, '<?= htmlspecialchars(addslashes($u['username'])) ?>', '<?= htmlspecialchars(addslashes($u['nama_lengkap'])) ?>', '<?= htmlspecialchars(addslashes($u['alamat'] ?? '')) ?>')" class="p-2 text-blue-500 bg-blue-50 hover:bg-blue-100 hover:text-blue-600 rounded-lg transition-colors mr-1" title="Edit">
                                    <i class="ph ph-pencil-simple text-lg"></i>
                                </button>
                                <form method="POST" action="" class="inline-block" onsubmit="return confirm('Yakin ingin menghapus juri ini? Semua penugasannya juga akan terhapus.');">
                                    <input type="hidden" name="type" value="juri">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $u['id'] ?>">
                                    <button type="submit" class="p-2 text-red-500 bg-red-50 hover:bg-red-100 hover:text-red-600 rounded-lg transition-colors" title="Hapus">
                                        <i class="ph ph-trash text-lg"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if(count($juris) == 0): ?>
                        <tr>
                            <td colspan="3" class="py-12 px-6 text-center text-gray-400 flex flex-col items-center">
                                <i class="ph ph-gavel text-4xl mb-3 text-gray-300"></i>
                                Belum ada data juri terdaftar.
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php 
            $params_j = [];
            if ($search_juri !== '') $params_j['search_juri'] = $search_juri;
            if ($search_mmu !== '') $params_j['search_mmu'] = $search_mmu;
            if ($page_mmu > 1) $params_j['page_mmu'] = $page_mmu;
            renderPagination($total_pages_juri, $page_juri, '', $params_j, 'page_juri');
            ?>
        </div>
    </div>
</div>

<!-- ======================= -->
<!-- MODALS -->
<!-- ======================= -->

<!-- Modal Add MMU -->
<div id="modal-add-mmu" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4 transition-opacity">
    <div class="bg-white rounded-2xl w-full max-w-md overflow-hidden shadow-2xl transform transition-all">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800 flex items-center">
                <i class="ph ph-buildings text-tosca mr-2"></i> Tambah MMU
            </h3>
            <button onclick="document.getElementById('modal-add-mmu').classList.add('hidden')" class="text-gray-400 hover:text-gray-700 transition-colors">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>
        <form method="POST" action="" class="p-6">
            <input type="hidden" name="type" value="mmu">
            <input type="hidden" name="action" value="add">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama MMU</label>
                    <input type="text" name="nama_mmu" required class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none" placeholder="Contoh: MMU Miftahul Ulum">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Ranting</label>
                    <input type="text" name="ranting" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none" placeholder="Nama Ranting">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Korwil</label>
                    <textarea name="korwil" rows="3" required class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none resize-none" placeholder="Nama Korwil"></textarea>
                </div>
            </div>
            <div class="mt-8 flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-add-mmu').classList.add('hidden')" class="px-5 py-2.5 text-sm font-medium border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50 transition-colors">Batal</button>
                <button type="submit" class="px-5 py-2.5 text-sm font-medium btn-primary rounded-xl shadow-md">Simpan MMU</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit MMU -->
<div id="modal-edit-mmu" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4 transition-opacity">
    <div class="bg-white rounded-2xl w-full max-w-md overflow-hidden shadow-2xl transform transition-all">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800 flex items-center">
                <i class="ph ph-pencil-simple text-tosca mr-2"></i> Edit Data MMU
            </h3>
            <button onclick="document.getElementById('modal-edit-mmu').classList.add('hidden')" class="text-gray-400 hover:text-gray-700 transition-colors">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>
        <form method="POST" action="" class="p-6">
            <input type="hidden" name="type" value="mmu">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="edit-mmu-id" value="">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama MMU</label>
                    <input type="text" name="nama_mmu" id="edit-mmu-nama" required class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Ranting</label>
                    <input type="text" name="ranting" id="edit-mmu-ranting" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Korwil</label>
                    <textarea name="korwil" id="edit-mmu-korwil" rows="3" required class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none resize-none"></textarea>
                </div>
            </div>
            <div class="mt-8 flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-edit-mmu').classList.add('hidden')" class="px-5 py-2.5 text-sm font-medium border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50 transition-colors">Batal</button>
                <button type="submit" class="px-5 py-2.5 text-sm font-medium btn-primary rounded-xl shadow-md">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Import MMU -->
<div id="modal-import-mmu" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800"><i class="ph ph-upload-simple text-tosca mr-2"></i> Import Data MMU</h3>
            <button onclick="document.getElementById('modal-import-mmu').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" class="p-6">
            <input type="hidden" name="type" value="mmu">
            <input type="hidden" name="action" value="import_csv">
            <div class="mb-4 text-sm text-gray-600 bg-gray-50 p-3 rounded-lg border border-gray-100">
                <p class="font-bold mb-1">Format CSV yang didukung:</p>
                <ul class="list-disc ml-5 mb-3">
                    <li>Kolom 1: Nama MMU</li>
                    <li>Kolom 2: Ranting</li>
                    <li>Kolom 3: Korwil</li>
                </ul>
                <a href="<?= BASE_URL ?>/admin/download_template.php?type=mmu" class="text-tosca hover:underline text-sm font-medium"><i class="ph ph-download-simple mr-1"></i> Download Template CSV</a>
            </div>
            <input type="file" name="csv_file" accept=".csv" required class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-tosca/10 file:text-tosca hover:file:bg-tosca/20 transition-colors">
            <div class="mt-6 flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-import-mmu').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 btn-primary rounded-xl shadow-md">Upload & Import</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Import Juri -->
<div id="modal-import-juri" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800"><i class="ph ph-upload-simple text-tosca mr-2"></i> Import Data Juri</h3>
            <button onclick="document.getElementById('modal-import-juri').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" class="p-6">
            <input type="hidden" name="type" value="juri">
            <input type="hidden" name="action" value="import_csv">
            <div class="mb-4 text-sm text-gray-600 bg-gray-50 p-3 rounded-lg border border-gray-100">
                <p class="font-bold mb-1">Format CSV yang didukung:</p>
                <ul class="list-disc ml-5 mb-3">
                    <li>Kolom 1: Username</li>
                    <li>Kolom 2: Nama Lengkap</li>
                    <li>Kolom 3: Alamat (Opsional)</li>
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
<div id="modal-form-juri" class="fixed inset-0 bg-black/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4 transition-opacity">
    <div class="bg-white rounded-2xl w-full max-w-md overflow-hidden shadow-2xl transform transition-all">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800 flex items-center" id="juri-modal-title">
                <i class="ph ph-gavel text-tosca mr-2"></i> Tambah Juri Baru
            </h3>
            <button onclick="closeModalJuri()" class="text-gray-400 hover:text-gray-700 transition-colors">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>
        <form method="POST" action="" class="p-6">
            <input type="hidden" name="type" value="juri">
            <input type="hidden" name="action" id="form-juri-action" value="add">
            <input type="hidden" name="id" id="form-juri-id" value="">
            
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Username Login</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="ph ph-at text-gray-400"></i>
                        </div>
                        <input type="text" name="username" id="form-juri-username" required class="w-full pl-9 pr-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none" placeholder="juri_nama">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Lengkap Juri</label>
                    <input type="text" name="nama_lengkap" id="form-juri-nama" required class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none" placeholder="Nama Juri beserta gelar">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Alamat Domisili</label>
                    <textarea name="alamat" id="form-juri-alamat" rows="2" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none resize-none" placeholder="Alamat asal juri"></textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="ph ph-lock-key text-gray-400"></i>
                        </div>
                        <input type="password" name="password" id="form-juri-password" class="w-full pl-9 pr-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none" placeholder="••••••••">
                    </div>
                    <p class="text-xs text-gray-500 mt-1.5 flex items-center" id="juri-pass-help">
                        <i class="ph ph-info mr-1"></i> Wajib diisi untuk Juri baru.
                    </p>
                </div>
            </div>
            <div class="mt-8 flex justify-end space-x-3">
                <button type="button" onclick="closeModalJuri()" class="px-5 py-2.5 text-sm font-medium border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50 transition-colors">Batal</button>
                <button type="submit" class="px-5 py-2.5 text-sm font-medium btn-primary rounded-xl shadow-md">Simpan Juri</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModalEditMmu(id, nama, ranting, korwil) {
    document.getElementById('edit-mmu-id').value = id;
    document.getElementById('edit-mmu-nama').value = nama;
    document.getElementById('edit-mmu-ranting').value = ranting;
    document.getElementById('edit-mmu-korwil').value = korwil;
    document.getElementById('modal-edit-mmu').classList.remove('hidden');
}

function openModalAddJuri() {
    document.getElementById('juri-modal-title').innerHTML = '<i class="ph ph-gavel text-tosca mr-2"></i> Tambah Juri Baru';
    document.getElementById('form-juri-action').value = 'add';
    document.getElementById('form-juri-id').value = '';
    document.getElementById('form-juri-username').value = '';
    document.getElementById('form-juri-nama').value = '';
    document.getElementById('form-juri-alamat').value = '';
    document.getElementById('form-juri-password').required = true;
    document.getElementById('juri-pass-help').innerHTML = '<i class="ph ph-info mr-1"></i> Wajib diisi untuk Juri baru.';
    document.getElementById('modal-form-juri').classList.remove('hidden');
}

function openModalEditJuri(id, username, nama, alamat) {
    document.getElementById('juri-modal-title').innerHTML = '<i class="ph ph-pencil-simple text-tosca mr-2"></i> Edit Data Juri';
    document.getElementById('form-juri-action').value = 'edit';
    document.getElementById('form-juri-id').value = id;
    document.getElementById('form-juri-username').value = username;
    document.getElementById('form-juri-nama').value = nama;
    document.getElementById('form-juri-alamat').value = alamat;
    document.getElementById('form-juri-password').required = false;
    document.getElementById('juri-pass-help').innerHTML = '<i class="ph ph-info mr-1"></i> Biarkan kosong jika tidak ingin mengubah sandi.';
    document.getElementById('modal-form-juri').classList.remove('hidden');
}

function closeModalJuri() {
    document.getElementById('modal-form-juri').classList.add('hidden');
}

// Search table function
function searchTable(inputId, tableId) {
    const input = document.getElementById(inputId).value.toLowerCase();
    const table = document.getElementById(tableId);
    const rows = table.querySelectorAll('tbody tr');
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(input) ? '' : 'none';
    });
}
</script>

<style>
/* Custom scrollbar for table containers */
.custom-scrollbar::-webkit-scrollbar {
    width: 6px;
    height: 6px;
}
.custom-scrollbar::-webkit-scrollbar-track {
    background: #f8fafc;
    border-radius: 4px;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
    background: #cbd5e1;
    border-radius: 4px;
}
.custom-scrollbar::-webkit-scrollbar-thumb:hover {
    background: #94a3b8;
}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
