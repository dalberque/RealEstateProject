<?php
// submit_offer.php - Property offer submission page
require_once 'config.php';
require_once 'functions.php';

// Initialize variables
$error = '';
$success = '';
$property = null;
$agent = null;

// Check if property ID is provided - accept multiple parameter name variations
$property_id = null;
if (isset($_GET['id']) && !empty($_GET['id'])) {
    $property_id = (int)$_GET['id'];
} elseif (isset($_GET['property_id']) && !empty($_GET['property_id'])) {
    $property_id = (int)$_GET['property_id'];
} elseif (isset($_GET['prop_id']) && !empty($_GET['prop_id'])) {
    $property_id = (int)$_GET['prop_id'];
} elseif (isset($_GET['property']) && !empty($_GET['property'])) {
    $property_id = (int)$_GET['property'];
}

if (!$property_id) {
    header('Location: properties.php');
    exit();
}

// Get property details
try {
    /** @var mysqli $conn */
    $conn = getDBConnection();
    if (!$conn) {
        throw new Exception("Database connection failed");
    }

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

    $sql = "
        SELECT p.*" . $agentSelect . "
        FROM property p 
        LEFT JOIN agent a ON p.agent_id = a.agent_id 
        WHERE p.prop_id = ? AND (p.status = 'Active' OR p.status = 'For Sale' OR p.status IS NULL OR p.status = '')
    ";
    
    // If no properties found with status filter, try without status filter
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $property_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $property = $result->fetch_assoc();
    $stmt->close();

    if (!$property) {
        // Try without status filter
        $sql = "
            SELECT p.*" . $agentSelect . "
            FROM property p 
            LEFT JOIN agent a ON p.agent_id = a.agent_id 
            WHERE p.prop_id = ?
        ";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $property_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $property = $result->fetch_assoc();
        $stmt->close();
        
        if (!$property) {
            $error = "Property not found or no longer available.";
        }
    }

    // Don't close connection here - we might need it for POST request
    // The connection will be closed automatically at the end of the script
} catch (Exception $e) {
    $error = "Unable to load property details: " . $e->getMessage();
    error_log("Submit offer property fetch error: " . $e->getMessage());
    // Reset connection on error so we can get a fresh one later
    if (isset($conn) && $conn) {
        try {
            $conn->close();
        } catch (Exception $closeException) {
            // Ignore close errors
        }
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize input data
    $buyer_name = sanitizeInput($_POST['buyer_name'] ?? '');
    $buyer_email = sanitizeInput($_POST['buyer_email'] ?? '');
    $buyer_phone = sanitizeInput($_POST['buyer_phone'] ?? '');
    $offer_amount = (float)($_POST['offer_amount'] ?? 0);
    $financing_type = sanitizeInput($_POST['financing_type'] ?? '');
    $contingencies = sanitizeInput($_POST['contingencies'] ?? '');
    $closing_date = sanitizeInput($_POST['closing_date'] ?? '');
    $message = sanitizeInput($_POST['message'] ?? '');

    // Validate required fields
    if (empty($buyer_name) || empty($buyer_email) || empty($buyer_phone) || $offer_amount <= 0) {
        $error = "Please fill in all required fields.";
    } elseif (!filter_var($buyer_email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (!empty($property['price']) && $property['price'] > 0) {
        // Only validate against property price if it exists
        if ($offer_amount < ($property['price'] * 0.5)) {
            $error = "Offer amount seems too low. Please enter a reasonable offer.";
        } elseif ($offer_amount > ($property['price'] * 2)) {
            $error = "Offer amount seems too high. Please enter a reasonable offer.";
        }
    }
    
    // If no validation errors, proceed to save
    if (empty($error)) {
        // Save offer to database
        try {
            // Get a fresh connection for the POST request
            // Don't reuse the connection from property fetch as it might be closed
            /** @var mysqli $conn */
            $conn = getDBConnection();
            if (!$conn) {
                throw new Exception("Database connection failed");
            }
            
            // Check if connection has errors
            if ($conn->connect_error) {
                throw new Exception("Database connection error: " . $conn->connect_error);
            }

            // Check if offer_id has AUTO_INCREMENT
            $checkAutoIncrement = $conn->query("SHOW COLUMNS FROM property_offers WHERE Field = 'offer_id' AND Extra LIKE '%auto_increment%'");
            $hasAutoIncrement = ($checkAutoIncrement && $checkAutoIncrement->num_rows > 0);
            if ($checkAutoIncrement) {
                $checkAutoIncrement->close();
            }
            
            if ($hasAutoIncrement) {
                // offer_id has AUTO_INCREMENT, don't include it in INSERT
                $stmt = $conn->prepare("
                    INSERT INTO property_offers 
                    (prop_id, buyer_name, buyer_email, buyer_phone, offer_amount, financing_type, contingencies, closing_date, message, status, submitted_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', NOW())
                ");
            } else {
                // offer_id doesn't have AUTO_INCREMENT, get next ID manually
                $maxIdResult = $conn->query("SELECT COALESCE(MAX(offer_id), 0) + 1 AS next_id FROM property_offers");
                if ($maxIdResult) {
                    $maxRow = $maxIdResult->fetch_assoc();
                    $nextOfferId = $maxRow['next_id'];
                    $maxIdResult->close();
                } else {
                    $nextOfferId = 1; // Fallback to 1 if query fails
                }
                
                $stmt = $conn->prepare("
                    INSERT INTO property_offers 
                    (offer_id, prop_id, buyer_name, buyer_email, buyer_phone, offer_amount, financing_type, contingencies, closing_date, message, status, submitted_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', NOW())
                ");
            }
            
            if (!$stmt) {
                throw new Exception("Failed to prepare statement: " . $conn->error);
            }

            // Handle empty strings for optional fields
            $financing_type = !empty($financing_type) ? $financing_type : null;
            $contingencies = !empty($contingencies) ? $contingencies : null;
            $closing_date = !empty($closing_date) ? $closing_date : null;
            $message = !empty($message) ? $message : null;

            if ($hasAutoIncrement) {
                $stmt->bind_param(
                    "isssdssss",
                    $property_id,
                    $buyer_name,
                    $buyer_email,
                    $buyer_phone,
                    $offer_amount,
                    $financing_type,
                    $contingencies,
                    $closing_date,
                    $message
                );
            } else {
                $stmt->bind_param(
                    "iisssdssss",
                    $nextOfferId,
                    $property_id,
                    $buyer_name,
                    $buyer_email,
                    $buyer_phone,
                    $offer_amount,
                    $financing_type,
                    $contingencies,
                    $closing_date,
                    $message
                );
            }

            if ($stmt->execute()) {
                $success = "Your offer has been submitted successfully! The listing agent will contact you shortly.";

                // Send email notification to agent (in a real application)
                sendOfferNotification($property, [
                    'buyer_name' => $buyer_name,
                    'buyer_email' => $buyer_email,
                    'buyer_phone' => $buyer_phone,
                    'offer_amount' => $offer_amount,
                    'financing_type' => $financing_type,
                    'contingencies' => $contingencies,
                    'closing_date' => $closing_date,
                    'message' => $message
                ]);

                // Clear form data
                $_POST = [];
            } else {
                $error = "There was an error submitting your offer: " . (isset($stmt) ? $stmt->error : "Unknown error");
                error_log("Offer submission failed: " . (isset($stmt) ? $stmt->error : "Unknown error"));
            }
            
            if (isset($stmt)) {
                $stmt->close();
            }
            // Don't close connection here - let it be reused or closed automatically at script end
        } catch (Exception $e) {
            $error = "Error submitting offer: " . $e->getMessage();
            error_log("Submit offer error: " . $e->getMessage());
            if (isset($conn) && $conn && $conn->error) {
                error_log("MySQL error: " . $conn->error);
            }
        } catch (Error $e) {
            $error = "Fatal error submitting offer: " . $e->getMessage();
            error_log("Submit offer fatal error: " . $e->getMessage());
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit Offer - RealEstate Pro</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #3498db;
            --secondary-color: #2c3e50;
            --accent-color: #e74c3c;
            --light-bg: #f8f9fa;
            --dark-text: #2c3e50;
            --light-text: #7f8c8d;
        }

        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .offer-container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 2rem;
        }

        .offer-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 3rem 0;
            margin-bottom: 3rem;
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
        }

        .page-title {
            font-size: 2.5rem;
            color: var(--secondary-color);
            margin-bottom: 1rem;
            font-weight: 700;
            text-align: center;
        }

        .property-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .property-image {
            width: 100%;
            height: 200px;
            object-fit: cover;
        }

        .property-info {
            padding: 1.5rem;
        }

        .property-price {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--accent-color);
            margin-bottom: 0.5rem;
        }

        .property-address {
            font-size: 1.1rem;
            color: var(--secondary-color);
            margin-bottom: 0.5rem;
            font-weight: 600;
        }

        .offer-form-section {
            background: white;
            border-radius: 20px;
            padding: 3rem;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            margin-bottom: 3rem;
        }

        .section-title {
            font-size: 1.8rem;
            color: var(--secondary-color);
            margin-bottom: 2rem;
            font-weight: 600;
            text-align: center;
        }

        .form-label {
            font-weight: 600;
            color: var(--secondary-color);
            margin-bottom: 0.5rem;
        }

        .required::after {
            content: " *";
            color: var(--accent-color);
        }

        .form-control,
        .form-select {
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 0.75rem 1rem;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(52, 152, 219, 0.25);
        }

        .btn-submit {
            background: var(--primary-color);
            color: white;
            border: none;
            padding: 1rem 2rem;
            border-radius: 10px;
            font-size: 1.1rem;
            font-weight: 600;
            transition: all 0.3s ease;
            width: 100%;
        }

        .btn-submit:hover {
            background: #2980b9;
            transform: translateY(-2px);
        }

        .btn-back {
            background: transparent;
            border: 2px solid var(--primary-color);
            color: var(--primary-color);
            padding: 0.75rem 1.5rem;
            border-radius: 10px;
            text-decoration: none;
            text-align: center;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-block;
            margin-right: 1rem;
        }

        .btn-back:hover {
            background: var(--primary-color);
            color: white;
        }

        .offer-summary {
            background: var(--light-bg);
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .summary-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 1rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #dee2e6;
        }

        .summary-label {
            font-weight: 600;
            color: var(--secondary-color);
        }

        .summary-value {
            color: var(--dark-text);
            font-weight: 500;
        }

        .offer-notes {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .notes-title {
            font-weight: 600;
            color: #856404;
            margin-bottom: 0.5rem;
        }

        .alert {
            border-radius: 10px;
            border: none;
            padding: 1rem 1.5rem;
        }

        .alert-success {
            background: #d1f2eb;
            color: #155724;
        }

        .alert-danger {
            background: #f8d7da;
            color: #721c24;
        }

        @media (max-width: 768px) {
            .offer-container {
                padding: 0 1rem;
            }

            .offer-form-section {
                padding: 2rem 1.5rem;
            }

            .page-title {
                font-size: 2rem;
            }

            .property-image {
                height: 150px;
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
    <div class="offer-container">
        <!-- Header Section -->
        <header class="offer-header text-center fade-in">
            <h1 class="page-title">Submit Your Offer</h1>
            <p class="lead text-muted">Make an offer on this beautiful property</p>
        </header>

        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show fade-in" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <?php echo htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show fade-in" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo htmlspecialchars($success); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($property && !$success): ?>
            <!-- Property Summary -->
            <div class="property-card fade-in">
                <div class="row g-0">
                    <div class="col-md-4">
                        <?php 
                        $imageSrc = 'https://images.unsplash.com/photo-1560518883-ce09059eeffa?w=400&h=300&fit=crop';
                        if (!empty($property['image_url'])) {
                            $imagePath = 'uploads/' . htmlspecialchars($property['image_url']);
                            if (file_exists($imagePath)) {
                                $imageSrc = $imagePath;
                            }
                        }
                        ?>
                        <img src="<?php echo $imageSrc; ?>"
                            alt="<?php echo htmlspecialchars($property['address']); ?>"
                            class="property-image"
                            onerror="this.src='https://images.unsplash.com/photo-1560518883-ce09059eeffa?w=400&h=300&fit=crop'">
                    </div>
                    <div class="col-md-8">
                        <div class="property-info">
                            <div class="property-price"><?php echo formatCurrency($property['price']); ?></div>
                            <div class="property-address"><?php echo htmlspecialchars($property['address']); ?></div>
                            <div class="property-type mb-3">
                                <span class="badge bg-primary"><?php echo htmlspecialchars($property['type'] ?? 'N/A'); ?></span>
                                <?php 
                                $listingDate = $property['listing_date'] ?? null;
                                if (!empty($listingDate) && $listingDate !== '0000-00-00' && $listingDate !== '0000-00-00 00:00:00'): 
                                ?>
                                    <span class="text-muted ms-2">Listed: <?php echo date('M j, Y', strtotime($listingDate)); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="property-features">
                                <?php if (!empty($property['bedrooms']) && $property['bedrooms'] > 0): ?>
                                    <span class="me-3"><i class="fas fa-bed"></i> <?php echo $property['bedrooms']; ?> beds</span>
                                <?php endif; ?>
                                <?php if (!empty($property['bathrooms']) && $property['bathrooms'] > 0): ?>
                                    <span class="me-3"><i class="fas fa-bath"></i> <?php echo $property['bathrooms']; ?> baths</span>
                                <?php endif; ?>
                                <?php if (!empty($property['square_feet']) && $property['square_feet'] > 0): ?>
                                    <span><i class="fas fa-ruler-combined"></i> <?php echo number_format($property['square_feet']); ?> sqft</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Offer Form -->
            <div class="offer-form-section fade-in">
                <h2 class="section-title">Offer Details</h2>

                <form method="POST" action="">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="buyer_name" class="form-label required">Full Name</label>
                                <input type="text" class="form-control" id="buyer_name" name="buyer_name"
                                    value="<?php echo htmlspecialchars($_POST['buyer_name'] ?? ''); ?>"
                                    required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="buyer_email" class="form-label required">Email Address</label>
                                <input type="email" class="form-control" id="buyer_email" name="buyer_email"
                                    value="<?php echo htmlspecialchars($_POST['buyer_email'] ?? ''); ?>"
                                    required>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="buyer_phone" class="form-label required">Phone Number</label>
                                <input type="tel" class="form-control" id="buyer_phone" name="buyer_phone"
                                    value="<?php echo htmlspecialchars($_POST['buyer_phone'] ?? ''); ?>"
                                    required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="offer_amount" class="form-label required">Offer Amount ($)</label>
                                <input type="number" class="form-control" id="offer_amount" name="offer_amount"
                                    value="<?php echo htmlspecialchars($_POST['offer_amount'] ?? ''); ?>"
                                    min="1" step="1000"
                                    required>
                                <div class="form-text">List price: <?php echo formatCurrency($property['price']); ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="financing_type" class="form-label">Financing Type</label>
                                <select class="form-select" id="financing_type" name="financing_type">
                                    <option value="">Select financing type</option>
                                    <option value="Cash" <?php echo ($_POST['financing_type'] ?? '') == 'Cash' ? 'selected' : ''; ?>>Cash</option>
                                    <option value="Conventional Loan" <?php echo ($_POST['financing_type'] ?? '') == 'Conventional Loan' ? 'selected' : ''; ?>>Conventional Loan</option>
                                    <option value="FHA Loan" <?php echo ($_POST['financing_type'] ?? '') == 'FHA Loan' ? 'selected' : ''; ?>>FHA Loan</option>
                                    <option value="VA Loan" <?php echo ($_POST['financing_type'] ?? '') == 'VA Loan' ? 'selected' : ''; ?>>VA Loan</option>
                                    <option value="Other" <?php echo ($_POST['financing_type'] ?? '') == 'Other' ? 'selected' : ''; ?>>Other</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="closing_date" class="form-label">Desired Closing Date</label>
                                <input type="date" class="form-control" id="closing_date" name="closing_date"
                                    value="<?php echo htmlspecialchars($_POST['closing_date'] ?? ''); ?>"
                                    min="<?php echo date('Y-m-d', strtotime('+1 week')); ?>">
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="contingencies" class="form-label">Contingencies</label>
                        <select class="form-select" id="contingencies" name="contingencies">
                            <option value="">Select contingencies</option>
                            <option value="Inspection" <?php echo ($_POST['contingencies'] ?? '') == 'Inspection' ? 'selected' : ''; ?>>Inspection</option>
                            <option value="Financing" <?php echo ($_POST['contingencies'] ?? '') == 'Financing' ? 'selected' : ''; ?>>Financing</option>
                            <option value="Appraisal" <?php echo ($_POST['contingencies'] ?? '') == 'Appraisal' ? 'selected' : ''; ?>>Appraisal</option>
                            <option value="Inspection and Financing" <?php echo ($_POST['contingencies'] ?? '') == 'Inspection and Financing' ? 'selected' : ''; ?>>Inspection and Financing</option>
                            <option value="None" <?php echo ($_POST['contingencies'] ?? '') == 'None' ? 'selected' : ''; ?>>None</option>
                        </select>
                    </div>

                    <div class="mb-4">
                        <label for="message" class="form-label">Additional Message to Seller</label>
                        <textarea class="form-control" id="message" name="message" rows="4"
                            placeholder="Tell the seller why you love their property or any special circumstances..."><?php echo htmlspecialchars($_POST['message'] ?? ''); ?></textarea>
                    </div>

                    <!-- Offer Summary -->
                    <div class="offer-summary">
                        <h5 class="mb-3"><i class="fas fa-file-contract me-2"></i>Offer Summary</h5>
                        <div class="summary-item">
                            <span class="summary-label">Property:</span>
                            <span class="summary-value"><?php echo htmlspecialchars($property['address']); ?></span>
                        </div>
                        <div class="summary-item">
                            <span class="summary-label">List Price:</span>
                            <span class="summary-value"><?php echo formatCurrency($property['price']); ?></span>
                        </div>
                        <div class="summary-item">
                            <span class="summary-label">Your Offer:</span>
                            <span class="summary-value" id="offerSummary">$0</span>
                        </div>
                        <div class="summary-item">
                            <span class="summary-label">Listing Agent:</span>
                            <span class="summary-value"><?php echo htmlspecialchars($property['agent_name'] ?? 'Unassigned'); ?></span>
                        </div>
                    </div>

                    <!-- Important Notes -->
                    <div class="offer-notes">
                        <h6 class="notes-title"><i class="fas fa-info-circle me-2"></i>Important Information</h6>
                        <p class="mb-2">• This offer is not legally binding until accepted by the seller and a formal contract is signed.</p>
                        <p class="mb-2">• The listing agent will contact you within 24-48 hours to discuss your offer.</p>
                        <p class="mb-0">• You may be asked to provide proof of funds or pre-approval letter.</p>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mt-4">
                        <a href="property_details.php?id=<?php echo $property_id; ?>" class="btn-back">
                            <i class="fas fa-arrow-left me-2"></i>Back to Property
                        </a>
                        <button type="submit" class="btn-submit">
                            <i class="fas fa-paper-plane me-2"></i>Submit Offer
                        </button>
                    </div>
                </form>
            </div>
        <?php elseif (!$property && !$success): ?>
            <!-- Property Not Found -->
            <div class="text-center fade-in">
                <div class="alert alert-warning">
                    <i class="fas fa-home fa-3x mb-3 text-warning"></i>
                    <h3>Property Not Found</h3>
                    <p>The property you're looking for is no longer available or doesn't exist.</p>
                    <a href="properties.php" class="btn btn-primary">
                        <i class="fas fa-arrow-left me-2"></i>Browse Available Properties
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Update offer summary in real-time
        document.getElementById('offer_amount').addEventListener('input', function() {
            const offerAmount = this.value;
            const formattedAmount = new Intl.NumberFormat('en-US').format(offerAmount);
            document.getElementById('offerSummary').textContent = '$' + formattedAmount;
        });

        // Set minimum date for closing date (1 week from today)
        const closingDateInput = document.getElementById('closing_date');
        const nextWeek = new Date();
        nextWeek.setDate(nextWeek.getDate() + 7);
        closingDateInput.min = nextWeek.toISOString().split('T')[0];

        // Add animation to form elements
        document.addEventListener('DOMContentLoaded', function() {
            const fadeElements = document.querySelectorAll('.fade-in');

            fadeElements.forEach((element, index) => {
                element.style.animationDelay = (index * 0.1) + 's';
            });
        });

        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const offerAmount = parseFloat(document.getElementById('offer_amount').value);
            const listPrice = <?php echo $property['price'] ?? 0; ?>;

            if (offerAmount < (listPrice * 0.5)) {
                if (!confirm('Your offer is significantly below the list price. Are you sure you want to submit this offer?')) {
                    e.preventDefault();
                }
            }

            if (offerAmount > (listPrice * 2)) {
                if (!confirm('Your offer is significantly above the list price. Are you sure you want to submit this offer?')) {
                    e.preventDefault();
                }
            }
        });
    </script>
</body>

</html>

<?php
// Helper function to send email notification (placeholder for real implementation)
function sendOfferNotification($property, $offerData)
{
    // In a real application, you would send an email to the agent
    // This is a placeholder implementation

    // Get agent email - check if it exists, otherwise use contact or skip
    $agentEmail = $property['agent_email'] ?? null;
    
    // If no email, try to extract from contact field
    if (empty($agentEmail) && !empty($property['agent_contact'])) {
        // Try to extract email from contact field (format: "email, phone" or just "email")
        $contact = $property['agent_contact'];
        if (filter_var($contact, FILTER_VALIDATE_EMAIL)) {
            $agentEmail = $contact;
        } else {
            // Try to find email in comma-separated contact string
            $parts = explode(',', $contact);
            foreach ($parts as $part) {
                $part = trim($part);
                if (filter_var($part, FILTER_VALIDATE_EMAIL)) {
                    $agentEmail = $part;
                    break;
                }
            }
        }
    }
    
    if (empty($agentEmail)) {
        error_log("Offer notification: No agent email found for property ID " . ($property['prop_id'] ?? 'unknown'));
        return; // Can't send email without an address
    }

    $subject = "New Offer Received for " . ($property['address'] ?? 'Property');
    $message = "
    New Offer Received
    
    Property: " . ($property['address'] ?? 'N/A') . "
    List Price: " . formatCurrency($property['price'] ?? 0) . "
    
    Offer Details:
    - Buyer: {$offerData['buyer_name']}
    - Email: {$offerData['buyer_email']}
    - Phone: {$offerData['buyer_phone']}
    - Offer Amount: " . formatCurrency($offerData['offer_amount']) . "
    - Financing: " . ($offerData['financing_type'] ?? 'Not specified') . "
    - Contingencies: " . ($offerData['contingencies'] ?? 'Not specified') . "
    - Closing Date: " . ($offerData['closing_date'] ?? 'Not specified') . "
    
    Message from Buyer:
    " . ($offerData['message'] ?? 'No message provided') . "
    
    Please log in to the system to review this offer.
    ";

    // In production, use PHPMailer or similar library
    // mail($agentEmail, $subject, $message);

    error_log("Offer notification would be sent to: " . $agentEmail);
}
?>