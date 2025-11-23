<?php
/**
 * sync_agents_to_users.php
 * 
 * This script syncs all existing agents from the agent table to the users table
 * so they can login to the system.
 * 
 * Run this script once to migrate existing agents to user accounts.
 */

require_once 'config.php';
require_once 'functions.php';

// Check if running from command line or web
$is_cli = php_sapi_name() === 'cli';

if (!$is_cli) {
    // Check authentication for web access
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || $_SESSION['role'] !== 'admin') {
        die("Access denied. Admin privileges required.");
    }
}

echo "=== Syncing Agents to Users Table ===\n\n";

// Verify database configuration
echo "Checking database configuration...\n";
if (!defined('DB_HOST')) {
    die("❌ Error: DB_HOST is not defined in config.php\n");
}
if (!defined('DB_NAME')) {
    die("❌ Error: DB_NAME is not defined in config.php\n");
}
if (!defined('DB_USER')) {
    die("❌ Error: DB_USER is not defined in config.php\n");
}
if (!defined('DB_PASS')) {
    die("❌ Error: DB_PASS is not defined in config.php\n");
}

echo "DB_HOST: " . DB_HOST . "\n";
echo "DB_NAME: " . DB_NAME . "\n";
echo "DB_USER: " . DB_USER . "\n";
echo "DB_PASS: " . (DB_PASS === '' ? '(empty)' : '(set)') . "\n\n";

