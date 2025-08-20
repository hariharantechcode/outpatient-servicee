<?php
// Enable error display while debugging; disable in production
ini_set('display_errors', 1);
error_reporting(E_ALL);

$globals_path = __DIR__ . "/../globals.php";
require_once("../../interface/globals.php");
require_once("$srcdir/lists.inc.php");
require_once("$srcdir/user.inc.php");

use OpenEMR\Core\Header;
use OpenEMR\Common\Csrf\CsrfUtils;

// For debugging: uncomment if needed
// print_r($_SESSION['authUserID']);

$patientData = null;
if ($pid > 0) {
    // Fetch patient row
    $row = sqlQuery(
        "SELECT p.*, IF(ISNULL(p.providerID), NULL, CONCAT(u.lname,',',u.fname)) AS pcp 
         FROM patient_data p 
         LEFT OUTER JOIN users u ON u.id = p.providerID 
         WHERE pid = ?",
        array($pid)
    );
    if ($row) {
        // Format date of birth as YYYY-MM-DD or as desired
        $dob = !empty($row['DOB']) ? date('Y-m-d', strtotime($row['DOB'])) : '';
        $patientData = [
            'firstname' => $row['fname'] ?? '',
            'lastname'  => $row['lname'] ?? '',
            'fullname'  => trim(($row['fname'] ?? '') . ' ' . ($row['lname'] ?? '')),
            'dob'       => $dob,
            'email'     => $row['email'] ?? '',
            // You can add other fields if needed
            'today'     => date('Y-m-d'),
            'time'      => date('H:i'),
        ];
    }
    // else $patientData remains null
}

// Encode patient data for JS. If null, embed empty object.
$jsPatientData = json_encode($patientData ?: new stdClass());
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Add CSRF token meta tag -->
    <meta name="csrf-token" content="<?php echo attr(CsrfUtils::collectCsrfToken()); ?>">
    <title>Template Management - OpenEMR</title>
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
        .template-item {
            border-left: 4px solid #0d6efd;
            transition: all 0.3s ease;
        }
        .template-item:hover {
            background-color: #f8f9fa;
            border-left-color: #0a58ca;
        }
        .loading-spinner {
            display: none;
        }
        .template-meta {
            font-size: 0.875rem;
            color: #6c757d;
        }
        /* Reduced width and height styles for template items */
        .template-item {
            max-width: 610px;
        }
        .template-item .card-body {
            /* padding: 0.75rem; */
        }
        .template-content {
            font-size: 0.85rem;
            line-height: 1.3;
        }
        .template-meta {
            font-size: 0.75rem;
        }
        .template-item .card-title {
            font-size: 1rem;
            margin-bottom: 0.25rem;
        }
    </style>
