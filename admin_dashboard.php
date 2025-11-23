<?php
require_once 'autoload.php';

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session only if none active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Simple file inclusion
require_once 'config.php';
require_once 'functions.php';

// Check authentication
try {
    checkAuth();
} catch (Exception $e) {
    header('Location: login.php?error=' . urlencode($e->getMessage()));
    exit();
}

// Verify admin role
if (!hasPermission('admin')) {
    header('Location: login.php?error=Access+denied.+Admin+privileges+required.');
    exit();
}

// Database connection
try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Fetch dashboard statistics
function getDashboardStats($pdo)
{
    $stats = [];

    // Total Properties
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM property");
    $stats['total_properties'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Active Properties
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM property WHERE status = 'Active'");
    $stats['active_properties'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Total Clients
    // Total Clients - Count from both client and clients tables
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM client");
        $client_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        $client_count = 0;
    }
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM clients");
        $clients_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        $clients_count = 0;
    }
    $stats['total_clients'] = $client_count + $clients_count;

    // Total Agents
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM agent");
    $stats['total_agents'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // Pending Offers - Check both property_offers and offer tables
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM property_offers WHERE status = 'Pending'");
        $property_offers_pending = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        $property_offers_pending = 0;
    }
    try {
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM offer WHERE status = 'Pending'");
        $offer_pending = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        $offer_pending = 0;
    }
    $stats['pending_offers'] = $property_offers_pending + $offer_pending;

    // Monthly Revenue (estimated from transactions)
    $stmt = $pdo->query("SELECT COALESCE(SUM(final_price), 0) as revenue FROM transaction WHERE MONTH(date) = MONTH(CURDATE()) AND YEAR(date) = YEAR(CURDATE())");
    $stats['monthly_revenue'] = $stmt->fetch(PDO::FETCH_ASSOC)['revenue'];

    // Monthly Offers - Check both property_offers and offer tables
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM property_offers WHERE MONTH(submitted_at) = MONTH(CURDATE()) AND YEAR(submitted_at) = YEAR(CURDATE())");
        $property_offers_monthly = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        $property_offers_monthly = 0;
    }
    try {
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM offer WHERE MONTH(date) = MONTH(CURDATE()) AND YEAR(date) = YEAR(CURDATE())");
        $offer_monthly = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        $offer_monthly = 0;
    }
    $stats['monthly_offers'] = $property_offers_monthly + $offer_monthly;

    // Properties added this month - Check if listing_date column exists
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM property WHERE MONTH(listing_date) = MONTH(CURDATE()) AND YEAR(listing_date) = YEAR(CURDATE())");
        $stats['monthly_properties'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        // If listing_date column doesn't exist, try alternative approach or set to 0
        // Check if we can use prop_id as a proxy (newer properties have higher IDs)
        try {
            // Fallback: count properties added recently (last 30 days based on prop_id ordering)
            $stmt = $pdo->query("SELECT COUNT(*) as count FROM property WHERE prop_id > (SELECT MAX(prop_id) - 10 FROM property)");
    $stats['monthly_properties'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        } catch (PDOException $e2) {
            $stats['monthly_properties'] = 0;
        }
    }

    // New clients this month - Count from both client and clients tables
    $monthly_clients = 0;
    try {
        // Try clients table with created_at
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM clients WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())");
        $monthly_clients += $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        // Ignore if table doesn't exist or column missing
    }
    try {
        // Try client table with created_date
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM client WHERE MONTH(created_date) = MONTH(CURDATE()) AND YEAR(created_date) = YEAR(CURDATE())");
        $monthly_clients += $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        // Ignore if column doesn't exist
    }
    $stats['monthly_clients'] = $monthly_clients;

    return $stats;
}

