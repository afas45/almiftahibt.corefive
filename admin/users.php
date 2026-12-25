<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');
ensureKorwilSchema($pdo);
repairOrphanMmuUsers($pdo);

// =====================================================
// HANDLE IMPORT (Update nama/password from CSV)
// =====================================================
$import_results = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'import_users') {
    if (isset($_FILES['import_file']) && $_FILES['import_file']['error'] === 0) {
        $ext = strtolower(pathinfo($_FILES['import_file']['name'], PATHINFO_EXTENSION));
        if ($ext === 'csv') {
            $handle = fopen($_FILES['import_file']['tmp_name'], 'r');
            $header = fgetcsv($handle); // skip header row
            $updated = 0; $skipped = 0;
            while (($row = fgetcsv($handle)) !== false) {
                if (count($row) < 2) { $skipped++; continue; }
                $username    = trim($row[0] ?? '');
                $nama_baru   = trim($row[1] ?? '');
                $pass_baru   = trim($row[2] ?? '');
                if ($username === '') { $skipped++; continue; }

                $fields = []; $params = [];
                if ($nama_baru !== '') { $fields[] = 'nama_lengkap = ?'; $params[] = $nama_baru; }
                if ($pass_baru !== '') { $fields[] = 'password = ?'; $params[] = password_hash($pass_baru, PASSWORD_DEFAULT); }
                if (empty($fields)) { $skipped++; continue; }

                $params[] = $username;
                $stmt = $pdo->prepare("UPDATE users SET " . implode(', ', $fields) . " WHERE username = ?");
                $stmt->execute($params);
                if ($stmt->rowCount() > 0) $updated++; else $skipped++;
            }
            fclose($handle);
            $import_results = ['updated' => $updated, 'skipped' => $skipped];
        } else {
            $import_results = ['error' => 'Format file harus CSV.'];
        }
    } else {
        $import_results = ['error' => 'Gagal membaca file.'];
    }
}

// =====================================================
// HANDLE ADD
// =====================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $username     = trim($_POST['username']);
    $password     = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $role         = $_POST['role'];
    $nama_lengkap = trim($_POST['nama_lengkap']);
    $mmu_id       = ($role === 'mmu') ? $_POST['mmu_id'] : null;
    $korwil       = ($role === 'korwil') ? trim($_POST['korwil'] ?? '') : null;

    if ($role === 'korwil' && $korwil === '') {
        header("Location: " . BASE_URL . "/admin/users.php?error=korwil_required");
        exit;
    }

    try {
        $stmt = $pdo->prepare("INSERT INTO users (username, password, role, mmu_id, korwil, nama_lengkap) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$username, $password, $role, $mmu_id, $korwil, $nama_lengkap]);
        header("Location: " . BASE_URL . "/admin/users.php?success=1");
    } catch(PDOException $e) {
        header("Location: " . BASE_URL . "/admin/users.php?error=username_exists");
    }
    exit;
}

// =====================================================
// HANDLE EDIT
// =====================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $id           = (int)$_POST['id'];
    $nama_lengkap = trim($_POST['nama_lengkap']);
    $username     = trim($_POST['username']);
    $new_pass     = trim($_POST['password'] ?? '');
    $korwil_edit  = trim($_POST['korwil'] ?? '');
    $mmu_id_edit  = isset($_POST['mmu_id']) && (int)$_POST['mmu_id'] > 0 ? (int)$_POST['mmu_id'] : null;

    $roleStmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
    $roleStmt->execute([$id]);
    $targetRole = $roleStmt->fetchColumn();

    if ($targetRole === 'korwil') {
        if ($new_pass !== '') {
            $stmt = $pdo->prepare("UPDATE users SET nama_lengkap=?, username=?, password=?, korwil=? WHERE id=?");
            $stmt->execute([$nama_lengkap, $username, password_hash($new_pass, PASSWORD_DEFAULT), $korwil_edit, $id]);
        } else {
            $stmt = $pdo->prepare("UPDATE users SET nama_lengkap=?, username=?, korwil=? WHERE id=?");
            $stmt->execute([$nama_lengkap, $username, $korwil_edit, $id]);
        }
    } elseif ($targetRole === 'mmu') {
        if ($new_pass !== '') {
            $stmt = $pdo->prepare("UPDATE users SET nama_lengkap=?, username=?, password=?, mmu_id=? WHERE id=?");
            $stmt->execute([$nama_lengkap, $username, password_hash($new_pass, PASSWORD_DEFAULT), $mmu_id_edit, $id]);
        } else {
            $stmt = $pdo->prepare("UPDATE users SET nama_lengkap=?, username=?, mmu_id=? WHERE id=?");
            $stmt->execute([$nama_lengkap, $username, $mmu_id_edit, $id]);
        }
    } else {
        if ($new_pass !== '') {
            $stmt = $pdo->prepare("UPDATE users SET nama_lengkap=?, username=?, password=? WHERE id=?");
            $stmt->execute([$nama_lengkap, $username, password_hash($new_pass, PASSWORD_DEFAULT), $id]);
        } else {
            $stmt = $pdo->prepare("UPDATE users SET nama_lengkap=?, username=? WHERE id=?");
            $stmt->execute([$nama_lengkap, $username, $id]);
        }
    }
    header("Location: " . BASE_URL . "/admin/users.php?edited=1");
    exit;
}