try {
    /** @var mysqli $conn */
    $conn = getDBConnection();
    if (!$conn) {
        throw new Exception("Database connection failed - getDBConnection() returned null");
    }
    
    // Test the connection
    if ($conn->connect_error) {
        throw new Exception("Database connection error: " . $conn->connect_error);
    }
    
    echo "✓ Database connection successful!\n\n";
    
    // Get all agents
    $result = $conn->query("SELECT * FROM agent");
    if (!$result) {
        throw new Exception("Failed to fetch agents: " . $conn->error);
    }
    
    $agents = [];
    while ($row = $result->fetch_assoc()) {
        $agents[] = $row;
    }
    $result->close();
    
    echo "Found " . count($agents) . " agents to sync.\n\n";
    
    $synced = 0;
    $updated = 0;
    $skipped = 0;
    $errors = 0;
    
    foreach ($agents as $agent) {
        $agent_id = $agent['agent_id'];
        $license_no = $agent['license_no'] ?? '';
        $name = $agent['name'] ?? '';
        $email = $agent['email'] ?? '';
        $contact = $agent['contact'] ?? '';
        $password = $agent['password'] ?? '';
        
        // Skip if no license number
        if (empty($license_no)) {
            echo "⚠️  Skipping agent ID $agent_id: No license number\n";
            $skipped++;
            continue;
        }
        
        // Determine username - prefer email, fallback to license_no
        $username = !empty($email) ? $email : $license_no;
        
        // Check if user already exists
        $checkStmt = $conn->prepare("SELECT user_id FROM users WHERE license_no = ? OR (email = ? AND email IS NOT NULL AND email != '') OR username = ? LIMIT 1");
        $checkStmt->bind_param("sss", $license_no, $email, $username);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        $existingUser = $checkResult->fetch_assoc();
        $checkStmt->close();
        
        // Prepare password - use existing if available, otherwise create default
        if (empty($password)) {
            $password_hash = password_hash('agent123', PASSWORD_DEFAULT);
            $password_note = " (default: agent123)";
        } else {
            // Check if password is already hashed (starts with $2y$ or $2a$)
            if (strpos($password, '$2y$') === 0 || strpos($password, '$2a$') === 0) {
                $password_hash = $password;
                $password_note = " (existing hash)";
            } else {
                // Plain text password, hash it
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $password_note = " (hashed from plain text)";
            }
        }
        
        if ($existingUser) {
            // Update existing user
            $updateStmt = $conn->prepare("
                UPDATE users 
                SET username = ?, password_hash = ?, email = ?, name = ?, contact = ?, license_no = ?, role = 'agent'
                WHERE user_id = ?
            ");
            $user_id_val = $existingUser['user_id'];
            $email_val = $email ?: null;
            $contact_val = $contact ?: null;
            $updateStmt->bind_param("ssssssi", 
                $username,
                $password_hash,
                $email_val,
                $name,
                $contact_val,
                $license_no,
                $user_id_val
            );
            
            if ($updateStmt->execute()) {
                echo "✓ Updated user for agent: $name (License: $license_no)$password_note\n";
                $updated++;
            } else {
                echo "✗ Error updating user for agent ID $agent_id: " . $updateStmt->error . "\n";
                $errors++;
            }
            $updateStmt->close();
        } else {
            // Create new user
            // Check if user_id has AUTO_INCREMENT
            $checkAutoIncrement = $conn->query("SHOW COLUMNS FROM users WHERE Field = 'user_id' AND Extra LIKE '%auto_increment%'");
            $hasAutoIncrement = ($checkAutoIncrement && $checkAutoIncrement->num_rows > 0);
            if ($checkAutoIncrement) {
                $checkAutoIncrement->close();
            }
            
            $email_val = $email ?: null;
            $contact_val = $contact ?: null;
            
            if ($hasAutoIncrement) {
                // user_id will auto-increment, don't include it in INSERT
                $insertStmt = $conn->prepare("
                    INSERT INTO users (username, password_hash, email, name, contact, role, license_no, created_at)
                    VALUES (?, ?, ?, ?, ?, 'agent', ?, NOW())
                ");
                $insertStmt->bind_param("ssssss",
                    $username,
                    $password_hash,
                    $email_val,
                    $name,
                    $contact_val,
                    $license_no
                );
            } else {
                // Get next user_id manually if AUTO_INCREMENT is not set
                $maxIdResult = $conn->query("SELECT COALESCE(MAX(user_id), 0) + 1 AS next_id FROM users");
                if ($maxIdResult) {
                    $maxRow = $maxIdResult->fetch_assoc();
                    $next_user_id = $maxRow['next_id'];
                    $maxIdResult->close();
                } else {
                    $next_user_id = 1; // Fallback to 1 if query fails
                }
                
                // Insert with explicit user_id
                $insertStmt = $conn->prepare("
                    INSERT INTO users (user_id, username, password_hash, email, name, contact, role, license_no, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, 'agent', ?, NOW())
                ");
                $insertStmt->bind_param("issssss",
                    $next_user_id,
                    $username,
                    $password_hash,
                    $email_val,
                    $name,
                    $contact_val,
                    $license_no
                );
            }
            
            if ($insertStmt->execute()) {
                $user_id = $conn->insert_id;
                if (!$hasAutoIncrement && isset($next_user_id)) {
                    $user_id = $next_user_id;
                }
                echo "✓ Created user for agent: $name (License: $license_no, User ID: $user_id)$password_note\n";
                $synced++;
            } else {
                echo "✗ Error creating user for agent ID $agent_id: " . $insertStmt->error . "\n";
                $errors++;
            }
            $insertStmt->close();
        }
    }
    
    echo "\n=== Summary ===\n";
    echo "Total agents: " . count($agents) . "\n";
    echo "New users created: $synced\n";
    echo "Existing users updated: $updated\n";
    echo "Skipped: $skipped\n";
    echo "Errors: $errors\n";
    echo "\n✅ Sync complete!\n";
    echo "\nAgents can now login using:\n";
    echo "  - Username: Their email (if available) or license number\n";
    echo "  - Password: Their existing password or 'agent123' (default)\n";
    echo "  - Role: agent\n";
    
    $conn->close();
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    
    // Provide helpful troubleshooting information
    if (strpos($e->getMessage(), 'Access denied') !== false || strpos($e->getMessage(), 'password') !== false) {
        echo "\n";
        echo "=== Troubleshooting Database Connection ===\n";
        echo "The database is rejecting the connection. This usually means:\n";
        echo "1. MySQL requires a password (even for root user)\n";
        echo "2. The password in config.php is incorrect\n\n";
        echo "To fix this:\n";
        echo "1. Open config.php\n";
        echo "2. Update DB_PASS with your MySQL root password:\n";
        echo "   define('DB_PASS', 'your_password_here');\n\n";
        echo "If you don't know your MySQL password:\n";
        echo "- Check XAMPP Control Panel > MySQL > Config > my.ini\n";
        echo "- Or try resetting MySQL password in XAMPP\n";
        echo "- Default XAMPP MySQL root password is usually empty ('')\n";
        echo "  but some installations require a password\n\n";
        echo "Current config.php settings:\n";
        echo "  DB_HOST: " . (defined('DB_HOST') ? DB_HOST : 'NOT DEFINED') . "\n";
        echo "  DB_NAME: " . (defined('DB_NAME') ? DB_NAME : 'NOT DEFINED') . "\n";
        echo "  DB_USER: " . (defined('DB_USER') ? DB_USER : 'NOT DEFINED') . "\n";
        echo "  DB_PASS: " . (defined('DB_PASS') ? (DB_PASS === '' ? '(empty string)' : '(set)') : 'NOT DEFINED') . "\n";
    }
    
    exit(1);
}

