(function($) {
    'use strict';

    /**
     * IPP Performance Audit Dashboard Controller
     */
    class IPPDashboard {
        constructor() {
            this.refreshInterval = null;
            this.currentView = 'overview';
            this.filters = {
                timeRange: '24h',
                pluginType: 'all',
                severity: 'all'
            };
            this.cache = new Map();
            this.init();
        }

        init() {
            this.bindEvents();
            this.loadInitialData();
            this.initializeTooltips();
            this.setupAutoRefresh();
            this.initializeTabs();
        }

        bindEvents() {
            // View toggles
            $(document).on('click', '.ipp-view-toggle', (e) => this.handleViewToggle(e));
            
            // Filter changes
            $(document).on('change', '.ipp-filter-select', (e) => this.handleFilterChange(e));
            
            // Plugin actions
            $(document).on('click', '.ipp-plugin-detail', (e) => this.showPluginDetail(e));
            $(document).on('click', '.ipp-disable-plugin', (e) => this.handlePluginToggle(e, false));
            $(document).on('click', '.ipp-enable-plugin', (e) => this.handlePluginToggle(e, true));
            
            // Report generation
            $(document).on('click', '#generate-report', () => this.generateReport());
            $(document).on('click', '#export-data', () => this.exportData());
            
            // Profiling controls
            $(document).on('click', '#start-profiling', () => this.startProfiling());
            $(document).on('click', '#stop-profiling', () => this.stopProfiling());
            $(document).on('click', '#clear-data', () => this.clearProfilingData());
            
            // Quick actions
            $(document).on('click', '.ipp-quick-fix', (e) => this.applyQuickFix(e));
            $(document).on('click', '.ipp-dismiss-issue', (e) => this.dismissIssue(e));
            
            // Search
            $(document).on('input', '#plugin-search', (e) => this.handleSearch(e));
            
            // Bulk actions
            $(document).on('change', '#bulk-select-all', (e) => this.handleBulkSelect(e));
            $(document).on('click', '#apply-bulk-action', () => this.applyBulkAction());
            
            // Auto-refresh toggle
            $(document).on('change', '#auto-refresh', (e) => this.toggleAutoRefresh(e));
        }

        loadInitialData() {
            this.showLoader();
            
            Promise.all([
                this.fetchDashboardMetrics(),
                this.fetchPluginList(),
                this.fetchRecentIssues(),
                this.fetchPerformanceTrends()
            ]).then(() => {
                this.hideLoader();
                this.renderDashboard();
            }).catch(error => {
                this.hideLoader();
                this.showError('Failed to load dashboard data: ' + error.message);
            });
        }

        fetchDashboardMetrics() {
            const cacheKey = `metrics_${this.filters.timeRange}`;
            
            if (this.cache.has(cacheKey)) {
                return Promise.resolve(this.cache.get(cacheKey));
            }

            return $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_get_metrics',
                    nonce: ippAudit.nonce,
                    timeRange: this.filters.timeRange
                }
            }).then(response => {
                if (response.success) {
                    this.cache.set(cacheKey, response.data);
                    this.updateMetricCards(response.data);
                    return response.data;
                }
                throw new Error(response.data.message || 'Failed to fetch metrics');
            });
        }

        fetchPluginList() {
            return $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_get_plugins',
                    nonce: ippAudit.nonce,
                    filter: this.filters.pluginType
                }
            }).then(response => {
                if (response.success) {
                    this.renderPluginTable(response.data);
                    return response.data;
                }
                throw new Error('Failed to fetch plugin list');
            });
        }

        fetchRecentIssues() {
            return $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_get_issues',
                    nonce: ippAudit.nonce,
                    severity: this.filters.severity
                }
            }).then(response => {
                if (response.success) {
                    this.renderIssuesList(response.data);
                    return response.data;
                }
                throw new Error('Failed to fetch issues');
            });
        }

        fetchPerformanceTrends() {
            return $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_get_trends',
                    nonce: ippAudit.nonce,
                    range: this.filters.timeRange
                }
            }).then(response => {
                if (response.success && window.IPPCharts) {
                    window.IPPCharts.updatePerformanceChart(response.data);
                    return response.data;
                }
            });
        }

        updateMetricCards(metrics) {
            // Update metric cards with animation
            Object.keys(metrics).forEach(key => {
                const $card = $(`.metric-card[data-metric="${key}"]`);
                const $value = $card.find('.metric-value');
                const $change = $card.find('.metric-change');
                
                // Animate value change
                this.animateValue($value, $value.text(), metrics[key].value);
                
                // Update change indicator
                if (metrics[key].change) {
                    const changeClass = metrics[key].change > 0 ? 'positive' : 'negative';
                    $change.removeClass('positive negative').addClass(changeClass);
                    $change.text(`${metrics[key].change > 0 ? '+' : ''}${metrics[key].change}%`);
                }
                
                // Update status indicator
                this.updateStatusIndicator($card, metrics[key].status);
            });
        }

        renderPluginTable(plugins) {
            const $container = $('#plugin-table-container');
            const rows = plugins.map(plugin => this.createPluginRow(plugin)).join('');
            
            $container.html(`
                <table class="ipp-plugin-table">
                    <thead>
                        <tr>
                            <th><input type="checkbox" id="bulk-select-all"></th>
                            <th>Plugin Name</th>
                            <th>Load Time</th>
                            <th>Memory Usage</th>
                            <th>Database Queries</th>
                            <th>Assets</th>
                            <th>Score</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>${rows}</tbody>
                </table>
            `);
            
            this.initializeSortable();
        }

        createPluginRow(plugin) {
            const scoreClass = this.getScoreClass(plugin.score);
            const loadTimeClass = plugin.loadTime > 500 ? 'warning' : '';
            const memoryClass = plugin.memory > 5242880 ? 'warning' : ''; // 5MB
            
            return `
                <tr data-plugin="${plugin.slug}">
                    <td><input type="checkbox" class="bulk-select" value="${plugin.slug}"></td>
                    <td>
                        <div class="plugin-info">
                            <strong>${plugin.name}</strong>
                            <span class="plugin-version">v${plugin.version}</span>
                            ${plugin.active ? '<span class="status-badge active">Active</span>' : '<span class="status-badge inactive">Inactive</span>'}
                        </div>
                    </td>
                    <td class="${loadTimeClass}">${this.formatTime(plugin.loadTime)}</td>
                    <td class="${memoryClass}">${this.formatBytes(plugin.memory)}</td>
                    <td>${plugin.queries} <small>(${plugin.slowQueries} slow)</small></td>
                    <td>${plugin.cssFiles + plugin.jsFiles} files</td>
                    <td><span class="score-badge ${scoreClass}">${plugin.score}/100</span></td>
                    <td>
                        <button class="ipp-plugin-detail" data-plugin="${plugin.slug}">Details</button>
                        <button class="ipp-quick-action" data-plugin="${plugin.slug}">Optimize</button>
                    </td>
                </tr>
            `;
        }

        renderIssuesList(issues) {
            const $container = $('#issues-container');
            
            const groupedIssues = this.groupIssuesBySeverity(issues);
            let html = '';
            
            ['critical', 'warning', 'info'].forEach(severity => {
                if (groupedIssues[severity] && groupedIssues[severity].length > 0) {
                    html += `
                        <div class="issue-group ${severity}">
                            <h4>${severity.charAt(0).toUpperCase() + severity.slice(1)} Issues (${groupedIssues[severity].length})</h4>
                            <ul class="issue-list">
                                ${groupedIssues[severity].map(issue => this.createIssueItem(issue)).join('')}
                            </ul>
                        </div>
                    `;
                }
            });
            
            $container.html(html || '<p class="no-issues">No issues detected!</p>');
        }

        createIssueItem(issue) {
            return `
                <li class="issue-item" data-issue-id="${issue.id}">
                    <div class="issue-content">
                        <strong>${issue.title}</strong>
                        <p>${issue.description}</p>
                        <div class="issue-meta">
                            <span class="issue-plugin">${issue.plugin}</span>
                            <span class="issue-impact">Impact: ${issue.impact}ms</span>
                        </div>
                    </div>
                    <div class="issue-actions">
                        ${issue.quickFix ? `<button class="ipp-quick-fix" data-fix="${issue.quickFix}">Quick Fix</button>` : ''}
                        <button class="ipp-dismiss-issue" data-issue="${issue.id}">Dismiss</button>
                    </div>
                </li>
            `;
        }

        showPluginDetail(e) {
            e.preventDefault();
            const pluginSlug = $(e.target).data('plugin');
            
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_get_plugin_detail',
                    nonce: ippAudit.nonce,
                    plugin: pluginSlug
                }
            }).then(response => {
                if (response.success) {
                    this.showPluginModal(response.data);
                }
            });
        }

        showPluginModal(plugin) {
            const modal = `
                <div class="ipp-modal" id="plugin-detail-modal">
                    <div class="ipp-modal-content">
                        <span class="ipp-modal-close">&times;</span>
                        <h2>${plugin.name} Performance Analysis</h2>
                        
                        <div class="modal-tabs">
                            <button class="tab-button active" data-tab="overview">Overview</button>
                            <button class="tab-button" data-tab="hooks">Hooks & Filters</button>
                            <button class="tab-button" data-tab="assets">Assets</button>
                            <button class="tab-button" data-tab="database">Database</button>
                            <button class="tab-button" data-tab="recommendations">Recommendations</button>
                        </div>
                        
                        <div class="tab-content active" id="tab-overview">
                            ${this.renderPluginOverview(plugin)}
                        </div>
                        <div class="tab-content" id="tab-hooks">
                            ${this.renderPluginHooks(plugin)}
                        </div>
                        <div class="tab-content" id="tab-assets">
                            ${this.renderPluginAssets(plugin)}
                        </div>
                        <div class="tab-content" id="tab-database">
                            ${this.renderPluginDatabase(plugin)}
                        </div>
                        <div class="tab-content" id="tab-recommendations">
                            ${this.renderPluginRecommendations(plugin)}
                        </div>
                    </div>
                </div>
            `;
            
            $('body').append(modal);
            this.bindModalEvents();
        }

        renderPluginOverview(plugin) {
            return `
                <div class="plugin-overview">
                    <div class="overview-grid">
                        <div class="overview-card">
                            <h4>Performance Score</h4>
                            <div class="score-display">
                                <span class="big-score ${this.getScoreClass(plugin.score)}">${plugin.score}</span>
                                <span class="score-label">/ 100</span>
                            </div>
                        </div>
                        <div class="overview-card">
                            <h4>Load Time</h4>
                            <p class="metric-large">${this.formatTime(plugin.loadTime)}</p>
                            <small>Average: ${this.formatTime(plugin.avgLoadTime)}</small>
                        </div>
                        <div class="overview-card">
                            <h4>Memory Usage</h4>
                            <p class="metric-large">${this.formatBytes(plugin.memory)}</p>
                            <small>Peak: ${this.formatBytes(plugin.peakMemory)}</small>
                        </div>
                        <div class="overview-card">
                            <h4>Database Impact</h4>
                            <p class="metric-large">${plugin.queries} queries</p>
                            <small>${plugin.slowQueries} slow queries</small>
                        </div>
                    </div>
                    
                    <div class="timeline-chart" id="plugin-timeline-${plugin.slug}"></div>
                </div>
            `;
        }

        renderPluginHooks(plugin) {
            return `
                <div class="hooks-analysis">
                    <h4>Hooks & Filters Analysis</h4>
                    <div class="hooks-stats">
                        <div class="stat-card">
                            <span class="stat-value">${plugin.hooks.actions}</span>
                            <span class="stat-label">Actions</span>
                        </div>
                        <div class="stat-card">
                            <span class="stat-value">${plugin.hooks.filters}</span>
                            <span class="stat-label">Filters</span>
                        </div>
                        <div class="stat-card">
                            <span class="stat-value">${plugin.hooks.slow}</span>
                            <span class="stat-label">Slow Hooks</span>
                        </div>
                    </div>
                    
                    <h5>Slowest Hooks</h5>
                    <table class="hooks-table">
                        <thead>
                            <tr>
                                <th>Hook Name</th>
                                <th>Type</th>
                                <th>Execution Time</th>
                                <th>Calls</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${plugin.hooks.slowest.map(hook => `
                                <tr>
                                    <td><code>${hook.name}</code></td>
                                    <td>${hook.type}</td>
                                    <td>${this.formatTime(hook.time)}</td>
                                    <td>${hook.calls}</td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            `;
        }

        renderPluginAssets(plugin) {
            return `
                <div class="assets-analysis">
                    <h4>Asset Loading Analysis</h4>
                    
                    <div class="asset-summary">
                        <div class="asset-type">
                            <h5>CSS Files (${plugin.assets.css.length})</h5>
                            <ul class="asset-list">
                                ${plugin.assets.css.map(asset => `
                                    <li>
                                        <span class="asset-name">${asset.handle}</span>
                                        <span class="asset-size">${this.formatBytes(asset.size)}</span>
                                        ${asset.blocking ? '<span class="badge warning">Render Blocking</span>' : ''}
                                        ${asset.unused > 50 ? `<span class="badge info">${asset.unused}% unused</span>` : ''}
                                    </li>
                                `).join('')}
                            </ul>
                        </div>
                        
                        <div class="asset-type">
                            <h5>JavaScript Files (${plugin.assets.js.length})</h5>
                            <ul class="asset-list">
                                ${plugin.assets.js.map(asset => `
                                    <li>
                                        <span class="asset-name">${asset.handle}</span>
                                        <span class="asset-size">${this.formatBytes(asset.size)}</span>
                                        ${asset.blocking ? '<span class="badge warning">Render Blocking</span>' : ''}
                                        ${asset.defer ? '<span class="badge success">Deferred</span>' : ''}
                                        ${asset.async ? '<span class="badge success">Async</span>' : ''}
                                    </li>
                                `).join('')}
                            </ul>
                        </div>
                    </div>
                    
                    <div class="asset-recommendations">
                        <h5>Asset Optimization Opportunities</h5>
                        <ul>
                            ${plugin.assets.recommendations.map(rec => `<li>${rec}</li>`).join('')}
                        </ul>
                    </div>
                </div>
            `;
        }

        renderPluginDatabase(plugin) {
            return `
                <div class="database-analysis">
                    <h4>Database Query Analysis</h4>
                    
                    <div class="query-summary">
                        <div class="summary-card">
                            <span class="summary-value">${plugin.database.totalQueries}</span>
                            <span class="summary-label">Total Queries</span>
                        </div>
                        <div class="summary-card">
                            <span class="summary-value">${this.formatTime(plugin.database.totalTime)}</span>
                            <span class="summary-label">Total Time</span>
                        </div>
                        <div class="summary-card">
                            <span class="summary-value">${plugin.database.duplicates}</span>
                            <span class="summary-label">Duplicate Queries</span>
                        </div>
                    </div>
                    
                    <h5>Slowest Queries</h5>
                    <div class="slow-queries">
                        ${plugin.database.slowQueries.map(query => `
                            <div class="query-item">
                                <div class="query-header">
                                    <span class="query-time">${this.formatTime(query.time)}</span>
                                    <span class="query-trace">${query.trace}</span>
                                </div>
                                <code class="query-sql">${this.escapeHtml(query.sql)}</code>
                            </div>
                        `).join('')}
                    </div>
                    
                    <h5>Custom Tables</h5>
                    <table class="custom-tables">
                        <thead>
                            <tr>
                                <th>Table Name</th>
                                <th>Rows</th>
                                <th>Size</th>
                                <th>Index Health</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${plugin.database.tables.map(table => `
                                <tr>
                                    <td>${table.name}</td>
                                    <td>${table.rows.toLocaleString()}</td>
                                    <td>${this.formatBytes(table.size)}</td>
                                    <td><span class="index-health ${table.indexHealth}">${table.indexHealth}</span></td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            `;
        }

        renderPluginRecommendations(plugin) {
            return `
                <div class="recommendations">
                    <h4>Performance Recommendations</h4>
                    
                    ${plugin.recommendations.map(rec => `
                        <div class="recommendation-card ${rec.priority}">
                            <div class="rec-header">
                                <h5>${rec.title}</h5>
                                <span class="rec-impact">Potential Impact: ${rec.impact}</span>
                            </div>
                            <p>${rec.description}</p>
                            ${rec.code ? `<pre><code>${this.escapeHtml(rec.code)}</code></pre>` : ''}
                            ${rec.autoFix ? `
                                <button class="apply-fix" data-fix="${rec.fixId}">
                                    Apply Fix Automatically
                                </button>
                            ` : ''}
                        </div>
                    `).join('')}
                </div>
            `;
        }

        startProfiling() {
            const $button = $('#start-profiling');
            $button.prop('disabled', true).text('Starting...');
            
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_start_profiling',
                    nonce: ippAudit.nonce
                }
            }).then(response => {
                if (response.success) {
                    $button.hide();
                    $('#stop-profiling').show();
                    this.showNotification('Profiling started', 'success');
                    this.setupLiveUpdates();
                } else {
                    $button.prop('disabled', false).text('Start Profiling');
                    this.showNotification('Failed to start profiling', 'error');
                }
            });
        }

        stopProfiling() {
            const $button = $('#stop-profiling');
            $button.prop('disabled', true).text('Stopping...');
            
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_stop_profiling',
                    nonce: ippAudit.nonce
                }
            }).then(response => {
                if (response.success) {
                    $button.hide();
                    $('#start-profiling').show().prop('disabled', false);
                    this.showNotification('Profiling stopped', 'success');
                    this.stopLiveUpdates();
                    this.loadInitialData();
                }
            });
        }

        setupLiveUpdates() {
            this.liveUpdateInterval = setInterval(() => {
                this.fetchLiveMetrics();
            }, 2000);
        }

        stopLiveUpdates() {
            if (this.liveUpdateInterval) {
                clearInterval(this.liveUpdateInterval);
                this.liveUpdateInterval = null;
            }
        }

        fetchLiveMetrics() {
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_get_live_metrics',
                    nonce: ippAudit.nonce
                }
            }).then(response => {
                if (response.success) {
                    this.updateLiveMetrics(response.data);
                }
            });
        }

        updateLiveMetrics(metrics) {
            // Update real-time metrics display
            $('#live-load-time').text(this.formatTime(metrics.loadTime));
            $('#live-memory').text(this.formatBytes(metrics.memory));
            $('#live-queries').text(metrics.queries);
            
            // Update sparkline charts if available
            if (window.IPPCharts) {
                window.IPPCharts.updateSparklines(metrics);
            }
        }

        generateReport() {
            const $button = $('#generate-report');
            $button.prop('disabled', true).text('Generating...');
            
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_generate_report',
                    nonce: ippAudit.nonce,
                    timeRange: this.filters.timeRange
                }
            }).then(response => {
                if (response.success) {
                    this.showReportModal(response.data);
                    $button.prop('disabled', false).text('Generate Report');
                }
            });
        }

        exportData() {
            const format = $('#export-format').val();
            
            window.location.href = `${ippAudit.ajax_url}?action=ipp_export_data&format=${format}&nonce=${ippAudit.nonce}`;
        }

        applyQuickFix(e) {
            const fixId = $(e.target).data('fix');
            const $button = $(e.target);
            
            $button.prop('disabled', true).text('Applying...');
            
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_apply_fix',
                    nonce: ippAudit.nonce,
                    fix: fixId
                }
            }).then(response => {
                if (response.success) {
                    $button.text('Fixed!').addClass('success');
                    this.showNotification('Fix applied successfully', 'success');
                    setTimeout(() => {
                        $button.closest('.issue-item').fadeOut();
                    }, 2000);
                } else {
                    $button.prop('disabled', false).text('Quick Fix');
                    this.showNotification('Failed to apply fix: ' + response.data.message, 'error');
                }
            });
        }

        // Utility functions
        formatTime(ms) {
            if (ms < 1) return `${(ms * 1000).toFixed(2)}μs`;
            if (ms < 1000) return `${ms.toFixed(2)}ms`;
            return `${(ms / 1000).toFixed(2)}s`;
        }

        formatBytes(bytes) {
            if (bytes === 0) return '0 B';
            const k = 1024;
            const sizes = ['B', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }

        getScoreClass(score) {
            if (score >= 90) return 'excellent';
            if (score >= 70) return 'good';
            if (score >= 50) return 'fair';
            return 'poor';
        }

        groupIssuesBySeverity(issues) {
            return issues.reduce((acc, issue) => {
                if (!acc[issue.severity]) acc[issue.severity] = [];
                acc[issue.severity].push(issue);
                return acc;
            }, {});
        }

        escapeHtml(text) {
            const map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            return text.replace(/[&<>"']/g, m => map[m]);
        }

        animateValue($element, start, end) {
            const duration = 500;
            const startTime = performance.now();
            
            const animate = (currentTime) => {
                const elapsed = currentTime - startTime;
                const progress = Math.min(elapsed / duration, 1);
                const value = start + (end - start) * this.easeOutQuad(progress);
                
                $element.text(Math.round(value));
                
                if (progress < 1) {
                    requestAnimationFrame(animate);
                }
            };
            
            requestAnimationFrame(animate);
        }

        easeOutQuad(t) {
            return t * (2 - t);
        }

        showNotification(message, type = 'info') {
            const notification = $(`
                <div class="ipp-notification ${type}">
                    ${message}
                </div>
            `);
            
            $('body').append(notification);
            
            setTimeout(() => {
                notification.addClass('show');
            }, 10);
            
            setTimeout(() => {
                notification.removeClass('show');
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }

        showLoader() {
            $('#dashboard-loader').show();
        }

        hideLoader() {
            $('#dashboard-loader').fadeOut();
        }

        showError(message) {
            $('#dashboard-error').html(`
                <div class="error-message">
                    <strong>Error:</strong> ${message}
                    <button class="retry-button">Retry</button>
                </div>
            `).show();
        }

        initializeTabs() {
            $(document).on('click', '.tab-button', function(e) {
                const tab = $(this).data('tab');
                $('.tab-button').removeClass('active');
                $(this).addClass('active');
                $('.tab-content').removeClass('active');
                $(`#tab-${tab}`).addClass('active');
            });
        }

        initializeTooltips() {
            $('[data-tooltip]').each(function() {
                $(this).tooltip({
                    content: $(this).data('tooltip'),
                    position: { my: 'center bottom', at: 'center top-10' }
                });
            });
        }

        initializeSortable() {
            $('.ipp-plugin-table').tablesorter({
                headers: {
                    0: { sorter: false },
                    7: { sorter: false }
                }
            });
        }

        setupAutoRefresh() {
            const interval = $('#auto-refresh-interval').val() || 30000;
            
            if ($('#auto-refresh').is(':checked')) {
                this.refreshInterval = setInterval(() => {
                    this.loadInitialData();
                }, interval);
            }
        }

        toggleAutoRefresh(e) {
            if ($(e.target).is(':checked')) {
                this.setupAutoRefresh();
            } else {
                clearInterval(this.refreshInterval);
                this.refreshInterval = null;
            }
        }

        bindModalEvents() {
            $('.ipp-modal-close').on('click', function() {
                $(this).closest('.ipp-modal').remove();
            });
            
            $(window).on('click', function(e) {
                if ($(e.target).hasClass('ipp-modal')) {
                    $(e.target).remove();
                }
            });
        }

        handleViewToggle(e) {
            const view = $(e.target).data('view');
            $('.ipp-view-toggle').removeClass('active');
            $(e.target).addClass('active');
            
            this.currentView = view;
            this.renderDashboard();
        }

        handleFilterChange(e) {
            const filterType = $(e.target).data('filter');
            const value = $(e.target).val();
            
            this.filters[filterType] = value;
            this.cache.clear(); // Clear cache on filter change
            this.loadInitialData();
        }

        handleSearch(e) {
            const searchTerm = $(e.target).val().toLowerCase();
            
            $('.ipp-plugin-table tbody tr').each(function() {
                const text = $(this).text().toLowerCase();
                $(this).toggle(text.includes(searchTerm));
            });
        }

        handleBulkSelect(e) {
            $('.bulk-select').prop('checked', $(e.target).is(':checked'));
        }

        applyBulkAction() {
            const action = $('#bulk-action').val();
            const selected = $('.bulk-select:checked').map(function() {
                return $(this).val();
            }).get();
            
            if (selected.length === 0) {
                this.showNotification('No plugins selected', 'warning');
                return;
            }
            
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_bulk_action',
                    nonce: ippAudit.nonce,
                    bulk_action: action,
                    plugins: selected
                }
            }).then(response => {
                if (response.success) {
                    this.showNotification('Bulk action completed', 'success');
                    this.loadInitialData();
                }
            });
        }

        renderDashboard() {
            // Main dashboard rendering logic based on current view
            switch(this.currentView) {
                case 'overview':
                    $('#dashboard-content').show();
                    $('#detailed-view').hide();
                    break;
                case 'detailed':
                    $('#dashboard-content').hide();
                    $('#detailed-view').show();
                    break;
                case 'comparison':
                    this.renderComparisonView();
                    break;
            }
        }

        renderComparisonView() {
            // Load and render plugin comparison view
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_get_comparison_data',
                    nonce: ippAudit.nonce
                }
            }).then(response => {
                if (response.success && window.IPPCharts) {
                    window.IPPCharts.renderComparisonChart(response.data);
                }
            });
        }

        updateStatusIndicator($card, status) {
            const $indicator = $card.find('.status-indicator');
            $indicator.removeClass('good warning critical').addClass(status);
        }

        clearProfilingData() {
            if (!confirm('Are you sure you want to clear all profiling data? This cannot be undone.')) {
                return;
            }
            
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_clear_data',
                    nonce: ippAudit.nonce
                }
            }).then(response => {
                if (response.success) {
                    this.showNotification('Profiling data cleared', 'success');
                    this.cache.clear();
                    this.loadInitialData();
                }
            });
        }

        showReportModal(reportData) {
            const modal = `
                <div class="ipp-modal" id="report-modal">
                    <div class="ipp-modal-content wide">
                        <span class="ipp-modal-close">&times;</span>
                        <h2>Performance Audit Report</h2>
                        <div class="report-actions">
                            <button id="download-pdf">Download PDF</button>
                            <button id="email-report">Email Report</button>
                            <button id="print-report">Print</button>
                        </div>
                        <div class="report-content">
                            ${reportData.html}
                        </div>
                    </div>
                </div>
            `;
            
            $('body').append(modal);
            this.bindModalEvents();
            this.bindReportActions(reportData.id);
        }

        bindReportActions(reportId) {
            $('#download-pdf').on('click', () => {
                window.location.href = `${ippAudit.ajax_url}?action=ipp_download_report&format=pdf&report=${reportId}&nonce=${ippAudit.nonce}`;
            });
            
            $('#email-report').on('click', () => {
                this.showEmailDialog(reportId);
            });
            
            $('#print-report').on('click', () => {
                window.print();
            });
        }

        showEmailDialog(reportId) {
            const dialog = `
                <div class="email-dialog">
                    <h3>Email Report</h3>
                    <input type="email" id="report-email" placeholder="Enter email address">
                    <button id="send-report">Send</button>
                </div>
            `;
            
            // Implementation for email dialog
        }

        handlePluginToggle(e, enable) {
            const plugin = $(e.target).data('plugin');
            const action = enable ? 'ipp_enable_plugin' : 'ipp_disable_plugin';
            
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: action,
                    nonce: ippAudit.nonce,
                    plugin: plugin
                }
            }).then(response => {
                if (response.success) {
                    this.showNotification(`Plugin ${enable ? 'enabled' : 'disabled'}`, 'success');
                    this.loadInitialData();
                }
            });
        }

        dismissIssue(e) {
            const issueId = $(e.target).data('issue');
            const $item = $(e.target).closest('.issue-item');
            
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_dismiss_issue',
                    nonce: ippAudit.nonce,
                    issue: issueId
                }
            }).then(response => {
                if (response.success) {
                    $item.fadeOut(() => $item.remove());
                }
            });
        }
    }

    // Initialize dashboard when document is ready
    $(document).ready(function() {
        window.ippDashboard = new IPPDashboard();
    });

})(jQuery);