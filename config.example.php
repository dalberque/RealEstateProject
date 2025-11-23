<?php
// config.php - Only configuration constants
// Copy this file to config.php and update with your database credentials

// Enable error reporting for development
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database configuration
// For XAMPP, try 'localhost' or '127.0.0.1'
// If using a different port, use 'localhost:3307' or '127.0.0.1:3307'
define('DB_HOST', 'localhost');
define('DB_NAME', 'realestate_db');
define('DB_USER', 'root');
// XAMPP default is usually empty password, but some installations require a password
// If you get "Access denied" errors, try setting a password here:
// Option 1: If MySQL has no password (default XAMPP): leave as empty string ''
// Option 2: If MySQL requires a password: set it here, e.g., 'your_password'
// 
// IMPORTANT: If you see "Access denied (using password: NO)" error,
// your MySQL root user requires a password. Set it below:
define('DB_PASS', ''); // TODO: Set your MySQL root password here if required

// Session configuration
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