// =====================================================
// HANDLE DELETE
// =====================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $id = (int)$_POST['id'];
    if ($id != $_SESSION['user_id']) {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$id]);
        header("Location: " . BASE_URL . "/admin/users.php?deleted=1");
    }
    exit;
}

// =====================================================
// HANDLE CLEAR ALL NON-ADMIN USERS
// =====================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'clear_non_admin') {
    $stmt = $pdo->prepare("DELETE FROM users WHERE role <> 'admin' AND id <> ?");
    $stmt->execute([(int)$_SESSION['user_id']]);
    $deleted_count = $stmt->rowCount();
    header("Location: " . BASE_URL . "/admin/users.php?cleared=1&count=" . $deleted_count);
    exit;
}

// =====================================================
// HANDLE EXPORT CSV
// =====================================================
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $users_exp = $pdo->query("SELECT u.nama_lengkap, u.username, u.role, m.nama_mmu FROM users u LEFT JOIN mmu m ON u.mmu_id = m.id ORDER BY u.role, u.nama_lengkap ASC")->fetchAll();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="pengguna_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    // BOM for Excel
    fputs($out, "\xEF\xBB\xBF");
    fputcsv($out, ['username', 'nama_baru', 'password_baru']);
    foreach ($users_exp as $u) {
        fputcsv($out, [$u['username'], $u['nama_lengkap'], '']);
    }
    fclose($out);
    exit;
}

// =====================================================
// FETCH DATA WITH SEARCH
// =====================================================
$search = trim($_GET['q'] ?? '');
$role_filter = trim($_GET['role'] ?? '');

$sql = "SELECT u.*, m.nama_mmu FROM users u LEFT JOIN mmu m ON u.mmu_id = m.id WHERE 1=1";
$params = [];
if ($search !== '') {
    $sql .= " AND (u.nama_lengkap LIKE ? OR u.username LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if ($role_filter !== '') {
    $sql .= " AND u.role = ?";
    $params[] = $role_filter;
}
$sql .= " ORDER BY u.role, u.nama_lengkap ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$mmus = $pdo->query("SELECT id, nama_mmu FROM mmu ORDER BY nama_mmu ASC")->fetchAll();
$korwils = $pdo->query("SELECT DISTINCT korwil FROM mmu WHERE korwil IS NOT NULL AND korwil != '' ORDER BY korwil ASC")->fetchAll(PDO::FETCH_COLUMN);
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
    <div>
        <h2 class="text-2xl font-bold text-gray-800">Manajemen Pengguna</h2>
        <p class="text-gray-500">Kelola akun Admin, Korwil, Operator MMU, dan Juri.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <button onclick="document.getElementById('modal-import').classList.remove('hidden')"
                class="px-4 py-2 rounded-xl border border-tosca text-tosca bg-tosca/5 hover:bg-tosca/10 font-medium flex items-center gap-2 text-sm transition-all">
            <i class="ph ph-upload-simple text-lg"></i> Import
        </button>
        <a href="?export=csv&q=<?= urlencode($search) ?>&role=<?= urlencode($role_filter) ?>"
           class="px-4 py-2 rounded-xl border border-green text-green bg-green/5 hover:bg-green/10 font-medium flex items-center gap-2 text-sm transition-all">
            <i class="ph ph-download-simple text-lg"></i> Export CSV
        </a>
        <button onclick="document.getElementById('modal-add').classList.remove('hidden')"
                class="btn-primary px-4 py-2 rounded-xl flex items-center font-medium shadow-md gap-2 text-sm">
            <i class="ph ph-user-plus text-lg"></i> Tambah Pengguna
        </button>
        <form method="POST" action="" onsubmit="return confirm('PERINGATAN: Semua data pengguna selain Admin (Juri, Operator MMU, dan Korwil) beserta data penugasan terkait akan dihapus permanen. Akun Admin tidak akan terhapus. Lanjutkan?');" class="inline">
            <input type="hidden" name="action" value="clear_non_admin">
            <button type="submit"
                    class="px-4 py-2 rounded-xl border border-red-200 text-red-600 bg-red-50 hover:bg-red-100 font-medium flex items-center gap-2 text-sm transition-all">
                <i class="ph ph-trash text-lg"></i> Kosongkan Users
            </button>
        </form>
    </div>
