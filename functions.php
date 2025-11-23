<?php
// functions.php - All application functions
require_once 'config.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Sanitize input data
 */
function sanitizeInput($data)
{
    if (is_array($data)) {
        return array_map('sanitizeInput', $data);
    }
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
}

/**
 * Format currency as UGX (Ugandan Shillings)
 */
function formatCurrency($amount, $decimals = 0)
{
    return 'UGX ' . number_format($amount, $decimals);
}

/**
 * Database connection (MySQLi)
 * 
 * @return mysqli The database connection object.
 * @throws Exception If the database connection fails.
 */
function getDBConnection()
{
    static $conn = null;

    // Check if connection exists but is closed or has errors, reset it
    if ($conn !== null) {
        try {
            // Try to ping the connection to see if it's still alive
            if (!$conn->ping()) {
                // Connection is closed, reset it
                $conn = null;
            }
        } catch (Exception $e) {
            // Connection is closed or invalid, reset it
            $conn = null;
        } catch (Error $e) {
            // Connection object is invalid, reset it
            $conn = null;
        }
    }

    if ($conn === null) {
        try {
            // Verify constants are defined
            if (!defined('DB_HOST') || !defined('DB_NAME') || !defined('DB_USER') || !defined('DB_PASS')) {
                throw new Exception("Database configuration constants are not defined. Please check config.php");
            }
            
            // Try multiple connection methods for XAMPP compatibility
            $hosts_to_try = [DB_HOST, '127.0.0.1', 'localhost'];
            $connection_success = false;
            $last_error = '';
            
            foreach ($hosts_to_try as $host) {
                // Try direct connection first
                $conn = @new mysqli($host, DB_USER, DB_PASS, DB_NAME);
                
                if (!$conn->connect_error) {
                    $connection_success = true;
                    break;
                } else {
                    $last_error = $conn->connect_error;
                    $conn = null;
                    
                    // Try connecting to server without database
                    $temp_conn = @new mysqli($host, DB_USER, DB_PASS);
                    
                    if (!$temp_conn->connect_error) {
                        // Server connection works, check if database exists
                        $db_check = $temp_conn->query("SHOW DATABASES LIKE '" . $temp_conn->real_escape_string(DB_NAME) . "'");
                        
                        if ($db_check && $db_check->num_rows > 0) {
                            // Database exists, try connecting again
                            $conn = @new mysqli($host, DB_USER, DB_PASS, DB_NAME);
                            if (!$conn->connect_error) {
                                $connection_success = true;
                                $temp_conn->close();
                                break;
                            }
                        } else {
                            error_log("Database '" . DB_NAME . "' does not exist on host '" . $host . "'");
                        }
                        $temp_conn->close();
                    } else {
                        error_log("Cannot connect to MySQL server on host '" . $host . "': " . $temp_conn->connect_error);
                    }
                }
            }
            
            if (!$connection_success) {
                error_log("Failed to connect to database after trying all hosts");
                error_log("Last error: " . $last_error);
                error_log("DB_HOST: " . DB_HOST . ", DB_NAME: " . DB_NAME . ", DB_USER: " . DB_USER);
                
                // Provide helpful error message
                if (strpos($last_error, 'Access denied') !== false) {
                    throw new Exception("Database access denied. Please check your username and password in config.php");
                } elseif (strpos($last_error, 'Unknown database') !== false) {
                    throw new Exception("Database '" . DB_NAME . "' does not exist. Please import realestatedb.sql");
                } elseif (strpos($last_error, 'Connection refused') !== false || strpos($last_error, 'Can\'t connect') !== false) {
                    throw new Exception("Cannot connect to MySQL server. Please ensure MySQL/MariaDB is running in XAMPP Control Panel.");
                } else {
                    throw new Exception("Database connection failed: " . $last_error);
                }
            }
            
            // Set charset to UTF-8
            if (!$conn->set_charset("utf8mb4")) {
                error_log("Warning: Could not set charset to utf8mb4: " . $conn->error);
            }
            
        } catch (Exception $e) {
            error_log("Database connection error: " . $e->getMessage());
            error_log("DB_HOST: " . (defined('DB_HOST') ? DB_HOST : 'NOT DEFINED'));
            error_log("DB_NAME: " . (defined('DB_NAME') ? DB_NAME : 'NOT DEFINED'));
            error_log("DB_USER: " . (defined('DB_USER') ? DB_USER : 'NOT DEFINED'));
            throw $e; // Re-throw to preserve original error message
        } catch (Error $e) {
            error_log("Database fatal error: " . $e->getMessage());
            throw new Exception("Database connection error. Please check your configuration.");
        }
    }

    return $conn;
}

/**
 * Execute a prepared SQL statement (MySQLi)
 * This function handles both SELECT and DML statements (INSERT, UPDATE, DELETE).
 *
 * @param string $sql The SQL query string.
 * @param array $params An array of parameters to bind to the query.
 * @return mysqli_result|bool Returns mysqli_result object for SELECT, or TRUE/FALSE for DML.
 */
function executeQuery($sql, $params = [])
{
    $conn = getDBConnection();
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new Exception("Database prepare error: " . $conn->error);
    }

    if (!empty($params)) {
        // Determine the types string for bind_param
        $types = '';
        foreach ($params as $param) {
            if (is_int($param)) {
                $types .= 'i';
            } elseif (is_float($param)) {
                $types .= 'd';
            } else {
                $types .= 's';
            }
        }

        // Use PHP spread operator for bind_param
        if (!empty($types)) {
            $stmt->bind_param($types, ...$params);
        }
    }

    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new Exception("Database execution error: " . $error);
    }

    // Determine the result
    if (strtoupper(substr(trim($sql), 0, 6)) === 'SELECT') {
        $result = $stmt->get_result();
        $stmt->close();
        return $result;
    }

    // For INSERT, UPDATE, DELETE
    $success = $stmt->affected_rows >= 0;
    $stmt->close();
    return $success;
}

/**
 * Get recommended properties for a client (using MySQLi executeQuery)
 */
function getRecommendedProperties($client_id, $limit)
{
    try {
        $limit = (int)$limit;
        $conn = getDBConnection();

        // Check if listing_date column exists
        $orderByColumn = 'p.prop_id DESC';
        try {
            $checkStmt = $conn->query("SHOW COLUMNS FROM property LIKE 'listing_date'");
            if ($checkStmt && $checkStmt->num_rows > 0) {
                $orderByColumn = 'p.listing_date DESC';
            }
            if ($checkStmt) {
                $checkStmt->close();
            }
        } catch (Exception $e) {
            // Use default prop_id ordering
        }

        $sql = "
            SELECT p.prop_id, p.address, p.type, p.bedrooms, p.price, a.name AS agent_name
            FROM property p
            LEFT JOIN agent a ON p.agent_id = a.agent_id
            WHERE p.status = 'Active'
            ORDER BY $orderByColumn
            LIMIT ?
        ";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("SQL Prepare failed: " . $conn->error);
        }
        
        $stmt->bind_param("i", $limit);
        $stmt->execute();
        $result = $stmt->get_result();

        $properties = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $properties[] = $row;
            }
        }
        $stmt->close();
        $conn->close();
        return $properties;
    } catch (Exception $e) {
        error_log("Recommendation error: " . $e->getMessage());
        return []; // Return empty array on failure
    }
}



/**
 * Login user
 */
function loginUser($username, $password, $role)
{
    try {
        $conn = getDBConnection();

        switch ($role) {
            case 'admin':
                return loginAdmin($username, $password, $conn);

            case 'agent':
                return loginAgent($username, $password, $conn);

            case 'client':
                return loginClient($username, $password, $conn);

            default:
                throw new Exception("Invalid role specified.");
        }
    } catch (Exception $e) {
        error_log("Login error: " . $e->getMessage());
        return false;
    }
}

/**
 * Login admin user
 */
function loginAdmin($username, $password, $conn)
{
    // Check admin table
    $stmt = $conn->prepare("SELECT admin_id, username, password, name FROM admin WHERE username = ?");
    if ($stmt) {
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $admin = $result->fetch_assoc();
            // Check password - support both hashed and plain text for demo
            if (password_verify($password, $admin['password']) || $admin['password'] === $password) {
                $_SESSION['user_id'] = $admin['admin_id'];
                $_SESSION['username'] = $admin['username'];
                $_SESSION['role'] = 'admin';
                $_SESSION['name'] = $admin['name'];
                $_SESSION['logged_in'] = true;
                $stmt->close();
                return true;
            }
        }
        $stmt->close();
    }

    // Also check users table for admin role
    $stmt = $conn->prepare("SELECT user_id, username, password_hash, name FROM users WHERE username = ? AND role = 'admin'");
    if ($stmt) {
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $admin = $result->fetch_assoc();
            // Check password - support both hashed and plain text for demo
            if (password_verify($password, $admin['password_hash']) || $admin['password_hash'] === $password) {
                $_SESSION['user_id'] = $admin['user_id'];
                $_SESSION['username'] = $admin['username'];
                $_SESSION['role'] = 'admin';
                $_SESSION['name'] = $admin['name'];
                $_SESSION['logged_in'] = true;
                $stmt->close();
                return true;
            }
        }
        $stmt->close();
    }

    return false;
}

/**
 * Login agent user
 */
