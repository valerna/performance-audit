(function($) {
    'use strict';

    /**
     * IPP Performance Audit Charts Controller
     * Handles all data visualization for the dashboard
     */
    class IPPCharts {
        constructor() {
            this.charts = {};
            this.colors = {
                primary: '#3366cc',
                success: '#109618',
                warning: '#ff9900',
                danger: '#dc3912',
                info: '#990099',
                light: '#f3f4f6',
                dark: '#1f2937',
                gradient: {
                    start: 'rgba(51, 102, 204, 0.1)',
                    end: 'rgba(51, 102, 204, 0.01)'
                }
            };
            this.chartDefaults = {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        position: 'bottom',
                        labels: {
                            padding: 15,
                            font: {
                                size: 12
                            }
                        }
                    },
                    tooltip: {
                        backgroundColor: 'rgba(0, 0, 0, 0.8)',
                        titleFont: {
                            size: 13,
                            weight: 'bold'
                        },
                        bodyFont: {
                            size: 12
                        },
                        padding: 12,
                        cornerRadius: 4,
                        displayColors: true,
                        mode: 'index',
                        intersect: false
                    }
                },
                interaction: {
                    mode: 'nearest',
                    axis: 'x',
                    intersect: false
                }
            };
            
            this.init();
        }

        init() {
            this.loadChartLibrary().then(() => {
                this.initializeCharts();
                this.bindEvents();
                this.startRealtimeUpdates();
            });
        }

        loadChartLibrary() {
            return new Promise((resolve) => {
                if (typeof Chart !== 'undefined') {
                    resolve();
                } else {
                    const script = document.createElement('script');
                    script.src = 'https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js';
                    script.onload = resolve;
                    document.head.appendChild(script);
                }
            });
        }

        initializeCharts() {
            // Initialize all chart containers
            if ($('#performance-timeline').length) {
                this.initPerformanceTimeline();
            }
            
            if ($('#plugin-comparison').length) {
                this.initPluginComparison();
            }
            
            if ($('#memory-usage-chart').length) {
                this.initMemoryChart();
            }
            
            if ($('#query-distribution').length) {
                this.initQueryDistribution();
            }
            
            if ($('#load-time-breakdown').length) {
                this.initLoadTimeBreakdown();
            }
            
            if ($('#asset-impact').length) {
                this.initAssetImpact();
            }
            
            if ($('#hook-performance').length) {
                this.initHookPerformance();
            }
            
            if ($('#realtime-monitor').length) {
                this.initRealtimeMonitor();
            }
            
            // Initialize sparklines
            this.initSparklines();
        }

        bindEvents() {
            // Chart type toggles
            $(document).on('click', '.chart-type-toggle', (e) => {
                const chartId = $(e.target).data('chart');
                const type = $(e.target).data('type');
                this.changeChartType(chartId, type);
            });
            
            // Time range changes
            $(document).on('change', '.chart-timerange', (e) => {
                const chartId = $(e.target).data('chart');
                const range = $(e.target).val();
                this.updateChartTimeRange(chartId, range);
            });
            
            // Export chart
            $(document).on('click', '.export-chart', (e) => {
                const chartId = $(e.target).data('chart');
                this.exportChart(chartId);
            });
            
            // Fullscreen toggle
            $(document).on('click', '.chart-fullscreen', (e) => {
                const chartId = $(e.target).data('chart');
                this.toggleFullscreen(chartId);
            });
        }

        initPerformanceTimeline() {
            const ctx = document.getElementById('performance-timeline').getContext('2d');
            
            this.charts.performanceTimeline = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: [],
                    datasets: [
                        {
                            label: 'Load Time (ms)',
                            data: [],
                            borderColor: this.colors.primary,
                            backgroundColor: this.createGradient(ctx, this.colors.primary),
                            borderWidth: 2,
                            tension: 0.4,
                            fill: true,
                            pointRadius: 0,
                            pointHoverRadius: 5
                        },
                        {
                            label: 'Memory (MB)',
                            data: [],
                            borderColor: this.colors.success,
                            backgroundColor: this.createGradient(ctx, this.colors.success),
                            borderWidth: 2,
                            tension: 0.4,
                            fill: true,
                            pointRadius: 0,
                            pointHoverRadius: 5,
                            yAxisID: 'y1'
                        }
                    ]
                },
                options: {
                    ...this.chartDefaults,
                    scales: {
                        x: {
                            display: true,
                            grid: {
                                display: false
                            },
                            ticks: {
                                maxTicksLimit: 8,
                                font: {
                                    size: 11
                                }
                            }
                        },
                        y: {
                            display: true,
                            position: 'left',
                            title: {
                                display: true,
                                text: 'Load Time (ms)',
                                font: {
                                    size: 12
                                }
                            },
                            grid: {
                                color: 'rgba(0, 0, 0, 0.05)'
                            }
                        },
                        y1: {
                            display: true,
                            position: 'right',
                            title: {
                                display: true,
                                text: 'Memory (MB)',
                                font: {
                                    size: 12
                                }
                            },
                            grid: {
                                drawOnChartArea: false
                            }
                        }
                    },
                    plugins: {
                        ...this.chartDefaults.plugins,
                        annotation: {
                            annotations: {
                                targetLine: {
                                    type: 'line',
                                    yMin: 500,
                                    yMax: 500,
                                    borderColor: this.colors.warning,
                                    borderWidth: 2,
                                    borderDash: [5, 5],
                                    label: {
                                        enabled: true,
                                        content: 'Target: 500ms',
                                        position: 'end'
                                    }
                                }
                            }
                        }
                    }
                }
            });
            
            // Load initial data
            this.loadTimelineData();
        }

        initPluginComparison() {
            const ctx = document.getElementById('plugin-comparison').getContext('2d');
            
            this.charts.pluginComparison = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: [],
                    datasets: [
                        {
                            label: 'Load Time',
                            data: [],
                            backgroundColor: this.colors.primary,
                            borderWidth: 0,
                            barPercentage: 0.8
                        },
                        {
                            label: 'Memory Usage',
                            data: [],
                            backgroundColor: this.colors.success,
                            borderWidth: 0,
                            barPercentage: 0.8
                        },
                        {
                            label: 'Queries',
                            data: [],
                            backgroundColor: this.colors.warning,
                            borderWidth: 0,
                            barPercentage: 0.8
                        }
                    ]
                },
                options: {
                    ...this.chartDefaults,
                    indexAxis: 'y',
                    scales: {
                        x: {
                            stacked: false,
                            grid: {
                                display: true,
                                color: 'rgba(0, 0, 0, 0.05)'
                            },
                            ticks: {
                                font: {
                                    size: 11
                                }
                            }
                        },
                        y: {
                            stacked: false,
                            grid: {
                                display: false
                            },
                            ticks: {
                                font: {
                                    size: 11
                                },
                                callback: function(value) {
                                    const label = this.getLabelForValue(value);
                                    return label.length > 20 ? label.substr(0, 20) + '...' : label;
                                }
                            }
                        }
                    },
                    plugins: {
                        ...this.chartDefaults.plugins,
                        legend: {
                            display: true,
                            position: 'top'
                        }
                    }
                }
            });
            
            this.loadPluginComparisonData();
        }

        initMemoryChart() {
            const ctx = document.getElementById('memory-usage-chart').getContext('2d');
            
            this.charts.memoryUsage = new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: [],
                    datasets: [{
                        data: [],
                        backgroundColor: [
                            this.colors.primary,
                            this.colors.success,
                            this.colors.warning,
                            this.colors.danger,
                            this.colors.info
                        ],
                        borderWidth: 2,
                        borderColor: '#fff'
                    }]
                },
                options: {
                    ...this.chartDefaults,
                    cutout: '60%',
                    plugins: {
                        ...this.chartDefaults.plugins,
                        legend: {
                            position: 'right',
                            labels: {
                                padding: 10,
                                usePointStyle: true,
                                font: {
                                    size: 11
                                }
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: (context) => {
                                    const label = context.label || '';
                                    const value = this.formatBytes(context.raw);
                                    const percentage = ((context.raw / context.dataset.data.reduce((a, b) => a + b, 0)) * 100).toFixed(1);
                                    return `${label}: ${value} (${percentage}%)`;
                                }
                            }
                        }
                    }
                }
            });
            
            this.loadMemoryData();
        }

        initQueryDistribution() {
            const ctx = document.getElementById('query-distribution').getContext('2d');
            
            this.charts.queryDistribution = new Chart(ctx, {
                type: 'pie',
                data: {
                    labels: ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'Other'],
                    datasets: [{
                        data: [],
                        backgroundColor: [
                            this.colors.primary,
                            this.colors.success,
                            this.colors.warning,
                            this.colors.danger,
                            this.colors.info
                        ],
                        borderWidth: 2,
                        borderColor: '#fff'
                    }]
                },
                options: {
                    ...this.chartDefaults,
                    plugins: {
                        ...this.chartDefaults.plugins,
                        legend: {
                            position: 'bottom',
                            labels: {
                                padding: 15,
                                usePointStyle: true
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: (context) => {
                                    const label = context.label || '';
                                    const value = context.raw;
                                    const percentage = ((value / context.dataset.data.reduce((a, b) => a + b, 0)) * 100).toFixed(1);
                                    return `${label}: ${value} queries (${percentage}%)`;
                                }
                            }
                        }
                    }
                }
            });
            
            this.loadQueryData();
        }

        initLoadTimeBreakdown() {
            const ctx = document.getElementById('load-time-breakdown').getContext('2d');
            
            this.charts.loadTimeBreakdown = new Chart(ctx, {
                type: 'radar',
                data: {
                    labels: ['PHP Execution', 'Database', 'External APIs', 'File I/O', 'Cache Operations', 'Template Rendering'],
                    datasets: [{
                        label: 'Current',
                        data: [],
                        borderColor: this.colors.primary,
                        backgroundColor: this.hexToRgba(this.colors.primary, 0.2),
                        borderWidth: 2,
                        pointBackgroundColor: this.colors.primary,
                        pointBorderColor: '#fff',
                        pointHoverBackgroundColor: '#fff',
                        pointHoverBorderColor: this.colors.primary
                    }, {
                        label: 'Average',
                        data: [],
                        borderColor: this.colors.light,
                        backgroundColor: this.hexToRgba(this.colors.light, 0.1),
                        borderWidth: 2,
                        borderDash: [5, 5],
                        pointBackgroundColor: this.colors.light,
                        pointBorderColor: '#fff',
                        pointHoverBackgroundColor: '#fff',
                        pointHoverBorderColor: this.colors.light
                    }]
                },
                options: {
                    ...this.chartDefaults,
                    scales: {
                        r: {
                            beginAtZero: true,
                            grid: {
                                color: 'rgba(0, 0, 0, 0.05)'
                            },
                            ticks: {
                                backdropColor: 'transparent',
                                font: {
                                    size: 10
                                }
                            },
                            pointLabels: {
                                font: {
                                    size: 11
                                }
                            }
                        }
                    }
                }
            });
            
            this.loadBreakdownData();
        }

        initAssetImpact() {
            const ctx = document.getElementById('asset-impact').getContext('2d');
            
            this.charts.assetImpact = new Chart(ctx, {
                type: 'scatter',
                data: {
                    datasets: [{
                        label: 'CSS Files',
                        data: [],
                        backgroundColor: this.hexToRgba(this.colors.primary, 0.6),
                        borderColor: this.colors.primary,
                        pointRadius: 6,
                        pointHoverRadius: 8
                    }, {
                        label: 'JS Files',
                        data: [],
                        backgroundColor: this.hexToRgba(this.colors.warning, 0.6),
                        borderColor: this.colors.warning,
                        pointRadius: 6,
                        pointHoverRadius: 8
                    }]
                },
                options: {
                    ...this.chartDefaults,
                    scales: {
                        x: {
                            type: 'linear',
                            position: 'bottom',
                            title: {
                                display: true,
                                text: 'File Size (KB)',
                                font: {
                                    size: 12
                                }
                            },
                            grid: {
                                color: 'rgba(0, 0, 0, 0.05)'
                            }
                        },
                        y: {
                            title: {
                                display: true,
                                text: 'Load Time (ms)',
                                font: {
                                    size: 12
                                }
                            },
                            grid: {
                                color: 'rgba(0, 0, 0, 0.05)'
                            }
                        }
                    },
                    plugins: {
                        ...this.chartDefaults.plugins,
                        tooltip: {
                            callbacks: {
                                label: (context) => {
                                    const point = context.raw;
                                    return [
                                        `File: ${point.label}`,
                                        `Size: ${point.x} KB`,
                                        `Load Time: ${point.y} ms`,
                                        `Plugin: ${point.plugin}`
                                    ];
                                }
                            }
                        }
                    }
                }
            });
            
            this.loadAssetData();
        }

        initHookPerformance() {
            const ctx = document.getElementById('hook-performance').getContext('2d');
            
            this.charts.hookPerformance = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: [],
                    datasets: [{
                        label: 'Execution Time (ms)',
                        data: [],
                        backgroundColor: [],
                        borderColor: [],
                        borderWidth: 1
                    }]
                },
                options: {
                    ...this.chartDefaults,
                    indexAxis: 'x',
                    scales: {
                        x: {
                            grid: {
                                display: false
                            },
                            ticks: {
                                autoSkip: true,
                                maxRotation: 45,
                                minRotation: 45,
                                font: {
                                    size: 10
                                }
                            }
                        },
                        y: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: 'Execution Time (ms)',
                                font: {
                                    size: 12
                                }
                            },
                            grid: {
                                color: 'rgba(0, 0, 0, 0.05)'
                            }
                        }
                    },
                    plugins: {
                        ...this.chartDefaults.plugins,
                        legend: {
                            display: false
                        },
                        tooltip: {
                            callbacks: {
                                afterLabel: (context) => {
                                    const index = context.dataIndex;
                                    const hookData = this.hookData[index];
                                    return [
                                        `Plugin: ${hookData.plugin}`,
                                        `Calls: ${hookData.calls}`,
                                        `Avg Time: ${(hookData.totalTime / hookData.calls).toFixed(2)}ms`
                                    ];
                                }
                            }
                        }
                    }
                }
            });
            
            this.loadHookData();
        }

        initRealtimeMonitor() {
            const ctx = document.getElementById('realtime-monitor').getContext('2d');
            
            this.charts.realtimeMonitor = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: [],
                    datasets: [{
                        label: 'Response Time',
                        data: [],
                        borderColor: this.colors.primary,
                        backgroundColor: 'transparent',
                        borderWidth: 2,
                        tension: 0.1,
                        pointRadius: 0
                    }]
                },
                options: {
                    ...this.chartDefaults,
                    animation: {
                        duration: 0
                    },
                    scales: {
                        x: {
                            display: true,
                            grid: {
                                display: false
                            },
                            ticks: {
                                display: false
                            }
                        },
                        y: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: 'Response Time (ms)',
                                font: {
                                    size: 12
                                }
                            },
                            grid: {
                                color: 'rgba(0, 0, 0, 0.05)'
                            }
                        }
                    },
                    plugins: {
                        ...this.chartDefaults.plugins,
                        legend: {
                            display: false
                        }
                    }
                }
            });
        }

        initSparklines() {
            $('.sparkline').each((index, element) => {
                const $el = $(element);
                const type = $el.data('type') || 'line';
                const data = $el.data('values') || [];
                
                const ctx = element.getContext('2d');
                
                new Chart(ctx, {
                    type: type,
                    data: {
                        labels: new Array(data.length).fill(''),
                        datasets: [{
                            data: data,
                            borderColor: this.colors.primary,
                            backgroundColor: this.hexToRgba(this.colors.primary, 0.1),
                            borderWidth: 1.5,
                            tension: 0.4,
                            fill: true,
                            pointRadius: 0
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: false
                            },
                            tooltip: {
                                enabled: false
                            }
                        },
                        scales: {
                            x: {
                                display: false
                            },
                            y: {
                                display: false
                            }
                        },
                        elements: {
                            point: {
                                radius: 0
                            }
                        },
                        interaction: {
                            intersect: false
                        }
                    }
                });
            });
        }

        updatePerformanceChart(data) {
            if (!this.charts.performanceTimeline) return;
            
            const chart = this.charts.performanceTimeline;
            
            // Update data
            chart.data.labels = data.labels;
            chart.data.datasets[0].data = data.loadTimes;
            chart.data.datasets[1].data = data.memory;
            
            // Update chart
            chart.update('none');
        }

        updateSparklines(metrics) {
            // Update sparkline charts with new data
            if (this.sparklineData) {
                this.sparklineData.push(metrics.loadTime);
                if (this.sparklineData.length > 20) {
                    this.sparklineData.shift();
                }
                
                $('.sparkline[data-metric="loadtime"]').each((index, element) => {
                    const chart = Chart.getChart(element);
                    if (chart) {
                        chart.data.datasets[0].data = this.sparklineData;
                        chart.update('none');
                    }
                });
            }
        }

        renderComparisonChart(data) {
            if (!this.charts.pluginComparison) {
                this.initPluginComparison();
            }
            
            const chart = this.charts.pluginComparison;
            
            // Transform data for comparison view
            chart.data.labels = data.plugins.map(p => p.name);
            chart.data.datasets[0].data = data.plugins.map(p => p.loadTime);
            chart.data.datasets[1].data = data.plugins.map(p => p.memory / 1024); // Convert to KB
            chart.data.datasets[2].data = data.plugins.map(p => p.queries);
            
            chart.update();
        }

        loadTimelineData() {
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_get_timeline_data',
                    nonce: ippAudit.nonce,
                    range: '24h'
                }
            }).then(response => {
                if (response.success) {
                    this.updatePerformanceChart(response.data);
                }
            });
        }

        loadPluginComparisonData() {
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_get_plugin_comparison',
                    nonce: ippAudit.nonce
                }
            }).then(response => {
                if (response.success) {
                    const chart = this.charts.pluginComparison;
                    chart.data.labels = response.data.map(p => p.name);
                    chart.data.datasets[0].data = response.data.map(p => p.loadTime);
                    chart.data.datasets[1].data = response.data.map(p => p.memory / 1048576); // MB
                    chart.data.datasets[2].data = response.data.map(p => p.queries);
                    chart.update();
                }
            });
        }

        loadMemoryData() {
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_get_memory_breakdown',
                    nonce: ippAudit.nonce
                }
            }).then(response => {
                if (response.success) {
                    const chart = this.charts.memoryUsage;
                    chart.data.labels = response.data.map(item => item.label);
                    chart.data.datasets[0].data = response.data.map(item => item.value);
                    chart.update();
                }
            });
        }

        loadQueryData() {
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_get_query_stats',
                    nonce: ippAudit.nonce
                }
            }).then(response => {
                if (response.success) {
                    const chart = this.charts.queryDistribution;
                    chart.data.datasets[0].data = [
                        response.data.select,
                        response.data.insert,
                        response.data.update,
                        response.data.delete,
                        response.data.other
                    ];
                    chart.update();
                }
            });
        }

        loadBreakdownData() {
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_get_load_breakdown',
                    nonce: ippAudit.nonce
                }
            }).then(response => {
                if (response.success) {
                    const chart = this.charts.loadTimeBreakdown;
                    chart.data.datasets[0].data = response.data.current;
                    chart.data.datasets[1].data = response.data.average;
                    chart.update();
                }
            });
        }

        loadAssetData() {
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_get_asset_stats',
                    nonce: ippAudit.nonce
                }
            }).then(response => {
                if (response.success) {
                    const chart = this.charts.assetImpact;
                    
                    // Transform data for scatter plot
                    const cssData = response.data.css.map(asset => ({
                        x: asset.size / 1024, // Convert to KB
                        y: asset.loadTime,
                        label: asset.handle,
                        plugin: asset.plugin
                    }));
                    
                    const jsData = response.data.js.map(asset => ({
                        x: asset.size / 1024,
                        y: asset.loadTime,
                        label: asset.handle,
                        plugin: asset.plugin
                    }));
                    
                    chart.data.datasets[0].data = cssData;
                    chart.data.datasets[1].data = jsData;
                    chart.update();
                }
            });
        }

        loadHookData() {
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_get_hook_stats',
                    nonce: ippAudit.nonce,
                    limit: 20
                }
            }).then(response => {
                if (response.success) {
                    this.hookData = response.data;
                    const chart = this.charts.hookPerformance;
                    
                    chart.data.labels = response.data.map(h => h.name);
                    chart.data.datasets[0].data = response.data.map(h => h.totalTime);
                    
                    // Color code by performance
                    const colors = response.data.map(h => {
                        if (h.totalTime > 100) return this.colors.danger;
                        if (h.totalTime > 50) return this.colors.warning;
                        return this.colors.success;
                    });
                    
                    chart.data.datasets[0].backgroundColor = colors.map(c => this.hexToRgba(c, 0.6));
                    chart.data.datasets[0].borderColor = colors;
                    
                    chart.update();
                }
            });
        }

        startRealtimeUpdates() {
            if (!this.charts.realtimeMonitor) return;
            
            this.realtimeInterval = setInterval(() => {
                this.updateRealtimeChart();
            }, 1000);
        }

        updateRealtimeChart() {
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: 'ipp_get_realtime_metrics',
                    nonce: ippAudit.nonce
                }
            }).then(response => {
                if (response.success) {
                    const chart = this.charts.realtimeMonitor;
                    const now = new Date().toLocaleTimeString();
                    
                    // Add new data point
                    chart.data.labels.push(now);
                    chart.data.datasets[0].data.push(response.data.responseTime);
                    
                    // Keep only last 30 points
                    if (chart.data.labels.length > 30) {
                        chart.data.labels.shift();
                        chart.data.datasets[0].data.shift();
                    }
                    
                    chart.update('none');
                }
            });
        }

        changeChartType(chartId, type) {
            const chart = this.charts[chartId];
            if (!chart) return;
            
            // Store current data
            const data = chart.data;
            const options = chart.options;
            
            // Destroy old chart
            chart.destroy();
            
            // Create new chart with different type
            const ctx = document.getElementById(chartId).getContext('2d');
            this.charts[chartId] = new Chart(ctx, {
                type: type,
                data: data,
                options: options
            });
            
            // Update toggle buttons
            $(`.chart-type-toggle[data-chart="${chartId}"]`).removeClass('active');
            $(`.chart-type-toggle[data-chart="${chartId}"][data-type="${type}"]`).addClass('active');
        }

        updateChartTimeRange(chartId, range) {
            const endpoints = {
                performanceTimeline: 'ipp_get_timeline_data',
                pluginComparison: 'ipp_get_plugin_comparison',
                memoryUsage: 'ipp_get_memory_breakdown',
                queryDistribution: 'ipp_get_query_stats',
                loadTimeBreakdown: 'ipp_get_load_breakdown',
                assetImpact: 'ipp_get_asset_stats',
                hookPerformance: 'ipp_get_hook_stats'
            };
            
            const endpoint = endpoints[chartId];
            if (!endpoint) return;
            
            $.ajax({
                url: ippAudit.ajax_url,
                type: 'POST',
                data: {
                    action: endpoint,
                    nonce: ippAudit.nonce,
                    range: range
                }
            }).then(response => {
                if (response.success) {
                    this.updateChartData(chartId, response.data);
                }
            });
        }

        updateChartData(chartId, data) {
            const chart = this.charts[chartId];
            if (!chart) return;
            
            // Update based on chart type
            switch(chartId) {
                case 'performanceTimeline':
                    chart.data.labels = data.labels;
                    chart.data.datasets[0].data = data.loadTimes;
                    chart.data.datasets[1].data = data.memory;
                    break;
                    
                case 'pluginComparison':
                    chart.data.labels = data.map(p => p.name);
                    chart.data.datasets[0].data = data.map(p => p.loadTime);
                    chart.data.datasets[1].data = data.map(p => p.memory / 1048576);
                    chart.data.datasets[2].data = data.map(p => p.queries);
                    break;
                    
                case 'memoryUsage':
                    chart.data.labels = data.map(item => item.label);
                    chart.data.datasets[0].data = data.map(item => item.value);
                    break;
                    
                case 'queryDistribution':
                    chart.data.datasets[0].data = [
                        data.select,
                        data.insert,
                        data.update,
                        data.delete,
                        data.other
                    ];
                    break;
                    
                case 'loadTimeBreakdown':
                    chart.data.datasets[0].data = data.current;
                    chart.data.datasets[1].data = data.average;
                    break;
                    
                case 'assetImpact':
                    const cssData = data.css.map(asset => ({
                        x: asset.size / 1024,
                        y: asset.loadTime,
                        label: asset.handle,
                        plugin: asset.plugin
                    }));
                    const jsData = data.js.map(asset => ({
                        x: asset.size / 1024,
                        y: asset.loadTime,
                        label: asset.handle,
                        plugin: asset.plugin
                    }));
                    chart.data.datasets[0].data = cssData;
                    chart.data.datasets[1].data = jsData;
                    break;
                    
                case 'hookPerformance':
                    this.hookData = data;
                    chart.data.labels = data.map(h => h.name);
                    chart.data.datasets[0].data = data.map(h => h.totalTime);
                    const colors = data.map(h => {
                        if (h.totalTime > 100) return this.colors.danger;
                        if (h.totalTime > 50) return this.colors.warning;
                        return this.colors.success;
                    });
                    chart.data.datasets[0].backgroundColor = colors.map(c => this.hexToRgba(c, 0.6));
                    chart.data.datasets[0].borderColor = colors;
                    break;
            }
            
            chart.update();
        }

        exportChart(chartId) {
            const chart = this.charts[chartId];
            if (!chart) return;
            
            // Convert to base64 image
            const base64Image = chart.toBase64Image();
            
            // Create download link
            const link = document.createElement('a');
            link.download = `${chartId}_${Date.now()}.png`;
            link.href = base64Image;
            link.click();
        }

        toggleFullscreen(chartId) {
            const container = $(`#${chartId}`).parent();
            
            if (container.hasClass('fullscreen')) {
                container.removeClass('fullscreen');
                $('body').removeClass('chart-fullscreen');
                
                // Restore chart size
                this.charts[chartId].resize();
            } else {
                container.addClass('fullscreen');
                $('body').addClass('chart-fullscreen');
                
                // Resize chart to fullscreen
                setTimeout(() => {
                    this.charts[chartId].resize();
                }, 300);
            }
        }

        createGradient(ctx, color) {
            const gradient = ctx.createLinearGradient(0, 0, 0, 400);
            gradient.addColorStop(0, this.hexToRgba(color, 0.1));
            gradient.addColorStop(1, this.hexToRgba(color, 0.01));
            return gradient;
        }

        hexToRgba(hex, alpha) {
            const r = parseInt(hex.slice(1, 3), 16);
            const g = parseInt(hex.slice(3, 5), 16);
            const b = parseInt(hex.slice(5, 7), 16);
            return `rgba(${r}, ${g}, ${b}, ${alpha})`;
        }

        formatBytes(bytes) {
            if (bytes === 0) return '0 B';
            const k = 1024;
            const sizes = ['B', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }

        destroy() {
            // Clean up all charts
            Object.values(this.charts).forEach(chart => {
                if (chart) chart.destroy();
            });
            
            // Clear intervals
            if (this.realtimeInterval) {
                clearInterval(this.realtimeInterval);
            }
        }
    }

    // Initialize charts when document is ready
    $(document).ready(function() {
        // Only initialize if we're on a page with charts
        if ($('[id$="-chart"], #performance-timeline, #plugin-comparison, #realtime-monitor').length > 0) {
            window.IPPCharts = new IPPCharts();
        }
    });

    // Export for use in other scripts
    window.IPPCharts = IPPCharts;

})(jQuery);