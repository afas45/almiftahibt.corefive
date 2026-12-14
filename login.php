<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    header("Location: " . BASE_URL . "/{$_SESSION['role']}/dashboard.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Username dan password wajib diisi.';
    } else {
        ensureKorwilSchema($pdo);
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['mmu_id'] = $user['mmu_id'];
            $_SESSION['korwil'] = $user['korwil'] ?? '';
            $_SESSION['nama_lengkap'] = $user['nama_lengkap'];

            header("Location: " . BASE_URL . "/{$user['role']}/dashboard.php");
            exit;
        } else {
            $error = 'Username atau password salah.';
        }
    }
}
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

<div class="login-wrapper">
    
    <!-- ===== LEFT: BRANDING ===== -->
    <div class="login-brand">
        <div style="position:relative;z-index:1;max-width:440px;" class="login-brand-inner">
            
            <div class="login-logo-kop" style="display:flex; flex-direction:column; align-items:flex-start;">
                <!-- Logo -->
                <div class="sidebar-logo login-logo-icon" style="width:3.25rem;height:3.25rem;font-size:1.375rem;margin-bottom:2rem;">
                    <i class="ph ph-books"></i>
                </div>

                <h1 style="font-size:2.5rem;font-weight:900;line-height:1.1;margin-bottom:1rem;letter-spacing:-0.03em;">
                    Al-Miftah<span style="color:#00CC99;">Ibtidaiyah</span>
                </h1>
                <p style="font-size:0.95rem;color:rgba(207,244,210,0.75);line-height:1.75;margin-bottom:2.5rem;" class="brand-desc">
                    Sistem   Penilaian Ujian Madrasah Miftahul Ulum Ibtidaiyah — Platform digital untuk penilaian ujian lisan Almiftah dan Baca Kitab dengan rekap hasil ujian secara efisien.
                </p>
            </div>

            <!-- Features -->
            <div style="display:flex;flex-direction:column;gap:1rem;" class="login-features">
                <div style="display:flex;align-items:center;gap:0.875rem;">
                    <div style="width:2.25rem;height:2.25rem;border-radius:0.5rem;background:rgba(123,228,149,0.15);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <i class="ph ph-users-three" style="color:#00CC99;font-size:1rem;"></i>
                    </div>
                    <span style="font-size:0.875rem;color:rgba(207,244,210,0.85);">Manajemen data murid per Madrasah (MMU)</span>
                </div>
                <div style="display:flex;align-items:center;gap:0.875rem;">
                    <div style="width:2.25rem;height:2.25rem;border-radius:0.5rem;background:rgba(123,228,149,0.15);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <i class="ph ph-pencil-simple-line" style="color:#00CC99;font-size:1rem;"></i>
                    </div>
                    <span style="font-size:0.875rem;color:rgba(207,244,210,0.85);">Input & validasi nilai ujian secara real-time</span>
                </div>
                <div style="display:flex;align-items:center;gap:0.875rem;">
                    <div style="width:2.25rem;height:2.25rem;border-radius:0.5rem;background:rgba(123,228,149,0.15);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <i class="ph ph-chart-bar" style="color:#00CC99;font-size:1rem;"></i>
                    </div>
                    <span style="font-size:0.875rem;color:rgba(207,244,210,0.85);">Rekap global & cetak laporan hasil penilaian</span>
                </div>
                <div style="display:flex;align-items:center;gap:0.875rem;">
                    <div style="width:2.25rem;height:2.25rem;border-radius:0.5rem;background:rgba(123,228,149,0.15);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <i class="ph ph-shield-check" style="color:#00CC99;font-size:1rem;"></i>
                    </div>
                    <span style="font-size:0.875rem;color:rgba(207,244,210,0.85);">Multi-role: Admin, Korwil, MMU, dan Juri</span>
                </div>
            </div>

            <div style="margin-top:3rem;padding-top:1.5rem;border-top:1px solid rgba(255,255,255,0.1);font-size:0.75rem;color:rgba(255,255,255,0.3);" class="login-footer">
                &copy; <?= date('Y') ?> UBK-IBTIDAIYAH &mdash; Hak Cipta Dilindungi
            </div>
        </div>

        <!-- Decorative -->
        <div style="position:absolute;bottom:2rem;right:2.5rem;z-index:0;opacity:0.04;">
            <i class="ph ph-graduation-cap" style="font-size:12rem;color:white;"></i>
        </div>
    </div>

    <!-- ===== RIGHT: FORM ===== -->
    <div class="login-form-side">
        <div class="login-form-box" style="width:100%;max-width:360px;margin:0 auto;">

            <!-- Mobile Logo -->
            <div class="mobile-logo-hide md:hidden flex items-center gap-3 mb-8">
                <div class="sidebar-logo" style="width:2.5rem;height:2.5rem;font-size:1.1rem;flex-shrink:0;">
                    <i class="ph ph-books"></i>
                </div>
                <div>
                    <div style="font-size:1.125rem;font-weight:800;color:#004C63;letter-spacing:-0.02em;">Al-Miftah Ibtidaiyah</div>
                    <div style="font-size:0.7rem;color:#8896a6;line-height:1.4;">Sistem Penilaian Ujian Madrasah Miftahul Ulum Ibtidaiyah — Platform digital untuk penilaian ujian lisan Almiftah dan Baca Kitab dengan rekap hasil ujian secara efisien.</div>
                </div>
            </div>

            <h2 style="font-size:1.5rem;font-weight:800;color:#1a2332;margin-bottom:0.375rem;letter-spacing:-0.02em;">Selamat Datang</h2>
            <p style="font-size:0.8125rem;color:#8896a6;margin-bottom:2rem;">Masuk untuk melanjutkan ke sistem penilaian ujian.</p>

            <?php if ($error): ?>
            <div style="display:flex;align-items:flex-start;gap:0.625rem;padding:0.75rem 1rem;background:rgba(239,68,68,0.05);border:1px solid rgba(239,68,68,0.15);border-radius:0.5rem;margin-bottom:1.5rem;">
                <i class="ph ph-warning-circle" style="color:#ef4444;font-size:1.125rem;flex-shrink:0;margin-top:0.05rem;"></i>
                <p style="font-size:0.8125rem;color:#991b1b;font-weight:500;"><?= htmlspecialchars($error) ?></p>
            </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div style="margin-bottom:1.125rem;">
                    <label class="form-label" for="username">Username</label>
                    <div style="position:relative;">
                        <div style="position:absolute;top:50%;left:0.875rem;transform:translateY(-50%);color:#b0bec5;pointer-events:none;">
                            <i class="ph ph-user" style="font-size:1rem;"></i>
                        </div>
                        <input type="text" id="username" name="username" class="form-input"
                               placeholder="Masukkan username Anda"
                               required autofocus
                               value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                    </div>
                </div>

                <div style="margin-bottom:1.125rem;">
                    <label class="form-label" for="password">Password</label>
                    <div style="position:relative;">
                        <div style="position:absolute;top:50%;left:0.875rem;transform:translateY(-50%);color:#b0bec5;pointer-events:none;">
                            <i class="ph ph-lock-key" style="font-size:1rem;"></i>
                        </div>
                        <input type="password" id="password" name="password" class="form-input"
                               placeholder="Masukkan password Anda"
                               required>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" style="width:100%;padding:0.75rem;font-size:0.875rem;border-radius:0.625rem;">
                    <i class="ph ph-sign-in" style="font-size:1.125rem;"></i>
                    Masuk ke Sistem
                </button>
            </form>

            <div style="margin-top:2rem;text-align:center;font-size:0.6875rem;color:#b0bec5;">
                &copy; <?= date('Y') ?> MMU &mdash; Hak Cipta Dilindungi
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