function loginAgent($username, $password, $conn)
{
    // First check users table (for agents who signed up or were added via users table)
    $stmt = $conn->prepare("SELECT user_id, username, password_hash, email, name FROM users WHERE (username = ? OR email = ?) AND role = 'agent'");
    if ($stmt) {
        $stmt->bind_param("ss", $username, $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password_hash'])) {
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = 'agent';
                $_SESSION['name'] = $user['name'];
                $_SESSION['email'] = $user['email'] ?? $user['username'];
                $_SESSION['logged_in'] = true;
                $stmt->close();
                return true;
            }
        }
        $stmt->close();
    }

    // Check which columns exist in agent table
    $agentColumns = [];
    try {
        $colResult = $conn->query("SHOW COLUMNS FROM agent");
        if ($colResult) {
            while ($row = $colResult->fetch_assoc()) {
                $agentColumns[$row['Field']] = true;
            }
            $colResult->close();
        }
    } catch (Exception $e) {
        error_log("Could not check agent columns: " . $e->getMessage());
    }

    // Build SELECT query dynamically based on available columns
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

    // Try email column directly from agent table
    if (isset($agentColumns['email'])) {
        $sql = "SELECT " . implode(', ', $selectFields) . " FROM agent WHERE email = ?";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $agent = $result->fetch_assoc();
                // Check password - support both hashed and plain text for compatibility
                $passwordMatch = false;
                if (isset($agent['password']) && !empty($agent['password'])) {
                    $passwordMatch = password_verify($password, $agent['password']) || $agent['password'] === $password;
                }
                
                if ($passwordMatch) {
                    $_SESSION['user_id'] = $agent['agent_id'];
                    $_SESSION['username'] = $agent['email'] ?? $agent['license_no'];
                    $_SESSION['role'] = 'agent';
                    $_SESSION['name'] = $agent['name'];
                    $_SESSION['email'] = $agent['email'] ?? '';
                    if (isset($agent['contact'])) {
                        $_SESSION['contact'] = $agent['contact'];
                    }
                    $_SESSION['logged_in'] = true;
                    $stmt->close();
                    return true;
                }
            }
            $stmt->close();
        }
    }

    // Try license_no from agent table (L1001, L1002)
    $sql = "SELECT " . implode(', ', $selectFields) . " FROM agent WHERE license_no = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $agent = $result->fetch_assoc();
            // Check password - support both hashed and plain text for compatibility
            $passwordMatch = false;
            if (isset($agent['password']) && !empty($agent['password'])) {
                $passwordMatch = password_verify($password, $agent['password']) || $agent['password'] === $password;
            }
            
            if ($passwordMatch) {
                $_SESSION['user_id'] = $agent['agent_id'];
                $_SESSION['username'] = $agent['license_no'];
                $_SESSION['role'] = 'agent';
                $_SESSION['name'] = $agent['name'];
                if (isset($agent['email'])) {
                    $_SESSION['email'] = $agent['email'];
                }
                if (isset($agent['contact'])) {
                    $_SESSION['contact'] = $agent['contact'];
                }
                $_SESSION['logged_in'] = true;
                $stmt->close();
                return true;
            }
        }
        $stmt->close();
    }

    // Try email from contact field in agent table (if contact column exists)
    if (isset($agentColumns['contact'])) {
        $sql = "SELECT " . implode(', ', $selectFields) . " FROM agent WHERE contact LIKE ?";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $emailPattern = "%$username%";
            $stmt->bind_param("s", $emailPattern);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows > 0) {
                while ($agent = $result->fetch_assoc()) {
                    $contact = $agent['contact'] ?? '';
                    // Extract email from contact field (format: "email@domain.com, phone")
                    $email = extractEmailFromContact($contact);
                    
                    // Also check if username matches the email directly in contact
                    if ($email === $username || strpos($contact, $username) !== false) {
                        // Check password - support both hashed and plain text for compatibility
                        $passwordMatch = false;
                        if (isset($agent['password']) && !empty($agent['password'])) {
                            $passwordMatch = password_verify($password, $agent['password']) || $agent['password'] === $password;
                        }
                        
                        if ($passwordMatch) {
                            $_SESSION['user_id'] = $agent['agent_id'];
                            $_SESSION['username'] = $email ?: $agent['license_no'];
                            $_SESSION['role'] = 'agent';
                            $_SESSION['name'] = $agent['name'];
                            if (isset($agent['email'])) {
                                $_SESSION['email'] = $agent['email'];
                            }
                            $_SESSION['contact'] = $contact;
                            $_SESSION['logged_in'] = true;
                            $stmt->close();
                            return true;
                        }
                    }
                }
            }
            $stmt->close();
        }
    }

    return false;
}

/**
 * Login client user
 */
function loginClient($username, $password, $conn)
{
    // First check users table (for clients who signed up)
    $stmt = $conn->prepare("SELECT user_id, username, password_hash, email, name FROM users WHERE (username = ? OR email = ?) AND role = 'client'");
    if ($stmt) {
        $stmt->bind_param("ss", $username, $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password_hash'])) {
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = 'client';
                $_SESSION['name'] = $user['name'];
                $_SESSION['email'] = $user['email'] ?? $user['username'];
                $_SESSION['logged_in'] = true;
                $stmt->close();
                return true;
            }
        }
        $stmt->close();
    }

    // Try email from contact field in client table
    $stmt = $conn->prepare("SELECT client_id, name, contact, password FROM client WHERE contact LIKE ?");
    if ($stmt) {
        $email = "%$username%";
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $client = $result->fetch_assoc();
            $contact = $client['contact'];
            $email = extractEmailFromContact($contact);

            if ($email === $username) {
                if (!empty($client['password']) && password_verify($password, $client['password'])) {
                    $_SESSION['user_id'] = $client['client_id'];
                    $_SESSION['username'] = $email;
                    $_SESSION['role'] = 'client';
                    $_SESSION['name'] = $client['name'];
                    $_SESSION['contact'] = $client['contact'];
                    $_SESSION['logged_in'] = true;
                    $stmt->close();
                    return true;
                }
            }
        }
        $stmt->close();
    }

    return false;
}

/**
 * Extract email from contact field
 */
function extractEmailFromContact($contact)
{
    // Contact field format: "email@domain.com, 555-1001"
    $parts = explode(',', $contact);
    if (count($parts) > 0) {
        return trim($parts[0]);
    }
    return $contact;
}

/**
 * Resolve any agent identifier (numeric ID, license, username, etc.) to the
 * canonical `users.user_id` referenced by foreign keys.
 *
 * @throws Exception if the identifier cannot be mapped to an agent user.
 */
function resolveAgentUserId($agent_identifier)
{
    $conn = getDBConnection();

    if ($agent_identifier === null || $agent_identifier === '') {
        throw new Exception("Unable to determine your agent account. Please log in again.");
    }

    // Handle numeric identifiers first (already a user_id or agent.agent_id)
    if (is_numeric($agent_identifier)) {
        $numeric_id = (int)$agent_identifier;

        // Check if it's already a valid agent user_id
        if ($stmt = $conn->prepare("SELECT user_id FROM users WHERE user_id = ? AND role = 'agent' LIMIT 1")) {
            $stmt->bind_param("i", $numeric_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result && $result->num_rows === 1) {
                $stmt->close();
                return $numeric_id;
            }
            $stmt->close();
        }

        // Maybe it's referencing agent.agent_id – map via license number
        if ($stmt = $conn->prepare("SELECT u.user_id FROM agent a JOIN users u ON a.license_no = u.license_no WHERE a.agent_id = ? LIMIT 1")) {
            $stmt->bind_param("i", $numeric_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result && ($row = $result->fetch_assoc())) {
                $stmt->close();
                return (int)$row['user_id'];
            }
            $stmt->close();
        }
    }

    // Fall back to treating the identifier as a string (license, username, email)
    $identifier = trim((string)$agent_identifier);
    if ($identifier === '') {
        throw new Exception("Unable to determine your agent account. Please log in again.");
    }

    if ($stmt = $conn->prepare("SELECT user_id FROM users WHERE license_no = ? OR username = ? OR email = ? LIMIT 1")) {
        $stmt->bind_param("sss", $identifier, $identifier, $identifier);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && ($row = $result->fetch_assoc())) {
            $stmt->close();
            return (int)$row['user_id'];
        }
        $stmt->close();
    }

    if ($stmt = $conn->prepare("SELECT u.user_id FROM agent a JOIN users u ON a.license_no = u.license_no WHERE a.license_no = ? LIMIT 1")) {
        $stmt->bind_param("s", $identifier);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && ($row = $result->fetch_assoc())) {
            $stmt->close();
            return (int)$row['user_id'];
        }
        $stmt->close();
    }

    throw new Exception("Your agent profile is not linked to a platform user. Please contact an administrator.");
}

/**
 * Check if user is logged in
 */
function isLoggedIn()
{
    return isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
}

/**
 * Check if user is authenticated
 */
function checkAuth()
{
    if (!isLoggedIn()) {
        throw new Exception("Please log in to access this page.");
    }
}

/**
 * Check user permissions
 */
function hasPermission($requiredRole)
{
    if (!isset($_SESSION['role'])) {
        return false;
    }

    $userRole = $_SESSION['role'];

    // Admin has access to everything
    if ($userRole === 'admin') {
        return true;
    }

    // Check if user role matches required role
    return $userRole === $requiredRole;
}

/**
 * Get session data
 */