</div>

<!-- Alerts -->
<?php if(isset($_GET['success'])): ?>
<div class="mb-4 p-4 rounded-xl bg-green-50 border border-green-200 flex items-center gap-3">
    <i class="ph ph-check-circle text-green-500 text-xl"></i>
    <p class="text-sm text-green-700 font-medium">Pengguna berhasil ditambahkan.</p>
</div>
<?php endif; ?>
<?php if(isset($_GET['edited'])): ?>
<div class="mb-4 p-4 rounded-xl bg-blue-50 border border-blue-200 flex items-center gap-3">
    <i class="ph ph-pencil-simple text-blue-500 text-xl"></i>
    <p class="text-sm text-blue-700 font-medium">Data pengguna berhasil diperbarui.</p>
</div>
<?php endif; ?>
<?php if(isset($_GET['deleted'])): ?>
<div class="mb-4 p-4 rounded-xl bg-orange-50 border border-orange-200 flex items-center gap-3">
    <i class="ph ph-trash text-orange-500 text-xl"></i>
    <p class="text-sm text-orange-700 font-medium">Pengguna berhasil dihapus.</p>
</div>
<?php endif; ?>
<?php if(isset($_GET['cleared'])): ?>
<div class="mb-4 p-4 rounded-xl bg-orange-50 border border-orange-200 flex items-center gap-3">
    <i class="ph ph-check-circle text-orange-500 text-xl"></i>
    <p class="text-sm text-orange-700 font-medium">
        Semua pengguna non-Admin berhasil dikosongkan (<strong><?= (int)($_GET['count'] ?? 0) ?></strong> akun dihapus). Akun Admin tetap dipertahankan.
    </p>
</div>
<?php endif; ?>
<?php if(isset($_GET['error'])): ?>
<div class="mb-4 p-4 rounded-xl bg-red-50 border border-red-200 flex items-center gap-3">
    <i class="ph ph-warning-circle text-red-500 text-xl"></i>
    <p class="text-sm text-red-600 font-medium">
        <?= $_GET['error'] === 'korwil_required' ? 'Gagal menambahkan pengguna. Nama Korwil wajib diisi untuk role Korwil.' : 'Gagal menambahkan pengguna. Username sudah digunakan.' ?>
    </p>
</div>
<?php endif; ?>
<?php if (!empty($import_results)): ?>
<div class="mb-4 p-4 rounded-xl <?= isset($import_results['error']) ? 'bg-red-50 border-red-200' : 'bg-green-50 border-green-200' ?> border flex items-center gap-3">
    <i class="ph <?= isset($import_results['error']) ? 'ph-warning-circle text-red-500' : 'ph-check-circle text-green-500' ?> text-xl"></i>
    <p class="text-sm <?= isset($import_results['error']) ? 'text-red-600' : 'text-green-700' ?> font-medium">
        <?= isset($import_results['error']) ? $import_results['error'] : "Import selesai: <strong>{$import_results['updated']}</strong> diperbarui, <strong>{$import_results['skipped']}</strong> dilewati." ?>
    </p>
</div>
<?php endif; ?>

