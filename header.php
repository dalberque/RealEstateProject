<?php
// includes/header.php - Common header
?>
<header>
    <nav>
        <a href="index.php">Home</a>
        <a href="properties.php">Properties</a>
        <?php if (isset($_SESSION['logged_in'])): ?>
            <a href="logout.php">Logout</a>
            <span>Welcome, <?php echo $_SESSION['name']; ?> (<?php echo $_SESSION['role']; ?>)</span>
        <?php else: ?>
            <a href="login.php">Login</a>
        <?php endif; ?>
    </nav>
</header>