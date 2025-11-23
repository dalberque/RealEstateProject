<?php
/**
 * test_db_password.php
 * Quick test to check database connection and password requirements
 */

require_once 'config.php';

echo "=== Database Connection Test ===\n\n";
echo "Configuration:\n";
echo "  DB_HOST: " . (defined('DB_HOST') ? DB_HOST : 'NOT DEFINED') . "\n";
echo "  DB_NAME: " . (defined('DB_NAME') ? DB_NAME : 'NOT DEFINED') . "\n";
echo "  DB_USER: " . (defined('DB_USER') ? DB_USER : 'NOT DEFINED') . "\n";
echo "  DB_PASS: " . (defined('DB_PASS') ? (DB_PASS === '' ? '(empty string)' : '(set, length: ' . strlen(DB_PASS) . ')') : 'NOT DEFINED') . "\n\n";

// Test 1: Try connecting with empty password
echo "Test 1: Connecting with empty password...\n";
try {
    $conn1 = @new mysqli(DB_HOST, DB_USER, '', DB_NAME);
    if ($conn1->connect_error) {
        echo "  ❌ Failed: " . $conn1->connect_error . "\n";
    } else {
        echo "  ✓ Success with empty password!\n";
        $conn1->close();
    }
} catch (Exception $e) {
    echo "  ❌ Exception: " . $e->getMessage() . "\n";
}

// Test 2: Try connecting with DB_PASS constant
echo "\nTest 2: Connecting with DB_PASS constant...\n";
try {
    $pass = defined('DB_PASS') ? DB_PASS : '';
    $conn2 = @new mysqli(DB_HOST, DB_USER, $pass, DB_NAME);
    if ($conn2->connect_error) {
        echo "  ❌ Failed: " . $conn2->connect_error . "\n";
    } else {
        echo "  ✓ Success with DB_PASS constant!\n";
        $conn2->close();
    }
} catch (Exception $e) {
    echo "  ❌ Exception: " . $e->getMessage() . "\n";
}

// Test 3: Try connecting without database first
echo "\nTest 3: Connecting to MySQL server (no database)...\n";
try {
    $conn3 = @new mysqli(DB_HOST, DB_USER, DB_PASS);
    if ($conn3->connect_error) {
        echo "  ❌ Failed: " . $conn3->connect_error . "\n";
        echo "\n  💡 This suggests MySQL requires a password.\n";
        echo "  💡 Try setting DB_PASS in config.php to your MySQL root password.\n";
    } else {
        echo "  ✓ Success connecting to MySQL server!\n";
        $conn3->close();
    }
} catch (Exception $e) {
    echo "  ❌ Exception: " . $e->getMessage() . "\n";
}

echo "\n=== Recommendations ===\n";
echo "If all tests failed with 'Access denied':\n";
echo "1. Your MySQL root user requires a password\n";
echo "2. Open config.php and set DB_PASS to your MySQL root password\n";
echo "3. Example: define('DB_PASS', 'your_password_here');\n";
echo "\nTo find/reset MySQL password in XAMPP:\n";
echo "- Open XAMPP Control Panel\n";
echo "- Click 'Config' next to MySQL\n";
echo "- Or check phpMyAdmin > User accounts\n";
echo "\n";

