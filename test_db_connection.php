<?php
// test_db_connection.php - Database Connection Diagnostic Tool
require_once 'config.php';

echo "<h2>Database Connection Diagnostic</h2>";
echo "<pre>";

// Test 1: Check if constants are defined
echo "Test 1: Configuration Constants\n";
echo "--------------------------------\n";
echo "DB_HOST: " . (defined('DB_HOST') ? DB_HOST : 'NOT DEFINED') . "\n";
echo "DB_NAME: " . (defined('DB_NAME') ? DB_NAME : 'NOT DEFINED') . "\n";
echo "DB_USER: " . (defined('DB_USER') ? DB_USER : 'NOT DEFINED') . "\n";
echo "DB_PASS: " . (defined('DB_PASS') ? (DB_PASS === '' ? '(empty)' : '***') : 'NOT DEFINED') . "\n";
echo "\n";

// Test 2: Try connecting to MySQL server
echo "Test 2: MySQL Server Connection\n";
echo "--------------------------------\n";
$hosts_to_try = ['localhost', '127.0.0.1'];
$server_connected = false;

foreach ($hosts_to_try as $host) {
    echo "Trying host: $host\n";
    $temp_conn = @new mysqli($host, DB_USER, DB_PASS);
    
    if ($temp_conn->connect_error) {
        echo "  ❌ Failed: " . $temp_conn->connect_error . "\n";
    } else {
        echo "  ✅ SUCCESS - Connected to MySQL server\n";
        $server_connected = true;
        
        // Check databases
        echo "\n  Available databases:\n";
        $result = $temp_conn->query("SHOW DATABASES");
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $db_name = $row['Database'];
                $is_target = (strtolower($db_name) === strtolower(DB_NAME)) ? ' ⭐ TARGET' : '';
                echo "    - $db_name$is_target\n";
            }
        }
        
        $temp_conn->close();
        break;
    }
}

if (!$server_connected) {
    echo "\n❌ Cannot connect to MySQL server\n";
    echo "\nSOLUTION:\n";
    echo "1. Open XAMPP Control Panel\n";
    echo "2. Click 'Start' next to MySQL\n";
    echo "3. Wait for MySQL to start (status should turn green)\n";
    echo "4. Try again\n";
    exit;
}

echo "\n";

// Test 3: Try connecting to specific database
echo "Test 3: Database Connection\n";
echo "--------------------------------\n";
$conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    echo "❌ Failed: " . $conn->connect_error . "\n";
    echo "\nSOLUTION:\n";
    if (strpos($conn->connect_error, 'Unknown database') !== false) {
        echo "1. The database '" . DB_NAME . "' does not exist\n";
        echo "2. Import the database from realestatedb.sql\n";
        echo "3. You can do this via phpMyAdmin or command line:\n";
        echo "   mysql -u root < realestatedb.sql\n";
    } else {
        echo "Check your database configuration in config.php\n";
    }
} else {
    echo "✅ SUCCESS - Connected to database '" . DB_NAME . "'\n";
    
    // Test query
    $result = $conn->query("SELECT COUNT(*) as count FROM users");
    if ($result) {
        $row = $result->fetch_assoc();
        echo "✅ Database is working - Found " . $row['count'] . " users\n";
    }
    
    $conn->close();
}

echo "\n";
echo "Test Complete!\n";
echo "</pre>";
?>

