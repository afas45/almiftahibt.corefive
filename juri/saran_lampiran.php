<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('juri');

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] == 'add') {
        $temuan = trim($_POST['temuan'] ?? '');
        $usulan = trim($_POST['usulan'] ?? '');
        $nama_file = '';
        $file_path = '';
        $file_type = '';
        
        // Handle file upload
        if (isset($_FILES['lampiran']) && $_FILES['lampiran']['error'] == 0) {
            $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'];
            $ftype = $_FILES['lampiran']['type'];
            
            if (in_array($ftype, $allowed)) {
                $ext = pathinfo($_FILES['lampiran']['name'], PATHINFO_EXTENSION);
                $unique_name = time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                $dest = __DIR__ . '/../uploads/lampiran/' . $unique_name;
                
                if (move_uploaded_file($_FILES['lampiran']['tmp_name'], $dest)) {
                    $nama_file = trim($_POST['nama_lampiran'] ?? $_FILES['lampiran']['name']);
                    $file_path = '/ujianalmiftah/uploads/lampiran/' . $unique_name;
                    $file_type = $ftype;
                }
            } else {
                header("Location: " . BASE_URL . "/juri/saran_lampiran.php?error=filetype");
                exit;
            }
        }
        
        $stmt = $pdo->prepare("INSERT INTO saran_lampiran (user_id, temuan, usulan, nama_file, file_path, file_type) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$_SESSION['user_id'], $temuan, $usulan, $nama_file, $file_path, $file_type]);
        
        header("Location: " . BASE_URL . "/juri/saran_lampiran.php?success=add");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] == 'delete') {
        $id = (int)$_POST['id'];
        
        // Get file path to delete
        $get = $pdo->prepare("SELECT file_path FROM saran_lampiran WHERE id = ? AND user_id = ?");
        $get->execute([$id, $_SESSION['user_id']]);
        $row = $get->fetch();
        if ($row && $row['file_path']) {
            $real_path = __DIR__ . '/../' . ltrim($row['file_path'], '/ujianalmiftah/');
            if (file_exists($real_path)) {
                unlink($real_path);
            }
        }
        
        $stmt = $pdo->prepare("DELETE FROM saran_lampiran WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $_SESSION['user_id']]);
        
        header("Location: " . BASE_URL . "/juri/saran_lampiran.php?deleted=1");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] == 'edit') {
        $id = (int)$_POST['id'];
        $temuan = trim($_POST['temuan'] ?? '');
        $usulan = trim($_POST['usulan'] ?? '');
        
        $stmt = $pdo->prepare("UPDATE saran_lampiran SET temuan = ?, usulan = ? WHERE id = ? AND user_id = ?");
        $stmt->execute([$temuan, $usulan, $id, $_SESSION['user_id']]);
        
        header("Location: " . BASE_URL . "/juri/saran_lampiran.php?success=edit");
        exit;
    }
}