function getSessionData()
{
    return [
        'user_id' => $_SESSION['user_id'] ?? null,
        'username' => $_SESSION['username'] ?? null,
        'role' => $_SESSION['role'] ?? null,
        'name' => $_SESSION['name'] ?? null,
        'contact' => $_SESSION['contact'] ?? null
    ];
}

/**
 * Logout user
 */
function logoutUser()
{
    $_SESSION = array();

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();

    // Redirect to login page after logout
    header('Location: index.php');
    exit();
}

/**
 * Send JSON response
 */
function sendJsonResponse($data, $statusCode = 200)
{
    header('Content-Type: application/json');
    http_response_code($statusCode);
    echo json_encode($data);
    exit();
}

/**
 * Get current user information
 */
function getCurrentUserInfo()
{
    if (!isLoggedIn()) {
        return null;
    }

    return [
        'user_id' => $_SESSION['user_id'] ?? null,
        'username' => $_SESSION['username'] ?? null,
        'role' => $_SESSION['role'] ?? null,
        'name' => $_SESSION['name'] ?? null,
        'contact' => $_SESSION['contact'] ?? null
    ];
}

/**
 * Require authentication with optional role check
 */
function requireAuth($requiredRole = null)
{
    if (!isLoggedIn()) {
        throw new Exception("Authentication required. Please log in.");
    }

    if ($requiredRole && !hasPermission($requiredRole)) {
        throw new Exception("Permission denied. Required role: $requiredRole");
    }
}

/**
 * Handle exceptions
 */
function handleException(Exception $e)
{
    error_log("Exception: " . $e->getMessage());

    return [
        'success' => false,
        'error' => $e->getMessage()
    ];
}

/**
 * Add agent to database
 */
function addAgent($name, $license_no, $contact)
{
    $conn = getDBConnection();
    $stmt = $conn->prepare("INSERT INTO agent (name, license_no, contact) VALUES (?, ?, ?)");

    if (!$stmt) {
        throw new Exception("Database error: " . $conn->error);
    }

    $stmt->bind_param("sss", $name, $license_no, $contact);

    if (!$stmt->execute()) {
        throw new Exception("Failed to add agent: " . $stmt->error);
    }

    $agentId = $conn->insert_id;
    $stmt->close();

    return $agentId;
}

/**
 * Demo data functions for dashboards - REMOVED (using database functions instead)
 */

/**
 * Initialize dashboard data
 */
function initializeDashboardData($role)
{
    $data = [];

    switch ($role) {
        case 'admin':
            $properties = getAllProperties([], 1, 1000); // Get all properties
            $data['total_properties'] = $properties['total'];
            $data['active_properties'] = count(array_filter($properties['properties'], function ($prop) {
                return ($prop['status'] ?? '') === 'Active';
            }));
            $data['total_clients'] = count(getAllClients());
            $data['total_agents'] = count(getAllAgents());
            $offers = getAllOffers(['status' => 'Pending'], 1, 1000);
            $data['pending_offers'] = $offers['total'];
            $data['monthly_revenue'] = 125000.00;
            $data['recent_properties'] = array_slice($properties['properties'], 0, 5);
            break;

        case 'client':
            // Data will be set in client_dashboard.php
            break;

        case 'agent':
            // Add agent-specific data here
            break;
    }

    return $data;
}

// Add these functions to your existing functions.php file

/**
 * Get agent recent activities feed
 */