<!-- Search & Filter -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 mb-4">
    <form method="GET" action="" class="flex flex-wrap gap-3 items-end">
        <div class="flex-1 min-w-[200px]">
            <label class="block text-xs font-semibold text-gray-500 mb-1">Cari Pengguna</label>
            <div class="relative">
                <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                <input type="text" name="q" value="<?= htmlspecialchars($search) ?>"
                       placeholder="Cari nama atau username..."
                       class="w-full pl-9 pr-3 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm">
            </div>
        </div>
        <div class="min-w-[150px]">
            <label class="block text-xs font-semibold text-gray-500 mb-1">Filter Role</label>
            <select name="role" class="w-full px-3 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca text-sm">
                <option value="">Semua Role</option>
                <option value="admin"  <?= $role_filter==='admin'  ? 'selected' : '' ?>>Admin</option>
                <option value="korwil" <?= $role_filter==='korwil' ? 'selected' : '' ?>>Korwil</option>
                <option value="juri"   <?= $role_filter==='juri'   ? 'selected' : '' ?>>Juri</option>
                <option value="mmu"    <?= $role_filter==='mmu'    ? 'selected' : '' ?>>Operator MMU</option>
            </select>
        </div>
        <button type="submit" class="btn-primary px-5 py-2 rounded-xl text-sm font-semibold">Cari</button>
        <?php if ($search !== '' || $role_filter !== ''): ?>
        <a href="?" class="px-4 py-2 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-50">Reset</a>
        <?php endif; ?>
    </form>
</div>

<!-- Table -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
        <span class="text-sm text-gray-500">Menampilkan <strong><?= count($users) ?></strong> pengguna</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr>
                    <th class="py-2.5 px-4 bg-gray-50 font-semibold text-gray-500 text-xs border-b border-gray-100 uppercase tracking-wider">Nama Lengkap</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-semibold text-gray-500 text-xs border-b border-gray-100 uppercase tracking-wider">Username</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-semibold text-gray-500 text-xs border-b border-gray-100 uppercase tracking-wider">Role & Afiliasi</th>
                    <th class="py-2.5 px-4 bg-gray-50 font-semibold text-gray-500 text-xs border-b border-gray-100 text-right uppercase tracking-wider">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach($users as $u): ?>
                <tr class="hover:bg-gray-50/60 transition-colors">
                    <td class="py-3 px-4">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-full bg-gradient-to-tr from-tosca to-green text-white flex items-center justify-center font-bold text-sm shadow-sm shrink-0">
                                <?= mb_strtoupper(mb_substr($u['nama_lengkap'], 0, 1)) ?>
                            </div>
                            <span class="font-medium text-gray-800 text-sm"><?= htmlspecialchars($u['nama_lengkap']) ?></span>
                        </div>
                    </td>
                    <td class="py-3 px-4 text-sm text-gray-600 font-mono"><?= htmlspecialchars($u['username']) ?></td>
                    <td class="py-3 px-4">
                        <?php if($u['role'] == 'admin'): ?>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-purple-100 text-purple-800">
                                <i class="ph ph-shield-star mr-1"></i>Admin
                            </span>
                        <?php elseif($u['role'] == 'korwil'): ?>
                            <div class="flex flex-col gap-0.5">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 w-max">
                                    <i class="ph ph-map-pin-area mr-1"></i>Korwil
                                </span>
                                <span class="text-xs text-gray-500 pl-1">Wilayah: <?= htmlspecialchars($u['korwil'] ?? '-') ?></span>
                            </div>
                        <?php elseif($u['role'] == 'juri'): ?>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-100 text-blue-800">
                                <i class="ph ph-user-check mr-1"></i>Juri Ujian
                            </span>
                        <?php else: ?>
                            <div class="flex flex-col gap-0.5">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-tosca/10 text-tosca w-max">
                                    <i class="ph ph-buildings mr-1"></i>Operator MMU
                                </span>
                                <span class="text-xs text-gray-400 pl-1"><?= htmlspecialchars($u['nama_mmu'] ?? '-') ?></span>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="py-3 px-4 text-right">
                        <div class="flex justify-end gap-2 items-center">
                            <!-- Edit button -->
                            <button onclick='openEdit(<?= $u["id"] ?>, <?= json_encode($u["nama_lengkap"]) ?>, <?= json_encode($u["username"]) ?>, <?= json_encode($u["role"]) ?>, <?= json_encode($u["korwil"] ?? "") ?>, <?= (int)($u["mmu_id"] ?? 0) ?>)'
                                    class="p-2 text-blue-500 bg-blue-50 hover:bg-blue-100 rounded-lg transition-colors" title="Edit">
                                <i class="ph ph-pencil-simple text-base"></i>
                            </button>
                            <?php if($u['id'] != $_SESSION['user_id']): ?>
                            <form method="POST" action="" onsubmit="return confirm('Yakin ingin menghapus pengguna ini?');">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $u['id'] ?>">
                                <button type="submit" class="p-2 text-red-500 bg-red-50 hover:bg-red-100 rounded-lg transition-colors" title="Hapus">
                                    <i class="ph ph-trash text-base"></i>
                                </button>
                            </form>
                            <?php else: ?>
                                <span class="text-xs text-gray-400 italic pr-2">Akun Anda</span>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($users)): ?>
                <tr><td colspan="4" class="py-12 text-center text-gray-400">
                    <i class="ph ph-users text-4xl block mb-2"></i>
                    Tidak ada pengguna ditemukan.
                </td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ======= MODAL ADD ======= -->
