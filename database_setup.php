<?php
// database_setup.php - Run this once to set up the database
require_once 'config.php';

function createDatabaseAndTables()
{
    // Create connection without database
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS);

    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }

    // Create database
    $sql = "CREATE DATABASE IF NOT EXISTS " . DB_NAME . " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
    if ($conn->query($sql) === TRUE) {
        echo "Database created successfully<br>";
    } else {
        echo "Error creating database: " . $conn->error . "<br>";
    }

    // Select the database
    $conn->select_db(DB_NAME);

    // Create agent table
    $sql = "CREATE TABLE IF NOT EXISTS agent (
        agent_id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        email VARCHAR(100) NOT NULL UNIQUE,
        contact VARCHAR(20) NOT NULL,
        profile_image VARCHAR(500),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";

    if ($conn->query($sql) === TRUE) {
        echo "Agent table created successfully<br>";
    } else {
        echo "Error creating agent table: " . $conn->error . "<br>";
    }

    // Create property table
    $sql = "CREATE TABLE IF NOT EXISTS property (
        prop_id INT AUTO_INCREMENT PRIMARY KEY,
        agent_id INT,
        type ENUM('House', 'Apartment', 'Condo', 'Villa', 'Land') NOT NULL,
        price DECIMAL(12,2) NOT NULL,
        address VARCHAR(255) NOT NULL,
        city VARCHAR(100) NOT NULL,
        state VARCHAR(50) NOT NULL,
        zip_code VARCHAR(20) NOT NULL,
        bedrooms INT,
        bathrooms DECIMAL(3,1),
        square_feet INT,
        description TEXT,
        image_url VARCHAR(500),
        status ENUM('Active', 'Sold', 'Pending') DEFAULT 'Active',
        listing_date DATE NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (agent_id) REFERENCES agent(agent_id)
    )";

    if ($conn->query($sql) === TRUE) {
        echo "Property table created successfully<br>";
    } else {
        echo "Error creating property table: " . $conn->error . "<br>";
    }

    // Create property_images table
    $sql = "CREATE TABLE IF NOT EXISTS property_images (
        image_id INT AUTO_INCREMENT PRIMARY KEY,
        prop_id INT,
        image_url VARCHAR(500) NOT NULL,
        is_primary BOOLEAN DEFAULT FALSE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (prop_id) REFERENCES property(prop_id) ON DELETE CASCADE
    )";

    if ($conn->query($sql) === TRUE) {
        echo "Property images table created successfully<br>";
    } else {
        echo "Error creating property_images table: " . $conn->error . "<br>";
    }

    $conn->close();
}

// Run the setup
createDatabaseAndTables();
echo "Database setup completed!";
