<?php

ini_set('display_errors', 1);
error_reporting(E_ALL);

// Include OpenEMR globals and libraries
$globals_path = __DIR__ . "/../globals.php";
require_once("../../interface/globals.php");
require_once("$srcdir/lists.inc.php");
require_once("$srcdir/user.inc.php");

use OpenEMR\Common\Csrf\CsrfUtils;

header('Content-Type: application/json');

// -------------------------
// 1. Fetch patient data into $patientData
// -------------------------
$patientData = null;
// Assume $pid is set in the OpenEMR context (e.g., via query parameter or global)
if (isset($pid) && $pid > 0) {
    $row = sqlQuery(
        "SELECT p.*, IF(ISNULL(p.providerID), NULL, CONCAT(u.lname,',',u.fname)) AS pcp 
         FROM patient_data p 
         LEFT OUTER JOIN users u ON u.id = p.providerID 
         WHERE pid = ?",
        array($pid)
    );
    if ($row) {
        $dob = !empty($row['DOB']) ? date('Y-m-d', strtotime($row['DOB'])) : '';
        $patientData = [
            'firstname' => $row['fname'] ?? '',
            'lastname'  => $row['lname'] ?? '',
            'fullname'  => trim(($row['fname'] ?? '') . ' ' . ($row['lname'] ?? '')),
            'dob'       => $dob,
            'email'     => $row['email'] ?? '',
            'today'     => date('Y-m-d'),
            'time'      => date('H:i'),
        ];
    }
}
// Make $patientData available globally
$GLOBALS['patientData'] = $patientData;

// -------------------------
// 2. CSRF check for POST
// -------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!CsrfUtils::verifyCsrfToken($token)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'CSRF token verification failed']);
        exit;
    }
}

// -------------------------
// 3. Authentication check
// -------------------------
session_start();
$current_user_id = $_SESSION['authUserID'] ?? null;
if (!$current_user_id) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'User not authenticated']);
    exit;
}

// -------------------------
// 4. Main request dispatch
// -------------------------
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {
    switch ($method) {
        case 'GET':
            handleGetRequest($action);
            break;
        case 'POST':
            handlePostRequest($action);
            break;
        case 'PUT':
            handlePutRequest($action);
            break;
        case 'DELETE':
            handleDeleteRequest($action);
            break;
        default:
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    }
} catch (Exception $e) {
    error_log("Template API Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Internal server error: ' . $e->getMessage()]);
}

// -------------------------
// 5. Function: replaceTemplateVariables
// -------------------------
/**
 * Replace placeholders in template content with actual patient data.
 * Supports: {{firstname}}, {{lastname}}, {{fullname}}, {{dob}}, {{today}}, {{time}}.
 *
 * @param string $content The raw template content (with placeholders).
 * @param array|null $patientData Associative array with keys firstname, lastname, fullname, dob, today, time.
 * @return string The content with placeholders replaced, or original if no patientData.
 */
function replaceTemplateVariables($content, $patientData) {
    if (empty($patientData) || !is_array($patientData)) {
        return $content;
    }
    $replacements = [
        '{{firstname}}' => $patientData['firstname'] ?? '',
        '{{lastname}}'  => $patientData['lastname'] ?? '',
        '{{fullname}}'  => $patientData['fullname'] ?? '',
        '{{dob}}'       => $patientData['dob'] ?? '',
        '{{today}}'     => $patientData['today'] ?? '',
        '{{time}}'      => $patientData['time'] ?? '',
        '{{email}}'     => $patientData['email'] ?? '',
        // add more placeholders here if needed
    ];
    // strtr is efficient for simple literal replacements
    return strtr($content, $replacements);
}

// -------------------------
// 6. GET handler
// -------------------------
function handleGetRequest($action) {
    global $current_user_id;
    global $patientData;

    switch ($action) {
        case 'list':
            $templates = getTemplates();
            // Return templates with both original content (for display) and processed content (for insertion)
            foreach ($templates as &$template) {
                $template['original_content'] = $template['content']; // Keep original with variables
                $template['processed_content'] = replaceTemplateVariables($template['content'], $patientData); // Processed for insertion
            }
            echo json_encode(['success' => true, 'data' => $templates]);
            break;

        case 'get':
            $id = intval($_GET['id'] ?? 0);
            if ($id <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Invalid template ID']);
                return;
            }
            $template = getTemplate($id);
            if ($template) {
                $template['original_content'] = $template['content']; // Keep original with variables
                $template['processed_content'] = replaceTemplateVariables($template['content'], $patientData); // Processed for insertion
                echo json_encode(['success' => true, 'data' => $template]);
            } else {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Template not found']);
            }
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
}

// -------------------------
// 7. POST handler
// -------------------------
function handlePostRequest($action) {
    global $current_user_id;

    switch ($action) {
        case 'create':
            $name = trim($_POST['templateName'] ?? '');
            $content = $_POST['templateContent'] ?? '';

            if (empty($name) || empty($content)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Name and content are required']);
                return;
            }

            // Check if template name already exists
            if (templateNameExists($name)) {
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'Template name already exists']);
                return;
            }

            $templateId = createTemplate($name, $content, $current_user_id);
            if ($templateId) {
                $template = getTemplate($templateId);
                echo json_encode(['success' => true, 'message' => 'Template created successfully', 'data' => $template]);
            } else {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Failed to create template']);
            }
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
}

// -------------------------
// 8. PUT handler
// -------------------------
function handlePutRequest($action) {
    global $current_user_id;

    $input = json_decode(file_get_contents('php://input'), true);

    switch ($action) {
        case 'update':
            $id = intval($input['id'] ?? 0);
            $name = trim($input['name'] ?? '');
            $content = $input['content'] ?? '';

            if ($id <= 0 || empty($name) || empty($content)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'ID, name and content are required']);
                return;
            }

            $existingTemplate = getTemplate($id);
            if (!$existingTemplate) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Template not found']);
                return;
            }

            if ($name !== $existingTemplate['name'] && templateNameExists($name, $id)) {
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'Template name already exists']);
                return;
            }

            $success = updateTemplate($id, $name, $content);
            if ($success) {
                $template = getTemplate($id);
                echo json_encode(['success' => true, 'message' => 'Template updated successfully', 'data' => $template]);
            } else {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Failed to update template']);
            }
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
}

