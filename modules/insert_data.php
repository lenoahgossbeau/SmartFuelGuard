<?php

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/D:/SmartFuel/database/connection.php';
require_once __DIR__ . '/analyze_data.php';

function respond(bool $success, string $message, array $extra=[]): void
{
    echo json_encode(array_merge(
        ['success' => $success, 'message' => $message],
        $extra
    ));
    exit;
}

if ($_SERVER['REQUEST_METHOD' !== 'POST']) {
    respond(false, 'Only POST requests are accepted.');
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

if (json_last_error()!== JSON_ERROR_NONE  || !is_array($data)) {
    $data - $POST;
}

if (empty($data))  {
    respond(false, 'Request body is empty or not valid JSON/ form data.');
}

$tank_id = isset($data['tank_id'])  ?trim($data['tank_id'])   :null;
$type = isset($data['type'])   ?trim($data['type'])  :'Diesel';
$density  =isset($data['density'])  ?$data['density']   :null;
$temperature  =isset($data['temperature'])  ?$data['temperature']   :null;
$level  =isset($data['level'])  ?$data['level']   :null;
$water  =isset($data['water'])  ?$data['water']   :null;
$contaminant  =isset($data['contaminant'])  ?$data['contaminant']   :null;

$errors = [];

if (empty($tank_id)) {
    $errors[] = 'tank_id is required.';
} elseif (!preg_match('/^[A-Za-z0-9\-_]{1,20}$/', $tank_id)) {
    $errors[] = 'tank_id contains invalid characters (allowed:A-Z, 0-9,dash,under score, max 20 chars).';
}

if (empty($type)) {
    $errors[] = 'type (fuel type) is required.';
} elseif (strlen($type) > 50) {
    $errors[] = 'type must not exceed 50 characters.';
}


$numericFields = [
    'density'  => ['value' => $density, 'min' => 700, 'max' => 1000, 'unit' => 'kgm³'],
    'temperature'  => ['value' => $temperature, 'min' => -10, 'max' => 150, 'unit' => '°C'],
    'level'  => ['value' => $level, 'min' => 0, 'max' => 100, 'unit' => '% '],
    'water'  => ['value' => $water, 'min' => 0, 'max' => 100, 'unit' => '%'],
    'contaminant'  => ['value' => $contaminant, 'min' => 0, 'max' => 100, 'unit' => '%'],   
];

foreach ($numericFields as $Field => $meta)  {
    if ($meta["value"] === null || $meta['value'] === '') {
        $errors[] = "{$field} is required";
        continue;
    }
    if (!is_numeric($meta['value'])){
        $errors[] = "{$field} must be a number.";
        continue;
    }
    $val = (float) $meta['value'];
    if($val < $meta['min'] || $val > $meta['max']) {
       $errors[] = "{$field} ({$val}) is outside the plausible range"
                 . "[{$meta['min']} - {$meta['max']} {$meta['unit']}]."
                 . "Reading rejected.";
    }
}
if (!empty($errors)) {
    respond(false, 'Validation failed. Reading was NOT stored.', ['errors' => $errors]);
}

$density = (float) $density;
$temperature = (float) $temperature;
$level = (float) $level;
$water = (float) $water;
$contaminant = (float) $contaminant;


try {
    $stmtCheck = $pdo -> prepare("SELECT tank_id from tanks WHERE tank_id = ? AND is_active = 1 LIMIT 1");
    $stmtCheck -> execute([$tank_id]);
    if ($stmtCheck->rowCount() === 0) {
    respond(false, "tank_id '{$tank_id}' does not exist or is inactive. Reading rejected.");
   }
} catch (PDOException $e) {
     error_log('[SmartFuel][insert_data] Tank check failed: ' . $e->getMessage());
     respond(false, 'Database error whilee verifying tank. Please try again later.');
}

$status ='Pending';

try {
    $sql = "INSERT INTO iot (tank_id, type, density, temperature, level, water, contaminant, status)
            VALUES(:tank_id, :type, :density, :temperature, :level, :water, :contaminant, :status)";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':tank_id'  => $tank_id,
        ':type'  => $type,
        ':density' => $density,
        ':temperature' => $temperature,
        ':level'  => $level,
        ':water'  => $water,
        ':contaminant'  => $contaminant,
        ':status'  => $status,
    ]);

    $sn = (int) $pdo->lastInsertId();

} catch (PDOException $e) {
   error_log('[SmartFuel][insert_data] Insert failed: ' . $e->getMessage());
   respond(false, 'Database error while storing sensor reading.');
}

try {
    $analysisResult = analyzeReading($pdo, $sn, $tank_id, [
         'density' => $density,
         'temperature' => $temperature,
         'level'  => $level,
         'water'  => $water,
         'contaminant'  => $contaminant,
         'type'  => $type,

    ]);
} catch (Throwable $e) {
    error_log('[SmartFuel][insert_data] Analysis engine error: '.$e->getMessage());
    $analysisResult = ['status' => 'Unknown', 'alerts' => [], 'error' => 'Analysis engine unavailable.'];
}

respond(true, 'Sensor reading stored and analysed successfully.', [
   'sn' => $sn,
   'tank_id' => $tank_id,
   'status' => $analysisResult['status'] ?? 'Unknown',
   'alerts' => $analysisResult['alerts'] ?? [],
]) ;