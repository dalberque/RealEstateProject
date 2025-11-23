<?php
// my_offers.php - User's property offers
session_start();

// Check authentication
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php');
    exit();
}

require_once 'config.php';
require_once 'functions.php';

$user_id = $_SESSION['user_id'] ?? null;
$message = '';
$error = '';

try {
    $conn = getDBConnection();

    if (!$conn) {
        throw new Exception("Database connection failed");
    }

    // Handle withdraw offer request
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['withdraw_offer'])) {
        $offer_id = (int)$_POST['offer_id'];

        $stmt = $conn->prepare("UPDATE property_offers SET status = 'Withdrawn' WHERE offer_id = ? AND buyer_email = ?");
        $stmt->bind_param("is", $offer_id, $_SESSION['email']);

        if ($stmt->execute()) {
            $message = "Offer withdrawn successfully!";
        } else {
            $error = "Error withdrawing offer.";
        }
    }

    // Get user's offers (using email as identifier since we might not have user_id in offers table)
    $user_email = $_SESSION['email'] ?? '';

    if ($user_email) {
        $stmt = $conn->prepare("
            SELECT po.*, p.address, p.type, p.price, p.image_url, 
                   a.name as agent_name, a.contact as agent_contact, a.email as agent_email,
                   p.status as property_status
            FROM property_offers po
            JOIN property p ON po.prop_id = p.prop_id
            LEFT JOIN agent a ON p.agent_id = a.agent_id
            WHERE po.buyer_email = ?
            ORDER BY po.submitted_at DESC
        ");
        $stmt->bind_param("s", $user_email);
        $stmt->execute();
        $result = $stmt->get_result();
        $offers = $result->fetch_all(MYSQLI_ASSOC);
    } else {
        $offers = [];
        $error = "User email not found. Please log in again.";
    }

    $conn->close();
} catch (Exception $e) {
    $error = "Unable to load offers: " . $e->getMessage();
    $offers = [];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Offers - RealEstate Pro</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #3498db;
            --secondary-color: #2c3e50;
            --accent-color: #e74c3c;
            --light-bg: #f8f9fa;
        }

        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .offers-container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 2rem;
        }

        .offers-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 3rem 0;
            margin-bottom: 3rem;
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            text-align: center;
        }

        .page-title {
            font-size: 2.5rem;
            color: var(--secondary-color);
            margin-bottom: 1rem;
            font-weight: 700;
        }

        .offer-card {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }

        .offer-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15);
        }

        .property-image {
            width: 100%;
            height: 200px;
            object-fit: cover;
            border-radius: 10px;
            margin-bottom: 1rem;
        }

        .property-price {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--accent-color);
            margin-bottom: 0.5rem;
        }

        .property-address {
            font-size: 1.2rem;
            color: var(--secondary-color);
            font-weight: 600;
            margin-bottom: 1rem;
        }

        .offer-details {
            background: var(--light-bg);
            border-radius: 10px;
            padding: 1.5rem;
            margin: 1.5rem 0;
        }

        .detail-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.8rem;
            padding-bottom: 0.8rem;
            border-bottom: 1px solid #dee2e6;
        }

        .detail-label {
            font-weight: 600;
            color: var(--secondary-color);
        }

        .detail-value {
            color: var(--secondary-color);
        }

        .status-badge {
            font-size: 0.9rem;
            padding: 0.5rem 1rem;
            border-radius: 20px;
        }

        .offer-amount {
            font-size: 1.8rem;
            font-weight: bold;
            color: #27ae60;
            text-align: center;
            margin: 1rem 0;
        }

        .difference-badge {
            font-size: 0.8rem;
            padding: 0.3rem 0.8rem;
            border-radius: 15px;
        }

        .btn-action {
            margin: 0.3rem;
            padding: 0.5rem 1rem;
        }

        .no-offers {
            text-align: center;
            padding: 4rem 2rem;
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .no-offers i {
            font-size: 4rem;
            color: #6c757d;
            margin-bottom: 1rem;
        }

        .timeline {
            position: relative;
            padding-left: 2rem;
            margin: 1.5rem 0;
        }

        .timeline::before {
            content: '';
            position: absolute;
            left: 7px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: var(--primary-color);
        }

        .timeline-item {
            position: relative;
            margin-bottom: 1rem;
            padding-bottom: 1rem;
        }

        .timeline-item::before {
            content: '';
            position: absolute;
            left: -2rem;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: var(--primary-color);
        }

        .timeline-date {
            font-size: 0.8rem;
            color: #6c757d;
            margin-bottom: 0.2rem;
        }

        .timeline-content {
            font-size: 0.9rem;
        }

        @media (max-width: 768px) {
            .offers-container {
                padding: 0 1rem;
            }

            .page-title {
                font-size: 2rem;
            }

            .offer-card {
                padding: 1.5rem;
            }

            .btn-group {
                display: flex;
                flex-direction: column;
            }

            .btn-action {
                margin: 0.2rem 0;
            }
        }

        .fade-in {
            animation: fadeInUp 0.6s ease-out forwards;
            opacity: 0;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>

<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark" style="background: var(--secondary-color);">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-home"></i> RealEstate Pro
            </a>
            <div class="d-flex align-items-center">
                <span class="navbar-text me-3">
                    <i class="fas fa-user"></i> Welcome, <?php echo htmlspecialchars($_SESSION['name'] ?? 'User'); ?>
                </span>
                <div class="btn-group">
                    <a href="my_viewings.php" class="btn btn-outline-light btn-sm">
                        <i class="fas fa-calendar"></i> My Viewings
                    </a>
                    <a href="logout.php" class="btn btn-outline-light btn-sm">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <div class="offers-container">
        <!-- Header Section -->
        <header class="offers-header fade-in">
            <h1 class="page-title">My Property Offers</h1>
            <p class="lead text-muted">Track and manage your property purchase offers</p>
        </header>

        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show fade-in" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show fade-in" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <?php echo htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Offers List -->
        <?php if (!empty($offers)): ?>
            <div class="offers-list">
                <?php foreach ($offers as $index => $offer): ?>
                    <div class="offer-card fade-in" style="animation-delay: <?php echo $index * 0.1; ?>s;">
                        <div class="row">
                            <div class="col-md-4">
                                <img src="<?php echo getPropertyImage($offer); ?>"
                                    alt="<?php echo htmlspecialchars($offer['address']); ?>"
                                    class="property-image"
                                    onerror="this.src='https://images.unsplash.com/photo-1560518883-ce09059eeffa?w=400&h=300&fit=crop'">

                                <div class="property-price">List: <?php echo formatCurrency($offer['price']); ?></div>
                                <div class="property-address"><?php echo htmlspecialchars($offer['address']); ?></div>
                                <div class="property-type mb-3">
                                    <span class="badge bg-primary"><?php echo $offer['type']; ?></span>
                                    <span class="badge bg-<?php echo $offer['property_status'] === 'Active' ? 'success' : 'secondary'; ?> ms-1">
                                        <?php echo $offer['property_status']; ?>
                                    </span>
                                </div>
                            </div>

                            <div class="col-md-8">
                                <!-- Offer Amount -->
                                <div class="offer-amount">
                                    Your Offer: <?php echo formatCurrency($offer['offer_amount']); ?>
                                    <?php
                                    $difference = $offer['offer_amount'] - $offer['price'];
                                    $percentage = ($difference / $offer['price']) * 100;
                                    if (abs($percentage) > 0.1): ?>
                                        <br>
                                        <span class="difference-badge badge bg-<?php echo $difference > 0 ? 'success' : ($difference < 0 ? 'warning' : 'info'); ?>">
                                            <?php echo $difference > 0 ? '+' : ''; ?><?php echo number_format($percentage, 1); ?>%
                                            (<?php echo $difference > 0 ? '+' : ''; ?><?php echo formatCurrency(abs($difference)); ?>)
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <div class="offer-details">
                                    <h5 class="mb-3">Offer Details</h5>

                                    <div class="detail-item">
                                        <span class="detail-label">Status:</span>
                                        <span class="detail-value">
                                            <span class="badge status-badge bg-<?php
                                                                                switch ($offer['status']) {
                                                                                    case 'Pending':
                                                                                        echo 'warning';
                                                                                        break;
                                                                                    case 'Accepted':
                                                                                        echo 'success';
                                                                                        break;
                                                                                    case 'Rejected':
                                                                                        echo 'danger';
                                                                                        break;
                                                                                    case 'Countered':
                                                                                        echo 'info';
                                                                                        break;
                                                                                    case 'Withdrawn':
                                                                                        echo 'secondary';
                                                                                        break;
                                                                                    case 'Expired':
                                                                                        echo 'dark';
                                                                                        break;
                                                                                    default:
                                                                                        echo 'light';
                                                                                }
                                                                                ?>">
                                                <?php echo $offer['status']; ?>
                                            </span>
                                        </span>
                                    </div>

                                    <div class="detail-item">
                                        <span class="detail-label">Financing:</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($offer['financing_type'] ?? 'Not specified'); ?></span>
                                    </div>

                                    <div class="detail-item">
                                        <span class="detail-label">Contingencies:</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($offer['contingencies'] ?? 'None'); ?></span>
                                    </div>

                                    <?php if ($offer['closing_date']): ?>
                                        <div class="detail-item">
                                            <span class="detail-label">Closing Date:</span>
                                            <span class="detail-value"><?php echo date('F j, Y', strtotime($offer['closing_date'])); ?></span>
                                        </div>
                                    <?php endif; ?>

                                    <div class="detail-item">
                                        <span class="detail-label">Agent:</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($offer['agent_name'] ?? 'Not assigned'); ?></span>
                                    </div>

                                    <?php if (!empty($offer['response_notes'])): ?>
                                        <div class="detail-item">
                                            <span class="detail-label">Agent Response:</span>
                                            <span class="detail-value"><?php echo htmlspecialchars($offer['response_notes']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <!-- Offer Timeline -->
                                <div class="timeline">
                                    <div class="timeline-item">
                                        <div class="timeline-date">
                                            <?php echo date('M j, Y g:i A', strtotime($offer['submitted_at'])); ?>
                                        </div>
                                        <div class="timeline-content">
                                            <strong>Offer Submitted</strong><br>
                                            Your offer was submitted to the listing agent.
                                        </div>
                                    </div>

                                    <?php if ($offer['responded_at']): ?>
                                        <div class="timeline-item">
                                            <div class="timeline-date">
                                                <?php echo date('M j, Y g:i A', strtotime($offer['responded_at'])); ?>
                                            </div>
                                            <div class="timeline-content">
                                                <strong>Offer <?php echo $offer['status']; ?></strong><br>
                                                The seller has responded to your offer.
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <!-- Action Buttons -->
                                <div class="btn-group w-100">
                                    <?php if ($offer['status'] === 'Pending'): ?>
                                        <form method="POST" style="display: inline;"
                                            onsubmit="return confirm('Are you sure you want to withdraw this offer? This action cannot be undone.');">
                                            <input type="hidden" name="offer_id" value="<?php echo $offer['offer_id']; ?>">
                                            <button type="submit" name="withdraw_offer" class="btn btn-outline-danger btn-action">
                                                <i class="fas fa-times"></i> Withdraw Offer
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <a href="property_details.php?id=<?php echo $offer['prop_id']; ?>" class="btn btn-outline-primary btn-action">
                                        <i class="fas fa-eye"></i> View Property
                                    </a>

                                    <?php if ($offer['agent_contact']): ?>
                                        <a href="tel:<?php echo htmlspecialchars($offer['agent_contact']); ?>" class="btn btn-outline-success btn-action">
                                            <i class="fas fa-phone"></i> Contact Agent
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($offer['status'] === 'Countered'): ?>
                                        <a href="submit_offer.php?id=<?php echo $offer['prop_id']; ?>" class="btn btn-warning btn-action">
                                            <i class="fas fa-handshake"></i> Make Counter Offer
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <!-- No Offers -->
            <div class="no-offers fade-in">
                <i class="fas fa-handshake"></i>
                <h3>No Offers Submitted</h3>
                <p class="text-muted">You haven't made any property offers yet.</p>
                <div class="mt-4">
                    <a href="properties.php" class="btn btn-primary me-2">
                        <i class="fas fa-search"></i> Browse Properties
                    </a>
                    <a href="index.php" class="btn btn-outline-secondary">
                        <i class="fas fa-home"></i> Back to Home
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Add animation to cards
        document.addEventListener('DOMContentLoaded', function() {
            const fadeElements = document.querySelectorAll('.fade-in');

            fadeElements.forEach((element, index) => {
                element.style.animationDelay = (index * 0.1) + 's';
            });
        });

        // Update offer status badges based on property status
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.offer-card').forEach(card => {
                const propertyStatus = card.querySelector('.property-status')?.textContent;
                const offerStatus = card.querySelector('.status-badge')?.textContent;

                if (propertyStatus === 'Sold' && offerStatus === 'Pending') {
                    const statusBadge = card.querySelector('.status-badge');
                    statusBadge.textContent = 'Property Sold';
                    statusBadge.className = 'badge status-badge bg-dark';
                }
            });
        });
    </script>
</body>

</html>