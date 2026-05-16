<?php
// ============================================================
// SmartFuel Guard — modules/send_alert.php
// Alert generation engine: writes to DB, sends email via
// PHPMailer (or native mail() as fallback).
// ============================================================

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../database/connection.php';
require_once __DIR__ . '/analyze_data.php';

class AlertEngine
{
    private FuelAnalyzer $analyzer;

    public function __construct()
    {
        $this->analyzer = new FuelAnalyzer();
    }

    /**
     * Evaluate sensor readings and trigger appropriate alerts.
     */
    public function evaluate(
        string $tank_id,
        string $type,
        float  $density,
        float  $temperature,
        float  $level,
        float  $water,
        float  $contaminant,
        string $status
    ): void {
        // No alerts for normal tanks
        if ($status === 'Normal') return;

        $alertLevel = $this->analyzer->resolveAlertLevel($status);
        $alerts     = $this->buildAlerts($tank_id, $type, $density, $temperature, $level, $water, $contaminant, $status);

        foreach ($alerts as $alert) {
            $this->storeAlert($tank_id, $alert['type'], $alert['message'], $alertLevel);
        }

        // Send one summary email for all issues on this reading
        if (!empty($alerts)) {
            $this->sendEmailNotification($tank_id, $type, $density, $temperature, $level, $water, $contaminant, $status, $alertLevel);
        }
    }

    /**
     * Build an array of alert records based on which thresholds are breached.
     */
    private function buildAlerts(
        string $tank_id,
        string $type,
        float  $density,
        float  $temperature,
        float  $level,
        float  $water,
        float  $contaminant,
        string $status
    ): array {
        $t      = $this->analyzer->getThresholds();
        $alerts = [];

        if ($level <= 0) {
            $alerts[] = [
                'type'    => 'Empty Tank',
                'message' => "Tank $tank_id ($type) is EMPTY. Immediate refueling required.",
            ];
            return $alerts; // Empty overrides all others
        }

        if ($water > $t['max_water']) {
            $alerts[] = [
                'type'    => 'Water Contamination',
                'message' => "Water detected in tank $tank_id ($type). Water level: {$water}% (threshold: {$t['max_water']}%).",
            ];
        }

        if ($contaminant > $t['max_contaminant']) {
            $alerts[] = [
                'type'    => 'High Contaminant',
                'message' => "High contaminant level in tank $tank_id ($type): {$contaminant}% (threshold: {$t['max_contaminant']}%).",
            ];
        }

        if ($density < $t['min_density'] || $density > $t['max_density']) {
            $alerts[] = [
                'type'    => 'Suspicious Density',
                'message' => "Abnormal fuel density in tank $tank_id ($type): {$density} kg/m³ (normal: {$t['min_density']}–{$t['max_density']} kg/m³). Possible adulteration.",
            ];
        }

        if ($temperature > $t['max_temperature']) {
            $alerts[] = [
                'type'    => 'High Temperature',
                'message' => "High temperature in tank $tank_id ($type): {$temperature}°C (threshold: {$t['max_temperature']}°C).",
            ];
        }

        if ($level < $t['min_level']) {
            $alerts[] = [
                'type'    => 'Low Fuel',
                'message' => "Fuel level critically low in tank $tank_id ($type): {$level}% (minimum: {$t['min_level']}%).",
            ];
        }

        return $alerts;
    }

    /**
     * Persist an alert record in the DB.
     * Avoids duplicate unresolved alerts of the same type for the same tank.
     */
    private function storeAlert(string $tank_id, string $alertType, string $message, string $level): void
    {
        try {
            $db = Database::getInstance();

            // Check if the same unresolved alert already exists
            $check = $db->prepare(
                'SELECT alert_id FROM alerts
                 WHERE tank_id = ? AND alert_type = ? AND is_resolved = 0
                 LIMIT 1'
            );
            $check->execute([$tank_id, $alertType]);

            if ($check->fetch()) {
                return; // Already have an open alert of this type — skip
            }

            $stmt = $db->prepare(
                'INSERT INTO alerts (tank_id, alert_type, alert_message, alert_level)
                 VALUES (:tank_id, :alert_type, :alert_message, :alert_level)'
            );
            $stmt->execute([
                ':tank_id'       => $tank_id,
                ':alert_type'    => $alertType,
                ':alert_message' => $message,
                ':alert_level'   => $level,
            ]);
        } catch (PDOException $e) {
            error_log('[SmartFuelGuard] storeAlert error: ' . $e->getMessage());
        }
    }

