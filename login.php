<?php
// SmartFuel Guard - Login Page
require_once __DIR__ . '/backend/modules/authentication.php';

// Start session
Auth::startSession();

// If already logged in, redirect to dashboard
if (isset($_SESSION['user_id'])) {
    header('Location: /dashboard/dashboard.html');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    
    if (Auth::login($email, $password)) {
        header('Location: /dashboard/dashboard.html');
        exit;
    } else {
        $error = 'Invalid email or password';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SmartFuel Guard - Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #081c33 0%, #0d2d50 100%);
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .login-card {
            background: white;
            border-radius: 20px;
            padding: 40px;
            width: 100%;
            max-width: 450px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.2);
        }
        .login-card h2 {
            color: #081c33;
            margin-bottom: 30px;
            text-align: center;
        }
        .btn-login {
            background-color: #081c33;
            border: none;
            width: 100%;
            padding: 12px;
        }
        .btn-login:hover {
            background-color: #0d2d50;
        }
    </style>
</head>
<body>
    <div class="login-card">
        <h2>🔋 SmartFuel Guard</h2>
        <h5 class="text-center mb-4">Fuel Monitoring System</h5>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" action="">
            <div class="mb-3">
                <label class="form-label">Email address</label>
                <input type="email" name="email" class="form-control" required placeholder="admin@smartfuelguard.com">
            </div>
            <div class="mb-3">
                <label class="form-label">Password</label>
                <input type="password" name="password" class="form-control" required placeholder="••••••••">
            </div>
            <button type="submit" class="btn btn-primary btn-login">Login</button>
        </form>
        <div class="text-center mt-3">
            <small class="text-muted">SmartFuel Guard v1.0 | IoT Fuel Monitoring</small>
        </div>
    </div>
</body>
</html>
