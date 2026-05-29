<?php
// ============================================================
// SmartFuel Guard — backend/dashboard/dashboard_data.php
// JSON API — supplies all KPI and table data to the dashboard.
// ============================================================

// Set JSON header FIRST before anything else
header('Content-Type: application/json');

// Convert PHP errors to JSON instead of HTML
set_error_handler(function ($errno, $errstr) {
    echo json_encode(['error' => "PHP Error [$errno]: $errstr"]);
    exit;
});

// Paths based on actual folder structure
require_once __DIR__ . '/../modules/authentication.php';
require_once __DIR__ . '/../../database/connection.php';

// Auth check — TEMPORARILY DISABLED FOR LOCAL ENVIRONMENT
/*
Auth::startSession();
if (!isset($_SESSION['user_id'])) { ... }
*/

try {
    if (!isset($pdo)) {
        throw new Exception("Database connection variable (\$pdo) is missing.");
    }

    // 1. Safe Query: Latest reading per tank
    $latestPerTank = [];
    $latestPerTankStmt = $pdo->query(
        'SELECT i.*
         FROM iot i
         INNER JOIN (
             SELECT tank_id, MAX(SN) AS max_sn
             FROM iot
             GROUP BY tank_id
         ) latest ON i.tank_id = latest.tank_id AND i.SN = latest.max_sn
         ORDER BY i.tank_id'
    );
    if ($latestPerTankStmt) {
        $latestPerTank = $latestPerTankStmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // KPI counters
    $normalCount = $criticalCount = $emptyCount = 0;

    if (!empty($latestPerTank)) {
        foreach ($latestPerTank as &$row) {
            if ($row['status'] === 'Normal') $normalCount++;
            if ($row['status'] === 'Empty')  $emptyCount++;
            if (in_array($row['status'], ['Critical', 'Water Detected', 'Contaminated', 'Suspicious Density'])) {
                $criticalCount++;
            }

            $level = (float) $row['level'];
            if ($level <= 0)      $row['level_color'] = 'dark';
            elseif ($level < 10)  $row['level_color'] = 'danger';
            elseif ($level < 25)  $row['level_color'] = 'warning';
            else                  $row['level_color'] = 'success';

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
    }

    // 2. FIXED Query: Switched created_at to resolved_at to match your SQL table definition
    $alertRows = [];
    $alertStmt = $pdo->query(
        "SELECT alert_id, tank_id, alert_type, alert_message, alert_level, resolved_at AS created_at
         FROM alerts
         WHERE is_resolved = 0
         ORDER BY FIELD(alert_level,'Emergency','Critical','Warning','Normal'), resolved_at DESC
         LIMIT 20"
    );
    if ($alertStmt) {
        $alertRows = $alertStmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // 3. Safe Query: Active alerts count
    $activeAlerts = 0;
    $activeAlertsStmt = $pdo->query('SELECT COUNT(*) FROM alerts WHERE is_resolved = 0');
    if ($activeAlertsStmt) {
        $activeAlerts = (int) $activeAlertsStmt->fetchColumn();
    }
    
    // 4. Safe Check: Avoid "Column not found" crash on empty IoT tables
    $lastUpdate = 'No data yet';
    $checkIotCount = $pdo->query('SELECT COUNT(*) FROM iot')->fetchColumn();
    
    if ((int)$checkIotCount > 0) {
        $lastUpdateStmt = $pdo->query('SELECT created_at FROM iot ORDER BY SN DESC LIMIT 1');
        if ($lastUpdateStmt) {
            $lastUpdate = $lastUpdateStmt->fetchColumn();
        }
    }

    // Send clean JSON output back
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

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}