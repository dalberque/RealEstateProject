<?php
/**
 * check_transactions.php
 * Diagnostic script to check if transactions are being created
 */

require_once 'config.php';
require_once 'functions.php';

// Check authentication for web access
if (php_sapi_name() !== 'cli') {
    session_start();
    if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || $_SESSION['role'] !== 'admin') {
        die("Access denied. Admin privileges required.");
    }
}

echo "<pre>";
echo "=== Transaction Diagnostic Report ===\n\n";

try {
    $conn = getDBConnection();
    if (!$conn) {
        throw new Exception("Database connection failed");
    }
    
    // Check all transactions
    echo "1. All Transactions in Database:\n";
    echo str_repeat("-", 80) . "\n";
    $result = $conn->query("SELECT * FROM transaction ORDER BY txn_id DESC LIMIT 20");
    if ($result && $result->num_rows > 0) {
        echo sprintf("%-10s %-10s %-15s %-12s %-15s\n", "TXN_ID", "OFFER_ID", "FINAL_PRICE", "DATE", "STATUS");
        echo str_repeat("-", 80) . "\n";
        while ($row = $result->fetch_assoc()) {
            echo sprintf("%-10s %-10s %-15s %-12s %-15s\n", 
                $row['txn_id'], 
                $row['offer_id'], 
                $row['final_price'], 
                $row['date'], 
                $row['status']
            );
        }
        echo "\nTotal transactions: " . $result->num_rows . "\n";
    } else {
        echo "No transactions found in database.\n";
    }
    if ($result) $result->close();
    
    // Check accepted offers from property_offers
    echo "\n2. Accepted Offers from property_offers:\n";
    echo str_repeat("-", 80) . "\n";
    $result = $conn->query("SELECT offer_id, prop_id, buyer_name, buyer_email, offer_amount, status, submitted_at FROM property_offers WHERE status = 'Accepted' ORDER BY submitted_at DESC");
    if ($result && $result->num_rows > 0) {
        echo sprintf("%-10s %-10s %-20s %-25s %-15s %-12s\n", "OFFER_ID", "PROP_ID", "BUYER_NAME", "BUYER_EMAIL", "AMOUNT", "DATE");
        echo str_repeat("-", 80) . "\n";
        while ($row = $result->fetch_assoc()) {
            echo sprintf("%-10s %-10s %-20s %-25s %-15s %-12s\n", 
                $row['offer_id'], 
                $row['prop_id'], 
                substr($row['buyer_name'], 0, 20), 
                substr($row['buyer_email'], 0, 25), 
                $row['offer_amount'], 
                $row['submitted_at']
            );
        }
        echo "\nTotal accepted offers: " . $result->num_rows . "\n";
    } else {
        echo "No accepted offers found in property_offers.\n";
    }
    if ($result) $result->close();
    
    // Check if there are offers in 'offer' table that should have transactions
    echo "\n3. Accepted Offers from 'offer' table:\n";
    echo str_repeat("-", 80) . "\n";
    $result = $conn->query("SELECT o.offer_id, o.prop_id, o.client_id, o.amount, o.date, o.status FROM offer o WHERE o.status = 'Accepted' ORDER BY o.date DESC");
    if ($result && $result->num_rows > 0) {
        echo sprintf("%-10s %-10s %-10s %-15s %-12s\n", "OFFER_ID", "PROP_ID", "CLIENT_ID", "AMOUNT", "DATE");
        echo str_repeat("-", 80) . "\n";
        while ($row = $result->fetch_assoc()) {
            echo sprintf("%-10s %-10s %-10s %-15s %-12s\n", 
                $row['offer_id'], 
                $row['prop_id'], 
                $row['client_id'], 
                $row['amount'], 
                $row['date']
            );
        }
        echo "\nTotal accepted offers: " . $result->num_rows . "\n";
        
        // Check which ones have transactions
        echo "\n4. Matching Transactions for Accepted Offers:\n";
        echo str_repeat("-", 80) . "\n";
        $result2 = $conn->query("
            SELECT o.offer_id, t.txn_id, t.final_price, t.date, t.status
            FROM offer o
            LEFT JOIN transaction t ON o.offer_id = t.offer_id
            WHERE o.status = 'Accepted'
            ORDER BY o.date DESC
        ");
        if ($result2 && $result2->num_rows > 0) {
            echo sprintf("%-10s %-10s %-15s %-12s %-15s\n", "OFFER_ID", "TXN_ID", "FINAL_PRICE", "DATE", "STATUS");
            echo str_repeat("-", 80) . "\n";
            $missing = 0;
            while ($row = $result2->fetch_assoc()) {
                if ($row['txn_id'] === null) {
                    echo sprintf("%-10s %-10s %-15s %-12s %-15s\n", 
                        $row['offer_id'], 
                        "MISSING!", 
                        "N/A", 
                        "N/A", 
                        "N/A"
                    );
                    $missing++;
                } else {
                    echo sprintf("%-10s %-10s %-15s %-12s %-15s\n", 
                        $row['offer_id'], 
                        $row['txn_id'], 
                        $row['final_price'], 
                        $row['date'], 
                        $row['status']
                    );
                }
            }
            if ($missing > 0) {
                echo "\n⚠️  WARNING: $missing accepted offers are missing transactions!\n";
            }
        }
        if ($result2) $result2->close();
    } else {
        echo "No accepted offers found in 'offer' table.\n";
    }
    if ($result) $result->close();
    
    // Check recent PHP error logs for transaction creation errors
    echo "\n5. Recent Transaction Creation Attempts (from error log):\n";
    echo str_repeat("-", 80) . "\n";
    echo "Check your PHP error log for messages containing:\n";
    echo "  - 'Transaction creation error'\n";
    echo "  - 'Successfully created transaction ID'\n";
    echo "  - 'Failed to create transaction'\n";
    echo "  - 'Could not find or create client_id'\n";
    
    $conn->close();
    
    echo "\n=== End of Report ===\n";
    echo "</pre>";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    echo "</pre>";
}

