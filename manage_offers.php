<?php
// manage_offers.php - Offer Management
require_once 'config.php';
require_once 'functions.php';

/**
 * Helper function to pass values by reference for bind_param
 */
function refValues($arr) {
    if (strnatcmp(phpversion(),'5.3') >= 0) {
        $refs = [];
        foreach($arr as $key => $value) {
            $refs[$key] = &$arr[$key];
        }
        return $refs;
    }
    return $arr;
}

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

// Handle offer actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $conn = getDBConnection();

        if (isset($_POST['accept_offer'])) {
            $offer_id = intval($_POST['offer_id']);
            $offer_type = sanitizeInput($_POST['offer_type'] ?? 'property_offers'); // 'property_offers' or 'offer'
            $final_price = floatval($_POST['final_price']);

            // Start transaction
            $conn->begin_transaction();
            
            try {
                if ($offer_type === 'property_offers') {
                    // Handle property_offers table
                    // Get offer details
                    $stmt = $conn->prepare("SELECT prop_id, offer_amount, buyer_name, buyer_email FROM property_offers WHERE offer_id = ?");
                    $stmt->bind_param("i", $offer_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($result->num_rows === 0) {
                        throw new Exception("Offer not found");
                    }
                    $offer = $result->fetch_assoc();
                    $stmt->close();
                    
                    $prop_id = $offer['prop_id'];
                    
                    // Update offer status
                    $stmt = $conn->prepare("UPDATE property_offers SET status = 'Accepted', responded_at = NOW() WHERE offer_id = ?");
                    $stmt->bind_param("i", $offer_id);
                    $stmt->execute();
                    $stmt->close();
                    
                    // Create transaction - transaction table requires offer_id from 'offer' table
                    // So we need to create a corresponding offer record first
                    $transaction_created = false;
                    $txn_id = null;
                    
                    try {
                        // Check which columns exist in the client table (do this once, outside conditionals)
                        $clientColumns = [];
                        $colResult = $conn->query("SHOW COLUMNS FROM client");
                        if ($colResult) {
                            while ($row = $colResult->fetch_assoc()) {
                                $clientColumns[strtolower($row['Field'])] = $row['Field'];
                            }
                            $colResult->close();
                        }
                        
                        // Find client_id - prioritize client table, then users table
                        $client_id = null;
                        if (!empty($offer['buyer_email'])) {
                            
                            // Build WHERE clause dynamically based on available columns
                            $whereClauses = [];
                            $bindTypes = '';
                            $bindValues = [];
                            
                            if (isset($clientColumns['email'])) {
                                $whereClauses[] = "email = ?";
                                $bindTypes .= 's';
                                $bindValues[] = $offer['buyer_email'];
                            }
                            
                            if (isset($clientColumns['contact'])) {
                                $whereClauses[] = "contact LIKE ?";
                                $bindTypes .= 's';
                                $bindValues[] = "%" . $offer['buyer_email'] . "%";
                            }
                            
                            // First try client table (preferred for foreign key constraints)
                            if (!empty($whereClauses)) {
                                $clientStmt = $conn->prepare("SELECT client_id FROM client WHERE (" . implode(' OR ', $whereClauses) . ") LIMIT 1");
                                if ($clientStmt) {
                                    // Use call_user_func_array for dynamic bind_param
                                    array_unshift($bindValues, $bindTypes);
                                    call_user_func_array([$clientStmt, 'bind_param'], refValues($bindValues));
                                    $clientStmt->execute();
                                    $clientResult = $clientStmt->get_result();
                                    if ($clientResult->num_rows > 0) {
                                        $clientRow = $clientResult->fetch_assoc();
                                        $client_id = $clientRow['client_id'];
                                    }
                                    $clientStmt->close();
                                }
                            }
                            
                            // If not found in client table, try users table
                            if (!$client_id) {
                                $clientStmt = $conn->prepare("SELECT user_id FROM users WHERE email = ? AND role = 'client' LIMIT 1");
                                $clientStmt->bind_param("s", $offer['buyer_email']);
                                $clientStmt->execute();
                                $clientResult = $clientStmt->get_result();
                                if ($clientResult->num_rows > 0) {
                                    $clientRow = $clientResult->fetch_assoc();
                                    $user_id = $clientRow['user_id'];
                                    
                                    // Try to find or create corresponding client record
                                    // Check if client exists with this user_id or email/contact
                                    $checkWhereClauses = [];
                                    $checkBindTypes = '';
                                    $checkBindValues = [];
                                    
                                    if (isset($clientColumns['email'])) {
                                        $checkWhereClauses[] = "email = ?";
                                        $checkBindTypes .= 's';
                                        $checkBindValues[] = $offer['buyer_email'];
                                    }
                                    
                                    if (isset($clientColumns['contact'])) {
                                        $checkWhereClauses[] = "contact LIKE ?";
                                        $checkBindTypes .= 's';
                                        $checkBindValues[] = "%" . $offer['buyer_email'] . "%";
                                    }
                                    
                                    if (!empty($checkWhereClauses)) {
                                        $checkClientStmt = $conn->prepare("SELECT client_id FROM client WHERE (" . implode(' OR ', $checkWhereClauses) . ") LIMIT 1");
                                        if ($checkClientStmt) {
                                            array_unshift($checkBindValues, $checkBindTypes);
                                            call_user_func_array([$checkClientStmt, 'bind_param'], refValues($checkBindValues));
                                            $checkClientStmt->execute();
                                            $checkResult = $checkClientStmt->get_result();
                                            if ($checkResult->num_rows > 0) {
                                                $checkRow = $checkResult->fetch_assoc();
                                                $client_id = $checkRow['client_id'];
                                            }
                                            $checkClientStmt->close();
                                        }
                                    }
                                    
                                    if (!$client_id) {
                                        // Create a client record if it doesn't exist
                                        try {
                                            // Build INSERT dynamically based on available columns
                                            $insertFields = ['name'];
                                            $insertValues = [$offer['buyer_name'] ?? 'Client'];
                                            $insertPlaceholders = ['?'];
                                            
                                            if (isset($clientColumns['email'])) {
                                                $insertFields[] = 'email';
                                                $insertValues[] = $offer['buyer_email'];
                                                $insertPlaceholders[] = '?';
                                            }
                                            
                                            if (isset($clientColumns['contact'])) {
                                                $insertFields[] = 'contact';
                                                $insertValues[] = $offer['buyer_email'];
                                                $insertPlaceholders[] = '?';
                                            }
                                            
                                            if (isset($clientColumns['created_date'])) {
                                                $insertFields[] = 'created_date';
                                                $insertValues[] = date('Y-m-d H:i:s');
                                                $insertPlaceholders[] = '?';
                                            } elseif (isset($clientColumns['created_at'])) {
                                                $insertFields[] = 'created_at';
                                                $insertValues[] = date('Y-m-d H:i:s');
                                                $insertPlaceholders[] = '?';
                                            }
                                            
                                            if (isset($clientColumns['password'])) {
                                                $insertFields[] = 'password';
                                                $insertValues[] = password_hash('client123', PASSWORD_DEFAULT);
                                                $insertPlaceholders[] = '?';
                                            }
                                            
                                            $insertSql = "INSERT INTO client (" . implode(', ', $insertFields) . ") VALUES (" . implode(', ', $insertPlaceholders) . ")";
                                            $createClientStmt = $conn->prepare($insertSql);
                                            if ($createClientStmt) {
                                                $bindTypes = str_repeat('s', count($insertValues));
                                                array_unshift($insertValues, $bindTypes);
                                                call_user_func_array([$createClientStmt, 'bind_param'], refValues($insertValues));
                                                if ($createClientStmt->execute()) {
                                                    $client_id = $conn->insert_id;
                                                    error_log("Created new client record ID: $client_id for user_id: $user_id");
                                                }
                                                $createClientStmt->close();
                                            }
                                        } catch (Exception $createEx) {
                                            error_log("Could not create client record: " . $createEx->getMessage());
                                            // Fallback: use user_id as client_id (might work if no FK constraint)
                                            $client_id = $user_id;
                                        }
                                    }
                                    $clientStmt->close();
                                } else {
                                    $clientStmt->close();
                                }
                            }
                        }
                        
                        // If still no client_id, create one from buyer info
                        if (!$client_id && !empty($offer['buyer_email'])) {
                            try {
                                // Build INSERT dynamically based on available columns
                                $insertFields = ['name'];
                                $insertValues = [$offer['buyer_name'] ?? 'Client'];
                                $insertPlaceholders = ['?'];
                                
                                if (isset($clientColumns['email'])) {
                                    $insertFields[] = 'email';
                                    $insertValues[] = $offer['buyer_email'];
                                    $insertPlaceholders[] = '?';
                                }
                                
                                if (isset($clientColumns['contact'])) {
                                    $insertFields[] = 'contact';
                                    $insertValues[] = $offer['buyer_email'];
                                    $insertPlaceholders[] = '?';
                                }
                                
                                if (isset($clientColumns['created_date'])) {
                                    $insertFields[] = 'created_date';
                                    $insertValues[] = date('Y-m-d H:i:s');
                                    $insertPlaceholders[] = '?';
                                } elseif (isset($clientColumns['created_at'])) {
                                    $insertFields[] = 'created_at';
                                    $insertValues[] = date('Y-m-d H:i:s');
                                    $insertPlaceholders[] = '?';
                                }
                                
                                if (isset($clientColumns['password'])) {
                                    $insertFields[] = 'password';
                                    $insertValues[] = password_hash('client123', PASSWORD_DEFAULT);
                                    $insertPlaceholders[] = '?';
                                }
                                
                                $insertSql = "INSERT INTO client (" . implode(', ', $insertFields) . ") VALUES (" . implode(', ', $insertPlaceholders) . ")";
                                $createClientStmt = $conn->prepare($insertSql);
                                if ($createClientStmt) {
                                    $bindTypes = str_repeat('s', count($insertValues));
                                    array_unshift($insertValues, $bindTypes);
                                    call_user_func_array([$createClientStmt, 'bind_param'], refValues($insertValues));
                                    if ($createClientStmt->execute()) {
                                        $client_id = $conn->insert_id;
                                        error_log("Created new client record ID: $client_id from buyer info");
                                    }
                                    $createClientStmt->close();
                                }
                            } catch (Exception $createEx) {
                                error_log("Could not create client record from buyer info: " . $createEx->getMessage());
                            }
                        }
                        
                        // Create a corresponding offer record in 'offer' table for transaction reference
                        if ($client_id) {
                            $tempOfferStmt = $conn->prepare("INSERT INTO offer (prop_id, client_id, amount, date, status) VALUES (?, ?, ?, CURDATE(), 'Accepted')");
                            $tempOfferStmt->bind_param("iid", $prop_id, $client_id, $final_price);
                            if (!$tempOfferStmt->execute()) {
                                throw new Exception("Failed to create offer record: " . $tempOfferStmt->error);
                            }
                            $temp_offer_id = $conn->insert_id;
                            $tempOfferStmt->close();
                            
                            error_log("Created temporary offer ID: $temp_offer_id for property_offers ID: $offer_id, prop_id: $prop_id, client_id: $client_id, final_price: $final_price");
                            
                            // Now create the transaction
                            // Check if txn_id has AUTO_INCREMENT
                            $checkAutoIncrement = $conn->query("SHOW COLUMNS FROM transaction WHERE Field = 'txn_id' AND Extra LIKE '%auto_increment%'");
                            $hasAutoIncrement = ($checkAutoIncrement && $checkAutoIncrement->num_rows > 0);
                            if ($checkAutoIncrement) {
                                $checkAutoIncrement->close();
                            }
                            
                            if ($hasAutoIncrement) {
                                $stmt = $conn->prepare("INSERT INTO transaction (offer_id, final_price, date, status) VALUES (?, ?, CURDATE(), 'In Escrow')");
                                $stmt->bind_param("id", $temp_offer_id, $final_price);
                            } else {
                                // Get next txn_id manually
                                $maxIdResult = $conn->query("SELECT COALESCE(MAX(txn_id), 0) + 1 AS next_id FROM transaction");
                                if ($maxIdResult) {
                                    $maxRow = $maxIdResult->fetch_assoc();
                                    $next_txn_id = $maxRow['next_id'];
                                    $maxIdResult->close();
                                } else {
                                    $next_txn_id = 1;
                                }
                                $stmt = $conn->prepare("INSERT INTO transaction (txn_id, offer_id, final_price, date, status) VALUES (?, ?, ?, CURDATE(), 'In Escrow')");
                                $stmt->bind_param("iid", $next_txn_id, $temp_offer_id, $final_price);
                            }
                            
                            if (!$stmt->execute()) {
                                $error_msg = "Failed to create transaction: " . $stmt->error;
                                error_log($error_msg);
                                error_log("SQL State: " . ($stmt->error ? $conn->sqlstate : 'N/A'));
                                throw new Exception($error_msg);
                            }
                            
                            $txn_id = $conn->insert_id;
                            if (!$hasAutoIncrement && isset($next_txn_id)) {
                                $txn_id = $next_txn_id;
                            }
                            $stmt->close();
                            $transaction_created = true;
                            
                            if ($txn_id > 0) {
                                error_log("Successfully created transaction ID: $txn_id for offer ID: $temp_offer_id, final_price: $final_price");
                            } else {
                                error_log("WARNING: Transaction created but insert_id is 0 or invalid!");
                            }
                        } else {
                            throw new Exception("Could not find or create client_id for offer " . $offer_id . " (buyer_email: " . ($offer['buyer_email'] ?? 'N/A') . ")");
                        }
                    } catch (Exception $e) {
                        error_log("Transaction creation error: " . $e->getMessage());
                        error_log("Transaction creation error trace: " . $e->getTraceAsString());
                        // Re-throw the exception so the main transaction is rolled back
                        throw new Exception("Failed to create transaction: " . $e->getMessage());
                    }
                    
                    // Update property status
                    $stmt = $conn->prepare("UPDATE property SET status = 'Pending' WHERE prop_id = ?");
                    $stmt->bind_param("i", $prop_id);
                    $stmt->execute();
                    $stmt->close();
                    
                } else {
                    // Handle legacy 'offer' table
                    $final_price = floatval($_POST['final_price']);
                    
                    // Use existing function or stored procedure
                    try {
                        // Try stored procedure first
                        $stmt = $conn->prepare("CALL AcceptOfferAndTransact(?, ?, @status)");
                        $stmt->bind_param("id", $offer_id, $final_price);
                        $stmt->execute();
                        $stmt->close();
                        
                        $result = $conn->query("SELECT @status as status");
                        $status = $result->fetch_assoc()['status'];
                    } catch (Exception $e) {
                        // Fallback to direct function call
                        $result = acceptOfferAndCreateTransaction($offer_id, $final_price);
                        $status = "Offer accepted and transaction created successfully";
                    }
                }
                
                $conn->commit();
                
                // Verify transaction was actually created (for property_offers)
                if ($offer_type === 'property_offers') {
                    if (isset($txn_id) && $txn_id > 0) {
                        // Double-check the transaction exists in database after commit
                        $verifyStmt = $conn->prepare("SELECT txn_id, offer_id, final_price, status FROM transaction WHERE txn_id = ?");
                        $verifyStmt->bind_param("i", $txn_id);
                        $verifyStmt->execute();
                        $verifyResult = $verifyStmt->get_result();
                        if ($verifyResult && $verifyResult->num_rows > 0) {
                            $txn_data = $verifyResult->fetch_assoc();
                            $_SESSION['message'] = "Offer accepted successfully! Transaction #$txn_id has been created (Final Price: " . formatCurrency($txn_data['final_price'], 2) . ").";
                            error_log("Transaction verified: ID $txn_id exists in database");
                        } else {
                            error_log("CRITICAL ERROR: Transaction ID $txn_id was returned but NOT FOUND in database after commit!");
                            $_SESSION['error'] = "Offer was accepted, but transaction verification failed. Transaction ID $txn_id not found. Please check database.";
                        }
                        $verifyStmt->close();
                    } else {
                        error_log("CRITICAL ERROR: Transaction was not created - txn_id is not set or invalid! offer_id: $offer_id");
                        $_SESSION['error'] = "Offer was accepted but transaction creation failed. txn_id is missing. Please check error logs.";
                    }
                } else {
                    $_SESSION['message'] = "Offer accepted successfully! Transaction has been created.";
                }
            } catch (Exception $e) {
                $conn->rollback();
                error_log("Error accepting offer: " . $e->getMessage());
                error_log("Error stack trace: " . $e->getTraceAsString());
                $_SESSION['error'] = "Error accepting offer: " . $e->getMessage() . ". Please check the error logs for details.";
                // Don't re-throw - let the page reload to show the error message
            }
        } elseif (isset($_POST['reject_offer'])) {
            $offer_id = intval($_POST['offer_id']);
            $offer_type = sanitizeInput($_POST['offer_type'] ?? 'property_offers');
            $rejection_notes = sanitizeInput($_POST['rejection_notes'] ?? '');
            
            if ($offer_type === 'property_offers') {
                $stmt = $conn->prepare("UPDATE property_offers SET status = 'Rejected', responded_at = NOW(), response_notes = ? WHERE offer_id = ?");
                $stmt->bind_param("si", $rejection_notes, $offer_id);
            } else {
                $stmt = $conn->prepare("UPDATE offer SET status = 'Rejected' WHERE offer_id = ?");
                $stmt->bind_param("i", $offer_id);
            }
            
            $stmt->execute();
            $stmt->close();
            
            $_SESSION['message'] = "Offer rejected successfully.";
        }

        header('Location: manage_offers.php');
        exit();
    } catch (Exception $e) {
        $error = $e->getMessage();
        error_log("Offer action error: " . $e->getMessage());
    }
}

