// Template system variables
let soapTemplates = [];
let filteredTemplates = [];
let currentTargetTextarea = null;

// Initialize on DOMContentLoaded
document.addEventListener('DOMContentLoaded', function() {
    initializeTemplateSystem();
});

// Helper to derive base webroot up to "/interface/"
function getWebroot() {
    const { origin, pathname } = window.location;
    const idx = pathname.indexOf('/interface/');
    if (idx !== -1) {
        const basePath = pathname.substring(0, idx);
        return origin + basePath;
    }
    // Fallback: use origin only
    return origin;
}

function initializeTemplateSystem() {
    console.log('[TemplateSystem] initializeTemplateSystem called');
    loadTemplatesFromAPI();

    // Double-click handler on SOAP textareas
    document.querySelectorAll('.soap-textarea').forEach(textarea => {
        textarea.addEventListener('dblclick', function(e) {
            e.preventDefault();
            currentTargetTextarea = this;
            showTemplatePopup();
        });
    });

    // Search input
    const searchInput = document.getElementById('templateSearchInput');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            filterTemplates(this.value);
        });
    }

    // Overlay click to close
    const overlay = document.getElementById('templatePopupOverlay');
    if (overlay) {
        overlay.addEventListener('click', closeTemplatePopup);
    }

    // Close icon/button click to close
    const closeBtn = document.getElementById('templateCloseBtn');
    if (closeBtn) {
        closeBtn.addEventListener('click', closeTemplatePopup);
    }

    // ESC key closes popup and preview
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const previewModal = document.getElementById('templatePreviewModal');
            const popup = document.getElementById('templatePopup');
            
            // Close preview modal first if open
            if (previewModal && previewModal.classList.contains('show')) {
                closePreviewModal();
            } 
            // Then close main popup if open
            else if (popup && popup.classList.contains('show')) {
                closeTemplatePopup();
            }
        }
    });
}

function loadTemplatesFromAPI() {
    const webroot = getWebroot();
    // Adjust this path if your API is located elsewhere
    const url = webroot + '/interface/Templates/template_api.php?action=list';
    console.log('[TemplateSystem] loadTemplatesFromAPI called. Fetching:', url);

    fetch(url, {
        method: 'GET',
        credentials: 'same-origin'
    })
    .then(response => {
        console.log('[TemplateSystem] fetch response status:', response.status, 'url:', response.url);
        if (!response.ok) {
            throw new Error('Network response was not ok: ' + response.status);
        }
        return response.json();
    })
    .then(result => {
        console.log('[TemplateSystem] API response JSON:', result);
        // Expecting { success: true, data: [...] }
        if (result && result.success && Array.isArray(result.data)) {
            soapTemplates = result.data;
        } else {
            console.warn('[TemplateSystem] Unexpected format or success=false:', result);
            soapTemplates = [];
        }
        // Initially, filteredTemplates is full list
        filteredTemplates = soapTemplates;
    })
    .catch(error => {
        console.error('[TemplateSystem] Error loading templates:', error);
        soapTemplates = [];
        filteredTemplates = soapTemplates;
    });
}

function showTemplatePopup() {
    const popup = document.getElementById('templatePopup');
    const overlay = document.getElementById('templatePopupOverlay');
    const searchInput = document.getElementById('templateSearchInput');

    if (searchInput) searchInput.value = '';
    filteredTemplates = soapTemplates.slice(); // reset filter
    displayTemplates();

    if (overlay) overlay.classList.add('show');
    if (popup) popup.classList.add('show');

    setTimeout(() => {
        if (searchInput) searchInput.focus();
    }, 100);
}

function closeTemplatePopup() {
    const popup = document.getElementById('templatePopup');
    const overlay = document.getElementById('templatePopupOverlay');
    if (popup) popup.classList.remove('show');
    if (overlay) overlay.classList.remove('show');
    currentTargetTextarea = null;
}