// -------------------------
// 9. DELETE handler
// -------------------------
function handleDeleteRequest($action) {
    $input = json_decode(file_get_contents('php://input'), true);

    switch ($action) {
        case 'delete':
            $id = intval($input['id'] ?? 0);

            if ($id <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Invalid template ID']);
                return;
            }

            $template = getTemplate($id);
            if (!$template) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Template not found']);
                return;
            }

            $success = deleteTemplate($id);
            if ($success) {
                echo json_encode(['success' => true, 'message' => 'Template deleted successfully']);
            } else {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Failed to delete template']);
            }
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
}

// -------------------------
// 10. Database helper functions
// -------------------------
function getTemplates() {
    $sql = "SELECT id, template_name, template_content, template_created_by, template_created_date, template_updated_date 
            FROM user_templates 
            WHERE template_is_active = 1 
            ORDER BY template_created_date DESC";

    $result = sqlStatement($sql);
    $templates = [];

    while ($row = sqlFetchArray($result)) {
        $creatorSql = "SELECT CONCAT(fname, ' ', lname) as creator_name FROM users WHERE id = ?";
        $creatorResult = sqlQuery($creatorSql, [$row['template_created_by']]);
        $creatorName = $creatorResult['creator_name'] ?? 'Unknown';

        $templates[] = [
            'id' => intval($row['id']),
            'name' => $row['template_name'],
            'content' => $row['template_content'],
            'created_by' => intval($row['template_created_by']),
            'creator_name' => $creatorName,
            'created_date' => $row['template_created_date'],
            'updated_date' => $row['template_updated_date']
        ];
    }

    return $templates;
}

function getTemplate($id) {
    $sql = "SELECT id, template_name, template_content, template_created_by, template_created_date, template_updated_date 
            FROM user_templates 
            WHERE id = ? AND template_is_active = 1";

    $row = sqlQuery($sql, [$id]);

    if ($row) {
        $creatorSql = "SELECT CONCAT(fname, ' ', lname) as creator_name FROM users WHERE id = ?";
        $creatorResult = sqlQuery($creatorSql, [$row['created_by']]);
        $creatorName = $creatorResult['creator_name'] ?? 'Unknown';

        return [
            'id' => intval($row['id']),
            'name' => $row['template_name'],
            'content' => $row['template_content'],
            'created_by' => intval($row['template_created_by']),
            'creator_name' => $creatorName,
            'created_date' => $row['template_created_date'],
            'updated_date' => $row['template_updated_date']
        ];
    }

    return null;
}

function createTemplate($name, $content, $created_by) {
    $sql = "INSERT INTO user_templates (template_name, template_content, template_created_by, template_created_date) 
            VALUES (?, ?, ?, NOW())";
    $result = sqlInsert($sql, [$name, $content, $created_by]);
    return $result;
}

function updateTemplate($id, $name, $content) {
    $sql = "UPDATE user_templates 
            SET template_name = ?, template_content = ?, template_updated_date = NOW() 
            WHERE id = ? AND template_is_active = 1";
    $result = sqlStatement($sql, [$name, $content, $id]);
    return $result !== false;
}

function deleteTemplate($id) {
    // If you prefer soft-delete, you could do UPDATE is_active=0 instead.
    $sql = "DELETE FROM user_templates WHERE id = ?";
    $result = sqlStatement($sql, [$id]);
    return $result !== false;
}

function templateNameExists($name, $excludeId = null) {
    $sql = "SELECT COUNT(*) as count FROM user_templates WHERE template_name = ? AND template_is_active = 1";
    $params = [$name];

    if ($excludeId) {
        $sql .= " AND id != ?";
        $params[] = $excludeId;
    }

    $result = sqlQuery($sql, $params);
    return intval($result['count']) > 0;
}