<?php
// ============================================================
// SmartFuel Guard — dashboard/dashboard_data.php
// JSON API — supplies all KPI and table data to the dashboard.
// Called via AJAX / fetch from the dashboard page.
// ============================================================

require_once __DIR__ . '/../modules/authentication.php';
require_once __DIR__ . '/../database/connection.php';

Auth::requireLogin();
header('Content-Type: application/json');

$db = Database::getInstance();

// ── Latest reading per tank ───────────────────────────────────
$latestPerTank = $db->query(
    'SELECT i.*
     FROM iot i
     INNER JOIN (
         SELECT tank_id, MAX(SN) AS max_sn
         FROM iot
         GROUP BY tank_id
     ) latest ON i.tank_id = latest.tank_id AND i.SN = latest.max_sn
     ORDER BY i.tank_id'
)->fetchAll();

// ── KPI counters ─────────────────────────────────────────────
$normalCount = $criticalCount = $emptyCount = 0;

foreach ($latestPerTank as &$row) {
    // Status counters
    if ($row['status'] === 'Normal') $normalCount++;
    if ($row['status'] === 'Empty')  $emptyCount++;
    if (in_array($row['status'], ['Critical', 'Water Detected', 'Contaminated', 'Suspicious Density'])) {
        $criticalCount++;
    }

    // Level color
    $level = (float) $row['level'];
    if ($level <= 0)      $row['level_color'] = 'dark';
    elseif ($level < 10)  $row['level_color'] = 'danger';
    elseif ($level < 25)  $row['level_color'] = 'warning';
    else                  $row['level_color'] = 'success';

    // Status badge
    $row['status_badge'] = match ($row['status']) {
        'Normal'             => 'success',
        'Low Fuel'           => 'warning',
        'High Temperature'   => 'warning',
        'Suspicious Density' => 'warning',
        'Water Detected'     => 'danger',
        'Contaminated'       => 'danger',
        'Empty'              => 'dark',
        'Critical'           => 'danger',
        default              => 'secondary',
    };
}
unset($row);

// ── Active alerts (unresolved, severity-ordered) ─────────────
$alertRows = $db->query(
    "SELECT alert_id, tank_id, alert_type, alert_message, alert_level, created_at
     FROM alerts
     WHERE is_resolved = 0
     ORDER BY FIELD(alert_level,'Emergency','Critical','Warning','Normal'), created_at DESC
     LIMIT 20"
)->fetchAll();

$activeAlerts = (int) $db->query('SELECT COUNT(*) FROM alerts WHERE is_resolved = 0')->fetchColumn();
$lastUpdate   = $db->query('SELECT created_at FROM iot ORDER BY SN DESC LIMIT 1')->fetchColumn();

echo json_encode([
    'kpis' => [
        'total_tanks'    => count($latestPerTank),
        'normal_tanks'   => $normalCount,
        'critical_tanks' => $criticalCount,
        'empty_tanks'    => $emptyCount,
        'active_alerts'  => $activeAlerts,
        'last_update'    => $lastUpdate ?: 'No data yet',
    ],
    'tanks'  => $latestPerTank,
    'alerts' => $alertRows,
]);
