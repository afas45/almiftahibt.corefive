<?php
session_start();
require_once __DIR__ . '/role_permissions.php';

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: " . BASE_URL . "/login.php");
        exit;
    }
}

function ensureKorwilSchema(PDO $pdo) {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    try {
        $colRole = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
        if ($colRole && strpos($colRole['Type'], "'korwil'") === false) {
            $pdo->exec("ALTER TABLE users MODIFY COLUMN role ENUM('admin','mmu','juri','korwil') NOT NULL");
        }
        $existingCols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
        $needed = [
            'korwil'             => "ALTER TABLE users ADD COLUMN korwil VARCHAR(100) NULL AFTER mmu_id",
            'desa'               => "ALTER TABLE users ADD COLUMN desa VARCHAR(100) NULL AFTER alamat",
            'kecamatan'          => "ALTER TABLE users ADD COLUMN kecamatan VARCHAR(100) NULL AFTER desa",
            'kabupaten'          => "ALTER TABLE users ADD COLUMN kabupaten VARCHAR(100) NULL AFTER kecamatan",
            'provinsi'           => "ALTER TABLE users ADD COLUMN provinsi VARCHAR(100) NULL AFTER kabupaten",
            'rekening'           => "ALTER TABLE users ADD COLUMN rekening VARCHAR(100) NULL AFTER provinsi",
            'nama_bank'          => "ALTER TABLE users ADD COLUMN nama_bank VARCHAR(100) NULL AFTER rekening",
            'atas_nama_rekening' => "ALTER TABLE users ADD COLUMN atas_nama_rekening VARCHAR(150) NULL AFTER nama_bank",
        ];
        foreach ($needed as $col => $sql) {
            if (!in_array($col, $existingCols, true)) {
                $pdo->exec($sql);
            }
        }
    } catch (PDOException $e) {
        // Ignore if database user lacks ALTER privilege; schema must be migrated manually.
    }
}

