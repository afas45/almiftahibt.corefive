<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');
ensureRolePermissionsSchema($pdo);

$catalog     = getRolePermissionsCatalog();
$active_role = $_GET['role'] ?? 'korwil';
if (!isset($catalog[$active_role])) {
    $active_role = 'korwil';
}

// Handle Save / Preset actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action     = $_POST['action'] ?? '';
    $targetRole = $_POST['target_role'] ?? '';

    if (isset($catalog[$targetRole])) {
        $rolePerms = $catalog[$targetRole]['permissions'];

        if ($action === 'save_role') {
            $submitted = $_POST['perms'] ?? [];
            $submittedMap = is_array($submitted) ? array_flip($submitted) : [];

            $stmt = $pdo->prepare("
                INSERT INTO role_permissions (role, perm_key, allowed)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE allowed = VALUES(allowed)
            ");
            $pdo->beginTransaction();
            try {
                foreach ($rolePerms as $permKey => $info) {
                    $allowed = isset($submittedMap[$permKey]) ? 1 : 0;
                    $stmt->execute([$targetRole, $permKey, $allowed]);
                }
                $pdo->commit();
                resetRolePermissionsCache();
                header("Location: " . BASE_URL . "/admin/akses_user.php?role=" . urlencode($targetRole) . "&success=saved");
                exit;
            } catch (Exception $e) {
                $pdo->rollBack();
                header("Location: " . BASE_URL . "/admin/akses_user.php?role=" . urlencode($targetRole) . "&error=save_failed");
                exit;
            }
        } elseif (in_array($action, ['preset_all', 'preset_readonly', 'preset_default'], true)) {
            $stmt = $pdo->prepare("
                INSERT INTO role_permissions (role, perm_key, allowed)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE allowed = VALUES(allowed)
            ");
            $pdo->beginTransaction();
            try {
                foreach ($rolePerms as $permKey => $info) {
                    if ($action === 'preset_all') {
                        $allowed = 1;
                    } elseif ($action === 'preset_readonly') {
                        // Izinkan semua akses menu & export, nonaktifkan tambah/edit/hapus
                        $isReadOnlyAllowed = ($info['type'] === 'menu') || (stripos($permKey, 'export') !== false);
                        $allowed = $isReadOnlyAllowed ? 1 : 0;
                    } else {
                        $allowed = !empty($info['default']) ? 1 : 0;
                    }
                    $stmt->execute([$targetRole, $permKey, $allowed]);
                }
                $pdo->commit();
                resetRolePermissionsCache();
                header("Location: " . BASE_URL . "/admin/akses_user.php?role=" . urlencode($targetRole) . "&success=" . urlencode($action));
                exit;
            } catch (Exception $e) {
                $pdo->rollBack();
                header("Location: " . BASE_URL . "/admin/akses_user.php?role=" . urlencode($targetRole) . "&error=save_failed");
                exit;
            }
        }
    }
}

$allMap = getRolePermissionsMap($pdo);
$roleCounts = [];
$stmtCounts = $pdo->query("SELECT role, COUNT(*) AS cnt FROM users GROUP BY role")->fetchAll();
foreach ($stmtCounts as $rc) {
    $roleCounts[$rc['role']] = (int)$rc['cnt'];
}
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<!-- Header Banner (Solid Color) -->
<div class="relative overflow-hidden rounded-2xl mb-6 p-6 text-white shadow-lg" style="background-color: #1B4965;">
    <div style="position:absolute;right:-3rem;top:-3rem;width:12rem;height:12rem;border-radius:50%;background:rgba(123,228,149,0.12);pointer-events:none;"></div>
    <div style="position:absolute;right:8rem;bottom:-3.5rem;width:8rem;height:8rem;border-radius:50%;background:rgba(255,255,255,0.06);pointer-events:none;"></div>

    <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-2xl bg-white/15 border border-white/20 flex items-center justify-center shrink-0">
                <i class="ph ph-shield-check text-2xl text-white"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">Akses User &amp; Hak Role</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-white/15 border border-white/20 text-mint">
                        Role-Based Permission
                    </span>
                </div>
                <p class="text-sm text-white/80 mt-1">Atur menu yang dapat dibuka serta izin tambah, edit, hapus, dan export data untuk setiap role pengguna.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <span class="px-3.5 py-2 rounded-xl bg-white/10 border border-white/20 text-xs font-semibold text-white flex items-center gap-2">
                <i class="ph ph-crown text-mint text-base"></i>
                Admin Selalu Akses Penuh (<?= (int)($roleCounts['admin'] ?? 0) ?> Akun)
            </span>
        </div>
    </div>
</div>

<!-- Alerts -->
<?php if (isset($_GET['success'])): ?>
<div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700 font-medium">
        <?php
        $sc = $_GET['success'];
        if ($sc === 'preset_all') {
            echo 'Semua hak akses untuk role <strong>' . htmlspecialchars(strtoupper($active_role)) . '</strong> berhasil diaktifkan.';
        } elseif ($sc === 'preset_readonly') {
            echo 'Mode <strong>Hanya Lihat (Read-Only)</strong> berhasil diterapkan pada role <strong>' . htmlspecialchars(strtoupper($active_role)) . '</strong>.';
        } elseif ($sc === 'preset_default') {
            echo 'Hak akses role <strong>' . htmlspecialchars(strtoupper($active_role)) . '</strong> dikembalikan ke pengaturan default.';
        } else {
            echo 'Pengaturan hak akses role <strong>' . htmlspecialchars(strtoupper($active_role)) . '</strong> berhasil disimpan.';
        }
        ?>
    </p>
</div>
<?php endif; ?>

<?php if (isset($_GET['error'])): ?>
<div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 flex items-start shadow-sm">
    <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-red-600 font-medium">Gagal menyimpan perubahan hak akses. Silakan coba lagi.</p>
</div>
<?php endif; ?>

<!-- Role Summary Cards (Clickable Tabs) -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
    <?php
    $cardColors = [
        'korwil' => 'bg-navy',
        'mmu'    => 'bg-teal',
        'juri'   => 'bg-green',
    ];
    foreach ($catalog as $rKey => $rMeta):
        $rPerms  = $rMeta['permissions'];
        $rMap    = $allMap[$rKey] ?? [];
        $enabled = 0;
        foreach ($rPerms as $pk => $pi) {
            if (!empty($rMap[$pk])) $enabled++;
        }
        $totalPerms = count($rPerms);
        $isActive   = ($active_role === $rKey);
        $userCnt    = $roleCounts[$rKey] ?? 0;
    ?>
    <a href="?role=<?= htmlspecialchars($rKey) ?>"
       class="stat-card <?= $cardColors[$rKey] ?? 'bg-navy' ?> block transition-all <?= $isActive ? 'ring-4 ring-tosca/40 shadow-lg' : 'opacity-85 hover:opacity-100' ?>">
        <div class="stat-icon">
            <i class="ph <?= htmlspecialchars($rMeta['icon']) ?>"></i>
        </div>
        <div class="flex-1 min-w-0">
            <div class="stat-label flex items-center justify-between gap-2">
                <span>Role <?= htmlspecialchars($rMeta['short']) ?></span>
                <?php if ($isActive): ?>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-white text-navy">Sedang Diatur</span>
                <?php endif; ?>
            </div>
            <div class="stat-value"><?= $enabled ?> / <?= $totalPerms ?> <span class="text-sm font-semibold opacity-80">Izin</span></div>
            <div class="stat-change"><i class="ph ph-users"></i> <?= $userCnt ?> Akun Terdaftar</div>
        </div>
    </a>
    <?php endforeach; ?>
</div>

<?php
$currMeta  = $catalog[$active_role];
$currPerms = $currMeta['permissions'];
$currMap   = $allMap[$active_role] ?? [];
$grouped   = [];
foreach ($currPerms as $pKey => $pInfo) {
    $grouped[$pInfo['group']][$pKey] = $pInfo;
}
?>

<!-- Permission Matrix Card for Active Role -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="px-6 py-4 border-b border-gray-100 flex flex-col lg:flex-row lg:items-center justify-between gap-4 bg-gray-50/50">
        <div class="flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-tosca/10 text-tosca flex items-center justify-center shrink-0">
                <i class="ph <?= htmlspecialchars($currMeta['icon']) ?> text-xl"></i>
            </div>
            <div>
                <h3 class="text-lg font-bold text-gray-800"><?= htmlspecialchars($currMeta['label']) ?></h3>
                <p class="text-xs text-gray-500 mt-0.5"><?= htmlspecialchars($currMeta['description']) ?></p>
            </div>
        </div>

        <!-- Quick Presets -->
        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="?role=<?= htmlspecialchars($active_role) ?>" class="inline">
                <input type="hidden" name="target_role" value="<?= htmlspecialchars($active_role) ?>">
                <input type="hidden" name="action" value="preset_all">
                <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 transition-colors flex items-center gap-1.5">
                    <i class="ph ph-check-square"></i> Aktifkan Semua
                </button>
            </form>
            <form method="POST" action="?role=<?= htmlspecialchars($active_role) ?>" class="inline">
                <input type="hidden" name="target_role" value="<?= htmlspecialchars($active_role) ?>">
                <input type="hidden" name="action" value="preset_readonly">
                <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-amber-50 text-amber-700 hover:bg-amber-100 border border-amber-200 transition-colors flex items-center gap-1.5">
                    <i class="ph ph-eye"></i> Mode Read-Only
                </button>
            </form>
            <form method="POST" action="?role=<?= htmlspecialchars($active_role) ?>" class="inline">
                <input type="hidden" name="target_role" value="<?= htmlspecialchars($active_role) ?>">
                <input type="hidden" name="action" value="preset_default">
                <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-gray-100 text-gray-700 hover:bg-gray-200 border border-gray-200 transition-colors flex items-center gap-1.5">
                    <i class="ph ph-arrow-counter-clockwise"></i> Reset Default
                </button>
            </form>
        </div>
    </div>

    <form method="POST" action="?role=<?= htmlspecialchars($active_role) ?>" class="p-6 space-y-6">
        <input type="hidden" name="action" value="save_role">
        <input type="hidden" name="target_role" value="<?= htmlspecialchars($active_role) ?>">

        <?php foreach ($grouped as $groupName => $items): ?>
        <div>
            <div class="flex items-center justify-between mb-3 pb-2 border-b border-gray-100">
                <h4 class="text-xs font-bold uppercase tracking-wider text-tosca flex items-center gap-1.5">
                    <i class="ph <?= $groupName === 'Akses Menu' ? 'ph-layout' : 'ph-sliders-horizontal' ?> text-base"></i>
                    <?= htmlspecialchars($groupName) ?>
                </h4>
                <button type="button" onclick="toggleGroupCheckboxes(this)" class="text-xs font-semibold text-gray-500 hover:text-tosca transition-colors">
                    Pilih / Batal Semua Grup Ini
                </button>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 perm-group-grid">
                <?php foreach ($items as $permKey => $permInfo): ?>
                <?php $checked = !empty($currMap[$permKey]); ?>
                <label class="flex items-start justify-between gap-4 p-4 rounded-xl border border-gray-200 bg-gray-50/40 hover:bg-tosca/5 hover:border-tosca/40 transition-all cursor-pointer select-none">
                    <div class="flex items-start gap-3">
                        <div class="w-8 h-8 rounded-lg <?= $permInfo['type'] === 'menu' ? 'bg-blue-50 text-blue-600' : 'bg-amber-50 text-amber-600' ?> flex items-center justify-center shrink-0 mt-0.5">
                            <i class="ph <?= $permInfo['type'] === 'menu' ? 'ph-sidebar' : 'ph-pencil-simple' ?>"></i>
                        </div>
                        <div>
                            <div class="font-semibold text-sm text-gray-800"><?= htmlspecialchars($permInfo['label']) ?></div>
                            <div class="text-xs text-gray-500 mt-0.5 leading-relaxed"><?= htmlspecialchars($permInfo['desc']) ?></div>
                        </div>
                    </div>
                    <div class="relative inline-flex items-center shrink-0 mt-1">
                        <input type="checkbox"
                               name="perms[]"
                               value="<?= htmlspecialchars($permKey) ?>"
                               <?= $checked ? 'checked' : '' ?>
                               class="sr-only peer perm-checkbox">
                        <div class="w-11 h-6 bg-gray-300 peer-focus:outline-none peer-focus:ring-2 peer-focus:ring-tosca/40 rounded-full peer peer-checked:bg-[#0BB398] transition-colors after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border after:border-gray-200 after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:after:translate-x-5"></div>
                    </div>
                </label>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>

        <div class="pt-4 border-t border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <p class="text-xs text-gray-400">
                <i class="ph ph-info mr-1 text-tosca"></i>
                Perubahan langsung berlaku saat akun dengan role <strong><?= htmlspecialchars(strtoupper($active_role)) ?></strong> membuka halaman terkait.
            </p>
            <button type="submit" class="btn-primary px-6 py-2.5 rounded-xl text-sm font-semibold shadow-md flex items-center justify-center gap-2">
                <i class="ph ph-floppy-disk text-lg"></i> Simpan Hak Akses <?= htmlspecialchars($currMeta['short']) ?>
            </button>
        </div>
    </form>
</div>

<script>
function toggleGroupCheckboxes(btn) {
    const groupSection = btn.closest('div').parentElement;
    if (!groupSection) return;
    const boxes = Array.from(groupSection.querySelectorAll('.perm-checkbox'));
    const allChecked = boxes.length > 0 && boxes.every(cb => cb.checked);
    boxes.forEach(cb => {
        cb.checked = !allChecked;
    });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
