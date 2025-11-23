<?php
// system_settings.php - System Settings
require_once 'config.php';
require_once 'functions.php';

// Check authentication and admin role
try {
    checkAuth();
    if (!hasPermission('admin')) {
        throw new Exception("Admin privileges required.");
    }
} catch (Exception $e) {
    header('Location: login.php?error=' . urlencode($e->getMessage()));
    exit();
}

// Initialize database connection
try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Create settings table if it doesn't exist
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS system_settings (
        setting_key VARCHAR(100) PRIMARY KEY,
        setting_value TEXT,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (PDOException $e) {
    error_log("Error creating settings table: " . $e->getMessage());
}

// Helper functions for settings
function getSetting($pdo, $key, $default = '') {
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ? $result['setting_value'] : $default;
    } catch (PDOException $e) {
        error_log("Error getting setting: " . $e->getMessage());
        return $default;
    }
}

function saveSetting($pdo, $key, $value) {
    try {
        $stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) 
                                VALUES (?, ?) 
                                ON DUPLICATE KEY UPDATE setting_value = ?, updated_at = CURRENT_TIMESTAMP");
        $stmt->execute([$key, $value, $value]);
        return true;
    } catch (PDOException $e) {
        error_log("Error saving setting: " . $e->getMessage());
        return false;
    }
}

// Handle form submissions
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['save_general'])) {
            saveSetting($pdo, 'company_name', $_POST['company_name'] ?? 'RealEstate Pro');
            saveSetting($pdo, 'default_commission_rate', $_POST['default_commission_rate'] ?? '3.0');
            saveSetting($pdo, 'system_currency', $_POST['system_currency'] ?? 'UGX');
            saveSetting($pdo, 'date_format', $_POST['date_format'] ?? 'YYYY-MM-DD');
            $message = "General settings saved successfully!";
        } elseif (isset($_POST['save_commission'])) {
            saveSetting($pdo, 'commission_residential_rate', $_POST['commission_residential_rate'] ?? '3.0');
            saveSetting($pdo, 'commission_residential_min', $_POST['commission_residential_min'] ?? '5000');
            saveSetting($pdo, 'commission_commercial_rate', $_POST['commission_commercial_rate'] ?? '4.5');
            saveSetting($pdo, 'commission_commercial_min', $_POST['commission_commercial_min'] ?? '10000');
            saveSetting($pdo, 'commission_luxury_rate', $_POST['commission_luxury_rate'] ?? '2.5');
            saveSetting($pdo, 'commission_luxury_min', $_POST['commission_luxury_min'] ?? '25000');
            $message = "Commission rates saved successfully!";
        } elseif (isset($_POST['save_email_template'])) {
            saveSetting($pdo, 'email_offer_template', $_POST['email_offer_template'] ?? '');
            $message = "Email template saved successfully!";
        } elseif (isset($_POST['save_security'])) {
            saveSetting($pdo, 'session_timeout', $_POST['session_timeout'] ?? '30');
            saveSetting($pdo, 'max_login_attempts', $_POST['max_login_attempts'] ?? '5');
            saveSetting($pdo, 'password_expiry', $_POST['password_expiry'] ?? '90');
            saveSetting($pdo, 'require_2fa', isset($_POST['require_2fa']) ? '1' : '0');
            $message = "Security settings saved successfully!";
        } elseif (isset($_POST['create_backup'])) {
            // Create database backup
            $backup_file = 'backups/backup_' . date('Y_m_d_His') . '.sql';
            $backup_dir = dirname(__FILE__) . '/backups';
            if (!is_dir($backup_dir)) {
                mkdir($backup_dir, 0755, true);
            }
            
            $command = "mysqldump -h " . escapeshellarg(DB_HOST) . 
                       " -u " . escapeshellarg(DB_USER) . 
                       (DB_PASS ? " -p" . escapeshellarg(DB_PASS) : "") . 
                       " " . escapeshellarg(DB_NAME) . 
                       " > " . escapeshellarg($backup_dir . '/' . basename($backup_file));
            
            exec($command, $output, $return_var);
            
            if ($return_var === 0) {
                $message = "Backup created successfully: " . basename($backup_file);
                saveSetting($pdo, 'last_backup', basename($backup_file));
                saveSetting($pdo, 'last_backup_time', date('Y-m-d H:i:s'));
            } else {
                $error = "Failed to create backup. Please check MySQL credentials and mysqldump availability.";
            }
        } elseif (isset($_POST['restore_backup']) && isset($_FILES['backup_file'])) {
            if ($_FILES['backup_file']['error'] === UPLOAD_ERR_OK) {
                $tmp_file = $_FILES['backup_file']['tmp_name'];
                $file_name = $_FILES['backup_file']['name'];
                
                if (pathinfo($file_name, PATHINFO_EXTENSION) === 'sql') {
                    $command = "mysql -h " . escapeshellarg(DB_HOST) . 
                               " -u " . escapeshellarg(DB_USER) . 
                               (DB_PASS ? " -p" . escapeshellarg(DB_PASS) : "") . 
                               " " . escapeshellarg(DB_NAME) . 
                               " < " . escapeshellarg($tmp_file);
                    
                    exec($command, $output, $return_var);
                    
                    if ($return_var === 0) {
                        $message = "Backup restored successfully from: " . htmlspecialchars($file_name);
                    } else {
                        $error = "Failed to restore backup. Please check the SQL file and MySQL credentials.";
                    }
                } else {
                    $error = "Invalid file type. Please upload a .sql file.";
                }
            } else {
                $error = "Error uploading file.";
            }
        }
    } catch (Exception $e) {
        $error = "Error: " . $e->getMessage();
    }
}

