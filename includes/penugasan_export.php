<?php
/**
 * Shared filtered CSV export for Penugasan Juri (Mode Sesuai MMU & Mode Sesuai Juri).
 */

function formatScheduleDateTimeColumns(array $schedRows, $fallbackDate = '', $fallbackTime = '') {
    if (empty($schedRows) && trim((string)$fallbackDate) !== '') {
        $schedRows = [[
            'hari_ke'          => 1,
            'tanggal_hijriyah' => trim((string)$fallbackDate),
            'jam_ujian'        => trim((string)$fallbackTime),
        ]];
    }
    if (empty($schedRows)) {
        return ['tanggal' => '-', 'waktu' => '-'];
    }

    $isMulti = count($schedRows) > 1;
    $tglParts = [];
    $jamParts = [];
    foreach ($schedRows as $sr) {
        $prefix = $isMulti ? ('H' . (int)($sr['hari_ke'] ?? 1) . ': ') : '';
        $t = trim((string)($sr['tanggal_hijriyah'] ?? ''));
        $j = trim((string)($sr['jam_ujian'] ?? ''));
        if ($t !== '') {
            $tglParts[] = $prefix . $t;
        }
        if ($j !== '') {
            $jamParts[] = $prefix . $j;
        }
    }

    return [
        'tanggal' => !empty($tglParts) ? implode(' | ', $tglParts) : '-',
        'waktu'   => !empty($jamParts) ? implode(' | ', $jamParts) : '-',
    ];
}

function buildPenugasanMmuWhere($search, $korwilFilter, $statusFilter, $fixedKorwil = null) {
    $whereClauses = [];
    $params       = [];

    if ($fixedKorwil !== null && $fixedKorwil !== '') {
        $whereClauses[] = "m.korwil = ?";
        $params[]       = $fixedKorwil;
    } elseif ($korwilFilter !== '') {
        $whereClauses[] = "m.korwil = ?";
        $params[]       = $korwilFilter;
    }

    if ($search !== '') {
        $whereClauses[] = "(m.nama_mmu LIKE ? OR m.ranting LIKE ? OR m.korwil LIKE ? OR m.tanggal_hijriyah LIKE ?)";
        $s = "%$search%";
        $params[] = $s;
        $params[] = $s;
        $params[] = $s;
        $params[] = $s;
    }

    if ($statusFilter === 'terjadwal') {
        $whereClauses[] = "((m.tanggal_hijriyah IS NOT NULL AND m.tanggal_hijriyah != '') OR EXISTS (SELECT 1 FROM mmu_jadwal_ujian mj WHERE mj.mmu_id = m.id))";
    } elseif ($statusFilter === 'belum_terjadwal') {
        $whereClauses[] = "((m.tanggal_hijriyah IS NULL OR m.tanggal_hijriyah = '') AND NOT EXISTS (SELECT 1 FROM mmu_jadwal_ujian mj WHERE mj.mmu_id = m.id))";
    } elseif ($statusFilter === 'terpenuhi') {
        $whereClauses[] = "(m.kuota_juri > 0 AND (SELECT COUNT(DISTINCT k.juri_id) FROM kebutuhan_juri_detail k WHERE k.mmu_id = m.id) >= m.kuota_juri)";
    } elseif ($statusFilter === 'belum_lengkap') {
        $whereClauses[] = "(m.kuota_juri = 0 OR (SELECT COUNT(DISTINCT k.juri_id) FROM kebutuhan_juri_detail k WHERE k.mmu_id = m.id) < m.kuota_juri)";
    }

    return [
        'sql'    => !empty($whereClauses) ? 'WHERE ' . implode(' AND ', $whereClauses) : '',
        'params' => $params,
    ];
}

