<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/soal_ujian_helper.php';

requireRole('juri');
requireRolePermission($pdo, 'juri.menu_soal_ujian');
ensureKategoriUjianSchema($pdo);
ensureSoalUjianSchema($pdo);

$canDownload = hasRolePermission($pdo, 'juri.soal_download');

require_once __DIR__ . '/../includes/header.php';
renderSoalUjianView($pdo, [
    'can_manage'   => false,
    'can_download' => $canDownload,
    'base_url'     => BASE_URL . '/juri/soal_ujian.php',
]);
require_once __DIR__ . '/../includes/footer.php';
