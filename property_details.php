<?php
// property_details.php - Property details page
require_once 'config.php';
require_once 'functions.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$property_id = $_GET['id'] ?? 0;
$property = null;
$error = null;

try {
    $conn = getDBConnection();
    
    // Check which columns exist in the agent table
    $agentColumns = [];
    $colResult = $conn->query("SHOW COLUMNS FROM agent");
    if ($colResult) {
        while ($row = $colResult->fetch_assoc()) {
            $agentColumns[strtolower($row['Field'])] = $row['Field'];
        }
        $colResult->close();
    }
    
    // Build SELECT query dynamically based on available columns
    $agentFields = ['a.name as agent_name'];
    if (isset($agentColumns['email'])) {
        $agentFields[] = 'a.email as agent_email';
    }
    if (isset($agentColumns['contact'])) {
        $agentFields[] = 'a.contact as agent_contact';
    }
    
    $agentSelect = !empty($agentFields) ? ', ' . implode(', ', $agentFields) : '';
    
    // Fetch property details, including agent info
    $sql = "
        SELECT p.*" . $agentSelect . "
        FROM property p 
        LEFT JOIN agent a ON p.agent_id = a.agent_id 
        WHERE p.prop_id = ?
    ";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $property_id);
    $stmt->execute();
    $property = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$property) {
        throw new Exception("Property not found.");
    }
    
    // If agent_email doesn't exist but agent_contact does, try to extract email from contact
    if (empty($property['agent_email']) && !empty($property['agent_contact'])) {
        $contact = $property['agent_contact'];
        // Try to extract email from contact field (format: "email, phone" or just "email")
        if (filter_var($contact, FILTER_VALIDATE_EMAIL)) {
            $property['agent_email'] = $contact;
        } else {
            // Try to find email in comma-separated contact string
            $parts = explode(',', $contact);
            foreach ($parts as $part) {
                $part = trim($part);
                if (filter_var($part, FILTER_VALIDATE_EMAIL)) {
                    $property['agent_email'] = $part;
                    break;
                }
            }
        }
    }
    
    $conn->close();
} catch (Exception $e) {
    $error = $e->getMessage();
    error_log("Property details error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($property['address'] ?? 'Property Details'); ?> - RealEstate Pro</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .property-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 2rem 0;
            margin-bottom: 2rem;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
        }

        .property-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 2rem;
        }

        .property-card {
            background: white;
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
        }

        .property-image-large {
            width: 100%;
            max-height: 500px;
            object-fit: cover;
            border-radius: 15px;
            margin-bottom: 2rem;
        }

        .property-price {
            font-size: 2.5rem;
            font-weight: bold;
            color: #27ae60;
            margin-bottom: 1rem;
        }

        .property-address {
            font-size: 1.5rem;
            color: #2c3e50;
            margin-bottom: 1.5rem;
            font-weight: 600;
        }

        .info-table {
            width: 100%;
            border-collapse: collapse;
        }

        .info-table th,
        .info-table td {
            padding: 1rem;
            border-bottom: 1px solid #ecf0f1;
            text-align: left;
        }

        .info-table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #2c3e50;
            width: 200px;
        }

        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
        }

        .btn-action {
            padding: 0.8rem 2rem;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-block;
            margin-right: 1rem;
            margin-top: 1rem;
        }

        .btn-primary-action {
            background: #3498db;
            color: white;
        }

        .btn-primary-action:hover {
            background: #2980b9;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(52, 152, 219, 0.4);
        }

        .btn-success-action {
            background: #27ae60;
            color: white;
        }

        .btn-success-action:hover {
            background: #229954;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(39, 174, 96, 0.4);
        }

        .btn-outline-action {
            background: transparent;
            border: 2px solid #3498db;
            color: #3498db;
        }

        .btn-outline-action:hover {
            background: #3498db;
            color: white;
        }

        .agent-card {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 1.5rem;
            margin-top: 2rem;
        }

        .feature-icon {
            width: 50px;
            height: 50px;
            background: #3498db;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            margin-bottom: 1rem;
        }
    </style>
</head>