function displayTemplates() {
    const container = document.getElementById('templateListContainer');
    if (!container) return;

    if (!filteredTemplates || filteredTemplates.length === 0) {
        container.innerHTML = `
            <div class="no-templates">
                <div style="font-size: 24px; margin-bottom: 10px;">🔍</div>
                <p>No templates found matching your search.</p>
            </div>
        `;
        return;
    }

    let html = '';
    filteredTemplates.forEach(template => {
        // Show template name with preview and insert buttons
        html += `
            <div class="template-item" data-id="${template.id}">
                <div class="template-content">
                    <div class="template-name">${escapeHtml(template.name)}</div>
                    <div class="template-meta">
                        <small class="text-muted">Created by ${escapeHtml(template.creator_name || 'Unknown')}</small>
                    </div>
                </div>
                <div class="template-actions">
                    <button class="template-btn preview-btn" 
                            onclick="previewTemplate(${template.id})" 
                            title="Preview Template">
                        <i class="fas fa-eye"></i>
                    </button>
                    <button class="template-btn insert-btn" 
                            onclick="selectTemplate(${template.id})" 
                            title="Insert Template">
                        <i class="fas fa-plus"></i>
                    </button>
                </div>
            </div>
        `;
    });
    container.innerHTML = html;
}

function filterTemplates(searchTerm) {
    const term = searchTerm.toLowerCase().trim();
    if (!term) {
        filteredTemplates = soapTemplates.slice();
    } else {
        filteredTemplates = soapTemplates.filter(template => {
            const name = (template.name || '').toLowerCase();
            const content = (template.original_content || template.content || '').toLowerCase();
            return name.includes(term) || content.includes(term);
        });
    }
    displayTemplates();
}

function previewTemplate(templateId) {
    const idNum = isNaN(templateId) ? templateId : Number(templateId);
    const template = soapTemplates.find(t => t.id === idNum || String(t.id) === String(templateId));
    
    if (!template) {
        console.warn('[TemplateSystem] previewTemplate: not found id', templateId);
        showNotification('Template not found', 'error');
        return;
    }

    // Create or get preview modal
    let previewModal = document.getElementById('templatePreviewModal');
    if (!previewModal) {
        createPreviewModal();
        previewModal = document.getElementById('templatePreviewModal');
    }

    // Populate modal content
    const modalTitle = previewModal.querySelector('.preview-modal-title');
    const modalContent = previewModal.querySelector('.preview-content');
    const modalMeta = previewModal.querySelector('.preview-meta');
    const insertBtn = previewModal.querySelector('.preview-insert-btn');

    if (modalTitle) modalTitle.textContent = template.name;
    
    if (modalMeta) {
        const createdDate = template.created_date ? new Date(template.created_date).toLocaleDateString() : 'Unknown';
        modalMeta.innerHTML = `
            <div><strong>Created by:</strong> ${escapeHtml(template.creator_name || 'Unknown')}</div>
            <div><strong>Created:</strong> ${createdDate}</div>
        `;
    }

    if (modalContent) {
        // Show ORIGINAL content (with variables) for preview - NOT processed content
        const content = template.original_content || template.content || '';
        modalContent.textContent = content;
    }

    if (insertBtn) {
        insertBtn.onclick = () => {
            selectTemplate(templateId);
            closePreviewModal();
        };
    }

    // Show modal
    previewModal.classList.add('show');
}

