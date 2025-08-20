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
        $dob = !empty($row['DOB']) ? date('Y-m-d', strtotime($row['DOB'])) : '';
        $patientData = [
            'firstname' => $row['fname'] ?? '',
            'lastname'  => $row['lname'] ?? '',
            'fullname'  => trim(($row['fname'] ?? '') . ' ' . ($row['lname'] ?? '')),
            'dob'       => $dob,
            'phone'     => $row['phone_home'] ?? '',
            'email'     => $row['email'] ?? '',
            'address'   => $address,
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
                                              placeholder="Enter template content here..." rows="8" required></textarea>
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
                                                    onclick="insertVariable('phone')">
                                                {{phone}}
                                            </button>
                                            <button type="button" class="btn btn-outline-success variable-btn" 
                                                    onclick="insertVariable('email')">
                                                {{email}}
                                            </button>
                                            <button type="button" class="btn btn-outline-success variable-btn" 
                                                    onclick="insertVariable('address')">
                                                {{address}}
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
                                            <strong>Tip:</strong> If patient data is not available, nothing (or an empty string) will be inserted.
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
                    <button type="button" class="btn btn-primary" onclick="saveTemplate()">
                        <i class="fas fa-save me-1"></i>Save Template
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>

    <!-- Embed patientData for JavaScript -->
    <script>
        // patientData is an object with keys firstname, lastname, etc., or empty object if none.
        var patientData = <?php echo $jsPatientData; ?>;
        console.log("Embedded patientData:", patientData);
    </script>

    <script>
        // Sample data for demonstration (template list in-memory)
        let templates = [];

        // Load templates on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadTemplates();
        });

        // Function to load and display templates
        function loadTemplates() {
            const templateList = document.getElementById('templateList');
            
            if (templates.length === 0) {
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
                return;
            }

            let templateHTML = '';
            templates.forEach(template => {
                templateHTML += `
                    <div class="col-12">
                        <div class="alert alert-light border d-flex justify-content-between align-items-center">
                            <strong><i class="fas fa-file-alt me-2 text-primary"></i>${template.name}</strong>
                            <div>
                                <button class="btn btn-sm btn-outline-secondary me-2" onclick="editTemplate(${template.id})">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn btn-sm btn-outline-danger" onclick="deleteTemplate(${template.id})">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                `;
            });

            templateList.innerHTML = templateHTML;
        }

        /**
         * Insert a variable's value into the content textarea.
         * @param {string} key - The key in patientData, e.g. 'firstname'
         */
        function insertVariable(key) {
            const contentTextarea = document.getElementById('templateContent');
            if (!contentTextarea) return;

            let valueToInsert = '';
            if (patientData && typeof patientData === 'object' && key in patientData) {
                // If the field exists, use its value; else empty string
                valueToInsert = patientData[key] || '';
            }
            // If you want to insert the placeholder when no data, you could do:
            // if (!valueToInsert) {
            //     valueToInsert = `{{${key}}}`;
            // }
            const cursorPos = contentTextarea.selectionStart;
            const textBefore = contentTextarea.value.substring(0, cursorPos);
            const textAfter = contentTextarea.value.substring(cursorPos);
            
            contentTextarea.value = textBefore + valueToInsert + textAfter;
            contentTextarea.focus();
            // Move cursor after inserted text
            contentTextarea.setSelectionRange(cursorPos + valueToInsert.length, cursorPos + valueToInsert.length);
        }

        // Function to save template
        function saveTemplate() {
            const form = document.getElementById('templateForm');
            const formData = new FormData(form);
            
            const templateName = formData.get('templateName').trim();
            const templateContent = formData.get('templateContent').trim();
            
            if (!templateName || !templateContent) {
                alert('Please fill in both template name and content.');
                return;
            }

            // Create new template object
            const newTemplate = {
                id: templates.length > 0 ? Math.max(...templates.map(t => t.id)) + 1 : 1,
                name: templateName,
                content: templateContent,
                createdDate: new Date().toISOString().split('T')[0]
            };

            // Add to templates array
            templates.push(newTemplate);

            // Show success message
            showAlert('Template saved successfully!', 'success');

            // Reset form and close modal
            form.reset();
            const modalElem = document.getElementById('templateModal');
            const modal = bootstrap.Modal.getInstance(modalElem);
            if (modal) modal.hide();

            // Reload templates
            loadTemplates();

            // In a real application, you would send this data to your PHP backend
            // saveTemplateToDatabase(newTemplate);
        }

        // Function to edit template
        function editTemplate(templateId) {
            const template = templates.find(t => t.id === templateId);
            if (template) {
                document.getElementById('templateName').value = template.name;
                document.getElementById('templateContent').value = template.content;
                
                // Show modal
                const modal = new bootstrap.Modal(document.getElementById('templateModal'));
                modal.show();
                
                // Update save button to handle edit
                const saveBtn = document.querySelector('#templateModal .btn-primary[onclick^="saveTemplate"]');
                saveBtn.setAttribute('onclick', `updateTemplate(${templateId})`);
                saveBtn.innerHTML = '<i class="fas fa-save me-1"></i>Update Template';
            }
        }

        // Function to update existing template
        function updateTemplate(templateId) {
            const form = document.getElementById('templateForm');
            const formData = new FormData(form);
            
            const templateName = formData.get('templateName').trim();
            const templateContent = formData.get('templateContent').trim();
            
            if (!templateName || !templateContent) {
                alert('Please fill in both template name and content.');
                return;
            }

            // Find and update template
            const templateIndex = templates.findIndex(t => t.id === templateId);
            if (templateIndex !== -1) {
                templates[templateIndex].name = templateName;
                templates[templateIndex].content = templateContent;
                
                showAlert('Template updated successfully!', 'success');
                
                // Reset form and close modal
                form.reset();
                const modal = bootstrap.Modal.getInstance(document.getElementById('templateModal'));
                if (modal) modal.hide();
                
                // Reset save button
                const saveBtn = document.querySelector('#templateModal .btn-primary[onclick^="updateTemplate"]');
                if (saveBtn) {
                    saveBtn.setAttribute('onclick', 'saveTemplate()');
                    saveBtn.innerHTML = '<i class="fas fa-save me-1"></i>Save Template';
                }
                
                // Reload templates
                loadTemplates();
            }
        }

        // Function to delete template
        function deleteTemplate(templateId) {
            if (confirm('Are you sure you want to delete this template?')) {
                templates = templates.filter(t => t.id !== templateId);
                showAlert('Template deleted successfully!', 'danger');
                loadTemplates();
            }
        }

        // Function to show alerts
        function showAlert(message, type) {
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
            alertDiv.style.top = '20px';
            alertDiv.style.right = '20px';
            alertDiv.style.zIndex = '9999';
            alertDiv.innerHTML = `
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            `;
            
            document.body.appendChild(alertDiv);
            
            // Auto dismiss after 3 seconds
            setTimeout(() => {
                if (alertDiv.parentNode) {
                    alertDiv.remove();
                }
            }, 3000);
        }

        // Reset modal when closed
        document.getElementById('templateModal').addEventListener('hidden.bs.modal', function () {
            document.getElementById('templateForm').reset();
            const saveBtn = document.querySelector('#templateModal .btn-primary[onclick^="updateTemplate"], #templateModal .btn-primary[onclick="saveTemplate()"]');
            if (saveBtn) {
                saveBtn.setAttribute('onclick', 'saveTemplate()');
                saveBtn.innerHTML = '<i class="fas fa-save me-1"></i>Save Template';
            }
        });

        // PHP Backend Integration Example (commented out)
        /*
        function saveTemplateToDatabase(template) {
            fetch('save_template.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(template)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showAlert('Template saved to database!', 'success');
                } else {
                    showAlert('Error saving template: ' + data.message, 'danger');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showAlert('Error saving template', 'danger');
            });
        }
        */
    </script>
</body>
</html>
