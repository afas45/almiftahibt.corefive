<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');
ensureKategoriUjianSchema($pdo);

// Handle actions (Add/Edit/Delete/Auto-Generate)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] == 'add') {
        $juri_id = (int)$_POST['juri_id'];
        $murid_id = (int)$_POST['murid_id'];

        $stmt = $pdo->prepare("SELECT kelas FROM murid WHERE id = ?");
        $stmt->execute([$murid_id]);
        $murid = $stmt->fetch();
        if (!$murid) {
            header("Location: " . BASE_URL . "/admin/penugasan.php?error=invalid");
            exit;
        }
        $kelas = trim((string)($murid['kelas'] ?? ''));

        $kategoris_all = $pdo->query("SELECT id, nama_model FROM kategori_ujian ORDER BY id")->fetchAll();
        $kategori_by_id = [];
        $kategori_map = [];
        foreach ($kategoris_all as $kat) {
            $kategori_by_id[(int)$kat['id']] = trim($kat['nama_model']);
            $kategori_map[strtolower(trim($kat['nama_model']))] = (int)$kat['id'];
        }

        $target_kategori_ids = [];
        if (($_POST['kategori_ujian_id'] ?? '') === 'auto') {
            foreach (getAllowedKategoriNamesForKelas($kelas) as $katName) {
                $lk = strtolower(trim($katName));
                if (isset($kategori_map[$lk])) {
                    $target_kategori_ids[] = $kategori_map[$lk];
                }
            }
            if (empty($target_kategori_ids)) {
                header("Location: " . BASE_URL . "/admin/penugasan.php?error=kelas_mismatch");
                exit;
            }
        } else {
            $kat_id_req = (int)($_POST['kategori_ujian_id'] ?? 0);
            $kat_nama = $kategori_by_id[$kat_id_req] ?? '';
            if ($kat_id_req <= 0 || $kat_nama === '' || !isKategoriAllowedForKelas($kelas, $kat_nama)) {
                header("Location: " . BASE_URL . "/admin/penugasan.php?error=kelas_mismatch");
                exit;
            }
            $target_kategori_ids = [$kat_id_req];
        }

        foreach ($target_kategori_ids as $kat_id) {
            $check = $pdo->prepare("SELECT id FROM penugasan WHERE murid_id = ? AND kategori_ujian_id = ?");
            $check->execute([$murid_id, $kat_id]);
            if ($check->rowCount() == 0) {
                $stmt = $pdo->prepare("INSERT INTO penugasan (juri_id, murid_id, kategori_ujian_id) VALUES (?, ?, ?)");
                $stmt->execute([$juri_id, $murid_id, $kat_id]);
            }
        }
        
        header("Location: " . BASE_URL . "/admin/penugasan.php?success=1");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] == 'edit') {
        $id = (int)$_POST['id'];
        $juri_id = (int)$_POST['juri_id'];
        $kategori_ujian_id = (int)$_POST['kategori_ujian_id'];

        $stmtCheck = $pdo->prepare("SELECT m.kelas FROM penugasan p JOIN murid m ON p.murid_id = m.id WHERE p.id = ?");
        $stmtCheck->execute([$id]);
        $muridKelas = $stmtCheck->fetchColumn();

        $stmtKat = $pdo->prepare("SELECT nama_model FROM kategori_ujian WHERE id = ?");
        $stmtKat->execute([$kategori_ujian_id]);
        $katNama = $stmtKat->fetchColumn();

        if ($muridKelas === false || $katNama === false || !isKategoriAllowedForKelas($muridKelas, $katNama)) {
            header("Location: " . BASE_URL . "/admin/penugasan.php?error=kelas_mismatch");
            exit;
        }
        
        $stmt = $pdo->prepare("UPDATE penugasan SET juri_id = ?, kategori_ujian_id = ? WHERE id = ?");
        $stmt->execute([$juri_id, $kategori_ujian_id, $id]);
        
        header("Location: " . BASE_URL . "/admin/penugasan.php?success=edit");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] == 'delete') {
        $id = (int)$_POST['id'];
        $stmt = $pdo->prepare("DELETE FROM penugasan WHERE id = ?");
        $stmt->execute([$id]);
        header("Location: " . BASE_URL . "/admin/penugasan.php?deleted=1");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] == 'auto_generate') {
        // ==========================================================
        // AUTO-GENERATE PENUGASAN BERDASARKAN PLOT JURI & KELAS MURID
        // Kelas 4 / IV : Al-Miftah 4, Al-Miftah 3 Fasal & Baca Kitab 4
        // Kelas 5 / V  : Baca Kitab 5
        // Kelas 6 / VI : Baca Kitab 6
        // ==========================================================
        $kategori_opt = $_POST['kategori_ujian_id'] ?? 'auto';

        // Map Nama Kategori ke ID
        $kategoris_all = $pdo->query("SELECT id, nama_model FROM kategori_ujian ORDER BY id")->fetchAll();
        $kategori_map = [];
        $kategori_by_id = [];
        foreach ($kategoris_all as $kat) {
            $namaTrim = trim($kat['nama_model']);
            $kategori_map[strtolower($namaTrim)] = (int)$kat['id'];
            $kategori_by_id[(int)$kat['id']] = $namaTrim;
        }

        // Ambil juri eksisting dari kategori Al-Miftah 4 agar Al-Miftah 3 Fasal mengikuti plotting Al-Miftah 4
        $alm4_id = $kategori_map['al-miftah 4'] ?? 0;
        $alm4_juri_by_murid = [];
        if ($alm4_id > 0) {
            $st_alm4 = $pdo->prepare("SELECT murid_id, juri_id FROM penugasan WHERE kategori_ujian_id = ?");
            $st_alm4->execute([$alm4_id]);
            foreach ($st_alm4->fetchAll() as $r4) {
                $alm4_juri_by_murid[(int)$r4['murid_id']] = (int)$r4['juri_id'];
            }
        }

        // Ambil semua MMU yang sudah punya plot juri
        $mmu_juris = $pdo->query("
            SELECT kjd.mmu_id, kjd.juri_id 
            FROM kebutuhan_juri_detail kjd 
            ORDER BY kjd.mmu_id, kjd.juri_id
        ")->fetchAll();

        // Grup juri per MMU
        $juri_per_mmu = [];
        foreach ($mmu_juris as $row) {
            $juri_per_mmu[$row['mmu_id']][] = $row['juri_id'];
        }

        if (empty($juri_per_mmu)) {
            header("Location: " . BASE_URL . "/admin/penugasan.php?error=no_plot");
            exit;
        }

        $inserted = 0;
        $skipped = 0;

        // Untuk setiap MMU yang punya juri
        foreach ($juri_per_mmu as $mmu_id => $juri_ids) {
            // Ambil murid di MMU ini
            $stmt_murid = $pdo->prepare("SELECT id, kelas, nama_murid FROM murid WHERE mmu_id = ? ORDER BY kelas ASC, nama_murid ASC");
            $stmt_murid->execute([$mmu_id]);
            $murids_mmu = $stmt_murid->fetchAll();

            if (empty($murids_mmu)) continue;

            $juri_count = count($juri_ids);
            $index_counter = 0;

            foreach ($murids_mmu as $murid) {
                $murid_id = (int)$murid['id'];
                $kelas = trim((string)($murid['kelas'] ?? ''));

                // Tentukan target kategori berdasarkan aturan kelas
                $target_kategori_ids = [];

                if ($kategori_opt !== 'auto' && is_numeric($kategori_opt) && (int)$kategori_opt > 0) {
                    // Jika admin memilih 1 kategori spesifik, tetap wajib sesuai kelas murid
                    $katOptInt  = (int)$kategori_opt;
                    $katOptNama = $kategori_by_id[$katOptInt] ?? '';
                    if ($katOptNama === '' || !isKategoriAllowedForKelas($kelas, $katOptNama)) {
                        continue;
                    }
                    $target_kategori_ids = [$katOptInt];
                } else {
                    foreach (getAllowedKategoriNamesForKelas($kelas) as $katName) {
                        $lk = strtolower(trim($katName));
                        if (isset($kategori_map[$lk])) {
                            $target_kategori_ids[] = $kategori_map[$lk];
                        }
                    }
                }

                if (empty($target_kategori_ids)) {
                    continue;
                }

                // Pick ONE juri for this student (ikuti plotting Al-Miftah 4 jika sudah ada)
                $round_robin_juri = $juri_ids[$index_counter % $juri_count];
                $index_counter++;
                $juri_id = $alm4_juri_by_murid[$murid_id] ?? $round_robin_juri;

                foreach ($target_kategori_ids as $kat_id) {
                    // Cek penugasan agar murid tidak diplot ke juri lain untuk kategori yang sama
                    $check = $pdo->prepare("SELECT id FROM penugasan WHERE murid_id = ? AND kategori_ujian_id = ?");
                    $check->execute([$murid_id, $kat_id]);

                    if ($check->rowCount() > 0) {
                        $skipped++;
                        continue;
                    }

                    $stmt_insert = $pdo->prepare("INSERT INTO penugasan (juri_id, murid_id, kategori_ujian_id) VALUES (?, ?, ?)");
                    $stmt_insert->execute([$juri_id, $murid_id, $kat_id]);
                    if ($alm4_id > 0 && $kat_id === $alm4_id) {
                        $alm4_juri_by_murid[$murid_id] = (int)$juri_id;
                    }
                    $inserted++;
                }
            }
        }

        header("Location: " . BASE_URL . "/admin/penugasan.php?success=auto&inserted=$inserted&skipped=$skipped");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] == 'clear_all') {
        $pdo->exec("DELETE FROM penugasan");
        header("Location: " . BASE_URL . "/admin/penugasan.php?deleted=all");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] == 'import_penugasan') {
        if (isset($_FILES['import_file']) && $_FILES['import_file']['error'] === 0) {
            $ext = strtolower(pathinfo($_FILES['import_file']['name'], PATHINFO_EXTENSION));
            if ($ext === 'csv') {
                $handle = fopen($_FILES['import_file']['tmp_name'], 'r');
                $first_line = fgets($handle);
                $delimiter = strpos($first_line, ';') !== false ? ';' : ',';
                rewind($handle);
                $header = fgetcsv($handle, 1000, $delimiter); // skip header row
                
                // Fetch mapping data
                $juris = $pdo->query("SELECT id, username FROM users WHERE role = 'juri'")->fetchAll();
                $juri_map = [];
                foreach ($juris as $j) $juri_map[strtolower(trim($j['username']))] = $j['id'];

                $murids = $pdo->query("SELECT id, nis, kelas FROM murid WHERE nis IS NOT NULL AND nis != ''")->fetchAll();
                $murid_map = [];
                foreach ($murids as $m) {
                    $murid_map[strtolower(trim($m['nis']))] = [
                        'id'    => (int)$m['id'],
                        'kelas' => trim((string)($m['kelas'] ?? '')),
                    ];
                }

                $kategoris_all = $pdo->query("SELECT id, nama_model FROM kategori_ujian")->fetchAll();
                $kategori_map = [];
                foreach ($kategoris_all as $kat) $kategori_map[strtolower(trim($kat['nama_model']))] = ['id' => (int)$kat['id'], 'nama_model' => trim($kat['nama_model'])];

                set_time_limit(0);
                ini_set('memory_limit', '-1');
                
                $pdo->beginTransaction();
                try {
                    $inserted = 0; $skipped = 0;
                    
                    $check_stmt = $pdo->prepare("SELECT id FROM penugasan WHERE murid_id = ? AND kategori_ujian_id = ?");
                    $update_stmt = $pdo->prepare("UPDATE penugasan SET juri_id = ? WHERE id = ?");
                    $insert_stmt = $pdo->prepare("INSERT INTO penugasan (juri_id, murid_id, kategori_ujian_id) VALUES (?, ?, ?)");
                    
                    while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                        if (count($row) < 3) { $skipped++; continue; }
                        $nis       = strtolower(trim($row[0] ?? ''));
                        $username  = strtolower(trim($row[1] ?? ''));
                        $kategori  = strtolower(trim($row[2] ?? ''));
                        
                        if (!isset($murid_map[$nis]) || !isset($juri_map[$username]) || !isset($kategori_map[$kategori])) {
                            $skipped++;
                            continue;
                        }

                        if (!isKategoriAllowedForKelas($murid_map[$nis]['kelas'], $kategori_map[$kategori]['nama_model'])) {
                            $skipped++;
                            continue;
                        }
                        
                        $murid_id = $murid_map[$nis]['id'];
                        $juri_id = $juri_map[$username];
                        $kat_id = $kategori_map[$kategori]['id'];

                        // Check if exists
                        $check_stmt->execute([$murid_id, $kat_id]);
                        if ($check_stmt->rowCount() > 0) {
                            $existing = $check_stmt->fetch();
                            $update_stmt->execute([$juri_id, $existing['id']]);
                            $inserted++;
                            continue;
                        }

                        $insert_stmt->execute([$juri_id, $murid_id, $kat_id]);
                        $inserted++;
                    }
                    $pdo->commit();
                } catch (Exception $e) {
                    $pdo->rollBack();
                    header("Location: " . BASE_URL . "/admin/penugasan.php?error=import_failed");
                    exit;
                }
                
                fclose($handle);
                header("Location: " . BASE_URL . "/admin/penugasan.php?success=import&inserted=$inserted&skipped=$skipped");
                exit;
            } else {
                header("Location: " . BASE_URL . "/admin/penugasan.php?error=format_csv");
                exit;
            }
        } else {
            header("Location: " . BASE_URL . "/admin/penugasan.php?error=upload_failed");
            exit;
        }
    }
}

