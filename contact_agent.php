<?php
// contact_agent.php - Form to contact an agent about a specific property
require_once 'config.php';
require_once 'functions.php';

// Check if a property ID and agent ID are provided
// Accept multiple parameter name variations for compatibility
$property_id = null;
if (isset($_GET['property_id']) && !empty($_GET['property_id'])) {
    $property_id = (int)$_GET['property_id'];
} elseif (isset($_GET['prop_id']) && !empty($_GET['prop_id'])) {
    $property_id = (int)$_GET['prop_id'];
} elseif (isset($_GET['id']) && !empty($_GET['id'])) {
    $property_id = (int)$_GET['id'];
}

$agent_id = null;
if (isset($_GET['agent_id']) && !empty($_GET['agent_id'])) {
    $agent_id = (int)$_GET['agent_id'];
}

$property = null;
$agent = null;
$message = '';
$error = '';

if (!$property_id || $property_id <= 0) {
    $error = "Missing property information. Please navigate from a property details page.";
} elseif (!$agent_id || $agent_id <= 0) {
    $error = "Missing agent information. Please navigate from a property details page.";
} else {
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
        
        // Build agent SELECT query dynamically
        $agentFields = ['name'];
        if (isset($agentColumns['contact'])) {
            $agentFields[] = 'contact';
        }
        
        // Fetch property details
        $stmt = $conn->prepare("SELECT address FROM property WHERE prop_id = ?");
        $stmt->bind_param("i", $property_id);
        $stmt->execute();
        $property = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        // Fetch agent details
        $agentSelect = implode(', ', $agentFields);
        $stmt = $conn->prepare("SELECT " . $agentSelect . " FROM agent WHERE agent_id = ?");
        $stmt->bind_param("i", $agent_id);
        $stmt->execute();
        $agent = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$property || !$agent) {
            $error = "The property or agent could not be found.";
        }
        
        $conn->close();
    } catch (Exception $e) {
        $error = "Database error: " . $e->getMessage();
        error_log("Contact agent error: " . $e->getMessage());
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error) {
    try {
        // Sanitize and validate inputs
        $sender_name = sanitizeInput($_POST['sender_name']);
        $sender_email = sanitizeInput($_POST['sender_email']);
        $contact_message = sanitizeInput($_POST['contact_message']);

        // In a real application, you would send an email here
        // For demonstration, we'll log it or save to a 'inquiries' table.
        // Assuming no inquiries table, we'll just show success.

        $message = "Your message has been successfully sent to Agent " . htmlspecialchars($agent['name']) . " regarding " . htmlspecialchars($property['address']) . ". They will contact you shortly.";
        // Clear form fields
        $_POST = [];
    } catch (Exception $e) {
        $error = "Submission failed: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Agent</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f7f9fc;
        }

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }

        .agent-info-card {
            background-color: #e0f7fa;
            border-left: 5px solid #00bcd4;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
        }
    </style>
</head>

<body>
    <?php // include 'includes/header.php'; 
    ?>

    <div class="container my-5">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="card p-4 p-md-5">
                    <h2 class="text-primary mb-4 fw-bold">
                        <i class="fas fa-headset me-2"></i> Contact Agent
                    </h2>

                    <?php if ($message): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i> <?php echo $message; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <?php if ($error): ?>
                        <div class="alert alert-danger" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i> <?php echo $error; ?>
                            <div class="mt-3">
                                <a href="properties.php" class="btn btn-primary">
                                    <i class="fas fa-home me-2"></i>Browse Properties
                                </a>
                                <a href="client_dashboard.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
                                </a>
                            </div>
                        </div>
                    <?php elseif ($property && $agent): ?>

                        <div class="agent-info-card">
                            <p class="mb-1"><strong>Property:</strong> <?php echo htmlspecialchars($property['address']); ?></p>
                            <p class="mb-0"><strong>Agent:</strong> <?php echo htmlspecialchars($agent['name']); ?></p>
                            <small class="text-muted">Direct Contact: <?php echo htmlspecialchars($agent['contact']); ?></small>
                        </div>

                        <form method="POST">
                            <input type="hidden" name="prop_id" value="<?php echo $property_id; ?>">
                            <input type="hidden" name="agent_id" value="<?php echo $agent_id; ?>">

                            <div class="mb-3">
                                <label for="sender_name" class="form-label">Your Full Name</label>
                                <input type="text" class="form-control" id="sender_name" name="sender_name" required value="<?php echo $_POST['sender_name'] ?? ''; ?>">
                            </div>
                            <div class="mb-3">
                                <label for="sender_email" class="form-label">Your Email</label>
                                <input type="email" class="form-control" id="sender_email" name="sender_email" required value="<?php echo $_POST['sender_email'] ?? ''; ?>">
                            </div>
                            <div class="mb-3">
                                <label for="contact_message" class="form-label">Your Message</label>
                                <textarea class="form-control" id="contact_message" name="contact_message" rows="5" required><?php echo $_POST['contact_message'] ?? 'I am interested in this property and would like to learn more.'; ?></textarea>
                            </div>

                            <button type="submit" class="btn btn-primary btn-lg w-100 mt-3">
                                Send Message <i class="fas fa-paper-plane ms-2"></i>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>