<?php
require_once __DIR__ . '/../config/database.php';

/**
 * Pastikan tabel wilayah ada dan terisi data dari assets/data/wilayah/*.csv.
 * Mengembalikan true jika query MySQL siap digunakan, false jika perlu fallback CSV.
 */
function ensureWilayahTables(PDO $pdo) {
    static $ready = null;
    if ($ready !== null) return $ready;

    try {
        $hasProv = $pdo->query("SHOW TABLES LIKE 'provinces'")->fetchColumn();
        $hasVil  = $pdo->query("SHOW TABLES LIKE 'villages'")->fetchColumn();
        if ($hasProv && $hasVil && (int)$pdo->query("SELECT COUNT(*) FROM provinces")->fetchColumn() > 0 && (int)$pdo->query("SELECT COUNT(*) FROM villages")->fetchColumn() > 0) {
            $ready = true;
            return true;
        }

        $dataDir = __DIR__ . '/../assets/data/wilayah';
        if (!is_file("$dataDir/provinces.csv")) {
            $ready = false;
            return false;
        }

        @set_time_limit(120);
        $pdo->exec("CREATE TABLE IF NOT EXISTS provinces (
            id CHAR(2) NOT NULL PRIMARY KEY,
            name VARCHAR(255) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS regencies (
            id CHAR(4) NOT NULL PRIMARY KEY,
            province_id CHAR(2) NOT NULL,
            name VARCHAR(255) NOT NULL,
            KEY idx_regencies_province (province_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS districts (
            id CHAR(7) NOT NULL PRIMARY KEY,
            regency_id CHAR(4) NOT NULL,
            name VARCHAR(255) NOT NULL,
            KEY idx_districts_regency (regency_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS villages (
            id CHAR(10) NOT NULL PRIMARY KEY,
            district_id CHAR(7) NOT NULL,
            name VARCHAR(255) NOT NULL,
            KEY idx_villages_district (district_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $seedTable = function (string $csvFile, string $table, array $cols) use ($pdo, $dataDir) {
            if ((int)$pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn() > 0) {
                return;
            }
            $fh = fopen("$dataDir/$csvFile", 'r');
            if (!$fh) return;
            $colCount = count($cols);
            $colList = implode(',', $cols);
            $rowTpl = '(' . implode(',', array_fill(0, $colCount, '?')) . ')';
            $batchSize = 1000;
            $batch = [];
            $count = 0;

            $pdo->beginTransaction();
            while (($row = fgetcsv($fh)) !== false) {
                if (count($row) < $colCount) continue;
                for ($i = 0; $i < $colCount; $i++) {
                    $batch[] = trim($row[$i]);
                }
                $count++;
                if ($count % $batchSize === 0) {
                    $sql = "INSERT IGNORE INTO `$table` ($colList) VALUES " . implode(',', array_fill(0, $batchSize, $rowTpl));
                    $pdo->prepare($sql)->execute($batch);
                    $batch = [];
                }
            }
            if (!empty($batch)) {
                $rem = (int)(count($batch) / $colCount);
                $sql = "INSERT IGNORE INTO `$table` ($colList) VALUES " . implode(',', array_fill(0, $rem, $rowTpl));
                $pdo->prepare($sql)->execute($batch);
            }
            $pdo->commit();
            fclose($fh);
        };

        $seedTable('provinces.csv', 'provinces', ['id', 'name']);
        $seedTable('regencies.csv', 'regencies', ['id', 'province_id', 'name']);
        $seedTable('districts.csv', 'districts', ['id', 'regency_id', 'name']);
        $seedTable('villages.csv', 'villages', ['id', 'district_id', 'name']);

        $ready = true;
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $ready = false;
        return false;
    }
}

function readWilayahFromCsv($csvFile, $parentId = null) {
    $path = __DIR__ . '/../assets/data/wilayah/' . $csvFile;
    if (!is_file($path)) return [];
    $fh = fopen($path, 'r');
    if (!$fh) return [];
    $rows = [];
    while (($row = fgetcsv($fh)) !== false) {
        if ($parentId === null) {
            if (count($row) >= 2) {
                $rows[] = ['id' => trim($row[0]), 'name' => trim($row[1])];
            }
        } else {
            if (count($row) >= 3 && trim($row[1]) === $parentId) {
                $rows[] = ['id' => trim($row[0]), 'name' => trim($row[2])];
            }
        }
    }
    fclose($fh);
    usort($rows, function ($a, $b) {
        return strcmp($a['name'], $b['name']);
    });
    return $rows;
}
