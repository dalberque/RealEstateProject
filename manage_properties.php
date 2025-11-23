<?php
// manage_properties.php - Property Management
session_start();

// Check authentication
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

require_once 'config.php';
require_once 'functions.php';

// File upload functions
function uploadFile($file)
{
    $uploadDir = 'uploads/';

    // Create uploads directory if it doesn't exist
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    // Validate file
    $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
    $maxFileSize = 5 * 1024 * 1024; // 5MB

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('File upload error: ' . $file['error']);
    }

    if ($file['size'] > $maxFileSize) {
        throw new Exception('File size too large. Maximum size is 5MB.');
    }

    $fileType = mime_content_type($file['tmp_name']);
    if (!in_array($fileType, $allowedTypes)) {
        throw new Exception('Invalid file type. Only JPG, PNG, GIF, and WebP images are allowed.');
    }

    // Generate unique filename
    $fileExtension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $fileName = uniqid() . '_' . time() . '.' . $fileExtension;
    $filePath = $uploadDir . $fileName;

    if (move_uploaded_file($file['tmp_name'], $filePath)) {
        return $fileName;
    } else {
        throw new Exception('Failed to upload file.');
    }
}

function deleteFile($filename)
{
    $filePath = 'uploads/' . $filename;
    if (file_exists($filePath) && is_file($filePath)) {
        unlink($filePath);
        return true;
    }
    return false;
}

// sanitizeInput() is now defined in functions.php - no need to redeclare

$action = $_GET['action'] ?? 'list';
$property_id = $_GET['id'] ?? '';
$message = '';
$error = '';

