<?php
// Start session only if none active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include configuration and functions
require_once 'config.php';
require_once 'functions.php';

// Check if user is already logged in, redirect to appropriate dashboard
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    switch ($_SESSION['role']) {
        case 'admin':
            header('Location: admin_dashboard.php');
            exit();
        case 'agent':
            header('Location: agent_dashboard.php');
            exit();
        case 'client':
            header('Location: client_dashboard.php');
            exit();
    }
}

// Fetch featured properties from database
$featured_properties = [];
try {
    $conn = getDBConnection();
    
    // Check if listing_date column exists
    $orderByColumn = 'p.prop_id DESC'; // Default fallback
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
        error_log("Could not check for listing_date column: " . $e->getMessage());
    }
    
    // Build query dynamically to handle optional columns
    $sql = "
        SELECT p.*, a.name as agent_name 
        FROM property p 
        LEFT JOIN agent a ON p.agent_id = a.agent_id 
        WHERE p.status = 'Active'
        ORDER BY $orderByColumn 
        LIMIT 8
    ";
    
    $result = $conn->query($sql);
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $featured_properties[] = $row;
        }
    }
    
    if ($conn) {
        $conn->close();
    }
} catch (Exception $e) {
    error_log("Error fetching featured properties: " . $e->getMessage());
    $featured_properties = [];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RealEstate Pro - Find Your Dream Home</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            color: #333;
        }

        /* Header & Navigation */
        .header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            box-shadow: 0 2px 20px rgba(0, 0, 0, 0.1);
            position: fixed;
            width: 100%;
            top: 0;
            z-index: 1000;
        }

        .nav-container {
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 2rem;
        }

        .logo {
            font-size: 1.8rem;
            font-weight: bold;
            background: linear-gradient(45deg, #3498db, #2ecc71);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .nav-menu {
            display: flex;
            gap: 2rem;
            align-items: center;
        }

        .nav-link {
            color: #2c3e50;
            text-decoration: none;
            font-weight: 500;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            transition: all 0.3s ease;
        }

        .nav-link:hover {
            background: rgba(52, 152, 219, 0.1);
            transform: translateY(-2px);
        }

        .login-btn {
            background: #3498db;
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 25px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .login-btn:hover {
            background: #2980b9;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(52, 152, 219, 0.4);
        }

        /* Hero Section */
        .hero {
            padding: 120px 2rem 80px;
            text-align: center;
            background: linear-gradient(rgba(255, 255, 255, 0.1), rgba(255, 255, 255, 0.05));
        }

        .hero h1 {
            font-size: 3.5rem;
            color: white;
            margin-bottom: 1rem;
            text-shadow: 2px 2px 4px rgba(0, 0, 0, 0.3);
        }

        .hero p {
            font-size: 1.3rem;
            color: rgba(255, 255, 255, 0.9);
            margin-bottom: 2rem;
            max-width: 600px;
            margin-left: auto;
            margin-right: auto;
        }

        .cta-buttons {
            display: flex;
            gap: 1rem;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn {
            padding: 1rem 2rem;
            border-radius: 30px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }

        .btn-primary {
            background: #e74c3c;
            color: white;
        }

        .btn-primary:hover {
            background: #c0392b;
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(231, 76, 60, 0.4);
        }

        .btn-secondary {
            background: transparent;
            color: white;
            border: 2px solid white;
        }

        .btn-secondary:hover {
            background: white;
            color: #3498db;
            transform: translateY(-3px);
        }

        /* Property Showcase Section */
        .property-showcase {
            background: rgba(255, 255, 255, 0.98);
            padding: 80px 2rem;
        }

        .section-title {
            text-align: center;
            font-size: 2.5rem;
            color: #2c3e50;
            margin-bottom: 3rem;
        }

        .property-carousel {
            max-width: 1400px;
            margin: 0 auto;
            overflow: hidden;
            position: relative;
        }

        .carousel-track {
            display: flex;
            gap: 2rem;
            animation: scroll 40s linear infinite;
            padding: 1rem 0;
        }

        .carousel-track:hover {
            animation-play-state: paused;
        }

        .property-card {
            min-width: 350px;
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            flex-shrink: 0;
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

        .property-info {
            padding: 1.5rem;
        }

        .property-price {
            font-size: 1.5rem;
            font-weight: bold;
            color: #e74c3c;
            margin-bottom: 0.5rem;
        }

        .property-address {
            color: #7f8c8d;
            margin-bottom: 1rem;
            font-size: 0.9rem;
        }

        .property-features {
            display: flex;
            gap: 1rem;
            margin-bottom: 1rem;
            font-size: 0.9rem;
            color: #7f8c8d;
        }

        .property-feature {
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }

        .offer-btn {
            display: block;
            width: 100%;
            padding: 0.75rem;
            background: #3498db;
            color: white;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
            text-decoration: none;
        }

        .offer-btn:hover {
            background: #2980b9;
            transform: translateY(-2px);
        }

        @keyframes scroll {
            0% {
                transform: translateX(0);
            }

            100% {
                transform: translateX(calc(-350px * 6 - 2rem * 6));
            }
        }

        /* Enhanced Features Section */
        .features {
            background: rgba(255, 255, 255, 0.95);
            padding: 80px 2rem;
            position: relative;
            overflow: hidden;
        }

        .features::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 2px;
            background: linear-gradient(90deg, transparent, #3498db, transparent);
            animation: shimmer 3s infinite;
        }

        .features-grid {
            max-width: 1200px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 3rem;
        }

        .feature-card {
            background: white;
            padding: 3rem 2rem;
            border-radius: 25px;
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.08);
            text-align: center;
            transition: all 0.2s ease;
            position: relative;
            overflow: hidden;
            border: 2px solid transparent;
            cursor: pointer;
        }

        .feature-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(52, 152, 219, 0.1), transparent);
            transition: left 0.6s ease;
        }

        .feature-card:hover::before {
            left: 100%;
        }

        .feature-card:hover {
            transform: translateY(-15px) scale(1.02);
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.15);
            border-color: #3498db;
        }

        .feature-card.active {
            transform: translateY(-10px);
            box-shadow: 0 20px 50px rgba(52, 152, 219, 0.2);
            border-color: #3498db;
        }

        .feature-icon {
            font-size: 4rem;
            margin-bottom: 2rem;
            transition: all 0.4s ease;
            display: inline-block;
        }

        .feature-card:hover .feature-icon {
            transform: scale(1.2) rotate(5deg);
            filter: brightness(1.2);
        }

        .feature-card.active .feature-icon {
            transform: scale(1.1);
        }

        .feature-card h3 {
            color: #2c3e50;
            margin-bottom: 1.5rem;
            font-size: 1.8rem;
            font-weight: 700;
            transition: color 0.3s ease;
        }

        .feature-card:hover h3 {
            color: #3498db;
        }

        .feature-card p {
            color: #7f8c8d;
            line-height: 1.8;
            font-size: 1.1rem;
            transition: color 0.3s ease;
            margin-bottom: 2rem;
        }

        .feature-stats {
            display: flex;
            justify-content: space-around;
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 1px solid #ecf0f1;
            opacity: 0;
            transform: translateY(20px);
            transition: all 0.4s ease;
        }

        .feature-card:hover .feature-stats,
        .feature-card.active .feature-stats {
            opacity: 1;
            transform: translateY(0);
        }

        .stat {
            text-align: center;
        }

        .stat-number {
            font-size: 1.5rem;
            font-weight: bold;
            color: #3498db;
            display: block;
        }

        .stat-label {
            font-size: 0.8rem;
            color: #7f8c8d;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .feature-highlight {
            position: absolute;
            top: -10px;
            right: -10px;
            background: #e74c3c;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            transform: rotate(5deg);
            box-shadow: 0 5px 15px rgba(231, 76, 60, 0.3);
        }

        @keyframes shimmer {

            0%,
            100% {
                opacity: 0.5;
            }

            50% {
                opacity: 1;
            }
        }

        .feature-pulse {
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% {
                transform: scale(1);
            }

            50% {
                transform: scale(1.05);
            }

            100% {
                transform: scale(1);
            }
        }

        /* Login Options Section */
        .login-options {
            padding: 80px 2rem;
            background: linear-gradient(rgba(255, 255, 255, 0.1), rgba(255, 255, 255, 0.05));
        }

        .login-cards {
            max-width: 1000px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 2rem;
        }

        .login-card {
            background: rgba(255, 255, 255, 0.95);
            padding: 3rem 2rem;
            border-radius: 20px;
            text-align: center;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
        }

        .login-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
        }

        .login-icon {
            font-size: 4rem;
            margin-bottom: 1.5rem;
        }

        .login-card h3 {
            color: #2c3e50;
            margin-bottom: 1rem;
            font-size: 1.8rem;
        }

        .login-card p {
            color: #7f8c8d;
            margin-bottom: 2rem;
            line-height: 1.6;
        }

        .role-btn {
            display: inline-block;
            padding: 1rem 2rem;
            background: #3498db;
            color: white;
            text-decoration: none;
            border-radius: 25px;
            font-weight: 600;
            transition: all 0.3s ease;
            border: 2px solid #3498db;
        }

        .role-btn:hover {
            background: transparent;
            color: #3498db;
            transform: translateY(-3px);
        }

        .admin-card {
            border-top: 4px solid #e74c3c;
        }

        .agent-card {
            border-top: 4px solid #f39c12;
        }

        .client-card {
            border-top: 4px solid #27ae60;
        }

        /* Stats Section */
        .stats {
            background: rgba(255, 255, 255, 0.95);
            padding: 60px 2rem;
        }

        .stats-grid {
            max-width: 1000px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 2rem;
            text-align: center;
        }

        .stat-item h3 {
            font-size: 2.5rem;
            color: #3498db;
            margin-bottom: 0.5rem;
        }

        .stat-item p {
            color: #7f8c8d;
            font-weight: 600;
        }

        /* Footer */
        .footer {
            background: #2c3e50;
            color: white;
            padding: 3rem 2rem;
            text-align: center;
        }

        .footer-content {
            max-width: 1200px;
            margin: 0 auto;
        }

        .footer-links {
            display: flex;
            justify-content: center;
            gap: 2rem;
            margin: 2rem 0;
            flex-wrap: wrap;
        }

        .footer-link {
            color: #bdc3c7;
            text-decoration: none;
            transition: color 0.3s ease;
        }

        .footer-link:hover {
            color: #3498db;
        }

        /* Signup Section */
        .signup-section {
            background: rgba(255, 255, 255, 0.98);
            padding: 80px 2rem;
            min-height: 80vh;
            display: none; /* Hidden by default */
            align-items: center;
            justify-content: center;
        }
        
        .signup-section.show {
            display: flex; /* Show when .show class is added */
        }

        .signup-container {
            max-width: 500px;
            width: 100%;
        }

        .signup-card {
            background: white;
            padding: 3rem;
            border-radius: 25px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
            animation: fadeInUp 0.8s ease-out;
        }

        .signup-card h2 {
            font-size: 2rem;
            color: #2c3e50;
            margin-bottom: 0.5rem;
            text-align: center;
        }

        .signup-card > p {
            text-align: center;
            color: #7f8c8d;
            margin-bottom: 2rem;
            font-size: 1rem;
        }

        .signup-form {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group label {
            color: #2c3e50;
            font-weight: 600;
            margin-bottom: 0.5rem;
            font-size: 0.95rem;
        }

        .form-group input {
            padding: 1rem;
            border: 2px solid #ecf0f1;
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s ease;
            font-family: inherit;
        }

        .form-group input:focus {
            outline: none;
            border-color: #3498db;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1);
        }

        .form-group small {
            color: #7f8c8d;
            font-size: 0.85rem;
            margin-top: 0.3rem;
        }

        .signup-btn {
            background: linear-gradient(135deg, #3498db 0%, #2980b9 100%);
            color: white;
            padding: 1rem 2rem;
            border: none;
            border-radius: 25px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            margin-top: 0.5rem;
        }

        .signup-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(52, 152, 219, 0.4);
        }

        .signup-btn:active {
            transform: translateY(-1px);
        }

        .signup-footer {
            text-align: center;
            margin-top: 1.5rem;
            color: #7f8c8d;
            font-size: 0.95rem;
        }

        .signup-footer a {
            color: #3498db;
            text-decoration: none;
            font-weight: 600;
            transition: color 0.3s ease;
        }

        .signup-footer a:hover {
            color: #2980b9;
            text-decoration: underline;
        }

        .alert {
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            font-size: 0.95rem;
        }

        .alert-error {
            background: #fee;
            color: #c0392b;
            border: 2px solid #e74c3c;
        }

        .alert-success {
            background: #d4edda;
            color: #27ae60;
            border: 2px solid #2ecc71;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .signup-card {
                padding: 2rem 1.5rem;
            }

            .signup-section {
                padding: 60px 1rem;
            }
            .nav-container {
                flex-direction: column;
                gap: 1rem;
                padding: 1rem;
            }

            .nav-menu {
                flex-wrap: wrap;
                justify-content: center;
            }

            .hero h1 {
                font-size: 2.5rem;
            }

            .hero p {
                font-size: 1.1rem;
            }

            .cta-buttons {
                flex-direction: column;
                align-items: center;
            }

            .btn {
                width: 100%;
                max-width: 300px;
                text-align: center;
            }

            .section-title {
                font-size: 2rem;
            }

            .feature-card,
            .login-card {
                padding: 2rem 1.5rem;
            }

            .property-card {
                min-width: 280px;
            }

            .carousel-track {
                animation: scroll-mobile 30s linear infinite;
            }

            @keyframes scroll-mobile {
                0% {
                    transform: translateX(0);
                }

                100% {
                    transform: translateX(calc(-280px * 6 - 2rem * 6));
                }
            }

            .features-grid {
                grid-template-columns: 1fr;
                gap: 2rem;
            }

            .feature-card:hover {
                transform: translateY(-5px) scale(1.01);
            }
        }

        /* Animations */
        .fade-in {
            animation: fadeInUp 0.8s ease-out forwards;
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
    <!-- Header -->
    <header class="header">
        <div class="nav-container">
            <div class="logo">🏠 RealEstate Management</div>
            <nav class="nav-menu">
                <a href="#showcase" class="nav-link">Featured</a>
                <a href="#features" class="nav-link">Features</a>
                <a href="#signup" class="nav-link">Sign Up</a>
                <a href="#login" class="nav-link">Login</a>
                <a href="#about" class="nav-link">About</a>
                <a href="login.php" class="login-btn">Sign In</a>
            </nav>
        </div>
    </header>

    <!-- Hero Section -->
    <section class="hero">
        <div class="hero-content">
            <h1 class="fade-in">Find Your Dream Home Today</h1>
            <p class="fade-in" style="animation-delay: 0.2s;">Discover the perfect property with our comprehensive real estate platform. Whether you're buying, selling, or managing properties, we've got you covered.</p>
            <div class="cta-buttons fade-in" style="animation-delay: 0.4s;">
                <a href="#showcase" class="btn btn-primary">View Properties</a>
                <a href="#features" class="btn btn-secondary">Learn More</a>
                <a href="#signup" class="btn btn-secondary">Sign Up Free</a>
            </div>
        </div>
    </section>

    <!-- Signup Section (Hidden by default, shown when Sign Up button is clicked) -->
    <section id="signup" class="signup-section<?php echo (isset($_GET['signup_error']) || isset($_GET['signup_success'])) ? ' show' : ''; ?>">
        <div class="signup-container">
            <div class="signup-card fade-in">
                <h2>Create Your Free Account</h2>
                <p>Join thousands of happy clients finding their dream homes</p>
                
                <?php if (isset($_GET['signup_error'])): ?>
                    <div class="alert alert-error">
                        <?php echo htmlspecialchars($_GET['signup_error']); ?>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($_GET['signup_success'])): ?>
                    <div class="alert alert-success">
                        Account created successfully! You can now login.
                    </div>
                <?php endif; ?>

                <form method="POST" action="signup.php" class="signup-form" id="signupForm">
                    <div class="form-group">
                        <label for="name">Full Name *</label>
                        <input type="text" id="name" name="name" required placeholder="Enter your full name">
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email Address *</label>
                        <input type="email" id="email" name="email" required placeholder="your.email@example.com">
                        <small>This will be your username for login</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="password">Password *</label>
                        <input type="password" id="password" name="password" required placeholder="Minimum 6 characters" minlength="6">
                        <small>Must be at least 6 characters long</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password">Confirm Password *</label>
                        <input type="password" id="confirm_password" name="confirm_password" required placeholder="Re-enter your password">
                    </div>
                    
                    <button type="submit" name="signup" class="signup-btn">
                        <span>🚀</span> Create Account
                    </button>
                    
                    <p class="signup-footer">
                        Already have an account? <a href="login.php">Login here</a>
                    </p>
                </form>
            </div>
        </div>
    </section>

    <!-- Property Showcase Section -->
    <section id="showcase" class="property-showcase">
        <h2 class="section-title">Featured Properties</h2>
        <div class="property-carousel">
            <div class="carousel-track">
                <?php if (!empty($featured_properties)): ?>
                    <?php foreach ($featured_properties as $index => $property): ?>
                        <div class="property-card fade-in" style="animation-delay: <?php echo ($index * 0.1); ?>s;">
                            <?php 
                            // Get property image
                            $imageSrc = 'https://images.unsplash.com/photo-1568605114967-8130f3a36994?w=400&h=300&fit=crop'; // Default placeholder
                            if (!empty($property['image_url'])) {
                                $imagePath = 'uploads/' . htmlspecialchars($property['image_url']);
                                if (file_exists($imagePath)) {
                                    $imageSrc = $imagePath;
                                }
                            }
                            
                            // Get property details
                            $address = htmlspecialchars($property['address'] ?? 'N/A');
                            $type = htmlspecialchars($property['type'] ?? 'Property');
                            $price = $property['price'] ?? 0;
                            $bedrooms = $property['bedrooms'] ?? 0;
                            $bathrooms = $property['bathrooms'] ?? 0;
                            $square_feet = $property['square_feet'] ?? 0;
                            $prop_id = $property['prop_id'] ?? 0;
                            ?>
                            <img src="<?php echo $imageSrc; ?>" 
                                 alt="<?php echo htmlspecialchars($type . ' - ' . $address); ?>" 
                                 class="property-image"
                                 onerror="this.src='https://images.unsplash.com/photo-1568605114967-8130f3a36994?w=400&h=300&fit=crop';">
                            <div class="property-info">
                                <div class="property-price"><?php echo formatCurrency($price, 0); ?></div>
                                <div class="property-address"><?php echo $address; ?></div>
                                <div class="property-features">
                                    <?php if ($bedrooms > 0): ?>
                                        <span class="property-feature">🛏️ <?php echo $bedrooms; ?> beds</span>
                                    <?php endif; ?>
                                    <?php if ($bathrooms > 0): ?>
                                        <span class="property-feature">🛁 <?php echo $bathrooms; ?> baths</span>
                                    <?php endif; ?>
                                    <?php if ($square_feet > 0): ?>
                                        <span class="property-feature">📏 <?php echo number_format($square_feet); ?> sqft</span>
                                    <?php endif; ?>
                                </div>
                                <a href="<?php echo isset($_SESSION['logged_in']) && $_SESSION['role'] === 'client' ? 'property_details.php?id=' . $prop_id : 'login.php'; ?>" class="offer-btn">
                                    <?php echo isset($_SESSION['logged_in']) && $_SESSION['role'] === 'client' ? 'View Details' : 'Make an Offer'; ?>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <!-- Show placeholder if no properties -->
                    <div class="property-card fade-in">
                        <img src="https://images.unsplash.com/photo-1568605114967-8130f3a36994?w=400&h=300&fit=crop" alt="No Properties" class="property-image">
                        <div class="property-info">
                            <div class="property-price">No Properties Available</div>
                            <div class="property-address">Check back soon for new listings</div>
                            <div class="property-features">
                                <span class="property-feature">Coming Soon</span>
                            </div>
                            <a href="login.php" class="offer-btn">Sign Up to Get Notified</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Enhanced Features Section -->
    <section id="features" class="features">
        <h2 class="section-title">Why Choose RealEstate Pro?</h2>
        <div class="features-grid">
            <div class="feature-card fade-in" data-feature="listings">
                <div class="feature-highlight">Most Popular</div>
                <div class="feature-icon feature-pulse">🏠</div>
                <h3>Extensive Property Listings</h3>
                <p>Browse through thousands of verified properties with detailed information, high-quality images, and virtual tours. Our comprehensive database ensures you find exactly what you're looking for.</p>
                <div class="feature-stats">
                    <div class="stat">
                        <span class="stat-number">5,000+</span>
                        <span class="stat-label">Properties</span>
                    </div>
                    <div class="stat">
                        <span class="stat-number">24/7</span>
                        <span class="stat-label">Updates</span>
                    </div>
                </div>
            </div>

            <div class="feature-card fade-in" data-feature="agents" style="animation-delay: 0.2s;">
                <div class="feature-icon">👨‍💼</div>
                <h3>Expert Agents</h3>
                <p>Connect with certified real estate professionals who understand your needs and guide you through the process. Our agents have an average of 8+ years of experience in the industry.</p>
                <div class="feature-stats">
                    <div class="stat">
                        <span class="stat-number">200+</span>
                        <span class="stat-label">Agents</span>
                    </div>
                    <div class="stat">
                        <span class="stat-number">98%</span>
                        <span class="stat-label">Satisfaction</span>
                    </div>
                </div>
            </div>

            <div class="feature-card fade-in" data-feature="transactions" style="animation-delay: 0.4s;">
                <div class="feature-icon">💰</div>
                <h3>Smart Transactions</h3>
                <p>Streamlined offer management, secure transactions, and complete transparency throughout your real estate journey. Our platform ensures a smooth and efficient process from start to finish.</p>
                <div class="feature-stats">
                    <div class="stat">
                        <span class="stat-number">$2.5B+</span>
                        <span class="stat-label">Processed</span>
                    </div>
                    <div class="stat">
                        <span class="stat-number">99.9%</span>
                        <span class="stat-label">Secure</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Login Options Section -->
    <section id="login" class="login-options">
        <h2 class="section-title" style="color: white;">Access Your Dashboard</h2>
        <div class="login-cards">
            <div class="login-card admin-card fade-in">
                <div class="login-icon">👑</div>
                <h3>Administrator</h3>
                <p>Manage the entire real estate system, oversee agents, monitor transactions, and generate comprehensive reports.</p>
                <a href="login.php?role=admin" class="role-btn">Admin Login</a>
            </div>
            <div class="login-card agent-card fade-in" style="animation-delay: 0.2s;">
                <div class="login-icon">👨‍💼</div>
                <h3>Real Estate Agent</h3>
                <p>Manage your property listings, connect with clients, schedule viewings, and track your sales performance.</p>
                <a href="login.php?role=agent" class="role-btn">Agent Login</a>
            </div>
            <div class="login-card client-card fade-in" style="animation-delay: 0.4s;">
                <div class="login-icon">👥</div>
                <h3>Client</h3>
                <p>Browse properties, make offers, schedule viewings, and track your home search journey with ease.</p>
                <a href="login.php?role=client" class="role-btn">Client Login</a>
            </div>
        </div>
    </section>

    <!-- Stats Section -->
    <section class="stats">
        <div class="stats-grid">
            <div class="stat-item fade-in">
                <h3>500+</h3>
                <p>Properties Listed</p>
            </div>
            <div class="stat-item fade-in" style="animation-delay: 0.1s;">
                <h3>50+</h3>
                <p>Certified Agents</p>
            </div>
            <div class="stat-item fade-in" style="animation-delay: 0.2s;">
                <h3>1,200+</h3>
                <p>Happy Clients</p>
            </div>
            <div class="stat-item fade-in" style="animation-delay: 0.3s;">
                <h3>$250M+</h3>
                <p>In Transactions</p>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer id="about" class="footer">
        <div class="footer-content">
            <h3>🏠 RealEstate Pro</h3>
            <p>Your trusted partner in rea<!-- Enhanced Footer Section -->
            <footer id="about" class="footer">
                <div class="footer-content">
                    <!-- Main Footer Grid -->
                    <div class="footer-grid">
                        <!-- Company Info -->
                        <div class="footer-section">
                            <div class="footer-logo">
                                <span class="logo-icon">🏠</span>
                                <h3>RealEstate Pro</h3>
                            </div>
                            <p class="footer-description">
                                Your trusted partner in finding dream homes and making smart real estate investments.
                                We connect buyers with their perfect properties and sellers with qualified buyers.
                            </p>
                            <div class="social-links">
                                <a href="#" class="social-link">
                                    <span class="social-icon">📘</span>
                                </a>
                                <a href="#" class="social-link">
                                    <span class="social-icon">📷</span>
                                </a>
                                <a href="#" class="social-link">
                                    <span class="social-icon">🐦</span>
                                </a>
                                <a href="#" class="social-link">
                                    <span class="social-icon">💼</span>
                                </a>
                            </div>
                        </div>

                        <!-- Quick Links -->
                        <div class="footer-section">
                            <h4 class="footer-title">Quick Links</h4>
                            <div class="footer-links-grid">
                                <a href="#showcase" class="footer-link">Featured Properties</a>
                                <a href="#features" class="footer-link">Why Choose Us</a>
                                <a href="login.php" class="footer-link">Login</a>
                                <a href="#about" class="footer-link">About Us</a>
                                <a href="#" class="footer-link">Property Guides</a>
                                <a href="#" class="footer-link">Investment Tips</a>
                            </div>
                        </div>

                        <!-- Contact Information -->
                        <div class="footer-section">
                            <h4 class="footer-title">Get In Touch</h4>
                            <div class="contact-info">
                                <div class="contact-item">
                                    <span class="contact-icon">📞</span>
                                    <div class="contact-details">
                                        <span class="contact-label">Call Us Now</span>
                                        <a href="tel:+1-555-PROPERTY" class="contact-value">+1 (555) 776-7389</a>
                                    </div>
                                </div>
                                <div class="contact-item">
                                    <span class="contact-icon">✉️</span>
                                    <div class="contact-details">
                                        <span class="contact-label">Email Us</span>
                                        <a href="mailto:info@realestatepro.com" class="contact-value">info@realestatepro.com</a>
                                    </div>
                                </div>
                                <div class="contact-item">
                                    <span class="contact-icon">📍</span>
                                    <div class="contact-details">
                                        <span class="contact-label">Visit Office</span>
                                        <span class="contact-value">123 Business Ave, Suite 100<br>New York, NY 10001</span>
                                    </div>
                                </div>
                                <div class="contact-item">
                                    <span class="contact-icon">🕒</span>
                                    <div class="contact-details">
                                        <span class="contact-label">Business Hours</span>
                                        <span class="contact-value">Mon-Fri: 9AM-6PM<br>Sat: 10AM-4PM</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Property Hotline -->
                        <div class="footer-section">
                            <div class="hotline-card">
                                <div class="hotline-icon">🔥</div>
                                <h4>Property Hotline</h4>
                                <p>Interested in any property? Speak directly with our agents!</p>
                                <div class="hotline-numbers">
                                    <div class="hotline-item">
                                        <span class="hotline-label">Sales</span>
                                        <a href="tel:+1-555-PROP-SALE" class="hotline-number">+1 (555) 776-7725</a>
                                    </div>
                                    <div class="hotline-item">
                                        <span class="hotline-label">Rentals</span>
                                        <a href="tel:+1-555-RENT-NOW" class="hotline-number">+1 (555) 736-8669</a>
                                    </div>
                                    <div class="hotline-item">
                                        <span class="hotline-label">Emergency</span>
                                        <a href="tel:+1-555-URGENT-RE" class="hotline-number">+1 (555) 874-3681</a>
                                    </div>
                                </div>
                                <button class="callback-btn" onclick="requestCallback()">
                                    <span class="btn-icon">📞</span>
                                    Request Call Back
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Footer Bottom -->
                    <div class="footer-bottom">
                        <div class="footer-bottom-content">
                            <div class="legal-links">
                                <a href="#" class="legal-link">Privacy Policy</a>
                                <span class="separator">•</span>
                                <a href="#" class="legal-link">Terms of Service</a>
                                <span class="separator">•</span>
                                <a href="#" class="legal-link">Cookie Policy</a>
                                <span class="separator">•</span>
                                <a href="#" class="legal-link">Disclaimer</a>
                            </div>
                            <div class="copyright">
                                <p>&copy; 2025 RealEstate Pro. All rights reserved. | Making Dreams Addressable 🏡</p>
                            </div>
                        </div>
                    </div>
                </div>
            </footer>

            <style>
                /* Enhanced Footer Styles */
                .footer {
                    background: linear-gradient(135deg, #2c3e50 0%, #34495e 100%);
                    color: white;
                    padding: 4rem 2rem 1rem;
                    position: relative;
                    overflow: hidden;
                }

                .footer::before {
                    content: '';
                    position: absolute;
                    top: 0;
                    left: 0;
                    right: 0;
                    height: 3px;
                    background: linear-gradient(90deg, #3498db, #e74c3c, #f39c12, #2ecc71);
                }

                .footer-content {
                    max-width: 1400px;
                    margin: 0 auto;
                }

                .footer-grid {
                    display: grid;
                    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
                    gap: 3rem;
                    margin-bottom: 3rem;
                }

                .footer-section {
                    animation: fadeInUp 0.6s ease-out;
                }

                .footer-logo {
                    display: flex;
                    align-items: center;
                    gap: 1rem;
                    margin-bottom: 1.5rem;
                }

                .logo-icon {
                    font-size: 2.5rem;
                    filter: drop-shadow(0 4px 8px rgba(52, 152, 219, 0.3));
                }

                .footer-logo h3 {
                    font-size: 1.8rem;
                    background: linear-gradient(45deg, #3498db, #2ecc71);
                    -webkit-background-clip: text;
                    -webkit-text-fill-color: transparent;
                    background-clip: text;
                    margin: 0;
                }

                .footer-description {
                    color: #bdc3c7;
                    line-height: 1.6;
                    margin-bottom: 2rem;
                    font-size: 1rem;
                }

                .social-links {
                    display: flex;
                    gap: 1rem;
                }

                .social-link {
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    width: 45px;
                    height: 45px;
                    background: rgba(255, 255, 255, 0.1);
                    border-radius: 50%;
                    transition: all 0.3s ease;
                    backdrop-filter: blur(10px);
                }

                .social-link:hover {
                    background: #3498db;
                    transform: translateY(-3px);
                    box-shadow: 0 8px 20px rgba(52, 152, 219, 0.4);
                }

                .social-icon {
                    font-size: 1.2rem;
                }

                .footer-title {
                    color: white;
                    font-size: 1.3rem;
                    margin-bottom: 1.5rem;
                    position: relative;
                    padding-bottom: 0.5rem;
                }

                .footer-title::after {
                    content: '';
                    position: absolute;
                    bottom: 0;
                    left: 0;
                    width: 40px;
                    height: 2px;
                    background: #3498db;
                }

                .footer-links-grid {
                    display: flex;
                    flex-direction: column;
                    gap: 0.8rem;
                }

                .footer-link {
                    color: #bdc3c7;
                    text-decoration: none;
                    transition: all 0.3s ease;
                    padding: 0.3rem 0;
                    position: relative;
                }

                .footer-link:hover {
                    color: #3498db;
                    transform: translateX(8px);
                }

                .footer-link::before {
                    content: '▸';
                    position: absolute;
                    left: -15px;
                    opacity: 0;
                    transition: all 0.3s ease;
                }

                .footer-link:hover::before {
                    opacity: 1;
                    left: -10px;
                }

                .contact-info {
                    display: flex;
                    flex-direction: column;
                    gap: 1.2rem;
                }

                .contact-item {
                    display: flex;
                    align-items: flex-start;
                    gap: 1rem;
                }

                .contact-icon {
                    font-size: 1.2rem;
                    margin-top: 0.2rem;
                    flex-shrink: 0;
                }

                .contact-details {
                    display: flex;
                    flex-direction: column;
                }

                .contact-label {
                    font-size: 0.85rem;
                    color: #95a5a6;
                    margin-bottom: 0.2rem;
                }

                .contact-value {
                    color: #ecf0f1;
                    text-decoration: none;
                    font-weight: 500;
                    transition: color 0.3s ease;
                }

                .contact-value:hover {
                    color: #3498db;
                }

                .hotline-card {
                    background: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%);
                    padding: 2rem;
                    border-radius: 15px;
                    text-align: center;
                    box-shadow: 0 15px 35px rgba(231, 76, 60, 0.3);
                    position: relative;
                    overflow: hidden;
                }

                .hotline-card::before {
                    content: '';
                    position: absolute;
                    top: -50%;
                    left: -50%;
                    width: 200%;
                    height: 200%;
                    background: linear-gradient(45deg, transparent, rgba(255, 255, 255, 0.1), transparent);
                    transform: rotate(45deg);
                    animation: shine 3s infinite;
                }

                .hotline-icon {
                    font-size: 3rem;
                    margin-bottom: 1rem;
                    filter: drop-shadow(0 4px 8px rgba(0, 0, 0, 0.3));
                }

                .hotline-card h4 {
                    color: white;
                    margin-bottom: 1rem;
                    font-size: 1.4rem;
                }

                .hotline-card p {
                    color: rgba(255, 255, 255, 0.9);
                    margin-bottom: 1.5rem;
                    font-size: 0.95rem;
                }

                .hotline-numbers {
                    display: flex;
                    flex-direction: column;
                    gap: 0.8rem;
                    margin-bottom: 1.5rem;
                }

                .hotline-item {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    background: rgba(255, 255, 255, 0.1);
                    padding: 0.8rem;
                    border-radius: 8px;
                    backdrop-filter: blur(10px);
                }

                .hotline-label {
                    color: white;
                    font-weight: 600;
                    font-size: 0.9rem;
                }

                .hotline-number {
                    color: white;
                    text-decoration: none;
                    font-weight: bold;
                    transition: all 0.3s ease;
                }

                .hotline-number:hover {
                    color: #f1c40f;
                    transform: scale(1.05);
                }

                .callback-btn {
                    background: white;
                    color: #e74c3c;
                    border: none;
                    padding: 1rem 1.5rem;
                    border-radius: 25px;
                    font-weight: 600;
                    cursor: pointer;
                    transition: all 0.3s ease;
                    display: flex;
                    align-items: center;
                    gap: 0.5rem;
                    margin: 0 auto;
                    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
                }

                .callback-btn:hover {
                    background: #f1c40f;
                    color: #2c3e50;
                    transform: translateY(-3px);
                    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.3);
                }

                .btn-icon {
                    font-size: 1.1rem;
                }

                .footer-bottom {
                    border-top: 1px solid rgba(255, 255, 255, 0.1);
                    padding-top: 2rem;
                }

                .footer-bottom-content {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    flex-wrap: wrap;
                    gap: 1rem;
                }

                .legal-links {
                    display: flex;
                    align-items: center;
                    gap: 0.5rem;
                    flex-wrap: wrap;
                }

                .legal-link {
                    color: #95a5a6;
                    text-decoration: none;
                    font-size: 0.9rem;
                    transition: color 0.3s ease;
                }

                .legal-link:hover {
                    color: #3498db;
                }

                .separator {
                    color: #95a5a6;
                }

                .copyright {
                    color: #95a5a6;
                    font-size: 0.9rem;
                }

                .copyright p {
                    margin: 0;
                }

                @keyframes shine {
                    0% {
                        transform: rotate(45deg) translateX(-100%);
                    }

                    100% {
                        transform: rotate(45deg) translateX(100%);
                    }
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

                /* Responsive Design */
                @media (max-width: 768px) {
                    .footer {
                        padding: 3rem 1rem 1rem;
                    }

                    .footer-grid {
                        grid-template-columns: 1fr;
                        gap: 2rem;
                    }

                    .footer-bottom-content {
                        flex-direction: column;
                        text-align: center;
                    }

                    .hotline-item {
                        flex-direction: column;
                        gap: 0.5rem;
                        text-align: center;
                    }

                    .social-links {
                        justify-content: center;
                    }
                }
            </style>

            <script>
                function requestCallback() {
                    const name = prompt("Please enter your name:");
                    const phone = prompt("Please enter your phone number:");

                    if (name && phone) {
                        alert(`Thank you ${name}! Our agent will call you at ${phone} within 15 minutes.`);
                        // In a real application, you would send this data to your server
                    } else {
                        alert("Please provide both name and phone number for callback.");
                    }
                }

                // Add scroll animation for footer sections
                document.addEventListener('DOMContentLoaded', function() {
                    const footerSections = document.querySelectorAll('.footer-section');

                    const observer = new IntersectionObserver((entries) => {
                        entries.forEach((entry, index) => {
                            if (entry.isIntersecting) {
                                setTimeout(() => {
                                    entry.target.style.animation = `fadeInUp 0.6s ease-out ${index * 0.1}s forwards`;
                                }, 100);
                            }
                        });
                    }, {
                        threshold: 0.1
                    });

                    footerSections.forEach(section => {
                        section.style.opacity = '0';
                        observer.observe(section);
                    });
                });
            </script>

            <script>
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
                    });

                    fadeElements.forEach(element => {
                        element.style.animationPlayState = 'paused';
                        observer.observe(element);
                    });

                    // Smooth scrolling for navigation links
                    // Handle signup section visibility
                    const signupSection = document.getElementById('signup');
                    
                    // Show signup form if there's an error or success message (from redirect)
                    if (signupSection && (window.location.search.includes('signup_error') || window.location.search.includes('signup_success'))) {
                        signupSection.classList.add('show');
                        setTimeout(() => {
                            signupSection.scrollIntoView({
                                behavior: 'smooth',
                                block: 'start'
                            });
                        }, 100);
                    }
                    
                    // Handle signup button clicks
                    document.querySelectorAll('a[href="#signup"]').forEach(anchor => {
                        anchor.addEventListener('click', function(e) {
                            e.preventDefault();
                            if (signupSection) {
                                signupSection.classList.add('show');
                                setTimeout(() => {
                                    signupSection.scrollIntoView({
                                        behavior: 'smooth',
                                        block: 'start'
                                    });
                                }, 100);
                            }
                        });
                    });
                    
                    // Handle other anchor links (non-signup)
                    document.querySelectorAll('a[href^="#"]:not([href="#signup"])').forEach(anchor => {
                        anchor.addEventListener('click', function(e) {
                            e.preventDefault();
                            const target = document.querySelector(this.getAttribute('href'));
                            if (target) {
                                target.scrollIntoView({
                                    behavior: 'smooth',
                                    block: 'start'
                                });
                            }
                        });
                    });

                    // Password confirmation validation
                    const signupForm = document.getElementById('signupForm');
                    if (signupForm) {
                        const password = document.getElementById('password');
                        const confirmPassword = document.getElementById('confirm_password');

                        signupForm.addEventListener('submit', function(e) {
                            if (password.value !== confirmPassword.value) {
                                e.preventDefault();
                                alert('Passwords do not match!');
                                confirmPassword.focus();
                                return false;
                            }
                        });

                        // Real-time password match indicator
                        confirmPassword.addEventListener('input', function() {
                            if (this.value && password.value) {
                                if (this.value === password.value) {
                                    this.style.borderColor = '#2ecc71';
                                } else {
                                    this.style.borderColor = '#e74c3c';
                                }
                            } else {
                                this.style.borderColor = '#ecf0f1';
                            }
                        });
                    }

                    // Pause carousel on hover
                    const carouselTrack = document.querySelector('.carousel-track');
                    carouselTrack.addEventListener('mouseenter', () => {
                        carouselTrack.style.animationPlayState = 'paused';
                    });

                    carouselTrack.addEventListener('mouseleave', () => {
                        carouselTrack.style.animationPlayState = 'running';
                    });

                    // Enhanced feature cards interaction
                    const featureCards = document.querySelectorAll('.feature-card');

                    featureCards.forEach(card => {
                        card.addEventListener('click', function() {
                            // Remove active class from all cards
                            featureCards.forEach(c => c.classList.remove('active'));
                            // Add active class to clicked card
                            this.classList.add('active');
                        });

                        card.addEventListener('mouseenter', function() {
                            this.style.zIndex = '10';
                        });

                        card.addEventListener('mouseleave', function() {
                            this.style.zIndex = '1';
                        });
                    });

                    // Auto-rotate active feature card
                    let currentFeature = 0;

                    function rotateFeatures() {
                        featureCards.forEach(card => card.classList.remove('active'));
                        featureCards[currentFeature].classList.add('active');
                        currentFeature = (currentFeature + 1) % featureCards.length;
                    }

                    // Start auto-rotation every 5 seconds
                    setInterval(rotateFeatures, 5000);

                    // Add parallax effect to feature cards on scroll
                    window.addEventListener('scroll', function() {
                        const scrolled = window.pageYOffset;
                        const featuresSection = document.querySelector('.features');
                        const featuresRect = featuresSection.getBoundingClientRect();

                        if (featuresRect.top < window.innerHeight && featuresRect.bottom > 0) {
                            const rate = scrolled * -0.5;
                            featureCards.forEach((card, index) => {
                                const delay = index * 100;
                                card.style.transform = `translateY(${rate + delay}px)`;
                            });
                        }
                    });
                });
            </script>
</body>

</html>