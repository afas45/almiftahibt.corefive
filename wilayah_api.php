<?php
require_once __DIR__ . '/includes/wilayah_api.php';

header('Content-Type: application/json; charset=utf-8');

$type = $_GET['type'] ?? '';
$useDb = ensureWilayahTables($pdo);
$result = [];

if ($type === 'provinces') {
    if ($useDb) {
        $result = $pdo->query("SELECT id, name FROM provinces ORDER BY name ASC")->fetchAll();
    } else {
        $result = readWilayahFromCsv('provinces.csv');
    }
} elseif ($type === 'regencies') {
    $provinceId = trim($_GET['province_id'] ?? '');
    if ($provinceId !== '') {
        if ($useDb) {
            $stmt = $pdo->prepare("SELECT id, name FROM regencies WHERE province_id = ? ORDER BY name ASC");
            $stmt->execute([$provinceId]);
            $result = $stmt->fetchAll();
        } else {
            $result = readWilayahFromCsv('regencies.csv', $provinceId);
        }
    }
} elseif ($type === 'districts') {
    $regencyId = trim($_GET['regency_id'] ?? '');
    if ($regencyId !== '') {
        if ($useDb) {
            $stmt = $pdo->prepare("SELECT id, name FROM districts WHERE regency_id = ? ORDER BY name ASC");
            $stmt->execute([$regencyId]);
            $result = $stmt->fetchAll();
        } else {
            $result = readWilayahFromCsv('districts.csv', $regencyId);
        }
    }
} elseif ($type === 'villages') {
    $districtId = trim($_GET['district_id'] ?? '');
    if ($districtId !== '') {
        if ($useDb) {
            $stmt = $pdo->prepare("SELECT id, name FROM villages WHERE district_id = ? ORDER BY name ASC");
            $stmt->execute([$districtId]);
            $result = $stmt->fetchAll();
        } else {
            $result = readWilayahFromCsv('villages.csv', $districtId);
        }
    }
}

echo json_encode($result);
exit;
