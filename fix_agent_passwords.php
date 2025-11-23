<?php
// fix_agent_passwords.php - Set default passwords for agents who don't have them
require_once 'config.php';
require_once 'functions.php';

// Check if user is admin
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['logged_in']) || $_SESSION['role'] !== 'admin') {
    die("Access denied. Admin privileges required.");
}

$message = '';
$error = '';
$updated_agents = [];

// Handle password reset for specific agent
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_password'])) {
    $agent_id = intval($_POST['agent_id']);
    $new_password = $_POST['new_password'] ?? 'agent123';
    
    if (strlen($new_password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } else {
        try {
            $conn = getDBConnection();
            
            // Check if password column exists
            $colResult = $conn->query("SHOW COLUMNS FROM agent LIKE 'password'");
            if ($colResult && $colResult->num_rows > 0) {
                $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE agent SET password = ? WHERE agent_id = ?");
                $stmt->bind_param("si", $password_hash, $agent_id);
                
                if ($stmt->execute()) {
                    $message = "Password updated successfully for agent ID: $agent_id";
                } else {
                    $error = "Failed to update password: " . $stmt->error;
                }
                $stmt->close();
            } else {
                $error = "Password column does not exist in agent table.";
            }
            
            $conn->close();
        } catch (Exception $e) {
            $error = "Error: " . $e->getMessage();
        }
    }
}

// Handle bulk password reset for all agents without passwords
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fix_all_passwords'])) {
    $default_password = $_POST['default_password'] ?? 'agent123';
    
    if (strlen($default_password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } else {
        try {
            $conn = getDBConnection();
            
            // Check if password column exists
            $colResult = $conn->query("SHOW COLUMNS FROM agent LIKE 'password'");
            if ($colResult && $colResult->num_rows > 0) {
                $password_hash = password_hash($default_password, PASSWORD_DEFAULT);
                
                // Get all agents
                $result = $conn->query("SELECT agent_id, name, license_no, email, contact, password FROM agent");
                
                if ($result && $result->num_rows > 0) {
                    while ($agent = $result->fetch_assoc()) {
                        // Check if password is empty or not set
                        if (empty($agent['password']) || trim($agent['password']) === '') {
                            $stmt = $conn->prepare("UPDATE agent SET password = ? WHERE agent_id = ?");
                            $stmt->bind_param("si", $password_hash, $agent['agent_id']);
                            
                            if ($stmt->execute()) {
                                $updated_agents[] = [
                                    'id' => $agent['agent_id'],
                                    'name' => $agent['name'],
                                    'license_no' => $agent['license_no'],
                                    'email' => $agent['email'] ?? 'N/A',
                                    'login_method' => $agent['email'] ?: $agent['license_no']
                                ];
                            }
                            $stmt->close();
                        }
                    }
                }
                
                if (count($updated_agents) > 0) {
                    $message = "Successfully set passwords for " . count($updated_agents) . " agent(s). Default password: '$default_password'";
                } else {
                    $message = "All agents already have passwords set.";
                }
                
                $conn->close();
            } else {
                $error = "Password column does not exist in agent table.";
            }
        } catch (Exception $e) {
            $error = "Error: " . $e->getMessage();
        }
    }
}

