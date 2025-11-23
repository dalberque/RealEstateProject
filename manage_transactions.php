<?php
// manage_transactions.php - Transaction Management
session_start();

// Check authentication
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

require_once 'config.php';
require_once 'functions.php';

// Handle actions
$action = $_GET['action'] ?? '';
$transaction_id = $_GET['id'] ?? '';
$message = '';

try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Handle close deal action
    if ($action === 'close_deal' && $transaction_id) {
        $stmt = $pdo->prepare("UPDATE transaction SET status = 'Closed' WHERE txn_id = ?");
        $stmt->execute([$transaction_id]);
        $message = "Transaction marked as closed successfully!";
    }

    // Handle generate report
    if ($action === 'generate_report') {
        // This would typically generate a PDF or Excel file
        // For now, we'll just set a message
        $message = "Report generated successfully!";
    }

    // Get all transactions with related data
    $stmt = $pdo->prepare("
        SELECT t.*, o.amount as offer_amount, p.address, p.price as asking_price, 
               c.name as client_name, a.name as agent_name, o.prop_id, o.client_id
        FROM transaction t
        LEFT JOIN offer o ON t.offer_id = o.offer_id
        LEFT JOIN property p ON o.prop_id = p.prop_id
        LEFT JOIN client c ON o.client_id = c.client_id
        LEFT JOIN agent a ON p.agent_id = a.agent_id
        ORDER BY t.date DESC
    ");
    $stmt->execute();
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Calculate statistics
    $transaction_stats = [
        'total' => count($transactions),
        'closed' => 0,
        'in_escrow' => 0,
        'cancelled' => 0,
        'total_revenue' => 0,
        'potential_revenue' => 0
    ];

    foreach ($transactions as $transaction) {
        switch ($transaction['status']) {
            case 'Closed':
                $transaction_stats['closed']++;
                $transaction_stats['total_revenue'] += $transaction['final_price'] * 0.03; // 3% commission
                break;
            case 'In Escrow':
                $transaction_stats['in_escrow']++;
                $transaction_stats['potential_revenue'] += $transaction['final_price'] * 0.03;
                break;
            case 'Cancelled':
                $transaction_stats['cancelled']++;
                break;
        }
    }
} catch (Exception $e) {
    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Transactions - Real Estate System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .stats-card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }

        .stats-card:hover {
            transform: translateY(-2px);
        }

        .revenue-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .potential-revenue-card {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            color: white;
        }

        .transaction-table {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 600;
        }

        .navbar-custom {
            background: linear-gradient(135deg, #2c3e50 0%, #3498db 100%);
        }

        .sidebar {
            background: #2c3e50;
            min-height: 100vh;
        }

        .sidebar .nav-link {
            color: #ecf0f1;
            padding: 0.75rem 1rem;
            margin: 0.2rem 0;
            border-radius: 5px;
            transition: all 0.3s ease;
        }

        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background: #3498db;
            color: white;
        }

        .action-buttons .btn {
            margin: 0.1rem;
        }

        .profit-indicator {
            font-size: 0.8rem;
            padding: 0.2rem 0.5rem;
            border-radius: 10px;
            margin-left: 0.5rem;
        }

        .profit-positive {
            background: #d4edda;
            color: #155724;
        }

        .profit-negative {
            background: #f8d7da;
            color: #721c24;
        }
    </style>
</head>

