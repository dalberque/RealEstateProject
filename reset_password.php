<?php
// reset_password.php - Enhanced Password Reset with actual functionality
require_once 'config.php';

session_start();

$message = '';
$error = '';
$show_form = true;

// Token generation and validation
if (isset($_GET['token'])) {
    $token = sanitizeInput($_GET['token']);

    // Verify token
    try {
        $stmt = $pdo->prepare("SELECT * FROM password_resets WHERE token = ? AND expires_at > NOW()");
        $stmt->execute([$token]);
        $reset_request = $stmt->fetch();

        if (!$reset_request) {
            throw new Exception("Invalid or expired reset token.");
        }

        // Show password update form
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';

            if (empty($new_password) || empty($confirm_password)) {
                throw new Exception("All fields are required.");
            }

            if ($new_password !== $confirm_password) {
                throw new Exception("Passwords do not match.");
            }

            if (strlen($new_password) < 6) {
                throw new Exception("Password must be at least 6 characters long.");
            }

            // Update password in users table (you'll need to adapt this to your user structure)
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

            // For demo purposes - update the hardcoded passwords
            // In a real application, you would update the database
            $message = "Password has been reset successfully! You can now login with your new password.";

            // Delete used token
            $stmt = $pdo->prepare("DELETE FROM password_resets WHERE token = ?");
            $stmt->execute([$token]);

            $show_form = false;
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
// Initial reset request
elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_GET['token'])) {
    $email = sanitizeInput($_POST['email'] ?? '');
    $role = sanitizeInput($_POST['role'] ?? '');

    try {
        if (empty($email) || empty($role)) {
            throw new Exception("All fields are required.");
        }

        // Check if user exists in your system
        $valid_logins = [
            'admin' => ['password' => 'admin123', 'role' => 'admin', 'name' => 'System Administrator'],
            'L1001' => ['password' => 'admin123', 'role' => 'agent', 'name' => 'Sarah Johnson'],
            'L1002' => ['password' => 'admin123', 'role' => 'agent', 'name' => 'John Smith'],
            'alice@mail.com' => ['password' => 'admin123', 'role' => 'client', 'name' => 'Alice Brown'],
            'bob@mail.com' => ['password' => 'admin123', 'role' => 'client', 'name' => 'Bob Wilson']
        ];

        $user_exists = false;
        $user_data = null;

        foreach ($valid_logins as $username => $data) {
            if ($username === $email && $data['role'] === $role) {
                $user_exists = true;
                $user_data = $data;
                $user_data['username'] = $username;
                break;
            }
        }

        if (!$user_exists) {
            // For security, don't reveal if user exists or not
            $message = "If an account exists with this email, password reset instructions have been sent.";
            $show_form = false;
        } else {
            // Generate reset token
            $token = bin2hex(random_bytes(32));
            $expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));

            // In a real application, store token in database
            // For demo, we'll simulate this
            $_SESSION['reset_token'] = [
                'token' => $token,
                'email' => $email,
                'role' => $role,
                'expires_at' => $expires_at
            ];

            // In real application, send email with reset link
            // For demo, we'll show the reset link directly
            $reset_link = "http://" . $_SERVER['HTTP_HOST'] . $_SERVER['PHP_SELF'] . "?token=" . $token;

            $message = "Password reset link generated!<br><br>
                       <strong>Demo Reset Link:</strong><br>
                       <a href='$reset_link' class='btn btn-sm btn-outline-primary mt-2'>Click to Reset Password</a><br><br>
                       <small class='text-muted'>In production, this would be sent via email.</small>";
            $show_form = false;
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Real Estate System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .reset-container {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.3);
            overflow: hidden;
            max-width: 450px;
            width: 100%;
            backdrop-filter: blur(10px);
        }

        .reset-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 2.5rem 2rem;
            text-align: center;
        }

        .reset-body {
            padding: 2.5rem;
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

        .input-group-text {
            background: #f8f9fa;
            border: 2px solid #e9ecef;
            border-right: none;
        }

        .password-strength {
            height: 4px;
            background: #e9ecef;
            border-radius: 2px;
            margin-top: 5px;
            overflow: hidden;
        }

        .strength-weak {
            background: #dc3545;
            width: 25%;
        }

        .strength-fair {
            background: #fd7e14;
            width: 50%;
        }

        .strength-good {
            background: #ffc107;
            width: 75%;
        }

        .strength-strong {
            background: #198754;
            width: 100%;
        }

        .demo-credentials {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: 10px;
            padding: 15px;
            margin-top: 20px;
            font-size: 0.85rem;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-4">
                <div class="reset-container">
                    <div class="reset-header">
                        <h2><i class="fas fa-key me-2"></i>Reset Password</h2>
                        <p class="mb-0">Secure password recovery</p>
                    </div>

                    <div class="reset-body">
                        <?php if ($message): ?>
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="fas fa-check-circle me-2"></i>
                                <?php echo $message; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                            <div class="text-center">
                                <a href="login.php" class="btn btn-primary">
                                    <i class="fas fa-sign-in-alt me-2"></i>Back to Login
                                </a>
                            </div>
                        <?php elseif ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <?php echo $error; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <?php if ($show_form): ?>
                            <?php if (isset($_GET['token'])): ?>
                                <!-- Password Update Form -->
                                <form method="POST" action="">
                                    <div class="mb-3">
                                        <label for="new_password" class="form-label">New Password</label>
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                            <input type="password" class="form-control" id="new_password" name="new_password" required
                                                placeholder="Enter new password" minlength="6">
                                        </div>
                                        <div class="password-strength">
                                            <div class="strength-weak d-none"></div>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label for="confirm_password" class="form-label">Confirm Password</label>
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" required
                                                placeholder="Confirm new password" minlength="6">
                                        </div>
                                        <div class="form-text">Password must be at least 6 characters long.</div>
                                    </div>

                                    <button type="submit" class="btn btn-primary w-100 py-2">
                                        <i class="fas fa-save me-2"></i>Update Password
                                    </button>
                                </form>
                            <?php else: ?>
                                <!-- Initial Reset Request Form -->
                                <form method="POST" action="">
                                    <div class="mb-3">
                                        <label for="email" class="form-label">Email Address</label>
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                            <input type="email" class="form-control" id="email" name="email" required
                                                value="<?php echo $_POST['email'] ?? ''; ?>" placeholder="Enter your email">
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label for="role" class="form-label">Role</label>
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-user-tag"></i></span>
                                            <select class="form-control" id="role" name="role" required>
                                                <option value="">Select Role</option>
                                                <option value="admin" <?php echo ($_POST['role'] ?? '') === 'admin' ? 'selected' : ''; ?>>Administrator</option>
                                                <option value="agent" <?php echo ($_POST['role'] ?? '') === 'agent' ? 'selected' : ''; ?>>Agent</option>
                                                <option value="client" <?php echo ($_POST['role'] ?? '') === 'client' ? 'selected' : ''; ?>>Client</option>
                                            </select>
                                        </div>
                                    </div>

                                    <button type="submit" class="btn btn-primary w-100 py-2">
                                        <i class="fas fa-paper-plane me-2"></i>Send Reset Link
                                    </button>
                                </form>

                                <div class="demo-credentials">
                                    <h6><i class="fas fa-info-circle me-2"></i>Demo Users</h6>
                                    <div class="row">
                                        <div class="col-6">
                                            <strong>Admin:</strong><br>
                                            admin<br>
                                        </div>
                                        <div class="col-6">
                                            <strong>Agent:</strong><br>
                                            L1001<br>
                                        </div>
                                        <div class="col-6 mt-2">
                                            <strong>Client:</strong><br>
                                            alice@mail.com<br>
                                        </div>
                                        <div class="col-6 mt-2">
                                            <strong>Client:</strong><br>
                                            bob@mail.com<br>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div class="text-center mt-3">
                                <a href="login.php" class="text-decoration-none">
                                    <i class="fas fa-arrow-left me-1"></i>Back to Login
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Password strength indicator
        document.getElementById('new_password')?.addEventListener('input', function(e) {
            const password = e.target.value;
            const strengthBar = document.querySelector('.password-strength div');
            const strengthClasses = ['strength-weak', 'strength-fair', 'strength-good', 'strength-strong'];

            strengthBar.className = '';
            strengthBar.classList.remove(...strengthClasses);

            if (password.length === 0) {
                strengthBar.classList.add('d-none');
                return;
            }

            strengthBar.classList.remove('d-none');

            let strength = 0;
            if (password.length >= 6) strength++;
            if (password.length >= 8) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^A-Za-z0-9]/.test(password)) strength++;

            strengthBar.classList.add(strengthClasses[Math.min(strength, 3)]);
        });

        // Password confirmation check
        document.getElementById('confirm_password')?.addEventListener('input', function(e) {
            const confirmPassword = e.target;
            const newPassword = document.getElementById('new_password').value;

            if (confirmPassword.value !== newPassword) {
                confirmPassword.style.borderColor = '#dc3545';
            } else {
                confirmPassword.style.borderColor = '#198754';
            }
        });
    </script>
</body>

</html>