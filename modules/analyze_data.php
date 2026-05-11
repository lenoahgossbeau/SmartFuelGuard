<?php

require_once __DIR . '/send_alert.php';

function analyzeReading(PDO $pdo, int $sn, string $tank_id, array $reading): array
{
        $thresholds = loadThresholds($pdo);
        $triggeredAlerts = [];
        if ($reading['level'] <= $thresholds['empty_level']) {
            $triggeredAlerts[] = [
                'type' => 'EMPTY_TANK',
                'level' => 'Emergency',
                'message' => "Tank {$tank_id} is EMPTY (level = {$reading['level']}%). "
                            . "Generator operation is at immediate risk. Refill urgently."
            ];
        }
        elseif ($reading['level'] < $thresholds['min_level']) {
            $triggeredAlerts[] = [
                 'type' => 'LOW_FUEL',
                 'level' => 'Critical',
                 'message' => "Tank {$tank_id} fuel level is critically low ({$reading ['level']}%). "
                              ."Minimum threshold is {$thresholds['min-level']}%. Schedule refill immediately.",
                 ];
        }

        
        if ($reading['water'] > $thresholds['max_water']) {
            $triggeredAlerts[] = [
                'type' => 'WATER_CONTAMINATION',
                'level'=> 'Critical',
                'message' => "Water detected in tank {$tank_id}: {$reading['water']}%"
                           . "(threshold: {$thresholds['max_water']}%)."
                           . "Do NOT use this fuel. Drain and inspect the tank.",
            ];
        }

        if($reading['contaminant'] > $thresholds['max_contaminant']){
            $level = $reading['contaminant'] > ($thresholds['max_contaminant'] * 3)
                    ? 'Emergency'
                    : 'Critical';
            $triggeredAlerts[] = [
                'type' => 'HIGH_CONTAMINANT',
                'level' => $level,
                'message' => "Contaminant level in tank {$tank_id} is {$reading['contaminant']}% "
                           . "(threshold: {$thresholds['max_contaminant']}%. "
                           . "Fuel quality is unacceptable. Inspect and replace fuel.",
            ];
        }


        if ($reading['temperature'] > $thresholds['max_temperature']) { 
            $level = $reading['temperature'] > ($thresholds['max_temperature'] * 1.2)
                    ? 'Critical'
                    : 'Warning';
            $triggeredAlerts[] = [
                'type'  => 'HiGH_TEMPERATURE',
                'level'  =>  $level,
                'message' => "Temperature in tank {$tank_id} is {$reading['temperature']}°C "
                            ."(threshold: {$thresholds['max_temperature']}°C )."
                            ."Risk of fuel degrading or fire hazard. Check cooling.",
            ];
        }
        if (
            $reading['density'] < $thresholds['min_density']  ||
            $reading['density'] > $thresholds['max_density']
        ) {
            $midpoint  = ($thresholds['min_density'] + $thresholds['max_density']) / 2;
            $range = ($thresholds['max_density'] - $thresholds['min_density']) / 2;
            $deviation = abs($reading['density'] - $midpoint);
            $level = $deviation > ($range * 2) ? 'Critical' : 'Warning';
            $triggeredAlerts[] = [
                'type' => 'SUSPICIOUS_DENSITY',
                'level' => $level,
                'message' => "Density in tank {$tank} is {$reading['density']} kgm³."
                            . "Normal diesel range: {$thresholds['min_density']}-{$thresholds['max_density']}kgm³."
                            . "Possible adulteration (water/petrol mix) or wrong fuel type.",
            ];
        } 
       
        $status = determineStatus($reading, $thresholds, $thresholds, $triggeredAlerts);

        updateIotStatus($pdo, $sn, $status);

        $savedAlerts = [];
        foreach ($triggeredAlerts as $alert) {
           $alertId = savedAlert($pdo, $tank_id, $alert);
           if ($alertId !== null) {
               $savedAlerts[] = array_merge($alert, ['alert_id' => $alertId]);
               sendAlertEmail($pdo, $alertId, $tank_id, $reading, $alert);
           }
        }
        return [
                'status' => $status,
                'alerts' => $savedAlerts,
        ] ;  
}


function loadThrsholds(PDO $pdo): array
{
    $defaults = [
        'min_density' => 820.0,
        'max_density' => 860.0,
        'max_temperature' => 50.0,
        'min_level'  => 15.0,
        'empty_level'  => 2.0,
        'max_water'  => 0.5,
        'max_contaminant'  => 1.0,    
    ];

    try {
       $stmt = $pdo->query("SELECT * FROM thresholds ORDER BY id ASC LIMIT 1");
       $row = $stmt->fetch(PDO::FETCH_ASSOC);
       if($row) {
       return array_merge($defaults, array_intersect_key($row, $defaults));
       }
    } catch (PDOException $e) {
        error_log('[SmartFuel][analyze_data] Could not load thresholds: '. $e->getMessage());    
    }

    return $defaults;
}



function determineStatus(array $reading, array $thresholds, array $alerts): string
{
    $types = array_column($alerts, 'type');

    if (in_array('EMPTY_TANK', $types)) {
        return 'Empty';   
    }

    $isContaminated = (
    in_array('WATER_CONTAMINATION', $types) ||
    in_array('HIGH_CONTAMINATION', $types) ||
    in_array('SUSPICIOUS_DENSITY', $types) 
    );
    if ($isContaminated) {
        return 'Contaminated';
    }

    if(in_array('LOW_FUEL', $types)) {
       return 'Low Temprtature'; 
    }

    if(in_array('HIGHFUEL', $types)) {
       return 'High Temprtature'; 
    }

    return 'Normal';
}

function updateIotStatus(PDO $pdo, int $sn, string $status): void
{
    try{
        $stmt = $pdo->prepare("UPDATE iot SET status = :status WHERE SN = :sn");
        $stmt->execute([':status'=> $statud, ':sn' =>$sn]);
    } catch (PDOException $e) {
         error_log('[SmartFuel][analyze_data] COuld not update iot staus: ' . $e->getMessage());     
    }
}


function saveAlert(PDO $pdo, string $tank_id, array $alert): ?int
{
    try {
         $stmtDup = $pdo->prepare("
         SELECT alert_id FROM alerts
         WHERE tank_id = :tank_id
         AND alert_type = :type
         AND is_resolved = 0
         AND created_at >= (NOW () - INTERNAL 30 MINUTES)
         LIMIT 1

         ");
         $stmtDup->execute([':tank_id' => $tank_id, ':type' => $alert['type']]);

         if ($stmtDup->rowCount() > 0) {
             return null;
         }

         $stmtIns = $pdo->prepare("
              INSERT INTO alerts (tank_id, alert_type, alert_message, alert_level)
              VALUES ():tank_id, :type, :message, :level)
         ");

         $stmtIns->execute([
              ':tank_id' => $tank_id,
              ':type'  => $alert['type'],
              ':message' => $alert['message'],
              ':level'  => $alert['level']
         ]);

         return (int) $pdo->lastInsertid();
    } catch (PDOException $e) {
         erro_log('[SmartFuel][analyze_data] Could not save alert: '. $e->getMessage());
         return null;
    }
}