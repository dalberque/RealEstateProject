<?php
// check_agent_password_column.php - Check if password column exists in agent table
require_once 'config.php';
require_once 'functions.php';

session_start();
if (!isset($_SESSION['logged_in']) || $_SESSION['role'] !== 'admin') {
    die("Access denied. Admin privileges required.");
}

echo "<h2>Agent Table Password Column Check</h2>";
echo "<pre>";

try {
    $conn = getDBConnection();
    
    // Get all columns from agent table
    $result = $conn->query("SHOW COLUMNS FROM agent");
    
    if ($result && $result->num_rows > 0) {
        echo "Columns in agent table:\n";
        echo str_repeat("-", 80) . "\n";
        $hasPassword = false;
        
        while ($row = $result->fetch_assoc()) {
            $fieldName = $row['Field'];
            $fieldType = $row['Type'];
            $isNull = $row['Null'];
            $default = $row['Default'];
            $extra = $row['Extra'];
            
            echo sprintf("%-20s %-20s %-5s %-10s %s\n", 
                $fieldName, 
                $fieldType, 
                $isNull, 
                $default ?: 'NULL', 
                $extra
            );
            
            if (strtolower($fieldName) === 'password') {
                $hasPassword = true;
            }
        }
        
        echo str_repeat("-", 80) . "\n";
        
        if ($hasPassword) {
            echo "\n✅ Password column EXISTS in agent table.\n";
            
            // Check if any agents have passwords set
            $checkResult = $conn->query("SELECT agent_id, name, license_no, 
                CASE 
                    WHEN password IS NULL THEN 'NULL'
                    WHEN password = '' THEN 'EMPTY'
                    ELSE 'SET'
                END as password_status
                FROM agent 
                LIMIT 10");
            
            if ($checkResult && $checkResult->num_rows > 0) {
                echo "\nPassword status for agents:\n";
                echo str_repeat("-", 80) . "\n";
                while ($agent = $checkResult->fetch_assoc()) {
                    echo sprintf("ID: %-5d %-30s License: %-10s Password: %s\n",
                        $agent['agent_id'],
                        $agent['name'],
                        $agent['license_no'],
                        $agent['password_status']
                    );
                }
            }
        } else {
            echo "\n❌ Password column DOES NOT EXIST in agent table!\n";
            echo "\nSOLUTION: You need to add the password column to the agent table.\n";
            echo "Run this SQL command:\n\n";
            echo "ALTER TABLE agent ADD COLUMN password VARCHAR(255) NOT NULL DEFAULT '';\n\n";
        }
    } else {
        echo "Could not retrieve columns from agent table.\n";
    }
    
    $conn->close();
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}

echo "</pre>";
echo "<p><a href='manage_agents.php'>Back to Manage Agents</a></p>";
?>

