<?php
// autoload.php - Centralized file loading

// Start session once
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


// Load configuration
require_once 'config.php';      // Load first
require_once 'functions.php';   // Load second
