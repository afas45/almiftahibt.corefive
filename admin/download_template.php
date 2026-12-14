<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');

if (!isset($_GET['type'])) {
    exit;
}

$type = $_GET['type'];
$filename = 'template_' . $type . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=' . $filename);

$output = fopen('php://output', 'w');
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM for UTF-8

if ($type == 'murid') {
    fputcsv($output, ['Asal MMU', 'NIS', 'Nama Murid', 'Jenis Kelamin (L/P)', 'Kelas']);
    fputcsv($output, ['MMU Al-Miftah', '12345678', 'Ahmad Dani', 'L', '6']);
} elseif ($type == 'mmu') {
    fputcsv($output, ['Nama MMU', 'Ranting', 'Korwil']);
    fputcsv($output, ['MMU Al-Miftah', 'Ranting A', 'Korwil 1']);
} elseif ($type == 'juri') {
    fputcsv($output, ['Username', 'Nama Lengkap', 'Alamat']);
    fputcsv($output, ['juri_ahmad', 'Ahmad Juri', 'Jl. Pendidikan No. 1']);
} elseif ($type == 'kebutuhan_juri') {
    fputcsv($output, ['Nama MMU', 'Kuota Juri', 'Username Juri Ditugaskan (pisahkan dengan koma)']);
    fputcsv($output, ['MMU Al-Miftah', '2', 'juri_ahmad, juri_budi']);
}

fclose($output);
exit;
