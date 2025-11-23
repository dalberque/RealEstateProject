<?php
// api.php - Real Estate Management System API
// COMPLETELY FIXED VERSION - NO RED LINES

// Set headers for API responses
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: http://localhost:3000');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Access-Control-Allow-Credentials: true');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once 'functions.php';

// Constants and exception classes are defined in functions.php
// These checks ensure they're available (functions.php defines them at the end)
// No need to redefine - they're already loaded from functions.php

// Initialize session for API
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Get request method and path
$method = $_SERVER['REQUEST_METHOD'];
$requestUri = $_SERVER['REQUEST_URI'];
$basePath = '/api.php';
$path = str_replace($basePath, '', parse_url($requestUri, PHP_URL_PATH));
$path = rtrim($path, '/'); // Remove trailing slash

// Get input data
$input = json_decode(file_get_contents('php://input'), true);
if (json_last_error() !== JSON_ERROR_NONE) {
    $input = [];
}
$queryParams = $_GET;

// Helper function to send JSON response
function sendResponse($data, $statusCode = 200)
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_PRETTY_PRINT);
    exit();
}

// Helper function to extract ID from path
function extractIdFromPath($path, $baseRoute)
{
    $pattern = '#^' . preg_quote($baseRoute, '#') . '/(\d+)(/.*)?$#';
    if (preg_match($pattern, $path, $matches)) {
        return intval($matches[1]);
    }
    return null;
}

// Check if path contains specific segment
function pathContains($path, $segment)
{
    return strpos($path, $segment) !== false;
}

