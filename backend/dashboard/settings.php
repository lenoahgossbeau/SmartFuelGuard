<?php
// ============================================================
// SmartFuel Guard — dashboard/settings.php
// Admin-only: update alert thresholds & manage user accounts.
// ============================================================

require_once __DIR__ . '/../modules/authentication.php';
require_once __DIR__ . '/../modules/analyze_data.php';
require_once __DIR__ . '/../database/connection.php';

Auth::requireRole('admin');   // Only admins can change settings

$db       = Database::getInstance();
$analyzer = new FuelAnalyzer();
$message  = '';
$msgType  = 'success';

// ── Handle POST ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ── Update thresholds ─────────────────────────────────────
    if ($action === 'update_thresholds') {
        $fields = ['min_density','max_density','max_temperature','min_level','max_water','max_contaminant'];
        $new    = [];
        $errors = [];

        foreach ($fields as $f) {
            $val = $_POST[$f] ?? '';
            if (!is_numeric($val)) {
                $errors[] = "Invalid value for $f";
            } else {
                $new[$f] = (float) $val;
            }
        }

        if ($new['min_density'] >= $new['max_density']) {
            $errors[] = 'min_density must be less than max_density';
        }

        if (empty($errors)) {
            if ($analyzer->updateThresholds($new)) {
                $message = 'Thresholds updated successfully.';
            } else {
                $message = 'Failed to update thresholds.';
                $msgType = 'danger';
            }
        } else {
            $message = implode(' | ', $errors);
            $msgType = 'danger';
        }
    }

    // ── Add new user ──────────────────────────────────────────
    if ($action === 'add_user') {
        $fullname = trim($_POST['fullname'] ?? '');
        $email    = trim($_POST['email']    ?? '');
        $password = $_POST['password']      ?? '';
        $role     = $_POST['role']          ?? 'operator';

        if (!$fullname || !$email || !$password) {
            $message = 'All user fields are required.';
            $msgType = 'danger';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Invalid email address.';
            $msgType = 'danger';
        } elseif (strlen($password) < 8) {
            $message = 'Password must be at least 8 characters.';
            $msgType = 'danger';
        } else {
            try {
                $stmt = $db->prepare(
                    'INSERT INTO users (fullname, email, password, role) VALUES (?, ?, ?, ?)'
                );
                $stmt->execute([$fullname, $email, password_hash($password, PASSWORD_BCRYPT, ['cost'=>12]), $role]);
                $message = "User '$fullname' created successfully.";
            } catch (PDOException $e) {
                $message = 'Email already exists or DB error.';
                $msgType = 'danger';
                error_log('[SmartFuelGuard] add_user error: ' . $e->getMessage());
            }
        }
    }

    // ── Delete user ───────────────────────────────────────────
    if ($action === 'delete_user') {
        $userId      = (int) ($_POST['user_id'] ?? 0);
        $currentUser = Auth::user();

        if ($userId === (int) $currentUser['user_id']) {
            $message = 'You cannot delete your own account.';
            $msgType = 'danger';
        } else {
            $db->prepare('DELETE FROM users WHERE user_id = ?')->execute([$userId]);
            $message = 'User deleted.';
        }
    }
}

// ── Load current data ─────────────────────────────────────────
$thresholds = $analyzer->getThresholds();
$users      = $db->query('SELECT user_id, fullname, email, role, created_at FROM users ORDER BY created_at DESC')->fetchAll();