function createPreviewModal() {
    const modalHTML = `
        <div id="templatePreviewModal" class="preview-modal">
            <div class="preview-modal-content">
                <div class="preview-modal-header">
                    <h3 class="preview-modal-title">Template Preview</h3>
                    <button class="preview-close-btn" onclick="closePreviewModal()">&times;</button>
                </div>
                <div class="preview-modal-body">
                    <div class="preview-meta"></div>
                    <div class="preview-content-wrapper">
                        <h4>Template Content :</h4>
                        <div class="preview-content"></div>
                    </div>
                </div>
                <div class="preview-modal-footer">
                    <button class="preview-btn-secondary" onclick="closePreviewModal()">Close</button>
                    <button class="preview-btn-primary preview-insert-btn">Insert Template</button>
                </div>
            </div>
        </div>
    `;
    
    document.body.insertAdjacentHTML('beforeend', modalHTML);

    // Add styles for the preview modal
    if (!document.getElementById('previewModalStyles')) {
        const styles = `
            <style id="previewModalStyles">
                .preview-modal {
                    position: fixed;
                    top: 0;
                    left: 0;
                    width: 100%;
                    height: 100%;
                    background: rgba(0, 0, 0, 0.7);
                    z-index: 10000;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    opacity: 0;
                    visibility: hidden;
                    transition: all 0.3s ease;
                }
                
                .preview-modal.show {
                    opacity: 1;
                    visibility: visible;
                }
                
                .preview-modal-content {
                    background: white;
                    border-radius: 8px;
                    width: 90%;
                    max-width: 700px;
                    max-height: 80vh;
                    display: flex;
                    flex-direction: column;
                    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
                    transform: scale(0.9);
                    transition: transform 0.3s ease;
                }
                
                .preview-modal.show .preview-modal-content {
                    transform: scale(1);
                }
                
                .preview-modal-header {
                    padding: 20px;
                    border-bottom: 1px solid #eee;
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    background: #f8f9fa;
                    border-radius: 8px 8px 0 0;
                }
                
                .preview-modal-title {
                    margin: 0;
                    color: #333;
                    font-size: 1.5em;
                }
                
                .preview-close-btn {
                    background: none;
                    border: none;
                    font-size: 24px;
                    cursor: pointer;
                    color: #666;
                    padding: 0;
                    width: 30px;
                    height: 30px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    border-radius: 50%;
                    transition: all 0.2s ease;
                }
                
                .preview-close-btn:hover {
                    background: #f0f0f0;
                    color: #333;
                }
                
                .preview-modal-body {
                    padding: 20px;
                    flex: 1;
                    overflow-y: auto;
                }
                
                .preview-meta {
                    margin-bottom: 20px;
                    padding: 15px;
                    background: #f8f9fa;
                    border-radius: 6px;
                    font-size: 0.9em;
                }
                
                .preview-meta div {
                    margin-bottom: 5px;
                }
                
                .preview-content-wrapper h4 {
                    margin-bottom: 10px;
                    color: #333;
                }
                
                .preview-content {
                    background: #f8f9fa;
                    border: 1px solid #ddd;
                    border-radius: 6px;
                    padding: 15px;
                    white-space: pre-wrap;
                    font-family: 'Courier New', monospace;
                    font-size: 0.9em;
                    line-height: 1.5;
                    max-height: 300px;
                    overflow-y: auto;
                    color: #333;
                }
                
                .preview-modal-footer {
                    padding: 20px;
                    border-top: 1px solid #eee;
                    display: flex;
                    justify-content: flex-end;
                    gap: 10px;
                    background: #f8f9fa;
                    border-radius: 0 0 8px 8px;
                }
                
                .preview-btn-secondary, .preview-btn-primary {
                    padding: 10px 20px;
                    border: none;
                    border-radius: 5px;
                    cursor: pointer;
                    font-size: 14px;
                    transition: all 0.2s ease;
                }
                
                .preview-btn-secondary {
                    background: #6c757d;
                    color: white;
                }
                
                .preview-btn-secondary:hover {
                    background: #5a6268;
                }
                
                .preview-btn-primary {
                    background: #007bff;
                    color: white;
                }
                
                .preview-btn-primary:hover {
                    background: #0056b3;
                }
                
                .template-item {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    padding: 12px;
                    border: 1px solid #e0e0e0;
                    border-radius: 6px;
                    margin-bottom: 8px;
                    background: white;
                    transition: all 0.2s ease;
                }
                
                .template-item:hover {
                    border-color: #007bff;
                    box-shadow: 0 2px 8px rgba(0, 123, 255, 0.1);
                }
                
                .template-content {
                    flex: 1;
                    margin-right: 10px;
                }
                
                .template-name {
                    font-weight: 600;
                    color: #333;
                    margin-bottom: 4px;
                }
                
                .template-meta {
                    font-size: 0.85em;
                }
                
                .template-actions {
                    display: flex;
                    gap: 8px;
                }
                
                .template-btn {
                    background: none;
                    border: 1px solid #ddd;
                    border-radius: 4px;
                    padding: 8px 10px;
                    cursor: pointer;
                    transition: all 0.2s ease;
                    font-size: 14px;
                }
                
                .preview-btn {
                    color: #17a2b8;
                    border-color: #17a2b8;
                }
                
                .preview-btn:hover {
                    background: #17a2b8;
                    color: white;
                }
                
                .insert-btn {
                    color: #28a745;
                    border-color: #28a745;
                }
                
                .insert-btn:hover {
                    background: #28a745;
                    color: white;
                }
                
                .no-templates {
                    text-align: center;
                    padding: 40px 20px;
                    color: #666;
                }
            </style>
        `;
        document.head.insertAdjacentHTML('beforeend', styles);
    }

    // Add click outside to close
    const modal = document.getElementById('templatePreviewModal');
    modal.addEventListener('click', function(e) {
        if (e.target === modal) {
            closePreviewModal();
        }
    });
}

