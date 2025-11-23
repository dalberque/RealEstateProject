<?php
// test_agent_login.php - Test agent login credentials
require_once 'config.php';
require_once 'functions.php';

echo "<h2>Agent Login Test</h2>";
echo "<pre>";

try {
    $conn = getDBConnection();
    
    // Check which columns exist in agent table
    $agentColumns = [];
    $colResult = $conn->query("SHOW COLUMNS FROM agent");
    if ($colResult) {
        while ($row = $colResult->fetch_assoc()) {
            $agentColumns[$row['Field']] = true;
        }
        $colResult->close();
    }
    
    echo "Available columns in agent table:\n";
    print_r(array_keys($agentColumns));
    echo "\n";
    
    // Build SELECT query dynamically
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
    
    // Get all agents
    $sql = "SELECT " . implode(', ', $selectFields) . " FROM agent";
    $result = $conn->query($sql);
    
    if ($result && $result->num_rows > 0) {
        echo "Found " . $result->num_rows . " agents:\n\n";
        while ($agent = $result->fetch_assoc()) {
            echo "Agent ID: " . $agent['agent_id'] . "\n";
            echo "Name: " . $agent['name'] . "\n";
            echo "License No: " . $agent['license_no'] . "\n";
            if (isset($agent['email'])) {
                echo "Email: " . ($agent['email'] ?: 'N/A') . "\n";
            }
            if (isset($agent['contact'])) {
                echo "Contact: " . ($agent['contact'] ?: 'N/A') . "\n";
            }
            if (isset($agent['password'])) {
                $hasPassword = !empty($agent['password']);
                echo "Password: " . ($hasPassword ? "SET (hashed)" : "NOT SET") . "\n";
            } else {
                echo "Password: Column does not exist\n";
            }
            echo "---\n";
        }
    } else {
        echo "No agents found in the database.\n";
    }
    
    echo "\n";
    echo "Login Instructions:\n";
    echo "Agents can login using:\n";
    echo "1. Email (if email column exists and is set)\n";
    echo "2. License Number (e.g., L1001, L1002)\n";
    echo "3. Email from contact field (if contact contains email)\n";
    echo "\n";
    echo "Password: Use the password that was set when the agent was created.\n";
    echo "If password is not set, contact an administrator to set it.\n";
    
    $conn->close();
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}

echo "</pre>";
?>

