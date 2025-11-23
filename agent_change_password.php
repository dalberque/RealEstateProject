<?php
/**
 * agent_change_password.php
 * Allows agents to change their password after logging in
 */

require_once 'config.php';
require_once 'functions.php';

// Check authentication and agent role
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

try {
    checkAuth();
    if (!hasPermission('agent')) {
        throw new Exception("Agent privileges required.");
    }
} catch (Exception $e) {
    header('Location: login.php?error=' . urlencode($e->getMessage()));
    exit();
}

$message = $_SESSION['message'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Validation
    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $_SESSION['error'] = "All fields are required.";
        header('Location: agent_change_password.php');
        exit();
    }
    
    if ($new_password !== $confirm_password) {
        $_SESSION['error'] = "New password and confirmation do not match.";
        header('Location: agent_change_password.php');
        exit();
    }
    
    if (strlen($new_password) < 6) {
        $_SESSION['error'] = "New password must be at least 6 characters long.";
        header('Location: agent_change_password.php');
        exit();
    }
    
    try {
        $conn = getDBConnection();
        $user_id = $_SESSION['user_id'];
        $username = $_SESSION['username'] ?? '';
        
        // Verify current password from users table
        $stmt = $conn->prepare("SELECT password_hash FROM users WHERE user_id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            throw new Exception("User not found.");
        }
        
        $user = $result->fetch_assoc();
        $stmt->close();
        
        // Verify current password
        if (!password_verify($current_password, $user['password_hash'])) {
            $_SESSION['error'] = "Current password is incorrect.";
            header('Location: agent_change_password.php');
            exit();
        }
        
        // Hash new password
        $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
        
        // Update password in users table
        $stmt = $conn->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?");
        $stmt->bind_param("si", $new_password_hash, $user_id);
        
        if (!$stmt->execute()) {
            throw new Exception("Failed to update password: " . $stmt->error);
        }
        $stmt->close();
        
        // Also update password in agent table if it exists and we can find the agent
        try {
            // Get license_no from users table
            $stmt = $conn->prepare("SELECT license_no FROM users WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $user_data = $result->fetch_assoc();
            $stmt->close();
            
            if (!empty($user_data['license_no'])) {
                // Check if agent table has password column
                $colResult = $conn->query("SHOW COLUMNS FROM agent LIKE 'password'");
                if ($colResult && $colResult->num_rows > 0) {
                    // Update agent table password
                    $stmt = $conn->prepare("UPDATE agent SET password = ? WHERE license_no = ?");
                    $stmt->bind_param("ss", $new_password_hash, $user_data['license_no']);
                    $stmt->execute();
                    $stmt->close();
                }
                $colResult->close();
            }
        } catch (Exception $e) {
            // Log but don't fail - users table update is the primary one
            error_log("Could not update agent table password: " . $e->getMessage());
        }
        
        $_SESSION['message'] = "Password changed successfully!";
        header('Location: agent_change_password.php');
        exit();
        
    } catch (Exception $e) {
        $_SESSION['error'] = "Error changing password: " . $e->getMessage();
        header('Location: agent_change_password.php');
        exit();
    }
}

