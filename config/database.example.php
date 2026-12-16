<?php
// =========================================================
// TEMPLATE KONFIGURASI DATABASE
// =========================================================
// Salin file ini menjadi config/database.php lalu sesuaikan
// kredensial database lokal (XAMPP) atau hosting (cPanel/Plesk).
// =========================================================

$host    = 'localhost';
$db      = 'nama_database';
$user    = 'username_db';
$pass    = 'password_db';
$charset = 'utf8mb4';


$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

// =========================================================
// BASE_URL — Deteksi otomatis lokal vs hosting
// =========================================================
// Jika aplikasi diletakkan di subfolder (misal: domain.com/ujianalmiftah)
// maka BASE_URL = '/ujianalmiftah'
// Jika di root domain (misal: domain.com) maka BASE_URL = ''
// =========================================================
if (!defined('BASE_URL')) {
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
    // Cek apakah berjalan di subfolder /almiftahibt.corefive
    if (strpos($_SERVER['REQUEST_URI'] ?? '', '/almiftahibt.corefive') === 0) {
        define('BASE_URL', '/almiftahibt.corefive');
    } else {
        define('BASE_URL', '');
    }
}

// =========================================================
// Koneksi PDO
// =========================================================
try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    // Tampilkan halaman error yang ramah, jangan expose detail error ke publik
    $isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1']);
    http_response_code(503);
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Koneksi Gagal — AlmiftahIBT</title>
        <style>
            body { font-family: sans-serif; display: flex; align-items: center; justify-content: center;
                   min-height: 100vh; margin: 0; background: #f1f5f9; }
            .box { background: white; padding: 2rem 2.5rem; border-radius: 0.75rem;
                   box-shadow: 0 4px 24px rgba(0,0,0,.08); max-width: 480px; text-align: center; }
            h2  { color: #dc2626; margin-bottom: .5rem; }
            p   { color: #475569; font-size: .9rem; line-height: 1.6; }
            pre { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: .5rem;
                  padding: .75rem; font-size: .75rem; text-align: left; overflow: auto; }
        </style>
    </head>
    <body>
        <div class="box">
            <h2>&#9888; Koneksi Database Gagal</h2>
            <p>Sistem tidak dapat terhubung ke database. Hubungi Administrator.</p>
            <?php if ($isLocal): ?>
            <pre><?= htmlspecialchars($e->getMessage()) ?></pre>
            <p style="font-size:.75rem;color:#94a3b8;">
                Pesan error di atas hanya tampil di <strong>localhost</strong>.
            </p>
            <?php endif; ?>
        </div>
    </body>
    </html>
    <?php
    exit;
}
?>