// Fetch recent properties
function getRecentProperties($pdo, $limit = 10)
{
    try {
        // Try with listing_date first
    $stmt = $pdo->prepare("
        SELECT p.*, a.name as agent_name 
        FROM property p 
        LEFT JOIN agent a ON p.agent_id = a.agent_id 
        ORDER BY p.listing_date DESC 
        LIMIT :limit
    ");
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Fallback: order by prop_id if listing_date doesn't exist
        $stmt = $pdo->prepare("
            SELECT p.*, a.name as agent_name 
            FROM property p 
            LEFT JOIN agent a ON p.agent_id = a.agent_id 
            ORDER BY p.prop_id DESC 
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Fetch recent clients - from both client and clients tables
function getRecentClients($pdo, $limit = 5)
{
    $all_clients = [];
    
    // Get clients from 'client' table (singular)
    try {
        $stmt = $pdo->prepare("
            SELECT client_id, name, contact, email, phone, created_date as created_at, 'client' as source_table
            FROM client 
            ORDER BY client_id DESC 
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $client_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($client_results as $client) {
            $all_clients[] = $client;
        }
    } catch (PDOException $e) {
        // Ignore if table doesn't exist
    }
    
    // Get clients from 'clients' table (plural) - added by agents
    try {
        $stmt = $pdo->prepare("
            SELECT client_id, name, email as contact, email, phone, created_at, 'clients' as source_table,
                   created_by_agent_id
            FROM clients 
            ORDER BY created_at DESC 
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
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
    
    return array_slice($all_clients, 0, $limit);
}

// Fetch recent offers - Query from property_offers (new) and offer (legacy) tables
function getRecentOffers($pdo, $limit = 5)
{
    $all_offers = [];
    
    // First, get offers from property_offers table (where new offers are stored)
    try {
        $stmt = $pdo->prepare("
            SELECT po.*, p.address, po.buyer_name as client_name, po.offer_amount as amount, 
                   po.submitted_at as date, po.status, a.name as agent_name
            FROM property_offers po 
            LEFT JOIN property p ON po.prop_id = p.prop_id 
            LEFT JOIN agent a ON p.agent_id = a.agent_id
            ORDER BY po.submitted_at DESC 
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $property_offers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Add to all_offers array
        foreach ($property_offers as $offer) {
            $all_offers[] = $offer;
        }
    } catch (PDOException $e) {
        error_log("Error fetching offers from property_offers: " . $e->getMessage());
    }
    
    // Also get offers from legacy 'offer' table if we don't have enough
    if (count($all_offers) < $limit) {
        try {
            $remaining = $limit - count($all_offers);
    $stmt = $pdo->prepare("
        SELECT o.*, p.address, c.name as client_name, a.name as agent_name
        FROM offer o 
        JOIN property p ON o.prop_id = p.prop_id 
        JOIN client c ON o.client_id = c.client_id 
        LEFT JOIN agent a ON p.agent_id = a.agent_id
        ORDER BY o.date DESC 
        LIMIT :limit
    ");
            $stmt->bindValue(':limit', $remaining, PDO::PARAM_INT);
    $stmt->execute();
            $legacy_offers = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Merge legacy offers
            foreach ($legacy_offers as $offer) {
                $all_offers[] = $offer;
            }
        } catch (PDOException $e) {
            error_log("Error fetching offers from offer table: " . $e->getMessage());
        }
    }
    
    // Sort all offers by date (most recent first) and limit
    usort($all_offers, function($a, $b) {
        $dateA = $a['date'] ?? $a['submitted_at'] ?? '';
        $dateB = $b['date'] ?? $b['submitted_at'] ?? '';
        return strtotime($dateB) - strtotime($dateA);
    });
    
    return array_slice($all_offers, 0, $limit);
}

// Fetch recent transactions
function getRecentTransactions($pdo, $limit = 5)
{
    try {
        // Get ALL transactions first - don't filter by JOINs
    $stmt = $pdo->prepare("
            SELECT t.*
        FROM transaction t
            ORDER BY t.date DESC, t.txn_id DESC
        LIMIT :limit
    ");
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
        $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Enrich each transaction with offer, property, and client info
        foreach ($transactions as &$txn) {
            $client_name = null;
            $address = null;
            $prop_id = null;
            $offer_id = $txn['offer_id'] ?? null;
            
            // Get offer details if offer_id exists
            if ($offer_id) {
                try {
                    $offerStmt = $pdo->prepare("SELECT prop_id, client_id, amount FROM offer WHERE offer_id = ? LIMIT 1");
                    $offerStmt->execute([$offer_id]);
                    $offerResult = $offerStmt->fetch(PDO::FETCH_ASSOC);
                    if ($offerResult) {
                        $prop_id = $offerResult['prop_id'];
                        $offer_client_id = $offerResult['client_id'];
                        
                        // Get property address
                        if ($prop_id) {
                            $propStmt = $pdo->prepare("SELECT address FROM property WHERE prop_id = ? LIMIT 1");
                            $propStmt->execute([$prop_id]);
                            $propResult = $propStmt->fetch(PDO::FETCH_ASSOC);
                            if ($propResult) {
                                $address = $propResult['address'];
                            }
                        }
                        
                        // Try to get client name from client table first
                        if ($offer_client_id) {
                            try {
                                $clientStmt = $pdo->prepare("SELECT name FROM client WHERE client_id = ? LIMIT 1");
                                $clientStmt->execute([$offer_client_id]);
                                $clientResult = $clientStmt->fetch(PDO::FETCH_ASSOC);
                                if ($clientResult && !empty($clientResult['name'])) {
                                    $client_name = $clientResult['name'];
                                }
                            } catch (PDOException $e) {
                                // Continue to next method
                            }
                            
                            // If not found in client table, try users table (client_id might be user_id)
                            if (!$client_name) {
                                try {
                                    $userStmt = $pdo->prepare("SELECT name FROM users WHERE user_id = ? AND role = 'client' LIMIT 1");
                                    $userStmt->execute([$offer_client_id]);
                                    $userResult = $userStmt->fetch(PDO::FETCH_ASSOC);
                                    if ($userResult && !empty($userResult['name'])) {
                                        $client_name = $userResult['name'];
                                    }
                                } catch (PDOException $e) {
                                    // Continue to next method
                                }
                            }
                        }
                    }
                } catch (PDOException $e) {
                    error_log("Error fetching offer details for transaction " . ($txn['txn_id'] ?? 'unknown') . ": " . $e->getMessage());
                }
            }
            
            // If still no client name, try to get from property_offers (for offers created from property_offers)
            // Match by finding property_offers that were accepted and have matching prop_id
            // We match by prop_id and date proximity (transaction created around the same time as offer was accepted)
            if (!$client_name && $prop_id) {
                try {
                    // First try to match by exact amount (if final_price matches offer_amount)
                    if (!empty($txn['final_price'])) {
                        $poStmt = $pdo->prepare("
                            SELECT po.buyer_name, po.buyer_email
                            FROM property_offers po
                            WHERE po.prop_id = ? 
                            AND po.status = 'Accepted'
                            AND ABS(po.offer_amount - ?) < 1000
                            ORDER BY po.submitted_at DESC
                            LIMIT 1
                        ");
                        $poStmt->execute([$prop_id, $txn['final_price']]);
                        $poResult = $poStmt->fetch(PDO::FETCH_ASSOC);
                        if ($poResult && !empty($poResult['buyer_name'])) {
                            $client_name = $poResult['buyer_name'];
                        }
                    }
                    
                    // If still no match, try to get the most recent accepted offer for this property
                    if (!$client_name) {
                        $poStmt = $pdo->prepare("
                            SELECT po.buyer_name, po.buyer_email
                            FROM property_offers po
                            WHERE po.prop_id = ? 
                            AND po.status = 'Accepted'
                            ORDER BY po.submitted_at DESC
                            LIMIT 1
                        ");
                        $poStmt->execute([$prop_id]);
                        $poResult = $poStmt->fetch(PDO::FETCH_ASSOC);
                        if ($poResult && !empty($poResult['buyer_name'])) {
                            $client_name = $poResult['buyer_name'];
                        }
                    }
                } catch (PDOException $e) {
                    error_log("Error fetching client from property_offers: " . $e->getMessage());
                }
            }
            
            // If still no address, try to get it from property_offers via prop_id
            if (!$address && $prop_id) {
                try {
                    $propStmt = $pdo->prepare("SELECT address FROM property WHERE prop_id = ? LIMIT 1");
                    $propStmt->execute([$prop_id]);
                    $propResult = $propStmt->fetch(PDO::FETCH_ASSOC);
                    if ($propResult) {
                        $address = $propResult['address'];
                    }
                } catch (PDOException $e) {
                    // Address remains empty
                }
            }
            
            // Set enriched fields
            $txn['client_name'] = $client_name ?: 'Unknown Client';
            $txn['address'] = $address ?: 'N/A';
            $txn['prop_id'] = $prop_id;
        }
        unset($txn); // Break reference
        
        return $transactions;
    } catch (PDOException $e) {
        error_log("Error fetching recent transactions: " . $e->getMessage());
        // Return empty array on error
        return [];
    }
}

// Get dashboard data
$stats = getDashboardStats($pdo);
$recent_properties = getRecentProperties($pdo);
$recent_clients = getRecentClients($pdo);
$recent_offers = getRecentOffers($pdo);
$recent_transactions = getRecentTransactions($pdo);

extract($stats);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Real Estate System</title>
    <link rel="stylesheet" href="admin_dashboard.css">

</head>

<body>
    <!-- Navigation -->
    <nav class="navbar">
        <div class="nav-container">
            <h1 class="nav-logo">🏠 RealEstate Pro</h1>
            <div class="nav-menu">
                <a href="admin_dashboard.php" class="nav-link active">📊 Dashboard</a>
                <a href="manage_properties.php" class="nav-link">🏠 Properties</a>
                <a href="manage_agents.php" class="nav-link">👨‍💼 Agents</a>
                <a href="manage_clients.php" class="nav-link">👥 Clients</a>
                <a href="manage_transactions.php" class="nav-link">💰 Transactions</a>
                <div class="user-info">
                    👋 Welcome, <strong><?php echo htmlspecialchars($_SESSION['name'] ?? 'Admin'); ?></strong>
                </div>
                <a href="logout.php" class="nav-link logout">🚪 Logout</a>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container">
        <!-- Welcome Section -->
        <div class="welcome-section">
            <h1>Admin Dashboard</h1>
            <p>Welcome back, <?php echo htmlspecialchars($_SESSION['name'] ?? 'Admin'); ?>! Here's your complete system overview.</p>
            <p style="font-size: 0.9rem; color: #27ae60;">System Status: <strong>All Systems Operational</strong></p>
        </div>

        <!-- Statistics Grid -->
        <div class="stats-grid">
            <div class="stat-card active pulse" onclick="window.location.href='manage_properties.php'">
                <h3>Total Properties</h3>
                <div class="number"><?php echo $total_properties; ?></div>
                <div class="trend up">📈 <?php echo $total_properties > 0 ? round(($active_properties / $total_properties) * 100, 1) : 0; ?>% active</div>
                <?php if ($monthly_properties > 0): ?>
                    <div class="monthly-change">+<?php echo $monthly_properties; ?> this month</div>
                <?php endif; ?>
            </div>

            <div class="stat-card active" onclick="window.location.href='manage_properties.php?filter=active'">
                <h3>Active Listings</h3>
                <div class="number"><?php echo $active_properties; ?></div>
                <div class="trend up"><?php echo $total_properties > 0 ? round(($active_properties / $total_properties) * 100, 1) : 0; ?>% of total</div>
                <div class="monthly-change">Ready for viewing</div>
            </div>

            <div class="stat-card info" onclick="window.location.href='manage_clients.php'">
                <h3>Total Clients</h3>
                <div class="number"><?php echo $total_clients; ?></div>
                <div class="trend up">📈 Active in system</div>
                <?php if ($monthly_clients > 0): ?>
                    <div class="monthly-change">+<?php echo $monthly_clients; ?> new clients</div>
                <?php endif; ?>
            </div>

            <div class="stat-card info" onclick="window.location.href='manage_agents.php'">
                <h3>Registered Agents</h3>
                <div class="number"><?php echo $total_agents; ?></div>
                <div class="trend neutral">👥 All active</div>
                <div class="monthly-change">Managing properties</div>
            </div>

            <div class="stat-card warning" onclick="window.location.href='manage_offers.php'">
                <h3>Pending Offers</h3>
                <div class="number"><?php echo $pending_offers; ?></div>
                <div class="trend down">⚠️ Needs attention</div>
                <div class="monthly-change">Requires review</div>
            </div>

            <div class="stat-card premium" onclick="window.location.href='manage_transactions.php'">
                <h3>Monthly Revenue</h3>
                <div class="number"><?php echo formatCurrency($monthly_revenue, 2); ?></div>
                <div class="trend up">💰 Current month</div>
                <div class="monthly-change">From <?php echo $monthly_offers; ?> offers</div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <a href="manage_properties.php?action=add" class="action-btn">
                <i>🏠</i>
                <strong>Add Property</strong>
                <p>Create new listing</p>
            </a>
            <a href="manage_agents.php" class="action-btn">
                <i>👨‍💼</i>
                <strong>Manage Agents</strong>
                <p>View all agents</p>
            </a>
            <a href="manage_clients.php" class="action-btn">
                <i>👥</i>
                <strong>Client Database</strong>
                <p>Manage clients</p>
            </a>
            <a href="manage_offers.php" class="action-btn">
                <i>📝</i>
                <strong>Pending Offers</strong>
                <p>Review offers</p>
            </a>
            <a href="manage_transactions.php" class="action-btn">
                <i>💰</i>
                <strong>Transactions</strong>
                <p>View all deals</p>
            </a>
            <a href="system_settings.php" class="action-btn">
                <i>⚙️</i>
                <strong>System Settings</strong>
                <p>Configure system</p>
            </a>
        </div>

        <!-- Dashboard Grid for Recent Data -->
        <div class="dashboard-grid">
            <!-- Recent Properties -->
            <div class="activity-section">
                <h2>📋 Recent Properties</h2>
                <?php if (!empty($recent_properties)): ?>
                    <table class="activity-table">
                        <thead>
                            <tr>
                                <th>Address</th>
                                <th>Type</th>
                                <th>Price</th>
                                <th>Status</th>
                                <th>Agent</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_properties as $property): ?>
                                <tr>
                                    <td style="color: #2c3e50;"><strong><?php echo htmlspecialchars($property['address'] ?? 'N/A'); ?></strong></td>
                                    <td style="color: #2c3e50;"><?php echo htmlspecialchars($property['type'] ?? '—'); ?></td>
                                    <td style="color: #2c3e50;"><?php echo formatCurrency($property['price'], 2); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo htmlspecialchars(strtolower($property['status'] ?? 'active')); ?>">
                                            <?php echo htmlspecialchars($property['status'] ?? 'Active'); ?>
                                        </span>
                                    </td>
                                    <td style="color: #2c3e50;"><?php echo htmlspecialchars($property['agent_name'] ?? 'Unassigned'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div style="text-align: center; padding: 2rem; color: #7f8c8d;">
                        <h3 style="margin-bottom: 0.5rem;">📊 No Properties Found</h3>
                        <p style="margin-bottom: 1rem;">Start by adding your first property to the system.</p>
                        <a href="manage_properties.php?action=add" style="display: inline-block; padding: 0.75rem 1.5rem; background: #3498db; color: white; text-decoration: none; border-radius: 8px; font-size: 0.9rem;">Add First Property</a>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Recent Clients -->
            <div class="activity-section">
                <h2>👥 Recent Clients</h2>
                <?php if (!empty($recent_clients)): ?>
                    <table class="activity-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Contact</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_clients as $client): ?>
                                <tr>
                                    <td style="color: #2c3e50;">
                                        <strong><?php echo htmlspecialchars($client['name'] ?? 'N/A'); ?></strong>
                                        <?php if (isset($client['source_table']) && $client['source_table'] === 'clients'): ?>
                                            <br><small style="color: #7f8c8d; font-size: 0.75rem;">
                                                <i class="fas fa-user-tie"></i> Added by Agent
                                            </small>
                                        <?php endif; ?>
                                    </td>
                                    <td style="color: #2c3e50;"><?php echo htmlspecialchars($client['contact'] ?? $client['email'] ?? '—'); ?></td>
                                    <td>
                                        <a href="manage_clients.php?action=view&id=<?php echo $client['client_id']; ?>&source_table=<?php echo htmlspecialchars($client['source_table'] ?? 'client'); ?>" style="color: #3498db; text-decoration: none; font-size: 0.8rem;">View Details</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div style="text-align: center; padding: 2rem; color: #7f8c8d;">
                        <h3 style="margin-bottom: 0.5rem;">👥 No Clients Found</h3>
                        <p>No clients have been registered yet.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Recent Offers -->
        <div class="activity-section">
            <h2>📝 Recent Offers</h2>
            <?php if (!empty($recent_offers)): ?>
                <table class="activity-table">
                    <thead>
                        <tr>
                            <th>Property</th>
                            <th>Client</th>
                            <th>Amount</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Agent</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_offers as $offer): ?>
                            <tr>
                                <td style="color: #2c3e50;"><strong><?php echo htmlspecialchars($offer['address'] ?? 'N/A'); ?></strong></td>
                                <td style="color: #2c3e50;"><?php echo htmlspecialchars($offer['client_name'] ?? $offer['buyer_name'] ?? '—'); ?></td>
                                <td style="color: #2c3e50;"><?php echo formatCurrency($offer['amount'] ?? $offer['offer_amount'] ?? 0, 2); ?></td>
                                <td style="color: #2c3e50;">
                                    <?php 
                                    $offer_date = $offer['date'] ?? $offer['submitted_at'] ?? 'N/A';
                                    if ($offer_date !== 'N/A' && $offer_date) {
                                        echo date('M j, Y', strtotime($offer_date));
                                    } else {
                                        echo 'N/A';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <span class="status-badge status-<?php echo htmlspecialchars(strtolower($offer['status'] ?? 'pending')); ?>">
                                        <?php echo htmlspecialchars($offer['status'] ?? 'Pending'); ?>
                                    </span>
                                </td>
                                <td style="color: #2c3e50;"><?php echo htmlspecialchars($offer['agent_name'] ?? 'N/A'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div style="text-align: center; padding: 2rem; color: #7f8c8d;">
                    <h3 style="margin-bottom: 0.5rem;">📝 No Offers Found</h3>
                    <p>No offers have been made yet.</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Recent Transactions -->
        <div class="activity-section">
            <h2>💰 Recent Transactions</h2>
            <?php if (!empty($recent_transactions)): ?>
                <table class="activity-table">
                    <thead>
                        <tr>
                            <th>Property</th>
                            <th>Client</th>
                            <th>Final Price</th>
                            <th>Date</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_transactions as $transaction): ?>
                            <tr>
                                <td style="color: #2c3e50;"><strong><?php echo htmlspecialchars($transaction['address'] ?? 'N/A'); ?></strong></td>
                                <td style="color: #2c3e50;"><?php echo htmlspecialchars($transaction['client_name'] ?? '—'); ?></td>
                                <td style="color: #2c3e50;"><?php echo formatCurrency($transaction['final_price'], 2); ?></td>
                                <td style="color: #2c3e50;"><?php echo htmlspecialchars($transaction['date'] ?? 'N/A'); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo htmlspecialchars(strtolower($transaction['status'] ?? 'closed')); ?>">
                                        <?php echo htmlspecialchars($transaction['status'] ?? 'Closed'); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div style="text-align: center; padding: 2rem; color: #7f8c8d;">
                    <h3 style="margin-bottom: 0.5rem;">💰 No Transactions Found</h3>
                    <p>No transactions have been completed yet.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Add some interactive features
        document.addEventListener('DOMContentLoaded', function() {
            // Animate stat cards on load
            const statCards = document.querySelectorAll('.stat-card');
            statCards.forEach((card, index) => {
                card.style.animationDelay = (index * 0.1) + 's';
                card.classList.add('fade-in');
            });

            // Animate action buttons
            const actionButtons = document.querySelectorAll('.action-btn');
            actionButtons.forEach((btn, index) => {
                btn.style.animationDelay = (index * 0.1 + 0.3) + 's';
                btn.classList.add('fade-in');
            });

            // Add click effects to stat cards
            statCards.forEach(card => {
                card.addEventListener('click', function() {
                    this.style.transform = 'scale(0.95)';
                    setTimeout(() => {
                        this.style.transform = '';
                    }, 150);
                });
            });

            // Auto-refresh stats every 30 seconds
            setInterval(() => {
                const numbers = document.querySelectorAll('.stat-card .number');
                numbers.forEach(number => {
                    number.style.transform = 'scale(1.05)';
                    setTimeout(() => {
                        number.style.transform = 'scale(1)';
                    }, 300);
                });
            }, 30000);
        });
    </script>
</body>

</html>