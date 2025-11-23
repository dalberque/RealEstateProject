<?php
// signup.php - Client Registration Handler
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 0); // Don't display errors to users, but log them
ini_set('log_errors', 1);

require_once 'config.php';
require_once 'functions.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$error = '';
$success = '';

// Handle signup form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['signup'])) {
    $email = sanitizeInput($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $name = sanitizeInput($_POST['name'] ?? '');

    // Validation
    if (empty($email) || empty($password) || empty($name)) {
        $error = "All fields are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    } else {
        $conn = null;
        try {
            // Get database connection
            try {
                $conn = getDBConnection();
            } catch (Exception $db_ex) {
                error_log("Signup database connection error: " . $db_ex->getMessage());
                throw new Exception("Unable to connect to the database. Please ensure the database server is running and the database exists.");
            }
            
            if (!$conn) {
                throw new Exception("Database connection failed. Please try again later.");
            }

            // Check if email already exists in users table
            $checkStmt = $conn->prepare("SELECT user_id FROM users WHERE username = ? OR email = ?");
            if (!$checkStmt) {
                throw new Exception("Database query preparation failed: " . $conn->error);
            }
            
            $checkStmt->bind_param("ss", $email, $email);
            if (!$checkStmt->execute()) {
                throw new Exception("Database query execution failed: " . $checkStmt->error);
            }
            
            $result = $checkStmt->get_result();

            if ($result->num_rows > 0) {
                $error = "An account with this email already exists. Please login instead.";
                $checkStmt->close();
            } else {
                $checkStmt->close();

                // Hash password
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                if (!$password_hash) {
                    throw new Exception("Password hashing failed. Please try again.");
                }

                // Check if user_id has AUTO_INCREMENT
                $hasAutoIncrement = false;
                $nextUserId = null;
                
                try {
                    $checkStmt = $conn->query("SHOW COLUMNS FROM users WHERE Field = 'user_id'");
                    if ($checkStmt && $checkStmt->num_rows > 0) {
                        $columnInfo = $checkStmt->fetch_assoc();
                        $hasAutoIncrement = (stripos($columnInfo['Extra'] ?? '', 'auto_increment') !== false);
                    }
                    if ($checkStmt) {
                        $checkStmt->close();
                    }
                } catch (Exception $e) {
                    error_log("Could not check AUTO_INCREMENT: " . $e->getMessage());
                    // Assume AUTO_INCREMENT is not set and calculate manually
                    $hasAutoIncrement = false;
                }
                
                // If AUTO_INCREMENT is not set, get the next user_id manually
                if (!$hasAutoIncrement) {
                    try {
                        $maxIdResult = $conn->query("SELECT COALESCE(MAX(user_id), 0) + 1 AS next_id FROM users");
                        if ($maxIdResult && $maxIdResult->num_rows > 0) {
                            $maxRow = $maxIdResult->fetch_assoc();
                            $nextUserId = intval($maxRow['next_id']);
                            $maxIdResult->close();
                        } else {
                            $nextUserId = 1; // Fallback to 1 if query fails
                        }
                    } catch (Exception $e) {
                        error_log("Could not get next user_id: " . $e->getMessage());
                        $nextUserId = 1; // Fallback
                    }
                }
                
                // Prepare INSERT statement based on whether AUTO_INCREMENT is set
                if ($hasAutoIncrement) {
                    // Insert without user_id (will auto-increment)
                    $insertStmt = $conn->prepare("INSERT INTO users (username, password_hash, email, name, role, created_at) VALUES (?, ?, ?, ?, 'client', NOW())");
                    if (!$insertStmt) {
                        throw new Exception("Failed to prepare INSERT statement: " . $conn->error);
                    }
                    $insertStmt->bind_param("ssss", $email, $password_hash, $email, $name);
                } else {
                    // Insert with explicit user_id
                    if ($nextUserId === null) {
                        throw new Exception("Could not determine next user ID. Please contact support.");
                    }
                    $insertStmt = $conn->prepare("INSERT INTO users (user_id, username, password_hash, email, name, role, created_at) VALUES (?, ?, ?, ?, ?, 'client', NOW())");
                    if (!$insertStmt) {
                        throw new Exception("Failed to prepare INSERT statement: " . $conn->error);
                    }
                    $insertStmt->bind_param("issss", $nextUserId, $email, $password_hash, $email, $name);
                }

                if ($insertStmt->execute()) {
                    // Get the user_id - either from insert_id (if AUTO_INCREMENT) or from the manually set value
                    if ($hasAutoIncrement) {
                        $user_id = $conn->insert_id;
                        if (!$user_id || $user_id == 0) {
                            throw new Exception("Failed to get user ID after insertion. Please try logging in manually.");
                        }
                    } else {
                        $user_id = $nextUserId; // Use the manually calculated ID
                    }
                    $insertStmt->close();

                    // Also create entry in client table using dynamic column checking (optional)
                    try {
                        // Check which columns exist in the client table
                        $columns = [];
                        $columnResult = $conn->query("SHOW COLUMNS FROM client");
                        if ($columnResult) {
                            while ($row = $columnResult->fetch_assoc()) {
                                $columns[$row['Field']] = true;
                            }
                            $columnResult->close();
                        }

                        // Build contact string from email
                        $contact = $email;

                        // Build INSERT query dynamically based on available columns
                        $insertFields = ['name'];
                        $insertValues = [$name];
                        
                        // Add contact if column exists
                        if (isset($columns['contact'])) {
                            $insertFields[] = 'contact';
                            $insertValues[] = $contact;
                        }

                        // Add password only if column exists
                        if (isset($columns['password'])) {
                            $insertFields[] = 'password';
                            $insertValues[] = $password_hash;
                        }

                        // Add optional columns if they exist
                        if (isset($columns['email'])) {
                            $insertFields[] = 'email';
                            $insertValues[] = $email;
                        }
                        if (isset($columns['phone'])) {
                            $insertFields[] = 'phone';
                            $insertValues[] = '';
                        }
                        if (isset($columns['address'])) {
                            $insertFields[] = 'address';
                            $insertValues[] = '';
                        }
                        if (isset($columns['created_date'])) {
                            $insertFields[] = 'created_date';
                            $insertValues[] = date('Y-m-d H:i:s');
                        }

                        // Build and execute the INSERT query only if we have fields to insert
                        if (count($insertFields) > 0) {
                            $placeholders = str_repeat('?,', count($insertValues) - 1) . '?';
                            $sql = "INSERT INTO client (" . implode(', ', $insertFields) . ") VALUES ($placeholders)";
                            
                            $clientStmt = $conn->prepare($sql);
                            if ($clientStmt) {
                                // Bind parameters dynamically
                                $types = str_repeat('s', count($insertValues));
                                $bindParams = [$types];
                                foreach ($insertValues as $key => $value) {
                                    $bindParams[] = &$insertValues[$key];
                                }
                                
                                call_user_func_array([$clientStmt, 'bind_param'], $bindParams);
                                
                                if ($clientStmt->execute()) {
                                    $clientStmt->close();
                                } else {
                                    error_log("Could not insert into client table: " . $clientStmt->error);
                                    $clientStmt->close();
                                }
                            } else {
                                error_log("Could not prepare INSERT for client table: " . $conn->error);
                            }
                        }
                    } catch (Exception $e) {
                        // Client table insertion is optional - log but don't fail registration
                        error_log("Could not insert into client table: " . $e->getMessage());
                    }

                    // Verify user_id was set correctly
                    if (!isset($user_id) || empty($user_id) || $user_id == 0) {
                        throw new Exception("Failed to retrieve user ID after registration. Please try logging in manually.");
                    }

                    // Automatically log in the new user
                    $_SESSION['logged_in'] = true;
                    $_SESSION['user_id'] = $user_id;
                    $_SESSION['username'] = $email;
                    $_SESSION['role'] = 'client';
                    $_SESSION['name'] = $name;
                    $_SESSION['email'] = $email;
                    $_SESSION['login_time'] = time();
                    $_SESSION['expire_time'] = time() + 1800; // 30 minutes

                    // Regenerate session ID for security
                    session_regenerate_id(true);

                    // Close database connection
                    if ($conn) {
                        $conn->close();
                    }

                    // Redirect to client dashboard
                    header('Location: client_dashboard.php');
                    exit;
                } else {
                    $error_msg = $insertStmt->error ? $insertStmt->error : "Unknown database error";
                    error_log("Registration INSERT failed: " . $error_msg);
                    $error = "Registration failed. Please try again.";
                    $insertStmt->close();
                }
            }
            
            // Close connection if still open
            if ($conn) {
                $conn->close();
            }
        } catch (Exception $e) {
            $error_message = $e->getMessage();
            error_log("Signup error: " . $error_message);
            error_log("Signup error trace: " . $e->getTraceAsString());
            
            // Close connection if open
            if ($conn) {
                $conn->close();
            }
            
            // Provide user-friendly error messages
            if (strpos($error_message, 'Duplicate entry') !== false || strpos($error_message, 'already exists') !== false) {
                $error = "An account with this email already exists. Please login instead.";
            } elseif (strpos($error_message, 'does not exist') !== false) {
                $error = "Database configuration error. Please contact the administrator.";
            } elseif (strpos($error_message, 'MySQL server') !== false || strpos($error_message, 'Unable to connect') !== false) {
                $error = "Database server is not available. Please ensure MySQL/MariaDB is running and try again.";
            } elseif (strpos($error_message, 'Database connection') !== false || strpos($error_message, 'connection') !== false) {
                $error = "Unable to connect to the database. Please check your database configuration or contact support.";
            } elseif (strpos($error_message, 'prepare') !== false || strpos($error_message, 'INSERT') !== false) {
                $error = "Registration failed due to a database error. Please try again.";
            } else {
                // For other errors, show a generic message but log the details
                $error = "An error occurred during registration: " . htmlspecialchars($error_message) . ". Please try again later.";
            }
        } catch (Error $e) {
            error_log("Signup fatal error: " . $e->getMessage());
            error_log("Signup fatal error trace: " . $e->getTraceAsString());
            
            // Close connection if open
            if ($conn) {
                $conn->close();
            }
            
            $error = "A system error occurred. Please contact support.";
        }
    }
}

// If there's an error, redirect back to index with error message
if ($error) {
    header('Location: index.php?signup_error=' . urlencode($error));
    exit;
}
?>
