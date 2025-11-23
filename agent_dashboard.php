<?php
// agent_dashboard.php - Comprehensive Dashboard for Real Estate Agents

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session only if none active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Simple file inclusion
require_once 'config.php'; // Assumed to contain DB_HOST, DB_USER, etc.
require_once 'functions.php'; // Assumed to contain getSessionData, checkAuth, hasPermission, and the new agent functions

$connection = getDBConnection();

// Provide a fallback implementation for getAgentProperties if it's not defined in functions.php
if (!function_exists('getAgentProperties')) {
    /**
     * Fetch properties listed by a given agent.
     *
     * @param int $agent_id
     * @return array
     */
    function getAgentProperties($agent_id)
    {
        $agent_id = intval($agent_id);
        $results = [];

        // Ensure DB constants are available
        if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
            return $results;
        }

        $mysqli = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($mysqli->connect_errno) {
            return $results;
        }

        // Convert user_id to agent_id from agent table
        // The property table uses agent.agent_id, not users.user_id
        $actual_agent_id = null;
        
        // First, get license_no from users table
        $stmt = $mysqli->prepare("SELECT license_no FROM users WHERE user_id = ? AND role = 'agent' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $agent_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result && $result->num_rows > 0) {
                $user_row = $result->fetch_assoc();
                $license_no = $user_row['license_no'] ?? null;
                $stmt->close();
                
                // Then get agent_id from agent table using license_no
                if ($license_no) {
                    $stmt = $mysqli->prepare("SELECT agent_id FROM agent WHERE license_no = ? LIMIT 1");
                    if ($stmt) {
                        $stmt->bind_param('s', $license_no);
                        $stmt->execute();
                        $agent_result = $stmt->get_result();
                        if ($agent_result && $agent_result->num_rows > 0) {
                            $agent_row = $agent_result->fetch_assoc();
                            $actual_agent_id = $agent_row['agent_id'];
                        }
                        $stmt->close();
                    }
                }
            } else {
                $stmt->close();
            }
        }
        
        // If we couldn't find via license_no, try direct lookup (in case agent_id matches user_id)
        if (!$actual_agent_id) {
            $stmt = $mysqli->prepare("SELECT agent_id FROM agent WHERE agent_id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('i', $agent_id);
                $stmt->execute();
                $result = $stmt->get_result();
                if ($result && $result->num_rows > 0) {
                    $agent_row = $result->fetch_assoc();
                    $actual_agent_id = $agent_row['agent_id'];
                }
                $stmt->close();
            }
        }
        
        // If still no agent_id, use the original value (might work if they match)
        if (!$actual_agent_id) {
            $actual_agent_id = $agent_id;
        }

        // Query the property table (singular) - this is where properties are actually stored
        // Try property table first (where addPropertyByAgent inserts)
        $sql = "SELECT p.prop_id as property_id, 
                       CONCAT('Property at ', p.address) as title,
                       p.description, 
                       p.price, 
                       p.address, 
                       p.city, 
                       p.type as property_type, 
                       p.status, 
                       p.bedrooms, 
                       p.bathrooms, 
                       p.square_feet as size_sqft, 
                       p.image_url,
                       p.listing_date
                FROM property p
                WHERE p.agent_id = ?
                ORDER BY p.listing_date DESC, p.prop_id DESC";
        
        $stmt = $mysqli->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('i', $actual_agent_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $results[] = $row;
            }
            $stmt->close();
        }
        
        // Also try properties table (plural) as fallback for legacy data
        if (empty($results)) {
            $sql = "SELECT p.property_id, p.title, p.description, p.price, p.address, p.city, 
                           p.property_type, p.status, p.bedrooms, p.bathrooms, p.size_sqft, p.image_url,
                           NULL as listing_date
                    FROM properties p
                    WHERE p.agent_id = ?
                    ORDER BY p.property_id DESC";
            $stmt = $mysqli->prepare($sql);
            if ($stmt) {
                $stmt->bind_param('i', $agent_id);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $results[] = $row;
                }
                $stmt->close();
            }
        }

        $mysqli->close();
        return $results;
    }
}

// Provide fallback implementations for other functions if not defined in functions.php
if (!function_exists('getAllAgentClients')) {
    function getAllAgentClients($agent_id)
    {
        $agent_id = intval($agent_id);
        $results = [];

        if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
            return $results;
        }

        $mysqli = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($mysqli->connect_errno) {
            return $results;
        }

        $sql = "SELECT client_id, name, email, phone, created_at
                FROM clients
                WHERE created_by_agent_id = ?
                ORDER BY created_at DESC";
        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param('i', $agent_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $results[] = $row;
            }
            $stmt->close();
        }

        $mysqli->close();
        return $results;
    }
}

if (!function_exists('getAgentViewings')) {
    function getAgentViewings($agent_id)
    {
        $agent_id = intval($agent_id);
        $results = [];

        if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
            return $results;
        }

        $mysqli = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($mysqli->connect_errno) {
            return $results;
        }

        // Resolve agent_id from users table to agent table
        $actual_agent_id = null;
        
        // First, get license_no from users table
        $stmt = $mysqli->prepare("SELECT license_no FROM users WHERE user_id = ? AND role = 'agent' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $agent_id);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res && $res->num_rows > 0) {
                $user_row = $res->fetch_assoc();
                $license_no = $user_row['license_no'] ?? null;
                $stmt->close();
                
                // Then get agent_id from agent table using license_no
                if ($license_no) {
                    $stmt = $mysqli->prepare("SELECT agent_id FROM agent WHERE license_no = ? LIMIT 1");
                    if ($stmt) {
                        $stmt->bind_param('s', $license_no);
                        $stmt->execute();
                        $res = $stmt->get_result();
                        if ($res && $res->num_rows > 0) {
                            $agent_row = $res->fetch_assoc();
                            $actual_agent_id = $agent_row['agent_id'];
                        }
                        $stmt->close();
                    }
                }
            } else {
                $stmt->close();
            }
        }
        
        // If we couldn't find via license_no, try direct lookup (in case agent_id matches user_id)
        if (!$actual_agent_id) {
            $stmt = $mysqli->prepare("SELECT agent_id FROM agent WHERE agent_id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('i', $agent_id);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && $res->num_rows > 0) {
                    $agent_row = $res->fetch_assoc();
                    $actual_agent_id = $agent_row['agent_id'];
                }
                $stmt->close();
            }
        }
        
        // If still no agent_id, use the original value (might work if they match)
        if (!$actual_agent_id) {
            $actual_agent_id = $agent_id;
        }

        // Try property_viewings table first (newer structure)
        $sql = "SELECT pv.viewing_id, p.address, 
                       pv.user_name as client_name, 
                       CONCAT(pv.viewing_date, ' ', pv.viewing_time) as viewing_date,
                       pv.status, p.prop_id as property_id,
                       pv.viewing_date as viewing_date_only,
                       pv.viewing_time as viewing_time_only
                FROM property_viewings pv
                JOIN property p ON pv.prop_id = p.prop_id
                WHERE (pv.agent_id = ? OR p.agent_id = ?)
                ORDER BY pv.viewing_date DESC, pv.viewing_time DESC";
        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param('ii', $actual_agent_id, $actual_agent_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $results[] = $row;
            }
            $stmt->close();
        }

        // If no results from property_viewings, try viewing table (legacy)
        if (empty($results)) {
            $sql = "SELECT v.viewing_id, p.address, 
                           c.name as client_name, 
                           v.datetime as viewing_date,
                           'Scheduled' as status, p.prop_id as property_id
                    FROM viewing v
                    JOIN property p ON v.prop_id = p.prop_id
                    LEFT JOIN client c ON v.client_id = c.client_id
                    WHERE (v.agent_id = ? OR p.agent_id = ?)
                    ORDER BY v.datetime DESC";
            if ($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param('ii', $actual_agent_id, $actual_agent_id);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $results[] = $row;
                }
                $stmt->close();
            }
        }

        $mysqli->close();
        return $results;
    }
}