</head>
<body class="bg-light">
    <div class="container-fluid py-4">
        <!-- Header -->
        <div class="row mb-4">
            <div class="col-md-8">
                <h2 class="text-primary">
                    <i class="fas fa-file-alt me-2"></i>Template Management
                </h2>
                <p class="text-muted">Create and manage document templates for patient records</p>
            </div>
            <div class="col-md-4 text-end">
                <button class="btn btn-primary btn-lg" data-bs-toggle="modal" data-bs-target="#templateModal">
                    <i class="fas fa-plus me-2"></i>Add New Template
                </button>
            </div>
        </div>

        <!-- Search -->
        <div class="row mb-3">
            <div class="col-md-6">
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-search"></i></span>
                    <input type="text" class="form-control" id="searchTemplates" placeholder="Search templates...">
                </div>
            </div>
        </div>

        <!-- Loading Spinner -->
        <div class="text-center loading-spinner" id="loadingSpinner">
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="mt-2 text-muted">Loading templates...</p>
        </div>

        <!-- Template List -->
        <div class="row" id="templateList">
            <!-- Templates will be loaded here -->
        </div>
    </div>

    <!-- Template Modal -->
    <div class="modal fade" id="templateModal" tabindex="-1" aria-labelledby="templateModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="templateModalLabel">
                        <i class="fas fa-file-plus me-2"></i>Create New Template
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="templateForm">
                        <!-- Add hidden CSRF token field -->
                        <input type="hidden" name="csrf_token" value="<?php echo attr(CsrfUtils::collectCsrfToken()); ?>">
                        
                        <div class="row">
                            <!-- Left Side -->
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="templateName" class="form-label fw-bold">
                                        <i class="fas fa-tag me-1"></i>Template Name
                                    </label>
                                    <input type="text" class="form-control" id="templateName" name="templateName" 
                                           placeholder="Enter template name" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="templateContent" class="form-label fw-bold">
                                        <i class="fas fa-edit me-1"></i>Content
                                    </label>
                                    <textarea class="form-control content-area" id="templateContent" name="templateContent" 
                                              placeholder="Enter template content here..." rows="12" required></textarea>
                                    <div class="form-text">
                                        Click variables on the right to insert actual patient data (if available).
                                    </div>
                                </div>
                            </div>

                            <!-- Right Side - Variables -->
                            <div class="col-md-6">
                                <div class="card h-100">
                                    <div class="card-header bg-light">
                                        <h6 class="card-title mb-0">
                                            <i class="fas fa-code me-1"></i>Available Variables
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <p class="text-muted small mb-3">
                                            Click any variable to insert its value into your template content.
                                        </p>
                                        
                                        <div class="mb-3">
                                            <h6 class="text-primary">Patient Information</h6>
                                            <button type="button" class="btn btn-outline-primary variable-btn" 
                                                    onclick="insertVariable('firstname')">
                                                {{firstname}}
                                            </button>
                                            <button type="button" class="btn btn-outline-primary variable-btn" 
                                                    onclick="insertVariable('lastname')">
                                                {{lastname}}
                                            </button>
                                            <button type="button" class="btn btn-outline-primary variable-btn" 
                                                    onclick="insertVariable('dob')">
                                                {{dob}}
                                            </button>
                                            <button type="button" class="btn btn-outline-primary variable-btn" 
                                                    onclick="insertVariable('fullname')">
                                                {{fullname}}
                                            </button>
                                        </div>

                                        <div class="mb-3">
                                            <h6 class="text-success">Contact Information</h6>
                                            <button type="button" class="btn btn-outline-success variable-btn" 
                                                    onclick="insertVariable('email')">
                                                {{email}}
                                            </button>
                                        </div>

                                        <div class="mb-3">
                                            <h6 class="text-info">Date/Time</h6>
                                            <button type="button" class="btn btn-outline-info variable-btn" 
                                                    onclick="insertVariable('today')">
                                                {{today}}
                                            </button>
                                            <button type="button" class="btn btn-outline-info variable-btn" 
                                                    onclick="insertVariable('time')">
                                                {{time}}
                                            </button>
                                        </div>

                                        <div class="alert alert-info small">
                                            <i class="fas fa-info-circle me-1"></i>
                                            <strong>Tip:</strong> If patient data is not available, the actual values will be inserted if a patient is selected.
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-1"></i>Cancel
                    </button>
                    <button type="button" class="btn btn-primary" id="saveTemplateBtn" onclick="saveTemplate()">
                        <i class="fas fa-save me-1"></i>Save Template
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>

    <script>
        let templates = [];
        let currentEditingId = null;
        const apiUrl = 'template_api.php';
        var patientData = <?php echo $jsPatientData; ?>;
        console.log("Embedded patientData:", patientData);
        
        document.addEventListener('DOMContentLoaded', function() {
            loadTemplates();
            document.getElementById('searchTemplates').addEventListener('input', filterTemplates);
        });

        // Function to show/hide loading spinner
        function toggleLoading(show) {
            const spinner = document.getElementById('loadingSpinner');
            const templateList = document.getElementById('templateList');
            
            if (show) {
                spinner.style.display = 'block';
                templateList.style.display = 'none';
            } else {
                spinner.style.display = 'none';
                templateList.style.display = 'block';
            }
        }

        // Function to load and display templates
        async function loadTemplates() {
            toggleLoading(true);
            
            try {
                const response = await fetch(`${apiUrl}?action=list`);
                const result = await response.json();
                
                if (result.success) {
                    templates = result.data;
                    displayTemplates();
                } else {
                    showAlert(result.message || 'Failed to load templates', 'danger');
                    displayNoTemplates();
                }
            } catch (error) {
                console.error('Error loading templates:', error);
                showAlert('Error loading templates. Please try again.', 'danger');
                displayNoTemplates();
            } finally {
                toggleLoading(false);
            }
        }

        // Function to display templates
       // Function to display templates (modified to show only names)