// Load current settings
$company_name = getSetting($pdo, 'company_name', 'RealEstate Pro');
$default_commission_rate = getSetting($pdo, 'default_commission_rate', '3.0');
$system_currency = getSetting($pdo, 'system_currency', 'UGX');
$date_format = getSetting($pdo, 'date_format', 'YYYY-MM-DD');

$commission_residential_rate = getSetting($pdo, 'commission_residential_rate', '3.0');
$commission_residential_min = getSetting($pdo, 'commission_residential_min', '5000');
$commission_commercial_rate = getSetting($pdo, 'commission_commercial_rate', '4.5');
$commission_commercial_min = getSetting($pdo, 'commission_commercial_min', '10000');
$commission_luxury_rate = getSetting($pdo, 'commission_luxury_rate', '2.5');
$commission_luxury_min = getSetting($pdo, 'commission_luxury_min', '25000');

$email_offer_template = getSetting($pdo, 'email_offer_template', 'Dear {agent_name},

A new offer has been received for {property_address}.

Offer Details:
- Client: {client_name}
- Offer Amount: {offer_amount}
- Asking Price: {asking_price}
- Difference: {difference}%

Please review this offer in the admin dashboard.

Best regards,
RealEstate Pro System');

$session_timeout = getSetting($pdo, 'session_timeout', '30');
$max_login_attempts = getSetting($pdo, 'max_login_attempts', '5');
$password_expiry = getSetting($pdo, 'password_expiry', '90');
$require_2fa = getSetting($pdo, 'require_2fa', '0');

// Get recent backups
$backups = [];
$backup_dir = dirname(__FILE__) . '/backups';
if (is_dir($backup_dir)) {
    $files = glob($backup_dir . '/backup_*.sql');
    if ($files) {
        usort($files, function($a, $b) {
            return filemtime($b) - filemtime($a);
        });
        foreach (array_slice($files, 0, 10) as $file) {
            $backups[] = [
                'name' => basename($file),
                'date' => date('Y-m-d H:i:s', filemtime($file))
            ];
        }
    }
}

// Get session messages
$session_message = $_SESSION['message'] ?? $message;
$session_error = $_SESSION['error'] ?? $error;
unset($_SESSION['message'], $_SESSION['error']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings - Real Estate System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <style>
        .settings-card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .nav-pills .nav-link.active {
            background-color: #667eea;
        }

        .sidebar {
            min-height: 100vh;
            background-color: #2c3e50 !important;
        }
    </style>
</head>

<body class="bg-light">
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 d-md-block bg-dark sidebar collapse">
                <div class="position-sticky pt-3">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link text-white" href="admin_dashboard.php">
                                📊 Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white" href="manage_properties.php">
                                🏠 Properties
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white" href="manage_agents.php">
                                👨‍💼 Agents
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white" href="manage_clients.php">
                                👥 Clients
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white" href="manage_transactions.php">
                                💰 Transactions
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white active" href="system_settings.php">
                                ⚙️ Settings
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">⚙️ System Settings</h1>
                </div>

                <?php if ($session_message): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($session_message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if ($session_error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($session_error); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="row">
                    <div class="col-md-3">
                        <div class="settings-card">
                            <nav class="nav flex-column nav-pills">
                                <a class="nav-link active" href="#general" data-bs-toggle="pill">General Settings</a>
                                <a class="nav-link" href="#commission" data-bs-toggle="pill">Commission Rates</a>
                                <a class="nav-link" href="#email" data-bs-toggle="pill">Email Templates</a>
                                <a class="nav-link" href="#security" data-bs-toggle="pill">Security</a>
                                <a class="nav-link" href="#backup" data-bs-toggle="pill">Backup & Restore</a>
                            </nav>
                        </div>
                    </div>

                    <div class="col-md-9">
                        <div class="tab-content">
                            <!-- General Settings -->
                            <div class="tab-pane fade show active" id="general">
                                <div class="settings-card">
                                    <h5>General Settings</h5>
                                    <form method="POST">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Company Name</label>
                                                    <input type="text" name="company_name" class="form-control" value="<?php echo htmlspecialchars($company_name); ?>" required>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Default Commission Rate</label>
                                                    <div class="input-group">
                                                        <input type="number" name="default_commission_rate" class="form-control" value="<?php echo htmlspecialchars($default_commission_rate); ?>" step="0.1" min="0" max="100" required>
                                                        <span class="input-group-text">%</span>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">System Currency</label>
                                                    <select name="system_currency" class="form-control" required>
                                                        <option value="UGX" <?php echo $system_currency === 'UGX' ? 'selected' : ''; ?>>UGX (Ugandan Shilling)</option>
                                                        <option value="USD" <?php echo $system_currency === 'USD' ? 'selected' : ''; ?>>USD ($)</option>
                                                        <option value="EUR" <?php echo $system_currency === 'EUR' ? 'selected' : ''; ?>>EUR (€)</option>
                                                        <option value="GBP" <?php echo $system_currency === 'GBP' ? 'selected' : ''; ?>>GBP (£)</option>
                                                    </select>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Date Format</label>
                                                    <select name="date_format" class="form-control" required>
                                                        <option value="YYYY-MM-DD" <?php echo $date_format === 'YYYY-MM-DD' ? 'selected' : ''; ?>>YYYY-MM-DD</option>
                                                        <option value="MM/DD/YYYY" <?php echo $date_format === 'MM/DD/YYYY' ? 'selected' : ''; ?>>MM/DD/YYYY</option>
                                                        <option value="DD/MM/YYYY" <?php echo $date_format === 'DD/MM/YYYY' ? 'selected' : ''; ?>>DD/MM/YYYY</option>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                        <button type="submit" name="save_general" class="btn btn-primary">Save General Settings</button>
                                    </form>
                                </div>
                            </div>

                            <!-- Commission Rates -->
                            <div class="tab-pane fade" id="commission">
                                <div class="settings-card">
                                    <h5>Commission Rates</h5>
                                    <form method="POST">
                                        <div class="table-responsive">
                                            <table class="table table-bordered">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>Property Type</th>
                                                        <th>Commission Rate</th>
                                                        <th>Minimum Commission</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr>
                                                        <td>Residential</td>
                                                        <td>
                                                            <div class="input-group input-group-sm">
                                                                <input type="number" name="commission_residential_rate" class="form-control" value="<?php echo htmlspecialchars($commission_residential_rate); ?>" step="0.1" min="0" max="100" required>
                                                                <span class="input-group-text">%</span>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            <div class="input-group input-group-sm">
                                                                <span class="input-group-text">UGX</span>
                                                                <input type="number" name="commission_residential_min" class="form-control" value="<?php echo htmlspecialchars($commission_residential_min); ?>" min="0" required>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Commercial</td>
                                                        <td>
                                                            <div class="input-group input-group-sm">
                                                                <input type="number" name="commission_commercial_rate" class="form-control" value="<?php echo htmlspecialchars($commission_commercial_rate); ?>" step="0.1" min="0" max="100" required>
                                                                <span class="input-group-text">%</span>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            <div class="input-group input-group-sm">
                                                                <span class="input-group-text">UGX</span>
                                                                <input type="number" name="commission_commercial_min" class="form-control" value="<?php echo htmlspecialchars($commission_commercial_min); ?>" min="0" required>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Luxury Properties</td>
                                                        <td>
                                                            <div class="input-group input-group-sm">
                                                                <input type="number" name="commission_luxury_rate" class="form-control" value="<?php echo htmlspecialchars($commission_luxury_rate); ?>" step="0.1" min="0" max="100" required>
                                                                <span class="input-group-text">%</span>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            <div class="input-group input-group-sm">
                                                                <span class="input-group-text">UGX</span>
                                                                <input type="number" name="commission_luxury_min" class="form-control" value="<?php echo htmlspecialchars($commission_luxury_min); ?>" min="0" required>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                        <button type="submit" name="save_commission" class="btn btn-primary">Save Commission Rates</button>
                                    </form>
                                </div>
                            </div>

                            <!-- Email Templates -->
                            <div class="tab-pane fade" id="email">
                                <div class="settings-card">
                                    <h5>Email Templates</h5>
                                    <form method="POST">
                                        <div class="mb-3">
                                            <label class="form-label">Offer Notification Template</label>
                                            <textarea name="email_offer_template" class="form-control" rows="12" required><?php echo htmlspecialchars($email_offer_template); ?></textarea>
                                            <small class="form-text text-muted">
                                                Available placeholders: {agent_name}, {property_address}, {client_name}, {offer_amount}, {asking_price}, {difference}
                                            </small>
                                        </div>
                                        <button type="submit" name="save_email_template" class="btn btn-primary">Save Email Template</button>
                                    </form>
                                </div>
                            </div>

                            <!-- Security -->
                            <div class="tab-pane fade" id="security">
                                <div class="settings-card">
                                    <h5>Security Settings</h5>
                                    <form method="POST">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Session Timeout (minutes)</label>
                                                    <input type="number" name="session_timeout" class="form-control" value="<?php echo htmlspecialchars($session_timeout); ?>" min="5" max="1440" required>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Max Login Attempts</label>
                                                    <input type="number" name="max_login_attempts" class="form-control" value="<?php echo htmlspecialchars($max_login_attempts); ?>" min="3" max="10" required>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Password Expiry (days)</label>
                                                    <input type="number" name="password_expiry" class="form-control" value="<?php echo htmlspecialchars($password_expiry); ?>" min="30" max="365" required>
                                                </div>
                                                <div class="form-check form-switch mb-3">
                                                    <input class="form-check-input" type="checkbox" name="require_2fa" id="require_2fa" <?php echo $require_2fa === '1' ? 'checked' : ''; ?>>
                                                    <label class="form-check-label" for="require_2fa">Require Two-Factor Authentication</label>
                                                </div>
                                            </div>
                                        </div>
                                        <button type="submit" name="save_security" class="btn btn-primary">Save Security Settings</button>
                                    </form>
                                </div>
                            </div>

                            <!-- Backup & Restore -->
                            <div class="tab-pane fade" id="backup">
                                <div class="settings-card">
                                    <h5>Backup & Restore</h5>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="card">
                                                <div class="card-body text-center">
                                                    <h6><i class="fas fa-download"></i> Create Backup</h6>
                                                    <p class="text-muted">Download a complete backup of your database</p>
                                                    <form method="POST" style="display: inline;">
                                                        <button type="submit" name="create_backup" class="btn btn-outline-primary" onclick="return confirm('This will create a backup of the database. Continue?');">
                                                            <i class="fas fa-download"></i> Download Backup
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="card">
                                                <div class="card-body text-center">
                                                    <h6><i class="fas fa-upload"></i> Restore Backup</h6>
                                                    <p class="text-muted">Upload a previous backup file</p>
                                                    <form method="POST" enctype="multipart/form-data">
                                                        <input type="file" name="backup_file" class="form-control mb-2" accept=".sql" required>
                                                        <button type="submit" name="restore_backup" class="btn btn-outline-warning" onclick="return confirm('WARNING: This will overwrite your current database. Are you sure?');">
                                                            <i class="fas fa-upload"></i> Restore Backup
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mt-3">
                                        <h6>Recent Backups</h6>
                                        <?php if (!empty($backups)): ?>
                                            <div class="list-group">
                                                <?php foreach ($backups as $backup): ?>
                                                    <div class="list-group-item d-flex justify-content-between align-items-center">
                                                        <span><i class="fas fa-file-archive"></i> <?php echo htmlspecialchars($backup['name']); ?></span>
                                                        <small class="text-muted"><?php echo date('M j, Y g:i A', strtotime($backup['date'])); ?></small>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php else: ?>
                                            <p class="text-muted">No backups found. Create your first backup above.</p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Handle tab navigation
        document.querySelectorAll('[data-bs-toggle="pill"]').forEach(function(element) {
            element.addEventListener('click', function(e) {
                e.preventDefault();
                var target = this.getAttribute('href');
                document.querySelectorAll('.tab-pane').forEach(function(pane) {
                    pane.classList.remove('show', 'active');
                });
                document.querySelectorAll('.nav-link').forEach(function(link) {
                    link.classList.remove('active');
                });
                this.classList.add('active');
                if (document.querySelector(target)) {
                    document.querySelector(target).classList.add('show', 'active');
                }
            });
        });
    </script>
</body>

</html>