// Get offers data
$offers = [];
$offer_stats = [
    'pending' => 0,
    'accepted' => 0,
    'rejected' => 0
];

try {
    $conn = getDBConnection();
    $all_offers = [];

    // Get offers from property_offers table (new offers)
    try {
        $result = $conn->query("
            SELECT po.*, po.offer_id, po.offer_amount as amount, po.submitted_at as date,
                   po.buyer_name as client_name, po.buyer_email, po.status,
                   p.address, p.price as asking_price, p.type, p.prop_id,
                   a.name as agent_name, 'property_offers' as offer_type
            FROM property_offers po
            LEFT JOIN property p ON po.prop_id = p.prop_id
            LEFT JOIN agent a ON p.agent_id = a.agent_id
            ORDER BY po.submitted_at DESC
        ");
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $all_offers[] = $row;
            }
        }
    } catch (Exception $e) {
        error_log("Error fetching property_offers: " . $e->getMessage());
    }

    // Get offers from legacy 'offer' table
    try {
        $result = $conn->query("
            SELECT o.*, p.address, p.price as asking_price, p.type, 
                   c.name as client_name, a.name as agent_name,
                   'offer' as offer_type
            FROM offer o
            LEFT JOIN property p ON o.prop_id = p.prop_id
            LEFT JOIN client c ON o.client_id = c.client_id
            LEFT JOIN agent a ON p.agent_id = a.agent_id
            ORDER BY o.date DESC
        ");
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $all_offers[] = $row;
            }
        }
    } catch (Exception $e) {
        error_log("Error fetching legacy offers: " . $e->getMessage());
    }

    // Sort all offers by date (most recent first)
    usort($all_offers, function($a, $b) {
        $dateA = $a['date'] ?? $a['submitted_at'] ?? '';
        $dateB = $b['date'] ?? $b['submitted_at'] ?? '';
        return strtotime($dateB) - strtotime($dateA);
    });
    
    $offers = $all_offers;

    // Calculate statistics
    foreach ($offers as $offer) {
        $status = strtolower($offer['status'] ?? 'pending');
        if ($status === 'pending') $offer_stats['pending']++;
        elseif ($status === 'accepted') $offer_stats['accepted']++;
        elseif ($status === 'rejected') $offer_stats['rejected']++;
    }

    $conn->close();
} catch (Exception $e) {
    $error = $e->getMessage();
    error_log("Error fetching offers: " . $e->getMessage());
}

