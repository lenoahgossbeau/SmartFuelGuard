<?php
// ============================================================
// SmartFuel Guard — modules/analyze_data.php
// Fuel quality analysis engine — applies threshold rules
// and returns a status string.
// ============================================================

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../database/connection.php';

class FuelAnalyzer
{
    private array $thresholds;

    public function __construct()
    {
        $this->thresholds = $this->loadThresholds();
    }

    /**
     * Load thresholds from DB; fall back to config constants.
     */
    private function loadThresholds(): array
    {
        try {
            $db   = Database::getInstance();
            $row  = $db->query('SELECT * FROM thresholds ORDER BY id DESC LIMIT 1')->fetch();

            if ($row) {
                return $row;
            }
        } catch (PDOException $e) {
            error_log('[SmartFuelGuard] Could not load thresholds: ' . $e->getMessage());
        }

        return [
            'min_density'     => DEFAULT_MIN_DENSITY,
            'max_density'     => DEFAULT_MAX_DENSITY,
            'max_temperature' => DEFAULT_MAX_TEMP,
            'min_level'       => DEFAULT_MIN_LEVEL,
            'max_water'       => DEFAULT_MAX_WATER,
            'max_contaminant' => DEFAULT_MAX_CONTAMINANT,
        ];
    }

    /**
     * Core analysis logic.
     * Returns a status string: 'Normal' | 'Low Fuel' | 'Empty' |
     *                          'Water Detected' | 'Contaminated' |
     *                          'High Temperature' | 'Suspicious Density' | 'Critical'
     */
    public function determineStatus(
        float $density,
        float $temperature,
        float $level,
        float $water,
        float $contaminant
    ): string {
        $t = $this->thresholds;

        // Empty tank — highest priority check
        if ($level <= 0) {
            return 'Empty';
        }

        // Collect all active issues
        $issues = [];

        if ($water > $t['max_water'])                                        $issues[] = 'Water Detected';
        if ($contaminant > $t['max_contaminant'])                            $issues[] = 'Contaminated';
        if ($density < $t['min_density'] || $density > $t['max_density'])    $issues[] = 'Suspicious Density';
        if ($temperature > $t['max_temperature'])                            $issues[] = 'High Temperature';
        if ($level < $t['min_level'])                                        $issues[] = 'Low Fuel';

        if (count($issues) > 1) return 'Critical';   // Multiple simultaneous issues
        if (count($issues) === 1) return $issues[0];

        return 'Normal';
    }

    /**
     * Determine alert level from a status string.
     */
    public function resolveAlertLevel(string $status): string
    {
        return match ($status) {
            'Normal'             => 'Normal',
            'Low Fuel'           => 'Warning',
            'High Temperature'   => 'Warning',
            'Suspicious Density' => 'Warning',
            'Water Detected'     => 'Critical',
            'Contaminated'       => 'Critical',
            'Empty'              => 'Emergency',
            'Critical'           => 'Emergency',
            default              => 'Warning',
        };
    }

    /**
     * Return raw thresholds (for display in settings).
     */
    public function getThresholds(): array
    {
        return $this->thresholds;
    }

    /**
     * Update thresholds in the DB.
     */
    public function updateThresholds(array $new): bool
    {
        $db   = Database::getInstance();
        $stmt = $db->prepare(
            'UPDATE thresholds SET
                min_density     = :min_density,
                max_density     = :max_density,
                max_temperature = :max_temperature,
                min_level       = :min_level,
                max_water       = :max_water,
                max_contaminant = :max_contaminant
             WHERE id = (SELECT id FROM (SELECT id FROM thresholds ORDER BY id DESC LIMIT 1) t)'
        );

        return $stmt->execute([
            ':min_density'     => (float) $new['min_density'],
            ':max_density'     => (float) $new['max_density'],
            ':max_temperature' => (float) $new['max_temperature'],
            ':min_level'       => (float) $new['min_level'],
            ':max_water'       => (float) $new['max_water'],
            ':max_contaminant' => (float) $new['max_contaminant'],
        ]);
    }
}
