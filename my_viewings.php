<?php
// my_viewings.php - User's property viewings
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

    // Handle cancel viewing request
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_viewing'])) {
        $viewing_id = (int)$_POST['viewing_id'];

        $stmt = $conn->prepare("UPDATE property_viewings SET status = 'Cancelled' WHERE viewing_id = ? AND user_id = ?");
        $stmt->bind_param("ii", $viewing_id, $user_id);

        if ($stmt->execute()) {
            $message = "Viewing appointment cancelled successfully!";
        } else {
            $error = "Error cancelling viewing appointment.";
        }
    }

    // Handle reschedule viewing request
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reschedule_viewing'])) {
        $viewing_id = (int)$_POST['viewing_id'];
        $viewing_date = sanitizeInput($_POST['viewing_date']);
        $viewing_time = sanitizeInput($_POST['viewing_time']);

        $stmt = $conn->prepare("UPDATE property_viewings SET viewing_date = ?, viewing_time = ?, status = 'Rescheduled' WHERE viewing_id = ? AND user_id = ?");
        $stmt->bind_param("ssii", $viewing_date, $viewing_time, $viewing_id, $user_id);

        if ($stmt->execute()) {
            $message = "Viewing appointment rescheduled successfully!";
        } else {
            $error = "Error rescheduling viewing appointment.";
        }
    }

    // Get user's viewing appointments
    $stmt = $conn->prepare("
        SELECT pv.*, p.address, p.type, p.price, p.image_url, 
               a.name as agent_name, a.contact as agent_contact, a.email as agent_email
        FROM property_viewings pv
        JOIN property p ON pv.prop_id = p.prop_id
        LEFT JOIN agent a ON pv.agent_id = a.agent_id
        WHERE pv.user_id = ?
        ORDER BY pv.viewing_date DESC, pv.viewing_time DESC
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $viewings = $result->fetch_all(MYSQLI_ASSOC);

    $conn->close();
} catch (Exception $e) {
    $error = "Unable to load viewing appointments: " . $e->getMessage();
    $viewings = [];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Viewings - RealEstate Pro</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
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

        .viewings-container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 2rem;
        }

        .viewings-header {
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

        .viewing-card {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }

        .viewing-card:hover {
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

        .viewing-details {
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

        .btn-action {
            margin: 0.3rem;
            padding: 0.5rem 1rem;
        }

        .no-viewings {
            text-align: center;
            padding: 4rem 2rem;
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .no-viewings i {
            font-size: 4rem;
            color: #6c757d;
            margin-bottom: 1rem;
        }

        .reschedule-form {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1.5rem;
            margin-top: 1rem;
            display: none;
        }

        @media (max-width: 768px) {
            .viewings-container {
                padding: 0 1rem;
            }

            .page-title {
                font-size: 2rem;
            }

            .viewing-card {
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
                    <a href="my_offers.php" class="btn btn-outline-light btn-sm">
                        <i class="fas fa-handshake"></i> My Offers
                    </a>
                    <a href="logout.php" class="btn btn-outline-light btn-sm">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <div class="viewings-container">
        <!-- Header Section -->
        <header class="viewings-header fade-in">
            <h1 class="page-title">My Property Viewings</h1>
            <p class="lead text-muted">Manage your scheduled property viewing appointments</p>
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

        <!-- Viewings List -->
        <?php if (!empty($viewings)): ?>
            <div class="viewings-list">
                <?php foreach ($viewings as $index => $viewing): ?>
                    <div class="viewing-card fade-in" style="animation-delay: <?php echo $index * 0.1; ?>s;">
                        <div class="row">
                            <div class="col-md-4">
                                <img src="<?php echo getPropertyImage($viewing); ?>"
                                    alt="<?php echo htmlspecialchars($viewing['address']); ?>"
                                    class="property-image"
                                    onerror="this.src='https://images.unsplash.com/photo-1560518883-ce09059eeffa?w=400&h=300&fit=crop'">

                                <div class="property-price"><?php echo formatCurrency($viewing['price']); ?></div>
                                <div class="property-address"><?php echo htmlspecialchars($viewing['address']); ?></div>
                                <div class="property-type mb-3">
                                    <span class="badge bg-primary"><?php echo $viewing['type']; ?></span>
                                </div>
                            </div>

                            <div class="col-md-8">
                                <div class="viewing-details">
                                    <h5 class="mb-3">Viewing Appointment Details</h5>

                                    <div class="detail-item">
                                        <span class="detail-label">Status:</span>
                                        <span class="detail-value">
                                            <span class="badge status-badge bg-<?php
                                                                                switch ($viewing['status']) {
                                                                                    case 'Scheduled':
                                                                                        echo 'success';
                                                                                        break;
                                                                                    case 'Completed':
                                                                                        echo 'primary';
                                                                                        break;
                                                                                    case 'Cancelled':
                                                                                        echo 'danger';
                                                                                        break;
                                                                                    case 'Rescheduled':
                                                                                        echo 'warning';
                                                                                        break;
                                                                                    case 'No Show':
                                                                                        echo 'secondary';
                                                                                        break;
                                                                                    default:
                                                                                        echo 'info';
                                                                                }
                                                                                ?>">
                                                <?php echo $viewing['status']; ?>
                                            </span>
                                        </span>
                                    </div>

                                    <div class="detail-item">
                                        <span class="detail-label">Date:</span>
                                        <span class="detail-value"><?php echo date('F j, Y', strtotime($viewing['viewing_date'])); ?></span>
                                    </div>

                                    <div class="detail-item">
                                        <span class="detail-label">Time:</span>
                                        <span class="detail-value"><?php echo date('g:i A', strtotime($viewing['viewing_time'])); ?></span>
                                    </div>

                                    <div class="detail-item">
                                        <span class="detail-label">Agent:</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($viewing['agent_name'] ?? 'TBA'); ?></span>
                                    </div>

                                    <div class="detail-item">
                                        <span class="detail-label">Contact:</span>
                                        <span class="detail-value">
                                            <?php if ($viewing['agent_contact']): ?>
                                                <a href="tel:<?php echo htmlspecialchars($viewing['agent_contact']); ?>" class="text-decoration-none">
                                                    <i class="fas fa-phone me-1"></i><?php echo htmlspecialchars($viewing['agent_contact']); ?>
                                                </a>
                                            <?php else: ?>
                                                TBA
                                            <?php endif; ?>
                                        </span>
                                    </div>

                                    <?php if (!empty($viewing['notes'])): ?>
                                        <div class="detail-item">
                                            <span class="detail-label">Notes:</span>
                                            <span class="detail-value"><?php echo htmlspecialchars($viewing['notes']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <!-- Action Buttons -->
                                <div class="btn-group w-100">
                                    <?php if ($viewing['status'] === 'Scheduled' || $viewing['status'] === 'Rescheduled'): ?>
                                        <button type="button" class="btn btn-outline-warning btn-action"
                                            onclick="toggleRescheduleForm(<?php echo $viewing['viewing_id']; ?>)">
                                            <i class="fas fa-calendar-alt"></i> Reschedule
                                        </button>

                                        <form method="POST" style="display: inline;"
                                            onsubmit="return confirm('Are you sure you want to cancel this viewing appointment?');">
                                            <input type="hidden" name="viewing_id" value="<?php echo $viewing['viewing_id']; ?>">
                                            <button type="submit" name="cancel_viewing" class="btn btn-outline-danger btn-action">
                                                <i class="fas fa-times"></i> Cancel
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <a href="property_details.php?id=<?php echo $viewing['prop_id']; ?>" class="btn btn-outline-primary btn-action">
                                        <i class="fas fa-eye"></i> View Property
                                    </a>

                                    <?php if ($viewing['agent_contact']): ?>
                                        <a href="tel:<?php echo htmlspecialchars($viewing['agent_contact']); ?>" class="btn btn-outline-success btn-action">
                                            <i class="fas fa-phone"></i> Call Agent
                                        </a>
                                    <?php endif; ?>
                                </div>

                                <!-- Reschedule Form -->
                                <div id="rescheduleForm<?php echo $viewing['viewing_id']; ?>" class="reschedule-form">
                                    <h6 class="mb-3">Reschedule Viewing</h6>
                                    <form method="POST">
                                        <input type="hidden" name="viewing_id" value="<?php echo $viewing['viewing_id']; ?>">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label">New Date</label>
                                                <input type="date" class="form-control" name="viewing_date"
                                                    min="<?php echo date('Y-m-d'); ?>" required>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">New Time</label>
                                                <select class="form-select" name="viewing_time" required>
                                                    <option value="">Select Time</option>
                                                    <option value="09:00:00">9:00 AM</option>
                                                    <option value="10:00:00">10:00 AM</option>
                                                    <option value="11:00:00">11:00 AM</option>
                                                    <option value="12:00:00">12:00 PM</option>
                                                    <option value="13:00:00">1:00 PM</option>
                                                    <option value="14:00:00">2:00 PM</option>
                                                    <option value="15:00:00">3:00 PM</option>
                                                    <option value="16:00:00">4:00 PM</option>
                                                    <option value="17:00:00">5:00 PM</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="mt-3">
                                            <button type="submit" name="reschedule_viewing" class="btn btn-warning btn-sm">
                                                <i class="fas fa-calendar-check"></i> Confirm Reschedule
                                            </button>
                                            <button type="button" class="btn btn-secondary btn-sm"
                                                onclick="toggleRescheduleForm(<?php echo $viewing['viewing_id']; ?>)">
                                                Cancel
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <!-- No Viewings -->
            <div class="no-viewings fade-in">
                <i class="fas fa-calendar-times"></i>
                <h3>No Viewing Appointments</h3>
                <p class="text-muted">You haven't scheduled any property viewings yet.</p>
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
        function toggleRescheduleForm(viewingId) {
            const form = document.getElementById('rescheduleForm' + viewingId);
            form.style.display = form.style.display === 'none' || form.style.display === '' ? 'block' : 'none';
        }

        // Set minimum date for rescheduling to today
        document.querySelectorAll('input[name="viewing_date"]').forEach(input => {
            input.min = new Date().toISOString().split('T')[0];
        });

        // Add animation to cards
        document.addEventListener('DOMContentLoaded', function() {
            const fadeElements = document.querySelectorAll('.fade-in');

            fadeElements.forEach((element, index) => {
                element.style.animationDelay = (index * 0.1) + 's';
            });
        });
    </script>
</body>

</html>