function getAgentRecentActivities($agent_id, $limit = 10)
{
    try {
        $agent_id = (int)$agent_id;
        $limit = (int)$limit;

        $activities = [];

        // Get recent property listings
        $sql = "SELECT 
                    'property_listed' as activity_type,
                    CONCAT('Listed new property: ', address) as description,
                    listing_date as activity_date,
                    prop_id as reference_id
                FROM property 
                WHERE agent_id = ? 
                ORDER BY listing_date DESC 
                LIMIT ?";

        $result = executeQuery($sql, [$agent_id, $limit]);
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $activities[] = $row;
            }
        }

        // Get recent viewings
        $sql = "SELECT 
                    'viewing_scheduled' as activity_type,
                    CONCAT('Scheduled viewing for: ', p.address) as description,
                    v.viewing_date as activity_date,
                    v.viewing_id as reference_id
                FROM property_viewings v
                JOIN property p ON v.prop_id = p.prop_id
                WHERE p.agent_id = ? 
                ORDER BY v.viewing_date DESC 
                LIMIT ?";

        $result = executeQuery($sql, [$agent_id, $limit]);
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $activities[] = $row;
            }
        }

        // Get recent offers
        $sql = "SELECT 
                    'offer_received' as activity_type,
                    CONCAT('New offer received for: ', p.address, ' - $', FORMAT(o.amount, 2)) as description,
                    o.date as activity_date,
                    o.offer_id as reference_id
                FROM offer o
                JOIN property p ON o.prop_id = p.prop_id
                WHERE p.agent_id = ? 
                ORDER BY o.date DESC 
                LIMIT ?";

        $result = executeQuery($sql, [$agent_id, $limit]);
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $activities[] = $row;
            }
        }

        // Sort all activities by date and limit
        usort($activities, function ($a, $b) {
            return strtotime($b['activity_date']) - strtotime($a['activity_date']);
        });

        return array_slice($activities, 0, $limit);
    } catch (Exception $e) {
        error_log("Agent activities error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get agent property offers with sorting and search
 */
//this function retrieves all properties added by a given client
function getAgentProperties($agent_id, $filters = [])
{
    try {
        $agent_id = (int)$agent_id;
        
        // Convert user_id to agent_id from agent table if needed
        // The property table uses agent.agent_id, not users.user_id
        $conn = getDBConnection();
        $actual_agent_id = null;
        
        // First, check if this is already an agent_id from agent table
        $stmt = $conn->prepare("SELECT agent_id FROM agent WHERE agent_id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $agent_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result && $result->num_rows > 0) {
                $actual_agent_id = $agent_id; // It's already an agent_id
            }
            $stmt->close();
        }
        
        // If not found, try to get agent_id from users table via license_no
        if (!$actual_agent_id) {
            $stmt = $conn->prepare("SELECT license_no FROM users WHERE user_id = ? AND role = 'agent' LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("i", $agent_id);
                $stmt->execute();
                $result = $stmt->get_result();
                if ($result && $result->num_rows > 0) {
                    $user_row = $result->fetch_assoc();
                    $license_no = $user_row['license_no'] ?? null;
                    $stmt->close();
                    
                    // Then get agent_id from agent table using license_no
                    if ($license_no) {
                        $stmt = $conn->prepare("SELECT agent_id FROM agent WHERE license_no = ? LIMIT 1");
                        if ($stmt) {
                            $stmt->bind_param("s", $license_no);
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
        }
        
        // If still no agent_id, use the original value (might work if they match)
        if (!$actual_agent_id) {
            $actual_agent_id = $agent_id;
        }

        $sql = "SELECT 
                    prop_id,
                    address,
                    type,
                    bedrooms,
                    price,
                    status,
                    listing_date,
                    bathrooms,
                    square_feet,
                    description,
                    image_url
                FROM property 
                WHERE agent_id = ?";

        $params = [$actual_agent_id];
        $conditions = [];

        // Apply filters
        if (!empty($filters['status'])) {
            $conditions[] = "status = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['type'])) {
            $conditions[] = "type = ?";
            $params[] = $filters['type'];
        }

        if (!empty($filters['search'])) {
            $conditions[] = "address LIKE ?";
            $params[] = "%" . $filters['search'] . "%";
        }

        // Add conditions to SQL
        if (!empty($conditions)) {
            $sql .= " AND " . implode(" AND ", $conditions);
        }

        // Apply sorting
        $sort_field = $filters['sort_by'] ?? 'listing_date';
        $sort_order = $filters['sort_order'] ?? 'DESC';

        $allowed_sort_fields = ['listing_date', 'price', 'bedrooms', 'address'];
        $allowed_sort_orders = ['ASC', 'DESC'];

        if (in_array($sort_field, $allowed_sort_fields) && in_array($sort_order, $allowed_sort_orders)) {
            $sql .= " ORDER BY $sort_field $sort_order";
        } else {
            $sql .= " ORDER BY listing_date DESC";
        }

        $result = executeQuery($sql, $params);

        $properties = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $properties[] = $row;
            }
        }

        return $properties;
    } catch (Exception $e) {
        error_log("Agent properties error: " . $e->getMessage());
        return [];
    }
}
function getAgentPropertyOffers($agent_id, $filters = [])
{
    try {
        $agent_id = (int)$agent_id;

        $base_sql = "SELECT 
                        o.offer_id,
                        o.prop_id,
                        p.address,
                        p.type as property_type,
                        p.price as asking_price,
                        o.amount as offer_amount,
                        o.status,
                        o.date as offer_date,
                        c.name as client_name,
                        c.email as client_email,
                        ROUND((o.amount / p.price * 100), 2) as offer_percentage
                    FROM offer o
                    JOIN property p ON o.prop_id = p.prop_id
                    JOIN client c ON o.client_id = c.client_id
                    WHERE p.agent_id = ?";

        $params = [$agent_id];
        $conditions = [];

        // Apply filters
        if (!empty($filters['status'])) {
            $conditions[] = "o.status = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['property_type'])) {
            $conditions[] = "p.type = ?";
            $params[] = $filters['property_type'];
        }

        if (!empty($filters['search'])) {
            $conditions[] = "(p.address LIKE ? OR c.name LIKE ?)";
            $search_term = "%" . $filters['search'] . "%";
            $params[] = $search_term;
            $params[] = $search_term;
        }

        if (!empty($filters['min_amount'])) {
            $conditions[] = "o.amount >= ?";
            $params[] = (float)$filters['min_amount'];
        }

        if (!empty($filters['max_amount'])) {
            $conditions[] = "o.amount <= ?";
            $params[] = (float)$filters['max_amount'];
        }

        // Add conditions to SQL
        if (!empty($conditions)) {
            $base_sql .= " AND " . implode(" AND ", $conditions);
        }

        // Apply sorting
        $sort_field = $filters['sort_by'] ?? 'date';
        $sort_order = $filters['sort_order'] ?? 'DESC';

        $allowed_sort_fields = ['date', 'amount', 'address', 'client_name', 'status'];
        $allowed_sort_orders = ['ASC', 'DESC'];

        if (in_array($sort_field, $allowed_sort_fields) && in_array($sort_order, $allowed_sort_orders)) {
            $base_sql .= " ORDER BY o.$sort_field $sort_order";
        } else {
            $base_sql .= " ORDER BY o.date DESC";
        }

        // Apply limit if specified
        if (!empty($filters['limit'])) {
            $base_sql .= " LIMIT ?";
            $params[] = (int)$filters['limit'];
        }

        $result = executeQuery($base_sql, $params);

        $offers = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $offers[] = $row;
            }
        }

        return $offers;
    } catch (Exception $e) {
        error_log("Agent offers error: " . $e->getMessage());
        return [];
    }
}

/**
 * Search agent properties with advanced filtering
 */
function searchAgentProperties($agent_id, $search_params = [])
{
    try {
        $agent_id = (int)$agent_id;

        $sql = "SELECT 
                    prop_id,
                    address,
                    type,
                    bedrooms,
                    bathrooms,
                    price,
                    status,
                    listing_date,
                    square_feet as square_footage,
                    description
                FROM property 
                WHERE agent_id = ?";

        $params = [$agent_id];
        $conditions = [];

        // Text search
        if (!empty($search_params['keyword'])) {
            $conditions[] = "(address LIKE ? OR description LIKE ?)";
            $keyword = "%" . $search_params['keyword'] . "%";
            $params[] = $keyword;
            $params[] = $keyword;
        }

        // Property type filter
        if (!empty($search_params['type'])) {
            $conditions[] = "type = ?";
            $params[] = $search_params['type'];
        }

        // Status filter
        if (!empty($search_params['status'])) {
            $conditions[] = "status = ?";
            $params[] = $search_params['status'];
        }

        // Price range
        if (!empty($search_params['min_price'])) {
            $conditions[] = "price >= ?";
            $params[] = (float)$search_params['min_price'];
        }

        if (!empty($search_params['max_price'])) {
            $conditions[] = "price <= ?";
            $params[] = (float)$search_params['max_price'];
        }

        // Bedrooms
        if (!empty($search_params['bedrooms'])) {
            $conditions[] = "bedrooms >= ?";
            $params[] = (int)$search_params['bedrooms'];
        }

        // Bathrooms
        if (!empty($search_params['bathrooms'])) {
            $conditions[] = "bathrooms >= ?";
            $params[] = (int)$search_params['bathrooms'];
        }

        // Add conditions to SQL
        if (!empty($conditions)) {
            $sql .= " AND " . implode(" AND ", $conditions);
        }

        // Sorting
        $sort_field = $search_params['sort_by'] ?? 'listing_date';
        $sort_order = $search_params['sort_order'] ?? 'DESC';

        $allowed_sort_fields = ['listing_date', 'price', 'bedrooms', 'address'];
        $allowed_sort_orders = ['ASC', 'DESC'];

        if (in_array($sort_field, $allowed_sort_fields) && in_array($sort_order, $allowed_sort_orders)) {
            $sql .= " ORDER BY $sort_field $sort_order";
        } else {
            $sql .= " ORDER BY listing_date DESC";
        }

        $result = executeQuery($sql, $params);

        $properties = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $properties[] = $row;
            }
        }

        return $properties;
    } catch (Exception $e) {
        error_log("Agent property search error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get comprehensive agent performance metrics
 */
function getAgentPerformanceMetrics($agent_id)
{
    try {
        $agent_id = (int)$agent_id;

        $metrics = [];

        // Total active properties
        $sql = "SELECT COUNT(*) as total_active 
                FROM property 
                WHERE agent_id = ? AND status = 'Active'";
        $result = executeQuery($sql, [$agent_id]);
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $metrics['total_active_properties'] = $row['total_active'];
        }

        // Total properties listed (all time)
        $sql = "SELECT COUNT(*) as total_listed 
                FROM property 
                WHERE agent_id = ?";
        $result = executeQuery($sql, [$agent_id]);
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $metrics['total_properties_listed'] = $row['total_listed'];
        }

        // Total closed deals - Note: transaction table doesn't have agent_id, need to join through offer and property
        $sql = "SELECT COUNT(*) as closed_deals 
                FROM transaction t
                JOIN offer o ON t.offer_id = o.offer_id
                JOIN property p ON o.prop_id = p.prop_id
                WHERE p.agent_id = ? AND t.status = 'Closed'";
        $result = executeQuery($sql, [$agent_id]);
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $metrics['closed_deals'] = $row['closed_deals'];
        }

        // Total commission - Note: transaction table doesn't have commission column, using final_price
        $sql = "SELECT COALESCE(SUM(t.final_price), 0) as total_commission 
                FROM transaction t
                JOIN offer o ON t.offer_id = o.offer_id
                JOIN property p ON o.prop_id = p.prop_id
                WHERE p.agent_id = ? AND t.status = 'Closed'";
        $result = executeQuery($sql, [$agent_id]);
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $metrics['total_commission'] = $row['total_commission'];
        }

        // Average days on market - Note: property table doesn't have sold_date, using status
        $sql = "SELECT AVG(DATEDIFF(NOW(), listing_date)) as avg_days_on_market 
                FROM property 
                WHERE agent_id = ? AND status IN ('Sold', 'Active')";
        $result = executeQuery($sql, [$agent_id]);
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $metrics['avg_days_on_market'] = round($row['avg_days_on_market'], 1);
        }

        // Success rate (closed vs listed)
        if ($metrics['total_properties_listed'] > 0) {
            $metrics['success_rate'] = round(($metrics['closed_deals'] / $metrics['total_properties_listed']) * 100, 1);
        } else {
            $metrics['success_rate'] = 0;
        }

        // Monthly performance (last 6 months)
        $sql = "SELECT 
                    DATE_FORMAT(t.date, '%Y-%m') as month,
                    COUNT(*) as deals_closed,
                    COALESCE(SUM(t.final_price), 0) as monthly_commission
                FROM transaction t
                JOIN offer o ON t.offer_id = o.offer_id
                JOIN property p ON o.prop_id = p.prop_id
                WHERE p.agent_id = ? 
                    AND t.status = 'Closed'
                    AND t.date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
                GROUP BY DATE_FORMAT(t.date, '%Y-%m')
                ORDER BY month DESC
                LIMIT 6";

        $result = executeQuery($sql, [$agent_id]);
        $monthly_performance = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $monthly_performance[] = $row;
            }
        }
        $metrics['monthly_performance'] = $monthly_performance;

        // Property type distribution
        $sql = "SELECT 
                    type,
                    COUNT(*) as count,
                    ROUND((COUNT(*) / (SELECT COUNT(*) FROM property WHERE agent_id = ?)) * 100, 1) as percentage
                FROM property 
                WHERE agent_id = ?
                GROUP BY type
                ORDER BY count DESC";

        $result = executeQuery($sql, [$agent_id, $agent_id]);
        $property_type_distribution = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $property_type_distribution[] = $row;
            }
        }
        $metrics['property_type_distribution'] = $property_type_distribution;

        return $metrics;
    } catch (Exception $e) {
        error_log("Agent performance metrics error: " . $e->getMessage());
        return [
            'total_active_properties' => 0,
            'total_properties_listed' => 0,
            'closed_deals' => 0,
            'total_commission' => 0,
            'avg_days_on_market' => 0,
            'success_rate' => 0,
            'monthly_performance' => [],
            'property_type_distribution' => []
        ];
    }
}

/**
 * Get agent dashboard overview (all-in-one function)
 */
function getAgentDashboardOverview($agent_id)
{
    $overview = [];

    // Recent activities
    $overview['recent_activities'] = getAgentRecentActivities($agent_id, 5);

            // Recent offers
            $overview['recent_offers'] = getAgentPropertyOffers($agent_id, [
                'limit' => 5,
                'sort_by' => 'date',
                'sort_order' => 'DESC'
            ]);

    // Active properties
    $overview['active_properties'] = searchAgentProperties($agent_id, [
        'status' => 'Active',
        'limit' => 5,
        'sort_by' => 'listing_date',
        'sort_order' => 'DESC'
    ]);

    // Performance metrics
    $overview['performance'] = getAgentPerformanceMetrics($agent_id);

    return $overview;
}
/**
 * Add a new property by an agent
 */
