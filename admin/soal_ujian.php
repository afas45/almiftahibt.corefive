<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/soal_ujian_helper.php';

requireRole('admin');
ensureKategoriUjianSchema($pdo);
ensureSoalUjianSchema($pdo);

handleSoalUjianPost($pdo, $_SESSION['user_id'], BASE_URL . '/admin/soal_ujian.php');

require_once __DIR__ . '/../includes/header.php';
renderSoalUjianView($pdo, [
    'can_manage'   => true,
    'can_download' => true,
    'base_url'     => BASE_URL . '/admin/soal_ujian.php',
]);
require_once __DIR__ . '/../includes/footer.php';