if (!function_exists('getAgentOffers')) {
    function getAgentOffers($agent_id)
    {
        $agent_id = intval($agent_id);
        $results = [];

        if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
            return $results;
        }

        $mysqli = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($mysqli->connect_errno) {
            return $results;
        }

        $sql = "SELECT o.offer_id, p.title as address, u.name as client_name,
                       o.offer_amount as amount, o.offer_date, o.status, p.property_id
                FROM offers o
                JOIN properties p ON o.property_id = p.property_id
                JOIN users u ON o.client_id = u.user_id
                WHERE p.agent_id = ?
                ORDER BY o.offer_date DESC";
        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param('i', $agent_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $results[] = $row;
            }
            $stmt->close();
        }

        $mysqli->close();
        return $results;
    }
}

if (!function_exists('getAgentTransactions')) {
    function getAgentTransactions($agent_id)
    {
        $agent_id = intval($agent_id);
        $results = [];

        if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
            return $results;
        }

        $mysqli = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($mysqli->connect_errno) {
            return $results;
        }

        $sql = "SELECT t.txn_id, p.title as address, t.final_price, 
                       t.date, t.status, p.property_id
                FROM transaction t
                JOIN offers o ON t.offer_id = o.offer_id
                JOIN properties p ON o.property_id = p.property_id
                WHERE p.agent_id = ?
                ORDER BY t.date DESC";
        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param('i', $agent_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $results[] = $row;
            }
            $stmt->close();
        }

        $mysqli->close();
        return $results;
    }
}

if (!function_exists('calculateAgentCommission')) {
    function calculateAgentCommission($agent_id)
    {
        $agent_id = intval($agent_id);
        $result = ['closed_deals' => 0, 'total_commission' => 0];

        if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
            return $result;
        }

        $mysqli = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($mysqli->connect_errno) {
            return $result;
        }

        $sql = "SELECT COUNT(*) as closed_deals, 
                       COALESCE(SUM(t.final_price * 0.03), 0) as total_commission
                FROM transaction t
                JOIN offers o ON t.offer_id = o.offer_id
                JOIN properties p ON o.property_id = p.property_id
                WHERE p.agent_id = ? AND t.status = 'Closed'";
        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param('i', $agent_id);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $result = $row;
            }
            $stmt->close();
        }

        $mysqli->close();
        return $result;
    }
}

if (!function_exists('getTopAgentPerformance')) {
    function getTopAgentPerformance()
    {
        $results = [];

        if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
            return $results;
        }

        $mysqli = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($mysqli->connect_errno) {
            return $results;
        }

        $sql = "SELECT u.user_id as agent_id, u.name, 
                       COUNT(DISTINCT t.txn_id) as closed_deals,
                       COALESCE(SUM(t.final_price * 0.03), 0) as total_commission
                FROM users u
                LEFT JOIN properties p ON u.user_id = p.agent_id
                LEFT JOIN offers o ON p.property_id = o.property_id
                LEFT JOIN transaction t ON o.offer_id = t.offer_id AND t.status = 'Closed'
                WHERE u.role = 'agent'
                GROUP BY u.user_id, u.name
                ORDER BY total_commission DESC
                LIMIT 10";
        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $results[] = $row;
            }
            $stmt->close();
        }

        $mysqli->close();
        return $results;
    }
}

if (!function_exists('addClientByAgent')) {
    function addClientByAgent($name, $email, $phone, $agent_id)
    {
        if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
            return ['success' => false, 'error' => 'Database configuration missing'];
        }

        $mysqli = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($mysqli->connect_errno) {
            return ['success' => false, 'error' => 'Database connection failed'];
        }

        $password = password_hash('client123', PASSWORD_DEFAULT);
        
        // Check if client_id has AUTO_INCREMENT
        $checkAutoIncrement = $mysqli->query("SHOW COLUMNS FROM clients WHERE Field = 'client_id' AND Extra LIKE '%auto_increment%'");
        $hasAutoIncrement = ($checkAutoIncrement && $checkAutoIncrement->num_rows > 0);
        if ($checkAutoIncrement) {
            $checkAutoIncrement->close();
        }

        if ($hasAutoIncrement) {
            // client_id will auto-increment, don't include it in INSERT
            $sql = "INSERT INTO clients (name, email, phone, password, created_by_agent_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())";
            $stmt = $mysqli->prepare($sql);
            if ($stmt) {
                $stmt->bind_param('ssssi', $name, $email, $phone, $password, $agent_id);
                if ($stmt->execute()) {
                    $client_id = $mysqli->insert_id;
                    $stmt->close();
                    $mysqli->close();
                    return ['success' => true, 'client_id' => $client_id];
                } else {
                    $error = $stmt->error;
                    $stmt->close();
                    $mysqli->close();
                    return ['success' => false, 'error' => $error];
                }
            }
        } else {
            // Get next client_id manually if AUTO_INCREMENT is not set
            $maxIdResult = $mysqli->query("SELECT COALESCE(MAX(client_id), 0) + 1 AS next_id FROM clients");
            if ($maxIdResult) {
                $maxRow = $maxIdResult->fetch_assoc();
                $next_client_id = $maxRow['next_id'];
                $maxIdResult->close();
            } else {
                $next_client_id = 1; // Fallback to 1 if query fails
            }
            
            // Insert with explicit client_id
            $sql = "INSERT INTO clients (client_id, name, email, phone, password, created_by_agent_id, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())";
            $stmt = $mysqli->prepare($sql);
            if ($stmt) {
                $stmt->bind_param('issssi', $next_client_id, $name, $email, $phone, $password, $agent_id);
                if ($stmt->execute()) {
                    $stmt->close();
                    $mysqli->close();
                    return ['success' => true, 'client_id' => $next_client_id];
                } else {
                    $error = $stmt->error;
                    $stmt->close();
                    $mysqli->close();
                    return ['success' => false, 'error' => $error];
                }
            }
        }

        $mysqli->close();
        return ['success' => false, 'error' => 'Failed to prepare statement'];
    }
}

if (!function_exists('updateClient')) {
    function updateClient($client_id, $name, $email, $phone, $agent_id)
    {
        if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
            return ['success' => false, 'error' => 'Database configuration missing'];
        }

        $mysqli = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($mysqli->connect_errno) {
            return ['success' => false, 'error' => 'Database connection failed'];
        }

        $sql = "UPDATE clients SET name = ?, email = ?, phone = ? WHERE client_id = ? AND created_by_agent_id = ?";

        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param('sssii', $name, $email, $phone, $client_id, $agent_id);
            if ($stmt->execute()) {
                $stmt->close();
                $mysqli->close();
                return ['success' => true];
            } else {
                $error = $stmt->error;
                $stmt->close();
                $mysqli->close();
                return ['success' => false, 'error' => $error];
            }
        }

        $mysqli->close();
        return ['success' => false, 'error' => 'Failed to prepare statement'];
    }
}

if (!function_exists('deleteClient')) {
    function deleteClient($client_id, $agent_id)
    {
        if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
            return ['success' => false, 'error' => 'Database configuration missing'];
        }

        $mysqli = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($mysqli->connect_errno) {
            return ['success' => false, 'error' => 'Database connection failed'];
        }

        $sql = "DELETE FROM clients WHERE client_id = ? AND created_by_agent_id = ?";

        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param('ii', $client_id, $agent_id);
            if ($stmt->execute()) {
                $stmt->close();
                $mysqli->close();
                return ['success' => true];
            } else {
                $error = $stmt->error;
                $stmt->close();
                $mysqli->close();
                return ['success' => false, 'error' => $error];
            }
        }

        $mysqli->close();
        return ['success' => false, 'error' => 'Failed to prepare statement'];
    }
}

