
        let templates = [];
        let currentEditingId = null;
        let patientData = null;
        const apiUrl = 'template_api.php';
        const patientApiUrl = 'patient_data_api.php'; // New endpoint for patient data
        
        document.addEventListener('DOMContentLoaded', function() {
            loadTemplates();
            document.getElementById('searchTemplates').addEventListener('input', filterTemplates);
        });

        // Function to get current PID
        function getCurrentPid() {
            return document.querySelector('meta[name="current-pid"]')?.content || '';
        }

        // Function to load patient data via AJAX
        async function loadPatientData(pid = null) {
            const targetPid = pid || getCurrentPid();
            
            if (!targetPid) {
                patientData = null;
                updatePatientInfo('No patient selected');
                return;
            }

            showVariableLoading(true);
            updatePatientInfo('Loading patient information...');

            try {
                const response = await fetch(`${patientApiUrl}?action=get_patient&pid=${targetPid}`, {
                    headers: {
                        'X-CSRF-Token': getCsrfToken()
                    }
                });
                
                const result = await response.json();
                
                if (result.success && result.data) {
                    patientData = result.data;
                    updatePatientInfo(`Patient: ${patientData.fullname || 'Unknown'} (DOB: ${patientData.dob || 'Unknown'})`);
                    updateVariableButtons();
                } else {
                    patientData = null;
                    updatePatientInfo(result.message || 'Failed to load patient data');
                }
            } catch (error) {
                console.error('Error loading patient data:', error);
                patientData = null;
                updatePatientInfo('Error loading patient data');
            } finally {
                showVariableLoading(false);
            }
        }

        // Function to refresh patient data
        async function refreshPatientData() {
            await loadPatientData();
        }

        // Function to show/hide variable loading indicator
        function showVariableLoading(show) {
            const loadingElement = document.getElementById('variableLoading');
            if (loadingElement) {
                loadingElement.style.display = show ? 'block' : 'none';
            }
        }

        // Function to update patient info alert
        function updatePatientInfo(message) {
            const alertElement = document.getElementById('patientInfoAlert');
            const textElement = document.getElementById('patientInfoText');
            
            if (alertElement && textElement) {
                textElement.textContent = message;
                alertElement.style.display = 'block';
                
                // Hide after 5 seconds if it's a loading message
                if (message.includes('Loading')) {
                    setTimeout(() => {
                        if (textElement.textContent === message) {
                            alertElement.style.display = 'none';
                        }
                    }, 5000);
                }
            }
        }

        // Function to update variable button states
        function updateVariableButtons() {
            const variableButtons = document.querySelectorAll('.variable-btn');
            variableButtons.forEach(button => {
                const variable = button.getAttribute('data-variable');
                if (patientData && patientData[variable]) {
                    button.classList.remove('btn-outline-primary', 'btn-outline-success', 'btn-outline-info');
                    button.classList.add('btn-success');
                    button.title = `Click to insert: ${patientData[variable]}`;
                } else {
                    // Reset to original colors based on category
                    button.classList.remove('btn-success');
                    if (variable === 'email') {
                        button.classList.add('btn-outline-success');
                    } else if (variable === 'today' || variable === 'time') {
                        button.classList.add('btn-outline-info');
                    } else {
                        button.classList.add('btn-outline-primary');
                    }
                    button.title = `Click to insert placeholder: {{${variable}}}`;
                }
            });
        }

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

        // Modified function to insert variable into content textarea
        function insertVariable(key) {
            const contentTextarea = document.getElementById('templateContent');
            if (!contentTextarea) return;

            let valueToInsert = '';
            
            // Check if we have patient data and the key exists
            if (patientData && typeof patientData === 'object' && key in patientData && patientData[key]) {
                valueToInsert = patientData[key];
            } else {
                // Insert placeholder that can be processed later
                valueToInsert = `{{${key}}}`;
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
            
            // Hide patient info alert
            const patientAlert = document.getElementById('patientInfoAlert');
            if (patientAlert) {
                patientAlert.style.display = 'none';
            }
        });

        // Load patient data when modal is shown
        document.getElementById('templateModal').addEventListener('shown.bs.modal', function () {
            loadPatientData();
        });
   