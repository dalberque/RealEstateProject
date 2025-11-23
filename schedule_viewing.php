<?php
// schedule_viewing.php - Form for clients to schedule a property viewing
require_once 'config.php';
require_once 'functions.php';

// Accept both 'property_id' and 'prop_id' for compatibility
$property_id = null;
if (isset($_GET['property_id']) && !empty($_GET['property_id'])) {
    $property_id = (int)$_GET['property_id'];
} elseif (isset($_GET['prop_id']) && !empty($_GET['prop_id'])) {
    $property_id = (int)$_GET['prop_id'];
} elseif (isset($_GET['id']) && !empty($_GET['id'])) {
    $property_id = (int)$_GET['id'];
}

$client_id = null;
$message = '';
$error = '';
$property = null;
$agent = null;

// Require client authentication
try {
    checkAuth();
    if (!hasPermission('client')) {
        throw new Exception("You must be logged in as a client to schedule a viewing.");
    }
    $session = getSessionData();
    $client_id = $session['user_id'];
} catch (Exception $e) {
    // Preserve property_id in redirect URL if it exists
    $redirectUrl = 'login.php?error=' . urlencode($e->getMessage());
    if ($property_id) {
        $redirectUrl .= '&redirect=schedule_viewing.php&property_id=' . $property_id;
    }
    header('Location: ' . $redirectUrl);
    exit();
}

if (!$property_id || $property_id <= 0) {
    $error = "Missing property information. Please navigate from a property details page.";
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
        
        // Build SELECT query dynamically based on available columns
        $agentFields = ['a.name as agent_name'];
        if (isset($agentColumns['contact'])) {
            $agentFields[] = 'a.contact as agent_contact';
        }
        
        $agentSelect = !empty($agentFields) ? ', ' . implode(', ', $agentFields) : '';
        
        // Fetch property and agent details
        $sql = "
            SELECT p.address, p.agent_id" . $agentSelect . "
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
            $error = "Property not found or not currently listed.";
        } elseif (empty($property['agent_id'])) {
            $error = "This property does not have an assigned agent. Please contact the administrator.";
        }
    } catch (Exception $e) {
        $error = "Database error: " . $e->getMessage();
        error_log("Schedule viewing error: " . $e->getMessage());
    }
}