function buildPenugasanJuriWhere($search, $korwilFilter, $statusFilter, $fixedKorwil = null) {
    $whereClauses = ["u.role = 'juri'"];
    $params       = [];

    if ($fixedKorwil !== null && $fixedKorwil !== '') {
        $whereClauses[] = "(u.korwil = ? OR u.alamat = ? OR u.id IN (SELECT kjd.juri_id FROM kebutuhan_juri_detail kjd JOIN mmu m ON kjd.mmu_id = m.id WHERE m.korwil = ?))";
        $params[] = $fixedKorwil;
        $params[] = $fixedKorwil;
        $params[] = $fixedKorwil;
    } elseif ($korwilFilter !== '') {
        $whereClauses[] = "(u.korwil = ? OR u.alamat = ?)";
        $params[] = $korwilFilter;
        $params[] = $korwilFilter;
    }

    if ($search !== '') {
        $whereClauses[] = "(u.nama_lengkap LIKE ? OR u.username LIKE ? OR u.korwil LIKE ? OR u.alamat LIKE ?)";
        $s = "%$search%";
        $params[] = $s;
        $params[] = $s;
        $params[] = $s;
        $params[] = $s;
    }

    if ($statusFilter === 'terplot') {
        if ($fixedKorwil !== null && $fixedKorwil !== '') {
            $whereClauses[] = "EXISTS (SELECT 1 FROM kebutuhan_juri_detail k JOIN mmu m2 ON k.mmu_id = m2.id WHERE k.juri_id = u.id AND m2.korwil = ?)";
            $params[] = $fixedKorwil;
        } else {
            $whereClauses[] = "EXISTS (SELECT 1 FROM kebutuhan_juri_detail k WHERE k.juri_id = u.id)";
        }
    } elseif ($statusFilter === 'belum_terplot') {
        if ($fixedKorwil !== null && $fixedKorwil !== '') {
            $whereClauses[] = "NOT EXISTS (SELECT 1 FROM kebutuhan_juri_detail k JOIN mmu m2 ON k.mmu_id = m2.id WHERE k.juri_id = u.id AND m2.korwil = ?)";
            $params[] = $fixedKorwil;
        } else {
            $whereClauses[] = "NOT EXISTS (SELECT 1 FROM kebutuhan_juri_detail k WHERE k.juri_id = u.id)";
        }
    }

    return [
        'sql'    => 'WHERE ' . implode(' AND ', $whereClauses),
        'params' => $params,
    ];
}

function getNormalizedScheduleRows(array $schedRows, $fallbackDate = '', $fallbackTime = '') {
    if (empty($schedRows) && trim((string)$fallbackDate) !== '') {
        return [[
            'hari_ke'          => 1,
            'tanggal_hijriyah' => trim((string)$fallbackDate),
            'jam_ujian'        => trim((string)$fallbackTime),
        ]];
    }
    return $schedRows;
}

