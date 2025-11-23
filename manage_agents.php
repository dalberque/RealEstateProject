<?php
require_once 'autoload.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config.php';
require_once 'functions.php';

// Delete file from uploads directory
function deleteFile($filename)
{
    $filepath = __DIR__ . '/uploads/' . $filename;
    if (is_file($filepath)) {
        unlink($filepath);
    }
}

/**
 * Handle uploaded file and move it to uploads directory.
 *
 * @param array $file The $_FILES['field'] array.
 * @return string|null The stored filename on success, or null on failure.
 * @throws Exception On validation or filesystem errors.
 */
function uploadFile($file)
{
    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) {
        return null;
    }

    // Validate size (5MB max)
    $maxSize = 5 * 1024 * 1024;
    if ($file['size'] > $maxSize) {
        throw new Exception('Uploaded file exceeds the maximum allowed size of 5MB.');
    }

    // Validate MIME/type and extension
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/pjpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif'
    ];
    if (!array_key_exists($mime, $allowed)) {
        throw new Exception('Invalid file type. Only JPG, PNG and GIF are allowed.');
    }

    // Ensure uploads directory exists
    $uploadDir = __DIR__ . '/uploads';
    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            throw new Exception('Failed to create uploads directory.');
        }
    }

    $ext = $allowed[$mime];
    // Generate a secure random filename
    $basename = bin2hex(random_bytes(8));
    $filename = sprintf('%s.%s', $basename, $ext);
    $destination = $uploadDir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new Exception('Failed to move uploaded file.');
    }

    return $filename;
}

try {
    checkAuth();
} catch (Exception $e) {
    header('Location: login.php?error=' . urlencode($e->getMessage()));
    exit();
}

if (!hasPermission('admin')) {
    header('Location: login.php?error=Access+denied.+Admin+privileges+required.');
    exit();
}

try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

