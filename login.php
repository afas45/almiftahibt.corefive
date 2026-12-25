<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    header("Location: " . getFirstAllowedUrlForRole($pdo, $_SESSION['role']));
    exit;
}

ensureKorwilSchema($pdo);

$korwils = $pdo->query("SELECT DISTINCT korwil FROM mmu WHERE korwil IS NOT NULL AND korwil != '' ORDER BY korwil ASC")->fetchAll(PDO::FETCH_COLUMN);

if (isset($_GET['ajax']) && $_GET['ajax'] === 'next_username') {
    header('Content-Type: application/json; charset=utf-8');
    $kw = trim($_GET['korwil'] ?? '');
    if ($kw === '' || !in_array($kw, $korwils, true)) {
        echo json_encode(['username' => '']);
        exit;
    }
    echo json_encode(['username' => generateNextJuriUsername($pdo, $kw)]);
    exit;
}

$error = '';
$reg_error = '';
$reg_success = '';
$prefill_username = $_POST['username'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form_action = $_POST['form_action'] ?? 'login';

    if ($form_action === 'register_juri') {
        $reg_nama      = trim($_POST['reg_nama'] ?? '');
        $reg_korwil    = trim($_POST['reg_korwil'] ?? '');
        $reg_desa      = trim($_POST['reg_desa'] ?? '');
        $reg_kecamatan = trim($_POST['reg_kecamatan'] ?? '');
        $reg_kabupaten = trim($_POST['reg_kabupaten'] ?? '');
        $reg_provinsi  = trim($_POST['reg_provinsi'] ?? '');
        $reg_nama_bank = trim($_POST['reg_nama_bank'] ?? '');
        $reg_rekening  = trim($_POST['reg_rekening'] ?? '');
        $reg_atas_nama = trim($_POST['reg_atas_nama'] ?? '');
        $reg_pass_raw  = trim($_POST['reg_password'] ?? '');

        if ($reg_nama === '' || $reg_korwil === '' || $reg_desa === '' || $reg_kecamatan === '' || $reg_kabupaten === '' || $reg_provinsi === '' || $reg_nama_bank === '' || $reg_rekening === '' || $reg_atas_nama === '') {
            $reg_error = 'Semua data pendaftaran (Nama, Korwil, Alamat Wilayah, Nama Bank, No. Rekening, dan Atas Nama) wajib diisi.';
        } elseif (!in_array($reg_korwil, $korwils, true)) {
            $reg_error = 'Korwil yang dipilih tidak valid.';
        } else {
            $used_default_pass = ($reg_pass_raw === '');
            $pass_hash = password_hash($used_default_pass ? '123456' : $reg_pass_raw, PASSWORD_DEFAULT);
            $alamat_str = formatAlamatJuri($reg_desa, $reg_kecamatan, $reg_kabupaten, $reg_provinsi, $reg_korwil);

            $stmt = $pdo->prepare("
                INSERT INTO users (username, password, role, korwil, nama_lengkap, alamat, desa, kecamatan, kabupaten, provinsi, nama_bank, rekening, atas_nama_rekening)
                VALUES (?, ?, 'juri', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $created_username = '';
            $minSeq = 1;
            for ($attempt = 0; $attempt < 20; $attempt++) {
                $candidate = generateNextJuriUsername($pdo, $reg_korwil, $minSeq);
                try {
                    $stmt->execute([
                        $candidate,
                        $pass_hash,
                        $reg_korwil,
                        $reg_nama,
                        $alamat_str,
                        $reg_desa,
                        $reg_kecamatan,
                        $reg_kabupaten,
                        $reg_provinsi,
                        $reg_nama_bank,
                        $reg_rekening,
                        $reg_atas_nama,
                    ]);
                    $created_username = $candidate;
                    break;
                } catch (PDOException $e) {
                    if ($e->getCode() === '23000') {
                        if (preg_match('/(\d+)$/', $candidate, $m)) {
                            $minSeq = (int)$m[1] + 1;
                        } else {
                            $minSeq++;
                        }
                        continue;
                    }
                    $reg_error = 'Terjadi kesalahan saat menyimpan pendaftaran. Silakan coba lagi.';
                    break;
                }
            }

            if ($created_username !== '') {
                $prefill_username = $created_username;
                $pass_info = $used_default_pass ? 'Password default: <strong>123456</strong>' : 'Gunakan password yang Anda daftarkan';
                $reg_success = "Pendaftaran Juri berhasil! Username Anda: <strong>" . htmlspecialchars($created_username) . "</strong> &bull; {$pass_info}.";
            } elseif ($reg_error === '') {
                $reg_error = 'Gagal membuat username otomatis. Silakan coba lagi.';
            }
        }
    } else {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';

        if (empty($username) || empty($password)) {
            $error = 'Username dan password wajib diisi.';
        } else {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                $sessionMmuId = $user['mmu_id'];
                if ($user['role'] === 'mmu') {
                    $resolvedMmuId = resolveMmuIdByUserData($pdo, $user['mmu_id'] ?? 0, $user['username'] ?? '', $user['nama_lengkap'] ?? '');
                    if ($resolvedMmuId > 0) {
                        if ($resolvedMmuId !== (int)($user['mmu_id'] ?? 0)) {
                            $pdo->prepare("UPDATE users SET mmu_id = ? WHERE id = ?")->execute([$resolvedMmuId, (int)$user['id']]);
                        }
                        $sessionMmuId = $resolvedMmuId;
                    }
                }
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['mmu_id'] = $sessionMmuId;
                $_SESSION['korwil'] = $user['korwil'] ?? '';
                $_SESSION['nama_lengkap'] = $user['nama_lengkap'];

                header("Location: " . getFirstAllowedUrlForRole($pdo, $user['role']));
                exit;
            } else {
                $error = 'Username atau password salah.';
            }
        }
    }
}
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

<style>
    body.flex.h-screen.overflow-hidden {
        display: block !important;
        height: auto !important;
        min-height: 100vh !important;
        overflow-x: hidden !important;
        overflow-y: auto !important;
    }

    .login-scene {
        min-height: 100vh;
        width: 100%;
        position: relative;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 2rem 1.25rem;
        background: linear-gradient(135deg, #00385B 0%, #00597D 38%, #00827F 72%, #00A583 100%);
    }

    .login-blob-tr {
        position: absolute;
        width: 520px;
        height: 520px;
        border-radius: 50%;
        top: -160px;
        right: -130px;
        background: radial-gradient(circle, rgba(20, 184, 150, 0.38) 0%, rgba(0, 130, 127, 0.08) 70%, transparent 100%);
        pointer-events: none;
    }

    .login-blob-bl {
        position: absolute;
        width: 480px;
        height: 480px;
        border-radius: 42% 58% 60% 40% / 45% 40% 60% 55%;
        bottom: -170px;
        left: -130px;
        background: radial-gradient(circle, rgba(16, 185, 129, 0.30) 0%, rgba(0, 109, 126, 0.10) 70%, transparent 100%);
        pointer-events: none;
    }

    .login-split-card {
        position: relative;
        z-index: 10;
        width: 100%;
        max-width: 960px;
        display: flex;
        flex-direction: row;
        border-radius: 1rem;
        overflow: hidden;
        box-shadow: 0 30px 70px rgba(0, 16, 30, 0.45), 0 0 0 1px rgba(255, 255, 255, 0.10);
        background: #ffffff;
    }

    .login-card-left {
        flex: 0 0 46%;
        background: linear-gradient(135deg, #004368 0%, #006680 48%, #009B7D 100%);
        color: #ffffff;
        padding: 2.75rem 2.5rem;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        position: relative;
        overflow: hidden;
    }

    .login-card-left::after {
        content: '';
        position: absolute;
        width: 300px;
        height: 300px;
        border-radius: 50%;
        bottom: -110px;
        right: -90px;
        background: rgba(255, 255, 255, 0.06);
        pointer-events: none;
    }

    .login-logo-underline {
        position: relative;
        height: 2px;
        width: 72px;
        background: rgba(255, 255, 255, 0.85);
        margin: 0.75rem 0 1.15rem -2.5rem;
        padding-left: 2.5rem;
        box-sizing: content-box;
    }

    .login-card-right {
        flex: 1;
        background: #ffffff;
        padding: 2rem 2.75rem 2.5rem;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }

    [data-theme="dark"] .login-split-card,
    [data-theme="dark"] .login-card-right {
        background: #ffffff !important;
    }

    [data-theme="dark"] .login-card-right h2,
    [data-theme="dark"] .login-card-right .form-label {
        color: #1a2332 !important;
    }

    [data-theme="dark"] .login-card-right .form-input {
        background: #ffffff !important;
        color: #1a2332 !important;
        border-color: #cbd5e1 !important;
    }

    .login-top-switch {
        display: inline-flex;
        border: 1.5px solid #cbd5e1;
        border-radius: 0.375rem;
        overflow: hidden;
        background: #ffffff;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
    }

    .login-top-switch-btn {
        padding: 0.32rem 0.85rem;
        font-size: 0.7rem;
        font-weight: 700;
        letter-spacing: 0.03em;
        transition: all 0.2s ease;
        border: none;
        cursor: pointer;
    }

    .login-top-switch-btn.active {
        background: linear-gradient(90deg, #004B76 0%, #009B7D 100%);
        color: #ffffff;
    }

    .login-top-switch-btn:not(.active) {
        background: #ffffff;
        color: #005B7F;
    }

    .login-top-switch-btn:not(.active):hover {
        background: #f1f5f9;
    }

    .login-card-right .form-input {
        background: #ffffff;
        border: 1.5px solid #cbd5e1;
        border-radius: 0.375rem;
        padding-top: 0.65rem;
        padding-bottom: 0.65rem;
        font-size: 0.85rem;
    }

    .login-card-right .form-input:focus {
        border-color: #008C99;
        box-shadow: 0 0 0 3px rgba(0, 140, 153, 0.14);
    }

    .login-submit-btn {
        width: 100%;
        padding: 0.75rem 1.25rem;
        font-size: 0.875rem;
        font-weight: 700;
        color: #ffffff;
        border: none;
        border-radius: 0.375rem;
        background: linear-gradient(90deg, #004E7C 0%, #008587 55%, #00A583 100%);
        box-shadow: 0 8px 18px rgba(0, 120, 130, 0.25);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        cursor: pointer;
        transition: transform 0.15s ease, box-shadow 0.2s ease, opacity 0.2s ease;
    }

    .login-submit-btn:hover {
        opacity: 0.95;
        transform: translateY(-1px);
        box-shadow: 0 12px 24px rgba(0, 120, 130, 0.32);
    }

    @media (max-width: 820px) {
        .login-split-card {
            flex-direction: column;
            max-width: 480px;
        }
        .login-card-left {
            flex: none;
            padding: 2rem 1.75rem;
        }
        .login-logo-underline {
            margin-left: -1.75rem;
            padding-left: 1.75rem;
        }
        .login-card-right {
            padding: 1.75rem;
        }
        .login-features-desktop {
            display: none !important;
        }
        .login-footer-left {
            display: none !important;
        }
    }
</style>

<div class="login-scene">
    <div class="login-blob-tr"></div>
    <div class="login-blob-bl"></div>

    <div class="login-split-card">
        <!-- ===== LEFT: BRANDING ===== -->
        <div class="login-card-left">
            <div style="position:relative;z-index:1;">
                <div style="display:flex;align-items:center;gap:0.875rem;margin-bottom:0.5rem;">
                    <div class="sidebar-logo" style="width:2.75rem;height:2.75rem;font-size:1.25rem;background:rgba(255,255,255,0.16);border:1px solid rgba(255,255,255,0.25);">
                        <i class="ph ph-books"></i>
                    </div>
                    <h1 style="font-size:1.75rem;font-weight:900;line-height:1.15;letter-spacing:-0.02em;color:#ffffff !important;">
                        Al-Miftah<span style="color:#7BE495;"> Ibtidaiyah</span>
                    </h1>
                </div>

                <div class="login-logo-underline"></div>

                <p style="font-size:0.84rem;color:rgba(230,255,245,0.88);line-height:1.65;margin-bottom:1.75rem;">
                    Sistem Penilaian Ujian Madrasah Miftahul Ulum Ibtidaiyah Pondok Pesantren Sidogiri — Platform digital untuk penilaian ujian lisan Almiftah dan Baca Kitab dengan rekap hasil ujian secara efisien.
                </p>

                <!-- Features -->
                <div style="display:flex;flex-direction:column;gap:0.85rem;" class="login-features-desktop">
                    <div style="display:flex;align-items:center;gap:0.75rem;">
                        <div style="width:2rem;height:2rem;border-radius:0.5rem;background:rgba(255,255,255,0.12);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                            <i class="ph ph-users-three" style="color:#7BE495;font-size:0.95rem;"></i>
                        </div>
                        <span style="font-size:0.8125rem;color:rgba(235,255,247,0.9);">Manajemen data murid per Madrasah (MMU)</span>
                    </div>
                    <div style="display:flex;align-items:center;gap:0.75rem;">
                        <div style="width:2rem;height:2rem;border-radius:0.5rem;background:rgba(255,255,255,0.12);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                            <i class="ph ph-pencil-simple-line" style="color:#7BE495;font-size:0.95rem;"></i>
                        </div>
                        <span style="font-size:0.8125rem;color:rgba(235,255,247,0.9);">Input &amp; validasi nilai ujian secara real-time</span>
                    </div>
                    <div style="display:flex;align-items:center;gap:0.75rem;">
                        <div style="width:2rem;height:2rem;border-radius:0.5rem;background:rgba(255,255,255,0.12);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                            <i class="ph ph-chart-bar" style="color:#7BE495;font-size:0.95rem;"></i>
                        </div>
                        <span style="font-size:0.8125rem;color:rgba(235,255,247,0.9);">Rekap global &amp; cetak laporan hasil penilaian</span>
                    </div>
                    <div style="display:flex;align-items:center;gap:0.75rem;">
                        <div style="width:2rem;height:2rem;border-radius:0.5rem;background:rgba(255,255,255,0.12);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                            <i class="ph ph-shield-check" style="color:#7BE495;font-size:0.95rem;"></i>
                        </div>
                        <span style="font-size:0.8125rem;color:rgba(235,255,247,0.9);">Multi-role: Admin, Korwil, MMU, dan Juri</span>
                    </div>
                </div>
            </div>


        </div>

        <!-- ===== RIGHT: FORM ===== -->
        <div class="login-card-right">
            <!-- Top-right Segmented Toggle -->
            <div style="display:flex;justify-content:flex-end;margin-bottom:1.5rem;">
                <div class="login-top-switch">
                    <button type="button" class="login-top-switch-btn active">LOGIN</button>
                    <button type="button" onclick="openModalDaftarJuri()" class="login-top-switch-btn">DAFTAR JURI</button>
                </div>
            </div>

            <div style="width:100%;max-width:360px;margin:auto;">
                <h2 style="font-size:1.5rem;font-weight:800;color:#1a2332;margin-bottom:0.3rem;letter-spacing:-0.02em;">Selamat Datang</h2>
                <p style="font-size:0.8125rem;color:#64748b;margin-bottom:1.5rem;">Masuk untuk melanjutkan ke sistem penilaian ujian.</p>

                <?php if ($error): ?>
                <div style="display:flex;align-items:flex-start;gap:0.625rem;padding:0.75rem 1rem;background:rgba(239,68,68,0.06);border:1px solid rgba(239,68,68,0.2);border-radius:0.5rem;margin-bottom:1.25rem;">
                    <i class="ph ph-warning-circle" style="color:#ef4444;font-size:1.125rem;flex-shrink:0;margin-top:0.05rem;"></i>
                    <p style="font-size:0.8125rem;color:#991b1b;font-weight:500;"><?= htmlspecialchars($error) ?></p>
                </div>
                <?php endif; ?>

                <?php if ($reg_success): ?>
                <div style="display:flex;align-items:flex-start;gap:0.625rem;padding:0.75rem 1rem;background:rgba(16,185,129,0.08);border:1px solid rgba(16,185,129,0.25);border-radius:0.5rem;margin-bottom:1.25rem;">
                    <i class="ph ph-check-circle" style="color:#10b981;font-size:1.125rem;flex-shrink:0;margin-top:0.05rem;"></i>
                    <p style="font-size:0.8125rem;color:#065f46;font-weight:500;line-height:1.5;"><?= $reg_success ?></p>
                </div>
                <?php endif; ?>

                <form method="POST" action="">
                    <input type="hidden" name="form_action" value="login">
                    <div style="margin-bottom:1rem;">
                        <label class="form-label" for="username">Username</label>
                        <div style="position:relative;">
                            <div style="position:absolute;top:50%;left:0.875rem;transform:translateY(-50%);color:#94a3b8;pointer-events:none;">
                                <i class="ph ph-user" style="font-size:1rem;"></i>
                            </div>
                            <input type="text" id="username" name="username" class="form-input"
                                   placeholder="Masukkan username Anda"
                                   required autofocus
                                   value="<?= htmlspecialchars($prefill_username) ?>">
                        </div>
                    </div>

                    <div style="margin-bottom:1.25rem;">
                        <label class="form-label" for="password">Password</label>
                        <div style="position:relative;">
                            <div style="position:absolute;top:50%;left:0.875rem;transform:translateY(-50%);color:#94a3b8;pointer-events:none;">
                                <i class="ph ph-lock-key" style="font-size:1rem;"></i>
                            </div>
                            <input type="password" id="password" name="password" class="form-input"
                                   placeholder="Masukkan password Anda"
                                   required>
                        </div>
                    </div>

                    <button type="submit" class="login-submit-btn">
                        <i class="ph ph-sign-in" style="font-size:1.125rem;"></i>
                        Masuk ke Sistem
                    </button>
                </form>

                <div style="margin-top:1rem;padding-top:1rem;border-top:1px solid #e2e8f0;text-align:center;">
                    <p style="font-size:0.75rem;color:#64748b;margin-bottom:0.625rem;">Belum punya akun penguji?</p>
                    <button type="button" onclick="openModalDaftarJuri()"
                            class="w-full py-2.5 px-4 rounded-md border border-[#008C99] text-[#008C99] bg-[#008C99]/5 hover:bg-[#008C99]/10 font-semibold text-sm flex items-center justify-center gap-2 transition-colors cursor-pointer">
                        <i class="ph ph-user-plus" style="font-size:1.1rem;"></i>
                        Daftar Jadi Juri
                    </button>
                </div>
            </div>

            <div style="margin-top:1.75rem;text-align:center;font-size:0.6875rem;color:#94a3b8;">
                &copy; <?= date('Y') ?> Tim IT MMU Ibtidaiyah&mdash; Hak Cipta Dilindungi
            </div>
        </div>
    </div>
</div>

<!-- Modal Pendaftaran Juri -->
<div id="modal-daftar-juri" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 <?= $reg_error !== '' ? '' : 'hidden' ?> flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl my-8">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/70">
            <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2">
                <i class="ph ph-gavel text-teal"></i> Pendaftaran Jadi Juri
            </h3>
            <button type="button" onclick="closeModalDaftarJuri()" class="text-gray-400 hover:text-gray-700">
                <i class="ph ph-x text-xl"></i>
            </button>
        </div>
        <form method="POST" action="" class="p-6 space-y-4">
            <input type="hidden" name="form_action" value="register_juri">

            <?php if ($reg_error !== ''): ?>
            <div class="p-3 rounded-xl bg-red-50 border border-red-200 flex items-start gap-2 text-xs text-red-700 font-medium">
                <i class="ph ph-warning-circle text-red-500 text-base shrink-0"></i>
                <span><?= htmlspecialchars($reg_error) ?></span>
            </div>
            <?php endif; ?>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Lengkap</label>
                <input type="text" name="reg_nama" required value="<?= htmlspecialchars($_POST['reg_nama'] ?? '') ?>"
                       class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-teal/40 focus:border-teal focus:bg-white outline-none"
                       placeholder="Masukkan nama lengkap beserta gelar">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Korwil</label>
                    <select name="reg_korwil" id="reg-korwil" required onchange="fetchNextJuriUsername()"
                            class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-teal/40 focus:border-teal focus:bg-white outline-none">
                        <option value="">-- Pilih Korwil --</option>
                        <?php foreach ($korwils as $kw): ?>
                        <option value="<?= htmlspecialchars($kw) ?>" <?= (($_POST['reg_korwil'] ?? '') === $kw) ? 'selected' : '' ?>><?= htmlspecialchars($kw) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Username (Otomatis)</label>
                    <input type="text" id="reg-username-preview" readonly
                           value=""
                           class="w-full px-3.5 py-2 bg-gray-100 border border-gray-200 rounded-xl text-sm font-mono font-bold text-navy cursor-not-allowed outline-none"
                           placeholder="Pilih korwil dulu...">
                    <p class="text-[11px] text-gray-500 mt-1">Kode korwil + 2 angka urut mulai 01.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Provinsi</label>
                    <select name="reg_provinsi" id="reg-provinsi" required
                            class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-teal/40 focus:border-teal focus:bg-white outline-none">
                        <option value="">-- Pilih Provinsi --</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kabupaten / Kota</label>
                    <select name="reg_kabupaten" id="reg-kabupaten" required disabled
                            class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-teal/40 focus:border-teal focus:bg-white outline-none disabled:bg-gray-100 disabled:text-gray-400">
                        <option value="">-- Pilih Kabupaten/Kota --</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kecamatan</label>
                    <select name="reg_kecamatan" id="reg-kecamatan" required disabled
                            class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-teal/40 focus:border-teal focus:bg-white outline-none disabled:bg-gray-100 disabled:text-gray-400">
                        <option value="">-- Pilih Kecamatan --</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Desa / Kelurahan</label>
                    <select name="reg_desa" id="reg-desa" required disabled
                            class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-teal/40 focus:border-teal focus:bg-white outline-none disabled:bg-gray-100 disabled:text-gray-400">
                        <option value="">-- Pilih Desa/Kelurahan --</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Bank</label>
                    <input type="text" name="reg_nama_bank" list="bank-list" required value="<?= htmlspecialchars($_POST['reg_nama_bank'] ?? '') ?>"
                           class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-teal/40 focus:border-teal focus:bg-white outline-none"
                           placeholder="Contoh: BRI / BCA / Mandiri">
                    <datalist id="bank-list">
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
                    <input type="text" name="reg_rekening" required value="<?= htmlspecialchars($_POST['reg_rekening'] ?? '') ?>"
                           class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-teal/40 focus:border-teal focus:bg-white outline-none font-mono"
                           placeholder="Masukkan nomor rekening">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Atas Nama Rekening</label>
                <input type="text" name="reg_atas_nama" required value="<?= htmlspecialchars($_POST['reg_atas_nama'] ?? '') ?>"
                       class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-teal/40 focus:border-teal focus:bg-white outline-none"
                       placeholder="Nama pemilik rekening sesuai buku tabungan">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Password Login <span class="text-xs font-normal text-gray-400">(opsional)</span></label>
                <input type="password" name="reg_password"
                       class="w-full px-3.5 py-2 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-teal/40 focus:border-teal focus:bg-white outline-none"
                       placeholder="Kosongkan untuk password default: 123456">
            </div>

            <div class="pt-2 flex justify-end gap-3">
                <button type="button" onclick="closeModalDaftarJuri()" class="px-4 py-2 text-sm font-medium border border-gray-200 text-gray-600 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm font-semibold btn-primary rounded-xl shadow-md">Daftar Sekarang</button>
            </div>
        </form>
    </div>
</div>

<script src="<?= BASE_URL ?>/assets/js/wilayah.js"></script>
<script>
const wilayahReg = new WilayahSelector({
    apiUrl: '<?= BASE_URL ?>/wilayah_api.php',
    provId: 'reg-provinsi',
    kabId:  'reg-kabupaten',
    kecId:  'reg-kecamatan',
    desaId: 'reg-desa'
});

function openModalDaftarJuri() {
    document.getElementById('modal-daftar-juri').classList.remove('hidden');
    wilayahReg.loadProvinces();
    fetchNextJuriUsername();
}

function closeModalDaftarJuri() {
    document.getElementById('modal-daftar-juri').classList.add('hidden');
}

function fetchNextJuriUsername() {
    const kw = document.getElementById('reg-korwil').value;
    const preview = document.getElementById('reg-username-preview');
    if (!kw) {
        preview.value = '';
        return;
    }
    preview.value = 'Memuat...';
    fetch('?ajax=next_username&korwil=' + encodeURIComponent(kw))
        .then(r => r.json())
        .then(data => {
            preview.value = data.username || '';
        })
        .catch(() => {
            preview.value = '';
        });
}

document.addEventListener('DOMContentLoaded', function () {
    const sel = document.getElementById('reg-korwil');
    if (sel && sel.value) {
        fetchNextJuriUsername();
    }
    <?php if ($reg_error !== ''): ?>
    wilayahReg.setValues({
        provinsi:  <?= json_encode($_POST['reg_provinsi'] ?? '') ?>,
        kabupaten: <?= json_encode($_POST['reg_kabupaten'] ?? '') ?>,
        kecamatan: <?= json_encode($_POST['reg_kecamatan'] ?? '') ?>,
        desa:      <?= json_encode($_POST['reg_desa'] ?? '') ?>
    });
    <?php endif; ?>
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
