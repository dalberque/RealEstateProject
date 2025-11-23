<?php
// login.php - Enhanced version with better security and UI
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'config.php';
require_once 'functions.php';

// Destroy any existing session and start fresh
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}
// Start fresh session (config.php may have started it, so check first)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$error = '';

if ($_POST) {
    $username = sanitizeInput($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = sanitizeInput($_POST['role'] ?? '');

    // Try database authentication first
    $loginResult = loginUser($username, $password, $role);
    
    if ($loginResult) {
        // Regenerate session ID for security
        session_regenerate_id(true);

        // Set session timeout (30 minutes)
        $_SESSION['expire_time'] = time() + 1800;
        $_SESSION['login_time'] = time();

        // Redirect to appropriate dashboard
        header('Location: ' . $role . '_dashboard.php');
        exit;
    } else {
        // Fallback to hardcoded authentication ONLY for admin
        if ($role === 'admin' && $username === 'admin' && $password === 'admin123') {
            // Regenerate session ID for security
            session_regenerate_id(true);

            // Set session variables - minimal information stored
            $_SESSION['logged_in'] = true;
            $_SESSION['user_id'] = 'admin';
            $_SESSION['username'] = 'admin';
            $_SESSION['role'] = 'admin';
            $_SESSION['name'] = 'System Administrator';
            $_SESSION['login_time'] = time();

            // Set session timeout (30 minutes)
            $_SESSION['expire_time'] = time() + 1800;

            // Redirect to admin dashboard
            header('Location: admin_dashboard.php');
            exit;
        } else {
            $error = "Invalid credentials. Please check your username, password, and role. For agents and clients, use your database credentials.";
        }
    }
}

// Redirect to dashboard if already logged in
if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    // Check if session has expired
    if (isset($_SESSION['expire_time']) && time() > $_SESSION['expire_time']) {
        session_destroy();
    } else {
        $role = $_SESSION['role'] ?? 'client';
        header('Location: ' . $role . '_dashboard.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html>

<head>
    <title>Login - Real Estate System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .login-container {
            max-width: 450px;
            width: 100%;
            margin: 0 auto;
        }

        .login-card {
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.3);
            border: none;
            border-radius: 20px;
            overflow: hidden;
            backdrop-filter: blur(10px);
            background: rgba(255, 255, 255, 0.95);
        }

        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 30px 20px;
            text-align: center;
            border-bottom: none;
        }

        .card-header h4 {
            font-weight: 600;
            margin: 0;
            color: white;
        }

        .card-body {
            padding: 40px;
        }

        .form-control {
            border-radius: 10px;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            border-radius: 10px;
            padding: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }

        .credential-box {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: 12px;
            padding: 20px;
            font-size: 0.85rem;
            border-left: 4px solid #667eea;
        }

        .credential-box h6 {
            color: #495057;
            font-weight: 600;
            margin-bottom: 15px;
        }

        .role-icon {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .input-group-icon {
            position: relative;
        }

        .input-group-icon .form-control {
            padding-left: 45px;
        }

        .input-group-icon i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
            z-index: 5;
        }

        .demo-section {
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #dee2e6;
        }

        .security-notice {
            font-size: 0.75rem;
            color: #6c757d;
            text-align: center;
            margin-top: 15px;
        }
    </style>
</head>

<body>
    <div class="login-container">
        <div class="login-card">
            <div class="card-header">
                <h4><i class="fas fa-home me-2"></i>Real Estate System</h4>
                <p class="mb-0 text-white-50">Secure Login Portal</p>
            </div>
            <div class="card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <div><?php echo htmlspecialchars($error); ?></div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <form method="post">
                    <div class="mb-3 input-group-icon">
                        <i class="fas fa-user"></i>
                        <input type="text" name="username" class="form-control" required
                            placeholder="Enter your username or email">
                    </div>
                    <div class="mb-3 input-group-icon">
                        <i class="fas fa-lock"></i>
                        <input type="password" name="password" class="form-control" required
                            placeholder="Enter your password">
                    </div>
                    <div class="mb-3 input-group-icon">
                        <i class="fas fa-user-tag"></i>
                        <select name="role" class="form-control" required>
                            <option value="">Select your role</option>
                            <option value="admin">Administrator</option>
                            <option value="agent">Real Estate Agent</option>
                            <option value="client">Client</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2">
                        <i class="fas fa-sign-in-alt me-2"></i>Login to Dashboard
                    </button>
                </form>

                <div class="demo-section">
                    <div class="credential-box">
                        <h6><i class="fas fa-key me-2"></i>Default Admin Credentials</h6>
                        <div class="text-center">
                            <div class="role-icon" style="margin: 0 auto 15px;">
                                <i class="fas fa-crown"></i>
                            </div>
                            <strong>Administrator</strong><br>
                            <small>Username: <code>admin</code></small><br>
                            <small>Password: <code>admin123</code></small>
                            <hr style="margin: 15px 0;">
                            <p class="mb-0" style="font-size: 0.8rem; color: #6c757d;">
                                <i class="fas fa-info-circle me-1"></i>
                                Agents and clients must use their database credentials (email/username and password from the system).
                            </p>
                        </div>
                    </div>
                </div>

                <div class="security-notice">
                    <i class="fas fa-shield-alt me-1"></i>
                    Your login details are secure and encrypted
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>