// Helper function for dynamic bind_param
if (!function_exists('refValues')) {
    function refValues($arr)
    {
        if (strnatcmp(phpversion(), '5.3') >= 0) // Reference is required for PHP 5.3+
        {
            $refs = array();
            foreach ($arr as $key => $value)
                $refs[$key] = &$arr[$key];
            return $refs;
        }
        return $arr;
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error) {
    try {
        $viewing_date = sanitizeInput($_POST['viewing_date']);
        $viewing_time = sanitizeInput($_POST['viewing_time']);
        $notes = sanitizeInput($_POST['notes']);
        $agent_id = $property['agent_id'];
        $scheduled_datetime = $viewing_date . ' ' . $viewing_time;

        if (empty($viewing_date) || empty($viewing_time)) {
            throw new Exception("Please select a valid date and time.");
        }

        // Insert viewing into the database
        // Try property_viewings table first (newer structure)
        /** @var mysqli $conn */
        $conn = getDBConnection();
        
        // Check if property_viewings table exists and has the right structure
        $usePropertyViewings = false;
        try {
            $checkTable = $conn->query("SHOW TABLES LIKE 'property_viewings'");
            if ($checkTable && $checkTable->num_rows > 0) {
                $checkTable->close();
                // Check columns
                $checkCols = $conn->query("SHOW COLUMNS FROM property_viewings");
                $hasUserId = false;
                $hasViewingDate = false;
                if ($checkCols) {
                    while ($col = $checkCols->fetch_assoc()) {
                        if (strtolower($col['Field']) === 'user_id') {
                            $hasUserId = true;
                        }
                        if (strtolower($col['Field']) === 'viewing_date') {
                            $hasViewingDate = true;
                        }
                    }
                    $checkCols->close();
                }
                
                if ($hasUserId && $hasViewingDate) {
                    $usePropertyViewings = true;
                    
                    // Check if viewing_id has AUTO_INCREMENT
                    $checkAutoIncrement = $conn->query("SHOW COLUMNS FROM property_viewings WHERE Field = 'viewing_id' AND Extra LIKE '%auto_increment%'");
                    $hasAutoIncrement = ($checkAutoIncrement && $checkAutoIncrement->num_rows > 0);
                    if ($checkAutoIncrement) {
                        $checkAutoIncrement->close();
                    }
                    
                    // Get client info for property_viewings table
                    $client_name = $_SESSION['name'] ?? 'Client';
                    $client_email = $_SESSION['email'] ?? $_SESSION['username'] ?? '';
                    $client_phone = $_SESSION['phone'] ?? '';
                    
                    $viewingDate = date('Y-m-d', strtotime($viewing_date));
                    $viewingTime = $viewing_time . ':00'; // Ensure time format
                    
                    if ($hasAutoIncrement) {
                        // viewing_id will auto-increment, don't include it in INSERT
                        // property_viewings.status enum: 'Scheduled','Completed','Cancelled','Rescheduled','No Show'
                        $stmt = $conn->prepare("INSERT INTO property_viewings (prop_id, user_id, user_name, user_email, user_phone, agent_id, viewing_date, viewing_time, notes, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Scheduled')");
                        $stmt->bind_param("iisssisss", $property_id, $client_id, $client_name, $client_email, $client_phone, $agent_id, $viewingDate, $viewingTime, $notes);
                    } else {
                        // Get next viewing_id manually if AUTO_INCREMENT is not set
                        $maxIdResult = $conn->query("SELECT COALESCE(MAX(viewing_id), 0) + 1 AS next_id FROM property_viewings");
                        if ($maxIdResult) {
                            $maxRow = $maxIdResult->fetch_assoc();
                            $next_viewing_id = $maxRow['next_id'];
                            $maxIdResult->close();
                        } else {
                            $next_viewing_id = 1; // Fallback to 1 if query fails
                        }
                        
                        // Insert with explicit viewing_id
                        // property_viewings.status enum: 'Scheduled','Completed','Cancelled','Rescheduled','No Show'
                        $stmt = $conn->prepare("INSERT INTO property_viewings (viewing_id, prop_id, user_id, user_name, user_email, user_phone, agent_id, viewing_date, viewing_time, notes, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Scheduled')");
                        $stmt->bind_param("iiisssisss", $next_viewing_id, $property_id, $client_id, $client_name, $client_email, $client_phone, $agent_id, $viewingDate, $viewingTime, $notes);
                    }
                }
            }
        } catch (Exception $e) {
            error_log("Error checking property_viewings table: " . $e->getMessage());
        }
        
        // Fallback to viewing table if property_viewings doesn't exist or doesn't have the right structure
        if (!$usePropertyViewings) {
            // Check if viewing_id has AUTO_INCREMENT
            $checkAutoIncrement = $conn->query("SHOW COLUMNS FROM viewing WHERE Field = 'viewing_id' AND Extra LIKE '%auto_increment%'");
            $hasAutoIncrement = ($checkAutoIncrement && $checkAutoIncrement->num_rows > 0);
            if ($checkAutoIncrement) {
                $checkAutoIncrement->close();
            }
            
            // Check which columns exist in the viewing table
            $viewingColumns = [];
            $viewingColResult = $conn->query("SHOW COLUMNS FROM viewing");
            if ($viewingColResult) {
                while ($row = $viewingColResult->fetch_assoc()) {
                    $viewingColumns[strtolower($row['Field'])] = $row['Field'];
                }
                $viewingColResult->close();
            }
            
            // Build INSERT query dynamically based on available columns
            $viewingInsertFields = ['prop_id', 'client_id', 'agent_id', 'datetime'];
            $viewingInsertValues = [$property_id, $client_id, $agent_id, $scheduled_datetime];
            $viewingInsertPlaceholders = ['?', '?', '?', '?'];
            $viewingBindTypes = 'iiis';
            
            // Add optional columns if they exist
            if (isset($viewingColumns['notes'])) {
                $viewingInsertFields[] = 'notes';
                $viewingInsertValues[] = $notes;
                $viewingInsertPlaceholders[] = '?';
                $viewingBindTypes .= 's';
            }
            
            if (isset($viewingColumns['status'])) {
                // Check what enum values are allowed for status
                $statusEnumResult = $conn->query("SHOW COLUMNS FROM viewing WHERE Field = 'status'");
                $statusEnum = 'Scheduled'; // Default
                if ($statusEnumResult) {
                    $statusRow = $statusEnumResult->fetch_assoc();
                    if (isset($statusRow['Type'])) {
                        // Extract enum values from Type field (e.g., "enum('Scheduled','Completed','Cancelled')")
                        preg_match("/enum\('([^']+)'(?:,'([^']+)')*\)/i", $statusRow['Type'], $matches);
                        if (!empty($matches[1])) {
                            // Use first enum value as default (usually 'Scheduled')
                            $statusEnum = $matches[1];
                        }
                    }
                    $statusEnumResult->close();
                }
                $viewingInsertFields[] = 'status';
                $viewingInsertValues[] = $statusEnum;
                $viewingInsertPlaceholders[] = '?';
                $viewingBindTypes .= 's';
            }
            
            if ($hasAutoIncrement) {
                // viewing_id will auto-increment, don't include it in INSERT
                $sql = "INSERT INTO viewing (" . implode(', ', $viewingInsertFields) . ") VALUES (" . implode(', ', $viewingInsertPlaceholders) . ")";
                $stmt = $conn->prepare($sql);
                if (!$stmt) {
                    throw new Exception("Failed to prepare statement: " . $conn->error);
                }
                // Use call_user_func_array for dynamic bind_param
                call_user_func_array([$stmt, 'bind_param'], array_merge([$viewingBindTypes], refValues($viewingInsertValues)));
            } else {
                // Get next viewing_id manually if AUTO_INCREMENT is not set
                $maxIdResult = $conn->query("SELECT COALESCE(MAX(viewing_id), 0) + 1 AS next_id FROM viewing");
                if ($maxIdResult) {
                    $maxRow = $maxIdResult->fetch_assoc();
                    $next_viewing_id = $maxRow['next_id'];
                    $maxIdResult->close();
                } else {
                    $next_viewing_id = 1; // Fallback to 1 if query fails
                }
                
                // Insert with explicit viewing_id
                array_unshift($viewingInsertFields, 'viewing_id');
                array_unshift($viewingInsertPlaceholders, '?');
                array_unshift($viewingInsertValues, $next_viewing_id);
                $viewingBindTypes = 'i' . $viewingBindTypes;
                
                $sql = "INSERT INTO viewing (" . implode(', ', $viewingInsertFields) . ") VALUES (" . implode(', ', $viewingInsertPlaceholders) . ")";
                $stmt = $conn->prepare($sql);
                if (!$stmt) {
                    throw new Exception("Failed to prepare statement: " . $conn->error);
                }
                // Use call_user_func_array for dynamic bind_param
                call_user_func_array([$stmt, 'bind_param'], array_merge([$viewingBindTypes], refValues($viewingInsertValues)));
            }
        }

        if (!$stmt->execute()) {
            throw new Exception("Failed to schedule viewing: " . $stmt->error);
        }
        $stmt->close();

        $message = "Viewing successfully requested for " . htmlspecialchars($property['address']) . " on " . date('M j, Y \a\t g:i A', strtotime($scheduled_datetime)) . ". The agent will confirm shortly.";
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
    <title>Schedule Viewing</title>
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
    </style>
</head>

<body>
    <?php // include 'includes/header.php'; 
    ?>

    <div class="container my-5">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="card p-4 p-md-5">
                    <h2 class="text-success mb-4 fw-bold">
                        <i class="fas fa-calendar-check me-2"></i> Schedule Property Viewing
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
                    <?php elseif ($property): ?>
                        <div class="alert alert-info" role="alert">
                            Requesting viewing for: <strong><?php echo htmlspecialchars($property['address']); ?></strong> (Agent: <?php echo htmlspecialchars($property['agent_name']); ?>)
                        </div>

                        <form method="POST">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="viewing_date" class="form-label">Preferred Date</label>
                                    <input type="date" class="form-control" id="viewing_date" name="viewing_date" min="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="viewing_time" class="form-label">Preferred Time</label>
                                    <input type="time" class="form-control" id="viewing_time" name="viewing_time" required>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="notes" class="form-label">Additional Notes (Optional)</label>
                                <textarea class="form-control" id="notes" name="notes" rows="3" placeholder="e.g., 'Only available after 5 PM on weekdays.'"></textarea>
                            </div>

                            <button type="submit" class="btn btn-success btn-lg w-100 mt-3">
                                Confirm Viewing Request <i class="fas fa-eye ms-2"></i>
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