function addPropertyByAgent($property_data, $agent_id)
{
    try {
        $conn = getDBConnection();

        $agent_user_id = resolveAgentUserId($agent_id);
        
        // Get the actual agent_id from agent table (property.agent_id references agent.agent_id, not users.user_id)
        $actual_agent_id = null;
        
        // First, get license_no from users table
        $stmt = $conn->prepare("SELECT license_no FROM users WHERE user_id = ? AND role = 'agent' LIMIT 1");
        $stmt->bind_param("i", $agent_user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $user_row = $result->fetch_assoc();
            $license_no = $user_row['license_no'] ?? null;
            $stmt->close();
            
            // Then get agent_id from agent table using license_no
            if ($license_no) {
                $stmt = $conn->prepare("SELECT agent_id FROM agent WHERE license_no = ? LIMIT 1");
                $stmt->bind_param("s", $license_no);
                $stmt->execute();
                $agent_result = $stmt->get_result();
                if ($agent_result && $agent_result->num_rows > 0) {
                    $agent_row = $agent_result->fetch_assoc();
                    $actual_agent_id = $agent_row['agent_id'];
                }
                $stmt->close();
            }
        } else {
            $stmt->close();
        }
        
        // If we couldn't find agent_id, try direct lookup by user_id (in case agent_id matches user_id)
        if (!$actual_agent_id) {
            $stmt = $conn->prepare("SELECT agent_id FROM agent WHERE agent_id = ? LIMIT 1");
            $stmt->bind_param("i", $agent_user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result && $result->num_rows > 0) {
                $agent_row = $result->fetch_assoc();
                $actual_agent_id = $agent_row['agent_id'];
            }
            $stmt->close();
        }
        
        // If still no agent_id found, throw an error
        if (!$actual_agent_id) {
            throw new Exception("Could not find agent_id in agent table. Please ensure the agent is properly registered.");
        }

        // Handle image upload
        $image_path = '';
        if (!empty($property_data['image']) && $property_data['image']['error'] === UPLOAD_ERR_OK) {
            $image_path = uploadPropertyImage($property_data['image']);
        }

        // Check which columns exist in the property table
        $columns = [];
        $colResult = $conn->query("SHOW COLUMNS FROM property");
        if ($colResult) {
            while ($row = $colResult->fetch_assoc()) {
                $columns[strtolower($row['Field'])] = $row['Field'];
            }
            $colResult->close();
        }

        // Build INSERT query dynamically based on available columns
        $insertFields = ['address', 'type', 'price', 'status', 'agent_id'];
        $insertValues = [
            $property_data['address'],
            $property_data['type'],
            $property_data['price'],
            $property_data['status'] ?? 'Active',
            $actual_agent_id  // Use actual agent_id from agent table
        ];
        $insertPlaceholders = ['?', '?', '?', '?', '?'];
        $bindTypes = 'ssdss';

        // Add optional columns if they exist
        if (isset($columns['bedrooms'])) {
            $insertFields[] = 'bedrooms';
            $insertValues[] = $property_data['bedrooms'] ?? 0;
            $insertPlaceholders[] = '?';
            $bindTypes .= 'i';
        }

        if (isset($columns['bathrooms'])) {
            $insertFields[] = 'bathrooms';
            $insertValues[] = $property_data['bathrooms'] ?? 0;
            $insertPlaceholders[] = '?';
            $bindTypes .= 'i';
        }

        $square_feet = $property_data['square_feet'] ?? $property_data['square_footage'] ?? 0;
        if (isset($columns['square_feet']) && $square_feet > 0) {
            $insertFields[] = 'square_feet';
            $insertValues[] = $square_feet;
            $insertPlaceholders[] = '?';
            $bindTypes .= 'i';
        }

        if (isset($columns['description'])) {
            $description = $property_data['description'] ?? '';
            if (!empty($description)) {
                $insertFields[] = 'description';
                $insertValues[] = $description;
                $insertPlaceholders[] = '?';
                $bindTypes .= 's';
            }
        }

        if (isset($columns['listing_date'])) {
            $listing_date = $property_data['listing_date'] ?? date('Y-m-d');
            $insertFields[] = 'listing_date';
            $insertValues[] = $listing_date;
            $insertPlaceholders[] = '?';
            $bindTypes .= 's';
        }

        if (isset($columns['image_url']) && !empty($image_path)) {
            $insertFields[] = 'image_url';
            $insertValues[] = $image_path;
            $insertPlaceholders[] = '?';
            $bindTypes .= 's';
        }

        // Add other optional columns
        if (isset($columns['city']) && !empty($property_data['city'])) {
            $insertFields[] = 'city';
            $insertValues[] = $property_data['city'];
            $insertPlaceholders[] = '?';
            $bindTypes .= 's';
        }

        if (isset($columns['state']) && !empty($property_data['state'])) {
            $insertFields[] = 'state';
            $insertValues[] = $property_data['state'];
            $insertPlaceholders[] = '?';
            $bindTypes .= 's';
        }

        if (isset($columns['zip_code']) && !empty($property_data['zip_code'])) {
            $insertFields[] = 'zip_code';
            $insertValues[] = $property_data['zip_code'];
            $insertPlaceholders[] = '?';
            $bindTypes .= 's';
        }

        // Build and execute the INSERT query
        $sql = "INSERT INTO property (" . implode(', ', $insertFields) . ") VALUES (" . implode(', ', $insertPlaceholders) . ")";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Database prepare error: " . $conn->error);
        }

        // Bind parameters dynamically
        // Assign values to variables before passing by reference
        $bindParams = [$bindTypes];
        foreach ($insertValues as $key => $value) {
            $bindParams[] = &$insertValues[$key];
        }
        call_user_func_array([$stmt, 'bind_param'], $bindParams);

        if (!$stmt->execute()) {
            throw new Exception("Failed to add property: " . $stmt->error);
        }

        $property_id = $conn->insert_id;
        $stmt->close();

        return [
            'success' => true,
            'property_id' => $property_id
        ];
    } catch (Exception $e) {
        error_log("Add property error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Upload property image
 */
function uploadPropertyImage($image_file)
{
    $upload_dir = 'uploads/properties/';

    // Create directory if it doesn't exist
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    // Validate file type
    $allowed_types = ['jpg', 'jpeg', 'png', 'gif'];
    $file_extension = strtolower(pathinfo($image_file['name'], PATHINFO_EXTENSION));

    if (!in_array($file_extension, $allowed_types)) {
        throw new Exception("Only JPG, JPEG, PNG, and GIF files are allowed.");
    }

    // Validate file size (max 5MB)
    if ($image_file['size'] > 5 * 1024 * 1024) {
        throw new Exception("File size must be less than 5MB.");
    }

    // Generate unique filename
    $filename = uniqid() . '_' . time() . '.' . $file_extension;
    $file_path = $upload_dir . $filename;

    // Move uploaded file
    if (!move_uploaded_file($image_file['tmp_name'], $file_path)) {
        throw new Exception("Failed to upload image.");
    }

    return $file_path;
}

/**
 * Get property types for dropdown
 */
function getPropertyTypes()
{
    return [
        'House' => 'House',
        'Apartment' => 'Apartment',
        'Condo' => 'Condo',
        'Townhouse' => 'Townhouse',
        'Villa' => 'Villa',
        'Commercial' => 'Commercial',
        'Land' => 'Land'
    ];
}

/**
 * Get property statuses for dropdown
 */
function getPropertyStatuses()
{
    return [
        'Active' => 'Active',
        'Pending' => 'Pending',
        'Sold' => 'Sold',
        'Inactive' => 'Inactive'
    ];
}

/**
 * Delete property by agent or admin
 * @param int $property_id The property ID to delete
 * @param int|null $agent_id The agent ID (null or 0 for admin deletion)
 */
function deleteProperty($property_id, $agent_id = null)
{
    try {
        $property_id = (int)$property_id;
        $agent_id = $agent_id !== null ? (int)$agent_id : null;

        // First get image path to delete file - Note: property table doesn't have image_path, checking property_images
        $sql = "SELECT image_url FROM property_images WHERE prop_id = ?";
        $result = executeQuery($sql, [$property_id]);

        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                // Delete image file if exists
                if (!empty($row['image_url']) && file_exists($row['image_url'])) {
                    unlink($row['image_url']);
                }
            }
        }

        // Also check property table for image_url
        $sql = "SELECT image_url FROM property WHERE prop_id = ?";
        $result = executeQuery($sql, [$property_id]);
        if ($result && $result->num_rows > 0) {
            $property = $result->fetch_assoc();
            if (!empty($property['image_url']) && file_exists('uploads/' . $property['image_url'])) {
                unlink('uploads/' . $property['image_url']);
            }
        }

        // Delete property - if agent_id is null or 0, admin can delete any property
        if ($agent_id === null || $agent_id === 0) {
            // Admin deletion - no agent_id check
            $sql = "DELETE FROM property WHERE prop_id = ?";
            $result = executeQuery($sql, [$property_id]);
        } else {
            // Agent deletion - must belong to this agent
            $sql = "DELETE FROM property WHERE prop_id = ? AND agent_id = ?";
            $result = executeQuery($sql, [$property_id, $agent_id]);
        }

        if ($result === false) {
            throw new Exception("Failed to delete property or property not found.");
        }

        return ['success' => true];
    } catch (Exception $e) {
        error_log("Delete property error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}
// Define role constants
define('ROLE_ADMIN', 'admin');
define('ROLE_AGENT', 'agent');
define('ROLE_CLIENT', 'client');

// Custom Exception classes
class ValidationException extends Exception {}
class AuthException extends Exception {}
class PermissionException extends Exception {}
/**
 * Add a new client by an agent
 */
function addClientByAgent($name, $email, $phone, $agent_id)
{
    try {
        $conn = getDBConnection();

        // Generate a default password (you can modify this logic)
        $default_password = 'client123'; // You can generate random password
        $password_hash = password_hash($default_password, PASSWORD_DEFAULT);

        // Check if client_id has AUTO_INCREMENT
        $checkAutoIncrement = $conn->query("SHOW COLUMNS FROM clients WHERE Field = 'client_id' AND Extra LIKE '%auto_increment%'");
        $hasAutoIncrement = ($checkAutoIncrement && $checkAutoIncrement->num_rows > 0);
        if ($checkAutoIncrement) {
            $checkAutoIncrement->close();
        }

        // Insert client into database
        if ($hasAutoIncrement) {
            // client_id will auto-increment, don't include it in INSERT
            $sql = "INSERT INTO clients (name, email, phone, password, created_by_agent_id, created_at) 
                    VALUES (?, ?, ?, ?, ?, NOW())";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("Database prepare error: " . $conn->error);
            }
            $stmt->bind_param("ssssi", $name, $email, $phone, $password_hash, $agent_id);
        } else {
            // Get next client_id manually if AUTO_INCREMENT is not set
            $maxIdResult = $conn->query("SELECT COALESCE(MAX(client_id), 0) + 1 AS next_id FROM clients");
            if ($maxIdResult) {
                $maxRow = $maxIdResult->fetch_assoc();
                $next_client_id = $maxRow['next_id'];
                $maxIdResult->close();
            } else {
                $next_client_id = 1; // Fallback to 1 if query fails
            }
            
            // Insert with explicit client_id
            $sql = "INSERT INTO clients (client_id, name, email, phone, password, created_by_agent_id, created_at) 
                    VALUES (?, ?, ?, ?, ?, ?, NOW())";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("Database prepare error: " . $conn->error);
            }
            $stmt->bind_param("issssi", $next_client_id, $name, $email, $phone, $password_hash, $agent_id);
        }

        if (!$stmt->execute()) {
            throw new Exception("Failed to add client: " . $stmt->error);
        }

        $client_id = $conn->insert_id;
        if (!$hasAutoIncrement && isset($next_client_id)) {
            $client_id = $next_client_id;
        }
        $stmt->close();

        return [
            'success' => true,
            'client_id' => $client_id,
            'default_password' => $default_password
        ];
    } catch (Exception $e) {
        error_log("Add client error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Get all clients for a specific agent
 */
function getAllAgentClients($agent_id)
{
    try {
        $agent_id = (int)$agent_id;

        $sql = "SELECT client_id, name, email, phone, created_at 
                FROM clients 
                WHERE created_by_agent_id = ? 
                ORDER BY created_at DESC";

        $result = executeQuery($sql, [$agent_id]);

        $clients = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $clients[] = $row;
            }
        }

        return $clients;
    } catch (Exception $e) {
        error_log("Get agent clients error: " . $e->getMessage());
        return [];
    }
}

/**
 * Update client information
 */
function updateClient($client_id, $name, $email, $phone, $agent_id)
{
    try {
        $client_id = (int)$client_id;
        $agent_id = (int)$agent_id;

        // Verify that the client belongs to this agent
        $sql = "UPDATE clients 
                SET name = ?, email = ?, phone = ?, updated_at = NOW() 
                WHERE client_id = ? AND created_by_agent_id = ?";

        $result = executeQuery($sql, [$name, $email, $phone, $client_id, $agent_id]);

        if ($result === false) {
            throw new Exception("Failed to update client or client not found.");
        }

        return ['success' => true];
    } catch (Exception $e) {
        error_log("Update client error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Delete client (only if they belong to the agent)
 */
function deleteClient($client_id, $agent_id)
{
    try {
        $client_id = (int)$client_id;
        $agent_id = (int)$agent_id;

        // First check if client has any associated data that would prevent deletion
        $check_sql = "SELECT COUNT(*) as offer_count FROM offer WHERE client_id = ?";
        $result = executeQuery($check_sql, [$client_id]);

        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            if ($row['offer_count'] > 0) {
                throw new Exception("Cannot delete client with existing offers.");
            }
        }

        // Delete client (only if they belong to this agent)
        $sql = "DELETE FROM clients 
                WHERE client_id = ? AND created_by_agent_id = ?";

        $result = executeQuery($sql, [$client_id, $agent_id]);

        if ($result === false) {
            throw new Exception("Failed to delete client or client not found.");
        }

        return ['success' => true];
    } catch (Exception $e) {
        error_log("Delete client error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Get agent's viewings/appointments
 */
function getAgentViewings($agent_id)
{
    try {
        $agent_id = (int)$agent_id;
        $viewings = [];

        // Try property_viewings table first (uses user_id, user_name, etc.)
        try {
            $sql = "SELECT pv.*, p.address, p.type, p.price, 
                           pv.user_name as client_name, 
                           CONCAT(pv.user_email, IF(pv.user_phone IS NOT NULL, CONCAT(', ', pv.user_phone), '')) as client_contact,
                           CONCAT(pv.viewing_date, ' ', pv.viewing_time) as datetime
                    FROM property_viewings pv
                    JOIN property p ON pv.prop_id = p.prop_id
                    WHERE pv.agent_id = ? OR p.agent_id = ?
                    ORDER BY pv.viewing_date DESC, pv.viewing_time DESC";
            
            $result = executeQuery($sql, [$agent_id, $agent_id]);
            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $viewings[] = $row;
                }
                return $viewings;
            }
        } catch (Exception $e) {
            // Table might not exist, try viewing table
        }

        // Fallback to viewing table (uses client_id, datetime)
        try {
            $sql = "SELECT v.*, p.address, p.type, p.price, c.name as client_name, c.contact as client_contact
                    FROM viewing v
                    JOIN property p ON v.prop_id = p.prop_id
                    JOIN client c ON v.client_id = c.client_id
                    WHERE v.agent_id = ? OR p.agent_id = ?
                    ORDER BY v.datetime DESC";
            
            $result = executeQuery($sql, [$agent_id, $agent_id]);
            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $viewings[] = $row;
                }
            }
        } catch (Exception $e) {
            error_log("Get agent viewings error: " . $e->getMessage());
        }

        return $viewings;
    } catch (Exception $e) {
        error_log("Get agent viewings error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get agent's offers
 */
function getAgentOffers($agent_id)
{
    try {
        $agent_id = (int)$agent_id;

        $sql = "SELECT o.*, p.address, p.type, p.price as asking_price, c.name as client_name, c.contact as client_contact
                FROM offer o
                JOIN property p ON o.prop_id = p.prop_id
                JOIN client c ON o.client_id = c.client_id
                WHERE p.agent_id = ?
                ORDER BY o.date DESC";

        $result = executeQuery($sql, [$agent_id]);

        $offers = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $offers[] = $row;
            }
        }

        return $offers;
    } catch (Exception $e) {
        error_log("Get agent offers error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get agent's transactions
 */
function getAgentTransactions($agent_id)
{
    try {
        $agent_id = (int)$agent_id;

        $sql = "SELECT t.*, o.amount as offer_amount, p.address, p.type, c.name as client_name
                FROM transaction t
                JOIN offer o ON t.offer_id = o.offer_id
                JOIN property p ON o.prop_id = p.prop_id
                JOIN client c ON o.client_id = c.client_id
                WHERE p.agent_id = ?
                ORDER BY t.date DESC";

        $result = executeQuery($sql, [$agent_id]);

        $transactions = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $transactions[] = $row;
            }
        }

        return $transactions;
    } catch (Exception $e) {
        error_log("Get agent transactions error: " . $e->getMessage());
        return [];
    }
}

/**
 * Calculate agent commission and performance
 */
function calculateAgentCommission($agent_id)
{
    try {
        $agent_id = (int)$agent_id;

        $sql = "SELECT COUNT(DISTINCT t.txn_id) as closed_deals,
                       COALESCE(SUM(t.final_price * 0.03), 0) as total_commission
                FROM transaction t
                JOIN offer o ON t.offer_id = o.offer_id
                JOIN property p ON o.prop_id = p.prop_id
                WHERE p.agent_id = ? AND t.status = 'Closed'";

        $result = executeQuery($sql, [$agent_id]);

        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            return [
                'closed_deals' => (int)$row['closed_deals'],
                'total_commission' => (float)$row['total_commission']
            ];
        }

        return ['closed_deals' => 0, 'total_commission' => 0];
    } catch (Exception $e) {
        error_log("Calculate agent commission error: " . $e->getMessage());
        return ['closed_deals' => 0, 'total_commission' => 0];
    }
}

/**
 * Get agent profile information
 */
function getAgentProfile($agent_id)
{
    try {
        $agent_id = (int)$agent_id;

        $sql = "SELECT a.*, 
                       COUNT(DISTINCT p.prop_id) as total_properties,
                       COUNT(DISTINCT c.client_id) as total_clients
                FROM agent a
                LEFT JOIN property p ON a.agent_id = p.agent_id
                LEFT JOIN client c ON a.agent_id = c.created_by_agent_id
                WHERE a.agent_id = ?
                GROUP BY a.agent_id";

        $result = executeQuery($sql, [$agent_id]);

        if ($result && $result->num_rows > 0) {
            return $result->fetch_assoc();
        }

        return [];
    } catch (Exception $e) {
        error_log("Get agent profile error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get all agents
 */
function getAllAgents()
{
    try {
        $sql = "SELECT agent_id, name, email, phone, license_no, contact, created_date 
                FROM agent 
                ORDER BY name ASC";
        $result = executeQuery($sql);
        
        $agents = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $agents[] = $row;
            }
        }
        return $agents;
    } catch (Exception $e) {
        error_log("Get all agents error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get all clients
 */
function getAllClients()
{
    try {
        $sql = "SELECT client_id, name, email, phone, created_at 
                FROM clients 
                ORDER BY name ASC";
        $result = executeQuery($sql);
        
        $clients = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $clients[] = $row;
            }
        }
        return $clients;
    } catch (Exception $e) {
        error_log("Get all clients error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get active listings
 */
function getActiveListings()
{
    try {
        $sql = "SELECT p.prop_id, p.address, p.type, p.bedrooms, p.price, p.listing_date, 
                       a.name AS agent_name, a.contact AS agent_contact
                FROM property p
                LEFT JOIN agent a ON p.agent_id = a.agent_id
                WHERE p.status = 'Active'
                ORDER BY p.listing_date DESC";
        $result = executeQuery($sql);
        
        $listings = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $listings[] = $row;
            }
        }
        return $listings;
    } catch (Exception $e) {
        error_log("Get active listings error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get property by ID
 */
function getPropertyById($property_id)
{
    try {
        $property_id = (int)$property_id;
        
        // Try property table (primary)
        $sql = "SELECT p.*, a.name AS agent_name 
                FROM property p
                LEFT JOIN agent a ON p.agent_id = a.agent_id
                WHERE p.prop_id = ?";
        $result = executeQuery($sql, [$property_id]);
        
        if ($result && $result->num_rows > 0) {
            return $result->fetch_assoc();
        }
        
        throw new Exception("Property not found");
    } catch (Exception $e) {
        error_log("Get property by ID error: " . $e->getMessage());
        throw $e;
    }
}

/**
 * Add property (simplified version)
 */
function addProperty($property_data)
{
    try {
        $conn = getDBConnection();
        
        $sql = "INSERT INTO property (address, type, bedrooms, price, status, agent_id, listing_date) 
                VALUES (?, ?, ?, ?, 'Active', ?, CURDATE())";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Database prepare error: " . $conn->error);
        }
        
        $stmt->bind_param(
            "ssidi",
            $property_data['address'],
            $property_data['type'],
            $property_data['bedrooms'],
            $property_data['price'],
            $property_data['agent_id']
        );
        
        if (!$stmt->execute()) {
            throw new Exception("Failed to add property: " . $stmt->error);
        }
        
        $property_id = $conn->insert_id;
        $stmt->close();
        
        return $property_id;
    } catch (Exception $e) {
        error_log("Add property error: " . $e->getMessage());
        throw $e;
    }
}

/**
 * Update property
 */
function updateProperty($property_id, $property_data)
{
    try {
        $property_id = (int)$property_id;
        $conn = getDBConnection();
        
        $sql = "UPDATE property 
                SET address = ?, type = ?, bedrooms = ?, price = ?, status = ?
                WHERE prop_id = ?";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Database prepare error: " . $conn->error);
        }
        
        $stmt->bind_param(
            "ssidss",
            $property_data['address'],
            $property_data['type'],
            $property_data['bedrooms'],
            $property_data['price'],
            $property_data['status'],
            $property_id
        );
        
        if (!$stmt->execute()) {
            throw new Exception("Failed to update property: " . $stmt->error);
        }
        
        $stmt->close();
        return true;
    } catch (Exception $e) {
        error_log("Update property error: " . $e->getMessage());
        throw $e;
    }
}

/**
 * Schedule viewing
 */
function scheduleViewing($prop_id, $client_id, $agent_id, $datetime)
{
    try {
        $conn = getDBConnection();
        
        $sql = "INSERT INTO property_viewings (prop_id, user_id, user_name, user_email, agent_id, viewing_date, viewing_time, status) 
                VALUES (?, ?, ?, ?, ?, DATE(?), TIME(?), 'Scheduled')";
        
        // Get client info
        $client_sql = "SELECT name, email FROM clients WHERE client_id = ?";
        $client_result = executeQuery($client_sql, [$client_id]);
        $client = $client_result->fetch_assoc();
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Database prepare error: " . $conn->error);
        }
        
        $stmt->bind_param(
            "iisssss",
            $prop_id,
            $client_id,
            $client['name'],
            $client['email'],
            $agent_id,
            $datetime,
            $datetime
        );
        
        if (!$stmt->execute()) {
            throw new Exception("Failed to schedule viewing: " . $stmt->error);
        }
        
        $viewing_id = $conn->insert_id;
        $stmt->close();
        
        return $viewing_id;
    } catch (Exception $e) {
        error_log("Schedule viewing error: " . $e->getMessage());
        throw $e;
    }
}

/**
 * Submit offer
 */
function submitOffer($prop_id, $client_id, $amount)
{
    try {
        $conn = getDBConnection();
        
        $sql = "INSERT INTO offer (prop_id, client_id, amount, date, status) 
                VALUES (?, ?, ?, CURDATE(), 'Pending')";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Database prepare error: " . $conn->error);
        }
        
        $stmt->bind_param("iid", $prop_id, $client_id, $amount);
        
        if (!$stmt->execute()) {
            throw new Exception("Failed to submit offer: " . $stmt->error);
        }
        
        $offer_id = $conn->insert_id;
        $stmt->close();
        
        return $offer_id;
    } catch (Exception $e) {
        error_log("Submit offer error: " . $e->getMessage());
        throw $e;
    }
}

/**
 * Update offer status
 */
function updateOfferStatus($offer_id, $status)
{
    try {
        $offer_id = (int)$offer_id;
        $conn = getDBConnection();
        
        $sql = "UPDATE offer SET status = ? WHERE offer_id = ?";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Database prepare error: " . $conn->error);
        }
        
        $stmt->bind_param("si", $status, $offer_id);
        
        if (!$stmt->execute()) {
            throw new Exception("Failed to update offer status: " . $stmt->error);
        }
        
        $stmt->close();
        return true;
    } catch (Exception $e) {
        error_log("Update offer status error: " . $e->getMessage());
        throw $e;
    }
}

/**
 * Accept offer and create transaction
 */
function acceptOfferAndCreateTransaction($offer_id, $final_price)
{
    try {
        $conn = getDBConnection();
        
        // Get offer details
        $offer_sql = "SELECT prop_id FROM offer WHERE offer_id = ?";
        $offer_result = executeQuery($offer_sql, [$offer_id]);
        if (!$offer_result || $offer_result->num_rows === 0) {
            throw new Exception("Offer not found");
        }
        $offer = $offer_result->fetch_assoc();
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Update offer status
            $update_offer = "UPDATE offer SET status = 'Accepted' WHERE offer_id = ?";
            $stmt = $conn->prepare($update_offer);
            $stmt->bind_param("i", $offer_id);
            $stmt->execute();
            $stmt->close();
            
            // Create transaction
            $insert_txn = "INSERT INTO transaction (offer_id, final_price, date, status) 
                          VALUES (?, ?, CURDATE(), 'In Escrow')";
            $stmt = $conn->prepare($insert_txn);
            $stmt->bind_param("id", $offer_id, $final_price);
            $stmt->execute();
            $stmt->close();
            
            // Update property status
            $update_prop = "UPDATE property SET status = 'Pending' WHERE prop_id = ?";
            $stmt = $conn->prepare($update_prop);
            $stmt->bind_param("i", $offer['prop_id']);
            $stmt->execute();
            $stmt->close();
            
            $conn->commit();
            return "Offer accepted and transaction created successfully";
        } catch (Exception $e) {
            $conn->rollback();
            throw $e;
        }
    } catch (Exception $e) {
        error_log("Accept offer error: " . $e->getMessage());
        throw $e;
    }
}

/**
 * Get all properties with pagination and filters
 */
function getAllProperties($filters = [], $page = 1, $perPage = 10)
{
    try {
        $page = max(1, (int)$page);
        $perPage = max(1, min(100, (int)$perPage));
        $offset = ($page - 1) * $perPage;
        
        $sql = "SELECT p.*, a.name AS agent_name 
                FROM property p
                LEFT JOIN agent a ON p.agent_id = a.agent_id
                WHERE 1=1";
        $params = [];
        
        if (!empty($filters['type'])) {
            $sql .= " AND p.type = ?";
            $params[] = $filters['type'];
        }
        
        if (!empty($filters['min_bedrooms'])) {
            $sql .= " AND p.bedrooms >= ?";
            $params[] = (int)$filters['min_bedrooms'];
        }
        
        if (!empty($filters['max_price'])) {
            $sql .= " AND p.price <= ?";
            $params[] = (float)$filters['max_price'];
        }
        
        if (!empty($filters['status'])) {
            $sql .= " AND p.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['address'])) {
            $sql .= " AND p.address LIKE ?";
            $params[] = "%" . $filters['address'] . "%";
        }
        
        // Get total count
        $count_sql = "SELECT COUNT(*) as total FROM (" . $sql . ") as count_query";
        $count_result = executeQuery($count_sql, $params);
        $total = $count_result->fetch_assoc()['total'];
        
        // Get paginated results
        $sql .= " ORDER BY p.listing_date DESC LIMIT ? OFFSET ?";
        $params[] = $perPage;
        $params[] = $offset;
        
        $result = executeQuery($sql, $params);
        
        $properties = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $properties[] = $row;
            }
        }
        
        return [
            'properties' => $properties,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => ceil($total / $perPage)
        ];
    } catch (Exception $e) {
        error_log("Get all properties error: " . $e->getMessage());
        return [
            'properties' => [],
            'total' => 0,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => 0
        ];
    }
}