<div id="modal-add" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
            <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2"><i class="ph ph-user-plus text-tosca"></i> Tambah Pengguna Baru</h3>
            <button onclick="document.getElementById('modal-add').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <form method="POST" action="" class="p-6 space-y-4">
            <input type="hidden" name="action" value="add">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Lengkap</label>
                <input type="text" name="nama_lengkap" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Username (Login)</label>
                <input type="text" name="username" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                <input type="password" name="password" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca" placeholder="Default: 123456">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Role / Peran</label>
                <select name="role" id="role-select" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca" onchange="toggleMmuSelect()">
                    <option value="juri">Juri Ujian</option>
                    <option value="mmu">Operator MMU</option>
                    <option value="korwil">Koordinator Wilayah (Korwil)</option>
                    <option value="admin">Administrator</option>
                </select>
            </div>
            <div id="korwil-select-container" class="hidden">
                <label class="block text-sm font-medium text-gray-700 mb-1">Wilayah Korwil</label>
                <input type="text" name="korwil" id="korwil_input" list="korwil-datalist" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca" placeholder="Pilih atau ketik nama Korwil (misal: J-1)">
                <datalist id="korwil-datalist">
                    <?php foreach($korwils as $kw): ?>
                    <option value="<?= htmlspecialchars($kw) ?>">
                    <?php endforeach; ?>
                </datalist>
            </div>
            <div id="mmu-select-container" class="hidden">
                <label class="block text-sm font-medium text-gray-700 mb-1">Pilih Institusi MMU</label>
                <select name="mmu_id" id="mmu_id" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca">
                    <option value="">-- Pilih MMU --</option>
                    <?php foreach($mmus as $m): ?>
                    <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['nama_mmu']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="flex justify-end gap-3 pt-2">
                <button type="button" onclick="document.getElementById('modal-add').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 btn-primary rounded-xl shadow-md font-semibold">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- ======= MODAL EDIT ======= -->
<div id="modal-edit" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
            <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2"><i class="ph ph-pencil-simple text-blue-500"></i> Edit Pengguna</h3>
            <button onclick="document.getElementById('modal-edit').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <form method="POST" action="" class="p-6 space-y-4">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="edit-id">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Lengkap</label>
                <input type="text" name="nama_lengkap" id="edit-nama" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Username</label>
                <input type="text" name="username" id="edit-username" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Password Baru <span class="text-gray-400 font-normal text-xs">(kosongkan jika tidak diubah)</span></label>
                <input type="password" name="password" id="edit-password" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca" placeholder="••••••">
            </div>
            <div id="edit-korwil-container" class="hidden">
                <label class="block text-sm font-medium text-gray-700 mb-1">Wilayah Korwil</label>
                <input type="text" name="korwil" id="edit-korwil" list="korwil-datalist" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca" placeholder="Nama Korwil">
            </div>
            <div id="edit-mmu-container" class="hidden">
                <label class="block text-sm font-medium text-gray-700 mb-1">Lembaga MMU</label>
                <select name="mmu_id" id="edit-mmu_id" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca">
                    <option value="">-- Pilih MMU --</option>
                    <?php foreach($mmus as $m): ?>
                    <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['nama_mmu']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="flex justify-end gap-3 pt-2">
                <button type="button" onclick="document.getElementById('modal-edit').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl shadow-md font-semibold">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- ======= MODAL IMPORT ======= -->
