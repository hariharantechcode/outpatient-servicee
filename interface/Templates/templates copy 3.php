<?php

$globals_path = __DIR__ . "/../globals.php";
require_once("../../interface/globals.php");
require_once("$srcdir/lists.inc.php");
require_once("$srcdir/user.inc.php");

use OpenEMR\Core\Header;
use OpenEMR\Common\Csrf\CsrfUtils;


// For debugging: uncomment if needed
// print_r($_SESSION['authUserID']);
     print_r($pid );
$patientData = null;
if ($pid > 0) {
    // Fetch patient row with provider information
    $row = sqlQuery(
        "SELECT p.*, IF(ISNULL(p.providerID), NULL, CONCAT(u.lname,',',u.fname)) AS pcp 
         FROM patient_data p 
         LEFT OUTER JOIN users u ON u.id = p.providerID 
         WHERE pid = ?",
        array($pid)
       
    );
     print_r($row );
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
        
        // Format date of birth
        $dob = !empty($row['DOB']) ? date('Y-m-d', strtotime($row['DOB'])) : '';
        $dobFormatted = !empty($row['DOB']) ? date('F d, Y', strtotime($row['DOB'])) : '';
        
        // Calculate age
        $age = '';
        if (!empty($row['DOB'])) {
            $birthDate = new DateTime($row['DOB']);
            $today = new DateTime('today');
            $age = $birthDate->diff($today)->y;
        }
        
        $patientData = [
            // Basic patient information
            'firstname' => $row['fname'] ?? '',
            'lastname'  => $row['lname'] ?? '',
            'fullname'  => trim(($row['fname'] ?? '') . ' ' . ($row['lname'] ?? '')),
            'middlename' => $row['mname'] ?? '',
            'title'     => $row['title'] ?? '',
            
            // Demographics
            'dob'       => $dob,
            'dob_formatted' => $dobFormatted,
            'age'       => $age,
            'sex'       => $row['sex'] ?? '',
            'race'      => $row['race'] ?? '',
            'ethnicity' => $row['ethnicity'] ?? '',
            'language'  => $row['language'] ?? '',
            
            // Contact information
            'phone'     => $row['phone_home'] ?? '',
            'phone_cell' => $row['phone_cell'] ?? '',
            'phone_work' => $row['phone_biz'] ?? '',
            'email'     => $row['email'] ?? '',
            'address'   => $address,
            'street'    => $row['street'] ?? '',
            'city'      => $row['city'] ?? '',
            'state'     => $row['state'] ?? '',
            'postal_code' => $row['postal_code'] ?? '',
            'country'   => $row['country_code'] ?? '',
            
            // Insurance and identifiers
            'ss'        => $row['ss'] ?? '',
            'pubpid'    => $row['pubpid'] ?? '',
            'pid'       => $row['pid'] ?? '',
            
            // Provider information
            'pcp'       => $row['pcp'] ?? '',
            'provider_id' => $row['providerID'] ?? '',
            
            // Emergency contact
            'emergency_contact' => $row['contact_relationship'] ?? '',
            'emergency_phone' => $row['phone_contact'] ?? '',
            
            // Occupation and status
            'occupation' => $row['occupation'] ?? '',
            'status'    => $row['status'] ?? '',
            
            // Date/Time stamps
            'today'     => date('Y-m-d'),
            'today_formatted' => date('F d, Y'),
            'time'      => date('H:i'),
            'datetime'  => date('Y-m-d H:i:s'),
            'month'     => date('F'),
            'year'      => date('Y')
        ];
    }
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
            min-width: 120px;
        }
        .content-area {
            min-height: 200px;
        }
        .template-content {
            white-space: pre-wrap;
        }
        .modal-lg {
            max-width: 1000px;
        }
        .variable-section {
            max-height: 400px;
            overflow-y: auto;
        }
        .patient-preview {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 10px;
            margin-bottom: 15px;
            font-size: 12px;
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
                <?php if ($patientData): ?>
                <div class="alert alert-info">
                    <i class="fas fa-user me-2"></i>
                    <strong>Current Patient:</strong> <?php echo htmlspecialchars($patientData['fullname']); ?> 
                    (DOB: <?php echo htmlspecialchars($patientData['dob_formatted']); ?>)
                </div>
                <?php endif; ?>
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
                            <div class="col-md-7">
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
                                        Click variables on the right to insert actual patient data.
                                    </div>
                                </div>
                            </div>

                            <!-- Right Side - Variables -->
                            <div class="col-md-5">
                                <div class="card h-100">
                                    <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                        <h6 class="card-title mb-0">
                                            <i class="fas fa-code me-1"></i>Patient Variables
                                        </h6>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="previewTemplate()">
                                            <i class="fas fa-eye"></i> Preview
                                        </button>
                                    </div>
                                    <div class="card-body variable-section">
                                        <?php if ($patientData): ?>
                                        <div class="patient-preview">
                                            <strong>Current Patient Data Available</strong><br>
                                            <i class="fas fa-check text-success"></i> <?php echo htmlspecialchars($patientData['fullname']); ?>
                                        </div>
                                        <?php else: ?>
                                        <div class="alert alert-warning small">
                                            <i class="fas fa-exclamation-triangle"></i>
                                            No patient selected. Variables will insert placeholders.
                                        </div>
                                        <?php endif; ?>
                                        
                                        <div class="mb-3">
                                            <h6 class="text-primary mb-2">Basic Information</h6>
                                            <button type="button" class="btn btn-outline-primary variable-btn" onclick="insertVariable('fullname')">
                                                Full Name
                                            </button>
                                            <button type="button" class="btn btn-outline-primary variable-btn" onclick="insertVariable('firstname')">
                                                First Name
                                            </button>
                                            <button type="button" class="btn btn-outline-primary variable-btn" onclick="insertVariable('lastname')">
                                                Last Name
                                            </button>
                                            <button type="button" class="btn btn-outline-primary variable-btn" onclick="insertVariable('middlename')">
                                                Middle Name
                                            </button>
                                            <button type="button" class="btn btn-outline-primary variable-btn" onclick="insertVariable('title')">
                                                Title
                                            </button>
                                        </div>

                                        <div class="mb-3">
                                            <h6 class="text-info mb-2">Demographics</h6>
                                            <button type="button" class="btn btn-outline-info variable-btn" onclick="insertVariable('dob')">
                                                Date of Birth
                                            </button>
                                            <button type="button" class="btn btn-outline-info variable-btn" onclick="insertVariable('dob_formatted')">
                                                DOB (Formatted)
                                            </button>
                                            <button type="button" class="btn btn-outline-info variable-btn" onclick="insertVariable('age')">
                                                Age
                                            </button>
                                            <button type="button" class="btn btn-outline-info variable-btn" onclick="insertVariable('sex')">
                                                Gender
                                            </button>
                                            <button type="button" class="btn btn-outline-info variable-btn" onclick="insertVariable('race')">
                                                Race
                                            </button>
                                            <button type="button" class="btn btn-outline-info variable-btn" onclick="insertVariable('ethnicity')">
                                                Ethnicity
                                            </button>
                                        </div>

                                        <div class="mb-3">
                                            <h6 class="text-success mb-2">Contact Information</h6>
                                            <button type="button" class="btn btn-outline-success variable-btn" onclick="insertVariable('phone')">
                                                Home Phone
                                            </button>
                                            <button type="button" class="btn btn-outline-success variable-btn" onclick="insertVariable('phone_cell')">
                                                Cell Phone
                                            </button>
                                            <button type="button" class="btn btn-outline-success variable-btn" onclick="insertVariable('phone_work')">
                                                Work Phone
                                            </button>
                                            <button type="button" class="btn btn-outline-success variable-btn" onclick="insertVariable('email')">
                                                Email
                                            </button>
                                            <button type="button" class="btn btn-outline-success variable-btn" onclick="insertVariable('address')">
                                                Full Address
                                            </button>
                                            <button type="button" class="btn btn-outline-success variable-btn" onclick="insertVariable('street')">
                                                Street
                                            </button>
                                            <button type="button" class="btn btn-outline-success variable-btn" onclick="insertVariable('city')">
                                                City
                                            </button>
                                            <button type="button" class="btn btn-outline-success variable-btn" onclick="insertVariable('state')">
                                                State
                                            </button>
                                            <button type="button" class="btn btn-outline-success variable-btn" onclick="insertVariable('postal_code')">
                                                Postal Code
                                            </button>
                                        </div>

                                        <div class="mb-3">
                                            <h6 class="text-warning mb-2">Medical Information</h6>
                                            <button type="button" class="btn btn-outline-warning variable-btn" onclick="insertVariable('pcp')">
                                                Primary Care Provider
                                            </button>
                                            <button type="button" class="btn btn-outline-warning variable-btn" onclick="insertVariable('pid')">
                                                Patient ID
                                            </button>
                                            <button type="button" class="btn btn-outline-warning variable-btn" onclick="insertVariable('pubpid')">
                                                Public Patient ID
                                            </button>
                                        </div>

                                        <div class="mb-3">
                                            <h6 class="text-secondary mb-2">Date/Time</h6>
                                            <button type="button" class="btn btn-outline-secondary variable-btn" onclick="insertVariable('today')">
                                                Today (YYYY-MM-DD)
                                            </button>
                                            <button type="button" class="btn btn-outline-secondary variable-btn" onclick="insertVariable('today_formatted')">
                                                Today (Formatted)
                                            </button>
                                            <button type="button" class="btn btn-outline-secondary variable-btn" onclick="insertVariable('time')">
                                                Current Time
                                            </button>
                                            <button type="button" class="btn btn-outline-secondary variable-btn" onclick="insertVariable('datetime')">
                                                Date & Time
                                            </button>
                                            <button type="button" class="btn btn-outline-secondary variable-btn" onclick="insertVariable('month')">
                                                Current Month
                                            </button>
                                            <button type="button" class="btn btn-outline-secondary variable-btn" onclick="insertVariable('year')">
                                                Current Year
                                            </button>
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

    <!-- Preview Modal -->
    <div class="modal fade" id="previewModal" tabindex="-1" aria-labelledby="previewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title" id="previewModalLabel">
                        <i class="fas fa-eye me-2"></i>Template Preview
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="previewContent" class="border p-3" style="white-space: pre-wrap; min-height: 200px; background-color: #f8f9fa;">
                        <!-- Preview content will be inserted here -->
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-1"></i>Close
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>

    <!-- Embed patientData for JavaScript -->
    <script>
        // patientData contains all the patient information from the database
        var patientData = <?php echo $jsPatientData; ?>;
        console.log("Patient Data Available:", patientData);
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
                // Show preview of content (first 100 characters)
                const contentPreview = template.content.substring(0, 100) + (template.content.length > 100 ? '...' : '');
                
                templateHTML += `
                    <div class="col-md-6 col-lg-4 mb-3">
                        <div class="card template-card h-100">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h6 class="card-title mb-0 text-primary">
                                    <i class="fas fa-file-alt me-2"></i>${template.name}
                                </h6>
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <i class="fas fa-ellipsis-v"></i>
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><a class="dropdown-item" href="#" onclick="viewTemplate(${template.id})">
                                            <i class="fas fa-eye me-2"></i>View
                                        </a></li>
                                        <li><a class="dropdown-item" href="#" onclick="editTemplate(${template.id})">
                                            <i class="fas fa-edit me-2"></i>Edit
                                        </a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item text-danger" href="#" onclick="deleteTemplate(${template.id})">
                                            <i class="fas fa-trash me-2"></i>Delete
                                        </a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="card-body">
                                <p class="card-text text-muted small">${contentPreview}</p>
                                <small class="text-muted">Created: ${template.createdDate}</small>
                            </div>
                        </div>
                    </div>
                `;
            });

            templateList.innerHTML = templateHTML;
        }

        /**
         * Insert a variable's actual value into the content textarea
         * @param {string} key - The key in patientData
         */
        function insertVariable(key) {
            const contentTextarea = document.getElementById('templateContent');
            if (!contentTextarea) return;

            let valueToInsert = '';
            
            // Check if we have patient data and the key exists
            if (patientData && typeof patientData === 'object' && key in patientData) {
                valueToInsert = patientData[key] || '';
            } else {
                // If no patient data available, insert placeholder
                valueToInsert = `{{${key}}}`;
            }

            // Insert at cursor position
            const cursorPos = contentTextarea.selectionStart;
            const textBefore = contentTextarea.value.substring(0, cursorPos);
            const textAfter = contentTextarea.value.substring(cursorPos);
            
            contentTextarea.value = textBefore + valueToInsert + textAfter;
            contentTextarea.focus();
            
            // Move cursor after inserted text
            const newCursorPos = cursorPos + valueToInsert.length;
            contentTextarea.setSelectionRange(newCursorPos, newCursorPos);
        }

        // Function to preview template with current content
        function previewTemplate() {
            const content = document.getElementById('templateContent').value;
            if (!content.trim()) {
                alert('Please enter some content first.');
                return;
            }

            // Show preview modal
            const previewModal = new bootstrap.Modal(document.getElementById('previewModal'));
            document.getElementById('previewContent').textContent = content;
            previewModal.show();
        }

        // Function to view existing template
        function viewTemplate(templateId) {
            const template = templates.find(t => t.id === templateId);
            if (template) {
                document.getElementById('previewContent').textContent = template.content;
                document.getElementById('previewModalLabel').innerHTML = `<i class="fas fa-eye me-2"></i>Viewing: ${template.name}`;
                const previewModal = new bootstrap.Modal(document.getElementById('previewModal'));
                previewModal.show();
            }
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
        }

        // Function to edit template
        function editTemplate(templateId) {
            const template = templates.find(t => t.id === templateId);
            if (template) {
                document.getElementById('templateName').value = template.name;
                document.getElementById('templateContent').value = template.content;
                
                // Update modal title
                document.getElementById('templateModalLabel').innerHTML = '<i class="fas fa-edit me-2"></i>Edit Template';
                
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
                
                // Reload templates
                loadTemplates();
            }
        }

        // Function to delete template
        function deleteTemplate(templateId) {
            const template = templates.find(t => t.id === templateId);
            if (template && confirm(`Are you sure you want to delete "${template.name}"?`)) {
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
            document.getElementById('templateModalLabel').innerHTML = '<i class="fas fa-file-plus me-2"></i>Create New Template';
            const saveBtn = document.querySelector('#templateModal .btn-primary');
            if (saveBtn) {
                saveBtn.setAttribute('onclick', 'saveTemplate()');
                saveBtn.innerHTML = '<i class="fas fa-save me-1"></i>Save Template';
            }
        });
    </script>
</body>
</html>