if (!function_exists('sanitizeInput')) {
    function sanitizeInput($data)
    {
        return htmlspecialchars(trim($data));
    }
}

if (!function_exists('addPropertyByAgent')) {
    function addPropertyByAgent($property_data, $agent_id)
    {
        if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
            return ['success' => false, 'error' => 'Database configuration missing'];
        }

        $mysqli = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($mysqli->connect_errno) {
            return ['success' => false, 'error' => 'Database connection failed'];
        }

        $sql = "INSERT INTO properties (agent_id, title, description, price, address, city, property_type, status, bedrooms, bathrooms, size_sqft) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        if ($stmt = $mysqli->prepare($sql)) {
            $title = "Property at " . substr($property_data['address'], 0, 50);
            $city = "Unknown";
            if (preg_match('/([A-Za-z\s]+),?\s*([A-Za-z\s]+)$/', $property_data['address'], $matches)) {
                $city = $matches[2] ?? $matches[1] ?? "Unknown";
            }

            $stmt->bind_param(
                'issdssssiii',
                $agent_id,
                $title,
                $property_data['description'],
                $property_data['price'],
                $property_data['address'],
                $city,
                $property_data['type'],
                $property_data['status'],
                $property_data['bedrooms'],
                $property_data['bathrooms'],
                $property_data['square_footage']
            );

            if ($stmt->execute()) {
                $stmt->close();
                $mysqli->close();
                return ['success' => true];
            } else {
                $error = $stmt->error;
                $stmt->close();
                $mysqli->close();
                return ['success' => false, 'error' => $error];
            }
        }

        $mysqli->close();
        return ['success' => false, 'error' => 'Failed to prepare statement'];
    }
}

if (!function_exists('delete_Property')) {
    function delete_Property($property_id, $agent_id)
    {
        if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
            return ['success' => false, 'error' => 'Database configuration missing'];
        }

        $mysqli = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($mysqli->connect_errno) {
            return ['success' => false, 'error' => 'Database connection failed'];
        }

        $sql = "DELETE FROM properties WHERE property_id = ? AND agent_id = ?";

        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param('ii', $property_id, $agent_id);
            if ($stmt->execute()) {
                $stmt->close();
                $mysqli->close();
                return ['success' => true];
            } else {
                $error = $stmt->error;
                $stmt->close();
                $mysqli->close();
                return ['success' => false, 'error' => $error];
            }
        }

        $mysqli->close();
        return ['success' => false, 'error' => 'Failed to prepare statement'];
    }
}

if (!function_exists('getAgentDashboardOverview')) {
    function getAgentDashboardOverview($agent_id)
    {
        return [
            'recent_activities' => [],
            'recent_offers' => [],
            'active_properties' => [],
            'performance' => ['closed_deals' => 0, 'total_commission' => 0, 'total_active_properties' => 0, 'success_rate' => 0, 'avg_days_on_market' => 0]
        ];
    }
}

if (!function_exists('getAgentProfile')) {
    function getAgentProfile($agent_id)
    {
        $agent_id = intval($agent_id);
        $result = [];

        if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
            return $result;
        }

        $mysqli = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($mysqli->connect_errno) {
            return $result;
        }

        $sql = "SELECT u.user_id, u.name, u.email, u.contact, u.license_no, u.created_at,
                       COUNT(DISTINCT p.property_id) as total_properties,
                       COUNT(DISTINCT c.client_id) as total_clients
                FROM users u
                LEFT JOIN properties p ON u.user_id = p.agent_id
                LEFT JOIN clients c ON u.user_id = c.created_by_agent_id
                WHERE u.user_id = ? AND u.role = 'agent'
                GROUP BY u.user_id, u.name, u.email, u.contact, u.license_no, u.created_at";
        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param('i', $agent_id);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $result = $row;
            }
            $stmt->close();
        }

        $mysqli->close();
        return $result;
    }
}

if (!function_exists('getPropertyTypes')) {
    function getPropertyTypes()
    {
        return [
            'House' => 'House',
            'Apartment' => 'Apartment',
            'Condo' => 'Condominium',
            'Villa' => 'Villa',
            'Land' => 'Land',
            'Commercial' => 'Commercial',
            'Multi-Family' => 'Multi-Family'
        ];
    }
}

if (!function_exists('getPropertyStatuses')) {
    function getPropertyStatuses()
    {
        return [
            'For Sale' => 'For Sale',
            'Pending' => 'Pending',
            'Sold' => 'Sold',
            'Archived' => 'Archived'
        ];
    }
}

$agent_id = null;
$agent_name = 'Agent';
$message = '';
$error = '';

// Initialize dashboard data arrays with empty defaults
$clients = [];
$listed_properties = [];
$upcoming_viewings = [];
$active_offers = [];
$completed_transactions = [];
$performance = ['closed_deals' => 0, 'total_commission' => 0];
$top_agents = [];
$agent_profile = [];

// Check authentication and agent role
try {
    // Simple authentication check
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'agent') {
        header('Location: login.php?error=' . urlencode("Please login as agent."));
        exit();
    }

    // Get agent session data and normalize the identifier to a valid FK-safe user_id
    $raw_agent_identifier = $_SESSION['user_id'];
    $agent_id = resolveAgentUserId($raw_agent_identifier);
    $_SESSION['agent_identifier'] = $raw_agent_identifier;
    $_SESSION['user_id'] = $agent_id;
    $agent_name = htmlspecialchars($_SESSION['name'] ?? 'Agent');

    // --- Handle CRUD Operations (Add/Edit/Delete Client) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['add_client'])) {
            $name = sanitizeInput($_POST['name']);
            $email = sanitizeInput($_POST['email']);
            $phone = sanitizeInput($_POST['phone']);
            $password = sanitizeInput($_POST['password'] ?? 'client123'); // Default password

            $result = addClientByAgent($name, $email, $phone, $agent_id);

            if ($result['success']) {
                $_SESSION['message'] = "Client '{$name}' added successfully. Default password: {$password}";
            } else {
                $_SESSION['error'] = "Failed to add client: " . $result['error'];
            }
            header('Location: agent_dashboard.php?tab=clients');
            exit();
        } elseif (isset($_POST['update_client'])) {
            $client_id = intval($_POST['client_id']);
            $name = sanitizeInput($_POST['name']);
            $email = sanitizeInput($_POST['email']);
            $phone = sanitizeInput($_POST['phone']);

            $result = updateClient($client_id, $name, $email, $phone, $agent_id);

            if ($result['success']) {
                $_SESSION['message'] = "Client '{$name}' updated successfully.";
            } else {
                $_SESSION['error'] = "Failed to update client: " . $result['error'];
            }
            header('Location: agent_dashboard.php?tab=clients');
            exit();
        } elseif (isset($_POST['delete_client'])) {
            $client_id = intval($_POST['client_id']);

            $result = deleteClient($client_id, $agent_id);

            if ($result['success']) {
                $_SESSION['message'] = "Client deleted successfully.";
            } else {
                $_SESSION['error'] = "Failed to delete client: " . $result['error'];
            }
            header('Location: agent_dashboard.php?tab=clients');
            exit();
        }
    }

    // Load Flash Messages
    $message = $_SESSION['message'] ?? '';
    $error = $_SESSION['error'] ?? '';
    unset($_SESSION['message'], $_SESSION['error']);

    // --- Dashboard Dynamic Data Fetching ---
    // Only fetch data if agent_id is available
    if ($agent_id) {
        $clients = getAllAgentClients($agent_id);
        $listed_properties = getAgentProperties($agent_id);
        $upcoming_viewings = getAgentViewings($agent_id);
        $active_offers = getAgentOffers($agent_id);
        $completed_transactions = getAgentTransactions($agent_id);
        $performance = calculateAgentCommission($agent_id);
        $top_agents = getTopAgentPerformance();
        $agent_profile = getAgentProfile($agent_id);
    }

    // Ensure performance array has required keys
    if (!isset($performance['closed_deals'])) {
        $performance['closed_deals'] = 0;
    }
    if (!isset($performance['total_commission'])) {
        $performance['total_commission'] = 0;
    }

    // Determine performance badge
    $badge = 'Trainee';
    if ($performance['closed_deals'] >= 10) {
        $badge = 'Top Closer';
    } elseif ($performance['closed_deals'] >= 5) {
        $badge = 'Senior Agent';
    } elseif ($performance['closed_deals'] >= 1) {
        $badge = 'Active Agent';
    }
} catch (Exception $e) {
    // Redirect to login on error
    header('Location: login.php?error=' . urlencode($e->getMessage()));
    exit();
}

