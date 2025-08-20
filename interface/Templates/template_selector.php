<?php

ini_set('display_errors', 1);
error_reporting(E_ALL);

$globals_path = __DIR__ . "/../globals.php";
require_once("../../interface/globals.php");
require_once("$srcdir/lists.inc.php");
require_once("$srcdir/user.inc.php");

use OpenEMR\Core\Header;
use OpenEMR\Common\Csrf\CsrfUtils;

?>




<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Template Selector - OpenEMR</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        .template-input-container {
            position: relative;
            margin: 20px 0;
        }
        
        .template-input {
            min-height: 150px;
            resize: vertical;
            cursor: text;
            transition: all 0.3s ease;
        }
        
        .template-input:focus {
            border-color: #0d6efd;
            box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
        }
        
        .template-popup {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1050;
            backdrop-filter: blur(3px);
        }
        
        .template-popup-content {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            width: 90%;
            max-width: 800px;
            max-height: 80vh;
            overflow: hidden;
            animation: popupSlideIn 0.3s ease-out;
        }
        
        @keyframes popupSlideIn {
            from {
                opacity: 0;
                transform: translate(-50%, -60%);
            }
            to {
                opacity: 1;
                transform: translate(-50%, -50%);
            }
        }
        
        .popup-header {
            background: linear-gradient(135deg, #0d6efd, #0a58ca);
            color: white;
            padding: 20px;
            border-radius: 12px 12px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .popup-close {
            background: none;
            border: none;
            color: white;
            font-size: 24px;
            cursor: pointer;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.2s;
        }
        
        .popup-close:hover {
            background: rgba(255, 255, 255, 0.2);
        }
        
        .popup-body {
            max-height: 60vh;
            overflow-y: auto;
            padding: 0;
        }
        
        .template-item {
            padding: 16px 20px;
            border-bottom: 1px solid #f0f0f0;
            cursor: pointer;
            transition: all 0.2s ease;
            margin: 0 10px;
            border-radius: 8px;
            margin-bottom: 8px;
        }
        
        .template-item:last-child {
            border-bottom: none;
        }
        
        .template-item:hover {
            background-color: #f8f9fa;
            transform: translateX(5px);
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .template-item.selected {
            background-color: #e3f2fd;
            border-left: 4px solid #2196f3;
            transform: translateX(5px);
            box-shadow: 0 4px 12px rgba(33, 150, 243, 0.2);
        }
        
        .template-name {
            font-weight: 600;
            color: #333;
            margin-bottom: 4px;
        }
        
        .template-preview {
            font-size: 0.875rem;
            color: #666;
            line-height: 1.4;
        }
        
        .template-meta {
            font-size: 0.75rem;
            color: #999;
            margin-top: 4px;
        }
        
        .loading-spinner {
            text-align: center;
            padding: 20px;
        }
        
        .no-templates {
            text-align: center;
            padding: 40px 20px;
            color: #666;
        }
        
        .no-templates i {
            font-size: 48px;
            margin-bottom: 16px;
            display: block;
        }
        
        .template-list-container {
            padding: 10px;
            max-height: 400px;
            overflow-y: auto;
        }
        
        .template-list-container::-webkit-scrollbar {
            width: 8px;
        }
        
        .template-list-container::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }
        
        .template-list-container::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 4px;
        }
        
        .template-list-container::-webkit-scrollbar-thumb:hover {
            background: #a8a8a8;
        }
        
        .helper-text {
            font-size: 0.875rem;
            color: #666;
            margin-bottom: 8px;
        }
        
        .search-box {
            border: none;
            border-bottom: 2px solid #e9ecef;
            padding: 15px 20px;
            outline: none;
            width: 100%;
            background: #f8f9fa;
            font-size: 16px;
            transition: all 0.3s ease;
        }
        
        .search-box:focus {
            border-bottom-color: #0d6efd;
            background: white;
            box-shadow: 0 2px 10px rgba(13, 110, 253, 0.1);
        }
        
        .search-box::placeholder {
            color: #adb5bd;
        }
        
        .template-actions {
            margin-top: 20px;
        }
        
        .fade-in {
            animation: fadeIn 0.3s ease-in;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
    </style>
</head>
<body class="bg-light">
    <div class="container py-4">
        <!-- Header -->
        <div class="row mb-4">
            <div class="col-12">
                <h2 class="text-primary">
                    <i class="fas fa-file-text me-2"></i>Template Content Selector
                </h2>
                <p class="text-muted">Double-click the text area below to select and insert template content</p>
            </div>
        </div>

        <!-- Main Content Area -->
        <div class="row">
            <div class="col-lg-8 mx-auto">
                <div class="card shadow-sm">
                    <div class="card-header bg-primary text-white">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-edit me-2"></i>Document Content
                        </h5>
                    </div>
                    <div class="card-body">
                        <!-- Helper Text -->
                        <div class="helper-text">
                            <i class="fas fa-info-circle me-1"></i>
                            Double-click in the text area below to open the template selector
                        </div>
                        
                        <!-- Template Input Container -->
                        <div class="template-input-container">
                            <textarea 
                                class="form-control template-input" 
                                id="templateContent" 
                                placeholder="Double-click here to select a template or type your content..."
                                rows="8">
                            </textarea>
                        </div>
                        
                        <!-- Action Buttons -->
                        <div class="template-actions">
                            <button class="btn btn-success me-2" onclick="saveContent()">
                                <i class="fas fa-save me-1"></i>Save Content
                            </button>
                            <button class="btn btn-secondary me-2" onclick="clearContent()">
                                <i class="fas fa-eraser me-1"></i>Clear
                            </button>
                            <button class="btn btn-info" onclick="showTemplateManager()">
                                <i class="fas fa-cog me-1"></i>Manage Templates
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Template Selection Popup -->
    <div class="template-popup" id="templatePopup">
        <div class="template-popup-content">
            <div class="popup-header">
                <div>
                    <h5 class="mb-0">
                        <i class="fas fa-file-alt me-2"></i>Select Template
                    </h5>
                    <small class="opacity-75">Choose a template to insert into your document</small>
                </div>
                <button class="popup-close" onclick="hideTemplateSelector()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <div class="popup-body">
                <!-- Search Box -->
                <input 
                    type="text" 
                    class="search-box" 
                    id="templateSearch" 
                    placeholder="🔍 Search templates by name or content..."
                >
                
                <!-- Template List Container -->
                <div class="template-list-container">
                    <div id="templateList">
                        <!-- Templates will be loaded here -->
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>

    <script>
        let templates = [];
        let filteredTemplates = [];
        let selectedIndex = -1;
        const apiUrl = 'template_api.php';
        
        // Initialize the page
        document.addEventListener('DOMContentLoaded', function() {
            loadTemplates();
            initializeEventListeners();
        });
        
        function initializeEventListeners() {
            const templateContent = document.getElementById('templateContent');
            const templatePopup = document.getElementById('templatePopup');
            const templateSearch = document.getElementById('templateSearch');
            
            // Double-click to show template selector
            templateContent.addEventListener('dblclick', function(e) {
                e.preventDefault();
                showTemplateSelector();
            });
            
            // Hide popup when clicking on backdrop
            templatePopup.addEventListener('click', function(e) {
                if (e.target === templatePopup) {
                    hideTemplateSelector();
                }
            });
            
            // Search functionality
            templateSearch.addEventListener('input', function() {
                filterTemplates(this.value);
            });
            
            // Keyboard navigation
            templateSearch.addEventListener('keydown', handleKeyNavigation);
            templateContent.addEventListener('keydown', function(e) {
                if (e.key === 'F2' || (e.ctrlKey && e.key === 't')) {
                    e.preventDefault();
                    showTemplateSelector();
                }
            });
            
            // ESC key to close popup
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && templatePopup.style.display === 'block') {
                    hideTemplateSelector();
                }
            });
        }
        
        // Load templates from API
        async function loadTemplates() {
            try {
                const response = await fetch(`${apiUrl}?action=list`);
                const result = await response.json();
                
                if (result.success) {
                    templates = result.data;
                    filteredTemplates = [...templates];
                } else {
                    console.error('Failed to load templates:', result.message);
                    templates = [];
                    filteredTemplates = [];
                }
            } catch (error) {
                console.error('Error loading templates:', error);
                templates = [];
                filteredTemplates = [];
            }
        }
        
        // Show template selector popup
        function showTemplateSelector() {
            const popup = document.getElementById('templatePopup');
            const searchBox = document.getElementById('templateSearch');
            
            // Reset search
            searchBox.value = '';
            filterTemplates('');
            
            // Show popup with animation
            popup.style.display = 'block';
            document.body.style.overflow = 'hidden'; // Prevent background scrolling
            
            // Focus search box after animation
            setTimeout(() => {
                searchBox.focus();
            }, 300);
            
            displayTemplates();
        }
        
        // Hide template selector popup
        function hideTemplateSelector() {
            const popup = document.getElementById('templatePopup');
            popup.style.display = 'none';
            document.body.style.overflow = ''; // Restore scrolling
            selectedIndex = -1;
            
            // Focus back to textarea
            document.getElementById('templateContent').focus();
        }
        
        // Filter templates based on search term
        function filterTemplates(searchTerm) {
            const term = searchTerm.toLowerCase().trim();
            
            if (!term) {
                filteredTemplates = [...templates];
            } else {
                filteredTemplates = templates.filter(template => 
                    template.name.toLowerCase().includes(term) ||
                    template.content.toLowerCase().includes(term)
                );
            }
            
            selectedIndex = -1;
            displayTemplates();
        }
        
        // Display templates in dropdown
        function displayTemplates() {
            const templateList = document.getElementById('templateList');
            
            if (filteredTemplates.length === 0) {
                templateList.innerHTML = `
                    <div class="no-templates">
                        <i class="fas fa-search text-muted mb-2"></i>
                        <p>No templates found</p>
                    </div>
                `;
                return;
            }
            
            let html = '';
            filteredTemplates.forEach((template, index) => {
                const preview = template.content.length > 100 
                    ? template.content.substring(0, 100) + '...' 
                    : template.content;
                    
                const createdDate = new Date(template.created_date).toLocaleDateString();
                
                html += `
                    <div class="template-item ${index === selectedIndex ? 'selected' : ''}" 
                         onclick="selectTemplate(${index})"
                         data-index="${index}">
                        <div class="template-name">${escapeHtml(template.name)}</div>
                        <div class="template-preview">${escapeHtml(preview)}</div>
                        <div class="template-meta">
                            Created by ${escapeHtml(template.creator_name)} on ${createdDate}
                        </div>
                    </div>
                `;
            });
            
            templateList.innerHTML = html;
        }
        
        // Select template and insert content
        function selectTemplate(index) {
            if (index >= 0 && index < filteredTemplates.length) {
                const template = filteredTemplates[index];
                const templateContent = document.getElementById('templateContent');
                
                // Insert template content
                templateContent.value = template.content;
                
                // Hide selector
                hideTemplateSelector();
                
                // Focus back to textarea
                templateContent.focus();
                
                // Show success message
                showAlert(`Template "${template.name}" inserted successfully!`, 'success');
            }
        }
        
        // Handle keyboard navigation
        function handleKeyNavigation(e) {
            const maxIndex = filteredTemplates.length - 1;
            
            switch (e.key) {
                case 'ArrowDown':
                    e.preventDefault();
                    selectedIndex = selectedIndex < maxIndex ? selectedIndex + 1 : 0;
                    updateSelection();
                    break;
                    
                case 'ArrowUp':
                    e.preventDefault();
                    selectedIndex = selectedIndex > 0 ? selectedIndex - 1 : maxIndex;
                    updateSelection();
                    break;
                    
                case 'Enter':
                    e.preventDefault();
                    if (selectedIndex >= 0) {
                        selectTemplate(selectedIndex);
                    }
                    break;
                    
                case 'Escape':
                    e.preventDefault();
                    hideTemplateSelector();
                    document.getElementById('templateContent').focus();
                    break;
            }
        }
        
        // Update visual selection
        function updateSelection() {
            const items = document.querySelectorAll('.template-item');
            items.forEach((item, index) => {
                if (index === selectedIndex) {
                    item.classList.add('selected');
                    item.scrollIntoView({ block: 'nearest' });
                } else {
                    item.classList.remove('selected');
                }
            });
        }
        
        // Save content (placeholder function)
        function saveContent() {
            const content = document.getElementById('templateContent').value.trim();
            
            if (!content) {
                showAlert('Please enter some content to save.', 'warning');
                return;
            }
            
            // Here you would typically send the content to your backend
            // For demo purposes, we'll just show a success message
            showAlert('Content saved successfully!', 'success');
            
            // You could implement actual saving logic here:
            // saveToBackend(content);
        }
        
        // Clear content
        function clearContent() {
            if (confirm('Are you sure you want to clear all content?')) {
                document.getElementById('templateContent').value = '';
                showAlert('Content cleared.', 'info');
            }
        }
        
        // Show template manager (redirect to template management page)
        function showTemplateManager() {
            // Assuming the template management page is in the same directory
            window.open('template_manager.php', '_blank');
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
                <i class="fas fa-${getAlertIcon(type)} me-2"></i>
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            `;
            
            document.body.appendChild(alertDiv);
            
            // Auto dismiss after 4 seconds
            setTimeout(() => {
                if (alertDiv.parentNode) {
                    alertDiv.remove();
                }
            }, 4000);
        }
        
        // Get appropriate icon for alert type
        function getAlertIcon(type) {
            const icons = {
                'success': 'check-circle',
                'danger': 'exclamation-triangle',
                'warning': 'exclamation-triangle',
                'info': 'info-circle'
            };
            return icons[type] || 'info-circle';
        }
        
        // Escape HTML to prevent XSS
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        // Add some helpful tooltips and keyboard shortcuts info
        document.addEventListener('DOMContentLoaded', function() {
            // Add tooltip to textarea
            const textarea = document.getElementById('templateContent');
            textarea.title = 'Double-click to open template selector, or press F2 / Ctrl+T';
        });
    </script>
</body>
</html>