// Get agent info for display
$agent_name = htmlspecialchars($_SESSION['name'] ?? 'Agent');
$agent_email = htmlspecialchars($_SESSION['email'] ?? $_SESSION['username'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - Agent Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 2rem 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .password-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
            max-width: 600px;
            margin: 0 auto;
            overflow: hidden;
        }
        
        .password-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 2rem;
            text-align: center;
        }
        
        .password-body {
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
            padding: 12px 30px;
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
        
        .strength-weak { background: #dc3545; width: 25%; }
        .strength-fair { background: #fd7e14; width: 50%; }
        .strength-good { background: #ffc107; width: 75%; }
        .strength-strong { background: #198754; width: 100%; }
        
        .info-box {
            background: #f8f9fa;
            border-left: 4px solid #667eea;
            padding: 1rem;
            border-radius: 5px;
            margin-bottom: 1.5rem;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="password-container">
            <div class="password-header">
                <h2><i class="fas fa-key me-2"></i>Change Password</h2>
                <p class="mb-0">Update your account password</p>
            </div>
            
            <div class="password-body">
                <?php if ($message): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i>
                        <?php echo htmlspecialchars($message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <?php echo htmlspecialchars($error); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <div class="info-box">
                    <strong><i class="fas fa-info-circle me-2"></i>Account Information:</strong><br>
                    <small>Name: <?php echo $agent_name; ?></small><br>
                    <small>Email/Username: <?php echo $agent_email; ?></small>
                </div>
                
                <form method="POST" action="" id="passwordForm">
                    <div class="mb-3">
                        <label for="current_password" class="form-label">
                            <i class="fas fa-lock me-1"></i>Current Password
                        </label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-key"></i></span>
                            <input type="password" class="form-control" id="current_password" name="current_password" 
                                required placeholder="Enter your current password">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="new_password" class="form-label">
                            <i class="fas fa-lock me-1"></i>New Password
                        </label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-lock"></i></span>
                            <input type="password" class="form-control" id="new_password" name="new_password" 
                                required placeholder="Enter new password (min 6 characters)" minlength="6">
                        </div>
                        <div class="password-strength">
                            <div class="strength-weak d-none" id="strengthBar"></div>
                        </div>
                        <small class="form-text text-muted">Password must be at least 6 characters long.</small>
                    </div>
                    
                    <div class="mb-4">
                        <label for="confirm_password" class="form-label">
                            <i class="fas fa-lock me-1"></i>Confirm New Password
                        </label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-check-circle"></i></span>
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                                required placeholder="Confirm new password" minlength="6">
                        </div>
                        <div id="passwordMatch" class="mt-2"></div>
                    </div>
                    
                    <div class="d-flex justify-content-between">
                        <a href="agent_dashboard.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left me-1"></i>Back to Dashboard
                        </a>
                        <button type="submit" name="change_password" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i>Change Password
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Password strength indicator
        const newPasswordInput = document.getElementById('new_password');
        const strengthBar = document.getElementById('strengthBar');
        const strengthClasses = ['strength-weak', 'strength-fair', 'strength-good', 'strength-strong'];
        
        newPasswordInput.addEventListener('input', function(e) {
            const password = e.target.value;
            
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
        const confirmPasswordInput = document.getElementById('confirm_password');
        const passwordMatchDiv = document.getElementById('passwordMatch');
        
        confirmPasswordInput.addEventListener('input', function() {
            const newPassword = newPasswordInput.value;
            const confirmPassword = confirmPasswordInput.value;
            
            if (confirmPassword.length === 0) {
                passwordMatchDiv.innerHTML = '';
                confirmPasswordInput.style.borderColor = '';
                return;
            }
            
            if (confirmPassword !== newPassword) {
                passwordMatchDiv.innerHTML = '<small class="text-danger"><i class="fas fa-times-circle me-1"></i>Passwords do not match</small>';
                confirmPasswordInput.style.borderColor = '#dc3545';
            } else {
                passwordMatchDiv.innerHTML = '<small class="text-success"><i class="fas fa-check-circle me-1"></i>Passwords match</small>';
                confirmPasswordInput.style.borderColor = '#198754';
            }
        });
        
        // Form validation
        document.getElementById('passwordForm').addEventListener('submit', function(e) {
            const currentPassword = document.getElementById('current_password').value;
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                alert('New password and confirmation do not match!');
                return false;
            }
            
            if (newPassword.length < 6) {
                e.preventDefault();
                alert('New password must be at least 6 characters long!');
                return false;
            }
            
            if (currentPassword === newPassword) {
                e.preventDefault();
                alert('New password must be different from current password!');
                return false;
            }
        });
    </script>
</body>
</html>

