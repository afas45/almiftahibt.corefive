<?php
/**
 * Role-based Access Control (Akses User) registry & enforcement helpers.
 * Admin always retains full access; Juri, Korwil, and Operator (MMU) follow configurable permissions.
 */

function getRolePermissionsCatalog() {
    return [
        'juri' => [
            'label'       => 'Penguji / Juri',
            'short'       => 'Juri',
            'icon'        => 'ph-gavel',
            'badge_bg'    => 'bg-blue-50 text-blue-700 border-blue-200',
            'card_color'  => 'bg-navy',
            'description' => 'Atur menu yang dapat dibuka Juri serta izin input nilai baru, edit nilai tersimpan, export CSV, dan kelola saran/lampiran.',
            'menus'       => [
                'juri.menu_dashboard'   => '/juri/dashboard.php',
                'juri.menu_input_nilai' => '/juri/penugasan.php',
                'juri.menu_soal_ujian'  => '/juri/soal_ujian.php',
                'juri.menu_saran'       => '/juri/saran_lampiran.php',
            ],
            'matrix' => [
                [
                    'menu_label' => 'Dashboard Juri',
                    'menu_desc'  => 'Ringkasan progres tugas penilaian juri',
                    'menu_icon'  => 'ph-squares-four',
                    'view'       => 'juri.menu_dashboard',
                    'create'     => null,
                    'edit'       => null,
                    'delete'     => null,
                    'export'     => null,
                ],
                [
                    'menu_label' => 'Input Nilai Ujian',
                    'menu_desc'  => 'Daftar tugas murid & form penilaian',
                    'menu_icon'  => 'ph-pencil-simple-line',
                    'view'       => 'juri.menu_input_nilai',
                    'create'     => 'juri.nilai_create',
                    'edit'       => 'juri.nilai_edit',
                    'delete'     => null,
                    'export'     => 'juri.penugasan_export',
                ],
                [
                    'menu_label' => 'Soal Ujian',
                    'menu_desc'  => 'Tampilan PDF soal ukuran A4 per kategori',
                    'menu_icon'  => 'ph-file-pdf',
                    'view'       => 'juri.menu_soal_ujian',
                    'create'     => null,
                    'edit'       => null,
                    'delete'     => null,
                    'export'     => 'juri.soal_download',
                ],
                [
                    'menu_label' => 'Saran & Lampiran',
                    'menu_desc'  => 'Catatan temuan, usulan, dan upload file',
                    'menu_icon'  => 'ph-note-pencil',
                    'view'       => 'juri.menu_saran',
                    'create'     => 'juri.saran_create',
                    'edit'       => 'juri.saran_edit',
                    'delete'     => 'juri.saran_delete',
                    'export'     => null,
                ],
            ],
            'permissions' => [
                'juri.menu_dashboard'   => ['group' => 'Akses Menu', 'type' => 'menu',   'label' => 'Buka Menu Dashboard',       'desc' => 'Melihat ringkasan progres tugas penilaian juri.',               'default' => true],
                'juri.menu_input_nilai' => ['group' => 'Akses Menu', 'type' => 'menu',   'label' => 'Buka Menu Input Nilai',     'desc' => 'Melihat daftar murid yang ditugaskan kepada juri.',             'default' => true],
                'juri.menu_soal_ujian'  => ['group' => 'Akses Menu', 'type' => 'menu',   'label' => 'Buka Menu Soal Ujian',      'desc' => 'Melihat & mencetak lembar soal ujian PDF ukuran A4 per kategori.','default' => true],
                'juri.menu_saran'       => ['group' => 'Akses Menu', 'type' => 'menu',   'label' => 'Buka Menu Saran & Lampiran','desc' => 'Melihat halaman catatan temuan, usulan, dan lampiran.',         'default' => true],
                'juri.nilai_create'     => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Input Nilai Baru',       'desc' => 'Menyimpan nilai baru untuk murid yang belum dinilai.',          'default' => true],
                'juri.nilai_edit'       => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Edit Nilai Tersimpan',   'desc' => 'Mengubah kembali nilai murid yang sudah berstatus selesai.',    'default' => true],
                'juri.penugasan_export' => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Export CSV Tugas',       'desc' => 'Mengunduh daftar penugasan murid juri ke file CSV.',            'default' => true],
                'juri.soal_download'    => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Download PDF Soal',      'desc' => 'Mengunduh file PDF soal ujian dari menu Soal Ujian.',           'default' => true],
                'juri.saran_create'     => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Tambah Saran/Lampiran',  'desc' => 'Menambahkan catatan temuan, usulan, dan upload file baru.',     'default' => true],
                'juri.saran_edit'       => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Edit Saran/Lampiran',    'desc' => 'Mengubah catatan saran atau mengganti lampiran yang sudah ada.','default' => true],
                'juri.saran_delete'     => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Hapus Saran/Lampiran',   'desc' => 'Menghapus catatan saran dan lampiran milik juri.',              'default' => true],
            ],
        ],
        'korwil' => [
            'label'       => 'Koordinator Wilayah (Korwil)',
            'short'       => 'Korwil',
            'icon'        => 'ph-map-pin-area',
            'badge_bg'    => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'card_color'  => 'bg-teal',
            'description' => 'Atur menu wilayah korwil serta izin ubah kuota MMU, tambah/edit/hapus Juri, atur jadwal & penugasan, dan export.',
            'menus'       => [
                'korwil.menu_dashboard' => '/korwil/dashboard.php',
                'korwil.menu_mmu'       => '/korwil/mmu.php',
                'korwil.menu_juri'      => '/korwil/juri.php',
                'korwil.menu_penugasan' => '/korwil/kebutuhan_juri.php',
            ],
            'matrix' => [
                [
                    'menu_label' => 'Dashboard Korwil',
                    'menu_desc'  => 'Ringkasan statistik & grafik wilayah',
                    'menu_icon'  => 'ph-squares-four',
                    'view'       => 'korwil.menu_dashboard',
                    'create'     => null,
                    'edit'       => null,
                    'delete'     => null,
                    'export'     => null,
                ],
                [
                    'menu_label' => 'Data MMU',
                    'menu_desc'  => 'Daftar lembaga MMU & pengaturan kuota juri',
                    'menu_icon'  => 'ph-buildings',
                    'view'       => 'korwil.menu_mmu',
                    'create'     => null,
                    'edit'       => 'korwil.mmu_edit_kuota',
                    'delete'     => null,
                    'export'     => 'korwil.mmu_export',
                ],
                [
                    'menu_label' => 'Data Juri',
                    'menu_desc'  => 'Data akun, wilayah domisili, & rekening juri',
                    'menu_icon'  => 'ph-gavel',
                    'view'       => 'korwil.menu_juri',
                    'create'     => 'korwil.juri_create',
                    'edit'       => 'korwil.juri_edit',
                    'delete'     => 'korwil.juri_delete',
                    'export'     => 'korwil.juri_export',
                ],
                [
                    'menu_label' => 'Penugasan Juri',
                    'menu_desc'  => 'Jadwal ujian Hijriyah & plotting juri ke MMU',
                    'menu_icon'  => 'ph-clipboard-text',
                    'view'       => 'korwil.menu_penugasan',
                    'create'     => null,
                    'edit'       => 'korwil.penugasan_edit',
                    'delete'     => null,
                    'export'     => 'korwil.penugasan_export',
                ],
            ],
            'permissions' => [
                'korwil.menu_dashboard'   => ['group' => 'Akses Menu', 'type' => 'menu',   'label' => 'Buka Menu Dashboard',        'desc' => 'Melihat ringkasan statistik dan grafik wilayah korwil.',         'default' => true],
                'korwil.menu_mmu'         => ['group' => 'Akses Menu', 'type' => 'menu',   'label' => 'Buka Menu Data MMU',         'desc' => 'Melihat daftar lembaga MMU di wilayah korwil.',                  'default' => true],
                'korwil.menu_juri'        => ['group' => 'Akses Menu', 'type' => 'menu',   'label' => 'Buka Menu Data Juri',        'desc' => 'Melihat daftar juri, alamat, dan rekening di wilayah korwil.',   'default' => true],
                'korwil.menu_penugasan'   => ['group' => 'Akses Menu', 'type' => 'menu',   'label' => 'Buka Menu Penugasan Juri',   'desc' => 'Melihat jadwal ujian serta daftar penugasan juri di korwil.',    'default' => true],
                'korwil.mmu_edit_kuota'   => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Set Kuota Juri MMU',   'desc' => 'Mengubah jumlah kuota juri pada halaman Data MMU Korwil.',       'default' => true],
                'korwil.mmu_export'       => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Export CSV MMU',       'desc' => 'Mengunduh data MMU korwil dalam format CSV.',                    'default' => true],
                'korwil.juri_create'      => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Tambah & Import Juri', 'desc' => 'Menambahkan juri baru atau import data juri via CSV.',           'default' => true],
                'korwil.juri_edit'        => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Edit Data Juri',       'desc' => 'Mengubah profil, wilayah alamat, password, dan rekening juri.',  'default' => true],
                'korwil.juri_delete'      => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Hapus Data Juri',      'desc' => 'Menghapus akun juri pada korwilnya.',                            'default' => true],
                'korwil.juri_export'      => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Export CSV Juri',      'desc' => 'Mengunduh daftar juri korwil dalam format CSV.',                 'default' => true],
                'korwil.penugasan_edit'   => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Atur Penugasan/Jadwal','desc' => 'Mengubah jadwal Hijriyah, kuota, dan plotting juri ke MMU.',     'default' => true],
                'korwil.penugasan_export' => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Export CSV & PDF',     'desc' => 'Mengekspor data penugasan juri ke CSV maupun dokumen PDF.',      'default' => true],
            ],
        ],
        'mmu' => [
            'label'       => 'Operator Madrasah (MMU)',
            'short'       => 'Operator MMU',
            'icon'        => 'ph-buildings',
            'badge_bg'    => 'bg-teal/10 text-teal border-teal/20',
            'card_color'  => 'bg-green',
            'description' => 'Atur menu Operator Madrasah (MMU) serta izin tambah, edit, hapus data murid, cetak form kosong, dan rekap ujian.',
            'menus'       => [
                'mmu.menu_dashboard' => '/mmu/dashboard.php',
                'mmu.menu_murid'     => '/mmu/murid.php',
                'mmu.menu_cetak'     => '/mmu/cetak_kosong.php',
                'mmu.menu_rekap'     => '/mmu/rekap.php',
            ],
            'matrix' => [
                [
                    'menu_label' => 'Dashboard MMU',
                    'menu_desc'  => 'Ringkasan statistik & nilai terbaru murid',
                    'menu_icon'  => 'ph-squares-four',
                    'view'       => 'mmu.menu_dashboard',
                    'create'     => null,
                    'edit'       => null,
                    'delete'     => null,
                    'export'     => null,
                ],
                [
                    'menu_label' => 'Data Murid',
                    'menu_desc'  => 'Kelola daftar peserta ujian dari lembaga MMU',
                    'menu_icon'  => 'ph-users-three',
                    'view'       => 'mmu.menu_murid',
                    'create'     => 'mmu.murid_create',
                    'edit'       => 'mmu.murid_edit',
                    'delete'     => 'mmu.murid_delete',
                    'export'     => null,
                ],
                [
                    'menu_label' => 'Cetak Form Kosong',
                    'menu_desc'  => 'Preview & cetak lembar kolom nilai kosong',
                    'menu_icon'  => 'ph-printer',
                    'view'       => 'mmu.menu_cetak',
                    'create'     => null,
                    'edit'       => null,
                    'delete'     => null,
                    'export'     => null,
                ],
                [
                    'menu_label' => 'Rekap Hasil Ujian',
                    'menu_desc'  => 'Lihat & cetak rekap nilai akhir murid MMU',
                    'menu_icon'  => 'ph-chart-line-up',
                    'view'       => 'mmu.menu_rekap',
                    'create'     => null,
                    'edit'       => null,
                    'delete'     => null,
                    'export'     => null,
                ],
            ],
            'permissions' => [
                'mmu.menu_dashboard' => ['group' => 'Akses Menu', 'type' => 'menu',   'label' => 'Buka Menu Dashboard',     'desc' => 'Melihat ringkasan nilai dan statistik lembaga MMU.',     'default' => true],
                'mmu.menu_murid'     => ['group' => 'Akses Menu', 'type' => 'menu',   'label' => 'Buka Menu Data Murid',    'desc' => 'Melihat daftar peserta ujian dari lembaga MMU.',         'default' => true],
                'mmu.menu_cetak'     => ['group' => 'Akses Menu', 'type' => 'menu',   'label' => 'Buka Menu Cetak Form',    'desc' => 'Mengakses dan mencetak lembar kolom nilai kosong.',      'default' => true],
                'mmu.menu_rekap'     => ['group' => 'Akses Menu', 'type' => 'menu',   'label' => 'Buka Menu Rekap Hasil',   'desc' => 'Melihat dan mencetak rekap nilai akhir peserta MMU.',    'default' => true],
                'mmu.murid_create'   => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Tambah Data Murid',  'desc' => 'Menambahkan data murid/peserta ujian baru di MMU.',      'default' => true],
                'mmu.murid_edit'     => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Edit Data Murid',    'desc' => 'Mengubah NIS, nama, jenis kelamin, atau kelas murid.',   'default' => true],
                'mmu.murid_delete'   => ['group' => 'Editing & Aksi', 'type' => 'action', 'label' => 'Hapus Data Murid',   'desc' => 'Menghapus data murid dari daftar peserta ujian MMU.',    'default' => true],
            ],
        ],
    ];
}