/**
 * Get all viewings with pagination and filters
 */
function getAllViewings($filters = [], $page = 1, $perPage = 10)
{
    try {
        $page = max(1, (int)$page);
        $perPage = max(1, min(100, (int)$perPage));
        $offset = ($page - 1) * $perPage;
        
        // Try property_viewings table first (uses user_id)
        $sql = "SELECT v.*, p.address AS property_address, p.address,
                       CONCAT(v.viewing_date, ' ', v.viewing_time) AS datetime,
                       a.name AS agent_name
                FROM property_viewings v
                LEFT JOIN property p ON v.prop_id = p.prop_id
                LEFT JOIN agent a ON v.agent_id = a.agent_id
                WHERE 1=1";
        $params = [];
        
        if (!empty($filters['agent_id'])) {
            $sql .= " AND v.agent_id = ?";
            $params[] = (int)$filters['agent_id'];
        }
        
        if (!empty($filters['client_id'])) {
            $sql .= " AND v.user_id = ?";
            $params[] = (int)$filters['client_id'];
        }
        
        if (!empty($filters['prop_id'])) {
            $sql .= " AND v.prop_id = ?";
            $params[] = (int)$filters['prop_id'];
        }
        
        // Get total count
        $count_sql = "SELECT COUNT(*) as total FROM (" . $sql . ") as count_query";
        $count_result = executeQuery($count_sql, $params);
        $total = $count_result->fetch_assoc()['total'];
        
        // Get paginated results
        $sql .= " ORDER BY v.viewing_date DESC, v.viewing_time DESC LIMIT ? OFFSET ?";
        $params[] = $perPage;
        $params[] = $offset;
        
        $result = executeQuery($sql, $params);
        
        $viewings = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $viewings[] = $row;
            }
        }
        
        return [
            'viewings' => $viewings,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => ceil($total / $perPage)
        ];
    } catch (Exception $e) {
        error_log("Get all viewings error: " . $e->getMessage());
        return [
            'viewings' => [],
            'total' => 0,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => 0
        ];
    }
}

