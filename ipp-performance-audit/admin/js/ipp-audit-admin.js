(function($) {
    'use strict';

    /**
     * Main IPP Audit Admin Class
     */
    class IPPAuditAdmin {
        constructor() {
            this.ajaxUrl = ippAuditAdmin.ajaxUrl;
            this.nonce = ippAuditAdmin.nonce;
            this.currentTab = 'dashboard';
            this.autoRefreshInterval = null;
            this.notifications = [];
            
            this.init();
        }

        /**
         * Initialize admin functionality
         */
        init() {
            this.bindEvents();
            this.initTabs();
            this.initSettings();
            this.initPluginAnalysis();
            this.initReports();
            this.setupAutoRefresh();
            this.loadInitialData();
        }

        /**
         * Bind event handlers
         */
        bindEvents() {
            // Tab navigation
            $(document).on('click', '.nav-tab', this.handleTabClick.bind(this));
            
            // Plugin actions
            $(document).on('click', '.analyze-plugin', this.analyzePlugin.bind(this));
            $(document).on('click', '.toggle-plugin-monitoring', this.togglePluginMonitoring.bind(this));
            
            // Report generation
            $(document).on('click', '#generate-report', this.generateReport.bind(this));
            $(document).on('change', '#report-type', this.updateReportOptions.bind(this));
            
            // Settings
            $(document).on('submit', '#ipp-settings-form', this.saveSettings.bind(this));
            $(document).on('click', '.reset-settings', this.resetSettings.bind(this));
            
            // Data management
            $(document).on('click', '.clear-audit-data', this.clearAuditData.bind(this));
            $(document).on('click', '.export-data', this.exportData.bind(this));
            $(document).on('click', '.import-data', this.importData.bind(this));
            
            // Real-time monitoring
            $(document).on('click', '.start-monitoring', this.startMonitoring.bind(this));
            $(document).on('click', '.stop-monitoring', this.stopMonitoring.bind(this));
            
            // Filters and search
            $(document).on('input', '#plugin-search', this.filterPlugins.bind(this));
            $(document).on('change', '#plugin-filter-status', this.filterPlugins.bind(this));
            $(document).on('change', '#plugin-filter-impact', this.filterPlugins.bind(this));
            
            // Bulk actions
            $(document).on('click', '#bulk-action-submit', this.handleBulkAction.bind(this));
            $(document).on('change', '#cb-select-all', this.toggleBulkSelect.bind(this));
            
            // Auto-refresh toggle
            $(document).on('change', '#auto-refresh', this.toggleAutoRefresh.bind(this));
        }

        /**
         * Initialize tab navigation
         */
        initTabs() {
            const hash = window.location.hash.replace('#', '');
            if (hash) {
                this.currentTab = hash;
                this.switchTab(hash);
            }
        }

        /**
         * Handle tab click
         */
        handleTabClick(e) {
            e.preventDefault();
            const tab = $(e.currentTarget).data('tab');
            this.switchTab(tab);
            window.location.hash = tab;
        }

        /**
         * Switch active tab
         */
        switchTab(tab) {
            $('.nav-tab').removeClass('nav-tab-active');
            $(`.nav-tab[data-tab="${tab}"]`).addClass('nav-tab-active');
            
            $('.tab-content').hide();
            $(`#tab-${tab}`).show();
            
            this.currentTab = tab;
            this.loadTabData(tab);
        }

        /**
         * Load data for specific tab
         */
        loadTabData(tab) {
            switch(tab) {
                case 'dashboard':
                    this.loadDashboardData();
                    break;
                case 'plugins':
                    this.loadPluginData();
                    break;
                case 'database':
                    this.loadDatabaseMetrics();
                    break;
                case 'assets':
                    this.loadAssetAnalysis();
                    break;
                case 'reports':
                    this.loadReportHistory();
                    break;
            }
        }

        /**
         * Load initial dashboard data
         */
        loadInitialData() {
            this.showLoader();
            
            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ipp_get_dashboard_data',
                    nonce: this.nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.updateDashboard(response.data);
                    } else {
                        this.showNotification('Failed to load dashboard data', 'error');
                    }
                },
                error: () => {
                    this.showNotification('Network error loading dashboard', 'error');
                },
                complete: () => {
                    this.hideLoader();
                }
            });
        }

        /**
         * Load dashboard data
         */
        loadDashboardData() {
            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ipp_get_dashboard_metrics',
                    nonce: this.nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.updateMetrics(response.data.metrics);
                        this.updateCharts(response.data.charts);
                        this.updateRecentActivity(response.data.activity);
                    }
                }
            });
        }

        /**
         * Load plugin analysis data
         */
        loadPluginData() {
            this.showLoader('#plugin-table-wrapper');
            
            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ipp_get_plugin_analysis',
                    nonce: this.nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.renderPluginTable(response.data.plugins);
                        this.updatePluginSummary(response.data.summary);
                    }
                },
                complete: () => {
                    this.hideLoader('#plugin-table-wrapper');
                }
            });
        }

        /**
         * Analyze specific plugin
         */
        analyzePlugin(e) {
            e.preventDefault();
            const pluginFile = $(e.currentTarget).data('plugin');
            const $button = $(e.currentTarget);
            
            $button.prop('disabled', true).text('Analyzing...');
            
            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ipp_analyze_plugin',
                    plugin: pluginFile,
                    nonce: this.nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.showPluginAnalysisModal(response.data);
                        this.showNotification('Plugin analysis complete', 'success');
                    } else {
                        this.showNotification('Analysis failed: ' + response.data, 'error');
                    }
                },
                complete: () => {
                    $button.prop('disabled', false).text('Analyze');
                }
            });
        }

        /**
         * Toggle plugin monitoring
         */
        togglePluginMonitoring(e) {
            const $toggle = $(e.currentTarget);
            const plugin = $toggle.data('plugin');
            const enabled = $toggle.is(':checked');
            
            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ipp_toggle_plugin_monitoring',
                    plugin: plugin,
                    enabled: enabled,
                    nonce: this.nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.showNotification(
                            `Monitoring ${enabled ? 'enabled' : 'disabled'} for ${plugin}`,
                            'success'
                        );
                    } else {
                        $toggle.prop('checked', !enabled);
                        this.showNotification('Failed to update monitoring', 'error');
                    }
                }
            });
        }

        /**
         * Generate performance report
         */
        generateReport(e) {
            e.preventDefault();
            
            const reportType = $('#report-type').val();
            const dateRange = $('#report-date-range').val();
            const includeOptions = {
                plugins: $('#include-plugins').is(':checked'),
                database: $('#include-database').is(':checked'),
                assets: $('#include-assets').is(':checked'),
                ajax: $('#include-ajax').is(':checked')
            };
            
            this.showLoader('#report-generator');
            
            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ipp_generate_report',
                    report_type: reportType,
                    date_range: dateRange,
                    include: includeOptions,
                    nonce: this.nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.displayReport(response.data);
                        this.showNotification('Report generated successfully', 'success');
                    } else {
                        this.showNotification('Report generation failed', 'error');
                    }
                },
                complete: () => {
                    this.hideLoader('#report-generator');
                }
            });
        }

        /**
         * Save settings
         */
        saveSettings(e) {
            e.preventDefault();
            
            const $form = $(e.currentTarget);
            const formData = $form.serialize();
            
            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: formData + '&action=ipp_save_settings&nonce=' + this.nonce,
                success: (response) => {
                    if (response.success) {
                        this.showNotification('Settings saved successfully', 'success');
                    } else {
                        this.showNotification('Failed to save settings', 'error');
                    }
                }
            });
        }

        /**
         * Reset settings to defaults
         */
        resetSettings(e) {
            e.preventDefault();
            
            if (!confirm('Are you sure you want to reset all settings to defaults?')) {
                return;
            }
            
            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ipp_reset_settings',
                    nonce: this.nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.showNotification('Settings reset to defaults', 'success');
                        window.location.reload();
                    }
                }
            });
        }

        /**
         * Clear audit data
         */
        clearAuditData(e) {
            e.preventDefault();
            
            const dataType = $(e.currentTarget).data('type') || 'all';
            
            if (!confirm(`Are you sure you want to clear ${dataType} audit data?`)) {
                return;
            }
            
            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ipp_clear_audit_data',
                    data_type: dataType,
                    nonce: this.nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.showNotification('Audit data cleared', 'success');
                        this.loadInitialData();
                    }
                }
            });
        }

        /**
         * Export audit data
         */
        exportData(e) {
            e.preventDefault();
            
            const format = $(e.currentTarget).data('format') || 'json';
            
            window.location.href = `${this.ajaxUrl}?action=ipp_export_data&format=${format}&nonce=${this.nonce}`;
        }

        /**
         * Start real-time monitoring
         */
        startMonitoring(e) {
            e.preventDefault();
            
            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ipp_start_monitoring',
                    nonce: this.nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.showNotification('Monitoring started', 'success');
                        this.updateMonitoringStatus(true);
                        this.startRealtimeUpdates();
                    }
                }
            });
        }

        /**
         * Stop real-time monitoring
         */
        stopMonitoring(e) {
            e.preventDefault();
            
            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ipp_stop_monitoring',
                    nonce: this.nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.showNotification('Monitoring stopped', 'success');
                        this.updateMonitoringStatus(false);
                        this.stopRealtimeUpdates();
                    }
                }
            });
        }

        /**
         * Filter plugins in table
         */
        filterPlugins() {
            const searchTerm = $('#plugin-search').val().toLowerCase();
            const statusFilter = $('#plugin-filter-status').val();
            const impactFilter = $('#plugin-filter-impact').val();
            
            $('.plugin-row').each(function() {
                const $row = $(this);
                const name = $row.find('.plugin-name').text().toLowerCase();
                const status = $row.data('status');
                const impact = $row.data('impact');
                
                let show = true;
                
                if (searchTerm && !name.includes(searchTerm)) {
                    show = false;
                }
                
                if (statusFilter && statusFilter !== 'all' && status !== statusFilter) {
                    show = false;
                }
                
                if (impactFilter && impactFilter !== 'all' && impact !== impactFilter) {
                    show = false;
                }
                
                $row.toggle(show);
            });
            
            this.updateFilterCount();
        }

        /**
         * Handle bulk actions
         */
        handleBulkAction(e) {
            e.preventDefault();
            
            const action = $('#bulk-action').val();
            const selected = $('.plugin-checkbox:checked').map(function() {
                return $(this).val();
            }).get();
            
            if (!action) {
                this.showNotification('Please select an action', 'warning');
                return;
            }
            
            if (selected.length === 0) {
                this.showNotification('Please select at least one plugin', 'warning');
                return;
            }
            
            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ipp_bulk_action',
                    bulk_action: action,
                    plugins: selected,
                    nonce: this.nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.showNotification('Bulk action completed', 'success');
                        this.loadPluginData();
                    }
                }
            });
        }

        /**
         * Setup auto-refresh
         */
        setupAutoRefresh() {
            const autoRefresh = localStorage.getItem('ipp_auto_refresh') === 'true';
            $('#auto-refresh').prop('checked', autoRefresh);
            
            if (autoRefresh) {
                this.startAutoRefresh();
            }
        }

        /**
         * Toggle auto-refresh
         */
        toggleAutoRefresh(e) {
            const enabled = $(e.currentTarget).is(':checked');
            localStorage.setItem('ipp_auto_refresh', enabled);
            
            if (enabled) {
                this.startAutoRefresh();
            } else {
                this.stopAutoRefresh();
            }
        }

        /**
         * Start auto-refresh
         */
        startAutoRefresh() {
            this.autoRefreshInterval = setInterval(() => {
                this.loadTabData(this.currentTab);
            }, 30000); // Refresh every 30 seconds
        }

        /**
         * Stop auto-refresh
         */
        stopAutoRefresh() {
            if (this.autoRefreshInterval) {
                clearInterval(this.autoRefreshInterval);
                this.autoRefreshInterval = null;
            }
        }

        /**
         * Show notification
         */
        showNotification(message, type = 'info') {
            const notification = $(`
                <div class="notice notice-${type} is-dismissible">
                    <p>${message}</p>
                    <button type="button" class="notice-dismiss">
                        <span class="screen-reader-text">Dismiss this notice.</span>
                    </button>
                </div>
            `);
            
            $('.wrap h1').after(notification);
            
            setTimeout(() => {
                notification.fadeOut(() => notification.remove());
            }, 5000);
        }

        /**
         * Show loader
         */
        showLoader(selector = '.wrap') {
            $(selector).addClass('ipp-loading');
        }

        /**
         * Hide loader
         */
        hideLoader(selector = '.wrap') {
            $(selector).removeClass('ipp-loading');
        }

        /**
         * Update dashboard metrics
         */
        updateMetrics(metrics) {
            Object.keys(metrics).forEach(key => {
                const $metric = $(`.metric-${key}`);
                if ($metric.length) {
                    $metric.find('.metric-value').text(metrics[key].value);
                    $metric.find('.metric-change').text(metrics[key].change);
                }
            });
        }

        /**
         * Initialize settings UI
         */
        initSettings() {
            // Initialize color pickers
            $('.color-picker').wpColorPicker();
            
            // Initialize select2 for multi-select
            $('.ipp-multiselect').select2({
                placeholder: 'Select options',
                allowClear: true
            });
            
            // Initialize tooltips
            $('.ipp-tooltip').tooltip();
        }

        /**
         * Initialize plugin analysis features
         */
        initPluginAnalysis() {
            // Setup sortable columns
            $('.sortable').on('click', this.handleSort.bind(this));
            
            // Initialize plugin comparison
            $('#compare-plugins').on('click', this.comparePlugins.bind(this));
        }

        /**
         * Initialize report features
         */
        initReports() {
            // Setup date picker
            $('.datepicker').datepicker({
                dateFormat: 'yy-mm-dd',
                maxDate: 0
            });
            
            // Setup report scheduler
            $('#schedule-report').on('click', this.scheduleReport.bind(this));
        }

        /**
         * Handle column sorting
         */
        handleSort(e) {
            const $header = $(e.currentTarget);
            const column = $header.data('column');
            const currentOrder = $header.data('order') || 'asc';
            const newOrder = currentOrder === 'asc' ? 'desc' : 'asc';
            
            $header.data('order', newOrder);
            $('.sortable').removeClass('sorted-asc sorted-desc');
            $header.addClass(`sorted-${newOrder}`);
            
            this.sortTable(column, newOrder);
        }

        /**
         * Sort table data
         */
        sortTable(column, order) {
            const $tbody = $('.plugin-table tbody');
            const $rows = $tbody.find('tr').toArray();
            
            $rows.sort((a, b) => {
                const aVal = $(a).data(column);
                const bVal = $(b).data(column);
                
                if (order === 'asc') {
                    return aVal > bVal ? 1 : -1;
                } else {
                    return aVal < bVal ? 1 : -1;
                }
            });
            
            $tbody.empty().append($rows);
        }
    }

    // Initialize on document ready
    $(document).ready(() => {
        window.ippAuditAdmin = new IPPAuditAdmin();
    });

})(jQuery);