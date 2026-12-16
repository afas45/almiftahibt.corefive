<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/saran_lampiran_view.php';

requireRole('admin');

handleSaranLampiranPost($pdo, $_SESSION['user_id'], true, BASE_URL . '/admin/saran_lampiran.php');

$items = $pdo->query("
    SELECT sl.*, u.nama_lengkap, u.role
    FROM saran_lampiran sl
    JOIN users u ON sl.user_id = u.id
    ORDER BY sl.tanggal DESC
")->fetchAll();

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=saran_lampiran_' . date('Ymd') . '.csv');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($output, ['Tanggal', 'Pelapor', 'Role', 'Temuan', 'Usulan', 'Nama Lampiran', 'Tipe File']);
    foreach ($items as $row) {
        fputcsv($output, [
            $row['tanggal'],
            $row['nama_lengkap'],
            strtoupper($row['role'] ?? ''),
            $row['temuan'] ?? '',
            $row['usulan'] ?? '',
            $row['nama_file'] ?? '',
            $row['file_type'] ?? '',
        ]);
    }
    fclose($output);
    exit;
}

require_once __DIR__ . '/../includes/header.php';
$isAdmin         = true;
$renderSaranView = true;
require __DIR__ . '/../includes/saran_lampiran_view.php';
require_once __DIR__ . '/../includes/footer.php';
