<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');
ensureRolePermissionsSchema($pdo);

$catalog     = getRolePermissionsCatalog();
$view_role   = $_GET['role'] ?? 'all';
if ($view_role !== 'all' && !isset($catalog[$view_role])) {
    $view_role = 'all';
}

// Handle POST: Save all displayed roles, Save single role, or Quick Presets
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action     = $_POST['action'] ?? '';
    $targetRole = $_POST['target_role'] ?? 'all';
    $returnRole = $_POST['return_role'] ?? $view_role;
    if ($returnRole !== 'all' && !isset($catalog[$returnRole])) {
        $returnRole = 'all';
    }

    if ($action === 'save_matrix') {
        $submittedByRole = $_POST['perms'] ?? [];
        $rolesToSave = ($targetRole !== 'all' && isset($catalog[$targetRole]))
            ? [$targetRole]
            : array_keys($catalog);

        $stmt = $pdo->prepare("
            INSERT INTO role_permissions (role, perm_key, allowed)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE allowed = VALUES(allowed)
        ");
        $pdo->beginTransaction();
        try {
            foreach ($rolesToSave as $rKey) {
                $roleSubmitted = isset($submittedByRole[$rKey]) && is_array($submittedByRole[$rKey])
                    ? array_flip($submittedByRole[$rKey])
                    : [];
                foreach ($catalog[$rKey]['permissions'] as $permKey => $info) {
                    $allowed = isset($roleSubmitted[$permKey]) ? 1 : 0;
                    $stmt->execute([$rKey, $permKey, $allowed]);
                }
            }
            $pdo->commit();
            resetRolePermissionsCache();
            header("Location: " . BASE_URL . "/admin/akses_user.php?role=" . urlencode($returnRole) . "&success=saved&saved_target=" . urlencode($targetRole));
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            header("Location: " . BASE_URL . "/admin/akses_user.php?role=" . urlencode($returnRole) . "&error=save_failed");
            exit;
        }
    } elseif (in_array($action, ['preset_all', 'preset_readonly', 'preset_default'], true)) {
        $rolesToPreset = ($targetRole !== 'all' && isset($catalog[$targetRole]))
            ? [$targetRole]
            : array_keys($catalog);

        $stmt = $pdo->prepare("
            INSERT INTO role_permissions (role, perm_key, allowed)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE allowed = VALUES(allowed)
        ");
        $pdo->beginTransaction();
        try {
            foreach ($rolesToPreset as $rKey) {
                foreach ($catalog[$rKey]['permissions'] as $permKey => $info) {
                    if ($action === 'preset_all') {
                        $allowed = 1;
                    } elseif ($action === 'preset_readonly') {
                        $isReadOnlyAllowed = ($info['type'] === 'menu') || (stripos($permKey, 'export') !== false);
                        $allowed = $isReadOnlyAllowed ? 1 : 0;
                    } else {
                        $allowed = !empty($info['default']) ? 1 : 0;
                    }
                    $stmt->execute([$rKey, $permKey, $allowed]);
                }
            }
            $pdo->commit();
            resetRolePermissionsCache();
            header("Location: " . BASE_URL . "/admin/akses_user.php?role=" . urlencode($returnRole) . "&success=" . urlencode($action) . "&saved_target=" . urlencode($targetRole));
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            header("Location: " . BASE_URL . "/admin/akses_user.php?role=" . urlencode($returnRole) . "&error=save_failed");
            exit;
        }
    }
}

$allMap = getRolePermissionsMap($pdo);
$roleCounts = [];
$stmtCounts = $pdo->query("SELECT role, COUNT(*) AS cnt FROM users GROUP BY role")->fetchAll();
foreach ($stmtCounts as $rc) {
    $roleCounts[$rc['role']] = (int)$rc['cnt'];
}

$rolesToRender = ($view_role === 'all') ? array_keys($catalog) : [$view_role];
$colDefs = [
    'view'   => ['label' => 'Buka Menu',    'icon' => 'ph-eye',             'color' => 'text-navy'],
    'create' => ['label' => 'Tambah',       'icon' => 'ph-plus-circle',     'color' => 'text-emerald-700'],
    'edit'   => ['label' => 'Edit / Atur',  'icon' => 'ph-pencil-simple',   'color' => 'text-blue-700'],
    'delete' => ['label' => 'Hapus',        'icon' => 'ph-trash',           'color' => 'text-red-600'],
    'export' => ['label' => 'Export / PDF', 'icon' => 'ph-download-simple', 'color' => 'text-tosca'],
];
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
                    <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">Pengaturan Akses User</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-white/15 border border-white/20 text-mint">
                        Checklist Per Menu &amp; Editing
                    </span>
                </div>
                <p class="text-sm text-white/80 mt-1">Atur dengan leluasa hak akses <strong>Juri</strong>, <strong>Korwil</strong>, dan <strong>Operator MMU</strong> melalui checklist per menu dan izin editing (Tambah, Edit, Hapus, Export).</p>
            </div>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <span class="px-3.5 py-2 rounded-xl bg-white/10 border border-white/20 text-xs font-semibold text-white flex items-center gap-2">
                <i class="ph ph-crown text-mint text-base"></i>
                Admin: Akses Penuh (<?= (int)($roleCounts['admin'] ?? 0) ?> Akun)
            </span>
        </div>
    </div>
</div>

<!-- Alerts -->
<?php if (isset($_GET['success'])): ?>
<?php
$sc = $_GET['success'];
$stTarget = $_GET['saved_target'] ?? $view_role;
$targetLabel = ($stTarget !== 'all' && isset($catalog[$stTarget])) ? $catalog[$stTarget]['short'] : 'Juri, Korwil & Operator MMU';
?>
<div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 flex items-start shadow-sm">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700 font-medium">
        <?php
        if ($sc === 'preset_all') {
            echo 'Semua checklist menu &amp; editing untuk <strong>' . htmlspecialchars($targetLabel) . '</strong> berhasil diaktifkan.';
        } elseif ($sc === 'preset_readonly') {
            echo 'Mode <strong>Hanya Lihat &amp; Export (Read-Only)</strong> berhasil diterapkan pada <strong>' . htmlspecialchars($targetLabel) . '</strong>.';
        } elseif ($sc === 'preset_default') {
            echo 'Pengaturan checklist <strong>' . htmlspecialchars($targetLabel) . '</strong> dikembalikan ke default.';
        } else {
            echo 'Perubahan hak akses <strong>' . htmlspecialchars($targetLabel) . '</strong> berhasil disimpan.';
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

<!-- 3 Role Summary Cards (Solid Colors) -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-5">
    <?php foreach ($catalog as $rKey => $rMeta):
        $rPerms     = $rMeta['permissions'];
        $rMap       = $allMap[$rKey] ?? [];
        $enabledCnt = 0;
        $menuCnt    = 0;
        $menuOnCnt  = 0;
        foreach ($rPerms as $pk => $pi) {
            if ($pi['type'] === 'menu') {
                $menuCnt++;
                if (!empty($rMap[$pk])) $menuOnCnt++;
            }
            if (!empty($rMap[$pk])) $enabledCnt++;
        }
        $totalPerms = count($rPerms);
        $isSelected = ($view_role === $rKey);
        $userCnt    = $roleCounts[$rKey] ?? 0;
    ?>
    <a href="?role=<?= $isSelected ? 'all' : htmlspecialchars($rKey) ?>"
       class="stat-card <?= htmlspecialchars($rMeta['card_color']) ?> block transition-all <?= $isSelected ? 'ring-4 ring-tosca/40 shadow-lg' : 'hover:shadow-md' ?>">
        <div class="stat-icon">
            <i class="ph <?= htmlspecialchars($rMeta['icon']) ?>"></i>
        </div>
        <div class="flex-1 min-w-0">
            <div class="stat-label flex items-center justify-between gap-2">
                <span>Role <?= htmlspecialchars($rMeta['short']) ?></span>
                <?php if ($isSelected): ?>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-white text-navy">Filter Aktif</span>
                <?php endif; ?>
            </div>
            <div class="stat-value"><?= $enabledCnt ?> / <?= $totalPerms ?> <span class="text-xs font-semibold opacity-80">Checklist</span></div>
            <div class="stat-change"><i class="ph ph-users"></i> <?= $userCnt ?> Akun &bull; <?= $menuOnCnt ?>/<?= $menuCnt ?> Menu</div>
        </div>
    </a>
    <?php endforeach; ?>
</div>

<!-- Filter Tabs & Global Presets -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 mb-5 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
    <div class="inline-flex flex-wrap p-1 bg-gray-100 rounded-xl gap-1">
        <a href="?role=all" class="px-4 py-2 rounded-lg text-xs sm:text-sm font-semibold flex items-center gap-1.5 transition-all <?= $view_role === 'all' ? 'bg-white text-navy shadow-sm' : 'text-gray-500 hover:text-gray-800' ?>">
            <i class="ph ph-squares-four <?= $view_role === 'all' ? 'text-tosca' : '' ?>"></i> Semua Role (3)
        </a>
        <?php foreach ($catalog as $rKey => $rMeta): ?>
        <a href="?role=<?= htmlspecialchars($rKey) ?>" class="px-4 py-2 rounded-lg text-xs sm:text-sm font-semibold flex items-center gap-1.5 transition-all <?= $view_role === $rKey ? 'bg-white text-navy shadow-sm' : 'text-gray-500 hover:text-gray-800' ?>">
            <i class="ph <?= htmlspecialchars($rMeta['icon']) ?> <?= $view_role === $rKey ? 'text-tosca' : '' ?>"></i> <?= htmlspecialchars($rMeta['short']) ?>
        </a>
        <?php endforeach; ?>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <span class="text-xs font-semibold text-gray-400 mr-1 hidden sm:inline">Preset Cepat:</span>
        <form method="POST" action="?role=<?= htmlspecialchars($view_role) ?>" class="inline">
            <input type="hidden" name="target_role" value="<?= htmlspecialchars($view_role) ?>">
            <input type="hidden" name="return_role" value="<?= htmlspecialchars($view_role) ?>">
            <input type="hidden" name="action" value="preset_all">
            <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 transition-colors flex items-center gap-1.5">
                <i class="ph ph-check-square"></i> Aktifkan Semua
            </button>
        </form>
        <form method="POST" action="?role=<?= htmlspecialchars($view_role) ?>" class="inline">
            <input type="hidden" name="target_role" value="<?= htmlspecialchars($view_role) ?>">
            <input type="hidden" name="return_role" value="<?= htmlspecialchars($view_role) ?>">
            <input type="hidden" name="action" value="preset_readonly">
            <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-amber-50 text-amber-700 hover:bg-amber-100 border border-amber-200 transition-colors flex items-center gap-1.5">
                <i class="ph ph-eye"></i> Read-Only
            </button>
        </form>
        <form method="POST" action="?role=<?= htmlspecialchars($view_role) ?>" class="inline">
            <input type="hidden" name="target_role" value="<?= htmlspecialchars($view_role) ?>">
            <input type="hidden" name="return_role" value="<?= htmlspecialchars($view_role) ?>">
            <input type="hidden" name="action" value="preset_default">
            <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-gray-100 text-gray-700 hover:bg-gray-200 border border-gray-200 transition-colors flex items-center gap-1.5">
                <i class="ph ph-arrow-counter-clockwise"></i> Reset Default
            </button>
        </form>
    </div>
</div>

<!-- Unified Form Checklist Matrix Per Menu & Editing -->
<form method="POST" action="?role=<?= htmlspecialchars($view_role) ?>" id="akses-matrix-form" class="space-y-6">
    <input type="hidden" name="action" value="save_matrix">
    <input type="hidden" name="target_role" value="<?= htmlspecialchars($view_role) ?>">
    <input type="hidden" name="return_role" value="<?= htmlspecialchars($view_role) ?>">

    <?php foreach ($rolesToRender as $rKey):
        $rMeta   = $catalog[$rKey];
        $rMap    = $allMap[$rKey] ?? [];
        $rPerms  = $rMeta['permissions'];
        $matrix  = $rMeta['matrix'];
    ?>
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden role-matrix-card" data-role="<?= htmlspecialchars($rKey) ?>">
        <!-- Role Card Header -->
        <div class="px-5 py-4 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-gray-50/50">
            <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-xl bg-tosca/10 text-tosca flex items-center justify-center shrink-0">
                    <i class="ph <?= htmlspecialchars($rMeta['icon']) ?> text-xl"></i>
                </div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 class="text-base sm:text-lg font-bold text-gray-800"><?= htmlspecialchars($rMeta['label']) ?></h3>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold border <?= htmlspecialchars($rMeta['badge_bg']) ?>">
                            <?= (int)($roleCounts[$rKey] ?? 0) ?> Akun
                        </span>
                    </div>
                    <p class="text-xs text-gray-500 mt-0.5"><?= htmlspecialchars($rMeta['description']) ?></p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <button type="button" onclick="toggleAllRole('<?= htmlspecialchars($rKey) ?>', true)" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:border-tosca hover:text-tosca transition-colors">
                    <i class="ph ph-checks mr-1"></i> Centang Semua
                </button>
                <button type="button" onclick="setRoleReadOnlyClient('<?= htmlspecialchars($rKey) ?>')" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-white border border-gray-200 text-amber-700 hover:border-amber-400 transition-colors">
                    <i class="ph ph-eye mr-1"></i> Menu Saja
                </button>
                <button type="button" onclick="toggleAllRole('<?= htmlspecialchars($rKey) ?>', false)" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-white border border-gray-200 text-red-600 hover:border-red-300 transition-colors">
                    <i class="ph ph-x-circle mr-1"></i> Kosongkan
                </button>
            </div>
        </div>

        <!-- Checklist Matrix Table -->
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-gray-50/80 border-b border-gray-100">
                        <th class="py-3 px-4 text-xs font-bold uppercase tracking-wider text-gray-600 min-w-[230px]">Menu &amp; Fitur</th>
                        <?php foreach ($colDefs as $colKey => $colInfo): ?>
                        <th class="py-3 px-3 text-center text-xs font-bold uppercase tracking-wider <?= htmlspecialchars($colInfo['color']) ?> whitespace-nowrap">
                            <button type="button"
                                    onclick="toggleColumnRole('<?= htmlspecialchars($rKey) ?>', '<?= htmlspecialchars($colKey) ?>')"
                                    class="inline-flex items-center gap-1 hover:underline"
                                    title="Klik untuk centang/batal seluruh kolom <?= htmlspecialchars($colInfo['label']) ?>">
                                <i class="ph <?= htmlspecialchars($colInfo['icon']) ?>"></i>
                                <span><?= htmlspecialchars($colInfo['label']) ?></span>
                            </button>
                        </th>
                        <?php endforeach; ?>
                        <th class="py-3 px-4 text-right text-xs font-bold uppercase tracking-wider text-gray-500 whitespace-nowrap">Baris</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($matrix as $rowIdx => $mRow): ?>
                    <tr class="hover:bg-gray-50/60 transition-colors menu-perm-row" data-role="<?= htmlspecialchars($rKey) ?>" data-row="<?= $rowIdx ?>">
                        <td class="py-3.5 px-4">
                            <div class="flex items-start gap-2.5">
                                <div class="w-8 h-8 rounded-lg bg-tosca/10 text-tosca flex items-center justify-center shrink-0 mt-0.5">
                                    <i class="ph <?= htmlspecialchars($mRow['menu_icon']) ?> text-base"></i>
                                </div>
                                <div>
                                    <div class="font-semibold text-sm text-gray-800"><?= htmlspecialchars($mRow['menu_label']) ?></div>
                                    <div class="text-xs text-gray-400"><?= htmlspecialchars($mRow['menu_desc']) ?></div>
                                </div>
                            </div>
                        </td>

                        <?php foreach ($colDefs as $colKey => $colInfo):
                            $permKey = $mRow[$colKey] ?? null;
                        ?>
                        <td class="py-3.5 px-3 text-center align-middle">
                            <?php if ($permKey !== null && isset($rPerms[$permKey])):
                                $isChecked = !empty($rMap[$permKey]);
                                $permMeta  = $rPerms[$permKey];
                            ?>
                            <label class="inline-flex flex-col items-center gap-1 cursor-pointer select-none group" title="<?= htmlspecialchars($permMeta['desc']) ?>">
                                <input type="checkbox"
                                       name="perms[<?= htmlspecialchars($rKey) ?>][]"
                                       value="<?= htmlspecialchars($permKey) ?>"
                                       data-role="<?= htmlspecialchars($rKey) ?>"
                                       data-col="<?= htmlspecialchars($colKey) ?>"
                                       data-row="<?= $rowIdx ?>"
                                       <?= $isChecked ? 'checked' : '' ?>
                                       onchange="onMatrixCheckChange(this)"
                                       class="w-5 h-5 rounded border-gray-300 text-[#0BB398] focus:ring-tosca cursor-pointer matrix-cb">
                                <span class="text-[10px] font-medium text-gray-500 group-hover:text-gray-800 leading-tight max-w-[110px]">
                                    <?= htmlspecialchars($permMeta['label']) ?>
                                </span>
                            </label>
                            <?php else: ?>
                            <span class="text-xs text-gray-300 font-medium">&mdash;</span>
                            <?php endif; ?>
                        </td>
                        <?php endforeach; ?>

                        <td class="py-3.5 px-4 text-right whitespace-nowrap">
                            <button type="button"
                                    onclick="toggleRowPermissions('<?= htmlspecialchars($rKey) ?>', <?= $rowIdx ?>)"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-gray-100 hover:bg-tosca/10 text-gray-600 hover:text-tosca transition-colors">
                                Pilih Baris
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endforeach; ?>

    <!-- Sticky Action Footer -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 sticky bottom-4 z-20">
        <div class="text-xs text-gray-500 flex items-center gap-2">
            <i class="ph ph-info text-tosca text-base shrink-0"></i>
            <span>Klik judul kolom pada tabel untuk mencentang/batal per kolom, atau gunakan tombol <strong>Centang Semua / Menu Saja</strong> per role.</span>
        </div>
        <button type="submit" class="btn-primary px-6 py-2.5 rounded-xl text-sm font-semibold shadow-md flex items-center justify-center gap-2 shrink-0">
            <i class="ph ph-floppy-disk text-lg"></i>
            Simpan Pengaturan Akses<?= $view_role !== 'all' ? ' (' . htmlspecialchars($catalog[$view_role]['short']) . ')' : '' ?>
        </button>
    </div>
</form>

<script>
function getRoleCheckboxes(role, filterAttr) {
    let selector = `.matrix-cb[data-role="${role}"]`;
    if (filterAttr) selector += filterAttr;
    return Array.from(document.querySelectorAll(selector));
}

function syncRowVisualState(rowEl) {
    if (!rowEl) return;
    const viewCb = rowEl.querySelector('.matrix-cb[data-col="view"]');
    const actionCbs = Array.from(rowEl.querySelectorAll('.matrix-cb:not([data-col="view"])'));
    const viewOn = viewCb ? viewCb.checked : true;
    actionCbs.forEach(cb => {
        const lbl = cb.closest('label');
        if (lbl) lbl.classList.toggle('opacity-50', !viewOn);
    });
}

function onMatrixCheckChange(cb) {
    const rowEl = cb.closest('.menu-perm-row');
    if (!rowEl) return;
    const col = cb.getAttribute('data-col');
    const viewCb = rowEl.querySelector('.matrix-cb[data-col="view"]');

    // Jika admin mengaktifkan fitur editing/export pada suatu menu, pastikan akses Buka Menu ikut aktif
    if (col !== 'view' && cb.checked && viewCb && !viewCb.checked) {
        viewCb.checked = true;
    }
    syncRowVisualState(rowEl);
}

function toggleAllRole(role, state) {
    getRoleCheckboxes(role).forEach(cb => { cb.checked = state; });
    document.querySelectorAll(`.menu-perm-row[data-role="${role}"]`).forEach(syncRowVisualState);
}

function setRoleReadOnlyClient(role) {
    getRoleCheckboxes(role).forEach(cb => {
        const col = cb.getAttribute('data-col');
        cb.checked = (col === 'view' || col === 'export');
    });
    document.querySelectorAll(`.menu-perm-row[data-role="${role}"]`).forEach(syncRowVisualState);
}

function toggleColumnRole(role, col) {
    const boxes = getRoleCheckboxes(role, `[data-col="${col}"]`);
    const allChecked = boxes.length > 0 && boxes.every(cb => cb.checked);
    boxes.forEach(cb => {
        cb.checked = !allChecked;
        onMatrixCheckChange(cb);
    });
}

function toggleRowPermissions(role, rowIdx) {
    const boxes = getRoleCheckboxes(role, `[data-row="${rowIdx}"]`);
    const allChecked = boxes.length > 0 && boxes.every(cb => cb.checked);
    boxes.forEach(cb => { cb.checked = !allChecked; });
    const rowEl = document.querySelector(`.menu-perm-row[data-role="${role}"][data-row="${rowIdx}"]`);
    syncRowVisualState(rowEl);
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.menu-perm-row').forEach(syncRowVisualState);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
