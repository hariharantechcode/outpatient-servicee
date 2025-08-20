<?php
// Enable error display while debugging; disable in production
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Include OpenEMR globals and libraries
// Adjust the paths if your directory structure differs
$globals_path = __DIR__ . "/../globals.php";
require_once("../../interface/globals.php");
require_once("$srcdir/lists.inc.php");
require_once("$srcdir/user.inc.php");

use OpenEMR\Core\Header;
use OpenEMR\Common\Csrf\CsrfUtils;

// Note: We are not embedding patientData in this page, since we only insert placeholders.
// If you had logic to fetch $pid etc., omit it here or keep as needed elsewhere.
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- CSRF token meta tag for AJAX calls if your API checks it -->
    <meta name="csrf-token" content="<?php echo attr(CsrfUtils::collectCsrfToken()); ?>">
    <title>Template Management - OpenEMR</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome for icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Your custom CSS for template popup/listing -->
    <link rel="stylesheet" href="<?php echo $GLOBALS['webroot']; ?>/interface/Templates/css/template_popup.css" />
    <style>
      /* Example: ensure textarea scrolls if content large */
      .content-area {
        font-family: monospace;
      }
      /* You may add custom styles here */
    </style>
</head>
<body class="bg-light">
    <div class="container-fluid py-4">
        <!-- Header -->
        <div class="row mb-4">
            <div class="col-md-6">
                <h2 class="text-primary">
                    <i class="fas fa-file-alt me-2"></i>Template Management
                </h2>
                <p class="text-muted">Create and manage document templates for patient records</p>
            </div>
            <div class="col-md-6 text-end">
                <button class="btn btn-outline-secondary me-2" onclick="refreshPage()" title="Refresh Page">
                    <i class="fas fa-sync-alt me-2"></i>Refresh
                </button>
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
            <!-- Templates will be loaded here via JS -->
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
                        <!-- Hidden CSRF token for form submission -->
                        <input type="hidden" name="csrf_token" value="<?php echo attr(CsrfUtils::collectCsrfToken()); ?>">

                        <div class="row">
                            <!-- Left Side: Template Name & Content -->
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
                                        Click variables on the right to insert placeholders (e.g. <code>{{firstname}}</code>). 
                                        Supported: firstname, lastname, dob, fullname, email.
                                    </div>
                                </div>
                            </div>

                            <!-- Right Side: Available Variables -->
                            <div class="col-md-6">
                                <div class="card h-100">
                                    <div class="card-header bg-light">
                                        <h6 class="card-title mb-0">
                                            <i class="fas fa-code me-1"></i>Available Variables
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <p class="text-muted small mb-3">
                                            Click any variable to insert its placeholder into your template.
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

                                        <!-- Date/Time section removed -->

                                        <div class="alert alert-info small">
                                            <i class="fas fa-info-circle me-1"></i>
                                            <strong>Tip:</strong> Placeholders like <code>{{variable}}</code> are inserted into the template. 
                                            When you later generate or preview for a patient, replace them server-side with real values.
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
                    <!-- If you implement preview later, uncomment:
                    <button type="button" class="btn btn-info" onclick="previewTemplate()">
                        <i class="fas fa-eye me-1"></i>Preview
                    </button>
                    -->
                    <button type="button" class="btn btn-primary" id="saveTemplateBtn" onclick="saveTemplate()">
                        <i class="fas fa-save me-1"></i>Save Template
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS Bundle (includes Popper) -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>

    <script>
        let templates = [];
        let currentEditingId = null;
        const apiUrl = 'template_api.php';  // Your endpoint for CRUD actions

        document.addEventListener('DOMContentLoaded', function() {
            loadTemplates();
            document.getElementById('searchTemplates').addEventListener('input', filterTemplates);
            // Reset modal on close
            const templateModal = document.getElementById('templateModal');
            templateModal.addEventListener('hidden.bs.modal', function () {
                document.getElementById('templateForm').reset();
                currentEditingId = null;
                // Reset modal title and button
                document.getElementById('templateModalLabel').innerHTML =
                    '<i class="fas fa-file-plus me-2"></i>Create New Template';
                document.getElementById('saveTemplateBtn').innerHTML =
                    '<i class="fas fa-save me-1"></i>Save Template';
                // Reset CSRF token if needed
                const csrfInput = this.querySelector('input[name="csrf_token"]');
                if (csrfInput) {
                    csrfInput.value = getCsrfToken();
                }
            });
        });

        // Refresh page with a brief loading state
        function refreshPage() {
            const refreshBtn = document.querySelector('button[onclick="refreshPage()"]');
            const originalContent = refreshBtn.innerHTML;
            refreshBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Refreshing...';
            refreshBtn.disabled = true;
            setTimeout(() => {
                window.location.reload();
            }, 500);
        }

        // Show or hide loading spinner around template list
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

        // Load templates from server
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

        // Display templates in cards
        function displayTemplates() {
            const templateList = document.getElementById('templateList');
            if (!templates || templates.length === 0) {
                displayNoTemplates();
                return;
            }
            let templateHTML = '';
            templates.forEach(template => {
                // Format dates (you may still show created/updated if desired)
                let createdDate = '';
                let updatedDateHtml = '';
                if (template.created_date) {
                    createdDate = new Date(template.created_date).toLocaleDateString();
                }
                if (template.updated_date) {
                    const ud = new Date(template.updated_date).toLocaleDateString();
                    updatedDateHtml = `<small class="text-muted d-block">Updated ${ud}</small>`;
                }
                templateHTML += `
                    <div class="col-lg-6 col-xl-4 mb-3">
                        <div class="card template-item">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div class="flex-grow-1">
                                        <h6 class="card-title mb-1">
                                            <i class="fas fa-file-alt me-2 text-primary"></i>${escapeHtml(template.name)}
                                        </h6>
                                        <div class="template-meta mb-1">
                                            <small>Created by ${escapeHtml(template.creator_name)}</small>
                                            ${updatedDateHtml}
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

        // Show “no templates” message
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

        // Insert placeholder variable into textarea
        function insertVariable(key) {
            const contentTextarea = document.getElementById('templateContent');
            if (!contentTextarea) return;
            const placeholder = `{{${key}}}`;
            const cursorPos = contentTextarea.selectionStart;
            const textBefore = contentTextarea.value.substring(0, cursorPos);
            const textAfter = contentTextarea.value.substring(cursorPos);
            contentTextarea.value = textBefore + placeholder + textAfter;
            contentTextarea.focus();
            const newPos = cursorPos + placeholder.length;
            contentTextarea.setSelectionRange(newPos, newPos);
        }

        // Save or update template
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
                    // Create new template
                    response = await fetch(`${apiUrl}?action=create`, {
                        method: 'POST',
                        body: formData
                    });
                }
                const result = await response.json();
                if (result.success) {
                    showAlert(result.message, 'success');
                    // Reset and close modal
                    form.reset();
                    const modalElem = document.getElementById('templateModal');
                    const modalInst = bootstrap.Modal.getInstance(modalElem);
                    if (modalInst) modalInst.hide();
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

        // View template details in modal (read-only)
        async function viewTemplate(templateId) {
            try {
                const response = await fetch(`${apiUrl}?action=get&id=${templateId}`);
                const result = await response.json();
                if (result.success) {
                    const template = result.data;
                    // Build modal HTML
                    const modalId = 'viewTemplateModal';
                    const existingModal = document.getElementById(modalId);
                    if (existingModal) existingModal.remove();
                    const createdDate = template.created_date ? new Date(template.created_date).toLocaleDateString() : '';
                    const updatedDate = template.updated_date ? new Date(template.updated_date).toLocaleDateString() : null;
                    const updatedHtml = updatedDate ? updatedDate : 'Never';
                    const modalHtml = `
                        <div class="modal fade" id="${modalId}" tabindex="-1" aria-hidden="true">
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
                                                <strong>Created:</strong> ${createdDate}
                                            </div>
                                        </div>
                                        <div class="row mb-3">
                                            <div class="col-md-6">
                                                <strong>Last Updated:</strong> ${updatedHtml}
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
                                        <button type="button" class="btn btn-primary" onclick="editTemplate(${template.id}); bootstrap.Modal.getInstance(document.getElementById('${modalId}')).hide();">
                                            <i class="fas fa-edit me-1"></i>Edit Template
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;
                    document.body.insertAdjacentHTML('beforeend', modalHtml);
                    const modalInst = new bootstrap.Modal(document.getElementById(modalId));
                    modalInst.show();
                    document.getElementById(modalId).addEventListener('hidden.bs.modal', function() {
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

        // Edit template: load into modal for editing
        async function editTemplate(templateId) {
            try {
                const response = await fetch(`${apiUrl}?action=get&id=${templateId}`);
                const result = await response.json();
                if (result.success) {
                    const template = result.data;
                    document.getElementById('templateName').value = template.name;
                    document.getElementById('templateContent').value = template.content;
                    currentEditingId = templateId;
                    // Update modal title and button
                    document.getElementById('templateModalLabel').innerHTML =
                        '<i class="fas fa-edit me-2"></i>Edit Template';
                    document.getElementById('saveTemplateBtn').innerHTML =
                        '<i class="fas fa-save me-1"></i>Update Template';
                    // Show modal
                    const modalInst = new bootstrap.Modal(document.getElementById('templateModal'));
                    modalInst.show();
                } else {
                    showAlert(result.message || 'Failed to load template', 'danger');
                }
            } catch (error) {
                console.error('Error loading template for edit:', error);
                showAlert('Error loading template. Please try again.', 'danger');
            }
        }

        // Delete template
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

        // Filter templates in the displayed list
        function filterTemplates() {
            const searchTerm = document.getElementById('searchTemplates').value.toLowerCase();
            const filtered = templates.filter(template => {
                return !searchTerm ||
                    template.name.toLowerCase().includes(searchTerm) ||
                    template.content.toLowerCase().includes(searchTerm);
            });
            // Temporarily override templates for display
            const original = templates;
            templates = filtered;
            displayTemplates();
            templates = original;
        }

        // Show alert messages
        function showAlert(message, type) {
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
            alertDiv.style.top = '20px';
            alertDiv.style.right = '20px';
            alertDiv.style.zIndex = '9999';
            alertDiv.style.minWidth = '300px';
            alertDiv.innerHTML = `
                ${escapeHtml(message)}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            `;
            document.body.appendChild(alertDiv);
            setTimeout(() => {
                if (alertDiv.parentNode) {
                    alertDiv.remove();
                }
            }, 5000);
        }

        // Escape HTML to prevent injection
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Get CSRF token from meta tag
        function getCsrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.content || '';
        }

        // Optional: If later you want a preview function, you could implement:
        /*
        function previewTemplate() {
            const contentTextarea = document.getElementById('templateContent');
            let templateText = contentTextarea.value;
            // If you have patientData embedded and want preview, do replacement here.
            showAlert('Preview not implemented.', 'info');
        }
        */
    </script>
</body>
</html>
