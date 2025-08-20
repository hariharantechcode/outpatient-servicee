<?php
/**
 * Patient Data API - Handles AJAX requests for patient data
 * This file should be saved as: patient_data_api.php
 */

// Enable error display while debugging; disable in production
ini_set('display_errors', 1);
error_reporting(E_ALL);

$globals_path = __DIR__ . "/../globals.php";
require_once("../../interface/globals.php");
require_once("$srcdir/lists.inc.php");
require_once("$srcdir/user.inc.php");

use OpenEMR\Common\Csrf\CsrfUtils;

// Set content type to JSON
header('Content-Type: application/json');

// Function to send JSON response
function sendResponse($success, $message = '', $data = null) {
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);
    exit;
}

// Function to validate CSRF token
function validateCsrfToken() {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '';
    if (!CsrfUtils::verifyCsrfToken($token)) {
        sendResponse(false, 'Invalid CSRF token');
    }
}

// Get the action from query parameters
$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'get_patient':
            handleGetPatient();
            break;
            
        case 'search_patients':
            handleSearchPatients();
            break;
            
        default:
            sendResponse(false, 'Invalid action specified');
    }
} catch (Exception $e) {
    error_log("Patient Data API Error: " . $e->getMessage());
    sendResponse(false, 'An error occurred while processing the request');
}

/**
 * Handle get patient data request
 */
function handleGetPatient() {
    global $pid;
    
    // Validate CSRF token for security
    validateCsrfToken();
    
    // Get PID from query parameter or global
    $requestedPid = intval($_GET['pid'] ?? $pid ?? 0);
    
    if ($requestedPid <= 0) {
        sendResponse(false, 'No valid patient ID provided');
    }
    
    try {
        // Fetch patient data with PCP information
        $query = "SELECT p.*, 
                         IF(ISNULL(p.providerID), NULL, CONCAT(u.lname,',',u.fname)) AS pcp,
                         u.fname AS pcp_fname,
                         u.lname AS pcp_lname
                  FROM patient_data p 
                  LEFT OUTER JOIN users u ON u.id = p.providerID 
                  WHERE p.pid = ?";
        
        $row = sqlQuery($query, array($requestedPid));
        
        if (!$row) {
            sendResponse(false, 'Patient not found');
        }
        
        // Format and prepare patient data
        $patientData = formatPatientData($row);
        
        sendResponse(true, 'Patient data loaded successfully', $patientData);
        
    } catch (Exception $e) {
        error_log("Error fetching patient data: " . $e->getMessage());
        sendResponse(false, 'Error fetching patient data');
    }
}

/**
 * Handle search patients request
 */
function handleSearchPatients() {
    validateCsrfToken();
    
    $searchTerm = trim($_GET['search'] ?? '');
    $limit = intval($_GET['limit'] ?? 10);
    
    if (empty($searchTerm)) {
        sendResponse(false, 'Search term is required');
    }
    
    if ($limit > 50) $limit = 50; // Limit to prevent performance issues
    
    try {
        $searchParam = '%' . $searchTerm . '%';
        
        $query = "SELECT p.pid, p.fname, p.lname, p.DOB, p.email,
                         CONCAT(p.fname, ' ', p.lname) as fullname
                  FROM patient_data p 
                  WHERE (p.fname LIKE ? OR p.lname LIKE ? OR CONCAT(p.fname, ' ', p.lname) LIKE ?)
                    AND p.pid > 0
                  ORDER BY p.lname, p.fname
                  LIMIT ?";
        
        $result = sqlStatement($query, array($searchParam, $searchParam, $searchParam, $limit));
        
        $patients = [];
        while ($row = sqlFetchArray($result)) {
            $patients[] = formatPatientData($row);
        }
        
        sendResponse(true, 'Patients found', $patients);
        
    } catch (Exception $e) {
        error_log("Error searching patients: " . $e->getMessage());
        sendResponse(false, 'Error searching patients');
    }
}

/**
 * Format patient data for consistent output
 */
function formatPatientData($row) {
    // Format date of birth
    $dob = '';
    if (!empty($row['DOB']) && $row['DOB'] !== '0000-00-00') {
        try {
            $dobDate = new DateTime($row['DOB']);
            $dob = $dobDate->format('Y-m-d');
        } catch (Exception $e) {
            $dob = '';
        }
    }
    
    // Calculate age if DOB is available
    $age = '';
    if ($dob) {
        try {
            $dobDate = new DateTime($dob);
            $today = new DateTime();
            $age = $today->diff($dobDate)->y;
        } catch (Exception $e) {
            $age = '';
        }
    }
    
    // Format phone numbers
    $phone_home = formatPhoneNumber($row['phone_home'] ?? '');
    $phone_cell = formatPhoneNumber($row['phone_cell'] ?? '');
    $phone_work = formatPhoneNumber($row['phone_work'] ?? '');
    
    // Build full name
    $firstname = trim($row['fname'] ?? '');
    $lastname = trim($row['lname'] ?? '');
    $fullname = trim($firstname . ' ' . $lastname);
    
    // Build full address
    $address_parts = array_filter([
        trim($row['street'] ?? ''),
        trim($row['city'] ?? ''),
        trim($row['state'] ?? ''),
        trim($row['postal_code'] ?? '')
    ]);
    $full_address = implode(', ', $address_parts);
    
    return [
        'pid' => intval($row['pid'] ?? 0),
        'firstname' => $firstname,
        'lastname' => $lastname,
        'fullname' => $fullname,
        'dob' => $dob,
        'age' => $age,
        'email' => trim($row['email'] ?? ''),
        'phone_home' => $phone_home,
        'phone_cell' => $phone_cell,
        'phone_work' => $phone_work,
        'address' => $full_address,
        'street' => trim($row['street'] ?? ''),
        'city' => trim($row['city'] ?? ''),
        'state' => trim($row['state'] ?? ''),
        'postal_code' => trim($row['postal_code'] ?? ''),
        'sex' => trim($row['sex'] ?? ''),
        'race' => trim($row['race'] ?? ''),
        'ethnicity' => trim($row['ethnicity'] ?? ''),
        'pcp' => trim($row['pcp'] ?? ''),
        'pcp_fname' => trim($row['pcp_fname'] ?? ''),
        'pcp_lname' => trim($row['pcp_lname'] ?? ''),
        'today' => date('Y-m-d'),
        'time' => date('H:i'),
        'datetime' => date('Y-m-d H:i:s'),
        'current_year' => date('Y'),
        'current_month' => date('m'),
        'current_day' => date('d')
    ];
}

/**
 * Format phone number for display
 */
function formatPhoneNumber($phone) {
    $phone = preg_replace('/[^0-9]/', '', $phone);
    
    if (strlen($phone) === 10) {
        return sprintf('(%s) %s-%s', 
            substr($phone, 0, 3),
            substr($phone, 3, 3),
            substr($phone, 6, 4)
        );
    }
    
    return $phone;
}

/**
 * Validate patient access (additional security check)
 * This function can be customized based on your OpenEMR security requirements
 */
function validatePatientAccess($pid) {
    global $userauthorized;
    
    // Add your specific patient access validation logic here
    // This is a basic example - customize according to your needs
    
    if (!$userauthorized) {
        return false;
    }
    
    // Example: Check if user has access to this patient
    // You might want to implement more sophisticated access controls
    
    return true;
}
?>