function ensureRolePermissionsSchema(PDO $pdo) {
    static $done = false;
    if ($done) return;
    $done = true;

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS role_permissions (
            role VARCHAR(30) NOT NULL,
            perm_key VARCHAR(80) NOT NULL,
            allowed TINYINT(1) NOT NULL DEFAULT 1,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (role, perm_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $catalog = getRolePermissionsCatalog();
        $ins = $pdo->prepare("INSERT IGNORE INTO role_permissions (role, perm_key, allowed) VALUES (?, ?, ?)");
        foreach ($catalog as $role => $meta) {
            foreach ($meta['permissions'] as $key => $info) {
                $ins->execute([$role, $key, !empty($info['default']) ? 1 : 0]);
            }
        }
    } catch (PDOException $e) {
        // Ignore if database user lacks CREATE privilege.
    }
}

function &getRolePermissionsRuntimeCache() {
    static $cache = null;
    return $cache;
}

function resetRolePermissionsCache() {
    $cache = &getRolePermissionsRuntimeCache();
    $cache = null;
}

function getRolePermissionsMap(PDO $pdo, $role = null) {
    $cache = &getRolePermissionsRuntimeCache();
    if ($cache === null) {
        ensureRolePermissionsSchema($pdo);
        $cache = [];
        $catalog = getRolePermissionsCatalog();
        foreach ($catalog as $r => $meta) {
            $cache[$r] = [];
            foreach ($meta['permissions'] as $key => $info) {
                $cache[$r][$key] = !empty($info['default']);
            }
        }
        try {
            $rows = $pdo->query("SELECT role, perm_key, allowed FROM role_permissions")->fetchAll();
            foreach ($rows as $row) {
                if (isset($cache[$row['role']])) {
                    $cache[$row['role']][$row['perm_key']] = ((int)$row['allowed'] === 1);
                }
            }
        } catch (PDOException $e) {
            // Fall back to catalog defaults if table is unavailable.
        }
    }

    if ($role !== null) {
        return $cache[$role] ?? [];
    }
    return $cache;
}

function hasRolePermission(PDO $pdo, $permKey, $role = null) {
    $role = $role ?? ($_SESSION['role'] ?? '');
    if ($role === 'admin') {
        return true;
    }
    if ($role === '') {
        return false;
    }
    $map = getRolePermissionsMap($pdo, $role);
    return array_key_exists($permKey, $map) ? (bool)$map[$permKey] : true;
}

function getFirstAllowedUrlForRole(PDO $pdo, $role) {
    if ($role === 'admin') {
        return BASE_URL . '/admin/dashboard.php';
    }
    $catalog = getRolePermissionsCatalog();
    if (!isset($catalog[$role])) {
        return BASE_URL . '/login.php';
    }
    foreach ($catalog[$role]['menus'] as $permKey => $path) {
        if (hasRolePermission($pdo, $permKey, $role)) {
            return BASE_URL . $path;
        }
    }
    $firstPath = reset($catalog[$role]['menus']);
    return BASE_URL . ($firstPath ?: '/login.php');
}

function renderPermissionDeniedPage($message = 'Anda tidak memiliki izin untuk mengakses halaman atau fitur ini.') {
    http_response_code(403);
    require_once __DIR__ . '/header.php';
    ?>
    <div class="max-w-xl mx-auto my-12 bg-white rounded-2xl shadow-sm border border-red-100 p-8 text-center">
        <div class="w-16 h-16 rounded-2xl bg-red-50 text-red-500 flex items-center justify-center mx-auto mb-4">
            <i class="ph ph-lock-key text-3xl"></i>
        </div>
        <h2 class="text-xl font-bold text-gray-800 mb-2">Akses Dibatasi</h2>
        <p class="text-sm text-gray-500 mb-6"><?= htmlspecialchars($message) ?></p>
        <p class="text-xs text-gray-400">Hubungi Administrator apabila Anda memerlukan hak akses untuk menu atau aksi ini.</p>
    </div>
    <?php
    require_once __DIR__ . '/footer.php';
    exit;
}

function requireRolePermission(PDO $pdo, $permKey, $redirectOnPost = null) {
    if (hasRolePermission($pdo, $permKey)) {
        return true;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $redirectOnPost !== null) {
        $sep = strpos($redirectOnPost, '?') !== false ? '&' : '?';
        header("Location: " . $redirectOnPost . $sep . "error=no_permission");
        exit;
    }
    renderPermissionDeniedPage('Role Anda (' . strtoupper((string)($_SESSION['role'] ?? '')) . ') tidak diberi hak akses untuk fitur ini oleh Admin.');
}
