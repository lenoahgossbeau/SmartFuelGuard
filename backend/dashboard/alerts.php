<?php
// ============================================================
// SmartFuel Guard — dashboard/alerts.php
// Alert management: list, filter, and resolve alerts.
// Handles both page render (GET) and resolve action (POST).
// ============================================================

require_once __DIR__ . '/../modules/authentication.php';
require_once __DIR__ . '/../modules/send_alert.php';
require_once __DIR__ . '/../database/connection.php';

Auth::requireLogin();

$db          = Database::getInstance();
$alertEngine = new AlertEngine();
$message     = '';
$msgType     = 'success';

// ── Handle POST: resolve an alert ────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action  = $_POST['action']   ?? '';
    $alertId = (int) ($_POST['alert_id'] ?? 0);

    if ($action === 'resolve' && $alertId > 0) {
        if ($alertEngine->resolveAlert($alertId)) {
            $message = "Alert #$alertId marked as resolved.";
        } else {
            $message = "Failed to resolve alert #$alertId.";
            $msgType = 'danger';
        }
    }

    if ($action === 'resolve_all') {
        $db->query('UPDATE alerts SET is_resolved = 1 WHERE is_resolved = 0');
        $message = 'All active alerts have been resolved.';
    }
}

// ── Filters from GET params ───────────────────────────────────
$filterLevel    = $_GET['level']    ?? '';
$filterTank     = $_GET['tank_id']  ?? '';
$filterResolved = isset($_GET['show_resolved']) ? 1 : 0;
$page           = max(1, (int) ($_GET['page'] ?? 1));
$perPage        = 25;
$offset         = ($page - 1) * $perPage;

// Build WHERE clause
$where  = [];
$params = [];

if (!$filterResolved) {
    $where[]  = 'is_resolved = 0';
}
if ($filterLevel) {
    $where[]  = 'alert_level = ?';
    $params[] = $filterLevel;
}
if ($filterTank) {
    $where[]  = 'tank_id = ?';
    $params[] = $filterTank;
}

$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Total count for pagination
$countStmt = $db->prepare("SELECT COUNT(*) FROM alerts $whereSQL");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = (int) ceil($totalRows / $perPage);

// Fetch page
$listStmt = $db->prepare(
    "SELECT * FROM alerts $whereSQL
     ORDER BY FIELD(alert_level,'Emergency','Critical','Warning','Normal'), created_at DESC
     LIMIT $perPage OFFSET $offset"
);
$listStmt->execute($params);
$alerts = $listStmt->fetchAll();

// All distinct tank IDs for filter dropdown
$tankIds = $db->query('SELECT DISTINCT tank_id FROM iot ORDER BY tank_id')->fetchAll(PDO::FETCH_COLUMN);

// Alert level badge map
function levelBadge(string $level): string {
    return match ($level) {
        'Emergency' => 'danger',
        'Critical'  => 'danger',
        'Warning'   => 'warning',
        'Normal'    => 'success',
        default     => 'secondary',
    };
}