$message = $_SESSION['message'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Offers - Real Estate System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .stats-card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .offer-card {
            border-left: 4px solid;
            margin-bottom: 1rem;
        }

        .offer-pending {
            border-left-color: #ffc107;
        }

        .offer-accepted {
            border-left-color: #198754;
        }

        .offer-rejected {
            border-left-color: #dc3545;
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
                            <a class="nav-link text-white active" href="manage_offers.php">
                                📝 Offers
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">📝 Offer Management</h1>
                    <div class="btn-group">
                        <button class="btn btn-outline-primary">Refresh</button>
                        <button class="btn btn-outline-secondary">Export</button>
                    </div>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?php echo $message; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?php echo $error; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Offer Statistics -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="stats-card text-center">
                            <h5>Total Offers</h5>
                            <h3 class="text-primary"><?php echo count($offers); ?></h3>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stats-card text-center">
                            <h5>Pending</h5>
                            <h3 class="text-warning"><?php echo $offer_stats['pending']; ?></h3>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stats-card text-center">
                            <h5>Accepted</h5>
                            <h3 class="text-success"><?php echo $offer_stats['accepted']; ?></h3>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stats-card text-center">
                            <h5>Rejected</h5>
                            <h3 class="text-danger"><?php echo $offer_stats['rejected']; ?></h3>
                        </div>
                    </div>
                </div>

                <!-- Offers List -->
                <div class="stats-card">
                    <h4>Property Offers</h4>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead class="table-dark">
                                <tr>
                                    <th>Property</th>
                                    <th>Client</th>
                                    <th>Asking Price</th>
                                    <th>Offer Amount</th>
                                    <th>Difference</th>
                                    <th>Status</th>
                                    <th>Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($offers as $offer): ?>
                                    <tr class="offer-<?php echo strtolower($offer['status']); ?>">
                                        <td>
                                            <strong><?php echo htmlspecialchars($offer['address']); ?></strong>
                                            <br><small class="text-muted"><?php echo $offer['type']; ?></small>
                                        </td>
                                        <td><?php echo htmlspecialchars($offer['client_name'] ?? $offer['buyer_name'] ?? 'N/A'); ?></td>
                                        <td><?php echo formatCurrency($offer['asking_price'] ?? 0, 2); ?></td>
                                        <td>
                                            <strong><?php echo formatCurrency($offer['amount'] ?? $offer['offer_amount'] ?? 0, 2); ?></strong>
                                        </td>
                                        <td>
                                            <?php
                                            $offer_amount = $offer['amount'] ?? $offer['offer_amount'] ?? 0;
                                            $asking_price = $offer['asking_price'] ?? 0;
                                            if ($asking_price > 0) {
                                                $difference = $offer_amount - $asking_price;
                                                $percent = ($difference / $asking_price) * 100;
                                                $color = $difference >= 0 ? 'success' : 'danger';
                                                $sign = $difference >= 0 ? '+' : '';
                                                ?>
                                                <span class="text-<?php echo $color; ?>">
                                                    <?php echo $sign . number_format($percent, 1); ?>%
                                                </span>
                                            <?php } else { ?>
                                                <span class="text-muted">N/A</span>
                                            <?php } ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php
                                                                    $status = strtolower($offer['status'] ?? 'pending');
                                                                    echo $status === 'pending' ? 'warning' : ($status === 'accepted' ? 'success' : 'danger');
                                                                    ?>">
                                                <?php echo htmlspecialchars(ucfirst($offer['status'] ?? 'Pending')); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php 
                                            $offer_date = $offer['date'] ?? $offer['submitted_at'] ?? '';
                                            if ($offer_date) {
                                                echo date('M j, Y', strtotime($offer_date));
                                            } else {
                                                echo 'N/A';
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <?php 
                                            $offer_status = strtolower($offer['status'] ?? 'pending');
                                            $offer_type = $offer['offer_type'] ?? 'offer';
                                            if ($offer_status === 'pending'): 
                                            ?>
                                                <div class="btn-group btn-group-sm">
                                                    <button class="btn btn-outline-success" data-bs-toggle="modal"
                                                        data-bs-target="#acceptOfferModal"
                                                        data-offer-id="<?php echo $offer['offer_id']; ?>"
                                                        data-offer-type="<?php echo htmlspecialchars($offer_type); ?>"
                                                        data-offer-amount="<?php echo $offer['amount'] ?? $offer['offer_amount'] ?? 0; ?>"
                                                        data-property-address="<?php echo htmlspecialchars($offer['address'] ?? 'N/A'); ?>">
                                                        Accept
                                                    </button>
                                                    <button class="btn btn-outline-danger" data-bs-toggle="modal"
                                                        data-bs-target="#rejectOfferModal"
                                                        data-offer-id="<?php echo $offer['offer_id']; ?>"
                                                        data-offer-type="<?php echo htmlspecialchars($offer_type); ?>"
                                                        data-property-address="<?php echo htmlspecialchars($offer['address'] ?? 'N/A'); ?>">
                                                        Reject
                                                    </button>
                                                </div>
                                            <?php elseif ($offer_status === 'accepted'): ?>
                                                <div class="btn-group btn-group-sm">
                                                    <a href="manage_transactions.php" class="btn btn-outline-primary btn-sm">
                                                        View Transaction
                                                    </a>
                                                    <span class="badge bg-success ms-2">Accepted</span>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted"><?php echo htmlspecialchars(ucfirst($offer_status)); ?></span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Accept Offer Modal -->
    <div class="modal fade" id="acceptOfferModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Accept Offer</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="offer_id" id="accept_offer_id">
                        <input type="hidden" name="offer_type" id="accept_offer_type">
                        <div class="mb-3">
                            <label class="form-label">Property</label>
                            <input type="text" class="form-control" id="accept_property_address" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Offer Amount</label>
                            <input type="text" class="form-control" id="accept_offer_amount" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Final Sale Price <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" class="form-control" name="final_price" id="accept_final_price" required>
                            <small class="form-text text-muted">Enter the final agreed sale price</small>
                        </div>
                        <div class="alert alert-info">
                            <small><strong>Note:</strong> Accepting this offer will:</small>
                            <ul class="mb-0">
                                <li>Update the offer status to "Accepted"</li>
                                <li>Create a transaction record</li>
                                <li>Mark the property status as "Pending"</li>
                            </ul>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="accept_offer" class="btn btn-success">Accept Offer & Create Transaction</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Reject Offer Modal -->
    <div class="modal fade" id="rejectOfferModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Reject Offer</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="offer_id" id="reject_offer_id">
                        <input type="hidden" name="offer_type" id="reject_offer_type">
                        <div class="mb-3">
                            <label class="form-label">Property</label>
                            <input type="text" class="form-control" id="reject_property_address" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Rejection Notes (Optional)</label>
                            <textarea class="form-control" name="rejection_notes" id="rejection_notes" rows="3" placeholder="Enter reason for rejection..."></textarea>
                        </div>
                        <div class="alert alert-warning">
                            <small><strong>Warning:</strong> This action cannot be undone. The offer will be marked as rejected.</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="reject_offer" class="btn btn-danger">Reject Offer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Modal handling
        document.addEventListener('DOMContentLoaded', function() {
            // Accept Offer Modal
            const acceptOfferModal = document.getElementById('acceptOfferModal');
            acceptOfferModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                const offerId = button.getAttribute('data-offer-id');
                const offerType = button.getAttribute('data-offer-type');
                const offerAmount = button.getAttribute('data-offer-amount');
                const propertyAddress = button.getAttribute('data-property-address');

                document.getElementById('accept_offer_id').value = offerId;
                document.getElementById('accept_offer_type').value = offerType;
                document.getElementById('accept_property_address').value = propertyAddress;
                document.getElementById('accept_offer_amount').value = formatCurrency(parseFloat(offerAmount));
                document.getElementById('accept_final_price').value = offerAmount;
            });
            
            // Reject Offer Modal
            const rejectOfferModal = document.getElementById('rejectOfferModal');
            rejectOfferModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                const offerId = button.getAttribute('data-offer-id');
                const offerType = button.getAttribute('data-offer-type');
                const propertyAddress = button.getAttribute('data-property-address');

                document.getElementById('reject_offer_id').value = offerId;
                document.getElementById('reject_offer_type').value = offerType;
                document.getElementById('reject_property_address').value = propertyAddress;
            });
        });
        
        function formatCurrency(amount) {
            return 'UGX ' + parseFloat(amount).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        }
    </script>
</body>

</html>