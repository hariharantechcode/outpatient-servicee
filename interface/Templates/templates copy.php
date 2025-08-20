<?php
// Enable error display while debugging; disable in production
ini_set('display_errors', 1);
error_reporting(E_ALL);

// 1. Bootstrap OpenEMR environment
echo "<!-- reached top of templates.php -->\n";

// Check if globals.php exists before requiring it
$globals_path = __DIR__ . "/../globals.php";
require_once("../../interface/globals.php");
require_once("$srcdir/lists.inc.php");
require_once("$srcdir/user.inc.php");

use OpenEMR\Core\Header;
use OpenEMR\Common\Csrf\CsrfUtils;

print_r($_SESSION['authUserID']);
if (file_exists($globals_path)) {
    require_once($globals_path);
} else {
    // Fallback for development/testing
    echo "<!-- Warning: globals.php not found, using fallback -->\n";
    // You may need to adjust these paths for your OpenEMR installation
    $GLOBALS['webroot'] = '/openemr';
    $_SESSION['site_token'] = 'test_token_' . time();
    
    // Mock the translation function if not available
    if (!function_exists('xlt')) {
        function xlt($text) {
            return htmlspecialchars($text, ENT_QUOTES);
        }
    }
    
    // Mock the attr function if not available
    if (!function_exists('attr')) {
        function attr($text) {
            return htmlspecialchars($text, ENT_QUOTES);
        }
    }
    
    // Mock the sqlQuery function if not available
    if (!function_exists('sqlQuery')) {
        function sqlQuery($query, $params = []) {
            // Return mock data for testing
            return [
                'fname' => 'John',
                'lname' => 'Doe',
                'DOB' => '1980-01-15',
                'phone_home' => '555-123-4567',
                'email' => 'john.doe@example.com',
                'street' => '123 Main St',
                'city' => 'Anytown',
                'state' => 'CA',
                'postal_code' => '12345',
                'country' => 'USA'
            ];
        }
    }
}

// 5. Fetch patient details if pid provided
echo '<pre>';
print_r($pid);
echo '</pre>';


if ($pid > 0) {
    // Query patient_data table—adjust columns as per your schema
    // Common columns: fname, lname, DOB, phone_home, email, street, city, state, postal_code, country
   $row = sqlQuery("SELECT p.*, IF(ISNULL(p.providerID), NULL, CONCAT(u.lname,',',u.fname)) pcp " .
                                    "FROM patient_data p LEFT OUTER JOIN users u " .
                                    "ON u.id=p.providerID WHERE pid=?", array($pid));
                                    
    if ($row) {
        // Build address string
        $addressParts = array_filter([
            $row['street'] ?? '',
            $row['city'] ?? '',
            $row['state'] ?? '',
            $row['postal_code'] ?? '',
            $row['country'] ?? ''
        ]);
        $address = implode(', ', $addressParts);
        // Format date of birth as YYYY-MM-DD or as desired
        $dob = $row['DOB'] ? date('Y-m-d', strtotime($row['DOB'])) : '';
        $patientData = [
            'firstname' => $row['fname'] ?? '',
            'lastname'  => $row['lname'] ?? '',
            'fullname'  => trim(($row['fname'] ?? '') . ' ' . ($row['lname'] ?? '')),
            'dob'       => $dob,
            'phone'     => $row['phone_home'] ?? '',
            'email'     => $row['email'] ?? '',
            'address'   => $address,
        ];
        print_r($patientData);
    }
    else {
        // Invalid pid or patient not found
        $patientData = null;
    }
}

// 6. Prepare CSRF token for AJAX
$csrfToken = $_SESSION['site_token'] ?? '';
$webroot = $GLOBALS['webroot'] ?? '';

?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Template Management</title>
  <!-- Bootstrap & FontAwesome from CDN -->
  <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
  <style>
    .template-card {
        transition: transform 0.2s;
        cursor: pointer;
    }
    .template-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    }
    .variable-btn {
        margin: 2px;
        font-size: 12px;
    }
    .content-area {
        min-height: 200px;
    }
    .template-content {
        white-space: pre-wrap;
    }
    .modal-lg {
        max-width: 900px;
    }
    /* Preview area styling */
    #previewArea {
        border: 1px solid #ddd;
        padding: 15px;
        margin-top: 15px;
        background: #fff;
        max-height: 400px;
        overflow-y: auto;
        white-space: pre-wrap;
    }
  </style>
