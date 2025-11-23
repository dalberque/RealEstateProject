<?php
// properties.php - Property listings page
require_once 'config.php';
require_once 'functions.php';

// Get properties from database
try {
    $conn = getDBConnection();
    
    // Check if listing_date column exists
    $orderByColumn = 'p.prop_id DESC';
    try {
        $checkStmt = $conn->query("SHOW COLUMNS FROM property LIKE 'listing_date'");
        if ($checkStmt && $checkStmt->num_rows > 0) {
            $orderByColumn = 'p.listing_date DESC';
        }
        if ($checkStmt) {
            $checkStmt->close();
        }
    } catch (Exception $e) {
        // Use default prop_id ordering
    }
    
    // Get all properties - show Active, For Sale, or any status except Sold/Off Market
    // First try with status filter for active listings
    $sql = "
        SELECT p.*, a.name as agent_name, a.contact as agent_contact
        FROM property p 
        LEFT JOIN agent a ON p.agent_id = a.agent_id 
        WHERE (p.status = 'Active' OR p.status = 'For Sale' OR p.status IS NULL OR p.status = '' OR p.status NOT IN ('Sold', 'Off Market'))
        ORDER BY $orderByColumn
    ";
    
    $result = $conn->query($sql);
    
    $properties = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $properties[] = $row;
        }
    }
    
    // If no properties found with status filter, try without status filter (show all)
    if (empty($properties)) {
        error_log("No properties found with status filter, trying without filter");
        $sql = "
            SELECT p.*, a.name as agent_name, a.contact as agent_contact
            FROM property p 
            LEFT JOIN agent a ON p.agent_id = a.agent_id 
            ORDER BY $orderByColumn
        ";
        $result = $conn->query($sql);
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $properties[] = $row;
            }
            error_log("Found " . count($properties) . " properties without status filter");
        } else {
            error_log("No properties found in database at all");
        }
    } else {
        error_log("Found " . count($properties) . " properties with status filter");
    }
    
    $conn->close();
} catch (Exception $e) {
    error_log("Properties page error: " . $e->getMessage());
    $properties = [];
    $error = "Unable to load properties. Please try again later.";
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Available Properties - RealEstate Pro</title>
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

        .properties-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 4rem 0 2rem;
            margin-bottom: 3rem;
            text-align: center;
        }

        .properties-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 2rem;
        }

        .page-title {
            font-size: 3rem;
            color: var(--secondary-color);
            margin-bottom: 1rem;
            font-weight: 700;
        }

        .page-subtitle {
            font-size: 1.2rem;
            color: var(--light-text);
            margin-bottom: 2rem;
        }

        .filters-section {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 3rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .filter-group {
            margin-bottom: 1.5rem;
        }

        .filter-label {
            font-weight: 600;
            color: var(--secondary-color);
            margin-bottom: 0.5rem;
        }

        .properties-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 2rem;
            margin-bottom: 4rem;
        }

        .property-card {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            position: relative;
        }

        .property-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.15);
        }

        .property-image {
            width: 100%;
            height: 250px;
            object-fit: cover;
            transition: transform 0.3s ease;
        }

        .property-card:hover .property-image {
            transform: scale(1.05);
        }

        .property-badge {
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: var(--accent-color);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .property-info {
            padding: 1.5rem;
        }

        .property-price {
            font-size: 1.8rem;
            font-weight: bold;
            color: var(--accent-color);
            margin-bottom: 0.5rem;
        }

        .property-address {
            font-size: 1.1rem;
            color: var(--secondary-color);
            margin-bottom: 1rem;
            font-weight: 600;
        }

        .property-type {
            display: inline-block;
            background: var(--light-bg);
            color: var(--light-text);
            padding: 0.3rem 0.8rem;
            border-radius: 15px;
            font-size: 0.9rem;
            margin-bottom: 1rem;
        }

        .property-features {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }

        .property-feature {
            display: flex;
            align-items: center;
            gap: 0.3rem;
            color: var(--light-text);
            font-size: 0.9rem;
        }

        .property-agent {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            margin-bottom: 1.5rem;
            padding: 1rem;
            background: var(--light-bg);
            border-radius: 10px;
        }

        .agent-avatar {
            width: 40px;
            height: 40px;
            background: var(--primary-color);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
        }

        .agent-info h5 {
            margin: 0;
            font-size: 0.9rem;
            color: var(--secondary-color);
        }

        .agent-info p {
            margin: 0;
            font-size: 0.8rem;
            color: var(--light-text);
        }

        .property-actions {
            display: flex;
            gap: 0.8rem;
        }

        .btn-details {
            flex: 1;
            background: var(--primary-color);
            color: white;
            border: none;
            padding: 0.8rem;
            border-radius: 10px;
            text-decoration: none;
            text-align: center;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-details:hover {
            background: #2980b9;
            transform: translateY(-2px);
        }

        .btn-contact {
            background: transparent;
            border: 2px solid var(--primary-color);
            color: var(--primary-color);
            padding: 0.8rem 1rem;
            border-radius: 10px;
            text-decoration: none;
            text-align: center;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-contact:hover {
            background: var(--primary-color);
            color: white;
            transform: translateY(-2px);
        }

        .no-properties {
            text-align: center;
            padding: 4rem 2rem;
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .no-properties i {
            font-size: 4rem;
            color: var(--light-text);
            margin-bottom: 1rem;
        }

        .stats-bar {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 3rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .stat-item {
            text-align: center;
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            color: var(--primary-color);
            margin-bottom: 0.5rem;
        }

        .stat-label {
            color: var(--light-text);
            font-weight: 600;
        }

        .search-box {
            position: relative;
            margin-bottom: 2rem;
        }

        .search-input {
            width: 100%;
            padding: 1rem 1rem 1rem 3rem;
            border: 2px solid #e9ecef;
            border-radius: 50px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .search-input:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(52, 152, 219, 0.25);
        }

        .search-icon {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--light-text);
        }

        @media (max-width: 768px) {
            .properties-grid {
                grid-template-columns: 1fr;
            }

            .page-title {
                font-size: 2rem;
            }

            .property-actions {
                flex-direction: column;
            }

            .stats-bar .row {
                gap: 1rem;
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
    <!-- Header Section -->
    <header class="properties-header">
        <div class="properties-container">
            <h1 class="page-title">Discover Your Dream Home</h1>
            <p class="page-subtitle">Browse through our exclusive collection of premium properties</p>

            <!-- Stats Bar -->
            <div class="stats-bar">
                <div class="row">
                    <div class="col-md-3 col-6">
                        <div class="stat-item">
                            <div class="stat-number"><?php echo count($properties); ?></div>
                            <div class="stat-label">Properties</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="stat-item">
                            <div class="stat-number"><?php echo count(array_unique(array_column($properties, 'agent_id'))); ?></div>
                            <div class="stat-label">Agents</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="stat-item">
                            <div class="stat-number"><?php echo formatCurrency(array_sum(array_column($properties, 'price'))); ?></div>
                            <div class="stat-label">Total Value</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="stat-item">
                            <div class="stat-number">24/7</div>
                            <div class="stat-label">Support</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Search Box -->
            <div class="search-box">
                <i class="fas fa-search search-icon"></i>
                <input type="text" class="search-input" placeholder="Search by address, type, or price..." id="propertySearch">
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <div class="properties-container">
        <?php if (isset($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Properties Grid -->
        <?php if (!empty($properties)): ?>
            <div class="properties-grid" id="propertiesGrid">
                <?php foreach ($properties as $index => $property): ?>
                    <div class="property-card fade-in" style="animation-delay: <?php echo $index * 0.1; ?>s;">
                        <!-- Property Image -->
                        <?php 
                        $imageSrc = 'https://images.unsplash.com/photo-1560518883-ce09059eeffa?w=400&h=300&fit=crop'; // Default placeholder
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

                        <!-- Property Badge -->
                        <div class="property-badge"><?php echo $property['type']; ?></div>

                        <div class="property-info">
                            <!-- Price -->
                            <div class="property-price"><?php echo formatCurrency($property['price']); ?></div>

                            <!-- Address -->
                            <div class="property-address"><?php echo htmlspecialchars($property['address']); ?></div>

                            <!-- Property Type -->
                            <div class="property-type">
                                <?php echo htmlspecialchars($property['type'] ?? 'Property'); ?>
                                <?php 
                                $listingDate = $property['listing_date'] ?? null;
                                if (!empty($listingDate) && $listingDate !== '0000-00-00' && $listingDate !== '0000-00-00 00:00:00') {
                                    echo ' • Listed: ' . date('M j, Y', strtotime($listingDate));
                                }
                                ?>
                            </div>

                            <!-- Features -->
                            <div class="property-features">
                                <?php if (!empty($property['bedrooms']) && $property['bedrooms'] > 0): ?>
                                    <span class="property-feature">
                                        <i class="fas fa-bed"></i> <?php echo $property['bedrooms']; ?> beds
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($property['bathrooms']) && $property['bathrooms'] > 0): ?>
                                    <span class="property-feature">
                                        <i class="fas fa-bath"></i> <?php echo $property['bathrooms']; ?> baths
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($property['square_feet']) && $property['square_feet'] > 0): ?>
                                    <span class="property-feature">
                                        <i class="fas fa-ruler-combined"></i> <?php echo number_format($property['square_feet']); ?> sqft
                                    </span>
                                <?php else: ?>
                                    <span class="property-feature">
                                        <i class="fas fa-home"></i> <?php echo getPropertySize($property['type'] ?? 'Property'); ?>
                                    </span>
                                <?php endif; ?>
                                <?php 
                                $listingDate = $property['listing_date'] ?? null;
                                if (!empty($listingDate) && $listingDate !== '0000-00-00' && $listingDate !== '0000-00-00 00:00:00'): 
                                ?>
                                    <span class="property-feature">
                                        <i class="fas fa-calendar"></i> <?php echo time_elapsed_string($listingDate); ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <!-- Agent Information -->
                            <?php if (!empty($property['agent_name'])): ?>
                            <div class="property-agent">
                                <div class="agent-avatar">
                                    <?php echo getInitials($property['agent_name']); ?>
                                </div>
                                <div class="agent-info">
                                    <h5><?php echo htmlspecialchars($property['agent_name']); ?></h5>
                                    <p>Listing Agent</p>
                                </div>
                            </div>
                            <?php endif; ?>

                            <!-- Action Buttons -->
                            <div class="property-actions">
                                <a href="property_details.php?id=<?php echo $property['prop_id']; ?>" class="btn-details">
                                    <i class="fas fa-eye"></i> View Details
                                </a>
                                <?php if (!empty($property['agent_id'])): ?>
                                <a href="contact_agent.php?agent_id=<?php echo $property['agent_id']; ?>&property_id=<?php echo $property['prop_id']; ?>" class="btn-contact">
                                    <i class="fas fa-phone"></i> Contact
                                </a>
                                <?php else: ?>
                                <a href="contact_agent.php?property_id=<?php echo $property['prop_id']; ?>" class="btn-contact">
                                    <i class="fas fa-phone"></i> Contact
                                </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="no-properties fade-in">
                <i class="fas fa-home"></i>
                <h3>No Properties Available</h3>
                <p>We're currently updating our property listings. Please check back later.</p>
                <a href="index.php" class="btn btn-primary mt-3">
                    <i class="fas fa-arrow-left"></i> Back to Home
                </a>
            </div>
        <?php endif; ?>
    </div>


    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Search functionality
        document.getElementById('propertySearch').addEventListener('input', function(e) {
            const searchTerm = e.target.value.toLowerCase();
            const propertyCards = document.querySelectorAll('.property-card');

            propertyCards.forEach(card => {
                const address = card.querySelector('.property-address').textContent.toLowerCase();
                const type = card.querySelector('.property-type').textContent.toLowerCase();
                const price = card.querySelector('.property-price').textContent.toLowerCase();

                if (address.includes(searchTerm) || type.includes(searchTerm) || price.includes(searchTerm)) {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            });
        });

        // Add scroll animations
        document.addEventListener('DOMContentLoaded', function() {
            const fadeElements = document.querySelectorAll('.fade-in');

            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.style.animationPlayState = 'running';
                        observer.unobserve(entry.target);
                    }
                });
            }, {
                threshold: 0.1
            });

            fadeElements.forEach(element => {
                element.style.animationPlayState = 'paused';
                observer.observe(element);
            });
        });
    </script>
</body>

</html>

<?php
// Helper functions
function getPropertyImage($propertyId)
{
    // In a real application, you would fetch this from the database
    $propertyImages = [
        1 => 'https://images.unsplash.com/photo-1613490493576-7fde63acd811?w=400&h=300&fit=crop',
        2 => 'https://images.unsplash.com/photo-1518780664697-55e3ad937233?w=400&h=300&fit=crop',
        3 => 'https://images.unsplash.com/photo-1570129477492-45c003edd2be?w=400&h=300&fit=crop'
    ];

    return $propertyImages[$propertyId] ?? 'https://images.unsplash.com/photo-1560518883-ce09059eeffa?w=400&h=300&fit=crop';
}

function getPropertySize($type)
{
    $sizes = [
        'House' => '2,000-3,500 sqft',
        'Apartment' => '800-1,500 sqft',
        'Condo' => '600-1,200 sqft',
        'Villa' => '3,000-5,000 sqft',
        'Land' => '0.5-2 acres'
    ];

    return $sizes[$type] ?? 'Various sizes';
}

function getInitials($name)
{
    $names = explode(' ', $name);
    $initials = '';
    foreach ($names as $n) {
        $initials .= strtoupper($n[0]);
    }
    return substr($initials, 0, 2);
}

function time_elapsed_string($datetime, $full = false)
{
    $now = new DateTime;
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);

    $string = array(
        'y' => 'year',
        'm' => 'month',
        'd' => 'day',
    );

    foreach ($string as $k => &$v) {
        if ($diff->$k) {
            $v = $diff->$k . ' ' . $v . ($diff->$k > 1 ? 's' : '');
        } else {
            unset($string[$k]);
        }
    }

    if (!$full) $string = array_slice($string, 0, 1);
    return $string ? implode(', ', $string) . ' ago' : 'just now';
}
?>