<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark" style="background: rgba(52, 152, 219, 0.95);">
        <div class="container-fluid">
            <a class="navbar-brand" href="properties.php">
                <i class="fas fa-home"></i> RealEstate Pro
            </a>
            <div class="d-flex align-items-center">
                <?php if (isset($_SESSION['logged_in']) && $_SESSION['role'] === 'client'): ?>
                    <a href="client_dashboard.php" class="btn btn-outline-light btn-sm me-2">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </a>
                <?php endif; ?>
                <a href="properties.php" class="btn btn-outline-light btn-sm">
                    <i class="fas fa-arrow-left"></i> Back to Properties
                </a>
            </div>
        </div>
    </nav>

    <div class="property-container">
        <?php if ($error): ?>
            <div class="property-card">
                <div class="alert alert-danger">
                    <h4><i class="fas fa-exclamation-triangle"></i> Error</h4>
                    <p><?php echo htmlspecialchars($error); ?></p>
                    <a href="properties.php" class="btn btn-primary">← Back to Properties</a>
                </div>
            </div>
        <?php elseif (isset($property)): ?>
            <!-- Property Image -->
            <div class="property-card">
                <?php 
                $imageSrc = 'https://images.unsplash.com/photo-1560518883-ce09059eeffa?w=800&h=500&fit=crop';
                if (!empty($property['image_url'])) {
                    $imagePath = 'uploads/' . htmlspecialchars($property['image_url']);
                    if (file_exists($imagePath)) {
                        $imageSrc = $imagePath;
                    }
                }
                ?>
                <img src="<?php echo $imageSrc; ?>" 
                     alt="<?php echo htmlspecialchars($property['address']); ?>" 
                     class="property-image-large"
                     onerror="this.src='https://images.unsplash.com/photo-1560518883-ce09059eeffa?w=800&h=500&fit=crop';">
            </div>

            <!-- Property Details -->
            <div class="property-card">
                <div class="property-price"><?php echo formatCurrency($property['price'] ?? 0, 2); ?></div>
                <div class="property-address"><?php echo htmlspecialchars($property['address'] ?? 'N/A'); ?></div>
                
                <?php 
                $city = $property['city'] ?? '';
                $state = $property['state'] ?? '';
                $zip_code = $property['zip_code'] ?? '';
                $location = trim("$city, $state $zip_code", ' ,');
                if (!empty($location)): 
                ?>
                    <p class="text-muted mb-4"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($location); ?></p>
                <?php endif; ?>

                <!-- Property Features -->
                <div class="row mb-4">
                    <?php if (!empty($property['bedrooms']) && $property['bedrooms'] > 0): ?>
                        <div class="col-md-3 col-6 text-center mb-3">
                            <div class="feature-icon">
                                <i class="fas fa-bed"></i>
                            </div>
                            <h5><?php echo $property['bedrooms']; ?></h5>
                            <p class="text-muted">Bedrooms</p>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($property['bathrooms']) && $property['bathrooms'] > 0): ?>
                        <div class="col-md-3 col-6 text-center mb-3">
                            <div class="feature-icon">
                                <i class="fas fa-bath"></i>
                            </div>
                            <h5><?php echo $property['bathrooms']; ?></h5>
                            <p class="text-muted">Bathrooms</p>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($property['square_feet']) && $property['square_feet'] > 0): ?>
                        <div class="col-md-3 col-6 text-center mb-3">
                            <div class="feature-icon">
                                <i class="fas fa-ruler-combined"></i>
                            </div>
                            <h5><?php echo number_format($property['square_feet']); ?></h5>
                            <p class="text-muted">Square Feet</p>
                        </div>
                    <?php endif; ?>
                    
                    <div class="col-md-3 col-6 text-center mb-3">
                        <div class="feature-icon">
                            <i class="fas fa-tag"></i>
                        </div>
                        <h5><?php echo htmlspecialchars($property['type'] ?? 'N/A'); ?></h5>
                        <p class="text-muted">Type</p>
                    </div>
                </div>

                <!-- Property Information Table -->
                <h4 class="mb-3"><i class="fas fa-info-circle"></i> Property Information</h4>
                <table class="info-table mb-4">
                    <tr>
                        <th>Property ID:</th>
                        <td>#<?php echo $property['prop_id'] ?? 'N/A'; ?></td>
                    </tr>
                    <tr>
                        <th>Status:</th>
                        <td>
                            <span class="status-badge bg-<?php
                                switch ($property['status'] ?? '') {
                                    case 'Active':
                                        echo 'success';
                                        break;
                                    case 'Sold':
                                        echo 'danger';
                                        break;
                                    case 'Pending':
                                        echo 'warning';
                                        break;
                                    case 'Rented':
                                        echo 'info';
                                        break;
                                    default:
                                        echo 'secondary';
                                }
                            ?> text-white">
                                <?php echo htmlspecialchars($property['status'] ?? 'Unknown'); ?>
                            </span>
                        </td>
                    </tr>
                    <?php 
                    $listingDate = $property['listing_date'] ?? null;
                    if (!empty($listingDate) && $listingDate !== '0000-00-00' && $listingDate !== '0000-00-00 00:00:00'): 
                    ?>
                    <tr>
                        <th>Listed Date:</th>
                        <td><?php echo date('F j, Y', strtotime($listingDate)); ?></td>
                    </tr>
                    <?php endif; ?>
                    <?php if (!empty($property['description'])): ?>
                    <tr>
                        <th>Description:</th>
                        <td><?php echo nl2br(htmlspecialchars($property['description'])); ?></td>
                    </tr>
                    <?php endif; ?>
                </table>

                <!-- Agent Information -->
                <?php if (!empty($property['agent_name'])): ?>
                <div class="agent-card">
                    <h5 class="mb-3"><i class="fas fa-user-tie"></i> Listing Agent</h5>
                    <p class="mb-2"><strong><?php echo htmlspecialchars($property['agent_name']); ?></strong></p>
                    <?php if (!empty($property['agent_contact'])): ?>
                        <p class="mb-1"><i class="fas fa-phone"></i> <?php echo htmlspecialchars($property['agent_contact']); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($property['agent_email'])): ?>
                        <p class="mb-0"><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($property['agent_email']); ?></p>
                    <?php elseif (!empty($property['agent_contact'])): ?>
                        <?php 
                        // Try to extract email from contact if email field doesn't exist
                        $contact = $property['agent_contact'];
                        $emailFound = false;
                        if (filter_var($contact, FILTER_VALIDATE_EMAIL)) {
                            $emailFound = true;
                            echo '<p class="mb-0"><i class="fas fa-envelope"></i> ' . htmlspecialchars($contact) . '</p>';
                        } else {
                            // Check if contact contains an email
                            $parts = explode(',', $contact);
                            foreach ($parts as $part) {
                                $part = trim($part);
                                if (filter_var($part, FILTER_VALIDATE_EMAIL)) {
                                    $emailFound = true;
                                    echo '<p class="mb-0"><i class="fas fa-envelope"></i> ' . htmlspecialchars($part) . '</p>';
                                    break;
                                }
                            }
                        }
                        ?>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- Action Buttons -->
                <div class="mt-4">
                    <?php if (isset($_SESSION['logged_in']) && $_SESSION['role'] === 'client'): ?>
                        <a href="submit_offer.php?id=<?php echo htmlspecialchars($property_id); ?>" class="btn-action btn-success-action">
                            <i class="fas fa-hand-holding-usd"></i> Submit an Offer
                        </a>
                        <a href="schedule_viewing.php?property_id=<?php echo htmlspecialchars($property_id); ?>" class="btn-action btn-primary-action">
                            <i class="fas fa-calendar-check"></i> Schedule Viewing
                        </a>
                        <?php if (!empty($property['agent_id'])): ?>
                            <a href="contact_agent.php?agent_id=<?php echo $property['agent_id']; ?>&property_id=<?php echo $property_id; ?>" class="btn-action btn-outline-action">
                                <i class="fas fa-phone"></i> Contact Agent
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <a href="login.php" class="btn-action btn-primary-action">
                            <i class="fas fa-sign-in-alt"></i> Login to Make an Offer
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>
