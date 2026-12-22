<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('juri');
requireRolePermission($pdo, 'juri.menu_input_nilai');
ensurePenilaianSchema($pdo);
$juri_id = $_SESSION['user_id'];
$penugasan_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Validate Penugasan
$stmt = $pdo->prepare("
    SELECT p.id as penugasan_id, p.status, m.id as murid_id, m.nis, m.nama_murid, mmu.nama_mmu, mmu.ranting, k.nama_model, k.id as model_id
    FROM penugasan p
    JOIN murid m ON p.murid_id = m.id
    JOIN mmu ON m.mmu_id = mmu.id
    JOIN kategori_ujian k ON p.kategori_ujian_id = k.id
    WHERE p.id = ? AND p.juri_id = ?
");
$stmt->execute([$penugasan_id, $juri_id]);
$penugasan = $stmt->fetch();

if (!$penugasan) {
    die("Data tidak ditemukan atau Anda tidak memiliki akses.");
}

$permNilaiKey = ($penugasan['status'] === 'sudah_dinilai') ? 'juri.nilai_edit' : 'juri.nilai_create';
requireRolePermission($pdo, $permNilaiKey);

$model_name = $penugasan['nama_model'];
$is_almiftah_3_fasal = isAlMiftah3Fasal($model_name);
$is_almiftah = isAlMiftah10Soal($model_name);
$form_error = '';

// Handle Form Submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $saran_kritik = trim($_POST['saran_kritik'] ?? '');
    $kode_soal = trim($_POST['kode_soal'] ?? '');
    $kehadiran = $_POST['kehadiran'] ?? 'H';
    if (!in_array($kehadiran, ['H', 'A', 'I', 'S'], true)) {
        $kehadiran = 'H';
    }

    if ($kehadiran === 'H' && $kode_soal === '') {
        $form_error = 'Kode soal wajib diisi jika peserta hadir (H). Data nilai belum disimpan.';
    } else {
        // Begin Transaction
        $pdo->beginTransaction();
        try {
        // Cek apakah sudah ada penilaian sebelumnya
        $check_penilaian = $pdo->prepare("SELECT id FROM penilaian WHERE penugasan_id = ?");
        $check_penilaian->execute([$penugasan_id]);
        $existing_penilaian = $check_penilaian->fetchColumn();
        
        $nilai_akhir = 0;
        
        if ($is_almiftah) {
            $kesalahan = [];
            $total_kesalahan = 0;
            for ($i = 1; $i <= 10; $i++) {
                $val = (int)$_POST["q{$i}_salah"];
                if ($val > 5) $val = 5; // Validasi backend max 5
                if ($val < 0) $val = 0;
                $kesalahan[] = $val;
                $total_kesalahan += $val;
            }
            
            // Rumus Nilai Akhir Al-Miftah (Contoh: 100 - (Total Kesalahan * 2))
            $nilai_akhir = 100 - ($total_kesalahan * 2);
            if ($nilai_akhir < 0) $nilai_akhir = 0;
            
            if ($existing_penilaian) {
                // Update
                $update_p = $pdo->prepare("UPDATE penilaian SET nilai_akhir = ?, kehadiran = ?, waktu_input = CURRENT_TIMESTAMP WHERE id = ?");
                $update_p->execute([$nilai_akhir, $kehadiran, $existing_penilaian]);
                
                $update_a = $pdo->prepare("UPDATE nilai_almiftah SET kode_soal=?, q1_salah=?, q2_salah=?, q3_salah=?, q4_salah=?, q5_salah=?, q6_salah=?, q7_salah=?, q8_salah=?, q9_salah=?, q10_salah=?, total_kesalahan=? WHERE penilaian_id=?");
                $params = array_merge([$kode_soal], $kesalahan, [$total_kesalahan, $existing_penilaian]);
                $update_a->execute($params);
                
            } else {
                // Insert
                $insert_p = $pdo->prepare("INSERT INTO penilaian (penugasan_id, nilai_akhir, kehadiran) VALUES (?, ?, ?)");
                $insert_p->execute([$penugasan_id, $nilai_akhir, $kehadiran]);
                $new_penilaian_id = $pdo->lastInsertId();
                
                $insert_a = $pdo->prepare("INSERT INTO nilai_almiftah (penilaian_id, kode_soal, q1_salah, q2_salah, q3_salah, q4_salah, q5_salah, q6_salah, q7_salah, q8_salah, q9_salah, q10_salah, total_kesalahan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $params = array_merge([$new_penilaian_id, $kode_soal], $kesalahan, [$total_kesalahan]);
                $insert_a->execute($params);
            }
            
        } else {
            // Al-Miftah 3 Fasal & Kitab 4/5/6
            $skor_baca = (float)$_POST['skor_baca'];
            $skor_makna = (float)$_POST['skor_makna'];
            $skor_kedudukan = isset($_POST['skor_kedudukan']) ? (float)$_POST['skor_kedudukan'] : null;
            
            // Rumus Nilai Akhir
            if ($is_almiftah_3_fasal) {
                $calc3 = hitungNilaiAlMiftah3Fasal($skor_baca, $skor_kedudukan ?? 0, $skor_makna);
                $nilai_akhir = $calc3['nilai_akhir'];
            } elseif ($model_name == 'Baca Kitab 4') {
                $nilai_akhir = 100 - ($skor_baca * 3) - ($skor_makna * 3);
            } else {
                // Kitab 5 & 6
                $nilai_akhir = 100 - ($skor_baca * 3) - ($skor_makna * 3) - ($skor_kedudukan * 10);
            }
            if ($nilai_akhir < 0) $nilai_akhir = 0;
            
            if ($existing_penilaian) {
                // Update
                $update_p = $pdo->prepare("UPDATE penilaian SET nilai_akhir = ?, kehadiran = ?, waktu_input = CURRENT_TIMESTAMP WHERE id = ?");
                $update_p->execute([$nilai_akhir, $kehadiran, $existing_penilaian]);
                
                $update_k = $pdo->prepare("UPDATE nilai_kitab SET kode_soal=?, skor_baca=?, skor_makna=?, skor_kedudukan=? WHERE penilaian_id=?");
                $update_k->execute([$kode_soal, $skor_baca, $skor_makna, $skor_kedudukan, $existing_penilaian]);
            } else {
                // Insert
                $insert_p = $pdo->prepare("INSERT INTO penilaian (penugasan_id, nilai_akhir, kehadiran) VALUES (?, ?, ?)");
                $insert_p->execute([$penugasan_id, $nilai_akhir, $kehadiran]);
                $new_penilaian_id = $pdo->lastInsertId();
                
                $insert_k = $pdo->prepare("INSERT INTO nilai_kitab (penilaian_id, kode_soal, skor_baca, skor_makna, skor_kedudukan) VALUES (?, ?, ?, ?, ?)");
                $insert_k->execute([$new_penilaian_id, $kode_soal, $skor_baca, $skor_makna, $skor_kedudukan]);
            }
        }
        
        // Simpan Saran Kritik
        if(!empty($saran_kritik)){
            $pesan = "Saran untuk " . $penugasan['nama_murid'] . " (".$penugasan['nama_mmu']."): " . $saran_kritik;
            $ins_saran = $pdo->prepare("INSERT INTO saran_kritik (user_id, isi_pesan) VALUES (?, ?)");
            $ins_saran->execute([$juri_id, $pesan]);
        }
        
        // Update Status Penugasan
        $upd_status = $pdo->prepare("UPDATE penugasan SET status = 'sudah_dinilai' WHERE id = ?");
        $upd_status->execute([$penugasan_id]);
        
        $pdo->commit();
        header("Location: " . BASE_URL . "/juri/penugasan.php?success=1");
        exit;
        } catch(Exception $e) {
            $pdo->rollBack();
            die("Error: " . $e->getMessage());
        }
    }
}

// Ambil Data yang Sudah Ada (Jika edit)
$existing_data = [];
$existing_kehadiran = 'H';
$saran_eksisting = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $form_error !== '') {
    $existing_kehadiran = $_POST['kehadiran'] ?? 'H';
    if (!in_array($existing_kehadiran, ['H', 'A', 'I', 'S'], true)) {
        $existing_kehadiran = 'H';
    }
    $existing_data['kode_soal'] = $_POST['kode_soal'] ?? '';
    $saran_eksisting = $_POST['saran_kritik'] ?? '';
    if ($is_almiftah) {
        for ($i = 1; $i <= 10; $i++) {
            $existing_data["q{$i}_salah"] = (int)($_POST["q{$i}_salah"] ?? 0);
        }
    } else {
        $existing_data['skor_baca'] = $_POST['skor_baca'] ?? 0;
        $existing_data['skor_makna'] = $_POST['skor_makna'] ?? 0;
        $existing_data['skor_kedudukan'] = $_POST['skor_kedudukan'] ?? 0;
    }
} elseif ($penugasan['status'] == 'sudah_dinilai') {
    $getP = $pdo->prepare("SELECT id, kehadiran FROM penilaian WHERE penugasan_id = ?");
    $getP->execute([$penugasan_id]);
    $pRow = $getP->fetch();
    $pid = $pRow ? $pRow['id'] : 0;
    if ($pRow && !empty($pRow['kehadiran'])) {
        $existing_kehadiran = $pRow['kehadiran'];
    }
    
    if ($is_almiftah) {
        $getData = $pdo->prepare("SELECT * FROM nilai_almiftah WHERE penilaian_id = ?");
        $getData->execute([$pid]);
        $existing_data = $getData->fetch();
    } else {
        $getData = $pdo->prepare("SELECT * FROM nilai_kitab WHERE penilaian_id = ?");
        $getData->execute([$pid]);
        $existing_data = $getData->fetch();
    }
}

