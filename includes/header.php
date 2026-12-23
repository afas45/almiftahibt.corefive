<?php
// includes/header.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!defined('BASE_URL')) {
    define('BASE_URL', '/ujianalmiftah');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AlmiftahIBT | Sistem Informasi Penilaian Ujian</title>
    
    <!-- Script to apply theme before rendering to prevent flash -->
    <script>
        if (localStorage.getItem('theme') === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.setAttribute('data-theme', 'dark');
        } else {
            document.documentElement.removeAttribute('data-theme');
        }
    </script>
    <meta name="description" content="Sistem Informasi Penilaian Ujian Madrasah Miftahul Ulum">
    <script src="<?= BASE_URL ?>/assets/js/tailwindcss.js"></script>
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        navy:       '#004C63',
                        'navy-deep':'#003140',
                        teal:       '#008C99',
                        'teal-h':   '#007a85',
                        green:      '#0BB398',
                        'green-l':  '#00CC99',
                        mint:       '#FAF5D1',
                        /* legacy aliases */
                        tosca:      '#267D7C',
                        'tosca-light':'#56C596',
                        'black-soft':'#205072',
                    }
                }
            }
        }
    </script>
    <style>body { font-family: 'Inter', sans-serif; }</style>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body class="flex h-screen overflow-hidden" style="background:#F0F4F8;">
    
    <?php if(isLoggedIn()): ?>
    <!-- ============ SIDEBAR ============ -->
    <aside id="sidebar" class="w-64 flex flex-col z-40 shadow-xl fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0">
        
        <!-- Sidebar Header -->
        <div class="h-14 flex items-center justify-between px-4 sidebar-header" id="sidebar-header">
            <div class="flex items-center gap-2.5 sidebar-text">
                <div class="sidebar-logo">
                    <i class="ph ph-books"></i>
                </div>
                <span class="text-sm font-bold tracking-wide text-white">Al-Miftah Ibtidaiyah</span>
            </div>
            <button id="close-mobile-menu" class="md:hidden text-white/40 hover:text-white transition-colors">
                <i class="ph ph-x text-xl"></i>
            </button>
            <button id="desktop-toggle-btn" class="hidden md:flex items-center justify-center w-7 h-7 rounded-md ml-auto text-white/40 hover:text-white hover:bg-white/10 transition-all" title="Toggle Sidebar">
                <i class="ph ph-sidebar-simple text-base"></i>
            </button>
        </div>
        
        <!-- Sidebar Nav -->
        <nav class="flex-1 overflow-y-auto py-2">
            <?php if($_SESSION['role'] == 'admin'): ?>
            
            <div class="nav-section">
                <div class="nav-label sidebar-text">Menu Utama</div>
                <a href="<?= BASE_URL ?>/admin/dashboard.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : '' ?>">
                    <i class="ph ph-squares-four"></i>
                    <span class="sidebar-text">Dashboard</span>
                </a>
                <a href="<?= BASE_URL ?>/admin/mmu.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'mmu.php' ? 'active' : '' ?>">
                    <i class="ph ph-buildings"></i>
                    <span class="sidebar-text">Data MMU</span>
                </a>
                <a href="<?= BASE_URL ?>/admin/juri.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'juri.php' ? 'active' : '' ?>">
                    <i class="ph ph-gavel"></i>
                    <span class="sidebar-text">Data Juri</span>
                </a>
                <a href="<?= BASE_URL ?>/admin/murid.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'murid.php' ? 'active' : '' ?>">
                    <i class="ph ph-users-three"></i>
                    <span class="sidebar-text">Data Murid</span>
                </a>
                <a href="<?= BASE_URL ?>/admin/kebutuhan_juri.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'kebutuhan_juri.php' ? 'active' : '' ?>">
                    <i class="ph ph-clipboard-text"></i>
                    <span class="sidebar-text">Penugasan Juri</span>
                </a>
                <a href="<?= BASE_URL ?>/admin/penugasan.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'penugasan.php' ? 'active' : '' ?>">
                    <i class="ph ph-push-pin"></i>
                    <span class="sidebar-text">Plotting Juri</span>
                </a>
                <a href="<?= BASE_URL ?>/admin/cetak_kosong.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'cetak_kosong.php' ? 'active' : '' ?>">
                    <i class="ph ph-printer"></i>
                    <span class="sidebar-text">Cetak Kolom Nilai</span>
                </a>
                <a href="<?= BASE_URL ?>/admin/soal_ujian.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'soal_ujian.php' ? 'active' : '' ?>">
                    <i class="ph ph-file-pdf"></i>
                    <span class="sidebar-text">Soal Ujian</span>
                </a>
            </div>

            <div class="nav-section">
                <div class="nav-label sidebar-text">Penilaian</div>
                <button onclick="toggleSubmenu('submenu-input-nilai')" class="nav-link w-full" style="justify-content:space-between;">
                    <span style="display:flex;align-items:center;gap:0.75rem;">
                        <i class="ph ph-pencil-simple-line"></i>
                        <span class="sidebar-text">Input Nilai Ujian</span>
                    </span>
                    <i class="ph ph-caret-down text-xs transition-transform duration-200 sidebar-icon-hide" id="icon-submenu-input-nilai" style="color:rgba(255,255,255,0.3);"></i>
                </button>
                <div id="submenu-input-nilai" class="hidden submenu-container" style="margin-left:1rem; border-left:1.5px solid rgba(255,255,255,0.08); padding-left:0.75rem;">
                    <a href="<?= BASE_URL ?>/admin/input_nilai_pilih.php?kategori=Al-Miftah 4" class="nav-link" style="font-size:0.75rem; padding:0.45rem 0.75rem;">
                        <i class="ph ph-book-open-text" style="font-size:0.875rem;"></i>
                        <span class="sidebar-text">Al-Miftah 4</span>
                    </a>
                    <a href="<?= BASE_URL ?>/admin/input_nilai_pilih.php?kategori=Al-Miftah 3 Fasal" class="nav-link" style="font-size:0.75rem; padding:0.45rem 0.75rem;">
                        <i class="ph ph-book-open-text" style="font-size:0.875rem;"></i>
                        <span class="sidebar-text">Al-Miftah 3 Fasal</span>
                    </a>
                    <a href="<?= BASE_URL ?>/admin/input_nilai_pilih.php?kategori=Baca Kitab 4" class="nav-link" style="font-size:0.75rem; padding:0.45rem 0.75rem;">
                        <i class="ph ph-book-open" style="font-size:0.875rem;"></i>
                        <span class="sidebar-text">Baca Kitab 4</span>
                    </a>
                    <a href="<?= BASE_URL ?>/admin/input_nilai_pilih.php?kategori=Baca Kitab 5" class="nav-link" style="font-size:0.75rem; padding:0.45rem 0.75rem;">
                        <i class="ph ph-book-open" style="font-size:0.875rem;"></i>
                        <span class="sidebar-text">Baca Kitab 5</span>
                    </a>
                    <a href="<?= BASE_URL ?>/admin/input_nilai_pilih.php?kategori=Baca Kitab 6" class="nav-link" style="font-size:0.75rem; padding:0.45rem 0.75rem;">
                        <i class="ph ph-book-open" style="font-size:0.875rem;"></i>
                        <span class="sidebar-text">Baca Kitab 6</span>
                    </a>
                </div>
                <a href="<?= BASE_URL ?>/admin/rekap.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'rekap.php' ? 'active' : '' ?>">
                    <i class="ph ph-chart-bar"></i>
                    <span class="sidebar-text">Rekap Global</span>
                </a>
                <a href="<?= BASE_URL ?>/admin/rekap_kategori.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'rekap_kategori.php' ? 'active' : '' ?>">
                    <i class="ph ph-list-numbers"></i>
                    <span class="sidebar-text">Rekap Per Kategori</span>
                </a>
                <a href="<?= BASE_URL ?>/admin/saran_lampiran.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'saran_lampiran.php' ? 'active' : '' ?>">
                    <i class="ph ph-note-pencil"></i>
                    <span class="sidebar-text">Saran & Lampiran</span>
                </a>
            </div>

            <div class="nav-section">
                <div class="nav-label sidebar-text">Sistem</div>
                <a href="<?= BASE_URL ?>/admin/users.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'users.php' ? 'active' : '' ?>">
                    <i class="ph ph-users-four"></i>
                    <span class="sidebar-text">Manajemen Users</span>
                </a>
                <a href="<?= BASE_URL ?>/admin/akses_user.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'akses_user.php' ? 'active' : '' ?>">
                    <i class="ph ph-shield-check"></i>
                    <span class="sidebar-text">Akses User</span>
                </a>
            </div>

            <?php elseif($_SESSION['role'] == 'mmu'): ?>

            <div class="nav-section">
                <div class="nav-label sidebar-text">Menu Utama</div>
                <?php if (!isset($pdo) || hasRolePermission($pdo, 'mmu.menu_dashboard')): ?>
                <a href="<?= BASE_URL ?>/mmu/dashboard.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : '' ?>">
                    <i class="ph ph-squares-four"></i>
                    <span class="sidebar-text">Dashboard</span>
                </a>
                <?php endif; ?>
                <?php if (!isset($pdo) || hasRolePermission($pdo, 'mmu.menu_murid')): ?>
                <a href="<?= BASE_URL ?>/mmu/murid.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'murid.php' ? 'active' : '' ?>">
                    <i class="ph ph-users-three"></i>
                    <span class="sidebar-text">Data Murid</span>
                </a>
                <?php endif; ?>
                <?php if (!isset($pdo) || hasRolePermission($pdo, 'mmu.menu_cetak')): ?>
                <a href="<?= BASE_URL ?>/mmu/cetak_kosong.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'cetak_kosong.php' ? 'active' : '' ?>">
                    <i class="ph ph-printer"></i>
                    <span class="sidebar-text">Cetak Form Kosong</span>
                </a>
                <?php endif; ?>
                <?php if (!isset($pdo) || hasRolePermission($pdo, 'mmu.menu_rekap')): ?>
                <a href="<?= BASE_URL ?>/mmu/rekap.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'rekap.php' ? 'active' : '' ?>">
                    <i class="ph ph-chart-line-up"></i>
                    <span class="sidebar-text">Rekap Hasil Ujian</span>
                </a>
                <?php endif; ?>
            </div>

            <?php elseif($_SESSION['role'] == 'juri'): ?>

            <div class="nav-section">
                <div class="nav-label sidebar-text">Menu Utama</div>
                <?php if (!isset($pdo) || hasRolePermission($pdo, 'juri.menu_dashboard')): ?>
                <a href="<?= BASE_URL ?>/juri/dashboard.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : '' ?>">
                    <i class="ph ph-squares-four"></i>
                    <span class="sidebar-text">Dashboard</span>
                </a>
                <?php endif; ?>
                <?php if (!isset($pdo) || hasRolePermission($pdo, 'juri.menu_input_nilai')): ?>
                <a href="<?= BASE_URL ?>/juri/penugasan.php" class="nav-link <?= in_array(basename($_SERVER['PHP_SELF']), ['penugasan.php', 'input_nilai.php'], true) ? 'active' : '' ?>">
                    <i class="ph ph-pencil-simple-line"></i>
                    <span class="sidebar-text">Input Nilai</span>
                </a>
                <?php endif; ?>
                <?php if (!isset($pdo) || hasRolePermission($pdo, 'juri.menu_soal_ujian')): ?>
                <a href="<?= BASE_URL ?>/juri/soal_ujian.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'soal_ujian.php' ? 'active' : '' ?>">
                    <i class="ph ph-file-pdf"></i>
                    <span class="sidebar-text">Soal Ujian</span>
                </a>
                <?php endif; ?>
                <?php if (!isset($pdo) || hasRolePermission($pdo, 'juri.menu_saran')): ?>
                <a href="<?= BASE_URL ?>/juri/saran_lampiran.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'saran_lampiran.php' ? 'active' : '' ?>">
                    <i class="ph ph-note-pencil"></i>
                    <span class="sidebar-text">Saran & Lampiran</span>
                </a>
                <?php endif; ?>
            </div>

            <?php elseif($_SESSION['role'] == 'korwil'): ?>

            <div class="nav-section">
                <div class="nav-label sidebar-text">Menu Utama</div>
                <?php if (!isset($pdo) || hasRolePermission($pdo, 'korwil.menu_dashboard')): ?>
                <a href="<?= BASE_URL ?>/korwil/dashboard.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : '' ?>">
                    <i class="ph ph-squares-four"></i>
                    <span class="sidebar-text">Dashboard</span>
                </a>
                <?php endif; ?>
                <?php if (!isset($pdo) || hasRolePermission($pdo, 'korwil.menu_mmu')): ?>
                <a href="<?= BASE_URL ?>/korwil/mmu.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'mmu.php' ? 'active' : '' ?>">
                    <i class="ph ph-buildings"></i>
                    <span class="sidebar-text">Data MMU</span>
                </a>
                <?php endif; ?>
                <?php if (!isset($pdo) || hasRolePermission($pdo, 'korwil.menu_juri')): ?>
                <a href="<?= BASE_URL ?>/korwil/juri.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'juri.php' ? 'active' : '' ?>">
                    <i class="ph ph-gavel"></i>
                    <span class="sidebar-text">Data Juri</span>
                </a>
                <?php endif; ?>
                <?php if (!isset($pdo) || hasRolePermission($pdo, 'korwil.menu_penugasan')): ?>
                <a href="<?= BASE_URL ?>/korwil/kebutuhan_juri.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'kebutuhan_juri.php' ? 'active' : '' ?>">
                    <i class="ph ph-clipboard-text"></i>
                    <span class="sidebar-text">Penugasan Juri</span>
                </a>
                <?php endif; ?>
            </div>

            <?php endif; ?>
        </nav>
        
        <!-- Sidebar Profile -->
        <div class="sidebar-profile">
            <!-- Theme Toggle -->
            <button id="theme-toggle" class="nav-link w-full mb-3" style="justify-content: flex-start; background: transparent; border: none; text-align: left; padding: 0.6rem 0.75rem;">
                <i class="ph ph-moon" id="theme-toggle-icon"></i>
                <span class="sidebar-text" id="theme-toggle-text">Dark Mode</span>
            </button>
            <div class="flex items-center gap-3 mb-3 user-profile-info">
                <div class="sidebar-avatar">
                    <?= strtoupper(substr($_SESSION['nama_lengkap'] ?? 'U', 0, 1)) ?>
                </div>
                <div class="overflow-hidden sidebar-text">
                    <p class="text-sm font-semibold text-white truncate"><?= htmlspecialchars($_SESSION['nama_lengkap'] ?? 'User') ?></p>
                    <p class="text-xs capitalize" style="color:rgba(255,255,255,0.4);">
                        <?= htmlspecialchars($_SESSION['role'] ?? '') ?>
                        <?php if (($_SESSION['role'] ?? '') === 'korwil' && !empty($_SESSION['korwil'])): ?>
                            &bull; <?= htmlspecialchars($_SESSION['korwil']) ?>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
            <a href="<?= BASE_URL ?>/logout.php" class="nav-link logout-link" style="color:rgba(239,68,68,0.7);">
                <i class="ph ph-sign-out"></i>
                <span class="sidebar-text">Keluar</span>
            </a>
        </div>
    </aside>

    <!-- ============ MAIN WRAPPER ============ -->
    <div class="flex-1 flex flex-col overflow-hidden relative">
        
        <!-- Mobile Header -->
        <header class="md:hidden mobile-topbar h-14 flex items-center justify-between px-4 z-10">
            <div class="flex items-center gap-2.5">
                <div class="sidebar-logo" style="width:1.75rem;height:1.75rem;font-size:0.85rem;">
                    <i class="ph ph-books"></i>
                </div>
                <span class="text-sm font-bold tracking-wide text-white">UBK-IBTIDAIYAH</span>
            </div>
            <button id="mobile-menu-btn" class="w-8 h-8 rounded-lg flex items-center justify-center text-white/60 hover:text-white hover:bg-white/10 transition-all">
                <i class="ph ph-list text-lg"></i>
            </button>
        </header>

        <!-- Content Area -->
        <main class="flex-1 overflow-x-hidden overflow-y-auto p-3 sm:p-4 md:p-6 lg:p-8" id="main-content-area" style="background:var(--bg-main, #F0F4F8);">
            <div class="max-w-7xl mx-auto">
    <?php else: ?>
        <main class="w-full h-full overflow-y-auto" style="background:var(--bg-main, #F0F4F8);">
    <?php endif; ?>