function ensurePenugasanJuriSchema(PDO $pdo) {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    try {
        $existingCols = $pdo->query("SHOW COLUMNS FROM mmu")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('tanggal_hijriyah', $existingCols, true)) {
            $pdo->exec("ALTER TABLE mmu ADD COLUMN tanggal_hijriyah TEXT NULL AFTER kuota_juri");
        }
        if (!in_array('jam_ujian', $existingCols, true)) {
            $pdo->exec("ALTER TABLE mmu ADD COLUMN jam_ujian VARCHAR(255) NULL AFTER tanggal_hijriyah");
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS mmu_jadwal_ujian (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            mmu_id INT(11) NOT NULL,
            hari_ke INT(11) NOT NULL DEFAULT 1,
            tanggal_hijriyah VARCHAR(100) NOT NULL,
            jam_ujian VARCHAR(50) NULL,
            KEY idx_mmu_jadwal (mmu_id),
            CONSTRAINT fk_mmu_jadwal_mmu FOREIGN KEY (mmu_id) REFERENCES mmu (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {
        // Ignore if database user lacks ALTER/CREATE privilege.
    }
}

function getMmuSchedulesMap(PDO $pdo, array $mmuIds) {
    $map = [];
    if (empty($mmuIds)) return $map;
    $placeholders = implode(',', array_fill(0, count($mmuIds), '?'));
    $stmt = $pdo->prepare("SELECT id, mmu_id, hari_ke, tanggal_hijriyah, jam_ujian FROM mmu_jadwal_ujian WHERE mmu_id IN ($placeholders) ORDER BY hari_ke ASC, id ASC");
    $stmt->execute(array_values($mmuIds));
    foreach ($stmt->fetchAll() as $row) {
        $map[(int)$row['mmu_id']][] = [
            'hari_ke'          => (int)$row['hari_ke'],
            'tanggal_hijriyah' => $row['tanggal_hijriyah'],
            'jam_ujian'        => $row['jam_ujian'] ?? '',
        ];
    }
    return $map;
}

function saveMmuSchedules(PDO $pdo, $mmuId, array $days, array $months, array $years, array $jams) {
    $mmuId = (int)$mmuId;
    $pdo->prepare("DELETE FROM mmu_jadwal_ujian WHERE mmu_id = ?")->execute([$mmuId]);

    $rows = [];
    $maxLen = max(count($days), count($months), count($years), count($jams));
    $hariKe = 1;
    $ins = $pdo->prepare("INSERT INTO mmu_jadwal_ujian (mmu_id, hari_ke, tanggal_hijriyah, jam_ujian) VALUES (?, ?, ?, ?)");

    for ($i = 0; $i < $maxLen; $i++) {
        $d = trim((string)($days[$i] ?? ''));
        $m = trim((string)($months[$i] ?? ''));
        $y = trim((string)($years[$i] ?? ''));
        $j = trim((string)($jams[$i] ?? ''));

        // Skip rows where day and month are both empty
        if ($d === '' && $m === '') {
            continue;
        }
        $tgl = buildTanggalHijriyah($d, $m, $y);
        if ($tgl === '') {
            continue;
        }
        $ins->execute([$mmuId, $hariKe, $tgl, $j !== '' ? $j : null]);
        $rows[] = ['hari_ke' => $hariKe, 'tanggal_hijriyah' => $tgl, 'jam_ujian' => $j];
        $hariKe++;
    }

    // Sync ringkasan ke tabel mmu agar pencarian & export tetap kompatibel
    if (!empty($rows)) {
        $tglList = array_column($rows, 'tanggal_hijriyah');
        $jamList = array_values(array_unique(array_filter(array_column($rows, 'jam_ujian'))));
        $tglSummary = implode(', ', $tglList);
        $jamSummary = !empty($jamList) ? implode(', ', $jamList) : null;
    } else {
        $tglSummary = null;
        $jamSummary = null;
    }
    $pdo->prepare("UPDATE mmu SET tanggal_hijriyah = ?, jam_ujian = ? WHERE id = ?")->execute([$tglSummary, $jamSummary, $mmuId]);
}

function ensureKategoriUjianSchema(PDO $pdo) {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    try {
        $stmt = $pdo->prepare("SELECT id FROM kategori_ujian WHERE LOWER(TRIM(nama_model)) = LOWER(?)");
        $stmt->execute(['Al-Miftah 3 Fasal']);
        if (!$stmt->fetchColumn()) {
            $ins = $pdo->prepare("INSERT INTO kategori_ujian (nama_model, deskripsi) VALUES (?, ?)");
            $ins->execute(['Al-Miftah 3 Fasal', 'Ujian Al-Miftah 3 Fasal Kelas 4 (Baca Lafadz, Kedudukan, Pertanyaan)']);
        }
    } catch (PDOException $e) {
        // Ignore if database user lacks INSERT privilege.
    }
}

function getTingkatKelas($kelas) {
    $k = strtoupper(trim((string)$kelas));
    if ($k === '') return null;
    if (preg_match('/(?:^|[^0-9])4(?:[^0-9]|$)/', $k) || preg_match('/\bIV\b/', $k)) {
        return 4;
    }
    if (preg_match('/(?:^|[^0-9])5(?:[^0-9]|$)/', $k) || (preg_match('/\bV\b/', $k) && !preg_match('/\b(IV|VI)\b/', $k))) {
        return 5;
    }
    if (preg_match('/(?:^|[^0-9])6(?:[^0-9]|$)/', $k) || preg_match('/\bVI\b/', $k)) {
        return 6;
    }
    return null;
}

function getAllowedKategoriNamesForKelas($kelas) {
    $tingkat = getTingkatKelas($kelas);
    if ($tingkat === 4) {
        return ['Al-Miftah 4', 'Al-Miftah 3 Fasal', 'Baca Kitab 4'];
    }
    if ($tingkat === 5) {
        return ['Baca Kitab 5'];
    }
    if ($tingkat === 6) {
        return ['Baca Kitab 6'];
    }
    return [];
}

function isKategoriAllowedForKelas($kelas, $namaModel) {
    $allowed = getAllowedKategoriNamesForKelas($kelas);
    if (empty($allowed)) {
        return false;
    }
    $target = strtolower(trim((string)$namaModel));
    foreach ($allowed as $name) {
        if (strtolower(trim($name)) === $target) {
            return true;
        }
    }
    return false;
}

function isAlMiftah3Fasal($modelName) {
    return stripos(trim((string)$modelName), '3 Fasal') !== false;
}

function isAlMiftah10Soal($modelName) {
    return !isAlMiftah3Fasal($modelName) && stripos(trim((string)$modelName), 'Al-Miftah') !== false;
}

function hitungNilaiAlMiftah3Fasal($salahLafadz, $salahKedudukan, $salahPertanyaan) {
    $lafadz     = max(0, (float)$salahLafadz);
    $kedudukan  = max(0, (float)$salahKedudukan);
    $pertanyaan = max(0, (float)$salahPertanyaan);

    $totalKesalahanPertanyaan = $pertanyaan + $kedudukan;
    $nilaiLafadz              = 50 - ($lafadz * 2);
    $nilaiPertanyaan          = 50 - ($totalKesalahanPertanyaan * 2);
    $totalNilai               = $nilaiLafadz + $nilaiPertanyaan;
    if ($totalNilai < 0) {
        $totalNilai = 0;
    }

    return [
        'total_kesalahan_pertanyaan' => $totalKesalahanPertanyaan,
        'nilai_lafadz'               => $nilaiLafadz,
        'nilai_pertanyaan'           => $nilaiPertanyaan,
        'nilai_akhir'                => $totalNilai,
    ];
}

function ensurePenilaianSchema(PDO $pdo) {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    try {
        $existingCols = $pdo->query("SHOW COLUMNS FROM penilaian")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('kehadiran', $existingCols, true)) {
            $pdo->exec("ALTER TABLE penilaian ADD COLUMN kehadiran ENUM('H','A','I','S') NOT NULL DEFAULT 'H' AFTER nilai_akhir");
        }
    } catch (PDOException $e) {
        // Ignore if database user lacks ALTER privilege.
    }
}

function renderKehadiranChecklistInput($selected = 'H') {
    $selected = in_array($selected, ['H', 'A', 'I', 'S'], true) ? $selected : 'H';
    $options = [
        'H' => ['label' => 'Hadir', 'active' => 'peer-checked:bg-emerald-50 peer-checked:border-emerald-500 peer-checked:text-emerald-700 peer-checked:shadow-sm'],
        'A' => ['label' => 'Alpa',  'active' => 'peer-checked:bg-red-50 peer-checked:border-red-500 peer-checked:text-red-700 peer-checked:shadow-sm'],
        'I' => ['label' => 'Izin',  'active' => 'peer-checked:bg-blue-50 peer-checked:border-blue-500 peer-checked:text-blue-700 peer-checked:shadow-sm'],
        'S' => ['label' => 'Sakit', 'active' => 'peer-checked:bg-amber-50 peer-checked:border-amber-500 peer-checked:text-amber-700 peer-checked:shadow-sm'],
    ];
    ob_start();
    echo '<div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">';
    foreach ($options as $code => $opt) {
        $checked = ($selected === $code) ? 'checked' : '';
        echo '<label class="cursor-pointer select-none">';
        echo '<input type="radio" name="kehadiran" value="' . $code . '" ' . $checked . ' class="peer sr-only">';
        echo '<div class="flex items-center gap-2 px-3 py-2.5 rounded-xl border border-gray-200 bg-gray-50/70 text-gray-500 hover:bg-gray-100/80 transition-all ' . $opt['active'] . ' peer-checked:[&_.chk-box]:border-current peer-checked:[&_.chk-icon]:opacity-100">';
        echo '<span class="chk-box w-4 h-4 rounded border border-gray-300 bg-white flex items-center justify-center text-[10px] font-bold shrink-0">';
        echo '<i class="ph-bold ph-check chk-icon opacity-0 transition-opacity"></i>';
        echo '</span>';
        echo '<span class="text-sm font-semibold">' . $code . ' <span class="font-normal text-xs opacity-80">(' . $opt['label'] . ')</span></span>';
        echo '</div>';
        echo '</label>';
    }
    echo '</div>';
    return ob_get_clean();
}

function renderPrintableKehadiranBoxes() {
    $items = ['H', 'A', 'I', 'S'];
    $html = '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;font-size:8px;white-space:nowrap;">';
    foreach ($items as $ch) {
        $html .= '<span style="display:inline-flex;align-items:center;gap:1.5px;"><span style="display:inline-block;width:7px;height:7px;border:1px solid #000;vertical-align:middle;"></span>' . $ch . '</span>';
    }
    $html .= '</span>';
    return $html;
}

function getHijriMonths() {
    return [
        'Muharram',
        'Shafar',
        'Rabiul Awal',
        'Rabiul Akhir',
        'Jumadil Awal',
        'Jumadil Akhir',
        'Rajab',
        "Sya'ban",
        'Ramadhan',
        'Syawal',
        "Dzulqa'dah",
        'Dzulhijjah',
    ];
}

function buildTanggalHijriyah($tgl, $bulan, $tahun) {
    $t = trim((string)$tgl);
    $b = trim((string)$bulan);
    $y = trim((string)$tahun);
    if ($t === '' && $b === '' && $y === '') return '';
    $parts = [];
    if ($t !== '') $parts[] = (string)((int)$t);
    if ($b !== '') $parts[] = $b;
    if ($y !== '') {
        $parts[] = preg_match('/H$/i', $y) ? $y : $y . ' H';
    }
    return implode(' ', $parts);
}

/**
 * Ambil daftar tanggal pelaksanaan ujian Hijriyah unik dari jadwal Penugasan Juri, terurut kronologis.
 */
function getAvailableExamDates(PDO $pdo, $mmuId = null) {
    ensurePenugasanJuriSchema($pdo);
    $datesMap = [];

    if ($mmuId !== null && (int)$mmuId > 0) {
        $st = $pdo->prepare("SELECT DISTINCT tanggal_hijriyah FROM mmu_jadwal_ujian WHERE mmu_id = ? AND tanggal_hijriyah IS NOT NULL AND tanggal_hijriyah != ''");
        $st->execute([(int)$mmuId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $d) {
            $d = trim((string)$d);
            if ($d !== '') $datesMap[$d] = true;
        }
        $st2 = $pdo->prepare("SELECT tanggal_hijriyah FROM mmu WHERE id = ? AND tanggal_hijriyah IS NOT NULL AND tanggal_hijriyah != ''");
        $st2->execute([(int)$mmuId]);
        $rawList = $st2->fetchAll(PDO::FETCH_COLUMN);
    } else {
        $st = $pdo->query("SELECT DISTINCT tanggal_hijriyah FROM mmu_jadwal_ujian WHERE tanggal_hijriyah IS NOT NULL AND tanggal_hijriyah != ''");
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $d) {
            $d = trim((string)$d);
            if ($d !== '') $datesMap[$d] = true;
        }
        $rawList = $pdo->query("SELECT DISTINCT tanggal_hijriyah FROM mmu WHERE tanggal_hijriyah IS NOT NULL AND tanggal_hijriyah != ''")->fetchAll(PDO::FETCH_COLUMN);
    }

    foreach ($rawList as $raw) {
        foreach (preg_split('/[,;|]/', (string)$raw) as $part) {
            $p = trim($part);
            if ($p !== '') $datesMap[$p] = true;
        }
    }

    $dates = array_keys($datesMap);
    $months = getHijriMonths();
    $parseSortKey = function ($str) use ($months) {
        $day = 99;
        if (preg_match('/^(\d{1,2})\b/', $str, $m)) {
            $day = (int)$m[1];
        }
        $year = 9999;
        if (preg_match('/(\d{4})\s*H?$/i', $str, $m)) {
            $year = (int)$m[1];
        }
        $monthIdx = 99;
        foreach ($months as $idx => $mName) {
            if (stripos($str, $mName) !== false) {
                $monthIdx = $idx + 1;
                break;
            }
        }
        return sprintf('%04d-%02d-%02d-%s', $year, $monthIdx, $day, strtolower($str));
    };

    usort($dates, function ($a, $b) use ($parseSortKey) {
        return strcmp($parseSortKey($a), $parseSortKey($b));
    });

    return $dates;
}

/**
 * Bangun klausa SQL & parameter filter tanggal pelaksanaan ujian untuk tabel `mmu`.
 */
function buildExamDateFilterClause($tanggalFilter, $mmuAlias = 'mmu') {
    $tgl = trim((string)$tanggalFilter);
    if ($tgl === '') {
        return ['sql' => '', 'params' => []];
    }
    $sql = " AND (
        EXISTS (SELECT 1 FROM mmu_jadwal_ujian mj WHERE mj.mmu_id = {$mmuAlias}.id AND TRIM(mj.tanggal_hijriyah) = ?)
        OR TRIM(COALESCE({$mmuAlias}.tanggal_hijriyah, '')) = ?
        OR FIND_IN_SET(?, REPLACE(REPLACE(COALESCE({$mmuAlias}.tanggal_hijriyah, ''), ', ', ','), ' ,', ',')) > 0
    )";
    return ['sql' => $sql, 'params' => [$tgl, $tgl, $tgl]];
}

function formatAlamatJuri($desa, $kecamatan, $kabupaten, $provinsi, $fallback = '') {
    $stripAndProper = function ($val) {
        $v = trim((string)$val);
        if ($v === '') return '';
        $v = preg_replace('/^(desa|kel\.?|kelurahan|kec\.?|kecamatan|kab\.?|kabupaten|prov\.?|provinsi)\s+/i', '', $v);
        $v = trim($v);
        if ($v === '') return '';
        if (function_exists('mb_convert_case')) {
            return mb_convert_case($v, MB_CASE_TITLE, 'UTF-8');
        }
        return ucwords(strtolower($v));
    };

    $parts = array_filter([
        $stripAndProper($desa),
        $stripAndProper($kecamatan),
        $stripAndProper($kabupaten),
        $stripAndProper($provinsi),
    ], function ($item) {
        return $item !== '';
    });

    return !empty($parts) ? implode(' ', $parts) : trim((string)$fallback);
}

function generateNextJuriUsername(PDO $pdo, $korwil, $minNumber = 1) {
    $korwil = trim($korwil);
    if ($korwil === '') return '';

    $stmt = $pdo->prepare("SELECT username FROM users WHERE username LIKE ?");
    $stmt->execute([$korwil . '%']);
    $maxNum = 0;
    $pattern = '/^' . preg_quote($korwil, '/') . '(\d+)$/';
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uname) {
        if (preg_match($pattern, $uname, $m)) {
            $num = (int)$m[1];
            if ($num > $maxNum) {
                $maxNum = $num;
            }
        }
    }
    $next = max($maxNum + 1, (int)$minNumber);
    return $korwil . str_pad((string)$next, 2, '0', STR_PAD_LEFT);
}