<div id="modal-import" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
            <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2"><i class="ph ph-upload-simple text-tosca"></i> Import Update Pengguna</h3>
            <button onclick="document.getElementById('modal-import').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <div class="p-6 space-y-4">
            <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 text-sm text-blue-700 space-y-1">
                <p class="font-semibold flex items-center gap-2"><i class="ph ph-info"></i> Format File CSV:</p>
                <p>Kolom: <code class="bg-blue-100 px-1 rounded">username</code>, <code class="bg-blue-100 px-1 rounded">nama_baru</code>, <code class="bg-blue-100 px-1 rounded">password_baru</code></p>
                <p>• Baris pertama adalah header (dilewati otomatis)</p>
                <p>• Kolom <code class="bg-blue-100 px-1 rounded">nama_baru</code> / <code class="bg-blue-100 px-1 rounded">password_baru</code> bisa dikosongkan jika tidak diubah</p>
                <a href="?export=csv" class="inline-flex items-center gap-1 mt-1 text-tosca font-semibold underline">
                    <i class="ph ph-download-simple"></i> Download template CSV
                </a>
            </div>
            <form method="POST" action="" enctype="multipart/form-data" class="space-y-3">
                <input type="hidden" name="action" value="import_users">
                <label class="block cursor-pointer border-2 border-dashed border-gray-300 rounded-xl p-6 text-center hover:border-tosca hover:bg-tosca/5 transition-all">
                    <i class="ph ph-file-csv text-4xl text-gray-400 block mb-2"></i>
                    <span class="text-sm text-gray-600">Klik untuk pilih file CSV</span>
                    <input type="file" name="import_file" accept=".csv" required class="hidden" onchange="document.getElementById('csv-name').textContent = this.files[0].name">
                    <p id="csv-name" class="mt-2 text-xs text-tosca font-medium"></p>
                </label>
                <div class="flex justify-end gap-3">
                    <button type="button" onclick="document.getElementById('modal-import').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                    <button type="submit" class="px-5 py-2 btn-primary rounded-xl shadow-md font-semibold">Proses Import</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function toggleMmuSelect() {
    const role = document.getElementById('role-select').value;
    const container = document.getElementById('mmu-select-container');
    const mmuInput = document.getElementById('mmu_id');
    const korwilContainer = document.getElementById('korwil-select-container');
    const korwilInput = document.getElementById('korwil_input');

    if (role === 'mmu') {
        container.classList.remove('hidden');
        mmuInput.required = true;
    } else {
        container.classList.add('hidden');
        mmuInput.required = false;
        mmuInput.value = "";
    }

    if (role === 'korwil') {
        korwilContainer.classList.remove('hidden');
        korwilInput.required = true;
    } else {
        korwilContainer.classList.add('hidden');
        korwilInput.required = false;
        korwilInput.value = "";
    }
}

function openEdit(id, nama, username, role, korwil, mmuId) {
    document.getElementById('edit-id').value = id;
    document.getElementById('edit-nama').value = nama;
    document.getElementById('edit-username').value = username;
    document.getElementById('edit-password').value = '';
    const editKorwilContainer = document.getElementById('edit-korwil-container');
    const editKorwilInput = document.getElementById('edit-korwil');
    const editMmuContainer = document.getElementById('edit-mmu-container');
    const editMmuInput = document.getElementById('edit-mmu_id');
    if (role === 'korwil') {
        editKorwilContainer.classList.remove('hidden');
        editKorwilInput.required = true;
        editKorwilInput.value = korwil || '';
    } else {
        editKorwilContainer.classList.add('hidden');
        editKorwilInput.required = false;
        editKorwilInput.value = '';
    }
    if (role === 'mmu') {
        editMmuContainer.classList.remove('hidden');
        editMmuInput.required = true;
        editMmuInput.value = mmuId ? String(mmuId) : '';
    } else {
        editMmuContainer.classList.add('hidden');
        editMmuInput.required = false;
        editMmuInput.value = '';
    }
    document.getElementById('modal-edit').classList.remove('hidden');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
