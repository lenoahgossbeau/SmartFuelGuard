<?php
// ============================================================
// SmartFuel Guard — modules/insert_data.php
// Receives IoT sensor data, validates it, stores it,
// then triggers analysis and alerting.
//
// Expected POST fields (JSON body or form-data):
//   tank_id, type, density, temperature, level, water, contaminant
// ============================================================

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../database/connection.php';
require_once __DIR__ . '/analyze_data.php';
require_once __DIR__ . '/send_alert.php';

header('Content-Type: application/json');

// ── 1. Accept input ─────────────────────────────────────────
$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

// Fall back to $_POST if not JSON
if (!$data) {
    $data = $_POST;
}

// ── 2. Validate ─────────────────────────────────────────────
$errors = [];

$required = ['tank_id', 'type', 'density', 'temperature', 'level', 'water', 'contaminant'];
foreach ($required as $field) {
    if (!isset($data[$field]) || $data[$field] === '') {
        $errors[] = "Missing required field: $field";
    }
}

if (empty($errors)) {
    $tank_id     = trim($data['tank_id']);
    $type        = trim($data['type']);
    $density     = (float) $data['density'];
    $temperature = (float) $data['temperature'];
    $level       = (float) $data['level'];
    $water       = (float) $data['water'];
    $contaminant = (float) $data['contaminant'];

    // Range sanity checks
    if ($density < 0 || $density > 2000)       $errors[] = 'Density value out of range (0–2000 kg/m³)';
    if ($temperature < -50 || $temperature > 200) $errors[] = 'Temperature out of range (−50 to 200 °C)';
    if ($level < 0 || $level > 100)            $errors[] = 'Level must be 0–100 %';
    if ($water < 0 || $water > 100)            $errors[] = 'Water must be 0–100 %';
    if ($contaminant < 0 || $contaminant > 100) $errors[] = 'Contaminant must be 0–100 %';
}

if (!empty($errors)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'errors' => $errors]);
    exit;
}

// ── 3. Determine status via analysis engine ──────────────────
$analyzer = new FuelAnalyzer();
$status   = $analyzer->determineStatus($density, $temperature, $level, $water, $contaminant);

// ── 4. Insert into DB ────────────────────────────────────────
try {
    $db   = Database::getInstance();
    $stmt = $db->prepare(
        'INSERT INTO iot (tank_id, type, density, temperature, level, water, contaminant, status)
         VALUES (:tank_id, :type, :density, :temperature, :level, :water, :contaminant, :status)'
    );

    $stmt->execute([
        ':tank_id'     => $tank_id,
        ':type'        => $type,
        ':density'     => $density,
        ':temperature' => $temperature,
        ':level'       => $level,
        ':water'       => $water,
        ':contaminant' => $contaminant,
        ':status'      => $status,
    ]);

    $newSN = $db->lastInsertId();

    // ── 5. Generate alerts if needed ─────────────────────────
    $alertEngine = new AlertEngine();
    $alertEngine->evaluate($tank_id, $type, $density, $temperature, $level, $water, $contaminant, $status);

    echo json_encode([
        'success' => true,
        'message' => 'Sensor data recorded successfully.',
        'SN'      => $newSN,
        'status'  => $status,
    ]);

} catch (PDOException $e) {
    error_log('[SmartFuelGuard] insert_data error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to save sensor data.']);
}
