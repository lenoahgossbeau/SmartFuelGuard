<?php
// ============================================================
// SmartFuel Guard — dashboard/reports.php
// Historical sensor data: filter, paginate, export to CSV.
// ============================================================

require_once __DIR__ . '/../modules/authentication.php';
require_once __DIR__ . '/../database/connection.php';

Auth::requireLogin();

$db = Database::getInstance();

// ── Filter parameters ─────────────────────────────────────────────
$filterTank   = $_GET['tank_id']    ?? '';
$filterStatus = $_GET['status']     ?? '';
$filterFrom   = $_GET['date_from']  ?? date('Y-m-d', strtotime('-7 days'));
$filterTo     = $_GET['date_to']    ?? date('Y-m-d');
$export       = $_GET['export']     ?? '';
$page         = max(1, (int) ($_GET['page'] ?? 1));
$perPage      = 50;
$offset       = ($page - 1) * $perPage;

// ── Build query ───────────────────────────────────────────────
$where  = ['DATE(created_at) BETWEEN ? AND ?'];
$params = [$filterFrom, $filterTo];

if ($filterTank) {
    $where[]  = 'tank_id = ?';
    $params[] = $filterTank;
}
if ($filterStatus) {
    $where[]  = 'status = ?';
    $params[] = $filterStatus;
}

$whereSQL = 'WHERE ' . implode(' AND ', $where);

// ── CSV export ────────────────────────────────────────────────
if ($export === 'csv') {
    $stmt = $db->prepare("SELECT * FROM iot $whereSQL ORDER BY SN DESC");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="smartfuel_report_' . date('Ymd_His') . '.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['SN', 'Tank ID', 'Fuel Type', 'Density (kg/m³)', 'Temperature (°C)', 'Level (%)', 'Water (%)', 'Contaminant (%)', 'Status', 'Timestamp']);

    foreach ($rows as $row) {
        fputcsv($out, [
            $row['SN'], $row['tank_id'], $row['type'],
            $row['density'], $row['temperature'], $row['level'],
            $row['water'], $row['contaminant'], $row['status'], $row['created_at'],
        ]);
    }

    fclose($out);
    exit;
}

// ── Paginated listing ─────────────────────────────────────────
$countStmt = $db->prepare("SELECT COUNT(*) FROM iot $whereSQL");
$countStmt->execute($params);
$totalRows  = (int) $countStmt->fetchColumn();
$totalPages = (int) ceil($totalRows / $perPage);

$dataStmt = $db->prepare("SELECT * FROM iot $whereSQL ORDER BY SN DESC LIMIT $perPage OFFSET $offset");
$dataStmt->execute($params);
$readings = $dataStmt->fetchAll();

// ── Summary stats for the filtered set ───────────────────────
$statsStmt = $db->prepare(
    "SELECT
        COUNT(*)                  AS total_readings,
        AVG(density)              AS avg_density,
        AVG(temperature)          AS avg_temperature,
        AVG(level)                AS avg_level,
        SUM(CASE WHEN status != 'Normal' THEN 1 ELSE 0 END) AS abnormal_count
     FROM iot $whereSQL"
);
$statsStmt->execute($params);
$stats = $statsStmt->fetch();

// Distinct options for filter dropdowns
$tankIds  = $db->query('SELECT DISTINCT tank_id FROM iot ORDER BY tank_id')->fetchAll(PDO::FETCH_COLUMN);
$statuses = $db->query('SELECT DISTINCT status FROM iot ORDER BY status')->fetchAll(PDO::FETCH_COLUMN);