function fetchPenugasanExportDataset(PDO $pdo, array $opts) {
    $mode         = ($opts['mode'] ?? 'mmu') === 'juri' ? 'juri' : 'mmu';
    $search       = trim((string)($opts['search'] ?? ''));
    $korwilFilter = trim((string)($opts['korwil_filter'] ?? ''));
    $statusFilter = trim((string)($opts['status_filter'] ?? ''));
    $fixedKorwil  = isset($opts['fixed_korwil']) ? trim((string)$opts['fixed_korwil']) : null;

    if ($mode === 'mmu') {
        $whereData = buildPenugasanMmuWhere($search, $korwilFilter, $statusFilter, $fixedKorwil);
        $stmt = $pdo->prepare("
            SELECT m.id, m.nama_mmu, m.ranting, m.korwil, m.tanggal_hijriyah, m.jam_ujian, m.kuota_juri,
                   COUNT(DISTINCT kjd.juri_id) AS jml_terplot,
                   GROUP_CONCAT(DISTINCT u.nama_lengkap ORDER BY u.nama_lengkap ASC SEPARATOR ', ') AS nama_juri
            FROM mmu m
            LEFT JOIN kebutuhan_juri_detail kjd ON m.id = kjd.mmu_id
            LEFT JOIN users u ON kjd.juri_id = u.id
            {$whereData['sql']}
            GROUP BY m.id
            ORDER BY m.nama_mmu ASC
        ");
        $stmt->execute($whereData['params']);
        $rows = $stmt->fetchAll();

        $mmuIds       = array_column($rows, 'id');
        $schedulesMap = getMmuSchedulesMap($pdo, $mmuIds);
        $juriListMap  = [];
        if (!empty($mmuIds)) {
            $ph = implode(',', array_fill(0, count($mmuIds), '?'));
            $js = $pdo->prepare("
                SELECT kjd.mmu_id, u.nama_lengkap
                FROM kebutuhan_juri_detail kjd
                JOIN users u ON kjd.juri_id = u.id
                WHERE kjd.mmu_id IN ($ph)
                ORDER BY u.nama_lengkap ASC
            ");
            $js->execute($mmuIds);
            foreach ($js->fetchAll() as $jr) {
                $juriListMap[(int)$jr['mmu_id']][] = $jr['nama_lengkap'];
            }
        }

        return [
            'mode'          => 'mmu',
            'rows'          => $rows,
            'schedules_map' => $schedulesMap,
            'juri_list_map' => $juriListMap,
        ];
    }

    $whereData = buildPenugasanJuriWhere($search, $korwilFilter, $statusFilter, $fixedKorwil);
    $orderSql  = ($fixedKorwil !== null && $fixedKorwil !== '')
        ? "ORDER BY (u.korwil = ? OR u.alamat = ?) DESC, u.nama_lengkap ASC"
        : "ORDER BY u.nama_lengkap ASC";
    $execParams = ($fixedKorwil !== null && $fixedKorwil !== '')
        ? array_merge($whereData['params'], [$fixedKorwil, $fixedKorwil])
        : $whereData['params'];

    $stmt = $pdo->prepare("
        SELECT DISTINCT u.id, u.nama_lengkap, u.username, u.korwil, u.alamat, u.desa, u.kecamatan, u.kabupaten, u.provinsi
        FROM users u
        {$whereData['sql']}
        $orderSql
    ");
    $stmt->execute($execParams);
    $juris = $stmt->fetchAll();

    $juriMmuMap = [];
    $allMmuIds  = [];
    if (!empty($juris)) {
        $jids     = array_column($juris, 'id');
        $ph       = implode(',', array_fill(0, count($jids), '?'));
        $kwCond   = ($fixedKorwil !== null && $fixedKorwil !== '') ? " AND m.korwil = ?" : "";
        $mapParam = ($fixedKorwil !== null && $fixedKorwil !== '') ? array_merge($jids, [$fixedKorwil]) : $jids;

        $mapStmt = $pdo->prepare("
            SELECT kjd.juri_id, m.id AS mmu_id, m.nama_mmu, m.ranting, m.korwil, m.tanggal_hijriyah, m.jam_ujian
            FROM kebutuhan_juri_detail kjd
            JOIN mmu m ON kjd.mmu_id = m.id
            WHERE kjd.juri_id IN ($ph) $kwCond
            ORDER BY m.nama_mmu ASC
        ");
        $mapStmt->execute($mapParam);
        foreach ($mapStmt->fetchAll() as $mr) {
            $juriMmuMap[(int)$mr['juri_id']][] = $mr;
            $allMmuIds[(int)$mr['mmu_id']] = (int)$mr['mmu_id'];
        }
    }
    $schedulesMap = getMmuSchedulesMap($pdo, array_values($allMmuIds));

    return [
        'mode'          => 'juri',
        'juris'         => $juris,
        'juri_mmu_map'  => $juriMmuMap,
        'schedules_map' => $schedulesMap,
    ];
}

function streamPenugasanCsvExport(PDO $pdo, array $opts) {
    $mode         = ($opts['mode'] ?? 'mmu') === 'juri' ? 'juri' : 'mmu';
    $korwilFilter = trim((string)($opts['korwil_filter'] ?? ''));
    $fixedKorwil  = isset($opts['fixed_korwil']) ? trim((string)$opts['fixed_korwil']) : null;
    $dataset      = fetchPenugasanExportDataset($pdo, $opts);
    $schedulesMap = $dataset['schedules_map'];

    $korwilSlug = ($fixedKorwil !== null && $fixedKorwil !== '')
        ? '_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $fixedKorwil)
        : ($korwilFilter !== '' ? '_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $korwilFilter) : '');

    $filename = 'penugasan_sesuai_' . $mode . $korwilSlug . '_' . date('Ymd_His') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    if ($mode === 'mmu') {
        fputcsv($output, ['No', 'Nama MMU', 'Ranting', 'Korwil', 'Tanggal Ujian (Hijriyah)', 'Waktu / Jam Ujian', 'Kuota Juri', 'Juri Terplot', 'Nama Juri Ditugaskan']);
        foreach ($dataset['rows'] as $idx => $row) {
            $sched = formatScheduleDateTimeColumns(
                $schedulesMap[(int)$row['id']] ?? [],
                $row['tanggal_hijriyah'] ?? '',
                $row['jam_ujian'] ?? ''
            );
            fputcsv($output, [
                $idx + 1,
                $row['nama_mmu'],
                $row['ranting'] ?: '-',
                $row['korwil'] ?: '-',
                $sched['tanggal'],
                $sched['waktu'],
                (int)$row['kuota_juri'],
                (int)$row['jml_terplot'],
                $row['nama_juri'] ?: '-',
            ]);
        }
    } else {
        $juriMmuMap = $dataset['juri_mmu_map'];
        fputcsv($output, ['No', 'Nama Juri', 'Username', 'Korwil', 'Alamat', 'Jumlah MMU', 'Nama MMU Ditugaskan', 'Tanggal Ujian (Hijriyah)', 'Waktu / Jam Ujian']);
        foreach ($dataset['juris'] as $idx => $ju) {
            $kwJuri  = trim((string)($ju['korwil'] ?? ''));
            $almJuri = formatAlamatJuri(
                $ju['desa'] ?? '',
                $ju['kecamatan'] ?? '',
                $ju['kabupaten'] ?? '',
                $ju['provinsi'] ?? '',
                ($ju['alamat'] ?? '') !== $kwJuri ? ($ju['alamat'] ?? '') : ''
            );
            $assignedMmus = $juriMmuMap[(int)$ju['id']] ?? [];

            $mmuNames = [];
            $tglParts = [];
            $jamParts = [];
            $multiMmu = count($assignedMmus) > 1;
            foreach ($assignedMmus as $am) {
                $mmuNames[] = $am['nama_mmu'];
                $sched = formatScheduleDateTimeColumns(
                    $schedulesMap[(int)$am['mmu_id']] ?? [],
                    $am['tanggal_hijriyah'] ?? '',
                    $am['jam_ujian'] ?? ''
                );
                $labelPrefix = $multiMmu ? ('[' . $am['nama_mmu'] . '] ') : '';
                if ($sched['tanggal'] !== '-') {
                    $tglParts[] = $labelPrefix . $sched['tanggal'];
                }
                if ($sched['waktu'] !== '-') {
                    $jamParts[] = $labelPrefix . $sched['waktu'];
                }
            }

            fputcsv($output, [
                $idx + 1,
                $ju['nama_lengkap'],
                '@' . $ju['username'],
                $kwJuri ?: '-',
                $almJuri ?: '-',
                count($assignedMmus),
                !empty($mmuNames) ? implode(' | ', $mmuNames) : '-',
                !empty($tglParts) ? implode(' ; ', $tglParts) : '-',
                !empty($jamParts) ? implode(' ; ', $jamParts) : '-',
            ]);
        }
    }

    fclose($output);
    exit;
}

function renderPenugasanPdfDocument(PDO $pdo, array $opts) {
    $mode         = ($opts['mode'] ?? 'mmu') === 'juri' ? 'juri' : 'mmu';
    $search       = trim((string)($opts['search'] ?? ''));
    $korwilFilter = trim((string)($opts['korwil_filter'] ?? ''));
    $statusFilter = trim((string)($opts['status_filter'] ?? ''));
    $fixedKorwil  = isset($opts['fixed_korwil']) ? trim((string)$opts['fixed_korwil']) : null;
    $autoPrint    = !empty($opts['autoprint']);

    $dataset      = fetchPenugasanExportDataset($pdo, $opts);
    $schedulesMap = $dataset['schedules_map'];

    $statusLabels = [
        'terjadwal'       => 'Sudah Terjadwal',
        'belum_terjadwal' => 'Belum Terjadwal',
        'terpenuhi'       => 'Kuota Terpenuhi',
        'belum_lengkap'   => 'Kuota Belum Lengkap',
        'terplot'         => 'Sudah Punya MMU',
        'belum_terplot'   => 'Belum Ditugaskan',
    ];
    $activeKorwilLabel = ($fixedKorwil !== null && $fixedKorwil !== '')
        ? $fixedKorwil
        : ($korwilFilter !== '' ? $korwilFilter : 'Semua Korwil');
    $activeStatusLabel = $statusFilter !== '' ? ($statusLabels[$statusFilter] ?? $statusFilter) : 'Semua Status';

    // Hitung KPI ringkasan hasil filter
    if ($mode === 'mmu') {
        $rows       = $dataset['rows'];
        $totalCount = count($rows);
        $sumKuota   = 0;
        $sumTerplot = 0;
        $sumJadwal  = 0;
        foreach ($rows as $r) {
            $sumKuota   += (int)$r['kuota_juri'];
            $sumTerplot += (int)$r['jml_terplot'];
            $sr = getNormalizedScheduleRows($schedulesMap[(int)$r['id']] ?? [], $r['tanggal_hijriyah'] ?? '', $r['jam_ujian'] ?? '');
            if (!empty($sr)) $sumJadwal++;
        }
        $docTitle    = 'Jadwal Ujian & Penugasan Juri (Sesuai Lembaga MMU)';
        $docSubtitle = 'Daftar Lembaga MMU beserta jadwal Hijriyah, waktu pelaksanaan, kuota, dan nama juri penguji';
    } else {
        $juris      = $dataset['juris'];
        $juriMmuMap = $dataset['juri_mmu_map'];
        $totalCount = count($juris);
        $sumTerplot = 0;
        $sumBelum   = 0;
        $sumTotalMmuAssign = 0;
        foreach ($juris as $j) {
            $cnt = count($juriMmuMap[(int)$j['id']] ?? []);
            if ($cnt > 0) $sumTerplot++;
            else $sumBelum++;
            $sumTotalMmuAssign += $cnt;
        }
        $docTitle    = 'Jadwal Tugas & Penempatan Juri Ujian (Sesuai Nama Juri)';
        $docSubtitle = 'Daftar Juri penguji beserta lembaga MMU tujuan, tanggal Hijriyah, dan waktu ujian';
    }
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($docTitle) ?> - Export PDF</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <style id="pdf-page-style">
        @page { size: A4 portrait; margin: 12mm; }
    </style>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 0;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: #e2e8f0;
            color: #1e293b;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 50;
            background: #1B4965;
            color: #ffffff;
            padding: 12px 24px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.18);
        }
        .toolbar-title {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            font-weight: 700;
        }
        .toolbar-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .btn-ui {
            border: 1px solid rgba(255,255,255,0.25);
            background: rgba(255,255,255,0.12);
            color: #ffffff;
            padding: 7px 14px;
            border-radius: 8px;
            font-size: 12.5px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-family: inherit;
        }
        .btn-ui:hover { background: rgba(255,255,255,0.22); }
        .btn-ui.primary {
            background: #0BB398;
            border-color: #0BB398;
            color: #ffffff;
        }
        .btn-ui.primary:hover { background: #099e86; }
        .btn-ui.active-orient {
            background: #ffffff;
            color: #1B4965;
            border-color: #ffffff;
        }

        .sheet-wrap {
            padding: 24px 16px 40px;
            display: flex;
            justify-content: center;
        }
        .pdf-sheet {
            width: 210mm;
            min-height: 297mm;
            background: #ffffff;
            padding: 14mm 14mm 16mm;
            border-radius: 10px;
            box-shadow: 0 12px 32px rgba(15, 23, 42, 0.14);
        }
        .pdf-sheet.landscape {
            width: 297mm;
            min-height: 210mm;
        }

        .kop-box {
            border-top: 5px solid #1B4965;
            border-bottom: 2px solid #1B4965;
            padding: 12px 0 14px;
            margin-bottom: 14px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
        }
        .kop-eyebrow {
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.12em;
            color: #008C99;
            text-transform: uppercase;
            margin-bottom: 4px;
        }
        .kop-title {
            font-size: 18px;
            font-weight: 800;
            color: #1B4965;
            margin: 0 0 4px 0;
            line-height: 1.25;
        }
        .kop-subtitle {
            font-size: 11px;
            color: #64748b;
            margin: 0;
        }
        .kop-meta {
            text-align: right;
            font-size: 10.5px;
            color: #475569;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 8px 12px;
            min-width: 205px;
        }
        .kop-meta div { margin-bottom: 3px; }
        .kop-meta div:last-child { margin-bottom: 0; }
        .kop-meta strong { color: #1B4965; }

        .kpi-row {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin-bottom: 14px;
        }
        .kpi-box {
            border: 1px solid #cbd5e1;
            border-left: 4px solid #1B4965;
            border-radius: 8px;
            padding: 8px 12px;
            background: #f8fafc;
        }
        .kpi-box.teal { border-left-color: #008C99; }
        .kpi-box.green { border-left-color: #0BB398; }
        .kpi-box.amber { border-left-color: #d97706; }
        .kpi-label { font-size: 9.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b; }
        .kpi-val { font-size: 16px; font-weight: 800; color: #0f172a; margin-top: 2px; }

        table.report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10.5px;
        }
        table.report-table thead { display: table-header-group; }
        table.report-table tr { break-inside: avoid; page-break-inside: avoid; }
        table.report-table th {
            background: #1B4965;
            color: #ffffff;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 9.5px;
            letter-spacing: 0.04em;
            padding: 8px 8px;
            border: 1px solid #1B4965;
            text-align: left;
        }
        table.report-table td {
            padding: 7px 8px;
            border: 1px solid #cbd5e1;
            vertical-align: top;
            line-height: 1.45;
        }
        table.report-table tbody tr:nth-child(even) td {
            background: #f8fafc;
        }
        .text-center { text-align: center !important; }
        .badge-pill {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 4px;
            font-size: 9.5px;
            font-weight: 700;
            background: #e0f2fe;
            color: #0369a1;
            border: 1px solid #bae6fd;
        }
        .badge-pill.green {
            background: #d1fae5;
            color: #047857;
            border-color: #a7f3d0;
        }
        .badge-pill.red {
            background: #fee2e2;
            color: #b91c1c;
            border-color: #fecaca;
        }
        .badge-pill.amber {
            background: #fef3c7;
            color: #b45309;
            border-color: #fde68a;
        }
        .sched-line {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 5px;
            margin-bottom: 4px;
        }
        .sched-line:last-child { margin-bottom: 0; }
        .sched-day {
            font-size: 9px;
            font-weight: 800;
            background: #1B4965;
            color: #ffffff;
            padding: 1px 5px;
            border-radius: 3px;
        }
        .sched-date {
            font-weight: 700;
            color: #065f46;
        }
        .sched-time {
            font-size: 9.5px;
            font-weight: 600;
            color: #1d4ed8;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            padding: 1px 6px;
            border-radius: 4px;
        }
        .juri-tag {
            display: inline-block;
            margin: 0 4px 4px 0;
            padding: 2px 6px;
            border-radius: 4px;
            background: #ecfeff;
            border: 1px solid #a5f3fc;
            color: #155e75;
            font-weight: 600;
            font-size: 9.5px;
        }
        .mmu-assign-item {
            padding: 5px 7px;
            border: 1px solid #e2e8f0;
            border-left: 3px solid #008C99;
            border-radius: 5px;
            background: #ffffff;
            margin-bottom: 5px;
        }
        .mmu-assign-item:last-child { margin-bottom: 0; }
        .mmu-assign-title {
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 3px;
        }
        .muted { color: #94a3b8; font-style: italic; font-size: 10px; }

        .sign-footer {
            margin-top: 18px;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 20px;
            break-inside: avoid;
            page-break-inside: avoid;
            font-size: 10.5px;
        }
        .note-box {
            max-width: 60%;
            color: #64748b;
            font-size: 9.5px;
            line-height: 1.5;
        }
        .sign-box {
            text-align: center;
            min-width: 190px;
        }
        .sign-line {
            margin-top: 46px;
            border-top: 1px solid #334155;
            padding-top: 4px;
            font-weight: 700;
            color: #0f172a;
        }

        @media print {
            body { background: #ffffff !important; }
            .no-print { display: none !important; }
            .sheet-wrap { padding: 0 !important; }
            .pdf-sheet, .pdf-sheet.landscape {
                width: 100% !important;
                min-height: auto !important;
                padding: 0 !important;
                box-shadow: none !important;
                border-radius: 0 !important;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <div class="toolbar-title">
            <i class="ph ph-file-pdf" style="font-size:20px;color:#7BE495;"></i>
            <span>Pratinjau Dokumen PDF &mdash; <?= htmlspecialchars($docTitle) ?></span>
        </div>
        <div class="toolbar-actions">
            <button type="button" id="btn-orient-portrait" class="btn-ui active-orient" onclick="setOrientation('portrait')">
                <i class="ph ph-rectangle"></i> A4 Portrait
            </button>
            <button type="button" id="btn-orient-landscape" class="btn-ui" onclick="setOrientation('landscape')">
                <i class="ph ph-arrows-horizontal"></i> A4 Landscape
            </button>
            <button type="button" class="btn-ui primary" onclick="window.print()">
                <i class="ph ph-printer"></i> Simpan / Cetak PDF
            </button>
            <button type="button" class="btn-ui" onclick="closePdfPreview()">
                <i class="ph ph-x"></i> Tutup
            </button>
        </div>
    </div>

    <div class="sheet-wrap">
        <div class="pdf-sheet" id="pdf-sheet">
            <div class="kop-box">
                <div>
                    <div class="kop-eyebrow">Sistem Informasi Penilaian Ujian &bull; Al-Miftah Ibtidaiyah</div>
                    <h1 class="kop-title"><?= htmlspecialchars($docTitle) ?></h1>
                    <p class="kop-subtitle"><?= htmlspecialchars($docSubtitle) ?></p>
                </div>
                <div class="kop-meta">
                    <div>Korwil: <strong><?= htmlspecialchars($activeKorwilLabel) ?></strong></div>
                    <div>Filter Status: <strong><?= htmlspecialchars($activeStatusLabel) ?></strong></div>
                    <?php if ($search !== ''): ?>
                    <div>Kata Kunci: <strong><?= htmlspecialchars($search) ?></strong></div>
                    <?php endif; ?>
                    <div>Dicetak: <strong><?= date('d/m/Y H:i') ?> WIB</strong></div>
                </div>
            </div>

            <?php if ($mode === 'mmu'): ?>
            <div class="kpi-row">
                <div class="kpi-box">
                    <div class="kpi-label">Jumlah MMU</div>
                    <div class="kpi-val"><?= $totalCount ?></div>
                </div>
                <div class="kpi-box teal">
                    <div class="kpi-label">Total Kuota Juri</div>
                    <div class="kpi-val"><?= $sumKuota ?></div>
                </div>
                <div class="kpi-box green">
                    <div class="kpi-label">Juri Terplot</div>
                    <div class="kpi-val"><?= $sumTerplot ?></div>
                </div>
                <div class="kpi-box amber">
                    <div class="kpi-label">MMU Terjadwal</div>
                    <div class="kpi-val"><?= $sumJadwal ?> / <?= $totalCount ?></div>
                </div>
            </div>

            <table class="report-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width:32px;">No</th>
                        <th style="width:20%;">Lembaga MMU</th>
                        <th class="text-center" style="width:11%;">Korwil</th>
                        <th style="width:28%;">Tanggal (Hijriyah) &amp; Waktu Ujian</th>
                        <th class="text-center" style="width:11%;">Kuota</th>
                        <th style="width:30%;">Juri Ditugaskan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($rows)): ?>
                        <?php foreach ($rows as $idx => $row): ?>
                        <?php
                        $schedRows = getNormalizedScheduleRows($schedulesMap[(int)$row['id']] ?? [], $row['tanggal_hijriyah'] ?? '', $row['jam_ujian'] ?? '');
                        $juriNames = $dataset['juri_list_map'][(int)$row['id']] ?? [];
                        $kuota     = (int)$row['kuota_juri'];
                        $terplot   = (int)$row['jml_terplot'];
                        $kuotaCls  = $terplot > $kuota ? 'red' : ($kuota > 0 && $terplot === $kuota ? 'green' : 'amber');
                        ?>
                        <tr>
                            <td class="text-center"><strong><?= $idx + 1 ?></strong></td>
                            <td>
                                <div style="font-weight:700;color:#0f172a;"><?= htmlspecialchars($row['nama_mmu']) ?></div>
                                <div style="font-size:9.5px;color:#64748b;">Ranting: <?= htmlspecialchars($row['ranting'] ?: '-') ?></div>
                            </td>
                            <td class="text-center">
                                <span class="badge-pill"><?= htmlspecialchars($row['korwil'] ?: '-') ?></span>
                            </td>
                            <td>
                                <?php if (!empty($schedRows)): ?>
                                    <?php $multiDay = count($schedRows) > 1; ?>
                                    <?php foreach ($schedRows as $sr): ?>
                                    <div class="sched-line">
                                        <?php if ($multiDay): ?>
                                        <span class="sched-day">H<?= (int)$sr['hari_ke'] ?></span>
                                        <?php endif; ?>
                                        <span class="sched-date"><?= htmlspecialchars($sr['tanggal_hijriyah']) ?></span>
                                        <?php if (!empty($sr['jam_ujian'])): ?>
                                        <span class="sched-time"><?= htmlspecialchars($sr['jam_ujian']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="muted">Belum dijadwalkan</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <span class="badge-pill <?= $kuotaCls ?>"><?= $terplot ?> / <?= $kuota ?></span>
                            </td>
                            <td>
                                <?php if (!empty($juriNames)): ?>
                                    <?php foreach ($juriNames as $jIdx => $jName): ?>
                                        <span class="juri-tag"><?= ($jIdx + 1) . '. ' . htmlspecialchars($jName) ?></span>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="muted">Belum ada juri ditugaskan</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center muted" style="padding:24px;">Tidak ada data MMU sesuai filter yang dipilih.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php else: ?>
            <div class="kpi-row">
                <div class="kpi-box">
                    <div class="kpi-label">Jumlah Juri</div>
                    <div class="kpi-val"><?= $totalCount ?></div>
                </div>
                <div class="kpi-box green">
                    <div class="kpi-label">Sudah Ditugaskan</div>
                    <div class="kpi-val"><?= $sumTerplot ?></div>
                </div>
                <div class="kpi-box amber">
                    <div class="kpi-label">Belum Ada Tugas</div>
                    <div class="kpi-val"><?= $sumBelum ?></div>
                </div>
                <div class="kpi-box teal">
                    <div class="kpi-label">Total Plot MMU</div>
                    <div class="kpi-val"><?= $sumTotalMmuAssign ?></div>
                </div>
            </div>

            <table class="report-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width:32px;">No</th>
                        <th style="width:22%;">Nama Juri</th>
                        <th style="width:22%;">Korwil &amp; Alamat</th>
                        <th class="text-center" style="width:8%;">MMU</th>
                        <th style="width:48%;">Lembaga MMU, Tanggal (Hijriyah) &amp; Waktu Ujian</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($juris)): ?>
                        <?php foreach ($juris as $idx => $ju): ?>
                        <?php
                        $kwJuri  = trim((string)($ju['korwil'] ?? ''));
                        $almJuri = formatAlamatJuri(
                            $ju['desa'] ?? '',
                            $ju['kecamatan'] ?? '',
                            $ju['kabupaten'] ?? '',
                            $ju['provinsi'] ?? '',
                            ($ju['alamat'] ?? '') !== $kwJuri ? ($ju['alamat'] ?? '') : ''
                        );
                        $assignedMmus = $juriMmuMap[(int)$ju['id']] ?? [];
                        ?>
                        <tr>
                            <td class="text-center"><strong><?= $idx + 1 ?></strong></td>
                            <td>
                                <div style="font-weight:700;color:#0f172a;"><?= htmlspecialchars($ju['nama_lengkap']) ?></div>
                                <div style="font-size:9.5px;color:#64748b;font-family:monospace;">@<?= htmlspecialchars($ju['username']) ?></div>
                            </td>
                            <td>
                                <?php if ($kwJuri !== ''): ?>
                                <div style="margin-bottom:3px;"><span class="badge-pill"><?= htmlspecialchars($kwJuri) ?></span></div>
                                <?php endif; ?>
                                <div style="font-size:9.5px;color:#475569;"><?= htmlspecialchars($almJuri ?: '-') ?></div>
                            </td>
                            <td class="text-center">
                                <span class="badge-pill <?= count($assignedMmus) > 0 ? 'green' : 'amber' ?>"><?= count($assignedMmus) ?></span>
                            </td>
                            <td>
                                <?php if (!empty($assignedMmus)): ?>
                                    <?php foreach ($assignedMmus as $am): ?>
                                    <?php
                                    $schedRows = getNormalizedScheduleRows($schedulesMap[(int)$am['mmu_id']] ?? [], $am['tanggal_hijriyah'] ?? '', $am['jam_ujian'] ?? '');
                                    ?>
                                    <div class="mmu-assign-item">
                                        <div class="mmu-assign-title">
                                            <?= htmlspecialchars($am['nama_mmu']) ?>
                                            <span style="font-weight:500;font-size:9.5px;color:#64748b;">
                                                (<?= htmlspecialchars($am['korwil'] ?: '-') ?><?= !empty($am['ranting']) ? ' &bull; Ranting ' . htmlspecialchars($am['ranting']) : '' ?>)
                                            </span>
                                        </div>
                                        <?php if (!empty($schedRows)): ?>
                                            <?php $multiDay = count($schedRows) > 1; ?>
                                            <?php foreach ($schedRows as $sr): ?>
                                            <div class="sched-line">
                                                <?php if ($multiDay): ?>
                                                <span class="sched-day">H<?= (int)$sr['hari_ke'] ?></span>
                                                <?php endif; ?>
                                                <span class="sched-date"><?= htmlspecialchars($sr['tanggal_hijriyah']) ?></span>
                                                <?php if (!empty($sr['jam_ujian'])): ?>
                                                <span class="sched-time"><?= htmlspecialchars($sr['jam_ujian']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <span class="muted">Jadwal belum diatur</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="muted">Belum ditugaskan ke MMU manapun</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center muted" style="padding:24px;">Tidak ada data juri sesuai filter yang dipilih.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
            <?php endif; ?>

            <div class="sign-footer">
                <div class="note-box">
                    <strong>Catatan:</strong><br>
                    &bull; Tanggal pelaksanaan menggunakan kalender Hijriyah (H1, H2, dst. menandakan pelaksanaan beberapa hari).<br>
                    &bull; Dokumen ini digenerate otomatis sesuai filter aktif pada menu Penugasan Juri.
                </div>
                <div class="sign-box">
                    <div>Panitia / <?= ($fixedKorwil !== null && $fixedKorwil !== '') ? 'Koordinator Wilayah ' . htmlspecialchars($fixedKorwil) : 'Admin Pusat' ?></div>
                    <div class="sign-line">( ............................................ )</div>
                </div>
            </div>
        </div>
    </div>

    <script>
    function setOrientation(orient) {
        const styleTag = document.getElementById('pdf-page-style');
        const sheet = document.getElementById('pdf-sheet');
        const btnP = document.getElementById('btn-orient-portrait');
        const btnL = document.getElementById('btn-orient-landscape');
        if (orient === 'landscape') {
            styleTag.textContent = '@page { size: A4 landscape; margin: 10mm; }';
            sheet.classList.add('landscape');
            btnL.classList.add('active-orient');
            btnP.classList.remove('active-orient');
        } else {
            styleTag.textContent = '@page { size: A4 portrait; margin: 12mm; }';
            sheet.classList.remove('landscape');
            btnP.classList.add('active-orient');
            btnL.classList.remove('active-orient');
        }
    }

    function closePdfPreview() {
        if (window.opener || window.history.length <= 1) {
            window.close();
        } else {
            window.history.back();
        }
    }

    <?php if ($autoPrint): ?>
    window.addEventListener('load', function () {
        setTimeout(function () { window.print(); }, 350);
    });
    <?php endif; ?>
    </script>
</body>
</html>
    <?php
    exit;
}