// Get all agents for display
$agents = [];
try {
    $conn = getDBConnection();
    
    // Check which columns exist
    $agentColumns = [];
    $colResult = $conn->query("SHOW COLUMNS FROM agent");
    if ($colResult) {
        while ($row = $colResult->fetch_assoc()) {
            $agentColumns[$row['Field']] = true;
        }
        $colResult->close();
    }
    
    // Build SELECT query
    $selectFields = ['agent_id', 'name', 'license_no'];
    if (isset($agentColumns['email'])) {
        $selectFields[] = 'email';
    }
    if (isset($agentColumns['contact'])) {
        $selectFields[] = 'contact';
    }
    if (isset($agentColumns['password'])) {
        $selectFields[] = 'password';
    }
    
    $sql = "SELECT " . implode(', ', $selectFields) . " FROM agent ORDER BY agent_id";
    $result = $conn->query($sql);
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $agents[] = $row;
        }
    }
    
    $conn->close();
} catch (Exception $e) {
    $error = "Error loading agents: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fix Agent Passwords - Real Estate System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: #f8f9fa;
            padding: 20px;
        }
        .card {
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .status-badge {
            font-size: 0.85rem;
            padding: 0.3rem 0.8rem;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h4><i class="fas fa-key"></i> Fix Agent Passwords</h4>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-success alert-dismissible fade show">
                                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($message); ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show">
                                <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($error); ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($updated_agents)): ?>
                            <div class="alert alert-info">
                                <h5>Updated Agents:</h5>
                                <ul>
                                    <?php foreach ($updated_agents as $agent): ?>
                                        <li>
                                            <strong><?php echo htmlspecialchars($agent['name']); ?></strong> 
                                            (ID: <?php echo $agent['id']; ?>, License: <?php echo htmlspecialchars($agent['license_no']); ?>)
                                            <br>
                                            <small>Login with: <code><?php echo htmlspecialchars($agent['login_method']); ?></code></small>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Bulk Password Reset -->
                        <div class="card mb-4">
                            <div class="card-header bg-warning">
                                <h5><i class="fas fa-tools"></i> Set Default Passwords for All Agents</h5>
                            </div>
                            <div class="card-body">
                                <p>This will set a default password for all agents who don't currently have a password set.</p>
                                <form method="POST" class="row g-3">
                                    <div class="col-md-6">
                                        <label for="default_password" class="form-label">Default Password</label>
                                        <input type="password" class="form-control" id="default_password" name="default_password" 
                                               value="agent123" minlength="6" required>
                                        <small class="text-muted">Minimum 6 characters. Will be set for all agents without passwords.</small>
                                    </div>
                                    <div class="col-md-6 d-flex align-items-end">
                                        <button type="submit" name="fix_all_passwords" class="btn btn-warning">
                                            <i class="fas fa-magic"></i> Set Passwords for All Agents
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                        <!-- Agent List -->
                        <div class="card">
                            <div class="card-header">
                                <h5><i class="fas fa-users"></i> All Agents</h5>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Name</th>
                                                <th>License No</th>
                                                <th>Email</th>
                                                <th>Password Status</th>
                                                <th>Login Method</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($agents)): ?>
                                                <tr>
                                                    <td colspan="7" class="text-center text-muted">No agents found.</td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($agents as $agent): ?>
                                                    <tr>
                                                        <td><?php echo $agent['agent_id']; ?></td>
                                                        <td><strong><?php echo htmlspecialchars($agent['name']); ?></strong></td>
                                                        <td><code><?php echo htmlspecialchars($agent['license_no']); ?></code></td>
                                                        <td><?php echo htmlspecialchars($agent['email'] ?? 'N/A'); ?></td>
                                                        <td>
                                                            <?php 
                                                            $hasPassword = isset($agent['password']) && !empty($agent['password']) && trim($agent['password']) !== '';
                                                            if ($hasPassword): ?>
                                                                <span class="badge bg-success status-badge">
                                                                    <i class="fas fa-check"></i> Set
                                                                </span>
                                                            <?php else: ?>
                                                                <span class="badge bg-danger status-badge">
                                                                    <i class="fas fa-times"></i> Not Set
                                                                </span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <small>
                                                                <?php 
                                                                $loginMethod = $agent['email'] ?? $agent['license_no'];
                                                                echo '<code>' . htmlspecialchars($loginMethod) . '</code>';
                                                                ?>
                                                            </small>
                                                        </td>
                                                        <td>
                                                            <form method="POST" style="display: inline;" onsubmit="return confirm('Reset password for <?php echo htmlspecialchars($agent['name']); ?>?');">
                                                                <input type="hidden" name="agent_id" value="<?php echo $agent['agent_id']; ?>">
                                                                <div class="input-group input-group-sm">
                                                                    <input type="password" name="new_password" class="form-control form-control-sm" 
                                                                           placeholder="New password" value="agent123" minlength="6" required style="width: 120px;">
                                                                    <button type="submit" name="reset_password" class="btn btn-sm btn-primary">
                                                                        <i class="fas fa-sync"></i> Reset
                                                                    </button>
                                                                </div>
                                                            </form>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mt-4">
                            <a href="manage_agents.php" class="btn btn-secondary">
                                <i class="fas fa-arrow-left"></i> Back to Manage Agents
                            </a>
                            <a href="admin_dashboard.php" class="btn btn-primary">
                                <i class="fas fa-home"></i> Dashboard
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