?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6 flex items-center justify-between">
    <div>
        <a href="<?= BASE_URL ?>/juri/penugasan.php" class="text-sm text-tosca hover:underline mb-2 inline-block"><i class="ph ph-arrow-left"></i> Kembali</a>
        <h2 class="text-2xl font-bold text-gray-800">Form Penilaian</h2>
        <p class="text-gray-500">Kategori: <strong class="text-tosca"><?= htmlspecialchars($model_name) ?></strong></p>
    </div>
</div>

<!-- Info Peserta Compact -->
<div class="bg-[#1B4965] rounded-2xl shadow-lg p-4 mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4 text-white relative overflow-hidden">
    <!-- Dekorasi Background -->
    <div class="absolute -right-5 -top-5 opacity-10 pointer-events-none">
        <i class="ph ph-user-circle text-8xl"></i>
    </div>
    
    <div class="flex items-center gap-4 relative z-10">
        <div class="w-12 h-12 rounded-full bg-white/20 backdrop-blur flex items-center justify-center text-xl font-bold shadow-inner border border-white/20">
            <?= substr($penugasan['nama_murid'], 0, 1) ?>
        </div>
        <div>
            <h3 class="text-lg font-bold text-white"><?= htmlspecialchars($penugasan['nama_murid']) ?></h3>
            <p class="text-white/60 text-sm font-mono">NIS: <?= htmlspecialchars($penugasan['nis']) ?></p>
        </div>
    </div>
    <div class="flex items-center bg-white/10 backdrop-blur px-4 py-2 rounded-xl border border-white/10 relative z-10">
        <i class="ph ph-buildings mr-2 text-tosca-light text-lg"></i>
        <span class="text-sm font-medium text-white"><?= htmlspecialchars($penugasan['nama_mmu']) ?></span>
        <?php if(!empty($penugasan['ranting'])): ?>
            <div class="w-px h-4 bg-white/30 mx-3"></div>
            <i class="ph ph-map-pin mr-1.5 text-tosca-light text-lg"></i>
            <span class="text-sm font-medium text-white"><?= htmlspecialchars($penugasan['ranting']) ?></span>
        <?php endif; ?>
    </div>