/**
 * Get all offers with pagination and filters
 */
function getAllOffers($filters = [], $page = 1, $perPage = 10)
{
    try {
        $page = max(1, (int)$page);
        $perPage = max(1, min(100, (int)$perPage));
        $offset = ($page - 1) * $perPage;
        
        $sql = "SELECT o.*, p.address AS property_address, c.name AS client_name 
                FROM offer o
                LEFT JOIN property p ON o.prop_id = p.prop_id
                LEFT JOIN client c ON o.client_id = c.client_id
                WHERE 1=1";
        $params = [];
        
        if (!empty($filters['status'])) {
            $sql .= " AND o.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['prop_id'])) {
            $sql .= " AND o.prop_id = ?";
            $params[] = (int)$filters['prop_id'];
        }
        
        if (!empty($filters['client_id'])) {
            $sql .= " AND o.client_id = ?";
            $params[] = (int)$filters['client_id'];
        }
        
        // Get total count
        $count_sql = "SELECT COUNT(*) as total FROM (" . $sql . ") as count_query";
        $count_result = executeQuery($count_sql, $params);
        $total = $count_result->fetch_assoc()['total'];
        
        // Get paginated results
        $sql .= " ORDER BY o.date DESC LIMIT ? OFFSET ?";
        $params[] = $perPage;
        $params[] = $offset;
        
        $result = executeQuery($sql, $params);
        
        $offers = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $offers[] = $row;
            }
        }
        
        return [
            'offers' => $offers,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => ceil($total / $perPage)
        ];
    } catch (Exception $e) {
        error_log("Get all offers error: " . $e->getMessage());
        return [
            'offers' => [],
            'total' => 0,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => 0
        ];
    }
}