try {
    /** @var mysqli $conn */
    $conn = getDBConnection();

    if (!$conn) {
        throw new Exception("Database connection failed");
    }

    // Handle form submissions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['add_property'])) {
            $photo = null;
            if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                try {
                    $photo = uploadFile($_FILES['photo']);
                    if (!$photo) {
                        throw new Exception("File upload failed");
                    }
                } catch (Exception $e) {
                    $error = "Error uploading image: " . $e->getMessage();
                    error_log($error);
                }
            }

            // Check which columns exist in the property table
            $columns = [];
            try {
                $checkStmt = $conn->query("SHOW COLUMNS FROM property");
                if ($checkStmt) {
                    while ($row = $checkStmt->fetch_assoc()) {
                        $columns[$row['Field']] = true;
                    }
                    $checkStmt->close();
                }
            } catch (Exception $e) {
                error_log("Could not check property columns: " . $e->getMessage());
            }

            // Sanitize inputs
            $address = sanitizeInput($_POST['address']);
            $type = sanitizeInput($_POST['type']);
            $bedrooms = intval($_POST['bedrooms'] ?? 0);
            $bathrooms = floatval($_POST['bathrooms'] ?? 0);
            $square_feet = intval($_POST['square_feet'] ?? 0);
            $price = floatval($_POST['price']);
            $status = sanitizeInput($_POST['status']);
            $agent_id = intval($_POST['agent_id']);
            $listing_date = sanitizeInput($_POST['listing_date']);
            $city = sanitizeInput($_POST['city'] ?? '');
            $state = sanitizeInput($_POST['state'] ?? '');
            $zip_code = sanitizeInput($_POST['zip_code'] ?? '');
            $description = sanitizeInput($_POST['description'] ?? '');

            // Build INSERT query dynamically based on available columns
            $insertFields = ['address', 'type', 'price', 'status'];
            $insertValues = [$address, $type, $price, $status];
            $types = 'ssds'; // address, type, price, status

            // Add optional columns if they exist
            if (isset($columns['bedrooms'])) {
                $insertFields[] = 'bedrooms';
                $insertValues[] = $bedrooms;
                $types .= 'i';
            }
            if (isset($columns['bathrooms'])) {
                $insertFields[] = 'bathrooms';
                $insertValues[] = $bathrooms;
                $types .= 'd';
            }
            if (isset($columns['square_feet'])) {
                $insertFields[] = 'square_feet';
                $insertValues[] = $square_feet;
                $types .= 'i';
            }
            if (isset($columns['agent_id'])) {
                $insertFields[] = 'agent_id';
                $insertValues[] = $agent_id;
                $types .= 'i';
            }
            if (isset($columns['listing_date'])) {
                $insertFields[] = 'listing_date';
                $insertValues[] = $listing_date;
                $types .= 's';
            }
            if (isset($columns['city'])) {
                $insertFields[] = 'city';
                $insertValues[] = $city;
                $types .= 's';
            }
            if (isset($columns['state'])) {
                $insertFields[] = 'state';
                $insertValues[] = $state;
                $types .= 's';
            }
            if (isset($columns['zip_code'])) {
                $insertFields[] = 'zip_code';
                $insertValues[] = $zip_code;
                $types .= 's';
            }
            if (isset($columns['description'])) {
                $insertFields[] = 'description';
                $insertValues[] = $description;
                $types .= 's';
            }
            // Only add image_url if column exists AND photo was uploaded
            if (isset($columns['image_url']) && $photo !== null && !empty($photo)) {
                $insertFields[] = 'image_url';
                $insertValues[] = $photo;
                $types .= 's';
            }

            // Build and execute the INSERT query
            $placeholders = str_repeat('?,', count($insertValues) - 1) . '?';
            $sql = "INSERT INTO property (" . implode(', ', $insertFields) . ") VALUES ($placeholders)";
            
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("SQL Prepare failed: " . $conn->error);
            }

            // Bind parameters dynamically
            $bindParams = [$types];
            foreach ($insertValues as $key => $value) {
                $bindParams[] = &$insertValues[$key];
            }
            call_user_func_array([$stmt, 'bind_param'], $bindParams);

            if ($stmt->execute()) {
                $message = "Property added successfully!";
            } else {
                throw new Exception("Error adding property: " . $stmt->error);
            }
            $stmt->close();
        } elseif (isset($_POST['edit_property'])) {
            // Get current property data
            $stmt = $conn->prepare("SELECT * FROM property WHERE prop_id = ?");
            $stmt->bind_param("i", $_POST['prop_id']);
            $stmt->execute();
            $result = $stmt->get_result();
            $property = $result->fetch_assoc();
            $stmt->close();

            $photo = $property['image_url'] ?? null;

            if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                if ($photo) {
                    deleteFile($photo);
                }
                $photo = uploadFile($_FILES['photo']);
            } else {
                // Keep existing photo if no new file uploaded
                $photo = $property['image_url'] ?? null;
            }

            // Check which columns exist in the property table
            $columns = [];
            try {
                $checkStmt = $conn->query("SHOW COLUMNS FROM property");
                if ($checkStmt) {
                    while ($row = $checkStmt->fetch_assoc()) {
                        $columns[$row['Field']] = true;
                    }
                    $checkStmt->close();
                }
            } catch (Exception $e) {
                error_log("Could not check property columns: " . $e->getMessage());
            }

            // Sanitize inputs
            $address = sanitizeInput($_POST['address']);
            $type = sanitizeInput($_POST['type']);
            $bedrooms = intval($_POST['bedrooms'] ?? 0);
            $bathrooms = floatval($_POST['bathrooms'] ?? 0);
            $square_feet = intval($_POST['square_feet'] ?? 0);
            $price = floatval($_POST['price']);
            $status = sanitizeInput($_POST['status']);
            $agent_id = intval($_POST['agent_id']);
            $listing_date = sanitizeInput($_POST['listing_date']);
            $city = sanitizeInput($_POST['city'] ?? '');
            $state = sanitizeInput($_POST['state'] ?? '');
            $zip_code = sanitizeInput($_POST['zip_code'] ?? '');
            $description = sanitizeInput($_POST['description'] ?? '');
            $prop_id = intval($_POST['prop_id']);

            // Build UPDATE query dynamically based on available columns
            $updateFields = ['address', 'type', 'price', 'status'];
            $updateValues = [$address, $type, $price, $status];
            $types = 'ssds'; // address, type, price, status

            // Add optional columns if they exist
            if (isset($columns['bedrooms'])) {
                $updateFields[] = 'bedrooms';
                $updateValues[] = $bedrooms;
                $types .= 'i';
            }
            if (isset($columns['bathrooms'])) {
                $updateFields[] = 'bathrooms';
                $updateValues[] = $bathrooms;
                $types .= 'd';
            }
            if (isset($columns['square_feet'])) {
                $updateFields[] = 'square_feet';
                $updateValues[] = $square_feet;
                $types .= 'i';
            }
            if (isset($columns['agent_id'])) {
                $updateFields[] = 'agent_id';
                $updateValues[] = $agent_id;
                $types .= 'i';
            }
            if (isset($columns['listing_date'])) {
                $updateFields[] = 'listing_date';
                $updateValues[] = $listing_date;
                $types .= 's';
            }
            if (isset($columns['city'])) {
                $updateFields[] = 'city';
                $updateValues[] = $city;
                $types .= 's';
            }
            if (isset($columns['state'])) {
                $updateFields[] = 'state';
                $updateValues[] = $state;
                $types .= 's';
            }
            if (isset($columns['zip_code'])) {
                $updateFields[] = 'zip_code';
                $updateValues[] = $zip_code;
                $types .= 's';
            }
            if (isset($columns['description'])) {
                $updateFields[] = 'description';
                $updateValues[] = $description;
                $types .= 's';
            }
            if (isset($columns['image_url'])) {
                $updateFields[] = 'image_url';
                $updateValues[] = $photo;
                $types .= 's';
            }

            // Add WHERE clause value
            $updateValues[] = $prop_id;
            $types .= 'i';

            // Build and execute the UPDATE query
            $setClause = implode(' = ?, ', $updateFields) . ' = ?';
            $sql = "UPDATE property SET $setClause WHERE prop_id = ?";
            
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("SQL Prepare failed: " . $conn->error);
            }

            // Bind parameters dynamically
            $bindParams = [$types];
            foreach ($updateValues as $key => $value) {
                $bindParams[] = &$updateValues[$key];
            }
            call_user_func_array([$stmt, 'bind_param'], $bindParams);

            if ($stmt->execute()) {
                $message = "Property updated successfully!";
            } else {
                throw new Exception("Error updating property: " . $stmt->error);
            }
            $stmt->close();
        } elseif (isset($_POST['delete_property'])) {
            // Get property data to delete photo
            $stmt = $conn->prepare("SELECT * FROM property WHERE prop_id = ?");
            $stmt->bind_param("i", $_POST['prop_id']);
            $stmt->execute();
            $result = $stmt->get_result();
            $property = $result->fetch_assoc();

            if ($property && $property['image_url']) {
                deleteFile($property['image_url']);
            }

            $stmt = $conn->prepare("DELETE FROM property WHERE prop_id = ?");
            $stmt->bind_param("i", $_POST['prop_id']);

            if ($stmt->execute()) {
                $message = "Property deleted successfully!";
                header("Location: manage_properties.php?message=" . urlencode($message));
                exit();
            } else {
                throw new Exception("Error deleting property: " . $stmt->error);
            }
        }
    }

    // Get properties data
    // Check if listing_date column exists, use fallback if not
    $orderByColumn = 'p.prop_id'; // Default fallback
    try {
        $checkStmt = $conn->query("SHOW COLUMNS FROM property LIKE 'listing_date'");
        if ($checkStmt && $checkStmt->num_rows > 0) {
            $orderByColumn = 'p.listing_date';
        }
        if ($checkStmt) {
            $checkStmt->close();
        }
    } catch (Exception $e) {
        // If check fails, use default fallback
        error_log("Could not check for listing_date column: " . $e->getMessage());
    }
    
    $stmt = $conn->query("
        SELECT p.*, a.name as agent_name 
        FROM property p 
        LEFT JOIN agent a ON p.agent_id = a.agent_id 
        ORDER BY $orderByColumn DESC
    ");
    $properties = [];
    if ($stmt) {
        $properties = $stmt->fetch_all(MYSQLI_ASSOC);
    }

    // Get agents for dropdown
    $stmt = $conn->query("SELECT agent_id, name FROM agent");
    $agents = [];
    if ($stmt) {
        $agents = $stmt->fetch_all(MYSQLI_ASSOC);
    }

    // Get property for editing/viewing
    if (($action === 'edit' || $action === 'view') && $property_id) {
        $stmt = $conn->prepare("SELECT p.*, a.name as agent_name FROM property p LEFT JOIN agent a ON p.agent_id = a.agent_id WHERE p.prop_id = ?");
        $stmt->bind_param("i", $property_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $property = $result->fetch_assoc();

        if (!$property) {
            $error = "Property not found!";
            $action = 'list';
        }
    }

    $conn->close();
} catch (Exception $e) {
    $error = $e->getMessage();
}

// Handle filter
$filter_type = $_GET['filter_type'] ?? '';
$filter_status = $_GET['filter_status'] ?? '';
$filter_agent = $_GET['filter_agent'] ?? '';

if ($filter_type || $filter_status || $filter_agent) {
    $filtered_properties = [];
    foreach ($properties as $property) {
        $type_match = !$filter_type || $property['type'] === $filter_type;
        $status_match = !$filter_status || $property['status'] === $filter_status;
        $agent_match = !$filter_agent || $property['agent_id'] == $filter_agent;

        if ($type_match && $status_match && $agent_match) {
            $filtered_properties[] = $property;
        }
    }
    $properties = $filtered_properties;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Properties - Real Estate System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .stats-card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .property-image {
            width: 80px;
            height: 60px;
            object-fit: cover;
            border-radius: 5px;
            border: 2px solid #dee2e6;
        }

        .property-image-large {
            width: 100%;
            max-height: 300px;
            object-fit: cover;
            border-radius: 10px;
            margin-bottom: 1rem;
        }

        .status-badge {
            font-size: 0.8rem;
            padding: 0.3rem 0.8rem;
        }

        .filter-section {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 1rem;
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

        .table-hover tbody tr:hover {
            background-color: rgba(52, 152, 219, 0.1);
        }

        .preview-image {
            max-width: 200px;
            max-height: 150px;
            margin-top: 10px;
            display: none;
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
                            <a class="nav-link active" href="manage_properties.php">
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
                            <a class="nav-link" href="manage_transactions.php">
                                <i class="fas fa-money-bill-wave"></i> Transactions
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2"><i class="fas fa-building"></i> Property Management</h1>
                    <a href="manage_properties.php?action=add" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Add Property
                    </a>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($error); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if ($action === 'add' || $action === 'edit'): ?>
                    <!-- Add/Edit Property Form -->
                    <div class="stats-card">
                        <h4><i class="fas fa-<?php echo $action === 'add' ? 'plus' : 'edit'; ?>"></i>
                            <?php echo $action === 'add' ? 'Add New Property' : 'Edit Property'; ?>
                        </h4>
                        <form method="POST" enctype="multipart/form-data">
                            <?php if ($action === 'edit'): ?>
                                <input type="hidden" name="prop_id" value="<?php echo $property['prop_id']; ?>">
                            <?php endif; ?>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Property Photo</label>
                                        <?php 
                                        if ($action === 'edit') {
                                            $imagePath = null;
                                            if (isset($property['image_url']) && !empty($property['image_url'])) {
                                                $imagePath = 'uploads/' . htmlspecialchars($property['image_url']);
                                                // Check if file actually exists
                                                if (!file_exists($imagePath)) {
                                                    $imagePath = null;
                                                }
                                            }
                                            if ($imagePath): ?>
                                                <div>
                                                    <img src="<?php echo $imagePath; ?>"
                                                        alt="Property Photo" class="property-image-large"
                                                        onerror="this.onerror=null; this.style.display='none';">
                                                </div>
                                            <?php endif;
                                        } ?>
                                        <input type="file" class="form-control" name="photo" accept="image/*" id="photoInput" <?php echo $action === 'add' ? 'required' : ''; ?>>
                                        <div id="imagePreview" class="preview-image"></div>
                                        <small class="text-muted">Recommended: Landscape image, max 5MB (JPEG, PNG, GIF, WebP)</small>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">Address *</label>
                                        <input type="text" class="form-control" name="address"
                                            value="<?php echo htmlspecialchars($property['address'] ?? ''); ?>" required>
                                    </div>

                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">City</label>
                                                <input type="text" class="form-control" name="city"
                                                    value="<?php echo htmlspecialchars($property['city'] ?? ''); ?>">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-3">
                                                <label class="form-label">State</label>
                                                <input type="text" class="form-control" name="state"
                                                    value="<?php echo htmlspecialchars($property['state'] ?? ''); ?>">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-3">
                                                <label class="form-label">ZIP Code</label>
                                                <input type="text" class="form-control" name="zip_code"
                                                    value="<?php echo htmlspecialchars($property['zip_code'] ?? ''); ?>">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">Type *</label>
                                        <select class="form-select" name="type" required>
                                            <option value="">Select Type</option>
                                            <option value="House" <?php echo (isset($property['type']) && $property['type'] === 'House') ? 'selected' : ''; ?>>House</option>
                                            <option value="Apartment" <?php echo (isset($property['type']) && $property['type'] === 'Apartment') ? 'selected' : ''; ?>>Apartment</option>
                                            <option value="Condo" <?php echo (isset($property['type']) && $property['type'] === 'Condo') ? 'selected' : ''; ?>>Condo</option>
                                            <option value="Villa" <?php echo (isset($property['type']) && $property['type'] === 'Villa') ? 'selected' : ''; ?>>Villa</option>
                                            <option value="Land" <?php echo (isset($property['type']) && $property['type'] === 'Land') ? 'selected' : ''; ?>>Land</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="row">
                                        <div class="col-md-4">
                                            <div class="mb-3">
                                                <label class="form-label">Bedrooms</label>
                                                <input type="number" class="form-control" name="bedrooms"
                                                    value="<?php echo $property['bedrooms'] ?? ''; ?>" min="0">
                                            </div>
                                        </div>

                                    </div>
                                    <div class="col-md-4">
                                        <div class="mb-3">
                                            <label class="form-label">Square Feet</label>
                                            <input type="number" class="form-control" name="square_feet"
                                                value="<?php echo $property['square_feet'] ?? ''; ?>" min="0">
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Price *</label>
                                    <input type="number" step="0.01" class="form-control" name="price"
                                        value="<?php echo $property['price'] ?? ''; ?>" required>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Status *</label>
                                    <select class="form-select" name="status" required>
                                        <option value="Active" <?php echo (isset($property['status']) && $property['status'] === 'Active') ? 'selected' : ''; ?>>Active</option>
                                        <option value="Sold" <?php echo (isset($property['status']) && $property['status'] === 'Sold') ? 'selected' : ''; ?>>Sold</option>
                                        <option value="Pending" <?php echo (isset($property['status']) && $property['status'] === 'Pending') ? 'selected' : ''; ?>>Pending</option>
                                        <option value="Rented" <?php echo (isset($property['status']) && $property['status'] === 'Rented') ? 'selected' : ''; ?>>Rented</option>
                                        <option value="Off Market" <?php echo (isset($property['status']) && $property['status'] === 'Off Market') ? 'selected' : ''; ?>>Off Market</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Agent *</label>
                                    <select class="form-select" name="agent_id" required>
                                        <option value="">Select Agent</option>
                                        <?php foreach ($agents as $agent): ?>
                                            <option value="<?php echo $agent['agent_id']; ?>"
                                                <?php echo (isset($property['agent_id']) && $property['agent_id'] == $agent['agent_id']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($agent['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Listing Date *</label>
                                    <input type="date" class="form-control" name="listing_date"
                                        value="<?php 
                                            $listingDate = $property['listing_date'] ?? null;
                                            if (!empty($listingDate) && $listingDate !== '0000-00-00' && $listingDate !== '0000-00-00 00:00:00') {
                                                echo htmlspecialchars($listingDate);
                                            } else {
                                                echo date('Y-m-d');
                                            }
                                        ?>" required>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Description</label>
                                    <textarea class="form-control" name="description" rows="3"><?php echo htmlspecialchars($property['description'] ?? ''); ?></textarea>
                                </div>
                            </div>
                    </div>

                    <button type="submit" name="<?php echo $action === 'add' ? 'add_property' : 'edit_property'; ?>"
                        class="btn btn-success">
                        <i class="fas fa-<?php echo $action === 'add' ? 'save' : 'edit'; ?>"></i>
                        <?php echo $action === 'add' ? 'Add Property' : 'Update Property'; ?>
                    </button>
                    <a href="manage_properties.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Cancel
                    </a>
                    </form>
        </div>

    <?php elseif ($action === 'view' && isset($property)): ?>
        <!-- View Property Details -->
        <div class="stats-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h4><i class="fas fa-eye"></i> Property Details</h4>
                <div class="btn-group">
                    <a href="manage_properties.php?action=edit&id=<?php echo $property['prop_id']; ?>"
                        class="btn btn-warning">
                        <i class="fas fa-edit"></i> Edit
                    </a>
                    <a href="manage_properties.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Back
                    </a>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6">
                    <?php 
                    $imagePath = null;
                    if (isset($property['image_url']) && !empty($property['image_url'])) {
                        $imagePath = 'uploads/' . htmlspecialchars($property['image_url']);
                        // Check if file actually exists
                        if (!file_exists($imagePath)) {
                            $imagePath = null;
                        }
                    }
                    if ($imagePath): ?>
                        <img src="<?php echo $imagePath; ?>"
                            alt="Property Photo" class="property-image-large"
                            onerror="this.onerror=null; this.parentElement.innerHTML='<div class=\'property-image-large bg-light d-flex align-items-center justify-content-center\'><i class=\'fas fa-home fa-3x text-muted\'></i></div>';">
                    <?php else: ?>
                        <div class="property-image-large bg-light d-flex align-items-center justify-content-center">
                            <i class="fas fa-home fa-3x text-muted"></i>
                        </div>
                    <?php endif; ?>

                    <h5>Property Information</h5>
                    <table class="table table-bordered">
                        <tr>
                            <th>Address:</th>
                            <td><?php echo htmlspecialchars($property['address']); ?></td>
                        </tr>
                        <tr>
                            <th>City/State/ZIP:</th>
                            <td><?php echo htmlspecialchars(($property['city'] ?? '') . ', ' . ($property['state'] ?? '') . ' ' . ($property['zip_code'] ?? '')); ?></td>
                        </tr>
                        <tr>
                            <th>Type:</th>
                            <td><?php echo htmlspecialchars($property['type']); ?></td>
                        </tr>
                        <tr>
                            <th>Bedrooms:</th>
                            <td><?php echo $property['bedrooms'] ?: 'N/A'; ?></td>
                        </tr>
                        <<tr>
                            <th>Bathrooms:</th>
                            <td><?php echo isset($property['bathrooms']) && $property['bathrooms'] ? $property['bathrooms'] : 'N/A'; ?></td>
                            </tr>
                            <<tr>
                                <th>Square Feet:</th>
                                <td><?php echo isset($property['square_feet']) && $property['square_feet'] ? number_format($property['square_feet']) : 'N/A'; ?></td>
                                </tr>
                                <tr>
                                    <th>Price:</th>
                                    <td><strong><?php echo formatCurrency($property['price'], 2); ?></strong></td>
                                </tr>
                    </table>
                </div>
                <div class="col-md-6">
                    <h5>Listing Details</h5>
                    <table class="table table-bordered">
                        <tr>
                            <th>Status:</th>
                            <td>
                                <span class="badge bg-<?php
                                                        switch ($property['status']) {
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
                                                        ?> status-badge">
                                    <?php echo $property['status']; ?>
                                </span>
                            </td>
                        </tr>
                        <tr>
                            <th>Agent:</th>
                            <td><?php echo htmlspecialchars($property['agent_name'] ?? 'Unassigned'); ?></td>
                        </tr>
                        <tr>
                            <th>Listing Date:</th>
                            <td><?php 
                                $listingDate = $property['listing_date'] ?? null;
                                if (!empty($listingDate) && $listingDate !== '0000-00-00' && $listingDate !== '0000-00-00 00:00:00') {
                                    echo date('F j, Y', strtotime($listingDate));
                                } else {
                                    echo 'N/A';
                                }
                            ?></td>
                        </tr>
                        <tr>
                            <th>Property ID:</th>
                            <td>#<?php echo $property['prop_id']; ?></td>
                        </tr>
                    </table>

                    <?php if (!empty($property['description'])): ?>
                        <h5 class="mt-4">Description</h5>
                        <div class="card">
                            <div class="card-body">
                                <?php echo nl2br(htmlspecialchars($property['description'])); ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <h5 class="mt-4">Quick Actions</h5>
                    <div class="d-grid gap-2">
                        <a href="manage_offers.php?property_id=<?php echo $property['prop_id']; ?>"
                            class="btn btn-outline-primary">
                            <i class="fas fa-handshake"></i> View Offers
                        </a>
                        <a href="manage_transactions.php?property_id=<?php echo $property['prop_id']; ?>"
                            class="btn btn-outline-success">
                            <i class="fas fa-money-bill-wave"></i> View Transactions
                        </a>
                    </div>
                </div>
            </div>
        </div>

    <?php else: ?>
        <!-- Properties List with Filters -->
        <div class="filter-section">
            <h5><i class="fas fa-filter"></i> Filter Properties</h5>
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Type</label>
                    <select class="form-select" name="filter_type">
                        <option value="">All Types</option>
                        <option value="House" <?php echo $filter_type === 'House' ? 'selected' : ''; ?>>House</option>
                        <option value="Apartment" <?php echo $filter_type === 'Apartment' ? 'selected' : ''; ?>>Apartment</option>
                        <option value="Condo" <?php echo $filter_type === 'Condo' ? 'selected' : ''; ?>>Condo</option>
                        <option value="Villa" <?php echo $filter_type === 'Villa' ? 'selected' : ''; ?>>Villa</option>
                        <option value="Land" <?php echo $filter_type === 'Land' ? 'selected' : ''; ?>>Land</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Status</label>
                    <select class="form-select" name="filter_status">
                        <option value="">All Statuses</option>
                        <option value="Active" <?php echo $filter_status === 'Active' ? 'selected' : ''; ?>>Active</option>
                        <option value="Sold" <?php echo $filter_status === 'Sold' ? 'selected' : ''; ?>>Sold</option>
                        <option value="Pending" <?php echo $filter_status === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                        <option value="Rented" <?php echo $filter_status === 'Rented' ? 'selected' : ''; ?>>Rented</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Agent</label>
                    <select class="form-select" name="filter_agent">
                        <option value="">All Agents</option>
                        <?php foreach ($agents as $agent): ?>
                            <option value="<?php echo $agent['agent_id']; ?>"
                                <?php echo $filter_agent == $agent['agent_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($agent['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary me-2">
                        <i class="fas fa-filter"></i> Apply Filters
                    </button>
                    <a href="manage_properties.php" class="btn btn-outline-secondary">
                        <i class="fas fa-times"></i> Clear
                    </a>
                </div>
            </form>
        </div>

        <!-- Properties List -->
        <div class="stats-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h4>
                    <i class="fas fa-building"></i> All Properties
                    <span class="badge bg-primary"><?php echo count($properties); ?></span>
                </h4>
                <div class="btn-group">
                    <button class="btn btn-outline-success" onclick="exportToExcel()">
                        <i class="fas fa-file-excel"></i> Export
                    </button>
                    <button class="btn btn-outline-info" onclick="printProperties()">
                        <i class="fas fa-print"></i> Print
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover">
                    <thead class="table-dark">
                        <tr>
                            <th>Image</th>
                            <th>Address</th>
                            <th>Type</th>
                            <th>Bedrooms</th>
                            <th>Price</th>
                            <th>Status</th>
                            <th>Agent</th>
                            <th>Listed</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($properties)): ?>
                            <tr>
                                <td colspan="9" class="text-center text-muted py-4">
                                    <i class="fas fa-building fa-3x mb-3"></i>
                                    <h5>No properties found</h5>
                                    <p><?php echo ($filter_type || $filter_status || $filter_agent) ? 'Try changing your filters' : 'Start by adding your first property'; ?></p>
                                    <?php if (!($filter_type || $filter_status || $filter_agent)): ?>
                                        <a href="manage_properties.php?action=add" class="btn btn-primary">
                                            <i class="fas fa-plus"></i> Add First Property
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($properties as $property): ?>
                                <tr>
                                    <td>
                                        <?php 
                                        $imagePath = null;
                                        if (isset($property['image_url']) && !empty($property['image_url'])) {
                                            $imagePath = 'uploads/' . htmlspecialchars($property['image_url']);
                                            // Check if file actually exists
                                            if (!file_exists($imagePath)) {
                                                $imagePath = null;
                                            }
                                        }
                                        if ($imagePath): ?>
                                            <img src="<?php echo $imagePath; ?>"
                                                alt="Property" class="property-image"
                                                onerror="this.onerror=null; this.parentElement.innerHTML='<div class=\'property-image bg-light d-flex align-items-center justify-content-center\'><i class=\'fas fa-home text-muted\'></i></div>';">
                                        <?php else: ?>
                                            <div class="property-image bg-light d-flex align-items-center justify-content-center">
                                                <i class="fas fa-home text-muted"></i>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($property['address']); ?></strong>
                                        <br><small class="text-muted">ID: <?php echo $property['prop_id']; ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($property['type']); ?></td>
                                    <td><?php echo $property['bedrooms'] ?: '—'; ?></td>
                                    <td><strong><?php echo formatCurrency($property['price'], 2); ?></strong></td>
                                    <td>
                                        <span class="badge bg-<?php
                                                                switch ($property['status']) {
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
                                                                ?> status-badge">
                                            <?php echo $property['status']; ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($property['agent_name'] ?? '—'); ?></td>
                                    <td><?php 
                                        $listingDate = $property['listing_date'] ?? null;
                                        if (!empty($listingDate) && $listingDate !== '0000-00-00' && $listingDate !== '0000-00-00 00:00:00') {
                                            echo date('M j, Y', strtotime($listingDate));
                                        } else {
                                            echo '—';
                                        }
                                    ?></td>
                                    <td>
                                        <div class="action-buttons">
                                            <a href="manage_properties.php?action=view&id=<?php echo $property['prop_id']; ?>"
                                                class="btn btn-sm btn-outline-primary">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a href="manage_properties.php?action=edit&id=<?php echo $property['prop_id']; ?>"
                                                class="btn btn-sm btn-outline-warning">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <form method="POST" style="display: inline;"
                                                onsubmit="return confirm('Are you sure you want to delete this property? This action cannot be undone.');">
                                                <input type="hidden" name="prop_id" value="<?php echo $property['prop_id']; ?>">
                                                <button type="submit" name="delete_property" class="btn btn-sm btn-outline-danger">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
    </main>
    </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function exportToExcel() {
            alert('Export functionality would generate an Excel file with all property data.');
            // In real implementation, this would make an AJAX call to generate Excel
        }

        function printProperties() {
            window.print();
        }

        // Image preview for file upload
        document.getElementById('photoInput')?.addEventListener('change', function(e) {
            const file = e.target.files[0];
            const preview = document.getElementById('imagePreview');

            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.innerHTML = '<img src="' + e.target.result + '" class="property-image-large" alt="Preview">';
                    preview.style.display = 'block';
                }
                reader.readAsDataURL(file);
            } else {
                preview.style.display = 'none';
                preview.innerHTML = '';
            }
        });

        // File size validation
        document.querySelector('form')?.addEventListener('submit', function(e) {
            const fileInput = document.querySelector('input[type="file"]');
            if (fileInput && fileInput.files[0]) {
                const fileSize = fileInput.files[0].size;
                const maxSize = 5 * 1024 * 1024; // 5MB

                if (fileSize > maxSize) {
                    e.preventDefault();
                    alert('File size too large. Maximum size is 5MB.');
                    return false;
                }
            }
            return true;
        });
    </script>
</body>

</html>