</head>
<body class="bg-light">
<div class="container-fluid py-4">
    <!-- Patient Info Notice -->
    <div class="row mb-3">
        <div class="col-12">
            <?php if ($pid > 0 && $patientData !== null): ?>
                <div class="alert alert-info">
                    <?php echo xlt('Managing templates for patient:'); ?>
                    <strong><?php echo htmlspecialchars($patientData['fullname'], ENT_QUOTES); ?></strong>
                    (<?php echo xlt('DOB:'); ?> <?php echo htmlspecialchars($patientData['dob'], ENT_QUOTES); ?>)
                </div>
            <?php elseif ($pid > 0): ?>
                <div class="alert alert-warning">
                    <?php echo xlt('Patient not found for ID'); ?>: <?php echo $pid; ?>
                </div>
            <?php else: ?>
                <div class="alert alert-warning">
                    <?php echo xlt('No patient selected. Pass pid parameter in URL, e.g., ?pid=123'); ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Header: Add New Template -->
    <div class="row mb-4">
        <div class="col-md-8">
            <h2 class="text-primary">
                <i class="fas fa-file-alt me-2"></i><?php echo xlt('Template Management'); ?>
            </h2>
            <p class="text-muted"><?php echo xlt('Create and manage document templates for patient records'); ?></p>
        </div>
        <div class="col-md-4 text-end">
            <button class="btn btn-primary btn-lg" data-bs-toggle="modal" data-bs-target="#templateModal" id="addTemplateBtn">
                <i class="fas fa-plus me-2"></i><?php echo xlt('Add New Template'); ?>
            </button>
        </div>
    </div>

    <!-- Template List -->
    <div class="row" id="templateList">
        <!-- Templates will be loaded here by JS -->
    </div>

    <!-- Preview Area -->
    <div class="row">
        <div class="col-12">
            <h5><?php echo xlt('Preview with patient data'); ?></h5>
            <div id="previewArea"><?php echo xlt('Select or create a template, then click Preview to see it with patient data.'); ?></div>
        </div>
    </div>
</div>

<!-- Template Modal -->
<div class="modal fade" id="templateModal" tabindex="-1" aria-labelledby="templateModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="templateModalLabel">
                    <i class="fas fa-file-plus me-2"></i><span id="modalTitle"><?php echo xlt('Create New Template'); ?></span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="<?php echo xlt('Close'); ?>"></button>
            </div>
            <div class="modal-body">
                <form id="templateForm">
                    <input type="hidden" id="templateId" name="templateId" value="">
                    <div class="row">
                        <!-- Left Side -->
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="templateName" class="form-label fw-bold">
                                    <i class="fas fa-tag me-1"></i><?php echo xlt('Template Name'); ?>
                                </label>
                                <input type="text" class="form-control" id="templateName" name="templateName"
                                       placeholder="<?php echo xlt('Enter template name'); ?>" required>
                            </div>
                            <div class="mb-3">
                                <label for="templateContent" class="form-label fw-bold">
                                    <i class="fas fa-edit me-1"></i><?php echo xlt('Content'); ?>
                                </label>
                                <textarea class="form-control content-area" id="templateContent" name="templateContent"
                                          placeholder="<?php echo xlt('Enter template content here...'); ?>" rows="8" required></textarea>
                                <div class="form-text">
                                    <?php echo xlt('Use variables from the right panel to create dynamic content'); ?>
                                </div>
                            </div>
                        </div>
                        <!-- Right Side - Variables -->
                        <div class="col-md-6">
                            <div class="card h-100">
                                <div class="card-header bg-light">
                                    <h6 class="card-title mb-0">
                                        <i class="fas fa-code me-1"></i><?php echo xlt('Available Variables'); ?>
                                    </h6>
                                </div>
                                <div class="card-body">
                                    <p class="text-muted small mb-3"><?php echo xlt('Click any variable to insert it into your template content'); ?></p>
                                    <div class="mb-3">
                                        <h6 class="text-primary"><?php echo xlt('Patient Information'); ?></h6>
                                        <button type="button" class="btn btn-outline-primary variable-btn" data-variable="{{firstname}}">{{firstname}}</button>
                                        <button type="button" class="btn btn-outline-primary variable-btn" data-variable="{{lastname}}">{{lastname}}</button>
                                        <button type="button" class="btn btn-outline-primary variable-btn" data-variable="{{dob}}">{{dob}}</button>
                                        <button type="button" class="btn btn-outline-primary variable-btn" data-variable="{{fullname}}">{{fullname}}</button>
                                    </div>
                                    <div class="mb-3">
                                        <h6 class="text-success"><?php echo xlt('Contact Information'); ?></h6>
                                        <button type="button" class="btn btn-outline-success variable-btn" data-variable="{{phone}}">{{phone}}</button>
                                        <button type="button" class="btn btn-outline-success variable-btn" data-variable="{{email}}">{{email}}</button>
                                        <button type="button" class="btn btn-outline-success variable-btn" data-variable="{{address}}">{{address}}</button>
                                    </div>
                                    <div class="mb-3">
                                        <h6 class="text-info"><?php echo xlt('Date/Time'); ?></h6>
                                        <button type="button" class="btn btn-outline-info variable-btn" data-variable="{{today}}">{{today}}</button>
                                        <button type="button" class="btn btn-outline-info variable-btn" data-variable="{{time}}">{{time}}</button>
                                    </div>
                                    <div class="alert alert-info small">
                                        <i class="fas fa-info-circle me-1"></i>
                                        <strong><?php echo xlt('Tip:'); ?></strong> <?php echo xlt('Variables will be automatically replaced with actual patient data when previewing or generating the document.'); ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1"></i><?php echo xlt('Cancel'); ?>
                </button>
                <button type="button" class="btn btn-primary" id="saveUpdateBtn">
                    <i class="fas fa-save me-1"></i><span id="saveUpdateText"><?php echo xlt('Save Template'); ?></span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>

