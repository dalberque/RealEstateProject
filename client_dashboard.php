<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session only if none active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Simple file inclusion (Ensuring config and functions are loaded first)
// NOTE: Ensure 'config.php' and 'functions.php' exist in the same directory.
require_once 'config.php';
require_once 'functions.php';

// Check authentication
try {
    checkAuth();
} catch (Exception $e) {
    header('Location: login.php?error=' . urlencode($e->getMessage()));
    exit();
}

// Verify client role
if (!hasPermission('client')) {
    header('Location: login.php?error=Access+denied.+Client+privileges+required.');
    exit();
}

// Initialize variables
$my_offers = 0;
$upcoming_viewings = 0;
$my_transactions = 0;
$saved_properties = 0;
$recent_offers = [];
$upcoming_appointments = [];
$recommended_properties = []; // Initialize dynamic array

// Get client-specific data
try {
    $session = getSessionData();
    $user_id = $session['user_id']; // This is from users table
    
    // Map user_id to client_id - check if client exists in client table
    $client_id = null;
    $conn = getDBConnection();
    
    // Try to find client_id from client table using email or user_id mapping
    $user_email = $_SESSION['email'] ?? $_SESSION['username'] ?? '';
    if ($user_email) {
        // Check if client exists with matching email/contact
        $stmt = $conn->prepare("SELECT client_id FROM client WHERE email = ? OR contact LIKE ? LIMIT 1");
        $emailPattern = "%$user_email%";
        $stmt->bind_param("ss", $user_email, $emailPattern);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $client_row = $result->fetch_assoc();
            $client_id = $client_row['client_id'];
        }
        $stmt->close();
    }
    
    // If no client_id found, use user_id as fallback (for property_viewings which uses user_id)
    $client_identifier = $client_id ?? $user_id;

    // Get recommended properties (uses getRecommendedProperties from functions.php)
    $recommended_properties = getRecommendedProperties($client_identifier, 6);

    // Get client's offers - property_offers table uses buyer_email, not client_id
    $all_offers = [];
    $my_offers = 0;
    $recent_offers = [];
    
    // Get email from session - try multiple sources
    $session_email = $_SESSION['email'] ?? '';
    $session_username = $_SESSION['username'] ?? '';
    $session_name = $_SESSION['name'] ?? '';
    
    // Also try to get email from users table if available
    $db_email = '';
    if ($user_id) {
        try {
            $emailStmt = $conn->prepare("SELECT email FROM users WHERE user_id = ?");
            $emailStmt->bind_param("i", $user_id);
            $emailStmt->execute();
            $emailResult = $emailStmt->get_result();
            if ($emailResult->num_rows > 0) {
                $emailRow = $emailResult->fetch_assoc();
                $db_email = $emailRow['email'] ?? '';
            }
            $emailStmt->close();
        } catch (Exception $e) {
            error_log("Error fetching email from users table: " . $e->getMessage());
        }
    }
    
    // Use the most reliable email source
    $search_email = $session_email ?: $db_email ?: $session_username;
    
    // Debug logging (remove in production)
    error_log("Client Dashboard - Searching for offers with email: " . $search_email);
    error_log("Client Dashboard - Session email: " . $session_email);
    error_log("Client Dashboard - Session username: " . $session_username);
    error_log("Client Dashboard - DB email: " . $db_email);
    
    // Always query property_offers table since that's where offers are stored from submit_offer.php
    if ($search_email) {
        try {
            // Get total count - try case-insensitive match
            $countStmt = $conn->prepare("
                SELECT COUNT(*) as total
                FROM property_offers po
                WHERE LOWER(po.buyer_email) = LOWER(?)
            ");
            $countStmt->bind_param("s", $search_email);
            $countStmt->execute();
            $countResult = $countStmt->get_result();
            $countRow = $countResult->fetch_assoc();
            $my_offers = $countRow['total'] ?? 0;
            $countStmt->close();
            
            error_log("Client Dashboard - Found $my_offers offers for email: $search_email");
            
            // Get recent offers with property details - case-insensitive match
            $stmt = $conn->prepare("
                SELECT po.*, p.address, p.type, p.price as asking_price,
                       po.offer_amount as amount, po.submitted_at as date, po.status,
                       p.prop_id, a.name as agent_name
                FROM property_offers po
                LEFT JOIN property p ON po.prop_id = p.prop_id
                LEFT JOIN agent a ON p.agent_id = a.agent_id
                WHERE LOWER(po.buyer_email) = LOWER(?)
                ORDER BY po.submitted_at DESC
                LIMIT 5
            ");
            $stmt->bind_param("s", $search_email);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                // Ensure consistent field names for display
                $row['property_address'] = $row['address'] ?? 'N/A';
                $row['property_type'] = $row['type'] ?? 'N/A';
                $recent_offers[] = $row;
            }
            $stmt->close();
            
            error_log("Client Dashboard - Retrieved " . count($recent_offers) . " recent offers");
            
            // If still no offers found, try to see what emails exist in property_offers
            if ($my_offers == 0) {
                $debugStmt = $conn->query("SELECT DISTINCT buyer_email FROM property_offers LIMIT 10");
                if ($debugStmt) {
                    $debug_emails = [];
                    while ($debugRow = $debugStmt->fetch_assoc()) {
                        $debug_emails[] = $debugRow['buyer_email'];
                    }
                    error_log("Client Dashboard - Available buyer emails in property_offers: " . implode(', ', $debug_emails));
                    $debugStmt->close();
                }
            }
        } catch (Exception $e) {
            error_log("Error fetching offers by email: " . $e->getMessage());
            error_log("Error trace: " . $e->getTraceAsString());
        }
    } else {
        error_log("Client Dashboard - No email found to search for offers");
    }
    
    // If no offers found by email, try alternative methods
    if ($my_offers == 0) {
        // Try to get offers by buyer_name (in case email doesn't match)
        if ($session_name) {
            try {
                $nameStmt = $conn->prepare("
                    SELECT COUNT(*) as total
                    FROM property_offers po
                    WHERE LOWER(po.buyer_name) = LOWER(?)
                ");
                $nameStmt->bind_param("s", $session_name);
                $nameStmt->execute();
                $nameResult = $nameStmt->get_result();
                $nameRow = $nameResult->fetch_assoc();
                $name_offers_count = $nameRow['total'] ?? 0;
                $nameStmt->close();
                
                if ($name_offers_count > 0) {
                    error_log("Client Dashboard - Found $name_offers_count offers by name: $session_name");
                    $my_offers = $name_offers_count;
                    
                    $nameStmt = $conn->prepare("
                        SELECT po.*, p.address, p.type, p.price as asking_price,
                               po.offer_amount as amount, po.submitted_at as date, po.status,
                               p.prop_id, a.name as agent_name
                        FROM property_offers po
                        LEFT JOIN property p ON po.prop_id = p.prop_id
                        LEFT JOIN agent a ON p.agent_id = a.agent_id
                        WHERE LOWER(po.buyer_name) = LOWER(?)
                        ORDER BY po.submitted_at DESC
                        LIMIT 5
                    ");
                    $nameStmt->bind_param("s", $session_name);
                    $nameStmt->execute();
                    $nameResult = $nameStmt->get_result();
                    while ($row = $nameResult->fetch_assoc()) {
                        $row['property_address'] = $row['address'] ?? 'N/A';
                        $row['property_type'] = $row['type'] ?? 'N/A';
                        $recent_offers[] = $row;
                    }
                    $nameStmt->close();
                }
            } catch (Exception $e) {
                error_log("Error fetching offers by name: " . $e->getMessage());
            }
        }
        
        // Also try to get offers from the 'offer' table if client_id exists (for legacy data)
        if ($client_id && $my_offers == 0) {
            try {
                $all_offers = getAllOffers(['client_id' => $client_id]);
                $my_offers = $all_offers['total'] ?? 0;
                $legacy_offers = array_slice($all_offers['offers'] ?? [], 0, 5);
                // Merge legacy offers if any
                if (!empty($legacy_offers)) {
                    $recent_offers = array_merge($recent_offers, $legacy_offers);
                }
            } catch (Exception $e) {
                error_log("Error fetching legacy offers: " . $e->getMessage());
            }
        }
    }

    // Get upcoming viewings - property_viewings uses user_id
    $all_viewings = getAllViewings(['client_id' => $user_id]); // property_viewings uses user_id
    $upcoming_viewings = 0;
    $upcoming_appointments = [];
    
    if (!empty($all_viewings['viewings'])) {
        $upcoming_viewings_list = array_filter($all_viewings['viewings'], function ($viewing) {
            $viewing_datetime = null;
            if (isset($viewing['datetime'])) {
                $viewing_datetime = strtotime($viewing['datetime']);
            } elseif (isset($viewing['viewing_date']) && isset($viewing['viewing_time'])) {
                $viewing_datetime = strtotime($viewing['viewing_date'] . ' ' . $viewing['viewing_time']);
            }
            return $viewing_datetime && $viewing_datetime > time();
        });
        $upcoming_viewings = count($upcoming_viewings_list);
        $upcoming_appointments = array_slice($upcoming_viewings_list, 0, 3);
        
        // Format viewing data for display
        foreach ($upcoming_appointments as &$appointment) {
            if (isset($appointment['property_address'])) {
                $appointment['address'] = $appointment['property_address'];
            }
            if (!isset($appointment['datetime']) && isset($appointment['viewing_date'])) {
                $appointment['datetime'] = $appointment['viewing_date'];
                if (isset($appointment['viewing_time'])) {
                    $appointment['datetime'] .= ' ' . $appointment['viewing_time'];
                }
            }
            if (!isset($appointment['agent_name'])) {
                $appointment['agent_name'] = 'Agent';
            }
        }
    }

    // Get transactions - need to find via offers
    $my_transactions = 0;
    if ($client_id) {
        try {
            $stmt = $conn->prepare("
                SELECT COUNT(*) as count
                FROM transaction t
                JOIN offer o ON t.offer_id = o.offer_id
                WHERE o.client_id = ?
            ");
            $stmt->bind_param("i", $client_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                $my_transactions = $row['count'];
            }
            $stmt->close();
        } catch (Exception $e) {
            error_log("Error fetching transactions: " . $e->getMessage());
        }
    }

    // Get saved properties count (if saved_properties table exists)
    $saved_properties = 0;
    try {
        $result = $conn->query("SHOW TABLES LIKE 'saved_properties'");
        if ($result && $result->num_rows > 0) {
            $stmt = $conn->prepare("SELECT COUNT(*) as count FROM saved_properties WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                $saved_properties = $row['count'];
            }
            $stmt->close();
        }
    } catch (Exception $e) {
        // Table doesn't exist, use 0
        error_log("Saved properties table not found: " . $e->getMessage());
    }
    
    $conn->close();
} catch (Exception $e) {
    error_log("Client dashboard data error: " . $e->getMessage());
    // Use fallback data
    $recommended_properties = [];
    $my_offers = 0;
    $upcoming_viewings = 0;
    $my_transactions = 0;
    $saved_properties = 0;
    $recent_offers = [];
    $upcoming_appointments = [];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Dashboard - Real Estate System</title>
    <style>
        /* Your existing CSS remains unchanged */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }

        /* Navigation */
        .navbar {
            background: rgba(52, 152, 219, 0.95);
            color: white;
            padding: 1rem 0;
            backdrop-filter: blur(10px);
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
        }

        .nav-container {
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 2rem;
        }

        .nav-logo {
            font-size: 1.8rem;
            font-weight: bold;
            background: linear-gradient(45deg, #ffffff, #e3f2fd);
            -webkit-backgroundclip: text;
            -webkit-text-fill-color: transparent;
        }

        .nav-menu {
            display: flex;
            gap: 1.5rem;
            align-items: center;
        }

        .nav-link {
            color: white;
            text-decoration: none;
            padding: 0.75rem 1.5rem;
            border-radius: 25px;
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .nav-link:hover {
            background: rgba(255, 255, 255, 0.2);
            transform: translateY(-2px);
        }

        .nav-link.active {
            background: rgba(255, 255, 255, 0.3);
            box-shadow: 0 4px 15px rgba(255, 255, 255, 0.3);
        }

        .logout {
            background: #e74c3c;
            padding: 0.75rem 1.5rem;
            border-radius: 25px;
            transition: all 0.3s ease;
        }

        .logout:hover {
            background: #c0392b;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(231, 76, 60, 0.4);
        }

        /* Main Content */
        .container {
            max-width: 1400px;
            margin: 2rem auto;
            padding: 0 2rem;
        }

        .welcome-section {
            background: rgba(255, 255, 255, 0.95);
            padding: 3rem;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
            backdrop-filter: blur(10px);
            text-align: center;
        }

        .welcome-section h1 {
            font-size: 3rem;
            background: linear-gradient(45deg, #2c3e50, #3498db);
            -webkit-backgroundclip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 1rem;
        }

        .welcome-section p {
            font-size: 1.2rem;
            color: #7f8c8d;
            margin-bottom: 1rem;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            padding: 2rem 1.5rem;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            text-align: center;
            border-left: 6px solid #3498db;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            backdrop-filter: blur(10px);
        }

        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
        }

        .stat-card h3 {
            color: #7f8c8d;
            font-size: 0.9rem;
            margin-bottom: 1rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .stat-card .number {
            font-size: 2.5rem;
            font-weight: bold;
            color: #2c3e50;
            margin-bottom: 0.5rem;
            background: linear-gradient(45deg, #2c3e50, #3498db);
            -webkit-backgroundclip: text;
            -webkit-text-fill-color: transparent;
        }

        .stat-card .description {
            color: #27ae60;
            font-size: 0.9rem;
            font-weight: 600;
        }

        /* Dashboard Layout */
        .dashboard-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .main-content {
            display: flex;
            flex-direction: column;
            gap: 2rem;
        }

        .sidebar {
            display: flex;
            flex-direction: column;
            gap: 2rem;
        }

        /* Sections */
        .section {
            background: rgba(255, 255, 255, 0.95);
            padding: 2rem;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            backdrop-filter: blur(10px);
        }

        .section h2 {
            font-size: 1.8rem;
            margin-bottom: 1.5rem;
            color: #2c3e50;
            border-bottom: 2px solid #ecf0f1;
            padding-bottom: 0.5rem;
        }

        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .action-btn {
            background: rgba(255, 255, 255, 0.95);
            padding: 2rem 1.5rem;
            border-radius: 15px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
            text-align: center;
            text-decoration: none;
            color: #2c3e50;
            transition: all 0.3s ease;
            border: 2px solid transparent;
            backdrop-filter: blur(10px);
        }

        .action-btn:hover {
            transform: translateY(-5px) scale(1.02);
            border-color: #3498db;
            box-shadow: 0 15px 35px rgba(52, 152, 219, 0.2);
        }

        .action-btn i {
            font-size: 2.5rem;
            margin-bottom: 1rem;
            display: block;
        }

        .action-btn strong {
            display: block;
            font-size: 1.2rem;
            margin-bottom: 0.5rem;
            color: #2c3e50;
        }

        .action-btn p {
            color: #7f8c8c;
            font-size: 0.9rem;
        }

        /* Tables */
        .activity-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .activity-table th,
        .activity-table td {
            padding: 1.2rem;
            text-align: left;
            border-bottom: 1px solid #ecf0f1;
        }

        .activity-table th {
            background: linear-gradient(135deg, #3498db, #2980b9);
            font-weight: bold;
            color: white;
            font-size: 1rem;
        }

        .activity-table tr:hover {
            background: #f8f9fa;
            transition: all 0.2s ease;
        }

        /* Status badges */
        .status-badge {
            padding: 0.4rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-pending {
            background: linear-gradient(45deg, #fff3cd, #ffeaa7);
            color: #856404;
        }

        .status-accepted {
            background: linear-gradient(45deg, #d4edda, #c3e6cb);
            color: #155724;
        }

        .status-rejected {
            background: linear-gradient(45deg, #f8d7da, #f5c6cb);
            color: #721c24;
        }

        .status-scheduled {
            background: linear-gradient(45deg, #d1ecf1, #b8e0e6);
            color: #0c5460;
        }

        /* Appointment list */
        .appointment-list {
            list-style: none;
        }

        .appointment-item {
            padding: 1.2rem;
            border-bottom: 1px solid #ecf0f1;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .appointment-item:last-child {
            border-bottom: none;
        }

        .appointment-info h4 {
            color: #2c3e50;
            margin-bottom: 0.3rem;
        }

        .appointment-info p {
            color: #7f8c8d;
            font-size: 0.9rem;
        }

        .appointment-time {
            background: #3498db;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 15px;
            font-weight: bold;
            font-size: 0.9rem;
        }

        /* User info */
        .user-info {
            background: rgba(255, 255, 255, 0.2);
            padding: 1rem 1.5rem;
            border-radius: 15px;
            margin-left: 1rem;
            border: 2px solid rgba(255, 255, 255, 0.3);
        }

        /* Property cards */
        .property-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }

        .property-card:hover {
            transform: translateY(-3px);
        }

        .property-header {
            display: flex;
            justify-content: space-between;
            /* Corrected typo from 'between' to 'space-between' */
            align-items: start;
            margin-bottom: 1rem;
        }

        .property-address {
            font-size: 1.2rem;
            font-weight: bold;
            color: #2c3e50;
        }

        .property-price {
            font-size: 1.3rem;
            font-weight: bold;
            color: #27ae60;
        }

        .property-details {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .property-detail {
            text-align: center;
        }

        .property-detail .label {
            font-size: 0.8rem;
            color: #7f8c8d;
            text-transform: uppercase;
        }

        .property-detail .value {
            font-size: 1.1rem;
            font-weight: bold;
            color: #2c3e50;
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .nav-container {
                flex-direction: column;
                gap: 1rem;
            }

            .nav-menu {
                flex-wrap: wrap;
                justify-content: center;
            }

            .container {
                padding: 0 1rem;
            }

            .welcome-section h1 {
                font-size: 2rem;
            }

            .stat-card .number {
                font-size: 2rem;
            }

            .quick-actions {
                grid-template-columns: 1fr;
            }

            .property-details {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>
    <nav class="navbar">
        <div class="nav-container">
            <h1 class="nav-logo">🏠 RealEstate Pro - Client</h1>
            <div class="nav-menu">
                <a href="client_dashboard.php" class="nav-link active">📊 Dashboard</a>
                <a href="properties.php" class="nav-link">🔍 Browse Properties</a>
                <a href="my_offer.php" class="nav-link">📝 My Offers</a>
                <a href="my_viewings.php" class="nav-link">📅 My Viewings</a>
                <a href="properties.php" class="nav-link">❤️ Saved Properties</a>
                <div class="user-info">
                    👋 Welcome, <strong><?php echo htmlspecialchars($_SESSION['name'] ?? 'Client'); ?></strong>
                </div>
                <a href="logout.php" class="nav-link logout">🚪 Logout</a>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="welcome-section">
            <h1>Client Dashboard</h1>
            <p>Welcome back, <?php echo htmlspecialchars($_SESSION['name'] ?? 'Client'); ?>! Ready to find your dream home?</p>
            <p style="font-size: 1rem; color: #27ae60;">Your home search journey starts here!</p>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <h3>My Offers</h3>
                <div class="number"><?php echo $my_offers; ?></div>
                <div class="description">Properties you've made offers on</div>
            </div>
            <div class="stat-card">
                <h3>Upcoming Viewings</h3>
                <div class="number"><?php echo $upcoming_viewings; ?></div>
                <div class="description">Scheduled property tours</div>
            </div>
            <div class="stat-card">
                <h3>Saved Properties</h3>
                <div class="number"><?php echo $saved_properties; ?></div>
                <div class="description">Properties you're interested in</div>
            </div>
            <div class="stat-card">
                <h3>Transactions</h3>
                <div class="number"><?php echo $my_transactions; ?></div>
                <div class="description">Successful purchases</div>
            </div>
        </div>

        <div class="section">
            <h2>🚀 Quick Actions</h2>
            <div class="quick-actions">
                <a href="properties.php" class="action-btn">
                    <i>🔍</i>
                    <strong>Browse Properties</strong>
                    <p>Find your dream home</p>
                </a>
                <a href="submit_offer.php" class="action-btn">
                    <i>📝</i>
                    <strong>Submit Offer</strong>
                    <p>Make an offer on a property</p>
                </a>
                <a href="schedule_viewing.php" class="action-btn">
                    <i>📅</i>
                    <strong>Schedule Viewing</strong>
                    <p>Book a property tour</p>
                </a>
                <a href="contact_agent.php" class="action-btn">
                    <i>👨‍💼</i>
                    <strong>Contact Agent</strong>
                    <p>Get professional help</p>
                </a>
            </div>
        </div>

        <div class="dashboard-grid">
            <div class="main-content">
                <div class="section">
                    <h2>📋 My Recent Offers</h2>
                    <?php if (!empty($recent_offers)): ?>
                        <table class="activity-table">
                            <thead>
                                <tr>
                                    <th>Property</th>
                                    <th>Offer Amount</th>
                                    <th>Asking Price</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_offers as $offer): ?>
                                    <tr>
                                        <td>
                                            <a href="property_details.php?id=<?php echo htmlspecialchars($offer['prop_id'] ?? $offer['property_id'] ?? 0); ?>" style="color:#3498db; text-decoration:none;">
                                                <strong><?php echo htmlspecialchars($offer['address'] ?? $offer['property_address'] ?? 'N/A'); ?></strong>
                                            </a>
                                            <br><small><?php echo htmlspecialchars($offer['type'] ?? ''); ?></small>
                                        </td>
                                        <td><?php echo formatCurrency($offer['amount'] ?? $offer['offer_amount'] ?? 0, 2); ?></td>
                                        <td><?php echo formatCurrency($offer['asking_price'] ?? $offer['price'] ?? 0, 2); ?></td>
                                        <td><?php 
                                            $offer_date = $offer['date'] ?? $offer['submitted_at'] ?? 'N/A';
                                            if ($offer_date !== 'N/A' && $offer_date) {
                                                echo date('M j, Y', strtotime($offer_date));
                                            } else {
                                                echo 'N/A';
                                            }
                                        ?></td>
                                        <td>
                                            <span class="status-badge status-<?php echo strtolower($offer['status'] ?? 'pending'); ?>">
                                                <?php echo htmlspecialchars(ucfirst($offer['status'] ?? 'Pending')); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div style="text-align: center; padding: 3rem; color: #7f8c8d;">
                            <h3>📝 No Offers Yet</h3>
                            <p>Start by browsing properties and making your first offer!</p>
                            <a href="properties.php" style="display: inline-block; margin-top: 1rem; padding: 1rem 2rem; background: #3498db; color: white; text-decoration: none; border-radius: 10px;">Browse Properties</a>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="section">
                    <h2>⭐ Recommended Properties</h2>
                    <?php if (!empty($recommended_properties)): ?>
                        <?php foreach ($recommended_properties as $property): ?>
                            <div class="property-card">
                                <div class="property-header">
                                    <div class="property-address"><?php echo htmlspecialchars($property['address']); ?></div>
                                    <div class="property-price"><?php echo formatCurrency($property['price']); ?></div>
                                </div>
                                <div class="property-details">
                                    <div class="property-detail">
                                        <div class="label">Type</div>
                                        <div class="value"><?php echo htmlspecialchars($property['type']); ?></div>
                                    </div>
                                    <div class="property-detail">
                                        <div class="label">Bedrooms</div>
                                        <div class="value"><?php echo htmlspecialchars($property['bedrooms']); ?></div>
                                    </div>
                                    <div class="property-detail">
                                        <div class="label">Agent</div>
                                        <div class="value"><?php echo htmlspecialchars($property['agent_name'] ?? 'N/A'); ?></div>
                                    </div>
                                </div>
                                <div style="display: flex; gap: 1rem; margin-top: 1rem;">
                                    <a href="property_details.php?id=<?php echo $property['prop_id']; ?>" style="padding: 0.5rem 1rem; background: #3498db; color: white; text-decoration: none; border-radius: 5px;">View Details</a>
                                    <a href="submit_offer.php?id=<?php echo $property['prop_id']; ?>" style="padding: 0.5rem 1rem; background: #27ae60; color: white; text-decoration: none; border-radius: 5px;">Make Offer</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="text-align: center; padding: 2rem; color: #7f8c8d;">
                            <p>No new recommendations for you right now.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="sidebar">
                <div class="section">
                    <h2>📅 Upcoming Viewings</h2>
                    <?php if (!empty($upcoming_appointments)): ?>
                        <ul class="appointment-list">
                            <?php foreach ($upcoming_appointments as $appointment): ?>
                                <li class="appointment-item">
                                    <div class="appointment-info">
                                        <h4><?php echo htmlspecialchars($appointment['address'] ?? 'Property'); ?></h4>
                                        <p>With <?php echo htmlspecialchars($appointment['agent_name'] ?? 'Agent'); ?></p>
                                    </div>
                                    <div class="appointment-time">
                                        <?php 
                                        $viewing_datetime = $appointment['datetime'] ?? null;
                                        if (!$viewing_datetime && isset($appointment['viewing_date'])) {
                                            $viewing_datetime = $appointment['viewing_date'];
                                            if (isset($appointment['viewing_time'])) {
                                                $viewing_datetime .= ' ' . $appointment['viewing_time'];
                                            }
                                        }
                                        if ($viewing_datetime && strtotime($viewing_datetime)) {
                                            echo date('M j, g:i A', strtotime($viewing_datetime));
                                        } else {
                                            echo 'Date TBD';
                                        }
                                        ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <div style="text-align: center; padding: 2rem; color: #7f8c8d;">
                            <p>No upcoming viewings scheduled</p>
                            <a href="schedule_viewing.php" style="display: inline-block; margin-top: 1rem; padding: 0.5rem 1rem; background: #3498db; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem;">Schedule Viewing</a>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="section">
                    <h2>📊 Search Progress</h2>
                    <div style="display: flex; flex-direction: column; gap: 1rem;">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <span>Properties Viewed:</span>
                            <strong>12</strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <span>Offers Made:</span>
                            <strong><?php echo $my_offers; ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <span>Days Searching:</span>
                            <strong>45</strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <span>Favorite Areas:</span>
                            <strong>3</strong>
                        </div>
                    </div>
                </div>

                <div class="section">
                    <h2>💡 Need Help?</h2>
                    <div style="display: flex; flex-direction: column; gap: 1rem;">
                        <a href="contact_agent.php" style="padding: 0.8rem; background: #3498db; color: white; text-decoration: none; border-radius: 8px; text-align: center;">Contact Agent</a>
                        <a href="faq.php" style="padding: 0.8rem; background: #95a5a6; color: white; text-decoration: none; border-radius: 8px; text-align: center;">FAQ</a>
                        <a href="mortgage_calculator.php" style="padding: 0.8rem; background: #9b59b6; color: white; text-decoration: none; border-radius: 8px; text-align: center;">Mortgage Calculator</a>
                    </div>
                </div>
            </div>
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

            // Auto-refresh dashboard every 5 minutes
            setTimeout(function() {
                window.location.reload();
            }, 300000);
        });

        // Add CSS animation
        const style = document.createElement('style');
        style.textContent = `
            .fade-in {
                animation: fadeInUp 0.6s ease-out forwards;
                opacity: 0;
            }
            
            @keyframes fadeInUp {
                from {
                    opacity: 0;
                    transform: translateY(30px);
                }
                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }
        `;
        document.head.appendChild(style);
    </script>
</body>

</html>