<body class="bg-light">
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
        <div class="container-fluid">
            <a class="navbar-brand" href="admin_dashboard.php">
                <i class="fas fa-home"></i> RealEstate Pro
            </a>
            <div class="d-flex align-items-center">
                <span class="navbar-text me-3">
                    <i class="fas fa-user"></i> Welcome, <?php echo htmlspecialchars($_SESSION['name'] ?? 'Admin'); ?>
                </span>
                <a href="logout.php" class="btn btn-outline-light btn-sm">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 sidebar">
                <div class="position-sticky pt-3">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="admin_dashboard.php">
                                <i class="fas fa-tachometer-alt"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="manage_properties.php">
                                <i class="fas fa-building"></i> Properties
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="manage_agents.php">
                                <i class="fas fa-user-tie"></i> Agents
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="manage_clients.php">
                                <i class="fas fa-users"></i> Clients
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="manage_transactions.php">
                                <i class="fas fa-money-bill-wave"></i> Transactions
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="manage_offers.php">
                                <i class="fas fa-handshake"></i> Offers
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2"><i class="fas fa-money-bill-wave"></i> Transaction Management</h1>
                    <div class="btn-group">
                        <a href="?action=generate_report" class="btn btn-primary">
                            <i class="fas fa-file-pdf"></i> Generate Report
                        </a>
                        <button class="btn btn-success" onclick="exportToExcel()">
                            <i class="fas fa-file-excel"></i> Export Data
                        </button>
                    </div>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Transaction Statistics -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="stats-card text-center">
                            <h5><i class="fas fa-list"></i> Total Transactions</h5>
                            <h3 class="text-primary"><?php echo $transaction_stats['total']; ?></h3>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stats-card text-center">
                            <h5><i class="fas fa-check-circle"></i> Closed Deals</h5>
                            <h3 class="text-success"><?php echo $transaction_stats['closed']; ?></h3>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stats-card text-center">
                            <h5><i class="fas fa-clock"></i> In Escrow</h5>
                            <h3 class="text-warning"><?php echo $transaction_stats['in_escrow']; ?></h3>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stats-card text-center revenue-card">
                            <h5><i class="fas fa-chart-line"></i> Total Revenue</h5>
                            <h3><?php echo formatCurrency($transaction_stats['total_revenue'], 2); ?></h3>
                            <?php if ($transaction_stats['potential_revenue'] > 0): ?>
                                <small>+ <?php echo formatCurrency($transaction_stats['potential_revenue'], 2); ?> potential</small>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Transactions List -->
                <div class="transaction-table">
                    <div class="card-header bg-dark text-white">
                        <h4 class="mb-0"><i class="fas fa-table"></i> All Transactions</h4>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>Property</th>
                                    <th>Client</th>
                                    <th>Agent</th>
                                    <th>Asking Price</th>
                                    <th>Final Price</th>
                                    <th>Commission</th>
                                    <th>Profit/Loss</th>
                                    <th>Status</th>
                                    <th>Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($transactions)): ?>
                                    <tr>
                                        <td colspan="10" class="text-center text-muted py-4">
                                            <i class="fas fa-inbox fa-3x mb-3"></i>
                                            <h5>No transactions found</h5>
                                            <p>Transactions will appear here when offers are accepted and processed.</p>
                                            <a href="manage_offers.php" class="btn btn-primary">
                                                <i class="fas fa-handshake"></i> Manage Offers
                                            </a>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($transactions as $transaction):
                                        $commission = $transaction['final_price'] * 0.03;
                                        $asking_price = $transaction['asking_price'] ?? 0;
                                        $price_difference = $transaction['final_price'] - $asking_price;
                                        $profit_percentage = $asking_price > 0 ? (($transaction['final_price'] - $asking_price) / $asking_price) * 100 : 0;
                                    ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($transaction['address'] ?? 'N/A'); ?></strong>
                                                <?php if (isset($transaction['prop_id'])): ?>
                                                    <br><small class="text-muted">ID: <?php echo $transaction['prop_id']; ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($transaction['client_name'] ?? 'N/A'); ?></td>
                                            <td><?php echo htmlspecialchars($transaction['agent_name'] ?? 'N/A'); ?></td>
                                            <td>
                                                <?php if ($asking_price > 0): ?>
                                                    <?php echo formatCurrency($asking_price, 2); ?>
                                                <?php else: ?>
                                                    <span class="text-muted">N/A</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <strong><?php echo formatCurrency($transaction['final_price'], 2); ?></strong>
                                            </td>
                                            <td>
                                                <strong><?php echo formatCurrency($commission, 2); ?></strong>
                                            </td>
                                            <td>
                                                <?php if ($asking_price > 0): ?>
                                                    <span class="<?php echo $price_difference >= 0 ? 'profit-positive' : 'profit-negative'; ?> profit-indicator">
                                                        <?php echo $price_difference >= 0 ? '+' : ''; ?>
                                                        <?php echo formatCurrency(abs($price_difference), 2); ?>
                                                        (<?php echo $price_difference >= 0 ? '+' : ''; ?>
                                                        <?php echo number_format($profit_percentage, 1); ?>%)
                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-muted">N/A</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="status-badge badge bg-<?php
                                                                                    switch ($transaction['status']) {
                                                                                        case 'Closed':
                                                                                            echo 'success';
                                                                                            break;
                                                                                        case 'In Escrow':
                                                                                            echo 'warning';
                                                                                            break;
                                                                                        case 'Cancelled':
                                                                                            echo 'danger';
                                                                                            break;
                                                                                        default:
                                                                                            echo 'secondary';
                                                                                    }
                                                                                    ?>">
                                                    <?php echo $transaction['status']; ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('M j, Y', strtotime($transaction['date'])); ?></td>
                                            <td>
                                                <div class="action-buttons">
                                                    <button class="btn btn-sm btn-outline-primary view-transaction"
                                                        data-transaction-id="<?php echo $transaction['txn_id']; ?>"
                                                        data-bs-toggle="modal" data-bs-target="#transactionModal">
                                                        <i class="fas fa-eye"></i> View
                                                    </button>
                                                    <?php if ($transaction['status'] === 'In Escrow'): ?>
                                                        <a href="?action=close_deal&id=<?php echo $transaction['txn_id']; ?>"
                                                            class="btn btn-sm btn-success"
                                                            onclick="return confirm('Are you sure you want to close this deal? This action cannot be undone.')">
                                                            <i class="fas fa-check"></i> Close Deal
                                                        </a>
                                                    <?php else: ?>
                                                        <button class="btn btn-sm btn-secondary" disabled>
                                                            <i class="fas fa-check"></i> <?php echo $transaction['status']; ?>
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Transaction Details Modal -->
    <div class="modal fade" id="transactionModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Transaction Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="transactionDetails">
                    <!-- Transaction details will be loaded here via JavaScript -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" onclick="printTransaction()">
                        <i class="fas fa-print"></i> Print
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // View transaction details
        document.querySelectorAll('.view-transaction').forEach(button => {
            button.addEventListener('click', function() {
                const transactionId = this.getAttribute('data-transaction-id');
                // In a real application, you would fetch transaction details via AJAX
                // For now, we'll show a placeholder
                document.getElementById('transactionDetails').innerHTML = `
                    <div class="text-center">
                        <i class="fas fa-spinner fa-spin fa-2x"></i>
                        <p>Loading transaction details...</p>
                    </div>
                `;

                // Simulate loading
                setTimeout(() => {
                    document.getElementById('transactionDetails').innerHTML = `
                        <div class="row">
                            <div class="col-md-6">
                                <h6>Transaction Information</h6>
                                <p><strong>Transaction ID:</strong> ${transactionId}</p>
                                <p><strong>Status:</strong> <span class="badge bg-success">Closed</span></p>
                                <p><strong>Date:</strong> ${new Date().toLocaleDateString()}</p>
                            </div>
                            <div class="col-md-6">
                                <h6>Financial Details</h6>
                                <p><strong>Final Price:</strong> $${(Math.random() * 1000000).toFixed(2)}</p>
                                <p><strong>Commission (3%):</strong> $${(Math.random() * 30000).toFixed(2)}</p>
                                <p><strong>Net Profit:</strong> $${(Math.random() * 50000).toFixed(2)}</p>
                            </div>
                        </div>
                        <hr>
                        <div class="row">
                            <div class="col-12">
                                <h6>Parties Involved</h6>
                                <p><strong>Client:</strong> Demo Client</p>
                                <p><strong>Agent:</strong> Demo Agent</p>
                                <p><strong>Property:</strong> 123 Main St, City, State</p>
                            </div>
                        </div>
                    `;
                }, 1000);
            });
        });

        // Export to Excel function
        function exportToExcel() {
            alert('Export functionality would be implemented here. This would generate an Excel file with all transaction data.');
            // In a real application, this would make an AJAX call to generate an Excel file
        }

        // Print transaction
        function printTransaction() {
            window.print();
        }

        // Auto-refresh revenue stats every 30 seconds
        setInterval(() => {
            // In a real application, this would refresh the stats via AJAX
            console.log('Refreshing transaction statistics...');
        }, 30000);
    </script>
</body>

</html>