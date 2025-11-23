<?php
require_once 'autoload.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config.php';
require_once 'functions.php';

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
$client_id = $_GET['id'] ?? null;
$message = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = array_map('sanitizeInput', $_POST);

    try {
        if (isset($_POST['add_client'])) {
            // Check which columns exist in the client table
            $columns = [];
            try {
                $checkStmt = $pdo->query("SHOW COLUMNS FROM client");
                $columnResults = $checkStmt->fetchAll(PDO::FETCH_COLUMN);
                $columns = array_flip($columnResults);
            } catch (Exception $e) {
                // If we can't check, use minimal required columns
                $columns = ['name' => true, 'contact' => true, 'password' => true];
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

            // Set default password for new client
            $defaultPassword = password_hash('client123', PASSWORD_DEFAULT);

            // Build INSERT query dynamically based on available columns
            $insertFields = ['name', 'contact'];
            $insertValues = [
                $data['name'],
                $contact
            ];

            // Add password only if column exists
            if (isset($columns['password'])) {
                $insertFields[] = 'password';
                $insertValues[] = $defaultPassword;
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
            if (isset($columns['address'])) {
                $insertFields[] = 'address';
                $insertValues[] = $data['address'] ?? '';
            }
            if (isset($columns['created_date'])) {
                $insertFields[] = 'created_date';
                $insertValues[] = date('Y-m-d H:i:s');
            }

            // Build and execute the INSERT query
            $placeholders = str_repeat('?,', count($insertValues) - 1) . '?';
            $sql = "INSERT INTO client (" . implode(', ', $insertFields) . ") VALUES ($placeholders)";
            
            $stmt = $pdo->prepare($sql);
            if (!$stmt) {
                throw new Exception("SQL Prepare failed: " . print_r($pdo->errorInfo(), true));
            }
            
            $result = $stmt->execute($insertValues);
            if (!$result) {
                throw new Exception("SQL Execute failed: " . print_r($stmt->errorInfo(), true));
            }
            
            $message = "Client added successfully!";
        } elseif (isset($_POST['edit_client'])) {
            $client_id = intval($data['client_id']);
            $source_table = $_POST['source_table'] ?? $_SESSION['client_source_table'] ?? 'client';
            
            // Determine which table to update based on source
            if ($source_table === 'clients') {
                // Update clients table (added by agents)
                $columns = [];
                try {
                    $checkStmt = $pdo->query("SHOW COLUMNS FROM clients");
                    $columnResults = $checkStmt->fetchAll(PDO::FETCH_COLUMN);
                    $columns = array_flip($columnResults);
                } catch (Exception $e) {
                    $columns = ['name' => true, 'email' => true, 'phone' => true];
                }
                $contact = ''; // Not used for clients table
            } else {
                // Update client table (singular)
                $columns = [];
                try {
                    $checkStmt = $pdo->query("SHOW COLUMNS FROM client");
                    $columnResults = $checkStmt->fetchAll(PDO::FETCH_COLUMN);
                    $columns = array_flip($columnResults);
                } catch (Exception $e) {
                    // If we can't check, use minimal required columns
                    $columns = ['name' => true, 'contact' => true];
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
            }

            // Build UPDATE query dynamically based on available columns
            if ($source_table === 'clients') {
                // For clients table, use email and phone directly
                $updateFields = ['name'];
                $updateValues = [$data['name']];
                
                if (isset($columns['email'])) {
                    $updateFields[] = 'email';
                    $updateValues[] = $data['email'] ?? '';
                }
                if (isset($columns['phone'])) {
                    $updateFields[] = 'phone';
                    $updateValues[] = $data['phone'] ?? '';
                }
            } else {
                // For client table, use contact field
                $updateFields = ['name', 'contact'];
                $updateValues = [
                    $data['name'],
                    $contact
                ];

                // Add optional columns if they exist
                if (isset($columns['email'])) {
                    $updateFields[] = 'email';
                    $updateValues[] = $data['email'] ?? '';
                }
                if (isset($columns['phone'])) {
                    $updateFields[] = 'phone';
                    $updateValues[] = $data['phone'] ?? '';
                }
                if (isset($columns['address'])) {
                    $updateFields[] = 'address';
                    $updateValues[] = $data['address'] ?? '';
                }
            }

            // Add WHERE clause value
            $updateValues[] = $data['client_id'];

            // Build and execute the UPDATE query
            $setClause = implode(' = ?, ', $updateFields) . ' = ?';
            if ($source_table === 'clients') {
                $sql = "UPDATE clients SET $setClause WHERE client_id = ?";
            } else {
                $sql = "UPDATE client SET $setClause WHERE client_id = ?";
            }
            
            $stmt = $pdo->prepare($sql);
            if (!$stmt) {
                throw new Exception("SQL Prepare failed: " . print_r($pdo->errorInfo(), true));
            }
            
            $result = $stmt->execute($updateValues);
            if (!$result) {
                throw new Exception("SQL Execute failed: " . print_r($stmt->errorInfo(), true));
            }
            
            $message = "Client updated successfully!";
        } elseif (isset($_POST['delete_client'])) {
            $client_id = intval($data['client_id']);
            $source_table = $_POST['source_table'] ?? 'client';
            
            // Delete from the appropriate table
            if ($source_table === 'clients') {
                $stmt = $pdo->prepare("DELETE FROM clients WHERE client_id = ?");
            } else {
                $stmt = $pdo->prepare("DELETE FROM client WHERE client_id = ?");
            }
            $stmt->execute([$client_id]);
            $message = "Client deleted successfully!";
            header("Location: manage_clients.php?message=" . urlencode($message));
            exit();
        }
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
    }
}

// Fetch clients for listing - from both client and clients tables
if ($action === 'list') {
    $all_clients = [];
    
    // Get clients from 'client' table (singular)
    try {
        $stmt = $pdo->query("SELECT *, 'client' as source_table FROM client ORDER BY client_id DESC");
        $client_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($client_results as $client) {
            $all_clients[] = $client;
        }
    } catch (PDOException $e) {
        // Ignore if table doesn't exist
    }
    
    // Get clients from 'clients' table (plural) - added by agents
    try {
        $stmt = $pdo->query("SELECT *, 'clients' as source_table FROM clients ORDER BY created_at DESC");
        $clients_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($clients_results as $client) {
            // Format contact field if needed
            if (empty($client['contact']) && !empty($client['email'])) {
                $client['contact'] = $client['email'];
            }
            $all_clients[] = $client;
        }
    } catch (PDOException $e) {
        // Ignore if table doesn't exist
    }
    
    // Sort all clients by created_at or client_id (most recent first)
    usort($all_clients, function($a, $b) {
        $dateA = $a['created_at'] ?? $a['created_date'] ?? '';
        $dateB = $b['created_at'] ?? $b['created_date'] ?? '';
        if ($dateA && $dateB) {
            return strtotime($dateB) - strtotime($dateA);
        }
        // Fallback to client_id
        return ($b['client_id'] ?? 0) - ($a['client_id'] ?? 0);
    });
    
    $clients = $all_clients;
}

// Fetch client for viewing or editing - check both tables
if (($action === 'view' || $action === 'edit') && $client_id) {
    $client = null;
    $source_table = null;
    $agent_info = null; // Store agent information if client was added by an agent
    
    // Try client table first
    try {
        $stmt = $pdo->prepare("SELECT *, 'client' as source_table FROM client WHERE client_id = ?");
        $stmt->execute([$client_id]);
        $client = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($client) {
            $source_table = 'client';
        }
    } catch (PDOException $e) {
        // Ignore if table doesn't exist
    }
    
    // If not found, try clients table
    if (!$client) {
        try {
            $stmt = $pdo->prepare("SELECT *, 'clients' as source_table FROM clients WHERE client_id = ?");
            $stmt->execute([$client_id]);
            $client = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($client) {
                $source_table = 'clients';
                // Format contact field if needed
                if (empty($client['contact']) && !empty($client['email'])) {
                    $client['contact'] = $client['email'];
                }
                
                // If client was added by an agent, fetch agent information
                if (!empty($client['created_by_agent_id'])) {
                    try {
                        // First try to get agent info from agent table
                        $agentStmt = $pdo->prepare("SELECT agent_id, name, license_no, email, contact, phone FROM agent WHERE agent_id = ? LIMIT 1");
                        $agentStmt->execute([$client['created_by_agent_id']]);
                        $agent_info = $agentStmt->fetch(PDO::FETCH_ASSOC);
                        
                        // If not found in agent table, try users table
                        if (!$agent_info) {
                            $userStmt = $pdo->prepare("SELECT u.user_id, u.name, u.email, u.license_no, u.contact FROM users u WHERE u.user_id = ? AND u.role = 'agent' LIMIT 1");
                            $userStmt->execute([$client['created_by_agent_id']]);
                            $user_agent = $userStmt->fetch(PDO::FETCH_ASSOC);
                            if ($user_agent) {
                                // Try to find corresponding agent record via license_no
                                if (!empty($user_agent['license_no'])) {
                                    $agentStmt2 = $pdo->prepare("SELECT agent_id, name, license_no, email, contact, phone FROM agent WHERE license_no = ? LIMIT 1");
                                    $agentStmt2->execute([$user_agent['license_no']]);
                                    $agent_info = $agentStmt2->fetch(PDO::FETCH_ASSOC);
                                }
                                // If still no agent record, use user info
                                if (!$agent_info) {
                                    $agent_info = $user_agent;
                                }
                            }
                        }
                    } catch (PDOException $e) {
                        error_log("Error fetching agent info: " . $e->getMessage());
                    }
                }
            }
        } catch (PDOException $e) {
            // Ignore if table doesn't exist
        }
    }

    if (!$client) {
        $message = "Client not found!";
        $action = 'list';
    } else {
        // Store source table for update/delete operations
        $_SESSION['client_source_table'] = $source_table;
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Clients - Real Estate System</title>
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

        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #7f8c8d;
        }

        .activity-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .activity-table thead {
            background: #2c3e50;
            color: white;
        }

        .activity-table th {
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            color: white;
        }

        .activity-table td {
            padding: 1rem;
            border-bottom: 1px solid #ecf0f1;
            color: #2c3e50;
        }

        .activity-table tbody tr:hover {
            background-color: rgba(52, 152, 219, 0.1);
        }

        .activity-table tbody tr:last-child td {
            border-bottom: none;
        }

        .activity-table td strong {
            color: #2c3e50;
            font-weight: 600;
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
                <a href="manage_agents.php" class="nav-link">👨‍💼 Agents</a>
                <a href="manage_clients.php" class="nav-link active">👥 Clients</a>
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
                <h1>👥 Manage Clients</h1>
                <a href="?action=add" class="btn btn-primary">➕ Add New Client</a>
            </div>

            <div class="activity-section">
                <?php if (!empty($clients)): ?>
                    <table class="activity-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Address</th>
                                <th>Contact</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($clients as $client): ?>
                                <tr>
                                    <td style="color: #2c3e50;"><?php echo htmlspecialchars($client['client_id']); ?></td>
                                    <td style="color: #2c3e50;">
                                        <strong><?php echo htmlspecialchars($client['name']); ?></strong>
                                        <?php if (isset($client['source_table']) && $client['source_table'] === 'clients'): ?>
                                            <br><small style="color: #7f8c8d; font-size: 0.75rem;">
                                                <i class="fas fa-user-tie"></i> Added by Agent
                                                <?php if (!empty($client['created_by_agent_id'])): ?>
                                                    (Agent ID: <?php echo $client['created_by_agent_id']; ?>)
                                                <?php endif; ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>
                                    <td style="color: #2c3e50;"><?php echo htmlspecialchars($client['email'] ?? 'N/A'); ?></td>
                                    <td style="color: #2c3e50;"><?php echo htmlspecialchars($client['phone'] ?? 'N/A'); ?></td>
                                    <td style="color: #2c3e50;"><?php echo htmlspecialchars($client['address'] ?? 'N/A'); ?></td>
                                    <td style="color: #2c3e50;"><?php echo htmlspecialchars($client['contact'] ?? $client['email'] ?? 'N/A'); ?></td>
                                    <td class="table-actions">
                                        <a href="?action=view&id=<?php echo $client['client_id']; ?>&source_table=<?php echo htmlspecialchars($client['source_table'] ?? 'client'); ?>" class="btn btn-edit">👁️ View</a>
                                        <a href="?action=edit&id=<?php echo $client['client_id']; ?>&source_table=<?php echo htmlspecialchars($client['source_table'] ?? 'client'); ?>" class="btn btn-edit">✏️ Edit</a>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this client?');">
                                            <input type="hidden" name="client_id" value="<?php echo $client['client_id']; ?>">
                                            <input type="hidden" name="source_table" value="<?php echo htmlspecialchars($client['source_table'] ?? 'client'); ?>">
                                            <button type="submit" name="delete_client" class="btn btn-delete">🗑️ Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="empty-state">
                        <h3>👥 No Clients Found</h3>
                        <p>Start by adding your first client to the system.</p>
                        <a href="?action=add" class="btn btn-primary" style="margin-top: 1rem;">Add First Client</a>
                    </div>
                <?php endif; ?>
            </div>

        <?php elseif ($action === 'view'): ?>
            <div class="management-header">
                <h1>👁️ Client Details</h1>
                <a href="manage_clients.php" class="btn btn-primary">← Back to Clients</a>
            </div>

            <div class="form-container">
                <?php if ($client): ?>
                    <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);">
                        <h2 style="color: #2c3e50; margin-bottom: 1.5rem; border-bottom: 2px solid #3498db; padding-bottom: 0.5rem;">
                            <?php echo htmlspecialchars($client['name']); ?>
                        </h2>
                        
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
                            <div>
                                <label style="font-weight: 600; color: #7f8c8d; display: block; margin-bottom: 0.5rem;">Client ID</label>
                                <p style="color: #2c3e50; font-size: 1.1rem;"><?php echo htmlspecialchars($client['client_id']); ?></p>
                            </div>
                            
                            <div>
                                <label style="font-weight: 600; color: #7f8c8d; display: block; margin-bottom: 0.5rem;">Email Address</label>
                                <p style="color: #2c3e50; font-size: 1.1rem;"><?php echo htmlspecialchars($client['email'] ?? 'N/A'); ?></p>
                            </div>
                            
                            <div>
                                <label style="font-weight: 600; color: #7f8c8d; display: block; margin-bottom: 0.5rem;">Phone Number</label>
                                <p style="color: #2c3e50; font-size: 1.1rem;"><?php echo htmlspecialchars($client['phone'] ?? 'N/A'); ?></p>
                            </div>
                            
                            <div>
                                <label style="font-weight: 600; color: #7f8c8d; display: block; margin-bottom: 0.5rem;">Contact</label>
                                <p style="color: #2c3e50; font-size: 1.1rem;"><?php echo htmlspecialchars($client['contact'] ?? $client['email'] ?? 'N/A'); ?></p>
                            </div>
                            
                            <div>
                                <label style="font-weight: 600; color: #7f8c8d; display: block; margin-bottom: 0.5rem;">Address</label>
                                <p style="color: #2c3e50; font-size: 1.1rem;"><?php echo htmlspecialchars($client['address'] ?? 'N/A'); ?></p>
                            </div>
                            
                            <div>
                                <label style="font-weight: 600; color: #7f8c8d; display: block; margin-bottom: 0.5rem;">Created Date</label>
                                <p style="color: #2c3e50; font-size: 1.1rem;">
                                    <?php 
                                    $created_date = $client['created_at'] ?? $client['created_date'] ?? 'N/A';
                                    if ($created_date !== 'N/A' && !empty($created_date)) {
                                        echo date('M j, Y g:i A', strtotime($created_date));
                                    } else {
                                        echo 'N/A';
                                    }
                                    ?>
                                </p>
                            </div>
                        </div>
                        
                        <?php if (isset($client['source_table']) && $client['source_table'] === 'clients' && !empty($client['created_by_agent_id'])): ?>
                            <div style="background: #e8f4f8; padding: 1.5rem; border-radius: 8px; border-left: 4px solid #3498db; margin-top: 2rem;">
                                <h3 style="color: #2c3e50; margin-bottom: 1rem; display: flex; align-items: center;">
                                    <i class="fas fa-user-tie" style="margin-right: 0.5rem; color: #3498db;"></i>
                                    Added by Agent
                                </h3>
                                
                                <?php if ($agent_info): ?>
                                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1rem;">
                                        <div>
                                            <label style="font-weight: 600; color: #7f8c8d; display: block; margin-bottom: 0.5rem;">Agent Name</label>
                                            <p style="color: #2c3e50; font-size: 1.1rem; font-weight: 500;">
                                                <?php echo htmlspecialchars($agent_info['name'] ?? 'N/A'); ?>
                                            </p>
                                        </div>
                                        
                                        <?php if (!empty($agent_info['license_no'])): ?>
                                            <div>
                                                <label style="font-weight: 600; color: #7f8c8d; display: block; margin-bottom: 0.5rem;">License Number</label>
                                                <p style="color: #2c3e50; font-size: 1.1rem;">
                                                    <code style="background: #f8f9fa; padding: 0.25rem 0.5rem; border-radius: 4px;">
                                                        <?php echo htmlspecialchars($agent_info['license_no']); ?>
                                                    </code>
                                                </p>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($agent_info['email'])): ?>
                                            <div>
                                                <label style="font-weight: 600; color: #7f8c8d; display: block; margin-bottom: 0.5rem;">Agent Email</label>
                                                <p style="color: #2c3e50; font-size: 1.1rem;">
                                                    <a href="mailto:<?php echo htmlspecialchars($agent_info['email']); ?>" style="color: #3498db; text-decoration: none;">
                                                        <?php echo htmlspecialchars($agent_info['email']); ?>
                                                    </a>
                                                </p>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($agent_info['contact']) || !empty($agent_info['phone'])): ?>
                                            <div>
                                                <label style="font-weight: 600; color: #7f8c8d; display: block; margin-bottom: 0.5rem;">Agent Contact</label>
                                                <p style="color: #2c3e50; font-size: 1.1rem;">
                                                    <?php echo htmlspecialchars($agent_info['contact'] ?? $agent_info['phone'] ?? 'N/A'); ?>
                                                </p>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($agent_info['agent_id'])): ?>
                                            <div>
                                                <label style="font-weight: 600; color: #7f8c8d; display: block; margin-bottom: 0.5rem;">Agent ID</label>
                                                <p style="color: #2c3e50; font-size: 1.1rem;">
                                                    <?php echo htmlspecialchars($agent_info['agent_id']); ?>
                                                </p>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if (!empty($agent_info['agent_id'])): ?>
                                        <div style="margin-top: 1rem;">
                                            <a href="manage_agents.php?action=view&id=<?php echo $agent_info['agent_id']; ?>" 
                                               class="btn btn-primary" 
                                               style="display: inline-block; padding: 0.5rem 1rem; text-decoration: none;">
                                                <i class="fas fa-user-tie"></i> View Agent Profile
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <p style="color: #7f8c8d;">
                                        <i class="fas fa-info-circle"></i> 
                                        Agent information not available (Agent ID: <?php echo htmlspecialchars($client['created_by_agent_id']); ?>)
                                    </p>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        
                        <div class="action-buttons" style="margin-top: 2rem;">
                            <a href="?action=edit&id=<?php echo $client['client_id']; ?>&source_table=<?php echo htmlspecialchars($source_table ?? 'client'); ?>" class="btn btn-primary">✏️ Edit Client</a>
                            <a href="manage_clients.php" class="btn" style="background: #95a5a6; color: white;">← Back to List</a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="message error">
                        Client not found!
                    </div>
                    <a href="manage_clients.php" class="btn btn-primary">← Back to Clients</a>
                <?php endif; ?>
            </div>

        <?php elseif ($action === 'add' || $action === 'edit'): 
            // Determine source table for edit form
            $source_table = $client['source_table'] ?? 'client';
        ?>
            <div class="management-header">
                <h1><?php echo $action === 'add' ? '➕ Add New Client' : '✏️ Edit Client'; ?></h1>
                <a href="manage_clients.php" class="btn btn-primary">← Back to Clients</a>
            </div>

            <div class="form-container">
                <form method="POST">
                    <?php if ($action === 'edit'): ?>
                        <input type="hidden" name="client_id" value="<?php echo htmlspecialchars($client['client_id']); ?>">
                        <input type="hidden" name="source_table" value="<?php echo htmlspecialchars($source_table ?? 'client'); ?>">
                    <?php endif; ?>

                    <div class="form-group">
                        <label for="name">Full Name *</label>
                        <input type="text" id="name" name="name" class="form-control"
                            value="<?php echo htmlspecialchars($client['name'] ?? ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" class="form-control"
                            value="<?php echo htmlspecialchars($client['email'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" class="form-control"
                            value="<?php echo htmlspecialchars($client['phone'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="address">Address</label>
                        <textarea id="address" name="address" class="form-control" rows="3"><?php echo htmlspecialchars($client['address'] ?? ''); ?></textarea>
                    </div>

                    <div class="form-group">
                        <label for="contact">Contact Information</label>
                        <input type="text" id="contact" name="contact" class="form-control"
                            value="<?php echo htmlspecialchars($client['contact'] ?? ''); ?>">
                        <small style="color: #7f8c8d;">If email/phone not available, use this field for contact info</small>
                    </div>

                    <div class="action-buttons">
                        <button type="submit" name="<?php echo $action === 'add' ? 'add_client' : 'edit_client'; ?>" class="btn btn-primary">
                            <?php echo $action === 'add' ? 'Add Client' : 'Update Client'; ?>
                        </button>
                        <a href="manage_clients.php" class="btn" style="background: #95a5a6; color: white;">Cancel</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>
</body>

</html>