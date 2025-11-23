<?php
// auth.php - Authentication Handler
require_once 'config.php';
require_once 'functions.php';

// Custom Exception Classes
class ValidationException extends Exception {}
class AuthException extends Exception {}
class PermissionException extends Exception {}

/**
 * Check if user is logged in
 */
function isLoggedIn()
{
    return isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
}

/**
 * Get current user information
 */
function getCurrentUserInfo()
{
    if (!isLoggedIn()) {
        return null;
    }

    return [
        'user_id' => $_SESSION['user_id'] ?? null,
        'username' => $_SESSION['username'] ?? null,
        'role' => $_SESSION['role'] ?? null,
        'name' => $_SESSION['name'] ?? null,
        'contact' => $_SESSION['contact'] ?? null
    ];
}

/**
 * Require authentication
 */
function requireAuth($requiredRole = null)
{
    if (!isLoggedIn()) {
        throw new AuthException("Authentication required.");
    }

    if ($requiredRole && !hasPermission($requiredRole)) {
        throw new PermissionException("Insufficient permissions.");
    }
}

/**
 * Add new agent (admin function)
 */
function addAgent($name, $license_no, $contact)
{
    $conn = getDBConnection();

    // Check if license number already exists
    $stmt = $conn->prepare("SELECT agent_id FROM agent WHERE license_no = ?");
    $stmt->bind_param("s", $license_no);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        throw new ValidationException("License number already exists.");
    }
    $stmt->close();

    // Insert new agent
    $stmt = $conn->prepare("INSERT INTO agent (name, license_no, contact, password) VALUES (?, ?, ?, ?)");
    $defaultPassword = password_hash('password123', PASSWORD_DEFAULT); // Default password
    $stmt->bind_param("ssss", $name, $license_no, $contact, $defaultPassword);

    if (!$stmt->execute()) {
        throw new Exception("Failed to add agent: " . $stmt->error);
    }

    $agentId = $stmt->insert_id;
    $stmt->close();

    return $agentId;
}

/**
 * Comprehensive error handler
 */
function handleException($e)
{
    error_log("Exception: " . $e->getMessage() . " in " . $e->getFile() . " on line " . $e->getLine());

    $response = [
        'success' => false,
        'error' => $e->getMessage()
    ];

    // Add additional debug info in development
    if (defined('DEVELOPMENT_MODE') && 'DEVELOPMENT_MODE') {
        $response['debug'] = [
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString()
        ];
    }

    return $response;
}

/**
 * Send JSON response
 */
function sendJsonResponse($data, $statusCode = 200)
{
    header('Content-Type: application/json');
    http_response_code($statusCode);
    echo json_encode($data);
    exit();
}

// Main execution
try {
    // Start session if not already started
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    // Sanitize the requested action
    $action = sanitizeInput($_GET['action'] ?? $_POST['action'] ?? '');

    switch ($action) {
        case 'logout':
            logoutUser();
            break;

        case 'check_session':
            if (isLoggedIn()) {
                sendJsonResponse(
                    ['success' => true, 'user' => getCurrentUserInfo()],
                    200
                );
            } else {
                sendJsonResponse(
                    ['success' => false, 'error' => 'Not authenticated'],
                    401
                );
            }
            break;

        case 'add_agent':
            // Check if request method is POST
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception("Invalid request method.");
            }

            // Ensure only Admin can proceed
            requireAuth(ROLE_ADMIN);

            $name = sanitizeInput($_POST['name'] ?? '');
            $license_no = sanitizeInput($_POST['license_no'] ?? '');
            $contact = sanitizeInput($_POST['contact'] ?? '');

            if (empty($name) || empty($license_no) || empty($contact)) {
                throw new ValidationException("All agent fields are required.");
            }

            $agentId = addAgent($name, $license_no, $contact);

            // Redirect back to agents page or send success message
            if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                // AJAX response
                sendJsonResponse(['success' => true, 'message' => 'Agent added successfully', 'agent_id' => $agentId]);
            } else {
                $_SESSION['message'] = 'Agent added successfully.';
                header('Location: agents.php');
                exit;
            }
            //break;

        default:
            // If no valid action is provided, redirect to dashboard or show error
            if (!isLoggedIn()) {
                header('Location: login.php');
            } else {
                // If logged in, redirect to dashboard for non-AJAX requests
                if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest') {
                    header('Location: dashboard.php');
                } else {
                    sendJsonResponse(['success' => false, 'error' => 'Invalid or missing action'], 400);
                }
            }
            exit;
    }
} catch (Exception $e) {
    // Use the comprehensive error handler
    $response = handleException($e);

    // If it's an AJAX request, send a JSON response
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        $statusCode = 500;
        if ($e instanceof ValidationException) $statusCode = 400;
        if ($e instanceof AuthException || $e instanceof PermissionException) $statusCode = 403;

        sendJsonResponse($response, $statusCode);
    } else {
        // For non-AJAX requests, set an error message in the session and redirect
        $_SESSION['error'] = $response['error'];

        // Determine redirect location
        $redirect = 'dashboard.php';
        if ($e instanceof AuthException || $e instanceof PermissionException) {
            $redirect = 'login.php';
        }

        header('Location: ' . $redirect);
        exit;
    }
}