$search = $_GET['search'] ?? '';
$filter_mmu = $_GET['mmu'] ?? '';
$filter_juri = $_GET['juri'] ?? '';
$filter_kategori = $_GET['kategori'] ?? '';
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

$where = "";
$conditions = [];
$params = [];

if ($search !== '') {
    $conditions[] = "(m.nama_murid LIKE ? OR j.nama_lengkap LIKE ? OR mmu.nama_mmu LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

if ($filter_mmu !== '') {
    $conditions[] = "m.mmu_id = ?";
    $params[] = (int)$filter_mmu;
}

if ($filter_juri !== '') {
    $conditions[] = "p.juri_id = ?";
    $params[] = (int)$filter_juri;
}

if ($filter_kategori !== '') {
    $conditions[] = "p.kategori_ujian_id = ?";
    $params[] = (int)$filter_kategori;
}

if (!empty($conditions)) {
    $where = "WHERE " . implode(" AND ", $conditions);
}

$stmt_count = $pdo->prepare("
    SELECT COUNT(*) 
    FROM penugasan p
    JOIN users j ON p.juri_id = j.id
    JOIN murid m ON p.murid_id = m.id
    JOIN mmu ON m.mmu_id = mmu.id
    $where
");
$stmt_count->execute($params);
$total_data = $stmt_count->fetchColumn();
$total_pages = ceil($total_data / $per_page);

$stmt_data = $pdo->prepare("
    SELECT p.*, j.nama_lengkap as juri, j.username as juri_username, m.nama_murid, m.nis, m.kelas, mmu.nama_mmu, k.nama_model,
           p.juri_id, p.murid_id, p.kategori_ujian_id
    FROM penugasan p
    JOIN users j ON p.juri_id = j.id
    JOIN murid m ON p.murid_id = m.id
    JOIN mmu ON m.mmu_id = mmu.id
    JOIN kategori_ujian k ON p.kategori_ujian_id = k.id
    $where
    ORDER BY mmu.nama_mmu ASC, j.nama_lengkap ASC, m.nama_murid ASC
    LIMIT $per_page OFFSET $offset
");
$stmt_data->execute($params);
$penugasans = $stmt_data->fetchAll();

if (isset($_GET['export']) && $_GET['export'] == 'plotting') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=data_plotting_juri_' . date('Ymd') . '.csv');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($output, ['No', 'MMU', 'ID Murid', 'Nama Murid', 'Jenis Kelamin', 'Kelas', 'Username Juri', 'Kategori Ujian', 'Status']);
    
    $stmt_export = $pdo->prepare("
        SELECT p.*, j.nama_lengkap as juri, j.username as juri_username, m.nama_murid, m.nis, m.jenis_kelamin, m.kelas, mmu.nama_mmu, k.nama_model
        FROM penugasan p
        JOIN users j ON p.juri_id = j.id
        JOIN murid m ON p.murid_id = m.id
        JOIN mmu ON m.mmu_id = mmu.id
        JOIN kategori_ujian k ON p.kategori_ujian_id = k.id
        $where
        ORDER BY mmu.nama_mmu ASC, j.nama_lengkap ASC, m.nama_murid ASC
    ");
    $stmt_export->execute($params);
    $rows = $stmt_export->fetchAll();
    $no = 1;
    foreach ($rows as $r) {
        $status = $r['status'] == 'sudah_dinilai' ? 'Selesai' : 'Belum Dinilai';
        $jk = $r['jenis_kelamin'] == 'L' ? 'L' : ($r['jenis_kelamin'] == 'P' ? 'P' : '-');
        fputcsv($output, [$no++, $r['nama_mmu'], $r['nis'], $r['nama_murid'], $jk, $r['kelas'], $r['juri_username'], $r['nama_model'], $status]);
    }
    fclose($output);
    exit;
}

if (isset($_GET['export']) && $_GET['export'] == 'template_import') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=template_import_plotting.csv');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($output, ['nis_murid', 'username_juri', 'nama_kategori']);
    fputcsv($output, ['12345678', 'juri_ahmad', 'Al-Miftah 4']);
    fclose($output);
    exit;
}

$juris = $pdo->query("SELECT id, nama_lengkap FROM users WHERE role = 'juri' ORDER BY nama_lengkap")->fetchAll();
$murids = $pdo->query("SELECT m.id, m.nama_murid, m.kelas, mmu.nama_mmu FROM murid m JOIN mmu ON m.mmu_id = mmu.id ORDER BY m.nama_murid")->fetchAll();
$kategoris = $pdo->query("SELECT id, nama_model FROM kategori_ujian ORDER BY id")->fetchAll();
$mmus_list = $pdo->query("SELECT id, nama_mmu FROM mmu ORDER BY nama_mmu")->fetchAll();
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between">
    <div>
        <h2 class="text-2xl font-bold text-gray-800">Plotting Juri & Penugasan</h2>
        <p class="text-gray-500">Data murid yang sudah di-plot ke nama Juri. Total: <span class="font-semibold text-tosca"><?= number_format($total_data) ?></span> penugasan.</p>
    </div>
    <div class="mt-4 md:mt-0 grid grid-cols-3 gap-1.5 md:flex md:gap-2">
        <button onclick="document.getElementById('modal-import').classList.remove('hidden')" class="px-2 md:px-4 py-2 rounded-xl flex items-center justify-center font-medium shadow-md bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 transition-all text-xs md:text-sm">
            <i class="ph ph-upload-simple text-sm md:text-lg mr-1 md:mr-2"></i> Import
        </button>
        <button onclick="document.getElementById('modal-auto').classList.remove('hidden')" class="px-2 md:px-4 py-2 rounded-xl flex items-center justify-center font-medium shadow-md bg-gradient-to-r from-tosca to-tosca-light text-white hover:shadow-lg transition-all text-xs md:text-sm">
            <i class="ph ph-scales text-sm md:text-lg mr-1 md:mr-2"></i> Bagi Rata
        </button>
        <button onclick="document.getElementById('modal-add').classList.remove('hidden')" class="btn-primary px-2 md:px-4 py-2 rounded-xl flex items-center justify-center font-medium shadow-md text-xs md:text-sm">
            <i class="ph ph-plus-circle text-sm md:text-lg mr-1 md:mr-2"></i> <span class="hidden sm:inline">Tambah </span>Manual
        </button>
    </div>
</div>

<?php if(isset($_GET['success'])): ?>
<div class="mb-6 p-4 rounded-lg bg-green-50 border border-green-200 flex items-start">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700">
        <?php if($_GET['success'] == 'auto'): ?>
            Generate otomatis berhasil! <strong><?= (int)($_GET['inserted'] ?? 0) ?></strong> penugasan baru ditambahkan.
            <?php if(isset($_GET['skipped']) && $_GET['skipped'] > 0): ?>
                <span class="text-yellow-600">(<?= (int)$_GET['skipped'] ?> sudah ada sebelumnya, dilewati)</span>
            <?php endif; ?>
        <?php elseif($_GET['success'] == 'edit'): ?>
            Penugasan berhasil diperbarui.
        <?php elseif($_GET['success'] == 'import'): ?>
            Import selesai! <strong><?= (int)($_GET['inserted'] ?? 0) ?></strong> penugasan berhasil ditambahkan/diperbarui.
            <?php if(isset($_GET['skipped']) && $_GET['skipped'] > 0): ?>
                <span class="text-yellow-600">(<?= (int)$_GET['skipped'] ?> dilewati karena data tidak valid atau tidak ditemukan)</span>
            <?php endif; ?>
        <?php else: ?>
            Penugasan juri berhasil ditambahkan.
        <?php endif; ?>
    </p>
</div>
<?php endif; ?>

<?php if(isset($_GET['error'])): ?>
<div class="mb-6 p-4 rounded-lg bg-red-50 border border-red-200 flex items-start">
    <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-red-600">
        <?php if($_GET['error'] == 'exists'): ?>
            Gagal! Penugasan ini sudah pernah dibuat sebelumnya.
        <?php elseif($_GET['error'] == 'no_plot'): ?>
            Gagal! Belum ada plot juri di halaman <strong>Kebutuhan Juri</strong>. Silakan tentukan juri per MMU terlebih dahulu.
        <?php elseif($_GET['error'] == 'no_kategori'): ?>
            Gagal! Pilih kategori ujian terlebih dahulu.
        <?php elseif($_GET['error'] == 'format_csv'): ?>
            Gagal! Format file import harus CSV.
        <?php elseif($_GET['error'] == 'upload_failed'): ?>
            Gagal membaca file upload.
        <?php elseif($_GET['error'] == 'kelas_mismatch'): ?>
            Kategori ujian tidak sesuai dengan kelas murid! Aturan: <strong>Kelas 4</strong> (Al-Miftah 4, Al-Miftah 3 Fasal, Baca Kitab 4), <strong>Kelas 5</strong> (Baca Kitab 5), <strong>Kelas 6</strong> (Baca Kitab 6).
        <?php else: ?>
            Terjadi kesalahan.
        <?php endif; ?>
    </p>
</div>
<?php endif; ?>

<?php if(isset($_GET['deleted'])): ?>
<div class="mb-6 p-4 rounded-lg bg-green-50 border border-green-200 flex items-start">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700">
        <?= $_GET['deleted'] == 'all' ? 'Semua penugasan berhasil dihapus.' : 'Penugasan berhasil dihapus.' ?>
    </p>
</div>
<?php endif; ?>

<!-- Toolbar Responsive (Satu Baris) -->
<div class="bg-white p-3 rounded-xl shadow-sm border border-gray-100 mb-4 flex flex-col xl:flex-row gap-3 xl:items-center justify-between">
    <!-- Form Search & Filter -->
    <form method="GET" action="" class="flex flex-col md:flex-row flex-wrap items-center gap-2 w-full xl:w-auto flex-1">
        <div class="relative w-full md:w-auto flex-1 min-w-[200px]">
            <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari Juri, Murid, atau MMU..." class="w-full pl-9 pr-3 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none">
        </div>
        
        <div class="flex w-full md:w-auto gap-2">
            <div class="flex-1 min-w-[120px] md:min-w-[140px]">
                <select name="mmu" onchange="this.form.submit()" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none bg-white">
                    <option value="">Semua MMU</option>
                    <?php foreach($mmus_list as $ml): ?>
                        <option value="<?= $ml['id'] ?>" <?= $filter_mmu == $ml['id'] ? 'selected' : '' ?>><?= htmlspecialchars($ml['nama_mmu']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="flex-1 min-w-[120px] md:min-w-[140px]">
                <select name="juri" onchange="this.form.submit()" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none bg-white">
                    <option value="">Semua Juri</option>
                    <?php foreach($juris as $jf): ?>
                        <option value="<?= $jf['id'] ?>" <?= $filter_juri == $jf['id'] ? 'selected' : '' ?>><?= htmlspecialchars($jf['nama_lengkap']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="flex-1 min-w-[120px] md:min-w-[150px]">
                <select name="kategori" onchange="this.form.submit()" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca outline-none bg-white">
                    <option value="">Semua Kategori</option>
                    <?php foreach($kategoris as $kf): ?>
                        <option value="<?= $kf['id'] ?>" <?= $filter_kategori == $kf['id'] ? 'selected' : '' ?>><?= htmlspecialchars($kf['nama_model']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <button type="submit" class="hidden md:block px-4 py-2 text-sm bg-gray-100 text-gray-700 font-medium rounded-xl hover:bg-gray-200 transition-colors">Cari</button>

        <?php if($search || $filter_mmu || $filter_juri || $filter_kategori): ?>
        <a href="<?= BASE_URL ?>/admin/penugasan.php" class="px-3 py-2 text-sm text-gray-500 hover:text-gray-700 underline transition-colors shrink-0">Reset</a>
        <?php endif; ?>
    </form>

    <!-- Export & Kosongkan Actions -->
    <div class="flex items-center gap-2 w-full xl:w-auto shrink-0 border-t xl:border-t-0 xl:border-l border-gray-100 pt-3 xl:pt-0 xl:pl-3">
        <?php 
        $export_params = ['export' => 'plotting'];
        if($search) $export_params['search'] = $search;
        if($filter_mmu) $export_params['mmu'] = $filter_mmu;
        if($filter_juri) $export_params['juri'] = $filter_juri;
        if($filter_kategori) $export_params['kategori'] = $filter_kategori;
        $export_qs = http_build_query($export_params);
        ?>
        <a href="<?= BASE_URL ?>/admin/penugasan.php?<?= $export_qs ?>" class="px-3 py-2 text-sm border border-tosca text-tosca rounded-xl hover:bg-tosca/5 transition-colors flex items-center shrink-0">
            <i class="ph ph-download-simple mr-1.5"></i> Export CSV
        </a>

        <!-- Kosongkan Semua -->
        <form method="POST" action="" onsubmit="return confirm('PERINGATAN: Semua penugasan akan dihapus. Data nilai yang sudah diinput juga akan ikut terhapus!\n\nLanjutkan?');" class="inline shrink-0">
            <input type="hidden" name="action" value="clear_all">
            <button type="submit" class="px-3 py-2 text-sm border border-red-200 rounded-xl hover:bg-red-50 transition-colors flex items-center text-red-500">
                <i class="ph ph-trash mr-1.5"></i> Kosongkan
            </button>
        </form>
    </div>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">No</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">MMU</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">Nama Murid</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">Kls</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">Nama Juri</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">Kategori</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100">Status</th>
                    <th class="py-2 px-3 bg-gray-50 font-medium text-gray-500 text-xs border-b border-gray-100 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach($penugasans as $idx => $p): ?>
                <tr class="hover:bg-gray-50/50 transition-colors">
                    <td class="py-2.5 px-3 text-xs text-gray-400 font-mono"><?= $offset + $idx + 1 ?></td>
                    <td class="py-2.5 px-3 text-xs text-gray-600">
                        <i class="ph ph-buildings mr-1 text-tosca"></i><?= htmlspecialchars($p['nama_mmu']) ?>
                    </td>
                    <td class="py-2.5 px-3">
                        <div class="text-[10px] text-gray-400 font-mono mb-0.5">ID: <?= htmlspecialchars($p['nis'] ?? '') ?></div>
                        <div class="font-medium text-gray-800 text-xs"><?= htmlspecialchars($p['nama_murid']) ?></div>
                    </td>
                    <td class="py-2.5 px-3 text-xs text-gray-600"><?= htmlspecialchars($p['kelas'] ?: '-') ?></td>
                    <td class="py-2.5 px-3">
                        <div class="text-[10px] text-gray-400 font-mono mb-0.5"><?= htmlspecialchars($p['juri_username'] ?? '') ?></div>
                        <div class="text-xs font-medium text-gray-800">
                            <i class="ph ph-gavel text-blue-500 mr-1"></i><?= htmlspecialchars($p['juri']) ?>
                        </div>
                    </td>
                    <td class="py-2.5 px-3">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-tosca/10 text-tosca border border-tosca/20">
                            <?= htmlspecialchars($p['nama_model']) ?>
                        </span>
                    </td>
                    <td class="py-2.5 px-3">
                        <?php if($p['status'] == 'sudah_dinilai'): ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-green-100 text-green-800"><i class="ph ph-check-circle mr-1"></i>Selesai</span>
                        <?php else: ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-yellow-100 text-yellow-800"><i class="ph ph-clock mr-1"></i>Belum</span>
                        <?php endif; ?>
                    </td>
                    <td class="py-2.5 px-3 text-right whitespace-nowrap">
                        <button onclick="openEditModal(<?= $p['id'] ?>, <?= $p['juri_id'] ?>, '<?= htmlspecialchars(addslashes($p['nama_murid'])) ?> (<?= htmlspecialchars(addslashes($p['nama_mmu'])) ?>)', <?= $p['kategori_ujian_id'] ?>, '<?= htmlspecialchars(addslashes($p['kelas'] ?? '')) ?>')" class="p-2 text-blue-500 bg-blue-50 hover:bg-blue-100 rounded-lg transition-colors mr-1" title="Edit Juri & Kategori">
                            <i class="ph ph-pencil-simple text-lg"></i>
                        </button>
                        <form method="POST" action="" class="inline-block" onsubmit="return confirm('Hapus penugasan ini? Jika nilai sudah diinput, maka data nilai akan ikut terhapus!');">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= $p['id'] ?>">
                            <button type="submit" class="p-2 text-red-500 bg-red-50 hover:bg-red-100 rounded-lg transition-colors" title="Hapus">
                                <i class="ph ph-trash text-lg"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(count($penugasans) == 0): ?>
                <tr>
                    <td colspan="8" class="py-8 px-6 text-center text-gray-400">Belum ada penugasan yang dibuat.</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    
    <?php 
    require_once __DIR__ . '/../includes/pagination.php';
    $additional_params = [];
    if ($search !== '') $additional_params['search'] = $search;
    if ($filter_mmu !== '') $additional_params['mmu'] = $filter_mmu;
    if ($filter_juri !== '') $additional_params['juri'] = $filter_juri;
    if ($filter_kategori !== '') $additional_params['kategori'] = $filter_kategori;
    renderPagination($total_pages, $page, '', $additional_params);
    ?>
</div>

<!-- Modal Bagi Rata Otomatis -->
<div id="modal-auto" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl transform transition-all">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gradient-to-r from-tosca/5 to-tosca-light/5">
            <h3 class="text-lg font-bold text-gray-800"><i class="ph ph-scales text-tosca mr-2"></i>Bagi Rata Murid (Plotting Juri)</h3>
            <button onclick="document.getElementById('modal-auto').classList.add('hidden')" class="text-gray-400 hover:text-gray-700">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>
        <form method="POST" action="" class="p-6" onsubmit="return confirm('Murid akan dibagi rata ke juri per MMU sesuai aturan kelas.\n\nPenugasan yang sudah ada tidak akan dibuat ulang (aman).\n\nLanjutkan?');">
            <input type="hidden" name="action" value="auto_generate">
            
            <div class="mb-4 p-4 bg-blue-50 border border-blue-100 rounded-xl">
                <h4 class="text-sm font-bold text-blue-800 mb-2"><i class="ph ph-info mr-1"></i> Aturan Plotting Berdasarkan Kelas:</h4>
                <ul class="text-xs text-blue-700 space-y-1.5 list-disc ml-4">
                    <li><strong>Kelas 4 / IV</strong> ➔ Di-plot untuk <strong>Al-Miftah 4</strong>, <strong>Al-Miftah 3 Fasal</strong> &amp; <strong>Baca Kitab 4</strong></li>
                    <li><strong>Kelas 5 / V</strong> ➔ Di-plot untuk <strong>Baca Kitab 5</strong></li>
                    <li><strong>Kelas 6 / VI</strong> ➔ Di-plot untuk <strong>Baca Kitab 6</strong></li>
                    <li>Pembagian juri dilakukan merata (round-robin) sesuai plot di Kebutuhan Juri &amp; mengikuti plotting Al-Miftah 4.</li>
                </ul>
            </div>

            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">Pilih Mode Pembagian</label>
                <select name="kategori_ujian_id" required class="w-full px-4 py-2.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca font-medium text-sm">
                    <option value="auto" selected>✨ Otomatis Sesuai Kelas (Rekomendasi)</option>
                    <?php foreach($kategoris as $k): ?>
                        <option value="<?= $k['id'] ?>">Manual Khusus: <?= htmlspecialchars($k['nama_model']) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="text-xs text-gray-400 mt-1">Pilih "Otomatis Sesuai Kelas" agar murid langsung di-plot ke kategori ujian yang sesuai dengan tingkat kelasnya.</p>
            </div>

            <div class="flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-auto').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50 text-sm">Batal</button>
                <button type="submit" class="px-5 py-2 btn-primary rounded-xl shadow-md hover:shadow-lg transition-all font-medium text-sm flex items-center">
                    <i class="ph ph-scales mr-1.5"></i> Proses Bagi Rata
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Add Penugasan -->
<div id="modal-add" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl transform transition-all">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
            <h3 class="text-lg font-bold text-gray-800">Plotting Juri Baru</h3>
            <button onclick="document.getElementById('modal-add').classList.add('hidden')" class="text-gray-400 hover:text-gray-700">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>
        <form method="POST" action="" class="p-6">
            <input type="hidden" name="action" value="add">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Pilih Juri</label>
                    <select name="juri_id" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                        <option value="">-- Pilih Juri --</option>
                        <?php foreach($juris as $j): ?>
                            <option value="<?= $j['id'] ?>"><?= htmlspecialchars($j['nama_lengkap']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Pilih Murid (Peserta)</label>
                    <select name="murid_id" id="add-murid" onchange="filterKategoriOptionsByKelas('add-murid', 'add-kategori', 'add-kelas-hint')" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                        <option value="" data-kelas="">-- Pilih Murid --</option>
                        <?php foreach($murids as $m): ?>
                            <option value="<?= $m['id'] ?>" data-kelas="<?= htmlspecialchars($m['kelas'] ?? '') ?>"><?= htmlspecialchars($m['nama_murid']) ?> (<?= htmlspecialchars($m['nama_mmu']) ?><?= !empty($m['kelas']) ? ' • Kls ' . htmlspecialchars($m['kelas']) : '' ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kategori Ujian</label>
                    <select name="kategori_ujian_id" id="add-kategori" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                        <option value="auto" data-model="auto">Otomatis Sesuai Kelas (Disarankan)</option>
                        <option value="" data-model="placeholder" disabled>-- Atau Pilih Sesuai Kelas --</option>
                        <?php foreach($kategoris as $k): ?>
                            <option value="<?= $k['id'] ?>" data-model="<?= htmlspecialchars($k['nama_model']) ?>"><?= htmlspecialchars($k['nama_model']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p id="add-kelas-hint" class="text-xs text-gray-400 mt-1">Pilih murid terlebih dahulu untuk menyesuaikan kategori ujian dengan kelasnya.</p>
                </div>
            </div>
            <div class="mt-6 flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-add').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 btn-primary rounded-xl shadow-md">Simpan Penugasan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Penugasan (Hanya Edit Juri & Kategori Ujian) -->
<div id="modal-edit" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl transform transition-all">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
            <h3 class="text-lg font-bold text-gray-800"><i class="ph ph-pencil-simple text-tosca mr-2"></i>Edit Penugasan</h3>
            <button onclick="document.getElementById('modal-edit').classList.add('hidden')" class="text-gray-400 hover:text-gray-700">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>
        <form method="POST" action="" class="p-6">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="edit-id">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Murid (Peserta)</label>
                    <input type="text" id="edit-murid-nama" disabled class="w-full px-4 py-2 border border-gray-200 rounded-xl bg-gray-100 text-gray-700 font-medium text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Pilih Juri Penilai</label>
                    <select name="juri_id" id="edit-juri" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                        <?php foreach($juris as $j): ?>
                            <option value="<?= $j['id'] ?>"><?= htmlspecialchars($j['nama_lengkap']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kategori Ujian</label>
                    <select name="kategori_ujian_id" id="edit-kategori" required class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca">
                        <?php foreach($kategoris as $k): ?>
                            <option value="<?= $k['id'] ?>" data-model="<?= htmlspecialchars($k['nama_model']) ?>"><?= htmlspecialchars($k['nama_model']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p id="edit-kelas-hint" class="text-xs text-gray-400 mt-1"></p>
                </div>
            </div>
            <div class="mt-6 flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-edit').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 btn-primary rounded-xl shadow-md">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Import -->
<div id="modal-import" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
            <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2"><i class="ph ph-upload-simple text-tosca"></i> Import Plotting Juri</h3>
            <button onclick="document.getElementById('modal-import').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xl"></i></button>
        </div>
        <div class="p-6 space-y-4">
            <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 text-sm text-blue-700 space-y-1">
                <p class="font-semibold flex items-center gap-2"><i class="ph ph-info"></i> Format File CSV:</p>
                <p>Kolom: <code class="bg-blue-100 px-1 rounded">nis_murid</code>, <code class="bg-blue-100 px-1 rounded">username_juri</code>, <code class="bg-blue-100 px-1 rounded">nama_kategori</code></p>
                <p>• Baris pertama adalah header (dilewati otomatis)</p>
                <p>• Jika murid sudah diplot untuk kategori yang sama, data juri akan ditimpa (diupdate) dengan yang baru dari file CSV</p>
                <a href="?export=template_import" class="inline-flex items-center gap-1 mt-1 text-tosca font-semibold underline">
                    <i class="ph ph-download-simple"></i> Download template CSV
                </a>
            </div>
            <form method="POST" action="" enctype="multipart/form-data" class="space-y-3">
                <input type="hidden" name="action" value="import_penugasan">
                <label class="block cursor-pointer border-2 border-dashed border-gray-300 rounded-xl p-6 text-center hover:border-tosca hover:bg-tosca/5 transition-all">
                    <i class="ph ph-file-csv text-4xl text-gray-400 block mb-2"></i>
                    <span class="text-sm text-gray-600">Klik untuk pilih file CSV</span>
                    <input type="file" name="import_file" accept=".csv" required class="hidden" onchange="document.getElementById('csv-name-import').textContent = this.files[0].name">
                    <p id="csv-name-import" class="mt-2 text-xs text-tosca font-medium"></p>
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
function getTingkatKelasJs(kelasRaw) {
    const k = String(kelasRaw || '').toUpperCase().trim();
    if (!k) return null;
    if (/(?:^|[^0-9])4(?:[^0-9]|$)/.test(k) || /\bIV\b/.test(k)) return 4;
    if (/(?:^|[^0-9])5(?:[^0-9]|$)/.test(k) || (/\bV\b/.test(k) && !/\b(IV|VI)\b/.test(k))) return 5;
    if (/(?:^|[^0-9])6(?:[^0-9]|$)/.test(k) || /\bVI\b/.test(k)) return 6;
    return null;
}

function getAllowedModelsForTingkat(tingkat) {
    if (tingkat === 4) return ['al-miftah 4', 'al-miftah 3 fasal', 'baca kitab 4'];
    if (tingkat === 5) return ['baca kitab 5'];
    if (tingkat === 6) return ['baca kitab 6'];
    return [];
}

function applyKelasFilterToSelect(kelasRaw, selectEl, hintEl) {
    const tingkat = getTingkatKelasJs(kelasRaw);
    const allowed = getAllowedModelsForTingkat(tingkat);
    let firstValidValue = null;

    Array.from(selectEl.options).forEach(opt => {
        const modelAttr = (opt.dataset.model || '').trim().toLowerCase();
        if (modelAttr === 'auto') {
            opt.hidden = false;
            opt.disabled = false;
            return;
        }
        if (modelAttr === 'placeholder') {
            opt.hidden = false;
            opt.disabled = true;
            return;
        }
        if (tingkat === null) {
            opt.hidden = false;
            opt.disabled = false;
            return;
        }
        const ok = allowed.includes(modelAttr);
        opt.hidden = !ok;
        opt.disabled = !ok;
        if (ok && firstValidValue === null) {
            firstValidValue = opt.value;
        }
    });

    const selectedOpt = selectEl.options[selectEl.selectedIndex];
    if (selectedOpt && selectedOpt.disabled && firstValidValue !== null) {
        selectEl.value = firstValidValue;
    }

    if (hintEl) {
        if (tingkat === 4) {
            hintEl.textContent = 'Kelas 4: Al-Miftah 4, Al-Miftah 3 Fasal, Baca Kitab 4.';
        } else if (tingkat === 5) {
            hintEl.textContent = 'Kelas 5: Baca Kitab 5.';
        } else if (tingkat === 6) {
            hintEl.textContent = 'Kelas 6: Baca Kitab 6.';
        } else {
            hintEl.textContent = 'Pastikan kelas murid diisi 4, 5, atau 6 agar sesuai kategori ujian.';
        }
    }
}

function filterKategoriOptionsByKelas(muridSelectId, kategoriSelectId, hintId) {
    const muridSel = document.getElementById(muridSelectId);
    const katSel = document.getElementById(kategoriSelectId);
    const hintEl = document.getElementById(hintId);
    const opt = muridSel.options[muridSel.selectedIndex];
    const kelasRaw = opt ? (opt.dataset.kelas || '') : '';
    applyKelasFilterToSelect(kelasRaw, katSel, hintEl);
}

function openEditModal(id, juriId, muridNama, kategoriId, muridKelas) {
    document.getElementById('edit-id').value = id;
    document.getElementById('edit-juri').value = juriId;
    document.getElementById('edit-murid-nama').value = muridNama + (muridKelas ? (' [Kelas ' + muridKelas + ']') : '');
    const editKatSel = document.getElementById('edit-kategori');
    editKatSel.value = kategoriId;
    applyKelasFilterToSelect(muridKelas || '', editKatSel, document.getElementById('edit-kelas-hint'));
    document.getElementById('modal-edit').classList.remove('hidden');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
