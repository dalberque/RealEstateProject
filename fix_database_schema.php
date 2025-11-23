<?php
/**
 * Database Schema Fix Script
 * Run this once to ensure all required columns exist
 */

require_once 'config.php';

try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "Checking database schema...\n\n";
    
    // Check if listing_date column exists in property table
    $stmt = $pdo->query("SHOW COLUMNS FROM property LIKE 'listing_date'");
    $columnExists = $stmt->rowCount() > 0;
    
    if (!$columnExists) {
        echo "Adding missing 'listing_date' column to property table...\n";
        $pdo->exec("ALTER TABLE property ADD COLUMN listing_date DATE NOT NULL DEFAULT (CURDATE()) AFTER agent_id");
        echo "✓ Column 'listing_date' added successfully!\n\n";
    } else {
        echo "✓ Column 'listing_date' already exists.\n\n";
    }
    
    // Check other potentially missing columns
    $checks = [
        'property' => ['listing_date', 'city', 'state', 'zip_code', 'bathrooms', 'square_feet', 'description'],
        'client' => ['created_date', 'contact'],
        'agent' => ['created_date', 'license_no', 'contact']
    ];
    
    foreach ($checks as $table => $columns) {
        echo "Checking table: $table\n";
        foreach ($columns as $column) {
            $stmt = $pdo->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
            if ($stmt->rowCount() == 0) {
                echo "  ⚠ Column '$column' is missing in table '$table'\n";
            } else {
                echo "  ✓ Column '$column' exists\n";
            }
        }
        echo "\n";
    }
    
    echo "Schema check complete!\n";
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo "\nTo fix manually, run this SQL:\n";
    echo "ALTER TABLE property ADD COLUMN listing_date DATE NOT NULL DEFAULT (CURDATE()) AFTER agent_id;\n";
}