function displayTemplates() {
    const templateList = document.getElementById('templateList');
    
    if (templates.length === 0) {
        displayNoTemplates();
        return;
    }

    let templateHTML = '';
    templates.forEach(template => {
        const createdDate = new Date(template.created_date).toLocaleDateString();
        const updatedDate = template.updated_date ? 
            new Date(template.updated_date).toLocaleDateString() : null;
        
        templateHTML += `
            <div class="col-lg-6 col-xl-8 mb-3">
                <div class="card template-item">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <div class="flex-grow-1">
                                <h6 class="card-title mb-1">
                                    <i class="fas fa-file-alt me-2 text-primary"></i>${escapeHtml(template.name)}
                                </h6>
                                <div class="template-meta mb-1">
                                    <small>Created by ${escapeHtml(template.creator_name)}</small>
                                    ${updatedDate ? `<small class="text-muted d-block">Updated ${updatedDate}</small>` : ''}
                                </div>
                            </div>
                        </div>
                        <div class="mt-1 text-end">
                            <button class="btn btn-sm btn-outline-primary me-1" onclick="viewTemplate(${template.id})"
                                    title="View Template">
                                <i class="fas fa-eye"></i>
                            </button>
                            <button class="btn btn-sm btn-outline-secondary me-1" onclick="editTemplate(${template.id})"
                                    title="Edit Template">
                                <i class="fas fa-edit"></i>
                            </button>
                            <button class="btn btn-sm btn-outline-danger" onclick="deleteTemplate(${template.id})"
                                    title="Delete Template">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;
    });

    templateList.innerHTML = templateHTML;
}
        // Function to display no templates message
        function displayNoTemplates() {
            const templateList = document.getElementById('templateList');
            templateList.innerHTML = `
                <div class="col-12">
                    <div class="card text-center py-5">
                        <div class="card-body">
                            <i class="fas fa-file-plus fa-3x text-muted mb-3"></i>
                            <h5 class="text-muted">No Templates Found</h5>
                            <p class="text-muted">Click "Add New Template" to create your first template</p>
                        </div>
                    </div>
                </div>
            `;
        }

        // Function to insert variable into content textarea
        function insertVariable(key) {
            const contentTextarea = document.getElementById('templateContent');
            if (!contentTextarea) return;

            let valueToInsert = '';
            if (patientData && typeof patientData === 'object' && key in patientData) {
                valueToInsert = patientData[key] || '';
            }
            
            const cursorPos = contentTextarea.selectionStart;
            const textBefore = contentTextarea.value.substring(0, cursorPos);
            const textAfter = contentTextarea.value.substring(cursorPos);
            
            contentTextarea.value = textBefore + valueToInsert + textAfter;
            contentTextarea.focus();
            contentTextarea.setSelectionRange(cursorPos + valueToInsert.length, cursorPos + valueToInsert.length);
        }

        // Function to save template
        async function saveTemplate() {
            const form = document.getElementById('templateForm');
            const formData = new FormData(form);
            
            const templateName = formData.get('templateName').trim();
            const templateContent = formData.get('templateContent').trim();
            
            if (!templateName || !templateContent) {
                showAlert('Please fill in both template name and content.', 'warning');
                return;
            }

            const saveBtn = document.getElementById('saveTemplateBtn');
            const originalText = saveBtn.innerHTML;
            saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Saving...';
            saveBtn.disabled = true;

            try {
                let response;
                if (currentEditingId) {
                    // Update existing template
                    response = await fetch(`${apiUrl}?action=update`, {
                        method: 'PUT',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({
                            id: currentEditingId,
                            name: templateName,
                            content: templateContent
                        })
                    });
                } else {
                    // Create new template - FormData automatically includes the CSRF token
                    response = await fetch(`${apiUrl}?action=create`, {
                        method: 'POST',
                        body: formData
                    });
                }

                const result = await response.json();
                
                if (result.success) {
                    showAlert(result.message, 'success');
                    
                    // Reset form and close modal
                    form.reset();
                    const modalElem = document.getElementById('templateModal');
                    const modal = bootstrap.Modal.getInstance(modalElem);
                    if (modal) modal.hide();
                    
                    // Reload templates
                    loadTemplates();
                } else {
                    showAlert(result.message || 'Failed to save template', 'danger');
                }
            } catch (error) {
                console.error('Error saving template:', error);
                showAlert('Error saving template. Please try again.', 'danger');
            } finally {
                saveBtn.innerHTML = originalText;
                saveBtn.disabled = false;
            }
        }

        // Function to view template
        async function viewTemplate(templateId) {
            try {
                const response = await fetch(`${apiUrl}?action=get&id=${templateId}`);
                const result = await response.json();
                
                if (result.success) {
                    const template = result.data;
                    
                    // Create view modal content
                    const modalContent = `
                        <div class="modal fade" id="viewTemplateModal" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-lg">
                                <div class="modal-content">
                                    <div class="modal-header bg-info text-white">
                                        <h5 class="modal-title">
                                            <i class="fas fa-eye me-2"></i>View Template: ${escapeHtml(template.name)}
                                        </h5>
                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        <div class="row mb-3">
                                            <div class="col-md-6">
                                                <strong>Created by:</strong> ${escapeHtml(template.creator_name)}
                                            </div>
                                            <div class="col-md-6">
                                                <strong>Created:</strong> ${new Date(template.created_date).toLocaleDateString()}
                                            </div>
                                        </div>
                                        <div class="row mb-3">
                                            <div class="col-md-6">
                                                <strong>Last Updated:</strong> ${template.updated_date ? new Date(template.updated_date).toLocaleDateString() : 'Never'}
                                            </div>
                                        </div>
                                        <hr>
                                        <h6>Template Content:</h6>
                                        <div class="border p-3 bg-light" style="white-space: pre-wrap; max-height: 400px; overflow-y: auto;">
                                          ${escapeHtml(template.content)}
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                            <i class="fas fa-times me-1"></i>Close
                                        </button>
                                        <button type="button" class="btn btn-primary" onclick="editTemplate(${template.id}); bootstrap.Modal.getInstance(document.getElementById('viewTemplateModal')).hide();">
                                            <i class="fas fa-edit me-1"></i>Edit Template
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;
                    
                    // Remove existing view modal if any
                    const existingModal = document.getElementById('viewTemplateModal');
                    if (existingModal) {
                        existingModal.remove();
                    }
                    
                    // Add modal to body
                    document.body.insertAdjacentHTML('beforeend', modalContent);
                    
                    // Show modal
                    const modal = new bootstrap.Modal(document.getElementById('viewTemplateModal'));
                    modal.show();
                    
                    // Clean up modal when hidden
                    document.getElementById('viewTemplateModal').addEventListener('hidden.bs.modal', function() {
                        this.remove();
                    });
                } else {
                    showAlert(result.message || 'Failed to load template', 'danger');
                }
            } catch (error) {
                console.error('Error viewing template:', error);
                showAlert('Error loading template. Please try again.', 'danger');
            }
        }

        // Function to edit template
        async function editTemplate(templateId) {
            try {
                const response = await fetch(`${apiUrl}?action=get&id=${templateId}`);
                const result = await response.json();
                
                if (result.success) {
                    const template = result.data;
                    
                    // Populate form
                    document.getElementById('templateName').value = template.name;
                    document.getElementById('templateContent').value = template.content;
                    
                    // Set editing mode
                    currentEditingId = templateId;
                    
                    // Update modal title and button
                    document.getElementById('templateModalLabel').innerHTML = 
                        '<i class="fas fa-edit me-2"></i>Edit Template';
                    document.getElementById('saveTemplateBtn').innerHTML = 
                        '<i class="fas fa-save me-1"></i>Update Template';
                    
                    // Show modal
                    const modal = new bootstrap.Modal(document.getElementById('templateModal'));
                    modal.show();
                } else {
                    showAlert(result.message || 'Failed to load template', 'danger');
                }
            } catch (error) {
                console.error('Error loading template:', error);
                showAlert('Error loading template. Please try again.', 'danger');
            }
        }

        // Function to delete template
        async function deleteTemplate(templateId) {
            if (!confirm('Are you sure you want to delete this template? This action cannot be undone.')) {
                return;
            }

            try {
                const response = await fetch(`${apiUrl}?action=delete`, {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ id: templateId })
                });

                const result = await response.json();
                
                if (result.success) {
                    showAlert(result.message, 'success');
                    loadTemplates();
                } else {
                    showAlert(result.message || 'Failed to delete template', 'danger');
                }
            } catch (error) {
                console.error('Error deleting template:', error);
                showAlert('Error deleting template. Please try again.', 'danger');
            }
        }

        // Function to filter templates
        function filterTemplates() {
            const searchTerm = document.getElementById('searchTemplates').value.toLowerCase();
            
            const filteredTemplates = templates.filter(template => {
                return !searchTerm || 
                    template.name.toLowerCase().includes(searchTerm) ||
                    template.content.toLowerCase().includes(searchTerm);
            });
            
            // Temporarily update templates array for display
            const originalTemplates = templates;
            templates = filteredTemplates;
            displayTemplates();
            templates = originalTemplates;
        }

        // Function to show alerts
        function showAlert(message, type) {
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
            alertDiv.style.top = '20px';
            alertDiv.style.right = '20px';
            alertDiv.style.zIndex = '9999';
            alertDiv.style.minWidth = '300px';
            alertDiv.innerHTML = `
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            `;
            
            document.body.appendChild(alertDiv);
            
            // Auto dismiss after 5 seconds
            setTimeout(() => {
                if (alertDiv.parentNode) {
                    alertDiv.remove();
                }
            }, 5000);
        }

        // Function to escape HTML
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Updated function to get CSRF token
        function getCsrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.content || '';
        }

        // Reset modal when closed
        document.getElementById('templateModal').addEventListener('hidden.bs.modal', function () {
            document.getElementById('templateForm').reset();
            currentEditingId = null;
            
            // Reset modal title and button
            document.getElementById('templateModalLabel').innerHTML = 
                '<i class="fas fa-file-plus me-2"></i>Create New Template';
            document.getElementById('saveTemplateBtn').innerHTML = 
                '<i class="fas fa-save me-1"></i>Save Template';
                
            // Reset CSRF token in form
            const csrfInput = this.querySelector('input[name="csrf_token"]');
            if (csrfInput) {
                csrfInput.value = getCsrfToken();
            }
        });
    </script>
</body>
</html>