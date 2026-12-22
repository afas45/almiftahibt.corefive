<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/saran_lampiran_view.php';

requireRole('juri');
requireRolePermission($pdo, 'juri.menu_saran');

handleSaranLampiranPost($pdo, $_SESSION['user_id'], false, BASE_URL . '/juri/saran_lampiran.php');

$stmt = $pdo->prepare("
    SELECT sl.*, u.nama_lengkap, u.role
    FROM saran_lampiran sl
    JOIN users u ON sl.user_id = u.id
    WHERE sl.user_id = ?
    ORDER BY sl.tanggal DESC
");
$stmt->execute([$_SESSION['user_id']]);
$items = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
$isAdmin         = false;
$renderSaranView = true;
require __DIR__ . '/../includes/saran_lampiran_view.php';
require_once __DIR__ . '/../includes/footer.php';