$stmt = $pdo->prepare("
    SELECT sl.*, u.nama_lengkap 
    FROM saran_lampiran sl 
    JOIN users u ON sl.user_id = u.id 
    WHERE sl.user_id = ?
    ORDER BY sl.tanggal DESC
");
$stmt->execute([$_SESSION['user_id']]);
$items = $stmt->fetchAll();
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between">
    <div>
        <h2 class="text-2xl font-bold text-gray-800">Saran & Lampiran</h2>
        <p class="text-gray-500">Input temuan, usulan, dan lampirkan dokumen pendukung (foto/PDF).</p>
    </div>
    <div class="mt-4 md:mt-0">
        <button onclick="document.getElementById('modal-add').classList.remove('hidden')" class="btn-primary px-4 py-2 rounded-xl flex items-center font-medium shadow-md">
            <i class="ph ph-plus-circle text-lg mr-2"></i> Tambah Saran
        </button>
    </div>
</div>

<?php if(isset($_GET['success'])): ?>
<div class="mb-6 p-4 rounded-lg bg-green-50 border border-green-200 flex items-start">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700"><?= $_GET['success'] == 'edit' ? 'Data berhasil diperbarui.' : 'Saran & lampiran berhasil ditambahkan.' ?></p>
</div>
<?php endif; ?>

<?php if(isset($_GET['deleted'])): ?>
<div class="mb-6 p-4 rounded-lg bg-green-50 border border-green-200 flex items-start">
    <i class="ph ph-check-circle text-green-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-green-700">Data berhasil dihapus.</p>
</div>
<?php endif; ?>

<?php if(isset($_GET['error'])): ?>
<div class="mb-6 p-4 rounded-lg bg-red-50 border border-red-200 flex items-start">
    <i class="ph ph-warning-circle text-red-500 text-xl mr-3 mt-0.5"></i>
    <p class="text-sm text-red-600"><?= $_GET['error'] == 'filetype' ? 'Format file tidak didukung. Gunakan JPG, PNG, GIF, WebP, atau PDF.' : 'Terjadi kesalahan.' ?></p>
</div>
<?php endif; ?>

<!-- Data Grid -->
<?php if(count($items) > 0): ?>
<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
    <?php foreach($items as $item): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden hover:shadow-md transition-shadow">
        <div class="p-6">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center text-sm text-gray-500">
                    <i class="ph ph-calendar mr-1"></i>
                    <?= date('d M Y H:i', strtotime($item['tanggal'])) ?>
                </div>
                <div class="flex items-center gap-2">
                    <button onclick="openEditModal(<?= $item['id'] ?>, <?= json_encode(htmlspecialchars($item['temuan'] ?? '')) ?>, <?= json_encode(htmlspecialchars($item['usulan'] ?? '')) ?>)" class="p-1.5 text-blue-500 bg-blue-50 hover:bg-blue-100 rounded-lg transition-colors" title="Edit">
                        <i class="ph ph-pencil-simple text-sm"></i>
                    </button>
                    <form method="POST" action="" class="inline" onsubmit="return confirm('Hapus data ini?');">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= $item['id'] ?>">
                        <button type="submit" class="p-1.5 text-red-500 bg-red-50 hover:bg-red-100 rounded-lg transition-colors" title="Hapus">
                            <i class="ph ph-trash text-sm"></i>
                        </button>
                    </form>
                </div>
            </div>
            
            <?php if(!empty($item['temuan'])): ?>
            <div class="mb-3">
                <h4 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1 flex items-center"><i class="ph ph-magnifying-glass mr-1"></i> Temuan</h4>
                <p class="text-sm text-gray-800"><?= nl2br(htmlspecialchars($item['temuan'])) ?></p>
            </div>
            <?php endif; ?>
            
            <?php if(!empty($item['usulan'])): ?>
            <div class="mb-3">
                <h4 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1 flex items-center"><i class="ph ph-lightbulb mr-1"></i> Usulan</h4>
                <p class="text-sm text-gray-800"><?= nl2br(htmlspecialchars($item['usulan'])) ?></p>
            </div>
            <?php endif; ?>
            
            <?php if(!empty($item['file_path'])): ?>
            <div class="mt-4 pt-4 border-t border-gray-100">
                <h4 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 flex items-center"><i class="ph ph-paperclip mr-1"></i> Lampiran</h4>
                <div class="flex items-center justify-between bg-gray-50 rounded-xl p-3 border border-gray-100">
                    <div class="flex items-center min-w-0">
                        <?php if(strpos($item['file_type'], 'image') !== false): ?>
                            <div class="w-12 h-12 rounded-lg overflow-hidden mr-3 flex-shrink-0 border border-gray-200">
                                <img src="<?= htmlspecialchars($item['file_path']) ?>" alt="" class="w-full h-full object-cover">
                            </div>
                        <?php else: ?>
                            <div class="w-12 h-12 rounded-lg bg-red-50 text-red-500 flex items-center justify-center mr-3 flex-shrink-0 border border-red-100">
                                <i class="ph ph-file-pdf text-2xl"></i>
                            </div>
                        <?php endif; ?>
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-800 truncate"><?= htmlspecialchars($item['nama_file'] ?: 'Lampiran') ?></p>
                            <p class="text-xs text-gray-500"><?= strpos($item['file_type'], 'pdf') !== false ? 'PDF' : 'Gambar' ?></p>
                        </div>
                    </div>
                    <a href="<?= htmlspecialchars($item['file_path']) ?>" target="_blank" class="px-3 py-1.5 text-xs font-medium border border-gray-200 rounded-lg text-gray-600 hover:bg-gray-100 transition-colors flex-shrink-0">
                        <i class="ph ph-eye mr-1"></i> Lihat
                    </a>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php else: ?>
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-12 text-center">
    <i class="ph ph-note-pencil text-5xl text-gray-300 mb-4"></i>
    <p class="text-gray-400">Belum ada data saran & lampiran.</p>
</div>
<?php endif; ?>

<!-- Modal Add -->
<div id="modal-add" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl transform transition-all max-h-[90vh] overflow-y-auto">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center sticky top-0 bg-white z-10">
            <h3 class="text-lg font-bold text-gray-800"><i class="ph ph-note-pencil text-tosca mr-2"></i> Tambah Saran & Lampiran</h3>
            <button onclick="document.getElementById('modal-add').classList.add('hidden')" class="text-gray-400 hover:text-gray-700">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" class="p-6">
            <input type="hidden" name="action" value="add">
            <div class="space-y-5">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1"><i class="ph ph-magnifying-glass mr-1"></i> Temuan</label>
                    <textarea name="temuan" rows="3" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none resize-none" placeholder="Tuliskan temuan di lapangan..."></textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1"><i class="ph ph-lightbulb mr-1"></i> Usulan</label>
                    <textarea name="usulan" rows="3" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none resize-none" placeholder="Tuliskan usulan atau rekomendasi..."></textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1"><i class="ph ph-tag mr-1"></i> Nama File Lampiran</label>
                    <input type="text" name="nama_lampiran" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none" placeholder="Contoh: Foto Pelaksanaan Ujian">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1"><i class="ph ph-paperclip mr-1"></i> Upload Lampiran (Foto/PDF)</label>
                    <input type="file" name="lampiran" accept="image/*,.pdf" class="w-full px-4 py-2 border border-gray-200 rounded-xl text-sm file:mr-4 file:py-1 file:px-3 file:rounded-full file:border-0 file:text-sm file:font-medium file:bg-tosca/10 file:text-tosca hover:file:bg-tosca/20">
                    <p class="text-xs text-gray-500 mt-1"><i class="ph ph-info mr-1"></i> Format: JPG, PNG, GIF, WebP, PDF. Maksimal 10MB.</p>
                </div>
            </div>
            <div class="mt-6 flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-add').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 btn-primary rounded-xl shadow-md">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit -->
<div id="modal-edit" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl transform transition-all">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
            <h3 class="text-lg font-bold text-gray-800"><i class="ph ph-pencil-simple text-tosca mr-2"></i> Edit Saran</h3>
            <button onclick="document.getElementById('modal-edit').classList.add('hidden')" class="text-gray-400 hover:text-gray-700">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>
        <form method="POST" action="" class="p-6">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="edit-id">
            <div class="space-y-5">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Temuan</label>
                    <textarea name="temuan" id="edit-temuan" rows="3" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none resize-none"></textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Usulan</label>
                    <textarea name="usulan" id="edit-usulan" rows="3" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-tosca/50 focus:border-tosca focus:bg-white transition-all outline-none resize-none"></textarea>
                </div>
            </div>
            <div class="mt-6 flex justify-end space-x-3">
                <button type="button" onclick="document.getElementById('modal-edit').classList.add('hidden')" class="px-4 py-2 border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 btn-primary rounded-xl shadow-md">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditModal(id, temuan, usulan) {
    document.getElementById('edit-id').value = id;
    // Decode HTML entities
    const txt = document.createElement('textarea');
    txt.innerHTML = temuan; document.getElementById('edit-temuan').value = txt.value;
    txt.innerHTML = usulan; document.getElementById('edit-usulan').value = txt.value;
    document.getElementById('modal-edit').classList.remove('hidden');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
