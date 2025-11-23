<?php
// debug_login_process.php - Debug the login process
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

echo "<h3>Login Process Debug</h3>";

if ($_POST) {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? '';

    echo "Received:<br>";
    echo "Username: <strong>$username</strong><br>";
    echo "Password: <strong>$password</strong><br>";
    echo "Role: <strong>$role</strong><br>";
    echo "<hr>";

    // Test password verification
    $test_hash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
    $password_correct = password_verify('password', $test_hash);

    echo "Password verification test: ";
    echo $password_correct ? "✓ 'password' matches hash" : "✗ 'password' does NOT match hash";
    echo "<br><hr>";

    // Test database connection and query
    try {
        $conn = new mysqli('127.0.0.1', 'root', '', 'realestatedb');

        switch ($role) {
            case 'admin':
                $stmt = $conn->prepare("SELECT admin_id, username, password, name FROM admin WHERE username = ?");
                break;
            case 'agent':
                $stmt = $conn->prepare("SELECT agent_id, name, license_no, contact, password FROM agent WHERE license_no = ? OR contact LIKE ?");
                $search_username = "%$username%";
                break;
            case 'client':
                $stmt = $conn->prepare("SELECT client_id, name, contact, password FROM client WHERE contact LIKE ?");
                $search_username = "%$username%";
                break;
            default:
                throw new Exception("Invalid role");
        }

        if ($role == 'admin') {
            $stmt->bind_param("s", $username);
        } elseif ($role == 'agent') {
            $stmt->bind_param("ss", $username, $search_username);
        } else {
            $stmt->bind_param("s", $search_username);
        }

        $stmt->execute();
        $result = $stmt->get_result();

        echo "Database query results: " . $result->num_rows . " rows found<br>";

        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            echo "User found: " . print_r($user, true) . "<br>";

            // Test password verification
            $db_password = $user['password'];
            $password_match = password_verify($password, $db_password);

            echo "Password verification: ";
            echo $password_match ? "✓ PASSWORDS MATCH" : "✗ PASSWORDS DO NOT MATCH";
            echo "<br>";

            if ($password_match) {
                echo "✅ LOGIN SHOULD BE SUCCESSFUL!<br>";
                $_SESSION['logged_in'] = true;
                $_SESSION['user_id'] = $user['admin_id'] ?? $user['agent_id'] ?? $user['client_id'];
                $_SESSION['username'] = $username;
                $_SESSION['role'] = $role;
                $_SESSION['name'] = $user['name'];
                echo "Session set successfully!<br>";
            }
        } else {
            echo "❌ No user found with these credentials<br>";
        }

        $stmt->close();
        $conn->close();
    } catch (Exception $e) {
        echo "Database error: " . $e->getMessage() . "<br>";
    }
}
?>

<form method="post">
    <h4>Test Login Credentials</h4>
    <div>
        <label>Username:</label><br>
        <input type="text" name="username" value="admin" required>
    </div>
    <div>
        <label>Password:</label><br>
        <input type="password" name="password" value="password" required>
    </div>
    <div>
        <label>Role:</label><br>
        <select name="role" required>
            <option value="admin" selected>Admin</option>
            <option value="agent">Agent</option>
            <option value="client">Client</option>
        </select>
    </div>
    <button type="submit" style="margin-top: 10px;">Test Login Process</button>
</form>