/**
 * Get all transactions with pagination and filters
 */
function getAllTransactions($filters = [], $page = 1, $perPage = 10)
{
    try {
        $page = max(1, (int)$page);
        $perPage = max(1, min(100, (int)$perPage));
        $offset = ($page - 1) * $perPage;
        
        $sql = "SELECT t.*, o.amount AS offer_amount, p.address AS property_address 
                FROM transaction t
                LEFT JOIN offer o ON t.offer_id = o.offer_id
                LEFT JOIN property p ON o.prop_id = p.prop_id
                WHERE 1=1";
        $params = [];
        
        if (!empty($filters['status'])) {
            $sql .= " AND t.status = ?";
            $params[] = $filters['status'];
        }
        
        // Get total count
        $count_sql = "SELECT COUNT(*) as total FROM (" . $sql . ") as count_query";
        $count_result = executeQuery($count_sql, $params);
        $total = $count_result->fetch_assoc()['total'];
        
        // Get paginated results
        $sql .= " ORDER BY t.date DESC LIMIT ? OFFSET ?";
        $params[] = $perPage;
        $params[] = $offset;
        
        $result = executeQuery($sql, $params);
        
        $transactions = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $transactions[] = $row;
            }
        }
        
        return [
            'transactions' => $transactions,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => ceil($total / $perPage)
        ];
    } catch (Exception $e) {
        error_log("Get all transactions error: " . $e->getMessage());
        return [
            'transactions' => [],
            'total' => 0,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => 0
        ];
    }
}

/**
 * Get dashboard data
 */
function getDashboardData($role, $user_id)
{
    $data = [];
    
    switch ($role) {
        case 'admin':
            $data['total_properties'] = count(getAllProperties()['properties']);
            $data['total_agents'] = count(getAllAgents());
            $data['total_clients'] = count(getAllClients());
            $data['pending_offers'] = count(getAllOffers(['status' => 'Pending'])['offers']);
            break;
            
        case 'agent':
            $data['my_properties'] = getAgentProperties($user_id);
            $data['my_offers'] = getAgentPropertyOffers($user_id);
            break;
            
        case 'client':
            $data['my_offers'] = getAllOffers(['client_id' => $user_id])['offers'];
            $data['my_viewings'] = getAllViewings(['client_id' => $user_id])['viewings'];
            break;
    }
    
    return $data;
}

/**
 * Get average time on market
 */
function getAverageTimeOnMarket()
{
    try {
        $sql = "SELECT AVG(DATEDIFF(NOW(), listing_date)) as avg_days 
                FROM property 
                WHERE status = 'Active'";
        $result = executeQuery($sql);
        
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            return ['avg_days' => round($row['avg_days'], 2)];
        }
        
        return ['avg_days' => 0];
    } catch (Exception $e) {
        error_log("Get average time on market error: " . $e->getMessage());
        return ['avg_days' => 0];
    }
}

/**
 * Get offers per property
 */
function getOffersPerProperty()
{
    try {
        $sql = "SELECT p.address, COUNT(o.offer_id) as offer_count 
                FROM property p
                LEFT JOIN offer o ON p.prop_id = o.prop_id
                GROUP BY p.prop_id, p.address
                ORDER BY offer_count DESC";
        $result = executeQuery($sql);
        
        $data = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $data[] = $row;
            }
        }
        
        return $data;
    } catch (Exception $e) {
        error_log("Get offers per property error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get agent sales performance
 */
function getAgentSalesPerformance()
{
    try {
        $sql = "SELECT a.name, COUNT(p.prop_id) as properties_listed, 
                       COUNT(CASE WHEN p.status = 'Sold' THEN 1 END) as properties_sold
                FROM agent a
                LEFT JOIN property p ON a.agent_id = p.agent_id
                GROUP BY a.agent_id, a.name
                ORDER BY properties_sold DESC";
        $result = executeQuery($sql);
        
        $data = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $data[] = $row;
            }
        }
        
        return $data;
    } catch (Exception $e) {
        error_log("Get agent sales performance error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get offer statuses
 */
function getOfferStatuses()
{
    return [
        'Pending' => 'Pending',
        'Accepted' => 'Accepted',
        'Rejected' => 'Rejected',
        'Withdrawn' => 'Withdrawn'
    ];
}

/**
 * Add client (simplified)
 */
function addClient($name, $contact)
{
    try {
        $conn = getDBConnection();
        
        // Extract email from contact if possible
        $email = extractEmailFromContact($contact);
        $phone = '';
        if (strpos($contact, ',') !== false) {
            $parts = explode(',', $contact);
            $phone = trim($parts[1] ?? '');
        }
        
        $sql = "INSERT INTO client (name, contact, password) 
                VALUES (?, ?, ?)";
        
        $defaultPassword = password_hash('client123', PASSWORD_DEFAULT);
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Database prepare error: " . $conn->error);
        }
        
        $stmt->bind_param("sss", $name, $contact, $defaultPassword);
        
        if (!$stmt->execute()) {
            throw new Exception("Failed to add client: " . $stmt->error);
        }
        
        $client_id = $conn->insert_id;
        $stmt->close();
        
        return $client_id;
    } catch (Exception $e) {
        error_log("Add client error: " . $e->getMessage());
        throw $e;
    }
}