function getKorwilName(PDO $pdo) {
    $korwil = trim($_SESSION['korwil'] ?? '');
    if ($korwil === '' && isset($_SESSION['user_id'])) {
        $stmt = $pdo->prepare("SELECT korwil FROM users WHERE id = ? AND role = 'korwil'");
        $stmt->execute([$_SESSION['user_id']]);
        $korwil = trim((string)$stmt->fetchColumn());
        $_SESSION['korwil'] = $korwil;
    }
    return $korwil;
}

/**
 * Pastikan ID lembaga MMU valid. Jika kosong atau menunjuk ID MMU yang sudah terhapus,
 * cocokkan otomatis dengan tabel `mmu` berdasarkan nama/prefix username atau nama_lengkap.
 */
function resolveMmuIdByUserData(PDO $pdo, $currentMmuId, $username = '', $namaLengkap = '', array $mmuRows = null) {
    $currentMmuId = (int)$currentMmuId;
    if ($currentMmuId > 0) {
        if ($mmuRows !== null) {
            foreach ($mmuRows as $m) {
                if ((int)$m['id'] === $currentMmuId) {
                    return $currentMmuId;
                }
            }
        } else {
            $chk = $pdo->prepare("SELECT id FROM mmu WHERE id = ? LIMIT 1");
            $chk->execute([$currentMmuId]);
            if ($chk->fetchColumn()) {
                return $currentMmuId;
            }
        }
    }

    if ($mmuRows === null) {
        $mmuRows = $pdo->query("SELECT id, nama_mmu FROM mmu ORDER BY LENGTH(nama_mmu) DESC, id ASC")->fetchAll();
    }
    if (empty($mmuRows)) {
        return $currentMmuId;
    }

    $exactMap = [];
    foreach ($mmuRows as $m) {
        $k = strtolower(trim((string)$m['nama_mmu']));
        if ($k !== '' && !isset($exactMap[$k])) {
            $exactMap[$k] = (int)$m['id'];
        }
    }

    $nl = trim((string)$namaLengkap);
    $un = trim((string)$username);
    $candidates = [];
    if ($nl !== '') {
        $candidates[] = $nl;
        $candidates[] = trim(explode('_', $nl)[0]);
        $candidates[] = trim(explode(' ', $nl)[0]);
    }
    if ($un !== '') {
        $candidates[] = $un;
        $candidates[] = trim(explode('_', $un)[0]);
        $candidates[] = trim(explode(' ', $un)[0]);
    }

    foreach ($candidates as $cand) {
        $lk = strtolower(trim($cand));
        if ($lk !== '' && isset($exactMap[$lk])) {
            return $exactMap[$lk];
        }
    }

    $nlLower = strtolower($nl);
    $unLower = strtolower($un);
    foreach ($mmuRows as $m) {
        $nameLower = strtolower(trim((string)$m['nama_mmu']));
        if ($nameLower === '') continue;
        foreach ([$nlLower, $unLower] as $hay) {
            if ($hay === '') continue;
            if (strpos($hay, $nameLower . '_') === 0 || strpos($hay, $nameLower . ' ') === 0) {
                return (int)$m['id'];
            }
        }
    }

    return $currentMmuId;
}