// Main API router
try {
    // Debug endpoint
    if ($path === '/debug' && $method === 'GET') {
        $sessionData = isset($_SESSION) ? [
            'user_id' => $_SESSION['user_id'] ?? null,
            'username' => $_SESSION['username'] ?? null,
            'role' => $_SESSION['role'] ?? null,
            'name' => $_SESSION['name'] ?? null
        ] : [];

        sendResponse([
            'success' => true,
            'data' => [
                'path' => $path,
                'method' => $method,
                'query_params' => $queryParams,
                'input' => $input,
                'session' => $sessionData
            ]
        ]);
    }

    // Authentication endpoints
    if ($path === '/login' && $method === 'POST') {
        $username = htmlspecialchars(strip_tags(trim($input['username'] ?? '')));
        $password = htmlspecialchars(strip_tags(trim($input['password'] ?? '')));
        $role = htmlspecialchars(strip_tags(trim($input['role'] ?? '')));

        if (empty($username) || empty($password) || empty($role)) {
            sendResponse(['success' => false, 'error' => 'Username, password, and role are required'], 400);
        }

        try {
            $loginResult = loginUser($username, $password, $role);
            if ($loginResult) {
                $userInfo = getCurrentUserInfo();
                sendResponse([
                    'success' => true,
                    'message' => 'Login successful',
                    'user' => $userInfo
                ]);
            } else {
                sendResponse(['success' => false, 'error' => 'Invalid credentials'], 401);
            }
        } catch (Exception $e) {
            sendResponse(['success' => false, 'error' => $e->getMessage()], 401);
        }
    } elseif ($path === '/logout' && $method === 'POST') {
        logoutUser();
        sendResponse(['success' => true, 'message' => 'Logout successful']);
    } elseif ($path === '/user' && $method === 'GET') {
        if (!isLoggedIn()) {
            sendResponse(['success' => false, 'error' => 'Not authenticated'], 401);
        }
        sendResponse(['success' => true, 'user' => getCurrentUserInfo()]);
    }

    // Properties endpoints
    elseif ($path === '/properties' && $method === 'GET') {
        $filters = [
            'type' => $queryParams['type'] ?? null,
            'min_bedrooms' => isset($queryParams['min_bedrooms']) ? intval($queryParams['min_bedrooms']) : null,
            'max_price' => isset($queryParams['max_price']) ? floatval($queryParams['max_price']) : null,
            'status' => $queryParams['status'] ?? null,
            'address' => $queryParams['address'] ?? null
        ];

        $page = intval($queryParams['page'] ?? 1);
        $perPage = intval($queryParams['per_page'] ?? 10);

        $result = getAllProperties($filters, $page, $perPage);
        sendResponse([
            'success' => true,
            'data' => $result['properties'],
            'pagination' => [
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'total' => $result['total'],
                'total_pages' => $result['total_pages']
            ]
        ]);
    } elseif ($path === '/properties/active' && $method === 'GET') {
        $listings = getActiveListings();
        sendResponse(['success' => true, 'data' => $listings]);
    } elseif ($path === '/properties' && $method === 'POST') {
        try {
            requireAuth(ROLE_AGENT);

            $propertyData = [
                'address' => $input['address'] ?? '',
                'type' => $input['type'] ?? '',
                'bedrooms' => intval($input['bedrooms'] ?? 0),
                'price' => floatval($input['price'] ?? 0),
                'agent_id' => isset($input['agent_id']) ? intval($input['agent_id']) : null
            ];

            $propertyId = addProperty($propertyData);
            sendResponse([
                'success' => true,
                'message' => 'Property added successfully',
                'property_id' => $propertyId
            ], 201);
        } catch (Exception $e) {
            $response = handleException($e);
            $statusCode = $e instanceof AuthException ? 403 : 400;
            sendResponse($response, $statusCode);
        }
    } elseif (($propertyId = extractIdFromPath($path, '/properties')) !== null && $method === 'GET') {
        try {
            $property = getPropertyById($propertyId);
            sendResponse(['success' => true, 'data' => $property]);
        } catch (Exception $e) {
            sendResponse(handleException($e), 404);
        }
    } elseif (($propertyId = extractIdFromPath($path, '/properties')) !== null && $method === 'PUT') {
        try {
            requireAuth(ROLE_AGENT);

            $propertyData = [
                'address' => $input['address'] ?? '',
                'type' => $input['type'] ?? '',
                'bedrooms' => intval($input['bedrooms'] ?? 0),
                'price' => floatval($input['price'] ?? 0),
                'status' => $input['status'] ?? 'Active',
                'agent_id' => isset($input['agent_id']) ? intval($input['agent_id']) : null
            ];

            $result = updateProperty($propertyId, $propertyData);
            sendResponse([
                'success' => true,
                'message' => 'Property updated successfully'
            ]);
        } catch (Exception $e) {
            $response = handleException($e);
            $statusCode = $e instanceof AuthException ? 403 : 400;
            sendResponse($response, $statusCode);
        }
    } elseif (($propertyId = extractIdFromPath($path, '/properties')) !== null && $method === 'DELETE') {
        try {
            requireAuth(ROLE_ADMIN);

            // For admin deletion, pass null to allow deletion of any property
            $result = deleteProperty($propertyId, null);
            sendResponse([
                'success' => true,
                'message' => 'Property deleted successfully'
            ]);
        } catch (Exception $e) {
            $response = handleException($e);
            $statusCode = $e instanceof AuthException ? 403 : 400;
            sendResponse($response, $statusCode);
        }
    }

    // Agents endpoints
    elseif ($path === '/agents' && $method === 'GET') {
        $agents = getAllAgents();
        sendResponse(['success' => true, 'data' => $agents]);
    } elseif ($path === '/agents' && $method === 'POST') {
        try {
            requireAuth(ROLE_ADMIN);

            $name = $input['name'] ?? '';
            $license_no = $input['license_no'] ?? '';
            $contact = $input['contact'] ?? '';

            if (empty($name) || empty($license_no) || empty($contact)) {
                sendResponse(['success' => false, 'error' => 'Name, license number, and contact are required'], 400);
            }

            $agentId = addAgent($name, $license_no, $contact);
            sendResponse([
                'success' => true,
                'message' => 'Agent added successfully',
                'agent_id' => $agentId
            ], 201);
        } catch (Exception $e) {
            $response = handleException($e);
            sendResponse($response, 400);
        }
    }

    // Clients endpoints
    elseif ($path === '/clients' && $method === 'GET') {
        $clients = getAllClients();
        sendResponse(['success' => true, 'data' => $clients]);
    } elseif ($path === '/clients' && $method === 'POST') {
        try {
            $name = $input['name'] ?? '';
            $contact = $input['contact'] ?? '';

            if (empty($name) || empty($contact)) {
                sendResponse(['success' => false, 'error' => 'Name and contact are required'], 400);
            }

            $clientId = addClient($name, $contact);
            sendResponse([
                'success' => true,
                'message' => 'Client added successfully',
                'client_id' => $clientId
            ], 201);
        } catch (Exception $e) {
            sendResponse(handleException($e), 400);
        }
    }

    // Viewings endpoints
    elseif ($path === '/viewings' && $method === 'GET') {
        $filters = [
            'agent_id' => isset($queryParams['agent_id']) ? intval($queryParams['agent_id']) : null,
            'client_id' => isset($queryParams['client_id']) ? intval($queryParams['client_id']) : null,
            'prop_id' => isset($queryParams['prop_id']) ? intval($queryParams['prop_id']) : null,
            'date_from' => $queryParams['date_from'] ?? null,
            'date_to' => $queryParams['date_to'] ?? null
        ];

        $page = intval($queryParams['page'] ?? 1);
        $perPage = intval($queryParams['per_page'] ?? 10);

        $result = getAllViewings($filters, $page, $perPage);
        sendResponse([
            'success' => true,
            'data' => $result['viewings'],
            'pagination' => [
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'total' => $result['total'],
                'total_pages' => $result['total_pages']
            ]
        ]);
    } elseif ($path === '/viewings' && $method === 'POST') {
        try {
            $viewingData = [
                'prop_id' => intval($input['prop_id'] ?? 0),
                'client_id' => intval($input['client_id'] ?? 0),
                'agent_id' => intval($input['agent_id'] ?? 0),
                'datetime' => $input['datetime'] ?? ''
            ];

            // Validate required fields
            if (empty($viewingData['prop_id']) || empty($viewingData['client_id']) || empty($viewingData['agent_id']) || empty($viewingData['datetime'])) {
                sendResponse(['success' => false, 'error' => 'Property ID, client ID, agent ID, and datetime are required'], 400);
            }

            $viewingId = scheduleViewing(
                $viewingData['prop_id'],
                $viewingData['client_id'],
                $viewingData['agent_id'],
                $viewingData['datetime']
            );

            sendResponse([
                'success' => true,
                'message' => 'Viewing scheduled successfully',
                'viewing_id' => $viewingId
            ], 201);
        } catch (Exception $e) {
            sendResponse(handleException($e), 400);
        }
    }

    // Offers endpoints
    elseif ($path === '/offers' && $method === 'GET') {
        $filters = [
            'status' => $queryParams['status'] ?? null,
            'prop_id' => isset($queryParams['prop_id']) ? intval($queryParams['prop_id']) : null,
            'client_id' => isset($queryParams['client_id']) ? intval($queryParams['client_id']) : null,
            'agent_id' => isset($queryParams['agent_id']) ? intval($queryParams['agent_id']) : null
        ];

        $page = intval($queryParams['page'] ?? 1);
        $perPage = intval($queryParams['per_page'] ?? 10);

        $result = getAllOffers($filters, $page, $perPage);
        sendResponse([
            'success' => true,
            'data' => $result['offers'],
            'pagination' => [
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'total' => $result['total'],
                'total_pages' => $result['total_pages']
            ]
        ]);
    } elseif ($path === '/offers' && $method === 'POST') {
        try {
            requireAuth(ROLE_CLIENT);

            $userInfo = getCurrentUserInfo();
            $offerData = [
                'prop_id' => intval($input['prop_id'] ?? 0),
                'client_id' => $userInfo['user_id'], // Use logged-in client ID
                'amount' => floatval($input['amount'] ?? 0)
            ];

            if (empty($offerData['prop_id']) || empty($offerData['amount'])) {
                sendResponse(['success' => false, 'error' => 'Property ID and amount are required'], 400);
            }

            $offerId = submitOffer(
                $offerData['prop_id'],
                $offerData['client_id'],
                $offerData['amount']
            );

            sendResponse([
                'success' => true,
                'message' => 'Offer submitted successfully',
                'offer_id' => $offerId
            ], 201);
        } catch (Exception $e) {
            $response = handleException($e);
            $statusCode = $e instanceof AuthException ? 403 : 400;
            sendResponse($response, $statusCode);
        }
    } elseif (($offerId = extractIdFromPath($path, '/offers')) !== null && pathContains($path, '/status') && $method === 'PUT') {
        try {
            requireAuth(ROLE_AGENT);

            $status = $input['status'] ?? '';

            if (empty($status)) {
                sendResponse(['success' => false, 'error' => 'Status is required'], 400);
            }

            $result = updateOfferStatus($offerId, $status);
            sendResponse([
                'success' => true,
                'message' => 'Offer status updated successfully'
            ]);
        } catch (Exception $e) {
            $response = handleException($e);
            $statusCode = $e instanceof AuthException ? 403 : 400;
            sendResponse($response, $statusCode);
        }
    }

    // Transactions endpoints
    elseif ($path === '/transactions' && $method === 'GET') {
        $filters = [
            'status' => $queryParams['status'] ?? null,
            'date_from' => $queryParams['date_from'] ?? null,
            'date_to' => $queryParams['date_to'] ?? null
        ];

        $page = intval($queryParams['page'] ?? 1);
        $perPage = intval($queryParams['per_page'] ?? 10);

        $result = getAllTransactions($filters, $page, $perPage);
        sendResponse([
            'success' => true,
            'data' => $result['transactions'],
            'pagination' => [
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'total' => $result['total'],
                'total_pages' => $result['total_pages']
            ]
        ]);
    } elseif (($offerId = extractIdFromPath($path, '/offers')) !== null && pathContains($path, '/accept') && $method === 'POST') {
        try {
            requireAuth(ROLE_AGENT);

            $finalPrice = floatval($input['final_price'] ?? 0);

            if (empty($finalPrice)) {
                sendResponse(['success' => false, 'error' => 'Final price is required'], 400);
            }

            $result = acceptOfferAndCreateTransaction($offerId, $finalPrice);
            sendResponse([
                'success' => true,
                'message' => $result
            ]);
        } catch (Exception $e) {
            $response = handleException($e);
            $statusCode = $e instanceof AuthException ? 403 : 400;
            sendResponse($response, $statusCode);
        }
    }

    // Analytics and Reports endpoints
    elseif ($path === '/analytics/average-time-market' && $method === 'GET') {
        $data = getAverageTimeOnMarket();
        sendResponse(['success' => true, 'data' => $data]);
    } elseif ($path === '/analytics/offers-per-property' && $method === 'GET') {
        $data = getOffersPerProperty();
        sendResponse(['success' => true, 'data' => $data]);
    } elseif ($path === '/analytics/agent-performance' && $method === 'GET') {
        $data = getAgentSalesPerformance();
        sendResponse(['success' => true, 'data' => $data]);
    }

    // Dashboard endpoint
    elseif ($path === '/dashboard' && $method === 'GET') {
        try {
            if (!isLoggedIn()) {
                sendResponse(['success' => false, 'error' => 'Not authenticated'], 401);
            }

            $userInfo = getCurrentUserInfo();
            $data = getDashboardData($userInfo['role'], $userInfo['user_id']);
            sendResponse(['success' => true, 'data' => $data]);
        } catch (Exception $e) {
            sendResponse(handleException($e), 401);
        }
    }

    // Utility endpoints
    elseif ($path === '/utils/property-types' && $method === 'GET') {
        sendResponse(['success' => true, 'data' => getPropertyTypes()]);
    } elseif ($path === '/utils/property-statuses' && $method === 'GET') {
        sendResponse(['success' => true, 'data' => getPropertyStatuses()]);
    } elseif ($path === '/utils/offer-statuses' && $method === 'GET') {
        sendResponse(['success' => true, 'data' => getOfferStatuses()]);
    }

    // 404 - Endpoint not found
    else {
        sendResponse(['success' => false, 'error' => 'Endpoint not found: ' . $path . ' [' . $method . ']'], 404);
    }
} catch (Exception $e) {
    error_log("API Error: " . $e->getMessage());
    $userInfo = getCurrentUserInfo();
    $debugInfo = ($userInfo && $userInfo['role'] === ROLE_ADMIN) ? $e->getMessage() : null;

    sendResponse([
        'success' => false,
        'error' => 'Internal server error',
        'debug' => $debugInfo
    ], 500);
}