// In the POST handling section, add property handling:
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ... existing client handling code ...

    if (isset($_POST['add_property'])) {
        $property_data = [
            'address' => sanitizeInput($_POST['address']),
            'type' => sanitizeInput($_POST['type']),
            'bedrooms' => intval($_POST['bedrooms']),
            'bathrooms' => intval($_POST['bathrooms']),
            'price' => floatval($_POST['price']),
            'square_footage' => intval($_POST['square_footage']),
            'description' => sanitizeInput($_POST['description']),
            'status' => sanitizeInput($_POST['status']),
            'listing_date' => sanitizeInput($_POST['listing_date']),
            'image' => $_FILES['property_image'] ?? null
        ];

        $result = addPropertyByAgent($property_data, $agent_id);

        if ($result['success']) {
            $_SESSION['message'] = "Property added successfully!";
        } else {
            $_SESSION['error'] = "Failed to add property: " . $result['error'];
        }
        header('Location: agent_dashboard.php?tab=properties');
        exit();
    } elseif (isset($_POST['delete_property'])) {
        $property_id = intval($_POST['property_id']);

        $result = delete_Property($property_id, $agent_id);

        if ($result['success']) {
            $_SESSION['message'] = "Property deleted successfully.";
        } else {
            $_SESSION['error'] = "Failed to delete property: " . $result['error'];
        }
        header('Location: agent_dashboard.php?tab=properties');
        exit();
    }
}

// Get comprehensive dashboard data
$dashboard_overview = getAgentDashboardOverview($agent_id);

// Extract individual components
$recent_activities = $dashboard_overview['recent_activities'] ?? [];
$recent_offers = $dashboard_overview['recent_offers'] ?? [];
$active_properties = $dashboard_overview['active_properties'] ?? [];
$performance_metrics = $dashboard_overview['performance'] ?? [];

// Update existing variables with new data
$listed_properties = $active_properties; // This will now have search/sort capabilities
$active_offers = $recent_offers; // This will now have filtering capabilities

// Update performance data with comprehensive metrics
$performance = [
    'closed_deals' => $performance_metrics['closed_deals'] ?? $performance['closed_deals'],
    'total_commission' => $performance_metrics['total_commission'] ?? $performance['total_commission'],
    'total_active_properties' => $performance_metrics['total_active_properties'] ?? count($listed_properties),
    'success_rate' => $performance_metrics['success_rate'] ?? 0,
    'avg_days_on_market' => $performance_metrics['avg_days_on_market'] ?? 0
];

// Determine active tab
$active_tab = $_GET['tab'] ?? 'dashboard';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agent Dashboard - <?php echo $agent_name; ?></title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <!-- Custom CSS -->
    <style>
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
            border-left: 4px solid #0d6efd;
            cursor: pointer;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-icon {
            font-size: 2rem;
            margin-bottom: 10px;
        }

        .profile-card {
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }

        .badge-performance {
            font-size: 1.1rem;
            padding: 8px 16px;
        }

        .nav-tabs .nav-link.active {
            font-weight: bold;
            border-bottom: 3px solid #0d6efd;
        }
    </style>
</head>