$action = $_GET['action'] ?? 'list';
$agent_id = $_GET['id'] ?? null;
$message = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = array_map('sanitizeInput', $_POST);

    try {
        if (isset($_POST['add_agent'])) {
            $photo = null;
            if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                $photo = uploadFile($_FILES['photo']);
            }

            // Check which columns exist in the agent table
            $columns = [];
            $hasPasswordColumn = false;
            try {
                $checkStmt = $pdo->query("SHOW COLUMNS FROM agent");
                $columnResults = $checkStmt->fetchAll(PDO::FETCH_ASSOC);
                
                // Build columns array with case-insensitive check for password
                foreach ($columnResults as $col) {
                    $colName = $col['Field'];
                    $columns[$colName] = true;
                    
                    // Check for password column (case-insensitive)
                    if (strtolower($colName) === 'password') {
                        $hasPasswordColumn = true;
                    }
                }
                
                error_log("Agent table columns found: " . implode(', ', array_keys($columns)));
                error_log("Password column exists: " . ($hasPasswordColumn ? 'YES' : 'NO'));
                
            } catch (Exception $e) {
                error_log("Error checking agent columns: " . $e->getMessage());
                // If we can't check, assume password column exists (safer to include it)
                $columns = ['name' => true, 'license_no' => true, 'contact' => true, 'password' => true];
                $hasPasswordColumn = true;
            }

            // Build contact string from email and phone if provided
            $contact = $data['contact'] ?? '';
            if (empty($contact)) {
                $contactParts = [];
                if (!empty($data['email'])) {
                    $contactParts[] = $data['email'];
                }
                if (!empty($data['phone'])) {
                    $contactParts[] = $data['phone'];
                }
                $contact = implode(', ', $contactParts);
            }

            // Handle password - use provided password or default
            // ALWAYS hash the password, even if column might not exist (we'll check before adding to query)
            $password = '';
            if (!empty($data['password'])) {
                $password = password_hash($data['password'], PASSWORD_DEFAULT);
            } else {
                // Default password if not provided
                $password = password_hash('agent123', PASSWORD_DEFAULT);
            }

            // Build INSERT query dynamically based on available columns
            $insertFields = ['name', 'license_no', 'contact'];
            $insertValues = [
                $data['name'],
                $data['license_number'] ?? $data['license_no'] ?? '',
                $contact
            ];

            // Add password - CRITICAL: Always include if column exists
            if ($hasPasswordColumn) {
                $insertFields[] = 'password';
                $insertValues[] = $password;
                error_log("Agent INSERT: Password field included. Hash length: " . strlen($password));
            } else {
                error_log("Agent INSERT: WARNING - Password column not found in agent table!");
                error_log("Available columns: " . implode(', ', array_keys($columns)));
                // Still try to add it - if column doesn't exist, the INSERT will fail with a clear error
                $insertFields[] = 'password';
                $insertValues[] = $password;
                error_log("Agent INSERT: Attempting to insert password anyway (will fail if column missing)");
            }

            // Add optional columns if they exist
            if (isset($columns['email'])) {
                $insertFields[] = 'email';
                $insertValues[] = $data['email'] ?? '';
            }
            if (isset($columns['phone'])) {
                $insertFields[] = 'phone';
                $insertValues[] = $data['phone'] ?? '';
            }
            if (isset($columns['license_number']) && !empty($data['license_number'])) {
                $insertFields[] = 'license_number';
                $insertValues[] = $data['license_number'];
            }
            if (isset($columns['experience'])) {
                $insertFields[] = 'experience';
                // Accept 0 as a valid value - check if key exists and is not empty string
                $experience = isset($data['experience']) && $data['experience'] !== '' ? intval($data['experience']) : 0;
                $insertValues[] = $experience;
            }
            if (isset($columns['specialization'])) {
                $insertFields[] = 'specialization';
                $insertValues[] = !empty($data['specialization']) ? $data['specialization'] : 'Residential';
            }
            if (isset($columns['photo'])) {
                $insertFields[] = 'photo';
                $insertValues[] = $photo ?? null;
            }
            if (isset($columns['created_date'])) {
                $insertFields[] = 'created_date';
                $insertValues[] = date('Y-m-d H:i:s');
            }

            // Build and execute the INSERT query
            $placeholders = str_repeat('?,', count($insertValues) - 1) . '?';
            $sql = "INSERT INTO agent (" . implode(', ', $insertFields) . ") VALUES ($placeholders)";
            
            // Debug logging (can be removed in production)
            error_log("Agent INSERT - SQL: " . $sql);
            error_log("Agent INSERT - Fields: " . implode(', ', $insertFields));
            error_log("Agent INSERT - Values count: " . count($insertValues));
            error_log("Agent INSERT - Password included: " . ($hasPasswordColumn ? 'YES' : 'NO'));
            
            $stmt = $pdo->prepare($sql);
            if (!$stmt) {
                $errorInfo = $pdo->errorInfo();
                error_log("Agent INSERT - Prepare failed: " . print_r($errorInfo, true));
                throw new Exception("SQL Prepare failed: " . ($errorInfo[2] ?? 'Unknown error'));
            }
            
            $result = $stmt->execute($insertValues);
            if (!$result) {
                $errorInfo = $stmt->errorInfo();
                error_log("Agent INSERT - Execute failed: " . print_r($errorInfo, true));
                throw new Exception("SQL Execute failed: " . print_r($stmt->errorInfo(), true));
            }
            
            $agent_id = $pdo->lastInsertId();
            
            // Create or update corresponding user record in users table
            try {
                $license_no = $data['license_number'] ?? $data['license_no'] ?? '';
                $agent_email = $data['email'] ?? '';
                $agent_name = $data['name'] ?? '';
                $agent_contact = $contact ?? '';
                
                // Determine username - prefer email, fallback to license_no
                $username = !empty($agent_email) ? $agent_email : $license_no;
                
                // Check if user already exists
                $checkUserStmt = $pdo->prepare("SELECT user_id FROM users WHERE license_no = ? OR email = ? OR username = ? LIMIT 1");
                $checkUserStmt->execute([$license_no, $agent_email, $username]);
                $existingUser = $checkUserStmt->fetch(PDO::FETCH_ASSOC);
                
                if ($existingUser) {
                    // Update existing user
                    $updateUserStmt = $pdo->prepare("
                        UPDATE users 
                        SET username = ?, password_hash = ?, email = ?, name = ?, contact = ?, license_no = ?, role = 'agent'
                        WHERE user_id = ?
                    ");
                    $updateUserStmt->execute([
                        $username,
                        $password,
                        $agent_email ?: null,
                        $agent_name,
                        $agent_contact ?: null,
                        $license_no,
                        $existingUser['user_id']
                    ]);
                    error_log("Updated user record for agent ID: $agent_id, user_id: " . $existingUser['user_id']);
                } else {
                    // Create new user record
                    $insertUserStmt = $pdo->prepare("
                        INSERT INTO users (username, password_hash, email, name, contact, role, license_no, created_at)
                        VALUES (?, ?, ?, ?, ?, 'agent', ?, NOW())
                    ");
                    $insertUserStmt->execute([
                        $username,
                        $password,
                        $agent_email ?: null,
                        $agent_name,
                        $agent_contact ?: null,
                        $license_no
                    ]);
                    $user_id = $pdo->lastInsertId();
                    error_log("Created user record for agent ID: $agent_id, user_id: $user_id");
                }
            } catch (Exception $userEx) {
                error_log("Warning: Could not create/update user record for agent: " . $userEx->getMessage());
                // Don't fail the agent creation if user creation fails
            }
            
            $message = "Agent added successfully!";
        } elseif (isset($_POST['edit_agent'])) {
            // Get current agent data
            $stmt = $pdo->prepare("SELECT * FROM agent WHERE agent_id = ?");
            $stmt->execute([$data['agent_id']]);
            $agent = $stmt->fetch(PDO::FETCH_ASSOC);

            $photo = $agent['photo'] ?? null;

            if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                if ($photo) {
                    deleteFile($photo);
                }
                $photo = uploadFile($_FILES['photo']);
            }

            // Check which columns exist in the agent table
            $columns = [];
            try {
                $checkStmt = $pdo->query("SHOW COLUMNS FROM agent");
                $columnResults = $checkStmt->fetchAll(PDO::FETCH_COLUMN);
                $columns = array_flip($columnResults);
            } catch (Exception $e) {
                // If we can't check, use minimal required columns
                $columns = ['name' => true, 'license_no' => true, 'contact' => true];
            }

            // Build contact string from email and phone if provided
            $contact = $data['contact'] ?? '';
            if (empty($contact)) {
                $contactParts = [];
                if (!empty($data['email'])) {
                    $contactParts[] = $data['email'];
                }
                if (!empty($data['phone'])) {
                    $contactParts[] = $data['phone'];
                }
                $contact = implode(', ', $contactParts);
            }

            // Handle password update - set password if provided, or set default if agent doesn't have one
            $password = null;
            if (isset($columns['password'])) {
                // Check if agent currently has a password
                $checkStmt = $pdo->prepare("SELECT password FROM agent WHERE agent_id = ?");
                $checkStmt->execute([$data['agent_id']]);
                $currentAgent = $checkStmt->fetch(PDO::FETCH_ASSOC);
                $hasCurrentPassword = !empty($currentAgent['password']) && trim($currentAgent['password']) !== '';
                
                if (!empty($data['password'])) {
                    // New password provided
                    $password = password_hash($data['password'], PASSWORD_DEFAULT);
                } elseif (!$hasCurrentPassword) {
                    // No password provided but agent doesn't have one - set default
                    $password = password_hash('agent123', PASSWORD_DEFAULT);
                }
                // If password is empty and agent already has one, don't update (keep current)
            }

            // Build UPDATE query dynamically based on available columns
            $updateFields = ['name', 'license_no', 'contact'];
            $updateValues = [
                $data['name'],
                $data['license_number'] ?? $data['license_no'] ?? '',
                $contact
            ];

            // Add password update only if column exists and password is provided
            if (isset($columns['password']) && !empty($data['password'])) {
                $updateFields[] = 'password';
                $updateValues[] = $password;
            }

            // Add optional columns if they exist
            if (isset($columns['email'])) {
                $updateFields[] = 'email';
                $updateValues[] = $data['email'] ?? '';
            }
            if (isset($columns['phone'])) {
                $updateFields[] = 'phone';
                $updateValues[] = $data['phone'] ?? '';
            }
            if (isset($columns['license_number']) && !empty($data['license_number'])) {
                $updateFields[] = 'license_number';
                $updateValues[] = $data['license_number'];
            }
            if (isset($columns['experience'])) {
                $updateFields[] = 'experience';
                $updateValues[] = !empty($data['experience']) ? intval($data['experience']) : 0;
            }
            if (isset($columns['specialization'])) {
                $updateFields[] = 'specialization';
                $updateValues[] = !empty($data['specialization']) ? $data['specialization'] : 'Residential';
            }
            if (isset($columns['photo'])) {
                $updateFields[] = 'photo';
                $updateValues[] = $photo ?? ($agent['photo'] ?? null);
            }

            // Add WHERE clause value
            $updateValues[] = $data['agent_id'];

            // Build and execute the UPDATE query
            $setClause = implode(' = ?, ', $updateFields) . ' = ?';
            $sql = "UPDATE agent SET $setClause WHERE agent_id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($updateValues);
            
            // Sync with users table
            try {
                $agent_id = $data['agent_id'];
                $license_no = $data['license_number'] ?? $data['license_no'] ?? $agent['license_no'] ?? '';
                $agent_email = $data['email'] ?? $agent['email'] ?? '';
                $agent_name = $data['name'] ?? $agent['name'] ?? '';
                $agent_contact = $contact ?? $agent['contact'] ?? '';
                
                // Get the updated password (if it was changed)
                $updated_password = $password ?? null;
                if (!$updated_password && isset($agent['password'])) {
                    $updated_password = $agent['password']; // Keep existing password
                }
                
                // Determine username - prefer email, fallback to license_no
                $username = !empty($agent_email) ? $agent_email : $license_no;
                
                // Check if user already exists
                $checkUserStmt = $pdo->prepare("SELECT user_id FROM users WHERE license_no = ? OR email = ? OR username = ? LIMIT 1");
                $checkUserStmt->execute([$license_no, $agent_email, $username]);
                $existingUser = $checkUserStmt->fetch(PDO::FETCH_ASSOC);
                
                if ($existingUser) {
                    // Update existing user
                    if ($updated_password) {
                        $updateUserStmt = $pdo->prepare("
                            UPDATE users 
                            SET username = ?, password_hash = ?, email = ?, name = ?, contact = ?, license_no = ?, role = 'agent'
                            WHERE user_id = ?
                        ");
                        $updateUserStmt->execute([
                            $username,
                            $updated_password,
                            $agent_email ?: null,
                            $agent_name,
                            $agent_contact ?: null,
                            $license_no,
                            $existingUser['user_id']
                        ]);
                    } else {
                        $updateUserStmt = $pdo->prepare("
                            UPDATE users 
                            SET username = ?, email = ?, name = ?, contact = ?, license_no = ?, role = 'agent'
                            WHERE user_id = ?
                        ");
                        $updateUserStmt->execute([
                            $username,
                            $agent_email ?: null,
                            $agent_name,
                            $agent_contact ?: null,
                            $license_no,
                            $existingUser['user_id']
                        ]);
                    }
                    error_log("Updated user record for agent ID: $agent_id, user_id: " . $existingUser['user_id']);
                } else {
                    // Create new user record if it doesn't exist
                    $default_password = $updated_password ?: password_hash('agent123', PASSWORD_DEFAULT);
                    $insertUserStmt = $pdo->prepare("
                        INSERT INTO users (username, password_hash, email, name, contact, role, license_no, created_at)
                        VALUES (?, ?, ?, ?, ?, 'agent', ?, NOW())
                    ");
                    $insertUserStmt->execute([
                        $username,
                        $default_password,
                        $agent_email ?: null,
                        $agent_name,
                        $agent_contact ?: null,
                        $license_no
                    ]);
                    $user_id = $pdo->lastInsertId();
                    error_log("Created user record for agent ID: $agent_id, user_id: $user_id");
                }
            } catch (Exception $userEx) {
                error_log("Warning: Could not create/update user record for agent: " . $userEx->getMessage());
                // Don't fail the agent update if user update fails
            }
            
            $message = "Agent updated successfully!";
        } elseif (isset($_POST['delete_agent'])) {
            $stmt = $pdo->prepare("SELECT * FROM agent WHERE agent_id = ?");
            $stmt->execute([$data['agent_id']]);
            $agent = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($agent && isset($agent['photo'])) {
                deleteFile($agent['photo']);
            }

            // Get agent info before deletion for user cleanup
            $license_no = $agent['license_no'] ?? '';
            
            $stmt = $pdo->prepare("DELETE FROM agent WHERE agent_id = ?");
            $stmt->execute([$data['agent_id']]);
            
            // Also delete from users table if exists
            if (!empty($license_no)) {
                try {
                    $deleteUserStmt = $pdo->prepare("DELETE FROM users WHERE license_no = ? AND role = 'agent'");
                    $deleteUserStmt->execute([$license_no]);
                    error_log("Deleted user record for agent license_no: $license_no");
                } catch (Exception $userEx) {
                    error_log("Warning: Could not delete user record for agent: " . $userEx->getMessage());
                }
            }
            
            $message = "Agent deleted successfully!";
            header("Location: manage_agents.php?message=" . urlencode($message));
            exit();
        }
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
    }
}

// Fetch agents for listing
if ($action === 'list') {
    try {
        // Select all columns explicitly to ensure we get everything
        $stmt = $pdo->query("SELECT agent_id, name, email, phone, license_number, license_no, experience, specialization, photo, contact, created_date FROM agent ORDER BY agent_id DESC");
        $agents = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Debug: Log what we retrieved (can be removed in production)
        if (!empty($agents)) {
            error_log("Retrieved " . count($agents) . " agents. Sample agent data: " . print_r($agents[0] ?? [], true));
        }
    } catch (Exception $e) {
        error_log("Error fetching agents: " . $e->getMessage());
        // Fallback to SELECT * if explicit columns fail
        try {
    $stmt = $pdo->query("SELECT * FROM agent ORDER BY agent_id DESC");
    $agents = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e2) {
            error_log("Fallback query also failed: " . $e2->getMessage());
            $agents = [];
        }
    }
}

// Fetch agent for editing
if ($action === 'edit' && $agent_id) {
    $stmt = $pdo->prepare("SELECT * FROM agent WHERE agent_id = ?");
    $stmt->execute([$agent_id]);
    $agent = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$agent) {
        $message = "Agent not found!";
        $action = 'list';
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Agents - Real Estate System</title>
    <link rel="stylesheet" href="admin_dashboard.css">
    <style>
        .management-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .btn-primary {
            background: #3498db;
            color: white;
        }

        .btn-primary:hover {
            background: #2980b9;
            transform: translateY(-2px);
        }

        .btn-edit {
            background: #f39c12;
            color: white;
            padding: 0.5rem 1rem;
            font-size: 0.8rem;
        }

        .btn-delete {
            background: #e74c3c;
            color: white;
            padding: 0.5rem 1rem;
            font-size: 0.8rem;
        }

        .btn-edit:hover {
            background: #d35400;
        }

        .btn-delete:hover {
            background: #c0392b;
        }

        .form-container {
            background: rgba(255, 255, 255, 0.95);
            padding: 2rem;
            border-radius: 15px;
            box-shadow: 0 5px 25px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
            backdrop-filter: blur(10px);
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: #2c3e50;
        }

        .form-control {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #ecf0f1;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s ease;
        }

        .form-control:focus {
            outline: none;
            border-color: #3498db;
        }

        .action-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
        }

        .message {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            font-weight: 500;
        }

        .message.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .table-actions {
            display: flex;
            gap: 0.5rem;
        }

        .agent-photo {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #3498db;
            display: block;
            margin: 0 auto;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
        }

        .photo-preview {
            width: 100px;
            height: 100px;
            border-radius: 8px;
            object-fit: cover;
            margin-bottom: 1rem;
            border: 2px solid #ecf0f1;
        }

        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #7f8c8d;
        }

        /* Table styling for better visibility */
        .activity-table {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .activity-table th {
            background: linear-gradient(135deg, #3498db, #2980b9);
            color: white;
            font-weight: 600;
            padding: 1rem;
            text-align: left;
        }

        .activity-table td {
            padding: 1rem;
            color: #2c3e50;
            border-bottom: 1px solid #ecf0f1;
            vertical-align: middle;
        }

        .activity-table tbody tr {
            background: white;
            transition: background-color 0.2s ease;
        }

        .activity-table tbody tr:hover {
            background: #f8f9fa;
        }

        .activity-table tbody tr:last-child td {
            border-bottom: none;
        }

        .activity-table td strong {
            color: #2c3e50;
            font-weight: 600;
        }

        .activity-section {
            background: rgba(255, 255, 255, 0.95);
            padding: 2rem;
            border-radius: 15px;
            box-shadow: 0 5px 25px rgba(0, 0, 0, 0.1);
            backdrop-filter: blur(10px);
        }
    </style>
</head>

<body>
    <!-- Navigation -->
    <nav class="navbar">
        <div class="nav-container">
            <h1 class="nav-logo">🏠 RealEstate Pro</h1>
            <div class="nav-menu">
                <a href="admin_dashboard.php" class="nav-link">📊 Dashboard</a>
                <a href="manage_properties.php" class="nav-link">🏠 Properties</a>
                <a href="manage_agents.php" class="nav-link active">👨‍💼 Agents</a>
                <a href="manage_clients.php" class="nav-link">👥 Clients</a>
                <a href="manage_transactions.php" class="nav-link">💰 Transactions</a>
                <div class="user-info">
                    👋 Welcome, <strong><?php echo htmlspecialchars($_SESSION['name'] ?? 'Admin'); ?></strong>
                </div>
                <a href="logout.php" class="nav-link logout">🚪 Logout</a>
            </div>
        </div>
    </nav>

    <div class="container">
        <?php if ($message): ?>
            <div class="message <?php echo strpos($message, 'Error') === false ? 'success' : 'error'; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <?php if ($action === 'list'): ?>
            <div class="management-header">
                <h1>👨‍💼 Manage Agents</h1>
                <div style="display: flex; gap: 10px;">
                <a href="?action=add" class="btn btn-primary">➕ Add New Agent</a>
                    <a href="fix_agent_passwords.php" class="btn btn-warning">
                        <i class="fas fa-key"></i> Fix Agent Passwords
                    </a>
                    <a href="sync_agents_to_users.php" class="btn btn-info" target="_blank">
                        <i class="fas fa-sync"></i> Sync Agents to Users
                    </a>
                </div>
            </div>

            <div class="activity-section">
                <?php if (!empty($agents)): ?>
                    <table class="activity-table">
                        <thead>
                            <tr>
                                <th>Photo</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>License No.</th>
                                <th>Experience</th>
                                <th>Specialization</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($agents as $agent): ?>
                                <tr>
                                    <td style="text-align: center;">
                                        <?php 
                                        // Debug: Check what photo data we have
                                        // error_log("Agent photo data: " . print_r($agent, true));
                                        
                                        $photoPath = '';
                                        $photoValue = $agent['photo'] ?? null;
                                        
                                        if (!empty($photoValue) && $photoValue !== 'null' && $photoValue !== 'NULL') {
                                            $photoPath = 'uploads/' . htmlspecialchars($photoValue);
                                            $fullPath = __DIR__ . '/' . $photoPath;
                                            
                                            // Check if file exists
                                            if (file_exists($fullPath)) {
                                                echo '<img src="' . $photoPath . '" alt="Agent Photo" class="agent-photo" onerror="this.style.display=\'none\'; this.nextElementSibling.style.display=\'flex\';">';
                                                echo '<div style="width: 60px; height: 60px; border-radius: 50%; background: #ecf0f1; display: none; align-items: center; justify-content: center; font-size: 0.7rem; color: #7f8c8d; margin: 0 auto;">No Photo</div>';
                                            } else {
                                                // File doesn't exist, show placeholder
                                                echo '<div style="width: 60px; height: 60px; border-radius: 50%; background: #ecf0f1; display: flex; align-items: center; justify-content: center; font-size: 0.7rem; color: #7f8c8d; margin: 0 auto;" title="File not found: ' . htmlspecialchars($photoValue) . '">No Photo</div>';
                                            }
                                        } else {
                                            echo '<div style="width: 60px; height: 60px; border-radius: 50%; background: #ecf0f1; display: flex; align-items: center; justify-content: center; font-size: 0.7rem; color: #7f8c8d; margin: 0 auto;">No Photo</div>';
                                        }
                                        ?>
                                    </td>
                                    <td style="color: #2c3e50;"><strong><?php echo htmlspecialchars($agent['name'] ?? 'N/A'); ?></strong></td>
                                    <td style="color: #2c3e50;"><?php 
                                        $email = $agent['email'] ?? '';
                                        $contact = $agent['contact'] ?? '';
                                        if (!empty($email)) {
                                            echo htmlspecialchars($email);
                                        } elseif (!empty($contact) && filter_var($contact, FILTER_VALIDATE_EMAIL)) {
                                            echo htmlspecialchars($contact);
                                        } else {
                                            echo 'N/A';
                                        }
                                    ?></td>
                                    <td style="color: #2c3e50;"><?php 
                                        $phone = $agent['phone'] ?? '';
                                        if (!empty($phone) && $phone !== '0') {
                                            echo htmlspecialchars($phone);
                                        } else {
                                            echo 'N/A';
                                        }
                                    ?></td>
                                    <td style="color: #2c3e50;"><?php echo htmlspecialchars($agent['license_number'] ?? $agent['license_no'] ?? 'N/A'); ?></td>
                                    <td style="color: #2c3e50;"><?php 
                                        $experience = $agent['experience'] ?? null;
                                        if ($experience !== null && $experience !== '' && $experience !== '0') {
                                            echo htmlspecialchars($experience) . ' years';
                                        } else {
                                            echo '0 years';
                                        }
                                    ?></td>
                                    <td style="color: #2c3e50;"><?php 
                                        $specialization = $agent['specialization'] ?? '';
                                        if (!empty($specialization)) {
                                            echo htmlspecialchars($specialization);
                                        } else {
                                            echo 'N/A';
                                        }
                                    ?></td>
                                    <td class="table-actions">
                                        <a href="?action=edit&id=<?php echo $agent['agent_id']; ?>" class="btn btn-edit">✏️ Edit</a>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this agent?');">
                                            <input type="hidden" name="agent_id" value="<?php echo $agent['agent_id']; ?>">
                                            <button type="submit" name="delete_agent" class="btn btn-delete">🗑️ Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="empty-state">
                        <h3>👨‍💼 No Agents Found</h3>
                        <p>Start by adding your first agent to the system.</p>
                        <a href="?action=add" class="btn btn-primary" style="margin-top: 1rem;">Add First Agent</a>
                    </div>
                <?php endif; ?>
            </div>

        <?php elseif ($action === 'add' || $action === 'edit'): ?>
            <div class="management-header">
                <h1><?php echo $action === 'add' ? '➕ Add New Agent' : '✏️ Edit Agent'; ?></h1>
                <a href="manage_agents.php" class="btn btn-primary">← Back to Agents</a>
            </div>

            <div class="form-container">
                <form method="POST" enctype="multipart/form-data">
                    <?php if ($action === 'edit'): ?>
                        <input type="hidden" name="agent_id" value="<?php echo htmlspecialchars($agent['agent_id']); ?>">
                    <?php endif; ?>

                    <div class="form-group">
                        <label for="photo">Agent Photo</label>
                        <?php if ($action === 'edit' && isset($agent['photo']) && $agent['photo']): ?>
                            <div>
                                <img src="uploads/<?php echo htmlspecialchars($agent['photo']); ?>" alt="Current Photo" class="photo-preview">
                            </div>
                        <?php endif; ?>
                        <input type="file" id="photo" name="photo" class="form-control" accept="image/*">
                        <small style="color: #7f8c8d; font-size: 0.8rem;">Recommended: Square image, max 5MB</small>
                    </div>

                    <div class="form-group">
                        <label for="name">Full Name *</label>
                        <input type="text" id="name" name="name" class="form-control"
                            value="<?php echo htmlspecialchars($agent['name'] ?? ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" class="form-control"
                            value="<?php echo htmlspecialchars($agent['email'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" class="form-control"
                            value="<?php echo htmlspecialchars($agent['phone'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="license_number">License Number *</label>
                        <input type="text" id="license_number" name="license_number" class="form-control"
                            value="<?php echo htmlspecialchars($agent['license_number'] ?? $agent['license_no'] ?? ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="experience">Experience (Years)</label>
                        <input type="number" id="experience" name="experience" class="form-control"
                            value="<?php echo htmlspecialchars($agent['experience'] ?? '0'); ?>" min="0" max="50">
                    </div>

                    <div class="form-group">
                        <label for="specialization">Specialization</label>
                        <select id="specialization" name="specialization" class="form-control">
                            <option value="">Select Specialization</option>
                            <option value="Residential" <?php echo (isset($agent['specialization']) && $agent['specialization'] === 'Residential') ? 'selected' : ''; ?>>Residential</option>
                            <option value="Commercial" <?php echo (isset($agent['specialization']) && $agent['specialization'] === 'Commercial') ? 'selected' : ''; ?>>Commercial</option>
                            <option value="Luxury" <?php echo (isset($agent['specialization']) && $agent['specialization'] === 'Luxury') ? 'selected' : ''; ?>>Luxury</option>
                            <option value="Rental" <?php echo (isset($agent['specialization']) && $agent['specialization'] === 'Rental') ? 'selected' : ''; ?>>Rental</option>
                            <option value="Investment" <?php echo (isset($agent['specialization']) && $agent['specialization'] === 'Investment') ? 'selected' : ''; ?>>Investment</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="contact">Contact Information</label>
                        <input type="text" id="contact" name="contact" class="form-control"
                            value="<?php echo htmlspecialchars($agent['contact'] ?? ''); ?>">
                        <small style="color: #7f8c8d;">Additional contact information</small>
                    </div>

                    <div class="form-group">
                        <label for="password"><?php echo $action === 'add' ? 'Password *' : 'New Password (leave blank to keep current)'; ?></label>
                        <input type="password" id="password" name="password" class="form-control" 
                            <?php echo $action === 'add' ? 'required minlength="6"' : ''; ?>
                            placeholder="<?php echo $action === 'add' ? 'Enter password (min 6 characters)' : 'Enter new password to change'; ?>">
                        <small style="color: #7f8c8d; font-size: 0.8rem;">
                            <?php echo $action === 'add' ? 'Minimum 6 characters. Default will be "agent123" if left blank.' : 'Minimum 6 characters. Leave blank to keep current password.'; ?>
                        </small>
                    </div>

                    <div class="action-buttons">
                        <button type="submit" name="<?php echo $action === 'add' ? 'add_agent' : 'edit_agent'; ?>" class="btn btn-primary">
                            <?php echo $action === 'add' ? 'Add Agent' : 'Update Agent'; ?>
                        </button>
                        <a href="manage_agents.php" class="btn" style="background: #95a5a6; color: white;">Cancel</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <script>
        // Photo preview functionality
        document.getElementById('photo')?.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    let preview = document.querySelector('.photo-preview');
                    if (!preview) {
                        preview = document.createElement('img');
                        preview.className = 'photo-preview';
                        this.parentNode.insertBefore(preview, this);
                    }
                    preview.src = e.target.result;
                }
                reader.readAsDataURL(file);
            }
        });
    </script>
</body>

</html>