</div>

<!-- Form Input -->
<div>
        <?php if ($form_error !== ''): ?>
        <div class="mb-4 p-4 rounded-xl bg-red-50 border border-red-200 flex items-start shadow-sm">
            <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5 shrink-0"></i>
            <p class="text-sm text-red-700 font-semibold"><?= htmlspecialchars($form_error) ?></p>
        </div>
        <?php endif; ?>

        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <form method="POST" action="" id="form-input-nilai">

                <!-- Kode Soal & Kehadiran (Dipisah) -->
                <div class="grid grid-cols-1 md:grid-cols-12 gap-4 mb-6">
                    <div class="md:col-span-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2" for="kode_soal">
                            <i class="ph ph-barcode mr-1"></i> Kode Soal <span id="kode-soal-req-star" class="text-red-500 font-bold">*</span>
                        </label>
                        <input type="text" name="kode_soal" id="kode_soal" value="<?= htmlspecialchars($existing_data['kode_soal'] ?? '') ?>" class="w-full px-4 py-2.5 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm" placeholder="Masukkan kode soal">
                        <p id="kode-soal-hint" class="text-xs text-red-500 mt-1 font-medium">Wajib diisi jika peserta hadir (H).</p>
                    </div>
                    <div class="md:col-span-8">
                        <label class="block text-sm font-medium text-gray-700 mb-2"><i class="ph ph-check-square mr-1"></i> Kehadiran / Ket. (H, A, I, S)</label>
                        <?= renderKehadiranChecklistInput($existing_kehadiran) ?>
                    </div>
                </div>
                
                <?php if($is_almiftah): ?>
                    <h4 class="font-bold text-gray-800 mb-4 border-b border-gray-100 pb-2 flex items-center"><i class="ph ph-list-numbers text-tosca mr-2 text-xl"></i> Lembar Jawaban Al-Miftah</h4>
                    <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
                        <?php for($i = 1; $i <= 10; $i++): ?>
                            <div class="bg-gray-50 p-3 rounded-xl border border-gray-100 focus-within:ring-2 focus-within:ring-tosca focus-within:border-tosca transition-colors">
                                <label class="block text-xs font-bold text-gray-500 mb-2 uppercase text-center tracking-wider">Soal <?= $i ?></label>
                                <div class="flex items-center justify-center gap-1">
                                    <button type="button" onclick="changeNilai('q<?= $i ?>', -1)" class="w-7 h-7 rounded-lg bg-gray-200 hover:bg-gray-300 flex items-center justify-center text-gray-600 font-bold text-sm transition-colors">−</button>
                                    <input type="number" name="q<?= $i ?>_salah" id="q<?= $i ?>" min="0" max="5" value="<?= $existing_data["q{$i}_salah"] ?? 0 ?>" required 
                                           class="w-12 text-center text-xl font-bold bg-transparent border-0 border-b-2 border-gray-300 focus:ring-0 focus:border-tosca p-1 val-input">
                                    <button type="button" onclick="changeNilai('q<?= $i ?>', 1)" class="w-7 h-7 rounded-lg bg-gray-200 hover:bg-gray-300 flex items-center justify-center text-gray-600 font-bold text-sm transition-colors">+</button>
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>
                    
                    <div class="hidden bg-gray-50 rounded-xl p-4 mb-6 flex items-center justify-between border border-gray-200">
                        <span class="font-medium text-gray-600">Simulasi Prediksi Nilai:</span>
                        <div class="text-right">
                            <span class="text-sm text-gray-500 mr-2">Total Kesalahan: <span id="tot-salah">0</span></span>
                            <span class="text-2xl font-bold text-tosca" id="prediksi-nilai">100</span>
                        </div>
                    </div>
                    
                    <script>
                        function changeNilai(id, delta) {
                            const inp = document.getElementById(id);
                            let val = parseInt(inp.value) || 0;
                            val += delta;
                            if (val < 0) val = 0;
                            if (val > 5) val = 5;
                            inp.value = val;
                            calcAlmiftah();
                        }
                        const inputs = document.querySelectorAll('.val-input');
                        function calcAlmiftah() {
                            let total = 0;
                            inputs.forEach(inp => {
                                let val = parseInt(inp.value) || 0;
                                if (val > 5) { val = 5; inp.value = 5; }
                                if (val < 0) { val = 0; inp.value = 0; }
                                total += val;
                            });
                            document.getElementById('tot-salah').innerText = total;
                            let nilai = 100 - (total * 2);
                            document.getElementById('prediksi-nilai').innerText = nilai < 0 ? 0 : nilai;
                        }
                        inputs.forEach(inp => inp.addEventListener('input', calcAlmiftah));
                        // Run once on load
                        calcAlmiftah();
                    </script>
                    
                <?php else: ?>
                    <h4 class="font-bold text-gray-800 mb-4 border-b border-gray-100 pb-2 flex items-center">
                        <i class="ph ph-book-open text-tosca mr-2 text-xl"></i>
                        <?= $is_almiftah_3_fasal ? 'Aspek Penilaian Al-Miftah 3 Fasal' : 'Aspek Penilaian Kitab' ?>
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2"><?= $is_almiftah_3_fasal ? 'Jml. Kesalahan Baca Lafadz' : 'Jml. Kesalahan Baca' ?></label>
                            <div class="flex items-center gap-2">
                                <button type="button" onclick="changeKitab('skor_baca', -1)" class="w-9 h-9 rounded-lg bg-gray-200 hover:bg-gray-300 flex items-center justify-center text-gray-600 font-bold transition-colors">−</button>
                                <input type="number" step="1" name="skor_baca" id="skor_baca" min="0" max="50" value="<?= $existing_data['skor_baca'] ?? '0' ?>" required class="flex-1 px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-lg font-medium kitab-inp text-center">
                                <button type="button" onclick="changeKitab('skor_baca', 1)" class="w-9 h-9 rounded-lg bg-gray-200 hover:bg-gray-300 flex items-center justify-center text-gray-600 font-bold transition-colors">+</button>
                            </div>
                        </div>
                        <?php if($model_name != 'Baca Kitab 4'): ?>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2"><?= $is_almiftah_3_fasal ? 'Jml. Kesalahan Kedudukan' : "Jml. Salah Kedudukan/I'rob" ?></label>
                            <div class="flex items-center gap-2">
                                <button type="button" onclick="changeKitab('skor_kedudukan', -1)" class="w-9 h-9 rounded-lg bg-gray-200 hover:bg-gray-300 flex items-center justify-center text-gray-600 font-bold transition-colors">−</button>
                                <input type="number" step="1" name="skor_kedudukan" id="skor_kedudukan" min="0" max="50" value="<?= $existing_data['skor_kedudukan'] ?? '0' ?>" required class="flex-1 px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-lg font-medium kitab-inp text-center">
                                <button type="button" onclick="changeKitab('skor_kedudukan', 1)" class="w-9 h-9 rounded-lg bg-gray-200 hover:bg-gray-300 flex items-center justify-center text-gray-600 font-bold transition-colors">+</button>
                            </div>
                        </div>
                        <?php endif; ?>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2"><?= $is_almiftah_3_fasal ? 'Jml. Kesalahan Pertanyaan' : 'Jml. Kesalahan Makna' ?></label>
                            <div class="flex items-center gap-2">
                                <button type="button" onclick="changeKitab('skor_makna', -1)" class="w-9 h-9 rounded-lg bg-gray-200 hover:bg-gray-300 flex items-center justify-center text-gray-600 font-bold transition-colors">−</button>
                                <input type="number" step="1" name="skor_makna" id="skor_makna" min="0" max="50" value="<?= $existing_data['skor_makna'] ?? '0' ?>" required class="flex-1 px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-lg font-medium kitab-inp text-center">
                                <button type="button" onclick="changeKitab('skor_makna', 1)" class="w-9 h-9 rounded-lg bg-gray-200 hover:bg-gray-300 flex items-center justify-center text-gray-600 font-bold transition-colors">+</button>
                            </div>
                        </div>
                    </div>

                    <div class="hidden bg-gray-50 rounded-xl p-4 mb-6 flex items-center justify-between border border-gray-200">
                        <span class="font-medium text-gray-600">Simulasi Rata-rata:</span>
                        <div class="text-right">
                            <span class="text-2xl font-bold text-tosca" id="prediksi-nilai-kitab">0.0</span>
                        </div>
                    </div>
                    
                    <script>
                        function changeKitab(id, delta) {
                            const inp = document.getElementById(id);
                            let val = parseInt(inp.value) || 0;
                            val += delta;
                            if (val < 0) val = 0;
                            if (val > 50) val = 50;
                            inp.value = val;
                            calcKitab();
                        }
                        const inputs = document.querySelectorAll('.kitab-inp');
                        const isKitab4 = <?= $model_name == 'Baca Kitab 4' ? 'true' : 'false' ?>;
                        const isAlMiftah3Fasal = <?= $is_almiftah_3_fasal ? 'true' : 'false' ?>;
                        function calcKitab() {
                            let totalNilai = 100;
                            let sBaca = parseInt(document.getElementById('skor_baca')?.value) || 0;
                            let sMakna = parseInt(document.getElementById('skor_makna')?.value) || 0;
                            let sKedudukan = parseInt(document.getElementById('skor_kedudukan')?.value) || 0;
                            
                            if (isAlMiftah3Fasal) {
                                const totSalahPertanyaan = sMakna + sKedudukan;
                                const nilaiLafadz = 50 - (sBaca * 2);
                                const nilaiPertanyaan = 50 - (totSalahPertanyaan * 2);
                                totalNilai = nilaiLafadz + nilaiPertanyaan;
                            } else if (isKitab4) {
                                totalNilai = 100 - (sBaca * 3) - (sMakna * 3);
                            } else {
                                totalNilai = 100 - (sBaca * 3) - (sMakna * 3) - (sKedudukan * 10);
                            }
                            if (totalNilai < 0) totalNilai = 0;
                            
                            document.getElementById('prediksi-nilai-kitab').innerText = totalNilai.toFixed(1);
                        }
                        inputs.forEach(inp => inp.addEventListener('input', calcKitab));
                        calcKitab();
                    </script>
                <?php endif; ?>
                
                <div class="flex items-center justify-between border-b border-gray-100 pb-2 mb-4 mt-8">
                    <h4 class="font-bold text-gray-800 flex items-center"><i class="ph ph-chat-centered-text text-tosca mr-2 text-xl"></i> Evaluasi Tambahan</h4>
                    <button type="button" onclick="document.getElementById('evaluasi-tambahan-container').classList.toggle('hidden')" class="px-3 py-1.5 text-xs border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors flex items-center text-gray-600">
                        <i class="ph ph-eye-slash mr-1.5"></i> Sembunyikan / Tampilkan
                    </button>
                </div>
                
                <div id="evaluasi-tambahan-container" class="mb-6 hidden">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Saran, Kritik, atau Catatan untuk Murid/Lembaga</label>
                    <textarea name="saran_kritik" rows="4" class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca focus:border-tosca text-sm" placeholder="Contoh: Perlu banyak latihan membaca kitab tanpa baris pada bab Nahwu..."><?= htmlspecialchars($saran_eksisting) ?></textarea>
                </div>
                
                <div class="flex justify-end pt-4 border-t border-gray-100">
                    <button type="submit" id="btn-submit" class="btn-primary w-full sm:w-auto px-8 py-3 rounded-xl font-bold text-lg shadow-lg flex items-center justify-center">
                        <i class="ph ph-floppy-disk mr-2 text-xl"></i> Simpan Nilai Akhir
                    </button>
                </div>
                
            </form>
        </div>
        
        <!-- Spasi tambahan untuk mobile agar bisa di-scroll sampai mentok bawah -->
        <div class="h-24 sm:h-8"></div>
    </div>
    
    <script>
    (function () {
        const form = document.getElementById('form-input-nilai');
        const kodeInput = document.getElementById('kode_soal');
        const reqStar = document.getElementById('kode-soal-req-star');
        const hintEl = document.getElementById('kode-soal-hint');
        const radios = document.querySelectorAll('input[name="kehadiran"]');

        function getSelectedKehadiran() {
            const checked = document.querySelector('input[name="kehadiran"]:checked');
            return checked ? checked.value : 'H';
        }

        function syncKodeSoalRequirement() {
            const isHadir = getSelectedKehadiran() === 'H';
            if (kodeInput) {
                kodeInput.required = isHadir;
                kodeInput.placeholder = isHadir ? 'Wajib isi kode soal' : 'Masukkan kode soal (opsional)';
            }
            if (reqStar) reqStar.classList.toggle('hidden', !isHadir);
            if (hintEl) {
                hintEl.textContent = isHadir ? 'Wajib diisi jika peserta hadir (H).' : 'Opsional jika peserta berstatus A / I / S.';
                hintEl.className = isHadir ? 'text-xs text-red-500 mt-1 font-medium' : 'text-xs text-gray-400 mt-1';
            }
        }

        radios.forEach(r => r.addEventListener('change', syncKodeSoalRequirement));
        syncKodeSoalRequirement();

        if (form) {
            form.addEventListener('submit', function (e) {
                if (getSelectedKehadiran() === 'H' && kodeInput && kodeInput.value.trim() === '') {
                    e.preventDefault();
                    kodeInput.classList.add('border-red-500', 'ring-2', 'ring-red-200');
                    kodeInput.focus();
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Kode Soal Wajib Diisi',
                            text: 'Peserta berstatus Hadir (H), sehingga Kode Soal wajib diisi sebelum menyimpan nilai.',
                            confirmButtonColor: '#008C99'
                        });
                    } else {
                        alert('Kode soal wajib diisi jika peserta hadir (H).');
                    }
                }
            });
        }
    })();

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            // Jangan submit jika sedang mengetik di textarea
            if (e.target.tagName !== 'TEXTAREA') {
                e.preventDefault();
                document.getElementById('btn-submit').click();
            }
        }
    });
    </script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