<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="agent_dashboard.php">
                <i class="fas fa-home me-2"></i>Agent Portal
            </a>
            <span class="navbar-text me-auto">
                Welcome, <?php echo $agent_name; ?>!
            </span>
            <ul class="navbar-nav">
                <li class="nav-item">
                    <a class="nav-link" href="logout.php">
                        <i class="fas fa-sign-out-alt me-1"></i>Logout
                    </a>
                </li>
            </ul>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Flash Messages -->
        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i><?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Tab Navigation -->
        <ul class="nav nav-tabs" id="agentTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo $active_tab == 'dashboard' ? 'active' : ''; ?>" id="dashboard-tab" data-bs-toggle="tab" data-bs-target="#dashboard" type="button" role="tab">
                    <i class="fas fa-home me-1"></i> Dashboard
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo $active_tab == 'profile' ? 'active' : ''; ?>" id="profile-tab" data-bs-toggle="tab" data-bs-target="#profile" type="button" role="tab">
                    <i class="fas fa-user me-1"></i> My Profile
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo $active_tab == 'clients' ? 'active' : ''; ?>" id="clients-tab" data-bs-toggle="tab" data-bs-target="#clients" type="button" role="tab">
                    <i class="fas fa-users me-1"></i> My Clients
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo $active_tab == 'properties' ? 'active' : ''; ?>" id="properties-tab" data-bs-toggle="tab" data-bs-target="#properties" type="button" role="tab">
                    <i class="fas fa-building me-1"></i> Properties
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo $active_tab == 'viewings' ? 'active' : ''; ?>" id="viewings-tab" data-bs-toggle="tab" data-bs-target="#viewings" type="button" role="tab">
                    <i class="fas fa-calendar-check me-1"></i> Viewings
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo $active_tab == 'offers' ? 'active' : ''; ?>" id="offers-tab" data-bs-toggle="tab" data-bs-target="#offers" type="button" role="tab">
                    <i class="fas fa-hand-holding-usd me-1"></i> Offers
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo $active_tab == 'transactions' ? 'active' : ''; ?>" id="transactions-tab" data-bs-toggle="tab" data-bs-target="#transactions" type="button" role="tab">
                    <i class="fas fa-dollar-sign me-1"></i> Transactions
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo $active_tab == 'performance' ? 'active' : ''; ?>" id="performance-tab" data-bs-toggle="tab" data-bs-target="#performance" type="button" role="tab">
                    <i class="fas fa-chart-line me-1"></i> Performance
                </button>
            </li>
        </ul>

        <!-- Tab Content -->
        <div class="tab-content py-4" id="agentTabsContent">

            <!-- 1. DASHBOARD OVERVIEW -->
            <div class="tab-pane fade <?php echo $active_tab == 'dashboard' ? 'show active' : ''; ?>" id="dashboard" role="tabpanel">
                <h2 class="mb-4">Quick Overview</h2>
                <div class="row">
                    <!-- Stat Card: Properties -->
                    <div class="col-md-3 mb-4">
                        <div class="stat-card text-center text-primary" onclick="switchTab('properties')">
                            <i class="stat-icon fas fa-home"></i>
                            <h3 class="mt-2 mb-0"><?php echo count($listed_properties); ?></h3>
                            <p class="text-muted mb-0">Listed Properties</p>
                        </div>
                    </div>
                    <!-- Stat Card: Clients -->
                    <div class="col-md-3 mb-4">
                        <div class="stat-card text-center text-info" onclick="switchTab('clients')">
                            <i class="stat-icon fas fa-users"></i>
                            <h3 class="mt-2 mb-0"><?php echo count($clients); ?></h3>
                            <p class="text-muted mb-0">Associated Clients</p>
                        </div>
                    </div>
                    <!-- Stat Card: Viewings -->
                    <div class="col-md-3 mb-4">
                        <div class="stat-card text-center text-warning" onclick="switchTab('viewings')">
                            <i class="stat-icon fas fa-calendar-alt"></i>
                            <h3 class="mt-2 mb-0"><?php echo count($upcoming_viewings); ?></h3>
                            <p class="text-muted mb-0">Upcoming Viewings</p>
                        </div>
                    </div>
                    <!-- Stat Card: Deals Closed -->
                    <div class="col-md-3 mb-4">
                        <div class="stat-card text-center text-success" onclick="switchTab('transactions')">
                            <i class="stat-icon fas fa-check-double"></i>
                            <h3 class="mt-2 mb-0"><?php echo $performance['closed_deals']; ?></h3>
                            <p class="text-muted mb-0">Deals Closed</p>
                        </div>
                    </div>
                </div>

                <!-- Recent Activities Section -->
                <div class="row mt-4">
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0"><i class="fas fa-rss me-2"></i>Recent Activities</h5>
                            </div>
                            <div class="card-body">
                                <?php if (!empty($active_offers) || !empty($upcoming_viewings)): ?>
                                    <div class="list-group">
                                        <?php foreach (array_slice($active_offers, 0, 3) as $offer): ?>
                                            <div class="list-group-item">
                                                <div class="d-flex w-100 justify-content-between">
                                                    <h6 class="mb-1">
                                                        <i class="fas fa-hand-holding-usd text-success me-2"></i>
                                                        New Offer: <?php echo formatCurrency($offer['amount'], 2); ?> on <?php echo htmlspecialchars($offer['address']); ?>
                                                    </h6>
                                                    <small class="text-muted"><?php echo date('M j, Y', strtotime($offer['offer_date'])); ?></small>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                        <?php foreach (array_slice($upcoming_viewings, 0, 2) as $viewing): ?>
                                            <div class="list-group-item">
                                                <div class="d-flex w-100 justify-content-between">
                                                    <h6 class="mb-1">
                                                        <i class="fas fa-calendar text-info me-2"></i>
                                                        Viewing Scheduled: <?php echo htmlspecialchars($viewing['address'] ?? 'Property'); ?>
                                                    </h6>
                                                    <small class="text-muted">
                                                        <?php 
                                                        $viewing_datetime = $viewing['viewing_date'] ?? null;
                                                        if (!$viewing_datetime && isset($viewing['viewing_date_only']) && isset($viewing['viewing_time_only'])) {
                                                            $viewing_datetime = $viewing['viewing_date_only'] . ' ' . $viewing['viewing_time_only'];
                                                        }
                                                        echo $viewing_datetime ? date('M j, Y H:i', strtotime($viewing_datetime)) : 'N/A';
                                                        ?>
                                                    </small>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center text-muted py-4">
                                        <i class="fas fa-inbox fa-3x mb-3"></i>
                                        <p>No recent activities found.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Performance Summary</h5>
                            </div>
                            <div class="card-body">
                                <div class="text-center">
                                    <h3 class="text-success"><?php echo formatCurrency($performance['total_commission'], 2); ?></h3>
                                    <p class="text-muted">Total Commission</p>
                                    <span class="badge bg-<?php
                                                            echo $badge === 'Top Closer' ? 'warning text-dark' : ($badge === 'Senior Agent' ? 'info' : ($badge === 'Active Agent' ? 'primary' : 'secondary'));
                                                            ?> badge-performance"><?php echo $badge; ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. AGENT PROFILE -->
            <div class="tab-pane fade <?php echo $active_tab == 'profile' ? 'show active' : ''; ?>" id="profile" role="tabpanel">
                <h2 class="mb-4">My Profile</h2>
                <div class="row">
                    <div class="col-md-4">
                        <div class="card profile-card">
                            <div class="card-header bg-primary text-white text-center">
                                <i class="fas fa-user-circle fa-5x mb-3"></i>
                                <h4><?php echo htmlspecialchars($agent_profile['name'] ?? $agent_name); ?></h4>
                                <p class="mb-0">Real Estate Agent</p>
                            </div>
                            <div class="card-body">
                                <div class="text-center mb-3">
                                    <span class="badge bg-success fs-6">License: <?php echo htmlspecialchars($agent_profile['license_no'] ?? 'N/A'); ?></span>
                                </div>
                                <hr>
                                <div class="profile-info">
                                    <p><strong><i class="fas fa-envelope me-2 text-primary"></i>Email:</strong><br>
                                        <?php echo htmlspecialchars($agent_profile['email'] ?? 'N/A'); ?></p>

                                    <p><strong><i class="fas fa-phone me-2 text-primary"></i>Contact:</strong><br>
                                        <?php echo htmlspecialchars($agent_profile['contact'] ?? 'N/A'); ?></p>

                                    <p><strong><i class="fas fa-calendar me-2 text-primary"></i>Member Since:</strong><br>
                                        <?php echo date('F j, Y', strtotime($agent_profile['created_at'] ?? 'now')); ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0"><i class="fas fa-chart-pie me-2"></i>Career Statistics</h5>
                            </div>
                            <div class="card-body">
                                <div class="row text-center">
                                    <div class="col-md-4 mb-3">
                                        <div class="border rounded p-3">
                                            <h3 class="text-primary"><?php echo $agent_profile['total_properties'] ?? 0; ?></h3>
                                            <p class="text-muted mb-0">Total Properties</p>
                                        </div>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <div class="border rounded p-3">
                                            <h3 class="text-success"><?php echo $agent_profile['total_clients'] ?? 0; ?></h3>
                                            <p class="text-muted mb-0">Total Clients</p>
                                        </div>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <div class="border rounded p-3">
                                            <h3 class="text-warning"><?php echo $performance['closed_deals']; ?></h3>
                                            <p class="text-muted mb-0">Closed Deals</p>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-4">
                                    <h5>Performance Metrics</h5>
                                    <div class="progress mb-3" style="height: 25px;">
                                        <div class="progress-bar bg-success" style="width: <?php echo min($performance['closed_deals'] * 10, 100); ?>%">
                                            Success Rate: <?php echo min($performance['closed_deals'] * 10, 100); ?>%
                                        </div>
                                    </div>

                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="d-flex justify-content-between">
                                                <span>Listings Active:</span>
                                                <strong><?php echo count($listed_properties); ?></strong>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="d-flex justify-content-between">
                                                <span>Total Commission:</span>
                                                <strong class="text-success"><?php echo formatCurrency($performance['total_commission'], 2); ?></strong>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="card mt-4">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0"><i class="fas fa-cog me-2"></i>Account Settings</h5>
                            </div>
                            <div class="card-body">
                                <div class="d-grid gap-2">
                                    <a href="agent_change_password.php" class="btn btn-outline-primary">
                                        <i class="fas fa-key me-2"></i>Change Password
                                    </a>
                                    <small class="text-muted text-center mt-2">
                                        Update your account password to keep your account secure
                                    </small>
                                </div>
                            </div>
                        </div>

                        <div class="card mt-4">
                            <div class="card-header bg-warning text-dark">
                                <h5 class="mb-0"><i class="fas fa-trophy me-2"></i>Achievements</h5>
                            </div>
                            <div class="card-body">
                                <div class="row text-center">
                                    <div class="col-md-6 mb-3">
                                        <i class="fas fa-medal fa-2x text-<?php echo $performance['closed_deals'] >= 1 ? 'warning' : 'secondary'; ?> mb-2"></i>
                                        <h6>First Deal</h6>
                                        <small class="text-muted">Close your first property deal</small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <i class="fas fa-star fa-2x text-<?php echo $performance['closed_deals'] >= 5 ? 'warning' : 'secondary'; ?> mb-2"></i>
                                        <h6>Top Performer</h6>
                                        <small class="text-muted">Close 5+ deals</small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <i class="fas fa-crown fa-2x text-<?php echo $performance['closed_deals'] >= 10 ? 'warning' : 'secondary'; ?> mb-2"></i>
                                        <h6>Elite Agent</h6>
                                        <small class="text-muted">Close 10+ deals</small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <i class="fas fa-dollar-sign fa-2x text-<?php echo $performance['total_commission'] >= 50000 ? 'success' : 'secondary'; ?> mb-2"></i>
                                        <h6>High Earner</h6>
                                        <small class="text-muted">Earn $50k+ commission</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. CLIENT MANAGEMENT -->
            <div class="tab-pane fade <?php echo $active_tab == 'clients' ? 'show active' : ''; ?>" id="clients" role="tabpanel">
                <div class="d-flex justify-content-between mb-4">
                    <h2>Registered Clients (Leads)</h2>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addClientModal">
                        <i class="fas fa-plus me-1"></i> Add New Client
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover table-striped">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Registered</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($clients)): ?>
                                <?php foreach ($clients as $index => $client): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($client['name'] ?? ''); ?></strong>
                                        </td>
                                        <td><?php echo htmlspecialchars($client['email'] ?? ''); ?></td>
                                        <td><?php echo htmlspecialchars($client['phone'] ?? ''); ?></td>
                                        <td><?php echo date('M j, Y', strtotime($client['created_at'] ?? 'now')); ?></td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <button class="btn btn-outline-info edit-client-btn"
                                                    data-bs-toggle="modal" data-bs-target="#editClientModal"
                                                    data-id="<?php echo $client['client_id'] ?? ''; ?>"
                                                    data-name="<?php echo htmlspecialchars($client['name'] ?? ''); ?>"
                                                    data-email="<?php echo htmlspecialchars($client['email'] ?? ''); ?>"
                                                    data-phone="<?php echo htmlspecialchars($client['phone'] ?? ''); ?>">
                                                    <i class="fas fa-edit"></i> Edit
                                                </button>
                                                <a href="mailto:<?php echo htmlspecialchars($client['email'] ?? ''); ?>" class="btn btn-outline-success">
                                                    <i class="fas fa-envelope"></i> Email
                                                </a>
                                                <button class="btn btn-outline-danger delete-client-btn"
                                                    data-bs-toggle="modal" data-bs-target="#deleteClientModal"
                                                    data-id="<?php echo $client['client_id'] ?? ''; ?>"
                                                    data-name="<?php echo htmlspecialchars($client['name'] ?? ''); ?>">
                                                    <i class="fas fa-trash"></i> Delete
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center py-4">
                                        <i class="fas fa-users fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">No clients associated with your properties yet.</p>
                                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addClientModal">
                                            <i class="fas fa-plus me-1"></i> Add Your First Client
                                        </button>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 4. LISTED PROPERTIES -->
            <div class="tab-pane fade <?php echo $active_tab == 'properties' ? 'show active' : ''; ?>" id="properties" role="tabpanel">
                <div class="d-flex justify-content-between mb-4">
                    <h2>My Listed Properties</h2>
                    <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addPropertyModal">
                        <i class="fas fa-plus me-1"></i> Add Property
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover table-striped">
                        <thead class="table-dark">
                            <tr>
                                <th>Image</th>
                                <th>Title</th>
                                <th>Address</th>
                                <th>Type</th>
                                <th>Price</th>
                                <th>Beds/Baths</th>
                                <th>Size</th>
                                <th>Status</th>
                                <th>Listed</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($listed_properties)): ?>
                                <?php foreach ($listed_properties as $property): ?>
                                    <tr>
                                        <td>
                                            <?php if (!empty($property['image_url'])): ?>
                                                <img src="<?php echo htmlspecialchars($property['image_url']); ?>"
                                                    alt="Property Image"
                                                    style="width: 60px; height: 60px; object-fit: cover; border-radius: 8px;">
                                            <?php else: ?>
                                                <div class="text-muted" style="width: 60px; height: 60px; display: flex; align-items: center; justify-content: center; background: #f8f9fa; border-radius: 8px;">
                                                    <i class="fas fa-home fa-lg"></i>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($property['title'] ?? 'Untitled'); ?></strong>
                                            <?php if (!empty($property['description'])): ?>
                                                <br><small class="text-muted"><?php echo substr(htmlspecialchars($property['description']), 0, 50); ?>...</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($property['address'] ?? ''); ?>
                                            <?php if (!empty($property['city'])): ?>
                                                <br><small class="text-muted"><?php echo htmlspecialchars($property['city']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($property['property_type'] ?? ''); ?></td>
                                        <td><strong><?php echo formatCurrency($property['price'] ?? 0, 2); ?></strong></td>
                                        <td><?php echo $property['bedrooms'] ?? '0'; ?> / <?php echo $property['bathrooms'] ?? '0'; ?></td>
                                        <td><?php echo number_format($property['size_sqft'] ?? 0); ?> sqft</td>
                                        <td>
                                            <span class="badge bg-<?php
                                                                    echo ($property['status'] ?? '') === 'For Sale' ? 'success' : (($property['status'] ?? '') === 'Pending' ? 'warning' : (($property['status'] ?? '') === 'Sold' ? 'info' : 'secondary'));
                                                                    ?>">
                                                <?php echo htmlspecialchars($property['status'] ?? ''); ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('M j, Y', strtotime($property['listing_date'] ?? 'now')); ?></td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <a href="#" class="btn btn-outline-primary">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                                <form method="POST" action="agent_dashboard.php" style="display: inline;">
                                                    <input type="hidden" name="property_id" value="<?php echo $property['property_id'] ?? ''; ?>">
                                                    <button type="submit" name="delete_property" class="btn btn-outline-danger"
                                                        onclick="return confirm('Are you sure you want to delete this property?')">
                                                        <i class="fas fa-trash"></i> Delete
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="10" class="text-center py-4">
                                        <i class="fas fa-home fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">You currently have no listed properties.</p>
                                        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addPropertyModal">
                                            <i class="fas fa-plus me-1"></i> Add Your First Property
                                        </button>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 5. VIEWINGS -->
            <div class="tab-pane fade <?php echo $active_tab == 'viewings' ? 'show active' : ''; ?>" id="viewings" role="tabpanel">
                <h2 class="mb-4">Upcoming and Past Viewings</h2>

                <div class="table-responsive">
                    <table class="table table-hover table-striped">
                        <thead class="table-dark">
                            <tr>
                                <th>Property</th>
                                <th>Client Name</th>
                                <th>Date/Time</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($upcoming_viewings)): ?>
                                <?php foreach ($upcoming_viewings as $viewing): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($viewing['address'] ?? ''); ?></strong>
                                        </td>
                                        <td><?php echo htmlspecialchars($viewing['client_name'] ?? ''); ?></td>
                                        <td>
                                            <?php 
                                            $viewing_datetime = $viewing['viewing_date'] ?? null;
                                            if (!$viewing_datetime && isset($viewing['viewing_date_only']) && isset($viewing['viewing_time_only'])) {
                                                $viewing_datetime = $viewing['viewing_date_only'] . ' ' . $viewing['viewing_time_only'];
                                            }
                                            if ($viewing_datetime) {
                                                echo date('M j, Y H:i', strtotime($viewing_datetime));
                                            } else {
                                                echo 'N/A';
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <?php 
                                            $viewing_timestamp = $viewing_datetime ? strtotime($viewing_datetime) : time();
                                            $is_upcoming = $viewing_timestamp > time();
                                            $status = $viewing['status'] ?? '';
                                            ?>
                                            <span class="badge bg-<?php
                                                                    echo $is_upcoming ? 'info' : (($status === 'Completed') ? 'success' : 'secondary');
                                                                    ?>">
                                                <?php echo $is_upcoming ? 'Upcoming' : 'Past'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button class="btn btn-outline-primary btn-sm">
                                                <i class="fas fa-edit"></i> Reschedule
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center py-4">
                                        <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">No viewings scheduled for your properties.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 6. OFFERS -->
            <div class="tab-pane fade <?php echo $active_tab == 'offers' ? 'show active' : ''; ?>" id="offers" role="tabpanel">
                <h2 class="mb-4">Offers on My Properties</h2>

                <div class="table-responsive">
                    <table class="table table-hover table-striped">
                        <thead class="table-dark">
                            <tr>
                                <th>Property</th>
                                <th>Client Name</th>
                                <th>Offer Amount</th>
                                <th>Date</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($active_offers)): ?>
                                <?php foreach ($active_offers as $offer): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($offer['address'] ?? ''); ?></strong>
                                        </td>
                                        <td><?php echo htmlspecialchars($offer['client_name'] ?? ''); ?></td>
                                        <td>
                                            <strong><?php echo formatCurrency($offer['amount'] ?? 0, 2); ?></strong>
                                        </td>
                                        <td><?php echo date('M j, Y', strtotime($offer['offer_date'] ?? 'now')); ?></td>
                                        <td>
                                            <span class="badge bg-<?php
                                                                    echo ($offer['status'] ?? '') === 'Pending' ? 'warning' : (($offer['status'] ?? '') === 'Accepted' ? 'success' : (($offer['status'] ?? '') === 'Rejected' ? 'danger' : 'secondary'));
                                                                    ?>">
                                                <?php echo htmlspecialchars($offer['status'] ?? ''); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if (($offer['status'] ?? '') === 'Pending'): ?>
                                                <button class="btn btn-success btn-sm me-2">
                                                    <i class="fas fa-check"></i> Accept
                                                </button>
                                                <button class="btn btn-danger btn-sm">
                                                    <i class="fas fa-times"></i> Decline
                                                </button>
                                            <?php else: ?>
                                                <span class="text-muted">No action available</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center py-4">
                                        <i class="fas fa-hand-holding-usd fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">No active offers on your listed properties.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 7. TRANSACTIONS & COMMISSION -->
            <div class="tab-pane fade <?php echo $active_tab == 'transactions' ? 'show active' : ''; ?>" id="transactions" role="tabpanel">
                <h2 class="mb-4">Completed Transactions & Commission</h2>

                <div class="row mb-4">
                    <div class="col-md-6">
                        <div class="stat-card text-center text-dark bg-light">
                            <i class="stat-icon fas fa-chart-bar text-success"></i>
                            <h3 class="mt-2 mb-0 text-success"><?php echo formatCurrency($performance['total_commission'], 2); ?></h3>
                            <p class="text-muted mb-0">Total Commission Earned</p>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="stat-card text-center text-dark bg-light">
                            <i class="stat-icon fas fa-medal text-primary"></i>
                            <h3 class="mt-2 mb-0"><?php echo $performance['closed_deals']; ?></h3>
                            <p class="text-muted mb-0">Total Deals Closed</p>
                        </div>
                    </div>
                </div>

                <h3 class="mt-4">Completed Deals History</h3>
                <div class="table-responsive">
                    <table class="table table-hover table-striped">
                        <thead class="table-dark">
                            <tr>
                                <th>Property</th>
                                <th>Final Price</th>
                                <th>Commission (3%)</th>
                                <th>Close Date</th>
                                <th>Status</th>
                                <th>Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($completed_transactions)): ?>
                                <?php foreach ($completed_transactions as $txn): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($txn['address'] ?? ''); ?></td>
                                        <td><strong><?php echo formatCurrency($txn['final_price'] ?? 0, 2); ?></strong></td>
                                        <td class="text-success"><strong><?php echo formatCurrency(($txn['final_price'] ?? 0) * 0.03, 2); ?></strong></td>
                                        <td><?php echo date('M j, Y', strtotime($txn['date'] ?? 'now')); ?></td>
                                        <td>
                                            <span class="badge bg-<?php
                                                                    echo ($txn['status'] ?? '') === 'Closed' ? 'success' : (($txn['status'] ?? '') === 'In Escrow' ? 'warning' : 'secondary');
                                                                    ?>">
                                                <?php echo htmlspecialchars($txn['status'] ?? ''); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button class="btn btn-outline-secondary btn-sm">
                                                <i class="fas fa-file-alt"></i> View
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center py-4">
                                        <i class="fas fa-receipt fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">No completed transactions yet. Keep closing those deals!</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 8. PERFORMANCE -->
            <div class="tab-pane fade <?php echo $active_tab == 'performance' ? 'show active' : ''; ?>" id="performance" role="tabpanel">
                <h2 class="mb-4">Agent Performance & Recognition</h2>

                <div class="row">
                    <!-- Performance Badge -->
                    <div class="col-md-4 mb-4">
                        <div class="card text-center bg-light h-100">
                            <div class="card-body">
                                <h4 class="text-muted mb-3">Your Current Rank/Badge</h4>
                                <span class="badge badge-performance bg-<?php
                                                                        echo $badge === 'Top Closer' ? 'warning text-dark' : ($badge === 'Senior Agent' ? 'info' : ($badge === 'Active Agent' ? 'primary' : 'secondary'));
                                                                        ?> mb-3" style="font-size: 1.2rem; padding: 10px 20px;">
                                    <?php echo $badge; ?>
                                </span>
                                <p class="text-muted small mt-3">
                                    <?php if ($badge === 'Trainee'): ?>
                                        Close your first deal to become an Active Agent!
                                    <?php elseif ($badge === 'Active Agent'): ?>
                                        Achieve 5+ closed deals for Senior Agent status!
                                    <?php elseif ($badge === 'Senior Agent'): ?>
                                        Reach 10+ closed deals to become a Top Closer!
                                    <?php else: ?>
                                        Congratulations! You're among our top performers!
                                    <?php endif; ?>
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Performance Chart -->
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0"><i class="fas fa-trophy me-2"></i>Top Agent Leaderboard</h5>
                            </div>
                            <div class="card-body">
                                <?php if (!empty($top_agents)): ?>
                                    <ul class="list-group">
                                        <?php foreach ($top_agents as $index => $agent):
                                            $max_commission = $top_agents[0]['total_commission'] > 0 ? $top_agents[0]['total_commission'] : 1;
                                            $commission_percent = ($agent['total_commission'] / $max_commission) * 100;
                                        ?>
                                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                                <div class="d-flex align-items-center">
                                                    <span class="performance-rank me-3 fw-bold">#<?php echo $index + 1; ?></span>
                                                    <div>
                                                        <div class="fw-bold">
                                                            <?php echo htmlspecialchars($agent['name'] ?? ''); ?>
                                                            <?php if (($agent['agent_id'] ?? '') == $agent_id): ?>
                                                                <span class="badge bg-success ms-2">You</span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <small class="text-muted"><?php echo $agent['closed_deals'] ?? 0; ?> Deals Closed</small>
                                                    </div>
                                                </div>
                                                <div class="d-flex align-items-center">
                                                    <div class="w-150 me-3">
                                                        <div class="progress" style="height: 12px; width: 150px;">
                                                            <div class="progress-bar bg-primary" role="progressbar"
                                                                style="width: <?php echo $commission_percent; ?>%;"
                                                                aria-valuenow="<?php echo $commission_percent; ?>"
                                                                aria-valuemin="0" aria-valuemax="100"></div>
                                                        </div>
                                                    </div>
                                                    <strong class="text-success"><?php echo formatCurrency($agent['total_commission'] ?? 0, 0); ?></strong>
                                                </div>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <div class="text-center text-muted py-4">
                                        <i class="fas fa-chart-line fa-3x mb-3"></i>
                                        <p>No agent performance data available yet.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Additional Performance Metrics -->
                <div class="row mt-4">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0"><i class="fas fa-target me-2"></i>Success Metrics</h5>
                            </div>
                            <div class="card-body">
                                <div class="row text-center">
                                    <div class="col-6 mb-3">
                                        <div class="border rounded p-3">
                                            <h4 class="text-primary mb-1"><?php echo count($listed_properties); ?></h4>
                                            <small class="text-muted">Active Listings</small>
                                        </div>
                                    </div>
                                    <div class="col-6 mb-3">
                                        <div class="border rounded p-3">
                                            <h4 class="text-success mb-1"><?php echo count($active_offers); ?></h4>
                                            <small class="text-muted">Active Offers</small>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="border rounded p-3">
                                            <h4 class="text-warning mb-1"><?php echo count($upcoming_viewings); ?></h4>
                                            <small class="text-muted">Scheduled Viewings</small>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="border rounded p-3">
                                            <h4 class="text-danger mb-1"><?php echo $performance['closed_deals']; ?></h4>
                                            <small class="text-muted">Closed Deals</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0"><i class="fas fa-chart-line me-2"></i>Revenue Overview</h5>
                            </div>
                            <div class="card-body">
                                <div class="text-center">
                                    <h2 class="text-success"><?php echo formatCurrency($performance['total_commission'], 2); ?></h2>
                                    <p class="text-muted">Total Commission Earned</p>
                                    <div class="progress mb-3">
                                        <div class="progress-bar bg-success" style="width: 100%">
                                            100% Track Record
                                        </div>
                                    </div>
                                    <small class="text-muted">Based on 3% commission rate</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modals for Client CRUD -->
    <!-- Add Client Modal -->
    <div class="modal fade" id="addClientModal" tabindex="-1" aria-labelledby="addClientModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="addClientModalLabel">
                        <i class="fas fa-user-plus me-2"></i> Add New Client
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="agent_dashboard.php">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="add_name" class="form-label">Full Name *</label>
                            <input type="text" class="form-control" id="add_name" name="name" required>
                        </div>
                        <div class="mb-3">
                            <label for="add_email" class="form-label">Email Address *</label>
                            <input type="email" class="form-control" id="add_email" name="email" required>
                        </div>
                        <div class="mb-3">
                            <label for="add_phone" class="form-label">Phone Number *</label>
                            <input type="text" class="form-control" id="add_phone" name="phone" required>
                        </div>
                        <div class="alert alert-info">
                            <small>
                                <i class="fas fa-info-circle me-1"></i>
                                A default password will be automatically generated for the client.
                            </small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_client" class="btn btn-primary">Save Client</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Client Modal -->
    <div class="modal fade" id="editClientModal" tabindex="-1" aria-labelledby="editClientModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title" id="editClientModalLabel">
                        <i class="fas fa-edit me-2"></i> Edit Client Details
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="agent_dashboard.php">
                    <div class="modal-body">
                        <input type="hidden" name="client_id" id="edit_client_id">
                        <div class="mb-3">
                            <label for="edit_name" class="form-label">Full Name *</label>
                            <input type="text" class="form-control" id="edit_name" name="name" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_email" class="form-label">Email Address *</label>
                            <input type="email" class="form-control" id="edit_email" name="email" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_phone" class="form-label">Phone Number *</label>
                            <input type="text" class="form-control" id="edit_phone" name="phone" required>
                        </div>
                        <p class="text-muted small">
                            Editing client: <span id="client_display_name" class="fw-bold"></span>
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_client" class="btn btn-info text-white">Update Client</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Client Modal -->
    <div class="modal fade" id="deleteClientModal" tabindex="-1" aria-labelledby="deleteClientModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="deleteClientModalLabel">
                        <i class="fas fa-exclamation-triangle me-2"></i> Confirm Deletion
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="agent_dashboard.php">
                    <div class="modal-body">
                        <input type="hidden" name="client_id" id="delete_client_id">
                        <p>Are you sure you want to delete client <strong id="delete_client_name" class="text-danger"></strong>?</p>
                        <p class="text-muted small">
                            This action cannot be undone and may fail if the client has associated offers, viewings, or transactions.
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="delete_client" class="btn btn-danger">Yes, Delete Client</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Add Property Modal -->
    <div class="modal fade" id="addPropertyModal" tabindex="-1" aria-labelledby="addPropertyModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="addPropertyModalLabel">
                        <i class="fas fa-home me-2"></i> Add New Property
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="agent_dashboard.php" enctype="multipart/form-data">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="property_address" class="form-label">Address *</label>
                                    <textarea class="form-control" id="property_address" name="address" rows="2" required
                                        placeholder="Full property address including city and state"></textarea>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="property_type" class="form-label">Property Type *</label>
                                    <select class="form-control" id="property_type" name="type" required>
                                        <option value="">Select Type</option>
                                        <?php foreach (getPropertyTypes() as $key => $value): ?>
                                            <option value="<?php echo $key; ?>"><?php echo $value; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label for="property_bedrooms" class="form-label">Bedrooms *</label>
                                    <input type="number" class="form-control" id="property_bedrooms" name="bedrooms" min="0" required>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label for="property_bathrooms" class="form-label">Bathrooms *</label>
                                    <input type="number" class="form-control" id="property_bathrooms" name="bathrooms" min="1" value="1" required>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label for="property_price" class="form-label">Price ($) *</label>
                                    <input type="number" class="form-control" id="property_price" name="price" min="0" step="0.01" required>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label for="property_square_footage" class="form-label">Square Footage</label>
                                    <input type="number" class="form-control" id="property_square_footage" name="square_footage" min="0">
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="property_status" class="form-label">Status *</label>
                                    <select class="form-control" id="property_status" name="status" required>
                                        <?php foreach (getPropertyStatuses() as $key => $value): ?>
                                            <option value="<?php echo $key; ?>" <?php echo $key === 'For Sale' ? 'selected' : ''; ?>>
                                                <?php echo $value; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="property_listing_date" class="form-label">Listing Date *</label>
                                    <input type="date" class="form-control" id="property_listing_date" name="listing_date"
                                        value="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="property_description" class="form-label">Description</label>
                            <textarea class="form-control" id="property_description" name="description" rows="3"
                                placeholder="Describe the property features, location advantages, amenities, etc."></textarea>
                        </div>

                        <div class="mb-3">
                            <label for="property_image" class="form-label">Property Image</label>
                            <input type="file" class="form-control" id="property_image" name="property_image"
                                accept="image/jpeg, image/png, image/gif">
                            <div class="form-text">Max file size: 5MB. Allowed types: JPG, JPEG, PNG, GIF</div>
                        </div>

                        <div class="alert alert-info">
                            <small>
                                <i class="fas fa-info-circle me-1"></i>
                                Fields marked with * are required. The property will be automatically associated with your agent account.
                            </small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_property" class="btn btn-success">Add Property</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Script to handle Edit/View Client Modal data population
            const editClientModal = document.getElementById('editClientModal');
            if (editClientModal) {
                editClientModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const clientId = button.getAttribute('data-id');
                    const clientName = button.getAttribute('data-name');
                    const clientEmail = button.getAttribute('data-email');
                    const clientPhone = button.getAttribute('data-phone');

                    document.getElementById('edit_client_id').value = clientId;
                    document.getElementById('edit_name').value = clientName;
                    document.getElementById('edit_email').value = clientEmail;
                    document.getElementById('edit_phone').value = clientPhone;
                    document.getElementById('client_display_name').textContent = clientName;
                });
            }

            // Script to handle Delete Client Modal data population
            const deleteClientModal = document.getElementById('deleteClientModal');
            if (deleteClientModal) {
                deleteClientModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const clientId = button.getAttribute('data-id');
                    const clientName = button.getAttribute('data-name');

                    document.getElementById('delete_client_id').value = clientId;
                    document.getElementById('delete_client_name').textContent = clientName;
                });
            }

            // Simple tab activation on page load
            const urlParams = new URLSearchParams(window.location.search);
            const activeTabName = urlParams.get('tab') || 'dashboard';
            const tabButton = document.getElementById(activeTabName + '-tab');
            if (tabButton) {
                new bootstrap.Tab(tabButton).show();
            }
        });

        // Function to switch tabs
        function switchTab(tabName) {
            const tabButton = document.getElementById(tabName + '-tab');
            if (tabButton) {
                new bootstrap.Tab(tabButton).show();
            }
        }
    </script>
</body>

</html>