    /**
     * Send email notification.
     * Uses PHPMailer if available, falls back to mail().
     */
    private function sendEmailNotification(
        string $tank_id,
        string $type,
        float  $density,
        float  $temperature,
        float  $level,
        float  $water,
        float  $contaminant,
        string $status,
        string $alertLevel
    ): void {
        $subject = "[SmartFuel Guard] $alertLevel Fuel Alert — Tank $tank_id";

        $waterFlag = $water > 0.01 ? 'YES' : 'NO';
        $body = "
SmartFuel Guard — Automated Alert
====================================
Tank ID      : $tank_id
Fuel Type    : $type
Density      : {$density} kg/m³
Temperature  : {$temperature} °C
Fuel Level   : {$level} %
Water Present: $waterFlag ({$water}%)
Contaminant  : {$contaminant} %
Status       : $status
Alert Level  : $alertLevel
Timestamp    : " . date('Y-m-d H:i:s') . "
====================================
Recommended Action:
" . $this->getRecommendedAction($status) . "

-- SmartFuel Guard System
";

        $recipients = array_map('trim', explode(',', MAIL_RECIPIENTS));

        // Use PHPMailer if loaded; otherwise fall back to native mail()
        if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
            $this->sendViaPHPMailer($recipients, $subject, $body);
        } else {
            foreach ($recipients as $to) {
                mail($to, $subject, $body, "From: " . MAIL_FROM_NAME . " <" . MAIL_FROM . ">");
            }
        }
    }

    /**
     * PHPMailer sender.
     */
    private function sendViaPHPMailer(array $recipients, string $subject, string $body): void
    {
        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = MAIL_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = MAIL_USERNAME;
            $mail->Password   = MAIL_PASSWORD;
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = MAIL_PORT;

            $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
            foreach ($recipients as $to) {
                $mail->addAddress($to);
            }

            $mail->Subject = $subject;
            $mail->Body    = $body;
            $mail->send();
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            error_log('[SmartFuelGuard] PHPMailer error: ' . $e->getMessage());
        }
    }

    /**
     * Human-readable recommended action per status.
     */
    private function getRecommendedAction(string $status): string
    {
        return match ($status) {
            'Empty'              => 'Immediate refueling required. Tank is empty.',
            'Water Detected'     => 'Stop using fuel from this tank. Drain and inspect immediately.',
            'Contaminated'       => 'Quarantine the fuel batch. Run laboratory analysis before use.',
            'Suspicious Density' => 'Suspect adulterated fuel. Verify supplier and run density test.',
            'Low Fuel'           => 'Schedule refueling as soon as possible.',
            'High Temperature'   => 'Check tank cooling and ventilation. Reduce ambient heat exposure.',
            'Critical'           => 'Multiple issues detected. Immediate inspection and intervention required.',
            default              => 'Inspect the tank and review sensor data.',
        };
    }

    /**
     * Mark an alert as resolved.
     */
    public function resolveAlert(int $alertId): bool
    {
        $db   = Database::getInstance();
        $stmt = $db->prepare('UPDATE alerts SET is_resolved = 1 WHERE alert_id = ?');
        return $stmt->execute([$alertId]);
    }

    /**
     * Auto-resolve alerts for a tank when a new Normal reading arrives.
     */
    public function autoResolveForTank(string $tank_id): void
    {
        $db   = Database::getInstance();
        $stmt = $db->prepare('UPDATE alerts SET is_resolved = 1 WHERE tank_id = ? AND is_resolved = 0');
        $stmt->execute([$tank_id]);
    }
}