<script>
    // AJAX endpoint URL and CSRF token
    const CRUD_URL = "<?php echo $webroot; ?>/interface/Templates/template_library.php";
    const CSRF_TOKEN = "<?php echo attr($csrfToken); ?>";

    // Patient data from PHP - using proper JSON encoding
    const patientData = <?php echo json_encode($patientData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;

    let templates = [];

    // Define insertVariable function before it's used
    function insertVariable(variable) {
        const textarea = document.getElementById('templateContent');
        if (!textarea) return;
        
        const cursorPos = textarea.selectionStart;
        const textBefore = textarea.value.substring(0, cursorPos);
        const textAfter = textarea.value.substring(cursorPos);
        textarea.value = textBefore + variable + textAfter;
        textarea.focus();
        textarea.setSelectionRange(cursorPos + variable.length, cursorPos + variable.length);
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    document.addEventListener('DOMContentLoaded', function() {
        // Add event listeners for variable buttons
        document.querySelectorAll('.variable-btn').forEach(button => {
            button.addEventListener('click', function() {
                const variable = this.getAttribute('data-variable');
                if (variable) {
                    insertVariable(variable);
                }
            });
        });

        // Fetch templates on load
        fetchTemplates();
    });

    function fetchTemplates() {
        fetch(`${CRUD_URL}?action=list`, {
            method: 'GET',
            credentials: 'same-origin'
        })
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(result => {
            if (result.success) {
                templates = result.templates;
                loadTemplates();
            } else {
                console.error('Failed to fetch templates:', result.message);
                // Show mock data for testing if backend isn't ready
                templates = [
                    {
                        id: 1,
                        name: 'Sample Template',
                        content: 'Dear {{fullname}},\n\nThis is a sample template for {{dob}}.\n\nSincerely,\nYour Doctor',
                        created_date: '2024-01-01',
                        modified_date: '2024-01-01'
                    }
                ];
                loadTemplates();
            }
        })
        .catch(err => {
            console.error('Error fetching templates:', err);
            // Show empty state
            loadTemplates();
        });
    }

    function loadTemplates() {
        const templateList = document.getElementById('templateList');
        if (!templates || templates.length === 0) {
            templateList.innerHTML = `
                <div class="col-12">
                    <div class="card text-center py-5">
                        <div class="card-body">
                            <i class="fas fa-file-plus fa-3x text-muted mb-3"></i>
                            <h5 class="text-muted"><?php echo xlt('No Templates Found'); ?></h5>
                            <p class="text-muted"><?php echo xlt('Click "Add New Template" to create your first template'); ?></p>
                        </div>
                    </div>
                </div>
            `;
            return;
        }
        let html = '';
        templates.forEach(template => {
            html += `
                <div class="col-12 mb-2">
                    <div class="alert alert-light border d-flex justify-content-between align-items-center">
                        <strong><i class="fas fa-file-alt me-2 text-primary"></i>${escapeHtml(template.name)}</strong>
                        <div>
                            <button class="btn btn-sm btn-outline-secondary me-2" onclick="startEditTemplate(${template.id})">
                                <i class="fas fa-edit"></i>
                            </button>
                            <button class="btn btn-sm btn-outline-info me-2" onclick="previewTemplate(${template.id})">
                                <i class="fas fa-eye"></i>
                            </button>
                            <button class="btn btn-sm btn-outline-danger" onclick="deleteTemplate(${template.id})">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>
            `;
        });
        templateList.innerHTML = html;
    }

    // Define text constants to avoid PHP string escaping issues
    const TEXT_CONSTANTS = {
        createNewTemplate: <?php echo json_encode(xlt('Create New Template'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
        saveTemplate: <?php echo json_encode(xlt('Save Template'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
        updateTemplate: <?php echo json_encode(xlt('Update Template'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
        fillBothFields: <?php echo json_encode(xlt('Please fill in both template name and content.'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
        savedSuccessfully: <?php echo json_encode(xlt('Template saved successfully!'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
        errorSaving: <?php echo json_encode(xlt('Error saving template:'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
        errorSavingGeneric: <?php echo json_encode(xlt('Error saving template'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
        updatedSuccessfully: <?php echo json_encode(xlt('Template updated successfully!'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
        errorUpdating: <?php echo json_encode(xlt('Error updating template:'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
        errorUpdatingGeneric: <?php echo json_encode(xlt('Error updating template'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
        confirmDelete: <?php echo json_encode(xlt('Are you sure you want to delete this template?'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
        deletedSuccessfully: <?php echo json_encode(xlt('Template deleted successfully!'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
        errorDeleting: <?php echo json_encode(xlt('Error deleting template:'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
        errorDeletingGeneric: <?php echo json_encode(xlt('Error deleting template'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>
    };

    document.getElementById('addTemplateBtn').addEventListener('click', () => {
        document.getElementById('templateForm').reset();
        document.getElementById('templateId').value = '';
        document.getElementById('modalTitle').textContent = TEXT_CONSTANTS.createNewTemplate;
        document.getElementById('saveUpdateText').textContent = TEXT_CONSTANTS.saveTemplate;
    });

    document.getElementById('saveUpdateBtn').addEventListener('click', () => {
        const id = document.getElementById('templateId').value;
        if (id) {
            updateTemplate(id);
        } else {
            saveTemplate();
        }
    });

    function saveTemplate() {
        const name = document.getElementById('templateName').value.trim();
        const content = document.getElementById('templateContent').value.trim();
        if (!name || !content) {
            alert(TEXT_CONSTANTS.fillBothFields);
            return;
        }
        const payload = { name, content };
        fetch(`${CRUD_URL}?action=save`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': CSRF_TOKEN
            },
            body: JSON.stringify(payload)
        })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                templates.push(result.template);
                loadTemplates();
                showAlert(TEXT_CONSTANTS.savedSuccessfully, 'success');
                const modalEl = document.getElementById('templateModal');
                const modal = bootstrap.Modal.getInstance(modalEl);
                if (modal) modal.hide();
            } else {
                alert(TEXT_CONSTANTS.errorSaving + ' ' + result.message);
            }
        })
        .catch(err => {
            console.error('Error saving template:', err);
            alert(TEXT_CONSTANTS.errorSavingGeneric);
        });
    }

    function startEditTemplate(templateId) {
        const template = templates.find(t => t.id === templateId);
        if (!template) return;
        document.getElementById('templateId').value = template.id;
        document.getElementById('templateName').value = template.name;
        document.getElementById('templateContent').value = template.content;
        document.getElementById('modalTitle').textContent = TEXT_CONSTANTS.updateTemplate;
        document.getElementById('saveUpdateText').textContent = TEXT_CONSTANTS.updateTemplate;
        const modal = new bootstrap.Modal(document.getElementById('templateModal'));
        modal.show();
    }

    function updateTemplate(id) {
        const name = document.getElementById('templateName').value.trim();
        const content = document.getElementById('templateContent').value.trim();
        if (!name || !content) {
            alert(TEXT_CONSTANTS.fillBothFields);
            return;
        }
        const payload = { id: parseInt(id), name, content };
        fetch(`${CRUD_URL}?action=update`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': CSRF_TOKEN
            },
            body: JSON.stringify(payload)
        })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                const idx = templates.findIndex(t => t.id === parseInt(id));
                if (idx !== -1) {
                    templates[idx].name = name;
                    templates[idx].content = content;
                    templates[idx].modified_date = result.template.modified_date;
                    templates[idx].modified_by = result.template.modified_by;
                }
                loadTemplates();
                showAlert(TEXT_CONSTANTS.updatedSuccessfully, 'success');
                const modalEl = document.getElementById('templateModal');
                const modal = bootstrap.Modal.getInstance(modalEl);
                if (modal) modal.hide();
            } else {
                alert(TEXT_CONSTANTS.errorUpdating + ' ' + result.message);
            }
        })
        .catch(err => {
            console.error('Error updating template:', err);
            alert(TEXT_CONSTANTS.errorUpdatingGeneric);
        });
    }

    function deleteTemplate(templateId) {
        if (!confirm(TEXT_CONSTANTS.confirmDelete)) return;
        fetch(`${CRUD_URL}?action=delete&id=${templateId}`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-Token': CSRF_TOKEN
            }
        })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                templates = templates.filter(t => t.id !== templateId);
                loadTemplates();
                showAlert(TEXT_CONSTANTS.deletedSuccessfully, 'danger');
            } else {
                alert(TEXT_CONSTANTS.errorDeleting + ' ' + result.message);
            }
        })
        .catch(err => {
            console.error('Error deleting template:', err);
            alert(TEXT_CONSTANTS.errorDeletingGeneric);
        });
    }

    // Preview template with patient data
    function previewTemplate(templateId) {
        const template = templates.find(t => t.id === templateId);
        if (!template) return;
        let content = template.content;
        // Replace placeholders: {{firstname}}, {{lastname}}, {{dob}}, {{fullname}}, {{phone}}, {{email}}, {{address}}
        if (patientData && Object.keys(patientData).length > 0) {
            content = content
                .replace(/{{\s*firstname\s*}}/gi, escapeHtml(patientData.firstname || ''))
                .replace(/{{\s*lastname\s*}}/gi, escapeHtml(patientData.lastname || ''))
                .replace(/{{\s*fullname\s*}}/gi, escapeHtml(patientData.fullname || ''))
                .replace(/{{\s*dob\s*}}/gi, escapeHtml(patientData.dob || ''))
                .replace(/{{\s*phone\s*}}/gi, escapeHtml(patientData.phone || ''))
                .replace(/{{\s*email\s*}}/gi, escapeHtml(patientData.email || ''))
                .replace(/{{\s*address\s*}}/gi, escapeHtml(patientData.address || ''));
        }
        // Replace date/time placeholders
        const today = new Date();
        const yyyy = today.getFullYear();
        const mm = String(today.getMonth()+1).padStart(2,'0');
        const dd = String(today.getDate()).padStart(2,'0');
        const HH = String(today.getHours()).padStart(2,'0');
        const MI = String(today.getMinutes()).padStart(2,'0');
        const formattedDate = `${yyyy}-${mm}-${dd}`;
        const formattedTime = `${HH}:${MI}`;
        content = content
            .replace(/{{\s*today\s*}}/gi, formattedDate)
            .replace(/{{\s*time\s*}}/gi, formattedTime);
        // Display in previewArea
        document.getElementById('previewArea').textContent = content;
    }

    function showAlert(message, type) {
        const alertDiv = document.createElement('div');
        alertDiv.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
        alertDiv.style.top = '20px';
        alertDiv.style.right = '20px';
        alertDiv.style.zIndex = '9999';
        alertDiv.innerHTML = `
            ${escapeHtml(message)}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        `;
        document.body.appendChild(alertDiv);
        setTimeout(() => {
            if (alertDiv.parentNode) {
                alertDiv.remove();
            }
        }, 3000);
    }

    // Reset modal when closed
    document.getElementById('templateModal').addEventListener('hidden.bs.modal', function () {
        document.getElementById('templateForm').reset();
        document.getElementById('templateId').value = '';
        document.getElementById('modalTitle').textContent = TEXT_CONSTANTS.createNewTemplate;
        document.getElementById('saveUpdateText').textContent = TEXT_CONSTANTS.saveTemplate;
    });
</script>
</body>
</html>