/**
 * Ambil mmu_id aktif untuk sesi Operator MMU, sekaligus memperbaiki DB & session jika mmu_id lama terputus.
 */
function getSessionMmuId(PDO $pdo) {
    $currentMmuId = (int)($_SESSION['mmu_id'] ?? 0);
    if ($currentMmuId > 0) {
        $chk = $pdo->prepare("SELECT id FROM mmu WHERE id = ? LIMIT 1");
        $chk->execute([$currentMmuId]);
        if ($chk->fetchColumn()) {
            return $currentMmuId;
        }
    }

    $userId = (int)($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return $currentMmuId;
    }

    $st = $pdo->prepare("SELECT username, nama_lengkap, mmu_id, role FROM users WHERE id = ? LIMIT 1");
    $st->execute([$userId]);
    $u = $st->fetch();
    if (!$u || $u['role'] !== 'mmu') {
        return $currentMmuId;
    }

    $resolved = resolveMmuIdByUserData($pdo, $u['mmu_id'] ?? 0, $u['username'] ?? '', $u['nama_lengkap'] ?? '');
    if ($resolved > 0) {
        if ($resolved !== (int)($u['mmu_id'] ?? 0)) {
            $pdo->prepare("UPDATE users SET mmu_id = ? WHERE id = ? AND role = 'mmu'")->execute([$resolved, $userId]);
        }
        $_SESSION['mmu_id'] = $resolved;
        return $resolved;
    }

    return $currentMmuId;
}

