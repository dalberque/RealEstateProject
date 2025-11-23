<?php
/**
 * Diagnostic script to check and fix agent table columns
 * Run this once to ensure all required columns exist
 */

require_once 'config.php';

try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<h2>Agent Table Column Check</h2>\n";
    
    // Get current columns
    $stmt = $pdo->query("SHOW COLUMNS FROM agent");
    $existingColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    echo "<h3>Existing Columns:</h3>\n<ul>\n";
    foreach ($existingColumns as $col) {
        echo "<li>$col</li>\n";
    }
    echo "</ul>\n";
    
    // Check for required columns
    $requiredColumns = [
        'photo' => "ALTER TABLE agent ADD COLUMN photo VARCHAR(255) DEFAULT NULL AFTER specialization",
        'phone' => "ALTER TABLE agent ADD COLUMN phone VARCHAR(20) DEFAULT NULL AFTER email",
        'experience' => "ALTER TABLE agent ADD COLUMN experience INT(11) DEFAULT 0 AFTER license_number",
        'specialization' => "ALTER TABLE agent ADD COLUMN specialization VARCHAR(50) DEFAULT 'Residential' AFTER experience"
    ];
    
    echo "<h3>Missing Columns:</h3>\n";
    $missing = [];
    foreach ($requiredColumns as $col => $sql) {
        if (!in_array($col, $existingColumns)) {
            echo "<p style='color: red;'>❌ Column '$col' is missing</p>\n";
            $missing[$col] = $sql;
        } else {
            echo "<p style='color: green;'>✓ Column '$col' exists</p>\n";
        }
    }
    
    if (!empty($missing)) {
        echo "<h3>SQL to Add Missing Columns:</h3>\n<pre>\n";
        foreach ($missing as $col => $sql) {
            echo $sql . ";\n";
        }
        echo "</pre>\n";
        
        echo "<h3>Would you like to add them automatically? (Uncomment the code below)</h3>\n";
        echo "<pre>\n";
        echo "/*\n";
        foreach ($missing as $col => $sql) {
            echo "try {\n";
            echo "    \$pdo->exec(\"$sql\");\n";
            echo "    echo \"✓ Added column '$col'\\n\";\n";
            echo "} catch (Exception \$e) {\n";
            echo "    echo \"✗ Failed to add '$col': \" . \$e->getMessage() . \"\\n\";\n";
            echo "}\n\n";
        }
        echo "*/\n";
        echo "</pre>\n";
    } else {
        echo "<p style='color: green;'><strong>All required columns exist!</strong></p>\n";
    }
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}