function closePreviewModal() {
    const previewModal = document.getElementById('templatePreviewModal');
    if (previewModal) {
        previewModal.classList.remove('show');
    }
}

function selectTemplate(templateId) {
    const idNum = isNaN(templateId) ? templateId : Number(templateId);
    const template = soapTemplates.find(t => t.id === idNum || String(t.id) === String(templateId));
    if (!template) {
        console.warn('[TemplateSystem] selectTemplate: not found id', templateId);
        return;
    }
    if (currentTargetTextarea) {
        // Use processed_content (with patient data) for insertion
        let content = template.processed_content || template.content || '';
        content = processTemplateContent(content);
        
        const textarea = currentTargetTextarea;
        const start = textarea.selectionStart || 0;
        const end = textarea.selectionEnd || start;
        const before = textarea.value.substring(0, start);
        const after = textarea.value.substring(end);
        textarea.value = before + content + after;
        const newPos = start + content.length;
        textarea.focus();
        textarea.setSelectionRange(newPos, newPos);
        
        // If parent context tracks edits
        if (typeof top !== 'undefined' && top.isSoapEdit !== undefined) {
            top.isSoapEdit = true;
        }
        
        closeTemplatePopup();
        showNotification(`Template "${template.name}" inserted successfully!`, 'success');
    }
}

function processTemplateContent(content) {
    // Additional client-side processing if needed.
    // Main processing (e.g., replacing variables) should be done server-side into processed_content.
    return content;
}

function showNotification(message, type = 'success') {
    const notification = document.createElement('div');
    notification.className = 'template-notification ' + type;
    notification.innerHTML = `
        <span>${escapeHtml(message)}</span>
        <button class="close-btn" onclick="this.parentElement.remove()">×</button>
    `;
    
    // Add notification styles if not already present
    if (!document.getElementById('notificationStyles')) {
        const styles = `
            <style id="notificationStyles">
                .template-notification {
                    position: fixed;
                    top: 20px;
                    right: 20px;
                    background: #28a745;
                    color: white;
                    padding: 12px 20px;
                    border-radius: 6px;
                    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
                    z-index: 10001;
                    display: flex;
                    align-items: center;
                    gap: 10px;
                    transform: translateX(100%);
                    transition: transform 0.3s ease;
                }
                
                .template-notification.show {
                    transform: translateX(0);
                }
                
                .template-notification.error {
                    background: #dc3545;
                }
                
                .template-notification .close-btn {
                    background: none;
                    border: none;
                    color: white;
                    font-size: 18px;
                    cursor: pointer;
                    padding: 0;
                    margin-left: 10px;
                }
            </style>
        `;
        document.head.insertAdjacentHTML('beforeend', styles);
    }
    
    document.body.appendChild(notification);
    
    // trigger CSS animations
    setTimeout(() => {
        notification.classList.add('show');
    }, 10);
    
    setTimeout(() => {
        if (notification.parentNode) {
            notification.classList.remove('show');
            setTimeout(() => {
                if (notification.parentNode) {
                    notification.remove();
                }
            }, 300);
        }
    }, 4000);
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}