/**
 * Perbaiki seluruh akun Operator MMU yang memiliki mmu_id NULL/0/terhapus agar mengarah ke MMU induk yang valid.
 */
function repairOrphanMmuUsers(PDO $pdo) {
    static $repaired = false;
    if ($repaired) return 0;
    $repaired = true;

    try {
        $orphans = $pdo->query("
            SELECT u.id, u.username, u.nama_lengkap, u.mmu_id
            FROM users u
            LEFT JOIN mmu m ON u.mmu_id = m.id
            WHERE u.role = 'mmu' AND (u.mmu_id IS NULL OR u.mmu_id = 0 OR m.id IS NULL)
        ")->fetchAll();
        if (empty($orphans)) {
            return 0;
        }

        $mmuRows = $pdo->query("SELECT id, nama_mmu FROM mmu ORDER BY LENGTH(nama_mmu) DESC, id ASC")->fetchAll();
        if (empty($mmuRows)) {
            return 0;
        }

        $upd = $pdo->prepare("UPDATE users SET mmu_id = ? WHERE id = ? AND role = 'mmu'");
        $fixed = 0;
        foreach ($orphans as $u) {
            $resolved = resolveMmuIdByUserData($pdo, 0, $u['username'] ?? '', $u['nama_lengkap'] ?? '', $mmuRows);
            if ($resolved > 0) {
                $upd->execute([$resolved, (int)$u['id']]);
                $fixed++;
            }
        }
        return $fixed;
    } catch (PDOException $e) {
        return 0;
    }
}

/**
 * Hitung jumlah juri unik yang sudah ditugaskan pada suatu MMU.
 */
function getMmuAssignedJuriCount(PDO $pdo, $mmuId, $excludeJuriId = null) {
    $mmuId = (int)$mmuId;
    if ($excludeJuriId !== null) {
        $stmt = $pdo->prepare("SELECT COUNT(DISTINCT juri_id) FROM kebutuhan_juri_detail WHERE mmu_id = ? AND juri_id != ?");
        $stmt->execute([$mmuId, (int)$excludeJuriId]);
    } else {
        $stmt = $pdo->prepare("SELECT COUNT(DISTINCT juri_id) FROM kebutuhan_juri_detail WHERE mmu_id = ?");
        $stmt->execute([$mmuId]);
    }
    return (int)$stmt->fetchColumn();
}

/**
 * Validasi bahwa penugasan $juriId ke daftar $mmuIds tidak melebihi kuota_juri masing-masing MMU.
 */
function validateJuriMmuQuota(PDO $pdo, $juriId, array $mmuIds) {
    $juriId = (int)$juriId;
    $mmuIds = array_values(array_unique(array_filter(array_map('intval', $mmuIds), function ($v) {
        return $v > 0;
    })));
    if (empty($mmuIds)) {
        return ['ok' => true, 'full_mmus' => []];
    }

    $stmtMmu = $pdo->prepare("SELECT id, nama_mmu, kuota_juri FROM mmu WHERE id = ?");
    $stmtCnt = $pdo->prepare("SELECT COUNT(DISTINCT juri_id) FROM kebutuhan_juri_detail WHERE mmu_id = ? AND juri_id != ?");
    $fullMmus = [];

    foreach ($mmuIds as $mid) {
        $stmtMmu->execute([$mid]);
        $mmuRow = $stmtMmu->fetch();
        if (!$mmuRow) {
            continue;
        }
        $kuota = max(0, (int)$mmuRow['kuota_juri']);
        $stmtCnt->execute([$mid, $juriId]);
        $otherCount = (int)$stmtCnt->fetchColumn();
        if ($otherCount + 1 > $kuota) {
            $fullMmus[] = $mmuRow['nama_mmu'] . ' (' . $otherCount . '/' . $kuota . ')';
        }
    }

    return ['ok' => empty($fullMmus), 'full_mmus' => $fullMmus];
}

function requireRole($role) {
    requireLogin();
    if ($_SESSION['role'] !== $role) {
        global $pdo;
        if (isset($pdo) && $pdo instanceof PDO) {
            header("Location: " . getFirstAllowedUrlForRole($pdo, $_SESSION['role']));
        } elseif ($_SESSION['role'] == 'admin') {
            header("Location: " . BASE_URL . "/admin/dashboard.php");
        } elseif ($_SESSION['role'] == 'mmu') {
            header("Location: " . BASE_URL . "/mmu/dashboard.php");
        } elseif ($_SESSION['role'] == 'juri') {
            header("Location: " . BASE_URL . "/juri/dashboard.php");
        } elseif ($_SESSION['role'] == 'korwil') {
            header("Location: " . BASE_URL . "/korwil/dashboard.php");
        }
        exit;
    }
}
?>
